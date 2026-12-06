# Holodeck: platform simulation plan

## Goal

Holodeck will let administrators run repeatable, isolated simulations of
customer and merchant activity before launch. It will report what happened,
what was expected, and where a workflow failed. The first release focuses on
Neighborhub checkout and kitchen workflows; it is not a production traffic
generator, a replacement for security review, or proof that real payments work.

**Status:** Implementation started with the separate Holodeck results schema,
isolated database Compose configuration, an opt-in application connection
to the imitation database and dedicated storage root, and an internal
socket-only results connection. An imitation-schema
initializer, a results-schema initializer, a synthetic walk-in fixture
seeder, and a descriptive first scenario definition are implemented as internal
components. An internal run lifecycle store, a database-container inspection
component, and a read-only Docker inspection collector are available, but no
scenario runner, full isolated application, complete runtime safety gate, or
interface exists yet. The migration has not been applied to any shared database.
The results migration lives outside the application migration directories and
is not registered with `cmd/migrate.php`; a safe results-database provisioning
and operator entry point is still required. No actual simulation run has been recorded yet.

The schema foundation is checked with
`php vendor/bin/phpunit tests/Unit/HolodeckResultsMigrationTest.php`.
`tests/Integration/HolodeckResultsMySqlMigrationTest.php` additionally exercises
the migration against an explicitly supplied empty, disposable MySQL database
named `holodeck_test_*`; never point it at a shared database.

### Runnable developer preview

For quick iteration, `php cmd/holodeck.php --quick-check` runs focused worker
lifecycle, fixed-child process, scenario catalog, walk-in assertion and request
policy unit tests without Docker. It requires the Composer development
dependencies and PDO SQLite, fails on skipped tests, and does not execute the
actual scenario, MySQL checks, provider canaries, or cleanup verification. Use
the Docker preview below at integration milestones; the quick check is not an
isolation gate or substitute for it. The admin preview provides a copy button;
it does not run this command from the web application.

Run `php cmd/holodeck.php --check-preview` on the machine that will run the
preview to check common PHP and test files, Docker Compose, the current Docker
daemon's container OS, and local `mysql:8.0` and `php:8-cli` image availability.
It performs read-only Docker queries, does not pull images or create containers,
and returns a nonzero exit code for failed checks. It is not exhaustive and
does not validate image provenance, build capability, writable bind mounts,
resource availability, or isolation. It contacts the currently configured
Docker context, which may be remote; it does not identify or approve that target.

`php cmd/holodeck.php --check-local-target` is a separate, read-only diagnostic
for the intended local worker host. It rejects Docker host, context, TLS,
configuration and API-version environment overrides; then inspects the active
context and accepts only Docker Desktop's Linux named pipe on Windows or
`unix:///var/run/docker.sock` on Linux. It uses that fixed endpoint for two
read-only daemon-info queries, requiring a stable nonempty ID and Linux OS,
and rechecks the context and endpoint between queries. It refuses other
endpoints, including TCP, SSH, custom sockets and macOS, even if they are
legitimate local setups. Adjust the environment or context on the dedicated
host before using it; it does not alter either one.

This is not a trusted-worker safety gate or authorization to launch or remove
resources. A local-looking socket or pipe can be a proxy, daemon IDs can be
copied or spoofed, configuration may change between checks, and neither the
Docker executable nor the socket peer is authenticated. The check does not
establish that the daemon is dedicated, inspect images or mounts, prove data
isolation, or validate provider fakes. The existing `--run-preview` still uses
the current Docker context independently and does not enforce this diagnostic.
The eventual worker must independently bind and verify its trusted target and
other required safeguards for every operation.

From the project directory, `php cmd/holodeck.php --run-preview` runs the
existing opt-in disposable Docker integration test for the synthetic walk-in
checkout and kitchen flow and the online delivery journey. It requires PHP and Composer dependencies, a working
Docker context with Docker Compose, and locally available `mysql:8.0` and
`php:8-cli` images. The command uses the current Docker context and cannot
accept a target, shell command, or database connection from its arguments.
It streams PHPUnit output and coarse test phases to the terminal, reports the
randomly named disposable project before starting containers, returns a nonzero
exit status for a failed or skipped test, and normally removes that project,
volumes, and test images. The project name helps an operator investigate
leftovers in the same Docker context; do not treat it alone as proof that any
resource is safe to remove. After the Compose cleanup command, read-only Docker
queries check for remaining project-named or project-labeled containers and
volumes and the two probe image tags. Any detected leftovers or failed
inspection fail the test and require operator investigation; no additional
resources are removed by this verification. This point-in-time check does not
verify Docker's underlying disk usage, untagged images or BuildKit cache, and
cannot prove ownership, removal of resources without these names or labels,
or protection against later changes.
Interruption or Docker failure may require inspecting and manually cleaning up
that test's resources; do not remove unrelated resources.

The admin-only Holodeck preview page provides copy buttons for the test and readiness commands;
the operator runs them in a terminal in the project directory. Clipboard access
requires browser support and permission; the commands can also be selected
and copied manually. The page does not run
Docker, connect to the results database, or offer start/stop controls. This
preview is a test harness, not a persistent scenario runner, real payment or
notification test, or a complete safety boundary.

The admin preview also lists the prototype worker's failure codes, meanings,
and cautious investigation guidance. The same static reference is available
as read-only JSON with `php cmd/holodeck.php --explain-worker-failures`.
Neither reference connects to the results database or displays actual runs;
missing codes do not indicate that cleanup succeeded. Resource names alone
are not proof of ownership and must not be used as permission to remove them.

`php cmd/holodeck.php --delivery-checkout` is a faster checkout-only test
for a synthetic sandbox merchant with manual delivery. It checks server
product prices, the actual delivery-fee calculation, the sandbox checkout
context, and the delivery fields passed from that context to order creation.
The checkout now preserves storefront delivery notes in the pending order.
The test uses SQLite and
test doubles for merchant, customer and order persistence; it does not
perform an end-to-end delivery or prove that no real integrations can be
called. Current delivery acceptance is initiated by a registered courier;
merchant assignment to in-house staff has not been demonstrated by this test
and requires further product and isolation work.

The Docker preview additionally creates a synthetic manual-delivery checkout
through the real checkout API in a CLI worker, transfers its resulting session
to the checkout-success action, and exercises the order model against the
migrated imitation MySQL database. It verifies catalog pricing, customer
address persistence, the local sandbox checkout URL, order and item persistence,
instructions, merchant API confirmation and readiness, courier self-acceptance, delivery
completion, and rejection of early or repeated transitions. The test supplies
synthetic customer and courier records. Checkout uses the real customer, menu
and order models, while merchant lookup/status and reporting are test doubles.
The checkout worker reads sandbox mode and delivery mode from the synthetic
merchant and uses a throwing Stripe double. The same test exercises the real delivery API handlers in isolated
CLI workers with synthetic sessions and real order and courier models. It
checks authentication and courier assignment rejections, courier acceptance,
completion, repeated requests and the delivery count. A throwing Vault double
ensures sandbox completion does not invoke settlement. These workers invoke
the API directly and do not test HTTP routing or CSRF. A mixed-mode journey
creates an order using the checkout API and checkout-success action in CLI
workers, then exercises merchant confirmation and readiness over loopback HTTP
using that same order, followed by courier acceptance and completion in CLI
workers. The merchant HTTP portion checks kitchen queue cards, CSRF, staff
authorization, and rejection of an order carrying a payment intent. Checkout
and courier actions remain blocked by Holodeck's route allowlist. The merchant
HTTP check also runs under the existing Stripe and Vault canaries; the CLI
workers use their own test doubles. This is not a continuous HTTP workflow.
Separately, the delivery API probe holds the synthetic ready order's database
row lock until two registered courier workers are both waiting to accept it.
After releasing the lock, it verifies one acceptance, one conflict, the
persisted winner, and completion and delivery counts for the winning courier.
It then blocks two completion requests from the assigned courier on the same
row until both reach the update, verifying exactly one success and one rejected
duplicate, one delivered order and one increment to the courier's delivery
count. Currently the rejected completion returns HTTP 500 rather than a
conflict response; this preview verifies existing behavior.
This tests contention in the CLI API workers, not concurrent HTTP requests or
merchant assignment. Real notifications and settlement are not tested. No merchant assignment to in-house staff is
implied, and this is not a recorded Holodeck run or a complete safety boundary.

The merchant API checks reject non-staff access and premature readiness.
Holodeck confirmation now permits only a pending online manual-delivery order
with a customer, sandbox order and merchant, and no Stripe payment intent.
One guarded database update checks these conditions together and the Holodeck
confirmation branch never captures funds or deposits to Vault. The preview
tests rejection of altered conditions and repeat confirmation. This is a
narrow exception to the previous online-confirmation block, not permission to
call checkout or courier routes through Holodeck's HTTP allowlist. Outside
Holodeck, sandbox order confirmation also skips Stripe capture and Vault
deposits; unit tests use payment doubles to check sandbox and ordinary
non-sandbox behavior.

### Database isolation foundation

`holodeck/compose.yaml` defines separate imitation and results MySQL instances.
Each uses its own project-scoped data and Unix-socket volumes, has no published
ports, and runs with Docker networking disabled. The fixed database passwords
are synthetic fixture-only values, not production credentials. Results can
persist across imitation resets because the databases do not share data volumes.

The application and result migrations are **not** applied automatically by this configuration,
and no application or scenario can be run with it yet. In particular, do not
attach the ordinary application container or mount shared storage, configuration,
credentials, or the Docker socket. In `HOLODECK_INSTANCE=1` mode, the application
uses only the fixed `/var/run/holodeck-imitation/mysqld.sock` imitation-database socket,
regardless of request host or ordinary database settings. An absent socket,
non-socket path, or invalid mode fails explicitly without falling back to the
development or production database.

The imitation socket previously used `/var/run/holodeck/mysqld.sock`; any
experimental provisioning using that path must be updated. The separate
`holodeck-imitation` socket directory avoids overlapping the storage root:
on typical Linux images `/var/run` aliases `/run`, so the previous socket
directory was the parent of `/run/holodeck/storage`.

The connection mode alone does not establish isolation: the eventual application
container must have networking disabled, receive only the dedicated imitation
socket, use isolated storage and synthetic data, and reject real integrations.
Do not set the mode in the ordinary application container or treat it as a
per-run safety gate. No application service is provided yet; external-service
fakes and independent runtime verification remain required.

### Imitation schema initialization

The internal `holodeck/DatabaseIsolationInspector.php` checks Docker container
and volume inspection data for both databases: project and service labels,
running and healthy state, network mode, published ports, privileges, and
project-owned local data and socket volumes. It also requires private IPC and
cgroup namespaces, default PID, UTS and user-namespace settings, and no
additional device requests, inherited volumes, security options or sysctls.
Missing inspection fields fail closed; this deliberately conservative contract
can reject hosts whose Docker defaults differ, and does not prove that the
daemon itself uses user namespace remapping. Automated tests run it against
actual disposable containers before exercising the schema initializer, and
also verify rejection of altered inspection data.

`holodeck/DockerDatabaseInspection.php` collects fresh, read-only inspection
data using fixed Docker CLI operations and passes it to the inspector. It
requires exactly one matching container per database, checks their IDs and
retrieves only fields needed by the inspector. For the current database-only
setup, it checks that each data and socket volume has exactly its own database
container as a Docker-listed consumer, including created and stopped containers;
read-only mounts are not exempt. This deliberately rejects any application or
worker, even with matching project labels. Supporting them later requires
independently verified container identities and explicit mount rules, not a
caller-supplied list of trusted IDs. The collector uses the caller's Docker
CLI and context, so those must be trusted. The collector does not start,
stop, modify, or remove resources; it is an internal component, not a command
or an authorization mechanism.

This is only the database portion of the future gate. It does not authenticate
its caller, prevent concurrent Docker changes, verify access through host
paths, inspect an application or worker, or verify
external-service fakes. Docker listings are point-in-time observations and
cannot prevent access outside Docker's named-volume tracking. A trusted
orchestrator must control the Docker context, handle changes between inspection
and execution, and enforce the remaining boundaries. Passing this check does
not authorize initialization or runs.

`holodeck/DatabaseGrantInspector.php` is a separate internal, read-only
point-in-time check for each connected database account. It requires the
selected schema and exact fixture account, no active or mandatory roles,
disabled MySQL `partial_revokes`, and
exactly the MySQL 8 grants provisioned by this Compose setup: global USAGE and
ALL PRIVILEGES on the schema with its underscore escaped. It rejects additional
or differently formatted grants, including role assignments, wildcard schema
grants, other scopes, and grant options. The broad schema privileges are needed
for current migration tests; they are not a least-privilege application account.
The disposable integration probe adds and revokes global, other-schema,
table, role and wildcard grants on both instances to test rejection.

This inspection is not wired into initialization or a runner and does not
authorize either. It cannot verify server or socket ownership, other accounts,
stored-object behavior, or prevent grants from changing after inspection.
Unexpected MySQL versions or grant formats can fail closed. A trusted
orchestrator must independently establish the full boundary and control
provisioning and changes throughout execution.

`holodeck/DatabaseObjectInspector.php` is another internal, read-only
point-in-time check. After checking the account's exact grants, it requires
zero views, triggers, stored routines and scheduled events visible in the
selected schema. The currently migrated imitation and results schemas contain
none. Disposable tests create each object type using the isolated root account,
including both procedures and functions, and verify rejection and removal.
Future migrations that intentionally add these objects need an explicit,
reviewed contract rather than silently bypassing this check.

This only inspects the selected schema with the checked account's metadata
visibility; it does not inspect other schemas, server-level code or plugins,
table content, or behavior of ordinary SQL. Account and object checks are
separate queries and cannot prevent concurrent changes. It is not wired into
initialization or a runner and is not a safety gate.

`holodeck/ImitationSchema.php` uses the existing migration runner to apply
Admin, Stitch, and Neighborhub migrations in dependency order. It checks the
MySQL database, PDO exception mode, and authenticated account before invoking the runner, checks
migration files and recorded checksums, and supports repeat invocation. It does
not create the database, import backups, seed data, or touch the results schema.
The imitation connection explicitly enables PDO exception mode; fixture seeding
also rejects non-throwing modes before reading or writing fixture data. The
disposable MySQL probe checks both silent and warning modes for both operations
and verifies the rejected attempts leave the empty schema untouched.

Database and account names are not an isolation boundary. The initializer is
an internal component, **not an operator command**: do not invoke it against
an unverified instance. A future provisioning command must first independently
verify Docker's network, socket mounts, and resource ownership and fail closed;
no such command or admin control is provided yet. MySQL DDL may commit
implicitly, so a failed migration can leave partial schema changes; report the
failure and inspect the isolated database before retrying.

### Results schema initialization

The internal `holodeck/ResultsDatabase.php` connects only through
`/var/run/holodeck-results/mysqld.sock`, using the fixture-only results account
and PDO exception mode. It rejects missing, non-socket, or symlink socket paths,
verifies the selected database and authenticated account, and does not fall
back to the application's database settings. The imitation connection uses the
same socket-path checks. These checks do not prove the socket's ownership or
isolation; a trusted orchestrator must verify the container and mount.

The internal `holodeck/ResultsSchema.php` uses the migration runner for the
separate results schema. It requires PDO exception mode and the
`holodeck_results` MySQL database and account, checks migration files and
checksums, and supports repeat invocation without clearing recorded results.
The disposable Docker integration test checks identity and unsafe error-mode
rejection, refusal of an untracked baseline table, repeat migration and data
preservation, checksum rejection, and separation from the imitation database.

Names and account checks are not an isolation boundary. This component is not
an operator command and must not be used until a trusted orchestrator verifies
the entire isolated environment and controls provisioning. MySQL DDL may commit
implicitly; a failed migration can leave a partial schema that requires
inspection before retrying.

### Run lifecycle recording

The first intended deployment target is a dedicated Linux VM on the local
computer, with its own Docker daemon and a separate trusted worker. The
current Docker Desktop daemon also serves the development environment and is
not the dedicated target. The ordinary web application must not receive a
Docker socket; deployment-specific authorization and isolation checks are
still required. Cloud deployment remains a separate future design.

The VM boundary is not provisioned or verified yet. Before enabling real runs,
the deployment must independently establish and recheck all of the following:

- The worker reaches the intended VM and daemon through an authenticated,
  fixed deployment configuration; mutable context names, daemon IDs, socket
  paths and labels alone are not authentication. Any remote management channel
  must verify its host identity. Refuse ambiguous, changed or inaccessible
  targets, including the shared development daemon.
- The VM has no mounts, credentials or network access that would give a
  scenario access to shared application databases, storage or real providers.
  The worker's control access is separate from the networkless application and
  imitation database, and a VM firewall or equivalent independent restriction
  protects the boundary even when application configuration is wrong.
- A run records its resource intent before creation and must capture an
  unambiguous creation result. Resource identities, isolated configuration and
  consumers must be verified against trusted deployment state before use.
  Names, labels and the current fixture receipts alone do not prove ownership.
- A separate supervisor enforces execution and teardown deadlines, ensures
  stale workers cannot continue to create or use resources during recovery,
  and proves run-owned processes and resources are quiescent before cleanup.
  Lost responses, VM restarts and crashes need explicit reconciliation rather
  than automatic retry or a successful result.
- Results persist independently of the disposable scenario environment.
  The control channel and results store need authenticated and authorized
  callers with narrowly scoped privileges. Existing fixture accounts and
  broad table grants are not a production authorization design.

These are deployment requirements, not implemented checks. No VM, firewall,
control channel or production worker has been created or configured yet.

The disposable fixture recorder no longer has INSERT permission on
`holodeck_runs`, and `RunStore::queue()` rejects the recorder account. Test
queue requests are created by the separate fixture owner before the restricted
recorder processes them. The disposable MySQL probes verify both the
application-level rejection and direct SQL denial, as well as rejection of an
expanded INSERT grant. This prevents that fixture account from directly
inserting run rows; it is not an authenticated user-facing queue interface.
The fixture grants limit run UPDATE to status, timestamps, failure codes and
the claim marker, preventing direct changes to scenario, environment, user,
creation time or ID. Restricted `RunStore` writes also require a claim rather
than accepting legacy unclaimed runs; stop-request reads remain unscoped.
The fixture probes exercise unclaimed write rejection, allowed claimed
lifecycle and contention, and direct SQL denial of metadata changes.
The recorder can still read and rewrite claims and status directly, and can
insert events and resource records without the PHP guards. These checks are
not a trusted worker authorization boundary or safe for deployment. No grants
were changed on any shared database.

The internal `holodeck/RunStore.php` records an allowlisted scenario, fixed
seed and parameters, Holodeck project identifier, initiating numeric user ID,
random run ID, UTC timestamps, and lifecycle status in the results database.
It atomically claims queued runs and permits terminal transitions only from
appropriate states. Cancellation and infrastructure errors may also be
recorded before a run starts. Repeated, stale, and invalid transitions raise
errors rather than overwriting terminal results. Each operation checks the
results database identity and requires autocommit with no active transaction.

The store also records bounded step events for running runs: it validates each
step against the recorded, allowlisted scenario, serializes writes against the
run row, assigns sequence numbers, and limits runs to 100 events. Event
messages are fixed and contain no caller-provided diagnostics; expected and
actual values are not yet recorded. Concurrent transitions and event writes
are serialized, and events cannot be added once a run finishes.
The results schema also has an internal, durable stop-request record.
`RunStore::requestStop()` records the first requesting numeric user ID and
UTC time for an active run under the run-row lock; repeated requests are
idempotent and do not replace the original requester. `stopRequested()` lets
the restricted recorder observe the request, while that account cannot insert
one. The disposable MySQL test also blocks two concurrent requesters at the
same run lock and verifies one insertion and preservation of its requester.
A stop request does not itself stop a process, change run status, or
verify cleanup. A request that wins the run-row lock prevents a queued run
from starting and prevents a subsequent `passed` transition; a terminal
transition that wins first prevents a new request. For a claimed run,
`cancelled` still requires a trusted future worker to stop and clean up its
owned resources before recording it: the store cannot prove this. Neither
method authenticates or authorizes callers; there is no stop API, worker
polling, automatic crash recovery, or admin stop control yet.

The internal `recoveryCandidates()` provides a bounded, oldest-first,
environment-specific read-only list of running runs, infrastructure errors,
and queued runs with stop requests. It includes sanitized IDs, status,
timestamps and stop metadata, but never claim markers. A candidate is not
proof that a worker crashed or that cleanup is needed or safe; a live worker
or already-cleaned infrastructure error can appear. Pagination is not a
consistent snapshot across requests, and concurrent transitions can change
the list. Callers must inspect the current state again before any action.
The query can scan history; indexing and retention remain future work.

The fixture-owner-only `cancelStoppedQueued()` resolves a stopped run only
when its row is still queued and has no claim, start/finish time, failure code,
or recorded events. It holds the same run-row lock used by claims and stop
requests, validates and preserves the original stop request, and atomically
records cancellation. Stale or repeated attempts fail explicitly. A worker
that claims first cannot be resolved this way, even after it crashes. This
guarantee assumes cooperating code creates runtime resources only after the
claim; direct SQL and legacy paths can violate that assumption. The account
check is not caller authorization and the restricted recorder's broad grants
can bypass it. A lost commit response requires inspection, not blind retry.
There is no UI or automatic recovery action. The disposable MySQL test checks
negative cases, pagination, a stale claim, and a separate fixed test process
terminated after claiming. It does not prove process-tree cleanup, Docker
resource ownership, fencing, or recovery of an actual scenario.

`RunStore::nextQueued()` and its `WorkerRunStore` adapter provide internal
read-only discovery of the oldest queued, non-stopped run for one exact
environment identifier, with run ID as a deterministic timestamp tie-breaker.
The method validates the selected scenario and returns only its ID; an invalid
candidate raises an error instead of being skipped. It is not a claim or a
lock: a concurrent stop or worker can change the candidate immediately after
the query. The worker adapter requires a configured environment and a fresh
read before claiming. Its claim locks the run, revalidates the recorded
scenario against that read, checks the exact environment and stop request,
and transitions it to running in one transaction. A changed environment,
invalid or changed scenario, stop request, or competing claim is rejected
before the lifecycle touches the runtime. The adapter consumes its pending
snapshot even on a failed claim. The older `RunStore::start()` remains an
unscoped fixture-owner operation, is rejected for the restricted recorder, and
must not be used as this worker claim.
The disposable MySQL probe tests the restricted recorder,
ordering, environment filtering, stopped and claimed candidates, a stale
claim, malformed scenario, changed environment, and connection preconditions. No polling service
uses the method outside tests. Environment identifiers are labels, not proof of isolation,
and future workers must independently authenticate their target and verify
its safety. The result is bounded to one row, but the query may scan existing
records; production indexing, retention, scheduling, fencing and recovery
remain to be designed. The claim does not authenticate its caller, prevent
privileged writers from modifying records after claim, or establish resource
ownership. A lost commit response can leave the outcome uncertain and requires
recovery rather than a blind retry.

The additive `20261117140000_worker_claims` migration gives a newly claimed
worker run an opaque random claim marker, stored with the running transition.
The worker adapter keeps the marker in memory and supplies it for stop checks,
step recording and terminal transitions. Each mutating operation compares the
marker under the run lock or in its guarded update; unscoped writes reject
marked runs, and a mismatched or replaced marker prevents later writes.
Unclaimed legacy test runs remain writable by the fixture owner, but not by
the restricted recorder. Read and history
responses omit the marker. Disposable MySQL probes exercise competing workers,
unscoped and mismatched writes, and replacement of a marker while a worker is
active. No migration has been applied to a shared database.

This marker is a concurrency guard, not an authentication secret or a complete
fence: the fixture recorder has broad table grants and can read or change it,
and privileged or direct SQL writers can bypass application checks. A stop
check is point-in-time and cannot interrupt a running action. No automatic
lease expiry, reassignment, resource fencing or crash recovery is implemented;
changing a marker does not stop or clean up the old worker's processes. A
lost claim-commit response leaves the outcome uncertain and must not trigger
blind retry. Further restriction of database permissions, resource ownership
and an independently enforced runtime boundary are required before real runs.

The additive `20261117150000_resource_intents` migration introduces a
write-once intent journal for three fixed future resource slots: application
container, database container, and database-data volume. A claimed worker can
reserve a deterministic name derived from its run ID and slot while holding
the run lock. A prior stop request, stale claim, unknown slot, or duplicate
reservation is rejected. Stop requests and reservations share the run lock:
an intent can precede a stop, but cannot be added once the stop wins the lock.
The restricted fixture recorder has SELECT and INSERT, but no UPDATE or DELETE,
on the journal. Run deletion is blocked by its foreign key while intents exist.
Read-only inspection validates names and returns at most three records without
the claim. Intent records survive infrastructure errors and can be inspected
after a worker process dies.

An intent means only that creation was contemplated, not that any resource
exists, belongs to the run, was isolated, or was removed. The current store refuses passed, failed, or cancelled
finalization when any intent exists, since it cannot prove cleanup; an
infrastructure error may still be recorded. An uncertain commit or Docker
response must be investigated, not retried blindly. Direct SQL by the fixture
recorder can bypass the application guard, and the journal itself is neither
an authorization boundary nor a resource fence. No production worker uses it
and no intent authorizes creation, adoption, or deletion of Docker resources.
Real execution remains disabled until independent target authentication,
ownership verification, runtime isolation, fencing, and safe recovery exist.
The migration has not been applied to any shared database.

The additive `20261117160000_container_receipts` migration provides a
write-once record of a caller-reported full Docker container ID for an existing
application or database intent. Recording holds the run lock and requires the
active claim and matching intent; it is allowed after a stop request because a
creation initiated before the stop may return afterward. Duplicate writes,
including identical retries, fail so an uncertain commit must be inspected.
The fixture recorder has SELECT and INSERT only; a foreign key retains the
parent intent, and read-back validates the slot, name, timestamp and ID. A
crash probe records a synthetic ID in a separate process and verifies it
survives termination. No container is created by this probe.

The receipt is an unverified caller statement, not authenticated evidence of
creation, exclusive ownership, target identity, runtime isolation, or cleanup.
It does not record a daemon identity or image provenance. A missing receipt
does not prove a container was never created, and no retry, stop, adoption,
deletion or successful finalization is authorized by a receipt. Docker volumes
have no immutable container ID and do not have receipts here. Real runtime
integration, fencing and independently verified recovery remain unimplemented;
this migration has not been applied to shared data.

`ResourceIntentInventory` is an internal read-only diagnostic for an explicit
run ID and its recorded intents. It validates every fixed slot and generated
name before issuing Docker list and inspect commands, filters exact names
rather than accepting Docker's substring matches, checks container IDs across
list and inspect, and reports only a bounded observation and whether two
expected labels match. Docker errors, malformed output, ambiguous results,
and changed inspections fail explicitly. The unit test covers matching and
conflicting labels, missing and malformed objects and command failures. The
disposable Docker preview additionally inspects a labelled test container and
a missing volume, then removes only its own container by ID.

`observeWithReceipts()` also accepts the validated receipt rows returned by
`RunStore::containerReceipts()`. It checks each recorded container ID using
read-only Docker list and inspect commands, including stopped containers, and
reports whether that observation has the intended name and matches the
separate name observation. It can therefore show a renamed receipt container
and a different container occupying the original name. Invalid or duplicate
receipts are rejected before Docker calls; inspect failures and changes are
errors, not missing resources. Missing receipts and missing ID observations
remain distinct. The disposable preview renames its own fixture container
and verifies the receipt lookup finds it before deleting it by its known ID.

This diagnostic does not authenticate the Docker executable or daemon, bind
the commands to a stable endpoint, detect renamed resources without a receipt,
prove absence, or establish ownership. Name and ID observations occur at
different times and may reflect changes between calls; their agreement is not
proof that the state remained stable. Labels are forgeable;
Docker volume names have no immutable identity. Inventory can become stale
immediately, and even a matching label is not permission to stop, adopt, or
delete anything. There is no cleanup or recovery action connected to this
diagnostic, and it does not change run state. The results are not a safety gate
or sufficient to enable real runs.

`WorkerCycle` connects one queue discovery to the existing environment-bound
claim and worker lifecycle. It makes at most one attempt per instance, returns
null for an empty queue, and otherwise returns the candidate ID and terminal
status only when the lifecycle succeeds. Discovery, stale-claim and lifecycle
errors propagate; it does not automatically retry, skip malformed candidates,
or interpret an uncertain claim response as failure to claim. It calls no
runtime method if discovery is empty or the claim fails. The disposable MySQL
probe exercises empty, stopped, fake passed, fake failed, fake cancelled, and
infrastructure-error runs through the restricted recorder; unit tests also
cover discovery errors, claim errors and a simulated lost claim response. Fake
outcomes do not establish that the real scenario or cleanup ran.

This is a one-shot internal coordinator, not a daemon, scheduler, CLI or web
endpoint. It neither creates nor validates a runtime or target, and has no
resource ownership checks, deployment configuration, fencing, restart or
crash recovery. The injected runtime must be inert before claim; the current
execution deadline cannot interrupt blocking calls or bound teardown. It must
not be wired to real resources until the independent safety gates are in place.

Marking a run `passed` additionally requires exactly one passed event for every
defined scenario step, in order, with consecutive sequence numbers. This check
and the status update hold the run lock in one transaction. Failed, duplicated,
missing, extra, out-of-order, or malformed events prevent a passed result.
`finishAfterCleanup()` atomically chooses between `cancelled` when a stop
request already exists and `passed` otherwise, using the same pass checks.
It is for a trusted caller only after quiescence and cleanup have been verified;
the database cannot verify that precondition. A stop request and finalization
serialize on the run row: if finalization commits first, a subsequent stop
request is rejected. Existing explicit `finish('passed')` behavior is unchanged.
The MySQL run row is locked exclusively; event reads in the detail and pass
checks use shared locking reads, which block concurrent updates to the selected
event rows while the transaction holds those locks.

The internal `RunStore::read()` returns one run, the current catalog's
description and ordered step actions and expectations, and the recorded step
events in a transaction that locks the run while reading. Queued runs include
the definition even before they have events. It validates the recorded
scenario, version, seed and parameters against the catalog and rejects
unknown step IDs, invalid sequences or types, and more than 100 events.
It returns only selected run fields and fixed step messages, not stored
parameters, raw messages, stored expected values, or actual values. The
run includes `stop_request`, either null or the first requester's user ID and
UTC request time. This is an audit record, not proof of process termination
or cleanup; it remains visible after a terminal transition.
The expectations describe intended outcomes, not observed assertions; event status
alone does not prove they occurred. Definitions for recorded versions must
remain available and stable for historical reads. It does not sanitize
arbitrary run metadata for HTML; any future interface
must escape output and implement its own admin authorization. The consistency
guarantee depends on writers using the run-row locking protocol.

`RunStore::history()` provides bounded internal run summaries for a future
interface. It returns 1–50 entries per page (20 by default), ordered by UTC
creation timestamp and run ID, newest first. A cursor contains the last
timestamp and ID; both are validated before use, and tied timestamps are
ordered by ID. The query selects summary fields and scenario parameters for
catalog validation, but omits the parameters from its output and never reads
events or raw diagnostics. Each summary also includes the same nullable
stop-request record and the bounded worker failure codes described below.
Invalid inputs and invalid recorded definitions fail explicitly. Pages
are separate point-in-time queries, not a frozen snapshot: a single history
query reads each run and request together, but separate pages can reflect
different points in time. New runs ahead of the cursor are not included on later pages, and concurrent
updates or deletions can change what is seen. This internal method does not
authenticate or authorize its caller, escape output for HTML, implement
retention, or expose an API or UI.

The store is not an authorization or environment-verification boundary. It
does not launch work, establish who initiated it, verify completion or cleanup,
capture detailed diagnostics, implement retention, or recover from worker crashes; callers
must enforce these requirements before any operator entry point is added.
The pass check verifies recorded events, not whether the caller actually ran
assertions or completed cleanup. Only a future runner that verifies both may
record `passed`. Results database names and credentials alone do not prove
isolation. Tests use disposable databases only.

### Worker failure reporting

The additive `20261117113000_worker_failures` results migration adds a nullable
`failure_codes` field without altering earlier migration files or requiring
additional recorder grants. Existing runs remain unchanged. The worker stores
an ordered list of at most two allowlisted codes, atomically with the
`infrastructure_error` status and finish time. The codes identify a failure in
clock access, stop checking, step start, step polling, step recording, waiting,
timeout, quiescence, or cleanup. One execution failure and one subsequent
quiescence or cleanup failure can both be retained. Raw exception text,
arguments, paths, and stack traces are not stored in this field. Run details
and history return these codes as an array; older records and runs without
recorded codes return an empty array, which does not mean cleanup succeeded.
Invalid stored codes or codes attached to another status are rejected.

The coordinator still propagates the original exceptions in memory for its
caller; future logging or UI code must not expose them without appropriate
redaction. A failure to claim, finalize, or write results may leave no durable
code and must be surfaced separately; a lost database response can also make
the outcome uncertain. Codes indicate the failed operation, not the root cause,
resource ownership, successful cleanup, or proof of a real run. The fake-runtime
tests exercise classification and redaction, and the disposable MySQL probe
checks the restricted recorder, multiple failures, invalid codes and read-back.
This migration has not been applied to any shared database.

### Worker lifecycle prototype

`holodeck/WorkerLifecycle.php` provides an internal lifecycle coordinator and
`WorkerRunStore.php` adapts the existing results store. It reads the scenario
definition, attempts the guarded queued-to-running transition, checks for a
stop around each asynchronous step poll, and records the returned step status.
After a stop, failed assertion, timeout, or infrastructure error it asks its
runtime to quiesce before cleanup. It also quiesces and cleans up after all
steps pass. It reports `passed`, `failed`, or `cancelled` only after both
operations return successfully; a quiescence failure skips cleanup and is
reported as `infrastructure_error`. Execution, stop-check, cleanup and results
errors are surfaced together. The disposable MySQL test uses the restricted
recorder account and a fake runtime to exercise successful, stopped, failed
quiescence and rejected-claim cases. The fake's passed steps are test data,
not evidence that the actual scenario ran.

The standalone PHPUnit process test also runs the coordinator with an in-memory
store and a test-only runtime that starts a fixed PHP child fixture. It checks
normal exit, a simulated assertion failure, an unexpected exit, excessive
fixture output, cancellation after the child signals readiness, timeout, and
injected teardown failures. The tests verify that a direct child has exited
before successful cleanup and finalization; they use
temporary files rather than output pipes and attempt to stop and clean up their
own child in a `finally` block even when an assertion fails. Run them with
`php vendor/bin/phpunit tests/Unit/HolodeckWorkerProcessTest.php`.
The fixed fixture never spawns descendants, performs no scenario or network
work, and exits on its own after 15 seconds. Its output is intrinsically small;
the test runtime checks it, but its file-backed output is not a general
hard-bounded supervisor. The five-second termination check and these tests do
not prove process-tree, Docker-resource, or crash cleanup, nor bound blocked
OS or database calls. Injected teardown errors test lifecycle reporting, not
actual host failures. This helper is for tests only, not a deployable runtime.

The disposable Docker preview also combines that fixed child with the real
results database and restricted recorder account. After the direct child signals
readiness, the probe launches a separate fixed test requester using the fixture
owner account; the recorder observes its durable stop request, terminates the
direct child and records cancellation after cleanup. Separate cases verify
timeout and a requester rejected by restricted permissions, including their
persisted failure codes. None reports a passed scenario step. The requester is
a test process in the same recorder container, not an admin API or separately
deployed service. These tests run no application scenario and do not establish
worker ownership, process-tree cleanup, crash recovery, or readiness for real runs.

This is not a deployable worker or an isolation gate. No real runtime, Docker
operations, command, web endpoint, scheduling, polling service, environment
ownership proof, fencing or crash recovery is supplied. The coordinator relies
on its caller and runtime to enforce those prerequisites, verify assertions,
quiesce owned processes and verify cleanup. Its 1–120 second execution deadline
is checked between calls using a caller-supplied clock; it cannot interrupt a
blocked runtime, database, clock, wait, quiescence or cleanup call, and does
not bound teardown. A real implementation needs independently enforced
deadlines and process-tree/resource ownership checks. A failed claim never
touches the runtime or marks a run finished; the separate internal
`cancelStoppedQueued()` operation can resolve eligible never-started stops,
but no automatic recovery invokes it. If a stop wins after
cleanup but before the final transition, the store resolves the race under
the run lock and records `cancelled`; if finalization wins first, the request
is rejected. The disposable test exercises the stop-first lock race with the
restricted recorder, pass-first rejection, incomplete and failed events, and
a fake-runtime stop during cleanup. A second lock-controlled MySQL race holds
an event lock while the recorder holds the run lock and a requester waits;
finalization passes first and the requester is rejected. These tests do not
prove actual cleanup.
`infrastructure_error` does not mean cleanup succeeded. These contracts must not
be exposed to administrators or used for real runs until the missing safety
and recovery requirements are met.

### Synthetic walk-in fixture

`holodeck/WalkInFixture.php` loads the versioned, allowlisted
`holodeck/fixtures/walk-in-cash.json` file and inserts one synthetic merchant,
unusable-password staff account, product, and active menu. The merchant is in
sandbox mode. It verifies database and account identity, requires all
application tables to be empty, serializes fixture calls with a MySQL lock,
and inserts the fixture transactionally. A second seed is rejected rather than
overwriting existing data. The seed contains no backup or real customer data.

This internal component does not establish isolation, provision or reset a
database, or provide a login or runnable scenario. Like the schema initializer,
it must not be invoked until an independently verified isolated environment
and controlled provisioning entry point are available. Concurrent writes by
other application processes during initialization are not supported.

### First scenario definition

`holodeck/ScenarioCatalog.php` provides an internal, versioned definition for
`walk-in-cash` version `1`: fixed seed `walk-in-cash-v1`, no configurable
parameters, synthetic actors and fixture identity, fixed checkout inputs, and
ordered intended actions and outcomes. Only that exact ID, version, seed, and
empty parameter set are accepted. The fixed seed identifies the definition; it
does not control random identifiers generated by the application. The
120-second limit and run-owned cleanup
are requirements for the future runner, not currently enforced behavior.

The admin-only preview page displays this same definition and its intended
step outcomes. `php cmd/holodeck.php --describe-scenario` prints it as
read-only JSON without connecting to a database or launching a test. Neither
interface records results or verifies the target, and the 120-second limit
and cleanup remain future runner requirements. The production image includes
the catalog's three PHP files and the worker failure reference outside the web
root so the page can display them; it does not include or launch the Holodeck runner.

The definition is descriptive: no action, cleanup, authentication,
or scenario execution is implemented by the catalog. It does not validate or
authorize a runtime environment and must not be used as a substitute for the
full isolation gate. The fixture staff account cannot currently log in.
Run `php vendor\bin\phpunit tests\Unit\HolodeckScenarioCatalogTest.php` to
check the definition and rejection of unsupported inputs.

`holodeck/WalkInQuoteAssertion.php` is a reusable assertion for the first
scenario's expected synthetic cash quote. It checks the quote and merchant
identity, simulation flag, fixture item, quantity, unit price, and all monetary
totals against the fixed version 1 inputs. Failures use fixed messages without
raw response data. The disposable class and HTTP probes both use it, and unit
tests reject altered or malformed quotes. This checks response data, not a
visible browser label, database isolation, actual payment side effects, or
the other scenario steps. It neither executes a scenario nor records an event;
the remaining assertions and a trusted runner are still required.

`holodeck/WalkInOrderAssertion.php` checks the version 1 persisted order and its
single fixture item at confirmation, acceptance, readiness, and handoff. It
checks the expected state, simulation and cash fields, merchant and staff IDs,
amounts, delivery flags, courier assignment and lock fields, payment intent,
and handoff timestamp using fixed failure
messages. The disposable class probe uses it after checkout; the HTTP probe
checks it after each transition and separately checks queue cards, quote
linkage, event transitions, and side-effect canaries. Unit tests reject altered
and missing fields and item data. The assertion examines supplied snapshots:
it does not fetch or authenticate them, verify a database or environment, prove
the absence of external effects, execute a scenario, or record results.

The disposable HTTP probe can emit test-only ordered checkpoints after its
quote, confirmation, acceptance, readiness and handoff checks. The Docker
test compares that trace with the scenario catalog. A separate failure-control
execution alters only the observed ready-state snapshot, confirms that the
order assertion fails, that no ready or handoff checkpoint is emitted, and
that the actual synthetic order remains ready with no handoff event. The
failure exits nonzero. These checkpoints are not complete scenario assertions,
persisted results by themselves, or evidence of cleanup; the probe still performs additional
checks afterward. They are test instrumentation, not a runner, safety gate,
or authorization to mark a run passed.

The HTTP probe now emits its final success marker only after its loopback
server direct child exits and its log closes. Teardown errors fail the probe,
including an injected failure control in the disposable preview; checkpoint
lines emitted before that failure are not a successful run. Its five-second
termination check observes only the direct child and cannot prove descendants
are gone, bound every operating-system call, or establish Docker resource
cleanup. The marker is still not authorization to persist a real passed run.

The checkout and HTTP probes use `WalkInSideEffectAssertion` to snapshot all
columns of vault anchors and delivery-tracking rows before quoting and compare
their contents after checkout; the HTTP probe repeats the comparison at each
walk-in checkpoint. The check fails explicitly beyond 1,000 rows or 5 MiB of
serialized rows per table and does not log the data. It detects insertions,
deletions, replacements and updates, including changes with unchanged row
counts. The order snapshot also checks payment-intent and courier-lock fields
at every order stage. These are point-in-time checks of two tables only: they
cannot detect transient changes restored before a check, unobserved tables,
external effects, or concurrent changes between the two table reads. They
assume the isolated synthetic test environment, not a shared database. The
disposable MySQL checkout probe includes a rolled-back same-count row mutation
as a positive control; unit tests exercise both tables and the size limits.

In the disposable integration test, the host test harness validates both
traces, the failure exit code, and the expected assertion error, then passes
only the fixed trace text to a test-only probe in the separate results-only
container. It creates two synthetic run records: the observed ready assertion
failure becomes one failed `ready` event on a failed test record; the completed
trace becomes an infrastructure-error test record with no passed events because
the probe does not establish full scenario coverage or verified cleanup.
Both the fixture-account recorder and the separate restricted-account recorder
reject altered traces before connecting to the results database, then use the
same test-only recording assertions for the two outcomes.
The Docker test runs malformed restricted-recorder inputs in a container with
no results socket and confirms validation errors rather than connection errors;
a valid trace is a positive control that reaches the failed connection. It also
compares hashes of all results rows before and after each malformed input
against the available disposable database, and checks the valid recording
changes that snapshot.
These records exist only in the disposable test database and are not actual
Holodeck runs. There is no live event streaming, trusted cross-container
protocol, complete failure classification, crash recovery, or cleanup
verification; the existing store itself does not enforce these guarantees.

### Storage isolation foundation

In Holodeck mode, application bootstrap and the file storage manager require
the existing writable directory `/run/holodeck/storage`; they do not fall back
to ordinary application storage. The manager rejects cloud-provider selection,
custom provider configuration, provider switching and external-secret requests.
The local provider rejects traversal and symbolic-link components in its paths.
Existing code that explicitly requests cloud storage fails until an appropriate
fake is implemented; it is not silently redirected.

Bootstrap also rejects an `_install_db.trigger` file or symlink in Holodeck
storage before loading application services, regardless of request host. It
does not execute or remove the trigger. Ordinary non-Holodeck bootstrap retains
its existing behavior. This is a startup check, not protection against
concurrent modification of storage.

The directory is not created or mounted by the current database-only Compose
configuration. Future application provisioning must mount a dedicated storage
volume there, avoid all shared filesystem mounts, and independently verify the
mount and networking before each run. These checks cover the storage manager and
bootstrap, not every direct filesystem operation or every external integration;
they are not a complete isolation boundary.

For a disposable configuration and runtime test, from the repository root:

```powershell
$env:HOLODECK_TEST_DOCKER = '1'
php vendor\bin\phpunit tests\Integration\HolodeckIsolationConfigTest.php
php vendor\bin\phpunit tests\Integration\HolodeckStorageIsolationTest.php
```

The test starts two containers under a randomly generated Compose project,
checks their network modes, routes, port bindings, database logins and
separation. It also executes the real `App` database connection in a separate
networkless PHP container, verifying multiple request hosts, an overridden
ordinary database setting, missing and invalid socket paths, and an invalid
Holodeck mode. It applies the real application migrations to the imitation
database, repeats them to verify idempotence, rejects incorrect database and
account identities, tests fixture rollback and repeat-seed rejection, checks
the seeded merchant and menu relationships, verifies the results database was
initially untouched, and tests results migration and connection behavior. A
separate networkless application probe builds `holodeck/Application.Dockerfile`
with networking disabled and a deny-by-default build context. It copies only
the selected application code needed by this probe, with no storage or JSON
data, configuration, credentials or migrations. The image defaults to numeric
user and group 65534. The probe explicitly runs as that user with all Linux
capabilities dropped, no-new-privileges enabled, a 128-process limit, a
256 MiB memory limit with no additional swap, a read-only root filesystem,
64 MiB of temporary writable storage, 16 MiB of temporary `/tmp`, and only the
imitation socket volume. Docker inspection and in-container checks verify
these settings, effective cgroup memory limits and filesystem capacities, the
effective identity and capabilities, and writable paths;
Docker inspection checks its volume mounts and
an attempted results connection fails. The provisioning/results test helper
still has both sockets to run cross-database checks. After provisioning, a
separate networkless recorder probe uses `holodeck/Recorder.Dockerfile`, built
offline with a deny-all build context and a baked-in PDO MySQL extension. Its
image contains no project source, dependencies, fixtures, or storage; the test
mounts selected source and test files read-only, plus only the results socket.
The recorder runs as numeric user and group 65534 with a read-only root,
all capabilities dropped, no-new-privileges, a 128-process limit, 256 MiB
memory with no additional swap, and a 16 MiB `/tmp` tmpfs. Docker inspection
and in-container checks cover its mounts, identity, privileges, memory and
temporary filesystem size. The test verifies an imitation connection fails,
then exercises lifecycle, concurrency, results reads, and checkpoint recording
against the results database. The recorder probe is test-only; it is not the
eventual worker, does not execute scenarios, and its test fixture uses the
disposable results root account for negative and rollback controls despite the
container running as a non-root OS user. The recorder image and container are
removed after the test.

The disposable test also provisions a separate `holodeck_recorder@localhost`
account from the privileged test helper. Its grants are table-scoped: `SELECT`,
`INSERT`, and `UPDATE` on `holodeck_runs`, `SELECT` and `INSERT` on
`holodeck_events`, and `SELECT` on `holodeck_stop_requests`. On the tested MySQL 8 server, shared event locking reads
work without granting event updates. A separate probe opts into this account in `RunStore`,
checks its exact identity and grants, exercises the lifecycle and reads, and
checks that event updates, deletion, schema changes, access to the migration
table and another schema, and granting privileges are denied. The probe also
checks that a shared event lock blocks a concurrent privileged
update, and that the update succeeds after the lock is released. Separate
restricted-account worker processes check run-lock timeouts, concurrent event
sequencing, a failed event competing with a pass transition, and an event
competing with a terminal transition. The existing default-account concurrency
tests remain in place. The recorder can still insert arbitrary event rows and update run
rows, so its grants alone do not authenticate results. Migration and
the default store still require the fixture account. The test account exists
only in the disposable results server and is removed with that server's test
volume; neither account setup nor its fixed synthetic password is suitable for
deployment. The recorder container still includes privileged test fixtures
and known test credentials, so this experiment does not make that container a
least-privilege worker or establish an independent security boundary. A
completed synthetic lifecycle also does not verify scenario execution or
cleanup.

In addition to the comprehensive recorder probe, the Docker test starts a
second, separately inspected container with only the source dependencies and
restricted-account lifecycle and checkpoint probes mounted read-only. It has only the
results socket, the same network and resource restrictions, and no privileged
lifecycle or grant-mutation test scripts. That probe checks the recorder grants,
records and reads a synthetic lifecycle, verifies event updates, run
deletion and table creation are denied, and records the validated HTTP probe
traces as the same incomplete and failed outcomes described above. Its container
is removed by the test.
The store's identity checks are separated from the broad fixture connection,
so neither the broad results connection nor the imitation connection is
mounted there. The test checks those files are absent and scans mounted
probe sources for the known broad fixture and root test passwords. These fixed
synthetic passwords are still predictable and are not protected credentials;
the test does not establish that the account is the only accessible identity,
authenticate the image or bind contents, or prove isolation from other host
resources. This container is not a trusted security boundary or a deployment
worker.

The recorder test uses a separate strict profile in `DatabaseGrantInspector`:
it checks the exact selected schema and account, active and mandatory roles,
`partial_revokes`, and the complete direct grant list. The disposable
provisioning probe temporarily adds and revokes event-update, migration-table,
global and role grants and checks their rejection; it also exercises an active
role. Synthetic snapshots test missing or altered fields and mandatory roles.
This is a point-in-time check on the supplied connection, not a runtime gate:
it does not authenticate the server or socket, inspect other accounts or
objects, prevent later grant changes, or establish which account a future
worker will use.

The application probe
executes the real application bootstrap after seeding, reads the synthetic
product via the application database connection,
and writes synthetic data through the isolated storage provider. A separate
test-only probe runs the actual `WalkInCheckout` class and real menu availability
check against the seeded database. It checks an inactive-menu rejection,
server-priced sandbox cash quote, persisted order and item, quote linkage, and
idempotent completion. It checks that row counts in other existing tables do
not change, but does not prove that no existing rows were modified or exercise
external integrations.

A second test-only probe starts PHP's development server bound to loopback
inside the same networkless, disposable container. It sends HTTP requests to
the real entry point and Neighborhub checkout and kitchen routes, using
synthetic, directly constructed session files rather than a real login. It
checks CSRF and staff rejection, explicit payment confirmation, the simulated
cash amounts and persisted state, an idempotent retry, and rejection of a
premature handoff without a state-change event. It then verifies queue cards,
merchant acceptance, readiness and handoff through the actual API, along with
ordered usage events, repeat-handoff rejection, and unchanged counts of vault
and delivery-tracking rows. A second execution replaces only the Vault model
with a test-only canary and verifies that the sandbox walk-in flow calls neither
deposit nor transfer. Deliberately altered synthetic orders are rejected before
confirmation or readiness and cannot reach the canary; direct calls to each
canary method are positive controls for its instrumentation. The real Vault
model is used in the first execution. A third execution replaces the Stripe
classes used by the confirmation capture path with a test-only canary. A
synthetic payment-intent order is rejected before capture and confirmation;
direct calls exercise the canary as a positive control. This only tests the
specified capture path, not all Stripe operations or payment integrations. These canaries are not
production fakes or runtime safeguards and do not verify notifications, other
external integrations, or changes to existing rows. The probe enables short PHP tags to match the application
image. It is not a browser workflow and does not establish a verified application
runtime or safety gate. Analytics JSON now
uses local `STORAGE_PATH/analytics`; the HTTP probe verifies its visit data is
written inside Holodeck storage. The separate error-log tail and other direct
filesystem operations are not covered by the storage-provider boundary. A
future runtime must independently account for all direct filesystem access.
The image is deliberately incomplete and has no runnable server command; the
test mounts local Composer dependencies, selected test fixtures, and the
results connection class for a negative socket test read-only, and invokes
test processes via `docker exec`. It is not a provisioned application
service. This build context and the separation test do not verify dependency
contents, establish image or source trust, deny host or Docker access, or verify
a future worker. The test removes its randomly tagged image after use. The
opt-in Docker integration suite exercises this image, including the synthetic
HTTP checkout and canary probes. The application and recorder restrictions
apply only to their test probes, not to the separate provisioning helper or a
deployed service; they do not independently establish a complete runtime
safety boundary.

`holodeck/ApplicationProbeInspector.php` checks the disposable application
probe's Docker inspection data against this fixed test configuration. It checks
the expected container and image IDs, network, namespaces, privilege and memory
settings, tmpfs options, and the exact read-only mount destinations and expected bind
source strings, rejecting missing or unsafe required fields and unexpected
mounts. The integration test derives expected sources from local resolved test
files and calls it on the actual probe; unit tests exercise unsafe and
incomplete inspection data. On Windows the comparison also accepts Docker
Desktop's `/run/desktop/mnt/host/<drive>/...` representation for that exact
drive path. Other daemon path representations can fail closed. The inspector
accepts identities, expected sources, and inspection data supplied by its
caller; it does not collect or establish trust in them independently,
authenticate the caller, establish image provenance, verify bind source contents
or named-volume ownership, inspect other consumers, or prevent changes after
inspection. It is specific to the current
test fixtures, not a production application inspector or per-run safety gate.
The existing database-only Docker collector still rejects application socket
consumers and has not been changed to trust this inspector.

`holodeck/RecorderProbeInspector.php` uses the same inspection checks with a
separate fixed recorder test profile: the results socket, the exact selected
read-only test binds, and only the bounded `/tmp` tmpfs. The opt-in Docker test
verifies its actual recorder and unit tests exercise rejected configurations.
Like the application inspector, it only checks caller-supplied inspection data
and expected identities and sources; it is not an independent per-run worker or
environment verification, nor does it remove the recorder's privileged test
credentials.

For the current opt-in Holodeck mode, the main HTTP entry point permits only
POST requests to the six Neighborhub walk-in quote, completion, queue and
kitchen actions. Other application pages and APIs are explicitly rejected
before bootstrap; the existing GET/HEAD liveness endpoint remains available.
The Neighborhub router selects the allowlisted query action in this mode rather
than accepting an overriding body, form or cookie action. Normal mode retains
its existing routing. CSRF and staff checks still apply to permitted actions.
The disposable HTTP probe tests rejected payment, webhook and geocoding actions,
an admin page, and a conflicting body action alongside the real workflow.

Confirmation and readiness also reject the observed Stripe capture, Vault
deposit and Vault settlement paths in Holodeck mode before changing an order.
Additional guards at the side-effect calls fail explicitly if order state
changes between the initial check and the effect; if this happens after a
transition the response reports the partial outcome. These are blocks, not
payment fakes, and do not cover other application routes or integrations.

In Holodeck mode walk-in quoting rejects a non-sandbox merchant rather than
creating a non-simulated quote. Completion checks the locked stored quote and
its serialized sandbox flag before creating an order; quote and completion
retries also check that any linked order remains a simulated walk-in order for
the same merchant. Inconsistent data is logged and rejected rather than being
silently converted or reported as successful. The disposable class and HTTP
probes exercise rejected non-sandbox inputs, altered quotes, and a non-simulated
linked order as well as a normal simulated checkout. The class probe also
temporarily disables Holodeck mode within its disposable process to verify and
remove an ordinary non-sandbox paid checkout. These checks do not prove database
isolation or prevent other code from changing records.

This temporary narrow route policy is not an environment safety gate: allowed
handlers may still exercise other integrations given different database state,
other entry points are not covered, and it does not prevent filesystem or
network access. A future browser workflow will require a reviewed expansion
of the policy and independent runtime isolation and provider fakes.

The disposable PHP development server uses `holodeck/LoopbackRouter.php`,
which requires Holodeck mode and routes only `/`, `/index.php`, and `/healthz`
to the main entry point. It refuses all other paths instead of letting the
development server serve PHP or static files directly. The HTTP probe checks
direct scripts, path suffixes, encoded paths, missing files, the index policy,
and liveness. This router is specific to PHP's development server: it does not
configure Apache, nginx, or another server, and it does not itself enforce
loopback binding or network isolation. Any future application container must
independently enforce and verify its server routing and isolation.

The probes mount selected source files and test dependencies and do not execute
the scenario catalog or record scenario results. The test removes only that
project's containers and volumes. It
requires a working Docker daemon and the `mysql:8.0` and `php:8-cli` images;
the PHP container compiles the MySQL extension without network access. It does
not initialize or modify the application's databases. Leave the environment
variable unset for the normal test suite to skip these Docker-dependent tests.
The storage test uses disposable networkless containers and a temporary
in-container filesystem to verify real bootstrap and provider behavior.

## Existing foundations

- PHPUnit suites and the admin PHPUnit interface already exist; reuse their
  infrastructure where appropriate instead of introducing a competing test
  framework. Holodeck scenarios are distinct from arbitrary PHPUnit execution.
- Playwright is already configured for browser tests under `e2e/`. Existing
  checkout and kitchen browser tests provide useful behavior examples, but their
  mocked responses do not establish end-to-end coverage against a real server.
- The walk-in POS integration test demonstrates a disposable MySQL test and
  verifies an empty, specially named database. Holodeck needs a stronger,
  end-to-end isolation boundary than a database-name check alone.
- The [walk-in POS plan](neighborhub-walk-in-pos.plan.md) records the current
  checkout, kitchen, refund, and recovery requirements.

## Safety boundary: prerequisite for every run

1. Run scenarios only against a separately provisioned application instance,
   database, storage, and background workers dedicated to Holodeck. Use
   synthetic accounts and data; never copy live customer data or credentials.
   The ordinary development database is not a simulation target.
2. The runner must verify the target independently before executing: an
   explicit Holodeck configuration, an isolated environment identity, the
   expected database and storage, and fake external-service adapters. A name,
   UI label, or sandbox flag by itself is not sufficient. Refuse to start, and
   show an actionable error, if any check is missing or inconsistent. Perform
   the checks again for each run, not just when rendering the interface.
3. Enforce isolation outside application flags too: restrict the simulation
   instance's database credentials and storage permissions to its own
   resources, and deny outbound network access by default except explicitly
   allowed local simulation dependencies. Fake payments, terminals, refunds,
   email, SMS, push, webhooks, and other external integrations; fail closed if
   a real provider or unrecognized destination is configured.
4. The admin interface and runner must use a server-side allowlist of scenario
   IDs and a fixed isolated target. Do not accept arbitrary URLs, shell
   commands, executable paths, or database connection strings from requests.
   Validate all parameters, cap runtime and workload, and log who initiated,
   stopped, or attempted a run.
5. Restrict launching, viewing, and stopping runs to authorized administrators;
   use existing authentication, CSRF, logging, and migration conventions.
   Clearly display **SIMULATION**, the verified environment identity, and
   synthetic-data status throughout the interface.
6. Cleanup must be scoped to resources created for a run and must never target
   a shared database, storage location, or other process. Cancellation,
   timeouts, worker crashes, and cleanup failures must be recorded explicitly;
   do not report an incomplete run as successful.

## Phased delivery

### Phase 1: isolated scenario runner

- Maintain Holodeck feature data in a separate results database that persists
  when the imitation database is reset. A Holodeck migration defines its
  schema; provisioning the databases and applying migrations are separate,
  explicit operations. Do not apply the results migration to the application
  or imitation database.
- Specify and provision the isolated application, MySQL database, storage, fake
  integrations, and restricted network. Document startup, verification,
  teardown, and how to diagnose failed safety checks. Do not connect the
  runner to shared or production services.
- Apply the existing application schema migrations to the separately provisioned
  imitation database, then seed it with dedicated, synthetic, scenario-specific
  JSON fixtures. Do not invoke the active application's install or restore
  operations against a shared database or use real backups as fixtures.
- Define a versioned scenario contract: scenario ID, seed and parameters,
  synthetic actors and fixtures, ordered actions, expected outcomes, and
  cleanup ownership. Use bounded, predefined inputs and deterministic data.
- Build one runner usable from a command-line entry point under `cmd/` and,
  later, the admin UI. Both entry points must invoke the same validation and
  execution path. Prefer existing PHPUnit and Playwright capabilities rather
  than duplicating their assertions or browser automation.
- Start with one actual application workflow: a simulated cash walk-in quote,
  payment confirmation, kitchen acceptance, ready state, and handoff. Assert
  both visible outcomes and persisted order/payment state; ensure there is no
  real payment, courier job, or vault credit. Exercise real application routes
  and storage; clearly label any mocked boundary.
- Record a run ID, scenario version, seed, environment identity, timestamps,
  step results, assertions, errors, and final status. Limit and redact logs and
  artifacts so secrets and personal data are not recorded. Keep results outside
  the web root, with bounded retention and administrator-only access.

### Phase 2: admin Holodeck interface

- Add an admin-only Holodeck section, linked from existing test management.
  Show supported scenarios, descriptions, target verification, safety
  limitations, and bounded parameters before starting a run.
- Provide run progress and a time-ordered event view, expected versus actual
  outcomes, failure details, and an overall status. Distinguish queued, running,
  passed, failed, cancelled, and infrastructure-error states.
- Support stop and safe cleanup for the specific run. Use an owned worker/job
  lifecycle rather than blocking a web request indefinitely; report stop or
  cleanup failures and preserve enough diagnostics for investigation.
- Launch only after server-side safety checks pass. Disabling or hiding the UI
  must not be the only control preventing unsafe CLI or API runs.

### Phase 3: expand Neighborhub scenarios

- Prioritize customer online checkout with merchant delivery assignment mode
  `manual`, through merchant acceptance, preparation, assignment to in-house
  delivery staff, and delivery completion. Verify existing support for each
  step and report missing functionality; use fake payment and integrations.
- Add external-terminal approval and simulated decline; sandbox POS; paid
  walk-in cancellation with manual-refund acknowledgment; closed merchant or
  unavailable item; and retry after a deliberately lost response. Verify that
  no duplicate order or automatic refund is falsely reported.
- Cover competing merchant actions and order state transitions. Include
  reproducible timing controls, explicit assertions, and test fixture cleanup.
  Separate actual product failures from harness or infrastructure failures.
- Link each failure to its scenario, run ID, relevant step, and sanitized
  diagnostics so it can be reproduced and converted into a regression test.

### Phase 4: controlled concurrency and traffic

- Only after the isolation and single-scenario gates pass, add bounded
  concurrent synthetic customers and merchants with reproducible seeds,
  controlled ramp-up, duration, request rate, and a hard stop.
- Report completed actions, error rates, response-time percentiles, timeouts,
  and workload parameters. Establish a baseline on a dedicated environment;
  do not infer production capacity from a different-sized test environment.
- Keep heavy stress and endurance testing opt-in and separate from the default
  scenario suite. Do not target production or third-party services.

## Validation and acceptance

- Automated safety tests must prove that missing or incorrect isolation,
  real-provider configuration, disallowed network access, and untrusted target
  or command input prevent execution without touching shared resources.
- Test admin authorization and CSRF, run lifecycle and cancellation, bounded
  inputs, failure reporting, redaction, and cleanup after interruption.
- Run the initial scenario against the isolated application and database,
  including a deliberate assertion failure and an integration failure. Verify
  that success, failure, and infrastructure errors are distinguished and that
  the same seed and configuration reproduce the workflow.
- Verify that the CLI and UI share the same checks and scenario behavior.
  Document exact setup and execution commands when they are implemented.
- Before calling the first release complete, demonstrate that no real payment,
  notification, outbound integration, or shared-data write occurs, and confirm
  that results identify the actual scenario steps and assertions.

## Decisions and outstanding details

- Administrators may start and stop Holodeck environments and runs, subject to
  the isolation checks and resource limits above.
- Store run summaries and step results in the separate results database;
  larger artifacts may use restricted Holodeck-only storage, referenced from
  the results. Decide retention limits and implement cleanup before enabling
  runs.
- Confirm the deployment-specific provisioning and network controls before
  starting an environment. A separate database alone does not isolate outbound
  integrations or other application resources.

The safety requirements above are hard constraints, not optional defaults.
No migration, payment, notification, or traffic test against a shared or live
environment is authorized by this plan.
