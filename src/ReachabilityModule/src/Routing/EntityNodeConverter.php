<?php

declare(strict_types=1);

namespace Drupal\reachability\Routing;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\ParamConverter\ParamConverterInterface;
use Symfony\Component\Routing\Route;

/**
 * Converts the entity of a route to the node of the entity.
 *
 * @internal
 */
final readonly class EntityNodeConverter implements ParamConverterInterface {

  /**
   * Gets the node of an entity: a config entity node for a config entity, else an entity node.
   */
  public static function node(ContentEntityInterface|ConfigEntityInterface $entity): Node\NodeInterface {
    return $entity instanceof ConfigEntityInterface ? Bridge\Node\DrupalConfigEntityNode::fromEntity($entity) : Bridge\Node\DrupalEntityNode::fromEntity($entity);
  }

  /**
   * {@inheritdoc}
   *
   * $value is the name of the parameter that stores the entity. $defaults contains the route defaults, with the
   * parameters before the node already converted.
   *
   * @phpstan-param string $name
   * @phpstan-param array<string, mixed> $defaults
   */
  public function convert($value, $definition, $name, array $defaults): ?Node\NodeInterface {
    $entity = \is_string($value) ? $defaults[$value] ?? NULL : NULL;

    return $entity instanceof ContentEntityInterface || $entity instanceof ConfigEntityInterface ? self::node($entity) : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function applies($definition, $name, Route $route): bool {
    return \is_array($definition) && ($definition['type'] ?? NULL) === self::class;
  }

}
