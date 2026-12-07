/* NORDHAVEN admin: every feature checks that its elements exist, so no page throws. */
(function () {
  'use strict';

  // 1. Confirmations: <form data-confirm="..."> or <a|button data-confirm="...">
  document.addEventListener('submit', function (e) {
    var msg = e.target && e.target.dataset ? e.target.dataset.confirm : null;
    if (msg && !window.confirm(msg)) e.preventDefault();
  });
  document.addEventListener('click', function (e) {
    var el = e.target instanceof Element ? e.target.closest('a[data-confirm], button[data-confirm]') : null;
    if (el && !el.closest('form[data-confirm]') && !window.confirm(el.dataset.confirm)) e.preventDefault();
  });

  // 2. Variant rows (product_form.php)
  var rows = document.getElementById('variant-rows');
  var tpl = document.getElementById('variant-template');
  var addBtn = document.getElementById('add-variant');
  if (rows && tpl && addBtn) {
    var counter = 0;
    addBtn.addEventListener('click', function () {
      var key = 'n' + Date.now() + '_' + counter++;
      rows.insertAdjacentHTML('beforeend', tpl.innerHTML.split('__i__').join(key));
      var field = rows.lastElementChild && rows.lastElementChild.querySelector('input[type="text"]');
      if (field) field.focus();
    });
    rows.addEventListener('click', function (e) {
      var btn = e.target instanceof Element ? e.target.closest('[data-remove-variant]') : null;
      if (!btn) return;
      var row = btn.closest('[data-variant-row]');
      if (!row) return;
      var idInput = row.querySelector('input[name$="[id]"]');
      var saved = idInput && parseInt(idInput.value, 10) > 0;
      if (!saved) { row.remove(); return; }          // new row: just drop it
      var flag = row.querySelector('input[name$="[remove]"]');
      if (!flag) return;
      flag.checked = !flag.checked;                   // saved row: mark, applied on Save
      row.classList.toggle('variant-removed', flag.checked);
      btn.textContent = flag.checked ? 'Undo' : 'Remove';
    });
  }

  // 3. Expand / collapse all order details (orders.php)
  var toggle = document.querySelector('[data-toggle-all]');
  if (toggle) {
    toggle.addEventListener('click', function () {
      var list = document.querySelectorAll(toggle.dataset.toggleAll);
      if (!list.length) return;
      var open = !Array.prototype.every.call(list, function (d) { return d.open; });
      list.forEach(function (d) { d.open = open; });
    });
  }
})();
