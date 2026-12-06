<?php

use PHPUnit\Framework\TestCase;

final class NeighborhubSandboxConfirmationTest extends TestCase
{
    public function testSandboxConfirmationDoesNotCaptureOrDeposit(): void
    {
        [$response, $state] = $this->request('sandbox');
        self::assertTrue($response['success']);
        self::assertSame(200, $state['status']);
        self::assertSame('CONFIRMED', $state['state']);
        self::assertSame([], $state['calls']);
    }

    public function testLiveConfirmationRetainsCaptureAndDeposit(): void
    {
        [$response, $state] = $this->request('live');
        self::assertTrue($response['success']);
        self::assertSame(200, $state['status']);
        self::assertSame('CONFIRMED', $state['state']);
        self::assertSame(['stripe_key', 'stripe_retrieve', 'stripe_capture', 'vault_deposit'], $state['calls']);
    }

    public function testHolodeckBlocksAnOnlineOrderWithPaymentIntentBeforeChangingState(): void
    {
        [$response, $state] = $this->request('holodeck');
        self::assertFalse($response['success']);
        self::assertSame(409, $state['status']);
        self::assertSame('PENDING_CONFIRMATION', $state['state']);
        self::assertSame([], $state['calls']);
    }

    public function testHolodeckConfirmsSimulatedOnlineOrderWithoutPaymentServices(): void
    {
        [$response, $state] = $this->request('holodeck-safe');
        self::assertTrue($response['success']);
        self::assertSame(200, $state['status']);
        self::assertSame('CONFIRMED', $state['state']);
        self::assertSame([], $state['calls']);
    }

    private function request(string $mode): array
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../fixtures/neighborhub-confirm-sandbox-worker.php', $mode],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error);
        $jsonStart = strpos($error, '{"status":');
        self::assertNotFalse($jsonStart, $error);
        return [
            json_decode($output, true, 512, JSON_THROW_ON_ERROR),
            json_decode(substr($error, $jsonStart), true, 512, JSON_THROW_ON_ERROR),
        ];
    }
}
