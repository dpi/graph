<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\Source\Load;

use Drupal\Core\Entity\Query\QueryInterface;

/**
 * Reads the results of an entity query with the types of the query results.
 *
 * @internal
 */
final class QueryResults
{
    /**
     * Normalises entity query to always return an array.
     *
     * Gets what an entity query found: revision id => entity id.
     *
     * @return array<int|string, int|string>
     */
    public static function ids(QueryInterface $query): array
    {
        $results = $query->execute();

        return is_array($results) ? $results : [];
    }

    /**
     * Gets what an aggregate query found: a row per group, with a value per
     * grouped field.
     *
     * The rows are read from mixed, since phpstan-drupal types the result of
     * every entity query as a list of ids.
     *
     * @return list<array<mixed>>
     */
    public static function rows(mixed $results): array
    {
        return is_array($results) ? array_filter($results, 'is_array') |> array_values(...) : [];
    }
}
