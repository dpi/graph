<?php

declare(strict_types=1);

namespace Drupal\auditfiles\Report\DiskFiles;

/**
 * A directory of files in the site file systems, or the root of a scheme (DiskFiles::directories()).
 *
 * The directory has the number of files in the directory or below, and the total size.
 *
 * @internal
 */
final readonly class DiskDirectory {

  /**
   * @param string $scheme
   *   The scheme of the directory.
   * @param string $directory
   *   The directory within the scheme. Empty for the root of the scheme.
   * @param int<0, max> $files
   *   The number of files in the directory or below.
   * @param int<0, max> $size
   *   The total size of the files in the directory or below, in bytes.
   */
  public function __construct(
    public string $scheme,
    public string $directory,
    public int $files,
    public int $size,
  ) {
  }

  /**
   * Gets the directory name.
   *
   * The name is the last segment of the directory, or `scheme://` for the root of a scheme.
   */
  public function name(): string {
    return $this->directory === '' ? $this->scheme . '://' : \basename($this->directory);
  }

}
