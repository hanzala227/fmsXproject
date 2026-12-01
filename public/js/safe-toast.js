/**
 * SafeToast: Global UI & Message Sanitizer for Production
 * Protects users from seeing raw SQL exceptions, PHP errors, or JavaScript "undefined" in toasts, modals, or alerts.
 */
(function(window) {
    'use strict';

    function sanitizeUserMessage(msg, fallback) {
        var defaultError = fallback || 'An unexpected error occurred. Please try again.';

        if (msg === null || msg === undefined) {
            return defaultError;
        }

        // Handle object types (e.g. Axios/Fetch error or JSON response)
        if (typeof msg === 'object') {
            if (msg.message && typeof msg.message === 'string') {
                return sanitizeUserMessage(msg.message, fallback);
            }
            if (msg.error && typeof msg.error === 'string') {
                return sanitizeUserMessage(msg.error, fallback);
            }
            if (msg.errors && typeof msg.errors === 'object') {
                try {
                    var flattened = Object.values(msg.errors).flat().join(', ');
                    if (flattened) return sanitizeUserMessage(flattened, fallback);
                } catch (e) {}
            }
            return defaultError;
        }

        var str = String(msg).trim();

        // Clean out literal undefined / null
        if (!str || str.toLowerCase() === 'undefined' || str.toLowerCase() === 'null') {
            return defaultError;
        }

        // Replace patterns like "Failed to prorate charges: undefined" -> "Failed to prorate charges."
        str = str.replace(/:\s*undefined$/i, '.')
                 .replace(/\bundefined\b/gi, '')
                 .replace(/:\s*null$/i, '.')
                 .replace(/\bnull\b/gi, '')
                 .trim();

        if (!str || str === ':' || str === 'Error:' || str === 'Failed:' || str === '.') {
            return defaultError;
        }

        // Handle expired session / CSRF token mismatch cleanly
        if (/CSRF token mismatch/i.test(str) || /TokenMismatchException/i.test(str) || /Page Expired/i.test(str)) {
            return 'Your session has expired. Please refresh the page to continue.';
        }

        // Detect raw SQL or PHP internal exception strings
        var technicalPatterns = [
            /SQLSTATE/i,
            /QueryException/i,
            /syntax error/i,
            /Column not found/i,
            /doesn't have a default value/i,
            /foreign key constraint/i,
            /Call to undefined/i,
            /Undefined variable/i,
            /Attempt to read property/i,
            /vendor\/laravel/i,
            /Illuminate\\/i,
            /Stack trace:/i,
            /at vendor\//i
        ];

        for (var i = 0; i < technicalPatterns.length; i++) {
            if (technicalPatterns[i].test(str)) {
                if (/Duplicate entry/i.test(str) || /23000/.test(str)) {
                    return 'A record with this identifier already exists in your company.';
                }
                return defaultError;
            }
        }

        return str;
    }

    window.__sanitizeUserMessage = sanitizeUserMessage;

    // Wrap window.alert
    var originalAlert = window.alert;
    window.alert = function(msg) {
        return originalAlert(sanitizeUserMessage(msg));
    };

    // Global showToast default implementation
    var activeToasts = [];
    window.showToast = function(type, msg) {
        type = type || 'info';
        var fallback = (type === 'success') ? 'Operation completed successfully.' : 'An unexpected error occurred. Please try again.';
        var cleanMsg = sanitizeUserMessage(msg, fallback);

        var container = document.getElementById('toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toast-container';
            container.style.cssText = 'position:fixed;top:20px;right:20px;z-index:999999;display:flex;flex-direction:column;gap:10px;pointer-events:none;';
            if (document.body) {
                document.body.appendChild(container);
            }
        }

        if (!container) return;

        var t = document.createElement('div');
        t.className = 'toast toast-' + type;
        var bg = type === 'success' ? '#10b981' : (type === 'error' ? '#ef4444' : (type === 'warning' ? '#f59e0b' : '#3b82f6'));
        var icon = type === 'success' ? '✓' : (type === 'error' ? '✕' : 'ℹ');

        t.style.cssText = 'background:' + bg + ';color:#ffffff;padding:12px 18px;border-radius:6px;box-shadow:0 4px 14px rgba(0,0,0,0.18);font-size:13.5px;font-family:inherit;font-weight:500;pointer-events:auto;min-width:240px;max-width:420px;line-height:1.4;display:flex;align-items:center;gap:10px;animation:safeToastIn 0.25s ease;';
        t.innerHTML = '<span style="font-size:15px;font-weight:700;">' + icon + '</span><span style="flex:1;">' + cleanMsg + '</span>';

        container.appendChild(t);

        setTimeout(function() {
            t.style.opacity = '0';
            t.style.transform = 'translateY(-10px)';
            t.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
            setTimeout(function() {
                if (t.parentNode) t.parentNode.removeChild(t);
            }, 300);
        }, 4000);
    };

    // DOM MutationObserver to intercept local page toast implementations
    if (typeof MutationObserver !== 'undefined') {
        var sanitizeElementText = function(el) {
            if (!el) return;
            var text = el.innerText || el.textContent;
            if (text && (/undefined/i.test(text) || /CSRF/i.test(text) || /SQLSTATE/i.test(text) || /QueryException/i.test(text) || /Duplicate entry/i.test(text))) {
                var clean = sanitizeUserMessage(text);
                if (clean !== text) {
                    el.textContent = clean;
                }
            }
        };

        var observer = new MutationObserver(function(mutations) {
            for (var m = 0; m < mutations.length; m++) {
                var added = mutations[m].addedNodes;
                for (var i = 0; i < added.length; i++) {
                    var node = added[i];
                    if (node.nodeType === 1) { // Element
                        if (node.id === 'toast-container' || (node.classList && (node.classList.contains('toast') || node.classList.contains('alert')))) {
                            sanitizeElementText(node);
                        } else if (node.querySelectorAll) {
                            var toasts = node.querySelectorAll('.toast, .alert, #toast-container > div');
                            for (var j = 0; j < toasts.length; j++) {
                                sanitizeElementText(toasts[j]);
                            }
                        }
                    }
                }
            }
        });

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function() {
                observer.observe(document.body, { childList: true, subtree: true });
            });
        } else if (document.body) {
            observer.observe(document.body, { childList: true, subtree: true });
        }
    }
})(window);
