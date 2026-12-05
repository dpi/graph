<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\entity_test\Entity\EntityTestRev;
use Drupal\entity_test\Entity\EntityTestStringId;
use Drupal\KernelTests\KernelTestBase;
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

  protected static $modules = ['system', 'user', 'entity_test', 'entity_test_revlog'];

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
