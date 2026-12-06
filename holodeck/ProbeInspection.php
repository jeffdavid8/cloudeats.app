<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/DatabaseIsolationInspector.php';

final class ProbeInspection
{
    public static function verify(
        string $project,
        string $containerId,
        string $imageId,
        array $container,
        array $bindSources,
        string $kind,
        array $bindDestinations,
        string $socketDestination,
        string $socketVolume,
        array $tmpfs
    ): void
    {
        DatabaseIsolationInspector::assertProject($project);
        if (!preg_match('/^[a-f0-9]{64}$/D', $containerId)
            || !preg_match('/^sha256:[a-f0-9]{64}$/D', $imageId)) {
            throw new InvalidArgumentException('Invalid Holodeck ' . $kind . ' probe identity.');
        }
        $destinations = array_keys($bindSources);
        $expectedDestinations = $bindDestinations;
        sort($destinations);
        sort($expectedDestinations);
        if ($destinations !== $expectedDestinations) {
            throw new InvalidArgumentException('Invalid Holodeck ' . $kind . ' probe bind sources.');
        }
        foreach ($bindSources as $source) {
            if (!is_string($source) || $source === '' || str_contains($source, "\0")) {
                throw new InvalidArgumentException('Invalid Holodeck ' . $kind . ' probe bind sources.');
            }
        }

        $host = $container['HostConfig'] ?? null;
        if (($container['Id'] ?? null) !== $containerId
            || ($container['Image'] ?? null) !== $imageId
            || ($container['State']['Running'] ?? null) !== true
            || ($container['Config']['User'] ?? null) !== '65534:65534'
            || !is_array($host)
            || ($host['NetworkMode'] ?? null) !== 'none'
            || ($host['Privileged'] ?? null) !== false
            || ($host['ReadonlyRootfs'] ?? null) !== true
            || ($host['CapDrop'] ?? null) !== ['ALL']
            || ($host['SecurityOpt'] ?? null) !== ['no-new-privileges']
            || ($host['PidsLimit'] ?? null) !== 128
            || ($host['Memory'] ?? null) !== 268435456
            || ($host['MemorySwap'] ?? null) !== 268435456
            || ($host['PidMode'] ?? null) !== ''
            || ($host['IpcMode'] ?? null) !== 'private'
            || ($host['UTSMode'] ?? null) !== ''
            || ($host['UsernsMode'] ?? null) !== ''
            || ($host['CgroupnsMode'] ?? null) !== 'private'
            || !is_array($host['Tmpfs'] ?? null)
            || count($host['Tmpfs']) !== count($tmpfs)) {
            throw new RuntimeException('Holodeck ' . $kind . ' probe configuration is invalid.');
        }
        foreach ($tmpfs as $path => $options) {
            if (($host['Tmpfs'][$path] ?? null) !== $options) {
                throw new RuntimeException('Holodeck ' . $kind . ' probe configuration is invalid.');
            }
        }
        foreach (['PortBindings', 'Devices', 'DeviceRequests', 'CapAdd', 'VolumesFrom', 'Sysctls'] as $field) {
            if (!array_key_exists($field, $host) || ($host[$field] !== null && $host[$field] !== [])) {
                throw new RuntimeException('Holodeck ' . $kind . ' probe configuration is invalid.');
            }
        }

        $networks = $container['NetworkSettings']['Networks'] ?? null;
        if (!is_array($networks) || array_diff(array_keys($networks), ['none']) !== []
            || (array_key_exists('none', $networks) && (
                !is_array($networks['none'])
                || ($networks['none']['IPAddress'] ?? null) !== ''
                || ($networks['none']['GlobalIPv6Address'] ?? null) !== ''
                || ($networks['none']['Gateway'] ?? null) !== ''
                || ($networks['none']['IPv6Gateway'] ?? null) !== ''
            ))) {
            throw new RuntimeException('Holodeck ' . $kind . ' probe network is invalid.');
        }

        $expected = array_fill_keys($bindDestinations, 'bind');
        $expected[$socketDestination] = 'volume';
        $mounts = $container['Mounts'] ?? null;
        if (!is_array($mounts) || count($mounts) !== count($expected)) {
            throw new RuntimeException('Holodeck ' . $kind . ' probe mounts are invalid.');
        }
        foreach ($mounts as $mount) {
            if (!is_array($mount)) {
                throw new RuntimeException('Holodeck ' . $kind . ' probe mounts are invalid.');
            }
            $destination = $mount['Destination'] ?? null;
            if (!is_string($destination) || !isset($expected[$destination])
                || ($mount['Type'] ?? null) !== $expected[$destination]
                || ($mount['RW'] ?? null) !== false
                || ($expected[$destination] === 'bind'
                    && !self::matchesSource($bindSources[$destination], $mount['Source'] ?? null))
                || ($destination === $socketDestination
                    && ($mount['Name'] ?? null) !== $project . '_' . $socketVolume)) {
                throw new RuntimeException('Holodeck ' . $kind . ' probe mounts are invalid.');
            }
            unset($expected[$destination]);
        }
        if ($expected !== []) {
            throw new RuntimeException('Holodeck ' . $kind . ' probe mounts are incomplete.');
        }
    }

    private static function matchesSource(string $expected, mixed $actual): bool
    {
        if ($actual === $expected) {
            return true;
        }
        if (DIRECTORY_SEPARATOR !== '\\' || !is_string($actual)
            || !preg_match('/^([A-Za-z]):\\\\(.+)$/D', $expected, $parts)) {
            return false;
        }
        return $actual === '/run/desktop/mnt/host/' . strtolower($parts[1]) . '/'
            . str_replace('\\', '/', $parts[2]);
    }
}
