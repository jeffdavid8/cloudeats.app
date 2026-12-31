<?php
if (!defined('MB_RUNNING')) exit;

class DatabaseSchemaInstaller
{
    public static function statements(string $sql): array
    {
        $statements = [];
        $statement = '';
        $quote = null;
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';

            if ($quote !== null) {
                $statement .= $char;
                if ($char === '\\' && $i + 1 < $length) {
                    $statement .= $sql[++$i];
                } elseif ($char === $quote) {
                    if ($next === $quote) {
                        $statement .= $sql[++$i];
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }

            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $statement .= $char;
            } elseif (($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2]))) || $char === '#') {
                while ($i < $length && $sql[$i] !== "\n") {
                    $i++;
                }
                $statement .= "\n";
            } elseif ($char === '/' && $next === '*') {
                if (($sql[$i + 2] ?? '') === '!') {
                    throw new RuntimeException('Executable SQL comments are not supported by the schema installer.');
                }
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) {
                    throw new RuntimeException('Unterminated SQL comment in schema.');
                }
                $i = $end + 1;
                $statement .= ' ';
            } elseif ($char === ';') {
                if (trim($statement) !== '') {
                    $statements[] = trim($statement);
                }
                $statement = '';
            } else {
                $statement .= $char;
            }
        }
        if ($quote !== null) {
            throw new RuntimeException('Unterminated quoted value in schema.');
        }
        if (trim($statement) !== '') {
            $statements[] = trim($statement);
        }
        return $statements;
    }

    public static function install(PDO $db, string $sql): array
    {
        $statements = self::statements($sql);
        if ($statements === []) {
            throw new RuntimeException('The schema contains no SQL statements.');
        }

        $log = [];
        if ($db->exec('SET FOREIGN_KEY_CHECKS = 0') === false) {
            throw new RuntimeException('Could not disable foreign key checks.');
        }
        try {
            foreach ($statements as $statement) {
                if (preg_match('/^SET\s+FOREIGN_KEY_CHECKS\s*=\s*[01]\s*$/i', $statement)) {
                    continue;
                }
                try {
                    if ($db->exec($statement) === false) {
                        throw new RuntimeException('Database rejected the statement.');
                    }
                } catch (Throwable $exception) {
                    throw new RuntimeException(
                        'Schema installation stopped at ' . substr($statement, 0, 100) . ': ' . $exception->getMessage(),
                        0,
                        $exception
                    );
                }
                $log[] = substr($statement, 0, 80);
            }
        } finally {
            if ($db->exec('SET FOREIGN_KEY_CHECKS = 1') === false) {
                throw new RuntimeException('Could not re-enable foreign key checks.');
            }
        }
        return $log;
    }
}
