<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report;

use Drupal\auditfiles\Settings\AuditfilesSettings;
use Drupal\Component\Utility\Html;
use Drupal\Core\Link;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\graph\Ui\Pinto\GraphTabNodeLink;

/**
 * Builds the entries, pager and shared table cells of a report page.
 *
 * The shared cells are the cell of a file, the cell of file usage, and the cell of the referrers of a file. Each cell
 * starts with a link to the graph page of the node, as the Graph tab has before each node.
 *
 * @internal
 */
final readonly class FileReportTable {

  public function __construct(
    private PagerManagerInterface $pagerManager,
    private AuditfilesSettings $settings,
  ) {
  }

  /**
   * Gets the page of report entries that the pager asks for.
   *
   * The page number comes from the pager. The page size is the `items-per-page` setting. After the entries are built,
   * the pager is created, so the report page can render the pager ('#type' => 'pager').
   *
   * @param FileReportInterface<EntryCollection<T>> $report
   *   The report.
   * @param PropsFilter $propsFilter
   *   The props filter of the entries.
   *
   * @return \Generator<int, T>
   *   The page of entries, in report order.
   *
   * @template T of object
   */
  public function entries(FileReportInterface $report, PropsFilter $propsFilter): \Generator {
    $limit = $this->settings->itemsPerPage;
    $entries = $report->entries(ReportQuery::page(\max(0, $this->pagerManager->findPage()), $limit, conditions: $propsFilter->conditions()));
    yield from $entries;
    $this->pagerManager->createPager($entries->total(), $limit);
  }

  /**
   * Builds an icon that links to the graph page of a node.
   *
   * @return array<string, mixed>
   *   A render array (graph_tab_node_link). An empty array when the graph page route does not exist
   *   (FileNodes::graph()).
   */
  public static function nodeLink(?Url $graph): array {
    if ($graph === NULL) {
      return [];
    }

    return (new GraphTabNodeLink(
      url: $graph->toString(),
      label: new TranslatableMarkup('View its graph'),
    ))();
  }

  /**
   * Builds the cell of a node.
   *
   * The cell has the graph link of the node, then the text. The text links to the node URL when there is one.
   *
   * The text is escaped markup, not '#plain_text'. An item_list (usedBy()) treats a child without '#type', '#theme' or
   * '#markup' as a nested list, and renders none of the text.
   *
   * @return array{data: list<array<string, mixed>>}
   *   A table cell.
   */
  public static function cell(?Url $graph, string $text, ?Url $url = NULL): array {
    return ['data' => [self::nodeLink($graph), $url === NULL ? ['#markup' => Html::escape($text)] : Link::fromTextAndUrl($text, $url)->toRenderable()]];
  }

  /**
   * Builds the cell of file usage.
   *
   * The cell has the graph link of the usage node (FileUsageSource), then "File usage".
   *
   * @return array{data: list<array<string, mixed>>}
   *   A table cell.
   */
  public static function usage(?Url $usage): array {
    return ['data' => [self::nodeLink($usage), ['#plain_text' => new TranslatableMarkup('File usage')]]];
  }

  /**
   * Builds the cell of the referrers of a file.
   *
   * The referrers are the same as "Used by" on the Graph tab of the file. Each referrer has the graph link, then the
   * label, linked to the referrer page. The graph page of a referrer shows the path from the referrer to the file.
   *
   * @param list<Referrer> $referrers
   *   The referrers that use the file.
   *
   * @return array{data: array<string, mixed>}
   *   A table cell (item_list).
   */
  public static function usedBy(array $referrers): array {
    $items = [];
    foreach ($referrers as $referrer) {
      $items[] = self::cell($referrer->graph, $referrer->label, $referrer->url)['data'];
    }

    return ['data' => ['#theme' => 'item_list', '#items' => $items]];
  }

}
