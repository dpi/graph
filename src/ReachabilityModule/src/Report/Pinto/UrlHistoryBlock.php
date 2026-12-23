<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Pinto;

use Drupal\Component\Utility\Html;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Htmx\Htmx;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Drupal\reachability\Report as Reports;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\ObjectType\Slots;

/**
 * @internal
 */
#[Css('reachability-report.css')]
#[Slots(method: 'create', bindPromotedProperties: TRUE)]
final class UrlHistoryBlock {

  use DrupalInvokableSlotsTrait;

  /**
   * How often the page is refreshed, in seconds.
   */
  public const REFRESH = 5;

  /**
   * The key of the URL query that makes the history compact when its value is `1`, as in the panel of a report table.
   *
   * A compact history leaves out the first row of the summary, the URL and the status, which the report table shows.
   */
  public const COMPACT = 'compact';

  /**
   * @param \Drupal\Core\Template\Attribute $attributes
   *   The attributes of the element that is refreshed: the id, and the htmx attributes.
   * @param array<string, mixed> $summary
   *   The summary of the URL, a fieldset of labels over values.
   * @param array<string, mixed> $table
   *   The table of the fetches.
   */
  private function __construct(
    public readonly Attribute $attributes,
    public readonly array $summary,
    public readonly array $table,
  ) {
  }

  /**
   * Creates the history of a URL.
   *
   * @param \Drupal\reachability\Report\UrlHistory $history
   *   The URL, the fetch state and the fetches.
   * @param \Drupal\Core\Url $page
   *   The page htmx gets again to refresh the history, with only the URL query that the refresh and the sort links
   *   keep, such as the one that makes the history compact.
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   Formats the times.
   * @param \DateTimeImmutable $now
   *   The time of the request.
   * @param int<0, max> $interval
   *   The fetch interval, in seconds, or 0 when fetching is disabled.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $heading
   *   The legend of the summary, such as the report label when a page shows the URL of several reports, or NULL for
   *   no legend.
   * @param bool $autofocus
   *   Whether the history takes the focus when the page opens, as in a dialog. A dialog otherwise focuses the URL, the
   *   first link.
   * @param \Drupal\reachability\Report\HistoryOrder $order
   *   The column the fetches sort by.
   * @param \SortDirection $direction
   *   The direction the fetches sort in.
   * @param bool $compact
   *   Whether the summary leaves out its first row, the URL and the status.
   */
  public static function create(
    Reports\UrlHistory $history,
    Url $page,
    DateFormatterInterface $dateFormatter,
    \DateTimeImmutable $now,
    int $interval,
    ?TranslatableMarkup $heading = NULL,
    bool $autofocus = FALSE,
    Reports\HistoryOrder $order = Reports\HistoryOrder::Fetched,
    \SortDirection $direction = \SortDirection::Descending,
    bool $compact = FALSE,
  ): self {
    $time = static fn(int $timestamp): array => Reports\UrlReportTable::time($dateFormatter, $timestamp, $now);
    $state = $history->state;
    $lastFetched = $state?->lastFetched;

    $values = [
      ['#type' => 'link', '#title' => $history->url, '#url' => Url::fromUri($history->url, ['attributes' => ['rel' => 'noreferrer', 'target' => '_blank', 'title' => $history->url]])],
      Reports\UrlReportTable::statusBadge($state?->lastStatus),
      $lastFetched === NULL ? ['#plain_text' => new TranslatableMarkup('Never')] : $time($lastFetched),
      self::next($history, $dateFormatter, $now, $interval),
      $time($history->created),
    ];

    $id = self::id($history->report, $history->hash);
    $summaryFieldset = self::summary($values, $compact, $heading, $id);

    // Only a link fetch records redirects, so only the history of the Links report has the Redirects column.
    $redirects = $history->report === Reports\ReachabilityReport::Links;
    $rows = [];
    foreach ($order->sort($history->fetches, $direction) as $fetch) {
      $fetched = $fetch['fetched']->getTimestamp();
      $rows[] = [
        'data' => [
          ['data' => Reports\UrlReportTable::statusBadge($fetch['status']), 'class' => ['reachability-history__nowrap']],
          ['data' => $time($fetched), 'class' => ['reachability-history__nowrap']],
          ...($redirects ? [['data' => $fetch['redirects']->isEmpty() ? [] : RedirectPath::create($history->url, $fetch['redirects'])(), 'class' => ['reachability-history__redirects']]] : []),
          ['data' => ['#plain_text' => $fetch['error'] ?? '']],
        ],
        // The row of a fetch keeps the id across refreshes, as the summary items do.
        'id' => $id . '-' . $fetch['fetched']->getTimestamp(),
      ];
    }
    $table = self::table(
      header: [
        self::sortHeader(Reports\HistoryOrder::Status, $order, $direction, $page, $id),
        self::sortHeader(Reports\HistoryOrder::Fetched, $order, $direction, $page, $id),
        ...($redirects ? [['data' => new TranslatableMarkup('Redirects'), 'class' => ['reachability-history__redirects']]] : []),
      ],
      rows: $rows,
      empty: $lastFetched === NULL ? new TranslatableMarkup('The URL was not fetched yet.') : new TranslatableMarkup('No fetch of the URL is kept.'),
    );

    $htmx = (new Htmx())
      // The refresh keeps the order of the table.
      ->get(self::withQuery($page, $order->query($direction)))
      // A history that is not shown, such as in a closed panel, is not refreshed.
      ->trigger('every ' . self::REFRESH . 's [this.checkVisibility()]')
      // The response is the main content of the page, and the element of the same id replaces the element.
      ->onlyMainContent()
      ->select('#' . $id)
      ->swap('outerHTML');

    // A dialog focuses the element with autofocus when the dialog opens, else the first tabbable element. After a
    // refresh, htmx focuses the element of the same id. Core's dialog behavior focuses the first focusable element of
    // a dialog when the focus is outside the dialog content. The element is focusable but not tabbable, so the element
    // takes the focus each time, not the URL.
    $attributes = $htmx->getAttributes()->setAttribute('id', $id)->setAttribute('tabindex', '-1')->addClass('reachability-history');
    if ($compact) {
      $attributes->addClass('reachability-history--compact');
    }
    if ($autofocus) {
      $attributes->setAttribute('autofocus', 'autofocus');
    }

    return new self(
      attributes: $attributes,
      summary: $summaryFieldset,
      table: $table,
    );
  }

  /**
   * Creates the skeleton of a compact history.
   *
   * The skeleton has the layout of a compact history, with a placeholder in place of each value. A panel of a report
   * table shows the skeleton while the history of the URL loads. The skeleton has no ids and no htmx attributes, so
   * one skeleton serves every URL of a page. Nothing in the skeleton takes the focus (inert). The table has one row.
   */
  public static function skeleton(): self {
    $value = Reports\UrlReportTable::skeleton();
    $row = [
      ['data' => Reports\UrlReportTable::skeleton('status'), 'class' => ['reachability-history__nowrap']],
      ['data' => Reports\UrlReportTable::skeleton('long'), 'class' => ['reachability-history__nowrap']],
      ['data' => []],
    ];

    return new self(
      attributes: new Attribute(Reports\UrlReportTable::SKELETON_ATTRIBUTES)->addClass('reachability-history', 'reachability-history--compact'),
      summary: self::summary([$value, $value, $value, $value, $value], TRUE),
      table: self::table(
        header: [
          self::sortHeader(Reports\HistoryOrder::Status, Reports\HistoryOrder::Fetched, \SortDirection::Descending),
          self::sortHeader(Reports\HistoryOrder::Fetched, Reports\HistoryOrder::Fetched, \SortDirection::Descending),
        ],
        rows: [$row],
      ),
    );
  }

  /**
   * Builds the summary of a URL: a fieldset of labels over values, beside the spinner.
   *
   * The values are the URL, the status, the time of the last fetch, the estimate of the next fetch, and the time the
   * URL was first tracked. A compact summary skips the URL and the status. The legend of the fieldset is $heading.
   * Each item and the spinner have an id that starts with $id, or no id when $id is NULL.
   *
   * @phpstan-param array{array<string, mixed>, array<string, mixed>, array<string, mixed>, array<string, mixed>, array<string, mixed>} $values
   * @phpstan-return array<string, mixed>
   */
  private static function summary(array $values, bool $compact, ?TranslatableMarkup $heading = NULL, ?string $id = NULL): array {
    $labels = [
      new TranslatableMarkup('URL'),
      new TranslatableMarkup('Status'),
      new TranslatableMarkup('Last fetched'),
      new TranslatableMarkup('Next fetch (est.)'),
      new TranslatableMarkup('Tracked since'),
    ];

    $items = [];
    // The keys of the items stay the same in a compact history, so each item keeps its id.
    foreach ($compact ? \array_slice($values, 2, preserve_keys: TRUE) : $values as $key => $value) {
      $items[] = [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ($id === NULL ? [] : ['id' => $id . '-' . $key]) + ['class' => $key === 0 ? ['reachability-history__wide'] : []],
        'label' => ['#type' => 'html_tag', '#tag' => 'dt', '#value' => Html::escape((string) $labels[$key])],
        'value' => ['#type' => 'html_tag', '#tag' => 'dd', 'value' => $value],
      ];
    }

    return [
      '#type' => 'fieldset',
      // Without a heading, the fieldset has no legend. The summary names the URL, so the page title does not.
      '#title' => $heading,
      'grid' => [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => ['class' => ['reachability-history__grid']],
        'items' => ['#type' => 'html_tag', '#tag' => 'dl', '#attributes' => ['class' => ['reachability-history__summary']]] + $items,
        'spinner' => [
          '#type' => 'html_tag',
          '#tag' => 'span',
          '#value' => '',
          '#attributes' => ($id === NULL ? [] : ['id' => $id . '-spinner', 'data-hx-preserve' => TRUE]) + [
            'class' => ['reachability-spinner'],
            'aria-hidden' => 'true',
          ],
        ],
      ],
    ];
  }

  /**
   * Builds the table of the fetches.
   *
   * The Error column is added after the columns of $header. The text of a table without rows is $empty.
   *
   * @phpstan-param list<array<string, mixed>> $header
   * @phpstan-param list<array<array-key, mixed>> $rows
   * @phpstan-return array<string, mixed>
   */
  private static function table(array $header, array $rows, ?TranslatableMarkup $empty = NULL): array {
    return [
      '#type' => 'table',
      '#attributes' => ['class' => ['reachability-history__table']],
      // Each column has a fixed width (reachability-report.css), so refreshes don't cause layout shift.
      '#header' => [
        ...$header,
        ['data' => new TranslatableMarkup('Error'), 'class' => ['reachability-history__error']],
      ],
      '#attached' => ['library' => ['core/drupal.tablesort']],
      '#rows' => $rows,
      '#empty' => $empty,
    ];
  }

  /**
   * Gets the id of the history of a URL of a report.
   *
   * The id has the hash, as a report table has the history of many URLs in its panels.
   */
  public static function id(Reports\ReachabilityReport $report, string $hash): string {
    return 'reachability-history-' . $report->value . '-' . $hash;
  }

  /**
   * Builds the estimate of the next fetch: never, now, or a time.
   *
   * The next fetch is due one fetch interval after the last fetch started, once the host is free, at the next dispatch
   * while a worker runs. A claimed fetch is being sent or fetched.
   *
   * @phpstan-param int<0, max> $interval
   * @phpstan-return array<string, mixed>
   */
  private static function next(Reports\UrlHistory $history, DateFormatterInterface $dateFormatter, \DateTimeImmutable $now, int $interval): array {
    $state = $history->state;
    if ($interval === 0) {
      return ['#plain_text' => new TranslatableMarkup('Never, fetches disabled')];
    }
    if ($state === NULL) {
      return ['#plain_text' => new TranslatableMarkup('After the next sync')];
    }
    if ($state->isClaimed($now)) {
      return ['#plain_text' => new TranslatableMarkup('In progress')];
    }
    $next = $state->next($interval, $history->hostFree);
    if ($next <= $now) {
      return ['#plain_text' => new TranslatableMarkup('Due now')];
    }

    return Reports\UrlReportTable::time($dateFormatter, $next->getTimestamp(), $now);
  }

  /**
   * Builds the header of a column the fetches sort by: a link that sorts by the column, and the sort indicator.
   *
   * The link is the page sorted by the column, and htmx replaces the history with the history of the link, so the link
   * sorts in place, also in a dialog. The link of the column sorted by sorts the other way. The link keeps an id across
   * refreshes, so htmx keeps the focus on the link.
   *
   * When $page is NULL, such as in the skeleton, the link has no address, no id and no htmx attributes.
   *
   * @phpstan-return array<string, mixed>
   */
  private static function sortHeader(Reports\HistoryOrder $column, Reports\HistoryOrder $order, \SortDirection $direction, ?Url $page = NULL, ?string $id = NULL): array {
    $active = $column === $order;
    $title = [
      'label' => ['#plain_text' => $column->label()],
      'indicator' => $active ? ['#theme' => 'tablesort_indicator', '#style' => $direction === \SortDirection::Ascending ? 'asc' : 'desc'] : [],
    ];
    if ($page === NULL) {
      $link = ['#type' => 'html_tag', '#tag' => 'a'] + $title;
    }
    else {
      $next = match (TRUE) {
        !$active => $column->firstDirection(),
        $direction === \SortDirection::Ascending => \SortDirection::Descending,
        default => \SortDirection::Ascending,
      };
      $url = self::withQuery($page, $column->query($next));
      $htmx = (new Htmx())
        ->get($url)
        ->onlyMainContent()
        ->select('#' . $id)
        ->target('#' . $id)
        ->swap('outerHTML');
      $link = [
        '#type' => 'link',
        '#title' => $title,
        '#url' => $url,
        '#attributes' => $htmx->getAttributes()->setAttribute('id', $id . '-sort-' . $column->value)->toArray(),
      ];
    }

    return [
      'data' => $link,
      'class' => \array_values(\array_filter(['sortable-heading', 'reachability-history__' . $column->value, $active ? 'is-active' : NULL])),
      'aria-sort' => $active ? ($direction === \SortDirection::Ascending ? 'ascending' : 'descending') : 'none',
    ];
  }

  /**
   * Gets a copy of a URL with more of the URL query.
   *
   * @phpstan-param array<string, string> $query
   */
  public static function withQuery(Url $url, array $query): Url {
    $current = $url->getOption('query');

    return (clone $url)->setOption('query', $query + (\is_array($current) ? $current : []));
  }

}
