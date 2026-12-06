<?php

if (PHP_SAPI !== 'cli' || $argc !== 2 || !in_array($argv[1], ['pass', 'fail', 'error', 'loud', 'wait'], true)) {
    exit(2);
}

if ($argv[1] === 'wait') {
    echo "ready\n";
    flush();
    sleep(15);
    exit(3);
}

if ($argv[1] === 'loud') {
    echo str_repeat('x', 4097);
    exit(0);
}

exit(match ($argv[1]) {
    'pass' => 0,
    'fail' => 10,
    'error' => 11,
});
