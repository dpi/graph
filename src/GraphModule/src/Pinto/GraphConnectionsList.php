<?php

declare(strict_types=1);

namespace Drupal\graph\Pinto;

use Pinto\Attribute\Definition;
use Pinto\Attribute\ObjectType\Slots;
use Pinto\List\ObjectListInterface;
use Pinto\List\ObjectListTrait;

/**
 * Lists the theme objects of the connection and graph pages.
 *
 * The pages are the Connections page (GraphConnectionsController), the Namespaces page of a connection
 * (GraphNamespacesForm) and the Graphs page (GraphListBuilder). The template of each case is the case value with
 * hyphens, in templates/.
 *
 * @internal
 */
#[Slots(bindPromotedProperties: TRUE)]
enum GraphConnectionsList: string implements ObjectListInterface {

  use ObjectListTrait;

  #[Definition(GraphConnectionExamples::class)]
  case Examples = 'graph_connection_examples';

  #[Definition(GraphRadioLabel::class)]
  case RadioLabel = 'graph_radio_label';

  #[Definition(GraphConnectionDsn::class)]
  case Dsn = 'graph_connection_dsn';

  #[Definition(GraphNamespaceCount::class)]
  case NamespaceCount = 'graph_namespace_count';

  #[Definition(GraphNamespaceButton::class)]
  case NamespaceButton = 'graph_namespace_button';

  public function templateDirectory(): string {
    return '@graph/templates';
  }

  public function cssDirectory(): string {
    // Pinto requires the module path under DRUPAL_ROOT, not __DIR__. The module is a symlink to src/GraphModule in the
    // monorepo, and __DIR__ is the real path, outside DRUPAL_ROOT.
    return \DRUPAL_ROOT . '/' . \Drupal::moduleHandler()->getModule('graph')->getPath() . '/css';
  }

  public function jsDirectory(): string {
    throw new \LogicException('The Connections, Namespaces and Graphs page objects have no scripts.');
  }

}
