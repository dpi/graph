<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Drupal\graph\Usage\UsageCounter;
use Drupal\graph\Usage\UsageCounts;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\graph\Traits\GraphPresetTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that the usage of a node is counted with the node preset.
 *
 * The count uses the preset anchors and carriers, and the preset count settings for reach, whatever the settings of
 * the Graph tab tables.
 */
#[CoversClass(UsageCounter::class)]
#[CoversClass(UsageCounts::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class UsageCounterTest extends KernelTestBase {

  use GraphPresetTrait;
  use GraphStoreTrait;

  protected static $modules = ['system', 'user', 'pinto', 'graph'];

  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['graph']);
    $this->container->set(GraphStoreInterface::class, $this->graph);

    // Two pages use a media item that contains the counted media item. The counted media item contains a file, which
    // contains another file.
    foreach (['page-1' => 'node', 'page-2' => 'node', 'outer' => 'media', 'counted' => 'media', 'file-1' => 'file', 'file-2' => 'file'] as $id => $type) {
      $this->graph->upsertNode(Id\NodeId::of($id), Props\NodeProps::of(['type' => $type]));
    }
    foreach ([['page-1', 'outer'], ['page-2', 'outer'], ['outer', 'counted'], ['counted', 'file-1'], ['file-1', 'file-2']] as [$from, $to]) {
      $this->graph->connect(Id\NodeId::of($from), Id\NodeId::of($to), Props\EdgeProps::of());
    }
    $this->setPreset([
      'used-by-anchors' => [['type' => 'node']],
      'used-by-carriers' => [],
      'uses-anchors' => [['type' => 'node']],
      'uses-carriers' => [],
    ]);
  }

  /**
   * Tests that each direction uses the reach of the count, recorded on the counts, while the table settings say the
   * opposite.
   */
  public function testReach(): void {
    $this->setPreset([
      'used-by-reach' => 'direct',
      'uses-reach' => 'full',
      'used-by-count-reach' => 'full',
      'uses-count-reach' => 'direct',
    ]);
    $counts = $this->counted();
    // The two pages past the outer media item, and only the first file.
    self::assertSame(2, $counts->usedBy);
    self::assertSame(1, $counts->uses);
    self::assertSame(Bridge\Usage\Reach::Full, $counts->usedByReach);
    self::assertSame(Bridge\Usage\Reach::Direct, $counts->usesReach);
    self::assertCount(3, $counts);

    $this->setPreset([
      'used-by-reach' => 'full',
      'uses-reach' => 'direct',
      'used-by-count-reach' => 'direct',
      'uses-count-reach' => 'full',
    ]);
    $counts = $this->counted();
    // Only the outer media item, and both files.
    self::assertSame(1, $counts->usedBy);
    self::assertSame(2, $counts->uses);
    self::assertSame(Bridge\Usage\Reach::Direct, $counts->usedByReach);
    self::assertSame(Bridge\Usage\Reach::Full, $counts->usesReach);
    self::assertCount(3, $counts);
  }

  private function counted(): UsageCounts {
    return $this->container->get(UsageCounter::class)->for(new Node\Node(Id\NodeId::of('counted')));
  }

}
