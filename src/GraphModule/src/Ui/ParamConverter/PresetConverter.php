<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\ParamConverter;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Drupal\Core\Config\Entity\ConfigEntityInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\ParamConverter\ParamConverterInterface;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Settings\Preset;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\Routing\Route;

/**
 * Passes the Graph tab settings for the route node to the controller.
 *
 * Routes use the converter with `type: Drupal\graph\Ui\ParamConverter\PresetConverter`. The value is the Preset that
 * GraphPresets::for() chooses for the node.
 *
 * The `preset` route default names the parameter that stores the node. That parameter is listed before the preset in
 * the route parameters, so the node is converted first. The parameter value is one of:
 * - a node (GraphNodeConverter).
 * - an entity. The preset is chosen for the node of the entity.
 * - a node id, loaded from the graph in the default connection. An id of a node that is not in the graph is not found.
 *
 * @internal
 */
final readonly class PresetConverter implements ParamConverterInterface {

  /**
   * The route default and the parameter name for the preset.
   */
  public const PARAMETER = 'preset';

  /**
   * @param \Drupal\graph\Settings\GraphPresets $presets
   *   Chooses the preset.
   * @param \Closure(): \Dpi\Graph\GraphStoreInterface $graph
   *   The graph in the default connection, built only when an id is converted. The routes are built with the
   *   converter, and building the routes must not need the default connection to be reachable.
   * @param string|null $defaultConnection
   *   The default connection, or NULL when there is none.
   */
  public function __construct(
    private GraphPresets $presets,
    #[AutowireServiceClosure(GraphStoreInterface::class)]
    private \Closure $graph,
    #[Autowire('%graph.default_connection%')]
    private ?string $defaultConnection = NULL,
  ) {
  }

  /**
   * {@inheritdoc}
   *
   * $value is the name of the parameter that stores the node. $defaults contains the route defaults, with the parameters
   * before the preset already converted.
   *
   * @phpstan-param string $name
   * @phpstan-param array<string, mixed> $defaults
   */
  public function convert($value, $definition, $name, array $defaults): ?Preset {
    if ($this->defaultConnection === NULL) {
      return NULL;
    }

    $subject = \is_string($value) ? $defaults[$value] ?? NULL : NULL;
    $node = match (TRUE) {
      $subject instanceof Node\NodeInterface => $subject,
      $subject instanceof ContentEntityInterface => Bridge\Node\DrupalEntityNode::fromEntity($subject),
      $subject instanceof ConfigEntityInterface => Bridge\Node\DrupalConfigEntityNode::fromEntity($subject),
      \is_string($subject) && $subject !== '' => $this->load($subject),
      default => NULL,
    };

    return $node === NULL ? NULL : $this->presets->for($node);
  }

  /**
   * {@inheritdoc}
   */
  public function applies($definition, $name, Route $route): bool {
    return \is_array($definition) && ($definition['type'] ?? NULL) === self::class;
  }

  /**
   * Loads a node by id from the graph in the default connection.
   *
   * NULL is returned when the graph has no node with the id.
   */
  private function load(string $id): ?Node\NodeInterface {
    try {
      return ($this->graph)()->loadNode(Id\NodeId::of($id))?->node;
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
  }

}
