document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-users-search]');
    if (!form) {
        return;
    }

    const input = form.elements.q;
    const results = document.querySelector('[data-users-search-results]');
    const pagination = document.querySelector('[data-users-search-pagination]');
    const status = document.querySelector('[data-users-search-status]');
    const error = document.querySelector('[data-users-search-error]');
    let timer;
    let pending;

    const cancelSearch = () => {
        window.clearTimeout(timer);
        pending?.abort();
    };

    async function search() {
        const request = new AbortController();
        pending = request;
        const url = new URL(form.action);
        const term = input.value.trim();
        if (term) {
            url.searchParams.set('q', term);
        }

        error.hidden = true;
        results.setAttribute('aria-busy', 'true');

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: request.signal,
            });
            if (response.status === 401 && !request.signal.aborted) {
                window.location.assign(url);
                return;
            }
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data = await response.json();
            if (request.signal.aborted) {
                return;
            }

            results.innerHTML = data.rows;
            pagination.innerHTML = data.pagination;
            status.textContent = data.total === 1 ? '1 usuario encontrado.' : `${data.total} usuarios encontrados.`;
            results.dispatchEvent(new Event('crud:results-updated', { bubbles: true }));
            window.history.replaceState(window.history.state, '', url);
        } catch {
            if (!request.signal.aborted) {
                error.hidden = false;
            }
        } finally {
            if (pending === request) {
                results.removeAttribute('aria-busy');
                pending = undefined;
            }
        }
    }

    function queueSearch() {
        cancelSearch();
        timer = window.setTimeout(search, 200);
    }

    input.addEventListener('compositionstart', cancelSearch);
    input.addEventListener('compositionend', queueSearch);
    input.addEventListener('input', (event) => {
        if (!event.isComposing) {
            queueSearch();
        }
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        cancelSearch();
        void search();
    });
});
