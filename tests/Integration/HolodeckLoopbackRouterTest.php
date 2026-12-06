<?php

use PHPUnit\Framework\TestCase;

final class HolodeckLoopbackRouterTest extends TestCase
{
    /**
     * @dataProvider modes
     */
    public function testRouterRejectsDirectPathsAndRequiresHolodeckMode(?string $mode): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        self::assertIsResource($socket, $error);
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        self::assertIsString($address);
        self::assertMatchesRegularExpression('/^127\.0\.0\.1:\d+$/D', $address);
        $output = tmpfile();
        self::assertIsResource($output);
        $previous = getenv('HOLODECK_INSTANCE');
        $mode === null ? putenv('HOLODECK_INSTANCE') : putenv('HOLODECK_INSTANCE=' . $mode);
        try {
            $server = proc_open(
                [
                    PHP_BINARY, '-S', $address, '-t', __DIR__ . '/../../html',
                    __DIR__ . '/../../holodeck/LoopbackRouter.php',
                ],
                [0 => ['pipe', 'r'], 1 => $output, 2 => $output],
                $pipes
            );
        } finally {
            $previous === false ? putenv('HOLODECK_INSTANCE') : putenv('HOLODECK_INSTANCE=' . $previous);
        }
        try {
            self::assertIsResource($server);
            fclose($pipes[0]);
            $ready = false;
            for ($attempt = 0; $attempt < 50; $attempt++) {
                $connection = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
                if ($connection !== false) {
                    fclose($connection);
                    $ready = true;
                    break;
                }
                if (!proc_get_status($server)['running']) {
                    break;
                }
                usleep(100000);
            }
            self::assertTrue($ready, 'The test server did not start.');
            $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]);
            foreach (['/healthz', '/includes/app.php', '/index.php?app=admin'] as $path) {
                $response = file_get_contents('http://' . $address . $path, false, $context);
                self::assertIsString($response);
                self::assertNotEmpty($http_response_header);
                if ($mode !== '1') {
                    self::assertStringContainsString(' 503 ', $http_response_header[0]);
                    self::assertSame("Holodeck mode required.\n", $response);
                } elseif ($path === '/healthz') {
                    self::assertStringContainsString(' 200 ', $http_response_header[0]);
                    self::assertSame("ok\n", $response);
                } elseif ($path === '/includes/app.php') {
                    self::assertStringContainsString(' 404 ', $http_response_header[0]);
                    self::assertSame("Not found.\n", $response);
                } else {
                    self::assertStringContainsString(' 403 ', $http_response_header[0]);
                    self::assertSame(
                        ['success' => false, 'error' => 'This request is not available in Holodeck.'],
                        json_decode($response, true, 512, JSON_THROW_ON_ERROR)
                    );
                }
            }
        } finally {
            if (is_resource($server)) {
                proc_terminate($server);
                proc_close($server);
            }
            fclose($output);
        }
    }

    public static function modes(): array
    {
        return [
            'isolated' => ['1'],
            'unset' => [null],
            'invalid' => ['invalid'],
        ];
    }
}
