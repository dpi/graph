<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\FileSystem;

use Dpi\Graph\Props;
use Dpi\Graph\Source;

/**
 * The `filesystem` source: every file in each file system, as a node with
 * `present`.
 *
 * Only this source sets `present`.
 *
 * The source has no edges. Other sources that link to a file create the edge,
 * and find the file node with FileSystems::node().
 */
#[Source\AsGraphSource(
    name: 'filesystem',
    label: 'Files on disk',
    description: 'Each file in the file systems, such as local directories and Flysystem storage.',
)]
final readonly class FileSystemSource implements Source\GraphSourceInterface
{
    public function __construct(
        private FileSystems $fileSystems,
    ) {
    }

    /**
     * Counts the files by listing all files.
     */
    public function nodeCount(): int
    {
        $count = 0;
        foreach ($this->fileSystems as $fileSystem) {
            foreach ($fileSystem->files() as $_) {
                ++$count;
            }
        }

        return $count;
    }

    public function edgeCount(): int
    {
        return 0;
    }

    /**
     * @return \Generator<FileNodeInterface, Props\NodePropsInterface>
     */
    public function nodes(): \Generator
    {
        foreach ($this->fileSystems as $fileSystem) {
            foreach ($fileSystem->files() as $file) {
                $node = $fileSystem->node($file->uri);

                yield $node => $node->props(file: $file);
            }
        }
    }

    public function edges(): iterable
    {
        yield from [];
    }

    public function paths(): iterable
    {
        yield from [];
    }

    /**
     * @throws \InvalidArgumentException
     *   always, because the source has no edges to connect a pair
     */
    public function pairs(int $count, int $hops): array
    {
        return Source\Bench\RandomWalk::pairs([], 1, $count, $hops);
    }
}
