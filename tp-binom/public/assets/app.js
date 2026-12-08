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

document.addEventListener('click', function (event) {
    const button = event.target.closest('[data-password-toggle]');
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
