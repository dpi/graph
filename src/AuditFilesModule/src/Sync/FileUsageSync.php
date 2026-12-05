<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Sync;

use Drupal\auditfiles\FileUsageGraphs;
use Drupal\auditfiles\Node\FileUsageNode;
use Drupal\file\FileInterface;
use Drupal\file\FileUsage\FileUsageInterface;
use Drupal\graph\Sync\EntityGraphSyncQueue;

/**
 * Syncs the file usage node when the usage of a file changes.
 *
 * This service decorates the file usage service of Drupal (`file.usage`). When usage of a file is added or deleted,
 * the FileUsageNode of the file is queued for sync (EntityGraphSyncQueue). The node is an origin of the `file-usage`
 * source. The sync updates each live graph that has the source.
 *
 * Usage changes when the entity that uses the file is saved, not when the file entity is saved. So the sync of an
 * entity does not find the change.
 *
 * @internal
 */
final readonly class FileUsageSync implements FileUsageInterface {

  public function __construct(
    private FileUsageInterface $inner,
    private EntityGraphSyncQueue $queue,
    private FileUsageGraphs $graphs,
  ) {
  }

  public function add(FileInterface $file, $module, $type, $id, $count = 1): void {
    $this->inner->add($file, $module, $type, $id, $count);
    $this->changed($file);
  }

  public function delete(FileInterface $file, $module, $type = NULL, $id = NULL, $count = 1): void {
    $this->inner->delete($file, $module, $type, $id, $count);
    $this->changed($file);
  }

  /**
   * @return array<string, array<string, array<int|string, int|string>>>
   *   The usage of the file, keyed by module, then type, then id.
   */
  public function listUsage(FileInterface $file): array {
    return $this->inner->listUsage($file);
  }

  /**
   * Queues the usage node of a file for sync, when a live graph has the file usage source.
   */
  private function changed(FileInterface $file): void {
    $id = $file->id();
    if ((\is_int($id) || \is_string($id)) && $this->graphs->anyLive()) {
      $this->queue->add(FileUsageNode::of((string) $id)->id());
    }
  }

}
