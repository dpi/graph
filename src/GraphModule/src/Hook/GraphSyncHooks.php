<?php

declare(strict_types=1);

namespace Drupal\graph\Hook;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\graph\Sync\EntityGraphSyncQueue;
use Drupal\graph\Sync\LiveGraphs;
use Drupal\path_alias\PathAliasInterface;

/**
 * Keeps each live graph (LiveGraphs) up to date as content changes.
 *
 * With no live graph, the hooks do nothing. The hooks sync (EntityGraphSyncQueue):
 * - each content entity that is created, changed or deleted, or has a revision deleted. The embedded entities are
 *   synced too. For a deleted entity, the embedded entities are found from the entity as deleted.
 * - the entity whose page a URL alias points to, when the alias changes. When the alias moved, the entity of the old
 *   page is synced too.
 *
 * A changed alias or redirect resolves every path again (InboundPaths), so an entity synced later in the same request
 * or process is read with the new paths.
 *
 * @internal
 */
final readonly class GraphSyncHooks {

  public function __construct(
    private EntityGraphSyncQueue $queue,
    private LiveGraphs $graphs,
    private PathValidatorInterface $pathValidator,
    private Bridge\Url\InboundPaths $inboundPaths,
  ) {
  }

  /**
   * Implements hook_entity_insert().
   */
  #[Hook('entity_insert')]
  public function insert(EntityInterface $entity): void {
    $this->changed($entity);
  }

  /**
   * Implements hook_entity_update().
   */
  #[Hook('entity_update')]
  public function update(EntityInterface $entity): void {
    $this->changed($entity);
  }

  /**
   * Implements hook_entity_delete().
   */
  #[Hook('entity_delete')]
  public function delete(EntityInterface $entity): void {
    $this->changed($entity);
    // The entities that were embedded in the entity, such as paragraphs, are now orphaned. They are found from the
    // entity as deleted.
    if ($entity instanceof ContentEntityInterface && !$entity instanceof PathAliasInterface && $this->graphs->any()) {
      $this->queue->addEmbedded($entity);
    }
  }

  /**
   * Implements hook_entity_revision_delete().
   *
   * Deleting the newest revision of an entity changes the revision states of the other revisions.
   */
  #[Hook('entity_revision_delete')]
  public function revisionDelete(EntityInterface $entity): void {
    $this->changed($entity);
  }

  private function changed(EntityInterface $entity): void {
    if (\in_array($entity->getEntityTypeId(), ['path_alias', 'redirect'], TRUE)) {
      $this->inboundPaths->reset();
    }
    // Config is not in the entity source of the graph, so there is nothing to build for config.
    if (!$entity instanceof ContentEntityInterface || !$this->graphs->any()) {
      return;
    }
    if (!$entity instanceof PathAliasInterface) {
      $id = $entity->id();
      if (\is_int($id) || \is_string($id)) {
        $this->queue->add(Bridge\Entity\EntityId::of($entity->getEntityTypeId(), $id));
      }
      return;
    }

    $paths = [$entity->getPath()];
    $original = $entity->getOriginal();
    if ($original instanceof PathAliasInterface) {
      $paths[] = $original->getPath();
    }
    foreach (\array_unique($paths) as $path) {
      $owner = $this->entityOf($path);
      if ($owner !== NULL) {
        $this->queue->add($owner);
      }
    }
  }

  /**
   * Gets the entity whose canonical page is the path (`/node/12`), or NULL.
   *
   * @phpstan-return \Dpi\Graph\Bridge\Drupal\Entity\EntityId|null
   */
  private function entityOf(string $path): ?Bridge\Entity\EntityId {
    $url = $this->pathValidator->getUrlIfValidWithoutAccessCheck($path);
    if ($url === FALSE || !$url->isRouted() || \preg_match('/^entity\.([^.]+)\.canonical$/', $url->getRouteName(), $matches) !== 1) {
      return NULL;
    }
    $id = $url->getRouteParameters()[$matches[1]] ?? NULL;

    return \is_scalar($id) && (string) $id !== '' ? Bridge\Entity\EntityId::of($matches[1], (string) $id) : NULL;
  }

}
