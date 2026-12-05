<?php

/*
 * This file is part of dpi/graph.
 *
 * SPDX-License-Identifier: BSD-3-Clause
 * License text: https://spdx.org/licenses/BSD-3-Clause.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Tools\PhpCsFixer;

use PhpCsFixer\Fixer\Comment\HeaderCommentFixer;
use PhpCsFixer\Fixer\FixerInterface;
use PhpCsFixer\Fixer\WhitespacesAwareFixerInterface;
use PhpCsFixer\FixerDefinition\CodeSample;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\FixerDefinition\FixerDefinitionInterface;
use PhpCsFixer\Tokenizer\Tokens;
use PhpCsFixer\WhitespacesFixerConfig;

use function Safe\file_get_contents;
use function Safe\json_decode;

/**
 * Adds a license header comment with the package name and SPDX license.
 *
 * The package is the `name` in the nearest composer.json above the file,
 * up to the project directory. The license is chosen by path prefix.
 * For example, a file in `src/Core/` gets this header:
 *
 * ```
 * /*
 *  * This file is part of dpi/graph-core.
 *  *
 *  * SPDX-License-Identifier: BSD-3-Clause
 *  * License text: https://spdx.org/licenses/BSD-3-Clause.html
 *  *\/
 * ```
 *
 * An existing header comment is replaced, so a change to the header text
 * is applied to every file on the next run.
 */
final class LicenseHeaderFixer implements FixerInterface, WhitespacesAwareFixerInterface
{
    /**
     * Header comment fixers keyed by header text.
     *
     * @var array<string, HeaderCommentFixer>
     */
    private array $fixers = [];

    /**
     * Package names keyed by directory, or null outside every package.
     *
     * @var array<string, string|null>
     */
    private array $packages = [];

    private ?WhitespacesFixerConfig $whitespacesConfig = null;

    private readonly string $root;

    /**
     * @param string $root
     *   the project directory that path prefixes are relative to
     * @param string $defaultLicense
     *   the SPDX license id for files outside every path prefix
     * @param array<string, string> $licenses
     *   SPDX license ids keyed by path prefix, e.g.
     *   `['src/Bridge/Drupal/' => 'AGPL-3.0-or-later']`
     */
    public function __construct(
        string $root,
        private readonly string $defaultLicense,
        private readonly array $licenses,
    ) {
        $this->root = rtrim($root, '/');
    }

    public function isCandidate(Tokens $tokens): bool
    {
        return $this->defaultFixer()->isCandidate($tokens);
    }

    public function isRisky(): bool
    {
        return false;
    }

    public function fix(\SplFileInfo $file, Tokens $tokens): void
    {
        $path = $this->relativePath($file);
        $this->fixer($this->header($this->package($path), $this->license($path)))->fix($file, $tokens);
    }

    public function getDefinition(): FixerDefinitionInterface
    {
        return new FixerDefinition(
            'Adds a license header comment with the package name and SPDX license, both chosen by path.',
            [new CodeSample("<?php\n\ndeclare(strict_types=1);\n")],
        );
    }

    public function getName(): string
    {
        return 'Graph/license_header';
    }

    public function getPriority(): int
    {
        return $this->defaultFixer()->getPriority();
    }

    public function supports(\SplFileInfo $file): bool
    {
        return true;
    }

    public function setWhitespacesConfig(WhitespacesFixerConfig $config): void
    {
        $this->whitespacesConfig = $config;
        foreach ($this->fixers as $fixer) {
            $fixer->setWhitespacesConfig($config);
        }
    }

    /**
     * Builds the header text for a package and license.
     *
     * The package line is skipped when no composer.json names a package.
     */
    private function header(?string $package, string $license): string
    {
        $lines = null === $package ? [] : ['This file is part of ' . $package . '.', ''];
        $lines[] = 'SPDX-License-Identifier: ' . $license;
        $lines[] = 'License text: https://spdx.org/licenses/' . $license . '.html';

        return implode("\n", $lines);
    }

    /**
     * Gets the header comment fixer for a header text, creating it once.
     */
    private function fixer(string $header): HeaderCommentFixer
    {
        if (!isset($this->fixers[$header])) {
            $fixer = new HeaderCommentFixer();
            $fixer->configure([
                'header' => $header,
                'comment_type' => HeaderCommentFixer::HEADER_COMMENT,
                'location' => 'after_open',
                'separate' => 'both',
            ]);
            if (null !== $this->whitespacesConfig) {
                $fixer->setWhitespacesConfig($this->whitespacesConfig);
            }
            $this->fixers[$header] = $fixer;
        }

        return $this->fixers[$header];
    }

    /**
     * Gets the header comment fixer for the project package and default license.
     *
     * The candidate check and priority are the same for every header text.
     */
    private function defaultFixer(): HeaderCommentFixer
    {
        return $this->fixer($this->header($this->package('.'), $this->defaultLicense));
    }

    /**
     * Gets a file path relative to the project directory.
     */
    private function relativePath(\SplFileInfo $file): string
    {
        $path = $file->getRealPath();
        $path = false === $path ? $file->getPathname() : $path;

        return str_starts_with($path, $this->root . '/') ? substr($path, \strlen($this->root) + 1) : $path;
    }

    /**
     * Gets the SPDX license id for the longest path prefix matching a file.
     */
    private function license(string $path): string
    {
        $matched = '';
        $license = $this->defaultLicense;
        foreach ($this->licenses as $prefix => $prefixLicense) {
            if (str_starts_with($path, $prefix) && \strlen($prefix) > \strlen($matched)) {
                $matched = $prefix;
                $license = $prefixLicense;
            }
        }

        return $license;
    }

    /**
     * Gets the package name from the nearest composer.json above a path.
     *
     * Directories are checked from the path up to the project directory.
     * Each directory result is stored, so each composer.json is read once.
     *
     * @param string $path
     *   a file or directory path relative to the project directory, or `.`
     *   for the project directory
     */
    private function package(string $path): ?string
    {
        $directory = '.' === $path ? '.' : \dirname($path);
        if (\array_key_exists($directory, $this->packages)) {
            return $this->packages[$directory];
        }

        $package = null;
        $composerFile = $this->root . '/' . $directory . '/composer.json';
        if (is_file($composerFile)) {
            $composer = json_decode(file_get_contents($composerFile), true);
            if (\is_array($composer) && \is_string($composer['name'] ?? null)) {
                $package = $composer['name'];
            }
        }
        if (null === $package && '.' !== $directory) {
            $package = $this->package($directory);
        }

        return $this->packages[$directory] = $package;
    }
}
