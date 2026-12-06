<?php

require_once __DIR__ . '/../../holodeck/WorkerContracts.php';

final class HolodeckTestProcessRuntime implements HolodeckWorkerRuntime
{
    private $process = null;
    private $output = null;
    private $errors = null;
    private ?int $exitCode = null;
    private bool $stopped = false;
    public bool $cleaned = false;
    public bool $failQuiesce = false;
    public bool $failCleanup = false;

    public function beginStep(string $stepId): void
    {
        if ($this->process !== null || $this->stopped || !in_array($stepId, ['pass', 'fail', 'error', 'loud', 'wait'], true)) {
            throw new RuntimeException('Invalid test process step.');
        }
        $this->output = tmpfile();
        $this->errors = tmpfile();
        if ($this->output === false || $this->errors === false) {
            throw new RuntimeException('Unable to allocate test process output.');
        }
        $this->process = proc_open(
            [PHP_BINARY, __DIR__ . '/holodeck-worker-process-child.php', $stepId],
            [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => $this->output, 2 => $this->errors],
            $pipes,
            __DIR__,
            []
        );
        if (!is_resource($this->process)) {
            $this->process = null;
            throw new RuntimeException('Unable to start test process.');
        }
    }

    public function pollStep(): HolodeckStepState
    {
        if (!is_resource($this->process) || $this->stopped) {
            throw new RuntimeException('Test process is not running.');
        }
        $this->checkOutputSize();
        $status = proc_get_status($this->process);
        if ($status['running']) {
            return HolodeckStepState::Running;
        }
        $this->checkOutputSize();
        $this->exitCode = $status['exitcode'];
        return match ($this->exitCode) {
            0 => HolodeckStepState::Passed,
            10 => HolodeckStepState::Failed,
            default => throw new RuntimeException('Test process exited unexpectedly.'),
        };
    }

    public function isReady(): bool
    {
        if (!is_resource($this->output)) {
            return false;
        }
        if (!rewind($this->output)) {
            throw new RuntimeException('Unable to read test process output.');
        }
        $output = fread($this->output, 6);
        if ($output === false) {
            throw new RuntimeException('Unable to read test process output.');
        }
        return $output === "ready\n";
    }

    private function checkOutputSize(): void
    {
        $outputStat = fstat($this->output);
        $errorStat = fstat($this->errors);
        if ($outputStat === false || $errorStat === false) {
            throw new RuntimeException('Unable to inspect test process output.');
        }
        if ($outputStat['size'] > 4096 || $errorStat['size'] > 4096) {
            throw new RuntimeException('Test process output exceeded its limit.');
        }
    }

    public function quiesce(): void
    {
        if (is_resource($this->process)) {
            $status = proc_get_status($this->process);
            if ($status['running'] && !proc_terminate($this->process)) {
                $status = proc_get_status($this->process);
                if ($status['running']) {
                    throw new RuntimeException('Unable to terminate the test process.');
                }
            }
            $deadline = hrtime(true) + 5_000_000_000;
            while ($status['running'] && hrtime(true) < $deadline) {
                usleep(10000);
                $status = proc_get_status($this->process);
            }
            if ($status['running']) {
                throw new RuntimeException('Test process did not stop within the deadline.');
            }
            proc_close($this->process);
            $this->process = null;
        }
        $this->stopped = true;
        if ($this->failQuiesce) {
            throw new RuntimeException('Injected test quiescence failure.');
        }
    }

    public function cleanup(): void
    {
        if (!$this->stopped || $this->process !== null) {
            throw new RuntimeException('Test process must stop before cleanup.');
        }
        if ($this->failCleanup) {
            throw new RuntimeException('Injected test cleanup failure.');
        }
        $error = null;
        foreach (['output', 'errors'] as $name) {
            if (is_resource($this->$name)) {
                if (!rewind($this->$name)) {
                    $error = 'Unable to inspect test process output.';
                } else {
                    $contents = stream_get_contents($this->$name, 4097);
                    if ($contents === false || ($name === 'output' && !in_array($contents, ['', "ready\n"], true))
                        || ($name === 'errors' && $contents !== '')) {
                        $error = 'Unexpected test process output.';
                    }
                }
                if (!fclose($this->$name)) {
                    $error = 'Unable to close test process output.';
                }
            }
            $this->$name = null;
        }
        if ($error !== null) {
            throw new RuntimeException($error);
        }
        $this->cleaned = true;
    }
}
