<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Unit;

use Dpi\Graph\Id;
use Dpi\Graph\Source;
use Drupal\auditfiles\FileSystemKind;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;

/**
 * Tests the kind of file system that stores a file.
 */
#[Attributes\CoversClass(FileSystemKind::class)]
#[Attributes\Group('auditfiles')]
final class FileSystemKindTest extends TestCase {

  /**
   * Tests the kind of a file node, by the node id prefix.
   *
   * A file node of another class, such as a file system of a module, has no kind.
   */
  public function testOf(): void {
    $uri = Source\FileSystem\FileUri::parse('public://brochure.pdf');
    $ids = new Source\FileSystem\FileIds('salt');
    self::assertSame(FileSystemKind::Local, FileSystemKind::of(Source\FileSystem\LocalFileNode::create($uri, $ids)));
    self::assertSame(FileSystemKind::Flysystem, FileSystemKind::of(Source\FileSystem\FlysystemFileNode::create($uri, $ids)));
    self::assertSame(FileSystemKind::S3, FileSystemKind::of(Source\FileSystem\S3FileNode::create($uri, $ids)));

    $other = $this->createStub(Source\FileSystem\FileNodeInterface::class);
    $other->method('id')->willReturn(Id\NodeId::of('file:other:brochure'));
    self::assertNull(FileSystemKind::of($other));
  }

  /**
   * Tests the prefix and the label of each kind.
   */
  public function testPrefixAndLabel(): void {
    self::assertSame(Source\FileSystem\LocalFileNode::PREFIX, FileSystemKind::Local->prefix());
    self::assertSame(Source\FileSystem\FlysystemFileNode::PREFIX, FileSystemKind::Flysystem->prefix());
    self::assertSame(Source\FileSystem\S3FileNode::PREFIX, FileSystemKind::S3->prefix());
    self::assertSame('Local', FileSystemKind::Local->label()->getUntranslatedString());
    self::assertSame('Flysystem', FileSystemKind::Flysystem->label()->getUntranslatedString());
    self::assertSame('S3', FileSystemKind::S3->label()->getUntranslatedString());
  }

}
