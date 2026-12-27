import { Controller } from '@hotwired/stimulus';

/**
 * The lanes of a board (renderer: 'board'). "Load more" fetches the next cards of
 * its lane as an HTML fragment, which holds the next button too when there are
 * others, and puts it in the button's place. No Turbo needed.
 */
export default class extends Controller {
    disconnect() {
        // The frame was replaced (a filter, a sort): cards still on their way
        // belong to the old query.
        this._abort?.abort();
        this._abort = null;
    }

    async more(event) {
        const button = event.currentTarget;
        const url = button.dataset.gvNextUrl;
        if (!url || button.disabled) return;

        this._abort ??= new AbortController();
        const hadFocus = document.activeElement === button;
        button.disabled = true;
        button.classList.add('gv-lane__more--loading');

        try {
            const res = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                credentials: 'same-origin',
                signal: this._abort.signal,
            });
            // A session that expired answers with the login page, after a redirect.
            if (!res.ok || res.redirected) throw new Error(`HTTP ${res.status}`);

            const template = document.createElement('template');
            template.innerHTML = await res.text();
            const first = template.content.firstElementChild;
            button.replaceWith(template.content);

            // The button is gone: leave the focus where the reading goes on.
            if (hadFocus && first) {
                first.setAttribute('tabindex', '-1');
                first.focus();
            }
            window.dispatchEvent(new CustomEvent('gridview:rows-appended', { detail: { element: this.element } }));
        } catch (e) {
            // Keep the button, so the user can retry.
            button.disabled = false;
            button.classList.remove('gv-lane__more--loading');
        }
    }
}
