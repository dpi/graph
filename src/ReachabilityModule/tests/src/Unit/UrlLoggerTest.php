<?php

declare(strict_types=1);

namespace Drupal\Tests\reachability\Unit;

use Drupal\reachability\Log\ChannelUrlLog;
use Drupal\reachability\Log\CompositeLogger;
use Drupal\reachability\Log\UrlLogger;
use Drupal\reachability\Log\UrlLoggers;
use Drupal\Tests\reachability\Log\RecordingLogger;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

/**
 * Tests the logger of a URL, the URL logs together, and the URL log that writes to a log channel.
 */
#[Attributes\CoversClass(UrlLogger::class)]
#[Attributes\CoversClass(UrlLoggers::class)]
#[Attributes\CoversClass(CompositeLogger::class)]
#[Attributes\CoversClass(ChannelUrlLog::class)]
#[Attributes\Group('reachability')]
final class UrlLoggerTest extends TestCase {

  /**
   * Tests that each record of a URL gets the URL, and goes to every URL log.
   */
  public function testUrlLogger(): void {
    $first = new RecordingLogger();
    $second = new RecordingLogger();
    $logger = (new UrlLoggers(new CompositeLogger([$first, $second])))->get('abc', 'https://example.com/');
    self::assertSame('abc', $logger->hash);
    self::assertSame('https://example.com/', $logger->url);

    $logger->warning('No response: @error', ['@error' => 'Timed out', 'url' => 'https://other.example/']);
    $logger->debug('HTTP @status.', ['@status' => 200]);
    $expected = [
      [LogLevel::WARNING, 'No response: @error', ['url' => 'https://example.com/', 'url_hash' => 'abc', '@error' => 'Timed out']],
      [LogLevel::DEBUG, 'HTTP @status.', ['url' => 'https://example.com/', 'url_hash' => 'abc', '@status' => 200]],
    ];
    self::assertSame($expected, $first->records);
    self::assertSame($expected, $second->records);
  }

  /**
   * Tests that a log channel gets the records from the minimum level up, each starting with the URL.
   */
  public function testChannelUrlLog(): void {
    $channel = new RecordingLogger();
    $log = new ChannelUrlLog($channel);
    $log->debug('HTTP @status.', ['url' => 'https://example.com/']);
    $log->log('not a level', 'Unknown.', ['url' => 'https://example.com/']);
    $log->info('Fetched.', ['url' => 'https://example.com/']);
    $log->error('Broken.');
    self::assertSame([
      [LogLevel::INFO, '@url: Fetched.', ['url' => 'https://example.com/', '@url' => 'https://example.com/']],
      [LogLevel::ERROR, 'Broken.', []],
    ], $channel->records);

    $channel = new RecordingLogger();
    (new ChannelUrlLog($channel, LogLevel::WARNING))->notice('Slow.', []);
    self::assertSame([], $channel->records);
  }

}
