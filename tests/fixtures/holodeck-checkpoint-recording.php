<?php

final class HolodeckCheckpointRecording
{
    public static function validate(string $project, string $successEncoded, string $failureEncoded): void
    {
        DatabaseIsolationInspector::assertProject($project);
        $successTrace = base64_decode($successEncoded, true);
        $failureTrace = base64_decode($failureEncoded, true);
        $scenario = ScenarioCatalog::get('walk-in-cash', '1', 'walk-in-cash-v1', []);
        $trace = implode('', array_map(
            static fn(array $step): string => 'checkpoint:' . $step['id'] . "\n",
            $scenario['steps']
        ));
        if ($successTrace !== $trace . "HTTP checkout and kitchen verified\n"
            || $failureTrace !== "checkpoint:quote\ncheckpoint:confirm\ncheckpoint:accept\nfailure-control:order-still-ready\n") {
            throw new InvalidArgumentException('Invalid checkpoint recorder probe trace.');
        }
    }

    public static function record(PDO $db, RunStore $store, string $project, string $successId, string $failedId): void
    {
        $scenario = array_intersect_key(
            ScenarioCatalog::get('walk-in-cash', '1', 'walk-in-cash-v1', []),
            array_flip(['id', 'version', 'seed', 'parameters', 'description', 'steps'])
        );
        $claim = $store->startForEnvironment($successId, $project, $scenario);
        $store->finish($successId, 'infrastructure_error', $claim);
        $success = $store->read($successId);
        if ($success['run']['status'] !== 'infrastructure_error' || $success['events'] !== []) {
            throw new RuntimeException('Unexpected incomplete checkout result.');
        }

        $claim = $store->startForEnvironment($failedId, $project, $scenario);
        if ($store->recordStep($failedId, 'ready', 'failed', $claim) !== 1) {
            throw new RuntimeException('Unexpected failed checkpoint sequence.');
        }
        try {
            $store->finish($failedId, 'passed', $claim);
            throw new LogicException('A failed checkpoint was accepted as a passed run.');
        } catch (RuntimeException $exception) {
            if (!str_contains($exception->getMessage(), 'cannot pass')) {
                throw $exception;
            }
        }
        $store->finish($failedId, 'failed', $claim);
        $failure = $store->read($failedId);
        if ($failure['run']['status'] !== 'failed' || count($failure['events']) !== 1
            || $failure['events'][0]['sequence_number'] !== 1
            || $failure['events'][0]['step_id'] !== 'ready'
            || $failure['events'][0]['status'] !== 'failed'
            || $failure['events'][0]['message'] !== 'Step failed.') {
            throw new RuntimeException('Unexpected failed checkout result.');
        }
        $query = $db->prepare('SELECT message, expected, actual FROM holodeck_events WHERE run_id = ?');
        $query->execute([$failedId]);
        $raw = $query->fetchAll(PDO::FETCH_ASSOC);
        if ($raw !== [['message' => 'Step failed.', 'expected' => null, 'actual' => null]]) {
            throw new RuntimeException('Unexpected stored checkpoint diagnostics.');
        }
    }
}
