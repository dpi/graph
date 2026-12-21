<?php

declare(strict_types=1);

namespace Drupal\graph\Ui\Tab;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Node;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphFacets;
use Drupal\graph\Settings\GraphRevisions;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Settings\GraphTabBlock;
use Drupal\graph\Settings\Preset;
use Drupal\graph\Ui\Pinto as UiPinto;
use Drupal\graph\Usage\UsageCounter;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Builds the Graph tab of a node.
 *
 * The tab has the map, the Used by and Uses sections, the node props, the edges of the node, and the revision
 * control.
 *
 * @internal
 */
final class GraphTabBuilder {

  use StringTranslationTrait;

  /**
   * The most edges each Edge properties table lists.
   */
  public const EDGE_LIMIT = 100;

  public function __construct(
    private readonly Bridge\Usage\UsageResolver $usage,
    private readonly GraphStoreInterface $graph,
    private readonly GraphEntities $entities,
    private readonly GraphFacets $facets,
    private readonly GraphSettings $settings,
    private readonly UsageCounter $counter,
    private readonly GraphRevisions $revisions,
    private readonly RequestStack $requests,
    private readonly ApplicableStates $applicable,
    private readonly UsageTable $table,
  ) {
  }

  /**
   * Gets the label of a node.
   *
   * The label is the entity label, the section label, or else the node id.
   */
  public static function label(Node\NodeInterface $subject): string {
    return (string) match (TRUE) {
      $subject instanceof Bridge\Node\DrupalEntityNode => $subject->entity->label() ?? $subject->id(),
      $subject instanceof Bridge\Node\DrupalConfigEntityNode => $subject->label() ?? $subject->id(),
      $subject instanceof Bridge\Node\LayoutSectionNode => $subject->label(),
      default => $subject->id(),
    };
  }

  /**
   * Builds the Graph tab of a node in a revision state.
   *
   * A state that does not apply to the node, such as Past without past revisions, shows another state
   * (GraphRevisions::shown()).
   */
  public function tab(Node\NodeInterface $subject, Preset $preset, Bridge\Revision\RevisionState $revision = Bridge\Revision\RevisionState::Current): UiPinto\GraphTab {
    $stored = $this->graph->loadNode($subject->id());
    $recorded = $this->revisions->defaultGraphStates();
    // The counts that decide which states apply are also the counts of the tab.
    $stateCounts = StateCounts::of($this->counter, $subject, $preset);
    $applicable = $this->applicable->for($subject, $stored?->props, $recorded, $stateCounts);
    $state = GraphRevisions::shown($revision, $applicable);
    $perspective = Bridge\Revision\Perspective::of($state);

    $usedBy = $this->searchUsedBy($subject, $preset, $perspective);
    $uses = $this->searchUses($subject, $preset, $perspective);
    $counts = $stateCounts->in($state);
    $this->entities->preload(...$usedBy, ...$uses);

    return new UiPinto\GraphTab(
      map: $stored === NULL ? NULL : $this->map($subject, $preset, $state),
      usedByAnchors: $this->selectorLabels($preset->usedByAnchors),
      usedByCarriers: $this->selectorLabels($preset->usedByCarriers),
      usesAnchors: $this->selectorLabels($preset->usesAnchors),
      usesCarriers: $this->selectorLabels($preset->usesCarriers),
      usedByDirect: $preset->usedByReach === Bridge\Usage\Reach::Direct,
      direct: $preset->usesReach === Bridge\Usage\Reach::Direct,
      usedBy: $this->table->usedBy($usedBy, $counts->usedBy, $subject),
      uses: $this->table->uses($uses, $counts->uses, $subject),
      nodeProps: $stored?->props->toArray(),
      nodePropertiesEnabled: $this->settings->nodePropertiesEnabled,
      edgesOut: $stored === NULL ? NULL : $this->edgesOut($subject, $preset),
      edgesIn: $stored === NULL ? NULL : $this->edgesIn($subject, $preset),
      edgePropertiesEnabled: $this->settings->edgePropertiesEnabled,
      layout: $preset->layout,
      control: $this->revisionControl($recorded, $applicable, $state),
    );
  }

  /**
   * Builds the Used by section of a node without the rest of the tab.
   *
   * The search follows the edges in the revision state $revision, or every edge when $revision is NULL.
   */
  public function usedBy(Node\NodeInterface $subject, Preset $preset, ?Bridge\Revision\RevisionState $revision = NULL): UiPinto\GraphTabSection {
    $perspective = $revision === NULL ? NULL : Bridge\Revision\Perspective::of($revision);
    $usedBy = $this->searchUsedBy($subject, $preset, $perspective);
    $this->entities->preload(...$usedBy);

    return $this->table->usedBy($usedBy, $this->counter->usedBy($subject, $preset, $perspective), $subject);
  }

  /**
   * Searches for the nodes that use the subject, with the anchors, carriers and reach of the preset.
   */
  private function searchUsedBy(Node\NodeInterface $subject, Preset $preset, ?Bridge\Revision\Perspective $perspective): Bridge\Usage\UsageResult {
    return $this->resolver($perspective)->usedBy($subject->id(), $preset->usedByAnchors, $preset->usedByCarriers, reach: $preset->usedByReach);
  }

  /**
   * Searches for the nodes that the subject uses, with the anchors, carriers and reach of the preset.
   */
  private function searchUses(Node\NodeInterface $subject, Preset $preset, ?Bridge\Revision\Perspective $perspective): Bridge\Usage\UsageResult {
    return $this->resolver($perspective)->uses($subject->id(), $preset->usesAnchors, $preset->usesCarriers, reach: $preset->usesReach);
  }

  /**
   * Gets the usage resolver for a perspective, with the profiling of the settings.
   */
  private function resolver(?Bridge\Revision\Perspective $perspective): Bridge\Usage\UsageResolver {
    return $this->usage
      ->withProfiling($this->settings->profiling->profiling())
      ->withPerspective($perspective);
  }

  /**
   * Builds the map, or NULL when the preset has no map or the user may not see the map of the node.
   */
  private function map(Node\NodeInterface $subject, Preset $preset, Bridge\Revision\RevisionState $state): ?UiPinto\GraphMap {
    if (!$preset->mapEnabled() || !$this->entities->mapViewable($subject)) {
      return NULL;
    }

    return UiPinto\GraphMap::create(
      subject: $subject->id(),
      label: self::label($subject),
      hops: $this->settings->neighborhoodHops,
      expandEnabled: $this->settings->mapExpandEnabled,
      expand: $this->settings->neighborhoodExpand,
      layout: $this->settings->mapLayout,
      buttonStyle: $this->settings->buttonStyle,
      softNavigation: $this->settings->mapSoftNavigationEnabled,
      revision: $state,
    );
  }

  /**
   * Reads the edges out of the node, as stored in the graph.
   *
   * The edges are read only when the settings enable the Edge properties tables and the preset layout places the
   * Edge properties out block. NULL is returned otherwise.
   */
  private function edgesOut(Node\NodeInterface $subject, Preset $preset): ?NodeEdges {
    if (!$this->edgesShown($preset, GraphTabBlock::EdgePropertiesOut)) {
      return NULL;
    }

    return NodeEdges::out($this->graph->edges(self::edgeCriteria(from: [$subject->id()])), self::EDGE_LIMIT);
  }

  /**
   * Reads the edges into the node, as stored in the graph.
   *
   * The edges are read only when the settings enable the Edge properties tables and the preset layout places the
   * Edge properties in block. NULL is returned otherwise.
   */
  private function edgesIn(Node\NodeInterface $subject, Preset $preset): ?NodeEdges {
    if (!$this->edgesShown($preset, GraphTabBlock::EdgePropertiesIn)) {
      return NULL;
    }

    return NodeEdges::in($this->graph->edges(self::edgeCriteria(to: [$subject->id()])), self::EDGE_LIMIT);
  }

  /**
   * Checks whether the tab shows an Edge properties block.
   */
  private function edgesShown(Preset $preset, GraphTabBlock $block): bool {
    return $this->settings->edgePropertiesEnabled && $preset->layout->has($block);
  }

  /**
   * Gets the criteria of the edges of a node in one direction, not filtered by revision state.
   *
   * The edges are in order of start node then end node. One more edge than EDGE_LIMIT shows whether the direction has
   * more edges.
   *
   * @phpstan-param list<\Dpi\Graph\Id\NodeId>|null $from
   * @phpstan-param list<\Dpi\Graph\Id\NodeId>|null $to
   */
  private static function edgeCriteria(?array $from = NULL, ?array $to = NULL): Filter\Criteria\EdgeCriteria {
    return new Filter\Criteria\EdgeCriteria(
      from: $from,
      to: $to,
      limit: self::EDGE_LIMIT + 1,
      offset: 0,
    );
  }

  /**
   * Builds the revision control, or NULL when the graph records one state or there is no request.
   *
   * $state is the state on show.
   */
  private function revisionControl(Bridge\Revision\RevisionStates $recorded, Bridge\Revision\RevisionStates $applicable, Bridge\Revision\RevisionState $state): ?UiPinto\RevisionControl\RevisionControl {
    $request = $this->requests->getCurrentRequest();
    if (\count($recorded) <= 1 || $request === NULL) {
      return NULL;
    }

    // The URL of the tab is the URL of the request without the chosen revision state.
    $query = \array_diff_key($request->query->all(), [GraphRevisions::QUERY => TRUE]);

    return UiPinto\RevisionControl\RevisionControl::create(
      recorded: $recorded,
      applicable: $applicable,
      current: $state,
      tab: Url::createFromRequest($request)->setOption('query', $query),
      label: $this->t('Revisions'),
    );
  }

  /**
   * Gets the labels of the selectors of a preset setting, comma separated, or "nothing" when there are none.
   *
   * @phpstan-param list<\Dpi\Graph\Filter\Selector> $selectors
   */
  private function selectorLabels(array $selectors): string|\Stringable {
    if ($selectors === []) {
      return $this->t('nothing');
    }

    return \implode(', ', \array_map($this->facets->selectorLabel(...), $selectors));
  }

}
