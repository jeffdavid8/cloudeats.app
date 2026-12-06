<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/WalkInFixture.php';

final class ScenarioCatalog
{
    public const WALK_IN_VERSION = '1';
    public const WALK_IN_SEED = 'walk-in-cash-v1';

    public static function get(string $id, string $version, string $seed, array $parameters): array
    {
        if ($id !== WalkInFixture::SCENARIO_ID || $version !== self::WALK_IN_VERSION) {
            throw new InvalidArgumentException('Unknown Holodeck scenario or version.');
        }
        if ($seed !== self::WALK_IN_SEED || $parameters !== []) {
            throw new InvalidArgumentException('Unsupported Holodeck scenario seed or parameters.');
        }

        return [
            'id' => WalkInFixture::SCENARIO_ID,
            'version' => self::WALK_IN_VERSION,
            'seed' => self::WALK_IN_SEED,
            'parameters' => [],
            'description' => 'Simulated cash walk-in checkout and kitchen handoff.',
            'fixture' => ['id' => WalkInFixture::SCENARIO_ID, 'version' => WalkInFixture::VERSION],
            'actors' => [
                'merchant_staff' => 'Synthetic fixture merchant staff; simulated authentication is not yet implemented.',
                'customer' => 'Anonymous walk-in customer; no customer account or personal data.',
            ],
            'inputs' => ['product_id' => 1, 'quantity' => 1, 'tips_cents' => 0, 'payment_method' => 'CASH'],
            'steps' => [
                [
                    'id' => 'quote',
                    'action' => 'Request a server-priced cash quote for the fixture product.',
                    'expected' => ['Quote shows one fixture item, subtotal 1000 cents, tax 83 cents, and total 1083 cents.', 'Checkout is clearly labeled as simulated.'],
                ],
                [
                    'id' => 'confirm',
                    'action' => 'Confirm the simulated cash checkout.',
                    'expected' => ['One WALK_IN order is recorded with CASH, payment status SIMULATED, and state PENDING_CONFIRMATION.', 'No real payment is collected.'],
                ],
                [
                    'id' => 'accept',
                    'action' => 'Accept the order in the merchant kitchen.',
                    'expected' => ['The order is visible in the kitchen and advances to CONFIRMED.'],
                ],
                [
                    'id' => 'ready',
                    'action' => 'Mark the order ready.',
                    'expected' => ['The order is visible as READY_FOR_PICKUP.'],
                ],
                [
                    'id' => 'handoff',
                    'action' => 'Complete the walk-in handoff.',
                    'expected' => ['The order reaches DELIVERED as a walk-in handoff.', 'No courier job or vault credit is created.'],
                ],
            ],
            'cleanup' => 'Only resources owned by this run may be removed; retain separate results.',
            'max_runtime_seconds' => 120,
        ];
    }
}
