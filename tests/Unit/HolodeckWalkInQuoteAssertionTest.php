<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/WalkInQuoteAssertion.php';

final class HolodeckWalkInQuoteAssertionTest extends TestCase
{
    private const QUOTE_ID = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testAcceptsTheExpectedSyntheticQuote(): void
    {
        WalkInQuoteAssertion::verify($this->quote(), self::QUOTE_ID);
        self::assertTrue(true);
    }

    public function testRejectsAlteredAndMalformedQuotesWithoutIncludingRawValues(): void
    {
        $mutations = [
            static function (&$q): void { $q['quote_id'] = str_repeat('b', 32); },
            static function (&$q): void { $q['merchant_id'] = 2; },
            static function (&$q): void { $q['payment_method'] = 'EXTERNAL_CARD'; },
            static function (&$q): void { $q['sandbox_mode'] = false; },
            static function (&$q): void { $q['sandbox_mode'] = 1; },
            static function (&$q): void { unset($q['sandbox_mode']); },
            static function (&$q): void { $q['items'] = []; },
            static function (&$q): void { $q['items'][] = $q['items'][0]; },
            static function (&$q): void { $q['items'] = ['first' => $q['items'][0]]; },
            static function (&$q): void { $q['items'][0] = 'invalid'; },
            static function (&$q): void { $q['items'][0]['product_id'] = 2; },
            static function (&$q): void { $q['items'][0]['name'] = 'private diagnostic'; },
            static function (&$q): void { $q['items'][0]['quantity'] = '1'; },
            static function (&$q): void { $q['items'][0]['unit_cents'] = 1; },
            static function (&$q): void { $q['items'][0]['customizations'] = []; },
            static function (&$q): void { unset($q['items'][0]['customizations']); },
            static function (&$q): void { $q['items'][0]['customer_notes'] = 'private diagnostic'; },
            static function (&$q): void { $q['subtotal_cents'] = 999; },
            static function (&$q): void { $q['tax_cents'] = 82; },
            static function (&$q): void { $q['tips_cents'] = 1; },
            static function (&$q): void { $q['total_cents'] = '1083'; },
            static function (&$q): void { unset($q['total_cents']); },
        ];
        foreach ($mutations as $mutation) {
            $quote = $this->quote();
            $mutation($quote);
            try {
                WalkInQuoteAssertion::verify($quote, self::QUOTE_ID);
                self::fail('An altered synthetic quote was accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Synthetic quote', $exception->getMessage());
                self::assertStringNotContainsString('private diagnostic', $exception->getMessage());
            }
        }
    }

    public function testRejectsInvalidExpectedId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid synthetic quote ID.');
        WalkInQuoteAssertion::verify($this->quote(), '../private diagnostic');
    }

    private function quote(): array
    {
        return [
            'quote_id' => self::QUOTE_ID, 'merchant_id' => 1, 'payment_method' => 'CASH', 'sandbox_mode' => true,
            'items' => [[
                'product_id' => 1, 'name' => 'Simulated Sandwich', 'quantity' => 1, 'unit_cents' => 1000,
                'customizations' => null, 'customer_notes' => '',
            ]],
            'subtotal_cents' => 1000, 'tax_cents' => 83, 'tips_cents' => 0, 'total_cents' => 1083,
        ];
    }
}
