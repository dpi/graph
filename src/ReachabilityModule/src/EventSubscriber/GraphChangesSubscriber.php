<?php

declare(strict_types=1);

namespace Drupal\reachability\EventSubscriber;

use Dpi\Graph\Id\NodeId;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Sync\Event\GraphSeededEvent;
use Drupal\graph\Sync\Event\GraphSyncedEvent;
use Drupal\reachability\CheckedGraph;
use Drupal\reachability\Messenger\SyncChangedUrls\SyncChangedUrls;
use Drupal\reachability\Settings\ReachabilitySettings;
use Drupal\reachability\Sync\SyncRequest;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Syncs the URLs after the checked graph changes.
 *
 * - After a seed that succeeded, a sync of every URL is requested (SyncRequest), when the sync-after-seed setting is
 *   enabled. A failed seed is skipped, because a sync of a graph with only part of the nodes removes URLs.
 * - After changed entities and origins are synced in the graph, a SyncChangedUrls message is sent with the nodes that
 *   the changes involve, when the sync-after-changes setting is enabled. The bus handles the message at once, unless
 *   the site routes the message to a transport. A sync of every URL is requested when the message cannot be sent.
 * - A change of a graph that is not the checked graph is skipped.
 *
 * @internal
 */
final readonly class GraphChangesSubscriber implements EventSubscriberInterface {

  public function __construct(
    private ReachabilitySettings $settings,
    private CheckedGraph $checkedGraph,
    private SyncRequest $request,
    private MessageBusInterface $bus,
    #[Autowire(service: 'logger.channel.reachability')]
    private LoggerInterface $logger,
  ) {
  }

  public static function getSubscribedEvents(): array {
    return [
      GraphSeededEvent::class => 'onSeeded',
      GraphSyncedEvent::class => 'onSynced',
    ];
  }

  public function onSeeded(GraphSeededEvent $event): void {
    if ($event->succeeded && $this->settings->syncAfterSeed() && $this->isChecked($event->graph)) {
      $this->request->request();
    }
  }

  public function onSynced(GraphSyncedEvent $event): void {
    if ($event->isEmpty() || !$this->settings->syncAfterChanges() || !$this->isChecked($event->graph)) {
      return;
    }

    try {
      $this->bus->dispatch(new SyncChangedUrls(
        graph: (string) $event->graph->id(),
        nodes: \array_map(static fn(NodeId $node): string => $node->value, $event->nodes()),
      ));
    }
    catch (\Throwable $e) {
      $this->request->request();
      $this->logger->error('The sync of the URLs of the changed content could not be sent, so a sync of every URL is requested: @message', ['@message' => $e->getMessage()]);
    }
  }

  private function isChecked(Graph $graph): bool {
    return $this->checkedGraph->graph()?->id() === $graph->id();
  }

}
