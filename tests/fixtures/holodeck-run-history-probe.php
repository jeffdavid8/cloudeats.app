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
    $empty = $store->history(2, ['created_at' => '2000-01-01 00:00:00', 'id' => str_repeat('0', 32)]);
    if ($empty !== ['runs' => [], 'next_cursor' => null]) {
        throw new RuntimeException('Unexpected empty history page.');
    }
    foreach ([0, -1, 51] as $limit) {
        $expect(InvalidArgumentException::class, 'page size', static fn () => $store->history($limit));
    }
    foreach ([
        [], ['created_at' => '2100-01-01 00:00:00'], ['id' => str_repeat('a', 32), 'created_at' => '2100-02-29 00:00:00'],
        ['id' => str_repeat('a', 32), 'created_at' => '2100-01-01 24:00:00'],
        ['id' => 'bad', 'created_at' => '2100-01-01 00:00:00'],
        ['id' => str_repeat('a', 32), 'created_at' => '2100-01-01 00:00:00', 'extra' => 'value'],
        ['id' => [], 'created_at' => '2100-01-01 00:00:00'],
    ] as $cursor) {
        $expect(InvalidArgumentException::class, 'history cursor', static fn () => $store->history(2, $cursor));
    }

    $ids = [];
    $timestamp = $db->prepare('UPDATE holodeck_runs SET created_at = ? WHERE id = ?');
    for ($i = 0; $i < 5; $i++) {
        $id = $store->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], 'holodeck-test-history', 42);
        $timestamp->execute([$i < 4 ? '2100-01-01 00:00:00' : '2099-12-31 23:59:59', $id]);
        $ids[] = $id;
    }
    $tieIds = array_slice($ids, 0, 4);
    rsort($tieIds, SORT_STRING);
    $expectedIds = [...$tieIds, $ids[4]];
    $store->requestStop($expectedIds[0], 42);
    $store->requestStop($expectedIds[0], 99);
    $first = $store->history(2);
    $recorderDb = new PDO(
        'mysql:unix_socket=/var/run/holodeck-results/mysqld.sock;dbname=holodeck_results',
        'holodeck_recorder',
        'holodeck-recorder-fixture-only',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $recorder = new RunStore($recorderDb, true);
    if ($recorder->history(2) !== $first) {
        throw new RuntimeException('Restricted recorder saw a different stop request or history page.');
    }
    if (array_keys($first) !== ['runs', 'next_cursor'] || count($first['runs']) !== 2
        || array_column($first['runs'], 'id') !== array_slice($expectedIds, 0, 2)
        || array_keys($first['runs'][0]) !== ['id', 'scenario_id', 'scenario_version', 'seed', 'environment_id', 'initiated_by', 'status', 'created_at', 'started_at', 'finished_at', 'failure_codes', 'stop_request']
        || ($first['runs'][0]['stop_request']['requested_by'] ?? null) !== 'user:42'
        || ($first['runs'][0]['stop_request']['requested_at'] ?? null) === null
        || $first['runs'][0]['status'] !== 'queued' || $first['runs'][1]['stop_request'] !== null
        || $first['next_cursor'] !== ['created_at' => '2100-01-01 00:00:00', 'id' => $expectedIds[1]]
        || str_contains(json_encode($first, JSON_THROW_ON_ERROR), 'parameters')) {
        throw new RuntimeException('Unexpected first history page.');
    }
    $laterId = $store->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], 'holodeck-test-history', 42);
    $timestamp->execute(['2101-01-01 00:00:00', $laterId]);
    $second = $store->history(2, $first['next_cursor']);
    if (array_column($second['runs'], 'id') !== array_slice($expectedIds, 2, 2)
        || $second['next_cursor'] !== ['created_at' => '2100-01-01 00:00:00', 'id' => $expectedIds[3]]) {
        throw new RuntimeException('History pagination lost or duplicated tied timestamps.');
    }
    $third = $store->history(2, $second['next_cursor']);
    if ($third['runs'][0]['id'] !== $expectedIds[4]) {
        throw new RuntimeException('History pagination lost the older timestamp.');
    }
    $all = $store->history(50);
    if (count($all['runs']) !== 7 || $all['runs'][0]['id'] !== $laterId || $all['next_cursor'] !== null) {
        throw new RuntimeException('Unexpected bounded history listing.');
    }
    $last = $store->history(50, ['created_at' => '2026-11-16 12:00:00', 'id' => str_repeat('a', 32)]);
    if ($last !== ['runs' => [], 'next_cursor' => null]) {
        throw new RuntimeException('Unexpected final history page.');
    }

    $db->beginTransaction();
    try {
        $expect(RuntimeException::class, 'autocommit and no active transaction', static fn () => $store->history());
    } finally {
        $db->rollBack();
    }
    $db->exec('USE information_schema');
    try {
        $expect(RuntimeException::class, 'Unexpected Holodeck results database or account', static fn () => $store->history());
    } finally {
        $db->exec('USE holodeck_results');
    }
    $update = $db->prepare('UPDATE holodeck_runs SET parameters = ? WHERE id = ?');
    $update->execute(['{"private":"value"}', $laterId]);
    $expect(InvalidArgumentException::class, 'seed or parameters', static fn () => $store->history(2));
    $update->execute(['{}', $laterId]);
    $update = $db->prepare('UPDATE holodeck_stop_requests SET requested_by = ? WHERE run_id = ?');
    $update->execute(['invalid', $expectedIds[0]]);
    $expect(RuntimeException::class, 'Invalid recorded Holodeck stop request', static fn () => $store->history(50));
    $expect(RuntimeException::class, 'Invalid recorded Holodeck stop request', static fn () => $recorder->history(50));
    $update->execute(['user:42', $expectedIds[0]]);

    echo "run history verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
