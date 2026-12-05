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
 * A package folder that is split into its own GitHub repository.
 */
final readonly class SplitPackage
{
    /**
     * @param list<string> $prefixes
     */
    private function __construct(
        public string $path,
        public string $repo,
        public array $prefixes,
        public ComposerFile $composer,
    ) {
    }

    /**
     * Creates a package from an entry of the split map.
     *
     * The composer.json of the package folder is read too. The package name
     * comes from that file, so the split map does not repeat it.
     *
     * @param string $path
     *   the package folder, e.g. `src/Core`
     * @param array<mixed> $entry
     *   the entry: `repo` and optional `prefixes`
     */
    public static function fromMap(string $repository, string $path, array $entry): self
    {
        $repo = $entry['repo'] ?? null;
        $prefixes = $entry['prefixes'] ?? [$path];
        if (!\is_string($repo) || 1 !== preg_match('#^[\w.-]+/[\w.-]+$#', $repo)) {
            throw new \RuntimeException(\sprintf('%s: %s needs `repo`, e.g. dpi/graph-core.', SplitMap::FILE, $path));
        }
        $list = [];
        foreach (\is_array($prefixes) ? $prefixes : [null] as $prefix) {
            if (!\is_string($prefix) || '' === $prefix || str_contains($prefix, ' ')) {
                throw new \RuntimeException(\sprintf('%s: %s `prefixes` must be a list of splitsh-lite prefixes.', SplitMap::FILE, $path));
            }
            $list[] = $prefix;
        }
        if ([] === $list) {
            throw new \RuntimeException(\sprintf('%s: %s `prefixes` must not be empty.', SplitMap::FILE, $path));
        }

        return new self(
            path: $path,
            repo: $repo,
            prefixes: $list,
            composer: ComposerFile::read($repository . '/' . $path . '/composer.json'),
        );
    }

    /**
     * Gets the package name from composer.json, e.g. `dpi/graph-core`.
     */
    public function name(): string
    {
        return $this->composer->name() ?? throw new \RuntimeException(\sprintf('%s has no name.', $this->composer->file));
    }

    /**
     * Checks whether a path is part of the split of this package.
     *
     * A splitsh-lite prefix is `from`, `from:to` or `from:to:exclude...`. Each
     * exclude matches a folder name at the top level of `from` only, as in
     * splitsh-lite itself. For example, `src/Core::Adapter` covers
     * `src/Core/Node` but not `src/Core/Adapter/Bridge`.
     */
    public function covers(string $path): bool
    {
        foreach ($this->prefixes as $prefix) {
            $parts = explode(':', $prefix);
            $from = $parts[0];
            $excludes = \array_slice($parts, 2);
            if ($path !== $from && !str_starts_with($path, $from . '/')) {
                continue;
            }
            $relative = substr($path, \strlen($from) + 1);
            if ('' === $relative || !\in_array(explode('/', $relative)[0], $excludes, true)) {
                return true;
            }
        }

        return false;
    }
}
