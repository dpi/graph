<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Pinto;

use Dpi\Graph\Id;
use Drupal\Core\Htmx\Htmx;
use Drupal\Core\Template\Attribute;
use Drupal\Core\Url;
use Drupal\graph\Settings\GraphButtonStyle;
use Drupal\graph\Settings\GraphMapLayout;
use Drupal\graph\Settings\GraphSettings;
use Drupal\pinto\Object\DrupalInvokableSlotsTrait;
use Pinto\Attribute\Asset\Css;
use Pinto\Attribute\Asset\ExternalJs;
use Pinto\Attribute\Asset\Js;
use Pinto\Attribute\ObjectType\Slots;

/**
 * Shows the map at the top of the Graph tab of an entity (graph_tab_map).
 *
 * The map shows the nodes around the entity, drawn by Sigma from the map endpoint (graph.neighborhood).
 *
 * Graphology, Sigma and ForceAtlas2 (in graphology-library) are loaded as browser builds from jsDelivr, at fixed
 * versions, checked by hash (Subresource Integrity). Each library is a global the map script uses: graphology, Sigma,
 * graphologyLibrary. The button icons come from Lucide (icons/lucide, ISC), and graph-tab-map.css draws them in the
 * button colour.
 *
 * With soft navigation, Ctrl or Cmd and click on a node opens the graph of the node in place, using the htmx attributes
 * on the map ($htmx). The page canvas (PAGE) of the new page replaces the current page canvas, and the map is kept by
 * the map id (hx-preserve). The map follows the new page by the page's NEXT element, beside the kept map.
 *
 * @internal
 */
#[Slots(method: 'create', bindPromotedProperties: TRUE)]
#[Css('graph-tab-map.css')]
#[ExternalJs(self::GRAPHOLOGY, attributes: ['integrity' => 'sha384-YdXPUVLFDJ3oITK7LFAPRyzkOcDK06bb7KRaE8GiQyGLsrvHaLS9Ej/lELMC7aCE', 'crossorigin' => 'anonymous'])]
#[ExternalJs(self::SIGMA, attributes: ['integrity' => 'sha384-2BM4IWUXdUSofkFc94Y1PY8U+cZYLJjB+EqQAoA2vfFGBvZK8aVaxEhICqCY4rlq', 'crossorigin' => 'anonymous'])]
#[ExternalJs(self::GRAPHOLOGY_LIBRARY, attributes: ['integrity' => 'sha384-JfW8ehTxF6vKpm17Oz+cpaluYzFMvm6YfXgwbw5Hxzrn0rR6WR+0DDDWPEIv9CtK', 'crossorigin' => 'anonymous'])]
#[Js('graph-tab-map.js', attributes: ['type' => 'module'])]
final class GraphMap {

  use DrupalInvokableSlotsTrait;

  /**
   * The placeholder for the node id in $endpoint.
   */
  public const ID = '__ID__';

  /**
   * The host the map scripts are loaded from.
   */
  public const CDN = 'https://cdn.jsdelivr.net';

  public const GRAPHOLOGY = self::CDN . '/npm/graphology@0.26.0/dist/graphology.umd.min.js';

  public const SIGMA = self::CDN . '/npm/sigma@3.0.3/dist/sigma.min.js';

  public const GRAPHOLOGY_LIBRARY = self::CDN . '/npm/graphology-library@0.8.0/dist/graphology-library.min.js';

  /**
   * The part of the page that soft navigation replaces with the same part of the new page.
   *
   * The part is the page canvas: the core off-canvas page wrapper (off-canvas-page-wrapper.html.twig) around every
   * region of the page.
   */
  public const PAGE = '[data-off-canvas-main-canvas]';

  /**
   * The map id, which soft navigation uses to keep the map (hx-preserve).
   */
  public const HTML_ID = 'graph-map';

  /**
   * The request header by which the map asks for a node's graph page, to open the page in place.
   */
  public const HEADER = 'X-Graph-Map';

  /**
   * The attribute of the element beside the map that has the node and the Focus button label of the page.
   */
  public const NEXT = 'data-graph-map-next';

  /**
   * @param string $endpoint
   *   The URL of the neighborhood of a node (graph.neighborhood), with ID in place of the node id. The map can expand
   *   around any node.
   * @param string $subject
   *   The id of the node the Graph tab is about.
   * @param string $label
   *   The node label, named by the Focus button.
   * @param int $hops
   *   How many hops out the map shows at first.
   * @param bool $expandEnabled
   *   Whether the map has an Expand button. When disabled, clicking a node still expands the map around that node.
   * @param int $expand
   *   How many more hops each Expand shows at first. The user can change the step.
   * @param int $maxHops
   *   The most hops the endpoint shows.
   * @param int $maxNodes
   *   The most nodes the endpoint returns.
   * @param string $layout
   *   How the map lays out the nodes, a GraphMapLayout value.
   * @param string $buttonStyle
   *   How the map buttons show what they do, a GraphButtonStyle value.
   * @param bool $softNavigation
   *   Whether Ctrl or Cmd and click on a node opens the graph of the node in place.
   * @param \Drupal\Core\Template\Attribute $htmx
   *   The htmx attributes of the map, used by soft navigation to swap the page. Empty without soft navigation.
   */
  private function __construct(
    public readonly string $endpoint,
    public readonly string $subject,
    public readonly string $label,
    public readonly int $hops,
    public readonly bool $expandEnabled,
    public readonly int $expand,
    public readonly int $maxHops,
    public readonly int $maxNodes,
    public readonly string $layout,
    public readonly string $buttonStyle,
    public readonly bool $softNavigation,
    public readonly Attribute $htmx,
  ) {
  }

  /**
   * Creates the map around a node.
   *
   * The endpoint is the neighborhood of the node. The hops and nodes are kept within the endpoint limits.
   *
   * @param \Dpi\Graph\Id\NodeId $subject
   *   The node the Graph tab is about.
   * @param string $label
   *   The node label, named by the Focus button.
   * @param int $hops
   *   How many hops out the map shows at first.
   * @param bool $expandEnabled
   *   Whether the map has an Expand button.
   * @param int $expand
   *   How many more hops each Expand shows at first.
   * @param \Drupal\graph\Settings\GraphMapLayout $layout
   *   How the map lays out the nodes.
   * @param \Drupal\graph\Settings\GraphButtonStyle $buttonStyle
   *   How the map buttons show what they do.
   * @param bool $softNavigation
   *   Whether Ctrl or Cmd and click on a node opens the graph of the node in place.
   */
  public static function create(Id\NodeId $subject, string $label, int $hops, bool $expandEnabled, int $expand, GraphMapLayout $layout, GraphButtonStyle $buttonStyle, bool $softNavigation): self {
    return new self(
      endpoint: Url::fromRoute('graph.neighborhood', ['id' => self::ID])->toString(),
      subject: $subject->value,
      label: $label,
      hops: $hops,
      expandEnabled: $expandEnabled,
      expand: $expand,
      maxHops: GraphSettings::NEIGHBORHOOD_MAX_HOPS,
      maxNodes: GraphSettings::NEIGHBORHOOD_MAX_NODES,
      layout: $layout->value,
      buttonStyle: $buttonStyle->value,
      softNavigation: $softNavigation,
      htmx: $softNavigation ? self::softNavigation() : new Attribute(),
    );
  }

  /**
   * Builds the attributes soft navigation uses to swap the page.
   *
   * The map script sends the request (htmx.ajax(), with the map as the source). Each attribute says what htmx does with
   * the page in the response.
   */
  private static function softNavigation(): Attribute {
    $htmx = (new Htmx())
      // The canvas of the new page replaces the current canvas.
      ->select(self::PAGE)
      ->target(self::PAGE)
      // The title of the new page is used too.
      ->swap('outerHTML', ignoreTitle: FALSE)
      // The URL of the new page is pushed, after any redirect. The page of an entity node redirects to the entity Graph
      // tab.
      ->pushUrl(TRUE)
      // Clicking a node while a page is loading requests the page of the clicked node instead.
      ->sync('this:replace')
      // The map is kept, by id.
      ->preserve()
      // The response is prepared for the map (GraphMapSoftNavigationSubscriber).
      ->headers([self::HEADER => 'soft']);

    return $htmx->getAttributes()->setAttribute('id', self::HTML_ID);
  }

}
