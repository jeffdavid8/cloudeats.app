<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/../html/includes/classes/DatabaseMigrationRunner.class.php';
require_once __DIR__ . '/ImitationDatabase.php';

final class ImitationSchema
{
    public static function migrate(PDO $db): array
    {
        ImitationDatabase::assertIdentity($db);

        $runners = [];
        foreach (['admin', 'stitch', 'neighborhub'] as $app) {
            $directory = dirname(__DIR__) . '/html/apps/' . $app . '/migrations';
            $runner = new DatabaseMigrationRunner($db, $app, $directory);
            if ($runner->getStatus() === []) {
                throw new RuntimeException('No migrations found for ' . $app . '.');
            }
            $runners[$app] = $runner;
        }

        $result = [];
        foreach ($runners as $app => $runner) {
            $result[$app] = $runner->migrate();
            $status = $runner->getStatus();
            foreach ($status as $migration) {
                if (!$migration['applied'] || !$migration['checksum_matches']) {
                    throw new RuntimeException('Migration verification failed for ' . $app . '.');
                }
            }
        }
        return $result;
    }
}
