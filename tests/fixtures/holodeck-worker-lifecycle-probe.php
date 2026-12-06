<?php

define('MB_RUNNING', true);
require_once '/probe/holodeck/WorkerLifecycle.php';
require_once '/probe/holodeck/WorkerCycle.php';
require_once '/probe/holodeck/WorkerRunStore.php';
require_once '/probe/holodeck/ResultsDatabase.php';

final class WorkerProbeRuntime implements HolodeckWorkerRuntime
{
    public array $calls = [];
    public ?Closure $onPoll = null;
    public ?Closure $onCleanup = null;
    public bool $failQuiesce = false;
    public HolodeckStepState $state = HolodeckStepState::Passed;

    public function beginStep(string $stepId): void { $this->calls[] = 'begin:' . $stepId; }
    public function pollStep(): HolodeckStepState
    {
        $this->calls[] = 'poll';
        if ($this->onPoll !== null) { ($this->onPoll)(); }
        return $this->state;
    }
    public function quiesce(): void
    {
        $this->calls[] = 'quiesce';
        if ($this->failQuiesce) { throw new RuntimeException('fixture quiesce failure'); }
    }
    public function cleanup(): void
    {
        $this->calls[] = 'cleanup';
        if ($this->onCleanup !== null) { ($this->onCleanup)(); }
    }
}

try {
    $db = ResultsDatabase::connect();
    $owner = new RunStore($db);
    $recorderDb = new PDO(
        'mysql:unix_socket=/var/run/holodeck-results/mysqld.sock;dbname=holodeck_results',
        'holodeck_recorder',
        'holodeck-recorder-fixture-only',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $recorder = new RunStore($recorderDb, true);
    $queue = static fn (): string => $owner->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], 'holodeck-test-worker', 42);
    $run = static fn (WorkerProbeRuntime $runtime): WorkerLifecycle => new WorkerLifecycle(
        new WorkerRunStore($recorder, 'holodeck-test-worker'), $runtime, static fn (): float => hrtime(true) / 1e9,
        static function (): void { usleep(10000); }
    );

    $wrongEnvironmentId = $owner->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], 'holodeck-test-other', 42);
    $runtime = new WorkerProbeRuntime();
    try {
        $run($runtime)->run($wrongEnvironmentId, 10);
        throw new LogicException('A worker accepted a different environment.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'does not match the worker environment')) {
            throw $exception;
        }
    }
    if ($runtime->calls !== [] || $owner->read($wrongEnvironmentId)['run']['status'] !== 'queued') {
        throw new RuntimeException('An environment mismatch touched the runtime or run.');
    }

    $id = $queue();
    $runtime = new WorkerProbeRuntime();
    if ($run($runtime)->run($id, 10) !== 'passed') {
        throw new RuntimeException('Fake worker did not pass.');
    }
    $snapshot = $owner->read($id);
    if ($snapshot['run']['status'] !== 'passed'
        || array_column($snapshot['events'], 'step_id') !== ['quote', 'confirm', 'accept', 'ready', 'handoff']
        || array_slice($runtime->calls, -2) !== ['quiesce', 'cleanup']) {
        throw new RuntimeException('Unexpected fake worker pass result.');
    }

    $id = $queue();
    $runtime = new WorkerProbeRuntime();
    $runtime->onPoll = static function () use ($owner, $id): void { $owner->requestStop($id, 42); };
    if ($run($runtime)->run($id, 10) !== 'cancelled') {
        throw new RuntimeException('Fake worker did not honor the stop request.');
    }
    $snapshot = $owner->read($id);
    if ($snapshot['run']['status'] !== 'cancelled' || $snapshot['events'] !== []
        || ($snapshot['run']['stop_request']['requested_by'] ?? null) !== 'user:42'
        || array_slice($runtime->calls, -2) !== ['quiesce', 'cleanup']) {
        throw new RuntimeException('Unexpected fake worker cancellation result.');
    }

    $id = $queue();
    $runtime = new WorkerProbeRuntime();
    $runtime->onCleanup = static function () use ($owner, $id): void { $owner->requestStop($id, 99); };
    if ($run($runtime)->run($id, 10) !== 'cancelled') {
        throw new RuntimeException('A stop during cleanup was not honoured.');
    }
    $snapshot = $owner->read($id);
    if ($snapshot['run']['status'] !== 'cancelled' || count($snapshot['events']) !== 5
        || ($snapshot['run']['stop_request']['requested_by'] ?? null) !== 'user:99') {
        throw new RuntimeException('Unexpected final cleanup stop result.');
    }

    $id = $queue();
    $runtime = new WorkerProbeRuntime();
    $runtime->failQuiesce = true;
    try {
        $run($runtime)->run($id, 10);
        throw new LogicException('Expected quiescence failure.');
    } catch (HolodeckWorkerException $exception) {
        if (!str_contains($exception->failures[0]->getMessage(), 'fixture quiesce failure')) {
            throw $exception;
        }
    }
    if ($owner->read($id)['run']['status'] !== 'infrastructure_error'
        || $owner->read($id)['run']['failure_codes'] !== ['quiesce']
        || in_array('cleanup', $runtime->calls, true)) {
        throw new RuntimeException('Unsafe quiescence failure outcome.');
    }

    $id = $queue();
    $runtime = new WorkerProbeRuntime();
    $runtime->onPoll = static function (): void { throw new RuntimeException('private fixture diagnostic'); };
    $runtime->onCleanup = static function (): void { throw new RuntimeException('private fixture cleanup'); };
    try {
        $run($runtime)->run($id, 10);
        throw new LogicException('Expected execution and cleanup failures.');
    } catch (HolodeckWorkerException $exception) {
        if (count($exception->failures) !== 2) {
            throw $exception;
        }
    }
    $snapshot = $owner->read($id);
    if ($snapshot['run']['status'] !== 'infrastructure_error'
        || $snapshot['run']['failure_codes'] !== ['step_poll', 'cleanup']
        || str_contains(json_encode($snapshot, JSON_THROW_ON_ERROR), 'private')
        || str_contains((string) $db->query("SELECT failure_codes FROM holodeck_runs WHERE id = " . $db->quote($id))->fetchColumn(), 'private')
        || $recorder->read($id) !== $snapshot) {
        throw new RuntimeException('Worker failure codes were not safely persisted.');
    }
    $timestamp = $db->prepare('UPDATE holodeck_runs SET created_at = ? WHERE id = ?');
    $timestamp->execute(['2200-01-01 00:00:00', $id]);
    $history = $owner->history(1);
    if ($history['runs'][0]['id'] !== $id || $history['runs'][0]['failure_codes'] !== ['step_poll', 'cleanup']) {
        throw new RuntimeException('Worker failure codes were absent from run history.');
    }
    $corrupt = $db->prepare('UPDATE holodeck_runs SET failure_codes = ? WHERE id = ?');
    foreach (['[]', '["private"]', '{"0":"clock"}', '["clock","clock"]', 'not json'] as $invalid) {
        $corrupt->execute([$invalid, $id]);
        try {
            $owner->read($id);
            throw new LogicException('Corrupt worker failure code was accepted.');
        } catch (RuntimeException $exception) {
            if (!str_contains($exception->getMessage(), 'Invalid recorded Holodeck worker failure codes')) {
                throw $exception;
            }
        }
        try {
            $owner->history(1);
            throw new LogicException('Corrupt worker failure code was accepted in history.');
        } catch (RuntimeException $exception) {
            if (!str_contains($exception->getMessage(), 'Invalid recorded Holodeck worker failure codes')) {
                throw $exception;
            }
        }
    }
    $corrupt->execute(['["step_poll","cleanup"]', $id]);
    $active = $queue();
    $owner->start($active);
    foreach ([
        static fn () => $recorder->recordStep($active, 'quote', 'passed'),
        static fn () => $recorder->finish($active, 'passed'),
        static fn () => $recorder->finish($active, 'failed'),
        static fn () => $recorder->finish($active, 'cancelled'),
        static fn () => $recorder->finish($active, 'infrastructure_error'),
        static fn () => $recorder->finishAfterCleanup($active),
        static fn () => $recorder->finishInfrastructureError($active, [HolodeckWorkerFailure::Timeout]),
    ] as $unclaimedWrite) {
        try {
            $unclaimedWrite();
            throw new LogicException('A restricted recorder wrote to an unclaimed run.');
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'The Holodeck recorder requires a worker claim.') {
                throw $exception;
            }
        }
    }
    foreach ([[], ['step_poll'], [HolodeckWorkerFailure::Cleanup, HolodeckWorkerFailure::Cleanup],
        [HolodeckWorkerFailure::Clock, HolodeckWorkerFailure::Wait, HolodeckWorkerFailure::Cleanup]] as $invalid) {
        try {
            $owner->finishInfrastructureError($active, $invalid);
            throw new LogicException('Invalid worker failure code was accepted.');
        } catch (InvalidArgumentException $exception) {
            if (!str_contains($exception->getMessage(), 'Invalid Holodeck worker failure codes')) {
                throw $exception;
            }
        }
    }
    if ($owner->read($active)['run']['status'] !== 'running') {
        throw new RuntimeException('Invalid worker codes changed the run.');
    }
    $owner->finish($active, 'failed');
    try {
        $owner->finishInfrastructureError($active, [HolodeckWorkerFailure::Clock]);
        throw new LogicException('Terminal run accepted worker failure codes.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'transition is no longer valid')) {
            throw $exception;
        }
    }
    $id = $queue();
    $owner->requestStop($id, 42);
    $runtime = new WorkerProbeRuntime();
    try {
        $run($runtime)->run($id, 10);
        throw new LogicException('Expected stopped claim to fail.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'transition is no longer valid')) {
            throw $exception;
        }
    }
    if ($owner->read($id)['run']['status'] !== 'queued' || $runtime->calls !== []) {
        throw new RuntimeException('A rejected claim touched the run environment.');
    }

    $environment = 'holodeck-test-discovery';
    $workerStore = new WorkerRunStore($recorder, $environment);
    if ($workerStore->nextQueued() !== null) {
        throw new RuntimeException('Empty queue discovery returned a run.');
    }
    try {
        new WorkerRunStore($recorder, '../shared');
        throw new LogicException('Invalid discovery environment was accepted.');
    } catch (InvalidArgumentException $exception) {
        if (!str_contains($exception->getMessage(), 'project identity')) {
            throw $exception;
        }
    }
    $discovered = [];
    $setTime = $db->prepare('UPDATE holodeck_runs SET created_at = ? WHERE id = ?');
    for ($i = 0; $i < 3; $i++) {
        $candidate = $owner->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], $environment, 42);
        $setTime->execute([$i === 2 ? '2001-01-01 00:00:00' : '2000-01-01 00:00:00', $candidate]);
        $discovered[] = $candidate;
    }
    $tied = array_slice($discovered, 0, 2);
    sort($tied, SORT_STRING);
    $other = $owner->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], 'holodeck-test-other', 42);
    $setTime->execute(['1999-01-01 00:00:00', $other]);
    $differentCase = $owner->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], $environment, 42);
    $setTime->execute(['1999-01-01 00:00:00', $differentCase]);
    $setEnvironment = $db->prepare('UPDATE holodeck_runs SET environment_id = ? WHERE id = ?');
    $setEnvironment->execute([strtoupper($environment), $differentCase]);
    if ($workerStore->nextQueued() !== $tied[0]
        || $owner->nextQueued($environment) !== $tied[0]) {
        throw new RuntimeException('Discovery did not select the oldest matching queued run.');
    }
    try {
        $workerStore->start($tied[0]);
        throw new LogicException('A worker claimed without reading.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'must read the run')) {
            throw $exception;
        }
    }
    $workerStore->read($tied[0]);
    $owner->requestStop($tied[0], 42);
    try {
        $workerStore->start($tied[0]);
        throw new LogicException('A stopped discovery candidate was claimed.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'transition is no longer valid')) {
            throw $exception;
        }
    }
    if ($workerStore->nextQueued() !== $tied[1]) {
        throw new RuntimeException('Discovery did not exclude a stopped candidate.');
    }
    $competitor = new WorkerRunStore($recorder, $environment);
    $workerStore->read($tied[1]);
    $competitor->read($tied[1]);
    $workerStore->start($tied[1]);
    try {
        $competitor->start($tied[1]);
        throw new LogicException('An already claimed candidate was claimed twice.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'transition is no longer valid')) {
            throw $exception;
        }
    }
    if ($workerStore->nextQueued() !== $discovered[2]) {
        throw new RuntimeException('Discovery did not exclude an already claimed candidate.');
    }
    foreach ([
        static fn () => $recorder->recordStep($tied[1], 'quote', 'passed'),
        static fn () => $recorder->recordStep($tied[1], 'quote', 'passed', str_repeat('f', 32)),
        static fn () => $recorder->finish($tied[1], 'failed'),
        static fn () => $recorder->finishAfterCleanup($tied[1], str_repeat('f', 32)),
        static fn () => $recorder->finishInfrastructureError($tied[1], [HolodeckWorkerFailure::Timeout]),
        static fn () => $recorder->stopRequested($tied[1], str_repeat('f', 32)),
        static fn () => $competitor->recordStep($tied[1], 'quote', 'passed'),
        static fn () => $competitor->finish($tied[1], 'failed'),
    ] as $invalidWrite) {
        try {
            $invalidWrite();
            throw new LogicException('A non-owner worker operation succeeded.');
        } catch (RuntimeException $exception) {
            if (!str_contains($exception->getMessage(), 'not running')
                && !str_contains($exception->getMessage(), 'no longer valid')
                && !str_contains($exception->getMessage(), 'requires a worker claim')
                && !str_contains($exception->getMessage(), 'does not own')) {
                throw $exception;
            }
        }
    }
    if ($owner->read($tied[1])['events'] !== [] || $owner->read($tied[1])['run']['status'] !== 'running') {
        throw new RuntimeException('A non-owner changed the claimed run.');
    }
    $workerStore->recordStep($tied[1], 'quote', 'passed');
    $workerStore->finish($tied[1], 'failed');
    $change = $db->prepare('UPDATE holodeck_runs SET parameters = ? WHERE id = ?');
    $workerStore->read($discovered[2]);
    $setEnvironment->execute(['holodeck-test-other', $discovered[2]]);
    try {
        $workerStore->start($discovered[2]);
        throw new LogicException('A changed environment was claimed.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'transition is no longer valid')) {
            throw $exception;
        }
    }
    if ($owner->read($discovered[2])['run']['status'] !== 'queued') {
        throw new RuntimeException('Environment mismatch changed the run.');
    }
    $setEnvironment->execute([$environment, $discovered[2]]);
    $snapshot = $recorder->readForWorker($discovered[2]);
    $expectedScenario = [
        'id' => $snapshot['run']['scenario_id'],
        'version' => $snapshot['run']['scenario_version'],
        'seed' => $snapshot['run']['seed'],
        'parameters' => $snapshot['scenario']['parameters'],
        'description' => $snapshot['scenario']['description'],
        'steps' => $snapshot['scenario']['steps'],
    ];
    $expectedScenario['description'] = 'Outdated scenario.';
    try {
        $recorder->startForEnvironment($discovered[2], $environment, $expectedScenario);
        throw new LogicException('An outdated scenario snapshot was accepted.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'scenario changed before')) {
            throw $exception;
        }
    }
    if ($owner->read($discovered[2])['run']['status'] !== 'queued') {
        throw new RuntimeException('An outdated scenario snapshot changed the run.');
    }
    $workerStore->read($discovered[2]);
    $change->execute(['{"invalid":"value"}', $discovered[2]]);
    try {
        $workerStore->start($discovered[2]);
        throw new LogicException('A changed scenario was claimed.');
    } catch (InvalidArgumentException $exception) {
        if (!str_contains($exception->getMessage(), 'seed or parameters')) {
            throw $exception;
        }
    }
    try {
        $workerStore->start($discovered[2]);
        throw new LogicException('A failed claim reused its snapshot.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'must read the run')) {
            throw $exception;
        }
    }
    $change->execute(['{"invalid":"value"}', $discovered[2]]);
    try {
        $workerStore->nextQueued();
        throw new LogicException('Discovery accepted an invalid recorded scenario.');
    } catch (InvalidArgumentException $exception) {
        if (!str_contains($exception->getMessage(), 'seed or parameters')) {
            throw $exception;
        }
    }
    $change->execute(['{}', $discovered[2]]);
    $owner->finish($discovered[2], 'cancelled');
    if ($workerStore->nextQueued() !== null) {
        throw new RuntimeException('Discovery included terminal or stopped runs.');
    }
    $db->beginTransaction();
    try {
        try {
            $owner->nextQueued($environment);
            throw new LogicException('Discovery accepted an active transaction.');
        } catch (RuntimeException $exception) {
            if (!str_contains($exception->getMessage(), 'autocommit and no active transaction')) {
                throw $exception;
            }
        }
    } finally {
        $db->rollBack();
    }
    $recorderDb->exec('USE information_schema');
    try {
        try {
            $workerStore->nextQueued();
            throw new LogicException('Discovery accepted the wrong database.');
        } catch (RuntimeException $exception) {
            if (!str_contains($exception->getMessage(), 'Unexpected Holodeck results database or account')) {
                throw $exception;
            }
        }
    } finally {
        $recorderDb->exec('USE holodeck_results');
    }
    $staleId = $owner->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], $environment, 42);
    $staleWorker = new WorkerRunStore($recorder, $environment);
    $staleWorker->read($staleId);
    $staleWorker->start($staleId);
    $replaceClaim = $db->prepare('UPDATE holodeck_runs SET worker_claim = ? WHERE id = ?');
    $replaceClaim->execute([str_repeat('f', 32), $staleId]);
    foreach ([
        static fn () => $staleWorker->stopRequested($staleId),
        static fn () => $staleWorker->recordStep($staleId, 'quote', 'passed'),
        static fn () => $staleWorker->finish($staleId, 'failed'),
        static fn () => $staleWorker->finishAfterCleanup($staleId),
        static fn () => $staleWorker->finishInfrastructureError($staleId, [HolodeckWorkerFailure::Timeout]),
    ] as $staleOperation) {
        try {
            $staleOperation();
            throw new LogicException('A stale worker operation succeeded.');
        } catch (RuntimeException $exception) {
            if (!str_contains($exception->getMessage(), 'not running')
                && !str_contains($exception->getMessage(), 'no longer valid')) {
                throw $exception;
            }
        }
    }
    if ($owner->read($staleId)['run']['status'] !== 'running' || $owner->read($staleId)['events'] !== []) {
        throw new RuntimeException('Stale worker changed its run.');
    }
    $cycleEnvironment = 'holodeck-test-cycle';
    $cycleStore = new WorkerRunStore($recorder, $cycleEnvironment);
    $cycle = static fn (WorkerProbeRuntime $runtime): WorkerCycle => new WorkerCycle(
        $cycleStore, $runtime, static fn (): float => hrtime(true) / 1e9,
        static function (): void { usleep(10000); }, 10
    );
    $runtime = new WorkerProbeRuntime();
    if ($cycle($runtime)->runOnce() !== null || $runtime->calls !== []) {
        throw new RuntimeException('Empty worker cycle touched the runtime.');
    }
    $stopped = $owner->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], $cycleEnvironment, 42);
    $owner->requestStop($stopped, 42);
    $id = $owner->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], $cycleEnvironment, 42);
    $runtime = new WorkerProbeRuntime();
    $result = $cycle($runtime)->runOnce();
    $snapshot = $owner->read($id);
    if ($result !== ['id' => $id, 'status' => 'passed']
        || $snapshot['run']['status'] !== 'passed'
        || array_column($snapshot['events'], 'step_id') !== ['quote', 'confirm', 'accept', 'ready', 'handoff']
        || array_slice($runtime->calls, -2) !== ['quiesce', 'cleanup']
        || $owner->read($stopped)['run']['status'] !== 'queued') {
        throw new RuntimeException('Worker cycle did not persist the expected fake pass.');
    }
    $id = $owner->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], $cycleEnvironment, 42);
    $runtime = new WorkerProbeRuntime();
    $runtime->state = HolodeckStepState::Failed;
    $result = $cycle($runtime)->runOnce();
    $snapshot = $owner->read($id);
    if ($result !== ['id' => $id, 'status' => 'failed'] || $snapshot['run']['status'] !== 'failed'
        || array_column($snapshot['events'], 'status') !== ['failed']
        || array_column($snapshot['events'], 'step_id') !== ['quote']
        || array_slice($runtime->calls, -2) !== ['quiesce', 'cleanup']) {
        throw new RuntimeException('Worker cycle did not persist the expected fake failure.');
    }
    $id = $owner->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], $cycleEnvironment, 42);
    $runtime = new WorkerProbeRuntime();
    $runtime->onPoll = static function () use ($owner, $id): void { $owner->requestStop($id, 42); };
    $result = $cycle($runtime)->runOnce();
    if ($result !== ['id' => $id, 'status' => 'cancelled']
        || $owner->read($id)['events'] !== [] || $owner->read($id)['run']['status'] !== 'cancelled'
        || array_slice($runtime->calls, -2) !== ['quiesce', 'cleanup']) {
        throw new RuntimeException('Worker cycle did not persist the expected fake cancellation.');
    }
    $id = $owner->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], $cycleEnvironment, 42);
    $runtime = new WorkerProbeRuntime();
    $runtime->onPoll = static function (): void { throw new RuntimeException('fixture poll failure'); };
    $attempt = $cycle($runtime);
    try {
        $attempt->runOnce();
        throw new LogicException('A worker cycle hid an execution failure.');
    } catch (HolodeckWorkerException $exception) {
        if ($exception->failures[0]->getMessage() !== 'fixture poll failure') {
            throw $exception;
        }
    }
    $snapshot = $owner->read($id);
    if ($snapshot['run']['status'] !== 'infrastructure_error' || $snapshot['events'] !== []
        || array_slice($runtime->calls, -2) !== ['quiesce', 'cleanup']) {
        throw new RuntimeException('Worker cycle did not persist the expected infrastructure failure.');
    }
    try {
        $attempt->runOnce();
        throw new LogicException('A failed worker cycle was retried.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'already been attempted')) {
            throw $exception;
        }
    }
    $recoveryEnvironment = 'holodeck-test-recovery';
    $recoveryQueue = static fn (): string => $owner->queue(
        'walk-in-cash', '1', 'walk-in-cash-v1', [], $recoveryEnvironment, 42
    );
    $stoppedQueued = $recoveryQueue();
    $owner->requestStop($stoppedQueued, 42);
    $unstarted = $recoveryQueue();
    $running = $recoveryQueue();
    $recoveryWorker = new WorkerRunStore($recorder, $recoveryEnvironment);
    $recoveryWorker->read($running);
    $recoveryWorker->start($running);
    $owner->requestStop($running, 99);
    $failed = $recoveryQueue();
    $failedWorker = new WorkerRunStore($recorder, $recoveryEnvironment);
    $failedWorker->read($failed);
    $failedWorker->start($failed);
    $failedWorker->finishInfrastructureError($failed, [HolodeckWorkerFailure::Cleanup]);
    $otherEnvironment = $queue();
    $owner->start($otherEnvironment);
    $setTime->execute(['2000-01-01 00:00:00', $stoppedQueued]);
    $setTime->execute(['2000-01-01 00:00:01', $running]);
    $setTime->execute(['2000-01-01 00:00:02', $failed]);
    $first = $owner->recoveryCandidates($recoveryEnvironment, 2);
    $second = $recorder->recoveryCandidates($recoveryEnvironment, 2, $first['next_cursor']);
    if (array_column($first['runs'], 'id') !== [$stoppedQueued, $running]
        || array_column($second['runs'], 'id') !== [$failed] || $second['next_cursor'] !== null
        || ($first['runs'][0]['stop_request']['requested_by'] ?? null) !== 'user:42'
        || ($first['runs'][1]['stop_request']['requested_by'] ?? null) !== 'user:99'
        || array_key_exists('worker_claim', $first['runs'][1])) {
        throw new RuntimeException('Unexpected recovery candidate page.');
    }
    foreach ([
        static fn () => $owner->recoveryCandidates($recoveryEnvironment, 0),
        static fn () => $owner->recoveryCandidates($recoveryEnvironment, 51),
        static fn () => $owner->recoveryCandidates($recoveryEnvironment, 1, ['id' => 'bad', 'created_at' => 'bad']),
        static fn () => $owner->recoveryCandidates('../shared'),
    ] as $invalidRecoveryQuery) {
        try {
            $invalidRecoveryQuery();
            throw new LogicException('Invalid recovery query was accepted.');
        } catch (InvalidArgumentException $exception) {
        }
    }
    foreach ([
        static fn () => $owner->cancelStoppedQueued($unstarted),
        static fn () => $owner->cancelStoppedQueued($running),
        static fn () => $owner->cancelStoppedQueued($failed),
        static fn () => $owner->cancelStoppedQueued(str_repeat('f', 32)),
        static fn () => $recorder->cancelStoppedQueued($stoppedQueued),
    ] as $invalidResolution) {
        try {
            $invalidResolution();
            throw new LogicException('Invalid queued-stop resolution was accepted.');
        } catch (RuntimeException $exception) {
            if (!str_contains($exception->getMessage(), 'cannot be resolved')
                && !str_contains($exception->getMessage(), 'recorder cannot resolve')) {
                throw $exception;
            }
        }
    }
    $corrupt = $recoveryQueue();
    $owner->requestStop($corrupt, 42);
    $setClaim = $db->prepare('UPDATE holodeck_runs SET worker_claim = ? WHERE id = ?');
    $setClaim->execute([str_repeat('a', 32), $corrupt]);
    try {
        $owner->cancelStoppedQueued($corrupt);
        throw new LogicException('A queued run with a claim marker was resolved.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'cannot be resolved')) {
            throw $exception;
        }
    }
    $setClaim->execute([null, $corrupt]);
    $insertEvent = $db->prepare(
        "INSERT INTO holodeck_events (id, run_id, sequence_number, occurred_at, step_id, event_type, status, message)
         VALUES (?, ?, 1, UTC_TIMESTAMP(), 'quote', 'step', 'passed', 'Step passed.')"
    );
    $insertEvent->execute([bin2hex(random_bytes(16)), $corrupt]);
    try {
        $owner->cancelStoppedQueued($corrupt);
        throw new LogicException('A queued run with an event was resolved.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'cannot be resolved')) {
            throw $exception;
        }
    }
    if ($owner->read($corrupt)['run']['status'] !== 'queued') {
        throw new RuntimeException('Rejected queued-stop resolution changed the run.');
    }
    $pendingClaim = new WorkerRunStore($recorder, $recoveryEnvironment);
    $pendingClaim->read($stoppedQueued);
    $owner->cancelStoppedQueued($stoppedQueued);
    try {
        $pendingClaim->start($stoppedQueued);
        throw new LogicException('A resolved queued stop was claimed.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'transition is no longer valid')) {
            throw $exception;
        }
    }
    $resolved = $owner->read($stoppedQueued);
    if ($resolved['run']['status'] !== 'cancelled' || $resolved['run']['started_at'] !== null
        || $resolved['run']['finished_at'] === null || $resolved['events'] !== []
        || ($resolved['run']['stop_request']['requested_by'] ?? null) !== 'user:42') {
        throw new RuntimeException('Queued stop resolution did not preserve the request.');
    }
    try {
        $owner->cancelStoppedQueued($stoppedQueued);
        throw new LogicException('A terminal queued stop was resolved twice.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'cannot be resolved')) {
            throw $exception;
        }
    }
    $crashed = $recoveryQueue();
    $process = proc_open(
        [PHP_BINARY, '/probe/tests/fixtures/holodeck-event-worker.php', $crashed, 'claim-and-wait',
            'restricted', $recoveryEnvironment],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not launch crash fixture.');
    }
    fclose($pipes[0]);
    try {
        stream_set_timeout($pipes[1], 10);
        if (fgets($pipes[1]) !== "ready\n" || fgets($pipes[1]) !== "claimed\n") {
            throw new RuntimeException('Crash fixture did not claim the run.');
        }
        if (!proc_terminate($process)) {
            throw new RuntimeException('Could not terminate crash fixture.');
        }
    } finally {
        $state = proc_get_status($process);
        if ($state['running']) {
            proc_terminate($process);
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
    }
    $owner->requestStop($crashed, 42);
    try {
        $owner->cancelStoppedQueued($crashed);
        throw new LogicException('A crashed claimed run was resolved as never started.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'cannot be resolved')) {
            throw $exception;
        }
    }
    $snapshot = $owner->read($crashed);
    $candidates = $owner->recoveryCandidates($recoveryEnvironment, 50);
    if ($snapshot['run']['status'] !== 'running' || $snapshot['events'] !== []
        || array_column($owner->resourceIntents($crashed), 'resource_name') !== ['holodeck-' . $crashed . '-application']
        || array_column($owner->containerReceipts($crashed), 'container_id') !== [str_repeat('c', 64)]
        || !in_array($crashed, array_column($candidates['runs'], 'id'), true)) {
        throw new RuntimeException('The terminated worker claim was not retained for recovery.');
    }
    $intentId = $recoveryQueue();
    $intentWorker = new WorkerRunStore($recorder, $recoveryEnvironment);
    $intentWorker->read($intentId);
    $intentWorker->start($intentId);
    try {
        $intentWorker->recordContainerReceipt($intentId, 'application', str_repeat('a', 64));
        throw new LogicException('A receipt without an intent was accepted.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'requires a matching resource intent')) {
            throw $exception;
        }
    }
    foreach (['application', 'database', 'database-data'] as $slot) {
        if ($intentWorker->reserveResourceIntent($intentId, $slot) !== 'holodeck-' . $intentId . '-' . $slot) {
            throw new RuntimeException('Unexpected resource intent name.');
        }
    }
    if (array_column($owner->resourceIntents($intentId), 'slot') !== ['application', 'database', 'database-data']) {
        throw new RuntimeException('Resource intents were not recorded.');
    }
    foreach ([
        static fn () => $intentWorker->recordContainerReceipt($intentId, 'database-data', str_repeat('a', 64)),
        static fn () => $intentWorker->recordContainerReceipt($intentId, 'application', 'invalid'),
    ] as $invalidReceipt) {
        try {
            $invalidReceipt();
            throw new LogicException('An invalid container receipt was accepted.');
        } catch (InvalidArgumentException $exception) {
            if (!str_contains($exception->getMessage(), 'container receipt')) {
                throw $exception;
            }
        }
    }
    $intentWorker->recordContainerReceipt($intentId, 'application', str_repeat('a', 64));
    foreach ([
        static fn () => $intentWorker->recordContainerReceipt($intentId, 'application', str_repeat('a', 64)),
        static fn () => $intentWorker->recordContainerReceipt($intentId, 'application', str_repeat('b', 64)),
        static fn () => $recorder->recordContainerReceipt($intentId, 'database', str_repeat('b', 64), str_repeat('f', 32)),
    ] as $invalidReceipt) {
        try {
            $invalidReceipt();
            throw new LogicException('An unsafe container receipt was accepted.');
        } catch (RuntimeException $exception) {
            if (!str_contains($exception->getMessage(), 'already exists')
                && !str_contains($exception->getMessage(), 'claim is no longer valid')) {
                throw $exception;
            }
        }
    }
    foreach ([
        static fn () => $intentWorker->reserveResourceIntent($intentId, 'application'),
        static fn () => $recorder->reserveResourceIntent($intentId, 'application', str_repeat('f', 32)),
        static fn () => $intentWorker->finishAfterCleanup($intentId),
        static fn () => $intentWorker->finish($intentId, 'failed'),
        static fn () => $intentWorker->finish($intentId, 'cancelled'),
    ] as $invalidIntentAction) {
        try {
            $invalidIntentAction();
            throw new LogicException('An unsafe resource intent operation succeeded.');
        } catch (RuntimeException $exception) {
            if (!str_contains($exception->getMessage(), 'already exists')
                && !str_contains($exception->getMessage(), 'claim is no longer valid')
                && !str_contains($exception->getMessage(), 'cleanup cannot yet be verified')
                && !str_contains($exception->getMessage(), 'transition is no longer valid')) {
                throw $exception;
            }
        }
    }
    try {
        $intentWorker->reserveResourceIntent($intentId, '../shared');
        throw new LogicException('An unsupported resource slot was accepted.');
    } catch (InvalidArgumentException $exception) {
        if (!str_contains($exception->getMessage(), 'resource slot')) {
            throw $exception;
        }
    }
    $owner->requestStop($intentId, 42);
    $intentWorker->recordContainerReceipt($intentId, 'database', str_repeat('b', 64));
    if (array_column($owner->containerReceipts($intentId), 'container_id') !== [str_repeat('a', 64), str_repeat('b', 64)]) {
        throw new RuntimeException('Container receipts were not retained after stop.');
    }
    try {
        $intentWorker->reserveResourceIntent($intentId, 'database');
        throw new LogicException('A resource intent was accepted after stop.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'rejected after stop')) {
            throw $exception;
        }
    }
    $intentWorker->finishInfrastructureError($intentId, [HolodeckWorkerFailure::Cleanup]);
    if ($owner->read($intentId)['run']['status'] !== 'infrastructure_error'
        || count($owner->resourceIntents($intentId)) !== 3 || count($owner->containerReceipts($intentId)) !== 2) {
        throw new RuntimeException('Infrastructure error did not preserve resource intents.');
    }
    try {
        $recorder->recordContainerReceipt($intentId, 'database', str_repeat('b', 64), str_repeat('f', 32));
        throw new LogicException('A terminal run accepted a container receipt.');
    } catch (RuntimeException $exception) {
        if (!str_contains($exception->getMessage(), 'claim is no longer valid')) {
            throw $exception;
        }
    }
    echo "worker lifecycle verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
