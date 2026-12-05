<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Traits;

use Drupal\auditfiles\Report as Reports;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use function Safe\file_put_contents;
use function Safe\ob_get_clean;
use function Safe\ob_start;
use function Safe\parse_url;
use function Safe\tempnam;
use function Safe\unlink;

/**
 * Requests report pages and exports in a kernel test, as the current user.
 *
 * The requests go through the HTTP kernel, so the routes, the controllers, the
 * filter form and the templates are the same as on a site.
 */
trait ReportPageTrait {

  /**
   * Checks a report page, the Export actions of the page and the exports.
   *
   * The page lists the entries. The page has the filter form when the report
   * filters by props. Each Export action links to an export with the query of
   * the page, and each export has the entries of every page. The XLSX export
   * has the same first column as the CSV export.
   *
   * @param string $route
   *   The route of the report page, such as `auditfiles.broken_media`.
   * @param string $uri
   *   The page URI, with any query, such as
   *   `/admin/reports/file-audit/broken-media?props=bundle:%20image`.
   * @param list<string> $listed
   *   The texts that the page contains, such as the label of each entry.
   * @param list<string> $notListed
   *   The texts that the page does not contain.
   * @param list<int> $columns
   *   The columns of the CSV export to compare.
   * @param list<list<string>> $exported
   *   The header, then each record, of the CSV export, with only the columns.
   * @param bool $filter
   *   Whether the page has the filter form (ReportFilterForm).
   */
  protected function assertReportPage(string $route, string $uri, array $listed, array $notListed, array $columns, array $exported, bool $filter = TRUE): void {
    $html = $this->page($uri);
    foreach ($listed as $text) {
      self::assertStringContainsString($text, $html, $uri);
    }
    foreach ($notListed as $text) {
      self::assertStringNotContainsString($text, $html, $uri);
    }
    if ($filter) {
      self::assertStringContainsString('auditfiles-report-filter', $html, $uri);
    }
    else {
      self::assertStringNotContainsString('auditfiles-report-filter', $html, $uri);
    }

    $links = $this->exportLinks($route, $uri);
    self::assertSame(['CSV', 'XLSX'], \array_keys($links), $uri);
    $path = (string) parse_url($uri, \PHP_URL_PATH);
    $query = (string) parse_url($uri, \PHP_URL_QUERY);
    \parse_str($query, $pageQuery);
    // The export has the filter of the page, without the pager page.
    unset($pageQuery['page']);
    foreach ($links as $format => $link) {
      self::assertSame($path . '/export/' . \strtolower($format), parse_url($link, \PHP_URL_PATH), $uri);
      \parse_str((string) parse_url($link, \PHP_URL_QUERY), $linkQuery);
      // The filter in the link is formatted again (PropsFilter::query()), such as with quotes around a value.
      self::assertEquals(Reports\PropsFilter::fromQuery($pageQuery), Reports\PropsFilter::fromQuery($linkQuery), $uri);
      unset($linkQuery[Reports\PropsFilter::QUERY_KEY]);
      self::assertSame(\array_diff_key($pageQuery, [Reports\PropsFilter::QUERY_KEY => TRUE]), $linkQuery, $uri);
    }

    $csv = $this->request($links['CSV']);
    self::assertSame(200, $csv->getStatusCode(), $links['CSV']);
    self::assertSame('attachment; filename=' . \basename($path) . '.csv', $csv->headers->get('Content-Disposition'));
    $records = self::csv($csv);
    self::assertSame($exported, \array_map(static fn(array $record): array => \array_map(static fn(int $column): string => $record[$column] ?? '', $columns), $records), $uri);

    $xlsx = $this->request($links['XLSX']);
    self::assertSame(200, $xlsx->getStatusCode(), $links['XLSX']);
    self::assertSame('attachment; filename=' . \basename($path) . '.xlsx', $xlsx->headers->get('Content-Disposition'));
    self::assertSame(\array_column($records, 0), \array_column(self::xlsx($xlsx), 0), $uri);
  }

  /**
   * Gets the href of each Export action of a report page, keyed by format label.
   *
   * The actions are rendered for a request of the page URI, because the
   * actions have the query of the request.
   *
   * @return array<string, string>
   *   The hrefs, keyed by format label, such as `CSV`.
   */
  protected function exportLinks(string $route, string $uri): array {
    $requests = $this->container->get('request_stack');
    $requests->push(Request::create($uri));
    try {
      $build = $this->container->get('plugin.manager.menu.local_action')->getActionsForRoute($route);
      $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    }
    finally {
      $requests->pop();
    }
    \preg_match_all('#<a href="([^"]+)"[^>]*>Export ([A-Z]+)</a>#', $html, $matches, \PREG_SET_ORDER);
    $links = [];
    foreach ($matches as [, $href, $format]) {
      $links[$format] = \html_entity_decode($href);
    }

    return $links;
  }

  /**
   * Sends a request to the site, as the current user.
   */
  protected function request(string $uri): Response {
    $request = Request::create($uri);
    $request->setSession($this->container->get('request_stack')->getSession());

    return $this->container->get('http_kernel')->handle($request);
  }

  /**
   * Renders a page of the site.
   */
  protected function page(string $uri): string {
    $response = $this->request($uri);
    self::assertSame(200, $response->getStatusCode(), $uri);

    return (string) $response->getContent();
  }

  /**
   * Builds the URI of a report page filtered by props.
   *
   * @param string $path
   *   The report page path.
   * @param string $props
   *   The props filter, such as `bundle: image`.
   */
  protected static function filtered(string $path, string $props): string {
    return $path . '?' . \http_build_query([Reports\PropsFilter::QUERY_KEY => $props], encoding_type: \PHP_QUERY_RFC3986);
  }

  /**
   * Reads the first column of an XLSX download.
   *
   * Each row has the value, then the hyperlink of the value.
   *
   * @return list<array{string, string}>
   *   The rows.
   */
  protected static function xlsx(Response $response): array {
    $file = tempnam(\sys_get_temp_dir(), 'auditfiles');
    try {
      ob_start();
      $response->sendContent();
      file_put_contents($file, ob_get_clean());
      $sheet = (new Xlsx())->load($file)->getActiveSheet();
    }
    finally {
      unlink($file);
    }
    $rows = [];
    for ($row = 1; $row <= $sheet->getHighestRow(); $row++) {
      $cell = $sheet->getCell([1, $row]);
      $rows[] = [(string) $cell->getValueString(), $cell->getHyperlink()->getUrl()];
    }

    return $rows;
  }

  /**
   * Reads the records of a CSV download.
   *
   * @param \Symfony\Component\HttpFoundation\Response $response
   *   The download.
   * @param list<int>|null $columns
   *   The columns. NULL for every column.
   *
   * @return list<list<string>>
   *   The records.
   */
  protected static function csv(Response $response, ?array $columns = NULL): array {
    ob_start();
    $response->sendContent();
    $file = new \SplTempFileObject();
    $file->fwrite(ob_get_clean());
    $file->rewind();
    // A quoted value may contain a line break, such as the media items of a shared file.
    $file->setFlags(\SplFileObject::READ_CSV | \SplFileObject::READ_AHEAD | \SplFileObject::SKIP_EMPTY);
    $file->setCsvControl(escape: '');
    $records = [];
    foreach ($file as $record) {
      self::assertIsArray($record);
      $record = \array_map(static fn(mixed $value): string => \is_scalar($value) ? (string) $value : '', $record) |> \array_values(...);
      $records[] = $columns === NULL ? $record : \array_map(static fn(int $column): string => $record[$column] ?? '', $columns);
    }

    return $records;
  }

}
