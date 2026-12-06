<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/DatabaseObjectInspector.php';

try {
    foreach (['imitation', 'results'] as $kind) {
        $name = 'holodeck_' . $kind;
        $socket = '/var/run/holodeck-' . $kind . '/mysqld.sock';
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
        $db = new PDO('mysql:unix_socket=' . $socket . ';dbname=' . $name, $name, 'holodeck-isolated-fixture-only', $options);
        $root = new PDO('mysql:unix_socket=' . $socket . ';dbname=' . $name, 'root', 'holodeck-isolated-root-only', $options);
        DatabaseObjectInspector::verify($db, $kind);
        $root->exec('CREATE TABLE holodeck_object_probe (id INT)');
        try {
            $objects = [
                ['views', 'CREATE VIEW holodeck_object_view AS SELECT id FROM holodeck_object_probe', 'DROP VIEW holodeck_object_view'],
                ['triggers', 'CREATE TRIGGER holodeck_object_trigger BEFORE INSERT ON holodeck_object_probe FOR EACH ROW SET NEW.id = NEW.id', 'DROP TRIGGER holodeck_object_trigger'],
                ['routines', 'CREATE PROCEDURE holodeck_object_procedure() SELECT 1', 'DROP PROCEDURE holodeck_object_procedure'],
                ['routines', 'CREATE FUNCTION holodeck_object_function() RETURNS INT DETERMINISTIC RETURN 1', 'DROP FUNCTION holodeck_object_function'],
                ['events', "CREATE EVENT holodeck_object_event ON SCHEDULE AT '2037-01-01 00:00:00' DISABLE DO SELECT 1", 'DROP EVENT holodeck_object_event'],
            ];
            foreach ($objects as [$type, $create, $drop]) {
                $root->exec($create);
                try {
                    try {
                        DatabaseObjectInspector::verify($db, $kind);
                        throw new LogicException('An unexpected ' . $type . ' object was accepted.');
                    } catch (RuntimeException $exception) {
                        if (!str_contains($exception->getMessage(), 'unexpected ' . $type)) {
                            throw $exception;
                        }
                    }
                } finally {
                    $root->exec($drop);
                }
                DatabaseObjectInspector::verify($db, $kind);
            }
        } finally {
            $root->exec('DROP TABLE holodeck_object_probe');
        }
    }
    echo "database objects verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
