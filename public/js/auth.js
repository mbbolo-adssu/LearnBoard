/* Signed-out pages: show/hide password, Caps Lock hint, one-click submit, light/dark switch. No dependencies. */
(function () {
  'use strict';

  document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
    var input = document.getElementById(btn.getAttribute('aria-controls'));
    if (!input) return;
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      input.focus({ preventScroll: true });
    });
  });

  var caps = document.querySelector('.caps-hint');
  document.querySelectorAll('input[type=password]').forEach(function (input) {
    function check(e) {
      if (caps && e.getModifierState) caps.hidden = !e.getModifierState('CapsLock');
    }
    input.addEventListener('keydown', check);
    input.addEventListener('keyup', check);
    input.addEventListener('blur', function () { if (caps) caps.hidden = true; });
  });

  document.querySelectorAll('[data-auth-form]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      var btn = form.querySelector('.auth-submit');
      if (form.dataset.sent) { e.preventDefault(); return; }
      form.dataset.sent = '1';
      if (btn) {
        btn.classList.add('is-loading');
        btn.setAttribute('aria-disabled', 'true');
        btn.querySelector('span').textContent = btn.dataset.loadingText || 'Please wait…';
      }
      // If the page stays (e.g. the browser blocks the request), let them try again
      setTimeout(function () { delete form.dataset.sent; if (btn) { btn.classList.remove('is-loading'); btn.removeAttribute('aria-disabled'); } }, 8000);
    });
  });
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    document.querySelectorAll('[data-auth-form]').forEach(function (form) {
      delete form.dataset.sent;
      var btn = form.querySelector('.auth-submit');
      if (btn) { btn.classList.remove('is-loading'); btn.removeAttribute('aria-disabled'); btn.querySelector('span').textContent = 'Sign in'; }
    });
  });

  var toggle = document.querySelector('[data-theme-toggle]');
  function label() {
    if (!toggle) return;
    var dark = document.documentElement.dataset.theme === 'dark';
    toggle.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
    toggle.title = dark ? 'Light mode' : 'Dark mode';
  }
  if (toggle) {
    label();
    toggle.addEventListener('click', function () {
      var t = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
      document.documentElement.dataset.theme = t;
      try { localStorage.setItem('lb-theme', t); } catch (e) {}
      label();
    });
  }
})();
