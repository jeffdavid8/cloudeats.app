<?php

use PHPUnit\Framework\TestCase;

if (!defined('MB_RUNNING')) {
    define('MB_RUNNING', true);
}
require_once __DIR__ . '/../../holodeck/DatabaseGrantInspector.php';

final class HolodeckDatabaseGrantInspectorTest extends TestCase
{
    public function testAcceptsOnlyTheExactSchemaGrantForBothAccounts(): void
    {
        foreach (['imitation', 'results'] as $kind) {
            [$identity, $grants] = $this->snapshot($kind);
            DatabaseGrantInspector::verifySnapshot($kind, $identity, array_reverse($grants));
            self::assertTrue(true);
        }
    }

    public function testRejectsUnexpectedGrantSnapshots(): void
    {
        [$identity, $grants] = $this->snapshot('imitation');
        $badGrants = [
            [],
            [$grants[0]],
            [$grants[0], str_replace('\\_', '_', $grants[1])],
            [$grants[0], $grants[1] . ' WITH GRANT OPTION'],
            [$grants[0], $grants[1], 'GRANT PROCESS ON *.* TO `holodeck_imitation`@`%`'],
            [$grants[0], $grants[1], 'GRANT SELECT ON `other`.* TO `holodeck_imitation`@`%`'],
            [$grants[0], $grants[1], 'GRANT SELECT ON `holodeck_imitation`.`test` TO `holodeck_imitation`@`%`'],
            [$grants[0], $grants[1], 'GRANT `role`@`%` TO `holodeck_imitation`@`%`'],
            [$grants[0], $grants[1], $grants[1]],
        ];
        foreach ($badGrants as $candidate) {
            try {
                DatabaseGrantInspector::verifySnapshot('imitation', $identity, $candidate);
                self::fail('An unexpected grant snapshot was accepted.');
            } catch (RuntimeException $exception) {
                self::assertSame('Unexpected Holodeck database grants.', $exception->getMessage());
            }
        }
    }

    public function testRejectsUnexpectedIdentityAndRoles(): void
    {
        [$identity, $grants] = $this->snapshot('imitation');
        foreach ([
            false,
            [],
            array_replace($identity, ['database_name' => 'holodeck_results']),
            array_replace($identity, ['account' => 'holodeck_imitation@localhost']),
            array_replace($identity, ['active_roles' => '`role`@`%`']),
            array_replace($identity, ['mandatory_roles' => '`role`@`%`']),
            array_replace($identity, ['partial_revokes' => 1]),
        ] as $candidate) {
            try {
                DatabaseGrantInspector::verifySnapshot('imitation', $candidate, $grants);
                self::fail('An unexpected identity or role was accepted.');
            } catch (RuntimeException $exception) {
                self::assertSame('Unexpected Holodeck database grant identity or roles.', $exception->getMessage());
            }
        }
    }

    public function testRejectsUnknownDatabaseKind(): void
    {
        [$identity, $grants] = $this->snapshot('imitation');
        $this->expectExceptionMessage('Unknown Holodeck database kind.');
        DatabaseGrantInspector::verifySnapshot('other', $identity, $grants);
    }

    public function testRecorderAcceptsOnlyExactAccountAndGrants(): void
    {
        $identity = [
            'database_name' => 'holodeck_results', 'account' => 'holodeck_recorder@localhost',
            'active_roles' => 'NONE', 'mandatory_roles' => '', 'partial_revokes' => 0,
        ];
        $account = '`holodeck_recorder`@`localhost`';
        $grants = [
            'GRANT USAGE ON *.* TO ' . $account,
            'GRANT SELECT, UPDATE (`failure_codes`, `finished_at`, `started_at`, `status`, `worker_claim`) ON `holodeck_results`.`holodeck_runs` TO ' . $account,
            'GRANT SELECT, INSERT ON `holodeck_results`.`holodeck_events` TO ' . $account,
            'GRANT SELECT, INSERT ON `holodeck_results`.`holodeck_container_receipts` TO ' . $account,
            'GRANT SELECT, INSERT ON `holodeck_results`.`holodeck_resource_intents` TO ' . $account,
            'GRANT SELECT ON `holodeck_results`.`holodeck_stop_requests` TO ' . $account,
        ];
        DatabaseGrantInspector::verifyRecorderSnapshot($identity, array_reverse($grants));
        self::assertTrue(true);
        foreach ([
            false,
            [],
            array_replace($identity, ['database_name' => 'holodeck_imitation']),
            array_replace($identity, ['account' => 'holodeck_recorder@%']),
            array_replace($identity, ['active_roles' => '`role`@`%`']),
            array_replace($identity, ['mandatory_roles' => '`role`@`%`']),
            array_replace($identity, ['partial_revokes' => 1]),
            array_diff_key($identity, ['partial_revokes' => true]),
        ] as $candidate) {
            try {
                DatabaseGrantInspector::verifyRecorderSnapshot($candidate, $grants);
                self::fail('An unexpected recorder identity or role was accepted.');
            } catch (RuntimeException $exception) {
                self::assertSame('Unexpected Holodeck recorder grant identity or roles.', $exception->getMessage());
            }
        }
        foreach ([
            [],
            array_slice($grants, 0, 2),
            [$grants[0], $grants[1], str_replace('SELECT, INSERT ON', 'SELECT, INSERT, UPDATE ON', $grants[2])],
            [$grants[0], $grants[1], $grants[2] . ' WITH GRANT OPTION'],
            [...$grants, 'GRANT SELECT ON `other`.* TO ' . $account],
            array_replace($grants, [1 => 'GRANT SELECT, INSERT, UPDATE ON `holodeck_results`.`holodeck_runs` TO ' . $account]),
            array_replace($grants, [1 => 'GRANT SELECT, UPDATE ON `holodeck_results`.`holodeck_runs` TO ' . $account]),
            array_replace($grants, [1 => 'GRANT SELECT, UPDATE (`environment_id`, `failure_codes`, `finished_at`, `started_at`, `status`, `worker_claim`) ON `holodeck_results`.`holodeck_runs` TO ' . $account]),
            [...$grants, 'GRANT INSERT ON `holodeck_results`.`holodeck_stop_requests` TO ' . $account],
            [...$grants, 'GRANT `role`@`%` TO ' . $account],
            [...$grants, $grants[0]],
        ] as $candidate) {
            try {
                DatabaseGrantInspector::verifyRecorderSnapshot($identity, $candidate);
                self::fail('An unexpected recorder grant was accepted.');
            } catch (RuntimeException $exception) {
                self::assertSame('Unexpected Holodeck recorder grants.', $exception->getMessage());
            }
        }
    }

    private function snapshot(string $kind): array
    {
        $name = 'holodeck_' . $kind;
        return [
            [
                'database_name' => $name, 'account' => $name . '@%', 'active_roles' => 'NONE',
                'mandatory_roles' => '', 'partial_revokes' => 0,
            ],
            [
                'GRANT USAGE ON *.* TO `' . $name . '`@`%`',
                'GRANT ALL PRIVILEGES ON `holodeck\\_' . $kind . '`.* TO `' . $name . '`@`%`',
            ],
        ];
    }
}
