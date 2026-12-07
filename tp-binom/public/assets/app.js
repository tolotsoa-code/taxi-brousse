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
