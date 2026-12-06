<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/ResourceIntentInventory.php';

final class HolodeckResourceIntentInventoryTest extends TestCase
{
    private const RUN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const CONTAINER = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    private function intent(string $slot): array
    {
        return ['slot' => $slot, 'resource_name' => 'holodeck-' . self::RUN . '-' . $slot];
    }

    public function testMissingAndExactMatchingContainerAndVolumeAreObservedReadOnly(): void
    {
        $commands = [];
        $intents = [$this->intent('application'), $this->intent('database'), $this->intent('database-data')];
        $outputs = [
            json_encode(['id' => str_repeat('c', 64), 'name' => 'unrelated-' . $intents[0]['resource_name']]) . "\n",
            json_encode(['id' => self::CONTAINER, 'name' => $intents[1]['resource_name']]) . "\n",
            json_encode(['id' => self::CONTAINER, 'name' => '/' . $intents[1]['resource_name'], 'state' => 'exited',
                'labels' => ['org.cloudeats.holodeck.run' => self::RUN, 'org.cloudeats.holodeck.slot' => 'database', 'secret' => 'hidden']]),
            json_encode(['name' => $intents[2]['resource_name']]) . "\n",
            json_encode(['name' => $intents[2]['resource_name'], 'labels' => null]),
        ];
        $observed = ResourceIntentInventory::observe(self::RUN, $intents, static function (array $command) use (&$commands, &$outputs): string {
            $commands[] = $command;
            return array_shift($outputs);
        });
        self::assertSame([
            ['slot' => 'application', 'name' => $intents[0]['resource_name'], 'observation' => 'not_found'],
            ['slot' => 'database', 'name' => $intents[1]['resource_name'], 'observation' => 'present',
                'labels_match' => true, 'container_id' => self::CONTAINER, 'state' => 'exited'],
            ['slot' => 'database-data', 'name' => $intents[2]['resource_name'], 'observation' => 'present', 'labels_match' => false],
        ], $observed);
        self::assertSame([], $outputs);
        self::assertSame(['docker', 'container', 'inspect'], array_slice($commands[2], 0, 3));
        self::assertSame(self::CONTAINER, end($commands[2]));
        self::assertSame(['docker', 'volume', 'inspect'], array_slice($commands[4], 0, 3));
        self::assertSame($intents[2]['resource_name'], end($commands[4]));
        self::assertStringNotContainsString('hidden', json_encode($observed));
    }

    public function testAllInputsAreValidatedBeforeDockerCalls(): void
    {
        $valid = $this->intent('application');
        foreach ([
            ['invalid', [$valid]],
            [self::RUN, [$valid, $valid]],
            [self::RUN, [$valid, $this->intent('../shared')]],
            [self::RUN, [$valid, ['slot' => 'database', 'resource_name' => 'shared']]],
            [self::RUN, ['key' => $valid]],
        ] as [$run, $intents]) {
            $called = false;
            try {
                ResourceIntentInventory::observe($run, $intents, static function () use (&$called): string {
                    $called = true;
                    return '';
                });
                self::fail('Invalid input accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertFalse($called);
            }
        }
    }

    public function testInvalidListsAndChangedOrMalformedInspectionsFailClosed(): void
    {
        $intent = $this->intent('application');
        $list = json_encode(['id' => self::CONTAINER, 'name' => $intent['resource_name']]);
        $good = ['id' => self::CONTAINER, 'name' => '/' . $intent['resource_name'], 'state' => 'created', 'labels' => []];
        foreach ([
            ['not json'],
            [str_repeat('x', 65537)],
            [json_encode(['id' => 'bad', 'name' => $intent['resource_name']])],
            [$list . "\n" . $list],
            [$list, json_encode(array_replace($good, ['id' => str_repeat('c', 64)]))],
            [$list, json_encode(array_replace($good, ['name' => '/other']))],
            [$list, json_encode(array_replace($good, ['state' => 'unknown']))],
            [$list, json_encode(array_diff_key($good, ['labels' => true]))],
            [$list, json_encode(array_replace($good, ['labels' => 'invalid']))],
        ] as $outputs) {
            try {
                ResourceIntentInventory::observe(self::RUN, [$intent], static function () use (&$outputs): string {
                    return array_shift($outputs);
                });
                self::fail('Invalid inventory accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Holodeck Docker inventory', $exception->getMessage());
            }
        }
    }

    public function testDockerFailuresPropagateAndNeverBecomeNotFound(): void
    {
        $this->expectExceptionMessage('Docker unavailable');
        ResourceIntentInventory::observe(self::RUN, [$this->intent('application')], static function (): string {
            throw new RuntimeException('Docker unavailable');
        });
    }

    public function testReceiptFindsRenamedContainerAndDistinguishesNameReplacement(): void
    {
        $intent = $this->intent('application');
        $receipt = ['slot' => 'application', 'resource_name' => $intent['resource_name'], 'container_id' => self::CONTAINER];
        $replacement = str_repeat('c', 64);
        $outputs = [
            json_encode(['id' => $replacement, 'name' => $intent['resource_name']]),
            json_encode(['id' => $replacement, 'name' => '/' . $intent['resource_name'], 'state' => 'running', 'labels' => null]),
            json_encode(['id' => self::CONTAINER, 'name' => 'renamed-test']),
            json_encode(['id' => self::CONTAINER, 'name' => '/renamed-test', 'state' => 'exited',
                'labels' => ['org.cloudeats.holodeck.run' => self::RUN, 'org.cloudeats.holodeck.slot' => 'application']]),
        ];
        $commands = [];
        $result = ResourceIntentInventory::observeWithReceipts(self::RUN, [$intent], [$receipt],
            static function (array $command) use (&$outputs, &$commands): string {
                $commands[] = $command;
                return array_shift($outputs);
            });
        self::assertSame($replacement, $result[0]['container_id']);
        self::assertFalse($result[0]['labels_match']);
        self::assertSame([
            'container_id' => self::CONTAINER, 'observation' => 'present', 'name_matches_intent' => false,
            'labels_match' => true, 'state' => 'exited', 'matches_name_observation' => false,
        ], $result[0]['receipt']);
        self::assertContains('id=' . self::CONTAINER, $commands[2]);
        self::assertSame(self::CONTAINER, end($commands[3]));
        self::assertStringNotContainsString('renamed-test', json_encode($result));
    }

    public function testReceiptReportsMissingAndUnrecordedWithoutAssumingAbsence(): void
    {
        $intent = $this->intent('application');
        $receipt = ['slot' => 'application', 'resource_name' => $intent['resource_name'], 'container_id' => self::CONTAINER];
        $outputs = ['', ''];
        $result = ResourceIntentInventory::observeWithReceipts(self::RUN, [$intent], [$receipt],
            static function () use (&$outputs): string { return array_shift($outputs); });
        self::assertSame('not_found', $result[0]['observation']);
        self::assertSame(['container_id' => self::CONTAINER, 'observation' => 'not_found'], $result[0]['receipt']);
        $result = ResourceIntentInventory::observeWithReceipts(self::RUN, [$intent], [],
            static fn (): string => '');
        self::assertSame(['observation' => 'unrecorded'], $result[0]['receipt']);
    }

    public function testReceiptsAreValidatedBeforeDockerCalls(): void
    {
        $intent = $this->intent('application');
        $receipt = ['slot' => 'application', 'resource_name' => $intent['resource_name'], 'container_id' => self::CONTAINER];
        foreach ([
            [$receipt, $receipt],
            [array_replace($receipt, ['container_id' => 'bad'])],
            [array_replace($receipt, ['slot' => 'database'])],
            [array_replace($receipt, ['slot' => 'database-data'])],
            [array_replace($receipt, ['resource_name' => 'other'])],
        ] as $invalid) {
            $called = false;
            try {
                ResourceIntentInventory::observeWithReceipts(self::RUN, [$intent], $invalid,
                    static function () use (&$called): string { $called = true; return ''; });
                self::fail('Invalid receipt accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertFalse($called);
            }
        }
    }

    public function testReceiptLookupRejectsChangesAndErrors(): void
    {
        $intent = $this->intent('application');
        $receipt = ['slot' => 'application', 'resource_name' => $intent['resource_name'], 'container_id' => self::CONTAINER];
        $listed = json_encode(['id' => self::CONTAINER, 'name' => 'renamed']);
        foreach ([
            ['', json_encode(['id' => str_repeat('c', 64), 'name' => 'other'])],
            ['', $listed . "\n" . $listed],
            ['', $listed, json_encode(['id' => self::CONTAINER, 'name' => '/changed', 'state' => 'running', 'labels' => null])],
            ['', $listed, json_encode(['id' => self::CONTAINER, 'name' => '/renamed', 'state' => 'unknown', 'labels' => null])],
        ] as $outputs) {
            try {
                ResourceIntentInventory::observeWithReceipts(self::RUN, [$intent], [$receipt],
                    static function () use (&$outputs): string { return array_shift($outputs); });
                self::fail('Invalid receipt observation accepted.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('Holodeck Docker inventory', $exception->getMessage());
            }
        }
        $calls = 0;
        try {
            ResourceIntentInventory::observeWithReceipts(self::RUN, [$intent], [$receipt],
                static function () use (&$calls): string {
                    if ($calls++ === 0) { return ''; }
                    throw new RuntimeException('receipt lookup unavailable');
                });
            self::fail('Receipt lookup failure hidden.');
        } catch (RuntimeException $exception) {
            self::assertSame('receipt lookup unavailable', $exception->getMessage());
        }
    }
}
