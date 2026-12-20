<?php

declare(strict_types=1);

namespace Drupal\auditfiles;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;

/**
 * Maps media items to file entities, for the media reports.
 *
 * The map has the file entity of each media item whose source is a file, and the file entities that are media
 * thumbnails. The map is read from the audited graph store (auditfiles.graph_store).
 *
 * The file of a media item is the target of the edge for the media source field (EntityPropsListener::SOURCE_FIELD).
 * The edge `references` list the fields of the edge. A reference counts only in a counted revision state
 * (AuditedRevisions). For example, an older revision of a media item has another file. The media item is of that file
 * only when Past is counted (isSource()).
 *
 * links() has one file entity for each media item. When the counted revisions of a media item have several files, the
 * file entity is the file of the current revision.
 *
 * The map is read once, on first use, in chunks of nodes.
 *
 * @internal
 */
final class MediaFileMap {

  /**
   * The number of nodes whose edges are read in one query.
   */
  private const CHUNK = 500;

  /**
   * The media items whose source is a file entity, with the file entity, once read.
   *
   * @var list<\Drupal\auditfiles\MediaFileLink>|null
   */
  private ?array $links = NULL;

  /**
   * The file entities that the source field of a media item references in a counted revision state, once read.
   *
   * @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, true>|null
   */
  private ?Id\IdMap $sourceFiles = NULL;

  /**
   * The file entities that are media thumbnails, once read.
   *
   * @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, true>|null
   */
  private ?Id\IdMap $thumbnails = NULL;

  public function __construct(
    private readonly GraphStoreInterface $graph,
    private readonly FileNodes $files,
  ) {
  }

  /**
   * Gets each media item whose source is a file entity, with the file entity, in no order.
   *
   * @return list<\Drupal\auditfiles\MediaFileLink>
   *   The media items.
   *
   * @throws \Exception
   *   When the graph cannot be read, such as a graph never built, which has no schema.
   */
  public function links(): array {
    $this->read();

    return $this->links;
  }

  /**
   * Checks whether a media item is of a file entity, in a counted revision state.
   *
   * For example, an older revision of a media item is of a file, and the current revision is of another file. The
   * media item is of both files when Past is counted.
   *
   * @throws \Exception
   *   When the graph cannot be read.
   */
  public function isSource(Id\NodeId $file): bool {
    $this->read();

    return isset($this->sourceFiles[$file]);
  }

  /**
   * Checks whether a file entity is the thumbnail of a media item.
   *
   * Every media item counts, including remote media.
   *
   * @throws \Exception
   *   When the graph cannot be read.
   */
  public function isThumbnail(Id\NodeId $file): bool {
    $this->read();

    return isset($this->thumbnails[$file]);
  }

  /**
   * Reads the map from the graph, unless already read.
   *
   * @phpstan-assert !null $this->links
   * @phpstan-assert !null $this->sourceFiles
   * @phpstan-assert !null $this->thumbnails
   */
  private function read(): void {
    if ($this->links !== NULL) {
      return;
    }

    /** @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, true> $thumbnails */
    $thumbnails = new Id\IdMap();
    /** @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, \Dpi\Graph\Id\NodeId> $sources */
    $sources = new Id\IdMap();
    /** @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, true> $sourceFiles */
    $sourceFiles = new Id\IdMap();
    /** @var list<array{\Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode, \Dpi\Graph\Props\NodePropsInterface}> $media */
    $media = [];
    $chunk = [];
    foreach ($this->files->media(ofFiles: FALSE) as $node => $props) {
      if ($props->bool(Bridge\Source\EventListener\EntityPropsListener::MANAGED_FILE) === TRUE) {
        $media[] = [$node, $props];
      }
      $chunk[] = [$node, $props];
      if (\count($chunk) === self::CHUNK) {
        $this->readChunk($chunk, $thumbnails, $sources, $sourceFiles);
        $chunk = [];
      }
    }
    $this->readChunk($chunk, $thumbnails, $sources, $sourceFiles);

    // Reads the file entities of the media, to find whether each file entity exists and has a file.
    $targets = [];
    foreach ($media as [$node]) {
      $target = $sources->get($node->id());
      if ($target !== NULL) {
        $targets[] = $target;
      }
    }
    /** @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, \Dpi\Graph\Props\NodePropsInterface> $fileProps */
    $fileProps = new Id\IdMap();
    /** @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, true> $onDisk */
    $onDisk = new Id\IdMap();
    foreach (\array_chunk($targets, self::CHUNK) as $files) {
      foreach ($this->graph->nodes(new Filter\Criteria\NodeCriteria(ids: $files)) as $file => $props) {
        $fileProps[$file->id()] = $props;
      }
      foreach ($this->graph->edges(new Filter\Criteria\EdgeCriteria(from: $files, conditions: [Filter\Condition::eq('relation', Bridge\Source\Edge\Relation::FILE)])) as $edge => $props) {
        $onDisk[$edge->from->id()] = TRUE;
      }
    }

    $links = [];
    foreach ($media as [$node, $props]) {
      $file = $sources->get($node->id());
      $links[] = new MediaFileLink(
        media: $node,
        props: $props,
        file: $file,
        fileProps: $file === NULL ? NULL : $fileProps->get($file),
        onDisk: $file !== NULL && isset($onDisk[$file]),
      );
    }

    $this->links = $links;
    $this->sourceFiles = $sourceFiles;
    $this->thumbnails = $thumbnails;
  }

  /**
   * Reads the reference edges of a chunk of media.
   *
   * The edges give the file entity of each media source field, and each thumbnail.
   *
   * @param list<array{\Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode, \Dpi\Graph\Props\NodePropsInterface}> $chunk
   *   The media nodes and props.
   * @param \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, true> $thumbnails
   *   The thumbnails. The thumbnails found are added.
   * @param \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, \Dpi\Graph\Id\NodeId> $sources
   *   The file entity of each media source field, keyed by media node. The file entities found are added.
   * @param \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, true> $sourceFiles
   *   The file entities that a media source field references. The file entities found are added.
   */
  private function readChunk(array $chunk, Id\IdMap $thumbnails, Id\IdMap $sources, Id\IdMap $sourceFiles): void {
    if ($chunk === []) {
      return;
    }

    /** @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, string|null> $fields */
    $fields = new Id\IdMap();
    $ids = [];
    foreach ($chunk as [$node, $props]) {
      $fields[$node->id()] = $props->string(Bridge\Source\EventListener\EntityPropsListener::SOURCE_FIELD);
      $ids[] = $node->id();
    }

    $file = Bridge\Node\DrupalEntityNode::PREFIX . 'file:';
    foreach ($this->graph->edges(new Filter\Criteria\EdgeCriteria(from: $ids, conditions: [Filter\Condition::eq('relation', Bridge\Source\Edge\Relation::REFERENCE)])) as $edge => $props) {
      $to = $edge->to->id();
      if (!\str_starts_with($to->value, $file)) {
        continue;
      }
      $source = $fields->get($edge->from->id());
      foreach ($props->strings('references') ?? [] as $reference) {
        if (!$this->files->revisions->countsReference($reference)) {
          continue;
        }
        if ($source !== NULL && \str_starts_with($reference, Bridge\Source\Edge\Relation::REFERENCE . ':' . $source . ':')) {
          $sourceFiles[$to] = TRUE;
          // The file of the current revision replaces the file of another revision.
          if (!isset($sources[$edge->from->id()]) || AuditedRevisions::referenceStates($reference)->has(Bridge\Revision\RevisionState::Default)) {
            $sources[$edge->from->id()] = $to;
          }
        }
        if (\str_starts_with($reference, Bridge\Source\Edge\Relation::REFERENCE . ':thumbnail:')) {
          $thumbnails[$to] = TRUE;
        }
      }
    }
  }

}
