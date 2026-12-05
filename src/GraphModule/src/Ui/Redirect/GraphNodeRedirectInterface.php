<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Redirect;

use Dpi\Graph\Node;
use Drupal\Core\Url;

/**
 * Nominates a URL that the page of a graph node (graph.node) redirects to.
 *
 * An implementing service is tagged graph.node_redirect when the service is autoconfigured (`autoconfigure: true`).
 * The first service to return a URL, by tag priority, wins. When no service returns a URL, the page of the node is
 * shown.
 */
interface GraphNodeRedirectInterface {

  public const TAG = 'graph.node_redirect';

  /**
   * Gets the URL the page of a node redirects to, or NULL to show the page.
   */
  public function redirect(Node\NodeInterface $node): ?Url;

}
