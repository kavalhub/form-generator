(function () {
    const FIELD_STATE_CLASSES = ['is-valid', 'is-invalid'];
    const FIELD_ERROR_SELECTORS = '.invalid-feedback,.fg-field-error';

    function collectPageData() {
        const body = new FormData();
        document.querySelectorAll('form').forEach((form) => {
            new FormData(form).forEach((value, key) => {
                body.append(key, value);
            });
        });
        return body;
    }

    function mergeHrefIntoBody(body, href) {
        if (!href) {
            return body;
        }
        const url = new URL(href, window.location.href);
        url.searchParams.forEach((value, key) => {
            body.set(key, value);
        });
        return body;
    }

    function applyUrlState(form) {
        const mode = form && form.dataset ? form.dataset.fgUrlState : null;
        if (!mode) {
            return;
        }
        const params = new URLSearchParams();
        collectPageData().forEach((value, key) => {
            params.append(key, value);
        });
        const url = `${window.location.pathname}?${params}`;
        if (mode === 'pushState') {
            history.pushState(null, '', url);
        } else {
            history.replaceState(null, '', url);
        }
    }

    function applyResponse(data) {
        if (!data || !Array.isArray(data.REPLACE)) {
            return;
        }

        data.REPLACE.forEach((patch) => {
            const el = document.getElementById(patch.ID);
            if (!el) {
                return;
            }

            if (Object.prototype.hasOwnProperty.call(patch, 'HTML')) {
                el.outerHTML = patch.HTML;
                return;
            }

            FIELD_STATE_CLASSES.forEach((className) => el.classList.remove(className));
            if (patch.CLASS) {
                el.classList.add(patch.CLASS);
            }

            const host = el.parentElement || el;
            host.querySelectorAll(FIELD_ERROR_SELECTORS).forEach((node) => node.remove());
            if (patch.ERROR) {
                el.insertAdjacentHTML('afterend', patch.ERROR);
            }
        });

        const message = document.getElementById('simple-ajax-message');
        if (message && data.MESSAGE) {
            message.textContent = data.MESSAGE;
        }
    }

    async function send(trigger, options) {
        const opts = options || {};
        const form = (trigger && trigger.form)
            || (trigger && trigger.closest && trigger.closest('form'))
            || document.querySelector('form[data-fg-url-state]')
            || document.querySelector('form');

        const url = (form && form.getAttribute('action')) || window.location.href;
        const body = collectPageData();

        if (opts.href) {
            mergeHrefIntoBody(body, opts.href);
        }

        if (trigger && trigger.name && trigger.value !== undefined
            && (trigger.type === 'submit' || trigger.tagName === 'BUTTON')) {
            body.set(trigger.name, trigger.value);
        }

        if (trigger && trigger.id) {
            body.set('action', trigger.id);
        }

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body,
            });
            if (!response.ok) {
                console.error('AJAX HTTP error:', response.statusText);
                return;
            }
            const data = await response.json();
            applyResponse(data);
            applyUrlState(form);
        } catch (error) {
            console.error('AJAX error:', error);
        }
    }

    function fromAjaxTarget(event) {
        const el = event.target;
        if (!(el instanceof Element) || !el.matches('[data-fg-ajax]')) {
            return;
        }
        send(el);
    }

    document.addEventListener('change', fromAjaxTarget);
    document.addEventListener('input', fromAjaxTarget);

    document.addEventListener('click', (event) => {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) {
            return;
        }

        const paginatorLink = target.closest('.js-paginator-ajax a[href]');
        if (paginatorLink) {
            event.preventDefault();
            send(paginatorLink, { href: paginatorLink.getAttribute('href') || '' });
            return;
        }

        const el = target.closest('[data-fg-ajax]');
        if (!el) {
            return;
        }

        if (el.tagName === 'A') {
            event.preventDefault();
            send(el, { href: el.getAttribute('href') || '' });
            return;
        }

        if (el.type === 'submit' || el.tagName === 'BUTTON') {
            event.preventDefault();
            send(el);
        }
    });
})();
