<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\ParamConverter;

use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Drupal\Core\Form\EnforcedResponseException;
use Drupal\Core\ParamConverter\ParamConverterInterface;
use Drupal\Core\Routing\LocalRedirectResponse;
use Drupal\graph\Ui\Redirect\GraphNodeRedirectInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Route;

/**
 * Upcasts a graph node id in a path to the node.
 *
 * Routes use the converter with `type: Drupal\graph\Ui\ParamConverter\GraphNodeConverter`, for ids such as
 * `drupal:entity:node:12`. The node is loaded from the graph in the default connection and built from the stored props,
 * so a file on disk has a uri.
 *
 * An id is not found when the graph has no such node, when no node can be built from the stored props, or when the
 * graph cannot be read. For example, a graph that was never built has no schema. An error of reading the graph is
 * logged.
 *
 * A node redirects to the URL nominated by the first graph.node_redirect service (GraphNodeRedirectInterface). For
 * example, the node of an entity redirects to the Graph tab of the entity. The redirect keeps the request query. The
 * soft navigation request (GraphMap) lists the assets the page already has (htmx, `ajax_page_state`), so the Graph tab
 * then adds only the missing assets.
 *
 * @internal
 */
final readonly class GraphNodeConverter implements ParamConverterInterface {

  /**
   * @param \Closure(): \Dpi\Graph\GraphStoreInterface $graph
   *   The graph in the default connection, built only when a value is converted. The routes are built with the
   *   converter, and building the routes must not need the default connection to be reachable.
   * @param iterable<\Drupal\graph\Ui\Redirect\GraphNodeRedirectInterface> $redirects
   *   The graph.node_redirect services, by priority.
   * @param \Symfony\Component\HttpFoundation\RequestStack|null $requestStack
   *   The request stack, for the query a redirect keeps. Without a request stack, a redirect has only the query of the
   *   redirect URL.
   * @param string|null $defaultConnection
   *   The default connection, or NULL when there is none.
   * @param \Psr\Log\LoggerInterface|null $logger
   *   Logs a graph that cannot be read.
   */
  public function __construct(
    #[AutowireServiceClosure(GraphStoreInterface::class)]
    private \Closure $graph,
    #[AutowireIterator(GraphNodeRedirectInterface::TAG)]
    private iterable $redirects,
    private ?RequestStack $requestStack = NULL,
    #[Autowire('%graph.default_connection%')]
    private ?string $defaultConnection = NULL,
    #[Autowire(service: 'logger.channel.graph')]
    private ?LoggerInterface $logger = NULL,
  ) {
  }

  /**
   * {@inheritdoc}
   *
   * $value is the node id, from the path.
   *
   * @phpstan-param string $name
   * @phpstan-param array<string, mixed> $defaults
   */
  public function convert($value, $definition, $name, array $defaults): ?Node\NodeInterface {
    if ($this->defaultConnection === NULL || !\is_string($value) || $value === '') {
      return NULL;
    }
    try {
      $node = ($this->graph)()->loadNode(Id\NodeId::of($value))?->node;
    }
    catch (\InvalidArgumentException) {
      return NULL;
    }
    catch (\Exception $e) {
      $this->logger?->warning('The node @node could not be read from the graph: @message', [
        '@node' => $value,
        '@message' => $e->getMessage(),
      ]);

      return NULL;
    }
    if ($node === NULL) {
      return NULL;
    }
    foreach ($this->redirects as $redirect) {
      $url = $redirect->redirect($node);
      if ($url !== NULL) {
        // Use the raw query string of the request, not the parsed query bag. AjaxPageState expands the page state
        // libraries in the query bag.
        $target = $url->toString();
        $query = $this->requestStack?->getCurrentRequest()?->getQueryString();
        throw new EnforcedResponseException(new LocalRedirectResponse($query === NULL ? $target : $target . (\str_contains($target, '?') ? '&' : '?') . $query));
      }
    }

    return $node;
  }

  /**
   * {@inheritdoc}
   */
  public function applies($definition, $name, Route $route): bool {
    return \is_array($definition) && ($definition['type'] ?? NULL) === self::class;
  }

}
