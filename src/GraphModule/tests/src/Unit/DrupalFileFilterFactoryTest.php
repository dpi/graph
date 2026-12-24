<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Unit;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Site\Settings;
use Drupal\Core\StreamWrapper\LocalStream;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Drupal\s3fs\StreamWrapper\PublicS3fsStream;
use Drupal\s3fs\StreamWrapper\S3fsStream;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests what a site file system skips.
 *
 * The filter skips the same names in every scheme, and the directories that the settings and config place in a scheme.
 */
#[CoversClass(Bridge\File\DrupalFileFilter::class)]
#[CoversClass(Bridge\File\DrupalFileFilterFactory::class)]
#[Group('graph')]
final class DrupalFileFilterFactoryTest extends UnitTestCase {

  private const PUBLIC = 'sites/default/files';

  /**
   * Files Drupal generates are skipped by default.
   */
  public function testGenerated(): void {
    $filter = $this->filter('public');

    self::assertSame(['.htaccess', 'styles', 'css', 'js', 'php', 'translations'], self::excluded($filter));
    self::assertFalse($filter->includes('styles/thumbnail/public/hero.jpg'));
    self::assertTrue($filter->includes('2026/10/hero.jpg'));
  }

  /**
   * Code and front end assets are skipped anywhere.
   */
  public function testCode(): void {
    $filter = $this->filter('s3');

    foreach (['2026/index.php', 'templates/page.html.twig', 'theme.min.js', 'app.mjs', 'style.CSS', 'vendor.js.map', 'css_abc.css.gz'] as $path) {
      self::assertFalse($filter->includes($path), $path);
    }
    self::assertTrue($filter->includes('data.json'));
    self::assertTrue($filter->includes('backup.tar.gz'));
    self::assertFalse($filter->includes('Styles/thumbnail/hero.jpg'), 'In any case');
    self::assertFalse(\iterator_to_array($filter)['*.twig']);
  }

  /**
   * The directories come from the settings and config.
   */
  public function testDirectories(): void {
    $filter = $this->filter('public', [
      'file_assets_path' => self::PUBLIC . '/assets',
      'php_storage' => ['default' => ['directory' => self::PUBLIC . '/compiled'], 'twig' => ['directory' => self::PUBLIC . '/twig']],
      'config_sync_directory' => self::PUBLIC . '/config_abc/sync',
    ], [
      'locale.settings' => ['javascript' => ['directory' => 'languages'], 'translation' => ['path' => self::PUBLIC . '/po']],
      'media.settings' => ['icon_base_uri' => 'public://icons/generic'],
    ]);

    self::assertSame(
      ['.htaccess', 'styles', 'assets/css', 'assets/js', 'assets/languages', 'compiled', 'twig', 'po', 'icons/generic', 'config_abc/sync'],
      self::excluded($filter),
    );
    self::assertTrue($filter->includes('php/hero.jpg'), 'Only the configured PHP storage');
  }

  /**
   * Directories outside the scheme are not skipped.
   */
  public function testOutsideScheme(): void {
    $settings = [
      'file_private_path' => '../private',
      'file_assets_path' => 'assets',
      'php_storage' => ['default' => ['directory' => '../php']],
      'locale_translation_path' => 'private://translations',
      'config_sync_directory' => '../private/config/sync',
    ];
    $config = ['media.settings' => ['icon_base_uri' => 'public://media-icons/generic']];

    self::assertSame(['.htaccess', 'styles', 'media-icons/generic'], self::excluded($this->filter('public', $settings, $config)));
    self::assertSame(['.htaccess', 'styles', 'translations', 'config/sync'], self::excluded($this->filter('private', $settings, $config)));
    self::assertSame(['.htaccess', 'styles'], self::excluded($this->filter('s3', $settings, $config)));
  }

  /**
   * The directory of the scheme is not skipped.
   */
  public function testSchemeDirectory(): void {
    $filter = $this->filter('public', ['config_sync_directory' => self::PUBLIC . '/']);

    self::assertSame(['.htaccess', 'styles', 'css', 'js', 'php', 'translations'], self::excluded($filter));
    self::assertTrue($filter->includes('hero.jpg'));
  }

  /**
   * The public directory is in the site directory by default.
   */
  public function testPublicDefault(): void {
    $filter = $this->filter('public', ['file_public_path' => NULL, 'config_sync_directory' => 'sites/default/files/sync']);

    self::assertSame(['.htaccess', 'styles', 'css', 'js', 'php', 'translations', 'sync'], self::excluded($filter));
  }

  /**
   * A local stream wrapper is the root.
   */
  public function testLocalStreamWrapper(): void {
    $filter = $this->filter('archive', ['config_sync_directory' => '/var/archive/sync'], local: ['archive' => '/var/archive']);

    self::assertSame(['.htaccess', 'styles', 'sync'], self::excluded($filter));
  }

  /**
   * Tests that the video thumbnails are skipped when the Video Embed Field module is installed.
   *
   * The module downloads the thumbnails to the default scheme of the site.
   */
  public function testVideoThumbnails(): void {
    $installed = ['core.extension' => ['module' => ['video_embed_field' => 0]]];

    self::assertNotContains('video_thumbnails', self::excluded($this->filter('public')));
    self::assertContains('video_thumbnails', self::excluded($this->filter('public', config: $installed)));
    self::assertNotContains('video_thumbnails', self::excluded($this->filter('private', ['file_private_path' => '../private'], $installed)));

    $private = $installed + ['system.file' => ['default_scheme' => 'private']];
    self::assertContains('video_thumbnails', self::excluded($this->filter('private', ['file_private_path' => '../private'], $private)));
    self::assertNotContains('video_thumbnails', self::excluded($this->filter('public', config: $private)));
  }

  /**
   * Gets the filter of a scheme, from the factory.
   *
   * $settings contains the site settings, with a public directory unless given. $config contains the site config, keyed
   * by name. The Locale and Media settings are empty unless given. $local contains the directory of each local stream
   * wrapper, keyed by scheme. Any other scheme is not local.
   *
   * @phpstan-param array<string, mixed> $settings
   * @phpstan-param array<string, array<string, mixed>> $config
   * @phpstan-param array<string, string> $local
   * @phpstan-param array<string, class-string> $wrappers
   */
  private function filter(string $scheme, array $settings = [], array $config = [], array $local = [], array $wrappers = []): Bridge\File\DrupalFileFilter {
    $streamWrappers = $this->createStub(StreamWrapperManagerInterface::class);
    $streamWrappers->method('getWrappers')->willReturn(\array_fill_keys(\array_keys($wrappers), []));
    $streamWrappers->method('getClass')->willReturnCallback(static fn (string $scheme): string|false => $wrappers[$scheme] ?? FALSE);
    $streamWrappers->method('getViaScheme')->willReturnCallback(function (string $scheme) use ($local): LocalStream|false {
      if (!isset($local[$scheme])) {
        return FALSE;
      }
      $wrapper = $this->createStub(LocalStream::class);
      $wrapper->method('getDirectoryPath')->willReturn($local[$scheme]);
      return $wrapper;
    });
    $factory = new Bridge\File\DrupalFileFilterFactory($streamWrappers, $this->getConfigFactoryStub($config + ['locale.settings' => [], 'media.settings' => [], 's3fs.settings' => [], 'core.extension' => [], 'system.file' => []]), new Settings($settings + ['file_public_path' => self::PUBLIC]), 'sites/default');
    return $factory->create($scheme);
  }

  /**
   * The s3fs scheme skips the folder of public files when s3fs stores the public files.
   */
  public function testS3fsFolders(): void {
    $wrappers = ['s3' => S3fsStream::class, 'public' => PublicS3fsStream::class];

    self::assertContains('s3fs-public', self::excluded($this->filter('s3', wrappers: $wrappers)));
    self::assertNotContains('s3fs-public', self::excluded($this->filter('s3', wrappers: ['s3' => S3fsStream::class])));
  }

  /**
   * Gets the paths a filter skips, without the code patterns.
   *
   * @return list<string>
   *   The paths, in the filter order.
   */
  private static function excluded(Bridge\File\DrupalFileFilter $filter): array {
    $paths = [];
    foreach ($filter as $pattern => $included) {
      if (!$included && !\in_array($pattern, Bridge\File\DrupalFileFilter::CODE, TRUE)) {
        $paths[] = (string) $pattern;
      }
    }
    return $paths;
  }

}
