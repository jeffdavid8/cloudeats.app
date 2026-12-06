<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class ImitationDatabase
{
    public static function assertIdentity(PDO $db): void
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new RuntimeException('Holodeck imitation schema requires MySQL.');
        }
        if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('Holodeck imitation schema requires PDO exception mode.');
        }
        $identity = $db->query('SELECT DATABASE() AS database_name, CURRENT_USER() AS account')->fetch(PDO::FETCH_ASSOC);
        if (!$identity || $identity['database_name'] !== 'holodeck_imitation'
            || !str_starts_with($identity['account'], 'holodeck_imitation@')) {
            throw new RuntimeException('Unexpected Holodeck imitation database or account.');
        }
    }
}
