<?php

declare(strict_types=1);

namespace Drupal\auditfiles;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Source;
use Drupal\auditfiles\Source\FileUsageSource;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Url;

/**
 * Reads the file nodes that the reports list.
 *
 * The nodes are file entity nodes, media nodes of a file entity, and the nodes of files in the site file systems. Each
 * node is read from the audited graph store (auditfiles.graph_store).
 *
 * Nodes are selected by node id prefix. The node factory also uses the prefix to choose the node class. The store
 * returns each node as the class in the `class` of NodeCriteria. A node of another class means the node factory does
 * not have the class, which is an error.
 *
 * The reports count a reference only in the counted revision states ($revisions).
 *
 * @internal
 */
final readonly class FileNodes {

  public function __construct(
    private GraphStoreInterface $graph,
    private RouteProviderInterface $routes,
    public AuditedRevisions $revisions,
  ) {
  }

  /**
   * Matches a usage edge.
   *
   * A usage edge goes from a usage node (FileUsageSource) to the file entity node that the usage is of.
   */
  public static function usage(): Filter\Condition {
    return Filter\Condition::eq('relation', FileUsageSource::RELATION);
  }

  /**
   * Matches a reference edge.
   *
   * A reference edge is any edge other than usage, such as the edge of a file or image field (ReferenceFieldListener).
   */
  public static function reference(): Filter\Condition {
    return Filter\Condition::ne('relation', FileUsageSource::RELATION);
  }

  /**
   * Matches the edge from a file entity to the file node.
   *
   * The entity source adds the edge only when a file system has the file of the file entity.
   */
  public static function onDisk(): Filter\Condition {
    return Filter\Condition::eq('relation', Bridge\Source\Edge\Relation::FILE);
  }

  /**
   * Matches a `uri` that contains the search, ignoring case.
   *
   * The search is the report filter (ReportQuery::$search).
   *
   * @return list<\Dpi\Graph\Filter\TextMatch>
   *   The match, or an empty list without a search.
   */
  public static function uriContains(?string $search): array {
    return $search === NULL ? [] : [Filter\TextMatch::contains('uri', $search, TRUE)];
  }

  /**
   * Gets the URL of the graph page of a node (graph.node).
   *
   * Each report links the listed nodes to the graph page. Returns NULL when the route does not exist, such as when the
   * graph UI is disabled.
   */
  public function graph(Id\NodeId $id): ?Url {
    return $this->routes->getRoutesByNames(['graph.node']) !== [] ? Url::fromRoute('graph.node', ['subject' => $id->value]) : NULL;
  }

  /**
   * Reads the file entity nodes that match the edges, text and conditions.
   *
   * A node with `present` is a loaded file entity. A node without `present` is a file id that only usage links to.
   *
   * @param bool $present
   *   Whether the nodes have `present`.
   * @param list<\Dpi\Graph\Filter\EdgeExists> $edges
   *   The tests of the node edges.
   * @param list<\Dpi\Graph\Filter\TextMatch> $text
   *   The text matches, in addition to the match of the id.
   * @param list<\Dpi\Graph\Filter\Condition> $conditions
   *   The conditions, such as the report filter (ReportQuery::$conditions).
   * @param list<\Dpi\Graph\Id\NodeId>|null $ids
   *   The file entity nodes to read, or NULL for every file entity node.
   *
   * @return \Generator<\Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode, \Dpi\Graph\Props\NodePropsInterface>
   *   The nodes, in no order.
   *
   * @throws \UnexpectedValueException
   *   When the node factory builds a node that is not a DrupalEntityNode.
   */
  public function entities(bool $present = TRUE, array $edges = [], array $text = [], array $conditions = [], ?array $ids = NULL): \Generator {
    $criteria = new Filter\Criteria\NodeCriteria(
      $present ? [Bridge\Node\DrupalEntityNode::PRESENT => TRUE] : [],
      ids: $ids,
      conditions: [...($present ? [] : [Filter\Condition::ne(Bridge\Node\DrupalEntityNode::PRESENT, TRUE)]), ...$conditions],
      text: [Filter\TextMatch::startsWith('id', Bridge\Node\DrupalEntityNode::PREFIX . 'file:'), ...$text],
      edges: $edges,
      class: Bridge\Node\DrupalEntityNode::class,
    );
    yield from $this->graph->nodes($criteria);
  }

  /**
   * Reads the media nodes with `present` that match the text, edges and conditions.
   *
   * With $ofFiles, only media whose source is a file entity are read (EntityPropsListener::MANAGED_FILE). Media of
   * remote content, such as a remote video, are skipped. Without $ofFiles, every media item is read.
   *
   * @param list<\Dpi\Graph\Filter\TextMatch> $text
   *   The text matches, in addition to the match of the id.
   * @param list<\Dpi\Graph\Filter\EdgeExists> $edges
   *   The tests of the node edges.
   * @param bool $ofFiles
   *   Whether to read only media whose source is a file entity.
   * @param list<\Dpi\Graph\Filter\Condition> $conditions
   *   The conditions, such as the report filter (ReportQuery::$conditions).
   *
   * @return \Generator<\Dpi\Graph\Bridge\Drupal\Node\DrupalEntityNode, \Dpi\Graph\Props\NodePropsInterface>
   *   The nodes, in no order.
   *
   * @throws \UnexpectedValueException
   *   When the node factory builds a node that is not a DrupalEntityNode.
   */
  public function media(array $text = [], array $edges = [], bool $ofFiles = TRUE, array $conditions = []): \Generator {
    $criteria = new Filter\Criteria\NodeCriteria(
      [Bridge\Node\DrupalEntityNode::PRESENT => TRUE] + ($ofFiles ? [Bridge\Source\EventListener\EntityPropsListener::MANAGED_FILE => TRUE] : []),
      conditions: $conditions,
      text: [Filter\TextMatch::startsWith('id', Bridge\Node\DrupalEntityNode::PREFIX . 'media:'), ...$text],
      edges: $edges,
      class: Bridge\Node\DrupalEntityNode::class,
    );
    yield from $this->graph->nodes($criteria);
  }

  /**
   * Matches a `label` that contains the search, ignoring case.
   *
   * The search is the filter of a media report (ReportQuery::$search).
   *
   * @return list<\Dpi\Graph\Filter\TextMatch>
   *   The match, or an empty list without a search.
   */
  public static function labelContains(?string $search): array {
    return $search === NULL ? [] : [Filter\TextMatch::contains('label', $search, TRUE)];
  }

  /**
   * Reads the file nodes that match the conditions, text and edges.
   *
   * @param list<\Dpi\Graph\Filter\Condition> $conditions
   *   The conditions.
   * @param list<\Dpi\Graph\Filter\TextMatch> $text
   *   The text matches, in addition to the match of the id.
   * @param \Drupal\auditfiles\FileSystemKind|null $kind
   *   The file system kind of the files. NULL for every kind.
   * @param list<\Dpi\Graph\Filter\EdgeExists> $edges
   *   The tests of the node edges.
   *
   * @return \Generator<\Dpi\Graph\Source\FileSystem\FileNodeInterface, \Dpi\Graph\Props\NodePropsInterface>
   *   The nodes, local files first, in no order.
   *
   * @throws \UnexpectedValueException
   *   When the node factory builds a node that is not a FileNodeInterface.
   */
  public function files(array $conditions = [], array $text = [], ?FileSystemKind $kind = NULL, array $edges = []): \Generator {
    foreach ($kind === NULL ? FileSystemKind::cases() : [$kind] as $each) {
      $criteria = new Filter\Criteria\NodeCriteria(
        conditions: $conditions,
        text: [Filter\TextMatch::startsWith('id', $each->prefix()), ...$text],
        edges: $edges,
        class: Source\FileSystem\FileNodeInterface::class,
      );
      yield from $this->graph->nodes($criteria);
    }
  }

}
