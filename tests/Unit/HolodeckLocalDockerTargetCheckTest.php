<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/LocalDockerTargetCheck.php';

final class HolodeckLocalDockerTargetCheckTest extends TestCase
{
    public function testChecksFixedLocalEndpointAndStableDaemonWithoutMutations(): void
    {
        foreach ([
            ['Windows', 'npipe:////./pipe/dockerDesktopLinuxEngine'],
            ['Linux', 'unix:///var/run/docker.sock'],
        ] as [$os, $endpoint]) {
            $responses = $this->responses($endpoint);
            $calls = [];
            $result = LocalDockerTargetCheck::check($os, [], $this->docker($responses, $calls));
            self::assertSame(['context' => 'local', 'endpoint' => $endpoint, 'daemon_id' => 'id-123'], $result);
            self::assertSame([
                ['context', 'show'],
                ['context', 'inspect', '--format', '{{json .Endpoints.docker.Host}}', 'local'],
                ['--host', $endpoint, 'info', '--format', '{"id":{{json .ID}},"os":{{json .OSType}}}'],
                ['context', 'show'],
                ['context', 'inspect', '--format', '{{json .Endpoints.docker.Host}}', 'local'],
                ['--host', $endpoint, 'info', '--format', '{"id":{{json .ID}},"os":{{json .OSType}}}'],
            ], $calls);
        }
    }

    public function testRejectsOverridesAndUnsupportedOsBeforeRunningDocker(): void
    {
        foreach (['DOCKER_HOST', 'docker_context', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH',
            'DOCKER_CONFIG', 'DOCKER_API_VERSION'] as $name) {
            $calls = [];
            try {
                LocalDockerTargetCheck::check('Windows', [$name => 'set'], $this->docker([], $calls));
                self::fail('Environment override was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('overrides', $exception->getMessage());
                self::assertSame([], $calls);
            }
        }
        $calls = [];
        try {
            LocalDockerTargetCheck::check('Darwin', [], $this->docker([], $calls));
            self::fail('Unsupported OS was accepted.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('not supported', $exception->getMessage());
            self::assertSame([], $calls);
        }
    }

    public function testRejectsRemoteAndOtherEndpointsBeforeContactingDaemon(): void
    {
        foreach (['tcp://127.0.0.1:2375', 'ssh://remote', 'npipe:////./pipe/other',
            'unix:///tmp/proxy.sock', 'npipe:////remote/pipe/dockerDesktopLinuxEngine'] as $endpoint) {
            $calls = [];
            $responses = [[0, "local\n"], [0, json_encode($endpoint, JSON_THROW_ON_ERROR)]];
            try {
                LocalDockerTargetCheck::check('Windows', [], $this->docker($responses, $calls));
                self::fail('Unsupported endpoint was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('supported local endpoint', $exception->getMessage());
                self::assertCount(2, $calls);
            }
        }
    }

    public function testRejectsChangesAndInvalidDockerResponses(): void
    {
        $endpoint = 'npipe:////./pipe/dockerDesktopLinuxEngine';
        $cases = [];
        $case = $this->responses($endpoint); $case[0] = [0, "-invalid\n"]; $cases[] = $case;
        $case = $this->responses($endpoint); $case[1] = [0, 'not json']; $cases[] = $case;
        $case = $this->responses($endpoint); $case[1] = [0, '{}']; $cases[] = $case;
        $case = $this->responses($endpoint); $case[2] = [1, 'secret']; $cases[] = $case;
        $case = $this->responses($endpoint); $case[2] = [0, '{"id":"id-123","os":"windows"}']; $cases[] = $case;
        $case = $this->responses($endpoint); $case[2] = [0, '{"id":"","os":"linux"}']; $cases[] = $case;
        $case = $this->responses($endpoint); $case[3] = [0, "different\n"]; $cases[] = $case;
        $case = $this->responses($endpoint); $case[4] = [0, '"tcp://remote:2375"']; $cases[] = $case;
        $case = $this->responses($endpoint); $case[5] = [0, '{"id":"changed","os":"linux"}']; $cases[] = $case;
        foreach ($cases as $responses) {
            $calls = [];
            try {
                LocalDockerTargetCheck::check('Windows', [], $this->docker($responses, $calls));
                self::fail('Invalid Docker inspection was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringNotContainsString('secret', $exception->getMessage());
                foreach ($calls as $call) {
                    if ($call[0] === '--host') {
                        self::assertSame($endpoint, $call[1]);
                        self::assertSame('info', $call[2]);
                    }
                }
            }
        }
    }

    private function responses(string $endpoint): array
    {
        return [
            [0, "local\n"], [0, json_encode($endpoint, JSON_THROW_ON_ERROR)],
            [0, '{"id":"id-123","os":"linux"}'], [0, "local\n"],
            [0, json_encode($endpoint, JSON_THROW_ON_ERROR)], [0, '{"id":"id-123","os":"linux"}'],
        ];
    }

    private function docker(array $responses, array &$calls): Closure
    {
        return static function (array $command) use (&$responses, &$calls): array {
            $calls[] = $command;
            if ($responses === []) {
                throw new LogicException('Unexpected Docker invocation.');
            }
            return array_shift($responses);
        };
    }
}
