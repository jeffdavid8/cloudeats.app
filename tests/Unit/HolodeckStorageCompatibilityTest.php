<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../html/includes/storage/FileStorageManager.php';

final class HolodeckStorageCompatibilityTest extends TestCase
{
    public function testOrdinaryLocalProviderStillAcceptsConfiguredBasePath(): void
    {
        $previous = getenv('HOLODECK_INSTANCE');
        putenv('HOLODECK_INSTANCE');
        try {
            $path = sys_get_temp_dir();
            $storage = new FileStorageManager('local', ['base_path' => $path]);
            self::assertSame('local', $storage->getProvider()->getProviderType());
            self::assertSame($path, $storage->getProvider()->getConfig()['base_path']);
        } finally {
            if ($previous === false) {
                putenv('HOLODECK_INSTANCE');
            } else {
                putenv('HOLODECK_INSTANCE=' . $previous);
            }
        }
    }
}
