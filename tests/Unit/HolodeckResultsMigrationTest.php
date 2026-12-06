<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../html/includes/classes/DatabaseMigrationRunner.class.php';

final class HolodeckResultsMigrationTest extends TestCase
{
    public function testMigrationCreatesIsolatedResultsSchemaAndPreservesRunEvents(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('PDO SQLite driver is not available.');
        }
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA foreign_keys = ON');
        $directory = __DIR__ . '/../../holodeck/migrations';
        $runner = new DatabaseMigrationRunner($db, 'holodeck', $directory);

        self::assertSame(['20261116230000_baseline', '20261117100000_stop_requests', '20261117113000_worker_failures', '20261117140000_worker_claims', '20261117150000_resource_intents', '20261117160000_container_receipts'], $runner->migrate());
        self::assertSame([], $runner->migrate());
        $migration = require $directory . '/20261117140000_worker_claims.php';
        $migration['verify']($db);
        $migration = require $directory . '/20261117150000_resource_intents.php';
        $migration['verify']($db);
        $migration = require $directory . '/20261117160000_container_receipts.php';
        $migration['verify']($db);

        $run = $db->prepare(
            'INSERT INTO holodeck_runs
             (id, scenario_id, scenario_version, seed, parameters, environment_id, initiated_by, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $run->execute([str_repeat('a', 32), 'walk-in-cash', '1', '123', '{}', 'isolated-test', 'admin', 'running', '2026-11-16 12:00:00']);
        $event = $db->prepare(
            'INSERT INTO holodeck_events
             (id, run_id, sequence_number, occurred_at, step_id, event_type, status, message, expected, actual)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $event->execute([str_repeat('b', 32), str_repeat('a', 32), 1, '2026-11-16 12:00:01', 'quote', 'assertion', 'passed', 'Total checked', '100', '100']);
        $db->exec("INSERT INTO holodeck_stop_requests (run_id, requested_by, requested_at) VALUES ('"
            . str_repeat('a', 32) . "', 'user:42', '2026-11-16 12:00:02')");
        self::assertSame('Total checked', $db->query('SELECT message FROM holodeck_events')->fetchColumn());

        try {
            $event->execute([str_repeat('c', 32), str_repeat('a', 32), 1, '2026-11-16 12:00:02', 'quote', 'assertion', 'failed', 'Duplicate', null, null]);
            self::fail('Duplicate event sequence must be rejected.');
        } catch (PDOException $exception) {
            self::assertSame('23000', $exception->getCode());
        }
        $db->exec("DELETE FROM holodeck_runs WHERE id = '" . str_repeat('a', 32) . "'");
        self::assertSame(0, (int) $db->query('SELECT COUNT(*) FROM holodeck_events')->fetchColumn());
        self::assertSame(0, (int) $db->query('SELECT COUNT(*) FROM holodeck_stop_requests')->fetchColumn());
    }

    public function testBaselineRejectsExistingResultsTables(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('PDO SQLite driver is not available.');
        }
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE holodeck_runs (id CHAR(32) PRIMARY KEY)');
        $runner = new DatabaseMigrationRunner($db, 'holodeck', __DIR__ . '/../../holodeck/migrations');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('use baseline adoption instead');
        $runner->migrate();
    }

    public function testStopRequestMigrationPreservesExistingRuns(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('PDO SQLite driver is not available.');
        }
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA foreign_keys = ON');
        $directory = __DIR__ . '/../../holodeck/migrations';
        $baseline = require $directory . '/20261116230000_baseline.php';
        $baseline['up']($db);
        $db->exec('CREATE TABLE mb_schema_migrations (app VARCHAR(100), migration VARCHAR(190), checksum VARCHAR(64), applied_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (app, migration))');
        $history = $db->prepare('INSERT INTO mb_schema_migrations (app, migration, checksum) VALUES (?, ?, ?)');
        $history->execute(['holodeck', '20261116230000_baseline', hash_file('sha256', $directory . '/20261116230000_baseline.php')]);
        $db->exec("INSERT INTO holodeck_runs (id, scenario_id, scenario_version, seed, parameters, environment_id, initiated_by, status, created_at)
            VALUES ('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'walk-in-cash', '1', 'walk-in-cash-v1', '{}', 'holodeck-test-existing', 'user:1', 'queued', '2026-11-16 12:00:00')");
        $runner = new DatabaseMigrationRunner($db, 'holodeck', $directory);
        self::assertSame(['20261117100000_stop_requests', '20261117113000_worker_failures', '20261117140000_worker_claims', '20261117150000_resource_intents', '20261117160000_container_receipts'], $runner->migrate());
        self::assertSame(1, (int) $db->query('SELECT COUNT(*) FROM holodeck_runs')->fetchColumn());
        self::assertSame([], $runner->migrate());
        $migration = require $directory . '/20261117100000_stop_requests.php';
        $migration['verify']($db);
        $migration = require $directory . '/20261117140000_worker_claims.php';
        $migration['verify']($db);
        self::assertNull($db->query('SELECT failure_codes FROM holodeck_runs')->fetchColumn());
        self::assertNull($db->query('SELECT worker_claim FROM holodeck_runs')->fetchColumn());
    }

    public function testFailureMigrationUpgradesStopRequestSchemaWithoutChangingData(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('PDO SQLite driver is not available.');
        }
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA foreign_keys = ON');
        $directory = __DIR__ . '/../../holodeck/migrations';
        $db->exec('CREATE TABLE mb_schema_migrations (app VARCHAR(100), migration VARCHAR(190), checksum VARCHAR(64), applied_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (app, migration))');
        $history = $db->prepare('INSERT INTO mb_schema_migrations (app, migration, checksum) VALUES (?, ?, ?)');
        foreach (['20261116230000_baseline', '20261117100000_stop_requests'] as $id) {
            $migration = require $directory . '/' . $id . '.php';
            $migration['up']($db);
            $history->execute(['holodeck', $id, hash_file('sha256', $directory . '/' . $id . '.php')]);
        }
        $db->exec("INSERT INTO holodeck_runs (id, scenario_id, scenario_version, seed, parameters, environment_id, initiated_by, status, created_at)
            VALUES ('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'walk-in-cash', '1', 'walk-in-cash-v1', '{}', 'holodeck-test-existing', 'user:1', 'running', '2026-11-16 12:00:00')");
        $db->exec("INSERT INTO holodeck_stop_requests (run_id, requested_by, requested_at)
            VALUES ('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'user:1', '2026-11-16 12:00:01')");
        $runner = new DatabaseMigrationRunner($db, 'holodeck', $directory);
        self::assertSame(['20261117113000_worker_failures', '20261117140000_worker_claims', '20261117150000_resource_intents', '20261117160000_container_receipts'], $runner->migrate());
        self::assertSame([], $runner->migrate());
        self::assertSame('running', $db->query('SELECT status FROM holodeck_runs')->fetchColumn());
        self::assertNull($db->query('SELECT failure_codes FROM holodeck_runs')->fetchColumn());
        self::assertNull($db->query('SELECT worker_claim FROM holodeck_runs')->fetchColumn());
        self::assertSame('user:1', $db->query('SELECT requested_by FROM holodeck_stop_requests')->fetchColumn());
    }

    public function testWorkerClaimMigrationPreservesExistingRunsAndFailures(): void
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA foreign_keys = ON');
        $directory = __DIR__ . '/../../holodeck/migrations';
        $db->exec('CREATE TABLE mb_schema_migrations (app VARCHAR(100), migration VARCHAR(190), checksum VARCHAR(64), applied_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (app, migration))');
        $history = $db->prepare('INSERT INTO mb_schema_migrations (app, migration, checksum) VALUES (?, ?, ?)');
        foreach (['20261116230000_baseline', '20261117100000_stop_requests', '20261117113000_worker_failures'] as $id) {
            $migration = require $directory . '/' . $id . '.php';
            $migration['up']($db);
            $history->execute(['holodeck', $id, hash_file('sha256', $directory . '/' . $id . '.php')]);
        }
        $insert = $db->prepare(
            'INSERT INTO holodeck_runs (id, scenario_id, scenario_version, seed, parameters, environment_id,
             initiated_by, status, created_at, failure_codes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([str_repeat('a', 32), 'walk-in-cash', '1', 'walk-in-cash-v1', '{}',
            'holodeck-test-existing', 'user:1', 'infrastructure_error', '2026-11-16 12:00:00', '["timeout"]']);
        $runner = new DatabaseMigrationRunner($db, 'holodeck', $directory);
        self::assertSame(['20261117140000_worker_claims', '20261117150000_resource_intents', '20261117160000_container_receipts'], $runner->migrate());
        self::assertSame([], $runner->migrate());
        self::assertSame(['status' => 'infrastructure_error', 'failure_codes' => '["timeout"]', 'worker_claim' => null],
            $db->query('SELECT status, failure_codes, worker_claim FROM holodeck_runs')->fetch(PDO::FETCH_ASSOC));
        $migration = require $directory . '/20261117140000_worker_claims.php';
        $migration['verify']($db);
    }

    public function testResourceIntentMigrationPreservesClaimsAndRetainsJournal(): void
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA foreign_keys = ON');
        $directory = __DIR__ . '/../../holodeck/migrations';
        $db->exec('CREATE TABLE mb_schema_migrations (app VARCHAR(100), migration VARCHAR(190), checksum VARCHAR(64), applied_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (app, migration))');
        $history = $db->prepare('INSERT INTO mb_schema_migrations (app, migration, checksum) VALUES (?, ?, ?)');
        foreach (['20261116230000_baseline', '20261117100000_stop_requests', '20261117113000_worker_failures', '20261117140000_worker_claims'] as $id) {
            $migration = require $directory . '/' . $id . '.php';
            $migration['up']($db);
            $history->execute(['holodeck', $id, hash_file('sha256', $directory . '/' . $id . '.php')]);
        }
        $db->exec("INSERT INTO holodeck_runs (id, scenario_id, scenario_version, seed, parameters, environment_id,
            initiated_by, status, created_at, worker_claim)
            VALUES ('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'walk-in-cash', '1', 'walk-in-cash-v1', '{}',
            'holodeck-test-existing', 'user:1', 'running', '2026-11-16 12:00:00', 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb')");
        $runner = new DatabaseMigrationRunner($db, 'holodeck', $directory);
        self::assertSame(['20261117150000_resource_intents', '20261117160000_container_receipts'], $runner->migrate());
        self::assertSame([], $runner->migrate());
        self::assertSame(str_repeat('b', 32), $db->query('SELECT worker_claim FROM holodeck_runs')->fetchColumn());
        $db->exec("INSERT INTO holodeck_resource_intents VALUES
            ('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'application', 'holodeck-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-application', '2026-11-16 12:00:01')");
        foreach ([
            "INSERT INTO holodeck_resource_intents VALUES ('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'application', 'other', '2026-11-16 12:00:01')",
            "DELETE FROM holodeck_runs WHERE id = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'",
        ] as $statement) {
            try {
                $db->exec($statement);
                self::fail('Journal uniqueness or retention was not enforced.');
            } catch (PDOException $exception) {
                self::assertSame('23000', $exception->getCode());
            }
        }
        self::assertSame(1, (int) $db->query('SELECT COUNT(*) FROM holodeck_resource_intents')->fetchColumn());
    }

    public function testContainerReceiptMigrationPreservesIntentsAndEnforcesItsParent(): void
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA foreign_keys = ON');
        $directory = __DIR__ . '/../../holodeck/migrations';
        $db->exec('CREATE TABLE mb_schema_migrations (app VARCHAR(100), migration VARCHAR(190), checksum VARCHAR(64), applied_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (app, migration))');
        $history = $db->prepare('INSERT INTO mb_schema_migrations (app, migration, checksum) VALUES (?, ?, ?)');
        foreach (['20261116230000_baseline', '20261117100000_stop_requests', '20261117113000_worker_failures', '20261117140000_worker_claims', '20261117150000_resource_intents'] as $id) {
            $migration = require $directory . '/' . $id . '.php';
            $migration['up']($db);
            $history->execute(['holodeck', $id, hash_file('sha256', $directory . '/' . $id . '.php')]);
        }
        $db->exec("INSERT INTO holodeck_runs (id, scenario_id, scenario_version, seed, parameters, environment_id,
            initiated_by, status, created_at, worker_claim)
            VALUES ('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'walk-in-cash', '1', 'walk-in-cash-v1', '{}',
            'holodeck-test-existing', 'user:1', 'running', '2026-11-16 12:00:00', 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb')");
        $db->exec("INSERT INTO holodeck_resource_intents VALUES
            ('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'application', 'holodeck-aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa-application', '2026-11-16 12:00:01')");
        $runner = new DatabaseMigrationRunner($db, 'holodeck', $directory);
        self::assertSame(['20261117160000_container_receipts'], $runner->migrate());
        self::assertSame([], $runner->migrate());
        self::assertSame(1, (int) $db->query('SELECT COUNT(*) FROM holodeck_resource_intents')->fetchColumn());
        $receipt = $db->prepare('INSERT INTO holodeck_container_receipts VALUES (?, ?, ?, ?)');
        $receipt->execute([str_repeat('a', 32), 'application', str_repeat('c', 64), '2026-11-16 12:00:02']);
        foreach ([
            static fn () => $receipt->execute([str_repeat('a', 32), 'application', str_repeat('d', 64), '2026-11-16 12:00:02']),
            static fn () => $receipt->execute([str_repeat('a', 32), 'database', str_repeat('d', 64), '2026-11-16 12:00:02']),
            static fn () => $db->exec("DELETE FROM holodeck_resource_intents WHERE run_id = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'"),
        ] as $invalid) {
            try {
                $invalid();
                self::fail('Receipt uniqueness or parent retention was not enforced.');
            } catch (PDOException $exception) {
                self::assertSame('23000', $exception->getCode());
            }
        }
    }
}
