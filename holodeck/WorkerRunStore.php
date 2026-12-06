<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/WorkerContracts.php';
require_once __DIR__ . '/RunStore.php';

final class WorkerRunStore implements HolodeckWorkerQueue
{
    private ?string $pendingId = null;
    private ?array $pendingScenario = null;
    private ?string $activeId = null;
    private ?string $activeClaim = null;

    public function __construct(private RunStore $store, private string $environmentId)
    {
        DatabaseIsolationInspector::assertProject($environmentId);
    }

    public function nextQueued(): ?string
    {
        return $this->store->nextQueued($this->environmentId);
    }

    public function read(string $id): array
    {
        if ($this->activeClaim !== null) {
            throw new RuntimeException('Holodeck worker already owns a run.');
        }
        $this->pendingId = null;
        $this->pendingScenario = null;
        $snapshot = $this->store->readForWorker($id);
        if ($snapshot['run']['environment_id'] !== $this->environmentId) {
            throw new RuntimeException('Holodeck run does not match the worker environment.');
        }
        $this->pendingId = $id;
        $this->pendingScenario = [
            'id' => $snapshot['run']['scenario_id'],
            'version' => $snapshot['run']['scenario_version'],
            'seed' => $snapshot['run']['seed'],
            'parameters' => $snapshot['scenario']['parameters'],
            'description' => $snapshot['scenario']['description'],
            'steps' => $snapshot['scenario']['steps'],
        ];
        unset($snapshot['scenario']['parameters']);
        return $snapshot;
    }

    public function start(string $id): void
    {
        if ($this->pendingId !== $id || $this->pendingScenario === null) {
            throw new RuntimeException('Holodeck worker must read the run before claiming it.');
        }
        $scenario = $this->pendingScenario;
        $this->pendingId = null;
        $this->pendingScenario = null;
        $claim = $this->store->startForEnvironment($id, $this->environmentId, $scenario);
        $this->activeId = $id;
        $this->activeClaim = $claim;
    }

    public function stopRequested(string $id): bool
    {
        return $this->store->stopRequested($id, $this->claimFor($id));
    }

    public function recordStep(string $id, string $stepId, string $status): int
    {
        return $this->store->recordStep($id, $stepId, $status, $this->claimFor($id));
    }

    public function reserveResourceIntent(string $id, string $slot): string
    {
        return $this->store->reserveResourceIntent($id, $slot, $this->claimFor($id));
    }

    public function recordContainerReceipt(string $id, string $slot, string $containerId): void
    {
        $this->store->recordContainerReceipt($id, $slot, $containerId, $this->claimFor($id));
    }

    public function finish(string $id, string $status): void
    {
        $this->store->finish($id, $status, $this->claimFor($id));
        $this->clearClaim();
    }

    public function finishAfterCleanup(string $id): string
    {
        $status = $this->store->finishAfterCleanup($id, $this->claimFor($id));
        $this->clearClaim();
        return $status;
    }

    public function finishInfrastructureError(string $id, array $failures): void
    {
        $this->store->finishInfrastructureError($id, $failures, $this->claimFor($id));
        $this->clearClaim();
    }

    private function claimFor(string $id): string
    {
        if ($this->activeId !== $id || $this->activeClaim === null) {
            throw new RuntimeException('Holodeck worker does not own this run.');
        }
        return $this->activeClaim;
    }

    private function clearClaim(): void
    {
        $this->activeId = null;
        $this->activeClaim = null;
    }
}
