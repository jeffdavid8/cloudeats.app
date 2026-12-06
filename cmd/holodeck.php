<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$usage = "Usage: php cmd/holodeck.php --run-preview|--delivery-checkout|--quick-check|--describe-scenario|--check-preview|--explain-worker-failures|--check-local-target\n"
    . "--run-preview: disposable Docker walk-in and delivery integration tests.\n"
    . "--delivery-checkout: fast sandbox manual-delivery checkout tests with test doubles.\n"
    . "--quick-check: fast worker, scenario, and safety assertion unit tests without Docker.\n"
    . "--describe-scenario: show the planned walk-in scenario definition as JSON.\n"
    . "--check-preview: check common local preview prerequisites without starting a test.\n"
    . "--explain-worker-failures: show the worker failure-code reference as JSON.\n"
    . "--check-local-target: inspect the current Docker target without creating resources.\n"
    . "None of these commands starts a production Holodeck run.\n";
if ($argc === 2 && $argv[1] === '--help') {
    echo $usage;
    exit(0);
}
if ($argc !== 2 || !in_array($argv[1], ['--run-preview', '--delivery-checkout', '--quick-check', '--describe-scenario', '--check-preview', '--explain-worker-failures', '--check-local-target'], true)) {
    fwrite(STDERR, $usage);
    exit(1);
}

$root = dirname(__DIR__);
if ($argv[1] === '--check-local-target') {
    define('MB_RUNNING', true);
    require_once $root . '/holodeck/LocalDockerTargetCheck.php';
    require_once $root . '/holodeck/PreviewReadiness.php';
    try {
        $environment = getenv();
        if (!is_array($environment)) {
            throw new RuntimeException('Unable to inspect Docker environment overrides.');
        }
        $target = LocalDockerTargetCheck::check(PHP_OS_FAMILY, $environment, [PreviewReadiness::class, 'docker']);
        echo "Docker target check passed (read-only):\n";
        echo 'Context: ' . $target['context'] . "\n";
        echo 'Endpoint: ' . $target['endpoint'] . "\n";
        echo 'Daemon ID: ' . $target['daemon_id'] . "\n";
        echo "This does not authenticate the daemon or prove isolation, ownership, or future target stability.\n";
        exit(0);
    } catch (RuntimeException $exception) {
        fwrite(STDERR, 'Docker target check failed: ' . $exception->getMessage() . "\n");
        fwrite(STDERR, "No simulation was started. This check is not a safety gate.\n");
        exit(1);
    }
}
if ($argv[1] === '--explain-worker-failures') {
    define('MB_RUNNING', true);
    require_once $root . '/holodeck/WorkerContracts.php';
    $codes = [];
    foreach (HolodeckWorkerFailure::cases() as $failure) {
        $codes[$failure->value] = $failure->guidance();
    }
    echo json_encode([
        'notice' => 'Reference only; not run results. A code is not a root cause or proof of cleanup.',
        'safety' => 'Verify resources and ownership before cleanup or retry; do not remove resources based on a project name alone.',
        'codes' => $codes,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    exit(0);
}
if ($argv[1] === '--check-preview') {
    define('MB_RUNNING', true);
    require_once $root . '/holodeck/PreviewReadiness.php';
    try {
        $checks = PreviewReadiness::check($root, [PreviewReadiness::class, 'docker']);
        $failed = false;
        echo "Preview prerequisites (current Docker context; read-only checks):\n";
        foreach ($checks as $check) {
            echo ($check['passed'] ? '[OK] ' : '[FAIL] ') . $check['name'] . ': ' . $check['detail'] . "\n";
            $failed = $failed || !$check['passed'];
        }
        echo "These checks do not prove isolation, verify every dependency, or start a simulation.\n";
        exit($failed ? 1 : 0);
    } catch (RuntimeException $exception) {
        fwrite(STDERR, 'Preview readiness check failed: ' . $exception->getMessage() . "\n");
        exit(1);
    }
}
if ($argv[1] === '--describe-scenario') {
    define('MB_RUNNING', true);
    require_once $root . '/holodeck/ScenarioCatalog.php';
    echo json_encode([
        'status' => 'planned',
        'notice' => 'This definition is descriptive; no simulation runs or runtime limits are enforced by this command.',
        'scenario' => ScenarioCatalog::get('walk-in-cash', '1', 'walk-in-cash-v1', []),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    exit(0);
}
$phpunit = $root . '/vendor/bin/phpunit';
$preview = $argv[1] === '--run-preview';
$quick = $argv[1] === '--quick-check';
$tests = $quick ? array_map(static fn(string $name): string => $root . '/tests/Unit/' . $name . '.php', [
    'HolodeckWorkerLifecycleTest',
    'HolodeckWorkerCycleTest',
    'HolodeckResourceIntentInventoryTest',
    'HolodeckWorkerProcessTest',
    'HolodeckScenarioCatalogTest',
    'HolodeckWalkInQuoteAssertionTest',
    'HolodeckWalkInOrderAssertionTest',
    'HolodeckWalkInSideEffectAssertionTest',
    'HolodeckRequestPolicyTest',
]) : [$root . ($preview
    ? '/tests/Integration/HolodeckIsolationConfigTest.php'
    : '/tests/Unit/NeighborhubMerchantCheckoutTest.php')];
if (!is_file($phpunit) || count(array_filter($tests, 'is_file')) !== count($tests)) {
    fwrite(STDERR, "Holodeck tests require the project's PHPUnit dependencies and selected test file.\n");
    exit(1);
}

if ($preview) {
    fwrite(STDOUT, "Holodeck preview: disposable synthetic walk-in checkout and delivery tests.\n"
        . "Docker uses the current context. Temporary containers and volumes are normally removed after the test.\n"
        . "This is not a production runner; interruption or Docker failure may require manual cleanup.\n");
} elseif ($quick) {
    fwrite(STDOUT, "Holodeck quick check: unit tests and a fixed test child; no Docker or real scenario.\n");
} else {
    fwrite(STDOUT, "Sandbox manual-delivery checkout tests: uses test doubles, not an end-to-end simulation.\n");
}
$environment = getenv();
if (!is_array($environment)) {
    fwrite(STDERR, "Unable to read the environment for the Holodeck test.\n");
    exit(1);
}
if ($preview) {
    $environment['HOLODECK_TEST_DOCKER'] = '1';
    $environment['HOLODECK_PREVIEW_PROGRESS'] = '1';
}
$arguments = [PHP_BINARY, $phpunit, '--no-coverage', '--do-not-cache-result',
    '--fail-on-empty-test-suite', '--fail-on-skipped'];
if (!$quick) {
    array_push($arguments, '--filter', $preview
        ? '^HolodeckIsolationConfigTest::testRunningDatabasesHaveNoNetworkAndSeparateData$'
        : '^NeighborhubMerchantCheckoutTest::testSandbox(?:ManualDeliveryCheckoutKeepsServerPricesAndDeliveryDetails|DeliveryCompletionPassesDeliveryDataToOrderCreation)$');
}
array_push($arguments, ...$tests);
$process = proc_open(
    $arguments,
    [0 => STDIN, 1 => STDOUT, 2 => STDERR],
    $pipes,
    $root,
    $environment
);
if (!is_resource($process)) {
    fwrite(STDERR, "Unable to start the Holodeck test.\n");
    exit(1);
}
$status = proc_close($process);
if ($status !== 0) {
    fwrite(STDERR, "Holodeck test failed or was interrupted (exit {$status}).\n");
    exit($status > 0 && $status <= 255 ? $status : 1);
}
echo "Holodeck test completed. No persistent Holodeck run was created.\n";
