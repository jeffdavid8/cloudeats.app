<?php

define('MB_RUNNING', true);

require_once '/probe/holodeck/ResultsSchema.php';
require_once '/probe/holodeck/ImitationSchema.php';

try {
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    $socket = '/var/run/holodeck-results/mysqld.sock';
    $db = ResultsDatabase::connect();
    $root = new PDO('mysql:unix_socket=' . $socket . ';dbname=holodeck_results', 'root', 'holodeck-isolated-root-only', $options);
    $imitation = new PDO('mysql:unix_socket=/var/run/holodeck-imitation/mysqld.sock;dbname=holodeck_imitation', 'holodeck_imitation', 'holodeck-isolated-fixture-only', $options);

    foreach ([$root, $imitation] as $wrong) {
        try {
            ResultsSchema::migrate($wrong);
            throw new LogicException('A different results database or account was accepted.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Unexpected Holodeck results database or account.') {
                throw $exception;
            }
        }
    }
    $db->exec('USE information_schema');
    try {
        ResultsSchema::migrate($db);
        throw new LogicException('A different selected database was accepted.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Unexpected Holodeck results database or account.') {
            throw $exception;
        }
    }
    $db->exec('USE holodeck_results');
    try {
        ImitationSchema::migrate($db);
        throw new LogicException('The results database was accepted as an imitation database.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Unexpected Holodeck imitation database or account.') {
            throw $exception;
        }
    }
    if ((int) $db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn() !== 0) {
        throw new RuntimeException('Imitation setup or an identity rejection modified the results database.');
    }
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
    try {
        ResultsSchema::migrate($db);
        throw new LogicException('A non-throwing PDO error mode was accepted.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Holodeck results schema requires PDO exception mode.') {
            throw $exception;
        }
    } finally {
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }
    $db->exec('CREATE TABLE holodeck_runs (id CHAR(32) PRIMARY KEY)');
    try {
        ResultsSchema::migrate($db);
        throw new LogicException('An untracked results table was accepted.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'use baseline adoption instead')) {
            throw $exception;
        }
    }
    if ((int) $db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn() !== 1) {
        throw new RuntimeException('Rejected baseline initialization changed the database.');
    }
    $db->exec('DROP TABLE holodeck_runs');

    if (ResultsSchema::migrate($db) !== ['20261116230000_baseline', '20261117100000_stop_requests', '20261117113000_worker_failures', '20261117140000_worker_claims', '20261117150000_resource_intents', '20261117160000_container_receipts']) {
        throw new RuntimeException('Unexpected results migration result.');
    }
    $migration = require '/probe/holodeck/migrations/20261117140000_worker_claims.php';
    $migration['verify']($db);
    $migration = require '/probe/holodeck/migrations/20261117150000_resource_intents.php';
    $migration['verify']($db);
    $migration = require '/probe/holodeck/migrations/20261117160000_container_receipts.php';
    $migration['verify']($db);
    $db->exec("INSERT INTO holodeck_runs
        (id, scenario_id, scenario_version, seed, parameters, environment_id, initiated_by, status, created_at)
        VALUES ('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'walk-in-cash', '1', 'walk-in-cash-v1', '{}', 'holodeck-test-schema', 'user:1', 'queued', '2026-11-16 12:00:00')");
    if (ResultsSchema::migrate($db) !== []
        || (int) $db->query('SELECT COUNT(*) FROM holodeck_runs')->fetchColumn() !== 1) {
        throw new RuntimeException('Repeat results migration did not preserve existing data.');
    }
    $checksum = $db->query("SELECT checksum FROM mb_schema_migrations WHERE app = 'holodeck' AND migration = '20261116230000_baseline'")->fetchColumn();
    $db->exec("UPDATE mb_schema_migrations SET checksum = '" . str_repeat('0', 64) . "' WHERE app = 'holodeck' AND migration = '20261116230000_baseline'");
    try {
        ResultsSchema::migrate($db);
        throw new LogicException('A changed migration checksum was accepted.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'has changed')) {
            throw $exception;
        }
    } finally {
        $restore = $db->prepare("UPDATE mb_schema_migrations SET checksum = ? WHERE app = 'holodeck' AND migration = '20261116230000_baseline'");
        $restore->execute([$checksum]);
    }
    if (ResultsSchema::migrate($db) !== []) {
        throw new RuntimeException('Restored results migration history was not accepted.');
    }
    if ((int) $imitation->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('holodeck_runs', 'holodeck_events', 'holodeck_stop_requests', 'holodeck_resource_intents', 'holodeck_container_receipts')")->fetchColumn() !== 0
        || (int) $imitation->query('SELECT COUNT(*) FROM neighborhub_products')->fetchColumn() !== 1) {
        throw new RuntimeException('Results initialization modified the imitation database.');
    }
    echo "results schema verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
