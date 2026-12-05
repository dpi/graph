<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\graph\Sync\EntityGraphSyncQueue;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\ParagraphInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that embedded entities are synced with the host entity.
 *
 * An example of embedded entities is the paragraphs of a page. EntityGraphSync::embedded() finds the embedded entities.
 * The label of a paragraph names the page, so saving the page does not need the paragraphs to be saved again.
 */
#[CoversClass(Bridge\Sync\EntityGraphSync::class)]
#[CoversClass(EntityGraphSyncQueue::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class EmbeddedEntitiesTest extends LiveGraphTestBase {

  /**
   * Tests that renaming the page renames the paragraphs, nested paragraphs included.
   */
  public function testRenamedPage(): void {
    $this->page->setTitle('Renamed')->save();

    $item = Paragraph::load(1);
    self::assertInstanceOf(ParagraphInterface::class, $item);
    self::assertSame('Renamed > field_content > field_items', $this->live->loadNode(self::nodeId($item))?->props->get('label'));
    $this->assertMatchesSeed();
  }

  /**
   * Tests that the paragraphs of a draft are also embedded in the page, though the published revision does not have
   * them.
   */
  public function testDraft(): void {
    $this->moderate();
    $draft = $this->draftWithParagraph();

    $embedded = $this->container->get(Bridge\Sync\EntityGraphSync::class)->embedded(Bridge\Entity\EntityId::fromEntity($this->page));

    $ids = \array_map(static fn (Bridge\Entity\EntityId $id): string => (string) $id, $embedded->toList());
    self::assertEqualsCanonicalizing(['paragraph:1', 'paragraph:2', 'paragraph:' . $draft->id()], $ids);
  }

}
