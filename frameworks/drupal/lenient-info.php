<?php

/**
 * @file
 * Adds the installed Drupal major version to the lenient modules and themes.
 *
 * mglaman/composer-drupal-lenient lets Composer install the modules of
 * `extra.drupal-lenient.allowed-list` on a Drupal major version that the
 * projects do not declare yet. Drupal still reads `core_version_requirement`
 * from each .info.yml file, and refuses to install the module or theme. This
 * script adds the installed major version to the requirement of each .info.yml
 * file of those projects that the installed version does not satisfy. Composer
 * runs the script after each install and update (`post-install-cmd`,
 * `post-update-cmd`).
 */

declare(strict_types=1);

use Composer\Semver\Semver;

require __DIR__ . '/vendor/autoload.php';

$major = \explode('.', \Drupal::VERSION)[0];
$composer = \json_decode((string) \file_get_contents(__DIR__ . '/composer.json'), TRUE, flags: \JSON_THROW_ON_ERROR);
$allowed = $composer['extra']['drupal-lenient']['allowed-list'] ?? [];

foreach ($allowed as $package) {
  $name = \explode('/', $package)[1];
  $directory = \array_find([__DIR__ . '/web/modules/contrib/' . $name, __DIR__ . '/web/themes/contrib/' . $name], static fn (string $directory): bool => \is_dir($directory));
  if ($directory === NULL) {
    continue;
  }
  $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
  foreach ($files as $file) {
    if (!\str_ends_with($file->getFilename(), '.info.yml') || \str_contains($file->getPathname(), '/tests/')) {
      continue;
    }
    $info = (string) \file_get_contents($file->getPathname());
    $changed = \preg_replace_callback(
      '/^(core_version_requirement:\s*)([\'"]?)(.+?)\2\s*$/m',
      static fn (array $match): string => Semver::satisfies(\Drupal::VERSION, $match[3])
        ? $match[0]
        : $match[1] . "'" . $match[3] . ' || ^' . $major . "'",
      $info,
    );
    if ($changed !== NULL && $changed !== $info) {
      \file_put_contents($file->getPathname(), $changed);
      echo 'Allowed Drupal ' . $major . ': ' . \substr($file->getPathname(), \strlen(__DIR__) + 1) . \PHP_EOL;
    }
  }
}
