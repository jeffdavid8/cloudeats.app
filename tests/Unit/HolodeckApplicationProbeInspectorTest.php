<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/ApplicationProbeInspector.php';

final class HolodeckApplicationProbeInspectorTest extends TestCase
{
    private const PROJECT = 'holodeck-test';
    private const CONTAINER = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const IMAGE = 'sha256:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    public function testRejectsUnsafeOrIncompleteProbeInspection(): void
    {
        ApplicationProbeInspector::verify(self::PROJECT, self::CONTAINER, self::IMAGE, $this->inspection(), $this->sources());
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
            static function (&$c): void { $c['HostConfig']['SecurityOpt'] = ['no-new-privileges', 'seccomp=unconfined']; },
            static function (&$c): void { $c['HostConfig']['PidsLimit'] = 0; },
            static function (&$c): void { $c['HostConfig']['Memory'] = 0; },
            static function (&$c): void { $c['HostConfig']['Memory'] = 536870912; },
            static function (&$c): void { unset($c['HostConfig']['Memory']); },
            static function (&$c): void { $c['HostConfig']['MemorySwap'] = -1; },
            static function (&$c): void { $c['HostConfig']['MemorySwap'] = 536870912; },
            static function (&$c): void { unset($c['HostConfig']['MemorySwap']); },
            static function (&$c): void { $c['HostConfig']['PidMode'] = 'host'; },
            static function (&$c): void { $c['HostConfig']['IpcMode'] = 'shareable'; },
            static function (&$c): void { $c['HostConfig']['UTSMode'] = 'host'; },
            static function (&$c): void { $c['HostConfig']['UsernsMode'] = 'host'; },
            static function (&$c): void { $c['HostConfig']['CgroupnsMode'] = 'host'; },
            static function (&$c): void { $c['HostConfig']['PortBindings'] = ['80/tcp' => [['HostPort' => '80']]]; },
            static function (&$c): void { $c['HostConfig']['Devices'] = [['PathOnHost' => '/dev/null']]; },
            static function (&$c): void { $c['HostConfig']['DeviceRequests'] = [['Driver' => 'example']]; },
            static function (&$c): void { $c['HostConfig']['VolumesFrom'] = ['other']; },
            static function (&$c): void { $c['HostConfig']['Sysctls'] = ['kernel.shmmax' => '1']; },
            static function (&$c): void { unset($c['HostConfig']['Sysctls']); },
            static function (&$c): void { $c['HostConfig']['Tmpfs']['/tmp'] = 'mode=0755'; },
            static function (&$c): void { $c['HostConfig']['Tmpfs']['/tmp'] = 'mode=1777'; },
            static function (&$c): void { $c['HostConfig']['Tmpfs']['/run/holodeck/storage'] = 'uid=65534,gid=65534,mode=0700'; },
            static function (&$c): void { $c['HostConfig']['Tmpfs']['/extra'] = ''; },
            static function (&$c): void { $c['NetworkSettings']['Networks']['bridge'] = []; },
            static function (&$c): void { $c['NetworkSettings']['Networks']['none']['IPAddress'] = '192.0.2.1'; },
            static function (&$c): void { unset($c['NetworkSettings']['Networks']['none']['Gateway']); },
            static function (&$c): void { $c['Mounts'][0]['Name'] = 'other'; },
            static function (&$c): void { $c['Mounts'][0]['RW'] = true; },
            static function (&$c): void { $c['Mounts'][1]['RW'] = true; },
            static function (&$c): void { $c['Mounts'][1]['Source'] = '/host/other'; },
            static function (&$c): void { unset($c['Mounts'][1]['Source']); },
            static function (&$c): void { $c['Mounts'][1]['Type'] = 'volume'; },
            static function (&$c): void { $c['Mounts'][1]['Destination'] = '/probe/html'; },
            static function (&$c): void { $c['Mounts'][1] = $c['Mounts'][2]; },
            static function (&$c): void { $c['Mounts'][1] = 'invalid'; },
            static function (&$c): void { $c['Mounts'][] = ['Type' => 'bind']; },
        ];
        foreach ($mutations as $mutation) {
            $container = $this->inspection();
            $mutation($container);
            try {
                ApplicationProbeInspector::verify(self::PROJECT, self::CONTAINER, self::IMAGE, $container, $this->sources());
                self::fail('Unsafe application probe inspection was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Holodeck application probe', $exception->getMessage());
            }
        }
    }

    public function testRejectsInvalidIdentities(): void
    {
        foreach ([['../shared', self::CONTAINER, self::IMAGE], [self::PROJECT, 'bad', self::IMAGE],
            [self::PROJECT, self::CONTAINER, 'bad']] as [$project, $containerId, $imageId]) {
            try {
                ApplicationProbeInspector::verify($project, $containerId, $imageId, $this->inspection(), $this->sources());
                self::fail('Invalid probe identity was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('Holodeck', $exception->getMessage());
            }
        }
    }

    public function testRejectsIncompleteOrInvalidExpectedSources(): void
    {
        $sources = $this->sources();
        $cases = [];
        $missing = $sources;
        unset($missing['/probe/vendor']);
        $cases[] = $missing;
        $extra = $sources;
        $extra['/probe/extra'] = '/host/extra';
        $cases[] = $extra;
        $empty = $sources;
        $empty['/probe/vendor'] = '';
        $cases[] = $empty;
        $null = $sources;
        $null['/probe/vendor'] = null;
        $cases[] = $null;
        foreach ($cases as $case) {
            try {
                ApplicationProbeInspector::verify(self::PROJECT, self::CONTAINER, self::IMAGE, $this->inspection(), $case);
                self::fail('Invalid expected bind sources were accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Invalid Holodeck application probe bind sources.', $exception->getMessage());
            }
        }
    }

    public function testDockerDesktopWindowsMountSourceRequiresExactPath(): void
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            self::markTestSkipped('Docker Desktop drive mapping applies only on Windows.');
        }
        $container = $this->inspection();
        $sources = $this->sources();
        $destination = '/probe/vendor';
        $sources[$destination] = 'C:\\workspace\\vendor';
        foreach ($container['Mounts'] as &$mount) {
            if ($mount['Destination'] === $destination) {
                $mount['Source'] = '/run/desktop/mnt/host/c/workspace/vendor';
            }
        }
        unset($mount);
        ApplicationProbeInspector::verify(self::PROJECT, self::CONTAINER, self::IMAGE, $container, $sources);
        self::assertTrue(true);
        $sources[$destination] = 'C:\\workspace\\different';
        $this->expectException(RuntimeException::class);
        ApplicationProbeInspector::verify(self::PROJECT, self::CONTAINER, self::IMAGE, $container, $sources);
    }

    private function sources(): array
    {
        $sources = [];
        foreach ($this->inspection()['Mounts'] as $mount) {
            if ($mount['Type'] === 'bind') {
                $sources[$mount['Destination']] = $mount['Source'];
            }
        }
        return $sources;
    }

    private function inspection(): array
    {
        $mounts = [[
            'Type' => 'volume', 'Name' => 'holodeck-test_imitation-socket',
            'Destination' => '/run/holodeck-imitation', 'RW' => false,
        ]];
        foreach ([
            '/probe/holodeck/ResultsDatabase.php',
            '/probe/holodeck/ResultsIdentity.php',
            '/probe/tests/fixtures/holodeck-results-connection-probe.php',
            '/probe/tests/fixtures/holodeck-application-probe.php',
            '/probe/tests/fixtures/holodeck-checkout-probe.php',
            '/probe/tests/fixtures/holodeck-http-checkout-probe.php',
            '/probe/tests/fixtures/holodeck-delivery-model-probe.php',
            '/probe/tests/fixtures/holodeck-delivery-api-worker.php',
            '/probe/tests/fixtures/holodeck-delivery-checkout-worker.php',
            '/probe/tests/fixtures/holodeck-vault-canary.php',
            '/probe/tests/fixtures/holodeck-stripe-canary.php',
            '/probe/vendor',
        ] as $destination) {
            $mounts[] = ['Type' => 'bind', 'Source' => '/host' . $destination, 'Destination' => $destination, 'RW' => false];
        }
        return [
            'Id' => self::CONTAINER,
            'Image' => self::IMAGE,
            'Config' => ['User' => '65534:65534'],
            'State' => ['Running' => true],
            'HostConfig' => [
                'NetworkMode' => 'none', 'Privileged' => false, 'ReadonlyRootfs' => true,
                'CapDrop' => ['ALL'], 'CapAdd' => null, 'SecurityOpt' => ['no-new-privileges'],
                'PidsLimit' => 128, 'Memory' => 268435456, 'MemorySwap' => 268435456,
                'PortBindings' => [], 'Devices' => [], 'DeviceRequests' => null,
                'VolumesFrom' => null, 'Sysctls' => null, 'PidMode' => '', 'IpcMode' => 'private',
                'UTSMode' => '', 'UsernsMode' => '', 'CgroupnsMode' => 'private',
                'Tmpfs' => [
                    '/run/holodeck/storage' => 'uid=65534,gid=65534,mode=0700,size=64m',
                    '/tmp' => 'mode=1777,size=16m',
                ],
            ],
            'NetworkSettings' => ['Networks' => [
                'none' => ['IPAddress' => '', 'GlobalIPv6Address' => '', 'Gateway' => '', 'IPv6Gateway' => ''],
            ]],
            'Mounts' => $mounts,
        ];
    }
}
