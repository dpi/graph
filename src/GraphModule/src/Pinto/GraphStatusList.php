<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Pinto\Attribute\Definition;
use Pinto\Attribute\DependencyOn;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\List\ObjectListInterface;
use Pinto\List\ObjectListTrait;

/**
 * Lists the theme objects of the Status page (GraphStatusController).
 *
 * The template of each case is the case value with hyphens, in templates/.
 *
 * @internal
 */
#[Slots(bindPromotedProperties: TRUE)]
enum GraphStatusList: string implements ObjectListInterface {

  use ObjectListTrait;

  #[Definition(GraphStatusIndicator::class)]
  #[DependencyOn(dependency: 'core/drupal')]
  case Indicator = 'graph_status_indicator';

  #[Definition(GraphStatus::class)]
  #[DependencyOn(dependency: 'core/htmx')]
  case Status = 'graph_status';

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
