<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Source\FileUsageSource;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Report\BrokenReference;
use Drupal\graph\Report\BrokenReferences;
use Drupal\graph\Settings\GraphSources;
use Drupal\Tests\auditfiles\Kernel\Report\FileUsageReportTestBase;
use Drupal\Tests\graph\Traits\WebformCreationTrait;
use Drupal\webform\WebformInterface;
use Drupal\webform\WebformSubmissionInterface;
use PHPUnit\Framework\Attributes;

/**
 * Tests that the reports count the files uploaded with webform submissions as used.
 *
 * An upload has usage that Webform records, and a reference from the submission (WebformListener).
 */
#[Attributes\CoversClass(Bridge\Source\EventListener\WebformListener::class)]
#[Attributes\CoversClass(Reports\UsedNotReferenced\UsedNotReferenced::class)]
#[Attributes\CoversClass(Reports\ReferencedNotUsed\ReferencedNotUsed::class)]
#[Attributes\CoversClass(Reports\ManagedNotUsed\ManagedNotUsed::class)]
#[Attributes\CoversClass(Reports\UsedNotManaged\UsedNotManaged::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class WebformSubmissionFilesTest extends FileUsageReportTestBase {

  use WebformCreationTrait;

  protected WebformInterface $webform;

  protected function setUp(): void {
    parent::setUp();
    $this->installWebform();
    $this->webform = $this->createApplyWebform();
    $this->createSiteGraph();
  }

  /**
   * Tests that the files of a submission are neither stale usage, untracked, nor unused.
   *
   * The files are in a managed file element of one file, of several files, and in a composite element.
   */
  public function testUsed(): void {
    $submission = $this->submit($this->webform, [
      'cv' => $this->upload('cv.pdf')->id(),
      'photos' => [$this->upload('front.jpg')->id(), $this->upload('side.jpg')->id()],
      'referees' => [['name' => 'Alan', 'letter' => $this->upload('letter.pdf')->id()]],
    ]);
    self::assertCount(4, $this->uploads($submission));
    $this->buildSite();

    self::assertSame([], $this->staleUsage());
    self::assertSame([], $this->untracked());
    self::assertSame([], $this->unused());
  }

  /**
   * Tests that the files of a submission by an anonymous visitor are neither stale usage, untracked, nor unused.
   */
  public function testAnonymous(): void {
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
    $submission = $this->submit($this->webform, [
      'cv' => $this->upload('cv.pdf')->id(),
      'photos' => [$this->upload('portrait.jpg')->id()],
    ]);
    self::assertSame(0, (int) $submission->getOwnerId());
    self::assertCount(2, $this->uploads($submission));
    $this->buildSite();

    self::assertSame([], $this->staleUsage());
    self::assertSame([], $this->untracked());
    self::assertSame([], $this->unused());
  }

  /**
   * Tests that without the `webform` feature, the files of a submission are stale usage.
   *
   * Regression test: before WebformListener, no reference led to an uploaded file.
   */
  public function testFeatureDisabled(): void {
    // Each graph that enables a feature adds the feature to the site dispatcher, so the feature is disabled in the
    // audited graph too.
    $graph = Graph::load('site');
    self::assertInstanceOf(Graph::class, $graph);
    $graph->setListeners(\array_values(\array_diff(Bridge\DependencyInjection\EntityGraphListenersPass::enabledByDefault(), [Bridge\Source\EventListener\WebformListener::ID])))->save();
    $this->disableFeatures([Bridge\Source\EventListener\WebformListener::ID]);
    $submission = $this->submit($this->webform, ['cv' => $this->upload('cv.pdf')->id()]);
    $this->buildSite();

    self::assertSame(\array_map(static fn (FileInterface $file): string => (string) $file->getFileUri(), $this->uploads($submission)), $this->staleUsage());
  }

  /**
   * Tests that a submission file without usage is untracked, and used by the submission.
   */
  public function testUntracked(): void {
    $submission = $this->submit($this->webform, ['cv' => $this->upload('cv.pdf')->id()]);
    [$cv] = $this->uploads($submission);
    $this->container->get('database')->delete('file_usage')->condition('fid', $cv->id())->execute();
    $this->buildSite();
    $this->setUpCurrentUser([], ['view any webform submission']);

    $entries = $this->untrackedReport()->entries()->entries();
    self::assertCount(1, $entries);
    self::assertSame($cv->getFileUri(), $entries[0]->uri);
    self::assertSame(['Apply: Submission #1'], \array_map(static fn (Reports\Referrer $referrer): string => $referrer->label, $entries[0]->usedBy));
    self::assertSame([], $this->staleUsage());
    self::assertSame([$cv->getFileUri()], $this->unused());

    // The submission is not listed when the user cannot view the submission.
    $this->setUpCurrentUser([], []);
    self::assertSame([], $this->untrackedReport()->entries()->entries()[0]->usedBy);
  }

  /**
   * Tests that a deleted submission file is a broken reference of the submission, and not dangling usage.
   *
   * Deleting a file entity deletes the usage of the file. The submission keeps the file id.
   */
  public function testDeletedFile(): void {
    $submission = $this->submit($this->webform, ['cv' => $this->upload('cv.pdf')->id()]);
    [$cv] = $this->uploads($submission);
    $fileId = (string) $cv->id();
    $cv->delete();
    $this->buildSite();
    $this->setUpCurrentUser([], ['view any webform submission']);

    $report = new Reports\UsedNotManaged\UsedNotManaged($this->fileNodes(), $this->graphs());
    self::assertSame([], $report->entries()->entries());
    self::assertSame([], $this->staleUsage());
    self::assertSame([], $this->untracked());

    $broken = (new BrokenReferences($this->graph, $this->container->get(GraphEntities::class), $this->container->get('router.route_provider')))->of('file');
    self::assertSame([['file', $fileId, 'Apply: Submission #1', Bridge\Source\Edge\Relation::REFERENCE, 'cv']], \array_map(
      static fn (BrokenReference $reference): array => [$reference->entityTypeId, $reference->missing, $reference->referrer, $reference->relation, $reference->field],
      $broken,
    ));
  }

  /**
   * Builds the audited graph of the files, the users and the submissions, with the file usage source.
   */
  private function buildSite(): void {
    $this->build(['file', 'user', 'webform_submission'], [...GraphSources::OWN, FileUsageSource::class]);
  }

  /**
   * Loads the files of a submission, as moved into the webform folder.
   *
   * @return list<\Drupal\file\FileInterface>
   *   The files with usage by the submission, in file id order.
   */
  private function uploads(WebformSubmissionInterface $submission): array {
    $fileIds = $this->container->get('database')->select('file_usage', 'u')
      ->fields('u', ['fid'])
      ->condition('u.type', 'webform_submission')
      ->condition('u.id', (string) $submission->id())
      ->orderBy('u.fid')
      ->execute()
      ?->fetchCol() ?? [];

    return \array_values(File::loadMultiple($fileIds));
  }

  /**
   * @return list<string>
   *   The uris that Stale usage lists.
   */
  private function staleUsage(): array {
    $report = new Reports\UsedNotReferenced\UsedNotReferenced($this->fileNodes(), $this->graphs(), $this->container->get(Reports\EntityPages::class));

    return \array_map(static fn (Reports\UsedNotReferenced\UsedNotReferencedFile $file): string => $file->uri, $report->entries()->entries());
  }

  private function untrackedReport(): Reports\ReferencedNotUsed\ReferencedNotUsed {
    return new Reports\ReferencedNotUsed\ReferencedNotUsed($this->fileNodes(), $this->graphs(), $this->fileReferrers(), $this->container->get(Reports\EntityPages::class));
  }

  /**
   * @return list<string>
   *   The uris that Untracked files lists.
   */
  private function untracked(): array {
    return \array_map(static fn (Reports\ReferencedNotUsed\ReferencedNotUsedFile $file): string => $file->uri, $this->untrackedReport()->entries()->entries());
  }

  /**
   * @return list<string>
   *   The uris that Unused files lists.
   */
  private function unused(): array {
    $report = new Reports\ManagedNotUsed\ManagedNotUsed($this->fileNodes(), $this->graphs(), $this->container->get(Reports\EntityPages::class));

    return \array_map(static fn (Reports\ManagedNotUsed\ManagedNotUsedFile $file): string => $file->uri, $report->entries()->entries());
  }

}
