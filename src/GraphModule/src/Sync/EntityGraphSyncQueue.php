<?php

declare(strict_types=1);

namespace Drupal\graph\Sync;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\graph\Sync\Event\GraphSyncedEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Queues changed entities to sync in each live graph.
 *
 * Entities that are created, changed or deleted wait in the queue, to be synced in each graph kept up to date as
 * content is saved (LiveGraphs, and EntityGraphSync of dpi/graph-drupal). Each entity is synced once, however often the
 * entity was saved. With no live graph, nothing is queued. An origin of another site source, such as the usage of a
 * file, is queued the same way, and is synced in the graphs that have the source.
 *
 * An entity is synced with the embedded entities, such as the paragraphs of a page (EntityGraphSync::embedded()).
 *
 * Entities are synced once the database transaction of the save commits. So the graph is read and written after the
 * save is complete, including the saves the save led to, such as the paragraphs of a host. Nothing is synced for a save
 * that is rolled back. Outside a transaction, entities are synced immediately. A failure is logged, never thrown, as
 * the save before the sync has already happened.
 *
 * @internal
 */
final class EntityGraphSyncQueue {

  /**
   * The queued entities and origins, keyed "entity type:id" or by node id.
   *
   * @var array<string, \Dpi\Graph\Bridge\Drupal\Entity\EntityId|\Dpi\Graph\Id\NodeId>
   */
  private array $pending = [];

  /**
   * Whether a flush is scheduled for the end of the transaction.
   */
  private bool $scheduled = FALSE;

  /**
   * @param \Closure(): \Dpi\Graph\Bridge\Drupal\Sync\EntityGraphSync $sync
   *   Builds the service that syncs the graph with an entity. The service, with the sources and the file systems the
   *   listeners find, is built only when an entity is added.
   * @param \Drupal\graph\Sync\LiveGraphs $graphs
   *   The graphs to write to. Each store is built only when there is something to write.
   * @param \Drupal\Core\Database\Connection $database
   *   The Drupal database, for the transaction of a save.
   * @param \Psr\Log\LoggerInterface $logger
   *   Logs a failed update.
   * @param \Dpi\Graph\Bridge\Drupal\Source\EntityGraphDispatcherLocator $dispatchers
   *   The dispatchers of the entity source, by namespace. Each graph is synced with the listeners enabled for the graph
   *   namespace.
   * @param \Symfony\Contracts\EventDispatcher\EventDispatcherInterface $eventDispatcher
   *   Dispatches a GraphSyncedEvent for each graph that was synced.
   */
  public function __construct(
    #[AutowireServiceClosure(Bridge\Sync\EntityGraphSync::class)]
    private readonly \Closure $sync,
    private readonly LiveGraphs $graphs,
    private readonly Connection $database,
    #[Autowire(service: 'logger.channel.graph')]
    private readonly LoggerInterface $logger,
    private readonly Bridge\Source\EntityGraphDispatcherLocator $dispatchers,
    private readonly EventDispatcherInterface $eventDispatcher,
  ) {
  }

  /**
   * Adds an entity, or an origin of another site source.
   *
   * An entity is added when a live graph exists and the graphs have entities of the entity type. An origin is added
   * when a source has the origin (EntityGraphSync::ownsOrigin()).
   */
  public function add(Bridge\Entity\EntityId|Id\NodeId $origin): void {
    if (!$this->graphs->any()) {
      return;
    }
    $applies = $origin instanceof Bridge\Entity\EntityId ? $this->sync()->applies($origin->entityTypeId) : $this->sync()->ownsOrigin($origin);
    if (!$applies) {
      return;
    }
    $this->pending[$origin instanceof Bridge\Entity\EntityId ? (string) $origin : $origin->value] = $origin;

    $transactions = $this->database->transactionManager();
    if (!$transactions->inTransaction()) {
      $this->flush();
    }
    elseif (!$this->scheduled) {
      $this->scheduled = TRUE;
      $transactions->addPostTransactionCallback($this->afterTransaction(...));
    }
  }

  /**
   * Adds the entities embedded in a deleted entity, such as the paragraphs (EntityGraphSync::embedded()).
   *
   * Once the entity is deleted, the embedded entities can no longer be found from the entity id. The paragraphs still
   * exist, orphaned, until Entity Reference Revisions purges them.
   */
  public function addEmbedded(ContentEntityInterface $entity): void {
    if (!$this->graphs->any() || !$this->sync()->applies($entity->getEntityTypeId())) {
      return;
    }
    try {
      $embedded = $this->sync()->embedded($entity);
    }
    catch (\Throwable $e) {
      $this->logger->error('The entities embedded in @origin could not be found: @message', ['@origin' => $entity->getEntityTypeId() . ':' . $entity->id(), '@message' => $e->getMessage()]);
      return;
    }
    foreach ($embedded as $id) {
      $this->add($id);
    }
  }

  /**
   * Syncs the queue once the transaction commits, or clears the queue when the transaction is rolled back.
   */
  private function afterTransaction(bool $success): void {
    $this->scheduled = FALSE;
    if ($success) {
      $this->flush();
    }
    else {
      $this->pending = [];
    }
  }

  private function sync(): Bridge\Sync\EntityGraphSync {
    return ($this->sync)();
  }

  /**
   * Adds the embedded entities of each queued entity (EntityGraphSync::embedded()), such as the paragraphs of a page.
   *
   * The label of a paragraph names the page, so saving the page does not need the paragraphs to be saved again. A
   * failure to find the embedded entities is logged, and the entity is synced without the embedded entities.
   *
   * @param array<string, \Dpi\Graph\Bridge\Drupal\Entity\EntityId|\Dpi\Graph\Id\NodeId> $pending
   *   The queued entities and origins, keyed "entity type:id" or by node id.
   *
   * @return array<string, \Dpi\Graph\Bridge\Drupal\Entity\EntityId|\Dpi\Graph\Id\NodeId>
   *   The queued entities and origins, with the embedded entities.
   */
  private function withEmbedded(array $pending): array {
    // The embedded entities of an entity include what is embedded in those entities. So an entity that was found as
    // embedded in another queued entity is not looked up again. A host is queued after the paragraphs of the host, so
    // the last queued entities are looked up first.
    $found = [];
    foreach (\array_reverse($pending, TRUE) as $key => $origin) {
      if (!$origin instanceof Bridge\Entity\EntityId || isset($found[$key])) {
        continue;
      }
      try {
        foreach ($this->sync()->embedded($origin) as $embedded) {
          $found[(string) $embedded] = TRUE;
          $pending[(string) $embedded] ??= $embedded;
        }
      }
      catch (\Throwable $e) {
        $this->logger->error('The entities embedded in @origin could not be found: @message', ['@origin' => $key, '@message' => $e->getMessage()]);
      }
    }
    return $pending;
  }

  /**
   * Syncs every queued entity and origin.
   *
   * An origin of another site source is synced only in the graphs that have the source. A GraphSyncedEvent is
   * dispatched for each graph, with the plans that were applied. A failure of a listener is logged.
   */
  private function flush(): void {
    $pending = $this->pending;
    $this->pending = [];
    if ($pending === []) {
      return;
    }
    $pending = $this->withEmbedded($pending);

    foreach ($this->graphs->graphs() as $graphId => $graph) {
      try {
        $store = $this->graphs->store($graph);
      }
      catch (\Throwable $e) {
        $this->logger->error('The @graph graph could not be updated: @message', ['@graph' => $graphId, '@message' => $e->getMessage()]);
        continue;
      }
      // Use the listeners enabled for the graph namespace.
      // This approach is not ideal, but is simpler than three or four layers of injection with a `with` approach.
      $plans = [];
      $this->dispatchers->in(
        connection: $graph->connection(),
        namespace: $graph->namespace(),
        work: function () use ($pending, $store, $graph, $graphId, &$plans): void {
          foreach ($pending as $key => $origin) {
            // An origin of another site source is synced only when the graph has the source.
            $source = $origin instanceof Id\NodeId ? $this->sync()->sourceOf($origin) : NULL;
            if ($source !== NULL && !$graph->hasSource($source)) {
              continue;
            }
            try {
              $plans[] = $this->sync()->sync($store, $origin);
            }
            catch (\Throwable $e) {
              $this->logger->error('The @graph graph could not be updated for @origin: @message', [
                '@graph' => $graphId,
                '@origin' => $key,
                '@message' => $e->getMessage(),
              ]);
            }
          }
        });
      if ($plans === []) {
        continue;
      }
      try {
        $this->eventDispatcher->dispatch(new GraphSyncedEvent($graph, $plans));
      }
      catch (\Throwable $e) {
        $this->logger->error('A listener of the update of the @graph graph failed: @message', ['@graph' => $graphId, '@message' => $e->getMessage()]);
      }
    }
  }

}
