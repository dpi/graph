<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Props;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\graph\Display\GraphEntities;

/**
 * Finds the pages of the entities that the reports list.
 *
 * @internal
 */
final readonly class EntityPages {

  /**
   * How many items have their entities loaded at a time.
   */
  private const CHUNK = 100;

  public function __construct(
    private GraphEntities $entities,
    private EntityTypeManagerInterface $entityTypeManager,
    private FileUrlGeneratorInterface $fileUrlGenerator,
  ) {
  }

  /**
   * Loads the entities of the items, then yields each item.
   *
   * The entities are loaded a chunk of items at a time, with one load per entity type. So view() and edit() do not
   * load each entity separately, and an export of every entry does not load every entity at once.
   *
   * @param list<T> $items
   *   The items, such as the file entity nodes of a report page.
   * @param \Closure(T): iterable<\Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode> $nodes
   *   Gets the entity nodes of an item.
   *
   * @return \Generator<int, T>
   *   The items, in the same order.
   *
   * @template T
   */
  public function loaded(array $items, \Closure $nodes): \Generator {
    foreach (\array_chunk($items, self::CHUNK) as $chunk) {
      $entityIds = [];
      foreach ($chunk as $item) {
        foreach ($nodes($item) as $node) {
          $entityIds[] = $node->drupalEntity;
        }
      }
      foreach (Bridge\Entity\EntityIdSet::of($entityIds)->byType() as $entityTypeId => $ids) {
        if ($this->entityTypeManager->hasDefinition($entityTypeId)) {
          $this->entityTypeManager->getStorage($entityTypeId)->loadMultiple($ids);
        }
      }
      foreach ($chunk as $item) {
        yield $item;
      }
    }
  }

  /**
   * Gets the page that shows the entity of a node.
   *
   * @return \Drupal\Core\Url|null
   *   The entity page, such as the page of a media item. For a file entity without an entity page, the URL of the
   *   file, when the user can download the file. NULL when the entity has no page, or the user cannot view the entity.
   */
  public function view(Bridge\Node\DrupalEntityNode $node, Props\NodePropsInterface $props): ?Url {
    $url = $this->entities->url($node, $props);
    if ($url !== NULL || !$this->entityTypeManager->hasDefinition($node->drupalEntity->entityTypeId)) {
      return $url;
    }
    // The storage keeps loaded entities, so an entity that loaded() loaded is not loaded again.
    $entity = $this->entityTypeManager->getStorage($node->drupalEntity->entityTypeId)->load($node->drupalEntity->id);

    return $entity instanceof FileInterface && $entity->access('download') ? $this->fileUrlGenerator->generate((string) $entity->getFileUri()) : NULL;
  }

  /**
   * Gets the edit form of the entity of a node.
   *
   * @return \Drupal\Core\Url|null
   *   The edit form. NULL when the entity has no edit form, or the user cannot view and update the entity.
   */
  public function edit(Bridge\Node\DrupalEntityNode $node): ?Url {
    return $this->entities->editUrl($node);
  }

}
