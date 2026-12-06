<?php

define('MB_RUNNING', true);

require_once '/probe/html/includes/classes/HolodeckDatabase.class.php';
require_once '/probe/holodeck/ImitationSchema.php';
require_once '/probe/holodeck/WalkInFixture.php';

try {
    if (getenv('HOLODECK_INSTANCE') !== '1') {
        throw new RuntimeException('Holodeck mode is required.');
    }
    $db = HolodeckDatabase::connect();
    if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
        throw new RuntimeException('The imitation connection must use PDO exception mode.');
    }
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'holodeck_imitation') {
        throw new RuntimeException('Unexpected imitation database.');
    }
    foreach ([PDO::ERRMODE_SILENT, PDO::ERRMODE_WARNING] as $mode) {
        $db->setAttribute(PDO::ATTR_ERRMODE, $mode);
        try {
            foreach ([static fn() => ImitationSchema::migrate($db), static fn() => WalkInFixture::seed($db)] as $operation) {
                try {
                    $operation();
                    throw new LogicException('A non-throwing PDO error mode was accepted.');
                } catch (RuntimeException $exception) {
                    if ($exception->getMessage() !== 'Holodeck imitation schema requires PDO exception mode.') {
                        throw $exception;
                    }
                }
            }
        } finally {
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        }
        if ((int) $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn() !== 0) {
            throw new RuntimeException('Rejected error mode modified the imitation database.');
        }
    }
    $db->exec('USE information_schema');
    try {
        ImitationSchema::migrate($db);
        throw new LogicException('A different database was accepted.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Unexpected Holodeck imitation database or account.') {
            throw $exception;
        }
    }
    try {
        WalkInFixture::seed($db);
        throw new LogicException('A different fixture database was accepted.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Unexpected Holodeck imitation database or account.') {
            throw $exception;
        }
    }
    $db->exec('USE holodeck_imitation');
    $wrongAccount = new PDO(
        'mysql:unix_socket=/var/run/holodeck-imitation/mysqld.sock;dbname=holodeck_imitation',
        'root',
        'holodeck-isolated-root-only',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    try {
        ImitationSchema::migrate($wrongAccount);
        throw new LogicException('A different database account was accepted.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Unexpected Holodeck imitation database or account.') {
            throw $exception;
        }
    }

    $results = ImitationSchema::migrate($db);
    $secondRun = ImitationSchema::migrate($db);
    foreach (['admin', 'stitch', 'neighborhub'] as $app) {
        if ($results[$app] === [] || $secondRun[$app] !== []) {
            throw new RuntimeException('Unexpected migration result for ' . $app);
        }
        echo $app . ': ' . count($results[$app]) . " migration(s)\n";
    }
    $result = $db->query(
        "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE()
         AND table_name = 'neighborhub_orders' AND column_name IN ('order_type', 'payment_status', 'payment_recorded_by')"
    )->fetchColumn();
    if ((int) $result !== 3) {
        throw new RuntimeException('Walk-in order columns are missing.');
    }
    echo "schema verified\n";
    try {
        WalkInFixture::seed($wrongAccount);
        throw new LogicException('A different fixture account was accepted.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Unexpected Holodeck imitation database or account.') {
            throw $exception;
        }
    }
    $wrongAccount->exec("CREATE TRIGGER holodeck_test_failure BEFORE INSERT ON neighborhub_products
        FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixture rollback test'");
    try {
        WalkInFixture::seed($db);
        throw new LogicException('Fixture failure was not propagated.');
    } catch (PDOException $exception) {
        if (!str_contains($exception->getMessage(), 'fixture rollback test')) {
            throw $exception;
        }
    } finally {
        $wrongAccount->exec('DROP TRIGGER holodeck_test_failure');
    }
    if ((int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn() !== 0
        || (int) $db->query('SELECT COUNT(*) FROM neighborhub_merchants')->fetchColumn() !== 0) {
        throw new RuntimeException('Fixture failure did not roll back.');
    }
    WalkInFixture::seed($db);
    $fixture = $db->query("SELECT p.name, p.price, m.sandbox_mode, m.delivery_assignment_mode,
        u.password, mu.status AS staff_status
        FROM neighborhub_products p
        JOIN neighborhub_merchants m ON m.id = p.merchant_id
        JOIN neighborhub_merchant_users mu ON mu.merchant_id = m.id
        JOIN users u ON u.id = mu.user_id
        JOIN neighborhub_menus menu ON menu.merchant_id = m.id AND menu.is_active = 1 AND menu.status = 'active'
        JOIN neighborhub_menu_categories category ON category.menu_id = menu.id AND category.status = 'active'
        JOIN neighborhub_menu_items item ON item.category_id = category.id AND item.product_id = p.id AND item.is_available = 1
        WHERE p.is_available = 1")->fetch(PDO::FETCH_ASSOC);
    if (!$fixture || $fixture['name'] !== 'Simulated Sandwich' || $fixture['price'] !== '10.00'
        || (int) $fixture['sandbox_mode'] !== 1 || $fixture['delivery_assignment_mode'] !== 'manual'
        || $fixture['password'] !== '!' || $fixture['staff_status'] !== 'active') {
        throw new RuntimeException('Unexpected seeded fixture.');
    }
    try {
        WalkInFixture::seed($db);
        throw new LogicException('A non-empty database was accepted.');
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Fixture seeding requires an empty imitation database.') {
            throw $exception;
        }
    }
    if ((int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn() !== 1
        || (int) $db->query('SELECT COUNT(*) FROM neighborhub_products')->fetchColumn() !== 1) {
        throw new RuntimeException('Repeated fixture seeding changed existing data.');
    }
    echo "fixture verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
