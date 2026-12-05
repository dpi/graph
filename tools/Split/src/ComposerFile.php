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
 * A composer.json file, read only.
 */
final readonly class ComposerFile
{
    /**
     * @param array<string, mixed> $data
     */
    private function __construct(
        public string $file,
        private array $data,
    ) {
    }

    /**
     * Reads a composer.json file from disk.
     */
    public static function read(string $file): self
    {
        $contents = is_file($file) ? file_get_contents($file) : false;
        if (false === $contents) {
            throw new \RuntimeException(\sprintf('%s could not be read.', $file));
        }
        try {
            $data = json_decode($contents, true, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException(\sprintf('%s is not valid JSON: %s.', $file, $e->getMessage()), previous: $e);
        }
        $object = [];
        foreach (\is_array($data) ? $data : [null] as $key => $value) {
            if (!\is_string($key)) {
                throw new \RuntimeException(\sprintf('%s is not a JSON object.', $file));
            }
            $object[$key] = $value;
        }

        return new self(
            file: $file,
            data: $object,
        );
    }

    /**
     * Gets the package name.
     */
    public function name(): ?string
    {
        $name = $this->data['name'] ?? null;

        return \is_string($name) ? $name : null;
    }

    /**
     * Gets the branch alias of a branch, e.g. `0.1.x-dev` for `dev-main`.
     */
    public function branchAlias(string $branch): ?string
    {
        $extra = $this->data['extra'] ?? null;
        $aliases = \is_array($extra) ? $extra['branch-alias'] ?? null : null;
        $alias = \is_array($aliases) ? $aliases[$branch] ?? null : null;

        return \is_string($alias) ? $alias : null;
    }

    /**
     * Gets the constraints of `require` and `require-dev`, keyed by package.
     *
     * @return array<string, string>
     */
    public function requirements(): array
    {
        $requirements = [];
        foreach (['require', 'require-dev'] as $key) {
            $list = $this->data[$key] ?? [];
            if (!\is_array($list)) {
                continue;
            }
            foreach ($list as $package => $constraint) {
                if (\is_string($package) && \is_string($constraint)) {
                    $requirements[$package] = $constraint;
                }
            }
        }

        return $requirements;
    }
}
