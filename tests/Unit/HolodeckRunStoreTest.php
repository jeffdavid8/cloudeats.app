<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/RunStore.php';

final class HolodeckRunStoreTest extends TestCase
{
    public function testRejectsNonMySqlDatabasesBeforeCreatingData(): void
    {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('PDO SQLite driver is not available.');
        }
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach ([false, true] as $restrictedRecorder) {
            try {
                new RunStore($db, $restrictedRecorder);
                self::fail('A non-MySQL database must be rejected.');
            } catch (RuntimeException $exception) {
                self::assertSame('Holodeck results schema requires MySQL.', $exception->getMessage());
            }
        }
        self::assertSame(0, (int) $db->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table'")->fetchColumn());
    }
}
