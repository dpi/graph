<?php

declare(strict_types=1);

namespace Drupal\auditfiles;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Props;

/**
 * A media item and the file entity of the media source field.
 *
 * The media source is a file entity. The media item and the file entity are as the graph has them (MediaFileMap).
 *
 * @internal
 */
final readonly class MediaFileLink {

  /**
   * @param \Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode $media
   *   The media item node.
   * @param \Dpi\Graph\Props\NodePropsInterface $props
   *   The media item props.
   * @param \Dpi\Graph\Id\NodeId|null $file
   *   The node of the file entity that the media source field references. NULL when the graph has no edge for the
   *   source field. The field is empty, or the file entity was deleted, so the graph has no node to link to.
   * @param \Dpi\Graph\Props\NodePropsInterface|null $fileProps
   *   The file entity props. NULL when the graph has no file entity node.
   * @param bool $onDisk
   *   Whether the file entity has an edge to the file node (Relation::FILE). Only a file on disk or in Flysystem has
   *   the edge.
   */
  public function __construct(
    public Bridge\Node\DrupalEntityNode $media,
    public Props\NodePropsInterface $props,
    public ?Id\NodeId $file,
    public ?Props\NodePropsInterface $fileProps,
    public bool $onDisk,
  ) {
  }

  /**
   * Checks whether the file entity exists.
   *
   * The file entity exists when the graph has the file entity node, and the node has `present`.
   */
  public function fileExists(): bool {
    return $this->fileProps?->bool(Bridge\Node\DrupalEntityNode::PRESENT) === TRUE;
  }

}
