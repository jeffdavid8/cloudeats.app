<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class PreviewReadiness
{
    public static function check(string $root, callable $docker): array
    {
        $checks = [];
        $add = static function (string $name, bool $passed, string $failure) use (&$checks): void {
            $checks[] = ['name' => $name, 'passed' => $passed, 'detail' => $passed ? 'OK' : $failure];
        };
        $add('PHP 8.2 or newer', PHP_VERSION_ID >= 80200, 'Use PHP 8.2 or newer for PHPUnit.');
        foreach (['dom', 'mbstring', 'xml', 'xmlwriter'] as $extension) {
            $add('PHP extension ' . $extension, extension_loaded($extension), 'Enable the ' . $extension . ' extension in the CLI PHP configuration.');
        }
        $add('PHP process execution', function_exists('proc_open'), 'Enable proc_open for CLI test execution.');
        foreach ([
            'vendor/bin/phpunit' => 'Install Composer development dependencies.',
            'vendor/autoload.php' => 'Install Composer development dependencies.',
            'vendor/phpunit/phpunit/src/Runner/Version.php' => 'Install Composer development dependencies, including PHPUnit.',
            'phpunit.xml' => 'Restore the PHPUnit configuration.',
            'tests/bootstrap.php' => 'Restore the test bootstrap.',
            'tests/Integration/HolodeckIsolationConfigTest.php' => 'Restore the Holodeck integration test.',
            'holodeck/compose.yaml' => 'Restore the Holodeck Compose configuration.',
            'holodeck/Application.Dockerfile' => 'Restore the Holodeck application probe Dockerfile.',
            'holodeck/Recorder.Dockerfile' => 'Restore the Holodeck recorder probe Dockerfile.',
        ] as $path => $failure) {
            $add($path, is_file($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path)), $failure);
        }
        if (!function_exists('proc_open')) {
            $add('Docker checks', false, 'Docker checks require proc_open.');
            return $checks;
        }
        [$composeStatus] = $docker(['compose', 'version']);
        $add('Docker Compose', $composeStatus === 0, 'Could not run Docker Compose; check the Docker CLI and Compose installation.');
        [$daemonStatus, $os] = $docker(['info', '--format', '{{.OSType}}']);
        $daemonReady = $daemonStatus === 0;
        $add('Docker daemon', $daemonReady, 'Start Docker and check access to the current Docker context.');
        if (!$daemonReady) {
            $add('Docker image checks', false, 'Cannot inspect local images until the Docker daemon is available.');
            return $checks;
        }
        $add('Linux containers', trim($os) === 'linux', 'Use a Docker context with Linux containers.');
        foreach (['mysql:8.0', 'php:8-cli'] as $image) {
            [$status] = $docker(['image', 'inspect', $image]);
            $add('Local image ' . $image, $status === 0, 'Could not inspect ' . $image . '; check the daemon and local image in the current Docker context.');
        }
        return $checks;
    }

    public static function docker(array $arguments): array
    {
        $output = tmpfile();
        $errors = tmpfile();
        if ($output === false || $errors === false) {
            if (is_resource($output)) {
                fclose($output);
            }
            if (is_resource($errors)) {
                fclose($errors);
            }
            throw new RuntimeException('Unable to allocate readiness check output.');
        }
        try {
            $process = @proc_open(['docker', ...$arguments], [
                0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
                1 => $output,
                2 => $errors,
            ], $pipes);
            if (!is_resource($process)) {
                return [1, ''];
            }
            $deadline = microtime(true) + 15;
            do {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    $exitCode = $status['exitcode'];
                    break;
                }
                if (microtime(true) >= $deadline || fstat($output)['size'] > 1048576 || fstat($errors)['size'] > 1048576) {
                    proc_terminate($process);
                    $exitCode = 1;
                    break;
                }
                usleep(100000);
            } while (true);
            proc_close($process);
            rewind($output);
            $text = stream_get_contents($output, 4096);
            if ($text === false) {
                throw new RuntimeException('Unable to read readiness check output.');
            }
            return [$exitCode, $text];
        } finally {
            fclose($output);
            fclose($errors);
        }
    }
}
