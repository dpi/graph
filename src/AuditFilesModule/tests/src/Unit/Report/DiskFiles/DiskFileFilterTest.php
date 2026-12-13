<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Unit\Report\DiskFiles;

use Drupal\auditfiles\FileSystemKind;
use Drupal\auditfiles\Report as Reports;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/**
 * Tests the filter of the Files on disk report.
 *
 * The filter is read from the URL query of the page.
 */
#[Attributes\CoversClass(Reports\DiskFiles\DiskFileFilter::class)]
#[Attributes\Group('auditfiles')]
final class DiskFileFilterTest extends TestCase {

  /**
   * Tests that a filter reads back the same from the filter query.
   */
  public function testQuery(): void {
    $filter = new Reports\DiskFiles\DiskFileFilter(TRUE, FileSystemKind::Flysystem, 's3', '/2026//10/');
    self::assertSame('2026/10', $filter->directory);
    self::assertSame(['mode' => 'directory', 'file-system' => 'flysystem', 'scheme' => 's3', 'directory' => '2026/10'], $filter->query());
    self::assertEquals($filter, Reports\DiskFiles\DiskFileFilter::fromQuery($filter->query()));
    self::assertSame([], (new Reports\DiskFiles\DiskFileFilter())->query());
  }

  /**
   * Tests that the props filter is kept.
   *
   * The props filter is `props` in the URL, last in the query. Each filter derived from the filter keeps the props
   * filter.
   */
  public function testPropsKept(): void {
    $filter = Reports\DiskFiles\DiskFileFilter::fromQuery(['mode' => 'directory', 'scheme' => 'public', 'props' => 'bundle:public']);
    self::assertSame([['property' => 'bundle', 'value' => 'public']], $filter->propsFilter->pairs);
    self::assertSame(['mode' => 'directory', 'scheme' => 'public', 'props' => 'bundle: public'], $filter->query());
    self::assertSame(['props' => 'bundle: public'], $filter->withByDirectory(FALSE)->query());
    self::assertSame(['mode' => 'directory', 'file-system' => 'local', 'scheme' => 'public', 'props' => 'bundle: public'], $filter->withKind(FileSystemKind::Local)->query());
    self::assertSame(['mode' => 'directory', 'scheme' => 'private', 'directory' => 'a', 'props' => 'bundle: public'], $filter->withDirectory('private', 'a')->query());
    self::assertSame(['mode' => 'directory', 'scheme' => 'public', 'props' => 'bundle: public'], Reports\DiskFiles\DiskFileFilter::fromQuery(['mode' => 'directory', 'scheme' => 'public', 'directory' => '..', 'props' => 'bundle: public'])->query());
  }

  /**
   * Tests that every file has no directory.
   *
   * A filter of the root of a scheme has no `directory` in the query.
   */
  public function testEveryFile(): void {
    self::assertSame(['file-system' => 'local'], Reports\DiskFiles\DiskFileFilter::fromQuery(['file-system' => 'local', 'scheme' => 'public', 'directory' => '2026'])->query());
    self::assertSame(['mode' => 'directory', 'scheme' => 'public'], (new Reports\DiskFiles\DiskFileFilter())->withDirectory('public')->query());
    self::assertSame(['mode' => 'directory'], (new Reports\DiskFiles\DiskFileFilter(TRUE, NULL, 'public', '2026'))->withByDirectory(TRUE)->query(), 'Changing the mode starts at the schemes');
  }

  /**
   * Tests that an invalid value is skipped.
   *
   * A directory that goes above the scheme root becomes the root of the scheme.
   */
  public function testInvalidValues(): void {
    self::assertSame([], Reports\DiskFiles\DiskFileFilter::fromQuery(['mode' => 'grid', 'file-system' => 'ftp', 'scheme' => 'public'])->query());
    self::assertSame(['mode' => 'directory'], Reports\DiskFiles\DiskFileFilter::fromQuery(['mode' => 'directory', 'scheme' => '1nvalid', 'directory' => '2026'])->query());
    self::assertSame(['mode' => 'directory', 'scheme' => 'public'], Reports\DiskFiles\DiskFileFilter::fromQuery(['mode' => 'directory', 'scheme' => 'public', 'directory' => '2026/../..'])->query());
    self::assertSame([], Reports\DiskFiles\DiskFileFilter::fromQuery(['mode' => ['directory']])->query());

    $this->expectException(\InvalidArgumentException::class);
    new Reports\DiskFiles\DiskFileFilter(TRUE, NULL, 'public', '../etc');
  }

  /**
   * Tests that a scheme starts with a letter, then letters, digits, "+", "." or "-".
   */
  public function testInvalidScheme(): void {
    $this->expectException(\InvalidArgumentException::class);
    new Reports\DiskFiles\DiskFileFilter(scheme: '1public');
  }

}
