<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class DatabaseGrantInspector
{
    public static function verify(PDO $db, string $kind): void
    {
        [$identity, $grants] = self::snapshot($db);
        self::verifySnapshot($kind, $identity, $grants);
    }

    public static function verifyRecorder(PDO $db): void
    {
        [$identity, $grants] = self::snapshot($db);
        self::verifyRecorderSnapshot($identity, $grants);
    }

    private static function snapshot(PDO $db): array
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Holodeck grant inspection requires MySQL and PDO exception mode.');
        }

        $identity = $db->query(
            'SELECT DATABASE() AS database_name, CURRENT_USER() AS account, '
            . 'CURRENT_ROLE() AS active_roles, @@GLOBAL.mandatory_roles AS mandatory_roles, '
            . '@@GLOBAL.partial_revokes AS partial_revokes'
        )->fetch(PDO::FETCH_ASSOC);
        $grants = $db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
        return [$identity, $grants];
    }

    public static function verifySnapshot(string $kind, array|false $identity, array $grants): void
    {
        if (!in_array($kind, ['imitation', 'results'], true)) {
            throw new RuntimeException('Unknown Holodeck database kind.');
        }

        $name = 'holodeck_' . $kind;
        if ($identity === false
            || ($identity['database_name'] ?? null) !== $name
            || ($identity['account'] ?? null) !== $name . '@%'
            || ($identity['active_roles'] ?? null) !== 'NONE'
            || ($identity['mandatory_roles'] ?? null) !== ''
            || (string) ($identity['partial_revokes'] ?? '') !== '0') {
            throw new RuntimeException('Unexpected Holodeck database grant identity or roles.');
        }

        $account = '`' . $name . '`@`%`';
        $expected = [
            'GRANT USAGE ON *.* TO ' . $account,
            'GRANT ALL PRIVILEGES ON `holodeck\\_' . $kind . '`.* TO ' . $account,
        ];
        sort($expected);
        sort($grants);
        if ($grants !== $expected) {
            throw new RuntimeException('Unexpected Holodeck database grants.');
        }
    }

    public static function verifyRecorderSnapshot(array|false $identity, array $grants): void
    {
        if ($identity === false
            || ($identity['database_name'] ?? null) !== 'holodeck_results'
            || ($identity['account'] ?? null) !== 'holodeck_recorder@localhost'
            || ($identity['active_roles'] ?? null) !== 'NONE'
            || ($identity['mandatory_roles'] ?? null) !== ''
            || (string) ($identity['partial_revokes'] ?? '') !== '0') {
            throw new RuntimeException('Unexpected Holodeck recorder grant identity or roles.');
        }

        $account = '`holodeck_recorder`@`localhost`';
        $expected = [
            'GRANT USAGE ON *.* TO ' . $account,
            'GRANT SELECT, UPDATE (`failure_codes`, `finished_at`, `started_at`, `status`, `worker_claim`) ON `holodeck_results`.`holodeck_runs` TO ' . $account,
            'GRANT SELECT, INSERT ON `holodeck_results`.`holodeck_events` TO ' . $account,
            'GRANT SELECT, INSERT ON `holodeck_results`.`holodeck_container_receipts` TO ' . $account,
            'GRANT SELECT, INSERT ON `holodeck_results`.`holodeck_resource_intents` TO ' . $account,
            'GRANT SELECT ON `holodeck_results`.`holodeck_stop_requests` TO ' . $account,
        ];
        sort($expected);
        sort($grants);
        if ($grants !== $expected) {
            throw new RuntimeException('Unexpected Holodeck recorder grants.');
        }
    }
}
