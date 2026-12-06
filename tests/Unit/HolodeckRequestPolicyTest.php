<?php

use PHPUnit\Framework\TestCase;

if (!defined('MB_RUNNING')) {
    define('MB_RUNNING', true);
}
require_once __DIR__ . '/../../html/includes/classes/HolodeckRequestPolicy.class.php';

final class HolodeckRequestPolicyTest extends TestCase
{
    public function testAllowsOnlyTheWalkInApiActions(): void
    {
        foreach ([
            'quote_pos_order', 'create_pos_order', 'get_pending_orders',
            'confirm_order', 'mark_ready_for_pickup', 'complete_walk_in',
        ] as $action) {
            self::assertTrue(HolodeckRequestPolicy::allows('POST', ['api' => 'neighborhub', 'action' => $action]));
        }
    }

    public function testRejectsOtherRequestsAndMalformedParameters(): void
    {
        foreach ([
            ['GET', ['api' => 'neighborhub', 'action' => 'quote_pos_order']],
            ['POST', []],
            ['POST', ['api' => 'admin', 'action' => 'quote_pos_order']],
            ['POST', ['api' => 'neighborhub', 'action' => 'create_checkout_session']],
            ['POST', ['api' => 'neighborhub', 'action' => 'accept_delivery']],
            ['POST', ['api' => 'neighborhub', 'action' => 'complete_delivery']],
            ['POST', ['api' => 'neighborhub', 'action' => 'stripe_webhook']],
            ['POST', ['api' => ['neighborhub'], 'action' => 'quote_pos_order']],
            ['POST', ['api' => 'neighborhub', 'action' => ['quote_pos_order']]],
            ['post', ['api' => 'neighborhub', 'action' => 'quote_pos_order']],
        ] as [$method, $query]) {
            self::assertFalse(HolodeckRequestPolicy::allows($method, $query));
        }
    }
}
