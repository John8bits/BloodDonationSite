(function () {
    'use strict';

    const script = document.currentScript;
    const logoUrl = new URL('../images/BlifePH_no_bg.png', script.src).href;
    let overlay = null;
    let message = null;

    function ensureOverlay() {
        if (overlay) return;
        overlay = document.createElement('dialog');
        overlay.className = 'blife-auth-loading';
        overlay.setAttribute('aria-labelledby', 'blifeAuthLoadingText');
        overlay.addEventListener('cancel', function (event) { event.preventDefault(); });

        const content = document.createElement('div');
        content.className = 'blife-auth-loading-content';

        const logo = document.createElement('img');
        logo.className = 'blife-auth-loading-logo';
        logo.src = logoUrl;
        logo.alt = 'BLife PH';

        const spinner = document.createElement('span');
        spinner.className = 'blife-auth-loading-spinner';
        spinner.setAttribute('aria-hidden', 'true');

        message = document.createElement('p');
        message.className = 'blife-auth-loading-text';
        message.id = 'blifeAuthLoadingText';
        message.setAttribute('role', 'status');
        message.setAttribute('aria-live', 'polite');

        content.append(logo, spinner, message);
        overlay.append(content);
        document.body.append(overlay);
    }

    function hide() {
        if (overlay && overlay.open) overlay.close();
        document.body.classList.remove('blife-auth-loading-active');
    }

    window.blifeAuthLoading = {
        show(text) {
            ensureOverlay();
            message.textContent = text;
            if (!overlay.open) overlay.showModal();
            document.body.classList.add('blife-auth-loading-active');
        },
        hide
    };

    window.addEventListener('pageshow', function (event) {
        if (event.persisted) hide();
    });
})();
