<?php

declare(strict_types=1);

namespace Drupal\reachability\Report\Controller;

use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Ui\Tab\GraphTabBuilder;
use Drupal\reachability\Report as Reports;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Builds the Used by page of a URL of a report.
 *
 * @internal
 */
final readonly class UsedByController implements ContainerInjectionInterface {

  /**
   * The class of the element of the page that a panel shows, and of the skeleton of the panel.
   *
   * The tables in the element have columns of a fixed width (reachability-report.css).
   */
  public const USED_BY_CLASS = 'reachability-used-by';

  public function __construct(
    private Reports\UrlHistories $histories,
    private GraphStoreInterface $graph,
    private GraphPresets $presets,
    private GraphTabBuilder $graphTab,
    private GraphEntities $entities,
    #[Autowire(service: 'logger.channel.reachability')]
    private LoggerInterface $logger,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);

    return $controller;
  }

  /**
   * Gets the id of the element of the page that a report row loads into its panel.
   */
  public static function id(string $hash): string {
    return 'reachability-used-by-' . $hash;
  }

  /**
   * Builds the page.
   *
   * The Links report lists what uses the remote node of the URL. The Media report lists what uses each media item of
   * the URL, under the media item when there is more than one. A media item the user cannot view is left out.
   *
   * @phpstan-return array<string, mixed>
   *
   * @throws \Symfony\Component\HttpKernel\Exception\NotFoundHttpException
   *   When the URL is not a URL of the report.
   *
   * @see \Drupal\reachability\Routing\ReportRouteEnhancer
   */
  public function __invoke(Reports\ReachabilityReport $report, ?Reports\ReportUrl $url = NULL): array {
    $url ??= throw new NotFoundHttpException();
    $ids = match ($report) {
      Reports\ReachabilityReport::Links => [$url->remote],
      Reports\ReachabilityReport::Media => \array_map(Id\NodeId::of(...), $this->histories->origins($url->hash, $report)),
    };
    try {
      $sections = $this->sections(\array_filter($ids));
      $empty = match ($report) {
        Reports\ReachabilityReport::Links => new TranslatableMarkup('The URL is not in the graph.'),
        Reports\ReachabilityReport::Media => new TranslatableMarkup('No media item of the URL is in the graph.'),
      };
    }
    catch (\Exception $e) {
      $this->logger->warning('The Used by page of @url could not read the graph: @message', [
        '@url' => $url->url,
        '@message' => $e->getMessage(),
      ]);
      $sections = [];
      $empty = new TranslatableMarkup('The graph cannot be read. The error is in the log. If the graph was never built, build the graph with <code>dr graph:seed</code>.');
    }

    return [
      '#type' => 'container',
      '#attributes' => ['id' => self::id($url->hash), 'class' => [self::USED_BY_CLASS]],
      'content' => $sections === [] ? ['#markup' => $empty] : $sections,
      // The graph changes without invalidating any cache tag.
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Builds a section of what uses each node that the user can view.
   *
   * A section has a heading with the node label when there is more than one section.
   *
   * @phpstan-param array<int, \Dpi\Graph\Id\NodeId> $ids
   * @phpstan-return list<array<string, mixed>>
   *
   * @throws \Exception
   *   When the graph cannot be read, such as a graph never built, which has no schema.
   */
  private function sections(array $ids): array {
    $nodes = [];
    foreach ($ids as $id) {
      $node = $this->graph->loadNode($id);
      if ($node !== NULL && $this->entities->viewable($node->node)) {
        $nodes[] = $node;
      }
    }

    $sections = [];
    foreach ($nodes as $node) {
      $sections[] = [
        'heading' => \count($nodes) > 1 ? ['#type' => 'html_tag', '#tag' => 'h3', 'label' => $this->entities->link($node->node, $node->props)] : [],
        'section' => ($this->graphTab->usedBy($node->node, $this->presets->for($node->node)))(),
      ];
    }

    return $sections;
  }

}
