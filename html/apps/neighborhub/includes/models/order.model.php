<?php
if (!defined('MB_RUNNING')) exit;

class Order
{

    public static function sanitize(&$order = null)
    {
        if (!$order) return;

        if (is_array($order)) {
            //$order['user_id'] = intval($order['user_id'] ?? 0);
            //$order['name'] = html_entity_decode(trim($order['name'])) ?? '';
            //$order['description'] = html_entity_decode(trim($order['description'])) ?? '';
            //$order['category'] = html_entity_decode(trim($order['category'])) ?? 'active';
            //$order['status'] = trim($order['status']) ?? 'active';

            // 🌟 Fix: Fallback to empty JSON string if meta is missing, empty, or an empty array
            if (!isset($order['meta']) || empty($order['meta'])) {
                $order['meta'] = '{}';
            } else {
                $order['meta'] = is_array($order['meta']) ? json_encode($order['meta']) : $order['meta'];
            }
            return;
        } else {
            //if (isset($order->id)) $order->id = intval($order->id);
            //if (isset($order->name)) $order->name = html_entity_decode(trim($order->name));
            //if (isset($order->description)) $order->description = html_entity_decode(trim($order->description));
            //if (isset($order->category)) $order->category = html_entity_decode(trim($order->category));
            //if (isset($order->status)) $order->status = trim($order->status);

            // 🌟 Fix: Fallback for Object structures
            if (!isset($order->meta) || empty($order->meta)) {
                $order->meta = '{}';
            } else {
                $order->meta = is_array($order->meta) || is_object($order->meta) ? json_encode($order->meta) : $order->meta;
            }
        }
    }

    /**
     * Create a new order with items
     * 
     * @param int $customerId
     * @param string $trackingToken Unique token for tracking order
     * @param int $merchantId
     * @param array $itemsArray - Array of ['product_id' => id, 'quantity' => qty, 'price_at_order' => price]
     * @param float $subtotal
     * @param float $totalAmount
     * @param string $pickupAddress
     * @param string $deliveryAddress
     * @param string $deliveryFee
     * @param string $notes
     * @return int|false Order ID on success, false on failure
     */
    public static function create($customerId, $trackingToken, $merchantId, $itemsArray, $subtotal, $processingFee, $platformFee, $deliveryRequested, $deliveryFee, $tips, $salesTax, $totalAmount, $pickupAddress, $deliveryAddress, $notes, $state = 'PENDING_CONFIRMATION', $stripePaymentIntentId = null, $meta = '{}', $sandboxMode = false)
    {
        try {
            $db = App::getInstance()->db;
            // Generate unique order number
            $orderNumber = self::generateOrderNumber();
            //error_log('here');
            //error_log(print_r($itemsArray, true));

            // Verify order number uniqueness
            $checkStmt = $db->prepare("SELECT id FROM neighborhub_orders WHERE order_number = ?");
            $checkStmt->execute([$orderNumber]);
            while ($checkStmt->fetch()) {
                $orderNumber = self::generateOrderNumber();
                $checkStmt->execute([$orderNumber]);
            }
            $sanitized = array(
                'customer_id' => $customerId,
                'merchant_id' => $merchantId,
                'total_amount' => $totalAmount,
                'pickup_address' => $pickupAddress,
                'delivery_address' => $deliveryAddress,
                'delivery_fee' => $deliveryFee,
                'order_notes' => $notes,
                'state' => $state,
                'meta' => $meta
            );
            self::sanitize($sanitized);

            // Begin transaction for order creation
            $db->beginTransaction();

            // Insert main order record
            $insertStmt = $db->prepare(
                "INSERT INTO neighborhub_orders 
                (order_number, customer_id, tracking_token, merchant_id, total_amount, subtotal_amount, sales_tax, tips, processing_fee, platform_fee, delivery_requested, delivery_fee, pickup_address, delivery_address, order_notes, state, stripe_payment_intent_id, sandbox_mode, meta, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())"
            );
            $insertStmt->execute([
                $orderNumber,
                $customerId,
                $trackingToken,
                $merchantId,
                $totalAmount,
                $subtotal,
                $salesTax,
                $tips,
                $processingFee,
                $platformFee,
                (int)$deliveryRequested,
                $deliveryFee,
                $pickupAddress,
                $deliveryAddress,
                $notes,
                $state,
                $stripePaymentIntentId,
                (int)$sandboxMode,
                $sanitized['meta']
            ]);

            $orderId = (int)$db->lastInsertId();

            // Insert order items
            foreach ($itemsArray as $item) {
                $itemStmt = $db->prepare(
                    "INSERT INTO neighborhub_order_items 
                    (order_id, product_id, quantity, price_at_order, subtotal, meta) 
                    VALUES (?, ?, ?, ?, ?, ?)"
                );

                // 🌟 FIX: Check for 'customizations', and json_encode it if it's an array
                $itemMeta = '{}';
                if (!empty($item['customizations'])) {
                    $itemMeta = is_array($item['customizations']) ? json_encode($item['customizations']) : $item['customizations'];
                } elseif (!empty($item['meta'])) {
                    $itemMeta = is_array($item['meta']) ? json_encode($item['meta']) : $item['meta'];
                }

                $sanitized = array(
                    'meta' => $itemMeta,
                );
                self::sanitize($sanitized);

                $subtotal = $item['quantity'] * $item['price_at_order'];
                $itemStmt->execute([
                    $orderId,
                    $item['product_id'],
                    $item['quantity'],
                    $item['price_at_order'],
                    $subtotal,
                    $sanitized['meta'],
                ]);
            }

            // Commit transaction
            $db->commit();

            return $orderId;
        } catch (Exception $e) {
            try {
                $db->rollBack();
            } catch (Exception $rollbackError) {
                error_log("Rollback failed: " . $rollbackError->getMessage());
            }
            error_log("Order creation failed: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Fetch line items belonging to a specific order ID
     * * @param int $orderId
     * @return array Array of order items
     */
    public static function getOrderItems($orderId)
    {
        try {
            $db = App::getInstance()->db;
            $itemsStmt = $db->prepare(
                "SELECT 
                    oi.id,
                    oi.product_id,
                    oi.quantity,
                    oi.price_at_order,
                    oi.subtotal,
                    oi.meta,
                    p.name AS product_name,
                    mc.id AS category_id,
                    mc.name AS category_name,
                    mc.status AS category_status
                FROM neighborhub_order_items oi
                INNER JOIN neighborhub_products p ON oi.product_id = p.id
                LEFT JOIN neighborhub_menu_items mi ON oi.product_id = mi.product_id
                LEFT JOIN neighborhub_menu_categories mc ON mi.category_id = mc.id
                WHERE oi.order_id = ?"
            );
            $itemsStmt->execute([intval($orderId)]);
            return $itemsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Exception $e) {
            error_log("Failed to fetch order items: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Fetch complete order details with line items
     * * @param int $orderId
     * @return array|false Order array with nested items, false on failure
     */
    public static function getOrderById($orderId)
    {
        try {
            $db = App::getInstance()->db;

            // Fetch main order
            $orderStmt = $db->prepare(
                "SELECT 
                    o.*,
                    c.display_name AS customer_name,
                    c.phone AS customer_phone,
                    c.status AS customer_status
                    -- 🌟 Tip: You can also just use c.* if you want every column from the customer record
                FROM neighborhub_orders o
                LEFT JOIN neighborhub_customers c ON o.customer_id = c.id
                WHERE o.id = ?"
            );
            $orderStmt->execute([$orderId]);
            $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                return false;
            }

            // Clean implementation using our new shared method
            $order['items'] = self::getOrderItems($orderId);

            return $order;
        } catch (Exception $e) {
            error_log("Failed to fetch order: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Every relationship the requester has to an order: admin, customer, token, merchant, courier.
     * An empty result means they may not see or change it.
     */
    public static function getViewerRoles(array $order, int $userId, bool $isAdmin = false, $trackingToken = null): array
    {
        $roles = [];
        if ($userId > 0 && $isAdmin) {
            $roles[] = 'admin';
        }
        if (is_string($trackingToken) && !empty($order['tracking_token'])
            && hash_equals($order['tracking_token'], $trackingToken)) {
            $roles[] = 'token';
        }
        if ($userId <= 0) {
            return $roles;
        }

        $stmt = App::getInstance()->db->prepare(
            "SELECT
                EXISTS(SELECT 1 FROM neighborhub_customers WHERE id = ? AND user_id = ?) AS customer,
                EXISTS(SELECT 1 FROM neighborhub_merchant_users
                       WHERE merchant_id = ? AND user_id = ? AND status = 'active') AS merchant,
                EXISTS(SELECT 1 FROM neighborhub_couriers WHERE id = ? AND user_id = ?) AS courier"
        );
        $stmt->execute([
            $order['customer_id'], $userId,
            $order['merchant_id'], $userId,
            // A courier's access ends with the delivery
            ($order['state'] ?? '') === 'IN_TRANSIT' ? $order['courier_id'] : null, $userId,
        ]);

        return array_merge($roles, array_keys(array_filter($stmt->fetch(PDO::FETCH_ASSOC))));
    }

    /**
     * Accept delivery job with atomic race condition prevention
     * 
     * @param int $orderId
     * @param int $courierId
     * @return bool True on successful assignment, false on failure or conflict
     */
    public static function acceptDeliveryJob($orderId, $courierId)
    {
        try {
            $db = App::getInstance()->db;

            // Begin transaction with Row Locking
            $db->beginTransaction();

            // Read current order state with locked cursor (FOR UPDATE)
            $readStmt = $db->prepare(
                "SELECT state, delivery_requested, locked_by_courier_id FROM neighborhub_orders WHERE id = ? FOR UPDATE"
            );
            $readStmt->execute([$orderId]);
            $orderState = $readStmt->fetch(PDO::FETCH_ASSOC);

            // Verify conditions for acceptance
            if (!$orderState) {
                $db->rollBack();
                error_log("Order not found: " . $orderId);
                return false;
            }

            if ($orderState['state'] !== 'READY_FOR_PICKUP') {
                $db->rollBack();
                error_log("Order not in READY_FOR_PICKUP state. Current state: " . $orderState['state']);
                return false;
            }

            if ((int) $orderState['delivery_requested'] !== 1) {
                $db->rollBack();
                error_log("Order is not a delivery: " . $orderId);
                return false;
            }

            if (!empty($orderState['locked_by_courier_id'])) {
                $db->rollBack();
                error_log("Order already locked by another courier: " . $orderState['locked_by_courier_id']);
                return false;
            }

            // Perform atomic update
            $updateStmt = $db->prepare(
                "UPDATE neighborhub_orders 
                SET state = 'IN_TRANSIT', 
                    locked_by_courier_id = ?, 
                    courier_id = ?,
                    locked_at = NOW(),
                    arrived_at = NULL,
                    arrival_method = NULL,
                    arrival_candidate_at = NULL,
                    updated_at = NOW() 
                WHERE id = ?"
            );
            $updateStmt->execute([$courierId, $courierId, $orderId]);

            // Commit transaction to release lock
            $db->commit();

            return true;
        } catch (Exception $e) {
            try {
                $db->rollBack();
            } catch (Exception $rollbackError) {
                error_log("Rollback failed during acceptDeliveryJob: " . $rollbackError->getMessage());
            }
            error_log("Failed to accept delivery job: " . $e->getMessage());
            return false;
        }
    }

    public static function confirmHolodeckDelivery($orderId, $merchantId)
    {
        if (getenv('HOLODECK_INSTANCE') !== '1') {
            throw new RuntimeException('Holodeck delivery confirmation requires Holodeck mode.');
        }
        try {
            $db = App::getInstance()->db;
            $stmt = $db->prepare(
                "UPDATE neighborhub_orders o
                 INNER JOIN neighborhub_merchants m ON m.id = o.merchant_id
                 SET o.state = 'CONFIRMED', o.confirmed_at = NOW(), o.updated_at = NOW()
                 WHERE o.id = ? AND o.merchant_id = ? AND o.state = 'PENDING_CONFIRMATION'
                   AND o.order_type = 'ONLINE' AND o.sandbox_mode = 1
                   AND o.delivery_requested = 1 AND o.customer_id IS NOT NULL
                   AND o.stripe_payment_intent_id IS NULL
                   AND m.sandbox_mode = 1 AND m.delivery_assignment_mode = 'manual'"
            );
            $stmt->execute([$orderId, $merchantId]);
            return $stmt->rowCount() === 1;
        } catch (Exception $e) {
            error_log("Failed to confirm Holodeck delivery order: " . $e->getMessage());
            throw $e;
        }
    }

    public static function confirmOrder($orderId)
    {
        try {
            $db = App::getInstance()->db;

            $stmt = $db->prepare(
                "UPDATE neighborhub_orders 
                SET state = 'CONFIRMED', 
                    confirmed_at = NOW(),
                    updated_at = NOW() 
                WHERE id = ? AND state = 'PENDING_CONFIRMATION'"
            );
            $stmt->execute([$orderId]);

            if ($stmt->rowCount() > 0) {
                return true;
            }

            error_log("Order confirmation failed or already confirmed: " . $orderId);
            return false;
        } catch (Exception $e) {
            error_log("Failed to confirm order: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Deny/reject a pending order from the merchant dashboard
     * 
     * @param int $orderId
     * @param string $reason
     * @return bool True on success, false on failure
     */
    public static function denyOrder($orderId, $reason = 'Denied by merchant')
    {
        try {
            $db = App::getInstance()->db;

            // Only allow denial if the order is still pending confirmation
            $stmt = $db->prepare(
                "UPDATE neighborhub_orders 
                SET state = 'CANCELLED', 
                    cancelled_at = NOW(),
                    updated_at = NOW(),
                    order_notes = CONCAT(COALESCE(order_notes, ''), ' [Denied: ', ?, ']')
                WHERE id = ? AND state = 'PENDING_CONFIRMATION'"
            );
            $stmt->execute([$reason, $orderId]);

            if ($stmt->rowCount() > 0) {
                return true;
            }

            error_log("Order denial failed or order no longer pending: " . $orderId);
            return false;
        } catch (Exception $e) {
            error_log("Failed to deny order: " . $e->getMessage());
            return false;
        }
    }

    public static function revertOrderStatus($orderId, $targetState)
    {
        try {
            $db = App::getInstance()->db;

            // Validate target state
            $validStates = ['PENDING_CONFIRMATION', 'CONFIRMED', 'READY_FOR_PICKUP', 'IN_TRANSIT', 'DELIVERED', 'CANCELLED'];
            if (!in_array($targetState, $validStates)) {
                error_log("Invalid target state for order revert: " . $targetState);
                return false;
            }

            // Update order state
            $stmt = $db->prepare(
                "UPDATE neighborhub_orders 
                SET state = ?, 
                    updated_at = NOW() 
                WHERE id = ?"
            );
            $stmt->execute([$targetState, $orderId]);

            if ($stmt->rowCount() > 0) {
                return true;
            }

            error_log("Order status revert failed or no change made: " . $orderId);
            return false;
        } catch (Exception $e) {
            error_log("Failed to revert order status: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Transition order to READY_FOR_PICKUP state (merchant confirms fulfillment)
     * 
     * @param int $orderId
     * @return bool True on success, false on failure
     */
    public static function setReadyForPickup($orderId)
    {
        try {
            $db = App::getInstance()->db;

            $stmt = $db->prepare(
                "UPDATE neighborhub_orders 
                SET state = 'READY_FOR_PICKUP', 
                    ready_at = NOW(),
                    updated_at = NOW() 
                WHERE id = ? AND state = 'CONFIRMED'"
            );
            $stmt->execute([$orderId]);

            if ($stmt->rowCount() > 0) {
                return true;
            }

            error_log("Order ready transition failed: " . $orderId);
            return false;
        } catch (Exception $e) {
            error_log("Failed to set order ready: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Mark order as delivered
     * 
     * @param int $orderId
     * @param string $deliveryMethod
     * @return bool True on success, false on failure
     */
    public static function completeDelivery($orderId, $deliveryMethod)
    {
        try {
            $db = App::getInstance()->db;

            $stmt = $db->prepare(
                "UPDATE neighborhub_orders 
                SET state = 'DELIVERED', 
                    delivery_method = ?,
                    delivered_at = NOW(),
                    updated_at = NOW() 
                WHERE id = ? AND state = 'IN_TRANSIT'"
            );
            $stmt->execute([$deliveryMethod, $orderId]);

            if ($stmt->rowCount() > 0) {
                return true;
            }

            error_log("Order delivery completion failed: " . $orderId);
            return false;
        } catch (Exception $e) {
            error_log("Failed to complete delivery: " . $e->getMessage());
            return false;
        }
    }

    const ARRIVAL_RADIUS_METERS = 75;
    const ARRIVAL_MAX_ACCURACY_METERS = 50;
    const ARRIVAL_CONFIRM_SECONDS = 5;
    const ARRIVAL_CANDIDATE_EXPIRY_SECONDS = 120;

    /**
     * Evaluate a GPS reading against the courier's active deliveries.
     * Arrival requires two qualifying readings so a single GPS jump cannot trigger it.
     *
     * @return int[] Order IDs newly marked as arrived
     */
    public static function detectCourierArrival($courierId, $latitude, $longitude, $accuracy)
    {
        $db = App::getInstance()->db;
        $stmt = $db->prepare(
            "SELECT id, meta, TIMESTAMPDIFF(SECOND, arrival_candidate_at, NOW()) AS candidate_age
             FROM neighborhub_orders
             WHERE courier_id = ? AND state = 'IN_TRANSIT' AND delivery_requested = 1 AND arrived_at IS NULL"
        );
        $stmt->execute([$courierId]);

        $arrived = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $order) {
            $destination = json_decode($order['meta'] ?? '', true)['delivery_location'] ?? [];
            $isNear = $accuracy > 0 && $accuracy <= self::ARRIVAL_MAX_ACCURACY_METERS
                && is_numeric($destination['lat'] ?? null) && is_numeric($destination['lon'] ?? null)
                && self::distanceInMeters($latitude, $longitude, $destination['lat'], $destination['lon'])
                    <= self::ARRIVAL_RADIUS_METERS;
            $age = $order['candidate_age'];

            if ($isNear && $age !== null && $age <= self::ARRIVAL_CANDIDATE_EXPIRY_SECONDS) {
                if ($age >= self::ARRIVAL_CONFIRM_SECONDS && self::markArrived($order['id'], $courierId, 'gps')) {
                    $arrived[] = (int) $order['id'];
                }
                continue;
            }

            $candidate = $isNear ? 'NOW()' : 'NULL';
            $db->prepare(
                "UPDATE neighborhub_orders
                 SET arrival_candidate_at = {$candidate}, updated_at = updated_at
                 WHERE id = ?"
            )->execute([$order['id']]);
        }

        return $arrived;
    }

    /**
     * Record the courier's arrival once.
     *
     * @return bool True only when this call recorded the arrival
     */
    public static function markArrived($orderId, $courierId, $method)
    {
        $db = App::getInstance()->db;
        $stmt = $db->prepare(
            "UPDATE neighborhub_orders
             SET arrived_at = NOW(), arrival_method = ?, arrival_candidate_at = NULL, updated_at = NOW()
             WHERE id = ? AND courier_id = ? AND state = 'IN_TRANSIT' AND delivery_requested = 1
               AND arrived_at IS NULL"
        );
        $stmt->execute([$method, $orderId, $courierId]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Data needed to show a customer their courier. Callers must authorize the viewer.
     * The courier position is null unless it was reported during this delivery.
     *
     * @return array|null Null when the order does not exist
     */
    public static function getCourierTracking($orderId)
    {
        $stmt = App::getInstance()->db->prepare(
            "SELECT o.state, o.tracking_token, o.arrived_at, o.meta, c.user_id AS customer_user_id,
                    r.latitude, r.longitude,
                    TIMESTAMPDIFF(SECOND, r.last_location_update, NOW()) AS age_seconds,
                    r.last_location_update >= o.locked_at AS is_current
             FROM neighborhub_orders o
             LEFT JOIN neighborhub_customers c ON c.id = o.customer_id
             LEFT JOIN neighborhub_couriers r ON r.id = o.courier_id
             WHERE o.id = ?"
        );
        $stmt->execute([$orderId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $destination = json_decode($row['meta'] ?? '', true)['delivery_location'] ?? [];
        $hasPosition = $row['is_current'] && $row['latitude'] !== null && $row['longitude'] !== null;

        return [
            'state' => $row['state'],
            'tracking_token' => $row['tracking_token'],
            'customer_user_id' => (int) $row['customer_user_id'],
            'arrived_at' => $row['arrived_at'],
            'destination' => is_numeric($destination['lat'] ?? null) && is_numeric($destination['lon'] ?? null)
                ? ['lat' => (float) $destination['lat'], 'lng' => (float) $destination['lon']]
                : null,
            'courier' => $hasPosition ? [
                'lat' => (float) $row['latitude'],
                'lng' => (float) $row['longitude'],
                'age_seconds' => max(0, (int) $row['age_seconds']),
            ] : null,
        ];
    }

    private static function distanceInMeters($lat1, $lng1, $lat2, $lng2)
    {
        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);
        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lngDelta / 2) ** 2;
        return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Cancel an order
     * 
     * @param int $orderId
     * @return bool True on success, false on failure
     */
    public static function cancelOrder($orderId)
    {
        try {
            $db = App::getInstance()->db;

            $stmt = $db->prepare(
                "UPDATE neighborhub_orders 
                SET state = 'CANCELLED', 
                    cancelled_at = NOW(),
                    updated_at = NOW(),
                    locked_by_courier_id = NULL,
                    locked_at = NULL
                WHERE id = ? AND state NOT IN ('DELIVERED', 'CANCELLED', 'FAILED')"
            );
            $stmt->execute([$orderId]);

            if ($stmt->rowCount() > 0) {
                return true;
            }

            error_log("Order cancellation failed: " . $orderId);
            return false;
        } catch (Exception $e) {
            error_log("Failed to cancel order: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get orders by customer with optional state filter
     * 
     * @param int $customerId
     * @param string|null $state Optional state filter
     * @param int $limit
     * @param int $offset
     * @return array|false Array of orders, false on failure
     */
    public static function getOrdersByCustomerId($customerId, $state = null, $limit = 50, $offset = 0)
    {
        try {
            $db = App::getInstance()->db;

            if ($state) {
                $stmt = $db->prepare(
                    "SELECT 
                        o.id,
                        o.order_number,
                        o.customer_id,
                        o.merchant_id,
                        m.business_name AS business_name,
                        o.courier_id,
                        o.total_amount,
                        o.sandbox_mode,
                        o.state,
                        o.delivery_assignment_mode,
                        o.order_notes,
                        o.order_phone,
                        o.pickup_address,
                        o.delivery_address,
                        o.arrived_at,
                        o.created_at,
                        o.updated_at
                    FROM neighborhub_orders o
                    INNER JOIN neighborhub_merchants m ON o.merchant_id = m.id
                    WHERE o.customer_id = ? AND o.state = ?
                    ORDER BY o.created_at DESC
                    LIMIT ? OFFSET ?
                    "
                );
                $stmt->execute([$customerId, $state, $limit, $offset]);
            } else {
                $stmt = $db->prepare(
                    "SELECT 
                        o.id,
                        o.order_number,
                        o.customer_id,
                        o.merchant_id,
                        m.business_name AS business_name,
                        o.courier_id,
                        o.total_amount,
                        o.sandbox_mode,
                        o.state,
                        o.delivery_assignment_mode,
                        o.order_notes,
                        o.order_phone,
                        o.pickup_address,
                        o.delivery_address,
                        o.arrived_at,
                        o.created_at,
                        o.updated_at
                    FROM neighborhub_orders o
                    INNER JOIN neighborhub_merchants m ON o.merchant_id = m.id
                    WHERE o.customer_id = ?
                    ORDER BY o.created_at DESC
                    LIMIT ? OFFSET ?
                    "
                );
                $stmt->execute([$customerId, $limit, $offset]);
            }

            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Failed to fetch customer orders: " . $e->getMessage());
            return false;
        }
    }

    public static function getOrderByTracking($trackingToken)
    {
        try {
            $db = App::getInstance()->db;
            $stmt = $db->prepare("SELECT * FROM neighborhub_orders WHERE tracking_token = ?");
            $stmt->execute([$trackingToken]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Failed to fetch order by tracking: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get orders by merchant with optional state filter
     * 
     * @param int $merchantId
     * @param string|null $state Optional state filter
     * @param int $limit
     * @param int $offset
     * @return array|false Array of orders, false on failure
     */
    /**
     * Fetch orders belonging to a specific merchant with optional filtering and line items hydration
     * * @param int $merchantId
     * @param string|null $state
     * @param int $limit
     * @param int $offset
     * @param bool $includeItems Set to true to automatically hydrate each order with its item records
     * @return array|false Array of orders, or false on failure
     */
    public static function getOrdersByMerchantId($merchantId, $state = null, $limit = 50, $offset = 0, $includeItems = false, $template = false)
    {
        try {
            $db = App::getInstance()->db;

            if ($state) {
                $stmt = $db->prepare(
                    "SELECT 
                        o.id,
                        o.order_number,
                        o.customer_id,
                        o.merchant_id,
                        o.courier_id,
                        o.total_amount,
                        o.payment_method,
                        o.sandbox_mode,
                        o.state,
                        o.delivery_requested,
                        o.delivery_assignment_mode,
                        o.order_notes,
                        o.order_phone,
                        o.pickup_address,
                        o.delivery_address,
                        o.created_at,
                        o.updated_at,
                        NULLIF(TRIM(c.display_name), '') AS customer_name,
                        c.phone AS customer_phone,
                        c.status AS customer_status
                    FROM neighborhub_orders o
                    LEFT JOIN neighborhub_customers c ON o.customer_id = c.id
                    WHERE o.merchant_id = :merchant_id AND o.state = :state
                    ORDER BY o.created_at DESC
                    LIMIT :limit OFFSET :offset"
                );

                $stmt->bindValue(':merchant_id', $merchantId);
                $stmt->bindValue(':state', $state);
            } else {
                $stmt = $db->prepare(
                    "SELECT 
                        o.id,
                        o.order_number,
                        o.customer_id,
                        o.merchant_id,
                        o.courier_id,
                        o.total_amount,
                        o.payment_method,
                        o.sandbox_mode,
                        o.state,
                        o.delivery_requested,
                        o.delivery_assignment_mode,
                        o.order_notes,
                        o.order_phone,
                        o.pickup_address,
                        o.delivery_address,
                        o.created_at,
                        o.updated_at,
                        NULLIF(TRIM(c.display_name), '') AS customer_name,
                        c.phone AS customer_phone,
                        c.status AS customer_status
                    FROM neighborhub_orders o
                    LEFT JOIN neighborhub_customers c ON o.customer_id = c.id
                    WHERE o.merchant_id = :merchant_id
                    ORDER BY o.created_at DESC
                    LIMIT :limit OFFSET :offset"
                );

                $stmt->bindValue(':merchant_id', $merchantId);
            }

            // 🎯 The Magic Fix: Force MySQL to receive pure numeric integers, removing the quotes
            $stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);

            $stmt->execute();
            $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Hydrate orders with their respective items if requested
            if ($orders && ($includeItems || $template)) {
                foreach ($orders as &$order) {
                    if ($includeItems) $order['items'] = self::getOrderItems($order['id']);
                    if ($template) $order['html'] = render($template, array('order' => $order), true);
                }

                unset($order); // Break reference safeguard
            }

            return $orders;
        } catch (Exception $e) {
            error_log("Failed to fetch merchant orders: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get available orders for couriers (in READY_FOR_PICKUP state)
     * 
     * @param int $limit
     * @param int $offset
     * @return array|false Array of available orders, false on failure
     */
    public static function getAvailableOrders($limit = 50, $offset = 0, $includeItems = false, $template = false)
    {
        try {
            $db = App::getInstance()->db;

            $stmt = $db->prepare(
                "SELECT 
                    o.id,
                    o.order_number,
                    o.customer_id,
                    o.merchant_id,
                    m.business_name,
                    o.total_amount,
                    o.sandbox_mode,
                    o.state,
                    o.pickup_address,
                    o.order_notes,
                    o.order_phone,
                    o.delivery_address,
                    o.created_at
                FROM neighborhub_orders o
                INNER JOIN neighborhub_merchants m ON o.merchant_id = m.id
                WHERE o.state = 'READY_FOR_PICKUP' AND o.delivery_requested = 1 AND o.locked_by_courier_id IS NULL
                ORDER BY o.created_at ASC
                LIMIT ? OFFSET ?"
            );
            $stmt->execute([$limit, $offset]);
            $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if ($orders && ($includeItems || $template)) {
                foreach ($orders as &$order) {
                    if ($includeItems) $order['items'] = self::getOrderItems($order['id']);
                    if ($template) $order['html'] = render($template, array('order' => $order), true);
                }
                unset($order); // Break reference safeguard
            }

            return $orders;
        } catch (Exception $e) {
            error_log("Failed to fetch available orders: " . $e->getMessage());
            return false;
        }
    }

    // Get orders by array of tracking tokens
    public static function getOrdersByTrackingTokens($tokens)
    {
        // Implementation here
        if (!$tokens) return [];
        $db = App::getInstance()->db;
        // Join neighborhub_merchant.business name where neighborhub_merchant.id = neighborhub_orders.merchant_id

        $stmt = $db->prepare("
        SELECT o.*, m.business_name FROM neighborhub_orders o
        INNER JOIN neighborhub_merchants m ON o.merchant_id = m.id
        WHERE tracking_token IN (" . implode(',', array_fill(0, count($tokens), '?')) . ")
        ORDER BY o.created_at DESC
        LIMIT 5
        ");
        $stmt->execute($tokens);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get current state of an order
     * 
     * @param int $orderId
     * @return string|false Current state or false on failure
     */
    public static function getOrderState($orderId)
    {
        try {
            $db = App::getInstance()->db;

            $stmt = $db->prepare("SELECT state FROM neighborhub_orders WHERE id = ?");
            $stmt->execute([$orderId]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($result) {
                return $result['state'];
            }

            return false;
        } catch (Exception $e) {
            error_log("Failed to get order state: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Generate unique alphanumeric order number
     * 
     * @return string Random alphanumeric order number
     */
    private static function generateOrderNumber()
    {
        $prefix = 'ORD';
        $timestamp = date('Ymd');
        $randomSegment = strtoupper(bin2hex(random_bytes(4)));

        return $prefix . $timestamp . $randomSegment;
    }
    /**
     * Get an order along with all of its verification/status images attached via AssetManager
     * * @param int $orderId
     * @return array|false The order dictionary containing a 'gallery' array layer, false on failure
     */
    public static function getOrderWithGallery($orderId)
    {
        try {
            $db = App::getInstance()->db;

            // 1. Fetch the core order row
            $stmt = $db->prepare("SELECT * FROM neighborhub_orders WHERE id = ?");
            $stmt->execute([intval($orderId)]);
            $orderData = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$orderData) {
                error_log("Order::getOrderWithGallery Error: Order ID $orderId not found");
                return false;
            }

            // 2. Fetch all related status, receipt, or verification images
            $app = App::getInstance('neighborhub');
            $app->includeClass('assetmanager');
            $gallery = AssetManager::getImagesByEntity('order', $orderId);

            $orderData['gallery'] = $gallery ? $gallery : array();
            return $orderData;
        } catch (Exception $e) {
            error_log("Order::getOrderWithGallery Exception: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Upload and attach status/verification images to an order
     * (e.g., bagged confirmation, delivery proof, receipt scans, age verification)
     * @param int $orderId
     * @param int $merchantId Used to keep file trees grouped under the merchant's folder layout
     * @param array $filesPayload Typically $_FILES['order_verification']
     * @param string $imageType
     * @return array List of successfully uploaded GCS URLs
     */
    public static function uploadOrderImages($orderId, $merchantId, $filesPayload, $imageType = 'default')
    {
        if (empty($orderId) || empty($merchantId) || empty($filesPayload['name'])) {
            error_log("Order::uploadOrderImages Error: Missing parameters");
            return array();
        }

        $app = App::getInstance('neighborhub');
        $app->includeClass('assetmanager');

        // Pass context to AssetManager: parent_type='order', parent_id=$orderId, merchant_id=$merchantId
        return AssetManager::uploadMultipleImages('order', $orderId, $merchantId, $filesPayload, $imageType);
    }

    /**
     * Delete a verification/status image belonging to an order record
     * @param int $orderId
     * @param int $merchantId
     * @param int $imageId The target entry key from neighborhub_images
     * @return bool True on success, false on failure
     */
    public static function deleteOrderImage($orderId, $merchantId, $imageId)
    {
        try {
            $app = App::getInstance('neighborhub');
            $db = $app->db;

            // 1. Double check ownership constraints before altering filesystem assets
            $stmt = $db->prepare(
                "SELECT image_url FROM neighborhub_images 
                 WHERE id = ? AND parent_type = 'order' AND parent_id = ?"
            );
            $stmt->execute([intval($imageId), intval($orderId)]);
            $image = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$image) {
                error_log("Order::deleteOrderImage Error: Asset verification failed.");
                return false;
            }

            // 2. Wipe the file from Cloud Storage
            require_once __DIR__ . '/../../includes/storage/FileStorageManager.php';
            $storageManager = new FileStorageManager('google_cloud');

            // Keeps file tracking mapped nicely under the merchant's target bucket branch
            $targetPath = 'apps/neighborhub/merchants/' . intval($merchantId) . '/orders';
            $filenameWithExtension = pathinfo($image['image_url'], PATHINFO_BASENAME);

            $storageManager->deleteFile($targetPath, $filenameWithExtension);

            // 3. Purge data tracking link from database state
            $deleteStmt = $db->prepare("DELETE FROM neighborhub_images WHERE id = ?");
            return $deleteStmt->execute([intval($imageId)]);
        } catch (Exception $e) {
            error_log("Order::deleteOrderImage Exception: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Calculates the dynamic delivery fee based on GPS coordinates.
     * @param float $lat1 Starting latitude (Merchant)
     * @param float $lng1 Starting longitude (Merchant)
     * @param float $lat2 Ending latitude (Customer)
     * @param float $lng2 Ending longitude (Customer)
     * @return array 
     */
    public static function calculateDeliveryFee($lat1, $lng1, $lat2, $lng2)
    {
        // 1. Calculate straight-line distance using the Haversine formula
        $earthRadiusMiles = 3958.8;

        $latDelta = deg2rad($lat2 - $lat1);
        $lngDelta = deg2rad($lng2 - $lng1);

        $haversineCore = sin($latDelta / 2) * sin($latDelta / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lngDelta / 2) * sin($lngDelta / 2);

        $angularDistance = 2 * atan2(sqrt($haversineCore), sqrt(1 - $haversineCore));
        $distanceMiles = $earthRadiusMiles * $angularDistance;

        // 2. Define Pricing Tiers
        $baseFee = 3.50;         // Minimum fee for any delivery
        $baseMilesIncluded = 2.0; // Covered by the base fee
        $perMileRate = 1.25;     // Cost per mile after the base miles

        // 3. Compute Fee
        if ($distanceMiles <= $baseMilesIncluded) {
            $deliveryFee = $baseFee;
        } else {
            $extraMiles = $distanceMiles - $baseMilesIncluded;
            $deliveryFee = $baseFee + ($extraMiles * $perMileRate);
        }

        // 4. Long Distance Premium (Optional operational tier)
        if ($distanceMiles > 10.0) {
            $deliveryFee += 3.00; // Extra incentive for drivers traveling over 10 miles
        }

        // Return rounded to standard currency decimal format
        return [
            'fee' => round($deliveryFee, 2),
            'distance_mi' => $distanceMiles,
        ];
    }

    /**
     * Create a scheduled order (when merchant is offline or no active menus)
     * Payment is authorized but not captured until merchant accepts
     * 
     * @param int $customerId
     * @param string $trackingToken Unique order token
     * @param int $merchantId
     * @param array $itemsArray
     * @param float $subtotal
     * @param float $processingFee
     * @param float $platformFee
     * @param bool $deliveryRequested
     * @param float $deliveryFee
     * @param float $tips
     * @param float $salesTax
     * @param float $totalAmount
     * @param string $pickupAddress
     * @param string $deliveryAddress
     * @param string $notes
     * @param DateTime|string|null $scheduledFor - When customer wants fulfillment (NULL = ASAP)
     * @param string $scheduledReason - 'merchant_offline', 'no_active_menu', or 'customer_preference'
     * @param string $stripePaymentIntentId
     * @param string $meta
     * @param bool $sandboxMode
     * @return int|false Order ID on success, false on failure
     */
    public static function createScheduled(
        $customerId,
        $trackingToken,
        $merchantId,
        $itemsArray,
        $subtotal,
        $processingFee,
        $platformFee,
        $deliveryRequested,
        $deliveryFee,
        $tips,
        $salesTax,
        $totalAmount,
        $pickupAddress,
        $deliveryAddress,
        $notes,
        $scheduledFor = null,
        $scheduledReason = 'merchant_offline',
        $stripePaymentIntentId = null,
        $meta = '{}',
        $sandboxMode = false
    ) {
        $app = App::getInstance('neighborhub');
        $db = $app->db;

        // Convert scheduled_for to proper format if needed
        if ($scheduledFor instanceof DateTime) {
            $scheduledFor = $scheduledFor->format('Y-m-d H:i:s');
        } elseif (is_string($scheduledFor) && !empty($scheduledFor)) {
            $scheduledFor = date('Y-m-d H:i:s', strtotime($scheduledFor));
        } else {
            $scheduledFor = null; // NULL means ASAP when merchant opens
        }

        // Create order using standard create() with SCHEDULED_PENDING state
        $orderId = self::create(
            $customerId,
            $trackingToken,
            $merchantId,
            $itemsArray,
            $subtotal,
            $processingFee,
            $platformFee,
            $deliveryRequested,
            $deliveryFee,
            $tips,
            $salesTax,
            $totalAmount,
            $pickupAddress,
            $deliveryAddress,
            $notes,
            'SCHEDULED_PENDING',  // Special state for scheduled orders
            $stripePaymentIntentId,
            $meta,
            $sandboxMode
        );

        // If creation succeeded, set scheduled fields
        if ($orderId) {
            try {
                $db = App::getInstance()->db;
                $updateStmt = $db->prepare(
                    "UPDATE neighborhub_orders 
                     SET scheduled_for = ?, scheduled_status = 'active', scheduled_reason = ? 
                     WHERE id = ?"
                );
                $updateStmt->execute([$scheduledFor, $scheduledReason, $orderId]);
            } catch (Exception $e) {
                error_log('Order::createScheduled() failed to set scheduled fields: ' . $e->getMessage());
                error_log('Order ID was: ' . $orderId);
                return false;
            }

            NotificationService::notifyMerchantScheduledOrderPlaced($merchantId, $orderId, $customerId);
        } else {
            error_log('Order::createScheduled() - create() returned false or falsy value: ' . var_export($orderId, true));
        }

        return $orderId;
    }

    /**
     * Get all scheduled orders ready to be promoted to PENDING_CONFIRMATION
     * Checks both merchant operational status and menu category availability
     * 
     * @param int $merchantId
     * @param DateTimeImmutable|null $now - Current time (default: now)
     * @return array Array of scheduled orders ready for promotion
     */
    public static function getReadyToConfirm($merchantId, ?DateTimeImmutable $now = null): array
    {
        try {
            $db = App::getInstance()->db;
            $now = $now ?? new DateTimeImmutable('now');
            $nowStr = $now->format('Y-m-d H:i:s');

            // Get all ACTIVE scheduled orders where:
            // 1. scheduled_status = 'active' (not yet confirmed or cancelled)
            // 2. scheduled_for IS NULL (ASAP) OR scheduled_for <= NOW (time has come)
            // 3. state = 'SCHEDULED_PENDING' (not already in normal flow)
            $stmt = $db->prepare(
                "SELECT id, order_number, customer_id, merchant_id, scheduled_for, 
                        scheduled_status, scheduled_reason, state, created_at, meta
                 FROM neighborhub_orders
                 WHERE merchant_id = ?
                   AND scheduled_status = 'active'
                   AND state = 'SCHEDULED_PENDING'
                   AND (scheduled_for IS NULL OR scheduled_for <= ?)
                 ORDER BY created_at ASC"
            );
            $stmt->execute([$merchantId, $nowStr]);

            $orders = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $row['meta'] = $row['meta'] ? json_decode($row['meta'], true) : [];
                $orders[] = $row;
            }

            return $orders;
        } catch (Exception $e) {
            error_log('Order::getReadyToConfirm() failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Check if a scheduled order can be promoted
     * Validates that merchant is online AND all order items have active categories
     * 
     * @param int $orderId
     * @return array ['can_promote' => bool, 'reason' => string, 'missing_items' => array]
     */
    public static function canPromoteScheduledOrder($orderId): array
    {
        try {
            $app = App::getInstance('neighborhub');
            $db = $app->db;
            $app->includeModel('merchant');
            $app->includeModel('menu');

            // Get the order
            $stmt = $db->prepare("SELECT * FROM neighborhub_orders WHERE id = ?");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                return ['can_promote' => false, 'reason' => 'order_not_found'];
            }

            // Check 1: Merchant must be online
            $merchant = Merchant::getMerchantById($order['merchant_id']);
            if (!$merchant) {
                return ['can_promote' => false, 'reason' => 'merchant_not_found'];
            }

            $operStatus = Merchant::getOperationalStatus($merchant);
            if ($operStatus['status'] !== 'open') {
                return [
                    'can_promote' => false,
                    'reason' => 'merchant_offline',
                    'detail' => $operStatus['reason'] ?? 'unknown'
                ];
            }

            // Check 2: All items must have active categories
            $itemStmt = $db->prepare(
                "SELECT oi.id, oi.product_id, p.name 
                 FROM neighborhub_order_items oi
                 JOIN neighborhub_products p ON oi.product_id = p.id
                 WHERE oi.order_id = ?"
            );
            $itemStmt->execute([$orderId]);

            $missingItems = [];
            while ($item = $itemStmt->fetch(PDO::FETCH_ASSOC)) {
                // Check if product has an active menu assignment for this merchant
                $hasActive = Menu::productHasActiveMenuAssignment(
                    $item['product_id'],
                    $order['merchant_id']
                );

                if (!$hasActive) {
                    $missingItems[] = [
                        'product_id' => $item['product_id'],
                        'product_name' => $item['name']
                    ];
                }
            }

            if (!empty($missingItems)) {
                return [
                    'can_promote' => false,
                    'reason' => 'missing_active_menus',
                    'missing_items' => $missingItems
                ];
            }

            return ['can_promote' => true, 'reason' => 'ready'];
        } catch (Exception $e) {
            error_log('Order::canPromoteScheduledOrder() failed: ' . $e->getMessage());
            return ['can_promote' => false, 'reason' => 'error', 'error' => $e->getMessage()];
        }
    }

    /**
     * Promote a scheduled order to PENDING_CONFIRMATION
     * Called when merchant accepts the scheduled order in dashboard
     * This triggers Stripe payment capture
     * 
     * @param int $orderId
     * @return array ['success' => bool, 'message' => string, 'payment_intent_id' => string]
     */
    public static function promoteFromScheduled($orderId): array
    {
        try {
            $app = App::getInstance();
            $db = $app->db;
            $app->includeClass('NotificationService');

            // Validate order can be promoted
            $validation = self::canPromoteScheduledOrder($orderId);
            if (!$validation['can_promote']) {
                return [
                    'success' => false,
                    'error' => 'Order cannot be promoted: ' . $validation['reason'],
                    'validation_error' => $validation
                ];
            }

            // Get order details
            $stmt = $db->prepare("SELECT * FROM neighborhub_orders WHERE id = ?");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                return ['success' => false, 'error' => 'Order not found'];
            }

            // 🌟 KEY: Capture Stripe payment if payment intent exists
            if (!empty($order['stripe_payment_intent_id'])) {
                try {
                    \Stripe\Stripe::setApiKey(getenv('STRIPE_SECRET_KEY'));
                    $paymentIntent = \Stripe\PaymentIntent::retrieve($order['stripe_payment_intent_id']);

                    // Capture the authorized payment
                    if ($paymentIntent->status === 'requires_capture') {
                        $paymentIntent->capture();
                    }
                } catch (Exception $stripeError) {
                    error_log("Stripe capture failed for order $orderId: " . $stripeError->getMessage());
                    return [
                        'success' => false,
                        'error' => 'Payment capture failed: ' . $stripeError->getMessage()
                    ];
                }
            }

            // Update order state and scheduled status
            $updateStmt = $db->prepare(
                "UPDATE neighborhub_orders 
                 SET state = 'PENDING_CONFIRMATION', 
                     scheduled_status = 'confirmed',
                     updated_at = NOW()
                 WHERE id = ?"
            );
            $updateStmt->execute([$orderId]);

            // 🔔 Send notification to customer that their order was accepted

            NotificationService::notifyCustomerScheduledOrderAccepted($orderId, $order['customer_id']);

            return [
                'success' => true,
                'message' => 'Order promoted to PENDING_CONFIRMATION and payment captured',
                'payment_intent_id' => $order['stripe_payment_intent_id'] ?? null
            ];
        } catch (Exception $e) {
            error_log('Order::promoteFromScheduled() failed: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Error promoting order: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Cancel a scheduled order
     * Called when customer cancels or merchant rejects
     * This should trigger Stripe refund for authorized payments
     * 
     * @param int $orderId
     * @param string $reason - 'customer_requested', 'merchant_rejected', etc
     * @return array ['success' => bool, 'message' => string, 'payment_intent_id' => string]
     */
    public static function cancelScheduled($orderId, $reason = 'customer_requested'): array
    {
        try {
            $app = App::getInstance();
            $db = $app->db;
            $app->includeClass('NotificationService');

            // Get order details
            $stmt = $db->prepare("SELECT * FROM neighborhub_orders WHERE id = ?");
            $stmt->execute([$orderId]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                return [
                    'success' => false,
                    'message' => 'Order not found',
                    'error' => 'Order not found'
                ];
            }

            if ($order['state'] !== 'SCHEDULED_PENDING') {
                return [
                    'success' => false,
                    'message' => "Order must be in SCHEDULED_PENDING state to cancel. Current state: {$order['state']}",
                    'error' => "Order must be in SCHEDULED_PENDING state to cancel. Current state: {$order['state']}"
                ];
            }

            // 🌟 KEY: Cancel/refund Stripe payment if payment intent exists
            if (!empty($order['stripe_payment_intent_id'])) {
                try {
                    \Stripe\Stripe::setApiKey(getenv('STRIPE_SECRET_KEY'));
                    $paymentIntent = \Stripe\PaymentIntent::retrieve($order['stripe_payment_intent_id']);

                    // Cancel the authorized payment (refund if already captured)
                    if ($paymentIntent->status === 'requires_capture') {
                        // Payment not yet captured - just cancel
                        $paymentIntent->cancel();
                    } else if ($paymentIntent->status === 'succeeded') {
                        // Payment already captured - create a refund
                        \Stripe\Refund::create(['payment_intent' => $order['stripe_payment_intent_id']]);
                    }
                } catch (Exception $stripeError) {
                    error_log("Stripe cancel/refund failed for order $orderId: " . $stripeError->getMessage());
                    // Log but don't fail - proceed with order cancellation even if Stripe fails
                    // The admin will need to manually handle the Stripe refund
                }
            }

            // Update order: mark as cancelled
            $updateStmt = $db->prepare(
                "UPDATE neighborhub_orders 
                 SET scheduled_status = 'cancelled',
                     state = 'CANCELLED',
                     cancelled_at = NOW(),
                     updated_at = NOW()
                 WHERE id = ?"
            );
            $updateStmt->execute([$orderId]);

            // Store cancellation reason in meta
            $meta = $order['meta'] ? json_decode($order['meta'], true) : [];
            $meta['cancellation_reason'] = $reason;
            $meta['cancelled_at'] = date('Y-m-d H:i:s');

            $metaStmt = $db->prepare("UPDATE neighborhub_orders SET meta = ? WHERE id = ?");
            $metaStmt->execute([json_encode($meta), $orderId]);

            // 🔔 Send notification to customer that their order was rejected
            if ($reason === 'merchant_rejected') {
                NotificationService::notifyCustomerScheduledOrderRejected($orderId, $order['customer_id'], 'Merchant was unable to fulfill this order');
            }

            return [
                'success' => true,
                'message' => 'Scheduled order cancelled and payment refunded',
                'stripe_refund_required' => !empty($order['stripe_payment_intent_id']),
                'payment_intent_id' => $order['stripe_payment_intent_id'] ?? null
            ];
        } catch (Exception $e) {
            error_log('Order::cancelScheduled() failed: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error cancelling order: ' . $e->getMessage(),
                'error' => 'Error cancelling order: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Get items for an order with category information
     * Used to check which items belong to active categories
     * 
     * @param int $orderId
     * @return array Items with category status
     */
    public static function getItemsWithCategoryStatus($orderId): array
    {
        try {
            $db = App::getInstance()->db;
            $order = self::getOrderById($orderId);

            if (!$order) {
                return [];
            }

            $stmt = $db->prepare(
                "SELECT oi.*, p.name as product_name, 
                        CASE WHEN mc.status = 'active' AND m.is_active = 1 
                             THEN 'active' ELSE 'inactive' END as category_status
                 FROM neighborhub_order_items oi
                 JOIN neighborhub_products p ON oi.product_id = p.id
                 LEFT JOIN neighborhub_menu_items mi ON oi.product_id = mi.product_id
                 LEFT JOIN neighborhub_menu_categories mc ON mi.category_id = mc.id
                 LEFT JOIN neighborhub_menus m ON mc.menu_id = m.id
                 WHERE oi.order_id = ?
                 ORDER BY oi.id ASC"
            );
            $stmt->execute([$orderId]);

            $items = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $items[] = $row;
            }

            return $items;
        } catch (Exception $e) {
            error_log('Order::getItemsWithCategoryStatus() failed: ' . $e->getMessage());
            return [];
        }
    }
}
