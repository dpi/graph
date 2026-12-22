<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report\MissingMedia;

use Dpi\Graph\GraphStoreInterface;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\Report as Reports;
use Drupal\auditfiles\Report\MissingMedia\Pinto as MissingMediaPinto;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Report\BrokenReferences;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\Tests\auditfiles\Kernel\Report\MediaReportTestBase;
use PHPUnit\Framework\Attributes;

/**
 * Tests the Missing media report, from a graph of a site with media.
 */
#[Attributes\CoversClass(Reports\MissingMedia\MissingMedia::class)]
#[Attributes\CoversClass(Reports\MissingMedia\Controller\MissingMediaController::class)]
#[Attributes\CoversClass(MissingMediaPinto\MissingMediaReport::class)]
#[Attributes\Group('auditfiles')]
#[Attributes\RunTestsInSeparateProcesses]
final class MissingMediaTest extends MediaReportTestBase {

  /**
   * Tests that the report lists a reference to a media item that was deleted.
   *
   * The graph keeps the reference, to the node of the missing media item
   * (`missing-entities`).
   */
  public function testMissingMedia(): void {
    $retired = $this->createSite();
    $this->build(['file', 'media', 'node']);

    $table = (new Reports\MissingMedia\Controller\MissingMediaController($this->missingMedia(), $this->reportTable()))->report()->table;
    self::assertSame([['Media ' . $retired, 'Programme', 'field_media', 'reference']], $this->rows($table, [0, 1, 2, 3]));
    self::assertSame([['Missing media', 'Referenced by', 'Field', 'Relation', 'Edit link'], [(string) $retired, 'Programme', 'field_media', 'reference', NULL]], self::exported($this->missingMedia()->export()));
    self::assertSame(1, $this->missingMedia()->entries(new Reports\ReportQuery('programme'))->total());
    self::assertSame(0, $this->missingMedia()->entries(new Reports\ReportQuery('brochure'))->total());
  }

  /**
   * Tests that the referrer links to the edit form, on the page and in the export.
   *
   * The user can update the page that references the missing media item.
   */
  public function testEditReferrer(): void {
    $this->createSite();
    $this->build(['file', 'media', 'node']);
    $this->setUpCurrentUser(permissions: ['access file audit reports', 'access content', 'edit any page content']);
    $page = $this->container->get('entity_type.manager')->getStorage('node')->loadByProperties(['title' => 'Programme']) |> \array_first(...);
    self::assertInstanceOf(NodeInterface::class, $page);

    $table = (new Reports\MissingMedia\Controller\MissingMediaController($this->missingMedia(), $this->reportTable()))->report()->table;
    self::assertSame([['Programme', 'Edit']], $this->rows($table, [1, 4]));
    self::assertStringContainsString('href="' . $page->toUrl('edit-form')->toString() . '?destination=', $this->cellHtml($table, 0, 4));
    self::assertSame($page->toUrl('edit-form')->setAbsolute()->toString(), self::exported($this->missingMedia()->export(), [4])[1][0]);
  }

  /**
   * Tests the Missing media page, with the Export actions and the exports.
   *
   * The report lists references to media items that do not exist, not nodes, so the page has no filter form. A media
   * item embedded by uuid is listed by the uuid.
   */
  public function testPage(): void {
    $retired = $this->createSite();
    // A page that embeds a media item by a uuid that no media item has.
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'body', 'type' => 'text_long'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'body', 'label' => 'Body'])->save();
    $gone = 'a0b1c2d3-0000-4000-8000-000000000000';
    Node::create([
      'type' => 'page',
      'title' => 'Speakers',
      'body' => ['value' => \sprintf('<drupal-media data-entity-type="media" data-entity-uuid="%s"></drupal-media>', $gone), 'format' => 'plain_text'],
    ])->save();
    $this->build(['file', 'media', 'node']);
    $this->container->set(AuditedGraph::STORE, $this->graph);
    $this->container->set(GraphStoreInterface::class, $this->graph);
    self::assertTrue($this->container->get(Reports\MissingMedia\MissingMedia::class)->available());

    $this->assertReportPage('auditfiles.missing_media', '/admin/reports/file-audit/missing-media', ['Media ' . $retired, 'Programme', 'field_media', 'Media with uuid ' . $gone, 'Speakers'], [], [0, 1, 2, 3], [
      ['Missing media', 'Referenced by', 'Field', 'Relation'],
      [(string) $retired, 'Programme', 'field_media', 'reference'],
      [$gone, 'Speakers', 'body', 'embed'],
    ], filter: FALSE);
  }

  /**
   * Tests that the report lists nothing on a tidy site.
   */
  public function testNoFindings(): void {
    $this->createTidySite();
    self::assertSame(0, $this->missingMedia()->entries()->total());
  }

  private function missingMedia(): Reports\MissingMedia\MissingMedia {
    return new Reports\MissingMedia\MissingMedia(new BrokenReferences($this->graph, $this->container->get(GraphEntities::class), $this->container->get('router.route_provider')), $this->auditedRevisions());
  }

}
