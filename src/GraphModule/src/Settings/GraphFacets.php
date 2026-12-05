<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\DependencyInjection;
use Dpi\Graph\Filter;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\graph\Entity\Graph;

/**
 * Lists the facets the Graph tab offers as anchors and carriers.
 *
 * The facets (Facet) also label the nodes. The facets come from the sources of the default graph
 * (FacetProviderInterface) and from the features the default graph enables (CollectFacetsEvent). A type of node the
 * graph cannot have is not offered. Without a default graph, or when the default graph has no sources, the facets come
 * from every source and from every feature that any graph enables.
 *
 * Facets with the same selector, from two sources or two features, are merged into one facet with the narrower facets
 * of both.
 */
final class GraphFacets {

  /**
   * The facets, once collected.
   */
  private ?Source\Facet\Facets $facets = NULL;

  public function __construct(
    // The source locator, GraphServiceRegistrar::SOURCES.
    private readonly DependencyInjection\GraphSourceLocator $locator,
    private readonly Bridge\Source\EntityGraphDispatcherLocator $dispatchers,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly EntityTypeBundleInfoInterface $bundleInfo,
  ) {
  }

  /**
   * Gets the facets sorted by label.
   *
   * The narrower facets of each facet stay in the order suggested.
   */
  public function all(): Source\Facet\Facets {
    if ($this->facets !== NULL) {
      return $this->facets;
    }

    $graph = $this->defaultGraph();
    $names = $graph !== NULL && $graph->sources() !== [] ? $graph->sources() : $this->locator->names();
    $collect = function () use ($names): Source\Facet\Facets {
      $facets = new Source\Facet\Facets();
      foreach ($names as $name) {
        try {
          $source = $this->locator->get($name);
        }
        catch (\Throwable) {
          continue;
        }
        if ($source instanceof Source\Facet\FacetProviderInterface) {
          $facets = $facets->with($source->facets());
        }
      }

      return $facets;
    };
    $facets = $graph === NULL ? $collect() : $this->dispatchers->in($graph->connection(), $graph->namespace(), $collect);

    return $this->facets = $facets->merged()->sorted();
  }

  /**
   * Gets the facets that match a node with the given props, broadest first.
   *
   * The facet for the type comes before the facet for the bundle.
   *
   * @phpstan-param \Dpi\Graph\Props\PropsInterface|array<mixed> $props
   */
  public function trail(Props\PropsInterface|array $props): Source\Facet\Facets {
    return $this->all()->trail($props);
  }

  /**
   * Finds the facet with exactly this selector.
   *
   * The broader facets come first, then the facet itself. The result is empty when no facet has the selector.
   */
  public function find(Filter\Selector $selector): Source\Facet\Facets {
    return $this->all()->find($selector);
  }

  /**
   * Gets the label of a type.
   *
   * The facet label is used, else the entity type label, else the type.
   */
  public function label(string $type): string {
    return $this->find(Filter\Selector::ofProps(['type' => $type]))->first()?->label() ?? (string) ($this->entityType($type)?->getLabel() ?? $type);
  }

  /**
   * Gets the label of a bundle.
   *
   * The facet label is used, else the entity bundle label, else the bundle.
   */
  public function bundleLabel(string $type, string $bundle): string {
    $facet = $this->find(Filter\Selector::ofProps(['type' => $type, 'bundle' => $bundle]))->last();
    if ($facet !== NULL) {
      return $facet->label();
    }
    $label = $this->bundleInfo->getBundleInfo($type)[$bundle]['label'] ?? NULL;

    return \is_scalar($label) || $label instanceof \Stringable ? (string) $label : $bundle;
  }

  /**
   * Gets the label that says what a node is.
   */
  public function nodeLabel(Props\PropsInterface $props): string {
    $type = $props->string('type') ?? '';
    if ($type !== '') {
      $bundle = $props->string('bundle') ?? '';

      return $bundle === '' ? $this->label($type) : \sprintf('%s (%s)', $this->bundleLabel($type, $bundle), $this->label($type));
    }
    $trail = $this->trail($props)->toArray();
    $facet = \array_pop($trail);
    if ($facet === NULL) {
      return '';
    }
    $broader = \array_pop($trail);

    return $broader === NULL ? $facet->label() : \sprintf('%s (%s)', $facet->label(), $broader->label());
  }

  /**
   * Gets the label of a selector.
   */
  public function selectorLabel(Filter\Selector $selector): string {
    $trail = $this->find($selector)->toArray();
    $facet = \array_pop($trail);
    if ($facet === NULL) {
      return GraphSelectors::format($selector);
    }
    $broader = \array_pop($trail);

    return $broader === NULL ? $facet->pluralLabel() : \sprintf('%s (%s)', $facet->pluralLabel(), $broader->label());
  }

  /**
   * Clears the collected facets after a change to the node types a graph can have.
   */
  public function reset(): void {
    $this->facets = NULL;
  }

  private function defaultGraph(): ?Graph {
    $id = $this->configFactory->get('graph.settings')->get('default-graph');
    $graph = \is_string($id) && $id !== '' ? $this->entityTypeManager->getStorage('graph')->load($id) : NULL;

    return $graph instanceof Graph ? $graph : NULL;
  }

  private function entityType(string $type): ?EntityTypeInterface {
    return $this->entityTypeManager->getDefinition($type, FALSE);
  }

}
