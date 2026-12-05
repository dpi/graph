<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Node;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;

/**
 * A graph node for the file usage that Drupal records for a file id.
 *
 * Drupal records file usage in the `file_usage` table (`file.usage`). The node id is `drupal:file-usage:fid`, such as
 * `drupal:file-usage:12`. A file id with any usage has one node, however many modules and entities the usage names.
 * The node has an edge to the file entity node (FileUsageSource).
 *
 * The node exists only while the file id has usage. The file id comes from the usage, whether or not a file entity
 * has the id. The file entity node has `present` (EntityNodeInterface::PRESENT) only when the file entity exists.
 *
 * The node `type` is `file-usage`, the `label` is "File usage", and `fileId` is the file id. FileUsageNodePass adds
 * this class to the node factory of the site (DrupalNodeFactory), so the store reads the node back as this class.
 *
 * @internal
 */
final readonly class FileUsageNode implements Node\NodeInterface, \Stringable {
  public const PREFIX = 'drupal:file-usage:';

  /**
   * The node `type`, where an entity node has the entity type.
   */
  public const NODE_TYPE = 'file-usage';

  private function __construct(
    public string $fileId,
  ) {
    if ('' === $fileId) {
      throw new \InvalidArgumentException('A file usage needs a file id');
    }
  }

  /**
   * Creates the node for the usage of a file id.
   *
   * @throws \InvalidArgumentException
   *   When the file id is empty.
   */
  public static function of(string $fileId): self {
    return new self(fileId: $fileId);
  }

  /**
   * Checks whether a stored node is a file usage node.
   */
  public static function applies(Id\NodeId $nodeId, Props\NodePropsInterface $props): bool {
    return \str_starts_with($nodeId->value, self::PREFIX);
  }

  /**
   * @throws \InvalidArgumentException
   *   When the stored node is not a file usage node.
   */
  public static function fromStored(Id\NodeId $nodeId, Props\NodePropsInterface $props): static {
    if (!self::applies($nodeId, $props)) {
      throw new \InvalidArgumentException(\sprintf('A file usage node is %sfid, got "%s"', self::PREFIX, $nodeId->value));
    }

    return new self(fileId: \substr($nodeId->value, \strlen(self::PREFIX)));
  }

  public function id(): Id\NodeId {
    return Id\NodeId::of(self::PREFIX . $this->fileId);
  }

  /**
   * Gets the node id of the file entity that the usage is of, whether or not the file entity exists.
   */
  public function file(): Id\NodeId {
    return Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('file', $this->fileId));
  }

  public function props(): Props\NodeProps {
    return Props\NodeProps::of([
      'type' => self::NODE_TYPE,
      'label' => 'File usage',
      'fileId' => $this->fileId,
    ]);
  }

  public function __toString(): string {
    return $this->id()->value;
  }

}
