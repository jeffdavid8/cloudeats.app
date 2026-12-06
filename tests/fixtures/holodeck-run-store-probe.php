<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/RunStore.php';
require_once '/probe/holodeck/ResultsDatabase.php';

try {
    $db = ResultsDatabase::connect();
    $other = ResultsDatabase::connect();
    $store = new RunStore($db);
    $competitor = new RunStore($other);
    $expect = static function (string $class, string $message, callable $call): void {
        try {
            $call();
        } catch (Throwable $exception) {
            if ($exception instanceof $class && str_contains($exception->getMessage(), $message)) {
                return;
            }
            throw $exception;
        }
        throw new LogicException('Expected an exception: ' . $message);
    };
    $queue = static fn (): string => $store->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], 'holodeck-test-run', 42);
    $read = static function (string $id) use ($db): array {
        $statement = $db->prepare('SELECT * FROM holodeck_runs WHERE id = ?');
        $statement->execute([$id]);
        $run = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$run) {
            throw new RuntimeException('Expected run not found.');
        }
        return $run;
    };

    $stopId = $queue();
    if ($store->stopRequested($stopId) || !$store->requestStop($stopId, 42)
        || !$competitor->stopRequested($stopId) || $competitor->requestStop($stopId, 99)) {
        throw new RuntimeException('Stop request was not visible or idempotent.');
    }
    $recorderDb = new PDO(
        'mysql:unix_socket=/var/run/holodeck-results/mysqld.sock;dbname=holodeck_results',
        'holodeck_recorder',
        'holodeck-recorder-fixture-only',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $recorder = new RunStore($recorderDb, true);
    $workerScenario = array_intersect_key(
        ScenarioCatalog::get('walk-in-cash', '1', 'walk-in-cash-v1', []),
        array_flip(['id', 'version', 'seed', 'parameters', 'description', 'steps'])
    );
    $claimRun = static fn (string $runId): string => $recorder->startForEnvironment(
        $runId, 'holodeck-test-run', $workerScenario
    );
    if (!$recorder->stopRequested($stopId)) {
        throw new RuntimeException('Restricted recorder did not observe the stop request.');
    }
    $stopRow = $db->prepare('SELECT requested_by, requested_at FROM holodeck_stop_requests WHERE run_id = ?');
    $stopRow->execute([$stopId]);
    $stopData = $stopRow->fetch(PDO::FETCH_ASSOC);
    if (($stopData['requested_by'] ?? null) !== 'user:42' || ($stopData['requested_at'] ?? null) === null
        || $read($stopId)['status'] !== 'queued') {
        throw new RuntimeException('Stop request changed the run or its original requester.');
    }
    $expect(RuntimeException::class, 'transition is no longer valid', static fn () => $store->start($stopId));
    $store->finish($stopId, 'cancelled');
    $expect(RuntimeException::class, 'no longer active', static fn () => $store->requestStop($stopId, 42));
    $stopId = $queue();
    $store->start($stopId);
    if (!$store->requestStop($stopId, 42)) {
        throw new RuntimeException('Running stop request was not recorded.');
    }
    foreach (['quote', 'confirm', 'accept', 'ready', 'handoff'] as $step) {
        $store->recordStep($stopId, $step, 'passed');
    }
    $expect(RuntimeException::class, 'cannot pass after a stop request', static fn () => $store->finish($stopId, 'passed'));
    if ($read($stopId)['status'] !== 'running' || !$store->stopRequested($stopId)) {
        throw new RuntimeException('Rejected pass changed the stopped run.');
    }
    $store->finish($stopId, 'cancelled');
    $expect(RuntimeException::class, 'no longer active', static fn () => $store->requestStop($stopId, 42));
    $expect(InvalidArgumentException::class, 'requesting user', static fn () => $store->requestStop($queue(), 0));
    $expect(RuntimeException::class, 'run not found', static fn () => $store->stopRequested(str_repeat('f', 32)));
    $expect(InvalidArgumentException::class, 'run ID', static fn () => $store->stopRequested('invalid'));

    foreach (['start', 'finish-passed', 'finish-after-cleanup'] as $transition) {
        $raceId = $queue();
        $claim = null;
        if ($transition !== 'start') {
            if ($transition === 'finish-after-cleanup') {
                $claim = $claimRun($raceId);
            } else {
                $store->start($raceId);
            }
            foreach (['quote', 'confirm', 'accept', 'ready', 'handoff'] as $step) {
                $store->recordStep($raceId, $step, 'passed', $claim);
            }
        }
        $db->beginTransaction();
        $lock = $db->prepare('SELECT id FROM holodeck_runs WHERE id = ? FOR UPDATE');
        $lock->execute([$raceId]);
        $process = proc_open([PHP_BINARY, '/probe/tests/fixtures/holodeck-event-worker.php', $raceId, $transition,
            $transition === 'finish-after-cleanup' ? 'restricted-stop-race' : 'stop-race', $claim ?? ''],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            $db->rollBack();
            throw new RuntimeException('Unable to start stop-request race worker.');
        }
        fclose($pipes[0]);
        try {
            stream_set_timeout($pipes[1], 10);
            $ready = fgets($pipes[1]);
            if (!is_string($ready) || !preg_match('/^ready:(\d+)\s*$/D', $ready, $match)) {
                throw new RuntimeException('Stop-request race worker did not become ready.');
            }
            $connectionId = (int) $match[1];
            $deadline = microtime(true) + 10;
            $waiting = false;
            do {
                $observer = $transition === 'finish-after-cleanup' ? $recorderDb : $db;
                foreach ($observer->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $sql = (string) $row['Info'];
                    if ((int) $row['Id'] === $connectionId && str_contains($sql, 'holodeck_runs')
                        && ($transition === 'start'
                            ? str_contains($sql, 'UPDATE holodeck_runs')
                            : str_contains($sql, 'FOR UPDATE'))) {
                        $waiting = true;
                        break;
                    }
                }
                if ($waiting) {
                    break;
                }
                usleep(50000);
            } while (microtime(true) < $deadline);
            if (!$waiting) {
                throw new RuntimeException('Stop-request race worker did not reach the locked run.');
            }
            $insert = $db->prepare(
                'INSERT INTO holodeck_stop_requests (run_id, requested_by, requested_at) VALUES (?, ?, UTC_TIMESTAMP())'
            );
            $insert->execute([$raceId, 'user:42']);
            $db->commit();
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $status = proc_get_status($process);
            if ($status['running']) {
                proc_terminate($process);
            }
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            throw $exception;
        } finally {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $expected = $transition === 'start' ? 'transition is no longer valid' : 'cannot pass after a stop request';
        $exit = proc_close($process);
        if ($transition === 'finish-after-cleanup') {
            if ($exit !== 0 || $output !== "cancelled\n" || $error !== ''
                || !$store->stopRequested($raceId) || $read($raceId)['status'] !== 'cancelled') {
                throw new RuntimeException('A stopped cleaned run was not cancelled atomically: ' . $error);
            }
        } else {
            if ($exit === 0 || $output !== '' || !str_contains($error, $expected)
                || !$store->stopRequested($raceId)
                || $read($raceId)['status'] !== ($transition === 'start' ? 'queued' : 'running')) {
                throw new RuntimeException('A stop request lost a competing ' . $transition . ' transition: ' . $error);
            }
            $store->finish($raceId, 'cancelled');
        }
    }

    $raceId = $queue();
    $claim = $claimRun($raceId);
    foreach (['quote', 'confirm', 'accept', 'ready', 'handoff'] as $step) {
        $store->recordStep($raceId, $step, 'passed', $claim);
    }
    $workers = [];
    $waitForQuery = static function (PDO $observer, int $connectionId, string $table): void {
        $deadline = microtime(true) + 5;
        do {
            foreach ($observer->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if ((int) $row['Id'] === $connectionId && str_contains((string) $row['Info'], $table)
                    && str_contains((string) $row['Info'], 'FOR ')) {
                    return;
                }
            }
            usleep(50000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException('Finalization race worker did not reach the expected lock.');
    };
    $db->beginTransaction();
    try {
        $lock = $db->prepare('SELECT id FROM holodeck_events WHERE run_id = ? AND sequence_number = 1 FOR UPDATE');
        $lock->execute([$raceId]);
        foreach ([
            ['finish-after-cleanup', 'restricted-stop-race', $recorderDb, 'holodeck_events'],
            ['request-stop', 'stop-race', $other, 'holodeck_runs'],
        ] as [$action, $mode, $observer, $table]) {
            $process = proc_open(
                [PHP_BINARY, '/probe/tests/fixtures/holodeck-event-worker.php', $raceId, $action, $mode,
                    $mode === 'restricted-stop-race' ? $claim : '42'],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes
            );
            if (!is_resource($process)) {
                throw new RuntimeException('Unable to start finalization race worker.');
            }
            fclose($pipes[0]);
            $workers[] = ['process' => $process, 'pipes' => $pipes];
            stream_set_timeout($pipes[1], 10);
            stream_set_timeout($pipes[2], 10);
            $ready = fgets($pipes[1]);
            if (!is_string($ready) || !preg_match('/^ready:(\d+)\s*$/D', $ready, $match)) {
                throw new RuntimeException('Finalization race worker did not become ready.');
            }
            $waitForQuery($observer, (int) $match[1], $table);
        }
        $db->commit();
        $results = [];
        foreach ($workers as &$worker) {
            $output = stream_get_contents($worker['pipes'][1]);
            $stdoutTimedOut = stream_get_meta_data($worker['pipes'][1])['timed_out'];
            $error = stream_get_contents($worker['pipes'][2]);
            $stderrTimedOut = stream_get_meta_data($worker['pipes'][2])['timed_out'];
            if ($stdoutTimedOut || $stderrTimedOut) {
                throw new RuntimeException('Finalization race worker timed out.');
            }
            fclose($worker['pipes'][1]);
            fclose($worker['pipes'][2]);
            $exit = proc_close($worker['process']);
            $worker['process'] = null;
            $results[] = [$exit, $output, $error];
        }
        unset($worker);
        if ($results[0] !== [0, "passed\n", ''] || $results[1][0] === 0 || $results[1][1] !== ''
            || !str_contains($results[1][2], 'no longer active')
            || $read($raceId)['status'] !== 'passed' || $store->stopRequested($raceId)) {
            throw new RuntimeException('Finalization did not win the run-row race against the stop requester.');
        }
    } finally {
        unset($worker);
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($workers as $worker) {
            if (is_resource($worker['process'])) {
                $status = proc_get_status($worker['process']);
                if ($status['running']) {
                    proc_terminate($worker['process']);
                }
                foreach ([1, 2] as $pipe) {
                    if (is_resource($worker['pipes'][$pipe])) {
                        fclose($worker['pipes'][$pipe]);
                    }
                }
                proc_close($worker['process']);
            }
        }
    }

    $raceId = $queue();
    $claim = $claimRun($raceId);
    $expect(RuntimeException::class, 'without all scenario steps', static fn () => $recorder->finishAfterCleanup($raceId, $claim));
    if ($read($raceId)['status'] !== 'running') {
        throw new RuntimeException('Rejected cleaned pass changed the run.');
    }
    $store->requestStop($raceId, 42);
    if ($recorder->finishAfterCleanup($raceId, $claim) !== 'cancelled'
        || $read($raceId)['status'] !== 'cancelled') {
        throw new RuntimeException('A stopped run with incomplete steps was not cancelled.');
    }
    $expect(RuntimeException::class, 'transition is no longer valid', static fn () => $recorder->finishAfterCleanup($raceId, $claim));
    $expect(RuntimeException::class, 'no longer active', static fn () => $store->requestStop($raceId, 99));
    $raceId = $queue();
    $claim = $claimRun($raceId);
    foreach (['quote', 'confirm', 'accept', 'ready', 'handoff'] as $step) {
        $store->recordStep($raceId, $step, 'passed', $claim);
    }
    if ($recorder->finishAfterCleanup($raceId, $claim) !== 'passed' || $read($raceId)['status'] !== 'passed') {
        throw new RuntimeException('A completed cleaned run did not pass.');
    }
    $expect(RuntimeException::class, 'no longer active', static fn () => $store->requestStop($raceId, 42));
    $expect(InvalidArgumentException::class, 'run ID', static fn () => $recorder->finishAfterCleanup('invalid'));
    $raceId = $queue();
    $claim = $claimRun($raceId);
    foreach (['quote', 'confirm', 'accept', 'ready', 'handoff'] as $step) {
        $store->recordStep($raceId, $step, $step === 'confirm' ? 'failed' : 'passed', $claim);
    }
    $expect(RuntimeException::class, 'incomplete or failed', static fn () => $recorder->finishAfterCleanup($raceId, $claim));
    if ($read($raceId)['status'] !== 'running') {
        throw new RuntimeException('A failed step was accepted as a cleaned pass.');
    }
    $store->finish($raceId, 'failed', $claim);

    $raceId = $queue();
    $workers = [];
    $db->beginTransaction();
    try {
        $lock = $db->prepare('SELECT id FROM holodeck_runs WHERE id = ? FOR UPDATE');
        $lock->execute([$raceId]);
        foreach ([42, 99] as $requester) {
            $process = proc_open(
                [PHP_BINARY, '/probe/tests/fixtures/holodeck-event-worker.php', $raceId, 'request-stop', 'stop-race', (string) $requester],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes
            );
            if (!is_resource($process)) {
                throw new RuntimeException('Unable to start concurrent stop requester.');
            }
            fclose($pipes[0]);
            $workers[] = ['process' => $process, 'pipes' => $pipes, 'requester' => $requester];
            stream_set_timeout($pipes[1], 10);
            stream_set_timeout($pipes[2], 10);
            $ready = fgets($pipes[1]);
            if (!is_string($ready) || !preg_match('/^ready:(\d+)\s*$/D', $ready, $match)) {
                throw new RuntimeException('Concurrent stop requester did not become ready.');
            }
            $workers[count($workers) - 1]['connection'] = (int) $match[1];
        }
        $deadline = microtime(true) + 10;
        do {
            $waiting = [];
            foreach ($db->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $sql = (string) $row['Info'];
                if (str_contains($sql, 'holodeck_runs') && str_contains($sql, 'FOR UPDATE')) {
                    $waiting[] = (int) $row['Id'];
                }
            }
            if (in_array($workers[0]['connection'], $waiting, true)
                && in_array($workers[1]['connection'], $waiting, true)) {
                break;
            }
            usleep(50000);
        } while (microtime(true) < $deadline);
        if (!in_array($workers[0]['connection'], $waiting, true)
            || !in_array($workers[1]['connection'], $waiting, true)) {
            throw new RuntimeException('Concurrent stop requesters did not reach the locked run.');
        }
        $db->commit();
        $outcomes = [];
        foreach ($workers as &$worker) {
            $output = stream_get_contents($worker['pipes'][1]);
            $stdoutTimedOut = stream_get_meta_data($worker['pipes'][1])['timed_out'];
            $error = stream_get_contents($worker['pipes'][2]);
            $stderrTimedOut = stream_get_meta_data($worker['pipes'][2])['timed_out'];
            if ($stdoutTimedOut || $stderrTimedOut) {
                throw new RuntimeException('Concurrent stop requester timed out.');
            }
            fclose($worker['pipes'][1]);
            fclose($worker['pipes'][2]);
            $exit = proc_close($worker['process']);
            $worker['process'] = null;
            if ($exit !== 0 || $error !== '' || !in_array($output, ["created\n", "existing\n"], true)) {
                throw new RuntimeException('Concurrent stop requester failed: ' . $error);
            }
            $outcomes[$worker['requester']] = trim($output);
        }
        unset($worker);
        $created = array_keys($outcomes, 'created', true);
        $existing = array_keys($outcomes, 'existing', true);
        $stopRow->execute([$raceId]);
        $stored = $stopRow->fetch(PDO::FETCH_ASSOC);
        if (count($created) !== 1 || count($existing) !== 1
            || ($stored['requested_by'] ?? null) !== 'user:' . $created[0]
            || ($stored['requested_at'] ?? null) === null || $read($raceId)['status'] !== 'queued') {
            throw new RuntimeException('Concurrent stop requests did not preserve the first requester.');
        }
    } finally {
        unset($worker);
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($workers as $worker) {
            if (is_resource($worker['process'])) {
                $status = proc_get_status($worker['process']);
                if ($status['running']) {
                    proc_terminate($worker['process']);
                }
                foreach ([1, 2] as $pipe) {
                    if (is_resource($worker['pipes'][$pipe])) {
                        fclose($worker['pipes'][$pipe]);
                    }
                }
                proc_close($worker['process']);
            }
        }
    }
    $store->finish($raceId, 'cancelled');

    $before = (int) $db->query('SELECT COUNT(*) FROM holodeck_runs')->fetchColumn();
    $expect(InvalidArgumentException::class, 'Unknown Holodeck scenario', static fn () => $store->queue('other', '1', 'walk-in-cash-v1', [], 'holodeck-test-run', 42));
    $expect(InvalidArgumentException::class, 'seed or parameters', static fn () => $store->queue('walk-in-cash', '1', 'walk-in-cash-v1', ['extra' => 'value'], 'holodeck-test-run', 42));
    $expect(InvalidArgumentException::class, 'project identity', static fn () => $store->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], '../shared', 42));
    $expect(InvalidArgumentException::class, 'initiating user', static fn () => $store->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], 'holodeck-test-run', 0));
    $expect(InvalidArgumentException::class, 'run ID', static fn () => $store->start('bad'));
    $expect(InvalidArgumentException::class, 'terminal status', static fn () => $store->finish(str_repeat('b', 32), 'running'));
    if ((int) $db->query('SELECT COUNT(*) FROM holodeck_runs')->fetchColumn() !== $before) {
        throw new RuntimeException('Rejected run input changed the database.');
    }

    $db->exec("SET time_zone = '+08:00'");
    $id = $queue();
    $run = $read($id);
    if (!preg_match('/^[a-f0-9]{32}$/D', $id) || $run['status'] !== 'queued'
        || $run['scenario_id'] !== 'walk-in-cash' || $run['scenario_version'] !== '1'
        || $run['seed'] !== 'walk-in-cash-v1' || $run['parameters'] !== '{}'
        || $run['environment_id'] !== 'holodeck-test-run' || $run['initiated_by'] !== 'user:42'
        || $run['started_at'] !== null || $run['finished_at'] !== null) {
        throw new RuntimeException('Unexpected queued run.');
    }
    $independentRead = $other->prepare('SELECT status FROM holodeck_runs WHERE id = ?');
    $independentRead->execute([$id]);
    if ($independentRead->fetchColumn() !== 'queued') {
        throw new RuntimeException('Queued run was not committed.');
    }
    $timestamp = $db->prepare('SELECT ABS(TIMESTAMPDIFF(SECOND, created_at, UTC_TIMESTAMP())) FROM holodeck_runs WHERE id = ?');
    $timestamp->execute([$id]);
    if ((int) $timestamp->fetchColumn() > 5) {
        throw new RuntimeException('Run timestamp is not UTC.');
    }
    $expect(RuntimeException::class, 'transition is no longer valid', static fn () => $store->finish($id, 'passed'));
    $store->start($id);
    $running = $read($id);
    if ($running['status'] !== 'running' || $running['started_at'] === null || $running['finished_at'] !== null) {
        throw new RuntimeException('Unexpected running state.');
    }
    $expect(RuntimeException::class, 'transition is no longer valid', static fn () => $competitor->start($id));
    $competitor->finish($id, 'failed');
    $failed = $read($id);
    if ($failed['status'] !== 'failed' || $failed['started_at'] !== $running['started_at'] || $failed['finished_at'] === null) {
        throw new RuntimeException('Unexpected finished state.');
    }
    $expect(RuntimeException::class, 'transition is no longer valid', static fn () => $store->finish($id, 'passed'));
    if ($read($id) !== $failed) {
        throw new RuntimeException('A rejected transition changed the finished run.');
    }
    foreach (['passed', 'failed', 'cancelled', 'infrastructure_error'] as $status) {
        $runId = $queue();
        $store->start($runId);
        if ($status === 'passed') {
            foreach (['quote', 'confirm', 'accept', 'ready', 'handoff'] as $step) {
                $store->recordStep($runId, $step, 'passed');
            }
        }
        $store->finish($runId, $status);
        if ($read($runId)['status'] !== $status) {
            throw new RuntimeException('Terminal run status was not recorded.');
        }
        $expect(RuntimeException::class, 'no longer active', static fn () => $store->requestStop($runId, 42));
    }
    $steps = ['quote', 'confirm', 'accept', 'ready', 'handoff'];
    $incomplete = $queue();
    $store->start($incomplete);
    $expect(RuntimeException::class, 'all scenario steps', static fn () => $store->finish($incomplete, 'passed'));
    $store->recordStep($incomplete, 'quote', 'passed');
    $expect(RuntimeException::class, 'all scenario steps', static fn () => $store->finish($incomplete, 'passed'));
    $incompleteRead = $read($incomplete);
    if ($incompleteRead['status'] !== 'running' || $incompleteRead['finished_at'] !== null || $db->inTransaction()) {
        throw new RuntimeException('Rejected success changed the run or left a transaction open.');
    }
    foreach (array_slice($steps, 1) as $step) {
        $store->recordStep($incomplete, $step, 'passed');
    }
    $store->finish($incomplete, 'passed');
    foreach (['failed', 'wrong-order', 'duplicate', 'extra'] as $case) {
        $runId = $queue();
        $store->start($runId);
        $caseSteps = $steps;
        if ($case === 'wrong-order') {
            [$caseSteps[0], $caseSteps[1]] = [$caseSteps[1], $caseSteps[0]];
        } elseif ($case === 'duplicate') {
            $caseSteps[4] = 'ready';
        } elseif ($case === 'extra') {
            $caseSteps[] = 'quote';
        }
        foreach ($caseSteps as $index => $step) {
            $store->recordStep($runId, $step, $case === 'failed' && $index === 2 ? 'failed' : 'passed');
        }
        $expect(RuntimeException::class, 'cannot pass', static fn () => $store->finish($runId, 'passed'));
        if ($read($runId)['status'] !== 'running' || $db->inTransaction()) {
            throw new RuntimeException('Rejected success did not preserve the running state.');
        }
        $store->finish($runId, 'failed');
    }
    $corruptRun = $queue();
    $store->start($corruptRun);
    foreach ($steps as $step) {
        $store->recordStep($corruptRun, $step, 'passed');
    }
    $corrupt = $db->prepare('UPDATE holodeck_events SET sequence_number = 6 WHERE run_id = ? AND sequence_number = 5');
    $corrupt->execute([$corruptRun]);
    $expect(RuntimeException::class, 'cannot pass', static fn () => $store->finish($corruptRun, 'passed'));
    $db->prepare('UPDATE holodeck_runs SET parameters = ? WHERE id = ?')->execute(['[]', $corruptRun]);
    $expect(RuntimeException::class, 'Invalid recorded Holodeck scenario parameters', static fn () => $store->finish($corruptRun, 'passed'));
    $store->finish($corruptRun, 'infrastructure_error');
    foreach (['cancelled', 'infrastructure_error'] as $status) {
        $runId = $queue();
        $store->finish($runId, $status);
        $run = $read($runId);
        if ($run['status'] !== $status || $run['started_at'] !== null || $run['finished_at'] === null) {
            throw new RuntimeException('Queued run termination was not recorded.');
        }
        $expect(RuntimeException::class, 'transition is no longer valid', static fn () => $store->start($runId));
    }
    $expect(RuntimeException::class, 'transition is no longer valid', static fn () => $store->start(str_repeat('f', 32)));
    $db->beginTransaction();
    try {
        $expect(RuntimeException::class, 'autocommit and no active transaction', $queue);
        $expect(RuntimeException::class, 'autocommit and no active transaction', static fn () => $store->start($id));
    } finally {
        $db->rollBack();
    }
    $db->setAttribute(PDO::ATTR_AUTOCOMMIT, false);
    try {
        $expect(RuntimeException::class, 'autocommit and no active transaction', $queue);
    } finally {
        $db->setAttribute(PDO::ATTR_AUTOCOMMIT, true);
    }
    $db->exec('USE information_schema');
    try {
        $expect(RuntimeException::class, 'Unexpected Holodeck results database or account', $queue);
        $expect(RuntimeException::class, 'Unexpected Holodeck results database or account', static fn () => $store->start($id));
    } finally {
        $db->exec('USE holodeck_results');
    }
    $root = new PDO(
        'mysql:unix_socket=/var/run/holodeck-results/mysqld.sock;dbname=holodeck_results',
        'root',
        'holodeck-isolated-root-only',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $expect(RuntimeException::class, 'Unexpected Holodeck results database or account', static fn () => new RunStore($root));
    $eventRun = $queue();
    $expect(InvalidArgumentException::class, 'run ID', static fn () => $store->recordStep('invalid', 'quote', 'passed'));
    $expect(InvalidArgumentException::class, 'step status', static fn () => $store->recordStep($eventRun, 'quote', 'running'));
    $expect(RuntimeException::class, 'not found or not running', static fn () => $store->recordStep($eventRun, 'quote', 'passed'));
    $expect(RuntimeException::class, 'not found or not running', static fn () => $store->recordStep(str_repeat('f', 32), 'quote', 'passed'));
    $store->start($eventRun);
    $expect(InvalidArgumentException::class, 'scenario step', static fn () => $store->recordStep($eventRun, 'unknown', 'passed'));
    $corrupt = $db->prepare('UPDATE holodeck_runs SET parameters = ? WHERE id = ?');
    $corrupt->execute(['[]', $eventRun]);
    $expect(RuntimeException::class, 'Invalid recorded Holodeck scenario parameters', static fn () => $store->recordStep($eventRun, 'quote', 'passed'));
    $corrupt->execute(['{"extra":"value"}', $eventRun]);
    $expect(InvalidArgumentException::class, 'seed or parameters', static fn () => $store->recordStep($eventRun, 'quote', 'passed'));
    $corrupt->execute(['{}', $eventRun]);
    $db->exec("SET time_zone = '+08:00'");
    if ($store->recordStep($eventRun, 'quote', 'passed') !== 1
        || $competitor->recordStep($eventRun, 'confirm', 'failed') !== 2) {
        throw new RuntimeException('Unexpected event sequence.');
    }
    $query = $db->prepare('SELECT * FROM holodeck_events WHERE run_id = ? ORDER BY sequence_number');
    $query->execute([$eventRun]);
    $events = $query->fetchAll(PDO::FETCH_ASSOC);
    if (count($events) !== 2 || $events[0]['step_id'] !== 'quote' || $events[0]['status'] !== 'passed'
        || $events[0]['event_type'] !== 'step' || $events[0]['message'] !== 'Step passed.'
        || $events[1]['step_id'] !== 'confirm' || $events[1]['status'] !== 'failed'
        || $events[1]['message'] !== 'Step failed.' || $events[1]['expected'] !== null || $events[1]['actual'] !== null) {
        throw new RuntimeException('Unexpected recorded event.');
    }
    $query = $db->prepare('SELECT ABS(TIMESTAMPDIFF(SECOND, occurred_at, UTC_TIMESTAMP())) FROM holodeck_events WHERE run_id = ? AND sequence_number = 1');
    $query->execute([$eventRun]);
    if ((int) $query->fetchColumn() > 5) {
        throw new RuntimeException('Event timestamp is not UTC.');
    }
    $root->exec("CREATE TRIGGER holodeck_event_test_failure BEFORE INSERT ON holodeck_events
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'event rollback test'");
    try {
        $expect(PDOException::class, 'event rollback test', static fn () => $store->recordStep($eventRun, 'ready', 'passed'));
    } finally {
        $root->exec('DROP TRIGGER holodeck_event_test_failure');
    }
    if ($db->inTransaction() || $store->recordStep($eventRun, 'ready', 'passed') !== 3) {
        throw new RuntimeException('Event failure did not roll back cleanly.');
    }
    $passRace = $queue();
    $store->start($passRace);
    foreach ($steps as $step) {
        $store->recordStep($passRace, $step, 'passed');
    }
    $db->beginTransaction();
    $lock = $db->prepare('SELECT id FROM holodeck_runs WHERE id = ? FOR UPDATE');
    $lock->execute([$passRace]);
    $process = proc_open([PHP_BINARY, '/probe/tests/fixtures/holodeck-event-worker.php', $passRace, 'finish-passed'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        $db->rollBack();
        throw new RuntimeException('Unable to start pass transition worker.');
    }
    fclose($pipes[0]);
    try {
        usleep(300000);
        $insert = $db->prepare(
            "INSERT INTO holodeck_events (id, run_id, sequence_number, occurred_at, step_id, event_type, status, message)
             VALUES (?, ?, 6, UTC_TIMESTAMP(), 'quote', 'step', 'failed', 'Step failed.')"
        );
        $insert->execute([bin2hex(random_bytes(16)), $passRace]);
        $db->commit();
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) === 0 || !str_contains($error, 'cannot pass') || $output !== ''
        || $read($passRace)['status'] !== 'running') {
        throw new RuntimeException('A concurrent failed event allowed a passed result.');
    }
    $store->finish($passRace, 'failed');
    $workers = [];
    foreach ([1, 2] as $worker) {
        $process = proc_open([PHP_BINARY, '/probe/tests/fixtures/holodeck-event-worker.php', $eventRun],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start event worker.');
        }
        fclose($pipes[0]);
        $workers[] = [$process, $pipes];
    }
    $sequences = [];
    foreach ($workers as [$process, $pipes]) {
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            throw new RuntimeException('Concurrent event worker failed: ' . $error);
        }
        $sequences[] = (int) trim($output);
    }
    sort($sequences);
    if ($sequences !== [4, 5]) {
        throw new RuntimeException('Concurrent events were not serialized.');
    }
    $raceRun = $queue();
    $store->start($raceRun);
    $db->beginTransaction();
    $locked = $db->prepare('SELECT id FROM holodeck_runs WHERE id = ? FOR UPDATE');
    $locked->execute([$raceRun]);
    $process = proc_open([PHP_BINARY, '/probe/tests/fixtures/holodeck-event-worker.php', $raceRun],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        $db->rollBack();
        throw new RuntimeException('Unable to start transition race worker.');
    }
    fclose($pipes[0]);
    try {
        usleep(300000);
        $finish = $db->prepare("UPDATE holodeck_runs SET status = 'failed', finished_at = UTC_TIMESTAMP() WHERE id = ?");
        $finish->execute([$raceRun]);
        $db->commit();
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) === 0 || !str_contains($error, 'not found or not running') || $output !== '') {
        throw new RuntimeException('An event was accepted after a competing terminal transition.');
    }
    $query = $db->prepare('SELECT COUNT(*) FROM holodeck_events WHERE run_id = ?');
    $query->execute([$raceRun]);
    if ((int) $query->fetchColumn() !== 0) {
        throw new RuntimeException('A terminal-transition race left an event.');
    }
    $db->beginTransaction();
    try {
        $expect(RuntimeException::class, 'autocommit and no active transaction', static fn () => $store->recordStep($eventRun, 'quote', 'passed'));
    } finally {
        $db->rollBack();
    }
    $db->exec('USE information_schema');
    try {
        $expect(RuntimeException::class, 'Unexpected Holodeck results database or account', static fn () => $store->recordStep($eventRun, 'quote', 'passed'));
    } finally {
        $db->exec('USE holodeck_results');
    }
    for ($sequence = 6; $sequence <= RunStore::MAX_STEP_EVENTS; $sequence++) {
        if ($store->recordStep($eventRun, 'quote', 'passed') !== $sequence) {
            throw new RuntimeException('Unexpected bounded event sequence.');
        }
    }
    $expect(RuntimeException::class, 'event limit reached', static fn () => $store->recordStep($eventRun, 'quote', 'passed'));
    $store->finish($eventRun, 'failed');
    $expect(RuntimeException::class, 'not found or not running', static fn () => $competitor->recordStep($eventRun, 'quote', 'passed'));
    $query = $db->prepare('SELECT COUNT(*), MIN(sequence_number), MAX(sequence_number) FROM holodeck_events WHERE run_id = ?');
    $query->execute([$eventRun]);
    if (array_map('intval', $query->fetch(PDO::FETCH_NUM)) !== [100, 1, 100]) {
        throw new RuntimeException('Unexpected final event count.');
    }
    echo "run lifecycle verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
