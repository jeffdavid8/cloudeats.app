<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../html/includes/classes/DatabaseMigrationRunner.class.php';

final class HolodeckResultsMySqlMigrationTest extends TestCase
{
    public function testMigrationOnEmptyDisposableMySqlDatabase(): void
    {
        $dsn = getenv('HOLODECK_TEST_MYSQL_DSN');
        if (!$dsn) {
            self::markTestSkipped('Set HOLODECK_TEST_MYSQL_DSN to an empty isolated holodeck_test_ database.');
        }
        $db = new PDO($dsn, getenv('HOLODECK_TEST_MYSQL_USER'), getenv('HOLODECK_TEST_MYSQL_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        if (!str_starts_with((string) $db->query('SELECT DATABASE()')->fetchColumn(), 'holodeck_test_')) {
            self::fail('Holodeck migration tests require an isolated database named holodeck_test_*.');
        }
        self::assertSame(
            0,
            (int) $db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn(),
            'The Holodeck migration test database must be empty.'
        );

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

        $db->exec(
            "INSERT INTO holodeck_runs
             (id, scenario_id, scenario_version, seed, parameters, environment_id, initiated_by, status, created_at)
             VALUES ('aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 'walk-in-cash', '1', '123', '{}', 'isolated-test', 'admin', 'running', '2026-11-16 12:00:00')"
        );
        $db->exec(
            "INSERT INTO holodeck_events
             (id, run_id, sequence_number, occurred_at, step_id, event_type, status, message)
             VALUES ('bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', 1,
                     '2026-11-16 12:00:01', 'quote', 'assertion', 'passed', 'Total checked')"
        );
        self::assertSame('Total checked', $db->query('SELECT message FROM holodeck_events')->fetchColumn());
        $db->exec("DELETE FROM holodeck_runs WHERE id = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'");
        self::assertSame(0, (int) $db->query('SELECT COUNT(*) FROM holodeck_events')->fetchColumn());
    }
}
