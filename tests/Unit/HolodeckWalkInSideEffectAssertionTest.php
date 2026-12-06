<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/WalkInSideEffectAssertion.php';

final class HolodeckWalkInSideEffectAssertionTest extends TestCase
{
    private function database(): PDO
    {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE memory_anchors (id INTEGER PRIMARY KEY, content TEXT)');
        $db->exec('CREATE TABLE neighborhub_delivery_tracking (id INTEGER PRIMARY KEY, details TEXT)');
        return $db;
    }

    public function testDetectsInsertsUpdatesDeletesAndReplacementsAtEqualCounts(): void
    {
        $db = $this->database();
        $db->exec("INSERT INTO memory_anchors VALUES (1, 'fixture')");
        $db->exec("INSERT INTO neighborhub_delivery_tracking VALUES (1, 'fixture')");
        $assertion = new WalkInSideEffectAssertion($db);
        $baseline = $assertion->capture();
        $assertion->assertUnchanged($baseline);
        self::assertSame(['memory_anchors', 'neighborhub_delivery_tracking'], array_keys($baseline));
        foreach ([
            "INSERT INTO memory_anchors VALUES (2, 'private')",
            "UPDATE memory_anchors SET content = 'private' WHERE id = 1",
            "DELETE FROM memory_anchors WHERE id = 1",
            "UPDATE memory_anchors SET id = 2 WHERE id = 1",
            "INSERT INTO neighborhub_delivery_tracking VALUES (2, 'private')",
            "UPDATE neighborhub_delivery_tracking SET details = 'private' WHERE id = 1",
            "DELETE FROM neighborhub_delivery_tracking WHERE id = 1",
            "UPDATE neighborhub_delivery_tracking SET id = 2 WHERE id = 1",
        ] as $sql) {
            $db->beginTransaction();
            try {
                $db->exec($sql);
                try {
                    $assertion->assertUnchanged($baseline);
                    self::fail('A side-effect data change was accepted.');
                } catch (RuntimeException $exception) {
                    self::assertSame('Synthetic walk-in changed protected side-effect data.', $exception->getMessage());
                }
            } finally {
                $db->rollBack();
            }
            $assertion->assertUnchanged($baseline);
        }
    }

    public function testRejectsMalformedBaselinesAndMissingTables(): void
    {
        $db = $this->database();
        $assertion = new WalkInSideEffectAssertion($db);
        $baseline = $assertion->capture();
        foreach ([[], array_reverse($baseline, true), array_replace($baseline, ['memory_anchors' => 'bad'])] as $invalid) {
            try {
                $assertion->assertUnchanged($invalid);
                self::fail('Malformed baseline was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Invalid synthetic side-effect baseline.', $exception->getMessage());
            }
        }
        $db->exec('DROP TABLE memory_anchors');
        $this->expectException(PDOException::class);
        $assertion->assertUnchanged($baseline);
    }

    public function testRejectsOversizedSnapshots(): void
    {
        $db = $this->database();
        $db->beginTransaction();
        $insert = $db->prepare('INSERT INTO memory_anchors (id, content) VALUES (?, ?)');
        for ($i = 1; $i <= 1001; $i++) {
            $insert->execute([$i, 'fixture']);
        }
        $db->commit();
        $assertion = new WalkInSideEffectAssertion($db);
        try {
            $assertion->capture();
            self::fail('Oversized row count was accepted.');
        } catch (RuntimeException $exception) {
            self::assertSame('Synthetic side-effect snapshot row limit exceeded.', $exception->getMessage());
        }
        $db->exec('DELETE FROM memory_anchors');
        $insert->execute([1, str_repeat('x', 5242881)]);
        $this->expectExceptionMessage('Synthetic side-effect snapshot size limit exceeded.');
        $assertion->capture();
    }
}
