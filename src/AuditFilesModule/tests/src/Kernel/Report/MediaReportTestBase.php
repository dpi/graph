<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Kernel\Report;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\MediaFileMap;
use Drupal\auditfiles\Report as Reports;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use Drupal\graph\Display\GraphEntities;
use Drupal\graph\Settings\GraphPresets;
use Drupal\KernelTests\KernelTestBase;
use Drupal\media\Entity\Media;
use Drupal\media\MediaInterface;
use Drupal\media\MediaTypeInterface;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\auditfiles\Traits\ExportTableTrait;
use Drupal\Tests\auditfiles\Traits\ReportPageTrait;
use Drupal\Tests\auditfiles\Traits\ReportTableTrait;
use Drupal\Tests\field\Traits\EntityReferenceFieldCreationTrait;
use Drupal\Tests\graph\Traits\GraphFeaturesTrait;
use Drupal\Tests\graph\Traits\GraphStoreTrait;
use Drupal\Tests\media\Traits\MediaTypeCreationTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use function Safe\base64_decode;
use function Safe\file_put_contents;

/**
 * Base for tests of the media reports, from a graph of a site with media.
 *
 * The site of createSite() has one of each finding. The findings are the same
 * as the media audit of the browser build (10-media-audit.spec.ts):
 * - media whose file entity was deleted.
 * - media whose file is not on disk.
 * - media that nothing uses.
 * - a file uploaded to a file field.
 * - two media items of one file.
 * - a page that references a media item, which was deleted later.
 *
 * Remote video is in none of the reports.
 */
abstract class MediaReportTestBase extends KernelTestBase {

  use EntityReferenceFieldCreationTrait;
  use ExportTableTrait;
  use GraphFeaturesTrait;
  use GraphStoreTrait;
  use MediaTypeCreationTrait;
  use ReportPageTrait;
  use ReportTableTrait;
  use UserCreationTrait;

  /**
   * The contents of a PNG of one transparent pixel.
   */
  private const PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'image',
    'media',
    'node',
    'text',
    'filter',
    'pinto',
    'graph',
    'auditfiles',
  ];

  protected function tearDown(): void {
    $this->store?->drop();
    parent::tearDown();
  }

  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('node');
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['field', 'system', 'image', 'file', 'media', 'node', 'filter']);
    // Enabling features rebuilds the container, so the features are enabled before the test builds graphs or sets
    // services.
    $this->enableFeatures();
    // Graph administrators can view the referrers of a file.
    $this->setUpCurrentUser(permissions: ['access file audit reports', 'access content']);

    $this->createMediaType('file', ['id' => 'document', 'label' => 'Document']);
    $this->createMediaType('image', ['id' => 'image', 'label' => 'Image']);
    $this->createMediaType('oembed:video', ['id' => 'remote_video', 'queue_thumbnail_downloads' => TRUE]);
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    $this->createEntityReferenceField('node', 'page', 'field_media', 'Media', 'media', cardinality: -1);
    FieldStorageConfig::create(['entity_type' => 'node', 'field_name' => 'field_attachment', 'type' => 'file'])->save();
    FieldConfig::create(['entity_type' => 'node', 'bundle' => 'page', 'field_name' => 'field_attachment', 'label' => 'Attachment'])->save();
  }

  /**
   * Creates the site content, with one of each finding.
   *
   * The content is a page that uses every media item except one, a media item
   * that was deleted later, and a separate file.
   *
   * @return int
   *   The id of the deleted media item that the page references.
   */
  final protected function createSite(): int {
    $brochure = $this->createFile('public://brochure.pdf', 'brochure');
    $media = [
      $this->createFileMedia('document', 'Brochure', $brochure),
      $this->createFileMedia('document', 'Brochure (copy)', $brochure),
    ];
    // Media whose file entity is deleted after the media is saved.
    $floorPlan = $this->createFile('public://floor-plan.pdf', 'floor plan');
    $media[] = $this->createFileMedia('document', 'Floor plan', $floorPlan);
    $floorPlan->delete();
    // Media whose file entity has no file on disk.
    $media[] = $this->createFileMedia('image', 'Poster', $this->createFile('public://poster.png', NULL));
    $media[] = $this->createRemoteVideo();
    // Media that the page references, deleted after the page is saved. The
    // media is of the brochure, which other media are of, so no other report
    // lists the file.
    $retired = $this->createFileMedia('document', 'Old brochure', $brochure);
    $media[] = $retired;
    // Media that nothing uses.
    $this->createFileMedia('image', 'Old logo', $this->createFile('public://old-logo.png', base64_decode(self::PIXEL)));

    Node::create([
      'type' => 'page',
      'title' => 'Programme',
      'field_media' => \array_map(static fn (MediaInterface $item): int|string|null => $item->id(), $media),
      'field_attachment' => ['target_id' => $this->createFile('public://programme.pdf', 'programme')->id()],
    ])->save();
    $retired->delete();

    return (int) $retired->id();
  }

  /**
   * Creates the content of a tidy site, then builds the graph.
   *
   * Every media item is in use and has a separate file, and every file is in
   * a media item.
   */
  final protected function createTidySite(): void {
    $brochure = $this->createFileMedia('document', 'Brochure', $this->createFile('public://brochure.pdf', 'brochure'));
    $video = $this->createRemoteVideo();
    Node::create(['type' => 'page', 'title' => 'Programme', 'field_media' => [$brochure->id(), $video->id()]])->save();
    $this->build(['file', 'media', 'node']);
  }

  /**
   * Creates a permanent file entity, with the file on disk unless the contents are NULL.
   */
  final protected function createFile(string $uri, ?string $contents): FileInterface {
    if ($contents !== NULL) {
      file_put_contents($uri, $contents);
    }
    $file = File::create(['uri' => $uri, 'filename' => \basename($uri)]);
    $file->setPermanent();
    $file->save();

    return $file;
  }

  /**
   * Creates a media item of a file entity.
   */
  final protected function createFileMedia(string $type, string $name, FileInterface $file): MediaInterface {
    $mediaType = $this->container->get('entity_type.manager')->getStorage('media_type')->load($type);
    self::assertInstanceOf(MediaTypeInterface::class, $mediaType);
    $field = (string) $mediaType->getSource()->getSourceFieldDefinition($mediaType)?->getName();
    $media = Media::create(['bundle' => $type, 'name' => $name, $field => ['target_id' => $file->id()]]);
    $media->save();

    return $media;
  }

  /**
   * Creates a remote video, with the thumbnail that Drupal creates.
   */
  private function createRemoteVideo(): MediaInterface {
    $media = Media::create(['bundle' => 'remote_video', 'name' => 'Venue tour', 'field_media_oembed_video' => 'https://www.youtube.com/watch?v=GraphDemo03']);
    $media->save();

    return $media;
  }

  final protected function files(): FileNodes {
    return new FileNodes($this->graph, $this->container->get('router.route_provider'), $this->auditedRevisions());
  }

  final protected function map(): MediaFileMap {
    return new MediaFileMap($this->graph, $this->files());
  }

  /**
   * Gets the referrers service, which reads the test graph.
   */
  final protected function fileReferrers(): Reports\FileReferrers {
    return new Reports\FileReferrers(new Bridge\Usage\UsageResolver($this->graph), $this->container->get(GraphEntities::class), $this->container->get(GraphPresets::class), $this->files());
  }

}
