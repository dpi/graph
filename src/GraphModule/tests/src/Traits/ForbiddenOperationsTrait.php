<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Traits;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Session\AccountInterface;

/**
 * Forbids an operation on the entities a Kernel test names.
 *
 * The operation is forbidden whatever the user permissions, the same way a module could forbid it.
 *
 * The test class implements hook_entity_access(), as the #[Hook] methods of a Kernel test are hooks, so no test module
 * is needed. Nothing is forbidden until the test calls forbid().
 */
trait ForbiddenOperationsTrait {

  /**
   * The forbidden entities, keyed by operation, each as "entity_type:id".
   *
   * @var array<string, list<string>>
   */
  private array $forbiddenOperations = [];

  /**
   * Implements hook_entity_access().
   */
  #[Hook('entity_access')]
  public function forbiddenOperationsEntityAccess(EntityInterface $entity, string $operation, AccountInterface $account): AccessResultInterface {
    $entities = $this->forbiddenOperations[$operation] ?? [];
    // The hook runs in every test method of the test class. Until the test forbids the operation, the hook adds
    // nothing, not even to the cacheability of the result.
    if ($entities === []) {
      return AccessResult::neutral();
    }

    return AccessResult::forbiddenIf(\in_array($entity->getEntityTypeId() . ':' . $entity->id(), $entities, TRUE))->setCacheMaxAge(0);
  }

  /**
   * Forbids an operation on the given entities.
   */
  protected function forbid(string $operation, EntityInterface ...$entities): void {
    $this->forbiddenOperations[$operation] = \array_values(\array_map(static fn (EntityInterface $entity): string => $entity->getEntityTypeId() . ':' . $entity->id(), $entities));
  }

}
