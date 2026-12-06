<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class WalkInOrderAssertion
{
    public static function verify(array|false $order, array $items, string $step): void
    {
        $states = [
            'confirm' => 'PENDING_CONFIRMATION',
            'accept' => 'CONFIRMED',
            'ready' => 'READY_FOR_PICKUP',
            'handoff' => 'DELIVERED',
        ];
        if (!isset($states[$step])) {
            throw new InvalidArgumentException('Invalid synthetic order step.');
        }
        if ($order === false
            || !in_array($order['merchant_id'] ?? null, [1, '1'], true)
            || !array_key_exists('customer_id', $order) || $order['customer_id'] !== null
            || ($order['state'] ?? null) !== $states[$step]
            || ($order['order_type'] ?? null) !== 'WALK_IN'
            || ($order['payment_method'] ?? null) !== 'CASH'
            || ($order['payment_status'] ?? null) !== 'SIMULATED'
            || !in_array($order['payment_recorded_by'] ?? null, [1, '1'], true)
            || !in_array($order['sandbox_mode'] ?? null, [1, '1'], true)
            || !in_array($order['delivery_requested'] ?? null, [0, '0'], true)
            || !array_key_exists('courier_id', $order) || $order['courier_id'] !== null
            || !array_key_exists('locked_by_courier_id', $order) || $order['locked_by_courier_id'] !== null
            || !array_key_exists('locked_at', $order) || $order['locked_at'] !== null
            || !array_key_exists('stripe_payment_intent_id', $order)
            || !in_array($order['stripe_payment_intent_id'], [null, '', '{}'], true)
            || !array_key_exists('delivered_at', $order)
            || ($step === 'handoff'
                ? !is_string($order['delivered_at']) || $order['delivered_at'] === ''
                : $order['delivered_at'] !== null)) {
            throw new RuntimeException('Synthetic order state or identity check failed.');
        }
        if (($order['subtotal_amount'] ?? null) !== '10.00'
            || ($order['sales_tax'] ?? null) !== '0.83'
            || ($order['tips'] ?? null) !== '0.00'
            || ($order['total_amount'] ?? null) !== '10.83'
            || ($order['processing_fee'] ?? null) !== '0.00'
            || ($order['platform_fee'] ?? null) !== '0.00'
            || ($order['delivery_fee'] ?? null) !== '0.00') {
            throw new RuntimeException('Synthetic order amount check failed.');
        }
        if (!array_is_list($items) || count($items) !== 1 || !is_array($items[0])
            || !in_array($items[0]['product_id'] ?? null, [1, '1'], true)
            || !in_array($items[0]['quantity'] ?? null, [1, '1'], true)
            || ($items[0]['price_at_order'] ?? null) !== '10.00'
            || ($items[0]['subtotal'] ?? null) !== '10.00') {
            throw new RuntimeException('Synthetic order item check failed.');
        }
    }
}
