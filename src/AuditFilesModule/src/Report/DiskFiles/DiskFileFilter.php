<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\DiskFiles;

use Drupal\auditfiles\FileSystemKind;
use Drupal\auditfiles\Report as Reports;

/**
 * Selects the files that the Files on disk report lists (DiskFiles).
 *
 * The filter is in the page URL. The filter selects:
 * - every file, or the files of one directory.
 * - every kind of file system, or one kind.
 * - the files that match the props filter (PropsFilter).
 *
 * Each filter derived from this filter keeps the props filter, so each link on the page keeps the props filter.
 *
 * By directory, the report lists the subdirectories of the directory, then the files directly in the directory. Without
 * a scheme, the report lists each scheme as a directory, and no file.
 *
 * @internal
 */
final readonly class DiskFileFilter implements Reports\QueryFilterInterface {

  /**
   * Matches a scheme, the same as in a `uri` (FileUri).
   */
  private const SCHEME = '/^[a-z][a-z0-9+.-]*$/i';

  /**
   * The directory, normalised in the same way as a FileUri path.
   *
   * The segments are separated by `/`, without a leading or trailing `/`.
   */
  public string $directory;

  /**
   * @param bool $byDirectory
   *   Whether the report lists one directory, rather than every file.
   * @param \Drupal\auditfiles\FileSystemKind|null $kind
   *   The file system kind of the files. NULL for every kind.
   * @param string|null $scheme
   *   By directory, the scheme of the directory. NULL to list the schemes.
   * @param string $directory
   *   By directory, the directory within the scheme. Empty for the root of the scheme.
   * @param Reports\PropsFilter $propsFilter
   *   The props filter of the files.
   *
   * @throws \InvalidArgumentException
   *   When the scheme is not a valid `uri` scheme, or the directory goes above the scheme root.
   */
  public function __construct(
    public bool $byDirectory = FALSE,
    public ?FileSystemKind $kind = NULL,
    public ?string $scheme = NULL,
    string $directory = '',
    public Reports\PropsFilter $propsFilter = new Reports\PropsFilter(),
  ) {
    if ($scheme !== NULL && \preg_match(self::SCHEME, $scheme) !== 1) {
      throw new \InvalidArgumentException(\sprintf('A scheme is a letter then letters, digits, "+", "." or "-", got "%s"', $scheme));
    }
    $segments = \array_filter(\explode('/', \str_replace('\\', '/', $directory)), static fn(string $segment): bool => $segment !== '' && $segment !== '.') |> \array_values(...);
    if (\in_array('..', $segments, TRUE)) {
      throw new \InvalidArgumentException(\sprintf('A directory may not climb out of its scheme, got "%s"', $directory));
    }
    $this->directory = $scheme === NULL ? '' : \implode('/', $segments);
  }

  /**
   * Reads the filter from the URL query of a page (query()).
   *
   * An invalid value is skipped.
   *
   * @param array<mixed> $query
   *   The query.
   */
  public static function fromQuery(array $query): static {
    $string = static fn(string $key): ?string => \is_string($query[$key] ?? NULL) ? $query[$key] : NULL;
    $byDirectory = $string('mode') === 'directory';
    $kind = FileSystemKind::tryFrom($string('file-system') ?? '');
    $scheme = $byDirectory ? $string('scheme') : NULL;
    if ($scheme !== NULL && \preg_match(self::SCHEME, $scheme) !== 1) {
      $scheme = NULL;
    }
    $propsFilter = Reports\PropsFilter::fromQuery($query);
    try {
      return new self(
        byDirectory: $byDirectory,
        kind: $kind,
        scheme: $scheme,
        directory: $string('directory') ?? '',
        propsFilter: $propsFilter,
      );
    }
    catch (\InvalidArgumentException) {
      // A directory that goes above the scheme root becomes the root of the scheme.
      return new self(
        byDirectory: $byDirectory,
        kind: $kind,
        scheme: $scheme,
        propsFilter: $propsFilter,
      );
    }
  }

  /**
   * Builds the URL query of the filter.
   *
   * The query has `mode` (`directory` for by directory), `file-system`, `scheme` and `directory`. Each key is skipped
   * when the filter has no value. The props filter (PropsFilter::query()) follows.
   *
   * @return array<string, string>
   *   The query.
   */
  public function query(): array {
    return \array_filter([
      'mode' => $this->byDirectory ? 'directory' : NULL,
      'file-system' => $this->kind?->value,
      'scheme' => $this->byDirectory ? $this->scheme : NULL,
      'directory' => $this->byDirectory && $this->directory !== '' ? $this->directory : NULL,
    ], static fn(?string $value): bool => $value !== NULL) + $this->propsFilter->query();
  }

  /**
   * Creates a copy of the filter for every file, or by directory.
   *
   * By directory, the copy lists the schemes.
   */
  public function withByDirectory(bool $byDirectory): self {
    return new self(
      byDirectory: $byDirectory,
      kind: $this->kind,
      propsFilter: $this->propsFilter,
    );
  }

  /**
   * Creates a copy of the filter for one kind of file system, or every kind.
   */
  public function withKind(?FileSystemKind $kind): self {
    return new self(
      byDirectory: $this->byDirectory,
      kind: $kind,
      scheme: $this->scheme,
      directory: $this->directory,
      propsFilter: $this->propsFilter,
    );
  }

  /**
   * Creates a copy of the filter by directory, for one directory.
   *
   * An empty directory is the root of the scheme. Without a scheme, the copy lists the schemes.
   */
  public function withDirectory(?string $scheme, string $directory = ''): self {
    return new self(
      byDirectory: TRUE,
      kind: $this->kind,
      scheme: $scheme,
      directory: $directory,
      propsFilter: $this->propsFilter,
    );
  }

}
