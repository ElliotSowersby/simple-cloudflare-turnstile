/* WS Form: forms are built in JS, so the widget is added from its template once the form has rendered. */
(function () {

    // WS Form only renders its own Turnstile field after its own copy of api.js calls back, and doesn't
    // load that copy when api.js is already on the page. So tell it when our copy is ready.
    function nativeReady() {
        var tries = 0;
        (function wait() {
            if (window.wsf_turnstile_loaded !== false) {
                return;
            }
            if (window.turnstile && typeof window.turnstile.render === 'function') {
                window.wsf_turnstile_loaded = true;
            } else if (++tries < 300) {
                setTimeout(wait, 100);
            }
        })();
    }

    function addWidget(canvas) {
        nativeReady();
        // The template is printed straight after its form (WS Form can change the form's ID in JS).
        var tpl = canvas.nextElementSibling;
        if (!tpl || !tpl.matches('template.cfturnstile-wsform')) {
            tpl = canvas.id && document.querySelector('template.cfturnstile-wsform[data-form="' + canvas.id + '"]');
        }
        if (!tpl || canvas.querySelector('.cf-turnstile, input[name="cfturnstile_failsafe"]')) {
            return;
        }
        var wrap = document.createElement('div');
        wrap.className = 'cfturnstile-wsform-wrap';
        wrap.style.flex = '0 0 100%';
        wrap.style.maxWidth = '100%';
        wrap.style.boxSizing = 'border-box';
        wrap.appendChild(document.importNode(tpl.content, true));
        var submits = canvas.querySelectorAll('button[type="submit"], input[type="submit"]');
        var submit = submits.length ? submits[submits.length - 1] : null;
        var field = submit && submit.closest('.wsf-field-wrapper');
        if (field) {
            // A full-width row of its own, with the same gutter as the form's fields.
            var style = window.getComputedStyle(field);
            wrap.style.paddingLeft = style.paddingLeft;
            wrap.style.paddingRight = style.paddingRight;
            field.parentNode.insertBefore(wrap, field);
        } else {
            canvas.appendChild(wrap);
        }
        // The first copy is already queued by the page; a form that renders again needs its widget queued again,
        // and Turnstile can forget the one that was drawn before.
        var widget = wrap.querySelector('.cf-turnstile');
        if (widget && tpl.cfturnstileUsed) {
            (window.cfturnstileQueue = window.cfturnstileQueue || []).push(widget.id.replace(/^cf-turnstile/, ''));
        }
        if (tpl.cfturnstileUsed && tpl.cfturnstileUsed !== true && !tpl.cfturnstileUsed.isConnected && typeof turnstile !== 'undefined') {
            try { turnstile.remove(tpl.cfturnstileUsed); } catch (err) {}
        }
        tpl.cfturnstileUsed = widget || true;
        if (window.cfturnstileRender) {
            window.cfturnstileRender();
        }
    }

    // WS Form fires its events through jQuery. Delay JS plugins can hold jQuery and WS Form back while
    // running this file (which they leave alone) straight away, so wait for jQuery and catch up.
    (function start() {
        var $ = window.jQuery;
        if (!$) {
            setTimeout(start, 250);
            return;
        }
        $(document).on('wsf-rendered', function (e, form, formId, instanceId, formObj, canvasObj) {
            if (canvasObj && canvasObj[0]) {
                addWidget(canvasObj[0]);
            }
        });
        // The token was spent on the submission, so get a new one (WS Form resets its own captchas the same way).
        $(document).on('wsf-submit-success wsf-submit-error', function (e, form, formId, instanceId, formObj, canvasObj) {
            if (typeof turnstile === 'undefined' || !canvasObj) {
                return;
            }
            canvasObj.find('.cf-turnstile').each(function () {
                try { turnstile.reset(this); } catch (err) {}
            });
        });
        document.querySelectorAll('.wsf-form').forEach(function (canvas) {
            if (canvas.closest('[data-wsf-rendered]')) {
                addWidget(canvas);
            }
        });
    })();

})();
