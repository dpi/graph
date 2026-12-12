<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Cypher;

use Dpi\Graph\Filter;

/**
 * Translates a PathFilter into Cypher predicates over a path variable, and node
 * criteria into predicates over the node.
 *
 * Both Cypher adapters (FalkorDB and Neo4j) use this class.
 *
 * In Cypher, a missing property is null, and a comparison with null gives null,
 * which `all()` and WHERE treat as "drop the path". Each test is wrapped in
 * coalesce() to give the true-or-false behaviour that Condition documents:
 * false when the property is missing, except for `!=`.
 *
 * @internal
 */
final class CypherFilter
{
    /**
     * Tests each list with `all(x IN list WHERE ...)`, which Neo4j can push
     * into a shortestPath() search.
     *
     * A start node that is exempt from the node conditions is let through with
     * `v._qualifiedId = $from OR ...`, so the query must bind `$from` to the
     * qualified id of the start node. Skipping the start node with
     * `nodes(p)[1..]` would be simpler, but Neo4j cannot push a sliced list
     * into the search, and falls back to listing every path.
     *
     * @return array{0: list<string>, 1: array<string,mixed>}
     *   predicates to AND together, and the predicates' parameters
     */
    public static function compile(?Filter\PathFilter $filter, string $path = 'p'): array
    {
        $predicates = [];
        $params = [];

        foreach ([[$filter->edges ?? [], 'e', "relationships({$path})"], [$filter->nodes ?? [], 'v', "nodes({$path})"]] as [$conditions, $var, $list]) {
            if ([] !== $conditions) {
                [$test, $conditionParams] = self::conditions($conditions, $var, "f{$var}");
                $params += $conditionParams;
                if ('v' === $var && true === $filter?->exemptStart) {
                    $test = "{$var}._qualifiedId = \$from OR ({$test})";
                }
                $predicates[] = self::all($var, $list, $test);
            }
        }

        return [$predicates, $params];
    }

    /**
     * Writes every condition in $conditions on $var, joined with AND, with
     * parameters named $prefix0, $prefix1...
     *
     * @param non-empty-list<Filter\Condition> $conditions
     *
     * @return array{0: string, 1: array<string,mixed>}
     *   the test, and the test parameters
     */
    public static function conditions(array $conditions, string $var, string $prefix): array
    {
        $tests = [];
        $params = [];
        foreach ($conditions as $i => $condition) {
            $param = "{$prefix}{$i}";
            $tests[] = self::test($condition, $var, $param);
            $params[$param] = $condition->value;
        }

        return [implode(' AND ', $tests), $params];
    }

    /**
     * Writes every text match in $matches on $var, joined with AND, with
     * parameters named $prefix0, $prefix1...
     *
     * $string writes, in the syntax of the engine, an expression that gives the
     * property value when the value is a string, and null otherwise. STARTS
     * WITH or toLower() on a number is an error on FalkorDB (and toLower() is
     * an error on Neo4j), so only strings may reach those functions.
     *
     * @param non-empty-list<Filter\TextMatch> $matches
     * @param \Closure(string): string $string
     *
     * @return array{0: string, 1: array<string,mixed>}
     *   the test, and the test parameters
     */
    public static function text(array $matches, string $var, string $prefix, \Closure $string): array
    {
        $tests = [];
        $params = [];
        foreach ($matches as $i => $match) {
            $param = "{$prefix}{$i}";
            [$value, $text] = [$string(self::property($var, $match->prop)), "\${$param}"];
            if ($match->ignoreCase) {
                [$value, $text] = ["toLower({$value})", "toLower({$text})"];
            }
            $op = match ($match->op) {
                Filter\TextOp::StartsWith => 'STARTS WITH',
                Filter\TextOp::EndsWith => 'ENDS WITH',
                Filter\TextOp::Contains => 'CONTAINS',
            };
            $tests[] = "coalesce({$value} {$op} {$text}, false)";
            $params[$param] = $match->text;
        }

        return [implode(' AND ', $tests), $params];
    }

    /**
     * Returns `var.`name``, with any backtick in the name doubled.
     */
    public static function property(string $var, string $name): string
    {
        return "{$var}.`" . str_replace('`', '``', $name) . '`';
    }

    /**
     * Returns `all(x IN list WHERE test)`.
     *
     * `test` is never null, because each test is wrapped in coalesce().
     */
    private static function all(string $var, string $list, string $test): string
    {
        return "all({$var} IN {$list} WHERE {$test})";
    }

    private static function test(Filter\Condition $c, string $var, string $param): string
    {
        $ref = self::property($var, $c->prop);

        return match ($c->op) {
            Filter\Op::Eq => "coalesce({$ref} = \${$param}, false)",
            Filter\Op::Ne => "coalesce({$ref} <> \${$param}, true)",
            Filter\Op::Lt => "coalesce({$ref} < \${$param}, false)",
            Filter\Op::Lte => "coalesce({$ref} <= \${$param}, false)",
            Filter\Op::Gt => "coalesce({$ref} > \${$param}, false)",
            Filter\Op::Gte => "coalesce({$ref} >= \${$param}, false)",
            Filter\Op::In => "coalesce({$ref} IN \${$param}, false)",
        };
    }
}
