(function () {
    'use strict';

    const dialogs = {
        signin: document.getElementById('signinDialog'),
        register: document.getElementById('registerDialog')
    };
    if (!dialogs.signin || !dialogs.register) return;

    let opener = null;
    let switching = false;

    function openAuth(kind, trigger) {
        const dialog = dialogs[kind];
        if (!dialog || typeof dialog.showModal !== 'function') return false;
        if (trigger && !opener) opener = trigger;
        const current = Object.values(dialogs).find(function (item) { return item.open; });
        if (current && current !== dialog) {
            switching = true;
            current.close();
            switching = false;
        }
        if (!dialog.open) dialog.showModal();
        document.body.classList.add('auth-dialog-open');
        const firstField = dialog.querySelector('input:not([type="hidden"])');
        if (firstField) firstField.focus();
        return true;
    }

    document.querySelectorAll('[data-auth-open], [data-auth-switch]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            if (openAuth(link.dataset.authOpen || link.dataset.authSwitch, link)) event.preventDefault();
        });
    });

    Object.values(dialogs).forEach(function (dialog) {
        dialog.querySelectorAll('[data-auth-close]').forEach(function (button) {
            button.addEventListener('click', function () { dialog.close(); });
        });
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog) dialog.close();
        });
        dialog.addEventListener('close', function () {
            if (switching || Object.values(dialogs).some(function (item) { return item.open; })) return;
            document.body.classList.remove('auth-dialog-open');
            if (opener && opener.isConnected) opener.focus();
            opener = null;
        });
    });

    document.querySelectorAll('.auth-dialog [data-password-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
            const input = button.parentElement.querySelector('input');
            if (!input) return;
            const visible = input.type === 'password';
            input.type = visible ? 'text' : 'password';
            if (!button.hasAttribute('data-icon-toggle')) button.textContent = visible ? 'Hide' : 'Show';
            button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
            button.setAttribute('aria-pressed', visible ? 'true' : 'false');
        });
    });

    const forgotHelp = document.querySelector('[data-forgot-help]');
    if (forgotHelp) forgotHelp.addEventListener('click', function (event) {
        event.preventDefault();
        const message = document.getElementById('loginMessage');
        message.textContent = 'Contact a BLife PH administrator for password help.';
        message.className = 'form-message error-message';
    });

    const registerForm = document.getElementById('registerForm');
    const registerButton = document.getElementById('registerButton');
    const registerMessage = document.getElementById('registerMessage');
    const loginMessage = document.getElementById('loginMessage');
    function syncLoginErrorState() {
        dialogs.signin.classList.toggle('has-error',
            !loginMessage.hidden && loginMessage.classList.contains('error-message') && loginMessage.textContent.trim() !== '');
    }
    new MutationObserver(syncLoginErrorState).observe(loginMessage, {
        attributes: true,
        attributeFilter: ['class', 'hidden'],
        childList: true,
        characterData: true,
        subtree: true
    });
    syncLoginErrorState();
    let pending = false;

    function showMessage(element, message, success) {
        element.textContent = message || '';
        element.hidden = !message;
        element.className = 'auth-form-message' + (success ? ' success-message' : ' error-message');
    }

    registerForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (pending) return;
        const data = new FormData(registerForm);
        const email = String(data.get('email') || '').trim();
        const password = String(data.get('password') || '');
        const confirmation = String(data.get('confirm_password') || '');
        let problem = '';
        if (!email || !registerForm.elements.email.checkValidity()) problem = 'Please enter a valid email address.';
        else if (!data.get('blood_type')) problem = 'Please select your blood type.';
        else if (!password || !confirmation) problem = 'Please complete both password fields.';
        else if (password.length < 8) problem = 'Password must be at least 8 characters.';
        else if (password !== confirmation) problem = 'Passwords do not match.';
        else if (!data.get('accept_terms')) problem = 'Please accept the Terms and Conditions.';
        if (problem) {
            showMessage(registerMessage, problem, false);
            return;
        }

        pending = true;
        registerButton.disabled = true;
        showMessage(registerMessage, '', false);
        try {
            const response = await fetch(registerForm.action, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const result = await response.json();
            if (response.ok && result.success === true) {
                registerForm.reset();
                openAuth('signin');
                showMessage(loginMessage, 'Registration successful. You can now sign in.', true);
                return;
            }
            const errors = result.errors || {};
            showMessage(registerMessage, Object.values(errors)[0] || 'Registration could not be completed. Please try again.', false);
        } catch (_) {
            showMessage(registerMessage, 'Registration could not be completed. Please try again.', false);
        } finally {
            pending = false;
            registerButton.disabled = false;
        }
    });

    const authQuery = new URLSearchParams(window.location.search).get('auth');
    if (authQuery === 'signin' || authQuery === 'register') openAuth(authQuery);
})();
