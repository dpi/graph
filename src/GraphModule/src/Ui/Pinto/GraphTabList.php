<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto;

use Pinto\Attribute\Definition;
use Pinto\Attribute\DependencyOn;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\List\ObjectListInterface;
use Pinto\List\ObjectListTrait;

/**
 * Lists the Graph tab theme objects (GraphController).
 *
 * The theme objects are the page, each of the two sections, the link to the graph of a listed node, the timing of a
 * query, the path of a usage, a badge, and the map. The template of each case is the case value with hyphens, in
 * templates/.
 *
 * @internal
 */
#[Slots(bindPromotedProperties: TRUE)]
enum GraphTabList: string implements ObjectListInterface {

  use ObjectListTrait;

  #[Definition(GraphTab::class)]
  case Tab = 'graph_tab';

  #[Definition(GraphMap::class)]
  #[DependencyOn(dependency: 'core/drupal')]
  #[DependencyOn(dependency: 'core/once')]
  case Map = 'graph_tab_map';

  #[Definition(GraphTabSection::class)]
  case Section = 'graph_tab_section';

  #[Definition(GraphTabNodeLink::class)]
  case NodeLink = 'graph_tab_node_link';

  #[Definition(GraphTabTiming::class)]
  case Timing = 'graph_tab_timing';

  #[Definition(GraphTabPath::class)]
  case Path = 'graph_tab_path';

  #[Definition(GraphTabBadge::class)]
  case Badge = 'graph_tab_badge';

  public function templateDirectory(): string {
    return '@graph/templates';
  }

  public function cssDirectory(): string {
    // Pinto requires the module path under DRUPAL_ROOT, not __DIR__. The module is a symlink to src/GraphModule in the
    // monorepo, and __DIR__ is the real path, outside DRUPAL_ROOT.
    return \DRUPAL_ROOT . '/' . \Drupal::moduleHandler()->getModule('graph')->getPath() . '/css';
  }

  public function jsDirectory(): string {
    return \DRUPAL_ROOT . '/' . \Drupal::moduleHandler()->getModule('graph')->getPath() . '/js';
  }

}
