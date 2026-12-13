<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Unit;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Props;
use Drupal\auditfiles\MediaFileLink;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/**
 * Tests a media item and the file entity of the media source field.
 */
#[Attributes\CoversClass(MediaFileLink::class)]
#[Attributes\Group('auditfiles')]
final class MediaFileLinkTest extends TestCase {

  /**
   * Tests whether the file entity exists.
   *
   * The file entity exists when the graph has the file entity node, and the node is `present`. The node of a deleted
   * file entity, which a reference keeps, is not `present`.
   */
  public function testFileExists(): void {
    self::assertFalse(self::link(NULL)->fileExists());
    self::assertFalse(self::link(Props\NodeProps::of(['type' => 'file']))->fileExists());
    self::assertTrue(self::link(Props\NodeProps::of(['type' => 'file', Bridge\Node\DrupalEntityNode::PRESENT => TRUE]))->fileExists());
  }

  /**
   * Creates the link of a media item, with the file entity props.
   */
  private static function link(?Props\NodePropsInterface $fileProps): MediaFileLink {
    $media = Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('media', '1'));
    $props = Props\NodeProps::of(['type' => 'media', 'label' => 'Brochure']);

    return new MediaFileLink(
      media: Bridge\Node\DrupalEntityNode::fromStored($media, $props),
      props: $props,
      file: $fileProps === NULL ? NULL : Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('file', '1')),
      fileProps: $fileProps,
      onDisk: FALSE,
    );
  }

}
