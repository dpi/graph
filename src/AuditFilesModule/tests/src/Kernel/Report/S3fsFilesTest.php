<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report;

use Drupal\auditfiles\FileSystemKind;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\DiskFiles\Pinto as DiskFilesPinto;
use Drupal\file\Entity\File;
use Drupal\graph\Display\GraphEntities;
use Drupal\node\Entity\Node;
use Drupal\Tests\graph\Traits\S3fsTrait;
use PHPUnit\Framework\Attributes;
use Symfony\Component\HttpFoundation\Request;
use function Safe\file_put_contents;

/**
 * Tests the file reports with the files of the S3 File System module (s3fs), in a bucket on an S3 server.
 *
 * The server is S3_TEST_URL, set in phpunit.xml.dist. Without S3, the test is skipped.
 */
#[Attributes\CoversClass(FileSystemKind::class)]
#[Attributes\CoversClass(Reports\OrphanedFiles\OrphanedFiles::class)]
#[Attributes\CoversClass(Reports\FilesNotOnDisk\FilesNotOnDisk::class)]
#[Attributes\CoversClass(Reports\MissingFiles\MissingFiles::class)]
#[Attributes\CoversClass(Reports\DiskFiles\DiskFiles::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class S3fsFilesTest extends FileReportTestBase {

  use S3fsTrait;

  protected static $modules = [
    's3fs',
  ];

  protected function setUp(): void {
    self::skipWithoutS3();
    parent::setUp();
    $this->setUpS3fs();
  }

  protected function tearDown(): void {
    $this->tearDownS3fs();
    parent::tearDown();
  }

  /**
   * Tests that the reports of files list the files in the bucket.
   *
   * A file in the bucket without a file entity is orphaned. A file entity whose file is not in the bucket is a file
   * not on disk. A link in content to a file in the bucket that is not there is a broken file link. The files on disk
   * report lists the files in the bucket as S3 files.
   */
  public function testReports(): void {
    $this->createBodyField();
    file_put_contents('s3://2026/hero.jpg', 'hero');
    file_put_contents('s3://stray.pdf', 'stray');
    file_put_contents('public://brochure.pdf', 'brochure');
    foreach (['s3://2026/hero.jpg', 's3://gone.pdf', 'public://brochure.pdf'] as $uri) {
      $file = File::create(['uri' => $uri, 'filename' => \basename($uri)]);
      $file->setPermanent();
      $file->save();
    }
    $generator = $this->container->get('file_url_generator');
    Node::create([
      'type' => 'page',
      'title' => 'Linking',
      'body' => [
        'value' => \sprintf('<a href="%s">Hero</a><a href="%s">Missing</a>', $generator->generateAbsoluteString('s3://2026/hero.jpg'), $generator->generateAbsoluteString('s3://2026/missing.pdf')),
        'format' => 'full_html',
      ],
    ])->save();
    $this->build(['file', 'node']);
    $orphaned = new Reports\OrphanedFiles\OrphanedFiles($this->fileNodes(), $this->container->get(GraphEntities::class));
    self::assertSame(['s3://stray.pdf'], \array_map(static fn(Reports\OrphanedFiles\OrphanedFile $file): string => $file->uri, [...$orphaned->entries()]));

    $notOnDisk = new Reports\FilesNotOnDisk\FilesNotOnDisk($this->fileNodes());
    self::assertSame(['s3://gone.pdf'], \array_map(static fn(Reports\FilesNotOnDisk\FileNotOnDisk $file): string => $file->uri, [...$notOnDisk->entries()]));

    $missing = new Reports\MissingFiles\MissingFiles($this->fileNodes(), $this->fileReferrers());
    self::assertSame(['s3://2026/missing.pdf'], \array_map(static fn(Reports\MissingFiles\MissingFile $file): string => $file->uri, [...$missing->entries()]));

    $report = $this->diskFiles([]);
    self::assertSame([
      ['public://brochure.pdf', 'Local', 'Yes'],
      ['s3://2026/hero.jpg', 'S3', 'Yes'],
      ['s3://stray.pdf', 'S3', 'No'],
    ], $this->rows($report->table, [0, 1, 4]));
    self::assertSame([['s3://2026/hero.jpg'], ['s3://stray.pdf']], $this->rows($this->diskFiles(['file-system' => 's3'])->table, [0]));
    self::assertSame([['public://brochure.pdf']], $this->rows($this->diskFiles(['file-system' => 'local'])->table, [0]));
    self::assertSame([], $this->rows($this->diskFiles(['file-system' => 'flysystem'])->table, [0]));
    $report = $this->diskFiles(['mode' => 'directory']);
    self::assertSame([['public://', '1', '8 bytes'], ['s3://', '2', '9 bytes']], $this->rows($report->directories, [0, 1, 2]));
  }

  /**
   * Renders the Files on disk report for a request with a query.
   *
   * @param array<string, string> $query
   *   The query.
   */
  private function diskFiles(array $query): DiskFilesPinto\DiskFilesReport {
    $requestStack = $this->container->get('request_stack');
    $request = Request::create('/admin/reports/file-audit/files', 'GET', $query);
    // The session of the test, which the teardown reads from the current request.
    $request->setSession($requestStack->getSession());
    $requestStack->push($request);
    $report = new Reports\DiskFiles\DiskFiles($this->fileNodes(), $this->container->get(GraphEntities::class));

    return (new Reports\DiskFiles\Controller\DiskFilesController($report, $this->container->get('date.formatter'), $this->reportTable()))->report(Reports\DiskFiles\DiskFileFilter::fromQuery($query));
  }

}
