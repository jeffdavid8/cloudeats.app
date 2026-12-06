<?php

use PHPUnit\Framework\TestCase;

final class HolodeckPreviewTest extends TestCase
{
    public function testHelpAndInvalidArgumentsDoNotRunPreview(): void
    {
        foreach ([
            [['--help'], 0, true],
            [[], 1, false],
            [['--run-preview', 'extra'], 1, false],
            [['--delivery-checkout', 'extra'], 1, false],
            [['--quick-check', 'extra'], 1, false],
            [['--describe-scenario', 'extra'], 1, false],
            [['--check-preview', 'extra'], 1, false],
            [['--explain-worker-failures', 'extra'], 1, false],
            [['--check-local-target', 'extra'], 1, false],
            [['--unknown'], 1, false],
        ] as [$args, $expected, $help]) {
            [$status, $out, $error] = $this->command([
                PHP_BINARY, __DIR__ . '/../../cmd/holodeck.php', ...$args,
            ]);
            self::assertSame($expected, $status);
            self::assertStringContainsString('Usage: php cmd/holodeck.php --run-preview|--delivery-checkout|--quick-check|--describe-scenario|--check-preview|--explain-worker-failures|--check-local-target', $help ? $out : $error);
            self::assertStringNotContainsString('Docker uses the current context', $out);
        }
    }

    public function testScenarioDescriptionIsReadOnlyAndMatchesCatalog(): void
    {
        require_once __DIR__ . '/../../holodeck/ScenarioCatalog.php';
        [$status, $out, $error] = $this->command([
            PHP_BINARY, __DIR__ . '/../../cmd/holodeck.php', '--describe-scenario',
        ]);
        self::assertSame(0, $status, $error);
        $description = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('planned', $description['status']);
        self::assertStringContainsString('no simulation runs', $description['notice']);
        self::assertSame(ScenarioCatalog::get('walk-in-cash', '1', 'walk-in-cash-v1', []), $description['scenario']);
    }

    public function testDeliveryCheckoutCommandRunsBothFocusedTests(): void
    {
        [$status, $out, $error] = $this->command([
            PHP_BINARY, __DIR__ . '/../../cmd/holodeck.php', '--delivery-checkout',
        ]);
        self::assertSame(0, $status, $error);
        self::assertStringContainsString('uses test doubles, not an end-to-end simulation', $out);
        self::assertStringContainsString('2 tests', $out);
        self::assertStringContainsString('No persistent Holodeck run was created', $out);
        self::assertStringNotContainsString('Docker uses the current context', $out);
    }

    public function testWorkerFailureReferenceIsCompleteAndReadOnly(): void
    {
        require_once __DIR__ . '/../../holodeck/WorkerContracts.php';
        [$status, $out, $error] = $this->command([
            PHP_BINARY, __DIR__ . '/../../cmd/holodeck.php', '--explain-worker-failures',
        ]);
        self::assertSame(0, $status, $error);
        self::assertSame('', $error);
        $reference = json_decode($out, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['notice', 'safety', 'codes'], array_keys($reference));
        self::assertStringContainsString('not run results', $reference['notice']);
        self::assertStringContainsString('not a root cause or proof of cleanup', $reference['notice']);
        self::assertStringContainsString('ownership', $reference['safety']);
        self::assertSame(array_map(static fn (HolodeckWorkerFailure $failure): string => $failure->value, HolodeckWorkerFailure::cases()), array_keys($reference['codes']));
        foreach (HolodeckWorkerFailure::cases() as $failure) {
            $guidance = $failure->guidance();
            self::assertSame(['label', 'description', 'action'], array_keys($guidance));
            self::assertSame($guidance, $reference['codes'][$failure->value]);
            foreach ($guidance as $text) {
                self::assertNotSame('', trim($text));
            }
        }
    }

    public function testQuickCheckRunsWorkerAndScenarioTestsWithoutDocker(): void
    {
        [$status, $out, $error] = $this->command([
            PHP_BINARY, __DIR__ . '/../../cmd/holodeck.php', '--quick-check',
        ]);
        self::assertSame(0, $status, $error);
        self::assertStringContainsString('no Docker or real scenario', $out);
        foreach (['Holodeck Worker Lifecycle', 'Holodeck Worker Cycle', 'Holodeck Worker Process', 'Holodeck Resource Intent Inventory', 'Holodeck Scenario Catalog',
            'Holodeck Walk In Quote Assertion', 'Holodeck Walk In Order Assertion',
            'Holodeck Walk In Side Effect Assertion', 'Holodeck Request Policy'] as $suite) {
            self::assertStringContainsString($suite, $out);
        }
        self::assertStringContainsString('No persistent Holodeck run was created', $out);
        self::assertStringNotContainsString('Docker uses the current context', $out);
    }

    public function testLocalTargetCommandRejectsRemoteEnvironmentOverride(): void
    {
        $environment = getenv();
        self::assertIsArray($environment);
        $environment['DOCKER_HOST'] = 'tcp://example.invalid:2375';
        [$status, $out, $error] = $this->command([
            PHP_BINARY, __DIR__ . '/../../cmd/holodeck.php', '--check-local-target',
        ], $environment);
        self::assertSame(1, $status);
        self::assertSame('', $out);
        self::assertStringContainsString('Docker environment overrides are not supported', $error);
        self::assertStringContainsString('No simulation was started', $error);
        self::assertStringNotContainsString('example.invalid', $error);
    }

    public function testPreviewPageRequiresAdmin(): void
    {
        [$adminStatus, $admin, $adminError] = $this->command([
            PHP_BINARY, __DIR__ . '/../fixtures/holodeck-admin-view-worker.php', 'admin',
        ]);
        self::assertSame(0, $adminStatus, $adminError);
        self::assertStringContainsString('Holodeck preview', $admin);
        self::assertStringContainsString('php cmd/holodeck.php --run-preview', $admin);
        self::assertStringContainsString('php cmd/holodeck.php --delivery-checkout', $admin);
        self::assertStringContainsString('data-command="php cmd/holodeck.php --run-preview"', $admin);
        self::assertStringContainsString('data-command="php cmd/holodeck.php --delivery-checkout"', $admin);
        self::assertStringContainsString('data-command="php cmd/holodeck.php --quick-check"', $admin);
        self::assertStringContainsString('data-command="php cmd/holodeck.php --check-preview"', $admin);
        self::assertStringContainsString('data-command="php cmd/holodeck.php --check-local-target"', $admin);
        self::assertStringContainsString('does not approve or change the preview target', $admin);
        self::assertStringContainsString('does not start containers or prove isolation', $admin);
        self::assertStringContainsString('navigator.clipboard.writeText(button.dataset.command)', $admin);
        self::assertStringContainsString('Clipboard access is unavailable', $admin);
        self::assertStringContainsString('not available yet', $admin);
        self::assertStringContainsString('Planned scenario: walk-in-cash', $admin);
        self::assertStringContainsString('not recorded results', $admin);
        self::assertStringContainsString('not yet enforced', $admin);
        self::assertStringContainsString('php cmd/holodeck.php --describe-scenario', $admin);
        self::assertStringContainsString('Worker failure reference', $admin);
        self::assertStringContainsString('not results from a run', $admin);
        self::assertStringContainsString('A missing code does not mean', $admin);
        self::assertStringContainsString('Never remove resources based on a project name alone', $admin);
        self::assertStringContainsString('php cmd/holodeck.php --explain-worker-failures', $admin);
        self::assertStringContainsString('data-command="php cmd/holodeck.php --explain-worker-failures"', $admin);
        require_once __DIR__ . '/../../holodeck/WorkerContracts.php';
        foreach (HolodeckWorkerFailure::cases() as $failure) {
            self::assertStringContainsString('<code>' . $failure->value . '</code>', $admin);
            foreach ($failure->guidance() as $text) {
                self::assertStringContainsString(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $admin);
            }
        }
        require_once __DIR__ . '/../../holodeck/ScenarioCatalog.php';
        foreach (ScenarioCatalog::get('walk-in-cash', '1', 'walk-in-cash-v1', [])['steps'] as $step) {
            self::assertStringContainsString(htmlspecialchars($step['action'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $admin);
            foreach ($step['expected'] as $expected) {
                self::assertStringContainsString(htmlspecialchars($expected, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $admin);
            }
        }
        [$userStatus, $user, $userError] = $this->command([
            PHP_BINARY, __DIR__ . '/../fixtures/holodeck-admin-view-worker.php', 'user',
        ]);
        self::assertSame(0, $userStatus, $userError);
        self::assertStringContainsString('Admin authorization required', $user);
        self::assertStringNotContainsString('php cmd/holodeck.php --run-preview', $user);
        self::assertStringNotContainsString('Worker failure reference', $user);
    }

    public function testProductionImageIncludesWorkerReferenceOutsideWebRoot(): void
    {
        $dockerfile = file_get_contents(__DIR__ . '/../../Dockerfile');
        self::assertIsString($dockerfile);
        self::assertMatchesRegularExpression(
            '/^COPY[^\r\n]*\\.\\/holodeck\\/WorkerContracts\\.php[^\\r\\n]*\\/var\\/www\\/holodeck\\/\\s*$/m',
            $dockerfile
        );
    }

    private function command(array $command, ?array $environment = null): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start Holodeck preview test process.');
        }
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($process), $output, $error];
    }
}
