<?php
if (!defined('MB_RUNNING')) {
    exit;
}
require_once dirname(__DIR__, 4) . '/holodeck/ScenarioCatalog.php';
require_once dirname(__DIR__, 4) . '/holodeck/WorkerContracts.php';
$holodeckScenario = ScenarioCatalog::get('walk-in-cash', '1', 'walk-in-cash-v1', []);
$holodeckEscape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<div class="row">
    <div class="col s12">
        <div class="card">
            <div class="card-content">
                <span class="card-title"><i class="material-icons left">science</i>Holodeck preview</span>
                <div class="card-panel amber lighten-4">
                    <strong>Simulation preview only.</strong> Starting and stopping Holodeck runs from the
                    admin interface is not available yet. This page does not connect to a database or start a test.
                </div>
                <h5>Planned scenario: <?= $holodeckEscape($holodeckScenario['id']) ?></h5>
                <p><?= $holodeckEscape($holodeckScenario['description']) ?>
                    Version <?= $holodeckEscape($holodeckScenario['version']) ?>;
                    seed <code><?= $holodeckEscape($holodeckScenario['seed']) ?></code>;
                    no configurable parameters.</p>
                <p>These are planned actions and expected outcomes, not recorded results.
                    The planned <?= (int) $holodeckScenario['max_runtime_seconds'] ?>-second runtime limit and
                    run-owned cleanup are not yet enforced by a scenario runner.</p>
                <ol>
                    <?php foreach ($holodeckScenario['steps'] as $step): ?>
                        <li>
                            <strong><?= $holodeckEscape($step['action']) ?></strong>
                            <ul class="browser-default">
                                <?php foreach ($step['expected'] as $expectation): ?>
                                    <li><?= $holodeckEscape($expectation) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <p>CLI description: <code>php cmd/holodeck.php --describe-scenario</code> (read-only JSON).</p>
                <p>The available developer preview exercises a synthetic cash walk-in checkout, kitchen
                    acceptance, readiness, and handoff in disposable Docker resources. It also checks
                    synthetic online checkout, delivery order persistence, and courier API
                    authorization, state transitions, courier acceptance contention, and
                    duplicate completion contention,
                    using test doubles. These API checks
                    use isolated CLI workers, not real settlement. The mixed-mode journey uses a
                    checkout-created order for HTTP merchant confirmation and readiness, including
                    session and CSRF checks, then tests courier completion in a CLI worker.
                    Synthetic confirmation is guarded against real payment actions.</p>
                <p>From the project directory on a machine with Docker, PHP, Composer dependencies, and
                    the required local Docker images, run:</p>
                <p><code>php cmd/holodeck.php --check-preview</code>
                    <button class="btn-flat holodeck-copy-command" type="button"
                        data-command="php cmd/holodeck.php --check-preview">Copy readiness command</button></p>
                <p>This read-only command checks common prerequisites on the machine where you run it.
                    It does not start containers or prove isolation.</p>
                <p><code>php cmd/holodeck.php --check-local-target</code>
                    <button class="btn-flat holodeck-copy-command" type="button"
                        data-command="php cmd/holodeck.php --check-local-target">Copy Docker target check</button></p>
                <p>This separate read-only diagnostic checks for a supported local-looking Docker endpoint
                    and compares the daemon identity during the check. It cannot authenticate the daemon
                    or prove isolation or future target stability. It does not approve or change the preview target.</p>
                <p><code>php cmd/holodeck.php --run-preview</code>
                    <button class="btn-flat holodeck-copy-command" type="button"
                        data-command="php cmd/holodeck.php --run-preview">Copy preview command</button></p>
                <p>The walk-in test uses the current Docker context and normally removes its temporary project,
                    containers, and volumes. It checks for named or labeled leftovers after cleanup.
                    An interruption or Docker failure may require manual investigation and cleanup.
                    It does not verify real payments or notifications or establish a production safety gate.</p>
                <p>For a faster check while developing, run the worker, scenario and safety assertion
                    unit tests. This uses a fixed test child, but no Docker or actual scenario:</p>
                <p><code>php cmd/holodeck.php --quick-check</code>
                    <button class="btn-flat holodeck-copy-command" type="button"
                        data-command="php cmd/holodeck.php --quick-check">Copy quick check</button></p>
                <p>A faster checkout-only check for sandbox online orders with manual delivery uses
                    PHP, SQLite, Composer dependencies, and test doubles. It does not run the courier workflow:</p>
                <p><code>php cmd/holodeck.php --delivery-checkout</code>
                    <button class="btn-flat holodeck-copy-command" type="button"
                        data-command="php cmd/holodeck.php --delivery-checkout">Copy checkout command</button></p>
                <p id="holodeck-copy-status" role="status" aria-live="polite"></p>
                <p>The Docker preview prints its disposable project name and coarse test phases in the terminal.
                    These commands do not create a persistent simulation run or provide live run events.</p>
                <h5>Worker failure reference</h5>
                <p>These are descriptions of planned worker failure codes, not results from a run.
                    A code identifies the failed operation, not its root cause. A missing code does not mean
                    cleanup succeeded. Runs and history are not available here yet.</p>
                <p>Before any cleanup or retry, verify the affected resources and their ownership.
                    Never remove resources based on a project name alone; ask an operator to investigate
                    if ownership or the outcome is uncertain.</p>
                <div style="overflow-x: auto;">
                    <table class="striped">
                        <caption class="left-align">Possible infrastructure failure codes</caption>
                        <thead>
                            <tr><th scope="col">Code</th><th scope="col">Meaning</th><th scope="col">Investigation</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach (HolodeckWorkerFailure::cases() as $failure): $guidance = $failure->guidance(); ?>
                                <tr>
                                    <th scope="row"><code><?= $holodeckEscape($failure->value) ?></code></th>
                                    <td><strong><?= $holodeckEscape($guidance['label']) ?>:</strong>
                                        <?= $holodeckEscape($guidance['description']) ?></td>
                                    <td><?= $holodeckEscape($guidance['action']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p>CLI reference: <code>php cmd/holodeck.php --explain-worker-failures</code> (read-only JSON)
                    <button class="btn-flat holodeck-copy-command" type="button"
                        data-command="php cmd/holodeck.php --explain-worker-failures">Copy reference command</button></p>
                <a href="?app=admin&amp;p=phpunit-tests">Back to PHPUnit test management</a>
            </div>
        </div>
        <script>
        document.querySelectorAll('.holodeck-copy-command').forEach(function (button) {
            button.addEventListener('click', function () {
                const status = document.getElementById('holodeck-copy-status');
                if (!navigator.clipboard || !navigator.clipboard.writeText) {
                    status.textContent = 'Clipboard access is unavailable. Select and copy the command above.';
                    return;
                }
                navigator.clipboard.writeText(button.dataset.command).then(function () {
                    status.textContent = 'Command copied. Run it in a terminal in the project directory.';
                }).catch(function () {
                    status.textContent = 'Copy failed. Select and copy the command above.';
                });
            });
        });
        </script>
    </div>
</div>
