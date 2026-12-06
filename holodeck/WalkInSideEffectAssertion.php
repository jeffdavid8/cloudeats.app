<?php

if (!defined('MB_RUNNING')) {
    exit;
}

final class WalkInSideEffectAssertion
{
    private const TABLES = ['memory_anchors', 'neighborhub_delivery_tracking'];
    private const MAX_ROWS = 1000;
    private const MAX_BYTES = 5242880;

    public function __construct(private PDO $db)
    {
        if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new InvalidArgumentException('Synthetic side-effect checks require PDO exception mode.');
        }
    }

    public function capture(): array
    {
        $snapshot = [];
        foreach (self::TABLES as $table) {
            $query = $this->db->query(
                'SELECT * FROM ' . $table . ' ORDER BY id LIMIT ' . (self::MAX_ROWS + 1)
            );
            $hash = hash_init('sha256');
            $count = 0;
            $bytes = 0;
            while (($row = $query->fetch(PDO::FETCH_ASSOC)) !== false) {
                if (++$count > self::MAX_ROWS) {
                    throw new RuntimeException('Synthetic side-effect snapshot row limit exceeded.');
                }
                $encoded = serialize($row);
                $bytes += strlen($encoded);
                if ($bytes > self::MAX_BYTES) {
                    throw new RuntimeException('Synthetic side-effect snapshot size limit exceeded.');
                }
                hash_update($hash, pack('N', strlen($encoded)) . $encoded);
            }
            $snapshot[$table] = hash_final($hash);
        }
        return $snapshot;
    }

    public function assertUnchanged(array $baseline): void
    {
        if (array_keys($baseline) !== self::TABLES) {
            throw new InvalidArgumentException('Invalid synthetic side-effect baseline.');
        }
        foreach ($baseline as $hash) {
            if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) {
                throw new InvalidArgumentException('Invalid synthetic side-effect baseline.');
            }
        }
        $current = $this->capture();
        foreach (self::TABLES as $table) {
            if (!hash_equals($baseline[$table], $current[$table])) {
                throw new RuntimeException('Synthetic walk-in changed protected side-effect data.');
            }
        }
    }
}
