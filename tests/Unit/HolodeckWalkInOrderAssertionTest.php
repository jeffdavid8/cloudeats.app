<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/WalkInOrderAssertion.php';

final class HolodeckWalkInOrderAssertionTest extends TestCase
{
    public function testAcceptsEachSyntheticStateAndPdoIntegerRepresentations(): void
    {
        foreach ([
            'confirm' => 'PENDING_CONFIRMATION', 'accept' => 'CONFIRMED',
            'ready' => 'READY_FOR_PICKUP', 'handoff' => 'DELIVERED',
        ] as $step => $state) {
            $order = $this->order();
            $order['state'] = $state;
            $order['delivered_at'] = $step === 'handoff' ? '2026-11-17 12:00:00' : null;
            WalkInOrderAssertion::verify($order, $this->items(), $step);
            $order['merchant_id'] = 1;
            $order['sandbox_mode'] = 1;
            $order['payment_recorded_by'] = 1;
            $order['delivery_requested'] = 0;
            $items = $this->items();
            $items[0]['product_id'] = 1;
            $items[0]['quantity'] = 1;
            WalkInOrderAssertion::verify($order, $items, $step);
            self::assertTrue(true);
        }
    }

    public function testRejectsAlteredOrderAndItemDataWithoutRevealingValues(): void
    {
        $mutations = [
            static function (&$o, &$i): void { $o = false; },
            static function (&$o, &$i): void { $o['merchant_id'] = 2; },
            static function (&$o, &$i): void { unset($o['customer_id']); },
            static function (&$o, &$i): void { $o['customer_id'] = 1; },
            static function (&$o, &$i): void { $o['state'] = 'CONFIRMED'; },
            static function (&$o, &$i): void { $o['order_type'] = 'DELIVERY'; },
            static function (&$o, &$i): void { $o['payment_method'] = 'EXTERNAL_CARD'; },
            static function (&$o, &$i): void { $o['payment_status'] = 'PAID'; },
            static function (&$o, &$i): void { $o['payment_recorded_by'] = 2; },
            static function (&$o, &$i): void { $o['sandbox_mode'] = true; },
            static function (&$o, &$i): void { $o['delivery_requested'] = 1; },
            static function (&$o, &$i): void { unset($o['courier_id']); },
            static function (&$o, &$i): void { $o['courier_id'] = 1; },
            static function (&$o, &$i): void { unset($o['locked_by_courier_id']); },
            static function (&$o, &$i): void { $o['locked_by_courier_id'] = 1; },
            static function (&$o, &$i): void { unset($o['locked_at']); },
            static function (&$o, &$i): void { $o['locked_at'] = '2026-11-17 12:00:00'; },
            static function (&$o, &$i): void { unset($o['stripe_payment_intent_id']); },
            static function (&$o, &$i): void { $o['stripe_payment_intent_id'] = 'private diagnostic'; },
            static function (&$o, &$i): void { unset($o['delivered_at']); },
            static function (&$o, &$i): void { $o['delivered_at'] = '2026-11-17 12:00:00'; },
            static function (&$o, &$i): void { $o['subtotal_amount'] = '9.99'; },
            static function (&$o, &$i): void { $o['sales_tax'] = '0.82'; },
            static function (&$o, &$i): void { $o['tips'] = '1.00'; },
            static function (&$o, &$i): void { $o['total_amount'] = 'private diagnostic'; },
            static function (&$o, &$i): void { $o['processing_fee'] = '0.01'; },
            static function (&$o, &$i): void { $o['platform_fee'] = '0.01'; },
            static function (&$o, &$i): void { $o['delivery_fee'] = '0.01'; },
            static function (&$o, &$i): void { $i = []; },
            static function (&$o, &$i): void { $i[] = $i[0]; },
            static function (&$o, &$i): void { $i = ['first' => $i[0]]; },
            static function (&$o, &$i): void { $i[0] = 'invalid'; },
            static function (&$o, &$i): void { $i[0]['product_id'] = 2; },
            static function (&$o, &$i): void { $i[0]['quantity'] = 2; },
            static function (&$o, &$i): void { $i[0]['price_at_order'] = '0.01'; },
            static function (&$o, &$i): void { unset($i[0]['subtotal']); },
        ];
        foreach ($mutations as $mutation) {
            $order = $this->order();
            $items = $this->items();
            $mutation($order, $items);
            try {
                WalkInOrderAssertion::verify($order, $items, 'confirm');
                self::fail('An altered synthetic order was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Synthetic order', $exception->getMessage());
                self::assertStringNotContainsString('private diagnostic', $exception->getMessage());
            }
        }
    }

    public function testHandoffRequiresDeliveryTimestamp(): void
    {
        $order = $this->order();
        $order['state'] = 'DELIVERED';
        foreach ([null, '', 1] as $timestamp) {
            $order['delivered_at'] = $timestamp;
            try {
                WalkInOrderAssertion::verify($order, $this->items(), 'handoff');
                self::fail('A missing handoff timestamp was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Synthetic order state', $exception->getMessage());
            }
        }
    }

    public function testAcceptsOnlyKnownEmptyPaymentIntentRepresentations(): void
    {
        foreach ([null, '', '{}'] as $intent) {
            $order = $this->order();
            $order['stripe_payment_intent_id'] = $intent;
            WalkInOrderAssertion::verify($order, $this->items(), 'confirm');
            self::assertTrue(true);
        }
        foreach ([false, 0, 'null', '[]', 'synthetic-intent'] as $intent) {
            $order = $this->order();
            $order['stripe_payment_intent_id'] = $intent;
            try {
                WalkInOrderAssertion::verify($order, $this->items(), 'confirm');
                self::fail('A nonempty or invalid payment intent was accepted.');
            } catch (RuntimeException $exception) {
                self::assertSame('Synthetic order state or identity check failed.', $exception->getMessage());
            }
        }
    }

    public function testRejectsUnknownStep(): void
    {
        $this->expectException(InvalidArgumentException::class);
        WalkInOrderAssertion::verify($this->order(), $this->items(), 'unknown');
    }

    private function order(): array
    {
        return [
            'merchant_id' => '1', 'customer_id' => null, 'state' => 'PENDING_CONFIRMATION',
            'order_type' => 'WALK_IN', 'payment_method' => 'CASH', 'payment_status' => 'SIMULATED',
            'payment_recorded_by' => '1', 'sandbox_mode' => '1', 'delivery_requested' => '0',
            'courier_id' => null, 'locked_by_courier_id' => null, 'locked_at' => null,
            'stripe_payment_intent_id' => null, 'delivered_at' => null, 'subtotal_amount' => '10.00',
            'sales_tax' => '0.83', 'tips' => '0.00', 'total_amount' => '10.83',
            'processing_fee' => '0.00', 'platform_fee' => '0.00', 'delivery_fee' => '0.00',
        ];
    }

    private function items(): array
    {
        return [['product_id' => '1', 'quantity' => '1', 'price_at_order' => '10.00', 'subtotal' => '10.00']];
    }
}
