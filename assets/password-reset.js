(function () {
    'use strict';

    const forgotForm = document.getElementById('forgotForm');
    const verifyForm = document.getElementById('verifyForm');
    const resetForm = document.getElementById('resetForm');
    if (!forgotForm || !verifyForm || !resetForm) return;

    const forgotMessage = document.getElementById('forgotMessage');
    const verifyMessage = document.getElementById('verifyMessage');
    const resetMessage = document.getElementById('resetMessage');
    const digits = Array.from(document.querySelectorAll('.reset-otp-digit'));
    const verifyButton = document.getElementById('verifyButton');
    const resendButton = document.getElementById('resendCodeButton');
    const countdown = document.getElementById('otpCountdown');
    const resendCooldown = document.getElementById('resendCooldown');
    let expiresAt = 0;
    let resendAt = 0;
    let pending = false;

    function showMessage(element, message, success) {
        element.textContent = message || '';
        element.hidden = !message;
        element.className = 'auth-form-message' + (success ? ' success-message' : ' error-message');
    }

    function updateTimers() {
        const remaining = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));
        const minutes = String(Math.floor(remaining / 60)).padStart(2, '0');
        const seconds = String(remaining % 60).padStart(2, '0');
        countdown.textContent = 'Code expires in ' + minutes + ':' + seconds;
        const wait = Math.max(0, Math.ceil((resendAt - Date.now()) / 1000));
        resendButton.disabled = pending || wait > 0;
        resendCooldown.textContent = wait > 0 ? '(' + wait + 's)' : '';
        updateVerifyButton();
    }

    function updateVerifyButton() {
        verifyButton.disabled = pending || expiresAt <= Date.now() || digits.some(function (input) { return !/^[0-9]$/.test(input.value); });
    }

    async function request(form, action) {
        const data = new FormData(form);
        if (action) data.set('action', action);
        const response = await fetch(form.getAttribute('action'), {
            method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const result = await response.json();
        return { response: response, result: result };
    }

    forgotForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (pending) return;
        const email = forgotForm.elements.email;
        if (!email.checkValidity() || !email.value.trim()) {
            showMessage(forgotMessage, 'Enter a valid email address.', false);
            email.focus();
            return;
        }
        pending = true;
        const button = document.getElementById('forgotButton');
        button.disabled = true;
        button.textContent = 'Sending...';
        showMessage(forgotMessage, '', false);
        try {
            const { response, result } = await request(forgotForm);
            if (!response.ok || !result.success) {
                showMessage(forgotMessage, result.message || 'Could not send a code. Try again.', false);
                return;
            }
            digits.forEach(function (input) { input.value = ''; });
            expiresAt = Date.now() + Number(result.expires_in || 300) * 1000;
            resendAt = Date.now() + Number(result.resend_in || 60) * 1000;
            showMessage(verifyMessage, result.message, true);
            window.blifeOpenAuthDialog('verify');
        } catch (_) {
            showMessage(forgotMessage, 'Could not send a code. Try again.', false);
        } finally {
            pending = false;
            button.disabled = false;
            button.textContent = 'Send Verification Code';
            updateTimers();
        }
    });

    digits.forEach(function (input, index) {
        input.addEventListener('input', function () {
            const value = input.value.replace(/\D/g, '');
            input.value = value.slice(-1);
            if (input.value && index < digits.length - 1) digits[index + 1].focus();
            updateVerifyButton();
        });
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Backspace' && !input.value && index > 0) digits[index - 1].focus();
            if (event.key === 'ArrowLeft' && index > 0) digits[index - 1].focus();
            if (event.key === 'ArrowRight' && index < digits.length - 1) digits[index + 1].focus();
        });
        input.addEventListener('paste', function (event) {
            const pasted = (event.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '').slice(0, 6);
            if (!pasted) return;
            event.preventDefault();
            pasted.split('').forEach(function (number, offset) {
                if (digits[index + offset]) digits[index + offset].value = number;
            });
            digits[Math.min(index + pasted.length, digits.length - 1)].focus();
            updateVerifyButton();
        });
    });

    verifyForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (pending || verifyButton.disabled) return;
        pending = true;
        verifyButton.disabled = true;
        verifyButton.textContent = 'Verifying...';
        showMessage(verifyMessage, '', false);
        try {
            const data = new FormData(verifyForm);
            data.set('otp', digits.map(function (input) { return input.value; }).join(''));
            const response = await fetch(verifyForm.getAttribute('action'), {
                method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                showMessage(verifyMessage, result.message || 'Verification failed.', false);
                digits.forEach(function (input) { input.value = ''; });
                digits[0].focus();
                return;
            }
            showMessage(resetMessage, '', false);
            window.blifeOpenAuthDialog('reset');
        } catch (_) {
            showMessage(verifyMessage, 'Verification failed. Try again.', false);
        } finally {
            pending = false;
            verifyButton.textContent = 'Verify Code';
            updateTimers();
        }
    });

    resendButton.addEventListener('click', async function () {
        if (pending || resendButton.disabled) return;
        pending = true;
        resendButton.disabled = true;
        showMessage(verifyMessage, '', false);
        try {
            const { response, result } = await request(verifyForm, 'resend');
            if (!response.ok || !result.success) {
                if (result.retry_after) resendAt = Date.now() + Number(result.retry_after) * 1000;
                showMessage(verifyMessage, result.message || 'Could not resend a code.', false);
                return;
            }
            digits.forEach(function (input) { input.value = ''; });
            expiresAt = Date.now() + Number(result.expires_in || 300) * 1000;
            resendAt = Date.now() + Number(result.resend_in || 60) * 1000;
            showMessage(verifyMessage, result.message, true);
            digits[0].focus();
        } catch (_) {
            showMessage(verifyMessage, 'Could not resend a code. Try again.', false);
        } finally {
            pending = false;
            updateTimers();
        }
    });

    function fieldError(element, message) {
        element.textContent = message || '';
        element.hidden = !message;
    }

    resetForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (pending) return;
        const password = resetForm.elements.password.value;
        const confirm = resetForm.elements.confirm_password.value;
        const passwordError = new TextEncoder().encode(password).length > 72
            ? 'Use 72 bytes or fewer for your password.'
            : (!/^(?=.*[A-Z])(?=.*[a-z])(?=.*[0-9]).{8,}$/.test(password)
                ? 'Use at least 8 characters, including uppercase, lowercase, and a number.' : '');
        const confirmError = password !== confirm ? 'Passwords do not match.' : '';
        fieldError(document.getElementById('resetPasswordError'), passwordError);
        fieldError(document.getElementById('resetConfirmError'), confirmError);
        if (passwordError || confirmError) return;
        pending = true;
        const button = document.getElementById('resetButton');
        button.disabled = true;
        button.textContent = 'Resetting...';
        showMessage(resetMessage, '', false);
        try {
            const { response, result } = await request(resetForm);
            if (!response.ok || !result.success) {
                fieldError(document.getElementById('resetPasswordError'), result.errors && result.errors.password);
                fieldError(document.getElementById('resetConfirmError'), result.errors && result.errors.confirm_password);
                showMessage(resetMessage, result.message || 'Could not reset the password.', false);
                return;
            }
            resetForm.reset();
            window.blifeOpenAuthDialog('signin');
            showMessage(document.getElementById('loginMessage'), result.message || 'Password reset successfully. Sign in with your new password.', true);
        } catch (_) {
            showMessage(resetMessage, 'Could not reset the password. Try again.', false);
        } finally {
            pending = false;
            button.disabled = false;
            button.textContent = 'Reset Password';
        }
    });

    document.querySelectorAll('[data-reset-contact]').forEach(function (link) {
        link.addEventListener('click', function () {
            const dialog = document.getElementById('forgotDialog');
            if (dialog.open) dialog.close();
        });
    });

    window.setInterval(updateTimers, 1000);
    updateTimers();
})();
