<?php

use PHPUnit\Framework\TestCase;

final class MerchantDataTransferApiTest extends TestCase
{
    private function request(string $scenario): array
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../fixtures/merchant-data-api-worker.php', $scenario],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $body = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);
        $lines = explode("\n", trim($errors));
        $status = (int)array_pop($lines);
        self::assertSame('', implode("\n", $lines));
        return [$status, json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
    }

    public function testOnlyActiveMerchantOwnersAndPlatformAdminsCanExport(): void
    {
        foreach (['guest' => 401, 'staff' => 403, 'inactive' => 403, 'cross-merchant' => 403, 'csrf' => 401] as $scenario => $expected) {
            [$status, $body] = $this->request($scenario);
            self::assertSame($expected, $status, $scenario);
        }
        foreach (['owner' => 8, 'admin' => 9] as $scenario => $merchantId) {
            [$status, $body] = $this->request($scenario);
            self::assertSame(200, $status);
            self::assertSame($merchantId, $body['file']['merchant_id']);
            self::assertSame(['general'], $body['file']['sections']);
        }
    }

    public function testImportRejectsAFileThatDoesNotMatchThePreview(): void
    {
        [$status, $body] = $this->request('forged-preview');
        self::assertSame(400, $status);
        self::assertStringContainsString('Preview the same file', $body['error']);
    }

    public function testPreviewAndMatchingConfirmationAreAccepted(): void
    {
        [$status, $body] = $this->request('preview');
        self::assertSame(200, $status);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $body['preview_token']);
        [$status, $body] = $this->request('valid-import');
        self::assertSame(200, $status);
        self::assertTrue($body['success']);
    }

    public function testOversizedTransferRequestIsRejected(): void
    {
        [$status, $body] = $this->request('oversized');
        self::assertSame(413, $status);
        self::assertStringContainsString('5 MB', $body['error']);
    }
}
