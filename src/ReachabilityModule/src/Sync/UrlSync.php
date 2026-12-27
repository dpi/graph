<?php

declare(strict_types=1);

namespace Drupal\reachability\Sync;

use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Drupal\graph\Entity\Graph;
use Drupal\reachability\CheckedGraph;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Settings\ReachabilitySettings;
use Drupal\reachability\Url\GraphUrls;
use Drupal\reachability\Url\TrackedUrls;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Syncs the URL table with the URLs of other sites in the checked graph.
 *
 * A sync streams the URLs of the graph (GraphUrls) in batches of BATCH URLs. For each batch, the sync reads the
 * fingerprints of the batch's URLs (TrackedUrls::fingerprints()), and:
 * - adds the URLs the table does not have.
 * - replaces the origins of a URL when its fingerprint changed. Origin rows are read only for a URL that several
 *   remote nodes have, to merge the origins.
 * - records each URL as seen (TrackedUrls::markSeen()).
 *
 * Only the URLs and origins in the recorded revision states are found (ReachabilitySettings::revisions()), each with
 * the states. When the states of a URL change, the fingerprint changes, so the sync writes the URL again. A URL in no
 * recorded state is not found, so the sync removes the URL.
 *
 * Then the sync removes the URLs it has not seen, so a URL is removed once no remote node has it, and makes the fetch
 * states follow the uses of each URL (Fetches::syncStates()): a use without a fetch state gets one due now, and the
 * fetch state of a use the URL lost is removed.
 *
 * Also:
 * - memory grows with the batch, not with the URLs of the graph: the URLs seen are kept in a table, not in PHP.
 * - the sync runs in one transaction (TrackedUrls::transaction()), and a sync that changes nothing writes only the
 *   table of the URLs seen, which is emptied at the end.
 * - one sync runs at a time: a sync that starts while another runs returns NULL.
 * - a sync removes the request for a sync (SyncRequest) that waited when the sync started.
 *
 * After content changes, syncNodes() syncs only the URLs that the changed graph nodes can change.
 *
 * @internal
 */
final readonly class UrlSync {

  /**
   * The lock name of a running sync.
   */
  public const LOCK = 'reachability.sync';

  /**
   * How long a sync holds the lock at most, in seconds.
   */
  private const LOCK_TIMEOUT = 3600.0;

  /**
   * How many times a sync of some nodes tries to acquire the lock.
   */
  private const LOCK_TRIES = 6;

  /**
   * How long a sync of some nodes waits between two tries to acquire the lock, in microseconds.
   */
  private const LOCK_WAIT = 50000;

  /**
   * How many URLs one batch of a sync has.
   */
  private const BATCH = 1000;

  public function __construct(
    private CheckedGraph $checkedGraph,
    private GraphUrls $graphUrls,
    private TrackedUrls $trackedUrls,
    private Fetches $fetches,
    private SyncState $state,
    private SyncRequest $request,
    private ReachabilitySettings $settings,
    #[Autowire(service: 'reachability.lock_factory')]
    private LockFactory $locks,
  ) {
  }

  /**
   * Syncs the URL table with the checked graph.
   *
   * @return \Drupal\reachability\Sync\UrlSyncResult|null
   *   What the sync changed, or NULL when another sync is running.
   *
   * @throws \Drupal\reachability\Sync\NoGraphException
   *   When there is no graph to read the URLs from.
   * @throws \Throwable
   *   When the graph cannot be read.
   */
  public function sync(): ?UrlSyncResult {
    $graph = $this->checkedGraph->graph() ?? throw NoGraphException::create();
    $lock = $this->locks->createLock(self::LOCK, self::LOCK_TIMEOUT, autoRelease: FALSE);
    if (!$lock->acquire()) {
      return NULL;
    }

    // A request made from here on is for a later sync, because this sync may already have read the changed nodes.
    $token = $this->request->token();
    try {
      $result = $this->trackedUrls->transaction(fn(): UrlSyncResult => $this->apply(
        graph: $graph,
        urls: $this->graphUrls->urls($this->checkedGraph->store($graph), $this->settings->revisions()),
      ));
      $this->state->synced();
    }
    finally {
      $lock->release();
    }
    if ($token !== NULL) {
      $this->request->fulfil($token);
    }

    return $result;
  }

  /**
   * Syncs the URLs that a change of some graph nodes can change.
   *
   * The URLs are the URLs that the URL table has for the nodes as origins, and the URLs of the remote nodes that the
   * nodes are or lead to (GraphUrls::remoteNodes()). Each URL is read from the graph again, with every origin of the
   * URL. Then the URL is added, replaced or removed. The time of the last sync stays, because the other URLs are not
   * read.
   *
   * The sync waits a short time for the lock of a sync, so two saves at once are both synced.
   *
   * @phpstan-param list<\Dpi\Graph\Id\NodeId> $nodes
   *
   * @return \Drupal\reachability\Sync\UrlSyncResult|null
   *   What the sync changed, among the URLs read, or NULL when another sync is still running after the wait.
   *
   * @throws \Drupal\reachability\Sync\NoGraphException
   *   When there is no graph to read the URLs from.
   * @throws \Throwable
   *   When the graph cannot be read.
   */
  public function syncNodes(array $nodes): ?UrlSyncResult {
    $graph = $this->checkedGraph->graph() ?? throw NoGraphException::create();
    $lock = $this->locks->createLock(self::LOCK, self::LOCK_TIMEOUT, autoRelease: FALSE);
    for ($try = 1; !$lock->acquire(); ++$try) {
      if ($try >= self::LOCK_TRIES) {
        return NULL;
      }
      \usleep(self::LOCK_WAIT);
    }

    try {
      return $this->trackedUrls->transaction(fn(): UrlSyncResult => $this->applyNodes($graph, $this->checkedGraph->store($graph), $nodes));
    }
    finally {
      $lock->release();
    }
  }

  /**
   * Writes the changes that make the URL table match the graph, for the URLs that some graph nodes can change.
   *
   * @phpstan-param list<\Dpi\Graph\Id\NodeId> $nodes
   */
  private function applyNodes(Graph $graph, GraphStoreInterface $store, array $nodes): UrlSyncResult {
    // The URLs that the table has for the nodes as origins. A URL that an origin no longer uses is among them.
    $tracked = $this->trackedUrls->ofOrigins(\array_map(static fn(Id\NodeId $node): string => $node->value, $nodes));
    $remote = $this->graphUrls->remoteNodes($store, $nodes);
    foreach ($tracked as $url) {
      $id = $this->graphUrls->resolve($url)[1] ?? NULL;
      if ($id !== NULL) {
        $remote[] = $id;
      }
    }

    // NULL for a URL that the site no longer uses in a recorded state.
    $found = \array_fill_keys(\array_keys($tracked), NULL);
    foreach ($this->graphUrls->urlsOf($store, $remote, $this->settings->revisions()) as $hash => $url) {
      // Another remote node with the URL, as a graph seeded before a change of the normalisation can have.
      $before = $found[$hash] ?? NULL;
      $found[$hash] = $before === NULL || $url === NULL ? $url ?? $before : $before->merge($url);
    }

    $hashes = \array_map(\strval(...), \array_keys($found));
    $fingerprints = $this->trackedUrls->fingerprints($hashes);
    $new = [];
    $changed = [];
    $removed = [];
    $unchanged = 0;
    foreach ($found as $hash => $url) {
      $fingerprint = $fingerprints[$hash] ?? NULL;
      if ($url === NULL) {
        if ($fingerprint !== NULL) {
          $removed[] = (string) $hash;
        }
      }
      elseif ($fingerprint === NULL) {
        $new[] = $url;
      }
      elseif ($fingerprint !== $url->fingerprintOf()) {
        $changed[(string) $hash] = $url;
      }
      else {
        ++$unchanged;
      }
    }

    $added = $this->trackedUrls->add($new);
    $this->trackedUrls->replace($changed);
    // A changed URL can have another use, such as a link that became remote media too.
    $this->fetches->syncStates(\array_map(\strval(...), \array_keys($changed)));

    return new UrlSyncResult(
      graph: (string) $graph->id(),
      added: $added,
      removed: $this->trackedUrls->remove($removed),
      changed: \count($changed),
      unchanged: $unchanged,
    );
  }

  /**
   * Writes the changes that make the URL table match the URLs found.
   *
   * A URL tracked and not found is removed. $urls has the URLs found in the graph, keyed by hash, a URL once per remote
   * node.
   *
   * @phpstan-param iterable<string, \Drupal\reachability\Url\TrackedUrl> $urls
   */
  private function apply(Graph $graph, iterable $urls): UrlSyncResult {
    $this->trackedUrls->clearSeen();
    $batch = [];
    foreach ($urls as $hash => $url) {
      // Another remote node with the URL, as a graph seeded before a change of the normalisation can have.
      $batch[$hash] = isset($batch[$hash]) ? $batch[$hash]->merge($url) : $url;
      if (\count($batch) >= self::BATCH) {
        $this->applyBatch($batch);
        $batch = [];
      }
    }
    $this->applyBatch($batch);

    $removed = $this->trackedUrls->removeUnseen();
    $this->fetches->syncStates();
    [$seen, $added, $changed] = $this->trackedUrls->seenCounts();
    $this->trackedUrls->clearSeen();

    return new UrlSyncResult(
      graph: (string) $graph->id(),
      added: $added,
      removed: $removed,
      changed: $changed,
      unchanged: \max(0, $seen - $added - $changed),
    );
  }

  /**
   * Writes the changes of a batch of URLs found, and records the URLs as seen.
   *
   * A URL an earlier batch has seen is merged with the origins and uses the table has for the URL now.
   *
   * @phpstan-param array<string, \Drupal\reachability\Url\TrackedUrl> $batch
   */
  private function applyBatch(array $batch): void {
    if ($batch === []) {
      return;
    }
    $hashes = \array_map(\strval(...), \array_keys($batch));
    $seen = $this->trackedUrls->seen($hashes);
    foreach ($this->trackedUrls->withOrigins(\array_keys($seen)) as $hash => $stored) {
      $batch[$hash] = $stored->merge($batch[$hash]);
    }

    $tracked = $this->trackedUrls->fingerprints($hashes);
    $new = [];
    $changed = [];
    $before = [];
    foreach ($batch as $hash => $url) {
      $fingerprint = $tracked[$hash] ?? NULL;
      if ($fingerprint === NULL) {
        $new[] = $url;
      }
      elseif ($fingerprint !== $url->fingerprintOf()) {
        $changed[$hash] = $url;
      }
      if (!isset($seen[$hash])) {
        $before[$hash] = $fingerprint;
      }
    }

    $this->trackedUrls->add($new);
    $this->trackedUrls->replace($changed);
    $this->trackedUrls->markSeen($before);
  }

}
