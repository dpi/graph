<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Unit\Report\DiskFiles;

use Drupal\auditfiles\Report as Reports;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/**
 * Tests a directory of files.
 */
#[Attributes\CoversClass(Reports\DiskFiles\DiskDirectory::class)]
#[Attributes\Group('auditfiles')]
final class DiskDirectoryTest extends TestCase {

  /**
   * Tests the directory name.
   *
   * The name is the last segment of the directory, or `scheme://` for the root of a scheme.
   */
  public function testName(): void {
    self::assertSame('public://', (new Reports\DiskFiles\DiskDirectory(scheme: 'public', directory: '', files: 3, size: 120))->name());
    self::assertSame('2026', (new Reports\DiskFiles\DiskDirectory(scheme: 'public', directory: '2026', files: 2, size: 80))->name());
    self::assertSame('10', (new Reports\DiskFiles\DiskDirectory(scheme: 'public', directory: '2026/10', files: 1, size: 40))->name());
  }

}
