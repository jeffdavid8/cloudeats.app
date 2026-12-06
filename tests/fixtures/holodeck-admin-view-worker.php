<?php

define('MB_RUNNING', true);
session_start();
$_SESSION['user'] = ['is_admin' => ($argv[1] ?? '') === 'admin'];
$_GET['p'] = 'holodeck';

final class HolodeckTestAuth
{
    public function userIsAdmin(array $user): bool
    {
        return $user['is_admin'];
    }

    public static function requireAdmin(): void
    {
        throw new Error('Admin authorization required');
    }
}

final class App
{
    public HolodeckTestAuth $authManager;

    public function __construct()
    {
        $this->authManager = new HolodeckTestAuth();
    }

    public static function getInstance(): self
    {
        static $instance;
        return $instance ??= new self();
    }
}

require __DIR__ . '/../../html/apps/admin/admin.app.php';
$app = App::getInstance();
admin_render_body($app);
