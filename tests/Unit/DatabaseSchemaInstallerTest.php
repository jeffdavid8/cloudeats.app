<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../html/includes/classes/DatabaseSchemaInstaller.class.php';

final class DatabaseSchemaInstallerTest extends TestCase
{
    public function testStatementsPreserveSqlAfterCommentsAndQuotedSemicolons(): void
    {
        $sql = "-- heading\nDROP TABLE example;\n"
            . "-- another heading\nCREATE TABLE example (name VARCHAR(30) DEFAULT 'a;b');\n"
            . "/* comment; */ INSERT INTO example VALUES ('it''s ok');";

        self::assertSame([
            'DROP TABLE example',
            "CREATE TABLE example (name VARCHAR(30) DEFAULT 'a;b')",
            "INSERT INTO example VALUES ('it''s ok')",
        ], DatabaseSchemaInstaller::statements($sql));
    }

    public function testBundledSchemaIncludesPreviouslySkippedStatements(): void
    {
        $statements = DatabaseSchemaInstaller::statements(file_get_contents(__DIR__ . '/../../sql/schema.sql'));
        $sql = implode(";\n", $statements);
        self::assertStringContainsString('DROP TABLE IF EXISTS mb_schema_migrations', $sql);
        self::assertStringContainsString('DROP TABLE IF EXISTS users', $sql);
        self::assertStringContainsString('CREATE TABLE IF NOT EXISTS neighborhub_notifications', $sql);
        self::assertStringContainsString('CREATE INDEX idx_nh_merch_user', $sql);
    }

    public function testFailureStopsInstallationAndRestoresForeignKeyChecks(): void
    {
        $db = $this->createMock(PDO::class);
        $executed = [];
        $db->method('exec')->willReturnCallback(static function (string $sql) use (&$executed): int {
            $executed[] = $sql;
            if ($sql === 'CREATE TABLE broken (id INT)') {
                throw new PDOException('invalid SQL');
            }
            return 0;
        });

        try {
            DatabaseSchemaInstaller::install(
                $db,
                'CREATE TABLE broken (id INT); CREATE TABLE should_not_run (id INT);'
            );
            self::fail('Expected installation to stop on the failed statement.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('invalid SQL', $exception->getMessage());
        }
        self::assertSame([
            'SET FOREIGN_KEY_CHECKS = 0',
            'CREATE TABLE broken (id INT)',
            'SET FOREIGN_KEY_CHECKS = 1',
        ], $executed);
    }

    public function testInstallActionRequiresExplicitConfirmation(): void
    {
        foreach (['get', 'token', 'database', 'backup'] as $case) {
            $process = proc_open(
                [PHP_BINARY, __DIR__ . '/../fixtures/schema-installer-action-worker.php', $case],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            self::assertIsResource($process);
            $output = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), $error);
            $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
            if ($case === 'get') {
                self::assertStringContainsString('schema_install_database', $result['output']);
                self::assertStringContainsString('schema_install_backup', $result['output']);
            } else {
                self::assertSame(400, $result['status']);
                self::assertStringContainsString('No schema statements were executed', $result['output']);
            }
        }
    }
}
