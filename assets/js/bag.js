/* =====================================================================
   NORDHAVEN - assets/js/bag.js
   Slide-out bag. Talks to cart.php (JSON). Without JavaScript every link
   and form still works as a normal page, so this is a pure enhancement.
   ===================================================================== */
(function () {
  'use strict';

  var drawer = document.getElementById('bag-drawer');
  if (!drawer) return;

  var overlay  = document.getElementById('bag-overlay');
  var bodyEl   = document.getElementById('bag-body');
  var footEl   = document.getElementById('bag-foot');
  var titleCnt = document.getElementById('bag-title-count');
  var notice   = document.getElementById('bag-notice');
  var closeBtn = drawer.querySelector('.bag-close');
  var endpoint = drawer.dataset.endpoint;
  var csrf     = drawer.dataset.csrf;
  var base     = endpoint.replace(/cart\.php$/, '');

  var lastFocus = null;
  var closeTimer = null;
  var noticeTimer = null;
  var busy = false;

  /* ---------- helpers ---------- */
  function money(n) {
    var p = Number(n).toFixed(2).split('.');
    return '$' + p[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '.' + p[1];
  }

  function el(tag, cls, text) {
    var node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text != null) node.textContent = text;
    return node;
  }

  var HEADERS = { 'X-Requested-With': 'fetch', 'Accept': 'application/json' };

  function load() {
    return fetch(endpoint + '?json=1', { headers: HEADERS, cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }

  function post(data) {
    var fd = new FormData();
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    fd.append('csrf', csrf);
    return fetch(endpoint, { method: 'POST', body: fd, headers: HEADERS, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }

  function showNotice(message, ok) {
    if (!message) return;
    clearTimeout(noticeTimer);
    notice.textContent = message;
    notice.className = 'bag-notice ' + (ok === false ? 'bag-notice--err' : 'bag-notice--ok');
    notice.hidden = false;
    noticeTimer = setTimeout(function () { notice.hidden = true; }, 5000);
  }

  /* ---------- header badge ---------- */
  function updateBadge(count) {
    var badge = document.getElementById('bag-count');
    if (badge) {
      badge.textContent = count;
      badge.classList.toggle('is-empty', count === 0);
    }
    var btn = document.getElementById('bag-toggle');
    if (btn) btn.setAttribute('aria-label', 'Shopping bag, ' + count + ' items');
  }

  /* ---------- rendering ---------- */
  function renderLine(l) {
    var li = el('li', 'bline');

    var img = el('a', 'bline__img');
    img.href = l.url;
    img.style.setProperty('--tone', l.color);
    if (l.image) {
      var im = document.createElement('img');
      im.src = l.image;
      im.alt = '';
      img.appendChild(im);
    } else {
      img.appendChild(el('span', null, l.name.slice(0, 4)));
    }
    li.appendChild(img);

    var main = el('div', 'bline__main');
    var name = el('a', 'bline__name', l.name);
    name.href = l.url;
    main.appendChild(name);

    var fin = el('div', 'bline__finish');
    var dot = el('span', 'dot');
    dot.style.background = l.color;
    fin.appendChild(dot);
    fin.appendChild(document.createTextNode(l.finish));
    main.appendChild(fin);

    if (l.problem === 'out') {
      main.appendChild(el('p', 'bline__problem', 'Out of stock. Remove it to continue.'));
    } else if (l.problem === 'short') {
      main.appendChild(el('p', 'bline__problem', 'Only ' + l.stock + ' left. Lower the quantity.'));
    }

    var row = el('div', 'bline__row');
    var step = el('div', 'stepper');

    var dec = el('button', null, '\u2212');
    dec.type = 'button';
    dec.dataset.act = 'set';
    dec.dataset.variant = l.variant_id;
    dec.dataset.qty = l.qty - 1;
    dec.setAttribute('aria-label', 'Decrease quantity of ' + l.name);

    var qty = el('span', 'stepper__qty', String(l.qty));

    var inc = el('button', null, '+');
    inc.type = 'button';
    inc.dataset.act = 'set';
    inc.dataset.variant = l.variant_id;
    inc.dataset.qty = l.qty + 1;
    inc.disabled = l.qty >= l.max_qty;
    inc.setAttribute('aria-label', 'Increase quantity of ' + l.name);

    step.appendChild(dec);
    step.appendChild(qty);
    step.appendChild(inc);
    row.appendChild(step);
    row.appendChild(el('span', 'bline__price', money(l.line_total)));
    main.appendChild(row);
    li.appendChild(main);

    var rm = el('button', 'bline__remove', '\u00d7');
    rm.type = 'button';
    rm.dataset.act = 'remove';
    rm.dataset.variant = l.variant_id;
    rm.setAttribute('aria-label', 'Remove ' + l.name + ' from bag');
    li.appendChild(rm);

    return li;
  }

  function summaryRow(label, value, cls) {
    var row = el('div', cls || '');
    row.appendChild(el('span', null, label));
    row.appendChild(el('strong', null, value));
    return row;
  }

  function render(state) {
    if (!state) return;
    updateBadge(state.count);
    titleCnt.textContent = state.count ? '(' + state.count + ')' : '';

    bodyEl.textContent = '';
    footEl.textContent = '';

    if (!state.lines.length) {
      var empty = el('div', 'bag-empty');
      empty.appendChild(el('p', 'bag-empty__title', 'Your bag is empty'));
      empty.appendChild(el('p', null, 'Add something you love and it will show up here.'));
      var shop = el('a', 'btn', 'Shop all products');
      shop.href = base + 'products.php';
      empty.appendChild(shop);
      bodyEl.appendChild(empty);
      footEl.hidden = true;
      return;
    }

    var ul = el('ul', 'bag-lines');
    state.lines.forEach(function (l) { ul.appendChild(renderLine(l)); });
    bodyEl.appendChild(ul);

    var sums = el('div', 'bag-sums');
    sums.appendChild(summaryRow('Subtotal', money(state.subtotal)));
    sums.appendChild(summaryRow('Delivery', state.shipping > 0 ? money(state.shipping) : 'Free'));
    sums.appendChild(summaryRow('Total', money(state.total), 'bag-sums__total'));
    footEl.appendChild(sums);

    if (state.shipping > 0) {
      var need = state.free_over - state.subtotal + 0.01;
      footEl.appendChild(el('p', 'bag-hint', 'Add ' + money(need) + ' more for free delivery.'));
    }

    var view = el('a', 'btn btn--ghost', 'View bag');
    view.href = base + 'cart.php';
    footEl.appendChild(view);

    if (state.has_problem) {
      var blocked = el('button', 'btn', 'Fix items to check out');
      blocked.type = 'button';
      blocked.disabled = true;
      footEl.appendChild(blocked);
    } else {
      var go = el('a', 'btn bag-go', 'Checkout');
      go.href = base + 'checkout.php';
      footEl.appendChild(go);
    }
    footEl.hidden = false;
  }

  /* ---------- open / close ---------- */
  function open(skipLoad) {
    if (!drawer.hidden && drawer.classList.contains('is-open')) return;
    lastFocus = document.activeElement;
    clearTimeout(closeTimer);
    drawer.hidden = false;
    overlay.hidden = false;
    void drawer.offsetWidth;                  // let the browser register the start state
    drawer.classList.add('is-open');
    overlay.classList.add('is-open');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.classList.add('bag-open');
    closeBtn.focus();
    if (!skipLoad) load().then(render).catch(function () {});
  }

  function close() {
    drawer.classList.remove('is-open');
    overlay.classList.remove('is-open');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('bag-open');
    closeTimer = setTimeout(function () {
      drawer.hidden = true;
      overlay.hidden = true;
    }, 280);
    if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus();
  }

  /* ---------- events ---------- */

  // Bag icon in the header opens the drawer (the cart page itself keeps the normal link)
  document.addEventListener('click', function (e) {
    var toggle = e.target.closest('#bag-toggle');
    if (toggle && !document.body.classList.contains('page-cart')) {
      e.preventDefault();
      open(false);
      return;
    }
    if (e.target.closest('[data-bag-close]')) {
      close();
    }
  });

  document.addEventListener('keydown', function (e) {
    if (drawer.hidden) return;
    if (e.key === 'Escape') {
      close();
      return;
    }
    if (e.key === 'Tab') {                    // keep focus inside the open drawer
      var f = drawer.querySelectorAll('a[href], button:not([disabled])');
      if (!f.length) return;
      var first = f[0], last = f[f.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  });

  // Quantity buttons and remove inside the drawer
  drawer.addEventListener('click', function (e) {
    var b = e.target.closest('button[data-act]');
    if (!b || busy) return;
    busy = true;
    drawer.classList.add('is-busy');

    var payload = b.dataset.act === 'remove'
      ? { action: 'remove', variant_id: b.dataset.variant }
      : { action: 'update', variant_id: b.dataset.variant, qty: b.dataset.qty };

    post(payload)
      .then(function (s) { render(s); showNotice(s.message, s.ok); })
      .catch(function () { showNotice('Could not update your bag. Please try again.', false); })
      .then(function () { busy = false; drawer.classList.remove('is-busy'); });
  });

  // "Add to bag" on the product page: add via fetch, then slide the drawer open
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!(form instanceof HTMLFormElement) || form.id !== 'bag-form') return;

    e.preventDefault();
    var btn = form.querySelector('button[type="submit"]');
    var label = btn ? btn.textContent : '';
    if (btn) { btn.disabled = true; btn.textContent = 'Adding\u2026'; }

    var fd = new FormData(form);
    fd.append('csrf', csrf);

    fetch(endpoint, { method: 'POST', body: fd, headers: HEADERS, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (s) {
        render(s);
        showNotice(s.message, s.ok);
        open(true);
      })
      .catch(function () {
        form.submit();                        // fall back to the normal page flow
      })
      .then(function () {
        if (btn) { btn.disabled = false; btn.textContent = label; }
      });
  });
})();
