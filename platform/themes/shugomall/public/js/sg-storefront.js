(function () {
    'use strict';

    var doc = document;

    doc.documentElement.classList.add('sg-js-ready');

    /* Browse sheet: open/close, Escape, focus trap, focus restore */
    var sheet = doc.querySelector('[data-sg-sheet="browse-sheet"]');
    var triggers = doc.querySelectorAll('[data-sg-toggle="browse-sheet"]');
    var closers = doc.querySelectorAll('[data-sg-close="browse-sheet"]');
    var activeTrigger = null;

    function getFocusable(root) {
        var selector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

        return Array.prototype.slice.call(root.querySelectorAll(selector)).filter(function (el) {
            return ! el.hasAttribute('hidden') && el.offsetParent !== null;
        });
    }

    function onSheetKeydown(event) {
        if (! sheet || sheet.hasAttribute('hidden')) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            closeSheet();
            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        var focusable = getFocusable(sheet);

        if (focusable.length === 0) {
            event.preventDefault();
            sheet.focus();
            return;
        }

        var first = focusable[0];
        var last = focusable[focusable.length - 1];

        if (event.shiftKey && doc.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (! event.shiftKey && doc.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }

    function openSheet(trigger) {
        if (! sheet) {
            return;
        }

        activeTrigger = trigger || null;
        sheet.removeAttribute('hidden');
        doc.body.classList.add('sg-sheet-open');

        triggers.forEach(function (item) {
            item.setAttribute('aria-expanded', 'true');
        });

        doc.addEventListener('keydown', onSheetKeydown);

        var focusable = getFocusable(sheet);

        if (focusable.length > 0) {
            focusable[0].focus();
        } else {
            sheet.focus();
        }
    }

    function closeSheet() {
        if (! sheet) {
            return;
        }

        sheet.setAttribute('hidden', '');
        doc.body.classList.remove('sg-sheet-open');
        doc.removeEventListener('keydown', onSheetKeydown);

        triggers.forEach(function (item) {
            item.setAttribute('aria-expanded', 'false');
        });

        if (activeTrigger && typeof activeTrigger.focus === 'function') {
            activeTrigger.focus();
        }

        activeTrigger = null;
    }

    if (sheet) {
        if (! sheet.hasAttribute('tabindex')) {
            sheet.setAttribute('tabindex', '-1');
        }

        triggers.forEach(function (trigger) {
            trigger.addEventListener('click', function () {
                openSheet(trigger);
            });
        });

        closers.forEach(function (closer) {
            closer.addEventListener('click', function () {
                closeSheet();
            });
        });
    }

    /* Catalog sort: copy the choice into the filter form(s) and submit. Delegated on the document. */
    doc.addEventListener('change', function (event) {
        var select = event.target;

        if (! select || ! select.matches || ! select.matches('[data-sg-sort-select]')) {
            return;
        }

        var forms = doc.querySelectorAll('form.bb-product-form-filter');

        forms.forEach(function (form) {
            var input = form.querySelector('input[name="sort-by"]');

            if (input) {
                input.value = select.value;
            }
        });

        doc.querySelectorAll('[data-sg-sort-select]').forEach(function (other) {
            other.value = select.value;
        });

        var target = doc.querySelector('.sg-catalog__rail form.bb-product-form-filter') || forms[0] || select.form;

        if (! target) {
            return;
        }

        if (typeof target.requestSubmit === 'function') {
            target.requestSubmit();
        } else {
            select.form.submit();
        }
    });

    /* Vendor registration checkbox validation errors (HTTP 422) */
    function renderCheckboxErrors(form, errors) {
        if (! form || ! errors || typeof errors !== 'object') {
            return;
        }

        Object.keys(errors).forEach(function (key) {
            var selector = 'input[name="' + String(key).replace(/"/g, '\\"') + '"]';
            var input = form.querySelector(selector);

            if (! input || input.type !== 'checkbox') {
                return;
            }

            var wrapper = input.closest('.form-check, .form-group, .mb-3, .sg-field') || input.parentElement;

            if (! wrapper) {
                return;
            }

            var existing = wrapper.querySelector('.sg-field-error');

            if (existing) {
                existing.remove();
            }

            var message = Array.isArray(errors[key]) ? errors[key].join(' ') : String(errors[key]);
            var errorEl = doc.createElement('div');

            errorEl.className = 'sg-field-error';
            errorEl.setAttribute('role', 'alert');
            errorEl.textContent = message;

            wrapper.appendChild(errorEl);
            input.setAttribute('aria-invalid', 'true');
        });
    }

    function handleValidationError(xhr, form) {
        if (! xhr || xhr.status !== 422) {
            return;
        }

        var payload = xhr.responseJSON || null;

        if (! payload) {
            try {
                payload = JSON.parse(xhr.responseText);
            } catch (e) {
                payload = null;
            }
        }

        if (! payload || ! payload.errors) {
            return;
        }

        var targetForm = form || doc.querySelector('form.become-vendor-form, form.js-base-form');

        renderCheckboxErrors(targetForm, payload.errors);
    }

    if (window.jQuery) {
        window.jQuery(doc).on('ajaxError', function (event, xhr, settings) {
            var form = settings && settings.context && settings.context.closest ? settings.context.closest('form') : null;

            handleValidationError(xhr, form || doc.querySelector('form.become-vendor-form, form.js-base-form'));
        });
    }

    window.sgStorefront = window.sgStorefront || {};
    window.sgStorefront.handleValidationError = handleValidationError;
})();
