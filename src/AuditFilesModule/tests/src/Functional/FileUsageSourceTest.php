<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Functional;

use Doctrine\DBAL\DriverManager;
use Dpi\Graph\Adapter\Bridge\Doctrine;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Node;
use Dpi\Graph\Source;
use Drupal\auditfiles\Source\FileUsageSource;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\graph\Entity\Graph;
use Drupal\graph\Settings\GraphSources;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes;
use function Safe\file_put_contents;

/**
 * Tests the file usage source on the graph form, and the file usage report pages.
 *
 * A graph administrator adds the source to the site graph and removes the source again. The reports follow.
 *
 * FileUsageTest, a kernel test, tests what the reports list. The site graph is a SQLite file ($settings['graph']) in
 * the site directory of the test, the same as in GraphTabTest.
 */
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class FileUsageSourceTest extends BrowserTestBase {

  private const GRAPH = '/admin/config/graph/graphs/site';

  private const SETTINGS = '/admin/config/media/file-audit';

  private const UNUSED_FILES = '/admin/reports/file-audit/unused-files';

  private const DANGLING_USAGE = '/admin/reports/file-audit/dangling-usage';

  protected static $modules = ['block', 'file', 'graph', 'auditfiles'];

  protected $defaultTheme = 'stark';

  protected function prepareSettings(): void {
    parent::prepareSettings();
    $this->writeSettings([
      'settings' => [
        'graph' => (object) [
          'value' => ['connections' => ['test' => 'sqlite:///' . $this->graphFile()], 'default' => 'test'],
          'required' => TRUE,
        ],
      ],
    ]);
  }

  /**
   * Tests adding the file usage source on the graph form.
   *
   * The site graph can have the source, but the graph module does not add the source on install. Until the source is
   * added, the reports say that the audited graph does not have the source. After the source is added and the graph
   * is rebuilt, the reports list the files.
   */
  public function testGraphForm(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer graph', 'administer auditfiles', 'access file audit reports', 'access site reports']));
    $assert = $this->assertSession();

    // The module installs a graph, which is the audited graph. The test audits the site graph instead.
    $this->drupalGet(self::SETTINGS);
    $assert->fieldValueEquals('graph', 'auditfiles');
    $this->submitForm(['graph' => 'site'], 'Save configuration');
    $assert->fieldValueEquals('graph', 'site');

    $this->drupalGet(self::GRAPH);
    $assert->statusCodeEquals(200);
    $assert->pageTextContains('Which files Drupal tracks usage of');
    $assert->checkboxNotChecked('sources[file-usage]');
    self::assertNotContains(FileUsageSource::NAME, Graph::load('site')?->sources() ?? []);
    foreach ([self::UNUSED_FILES, self::DANGLING_USAGE] as $report) {
      $this->drupalGet($report);
      $assert->statusCodeEquals(200);
      $assert->pageTextContains('The audited graph does not have the file usage source');
      $assert->linkByHrefExists(self::GRAPH);
    }

    $this->drupalGet(self::GRAPH);
    $this->submitForm(['sources[file-usage]' => TRUE], 'Save');
    $assert->pageTextContains('Saved the Site graph.');
    self::assertContains(FileUsageSource::NAME, Graph::load('site')?->sources() ?? []);

    $used = $this->file('brochure.pdf');
    $this->file('stray.pdf');
    \Drupal::service('file.usage')->add($used, 'file', 'user', '1');
    $this->buildGraph();

    $this->drupalGet(self::UNUSED_FILES);
    $assert->pageTextNotContains('does not have the file usage source');
    $assert->elementTextContains('css', 'table', 'stray.pdf');
    $assert->elementTextNotContains('css', 'table', 'brochure.pdf');
    $this->drupalGet(self::DANGLING_USAGE);
    $assert->pageTextContains('Every file Drupal records usage of has a file entity.');

    // In the File audit diagram data, a report with findings is failing and counts the findings. The finding is one
    // file entity without usage. A report without findings is ok.
    [$reports, $counts] = $this->diagram();
    self::assertSame(['state' => 'failing', 'findings' => 1, 'record' => 'file-entity'], $reports['unused-files'] ?? NULL);
    self::assertSame(['state' => 'ok', 'findings' => 0, 'record' => 'usage'], $reports['dangling-usage'] ?? NULL);
    // The count of each record: two file entities, one with usage.
    self::assertSame(2, $counts['file-entity'] ?? NULL);
    self::assertSame(1, $counts['usage'] ?? NULL);
  }

  /**
   * Tests that the reports and the settings each need a permission of their own.
   *
   * The reports are in the File audit menu, under Reports.
   */
  public function testAccess(): void {
    $reports = ['/admin/reports/file-audit', '/admin/reports/file-audit/diagram', self::UNUSED_FILES, self::DANGLING_USAGE];
    $this->drupalLogin($this->drupalCreateUser(['access site reports', 'administer graph']));
    foreach ([...$reports, self::SETTINGS] as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(403);
    }

    // Administering the file audit is not access to the reports.
    $this->drupalLogin($this->drupalCreateUser(['access site reports', 'administer auditfiles']));
    $this->drupalGet(self::SETTINGS);
    $this->assertSession()->statusCodeEquals(200);
    foreach ($reports as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(403);
    }

    // Access to the reports is not access to the settings. The File audit page has no Configure action.
    $this->drupalPlaceBlock('local_actions_block');
    $this->drupalLogin($this->drupalCreateUser(['access site reports', 'access file audit reports']));
    foreach (['/admin/reports/file-audit', '/admin/reports/file-audit/diagram'] as $path) {
      $this->drupalGet($path);
      $this->assertSession()->statusCodeEquals(200);
    }
    $this->drupalGet(self::SETTINGS);
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet('/admin/reports/file-audit');
    $this->assertSession()->linkNotExists('Configure');
    $this->assertSession()->linkNotExists('Edit graph');

    $this->drupalLogin($this->drupalCreateUser(['access site reports', 'access file audit reports', 'administer auditfiles', 'administer graph']));
    $this->drupalGet('/admin/reports');
    $this->assertSession()->linkExists('File audit');
    $this->clickLink('File audit');
    $this->assertSession()->addressEquals('/admin/reports/file-audit');
    $this->assertSession()->elementsCount('css', '.layout-column--half', 2);
    $this->assertSession()->elementTextContains('css', '.layout-column--half:first-child', 'Reports, from the graph');
    // The page actions link to the file audit settings and to the edit form of the audited graph.
    $this->assertSession()->elementAttributeContains('xpath', '//a[contains(@class, "button")][text() = "Configure"]', 'href', self::SETTINGS);
    $this->assertSession()->elementAttributeContains('xpath', '//a[contains(@class, "button")][text() = "Edit graph"]', 'href', '/admin/config/graph/graphs/auditfiles');
    // The diagram arrows link to the reports.
    $this->assertSession()->elementAttributeContains('xpath', '//a[contains(@class, "report")][title = "Unused files"]', 'href', self::UNUSED_FILES);
    // The disk and the file entities have a pair of arrows, one each way.
    foreach (['Orphaned files' => 'orphaned-files', 'Files not on disk' => 'files-not-on-disk'] as $title => $path) {
      $this->assertSession()->elementAttributeContains('xpath', \sprintf('//a[contains(@class, "report")][title = "%s"]', $title), 'href', '/admin/reports/file-audit/' . $path);
    }
    // The arrows of the self-hosted media reports. The media record is in the centre of the diagram.
    foreach (['Broken media' => 'broken-media', 'Unused media' => 'unused-media', 'Files outside media' => 'files-outside-media', 'Shared media files' => 'shared-media-files', 'Missing media' => 'missing-media'] as $title => $path) {
      $this->assertSession()->elementAttributeContains('xpath', \sprintf('//a[contains(@class, "report")][title = "%s"]', $title), 'href', '/admin/reports/file-audit/' . $path);
    }
    $this->assertSession()->elementTextContains('xpath', '//*[contains(@class, "record") and contains(@class, "media")]', 'self-hosted');
    // The disk, file entity and media badges link to the listings of every file on disk, every file entity and every
    // media item of a file.
    $this->assertSession()->elementAttributeContains('xpath', '//*[contains(@class, "record") and contains(@class, "disk")]//a[contains(@class, "badge")]', 'href', '/admin/reports/file-audit/files');
    $this->assertSession()->elementAttributeContains('xpath', '//*[contains(@class, "record") and contains(@class, "file-entity")]//a[contains(@class, "badge")]', 'href', '/admin/reports/file-audit/file-entities');
    $this->assertSession()->elementAttributeContains('xpath', '//*[contains(@class, "record") and contains(@class, "media")]//a[contains(@class, "badge")]', 'href', '/admin/reports/file-audit/media-files');
    // The diagram is the same for every request. Every arrow is pending and every count is a dash until the script
    // applies the diagram data.
    $this->assertSession()->elementTextEquals('xpath', '//*[contains(@class, "record") and contains(@class, "file-entity")]//*[contains(@class, "badge")]', '–');
    $this->assertSession()->elementExists('xpath', '//a[contains(@class, "pending")][title = "Unused files"]');
    $this->assertSession()->elementAttributeContains('css', '.auditfiles-diagram', 'data-url', '/admin/reports/file-audit/diagram');
    // The diagram script fetches the diagram data in the requests of the page.
    $this->assertSession()->elementAttributeContains('css', '.auditfiles-diagram', 'data-requests', '"count:disk"');
    // The diagram styles and script are files, for a strict Content Security Policy. The page has no style element or
    // attribute.
    $this->assertSession()->elementNotExists('xpath', '//*[contains(@class, "auditfiles-diagram")]//style | //*[contains(@class, "auditfiles-diagram")]/descendant-or-self::*[@style]');
    $this->assertSession()->responseContains('auditfiles-file-audit.css');
    $this->assertSession()->responseContains('auditfiles-file-audit.js');
    $this->assertSession()->linkExists('Unused files');
    $this->assertSession()->linkExists('Dangling usage');
    // The menu links are in two panels: Reports and Records.
    $panel = '//div[contains(@class, "panel")][h3 = "%s"]//a[normalize-space() = "%s"]';
    $this->assertSession()->elementExists('xpath', \sprintf($panel, 'Reports', 'Unused files'));
    $this->assertSession()->elementExists('xpath', \sprintf($panel, 'Reports', 'Shared media files'));
    $this->assertSession()->elementNotExists('xpath', \sprintf($panel, 'Reports', 'File entities'));
    $this->assertSession()->elementExists('xpath', \sprintf($panel, 'Records', 'File entities'));
    $this->assertSession()->elementExists('xpath', \sprintf($panel, 'Records', 'Files on disk'));
    $this->assertSession()->elementExists('xpath', \sprintf($panel, 'Records', 'Media files'));
    $this->assertSession()->elementNotExists('xpath', \sprintf($panel, 'Records', 'Unused files'));
    // Without a built graph, the record counts are unknown, and every report has nothing to check. The arrows are
    // yellow.
    [$reports, $counts] = $this->diagram();
    self::assertArrayHasKey('file-entity', $counts);
    self::assertNull($counts['file-entity']);
    self::assertSame(['state' => 'empty', 'findings' => 0, 'record' => 'file-entity'], $reports['unused-files'] ?? NULL);
  }

  /**
   * Fetches the File audit diagram data.
   *
   * @return array{array<mixed>, array<mixed>}
   *   The state and findings of each report, keyed by report. Then the count of each record, keyed by record.
   */
  private function diagram(): array {
    $json = $this->drupalGet('/admin/reports/file-audit/diagram');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->responseHeaderContains('Content-Type', 'application/json');

    $diagram = \json_decode($json, TRUE, flags: \JSON_THROW_ON_ERROR);
    self::assertIsArray($diagram);
    $reports = $diagram['reports'] ?? NULL;
    $counts = $diagram['counts'] ?? NULL;
    self::assertIsArray($reports);
    self::assertIsArray($counts);

    return [$reports, $counts];
  }

  private function file(string $name): FileInterface {
    file_put_contents('public://' . $name, $name);
    $file = File::create(['uri' => 'public://' . $name, 'filename' => $name]);
    $file->setPermanent();
    $file->save();

    return $file;
  }

  /**
   * Builds the site graph of the files, from the sources of the site graph, one source at a time.
   */
  private function buildGraph(): void {
    $this->rebuildContainer();
    $adapter = new Doctrine\SqlAdapter(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->graphFile()]));
    $adapter->setNodeFactory(\Drupal::service(Node\NodeFactoryInterface::class));
    $graph = new AdapterGraphStore($adapter);
    $graph->ensureSchema();
    $sources = Graph::load('site')?->sources() ?? [];
    foreach ([...GraphSources::OWN, FileUsageSource::class] as $class) {
      $source = \Drupal::service($class);
      if (\in_array(Source\AsGraphSource::nameOf($source), $sources, TRUE)) {
        Source\GraphSourceLoader::load($source instanceof Bridge\Source\EntityGraphSource ? $source->withEntityTypes(['file']) : $source, $graph);
      }
    }
  }

  /**
   * Gets the site graph of the test, a SQLite file in the site directory.
   */
  private function graphFile(): string {
    return DRUPAL_ROOT . '/' . $this->siteDirectory . '/graph.sqlite';
  }

}
