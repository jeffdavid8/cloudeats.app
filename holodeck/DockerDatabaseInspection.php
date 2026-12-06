<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/DatabaseIsolationInspector.php';

final class DockerDatabaseInspection
{
    public static function verify(string $project): void
    {
        DatabaseIsolationInspector::assertProject($project);
        $containers = [];
        $volumes = [];
        foreach (['imitation', 'results'] as $name) {
            $ids = trim(self::docker([
                'container', 'ls', '--all', '--no-trunc',
                '--filter', 'label=com.docker.compose.project=' . $project,
                '--filter', 'label=com.docker.compose.service=' . $name . '-db',
                '--format', '{{.ID}}',
            ]));
            if (!preg_match('/^[a-f0-9]{64}$/D', $ids)) {
                throw new RuntimeException("Expected exactly one Holodeck {$name} database container.");
            }
            $format = '{"Id":{{json .Id}},"Config":{"Image":{{json .Config.Image}},"Labels":{{json .Config.Labels}}},'
                . '"State":{"Running":{{json .State.Running}},"Health":{"Status":{{if .State.Health}}{{json .State.Health.Status}}{{else}}null{{end}}}},'
                . '"HostConfig":{"NetworkMode":{{json .HostConfig.NetworkMode}},'
                . '"Privileged":{{json .HostConfig.Privileged}},"PortBindings":{{json .HostConfig.PortBindings}},'
                . '"Devices":{{json .HostConfig.Devices}},"DeviceRequests":{{json .HostConfig.DeviceRequests}},'
                . '"CapAdd":{{json .HostConfig.CapAdd}},"VolumesFrom":{{json .HostConfig.VolumesFrom}},'
                . '"SecurityOpt":{{json .HostConfig.SecurityOpt}},"Sysctls":{{json (index .HostConfig "Sysctls")}},'
                . '"PidMode":{{json .HostConfig.PidMode}},"IpcMode":{{json .HostConfig.IpcMode}},'
                . '"UTSMode":{{json .HostConfig.UTSMode}},"UsernsMode":{{json .HostConfig.UsernsMode}},'
                . '"CgroupnsMode":{{json .HostConfig.CgroupnsMode}}},'
                . '"NetworkSettings":{"Networks":{{json .NetworkSettings.Networks}}},"Mounts":{{json .Mounts}}}';
            $container = self::decode(self::docker(['container', 'inspect', '--format', $format, $ids]));
            if (($container['Id'] ?? null) !== $ids) {
                throw new RuntimeException("Holodeck {$name} database inspection identity changed.");
            }
            $containers[$name] = $container;
            foreach (['data', 'socket'] as $kind) {
                $volumeName = $project . '_' . $name . '-' . $kind;
                $volumeFormat = '{"Name":{{json .Name}},"Driver":{{json .Driver}},'
                    . '"Options":{{json .Options}},"Labels":{{json .Labels}}}';
                $volumes[$volumeName] = self::decode(self::docker(['volume', 'inspect', '--format', $volumeFormat, $volumeName]));
            }
        }
        DatabaseIsolationInspector::verify($project, $containers, $volumes);
        foreach (['imitation', 'results'] as $name) {
            foreach (['data', 'socket'] as $kind) {
                $volumeName = $project . '_' . $name . '-' . $kind;
                $consumers = trim(self::docker([
                    'container', 'ls', '--all', '--no-trunc',
                    '--filter', 'volume=' . $volumeName,
                    '--format', '{{.ID}}',
                ]));
                if ($consumers !== $containers[$name]['Id']) {
                    throw new RuntimeException("Holodeck {$name} database {$kind} volume has unexpected or missing container consumers.");
                }
            }
        }
    }

    private static function decode(string $output): array
    {
        try {
            $value = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Invalid Docker inspection response.', 0, $exception);
        }
        if (!is_array($value) || array_is_list($value)) {
            throw new RuntimeException('Invalid Docker inspection response.');
        }
        return $value;
    }

    private static function docker(array $arguments): string
    {
        $stdout = tmpfile();
        $stderr = tmpfile();
        if ($stdout === false || $stderr === false) {
            if (is_resource($stdout)) {
                fclose($stdout);
            }
            if (is_resource($stderr)) {
                fclose($stderr);
            }
            throw new RuntimeException('Unable to allocate Docker inspection output.');
        }
        try {
            $process = proc_open(['docker', ...$arguments], [
                0 => ['pipe', 'r'],
                1 => $stdout,
                2 => $stderr,
            ], $pipes);
            if (!is_resource($process)) {
                throw new RuntimeException('Unable to start Docker inspection.');
            }
            fclose($pipes[0]);
            $deadline = microtime(true) + 15;
            $failure = null;
            do {
                $status = proc_get_status($process);
                $outSize = fstat($stdout)['size'];
                $errSize = fstat($stderr)['size'];
                if ($outSize > 1048576 || $errSize > 1048576) {
                    $failure = 'Docker inspection output exceeded the limit.';
                    break;
                }
                if (!$status['running']) {
                    break;
                }
                if (microtime(true) >= $deadline) {
                    $failure = 'Docker inspection timed out.';
                    break;
                }
                usleep(100000);
            } while (true);
            if ($failure !== null && $status['running']) {
                proc_terminate($process);
            }
            $exitCode = $status['exitcode'];
            proc_close($process);
            if ($failure !== null) {
                throw new RuntimeException($failure);
            }
            if ($exitCode !== 0) {
                throw new RuntimeException('Docker inspection failed (exit code ' . $exitCode . '); check Docker availability, context, and resource access.');
            }
            rewind($stdout);
            $output = stream_get_contents($stdout, 1048577);
            if ($output === false || strlen($output) > 1048576) {
                throw new RuntimeException('Unable to read Docker inspection output.');
            }
            return $output;
        } finally {
            fclose($stdout);
            fclose($stderr);
        }
    }
}
