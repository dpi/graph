<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Source;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Dpi\Graph\Sync;
use Drupal\auditfiles\Node\FileUsageNode;
use Drupal\Core\Database\Connection;

/**
 * The `file-usage` graph source, of the file usage that Drupal records.
 *
 * Drupal records file usage in the `file_usage` table. Each file id with any usage gets a FileUsageNode, with an edge
 * to the file entity node. The edge `relation` is `file-usage`.
 *
 * Each usage node is an origin. A change to the usage of a file syncs only that origin (manifestOf(), FileUsageSync).
 *
 * The table is read in chunks of file ids, in file id order.
 *
 * @internal
 */
#[Source\AsGraphSource(
    name: 'file-usage',
    label: 'File usage',
    description: 'Which files Drupal tracks usage of (the file_usage table), as a node linked to each file entity, so the audit of files can compare the files with their usage.',
)]
final class FileUsageSource implements Bridge\Sync\OriginSourceInterface {

  use Sync\FromManifests;

  /**
   * The source name, the same as in the #[AsGraphSource] attribute.
   */
  public const NAME = 'file-usage';

  /**
   * The `relation` of the edge from a usage node to the file entity node.
   */
  public const RELATION = 'file-usage';

  /**
   * The number of file ids read in one query.
   */
  private const CHUNK = 500;

  /**
   * The file usage table of Drupal (DatabaseFileUsageBackend).
   */
  private const USAGE_TABLE = 'file_usage';

  public function __construct(
    private readonly Connection $database,
  ) {
  }

  /**
   * Counts the file ids with usage.
   */
  public function nodeCount(): int {
    if (!$this->hasTable()) {
      return 0;
    }

    $count = $this->database->select(self::USAGE_TABLE, 'u')
      ->fields('u', ['fid'])
      ->condition('u.count', 0, '>')
      ->distinct()
      ->countQuery()
      ->execute()
      ?->fetchField();

    return \is_numeric($count) ? (int) $count : 0;
  }

  /**
   * Merges the props in the same way as the content entity sources.
   */
  public function propsMerge(): Sync\PropsMergeInterface {
    return new Bridge\Source\Edge\EdgeMerge();
  }

  /**
   * @return \Generator<\Dpi\Graph\Sync\Manifest>
   *   The manifest of each usage node, in file id order.
   */
  public function manifests(): \Generator {
    $last = 0;
    // Without the table, no file has usage. The table is missing when the file module is not installed.
    $more = $this->hasTable();
    while ($more) {
      $fileIds = \array_values(\array_map('intval', $this->database->select(self::USAGE_TABLE, 'u')
        ->fields('u', ['fid'])
        ->condition('u.count', 0, '>')
        ->condition('u.fid', $last, '>')
        ->distinct()
        ->orderBy('u.fid')
        ->range(0, self::CHUNK)
        ->execute()
        ?->fetchCol() ?? []));
      foreach ($fileIds as $fileId) {
        yield $this->manifest(FileUsageNode::of((string) $fileId));
        $last = $fileId;
      }
      $more = \count($fileIds) === self::CHUNK;
    }
  }

  public function ownsOrigin(Id\NodeId $origin): bool {
    return FileUsageNode::applies($origin, Props\NodeProps::of());
  }

  public function manifestOf(Id\NodeId $origin): Sync\Manifest {
    if (!$this->ownsOrigin($origin)) {
      throw new \InvalidArgumentException(\sprintf('Not a file usage: %s', $origin->value));
    }
    $usage = FileUsageNode::fromStored($origin, Props\NodeProps::of());
    $fileId = (int) $usage->fileId;
    $used = $this->hasTable() && $this->database->select(self::USAGE_TABLE, 'u')
      ->condition('u.fid', $fileId)
      ->condition('u.count', 0, '>')
      ->countQuery()
      ->execute()
      ?->fetchField() > 0;

    return $used ? $this->manifest($usage) : new Sync\Manifest($origin);
  }

  /**
   * Builds the manifest of a usage node.
   *
   * The manifest has the usage node, the edge to the file entity node, and the file entity node with the props from
   * the node id.
   */
  private function manifest(FileUsageNode $usage): Sync\Manifest {
    $manifest = new Sync\Manifest($usage->id());
    $manifest->addNode($usage, $usage->props());
    $file = $usage->file();
    $manifest->addNode(Bridge\Node\DrupalEntityNode::fromStored($file, Props\NodeProps::of()), Bridge\Node\DrupalEntityNode::idProps($file));
    $manifest->addEdge($usage->id(), $file, Bridge\Source\Edge\References::edge(self::RELATION, NULL, Bridge\Source\Edge\EdgeSet::LANGCODE_ALL));

    return $manifest;
  }

  /**
   * Checks whether the file usage table exists, which means the file module is installed.
   */
  private function hasTable(): bool {
    return $this->database->schema()->tableExists(self::USAGE_TABLE);
  }

}
