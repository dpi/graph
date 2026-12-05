<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Traits;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Drupal\auditfiles\AuditedGraph;
use Drupal\auditfiles\AuditfilesServiceProvider;
use Drupal\auditfiles\FileUsageGraphs;
use Drupal\file\Entity\File;
use Drupal\file\FileInterface;
use function Safe\file_put_contents;

/**
 * Creates files with file usage in a kernel test.
 */
trait FileUsageTrait {

  /**
   * A file id that no file entity has.
   */
  protected const UNMANAGED = '999';

  /**
   * Creates a file with usage, a file without usage, and usage of a file id that no file entity has.
   *
   * @return array{0: \Drupal\file\FileInterface, 1: \Drupal\file\FileInterface}
   *   The used file, then the unused file.
   */
  protected function files(): array {
    $used = $this->file('brochure.pdf');
    $unused = $this->file('stray.pdf');
    $this->container->get('file.usage')->add($used, 'file', 'user', '1');
    $this->container->get('database')->insert('file_usage')->fields([
      'fid' => (int) self::UNMANAGED,
      'module' => 'file',
      'type' => 'node',
      'id' => '1',
      'count' => 1,
    ])->execute();

    return [$used, $unused];
  }

  /**
   * Creates a permanent file entity, with the file on disk.
   */
  protected function file(string $name): FileInterface {
    file_put_contents('public://' . $name, $name);
    $file = File::create(['uri' => 'public://' . $name, 'filename' => $name]);
    $file->setPermanent();
    $file->save();

    return $file;
  }

  protected static function fileNode(FileInterface $file): Id\NodeId {
    return Bridge\Node\DrupalEntityNode::for(Bridge\Entity\EntityId::of('file', (string) $file->id()));
  }

  /**
   * Gets the audited graph, as the container would be built with the current test config.
   */
  protected function audited(): AuditedGraph {
    return new AuditedGraph(AuditfilesServiceProvider::fromStorage($this->container->get('config.storage')));
  }

  /**
   * Checks whether the audited graph has the file usage source, as the container would be built with the current test
   * config.
   */
  protected function graphs(): FileUsageGraphs {
    return new FileUsageGraphs($this->container->get('entity_type.manager'), $this->audited());
  }

}
