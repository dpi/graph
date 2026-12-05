<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\Storage;

use Dpi\Graph\Adapter\GraphAdapterInterface;

/**
 * Represents a namespace within a storage.
 *
 * A graph namespace keeps one graph apart from other graphs in the same
 * storage, particularly useful for testing.
 *
 * Each adapter decides which namespaces are valid
 * (GraphAdapterInterface::acceptsNamespace()), because the namespace becomes
 * part of storage names: tables, labels, graphs, keys or directories.
 * GraphNamespace has helpers to check namespaces and to find existing
 * namespaces. Null is the default namespace, which uses the plain storage
 * names.
 */
final class GraphNamespace
{
    /**
     * Returns the namespace unchanged, or throws \InvalidArgumentException when
     * the namespace does not match $pattern.
     *
     * @param string $pattern
     *   the regex for valid namespaces
     * @param string $rule
     *   a description of $pattern, for the error message
     */
    public static function check(?string $namespace, string $pattern, string $rule): ?string
    {
        if (null !== $namespace && 1 !== preg_match($pattern, $namespace)) {
            throw new \InvalidArgumentException(sprintf('A graph namespace here is %s, got "%s"', $rule, $namespace));
        }

        return $namespace;
    }

    /**
     * Finds the namespaces in a list of storage names, such as table names.
     *
     * For each name that matches $namePattern, the first group of $namePattern
     * captures a namespace. The namespace is kept when the namespace also
     * matches $namespacePattern. Other names, such as default namespace names,
     * are skipped. Returns the namespaces sorted, without duplicates.
     *
     * For example, the tables `graph_a_nodes`, `graph_a_edges`, `graph_b_nodes`
     * and `other`, with the name pattern `/^graph_(.+)_nodes$/`, give
     * `['a', 'b']`.
     *
     * @param iterable<string> $names
     *   the names of tables, graphs, labels, keys or directories
     * @param string $namePattern
     *   a regex that matches a namespaced name; the first group captures the
     *   namespace
     * @param string $namespacePattern
     *   the regex for valid namespaces
     *
     * @return list<string>
     */
    public static function extract(iterable $names, string $namePattern, string $namespacePattern): array
    {
        $namespaces = [];
        foreach ($names as $each) {
            if (1 === preg_match($namePattern, $each, $m) && 1 === preg_match($namespacePattern, $m[1])) {
                $namespaces[$m[1]] = $m[1];
            }
        }
        sort($namespaces);

        return $namespaces;
    }
}
