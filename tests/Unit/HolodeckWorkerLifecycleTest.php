<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/WorkerLifecycle.php';

final class HolodeckWorkerLifecycleTest extends TestCase
{
    private TestWorkerStore $store;
    private TestWorkerRuntime $runtime;
    private float $time;
    private WorkerLifecycle $worker;

    protected function setUp(): void
    {
        $this->store = new TestWorkerStore();
        $this->runtime = new TestWorkerRuntime();
        $this->time = 0;
        $this->worker = new WorkerLifecycle(
            $this->store,
            $this->runtime,
            fn (): float => $this->time,
            function (): void {
                $this->time += 0.1;
            }
        );
    }

    public function testPassRequiresEveryStepAndCleanupBeforeFinishing(): void
    {
        $this->runtime->states = [HolodeckStepState::Running, HolodeckStepState::Passed, HolodeckStepState::Passed];
        $this->store->onFinish = function (): void {
            self::assertSame(['begin:quote', 'poll', 'poll', 'begin:confirm', 'poll', 'quiesce', 'cleanup'], $this->runtime->calls);
        };
        self::assertSame('passed', $this->worker->run('run', 2));
        self::assertSame([['quote', 'passed'], ['confirm', 'passed']], $this->store->events);
        self::assertSame('passed', $this->store->status);
    }

    public function testScenarioFailureStillQuiescesAndCleansUp(): void
    {
        $this->runtime->states = [HolodeckStepState::Failed];
        self::assertSame('failed', $this->worker->run('run', 2));
        self::assertSame([['quote', 'failed']], $this->store->events);
        self::assertSame(['begin:quote', 'poll', 'quiesce', 'cleanup'], $this->runtime->calls);
    }

    public function testStopBeforeAndDuringStepDoesNotRecordSuccess(): void
    {
        foreach (['before', 'during', 'poll'] as $point) {
            $this->setUp();
            if ($point === 'before') {
                $this->store->onStart = function (): void { $this->store->stop = true; };
            } elseif ($point === 'during') {
                $this->runtime->onBegin = function (): void { $this->store->stop = true; };
            } else {
                $this->runtime->onPoll = function (): void { $this->store->stop = true; };
            }
            self::assertSame('cancelled', $this->worker->run('run', 2));
            self::assertSame([], $this->store->events);
            self::assertSame(['quiesce', 'cleanup'], array_slice($this->runtime->calls, -2));
        }
    }

    public function testStopDuringCleanupWinsOverPass(): void
    {
        $this->runtime->states = [HolodeckStepState::Passed, HolodeckStepState::Passed];
        $this->runtime->onCleanup = function (): void { $this->store->stop = true; };
        self::assertSame('cancelled', $this->worker->run('run', 2));
        self::assertSame('cancelled', $this->store->status);
        self::assertCount(2, $this->store->events);
    }

    public function testTimeoutAndSlowPollAreInfrastructureErrors(): void
    {
        foreach (['running', 'slow-pass'] as $mode) {
            $this->setUp();
            if ($mode === 'slow-pass') {
                $this->runtime->states = [HolodeckStepState::Passed];
                $this->runtime->onPoll = function (): void { $this->time = 2; };
            }
            try {
                $this->worker->run('run', 1);
                self::fail('Timeout must be reported.');
            } catch (HolodeckWorkerException $exception) {
                self::assertStringContainsString('timed out', $exception->failures[0]->getMessage());
            }
            self::assertSame('infrastructure_error', $this->store->status);
            self::assertSame([HolodeckWorkerFailure::Timeout], $this->store->failureCodes);
            self::assertSame([], $this->store->events);
            self::assertSame(['quiesce', 'cleanup'], array_slice($this->runtime->calls, -2));
        }
    }

    public function testSlowFinalEventWriteCannotProducePassedResult(): void
    {
        $this->store->steps = [['id' => 'quote']];
        $this->runtime->states = [HolodeckStepState::Passed];
        $this->store->onRecord = function (): void { $this->time = 2; };
        try {
            $this->worker->run('run', 1);
            self::fail('Timeout after recording a step must be reported.');
        } catch (HolodeckWorkerException $exception) {
            self::assertStringContainsString('timed out', $exception->failures[0]->getMessage());
        }
        self::assertSame([['quote', 'passed']], $this->store->events);
        self::assertSame('infrastructure_error', $this->store->status);
        self::assertSame([HolodeckWorkerFailure::Timeout], $this->store->failureCodes);
        self::assertSame(['quiesce', 'cleanup'], array_slice($this->runtime->calls, -2));
    }

    public function testCleanupAndStopFailuresCannotReportCancellationOrPass(): void
    {
        foreach (['quiesce', 'cleanup'] as $phase) {
            $this->setUp();
            $this->runtime->states = [HolodeckStepState::Passed, HolodeckStepState::Passed];
            $this->runtime->failure = $phase;
            try {
                $this->worker->run('run', 2);
                self::fail('Cleanup failure must be reported.');
            } catch (HolodeckWorkerException $exception) {
                self::assertStringContainsString($phase, $exception->failures[0]->getMessage());
            }
            self::assertSame('infrastructure_error', $this->store->status);
            self::assertSame(
                [$phase === 'quiesce' ? HolodeckWorkerFailure::Quiesce : HolodeckWorkerFailure::Cleanup],
                $this->store->failureCodes
            );
            self::assertSame($phase === 'cleanup', in_array('cleanup', $this->runtime->calls, true));
        }
    }

    public function testExecutionAndCleanupErrorsAreBothPreserved(): void
    {
        $this->runtime->onPoll = static function (): void { throw new RuntimeException('poll failure'); };
        $this->runtime->failure = 'cleanup';
        $this->store->onFinish = static function (): void { throw new RuntimeException('finish failure'); };
        try {
            $this->worker->run('run', 2);
            self::fail('Failures must be reported.');
        } catch (HolodeckWorkerException $exception) {
            self::assertSame(['poll failure', 'cleanup failure', 'finish failure'],
                array_map(static fn (Throwable $failure): string => $failure->getMessage(), $exception->failures));
        }
        self::assertSame('running', $this->store->status);
    }

    public function testRuntimeAndStoreFailuresStillQuiesceAndCleanUp(): void
    {
        foreach (['begin', 'stop', 'record'] as $point) {
            $this->setUp();
            $error = static function () use ($point): void { throw new RuntimeException($point . ' failure'); };
            if ($point === 'begin') {
                $this->runtime->onBegin = $error;
            } elseif ($point === 'stop') {
                $this->store->onStop = $error;
            } else {
                $this->runtime->states = [HolodeckStepState::Passed];
                $this->store->onRecord = $error;
            }
            try {
                $this->worker->run('run', 2);
                self::fail('Infrastructure failure must be reported.');
            } catch (HolodeckWorkerException $exception) {
                self::assertSame($point . ' failure', $exception->failures[0]->getMessage());
            }
            self::assertSame('infrastructure_error', $this->store->status);
            self::assertSame([match ($point) {
                'begin' => HolodeckWorkerFailure::StepStart,
                'stop' => HolodeckWorkerFailure::StopCheck,
                'record' => HolodeckWorkerFailure::StepRecord,
            }], $this->store->failureCodes);
            self::assertSame(['quiesce', 'cleanup'], array_slice($this->runtime->calls, -2));
            self::assertSame([], $this->store->events);
        }
    }

    public function testFailedClaimNeverTouchesRuntimeOrFinishesRun(): void
    {
        $this->store->onStart = static function (): void { throw new RuntimeException('claim failed'); };
        try {
            $this->worker->run('run', 2);
            self::fail('Claim must fail.');
        } catch (RuntimeException $exception) {
            self::assertSame('claim failed', $exception->getMessage());
        }
        self::assertSame([], $this->runtime->calls);
        self::assertSame('queued', $this->store->status);
    }

    public function testMultiplePhasesAreReportedWithoutExceptionMessagesInCodes(): void
    {
        $this->runtime->onPoll = static function (): void { throw new RuntimeException('private token'); };
        $this->runtime->failure = 'cleanup';
        try {
            $this->worker->run('run', 2);
            self::fail('Infrastructure failure must be reported.');
        } catch (HolodeckWorkerException $exception) {
            self::assertCount(2, $exception->failures);
        }
        self::assertSame([HolodeckWorkerFailure::StepPoll, HolodeckWorkerFailure::Cleanup], $this->store->failureCodes);
        self::assertSame('infrastructure_error', $this->store->status);
    }

    public function testWaitAndClockErrorsAreClassified(): void
    {
        foreach (['wait', 'clock'] as $point) {
            $this->setUp();
            $failure = static function (): void { throw new RuntimeException('private'); };
            $now = $point === 'clock' ? $failure : fn (): float => $this->time;
            $wait = $point === 'wait' ? $failure : static function (): void {};
            $worker = new WorkerLifecycle($this->store, $this->runtime, $now, $wait);
            try {
                $worker->run('run', 2);
                self::fail('Infrastructure failure must be reported.');
            } catch (HolodeckWorkerException $exception) {
                self::assertCount(1, $exception->failures);
            }
            self::assertSame([$point === 'wait' ? HolodeckWorkerFailure::Wait : HolodeckWorkerFailure::Clock], $this->store->failureCodes);
        }
    }

    public function testLateStopIsResolvedByAtomicFinalization(): void
    {
        $this->runtime->states = [HolodeckStepState::Passed, HolodeckStepState::Passed];
        $this->store->onFinish = function (): void { $this->store->stop = true; };
        self::assertSame('cancelled', $this->worker->run('run', 2));
        self::assertSame('cancelled', $this->store->status);
        self::assertSame(['quiesce', 'cleanup'], array_slice($this->runtime->calls, -2));
    }

    public function testFinalizationFailureDoesNotBecomeFalseSuccess(): void
    {
        $this->runtime->states = [HolodeckStepState::Passed, HolodeckStepState::Passed];
        $this->store->onFinish = static function (): void { throw new RuntimeException('finalization failed'); };
        try {
            $this->worker->run('run', 2);
            self::fail('Finish rejection must be reported.');
        } catch (HolodeckWorkerException $exception) {
            self::assertSame('finalization failed', $exception->failures[0]->getMessage());
        }
        self::assertSame('running', $this->store->status);
        self::assertSame(['quiesce', 'cleanup'], array_slice($this->runtime->calls, -2));
    }

    public function testInvalidInputsAreRejectedBeforeClaim(): void
    {
        foreach ([0, 121] as $timeout) {
            try {
                $this->worker->run('run', $timeout);
                self::fail('Invalid timeout must fail.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('timeout', $exception->getMessage());
            }
        }
        foreach ([[], [['id' => 'quote'], ['id' => 'quote']], [['id' => '']]] as $steps) {
            $this->store->steps = $steps;
            try {
                $this->worker->run('run', 2);
                self::fail('Invalid steps must fail.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('scenario steps', $exception->getMessage());
            }
        }
        self::assertSame('queued', $this->store->status);
        self::assertSame([], $this->runtime->calls);
    }
}

final class TestWorkerStore implements HolodeckWorkerStore
{
    public array $steps = [['id' => 'quote'], ['id' => 'confirm']];
    public array $events = [];
    public string $status = 'queued';
    public bool $stop = false;
    public array $failureCodes = [];
    public ?Closure $onStart = null;
    public ?Closure $onFinish = null;
    public ?Closure $onStop = null;
    public ?Closure $onRecord = null;

    public function read(string $id): array { return ['scenario' => ['steps' => $this->steps]]; }
    public function start(string $id): void
    {
        if ($this->onStart !== null) {
            ($this->onStart)();
        }
        $this->status = 'running';
    }
    public function stopRequested(string $id): bool
    {
        if ($this->onStop !== null) { ($this->onStop)(); }
        return $this->stop;
    }
    public function recordStep(string $id, string $stepId, string $status): int
    {
        if ($this->onRecord !== null) { ($this->onRecord)(); }
        $this->events[] = [$stepId, $status];
        return count($this->events);
    }
    public function finish(string $id, string $status): void
    {
        if ($this->onFinish !== null) {
            ($this->onFinish)();
        }
        $this->status = $status;
    }
    public function finishAfterCleanup(string $id): string
    {
        if ($this->onFinish !== null) {
            ($this->onFinish)();
        }
        return $this->status = $this->stop ? 'cancelled' : 'passed';
    }
    public function finishInfrastructureError(string $id, array $failures): void
    {
        if ($this->onFinish !== null) {
            ($this->onFinish)();
        }
        $this->failureCodes = $failures;
        $this->status = 'infrastructure_error';
    }
}

final class TestWorkerRuntime implements HolodeckWorkerRuntime
{
    public array $calls = [];
    public array $states = [];
    public ?Closure $onBegin = null;
    public ?Closure $onPoll = null;
    public ?Closure $onCleanup = null;
    public ?string $failure = null;

    public function beginStep(string $stepId): void
    {
        $this->calls[] = 'begin:' . $stepId;
        if ($this->onBegin !== null) { ($this->onBegin)(); }
    }
    public function pollStep(): HolodeckStepState
    {
        $this->calls[] = 'poll';
        if ($this->onPoll !== null) { ($this->onPoll)(); }
        return array_shift($this->states) ?? HolodeckStepState::Running;
    }
    public function quiesce(): void
    {
        $this->calls[] = 'quiesce';
        if ($this->failure === 'quiesce') { throw new RuntimeException('quiesce failure'); }
    }
    public function cleanup(): void
    {
        $this->calls[] = 'cleanup';
        if ($this->onCleanup !== null) { ($this->onCleanup)(); }
        if ($this->failure === 'cleanup') { throw new RuntimeException('cleanup failure'); }
    }
}
