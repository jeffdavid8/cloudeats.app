<?php

if (!defined('MB_RUNNING')) {
    exit;
}

interface HolodeckWorkerStore
{
    public function read(string $id): array;
    public function start(string $id): void;
    public function stopRequested(string $id): bool;
    public function recordStep(string $id, string $stepId, string $status): int;
    public function finish(string $id, string $status): void;
    public function finishAfterCleanup(string $id): string;
    public function finishInfrastructureError(string $id, array $failures): void;
}

interface HolodeckWorkerQueue extends HolodeckWorkerStore
{
    public function nextQueued(): ?string;
}

interface HolodeckWorkerRuntime
{
    public function beginStep(string $stepId): void;
    public function pollStep(): HolodeckStepState;
    public function quiesce(): void;
    public function cleanup(): void;
}

enum HolodeckStepState
{
    case Running;
    case Passed;
    case Failed;
}

enum HolodeckWorkerFailure: string
{
    case Clock = 'clock';
    case StopCheck = 'stop_check';
    case StepStart = 'step_start';
    case StepPoll = 'step_poll';
    case StepRecord = 'step_record';
    case Wait = 'wait';
    case Timeout = 'timeout';
    case Quiesce = 'quiesce';
    case Cleanup = 'cleanup';

    public function guidance(): array
    {
        return match ($this) {
            self::Clock => [
                'label' => 'Clock',
                'description' => 'The worker could not read the clock used to check its deadline.',
                'action' => 'Investigate the worker clock and runtime health before retrying.',
            ],
            self::StopCheck => [
                'label' => 'Stop check',
                'description' => 'The worker could not check whether a stop was requested.',
                'action' => 'Investigate the results connection and worker health; do not assume the work stopped.',
            ],
            self::StepStart => [
                'label' => 'Step start',
                'description' => 'The worker encountered an error while starting a scenario step.',
                'action' => 'Investigate the isolated runtime and affected step; do not assume the step did not start.',
            ],
            self::StepPoll => [
                'label' => 'Step status',
                'description' => 'The worker could not check a scenario step for completion.',
                'action' => 'Investigate the isolated runtime and the affected step; do not assume the work stopped.',
            ],
            self::StepRecord => [
                'label' => 'Step recording',
                'description' => 'The worker could not record a step result.',
                'action' => 'Investigate the results connection and recorded run state before retrying.',
            ],
            self::Wait => [
                'label' => 'Polling wait',
                'description' => 'The worker could not wait between step status checks.',
                'action' => 'Investigate the worker runtime and its scheduling before retrying.',
            ],
            self::Timeout => [
                'label' => 'Execution timeout',
                'description' => 'The worker detected that the scenario execution deadline was reached.',
                'action' => 'Investigate the isolated runtime and step progress; a timeout alone does not stop work.',
            ],
            self::Quiesce => [
                'label' => 'Stopping work',
                'description' => 'The worker could not confirm that its work had stopped.',
                'action' => 'Investigate the owned processes and resources; cleanup was not confirmed.',
            ],
            self::Cleanup => [
                'label' => 'Cleanup',
                'description' => 'The worker could not confirm cleanup of its resources.',
                'action' => 'Investigate the owned resources and cleanup failure before retrying.',
            ],
        };
    }
}
