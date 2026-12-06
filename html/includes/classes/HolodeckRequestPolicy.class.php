<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class HolodeckRequestPolicy
{
    public static function allows(string $method, array $query): bool
    {
        return $method === 'POST'
            && ($query['api'] ?? null) === 'neighborhub'
            && in_array($query['action'] ?? null, [
                'quote_pos_order',
                'create_pos_order',
                'get_pending_orders',
                'confirm_order',
                'mark_ready_for_pickup',
                'complete_walk_in',
            ], true);
    }
}
