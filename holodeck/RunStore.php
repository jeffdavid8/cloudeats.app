<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/ResultsIdentity.php';
require_once __DIR__ . '/ScenarioCatalog.php';
require_once __DIR__ . '/DatabaseIsolationInspector.php';
require_once __DIR__ . '/WorkerContracts.php';

final class RunStore
{
    public const MAX_STEP_EVENTS = 100;
    public const MAX_HISTORY_PAGE_SIZE = 50;
    private const RESOURCE_SLOTS = ['application', 'database', 'database-data'];

    public function __construct(private PDO $db, private bool $restrictedRecorder = false)
    {
        $this->assertIdentity();
    }

    public function queue(
        string $scenarioId,
        string $version,
        string $seed,
        array $parameters,
        string $environmentId,
        int $initiatedByUserId
    ): string {
        $this->assertReady();
        if ($this->restrictedRecorder) {
            throw new RuntimeException('The Holodeck recorder cannot queue runs.');
        }
        $scenario = ScenarioCatalog::get($scenarioId, $version, $seed, $parameters);
        DatabaseIsolationInspector::assertProject($environmentId);
        if ($initiatedByUserId < 1) {
            throw new InvalidArgumentException('A valid initiating user ID is required.');
        }
        $id = bin2hex(random_bytes(16));
        $statement = $this->db->prepare(
            "INSERT INTO holodeck_runs
             (id, scenario_id, scenario_version, seed, parameters, environment_id, initiated_by, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'queued', UTC_TIMESTAMP())"
        );
        $statement->execute([
            $id, $scenario['id'], $scenario['version'], $scenario['seed'],
            json_encode((object) $scenario['parameters'], JSON_THROW_ON_ERROR),
            $environmentId, 'user:' . $initiatedByUserId,
        ]);
        return $id;
    }

    public function start(string $id): void
    {
        $this->transition($id, ['queued'], 'running');
    }

    public function startForEnvironment(string $id, string $environmentId, array $expectedScenario): string
    {
        $this->assertReady();
        $this->assertRunId($id);
        DatabaseIsolationInspector::assertProject($environmentId);
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT scenario_id, scenario_version, seed, parameters, environment_id, status, worker_claim
                 FROM holodeck_runs WHERE id = ? FOR UPDATE'
            );
            $query->execute([$id]);
            $run = $query->fetch(PDO::FETCH_ASSOC);
            if (!$run || $run['status'] !== 'queued' || $run['environment_id'] !== $environmentId
                || $run['worker_claim'] !== null) {
                throw new RuntimeException('Holodeck run not found or transition is no longer valid.');
            }
            $query = $this->db->prepare('SELECT run_id FROM holodeck_stop_requests WHERE run_id = ? FOR SHARE');
            $query->execute([$id]);
            if ($query->fetchColumn() !== false) {
                throw new RuntimeException('Holodeck run not found or transition is no longer valid.');
            }
            $scenario = self::recordedScenario($run);
            if ([
                'id' => $scenario['id'],
                'version' => $scenario['version'],
                'seed' => $scenario['seed'],
                'parameters' => $scenario['parameters'],
                'description' => $scenario['description'],
                'steps' => $scenario['steps'],
            ] !== $expectedScenario) {
                throw new RuntimeException('Holodeck scenario changed before the worker claim.');
            }
            $claim = bin2hex(random_bytes(16));
            $query = $this->db->prepare(
                "UPDATE holodeck_runs SET status = 'running', started_at = UTC_TIMESTAMP(), worker_claim = ?
                 WHERE id = ? AND status = 'queued' AND worker_claim IS NULL"
            );
            $query->execute([$claim, $id]);
            if ($query->rowCount() !== 1) {
                throw new RuntimeException('Holodeck run not found or transition is no longer valid.');
            }
            $this->db->commit();
            return $claim;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function finish(string $id, string $status, ?string $claim = null): void
    {
        if (!in_array($status, ['passed', 'failed', 'cancelled', 'infrastructure_error'], true)) {
            throw new InvalidArgumentException('Invalid Holodeck terminal status.');
        }
        if ($status === 'passed') {
            $this->finishPassed($id, false, $claim);
            return;
        }
        $from = in_array($status, ['cancelled', 'infrastructure_error'], true)
            ? ['queued', 'running'] : ['running'];
        $this->transition($id, $from, $status, $claim);
    }

    public function finishAfterCleanup(string $id, ?string $claim = null): string
    {
        return $this->finishPassed($id, true, $claim);
    }

    public function finishInfrastructureError(string $id, array $failures, ?string $claim = null): void
    {
        $this->assertReady();
        $this->assertRunId($id);
        $this->assertClaim($claim);
        if (!array_is_list($failures) || count($failures) < 1 || count($failures) > 2) {
            throw new InvalidArgumentException('Invalid Holodeck worker failure codes.');
        }
        $codes = [];
        foreach ($failures as $failure) {
            if (!$failure instanceof HolodeckWorkerFailure || in_array($failure->value, $codes, true)) {
                throw new InvalidArgumentException('Invalid Holodeck worker failure codes.');
            }
            $codes[] = $failure->value;
        }
        $statement = $this->db->prepare(
            "UPDATE holodeck_runs SET status = 'infrastructure_error', failure_codes = ?, finished_at = UTC_TIMESTAMP()
             WHERE id = ? AND status = 'running' AND (worker_claim = BINARY ? OR (worker_claim IS NULL AND ? IS NULL))"
        );
        $statement->execute([json_encode($codes, JSON_THROW_ON_ERROR), $id, $claim, $claim]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('Holodeck run not found or transition is no longer valid.');
        }
    }

    public function requestStop(string $id, int $requestedByUserId): bool
    {
        $this->assertReady();
        $this->assertRunId($id);
        if ($this->restrictedRecorder) {
            throw new RuntimeException('The Holodeck recorder cannot request stops.');
        }
        if ($requestedByUserId < 1) {
            throw new InvalidArgumentException('A valid requesting user ID is required.');
        }
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT status FROM holodeck_runs WHERE id = ? FOR UPDATE');
            $query->execute([$id]);
            $status = $query->fetchColumn();
            if (!in_array($status, ['queued', 'running'], true)) {
                throw new RuntimeException('Holodeck run not found or no longer active.');
            }
            $query = $this->db->prepare('SELECT run_id FROM holodeck_stop_requests WHERE run_id = ? FOR SHARE');
            $query->execute([$id]);
            $created = $query->fetchColumn() === false;
            if ($created) {
                $query = $this->db->prepare(
                    'INSERT INTO holodeck_stop_requests (run_id, requested_by, requested_at) VALUES (?, ?, UTC_TIMESTAMP())'
                );
                $query->execute([$id, 'user:' . $requestedByUserId]);
            }
            $this->db->commit();
            return $created;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function stopRequested(string $id, ?string $claim = null): bool
    {
        $this->assertReady();
        $this->assertRunId($id);
        $this->assertClaim($claim, false);
        $query = $this->db->prepare(
            'SELECT r.id, r.status, r.worker_claim, s.run_id AS requested FROM holodeck_runs r
             LEFT JOIN holodeck_stop_requests s ON s.run_id = r.id WHERE r.id = ?'
        );
        $query->execute([$id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new RuntimeException('Holodeck run not found.');
        }
        if ($claim !== null && ($row['status'] !== 'running' || $row['worker_claim'] !== $claim)) {
            throw new RuntimeException('Holodeck worker claim is no longer valid.');
        }
        return $row['requested'] !== null;
    }

    public function cancelStoppedQueued(string $id): void
    {
        $this->assertReady();
        $this->assertRunId($id);
        if ($this->restrictedRecorder) {
            throw new RuntimeException('The Holodeck recorder cannot resolve queued stops.');
        }
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT status, worker_claim, started_at, finished_at, failure_codes FROM holodeck_runs WHERE id = ? FOR UPDATE'
            );
            $query->execute([$id]);
            $run = $query->fetch(PDO::FETCH_ASSOC);
            if (!$run || $run['status'] !== 'queued' || $run['worker_claim'] !== null
                || $run['started_at'] !== null || $run['finished_at'] !== null || $run['failure_codes'] !== null) {
                throw new RuntimeException('Holodeck stopped queued run cannot be resolved.');
            }
            $query = $this->db->prepare('SELECT requested_by, requested_at FROM holodeck_stop_requests WHERE run_id = ? FOR SHARE');
            $query->execute([$id]);
            $request = $query->fetch(PDO::FETCH_ASSOC);
            if ($request === false) {
                throw new RuntimeException('Holodeck stopped queued run cannot be resolved.');
            }
            self::recordedStopRequest($request);
            $query = $this->db->prepare('SELECT id FROM holodeck_events WHERE run_id = ? LIMIT 1 FOR SHARE');
            $query->execute([$id]);
            if ($query->fetchColumn() !== false) {
                throw new RuntimeException('Holodeck stopped queued run cannot be resolved.');
            }
            $query = $this->db->prepare('SELECT run_id FROM holodeck_resource_intents WHERE run_id = ? LIMIT 1 FOR SHARE');
            $query->execute([$id]);
            if ($query->fetchColumn() !== false) {
                throw new RuntimeException('Holodeck stopped queued run cannot be resolved.');
            }
            $query = $this->db->prepare(
                "UPDATE holodeck_runs SET status = 'cancelled', finished_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'queued'"
            );
            $query->execute([$id]);
            if ($query->rowCount() !== 1) {
                throw new RuntimeException('Holodeck stopped queued run cannot be resolved.');
            }
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function recoveryCandidates(string $environmentId, int $limit = 20, ?array $after = null): array
    {
        $this->assertReady();
        DatabaseIsolationInspector::assertProject($environmentId);
        if ($limit < 1 || $limit > self::MAX_HISTORY_PAGE_SIZE) {
            throw new InvalidArgumentException('Invalid Holodeck recovery page size.');
        }
        $bindings = [$environmentId];
        $cursor = '';
        if ($after !== null) {
            $keys = array_keys($after);
            sort($keys);
            if ($keys !== ['created_at', 'id']
                || !is_string($after['id']) || !preg_match('/^[a-f0-9]{32}$/D', $after['id'])
                || !is_string($after['created_at']) || !self::validHistoryTimestamp($after['created_at'])) {
                throw new InvalidArgumentException('Invalid Holodeck recovery cursor.');
            }
            $cursor = ' AND (r.created_at > ? OR (r.created_at = ? AND r.id > ?))';
            array_push($bindings, $after['created_at'], $after['created_at'], $after['id']);
        }
        $query = $this->db->prepare(
            "SELECT r.id, r.status, r.created_at, r.started_at, r.finished_at, s.requested_by, s.requested_at
             FROM holodeck_runs r LEFT JOIN holodeck_stop_requests s ON s.run_id = r.id
             WHERE BINARY r.environment_id = BINARY ?
             AND (r.status IN ('running', 'infrastructure_error') OR (r.status = 'queued' AND s.run_id IS NOT NULL))"
            . $cursor . ' ORDER BY r.created_at ASC, r.id ASC LIMIT ' . ($limit + 1)
        );
        $query->execute($bindings);
        $runs = $query->fetchAll(PDO::FETCH_ASSOC);
        $hasMore = count($runs) > $limit;
        if ($hasMore) {
            array_pop($runs);
        }
        foreach ($runs as &$run) {
            if (!is_string($run['id']) || !preg_match('/^[a-f0-9]{32}$/D', $run['id'])
                || !is_string($run['created_at']) || !self::validHistoryTimestamp($run['created_at'])
                || !in_array($run['status'], ['queued', 'running', 'infrastructure_error'], true)) {
                throw new RuntimeException('Invalid recorded Holodeck recovery candidate.');
            }
            foreach (['started_at', 'finished_at'] as $timestamp) {
                if ($run[$timestamp] !== null
                    && (!is_string($run[$timestamp]) || !self::validHistoryTimestamp($run[$timestamp]))) {
                    throw new RuntimeException('Invalid recorded Holodeck recovery candidate.');
                }
            }
            $request = ['requested_by' => $run['requested_by'], 'requested_at' => $run['requested_at']];
            unset($run['requested_by'], $run['requested_at']);
            $run['stop_request'] = $request['requested_by'] === null && $request['requested_at'] === null
                ? null : self::recordedStopRequest($request);
        }
        unset($run);
        $last = $hasMore ? $runs[count($runs) - 1] : null;
        return [
            'runs' => $runs,
            'next_cursor' => $last === null ? null : ['created_at' => $last['created_at'], 'id' => $last['id']],
        ];
    }

    public function reserveResourceIntent(string $id, string $slot, string $claim): string
    {
        $this->assertReady();
        $this->assertRunId($id);
        $this->assertClaim($claim);
        if (!in_array($slot, self::RESOURCE_SLOTS, true)) {
            throw new InvalidArgumentException('Invalid Holodeck resource slot.');
        }
        $name = 'holodeck-' . $id . '-' . $slot;
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT status, worker_claim FROM holodeck_runs WHERE id = ? FOR UPDATE');
            $query->execute([$id]);
            $run = $query->fetch(PDO::FETCH_ASSOC);
            if (!$run || $run['status'] !== 'running' || $run['worker_claim'] !== $claim) {
                throw new RuntimeException('Holodeck worker claim is no longer valid.');
            }
            $query = $this->db->prepare('SELECT run_id FROM holodeck_stop_requests WHERE run_id = ? FOR SHARE');
            $query->execute([$id]);
            if ($query->fetchColumn() !== false) {
                throw new RuntimeException('Holodeck resource intent rejected after stop request.');
            }
            $query = $this->db->prepare('SELECT run_id FROM holodeck_resource_intents WHERE run_id = ? AND slot = ? FOR SHARE');
            $query->execute([$id, $slot]);
            if ($query->fetchColumn() !== false) {
                throw new RuntimeException('Holodeck resource intent already exists; inspect before retrying.');
            }
            $query = $this->db->prepare(
                'INSERT INTO holodeck_resource_intents (run_id, slot, resource_name, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())'
            );
            $query->execute([$id, $slot, $name]);
            $this->db->commit();
            return $name;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function recordContainerReceipt(string $id, string $slot, string $containerId, string $claim): void
    {
        $this->assertReady();
        $this->assertRunId($id);
        $this->assertClaim($claim);
        if (!in_array($slot, ['application', 'database'], true)
            || !preg_match('/^[a-f0-9]{64}$/D', $containerId)) {
            throw new InvalidArgumentException('Invalid Holodeck container receipt.');
        }
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT status, worker_claim FROM holodeck_runs WHERE id = ? FOR UPDATE');
            $query->execute([$id]);
            $run = $query->fetch(PDO::FETCH_ASSOC);
            if (!$run || $run['status'] !== 'running' || $run['worker_claim'] !== $claim) {
                throw new RuntimeException('Holodeck worker claim is no longer valid.');
            }
            $query = $this->db->prepare(
                'SELECT resource_name FROM holodeck_resource_intents WHERE run_id = ? AND slot = ? FOR SHARE'
            );
            $query->execute([$id, $slot]);
            if ($query->fetchColumn() !== 'holodeck-' . $id . '-' . $slot) {
                throw new RuntimeException('Holodeck container receipt requires a matching resource intent.');
            }
            $query = $this->db->prepare('SELECT container_id FROM holodeck_container_receipts WHERE run_id = ? AND slot = ? FOR SHARE');
            $query->execute([$id, $slot]);
            if ($query->fetchColumn() !== false) {
                throw new RuntimeException('Holodeck container receipt already exists; inspect before retrying.');
            }
            $query = $this->db->prepare(
                'INSERT INTO holodeck_container_receipts (run_id, slot, container_id, recorded_at) VALUES (?, ?, ?, UTC_TIMESTAMP())'
            );
            $query->execute([$id, $slot, $containerId]);
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function containerReceipts(string $id): array
    {
        $this->assertReady();
        $this->assertRunId($id);
        $query = $this->db->prepare('SELECT id FROM holodeck_runs WHERE id = ?');
        $query->execute([$id]);
        if ($query->fetchColumn() === false) {
            throw new RuntimeException('Holodeck run not found.');
        }
        $query = $this->db->prepare(
            'SELECT c.slot, c.container_id, c.recorded_at, i.resource_name FROM holodeck_container_receipts c
             LEFT JOIN holodeck_resource_intents i ON i.run_id = c.run_id AND i.slot = c.slot
             WHERE c.run_id = ? ORDER BY c.slot LIMIT 3'
        );
        $query->execute([$id]);
        $receipts = $query->fetchAll(PDO::FETCH_ASSOC);
        if (count($receipts) > 2) {
            throw new RuntimeException('Invalid recorded Holodeck container receipt.');
        }
        foreach ($receipts as $receipt) {
            if (!in_array($receipt['slot'], ['application', 'database'], true)
                || !is_string($receipt['container_id']) || !preg_match('/^[a-f0-9]{64}$/D', $receipt['container_id'])
                || $receipt['resource_name'] !== 'holodeck-' . $id . '-' . $receipt['slot']
                || !is_string($receipt['recorded_at']) || !self::validHistoryTimestamp($receipt['recorded_at'])) {
                throw new RuntimeException('Invalid recorded Holodeck container receipt.');
            }
        }
        return $receipts;
    }

    public function resourceIntents(string $id): array
    {
        $this->assertReady();
        $this->assertRunId($id);
        $query = $this->db->prepare('SELECT id FROM holodeck_runs WHERE id = ?');
        $query->execute([$id]);
        if ($query->fetchColumn() === false) {
            throw new RuntimeException('Holodeck run not found.');
        }
        $query = $this->db->prepare(
            'SELECT slot, resource_name, created_at FROM holodeck_resource_intents WHERE run_id = ? ORDER BY slot LIMIT 4'
        );
        $query->execute([$id]);
        $intents = $query->fetchAll(PDO::FETCH_ASSOC);
        if (count($intents) > count(self::RESOURCE_SLOTS)) {
            throw new RuntimeException('Invalid recorded Holodeck resource intent.');
        }
        foreach ($intents as $intent) {
            if (!in_array($intent['slot'], self::RESOURCE_SLOTS, true)
                || $intent['resource_name'] !== 'holodeck-' . $id . '-' . $intent['slot']
                || !is_string($intent['created_at']) || !self::validHistoryTimestamp($intent['created_at'])) {
                throw new RuntimeException('Invalid recorded Holodeck resource intent.');
            }
        }
        return $intents;
    }

    public function nextQueued(string $environmentId): ?string
    {
        $this->assertReady();
        DatabaseIsolationInspector::assertProject($environmentId);
        $query = $this->db->prepare(
            "SELECT r.id, r.scenario_id, r.scenario_version, r.seed, r.parameters, r.created_at
             FROM holodeck_runs r
             WHERE BINARY r.environment_id = BINARY ? AND r.status = 'queued'
             AND NOT EXISTS (SELECT 1 FROM holodeck_stop_requests s WHERE s.run_id = r.id)
             ORDER BY r.created_at ASC, r.id ASC LIMIT 1"
        );
        $query->execute([$environmentId]);
        $run = $query->fetch(PDO::FETCH_ASSOC);
        if ($run === false) {
            return null;
        }
        if (!is_string($run['id']) || !preg_match('/^[a-f0-9]{32}$/D', $run['id'])
            || !is_string($run['created_at']) || !self::validHistoryTimestamp($run['created_at'])) {
            throw new RuntimeException('Invalid recorded Holodeck queued run.');
        }
        self::recordedScenario($run);
        return $run['id'];
    }

    public function read(string $id): array
    {
        return $this->readSnapshot($id, false);
    }

    public function readForWorker(string $id): array
    {
        return $this->readSnapshot($id, true);
    }

    private function readSnapshot(string $id, bool $includeParameters): array
    {
        $this->assertReady();
        $this->assertRunId($id);
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT id, scenario_id, scenario_version, seed, parameters, environment_id, initiated_by,
                        status, created_at, started_at, finished_at, failure_codes
                 FROM holodeck_runs WHERE id = ? FOR UPDATE'
            );
            $query->execute([$id]);
            $run = $query->fetch(PDO::FETCH_ASSOC);
            if (!$run) {
                throw new RuntimeException('Holodeck run not found.');
            }
            $definition = self::recordedScenario($run);
            unset($run['parameters']);
            $run['failure_codes'] = self::recordedFailureCodes($run);
            $query = $this->db->prepare(
                'SELECT requested_by, requested_at FROM holodeck_stop_requests WHERE run_id = ? FOR SHARE'
            );
            $query->execute([$id]);
            $request = $query->fetch(PDO::FETCH_ASSOC);
            $run['stop_request'] = $request === false ? null : self::recordedStopRequest($request);
            $steps = [];
            foreach ($definition['steps'] as $step) {
                $steps[$step['id']] = $step;
            }
            $query = $this->db->prepare(
                'SELECT sequence_number, occurred_at, step_id, event_type, status
                 FROM holodeck_events WHERE run_id = ? ORDER BY sequence_number LIMIT '
                 . (self::MAX_STEP_EVENTS + 1) . ' FOR SHARE'
            );
            $query->execute([$id]);
            $events = $query->fetchAll(PDO::FETCH_ASSOC);
            if (count($events) > self::MAX_STEP_EVENTS) {
                throw new RuntimeException('Holodeck run step event limit exceeded.');
            }
            foreach ($events as $index => &$event) {
                $event['sequence_number'] = (int) $event['sequence_number'];
                if ($event['sequence_number'] !== $index + 1
                    || !is_string($event['step_id'])
                    || !isset($steps[$event['step_id']])
                    || $event['event_type'] !== 'step'
                    || !in_array($event['status'], ['passed', 'failed'], true)) {
                    throw new RuntimeException('Invalid recorded Holodeck step event.');
                }
                $event['message'] = self::stepMessage($event['status']);
            }
            unset($event);
            $this->db->commit();
            $scenario = ['description' => $definition['description'], 'steps' => $definition['steps']];
            if ($includeParameters) {
                $scenario['parameters'] = $definition['parameters'];
            }
            return [
                'run' => $run,
                'scenario' => $scenario,
                'events' => $events,
            ];
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function history(int $limit = 20, ?array $before = null): array
    {
        $this->assertReady();
        if ($limit < 1 || $limit > self::MAX_HISTORY_PAGE_SIZE) {
            throw new InvalidArgumentException('Invalid Holodeck history page size.');
        }
        $bindings = [];
        $where = '';
        if ($before !== null) {
            $keys = array_keys($before);
            sort($keys);
            if ($keys !== ['created_at', 'id']
                || !is_string($before['id']) || !is_string($before['created_at'])
                || !preg_match('/^[a-f0-9]{32}$/D', $before['id'])
                || !self::validHistoryTimestamp($before['created_at'])) {
                throw new InvalidArgumentException('Invalid Holodeck history cursor.');
            }
            $where = 'WHERE r.created_at < ? OR (r.created_at = ? AND r.id < ?)';
            $bindings = [$before['created_at'], $before['created_at'], $before['id']];
        }
        $query = $this->db->prepare(
            'SELECT r.id, r.scenario_id, r.scenario_version, r.seed, r.parameters, r.environment_id, r.initiated_by,
                    r.status, r.created_at, r.started_at, r.finished_at, r.failure_codes, s.requested_by, s.requested_at
             FROM holodeck_runs r LEFT JOIN holodeck_stop_requests s ON s.run_id = r.id '
             . $where . ' ORDER BY r.created_at DESC, r.id DESC LIMIT ' . ($limit + 1)
        );
        $query->execute($bindings);
        $runs = $query->fetchAll(PDO::FETCH_ASSOC);
        $hasMore = count($runs) > $limit;
        if ($hasMore) {
            array_pop($runs);
        }
        foreach ($runs as &$run) {
            if (!is_string($run['id']) || !preg_match('/^[a-f0-9]{32}$/D', $run['id'])
                || !is_string($run['created_at']) || !self::validHistoryTimestamp($run['created_at'])
                || !in_array($run['status'], ['queued', 'running', 'passed', 'failed', 'cancelled', 'infrastructure_error'], true)) {
                throw new RuntimeException('Invalid recorded Holodeck run history.');
            }
            self::recordedScenario($run);
            unset($run['parameters']);
            $run['failure_codes'] = self::recordedFailureCodes($run);
            $request = ['requested_by' => $run['requested_by'], 'requested_at' => $run['requested_at']];
            unset($run['requested_by'], $run['requested_at']);
            $run['stop_request'] = $request['requested_by'] === null && $request['requested_at'] === null
                ? null : self::recordedStopRequest($request);
        }
        unset($run);
        $last = $hasMore ? $runs[count($runs) - 1] : null;
        return [
            'runs' => $runs,
            'next_cursor' => $last === null ? null : ['created_at' => $last['created_at'], 'id' => $last['id']],
        ];
    }

    public function recordStep(string $id, string $stepId, string $status, ?string $claim = null): int
    {
        $this->assertReady();
        $this->assertRunId($id);
        $this->assertClaim($claim);
        if (!in_array($status, ['passed', 'failed'], true)) {
            throw new InvalidArgumentException('Invalid Holodeck step status.');
        }

        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT scenario_id, scenario_version, seed, parameters, status, worker_claim FROM holodeck_runs WHERE id = ? FOR UPDATE'
            );
            $query->execute([$id]);
            $run = $query->fetch(PDO::FETCH_ASSOC);
            if (!$run || $run['status'] !== 'running' || $run['worker_claim'] !== $claim) {
                throw new RuntimeException('Holodeck run not found or not running.');
            }
            $scenario = self::recordedScenario($run);
            if (!in_array($stepId, array_column($scenario['steps'], 'id'), true)) {
                throw new InvalidArgumentException('Unknown Holodeck scenario step.');
            }
            $query = $this->db->prepare('SELECT COALESCE(MAX(sequence_number), 0) FROM holodeck_events WHERE run_id = ?');
            $query->execute([$id]);
            $sequence = (int) $query->fetchColumn() + 1;
            if ($sequence > self::MAX_STEP_EVENTS) {
                throw new RuntimeException('Holodeck run step event limit reached.');
            }
            $query = $this->db->prepare(
                "INSERT INTO holodeck_events
                 (id, run_id, sequence_number, occurred_at, step_id, event_type, status, message)
                 VALUES (?, ?, ?, UTC_TIMESTAMP(), ?, 'step', ?, ?)"
            );
            $query->execute([
                bin2hex(random_bytes(16)), $id, $sequence, $stepId, $status,
                self::stepMessage($status),
            ]);
            $this->db->commit();
            return $sequence;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    private function finishPassed(string $id, bool $cancelOnStop, ?string $claim): string
    {
        $this->assertReady();
        $this->assertRunId($id);
        $this->assertClaim($claim);
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT scenario_id, scenario_version, seed, parameters, status, worker_claim FROM holodeck_runs WHERE id = ? FOR UPDATE'
            );
            $query->execute([$id]);
            $run = $query->fetch(PDO::FETCH_ASSOC);
            if (!$run || $run['status'] !== 'running' || $run['worker_claim'] !== $claim) {
                throw new RuntimeException('Holodeck run not found or transition is no longer valid.');
            }
            $query = $this->db->prepare('SELECT run_id FROM holodeck_resource_intents WHERE run_id = ? LIMIT 1 FOR SHARE');
            $query->execute([$id]);
            if ($query->fetchColumn() !== false) {
                throw new RuntimeException('Holodeck resource cleanup cannot yet be verified.');
            }
            $query = $this->db->prepare('SELECT run_id FROM holodeck_stop_requests WHERE run_id = ? FOR SHARE');
            $query->execute([$id]);
            $stopped = $query->fetchColumn() !== false;
            if ($stopped && !$cancelOnStop) {
                throw new RuntimeException('Holodeck run cannot pass after a stop request.');
            }
            if (!$stopped) {
                $steps = array_column(self::recordedScenario($run)['steps'], 'id');
                $query = $this->db->prepare(
                    'SELECT sequence_number, step_id, event_type, status FROM holodeck_events
                     WHERE run_id = ? ORDER BY sequence_number LIMIT ' . (self::MAX_STEP_EVENTS + 1) . ' FOR SHARE'
                );
                $query->execute([$id]);
                $events = $query->fetchAll(PDO::FETCH_ASSOC);
                if ($steps === [] || count($events) !== count($steps)) {
                    throw new RuntimeException('Holodeck run cannot pass without all scenario steps.');
                }
                foreach ($events as $index => $event) {
                    if ((int) $event['sequence_number'] !== $index + 1
                        || $event['step_id'] !== $steps[$index]
                        || $event['event_type'] !== 'step' || $event['status'] !== 'passed') {
                        throw new RuntimeException('Holodeck run cannot pass with incomplete or failed scenario steps.');
                    }
                }
            }
            $status = $stopped ? 'cancelled' : 'passed';
            $query = $this->db->prepare(
                "UPDATE holodeck_runs SET status = ?, finished_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'running'"
            );
            $query->execute([$status, $id]);
            if ($query->rowCount() !== 1) {
                throw new RuntimeException('Holodeck run not found or transition is no longer valid.');
            }
            $this->db->commit();
            return $status;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    private static function recordedScenario(array $run): array
    {
        $parameters = json_decode($run['parameters'], false, 512, JSON_THROW_ON_ERROR);
        if (!$parameters instanceof stdClass) {
            throw new RuntimeException('Invalid recorded Holodeck scenario parameters.');
        }
        return ScenarioCatalog::get($run['scenario_id'], $run['scenario_version'], $run['seed'], (array) $parameters);
    }

    private static function recordedStopRequest(array $request): array
    {
        if (!is_string($request['requested_by']) || !preg_match('/^user:[1-9][0-9]*$/D', $request['requested_by'])
            || !is_string($request['requested_at']) || !self::validHistoryTimestamp($request['requested_at'])) {
            throw new RuntimeException('Invalid recorded Holodeck stop request.');
        }
        return $request;
    }

    private static function recordedFailureCodes(array $run): array
    {
        if ($run['failure_codes'] === null) {
            return [];
        }
        if ($run['status'] !== 'infrastructure_error' || !is_string($run['failure_codes'])) {
            throw new RuntimeException('Invalid recorded Holodeck worker failure codes.');
        }
        try {
            $codes = json_decode($run['failure_codes'], false, 3, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Invalid recorded Holodeck worker failure codes.', 0, $exception);
        }
        if (!is_array($codes) || !array_is_list($codes) || count($codes) < 1 || count($codes) > 2) {
            throw new RuntimeException('Invalid recorded Holodeck worker failure codes.');
        }
        $seen = [];
        foreach ($codes as $code) {
            if (!is_string($code) || HolodeckWorkerFailure::tryFrom($code) === null || in_array($code, $seen, true)) {
                throw new RuntimeException('Invalid recorded Holodeck worker failure codes.');
            }
            $seen[] = $code;
        }
        return $codes;
    }

    private function transition(string $id, array $from, string $status, ?string $claim = null): void
    {
        $this->assertReady();
        $this->assertRunId($id);
        $this->assertClaim($claim);
        $placeholders = implode(', ', array_fill(0, count($from), '?'));
        $timestampColumn = $status === 'running' ? 'started_at' : 'finished_at';
        $stopGuard = $status === 'running'
            ? ' AND NOT EXISTS (SELECT 1 FROM holodeck_stop_requests WHERE run_id = holodeck_runs.id)'
            : '';
        $resourceGuard = in_array($status, ['failed', 'cancelled'], true)
            ? ' AND NOT EXISTS (SELECT 1 FROM holodeck_resource_intents WHERE run_id = holodeck_runs.id)'
            : '';
        $statement = $this->db->prepare(
            "UPDATE holodeck_runs SET status = ?, {$timestampColumn} = UTC_TIMESTAMP()
             WHERE id = ? AND status IN ({$placeholders})
             AND (worker_claim = BINARY ? OR (worker_claim IS NULL AND ? IS NULL)){$stopGuard}{$resourceGuard}"
        );
        $statement->execute([$status, $id, ...$from, $claim, $claim]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('Holodeck run not found or transition is no longer valid.');
        }
    }

    private function assertReady(): void
    {
        $this->assertIdentity();
        if ($this->db->inTransaction() || !$this->db->getAttribute(PDO::ATTR_AUTOCOMMIT)) {
            throw new RuntimeException('Holodeck run recording requires autocommit and no active transaction.');
        }
    }

    private function assertIdentity(): void
    {
        if ($this->restrictedRecorder) {
            ResultsIdentity::assertRecorder($this->db);
        } else {
            ResultsIdentity::assertFixture($this->db);
        }
    }

    private function assertRunId(string $id): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new InvalidArgumentException('Invalid Holodeck run ID.');
        }
    }

    private function assertClaim(?string $claim, bool $requiredForRecorder = true): void
    {
        if ($claim !== null && !preg_match('/^[a-f0-9]{32}$/D', $claim)) {
            throw new InvalidArgumentException('Invalid Holodeck worker claim.');
        }
        if ($claim === null && $requiredForRecorder && $this->restrictedRecorder) {
            throw new RuntimeException('The Holodeck recorder requires a worker claim.');
        }
    }

    private static function validHistoryTimestamp(string $timestamp): bool
    {
        if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2}) ([0-9]{2}):([0-9]{2}):([0-9]{2})$/D', $timestamp, $parts)) {
            return false;
        }
        return (int) $parts[1] >= 1000 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            && (int) $parts[4] <= 23 && (int) $parts[5] <= 59 && (int) $parts[6] <= 59;
    }

    private static function stepMessage(string $status): string
    {
        return $status === 'passed' ? 'Step passed.' : 'Step failed.';
    }
}
