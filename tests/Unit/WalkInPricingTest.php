<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../html/apps/neighborhub/includes/classes/WalkInPricing.class.php';

final class WalkInPricingTest extends TestCase
{
    private function product(): array
    {
        return [
            'price' => '10.00',
            'meta' => json_encode(['form_builder' => ['steps' => [
                ['id' => 'size', 'type' => 'radio', 'required' => true, 'options' => [
                    ['name' => 'Regular', 'included' => true, 'price' => '0.00'],
                    ['name' => 'Large', 'price' => '2.00'],
                ]],
                ['id' => 'toppings', 'type' => 'checkbox', 'options' => [
                    ['name' => 'Lettuce', 'included' => true, 'price' => '0.50'],
                    ['name' => 'Cheese', 'price' => '1.25'],
                ]],
                ['id' => 'extras', 'type' => 'add-subtract-widget', 'options' => [
                    ['name' => 'Sauce', 'price' => '0.75', 'max_quantity' => 3],
                ]],
            ]]], JSON_THROW_ON_ERROR),
        ];
    }

    public function testPricesSelectionsUsingCatalogAndIntegerCents(): void
    {
        self::assertSame(1425, WalkInPricing::priceItem($this->product(), [
            'size' => 'Large',
            'toppings' => ['Cheese'],
            'extras' => ['Sauce' => 2],
        ]));
        self::assertSame(118, WalkInPricing::tax(1425));
        self::assertSame(1, WalkInPricing::tax(7));
    }

    public function testIncludedRadioDoesNotDeductWhenAnotherOptionIsSelected(): void
    {
        self::assertSame(1200, WalkInPricing::priceItem($this->product(), [
            'size' => 'Large',
            'toppings' => ['Lettuce'],
        ]));
    }

    public function testRejectsUnknownOptionsAndExcessQuantities(): void
    {
        foreach ([
            ['size' => 'Large', 'toppings' => ['Unknown']],
            ['size' => 'Large', 'extras' => ['Sauce' => 4]],
            ['size' => 'Large', 'extras' => ['Sauce' => -1]],
            ['size' => 'Large', 'extras' => ['Sauce' => '2']],
            ['size' => 'Large', 'unknown' => []],
            ['size' => 'Large', 'toppings' => ['Cheese', 'Cheese']],
            ['toppings' => []],
        ] as $choices) {
            try {
                WalkInPricing::priceItem($this->product(), $choices);
                self::fail('Expected invalid selections to be rejected.');
            } catch (InvalidArgumentException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function testRejectsInvalidMoney(): void
    {
        $this->expectException(InvalidArgumentException::class);
        WalkInPricing::cents('1.001');
    }
}
