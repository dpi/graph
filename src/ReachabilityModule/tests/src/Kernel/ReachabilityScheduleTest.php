<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Kernel;

use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Id\NodeId;
use Dpi\Graph\Props\EdgeProps;
use Dpi\Graph\Props\NodeProps;
use Dpi\Graph\Source\Remote\RemoteNode;
use Dpi\Graph\Source\Remote\RemoteUrls;
use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\graph\Entity\Graph;
use Drupal\KernelTests\KernelTestBase;
use Drupal\reachability\CheckedGraph;
use Drupal\reachability\DependencyInjection\RunTransportsPass;
use Drupal\reachability\EventSubscriber\ScheduleIntervalSubscriber;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchHosts;
use Drupal\reachability\Fetch\FetchKind;
use Drupal\reachability\Lock\LockBackendStore;
use Drupal\reachability\Messenger\DispatchFetches\DispatchFetches;
use Drupal\reachability\Messenger\FetchMedia\FetchMedia;
use Drupal\reachability\Messenger\FetchUrl\FetchUrl;
use Drupal\reachability\Messenger\ReachabilitySchedule;
use Drupal\reachability\Messenger\SyncRequestedUrls\SyncRequestedUrls;
use Drupal\reachability\Messenger\SyncUrls\SyncUrls;
use Drupal\reachability\Run\ReachabilityRunCommand;
use Drupal\reachability\Schedule\CheckpointItem;
use Drupal\reachability\Schedule\CheckpointState;
use Drupal\reachability\Settings\ReachabilitySettings;
use Drupal\reachability\Sync\SyncRequest;
use Drupal\reachability\Sync\SyncState;
use Drupal\reachability\Url\TrackedUrl;
use Drupal\reachability\Url\TrackedUrls;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Container\ContainerInterface;
use Safe\DateTimeImmutable;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Generator\MessageGenerator;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Tests the reachability schedule, which sends a sync of the URLs once per sync interval.
 *
 * The test reads the schedule transport as a worker does, with a mock clock, and dispatches what the transport gives.
 */
#[Attributes\CoversClass(ReachabilitySchedule::class)]
#[Attributes\CoversClass(CheckpointState::class)]
#[Attributes\CoversClass(CheckpointItem::class)]
#[Attributes\CoversClass(LockBackendStore::class)]
#[Attributes\CoversClass(ScheduleIntervalSubscriber::class)]
#[Attributes\CoversClass(ReachabilityRunCommand::class)]
#[Attributes\CoversClass(RunTransportsPass::class)]
#[Attributes\Group('reachability')]
#[Attributes\RunTestsInSeparateProcesses]
final class ReachabilityScheduleTest extends KernelTestBase {

  /**
   * The transport the test routes the fetches to.
   */
  private const FETCH_TRANSPORT = 'test_fetches';

  protected static $modules = [
    'system',
    'user',
    'pinto',
    'graph',
    'sm',
    'sm_scheduler',
    'reachability',
  ];

  /**
   * The store of the `site` graph.
   */
  private ?\Dpi\Graph\GraphStoreInterface $store = NULL;

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // GraphServiceProvider::process() reads this parameter later. The default connection is the Drupal database.
    $container->setParameter('graph.default', 'drupal');
    // The clock of the schedule transport, which the test moves on.
    $container->register('sm_scheduler.clock', MockClock::class)->addArgument('2026-01-01 00:00:00 UTC')->setPublic(TRUE);
    $container->setAlias('test.routable_message_bus', 'messenger.routable_message_bus')->setPublic(TRUE);
    $container->setAlias('test.receiver_locator', 'messenger.receiver_locator')->setPublic(TRUE);
    // The site routes the fetches to a transport of its own, which the run command finds: once by the transport's
    // alias and once by the transport's service id. The sync is routed to a synchronous transport, which the run
    // command does not consume.
    $transports = $container->getParameter('sm.transports');
    \assert(\is_array($transports));
    $transports[self::FETCH_TRANSPORT] = ['dsn' => 'drupal-sql://default?queue_name=' . self::FETCH_TRANSPORT];
    $container->setParameter('sm.transports', $transports);
    $container->setParameter('sm.routing', [
      SyncUrls::class => 'synchronous',
      FetchUrl::class => self::FETCH_TRANSPORT,
      FetchMedia::class => 'sm.transport.' . self::FETCH_TRANSPORT,
    ]);
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('reachability', [TrackedUrls::TABLE, TrackedUrls::ORIGIN_TABLE, TrackedUrls::SEEN_TABLE, Fetches::TABLE, Fetches::STATE_TABLE, FetchHosts::TABLE]);
    $this->installConfig(['system', 'graph', 'reachability']);
    $this->config('graph.settings')->set('default-graph', 'site')->save();
    // The graph of the `drupal` connection outlives the test, so the test has a namespace of its own, dropped in
    // tearDown().
    $graph = Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal', 'namespace' => 'reachability_' . \bin2hex(\random_bytes(4))]);
    $graph->save();
    $checked = $this->container->get(CheckedGraph::class);
    self::assertInstanceOf(CheckedGraph::class, $checked);
    $this->store = $checked->store($graph);
    $this->store->ensureSchema();
    $resource = (new RemoteUrls())->resource('https://example.com/foo');
    self::assertNotNull($resource);
    $node = RemoteNode::of($resource);
    $this->store->upsertNode($node->id(), $node->props());
    // A link to the URL, so the URL has a use.
    $this->store->upsertNode(NodeId::of('test:linker'), NodeProps::of(['type' => 'test']));
    $this->store->connect(NodeId::of('test:linker'), $node->id(), EdgeProps::of(['relation' => 'link']));
  }

  protected function tearDown(): void {
    // The tables of the namespace are dropped, so a later test in the same database does not list the namespace.
    if ($this->store instanceof AdapterGraphStore) {
      $this->store->drop();
    }
    parent::tearDown();
  }

  /**
   * Tests that the schedule sends a sync once per interval, and once for the runs a stopped worker missed.
   */
  public function testSchedule(): void {
    $this->config('reachability.settings')->set('sync-interval', 3600)->set('fetch-interval', 0)->save();
    $clock = $this->clock();
    $state = $this->container->get(SyncState::class);
    self::assertInstanceOf(SyncState::class, $state);

    // The first run is one interval after the worker starts.
    self::assertSame(0, $this->tick());
    $clock->sleep(3599);
    self::assertSame(0, $this->tick());
    $clock->sleep(1);
    self::assertSame(1, $this->tick());
    self::assertNotNull($state->lastSync());
    self::assertSame(1, $this->container->get(TrackedUrls::class)?->count());
    self::assertSame(0, $this->tick());

    // Three runs missed send one sync.
    $clock->sleep(3 * 3600);
    self::assertSame(1, $this->tick());
    self::assertSame(0, $this->tick());

    // The checkpoint is in the key-value store.
    self::assertSame(['scheduler_checkpoint_' . ReachabilitySchedule::NAME], \array_keys($this->container->get('keyvalue')->get(CheckpointState::COLLECTION)->getAll()));
  }

  /**
   * Tests that a sync and fetch interval of 0 is a schedule with only the check for a requested sync.
   */
  public function testDisabled(): void {
    $this->config('reachability.settings')->set('sync-interval', 0)->set('fetch-interval', 0)->save();
    $settings = $this->container->get(ReachabilitySettings::class);
    $state = $this->container->get(CheckpointState::class);
    self::assertInstanceOf(ReachabilitySettings::class, $settings);
    self::assertInstanceOf(CheckpointState::class, $state);
    // sm_scheduler registers each schedule under an id of its own, so the schedule is built here.
    $schedule = new ReachabilitySchedule($settings, $state, $this->locks());
    self::assertSame([SyncRequestedUrls::class], $this->messageClasses($schedule));
    $this->clock()->sleep(86400 * 2);
    self::assertSame(0, $this->tick());
    self::assertSame(0, $this->container->get(TrackedUrls::class)?->count());
  }

  /**
   * Tests that the schedule syncs the URLs within a minute of a request for a sync.
   */
  public function testRequested(): void {
    $this->config('reachability.settings')->set('sync-interval', 0)->set('fetch-interval', 0)->save();
    $clock = $this->clock();
    $request = $this->container->get(SyncRequest::class);
    self::assertInstanceOf(SyncRequest::class, $request);
    $this->tick();

    // No request waits, so the check reads nothing from the graph.
    $clock->sleep(ReachabilitySchedule::REQUEST_INTERVAL);
    $this->tick();
    self::assertSame(0, $this->container->get(TrackedUrls::class)?->count());

    $request->request();
    self::assertNotNull($request->requestedAt());
    $clock->sleep(ReachabilitySchedule::REQUEST_INTERVAL);
    $this->tick();
    self::assertSame(1, $this->container->get(TrackedUrls::class)?->count());
    self::assertNull($request->requestedAt());
  }

  /**
   * Tests that the fetches are dispatched every few seconds while fetching is enabled.
   */
  public function testDispatchFetches(): void {
    $this->config('reachability.settings')->set('sync-interval', 0)->save();
    $settings = $this->container->get(ReachabilitySettings::class);
    $state = $this->container->get(CheckpointState::class);
    self::assertInstanceOf(ReachabilitySettings::class, $settings);
    self::assertInstanceOf(CheckpointState::class, $state);
    self::assertSame([SyncRequestedUrls::class, DispatchFetches::class], $this->messageClasses(new ReachabilitySchedule($settings, $state, $this->locks())));
  }

  /**
   * Tests that the worker that holds the lock of the schedule keeps sending the messages, and another worker sends none.
   *
   * The test lock backend grants every lock, so each worker here has a database lock backend of its own, as two
   * processes do.
   */
  public function testLock(): void {
    $this->config('reachability.settings')->set('sync-interval', 0)->save();
    $settings = $this->container->get(ReachabilitySettings::class);
    $state = $this->container->get(CheckpointState::class);
    self::assertInstanceOf(ReachabilitySettings::class, $settings);
    self::assertInstanceOf(CheckpointState::class, $state);
    $database = $this->container->get('database');
    self::assertInstanceOf(Connection::class, $database);
    $clock = $this->clock();
    $worker = static fn(): MessageGenerator => new MessageGenerator(new ReachabilitySchedule($settings, $state, new LockFactory(new LockBackendStore(new DatabaseLockBackend($database)))), ReachabilitySchedule::NAME, $clock);
    $sent = static fn(MessageGenerator $generator): int => \count(\iterator_to_array($generator->getMessages(), FALSE));
    $first = $worker();
    $second = $worker();

    // The first run starts the schedule.
    self::assertSame(0, $sent($first));
    foreach ([1, 2, 3] as $run) {
      $clock->sleep(ReachabilitySchedule::DISPATCH_INTERVAL);
      self::assertSame(1, $sent($first), 'Run ' . $run);
      self::assertSame(0, $sent($second), 'Run ' . $run);
    }
  }

  /**
   * Tests that the run command handles what is due, including the fetches the run queued, then stops.
   */
  public function testRunCommand(): void {
    self::assertFalse($this->container->has(ReachabilityRunCommand::class));
    // Enabling the command rebuilds the container.
    $this->config('reachability.settings')->set('sync-interval', 3600)->set('run-command', TRUE)->save();
    $responses = new MockHandler([new Response(200)]);
    $this->container->set('http_client', new Client(['handler' => HandlerStack::create($responses)]));
    $command = $this->container->get(ReachabilityRunCommand::class);
    self::assertInstanceOf(ReachabilityRunCommand::class, $command);
    $tester = new CommandTester($command);

    // The first run starts the schedule: nothing is due yet.
    self::assertSame(Command::SUCCESS, $tester->execute([]));
    self::assertStringContainsString('Handled 0 messages, 0 failed.', $tester->getDisplay());

    // One interval later, the run syncs, checks for a requested sync, dispatches the fetch of the new URL, and
    // fetches the URL.
    $this->clock()->sleep(3600);
    self::assertSame(Command::SUCCESS, $tester->execute([]));
    self::assertStringContainsString('Handled 4 messages, 0 failed.', $tester->getDisplay());
    self::assertCount(0, $responses);
    $hash = TrackedUrl::hash('https://example.com/foo');
    self::assertSame(200, $this->container->get(Fetches::class)?->history($hash, FetchKind::Link)[0]['status'] ?? NULL);

    // The next fetch is due tomorrow, so nothing is due.
    self::assertSame(Command::SUCCESS, $tester->execute([]));
    self::assertStringContainsString('Handled 0 messages, 0 failed.', $tester->getDisplay());

    self::assertSame(Command::INVALID, $tester->execute(['--time-limit' => '0']));
  }

  /**
   * Tests that the run command consumes the schedule and the transports the site routes the messages to.
   */
  public function testRunCommandTransports(): void {
    self::assertSame(['scheduler_' . ReachabilitySchedule::NAME, self::FETCH_TRANSPORT], $this->container->getParameter(RunTransportsPass::PARAMETER));
  }

  /**
   * Tests computing and keeping a checkpoint value.
   */
  public function testCheckpointState(): void {
    $state = $this->container->get(CheckpointState::class);
    self::assertInstanceOf(CheckpointState::class, $state);
    $computed = 0;
    $callback = static function (ItemInterface $item) use (&$computed): string {
      self::assertSame('key', $item->getKey());
      self::assertFalse($item->isHit());
      self::assertNull($item->get());
      self::assertSame([], $item->tag('a')->expiresAfter(10)->expiresAt(NULL)->getMetadata());
      self::assertSame('set', $item->set('set')->get());
      self::assertTrue($item->isHit());
      return 'value ' . ++$computed;
    };
    self::assertSame('value 1', $state->get('key', $callback));
    self::assertSame('value 1', $state->get('key', $callback));
    self::assertSame('value 2', $state->get('key', $callback, \INF));
    self::assertTrue($state->delete('key'));
    self::assertSame('value 3', $state->get('key', $callback));
  }

  /**
   * Tests that changing the sync or fetch interval tells the workers to stop, and other changes do not.
   */
  public function testIntervalChanged(): void {
    $signal = $this->container->get('cache.messenger.restart_workers_signal');
    self::assertInstanceOf(CacheItemPoolInterface::class, $signal);
    $worker = static function () use ($signal): void {
      $signal->save($signal->getItem('worker')->set(TRUE));
    };

    $worker();
    $this->config('reachability.settings')->set('graph', 'other')->save();
    self::assertTrue($signal->getItem('worker')->isHit());

    $this->config('reachability.settings')->set('sync-interval', 60)->save();
    self::assertFalse($signal->getItem('worker')->isHit());

    $worker();
    $this->config('reachability.settings')->set('fetch-interval', 0)->save();
    self::assertFalse($signal->getItem('worker')->isHit());
  }

  /**
   * Reads the schedule transport once, as a worker does, and dispatches each message.
   *
   * @return int<0, max>
   *   The number of syncs sent on the sync interval (SyncUrls).
   */
  private function tick(): int {
    $receivers = $this->container->get('test.receiver_locator');
    self::assertInstanceOf(ContainerInterface::class, $receivers);
    $transport = $receivers->get('scheduler_' . ReachabilitySchedule::NAME);
    self::assertInstanceOf(ReceiverInterface::class, $transport);
    $bus = $this->container->get('test.routable_message_bus');
    self::assertInstanceOf(MessageBusInterface::class, $bus);
    $sent = 0;
    foreach ($transport->get() as $envelope) {
      self::assertInstanceOf(Envelope::class, $envelope);
      self::assertContains($envelope->getMessage()::class, [SyncUrls::class, SyncRequestedUrls::class]);
      $bus->dispatch($envelope);
      $sent += (int) ($envelope->getMessage() instanceof SyncUrls);
    }

    return $sent;
  }

  /**
   * Gets the class of the message of each recurring message of a schedule.
   *
   * @phpstan-return list<class-string>
   */
  private function messageClasses(ReachabilitySchedule $schedule): array {
    $classes = [];
    foreach ($schedule->getSchedule()->getRecurringMessages() as $recurring) {
      foreach ($recurring->getProvider()->getMessages(new MessageContext('', '', $recurring->getTrigger(), new DateTimeImmutable())) as $message) {
        $classes[] = $message::class;
      }
    }

    return $classes;
  }

  /**
   * Gets the factory of the module's locks.
   */
  private function locks(): LockFactory {
    $locks = $this->container->get('reachability.lock_factory');
    self::assertInstanceOf(LockFactory::class, $locks);

    return $locks;
  }

  /**
   * Gets the clock of the schedule transport.
   */
  private function clock(): MockClock {
    $clock = $this->container->get('sm_scheduler.clock');
    self::assertInstanceOf(MockClock::class, $clock);

    return $clock;
  }

}
