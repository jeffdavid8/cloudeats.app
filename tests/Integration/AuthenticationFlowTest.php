<?php

namespace MediaBrain\Tests\Integration;

use PHPUnit\Framework\TestCase;

class AuthenticationFlowTest extends TestCase
{
    private \AuthManager $auth;

    protected function setUp(): void
    {
        parent::setUp();
        clearTestSession();
        // Clean any output buffers
        if (ob_get_length()) {
            ob_clean();
        }

        $db = new \PDO('sqlite::memory:');
        $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, username TEXT, role TEXT, is_admin INTEGER)');
        $db->exec("INSERT INTO users VALUES (1, 'admin', 'admin', 1), (2, 'normaluser', 'user', 0), (3, 'testuser', 'user', 0)");
        $this->auth = new \AuthManager($db);
    }

    protected function tearDown(): void
    {
        clearTestSession();
        if (ob_get_length()) {
            ob_clean();
        }
        parent::tearDown();
    }

    public function testAnonymousUserAccess()
    {
        // Test that non-logged-in users have no session data
        $this->assertEmpty($_SESSION);
        
        // Test that admin check fails for anonymous users
        $this->assertFalse($this->auth->userIsAdmin(null));
        $this->assertFalse($this->auth->userIsAdmin(''));
        
        // Anonymous should not be admin via array format either
        $this->assertFalse($this->auth->userIsAdmin([]));
    }

    public function testNormalUserSession()
    {
        // Create a normal user session
        $user = createTestUserSession('normaluser', false);
        
        // Verify session format
        $this->assertIsArray($user);
        $this->assertArrayHasKey('username', $user);
        $this->assertArrayHasKey('role', $user);
        $this->assertArrayHasKey('is_admin', $user);
        
        // Verify normal user is not admin
        $this->assertFalse($user['is_admin']);
        $this->assertEquals('user', $user['role']);
        $this->assertFalse($this->auth->userIsAdmin(['id' => 2] + $user));
    }

    public function testAdminUserSession()
    {
        // Create an admin user session using the special 'admin' username
        $user = createTestUserSession('admin', true);
        
        // Verify admin privileges
        $this->assertTrue($user['is_admin']);
        $this->assertEquals('admin', $user['role']);
        $this->assertTrue($this->auth->userIsAdmin(['id' => 1] + $user));
    }

    public function testSessionArrayIsMatchedByIdNotDisplayName()
    {
        // A social-login display name must not inherit another account's admin rights.
        $this->assertFalse($this->auth->userIsAdmin(['id' => 2, 'username' => 'admin', 'is_admin' => true]));
        $this->assertFalse($this->auth->userIsAdmin(['username' => 'admin']));
    }

    public function testLegacyStringUserCheck()
    {
        // Test legacy string-based user checking (for backward compatibility)
        $this->assertTrue($this->auth->userIsAdmin('admin'));
        $this->assertFalse($this->auth->userIsAdmin('user'));
        $this->assertFalse($this->auth->userIsAdmin('normaluser'));
    }

    public function testSessionTimeout()
    {
        // Set up an old session activity
        $_SESSION['last_activity'] = time() - 3600; // 1 hour ago
        
        // This should trigger session cleanup
        \AuthManager::manageSession();
        
        // Session should have been refreshed with new activity time
        $this->assertGreaterThan(time() - 10, $_SESSION['last_activity']);
    }

    public function testCsrfTokenPersistence()
    {
        // Generate a token
        $token1 = \AuthManager::csrfToken();
        
        // Same session should return same token
        $token2 = \AuthManager::csrfToken();
        $this->assertEquals($token1, $token2);
        
        // Token should persist in session
        $this->assertEquals($token1, $_SESSION['csrf_token']);
    }

    public function testCsrfTokenValidation()
    {
        $token = \AuthManager::csrfToken();
        
        // Valid tokens should validate
        $this->assertTrue(\AuthManager::validateCsrf($token));
        
        // Tampered tokens should fail
        $this->assertFalse(\AuthManager::validateCsrf($token . 'x'));
        $this->assertFalse(\AuthManager::validateCsrf(substr($token, 1)));
        
        // Empty/null should fail
        $this->assertFalse(\AuthManager::validateCsrf(''));
        $this->assertFalse(\AuthManager::validateCsrf(null));
    }

    public function testUserSessionTransition()
    {
        // Start as anonymous
        $this->assertEmpty($_SESSION);
        
        // Login as normal user
        createTestUserSession('testuser', false);
        $this->assertFalse($this->auth->userIsAdmin(['id' => 3] + $_SESSION['user']));
        
        // Clear session (logout)
        clearTestSession();
        $this->assertEmpty($_SESSION);
        
        // Login as admin
        createTestUserSession('admin', true);
        $this->assertTrue($this->auth->userIsAdmin(['id' => 1] + $_SESSION['user']));
    }
}
?>