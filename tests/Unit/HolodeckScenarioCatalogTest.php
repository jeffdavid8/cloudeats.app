<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/ScenarioCatalog.php';
require_once __DIR__ . '/../../html/apps/neighborhub/includes/classes/WalkInPricing.class.php';

final class HolodeckScenarioCatalogTest extends TestCase
{
    public function testWalkInDefinitionIsDeterministicAndMatchesFixture(): void
    {
        $scenario = ScenarioCatalog::get('walk-in-cash', '1', 'walk-in-cash-v1', []);
        self::assertSame($scenario, ScenarioCatalog::get('walk-in-cash', '1', 'walk-in-cash-v1', []));
        self::assertSame('walk-in-cash', $scenario['id']);
        self::assertSame('1', $scenario['version']);
        self::assertSame('walk-in-cash-v1', $scenario['seed']);
        self::assertSame([], $scenario['parameters']);
        self::assertSame(['product_id' => 1, 'quantity' => 1, 'tips_cents' => 0, 'payment_method' => 'CASH'], $scenario['inputs']);
        self::assertSame(['quote', 'confirm', 'accept', 'ready', 'handoff'], array_column($scenario['steps'], 'id'));
        foreach ($scenario['steps'] as $step) {
            self::assertNotEmpty($step['action']);
            self::assertNotEmpty($step['expected']);
        }
        self::assertSame(120, $scenario['max_runtime_seconds']);
        self::assertArrayHasKey('merchant_staff', $scenario['actors']);
        self::assertArrayHasKey('customer', $scenario['actors']);
        self::assertStringContainsString('owned by this run', $scenario['cleanup']);

        $fixture = json_decode(
            file_get_contents(__DIR__ . '/../../holodeck/fixtures/walk-in-cash.json'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        self::assertSame(['id' => $fixture['scenario'], 'version' => $fixture['version']], $scenario['fixture']);
        self::assertSame('10.00', $fixture['product_price']);
        $subtotal = WalkInPricing::cents($fixture['product_price']) * $scenario['inputs']['quantity'];
        $tax = WalkInPricing::tax($subtotal);
        self::assertSame(1000, $subtotal);
        self::assertSame(83, $tax);
        self::assertSame(1083, $subtotal + $tax + $scenario['inputs']['tips_cents']);
        self::assertStringContainsString('total 1083 cents', $scenario['steps'][0]['expected'][0]);
    }

    /**
     * @dataProvider invalidInputs
     */
    public function testRejectsUnlistedInputs(string $id, string $version, string $seed, array $parameters): void
    {
        $this->expectException(InvalidArgumentException::class);
        ScenarioCatalog::get($id, $version, $seed, $parameters);
    }

    public static function invalidInputs(): array
    {
        return [
            'unknown scenario' => ['other', '1', 'walk-in-cash-v1', []],
            'path as scenario' => ['../walk-in-cash', '1', 'walk-in-cash-v1', []],
            'wrong version' => ['walk-in-cash', '2', 'walk-in-cash-v1', []],
            'wrong seed' => ['walk-in-cash', '1', 'other', []],
            'extra parameter' => ['walk-in-cash', '1', 'walk-in-cash-v1', ['url' => 'http://example.invalid']],
            'numeric parameter' => ['walk-in-cash', '1', 'walk-in-cash-v1', [0]],
        ];
    }
}
