export function togglePassword(inputId = 'password', iconId = 'toggle-icon') {
    const input = document.getElementById(inputId);
    const icon = document.getElementById(iconId);
    if (!input || !icon) return;

    const isPassword = input.type === 'password';
    input.type = isPassword ? 'text' : 'password';
    icon.classList.toggle('fa-eye');
    icon.classList.toggle('fa-eye-slash');
}

export function initAuth() {
    const tieneAuthCard = document.querySelector('.login-card');
    if (!tieneAuthCard) return;

    window.togglePassword = togglePassword;

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-toggle-password]');
        if (!btn) return;
        togglePassword(btn.dataset.togglePassword, btn.dataset.toggleIcon);
    });

    document.querySelectorAll('form[data-auth-submit="1"]').forEach((form) => {
        const submitBtn = form.querySelector('.btn-submit');
        const submitBtnHtml = submitBtn ? submitBtn.innerHTML : '';

        window.addEventListener('pageshow', (e) => {
            if (e.persisted && submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = submitBtnHtml;
                form.dataset.submitting = '';
            }
        });

        form.addEventListener('submit', (event) => {
            event.preventDefault();

            if (form.dataset.submitting === '1') return;
            form.dataset.submitting = '1';

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = 'Verificando... <i class="fa-solid fa-spinner fa-spin"></i>';
            }

            const siteKey = form.dataset.recaptchaSiteKey;
            const action = form.dataset.recaptchaAction || 'submit';

            if (siteKey) {
                if (typeof window.grecaptcha === 'undefined') {
                    console.warn('reCAPTCHA no cargó; se envía sin token.');
                    form.submit();
                    return;
                }

                window.grecaptcha.ready(() => {
                    try {
                        window.grecaptcha.execute(siteKey, { action })
                            .then((token) => {
                                const tokenInput = form.querySelector('#recaptcha_token');
                                if (tokenInput) tokenInput.value = token;
                                form.submit();
                            })
                            .catch((error) => {
                                console.warn('reCAPTCHA falló:', error);
                                form.submit();
                            });
                    } catch (err) {
                        console.warn('reCAPTCHA error síncrono:', err);
                        form.submit();
                    }
                });
            } else {
                // Local / desarrollo: bypass con feedback breve
                setTimeout(() => form.submit(), 300);
            }
        });
    });
}
