<?php

declare(strict_types=1);

namespace Drupal\reachability\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Source\Remote\RemoteNode;
use Drupal\Core\Url;
use Drupal\graph\Settings\Preset;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Settings\ReachabilitySettings;
use Drupal\reachability\Url\GraphUrls;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * Finds the URLs of other sites that a node uses, as the Uses table of the node's Graph tab lists them.
 *
 * The search is the Uses search of the Graph tab, with the anchors, carriers and reach of the node's preset. A media
 * item the search lists, such as a remote video, is an anchor the search does not pass, so the URL of the media item
 * is read one reference further.
 *
 * Each URL has the revision states in which the node uses the URL (states()). A URL is skipped when the node uses the
 * URL only in states that the settings do not record. The reports skip such a URL too.
 *
 * @internal
 */
final readonly class EntityUrls {

  /**
   * The graph is the graph in the default connection, which the Uses search reads, built only when a search runs.
   *
   * @phpstan-param \Closure(): \Dpi\Graph\GraphStoreInterface $graph
   */
  public function __construct(
    private Bridge\Usage\UsageResolver $usage,
    #[AutowireServiceClosure(GraphStoreInterface::class)]
    private \Closure $graph,
    private GraphUrls $graphUrls,
    private UrlHistories $histories,
    private Fetches $fetches,
    private ReachabilitySettings $settings,
  ) {
  }

  /**
   * Finds the URLs a node uses, in some reports.
   *
   * @param \Dpi\Graph\Node\NodeInterface $subject
   *   The node, such as the node of an entity.
   * @param \Drupal\graph\Settings\Preset $preset
   *   The node's preset.
   * @param list<\Drupal\reachability\Report\ReachabilityReport> $reports
   *   The reports to list the URLs of.
   *
   * @return list<\Drupal\reachability\Report\EntityUrl>
   *   The URLs, nearest first, as the search finds them.
   */
  public function for(Node\NodeInterface $subject, Preset $preset, array $reports): array {
    $usages = $this->usage->uses($subject->id(), $preset->usesAnchors, $preset->usesCarriers, reach: $preset->usesReach)->usages;
    $recorded = $this->settings->revisions();
    $urls = [];
    foreach ([...$usages, ...$this->mediaUrls($usages)] as $usage) {
      $node = $usage->end->node;
      $resolved = $node instanceof RemoteNode ? $this->graphUrls->resolve($node->resource->url) : NULL;
      if ($resolved === NULL) {
        continue;
      }
      [$url, $id] = $resolved;
      $report = self::report($usage);
      $states = self::states($subject, $usage)->intersect($recorded);
      $key = $url->hash . ':' . $report->value;
      if (!\in_array($report, $reports, TRUE) || $states->isEmpty()) {
        continue;
      }
      if (isset($urls[$key])) {
        // The same URL, found by another path. The URL has the states of both paths.
        $urls[$key] = new EntityUrl(
          report: $urls[$key]->report,
          entry: $urls[$key]->entry->withRevisions($urls[$key]->entry->revisions?->with($states) ?? $states),
          tracked: $urls[$key]->tracked,
          usage: $urls[$key]->usage,
        );
        continue;
      }

      $state = $this->fetches->state($url->hash, $report->kind());
      $urls[$key] = new EntityUrl(
        report: $report,
        entry: new UrlEntry(
          url: $url->url,
          host: $url->host,
          provider: $url->provider,
          created: 0,
          origins: [],
          graph: Url::fromRoute('graph.node', ['subject' => $id->value]),
          fetched: $state?->lastFetched,
          status: $state?->lastStatus,
          hash: $url->hash,
          revisions: $states,
          redirects: $state?->lastRedirects,
          finalUrlHash: $state?->lastFinalUrlHash,
        ),
        tracked: \in_array($report, $this->histories->reports($url->hash), TRUE),
        usage: $usage,
      );
    }

    return \array_values($urls);
  }

  /**
   * Gets the uses of the URL of each media item a search listed, one reference further than the media item.
   *
   * The reference is the edge of remote media from the media item to the URL (Relation::REMOTE_MEDIA). The media item
   * joins the trail of the use, as a carrier, so the path shows the media item between the field and the URL.
   *
   * @param list<\Dpi\Graph\Bridge\Drupal\Usage\Usage> $usages
   *   The uses the search listed.
   *
   * @return list<\Dpi\Graph\Bridge\Drupal\Usage\Usage>
   *   The uses of the URLs.
   */
  private function mediaUrls(array $usages): array {
    // The uses of nodes that are not URLs, keyed by the node id.
    $listed = [];
    foreach ($usages as $usage) {
      if (!$usage->end->node instanceof RemoteNode) {
        $listed[$usage->end->node->id()->value] ??= $usage;
      }
    }
    if ($listed === []) {
      return [];
    }

    $graph = ($this->graph)();
    $edges = [];
    foreach ($graph->edges(new Filter\Criteria\EdgeCriteria(from: \array_values(\array_map(static fn(Bridge\Usage\Usage $usage) => $usage->end->node->id(), $listed)))) as $edge => $props) {
      if (\in_array(Bridge\Source\Edge\Relation::REMOTE_MEDIA, self::relations($props), TRUE)) {
        $edges[] = [$edge, $props];
      }
    }
    if ($edges === []) {
      return [];
    }

    $remotes = Node\Nodes::of($graph->nodes(new Filter\Criteria\NodeCriteria(
      ids: \array_map(static fn(array $edge) => $edge[0]->to->id(), $edges),
      class: RemoteNode::class,
    )));
    $media = [];
    foreach ($edges as [$edge, $props]) {
      $usage = $listed[$edge->from->id()->value] ?? NULL;
      $remote = $remotes->node($edge->to->id());
      if ($usage === NULL || $remote === NULL) {
        continue;
      }
      $trail = clone $usage->trail;
      $trail[$usage->end->node] = $usage->end->props;
      $references = clone $usage->edges;
      $references[$edge] = $props;
      $media[] = new Bridge\Usage\Usage(
        end: new Node\NodeWithProps($remote, $remotes[$remote]),
        hops: $usage->hops + 1,
        trail: $trail,
        edges: $references,
      );
    }

    return $media;
  }

  /**
   * Gets the revision states in which a node uses the URL at the end of a usage path.
   *
   * Only the references in the content of the node count. Those are the references from the node, and from each
   * embedded entity on the path, such as a paragraph. The references of an embedded entity get the states of the
   * revisions of the node. The references from any other entity on the path, such as a media item, are skipped,
   * because that entity is saved separately and has other revisions.
   */
  private static function states(Node\NodeInterface $subject, Bridge\Usage\Usage $usage): Bridge\Revision\RevisionStates {
    $kinds = [];
    foreach ($usage->trail as $node => $props) {
      $kinds[$node->id()->value] = $props->get('kind');
    }
    $states = Bridge\Revision\RevisionStates::all();
    foreach ($usage->edges as $edge => $props) {
      $from = $edge->from->id()->value;
      if ($from === $subject->id()->value || ($kinds[$from] ?? NULL) === Bridge\Node\EntityKind::Embedded->value) {
        $states = $states->intersect(Bridge\Revision\RevisionStates::fromEdge($props));
      }
    }

    return $states;
  }

  /**
   * Gets the report of a use: Media when the last reference, to the URL, is of remote media, else Links.
   */
  private static function report(Bridge\Usage\Usage $usage): ReachabilityReport {
    $last = NULL;
    foreach ($usage->edges as $props) {
      $last = $props;
    }

    return $last !== NULL && \in_array(Bridge\Source\Edge\Relation::REMOTE_MEDIA, self::relations($last), TRUE) ? ReachabilityReport::Media : ReachabilityReport::Links;
  }

  /**
   * Gets the relations of an edge, which a store keeps as a list or as text separated by commas.
   *
   * @return list<string>
   *   The relations.
   */
  private static function relations(Props\EdgePropsInterface $props): array {
    $relations = $props->get('relation');

    return \is_array($relations) ? \array_values(\array_filter($relations, \is_string(...))) : \explode(',', \is_string($relations) ? $relations : '');
  }

}
