<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Field\EntityReferenceFieldItemListInterface;
use Drupal\entity_clone\EntityClone\EntityCloneInterface;
use Drupal\graph\Hook\GraphSyncHooks;
use Drupal\graph\Sync\EntityGraphSyncQueue;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that a page copied by Entity Clone is in the live graph.
 *
 * The copy made by the `entity_clone` handler is in the live graph the same as after a seed.
 *
 * Entity Clone duplicates the page with createDuplicate(), and clones the referenced entities the form says to clone.
 * Here the paragraphs are cloned, as on a site set to clone paragraphs. Each entity is saved, the copy of a referenced
 * entity before the copy that references it. So the paragraphs of the copy are saved before the copy, and are named
 * after the copy only once the copy is synced (EntityGraphSync::embedded()). The copy is labelled "… - Cloned", and
 * has no alias.
 */
#[CoversClass(Bridge\Sync\EntityGraphSync::class)]
#[CoversClass(EntityGraphSyncQueue::class)]
#[CoversClass(GraphSyncHooks::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class EntityCloneTest extends LiveGraphTestBase {

  protected static $modules = ['entity_clone'];

  /**
   * The cloned page is in the live graph with paragraphs of its own.
   */
  public function testClone(): void {
    $copy = $this->clonePage($this->page);

    self::assertSame('Page - Cloned', $copy->label());
    $this->assertCopy($copy);
    $this->assertMatchesSeed();
  }

  /**
   * Tests cloning the referenced article too.
   *
   * The copy of the article is saved and synced before the copy of the page. The copy of the page references the copy
   * of the article, not the article.
   */
  public function testCloneReferenced(): void {
    $recursive = $this->cloneParagraphs($this->page);
    $articleId = $this->article->id();
    self::assertNotNull($articleId);
    $recursive['node.page.field_related']['references'][$articleId] = ['clone' => 1, 'children' => []];
    $copy = $this->entityClone($this->page, ['recursive' => $recursive]);

    $articleCopy = $copy->get('field_related')->entity;
    self::assertInstanceOf(NodeInterface::class, $articleCopy);
    self::assertNotSame($this->article->id(), $articleCopy->id());
    self::assertSame('Article - Cloned', $this->live->loadNode(self::nodeId($articleCopy))?->props->get('label'));
    self::assertContains(self::nodeId($articleCopy), $this->targets($copy));
    self::assertNotContains(self::nodeId($this->article), $this->targets($copy));
    self::assertContains(self::nodeId($this->article), $this->targets($this->page));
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

    $copy = $this->clonePage($this->page);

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

    $copy = $this->clonePage($this->page);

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
   * Entity Clone does not copy inline blocks, so the sections of the copy lead to the inline blocks of the page, the
   * same as the sections of the page.
   */
  public function testLayoutBuilder(): void {
    $page = $this->layoutPage();

    $copy = $this->clonePage($page);

    $blocks = $this->inlineBlocks($page);
    self::assertCount(2, $blocks);
    self::assertSame($blocks, $this->inlineBlocks($copy), 'The copy has the page\'s inline blocks');
    foreach ($blocks as $block) {
      self::assertTrue($this->leadsToBlock($copy, $block));
      self::assertTrue($this->leadsToBlock($page, $block));
    }
    $this->assertMatchesSeed();
  }

  /**
   * A deleted copy is removed from the live graph, and the page is unchanged.
   */
  public function testDeletedCopy(): void {
    $this->assertDeletedCopy($this->clonePage($this->page));
  }

  /**
   * Clones a page, with the paragraphs.
   */
  private function clonePage(NodeInterface $entity): NodeInterface {
    return $this->entityClone($entity, ['recursive' => $this->cloneParagraphs($entity)]);
  }

  /**
   * Clones an entity the same way the Entity Clone form does, with the form values.
   *
   * @param \Drupal\node\NodeInterface $entity
   *   The entity to clone.
   * @param array<string, mixed> $properties
   *   The form values, such as `recursive`.
   */
  private function entityClone(NodeInterface $entity, array $properties): NodeInterface {
    $handler = $this->container->get('entity_type.manager')->getHandler('node', 'entity_clone');
    self::assertInstanceOf(EntityCloneInterface::class, $handler);
    $copy = $handler->cloneEntity($entity, $entity->createDuplicate(), $properties);
    self::assertInstanceOf(NodeInterface::class, $copy);
    return $copy;
  }

  /**
   * Gets the Entity Clone `recursive` values that clone each paragraph of an entity, nested paragraphs too.
   *
   * The `children` of each reference has a separate `recursive`, the same as the form values.
   *
   * @return array<string, array{references: array<int|string, array{clone: int, children: array{recursive: array<string, mixed>}}>}>
   *   The references of each paragraphs field, keyed by field config id.
   */
  private function cloneParagraphs(NodeInterface|ParagraphInterface $entity): array {
    $recursive = [];
    foreach (['field_content', 'field_items'] as $field) {
      if (!$entity->hasField($field)) {
        continue;
      }
      $paragraphs = $entity->get($field);
      self::assertInstanceOf(EntityReferenceFieldItemListInterface::class, $paragraphs);
      foreach ($paragraphs->referencedEntities() as $paragraph) {
        self::assertInstanceOf(ParagraphInterface::class, $paragraph);
        $id = $paragraph->id();
        self::assertNotNull($id);
        $recursive[$entity->getEntityTypeId() . '.' . $entity->bundle() . '.' . $field]['references'][$id] = [
          'clone' => 1,
          'children' => ['recursive' => $this->cloneParagraphs($paragraph)],
        ];
      }
    }
    return $recursive;
  }

}
