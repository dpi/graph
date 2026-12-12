<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Cypher;

use Dpi\Graph\Adapter;
use Dpi\Graph\Algorithm;
use Dpi\Graph\Filter;
use Dpi\Graph\Id;
use Dpi\Graph\Node;
use Dpi\Graph\Props;
use Dpi\Graph\Props\EdgeProps;
use Dpi\Graph\Support;
use Dpi\Graph\Traversal;

/**
 * The code the Cypher adapters (FalkorDB, Neo4j) share: the data model, every
 * query, and the mapping of results.
 *
 * A subclass supplies how to run a query, the schema and reset statements, and
 * any native algorithms (algorithms()).
 *
 * The queries keep to the common core of Cypher, and user input goes only
 * through parameters. Property names and hop limits cannot be parameters:
 * names are quoted with backticks, and a subclass may reject names its engine
 * cannot handle (assertPropertyName()).
 */
abstract class AbstractCypherAdapter implements Adapter\GraphAdapterInterface, Adapter\Storage\NodeFactoryAwareInterface, Adapter\Storage\PropsFactoryAwareInterface, Algorithm\Search\Source\SearchSourceInterface
{
    use Adapter\Storage\IdPropertyTrait;
    use Adapter\Storage\NodeFactoryAwareTrait;
    use Adapter\Storage\PropsFactoryAwareTrait;
    use Algorithm\AlgorithmProviderTrait;

    protected const IMPORT_CHUNK = 500;

    /**
     * How many node ids each frontier query of explore() sends.
     */
    private const FRONTIER_CHUNK = 1000;

    /**
     * Projects a path variable `p` as {nodes: [props...], edgeProps:
     * [props...]}.
     *
     * Edges are always followed forwards, so edge i runs from node i to node
     * i+1. PHP adds `from` and `to` (see toPath()), which keeps map projections
     * and startNode()/endNode() out of the query.
     */
    public const PATH_PROJECTION = <<<'CYPHER'
        [n IN nodes(p) | properties(n)] AS nodes,
        [r IN relationships(p) | properties(r)] AS edgeProps
        CYPHER;

    /**
     * Runs a Cypher query and returns the rows as plain associative arrays:
     * nested maps and lists become arrays, and no driver objects are returned.
     *
     * @param array<string,mixed> $params
     *
     * @return list<array<string,mixed>>
     */
    abstract protected function query(string $cypher, array $params = [], bool $write = false): array;

    /**
     * Runs a read whose result may have many rows:
     * `{$match} RETURN <expression> AS <column>, ... {$order}`.
     *
     * A subclass may fetch such a result in a cheaper form than row by row; the
     * rows are the same either way.
     *
     * @param string $match
     *   the query up to RETURN
     * @param array<string, string> $columns
     *   column => expression, in the order returned
     * @param string $order
     *   ORDER BY, SKIP and LIMIT (each optional, on the columns), or ''
     * @param array<string,mixed> $params
     *
     * @return list<array<string,mixed>>
     */
    protected function select(string $match, array $columns, string $order, array $params): array
    {
        $return = implode(', ', array_map(static fn (string $column, string $expression): string => "{$expression} AS {$column}", array_keys($columns), $columns));

        return $this->query("{$match} RETURN {$return}{$order}", $params);
    }

    /**
     * Returns an expression that gives the value of $property when the value is
     * a string, and null otherwise (see CypherFilter::text()).
     */
    abstract protected function stringOrNull(string $property): string;

    /**
     * Checks a property name before a filter puts the name into a query.
     *
     * By default, every name is allowed, because CypherFilter quotes names.
     *
     * @throws Props\UnsupportedPropertyNameException
     *   when the engine cannot use the name
     */
    protected function assertPropertyName(string $name): void
    {
    }

    /**
     * How import() sends a batch: the expression that import() UNWINDs, and the
     * value of the $rows parameter.
     *
     * By default, the parameter is the rows themselves, as a list of maps.
     *
     * @param list<array<string,mixed>> $rows
     *
     * @return array{string, mixed}
     */
    protected function unwindRows(array $rows): array
    {
        return ['$rows', $rows];
    }

    /**
     * For ensureSchema(): empties a graph that was stored before nodes had
     * qualified ids (a node without `_qualifiedId`).
     *
     * Such a graph cannot be read, and is loaded again from the graph sources.
     */
    final protected function resetEarlierLayout(): void
    {
        if ([] !== $this->query('MATCH (n:Node) WHERE n._qualifiedId IS NULL RETURN 1 AS n LIMIT 1')) {
            $this->reset();
        }
    }

    /**
     * A graph that does not exist yet (as in FalkorDB) returns no rows, which
     * counts as zero.
     */
    public function counts(): Adapter\GraphCounts
    {
        return Adapter\GraphCounts::lazy(
            fn (): int => max(0, Support\Value::int($this->query('MATCH (n:Node) RETURN count(n) AS n')[0]['n'] ?? 0)),
            fn (): int => max(0, Support\Value::int($this->query('MATCH (:Node)-[r:EDGE]->(:Node) RETURN count(r) AS n')[0]['n'] ?? 0)),
        );
    }

    final public function upsertNode(Id\NodeId $nodeId, Props\NodePropsInterface $nodeProps): void
    {
        $id = $this->storageIds()->qualified($nodeId);

        $this->query(
            'MERGE (n:Node {_qualifiedId: $id}) SET n += $props',
            ['id' => $id, 'props' => self::stored($id, $nodeProps->toArray())],
            write: true,
        );
    }

    final public function loadNode(Id\NodeId $nodeId): ?Node\NodeWithProps
    {
        $id = $this->storageIds()->qualified($nodeId);
        $rows = $this->query('MATCH (n:Node {_qualifiedId: $id}) RETURN properties(n) AS props', ['id' => $id]);

        return [] === $rows ? null : $this->nodeOfMap(Support\Value::map($rows[0]['props'] ?? null));
    }

    /**
     * Applies all the criteria in the query: ids through the index, each
     * property test in WHERE, and each edge test as a pattern comprehension,
     * followed by ORDER BY, SKIP and LIMIT.
     *
     * FalkorDB has no EXISTS subquery and allows no pattern comprehension in
     * WHERE, so the edge tests go in WITH. Each edge test gets a separate WITH,
     * because FalkorDB (graph module 60004) drops every row when one WITH
     * contains two pattern comprehensions.
     */
    final public function nodes(?Filter\Criteria\NodeCriteriaInterface $criteria = null): iterable
    {
        $query = Adapter\Query\NodeQuery::of($criteria, $this->storageIds());
        if ([] === $query->ids) {
            return;
        }

        [$tests, $params] = $this->where($query->tests, 'n');
        if (null !== $query->ids) {
            $params['ids'] = $query->ids;
        }
        $with = [];
        foreach ($query->edges as $i => $test) {
            $pattern = Traversal\Direction::In === $test->direction ? "(n)<-[e{$i}:EDGE]-()" : "(n)-[e{$i}:EDGE]->()";
            $where = '';
            if ([] !== $test->conditions) {
                array_map(fn (Filter\Condition $c) => $this->assertPropertyName($c->prop), $test->conditions);
                [$where, $conditionParams] = CypherFilter::conditions($test->conditions, "e{$i}", "e{$i}c");
                $where = " WHERE {$where}";
                $params += $conditionParams;
            }
            $with[] = " WITH n, [{$pattern}{$where} | 1] AS edges{$i} WHERE size(edges{$i}) " . ($test->exists ? '> 0' : '= 0');
        }

        $match = (null === $query->ids ? 'MATCH (n:Node)' : 'UNWIND $ids AS id MATCH (n:Node {_qualifiedId: id})')
            . ([] === $tests ? '' : ' WHERE ' . implode(' AND ', $tests))
            . implode('', $with);
        $order = ($query->ordered() ? ' ORDER BY id' : '')
            . ($query->offset > 0 ? " SKIP {$query->offset}" : '')
            . (null === $query->limit ? '' : " LIMIT {$query->limit}");

        foreach ($this->select($match, ['props' => 'properties(n)', 'id' => 'n._qualifiedId'], $order, $params) as $row) {
            $node = $this->nodeOfMap(Support\Value::map($row['props'] ?? null), $query->class);

            yield $node->node => $node->props;
        }
    }

    final public function deleteNode(Id\NodeId $nodeId): bool
    {
        $id = $this->storageIds()->qualified($nodeId);
        // DETACH DELETE would also remove the STEPs of a saved path through the
        // node, which would leave a shorter path.
        $onPath = $this->query('MATCH (s:SavedPath)-[:STEP]->(:Node {_qualifiedId: $id}) RETURN s.id AS id LIMIT 1', ['id' => $id]);
        if ([] !== $onPath) {
            throw new \InvalidArgumentException("Node '{$nodeId}' is on saved path '" . Support\Value::string($onPath[0]['id'] ?? null) . "'");
        }

        return self::counted($this->query('MATCH (n:Node {_qualifiedId: $id}) DETACH DELETE n RETURN count(*) AS n', ['id' => $id], write: true));
    }

    final public function connect(Id\NodeId $fromId, Id\NodeId $toId, Props\EdgePropsInterface $edgeProps): void
    {
        [$from, $to] = $this->storageIds()->qualifiedList($fromId, $toId);
        $props = $edgeProps->toArray();

        $rows = $this->query(
            'MATCH (a:Node {_qualifiedId: $from}), (b:Node {_qualifiedId: $to})
             MERGE (a)-[r:EDGE]->(b)' . self::withProps($props, 'r') . '
             RETURN count(r) AS n',
            ['from' => $from, 'to' => $to, 'props' => $props],
            write: true,
        );

        if (($rows[0]['n'] ?? 0) === 0) {
            throw new \InvalidArgumentException("Unknown node: {$fromId} or {$toId}");
        }
    }

    /**
     * Applies all the criteria in the query.
     *
     * The query uses the index for the first of ids, start nodes or end nodes
     * that the criteria give. The rest of the criteria, and each property test,
     * go in WHERE, followed by ORDER BY, SKIP and LIMIT.
     *
     * The WITH between finding the nodes and following the edge keeps FalkorDB
     * on the index: in one pattern with an UNWIND variable, FalkorDB follows
     * every edge in the graph for each id, then filters.
     */
    final public function edges(?Filter\Criteria\EdgeCriteriaInterface $criteria = null): iterable
    {
        $query = Adapter\Query\EdgeQuery::of($criteria, $this->storageIds(), $this->propsFactory());
        if ($query->none()) {
            return;
        }

        [$tests, $params] = $this->where($query->tests, 'r');
        if (null !== $query->ids) {
            $match = 'UNWIND $pairs AS pair MATCH (a:Node {_qualifiedId: pair.f}), (b:Node {_qualifiedId: pair.t}) WITH a, b MATCH (a)-[r:EDGE]->(b)';
            $params['pairs'] = array_map(static fn (array $id): array => ['f' => $id[0], 't' => $id[1]], $query->ids);
        } elseif (null !== $query->from) {
            $match = 'UNWIND $from AS f MATCH (a:Node {_qualifiedId: f}) WITH a MATCH (a)-[r:EDGE]->(b:Node)';
        } elseif (null !== $query->to) {
            $match = 'UNWIND $to AS t MATCH (b:Node {_qualifiedId: t}) WITH b MATCH (a:Node)-[r:EDGE]->(b)';
        } else {
            $match = 'MATCH (a:Node)-[r:EDGE]->(b:Node)';
        }
        // Test start and end nodes in WHERE only when the query does not
        // already match by those nodes.
        if (null !== $query->from) {
            $params['from'] = $query->from;
            if (null !== $query->ids) {
                $tests[] = 'a._qualifiedId IN $from';
            }
        }
        if (null !== $query->to) {
            $params['to'] = $query->to;
            if (null !== $query->ids || null !== $query->from) {
                $tests[] = 'b._qualifiedId IN $to';
            }
        }

        $match .= [] === $tests ? '' : ' WHERE ' . implode(' AND ', $tests);
        $order = ($query->ordered() ? ' ORDER BY src, dst' : '')
            . ($query->offset > 0 ? " SKIP {$query->offset}" : '')
            . (null === $query->limit ? '' : " LIMIT {$query->limit}");

        foreach ($this->select($match, ['src' => 'a._qualifiedId', 'dst' => 'b._qualifiedId', 'props' => 'properties(r)'], $order, $params) as $row) {
            $edge = $this->storageIds()->edge(Support\Value::string($row['src'] ?? null), Support\Value::string($row['dst'] ?? null));
            yield $edge => $this->edgePropsOf($edge, Support\Value::map($row['props'] ?? null));
        }
    }

    /**
     * Writes the property tests on $var (a node or an edge) as predicates to
     * AND together, with the predicates' parameters.
     *
     * @return array{0: list<string>, 1: array<string,mixed>}
     */
    private function where(Adapter\Query\PropTests $propTests, string $var): array
    {
        $params = [];
        $tests = [];
        foreach ([...$propTests->conditions, ...$propTests->text] as $test) {
            $this->assertPropertyName($test->prop);
        }
        if ([] !== $propTests->conditions) {
            [$tests[], $conditionParams] = CypherFilter::conditions($propTests->conditions, $var, 'c');
            $params += $conditionParams;
        }
        if ([] !== $propTests->text) {
            [$tests[], $textParams] = CypherFilter::text($propTests->text, $var, 't', $this->stringOrNull(...));
            $params += $textParams;
        }

        return [$tests, $params];
    }

    final public function disconnect(Id\NodeId $fromId, Id\NodeId $toId): bool
    {
        [$from, $to] = $this->storageIds()->qualifiedList($fromId, $toId);

        return self::counted($this->query(
            'MATCH (:Node {_qualifiedId: $from})-[r:EDGE]->(:Node {_qualifiedId: $to}) DELETE r RETURN count(*) AS n',
            ['from' => $from, 'to' => $to],
            write: true,
        ));
    }

    final public function savePath(Id\PathId $pathId, array $nodeIds, Props\Props $pathProps): void
    {
        [$id, $nodeIds, $props] = [$pathId->value, $this->storageIds()->qualifiedList(...$nodeIds), $pathProps->toArray()];

        // The MATCH below silently skips unknown nodes, which would store a
        // shorter path.
        $known = $this->query(
            'MATCH (n:Node) WHERE n._qualifiedId IN $ids RETURN count(n) AS n',
            ['ids' => $nodeIds |> array_unique(...) |> array_values(...)],
        );
        if (($known[0]['n'] ?? 0) !== count(array_unique($nodeIds))) {
            throw new \InvalidArgumentException('Unknown node in path');
        }

        $this->query(
            'MERGE (s:SavedPath {id: $id})' . self::withProps($props, 's') . '
             WITH s
             OPTIONAL MATCH (s)-[old:STEP]->()
             DELETE old
             WITH DISTINCT s
             UNWIND range(0, size($ids) - 1) AS i
             MATCH (n:Node {_qualifiedId: $ids[i]})
             CREATE (s)-[:STEP {seq: i}]->(n)',
            ['id' => $id, 'ids' => $nodeIds, 'props' => $props],
            write: true,
        );
    }

    final public function loadPath(Id\PathId $pathId): ?Traversal\SavedPath
    {
        $id = $pathId->value;
        $steps = $this->query(
            'MATCH (s:SavedPath {id: $id})-[st:STEP]->(n:Node)
             RETURN properties(s) AS path, properties(n) AS node, st.seq AS seq
             ORDER BY seq',
            ['id' => $id],
        );
        if ([] === $steps) {
            return null;
        }

        $nodes = Support\Value::maps(array_column($steps, 'node'));
        $ids = array_map(static fn (array $n): string => Support\Value::string($n[Adapter\Storage\StorageIds::QUALIFIED_ID_PROPERTY] ?? null), $nodes);

        $edges = [];
        foreach ($this->query(
            'MATCH (a:Node)-[r:EDGE]->(b:Node)
             WHERE a._qualifiedId IN $ids AND b._qualifiedId IN $ids
             RETURN a._qualifiedId AS src, b._qualifiedId AS dst, properties(r) AS props',
            ['ids' => $ids |> array_unique(...) |> array_values(...)],
        ) as $row) {
            $edges[Support\Value::string($row['src'] ?? null) . "\0" . Support\Value::string($row['dst'] ?? null)] = Support\Value::map($row['props'] ?? null);
        }

        return new Traversal\SavedPath($pathId, Props\Props::of(array_diff_key(Support\Value::map($steps[0]['path'] ?? null), ['id' => true])), array_map($this->nodeOfMap(...), $nodes), $this->pathEdges($ids, $edges));
    }

    final public function paths(): iterable
    {
        $steps = [];
        foreach ($this->query('MATCH (s:SavedPath)-[st:STEP]->(n:Node) RETURN s.id AS id, n._qualifiedId AS node ORDER BY st.seq') as $step) {
            $steps[Support\Value::string($step['id'] ?? null)][] = Support\Value::string($step['node'] ?? null);
        }
        foreach ($this->query('MATCH (s:SavedPath) RETURN s.id AS id, properties(s) AS props') as $path) {
            $id = Support\Value::string($path['id'] ?? null);

            yield $this->storageIds()->path($id, $steps[$id] ?? [], array_diff_key(Support\Value::map($path['props'] ?? null), ['id' => true]));
        }
    }

    final public function deletePath(Id\PathId $id): bool
    {
        return self::counted($this->query('MATCH (s:SavedPath {id: $id}) DETACH DELETE s RETURN count(*) AS n', ['id' => $id->value], write: true));
    }

    /**
     * Imports with UNWIND in batches: one round trip per chunk instead of one
     * per row.
     *
     * import() merges duplicates before sending a batch, and the last copy
     * wins, as in the SQL adapter. Not every engine applies the same node or
     * edge twice in one UNWIND in row order (FalkorDB keeps whichever
     * properties the engine happens to apply last), so a batch must contain no
     * duplicates. Edge rows without props go in a separate query, following the
     * empty-map rule in the class docblock. A node row always has props,
     * because the node id is among the props.
     */
    final public function import(iterable $nodes, iterable $edges): void
    {
        [$nodes, $edges] = [$this->storageIds()->nodes($nodes), $this->storageIds()->edges($edges)];
        $rows = [];
        foreach ($nodes as $id => $props) {
            $rows[$id] = ['id' => $id, 'props' => array_replace($rows[$id]['props'] ?? self::stored($id, []), $props)];
            if (count($rows) >= static::IMPORT_CHUNK) {
                $this->flushNodes($rows);
                $rows = [];
            }
        }
        $this->flushNodes($rows);

        $rows = [];
        foreach ($edges as [$from, $to, $props]) {
            $key = "{$from}\0{$to}";
            $rows[$key] = ['from' => $from, 'to' => $to, 'props' => array_replace($rows[$key]['props'] ?? [], $props)];
            if (count($rows) >= static::IMPORT_CHUNK) {
                $this->flushEdges($rows);
                $rows = [];
            }
        }
        $this->flushEdges($rows);
    }

    /**
     * Reads one hop per query: the edges of the frontier nodes, with the edges'
     * and the far nodes' properties, which the exploration keeps for the found
     * routes' data.
     *
     * The work follows the part of the graph reached, rather than the number of
     * paths. Listing every path in Cypher instead costs edges-per-node raised
     * to the depth, which timed out on a 100k-node graph with 4 edges per node.
     */
    final public function explore(string $from, int $maxHops, Algorithm\Search\SearchScope $scope): Algorithm\Search\Exploration\ExplorationInterface
    {
        /** @var array<string, array<string,mixed>> $nodes the node maps read so far, by qualified id */
        $nodes = [];
        /** @var array<string, array<string,mixed>> $edges the edge properties read so far, by "from\0to" */
        $edges = [];

        return new Algorithm\Search\Exploration\FrontierExploration(
            $from,
            $maxHops,
            $scope,
            function (string $id) use (&$nodes): ?array {
                foreach ($this->query('MATCH (n:Node {_qualifiedId: $id}) RETURN properties(n) AS node', ['id' => $id]) as $row) {
                    return $nodes[$id] = Support\Value::map($row['node'] ?? null);
                }

                return null;
            },
            function (array $ids, Algorithm\Search\SearchScope $scope) use (&$nodes, &$edges): array {
                $in = Traversal\Direction::In === $scope->direction;
                $pattern = $in ? '(a:Node)<-[e:EDGE]-(b:Node)' : '(a:Node)-[e:EDGE]->(b:Node)';
                $rows = [];
                foreach (array_chunk($ids, self::FRONTIER_CHUNK) as $chunk) {
                    foreach ($this->select(
                        "MATCH {$pattern} WHERE a._qualifiedId IN \$ids",
                        ['near' => 'a._qualifiedId', 'far' => 'b._qualifiedId', 'edge' => 'properties(e)', 'node' => 'properties(b)'],
                        '',
                        ['ids' => $chunk],
                    ) as $row) {
                        [$near, $far] = [Support\Value::string($row['near'] ?? null), Support\Value::string($row['far'] ?? null)];
                        $props = Support\Value::map($row['edge'] ?? null);
                        $nodes[$far] ??= Support\Value::map($row['node'] ?? null);
                        $edges[$in ? "{$far}\0{$near}" : "{$near}\0{$far}"] = $props;
                        $rows[] = [$near, $far, $props];
                    }
                }

                return $rows;
            },
            static function (array $ids) use (&$nodes): array {
                return array_intersect_key($nodes, array_flip($ids));
            },
            function (array $ids, array $pairs) use (&$nodes, &$edges): Algorithm\Search\Route\RouteData {
                $found = [];
                foreach ($pairs as [$x, $y]) {
                    $found["{$x}\0{$y}"] = $this->edgeOf($x, $y, $edges["{$x}\0{$y}"] ?? []);
                }

                return new Algorithm\Search\Route\RouteData(array_combine($ids, array_map(fn (string $id): Node\NodeWithProps => $this->nodeOfMap($nodes[$id]), $ids)), $found);
            },
        );
    }

    /**
     * The algorithms that search in PHP over explore(), for the algorithms of a
     * subclass to fall back on.
     */
    final protected function defaultAlgorithms(): Algorithm\DefaultAlgorithms
    {
        return new Algorithm\DefaultAlgorithms($this, $this, $this->storageIds());
    }

    /**
     * The default algorithms over explore().
     *
     * A subclass adds the native algorithms of the engine.
     */
    protected function algorithms(): Algorithm\Algorithms
    {
        return $this->defaultAlgorithms()->all();
    }

    /**
     * @param list<array<string,mixed>> $rows
     *   the result of a `RETURN count(*) AS n` delete
     */
    private static function counted(array $rows): bool
    {
        return Support\Value::int($rows[0]['n'] ?? 0) > 0;
    }

    /**
     * @param array<string, array{id: string, props: array<string,mixed>}> $rows
     *   unique nodes, with the props as stored (stored())
     */
    private function flushNodes(array $rows): void
    {
        if ([] !== $rows) {
            [$unwind, $param] = $this->unwindRows(array_values($rows));
            $this->query("UNWIND {$unwind} AS row MERGE (n:Node {_qualifiedId: row.id}) SET n += row.props", ['rows' => $param], write: true);
        }
    }

    /**
     * @param array<string, array{from: string, to: string, props: array<string,mixed>}> $rows
     *   unique edges
     */
    private function flushEdges(array $rows): void
    {
        [$plain, $withProps] = self::splitByProps($rows);

        $groups = [] === $plain ? [] : [[array_map(static fn (array $r): array => ['from' => $r['from'], 'to' => $r['to']], $plain), '']];
        if ([] !== $withProps) {
            $groups[] = [$withProps, ' SET r += row.props'];
        }

        foreach ($groups as [$group, $set]) {
            [$unwind, $param] = $this->unwindRows($group);
            $result = $this->query(
                "UNWIND {$unwind} AS row
                 MATCH (a:Node {_qualifiedId: row.from}), (b:Node {_qualifiedId: row.to})
                 MERGE (a)-[r:EDGE]->(b){$set}
                 RETURN count(r) AS n",
                ['rows' => $param],
                write: true,
            );
            if (($result[0]['n'] ?? 0) !== count($group)) {
                throw new \InvalidArgumentException('Unknown node in edges');
            }
        }
    }

    /**
     * @template R of array{props: array<string,mixed>}
     *
     * @param array<string, R> $rows
     *
     * @return array{0: list<R>, 1: list<R>}
     *   [rows without props, rows with props]
     */
    private static function splitByProps(array $rows): array
    {
        /** @var array<string, R> $withProps (the callback narrows the element type, and phpstan loses R) */
        $withProps = array_filter($rows, static fn (array $row): bool => [] !== $row['props']);

        return [array_values(array_diff_key($rows, $withProps)), array_values($withProps)];
    }

    /**
     * Builds a node from the map that the graph stores for the node.
     *
     * The map contains the node properties, including the qualified id and the
     * id.
     *
     * @template T of Node\NodeInterface
     *
     * @param array<string,mixed> $map
     * @param class-string<T>|null $class
     *   the class the node must be, or null for any
     *
     * @return Node\NodeWithProps<T>
     *
     * @throws \UnexpectedValueException
     *   when the node factory builds a node that is not of $class
     */
    private function nodeOfMap(array $map, ?string $class = null): Node\NodeWithProps
    {
        $id = Support\Value::string($map[Adapter\Storage\StorageIds::QUALIFIED_ID_PROPERTY] ?? null);

        return $this->nodeOf($id, self::propsOf($id, $map), $class);
    }

    /**
     * Returns the map of a node without the qualified id.
     *
     * When the id is in `id` (StorageIds::DEFAULT_PROPERTY), also removes `id`.
     * An id in any other property stays, because node properties keep an id
     * stored in any other property (see AdapterGraphStore).
     *
     * @param string $id
     *   the node qualified id
     * @param array<string,mixed> $map
     *
     * @return array<string,mixed>
     */
    private static function propsOf(string $id, array $map): array
    {
        unset($map[Adapter\Storage\StorageIds::QUALIFIED_ID_PROPERTY]);
        if (str_starts_with($id, Adapter\Storage\StorageIds::DEFAULT_PROPERTY . ':')) {
            unset($map[Adapter\Storage\StorageIds::DEFAULT_PROPERTY]);
        }

        return $map;
    }

    /**
     * Returns the node properties in stored form: with the id in the id
     * property, and also in `id`, for ad-hoc Cypher queries.
     *
     * The qualified id is the node MERGE key.
     *
     * @param string $id
     *   the node qualified id
     * @param array<string,mixed> $props
     *
     * @return array<string,mixed>
     */
    private static function stored(string $id, array $props): array
    {
        return [...$props, ...Adapter\Storage\StorageIds::idProps($id)];
    }

    /**
     * Turns a row from PATH_PROJECTION into a Path.
     *
     * Edge i, between node i and node i+1, gets `from` and `to`.
     *
     * @param array<string,mixed> $row
     *   {nodes: list<map>, edgeProps: list<map>, weight?: number, cost?:
     *   number}
     */
    final protected function toPath(array $row): Traversal\Path
    {
        $nodes = Support\Value::maps($row['nodes'] ?? null);
        $edges = [];
        foreach (Support\Value::maps($row['edgeProps'] ?? null) as $i => $props) {
            $edges[] = $this->edgeOf(Support\Value::string($nodes[$i][Adapter\Storage\StorageIds::QUALIFIED_ID_PROPERTY] ?? null), Support\Value::string($nodes[$i + 1][Adapter\Storage\StorageIds::QUALIFIED_ID_PROPERTY] ?? null), $props);
        }

        return new Traversal\Path(array_map($this->nodeOfMap(...), $nodes), $edges, Support\Value::number($row['weight'] ?? null), Support\Value::number($row['cost'] ?? null));
    }

    /**
     * Returns ` SET var += $props`, or an empty string when there are no props
     * (see the class docblock).
     *
     * @param array<string,mixed> $props
     */
    private static function withProps(array $props, string $var): string
    {
        return [] === $props ? '' : " SET {$var} += \$props";
    }
}
