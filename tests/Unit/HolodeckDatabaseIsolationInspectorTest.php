<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/DatabaseIsolationInspector.php';

final class HolodeckDatabaseIsolationInspectorTest extends TestCase
{
    public function testRejectsUnsafeOrIncompleteInspections(): void
    {
        [$containers, $volumes] = $this->inspection();
        DatabaseIsolationInspector::verify('holodeck-test', $containers, $volumes);
        $mutations = [
            static function (&$c, &$v): void { $c['imitation']['HostConfig']['NetworkMode'] = 'host'; },
            static function (&$c, &$v): void { $c['results']['NetworkSettings']['Networks'] = ['other' => []]; },
            static function (&$c, &$v): void { $c['imitation']['HostConfig']['Privileged'] = true; },
            static function (&$c, &$v): void { $c['imitation']['HostConfig']['CapAdd'] = ['NET_ADMIN']; },
            static function (&$c, &$v): void { $c['results']['HostConfig']['PidMode'] = 'host'; },
            static function (&$c, &$v): void { $c['results']['HostConfig']['PidMode'] = 'container:other'; },
            static function (&$c, &$v): void { $c['results']['HostConfig']['IpcMode'] = 'shareable'; },
            static function (&$c, &$v): void { $c['results']['HostConfig']['IpcMode'] = 'container:other'; },
            static function (&$c, &$v): void { $c['results']['HostConfig']['UTSMode'] = 'host'; },
            static function (&$c, &$v): void { $c['results']['HostConfig']['UsernsMode'] = 'host'; },
            static function (&$c, &$v): void { $c['results']['HostConfig']['CgroupnsMode'] = 'host'; },
            static function (&$c, &$v): void { unset($c['results']['HostConfig']['PidMode']); },
            static function (&$c, &$v): void { unset($c['results']['HostConfig']['DeviceRequests']); },
            static function (&$c, &$v): void { $c['results']['HostConfig']['Devices'] = false; },
            static function (&$c, &$v): void { $c['results']['HostConfig']['DeviceRequests'] = [['Driver' => 'example']]; },
            static function (&$c, &$v): void { $c['results']['HostConfig']['VolumesFrom'] = ['other']; },
            static function (&$c, &$v): void { $c['results']['HostConfig']['SecurityOpt'] = ['seccomp=unconfined']; },
            static function (&$c, &$v): void { $c['results']['HostConfig']['Sysctls'] = ['kernel.shmmax' => '1']; },
            static function (&$c, &$v): void { $c['results']['HostConfig']['PortBindings'] = ['3306/tcp' => [['HostPort' => '3306']]]; },
            static function (&$c, &$v): void { $c['imitation']['Mounts'][0]['Type'] = 'bind'; },
            static function (&$c, &$v): void { $c['imitation']['Mounts'][1]['Name'] = 'other'; },
            static function (&$c, &$v): void { $c['results']['Mounts'][] = ['Type' => 'bind']; },
            static function (&$c, &$v): void { $v['holodeck-test_imitation-data']['Labels']['com.docker.compose.project'] = 'other'; },
            static function (&$c, &$v): void { $v['holodeck-test_results-data']['Options'] = ['type' => 'nfs']; },
            static function (&$c, &$v): void { unset($v['holodeck-test_results-socket']); },
            static function (&$c, &$v): void { $c['results']['State']['Health']['Status'] = 'unhealthy'; },
            static function (&$c, &$v): void { unset($c['imitation']); },
        ];
        foreach ($mutations as $mutation) {
            [$containers, $volumes] = $this->inspection();
            $mutation($containers, $volumes);
            try {
                DatabaseIsolationInspector::verify('holodeck-test', $containers, $volumes);
                self::fail('Unsafe Docker configuration was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Holodeck', $exception->getMessage());
            }
        }
    }

    public function testRejectsUntrustedProjectIdentity(): void
    {
        [$containers, $volumes] = $this->inspection();
        $this->expectException(InvalidArgumentException::class);
        DatabaseIsolationInspector::verify('../shared', $containers, $volumes);
    }

    private function inspection(): array
    {
        $containers = [];
        $volumes = [];
        foreach (['imitation', 'results'] as $name) {
            $mounts = [];
            foreach (['data' => '/var/lib/mysql', 'socket' => '/var/run/mysqld'] as $kind => $destination) {
                $volume = 'holodeck-test_' . $name . '-' . $kind;
                $mounts[] = ['Type' => 'volume', 'Name' => $volume, 'Destination' => $destination, 'RW' => true];
                $volumes[$volume] = [
                    'Name' => $volume,
                    'Driver' => 'local',
                    'Options' => null,
                    'Labels' => ['com.docker.compose.project' => 'holodeck-test', 'com.docker.compose.volume' => $name . '-' . $kind],
                ];
            }
            $containers[$name] = [
                'Config' => ['Image' => 'mysql:8.0', 'Labels' => ['com.docker.compose.project' => 'holodeck-test', 'com.docker.compose.service' => $name . '-db']],
                'State' => ['Running' => true, 'Health' => ['Status' => 'healthy']],
                'HostConfig' => [
                    'NetworkMode' => 'none', 'Privileged' => false, 'PortBindings' => [], 'Devices' => [],
                    'DeviceRequests' => null, 'CapAdd' => null, 'VolumesFrom' => null,
                    'SecurityOpt' => null, 'Sysctls' => null, 'PidMode' => '', 'IpcMode' => 'private',
                    'UTSMode' => '', 'UsernsMode' => '', 'CgroupnsMode' => 'private',
                ],
                'NetworkSettings' => ['Networks' => []],
                'Mounts' => $mounts,
            ];
        }
        return [$containers, $volumes];
    }
}
