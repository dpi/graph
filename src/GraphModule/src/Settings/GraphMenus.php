<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Source;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\graph\Entity\Graph;

/**
 * Finds the graphs that have the menu source, for the Menus page.
 */
final readonly class GraphMenus {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
  ) {
  }

  /**
   * Gets the graphs that have the menu source.
   *
   * @return array<string, \Drupal\graph\Entity\Graph>
   *   The graphs, keyed by id, sorted by label, the same as on the Graphs page.
   */
  public function graphs(): array {
    $source = Source\AsGraphSource::nameOf(Bridge\Source\MenuGraphSource::class);
    $graphs = [];
    foreach ($this->entityTypeManager->getStorage('graph')->loadMultiple() as $id => $graph) {
      if ($graph instanceof Graph && $graph->hasSource($source)) {
        $graphs[(string) $id] = $graph;
      }
    }
    \uasort($graphs, [Graph::class, 'sort']);

    return $graphs;
  }

  /**
   * Checks access to the Menus page.
   *
   * The Menus page is available when at least one graph has the menu source.
   */
  public function access(): AccessResultInterface {
    return AccessResult::allowedIf($this->graphs() !== [])
      ->addCacheTags($this->entityTypeManager->getDefinition('graph')->getListCacheTags());
  }

}
