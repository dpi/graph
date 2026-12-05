<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\File;

use Dpi\Graph\Adapter;
use Dpi\Graph\Source;

/**
 * The `json` source: the JSON files (nodes.json, edges.json, paths.json) that a
 * file:// connection writes to a directory.
 *
 * When given an adapter instead of a directory, the source reads the adapter
 * data. The bench uses this to reuse the graph of a file connection.
 */
#[Source\AsGraphSource(
    name: 'json',
    label: 'JSON files',
    description: 'A graph saved as JSON files, by a file connection.',
)]
final class FileSource extends AbstractFileSource
{
    protected static function format(): Adapter\File\FileFormat
    {
        return new Adapter\File\JsonFormat();
    }
}
