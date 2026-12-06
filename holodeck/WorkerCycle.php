<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/WorkerLifecycle.php';

final class WorkerCycle
{
    private bool $attempted = false;

    public function __construct(
        private HolodeckWorkerQueue $store,
        private HolodeckWorkerRuntime $runtime,
        private Closure $now,
        private Closure $wait,
        private int $timeoutSeconds
    ) {
        if ($timeoutSeconds < 1 || $timeoutSeconds > 120) {
            throw new InvalidArgumentException('Invalid Holodeck worker timeout.');
        }
    }

    public function runOnce(): ?array
    {
        if ($this->attempted) {
            throw new RuntimeException('Holodeck worker cycle has already been attempted.');
        }
        $this->attempted = true;
        $id = $this->store->nextQueued();
        if ($id === null) {
            return null;
        }
        $lifecycle = new WorkerLifecycle($this->store, $this->runtime, $this->now, $this->wait);
        return ['id' => $id, 'status' => $lifecycle->run($id, $this->timeoutSeconds)];
    }
}
