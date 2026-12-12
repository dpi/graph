<?php

declare(strict_types=1);

namespace Drupal\graph\Controller;

use Dpi\Graph\Bridge\Drupal as Bridge;
use Dpi\Graph\Source;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\graph\Pinto;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows the File systems page.
 *
 * @internal
 */
final class GraphFileSystemsController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  public function __construct(
    private readonly Source\FileSystem\FileSystems $fileSystems,
    private readonly Bridge\File\DrupalFileFilterFactory $fileFilterFactory,
  ) {
  }

  public static function create(ContainerInterface $container): static {
    $controller = $container->get(static::class);
    \assert($controller instanceof static);
    return $controller;
  }

  /**
   * @phpstan-return array<string, mixed>
   */
  public function page(): array {
    return [
      'file_systems' => ($this->fileSystems())(),
      '#cache' => ['tags' => ['config:locale.settings', 'config:media.settings', 'config:s3fs.settings']],
    ];
  }

  /**
   * Builds the theme object of the page: each file system, with the filter of the file system.
   */
  public function fileSystems(): Pinto\GraphFileSystems {
    $rows = [];
    foreach ($this->fileSystems as $fileSystem) {
      $scheme = $fileSystem->scheme();
      $rows[] = [
        'scheme' => $scheme,
        'type' => $this->type($fileSystem),
        ...self::patterns($this->fileFilterFactory->create($scheme)),
      ];
    }

    return new Pinto\GraphFileSystems($rows, Url::fromRoute('graph.listeners')->toString());
  }

  /**
   * Human readable: type of a file system.
   */
  private function type(Source\FileSystem\FileSystemInterface $fileSystem): \Stringable|string {
    return match (TRUE) {
      $fileSystem instanceof Source\FileSystem\LocalFileSystem => $this->t('Local directory'),
      $fileSystem instanceof Source\FileSystem\FlysystemFileSystem => $this->t('Flysystem'),
      $fileSystem instanceof Source\FileSystem\S3FileSystem => $this->t('S3 bucket'),
      default => (new \ReflectionClass($fileSystem))->getShortName(),
    };
  }

  /**
   * Gets the patterns of a filter, grouped by what each pattern does.
   *
   * The groups:
   * - only: lists only the matching files.
   * - paths: skips a path.
   * - globs: skips the files that match a pattern with a wildcard.
   *
   * @return array{only: list<string>, paths: list<string>, globs: list<string>}
   *   The patterns, in the filter order.
   */
  private static function patterns(Source\FileSystem\FileFilterInterface $filter): array {
    $patterns = ['only' => [], 'paths' => [], 'globs' => []];
    foreach ($filter as $pattern => $included) {
      $pattern = (string) $pattern;
      $patterns[match (TRUE) {
        $included => 'only',
        \strpbrk($pattern, Source\FileSystem\FileFilter::WILDCARDS) === FALSE => 'paths',
        default => 'globs',
      }][] = $pattern;
    }
    return $patterns;
  }

}
