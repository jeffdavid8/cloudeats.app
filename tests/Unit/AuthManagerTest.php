<?php

namespace MediaBrain\Tests\Unit;

use PHPUnit\Framework\TestCase;
use MediaBrain\Tests\TestCase as MediaBrainTestCase;

require_once __DIR__ . '/../../html/includes/AuthManager.php';

class AuthManagerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Clean session before each test
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        // Clean up after each test
        $_SESSION = [];
        parent::tearDown();
    }

    public function testCsrfTokenGeneration()
    {
        $token1 = \AuthManager::csrfToken();
        $token2 = \AuthManager::csrfToken();
        
        // Should return same token on subsequent calls
        $this->assertEquals($token1, $token2);
        
        // Token should be non-empty
        $this->assertNotEmpty($token1);
        
        // Token should be in session
        $this->assertArrayHasKey('csrf_token', $_SESSION);
        $this->assertEquals($token1, $_SESSION['csrf_token']);
    }

    public function testValidCsrfValidation()
    {
        $token = \AuthManager::csrfToken();
        
        // Valid token should validate
        $this->assertTrue(\AuthManager::validateCsrf($token));
    }

    public function testInvalidCsrfValidation()
    {
        // Invalid token should fail
        $this->assertFalse(\AuthManager::validateCsrf('invalid-token'));
        
        // Empty token should fail
        $this->assertFalse(\AuthManager::validateCsrf(''));
        
        // Null token should fail
        $this->assertFalse(\AuthManager::validateCsrf(null));
    }

    public function testCheckCredentialsAcceptsEmailAddress()
    {
        $db = new \PDO('sqlite::memory:');
        $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, email TEXT, password TEXT, active INTEGER, last_login TEXT)');
        $insert = $db->prepare('INSERT INTO users (id, username, email, password, active) VALUES (1, ?, ?, ?, 1)');
        $insert->execute(['neighbor-customer', 'customer@example.com', password_hash('correct horse battery staple', PASSWORD_DEFAULT)]);

        $auth = new \AuthManager($db);

        $this->assertTrue($auth->checkCredentials('customer@example.com', 'correct horse battery staple'));
        $this->assertSame('neighbor-customer', $_SESSION['user']['username']);
    }

    public function testSessionManagement()
    {
        // Test session starting
        \AuthManager::manageSession();
        
        // Session should be active
        $this->assertEquals(PHP_SESSION_ACTIVE, session_status());
    }

    public function testRequireLoginRedirection()
    {
        // This test needs to capture headers, which is complex in unit tests
        // We'll test this in integration tests instead
        $this->markTestSkipped('Header testing requires integration test setup');
    }

    private function requireAdminAs(int $userId, bool $api): string
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../fixtures/require-admin-worker.php', (string)$userId, $api ? '1' : '0'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($process), $error);

        return $output;
    }

    public function testRequireAdminBlocksAnonymousAndNormalUsers()
    {
        $denied = '{"error":"Admin privileges required"}|403';
        $this->assertSame($denied, $this->requireAdminAs(0, true));
        // The session claims the name "admin", but the account id is a normal user.
        $this->assertSame($denied, $this->requireAdminAs(2, true));

        $page = $this->requireAdminAs(2, false);
        $this->assertStringContainsString('location.replace', $page);
        $this->assertStringNotContainsString('allowed', $page);
    }

    public function testRequireAdminAllowsAdmins()
    {
        $this->assertSame('allowed|200', $this->requireAdminAs(1, true));
    }

    public function testTokenGeneration()
    {
        $token1 = \AuthManager::csrfToken();
        
        // Clear session and generate new token
        unset($_SESSION['csrf_token']);
        $token2 = \AuthManager::csrfToken();
        
        // Should be different tokens
        $this->assertNotEquals($token1, $token2);
        
        // Both should be valid lengths
        $this->assertGreaterThan(10, strlen($token1));
        $this->assertGreaterThan(10, strlen($token2));
    }
}
?>