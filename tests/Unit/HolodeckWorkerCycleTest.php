<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/WorkerCycle.php';

final class HolodeckWorkerCycleTest extends TestCase
{
    private function cycle(CycleTestStore $store, CycleTestRuntime $runtime, int $timeout = 5): WorkerCycle
    {
        return new WorkerCycle($store, $runtime, static fn (): float => 0.0, static function (): void {}, $timeout);
    }

    public function testEmptyQueueDoesNotTouchRuntimeAndCannotBeReused(): void
    {
        $store = new CycleTestStore();
        $runtime = new CycleTestRuntime();
        $cycle = $this->cycle($store, $runtime);
        self::assertNull($cycle->runOnce());
        self::assertSame(['discover'], $store->calls);
        self::assertSame([], $runtime->calls);
        $this->expectExceptionMessage('already been attempted');
        $cycle->runOnce();
    }

    public function testCandidateOutcomesAndStop(): void
    {
        foreach ([
            [HolodeckStepState::Passed, false, 'passed', [['quote', 'passed']]],
            [HolodeckStepState::Failed, false, 'failed', [['quote', 'failed']]],
            [HolodeckStepState::Passed, true, 'cancelled', []],
        ] as [$state, $stop, $expected, $events]) {
            $store = new CycleTestStore();
            $store->candidate = 'candidate';
            $store->stop = $stop;
            $runtime = new CycleTestRuntime();
            $runtime->state = $state;
            $cycle = $this->cycle($store, $runtime);
            self::assertSame(['id' => 'candidate', 'status' => $expected], $cycle->runOnce());
            self::assertSame($events, $store->events);
            self::assertSame(['quiesce', 'cleanup'], array_slice($runtime->calls, -2));
            self::assertSame($expected, $store->status);
            try {
                $cycle->runOnce();
                self::fail('A cycle was reused.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('already been attempted', $exception->getMessage());
            }
        }
    }

    public function testDiscoveryAndClaimErrorsDoNotTouchRuntimeOrRetry(): void
    {
        foreach (['discover', 'start'] as $failure) {
            $store = new CycleTestStore();
            $store->candidate = 'candidate';
            $store->failure = $failure;
            $runtime = new CycleTestRuntime();
            $cycle = $this->cycle($store, $runtime);
            try {
                $cycle->runOnce();
                self::fail('Expected discovery or claim failure.');
            } catch (RuntimeException $exception) {
                self::assertSame($failure . ' failure', $exception->getMessage());
            }
            self::assertSame([], $runtime->calls);
            self::assertSame('queued', $store->status);
            try {
                $cycle->runOnce();
                self::fail('A failed cycle was retried.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('already been attempted', $exception->getMessage());
            }
        }
    }

    public function testExecutionFailureIsSurfacedAfterCleanupAndCannotRetry(): void
    {
        $store = new CycleTestStore();
        $store->candidate = 'candidate';
        $runtime = new CycleTestRuntime();
        $runtime->failPoll = true;
        $cycle = $this->cycle($store, $runtime);
        try {
            $cycle->runOnce();
            self::fail('Expected execution failure.');
        } catch (HolodeckWorkerException $exception) {
            self::assertSame('poll failure', $exception->failures[0]->getMessage());
        }
        self::assertSame('infrastructure_error', $store->status);
        self::assertSame([HolodeckWorkerFailure::StepPoll], $store->failureCodes);
        self::assertSame(['begin:quote', 'poll', 'quiesce', 'cleanup'], $runtime->calls);
        $this->expectExceptionMessage('already been attempted');
        $cycle->runOnce();
    }

    public function testUncertainClaimResponseDoesNotRetryOrTouchRuntime(): void
    {
        $store = new CycleTestStore();
        $store->candidate = 'candidate';
        $store->failure = 'lost-claim-response';
        $runtime = new CycleTestRuntime();
        $cycle = $this->cycle($store, $runtime);
        try {
            $cycle->runOnce();
            self::fail('Expected uncertain claim response.');
        } catch (RuntimeException $exception) {
            self::assertSame('claim response lost', $exception->getMessage());
        }
        self::assertSame('running', $store->status);
        self::assertSame([], $runtime->calls);
        try {
            $cycle->runOnce();
            self::fail('An uncertain claim was retried.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('already been attempted', $exception->getMessage());
        }
        self::assertSame(['discover', 'read:candidate', 'start:candidate'], $store->calls);
    }

    public function testInvalidTimeoutIsRejectedBeforeDiscovery(): void
    {
        foreach ([0, 121] as $timeout) {
            $store = new CycleTestStore();
            $runtime = new CycleTestRuntime();
            try {
                $this->cycle($store, $runtime, $timeout);
                self::fail('Invalid timeout was accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('timeout', $exception->getMessage());
            }
            self::assertSame([], $store->calls);
            self::assertSame([], $runtime->calls);
        }
    }
}

final class CycleTestStore implements HolodeckWorkerQueue
{
    public ?string $candidate = null;
    public ?string $failure = null;
    public bool $stop = false;
    public string $status = 'queued';
    public array $calls = [];
    public array $events = [];
    public array $failureCodes = [];

    public function nextQueued(): ?string
    {
        $this->calls[] = 'discover';
        if ($this->failure === 'discover') { throw new RuntimeException('discover failure'); }
        return $this->candidate;
    }
    public function read(string $id): array
    {
        $this->calls[] = 'read:' . $id;
        return ['scenario' => ['steps' => [['id' => 'quote']]]];
    }
    public function start(string $id): void
    {
        $this->calls[] = 'start:' . $id;
        if ($this->failure === 'start') { throw new RuntimeException('start failure'); }
        $this->status = 'running';
        if ($this->failure === 'lost-claim-response') { throw new RuntimeException('claim response lost'); }
    }
    public function stopRequested(string $id): bool { return $this->stop; }
    public function recordStep(string $id, string $stepId, string $status): int
    {
        $this->events[] = [$stepId, $status];
        return count($this->events);
    }
    public function finish(string $id, string $status): void { $this->status = $status; }
    public function finishAfterCleanup(string $id): string { return $this->status = 'passed'; }
    public function finishInfrastructureError(string $id, array $failures): void
    {
        $this->status = 'infrastructure_error';
        $this->failureCodes = $failures;
    }
}

final class CycleTestRuntime implements HolodeckWorkerRuntime
{
    public array $calls = [];
    public HolodeckStepState $state = HolodeckStepState::Passed;
    public bool $failPoll = false;
    public function beginStep(string $stepId): void { $this->calls[] = 'begin:' . $stepId; }
    public function pollStep(): HolodeckStepState
    {
        $this->calls[] = 'poll';
        if ($this->failPoll) { throw new RuntimeException('poll failure'); }
        return $this->state;
    }
    public function quiesce(): void { $this->calls[] = 'quiesce'; }
    public function cleanup(): void { $this->calls[] = 'cleanup'; }
}
