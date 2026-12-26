<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Algorithm\Reachable\Reachable;
use Dpi\Graph\Algorithm\Reachable\ReachableQuery;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter\Criteria\EdgeCriteria;
use Drupal\block_content\Entity\BlockContent;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\RevisionableStorageInterface;
use Drupal\Core\Entity\TranslatableRevisionableStorageInterface;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Settings\GraphSourceSettings;
use Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay;
use Drupal\layout_builder\Field\LayoutSectionItemList;
use Drupal\layout_builder\Plugin\SectionStorage\OverridesSectionStorage;
use Drupal\media\Entity\Media;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\ParagraphInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the revision states of the references: past, current and future.
 *
 * The page of the site references an article, and has nested paragraphs with an image at the end. Each test changes
 * the page, then checks what the page reaches in each revision state. The checks read the live graph, which must match
 * a seed.
 */
#[CoversClass(Bridge\Revision\RevisionResolver::class)]
#[CoversClass(Bridge\Source\EntityGraphSource::class)]
#[CoversClass(Bridge\Sync\EntityGraphSync::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class RevisionStatesTest extends LiveGraphTestBase {

  /**
   * Tests that a reference that a newer revision replaced is past, and that the new reference is current.
   */
  public function testReplacedReference(): void {
    $other = Node::create(['type' => 'article', 'title' => 'Other article']);
    $other->save();
    $page = $this->reload($this->page);
    $page->set('field_related', $other)->setNewRevision();
    $page->save();

    $edge = $this->edge($this->page, $this->article);
    self::assertTrue($edge->past);
    self::assertFalse($edge->current);
    self::assertFalse($edge->future);
    self::assertSame(['reference:field_related:*:past'], $edge->references);
    $edge = $this->edge($this->page, $other);
    self::assertFalse($edge->past);
    self::assertTrue($edge->current);
    self::assertFalse($edge->future);

    self::assertContains(self::nodeId($this->article), $this->reached($this->page, Bridge\Revision\RevisionState::Past));
    self::assertNotContains(self::nodeId($other), $this->reached($this->page, Bridge\Revision\RevisionState::Past));
    self::assertContains(self::nodeId($other), $this->reached($this->page, Bridge\Revision\RevisionState::Current));
    self::assertNotContains(self::nodeId($this->article), $this->reached($this->page, Bridge\Revision\RevisionState::Current));
    self::assertTrue($this->live->loadNode(self::nodeId($this->page))?->props->get('hasPast'));
    $this->assertMatchesSeed();
  }

  /**
   * Tests that a reference in every revision is past and current, and that a page saved once has no past state.
   */
  public function testUnchanged(): void {
    $edge = $this->edge($this->page, $this->article);
    self::assertFalse($edge->past, 'One revision: no past');
    self::assertFalse($this->live->loadNode(self::nodeId($this->page))?->props->get('hasPast'));

    $page = $this->reload($this->page);
    $page->setTitle('Retitled')->setNewRevision();
    $page->save();

    $edge = $this->edge($this->page, $this->article);
    self::assertTrue($edge->past);
    self::assertTrue($edge->current);
    self::assertFalse($edge->future);
    self::assertSame(['reference:field_related:*:past+current'], $edge->references);
    $this->assertMatchesSeed();
  }

  /**
   * Tests that the paragraphs that a newer revision removed are past, and so is the image at the end of them.
   *
   * Each paragraph still has a default revision. But only an older revision of the page references that paragraph
   * revision, so the references of the paragraphs are past.
   */
  public function testRemovedParagraphs(): void {
    $accordion = $this->page->get('field_content')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $accordion);
    $item = $accordion->get('field_items')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $item);
    $image = Media::load(1);
    self::assertInstanceOf(Media::class, $image);

    $page = $this->reload($this->page);
    $page->set('field_content', [])->setNewRevision();
    $page->save();

    foreach ([[$this->page, $accordion], [$accordion, $item], [$item, $image]] as [$from, $to]) {
      $edge = $this->edge($from, $to);
      self::assertTrue($edge->past, \sprintf('%s > %s is past', $from->getEntityTypeId(), $to->getEntityTypeId()));
      self::assertFalse($edge->current, \sprintf('%s > %s is not current', $from->getEntityTypeId(), $to->getEntityTypeId()));
    }
    self::assertContains(self::nodeId($image), $this->reached($this->page, Bridge\Revision\RevisionState::Past));
    self::assertNotContains(self::nodeId($image), $this->reached($this->page, Bridge\Revision\RevisionState::Current));
    self::assertNotContains(self::nodeId($image), $this->reached($this->page, Bridge\Revision\RevisionState::Future));
    $this->assertMatchesSeed();
  }

  /**
   * Tests that the paragraphs of a draft are future and the published paragraphs are current, at every depth.
   */
  public function testDraftParagraphs(): void {
    $this->moderate();
    $paragraph = $this->draftWithParagraph();
    $accordion = $this->page->get('field_content')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $accordion);
    $image = Media::load(1);
    self::assertInstanceOf(Media::class, $image);

    $edge = $this->edge($this->page, $paragraph);
    self::assertFalse($edge->current);
    self::assertTrue($edge->future);
    $edge = $this->edge($this->page, $accordion);
    self::assertTrue($edge->current);
    self::assertTrue($edge->future);
    // The page was saved once before being published, and that first revision is past.
    self::assertTrue($edge->past);
    foreach ([Bridge\Revision\RevisionState::Past, Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future] as $state) {
      self::assertContains(self::nodeId($image), $this->reached($this->page, $state), $state->value);
    }
    self::assertContains(self::nodeId($paragraph), $this->reached($this->page, Bridge\Revision\RevisionState::Future));
    self::assertNotContains(self::nodeId($paragraph), $this->reached($this->page, Bridge\Revision\RevisionState::Current));
    $this->assertMatchesSeed();
  }

  /**
   * Tests that the references of a paragraph are future when a draft of the page keeps the paragraph.
   *
   * The published revision and the draft both reference the same revision of the accordion. So the references of the
   * accordion are in two revisions of the page: the published revision, which is current, and the draft, which is
   * future.
   */
  public function testDraftKeepsParagraphs(): void {
    $this->moderate();
    $this->draftWithParagraph();
    $accordion = $this->page->get('field_content')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $accordion);
    $item = $accordion->get('field_items')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $item);
    $image = Media::load(1);
    self::assertInstanceOf(Media::class, $image);

    foreach ([[$this->page, $accordion], [$accordion, $item], [$item, $image]] as [$from, $to]) {
      $edge = $this->edge($from, $to);
      $message = \sprintf('%s > %s', $from->getEntityTypeId(), $to->getEntityTypeId());
      self::assertTrue($edge->current, $message);
      self::assertTrue($edge->future, $message);
      self::assertSame(['past', 'current', 'future'], Bridge\Revision\RevisionStates::fromEdge($edge)->values(), $message);
    }
    $this->assertMatchesSeed();
  }

  /**
   * Tests that each translation has a future revision.
   *
   * A French draft is still the future French revision after a newer English draft is saved. The French draft also
   * has English values, but those are not future, because the English draft is the future English revision.
   */
  public function testTranslationDrafts(): void {
    $this->moderate();
    $this->translate();
    $other = Node::create(['type' => 'article', 'title' => 'Other article']);
    $other->save();
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    self::assertInstanceOf(TranslatableRevisionableStorageInterface::class, $storage);

    $french = $storage->createRevision($this->reload($this->page)->getTranslation('fr'), FALSE);
    $french->set('field_related', $other)->set('moderation_state', 'draft')->save();
    $edge = $this->edge($this->page, $other);
    self::assertSame(['reference:field_related:fr:future'], $edge->references);
    self::assertTrue($edge->future);
    // English has no draft, so no English revision is future. The French translation was never published, and the
    // French draft replaced the French values of the default revision, which are past.
    $edge = $this->edge($this->page, $this->article);
    self::assertTrue($edge->current);
    self::assertFalse($edge->future);
    self::assertSame(['reference:field_related:en:past+current', 'reference:field_related:fr:past'], $edge->references);
    $this->assertMatchesSeed();

    $english = $storage->createRevision($this->reload($this->page)->getTranslation('en'), FALSE);
    $english->set('field_related', NULL)->set('moderation_state', 'draft')->save();
    $edge = $this->edge($this->page, $other);
    self::assertFalse($edge->past, 'The French draft is not past');
    self::assertTrue($edge->future);
    self::assertSame(['reference:field_related:fr:future'], $edge->references);
    // The English draft removed the reference. The English values of the French draft still have the reference.
    $edge = $this->edge($this->page, $this->article);
    self::assertTrue($edge->current);
    self::assertFalse($edge->future);
    self::assertContains(self::nodeId($other), $this->reached($this->page, Bridge\Revision\RevisionState::Future));
    self::assertNotContains(self::nodeId($this->article), $this->reached($this->page, Bridge\Revision\RevisionState::Future));
    $this->assertMatchesSeed();
  }

  /**
   * Tests that an inline block gets the states of the layout revisions that contain the block.
   *
   * A newer revision removed one block from the layout. That block still has a default revision, but the references of
   * the block are past. Both revisions keep the other block, which is past and current.
   */
  public function testRemovedInlineBlock(): void {
    $page = $this->layoutPage();
    [$kept, $removed] = \array_map(BlockContent::load(...), $this->inlineBlocks($page));
    self::assertInstanceOf(BlockContent::class, $kept);
    self::assertInstanceOf(BlockContent::class, $removed);
    $media = $removed->get('field_media')->entity;
    self::assertInstanceOf(Media::class, $media);
    $edge = $this->edge($removed, $media);
    self::assertTrue($edge->current);
    self::assertFalse($edge->past);

    $layout = $this->reload($page)->get(OverridesSectionStorage::FIELD_NAME);
    self::assertInstanceOf(LayoutSectionItemList::class, $layout);
    $newer = $this->reload($page);
    $newer->set(OverridesSectionStorage::FIELD_NAME, [$layout->getSections()[0]])->setNewRevision();
    $newer->save();
    self::assertSame([$kept->id()], $this->inlineBlocks($page));

    $edge = $this->edge($removed, $media);
    self::assertTrue($edge->past);
    self::assertFalse($edge->current);
    self::assertFalse($edge->future);
    self::assertContains(self::nodeId($media), $this->reached($page, Bridge\Revision\RevisionState::Past));
    self::assertNotContains(self::nodeId($media), $this->reached($page, Bridge\Revision\RevisionState::Current));
    self::assertNotContains(self::nodeId($media), $this->reached($page, Bridge\Revision\RevisionState::Future));
    self::assertContains(self::nodeId($kept), $this->reached($page, Bridge\Revision\RevisionState::Current));
    self::assertContains(self::nodeId($kept), $this->reached($page, Bridge\Revision\RevisionState::Past));
    $this->assertMatchesSeed();
  }

  /**
   * Tests that an inline block has no state after the page is deleted, so nothing is reached from the block.
   */
  public function testInlineBlockOfDeletedPage(): void {
    $page = $this->layoutPage();
    $block = BlockContent::load($this->inlineBlocks($page)[1]);
    self::assertInstanceOf(BlockContent::class, $block);
    $media = $block->get('field_media')->entity;
    self::assertInstanceOf(Media::class, $media);
    self::assertTrue($this->edge($block, $media)->current);

    $page->delete();

    self::assertInstanceOf(BlockContent::class, BlockContent::load($block->id()));
    self::assertSame([], \iterator_to_array($this->live->edges(new EdgeCriteria(from: [self::nodeId($block)], to: [self::nodeId($media)])), FALSE));
    $this->assertMatchesSeed();
  }

  /**
   * Tests that an inline block in the default layout of a bundle uses the revisions of the block content.
   *
   * No content entity has the default layout. Before the default layout contains the block, no layout contains the
   * block, so the block has no references.
   */
  public function testInlineBlockOfDefaultLayout(): void {
    $block = $this->createInlineBlock('media', ['field_media' => $this->createImage('band.jpg')]);
    $media = $block->get('field_media')->entity;
    self::assertInstanceOf(Media::class, $media);
    self::assertSame([], \iterator_to_array($this->live->edges(new EdgeCriteria(from: [self::nodeId($block)], to: [self::nodeId($media)])), FALSE));

    $display = LayoutBuilderEntityViewDisplay::load('node.layout_page.default');
    self::assertInstanceOf(LayoutBuilderEntityViewDisplay::class, $display);
    $display->appendSection(self::layoutSection('layout_onecol', ['content' => $block]))->save();
    $block->save();

    $edge = $this->edge($block, $media);
    self::assertTrue($edge->current);
    self::assertFalse($edge->future);
    self::assertFalse($edge->past);
    $this->assertMatchesSeed();
  }

  /**
   * Tests that publishing the draft changes the states: the reference of the draft is current, the old one is past.
   */
  public function testPublishDraft(): void {
    $this->moderate();
    $other = Node::create(['type' => 'article', 'title' => 'Other article']);
    $other->save();
    $draft = $this->reload($this->page);
    $draft->set('field_related', $other)->set('moderation_state', 'draft')->save();

    $edge = $this->edge($this->page, $other);
    self::assertFalse($edge->current);
    self::assertTrue($edge->future);
    self::assertTrue($this->live->loadNode(self::nodeId($this->page))?->props->get('hasFuture'));

    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    self::assertInstanceOf(RevisionableStorageInterface::class, $storage);
    $latestId = $storage->getLatestRevisionId($this->page->id() ?? 0);
    self::assertNotNull($latestId);
    $latest = $storage->loadRevision($latestId);
    self::assertInstanceOf(NodeInterface::class, $latest);
    $latest->set('moderation_state', 'published')->save();

    $edge = $this->edge($this->page, $other);
    self::assertTrue($edge->current);
    self::assertFalse($edge->future);
    self::assertTrue($edge->past, 'The draft is now a past revision too');
    $edge = $this->edge($this->page, $this->article);
    self::assertFalse($edge->current);
    self::assertTrue($edge->past);
    self::assertFalse($this->live->loadNode(self::nodeId($this->page))?->props->get('hasFuture'));
    $this->assertMatchesSeed();
  }

  /**
   * Tests that an entity that was never published is future, and has no current revision.
   */
  public function testNeverPublished(): void {
    $draft = Node::create(['type' => 'page', 'title' => 'Not yet', 'status' => FALSE, 'field_related' => $this->article]);
    $draft->save();

    $edge = $this->edge($draft, $this->article);
    self::assertSame(['future'], Bridge\Revision\RevisionStates::fromEdge($edge)->values());
    self::assertSame(['reference:field_related:*:future'], $edge->references);
    $props = $this->live->loadNode(self::nodeId($draft))?->props;
    self::assertNotNull($props);
    self::assertFalse($props->get('hasCurrent'));
    self::assertTrue($props->get('hasFuture'));
    self::assertFalse($props->get('hasPast'));
    self::assertContains(self::nodeId($this->article), $this->reached($draft, Bridge\Revision\RevisionState::Future));
    self::assertNotContains(self::nodeId($this->article), $this->reached($draft, Bridge\Revision\RevisionState::Current));

    // A newer draft replaces the first draft, which is then past.
    $other = Node::create(['type' => 'article', 'title' => 'Other article']);
    $other->save();
    $draft = $this->reload($draft);
    $draft->set('field_related', $other)->setNewRevision();
    $draft->save();
    self::assertSame(['past'], Bridge\Revision\RevisionStates::fromEdge($this->edge($draft, $this->article))->values());
    self::assertSame(['future'], Bridge\Revision\RevisionStates::fromEdge($this->edge($draft, $other))->values());

    // Publishing the entity makes the newest revision current.
    $draft = $this->reload($draft);
    $draft->setPublished()->setNewRevision();
    $draft->save();
    self::assertSame(['past', 'current'], Bridge\Revision\RevisionStates::fromEdge($this->edge($draft, $other))->values());
    self::assertTrue($this->live->loadNode(self::nodeId($draft))?->props->get('hasCurrent'));
    $this->assertMatchesSeed();
  }

  /**
   * Tests that an entity that a revision unpublished is past, and has no current revision.
   *
   * A newer revision of the unpublished entity is future.
   */
  public function testUnpublished(): void {
    $page = $this->reload($this->page);
    $page->setUnpublished()->setNewRevision();
    $page->save();

    $edge = $this->edge($this->page, $this->article);
    self::assertSame(['past'], Bridge\Revision\RevisionStates::fromEdge($edge)->values());
    $props = $this->live->loadNode(self::nodeId($this->page))?->props;
    self::assertNotNull($props);
    self::assertFalse($props->get('hasCurrent'));
    self::assertFalse($props->get('hasFuture'));
    self::assertTrue($props->get('hasPast'));
    self::assertContains(self::nodeId($this->article), $this->reached($this->page, Bridge\Revision\RevisionState::Past));
    self::assertNotContains(self::nodeId($this->article), $this->reached($this->page, Bridge\Revision\RevisionState::Current));
    $this->assertMatchesSeed();

    $other = Node::create(['type' => 'article', 'title' => 'Other article']);
    $other->save();
    $page = $this->reload($this->page);
    $page->set('field_related', $other)->setNewRevision();
    $page->save();

    self::assertSame(['past'], Bridge\Revision\RevisionStates::fromEdge($this->edge($this->page, $this->article))->values());
    self::assertSame(['future'], Bridge\Revision\RevisionStates::fromEdge($this->edge($this->page, $other))->values());
    $props = $this->live->loadNode(self::nodeId($this->page))?->props;
    self::assertNotNull($props);
    self::assertFalse($props->get('hasCurrent'));
    self::assertTrue($props->get('hasFuture'));
    $this->assertMatchesSeed();
  }

  /**
   * Tests that a moderated entity is past when archived, and current again when published.
   */
  public function testArchived(): void {
    $this->moderate();
    $page = $this->reload($this->page);
    $page->set('moderation_state', 'archived')->save();

    self::assertSame(['past'], Bridge\Revision\RevisionStates::fromEdge($this->edge($this->page, $this->article))->values());
    self::assertFalse($this->live->loadNode(self::nodeId($this->page))?->props->get('hasCurrent'));
    $this->assertMatchesSeed();

    $page = $this->reload($this->page);
    $page->set('moderation_state', 'published')->save();

    self::assertSame(['past', 'current'], Bridge\Revision\RevisionStates::fromEdge($this->edge($this->page, $this->article))->values());
    self::assertTrue($this->live->loadNode(self::nodeId($this->page))?->props->get('hasCurrent'));
    $this->assertMatchesSeed();
  }

  /**
   * Tests that each translation has a state: a translation that was never published is future.
   *
   * The English translation is published, so the English references are current.
   */
  public function testUnpublishedTranslation(): void {
    $other = Node::create(['type' => 'article', 'title' => 'Other article']);
    $other->save();
    $this->reload($this->page)->addTranslation('fr', ['title' => 'Page FR', 'status' => FALSE, 'field_related' => $other])->save();

    self::assertSame(['reference:field_related:fr:future'], $this->edge($this->page, $other)->references);
    self::assertSame(['reference:field_related:en:current'], $this->edge($this->page, $this->article)->references);
    $props = $this->live->loadNode(self::nodeId($this->page))?->props;
    self::assertNotNull($props);
    self::assertTrue($props->get('hasCurrent'));
    self::assertTrue($props->get('hasFuture'));
    // The paragraphs field is not translatable, and the English translation is published.
    $accordion = $this->page->get('field_content')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $accordion);
    self::assertSame(['current'], Bridge\Revision\RevisionStates::fromEdge($this->edge($this->page, $accordion))->values());
    $this->assertMatchesSeed();
  }

  /**
   * Tests that a graph that records no past revisions has no past edge, and no `hasPast` prop on the nodes.
   */
  public function testNotRecorded(): void {
    $graph = Graph::load('site');
    self::assertInstanceOf(Graph::class, $graph);
    $this->container->get(GraphSourceSettings::class)
      ->set($graph, Bridge\Source\EntityGraphSource::class, new Bridge\Source\EntitySettings(revisions: Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future)))
      ->save();
    $this->container->get('kernel')->rebuildContainer();
    $locator = $this->container->get(Bridge\Source\EntityGraphDispatcherLocator::class);
    self::assertInstanceOf(Bridge\Source\EntityGraphDispatcherLocator::class, $locator);
    $settings = $locator->sourceSettings(Bridge\Source\EntityGraphSource::class, 'drupal', NULL);
    self::assertFalse($settings->records(Bridge\Revision\RevisionState::Past));

    $source = $this->container->get(Bridge\Source\EntityGraphSource::class)->withEntitySettings($settings);
    $page = $this->reload($this->page);
    $page->set('field_related', NULL)->setNewRevision();
    $page->save();

    $manifest = $source->manifest(Bridge\Entity\EntityId::fromEntity($this->page));
    self::assertNull($manifest->edge(self::nodeId($this->page), self::nodeId($this->article)), 'The replaced reference is not recorded');
    self::assertNull($manifest->node(self::nodeId($this->page))?->get('hasPast'));
    foreach ($manifest->edges() as $props) {
      self::assertFalse(Bridge\Source\Edge\ReferenceEdgeProps::of($props)->past);
    }
  }

  /**
   * Tests that past revisions are not recorded unless the entity settings say so.
   *
   * The page is collected with the default entity settings, after a new revision removed the reference to the
   * article.
   */
  public function testDefaultSettings(): void {
    $page = $this->reload($this->page);
    $page->set('field_related', NULL)->setNewRevision();
    $page->save();

    $source = $this->container->get(Bridge\Source\EntityGraphSource::class)->withEntitySettings(new Bridge\Source\EntitySettings());
    self::assertSame(['current', 'future'], $source->entitySettings()->revisions->values());
    $manifest = $source->manifest(Bridge\Entity\EntityId::fromEntity($this->page));
    self::assertNull($manifest->edge(self::nodeId($this->page), self::nodeId($this->article)), 'The replaced reference is not recorded');
    self::assertNull($manifest->node(self::nodeId($this->page))?->get('hasPast'));

    $recorded = $source->withEntitySettings(new Bridge\Source\EntitySettings(revisions: Bridge\Revision\RevisionStates::all()))->manifest(Bridge\Entity\EntityId::fromEntity($this->page));
    self::assertNotNull($recorded->edge(self::nodeId($this->page), self::nodeId($this->article)), 'Recorded when the settings have Past');
  }

  /**
   * Tests that a paragraph that a newer revision removed is still synced with the page.
   *
   * The default and latest revisions of the page no longer have the paragraph.
   */
  public function testEmbeddedFindsRemoved(): void {
    $accordion = $this->page->get('field_content')->entity;
    self::assertInstanceOf(ParagraphInterface::class, $accordion);
    $page = $this->reload($this->page);
    $page->set('field_content', [Paragraph::create(['type' => 'accordion_item'])])->setNewRevision();
    $page->save();

    $ids = \array_map(\strval(...), $this->container->get(Bridge\Sync\EntityGraphSync::class)->embedded(Bridge\Entity\EntityId::fromEntity($this->page))->toList());
    self::assertContains('paragraph:' . $accordion->id(), $ids);
  }

  /**
   * Gets the props of the edge between two entities, in the live graph.
   */
  private function edge(ContentEntityInterface $from, ContentEntityInterface $to): Bridge\Source\Edge\ReferenceEdgeProps {
    foreach ($this->live->edges(new EdgeCriteria(from: [self::nodeId($from)], to: [self::nodeId($to)])) as $props) {
      return Bridge\Source\Edge\ReferenceEdgeProps::of($props);
    }
    self::fail(\sprintf('No edge from %s to %s', self::nodeId($from), self::nodeId($to)));
  }

  /**
   * Gets the nodes that an entity reaches in a revision state, in the live graph.
   *
   * @return list<\Dpi\Graph\Id\NodeId>
   *   The nodes reached.
   */
  private function reached(ContentEntityInterface $from, Bridge\Revision\RevisionState $state): array {
    return self::ids($this->live->algorithm(Reachable::class)->find(new ReachableQuery(
      from: self::nodeId($from),
      maxHops: 6,
      filter: Bridge\Revision\Perspective::of($state)->filter(),
    )));
  }

}
