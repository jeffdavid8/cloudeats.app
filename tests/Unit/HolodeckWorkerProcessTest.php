<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../holodeck/WorkerLifecycle.php';
require_once __DIR__ . '/../fixtures/holodeck-worker-process-runtime.php';

final class HolodeckWorkerProcessTest extends TestCase
{
    public function testRealChildPassAndAssertionFailure(): void
    {
        foreach (['pass' => 'passed', 'fail' => 'failed'] as $step => $expected) {
            $runtime = new HolodeckTestProcessRuntime();
            $store = new HolodeckProcessTestStore($step, $runtime);
            $worker = $this->worker($store, $runtime);
            try {
                self::assertSame($expected, $worker->run('test-run', 10));
                self::assertSame([[$step, $expected]], $store->events);
                self::assertTrue($runtime->cleaned);
                self::assertSame($expected, $store->status);
            } finally {
                $runtime->quiesce();
                $runtime->cleanup();
            }
        }
    }

    public function testStopTerminatesRunningChildBeforeRecordingCancelled(): void
    {
        $runtime = new HolodeckTestProcessRuntime();
        $store = new HolodeckProcessTestStore('wait', $runtime);
        $store->stopWhenReady = true;
        $start = hrtime(true);
        try {
            self::assertSame('cancelled', $this->worker($store, $runtime)->run('test-run', 10));
            self::assertTrue($store->stop);
            self::assertSame([], $store->events);
            self::assertTrue($runtime->cleaned);
            self::assertLessThan(10, (hrtime(true) - $start) / 1e9);
        } finally {
            $runtime->quiesce();
            $runtime->cleanup();
        }
    }

    public function testUnexpectedChildExitIsAnInfrastructureError(): void
    {
        $runtime = new HolodeckTestProcessRuntime();
        $store = new HolodeckProcessTestStore('error', $runtime);
        try {
            try {
                $this->worker($store, $runtime)->run('test-run', 10);
                self::fail('An unexpected child exit must be surfaced.');
            } catch (HolodeckWorkerException $exception) {
                self::assertCount(1, $exception->failures);
            }
            self::assertSame('infrastructure_error', $store->status);
            self::assertSame([HolodeckWorkerFailure::StepPoll], $store->failureCodes);
            self::assertSame([], $store->events);
            self::assertTrue($runtime->cleaned);
            self::assertTrue($store->cleanedAtFinalization);
        } finally {
            $runtime->quiesce();
            $runtime->cleanup();
        }
    }

    public function testExcessiveFixtureOutputIsReportedAndStreamsAreClosed(): void
    {
        $runtime = new HolodeckTestProcessRuntime();
        $store = new HolodeckProcessTestStore('loud', $runtime);
        try {
            try {
                $this->worker($store, $runtime)->run('test-run', 10);
                self::fail('Excessive child output must be surfaced.');
            } catch (HolodeckWorkerException $exception) {
                self::assertCount(2, $exception->failures);
            }
            self::assertSame('infrastructure_error', $store->status);
            self::assertSame([HolodeckWorkerFailure::StepPoll, HolodeckWorkerFailure::Cleanup], $store->failureCodes);
            self::assertFalse($runtime->cleaned);
            self::assertSame([], $store->events);
        } finally {
            $runtime->quiesce();
            $runtime->cleanup();
        }
        self::assertTrue($runtime->cleaned);
    }

    public function testTimeoutTerminatesChildAndRecordsInfrastructureFailure(): void
    {
        $runtime = new HolodeckTestProcessRuntime();
        $store = new HolodeckProcessTestStore('wait', $runtime);
        $start = hrtime(true);
        try {
            try {
                $this->worker($store, $runtime)->run('test-run', 2);
                self::fail('A running child must time out.');
            } catch (HolodeckWorkerException $exception) {
                self::assertStringContainsString('timed out', $exception->failures[0]->getMessage());
            }
            self::assertSame('infrastructure_error', $store->status);
            self::assertSame([HolodeckWorkerFailure::Timeout], $store->failureCodes);
            self::assertSame([], $store->events);
            self::assertTrue($store->seenReady);
            self::assertTrue($runtime->cleaned);
            self::assertLessThan(10, (hrtime(true) - $start) / 1e9);
        } finally {
            $runtime->quiesce();
            $runtime->cleanup();
        }
    }

    public function testStopWithTeardownFailuresCannotReportCancellation(): void
    {
        foreach ([
            'failQuiesce' => HolodeckWorkerFailure::Quiesce,
            'failCleanup' => HolodeckWorkerFailure::Cleanup,
        ] as $failure => $code) {
            $runtime = new HolodeckTestProcessRuntime();
            $runtime->$failure = true;
            $store = new HolodeckProcessTestStore('wait', $runtime);
            $store->stopWhenReady = true;
            try {
                try {
                    $this->worker($store, $runtime)->run('test-run', 10);
                    self::fail('Teardown failure must be surfaced.');
                } catch (HolodeckWorkerException $exception) {
                    self::assertCount(1, $exception->failures);
                }
                self::assertTrue($store->stop);
                self::assertSame('infrastructure_error', $store->status);
                self::assertSame([$code], $store->failureCodes);
                self::assertFalse($store->cleanedAtFinalization);
                self::assertFalse($runtime->cleaned);
                self::assertSame([], $store->events);
            } finally {
                $runtime->$failure = false;
                $runtime->quiesce();
                $runtime->cleanup();
            }
        }
    }

    private function worker(HolodeckProcessTestStore $store, HolodeckTestProcessRuntime $runtime): WorkerLifecycle
    {
        return new WorkerLifecycle(
            $store,
            $runtime,
            static fn (): float => hrtime(true) / 1e9,
            static function (): void { usleep(10000); }
        );
    }
}

final class HolodeckProcessTestStore implements HolodeckWorkerStore
{
    public string $status = 'queued';
    public bool $stop = false;
    public bool $stopWhenReady = false;
    public bool $seenReady = false;
    public bool $cleanedAtFinalization = false;
    public array $events = [];
    public array $failureCodes = [];

    public function __construct(private string $step, private HolodeckTestProcessRuntime $runtime) {}
    public function read(string $id): array { return ['scenario' => ['steps' => [['id' => $this->step]]]]; }
    public function start(string $id): void { $this->status = 'running'; }
    public function stopRequested(string $id): bool
    {
        $this->seenReady = $this->seenReady || $this->runtime->isReady();
        if ($this->stopWhenReady && $this->seenReady) {
            $this->stop = true;
        }
        return $this->stop;
    }
    public function recordStep(string $id, string $stepId, string $status): int
    {
        $this->events[] = [$stepId, $status];
        return count($this->events);
    }
    public function finish(string $id, string $status): void
    {
        if (!$this->runtime->cleaned) {
            throw new RuntimeException('Test process was not cleaned before finalization.');
        }
        $this->status = $status;
    }
    public function finishAfterCleanup(string $id): string
    {
        $status = $this->stop ? 'cancelled' : 'passed';
        $this->finish($id, $status);
        return $status;
    }
    public function finishInfrastructureError(string $id, array $failures): void
    {
        $this->cleanedAtFinalization = $this->runtime->cleaned;
        $this->status = 'infrastructure_error';
        $this->failureCodes = $failures;
    }
}
