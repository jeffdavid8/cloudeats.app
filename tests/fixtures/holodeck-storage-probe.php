<?php

define('MB_RUNNING', true);
$root = '/run/holodeck/storage';
$action = $argv[1] ?? '';

try {
    if ($action === 'bootstrap-conflict') {
        define('STORAGE_PATH', '/shared/storage');
    }
    if (in_array($action, ['trigger-production', 'trigger-local', 'trigger-symlink', 'trigger-ordinary-local'], true)) {
        $_SERVER['HTTP_HOST'] = $action === 'trigger-production' ? 'simulation.invalid' : 'app.local';
        $trigger = $root . '/_install_db.trigger';
        if ($action === 'trigger-symlink') {
            if (!symlink('/missing-trigger', $trigger)) {
                throw new RuntimeException('Unable to create trigger symlink.');
            }
        } elseif (file_put_contents($trigger, 'synthetic') === false) {
            throw new RuntimeException('Unable to create trigger.');
        }
        if ($action === 'trigger-ordinary-local') {
            define('STORAGE_PATH', $root);
        }
        try {
            require '/probe/html/includes/mb.bootstrap.php';
        } catch (RuntimeException $exception) {
            if (!file_exists($trigger) && !is_link($trigger)) {
                throw new RuntimeException('The trigger was modified.', 0, $exception);
            }
            throw $exception;
        }
        if ($action !== 'trigger-ordinary-local' || !file_exists($trigger)) {
            throw new RuntimeException('The install trigger was not safely rejected.');
        }
        echo "isolated\n";
        exit;
    }
    if ($action === 'bootstrap' || $action === 'bootstrap-conflict') {
        require '/probe/html/includes/mb.bootstrap.php';
        if (STORAGE_PATH !== $root) {
            throw new RuntimeException('Unexpected bootstrap storage path.');
        }
        echo "isolated\n";
        exit;
    }
    require '/probe/html/includes/storage/FileStorageManager.php';
    $storage = new FileStorageManager();
    $provider = $storage->getProvider();
    if ($provider->getConfig()['base_path'] !== $root) {
        throw new RuntimeException('Unexpected provider storage path.');
    }
    if ($action === 'write') {
        $result = $provider->uploadFileData('synthetic', 'system_data/probe.txt');
        if (!$result['success'] || file_get_contents($root . '/system_data/probe.txt') !== 'synthetic') {
            throw new RuntimeException('Unable to verify isolated storage write.');
        }
    } elseif ($action === 'provider') {
        new FileStorageManager('google_cloud');
    } elseif ($action === 'singleton') {
        FileStorageManager::getInstance();
        FileStorageManager::getInstance('google_cloud');
    } elseif ($action === 'migration') {
        $storage->migrateToProvider('google_cloud');
    } elseif ($action === 'direct-override') {
        new LocalStorageProvider(['base_path' => '/shared/storage']);
    } elseif ($action === 'override') {
        new FileStorageManager('local', ['base_path' => '/shared/storage']);
    } elseif ($action === 'switch') {
        $storage->switchProvider('google_cloud');
    } elseif ($action === 'secret') {
        $storage->getSecret('synthetic');
    } elseif ($action === 'traversal') {
        $provider->fileExists('../shared/file');
    } elseif ($action === 'symlink') {
        symlink('/tmp', $root . '/link');
        $provider->fileExists('link/file');
    } else {
        throw new RuntimeException('Unknown storage probe action.');
    }
    echo "isolated\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . "\n");
    exit(1);
}
