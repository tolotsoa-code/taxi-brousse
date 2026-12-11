document.addEventListener('submit', function (event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.dataset.confirm !== 'true') {
        return;
    }

    const message = form.dataset.confirmMessage || 'Confirmer cette action ?';
    if (!window.confirm(message)) {
        event.preventDefault();
    }
});

document.addEventListener('change', function (event) {
    const select = event.target;
    if (!(select instanceof HTMLSelectElement) || !(select.form instanceof HTMLFormElement)) {
        return;
    }

    if (select.form.dataset.submitOnChange === 'true') {
        select.form.requestSubmit();
    }
});

document.addEventListener('input', function (event) {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.dataset.routeSearch === undefined) {
        return;
    }

    const browser = input.closest('[data-route-browser]');
    if (browser instanceof HTMLElement) {
        updateRouteBrowser(browser);
    }
});

document.addEventListener('click', function (event) {
    const button = event.target instanceof Element ? event.target.closest('[data-sort]') : null;
    if (!(button instanceof HTMLButtonElement)) {
        return;
    }

    const browser = button.closest('[data-route-browser]');
    if (!(browser instanceof HTMLElement)) {
        return;
    }

    browser.querySelectorAll('[data-sort]').forEach(function (sortButton) {
        const active = sortButton === button;
        sortButton.classList.toggle('is-active', active);
        sortButton.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    updateRouteBrowser(browser);
});

document.addEventListener('click', function (event) {
    const button = event.target instanceof Element ? event.target.closest('[data-password-toggle]') : null;
    if (!(button instanceof HTMLButtonElement)) {
        return;
    }

    const field = button.parentElement.querySelector('input[type="password"], input[type="text"]');
    if (!(field instanceof HTMLInputElement)) {
        return;
    }

    const isVisible = field.type === 'password';
    field.type = isVisible ? 'text' : 'password';
    const label = isVisible ? 'Masquer le mot de passe' : 'Afficher le mot de passe';
    button.dataset.visible = String(isVisible);
    button.setAttribute('aria-label', label);
    button.setAttribute('aria-pressed', String(isVisible));
    button.title = label;
});

function updateRouteBrowser(browser) {
    const search = browser.querySelector('[data-route-search]');
    const grid = browser.querySelector('[data-route-grid]');
    const count = browser.querySelector('[data-route-count]');
    const empty = browser.querySelector('[data-search-empty]');
    if (!(search instanceof HTMLInputElement) || !(grid instanceof HTMLElement)) {
        return;
    }

    const query = search.value.trim().toLocaleLowerCase();
    const cards = Array.from(grid.querySelectorAll('[data-route-card]'));
    const visibleCards = cards.filter(function (card) {
        const visible = card.dataset.name !== undefined && card.dataset.name.includes(query);
        card.hidden = !visible;
        return visible;
    });
    const sortButton = browser.querySelector('[data-sort].is-active');
    const sortMode = sortButton instanceof HTMLButtonElement ? sortButton.dataset.sort : 'departure';
    visibleCards.sort(function (left, right) {
        if (sortMode === 'price') {
            return Number(left.dataset.price) - Number(right.dataset.price)
                || (left.dataset.name || '').localeCompare(right.dataset.name || '', 'fr');
        }
        if (sortMode === 'name') {
            return (left.dataset.name || '').localeCompare(right.dataset.name || '', 'fr');
        }
        return (left.dataset.nextDeparture || '').localeCompare(right.dataset.nextDeparture || '')
            || (left.dataset.name || '').localeCompare(right.dataset.name || '', 'fr');
    });
    visibleCards.forEach(function (card) {
        grid.appendChild(card);
    });

    if (count instanceof HTMLElement) {
        const departure = browser.dataset.routeDeparture || '';
        count.textContent = visibleCards.length + ' destination'
            + (visibleCards.length === 1 ? '' : 's') + ' depuis ' + departure;
    }
    if (empty instanceof HTMLElement) {
        empty.hidden = visibleCards.length > 0 || cards.length === 0;
    }
}

document.querySelectorAll('[data-route-browser]').forEach(updateRouteBrowser);

document.addEventListener('submit', function (event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.dataset.disableSubmit !== 'true' || event.defaultPrevented) {
        return;
    }

    const button = form.querySelector('button[type="submit"]');
    if (button instanceof HTMLButtonElement) {
        button.disabled = true;
        button.textContent = 'Enregistrement…';
    }
});
