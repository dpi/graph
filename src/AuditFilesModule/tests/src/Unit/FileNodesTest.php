<?php

declare(strict_types=1);

namespace Drupal\Tests\auditfiles\Unit;

use Dpi\Graph\Adapter;
use Dpi\Graph\AdapterGraphStore;
use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Id;
use Dpi\Graph\Props;
use Drupal\auditfiles\AuditedRevisions;
use Drupal\auditfiles\FileNodes;
use Drupal\auditfiles\Settings\AuditfilesSettings;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use PHPUnit\Framework\Attributes;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;

/**
 * Tests reading the file nodes for the reports.
 */
#[Attributes\CoversClass(FileNodes::class)]
#[Attributes\Group('auditfiles')]
final class FileNodesTest extends TestCase {

  /**
   * Tests that a node of another class is an error.
   *
   * A store whose node factory does not have DrupalEntityNode returns a plain node for a file entity id. That is an
   * error, rather than a file that the reports skip.
   */
  public function testNodeOfAnotherClass(): void {
    $graph = new AdapterGraphStore(new Adapter\File\FileAdapter(\sys_get_temp_dir() . '/auditfiles-file-nodes-never-saved'));
    $graph->upsertNode(Id\NodeId::of(Bridge\Node\DrupalEntityNode::PREFIX . 'file:1'), Props\NodeProps::of([Bridge\Node\DrupalEntityNode::PRESENT => TRUE]));

    $this->expectException(\UnexpectedValueException::class);
    \iterator_to_array((new FileNodes($graph, $this->createStub(RouteProviderInterface::class), $this->revisions()))->entities());
  }

  /**
   * Tests the URL of the graph page of a node.
   *
   * The URL is the graph.node route of the graph module, when the route exists. Without the route, such as when the
   * graph UI is disabled, there is no URL.
   */
  public function testGraphRoute(): void {
    $graph = new AdapterGraphStore(new Adapter\File\FileAdapter(\sys_get_temp_dir() . '/auditfiles-file-nodes-never-saved'));
    $id = Id\NodeId::of(Bridge\Node\DrupalEntityNode::PREFIX . 'file:1');

    $routes = $this->createStub(RouteProviderInterface::class);
    $routes->method('getRoutesByNames')->willReturn(['graph.node' => new Route('/admin/graph/{subject}')]);
    $url = (new FileNodes($graph, $routes, $this->revisions()))->graph($id);
    self::assertNotNull($url);
    self::assertSame('graph.node', $url->getRouteName());
    self::assertSame(['subject' => $id->value], $url->getRouteParameters());

    $routes = $this->createStub(RouteProviderInterface::class);
    $routes->method('getRoutesByNames')->willReturn([]);
    self::assertNull((new FileNodes($graph, $routes, $this->revisions()))->graph($id));
  }

  /**
   * Gets the counted revision states, with settings that are never read.
   */
  private function revisions(): AuditedRevisions {
    return new AuditedRevisions(new AuditfilesSettings($this->createStub(ConfigFactoryInterface::class)));
  }

}
