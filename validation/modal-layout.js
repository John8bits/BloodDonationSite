/* Give native dashboard dialogs a fixed header/footer and one scrollable form body. */
document.querySelectorAll('.dashboard-modal').forEach((dialog) => {
    if (dialog.dataset.modalLayoutReady === 'true') return;

    const form = dialog.querySelector(':scope > form');
    const heading = dialog.querySelector(':scope > .modal-heading');
    if (!form || !heading) return;

    const body = document.createElement('div');
    body.className = 'modal-scroll-body';
    const footer = document.createElement('div');
    footer.className = 'modal-actions';

    // Keep the single final submit action; the donation composer had a duplicate
    // submit button before its offer details.
    const submitButtons = Array.from(form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]'));
    if (form.id === 'donationPostComposer' && submitButtons.length > 1) {
        const redundantSubmit = form.querySelector('.composer-bottom button[type="submit"]');
        if (redundantSubmit) redundantSubmit.remove();
    }

    const actions = Array.from(form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"], button[data-modal-close]'));
    Array.from(form.children).forEach((child) => {
        if (child.matches('input[type="hidden"], .modal-actions')) return;
        body.append(child);
    });
    actions.forEach((button) => footer.append(button));
    form.querySelectorAll(':scope > .modal-actions').forEach((oldFooter) => oldFooter.remove());
    form.append(body, footer);

    if (!footer.querySelector('[data-modal-close]')) {
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.className = 'button button-secondary';
        cancel.dataset.modalClose = '';
        cancel.textContent = 'Cancel';
        footer.prepend(cancel);
    }

    dialog.dataset.modalLayoutReady = 'true';
});
