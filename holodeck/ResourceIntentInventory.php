<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class ResourceIntentInventory
{
    private const SLOTS = ['application', 'database', 'database-data'];
    private const MAX_OUTPUT_BYTES = 65536;

    public static function observeWithReceipts(string $runId, array $intents, array $receipts, callable $docker): array
    {
        $slots = self::validateIntents($runId, $intents);
        if (!array_is_list($receipts) || count($receipts) > 2) {
            throw new InvalidArgumentException('Invalid Holodeck resource inventory input.');
        }
        $bySlot = [];
        foreach ($receipts as $receipt) {
            if (!is_array($receipt) || !is_string($receipt['slot'] ?? null)
                || !in_array($receipt['slot'], ['application', 'database'], true)
                || !isset($slots[$receipt['slot']]) || isset($bySlot[$receipt['slot']])
                || ($receipt['resource_name'] ?? null) !== $slots[$receipt['slot']]
                || !is_string($receipt['container_id'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $receipt['container_id'])) {
                throw new InvalidArgumentException('Invalid Holodeck resource inventory receipt.');
            }
            $bySlot[$receipt['slot']] = $receipt['container_id'];
        }

        $observations = self::observe($runId, $intents, $docker);
        foreach ($observations as &$observation) {
            $slot = $observation['slot'];
            if ($slot === 'database-data') {
                continue;
            }
            if (!isset($bySlot[$slot])) {
                $observation['receipt'] = ['observation' => 'unrecorded'];
                continue;
            }
            $id = $bySlot[$slot];
            $rows = self::lines(self::command($docker, [
                'docker', 'container', 'ls', '--all', '--no-trunc', '--filter', 'id=' . $id,
                '--format', '{"id":{{json .ID}},"name":{{json .Names}}}',
            ]));
            if (count($rows) > 1) {
                throw new RuntimeException('Ambiguous Holodeck Docker inventory response.');
            }
            if ($rows === []) {
                $observation['receipt'] = ['container_id' => $id, 'observation' => 'not_found'];
                continue;
            }
            $listed = self::decode($rows[0]);
            if (($listed['id'] ?? null) !== $id || !is_string($listed['name'] ?? null)
                || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/D', $listed['name'])) {
                throw new RuntimeException('Invalid Holodeck Docker inventory response.');
            }
            $inspected = self::decode(self::command($docker, [
                'docker', 'container', 'inspect', '--format',
                '{"id":{{json .Id}},"name":{{json .Name}},"state":{{json .State.Status}},"labels":{{json .Config.Labels}}}', $id,
            ]));
            if (($inspected['id'] ?? null) !== $id || ($inspected['name'] ?? null) !== '/' . $listed['name']
                || !in_array($inspected['state'] ?? null, ['created', 'running', 'paused', 'restarting', 'removing', 'exited', 'dead'], true)
                || !array_key_exists('labels', $inspected)
                || (!is_array($inspected['labels']) && $inspected['labels'] !== null)) {
                throw new RuntimeException('Holodeck Docker inventory changed or returned invalid inspection data.');
            }
            $labels = $inspected['labels'] ?? [];
            $observation['receipt'] = [
                'container_id' => $id,
                'observation' => 'present',
                'name_matches_intent' => $listed['name'] === $observation['name'],
                'labels_match' => ($labels['org.cloudeats.holodeck.run'] ?? null) === $runId
                    && ($labels['org.cloudeats.holodeck.slot'] ?? null) === $slot,
                'state' => $inspected['state'],
                'matches_name_observation' => $observation['observation'] === 'present'
                    && $observation['container_id'] === $id,
            ];
        }
        unset($observation);
        return $observations;
    }

    public static function observe(string $runId, array $intents, callable $docker): array
    {
        self::validateIntents($runId, $intents);
        $result = [];
        foreach ($intents as $intent) {
            $slot = $intent['slot'];
            $name = $intent['resource_name'];
            $volume = $slot === 'database-data';
            $format = $volume
                ? '{"name":{{json .Name}}}'
                : '{"id":{{json .ID}},"name":{{json .Names}}}';
            $arguments = $volume
                ? ['docker', 'volume', 'ls', '--filter', 'name=' . $name, '--format', $format]
                : ['docker', 'container', 'ls', '--all', '--no-trunc', '--filter', 'name=' . $name, '--format', $format];
            $rows = self::lines(self::command($docker, $arguments));
            $matches = [];
            foreach ($rows as $row) {
                $entry = self::decode($row);
                if (!is_string($entry['name'] ?? null)
                    || (!$volume && (!is_string($entry['id'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $entry['id'])))) {
                    throw new RuntimeException('Invalid Holodeck Docker inventory response.');
                }
                if ($entry['name'] === $name) {
                    $matches[] = $entry;
                }
            }
            if (count($matches) > 1) {
                throw new RuntimeException('Ambiguous Holodeck Docker inventory response.');
            }
            if ($matches === []) {
                $result[] = ['slot' => $slot, 'name' => $name, 'observation' => 'not_found'];
                continue;
            }
            $inspectFormat = $volume
                ? '{"name":{{json .Name}},"labels":{{json .Labels}}}'
                : '{"id":{{json .Id}},"name":{{json .Name}},"state":{{json .State.Status}},"labels":{{json .Config.Labels}}}';
            $target = $volume ? $name : $matches[0]['id'];
            $inspected = self::decode(self::command($docker, [
                'docker', $volume ? 'volume' : 'container', 'inspect', '--format', $inspectFormat, $target,
            ]));
            if (($inspected['name'] ?? null) !== ($volume ? $name : '/' . $name)
                || (!$volume && (($inspected['id'] ?? null) !== $target
                    || !in_array($inspected['state'] ?? null, ['created', 'running', 'paused', 'restarting', 'removing', 'exited', 'dead'], true)))
                || !array_key_exists('labels', $inspected)
                || (!is_array($inspected['labels']) && $inspected['labels'] !== null)) {
                throw new RuntimeException('Holodeck Docker inventory changed or returned invalid inspection data.');
            }
            $labels = $inspected['labels'] ?? [];
            $entry = [
                'slot' => $slot,
                'name' => $name,
                'observation' => 'present',
                'labels_match' => ($labels['org.cloudeats.holodeck.run'] ?? null) === $runId
                    && ($labels['org.cloudeats.holodeck.slot'] ?? null) === $slot,
            ];
            if (!$volume) {
                $entry['container_id'] = $target;
                $entry['state'] = $inspected['state'];
            }
            $result[] = $entry;
        }
        return $result;
    }

    private static function validateIntents(string $runId, array $intents): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $runId) || !array_is_list($intents) || count($intents) > count(self::SLOTS)) {
            throw new InvalidArgumentException('Invalid Holodeck resource inventory input.');
        }
        $seen = [];
        foreach ($intents as $intent) {
            if (!is_array($intent) || !is_string($intent['slot'] ?? null)
                || !in_array($intent['slot'], self::SLOTS, true) || isset($seen[$intent['slot']])
                || ($intent['resource_name'] ?? null) !== 'holodeck-' . $runId . '-' . $intent['slot']) {
                throw new InvalidArgumentException('Invalid Holodeck resource inventory input.');
            }
            $seen[$intent['slot']] = $intent['resource_name'];
        }
        return $seen;
    }

    private static function command(callable $docker, array $arguments): string
    {
        $output = $docker($arguments);
        if (!is_string($output) || strlen($output) > self::MAX_OUTPUT_BYTES) {
            throw new RuntimeException('Invalid or oversized Holodeck Docker inventory output.');
        }
        return $output;
    }

    private static function lines(string $output): array
    {
        $output = trim($output);
        return $output === '' ? [] : preg_split('/\r?\n/', $output);
    }

    private static function decode(string $output): array
    {
        try {
            $value = json_decode($output, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Invalid Holodeck Docker inventory response.', 0, $exception);
        }
        if (!is_array($value) || array_is_list($value)) {
            throw new RuntimeException('Invalid Holodeck Docker inventory response.');
        }
        return $value;
    }
}
