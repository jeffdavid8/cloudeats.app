<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/ResultsDatabase.php';
require_once '/probe/holodeck/DatabaseGrantInspector.php';

try {
    ResultsDatabase::connect();
    $root = new PDO(
        'mysql:unix_socket=/var/run/holodeck-results/mysqld.sock;dbname=holodeck_results',
        'root',
        'holodeck-isolated-root-only',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $root->exec("CREATE USER 'holodeck_recorder'@'localhost' IDENTIFIED BY 'holodeck-recorder-fixture-only'");
    $root->exec("GRANT SELECT, UPDATE (failure_codes, finished_at, started_at, status, worker_claim) ON holodeck_results.holodeck_runs TO 'holodeck_recorder'@'localhost'");
    $root->exec("GRANT SELECT, INSERT ON holodeck_results.holodeck_events TO 'holodeck_recorder'@'localhost'");
    $root->exec("GRANT SELECT, INSERT ON holodeck_results.holodeck_container_receipts TO 'holodeck_recorder'@'localhost'");
    $root->exec("GRANT SELECT, INSERT ON holodeck_results.holodeck_resource_intents TO 'holodeck_recorder'@'localhost'");
    $root->exec("GRANT SELECT ON holodeck_results.holodeck_stop_requests TO 'holodeck_recorder'@'localhost'");
    $recorder = new PDO(
        'mysql:unix_socket=/var/run/holodeck-results/mysqld.sock;dbname=holodeck_results',
        'holodeck_recorder',
        'holodeck-recorder-fixture-only',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    DatabaseGrantInspector::verifyRecorder($recorder);
    foreach ([$root, ResultsDatabase::connect()] as $other) {
        try {
            DatabaseGrantInspector::verifyRecorder($other);
            throw new LogicException('A different account was accepted for recorder grant inspection.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Unexpected Holodeck recorder grant identity or roles.') {
                throw $exception;
            }
        }
    }
    $recorder->exec('USE information_schema');
    try {
        try {
            DatabaseGrantInspector::verifyRecorder($recorder);
            throw new LogicException('A different schema was accepted for recorder grant inspection.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Unexpected Holodeck recorder grant identity or roles.') {
                throw $exception;
            }
        }
    } finally {
        $recorder->exec('USE holodeck_results');
    }
    $recorder->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
    try {
        try {
            DatabaseGrantInspector::verifyRecorder($recorder);
            throw new LogicException('Non-throwing PDO error mode was accepted.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Holodeck grant inspection requires MySQL and PDO exception mode.') {
                throw $exception;
            }
        }
    } finally {
        $recorder->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }
    $root->exec("CREATE ROLE 'holodeck_recorder_test_role'@'%'");
    try {
        $account = "'holodeck_recorder'@'localhost'";
        $changes = [
            ["GRANT INSERT ON holodeck_results.holodeck_runs TO " . $account, "REVOKE INSERT ON holodeck_results.holodeck_runs FROM " . $account],
            ["GRANT UPDATE (environment_id) ON holodeck_results.holodeck_runs TO " . $account, "REVOKE UPDATE (environment_id) ON holodeck_results.holodeck_runs FROM " . $account],
            ["GRANT UPDATE ON holodeck_results.holodeck_events TO " . $account, "REVOKE UPDATE ON holodeck_results.holodeck_events FROM " . $account],
            ["GRANT UPDATE ON holodeck_results.holodeck_resource_intents TO " . $account, "REVOKE UPDATE ON holodeck_results.holodeck_resource_intents FROM " . $account],
            ["GRANT UPDATE ON holodeck_results.holodeck_container_receipts TO " . $account, "REVOKE UPDATE ON holodeck_results.holodeck_container_receipts FROM " . $account],
            ["GRANT INSERT ON holodeck_results.holodeck_stop_requests TO " . $account, "REVOKE INSERT ON holodeck_results.holodeck_stop_requests FROM " . $account],
            ["GRANT SELECT ON holodeck_results.mb_schema_migrations TO " . $account, "REVOKE SELECT ON holodeck_results.mb_schema_migrations FROM " . $account],
            ["GRANT PROCESS ON *.* TO " . $account, "REVOKE PROCESS ON *.* FROM " . $account],
            ["GRANT 'holodeck_recorder_test_role'@'%' TO " . $account, "REVOKE 'holodeck_recorder_test_role'@'%' FROM " . $account],
        ];
        foreach ($changes as [$grant, $revoke]) {
            $root->exec($grant);
            try {
                try {
                    DatabaseGrantInspector::verifyRecorder($recorder);
                    throw new LogicException('An expanded recorder grant was accepted: ' . $grant);
                } catch (RuntimeException $exception) {
                    if ($exception->getMessage() !== 'Unexpected Holodeck recorder grants.') {
                        throw $exception;
                    }
                }
                if (str_starts_with($grant, "GRANT 'holodeck_recorder_test_role'")) {
                    $recorder->exec("SET ROLE 'holodeck_recorder_test_role'@'%'");
                    try {
                        try {
                            DatabaseGrantInspector::verifyRecorder($recorder);
                            throw new LogicException('An active recorder role was accepted.');
                        } catch (RuntimeException $exception) {
                            if ($exception->getMessage() !== 'Unexpected Holodeck recorder grant identity or roles.') {
                                throw $exception;
                            }
                        }
                    } finally {
                        $recorder->exec('SET ROLE NONE');
                    }
                }
            } finally {
                $root->exec($revoke);
            }
            DatabaseGrantInspector::verifyRecorder($recorder);
        }
    } finally {
        $root->exec("DROP ROLE 'holodeck_recorder_test_role'@'%'");
    }
    echo "restricted recorder provisioned\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
