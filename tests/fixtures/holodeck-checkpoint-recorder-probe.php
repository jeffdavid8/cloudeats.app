<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/RunStore.php';
require_once '/probe/holodeck/ResultsDatabase.php';
require_once '/probe/tests/fixtures/holodeck-checkpoint-recording.php';

try {
    if ($argc !== 4) {
        throw new InvalidArgumentException('Invalid checkpoint recorder probe input.');
    }
    HolodeckCheckpointRecording::validate($argv[1], $argv[2], $argv[3]);
    $db = ResultsDatabase::connect();
    $store = new RunStore($db);
    $queue = static fn (): string => $store->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], $argv[1], 1);
    HolodeckCheckpointRecording::record($db, $store, $argv[1], $queue(), $queue());
    echo "checkpoint recording verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
