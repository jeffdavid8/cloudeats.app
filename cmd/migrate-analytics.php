<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/html/includes/Services/AnalyticsStorage.php';

if (PHP_SAPI !== 'cli' || $argc !== 4 || $argv[1] !== '--yes') {
    fwrite(STDERR, "Usage: php cmd/migrate-analytics.php --yes <legacy-json-directory> <storage-root>\n");
    fwrite(STDERR, "Stop all analytics writers before importing. Existing files are never overwritten or removed.\n");
    exit(1);
}

try {
    if (getenv('HOLODECK_INSTANCE') !== false) {
        throw new RuntimeException('Legacy analytics import is unavailable in Holodeck mode.');
    }
    $storage = new MediaBrain\Services\AnalyticsStorage($argv[3]);
    $imported = $storage->importLegacy($argv[2]);
    echo 'Imported: ' . implode(', ', $imported) . PHP_EOL;
    echo "Legacy files were not removed. Secure and remove them separately after verification.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Analytics import failed: ' . $exception->getMessage() . PHP_EOL);
    if ($exception->getPrevious() !== null) {
        fwrite(STDERR, 'Cause: ' . $exception->getPrevious()->getMessage() . PHP_EOL);
    }
    exit(1);
}
