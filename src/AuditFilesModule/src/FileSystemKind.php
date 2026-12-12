<?php

declare(strict_types=1);

namespace Drupal\auditfiles;

use Dpi\Graph\Source;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * The kind of file system that stores a file.
 *
 * Each kind has a node class, such as LocalFileNode, and the node ids of that class start with the kind prefix.
 *
 * @internal
 */
enum FileSystemKind: string {

  case Local = 'local';
  case Flysystem = 'flysystem';
  case S3 = 's3';

  /**
   * Gets the file system kind of a file node, by the node id prefix.
   *
   * Returns NULL for a file node of another class.
   */
  public static function of(Source\FileSystem\FileNodeInterface $node): ?self {
    foreach (self::cases() as $kind) {
      if (\str_starts_with($node->id()->value, $kind->prefix())) {
        return $kind;
      }
    }

    return NULL;
  }

  /**
   * Gets the prefix of the file node ids of this kind.
   */
  public function prefix(): string {
    return match ($this) {
      self::Local => Source\FileSystem\LocalFileNode::PREFIX,
      self::Flysystem => Source\FileSystem\FlysystemFileNode::PREFIX,
      self::S3 => Source\FileSystem\S3FileNode::PREFIX,
    };
  }

  /**
   * Gets the kind name, as the reports show the name.
   */
  public function label(): TranslatableMarkup {
    return match ($this) {
      self::Local => new TranslatableMarkup('Local'),
      self::Flysystem => new TranslatableMarkup('Flysystem'),
      self::S3 => new TranslatableMarkup('S3'),
    };
  }

}
