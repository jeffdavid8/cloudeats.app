<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/PreviewCleanupVerifier.php';

final class HolodeckPreviewCleanupVerifierTest extends TestCase
{
    private const PROJECT = 'holodeck-test-0123456789abcdef';

    public function testChecksOnlyReadOnlyScopedResources(): void
    {
        $commands = [];
        PreviewCleanupVerifier::verify(self::PROJECT, static function (array $command) use (&$commands): string {
            $commands[] = $command;
            return '';
        });
        self::assertSame([
            ['docker', 'container', 'ls', '--all', '--filter', 'name=' . self::PROJECT, '--format', '{{.Names}}'],
            ['docker', 'container', 'ls', '--all', '--filter', 'label=com.docker.compose.project=' . self::PROJECT, '--format', '{{.ID}}'],
            ['docker', 'volume', 'ls', '--filter', 'name=' . self::PROJECT . '_', '--format', '{{.Name}}'],
            ['docker', 'volume', 'ls', '--filter', 'label=com.docker.compose.project=' . self::PROJECT, '--format', '{{.Name}}'],
            ['docker', 'image', 'ls', '--filter', 'reference=' . self::PROJECT . '-application-image:latest', '--format', '{{.Repository}}:{{.Tag}}'],
            ['docker', 'image', 'ls', '--filter', 'reference=' . self::PROJECT . '-recorder-image:latest', '--format', '{{.Repository}}:{{.Tag}}'],
        ], $commands);
    }

    /** @dataProvider leftoverResources */
    public function testRejectsEachLeftover(int $query, string $output, string $message): void
    {
        $index = 0;
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        PreviewCleanupVerifier::verify(self::PROJECT, static function (array $command) use (&$index, $query, $output): string {
            return $index++ === $query ? $output : '';
        });
    }

    public static function leftoverResources(): array
    {
        return [
            'named container' => [0, self::PROJECT . "-probe\n", 'project-named container'],
            'compose container' => [1, "container-id\n", 'Compose project container'],
            'named volume' => [2, self::PROJECT . "_imitation-data\n", 'project-named volume'],
            'compose volume' => [3, "renamed-volume\n", 'Compose project volume'],
            'application image' => [4, self::PROJECT . "-application-image:latest\n", 'probe image tag'],
            'recorder image' => [5, self::PROJECT . "-recorder-image:latest\n", 'probe image tag'],
        ];
    }

    public function testIgnoresFilterSubstringMatchesForOtherNames(): void
    {
        $index = 0;
        PreviewCleanupVerifier::verify(self::PROJECT, static function (array $command) use (&$index): string {
            $index++;
            return match ($index) {
                1 => 'unrelated-' . self::PROJECT . "-probe\n",
                3 => 'unrelated-' . self::PROJECT . "_imitation-data\n",
                5, 6 => 'unrelated-' . self::PROJECT . "-application-image:latest\n",
                default => '',
            };
        });
        self::assertSame(6, $index);
    }

    public function testInvalidProjectFailsBeforeDocker(): void
    {
        $called = false;
        try {
            PreviewCleanupVerifier::verify('holodeck-other', static function () use (&$called): string {
                $called = true;
                return '';
            });
            self::fail('Expected an invalid project error.');
        } catch (InvalidArgumentException $exception) {
            self::assertFalse($called);
        }
    }

    public function testDockerErrorsAreNotTreatedAsClean(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Docker unavailable');
        PreviewCleanupVerifier::verify(self::PROJECT, static function (): string {
            throw new RuntimeException('Docker unavailable');
        });
    }
}
