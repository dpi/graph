<?php

declare(strict_types=1);

namespace Drupal\Tests\graph\Double;

use Dpi\Graph\Algorithm;
use Dpi\Graph\Filter;
use Dpi\Graph\GraphStoreInterface;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Profile;
use Dpi\Graph\Props;
use Dpi\Graph\Traversal;

/**
 * Counts how often each algorithm of a graph store is asked for.
 *
 * Every call is passed on to the store. A test reads the counts to check how many searches some code runs, such as
 * the Reachable searches of the Graph tab.
 */
final class CountingGraphStore implements GraphStoreInterface {

  /**
   * The number of times each algorithm was asked for, by algorithm class.
   *
   * @var array<class-string<\Dpi\Graph\Algorithm\Algorithm>, int<1, max>>
   */
  public array $algorithms = [];

  public function __construct(
    private readonly GraphStoreInterface $graph,
  ) {
  }

  /**
   * Gets the number of times an algorithm was asked for.
   *
   * @phpstan-param class-string<\Dpi\Graph\Algorithm\Algorithm> $algorithm
   */
  public function count(string $algorithm): int {
    return $this->algorithms[$algorithm] ?? 0;
  }

  public function algorithm(string $algorithm): Algorithm\Algorithm {
    $this->algorithms[$algorithm] = ($this->algorithms[$algorithm] ?? 0) + 1;

    return $this->graph->algorithm($algorithm);
  }

  public function supports(string $algorithm): bool {
    return $this->graph->supports($algorithm);
  }

  public function ensureSchema(): void {
    $this->graph->ensureSchema();
  }

  public function reset(): void {
    $this->graph->reset();
  }

  public function upsertNode(Id\NodeId $id, Props\NodePropsInterface $props): void {
    $this->graph->upsertNode($id, $props);
  }

  public function loadNode(Id\NodeId $id): ?Node\NodeWithProps {
    return $this->graph->loadNode($id);
  }

  public function nodes(?Filter\Criteria\NodeCriteriaInterface $criteria = NULL): iterable {
    return $this->graph->nodes($criteria);
  }

  public function deleteNode(Id\NodeId $id): bool {
    return $this->graph->deleteNode($id);
  }

  public function connect(Id\NodeId $from, Id\NodeId $to, Props\EdgePropsInterface $props): void {
    $this->graph->connect($from, $to, $props);
  }

  public function edges(?Filter\Criteria\EdgeCriteriaInterface $criteria = NULL): iterable {
    return $this->graph->edges($criteria);
  }

  public function disconnect(Id\NodeId $from, Id\NodeId $to): bool {
    return $this->graph->disconnect($from, $to);
  }

  public function savePath(Id\PathId $id, iterable $nodeIds, ?Props\Props $props = NULL): void {
    $this->graph->savePath($id, $nodeIds, $props);
  }

  public function loadPath(Id\PathId $id): ?Traversal\SavedPath {
    return $this->graph->loadPath($id);
  }

  public function paths(): iterable {
    return $this->graph->paths();
  }

  public function deletePath(Id\PathId $id): bool {
    return $this->graph->deletePath($id);
  }

  public function import(iterable $nodes, iterable $edges = []): void {
    $this->graph->import($nodes, $edges);
  }

  public function lastLoad(): ?Profile\GraphLoad {
    return $this->graph->lastLoad();
  }

}
