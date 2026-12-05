<?php

/*
 * This file is part of dpi/graph-drupal.
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 * License text: https://spdx.org/licenses/AGPL-3.0-or-later.html
 */

declare(strict_types=1);

namespace Dpi\Graph\Bridge\Drupal\File;

use Dpi\Graph\Source;

/**
 * Skips files in a site file system that are not content.
 *
 * Files that Drupal generates are skipped, since Drupal makes the files again.
 * Code and front end assets are also skipped, since the site deploys the code.
 *
 * The same filter applies in every scheme:
 *
 * - GENERATED: files that Drupal writes at a fixed place in the scheme
 *   directory
 * - CODE: files of code and of front end assets, wherever they are
 *
 * DrupalFileFilterFactory makes the filter of a scheme. The factory adds the
 * directories that the site settings and config place in the scheme: aggregated
 * assets, PHP storage, translations, Media icons, and the config export
 * directory.
 */
final readonly class DrupalFileFilter implements Source\FileSystem\FileFilterInterface
{
    /**
     * Files and directories that Drupal generates at a fixed place in every
     * scheme, relative to the scheme directory.
     *
     * - `.htaccess`: written to protect the directory
     * - `styles`: image style derivatives, of public and of private images
     *
     * @var list<string>
     */
    public const GENERATED = ['.htaccess', 'styles'];

    /**
     * The directories of aggregated assets, relative to the assets directory
     * (`assets://`).
     *
     * @var list<string>
     */
    public const ASSETS = ['css', 'js'];

    /**
     * Patterns of code and of front end assets, in any directory.
     *
     * The patterns match PHP, Twig templates, JavaScript, CSS, files that
     * compile to JavaScript or CSS, source maps, and the compressed copies of
     * aggregates that Drupal writes.
     *
     * The patterns match in any case (`*.PHP` too).
     *
     * @var list<string>
     */
    public const CODE = [
        '*.php', '*.phtml', '*.phar',
        '*.twig',
        '*.js', '*.mjs', '*.cjs', '*.jsx', '*.js.map', '*.js.gz', '*.js.br',
        '*.css', '*.scss', '*.sass', '*.less', '*.css.map', '*.css.gz', '*.css.br',
    ];

    private Source\FileSystem\FileFilter $filter;

    /**
     * @param list<string> $exclude
     *   more patterns of paths to skip, relative to the scheme directory
     *   (FileFilter)
     *
     * @throws \InvalidArgumentException
     *   when a pattern is empty or goes up out of the directory with `..`
     */
    public function __construct(array $exclude = [])
    {
        $this->filter = new Source\FileSystem\FileFilter(exclude: [...self::GENERATED, ...self::CODE, ...$exclude], caseSensitive: false);
    }

    public function includes(string $path): bool
    {
        return $this->filter->includes($path);
    }

    public function enters(string $directory): bool
    {
        return $this->filter->enters($directory);
    }

    public function getIterator(): \Traversable
    {
        return $this->filter->getIterator();
    }
}
