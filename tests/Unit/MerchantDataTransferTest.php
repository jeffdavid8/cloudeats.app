<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../html/apps/neighborhub/includes/classes/MerchantDataTransfer.class.php';

final class MerchantDataTransferTest extends TestCase
{
    private PDO $db;
    private $originalDb;
    private MerchantDataTransfer $transfer;

    protected function setUp(): void
    {
        $this->originalDb = App::getInstance()->db;
        $socket = getenv('MERCHANT_DATA_TEST_MYSQL_SOCKET');
        if ($socket) {
            $this->db = new PDO(
                'mysql:unix_socket=' . $socket . ';dbname=merchant_transfer_fixture;charset=utf8mb4',
                'merchant_transfer_fixture',
                'merchant-transfer-fixture-only',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
            );
        } else {
            $this->db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $this->db->exec('PRAGMA foreign_keys = ON');
            $this->db->sqliteCreateFunction('NOW', static fn() => '2027-01-01 00:00:00');
            $this->db->sqliteCreateFunction('ST_PointFromText', static fn($point) => $point);
        }
        $schema = "
            CREATE TABLE neighborhub_merchants (
              id INTEGER PRIMARY KEY, business_name TEXT, description TEXT, keywords TEXT,
              store_hours TEXT, address TEXT, city TEXT, state TEXT, zip_code TEXT,
              latitude REAL, longitude REAL, location TEXT, phone TEXT, email TEXT,
              messenger TEXT, website TEXT, facebook TEXT, google TEXT, image_url TEXT,
              delivery_assignment_mode VARCHAR(20) DEFAULT 'auto', delivery_max_distance REAL DEFAULT 7, meta TEXT
            );
            CREATE TABLE neighborhub_products (
              id INTEGER PRIMARY KEY AUTOINCREMENT, merchant_id INTEGER, name TEXT, description TEXT,
              price REAL, id_required INTEGER, tags TEXT, sku TEXT, is_available INTEGER,
              image_url TEXT, type TEXT, meta TEXT
            );
            CREATE TABLE neighborhub_menus (
              id INTEGER PRIMARY KEY AUTOINCREMENT, merchant_id INTEGER, name TEXT, description TEXT,
              is_active INTEGER, sort_order INTEGER, status TEXT, type TEXT, meta TEXT
            );
            CREATE TABLE neighborhub_menu_categories (
              id INTEGER PRIMARY KEY AUTOINCREMENT, menu_id INTEGER REFERENCES neighborhub_menus(id) ON DELETE CASCADE,
              name TEXT, sort_order INTEGER, status TEXT, type TEXT, meta TEXT
            );
            CREATE TABLE neighborhub_menu_items (
              id INTEGER PRIMARY KEY AUTOINCREMENT, category_id INTEGER REFERENCES neighborhub_menu_categories(id) ON DELETE CASCADE,
              product_id INTEGER REFERENCES neighborhub_products(id), override_price REAL, is_available INTEGER,
              sort_order INTEGER, type TEXT, meta TEXT, UNIQUE(category_id, product_id)
            );
            CREATE TABLE neighborhub_images (
              id INTEGER PRIMARY KEY AUTOINCREMENT, parent_type TEXT, parent_id INTEGER,
              image_url TEXT, type TEXT, meta TEXT, sort_order INTEGER
            );
            CREATE TABLE neighborhub_merchant_storefronts (
              id INTEGER PRIMARY KEY AUTOINCREMENT, merchant_id INTEGER UNIQUE, draft_config TEXT, published_config TEXT,
              draft_updated_at TEXT, published_at TEXT, updated_by INTEGER
            );
            CREATE TABLE neighborhub_order_items (
              id INTEGER PRIMARY KEY, product_id INTEGER REFERENCES neighborhub_products(id)
            );
            INSERT INTO neighborhub_merchants (id, business_name, store_hours, latitude, longitude, meta)
              VALUES (1, 'Source', '{\"weekly\":{}}', 40, -75, '{\"order_accept_timeout_minutes\":15}'),
                     (2, 'Destination', '{\"weekly\":{}}', 41, -76, '{\"other_setting\":\"preserved\"}');
            INSERT INTO neighborhub_products VALUES
              (5, 1, 'New product', 'Description', 12.5, 0, '', 'sku', 1, 'https://storage.googleapis.com/bucket/product.png', 'default', '{}'),
              (6, 2, 'Old product', '', 9, 0, '', '', 1, NULL, 'default', '{}');
            INSERT INTO neighborhub_order_items VALUES (1, 6);
            INSERT INTO neighborhub_menus VALUES
              (7, 1, 'New menu', NULL, 1, 0, 'active', 'default', '{}'),
              (8, 2, 'Old menu', NULL, 1, 0, 'active', 'default', '{}');
            INSERT INTO neighborhub_menu_categories VALUES (9, 7, 'Meals', 0, 'active', 'default', '{}');
            INSERT INTO neighborhub_menu_items VALUES (10, 9, 5, 11, 1, 0, 'default', '{}');
            INSERT INTO neighborhub_images VALUES
              (11, 'merchant', 1, 'https://storage.googleapis.com/bucket/hero.png', 'default', '{}', 0),
              (12, 'product', 5, 'https://storage.googleapis.com/bucket/gallery.png', 'default', '{}', 0);
        ";
        if ($socket) {
            $schema = str_replace('INTEGER PRIMARY KEY AUTOINCREMENT', 'INTEGER PRIMARY KEY AUTO_INCREMENT', $schema);
            $schema = str_replace('location TEXT', 'location GEOMETRY', $schema);
        }
        $this->db->exec($schema);
        App::getInstance()->db = $this->db;
        $source = MerchantStorefront::defaultConfiguration();
        $source['assets']['hero_id'] = 11;
        $source['blocks'] = [
            ['type' => 'featured_product', 'content' => ['product_id' => 5]],
            ['type' => 'image_text', 'content' => ['image_id' => 11]],
        ];
        $default = MerchantStorefront::defaultConfiguration();
        $stmt = $this->db->prepare('INSERT INTO neighborhub_merchant_storefronts (merchant_id, draft_config, published_config) VALUES (?, ?, ?)');
        $stmt->execute([1, json_encode($source), json_encode($default)]);
        $stmt->execute([2, json_encode($default), json_encode($default)]);
        $this->transfer = new MerchantDataTransfer($this->db);
    }

    protected function tearDown(): void
    {
        App::getInstance()->db = $this->originalDb;
    }

    public function testPreviewAndImportRemapReferencesAndPreserveOrders(): void
    {
        $sections = ['general', 'menu', 'storefront'];
        $file = $this->transfer->export(1, $sections);
        $preview = $this->transfer->process(2, $file, $sections, 1, true, true);
        self::assertSame('Destination', $this->db->query('SELECT business_name FROM neighborhub_merchants WHERE id = 2')->fetchColumn());
        self::assertSame(1, (int)$this->db->query('SELECT is_available FROM neighborhub_products WHERE id = 6')->fetchColumn());

        $this->transfer->process(2, $file, $sections, 1, true, false, $preview['fingerprint']);
        self::assertSame('Source', $this->db->query('SELECT business_name FROM neighborhub_merchants WHERE id = 2')->fetchColumn());
        $meta = json_decode($this->db->query('SELECT meta FROM neighborhub_merchants WHERE id = 2')->fetchColumn(), true);
        self::assertSame('preserved', $meta['other_setting']);
        self::assertSame(15, $meta['order_accept_timeout_minutes']);
        self::assertSame(0, (int)$this->db->query('SELECT is_available FROM neighborhub_products WHERE id = 6')->fetchColumn());
        self::assertSame('Old product', $this->db->query('SELECT p.name FROM neighborhub_order_items o JOIN neighborhub_products p ON p.id = o.product_id WHERE o.id = 1')->fetchColumn());
        $newId = (int)$this->db->query("SELECT id FROM neighborhub_products WHERE merchant_id = 2 AND name = 'New product'")->fetchColumn();
        self::assertGreaterThan(0, $newId);
        self::assertSame($newId, (int)$this->db->query('SELECT i.product_id FROM neighborhub_menu_items i JOIN neighborhub_menu_categories c ON c.id = i.category_id JOIN neighborhub_menus m ON m.id = c.menu_id WHERE m.merchant_id = 2')->fetchColumn());
        self::assertSame(1, (int)$this->db->query("SELECT COUNT(*) FROM neighborhub_images WHERE parent_type = 'product' AND parent_id = $newId")->fetchColumn());
        $draft = MerchantStorefront::getByMerchantId(2, 'draft');
        $hero = $draft['assets']['hero_id'];
        self::assertNotSame(11, $hero);
        self::assertSame($newId, $draft['blocks'][0]['content']['product_id']);
        self::assertSame($hero, $draft['blocks'][1]['content']['image_id']);
        self::assertSame([], MerchantStorefront::getByMerchantId(2, 'published')['blocks']);
    }

    public function testChangedDestinationRejectsPreviouslyPreviewedImport(): void
    {
        $file = $this->transfer->export(1, ['menu']);
        $preview = $this->transfer->process(2, $file, ['menu'], 1, true, true);
        $this->db->exec("UPDATE neighborhub_products SET name = 'Changed' WHERE id = 6");
        try {
            $this->transfer->process(2, $file, ['menu'], 1, true, false, $preview['fingerprint']);
            self::fail('A stale preview must not be imported.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('changed', $e->getMessage());
        }
        self::assertSame('Old menu', $this->db->query('SELECT name FROM neighborhub_menus WHERE id = 8')->fetchColumn());
        self::assertSame(1, (int)$this->db->query('SELECT is_available FROM neighborhub_products WHERE id = 6')->fetchColumn());
    }

    public function testLiveFeaturedProductBlocksMenuImport(): void
    {
        $config = MerchantStorefront::defaultConfiguration();
        $config['blocks'] = [['type' => 'featured_product', 'content' => ['product_id' => 6]]];
        $stmt = $this->db->prepare('UPDATE neighborhub_merchant_storefronts SET published_config = ? WHERE merchant_id = 2');
        $stmt->execute([json_encode($config)]);
        $file = $this->transfer->export(1, ['menu']);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('published storefront features a product');
        $this->transfer->process(2, $file, ['menu'], 1, true, true);
    }

    public function testStorefrontWithFeaturedProductRequiresImportedMenu(): void
    {
        $file = $this->transfer->export(1, ['storefront']);
        try {
            $this->transfer->process(2, $file, ['storefront'], 1, true, true);
            self::fail('Unmapped product references must be rejected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('featured product', $e->getMessage());
        }
        self::assertSame(0, (int)$this->db->query("SELECT COUNT(*) FROM neighborhub_images WHERE parent_type = 'merchant' AND parent_id = 2")->fetchColumn());
    }

    public function testInvalidMenuReferenceDoesNotChangeDestination(): void
    {
        $file = $this->transfer->export(1, ['menu']);
        $file['sections']['menu']['menus'][0]['categories'][0]['items'][0]['product_id'] = 999;
        try {
            $this->transfer->process(2, $file, ['menu'], 1, true, true);
            self::fail('Missing products must be rejected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('references a product', $e->getMessage());
        }
        self::assertSame(1, (int)$this->db->query('SELECT is_available FROM neighborhub_products WHERE id = 6')->fetchColumn());
    }

    public function testInvalidStorefrontRollsBackMenuAndImageWrites(): void
    {
        $file = $this->transfer->export(1, ['menu', 'storefront']);
        $file['sections']['storefront']['configuration']['theme'] = 'unsupported';
        try {
            $this->transfer->process(2, $file, ['menu', 'storefront'], 1, true, true);
            self::fail('An invalid storefront must reject the entire import.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Unsupported storefront theme', $e->getMessage());
        }
        self::assertSame('Old menu', $this->db->query('SELECT name FROM neighborhub_menus WHERE id = 8')->fetchColumn());
        self::assertSame(1, (int)$this->db->query('SELECT is_available FROM neighborhub_products WHERE id = 6')->fetchColumn());
        self::assertSame(0, (int)$this->db->query("SELECT COUNT(*) FROM neighborhub_images WHERE parent_type = 'merchant' AND parent_id = 2")->fetchColumn());
    }

    public function testUnsafeWebsiteAndProductBuilderAreRejected(): void
    {
        $general = $this->transfer->export(1, ['general']);
        $general['sections']['general']['website'] = 'javascript:alert(1)';
        try {
            $this->transfer->process(2, $general, ['general'], 1, true, true);
            self::fail('Unsafe links must be rejected.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('website', $e->getMessage());
        }
        $menu = $this->transfer->export(1, ['menu']);
        $menu['sections']['menu']['products'][0]['meta'] = '{"form_builder":{"builder_template":"../../secret"}}';
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('builder template');
        $this->transfer->process(2, $menu, ['menu'], 1, true, true);
    }
}
