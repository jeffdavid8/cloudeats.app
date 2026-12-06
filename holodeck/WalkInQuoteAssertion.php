<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class WalkInQuoteAssertion
{
    public static function verify(array $quote, string $expectedQuoteId): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $expectedQuoteId)) {
            throw new InvalidArgumentException('Invalid synthetic quote ID.');
        }
        if (($quote['quote_id'] ?? null) !== $expectedQuoteId
            || ($quote['merchant_id'] ?? null) !== 1
            || ($quote['payment_method'] ?? null) !== 'CASH'
            || ($quote['sandbox_mode'] ?? null) !== true) {
            throw new RuntimeException('Synthetic quote identity or simulation check failed.');
        }
        $items = $quote['items'] ?? null;
        if (!is_array($items) || !array_is_list($items) || count($items) !== 1
            || !is_array($items[0])
            || ($items[0]['product_id'] ?? null) !== 1
            || ($items[0]['name'] ?? null) !== 'Simulated Sandwich'
            || ($items[0]['quantity'] ?? null) !== 1
            || ($items[0]['unit_cents'] ?? null) !== 1000
            || !array_key_exists('customizations', $items[0]) || $items[0]['customizations'] !== null
            || ($items[0]['customer_notes'] ?? null) !== '') {
            throw new RuntimeException('Synthetic quote item check failed.');
        }
        if (($quote['subtotal_cents'] ?? null) !== 1000
            || ($quote['tax_cents'] ?? null) !== 83
            || ($quote['tips_cents'] ?? null) !== 0
            || ($quote['total_cents'] ?? null) !== 1083) {
            throw new RuntimeException('Synthetic quote amount check failed.');
        }
    }
}
