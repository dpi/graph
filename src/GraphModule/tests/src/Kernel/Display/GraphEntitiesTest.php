<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Display;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Ui\GraphTabAccess;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\graph\Traits\WebformCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use function Safe\file_put_contents;
use function Safe\mkdir;

/**
 * Tests which file nodes the user can view, on the Graph tab and the map.
 *
 * A file is viewable when the user can:
 * - view the file entity;
 * - download a private file, such as an upload to a webform submission the user can view.
 */
#[CoversClass(GraphEntities::class)]
#[CoversClass(GraphTabAccess::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphEntitiesTest extends KernelTestBase {

  use UserCreationTrait;
  use WebformCreationTrait;

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'entity_test',
    'pinto',
    'graph',
  ];

  protected function setUp(): void {
    parent::setUp();
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');
    mkdir($this->siteDirectory . '/private', 0775, TRUE);
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('entity_test');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system', 'file', 'graph']);
    // Enabling the module rebuilds the container, with the private file system of the setting.
    $this->installWebform();
    // The first user is uid 1, which bypasses access.
    $this->createUser();
  }

  /**
   * Tests that a public file is viewable with `access content`, though anyone can download the file.
   */
  public function testPublicFile(): void {
    $file = $this->file('public://brochure.pdf');

    $this->setUpCurrentUser([], ['access content']);
    self::assertTrue($this->viewable($file));

    $this->setUpCurrentUser();
    self::assertTrue($file->access('download'));
    self::assertFalse($this->viewable($file));
  }

  /**
   * Tests that a private file that nothing references is viewable only by the user who uploaded the file.
   */
  public function testPrivateFile(): void {
    $uploader = $this->setUpCurrentUser();
    $file = $this->file('private://brochure.pdf');
    $file->setOwner($uploader)->save();
    self::assertTrue($this->viewable($file));

    $this->setUpCurrentUser([], ['access content']);
    self::assertFalse($this->viewable($file));
  }

  /**
   * Tests that a private file in a file field is viewable by the users who can view the entity with the field.
   */
  public function testPrivateFieldFile(): void {
    FieldStorageConfig::create(['entity_type' => 'entity_test', 'field_name' => 'field_attachment', 'type' => 'file', 'settings' => ['uri_scheme' => 'private']])->save();
    FieldConfig::create(['entity_type' => 'entity_test', 'bundle' => 'entity_test', 'field_name' => 'field_attachment', 'label' => 'Attachment'])->save();
    $file = $this->file('private://manual.pdf');
    EntityTest::create(['name' => 'Manual', 'field_attachment' => $file])->save();

    $this->setUpCurrentUser([], ['view test entity']);
    self::assertTrue($this->viewable($file));

    $this->setUpCurrentUser();
    self::assertFalse($this->viewable($file));
  }

  /**
   * Tests that a private upload to a webform submission is viewable by the users who can view the submission.
   */
  public function testWebformUpload(): void {
    $uploader = $this->setUpCurrentUser();
    $submission = $this->submit($this->createApplyWebform('private'), ['cv' => $this->upload('cv.pdf', 'private')->id()]);
    $cv = $submission->getElementData('cv');
    self::assertIsScalar($cv);
    $file = File::load($cv);
    self::assertInstanceOf(FileInterface::class, $file);
    self::assertSame('private://webform/apply/' . $submission->id() . '/cv.pdf', $file->getFileUri());
    self::assertSame($uploader->id(), $file->getOwnerId());

    $this->setUpCurrentUser([], ['view any webform submission']);
    self::assertFalse($file->access('view'));
    self::assertTrue($this->viewable($file));

    $this->setUpCurrentUser([], ['access content']);
    self::assertFalse($this->viewable($file));
  }

  /**
   * Tests that a private upload by an anonymous visitor is viewable by the users who can view the submission.
   */
  public function testWebformAnonymousUpload(): void {
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
    $submission = $this->submit($this->createApplyWebform('private'), ['cv' => $this->upload('cv.pdf', 'private')->id()]);
    $cv = $submission->getElementData('cv');
    self::assertIsScalar($cv);
    $file = File::load($cv);
    self::assertInstanceOf(FileInterface::class, $file);
    self::assertSame(0, (int) $file->getOwnerId());

    $this->setUpCurrentUser([], ['view any webform submission']);
    self::assertTrue($this->viewable($file));

    $this->setUpCurrentUser([], ['access content']);
    self::assertFalse($this->viewable($file));
  }

  /**
   * Tests that the edit form is only for a user who can view and update the entity.
   *
   * A file entity has no edit form.
   */
  public function testEditUrl(): void {
    $entity = EntityTest::create(['name' => 'Manual']);
    $entity->save();
    $node = Bridge\Node\DrupalEntityNode::fromEntity($entity);
    $entities = $this->container->get(GraphEntities::class);

    $this->setUpCurrentUser([], ['view test entity', 'administer entity_test content']);
    self::assertSame($entity->toUrl('edit-form')->toString(), $entities->editUrl($node)?->toString());
    self::assertNull($entities->editUrl(Bridge\Node\DrupalEntityNode::fromEntity($this->file('public://brochure.pdf'))));

    $this->setUpCurrentUser([], ['view test entity']);
    self::assertNull($entities->editUrl($node));
  }

  /**
   * Creates a permanent file entity, with the file on disk.
   */
  private function file(string $uri): FileInterface {
    file_put_contents($uri, \basename($uri));
    $file = File::create(['uri' => $uri, 'filename' => \basename($uri)]);
    $file->setPermanent();
    $file->save();

    return $file;
  }

  /**
   * Checks whether the current user can view the node of a file.
   *
   * The access results of the earlier user are cleared first.
   */
  private function viewable(FileInterface $file): bool {
    $this->container->get('entity_type.manager')->getAccessControlHandler('file')->resetCache();

    return $this->container->get(GraphEntities::class)->viewable(Bridge\Node\DrupalEntityNode::fromEntity($file));
  }

}
