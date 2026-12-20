/**
 * Search term suggestions for the KERN search fields.
 *
 * KERN has no autocomplete component. This follows the ARIA 1.2 combobox pattern with a
 * listbox popup: focus stays in the field, the arrow keys move aria-activedescendant
 * through the terms, Enter searches for the highlighted one, Escape closes the list. A
 * polite status message says how many terms there are, because a screen reader does not
 * announce the listbox while focus is in the field.
 *
 * The terms come from EXT:solr's suggest endpoint, page type 7384 on the page the form
 * submits to. Without JavaScript, or when the endpoint fails, the field is a plain
 * search field.
 */
const FIELD = 'input[data-kernt3-suggest]';
const MIN_LENGTH = 2;
const DELAY = 250;

let fieldCount = 0;

/**
 * @param {HTMLInputElement} input
 */
function enhance(input) {
    if (!input.form) {
        return;
    }
    const id = `kernt3-suggest-${++fieldCount}`;

    const list = document.createElement('ul');
    list.id = id;
    list.className = 'kernt3-suggest';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', input.dataset.kernt3SuggestLabel || '');
    list.hidden = true;

    const status = document.createElement('div');
    status.className = 'kern-sr-only';
    status.setAttribute('role', 'status');

    const anchor = input.parentElement;
    anchor.classList.add('kernt3-suggest-anchor');
    anchor.append(list, status);

    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', id);
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('autocomplete', 'off');

    let timer;
    let request;
    let active = -1;

    const options = () => [...list.querySelectorAll('[role="option"]')];

    const close = () => {
        clearTimeout(timer);
        request?.abort();
        list.hidden = true;
        list.replaceChildren();
        status.textContent = '';
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    };

    const highlight = (index) => {
        const all = options();
        all.forEach((option, i) => option.setAttribute('aria-selected', String(i === index)));
        active = index;
        input.setAttribute('aria-activedescendant', all[index].id);
        all[index].scrollIntoView({block: 'nearest'});
    };

    const choose = (term) => {
        input.value = term;
        close();
        input.form.requestSubmit();
    };

    const render = (terms) => {
        list.replaceChildren(...terms.map((term, index) => {
            const option = document.createElement('li');
            option.id = `${id}-${index}`;
            option.className = 'kernt3-suggest__option';
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.textContent = term;
            // mousedown, not click: a click would blur the field first and close the list.
            option.addEventListener('mousedown', (event) => {
                event.preventDefault();
                choose(term);
            });
            return option;
        }));
        active = -1;
        input.removeAttribute('aria-activedescendant');
        list.hidden = terms.length === 0;
        input.setAttribute('aria-expanded', String(terms.length > 0));
        status.textContent = terms.length > 0
            ? (input.dataset.kernt3SuggestCount || '').replace('%d', String(terms.length))
            : '';
    };

    const load = async (query) => {
        request?.abort();
        request = new AbortController();
        const url = new URL(input.form.action, window.location.href);
        url.searchParams.set('type', '7384');
        url.searchParams.set('tx_solr[queryString]', query);
        try {
            const response = await fetch(url, {signal: request.signal, headers: {Accept: 'application/json'}});
            const data = response.ok ? await response.json() : {};
            render(Object.keys(data.suggestions || {}));
        } catch (error) {
            if (error.name !== 'AbortError') {
                close();
            }
        }
    };

    input.addEventListener('input', () => {
        clearTimeout(timer);
        const query = input.value.trim();
        if (query.length < MIN_LENGTH) {
            close();
            return;
        }
        timer = setTimeout(() => load(query), DELAY);
    });

    input.addEventListener('keydown', (event) => {
        const all = options();
        if (event.key === 'ArrowDown' && all.length > 0) {
            event.preventDefault();
            highlight((active + 1) % all.length);
        } else if (event.key === 'ArrowUp' && all.length > 0) {
            event.preventDefault();
            highlight(active <= 0 ? all.length - 1 : active - 1);
        } else if (event.key === 'Enter' && active >= 0) {
            event.preventDefault();
            choose(all[active].textContent);
        } else if (event.key === 'Escape' && !list.hidden) {
            event.preventDefault();
            close();
        }
    });

    input.addEventListener('blur', close);
}

document.querySelectorAll(FIELD).forEach(enhance);
