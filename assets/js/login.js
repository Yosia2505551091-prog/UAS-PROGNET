/* ==========================================================
   Login page (sisi browser saja)
   Pengecekan username/password dilakukan server (AdminController::login, rute POST /login).
   Di sini hanya: animasi lampu start, tombol Show/Hide password,
   dan pemeriksaan cepat kolom kosong sebelum form dikirim.
   ========================================================== */

(function () {
    'use strict';

    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    var form = document.getElementById('loginForm');
    var userInput = document.getElementById('username');
    var passInput = document.getElementById('password');
    var userError = document.getElementById('username-error');
    var passError = document.getElementById('password-error');
    var toggle = document.getElementById('pwToggle');
    var submitBtn = document.getElementById('submitBtn');
    var lights = Array.prototype.slice.call(document.querySelectorAll('.light'));
    var timers = [];

    /* ---------- Start lights: light up one by one on load ---------- */

    function lightsOn() {
        if (reduceMotion) {
            lights.forEach(function (l) { l.classList.add('on'); });
            return;
        }
        lights.forEach(function (light, i) {
            timers.push(setTimeout(function () { light.classList.add('on'); }, 350 + i * 400));
        });
    }

    function lightsOut() {
        timers.forEach(clearTimeout);
        lights.forEach(function (l) { l.classList.remove('on'); });
    }

    lightsOn();

    /* ---------- Show / hide password ---------- */

    toggle.addEventListener('click', function () {
        var show = passInput.type === 'password';
        passInput.type = show ? 'text' : 'password';
        toggle.textContent = show ? 'Hide' : 'Show';
        toggle.setAttribute('aria-pressed', String(show));
    });

    /* ---------- Validation ---------- */

    function setError(input, errorEl, message) {
        errorEl.textContent = message;
        if (message) {
            input.setAttribute('aria-invalid', 'true');
        } else {
            input.removeAttribute('aria-invalid');
        }
    }

    function validate() {
        var user = userInput.value.trim();
        var pass = passInput.value;

        setError(userInput, userError, user ? '' : 'Enter your username.');
        setError(passInput, passError, pass ? '' : 'Enter your password.');

        if (!user) { userInput.focus(); return false; }
        if (!pass) { passInput.focus(); return false; }
        return true;
    }

    userInput.addEventListener('input', function () { setError(userInput, userError, ''); });
    passInput.addEventListener('input', function () { setError(passInput, passError, ''); });

    /* ---------- Submit ---------- */

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        if (!validate()) return;

        submitBtn.disabled = true;
        submitBtn.textContent = 'Signing in…';

        // Lights out, and away we go: kirim form ke server (POST /login).
        lightsOut();
        setTimeout(function () {
            form.submit();
        }, reduceMotion ? 0 : 700);
    });
})();
