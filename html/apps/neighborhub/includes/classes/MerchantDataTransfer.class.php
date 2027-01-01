<?php
if (!defined('MB_RUNNING')) exit;

/**
 * Portable merchant configuration. Database IDs in a file are local references,
 * never IDs to update in the destination database.
 */
class MerchantDataTransfer
{
    private const GENERAL = [
        'business_name', 'description', 'keywords', 'store_hours', 'address',
        'city', 'state', 'zip_code', 'latitude', 'longitude', 'phone', 'email',
        'messenger', 'website', 'facebook', 'google', 'image_url',
        'delivery_assignment_mode', 'delivery_max_distance',
    ];
    private const PRODUCT = [
        'id', 'name', 'description', 'price', 'id_required', 'tags', 'sku',
        'is_available', 'image_url', 'type', 'meta',
    ];
    private const MENU = ['id', 'name', 'description', 'is_active', 'sort_order', 'status', 'type', 'meta'];
    private const CATEGORY = ['id', 'name', 'sort_order', 'status', 'type', 'meta'];
    private const ITEM = ['product_id', 'override_price', 'is_available', 'sort_order', 'type', 'meta'];
    private const IMAGE = ['id', 'image_url', 'type', 'meta', 'sort_order'];

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function export(int $merchantId, array $sections): array
    {
        $sections = self::sections($sections);
        $merchant = $this->one(
            'SELECT ' . implode(', ', self::GENERAL) . ', meta FROM neighborhub_merchants WHERE id = ?',
            [$merchantId]
        );
        if (!$merchant) {
            throw new InvalidArgumentException('Merchant not found.');
        }

        $data = [];
        if (in_array('general', $sections, true)) {
            $merchant['order_accept_timeout_minutes'] = Merchant::getOrderAcceptTimeoutMinutes($merchant);
            unset($merchant['meta']);
            $data['general'] = $merchant;
        }
        if (in_array('menu', $sections, true)) {
            $products = $this->rows(
                'SELECT ' . implode(', ', self::PRODUCT) . ' FROM neighborhub_products WHERE merchant_id = ? ORDER BY id',
                [$merchantId]
            );
            foreach ($products as &$product) {
                $product['images'] = $this->images('product', (int)$product['id']);
            }
            unset($product);
            $menus = $this->rows(
                'SELECT ' . implode(', ', self::MENU) . ' FROM neighborhub_menus WHERE merchant_id = ? ORDER BY id',
                [$merchantId]
            );
            foreach ($menus as &$menu) {
                $menu['categories'] = $this->rows(
                    'SELECT ' . implode(', ', self::CATEGORY) . ' FROM neighborhub_menu_categories WHERE menu_id = ? ORDER BY id',
                    [$menu['id']]
                );
                foreach ($menu['categories'] as &$category) {
                    $category['items'] = $this->rows(
                        'SELECT ' . implode(', ', self::ITEM) . ' FROM neighborhub_menu_items WHERE category_id = ? ORDER BY id',
                        [$category['id']]
                    );
                }
                unset($category);
            }
            unset($menu);
            $data['menu'] = ['products' => $products, 'menus' => $menus];
        }
        if (in_array('storefront', $sections, true)) {
            $data['storefront'] = [
                'configuration' => MerchantStorefront::getByMerchantId($merchantId, 'draft'),
                'images' => $this->images('merchant', $merchantId),
            ];
        }
        return ['format' => 'neighborhub-merchant-data', 'version' => 1, 'sections' => $data];
    }

    /**
     * Preview executes the same operations as import and rolls them back.
     * The caller must bind the returned fingerprint to the file and user session.
     */
    public function process(int $merchantId, array $file, array $sections, int $userId, bool $isAdmin, bool $preview, ?string $expectedFingerprint = null): array
    {
        $sections = self::sections($sections);
        self::validateFile($file, $sections);
        $this->db->beginTransaction();
        try {
            $this->lockDestination($merchantId);
            $before = $this->export($merchantId, ['general', 'menu', 'storefront']);
            $published = MerchantStorefront::getByMerchantId($merchantId, 'published');
            $fingerprint = hash('sha256', json_encode([$before, $published], JSON_THROW_ON_ERROR));
            if (!$preview && ($expectedFingerprint === null || !hash_equals($expectedFingerprint, $fingerprint))) {
                throw new InvalidArgumentException('The destination has changed. Preview the import again.');
            }
            $data = $file['sections'];
            $summary = [
                'sections' => $sections,
                'existing_products' => count($before['sections']['menu']['products']),
                'existing_menus' => count($before['sections']['menu']['menus']),
                'imported_products' => isset($data['menu']) && in_array('menu', $sections, true) ? count($data['menu']['products']) : 0,
                'imported_menus' => isset($data['menu']) && in_array('menu', $sections, true) ? count($data['menu']['menus']) : 0,
            ];
            if (in_array('general', $sections, true)) {
                $summary['current_business_name'] = $before['sections']['general']['business_name'];
                $summary['imported_business_name'] = $data['general']['business_name'];
                $summary['general_fields'] = array_values(array_filter(
                    array_keys($data['general']),
                    static function ($key) use ($before, $data) {
                        return $before['sections']['general'][$key] != $data['general'][$key];
                    }
                ));
            }
            if (in_array('menu', $sections, true)) {
                foreach ($published['blocks'] as $block) {
                    if (($block['type'] ?? '') === 'featured_product' && !empty($block['content']['product_id'])) {
                        throw new InvalidArgumentException('The published storefront features a product. Remove its featured-product block and publish the storefront before replacing the menu.');
                    }
                }
            }
            if (in_array('general', $sections, true)) {
                $this->importGeneral($merchantId, $data['general']);
            }
            $productIds = [];
            if (in_array('menu', $sections, true)) {
                $productIds = $this->importMenu($merchantId, $data['menu']);
            }
            if (in_array('storefront', $sections, true)) {
                $this->importStorefront($merchantId, $data['storefront'], $productIds, $userId, $isAdmin);
            }
            if ($preview) {
                $this->db->rollBack();
            } else {
                $this->db->commit();
            }
            return ['summary' => $summary, 'fingerprint' => $fingerprint];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function lockDestination(int $merchantId): void
    {
        $lock = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        if (!$this->one('SELECT id FROM neighborhub_merchants WHERE id = ?' . $lock, [$merchantId])) {
            throw new InvalidArgumentException('Merchant not found.');
        }
        foreach ([
            'SELECT id FROM neighborhub_products WHERE merchant_id = ?',
            'SELECT id FROM neighborhub_menus WHERE merchant_id = ?',
            'SELECT c.id FROM neighborhub_menu_categories c JOIN neighborhub_menus m ON m.id = c.menu_id WHERE m.merchant_id = ?',
            'SELECT i.id FROM neighborhub_menu_items i JOIN neighborhub_menu_categories c ON c.id = i.category_id JOIN neighborhub_menus m ON m.id = c.menu_id WHERE m.merchant_id = ?',
            'SELECT id FROM neighborhub_merchant_storefronts WHERE merchant_id = ?',
            "SELECT id FROM neighborhub_images WHERE parent_type = 'merchant' AND parent_id = ?",
            "SELECT i.id FROM neighborhub_images i JOIN neighborhub_products p ON p.id = i.parent_id WHERE i.parent_type = 'product' AND p.merchant_id = ?",
        ] as $query) {
            $this->rows($query . $lock, [$merchantId]);
        }
    }

    private function importGeneral(int $merchantId, array $general): void
    {
        $columns = self::GENERAL;
        $sets = array_map(static function ($field) { return $field . ' = ?'; }, $columns);
        $values = array_map(static function ($field) use ($general) { return $general[$field]; }, $columns);
        $latitude = $general['latitude'];
        $longitude = $general['longitude'];
        $sets[] = 'location = ST_PointFromText(?)';
        $values[] = $latitude === null ? 'POINT(0 0)' : 'POINT(' . $longitude . ' ' . $latitude . ')';
        $stored = $this->one('SELECT meta FROM neighborhub_merchants WHERE id = ?', [$merchantId]);
        $meta = json_decode($stored['meta'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($meta)) {
            throw new InvalidArgumentException('The destination merchant metadata is invalid.');
        }
        $meta['order_accept_timeout_minutes'] = (int)$general['order_accept_timeout_minutes'];
        $sets[] = 'meta = ?';
        $values[] = json_encode($meta, JSON_THROW_ON_ERROR);
        $values[] = $merchantId;
        $this->execute('UPDATE neighborhub_merchants SET ' . implode(', ', $sets) . ' WHERE id = ?', $values);
    }

    private function importMenu(int $merchantId, array $menu): array
    {
        $this->execute('UPDATE neighborhub_products SET is_available = 0 WHERE merchant_id = ?', [$merchantId]);
        $this->execute('DELETE FROM neighborhub_menus WHERE merchant_id = ?', [$merchantId]);
        $productIds = [];
        foreach ($menu['products'] as $product) {
            $oldId = (string)$product['id'];
            $images = $product['images'];
            unset($product['id'], $product['images']);
            $product['merchant_id'] = $merchantId;
            $newId = $this->insert('neighborhub_products', $product);
            $productIds[$oldId] = $newId;
            foreach ($images as $image) {
                $this->insertImage('product', $newId, $image);
            }
        }
        foreach ($menu['menus'] as $sourceMenu) {
            $categories = $sourceMenu['categories'];
            unset($sourceMenu['id'], $sourceMenu['categories']);
            $sourceMenu['merchant_id'] = $merchantId;
            $menuId = $this->insert('neighborhub_menus', $sourceMenu);
            foreach ($categories as $category) {
                $items = $category['items'];
                unset($category['id'], $category['items']);
                $category['menu_id'] = $menuId;
                $categoryId = $this->insert('neighborhub_menu_categories', $category);
                foreach ($items as $item) {
                    $sourceId = (string)$item['product_id'];
                    if (!isset($productIds[$sourceId])) {
                        throw new InvalidArgumentException('A menu item references a product not present in the file.');
                    }
                    $item['product_id'] = $productIds[$sourceId];
                    $item['category_id'] = $categoryId;
                    $this->insert('neighborhub_menu_items', $item);
                }
            }
        }
        return $productIds;
    }

    private function importStorefront(int $merchantId, array $storefront, array $productIds, int $userId, bool $isAdmin): void
    {
        $imageIds = [];
        foreach ($storefront['images'] as $image) {
            $imageIds[(string)$image['id']] = $this->insertImage('merchant', $merchantId, $image);
        }
        $configuration = $storefront['configuration'];
        foreach (['logo_id', 'hero_id'] as $key) {
            if (!empty($configuration['assets'][$key])) {
                $configuration['assets'][$key] = self::mappedId($imageIds, $configuration['assets'][$key], 'storefront image');
            }
        }
        if (isset($configuration['blocks'])) {
            foreach ($configuration['blocks'] as &$block) {
                if (($block['type'] ?? '') === 'image_text' && !empty($block['content']['image_id'])) {
                    $block['content']['image_id'] = self::mappedId($imageIds, $block['content']['image_id'], 'storefront image');
                }
                if (($block['type'] ?? '') === 'featured_product' && !empty($block['content']['product_id'])) {
                    $block['content']['product_id'] = self::mappedId($productIds, $block['content']['product_id'], 'featured product; select menu data as well');
                }
            }
            unset($block);
        }
        MerchantStorefront::saveDraft($merchantId, $configuration, $userId, $isAdmin);
    }

    private static function mappedId(array $ids, $id, string $kind): int
    {
        if (filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false || !isset($ids[(string)$id])) {
            throw new InvalidArgumentException('Missing ' . $kind . ' in the selected import data.');
        }
        return $ids[(string)$id];
    }

    private function insertImage(string $type, int $parentId, array $image): int
    {
        unset($image['id']);
        $image['parent_type'] = $type;
        $image['parent_id'] = $parentId;
        return $this->insert('neighborhub_images', $image);
    }

    private function images(string $type, int $parentId): array
    {
        return $this->rows(
            'SELECT ' . implode(', ', self::IMAGE) . ' FROM neighborhub_images WHERE parent_type = ? AND parent_id = ? ORDER BY id',
            [$type, $parentId]
        );
    }

    private function insert(string $table, array $values): int
    {
        $columns = array_keys($values);
        $this->execute(
            'INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')',
            array_values($values)
        );
        return (int)$this->db->lastInsertId();
    }

    private function execute(string $query, array $values): PDOStatement
    {
        $stmt = $this->db->prepare($query);
        if (!$stmt->execute($values)) {
            throw new RuntimeException('Merchant data database operation failed.');
        }
        return $stmt;
    }

    private function rows(string $query, array $values): array
    {
        return $this->execute($query, $values)->fetchAll(PDO::FETCH_ASSOC);
    }

    private function one(string $query, array $values): ?array
    {
        return $this->execute($query, $values)->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private static function sections(array $sections): array
    {
        foreach ($sections as $section) {
            if (!is_string($section)) {
                throw new InvalidArgumentException('Select one or more valid data sections.');
            }
        }
        if (!$sections || count($sections) !== count(array_unique($sections)) || array_diff($sections, ['general', 'storefront', 'menu'])) {
            throw new InvalidArgumentException('Select one or more valid data sections.');
        }
        sort($sections);
        return $sections;
    }

    private static function validateFile(array $file, array $sections): void
    {
        self::keys($file, ['format', 'version', 'sections']);
        if ($file['format'] !== 'neighborhub-merchant-data' || $file['version'] !== 1 || !is_array($file['sections'])) {
            throw new InvalidArgumentException('Unsupported merchant data file or version.');
        }
        if (array_diff(array_keys($file['sections']), ['general', 'storefront', 'menu'])) {
            throw new InvalidArgumentException('The file contains an unknown data section.');
        }
        foreach ($sections as $section) {
            if (!isset($file['sections'][$section]) || !is_array($file['sections'][$section])) {
                throw new InvalidArgumentException('The selected ' . $section . ' section is missing.');
            }
        }
        if (in_array('general', $sections, true)) {
            $row = $file['sections']['general'];
            self::keys($row, array_merge(self::GENERAL, ['order_accept_timeout_minutes']));
            self::fields($row);
            if (!is_string($row['business_name']) || trim($row['business_name']) === '') {
                throw new InvalidArgumentException('A business name is required.');
            }
            if (($row['latitude'] === null) !== ($row['longitude'] === null) ||
                ($row['latitude'] !== null && (!is_numeric($row['latitude']) || !is_numeric($row['longitude']) ||
                    abs((float)$row['latitude']) > 90 || abs((float)$row['longitude']) > 180))) {
                throw new InvalidArgumentException('The merchant coordinates are invalid.');
            }
            if ($row['store_hours'] !== null) {
                Merchant::encodeStoreHours($row['store_hours']);
            }
            foreach (['website', 'facebook', 'google', 'messenger'] as $field) {
                if ($row[$field] !== null && $row[$field] !== '' &&
                    (!filter_var($row[$field], FILTER_VALIDATE_URL) ||
                        !in_array(strtolower((string)parse_url($row[$field], PHP_URL_SCHEME)), ['http', 'https'], true))) {
                    throw new InvalidArgumentException('Invalid ' . $field . ' URL.');
                }
            }
            if (!in_array($row['delivery_assignment_mode'], ['auto', 'manual', 'disabled'], true) ||
                !is_numeric($row['delivery_max_distance']) || (float)$row['delivery_max_distance'] < 0 ||
                (float)$row['delivery_max_distance'] > 99999999.99) {
                throw new InvalidArgumentException('Invalid delivery settings.');
            }
            $timeout = filter_var($row['order_accept_timeout_minutes'], FILTER_VALIDATE_INT);
            if ($timeout === false || $timeout < 0 || $timeout > Merchant::MAX_ORDER_ACCEPT_TIMEOUT_MINUTES) {
                throw new InvalidArgumentException('Invalid order acceptance timeout.');
            }
        }
        if (in_array('menu', $sections, true)) {
            $menu = $file['sections']['menu'];
            self::keys($menu, ['products', 'menus']);
            self::listValue($menu['products']);
            self::listValue($menu['menus']);
            $productIds = [];
            foreach ($menu['products'] as $product) {
                self::keys($product, array_merge(self::PRODUCT, ['images']));
                self::fields($product);
                self::uniqueId($productIds, $product['id']);
                if ($product['price'] === null) {
                    throw new InvalidArgumentException('A product price is required.');
                }
                $metadata = json_decode($product['meta'], true);
                if (!is_array($metadata)) {
                    throw new InvalidArgumentException('Product metadata must be a JSON object or array.');
                }
                if (isset($metadata['form_builder']) && !is_array($metadata['form_builder'])) {
                    throw new InvalidArgumentException('Invalid product builder configuration.');
                }
                if (isset($metadata['form_builder']['steps']) && !is_array($metadata['form_builder']['steps'])) {
                    throw new InvalidArgumentException('Invalid product builder steps.');
                }
                $template = $metadata['form_builder']['builder_template'] ?? null;
                if ($template !== null && (!is_string($template) || !preg_match('/\\A[a-z0-9_-]+\\z/i', $template))) {
                    throw new InvalidArgumentException('Invalid product builder template.');
                }
                self::imagesValid($product['images']);
            }
            $menuIds = [];
            $categoryIds = [];
            foreach ($menu['menus'] as $sourceMenu) {
                self::keys($sourceMenu, array_merge(self::MENU, ['categories']));
                self::fields($sourceMenu);
                if (preg_match_all('/./us', $sourceMenu['name']) > 100 ||
                    ($sourceMenu['description'] !== null && preg_match_all('/./us', $sourceMenu['description']) > 255)) {
                    throw new InvalidArgumentException('A menu name or description is too long.');
                }
                self::uniqueId($menuIds, $sourceMenu['id']);
                self::listValue($sourceMenu['categories']);
                foreach ($sourceMenu['categories'] as $category) {
                    self::keys($category, array_merge(self::CATEGORY, ['items']));
                    self::fields($category);
                    if (preg_match_all('/./us', $category['name']) > 100) {
                        throw new InvalidArgumentException('A category name is too long.');
                    }
                    self::uniqueId($categoryIds, $category['id']);
                    self::listValue($category['items']);
                    $assigned = [];
                    foreach ($category['items'] as $item) {
                        self::keys($item, self::ITEM);
                        self::fields($item);
                        self::uniqueId($assigned, $item['product_id']);
                        if (!isset($productIds[(string)$item['product_id']])) {
                            throw new InvalidArgumentException('A menu item references a product not present in the file.');
                        }
                    }
                }
            }
        }
        if (in_array('storefront', $sections, true)) {
            $storefront = $file['sections']['storefront'];
            self::keys($storefront, ['configuration', 'images']);
            if (!is_array($storefront['configuration'])) {
                throw new InvalidArgumentException('Invalid storefront configuration.');
            }
            $config = $storefront['configuration'];
            foreach (['assets', 'colors', 'typography', 'visibility', 'blocks'] as $key) {
                if (isset($config[$key]) && !is_array($config[$key])) {
                    throw new InvalidArgumentException('Invalid storefront ' . $key . '.');
                }
            }
            foreach (['theme', 'layout', 'logo_style', 'custom_css'] as $key) {
                if (isset($config[$key]) && !is_string($config[$key])) {
                    throw new InvalidArgumentException('Invalid storefront ' . $key . '.');
                }
            }
            foreach ($config['assets'] ?? [] as $id) {
                if ($id !== null && $id !== '' && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                    throw new InvalidArgumentException('Invalid storefront asset reference.');
                }
            }
            foreach (['colors', 'typography'] as $key) {
                foreach ($config[$key] ?? [] as $value) {
                    if (!is_string($value)) {
                        throw new InvalidArgumentException('Invalid storefront ' . $key . '.');
                    }
                }
            }
            foreach ($config['visibility'] ?? [] as $value) {
                if (!is_bool($value)) {
                    throw new InvalidArgumentException('Invalid storefront visibility.');
                }
            }
            foreach ($config['blocks'] ?? [] as $block) {
                if (!is_array($block) || (isset($block['content']) && !is_array($block['content']))) {
                    throw new InvalidArgumentException('Invalid storefront block.');
                }
                foreach (['title', 'text', 'label', 'url'] as $field) {
                    if (isset($block['content'][$field]) && !is_string($block['content'][$field])) {
                        throw new InvalidArgumentException('Invalid storefront block content.');
                    }
                }
            }
            self::imagesValid($storefront['images']);
        }
    }

    private static function keys($value, array $expected): void
    {
        if (!is_array($value) || count($value) !== count($expected) || array_diff($expected, array_keys($value)) || array_diff(array_keys($value), $expected)) {
            throw new InvalidArgumentException('The file contains missing or unexpected fields.');
        }
    }

    private static function listValue($value): void
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > 10000) {
            throw new InvalidArgumentException('The file contains an invalid or oversized list.');
        }
    }

    private static function uniqueId(array &$seen, $id): void
    {
        if (filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false || isset($seen[(string)$id])) {
            throw new InvalidArgumentException('The file contains an invalid or duplicate reference ID.');
        }
        $seen[(string)$id] = true;
    }

    private static function imagesValid($images): void
    {
        self::listValue($images);
        $seen = [];
        foreach ($images as $image) {
            self::keys($image, self::IMAGE);
            self::fields($image);
            self::uniqueId($seen, $image['id']);
            if (!$image['image_url']) {
                throw new InvalidArgumentException('An image URL is missing.');
            }
        }
    }

    private static function fields(array $row): void
    {
        $limits = [
            'business_name' => 255, 'description' => 65535, 'keywords' => 65535,
            'store_hours' => 65535, 'address' => 65535, 'city' => 100, 'state' => 100,
            'zip_code' => 20, 'phone' => 50, 'email' => 255, 'messenger' => 255,
            'website' => 255, 'facebook' => 255, 'google' => 255, 'image_url' => 2048,
            'delivery_assignment_mode' => 20,
            'name' => 255, 'tags' => 65535, 'sku' => 100, 'type' => 50, 'status' => 20,
            'meta' => 1048576,
        ];
        foreach ($limits as $field => $limit) {
            if (!array_key_exists($field, $row)) continue;
            $value = $row[$field];
            if ($value !== null && (!is_string($value) || ($length = preg_match_all('/./us', $value)) === false || $length > $limit)) {
                throw new InvalidArgumentException('Invalid or oversized ' . $field . '.');
            }
        }
        foreach (['name', 'meta'] as $required) {
            if (array_key_exists($required, $row) && (!is_string($row[$required]) || trim($row[$required]) === '')) {
                throw new InvalidArgumentException('A valid ' . $required . ' is required.');
            }
        }
        if (isset($row['meta'])) {
            json_decode($row['meta']);
            if (json_last_error() !== JSON_ERROR_NONE) throw new InvalidArgumentException('Invalid metadata JSON.');
        }
        if (isset($row['image_url']) && $row['image_url'] !== '' &&
            !preg_match('~^(https://[^\\s]+|/(?!/)[^\\s]*)$~i', $row['image_url'])) {
            throw new InvalidArgumentException('Image URLs must use HTTPS or a local path.');
        }
        foreach (['is_available', 'is_active', 'id_required'] as $field) {
            if (array_key_exists($field, $row) && !in_array($row[$field], [0, 1, '0', '1'], true)) {
                throw new InvalidArgumentException('Invalid ' . $field . '.');
            }
        }
        if (isset($row['sort_order']) && (filter_var($row['sort_order'], FILTER_VALIDATE_INT) === false || (int)$row['sort_order'] < 0 || (int)$row['sort_order'] > 2147483647)) {
            throw new InvalidArgumentException('Invalid sort order.');
        }
        foreach (['price', 'override_price'] as $field) {
            if (array_key_exists($field, $row) && $row[$field] !== null &&
                (!is_numeric($row[$field]) || (float)$row[$field] < 0 || (float)$row[$field] > 99999999.99)) {
                throw new InvalidArgumentException('Invalid ' . $field . '.');
            }
        }
        if (array_key_exists('status', $row) && !in_array($row['status'], ['active', 'inactive'], true)) {
            throw new InvalidArgumentException('Invalid menu status.');
        }
    }
}
