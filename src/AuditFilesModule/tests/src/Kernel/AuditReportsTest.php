<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel;

use Drupal\auditfiles\AuditReport;
use Drupal\auditfiles\Controller\FileAuditDiagramController;
use Drupal\auditfiles\DependencyInjection\AuditReportsPass;
use Drupal\auditfiles\EnabledReports;
use Drupal\auditfiles\EventSubscriber\AuditedGraphSubscriber;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\Form\AuditfilesSettingsForm;
use Drupal\auditfiles\Hook\AuditfilesRequirements;
use Drupal\auditfiles\Hook\AuditReportLinks;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Routing\AuditReportRoutes;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormState;
use Drupal\Core\Menu\MenuLinkInterface;

use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\SchemaCheckTestTrait;
use PHPUnit\Framework\Attributes;
use Symfony\Component\HttpFoundation\Request;

/**
 * Tests enabling and disabling the reports.
 *
 * The `reports` setting of auditfiles.settings has each report as enabled, disabled, or NULL for the default, which is
 * enabled. A disabled report has no service, route, export route, menu link, status report entry or diagram data.
 */
#[Attributes\CoversClass(AuditReport::class)]
#[Attributes\CoversClass(EnabledReports::class)]
#[Attributes\CoversClass(AuditReportsPass::class)]
#[Attributes\CoversClass(AuditReportRoutes::class)]
#[Attributes\CoversClass(AuditReportLinks::class)]
#[Attributes\CoversClass(AuditedGraphSubscriber::class)]
#[Attributes\CoversClass(AuditfilesSettingsForm::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class AuditReportsTest extends KernelTestBase {

  use SchemaCheckTestTrait;

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'pinto',
    'graph',
    'auditfiles',
  ];

  public function register(ContainerBuilder $container): void {
    parent::register($container);
    // GraphServiceProvider::process() reads this parameter later. The default connection is the Drupal database.
    $container->setParameter('graph.default', 'drupal');
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installConfig(['system', 'file', 'graph', 'auditfiles']);
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Tests that every report is enabled as installed.
   *
   * As installed, every report is NULL, which is the default and valid for the schema. So every report is enabled.
   */
  public function testInstalled(): void {
    $chosen = $this->config('auditfiles.settings')->get('reports');
    self::assertIsArray($chosen);
    self::assertSame(\array_fill_keys(\array_column(AuditReport::cases(), 'value'), NULL), $chosen);
    $this->assertConfigSchemaByName('auditfiles.settings');
    // As installed, the reports count the current and future revision states.
    self::assertSame(['current', 'future'], $this->config('auditfiles.settings')->get('revisions'));

    self::assertSame(AuditReport::cases(), $this->container->get(EnabledReports::class)->all());
    foreach (AuditReport::cases() as $report) {
      self::assertTrue($this->present($report), $report->value);
    }
  }

  /**
   * Tests reading the enabled reports from the settings.
   *
   * NULL is the default, which is enabled. TRUE and FALSE choose.
   */
  public function testEnabledBySettings(): void {
    $every = \array_column(AuditReport::cases(), 'value');
    self::assertSame($every, AuditReport::enabledBySettings(FALSE));
    self::assertSame($every, AuditReport::enabledBySettings(['reports' => []]));
    self::assertSame($every, AuditReport::enabledBySettings(['reports' => ['orphaned-files' => NULL, 'disk-files' => TRUE]]));
    self::assertSame(\array_values(\array_diff($every, ['orphaned-files', 'disk-files'])), AuditReport::enabledBySettings(['reports' => ['orphaned-files' => FALSE, 'disk-files' => FALSE]]));
  }

  /**
   * Tests disabling reports.
   *
   * Disabling a report in the config, however the config is saved, removes the services, route, export route and menu
   * link of the report. The status report and the diagram skip the report. Enabling the report again adds each back.
   */
  public function testDisabled(): void {
    $disabled = [AuditReport::OrphanedFiles, AuditReport::MissingMedia, AuditReport::DiskFiles];
    $config = $this->config('auditfiles.settings');
    foreach ($disabled as $report) {
      $config->set('reports.' . $report->value, FALSE);
    }
    $config->save();

    foreach (AuditReport::cases() as $report) {
      self::assertSame(!\in_array($report, $disabled, TRUE), $this->present($report), $report->value);
    }
    self::assertFalse($this->container->has(Reports\OrphanedFiles\OrphanedFiles::class));
    self::assertFalse($this->container->has(Reports\MissingMedia\MissingMedia::class));
    self::assertFalse($this->container->has('auditfiles.broken_references'));

    // The status report and the diagram have only the enabled checks.
    $hook = $this->container->get(AuditfilesRequirements::class);
    self::assertInstanceOf(AuditfilesRequirements::class, $hook);
    $requirements = $hook->runtime();
    self::assertArrayNotHasKey('auditfiles_orphaned_files', $requirements);
    self::assertArrayNotHasKey('auditfiles_missing_media', $requirements);
    self::assertArrayHasKey('auditfiles_unused_files', $requirements);
    $diagram = \json_decode((string) $this->container->get('class_resolver')->getInstanceFromDefinition(FileAuditDiagramController::class)(new Request())->getContent(), TRUE, flags: \JSON_THROW_ON_ERROR);
    self::assertIsArray($diagram);
    self::assertIsArray($diagram['reports']);
    self::assertSame(\array_column(\array_filter(AuditReport::cases(), static fn(AuditReport $report): bool => $report->isCheck() && !\in_array($report, $disabled, TRUE)), 'value'), \array_keys($diagram['reports']));

    $this->config('auditfiles.settings')->set('reports.orphaned-files', NULL)->save();
    self::assertTrue($this->present(AuditReport::OrphanedFiles));
    self::assertFalse($this->present(AuditReport::DiskFiles));
  }

  /**
   * Tests the order of the File audit menu.
   *
   * The listings are below the checks.
   */
  public function testMenuOrder(): void {
    foreach (AuditReport::cases() as $report) {
      $link = $this->container->get('plugin.manager.menu.link')->createInstance($report->route());
      self::assertInstanceOf(MenuLinkInterface::class, $link);
      self::assertSame('auditfiles.file_audit', $link->getParent(), $report->value);
      self::assertEquals($report->isCheck() ? 0 : 1, $link->getWeight(), $report->value);
    }
  }

  /**
   * Tests the report checkboxes of the settings form.
   *
   * The settings page has a checkbox for each report, with the report description. The checkbox shows the default
   * when the report is NULL in the settings. Saving the page saves each report as enabled or disabled.
   */
  public function testSettingsForm(): void {
    $form = $this->container->get('form_builder')->getForm(AuditfilesSettingsForm::class);
    foreach (AuditReport::cases() as $report) {
      $element = $form['reports'][$report->value];
      self::assertSame('checkbox', $element['#type']);
      self::assertSame($report->enabledByDefault(), $element['#default_value']);
      self::assertSame((string) $report->description(), (string) $element['#description']);
    }

    $form_state = (new FormState())->setValues([
      'graph' => 'auditfiles',
      'status-report' => 1,
      // An unchecked checkbox, submitted programmatically, is NULL.
      'reports' => \array_replace(\array_fill_keys(\array_column(AuditReport::cases(), 'value'), 1), ['unused-files' => NULL]),
    ]);
    $this->container->get('form_builder')->submitForm(AuditfilesSettingsForm::class, $form_state);
    self::assertSame([], $form_state->getErrors());

    $chosen = $this->config('auditfiles.settings')->get('reports');
    self::assertIsArray($chosen);
    self::assertSame(\array_replace(\array_fill_keys(\array_column(AuditReport::cases(), 'value'), TRUE), ['unused-files' => FALSE]), $chosen);
    $this->assertConfigSchemaByName('auditfiles.settings');
    self::assertFalse($this->present(AuditReport::UnusedFiles));
    self::assertTrue($this->present(AuditReport::MediaFiles));
  }

  /**
   * Tests the revision states of the settings form.
   *
   * The settings page has a checkbox for each state: Past, Current and Future. Current is always counted, so the
   * checkbox of Current is disabled. Saving the page saves the checked states, and Current.
   */
  public function testRevisionsForm(): void {
    $form = $this->container->get('form_builder')->getForm(AuditfilesSettingsForm::class);
    $revisions = $form['revisions'];
    self::assertSame('checkboxes', $revisions['#type']);
    self::assertSame(['past' => 'Past', 'current' => 'Current', 'future' => 'Future'], \array_map(\strval(...), $revisions['#options']));
    self::assertSame(['current', 'future'], $revisions['#default_value']);
    self::assertTrue($revisions['current']['#disabled']);
    self::assertFalse($revisions['past']['#disabled']);
    self::assertSame('A revision that the site does not show yet, such as a draft, or content that was never published.', (string) $revisions['future']['#description']);
    self::assertContains('auditfiles/settings', $revisions['#attached']['library']);
    self::assertNotNull($this->container->get('library.discovery')->getLibraryByName('auditfiles', 'settings'));

    $submit = function (array $checked): mixed {
      $form_state = (new FormState())->setValues([
        'graph' => 'auditfiles',
        'status-report' => 1,
        'revisions' => $checked,
        'reports' => \array_fill_keys(\array_column(AuditReport::cases(), 'value'), 1),
      ]);
      $this->container->get('form_builder')->submitForm(AuditfilesSettingsForm::class, $form_state);
      self::assertSame([], $form_state->getErrors());
      $this->assertConfigSchemaByName('auditfiles.settings');

      return $this->config('auditfiles.settings')->get('revisions');
    };
    // An unchecked checkbox, submitted programmatically, is NULL. The disabled checkbox of Current is not submitted.
    self::assertSame(['past', 'current'], $submit(['past' => 'past', 'future' => NULL]));
    self::assertSame(['current'], $submit(['past' => NULL, 'future' => NULL]));
    self::assertSame(['past', 'current', 'future'], $submit(['past' => 'past', 'current' => 'current', 'future' => 'future']));
  }

  /**
   * Checks whether a report has a service, a route, an export route and a menu link.
   *
   * A report has all of these or none.
   *
   * @phpstan-impure
   */
  private function present(AuditReport $report): bool {
    $registered = $this->container->has($report->service());
    $routed = $this->container->get('router.route_provider')->getRoutesByNames([$report->route()]) !== [];
    $linked = $this->container->get('plugin.manager.menu.link')->hasDefinition($report->route());
    self::assertSame($registered, $routed, $report->value . ': routed');
    self::assertSame($registered, $linked, $report->value . ': linked');
    // The export route exists only when the library of a format is installed.
    if (\in_array(Export\ReportExporter::class, $this->container->getServiceIds(), TRUE)) {
      $exported = $this->container->get('router.route_provider')->getRoutesByNames([$report->route() . Export\ExportRoutes::ROUTE_SUFFIX]) !== [];
      self::assertSame($registered, $exported, $report->value . ': exported');
    }
    self::assertSame($registered, $this->container->get(EnabledReports::class)->has($report), $report->value . ': enabled');

    return $registered;
  }

}
