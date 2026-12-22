<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\UnusedMedia;

use Dpi\Graph\Node;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Report as Reports;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Settings\GraphFacets;

/**
 * The Unused media report.
 *
 * The report lists the media items whose source is a file entity, and that nothing references or embeds. The media
 * items are the media nodes with `present` and `managedFile`, and no edge to the node, in label order. Media of remote
 * content, such as a remote video, are not listed.
 *
 * Any edge to a media item counts, such as a reference field or an embed in text, in a counted revision state
 * (AuditedRevisions). For example, only an older revision of a page references a media item. The media item is listed
 * unless Past is counted. A media item is still listed when only something that the audited graph does not read uses the media item. Examples are
 * a View, or rendered output when the graph does not render pages. The store selects the media (FileNodes), so no other
 * node is read.
 *
 * @implements Reports\FileReportInterface<Reports\UnusedMedia\UnusedMediaItemCollection>
 *
 * @internal
 */
final readonly class UnusedMedia implements Reports\FileReportInterface {

  public function __construct(
    private FileNodes $files,
    private Reports\EntityPages $pages,
    private GraphFacets $facets,
  ) {
  }

  public function available(): bool {
    return TRUE;
  }

  public function entries(Reports\ReportQuery $query = new Reports\ReportQuery()): UnusedMediaItemCollection {
    return new UnusedMediaItemCollection(
      query: $query,
      count: fn(): int => $this->count($query),
      build: fn(): array => $this->build($query),
    );
  }

  public function export(Reports\ReportQuery $query = new Reports\ReportQuery()): Export\ExportTable {
    return new Export\ExportTable(
      columns: [
        'media-id' => new TranslatableMarkup('Media ID'),
        'label' => new TranslatableMarkup('Media'),
        'bundle-label' => new TranslatableMarkup('Media type'),
        'bundle' => new TranslatableMarkup('Media type ID'),
        'edit' => new TranslatableMarkup('Edit link'),
      ],
      entries: $this->entries($query),
      row: static fn(UnusedMediaItem $media): array => [
        'media-id' => $media->mediaId,
        'label' => Export\ExportLink::of($media->label, $media->url, $media->graph),
        'bundle-label' => $media->bundleLabel,
        'bundle' => $media->bundle,
        'edit' => Export\ExportLink::address($media->edit),
      ],
      categorical: ['bundle-label', 'bundle'],
    );
  }

  /**
   * Builds the entries that match the query filter.
   *
   * @return array{int<0, max>, list<Reports\UnusedMedia\UnusedMediaItem>}
   *   The total, then the page of entries.
   */
  private function build(Reports\ReportQuery $query): array {
    $media = [];
    foreach ($this->nodes($query) as $node => $props) {
      $media[($props->string('label') ?? '') . "\0" . $node->id()->value] = new Node\NodeWithProps($node, $props);
    }
    \ksort($media, \SORT_STRING);

    $entries = [];
    foreach ($this->pages->loaded($query->slice($media), static fn(Node\NodeWithProps $item): array => [$item->node]) as $item) {
      $bundle = $item->props->string('bundle') ?? '';
      $mediaId = $item->node->drupalEntity->id;
      $entries[] = new UnusedMediaItem(
        mediaId: $mediaId,
        label: $item->props->string('label') ?? $mediaId,
        bundle: $bundle,
        bundleLabel: $this->facets->bundleLabel('media', $bundle),
        url: $this->pages->view($item->node, $item->props),
        edit: $this->pages->edit($item->node),
        graph: $this->files->graph($item->node->id()),
      );
    }

    return [\count($media), $entries];
  }

  /**
   * Counts the entries that match the query filter, without building the entries.
   *
   * @return int<0, max>
   *   The count.
   */
  private function count(Reports\ReportQuery $query): int {
    $count = 0;
    foreach ($this->nodes($query) as $node => $props) {
      $count++;
    }

    return $count;
  }

  /**
   * Reads the media of a file with no counted edge to the media node, whose label matches the query filter, in no
   * order.
   *
   * @return \Generator<\Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode, \Dpi\Graph\Props\NodePropsInterface>
   *   The nodes.
   */
  private function nodes(Reports\ReportQuery $query): \Generator {
    yield from $this->files->media(FileNodes::labelContains($query->search), $this->files->revisions->noEdgeIn(), conditions: $query->conditions);
  }

}
