<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Adapter\File;

use Dpi\Graph\Adapter;

/**
 * Builds a FileAdapter (JSON files) from a DSN such as file:///path/to/directory.
 */
#[Adapter\Factory\AsGraphAdapter(
    label: 'Files (JSON)',
    schemes: ['file'],
    dsn: 'file:///path/to/directory',
)]
final class FileAdapterFactory implements Adapter\Factory\GraphAdapterFactoryInterface
{
    public function create(Adapter\Factory\Dsn $dsn): FileAdapter
    {
        $format = match ($dsn->getOption('format', 'json')) {
            'json' => new JsonFormat(),
            default => throw new \InvalidArgumentException(sprintf("A file:// DSN takes ?format=json, got '%s'", http_build_query($dsn->getOptions()))),
        };

        return new FileAdapter($dsn->getHost() . $dsn->getPath(), $format);
    }

    public function supports(Adapter\Factory\Dsn $dsn): bool
    {
        return 'file' === $dsn->getScheme();
    }
}
