Modal Manager with Back Button Support
https://share.google/aimode/bMvLKw8vbufKpXzSq



To manage stacked Materialize CSS modals cleanly across CloudEats.app, you can encapsulate the stack and history synchronization inside a reusable ModalManager class.
This class provides simple .init(), .open(), and .close() wrappers, automatically preserves any custom Materialize callbacks (onOpenStart, onCloseStart, etc.), and safely handles dynamically injected AJAX modals.

ModalManager Class

Save this in a core script file (e.g., modal-manager.js) that loads before your page-specific scripts:
javascript
class ModalManager {
  constructor() {
    this.stack = [];
    this.isClosingViaBack = false;
    this.initPopStateListener();
  }

  /**
   * Listen for the mobile hardware / browser back button
   */
  initPopStateListener() {
    window.addEventListener('popstate', () => {
      if (this.stack.length === 0) return;

      const topModalId = this.stack[this.stack.length - 1];
      const topModalEl = document.getElementById(topModalId);

      if (topModalEl) {
        const instance = M.Modal.getInstance(topModalEl);
        if (instance && instance.isOpen) {
          this.isClosingViaBack = true;
          instance.close();
          setTimeout(() => {
            this.isClosingViaBack = false;
          }, 50);
        }
      }
    });
  }

  /**
   * Initialize one or more modals using a CSS selector, NodeList, or Element
   * - Note - this system uses the class attribute "modal mb-modal-fixed" for consistent 
   *   full viewport styling
   */
  init(target = '.modal', customOptions = {}) {
    const elements = typeof target === 'string'
      ? document.querySelectorAll(target)
      : (target instanceof Element ? [target] : target);

    elements.forEach((el) => {
      if (!el.id) {
        console.warn('ModalManager: Modal element is missing an ID attribute.', el);
        return;
      }

      // Prevent duplicate initializations if re-run after AJAX updates
      if (M.Modal.getInstance(el)) return;

      const mergedOptions = Object.assign({}, customOptions, {
        onOpenStart: (modalEl) => {
          if (!this.stack.includes(modalEl.id)) {
            this.stack.push(modalEl.id);
          }
          history.pushState({ modalDepth: this.stack.length, modalId: modalEl.id }, '');

          if (typeof customOptions.onOpenStart === 'function') {
            customOptions.onOpenStart.call(this, modalEl);
          }
        },
        onCloseStart: (modalEl) => {
          const index = this.stack.indexOf(modalEl.id);
          if (index > -1) {
            this.stack.splice(index, 1);
          }

          // Pop the matching history state if closed via overlay/close button
          if (!this.isClosingViaBack && history.state && history.state.modalId === modalEl.id) {
            history.back();
          }

          if (typeof customOptions.onCloseStart === 'function') {
            customOptions.onCloseStart.call(this, modalEl);
          }
        }
      });

      M.Modal.init(el, mergedOptions);
    });
  }

  /**
   * Programmatically open a modal by ID (auto-initializes if not yet initialized)
   */
  open(modalId, customOptions = {}) {
    const el = document.getElementById(modalId);
    if (!el) return;

    let instance = M.Modal.getInstance(el);
    if (!instance) {
      this.init(el, customOptions);
      instance = M.Modal.getInstance(el);
    }
    instance.open();
  }

  /**
   * Programmatically close a modal by ID
   */
  close(modalId) {
    const el = document.getElementById(modalId);
    if (!el) return;

    const instance = M.Modal.getInstance(el);
    if (instance && instance.isOpen) {
      instance.close();
    }
  }
}

// Create a global singleton instance for CloudEats
window.CloudEatsModals = new ModalManager();
Use code with caution.

How to Use It on CloudEats.app


1. Initialize Existing Page Modals

On page load, initialize your standard modals (such as your Sign In, Create your account, or My Vault modals): [1] (http://cloudeats.app)
javascript
document.addEventListener('DOMContentLoaded', () => {
  // Initialize all standard modals on the page
  CloudEatsModals.init('.modal');

  // Or initialize a specific modal with custom callbacks
  CloudEatsModals.init('#signup-modal', {
    dismissible: true,
    onOpenEnd: () => {
      document.getElementById('signup-name')?.focus();
    }
  });
});
Use code with caution.

2. Open or Close Modals Programmatically

Instead of fetching M.Modal.getInstance(...) every time, you can trigger modals directly by ID—even if you haven't manually called .init() on them yet:
javascript
// Opens the modal and automatically registers it in the history stack
CloudEatsModals.open('login-modal');

// Closes it and cleans up the history entry
CloudEatsModals.close('login-modal');
Use code with caution.

3. Dynamic / AJAX-Injected Modals

Whenever you inject new HTML modals dynamically (for example, loading store details or menu item customizations from "Around your corner"), call CloudEatsModals.init() on the new container or selector: [1] (http://cloudeats.app)
javascript
// After injecting new modal markup into the DOM:
CloudEatsModals.init('#dynamic-item-modal');
Use code with caution.
Because .init() checks M.Modal.getInstance(el) first, calling CloudEatsModals.init('.modal') multiple times after AJAX updates is completely safe and won't double-bind existing modals.
If you'd like to expand this utility for CloudEats.app, I can help you:
Add Materialize Sidenav support (like your main navigation drawer) to the exact same back-button stackAdd a MutationObserver so any modal injected into the DOM via AJAX auto-initializes without needing an extra .init() call
