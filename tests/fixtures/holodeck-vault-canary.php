<?php

if (getenv('HOLODECK_INSTANCE') !== '1' || getenv('HOLODECK_TEST_VAULT_CANARY') !== '1') {
    throw new RuntimeException('The Vault canary is restricted to the Holodeck test probe.');
}
$marker = getenv('HOLODECK_TEST_VAULT_MARKER');
if (!is_string($marker) || !preg_match('#^/run/holodeck/storage/http-probe-sessions/[a-f0-9]{32}\.vault$#D', $marker)) {
    throw new RuntimeException('Invalid Vault canary marker path.');
}
if (file_put_contents($marker . '.ready', "ready\n", LOCK_EX) === false) {
    throw new RuntimeException('Unable to verify Vault canary initialization.');
}

final class Vault
{
    public static function addFundsToUser(...$arguments): never
    {
        self::record('addFundsToUser');
    }

    public static function transfer(...$arguments): never
    {
        self::record('transfer');
    }

    private static function record(string $method): never
    {
        $path = getenv('HOLODECK_TEST_VAULT_MARKER');
        if (file_put_contents($path, $method . "\n", FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Unable to record the Vault canary call.');
        }
        throw new RuntimeException('Test Vault canary rejected ' . $method . '.');
    }
}
