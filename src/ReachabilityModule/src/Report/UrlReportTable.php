<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Component\Utility\Html;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Htmx\Htmx;
use Drupal\Core\Link;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;
use Drupal\Core\Utility\TableSort;
use Drupal\graph\Settings\GraphProfiling;
use Drupal\graph\Settings\GraphRevisions;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Ui\Pinto\GraphTabNodeLink;
use Drupal\graph\Ui\Pinto\GraphTabSection;
use Drupal\graph\Ui\Tab\UsageTable;
use Drupal\reachability\Report\Controller\UsedByController;
use Drupal\reachability\Report\Pinto\UrlHistoryBlock;
use Drupal\reachability\Routing\HistoryRoutes;
use Drupal\reachability\Settings\ReachabilitySettings;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Builds the page of URLs, the pager and the table cells of a report page.
 *
 * Each cell of a node starts with a link to the graph page of the node, as the Graph tab has before each node. In a
 * report, the link to the graph page of the URL is in the cell of the count.
 *
 * @internal
 */
final readonly class UrlReportTable {

  /**
   * The library that opens the History button of each row in a modal.
   */
  public const DIALOG_LIBRARY = 'core/drupal.dialog.ajax';

  /**
   * The attributes of the element around a skeleton.
   *
   * Nothing in the skeleton takes the focus, and screen readers skip the skeleton.
   */
  public const SKELETON_ATTRIBUTES = [
    'class' => ['reachability-loading'],
    'inert' => TRUE,
    'aria-hidden' => 'true',
  ];

  /**
   * How many URLs a report's page lists.
   */
  private const ITEMS_PER_PAGE = 50;

  /**
   * The event that loads the panel of a URL, the first time the panel opens.
   */
  private const PANEL_LOAD_EVENT = 'reachability-panel-load';

  /**
   * The panel of what uses a URL, opened by the count.
   */
  private const USED_BY_PANEL = 'used-by';

  /**
   * The panel of the history of a URL, opened by the status and the time of the last fetch.
   */
  private const HISTORY_PANEL = 'history';

  public function __construct(
    private PagerManagerInterface $pagerManager,
    private UrlReport $urls,
    private RequestStack $requestStack,
    private ReachabilitySettings $settings,
    private GraphSettings $graphSettings,
  ) {
  }

  /**
   * Gets the revision states a report can show: the recorded states that one or more URLs have.
   */
  public function revisionStates(ReachabilityReport $report): Bridge\Revision\RevisionStates {
    return $this->settings->revisions()->intersect($this->urls->revisions($report));
  }

  /**
   * Checks whether a report page has the Revisions column.
   *
   * The column is skipped when the filter selects a state, because every URL then has that state. The column is also
   * skipped when the URLs can have only one state. An export always has the states.
   */
  public function showsRevisions(ReachabilityReport $report, UrlFilter $filter): bool {
    return $filter->revision === NULL && ($this->revisionStates($report) |> \count(...)) > 1;
  }

  /**
   * Builds the header of a report table.
   *
   * The URL, status, provider and time of the last fetch are sortable, by the `order` and `sort` of the URL query
   * (TableSort). The default order is by URL. The status of the last fetch is first. Only the Media report has the media
   * items and the provider, after the URL, as each link is of a web page. The host is in the export, not the table.
   *
   * @phpstan-return list<array{data: \Drupal\Core\StringTranslation\TranslatableMarkup|array<string, mixed>, field?: string, sort?: string}>
   */
  public static function header(ReachabilityReport $report, bool $revisions = TRUE): array {
    return [
      ['data' => new TranslatableMarkup('Status'), 'field' => 'status'],
      ['data' => new TranslatableMarkup('URL'), 'field' => 'url', 'sort' => TableSort::ASC],
      ...($report === ReachabilityReport::Media ? [['data' => $report->originsLabel()], ['data' => new TranslatableMarkup('Provider'), 'field' => 'provider']] : []),
      ...($revisions ? [['data' => new TranslatableMarkup('Revisions')]] : []),
      ['data' => new TranslatableMarkup('Last fetched'), 'field' => 'fetched'],
      ['data' => $report->countLabel()],
    ];
  }

  /**
   * Builds the header of the column of the History button, which only screen readers read.
   *
   * @phpstan-return array{data: array<string, mixed>}
   */
  public static function historyHeader(): array {
    return ['data' => ['#markup' => new TranslatableMarkup('History'), '#prefix' => Markup::create('<span class="visually-hidden">'), '#suffix' => Markup::create('</span>')]];
  }

  /**
   * Builds the cell of the History button, which opens the history of the URL of a report in a modal.
   *
   * The table needs the core/drupal.dialog.ajax library (DIALOG_LIBRARY).
   *
   * @phpstan-return array{data: array<string, mixed>, class: list<string>}
   */
  public static function history(ReachabilityReport $report, UrlEntry $entry): array {
    $link = $entry->hash === NULL || $entry->hash === '' ? [] : [
      '#type' => 'link',
      '#title' => new TranslatableMarkup('History'),
      '#url' => Url::fromRoute(HistoryRoutes::route($report), ['hash' => $entry->hash]),
      '#attributes' => [
        'class' => ['use-ajax', 'button', 'button--small'],
        'data-dialog-type' => 'modal',
        'data-dialog-options' => \json_encode(['width' => '80%'], \JSON_THROW_ON_ERROR),
      ],
    ];

    return ['data' => $link, 'class' => ['reachability-history-link']];
  }

  /**
   * Gets the page of URLs of a report that the pager asks for, and creates the pager.
   *
   * The page number comes from the pager, and the order from the header the table is sorted by (header()). The page
   * size is ITEMS_PER_PAGE.
   */
  public function entries(ReachabilityReport $report, UrlFilter $filter): UrlEntries {
    $request = $this->requestStack->getCurrentRequest();
    $context = $request === NULL ? NULL : TableSort::getContextFromRequest(self::header($report), $request);
    $entries = $this->urls->entries(
        report: $report,
        filter: $filter,
        offset: \max(0, $this->pagerManager->findPage()) * self::ITEMS_PER_PAGE,
        limit: self::ITEMS_PER_PAGE,
        sort: new UrlSort(
          field: \is_string($context['sql'] ?? NULL) ? $context['sql'] : 'url',
          direction: ($context['sort'] ?? NULL) === TableSort::DESC ? \SortDirection::Descending : \SortDirection::Ascending,
        ),
    );
    $this->pagerManager->createPager($entries->total, self::ITEMS_PER_PAGE);

    return $entries;
  }

  /**
   * Builds the cell of a URL: the graph link of the remote node, then the URL, linked to the URL.
   *
   * The cell has no graph link when $graph is FALSE. A report has the graph link in the cell of the count (count()).
   *
   * When the last fetch was redirected, the final URL is under the URL, after an arrow, linked to the final URL. The
   * status of the redirect that led to the final URL, such as 301, is before the final URL. A redirect without a
   * recorded status shows no status.
   *
   * @phpstan-return array{data: list<array<string, mixed>>, class: list<string>}
   */
  public static function url(UrlEntry $entry, bool $graph = TRUE): array {
    $attributes = ['rel' => 'noreferrer', 'target' => '_blank'];
    $cell = self::cell($graph ? $entry->graph : NULL, $entry->url, Url::fromUri($entry->url, ['attributes' => $attributes]));
    $final = $entry->finalUrl();
    if ($final !== NULL) {
      $status = $entry->finalRedirectStatus();
      $cell['data'][] = [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#attributes' => ['class' => ['reachability-final-url']],
        'label' => ['#markup' => Markup::create('<span class="visually-hidden">' . Html::escape((string) new TranslatableMarkup('Redirected to')) . ' </span>')],
        'status' => $status === NULL ? [] : ['#markup' => Markup::create('<span class="reachability-redirect-status">' . $status . '</span> ')],
        'link' => Link::fromTextAndUrl($final, Url::fromUri($final, ['attributes' => $attributes + ['title' => $final]]))->toRenderable(),
      ];
    }

    return $cell;
  }

  /**
   * Builds the cell of the origins of a URL, an item_list.
   *
   * Each origin has the graph link, then the label, linked to the page of the origin.
   *
   * @phpstan-param list<\Drupal\reachability\Report\Origin> $origins
   * @phpstan-return array{data: array<string, mixed>, class: list<string>}
   */
  public static function origins(array $origins): array {
    return self::clip(['#theme' => 'item_list', '#items' => self::originItems($origins), '#attributes' => ['class' => ['reachability-value']]]);
  }

  /**
   * Builds the cell of the count of a URL, a button that opens the panel of the URL.
   *
   * The count is $count, such as the uses of the media items of the URL, or else the count of the origins. The cell
   * starts with the graph link of the remote node.
   *
   * Hovering the cell shows the panel over the rows below, and the button pins the panel open, which pushes the rows
   * below down (reachability-report.js). The arrow points down while the panel is pinned.
   *
   * @phpstan-return array{data: array<string, mixed>, class: list<string>}
   */
  public static function count(ReachabilityReport $report, UrlEntry $entry, ?int $count = NULL): array {
    $count ??= \count($entry->origins);

    return self::toggle(
      panelId: self::panelId(self::USED_BY_PANEL, $entry),
      content: ['#plain_text' => (string) $count],
      label: new TranslatableMarkup('@label: @count', ['@label' => $report->countLabel(), '@count' => $count]),
      graph: $entry->graph,
    );
  }

  /**
   * Builds the cell of the status of the last fetch of a URL, a button that opens the panel of the history of the URL.
   *
   * The panel is the panel that the time of the last fetch opens (lastFetched()). A URL without a hash has the status
   * alone, as status() builds it.
   *
   * @phpstan-return array{data: array<string, mixed>, class?: list<string>}
   */
  public static function lastStatus(UrlEntry $entry): array {
    if ($entry->hash === NULL || $entry->hash === '') {
      return self::status($entry);
    }

    return self::toggle(
      panelId: self::panelId(self::HISTORY_PANEL, $entry),
      content: self::statusBadge($entry->status),
    );
  }

  /**
   * Builds the cell of the time of the last fetch of a URL, a button that opens the panel of the history of the URL.
   *
   * The button is how long ago, with the date and time as its tooltip, or Never for a URL never fetched. The panel opens
   * as the panel of the count does (count()). A URL without a hash has the time alone, as fetched() builds it.
   *
   * @phpstan-return array{data: array<string, mixed>, class?: list<string>}
   */
  public static function lastFetched(UrlEntry $entry, DateFormatterInterface $dateFormatter, \DateTimeImmutable $now): array {
    if ($entry->hash === NULL || $entry->hash === '') {
      return self::fetched($entry, $dateFormatter, $now);
    }

    return self::toggle(
      panelId: self::panelId(self::HISTORY_PANEL, $entry),
      content: $entry->fetched === NULL ? ['#plain_text' => new TranslatableMarkup('Never')] : self::ago($dateFormatter, $entry->fetched, $now),
    );
  }

  /**
   * Builds the cell of a button that opens a panel, with an arrow that points down while the panel is pinned.
   *
   * $label is the accessible name of the button, when the content alone does not name it. The cell starts with the
   * link to the graph page $graph, when there is one.
   *
   * @phpstan-param array<string, mixed> $content
   * @phpstan-return array{data: array<string, mixed>, class: list<string>}
   */
  private static function toggle(string $panelId, array $content, ?TranslatableMarkup $label = NULL, ?Url $graph = NULL): array {
    $attributes = [
      'type' => 'button',
      'class' => ['reachability-panel-toggle'],
      'aria-expanded' => 'false',
      'aria-controls' => $panelId,
      'data-reachability-panel-toggle' => TRUE,
    ];
    if ($label !== NULL) {
      $attributes['aria-label'] = (string) $label;
    }

    return [
      'data' => [
        'graph' => self::graphLink($graph),
        'button' => [
          '#type' => 'html_tag',
          '#tag' => 'button',
          '#attributes' => $attributes,
          'content' => $content,
          'arrow' => ['#markup' => Markup::create('<span class="reachability-panel-toggle__arrow" aria-hidden="true"></span>')],
        ],
      ],
      'class' => ['reachability-toggle-cell'],
    ];
  }

  /**
   * Builds the row of the panels of a URL, after the row of the URL, as wide as the table.
   *
   * The row has the history panel, opened by the status and the time of the last fetch, then the Used by panel, opened
   * by the count.
   * Both are in one cell, so a panel shown on hover is always over a pinned panel (reachability-report.js).
   *
   * The count is the count that the count cell of the URL shows (count()). The skeleton of the Used by panel has one
   * row for each of the count.
   *
   * @phpstan-return array{data: list<array<string, mixed>>, class: list<string>, no_striping: true}
   */
  public static function panels(ReachabilityReport $report, UrlEntry $entry, bool $revisions = TRUE, ?int $count = NULL): array {
    return [
      'data' => [
        [
          'data' => [
            'history' => self::historyPanel($report, $entry),
            'used_by' => self::usedByPanel($report, $entry, $count ?? \count($entry->origins)),
          ],
          'colspan' => self::header($report, $revisions) |> \count(...),
          'class' => ['reachability-panel-cell'],
        ],
      ],
      'class' => ['reachability-panel-row'],
      'no_striping' => TRUE,
    ];
  }

  /**
   * Builds the Used by panel of a URL.
   *
   * The panel loads what uses the remote node of the URL, or in the Media report what uses its media items, as the Used
   * by table of the Graph tab, the first time it opens (UsedByController). Without a graph page, the panel lists the
   * origins of the URL: each has the graph link, then the label, linked to the page of the origin.
   *
   * @phpstan-return array<string, mixed>
   */
  private static function usedByPanel(ReachabilityReport $report, UrlEntry $entry, int $count): array {
    $hash = (string) $entry->hash;
    if ($entry->graph === NULL || $hash === '') {
      return self::panel(self::panelId(self::USED_BY_PANEL, $entry), new Attribute(), ['#theme' => 'item_list', '#items' => self::originItems($entry->origins)]);
    }

    return self::loadingPanel(
      panelId: self::panelId(self::USED_BY_PANEL, $entry),
      page: Url::fromRoute(HistoryRoutes::usedByRoute($report), ['hash' => $hash]),
      select: UsedByController::id($hash),
      kind: self::USED_BY_PANEL,
      // A URL that nothing uses has one row, the text of the empty table.
      rows: \max(1, $count),
    );
  }

  /**
   * Builds the history panel of a URL.
   *
   * The panel loads the compact history of the URL in the report, without the URL and the status, the first time it
   * opens (UrlHistoryController). A URL without a hash has no history panel, as no button opens it (lastStatus(),
   * lastFetched()).
   *
   * @phpstan-return array<string, mixed>
   */
  private static function historyPanel(ReachabilityReport $report, UrlEntry $entry): array {
    $hash = (string) $entry->hash;
    if ($hash === '') {
      return [];
    }

    return self::loadingPanel(
      panelId: self::panelId(self::HISTORY_PANEL, $entry),
      page: Url::fromRoute(HistoryRoutes::route($report), ['hash' => $hash], ['query' => [UrlHistoryBlock::COMPACT => '1']]),
      select: UrlHistoryBlock::id($report, $hash),
      kind: self::HISTORY_PANEL,
      // A URL without fetches has one row, the text of the empty table.
      rows: \max(1, $entry->fetches),
    );
  }

  /**
   * Builds a panel that htmx loads from a page the first time the panel opens.
   *
   * The panel is empty until it opens. The script then fills the panel with the skeleton of $kind (panelTemplates()),
   * and htmx morphs the skeleton into the element of the page with the id $select. A morph changes only the elements
   * that differ, so the layout that the skeleton and the page share stays in place.
   *
   * The skeleton table gets $rows rows, the number of rows that the report expects of the page.
   *
   * @phpstan-param int<1, max> $rows
   * @phpstan-return array<string, mixed>
   */
  private static function loadingPanel(string $panelId, Url $page, string $select, string $kind, int $rows): array {
    $htmx = (new Htmx())
      ->get($page)
      ->trigger(self::PANEL_LOAD_EVENT . ' once')
      ->onlyMainContent()
      ->select('#' . $select);
    $libraries = ['core/drupal.htmx'];
    // Drupal 12 has htmx 4, which morphs. Drupal 11 has htmx 2, which morphs with the idiomorph extension.
    $extension = \version_compare(\Drupal::VERSION, '12', '<');
    $attributes = $htmx->swap($extension ? 'morph:innerHTML' : 'innerMorph')->getAttributes();
    if ($extension) {
      $attributes->setAttribute('data-hx-ext', 'morph');
      $libraries[] = 'reachability/idiomorph';
    }
    $attributes
      ->setAttribute('data-reachability-panel-template', self::templateId($kind))
      ->setAttribute('data-reachability-panel-rows', (string) $rows);

    return self::panel($panelId, $attributes, ['#attached' => ['library' => $libraries]]);
  }

  /**
   * Builds the templates of the panels that load: the skeleton of the history panel, then of the Used by panel.
   *
   * A page has each template once, after the table. A skeleton has the layout of the panel, with a placeholder in
   * place of each value, so the panel keeps its size when the values load. The table of a skeleton has one row, and
   * the script repeats the row for each row that the panel expects.
   *
   * @phpstan-return array<string, array<string, mixed>>
   */
  public function panelTemplates(): array {
    return [
      'history' => self::template(self::HISTORY_PANEL, UrlHistoryBlock::skeleton()()),
      'used_by' => self::template(self::USED_BY_PANEL, $this->usedBySkeleton()),
    ];
  }

  /**
   * Builds the skeleton of the Used by panel: the Used by section of the Graph tab, with one row of placeholders.
   *
   * The skeleton is a section of the Graph tab, so the page has the styles of the section before a panel loads. The
   * skeleton has the Timing column and the line of the total time when the profiling setting of the graph shows them.
   *
   * @phpstan-return array<string, mixed>
   */
  private function usedBySkeleton(): array {
    $profiling = $this->graphSettings->profiling;
    // The operations are a real element, so the skeleton cell is as high as a cell of operations.
    $operations = [
      '#type' => 'operations',
      '#links' => ['skeleton' => ['title' => self::skeleton('short'), 'url' => Url::fromRoute('<nolink>')]],
    ];
    // The graph link is the highest element of a row of the table, so the skeleton row has the link too.
    $graphLink = (new GraphTabNodeLink(
      url: '#',
      label: new TranslatableMarkup('View its graph'),
    ))();
    $section = new GraphTabSection(
      title: '',
      table: [
        '#type' => 'table',
        '#header' => UsageTable::usedByHeader($profiling),
        '#rows' => [
          [
            ['data' => [$graphLink, self::skeleton()]],
            // The placeholder of the type is a badge, which is higher than a line of text.
            ['data' => self::skeleton('short', 'graph-badge')],
            // A path has the highest line of the row, so the placeholder of the path has the line height of a path.
            ['data' => self::skeleton('medium', 'graph-path')],
            ...($profiling->perRow() ? [['data' => self::skeleton('short')]] : []),
            ['data' => $operations],
          ],
        ],
      ],
      // The line of the total time has an ellipsis in place of the time.
      took: $profiling === GraphProfiling::Off ? NULL : '…',
      connection: NULL,
      search: NULL,
      unlisted: 0,
      missingListed: TRUE,
    );

    return [
      '#type' => 'container',
      '#attributes' => ['class' => [UsedByController::USED_BY_CLASS, ...self::SKELETON_ATTRIBUTES['class']]] + self::SKELETON_ATTRIBUTES,
      'section' => $section(),
    ];
  }

  /**
   * Builds the template of the panels of a kind: the text that screen readers read, then the skeleton.
   *
   * @phpstan-param array<string, mixed> $skeleton
   * @phpstan-return array<string, mixed>
   */
  private static function template(string $kind, array $skeleton): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'template',
      '#attributes' => ['id' => self::templateId($kind)],
      'loading' => [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => Html::escape((string) new TranslatableMarkup('Loading…')),
        '#attributes' => ['class' => ['visually-hidden']],
      ],
      'skeleton' => $skeleton,
    ];
  }

  /**
   * Builds a placeholder: a grey bar in place of a value that is not loaded yet.
   *
   * The width of the bar is $width: `short`, `medium` or `long`. The width `status` is the shape of the status of a
   * fetch. The bar also has each class of $classes.
   *
   * @phpstan-param 'short'|'medium'|'long'|'status' $width
   * @phpstan-return array<string, mixed>
   */
  public static function skeleton(string $width = 'medium', string ...$classes): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'span',
      // A no-break space, so the bar is on the text line, and the line is as high as a line of text.
      '#value' => "\u{a0}",
      '#attributes' => ['class' => ['reachability-skeleton', 'reachability-skeleton--' . $width, ...$classes]],
    ];
  }

  /**
   * Builds a panel: the element a button opens.
   *
   * @phpstan-param array<string, mixed> $content
   * @phpstan-return array<string, mixed>
   */
  private static function panel(string $panelId, Attribute $attributes, array $content): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => $attributes->setAttribute('id', $panelId)->addClass('reachability-panel')->toArray(),
      'content' => $content,
    ];
  }

  /**
   * Builds the items of a list of origins: each the graph link, then the label, linked to the page of the origin.
   *
   * @phpstan-param list<\Drupal\reachability\Report\Origin> $origins
   * @phpstan-return list<list<array<string, mixed>>>
   */
  private static function originItems(array $origins): array {
    return \array_map(static fn(Origin $origin): array => self::cell($origin->graph, $origin->label, $origin->url)['data'], $origins);
  }

  /**
   * Gets the id of a panel of a URL: $kind is USED_BY_PANEL or HISTORY_PANEL.
   */
  private static function panelId(string $kind, UrlEntry $entry): string {
    return 'reachability-panel-' . $kind . '-' . $entry->hash;
  }

  /**
   * Gets the id of the template of the panels of a kind: $kind is USED_BY_PANEL or HISTORY_PANEL.
   */
  private static function templateId(string $kind): string {
    return 'reachability-panel-template-' . $kind;
  }

  /**
   * Builds the cell of the status of the last fetch: the status as text, on a background of the colour of the status.
   *
   * @phpstan-return array{data: array<string, mixed>}
   */
  public static function status(UrlEntry $entry): array {
    return ['data' => self::statusBadge($entry->status)];
  }

  /**
   * Builds the status of a fetch as text, on a background of the colour of the status.
   *
   * @param int|null $status
   *   The HTTP status code, 0 for no response, or NULL for a URL never fetched.
   *
   * @phpstan-return array<string, mixed>
   */
  public static function statusBadge(?int $status): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'span',
      '#value' => Html::escape((string) FetchStatus::text($status)),
      '#attributes' => ['class' => ['reachability-status', 'reachability-status--' . FetchStatus::of($status)->tone()]],
    ];
  }

  /**
   * Builds the cell with the revision states in which the site uses a URL.
   *
   * Each state is a badge, such as Past and Current. Two or more badges overlap and show only the initial of the
   * label. Hover or focus spreads the badges to show the full labels.
   *
   * The cell is empty for a URL whose states were not read.
   *
   * @phpstan-return array{data: array<string, mixed>}
   */
  public static function revisions(?Bridge\Revision\RevisionStates $revisions): array {
    $badges = [];
    foreach ($revisions ?? [] as $state) {
      $label = (string) GraphRevisions::label($state);
      $badges[$state->value] = [
        '#type' => 'html_tag',
        '#tag' => 'span',
        '#value' => Html::escape($label),
        '#attributes' => [
          'class' => ['reachability-revision', 'reachability-revision--' . $state->value],
          'title' => (string) GraphRevisions::description($state),
          // A badge in a stack shows the initial of the label.
          'data-initial' => \mb_substr($label, 0, 1),
        ],
      ];
    }

    if (\count($badges) < 2) {
      return ['data' => ['#type' => 'container', '#attributes' => ['class' => ['reachability-revisions-cell']]] + $badges];
    }

    // Two or three states make a stack of overlapping badges that show initials. Hover or focus spreads the badges to
    // full labels, over the neighbouring cells. So the column stays narrow and on one line.
    $labels = \array_map(static fn(Bridge\Revision\RevisionState $state): string => (string) GraphRevisions::label($state), [...$revisions ?? []]);

    return [
      'data' => [
        '#type' => 'container',
        '#attributes' => [
          'class' => ['reachability-revisions-cell', 'reachability-revisions-cell--stack'],
          'style' => '--reachability-revisions: ' . \count($badges),
          'tabindex' => '0',
          'title' => \implode(', ', $labels),
        ],
        'badges' => ['#type' => 'container', '#attributes' => ['class' => ['reachability-revisions-cell__badges']]] + $badges,
      ],
    ];
  }

  /**
   * Builds the cell of the time of the last fetch: how long ago, then the date and time. Empty for a URL never fetched.
   *
   * @phpstan-return array{data: array<string, mixed>}
   */
  public static function fetched(UrlEntry $entry, DateFormatterInterface $dateFormatter, \DateTimeImmutable $now): array {
    return ['data' => $entry->fetched === NULL ? [] : self::time($dateFormatter, $entry->fetched, $now)];
  }

  /**
   * Builds a time as how long ago or until, then the date and time.
   *
   * @phpstan-return array<string, mixed>
   */
  public static function time(DateFormatterInterface $dateFormatter, int $timestamp, \DateTimeImmutable $now): array {
    $diff = $dateFormatter->formatInterval(\abs($timestamp - $now->getTimestamp()));
    $relative = $timestamp > $now->getTimestamp()
      ? new TranslatableMarkup('in @time', ['@time' => $diff])
      : new TranslatableMarkup('@time ago', ['@time' => $diff]);

    return [
      'relative' => ['#plain_text' => $relative, '#suffix' => ' '],
      'date' => [
        '#type' => 'html_tag',
        '#tag' => 'time',
        '#value' => Html::escape($dateFormatter->format($timestamp, 'short')),
        '#attributes' => [
          'datetime' => $dateFormatter->format($timestamp, 'custom', \DATE_ATOM),
          'class' => ['reachability-date'],
        ],
      ],
    ];
  }

  /**
   * Builds a time as how long ago, with the date and time as the tooltip.
   *
   * @phpstan-return array<string, mixed>
   */
  private static function ago(DateFormatterInterface $dateFormatter, int $timestamp, \DateTimeImmutable $now): array {
    return [
      '#type' => 'html_tag',
      '#tag' => 'time',
      '#value' => Html::escape((string) new TranslatableMarkup('@time ago', ['@time' => $dateFormatter->formatInterval(\max(0, $now->getTimestamp() - $timestamp))])),
      '#attributes' => [
        'datetime' => $dateFormatter->format($timestamp, 'custom', \DATE_ATOM),
        'title' => $dateFormatter->format($timestamp, 'short'),
      ],
    ];
  }

  /**
   * Builds a cell of short text, such as a provider.
   *
   * @phpstan-return array{data: array<string, mixed>}
   */
  public static function text(string|\Stringable $text): array {
    return ['data' => ['#plain_text' => $text]];
  }

  /**
   * Builds the cell of a node: the graph link of the node, then the text, linked to the URL when there is one.
   *
   * The text is escaped markup, not '#plain_text'. An item_list (originItems()) treats a child without '#type', '#theme'
   * or '#markup' as a nested list, and renders none of the text.
   *
   * @phpstan-return array{data: list<array<string, mixed>>, class: list<string>}
   */
  private static function cell(?Url $graph, string $text, ?Url $url): array {
    return self::clip([self::graphLink($graph), self::value($url === NULL ? ['#markup' => Html::escape($text)] : Link::fromTextAndUrl($text, $url)->toRenderable())]);
  }

  /**
   * Builds the link to the graph page of a node, as an icon. The link is empty without a graph page.
   *
   * @phpstan-return array<string, mixed>
   */
  private static function graphLink(?Url $graph): array {
    return $graph === NULL ? [] : (new GraphTabNodeLink(
      url: $graph->toString(),
      label: new TranslatableMarkup('View its graph'),
    ))();
  }

  /**
   * Builds a cell that is one line, and clipped with an ellipsis.
   *
   * @phpstan-param T $data
   * @phpstan-return array{data: T, class: list<string>}
   *
   * @template T of array<array-key, mixed>
   */
  private static function clip(array $data): array {
    return ['data' => $data, 'class' => ['reachability-clip']];
  }

  /**
   * Wraps a render array in the span that shows whole when the clipped cell is hovered.
   *
   * @phpstan-param array<string, mixed> $element
   * @phpstan-return array<string, mixed>
   */
  private static function value(array $element): array {
    return ['#prefix' => Markup::create('<span class="reachability-value">'), '#suffix' => Markup::create('</span>')] + $element;
  }

}
