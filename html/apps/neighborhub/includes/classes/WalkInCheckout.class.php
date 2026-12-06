<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/WalkInPricing.class.php';

final class WalkInCheckout
{
    private PDO $db;
    private Closure $productIsAvailable;

    public function __construct(PDO $db, ?Closure $productIsAvailable = null)
    {
        $this->db = $db;
        $this->productIsAvailable = $productIsAvailable
            ?? static fn(int $productId, int $merchantId): bool => Menu::productHasActiveMenuAssignment($productId, $merchantId);
    }

    public function quote(int $merchantId, int $userId, array $request, bool $sandbox): array
    {
        if (getenv('HOLODECK_INSTANCE') === '1' && !$sandbox) {
            error_log('Holodeck rejected a non-sandbox walk-in quote.');
            throw new DomainException('Holodeck requires a sandbox merchant for walk-in checkout.');
        }
        $id = $request['quote_id'] ?? '';
        $method = $request['payment_method'] ?? '';
        $items = $request['items'] ?? null;
        if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/D', $id)
            || !in_array($method, ['CASH', 'EXTERNAL_CARD'], true)
            || !is_array($items) || !array_is_list($items) || count($items) < 1 || count($items) > 100) {
            throw new InvalidArgumentException('Invalid POS checkout request.');
        }
        $tips = WalkInPricing::cents($request['tips'] ?? '0');
        $requestHash = hash('sha256', json_encode(
            [$merchantId, $userId, $method, $items, $tips, $sandbox],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        ));
        $existing = $this->findQuote($id, false);
        if ($existing) {
            return $this->checkQuote($existing, $merchantId, $userId, $requestHash);
        }

        $productQuery = $this->db->prepare(
            'SELECT id, name, price, meta FROM neighborhub_products WHERE id = ? AND merchant_id = ? AND is_available = 1'
        );
        $lines = [];
        $subtotal = 0;
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['product_id'], $item['quantity'])
                || !is_int($item['product_id']) || $item['product_id'] < 1
                || !is_int($item['quantity']) || $item['quantity'] < 1 || $item['quantity'] > 100) {
                throw new InvalidArgumentException('Invalid POS order item or quantity.');
            }
            $productQuery->execute([$item['product_id'], $merchantId]);
            $product = $productQuery->fetch(PDO::FETCH_ASSOC);
            if (!$product || !($this->productIsAvailable)($item['product_id'], $merchantId)) {
                throw new DomainException('A selected product is no longer available for this merchant.');
            }
            $choices = $item['customizations'] ?? null;
            $unitPrice = WalkInPricing::priceItem($product, $choices);
            $subtotal += $unitPrice * $item['quantity'];
            $notes = $item['customer_notes'] ?? '';
            if (!is_string($notes) || mb_strlen($notes) > 50) {
                throw new InvalidArgumentException('Item notes must be 50 characters or fewer.');
            }
            $lines[] = [
                'product_id' => $item['product_id'],
                'name' => $product['name'],
                'quantity' => $item['quantity'],
                'unit_cents' => $unitPrice,
                'customizations' => $choices,
                'customer_notes' => $notes,
            ];
        }
        $tax = WalkInPricing::tax($subtotal);
        $total = $subtotal + $tax + $tips;
        if ($total > 9999999999) {
            throw new InvalidArgumentException('POS total exceeds the supported amount.');
        }
        $quote = [
            'quote_id' => $id,
            'merchant_id' => $merchantId,
            'payment_method' => $method,
            'sandbox_mode' => $sandbox,
            'items' => $lines,
            'subtotal_cents' => $subtotal,
            'tax_cents' => $tax,
            'tips_cents' => $tips,
            'total_cents' => $total,
        ];
        try {
            $statement = $this->db->prepare(
                'INSERT INTO neighborhub_pos_quotes
                 (id, merchant_id, created_by, request_hash, quote_json, payment_method, sandbox_mode)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([
                $id, $merchantId, $userId, $requestHash,
                json_encode($quote, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $method, (int) $sandbox,
            ]);
        } catch (PDOException $exception) {
            $existing = $this->findQuote($id, false);
            if (!$existing) {
                throw $exception;
            }
            return $this->checkQuote($existing, $merchantId, $userId, $requestHash);
        }
        return $quote;
    }

    public function complete(int $merchantId, int $userId, string $quoteId): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $quoteId)) {
            throw new InvalidArgumentException('Invalid quote identifier.');
        }
        $this->db->beginTransaction();
        try {
            $record = $this->findQuote($quoteId, true);
            if (!$record || (int) $record['merchant_id'] !== $merchantId || (int) $record['created_by'] !== $userId) {
                throw new DomainException('POS quote was not found for this staff member.');
            }
            $quote = json_decode($record['quote_json'], true, 512, JSON_THROW_ON_ERROR);
            $this->assertHolodeckSimulation($record, $quote, true);
            if ($record['order_id'] !== null) {
                $quote['order_id'] = (int) $record['order_id'];
                $this->db->commit();
                return $quote;
            }
            $statement = $this->db->prepare(
                "INSERT INTO neighborhub_orders
                 (order_number, customer_id, merchant_id, subtotal_amount, sales_tax, tips, total_amount,
                  processing_fee, platform_fee, delivery_requested, delivery_fee, pickup_address, delivery_address,
                  order_notes, state, order_type, payment_method, payment_status, payment_recorded_by, sandbox_mode, meta)
                 VALUES (?, NULL, ?, ?, ?, ?, ?, 0, 0, 0, 0, '', '', 'Counter POS transaction',
                         'PENDING_CONFIRMATION', 'WALK_IN', ?, ?, ?, ?, '{}')"
            );
            $statement->execute([
                'POS-' . strtoupper(bin2hex(random_bytes(12))),
                $merchantId,
                self::money($quote['subtotal_cents']),
                self::money($quote['tax_cents']),
                self::money($quote['tips_cents']),
                self::money($quote['total_cents']),
                $record['payment_method'],
                (int) $record['sandbox_mode'] ? 'SIMULATED' : 'PAID',
                $userId,
                (int) $record['sandbox_mode'],
            ]);
            $orderId = (int) $this->db->lastInsertId();
            $itemStatement = $this->db->prepare(
                'INSERT INTO neighborhub_order_items
                 (order_id, product_id, quantity, customer_notes, price_at_order, subtotal, meta)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($quote['items'] as $item) {
                $itemStatement->execute([
                    $orderId,
                    $item['product_id'],
                    $item['quantity'],
                    $item['customer_notes'],
                    self::money($item['unit_cents']),
                    self::money($item['unit_cents'] * $item['quantity']),
                    json_encode($item['customizations'] ?: new stdClass(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]);
            }
            $statement = $this->db->prepare('UPDATE neighborhub_pos_quotes SET order_id = ? WHERE id = ?');
            $statement->execute([$orderId, $quoteId]);
            $this->db->commit();
            $quote['order_id'] = $orderId;
            return $quote;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    private function findQuote(string $id, bool $lock): array|false
    {
        $statement = $this->db->prepare(
            'SELECT * FROM neighborhub_pos_quotes WHERE id = ?' . ($lock ? ' FOR UPDATE' : '')
        );
        $statement->execute([$id]);
        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    private function checkQuote(array $record, int $merchantId, int $userId, string $hash): array
    {
        if ((int) $record['merchant_id'] !== $merchantId || (int) $record['created_by'] !== $userId
            || !hash_equals($record['request_hash'], $hash)) {
            throw new DomainException('This quote identifier is already in use for a different request.');
        }
        $quote = json_decode($record['quote_json'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertHolodeckSimulation($record, $quote, false);
        if ($record['order_id'] !== null) {
            $quote['order_id'] = (int) $record['order_id'];
        }
        return $quote;
    }

    private function assertHolodeckSimulation(array $record, mixed $quote, bool $lockOrder): void
    {
        if (getenv('HOLODECK_INSTANCE') !== '1') {
            return;
        }
        $valid = in_array($record['sandbox_mode'] ?? null, [1, '1'], true)
            && is_array($quote) && ($quote['sandbox_mode'] ?? null) === true;
        if ($valid && $record['order_id'] !== null) {
            $statement = $this->db->prepare(
                'SELECT merchant_id, order_type, sandbox_mode, payment_status FROM neighborhub_orders WHERE id = ?'
                . ($lockOrder ? ' FOR UPDATE' : '')
            );
            $statement->execute([$record['order_id']]);
            $order = $statement->fetch(PDO::FETCH_ASSOC);
            $valid = $order !== false && (int) $order['merchant_id'] === (int) $record['merchant_id']
                && $order['order_type'] === 'WALK_IN'
                && in_array($order['sandbox_mode'], [1, '1'], true)
                && $order['payment_status'] === 'SIMULATED';
        }
        if (!$valid) {
            error_log('Holodeck rejected a non-simulated or inconsistent walk-in checkout.');
            throw new DomainException('Holodeck requires a simulated walk-in quote and order.');
        }
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
