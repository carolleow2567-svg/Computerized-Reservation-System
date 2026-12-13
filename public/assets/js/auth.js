/* Passenger login / registration helpers: show-hide password, strength meter,
   remembered e-mail (stored on this device only; the password is never stored). */
(function () {
  document.querySelectorAll('.pw-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.getElementById(btn.dataset.target);
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    });
  });

  var meter = document.getElementById('pwMeter');
  var label = document.getElementById('pwStrength');
  var pw = document.getElementById('password');
  if (meter && label && pw) {
    var names = ['Enter a password', 'Weak', 'Fair', 'Good', 'Strong'];
    pw.addEventListener('input', function () {
      var v = pw.value, level = 0;
      if (v.length) {
        level = 1;
        if (v.length >= 8) level++;
        if (/[A-Za-z]/.test(v) && /\d/.test(v)) level++;
        if (v.length >= 10 && /[^A-Za-z0-9]/.test(v)) level++;
        level = Math.min(level, 4);
      }
      meter.dataset.level = level;
      label.textContent = 'Strength: ' + names[level];
    });
  }

  var email = document.getElementById('email');
  var remember = document.getElementById('remember');
  if (email && remember) {
    try {
      var saved = localStorage.getItem('crs_remember_email');
      if (saved && !email.value) { email.value = saved; }
      remember.checked = true;
      document.querySelector('form').addEventListener('submit', function () {
        if (remember.checked) { localStorage.setItem('crs_remember_email', email.value); }
        else { localStorage.removeItem('crs_remember_email'); }
      });
    } catch (e) { /* storage unavailable: ignore */ }
  }

  var demo = document.getElementById('demoFill');
  if (demo) {
    demo.addEventListener('click', function () {
      email.value = demo.dataset.email;
      document.getElementById('password').value = demo.dataset.password;
    });
  }
})();
