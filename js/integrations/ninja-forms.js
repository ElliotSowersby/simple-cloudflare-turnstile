/* Ninja Forms: submissions are JSON built from Ninja Forms' own field models, so the widget's inputs are sent as "extra" data. */
(function () {
    var names = ['cf-turnstile-response', 'cfturnstile_failsafe', 'g-recaptcha-response'];

    function container(formId) {
        return document.getElementById('nf-form-' + formId + '-cont');
    }

    function init() {
        if (typeof nfRadio === 'undefined') {
            return false;
        }
        // Ninja Forms draws its fields (and our widget) in JS, and draws them again whenever it re-renders them,
        // e.g. when it clears the form after a submission. A redrawn widget is a new, empty element, so once
        // Ninja Forms has finished drawing, queue any empty widget the render queue doesn't know about.
        var pending = false, seen = {};
        function scan() {
            pending = false;
            var queue = window.cfturnstileQueue = window.cfturnstileQueue || [];
            document.querySelectorAll('.nf-form-cont .cf-turnstile').forEach(function (el) {
                var id = el.id.replace(/^cf-turnstile/, '');
                // Let Turnstile forget the widget that was drawn before.
                if (seen[id] && seen[id] !== el && !seen[id].isConnected && typeof turnstile !== 'undefined') {
                    try { turnstile.remove(seen[id]); } catch (e) {}
                }
                seen[id] = el;
                if (!el.firstElementChild && !el.cfturnstileQueued && queue.indexOf(id) < 0) {
                    queue.push(id);
                }
                var input = el.querySelector('[name="cf-turnstile-response"]');
                if (input && input.value && typeof window.turnstileNinjaCallback === 'function') {
                    window.turnstileNinjaCallback();
                }
            });
            if (window.cfturnstileRender) {
                window.cfturnstileRender();
            }
        }
        nfRadio.channel('fields').on('render:view', function () {
            if (!pending) {
                pending = true;
                setTimeout(scan, 0);
            }
        });
        nfRadio.channel('forms').on('before:submit', function (formModel) {
            var cont = container(formModel.get('id'));
            if (!cont) {
                return;
            }
            var channel = nfRadio.channel('form-' + formModel.get('id'));
            names.forEach(function (name) {
                var input = cont.querySelector('[name="' + name + '"]');
                // Ninja Forms keeps "extra" between submissions, so never leave a spent token behind.
                if (input) {
                    channel.request('add:extra', name, input.value);
                } else {
                    channel.request('remove:extra', name);
                }
            });
        });
        // The token was spent on the submission, so get a new one.
        nfRadio.channel('forms').on('submit:response', function (response, textStatus, jqXHR, formId) {
            var cont = container(formId);
            if (!cont || typeof turnstile === 'undefined') {
                return;
            }
            cont.querySelectorAll('.cf-turnstile').forEach(function (el) {
                if (el.firstElementChild && el.offsetParent) {
                    try { turnstile.reset(el); } catch (e) {}
                }
            });
        });
        return true;
    }

    // Delay JS plugins can load Ninja Forms long after this file (which they leave alone), so keep checking.
    (function start() {
        if (!init()) {
            setTimeout(start, 250);
        }
    })();
})();
