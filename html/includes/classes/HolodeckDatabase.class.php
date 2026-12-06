<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/HolodeckSocket.class.php';

final class HolodeckDatabase
{
    public static function connect(): PDO
    {
        $socket = '/var/run/holodeck-imitation/mysqld.sock';
        HolodeckSocket::requireSocket($socket, 'imitation');

        return new PDO(
            'mysql:unix_socket=' . $socket . ';dbname=holodeck_imitation;charset=utf8mb4',
            'holodeck_imitation',
            'holodeck-isolated-fixture-only',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    }
}
