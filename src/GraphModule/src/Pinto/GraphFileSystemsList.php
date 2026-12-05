<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Pinto\Attribute\Definition;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\List\ObjectListInterface;
use Pinto\List\ObjectListTrait;

/**
 * Lists the theme objects of the File systems page.
 *
 * GraphFileSystemsController uses the theme objects. The template of each case is the case value with hyphens, in
 * templates/.
 *
 * @internal
 */
#[Slots(bindPromotedProperties: TRUE)]
enum GraphFileSystemsList: string implements ObjectListInterface {

  use ObjectListTrait;

  #[Definition(GraphFileSystems::class)]
  case FileSystems = 'graph_file_systems';

  public function templateDirectory(): string {
    return '@graph/templates';
  }

  public function cssDirectory(): string {
    // Pinto requires the module path under DRUPAL_ROOT, not __DIR__. The module is a symlink to src/GraphModule in the
    // monorepo, and __DIR__ is the real path, outside DRUPAL_ROOT.
    return \DRUPAL_ROOT . '/' . \Drupal::moduleHandler()->getModule('graph')->getPath() . '/css';
  }

  public function jsDirectory(): string {
    throw new \LogicException('The File systems page objects have no scripts.');
  }

}
