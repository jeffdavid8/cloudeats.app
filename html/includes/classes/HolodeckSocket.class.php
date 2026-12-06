<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class HolodeckSocket
{
    public static function requireSocket(string $path, string $name): void
    {
        clearstatcache(true, $path);
        if (is_link($path)) {
            throw new RuntimeException("Holodeck {$name} database socket must not be a symbolic link.");
        }
        if (!file_exists($path)) {
            throw new RuntimeException("Holodeck {$name} database socket is unavailable.");
        }
        if (filetype($path) !== 'socket') {
            throw new RuntimeException("Holodeck {$name} database path is not a Unix socket.");
        }
    }
}
