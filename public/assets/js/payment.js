(() => {
    const form = document.getElementById('paymentForm');
    if (!form) return;

    const methodInput = document.getElementById('paymentMethod');
    const methodButtons = Array.from(document.querySelectorAll('[data-method]'));
    const panels = Array.from(document.querySelectorAll('[data-panel]'));
    const formError = document.getElementById('paymentFormError');

    const setMethod = (method) => {
        methodInput.value = method;
        methodButtons.forEach((button) => {
            const active = button.dataset.method === method;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        panels.forEach((panel) => {
            panel.hidden = panel.dataset.panel !== method;
        });
        formError.hidden = true;
    };

    methodButtons.forEach((button) => {
        button.addEventListener('click', () => setMethod(button.dataset.method));
    });
    setMethod(methodInput.value || 'card');

    const setError = (field, message) => {
        const target = document.querySelector('[data-error-for="' + field.id + '"]');
        if (target) target.textContent = message;
        field.setAttribute('aria-invalid', message ? 'true' : 'false');
        return !message;
    };

    const clearErrors = () => {
        document.querySelectorAll('.pay-field-error').forEach((node) => { node.textContent = ''; });
        document.querySelectorAll('.pay-field [aria-invalid="true"]').forEach((node) => node.removeAttribute('aria-invalid'));
    };

    form.addEventListener('submit', (event) => {
        clearErrors();
        let valid = true;
        const method = methodInput.value;

        if (method === 'card') {
            const number = document.getElementById('cardNumber');
            const name = document.getElementById('cardName');
            const expiry = document.getElementById('cardExpiry');
            const cvv = document.getElementById('cardCvv');
            const digits = number.value.replace(/\D/g, '');
            valid = setError(number, digits.length >= 13 && digits.length <= 19 ? '' : 'Enter a 13–19 digit demo card number.') && valid;
            valid = setError(name, name.value.trim() ? '' : 'Enter the demo cardholder name.') && valid;
            valid = setError(expiry, /^(0[1-9]|1[0-2])\/\d{2}$/.test(expiry.value.trim()) ? '' : 'Use MM/YY format.') && valid;
            valid = setError(cvv, /^\d{3,4}$/.test(cvv.value.trim()) ? '' : 'Enter 3 or 4 demo digits.') && valid;
        } else if (method === 'online_banking') {
            const bank = document.getElementById('bankProvider');
            valid = setError(bank, bank.value ? '' : 'Select your bank.') && valid;
        } else if (method === 'ewallet') {
            const wallet = document.getElementById('walletProvider');
            const phone = document.getElementById('walletPhone');
            valid = setError(wallet, wallet.value ? '' : 'Select an e-wallet provider.') && valid;
            valid = setError(phone, /^(?:\+?60|0)1\d{8,9}$/.test(phone.value.replace(/[\s-]/g, '')) ? '' : 'Enter a valid Malaysian mobile number.') && valid;
        }

        const terms = form.querySelector('input[name="terms"]');
        if (!terms.checked) valid = false;

        if (!valid) {
            event.preventDefault();
            formError.hidden = false;
            const firstInvalid = form.querySelector('[aria-invalid="true"]');
            if (firstInvalid) firstInvalid.focus();
        }
    });
})();
