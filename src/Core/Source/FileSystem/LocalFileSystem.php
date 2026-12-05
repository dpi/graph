<?php

declare(strict_types=1);

namespace Dpi\Graph\Source\FileSystem;

/**
 * A directory on a local disk as one scheme, such as `uploads`.
 *
 * The file nodes are LocalFileNode objects.
 *
 * Symbolic links to directories are not followed, and unreadable directories
 * are skipped. A FileFilterInterface can exclude paths.
 */
final readonly class LocalFileSystem implements FileSystemInterface
{
    private string $root;

    /**
     * @param string $root
     *   the root directory of the scheme
     * @param FileFilterInterface $filter
     *   the paths to list, relative to $root
     */
    public function __construct(
        private string $scheme,
        string $root,
        private FileIds $ids,
        private FileFilterInterface $filter = new FileFilter(),
    ) {
        FileUri::checkScheme($scheme);
        $this->root = rtrim($root, '/\\');
    }

    public function scheme(): string
    {
        return $this->scheme;
    }

    /**
     * @return \Generator<FileInfo>
     */
    public function files(): \Generator
    {
        if (!is_dir($this->root)) {
            return;
        }
        $files = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
                // Skip directories that the filter does not enter.
                fn (\SplFileInfo $file): bool => $file->isDir() ? $this->filter->enters($this->path($file)) : $this->filter->includes($this->path($file)),
            ),
            \RecursiveIteratorIterator::LEAVES_ONLY,
            \RecursiveIteratorIterator::CATCH_GET_CHILD,
        );
        foreach ($files as $file) {
            \assert($file instanceof \SplFileInfo);
            if ($file->isFile()) {
                yield new FileInfo(new FileUri($this->scheme, $this->path($file)), (int) $file->getSize(), (int) $file->getMTime());
            }
        }
    }

    public function file(FileUri $uri): ?FileInfo
    {
        $this->check($uri);
        $file = new \SplFileInfo($this->root . '/' . $uri->path);

        return $file->isFile() && $this->filter->includes($uri->path) ? new FileInfo($uri, (int) $file->getSize(), (int) $file->getMTime()) : null;
    }

    public function node(FileUri $uri): LocalFileNode
    {
        $this->check($uri);

        return LocalFileNode::create($uri, $this->ids);
    }

    /**
     * The path of a listed file, relative to the root, with `/` between
     * segments.
     */
    private function path(\SplFileInfo $file): string
    {
        return str_replace('\\', '/', substr($file->getPathname(), strlen($this->root) + 1));
    }

    private function check(FileUri $uri): void
    {
        if ($uri->scheme !== $this->scheme) {
            throw new \InvalidArgumentException(sprintf('The %s file system has no "%s"', $this->scheme, $uri));
        }
    }
}
