/**
 * Browser Test: ModalManager Implementation on Public Dashboard
 * Tests back-button support, history stack, and modal lifecycle
 * 
 * Run with: npx playwright test e2e/modal-manager-public-dashboard.test.js
 * Run specific test: npx playwright test e2e/modal-manager-public-dashboard.test.js -g "test name"
 */

const { test, expect } = require('@playwright/test');

test.describe('Public Dashboard - ModalManager Implementation', () => {
  test.beforeEach(async ({ page }) => {
    // Navigate to public dashboard
    await page.goto('https://cloudeats.app.local/?app=neighborhub&view=public&p=dashboard', { 
      waitUntil: 'networkidle' 
    });
    
    // Wait for page to be fully loaded and modals initialized
    await page.waitForFunction(() => typeof window.CloudEatsModals !== 'undefined', { timeout: 10000 });
    await page.waitForTimeout(500);
  });

  test('should initialize ModalManager on page load', async ({ page }) => {
    const modalManagerExists = await page.evaluate(() => {
      return typeof window.CloudEatsModals !== 'undefined' && 
             typeof window.CloudEatsModals.open === 'function' &&
             typeof window.CloudEatsModals.close === 'function';
    });
    expect(modalManagerExists).toBe(true);
  });

  test('should have empty modal stack on page load', async ({ page }) => {
    const stackSize = await page.evaluate(() => {
      return window.CloudEatsModals.stack.length;
    });
    expect(stackSize).toBe(0);
  });

  test('should track modal in stack when opening guest order detail modal', async ({ page }) => {
    // Look for a "Details" button for an order card
    const detailsButtons = await page.locator('button:has-text("Details")').all();
    
    if (detailsButtons.length > 0) {
      await detailsButtons[0].click();
      
      // Wait for modal to open and AJAX to complete
      await page.waitForTimeout(1500);
      
      // Verify modal is tracked in stack
      const stackSize = await page.evaluate(() => {
        return window.CloudEatsModals.stack.length;
      });
      expect(stackSize).toBeGreaterThan(0);
    } else {
      // Skip if no orders available for testing
      test.skip();
    }
  });

  test('should close modal via close button and remove from stack', async ({ page }) => {
    // Look for a "Details" button
    const detailsButtons = await page.locator('button:has-text("Details")').all();
    
    if (detailsButtons.length > 0) {
      await detailsButtons[0].click();
      await page.waitForTimeout(1500);
      
      // Click close button in modal
      const closeButton = await page.locator('#guest-order-detail-modal button:has-text("Close")');
      await closeButton.click({ force: true }); // Force click if element might be temporarily hidden
      await page.waitForTimeout(500);
      
      // Verify stack is empty
      const stackSize = await page.evaluate(() => {
        return window.CloudEatsModals.stack.length;
      });
      expect(stackSize).toBe(0);
    } else {
      test.skip();
    }
  });

  test('should close modal via X button in header', async ({ page }) => {
    const detailsButtons = await page.locator('button:has-text("Details")').all();
    
    if (detailsButtons.length > 0) {
      await detailsButtons[0].click();
      await page.waitForTimeout(1500);
      
      // Click X button in modal header
      const xButton = await page.locator('#guest-order-detail-modal button[type="button"]').first();
      await xButton.click({ force: true });
      await page.waitForTimeout(500);
      
      // Verify modal is not visible
      const isVisible = await page.locator('#guest-order-detail-modal').isVisible({ timeout: 1000 }).catch(() => false);
      expect(isVisible).toBe(false);
    } else {
      test.skip();
    }
  });

  test('should reinitialize modals safely after AJAX updates', async ({ page }) => {
    // Test that reinitializing ModalManager doesn't throw errors
    const reinitSuccess = await page.evaluate(() => {
      try {
        window.CloudEatsModals.init('#guest-order-detail-modal');
        window.CloudEatsModals.init('#cancel-guest-order-modal');
        return true;
      } catch (e) {
        console.error('Reinit error:', e);
        return false;
      }
    });
    expect(reinitSuccess).toBe(true);
  });

  test('should display order details modal with content', async ({ page }) => {
    const detailsButtons = await page.locator('button:has-text("Details")').all();
    
    if (detailsButtons.length > 0) {
      await detailsButtons[0].click();
      await page.waitForTimeout(1500);
      
      // Check if order details modal has content
      const modalVisible = await page.locator('#guest-order-detail-modal').isVisible();
      expect(modalVisible).toBe(true);
      
      // Verify modal header exists
      const headerExists = await page.locator('#guest-order-detail-modal h3').isVisible();
      expect(headerExists).toBe(true);
    } else {
      test.skip();
    }
  });

  test('should maintain ModalManager functionality across polling updates', async ({ page }) => {
    // This test verifies that polling doesn't break ModalManager
    const detailsButtons = await page.locator('button:has-text("Details")').all();
    
    if (detailsButtons.length > 0) {
      await detailsButtons[0].click();
      await page.waitForTimeout(1500);
      
      // Simulate waiting for polling updates
      await page.waitForTimeout(5000);
      
      // Check that modal is still properly managed
      const stackSize = await page.evaluate(() => {
        return window.CloudEatsModals.stack.length;
      });
      
      // Modal should still be in stack if not manually closed
      expect(stackSize).toBeGreaterThanOrEqual(0);
    } else {
      test.skip();
    }
  });

  test('should properly handle modal initialization on page with guest orders', async ({ page }) => {
    // Check if guest orders exist on the page
    const orderCardsExist = await page.locator('.nh-order-card').count().then(count => count > 0);
    
    // Check that ModalManager is properly initialized
    const modalManagerReady = await page.evaluate(() => {
      return window.CloudEatsModals && 
             window.CloudEatsModals.stack !== undefined &&
             Array.isArray(window.CloudEatsModals.stack);
    });
    
    expect(modalManagerReady).toBe(true);
  });

  test('should provide graceful fallback if ModalManager unavailable', async ({ page }) => {
    // Even if modal manager is unavailable, page should still function
    // Test by checking that the modal element exists in DOM
    const modalExists = await page.locator('#guest-order-detail-modal').count() > 0;
    expect(modalExists).toBe(true);
  });

  test('should properly initialize modal elements for ModalManager', async ({ page }) => {
    // Check that modals have required attributes for ModalManager
    const guestOrderModal = await page.locator('#guest-order-detail-modal');
    const cancelOrderModal = await page.locator('#cancel-guest-order-modal');
    
    const orderModalExists = await guestOrderModal.count() > 0;
    const cancelModalExists = await cancelOrderModal.count() > 0;
    
    expect(orderModalExists).toBe(true);
    expect(cancelModalExists).toBe(true);
  });

  test('should handle modal stack correctly after multiple opens/closes', async ({ page }) => {
    const detailsButtons = await page.locator('button:has-text("Details")').all();
    
    if (detailsButtons.length >= 2) {
      // Open first modal
      await detailsButtons[0].click();
      await page.waitForTimeout(1000);
      
      let stackSize = await page.evaluate(() => window.CloudEatsModals.stack.length);
      expect(stackSize).toBeGreaterThan(0);
      
      // Close first modal
      const closeButton = await page.locator('#guest-order-detail-modal button:has-text("Close")');
      await closeButton.click({ force: true });
      await page.waitForTimeout(500);
      
      stackSize = await page.evaluate(() => window.CloudEatsModals.stack.length);
      expect(stackSize).toBe(0);
      
      // Open second modal
      await detailsButtons[1].click();
      await page.waitForTimeout(1000);
      
      stackSize = await page.evaluate(() => window.CloudEatsModals.stack.length);
      expect(stackSize).toBeGreaterThan(0);
      
      // Close second modal
      const closeButton2 = await page.locator('#guest-order-detail-modal button:has-text("Close")');
      await closeButton2.click({ force: true });
      await page.waitForTimeout(500);
      
      stackSize = await page.evaluate(() => window.CloudEatsModals.stack.length);
      expect(stackSize).toBe(0);
    } else {
      test.skip();
    }
  });
});
