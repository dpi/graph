<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Node;
use Drupal\graph\Settings\Event\CollectPresetsEvent;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Chooses the Graph tab settings for a graph node.
 *
 * The presets that match the node are collected with CollectPresetsEvent, and the preset with the lowest weight is
 * used. With no matching preset, the defaults are used (Preset::defaults()).
 *
 * The preset conditions check the node props. The node props come from the graph in the default connection, and are
 * loaded only when a listener asks for them.
 */
final class GraphPresets {

  /**
   * The settings used when no preset is chosen, once built.
   */
  private ?Preset $defaults = NULL;

  /**
   * @param \Symfony\Contracts\EventDispatcher\EventDispatcherInterface $eventDispatcher
   *   Dispatches CollectPresetsEvent.
   * @param \Closure(): \Dpi\Graph\GraphStoreInterface $graph
   *   The graph in the default connection, built only when a listener asks for the node props.
   */
  public function __construct(
    private readonly EventDispatcherInterface $eventDispatcher,
    #[AutowireServiceClosure(GraphStoreInterface::class)]
    private readonly \Closure $graph,
  ) {
  }

  /**
   * Gets the Graph tab settings for a node.
   *
   * The collected preset with the lowest weight is used, else the defaults.
   */
  public function for(Node\NodeInterface $node): Preset {
    $loadProps = fn () => ($this->graph)()->loadNode($node->id())?->props;

    return $this->eventDispatcher->dispatch(new CollectPresetsEvent($node, $loadProps))->first()
      ?? ($this->defaults ??= Preset::defaults());
  }

}
