<?php

/*
 * This file is part of dpi/graph-core.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Source\FileSystem;

/**
 * Creates the hidden part of a file node id: a keyed hash of the file uri
 * (HMAC-SHA256, the first 128 bits as hex).
 *
 * The id does not reveal the path, which can be private (such as the name of a
 * private file). But the id is always the same for the same uri and salt. So
 * code that knows a file uri finds the file node by hashing the uri again
 * (FileSystems::node()). A different salt gives different ids, so the ids of
 * one site reveal nothing about the ids of another site.
 */
final readonly class FileIds
{
    public function __construct(
        #[\SensitiveParameter]
        private string $salt,
    ) {
    }

    /**
     * @return non-empty-string
     *   32 hex digits
     */
    public function hash(FileUri $uri): string
    {
        return substr(hash_hmac('sha256', (string) $uri, $this->salt), 0, 32);
    }
}
