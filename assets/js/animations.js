/* =====================================================================
   NORDHAVEN - assets/js/animations.js
   Vanilla JS, no libraries. Safe on every page: each feature checks that
   its elements exist, and the whole file only enhances (CSS keeps the page
   fully visible if this script never runs).
     1. Scroll-progress bar
     2. Cart badge bump (watches #bag-count, so bag.js needs no changes)
     3. Scroll-triggered reveals (IntersectionObserver)
   ===================================================================== */
(function () {
  'use strict';

  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* ---------------------------------------------------------------------
   * 1. Scroll progress bar (kept for reduced-motion users: it is a position
   *    indicator driven directly by scrolling, not an animation)
   * ------------------------------------------------------------------- */
  (function progressBar() {
    var bar = document.createElement('div');
    bar.className = 'scroll-progress';
    bar.setAttribute('aria-hidden', 'true');
    document.body.appendChild(bar);

    var ticking = false;

    function update() {
      ticking = false;
      var doc = document.documentElement;
      var max = doc.scrollHeight - doc.clientHeight;
      var scrollable = max > 8;
      var p = scrollable ? Math.min(1, Math.max(0, (window.pageYOffset || doc.scrollTop) / max)) : 0;
      bar.style.transform = 'scaleX(' + p.toFixed(4) + ')';
      bar.style.opacity = scrollable ? '1' : '0';
    }

    function request() {
      if (!ticking) {
        ticking = true;
        window.requestAnimationFrame(update);
      }
    }

    window.addEventListener('scroll', request, { passive: true });
    window.addEventListener('resize', request);
    window.addEventListener('load', request);
    update();
  })();

  /* ---------------------------------------------------------------------
   * 2. Cart badge: bump when the count changes
   * ------------------------------------------------------------------- */
  (function bagBump() {
    var badge = document.getElementById('bag-count');
    if (!badge || !('MutationObserver' in window)) return;

    var last = parseInt(badge.textContent, 10) || 0;
    var timer = null;

    function bump() {
      var targets = [badge, badge.closest('.bag-btn')];
      targets.forEach(function (el) {
        if (!el) return;
        el.classList.remove('is-bump');
        void el.offsetWidth;                  // restart the animation if it is already running
        el.classList.add('is-bump');
      });
      clearTimeout(timer);
      timer = setTimeout(function () {
        targets.forEach(function (el) { if (el) el.classList.remove('is-bump'); });
      }, 800);
    }

    new MutationObserver(function () {
      var now = parseInt(badge.textContent, 10) || 0;
      if (now === last) return;               // bag.js re-renders with the same number often: ignore
      last = now;
      bump();
    }).observe(badge, { childList: true, characterData: true, subtree: true });
  })();

  /* ---------------------------------------------------------------------
   * 3. Scroll reveals
   *    .reveal       -> hidden (set here, never in the HTML)
   *    .is-visible   -> plays the entrance
   *    both removed  -> after the animation, so hover styles are untouched
   * ------------------------------------------------------------------- */
  if (reduceMotion || !('IntersectionObserver' in window)) return;

  var SELECTOR = '.room-card, .pcard, .value, .section-head, .specs, .pdp__info';
  var nodes = Array.prototype.slice.call(document.querySelectorAll(SELECTOR));
  if (!nodes.length) return;

  function clean(el) {
    el.classList.remove('reveal', 'is-visible');
    el.style.removeProperty('--i');
  }

  function show(el, index) {
    el.style.setProperty('--i', String(Math.min(index, 7)));   // stagger step, capped
    el.classList.add('is-visible');
    // Cleanup when the entrance finishes, with a timer as a safety net
    setTimeout(function () { clean(el); }, 1300 + Math.min(index, 7) * 80);
  }

  try {
    nodes.forEach(function (el) {
      el.classList.add('reveal');
      el.addEventListener('animationend', function (e) {
        if (e.target === el && e.animationName === 'nh-reveal') clean(el);
      });
    });

    var observer = new IntersectionObserver(function (entries) {
      var batch = [];

      entries.forEach(function (entry) {
        var el = entry.target;
        if (entry.isIntersecting) {
          batch.push(el);
          observer.unobserve(el);
        } else if (entry.boundingClientRect.bottom <= 0) {
          // Already scrolled past (anchor jump, restored scroll position): just show it
          clean(el);
          observer.unobserve(el);
        }
      });

      // Stagger in reading order
      batch.sort(function (a, b) {
        return a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
      });
      batch.forEach(show);
    }, { threshold: 0.1, rootMargin: '0px 0px -6% 0px' });

    nodes.forEach(function (el) { observer.observe(el); });

    // Safety net: anything on screen (or above it) that is somehow still hidden after 3s gets shown
    setTimeout(function () {
      nodes.forEach(function (el) {
        if (el.classList.contains('reveal') && !el.classList.contains('is-visible')) {
          if (el.getBoundingClientRect().top < window.innerHeight) clean(el);
        }
      });
    }, 3000);

  } catch (err) {
    // If anything above fails, never leave content hidden
    nodes.forEach(clean);
    if (window.console) console.error('[NORDHAVEN] animations disabled:', err);
  }
})();
