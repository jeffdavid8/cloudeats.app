<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class ResultsIdentity
{
    public static function assertFixture(PDO $db): void
    {
        self::assertAccount($db, false);
    }

    public static function assertRecorder(PDO $db): void
    {
        self::assertAccount($db, true);
    }

    private static function assertAccount(PDO $db, bool $recorder): void
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new RuntimeException('Holodeck results schema requires MySQL.');
        }
        if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Holodeck results schema requires PDO exception mode.');
        }
        $identity = $db->query('SELECT DATABASE() AS database_name, CURRENT_USER() AS account')->fetch(PDO::FETCH_ASSOC);
        if (!$identity || ($identity['database_name'] ?? null) !== 'holodeck_results'
            || !is_string($identity['account'] ?? null)
            || (!$recorder && !str_starts_with($identity['account'], 'holodeck_results@'))
            || ($recorder && $identity['account'] !== 'holodeck_recorder@localhost')) {
            throw new RuntimeException('Unexpected Holodeck results database or account.');
        }
    }
}
