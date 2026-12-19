<?php

use PHPUnit\Framework\TestCase;

final class CustomerSettingsTest extends TestCase
{
    private function request(string $scenario): array
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../fixtures/customer-settings-worker.php', $scenario],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error);
        $marker = strrpos($error, 'RESULT:');
        self::assertNotFalse($marker, $error);
        $result = json_decode(substr($error, $marker + 7), true, 512, JSON_THROW_ON_ERROR);
        $result['body'] = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        return $result;
    }

    public function testUpdatesOnlyCurrentCustomerAndAllowedFields(): void
    {
        $result = $this->request('save');
        self::assertSame(200, $result['status']);
        self::assertTrue($result['body']['success']);
        self::assertSame([
            ['id' => 12, 'display_name' => 'Updated', 'phone' => '555', 'status' => 'paused'],
            ['id' => 99, 'display_name' => 'Other', 'phone' => '456', 'status' => 'active'],
        ], $result['rows']);
    }

    public function testRejectsInvalidRequestsAndReportsSaveFailure(): void
    {
        foreach (['get' => 405, 'guest' => 401, 'csrf' => 401, 'long' => 400, 'invalid' => 400, 'missing' => 404, 'failure' => 500] as $scenario => $status) {
            $result = $this->request($scenario);
            self::assertSame($status, $result['status'], $scenario);
            self::assertNotEmpty($result['body']['error'], $scenario);
            self::assertSame('Original', $result['rows'][0]['display_name'], $scenario);
            self::assertSame('Other', $result['rows'][1]['display_name'], $scenario);
        }
    }

    public function testReadsLocationsAndLegacyEmptyValues(): void
    {
        $result = $this->request('locations-read');
        self::assertSame(200, $result['status']);
        self::assertSame(['First', 'Second'], array_column($result['body']['locations'], 'address'));
        self::assertSame(hash('sha256', $result['stored_locations'][0]), $result['body']['version']);
        foreach (['locations-empty', 'locations-null'] as $scenario) {
            self::assertSame([], $this->request($scenario)['body']['locations']);
        }
        self::assertSame(500, $this->request('locations-malformed')['status']);
    }

    public function testAddEditRemoveAndDefaultPreserveOtherLocations(): void
    {
        foreach ([
            'locations-add' => ['Updated Address', 'First', 'Second'],
            'locations-edit' => ['Updated Address', 'Second'],
            'locations-remove' => ['First'],
            'locations-default' => ['Second', 'First'],
        ] as $scenario => $expected) {
            $result = $this->request($scenario);
            self::assertSame(200, $result['status'], $scenario);
            $saved = json_decode($result['stored_locations'][0], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame($expected, array_column($saved, 'address'), $scenario);
            self::assertSame('[]', $result['stored_locations'][1], $scenario);
            self::assertSame(hash('sha256', $result['stored_locations'][0]), $result['body']['version']);
            if ($scenario === 'locations-edit') {
                self::assertSame(['nested' => []], $saved[0]['extra']);
                self::assertStringContainsString('"nested":{}', $result['stored_locations'][0]);
                self::assertSame('Side door', $saved[0]['delivery_notes']);
            }
        }
    }

    public function testRejectsUnsafeLocationChanges(): void
    {
        foreach (['locations-stale' => 409, 'locations-csrf' => 401, 'locations-guest' => 401, 'locations-missing' => 404, 'locations-invalid' => 400, 'locations-invalid-default' => 400, 'locations-failure' => 500] as $scenario => $status) {
            $result = $this->request($scenario);
            self::assertSame($status, $result['status'], $scenario);
            self::assertNotEmpty($result['body']['error'], $scenario);
            self::assertSame(['First', 'Second'], array_column(json_decode($result['stored_locations'][0], true), 'address'), $scenario);
            self::assertSame('[]', $result['stored_locations'][1], $scenario);
        }
    }
}
