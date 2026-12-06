<?php

use PHPUnit\Framework\TestCase;

final class HolodeckStorageIsolationTest extends TestCase
{
    public function testNetworklessStorageUsesOnlyTheDedicatedRoot(): void
    {
        if (getenv('HOLODECK_TEST_DOCKER') !== '1') {
            self::markTestSkipped('Set HOLODECK_TEST_DOCKER=1 to run disposable storage isolation tests.');
        }
        $root = realpath(__DIR__ . '/../..');
        self::assertNotFalse($root);
        $files = [
            'html/includes/classes/HolodeckStorage.class.php',
            'html/includes/mb.bootstrap.php',
            'html/includes/util.php',
            'html/includes/database.php',
            'html/includes/SecurityHeaders.php',
            'html/includes/EventLogger.php',
            'html/includes/MaintenanceMode.php',
            'html/includes/OAuthHandler.php',
            'html/includes/User.php',
            'html/includes/app.php',
            'html/includes/models/storage.model.php',
            'html/apps/admin/includes/UserManager.php',
            'html/includes/storage/FileStorageManager.php',
            'html/includes/storage/StorageProviderInterface.php',
            'html/includes/storage/LocalStorageProvider.php',
            'html/includes/storage/GoogleCloudStorageProvider.php',
            'tests/fixtures/holodeck-storage-probe.php',
            'vendor',
        ];
        $mounts = [];
        foreach ($files as $file) {
            $source = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file));
            self::assertNotFalse($source, $file);
            array_push($mounts, '--mount', 'type=bind,source=' . $source . ',target=/probe/' . $file . ',readonly');
        }
        foreach ([
            ['bootstrap', true, true, 'isolated'],
            ['write', true, true, 'isolated'],
            ['bootstrap', false, false, 'Holodeck storage directory is unavailable'],
            ['bootstrap-conflict', true, false, 'Holodeck cannot use a different storage directory'],
            ['trigger-production', true, false, 'Holodeck cannot run the application install or restore trigger'],
            ['trigger-local', true, false, 'Holodeck cannot run the application install or restore trigger'],
            ['trigger-symlink', true, false, 'Holodeck cannot run the application install or restore trigger'],
            ['trigger-ordinary-local', true, true, 'isolated'],
            ['provider', true, false, 'Holodeck only permits its configured local storage provider'],
            ['singleton', true, false, 'Holodeck only permits its configured local storage provider'],
            ['migration', true, false, 'Holodeck only permits its configured local storage provider'],
            ['override', true, false, 'Holodeck only permits its configured local storage provider'],
            ['direct-override', true, false, 'Holodeck cannot use a different local storage directory'],
            ['switch', true, false, 'Holodeck cannot change storage provider configuration'],
            ['secret', true, false, 'Holodeck cannot access external secrets'],
            ['traversal', true, false, 'Invalid Holodeck storage path'],
            ['symlink', true, false, 'Holodeck storage paths must not contain symbolic links'],
        ] as [$action, $withStorage, $success, $expected]) {
            $command = ['docker', 'run', '--rm', '--network', 'none', ...$mounts];
            if ($action !== 'trigger-ordinary-local') {
                array_push($command, '-e', 'HOLODECK_INSTANCE=1');
            }
            if ($withStorage) {
                array_push($command, '--tmpfs', '/run/holodeck/storage');
            }
            array_push($command, 'php:8-cli', 'php', '/probe/tests/fixtures/holodeck-storage-probe.php', $action);
            $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process);
            $out = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit = proc_close($process);
            if ($success) {
                self::assertSame(0, $exit, $action . ': ' . $error);
                self::assertStringContainsString($expected, $out);
            } else {
                self::assertNotSame(0, $exit, $action . ' unexpectedly succeeded');
                self::assertStringContainsString($expected, $error);
            }
        }
    }
}
