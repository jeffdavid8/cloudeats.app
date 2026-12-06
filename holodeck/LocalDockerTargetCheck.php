<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class LocalDockerTargetCheck
{
    public static function check(string $os, array $environment, callable $docker): array
    {
        foreach ($environment as $key => $value) {
            if (in_array(strtoupper((string) $key), [
                'DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH',
                'DOCKER_CONFIG', 'DOCKER_API_VERSION',
            ], true) && $value !== '') {
                throw new RuntimeException('Docker environment overrides are not supported by this check.');
            }
        }

        $allowedEndpoint = match ($os) {
            'Windows' => 'npipe:////./pipe/dockerDesktopLinuxEngine',
            'Linux' => 'unix:///var/run/docker.sock',
            default => throw new RuntimeException('This host OS is not supported by the local Docker target check.'),
        };
        $context = self::context($docker);
        $endpoint = self::endpoint($docker, $context);
        if ($endpoint !== $allowedEndpoint) {
            throw new RuntimeException('The active Docker context does not use a supported local endpoint.');
        }
        $first = self::daemon($docker, $allowedEndpoint);
        $secondContext = self::context($docker);
        $secondEndpoint = self::endpoint($docker, $context);
        if ($secondContext !== $context || $secondEndpoint !== $endpoint) {
            throw new RuntimeException('The Docker context changed during the target check.');
        }
        $second = self::daemon($docker, $allowedEndpoint);
        if ($first !== $second) {
            throw new RuntimeException('The Docker daemon identity changed during the target check.');
        }
        return ['context' => $context, 'endpoint' => $endpoint, 'daemon_id' => $first];
    }

    private static function context(callable $docker): string
    {
        $value = trim(self::command($docker, ['context', 'show']));
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,127}$/D', $value)) {
            throw new RuntimeException('Docker returned an invalid active context.');
        }
        return $value;
    }

    private static function endpoint(callable $docker, string $context): string
    {
        $value = self::json(self::command($docker, [
            'context', 'inspect', '--format', '{{json .Endpoints.docker.Host}}', $context,
        ]));
        if (!is_string($value)) {
            throw new RuntimeException('Docker returned an invalid context endpoint.');
        }
        return $value;
    }

    private static function daemon(callable $docker, string $endpoint): string
    {
        $value = self::json(self::command($docker, [
            '--host', $endpoint, 'info', '--format', '{"id":{{json .ID}},"os":{{json .OSType}}}',
        ]));
        if (!is_object($value) || !is_string($value->id ?? null)
            || !preg_match('/^[A-Za-z0-9][A-Za-z0-9:_.-]{0,127}$/D', $value->id)
            || ($value->os ?? null) !== 'linux') {
            throw new RuntimeException('Docker did not report a valid Linux daemon identity.');
        }
        return $value->id;
    }

    private static function command(callable $docker, array $arguments): string
    {
        $result = $docker($arguments);
        if (!is_array($result) || !isset($result[0], $result[1]) || $result[0] !== 0 || !is_string($result[1])) {
            throw new RuntimeException('Docker target inspection failed; check the Docker CLI and daemon.');
        }
        return $result[1];
    }

    private static function json(string $output): mixed
    {
        try {
            return json_decode($output, false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Docker returned invalid target inspection data.', 0, $exception);
        }
    }
}
