<?php

use PHPUnit\Framework\TestCase;

if (!defined('MB_RUNNING')) {
    define('MB_RUNNING', true);
}
require_once __DIR__ . '/../../holodeck/DatabaseObjectInspector.php';

final class HolodeckDatabaseObjectInspectorTest extends TestCase
{
    public function testAcceptsOnlyZeroObjectCounts(): void
    {
        DatabaseObjectInspector::verifyCounts(['views' => 0, 'triggers' => '0', 'routines' => 0, 'events' => '0']);
        self::assertTrue(true);
    }

    public function testRejectsUnexpectedOrIncompleteCounts(): void
    {
        $valid = ['views' => 0, 'triggers' => 0, 'routines' => 0, 'events' => 0];
        foreach (array_keys($valid) as $type) {
            foreach ([1, '1', null, false, '', '00'] as $badCount) {
                $counts = $valid;
                $counts[$type] = $badCount;
                try {
                    DatabaseObjectInspector::verifyCounts($counts);
                    self::fail('An invalid ' . $type . ' count was accepted.');
                } catch (RuntimeException $exception) {
                    self::assertStringContainsString('unexpected ' . $type, $exception->getMessage());
                }
            }
            $counts = $valid;
            unset($counts[$type]);
            try {
                DatabaseObjectInspector::verifyCounts($counts);
                self::fail('A missing ' . $type . ' count was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('unexpected ' . $type, $exception->getMessage());
            }
        }
        try {
            DatabaseObjectInspector::verifyCounts(false);
            self::fail('A failed inspection was accepted.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('inspection is incomplete', $exception->getMessage());
        }
    }
}
