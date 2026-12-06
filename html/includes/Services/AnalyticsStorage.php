<?php

namespace MediaBrain\Services;

use JsonException;
use RuntimeException;
use Throwable;

final class AnalyticsStorage
{
    private const FILES = [
        'visits' => 'analytics_visits.json',
        'daily' => 'analytics_daily.json',
        'searches' => 'analytics_searches.json',
        'errors' => 'analytics_errors.json',
    ];

    private string $directory;

    public function __construct(string $root)
    {
        $canonical = realpath($root);
        if ($canonical === false || !is_dir($canonical)) {
            throw new RuntimeException('Analytics storage root is unavailable.');
        }
        $webRoot = realpath(dirname(__DIR__, 2));
        if ($webRoot === false) {
            throw new RuntimeException('Unable to verify the analytics web root.');
        }
        $comparisonRoot = str_replace('\\', '/', $canonical);
        $comparisonWeb = str_replace('\\', '/', $webRoot);
        if (DIRECTORY_SEPARATOR === '\\') {
            $comparisonRoot = strtolower($comparisonRoot);
            $comparisonWeb = strtolower($comparisonWeb);
        }
        if ($comparisonRoot === $comparisonWeb || str_starts_with($comparisonRoot, $comparisonWeb . '/')) {
            throw new RuntimeException('Analytics storage must be outside the web root.');
        }
        if (getenv('HOLODECK_INSTANCE') === '1') {
            require_once dirname(__DIR__) . '/classes/HolodeckStorage.class.php';
            if ($canonical !== \HolodeckStorage::root()) {
                throw new RuntimeException('Analytics must use the Holodeck storage root.');
            }
            $this->directory = \HolodeckStorage::path('analytics');
        } else {
            $this->directory = $canonical . DIRECTORY_SEPARATOR . 'analytics';
        }
        $this->assertNotLink($this->directory);
        if (!is_dir($this->directory) && !is_writable($canonical)) {
            throw new RuntimeException('Unable to create analytics directory in the storage root.');
        }
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700) && !is_dir($this->directory)) {
            throw new RuntimeException('Unable to create the analytics directory.');
        }
        $this->assertNotLink($this->directory);
        if (!is_dir($this->directory) || !is_writable($this->directory)) {
            throw new RuntimeException('Analytics directory is unavailable or unwritable.');
        }
    }

    public function read(string $name): array
    {
        return $this->locked(LOCK_SH, fn(): array => $this->readUnlocked($name));
    }

    public function update(string $name, callable $update): void
    {
        $this->locked(LOCK_EX, function () use ($name, $update): void {
            $value = $update($this->readUnlocked($name));
            if (!is_array($value)) {
                throw new RuntimeException('Analytics update must return an array.');
            }
            $this->writeUnlocked($name, json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        });
    }

    public function importLegacy(string $source): array
    {
        $source = realpath($source);
        if ($source === false || !is_dir($source)) {
            throw new RuntimeException('Legacy analytics directory is unavailable.');
        }
        if (getenv('HOLODECK_INSTANCE') !== false) {
            throw new RuntimeException('Legacy analytics import is unavailable in Holodeck mode.');
        }
        return $this->locked(LOCK_EX, function () use ($source): array {
            $data = [];
            foreach (self::FILES as $name => $filename) {
                $destination = $this->path($name);
                if (file_exists($destination)) {
                    throw new RuntimeException('An analytics destination file already exists; no files were imported.');
                }
                $legacy = $source . DIRECTORY_SEPARATOR . $filename;
                $this->assertNotLink($legacy);
                if (file_exists($legacy)) {
                    $content = file_get_contents($legacy);
                    if ($content === false) {
                        throw new RuntimeException('Unable to read legacy analytics file: ' . $filename);
                    }
                    $this->decode($content, $filename);
                    $data[$name] = $content;
                }
            }
            if ($data === []) {
                throw new RuntimeException('No legacy analytics files were found.');
            }
            $imported = [];
            foreach ($data as $name => $content) {
                try {
                    $this->writeUnlocked($name, $content);
                    $imported[] = self::FILES[$name];
                } catch (Throwable $exception) {
                    throw new RuntimeException(
                        'Analytics import stopped; already imported files: '
                        . ($imported === [] ? 'none' : implode(', ', $imported))
                        . '. Review the destination before retrying.',
                        0,
                        $exception
                    );
                }
            }
            return $imported;
        });
    }

    private function locked(int $mode, callable $operation): mixed
    {
        $lockPath = $this->directory . DIRECTORY_SEPARATOR . '.analytics.lock';
        $this->assertNotLink($lockPath);
        $lock = fopen($lockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('Unable to open the analytics lock.');
        }
        try {
            if (!flock($lock, $mode)) {
                throw new RuntimeException('Unable to lock analytics storage.');
            }
            try {
                return $operation();
            } finally {
                flock($lock, LOCK_UN);
            }
        } finally {
            fclose($lock);
        }
    }

    private function path(string $name): string
    {
        if (!isset(self::FILES[$name])) {
            throw new RuntimeException('Unknown analytics dataset.');
        }
        $path = $this->directory . DIRECTORY_SEPARATOR . self::FILES[$name];
        $this->assertNotLink($path);
        return $path;
    }

    private function readUnlocked(string $name): array
    {
        $path = $this->path($name);
        if (!file_exists($path)) {
            return [];
        }
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Unable to read analytics dataset: ' . $name);
        }
        return $this->decode($content, $name);
    }

    private function decode(string $content, string $name): array
    {
        try {
            $value = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Invalid analytics JSON: ' . $name, 0, $exception);
        }
        if (!is_array($value)) {
            throw new RuntimeException('Invalid analytics dataset: ' . $name);
        }
        return $value;
    }

    private function writeUnlocked(string $name, string $content): void
    {
        $path = $this->path($name);
        $temporary = tempnam($this->directory, '.analytics-');
        if ($temporary === false || dirname($temporary) !== $this->directory) {
            if ($temporary !== false) {
                unlink($temporary);
            }
            throw new RuntimeException('Unable to create an analytics temporary file.');
        }
        try {
            if (file_put_contents($temporary, $content) !== strlen($content)) {
                throw new RuntimeException('Unable to write analytics dataset: ' . $name);
            }
            if (!rename($temporary, $path)) {
                throw new RuntimeException('Unable to replace analytics dataset: ' . $name);
            }
        } finally {
            if (file_exists($temporary) && !unlink($temporary)) {
                error_log('Unable to remove an analytics temporary file.');
            }
        }
    }

    private function assertNotLink(string $path): void
    {
        clearstatcache(true, $path);
        if (is_link($path)) {
            throw new RuntimeException('Analytics paths must not be symbolic links.');
        }
    }
}
