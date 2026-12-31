<?php

use PHPUnit\Framework\TestCase;

final class NeighborhubMerchantCheckoutTest extends TestCase
{
    private function runWorker(string $worker, string $mode = '', array $arguments = []): array
    {
        $command = [PHP_BINARY, '-d', 'short_open_tag=1', __DIR__ . '/../fixtures/' . $worker];
        if ($mode !== '') {
            $command[] = $mode;
        }
        array_push($command, ...$arguments);

        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error);

        return [$output, $error];
    }

    public function testMerchantPosRendersCatalogAndReturnsToPosAfterCheckout(): void
    {
        [$html] = $this->runWorker('neighborhub-merchant-pos-view-worker.php');

        self::assertStringContainsString('id="pos-shell"', $html);
        self::assertStringContainsString('id="pos-tile-1"', $html);
        self::assertStringContainsString('data-name="Test Sandwich"', $html);
        self::assertStringContainsString('$10.00', $html);
        self::assertStringContainsString('https://example.test/?app=neighborhub&view=merchant&p=pos&merchant_id=10', $html);
    }

    public function testSandboxCheckoutUsesCatalogPricingAndCreatesPendingCheckoutContext(): void
    {
        [$body, $state] = $this->runWorker('neighborhub-merchant-checkout-worker.php', 'success');
        $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $state = json_decode($state, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $state['status']);
        self::assertTrue($response['success']);
        self::assertStringContainsString('checkout_success', $response['checkout_url']);
        self::assertSame(42, $state['session']['customer_id']);
        $pendingOrders = array_filter($state['session'], 'is_array');
        self::assertCount(1, $pendingOrders);
        $pendingOrder = array_values($pendingOrders)[0];
        self::assertEquals(20, $pendingOrder['subtotal_amount']);
        self::assertSame(1.65, $pendingOrder['sales_tax']);
        self::assertEquals(10, $pendingOrder['merchant_package'][0]['price_at_order']);
        self::assertSame(2, $pendingOrder['merchant_package'][0]['quantity']);
    }

    public function testCheckoutRejectsClosedMerchantAndUnavailableProduct(): void
    {
        [$closedBody, $closedState] = $this->runWorker('neighborhub-merchant-checkout-worker.php', 'closed');
        self::assertSame(409, json_decode($closedState, true, 512, JSON_THROW_ON_ERROR)['status']);
        self::assertFalse(json_decode($closedBody, true, 512, JSON_THROW_ON_ERROR)['success']);

        [$unavailableBody, $unavailableState] = $this->runWorker('neighborhub-merchant-checkout-worker.php', 'unavailable');
        self::assertSame(409, json_decode($unavailableState, true, 512, JSON_THROW_ON_ERROR)['status']);
        self::assertFalse(json_decode($unavailableBody, true, 512, JSON_THROW_ON_ERROR)['success']);
        self::assertStringContainsString('no longer available', json_decode($unavailableBody, true, 512, JSON_THROW_ON_ERROR)['error']);
    }

    public function testGuestDeliveryRequestReturnsAnAuthenticationError(): void
    {
        [$body, $state] = $this->runWorker('neighborhub-merchant-checkout-worker.php', 'guest-delivery');
        self::assertSame(401, json_decode($state, true, 512, JSON_THROW_ON_ERROR)['status']);
        self::assertSame(
            ['success' => false, 'error' => 'Authentication required'],
            json_decode($body, true, 512, JSON_THROW_ON_ERROR)
        );
    }

    public function testSuccessfulCheckoutCompletionPersistsPendingOrder(): void
    {
        [$output] = $this->runWorker('neighborhub-merchant-checkout-completion-worker.php');
        $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);

        self::assertTrue($result['context']['checkout_order_saved']);
        self::assertSame('success', $result['notifications'][0]['type']);
        self::assertSame(55, $result['order_id']);
        self::assertSame('test-checkout-session', $result['create_args'][1]);
        self::assertSame(10, $result['create_args'][2]);
        self::assertEquals(20, $result['create_args'][4]);
        self::assertSame('PENDING_CONFIRMATION', $result['create_args'][15]);
        self::assertTrue($result['create_args'][18]);
    }

    public function testSandboxManualDeliveryCheckoutKeepsServerPricesAndDeliveryDetails(): void
    {
        [$body, $state] = $this->runWorker('neighborhub-merchant-checkout-worker.php', 'manual-delivery');
        $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $state = json_decode($state, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $state['status']);
        self::assertTrue($response['success']);
        self::assertStringContainsString('action=checkout_success', $response['checkout_url']);
        $orders = array_values(array_filter($state['session'], 'is_array'));
        self::assertCount(1, $orders);
        $order = $orders[0];
        self::assertTrue($order['sandbox_mode']);
        self::assertSame(1, $order['delivery_requested']);
        self::assertSame('123 Synthetic Street', $order['delivery_location']['address']);
        self::assertSame('Ring bell', $order['delivery_location']['notes']);
        self::assertEquals(3.50, $order['delivery_fee']);
        self::assertEquals(20.00, $order['subtotal_amount']);
        self::assertEquals(1.65, $order['sales_tax']);
        self::assertEquals(10.00, $order['merchant_package'][0]['price_at_order']);
        self::assertSame(2, $order['merchant_package'][0]['quantity']);
        self::assertEquals(
            round($order['subtotal_amount'] + $order['sales_tax'] + $order['delivery_fee']
                + $order['processing_fee'] + $order['tips'], 2),
            $order['total_amount']
        );
    }

    public function testSandboxDeliveryCompletionPassesDeliveryDataToOrderCreation(): void
    {
        [$checkoutBody, $state] = $this->runWorker('neighborhub-merchant-checkout-worker.php', 'manual-delivery');
        self::assertTrue(json_decode($checkoutBody, true, 512, JSON_THROW_ON_ERROR)['success']);
        $session = json_decode($state, true, 512, JSON_THROW_ON_ERROR)['session'];
        $pendingOrders = array_values(array_filter($session, 'is_array'));
        self::assertCount(1, $pendingOrders);
        $pendingOrder = $pendingOrders[0];
        [$output] = $this->runWorker(
            'neighborhub-merchant-checkout-completion-worker.php',
            'manual-delivery',
            [base64_encode(json_encode($pendingOrder, JSON_THROW_ON_ERROR))]
        );
        $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);

        self::assertTrue($result['context']['checkout_order_saved']);
        self::assertSame('success', $result['notifications'][0]['type']);
        self::assertStringContainsString('No payment was collected', $result['notifications'][0]['message']);
        self::assertSame(1, $result['create_args'][7]);
        self::assertEquals(3.50, $result['create_args'][8]);
        self::assertEquals($pendingOrder['total_amount'], $result['create_args'][11]);
        self::assertSame('123 Synthetic Street', $result['create_args'][13]);
        self::assertSame('Ring bell', $result['create_args'][14]);
        self::assertSame('PENDING_CONFIRMATION', $result['create_args'][15]);
        self::assertTrue($result['create_args'][18]);
    }

    public function testMerchantDashboardRendersOrderQueuesAndStoreStatus(): void
    {
        [$html] = $this->runWorker('neighborhub-merchant-dashboard-view-worker.php');

        self::assertStringContainsString('data-orders-section="pending"', $html);
        self::assertStringContainsString('data-orders-section="confirmed"', $html);
        self::assertStringContainsString('data-orders-section="ready"', $html);
        self::assertStringContainsString('data-pending-count>1</span>', $html);
        self::assertStringContainsString('data-confirmed-count>1</span>', $html);
        self::assertStringContainsString('data-ready-count>1</span>', $html);
        self::assertStringContainsString('STORE ONLINE', $html);
        self::assertStringContainsString('Pending order card', $html);
        self::assertStringContainsString('Confirmed order card', $html);
        self::assertStringContainsString('Ready order card', $html);
    }
}
