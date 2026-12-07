/* =====================================================================
   NORDHAVEN - assets/js/payment.js   (checkout.php only)
   - Opens/closes the card panel when the payment radio changes
   - Formats card number / expiry / CVC as you type
   - Basic client-side checks (the server repeats every check)
   Card values are never stored, sent anywhere else, or written to the console.
   When "Cash on Delivery" is selected the card inputs are disabled, so the
   browser does not even submit them.
   ===================================================================== */
(function () {
  'use strict';

  var form  = document.querySelector('.checkout-form');
  var panel = document.getElementById('card-panel');
  if (!form || !panel) return;

  var btn    = document.getElementById('place-order');
  var inputs = panel.querySelectorAll('input[data-card-field]');
  var locked = !!(btn && btn.disabled);       // server disabled it (bag has a problem): leave it alone

  function byName(name) { return form.querySelector('[name="' + name + '"]'); }
  function method() {
    var r = form.querySelector('input[name="payment_method"]:checked');
    return r ? r.value : 'cod';
  }

  /* ---------- open / close ---------- */
  function apply() {
    var card = method() === 'card';
    panel.classList.toggle('is-open', card);
    panel.inert = !card;                                   // closed fields can't be tabbed into
    panel.setAttribute('aria-hidden', card ? 'false' : 'true');
    Array.prototype.forEach.call(inputs, function (i) {
      i.disabled = !card;
      i.required = card;
    });
    if (btn && !locked) {
      btn.textContent = card ? btn.dataset.labelCard : btn.dataset.labelCod;
    }
  }

  // Start in the right state without playing the close animation on page load
  form.classList.add('pay-js', 'pay-init');
  apply();
  requestAnimationFrame(function () {
    requestAnimationFrame(function () { form.classList.remove('pay-init'); });
  });

  Array.prototype.forEach.call(form.querySelectorAll('input[name="payment_method"]'), function (r) {
    r.addEventListener('change', apply);
  });

  /* ---------- input formatting ---------- */
  var num = byName('card_number');
  var exp = byName('card_exp');
  var cvc = byName('card_cvc');

  if (num) {
    num.addEventListener('input', function () {
      var pos    = num.selectionStart || 0;
      var digitsBefore = num.value.slice(0, pos).replace(/\D/g, '').length;
      var digits = num.value.replace(/\D/g, '').slice(0, 19);
      var out    = digits.replace(/(.{4})/g, '$1 ').trim();
      num.value  = out;

      // keep the caret next to the same digit
      var seen = 0, np = 0;
      while (np < out.length && seen < digitsBefore) {
        if (/\d/.test(out.charAt(np))) seen++;
        np++;
      }
      try { num.setSelectionRange(np, np); } catch (e) { /* some browsers refuse on hidden inputs */ }
    });
  }

  if (exp) {
    exp.addEventListener('input', function (e) {
      var d = exp.value.replace(/\D/g, '').slice(0, 4);
      if (d.length === 1 && Number(d) > 1) d = '0' + d;               // "4" -> "04"
      var out = d.length > 2 ? d.slice(0, 2) + '/' + d.slice(2) : d;
      if (d.length === 2 && e.inputType !== 'deleteContentBackward') out = d + '/';
      exp.value = out;
    });
  }

  if (cvc) {
    cvc.addEventListener('input', function () {
      cvc.value = cvc.value.replace(/\D/g, '').slice(0, 4);
    });
  }

  /* ---------- validation (mirrors validate_card() in checkout.php) ---------- */
  function luhn(d) {
    var sum = 0, dbl = false;
    for (var i = d.length - 1; i >= 0; i--) {
      var n = Number(d.charAt(i));
      if (dbl) { n *= 2; if (n > 9) n -= 9; }
      sum += n;
      dbl = !dbl;
    }
    return sum % 10 === 0;
  }

  function check() {
    var errs = {};
    var name = (byName('card_name').value || '').trim();
    var digits = (num.value || '').replace(/[\s-]+/g, '');
    var e = (exp.value || '').trim();
    var code = (cvc.value || '').trim();

    if (name.length < 2 || name.length > 80 || !/^\p{L}[\p{L}\s.'\-]*$/u.test(name)) {
      errs.card_name = 'Please enter the name on the card.';
    }
    if (!/^\d{13,19}$/.test(digits) || !luhn(digits)) {
      errs.card_number = 'Please enter a valid card number.';
    }

    var m = /^(0[1-9]|1[0-2])\s*\/\s*(\d{2})$/.exec(e);
    if (!m) {
      errs.card_exp = 'Use the format MM/YY.';
    } else {
      var now = new Date();
      var nowIdx = now.getFullYear() * 12 + now.getMonth() + 1;
      var idx = (2000 + Number(m[2])) * 12 + Number(m[1]);
      if (idx < nowIdx) errs.card_exp = 'This card has expired.';
      else if (idx > nowIdx + 240) errs.card_exp = 'Please check the expiry date.';
    }

    if (!/^\d{3,4}$/.test(code)) {
      errs.card_cvc = 'Enter the 3 or 4 digit security code.';
    }
    return errs;
  }

  function setError(name, message) {
    var input = byName(name);
    var p = document.getElementById('e-' + name);
    var field = input ? input.closest('.field') : null;
    if (!input || !p) return;
    if (message) {
      p.textContent = message;
      p.hidden = false;
      input.setAttribute('aria-invalid', 'true');
      if (field) field.classList.add('has-error');
    } else {
      p.textContent = '';
      p.hidden = true;
      input.removeAttribute('aria-invalid');
      if (field) field.classList.remove('has-error');
    }
  }

  // Clear a field's message as soon as the visitor edits it
  Array.prototype.forEach.call(inputs, function (i) {
    i.addEventListener('input', function () { setError(i.name, ''); });
  });

  /* ---------- submit ---------- */
  function lock() {
    if (!btn || btn.disabled) return;
    setTimeout(function () {                                // after the form has been submitted
      btn.disabled = true;
      btn.textContent = method() === 'card' ? 'Processing\u2026' : 'Placing order\u2026';
    }, 0);
  }

  form.addEventListener('submit', function (ev) {
    if (method() !== 'card') { lock(); return; }

    var errs = check();
    var order = ['card_name', 'card_number', 'card_exp', 'card_cvc'];
    var first = null;
    order.forEach(function (name) {
      setError(name, errs[name] || '');
      if (errs[name] && !first) first = name;
    });

    if (first) {
      ev.preventDefault();
      byName(first).focus();
      return;
    }
    lock();
  });

  // Coming back with the browser's Back button: undo the "Processing..." lock
  window.addEventListener('pageshow', function (ev) {
    if (ev.persisted && btn && !locked) {
      btn.disabled = false;
      apply();
    }
  });
})();