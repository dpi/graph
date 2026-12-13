<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Unit\Report\BrokenMedia;

use Drupal\auditfiles\Report as Reports;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/**
 * Tests the reason that the file of a media item is not there.
 */
#[Attributes\CoversClass(Reports\BrokenMedia\MediaFileProblem::class)]
#[Attributes\Group('auditfiles')]
final class MediaFileProblemTest extends TestCase {

  /**
   * Tests the label of each problem, as shown on the Broken media page.
   */
  public function testLabel(): void {
    self::assertSame('No file entity', Reports\BrokenMedia\MediaFileProblem::NoFile->label()->getUntranslatedString());
    self::assertSame('File not on disk', Reports\BrokenMedia\MediaFileProblem::NotOnDisk->label()->getUntranslatedString());
  }

}
