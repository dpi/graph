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
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Site\Settings;
use Drupal\Core\StreamWrapper\LocalStream;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Makes the DrupalFileFilter of a site scheme.
 *
 * The filter skips the directories that the site settings and config place in
 * the scheme: aggregated assets, PHP storage, Locale translations, Media icons,
 * and the config export directory. The video thumbnails of the Video Embed
 * Field module are skipped when the module is installed. Each directory is
 * skipped only when inside the scheme. The filter also skips the folders of the other s3fs schemes in
 * the scheme (S3fsSchemes::hidden()).
 */
final readonly class DrupalFileFilterFactory
{
    /**
     * The directory of the thumbnails that the Video Embed Field module
     * downloads, in the default scheme of the site.
     */
    public const VIDEO_THUMBNAILS = 'video_thumbnails';

    /**
     * @param string $sitePath
     *   the site directory, such as `sites/default`. The public directory is
     *   `files` in the site directory, unless the `file_public_path` setting is
     *   set.
     */
    public function __construct(
        private StreamWrapperManagerInterface $streamWrappers,
        private ConfigFactoryInterface $configFactory,
        private Settings $settings,
        #[Autowire(param: 'site.path')]
        private string $sitePath,
    ) {
    }

    public function create(string $scheme): DrupalFileFilter
    {
        $settings = $this->settings;
        // finds the public directory the same way as PublicStream::basePath()
        $public = $settings->get('file_public_path');
        $public = \is_string($public) ? $public : $this->sitePath . '/files';
        $root = $this->root($scheme, $public);
        $locale = $this->configFactory->get('locale.settings');

        $exclude = [];
        $assets = self::locate($settings->get('file_assets_path') ?? $public, $scheme, $root);
        if (null !== $assets) {
            $javascript = $locale->get('javascript.directory');
            foreach ([...DrupalFileFilter::ASSETS, ...(\is_string($javascript) && '' !== $javascript ? [$javascript] : [])] as $directory) {
                $exclude[] = '' === $assets ? $directory : $assets . '/' . $directory;
            }
        }

        $storage = $settings->get('php_storage', []);
        $storage = \is_array($storage) ? $storage : [];
        $directories = [];
        foreach ($storage as $bin) {
            if (\is_array($bin) && isset($bin['directory'])) {
                $directories[] = $bin['directory'];
            }
        }
        // a bin without a separate directory is in the directory of the default
        // bin. This matches PhpStorageFactory::get().
        $default = $storage['default'] ?? null;
        if (!\is_array($default) || !isset($default['directory'])) {
            $directories[] = $public . '/php';
        }

        $translations = $locale->get('translation.path');
        $directories[] = \is_string($translations) && '' !== $translations ? $translations : $settings->get('locale_translation_path', 'public://translations');
        $directories[] = $this->configFactory->get('media.settings')->get('icon_base_uri');
        $directories[] = $settings->get('config_sync_directory');
        if (null !== $this->configFactory->get('core.extension')->get('module.video_embed_field')) {
            $defaultScheme = $this->configFactory->get('system.file')->get('default_scheme');
            $directories[] = (\is_string($defaultScheme) ? $defaultScheme : 'public') . '://' . self::VIDEO_THUMBNAILS;
        }

        foreach ($directories as $directory) {
            $path = self::locate($directory, $scheme, $root);
            if (null !== $path && '' !== $path) {
                $exclude[] = $path;
            }
        }

        foreach (S3fsSchemes::create($this->streamWrappers, $this->configFactory)->hidden($scheme) as $folder) {
            $exclude[] = $folder;
        }

        return new DrupalFileFilter($exclude);
    }

    /**
     * Gets the directory of the paths in a scheme.
     *
     * The directory is the directory of a local stream wrapper. Otherwise the
     * directory is the Drupal setting for `public` and `private`. Returns null
     * for other schemes.
     */
    private function root(string $scheme, string $public): ?string
    {
        $wrapper = $this->streamWrappers->getViaScheme($scheme);
        $root = $wrapper instanceof LocalStream ? $wrapper->getDirectoryPath() : match ($scheme) {
            'public' => $public,
            'private' => $this->settings->get('file_private_path'),
            default => null,
        };

        return \is_string($root) && '' !== $root ? $root : null;
    }

    /**
     * Gets where a uri or directory from a setting is in a scheme, relative to
     * the scheme directory.
     *
     * Returns an empty string for the scheme directory itself, and null when
     * the uri or directory is outside the scheme.
     */
    private static function locate(mixed $location, string $scheme, ?string $root): ?string
    {
        if (!\is_string($location) || '' === $location) {
            return null;
        }
        $prefix = $scheme . '://';
        if (str_starts_with($location, $prefix)) {
            $path = trim(str_replace('\\', '/', substr($location, \strlen($prefix))), '/');
            try {
                return '' === $path ? '' : Source\FileSystem\FileUri::normalise($path);
            } catch (\InvalidArgumentException) {
                // goes up out of the scheme
                return null;
            }
        }

        return null === $root ? null : DrupalFileSystems::relative($root, $location);
    }
}
