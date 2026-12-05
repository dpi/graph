<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\graph\Hook\GraphSyncHooks;
use Drupal\graph\Sync\EntityGraphSyncQueue;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that a page copied by Replicate is in the live graph.
 *
 * The copy made by `replicate.replicator` is in the live graph the same as after a seed. Replicate duplicates the page
 * with createDuplicate(), and the paragraphs too (by hook_entity_duplicate() of Paragraphs). Replicate then clears the
 * alias of the copy and saves the copy, which is a new entity, synced as the copy is created. A copy with a Layout
 * Builder layout gets new inline blocks, and is saved a second time.
 */
#[CoversClass(Bridge\Sync\EntityGraphSync::class)]
#[CoversClass(EntityGraphSyncQueue::class)]
#[CoversClass(GraphSyncHooks::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class ReplicateTest extends LiveGraphTestBase {

  protected static $modules = ['replicate'];

  /**
   * The replicated page is in the live graph with paragraphs of its own.
   */
  public function testReplicate(): void {
    $copy = $this->replicate($this->page);

    $this->assertCopy($copy);
    $this->assertMatchesSeed();
  }

  /**
   * Tests that replicating the page twice syncs each copy separately.
   */
  public function testReplicateTwice(): void {
    $first = $this->replicate($this->page);
    $second = $this->replicate($this->page);

    $this->assertCopy($first);
    $this->assertCopy($second);
    $this->assertMatchesSeed();
  }

  /**
   * Tests a moderated page with a draft that adds a paragraph.
   *
   * The copy is made from the published revision, without the paragraph of the draft. The page keeps the draft.
   */
  public function testModerated(): void {
    $this->moderate();
    $draft = $this->draftWithParagraph();

    $copy = $this->replicate($this->page);

    self::assertCount(1, $copy->get('field_content'), 'Only the published revision\'s paragraph');
    $this->assertCopy($copy);
    self::assertTrue($this->live->loadNode(self::nodeId($this->page))?->props->get('hasForward'));
    self::assertNotNull($this->live->loadNode(self::nodeId($draft)), 'The draft\'s paragraph');
    $this->assertMatchesSeed();
  }

  /**
   * Tests that the copy of a translated page has the translation, and the paragraphs have their translations.
   */
  public function testTranslated(): void {
    $this->translate();

    $copy = $this->replicate($this->page);

    self::assertTrue($copy->hasTranslation('fr'));
    $accordion = $copy->get('field_content')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $accordion);
    self::assertTrue($accordion->hasTranslation('fr'));
    self::assertSame(['en', 'fr'], $this->live->loadNode(self::nodeId($copy))?->props->get('langcodes'));
    $this->assertCopy($copy);
    $this->assertMatchesSeed();
  }

  /**
   * Tests a page laid out with Layout Builder.
   *
   * Replicate copies the inline blocks, so the sections of the copy lead to the inline blocks of the copy. The sections
   * of the page lead only to the inline blocks of the page.
   */
  public function testLayoutBuilder(): void {
    $page = $this->layoutPage();

    $copy = $this->replicate($page);

    $blocks = $this->inlineBlocks($page);
    $copyBlocks = $this->inlineBlocks($copy);
    self::assertCount(2, $copyBlocks);
    self::assertSame([], \array_intersect($blocks, $copyBlocks), 'The copy has inline blocks of its own');
    foreach ($copyBlocks as $block) {
      self::assertTrue($this->leadsToBlock($copy, $block));
      self::assertFalse($this->leadsToBlock($page, $block));
    }
    foreach ($blocks as $block) {
      self::assertTrue($this->leadsToBlock($page, $block));
    }
    $this->assertMatchesSeed();
  }

  /**
   * A deleted copy is removed from the live graph, and the page is unchanged.
   */
  public function testDeletedCopy(): void {
    $this->assertDeletedCopy($this->replicate($this->page));
  }

  private function replicate(NodeInterface $entity): NodeInterface {
    $copy = $this->container->get('replicate.replicator')->replicateEntity($entity);
    self::assertInstanceOf(NodeInterface::class, $copy);
    return $copy;
  }

}
