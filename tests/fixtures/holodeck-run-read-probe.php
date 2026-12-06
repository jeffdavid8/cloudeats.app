<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/RunStore.php';
require_once '/probe/holodeck/ResultsDatabase.php';

try {
    $db = ResultsDatabase::connect();
    $store = new RunStore($db);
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
    $queue = static fn (): string => $store->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], 'holodeck-test-read', 42);
    $id = $queue();
    $other = $queue();
    $queued = $store->read($id);
    $definition = ScenarioCatalog::get('walk-in-cash', '1', 'walk-in-cash-v1', []);
    $expectedScenario = ['description' => $definition['description'], 'steps' => $definition['steps']];
    if (array_keys($queued) !== ['run', 'scenario', 'events']
        || array_keys($queued['run']) !== ['id', 'scenario_id', 'scenario_version', 'seed', 'environment_id', 'initiated_by', 'status', 'created_at', 'started_at', 'finished_at', 'failure_codes', 'stop_request']
        || $queued['run']['id'] !== $id || $queued['run']['status'] !== 'queued'
        || $queued['run']['scenario_id'] !== 'walk-in-cash' || $queued['run']['scenario_version'] !== '1'
        || $queued['run']['seed'] !== 'walk-in-cash-v1' || $queued['run']['initiated_by'] !== 'user:42'
        || $queued['run']['environment_id'] !== 'holodeck-test-read'
        || $queued['run']['created_at'] === null || $queued['run']['started_at'] !== null
        || $queued['run']['finished_at'] !== null || $queued['run']['failure_codes'] !== []
        || $queued['run']['stop_request'] !== null || $queued['scenario'] !== $expectedScenario
        || $queued['events'] !== []) {
        throw new RuntimeException('Unexpected queued run read.');
    }
    $store->start($id);
    $store->requestStop($id, 42);
    $store->requestStop($id, 99);
    $store->recordStep($id, 'quote', 'passed');
    $store->recordStep($id, 'confirm', 'failed');
    $store->start($other);
    $store->recordStep($other, 'handoff', 'passed');
    $update = $db->prepare("UPDATE holodeck_events SET message = ?, expected = ?, actual = ? WHERE run_id = ?");
    $update->execute(['private diagnostic', 'private expected', 'private actual', $id]);
    $snapshot = $store->read($id);
    $recorderDb = new PDO(
        'mysql:unix_socket=/var/run/holodeck-results/mysqld.sock;dbname=holodeck_results',
        'holodeck_recorder',
        'holodeck-recorder-fixture-only',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $recorder = new RunStore($recorderDb, true);
    if ($recorder->read($id) !== $snapshot) {
        throw new RuntimeException('Restricted recorder saw a different stop request or run detail.');
    }
    $events = $snapshot['events'];
    if ($snapshot['run']['status'] !== 'running' || $snapshot['run']['started_at'] === null
        || ($snapshot['run']['stop_request']['requested_by'] ?? null) !== 'user:42'
        || ($snapshot['run']['stop_request']['requested_at'] ?? null) === null
        || $snapshot['scenario'] !== $expectedScenario
        || count($events) !== 2
        || array_keys($events[0]) !== ['sequence_number', 'occurred_at', 'step_id', 'event_type', 'status', 'message']
        || $events[0]['sequence_number'] !== 1 || $events[0]['step_id'] !== 'quote'
        || $events[0]['event_type'] !== 'step' || $events[0]['status'] !== 'passed'
        || $events[0]['occurred_at'] === null || $events[0]['message'] !== 'Step passed.'
        || $events[1]['sequence_number'] !== 2 || $events[1]['step_id'] !== 'confirm'
        || $events[1]['status'] !== 'failed' || $events[1]['message'] !== 'Step failed.'
        || str_contains(json_encode($snapshot, JSON_THROW_ON_ERROR), 'private')) {
        throw new RuntimeException('Unexpected run event read.');
    }
    $store->finish($id, 'failed');
    $finished = $store->read($id);
    if ($finished['run']['status'] !== 'failed' || $finished['run']['finished_at'] === null
        || $finished['run']['stop_request'] !== $snapshot['run']['stop_request']
        || $finished['scenario'] !== $expectedScenario || $finished['events'] !== $events) {
        throw new RuntimeException('Finished run read changed events.');
    }
    $expect(InvalidArgumentException::class, 'Invalid Holodeck run ID', static fn () => $store->read('bad'));
    $expect(RuntimeException::class, 'run not found', static fn () => $store->read(str_repeat('f', 32)));
    $db->beginTransaction();
    try {
        $expect(RuntimeException::class, 'autocommit and no active transaction', static fn () => $store->read($id));
    } finally {
        $db->rollBack();
    }
    $db->exec('USE information_schema');
    try {
        $expect(RuntimeException::class, 'Unexpected Holodeck results database or account', static fn () => $store->read($id));
    } finally {
        $db->exec('USE holodeck_results');
    }
    $insert = $db->prepare(
        "INSERT INTO holodeck_events (id, run_id, sequence_number, occurred_at, step_id, event_type, status, message)
         VALUES (?, ?, ?, UTC_TIMESTAMP(), 'quote', 'step', 'passed', 'private')"
    );
    $overflow = $queue();
    for ($i = 1; $i <= RunStore::MAX_STEP_EVENTS + 1; $i++) {
        $insert->execute([bin2hex(random_bytes(16)), $overflow, $i]);
    }
    $expect(RuntimeException::class, 'event limit exceeded', static fn () => $store->read($overflow));
    $delete = $db->prepare('DELETE FROM holodeck_events WHERE run_id = ? AND sequence_number = ?');
    $delete->execute([$overflow, RunStore::MAX_STEP_EVENTS + 1]);
    $bounded = $store->read($overflow);
    if (count($bounded['events']) !== RunStore::MAX_STEP_EVENTS
        || $bounded['events'][99]['sequence_number'] !== 100) {
        throw new RuntimeException('Maximum-sized event read failed.');
    }
    $bad = $queue();
    $insert->execute([bin2hex(random_bytes(16)), $bad, 2]);
    $expect(RuntimeException::class, 'Invalid recorded Holodeck step event', static fn () => $store->read($bad));
    $update = $db->prepare('UPDATE holodeck_events SET sequence_number = 1, event_type = ? WHERE run_id = ?');
    $update->execute(['unexpected', $bad]);
    $expect(RuntimeException::class, 'Invalid recorded Holodeck step event', static fn () => $store->read($bad));
    $update = $db->prepare("UPDATE holodeck_events SET event_type = 'step', step_id = 'unknown-step' WHERE run_id = ?");
    $update->execute([$bad]);
    $expect(RuntimeException::class, 'Invalid recorded Holodeck step event', static fn () => $store->read($bad));
    $corrupt = $queue();
    $update = $db->prepare('UPDATE holodeck_runs SET parameters = ? WHERE id = ?');
    $update->execute(['[]', $corrupt]);
    $expect(RuntimeException::class, 'Invalid recorded Holodeck scenario parameters', static fn () => $store->read($corrupt));
    $update->execute(['{"url":"private"}', $corrupt]);
    $expect(InvalidArgumentException::class, 'seed or parameters', static fn () => $store->read($corrupt));
    $update->execute(['{}', $corrupt]);
    $update = $db->prepare('UPDATE holodeck_runs SET scenario_version = ? WHERE id = ?');
    $update->execute(['unknown', $corrupt]);
    $expect(InvalidArgumentException::class, 'Unknown Holodeck scenario or version', static fn () => $store->read($corrupt));
    $update = $db->prepare('UPDATE holodeck_stop_requests SET requested_by = ? WHERE run_id = ?');
    $update->execute(['invalid', $id]);
    $expect(RuntimeException::class, 'Invalid recorded Holodeck stop request', static fn () => $store->read($id));
    $expect(RuntimeException::class, 'Invalid recorded Holodeck stop request', static fn () => $recorder->read($id));
    $update->execute(['user:42', $id]);
    if ($db->inTransaction()) {
        throw new RuntimeException('Failed read left a transaction open.');
    }
    echo "run read verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
