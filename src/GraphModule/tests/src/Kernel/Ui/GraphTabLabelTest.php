<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Routing\RouteMatch;
use Drupal\graph\Form\GraphSettingsForm;
use Drupal\graph\Settings\GraphPresets;
use Drupal\graph\Settings\GraphSettings;
use Drupal\graph\Settings\GraphTabCounts;
use Drupal\graph\Ui\Menu\GraphLocalTask;
use Drupal\graph\Usage\UsageCounter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Routing\Route;

/**
 * Tests the counts in the Graph tab label.
 *
 * The label of the Graph tab on an entity shows the counts the preset of the entity asks for. The tab is cached only
 * without counts.
 */
#[CoversClass(GraphLocalTask::class)]
#[CoversClass(GraphTabCounts::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphTabLabelTest extends GraphTabTestBase {

  protected function setUp(): void {
    parent::setUp();
    // Plain counts in brackets, so the tests of the counts compare text. testBadges() turns badges on.
    $this->config('graph.settings')->set('tab-count-badges', FALSE)->save();
    $this->setPreset([
      'used-by-anchors' => [['type' => 'node']],
      'used-by-carriers' => [['type' => 'paragraph']],
      'used-by-reach' => 'direct',
      'used-by-count-reach' => 'direct',
      'uses-anchors' => [['type' => 'node']],
      'uses-carriers' => [['type' => 'paragraph']],
      'uses-reach' => 'direct',
      'uses-count-reach' => 'direct',
    ]);
  }

  /**
   * The label has the counts the preset asks for.
   */
  public function testCounts(): void {
    // The article that contains the image is used by the article that references the article, and uses more than one
    // node.
    $counts = $this->container->get(UsageCounter::class)->for(Bridge\Node\DrupalEntityNode::fromEntity($this->article));
    self::assertSame(1, $counts->usedBy);
    self::assertGreaterThan(1, $counts->uses);

    $this->setPreset(['tab-counts' => 'none']);
    self::assertSame('Graph', $this->task($this->article)->getTitle());

    $this->setPreset(['tab-counts' => 'both']);
    self::assertSame("Graph (1, {$counts->uses})", $this->task($this->article)->getTitle());

    $this->setPreset(['tab-counts' => 'used-by']);
    self::assertSame('Graph (1)', $this->task($this->article)->getTitle());

    $this->setPreset(['tab-counts' => 'uses']);
    self::assertSame("Graph ({$counts->uses})", $this->task($this->article)->getTitle());

    $this->setPreset(['tab-counts' => 'total']);
    self::assertSame('Graph (' . (1 + $counts->uses) . ')', $this->task($this->article)->getTitle());
  }

  /**
   * Tests that badges follow the module settings, whichever preset asks for counts.
   *
   * There is one badge per count, with the number not in brackets, saying what the count is of. The badges are in one
   * container however many there are. Used by has an arrow pointing in, Uses an arrow pointing out, and the total no
   * arrow. Without counts, there is no badge and no container.
   */
  public function testBadges(): void {
    $this->config('graph.settings')->set('tab-count-badges', FALSE)->save();
    $this->setPreset(['tab-counts' => 'used-by']);
    self::assertSame('Graph (1)', (string) $this->task($this->article)->getTitle());

    $this->config('graph.settings')->set('tab-count-badges', TRUE)->save();
    $title = $this->task($this->article)->getTitle();
    self::assertInstanceOf(MarkupInterface::class, $title);
    self::assertSame('Graph <span class="graph-tab-count-badges"><span class="graph-tab-count-badge" title="Used by"><span class="visually-hidden">Used by </span><svg class="graph-tab-count-badge-arrow graph-tab-count-badge-arrow--in" viewBox="0 0 12 12" aria-hidden="true" focusable="false"><path d="M3 9 9 3M4 3h5v5"/></svg>1</span></span>', (string) $title);

    $this->setPreset(['tab-counts' => 'both']);
    $title = (string) $this->task($this->article)->getTitle();
    self::assertSame(1, \substr_count($title, 'class="graph-tab-count-badges"'));
    self::assertSame(2, \substr_count($title, 'class="graph-tab-count-badge"'));
    self::assertSame(1, \substr_count($title, 'graph-tab-count-badge-arrow--in'));
    self::assertSame(1, \substr_count($title, 'graph-tab-count-badge-arrow--out'));

    $this->setPreset(['tab-counts' => 'total']);
    $title = (string) $this->task($this->article)->getTitle();
    self::assertSame(1, \substr_count($title, 'class="graph-tab-count-badge"'));
    self::assertStringNotContainsString('<svg', $title);

    $this->setPreset(['tab-counts' => 'none']);
    self::assertSame('Graph', (string) $this->task($this->article)->getTitle());
  }

  /**
   * Tests that the settings form saves the choice, which is disabled unless chosen.
   */
  public function testFormBadges(): void {
    $this->config('graph.settings')->clear('tab-count-badges')->save();
    self::assertFalse($this->container->get(GraphSettings::class)->tabCountBadgesEnabled);

    $form_state = (new FormState())->setValues(['tab-count-badges' => 1]);
    $this->container->get('form_builder')->submitForm(GraphSettingsForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());
    self::assertTrue($this->config('graph.settings')->get('tab-count-badges'));
    self::assertTrue($this->container->get(GraphSettings::class)->tabCountBadgesEnabled);
  }

  /**
   * Tests that the label counts follow the count settings, not the settings of the tab rows.
   */
  public function testCountSettings(): void {
    $this->setPreset(['tab-counts' => 'uses', 'uses-reach' => 'full', 'uses-count-reach' => 'direct']);
    self::assertSame('Graph (4)', $this->task($this->page)->getTitle());

    $this->setPreset(['uses-reach' => 'direct', 'uses-count-reach' => 'full']);
    self::assertSame('Graph (6)', $this->task($this->page)->getTitle());
  }

  /**
   * Tests that the tab is cached without counts, whichever preset is saved next, and is not cached with counts.
   */
  public function testCache(): void {
    $this->setPreset(['tab-counts' => 'none']);
    $task = $this->task($this->image);
    self::assertSame(Cache::PERMANENT, $task->getCacheMaxAge());
    self::assertContains('config:graph_preset_list', $task->getCacheTags());
    self::assertContains('media:' . $this->image->id(), $task->getCacheTags());

    $this->setPreset(['tab-counts' => 'both']);
    self::assertSame(0, $this->task($this->image)->getCacheMaxAge());
  }

  /**
   * Tests that nothing is counted for a user who cannot open the tab, and the tab can be cached for that user.
   */
  public function testNoAccess(): void {
    $this->setPreset(['tab-counts' => 'both']);
    $this->setUpCurrentUser([], ['access content', 'view media']);

    $task = $this->task($this->image);
    self::assertSame('Graph', $task->getTitle());
    self::assertSame(Cache::PERMANENT, $task->getCacheMaxAge());
  }

  /**
   * Tests that a graph that cannot be read leaves the label without counts and not cached, and the page still works.
   */
  public function testUnreadableGraph(): void {
    $this->setPreset(['tab-counts' => 'both']);
    $broken = $this->createMock(GraphStoreInterface::class);
    $broken->method('algorithm')->willThrowException(new \RuntimeException('The graph is down.'));
    $this->container->set(UsageCounter::class, new UsageCounter(new Bridge\Usage\UsageResolver($broken), $this->container->get(GraphPresets::class)));

    $task = $this->task($this->image);
    self::assertSame('Graph', $task->getTitle());
    self::assertSame(0, $task->getCacheMaxAge());
  }

  /**
   * Gets the Graph tab of an entity, on a page of the entity.
   */
  private function task(ContentEntityInterface $entity): GraphLocalTask {
    $type = $entity->getEntityTypeId();
    $this->container->set('current_route_match', new RouteMatch(
      "entity.{$type}.canonical",
      new Route("/{$type}/{{$type}}"),
      [$type => $entity],
      [$type => (string) $entity->id()],
    ));
    $task = $this->container->get('plugin.manager.menu.local_task')->createInstance('graph.entity:' . $type);
    self::assertInstanceOf(GraphLocalTask::class, $task);

    return $task;
  }

}
