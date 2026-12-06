<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/RecorderProbeInspector.php';

final class HolodeckRecorderProbeInspectorTest extends TestCase
{
    private const PROJECT = 'holodeck-test';
    private const CONTAINER = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const IMAGE = 'sha256:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const FILES = [
        'html/includes/classes/DatabaseMigrationRunner.class.php',
        'html/includes/classes/HolodeckDatabase.class.php',
        'html/includes/classes/HolodeckSocket.class.php',
        'holodeck/DatabaseGrantInspector.php',
        'holodeck/DatabaseIsolationInspector.php',
        'holodeck/ImitationDatabase.php',
        'holodeck/ResultsDatabase.php',
        'holodeck/ResultsIdentity.php',
        'holodeck/ResultsSchema.php',
        'holodeck/RunStore.php',
        'holodeck/ScenarioCatalog.php',
        'holodeck/WalkInFixture.php',
        'holodeck/WorkerContracts.php',
        'holodeck/WorkerCycle.php',
        'holodeck/WorkerLifecycle.php',
        'holodeck/WorkerRunStore.php',
        'tests/fixtures/holodeck-results-connection-probe.php',
        'tests/fixtures/holodeck-imitation-socket-probe.php',
        'tests/fixtures/holodeck-run-store-probe.php',
        'tests/fixtures/holodeck-run-read-probe.php',
        'tests/fixtures/holodeck-run-history-probe.php',
        'tests/fixtures/holodeck-checkpoint-recorder-probe.php',
        'tests/fixtures/holodeck-checkpoint-recording.php',
        'tests/fixtures/holodeck-recorder-grants-probe.php',
        'tests/fixtures/holodeck-event-worker.php',
        'tests/fixtures/holodeck-worker-lifecycle-probe.php',
        'tests/fixtures/holodeck-worker-process-mysql-probe.php',
        'tests/fixtures/holodeck-worker-process-runtime.php',
        'tests/fixtures/holodeck-worker-process-child.php',
    ];

    public function testRejectsUnsafeInspection(): void
    {
        RecorderProbeInspector::verify(self::PROJECT, self::CONTAINER, self::IMAGE, $this->inspection(), $this->sources());
        $mutations = [
            static function (&$c): void { $c['Id'] = str_repeat('c', 64); },
            static function (&$c): void { $c['Image'] = 'sha256:' . str_repeat('c', 64); },
            static function (&$c): void { $c['State']['Running'] = false; },
            static function (&$c): void { $c['Config']['User'] = '0:0'; },
            static function (&$c): void { $c['HostConfig']['NetworkMode'] = 'host'; },
            static function (&$c): void { $c['HostConfig']['Privileged'] = true; },
            static function (&$c): void { $c['HostConfig']['ReadonlyRootfs'] = false; },
            static function (&$c): void { $c['HostConfig']['CapDrop'] = []; },
            static function (&$c): void { $c['HostConfig']['CapAdd'] = ['NET_ADMIN']; },
            static function (&$c): void { $c['HostConfig']['SecurityOpt'] = []; },
            static function (&$c): void { $c['HostConfig']['PidsLimit'] = 0; },
            static function (&$c): void { unset($c['HostConfig']['Memory']); },
            static function (&$c): void { $c['HostConfig']['MemorySwap'] = -1; },
            static function (&$c): void { $c['HostConfig']['PidMode'] = 'host'; },
            static function (&$c): void { $c['HostConfig']['IpcMode'] = 'host'; },
            static function (&$c): void { $c['HostConfig']['UTSMode'] = 'host'; },
            static function (&$c): void { $c['HostConfig']['UsernsMode'] = 'host'; },
            static function (&$c): void { $c['HostConfig']['CgroupnsMode'] = 'host'; },
            static function (&$c): void { $c['HostConfig']['PortBindings'] = ['80/tcp' => [['HostPort' => '80']]]; },
            static function (&$c): void { $c['HostConfig']['Devices'] = [['PathOnHost' => '/dev/null']]; },
            static function (&$c): void { $c['HostConfig']['DeviceRequests'] = [['Driver' => 'example']]; },
            static function (&$c): void { $c['HostConfig']['VolumesFrom'] = ['other']; },
            static function (&$c): void { unset($c['HostConfig']['Sysctls']); },
            static function (&$c): void { $c['HostConfig']['Tmpfs']['/tmp'] = 'mode=1777'; },
            static function (&$c): void { $c['HostConfig']['Tmpfs']['/extra'] = ''; },
            static function (&$c): void { $c['NetworkSettings']['Networks']['bridge'] = []; },
            static function (&$c): void { $c['NetworkSettings']['Networks']['none']['IPAddress'] = '192.0.2.1'; },
            static function (&$c): void { unset($c['NetworkSettings']['Networks']); },
            static function (&$c): void { $c['Mounts'][0]['Name'] = 'other_results-socket'; },
            static function (&$c): void { $c['Mounts'][0]['Destination'] = '/run/holodeck-imitation'; },
            static function (&$c): void { $c['Mounts'][0]['RW'] = true; },
            static function (&$c): void { $c['Mounts'][1]['RW'] = true; },
            static function (&$c): void { $c['Mounts'][1]['Source'] = '/host/other'; },
            static function (&$c): void { unset($c['Mounts'][1]['Source']); },
            static function (&$c): void { $c['Mounts'][1] = $c['Mounts'][2]; },
            static function (&$c): void { $c['Mounts'][1] = 'invalid'; },
            static function (&$c): void { $c['Mounts'][] = ['Type' => 'volume']; },
        ];
        foreach ($mutations as $mutation) {
            $container = $this->inspection();
            $mutation($container);
            try {
                RecorderProbeInspector::verify(self::PROJECT, self::CONTAINER, self::IMAGE, $container, $this->sources());
                self::fail('Unsafe recorder probe inspection was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Holodeck recorder probe', $exception->getMessage());
            }
        }
    }

    public function testRejectsInvalidInputs(): void
    {
        foreach ([['../shared', self::CONTAINER, self::IMAGE], [self::PROJECT, 'bad', self::IMAGE],
            [self::PROJECT, self::CONTAINER, 'bad']] as [$project, $container, $image]) {
            try {
                RecorderProbeInspector::verify($project, $container, $image, $this->inspection(), $this->sources());
                self::fail('Invalid probe identity was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('Holodeck', $exception->getMessage());
            }
        }
        $sources = $this->sources();
        $cases = [$sources, $sources, $sources, $sources];
        unset($cases[0]['/probe/holodeck/ResultsDatabase.php']);
        $cases[1]['/probe/extra'] = '/host/extra';
        $cases[2]['/probe/holodeck/ResultsDatabase.php'] = '';
        $cases[3]['/probe/holodeck/ResultsDatabase.php'] = "bad\0path";
        foreach ($cases as $case) {
            try {
                RecorderProbeInspector::verify(self::PROJECT, self::CONTAINER, self::IMAGE, $this->inspection(), $case);
                self::fail('Invalid expected bind sources were accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Invalid Holodeck recorder probe bind sources.', $exception->getMessage());
            }
        }
    }

    public function testWindowsMountSourceRequiresExactPath(): void
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            self::markTestSkipped('Docker Desktop drive mapping applies only on Windows.');
        }
        $container = $this->inspection();
        $sources = $this->sources();
        $destination = $container['Mounts'][1]['Destination'];
        $sources[$destination] = 'C:\\workspace\\fixture.php';
        $container['Mounts'][1]['Source'] = '/run/desktop/mnt/host/c/workspace/fixture.php';
        RecorderProbeInspector::verify(self::PROJECT, self::CONTAINER, self::IMAGE, $container, $sources);
        self::assertTrue(true);
        $container['Mounts'][1]['Source'] = '/run/desktop/mnt/host/d/workspace/fixture.php';
        $this->expectException(RuntimeException::class);
        RecorderProbeInspector::verify(self::PROJECT, self::CONTAINER, self::IMAGE, $container, $sources);
    }

    public function testRestrictedProfileRejectsPrivilegedAndAlteredMounts(): void
    {
        $container = $this->inspection();
        $excluded = [
            '/probe/html/includes/classes/DatabaseMigrationRunner.class.php',
            '/probe/html/includes/classes/HolodeckDatabase.class.php',
            '/probe/html/includes/classes/HolodeckSocket.class.php',
            '/probe/holodeck/ResultsDatabase.php',
            '/probe/holodeck/ResultsSchema.php',
            '/probe/holodeck/WorkerLifecycle.php',
            '/probe/holodeck/WorkerCycle.php',
            '/probe/holodeck/WorkerRunStore.php',
            '/probe/tests/fixtures/holodeck-results-connection-probe.php',
            '/probe/tests/fixtures/holodeck-imitation-socket-probe.php',
            '/probe/tests/fixtures/holodeck-run-store-probe.php',
            '/probe/tests/fixtures/holodeck-run-read-probe.php',
            '/probe/tests/fixtures/holodeck-run-history-probe.php',
            '/probe/tests/fixtures/holodeck-checkpoint-recorder-probe.php',
            '/probe/tests/fixtures/holodeck-recorder-grants-probe.php',
            '/probe/tests/fixtures/holodeck-event-worker.php',
            '/probe/tests/fixtures/holodeck-worker-lifecycle-probe.php',
            '/probe/tests/fixtures/holodeck-worker-process-mysql-probe.php',
            '/probe/tests/fixtures/holodeck-worker-process-runtime.php',
            '/probe/tests/fixtures/holodeck-worker-process-child.php',
        ];
        $container['Mounts'] = array_values(array_filter(
            $container['Mounts'],
            static fn(array $mount): bool => !in_array($mount['Destination'], $excluded, true)
        ));
        $destination = '/probe/tests/fixtures/holodeck-restricted-recorder-probe.php';
        $container['Mounts'][] = [
            'Type' => 'bind', 'Source' => '/host/restricted.php', 'Destination' => $destination, 'RW' => false,
        ];
        $container['Mounts'][] = [
            'Type' => 'bind', 'Source' => '/host/restricted-checkpoint.php',
            'Destination' => '/probe/tests/fixtures/holodeck-restricted-checkpoint-probe.php', 'RW' => false,
        ];
        $sources = [];
        foreach ($container['Mounts'] as $mount) {
            if ($mount['Type'] === 'bind') {
                $sources[$mount['Destination']] = $mount['Source'];
            }
        }
        RecorderProbeInspector::verifyRestricted(self::PROJECT, self::CONTAINER, self::IMAGE, $container, $sources);
        self::assertTrue(true);
        foreach ([
            static function (&$c): void { $c['Mounts'][0]['Name'] = 'other_results-socket'; },
            static function (&$c): void { $c['Mounts'][1]['Source'] = '/host/other'; },
            static function (&$c): void { $c['Mounts'][1]['RW'] = true; },
            static function (&$c): void { $c['HostConfig']['NetworkMode'] = 'host'; },
            static function (&$c): void { $c['Mounts'][] = ['Type' => 'bind', 'Destination' => '/probe/tests/fixtures/holodeck-run-store-probe.php', 'Source' => '/host/privileged', 'RW' => false]; },
        ] as $mutation) {
            $modified = $container;
            $mutation($modified);
            try {
                RecorderProbeInspector::verifyRestricted(self::PROJECT, self::CONTAINER, self::IMAGE, $modified, $sources);
                self::fail('Unsafe restricted recorder configuration was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Holodeck restricted recorder probe', $exception->getMessage());
            }
        }
        unset($sources[$destination]);
        $this->expectException(InvalidArgumentException::class);
        RecorderProbeInspector::verifyRestricted(self::PROJECT, self::CONTAINER, self::IMAGE, $container, $sources);
    }

    private function sources(): array
    {
        $sources = [];
        foreach (self::FILES as $file) {
            $sources['/probe/' . $file] = '/host/' . $file;
        }
        return $sources;
    }

    private function inspection(): array
    {
        $mounts = [[
            'Type' => 'volume', 'Name' => 'holodeck-test_results-socket',
            'Destination' => '/var/run/holodeck-results', 'RW' => false,
        ]];
        foreach ($this->sources() as $destination => $source) {
            $mounts[] = ['Type' => 'bind', 'Source' => $source, 'Destination' => $destination, 'RW' => false];
        }
        return [
            'Id' => self::CONTAINER, 'Image' => self::IMAGE,
            'Config' => ['User' => '65534:65534'], 'State' => ['Running' => true],
            'HostConfig' => [
                'NetworkMode' => 'none', 'Privileged' => false, 'ReadonlyRootfs' => true,
                'CapDrop' => ['ALL'], 'CapAdd' => null, 'SecurityOpt' => ['no-new-privileges'],
                'PidsLimit' => 128, 'Memory' => 268435456, 'MemorySwap' => 268435456,
                'PortBindings' => [], 'Devices' => [], 'DeviceRequests' => null,
                'VolumesFrom' => null, 'Sysctls' => null, 'PidMode' => '', 'IpcMode' => 'private',
                'UTSMode' => '', 'UsernsMode' => '', 'CgroupnsMode' => 'private',
                'Tmpfs' => ['/tmp' => 'mode=1777,size=16m'],
            ],
            'NetworkSettings' => ['Networks' => [
                'none' => ['IPAddress' => '', 'GlobalIPv6Address' => '', 'Gateway' => '', 'IPv6Gateway' => ''],
            ]],
            'Mounts' => $mounts,
        ];
    }
}
