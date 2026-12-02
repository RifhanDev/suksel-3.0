/**
 * Auto-redirect to session-expired when idle SESSION_LIFETIME elapses.
 * Uses a deadline timestamp so returning to a background tab still redirects
 * immediately (browsers often throttle setTimeout in inactive tabs).
 * Deadline resets on same-origin XHR/fetch (those refresh the Laravel session).
 */
(function () {
    var cfg = window.__SESSION_IDLE__;
    if (!cfg || !cfg.expireUrl || !cfg.lifetimeMinutes) {
        return;
    }

    var lifetimeMs = Math.max(1, parseInt(cfg.lifetimeMinutes, 10) || 30) * 60 * 1000;
    var deadline = 0;
    var timer = null;
    var redirected = false;

    function goExpired() {
        if (redirected) {
            return;
        }
        redirected = true;
        window.location.href = cfg.expireUrl;
    }

    function checkExpired() {
        if (deadline && Date.now() >= deadline) {
            goExpired();
            return true;
        }
        return false;
    }

    function arm() {
        deadline = Date.now() + lifetimeMs;
        if (timer) {
            clearTimeout(timer);
        }
        timer = setTimeout(function () {
            checkExpired();
        }, lifetimeMs + 250);
    }

    function shouldTrackUrl(url) {
        if (!url) {
            return false;
        }
        try {
            var parsed = new URL(url, window.location.origin);
            return parsed.origin === window.location.origin;
        } catch (e) {
            return false;
        }
    }

    // When user comes back to this tab, redirect immediately if past deadline.
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            checkExpired();
        }
    });
    window.addEventListener('focus', checkExpired);

    if (window.jQuery) {
        window.jQuery(document).ajaxComplete(function (_event, _xhr, settings) {
            if (settings && shouldTrackUrl(settings.url)) {
                arm();
            }
        });
    }

    if (typeof window.fetch === 'function') {
        var originalFetch = window.fetch;
        window.fetch = function (input, init) {
            var url = typeof input === 'string' ? input : (input && input.url);
            return originalFetch.apply(this, arguments).then(function (response) {
                if (shouldTrackUrl(url)) {
                    arm();
                }
                return response;
            });
        };
    }

    if (window.XMLHttpRequest && window.XMLHttpRequest.prototype) {
        var open = XMLHttpRequest.prototype.open;
        var send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__sessionIdleUrl = url;
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function () {
            this.addEventListener('loadend', function () {
                if (shouldTrackUrl(this.__sessionIdleUrl)) {
                    arm();
                }
            });
            return send.apply(this, arguments);
        };
    }

    arm();
})();
