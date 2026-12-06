<?php

define('MB_RUNNING', true);
require_once __DIR__ . '/../../holodeck/WorkerLifecycle.php';
require_once __DIR__ . '/../../holodeck/WorkerRunStore.php';
require_once __DIR__ . '/../../holodeck/ResultsDatabase.php';
require_once __DIR__ . '/holodeck-worker-process-runtime.php';

final class MySqlProcessProbeRuntime implements HolodeckWorkerRuntime
{
    public bool $seenReady = false;
    public int $pollsAfterLaunch = 0;
    private $requester = null;
    private $requesterOutput = null;
    private $requesterErrors = null;
    private ?int $requesterExit = null;

    public function __construct(
        public HolodeckTestProcessRuntime $child,
        private string $runId,
        private string $case
    ) {
    }

    public function beginStep(string $stepId): void
    {
        if ($stepId !== 'quote') {
            throw new RuntimeException('Unexpected process probe step.');
        }
        $this->child->beginStep('wait');
    }

    public function pollStep(): HolodeckStepState
    {
        $state = $this->child->pollStep();
        if ($state === HolodeckStepState::Running && $this->child->isReady()) {
            $this->seenReady = true;
            if ($this->case !== 'timeout' && $this->requester === null && $this->requesterExit === null) {
                $this->startRequester();
            } elseif ($this->requester !== null) {
                $this->pollsAfterLaunch++;
                $this->checkRequester();
            }
        }
        return $state;
    }

    private function startRequester(): void
    {
        $this->requesterOutput = tmpfile();
        $this->requesterErrors = tmpfile();
        if ($this->requesterOutput === false || $this->requesterErrors === false) {
            throw new RuntimeException('Unable to allocate requester output.');
        }
        $this->requester = proc_open(
            [PHP_BINARY, __DIR__ . '/holodeck-event-worker.php', $this->runId, 'request-stop',
                $this->case === 'requester-failure' ? 'restricted' : 'fixture-owner', '99'],
            [0 => ['file', '/dev/null', 'r'], 1 => $this->requesterOutput, 2 => $this->requesterErrors],
            $pipes,
            __DIR__,
            []
        );
        if (!is_resource($this->requester)) {
            $this->requester = null;
            throw new RuntimeException('Unable to start the test requester.');
        }
    }

    private function checkRequester(): void
    {
        if (!is_resource($this->requester)) {
            return;
        }
        $status = proc_get_status($this->requester);
        if (!$status['running']) {
            $this->requesterExit = $status['exitcode'];
            proc_close($this->requester);
            $this->requester = null;
            if ($this->requesterExit !== 0) {
                if ($this->case === 'requester-failure' && $this->requesterExit === 1) {
                    $this->assertRequesterOutput(
                        "ready\n",
                        "RuntimeException: The Holodeck recorder cannot request stops.\n"
                    );
                } else {
                    throw new RuntimeException('Test requester exited unexpectedly.');
                }
                throw new RuntimeException('Test requester failed to write the stop request.');
            }
        }
    }

    public function verifyRequester(): void
    {
        $deadline = hrtime(true) + 5_000_000_000;
        while (is_resource($this->requester) && hrtime(true) < $deadline) {
            $this->checkRequester();
            if (is_resource($this->requester)) {
                usleep(10000);
            }
        }
        if (is_resource($this->requester) || $this->requesterExit !== 0
            || !is_resource($this->requesterOutput) || !is_resource($this->requesterErrors)) {
            throw new RuntimeException('Test requester did not complete successfully.');
        }
        $this->assertRequesterOutput("created\n", '');
    }

    private function assertRequesterOutput(string $output, string $errors): void
    {
        if (!is_resource($this->requesterOutput) || !is_resource($this->requesterErrors)
            || !rewind($this->requesterOutput) || !rewind($this->requesterErrors)
            || stream_get_contents($this->requesterOutput, 1024) !== $output
            || stream_get_contents($this->requesterErrors, 1024) !== $errors) {
            throw new RuntimeException('Unexpected test requester output.');
        }
    }

    public function cleanupRequester(): void
    {
        if (is_resource($this->requester)) {
            $status = proc_get_status($this->requester);
            if ($status['running'] && !proc_terminate($this->requester)) {
                $status = proc_get_status($this->requester);
                if ($status['running']) {
                    throw new RuntimeException('Unable to terminate the test requester.');
                }
            }
            $deadline = hrtime(true) + 5_000_000_000;
            while ($status['running'] && hrtime(true) < $deadline) {
                usleep(10000);
                $status = proc_get_status($this->requester);
            }
            if ($status['running']) {
                throw new RuntimeException('Test requester did not stop within the deadline.');
            }
            proc_close($this->requester);
            $this->requester = null;
        }
        foreach (['requesterOutput', 'requesterErrors'] as $name) {
            if (is_resource($this->$name) && !fclose($this->$name)) {
                throw new RuntimeException('Unable to close test requester output.');
            }
            $this->$name = null;
        }
    }

    public function quiesce(): void { $this->child->quiesce(); }
    public function cleanup(): void { $this->child->cleanup(); }
}

final class MySqlProcessProbeStore implements HolodeckWorkerStore
{
    public bool $cleanedAtFinalization = false;

    public function __construct(private WorkerRunStore $store, private HolodeckTestProcessRuntime $child) {}
    public function read(string $id): array { return $this->store->read($id); }
    public function start(string $id): void { $this->store->start($id); }
    public function stopRequested(string $id): bool { return $this->store->stopRequested($id); }
    public function recordStep(string $id, string $stepId, string $status): int
    {
        return $this->store->recordStep($id, $stepId, $status);
    }
    public function finish(string $id, string $status): void
    {
        $this->cleanedAtFinalization = $this->child->cleaned;
        if (!$this->cleanedAtFinalization) {
            throw new RuntimeException('Test child was not cleaned before finalization.');
        }
        $this->store->finish($id, $status);
    }
    public function finishAfterCleanup(string $id): string
    {
        $this->cleanedAtFinalization = $this->child->cleaned;
        if (!$this->cleanedAtFinalization) {
            throw new RuntimeException('Test child was not cleaned before finalization.');
        }
        return $this->store->finishAfterCleanup($id);
    }
    public function finishInfrastructureError(string $id, array $failures): void
    {
        $this->cleanedAtFinalization = $this->child->cleaned;
        $this->store->finishInfrastructureError($id, $failures);
    }
}

try {
    $owner = new RunStore(ResultsDatabase::connect());
    $recorderDb = new PDO(
        'mysql:unix_socket=/var/run/holodeck-results/mysqld.sock;dbname=holodeck_results',
        'holodeck_recorder',
        'holodeck-recorder-fixture-only',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $recorder = new WorkerRunStore(new RunStore($recorderDb, true), 'holodeck-test-worker');

    foreach (['stop', 'timeout', 'requester-failure'] as $case) {
        $id = $owner->queue('walk-in-cash', '1', 'walk-in-cash-v1', [], 'holodeck-test-worker', 42);
        $child = new HolodeckTestProcessRuntime();
        $runtime = new MySqlProcessProbeRuntime($child, $id, $case);
        $store = new MySqlProcessProbeStore($recorder, $child);
        $worker = new WorkerLifecycle(
            $store, $runtime, static fn (): float => hrtime(true) / 1e9,
            static function (): void { usleep(10000); }
        );
        try {
            if ($case === 'stop') {
                if ($worker->run($id, 10) !== 'cancelled') {
                    throw new RuntimeException('The durable stop was not honoured.');
                }
                $runtime->verifyRequester();
            } else {
                try {
                    $worker->run($id, $case === 'timeout' ? 2 : 10);
                    throw new LogicException('Expected test worker failure.');
                } catch (HolodeckWorkerException $exception) {
                    $message = $case === 'timeout'
                        ? 'Holodeck worker execution timed out.'
                        : 'Test requester failed to write the stop request.';
                    if (count($exception->failures) !== 1
                        || $exception->failures[0]->getMessage() !== $message) {
                        throw $exception;
                    }
                }
            }
            $snapshot = $owner->read($id);
            $expectedStatus = $case === 'stop' ? 'cancelled' : 'infrastructure_error';
            $expectedCodes = $case === 'stop' ? [] : [$case === 'timeout' ? 'timeout' : 'step_poll'];
            $expectedRequester = $case === 'stop' ? 'user:99' : null;
            if (!$runtime->seenReady || ($case === 'requester-failure' && $runtime->pollsAfterLaunch < 1)
                || !$child->cleaned || !$store->cleanedAtFinalization
                || $snapshot['run']['status'] !== $expectedStatus
                || $snapshot['run']['failure_codes'] !== $expectedCodes
                || ($snapshot['run']['stop_request']['requested_by'] ?? null) !== $expectedRequester
                || $snapshot['events'] !== [] || $recorder->read($id) !== $snapshot) {
                throw new RuntimeException('Unexpected durable process probe result: ' . $case);
            }
        } finally {
            try {
                $child->quiesce();
                $child->cleanup();
            } finally {
                $runtime->cleanupRequester();
            }
        }
    }
    echo "worker process and durable results verified\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
