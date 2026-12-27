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
      // Skip if we're already managing the close operation (e.g., via history.back() call)
      if (this.isClosingViaBack) return;
      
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

          // Prevent body scrolling when modal opens
          document.body.style.overflow = 'hidden';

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
          // Only do this if we're not already in a stack-based close operation
          if (!this.isClosingViaBack && history.state && history.state.modalId === modalEl.id) {
            // Set flag to prevent popstate from closing the next modal
            this.isClosingViaBack = true;
            history.back();
            setTimeout(() => {
              this.isClosingViaBack = false;
            }, 50);
          }

          // Re-enable body scrolling if no modals are open
          if (this.stack.length === 0) {
            document.body.style.overflow = '';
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
   * The onCloseStart callback handles stack management and history navigation.
   * This keeps the close logic simple and lets the history/popstate mechanism
   * determine what modal (if any) should be visible next.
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
