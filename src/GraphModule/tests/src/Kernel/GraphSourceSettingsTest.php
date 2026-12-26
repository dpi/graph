<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Settings\GraphSourceSettings;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\SchemaCheckTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the settings of a source are stored in config as an array that matches the config schema.
 */
#[CoversClass(GraphSourceSettings::class)]
#[CoversClass(Bridge\Source\SourceSettingsSerializer::class)]
#[CoversClass(Bridge\Source\HyphenCaseNameConverter::class)]
#[CoversClass(Bridge\Source\MenuSettings::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphSourceSettingsTest extends KernelTestBase {

  use SchemaCheckTestTrait;

  protected static $modules = ['system', 'user', 'pinto', 'graph'];

  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['graph']);
  }

  /**
   * Tests that the default settings of a source are saved as an array, and are read back as an equal object.
   *
   * The config factory checks the array against the config schema when the config is saved.
   */
  public function testDefault(): void {
    $settings = $this->container->get(GraphSourceSettings::class);
    self::assertEquals(new Bridge\Source\MenuSettings(), $settings->default(Bridge\Source\MenuGraphSource::class), 'The default settings, before any are saved');

    $menus = new Bridge\Source\MenuSettings(menus: ['main', 'footer', 'main']);
    $settings->setDefault(Bridge\Source\MenuGraphSource::class, $menus);

    self::assertSame(['drupal-menus' => ['menus' => ['main', 'footer']]], $this->config('graph.settings')->get('source-settings'));
    $this->assertConfigSchemaByName('graph.settings');
    self::assertEquals($menus, $settings->default(Bridge\Source\MenuGraphSource::class));
  }

  /**
   * Tests that the settings of a source for a graph are saved as an array, and are read back as an equal object.
   *
   * The settings are removed from the config of the graph when the graph uses the default settings again.
   */
  public function testGraph(): void {
    $settings = $this->container->get(GraphSourceSettings::class);
    $graph = Graph::create(['id' => 'site', 'label' => 'Site', 'connection' => 'drupal']);
    self::assertNull($settings->of($graph, Bridge\Source\MenuGraphSource::class));

    $menus = new Bridge\Source\MenuSettings(menus: ['account']);
    $settings->set($graph, Bridge\Source\MenuGraphSource::class, $menus)->save();

    self::assertSame(['drupal-menus' => ['menus' => ['account']]], $this->config('graph.graph.site')->get('source-settings'));
    $this->assertConfigSchemaByName('graph.graph.site');
    $graph = Graph::load('site');
    self::assertInstanceOf(Graph::class, $graph);
    self::assertEquals($menus, $settings->of($graph, Bridge\Source\MenuGraphSource::class));

    $settings->set($graph, Bridge\Source\MenuGraphSource::class, NULL)->save();
    self::assertSame([], $this->config('graph.graph.site')->get('source-settings'));
    $this->assertConfigSchemaByName('graph.graph.site');
  }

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
