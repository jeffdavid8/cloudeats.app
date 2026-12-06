<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/PreviewReadiness.php';

final class HolodeckPreviewReadinessTest extends TestCase
{
    public function testChecksOnlyFixedReadOnlyDockerCommands(): void
    {
        $commands = [];
        $checks = PreviewReadiness::check(dirname(__DIR__, 2), static function (array $command) use (&$commands): array {
            $commands[] = $command;
            return [0, $command[0] === 'info' ? "linux\n" : ''];
        });
        self::assertSame([
            ['compose', 'version'],
            ['info', '--format', '{{.OSType}}'],
            ['image', 'inspect', 'mysql:8.0'],
            ['image', 'inspect', 'php:8-cli'],
        ], $commands);
        self::assertSame([], array_values(array_filter($checks, static fn(array $check): bool => !$check['passed'])));
    }

    public function testReportsMissingDependenciesAndDoesNotInspectImagesWithoutDaemon(): void
    {
        $commands = [];
        $checks = PreviewReadiness::check(__DIR__ . '/missing-test-root', static function (array $command) use (&$commands): array {
            $commands[] = $command;
            return [1, ''];
        });
        self::assertCount(2, $commands);
        $byName = array_column($checks, null, 'name');
        foreach (['vendor/bin/phpunit', 'Docker Compose', 'Docker daemon', 'Docker image checks'] as $name) {
            self::assertFalse($byName[$name]['passed'], $name);
            self::assertNotEmpty($byName[$name]['detail'], $name);
        }
        self::assertArrayNotHasKey('Local image mysql:8.0', $byName);
    }

    public function testReportsUnsupportedContainerOsAndMissingImage(): void
    {
        $checks = PreviewReadiness::check(dirname(__DIR__, 2), static function (array $command): array {
            if ($command[0] === 'info') {
                return [0, 'windows'];
            }
            if ($command === ['image', 'inspect', 'mysql:8.0']) {
                return [1, ''];
            }
            return [0, ''];
        });
        $byName = array_column($checks, null, 'name');
        self::assertFalse($byName['Linux containers']['passed']);
        self::assertFalse($byName['Local image mysql:8.0']['passed']);
        self::assertTrue($byName['Local image php:8-cli']['passed']);
        self::assertStringContainsString('current Docker context', $byName['Local image mysql:8.0']['detail']);
    }
}
