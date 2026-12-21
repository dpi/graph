<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\entity_test\Entity\EntityTestMulRevPub;
use Drupal\entity_test\Entity\EntityTestRev;
use Drupal\entity_test\Entity\EntityTestStringId;
use Drupal\KernelTests\KernelTestBase;
use Drupal\language\Entity\ConfigurableLanguage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests entity ids typed as the id fields are, and found by query.
 */
#[CoversClass(Bridge\Entity\EntityIds::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class EntityIdsTest extends KernelTestBase {

  protected static $modules = ['system', 'user', 'language', 'entity_test', 'entity_test_revlog'];

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->installEntitySchema('entity_test_rev');
    $this->installEntitySchema('entity_test_string_id');
  }

  /**
   * An id is typed as the id field.
   */
  public function testIdType(): void {
    $ids = $this->ids();
    $entity = EntityTest::create(['name' => 'a']);
    $entity->save();

    self::assertSame((int) $entity->id(), $ids->id('entity_test', $entity));
    self::assertSame(5, $ids->id('entity_test', '5'), 'An integer id read as a string, as from the database');
    self::assertSame(5, $ids->id('entity_test', 5));
    self::assertSame('5', $ids->id('entity_test_string_id', 5), 'A string id that looks like a number');
    self::assertSame('abc', $ids->id('entity_test_string_id', 'abc'));
    self::assertSame('5', $ids->id('user_role', 5), "A config entity's");

    $this->expectException(\InvalidArgumentException::class);
    $ids->id('entity_test', EntityTest::create(['name' => 'unsaved']));
  }

  /**
   * Chunks are the ids, in order, typed.
   */
  public function testChunks(): void {
    for ($i = 0; $i < 5; $i++) {
      EntityTest::create(['name' => (string) $i])->save();
    }

    self::assertSame([[1, 2], [3, 4], [5]], \iterator_to_array($this->ids()->chunks('entity_test', 2), FALSE));
    self::assertSame([], \iterator_to_array($this->ids()->chunks('entity_test_rev', 2), FALSE));
  }

  /**
   * The latest revision of each entity.
   */
  public function testLatestRevision(): void {
    $one = EntityTestRev::create(['name' => 'one']);
    $one->save();
    $two = EntityTestRev::create(['name' => 'two']);
    $two->save();
    $two->setNewRevision();
    $two->isDefaultRevision(FALSE);
    $two->save();

    $ids = $this->ids();
    self::assertSame(
      [
        (int) $one->id() => (int) $one->getRevisionId(),
        (int) $two->id() => (int) $two->getRevisionId(),
      ],
      $ids->latestRevisionIds('entity_test_rev', [$ids->id('entity_test_rev', $one), $ids->id('entity_test_rev', $two)]),
    );
    self::assertSame((int) $two->getRevisionId(), $ids->revisionId('entity_test_rev', $two));
    self::assertSame([], $ids->latestRevisionIds('entity_test_rev', []));
  }

  /**
   * Tests the published flag of each translation, and the revisions that publish or unpublish a translation.
   *
   * The entity has a published English translation, and a French translation that is unpublished in the second
   * revision and changed again in the third revision.
   */
  public function testPublished(): void {
    $this->installEntitySchema('entity_test_mulrevpub');
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $entity = EntityTestMulRevPub::create(['name' => 'one']);
    $entity->setPublished();
    $entity->addTranslation('fr', ['name' => 'un'])->setPublished();
    $entity->save();
    $first = (int) $entity->getRevisionId();
    $revisions = [];
    foreach (['deux', 'trois'] as $name) {
      $entity->setNewRevision();
      $entity->getTranslation('fr')->setUnpublished()->set('name', $name);
      $entity->save();
      $revisions[] = (int) $entity->getRevisionId();
    }
    $draft = EntityTestMulRevPub::create(['name' => 'draft']);
    $draft->setUnpublished();
    $draft->save();

    $ids = $this->ids();
    $id = (int) $entity->id();
    $draftId = (int) $draft->id();
    self::assertSame(
      [$id => ['en' => TRUE, 'fr' => FALSE], $draftId => ['en' => FALSE]],
      \array_map(static function (array $translations): array {
        \ksort($translations);
        return $translations;
      }, $ids->publishedTranslations('entity_test_mulrevpub', [$id, $draftId]) ?? []),
    );
    self::assertNull($ids->publishedTranslations('entity_test_rev', [1]), 'No published flag');
    self::assertSame([], $ids->publishedTranslations('entity_test_mulrevpub', []));

    $last = $ids->lastPublishedRevisionIds('entity_test_mulrevpub', [$id, $draftId]);
    self::assertSame([$id], \array_keys($last), 'An entity that was never published is skipped');
    self::assertSame(\end($revisions), $last[$id]['en']);
    self::assertSame($first, $last[$id]['fr']);
    self::assertSame([], $ids->lastPublishedRevisionIds('entity_test_rev', [1]));

    self::assertSame([$id => ['fr' => $revisions]], $ids->unpublishedRevisionIds('entity_test_mulrevpub', $last));
    self::assertSame([$id => ['fr' => [$revisions[1]]]], $ids->unpublishedRevisionIds('entity_test_mulrevpub', [$id => ['fr' => $revisions[0]]]), 'Only newer revisions');
    self::assertSame([], $ids->unpublishedRevisionIds('entity_test_mulrevpub', [$id => ['en' => $first]]), 'English was never unpublished');
    self::assertSame([], $ids->unpublishedRevisionIds('entity_test_mulrevpub', []));
    self::assertSame([], $ids->unpublishedRevisionIds('entity_test_rev', [1 => ['en' => 1]]));
  }

  /**
   * Tests the default revision of each entity, with the published flag of each translation, and every revision.
   *
   * The first entity has a French translation that is not published, and a newer revision that is not the default
   * revision. The second entity has one revision.
   */
  public function testDefaultRevisions(): void {
    $this->installEntitySchema('entity_test_mulrevpub');
    $this->installConfig(['language']);
    ConfigurableLanguage::createFromLangcode('fr')->save();
    $entity = EntityTestMulRevPub::create(['name' => 'one']);
    $entity->setPublished();
    $entity->addTranslation('fr', ['name' => 'un'])->setUnpublished();
    $entity->save();
    $default = (int) $entity->getRevisionId();
    $entity->setNewRevision();
    $entity->isDefaultRevision(FALSE);
    $entity->setUnpublished();
    $entity->save();
    $draft = (int) $entity->getRevisionId();
    $other = EntityTestMulRevPub::create(['name' => 'two']);
    $other->setPublished();
    $other->save();

    $ids = $this->ids();
    $id = (int) $entity->id();
    $otherId = (int) $other->id();
    $defaults = $ids->defaultRevisions('entity_test_mulrevpub', [$id, $otherId, 99]);
    \ksort($defaults);
    self::assertEquals(
      [
        $id => ['revisionId' => $default, 'published' => ['en' => TRUE, 'fr' => FALSE]],
        $otherId => ['revisionId' => (int) $other->getRevisionId(), 'published' => ['en' => TRUE]],
      ],
      $defaults,
    );
    self::assertSame($default, $defaults[$id]['revisionId']);
    self::assertSame([], $ids->defaultRevisions('entity_test_mulrevpub', []));

    $plain = EntityTestRev::create(['name' => 'plain']);
    $plain->save();
    self::assertSame(
      [(int) $plain->id() => ['revisionId' => (int) $plain->getRevisionId(), 'published' => NULL]],
      $ids->defaultRevisions('entity_test_rev', [(int) $plain->id()]),
      'No published flag',
    );

    $revisions = $ids->revisionIds('entity_test_mulrevpub', [$otherId, $id]);
    \ksort($revisions);
    self::assertSame([$id => [$default, $draft], $otherId => [(int) $other->getRevisionId()]], $revisions, 'Oldest first');
    self::assertSame([], $ids->revisionIds('entity_test_mulrevpub', []));
  }

  /**
   * Ids found by uuid.
   */
  public function testUuid(): void {
    $entity = EntityTest::create(['name' => 'a']);
    $entity->save();
    $string = EntityTestStringId::create(['id' => 'abc', 'name' => 'b']);
    $string->save();

    $ids = $this->ids();
    self::assertSame([(string) $entity->uuid() => 1], $ids->byUuid('entity_test', [(string) $entity->uuid(), 'no-such-uuid']));
    self::assertSame([(string) $string->uuid() => 'abc'], $ids->byUuid('entity_test_string_id', [(string) $string->uuid()]));
    self::assertSame([], $ids->byUuid('user_role', ['any']), 'Not a content entity type');
  }

  /**
   * Tests the keys and queries of an entity type, which the graph uses to read every key and run every query.
   */
  public function testKeysAndQueries(): void {
    $ids = $this->ids();
    self::assertSame('revision_id', $ids->key('entity_test_rev', 'revision'));
    self::assertTrue($ids->hasKey('entity_test_rev', 'revision'));
    self::assertFalse($ids->hasKey('entity_test', 'revision'));
    self::assertSame('revision_user', $ids->revisionMetadataKey('entity_test_revlog', 'revision_user'));
    self::assertNull($ids->revisionMetadataKey('entity_test', 'revision_user'), 'Not revisionable');
    self::assertSame([], $ids->revisionMetadataKeys('user_role'), 'Not content');

    EntityTest::create(['name' => 'a'])->save();
    self::assertSame(1, (int) $ids->query('entity_test')->count()->execute());
    self::assertCount(1, Bridge\Source\Load\QueryResults::rows($ids->aggregateQuery('entity_test')->groupBy('name')->execute()));

    $this->expectException(\LogicException::class);
    $ids->key('entity_test', 'revision');
  }

  private function ids(): Bridge\Entity\EntityIds {
    return new Bridge\Entity\EntityIds($this->container->get('entity_type.manager'), $this->container->get('entity_field.manager'));
  }

}
