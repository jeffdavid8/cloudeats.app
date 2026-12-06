<?php

use MediaBrain\Services\AnalyticsStorage;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../html/includes/Services/AnalyticsStorage.php';

final class AnalyticsStorageTest extends TestCase
{
    private string $root;
    private string $legacy;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'analytics-test-' . bin2hex(random_bytes(12));
        $this->legacy = $this->root . DIRECTORY_SEPARATOR . 'legacy';
        self::assertTrue(mkdir($this->root, 0700));
        self::assertTrue(mkdir($this->legacy, 0700));
    }

    protected function tearDown(): void
    {
        foreach (['analytics_visits.json', 'analytics_daily.json', 'analytics_searches.json', 'analytics_errors.json'] as $name) {
            foreach ([$this->root . DIRECTORY_SEPARATOR . 'analytics', $this->legacy] as $directory) {
                $file = $directory . DIRECTORY_SEPARATOR . $name;
                if (is_file($file) || is_link($file)) {
                    unlink($file);
                }
            }
        }
        $lock = $this->root . DIRECTORY_SEPARATOR . 'analytics' . DIRECTORY_SEPARATOR . '.analytics.lock';
        if (is_file($lock)) {
            unlink($lock);
        }
        if (is_dir($this->root . DIRECTORY_SEPARATOR . 'analytics')) {
            rmdir($this->root . DIRECTORY_SEPARATOR . 'analytics');
        }
        rmdir($this->legacy);
        rmdir($this->root);
    }

    public function testConcurrentTrackingPreservesAllFourDatasets(): void
    {
        $processes = [];
        for ($i = 0; $i < 4; $i++) {
            $process = proc_open(
                [PHP_BINARY, __DIR__ . '/../fixtures/analytics-test-worker.php', $this->root, '20'],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            self::assertIsResource($process);
            fclose($pipes[0]);
            $processes[] = [$process, $pipes];
        }
        foreach ($processes as [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), $output . $error);
            self::assertSame('', $error);
        }
        $storage = new AnalyticsStorage($this->root);
        self::assertCount(80, $storage->read('visits'));
        self::assertCount(80, $storage->read('searches'));
        self::assertCount(80, $storage->read('errors'));
        $daily = $storage->read('daily');
        self::assertSame(80, $daily[date('Y-m-d')]['total_visits']);
        self::assertSame(80, $daily[date('Y-m-d')]['errors']);
        [$exitCode, $output, $error] = $this->runProcess([
            PHP_BINARY, __DIR__ . '/../fixtures/analytics-test-worker.php', $this->root, 'read',
        ]);
        self::assertSame(0, $exitCode, $error);
        $reports = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(80, $reports['overview']['total_visits']);
        self::assertCount(80, $reports['recent']);
        self::assertSame(80, $reports['searches'][0]['count']);
        self::assertSame(80, $reports['errors']['total_errors']);
    }

    public function testImportPreservesHistoryAndRefusesOverwrite(): void
    {
        $legacy = $this->legacy . DIRECTORY_SEPARATOR . 'analytics_visits.json';
        file_put_contents($legacy, '[{"synthetic":true}]');
        $storage = new AnalyticsStorage($this->root);
        self::assertSame(['analytics_visits.json'], $storage->importLegacy($this->legacy));
        self::assertSame([['synthetic' => true]], $storage->read('visits'));
        self::assertFileExists($legacy);
        try {
            $storage->importLegacy($this->legacy);
            self::fail('An existing analytics dataset must not be overwritten.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('already exists', $exception->getMessage());
        }
        self::assertSame([['synthetic' => true]], $storage->read('visits'));
    }

    public function testImportRejectsInvalidJsonBeforeWritingAnyDataset(): void
    {
        file_put_contents($this->legacy . DIRECTORY_SEPARATOR . 'analytics_visits.json', '[]');
        file_put_contents($this->legacy . DIRECTORY_SEPARATOR . 'analytics_daily.json', '{');
        $storage = new AnalyticsStorage($this->root);
        try {
            $storage->importLegacy($this->legacy);
            self::fail('Invalid legacy data must not be imported.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('Invalid analytics JSON', $exception->getMessage());
        }
        self::assertFileDoesNotExist($this->root . DIRECTORY_SEPARATOR . 'analytics' . DIRECTORY_SEPARATOR . 'analytics_visits.json');
    }

    public function testCorruptedDataIsNotSilentlyReplaced(): void
    {
        $storage = new AnalyticsStorage($this->root);
        $path = $this->root . DIRECTORY_SEPARATOR . 'analytics' . DIRECTORY_SEPARATOR . 'analytics_visits.json';
        file_put_contents($path, '{');
        try {
            $storage->update('visits', static fn(array $visits): array => []);
            self::fail('Invalid data must not be overwritten.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('Invalid analytics JSON', $exception->getMessage());
        }
        self::assertSame('{', file_get_contents($path));
    }

    public function testHolodeckRefusesLegacyImport(): void
    {
        file_put_contents($this->legacy . DIRECTORY_SEPARATOR . 'analytics_visits.json', '[]');
        $storage = new AnalyticsStorage($this->root);
        $previous = getenv('HOLODECK_INSTANCE');
        putenv('HOLODECK_INSTANCE=1');
        try {
            $storage->importLegacy($this->legacy);
            self::fail('Legacy data must not be imported into Holodeck.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('unavailable in Holodeck', $exception->getMessage());
        } finally {
            if ($previous === false) {
                putenv('HOLODECK_INSTANCE');
            } else {
                putenv('HOLODECK_INSTANCE=' . $previous);
            }
        }
        self::assertFileDoesNotExist($this->root . DIRECTORY_SEPARATOR . 'analytics' . DIRECTORY_SEPARATOR . 'analytics_visits.json');
    }

    public function testWebRootIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('outside the web root');
        new AnalyticsStorage(__DIR__ . '/../../html');
    }

    public function testImportCommandRequiresConfirmationAndPreservesLegacyFiles(): void
    {
        $legacy = $this->legacy . DIRECTORY_SEPARATOR . 'analytics_visits.json';
        file_put_contents($legacy, '[{"synthetic":true}]');
        $command = [PHP_BINARY, __DIR__ . '/../../cmd/migrate-analytics.php'];
        [$exitCode] = $this->runProcess([...$command, $this->legacy, $this->root]);
        self::assertNotSame(0, $exitCode);
        self::assertFileDoesNotExist($this->root . DIRECTORY_SEPARATOR . 'analytics' . DIRECTORY_SEPARATOR . 'analytics_visits.json');
        [$exitCode, $output, $error] = $this->runProcess([...$command, '--yes', $this->legacy, $this->root]);
        self::assertSame(0, $exitCode, $error);
        self::assertStringContainsString('analytics_visits.json', $output);
        self::assertFileExists($legacy);
        [$exitCode, , $error] = $this->runProcess([...$command, '--yes', $this->legacy, $this->root]);
        self::assertNotSame(0, $exitCode);
        self::assertStringContainsString('already exists', $error);
    }

    private function runProcess(array $command): array
    {
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($process), $output, $error];
    }
}
