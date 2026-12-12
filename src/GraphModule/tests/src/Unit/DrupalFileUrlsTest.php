<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Unit;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Source;
use Drupal\Core\Routing\RequestContext;
use Drupal\Core\StreamWrapper\LocalStream;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the file URLs of the site, made from the request context.
 */
#[CoversClass(Bridge\File\DrupalFileUrls::class)]
#[Group('graph')]
final class DrupalFileUrlsTest extends UnitTestCase {

  /**
   * Tests that without a base URL in the request context, a path is read on the host of every scheme.
   */
  public function testNoBaseUrl(): void {
    $wrapper = $this->createMock(LocalStream::class);
    $wrapper->method('getExternalUrl')->willReturn('/sites/default/files/dpi-graph-url-prefix');
    $streamWrappers = $this->createMock(StreamWrapperManagerInterface::class);
    $streamWrappers->method('getViaScheme')->willReturn($wrapper);
    $fileSystems = new Source\FileSystem\FileSystems(
      new Source\FileSystem\LocalFileSystem('public', '/tmp', new Source\FileSystem\FileIds('salt')),
    );

    $urls = Bridge\File\DrupalFileUrls::create($streamWrappers, $fileSystems, new RequestContext());

    self::assertSame('public://hero.jpg', (string) $urls->uri('/sites/default/files/hero.jpg'));
    self::assertNull($urls->uri('/node/1'));
  }

}
