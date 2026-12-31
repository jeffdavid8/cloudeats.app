<?php

use PHPUnit\Framework\TestCase;

final class MerchantMultipleRolesTest extends TestCase
{
    private string $path;
    private PDO $db;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('PDO SQLite is required.');
        }
        $this->path = tempnam(sys_get_temp_dir(), 'merchant-roles-');
        $this->db = new PDO('sqlite:' . $this->path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT NOT NULL)');
        $this->db->exec("CREATE TABLE neighborhub_merchant_users (
            id INTEGER PRIMARY KEY, merchant_id INTEGER NOT NULL, user_id INTEGER NOT NULL,
            staff_role TEXT NOT NULL, status TEXT NOT NULL, created_at TEXT, meta TEXT,
            UNIQUE (merchant_id, user_id, staff_role)
        )");
        $this->db->exec("INSERT INTO users VALUES (2, 'owner@example.test'), (3, 'staff@example.test')");
        $this->db->exec("INSERT INTO neighborhub_merchant_users (id, merchant_id, user_id, staff_role, status) VALUES
            (1, 1, 2, 'owner', 'active'), (2, 1, 3, 'delivery', 'active'), (3, 2, 2, 'staff', 'active')");
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            unset($this->db);
        }
        if (isset($this->path) && is_file($this->path)) {
            unlink($this->path);
        }
    }

    private function api(int $userId, array $request): array
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../fixtures/merchant-roles-api-worker.php', $this->path, (string) $userId, base64_encode(json_encode($request, JSON_THROW_ON_ERROR))],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error);
        self::assertMatchesRegularExpression('/HTTP_STATUS=(\d+)$/', $error);
        preg_match('/HTTP_STATUS=(\d+)$/', $error, $matches);
        return [(int) $matches[1], json_decode($output, true, 512, JSON_THROW_ON_ERROR)];
    }

    public function testRolesCanBeAddedAndRemovedIndependently(): void
    {
        $add = ['merchant_id' => 1, 'staff_action' => 'add', 'target_email' => 'owner@example.test', 'staff_role' => 'delivery'];
        self::assertSame(200, $this->api(2, $add)[0]);
        self::assertSame(['delivery', 'owner'], $this->db->query("SELECT staff_role FROM neighborhub_merchant_users WHERE merchant_id = 1 AND user_id = 2 ORDER BY staff_role")->fetchAll(PDO::FETCH_COLUMN));
        self::assertSame(400, $this->api(2, $add)[0]);

        $deliveryId = (int) $this->db->query("SELECT id FROM neighborhub_merchant_users WHERE merchant_id = 1 AND user_id = 2 AND staff_role = 'delivery'")->fetchColumn();
        self::assertSame(404, $this->api(2, ['merchant_id' => 1, 'staff_action' => 'remove', 'staff_relation_id' => 3])[0]);
        self::assertSame(200, $this->api(2, ['merchant_id' => 1, 'staff_action' => 'remove', 'staff_relation_id' => $deliveryId])[0]);
        self::assertSame('owner', $this->db->query("SELECT staff_role FROM neighborhub_merchant_users WHERE merchant_id = 1 AND user_id = 2")->fetchColumn());
    }

    public function testOnlyAnActiveOwnerCanManageRoles(): void
    {
        $add = ['merchant_id' => 1, 'staff_action' => 'add', 'target_email' => 'staff@example.test', 'staff_role' => 'staff', 'user_id' => 2];
        self::assertSame(403, $this->api(3, $add)[0]);
        $this->db->exec("INSERT INTO neighborhub_merchant_users (merchant_id, user_id, staff_role, status) VALUES (1, 2, 'delivery', 'active')");
        $this->db->exec("UPDATE neighborhub_merchant_users SET id = 100 WHERE merchant_id = 1 AND user_id = 2 AND staff_role = 'owner'");
        self::assertSame(200, $this->api(2, $add)[0]);
        $this->db->exec("UPDATE neighborhub_merchant_users SET status = 'inactive' WHERE merchant_id = 1 AND user_id = 2 AND staff_role = 'owner'");
        self::assertSame(403, $this->api(2, $add)[0]);
    }

    public function testMysqlMigrationPreservesRolesAndUniqueConstraint(): void
    {
        $dsn = getenv('MERCHANT_ROLES_TEST_MYSQL_DSN');
        if (!$dsn) {
            $this->markTestSkipped('Set MERCHANT_ROLES_TEST_MYSQL_DSN to an empty isolated merchant_roles_test_* database.');
        }
        $db = new PDO($dsn, getenv('MERCHANT_ROLES_TEST_MYSQL_USER'), getenv('MERCHANT_ROLES_TEST_MYSQL_PASSWORD'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        if (!str_starts_with((string) $db->query('SELECT DATABASE()')->fetchColumn(), 'merchant_roles_test_')) {
            self::fail('Migration tests require an isolated database named merchant_roles_test_*.');
        }
        self::assertSame(0, (int) $db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn());
        $db->exec('CREATE TABLE merchants (id INT PRIMARY KEY) ENGINE=InnoDB');
        $db->exec('CREATE TABLE users (id INT PRIMARY KEY) ENGINE=InnoDB');
        $db->exec("CREATE TABLE neighborhub_merchant_users (
            id INT AUTO_INCREMENT PRIMARY KEY, merchant_id INT NOT NULL, user_id INT NOT NULL,
            staff_role VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL,
            UNIQUE KEY unique_merchant_user (merchant_id, user_id),
            FOREIGN KEY (merchant_id) REFERENCES merchants(id),
            FOREIGN KEY (user_id) REFERENCES users(id)
        ) ENGINE=InnoDB");
        $db->exec('INSERT INTO merchants VALUES (1)');
        $db->exec('INSERT INTO users VALUES (2)');
        $db->exec("INSERT INTO neighborhub_merchant_users (merchant_id, user_id, staff_role, status) VALUES (1, 2, 'owner', 'active')");

        $migration = require __DIR__ . '/../../html/apps/neighborhub/migrations/20261229090000_merchant_multiple_roles.php';
        $migration['up']($db);
        $migration['up']($db);
        $migration['verify']($db);
        $db->exec("INSERT INTO neighborhub_merchant_users (merchant_id, user_id, staff_role, status) VALUES (1, 2, 'delivery', 'active')");
        self::assertSame(['delivery', 'owner'], $db->query('SELECT staff_role FROM neighborhub_merchant_users ORDER BY staff_role')->fetchAll(PDO::FETCH_COLUMN));
        try {
            $db->exec("INSERT INTO neighborhub_merchant_users (merchant_id, user_id, staff_role, status) VALUES (1, 2, 'delivery', 'active')");
            self::fail('The same merchant role must not be inserted twice.');
        } catch (PDOException $exception) {
            self::assertSame('23000', $exception->getCode());
        }
        try {
            $db->exec('DELETE FROM merchants WHERE id = 1');
            self::fail('The merchant foreign key must remain enforced.');
        } catch (PDOException $exception) {
            self::assertSame('23000', $exception->getCode());
        }
    }
}
