(function () {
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

    async function send(el, options) {
        const opts = options || {};
        const form = el.form || (el.closest && el.closest('form'));
        const url = (form && form.getAttribute('action')) || window.location.href;
        const scope = form || document;
        const body = new FormData();

        scope.querySelectorAll('[data-fg-ajax]').forEach((element) => {
            if (!element.name || element.disabled) {
                return;
            }
            if ((element.type === 'checkbox' || element.type === 'radio') && !element.checked) {
                return;
            }
            body.append(element.name, element.value);
        });

        if (opts.href) {
            mergeHrefIntoBody(body, opts.href);
        }

        if (el && el.name && el.value !== undefined
            && (el.type === 'submit' || el.tagName === 'BUTTON')) {
            body.set(el.name, el.value);
        }

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body,
            });

            if (!response.ok) {
                console.error('Ошибка сети:', response.statusText);
                return;
            }

            const data = await response.json();

            if (data && Array.isArray(data.REPLACE)) {
                data.REPLACE.forEach((item) => {
                    const targetEl = document.getElementById(item.ID);

                    if (targetEl && Object.prototype.hasOwnProperty.call(item, 'HTML')) {
                        targetEl.outerHTML = item.HTML;
                    } else if (!targetEl) {
                        console.warn(`Элемент с ID "${item.ID}" не найден в DOM для замены.`);
                    }
                });
            }
        } catch (error) {
            console.error('Ошибка при обработке AJAX-запроса:', error);
        }
    }

    function fromTarget(event) {
        const el = event.target;
        if (!(el instanceof Element) || !el.matches('[data-fg-ajax]')) {
            return;
        }
        send(el);
    }

    document.addEventListener('change', fromTarget);
    document.addEventListener('input', fromTarget);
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
