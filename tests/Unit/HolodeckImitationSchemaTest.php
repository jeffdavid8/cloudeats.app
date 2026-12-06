<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/ImitationSchema.php';

final class HolodeckImitationSchemaTest extends TestCase
{
    public function testRejectsNonThrowingErrorModesBeforeQuerying(): void
    {
        foreach ([PDO::ERRMODE_SILENT, PDO::ERRMODE_WARNING] as $mode) {
            $db = $this->createMock(PDO::class);
            $db->method('getAttribute')->willReturnCallback(
                static fn(int $attribute): mixed => $attribute === PDO::ATTR_DRIVER_NAME ? 'mysql' : $mode
            );
            $db->expects(self::never())->method('query');
            try {
                ImitationSchema::migrate($db);
                self::fail('A non-throwing PDO error mode must be rejected.');
            } catch (RuntimeException $exception) {
                self::assertSame('Holodeck imitation schema requires PDO exception mode.', $exception->getMessage());
            }
        }
    }

    public function testRejectsNonMySqlDatabasesBeforeCreatingTables(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('PDO SQLite driver is not available.');
        }
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        try {
            ImitationSchema::migrate($db);
            self::fail('A non-MySQL database must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertSame('Holodeck imitation schema requires MySQL.', $exception->getMessage());
        }
        self::assertSame(0, (int) $db->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table'")->fetchColumn());
    }
}
