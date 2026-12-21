<?php

declare(strict_types=1);

namespace Drupal\graph\Settings;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Routing\RequestContext;

/**
 * Reads the module settings from graph.settings.
 *
 * The settings cover:
 * - how much the Graph tab profiles the queries (GraphProfiling).
 * - whether the Graph tab shows the node props.
 * - whether the Graph tab lists the nodes of missing entities.
 * - how the map is displayed.
 * - the base URLs the site is reached at.
 * - how the module buttons show what they do (GraphButtonStyle).
 *
 * What the Graph tab lists, and whether the Graph tab shows the map, come from the preset of the node (GraphPresets).
 *
 * Each setting is read from config when requested, so a change saved during the request is seen.
 */
final class GraphSettings {

  /**
   * The most hops a request to the map endpoint (graph.neighborhood) can ask for.
   *
   * The hops settings are also kept within this limit.
   */
  public const NEIGHBORHOOD_MAX_HOPS = 15;

  /**
   * The most nodes in one response of the map endpoint.
   */
  public const NEIGHBORHOOD_MAX_NODES = 400;

  /**
   * How much of the query profile the Graph tab shows.
   */
  public GraphProfiling $profiling {
    get => GraphProfiling::tryFrom(\is_string($this->config()->get('profiling')) ? $this->config()->get('profiling') : '') ?? GraphProfiling::Totals;
  }

  /**
   * Whether the Graph tab shows the node props, as stored in the graph, in a table.
   */
  public bool $nodePropertiesEnabled {
    get => $this->config()->get('node-properties') !== FALSE;
  }

  /**
   * Whether the Graph tab shows the edges out of the node and into the node, with the edge props, in a table.
   */
  public bool $edgePropertiesEnabled {
    get => $this->config()->get('edge-properties') !== FALSE;
  }

  /**
   * Whether the Graph tab lists the nodes of entities that no longer exist.
   *
   * An entity is missing when the entity was deleted after the graph was built, or when the `missing-entities` feature
   * stores a reference to an entity that does not exist. Enabled, such a node is listed by entity type and id, for
   * example `Media 12 (missing)`. Disabled, such a node is counted as not listed. Default: enabled.
   */
  public bool $missingEntitiesListed {
    get => $this->config()->get('list-missing-entities') !== FALSE;
  }

  /**
   * Whether the counts in the label of the Graph tab on an entity show as badges instead of in brackets.
   *
   * The preset of the entity decides which counts are shown.
   */
  public bool $tabCountBadgesEnabled {
    get => $this->config()->get('tab-count-badges') === TRUE;
  }

  /**
   * Whether the UI beyond config management is enabled, as chosen on the Settings page.
   *
   * The graph.ui parameter overrides the choice (GraphUiPass).
   */
  public bool $uiEnabled {
    get => $this->config()->get('ui') !== FALSE;
  }

  /**
   * How many hops out from the entity the map on the Graph tab shows at first.
   */
  public int $neighborhoodHops {
    get => self::hops($this->config()->get('neighborhood.hops'), 1);
  }

  /**
   * Whether the map on the Graph tab has an Expand button.
   *
   * Expand loads more hops around the node of the page, which can be many nodes at once on a large graph. When Expand
   * is disabled, clicking a node still expands the map around that node.
   */
  public bool $mapExpandEnabled {
    get => $this->config()->get('neighborhood.buttons.expand.enabled') !== FALSE;
  }

  /**
   * Whether Ctrl or Cmd and click on a map node opens the graph of the node in place (soft navigation).
   *
   * With soft navigation, htmx replaces the page around the map, pushes the page URL, and the map is redrawn around the
   * node. Without soft navigation, the browser loads the graph of the node as a new page.
   */
  public bool $mapSoftNavigationEnabled {
    get => $this->config()->get('neighborhood.soft-navigation') !== FALSE;
  }

  /**
   * How many more hops each click of the Expand button on the map shows.
   */
  public int $neighborhoodExpand {
    get => self::hops($this->config()->get('neighborhood.expand'), 1);
  }

  /**
   * How the map on the Graph tab lays out the nodes.
   */
  public GraphMapLayout $mapLayout {
    get => GraphMapLayout::tryFrom(\is_string($this->config()->get('neighborhood.layout')) ? $this->config()->get('neighborhood.layout') : '') ?? GraphMapLayout::ForceAtlas2;
  }

  /**
   * How the module buttons show what they do: an icon, a text label, or both.
   */
  public GraphButtonStyle $buttonStyle {
    get => GraphButtonStyle::tryFrom(\is_string($this->config()->get('button-style')) ? $this->config()->get('button-style') : '') ?? GraphButtonStyle::IconText;
  }

  /**
   * The base URLs the site is reached at, apart from the base URL Drupal uses to build URLs.
   *
   * @var list<string>
   */
  public array $baseUrls {
    get => self::strings($this->config()->get('base-urls'));
  }

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
  ) {
  }

  /**
   * Builds the registry of site base URLs.
   *
   * The base URL Drupal uses to build URLs comes first, then the base URLs from the settings. The base URLs are read
   * when first needed.
   */
  public function siteUrls(RequestContext $context, Bridge\Url\InboundPaths $inbound): Bridge\Url\SiteUrls {
    return Bridge\Url\SiteUrls::create($context, $this->configFactory, fn (): array => $this->baseUrls, $inbound);
  }

  private function config(): ImmutableConfig {
    return $this->configFactory->get('graph.settings');
  }

  /**
   * Gets a number of hops from config, kept within the map endpoint limit, or the default.
   */
  private static function hops(mixed $value, int $default): int {
    return \is_int($value) ? \clamp($value, 1, self::NEIGHBORHOOD_MAX_HOPS) : $default;
  }

  /**
   * @return list<string>
   *   The strings in a config list.
   */
  private static function strings(mixed $value): array {
    return \is_array($value) ? \array_filter($value, 'is_string') |> \array_values(...) : [];
  }

}
