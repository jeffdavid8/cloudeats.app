<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/../html/includes/classes/HolodeckSocket.class.php';
require_once __DIR__ . '/ResultsIdentity.php';

final class ResultsDatabase
{
    public static function connect(): PDO
    {
        $socket = '/var/run/holodeck-results/mysqld.sock';
        HolodeckSocket::requireSocket($socket, 'results');
        $db = new PDO(
            'mysql:unix_socket=' . $socket . ';dbname=holodeck_results;charset=utf8mb4',
            'holodeck_results',
            'holodeck-isolated-fixture-only',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        self::assertIdentity($db);
        return $db;
    }

    public static function assertIdentity(PDO $db): void
    {
        ResultsIdentity::assertFixture($db);
    }

    public static function assertRecorderIdentity(PDO $db): void
    {
        ResultsIdentity::assertRecorder($db);
    }
}
