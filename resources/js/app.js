import './bootstrap';
import * as Turbo from "@hotwired/turbo";
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';

// Disable Turbo progress bar completely
if (Turbo && Turbo.config && Turbo.config.drive) {
    Turbo.config.drive.progressBarDelay = 999999999;
} else if (Turbo && Turbo.setProgressBarDelay) {
    Turbo.setProgressBarDelay(999999999);
}

// Global registry to store listeners registered by inline/body scripts for cleanup
const pageListeners = [];
const originalAddEventListener = EventTarget.prototype.addEventListener;

EventTarget.prototype.addEventListener = function(type, listener, ...args) {
    // We only track listeners registered on window or document while tracking is enabled.
    // This avoids tracking listeners on standard DOM elements (which are automatically cleaned up when destroyed)
    // and listeners registered by global libraries during initial boot.
    if (window.__turbo_tracking_listeners && (this === window || this === document)) {
        pageListeners.push({ target: this, type, listener, args });
    }
    
    // Intercept DOMContentLoaded and load registration. After a Turbo navigation the
    // document is already loaded, so these callbacks would never run. Run them now.
    if ((type === 'DOMContentLoaded' || type === 'load') && (this === document || this === window)) {
        const alreadyFired = type === 'load'
            ? document.readyState === 'complete'
            : (document.readyState === 'interactive' || document.readyState === 'complete');

        if (alreadyFired) {
            // Using setTimeout to defer execution until the call stack clears, matching native async-like behavior.
            setTimeout(() => {
                try {
                    if (typeof listener === 'function') {
                        listener.call(this, new Event(type));
                    } else if (listener && typeof listener.handleEvent === 'function') {
                        listener.handleEvent(new Event(type));
                    }
                } catch (e) {
                    console.error("Error executing deferred " + type + " listener:", e);
                }
            }, 0);
            return;
        }
    }

    return originalAddEventListener.call(this, type, listener, ...args);
};

// Global Turbo listeners must survive page changes. Register them with the original
// addEventListener, so cleanupPageListeners() below never removes them.
function onDocument(type, handler) {
    originalAddEventListener.call(document, type, handler);
}

// Cleanup routine called before rendering a new Turbo page
window.cleanupPageListeners = function() {
    while (pageListeners.length > 0) {
        const { target, type, listener, args } = pageListeners.pop();
        try {
            target.removeEventListener(type, listener, ...args);
        } catch (e) {
            console.error("Error removing listener during Turbo page transition:", e);
        }
    }
};

// Automatically run cleanup when Turbo replaces the page body
onDocument('turbo:before-render', () => {
    if (typeof window.cleanupPageListeners === 'function') {
        window.cleanupPageListeners();
    }
    if (window.Alpine) {
        try {
            // Only destroy the main content area; keep permanent elements (sidebar) intact.
            var contentRoot = document.querySelector('.main-content-wrapper');
            if (contentRoot) window.Alpine.destroyTree(contentRoot);
        } catch (e) {
            console.warn("Error destroying Alpine tree before Turbo render:", e);
        }
    }
});

// Reinitialize Alpine components after Turbo renders new content AND executes inline scripts
// Without waiting for turbo:load, inline x-data factory functions in @stack('scripts') are not yet defined
let needsAlpineInitAfterTurboRender = false;
onDocument('turbo:render', () => {
    needsAlpineInitAfterTurboRender = true;
});
onDocument('turbo:load', () => {
    if (needsAlpineInitAfterTurboRender) {
        needsAlpineInitAfterTurboRender = false;
        if (window.Alpine) {
            // Init the new page content; permanent elements are already initialized.
            var contentRoot = document.querySelector('.main-content-wrapper');
            if (contentRoot) window.Alpine.initTree(contentRoot);
        }
    }
});

// Safety net: the preloader must never stay on screen after a page is ready.
onDocument('turbo:load', () => {
    const preloader = document.getElementById('global-preloader');
    if (preloader) {
        preloader.style.opacity = '0';
        preloader.style.visibility = 'hidden';
    }
});

Alpine.plugin(collapse);

// Global store for quote modal state - accessible from any expression regardless of scope
Alpine.store('quoteModal', {
    step: 1,
    selectedQuote: null
});

window.Alpine = Alpine;

// Global card-style popup modal (replaces alert/toast for clear messages)
window.showCardPopup = function (message) {
    const existing = document.getElementById('card-popup-overlay');
    if (existing) existing.remove();
    const overlay = document.createElement('div');
    overlay.id = 'card-popup-overlay';
    overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,0.45);display:flex;align-items:center;justify-content:center;z-index:99999;';
    const card = document.createElement('div');
    card.style.cssText = 'background:#fff;border-radius:8px;box-shadow:0 10px 30px rgba(0,0,0,0.3);padding:20px 24px;max-width:360px;width:90%;text-align:center;font-family:Arial,Helvetica,sans-serif;';
    const msg = document.createElement('div');
    msg.style.cssText = 'font-size:14px;color:#1e293b;margin-bottom:16px;line-height:1.4;';
    msg.textContent = message || '';
    const btn = document.createElement('button');
    btn.textContent = 'OK';
    btn.style.cssText = 'background:#2563eb;color:#fff;border:none;padding:8px 24px;font-size:13px;font-weight:700;border-radius:4px;cursor:pointer;';
    btn.onclick = function () { overlay.remove(); };
    overlay.onclick = function (e) { if (e.target === overlay) overlay.remove(); };
    card.appendChild(msg);
    card.appendChild(btn);
    overlay.appendChild(card);
    document.body.appendChild(overlay);
    return overlay;
};

Alpine.start();

