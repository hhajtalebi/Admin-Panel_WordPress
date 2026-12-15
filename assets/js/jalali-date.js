/* Local Jalali date picker for native date fields in the Bagheri panel.
 * Dates submitted to WordPress stay Gregorian YYYY-MM-DD. */
(function () {
  'use strict';
  var formatter;
  try {
    formatter = new Intl.DateTimeFormat('en-u-ca-persian-nu-latn', { year: 'numeric', month: 'numeric', day: 'numeric', timeZone: 'UTC' });
    if (formatter.resolvedOptions().calendar !== 'persian' || !formatter.formatToParts) { return; }
  } catch (e) { return; }
  var months = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
  var weekdays = ['ش','ی','د','س','چ','پ','ج'];
  var dayMs = 86400000;
  function parts(date) {
    var out = {};
    formatter.formatToParts(date).forEach(function (p) { if (p.type === 'year' || p.type === 'month' || p.type === 'day') { out[p.type] = Number(p.value); } });
    return [out.year, out.month, out.day];
  }
  function cmp(a, b) { return a[0] - b[0] || a[1] - b[1] || a[2] - b[2]; }
  function toGregorian(y, m, d) {
    if (y < 1300 || y > 1500 || m < 1 || m > 12 || d < 1 || d > 31) { return null; }
    var target = [y, m, d];
    var lo = Math.floor(Date.UTC(y + 620, 0, 1) / dayMs), hi = Math.floor(Date.UTC(y + 623, 0, 1) / dayMs);
    while (lo <= hi) {
      var mid = Math.floor((lo + hi) / 2), date = new Date(mid * dayMs), n = cmp(parts(date), target);
      if (!n) { return date; }
      if (n < 0) { lo = mid + 1; } else { hi = mid - 1; }
    }
    return null;
  }
  function latin(s) { return s.replace(/[۰-۹٠-٩]/g, function (c) { var n = c.charCodeAt(0); return String(n >= 1776 ? n - 1776 : n - 1632); }); }
  function pad(n) { return String(n).padStart(2, '0'); }
  function greg(date) { return date.getUTCFullYear() + '-' + pad(date.getUTCMonth() + 1) + '-' + pad(date.getUTCDate()); }
  function persianString(a) { return a[0] + '/' + pad(a[1]) + '/' + pad(a[2]); }
  function fromNative(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) { return null; }
    var d = new Date(value + 'T00:00:00Z'); return isNaN(d.getTime()) ? null : parts(d);
  }
  function start() {
    document.querySelectorAll('#bap-app input[type="date"]').forEach(function (source, index) {
      if (source.disabled || source.dataset.bapJalali) { return; }
      var existing = fromNative(source.value);
      // Preserve unusual historical dates instead of presenting an uneditable value.
      if (existing && (existing[0] < 1300 || existing[0] > 1500)) { return; }
      source.dataset.bapJalali = '1';
      var wrap = document.createElement('span'); wrap.className = 'bap-jdate-wrap';
      source.parentNode.insertBefore(wrap, source); wrap.appendChild(source);
      source.style.display = 'none';
      var text = document.createElement('input'); text.type = 'text'; text.className = 'bap-input bap-jdate-input';
      text.inputMode = 'numeric'; text.placeholder = '۱۴۰۵/۰۱/۰۱'; text.dir = 'ltr'; text.autocomplete = 'off';
      text.setAttribute('aria-label', (source.getAttribute('aria-label') || 'تاریخ') + ' شمسی');
      text.required = source.required; source.required = false;
      if (source.id) {
        text.id = source.id + '-jalali';
        document.querySelectorAll('label[for="' + source.id.replace(/[^a-zA-Z0-9_-]/g, '') + '"]').forEach(function (label) { label.htmlFor = text.id; });
      }
      var button = document.createElement('button'); button.type = 'button'; button.className = 'bap-jdate-toggle'; button.textContent = '📅'; button.setAttribute('aria-label', 'انتخاب تاریخ شمسی'); button.setAttribute('aria-expanded','false');
      var panel = document.createElement('div'); panel.className = 'bap-jdate-panel'; panel.hidden = true;
      wrap.appendChild(text); wrap.appendChild(button); wrap.appendChild(panel);
      var initial = fromNative(source.value), today = parts(new Date());
      var current = initial || today, year = current[0], month = current[1];
      if (initial) { text.value = persianString(initial); }
      function commit(date) {
        var value = date ? greg(date) : '';
        if (value && ((source.min && value < source.min) || (source.max && value > source.max))) { text.setCustomValidity('تاریخ خارج از محدوده مجاز است.'); source.value = ''; return false; }
        text.setCustomValidity(''); source.value = value;
        source.dispatchEvent(new Event('change', { bubbles: true }));
        return true;
      }
      function parseInput() {
        var value = latin(text.value.trim()).replace(/[-.]/g, '/');
        if (!value) { commit(null); return; }
        var m = value.match(/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/), d = m && toGregorian(Number(m[1]), Number(m[2]), Number(m[3]));
        if (!d) { source.value = ''; text.setCustomValidity('تاریخ شمسی معتبر را به صورت ۱۴۰۵/۰۱/۰۱ وارد کنید.'); return; }
        if (commit(d)) { text.value = persianString(parts(d)); year = Number(m[1]); month = Number(m[2]); }
      }
      function hide() { panel.hidden = true; button.setAttribute('aria-expanded','false'); }
      function navButton(label, delta) {
        var b = document.createElement('button'); b.type = 'button'; b.textContent = label; b.setAttribute('aria-label', delta < 0 ? 'ماه قبل' : 'ماه بعد');
        b.addEventListener('click', function () { month += delta; if (month < 1) { month = 12; year--; } if (month > 12) { month = 1; year++; } if (year < 1300) { year = 1300; month = 1; } if (year > 1500) { year = 1500; month = 12; } render(); }); return b;
      }
      function render() {
        panel.textContent = '';
        var head = document.createElement('div'); head.className = 'bap-jdate-head'; head.appendChild(navButton('‹', -1));
        var title = document.createElement('strong'); title.textContent = months[month - 1] + ' ' + year; head.appendChild(title); head.appendChild(navButton('›', 1)); panel.appendChild(head);
        var grid = document.createElement('div'); grid.className = 'bap-jdate-grid';
        weekdays.forEach(function (w) { var s = document.createElement('span'); s.textContent = w; s.className = 'bap-jdate-weekday'; grid.appendChild(s); });
        var first = toGregorian(year, month, 1); if (!first) { return; }
        for (var n = 0; n < (first.getUTCDay() + 1) % 7; n++) { grid.appendChild(document.createElement('span')); }
        for (var day = 1; day <= 31; day++) {
          var d = toGregorian(year, month, day); if (!d) { break; }
          (function (date, num) {
            var b = document.createElement('button'); b.type = 'button'; b.textContent = num.toLocaleString('fa-IR'); b.setAttribute('aria-label', num + ' ' + months[month - 1] + ' ' + year);
            var value = greg(date); b.disabled = !!((source.min && value < source.min) || (source.max && value > source.max));
            if (source.value === value) { b.className = 'is-selected'; }
            b.addEventListener('click', function () { if (commit(date)) { text.value = persianString(parts(date)); hide(); text.focus(); } }); grid.appendChild(b);
          }(d, day));
        }
        panel.appendChild(grid);
      }
      text.addEventListener('input', function () { text.setCustomValidity(''); });
      if (source.form) { source.form.addEventListener('submit', function (event) { parseInput(); if (!text.checkValidity()) { event.preventDefault(); text.reportValidity(); } }); }
      text.addEventListener('change', parseInput);
      text.addEventListener('blur', parseInput);
      button.addEventListener('click', function () { if (panel.hidden) { render(); panel.hidden = false; button.setAttribute('aria-expanded','true'); } else { hide(); } });
      document.addEventListener('click', function (e) { if (!wrap.contains(e.target)) { hide(); } });
      wrap.addEventListener('keydown', function (e) { if (e.key === 'Escape') { hide(); button.focus(); } });
    });
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
}());
