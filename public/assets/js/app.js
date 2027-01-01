(function () {
  'use strict';

  document.querySelectorAll('[data-password-toggle]').forEach(function (button) {
    button.setAttribute('aria-pressed', 'false');
    button.addEventListener('click', function () {
      var input = document.getElementById(button.getAttribute('data-password-toggle'));
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      button.setAttribute('aria-label', show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');
      button.setAttribute('aria-pressed', show ? 'true' : 'false');
      var icon = button.querySelector('i');
      if (icon) icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
      input.focus();
    });
  });

  // Mobile sidebar drawer: scrim, Escape, focus in on open / back on close.
  var menuButton = document.querySelector('[data-sidebar-toggle]');
  var sidebar = document.querySelector('[data-sidebar]');
  var scrim = document.querySelector('[data-sidebar-scrim]');
  var closeButton = document.querySelector('[data-sidebar-close]');
  if (menuButton && sidebar) {
    var setOpen = function (open, focusTarget) {
      sidebar.classList.toggle('open', open);
      menuButton.setAttribute('aria-expanded', open ? 'true' : 'false');
      menuButton.setAttribute('aria-label', open ? 'إغلاق القائمة' : 'فتح القائمة');
      if (scrim) scrim.hidden = !open;
      document.body.classList.toggle('sidebar-open', open);
      if (focusTarget) focusTarget.focus();
    };
    menuButton.addEventListener('click', function () {
      var open = !sidebar.classList.contains('open');
      setOpen(open, open ? (closeButton || sidebar.querySelector('.side-link')) : menuButton);
    });
    if (closeButton) {
      closeButton.addEventListener('click', function () { setOpen(false, menuButton); });
    }
    if (scrim) {
      scrim.addEventListener('click', function () { setOpen(false, menuButton); });
    }
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && sidebar.classList.contains('open')) {
        setOpen(false, menuButton);
      }
    });
    sidebar.querySelectorAll('.side-link').forEach(function (link) {
      link.addEventListener('click', function () {
        if (window.innerWidth < 992) setOpen(false, null);
      });
    });
    window.addEventListener('resize', function () {
      if (window.innerWidth >= 992 && sidebar.classList.contains('open')) setOpen(false, null);
    });
  }

  // Server-rendered error summary: move focus to it so keyboard and
  // screen-reader users land on the problem, not at the top of the page.
  var errorAlert = document.querySelector('.alert-danger[role="alert"]');
  if (errorAlert && document.querySelector('form')) {
    errorAlert.setAttribute('tabindex', '-1');
    errorAlert.focus({ preventScroll: false });
  }

  // Money inputs: thousands separators while typing / on blur, submitted as
  // a clean number. Targets .money-input / .money / [data-money-format] and
  // number inputs whose name is an amount/price/total/budget/cost field.
  function moneyDecimals(input) {
    var step = input.getAttribute('data-step') || input.getAttribute('step') || '';
    var match = /\.(\d+)/.exec(step);
    if (match) return Math.min(match[1].length, 8);
    return step === '' || step === 'any' ? 8 : 0;
  }
  function cleanMoney(value) {
    return String(value == null ? '' : value)
      .replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); })
      .replace(/٫/g, '.')
      .replace(/[\s,٬_]/g, '');
  }
  function formatMoney(value, decimals) {
    var clean = cleanMoney(value);
    if (clean === '' || clean === '-' || clean === '.') return clean;
    var negative = clean.charAt(0) === '-';
    if (negative) clean = clean.slice(1);
    var parts = clean.split('.');
    var intPart = parts[0].replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    var fracPart = parts.length > 1 ? parts.slice(1).join('').replace(/\D/g, '').slice(0, decimals) : null;
    var grouped = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return (negative ? '-' : '') + grouped + (fracPart !== null ? '.' + fracPart : '');
  }
  var moneyInputs = [];
  document.querySelectorAll('input.money-input, input.money, input[data-money-format], input[type="number"]').forEach(function (input) {
    var isMoney = input.classList.contains('money-input') || input.classList.contains('money')
      || input.hasAttribute('data-money-format')
      || /(amount|price|total|cost|budget)/i.test(input.name || '');
    if (!isMoney || moneyInputs.indexOf(input) !== -1) return;
    moneyInputs.push(input);
    if (input.type === 'number') {
      input.setAttribute('data-step', input.getAttribute('step') || '');
      input.type = 'text';
    }
    input.setAttribute('inputmode', 'decimal');
    input.setAttribute('autocomplete', input.getAttribute('autocomplete') || 'off');
    input.classList.add('money-input');
    var decimals = moneyDecimals(input);
    if (input.value !== '') input.value = formatMoney(input.value, decimals);
    input.addEventListener('input', function () {
      var caret = input.selectionStart;
      var digitsBefore = caret == null ? null
        : cleanMoney(input.value.slice(0, caret)).replace(/[^0-9.]/g, '').length;
      var formatted = formatMoney(input.value, decimals);
      if (formatted === input.value) return;
      input.value = formatted;
      if (digitsBefore !== null && document.activeElement === input) {
        var pos = 0, seen = 0;
        while (pos < formatted.length && seen < digitsBefore) {
          if (/[0-9.]/.test(formatted.charAt(pos))) seen++;
          pos++;
        }
        try { input.setSelectionRange(pos, pos); } catch (e) { /* noop */ }
      }
    });
    input.addEventListener('blur', function () {
      if (input.value !== '') input.value = formatMoney(input.value, decimals);
    });
  });
  function reformatMoneyInputs() {
    moneyInputs.forEach(function (input) {
      if (input.value !== '') input.value = formatMoney(input.value, moneyDecimals(input));
    });
  }
  // Clean separators just before submission (after inline confirm handlers,
  // which were registered first); the server also accepts separators.
  document.querySelectorAll('form').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (event.defaultPrevented) return;
      form.querySelectorAll('input.money-input').forEach(function (input) {
        input.value = cleanMoney(input.value);
      });
    });
  });

  // Budget-template preview: show only the selected template's percentages.
  document.querySelectorAll('[data-template-select]').forEach(function (select) {
    var scope = select.closest('form') || document;
    var sync = function () {
      scope.querySelectorAll('[data-template-preview]').forEach(function (panel) {
        panel.hidden = panel.getAttribute('data-template-preview') !== select.value;
      });
    };
    select.addEventListener('change', sync);
    sync();
  });

  // Submit loading state + duplicate-submit guard for POST forms: disable
  // every submit button with a spinner, ignore further submits, and restore
  // after a few seconds for downloads / pages that stay open. GET forms and
  // cancelled confirm() dialogs (defaultPrevented) are untouched.
  document.querySelectorAll('form').forEach(function (form) {
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
    if (form.hasAttribute('data-no-loading')) return;
    form.addEventListener('submit', function (event) {
      if (event.defaultPrevented) return;
      if (form.dataset.submitting === '1') {
        event.preventDefault();
        return;
      }
      form.dataset.submitting = '1';
      var pressed = event.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
      var buttons = form.querySelectorAll('button[type="submit"], input[type="submit"]');
      var originals = [];
      buttons.forEach(function (button) { originals.push(button.innerHTML); });
      // Defer disabling so the pressed button's name/value is still sent.
      window.setTimeout(function () {
        buttons.forEach(function (button, i) {
          button.disabled = true;
          button.setAttribute('aria-busy', 'true');
          button.classList.add('is-loading');
          if (button.tagName === 'BUTTON') button.dataset.originalHtml = originals[i];
          if (button === pressed && button.tagName === 'BUTTON') {
            button.innerHTML = '<span class="spinner-border spinner-border-sm ms-1" aria-hidden="true"></span>جارٍ الحفظ…';
          }
        });
        window.setTimeout(function () {
          delete form.dataset.submitting;
          buttons.forEach(function (button, i) {
            button.disabled = false;
            button.removeAttribute('aria-busy');
            button.classList.remove('is-loading');
            if (button.tagName === 'BUTTON') button.innerHTML = originals[i];
          });
          reformatMoneyInputs();
        }, 6000);
      }, 0);
    });
  });
  // Back/forward cache restore: never leave a form stuck in loading state.
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('form[data-submitting]').forEach(function (form) {
      delete form.dataset.submitting;
      form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
        button.disabled = false;
        button.removeAttribute('aria-busy');
        button.classList.remove('is-loading');
        if (button.dataset && button.dataset.originalHtml) button.innerHTML = button.dataset.originalHtml;
      });
    });
    reformatMoneyInputs();
  });
})();
