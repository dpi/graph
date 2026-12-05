<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tools\Split;

/**
 * A monorepo release tag: a series name and a version, e.g. `core/0.1.0`.
 */
final readonly class ReleaseTag
{
    private function __construct(
        public string $series,
        public string $version,
    ) {
    }

    /**
     * Parses a tag name.
     *
     * The version is `major.minor.patch` with an optional `-alphaN`, `-betaN`
     * or `-rcN` suffix, and no `v`. drupal.org and Composer both accept this
     * form.
     *
     * @param string $tag
     *   the tag name without `refs/tags/`, e.g. `auditfiles/5.0.0-alpha1`
     */
    public static function parse(string $tag): self
    {
        if (1 !== preg_match('#^(?<series>[a-z0-9-]+)/(?<version>\d+\.\d+\.\d+(?:-(?:alpha|beta|rc)\d+)?)$#', $tag, $matches)) {
            throw new \RuntimeException(\sprintf('Tag %s is not a release tag such as core/0.1.0 or auditfiles/5.0.0-beta1.', $tag));
        }

        return new self(
            series: $matches['series'],
            version: $matches['version'],
        );
    }

    /**
     * Checks whether the version is in a version line, e.g. 0.1.3 in `0.1.x`.
     */
    public function isInLine(string $line): bool
    {
        return str_starts_with($this->version, substr($line, 0, -1));
    }
}
