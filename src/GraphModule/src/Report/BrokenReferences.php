<?php

declare(strict_types=1);

namespace Drupal\graph\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Url;
use Drupal\graph\Display\GraphEntities;

/**
 * Lists the broken references of a graph.
 *
 * A broken reference is an edge into the node of an entity that does not exist, as stored by the `missing-entities`
 * feature (MissingEntitiesListener). The node is an entity node without `present` (DrupalEntityNode::idProps()), or an
 * entity named by uuid that no entity has (MissingEntityNode). The list is sorted by the entity type and id of the
 * missing entity, then by the referrer.
 *
 * Without the feature, the graph has no such edges, so there are no broken references to list. A source that names an
 * entity without loading the entity also leads to such a node, for example the auditfiles file usage of a deleted
 * file. That reference is listed by relation.
 *
 * @todo consider removal or move to auditfiles.
 * @internal
 */
final readonly class BrokenReferences {

  /**
   * How many nodes are read at a time, for the node edges.
   */
  private const CHUNK = 500;

  public function __construct(
    private GraphStoreInterface $graph,
    private GraphEntities $entities,
    private RouteProviderInterface $routes,
  ) {
  }

  /**
   * Gets the broken references, of every entity type or of one entity type.
   *
   * @param string|null $entityTypeId
   *   The entity type of the missing entities. NULL for every entity type.
   * @param \Dpi\Graph\Bridge\Drupal\Revision\RevisionStates|null $states
   *   The revision states of the references to list (RevisionStates::fromEdge()). NULL for every reference.
   *
   * @return list<\Drupal\graph\Report\BrokenReference>
   *   The broken references, in order.
   *
   * @throws \Exception
   *   When the graph cannot be read, for example a graph that was never built, which has no schema.
   */
  public function of(?string $entityTypeId = NULL, ?Bridge\Revision\RevisionStates $states = NULL): array {
    /** @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, \Dpi\Graph\Props\NodePropsInterface> $missing */
    $missing = new Id\IdMap();
    foreach ([Bridge\Node\DrupalEntityNode::PREFIX, Bridge\Node\MissingEntityNode::PREFIX] as $prefix) {
      $criteria = new Filter\Criteria\NodeCriteria(
        conditions: [Filter\Condition::ne(Bridge\Node\DrupalEntityNode::PRESENT, TRUE)],
        text: [Filter\TextMatch::startsWith('id', $prefix . ($entityTypeId === NULL ? '' : $entityTypeId . ':'))],
        edges: [Filter\EdgeExists::in()],
      );
      foreach ($this->graph->nodes($criteria) as $node => $props) {
        $missing[$node->id()] = $props;
      }
    }

    $edges = [];
    foreach (\array_chunk($missing->keys(), self::CHUNK) as $chunk) {
      foreach ($this->graph->edges(new Filter\Criteria\EdgeCriteria(to: $chunk)) as $edge => $props) {
        if ($states === NULL || !Bridge\Revision\RevisionStates::fromEdge($props)->intersect($states)->isEmpty()) {
          $edges[] = [$edge, $props];
        }
      }
    }

    // The node props of the referrers, for the labels and pages.
    /** @var \Dpi\Graph\Id\IdMap<\Dpi\Graph\Id\NodeId, array{\Dpi\Graph\Node\NodeInterface, \Dpi\Graph\Props\NodePropsInterface}> $referrers */
    $referrers = new Id\IdMap();
    $ids = \array_unique(\array_map(static fn (array $edge) => $edge[0]->from->id(), $edges), \SORT_REGULAR) |> \array_values(...);
    foreach (\array_chunk($ids, self::CHUNK) as $chunk) {
      foreach ($this->graph->nodes(new Filter\Criteria\NodeCriteria(ids: $chunk)) as $node => $props) {
        $referrers[$node->id()] = [$node, $props];
      }
    }

    $references = [];
    foreach ($edges as [$edge, $props]) {
      $to = $missing->get($edge->to->id());
      $from = $referrers->get($edge->from->id());
      if ($to === NULL || $from === NULL) {
        continue;
      }
      [$referrer, $referrerProps] = $from;
      $byUuid = \str_starts_with($edge->to->id()->value, Bridge\Node\MissingEntityNode::PREFIX);
      $entry = new BrokenReference(
        entityTypeId: (string) $to->string('entityType'),
        missing: (string) ($byUuid ? $to->string('uuid') : $to->string('entityId')),
        byUuid: $byUuid,
        referrer: $this->entities->text($referrer, $referrerProps),
        referrerUrl: $this->entities->url($referrer, $referrerProps),
        referrerEdit: $this->entities->editUrl($referrer),
        referrerGraph: $this->routes->getRoutesByNames(['graph.node']) !== [] ? Url::fromRoute('graph.node', ['subject' => $referrer->id()->value]) : NULL,
        relation: (string) $props->string('relation'),
        field: $props->string('field'),
      );
      $references[\sprintf('%s:%d:%020s:%s:%s', $entry->entityTypeId, (int) $byUuid, $entry->missing, $referrer->id()->value, $entry->field ?? '')] = $entry;
    }
    \ksort($references, \SORT_STRING);

    return \array_values($references);
  }

}
