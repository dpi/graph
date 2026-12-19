<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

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
use Drupal\graph\Ui\Pinto\GraphTabNodeLink;
use Drupal\reachability\Report\Controller\UsedByController;
use Drupal\reachability\Routing\HistoryRoutes;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Builds the page of URLs, the pager and the table cells of a report page.
 *
 * Each cell of a node starts with a link to the graph page of the node, as the Graph tab has before each node.
 *
 * @internal
 */
final readonly class UrlReportTable {

  /**
   * The library that opens the History button of each row in a modal.
   */
  public const DIALOG_LIBRARY = 'core/drupal.dialog.ajax';

  /**
   * How many URLs a report's page lists.
   */
  private const ITEMS_PER_PAGE = 50;

  /**
   * The event that loads the panel of a URL, the first time the panel opens.
   */
  private const PANEL_LOAD_EVENT = 'reachability-panel-load';

  public function __construct(
    private PagerManagerInterface $pagerManager,
    private UrlReport $urls,
    private RequestStack $requestStack,
  ) {
  }

  /**
   * Builds the header of a report table.
   *
   * The URL, status, provider and time of the last fetch are sortable, by the `order` and `sort` of the URL query
   * (TableSort). The default order is by URL. Only the Media report has the provider, as each link is of a web page.
   * The host is in the export, not the table.
   *
   * The last column is the History button, with a header only screen readers read.
   *
   * @phpstan-return list<array{data: \Drupal\Core\StringTranslation\TranslatableMarkup|array<string, mixed>, field?: string, sort?: string}>
   */
  public static function header(ReachabilityReport $report): array {
    return [
      ['data' => new TranslatableMarkup('URL'), 'field' => 'url', 'sort' => TableSort::ASC],
      ['data' => new TranslatableMarkup('Status'), 'field' => 'status'],
      ...($report === ReachabilityReport::Media ? [['data' => new TranslatableMarkup('Provider'), 'field' => 'provider']] : []),
      ['data' => new TranslatableMarkup('Last fetched'), 'field' => 'fetched'],
      ...($report === ReachabilityReport::Media ? [['data' => $report->originsLabel()]] : []),
      ['data' => $report->countLabel()],
      self::historyHeader(),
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
   * @phpstan-return array{data: list<array<string, mixed>>, class: list<string>}
   */
  public static function url(UrlEntry $entry): array {
    return self::cell($entry->graph, $entry->url, Url::fromUri($entry->url, ['attributes' => ['rel' => 'noreferrer', 'target' => '_blank']]));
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
   * The count is $count, such as the uses of the media items of the URL, or else the count of the origins.
   *
   * Hovering the cell shows the panel over the rows below, and the button pins the panel open, which pushes the rows
   * below down (reachability-report.js). The arrow points down while the panel is pinned.
   *
   * @phpstan-return array{data: array<string, mixed>, class: list<string>}
   */
  public static function count(ReachabilityReport $report, UrlEntry $entry, ?int $count = NULL): array {
    $count ??= \count($entry->origins);

    return [
      'data' => [
        '#type' => 'html_tag',
        '#tag' => 'button',
        '#attributes' => [
          'type' => 'button',
          'class' => ['reachability-panel-toggle'],
          'aria-expanded' => 'false',
          'aria-controls' => self::panelId($entry),
          'aria-label' => (string) new TranslatableMarkup('@label: @count', ['@label' => $report->countLabel(), '@count' => $count]),
          'data-reachability-panel-toggle' => TRUE,
        ],
        'count' => ['#plain_text' => (string) $count],
        'arrow' => ['#markup' => Markup::create('<span class="reachability-panel-toggle__arrow" aria-hidden="true"></span>')],
      ],
      'class' => ['reachability-count'],
    ];
  }

  /**
   * Builds the row of the panel of a URL, after the row of the URL, as wide as the table.
   *
   * The panel loads what uses the remote node of the URL, or in the Media report what uses its media items, as the Used
   * by table of the Graph tab, the first time it opens (UsedByController). Without a graph page, the panel lists the origins of the URL: each has the graph link,
   * then the label, linked to the page of the origin.
   *
   * @phpstan-return array{data: list<array<string, mixed>>, class: list<string>, no_striping: true}
   */
  public static function panel(ReachabilityReport $report, UrlEntry $entry): array {
    $hash = (string) $entry->hash;
    if ($entry->graph !== NULL && $hash !== '') {
      $attributes = (new Htmx())
        ->get(Url::fromRoute(HistoryRoutes::usedByRoute($report), ['hash' => $hash]))
        ->trigger(self::PANEL_LOAD_EVENT . ' once')
        ->onlyMainContent()
        ->select('#' . UsedByController::id($hash))
        ->swap('innerHTML')
        ->getAttributes();
      $content = [
        '#markup' => new TranslatableMarkup('Loading…'),
        '#attached' => ['library' => ['core/drupal.htmx']],
      ];
    }
    else {
      $attributes = new Attribute();
      $content = ['#theme' => 'item_list', '#items' => self::originItems($entry->origins)];
    }

    return [
      'data' => [
        [
          'data' => [
            '#type' => 'html_tag',
            '#tag' => 'div',
            '#attributes' => $attributes->setAttribute('id', self::panelId($entry))->addClass('reachability-panel')->toArray(),
            'content' => $content,
          ],
          'colspan' => \count(self::header($report)),
          'class' => ['reachability-panel-cell'],
        ],
      ],
      'class' => ['reachability-panel-row'],
      'no_striping' => TRUE,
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
   * Gets the id of the panel of a URL.
   */
  private static function panelId(UrlEntry $entry): string {
    return 'reachability-panel-' . $entry->hash;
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
    $link = $graph === NULL ? [] : (new GraphTabNodeLink(
      url: $graph->toString(),
      label: new TranslatableMarkup('View its graph'),
    ))();

    return self::clip([$link, self::value($url === NULL ? ['#markup' => Html::escape($text)] : Link::fromTextAndUrl($text, $url)->toRenderable())]);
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
