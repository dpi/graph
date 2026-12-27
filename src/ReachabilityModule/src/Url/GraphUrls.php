<?php

declare(strict_types=1);

namespace Drupal\reachability\Url;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Dpi\Graph\Source;
use Dpi\Graph\Sync;

/**
 * Reads the URLs of other sites from a graph.
 *
 * - Each URL is the canonical URL of a remote node (RemoteNode), such as a link
 *   or a remote media item. The site's own URLs and files are never read.
 * - Each URL is normalised again (RemoteUrls), in case the graph was seeded with
 *   an older normalisation.
 * - A URL on a host of one of the site's base URLs (SiteUrls) is skipped.
 * - The uses of each URL (link, media) come from the edges to the remote node,
 *   read a batch of remote nodes at a time.
 * - The revision states of each URL and origin come from the edges too
 *   (withUses()). A URL or origin in none of the recorded states is skipped.
 * - An origin longer than ORIGIN_LENGTH is skipped.
 * - resolve() gives the id of the remote node of a URL. hash() gives the hash
 *   that the URL table has for a link. Neither method reads the graph.
 *
 * @internal
 */
final readonly class GraphUrls {

  /**
   * The longest origin kept, the length of the origin column (TrackedUrls::ORIGIN_TABLE).
   */
  public const ORIGIN_LENGTH = 255;

  /**
   * How many remote nodes one read of the edges is for.
   */
  private const BATCH = 500;

  /**
   * The relations of edges into a media item that do not count as a use of the media item.
   *
   * An example is the edge from the URL of the page of the media item.
   */
  private const NOT_USES = [
    Bridge\Source\Edge\Relation::CANONICAL,
    Bridge\Source\Edge\Relation::ALIAS,
    Bridge\Source\Edge\Relation::REDIRECT_SOURCE,
    Bridge\Source\Edge\Relation::REDIRECT,
    Bridge\Source\Edge\Relation::FRONT_PAGE,
    Bridge\Source\Edge\Relation::FRONT_PAGE_PATH,
    Bridge\Source\Edge\Relation::NORMALISED,
  ];

  public function __construct(
    private Bridge\Url\SiteUrls $siteUrls,
    private Source\Remote\RemoteUrls $remoteUrls,
  ) {
  }

  /**
   * Reads the URLs of other sites from a graph, one remote node at a time.
   *
   * A URL that several remote nodes have is read once per node, each time with the origins of that node. $recorded are
   * the revision states to record, which is every state by default.
   *
   * @return \Generator<string, \Drupal\reachability\Url\TrackedUrl>
   *   The URLs, keyed by the hash of each URL (TrackedUrl::$hash).
   */
  public function urls(GraphStoreInterface $graph, ?Bridge\Revision\RevisionStates $recorded = NULL): \Generator {
    foreach ($this->read($graph, $graph->nodes(self::criteria()), $recorded ?? Bridge\Revision\RevisionStates::all()) as $hash => $url) {
      if ($url !== NULL) {
        yield $hash => $url;
      }
    }
  }

  /**
   * Reads the URLs of some remote nodes from a graph, one remote node at a time.
   *
   * A node that the graph does not have is skipped. $recorded are the revision states to record, which is every state
   * by default.
   *
   * @phpstan-param list<\Dpi\Graph\Id\NodeId> $ids
   *
   * @return \Generator<string, \Drupal\reachability\Url\TrackedUrl|null>
   *   The URLs, keyed by the hash of each URL (TrackedUrl::$hash). The value is NULL for a node whose URL the site
   *   does not use in a recorded state.
   */
  public function urlsOf(GraphStoreInterface $graph, array $ids, ?Bridge\Revision\RevisionStates $recorded = NULL): \Generator {
    foreach (\array_chunk($ids, self::BATCH) as $chunk) {
      yield from $this->read($graph, $graph->nodes(self::criteria($chunk)), $recorded ?? Bridge\Revision\RevisionStates::all());
    }
  }

  /**
   * Finds the remote nodes whose URLs a change of some nodes can change.
   *
   * - A remote node among $nodes is one of the remote nodes.
   * - A media item or a link as written (VerbatimLinkNode) among $nodes leads to remote nodes. The revision states of
   *   those URLs come from the edges into the media item or the link as written. So the remote nodes of the edges
   *   from the media item or the link as written are read from the graph.
   *
   * @phpstan-param list<\Dpi\Graph\Id\NodeId> $nodes
   * @phpstan-return list<\Dpi\Graph\Id\NodeId>
   */
  public function remoteNodes(GraphStoreInterface $graph, array $nodes): array {
    $remote = [];
    $leading = [];
    foreach ($nodes as $node) {
      if (self::isRemote($node)) {
        $remote[$node->value] = $node;
      }
      elseif (self::isMediaItem($node) || Bridge\Node\VerbatimLinkNode::applies($node, Props\NodeProps::of())) {
        $leading[] = $node;
      }
    }
    foreach (\array_chunk($leading, self::BATCH) as $chunk) {
      foreach ($graph->edges(new Filter\Criteria\EdgeCriteria(from: $chunk)) as $edge => $props) {
        $to = $edge->to->id();
        if (self::isRemote($to)) {
          $remote[$to->value] = $to;
        }
      }
    }

    return \array_values($remote);
  }

  /**
   * Reads the URLs of remote nodes, with the uses and revision states of each URL.
   *
   * A remote node on a host of the site, or without a URL of another site, is skipped.
   *
   * @phpstan-param iterable<\Dpi\Graph\Source\Remote\RemoteNode, \Dpi\Graph\Props\NodePropsInterface> $nodes
   *
   * @return \Generator<string, \Drupal\reachability\Url\TrackedUrl|null>
   *   The URLs, keyed by the hash of each URL. The value is NULL for a node whose URL the site does not use in a
   *   recorded state.
   */
  private function read(GraphStoreInterface $graph, iterable $nodes, Bridge\Revision\RevisionStates $recorded): \Generator {
    $siteHosts = $this->siteHosts();
    $batch = [];
    foreach ($nodes as $node => $props) {
      $resource = $this->remoteUrls->resource($node->resource->url);
      $origins = \array_filter(Sync\Origins::of($props) ?? [], static fn(Id\NodeId $origin): bool => \strlen($origin->value) <= self::ORIGIN_LENGTH);
      $url = $resource === NULL ? NULL : TrackedUrl::fromResource($resource, $origins);
      if ($url !== NULL && !isset($siteHosts[$url->host])) {
        $batch[$node->id()->value] = $url;
      }
      if (\count($batch) >= self::BATCH) {
        yield from $this->withUses($graph, $batch, $recorded);
        $batch = [];
      }
    }
    yield from $this->withUses($graph, $batch, $recorded);
  }

  /**
   * Builds the criteria of the remote nodes, or of the remote nodes among $ids.
   *
   * @phpstan-param list<\Dpi\Graph\Id\NodeId>|null $ids
   * @phpstan-return \Dpi\Graph\Filter\Criteria\NodeCriteria<\Dpi\Graph\Source\Remote\RemoteNode>
   */
  private static function criteria(?array $ids = NULL): Filter\Criteria\NodeCriteria {
    return new Filter\Criteria\NodeCriteria(
      props: ['resourceType' => Source\Remote\RemoteNode::RESOURCE_TYPE],
      ids: $ids,
      class: Source\Remote\RemoteNode::class,
    );
  }

  /**
   * Checks whether a node is a remote node.
   */
  private static function isRemote(Id\NodeId $id): bool {
    return Source\Remote\RemoteNode::applies($id, Props\NodeProps::of());
  }

  /**
   * Gives each URL of a batch of remote nodes the uses and revision states of the URL and of each origin.
   *
   * An edge of remote media (Relation::REMOTE_MEDIA) is a media use. The edge is from a remote media item, or from
   * content with the video in a video embed field. An edge of any other relation, such as a link field or a link in
   * text, is a link use, except the edge from the URL as written to the remote node
   * (Relation::NORMALISED), which is not a use.
   *
   * The uses of an origin are the uses of the edges from the origin. An origin without such an edge, such as a menu,
   * is a link origin. A URL without a use gives NULL, because the URL table has no URL without a use.
   *
   * The revision states of an origin (originStates()) are the states in which the origin uses the URL. A URL has the
   * states of every origin of the URL, or the states of the edges when the URL has no origins. Only the states in
   * $recorded are kept. An origin left without a state is dropped, with the uses of that origin. A URL left without a
   * state gives NULL.
   *
   * $batch is keyed by the id of the remote node.
   *
   * @phpstan-param array<string, \Drupal\reachability\Url\TrackedUrl> $batch
   *
   * @return \Generator<string, \Drupal\reachability\Url\TrackedUrl|null>
   *   The URLs with the uses, keyed by the hash of each URL. The value is NULL for a URL without a use or a state.
   */
  private function withUses(GraphStoreInterface $graph, array $batch, Bridge\Revision\RevisionStates $recorded): \Generator {
    if ($batch === []) {
      return;
    }
    // Read from the edges into the remote nodes:
    // - $uses: the uses of each remote node, keyed by node id.
    // - $from and $states: the uses and the states of each edge, keyed by the remote node id, then by the id of the
    //   node the edge is from.
    // - $written and $media: the nodes of the URL as written, and the media items, that lead to each remote node. The
    //   edges into those nodes say where the site uses the URL.
    $uses = [];
    $from = [];
    $states = [];
    $written = [];
    $media = [];
    $ids = \array_map(static fn(string $id): Id\NodeId => Id\NodeId::of($id), \array_map(\strval(...), \array_keys($batch)));
    foreach ($graph->edges(new Filter\Criteria\EdgeCriteria(to: $ids)) as $edge => $props) {
      $relations = self::relations($props);
      $to = $edge->to->id()->value;
      $fromId = $edge->from->id()->value;
      $use = 0;
      foreach ($relations as $relation) {
        $use |= match ($relation) {
          Bridge\Source\Edge\Relation::REMOTE_MEDIA => TrackedUrl::MEDIA,
          Bridge\Source\Edge\Relation::NORMALISED, '' => 0,
          default => TrackedUrl::LINK,
        };
      }
      $uses[$to] = ($uses[$to] ?? 0) | $use;
      $from[$to][$fromId] = ($from[$to][$fromId] ?? 0) | $use;
      $states[$to][$fromId] = ($states[$to][$fromId] ?? 0) | Bridge\Revision\RevisionStates::fromEdge($props)->bits();
      if (\in_array(Bridge\Source\Edge\Relation::NORMALISED, $relations, TRUE)) {
        $written[$to][] = $fromId;
      }
      if (($use & TrackedUrl::MEDIA) !== 0 && self::isMediaItem($edge->from->id())) {
        $media[$to][] = $fromId;
      }
    }
    $into = $this->statesInto($graph, \array_merge([], ...\array_values($written), ...\array_values($media)));

    foreach ($batch as $id => $url) {
      if (($uses[$id] ?? 0) === 0) {
        yield $url->hash => NULL;
        continue;
      }
      $originUses = [];
      $originRevisions = [];
      $use = 0;
      $revisions = 0;
      foreach ($url->origins as $origin) {
        $originState = $this->originStates($origin, $states[$id] ?? [], $written[$id] ?? [], \in_array($origin, $media[$id] ?? [], TRUE), $into) & $recorded->bits();
        if ($originState === 0) {
          continue;
        }
        $originUse = $from[$id][$origin] ?? 0;
        $use |= $originUse === 0 ? TrackedUrl::LINK : $originUse;
        $originRevisions[$origin] = $originState;
        $revisions |= $originState;
        if ($originUse === TrackedUrl::MEDIA || $originUse === (TrackedUrl::LINK | TrackedUrl::MEDIA)) {
          $originUses[$origin] = $originUse;
        }
      }
      if ($url->origins === []) {
        // Without origins, nothing says where the site uses the URL, so the URL gets the states of the edges.
        $use = $uses[$id];
        $revisions = \array_reduce($states[$id] ?? [], static fn(int $carry, int $bits): int => $carry | $bits, 0) & $recorded->bits();
      }
      if ($revisions === 0 || $use === 0) {
        yield $url->hash => NULL;
        continue;
      }
      yield $url->hash => $url
        ->withOrigins(\array_map(\strval(...), \array_keys($originRevisions)))
        ->withUses(($use & TrackedUrl::LINK) !== 0, ($use & TrackedUrl::MEDIA) !== 0, $originUses)
        ->withRevisions($revisions, $originRevisions);
    }
  }

  /**
   * Gets the revision states in which an origin uses a URL, as bits (RevisionStates::bits()).
   *
   * - When the origin links to the URL, the states come from the edge from the origin. That edge goes to the remote
   *   node, or to the node of the URL as written.
   * - When the origin is content with the video in a video embed field, such as a page, the states come from the edge
   *   from the origin too.
   * - When the origin is a remote media item, the states come from the content that uses the media item, because the
   *   media item is saved separately from that content. A media item that nothing uses gets the states of the edge
   *   from the media item to the URL.
   * - An origin without such an edge, such as a menu, is current.
   *
   * @phpstan-param array<string, int> $edges
   *   The states of each edge to the remote node, keyed by the node the edge is from.
   * @phpstan-param list<string> $written
   *   The nodes of the URL as written that lead to the remote node.
   * @phpstan-param array<string, array<string, int>> $into
   *   The states of the edges into the nodes of the URL as written and the media items, keyed by node then by the node
   *   the edge is from.
   *
   * $media is whether the origin is a media item with a media use of the URL.
   */
  private function originStates(string $origin, array $edges, array $written, bool $media, array $into): int {
    if ($media) {
      $users = $into[$origin] ?? [];
      return $users === [] ? ($edges[$origin] ?? 0) : \array_reduce($users, static fn(int $carry, int $bits): int => $carry | $bits, 0);
    }
    $bits = $edges[$origin] ?? 0;
    foreach ($written as $node) {
      $bits |= $into[$node][$origin] ?? 0;
    }

    return $bits === 0 && !isset($edges[$origin]) ? Bridge\Revision\RevisionState::Current->bit() : $bits;
  }

  /**
   * Checks whether a node is the node of a media item.
   */
  public static function isMediaItem(Id\NodeId $id): bool {
    try {
      return Bridge\Node\DrupalEntityNode::parse($id)->entityTypeId === 'media';
    }
    catch (\InvalidArgumentException) {
      return FALSE;
    }
  }

  /**
   * Reads the revision states of the edges into nodes, for the edges that count as a use.
   *
   * An example of a use is content that uses a media item. An edge of the URL of a page (NOT_USES) is not a use.
   *
   * @phpstan-param list<string> $ids
   *
   * @return array<string, array<string, int>>
   *   The states of the edges as bits, keyed by the node the edges are into, then by the node each edge is from.
   */
  private function statesInto(GraphStoreInterface $graph, array $ids): array {
    $ids = $ids |> \array_unique(...) |> \array_values(...);
    if ($ids === []) {
      return [];
    }
    $into = [];
    foreach ($graph->edges(new Filter\Criteria\EdgeCriteria(to: \array_map(static fn(string $id): Id\NodeId => Id\NodeId::of($id), $ids))) as $edge => $props) {
      if (\array_diff(self::relations($props), self::NOT_USES) === []) {
        continue;
      }
      $to = $edge->to->id()->value;
      $fromId = $edge->from->id()->value;
      $into[$to][$fromId] = ($into[$to][$fromId] ?? 0) | Bridge\Revision\RevisionStates::fromEdge($props)->bits();
    }

    return $into;
  }

  /**
   * Gets the relations of an edge, which a store keeps as a list or as text separated by commas.
   *
   * @phpstan-return list<string>
   */
  private static function relations(Props\EdgePropsInterface $props): array {
    $relations = $props->get('relation');

    return \is_array($relations) ? (\array_filter($relations, \is_string(...)) |> \array_values(...)) : \explode(',', \is_string($relations) ? $relations : '');
  }

  /**
   * Gets the URL of a link as a URL row has the URL, and the id of the remote node of the URL.
   *
   * The id is the id a sync of the graph gives the remote node of the URL now (RemoteNode::of()).
   *
   * @param string $link
   *   The link, such as the `url` of a remote node.
   *
   * @return array{\Drupal\reachability\Url\TrackedUrl, \Dpi\Graph\Id\NodeId}|null
   *   The URL, without origins, and the node id; or NULL for a link that is not a URL of another site.
   */
  public function resolve(string $link): ?array {
    $resource = $this->remoteUrls->resource($link);
    $url = $resource === NULL ? NULL : TrackedUrl::fromResource($resource);

    return $resource === NULL || $url === NULL ? NULL : [$url, Source\Remote\RemoteNode::of($resource)->id()];
  }

  /**
   * Gets the hash that the URL table has for the URL of a link (TrackedUrl::$hash).
   *
   * The link is made canonical first, the same way that resolve() makes a link canonical. So the hash of
   * `http://example.com/a/` is the hash of the tracked URL `https://example.com/a`. A link that is not a URL of another
   * site, such as a link that is not http or https, gets the hash of the link as written.
   */
  public function hash(string $link): string {
    return $this->resolve($link)[0]->hash ?? TrackedUrl::hash($link);
  }

  /**
   * Gets the hosts of the site's base URLs, written as a remote URL writes a host.
   *
   * @return array<string, true>
   *   The hosts, lower case, as keys.
   */
  private function siteHosts(): array {
    $hosts = [];
    foreach ($this->siteUrls->bases() as $base) {
      $host = Source\Remote\RemoteUrl::parse($base)?->host;
      if ($host !== NULL) {
        $hosts[$host] = TRUE;
      }
    }

    return $hosts;
  }

}
