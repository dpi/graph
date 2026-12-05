<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\File;

use Dpi\Graph\Support;

use function Safe\fwrite;
use function Safe\json_encode;
use function Safe\stream_get_contents;

/**
 * The JSON format: nodes.json, edges.json and paths.json, with all properties.
 *
 * @internal
 *
 * @implements FileFormat<'nodes.json'|'edges.json'|'paths.json'>
 */
final class JsonFormat implements FileFormat
{
    private const FILES = ['nodes.json', 'edges.json', 'paths.json'];

    private const FLAGS = \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR;

    public function names(): array
    {
        return self::FILES;
    }

    public function encode(array $rows, array $files): void
    {
        foreach (self::FILES as $i => $name) {
            fwrite($files[$name], json_encode($rows[$i], self::FLAGS) . "\n");
        }
    }

    public function decode(array $files): array
    {
        [$nodes, $edges, $paths] = array_map(
            static fn (string $name): array => isset($files[$name]) ? Support\Value::maps(json_decode(stream_get_contents($files[$name]), true, flags: \JSON_THROW_ON_ERROR)) : [],
            self::FILES,
        );

        return [$nodes, $edges, $paths];
    }
}
