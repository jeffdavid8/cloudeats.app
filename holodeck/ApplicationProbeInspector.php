<?php

if (!defined('MB_RUNNING')) {
    exit;
}

require_once __DIR__ . '/ProbeInspection.php';

final class ApplicationProbeInspector
{
    public static function verify(
        string $project,
        string $containerId,
        string $imageId,
        array $container,
        array $bindSources
    ): void {
        ProbeInspection::verify(
            $project, $containerId, $imageId, $container, $bindSources, 'application',
            [
                '/probe/holodeck/ResultsDatabase.php',
                '/probe/holodeck/ResultsIdentity.php',
                '/probe/tests/fixtures/holodeck-results-connection-probe.php',
                '/probe/tests/fixtures/holodeck-application-probe.php',
                '/probe/tests/fixtures/holodeck-checkout-probe.php',
                '/probe/tests/fixtures/holodeck-http-checkout-probe.php',
                '/probe/tests/fixtures/holodeck-delivery-model-probe.php',
                '/probe/tests/fixtures/holodeck-delivery-api-worker.php',
                '/probe/tests/fixtures/holodeck-delivery-checkout-worker.php',
                '/probe/tests/fixtures/holodeck-vault-canary.php',
                '/probe/tests/fixtures/holodeck-stripe-canary.php',
                '/probe/vendor',
            ],
            '/run/holodeck-imitation', 'imitation-socket',
            [
                '/run/holodeck/storage' => 'uid=65534,gid=65534,mode=0700,size=64m',
                '/tmp' => 'mode=1777,size=16m',
            ]
        );
    }
}
