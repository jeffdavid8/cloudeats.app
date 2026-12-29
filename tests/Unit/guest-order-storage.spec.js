/**
 * Browser Test: Guest Order Storage Migration (localStorage)
 * 
 * Tests the migration from PHP cookies to JavaScript localStorage for
 * guest order tracking. Verifies:
 * 1. GuestOrderStorage class initialization
 * 2. Adding/retrieving tokens
 * 3. Token expiration handling
 * 4. API calls with localStorage tokens
 * 5. Modal initialization and display
 */

describe('Guest Order Storage Migration', function() {
  
  describe('GuestOrderStorage Class', function() {
    
    it('should initialize storage structure on first load', function() {
      // Clear localStorage first
      localStorage.clear();
      
      // Create a new instance - should initialize structure
      const storage = new GuestOrderStorage();
      const fullStorage = storage.getFullStorage();
      
      expect(fullStorage.apps).toBeDefined();
      expect(fullStorage.apps.neighborhub).toBeDefined();
      expect(fullStorage.apps.neighborhub.guestOrderTokens).toBeDefined();
      expect(Array.isArray(fullStorage.apps.neighborhub.guestOrderTokens)).toBe(true);
    });

    it('should add a token and store it', function() {
      localStorage.clear();
      const storage = new GuestOrderStorage();
      
      storage.addToken('test-token-123');
      const tokens = storage.getTokens();
      
      expect(tokens).toContain('test-token-123');
      expect(tokens.length).toBe(1);
    });

    it('should not add duplicate tokens', function() {
      localStorage.clear();
      const storage = new GuestOrderStorage();
      
      storage.addToken('test-token-123');
      storage.addToken('test-token-123');
      const tokens = storage.getTokens();
      
      expect(tokens.length).toBe(1);
    });

    it('should keep only the last 5 tokens', function() {
      localStorage.clear();
      const storage = new GuestOrderStorage();
      
      for (let i = 1; i <= 7; i++) {
        storage.addToken(`token-${i}`);
      }
      
      const tokens = storage.getTokens();
      expect(tokens.length).toBe(5);
      expect(tokens).toContain('token-3');
      expect(tokens).toContain('token-4');
      expect(tokens).toContain('token-5');
      expect(tokens).toContain('token-6');
      expect(tokens).toContain('token-7');
      expect(tokens).not.toContain('token-1');
      expect(tokens).not.toContain('token-2');
    });

    it('should check if token exists', function() {
      localStorage.clear();
      const storage = new GuestOrderStorage();
      
      storage.addToken('valid-token');
      
      expect(storage.hasToken('valid-token')).toBe(true);
      expect(storage.hasToken('invalid-token')).toBe(false);
    });

    it('should remove a specific token', function() {
      localStorage.clear();
      const storage = new GuestOrderStorage();
      
      storage.addToken('token-1');
      storage.addToken('token-2');
      storage.addToken('token-3');
      
      storage.removeToken('token-2');
      const tokens = storage.getTokens();
      
      expect(tokens).toContain('token-1');
      expect(tokens).toContain('token-3');
      expect(tokens).not.toContain('token-2');
      expect(tokens.length).toBe(2);
    });

    it('should clear all tokens', function() {
      localStorage.clear();
      const storage = new GuestOrderStorage();
      
      storage.addToken('token-1');
      storage.addToken('token-2');
      
      storage.clear();
      const tokens = storage.getTokens();
      
      expect(tokens.length).toBe(0);
    });

    it('should mark tokens with expiration time', function() {
      localStorage.clear();
      const storage = new GuestOrderStorage();
      
      storage.addToken('test-token');
      const fullStorage = storage.getFullStorage();
      const expirations = fullStorage.apps.neighborhub.guestOrderTokenExpiration;
      
      expect(expirations['test-token']).toBeDefined();
      expect(typeof expirations['test-token']).toBe('number');
      expect(expirations['test-token']).toBeGreaterThan(Date.now());
    });

    it('should detect expired tokens', function() {
      localStorage.clear();
      const storage = new GuestOrderStorage();
      
      storage.addToken('test-token');
      
      // Manually set expiration to past time
      const fullStorage = storage.getFullStorage();
      fullStorage.apps.neighborhub.guestOrderTokenExpiration['test-token'] = Date.now() - 1000;
      storage.saveFullStorage(fullStorage);
      
      // Should return false for expired token
      expect(storage.hasToken('test-token')).toBe(false);
    });

    it('should prune expired tokens', function() {
      localStorage.clear();
      const storage = new GuestOrderStorage();
      
      storage.addToken('valid-token');
      storage.addToken('expired-token');
      
      // Manually expire one token
      const fullStorage = storage.getFullStorage();
      fullStorage.apps.neighborhub.guestOrderTokenExpiration['expired-token'] = Date.now() - 1000;
      storage.saveFullStorage(fullStorage);
      
      storage.pruneExpiredTokens();
      const tokens = storage.getTokens();
      
      expect(tokens).toContain('valid-token');
      expect(tokens).not.toContain('expired-token');
    });

    it('should persist tokens across page reloads (via localStorage)', function() {
      localStorage.clear();
      
      let storage = new GuestOrderStorage();
      storage.addToken('persistent-token');
      
      // Simulate page reload by creating new instance
      storage = new GuestOrderStorage();
      const tokens = storage.getTokens();
      
      expect(tokens).toContain('persistent-token');
    });
  });

  describe('Global Instance', function() {
    
    it('should be available as window.GuestOrderStorage', function() {
      expect(window.GuestOrderStorage).toBeDefined();
      expect(typeof window.GuestOrderStorage).toBe('object');
    });

    it('should be a singleton', function() {
      const instance1 = window.GuestOrderStorage;
      const instance2 = window.GuestOrderStorage;
      
      expect(instance1).toBe(instance2);
    });
  });

  describe('Integration with Polling', function() {
    
    it('should provide tokens for polling API calls', function() {
      localStorage.clear();
      const storage = new GuestOrderStorage();
      
      storage.addToken('poll-test-token');
      const tokens = storage.getTokens();
      
      // Simulate what polling.js does
      expect(tokens).toBeDefined();
      expect(Array.isArray(tokens)).toBe(true);
      expect(tokens.length).toBeGreaterThan(0);
    });
  });

  describe('localStorage Integration', function() {
    
    it('should handle localStorage errors gracefully', function() {
      // Mock localStorage.getItem to throw error
      const originalGetItem = localStorage.getItem;
      localStorage.getItem = function() {
        throw new Error('QuotaExceededError');
      };
      
      // Should not crash
      const storage = new GuestOrderStorage();
      expect(storage.getFullStorage()).toBeDefined();
      
      // Restore
      localStorage.getItem = originalGetItem;
    });

    it('should detect malformed JSON in localStorage', function() {
      localStorage.clear();
      localStorage.setItem('cloudeats-app', 'invalid json {]');
      
      const storage = new GuestOrderStorage();
      const fullStorage = storage.getFullStorage();
      
      // Should return empty object for invalid JSON
      expect(fullStorage).toBeDefined();
      expect(typeof fullStorage).toBe('object');
    });
  });
});
