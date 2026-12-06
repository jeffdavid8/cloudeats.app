<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/RunStore.php';
require_once '/probe/holodeck/ResultsSchema.php';
require_once '/probe/holodeck/DatabaseGrantInspector.php';

try {
    $db = new PDO(
        'mysql:unix_socket=/var/run/holodeck-results/mysqld.sock;dbname=holodeck_results',
        'holodeck_recorder',
        'holodeck-recorder-fixture-only',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    DatabaseGrantInspector::verifyRecorder($db);
    try {
        ResultsSchema::migrate($db);
        throw new LogicException('A recorder account was accepted for schema migration.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Unexpected Holodeck results database or account.') {
            throw $exception;
        }
    }
    try {
        new RunStore($db);
        throw new LogicException('A restricted account was accepted by the fixture store.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Unexpected Holodeck results database or account.') {
            throw $exception;
        }
    }
    try {
        new RunStore(ResultsDatabase::connect(), true);
        throw new LogicException('A fixture account was accepted by the restricted store.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Unexpected Holodeck results database or account.') {
            throw $exception;
        }
    }
    $store = new RunStore($db, true);
    $db->beginTransaction();
    try {
        $store->history();
        throw new LogicException('A recorder operation accepted an active transaction.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'autocommit and no active transaction')) {
            throw $exception;
        }
    } finally {
        $db->rollBack();
    }
    $db->exec('USE information_schema');
    try {
        $store->history();
        throw new LogicException('A recorder operation accepted the wrong schema.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Unexpected Holodeck results database or account.') {
            throw $exception;
        }
    } finally {
        $db->exec('USE holodeck_results');
    }
    try {
        $store->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], 'holodeck-test-grants', 1);
        throw new LogicException('Restricted recorder queued a run.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'The Holodeck recorder cannot queue runs.') {
            throw $exception;
        }
    }
    $fixture = ResultsDatabase::connect();
    $fixtureStore = new RunStore($fixture);
    $queue = static fn (): string => $fixtureStore->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], 'holodeck-test-grants', 1);
    $scenario = array_intersect_key(
        ScenarioCatalog::get('walk-in-cash', '1', 'walk-in-cash-v1', []),
        array_flip(['id', 'version', 'seed', 'parameters', 'description', 'steps'])
    );
    $claimRun = static fn (string $runId): string => $store->startForEnvironment($runId, 'holodeck-test-grants', $scenario);
    $id = $queue();
    $claim = $claimRun($id);
    try {
        $store->finish($id, 'passed', $claim);
        throw new LogicException('An incomplete run was accepted.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'all scenario steps') || $db->inTransaction()) {
            throw $exception;
        }
    }
    foreach (['quote', 'confirm', 'accept', 'ready', 'handoff'] as $step) {
        $store->recordStep($id, $step, 'passed', $claim);
    }
    $store->finish($id, 'passed', $claim);
    $result = $store->read($id);
    if ($result['run']['status'] !== 'passed' || count($result['events']) !== 5) {
        throw new RuntimeException('Restricted recorder lifecycle failed.');
    }
    $history = $store->history(50);
    if (!in_array($id, array_column($history['runs'], 'id'), true)) {
        throw new RuntimeException('Restricted recorder history failed.');
    }
    $immutableColumns = ['id', 'scenario_id', 'scenario_version', 'seed', 'parameters', 'environment_id', 'initiated_by', 'created_at'];
    foreach ($immutableColumns as $column) {
        $fixture->exec("UPDATE holodeck_runs SET $column = $column WHERE id = '$id'");
    }
    foreach ([
        "INSERT INTO holodeck_runs (id, scenario_id, scenario_version, seed, parameters, environment_id, initiated_by, status, created_at) VALUES ('"
            . str_repeat('f', 32) . "', 'walk-in-cash', '1', 'walk-in-cash-v1', '{}', 'holodeck-test-grants', 'user:1', 'queued', UTC_TIMESTAMP())",
        ...array_map(static fn (string $column): string => "UPDATE holodeck_runs SET $column = $column WHERE id = '$id'", $immutableColumns),
        "DELETE FROM holodeck_runs WHERE id = '" . $id . "'",
        "DELETE FROM holodeck_events WHERE run_id = '" . $id . "'",
        "UPDATE holodeck_events SET status = 'failed' WHERE run_id = '" . $id . "'",
        "UPDATE holodeck_resource_intents SET resource_name = 'altered' WHERE run_id = '" . $id . "'",
        "DELETE FROM holodeck_resource_intents WHERE run_id = '" . $id . "'",
        "UPDATE holodeck_container_receipts SET container_id = 'altered' WHERE run_id = '" . $id . "'",
        "DELETE FROM holodeck_container_receipts WHERE run_id = '" . $id . "'",
        'CREATE TABLE holodeck_privilege_probe (id INT)',
        'DROP TABLE holodeck_events',
        'SELECT * FROM mb_schema_migrations',
        'SELECT * FROM holodeck_imitation.holodeck_runs',
        "GRANT SELECT ON holodeck_results.holodeck_runs TO 'holodeck_results'@'%'",
    ] as $sql) {
        try {
            $db->exec($sql);
            throw new LogicException('Restricted recorder accepted a forbidden operation.');
        } catch (PDOException $exception) {
            if (($exception->errorInfo[0] ?? null) !== '42000'
                || !in_array($exception->errorInfo[1] ?? null, [1044, 1142, 1143, 1227], true)) {
                throw $exception;
            }
        }
    }
    if ($store->read($id)['run']['status'] !== 'passed') {
        throw new RuntimeException('A forbidden operation changed the test record.');
    }
    $fixture->exec('SET SESSION innodb_lock_wait_timeout = 1');
    $db->beginTransaction();
    try {
        $locked = $db->prepare(
            'SELECT sequence_number, step_id, event_type, status FROM holodeck_events
             WHERE run_id = ? ORDER BY sequence_number LIMIT ' . (RunStore::MAX_STEP_EVENTS + 1) . ' FOR SHARE'
        );
        $locked->execute([$id]);
        if (count($locked->fetchAll(PDO::FETCH_ASSOC)) !== 5) {
            throw new RuntimeException('Shared event lock did not read the recorded events.');
        }
        try {
            $update = $fixture->prepare("UPDATE holodeck_events SET status = 'failed' WHERE run_id = ? AND sequence_number = 1");
            $update->execute([$id]);
            throw new LogicException('A concurrent event update bypassed the shared lock.');
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) !== 1205) {
                throw $exception;
            }
        }
    } finally {
        $db->rollBack();
    }
    $update = $fixture->prepare("UPDATE holodeck_events SET status = 'failed' WHERE run_id = ? AND sequence_number = 1");
    $update->execute([$id]);
    if ($update->rowCount() !== 1) {
        throw new RuntimeException('Event update did not succeed after releasing the shared lock.');
    }
    $restore = $fixture->prepare("UPDATE holodeck_events SET status = 'passed' WHERE run_id = ? AND sequence_number = 1");
    $restore->execute([$id]);
    if ($restore->rowCount() !== 1 || $store->read($id)['events'][0]['status'] !== 'passed') {
        throw new RuntimeException('The event positive control was not restored.');
    }
    $startWorker = static function (string $runId, string $action, string $claim): array {
        $process = proc_open(
            [PHP_BINARY, '/probe/tests/fixtures/holodeck-event-worker.php', $runId, $action, 'restricted', $claim],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start restricted recorder worker.');
        }
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 10);
        if (fgets($pipes[1]) !== "ready\n") {
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            throw new RuntimeException('Restricted recorder worker did not become ready: ' . $error);
        }
        return [$process, $pipes];
    };
    $finishWorker = static function (array &$worker): array {
        [$process, $pipes] = $worker;
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        $worker = [];
        return [$status, $output, $error];
    };
    $lockRun = static function (PDO $connection, string $runId): void {
        $connection->beginTransaction();
        $lock = $connection->prepare('SELECT id FROM holodeck_runs WHERE id = ? FOR UPDATE');
        $lock->execute([$runId]);
        if ($lock->fetchColumn() !== $runId) {
            throw new RuntimeException('Could not lock the restricted test run.');
        }
    };
    $concurrentRun = $queue();
    $claim = $claimRun($concurrentRun);
    $workers = [];
    try {
        $lockRun($db, $concurrentRun);
        $workers[] = $startWorker($concurrentRun, 'record', $claim);
        [$status, $output, $error] = $finishWorker($workers[0]);
        if ($status === 0 || $output !== '' || !str_contains($error, '1205')) {
            throw new RuntimeException('Restricted event writer did not wait for the run lock: ' . $error);
        }
        $workers[] = $startWorker($concurrentRun, 'record', $claim);
        $workers[] = $startWorker($concurrentRun, 'record', $claim);
        $db->commit();
        $sequences = [];
        foreach ([1, 2] as $index) {
            [$status, $output, $error] = $finishWorker($workers[$index]);
            if ($status !== 0 || $error !== '' || !preg_match('/^[12]\n$/D', $output)) {
                throw new RuntimeException('Restricted concurrent event writer failed: ' . $error);
            }
            $sequences[] = (int) $output;
        }
        sort($sequences);
        if ($sequences !== [1, 2] || count($store->read($concurrentRun)['events']) !== 2) {
            throw new RuntimeException('Restricted event writers did not serialize their sequences.');
        }
        $store->finish($concurrentRun, 'failed', $claim);
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($workers as &$worker) {
            if ($worker !== []) {
                $finishWorker($worker);
            }
        }
        unset($worker);
    }
    $raceRun = $queue();
    $claim = $claimRun($raceRun);
    foreach (['quote', 'confirm', 'accept', 'ready', 'handoff'] as $step) {
        $store->recordStep($raceRun, $step, 'passed', $claim);
    }
    $worker = [];
    try {
        $lockRun($db, $raceRun);
        $worker = $startWorker($raceRun, 'finish-passed', $claim);
        [$status, $output, $error] = $finishWorker($worker);
        if ($status === 0 || $output !== '' || !str_contains($error, '1205')) {
            throw new RuntimeException('Restricted pass transition did not wait for the run lock: ' . $error);
        }
        $worker = $startWorker($raceRun, 'finish-passed', $claim);
        $insert = $db->prepare(
            "INSERT INTO holodeck_events (id, run_id, sequence_number, occurred_at, step_id, event_type, status, message)
             VALUES (?, ?, 6, UTC_TIMESTAMP(), 'quote', 'step', 'failed', 'Step failed.')"
        );
        $insert->execute([bin2hex(random_bytes(16)), $raceRun]);
        $db->commit();
        [$status, $output, $error] = $finishWorker($worker);
        if ($status === 0 || $output !== '' || !str_contains($error, 'cannot pass')
            || $store->read($raceRun)['run']['status'] !== 'running') {
            throw new RuntimeException('Restricted pass transition ignored a competing failed event: ' . $error);
        }
        $store->finish($raceRun, 'failed', $claim);
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        if ($worker !== []) {
            $finishWorker($worker);
        }
    }
    $terminalRun = $queue();
    $claim = $claimRun($terminalRun);
    $worker = [];
    try {
        $lockRun($db, $terminalRun);
        $worker = $startWorker($terminalRun, 'record', $claim);
        $transition = $db->prepare("UPDATE holodeck_runs SET status = 'failed', finished_at = UTC_TIMESTAMP() WHERE id = ?");
        $transition->execute([$terminalRun]);
        if ($transition->rowCount() !== 1) {
            throw new RuntimeException('Could not perform the competing terminal transition.');
        }
        $db->commit();
        [$status, $output, $error] = $finishWorker($worker);
        $record = $store->read($terminalRun);
        if ($status === 0 || $output !== '' || !str_contains($error, 'not found or not running')
            || $record['run']['status'] !== 'failed' || $record['events'] !== []) {
            throw new RuntimeException('Restricted event writer ignored a terminal transition: ' . $error);
        }
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        if ($worker !== []) {
            $finishWorker($worker);
        }
    }
    echo "restricted recorder grants verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
