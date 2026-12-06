<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/DatabaseIsolationInspector.php';

final class PreviewCleanupVerifier
{
    public static function verify(string $project, callable $docker): void
    {
        DatabaseIsolationInspector::assertProject($project);
        if (!preg_match('/^holodeck-test-[a-f0-9]{16}$/D', $project)) {
            throw new InvalidArgumentException('Invalid disposable Holodeck preview project.');
        }

        $containers = $docker([
            'docker', 'container', 'ls', '--all', '--filter', 'name=' . $project,
            '--format', '{{.Names}}',
        ]);
        foreach (self::lines($containers) as $name) {
            if (str_starts_with($name, $project . '-')) {
                throw new RuntimeException('Holodeck preview cleanup left a project-named container.');
            }
        }

        $containers = $docker([
            'docker', 'container', 'ls', '--all',
            '--filter', 'label=com.docker.compose.project=' . $project,
            '--format', '{{.ID}}',
        ]);
        if (self::lines($containers) !== []) {
            throw new RuntimeException('Holodeck preview cleanup left a Compose project container.');
        }

        $volumes = $docker(['docker', 'volume', 'ls', '--filter', 'name=' . $project . '_', '--format', '{{.Name}}']);
        foreach (self::lines($volumes) as $name) {
            if (str_starts_with($name, $project . '_')) {
                throw new RuntimeException('Holodeck preview cleanup left a project-named volume.');
            }
        }
        $volumes = $docker([
            'docker', 'volume', 'ls', '--filter', 'label=com.docker.compose.project=' . $project,
            '--format', '{{.Name}}',
        ]);
        if (self::lines($volumes) !== []) {
            throw new RuntimeException('Holodeck preview cleanup left a Compose project volume.');
        }

        foreach (['application-image', 'recorder-image'] as $image) {
            $reference = $project . '-' . $image . ':latest';
            $images = $docker([
                'docker', 'image', 'ls', '--filter', 'reference=' . $reference,
                '--format', '{{.Repository}}:{{.Tag}}',
            ]);
            if (in_array($reference, self::lines($images), true)) {
                throw new RuntimeException('Holodeck preview cleanup left a probe image tag.');
            }
        }
    }

    private static function lines(string $output): array
    {
        $output = trim($output);
        return $output === '' ? [] : preg_split('/\r?\n/', $output);
    }
}
