<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/ProbeInspection.php';

final class RecorderProbeInspector
{
    public static function verify(
        string $project,
        string $containerId,
        string $imageId,
        array $container,
        array $bindSources
    ): void {
        ProbeInspection::verify(
            $project, $containerId, $imageId, $container, $bindSources, 'recorder',
            [
                '/probe/html/includes/classes/DatabaseMigrationRunner.class.php',
                '/probe/html/includes/classes/HolodeckDatabase.class.php',
                '/probe/html/includes/classes/HolodeckSocket.class.php',
                '/probe/holodeck/DatabaseGrantInspector.php',
                '/probe/holodeck/DatabaseIsolationInspector.php',
                '/probe/holodeck/ImitationDatabase.php',
                '/probe/holodeck/ResultsDatabase.php',
                '/probe/holodeck/ResultsIdentity.php',
                '/probe/holodeck/ResultsSchema.php',
                '/probe/holodeck/RunStore.php',
                '/probe/holodeck/ScenarioCatalog.php',
                '/probe/holodeck/WalkInFixture.php',
                '/probe/holodeck/WorkerContracts.php',
                '/probe/holodeck/WorkerCycle.php',
                '/probe/holodeck/WorkerLifecycle.php',
                '/probe/holodeck/WorkerRunStore.php',
                '/probe/tests/fixtures/holodeck-results-connection-probe.php',
                '/probe/tests/fixtures/holodeck-imitation-socket-probe.php',
                '/probe/tests/fixtures/holodeck-run-store-probe.php',
                '/probe/tests/fixtures/holodeck-run-read-probe.php',
                '/probe/tests/fixtures/holodeck-run-history-probe.php',
                '/probe/tests/fixtures/holodeck-checkpoint-recorder-probe.php',
                '/probe/tests/fixtures/holodeck-checkpoint-recording.php',
                '/probe/tests/fixtures/holodeck-recorder-grants-probe.php',
                '/probe/tests/fixtures/holodeck-event-worker.php',
                '/probe/tests/fixtures/holodeck-worker-lifecycle-probe.php',
                '/probe/tests/fixtures/holodeck-worker-process-mysql-probe.php',
                '/probe/tests/fixtures/holodeck-worker-process-runtime.php',
                '/probe/tests/fixtures/holodeck-worker-process-child.php',
            ],
            '/var/run/holodeck-results', 'results-socket',
            ['/tmp' => 'mode=1777,size=16m']
        );
    }

    public static function verifyRestricted(
        string $project,
        string $containerId,
        string $imageId,
        array $container,
        array $bindSources
    ): void {
        ProbeInspection::verify(
            $project, $containerId, $imageId, $container, $bindSources, 'restricted recorder',
            [
                '/probe/holodeck/DatabaseGrantInspector.php',
                '/probe/holodeck/DatabaseIsolationInspector.php',
                '/probe/holodeck/ImitationDatabase.php',
                '/probe/holodeck/ResultsIdentity.php',
                '/probe/holodeck/RunStore.php',
                '/probe/holodeck/WorkerContracts.php',
                '/probe/holodeck/ScenarioCatalog.php',
                '/probe/holodeck/WalkInFixture.php',
                '/probe/tests/fixtures/holodeck-restricted-recorder-probe.php',
                '/probe/tests/fixtures/holodeck-restricted-checkpoint-probe.php',
                '/probe/tests/fixtures/holodeck-checkpoint-recording.php',
            ],
            '/var/run/holodeck-results', 'results-socket',
            ['/tmp' => 'mode=1777,size=16m']
        );
    }
}
