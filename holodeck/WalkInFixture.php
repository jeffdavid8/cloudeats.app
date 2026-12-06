<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/ImitationDatabase.php';

final class WalkInFixture
{
    public const SCENARIO_ID = 'walk-in-cash';
    public const VERSION = 1;

    public static function seed(PDO $db): void
    {
        ImitationDatabase::assertIdentity($db);
        $path = __DIR__ . '/fixtures/walk-in-cash.json';
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Unable to read the walk-in fixture.');
        }
        $fixture = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        $keys = ['scenario', 'version', 'merchant_name', 'product_name', 'product_price', 'menu_name', 'category_name'];
        if (!is_array($fixture) || array_diff(array_keys($fixture), $keys) || array_diff($keys, array_keys($fixture))
            || $fixture['scenario'] !== self::SCENARIO_ID || $fixture['version'] !== self::VERSION) {
            throw new RuntimeException('Invalid walk-in fixture.');
        }
        foreach (['merchant_name', 'product_name', 'menu_name', 'category_name'] as $name) {
            if (!is_string($fixture[$name]) || trim($fixture[$name]) === '' || strlen($fixture[$name]) > 100) {
                throw new RuntimeException('Invalid walk-in fixture name.');
            }
        }
        if (!is_string($fixture['product_price']) || !preg_match('/^(?:0|[1-9][0-9]{0,5})\.[0-9]{2}$/D', $fixture['product_price'])) {
            throw new RuntimeException('Invalid walk-in fixture price.');
        }
        if ($db->inTransaction()) {
            throw new RuntimeException('Fixture seeding requires a new transaction.');
        }
        $lock = $db->query("SELECT GET_LOCK('holodeck_walk_in_fixture', 0)")->fetchColumn();
        if ((int) $lock !== 1) {
            throw new RuntimeException('Holodeck fixture seeding is already in progress.');
        }
        try {
            $db->beginTransaction();
            $tables = $db->query(
                "SELECT table_name FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'"
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                if ($table === 'mb_schema_migrations') {
                    continue;
                }
                $quoted = '`' . str_replace('`', '``', $table) . '`';
                if ((int) $db->query("SELECT COUNT(*) FROM {$quoted}")->fetchColumn() !== 0) {
                    throw new RuntimeException('Fixture seeding requires an empty imitation database.');
                }
            }
            $db->exec("INSERT INTO users (id, username, password, oauth_providers, role, is_admin, active)
                VALUES (1, 'holodeck_merchant', '!', '{}', 'user', 0, 1)");
            $query = $db->prepare("INSERT INTO neighborhub_merchants
                (id, user_id, business_name, status, sandbox_mode, delivery_assignment_mode, meta)
                VALUES (1, 1, ?, 'online', 1, 'manual', '{}')");
            $query->execute([$fixture['merchant_name']]);
            $db->exec("INSERT INTO neighborhub_merchant_users (id, merchant_id, user_id, staff_role, status, meta)
                VALUES (1, 1, 1, 'owner', 'active', '{}')");
            $query = $db->prepare("INSERT INTO neighborhub_products (id, merchant_id, name, price, is_available, meta)
                VALUES (1, 1, ?, ?, 1, '{}')");
            $query->execute([$fixture['product_name'], $fixture['product_price']]);
            $query = $db->prepare("INSERT INTO neighborhub_menus (id, merchant_id, name, is_active, status, meta)
                VALUES (1, 1, ?, 1, 'active', '{}')");
            $query->execute([$fixture['menu_name']]);
            $query = $db->prepare("INSERT INTO neighborhub_menu_categories (id, menu_id, name, status, meta)
                VALUES (1, 1, ?, 'active', '{}')");
            $query->execute([$fixture['category_name']]);
            $db->exec("INSERT INTO neighborhub_menu_items (id, category_id, product_id, is_available, meta)
                VALUES (1, 1, 1, 1, '{}')");
            $db->commit();
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        } finally {
            $released = $db->query("SELECT RELEASE_LOCK('holodeck_walk_in_fixture')")->fetchColumn();
            if ((int) $released !== 1) {
                throw new RuntimeException('Unable to release the Holodeck fixture lock.');
            }
        }
    }
}
