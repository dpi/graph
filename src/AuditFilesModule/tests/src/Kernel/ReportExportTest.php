<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel;

use Dpi\Graph\GraphStoreInterface;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\AuditfilesServiceProvider;
use Drupal\auditfiles\Export;
use Drupal\auditfiles\Form\ReportFilterForm;
use Drupal\auditfiles\Plugin\Derivative\ExportLocalActions;
use Drupal\auditfiles\Plugin\Menu\LocalAction\ExportLocalAction;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\DiskFiles\Pinto as DiskFilesPinto;
use Drupal\auditfiles\Report\OrphanedFiles\Pinto as OrphanedFilesPinto;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\auditfiles\Traits\ReportPageTrait;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use function Safe\file_put_contents;
use function Safe\mkdir;

/**
 * Tests the report export.
 *
 * With league/csv and phpoffice/phpspreadsheet installed, the exporter has the
 * CSV and XLSX formats. Each report page has an export route, and an Export
 * action for each format. The export has every entry that the page filter
 * selects, on every page.
 */
#[Attributes\CoversClass(AuditfilesServiceProvider::class)]
#[Attributes\CoversClass(Export\ReportExporter::class)]
#[Attributes\CoversClass(Export\Csv\CsvFormat::class)]
#[Attributes\CoversClass(Export\Xlsx\XlsxFormat::class)]
#[Attributes\CoversClass(Export\ExportRoutes::class)]
#[Attributes\CoversClass(Export\FormatConverter::class)]
#[Attributes\CoversClass(Export\ReportControllerConverter::class)]
#[Attributes\CoversClass(Export\Controller\ExportController::class)]
#[Attributes\CoversClass(ExportLocalActions::class)]
#[Attributes\CoversClass(Reports\Controller\FileReportControllerBase::class)]
#[Attributes\CoversClass(Reports\DiskFiles\Controller\DiskFilesController::class)]
#[Attributes\CoversClass(DiskFilesPinto\DiskFilesReport::class)]
#[Attributes\CoversClass(Reports\OrphanedFiles\Controller\OrphanedFilesController::class)]
#[Attributes\CoversClass(OrphanedFilesPinto\OrphanedFilesReport::class)]
#[Attributes\CoversClass(ReportFilterForm::class)]
#[Attributes\CoversClass(ExportLocalAction::class)]
#[Attributes\CoversClass(Reports\PropsFilter::class)]
#[Attributes\CoversClass(Reports\DiskFiles\DiskFileFilter::class)]
#[Attributes\CoversClass(Reports\Controller\QueryFilterValueResolver::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class ReportExportTest extends KernelTestBase {

  use GraphFeaturesTrait;
  use GraphStoreTrait;
  use ReportPageTrait;
  use UserCreationTrait;

  /**
   * The route of each report page.
   */
  private const ROUTES = [
    'auditfiles.orphaned_files',
    'auditfiles.files_not_on_disk',
    'auditfiles.broken_file_links',
    'auditfiles.unused_files',
    'auditfiles.dangling_usage',
    'auditfiles.stale_usage',
    'auditfiles.untracked_files',
    'auditfiles.broken_media',
    'auditfiles.unused_media',
    'auditfiles.files_outside_media',
    'auditfiles.shared_media_files',
    'auditfiles.missing_media',
    'auditfiles.file_entities',
    'auditfiles.media_files',
    'auditfiles.disk_files',
    'auditfiles.webform_files',
  ];

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'node',
    'text',
    'filter',
    'pinto',
    'graph',
    'auditfiles',
  ];

  protected function setUpFilesystem(): void {
    parent::setUpFilesystem();
    mkdir($this->siteDirectory . '/private', 0775);
    $this->setSetting('file_private_path', $this->siteDirectory . '/private');
  }

  protected function tearDown(): void {
    $this->store?->drop();
    parent::tearDown();
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['field', 'system', 'file', 'filter']);
    // Enabling features rebuilds the container, so the features are enabled before the test builds graphs or sets
    // services.
    $this->enableFeatures();
    $this->setUpCurrentUser(permissions: ['access file audit reports']);
  }

  /**
   * Tests the export routes and Export actions.
   *
   * With league/csv and phpoffice/phpspreadsheet installed, the exporter has
   * the CSV and XLSX formats. Each report page has an export route with the
   * same permission as the page. Each report page also has an Export action for
   * each format, except the Files on disk page, whose filters change without
   * reloading the page.
   */
  public function testExportRoutes(): void {
    $exporter = $this->container->get(Export\ReportExporter::class);
    self::assertInstanceOf(Export\ReportExporter::class, $exporter);
    self::assertSame(['csv', 'xlsx'], \array_keys($exporter->formats()));

    $routes = $this->container->get('router.route_provider');
    foreach (self::ROUTES as $name) {
      $page = $routes->getRouteByName($name);
      $export = $routes->getRouteByName($name . Export\ExportRoutes::ROUTE_SUFFIX);
      self::assertSame($page->getPath() . '/export/{format}', $export->getPath(), $name);
      self::assertSame('csv|xlsx', $export->getRequirement('format'), $name);
      self::assertSame('access file audit reports', $export->getRequirement('_permission'), $name);
      self::assertSame(\basename($page->getPath()), $export->getDefault('filename'), $name);
    }

    // The router gives the export controller the export format and the controller of the report page, as objects.
    $match = $this->container->get('router.no_access_checks')->match('/admin/reports/file-audit/orphaned-files/export/xlsx');
    self::assertInstanceOf(Export\Xlsx\XlsxFormat::class, $match['format']);
    self::assertInstanceOf(Reports\OrphanedFiles\Controller\OrphanedFilesController::class, $match['report']);
    self::assertSame('orphaned-files', $match['filename']);

    $export = $routes->getRouteByName('auditfiles.orphaned_files' . Export\ExportRoutes::ROUTE_SUFFIX);
    $formats = $this->container->get(Export\FormatConverter::class);
    self::assertInstanceOf(Export\FormatConverter::class, $formats);
    self::assertTrue($formats->applies(['type' => Export\FormatConverter::class], 'format', $export));
    self::assertFalse($formats->applies(['type' => Export\ReportControllerConverter::class], 'format', $export));
    self::assertInstanceOf(Export\Csv\CsvFormat::class, $formats->convert('csv', [], 'format', []));
    self::assertNull($formats->convert('pdf', [], 'format', []));

    // A class that is not the controller of a report page is not converted.
    $controllers = $this->container->get(Export\ReportControllerConverter::class);
    self::assertInstanceOf(Export\ReportControllerConverter::class, $controllers);
    self::assertTrue($controllers->applies(['type' => Export\ReportControllerConverter::class], 'report', $export));
    self::assertFalse($controllers->applies(['type' => Export\FormatConverter::class], 'report', $export));
    self::assertInstanceOf(Reports\DiskFiles\Controller\DiskFilesController::class, $controllers->convert(Reports\DiskFiles\Controller\DiskFilesController::class, [], 'report', []));
    self::assertNull($controllers->convert(Export\Controller\ExportController::class, [], 'report', []));
    self::assertNull($controllers->convert(NULL, [], 'report', []));

    $actions = $this->container->get('plugin.manager.menu.local_action');
    $appearsOn = [];
    foreach ($actions->getDefinitions() as $id => $definition) {
      if (\str_starts_with($id, 'auditfiles.export:')) {
        self::assertIsArray($definition);
        self::assertIsArray($definition['appears_on'] ?? NULL);
        $page = $definition['appears_on'][0] ?? NULL;
        self::assertIsString($page);
        self::assertSame($page . Export\ExportRoutes::ROUTE_SUFFIX, $definition['route_name'] ?? NULL, $id);
        self::assertIsArray($definition['route_parameters'] ?? NULL);
        $format = $definition['route_parameters']['format'] ?? NULL;
        self::assertIsString($format);
        $appearsOn[] = $page . ':' . $format;
      }
    }
    \sort($appearsOn);
    $expected = [];
    foreach (\array_diff(self::ROUTES, ['auditfiles.disk_files']) as $page) {
      $expected[] = $page . ':csv';
      $expected[] = $page . ':xlsx';
    }
    \sort($expected);
    self::assertSame($expected, $appearsOn);

    $build = $actions->getActionsForRoute('auditfiles.orphaned_files');
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    self::assertStringContainsString('<a href="/admin/reports/file-audit/orphaned-files/export/csv"', $html);
    self::assertStringContainsString('Export CSV', $html);
    self::assertStringContainsString('<a href="/admin/reports/file-audit/orphaned-files/export/xlsx"', $html);
    self::assertStringContainsString('Export XLSX', $html);
  }

  /**
   * Tests that the export has every entry that the request filter selects.
   *
   * The export is a CSV download. The export has the same entries on every page
   * of the report, whatever the number of entries on a page.
   */
  public function testExportEntries(): void {
    foreach (['a.txt', 'b.txt', 'c.pdf'] as $name) {
      file_put_contents('public://' . $name, $name);
    }
    mkdir('private://stray');
    file_put_contents('private://stray/old.pdf', 'old');
    $this->build(['file']);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
    $this->config('auditfiles.settings')->set('items-per-page', 1)->save();

    $response = $this->request('/admin/reports/file-audit/orphaned-files/export/csv?page=1');
    self::assertInstanceOf(StreamedResponse::class, $response);
    self::assertSame(200, $response->getStatusCode());
    self::assertSame('text/csv; charset=utf-8', $response->headers->get('Content-Type'));
    self::assertSame('attachment; filename=orphaned-files.csv', $response->headers->get('Content-Disposition'));
    self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    self::assertSame([
      ['File'],
      ['private://stray/old.pdf'],
      ['public://a.txt'],
      ['public://b.txt'],
      ['public://c.pdf'],
    ], self::csv($response, [0]));

    // The filters of the Files on disk report select the files directly in a directory, of one kind of file system.
    $response = $this->request('/admin/reports/file-audit/files/export/csv?mode=directory&scheme=public&file-system=local&page=2');
    self::assertSame('attachment; filename=files.csv', $response->headers->get('Content-Disposition'));
    self::assertSame([['File', 'File entity'], ['public://a.txt', 'No'], ['public://b.txt', 'No'], ['public://c.pdf', 'No']], self::csv($response, [0, 4]));
    self::assertSame([['File']], self::csv($this->request('/admin/reports/file-audit/files/export/csv?file-system=flysystem'), [0]));

    // The XLSX export has the same entries, and each file links to the file.
    $response = $this->request('/admin/reports/file-audit/orphaned-files/export/xlsx?page=1');
    self::assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));
    self::assertSame('attachment; filename=orphaned-files.xlsx', $response->headers->get('Content-Disposition'));
    $sheet = self::xlsx($response);
    self::assertSame(['File', 'private://stray/old.pdf', 'public://a.txt', 'public://b.txt', 'public://c.pdf'], \array_column($sheet, 0));
    self::assertStringEndsWith('/files/a.txt', $sheet[2][1] ?? '');
    self::assertStringStartsWith('http', $sheet[2][1] ?? '');

    // The Files on disk page has an Export action for each format, the same as the other report pages, with the page
    // filter. By directory without a scheme, the action exports every file of the file system kind. The action
    // classes come from the theme.
    $action = static fn (string $query): string => '#<ul class="action-links">' . \implode('\s*', \array_map(static fn(string $format): string => '<li><a href="' . \preg_quote('/admin/reports/file-audit/files/export/' . $format . $query, '#') . '"[^>]*>Export ' . \strtoupper($format) . '</a></li>', ['csv', 'xlsx'])) . '\s*</ul>#';
    self::assertMatchesRegularExpression($action(''), $this->page('/admin/reports/file-audit/files'));
    self::assertMatchesRegularExpression($action('?mode=directory&amp;file-system=local&amp;scheme=public'), $this->page('/admin/reports/file-audit/files?mode=directory&scheme=public&file-system=local'));
    self::assertMatchesRegularExpression($action('?file-system=local'), $this->page('/admin/reports/file-audit/files?mode=directory&file-system=local'));

    // A format that the site does not have, and a user without the permission.
    self::assertSame(404, $this->request('/admin/reports/file-audit/orphaned-files/export/ods')->getStatusCode());
    $this->setUpCurrentUser();
    self::assertSame(403, $this->request('/admin/reports/file-audit/orphaned-files/export/csv')->getStatusCode());
  }

  /**
   * Tests that the report pages and exports read the filters of the request query.
   *
   * The filters are controller arguments (QueryFilterValueResolver), on the page and on the export. An invalid value
   * is skipped, rather than a 404 response.
   */
  public function testQueryFilters(): void {
    file_put_contents('public://a.txt', 'a');
    mkdir('public://2026');
    file_put_contents('public://2026/b.pdf', 'b');
    mkdir('private://stray');
    file_put_contents('private://stray/old.pdf', 'old');
    $this->build(['file']);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
    $files = '/admin/reports/file-audit/files';
    $export = $files . '/export/csv';

    // By directory, the page and the export have the files directly in the directory.
    $html = $this->page($files . '?mode=directory&scheme=public&directory=2026');
    self::assertStringContainsString('b.pdf', $html);
    self::assertStringNotContainsString('a.txt', $html);
    self::assertStringNotContainsString('old.pdf', $html);
    self::assertSame([['File'], ['public://2026/b.pdf']], self::csv($this->request($export . '?mode=directory&scheme=public&directory=2026'), [0]));

    // By kind of file system.
    $html = $this->page($files . '?file-system=flysystem');
    self::assertStringNotContainsString('a.txt', $html);
    self::assertStringNotContainsString('b.pdf', $html);
    self::assertSame([['File']], self::csv($this->request($export . '?file-system=flysystem'), [0]));
    self::assertSame([['File'], ['private://stray/old.pdf'], ['public://2026/b.pdf'], ['public://a.txt']], self::csv($this->request($export . '?file-system=local'), [0]));

    // By props, together with the Files on disk filter.
    $html = $this->page($files . '?mode=directory&scheme=private&directory=stray&props=scheme:%20private');
    self::assertStringContainsString('old.pdf', $html);
    self::assertSame([['File'], ['private://stray/old.pdf']], self::csv($this->request($export . '?mode=directory&scheme=private&directory=stray&props=scheme:%20private'), [0]));
    self::assertSame([['File']], self::csv($this->request($export . '?mode=directory&scheme=public&directory=2026&props=scheme:%20private'), [0]));

    // An invalid value is skipped. The page and the export have every file.
    $every = [['File'], ['private://stray/old.pdf'], ['public://2026/b.pdf'], ['public://a.txt']];
    foreach (['file-system=bogus', 'mode[]=directory', 'props[]=scheme:%20private', 'props=not%20a%20pair'] as $query) {
      $html = $this->page($files . '?' . $query);
      self::assertStringContainsString('public://a.txt', $html, $query);
      self::assertStringContainsString('private://stray/old.pdf', $html, $query);
      self::assertSame($every, self::csv($this->request($export . '?' . $query), [0]), $query);
    }
    // An invalid scheme lists the schemes, and the export has no file. A directory that goes above the scheme root is
    // the root of the scheme.
    $this->page($files . '?mode=directory&scheme=1public');
    self::assertSame([['File']], self::csv($this->request($export . '?mode=directory&scheme=1public'), [0]));
    $html = $this->page($files . '?mode=directory&scheme=public&directory=../2026');
    self::assertStringContainsString('a.txt', $html);
    self::assertStringNotContainsString('b.pdf', $html);
    self::assertSame([['File'], ['public://a.txt']], self::csv($this->request($export . '?mode=directory&scheme=public&directory=../2026'), [0]));

    // A report page with only the props filter skips an invalid props filter too.
    $html = $this->page('/admin/reports/file-audit/orphaned-files?props[]=scheme:%20private');
    self::assertStringContainsString('public://a.txt', $html);
    self::assertSame($every, self::csv($this->request('/admin/reports/file-audit/orphaned-files/export/csv?props[]=scheme:%20private'), [0]));
  }

  /**
   * Tests that a report page filters the entries by props.
   *
   * The page has the form above the table, `props` in the page URL, and Export actions with the filter. Filtering
   * reloads the page with the filter. The other query keys of the URL are kept, except the pager page.
   */
  public function testPropsFilter(): void {
    file_put_contents('public://a.txt', 'a');
    mkdir('private://stray');
    file_put_contents('private://stray/old.pdf', 'old');
    $this->build(['file']);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);

    $html = $this->page('/admin/reports/file-audit/orphaned-files');
    self::assertStringContainsString('auditfiles-report-filter', $html);
    self::assertStringContainsString('public://a.txt', $html);
    self::assertStringNotContainsString('>Reset<', $html);

    $html = $this->page('/admin/reports/file-audit/orphaned-files?props=scheme:%20private');
    self::assertStringContainsString('private://stray/old.pdf', $html);
    self::assertStringNotContainsString('public://a.txt', $html);
    // The field tags, and the Reset button.
    self::assertStringContainsString('data-graph-props="[{&quot;value&quot;:&quot;scheme: private&quot;,&quot;text&quot;:&quot;scheme: private&quot;}]"', $html);
    self::assertMatchesRegularExpression('/<input[^>]+value="Reset"/', $html);
    // The Export actions have the filter, which is the cache context of the actions.
    $requests = $this->container->get('request_stack');
    $requests->push(Request::create('/admin/reports/file-audit/orphaned-files?props=scheme:%20private&page=1'));
    $build = $this->container->get('plugin.manager.menu.local_action')->getActionsForRoute('auditfiles.orphaned_files');
    $requests->pop();
    self::assertContains('url.query_args:props', $build['#cache']['contexts'] ?? []);
    $actions = (string) $this->container->get('renderer')->renderInIsolation($build);
    self::assertStringContainsString('<a href="/admin/reports/file-audit/orphaned-files/export/csv?props=scheme%3A%20private"', $actions);
    self::assertStringContainsString('<a href="/admin/reports/file-audit/orphaned-files/export/xlsx?props=scheme%3A%20private"', $actions);
    self::assertSame([['File'], ['private://stray/old.pdf']], self::csv($this->request('/admin/reports/file-audit/orphaned-files/export/csv?props=scheme:%20private'), [0]));

    // The Files on disk page also has the form. The links and Export actions of the page keep the filter.
    $html = $this->page('/admin/reports/file-audit/files?mode=directory&scheme=private&props=scheme:%20private');
    self::assertStringContainsString('auditfiles-report-filter', $html);
    self::assertStringContainsString('href="/admin/reports/file-audit/files/export/csv?mode=directory&amp;scheme=private&amp;props=scheme%3A%20private"', $html);
    self::assertStringContainsString('href="/admin/reports/file-audit/files?mode=directory&amp;scheme=private&amp;directory=stray&amp;props=scheme%3A%20private"', $html);
    self::assertSame([['File']], self::csv($this->request('/admin/reports/file-audit/files/export/csv?props=scheme:%20private&file-system=flysystem'), [0]));
    self::assertSame([['File'], ['private://stray/old.pdf']], self::csv($this->request('/admin/reports/file-audit/files/export/csv?props=scheme:%20private'), [0]));

    // Filtering returns to the page, with the filter, and without the pager page.
    $uri = '/admin/reports/file-audit/orphaned-files?page=2&props=scheme:%20private&other=1';
    \preg_match('/name="form_build_id" value="([^"]+)"/', $this->page($uri), $build);
    \preg_match('/name="form_token" value="([^"]+)"/', $this->page($uri), $token);
    $submit = function (string $op, string $props) use ($uri, $build, $token): Response {
      $request = Request::create($uri, 'POST', [
        'props' => $props,
        'form_build_id' => $build[1] ?? '',
        'form_token' => $token[1] ?? '',
        'form_id' => 'auditfiles_report_filter',
        'op' => $op,
      ]);
      $request->setSession($this->container->get('request_stack')->getSession());

      return $this->container->get('http_kernel')->handle($request);
    };
    $response = $submit('Filter', 'fileSystem:local-file, scheme: public');
    self::assertSame(303, $response->getStatusCode());
    self::assertStringEndsWith('/admin/reports/file-audit/orphaned-files?other=1&props=fileSystem%3A%20local-file%2C%20scheme%3A%20public', (string) $response->headers->get('Location'));
    $response = $submit('Reset', '');
    self::assertStringEndsWith('/admin/reports/file-audit/orphaned-files?other=1', (string) $response->headers->get('Location'));
  }

}
