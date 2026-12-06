<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/WorkerContracts.php';

final class HolodeckWorkerException extends RuntimeException
{
    public function __construct(public readonly array $failures)
    {
        parent::__construct('Holodeck worker lifecycle failed; inspect the reported failures.', 0, $failures[0]);
    }
}

final class WorkerLifecycle
{
    public function __construct(
        private HolodeckWorkerStore $store,
        private HolodeckWorkerRuntime $runtime,
        private Closure $now,
        private Closure $wait
    ) {
    }

    public function run(string $id, int $timeoutSeconds): string
    {
        if ($timeoutSeconds < 1 || $timeoutSeconds > 120) {
            throw new InvalidArgumentException('Invalid Holodeck worker timeout.');
        }
        $snapshot = $this->store->read($id);
        $steps = $snapshot['scenario']['steps'] ?? null;
        if (!is_array($steps) || $steps === []) {
            throw new RuntimeException('Invalid Holodeck worker scenario steps.');
        }
        $ids = [];
        foreach ($steps as $step) {
            if (!is_array($step) || !is_string($step['id'] ?? null) || $step['id'] === ''
                || in_array($step['id'], $ids, true)) {
                throw new RuntimeException('Invalid Holodeck worker scenario steps.');
            }
            $ids[] = $step['id'];
        }
        $this->store->start($id);

        $status = 'passed';
        $failures = [];
        $codes = [];
        try {
            $phase = HolodeckWorkerFailure::Clock;
            $deadline = ($this->now)() + $timeoutSeconds;
            foreach ($steps as $step) {
                $phase = HolodeckWorkerFailure::StopCheck;
                if ($this->store->stopRequested($id)) {
                    $status = 'cancelled';
                    break;
                }
                $this->checkDeadline($deadline, $phase);
                $phase = HolodeckWorkerFailure::StepStart;
                $this->runtime->beginStep($step['id']);
                while (true) {
                    $phase = HolodeckWorkerFailure::StopCheck;
                    if ($this->store->stopRequested($id)) {
                        $status = 'cancelled';
                        break 2;
                    }
                    $this->checkDeadline($deadline, $phase);
                    $phase = HolodeckWorkerFailure::StepPoll;
                    $state = $this->runtime->pollStep();
                    $phase = HolodeckWorkerFailure::StopCheck;
                    if ($this->store->stopRequested($id)) {
                        $status = 'cancelled';
                        break 2;
                    }
                    $this->checkDeadline($deadline, $phase);
                    if ($state === HolodeckStepState::Running) {
                        $phase = HolodeckWorkerFailure::Wait;
                        ($this->wait)();
                        continue;
                    }
                    $stepStatus = $state === HolodeckStepState::Passed ? 'passed' : 'failed';
                    $phase = HolodeckWorkerFailure::StepRecord;
                    $this->store->recordStep($id, $step['id'], $stepStatus);
                    $this->checkDeadline($deadline, $phase);
                    if ($stepStatus === 'failed') {
                        $status = 'failed';
                        break 2;
                    }
                    break;
                }
            }
        } catch (Throwable $exception) {
            $failures[] = $exception;
            $codes[] = $phase;
            $status = 'infrastructure_error';
        }

        $quiesced = false;
        try {
            $this->runtime->quiesce();
            $quiesced = true;
        } catch (Throwable $exception) {
            $failures[] = $exception;
            $codes[] = HolodeckWorkerFailure::Quiesce;
            $status = 'infrastructure_error';
        }
        if ($quiesced) {
            try {
                $this->runtime->cleanup();
            } catch (Throwable $exception) {
                $failures[] = $exception;
                $codes[] = HolodeckWorkerFailure::Cleanup;
                $status = 'infrastructure_error';
            }
        }
        try {
            if ($status === 'passed') {
                $status = $this->store->finishAfterCleanup($id);
            } elseif ($status === 'infrastructure_error') {
                $this->store->finishInfrastructureError($id, $codes);
            } else {
                $this->store->finish($id, $status);
            }
        } catch (Throwable $exception) {
            $failures[] = $exception;
        }
        if ($failures !== []) {
            throw new HolodeckWorkerException($failures);
        }
        return $status;
    }

    private function checkDeadline(float $deadline, HolodeckWorkerFailure &$phase): void
    {
        $phase = HolodeckWorkerFailure::Clock;
        if (($this->now)() >= $deadline) {
            $phase = HolodeckWorkerFailure::Timeout;
            throw new RuntimeException('Holodeck worker execution timed out.');
        }
    }
}
