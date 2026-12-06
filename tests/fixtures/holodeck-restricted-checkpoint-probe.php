<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/RunStore.php';
require_once '/probe/holodeck/DatabaseGrantInspector.php';
require_once '/probe/tests/fixtures/holodeck-checkpoint-recording.php';

try {
    if ($argc !== 6) {
        throw new InvalidArgumentException('Invalid checkpoint recorder probe input.');
    }
    HolodeckCheckpointRecording::validate($argv[1], $argv[2], $argv[3]);
    if (!preg_match('/^[a-f0-9]{32}$/D', $argv[4]) || !preg_match('/^[a-f0-9]{32}$/D', $argv[5]) || $argv[4] === $argv[5]) {
        throw new InvalidArgumentException('Invalid checkpoint recorder run IDs.');
    }
    $db = new PDO(
        'mysql:unix_socket=/var/run/holodeck-results/mysqld.sock;dbname=holodeck_results',
        'holodeck_recorder',
        'holodeck-recorder-fixture-only',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    DatabaseGrantInspector::verifyRecorder($db);
    HolodeckCheckpointRecording::record($db, new RunStore($db, true), $argv[1], $argv[4], $argv[5]);
    echo "restricted checkpoint recording verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
