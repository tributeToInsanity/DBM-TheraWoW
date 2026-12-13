<?php

declare(strict_types=1);

namespace AcExtract\Tests\Support;

/** A throwaway directory tree for tests that need files on disk. */
final class Workspace
{
    public readonly string $root;

    public function __construct()
    {
        $this->root = sys_get_temp_dir() . '/ac-extract-test-' . bin2hex(random_bytes(6));
        mkdir($this->root, 0777, true);
    }

    public function path(string $relative): string
    {
        return $this->root . '/' . $relative;
    }

    public function write(string $relative, string $content): string
    {
        $path = $this->path($relative);
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);

        return $path;
    }

    public function mkdir(string $relative): string
    {
        $path = $this->path($relative);
        if (!is_dir($path)) {
            mkdir($path, 0777, true);
        }

        return $path;
    }

    public function remove(): void
    {
        if (!is_dir($this->root)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }
}
