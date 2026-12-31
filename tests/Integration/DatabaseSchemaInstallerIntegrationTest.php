<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../html/includes/classes/DatabaseSchemaInstaller.class.php';
require_once __DIR__ . '/../../html/includes/classes/DatabaseMigrationRunner.class.php';

final class DatabaseSchemaInstallerIntegrationTest extends TestCase
{
    public function testSchemaRebuildCompletesOnAnIsolatedDatabase(): void
    {
        $dsn = getenv('SCHEMA_INSTALL_TEST_DSN');
        if (!$dsn) {
            $this->markTestSkipped('Set SCHEMA_INSTALL_TEST_DSN to an empty isolated schema_install_test_* database.');
        }
        $db = new PDO($dsn, getenv('SCHEMA_INSTALL_TEST_USER') ?: '', getenv('SCHEMA_INSTALL_TEST_PASSWORD') ?: '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
        self::assertStringStartsWith('schema_install_test_', $database);
        self::assertSame(
            0,
            (int) $db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn(),
            'The installer test requires an empty database.'
        );

        $db->exec('CREATE TABLE mb_schema_migrations (app VARCHAR(64), migration VARCHAR(190))');
        $db->exec("INSERT INTO mb_schema_migrations VALUES ('old', 'old')");
        DatabaseSchemaInstaller::install($db, file_get_contents(__DIR__ . '/../../sql/schema.sql'));

        foreach (['users', 'neighborhub_orders', 'neighborhub_notifications', 'neighborhub_delivery_tracking'] as $table) {
            $statement = $db->prepare(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
            );
            $statement->execute([$table]);
            self::assertSame(1, (int) $statement->fetchColumn(), "Missing table {$table}");
        }
        self::assertSame(0, (int) $db->query('SELECT COUNT(*) FROM mb_schema_migrations')->fetchColumn());
        self::assertSame(1, (int) $db->query('SELECT @@FOREIGN_KEY_CHECKS')->fetchColumn());

        foreach ([
            '20261115090000_walk_in_pos',
            '20261229090000_merchant_multiple_roles',
            '20261230100000_delivery_confirmation',
            '20261230110000_order_tracking_token',
            '20261230120000_courier_arrival',
        ] as $id) {
            $migration = require __DIR__ . '/../../html/apps/neighborhub/migrations/' . $id . '.php';
            $migration['up']($db);
            $migration['verify']($db);
        }
        self::assertSame(
            'YES',
            $db->query("SHOW COLUMNS FROM neighborhub_orders LIKE 'customer_id'")->fetch(PDO::FETCH_ASSOC)['Null']
        );
    }
}
