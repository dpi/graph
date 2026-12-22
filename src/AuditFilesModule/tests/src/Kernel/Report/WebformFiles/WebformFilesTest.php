<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\WebformFiles;

use Drupal\auditfiles\Export;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\WebformFiles\Pinto as WebformFilesPinto;
use Drupal\auditfiles\Source\FileUsageSource;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\graph\Settings\GraphSources;
use Drupal\Tests\auditfiles\Kernel\Report\FileUsageReportTestBase;
use Drupal\Tests\auditfiles\Traits\ExportTableTrait;
use Drupal\Tests\graph\Traits\WebformCreationTrait;
use Drupal\webform\WebformInterface;
use PHPUnit\Framework\Attributes;

/**
 * Tests the Webform files report, from a graph of the site.
 */
#[Attributes\CoversClass(Reports\WebformFiles\Controller\WebformFilesController::class)]
#[Attributes\CoversClass(Reports\WebformFiles\WebformFiles::class)]
#[Attributes\CoversClass(WebformFilesPinto\WebformFilesReport::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class WebformFilesTest extends FileUsageReportTestBase {

  use ExportTableTrait;
  use WebformCreationTrait;

  protected WebformInterface $webform;

  protected function setUp(): void {
    parent::setUp();
    $this->installWebform();
    $this->webform = $this->createApplyWebform();
    $this->createSiteGraph();
    // The first user is uid 1, which bypasses access.
    $this->createUser();
  }

  /**
   * Tests that the report lists each upload with the webform, the submission, the owner and the element.
   *
   * The uploads of a logged in user and of a visitor are listed, in `uri` order. A file no submission uses is not
   * listed. Only graph administrators can view the report.
   */
  public function testWebformFiles(): void {
    $this->setUpCurrentUser(['name' => 'ada']);
    $this->submit($this->webform, [
      'cv' => $this->upload('cv.pdf')->id(),
      'photos' => [$this->upload('front.jpg')->id()],
    ]);
    $this->container->get('current_user')->setAccount(new AnonymousUserSession());
    $this->submit($this->webform, [
      'referees' => [['name' => 'Alan', 'letter' => $this->upload('letter.pdf')->id()]],
    ]);
    $this->file('stray.pdf');
    $this->buildSite();
    $this->setUpCurrentUser([], ['view any webform submission', 'access user profiles']);

    $controller = $this->controller();
    $page = $controller();
    $html = (string) $this->container->get('renderer')->renderInIsolation($page);
    self::assertStringContainsString('<p>Files uploaded with webform submissions', $html);
    self::assertStringNotContainsString('stray.pdf', $html);
    self::assertSame(0, $page['report']['#cache']['max-age'] ?? $page['#cache']['max-age'] ?? NULL);
    self::assertSame([
      ['cv.pdf', 'public://webform/apply/1/cv.pdf', 'Apply', 'Apply: Submission #1', 'ada', 'CV'],
      ['front.jpg', 'public://webform/apply/1/front.jpg', 'Apply', 'Apply: Submission #1', 'ada', 'Photos'],
      ['letter.pdf', 'public://webform/apply/2/letter.pdf', 'Apply', 'Apply: Submission #2', 'Anonymous', 'Referees'],
    ], $this->rows($controller->report()->table));

    self::assertSame([
      ['File ID', 'File', 'URI', 'Webform', 'Submission', 'Submitted by', 'Element'],
      ['1', 'cv.pdf', 'public://webform/apply/1/cv.pdf', 'Apply', 'Apply: Submission #1', 'ada', 'CV'],
      ['2', 'front.jpg', 'public://webform/apply/1/front.jpg', 'Apply', 'Apply: Submission #1', 'ada', 'Photos'],
      ['3', 'letter.pdf', 'public://webform/apply/2/letter.pdf', 'Apply', 'Apply: Submission #2', 'Anonymous', 'Referees'],
    ], self::exported($controller->filtered()->export()));

    // The export links the owner to the account page, and a visitor has no link.
    $owners = \array_column(\iterator_to_array($controller->filtered()->export()->cells(), FALSE), 5);
    self::assertInstanceOf(Export\ExportLink::class, $owners[0]);
    self::assertStringContainsString('/user/', $owners[0]->href());
    self::assertSame('Anonymous', $owners[2]);

    // The filter matches the `uri`.
    self::assertSame(1, $controller->filtered()->entries(new Reports\ReportQuery(search: 'letter'))->total());

    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.webform_files')->getRequirement('_permission'));
  }

  /**
   * Tests that the submissions and the owners the user cannot view are listed by id.
   */
  public function testNoAccess(): void {
    $owner = $this->setUpCurrentUser(['name' => 'ada']);
    $this->submit($this->webform, ['cv' => $this->upload('cv.pdf')->id()]);
    $this->buildSite();
    $this->setUpCurrentUser();

    self::assertSame([
      ['cv.pdf', 'public://webform/apply/1/cv.pdf', 'Apply', 'Submission 1', 'User ' . $owner->id(), 'CV'],
    ], $this->rows($this->controller()->report()->table));
  }

  /**
   * Tests that a submission deleted after the graph was built is listed by id, with the element key.
   */
  public function testDeletedSubmission(): void {
    $submission = $this->submit($this->webform, ['cv' => $this->upload('cv.pdf')->id()]);
    $this->buildSite();
    $submission->delete();
    $this->setUpCurrentUser([], ['view any webform submission']);

    self::assertSame([
      ['cv.pdf', 'public://webform/apply/1/cv.pdf', '', 'Submission 1', '', 'cv'],
    ], $this->rows($this->controller()->report()->table));
  }

  /**
   * Builds the audited graph of the files, the users and the submissions.
   */
  private function buildSite(): void {
    $this->build(['file', 'user', 'webform_submission'], [...GraphSources::OWN, FileUsageSource::class]);
  }

  private function controller(): Reports\WebformFiles\Controller\WebformFilesController {
    $report = new Reports\WebformFiles\WebformFiles($this->fileNodes(), $this->graph, $this->container->get('entity_type.manager'), $this->container->get('module_handler'), $this->container->get(Reports\EntityPages::class));

    return new Reports\WebformFiles\Controller\WebformFilesController($report, $this->reportTable());
  }

}
