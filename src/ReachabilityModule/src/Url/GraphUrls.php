<?php

declare(strict_types=1);

namespace Drupal\reachability\Url;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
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
 * - An origin longer than ORIGIN_LENGTH is skipped.
 * - resolve() gives the id of the remote node of a URL.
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

  public function __construct(
    private Bridge\Url\SiteUrls $siteUrls,
    private Source\Remote\RemoteUrls $remoteUrls,
  ) {
  }

  /**
   * Reads the URLs of other sites from a graph, one remote node at a time.
   *
   * A URL that several remote nodes have is read once per node, each time with the origins of that node.
   *
   * @return \Generator<string, \Drupal\reachability\Url\TrackedUrl>
   *   The URLs, keyed by the hash of each URL (TrackedUrl::$hash).
   */
  public function urls(GraphStoreInterface $graph): \Generator {
    $siteHosts = $this->siteHosts();
    $criteria = new Filter\Criteria\NodeCriteria(
      props: ['resourceType' => Source\Remote\RemoteNode::RESOURCE_TYPE],
      class: Source\Remote\RemoteNode::class,
    );
    $batch = [];
    foreach ($graph->nodes($criteria) as $node => $props) {
      $resource = $this->remoteUrls->resource($node->resource->url);
      $origins = \array_filter(Sync\Origins::of($props) ?? [], static fn(Id\NodeId $origin): bool => \strlen($origin->value) <= self::ORIGIN_LENGTH);
      $url = $resource === NULL ? NULL : TrackedUrl::fromResource($resource, $origins);
      if ($url !== NULL && !isset($siteHosts[$url->host])) {
        $batch[$node->id()->value] = $url;
      }
      if (\count($batch) >= self::BATCH) {
        yield from $this->withUses($graph, $batch);
        $batch = [];
      }
    }
    yield from $this->withUses($graph, $batch);
  }

  /**
   * Gives each URL of a batch of remote nodes the uses of the URL and of each origin, from the edges to the nodes.
   *
   * An edge of a remote media item (Relation::REMOTE_MEDIA) is a media use. An edge of any other relation, such as a
   * link field or a link in text, is a link use, except the edge from the URL as written to the remote node
   * (Relation::NORMALISED), which is not a use.
   *
   * The uses of an origin are the uses of the edges from the origin. An origin without such an edge, such as a menu,
   * is a link origin. A URL without a use is skipped, as the URL table has no URL without a use.
   *
   * $batch is keyed by the id of the remote node.
   *
   * @phpstan-param array<string, \Drupal\reachability\Url\TrackedUrl> $batch
   *
   * @return \Generator<string, \Drupal\reachability\Url\TrackedUrl>
   *   The URLs with the uses, keyed by the hash of each URL.
   */
  private function withUses(GraphStoreInterface $graph, array $batch): \Generator {
    if ($batch === []) {
      return;
    }
    // The uses of each remote node, keyed by node id, then the uses of the edges from each node, keyed by node id then
    // by the id of the node the edge is from.
    $uses = [];
    $from = [];
    $ids = \array_map(static fn(string $id): Id\NodeId => Id\NodeId::of($id), \array_map(\strval(...), \array_keys($batch)));
    foreach ($graph->edges(new Filter\Criteria\EdgeCriteria(to: $ids)) as $edge => $props) {
      $relations = $props->get('relation');
      $relations = \is_array($relations) ? $relations : \explode(',', \is_string($relations) ? $relations : '');
      $to = $edge->to->id()->value;
      $use = 0;
      foreach ($relations as $relation) {
        $use |= match ($relation) {
          Bridge\Source\Edge\Relation::REMOTE_MEDIA => TrackedUrl::MEDIA,
          Bridge\Source\Edge\Relation::NORMALISED, '' => 0,
          default => TrackedUrl::LINK,
        };
      }
      $uses[$to] = ($uses[$to] ?? 0) | $use;
      $fromId = $edge->from->id()->value;
      $from[$to][$fromId] = ($from[$to][$fromId] ?? 0) | $use;
    }
    foreach ($batch as $id => $url) {
      $use = $uses[$id] ?? 0;
      if ($use === 0) {
        continue;
      }
      $originUses = [];
      foreach ($url->origins as $origin) {
        $originUse = $from[$id][$origin] ?? 0;
        if ($originUse === TrackedUrl::MEDIA || $originUse === (TrackedUrl::LINK | TrackedUrl::MEDIA)) {
          $originUses[$origin] = $originUse;
        }
      }
      yield $url->hash => $url->withUses(($use & TrackedUrl::LINK) !== 0, ($use & TrackedUrl::MEDIA) !== 0, $originUses);
    }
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
   * Gets the hosts of the site's base URLs, written as a remote URL writes a host.
   *
   * @return array<string, true>
   *   The hosts, lower case and without `www.`, as keys.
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
