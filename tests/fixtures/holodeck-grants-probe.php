<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/DatabaseGrantInspector.php';

try {
    foreach (['imitation', 'results'] as $kind) {
        $name = 'holodeck_' . $kind;
        $socket = '/var/run/holodeck-' . $kind . '/mysqld.sock';
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
        $db = new PDO('mysql:unix_socket=' . $socket . ';dbname=' . $name, $name, 'holodeck-isolated-fixture-only', $options);
        $root = new PDO('mysql:unix_socket=' . $socket . ';dbname=' . $name, 'root', 'holodeck-isolated-root-only', $options);
        $account = '`' . $name . '`@`%`';

        DatabaseGrantInspector::verify($db, $kind);
        $db->exec('USE information_schema');
        try {
            try {
                DatabaseGrantInspector::verify($db, $kind);
                throw new LogicException('A different selected database was accepted.');
            } catch (RuntimeException $exception) {
                if ($exception->getMessage() !== 'Unexpected Holodeck database grant identity or roles.') {
                    throw $exception;
                }
            }
        } finally {
            $db->exec('USE `' . $name . '`');
        }
        try {
            DatabaseGrantInspector::verify($root, $kind);
            throw new LogicException('A different account was accepted.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'Unexpected Holodeck database grant identity or roles.') {
                throw $exception;
            }
        }
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        try {
            try {
                DatabaseGrantInspector::verify($db, $kind);
                throw new LogicException('A non-throwing PDO error mode was accepted.');
            } catch (RuntimeException $exception) {
                if ($exception->getMessage() !== 'Holodeck grant inspection requires MySQL and PDO exception mode.') {
                    throw $exception;
                }
            }
        } finally {
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        }
        $root->exec('CREATE DATABASE holodeck_grant_test');
        $root->exec('CREATE TABLE `' . $name . '`.`holodeck_grant_test` (id INT)');
        $root->exec("CREATE ROLE 'holodeck_grant_test'@'%'");
        try {
            $changes = [
                ['GRANT PROCESS ON *.* TO ' . $account, 'REVOKE PROCESS ON *.* FROM ' . $account],
                ['GRANT SELECT ON holodeck_grant_test.* TO ' . $account, 'REVOKE SELECT ON holodeck_grant_test.* FROM ' . $account],
                ['GRANT SELECT ON `' . $name . '`.`holodeck_grant_test` TO ' . $account, 'REVOKE SELECT ON `' . $name . '`.`holodeck_grant_test` FROM ' . $account],
                ["GRANT 'holodeck_grant_test'@'%' TO " . $account, "REVOKE 'holodeck_grant_test'@'%' FROM " . $account],
                ['GRANT SELECT ON `holodeck%`.* TO ' . $account, 'REVOKE SELECT ON `holodeck%`.* FROM ' . $account],
            ];
            foreach ($changes as [$grant, $revoke]) {
                $root->exec($grant);
                try {
                    try {
                        DatabaseGrantInspector::verify($db, $kind);
                        throw new LogicException('An expanded grant was accepted: ' . $grant);
                    } catch (RuntimeException $exception) {
                        if ($exception->getMessage() !== 'Unexpected Holodeck database grants.') {
                            throw $exception;
                        }
                    }
                } finally {
                    $root->exec($revoke);
                }
                DatabaseGrantInspector::verify($db, $kind);
            }
        } finally {
            $root->exec("DROP ROLE 'holodeck_grant_test'@'%'");
            $root->exec('DROP TABLE `' . $name . '`.`holodeck_grant_test`');
            $root->exec('DROP DATABASE holodeck_grant_test');
        }
    }
    echo "database grants verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
