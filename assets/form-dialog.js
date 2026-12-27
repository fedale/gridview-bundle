import i18n from './i18n.js';

/**
 * A dialog around a form the server sent as HTML. `submit(form, submitter)` posts
 * it and resolves to what the server answered:
 *   - { form: html }     → the form again, with its errors: shown in place of this one;
 *   - { message: text }  → a refusal: shown above the form, which stays as filled in
 *                          (not with `stale`: then there is nothing left to retry);
 *   - anything else      → closes the dialog, which resolves to it.
 * Closing it (Cancel, ✕, Escape, the backdrop, `signal`) resolves to null. A button
 * of the form cancels with `data-gv-cancel`.
 *
 * It lives on <body>: the grid is inside its filter form, and a form can't hold
 * another. Stimulus controllers in the HTML connect as anywhere in the page.
 */
export function formDialog({ html, title, submit, signal }) {
    return new Promise((resolve) => {
        const opener = document.activeElement;
        const host = document.createElement('div');
        // For the --gv-* variables and the scoped styles (see prompt-modal.js).
        host.setAttribute('data-gridview', '');
        host.innerHTML = `
            <div class="gv-modal gv-open">
                <div class="gv-modal__dialog gv-modal__dialog--sm" role="dialog" aria-modal="true" tabindex="-1">
                    <div class="gv-modal__header">
                        <h2 class="gv-modal__title"></h2>
                        <button type="button" class="gv-modal__close" data-gv-cancel>&times;</button>
                    </div>
                    <div class="gv-alert gv-alert--danger" role="alert" hidden></div>
                    <div class="gv-modal__body"></div>
                </div>
            </div>`;
        const dialog = host.querySelector('[role="dialog"]');
        const alert = host.querySelector('[role="alert"]');
        const body = host.querySelector('.gv-modal__body');
        host.querySelector('.gv-modal__title').textContent = title;
        dialog.setAttribute('aria-label', title);
        host.querySelector('.gv-modal__close').setAttribute('aria-label', i18n.t('crud.close'));

        let done = false;
        let sending = false;

        const close = (result) => {
            if (done) return;
            done = true;
            document.removeEventListener('keydown', onKey);
            signal?.removeEventListener('abort', cancel);
            host.remove();
            if (opener?.isConnected) opener.focus();
            resolve(result);
        };
        // Once sent, the answer decides: closing would hide a move that was made.
        const cancel = () => { if (!sending || signal?.aborted) close(null); };

        const show = (content) => {
            body.innerHTML = content;
            i18n.apply(body);
            const invalid = body.querySelector('[aria-invalid="true"]');
            (invalid ?? focusable(body).find((el) => el.matches('input, select, textarea')) ?? dialog).focus();
        };

        const onKey = (e) => {
            // A picker of a field may have used the key already.
            if (e.key === 'Escape' && !e.defaultPrevented) cancel();
            if (e.key !== 'Tab' || !dialog.contains(document.activeElement)) return;
            const inside = focusable(dialog);
            const edge = e.shiftKey ? inside[0] : inside[inside.length - 1];
            if (document.activeElement === edge || document.activeElement === dialog) {
                e.preventDefault();
                (e.shiftKey ? inside[inside.length - 1] : inside[0])?.focus();
            }
        };

        host.addEventListener('mousedown', (e) => { if (e.target === host.firstElementChild) cancel(); });
        host.addEventListener('click', (e) => {
            if (!e.target.closest('[data-gv-cancel]')) return;
            e.preventDefault();
            cancel();
        });
        host.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (sending) return;
            sending = true;
            const submitter = e.submitter;
            // Read before disabling: a disabled button isn't sent.
            const answering = submit(e.target, submitter);
            if (submitter) submitter.disabled = true;
            alert.hidden = true;

            const answer = await answering;
            sending = false;
            if (done) return;
            if (answer.form !== undefined) {
                show(answer.form);
            } else if (answer.message !== undefined && !answer.stale) {
                alert.textContent = answer.message;
                alert.hidden = false;
                if (submitter) submitter.disabled = false;
            } else {
                close(answer);
            }
        });
        document.addEventListener('keydown', onKey);
        signal?.addEventListener('abort', cancel);

        document.body.appendChild(host);
        show(html);
    });
}

function focusable(root) {
    return [...root.querySelectorAll('a[href], button, input, select, textarea, [tabindex]:not([tabindex="-1"])')]
        .filter((el) => !el.disabled && el.type !== 'hidden' && el.offsetParent !== null);
}
