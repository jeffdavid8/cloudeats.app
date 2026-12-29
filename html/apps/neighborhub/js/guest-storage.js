/**
 * GuestOrderStorage
 *
 * Manages guest order tracking tokens in browser localStorage.
 * Replaces server-side cookie management with client-side storage.
 *
 * Features:
 * - Store tracking tokens for guest checkout orders
 * - Keep only last 5 orders
 * - Auto-expire tokens after 7 days
 * - Provides clean API for adding, retrieving, and clearing tokens
 */

class GuestOrderStorage {
  constructor() {
    this.storageKey = "cloudeats-app";
    this.tokensPath = "apps.neighborhub.guestOrderTokens";
    this.expirationKey = "apps.neighborhub.guestOrderTokenExpiration";
    this.maxTokens = 5;
    this.expirationDays = 7;
    this.init();
  }

  /**
   * Initialize storage structure if needed
   */
  init() {
    const storage = this.getFullStorage();
    if (!storage.apps) storage.apps = {};
    if (!storage.apps.neighborhub) {
      storage.apps.neighborhub = {
        guestOrderTokens: [],
        guestOrderTokenExpiration: {},
      };
    } else {
      if (!storage.apps.neighborhub.guestOrderTokens) {
        storage.apps.neighborhub.guestOrderTokens = [];
      }
      if (!storage.apps.neighborhub.guestOrderTokenExpiration) {
        storage.apps.neighborhub.guestOrderTokenExpiration = {};
      }
    }
    this.saveFullStorage(storage);
    this.pruneExpiredTokens();
  }

  /**
   * Get full storage object
   */
  getFullStorage() {
    try {
      const raw = localStorage.getItem(this.storageKey);
      return raw ? JSON.parse(raw) : {};
    } catch (e) {
      console.error("[GuestOrderStorage] Failed to parse localStorage:", e);
      return {};
    }
  }

  /**
   * Save full storage object
   */
  saveFullStorage(storage) {
    try {
      localStorage.setItem(this.storageKey, JSON.stringify(storage));
    } catch (e) {
      console.error("[GuestOrderStorage] Failed to save to localStorage:", e);
    }
  }

  /**
   * Get all current guest order tokens
   * @returns {string[]} Array of tracking tokens
   */
  getTokens() {
    const storage = this.getFullStorage();
    return storage.apps?.neighborhub?.guestOrderTokens || [];
  }

  /**
   * Add a new tracking token for a guest order
   * Keeps only last 5 orders and sets expiration
   * @param {string} token - Tracking token from checkout
   */
  addToken(token) {
    if (!token) return;

    const storage = this.getFullStorage();
    let tokens = storage.apps.neighborhub.guestOrderTokens || [];

    // Add token if not already present
    if (!tokens.includes(token)) {
      tokens.push(token);
    }

    // Keep only last 5 tokens
    tokens = tokens.slice(-this.maxTokens);

    // Set expiration timestamp (7 days from now)
    const expirationTime = Date.now() + this.expirationDays * 24 * 60 * 60 * 1000;

    storage.apps.neighborhub.guestOrderTokens = tokens;
    if (!storage.apps.neighborhub.guestOrderTokenExpiration) {
      storage.apps.neighborhub.guestOrderTokenExpiration = {};
    }
    storage.apps.neighborhub.guestOrderTokenExpiration[token] = expirationTime;

    this.saveFullStorage(storage);

    console.log(
      `[GuestOrderStorage] Added token: ${token}, Total tokens: ${tokens.length}`,
    );
  }

  /**
   * Check if a token exists and is not expired
   * @param {string} token - Tracking token to check
   * @returns {boolean} True if token exists and is valid
   */
  hasToken(token) {
    if (!token) return false;

    const storage = this.getFullStorage();
    const tokens = storage.apps?.neighborhub?.guestOrderTokens || [];
    const expirations = storage.apps?.neighborhub?.guestOrderTokenExpiration || {};

    if (!tokens.includes(token)) return false;

    // Check if expired
    const expirationTime = expirations[token];
    if (expirationTime && Date.now() > expirationTime) {
      this.removeToken(token);
      return false;
    }

    return true;
  }

  /**
   * Remove a specific token
   * @param {string} token - Tracking token to remove
   */
  removeToken(token) {
    const storage = this.getFullStorage();
    let tokens = storage.apps?.neighborhub?.guestOrderTokens || [];

    tokens = tokens.filter((t) => t !== token);

    storage.apps.neighborhub.guestOrderTokens = tokens;

    // Clean up expiration record
    if (storage.apps.neighborhub.guestOrderTokenExpiration) {
      delete storage.apps.neighborhub.guestOrderTokenExpiration[token];
    }

    this.saveFullStorage(storage);
  }

  /**
   * Clear all guest order tokens
   */
  clear() {
    const storage = this.getFullStorage();
    storage.apps.neighborhub.guestOrderTokens = [];
    storage.apps.neighborhub.guestOrderTokenExpiration = {};
    this.saveFullStorage(storage);
    console.log("[GuestOrderStorage] Cleared all tokens");
  }

  /**
   * Remove expired tokens from storage
   * Called periodically to clean up old entries
   */
  pruneExpiredTokens() {
    const storage = this.getFullStorage();
    const tokens = storage.apps?.neighborhub?.guestOrderTokens || [];
    const expirations = storage.apps?.neighborhub?.guestOrderTokenExpiration || {};
    const now = Date.now();

    let hadExpired = false;

    tokens.forEach((token) => {
      const expirationTime = expirations[token];
      if (expirationTime && now > expirationTime) {
        this.removeToken(token);
        hadExpired = true;
      }
    });

    if (hadExpired) {
      console.log("[GuestOrderStorage] Pruned expired tokens");
    }
  }

  /**
   * Debug: Print current state
   */
  debug() {
    const tokens = this.getTokens();
    const storage = this.getFullStorage();
    const expirations = storage.apps?.neighborhub?.guestOrderTokenExpiration || {};

    console.group("[GuestOrderStorage] Debug Info");
    console.log("Current tokens:", tokens);
    console.log("Token count:", tokens.length);
    tokens.forEach((token) => {
      const exp = expirations[token];
      const remaining = exp ? Math.round((exp - Date.now()) / 1000 / 60 / 60) : "unknown";
      console.log(`  - ${token} (expires in ${remaining}h)`);
    });
    console.groupEnd();
  }
}

// Global instance
window.GuestOrderStorage = window.GuestOrderStorage || new GuestOrderStorage();
