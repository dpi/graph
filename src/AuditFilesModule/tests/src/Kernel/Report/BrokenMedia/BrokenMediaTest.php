<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\BrokenMedia;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\GraphStoreInterface;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\MediaFileMap;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\BrokenMedia\Pinto as BrokenMediaPinto;
use Drupal\Tests\auditfiles\Kernel\Report\MediaReportTestBase;
use PHPUnit\Framework\Attributes;

/**
 * Tests the Broken media report, from a graph of a site with media.
 */
#[Attributes\CoversClass(Reports\BrokenMedia\BrokenMedia::class)]
#[Attributes\CoversClass(Reports\BrokenMedia\Controller\BrokenMediaController::class)]
#[Attributes\CoversClass(BrokenMediaPinto\BrokenMediaReport::class)]
#[Attributes\CoversClass(MediaFileMap::class)]
#[Attributes\CoversClass(Bridge\Source\EventListener\EntityPropsListener::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class BrokenMediaTest extends MediaReportTestBase {

  /**
   * Tests that the report lists a media item without a file entity, and a media item without a file on disk.
   *
   * Remote video, media in use, and media with a file are not listed.
   */
  public function testBrokenMedia(): void {
    $this->createSite();
    $this->build(['file', 'media', 'node']);

    // Every media node has the source field, and whether the media is of a file.
    $props = [];
    foreach ($this->files()->media(ofFiles: FALSE) as $nodeProps) {
      $props[(string) $nodeProps->string('label')] = [$nodeProps->string(Bridge\Source\EventListener\EntityPropsListener::SOURCE_FIELD), $nodeProps->bool(Bridge\Source\EventListener\EntityPropsListener::MANAGED_FILE)];
    }
    \ksort($props);
    self::assertSame([
      'Brochure' => ['field_media_file', TRUE],
      'Brochure (copy)' => ['field_media_file', TRUE],
      'Floor plan' => ['field_media_file', TRUE],
      'Old logo' => ['field_media_image', TRUE],
      'Poster' => ['field_media_image', TRUE],
      'Venue tour' => ['field_media_oembed_video', FALSE],
    ], $props);

    $controller = new Reports\BrokenMedia\Controller\BrokenMediaController($this->brokenMedia(), $this->reportTable());
    self::assertSame([
      ['Floor plan', 'document', '', 'No file entity'],
      ['Poster', 'image', 'public://poster.png', 'File not on disk'],
    ], $this->rows($controller->report()->table, [0, 1, 2, 3]));
    self::assertSame([
      ['Media', 'Media type', 'File', 'Problem'],
      ['Floor plan', 'document', NULL, 'No file entity'],
      ['Poster', 'image', 'public://poster.png', 'File not on disk'],
    ], self::exported($this->brokenMedia()->export(), [1, 2, 3, 4]));
    self::assertSame('Media ID', self::exported($this->brokenMedia()->export())[0][0]);

    // The page has the intro, which says that only self-hosted media is checked.
    $page = $controller();
    $html = (string) $this->container->get('renderer')->renderInIsolation($page);
    self::assertStringContainsString('Self-hosted media is media of a file the site stores', $html);

    // The filter matches the media `label` and the file `uri`.
    self::assertSame(1, $this->brokenMedia()->entries(new Reports\ReportQuery('POSTER'))->total());

    // The props filter matches the media item props, in PHP.
    $props = static fn (string $props): Reports\ReportQuery => new Reports\ReportQuery(conditions: Reports\PropsFilter::fromQuery([Reports\PropsFilter::QUERY_KEY => $props])->conditions());
    self::assertSame(1, $this->brokenMedia()->entries($props('bundle: image'))->total());
    self::assertSame(2, $this->brokenMedia()->entries($props('bundle: image, bundle: document'))->total());

    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.broken_media')->getRequirement('_permission'));
  }

  /**
   * Tests the Broken media page, with the filter form, the Export actions and the exports.
   *
   * Filtering by props keeps the matching entries, on the page and in the exports.
   */
  public function testPage(): void {
    $this->createSite();
    $this->build(['file', 'media', 'node']);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
    self::assertTrue($this->container->get(Reports\BrokenMedia\BrokenMedia::class)->available());

    $path = '/admin/reports/file-audit/broken-media';
    $this->assertReportPage('auditfiles.broken_media', $path, ['Self-hosted media is media of a file the site stores', 'Floor plan', 'Poster', 'No file entity', 'File not on disk'], [], [1, 2, 3, 4], [
      ['Media', 'Media type', 'File', 'Problem'],
      ['Floor plan', 'document', '', 'No file entity'],
      ['Poster', 'image', 'public://poster.png', 'File not on disk'],
    ]);
    $this->assertReportPage('auditfiles.broken_media', self::filtered($path, 'bundle: image'), ['Poster'], ['Floor plan'], [1, 4], [['Media', 'Problem'], ['Poster', 'File not on disk']]);
  }

  /**
   * Tests that the report lists nothing on a tidy site.
   */
  public function testNoFindings(): void {
    $this->createTidySite();
    self::assertSame(0, $this->brokenMedia()->entries()->total());
  }

  private function brokenMedia(): Reports\BrokenMedia\BrokenMedia {
    return new Reports\BrokenMedia\BrokenMedia($this->files(), $this->map());
  }

}
