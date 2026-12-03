import { Controller } from '@hotwired/stimulus';

/**
 * Search-as-you-type for the storefront search box (ARIA 1.2 combobox with list autocomplete).
 *
 * The server answers with ready-to-insert <li role="option"> elements (HTML escaped by Twig),
 * so images, prices and wording are those of the storefront.
 */
export default class extends Controller {
    static targets = ['input', 'listbox', 'status'];

    static values = {
        url: String,
        minLength: { type: Number, default: 2 },
        delay: { type: Number, default: 200 },
        inlineCompletion: { type: Boolean, default: true },
    };

    connect() {
        this.typed = '';
        this.canComplete = false;
        this.timer = null;
        this.request = null;
        this.activeIndex = -1;
        this.onDocumentPointerDown = (event) => {
            if (!this.element.contains(event.target)) {
                this.close();
            }
        };
        document.addEventListener('pointerdown', this.onDocumentPointerDown);
    }

    disconnect() {
        document.removeEventListener('pointerdown', this.onDocumentPointerDown);
        clearTimeout(this.timer);
        this.request?.abort();
    }

    get options() {
        return Array.from(this.listboxTarget.querySelectorAll('[role="option"]'));
    }

    get isOpen() {
        return !this.listboxTarget.hidden;
    }

    onInput(event) {
        clearTimeout(this.timer);

        // What the user typed, without the completion that is still selected after the caret.
        const input = this.inputTarget;
        this.typed = input.value.slice(0, input.selectionStart ?? input.value.length);

        // Never complete while deleting (it would undo Backspace) or while an IME is composing.
        this.canComplete = !(event?.isComposing || event?.inputType?.startsWith('delete'));

        const query = this.typed.trim();
        if (query.length < this.minLengthValue) {
            this.request?.abort();
            this.close();

            return;
        }

        this.timer = setTimeout(() => this.fetchSuggestions(query), this.delayValue);
    }

    onFocus() {
        if (this.options.length > 0 && this.inputTarget.value.trim().length >= this.minLengthValue) {
            this.open();
        }
    }

    onKeydown(event) {
        switch (event.key) {
            case 'ArrowDown':
                event.preventDefault();
                if (!this.isOpen) {
                    this.options.length > 0 ? this.open() : this.onInput();

                    return;
                }
                this.moveActive(1);
                break;
            case 'ArrowUp':
                event.preventDefault();
                if (this.isOpen) {
                    this.moveActive(-1);
                }
                break;
            case 'Home':
            case 'End':
                // Keep the caret movement of the text field.
                break;
            case 'Enter':
                if (this.isOpen && this.activeIndex >= 0) {
                    event.preventDefault();
                    this.navigateTo(this.options[this.activeIndex]);
                }
                break;
            case 'Escape':
                if (this.hasPendingCompletion()) {
                    // First press: drop the proposed completion, keep what was typed.
                    event.preventDefault();
                    this.inputTarget.setRangeText('', this.inputTarget.selectionStart, this.inputTarget.selectionEnd, 'end');
                } else if (this.isOpen) {
                    event.preventDefault();
                    this.close();
                } else if (this.inputTarget.value !== '') {
                    this.inputTarget.value = '';
                }
                break;
            case 'Tab':
                this.close();
                break;
        }
    }

    // Keeps the focus in the input when clicking in the list.
    onListboxMouseDown(event) {
        event.preventDefault();
    }

    onListboxClick(event) {
        const option = event.target.closest('[role="option"]');
        if (option && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
            event.preventDefault();
            this.navigateTo(option);
        }
    }

    onListboxHover(event) {
        const option = event.target.closest('[role="option"]');
        if (option) {
            this.setActive(this.options.indexOf(option));
        }
    }

    async fetchSuggestions(query) {
        this.request?.abort();
        const request = new AbortController();
        this.request = request;

        const url = new URL(this.urlValue, window.location.origin);
        url.searchParams.set('q', query);

        try {
            const response = await fetch(url, {
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: request.signal,
            });

            if (response.status !== 200) {
                this.close();

                return;
            }

            this.render(await response.text());
        } catch (error) {
            if (error.name !== 'AbortError') {
                this.close();
            }
        }
    }

    render(html) {
        const template = document.createElement('template');
        template.innerHTML = html.trim();

        const status = template.content.querySelector('[data-status]');
        this.listboxTarget.replaceChildren(template.content);

        this.options.forEach((option, index) => {
            option.id = `${this.listboxTarget.id}-option-${index}`;
            option.setAttribute('aria-selected', 'false');
        });

        if (this.options.length === 0) {
            this.close();

            return;
        }

        this.setActive(-1);
        this.open();
        this.statusTarget.textContent = status?.dataset.status ?? '';

        const completion = this.inlineComplete();
        if (completion) {
            this.statusTarget.textContent += ` ${completion}`;
        }
    }

    hasPendingCompletion() {
        const input = this.inputTarget;

        return this.inlineCompletionValue && input.selectionStart !== input.selectionEnd && input.selectionEnd === input.value.length;
    }

    /**
     * Completes the input in place, like a browser address bar: the typed text is kept and the
     * rest of the first matching suggestion (terms first, then products) is added and selected.
     * Returns the completed text, or null when nothing was completed.
     */
    inlineComplete() {
        const input = this.inputTarget;
        const typed = this.typed;

        // Skip stale answers: the field must be untouched since the request, caret at the end.
        if (
            !this.inlineCompletionValue
            || !this.canComplete
            || typed === ''
            || input.value !== typed
            || document.activeElement !== input
            || input.selectionStart !== typed.length
            || input.selectionEnd !== typed.length
        ) {
            return null;
        }

        const normalize = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
        const wanted = normalize(typed);

        for (const option of this.options) {
            const candidate = option.dataset.completion;
            if (candidate && candidate.length > typed.length && normalize(candidate.slice(0, typed.length)) === wanted) {
                input.value = typed + candidate.slice(typed.length);
                input.setSelectionRange(typed.length, input.value.length);

                return input.value;
            }
        }

        return null;
    }

    open() {
        this.listboxTarget.hidden = false;
        this.inputTarget.setAttribute('aria-expanded', 'true');
    }

    close() {
        this.listboxTarget.hidden = true;
        this.inputTarget.setAttribute('aria-expanded', 'false');
        this.inputTarget.removeAttribute('aria-activedescendant');
        this.activeIndex = -1;
        this.options.forEach((option) => option.setAttribute('aria-selected', 'false'));
    }

    moveActive(step) {
        const count = this.options.length;
        if (count === 0) {
            return;
        }

        // From "nothing selected" (-1): down goes to the first option, up to the last.
        const next = this.activeIndex === -1 ? (step > 0 ? 0 : count - 1) : (this.activeIndex + step + count) % count;
        this.setActive(next);
        this.options[next].scrollIntoView({ block: 'nearest' });
    }

    setActive(index) {
        this.activeIndex = index;
        this.options.forEach((option, i) => option.setAttribute('aria-selected', i === index ? 'true' : 'false'));

        if (index >= 0) {
            this.inputTarget.setAttribute('aria-activedescendant', this.options[index].id);
        } else {
            this.inputTarget.removeAttribute('aria-activedescendant');
        }
    }

    navigateTo(option) {
        const target = new URL(option.dataset.url, window.location.origin);

        // The URLs are generated by the server; never follow anything leaving the shop.
        if (target.origin === window.location.origin) {
            window.location.assign(target);
        }
    }
}
