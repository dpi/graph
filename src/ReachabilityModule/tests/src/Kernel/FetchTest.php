<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Kernel;

use Dpi\Graph\Source\Remote\RemoteUrls;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\RfcLogLevel;
use Drupal\KernelTests\KernelTestBase;
use Drupal\reachability\Fetch\ClaimedFetch;
use Drupal\reachability\Fetch\Fetcher\FetchFailedException;
use Drupal\reachability\Fetch\Fetcher\FetchFailure;
use Drupal\reachability\Fetch\Fetcher\FetchRequest;
use Drupal\reachability\Fetch\Fetcher\FetchResponse;
use Drupal\reachability\Fetch\Fetcher\LinkFetcher;
use Drupal\reachability\Fetch\Fetcher\MediaFetcher;
use Drupal\reachability\Fetch\Fetcher\OembedHttpClient;
use Drupal\reachability\Fetch\Fetcher\OembedStatusException;
use Drupal\reachability\Fetch\Fetches;
use Drupal\reachability\Fetch\FetchHosts;
use Drupal\reachability\Fetch\FetchKind;
use Drupal\reachability\Fetch\FetchRedirects;
use Drupal\reachability\Fetch\FetchResult;
use Drupal\reachability\Fetch\FetchRunner;
use Drupal\reachability\Fetch\StartedFetch;
use Drupal\reachability\Messenger\DispatchFetches\DispatchFetches;
use Drupal\reachability\Messenger\DispatchFetches\DispatchFetchesHandler;
use Drupal\reachability\Messenger\FetchMedia\FetchMedia;
use Drupal\reachability\Messenger\FetchMedia\FetchMediaHandler;
use Drupal\reachability\Messenger\FetchUrl\FetchUrl;
use Drupal\reachability\Messenger\FetchUrl\FetchUrlHandler;
use Drupal\reachability\Settings\ReachabilitySettings;
use Drupal\reachability\Url\GraphUrls;
use Drupal\reachability\Url\TrackedUrl;
use Drupal\reachability\Url\TrackedUrls;
use Drupal\Tests\reachability\Log\RecordingLogger;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\RequestOptions;
use GuzzleHttp\TransferStats;
use PHPUnit\Framework\Attributes;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Tests dispatching and fetching the URLs of the URL table, one fetch of a host at a time, a host interval apart.
 *
 * The HTTP client answers from a queue of responses. The test keeps the fetch messages a dispatch sends, and handles
 * each message itself. The test moves the time of the site.
 */
#[Attributes\CoversClass(DispatchFetchesHandler::class)]
#[Attributes\CoversClass(FetchUrlHandler::class)]
#[Attributes\CoversClass(ClaimedFetch::class)]
#[Attributes\CoversClass(FetchKind::class)]
#[Attributes\CoversClass(FetchRunner::class)]
#[Attributes\CoversClass(OembedStatusException::class)]
#[Attributes\CoversClass(OembedHttpClient::class)]
#[Attributes\CoversClass(MediaFetcher::class)]
#[Attributes\CoversClass(FetchMediaHandler::class)]
#[Attributes\CoversClass(Fetches::class)]
#[Attributes\CoversClass(FetchHosts::class)]
#[Attributes\CoversClass(FetchResult::class)]
#[Attributes\CoversClass(StartedFetch::class)]
#[Attributes\CoversClass(LinkFetcher::class)]
#[Attributes\CoversClass(FetchRequest::class)]
#[Attributes\CoversClass(FetchResponse::class)]
#[Attributes\CoversClass(FetchRedirects::class)]
#[Attributes\CoversClass(FetchFailure::class)]
#[Attributes\CoversClass(FetchFailedException::class)]
#[Attributes\CoversClass(ReachabilitySettings::class)]
#[Attributes\Group('reachability')]
#[Attributes\RunTestsInSeparateProcesses]
final class FetchTest extends KernelTestBase {

  /**
   * The host interval of the installed settings, in seconds.
   */
  private const HOST_INTERVAL = 12;

  /**
   * The fetch interval of the installed settings, in seconds.
   */
  private const FETCH_INTERVAL = 86400;

  protected static $modules = [
    'system',
    'user',
    'pinto',
    'graph',
    'sm',
    'reachability',
  ];

  /**
   * The URIs of the requests a test recorded, in order.
   *
   * @var list<string>
   */
  private array $requests = [];

  /**
   * The responses of the HTTP client, in order.
   */
  private MockHandler $responses;

  /**
   * The time the test starts at, as a Unix timestamp.
   */
  private int $start;

  /**
   * The current time of the site, as a Unix timestamp.
   */
  private int $now;

  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('reachability', [TrackedUrls::TABLE, TrackedUrls::ORIGIN_TABLE, TrackedUrls::SEEN_TABLE, Fetches::TABLE, Fetches::STATE_TABLE, FetchHosts::TABLE]);
    $this->installConfig(['reachability']);
    $this->responses = new MockHandler();
    $this->container->set('http_client', new Client(['handler' => HandlerStack::create(self::onHeadersAfterResponse($this->responses))]));
    $this->start = $this->now = \time();
    $time = $this->createStub(TimeInterface::class);
    $time->method('getCurrentTime')->willReturnCallback(fn(): int => $this->now);
    $time->method('getRequestTime')->willReturnCallback(fn(): int => $this->now);
    $this->container->set('datetime.time', $time);
  }

  /**
   * Tests that the default settings are read.
   */
  public function testSettings(): void {
    $settings = $this->service(ReachabilitySettings::class);
    self::assertSame(86400, $settings->fetchInterval());
    self::assertSame(12, $settings->hostInterval());
    self::assertSame(20, $settings->fetchConcurrency());
    self::assertSame(10, $settings->fetchKeep());
    self::assertSame(7776000, $settings->fetchMaxAge());

    $this->config('reachability.settings')->set('fetch-interval', -1)->set('host-interval', 0)->set('fetch-concurrency', 0)->set('fetch-keep', -1)->save();
    self::assertSame(ReachabilitySettings::DEFAULT_FETCH_INTERVAL, $settings->fetchInterval());
    self::assertSame(1, $settings->hostInterval());
    self::assertSame(1, $settings->fetchConcurrency());
    self::assertSame(ReachabilitySettings::DEFAULT_FETCH_KEEP, $settings->fetchKeep());
  }

  /**
   * Tests that a new URL is dispatched, fetched, recorded, and due again one fetch interval after the fetch started.
   */
  public function testFetch(): void {
    $hash = $this->addUrl('https://example.com/a');
    // A new URL is due now.
    self::assertSame(0, $this->service(Fetches::class)->due($hash, FetchKind::Link, self::FETCH_INTERVAL)?->getTimestamp());

    $messages = $this->dispatch();
    self::assertCount(1, $messages);
    self::assertSame($hash, $messages[0]->hash);
    self::assertEquals($this->at(0), $messages[0]->claimed);

    $this->responses->append(new Response(200));
    $this->fetch($messages[0]);
    $history = $this->service(Fetches::class)->history($hash, FetchKind::Link);
    self::assertCount(1, $history);
    self::assertSame(200, $history[0]['status']);
    self::assertNull($history[0]['error']);
    self::assertEquals($this->at(0), $history[0]['fetched']);
    self::assertEquals($this->at(86400), $this->service(Fetches::class)->due($hash, FetchKind::Link, self::FETCH_INTERVAL));
    self::assertEquals($this->at(self::HOST_INTERVAL), $this->service(FetchHosts::class)->free('example.com'));
    // The last fetch is in the fetch state.
    $state = $this->service(Connection::class)->select(Fetches::STATE_TABLE, 's')->fields('s', ['last_fetched', 'last_status', 'claimed'])->condition('url_hash', $hash)->execute()?->fetchAssoc();
    self::assertEquals(['last_fetched' => $this->start, 'last_status' => 200, 'claimed' => 0], $state);

    // The URL is not due again until the fetch interval passed.
    $this->moveTo(3600);
    self::assertSame([], $this->dispatch());
    $this->moveTo(86400);
    self::assertCount(1, $this->dispatch());
  }

  /**
   * Tests that a new fetch interval applies at once to a URL fetched already: due one new interval after its last start.
   */
  public function testIntervalChange(): void {
    $hash = $this->addUrl('https://example.com/a');
    $fetches = $this->service(Fetches::class);
    [$message] = $this->dispatch();
    $this->responses->append(new Response(200));
    $this->fetch($message);
    $this->moveTo(3600);
    self::assertSame([], $this->dispatch());

    // A shorter interval: the URL fetched an hour ago is due now, not tomorrow.
    $this->config('reachability.settings')->set('fetch-interval', 3600)->save();
    self::assertEquals($this->at(3600), $fetches->due($hash, FetchKind::Link, 3600));
    [$message] = $this->dispatch();
    self::assertSame($hash, $message->hash);
    $this->responses->append(new Response(200));
    $this->fetch($message);

    // A longer interval: the URL is not due one old interval after its last start, only one new interval after.
    $this->config('reachability.settings')->set('fetch-interval', 7200)->save();
    $this->moveTo(3600 + 3600);
    self::assertSame([], $this->dispatch());
    $this->moveTo(3600 + 7200);
    self::assertCount(1, $this->dispatch());
  }

  /**
   * Tests that a dispatch sends one fetch of each host, and the next URL of a host once the host interval passed.
   */
  public function testOneFetchPerHost(): void {
    $first = $this->addUrl('https://example.com/a');
    $second = $this->addUrl('https://example.com/b');
    $other = $this->addUrl('https://other.example.org/');

    $messages = $this->dispatch();
    self::assertCount(2, $messages);
    $hashes = \array_column($messages, 'hash');
    self::assertContains($other, $hashes);
    $firstOfHost = \in_array($first, $hashes, TRUE) ? $first : $second;
    $secondOfHost = $firstOfHost === $first ? $second : $first;

    // The claimed hosts are busy, while the fetches are queued and after.
    self::assertSame([], $this->dispatch());
    $this->responses->append(new Response(200), new Response(404));
    foreach ($messages as $message) {
      $this->fetch($message);
    }
    self::assertSame([], $this->dispatch());
    $this->moveTo(self::HOST_INTERVAL - 1);
    self::assertSame([], $this->dispatch());

    $this->moveTo(self::HOST_INTERVAL);
    $messages = $this->dispatch();
    self::assertCount(1, $messages);
    self::assertSame($secondOfHost, $messages[0]->hash);
    self::assertCount(1, $this->service(Fetches::class)->history($firstOfHost, FetchKind::Link));
  }

  /**
   * Tests that a duplicate, retried, replaced or late message fetches nothing, as does a removed URL or a disabled fetch.
   */
  public function testSkipped(): void {
    $hash = $this->addUrl('https://example.com/a');
    [$message] = $this->dispatch();
    $this->responses->append(new Response(200));
    $this->fetch($message);

    // A duplicate or a retry: the claim was used. The HTTP client has no response left, so a fetch would throw.
    $this->fetch($message);
    // A message with another claim.
    $this->fetch(new FetchUrl(hash: $hash, claimed: $this->at(-10)));
    // A URL the table does not have.
    $this->fetch(new FetchUrl(hash: TrackedUrl::hash('https://removed.example/'), claimed: $this->at(0)));
    self::assertCount(1, $this->service(Fetches::class)->history($hash, FetchKind::Link));

    // Fetching is disabled: nothing is dispatched, and a message is skipped.
    $this->moveTo(86400);
    $this->config('reachability.settings')->set('fetch-interval', 0)->save();
    self::assertSame([], $this->dispatch());
    $this->fetch(new FetchUrl(hash: $hash, claimed: $this->at(86400)));
    self::assertCount(1, $this->service(Fetches::class)->history($hash, FetchKind::Link));
  }

  /**
   * Tests that a message handled after the claim ran out is skipped, and the URL is claimed again once the host is free.
   */
  public function testLostMessage(): void {
    $hash = $this->addUrl('https://example.com/a');
    [$lost] = $this->dispatch();

    // The message is lost: the URL stays claimed, and the host busy until the claim ran out and a fetch would have
    // timed out.
    $busy = Fetches::CLAIM_TTL + FetchRequest::TIMEOUT + self::HOST_INTERVAL;
    self::assertEquals($this->at($busy), $this->service(FetchHosts::class)->free('example.com'));
    $this->moveTo($busy - 1);
    self::assertSame([], $this->dispatch());

    $this->moveTo($busy);
    [$again] = $this->dispatch();
    self::assertSame($hash, $again->hash);

    // The lost message turns up: it is skipped.
    $this->fetch($lost);
    self::assertSame([], $this->service(Fetches::class)->history($hash, FetchKind::Link));
    $this->responses->append(new Response(200));
    $this->fetch($again);
    self::assertCount(1, $this->service(Fetches::class)->history($hash, FetchKind::Link));
  }

  /**
   * Tests that a failed fetch keeps the host free one host interval after the end of the fetch, and the URL waits.
   *
   * The URL waits one fetch interval from the start of the failed fetch.
   */
  public function testFailedFetchHost(): void {
    $first = $this->addUrl('https://example.com/a');
    $second = $this->addUrl('https://example.com/b');
    // The fetch times out after 30 seconds.
    $this->responses->append(function (RequestInterface $request, array $options): ConnectException {
      $this->now += 30;
      return self::curlError($request, $options, 28, 'Timed out');
    });

    [$message] = $this->dispatch();
    $this->fetch($message);
    $history = $this->service(Fetches::class)->history($message->hash, FetchKind::Link);
    self::assertSame(0, $history[0]['status']);
    self::assertSame('The connection or the response timed out.', $history[0]['error']);
    self::assertEquals($this->at(86400), $this->service(Fetches::class)->due($message->hash, FetchKind::Link, self::FETCH_INTERVAL));
    self::assertEquals($this->at(30 + self::HOST_INTERVAL), $this->service(FetchHosts::class)->free('example.com'));

    $this->moveTo(30 + self::HOST_INTERVAL - 1);
    self::assertSame([], $this->dispatch());
    $this->moveTo(30 + self::HOST_INTERVAL);
    $messages = $this->dispatch();
    self::assertCount(1, $messages);
    self::assertSame($message->hash === $first ? $second : $first, $messages[0]->hash);
  }

  /**
   * Tests that a response of 429 Too Many Requests frees the host one host interval after the end of the fetch.
   */
  public function testTooManyRequests(): void {
    $hash = $this->addUrl('https://example.com/a');
    $this->responses->append(function (): Response {
      $this->now += 5;
      return new Response(429);
    });

    [$message] = $this->dispatch();
    $this->fetch($message);
    self::assertSame(429, $this->service(Fetches::class)->history($hash, FetchKind::Link)[0]['status']);
    self::assertEquals($this->at(5 + self::HOST_INTERVAL), $this->service(FetchHosts::class)->free('example.com'));
    self::assertTrue(FetchResult::response(429)->holdsHost());
    self::assertFalse(FetchResult::response(503)->holdsHost());
    self::assertTrue(FetchResult::failed('Timed out')->holdsHost());
  }

  /**
   * Tests that the outcome of each fetch goes to the logger of the URL, and the module log gets what went wrong.
   */
  public function testUrlLog(): void {
    $channel = new RecordingLogger();
    $factory = $this->container->get('logger.factory');
    self::assertInstanceOf(LoggerChannelFactoryInterface::class, $factory);
    $factory->addLogger($channel);
    $ok = $this->addUrl('https://ok.example/');
    $slow = $this->addUrl('https://slow.example/');
    $down = $this->addUrl('https://down.example/');
    // The fetches run in the order of the dispatch, so each response is by host.
    $answer = static fn(RequestInterface $request, array $options): Response|ConnectException => match ($request->getUri()->getHost()) {
      'slow.example' => new Response(429),
      'down.example' => self::curlError($request, $options, 6, 'Could not resolve host'),
      default => new Response(200),
    };
    $this->responses->append($answer, $answer, $answer);
    foreach ($this->dispatch() as $message) {
      $this->fetch($message);
    }

    // A response is a debug record, which the fetch log leaves out. The log channel gives the RFC level. The fetches
    // and the dispatch log to the fetch channel.
    self::assertSame(['reachability.fetch'], \array_keys($channel->messagesBy('channel')));
    $records = $channel->messagesBy('url_hash');
    self::assertArrayNotHasKey($ok, $records);
    $free = $this->at(self::HOST_INTERVAL)->format(\DATE_ATOM);
    self::assertSame([RfcLogLevel::WARNING, 'https://slow.example/: HTTP 429: the host asks to slow down, and waits until ' . $free . '.'], $records[$slow]);
    self::assertSame([RfcLogLevel::WARNING, 'https://down.example/: No response, so the host waits until ' . $free . ': The host name does not resolve. Could not resolve host'], $records[$down]);
  }

  /**
   * Tests that a fetch that throws is recorded, the URL waits the fetch interval, and the host waits after the fetch.
   */
  public function testFetchThrows(): void {
    $hash = $this->addUrl('https://example.com/a');
    $this->responses->append(function (): \RuntimeException {
      $this->now += 10;
      return new \RuntimeException('Broken');
    });

    [$message] = $this->dispatch();
    try {
      $this->fetch($message);
      self::fail('The fetch throws.');
    }
    catch (\RuntimeException $e) {
      self::assertSame('Broken', $e->getMessage());
    }
    $history = $this->service(Fetches::class)->history($hash, FetchKind::Link);
    self::assertSame(0, $history[0]['status']);
    self::assertSame('The request failed.', $history[0]['error']);
    self::assertEquals($this->at(86400), $this->service(Fetches::class)->due($hash, FetchKind::Link, self::FETCH_INTERVAL));
    self::assertEquals($this->at(10 + self::HOST_INTERVAL), $this->service(FetchHosts::class)->free('example.com'));

    // Messenger retries the message: the retry is skipped. The HTTP client has no response left, so a fetch would
    // throw.
    $this->fetch($message);
    self::assertCount(1, $this->service(Fetches::class)->history($hash, FetchKind::Link));
  }

  /**
   * Tests that the fetches running at once are at most the fetch concurrency.
   */
  public function testConcurrency(): void {
    $this->config('reachability.settings')->set('fetch-concurrency', 2)->save();
    foreach (['a', 'b', 'c', 'd'] as $host) {
      $this->addUrl('https://' . $host . '.example/');
    }

    $messages = $this->dispatch();
    self::assertCount(2, $messages);
    self::assertSame([], $this->dispatch());

    // A fetch that ends frees one claim.
    $this->responses->append(new Response(200));
    $this->fetch($messages[0]);
    self::assertCount(1, $this->dispatch());
    self::assertSame([], $this->dispatch());
  }

  /**
   * Tests that a day without workers is caught up a few fetches at a time, one fetch of each host, a host interval apart.
   */
  public function testCatchUp(): void {
    $this->config('reachability.settings')->set('fetch-concurrency', 3)->save();
    $hosts = ['one.example' => 3, 'two.example' => 1, 'three.example' => 1, 'four.example' => 1];
    foreach ($hosts as $host => $count) {
      for ($path = 0; $path < $count; $path++) {
        $this->addUrl('https://' . $host . '/' . $path);
      }
    }
    // Fetch each URL once.
    $fetched = [];
    for ($offset = 0; \count($fetched) < 6; $offset += 60) {
      $this->moveTo($offset);
      foreach ($this->dispatch() as $message) {
        $this->responses->append(new Response(200));
        $this->fetch($message);
        $fetched[] = $message->hash;
      }
    }
    self::assertCount(6, \array_unique($fetched));

    // No worker runs for two days: every URL is due, and every host is free.
    $this->moveTo(2 * 86400);
    $messages = $this->dispatch();
    self::assertCount(3, $messages);
    self::assertSame([], $this->dispatch());
    $hostOf = function (string $hash): string {
      $host = $this->service(Connection::class)->select(Fetches::STATE_TABLE, 's')->fields('s', ['host'])->condition('url_hash', $hash)->execute()?->fetchField();
      self::assertIsString($host);
      return $host;
    };
    self::assertCount(3, \array_unique(\array_map(static fn(FetchUrl|FetchMedia $message): string => $hostOf($message->hash), $messages)));

    // The fetches end, and the next dispatch sends the fourth host. one.example waits for the host interval.
    $this->responses->append(new Response(200), new Response(200), new Response(200));
    foreach ($messages as $message) {
      $this->fetch($message);
    }
    $messages = $this->dispatch();
    self::assertCount(1, $messages);
    $this->responses->append(new Response(200));
    $this->fetch($messages[0]);
    self::assertSame([], $this->dispatch());

    // One host interval later, the next URL of one.example.
    $this->moveTo(2 * 86400 + 60);
    $messages = $this->dispatch();
    self::assertCount(1, $messages);
    self::assertSame('one.example', $hostOf($messages[0]->hash));
  }

  /**
   * Tests that a host without URLs is removed once the host is free, and a host is due again when a URL is added.
   */
  public function testHosts(): void {
    $hash = $this->addUrl('https://example.com/a');
    $hosts = $this->service(FetchHosts::class);
    [$message] = $this->dispatch();
    $this->responses->append(new Response(200));
    $this->fetch($message);

    // The next URL of the host is due tomorrow: a dispatch with the host free sets when the host is next due.
    $this->moveTo(60);
    self::assertSame([], $this->dispatch());
    self::assertSame([], $hosts->due($this->at(60), self::FETCH_INTERVAL, 10));
    self::assertSame(['example.com'], $hosts->due($this->at(86400), self::FETCH_INTERVAL, 10));

    // A URL added is due now.
    $added = $this->addUrl('https://example.com/b');
    [$message] = $this->dispatch();
    self::assertSame($added, $message->hash);
    $this->responses->append(new Response(200));
    $this->fetch($message);

    // The URLs are removed: the host goes once the host is free.
    $this->service(TrackedUrls::class)->remove([$hash, $added]);
    $this->moveTo(120);
    self::assertSame([], $this->dispatch());
    self::assertNull($hosts->free('example.com'));
  }

  /**
   * Tests that the fetches of a URL are kept up to a number and an age, and removed with the URL and the fetch state.
   */
  public function testKeep(): void {
    $hash = $this->addUrl('https://example.com/a');
    $fetches = $this->service(Fetches::class);
    $fetches->record($hash, FetchKind::Link, FetchResult::response(200), $this->at(-300), 2);
    $fetches->record($hash, FetchKind::Link, FetchResult::response(404), $this->at(-200), 2);
    $fetches->record($hash, FetchKind::Link, FetchResult::response(500), $this->at(-100), 2);
    self::assertSame([500, 404], \array_column($fetches->history($hash, FetchKind::Link), 'status'));
    // The last fetch is in the fetch state.
    $state = $this->service(Connection::class)->select(Fetches::STATE_TABLE, 's')->fields('s', ['last_fetched', 'last_status'])->condition('url_hash', $hash)->execute()?->fetchAssoc();
    self::assertEquals(['last_fetched' => $this->start - 100, 'last_status' => 500], $state);

    // A fetch older than the maximum age is removed by a dispatch.
    $this->config('reachability.settings')->set('fetch-max-age', 150)->save();
    $this->dispatch();
    self::assertSame([500], \array_column($fetches->history($hash, FetchKind::Link), 'status'));

    // 0 keeps every fetch.
    $fetches->record($hash, FetchKind::Link, FetchResult::response(200), $this->at(0), 0);
    $fetches->record($hash, FetchKind::Link, FetchResult::response(200), $this->at(0), 0);
    self::assertCount(3, $fetches->history($hash, FetchKind::Link));

    $this->service(TrackedUrls::class)->remove([$hash]);
    self::assertSame([], $fetches->history($hash, FetchKind::Link));
    self::assertEquals(0, $this->service(Connection::class)->select(Fetches::STATE_TABLE)->countQuery()->execute()?->fetchField());
  }

  /**
   * Tests that a fetch that ends after the sync removed its URL leaves nothing behind, and the URL can be added again.
   */
  public function testRemovedWhileFetching(): void {
    $hash = $this->addUrl('https://example.com/a');
    $fetches = $this->service(Fetches::class);
    $database = $this->service(Connection::class);
    [$message] = $this->dispatch();
    $this->service(TrackedUrls::class)->remove([$hash]);

    // The message is skipped, and a fetch that ends is not recorded.
    $this->fetch($message);
    $fetches->record($hash, FetchKind::Link, FetchResult::response(200), $this->at(0), 10);
    self::assertSame([], $fetches->history($hash, FetchKind::Link));
    self::assertNull($fetches->due($hash, FetchKind::Link, self::FETCH_INTERVAL));
    self::assertEquals(0, $database->select(Fetches::STATE_TABLE)->countQuery()->execute()?->fetchField());

    // A state left without its URL is replaced when the URL is added again.
    $database->insert(Fetches::STATE_TABLE)->fields(['url_hash' => $hash, 'kind' => 'link', 'host' => 'example.com', 'started' => $this->now, 'last_status' => 500])->execute();
    self::assertSame($hash, $this->addUrl('https://example.com/a'));
    self::assertSame(0, $fetches->due($hash, FetchKind::Link, self::FETCH_INTERVAL)?->getTimestamp());
    self::assertNull($database->select(Fetches::STATE_TABLE, 's')->fields('s', ['last_status'])->condition('url_hash', $hash)->execute()?->fetchField());
  }

  /**
   * Tests that a URL that is both a link and remote media is fetched both ways, one after the other, each on its own.
   *
   * The link fetch is the page, and the media fetch the oEmbed endpoint of the provider, found by Embera. The two
   * share the host, so they are a host interval apart, and each has its own fetch state and fetches.
   */
  public function testLinkAndMedia(): void {
    $hash = $this->addUrl('https://youtu.be/dQw4w9WgXcQ', link: TRUE, media: TRUE);

    // One fetch of the host at a time: the link first, as both are due at once.
    $messages = $this->dispatch();
    self::assertCount(1, $messages);
    self::assertInstanceOf(FetchUrl::class, $messages[0]);
    self::assertSame($hash, $messages[0]->hash);
    $this->responses->append($this->answer(200));
    $this->fetch($messages[0]);
    self::assertSame(['https://www.youtube.com/watch?v=dQw4w9WgXcQ'], $this->requests);
    self::assertSame([], $this->dispatch());

    // One host interval later, the media fetch: the oEmbed endpoint of YouTube.
    $this->moveTo(self::HOST_INTERVAL);
    $messages = $this->dispatch();
    self::assertCount(1, $messages);
    self::assertInstanceOf(FetchMedia::class, $messages[0]);
    self::assertSame($hash, $messages[0]->hash);
    $this->responses->append($this->answer(404, 'Not Found'));
    $this->fetch($messages[0]);
    self::assertCount(2, $this->requests);
    self::assertStringStartsWith('https://www.youtube.com/oembed?', $this->requests[1]);
    self::assertStringContainsString('url=' . \rawurlencode('https://www.youtube.com/watch?v=dQw4w9WgXcQ'), $this->requests[1]);

    // Each kind has its own fetches and next fetch.
    $fetches = $this->service(Fetches::class);
    self::assertSame([200], \array_column($fetches->history($hash, FetchKind::Link), 'status'));
    self::assertSame([404], \array_column($fetches->history($hash, FetchKind::Media), 'status'));
    self::assertEquals($this->at(86400), $fetches->due($hash, FetchKind::Link, self::FETCH_INTERVAL));
    self::assertEquals($this->at(self::HOST_INTERVAL + 86400), $fetches->due($hash, FetchKind::Media, self::FETCH_INTERVAL));
    $states = $this->service(Connection::class)->select(Fetches::STATE_TABLE, 's')->fields('s', ['kind', 'last_status'])->condition('url_hash', $hash)->orderBy('kind')->execute()?->fetchAllKeyed();
    self::assertEquals(['link' => 200, 'media' => 404], $states);

    // A message of one kind never starts a fetch of the other: the claim is of the kind.
    $this->moveTo(86400);
    [$link] = $this->dispatch();
    self::assertInstanceOf(FetchUrl::class, $link);
    $this->fetch(new FetchMedia(hash: $hash, claimed: $link->claimed));
    self::assertCount(1, $fetches->history($hash, FetchKind::Media));
  }

  /**
   * Tests that a link fetch follows redirects, records each redirect, and ends the transfer at the headers of the last
   * response.
   *
   * A redirect to a relative URL is recorded as the absolute URL. A fetch that fails after a redirect records the
   * redirect too. The fetch tables store the redirects of a fetch as a JSON list, or NULL for a fetch without a
   * redirect. The fetch state also stores the hash of the final URL, which is the hash of a tracked URL of the final
   * URL. So two URLs that redirect to the same URL, written two ways, have the same hash.
   */
  public function testLinkHeadersOnly(): void {
    $fetcher = $this->service(LinkFetcher::class);
    $body = $this->createMock(StreamInterface::class);
    $body->expects(self::never())->method('read');
    $body->expects(self::never())->method('getContents');
    $this->responses->append(new Response(301, ['Location' => 'https://example.com/b']), new Response(302, ['Location' => '/c']), new Response(404, [], $body));
    self::assertEquals(FetchResult::response(404, FetchRedirects::of(['https://example.com/b', 'https://example.com/c'])), $fetcher->fetch('https://example.com/a'));
    self::assertCount(0, $this->responses);

    $this->responses->append(static fn(RequestInterface $request, array $options): ConnectException => self::curlError($request, $options, 60, 'SSL certificate problem'));
    self::assertEquals(FetchResult::failed('The secure connection failed, such as a certificate that is not valid.', 'SSL certificate problem'), $fetcher->fetch('https://example.com/a'));

    // The fetch times out after the first redirect.
    $this->responses->append(new Response(301, ['Location' => 'https://example.com/b']), static fn(RequestInterface $request, array $options): ConnectException => self::curlError($request, $options, 28, 'Timed out'));
    self::assertEquals(FetchResult::failed('The connection or the response timed out.', 'Timed out', FetchRedirects::of(['https://example.com/b'])), $fetcher->fetch('https://example.com/a'));

    // A fetch with too many redirects records each redirect that the fetch followed.
    $this->responses->append(...\array_map(static fn(int $hop): Response => new Response(302, ['Location' => 'https://example.com/' . $hop]), \range(1, FetchRequest::MAX_REDIRECTS + 1)));
    $result = $fetcher->fetch('https://example.com/a');
    self::assertSame(0, $result->status);
    self::assertCount(FetchRequest::MAX_REDIRECTS, $result->redirects);
    self::assertSame('https://example.com/' . FetchRequest::MAX_REDIRECTS, $result->redirects->finalUrl());

    $hash = $this->addUrl('https://example.com/a');
    $fetches = $this->service(Fetches::class);
    $database = $this->service(Connection::class);
    // The redirects of the last fetch, then the redirects and the hash of the final URL of the fetch state.
    $stored = static fn(string $hash): array => [
      $database->select(Fetches::TABLE, 'f')->fields('f', ['redirects'])->condition('url_hash', $hash)->orderBy('id', 'DESC')->range(0, 1)->execute()?->fetchField(),
      ...($database->select(Fetches::STATE_TABLE, 's')->fields('s', ['last_redirects', 'last_final_url_hash'])->condition('url_hash', $hash)->execute()?->fetchAssoc() ?: []),
    ];
    [$message] = $this->dispatch();
    // The final URL is not canonical. The hash of the final URL is the hash of the canonical URL, the hash that a
    // tracked URL of the final URL has.
    $this->responses->append(new Response(301, ['Location' => 'https://example.com/b']), new Response(302, ['Location' => 'http://example.com/c/']), new Response(200));
    $this->fetch($message);
    $final = TrackedUrl::hash('https://example.com/c');
    self::assertSame(['["https://example.com/b","http://example.com/c/"]', 'last_redirects' => '["https://example.com/b","http://example.com/c/"]', 'last_final_url_hash' => $final], $stored($hash));
    self::assertNotSame(TrackedUrl::hash('http://example.com/c/'), $final);
    self::assertEquals(FetchRedirects::of(['https://example.com/b', 'http://example.com/c/']), $fetches->history($hash, FetchKind::Link)[0]['redirects']);
    $state = $fetches->state($hash, FetchKind::Link);
    self::assertSame(['http://example.com/c/', $final], [$state?->lastRedirects->finalUrl(), $state?->lastFinalUrlHash]);

    // A fetch that fails after a redirect stores the redirect.
    $this->moveTo(self::FETCH_INTERVAL);
    [$message] = $this->dispatch();
    $this->responses->append(new Response(301, ['Location' => 'https://example.com/b']), static fn(RequestInterface $request, array $options): ConnectException => self::curlError($request, $options, 28, 'Timed out'));
    $this->fetch($message);
    self::assertSame(['["https://example.com/b"]', 'last_redirects' => '["https://example.com/b"]', 'last_final_url_hash' => TrackedUrl::hash('https://example.com/b')], $stored($hash));
    self::assertSame([0, 'The connection or the response timed out.'], [$fetches->history($hash, FetchKind::Link)[0]['status'], $fetches->history($hash, FetchKind::Link)[0]['error']]);

    // A fetch without a redirect stores NULL. The earlier fetches keep their redirects.
    $this->moveTo(2 * self::FETCH_INTERVAL);
    [$message] = $this->dispatch();
    $this->responses->append(new Response(200));
    $this->fetch($message);
    self::assertSame([NULL, 'last_redirects' => NULL, 'last_final_url_hash' => NULL], $stored($hash));
    self::assertTrue($fetches->state($hash, FetchKind::Link)?->lastRedirects->isEmpty());
    self::assertNull($fetches->state($hash, FetchKind::Link)?->lastFinalUrlHash);

    // Another URL that redirects to the same URL, written another way, has the same hash of the final URL. A tracked
    // URL of the final URL has the hash too.
    $other = $this->addUrl('https://other.example/x');
    [$message] = $this->dispatch();
    self::assertSame($other, $message->hash);
    $this->responses->append(new Response(308, ['Location' => 'https://example.com/c?utm_source=other']), new Response(200));
    $this->fetch($message);
    self::assertSame($final, $fetches->state($other, FetchKind::Link)?->lastFinalUrlHash);
    self::assertSame($final, $this->addUrl('http://example.com/c/'));
    // A link that is not a URL of another site gets the hash of the link as written.
    self::assertSame(TrackedUrl::hash('ftp://example.com/c'), $this->service(GraphUrls::class)->hash('ftp://example.com/c'));
    self::assertSame([0, 1, 2], \array_map(static fn(array $fetch): int => \count($fetch['redirects']), $fetches->history($hash, FetchKind::Link)));
  }

  /**
   * Tests that the update that adds the hash of the final URL fills in the hash of each fetch state with redirects.
   *
   * The test removes the column and the index, adds fetch states, and runs the update until the update is finished.
   * The fetch states with redirects are more than one chunk of the update.
   */
  public function testFinalUrlHashUpdate(): void {
    $database = $this->service(Connection::class);
    $schema = $database->schema();
    $schema->dropIndex(Fetches::STATE_TABLE, 'last_final_url_hash');
    $schema->dropField(Fetches::STATE_TABLE, 'last_final_url_hash');
    $insert = $database->insert(Fetches::STATE_TABLE)->fields(['url_hash', 'kind', 'host', 'last_fetched', 'last_redirects']);
    foreach (\range(1, 501) as $number) {
      $insert->values([TrackedUrl::hash('https://example.com/' . $number), 'link', 'example.com', $this->now, '["http://example.com/c/"]']);
    }
    $insert->values([TrackedUrl::hash('https://example.com/none'), 'link', 'example.com', $this->now, NULL]);
    $insert->values([TrackedUrl::hash('https://example.com/invalid'), 'link', 'example.com', $this->now, '{"a":"https://example.com/c"}']);
    $insert->execute();

    $this->container->get('module_handler')->loadInclude('reachability', 'install');
    $sandbox = [];
    $passes = 0;
    do {
      \reachability_update_11102($sandbox);
      $passes++;
    } while (($sandbox['#finished'] ?? 1) < 1);
    self::assertSame(2, $passes);
    self::assertTrue($schema->indexExists(Fetches::STATE_TABLE, 'last_final_url_hash'));

    $hashes = $database->select(Fetches::STATE_TABLE, 's')->fields('s', ['last_final_url_hash'])->distinct()->execute()?->fetchCol();
    self::assertEqualsCanonicalizing([TrackedUrl::hash('https://example.com/c'), NULL], $hashes);
    self::assertEquals(501, $database->select(Fetches::STATE_TABLE, 's')->isNotNull('last_final_url_hash')->countQuery()->execute()?->fetchField());
    // A stored value without a URL becomes NULL, so the redirects and the hash are NULL together.
    self::assertNull($database->select(Fetches::STATE_TABLE, 's')->fields('s', ['last_redirects'])->condition('url_hash', TrackedUrl::hash('https://example.com/invalid'))->execute()?->fetchField());
    // The update does nothing when run again.
    $sandbox = [];
    \reachability_update_11102($sandbox);
    self::assertSame(1, $sandbox['#finished']);
  }

  /**
   * Tests the outcome of a media fetch: an oEmbed object, a status other than 2xx, a response that is not oEmbed, no
   * response, and a URL without an oEmbed provider.
   */
  public function testMediaOutcomes(): void {
    $fetcher = $this->service(MediaFetcher::class);
    $video = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

    $this->responses->append(new Response(200, ['Content-Type' => 'application/json'], '{"type":"video","version":"1.0","html":"<iframe></iframe>"}'));
    self::assertEquals(FetchResult::response(200), $fetcher->fetch($video));
    $this->responses->append(new Response(401, [], 'Unauthorized'));
    self::assertEquals(FetchResult::response(401), $fetcher->fetch($video));
    $this->responses->append(new Response(429));
    self::assertTrue($fetcher->fetch($video)->holdsHost());
    $this->responses->append(new Response(200, [], '<html>Not JSON</html>'));
    self::assertEquals(FetchResult::failed('The oEmbed response is not an oEmbed object.'), $fetcher->fetch($video));
    $this->responses->append(static fn(RequestInterface $request, array $options): ConnectException => self::curlError($request, $options, 6, 'Could not resolve host'));
    self::assertEquals(FetchResult::failed('The host name does not resolve.', 'Could not resolve host'), $fetcher->fetch('https://vimeo.com/76979871'));
    // No request is made for a URL without a provider.
    self::assertEquals(FetchResult::failed('No oEmbed provider matches the URL.'), $fetcher->fetch('https://media.example.org/video/1'));
    self::assertCount(0, $this->responses);
  }

  /**
   * Tests that a media fetch logs its outcome to the logger of the URL, as a link fetch does, marked as oEmbed.
   */
  public function testMediaLog(): void {
    $channel = new RecordingLogger();
    $factory = $this->container->get('logger.factory');
    self::assertInstanceOf(LoggerChannelFactoryInterface::class, $factory);
    $factory->addLogger($channel);
    $hash = $this->addUrl('https://vimeo.com/76979871', link: FALSE, media: TRUE);
    $this->responses->append(new Response(429));

    [$message] = $this->dispatch();
    self::assertInstanceOf(FetchMedia::class, $message);
    $this->fetch($message);
    $free = $this->at(self::HOST_INTERVAL)->format(\DATE_ATOM);
    self::assertSame([RfcLogLevel::WARNING, 'https://vimeo.com/76979871: oEmbed: HTTP 429: the host asks to slow down, and waits until ' . $free . '.'], $channel->messagesBy('url_hash')[$hash] ?? NULL);
    self::assertSame([], $this->service(Fetches::class)->history($hash, FetchKind::Link));
  }

  /**
   * Tests that the fetch states follow the uses of each URL: a use added gets a state due now, and a use removed loses
   * its state and fetches.
   */
  public function testStatesFollowUses(): void {
    $hash = $this->addUrl('https://youtu.be/dQw4w9WgXcQ');
    $fetches = $this->service(Fetches::class);
    $fetches->record($hash, FetchKind::Link, FetchResult::response(200), $this->at(0), 10);
    self::assertNull($fetches->due($hash, FetchKind::Media, self::FETCH_INTERVAL));
    $resource = (new RemoteUrls())->resource('https://youtu.be/dQw4w9WgXcQ');
    self::assertNotNull($resource);
    $tracked = TrackedUrl::fromResource($resource);
    self::assertNotNull($tracked);
    $urls = $this->service(TrackedUrls::class);

    // The URL becomes remote media too.
    $urls->replace([$hash => $tracked->withUses(link: TRUE, media: TRUE)]);
    self::assertSame([1, 0], $fetches->syncStates());
    self::assertSame(0, $fetches->due($hash, FetchKind::Media, self::FETCH_INTERVAL)?->getTimestamp());
    self::assertCount(1, $fetches->history($hash, FetchKind::Link));
    self::assertSame([0, 0], $fetches->syncStates());

    // The URL is no longer a link: the link state and fetches go, the media state stays.
    $urls->replace([$hash => $tracked->withUses(link: FALSE, media: TRUE)]);
    self::assertSame([0, 1], $fetches->syncStates());
    self::assertNull($fetches->due($hash, FetchKind::Link, self::FETCH_INTERVAL));
    self::assertSame([], $fetches->history($hash, FetchKind::Link));
    self::assertNotNull($fetches->due($hash, FetchKind::Media, self::FETCH_INTERVAL));

    // A state without its URL is removed.
    $this->service(Connection::class)->insert(Fetches::STATE_TABLE)->fields(['url_hash' => TrackedUrl::hash('https://gone.example/'), 'kind' => 'link', 'host' => 'gone.example'])->execute();
    self::assertSame([0, 1], $fetches->syncStates());
  }

  /**
   * Builds a connection that failed with a cURL error: the error goes to the stats of the transfer, as the cURL handler
   * gives it.
   *
   * @phpstan-param array<string, mixed> $options
   */
  private static function curlError(RequestInterface $request, array $options, int $error, string $message): ConnectException {
    $onStats = $options['on_stats'];
    self::assertIsCallable($onStats);
    $onStats(new TransferStats($request, NULL, 0, $error));

    return new ConnectException($message, $request);
  }

  /**
   * Wraps a mock handler, so `on_headers` is called with the response once a queued callable has run.
   *
   * Guzzle 7's MockHandler calls `on_headers` with the queued value, before a queued callable runs. Guzzle 8's calls it
   * with the response, as this handler does.
   */
  private static function onHeadersAfterResponse(MockHandler $mock): \Closure {
    return static function (RequestInterface $request, array $options) use ($mock): PromiseInterface {
      $onHeaders = $options[RequestOptions::ON_HEADERS] ?? NULL;
      unset($options[RequestOptions::ON_HEADERS]);
      $promise = $mock($request, $options);
      if (!\is_callable($onHeaders)) {
        return $promise;
      }
      return $promise->then(static function (mixed $response) use ($onHeaders): mixed {
        if ($response instanceof ResponseInterface) {
          try {
            $onHeaders($response);
          }
          catch (\Throwable $e) {
            // The constructors of the exceptions of Guzzle 7 and 8 differ, so the exception is the test's own.
            throw new class('An error was encountered during the on_headers event', 0, $e) extends \RuntimeException implements GuzzleException {};
          }
        }
        return $response;
      });
    };
  }

  /**
   * Builds a response of the HTTP client that records the URI of the request.
   *
   * @phpstan-return \Closure(\Psr\Http\Message\RequestInterface): \GuzzleHttp\Psr7\Response
   */
  private function answer(int $status, string $body = ''): \Closure {
    return function (RequestInterface $request) use ($status, $body): Response {
      $this->requests[] = (string) $request->getUri();
      return new Response($status, [], $body);
    };
  }

  /**
   * Adds a URL to the URL table, a link by default, and gets the hash of the URL.
   */
  private function addUrl(string $url, bool $link = TRUE, bool $media = FALSE): string {
    $resource = (new RemoteUrls())->resource($url);
    self::assertNotNull($resource);
    $tracked = TrackedUrl::fromResource($resource, link: $link, media: $media);
    self::assertNotNull($tracked);
    $this->service(TrackedUrls::class)->add([$tracked]);

    return $tracked->hash;
  }

  /**
   * Handles a dispatch message.
   *
   * @return list<\Drupal\reachability\Messenger\FetchUrl\FetchUrl|\Drupal\reachability\Messenger\FetchMedia\FetchMedia>
   *   The fetch messages the dispatch sent.
   */
  private function dispatch(): array {
    $bus = new class() implements MessageBusInterface {

      /**
       * The messages sent.
       *
       * @var list<object>
       */
      public array $messages = [];

      public function dispatch(object $message, array $stamps = []): Envelope {
        $this->messages[] = $message;
        return Envelope::wrap($message, $stamps);
      }

    };
    (new DispatchFetchesHandler(
      $this->service(Fetches::class),
      $this->service(FetchHosts::class),
      $this->service(ReachabilitySettings::class),
      $this->container->get('datetime.time'),
      $bus,
      $this->container->get('logger.channel.reachability.fetch'),
    ))(new DispatchFetches());

    return \array_values(\array_filter($bus->messages, static fn(object $message): bool => $message instanceof FetchUrl || $message instanceof FetchMedia));
  }

  /**
   * Handles a fetch message of either kind.
   */
  private function fetch(FetchUrl|FetchMedia $message): void {
    match (TRUE) {
      $message instanceof FetchUrl => (new FetchUrlHandler($this->service(FetchRunner::class), $this->service(LinkFetcher::class)))($message),
      $message instanceof FetchMedia => (new FetchMediaHandler($this->service(FetchRunner::class), $this->service(MediaFetcher::class)))($message),
    };
  }

  /**
   * Moves the time of the site to a number of seconds after the start of the test.
   */
  private function moveTo(int $offset): void {
    $this->now = $this->start + $offset;
  }

  /**
   * Gets the time a number of seconds after the start of the test.
   */
  private function at(int $offset): \DateTimeImmutable {
    return \DateTimeImmutable::createFromTimestamp($this->start + $offset);
  }

  /**
   * Gets a service by class, which is the service id.
   *
   * @phpstan-param class-string<T> $class
   * @phpstan-return T
   *
   * @template T of object
   */
  private function service(string $class): object {
    $service = $this->container->get($class === Connection::class ? 'database' : $class);
    self::assertInstanceOf($class, $service);

    return $service;
  }

}
