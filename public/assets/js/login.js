(function () {
    const form = document.querySelector('.login-form');
    if (!form) return;

    const msg = form.querySelector('.form-msg');
    const btn = form.querySelector('.btn-signin');

    // Show / hide password
    const pw = form.querySelector('input[type="password"], input[data-password]');
    const toggle = form.querySelector('.toggle-pw');
    if (pw && toggle) {
        toggle.addEventListener('click', () => {
            const showing = pw.type === 'text';
            pw.type = showing ? 'password' : 'text';
            toggle.classList.toggle('showing', !showing);
            toggle.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
        });
    }

    // Remember username (driver form only)
    const remember = form.querySelector('input[name="remember"]');
    const user = form.querySelector('input[name="username"]');
    const KEY = 'metergo_driver_user';
    try {
        const saved = remember && localStorage.getItem(KEY);
        if (saved && user) user.value = saved;
    } catch (e) { /* storage unavailable */ }

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (msg) {
            msg.textContent = '';
            msg.classList.remove('is-info');
        }

        if (!user || !pw || !user.value.trim() || !pw.value) {
            if (msg) msg.textContent = 'Please enter your username and password.';
            return;
        }

        try {
            if (remember) {
                remember.checked
                    ? localStorage.setItem(KEY, user.value.trim())
                    : localStorage.removeItem(KEY);
            }
        } catch (e) { /* ignore */ }

        if (btn) btn.disabled = true;
        try {
            const res = await fetch(form.dataset.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
                body: new URLSearchParams(new FormData(form)),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data.error || 'Sign-in failed. Please try again.');
            window.location.href = data.redirect || form.dataset.redirect;
        } catch (err) {
            if (msg) msg.textContent = err.message;
        } finally {
            if (btn) btn.disabled = false;
        }
    });
})();
