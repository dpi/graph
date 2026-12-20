<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Kernel\Ui;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Props;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Ui\Controller\GraphController;
use Drupal\graph\Ui\GraphTabAccess;
use Drupal\graph\Ui\ParamConverter\GraphNodeConverter;
use Drupal\graph\Ui\Redirect\EntityGraphNodeRedirect;
use Drupal\graph\Ui\Routing\GraphRoutes;
use Drupal\graph\Ui\Tab\GraphTabBuilder;
use Drupal\graph\Ui\Tab\UsageTable;
use Drupal\Tests\graph\Traits\WebformCreationTrait;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use function Safe\mkdir;

/**
 * Tests what the Graph tab of a webform lists: the submissions, and the files uploaded with the submissions.
 */
#[CoversClass(GraphController::class)]
#[CoversClass(GraphTabBuilder::class)]
#[CoversClass(UsageTable::class)]
#[CoversClass(GraphEntities::class)]
#[CoversClass(GraphTabAccess::class)]
#[CoversClass(Bridge\Source\EventListener\WebformListener::class)]
#[Group('graph')]
#[RunTestsInSeparateProcesses]
final class GraphTabWebformTest extends GraphTabTestBase {

  use WebformCreationTrait;

  protected WebformInterface $webform;

  protected WebformSubmissionInterface $ada;

  protected WebformSubmissionInterface $grace;

  protected function setUp(): void {
    parent::setUp();
    // The uploads are in the private file system, the same as on a site.
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');
    mkdir($this->siteDirectory . '/private', 0775, TRUE);
    // Enabling the module rebuilds the container, with the private file system of the setting.
    $this->installWebform();
    $this->webform = $this->createApplyWebform('private');
    // The current user of GraphTabTestBase uploads the files, and is the owner of the files. Each test views the tab as
    // another user, who views a file only through the submission.
    $this->ada = $this->submit($this->webform, ['name' => 'Ada', 'cv' => $this->upload('ada-cv.pdf', 'private')->id()]);
    $this->grace = $this->submit($this->webform, [
      'name' => 'Grace',
      'photos' => [$this->upload('grace.jpg', 'private')->id()],
      'referees' => [['name' => 'Alan', 'letter' => $this->upload('alan-letter.pdf', 'private')->id()]],
    ]);
    $this->build(['file', 'user', 'webform_submission']);
    // Enabling a module rebuilt the container, without the graph that GraphTabTestBase::setUp() set on the container.
    $this->container->set(Bridge\Usage\UsageResolver::class, new Bridge\Usage\UsageResolver($this->graph));
    $this->container->set(GraphStoreInterface::class, $this->graph);
    $this->container->set(GraphNodeConverter::class, new GraphNodeConverter(fn () => $this->graph, [new EntityGraphNodeRedirect($this->container->get('router.route_provider'), $this->container->get('entity_type.manager'))], $this->container->get('request_stack'), 'drupal'));
    $this->setUpCurrentUser([], ['access content', 'view entity graph', 'view any webform submission']);
  }

  /**
   * Tests that Uses of a webform lists the submissions, then the uploaded files, with full reach.
   */
  public function testUses(): void {
    self::assertSame([
      ['Apply: Submission #1', 'Apply (Webform submission)', 'webform_id'],
      ['Apply: Submission #2', 'Apply (Webform submission)', 'webform_id'],
      [$this->fileLabel($this->ada, 'cv'), 'File (File)', 'webform_id › Apply: Submission #1 (Apply) › cv'],
      [$this->fileLabel($this->grace, 'photos'), 'File (File)', 'webform_id › Apply: Submission #2 (Apply) › photos'],
      [$this->fileLabel($this->grace, 'referees'), 'File (File)', 'webform_id › Apply: Submission #2 (Apply) › referees'],
    ], $this->usesWithoutDisk());
  }

  /**
   * Tests the links to the Graph tab of a submission, which need the webform as a route parameter.
   *
   * Regression test: the Graph operation and the redirect gave only the submission id.
   */
  public function testSubmissionGraphLinks(): void {
    $this->container->get('router.builder')->rebuild();
    $expected = '/admin/structure/webform/manage/apply/submission/' . $this->ada->id() . '/graph';

    $html = $this->html($this->section($this->webform, 'uses')());
    self::assertStringContainsString('href="' . $expected . '"', $html);

    $redirect = new EntityGraphNodeRedirect($this->container->get('router.route_provider'), $this->container->get('entity_type.manager'));
    self::assertSame($expected, $redirect->redirect(Bridge\Node\DrupalEntityNode::fromEntity($this->ada))?->toString());
    // The node of a deleted submission keeps the graph page of the node.
    $node = Bridge\Node\DrupalEntityNode::fromStored(Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('webform_submission', '999')), Props\NodeProps::of());
    self::assertNull($redirect->redirect($node));
  }

  /**
   * Tests that the Graph tab of a private upload is open to the users who can view the submission.
   */
  public function testFileGraphTab(): void {
    $this->container->get('router.builder')->rebuild();
    $file = $this->file($this->ada, 'cv');
    $url = GraphRoutes::entityUrl($file);
    self::assertSame('/file/' . $file->id() . '/graph', $url->toString());
    self::assertFalse($file->access('view'));
    self::assertTrue($url->access());

    $this->setUpCurrentUser([], ['access content', 'view entity graph']);
    $this->container->get('entity_type.manager')->getAccessControlHandler('file')->resetCache();
    self::assertFalse($url->access());
  }

  /**
   * Tests that direct uses list the submissions, and not the files of the submissions.
   */
  public function testDirectUses(): void {
    $this->setPreset(['uses-reach' => 'direct']);

    self::assertSame([
      ['Apply: Submission #1', 'Apply (Webform submission)', 'webform_id'],
      ['Apply: Submission #2', 'Apply (Webform submission)', 'webform_id'],
    ], $this->rows($this->webform, 'uses'));
  }

  /**
   * Tests that Used by of an uploaded file lists the submission.
   *
   * Direct reach lists the submission that references the file. Full reach lists only the anchors, so the submission is
   * listed with full reach when the submissions are anchors.
   */
  public function testFileUsedBy(): void {
    $file = $this->file($this->ada, 'cv');

    $this->setPreset(['used-by-reach' => 'direct']);
    self::assertSame([['Apply: Submission #1', 'Apply (Webform submission)', 'cv']], $this->rows($file, 'used_by'));

    $this->setPreset(['used-by-reach' => 'full']);
    self::assertSame([], $this->rows($file, 'used_by'));

    $this->setPreset(['used-by-anchors' => [['type' => 'webform_submission']]]);
    self::assertSame([['Apply: Submission #1', 'Apply (Webform submission)', 'cv']], $this->rows($file, 'used_by'));
  }

  /**
   * Tests that the submissions and uploads that the user cannot view are counted, not listed.
   *
   * The uploads are private files of another user, so the uploads are listed with the submissions.
   */
  public function testNoAccess(): void {
    $this->setUpCurrentUser([], ['access content', 'view entity graph']);

    self::assertSame([], $this->usesWithoutDisk());
    // The two submissions, the three uploads, and the user who made the submissions (OwnerListener).
    $section = $this->section($this->webform, 'uses');
    self::assertSame(6, $section->unlisted);
    self::assertStringContainsString('6 more are not listed', $this->html($section()));

    // Viewing the submissions of the webform is enough.
    $this->webform->setAccessRules(['view_any' => ['roles' => [], 'users' => [], 'permissions' => ['access content']]] + $this->webform->getAccessRules())->save();
    // The loaded submissions, and the access results, are of the webform before the change.
    $entityTypeManager = $this->container->get('entity_type.manager');
    $entityTypeManager->getStorage('webform_submission')->resetCache();
    $entityTypeManager->getAccessControlHandler('webform_submission')->resetCache();
    $entityTypeManager->getAccessControlHandler('file')->resetCache();
    self::assertSame([
      ['Apply: Submission #1', 'Apply (Webform submission)', 'webform_id'],
      ['Apply: Submission #2', 'Apply (Webform submission)', 'webform_id'],
      [$this->fileLabel($this->ada, 'cv'), 'File (File)', 'webform_id › Apply: Submission #1 (Apply) › cv'],
      [$this->fileLabel($this->grace, 'photos'), 'File (File)', 'webform_id › Apply: Submission #2 (Apply) › photos'],
      [$this->fileLabel($this->grace, 'referees'), 'File (File)', 'webform_id › Apply: Submission #2 (Apply) › referees'],
    ], $this->usesWithoutDisk());
    // The user who made the submissions.
    self::assertSame(1, $this->section($this->webform, 'uses')->unlisted);
  }

  /**
   * Loads the file of an element of a submission.
   *
   * A composite element has the file in the `letter` of the first item.
   */
  private function file(WebformSubmissionInterface $submission, string $key): FileInterface {
    $value = $submission->getElementData($key);
    $fileId = match ($key) {
      'referees' => \is_array($value) && \is_array($value[0] ?? NULL) ? $value[0]['letter'] ?? NULL : NULL,
      'photos' => \is_array($value) ? $value[0] ?? NULL : NULL,
      default => $value,
    };
    self::assertTrue(\is_int($fileId) || \is_string($fileId));
    $file = File::load($fileId);
    self::assertInstanceOf(FileInterface::class, $file);

    return $file;
  }

  private function fileLabel(WebformSubmissionInterface $submission, string $key): string {
    return (string) $this->file($submission, $key)->label();
  }

  /**
   * Gets the rows of Uses of the webform, without the files on disk.
   *
   * @return list<list<string>>
   *   The table rows, as text.
   */
  private function usesWithoutDisk(): array {
    return \array_values(\array_filter($this->rows($this->webform, 'uses'), static fn (array $row): bool => !\str_contains($row[1], 'File on disk')));
  }

}
