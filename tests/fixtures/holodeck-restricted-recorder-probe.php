<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/RunStore.php';
require_once '/probe/holodeck/DatabaseGrantInspector.php';

try {
    if (class_exists('ResultsDatabase', false)) {
        throw new RuntimeException('The privileged results connection was loaded.');
    }
    if ($argc !== 2 || !preg_match('/^[a-f0-9]{32}$/D', $argv[1])) {
        throw new InvalidArgumentException('Invalid restricted recorder run ID.');
    }
    $id = $argv[1];
    $db = new PDO(
        'mysql:unix_socket=/var/run/holodeck-results/mysqld.sock;dbname=holodeck_results',
        'holodeck_recorder',
        'holodeck-recorder-fixture-only',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    DatabaseGrantInspector::verifyRecorder($db);
    $store = new RunStore($db, true);
    try {
        $store->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], 'holodeck-test-restricted', 1);
        throw new LogicException('Restricted recorder queued a run.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'The Holodeck recorder cannot queue runs.') {
            throw $exception;
        }
    }
    if ($store->stopRequested($id)) {
        throw new RuntimeException('Unexpected stop request for a new run.');
    }
    try {
        $store->requestStop($id, 1);
        throw new LogicException('Restricted recorder requested a stop.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'The Holodeck recorder cannot request stops.') {
            throw $exception;
        }
    }
    foreach ([
        static fn () => $store->start($id),
        static fn () => $store->recordStep($id, 'quote', 'passed'),
        static fn () => $store->finish($id, 'failed'),
        static fn () => $store->finishAfterCleanup($id),
        static fn () => $store->finishInfrastructureError($id, [HolodeckWorkerFailure::Timeout]),
    ] as $unclaimedWrite) {
        try {
            $unclaimedWrite();
            throw new LogicException('Restricted recorder accepted an unclaimed write.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'The Holodeck recorder requires a worker claim.') {
                throw $exception;
            }
        }
    }
    $snapshot = $store->readForWorker($id);
    $scenario = array_intersect_key(
        ScenarioCatalog::get(
            $snapshot['run']['scenario_id'], $snapshot['run']['scenario_version'],
            $snapshot['run']['seed'], $snapshot['scenario']['parameters']
        ),
        array_flip(['id', 'version', 'seed', 'parameters', 'description', 'steps'])
    );
    $claim = $store->startForEnvironment($id, $snapshot['run']['environment_id'], $scenario);
    foreach (['quote', 'confirm', 'accept', 'ready', 'handoff'] as $step) {
        $store->recordStep($id, $step, 'passed', $claim);
    }
    $store->finish($id, 'passed', $claim);
    $result = $store->read($id);
    if ($result['run']['status'] !== 'passed' || count($result['events']) !== 5) {
        throw new RuntimeException('Restricted recorder lifecycle failed.');
    }
    foreach ([
        "INSERT INTO holodeck_runs (id, scenario_id, scenario_version, seed, parameters, environment_id, initiated_by, status, created_at) VALUES ('"
            . str_repeat('f', 32) . "', 'walk-in-cash', '1', 'walk-in-cash-v1', '{}', 'holodeck-test-restricted', 'user:1', 'queued', UTC_TIMESTAMP())",
        ...array_map(static fn (string $column): string => "UPDATE holodeck_runs SET $column = $column WHERE id = '$id'",
            ['id', 'scenario_id', 'scenario_version', 'seed', 'parameters', 'environment_id', 'initiated_by', 'created_at']),
        "UPDATE holodeck_events SET status = 'failed' WHERE run_id = '$id'",
        "DELETE FROM holodeck_runs WHERE id = '$id'",
        "INSERT INTO holodeck_stop_requests (run_id, requested_by, requested_at) VALUES ('$id', 'user:1', UTC_TIMESTAMP())",
        'CREATE TABLE holodeck_restricted_probe (id INT)',
    ] as $sql) {
        try {
            $db->exec($sql);
            throw new LogicException('A forbidden recorder operation succeeded.');
        } catch (PDOException $exception) {
            if (($exception->errorInfo[0] ?? null) !== '42000'
                || !in_array($exception->errorInfo[1] ?? null, [1044, 1142, 1143, 1227], true)) {
                throw $exception;
            }
        }
    }
    if ($store->read($id) !== $result) {
        throw new RuntimeException('A denied operation changed the recorded result.');
    }
    echo "restricted recorder container verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
