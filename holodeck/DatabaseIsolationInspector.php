<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class DatabaseIsolationInspector
{
    public static function verify(string $project, array $containers, array $volumes): void
    {
        self::assertProject($project);
        foreach (['imitation', 'results'] as $name) {
            $container = $containers[$name] ?? null;
            if (!is_array($container)
                || ($container['Config']['Labels']['com.docker.compose.project'] ?? null) !== $project
                || ($container['Config']['Labels']['com.docker.compose.service'] ?? null) !== $name . '-db'
                || ($container['Config']['Image'] ?? null) !== 'mysql:8.0'
                || ($container['State']['Running'] ?? null) !== true
                || ($container['State']['Health']['Status'] ?? null) !== 'healthy'
                || ($container['HostConfig']['NetworkMode'] ?? null) !== 'none'
                || ($container['HostConfig']['Privileged'] ?? null) !== false
                || !self::emptyDockerField($container['HostConfig'] ?? null, 'PortBindings')
                || !self::emptyDockerField($container['HostConfig'] ?? null, 'Devices')
                || !self::emptyDockerField($container['HostConfig'] ?? null, 'DeviceRequests')
                || !self::emptyDockerField($container['HostConfig'] ?? null, 'CapAdd')
                || !self::emptyDockerField($container['HostConfig'] ?? null, 'VolumesFrom')
                || !self::emptyDockerField($container['HostConfig'] ?? null, 'SecurityOpt')
                || !self::emptyDockerField($container['HostConfig'] ?? null, 'Sysctls')
                || ($container['HostConfig']['PidMode'] ?? null) !== ''
                || ($container['HostConfig']['IpcMode'] ?? null) !== 'private'
                || ($container['HostConfig']['UTSMode'] ?? null) !== ''
                || ($container['HostConfig']['UsernsMode'] ?? null) !== ''
                || ($container['HostConfig']['CgroupnsMode'] ?? null) !== 'private') {
                throw new RuntimeException("Holodeck {$name} database container is not isolated or healthy.");
            }
            $networks = $container['NetworkSettings']['Networks'] ?? null;
            if (!is_array($networks) || array_diff(array_keys($networks), ['none']) !== []
                || (isset($networks['none']) && (
                    !empty($networks['none']['IPAddress']) || !empty($networks['none']['GlobalIPv6Address'])
                    || !empty($networks['none']['Gateway']) || !empty($networks['none']['IPv6Gateway'])
                ))) {
                throw new RuntimeException("Holodeck {$name} database network is invalid.");
            }
            $expected = [
                '/var/lib/mysql' => $project . '_' . $name . '-data',
                '/var/run/mysqld' => $project . '_' . $name . '-socket',
            ];
            $mounts = $container['Mounts'] ?? null;
            if (!is_array($mounts) || count($mounts) !== count($expected)) {
                throw new RuntimeException("Holodeck {$name} database mounts are invalid.");
            }
            foreach ($mounts as $mount) {
                $destination = $mount['Destination'] ?? '';
                $volumeName = $expected[$destination] ?? null;
                if ($volumeName === null || ($mount['Type'] ?? null) !== 'volume'
                    || ($mount['Name'] ?? null) !== $volumeName || ($mount['RW'] ?? null) !== true) {
                    throw new RuntimeException("Holodeck {$name} database mounts are invalid.");
                }
                unset($expected[$destination]);
                $volume = $volumes[$volumeName] ?? null;
                if (!is_array($volume) || ($volume['Name'] ?? null) !== $volumeName
                    || ($volume['Driver'] ?? null) !== 'local' || !empty($volume['Options'])
                    || ($volume['Labels']['com.docker.compose.project'] ?? null) !== $project
                    || ($volume['Labels']['com.docker.compose.volume'] ?? null) !== $name . ($destination === '/var/lib/mysql' ? '-data' : '-socket')) {
                    throw new RuntimeException("Holodeck {$name} database volume ownership is invalid.");
                }
            }
            if ($expected !== []) {
                throw new RuntimeException("Holodeck {$name} database mounts are incomplete.");
            }
        }
    }

    public static function assertProject(string $project): void
    {
        if (!preg_match('/^holodeck-[a-z0-9][a-z0-9-]{0,47}$/D', $project)) {
            throw new InvalidArgumentException('Invalid Holodeck project identity.');
        }
    }

    private static function emptyDockerField(mixed $config, string $key): bool
    {
        return is_array($config) && array_key_exists($key, $config)
            && ($config[$key] === null || $config[$key] === []);
    }
}
