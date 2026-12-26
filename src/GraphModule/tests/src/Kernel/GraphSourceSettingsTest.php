<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the settings of a source are converted to the array that config stores.
 */
#[CoversClass(Bridge\Source\SourceSettingsSerializer::class)]
#[CoversClass(Bridge\Source\HyphenCaseNameConverter::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphSourceSettingsTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'pinto', 'graph'];

  /**
   * Tests that a property name of more than one word is stored as a hyphen-case key.
   */
  public function testHyphenCaseKeys(): void {
    $settings = new class(chunkSize: 50) implements Bridge\Source\SourceSettingsInterface {

      public function __construct(
        public readonly int $chunkSize = 200,
        public readonly bool $enabled = TRUE,
      ) {
      }

    };
    self::assertSame(['chunk-size' => 50, 'enabled' => TRUE], Bridge\Source\SourceSettingsSerializer::create()->normalize($settings));

    $converter = new Bridge\Source\HyphenCaseNameConverter();
    self::assertSame('chunk-size', $converter->normalize('chunkSize'));
    self::assertSame('chunkSize', $converter->denormalize('chunk-size'));
    self::assertSame('menus', $converter->normalize('menus'));
    self::assertSame('menus', $converter->denormalize('menus'));
  }

}
