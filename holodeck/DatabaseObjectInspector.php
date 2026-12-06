<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/DatabaseGrantInspector.php';

final class DatabaseObjectInspector
{
    public static function verify(PDO $db, string $kind): void
    {
        DatabaseGrantInspector::verify($db, $kind);
        $counts = $db->query(
            "SELECT
                (SELECT COUNT(*) FROM information_schema.views WHERE table_schema = DATABASE()) AS views,
                (SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE()) AS triggers,
                (SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema = DATABASE()) AS routines,
                (SELECT COUNT(*) FROM information_schema.events WHERE event_schema = DATABASE()) AS events"
        )->fetch(PDO::FETCH_ASSOC);
        self::verifyCounts($counts);
    }

    public static function verifyCounts(array|false $counts): void
    {
        foreach (['views', 'triggers', 'routines', 'events'] as $type) {
            if ($counts === false || !array_key_exists($type, $counts)
                || !in_array($counts[$type], [0, '0'], true)) {
                throw new RuntimeException("Holodeck database contains unexpected {$type}, or inspection is incomplete.");
            }
        }
    }
}
