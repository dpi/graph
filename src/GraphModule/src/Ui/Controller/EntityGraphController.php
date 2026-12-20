<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Controller;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\file\FileInterface;
use Drupal\graph\Settings\Preset;
use Drupal\graph\Ui\GraphTabAccess;
use Drupal\graph\Ui\Routing\GraphRouteEnhancer;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows the Graph tab of an entity (entity.<entity_type>.graph).
 *
 * The tab is the Graph tab of the entity node (GraphController), for a content entity or a config entity, with the
 * preset of the node (PresetConverter).
 *
 * @internal
 */
final class EntityGraphController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly GraphController $graph,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    return $controller;
  }

  /**
   * Checks access to the Graph tab of an entity.
   *
   * - The user needs the GraphTabAccess::TAB_OPERATION operation on the entity.
   * - The route checks access to the entity (_entity_access), except for a file, which is checked here.
   * - The entity is read from the route parameter named after the entity type, because the route enhancer has not
   *   run when access is checked outside a request, such as for a URL.
   */
  public function access(RouteMatchInterface $route_match, AccountInterface $account): AccessResultInterface {
    $type = $route_match->getRouteObject()?->getDefault(GraphRouteEnhancer::ENTITY_TYPE);
    $entity = \is_string($type) ? $route_match->getParameter($type) : NULL;

    return match (TRUE) {
      $entity instanceof FileInterface => GraphTabAccess::viewEntity($entity, $account)->andIf($entity->access(GraphTabAccess::TAB_OPERATION, $account, TRUE)),
      $entity instanceof EntityInterface => $entity->access(GraphTabAccess::TAB_OPERATION, $account, TRUE),
      default => AccessResult::neutral(),
    };
  }

  public function title(EntityInterface $entity): TranslatableMarkup {
    return $this->t('Graph of %label', ['%label' => $entity->label() ?? '']);
  }

  /**
   * @phpstan-return array<string, mixed>
   */
  public function __invoke(ContentEntityInterface|ConfigEntityInterface $entity, Preset $preset, Bridge\Revision\RevisionState $revision = Bridge\Revision\RevisionState::Default): array {
    return ($this->graph)($entity instanceof ConfigEntityInterface ? Bridge\Node\DrupalConfigEntityNode::fromEntity($entity) : Bridge\Node\DrupalEntityNode::fromEntity($entity), $preset, $revision);
  }

}
