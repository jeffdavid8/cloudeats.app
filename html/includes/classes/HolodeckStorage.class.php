<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class HolodeckStorage
{
    public const ROOT = '/run/holodeck/storage';

    public static function root(): string
    {
        clearstatcache(true, self::ROOT);
        if (realpath(self::ROOT) !== self::ROOT || !is_dir(self::ROOT) || !is_writable(self::ROOT)) {
            throw new RuntimeException('Holodeck storage directory is unavailable, unwritable, or not canonical.');
        }
        return self::ROOT;
    }

    public static function path(string $path): string
    {
        $root = self::root();
        if (str_contains($path, "\0") || str_contains($path, '\\')) {
            throw new InvalidArgumentException('Invalid Holodeck storage path.');
        }
        $parts = explode('/', trim($path, '/'));
        $fullPath = $root;
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new InvalidArgumentException('Invalid Holodeck storage path.');
            }
            $fullPath .= '/' . $part;
            clearstatcache(true, $fullPath);
            if (is_link($fullPath)) {
                throw new RuntimeException('Holodeck storage paths must not contain symbolic links.');
            }
        }
        return $fullPath;
    }
}
