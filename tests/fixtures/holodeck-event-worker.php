<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/RunStore.php';

try {
    if (in_array($argv[3] ?? '', ['restricted', 'restricted-stop-race'], true)) {
        $db = new PDO(
            'mysql:unix_socket=/var/run/holodeck-results/mysqld.sock;dbname=holodeck_results',
            'holodeck_recorder',
            'holodeck-recorder-fixture-only',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $db->exec('SET SESSION innodb_lock_wait_timeout = ' . (($argv[3] ?? '') === 'restricted' ? '2' : '10'));
        $store = new RunStore($db, true);
        echo ($argv[3] ?? '') === 'restricted-stop-race'
            ? 'ready:' . $db->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n" : "ready\n";
        flush();
    } else {
        require_once '/probe/holodeck/ResultsDatabase.php';
        $db = ResultsDatabase::connect();
        $store = new RunStore($db);
        if (($argv[3] ?? '') === 'stop-race') {
            echo 'ready:' . $db->query('SELECT CONNECTION_ID()')->fetchColumn() . "\n";
            flush();
        }
    }
    if (($argv[2] ?? '') === 'claim-and-wait') {
        require_once '/probe/holodeck/WorkerRunStore.php';
        $worker = new WorkerRunStore($store, $argv[4]);
        $worker->read($argv[1]);
        $worker->start($argv[1]);
        $worker->reserveResourceIntent($argv[1], 'application');
        $worker->recordContainerReceipt($argv[1], 'application', str_repeat('c', 64));
        echo "claimed\n";
        flush();
        sleep(15);
        throw new RuntimeException('Crash fixture was not terminated.');
    } elseif (($argv[2] ?? '') === 'start') {
        $store->start($argv[1]);
        echo "started\n";
    } elseif (($argv[2] ?? '') === 'finish-passed') {
        $store->finish($argv[1], 'passed', in_array($argv[3] ?? '', ['restricted', 'restricted-stop-race'], true) ? ($argv[4] ?? null) : null);
        echo "passed\n";
    } elseif (($argv[2] ?? '') === 'finish-after-cleanup') {
        echo $store->finishAfterCleanup($argv[1], in_array($argv[3] ?? '', ['restricted', 'restricted-stop-race'], true) ? ($argv[4] ?? null) : null) . "\n";
    } elseif (($argv[2] ?? '') === 'request-stop') {
        echo $store->requestStop($argv[1], (int) $argv[4]) ? "created\n" : "existing\n";
    } else {
        echo $store->recordStep($argv[1], 'quote', 'passed', in_array($argv[3] ?? '', ['restricted', 'restricted-stop-race'], true) ? ($argv[4] ?? null) : null) . "\n";
    }
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
