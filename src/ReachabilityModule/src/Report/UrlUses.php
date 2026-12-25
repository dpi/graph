<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Edge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Settings\GraphSettings;
use Drupal\reachability\Url\GraphUrls;

/**
 * Finds what uses a URL of a report, for the Used by table of the URL.
 *
 * - The Links report has one group. The group is what uses the remote node of the URL.
 * - The Media report has one group for each media item of the URL that the user can view. The group is what uses the
 *   media item. The last group is what uses the URL as media without a media item, such as a page with the video in a
 *   video embed field.
 *
 * A search for what uses a node is the search of the Graph tab of the node. The search has the anchors, the carriers
 * and the reach of the preset of the node, and the profiling of the graph settings.
 *
 * The uses without a media item are not searched for. They are the origins of the URL in the URL table that are not
 * media items, so the group has the uses that the Media report counts.
 *
 * @internal
 */
final readonly class UrlUses {

  public function __construct(
    private UrlHistories $histories,
    private GraphStoreInterface $graph,
    private GraphPresets $presets,
    private GraphEntities $entities,
    private GraphSettings $settings,
    private Bridge\Usage\UsageResolver $usage,
  ) {
  }

  /**
   * Finds the groups of what uses a URL of a report.
   *
   * The remote node of the URL is loaded by the id of the URL (ReportUrl::$remote).
   *
   * @return list<\Drupal\reachability\Report\UrlUseGroup>
   *   The groups, in the order of the table. Empty when the graph has neither the URL nor a media item of the URL that
   *   the user can view.
   *
   * @throws \Exception
   *   When the graph cannot be read, such as a graph never built, which has no schema.
   */
  public function of(ReportUrl $url): array {
    $remote = $url->remote === NULL ? NULL : $this->graph->loadNode($url->remote);
    if ($url->report === ReachabilityReport::Links) {
      return $remote === NULL ? [] : [UrlUseGroup::ofUrl($remote, $this->search($remote))];
    }

    $groups = [];
    $withoutMediaItem = [];
    foreach ($this->histories->origins($url->hash, $url->report) as $origin) {
      $node = Id\NodeId::of($origin) |> $this->graph->loadNode(...);
      if ($node === NULL) {
        continue;
      }
      if (!GraphUrls::isMediaItem($node->node->id())) {
        $withoutMediaItem[] = $node;
      }
      elseif ($this->entities->viewable($node->node)) {
        $groups[] = UrlUseGroup::ofMediaItem($node, $this->search($node));
      }
    }
    $uses = $remote === NULL ? [] : $this->edgeUses($withoutMediaItem, $remote);
    if ($remote !== NULL && $uses !== []) {
      $groups[] = UrlUseGroup::ofUrl($remote, new Bridge\Usage\UsageResult(usages: $uses));
    }

    return $groups;
  }

  /**
   * Searches for what uses a node, as the Used by table of the Graph tab of the node does.
   */
  private function search(Node\NodeWithProps $subject): Bridge\Usage\UsageResult {
    $preset = $this->presets->for($subject->node);
    $uses = $this->usage
      ->withProfiling($this->settings->profiling->profiling())
      ->usedBy($subject->node->id(), $preset->usedByAnchors, $preset->usedByCarriers, reach: $preset->usedByReach);
    $this->entities->preload(...$uses);

    return $uses;
  }

  /**
   * Makes a use of each node that has an edge to the remote node of a URL.
   *
   * The use is the one edge from the node to the remote node, such as the edge of a video embed field. A node without
   * the edge has no use.
   *
   * @phpstan-param list<\Dpi\Graph\Node\NodeWithProps> $users
   *
   * @return list<\Dpi\Graph\Bridge\Drupal\Usage\Usage>
   *   The uses, in the order of the nodes.
   */
  private function edgeUses(array $users, Node\NodeWithProps $remote): array {
    if ($users === []) {
      return [];
    }
    $edges = [];
    $criteria = new Filter\Criteria\EdgeCriteria(
      from: \array_map(static fn(Node\NodeWithProps $user): Id\NodeId => $user->node->id(), $users),
      to: [$remote->node->id()],
    );
    foreach ($this->graph->edges($criteria) as $edge => $props) {
      $use = new Edge\Edges();
      $use[$edge] = $props;
      $edges[$edge->from->id()->value] = $use;
    }

    $uses = [];
    foreach ($users as $user) {
      $edge = $edges[$user->node->id()->value] ?? NULL;
      if ($edge !== NULL) {
        $uses[] = new Bridge\Usage\Usage(
          end: $user,
          hops: 1,
          trail: new Node\Nodes(),
          edges: $edge,
        );
      }
    }
    $this->entities->preload(...$uses);

    return $uses;
  }

}
