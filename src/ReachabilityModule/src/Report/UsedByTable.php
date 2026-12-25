<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Dpi\Graph\Node;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphProfiling;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Ui\Pinto\GraphTabNodeLink;
use Drupal\graph\Ui\Pinto\GraphTabSection;
use Drupal\graph\Ui\Tab\UsageTable;

/**
 * Builds the Used by table of a URL of a report, from the groups of what uses the URL (UrlUses).
 *
 * A use has one row. The row is a row of the Used by table of the Graph tab (UsageTable): the node that uses the URL,
 * the type of the node, the path of the use and the operations of the node. A use that the user cannot view has no
 * row, and is counted under the table.
 *
 * In the Media report the table has groups:
 *
 * - A media item of the URL has a row, marked as a media item. The rows of what uses the media item follow, indented.
 * - The uses without a media item are the last rows, under a heading.
 *
 * @internal
 */
final readonly class UsedByTable {

  /**
   * The class of the element of the page that a panel shows, and of the skeleton of the panel.
   *
   * The tables in the element have columns of a fixed width (reachability-report.css).
   */
  public const USED_BY_CLASS = 'reachability-used-by';

  public function __construct(
    private GraphEntities $entities,
    private GraphSettings $settings,
    private UsageTable $rows,
  ) {
  }

  /**
   * Builds the table, in a section of the Graph tab.
   *
   * The section adds the styles of the Graph tab, the line of the total time when the searches were profiled, and the
   * line of the uses that are not listed.
   *
   * @phpstan-param list<\Drupal\reachability\Report\UrlUseGroup> $groups
   * @phpstan-return array<string, mixed>
   */
  public function build(ReachabilityReport $report, array $groups): array {
    $header = self::header($this->settings->profiling);
    $columns = \count($header);
    $perRow = $this->settings->profiling->perRow();
    $grouped = $report === ReachabilityReport::Media;

    $rows = [];
    $unlisted = 0;
    $took = NULL;
    $connection = NULL;
    foreach ($groups as $group) {
      if ($grouped) {
        $rows[] = $group->mediaItem ? $this->mediaItemRow($group->subject, $perRow) : self::headingRow(new TranslatableMarkup('Without a media item'), $columns);
      }
      foreach ($group->uses as $use) {
        if ($this->entities->viewable($use->end->node)) {
          $rows[] = [
            'data' => $this->rows->row($use, $group->subject->node, $perRow),
            // The row of a use of a media item is under the row of the media item.
            'class' => $group->mediaItem ? ['reachability-used-by__nested'] : [],
          ];
        }
        else {
          $unlisted++;
        }
      }
      if ($group->mediaItem && \count($group->uses) === 0) {
        $rows[] = self::noteRow(new TranslatableMarkup('Nothing uses the media item.'), $columns);
      }
      $ms = $group->uses->totalMs();
      $took = $ms === NULL ? $took : ($took ?? 0.0) + $ms;
      $connection ??= $group->uses->connection;
    }

    return (new GraphTabSection(
      title: '',
      table: [
        '#type' => 'table',
        '#header' => $header,
        '#rows' => $rows,
        '#empty' => new TranslatableMarkup('Nothing uses the URL.'),
      ],
      took: $took === NULL ? NULL : \number_format($took, 2),
      connection: $connection,
      search: NULL,
      unlisted: $unlisted,
      missingListed: $this->settings->missingEntitiesListed,
    ))();
  }

  /**
   * Gets the column headers of the Used by table of the Graph tab, for a profiling setting.
   *
   * @phpstan-return non-empty-list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   */
  private static function header(GraphProfiling $profiling): array {
    return UsageTable::header(new TranslatableMarkup('Used by'), $profiling->perRow());
  }

  /**
   * Builds the skeleton of the table, with one row of placeholders.
   *
   * The skeleton is a section of the Graph tab, so the page has the styles of the section before a panel loads. The
   * skeleton has the Timing column and the line of the total time when the profiling setting of the graph shows them.
   *
   * @phpstan-return array<string, mixed>
   */
  public static function skeleton(GraphProfiling $profiling): array {
    // The operations are a real element, so the skeleton cell is as high as a cell of operations.
    $operations = [
      '#type' => 'operations',
      '#links' => ['skeleton' => ['title' => UrlReportTable::skeleton('short'), 'url' => Url::fromRoute('<nolink>')]],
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
        '#header' => self::header($profiling),
        '#rows' => [
          [
            ['data' => [$graphLink, UrlReportTable::skeleton()]],
            // The placeholder of the type is a badge, which is higher than a line of text.
            ['data' => UrlReportTable::skeleton('short', 'graph-badge')],
            // A path has the highest line of the row, so the placeholder of the path has the line height of a path.
            ['data' => UrlReportTable::skeleton('medium', 'graph-path')],
            ...($profiling->perRow() ? [['data' => UrlReportTable::skeleton('short')]] : []),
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
      '#attributes' => ['class' => [self::USED_BY_CLASS, ...UrlReportTable::SKELETON_ATTRIBUTES['class']]] + UrlReportTable::SKELETON_ATTRIBUTES,
      'section' => $section(),
    ];
  }

  /**
   * Builds the row of a media item of the URL.
   *
   * A media item has no path, so the Path column has the text Media item. The Timing column is empty.
   *
   * @phpstan-return array{data: list<array{data: mixed}>, class: list<string>}
   */
  private function mediaItemRow(Node\NodeWithProps $mediaItem, bool $perRow): array {
    return [
      'data' => $this->rows->cells($mediaItem, ['#markup' => new TranslatableMarkup('Media item')], $perRow ? [] : NULL),
      'class' => ['reachability-used-by__media-item'],
    ];
  }

  /**
   * Builds a row with the heading of the rows that follow, as wide as the table.
   *
   * @phpstan-param int<1, max> $columns
   * @phpstan-return array{data: list<array<string, mixed>>, class: list<string>}
   */
  private static function headingRow(TranslatableMarkup $heading, int $columns): array {
    return [
      'data' => [['data' => $heading, 'header' => TRUE, 'colspan' => $columns, 'scope' => 'colgroup']],
      'class' => ['reachability-used-by__heading'],
    ];
  }

  /**
   * Builds a row with a note under the row of a media item, as wide as the table.
   *
   * @phpstan-param int<1, max> $columns
   * @phpstan-return array{data: list<array<string, mixed>>, class: list<string>}
   */
  private static function noteRow(TranslatableMarkup $note, int $columns): array {
    return [
      'data' => [['data' => $note, 'colspan' => $columns]],
      'class' => ['reachability-used-by__nested', 'reachability-used-by__note'],
    ];
  }

}
