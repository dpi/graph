<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Traits;

use Drupal\block_content\BlockContentInterface;
use Drupal\block_content\Entity\BlockContent;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\file\Entity\File;
use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\media\Entity\Media;

/**
 * Creates the fields and entities that the graph tests link together.
 */
trait GraphEntityCreationTrait {

  /**
   * Creates an entity_reference_revisions field to paragraphs.
   */
  protected function createParagraphsField(string $entityTypeId, string $bundle, string $name): void {
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => $entityTypeId,
      'type' => 'entity_reference_revisions',
      'cardinality' => -1,
      'settings' => ['target_type' => 'paragraph'],
    ])->save();
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => $entityTypeId,
      'bundle' => $bundle,
      'settings' => ['handler' => 'default:paragraph'],
    ])->save();
  }

  /**
   * Creates an image media item with a file.
   */
  protected function createImage(string $filename): Media {
    $file = File::create([
      'uri' => 'public://' . $filename,
      'filename' => $filename,
    ]);
    $file->setPermanent();
    $file->save();
    $media = Media::create([
      'bundle' => 'image',
      'name' => $filename,
      'field_media_image' => ['target_id' => $file->id(), 'alt' => $filename],
    ]);
    $media->save();

    return $media;
  }

  /**
   * Creates block content that is not reusable, the same as Layout Builder creates for an inline block.
   *
   * @phpstan-param array<string, mixed> $values
   */
  protected function createInlineBlock(string $type, array $values = []): BlockContentInterface {
    $block = BlockContent::create(['type' => $type, 'info' => $type, 'reusable' => FALSE] + $values);
    $block->save();

    return $block;
  }

  /**
   * Builds a section with an inline block in each named region.
   *
   * @param string $layout
   *   The layout plugin.
   * @param array<string, \Drupal\block_content\BlockContentInterface> $blocks
   *   The blocks, keyed by region.
   * @param string $label
   *   The administrative label, if any.
   */
  protected static function layoutSection(string $layout, array $blocks, string $label = ''): Section {
    $components = [];
    foreach ($blocks as $region => $block) {
      $uuid = \Drupal::service('uuid')->generate();
      $components[$uuid] = new SectionComponent($uuid, $region, [
        'id' => 'inline_block:' . $block->bundle(),
        'label' => $block->label(),
        'block_revision_id' => $block->getRevisionId(),
      ]);
    }

    return new Section($layout, $label === '' ? [] : ['label' => $label], $components);
  }

}
