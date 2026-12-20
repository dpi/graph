<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Database\Database;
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

  /**
   * Tests that the paragraphs of a paragraph that a newer revision removed are still embedded in the page.
   *
   * The new revision of the page replaces the accordion. No revision that is read references the accordion or the item
   * of the accordion.
   */
  public function testRemovedNested(): void {
    $page = $this->reload($this->page);
    $page->set('field_content', [Paragraph::create(['type' => 'accordion_item'])])->setNewRevision();
    $page->save();

    $embedded = $this->container->get(Bridge\Sync\EntityGraphSync::class)->embedded(Bridge\Entity\EntityId::fromEntity($this->page));

    $ids = \array_map(\strval(...), $embedded->toList());
    self::assertEqualsCanonicalizing(['paragraph:1', 'paragraph:2', 'paragraph:3'], $ids);
    $this->assertMatchesSeed();
  }

  /**
   * Tests that a save with more paragraphs runs no more queries for the children of entities.
   *
   * The page is saved with one new paragraph, and then with five new paragraphs.
   */
  public function testChildQueries(): void {
    $one = $this->childQueries(1);
    $five = $this->childQueries(5);

    self::assertGreaterThan(0, $one);
    self::assertSame($one, $five);
    $this->assertMatchesSeed();
  }

  /**
   * Saves the page with new paragraphs, and counts the queries that find embedded entities by parent.
   */
  private function childQueries(int $paragraphs): int {
    $page = $this->reload($this->page);
    for ($i = 0; $i < $paragraphs; $i++) {
      $page->get('field_content')->appendItem(Paragraph::create(['type' => 'accordion_item']));
    }
    Database::startLog('children');
    $page->save();
    $queries = Database::getLog('children');
    Database::getConnection()->getLogger()?->end('children');

    return \array_filter($queries, static fn (array $query): bool => \str_contains((string) $query['query'], 'parent_id') && \str_starts_with(\ltrim((string) $query['query']), 'SELECT'))
      |> \count(...);
  }

}
