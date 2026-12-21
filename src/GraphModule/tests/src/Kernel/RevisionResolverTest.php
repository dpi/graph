<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\comment\Entity\Comment;
use Drupal\comment\Entity\CommentType;
use Drupal\Core\Database\Database;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\entity_test\Entity\EntityTestMulRevPub;
use Drupal\entity_test\Entity\EntityTestRevPub;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the revision states of entities, as found from the published flag and the revisions.
 */
#[CoversClass(Bridge\Revision\RevisionResolver::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class RevisionResolverTest extends KernelTestBase {

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'text',
    'language',
    'comment',
    'entity_test',
    'entity_reference_revisions',
    'paragraphs',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->installEntitySchema('entity_test_revpub');
    $this->installEntitySchema('entity_test_mulrevpub');
    $this->installEntitySchema('comment');
    $this->installEntitySchema('paragraph');
    $this->installSchema('comment', ['comment_entity_statistics']);
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    CommentType::create(['id' => 'comment', 'label' => 'Comment', 'target_entity_type_id' => 'entity_test'])->save();
    ParagraphsType::create(['id' => 'nest', 'label' => 'Nest'])->save();
  }

  /**
   * Tests that an entity without revisions is current when published, and future when not published.
   *
   * A comment has a published flag and no revisions. An entity type without a published flag is current.
   */
  public function testEntities(): void {
    $host = EntityTest::create(['name' => 'host']);
    $host->save();
    $hostId = (int) $host->id();
    $published = $this->comment($hostId, TRUE);
    $unpublished = $this->comment($hostId, FALSE);

    $resolver = $this->resolver();
    $all = Bridge\Revision\RevisionStates::all();
    $states = $resolver->resolveEntities('comment', [$published, $unpublished], $all);
    self::assertSame(['current'], $states[$published]->in('en')->values());
    self::assertSame(['current'], $states[$published]->in('*')->values());
    self::assertSame(['future'], $states[$unpublished]->in('en')->values());
    self::assertSame(['future'], $states[$unpublished]->in('*')->values());

    $current = Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current);
    self::assertSame([$published], \array_keys($resolver->resolveEntities('comment', [$published, $unpublished], $current)), 'Future is not recorded');

    $states = $resolver->resolveEntities('entity_test', [$hostId], $all);
    self::assertSame(['current'], $states[$hostId]->in('en')->values(), 'No published flag');
    self::assertSame(['current'], $states[$hostId]->in('*')->values(), 'No published flag');
    $past = Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Past);
    self::assertSame([], $resolver->resolveEntities('entity_test', [$hostId], $past), 'Current is not recorded');
    self::assertSame([], $resolver->resolveEntities('entity_test', [], $all));
  }

  /**
   * Tests the states of the revisions of an entity that is published, unpublished, and then changed again.
   */
  public function testRevisions(): void {
    $entity = EntityTestRevPub::create(['name' => 'one']);
    $entity->setUnpublished();
    $entity->save();
    $id = (int) $entity->id();
    $revisions = [(int) $entity->getRevisionId()];
    self::assertSame([$revisions[0] => ['en' => 'future']], $this->states('entity_test_revpub', $id), 'Never published');

    $save = static function (bool $published) use ($entity, &$revisions): void {
      $entity->setNewRevision();
      $published ? $entity->setPublished() : $entity->setUnpublished();
      $entity->save();
      $revisions[] = (int) $entity->getRevisionId();
    };
    $save(FALSE);
    self::assertEquals([$revisions[0] => ['en' => 'past'], $revisions[1] => ['en' => 'future']], $this->states('entity_test_revpub', $id), 'A newer draft');

    $save(TRUE);
    self::assertEquals(
      [$revisions[0] => ['en' => 'past'], $revisions[1] => ['en' => 'past'], $revisions[2] => ['en' => 'current']],
      $this->states('entity_test_revpub', $id),
      'Published',
    );

    $save(FALSE);
    self::assertEquals(
      \array_fill_keys($revisions, ['en' => 'past']),
      $this->states('entity_test_revpub', $id),
      'Unpublished: no current revision',
    );

    $save(FALSE);
    self::assertEquals(
      [$revisions[4] => ['en' => 'future']] + \array_fill_keys($revisions, ['en' => 'past']),
      $this->states('entity_test_revpub', $id),
      'Changed after being unpublished',
    );

    // A newer revision that is not the default revision is future, and the published default revision is current.
    $save(TRUE);
    $entity->setNewRevision();
    $entity->isDefaultRevision(FALSE);
    $entity->save();
    $draft = (int) $entity->getRevisionId();
    self::assertEquals(
      [$revisions[5] => ['en' => 'current'], $draft => ['en' => 'future']] + \array_fill_keys($revisions, ['en' => 'past']),
      $this->states('entity_test_revpub', $id),
    );

    $recorded = Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current, Bridge\Revision\RevisionState::Future);
    self::assertEquals(
      [$revisions[5] => ['en' => 'current'], $draft => ['en' => 'future']],
      $this->states('entity_test_revpub', $id, $recorded),
      'Past is not recorded',
    );
    self::assertSame([], $this->resolver()->resolve('entity_test_revpub', [], $recorded));
    self::assertSame([], $this->resolver()->resolve('entity_test_revpub', [$id + 1], $recorded), 'No such entity');
  }

  /**
   * Tests that an entity that was unpublished without a new revision is future.
   *
   * No revision has the published flag any more, so the entity reads as never published.
   */
  public function testUnpublishedInPlace(): void {
    $entity = EntityTestRevPub::create(['name' => 'one']);
    $entity->setPublished();
    $entity->save();
    $id = (int) $entity->id();
    $revisionId = (int) $entity->getRevisionId();
    self::assertSame([$revisionId => ['en' => 'current']], $this->states('entity_test_revpub', $id));

    $entity->setUnpublished();
    $entity->save();
    self::assertSame($revisionId, (int) $entity->getRevisionId());
    self::assertSame([$revisionId => ['en' => 'future']], $this->states('entity_test_revpub', $id));
  }

  /**
   * Tests that each translation has a state, and a newest revision.
   *
   * English is published. French was never published, and has a newer revision that is not the default revision.
   */
  public function testTranslations(): void {
    $entity = EntityTestMulRevPub::create(['name' => 'one']);
    $entity->setPublished();
    $entity->addTranslation('fr', ['name' => 'un'])->setUnpublished();
    $entity->save();
    $id = (int) $entity->id();
    $default = (int) $entity->getRevisionId();
    $langcodes = ['*', 'en', 'fr'];
    self::assertSame(
      [$default => ['*' => 'current', 'en' => 'current', 'fr' => 'future']],
      $this->states('entity_test_mulrevpub', $id, langcodes: $langcodes),
    );

    $entity->setNewRevision();
    $entity->isDefaultRevision(FALSE);
    $entity->getTranslation('fr')->set('name', 'deux');
    $entity->save();
    $draft = (int) $entity->getRevisionId();
    self::assertSame(
      [
        $default => ['*' => 'current', 'en' => 'current', 'fr' => 'past'],
        $draft => ['*' => 'future', 'en' => '', 'fr' => 'future'],
      ],
      $this->states('entity_test_mulrevpub', $id, langcodes: $langcodes),
      'The draft is the newest French revision',
    );

    // The French translation is unpublished and then changed again, in new default revisions.
    $published = EntityTestMulRevPub::create(['name' => 'two']);
    $published->setPublished();
    $published->addTranslation('fr', ['name' => 'deux'])->setPublished();
    $published->save();
    $publishedId = (int) $published->id();
    $first = (int) $published->getRevisionId();
    $published->setNewRevision();
    $published->getTranslation('fr')->setUnpublished();
    $published->save();
    $second = (int) $published->getRevisionId();
    self::assertSame(
      [$second => ['*' => 'current', 'en' => 'current', 'fr' => 'past'], $first => ['*' => 'past', 'en' => 'past', 'fr' => 'past']],
      $this->states('entity_test_mulrevpub', $publishedId, langcodes: $langcodes),
      'A revision unpublished French',
    );
    $published->setNewRevision();
    $published->getTranslation('fr')->set('name', 'trois');
    $published->save();
    $third = $this->resolver()->resolve('entity_test_mulrevpub', [$publishedId], Bridge\Revision\RevisionStates::all())[$publishedId][(int) $published->getRevisionId()] ?? NULL;
    self::assertInstanceOf(Bridge\Revision\ResolvedRevision::class, $third);
    self::assertSame(['future'], $third->in('fr')->values(), 'French changed again');
    self::assertSame(['current'], $third->in('en')->values());
  }

  /**
   * Tests that a graph that records only current revisions reads one query, with the same current revisions.
   *
   * The entities are published with a draft, never published, and unpublished by a revision.
   */
  public function testCurrentOnly(): void {
    $drafted = EntityTestMulRevPub::create(['name' => 'drafted']);
    $drafted->setPublished();
    $drafted->addTranslation('fr', ['name' => 'brouillon'])->setUnpublished();
    $drafted->save();
    $default = (int) $drafted->getRevisionId();
    $drafted->setNewRevision();
    $drafted->isDefaultRevision(FALSE);
    $drafted->save();
    $never = EntityTestMulRevPub::create(['name' => 'never']);
    $never->setUnpublished();
    $never->save();
    $archived = EntityTestMulRevPub::create(['name' => 'archived']);
    $archived->setPublished();
    $archived->save();
    $archived->setNewRevision();
    $archived->setUnpublished();
    $archived->save();
    $ids = [(int) $drafted->id(), (int) $never->id(), (int) $archived->id()];

    $resolver = $this->resolver();
    $current = Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current);
    $all = Bridge\Revision\RevisionStates::all();
    // The first call reads the field definitions.
    $resolver->resolve('entity_test_mulrevpub', $ids, $all);

    $states = NULL;
    self::assertSame(1, $this->countQueries(static function () use ($resolver, $ids, $current, &$states): void {
      $states = $resolver->resolve('entity_test_mulrevpub', $ids, $current);
    }));
    self::assertIsArray($states);
    self::assertSame([$ids[0] => [$default], $ids[1] => [], $ids[2] => []], \array_map(\array_keys(...), $states));
    self::assertSame(['current'], $states[$ids[0]][$default]->in('en')->values());
    self::assertSame(['current'], $states[$ids[0]][$default]->in('*')->values());
    self::assertSame([], $states[$ids[0]][$default]->in('fr')->values());

    $recorded = NULL;
    self::assertSame(5, $this->countQueries(static function () use ($resolver, $ids, $all, &$recorded): void {
      $recorded = $resolver->resolve('entity_test_mulrevpub', $ids, $all);
    }), 'Every state is recorded');
    self::assertIsArray($recorded);
    foreach ($recorded as $id => $revisions) {
      $revisions = \array_map(static fn (Bridge\Revision\ResolvedRevision $in): Bridge\Revision\ResolvedRevision => $in->intersect($current), $revisions);
      self::assertEquals(\array_filter($revisions, static fn (Bridge\Revision\ResolvedRevision $in): bool => !$in->isEmpty()), $states[$id]);
    }
  }

  /**
   * Tests that an embedded entity gets the states of the host revisions that reference the entity.
   *
   * The first paragraph is in both revisions of a host. A newer revision of the host removed the second paragraph.
   * The host of the third paragraph was never published.
   */
  public function testEmbedded(): void {
    $this->paragraphField('entity_test_revpub', 'entity_test_revpub');
    $kept = Paragraph::create(['type' => 'nest']);
    $removed = Paragraph::create(['type' => 'nest']);
    $host = EntityTestRevPub::create(['name' => 'host', 'field_paragraphs' => [$kept, $removed]]);
    $host->setPublished();
    $host->save();
    $removedRevision = (int) $removed->getRevisionId();
    $host->setNewRevision();
    $host->set('field_paragraphs', [$kept]);
    $host->save();
    $drafted = Paragraph::create(['type' => 'nest']);
    $draft = EntityTestRevPub::create(['name' => 'draft', 'field_paragraphs' => [$drafted]]);
    $draft->setUnpublished();
    $draft->save();

    self::assertSame([$removedRevision => ['en' => 'past']], $this->states('paragraph', (int) $removed->id()));
    self::assertSame(['past', 'current'], $this->merged((int) $kept->id()));
    self::assertSame(['future'], $this->merged((int) $drafted->id()));

    $recorded = Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current);
    $states = $this->resolver()->resolve('paragraph', [(int) $kept->id(), (int) $removed->id(), (int) $drafted->id()], $recorded);
    self::assertSame([(int) $kept->id()], \array_keys($states), 'Only the paragraph of the current host revision');
  }

  /**
   * Tests that an embedded entity gets the states of a host of an entity type without revisions.
   *
   * A host without a published flag is current. A comment that is not published is future.
   */
  public function testEmbeddedUnrevisionedHost(): void {
    $this->paragraphField('entity_test', 'entity_test');
    $this->paragraphField('comment', 'comment');
    $inEntity = Paragraph::create(['type' => 'nest']);
    $host = EntityTest::create(['name' => 'host', 'field_paragraphs' => [$inEntity]]);
    $host->save();
    $inPublished = Paragraph::create(['type' => 'nest']);
    $inUnpublished = Paragraph::create(['type' => 'nest']);
    $this->comment((int) $host->id(), TRUE, $inPublished);
    $this->comment((int) $host->id(), FALSE, $inUnpublished);

    self::assertSame(['current'], $this->merged((int) $inEntity->id()));
    self::assertSame(['current'], $this->merged((int) $inPublished->id()));
    self::assertSame(['future'], $this->merged((int) $inUnpublished->id()));

    $recorded = Bridge\Revision\RevisionStates::of(Bridge\Revision\RevisionState::Current);
    $ids = [(int) $inEntity->id(), (int) $inPublished->id(), (int) $inUnpublished->id()];
    self::assertSame([$ids[0], $ids[1]], \array_keys($this->resolver()->resolve('paragraph', $ids, $recorded)), 'Future is not recorded');
  }

  /**
   * Tests that an embedded entity without a host uses the revisions of the embedded entity.
   *
   * The first paragraph has no host. The second paragraph names a host entity type that the site does not have. The
   * third paragraph names a host that no longer references the paragraph.
   */
  public function testEmbeddedNoHost(): void {
    $this->paragraphField('entity_test_revpub', 'entity_test_revpub');
    $alone = Paragraph::create(['type' => 'nest']);
    $alone->save();
    $first = (int) $alone->getRevisionId();
    $alone->setNewRevision();
    $alone->save();
    $missing = Paragraph::create(['type' => 'nest', 'parent_type' => 'missing', 'parent_id' => '1', 'parent_field_name' => 'field_paragraphs']);
    $missing->save();
    $unpublished = Paragraph::create(['type' => 'nest', 'status' => FALSE]);
    $unpublished->save();
    $orphan = Paragraph::create(['type' => 'nest']);
    $host = EntityTestRevPub::create(['name' => 'host', 'field_paragraphs' => [$orphan]]);
    $host->save();
    $host->delete();

    self::assertSame(
      [(int) $alone->getRevisionId() => ['en' => 'current'], $first => ['en' => 'past']],
      $this->states('paragraph', (int) $alone->id()),
    );
    self::assertSame(['current'], $this->merged((int) $missing->id()));
    self::assertSame(['future'], $this->merged((int) $unpublished->id()));
    self::assertSame([], $this->merged((int) $orphan->id()), 'No host revision references the paragraph');
  }

  /**
   * Tests that the hosts of an embedded entity are followed up eight levels.
   *
   * Nine paragraphs are nested in a host that was never published. The eighth paragraph gets the state of the host,
   * which is future. The ninth paragraph is too deep, so the first paragraph uses the revisions of that paragraph,
   * which is published.
   */
  public function testMaxDepth(): void {
    $this->paragraphField('entity_test_revpub', 'entity_test_revpub');
    $this->paragraphField('paragraph', 'nest');
    $paragraphs = [];
    $child = NULL;
    for ($level = 9; $level >= 1; $level--) {
      $child = Paragraph::create(['type' => 'nest', 'field_paragraphs' => $child === NULL ? [] : [$child]]);
      $paragraphs[$level] = $child;
    }
    $host = EntityTestRevPub::create(['name' => 'host', 'field_paragraphs' => [$child]]);
    $host->setUnpublished();
    $host->save();

    self::assertSame(['future'], $this->merged((int) $paragraphs[1]->id()));
    self::assertSame(['future'], $this->merged((int) $paragraphs[8]->id()));
    self::assertSame(['current'], $this->merged((int) $paragraphs[9]->id()));
  }

  private function resolver(): Bridge\Revision\RevisionResolver {
    $entityTypeManager = $this->container->get('entity_type.manager');

    return new Bridge\Revision\RevisionResolver($entityTypeManager, new Bridge\Entity\EntityIds($entityTypeManager, $this->container->get('entity_field.manager')));
  }

  /**
   * Gets the states of each revision of an entity, in some languages.
   *
   * A langcode of `*` reads the fields that are not translatable.
   *
   * @phpstan-param list<string> $langcodes
   *
   * @return array<int|string, array<string, string>>
   *   The states by revision id, then by langcode, joined by a comma.
   */
  private function states(string $entityTypeId, int $id, ?Bridge\Revision\RevisionStates $recorded = NULL, array $langcodes = ['en']): array {
    $revisions = $this->resolver()->resolve($entityTypeId, [$id], $recorded ?? Bridge\Revision\RevisionStates::all())[$id] ?? [];

    return \array_map(
      static fn (Bridge\Revision\ResolvedRevision $in): array => \array_combine($langcodes, \array_map(static fn (string $langcode): string => \implode(',', $in->in($langcode)->values()), $langcodes)),
      $revisions,
    );
  }

  /**
   * Gets the English states of every revision of a paragraph together.
   *
   * @return list<string>
   *   The values of the states.
   */
  private function merged(int $id): array {
    $merged = Bridge\Revision\ResolvedRevision::none();
    foreach ($this->resolver()->resolve('paragraph', [$id], Bridge\Revision\RevisionStates::all())[$id] ?? [] as $in) {
      $merged = $merged->with($in);
    }

    return $merged->in('en')->values();
  }

  /**
   * Counts the queries that read the test entity tables.
   *
   * @param \Closure(): void $run
   *   Runs the queries.
   */
  private function countQueries(\Closure $run): int {
    Database::startLog('resolver');
    $run();
    $queries = Database::getLog('resolver');
    Database::getConnection()->getLogger()?->end('resolver');

    return \array_filter($queries, static fn (array $query): bool => \str_contains((string) $query['query'], 'entity_test_mulrevpub'))
      |> \count(...);
  }

  /**
   * Saves a comment on an entity, and returns the comment id.
   */
  private function comment(int $hostId, bool $published, ?Paragraph $paragraph = NULL): int {
    $comment = Comment::create([
      'comment_type' => 'comment',
      'entity_type' => 'entity_test',
      'entity_id' => $hostId,
      'field_name' => 'comment',
      'status' => $published,
    ]);
    if ($paragraph !== NULL) {
      $comment->set('field_paragraphs', [$paragraph]);
    }
    $comment->save();

    return (int) $comment->id();
  }

  /**
   * Adds the `field_paragraphs` field to a bundle.
   */
  private function paragraphField(string $entityTypeId, string $bundle): void {
    FieldStorageConfig::create([
      'field_name' => 'field_paragraphs',
      'entity_type' => $entityTypeId,
      'type' => 'entity_reference_revisions',
      'cardinality' => -1,
      'settings' => ['target_type' => 'paragraph'],
    ])->save();
    FieldConfig::create(['field_name' => 'field_paragraphs', 'entity_type' => $entityTypeId, 'bundle' => $bundle])->save();
  }

}
