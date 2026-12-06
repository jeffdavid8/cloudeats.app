<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/../html/includes/classes/DatabaseMigrationRunner.class.php';
require_once __DIR__ . '/ResultsDatabase.php';

final class ResultsSchema
{
    public static function migrate(PDO $db): array
    {
        ResultsDatabase::assertIdentity($db);

        $runner = new DatabaseMigrationRunner($db, 'holodeck', __DIR__ . '/migrations');
        if ($runner->getStatus() === []) {
            throw new RuntimeException('No Holodeck results migrations found.');
        }
        $result = $runner->migrate();
        foreach ($runner->getStatus() as $migration) {
            if (!$migration['applied'] || !$migration['checksum_matches']) {
                throw new RuntimeException('Holodeck results migration verification failed.');
            }
        }
        return $result;
    }
}
