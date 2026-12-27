import { Controller } from '@hotwired/stimulus';
import { formDialog } from '../form-dialog.js';
import i18n from '../i18n.js';

/**
 * The lanes of a board (renderer: 'board'), read as HTML fragments: no Turbo needed.
 *
 * - "Load more" fetches the next cards of its lane, which hold the next button too
 *   when there are others, and puts them in the button's place.
 * - With a move URL, a card goes to another lane by dragging it or from its
 *   "Move to…" menu. The card moves at once, then the host is asked:
 *   POST id, from, to, _token. Its answers:
 *     204            moved: both lanes are read again (any 2xx that isn't HTML)
 *     200 with HTML  a form to fill in first, in a dialog; it answers as the move does
 *     422            refused: { message } in JSON, or that form again as HTML
 *     409            someone else moved it first: every lane is read again
 *   Whatever isn't a success puts the card back where it was.
 *
 * One move at a time: a lane read again while another card is on its way there
 * would show it twice, or not at all.
 */
export default class extends Controller {
    static targets = ['lane', 'refusal', 'status'];
    static values = { moveUrl: String, token: String };

    disconnect() {
        // The frame was replaced (a filter, a sort): cards still on their way
        // belong to the old query.
        this._abort?.abort();
        this._abort = null;
        this._closeMenu();
        this._dragged = null;
    }

    // ── Reading ──────────────────────────────────────────────────

    async more(event) {
        const button = event.currentTarget;
        const url = button.dataset.gvNextUrl;
        if (!url || button.disabled) return;

        const hadFocus = document.activeElement === button;
        button.disabled = true;
        button.classList.add('gv-lane__more--loading');

        try {
            const content = await this._fragment(url);
            const first = content.firstElementChild;
            button.replaceWith(content);

            // The button is gone: leave the focus where the reading goes on.
            if (hadFocus && first) {
                first.setAttribute('tabindex', '-1');
                first.focus();
            }
            this._announceRows();
        } catch (e) {
            // Keep the button, so the user can retry.
            button.disabled = false;
            button.classList.remove('gv-lane__more--loading');
        }
    }

    async _fragment(url) {
        const res = await fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
            credentials: 'same-origin',
            signal: this._signal(),
        });
        // A session that expired answers with the login page, after a redirect.
        if (!res.ok || res.redirected) throw new Error(`HTTP ${res.status}`);

        const template = document.createElement('template');
        template.innerHTML = await res.text();

        return template.content;
    }

    /** Reads lanes again: counts, totals, order, and the cards the filters now leave out. */
    async _refresh(lanes) {
        await Promise.all(lanes.map(async (lane) => {
            // Without the card just put in it: that would call for one more page.
            const shown = lane.querySelectorAll('.gv-lane__card:not(.gv-lane__card--saving)').length;
            try {
                const content = await this._fragment(lane.dataset.gvLaneUrl);
                const fresh = content.querySelector('.gv-lane');
                // As many cards as "Load more" had brought, so that nothing jumps.
                for (;;) {
                    const button = fresh.querySelector('.gv-lane__more');
                    if (!button || cardsOf(fresh).length >= shown) break;
                    button.replaceWith(await this._fragment(button.dataset.gvNextUrl));
                }
                i18n.apply(fresh);
                lane.replaceWith(fresh);
            } catch (e) {
                // The move is made all the same: the lane is only out of date.
            }
        }));
        this._announceRows();
    }

    _announceRows() {
        window.dispatchEvent(new CustomEvent('gridview:rows-appended', { detail: { element: this.element } }));
    }

    _signal() {
        this._abort ??= new AbortController();

        return this._abort.signal;
    }

    // ── Dragging ─────────────────────────────────────────────────

    drag(event) {
        // Selected text is dragged as text; a link or an image takes its card along.
        if (!(event.target instanceof Element)) return;
        if (this._moving) {
            event.preventDefault();
            return;
        }
        const card = event.currentTarget;
        this._closeMenu();
        this._dragged = card;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.clearData();
        event.dataTransfer.setData('text/plain', nameOf(card));
        event.dataTransfer.setDragImage(card, 16, 16);
        card.classList.add('gv-lane__card--dragged');
    }

    dragEnd(event) {
        this._dragged = null;
        event.currentTarget.classList.remove('gv-lane__card--dragged');
        this._mark(null);
    }

    over(event) {
        const lane = event.currentTarget;
        // Only a card of this board, and only in another lane.
        if (!this._dragged || laneOf(this._dragged) === lane) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        this._mark(lane);
    }

    leave(event) {
        // Going over a card of the lane isn't leaving it.
        if (!event.currentTarget.contains(event.relatedTarget)) this._mark(null);
    }

    drop(event) {
        const card = this._dragged;
        const lane = event.currentTarget;
        if (!card || laneOf(card) === lane) return;
        event.preventDefault();
        this._mark(null);
        this._move(card, lane, false);
    }

    _mark(over) {
        this.laneTargets.forEach((lane) => lane.classList.toggle('gv-lane--over', lane === over));
    }

    // ── The menu ─────────────────────────────────────────────────

    menu(event) {
        const button = event.currentTarget;
        const wasOpen = this._menu?.button === button;
        this._closeMenu();
        if (wasOpen || this._moving) return;

        const card = button.closest('.gv-lane__card');
        const element = document.createElement('div');
        element.className = 'gv-board-menu';
        element.setAttribute('role', 'menu');
        element.setAttribute('aria-label', `${i18n.t('board.move')} ${nameOf(card)}`);
        for (const lane of this.laneTargets) {
            if (lane === laneOf(card)) continue;
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'gv-board-menu__item';
            item.setAttribute('role', 'menuitem');
            item.tabIndex = -1;
            item.textContent = labelOf(lane);
            item.addEventListener('click', () => {
                this._closeMenu();
                this._move(card, lane, true);
            });
            element.append(item);
        }
        if (!element.firstElementChild) return;
        this.element.append(element);

        // Under the button, or above it where there's no room.
        const place = () => {
            const at = button.getBoundingClientRect();
            const { offsetWidth: width, offsetHeight: height } = element;
            const below = at.bottom + 4;
            element.style.left = `${Math.max(8, Math.min(at.right - width, window.innerWidth - width - 8))}px`;
            element.style.top = `${below + height <= window.innerHeight - 8 ? below : Math.max(8, at.top - height - 4)}px`;

            return at.bottom > 0 && at.top < window.innerHeight && at.right > 0 && at.left < window.innerWidth;
        };
        place();

        button.setAttribute('aria-expanded', 'true');
        const outside = (e) => { if (!element.contains(e.target) && !button.contains(e.target)) this._closeMenu(); };
        // It is fixed, so it follows its button until that leaves the screen.
        const moved = (e) => { if (!(e.target instanceof Node && element.contains(e.target)) && !place()) this._closeMenu(); };
        element.addEventListener('keydown', (e) => this._menuKey(e, button));
        document.addEventListener('pointerdown', outside);
        window.addEventListener('scroll', moved, true);
        window.addEventListener('resize', moved);
        this._menu = {
            button,
            close: () => {
                document.removeEventListener('pointerdown', outside);
                window.removeEventListener('scroll', moved, true);
                window.removeEventListener('resize', moved);
                button.setAttribute('aria-expanded', 'false');
                element.remove();
            },
        };
        element.firstElementChild.focus({ preventScroll: true });
    }

    _menuKey(event, button) {
        const items = [...event.currentTarget.children];
        const at = items.indexOf(document.activeElement);
        const to = {
            ArrowDown: (at + 1) % items.length,
            ArrowUp: (at - 1 + items.length) % items.length,
            Home: 0,
            End: items.length - 1,
        }[event.key];

        if (to !== undefined) {
            event.preventDefault();
            items[to].focus();
        } else if (event.key === 'Escape' || event.key === 'Tab') {
            // Tab goes on from the button, not from the end of the board.
            if (event.key === 'Escape') event.preventDefault();
            event.stopPropagation();
            this._closeMenu();
            button.focus({ preventScroll: true });
        }
    }

    _closeMenu() {
        this._menu?.close();
        this._menu = null;
    }

    // ── The move ─────────────────────────────────────────────────

    async _move(card, lane, refocus) {
        const origin = laneOf(card);
        if (this._moving || !this.moveUrlValue || !origin || origin === lane) return;
        this._moving = true;

        const id = card.dataset.gvCard;
        const name = nameOf(card);
        const before = card.nextElementSibling;
        this._refuse('');
        this.statusTarget.textContent = '';
        lane.querySelector('.gv-lane__cards').prepend(card);
        card.classList.add('gv-lane__card--saving');
        this.element.setAttribute('aria-busy', 'true');

        const data = new FormData();
        data.append('id', id);
        data.append('from', origin.dataset.gvLane);
        data.append('to', lane.dataset.gvLane);
        if (this.tokenValue) data.append('_token', this.tokenValue);
        // The form comes back with the move it belongs to, so it needn't repeat it.
        const withMove = (form) => {
            for (const [key, value] of data) if (!form.has(key)) form.append(key, value);
            return form;
        };

        let answer = await this._send(this.moveUrlValue, data);
        if (answer.form !== undefined && this.element.isConnected) {
            answer = await formDialog({
                html: answer.form,
                title: i18n.t('board.move_title', { card: name, lane: labelOf(lane) }),
                signal: this._signal(),
                submit: (form, submitter) => this._send(form.getAttribute('action') || this.moveUrlValue, withMove(new FormData(form, submitter))),
            }) ?? {};
        }

        // The frame was replaced meanwhile: the new board shows what there is.
        if (!this.element.isConnected) {
            this._moving = false;
            return;
        }
        if (!answer.moved) {
            const cards = origin.querySelector('.gv-lane__cards');
            // "Load more" may have taken the place of what followed it.
            if (before && before.parentElement === cards) cards.insertBefore(card, before);
            else cards.append(card);
        }
        if (answer.message !== undefined) this._refuse(answer.message);
        if (answer.moved) await this._refresh([origin, lane]);
        if (answer.stale) await this._refresh(this.laneTargets);

        card.classList.remove('gv-lane__card--saving');
        this.element.removeAttribute('aria-busy');
        this._moving = false;
        if (answer.moved) this.statusTarget.textContent = i18n.t('board.moved', { card: name, lane: labelOf(lane) });
        if (refocus) this._focus(id, lane.dataset.gvLane);
    }

    /** What the host answered: { moved }, { form } or { message }, with { stale } when the board is out of date. */
    async _send(url, data) {
        try {
            const res = await fetch(url, {
                method: 'POST',
                body: data,
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json, text/html' },
                credentials: 'same-origin',
            });
            if (res.redirected) throw new Error('redirected');

            const type = res.headers.get('Content-Type') ?? '';
            // The page of an error is HTML too, and no form.
            if (type.includes('html') && (res.status === 200 || res.status === 422)) return { form: await res.text() };
            if (res.ok) return { moved: true };

            const message = type.includes('json') ? (await res.json())?.message : null;
            const text = typeof message === 'string' && message !== '' ? message : null;
            if (res.status === 409) return { stale: true, message: text ?? i18n.t('board.move_conflict') };

            return { message: text ?? i18n.t('board.move_failed') };
        } catch (e) {
            return { message: i18n.t('board.move_failed') };
        }
    }

    _refuse(message) {
        this.refusalTarget.textContent = message;
        this.refusalTarget.hidden = message === '';
    }

    /** Back to the card's button, or to the lane when the filters now leave the card out. */
    _focus(id, lane) {
        const card = [...this.element.querySelectorAll('[data-gv-card]')].find((one) => one.dataset.gvCard === id);
        const target = card?.querySelector('.gv-card__move')
            ?? this.laneTargets.find((one) => one.dataset.gvLane === lane)?.querySelector('.gv-lane__title');
        if (!target) return;
        if (!target.matches('button')) target.setAttribute('tabindex', '-1');
        target.focus();
    }
}

function laneOf(card) {
    return card.closest('.gv-lane');
}

function cardsOf(lane) {
    return lane.querySelectorAll('.gv-lane__card');
}

function labelOf(lane) {
    return lane.querySelector('.gv-lane__title')?.textContent.trim() ?? lane.dataset.gvLane;
}

/** What a card is called in a message: its title, else how it starts. */
function nameOf(card) {
    const title = card.querySelector('.gv-card__title') ?? card;

    return title.textContent.trim().replace(/\s+/g, ' ').slice(0, 80);
}
