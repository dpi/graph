<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\UnusedMedia;

use Dpi\Graph\GraphStoreInterface;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\UnusedMedia\Pinto as UnusedMediaPinto;
use Drupal\Tests\auditfiles\Kernel\Report\MediaReportTestBase;
use PHPUnit\Framework\Attributes;

/**
 * Tests the Unused media report, from a graph of a site with media.
 */
#[Attributes\CoversClass(Reports\UnusedMedia\UnusedMedia::class)]
#[Attributes\CoversClass(Reports\UnusedMedia\Controller\UnusedMediaController::class)]
#[Attributes\CoversClass(UnusedMediaPinto\UnusedMediaReport::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class UnusedMediaTest extends MediaReportTestBase {

  /**
   * Tests that the report lists a media item that nothing references or embeds.
   *
   * Remote video and media in use are not listed.
   */
  public function testUnusedMedia(): void {
    $this->createSite();
    $this->build(['file', 'media', 'node']);

    $table = (new Reports\UnusedMedia\Controller\UnusedMediaController($this->unusedMedia(), $this->reportTable()))->report()->table;
    self::assertSame([['Old logo', 'image']], $this->rows($table, [0, 1]));
    self::assertSame([['Media ID', 'Media', 'Media type'], [(string) \array_key_first($this->container->get('entity_type.manager')->getStorage('media')->loadByProperties(['name' => 'Old logo'])), 'Old logo', 'image']], self::exported($this->unusedMedia()->export()));

    // The filter matches the media `label`.
    self::assertSame(0, $this->unusedMedia()->entries(new Reports\ReportQuery('brochure'))->total());

    // The props filter matches the media item props, in the store query.
    $props = static fn (string $props): Reports\ReportQuery => new Reports\ReportQuery(conditions: Reports\PropsFilter::fromQuery([Reports\PropsFilter::QUERY_KEY => $props])->conditions());
    self::assertSame(1, $this->unusedMedia()->entries($props('type: media, bundle: image'))->total());
    self::assertSame(0, $this->unusedMedia()->entries($props('bundle: document'))->total());

    self::assertSame('access file audit reports', $this->container->get('router.route_provider')->getRouteByName('auditfiles.unused_media')->getRequirement('_permission'));
  }

  /**
   * Tests the Unused media page, with the filter form, the Export actions and the exports.
   *
   * Filtering by props keeps the matching entries, on the page and in the exports.
   */
  public function testPage(): void {
    $this->createSite();
    $this->build(['file', 'media', 'node']);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
    self::assertTrue($this->container->get(Reports\UnusedMedia\UnusedMedia::class)->available());

    $path = '/admin/reports/file-audit/unused-media';
    $this->assertReportPage('auditfiles.unused_media', $path, ['Old logo'], ['Brochure', 'Venue tour'], [1, 2], [['Media', 'Media type'], ['Old logo', 'image']]);
    $this->assertReportPage('auditfiles.unused_media', self::filtered($path, 'bundle: document'), ['Content references or embeds every media item of a file.'], ['Old logo'], [1], [['Media']]);
  }

  /**
   * Tests that the report lists nothing on a tidy site.
   */
  public function testNoFindings(): void {
    $this->createTidySite();
    self::assertSame(0, $this->unusedMedia()->entries()->total());
  }

  private function unusedMedia(): Reports\UnusedMedia\UnusedMedia {
    return new Reports\UnusedMedia\UnusedMedia($this->files());
  }

}
