<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/DatabaseIsolationInspector.php';
require_once __DIR__ . '/../../holodeck/DockerDatabaseInspection.php';
require_once __DIR__ . '/../../holodeck/ApplicationProbeInspector.php';
require_once __DIR__ . '/../../holodeck/RecorderProbeInspector.php';
require_once __DIR__ . '/../../holodeck/ScenarioCatalog.php';
require_once __DIR__ . '/../../holodeck/PreviewCleanupVerifier.php';
require_once __DIR__ . '/../../holodeck/ResourceIntentInventory.php';

final class HolodeckIsolationConfigTest extends TestCase
{
    private function composeConfig(): array
    {
        $process = proc_open(
            ['docker', 'compose', '-f', __DIR__ . '/../../holodeck/compose.yaml', 'config', '--format', 'json'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            self::fail('Unable to start Docker Compose to validate the Holodeck configuration.');
        }
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        self::assertSame(0, $exitCode, $error);
        return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testComposeDefinesSeparateNetworklessDatabasesAndVolumes(): void
    {
        if (getenv('HOLODECK_TEST_DOCKER') !== '1') {
            self::markTestSkipped('Set HOLODECK_TEST_DOCKER=1 to validate the Docker Compose isolation configuration.');
        }
        $config = $this->composeConfig();

        self::assertEqualsCanonicalizing(['imitation-db', 'results-db'], array_keys($config['services']));
        self::assertEqualsCanonicalizing(
            ['imitation-data', 'imitation-socket', 'results-data', 'results-socket'],
            array_keys($config['volumes'])
        );
        foreach ($config['volumes'] as $volume) {
            self::assertEmpty($volume['external'] ?? false);
        }
        foreach (['imitation', 'results'] as $name) {
            $service = $config['services'][$name . '-db'];
            self::assertSame('none', $service['network_mode']);
            self::assertArrayNotHasKey('ports', $service);
            self::assertArrayNotHasKey('networks', $service);
            self::assertEmpty($service['privileged'] ?? false);
            self::assertArrayNotHasKey('devices', $service);
            self::assertCount(2, $service['volumes']);
            self::assertSame('holodeck_' . $name, $service['environment']['MYSQL_DATABASE']);
            self::assertSame('holodeck_' . $name, $service['environment']['MYSQL_USER']);
            self::assertArrayHasKey('healthcheck', $service);
            $mounts = [];
            foreach ($service['volumes'] as $volume) {
                self::assertSame('volume', $volume['type']);
                $mounts[$volume['target']] = $volume['source'];
            }
            self::assertSame($name . '-data', $mounts['/var/lib/mysql']);
            self::assertSame($name . '-socket', $mounts['/var/run/mysqld']);
        }
    }

    public function testRunningDatabasesHaveNoNetworkAndSeparateData(): void
    {
        if (getenv('HOLODECK_TEST_DOCKER') !== '1') {
            self::markTestSkipped('Set HOLODECK_TEST_DOCKER=1 to run disposable Docker isolation tests.');
        }

        $this->testComposeDefinesSeparateNetworklessDatabasesAndVolumes();
        $project = 'holodeck-test-' . bin2hex(random_bytes(8));
        $command = ['docker', 'compose', '--project-name', $project, '-f', __DIR__ . '/../../holodeck/compose.yaml'];
        $this->previewProgress('Disposable project: ' . $project . ' (current Docker context).');
        $testFailure = null;
        try {
            $this->previewProgress('Starting isolated databases; this can take several minutes.');
            $this->runCommand([...$command, 'up', '--detach', '--wait', '--wait-timeout', '150']);
            $this->previewProgress('Inspecting database isolation and negative controls.');
            $containers = [];
            $volumes = [];
            foreach (['imitation', 'results'] as $name) {
                $id = trim($this->runCommand([...$command, 'ps', '--quiet', $name . '-db']));
                self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $id);
                $inspect = json_decode($this->runCommand(['docker', 'inspect', $id]), true, 512, JSON_THROW_ON_ERROR);
                $containers[$name] = $inspect[0];
                // Docker's full JSON omits nil Sysctls; the collector's explicit field renders null.
                if (!array_key_exists('Sysctls', $containers[$name]['HostConfig'])) {
                    $containers[$name]['HostConfig']['Sysctls'] = null;
                }
                foreach (['data', 'socket'] as $kind) {
                    $volumeName = $project . '_' . $name . '-' . $kind;
                    $inspectVolume = json_decode($this->runCommand(['docker', 'volume', 'inspect', $volumeName]), true, 512, JSON_THROW_ON_ERROR);
                    $volumes[$volumeName] = $inspectVolume[0];
                }
                $network = trim($this->runCommand(['docker', 'inspect', '--format', '{{.HostConfig.NetworkMode}}', $id]));
                self::assertSame('none', $network);
                $bindings = json_decode(trim($this->runCommand(['docker', 'inspect', '--format', '{{json .HostConfig.PortBindings}}', $id])), true, 512, JSON_THROW_ON_ERROR);
                self::assertEmpty($bindings);
                $route = trim($this->runCommand(['docker', 'exec', $id, 'sh', '-c', 'wc -l < /proc/net/route']));
                self::assertSame('1', $route, 'The isolated database must have no IP routes.');
                $database = trim($this->runCommand([
                    'docker', 'exec', $id, 'sh', '-c',
                    'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=socket -u "$MYSQL_USER" -N -e "SELECT DATABASE()" "$MYSQL_DATABASE"',
                ]));
                self::assertSame('holodeck_' . $name, $database);
                $other = $name === 'imitation' ? 'results' : 'imitation';
                $visible = trim($this->runCommand([
                    'docker', 'exec', $id, 'sh', '-c',
                    'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=socket -u "$MYSQL_USER" -N -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = \'holodeck_' . $other . '\'" "$MYSQL_DATABASE"',
                ]));
                self::assertSame('0', $visible, 'The other database must not be visible to this account.');
            }
            DatabaseIsolationInspector::verify($project, $containers, $volumes);
            DockerDatabaseInspection::verify($project);
            $this->verifyResourceIntentInventory($project);
            foreach ([
                ['pid', '--pid=container:' . $containers['imitation']['Id'], 'PidMode'],
                ['ipc', '--ipc=shareable', 'IpcMode'],
            ] as [$name, $option, $field]) {
                $candidate = $project . '-namespace-' . $name;
                $this->runCommand([
                    'docker', 'create', '--name', $candidate, '--network', 'none',
                    $option, 'php:8-cli', 'true',
                ]);
                try {
                    $inspect = json_decode(
                        $this->runCommand(['docker', 'inspect', $candidate]),
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    );
                    $unsafe = $containers;
                    $unsafe['imitation']['HostConfig'][$field] = $inspect[0]['HostConfig'][$field];
                    try {
                        DatabaseIsolationInspector::verify($project, $unsafe, $volumes);
                        self::fail('A shared Docker ' . $name . ' namespace must not pass inspection.');
                    } catch (RuntimeException $exception) {
                        self::assertStringContainsString('not isolated or healthy', $exception->getMessage());
                    }
                } finally {
                    $this->runCommand(['docker', 'rm', $candidate]);
                }
            }
            try {
                DockerDatabaseInspection::verify('holodeck-missing-' . bin2hex(random_bytes(8)));
                self::fail('A missing database container must not pass inspection.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Expected exactly one Holodeck imitation database container.', $exception->getMessage());
            }
            $duplicate = $project . '-duplicate';
            $this->runCommand([
                'docker', 'create', '--name', $duplicate, '--network', 'none',
                '--label', 'com.docker.compose.project=' . $project,
                '--label', 'com.docker.compose.service=imitation-db', 'php:8-cli', 'true',
            ]);
            try {
                DockerDatabaseInspection::verify($project);
                self::fail('Duplicate database containers must not pass inspection.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Expected exactly one Holodeck imitation database container.', $exception->getMessage());
            } finally {
                $this->runCommand(['docker', 'rm', $duplicate]);
            }
            foreach (['imitation', 'results'] as $name) {
                foreach (['data', 'socket'] as $kind) {
                    $consumer = $project . '-' . $name . '-' . $kind . '-unexpected-consumer';
                    $mount = 'type=volume,source=' . $project . '_' . $name . '-' . $kind . ',target=/unexpected';
                    if ($name === 'imitation') {
                        $mount .= ',readonly';
                    }
                    $this->runCommand([
                        'docker', 'create', '--name', $consumer, '--network', 'none',
                        '--label', 'com.docker.compose.project=' . $project,
                        '--label', 'com.docker.compose.service=pretend-worker',
                        '--mount', $mount,
                        'php:8-cli', 'sleep', '240',
                    ]);
                    try {
                        foreach (['created', 'running', 'stopped'] as $state) {
                            if ($state === 'running') {
                                $this->runCommand(['docker', 'start', $consumer]);
                            } elseif ($state === 'stopped') {
                                $this->runCommand(['docker', 'stop', '--time', '0', $consumer]);
                            }
                            try {
                                DockerDatabaseInspection::verify($project);
                                self::fail("A {$state} unexpected {$name} {$kind} volume consumer must not pass inspection.");
                            } catch (RuntimeException $exception) {
                                self::assertStringContainsString(
                                    "Holodeck {$name} database {$kind} volume has unexpected or missing container consumers.",
                                    $exception->getMessage()
                                );
                            }
                        }
                    } finally {
                        $this->runCommand(['docker', 'rm', '--force', $consumer]);
                    }
                    DockerDatabaseInspection::verify($project);
                }
            }
            $this->previewProgress('Preparing synthetic application and results probes.');
            $this->verifyApplicationConnection($project);
            DockerDatabaseInspection::verify($project);
            $resultsId = trim($this->runCommand([...$command, 'ps', '--quiet', 'results-db']));
            $tableNames = trim($this->runCommand([
                'docker', 'exec', $resultsId, 'sh', '-c',
                'MYSQL_PWD="$MYSQL_PASSWORD" mysql --protocol=socket -u "$MYSQL_USER" -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name" "$MYSQL_DATABASE"',
            ]));
            self::assertSame(
                "holodeck_container_receipts\nholodeck_events\nholodeck_resource_intents\nholodeck_runs\nholodeck_stop_requests\nmb_schema_migrations",
                str_replace("\r\n", "\n", $tableNames),
                'Results initialization must create only the results tables and migration history.'
            );
            $this->runCommand(['docker', 'stop', $resultsId]);
            try {
                DockerDatabaseInspection::verify($project);
                self::fail('A stopped results database must not pass inspection.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('results database container is not isolated or healthy', $exception->getMessage());
            }
            try {
                PreviewCleanupVerifier::verify($project, fn(array $args): string => $this->runCommand($args));
                self::fail('Live preview containers must not pass cleanup verification.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('cleanup left a', $exception->getMessage());
            }
        } catch (Throwable $exception) {
            $testFailure = $exception;
            throw $exception;
        } finally {
            $this->previewProgress('Removing project-scoped database containers and volumes.');
            try {
                $this->runCommand([...$command, 'down', '--volumes']);
                $this->previewProgress('Project-scoped database cleanup command completed.');
                PreviewCleanupVerifier::verify($project, fn(array $args): string => $this->runCommand($args));
                $this->previewProgress('Verified no project-named containers, volumes, or probe image tags remain.');
            } catch (Throwable $exception) {
                $this->previewProgress('Cleanup or verification failed; inspect the reported project in the same Docker context.');
                if ($testFailure === null) {
                    throw $exception;
                }
                fwrite(STDERR, 'Holodeck cleanup or verification also failed: ' . $exception->getMessage() . "\n");
            }
        }
    }

    private function verifyResourceIntentInventory(string $project): void
    {
        $run = bin2hex(random_bytes(16));
        $name = 'holodeck-' . $run . '-application';
        $volume = 'holodeck-' . $run . '-database-data';
        $intents = [
            ['slot' => 'application', 'resource_name' => $name],
            ['slot' => 'database-data', 'resource_name' => $volume],
        ];
        $observe = fn (): array => ResourceIntentInventory::observe(
            $run, $intents, fn (array $args): string => $this->runCommand($args)
        );
        self::assertSame([
            ['slot' => 'application', 'name' => $name, 'observation' => 'not_found'],
            ['slot' => 'database-data', 'name' => $volume, 'observation' => 'not_found'],
        ], $observe());
        $id = trim($this->runCommand([
            'docker', 'create', '--name', $name, '--network', 'none',
            '--label', 'com.docker.compose.project=' . $project,
            '--label', 'org.cloudeats.holodeck.run=' . $run,
            '--label', 'org.cloudeats.holodeck.slot=application',
            'php:8-cli', 'true',
        ]));
        if (!preg_match('/^[a-f0-9]{64}$/D', $id)) {
            throw new RuntimeException('Unexpected resource inventory test container identity.');
        }
        $receipt = ['slot' => 'application', 'resource_name' => $name, 'container_id' => $id];
        $observeReceipt = fn (): array => ResourceIntentInventory::observeWithReceipts(
            $run, $intents, [$receipt], fn (array $args): string => $this->runCommand($args)
        );
        try {
            self::assertSame([
                ['slot' => 'application', 'name' => $name, 'observation' => 'present',
                    'labels_match' => true, 'container_id' => $id, 'state' => 'created'],
                ['slot' => 'database-data', 'name' => $volume, 'observation' => 'not_found'],
            ], $observe());
            $matched = $observeReceipt();
            self::assertTrue($matched[0]['receipt']['name_matches_intent']);
            self::assertTrue($matched[0]['receipt']['matches_name_observation']);
            self::assertTrue($matched[0]['receipt']['labels_match']);
            $this->runCommand(['docker', 'rename', $id, $project . '-inventory-renamed']);
            $renamed = $observeReceipt();
            self::assertSame('not_found', $renamed[0]['observation']);
            self::assertSame('present', $renamed[0]['receipt']['observation']);
            self::assertFalse($renamed[0]['receipt']['name_matches_intent']);
            self::assertFalse($renamed[0]['receipt']['matches_name_observation']);
            self::assertTrue($renamed[0]['receipt']['labels_match']);
        } finally {
            $this->runCommand(['docker', 'rm', $id]);
        }
        self::assertSame('not_found', $observe()[0]['observation']);
        self::assertSame('not_found', $observeReceipt()[0]['receipt']['observation']);
    }

    public function testDockerInspectionFailsWhenDaemonIsUnavailable(): void
    {
        if (getenv('HOLODECK_TEST_DOCKER') !== '1') {
            self::markTestSkipped('Set HOLODECK_TEST_DOCKER=1 to run disposable Docker isolation tests.');
        }
        $host = getenv('DOCKER_HOST');
        $context = getenv('DOCKER_CONTEXT');
        putenv('DOCKER_HOST=tcp://127.0.0.1:1');
        putenv('DOCKER_CONTEXT');
        try {
            DockerDatabaseInspection::verify('holodeck-test-unavailable');
            self::fail('An unavailable Docker daemon must not pass inspection.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('Docker inspection failed', $exception->getMessage());
        } finally {
            $host === false ? putenv('DOCKER_HOST') : putenv('DOCKER_HOST=' . $host);
            $context === false ? putenv('DOCKER_CONTEXT') : putenv('DOCKER_CONTEXT=' . $context);
        }
    }

    public function testPreviewReportsStartupAndCleanupFailuresWhenDockerIsUnavailable(): void
    {
        if (getenv('HOLODECK_TEST_DOCKER') !== '1') {
            self::markTestSkipped('Set HOLODECK_TEST_DOCKER=1 to test preview diagnostics.');
        }
        $environment = getenv();
        self::assertIsArray($environment);
        $environment['DOCKER_HOST'] = 'tcp://127.0.0.1:1';
        unset($environment['DOCKER_CONTEXT']);
        $output = tmpfile();
        $error = tmpfile();
        if ($output === false || $error === false) {
            if (is_resource($output)) {
                fclose($output);
            }
            if (is_resource($error)) {
                fclose($error);
            }
            throw new RuntimeException('Unable to allocate preview diagnostic output.');
        }
        try {
            $process = proc_open(
                [PHP_BINARY, __DIR__ . '/../../cmd/holodeck.php', '--run-preview'],
                [1 => $output, 2 => $error],
                $pipes,
                null,
                $environment
            );
            if (!is_resource($process)) {
                throw new RuntimeException('Unable to start the preview diagnostic test.');
            }
            $status = proc_close($process);
            rewind($output);
            rewind($error);
            $stdout = stream_get_contents($output);
            $stderr = stream_get_contents($error);
            self::assertIsString($stdout);
            self::assertIsString($stderr);
            self::assertNotSame(0, $status);
            self::assertMatchesRegularExpression('/Disposable project: holodeck-test-[a-f0-9]{16}/', $stderr);
            self::assertStringContainsString('Starting isolated databases', $stderr);
            self::assertStringContainsString('Cleanup or verification failed', $stderr);
            self::assertStringContainsString('Holodeck cleanup or verification also failed:', $stderr);
            self::assertStringContainsString('Holodeck isolation test command failed:', $stdout);
            self::assertStringNotContainsString('Holodeck test completed.', $stdout);
        } finally {
            fclose($output);
            fclose($error);
        }
    }

    private function verifyApplicationConnection(string $project): void
    {
        $container = $project . '-probe';
        $application = $project . '-application-probe';
        $recorder = $project . '-results-probe';
        $image = $project . '-application-image';
        $recorderImage = $project . '-recorder-image';
        $root = realpath(__DIR__ . '/../..');
        if ($root === false) {
            throw new RuntimeException('Unable to locate the application source.');
        }
        $files = [
            'html/index.php',
            'html/includes/app.php',
            'html/includes/mb.bootstrap.php',
            'html/includes/util.php',
            'html/includes/database.php',
            'html/includes/SecurityHeaders.php',
            'html/includes/AuthManager.php',
            'html/includes/EventLogger.php',
            'html/includes/MaintenanceMode.php',
            'html/includes/Services/AnalyticsService.php',
            'html/includes/Services/AnalyticsStorage.php',
            'html/includes/OAuthHandler.php',
            'html/includes/User.php',
            'html/includes/classes/HolodeckDatabase.class.php',
            'html/includes/classes/HolodeckRequestPolicy.class.php',
            'html/includes/classes/HolodeckSocket.class.php',
            'html/includes/classes/HolodeckStorage.class.php',
            'html/includes/classes/DatabaseMigrationRunner.class.php',
            'html/includes/models/storage.model.php',
            'html/includes/storage/FileStorageManager.php',
            'html/includes/storage/StorageProviderInterface.php',
            'html/includes/storage/LocalStorageProvider.php',
            'html/includes/storage/GoogleCloudStorageProvider.php',
            'html/apps/admin/includes/UserManager.php',
            'html/apps/admin/migrations',
            'html/apps/stitch/migrations',
            'html/apps/neighborhub/migrations',
            'html/apps/neighborhub/neighborhub.app.php',
            'html/apps/neighborhub/neighborhub.api.php',
            'html/apps/neighborhub/includes/classes/WalkInCheckout.class.php',
            'html/apps/neighborhub/includes/classes/WalkInPricing.class.php',
            'html/apps/neighborhub/includes/classes/assetmanager.class.php',
            'html/apps/neighborhub/includes/classes/HubSignalingEngine.class.php',
            'html/apps/neighborhub/includes/classes/NeighborhubReporting.class.php',
            'html/apps/neighborhub/includes/models/menu.model.php',
            'html/apps/neighborhub/includes/models/merchant.model.php',
            'html/apps/neighborhub/includes/models/order.model.php',
            'html/apps/neighborhub/includes/models/courier.model.php',
            'html/apps/neighborhub/includes/models/customer.model.php',
            'html/apps/neighborhub/includes/models/notification.model.php',
            'html/apps/neighborhub/actions/order/create.order.action.php',
            'html/apps/neighborhub/views/components/cards/pending_order_card.php',
            'html/apps/neighborhub/views/components/cards/confirmed_order_card.php',
            'html/apps/neighborhub/views/components/cards/ready_order_card.php',
            'html/apps/vault/vault.app.php',
            'html/apps/vault/includes/models/vault.model.php',
            'holodeck/ImitationSchema.php',
            'holodeck/ImitationDatabase.php',
            'holodeck/ResultsSchema.php',
            'holodeck/ResultsDatabase.php',
            'holodeck/ResultsIdentity.php',
            'holodeck/RunStore.php',
            'holodeck/WorkerContracts.php',
            'holodeck/ScenarioCatalog.php',
            'holodeck/DatabaseIsolationInspector.php',
            'holodeck/DatabaseGrantInspector.php',
            'holodeck/DatabaseObjectInspector.php',
            'holodeck/LoopbackRouter.php',
            'holodeck/migrations',
            'holodeck/WalkInFixture.php',
            'holodeck/fixtures/walk-in-cash.json',
            'tests/fixtures/holodeck-connection-probe.php',
            'tests/fixtures/holodeck-application-probe.php',
            'tests/fixtures/holodeck-checkout-probe.php',
            'tests/fixtures/holodeck-http-checkout-probe.php',
            'tests/fixtures/holodeck-delivery-model-probe.php',
            'tests/fixtures/holodeck-delivery-api-worker.php',
            'tests/fixtures/holodeck-delivery-checkout-worker.php',
            'tests/fixtures/holodeck-vault-canary.php',
            'tests/fixtures/holodeck-stripe-canary.php',
            'tests/fixtures/holodeck-schema-probe.php',
            'tests/fixtures/holodeck-grants-probe.php',
            'tests/fixtures/holodeck-recorder-provision-probe.php',
            'tests/fixtures/holodeck-objects-probe.php',
            'tests/fixtures/holodeck-results-schema-probe.php',
            'tests/fixtures/holodeck-run-store-probe.php',
            'tests/fixtures/holodeck-run-read-probe.php',
            'tests/fixtures/holodeck-event-worker.php',
            'tests/fixtures/holodeck-results-connection-probe.php',
            'vendor',
        ];
        $mounts = [];
        foreach ($files as $file) {
            $source = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file));
            if ($source === false) {
                throw new RuntimeException('A required Holodeck probe file is missing: ' . $file);
            }
            $mounts[] = '--mount';
            $mounts[] = 'type=bind,source=' . $source . ',target=/probe/' . $file . ',readonly';
        }
        foreach (['simulation.invalid', 'mediabrain.app.local'] as $host) {
            $error = $this->runFailedCommand([
                'docker', 'run', '--rm', '--network', 'none', ...$mounts,
                '-e', 'HOLODECK_INSTANCE=1', '-e', 'DB_HOST=not-the-isolated-database',
                'php:8-cli', 'php', '/probe/tests/fixtures/holodeck-connection-probe.php', $host,
            ]);
            self::assertStringContainsString('Holodeck imitation database socket is unavailable.', $error);
        }
        $error = $this->runFailedCommand([
            'docker', 'run', '--rm', '--network', 'none', ...$mounts,
            '-e', 'HOLODECK_INSTANCE=1', 'php:8-cli', 'sh', '-c',
            'mkdir -p /var/run/holodeck-imitation; touch /var/run/holodeck-imitation/mysqld.sock; php /probe/tests/fixtures/holodeck-connection-probe.php simulation.invalid',
        ]);
        self::assertStringContainsString('Holodeck imitation database path is not a Unix socket.', $error);
        $error = $this->runFailedCommand([
            'docker', 'run', '--rm', '--network', 'none', ...$mounts,
            '-e', 'HOLODECK_INSTANCE=1', 'php:8-cli', 'sh', '-c',
            'mkdir -p /var/run/holodeck-imitation; ln -s /missing /var/run/holodeck-imitation/mysqld.sock; php /probe/tests/fixtures/holodeck-connection-probe.php simulation.invalid',
        ]);
        self::assertStringContainsString('Holodeck imitation database socket must not be a symbolic link.', $error);
        $error = $this->runFailedCommand([
            'docker', 'run', '--rm', '--network', 'none', ...$mounts,
            '-e', 'DB_HOST=not-the-isolated-database', 'php:8-cli',
            'php', '/probe/tests/fixtures/holodeck-results-connection-probe.php',
        ]);
        self::assertStringContainsString('Holodeck results database socket is unavailable.', $error);
        $error = $this->runFailedCommand([
            'docker', 'run', '--rm', '--network', 'none', ...$mounts,
            'php:8-cli', 'sh', '-c',
            'mkdir -p /var/run/holodeck-results; touch /var/run/holodeck-results/mysqld.sock; php /probe/tests/fixtures/holodeck-results-connection-probe.php',
        ]);
        self::assertStringContainsString('Holodeck results database path is not a Unix socket.', $error);
        $error = $this->runFailedCommand([
            'docker', 'run', '--rm', '--network', 'none', ...$mounts,
            'php:8-cli', 'sh', '-c',
            'mkdir -p /var/run/holodeck-results; ln -s /missing /var/run/holodeck-results/mysqld.sock; php /probe/tests/fixtures/holodeck-results-connection-probe.php',
        ]);
        self::assertStringContainsString('Holodeck results database socket must not be a symbolic link.', $error);
        $error = $this->runFailedCommand([
            'docker', 'run', '--rm', '--network', 'none',
            '--mount', 'type=volume,source=' . $project . '_results-socket,target=/test-socket,readonly',
            ...$mounts, 'php:8-cli', 'sh', '-c',
            'mkdir -p /var/run/holodeck-results; ln -s /test-socket/mysqld.sock /var/run/holodeck-results/mysqld.sock; php /probe/tests/fixtures/holodeck-results-connection-probe.php',
        ]);
        self::assertStringContainsString('Holodeck results database socket must not be a symbolic link.', $error);
        $error = $this->runFailedCommand([
            'docker', 'run', '--rm', '--network', 'none',
            '--mount', 'type=volume,source=' . $project . '_imitation-socket,target=/var/run/holodeck-results,readonly',
            ...$mounts, 'php:8-cli', 'sh', '-c',
            'docker-php-ext-install pdo_mysql >/dev/null && php /probe/tests/fixtures/holodeck-results-connection-probe.php',
        ]);
        self::assertStringContainsString('PDOException', $error);
        self::assertStringContainsString('Access denied', $error);
        $command = [
            'docker', 'run', '--detach', '--name', $container, '--network', 'none',
            '--mount', 'type=volume,source=' . $project . '_imitation-socket,target=/run/holodeck-imitation,readonly',
            '--mount', 'type=volume,source=' . $project . '_results-socket,target=/var/run/holodeck-results,readonly',
            '--tmpfs', '/run/holodeck/storage',
            ...$mounts,
        ];
        array_push($command, 'php:8-cli', 'sleep', '600');
        $started = false;
        $applicationStarted = false;
        $recorderStarted = false;
        try {
            $this->runCommand($command);
            $started = true;
            $this->runCommand(['docker', 'exec', $container, 'sh', '-c', 'docker-php-ext-install pdo_mysql >/dev/null']);
            foreach (['simulation.invalid', 'mediabrain.app.local', 'localhost:8080'] as $host) {
                $output = $this->runCommand([
                    'docker', 'exec', '-e', 'HOLODECK_INSTANCE=1',
                    '-e', 'DB_HOST=not-the-isolated-database', '-e', 'DB_NAME=not_the_isolated_database',
                    $container, 'php', '/probe/tests/fixtures/holodeck-connection-probe.php', $host,
                ]);
                self::assertSame("DATABASE=holodeck_imitation\n", $output);
            }
            $error = $this->runFailedCommand([
                'docker', 'exec', '-e', 'HOLODECK_INSTANCE=invalid', $container,
                'php', '/probe/tests/fixtures/holodeck-connection-probe.php', 'mediabrain.app.local',
            ]);
            self::assertStringContainsString('Invalid Holodeck instance configuration.', $error);
            $this->runCommand(['docker', 'exec', $container, 'sh', '-c', 'test "$(wc -l < /proc/net/route)" = 1']);
            $output = $this->runCommand([
                'docker', 'exec', $container, 'php', '/probe/tests/fixtures/holodeck-grants-probe.php',
            ]);
            self::assertSame("database grants verified\n", $output);
            $output = $this->runCommand([
                'docker', 'exec', '-e', 'HOLODECK_INSTANCE=1', $container,
                'php', '/probe/tests/fixtures/holodeck-schema-probe.php',
            ]);
            self::assertMatchesRegularExpression('/admin: [1-9][0-9]* migration\\(s\\)/', $output);
            self::assertMatchesRegularExpression('/stitch: [1-9][0-9]* migration\\(s\\)/', $output);
            self::assertMatchesRegularExpression('/neighborhub: [1-9][0-9]* migration\\(s\\)/', $output);
            self::assertStringContainsString("schema verified\n", $output);
            self::assertStringContainsString("fixture verified\n", $output);
            $this->previewProgress('Building and checking the isolated application probe.');
            $this->runCommand([
                'docker', 'build', '--network', 'none', '--pull=false', '--tag', $image,
                '--file', $root . DIRECTORY_SEPARATOR . 'holodeck' . DIRECTORY_SEPARATOR . 'Application.Dockerfile',
                $root,
            ]);
            self::assertSame(
                '65534:65534',
                trim($this->runCommand(['docker', 'image', 'inspect', '--format', '{{.Config.User}}', $image]))
            );
            $imageId = trim($this->runCommand(['docker', 'image', 'inspect', '--format', '{{.Id}}', $image]));
            $this->runCommand([
                'docker', 'run', '--rm', '--network', 'none', '--read-only', $image, 'sh', '-c',
                'test ! -e /probe/html/json && test ! -e /probe/storage && test ! -e /probe/.env'
                . ' && test ! -e /probe/config && test ! -e /probe/vendor && test ! -e /probe/tests'
                . ' && test ! -e /probe/holodeck/ResultsDatabase.php && test ! -e /probe/html/apps/admin/migrations'
                . ' && test "$(id -u)" = 65534 && test "$(id -g)" = 65534'
                . ' && php -r \'exit(extension_loaded("pdo_mysql") ? 0 : 1);\'',
            ]);
            $applicationMounts = [];
            $applicationSources = [];
            $applicationFiles = [
                'holodeck/ResultsDatabase.php',
                'holodeck/ResultsIdentity.php',
                'tests/fixtures/holodeck-results-connection-probe.php',
                'tests/fixtures/holodeck-application-probe.php',
                'tests/fixtures/holodeck-checkout-probe.php',
                'tests/fixtures/holodeck-http-checkout-probe.php',
                'tests/fixtures/holodeck-delivery-model-probe.php',
                'tests/fixtures/holodeck-delivery-api-worker.php',
                'tests/fixtures/holodeck-delivery-checkout-worker.php',
                'tests/fixtures/holodeck-vault-canary.php',
                'tests/fixtures/holodeck-stripe-canary.php',
                'vendor',
            ];
            foreach ($applicationFiles as $file) {
                $source = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file));
                if ($source === false) {
                    throw new RuntimeException('A required Holodeck application probe file is missing: ' . $file);
                }
                $applicationSources['/probe/' . $file] = $source;
                array_push($applicationMounts, '--mount', 'type=bind,source=' . $source . ',target=/probe/' . $file . ',readonly');
            }
            $applicationId = trim($this->runCommand([
                'docker', 'run', '--detach', '--name', $application, '--network', 'none', '--read-only',
                '--user', '65534:65534', '--cap-drop', 'ALL', '--security-opt', 'no-new-privileges',
                '--pids-limit', '128', '--memory', '256m', '--memory-swap', '256m',
                '--mount', 'type=volume,source=' . $project . '_imitation-socket,target=/run/holodeck-imitation,readonly',
                '--tmpfs', '/run/holodeck/storage:uid=65534,gid=65534,mode=0700,size=64m',
                '--tmpfs', '/tmp:mode=1777,size=16m',
                ...$applicationMounts, $image, 'sleep', '600',
            ]));
            $applicationStarted = true;
            $appInspect = json_decode(
                $this->runCommand(['docker', 'inspect', $application]),
                true,
                512,
                JSON_THROW_ON_ERROR
            )[0];
            if (!array_key_exists('Sysctls', $appInspect['HostConfig'])) {
                $appInspect['HostConfig']['Sysctls'] = null;
            }
            ApplicationProbeInspector::verify($project, $applicationId, $imageId, $appInspect, $applicationSources);
            self::assertSame($applicationId, $appInspect['Id']);
            self::assertTrue($appInspect['State']['Running']);
            self::assertSame('none', $appInspect['HostConfig']['NetworkMode']);
            self::assertTrue($appInspect['HostConfig']['ReadonlyRootfs']);
            self::assertSame($image, $appInspect['Config']['Image']);
            self::assertSame('65534:65534', $appInspect['Config']['User']);
            self::assertFalse($appInspect['HostConfig']['Privileged']);
            self::assertSame(['ALL'], $appInspect['HostConfig']['CapDrop']);
            self::assertEmpty($appInspect['HostConfig']['CapAdd']);
            self::assertContains('no-new-privileges', $appInspect['HostConfig']['SecurityOpt']);
            self::assertSame(128, $appInspect['HostConfig']['PidsLimit']);
            self::assertSame(268435456, $appInspect['HostConfig']['Memory']);
            self::assertSame(268435456, $appInspect['HostConfig']['MemorySwap']);
            $appVolumes = array_values(array_filter(
                $appInspect['Mounts'],
                static fn(array $mount): bool => $mount['Type'] === 'volume'
            ));
            self::assertCount(1, $appVolumes);
            self::assertSame($project . '_imitation-socket', $appVolumes[0]['Name']);
            self::assertSame('/run/holodeck-imitation', $appVolumes[0]['Destination']);
            self::assertFalse($appVolumes[0]['RW']);
            $binds = array_values(array_filter(
                $appInspect['Mounts'],
                static fn(array $mount): bool => $mount['Type'] === 'bind'
            ));
            self::assertCount(count($applicationFiles), $binds);
            self::assertEqualsCanonicalizing(
                array_map(static fn(string $file): string => '/probe/' . $file, $applicationFiles),
                array_column($binds, 'Destination')
            );
            foreach ($binds as $bind) {
                self::assertFalse($bind['RW']);
            }
            $this->runCommand([
                'docker', 'exec', $application, 'sh', '-c',
                'test "$(id -u)" = 65534 && test "$(id -g)" = 65534'
                . ' && grep -Eq "^CapEff:[[:space:]]*0+$" /proc/self/status'
                . ' && grep -Eq "^NoNewPrivs:[[:space:]]*1$" /proc/self/status'
                . ' && test -w /run/holodeck/storage && test -w /tmp && test ! -w /probe/html',
            ]);
            $filesystemSizes = $this->runCommand([
                'docker', 'exec', $application, 'df', '-kP', '/run/holodeck/storage', '/tmp',
            ]);
            self::assertMatchesRegularExpression('/^tmpfs\s+65536\s+\d+\s+\d+\s+\d+%\s+\/run\/holodeck\/storage$/m', $filesystemSizes);
            self::assertMatchesRegularExpression('/^tmpfs\s+16384\s+\d+\s+\d+\s+\d+%\s+\/tmp$/m', $filesystemSizes);
            $this->runCommand([
                'docker', 'exec', $application, 'sh', '-c',
                'if test -f /sys/fs/cgroup/memory.max; then '
                . 'test "$(cat /sys/fs/cgroup/memory.max)" = 268435456'
                . ' && test "$(cat /sys/fs/cgroup/memory.swap.max)" = 0; '
                . 'else test "$(cat /sys/fs/cgroup/memory/memory.limit_in_bytes)" = 268435456'
                . ' && test "$(cat /sys/fs/cgroup/memory/memory.memsw.limit_in_bytes)" = 268435456; fi',
            ]);
            $this->runCommand(['docker', 'exec', $application, 'sh', '-c', 'test "$(wc -l < /proc/net/route)" = 1']);
            $error = $this->runFailedCommand([
                'docker', 'exec', '-e', 'HOLODECK_INSTANCE=1', $application,
                'php', '/probe/tests/fixtures/holodeck-results-connection-probe.php',
            ]);
            self::assertStringContainsString('Holodeck results database socket is unavailable.', $error);
            $output = $this->runCommand([
                'docker', 'exec', '-e', 'HOLODECK_INSTANCE=1', '-e', 'DB_HOST=not-the-isolated-database',
                $application, 'php', '/probe/tests/fixtures/holodeck-application-probe.php',
            ]);
            self::assertSame("application bootstrap verified\n", $output);
            $this->previewProgress('Testing walk-in checkout, delivery workflows, and payment canaries.');
            $output = $this->runCommand([
                'docker', 'exec', '-e', 'HOLODECK_INSTANCE=1', $application,
                'php', '/probe/tests/fixtures/holodeck-checkout-probe.php',
            ]);
            self::assertSame("synthetic checkout verified\n", $output);
            $output = $this->runCommand([
                'docker', 'exec', '-e', 'HOLODECK_INSTANCE=1', '-e', 'MAINTENANCE_MODE=0',
                '-e', 'HOLODECK_TEST_TRACE=1',
                $application, 'php', '/probe/tests/fixtures/holodeck-http-checkout-probe.php',
            ]);
            $definition = ScenarioCatalog::get('walk-in-cash', '1', 'walk-in-cash-v1', []);
            $expectedTrace = implode('', array_map(
                static fn(array $step): string => 'checkpoint:' . $step['id'] . "\n",
                $definition['steps']
            ));
            self::assertSame($expectedTrace . "HTTP checkout and kitchen verified\n", $output);
            $successTrace = $output;
            [$failureCode, $failureOutput, $failureError] = $this->executeCommand([
                'docker', 'exec', '-e', 'HOLODECK_INSTANCE=1', '-e', 'MAINTENANCE_MODE=0',
                '-e', 'HOLODECK_TEST_TRACE=1', '-e', 'HOLODECK_TEST_FAIL_READY_ASSERTION=1',
                $application, 'php', '/probe/tests/fixtures/holodeck-http-checkout-probe.php',
            ]);
            self::assertNotSame(0, $failureCode);
            self::assertSame(
                "checkpoint:quote\ncheckpoint:confirm\ncheckpoint:accept\nfailure-control:order-still-ready\n",
                $failureOutput
            );
            self::assertStringContainsString('Synthetic order state or identity check failed.', $failureError);
            [$teardownCode, $teardownOutput, $teardownError] = $this->executeCommand([
                'docker', 'exec', '-e', 'HOLODECK_INSTANCE=1', '-e', 'MAINTENANCE_MODE=0',
                '-e', 'HOLODECK_TEST_TRACE=1', '-e', 'HOLODECK_TEST_FAIL_TEARDOWN=1',
                $application, 'php', '/probe/tests/fixtures/holodeck-http-checkout-probe.php',
            ]);
            self::assertNotSame(0, $teardownCode);
            self::assertSame($expectedTrace, $teardownOutput);
            self::assertStringContainsString('Injected loopback teardown failure.', $teardownError);
            self::assertStringNotContainsString('HTTP checkout and kitchen verified', $teardownOutput);
            $output = $this->runCommand([
                'docker', 'exec', '-e', 'HOLODECK_INSTANCE=1', '-e', 'MAINTENANCE_MODE=0',
                '-e', 'HOLODECK_TEST_VAULT_CANARY=1',
                $application, 'php', '/probe/tests/fixtures/holodeck-http-checkout-probe.php',
            ]);
            self::assertSame("HTTP Vault canary verified\n", $output);
            $output = $this->runCommand([
                'docker', 'exec', '-e', 'HOLODECK_INSTANCE=1', '-e', 'MAINTENANCE_MODE=0',
                '-e', 'HOLODECK_TEST_STRIPE_CANARY=1',
                $application, 'php', '/probe/tests/fixtures/holodeck-http-checkout-probe.php',
            ]);
            self::assertSame("HTTP Stripe canary verified\n", $output);
            $output = $this->runCommand([
                'docker', 'exec', '-e', 'HOLODECK_INSTANCE=1', $application,
                'php', '-d', 'short_open_tag=1', '/probe/tests/fixtures/holodeck-delivery-model-probe.php',
            ]);
            self::assertSame("synthetic delivery model and API lifecycle verified\n", $output);
            $this->previewProgress('Checking results schema, recorder isolation, and lifecycle controls.');
            $output = $this->runCommand([
                'docker', 'exec', '-e', 'DB_HOST=not-the-isolated-database',
                '-e', 'DB_NAME=not_the_isolated_database', $container,
                'php', '/probe/tests/fixtures/holodeck-results-connection-probe.php',
            ]);
            self::assertStringContainsString("DATABASE=holodeck_results\n", $output);
            self::assertMatchesRegularExpression('/ACCOUNT=holodeck_results@[^\\r\\n]+/', $output);
            $output = $this->runCommand([
                'docker', 'exec', $container, 'php', '/probe/tests/fixtures/holodeck-results-schema-probe.php',
            ]);
            self::assertSame("results schema verified\n", $output);
            $output = $this->runCommand([
                'docker', 'exec', $container, 'php', '/probe/tests/fixtures/holodeck-objects-probe.php',
            ]);
            self::assertSame("database objects verified\n", $output);
            $output = $this->runCommand([
                'docker', 'exec', $container, 'php', '/probe/tests/fixtures/holodeck-recorder-provision-probe.php',
            ]);
            self::assertSame("restricted recorder provisioned\n", $output);
            $recorderFiles = [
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
            $recorderMounts = [];
            $recorderSources = [];
            foreach ($recorderFiles as $file) {
                $source = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file));
                if ($source === false) {
                    throw new RuntimeException('A required Holodeck recorder probe file is missing: ' . $file);
                }
                $recorderSources['/probe/' . $file] = $source;
                array_push($recorderMounts, '--mount', 'type=bind,source=' . $source . ',target=/probe/' . $file . ',readonly');
            }
            $this->runCommand([
                'docker', 'build', '--network', 'none', '--pull=false', '--tag', $recorderImage,
                '--file', $root . DIRECTORY_SEPARATOR . 'holodeck' . DIRECTORY_SEPARATOR . 'Recorder.Dockerfile',
                $root,
            ]);
            $recorderImageId = trim($this->runCommand(['docker', 'image', 'inspect', '--format', '{{.Id}}', $recorderImage]));
            self::assertSame(
                '65534:65534',
                trim($this->runCommand(['docker', 'image', 'inspect', '--format', '{{.Config.User}}', $recorderImage]))
            );
            $this->runCommand([
                'docker', 'run', '--rm', '--network', 'none', '--read-only', $recorderImage, 'sh', '-c',
                'test ! -e /probe/html && test ! -e /probe/holodeck && test ! -e /probe/tests'
                . ' && test ! -e /probe/vendor && test ! -e /probe/storage'
                . ' && test "$(id -u)" = 65534 && php -r \'exit(extension_loaded("pdo_mysql") ? 0 : 1);\'',
            ]);
            $recorderId = trim($this->runCommand([
                'docker', 'run', '--detach', '--name', $recorder, '--network', 'none', '--read-only',
                '--user', '65534:65534', '--cap-drop', 'ALL', '--security-opt', 'no-new-privileges',
                '--pids-limit', '128', '--memory', '256m', '--memory-swap', '256m',
                '--mount', 'type=volume,source=' . $project . '_results-socket,target=/var/run/holodeck-results,readonly',
                '--tmpfs', '/tmp:mode=1777,size=16m',
                ...$recorderMounts, $recorderImage, 'sleep', '600',
            ]));
            $recorderStarted = true;
            $inspect = json_decode(
                $this->runCommand(['docker', 'inspect', $recorder]), true, 512, JSON_THROW_ON_ERROR
            )[0];
            if (!array_key_exists('Sysctls', $inspect['HostConfig'])) {
                $inspect['HostConfig']['Sysctls'] = null;
            }
            RecorderProbeInspector::verify($project, $recorderId, $recorderImageId, $inspect, $recorderSources);
            self::assertTrue($inspect['State']['Running']);
            self::assertSame('none', $inspect['HostConfig']['NetworkMode']);
            self::assertSame($recorderImageId, $inspect['Image']);
            self::assertSame('65534:65534', $inspect['Config']['User']);
            self::assertTrue($inspect['HostConfig']['ReadonlyRootfs']);
            self::assertFalse($inspect['HostConfig']['Privileged']);
            self::assertSame(['ALL'], $inspect['HostConfig']['CapDrop']);
            self::assertEmpty($inspect['HostConfig']['CapAdd']);
            self::assertSame(['no-new-privileges'], $inspect['HostConfig']['SecurityOpt']);
            self::assertSame(128, $inspect['HostConfig']['PidsLimit']);
            self::assertSame(268435456, $inspect['HostConfig']['Memory']);
            self::assertSame(268435456, $inspect['HostConfig']['MemorySwap']);
            self::assertSame(['/tmp' => 'mode=1777,size=16m'], $inspect['HostConfig']['Tmpfs']);
            $volumes = array_values(array_filter(
                $inspect['Mounts'],
                static fn(array $mount): bool => $mount['Type'] === 'volume'
            ));
            self::assertCount(1, $volumes);
            self::assertSame($project . '_results-socket', $volumes[0]['Name']);
            self::assertSame('/var/run/holodeck-results', $volumes[0]['Destination']);
            self::assertFalse($volumes[0]['RW']);
            $binds = array_values(array_filter(
                $inspect['Mounts'],
                static fn(array $mount): bool => $mount['Type'] === 'bind'
            ));
            self::assertCount(count($recorderFiles), $binds);
            self::assertCount(count($recorderFiles) + 1, $inspect['Mounts']);
            self::assertEqualsCanonicalizing(
                array_map(static fn(string $file): string => '/probe/' . $file, $recorderFiles),
                array_column($binds, 'Destination')
            );
            foreach ($binds as $bind) {
                self::assertFalse($bind['RW']);
            }
            $this->runCommand([
                'docker', 'exec', $recorder, 'sh', '-c',
                'test "$(id -u)" = 65534 && test "$(id -g)" = 65534'
                . ' && grep -Eq "^CapEff:[[:space:]]*0+$" /proc/self/status'
                . ' && grep -Eq "^NoNewPrivs:[[:space:]]*1$" /proc/self/status'
                . ' && test -w /tmp && test ! -w /probe',
            ]);
            $tmpSize = $this->runCommand(['docker', 'exec', $recorder, 'df', '-kP', '/tmp']);
            self::assertMatchesRegularExpression('/^tmpfs\s+16384\s+\d+\s+\d+\s+\d+%\s+\/tmp$/m', $tmpSize);
            $this->runCommand([
                'docker', 'exec', $recorder, 'sh', '-c',
                'if test -f /sys/fs/cgroup/memory.max; then '
                . 'test "$(cat /sys/fs/cgroup/memory.max)" = 268435456'
                . ' && test "$(cat /sys/fs/cgroup/memory.swap.max)" = 0; '
                . 'else test "$(cat /sys/fs/cgroup/memory/memory.limit_in_bytes)" = 268435456'
                . ' && test "$(cat /sys/fs/cgroup/memory/memory.memsw.limit_in_bytes)" = 268435456; fi',
            ]);
            $this->runCommand(['docker', 'exec', $recorder, 'sh', '-c', 'test "$(wc -l < /proc/net/route)" = 1']);
            $error = $this->runFailedCommand([
                'docker', 'exec', $recorder, 'php', '/probe/tests/fixtures/holodeck-imitation-socket-probe.php',
            ]);
            self::assertStringContainsString('Holodeck imitation database socket is unavailable.', $error);
            $output = $this->runCommand([
                'docker', 'exec', $recorder, 'php', '/probe/tests/fixtures/holodeck-results-connection-probe.php',
            ]);
            self::assertStringContainsString("DATABASE=holodeck_results\n", $output);
            $output = $this->runCommand([
                'docker', 'exec', $recorder, 'php', '/probe/tests/fixtures/holodeck-run-history-probe.php',
            ]);
            self::assertSame("run history verified\n", $output);
            $output = $this->runCommand([
                'docker', 'exec', $recorder, 'php', '/probe/tests/fixtures/holodeck-recorder-grants-probe.php',
            ]);
            self::assertSame("restricted recorder grants verified\n", $output);
            $output = $this->runCommand([
                'docker', 'exec', $recorder, 'php', '/probe/tests/fixtures/holodeck-run-store-probe.php',
            ]);
            self::assertSame("run lifecycle verified\n", $output);
            $output = $this->runCommand([
                'docker', 'exec', $recorder, 'php', '/probe/tests/fixtures/holodeck-worker-lifecycle-probe.php',
            ]);
            self::assertSame("worker lifecycle verified\n", $output);
            $output = $this->runCommand([
                'docker', 'exec', $recorder, 'php', '/probe/tests/fixtures/holodeck-worker-process-mysql-probe.php',
            ]);
            self::assertSame("worker process and durable results verified\n", $output);
            $output = $this->runCommand([
                'docker', 'exec', $recorder, 'php', '/probe/tests/fixtures/holodeck-run-read-probe.php',
            ]);
            self::assertSame("run read verified\n", $output);
            $error = $this->runFailedCommand([
                'docker', 'exec', $recorder, 'php', '/probe/tests/fixtures/holodeck-checkpoint-recorder-probe.php',
                $project, base64_encode($successTrace), base64_encode("checkpoint:ready\n"),
            ]);
            self::assertStringContainsString('Invalid checkpoint recorder probe trace.', $error);
            $output = $this->runCommand([
                'docker', 'exec', $recorder, 'php', '/probe/tests/fixtures/holodeck-checkpoint-recorder-probe.php',
                $project, base64_encode($successTrace), base64_encode($failureOutput),
            ]);
            self::assertSame("checkpoint recording verified\n", $output);
            $this->verifyRestrictedRecorder(
                $project, $recorderImage, $recorderImageId, $root, $container, $successTrace, $failureOutput
            );
        } finally {
            $this->previewProgress('Removing test-owned application and recorder probes and images.');
            try {
                if ($recorderStarted) {
                    $this->runCommand(['docker', 'rm', '--force', $recorder]);
                }
            } finally {
                try {
                    if ($applicationStarted) {
                        $this->runCommand(['docker', 'rm', '--force', $application]);
                    }
                } finally {
                    try {
                        try {
                            $this->removeTestImage($recorderImage);
                        } finally {
                            $this->removeTestImage($image);
                        }
                    } finally {
                        if ($started) {
                            $this->runCommand(['docker', 'rm', '--force', $container]);
                        }
                    }
                }
            }
        }
    }

    private function verifyRestrictedRecorder(
        string $project,
        string $image,
        string $imageId,
        string $root,
        string $provisioner,
        string $successTrace,
        string $failureTrace
    ): void
    {
        $name = $project . '-restricted-recorder';
        $files = [
            'holodeck/DatabaseGrantInspector.php',
            'holodeck/DatabaseIsolationInspector.php',
            'holodeck/ImitationDatabase.php',
            'holodeck/ResultsIdentity.php',
            'holodeck/RunStore.php',
            'holodeck/WorkerContracts.php',
            'holodeck/ScenarioCatalog.php',
            'holodeck/WalkInFixture.php',
            'tests/fixtures/holodeck-restricted-recorder-probe.php',
            'tests/fixtures/holodeck-restricted-checkpoint-probe.php',
            'tests/fixtures/holodeck-checkpoint-recording.php',
        ];
        $mounts = [];
        $sources = [];
        foreach ($files as $file) {
            $source = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file));
            if ($source === false) {
                throw new RuntimeException('A restricted recorder probe file is missing: ' . $file);
            }
            $sources['/probe/' . $file] = $source;
            array_push($mounts, '--mount', 'type=bind,source=' . $source . ',target=/probe/' . $file . ',readonly');
        }
        $started = false;
        try {
            $id = trim($this->runCommand([
                'docker', 'run', '--detach', '--name', $name, '--network', 'none', '--read-only',
                '--user', '65534:65534', '--cap-drop', 'ALL', '--security-opt', 'no-new-privileges',
                '--pids-limit', '128', '--memory', '256m', '--memory-swap', '256m',
                '--mount', 'type=volume,source=' . $project . '_results-socket,target=/var/run/holodeck-results,readonly',
                '--tmpfs', '/tmp:mode=1777,size=16m',
                ...$mounts, $image, 'sleep', '600',
            ]));
            $started = true;
            $inspection = json_decode($this->runCommand(['docker', 'inspect', $id]), true, 512, JSON_THROW_ON_ERROR)[0];
            if (!array_key_exists('Sysctls', $inspection['HostConfig'])) {
                $inspection['HostConfig']['Sysctls'] = null;
            }
            RecorderProbeInspector::verifyRestricted($project, $id, $imageId, $inspection, $sources);
            $this->runCommand([
                'docker', 'exec', $name, 'sh', '-c',
                'test "$(id -u)" = 65534 && test "$(id -g)" = 65534'
                . ' && grep -Eq "^CapEff:[[:space:]]*0+$" /proc/self/status'
                . ' && grep -Eq "^NoNewPrivs:[[:space:]]*1$" /proc/self/status'
                . ' && test "$(wc -l < /proc/net/route)" = 1'
                . ' && test ! -e /var/run/holodeck-imitation/mysqld.sock'
                . ' && test ! -e /probe/tests/fixtures/holodeck-run-store-probe.php'
                . ' && test ! -e /probe/tests/fixtures/holodeck-recorder-grants-probe.php'
                . ' && test ! -e /probe/holodeck/ResultsDatabase.php'
                . ' && test ! -e /probe/html/includes/classes/HolodeckDatabase.class.php'
                . ' && ! grep -rE "holodeck-isolated-(fixture|root)-only" /probe/holodeck /probe/tests',
            ]);
            $queued = json_decode($this->runCommand([
                'docker', 'exec', $provisioner, 'php', '-r',
                'define("MB_RUNNING", true); require "/probe/holodeck/ResultsDatabase.php";'
                . 'require "/probe/holodeck/RunStore.php"; $store = new RunStore(ResultsDatabase::connect());'
                . '$ids = []; for ($i = 0; $i < 3; $i++) {'
                . '$ids[] = $store->queue("walk-in-cash", "1", "walk-in-cash-v1", [], $argv[1], 1); }'
                . 'echo json_encode($ids, JSON_THROW_ON_ERROR);',
                '--', $project,
            ]), true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($queued) || !array_is_list($queued) || count($queued) !== 3
                || count(array_filter($queued, static fn ($value): bool => is_string($value)
                    && preg_match('/^[a-f0-9]{32}$/D', $value) === 1)) !== 3
                || count(array_unique($queued)) !== 3) {
                throw new RuntimeException('Invalid fixture-owner queued run IDs.');
            }
            $output = $this->runCommand([
                'docker', 'exec', $name, 'php', '/probe/tests/fixtures/holodeck-restricted-recorder-probe.php', $queued[0],
            ]);
            self::assertSame("restricted recorder container verified\n", $output);
            $withoutSocket = [
                'docker', 'run', '--rm', '--network', 'none', '--read-only',
                '--user', '65534:65534', '--cap-drop', 'ALL', '--security-opt', 'no-new-privileges',
                '--pids-limit', '128', '--memory', '256m', '--memory-swap', '256m',
                '--tmpfs', '/tmp:mode=1777,size=16m', ...$mounts, $image,
            ];
            $this->runCommand([
                ...$withoutSocket, 'sh', '-c', 'test ! -e /var/run/holodeck-results/mysqld.sock',
            ]);
            $error = $this->runFailedCommand([
                ...$withoutSocket, 'php', '/probe/tests/fixtures/holodeck-restricted-checkpoint-probe.php',
                $project, base64_encode($successTrace), base64_encode($failureTrace), $queued[1], $queued[2],
            ]);
            self::assertStringContainsString('PDOException:', $error);
            self::assertStringNotContainsString('Invalid checkpoint recorder probe trace.', $error);
            $before = $this->resultsSnapshot($provisioner);
            foreach ([$withoutSocket, ['docker', 'exec', $name]] as $command) {
                $error = $this->runFailedCommand([
                    ...$command, 'php', '/probe/tests/fixtures/holodeck-restricted-recorder-probe.php', 'invalid',
                ]);
                self::assertStringContainsString('Invalid restricted recorder run ID.', $error);
                self::assertStringNotContainsString('PDOException:', $error);
                foreach ([['invalid', $queued[2]], [$queued[1], 'invalid'], [$queued[1], $queued[1]]] as [$first, $second]) {
                    $error = $this->runFailedCommand([
                        ...$command, 'php', '/probe/tests/fixtures/holodeck-restricted-checkpoint-probe.php',
                        $project, base64_encode($successTrace), base64_encode($failureTrace), $first, $second,
                    ]);
                    self::assertStringContainsString('Invalid checkpoint recorder run IDs.', $error);
                    self::assertStringNotContainsString('PDOException:', $error);
                }
                self::assertSame($before, $this->resultsSnapshot($provisioner));
            }
            foreach ([
                [base64_encode("checkpoint:ready\n"), base64_encode($failureTrace)],
                [base64_encode($successTrace), base64_encode("checkpoint:ready\n")],
                ['!', base64_encode($failureTrace)],
                [base64_encode($successTrace), '!'],
            ] as [$success, $failure]) {
                $error = $this->runFailedCommand([
                    ...$withoutSocket, 'php', '/probe/tests/fixtures/holodeck-restricted-checkpoint-probe.php',
                    $project, $success, $failure, $queued[1], $queued[2],
                ]);
                self::assertStringContainsString('Invalid checkpoint recorder probe trace.', $error);
                self::assertStringNotContainsString('PDOException:', $error);
                $error = $this->runFailedCommand([
                    'docker', 'exec', $name, 'php', '/probe/tests/fixtures/holodeck-restricted-checkpoint-probe.php',
                    $project, $success, $failure, $queued[1], $queued[2],
                ]);
                self::assertStringContainsString('Invalid checkpoint recorder probe trace.', $error);
                self::assertSame($before, $this->resultsSnapshot($provisioner));
            }
            $output = $this->runCommand([
                'docker', 'exec', $name, 'php', '/probe/tests/fixtures/holodeck-restricted-checkpoint-probe.php',
                $project, base64_encode($successTrace), base64_encode($failureTrace), $queued[1], $queued[2],
            ]);
            self::assertSame("restricted checkpoint recording verified\n", $output);
            self::assertNotSame($before, $this->resultsSnapshot($provisioner));
        } finally {
            if ($started) {
                $this->runCommand(['docker', 'rm', '--force', $name]);
            }
        }
    }

    private function resultsSnapshot(string $provisioner): string
    {
        return trim($this->runCommand([
            'docker', 'exec', $provisioner, 'php', '-r',
            'define("MB_RUNNING", true); require "/probe/holodeck/ResultsDatabase.php";'
            . '$db = ResultsDatabase::connect();'
            . '$runs = $db->query("SELECT * FROM holodeck_runs ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);'
            . '$events = $db->query("SELECT * FROM holodeck_events ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);'
            . '$stops = $db->query("SELECT * FROM holodeck_stop_requests ORDER BY run_id")->fetchAll(PDO::FETCH_ASSOC);'
            . '$intents = $db->query("SELECT * FROM holodeck_resource_intents ORDER BY run_id, slot")->fetchAll(PDO::FETCH_ASSOC);'
            . '$receipts = $db->query("SELECT * FROM holodeck_container_receipts ORDER BY run_id, slot")->fetchAll(PDO::FETCH_ASSOC);'
            . 'echo hash("sha256", json_encode([$runs, $events, $stops, $intents, $receipts], JSON_THROW_ON_ERROR));',
        ]));
    }

    private function removeTestImage(string $image): void
    {
        $tag = trim($this->runCommand([
            'docker', 'image', 'ls', '--filter', 'reference=' . $image,
            '--format', '{{.Repository}}:{{.Tag}}',
        ]));
        if ($tag === $image . ':latest') {
            $this->runCommand(['docker', 'image', 'rm', $image]);
        }
    }

    private function runFailedCommand(array $command): string
    {
        [$exitCode, $output, $error] = $this->executeCommand($command);
        self::assertNotSame(0, $exitCode, 'The unsafe connection attempt unexpectedly succeeded: ' . $output);
        return $error;
    }

    private function previewProgress(string $message): void
    {
        if (getenv('HOLODECK_PREVIEW_PROGRESS') === '1') {
            fwrite(STDERR, '[Holodeck preview] ' . $message . "\n");
        }
    }

    private function runCommand(array $command): string
    {
        [$exitCode, $output, $error] = $this->executeCommand($command);
        if ($exitCode !== 0) {
            throw new RuntimeException('Holodeck isolation test command failed: ' . $error);
        }
        return $output;
    }

    private function executeCommand(array $command): array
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
            throw new RuntimeException('Unable to allocate Holodeck test command output.');
        }
        try {
            $process = proc_open($command, [1 => $stdout, 2 => $stderr], $pipes);
            if (!is_resource($process)) {
                throw new RuntimeException('Unable to start Holodeck isolation test command.');
            }
            $exitCode = proc_close($process);
            rewind($stdout);
            rewind($stderr);
            $output = stream_get_contents($stdout);
            $error = stream_get_contents($stderr);
            if ($output === false || $error === false) {
                throw new RuntimeException('Unable to read Holodeck test command output.');
            }
            return [$exitCode, $output, $error];
        } finally {
            fclose($stdout);
            fclose($stderr);
        }
    }
}
