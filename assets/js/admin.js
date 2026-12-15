/**
 * Bagheri Admin Panel — core UI script (no dependencies except jQuery for WP integrations).
 * Handles: sidebar toggle, user/notification dropdowns, quick global search,
 * toast notifications, confirm dialogs, bulk table selection, generic AJAX helpers,
 * image pickers/media modal bridging, tag inputs, gallery pickers, Qty steppers.
 */
(function ($) {
  'use strict';

  var BAP = window.BAP || { ajaxUrl: '/wp-admin/admin-ajax.php', ajaxNonce: '', i18n: {} };
  var i18n = BAP.i18n || {};

  function t(key, fallback) {
    return i18n[key] || fallback || key;
  }

  /* ---------------- Toasts ---------------- */
  function toastRoot() {
    var root = document.getElementById('bap-toasts');
    if (!root) {
      root = document.createElement('div');
      root.id = 'bap-toasts';
      root.className = 'bap-toasts';
      root.setAttribute('role', 'status');
      root.setAttribute('aria-live', 'polite');
      document.body.appendChild(root);
    }
    return root;
  }

  function toast(message, tone, timeout) {
    tone = tone || 'info';
    var root = toastRoot();
    var el = document.createElement('div');
    el.className = 'bap-toast tone-' + tone;
    var msg = document.createElement('span');
    msg.className = 'bap-toast-msg';
    msg.textContent = message;
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'bap-link-btn';
    btn.textContent = 'بستن';
    btn.addEventListener('click', function () { el.remove(); });
    el.appendChild(msg);
    el.appendChild(btn);
    root.appendChild(el);
    setTimeout(function () { if (el.parentNode) el.remove(); }, timeout || 4200);
    return el;
  }

  /* ---------------- Confirm modal ---------------- */
  function confirmDialog(opts) {
    return new Promise(function (resolve) {
      opts = opts || {};
      var backdrop = document.createElement('div');
      backdrop.className = 'bap-modal-backdrop';
      backdrop.setAttribute('role', 'dialog');
      backdrop.setAttribute('aria-modal', 'true');
      backdrop.innerHTML =
        '<div class="bap-modal" role="document">' +
        '<div class="bap-modal-head"><div class="bap-modal-title"></div>' +
        '<button type="button" class="bap-icon-btn" data-bap-close aria-label="بستن">✕</button></div>' +
        '<div class="bap-modal-body"></div>' +
        '<div class="bap-modal-foot"></div></div>';
      var titleEl = backdrop.querySelector('.bap-modal-title');
      var bodyEl = backdrop.querySelector('.bap-modal-body');
      var footEl = backdrop.querySelector('.bap-modal-foot');
      titleEl.textContent = opts.title || 'تأیید عملیات';
      if (typeof opts.html === 'string') { bodyEl.innerHTML = opts.html; }
      else { bodyEl.textContent = opts.message || t('confirm', 'آیا مطمئن هستید؟'); }

      var cancelBtn = document.createElement('button');
      cancelBtn.type = 'button';
      cancelBtn.className = 'bap-btn bap-btn-outline';
      cancelBtn.textContent = opts.cancelText || 'انصراف';
      var okBtn = document.createElement('button');
      okBtn.type = 'button';
      okBtn.className = 'bap-btn ' + (opts.danger ? 'bap-btn-danger-solid' : 'bap-btn-primary');
      okBtn.textContent = opts.confirmText || 'تأیید';
      footEl.appendChild(cancelBtn);
      footEl.appendChild(okBtn);

      function close(result) {
        document.removeEventListener('keydown', onKey);
        backdrop.remove();
        resolve(result);
      }
      function onKey(e) {
        if (e.key === 'Escape') { close(false); }
        if (e.key === 'Enter' && document.activeElement === okBtn) { close(true); }
      }
      cancelBtn.addEventListener('click', function () { close(false); });
      okBtn.addEventListener('click', function () { close(true); });
      backdrop.querySelector('[data-bap-close]').addEventListener('click', function () { close(false); });
      backdrop.addEventListener('mousedown', function (e) { if (e.target === backdrop) { close(false); } });
      document.addEventListener('keydown', onKey);
      document.body.appendChild(backdrop);
      okBtn.focus();
    });
  }

  /* ---------------- AJAX helper ---------------- */
  function ajax(action, data, opts) {
    opts = opts || {};
    var payload = $.extend({ action: 'bap_' + action, nonce: BAP.ajaxNonce }, data || {});
    return $.ajax({
      url: BAP.ajaxUrl,
      method: opts.method || 'POST',
      data: payload,
      dataType: 'json'
    }).then(function (res) {
      if (res && res.success) { return res.data; }
      var msg = (res && res.data && res.data.message) ? res.data.message : t('error', 'خطایی رخ داد.');
      return Promise.reject(new Error(msg));
    }, function (xhr) {
      var msg = t('error', 'خطایی رخ داد.');
      if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
        msg = xhr.responseJSON.data.message;
      }
      return Promise.reject(new Error(msg));
    });
  }

  function setLoading(el, on) {
    if (!el) { return; }
    el.classList.toggle('is-loading', !!on);
    if (on) { el.setAttribute('disabled', 'disabled'); } else { el.removeAttribute('disabled'); }
  }

  /* ---------------- Sidebar ---------------- */
  function initSidebar() {
    var app = document.getElementById('bap-app');
    if (!app) { return; }

    // Restore collapsed preference on desktop.
    try {
      if (localStorage.getItem('bap_sidebar_collapsed') === '1' && window.innerWidth > 960) {
        app.classList.add('is-collapsed');
      }
    } catch (e) {}

    document.querySelectorAll('[data-bap-sidebar-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (window.innerWidth <= 960) {
          app.classList.toggle('is-sidebar-open');
        } else {
          app.classList.toggle('is-collapsed');
          try { localStorage.setItem('bap_sidebar_collapsed', app.classList.contains('is-collapsed') ? '1' : '0'); } catch (e) {}
        }
      });
    });
  }

  /* ---------------- Dropdowns ---------------- */
  function initDropdowns() {
    function bind(toggleId, panelId) {
      var toggle = document.getElementById(toggleId);
      var panel = document.getElementById(panelId);
      if (!toggle || !panel) { return; }
      toggle.addEventListener('click', function (e) {
        e.stopPropagation();
        var willOpen = panel.hidden;
        panel.hidden = !willOpen;
        toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        if (willOpen && panelId === 'bap-notif-panel') { loadNotifications(); }
      });
      document.addEventListener('click', function (e) {
        if (!panel.hidden && !panel.contains(e.target) && e.target !== toggle && !toggle.contains(e.target)) {
          panel.hidden = true;
          toggle.setAttribute('aria-expanded', 'false');
        }
      });
    }
    bind('bap-user-toggle', 'bap-user-dropdown');
    bind('bap-notif-toggle', 'bap-notif-panel');
  }

  /* ---------------- Notifications ---------------- */
  var notifIcons = {
    new_order: ['#e8f1fb', '#2a6fb8', '🛒'],
    low_stock: ['#fdf3e1', '#b46a08', '📦'],
    out_of_stock: ['#fbe9e9', '#c93a3a', '⛔'],
    order_status: ['#e6f5ee', '#17915c', '✓'],
    payment_error: ['#fbe9e9', '#c93a3a', '!'],
    system: ['#eef1f5', '#5b6b7f', 'i']
  };

  function escapeHtml(s) {
    var div = document.createElement('div');
    div.textContent = s == null ? '' : String(s);
    return div.innerHTML;
  }

  function loadNotifications() {
    var list = document.getElementById('bap-notif-list');
    if (!list) { return; }
    list.innerHTML = '<div class="bap-notif-empty"><span class="bap-spinner"></span> ' + escapeHtml(t('loading', 'در حال بارگذاری…')) + '</div>';
    ajax('get_notifications', { limit: 8 }).then(function (data) {
      var items = (data && data.items) || [];
      if (!items.length) {
        list.innerHTML = '<div class="bap-notif-empty">اعلان جدیدی ندارید.</div>';
        return;
      }
      list.innerHTML = items.map(function (n) {
        var ic = notifIcons[n.type] || notifIcons.system;
        var href = n.link || '#';
        return '<a class="bap-notif-item' + (n.is_read ? '' : ' is-unread') + '" href="' + escapeHtml(href) + '">' +
          '<span class="bap-notif-ico" style="background:' + ic[0] + ';color:' + ic[1] + '">' + ic[2] + '</span>' +
          '<span class="bap-notif-body"><span class="bap-notif-title">' + escapeHtml(n.title) + '</span>' +
          '<span class="bap-notif-msg">' + escapeHtml(n.message) + '</span>' +
          '<span class="bap-notif-time">' + escapeHtml(n.time_ago) + '</span></span></a>';
      }).join('');
    }).catch(function (err) {
      list.innerHTML = '<div class="bap-notif-empty">' + escapeHtml(err.message) + '</div>';
    });
  }

  function initNotifications() {
    var originalTitle = document.title;
    var initialDot = document.getElementById('bap-notif-count');
    var initialCount = initialDot ? parseInt(initialDot.getAttribute('data-count'), 10) : 0;
    if (initialCount > 0) { document.title = '(' + (initialCount > 99 ? '99+' : initialCount) + ') ' + originalTitle; }
    var readAll = document.getElementById('bap-notif-read-all');
    if (readAll) {
      readAll.addEventListener('click', function () {
        ajax('read_notifications', { ids: 'all' }).then(function () {
          var list = document.getElementById('bap-notif-list');
          if (list) { list.querySelectorAll('.is-unread').forEach(function (el) { el.classList.remove('is-unread'); }); }
          var dot = document.getElementById('bap-notif-count');
          if (dot) { dot.remove(); }
          document.title = originalTitle;
          var navBadge = document.querySelector('.bap-nav-badge');
          if (navBadge) { navBadge.remove(); }
          toast('همه اعلان‌ها خوانده‌شده شد.', 'success');
        }).catch(function (err) { toast(err.message, 'error'); });
      });
    }
  }

  /* ---------------- Optional browser notifications ---------------- */
  function initDesktopNotifications() {
    var button = document.getElementById('bap-desktop-notifications');
    var status = document.getElementById('bap-desktop-notifications-status');
    if (!button || !status) { return; }
    var key = 'bapDesktopNotificationsEnabled';
    var timer = null, running = false, generation = 0, lastId = null;
    var supported = window.isSecureContext && 'Notification' in window;
    function enabled() { try { return localStorage.getItem(key) === 'yes'; } catch (e) { return false; } }
    function setEnabled(value) { try { localStorage.setItem(key, value ? 'yes' : 'no'); return true; } catch (e) { return false; } }
    function render() {
      var active = supported && Notification.permission === 'granted' && enabled();
      button.disabled = !supported;
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
      button.textContent = active ? 'خاموش‌کردن اعلان مرورگر' : 'فعال‌سازی اعلان مرورگر';
      status.textContent = !supported ? 'مرورگر یا اتصال امن از اعلان پشتیبانی نمی‌کند.' :
        (Notification.permission === 'denied' ? 'دسترسی اعلان در تنظیمات مرورگر مسدود است.' :
          (active ? 'روشن است؛ فقط هنگام باز بودن پنل.' : 'فقط هنگام باز بودن پنل و با اجازه مرورگر.'));
    }
    function stop() { generation++; running = false; lastId = null; if (timer) { clearTimeout(timer); timer = null; } }
    function poll(token) {
      if (!running || token !== generation || !enabled() || Notification.permission !== 'granted') { stop(); render(); return; }
      ajax('get_notifications', { limit: 30 }).then(function (data) {
        if (!running || token !== generation) { return; }
        var items = (data && data.items) || [];
        var max = lastId === null ? 0 : lastId;
        items.forEach(function (item) { max = Math.max(max, Number(item.id) || 0); });
        if (lastId !== null) {
          var fresh = items.filter(function (item) { return Number(item.id) > lastId && !item.is_read && ['new_order', 'low_stock', 'out_of_stock'].indexOf(item.type) >= 0; });
          fresh.slice(0, 3).forEach(function (item) {
            try {
              var title = item.type === 'new_order' ? 'سفارش جدید' : 'هشدار موجودی';
              var note = new Notification(title, { body: 'برای جزئیات به پنل مدیریت مراجعه کنید.', tag: 'bap-' + item.id });
              note.onclick = function () { window.focus(); note.close(); };
            } catch (e) { /* Browser/OS may block desktop notifications. */ }
          });
        }
        lastId = max;
      }).catch(function () { /* Retry later; no repeated permission prompts. */ }).then(function () {
        if (running && token === generation) { timer = setTimeout(function () { poll(token); }, 60000); }
      });
    }
    function start() { if (running || !supported || !enabled() || Notification.permission !== 'granted') { return; } running = true; lastId = null; generation++; poll(generation); }
    button.addEventListener('click', function () {
      if (!supported) { return; }
      if (enabled() && Notification.permission === 'granted') { setEnabled(false); stop(); render(); return; }
      if (Notification.permission === 'denied') { setEnabled(false); stop(); render(); return; }
      Notification.requestPermission().then(function (permission) {
        if (permission === 'granted') {
          if (!setEnabled(true)) { status.textContent = 'ذخیره تنظیمات مرورگر امکان‌پذیر نیست.'; return; }
          render(); start();
        } else { render(); }
      }).catch(function () { status.textContent = 'دریافت اجازه اعلان امکان‌پذیر نشد.'; });
    });
    window.addEventListener('storage', function (e) { if (e.key === key) { if (enabled()) { start(); } else { stop(); } render(); } });
    render(); start();
  }

  /* ---------------- Global quick search ---------------- */
  function initGlobalSearch() {
    var input = document.getElementById('bap-global-search');
    var panel = document.getElementById('bap-search-results');
    if (!input || !panel) { return; }

    var timer = null;
    var lastQuery = '';
    var controller = null;

    function showPanel() { panel.hidden = false; input.setAttribute('aria-expanded', 'true'); }
    function hidePanel() { panel.hidden = true; input.setAttribute('aria-expanded', 'false'); }

    function renderResults(data, query) {
      var html = '';
      var total = 0;
      var groups = [
        ['orders', 'سفارشات', 'orders'],
        ['products', 'محصولات', 'products'],
        ['customers', 'مشتریان', 'customers'],
        ['posts', 'نوشته‌ها و برگه‌ها', 'content']
      ];
      groups.forEach(function (g) {
        var items = (data[g[0]] || []);
        if (!items.length) { return; }
        total += items.length;
        html += '<div class="bap-search-group-title">' + g[1] + '</div>';
        items.forEach(function (it) {
          var thumb = it.thumb ? '<img class="bap-search-item-thumb" src="' + escapeHtml(it.thumb) + '" alt="">'
            : '<span class="bap-search-item-thumb"></span>';
          html += '<a class="bap-search-item" href="' + escapeHtml(it.url) + '" role="option">' + thumb +
            '<span class="bap-search-item-meta"><span class="bap-search-item-title">' + escapeHtml(it.title) + '</span>' +
            '<span class="bap-search-item-sub">' + escapeHtml(it.sub || '') + '</span></span></a>';
        });
        html += '<a class="bap-search-more" href="' + escapeHtml((data.more && data.more[g[0]]) || '#') + '">مشاهده همه نتایج ' + g[1] + ' ←</a>';
      });
      if (!total) {
        html = '<div class="bap-search-empty">نتیجه‌ای برای «' + escapeHtml(query) + '» پیدا نشد.</div>';
      }
      panel.innerHTML = html;
      showPanel();
    }

    function run(query) {
      lastQuery = query;
      if (controller) { controller.abort(); }
      controller = new AbortController();
      ajax('global_search', { q: query }).then(function (data) {
        if (query !== input.value.trim()) { return; }
        renderResults(data || {}, query);
      }).catch(function (err) {
        if (err && err.name === 'AbortError') { return; }
        panel.innerHTML = '<div class="bap-search-empty">' + escapeHtml(err.message || t('error', 'خطایی رخ داد.')) + '</div>';
        showPanel();
      });
    }

    input.addEventListener('input', function () {
      var q = input.value.trim();
      if (q.length < 2) { hidePanel(); return; }
      clearTimeout(timer);
      timer = setTimeout(function () { run(q); }, 320);
    });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { hidePanel(); input.blur(); }
      if (e.key === 'Enter') { e.preventDefault(); if (input.value.trim().length >= 2) { run(input.value.trim()); } }
      if (e.key === 'ArrowDown') {
        var first = panel.querySelector('.bap-search-item');
        if (first) { e.preventDefault(); first.focus(); }
      }
    });
    panel.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { hidePanel(); input.focus(); }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        var items = Array.prototype.slice.call(panel.querySelectorAll('.bap-search-item, .bap-search-more'));
        var idx = items.indexOf(document.activeElement);
        if (e.key === 'ArrowDown' && idx < items.length - 1) { e.preventDefault(); items[idx + 1].focus(); }
        if (e.key === 'ArrowUp') { e.preventDefault(); if (idx > 0) { items[idx - 1].focus(); } else { input.focus(); } }
      }
    });
    document.addEventListener('click', function (e) {
      if (!panel.hidden && !panel.contains(e.target) && e.target !== input) { hidePanel(); }
    });
    // "/" focuses search (unless typing in a field).
    document.addEventListener('keydown', function (e) {
      if (e.key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey) {
        var tag = (document.activeElement && document.activeElement.tagName || '').toLowerCase();
        if (tag !== 'input' && tag !== 'textarea' && tag !== 'select' && !document.activeElement.isContentEditable) {
          e.preventDefault();
          input.focus();
        }
      }
    });
  }

  /* ---------------- Quick regular price for simple products ---------------- */
  function initQuickPrices() {
    var page = document.getElementById('bap-products-page');
    if (!page) { return; }
    page.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && e.target.matches('[data-bap-quick-price] input')) {
        e.preventDefault();
        var save = e.target.closest('[data-bap-quick-price]').querySelector('[data-bap-save-price]');
        if (save) { save.click(); }
      }
    });
    page.addEventListener('click', function (e) {
      var button = e.target.closest('[data-bap-save-price]');
      if (!button || button.disabled) { return; }
      var box = button.closest('[data-bap-quick-price]');
      var input = box && box.querySelector('input');
      if (!box || !input) { return; }
      var submitted = input.value.trim();
      button.disabled = true;
      input.disabled = true;
      ajax('quick_save_product', { product_id: box.getAttribute('data-product-id'), field: 'regular_price', value: submitted, expected: box.getAttribute('data-original') }).then(function (data) {
        box.setAttribute('data-original', data.regular_price);
        input.value = data.regular_price;
        var cell = box.closest('td');
        var display = cell && cell.querySelector('[data-bap-price-display]');
        if (display) { display.innerHTML = data.price_html || '<span class="text-muted">قیمت ندارد</span>'; }
        toast('قیمت اصلی ذخیره شد.', 'success');
      }).catch(function (err) { toast(err.message || 'ذخیره قیمت ناموفق بود.', 'error'); }).then(function () {
        button.disabled = false;
        input.disabled = false;
      });
    });
  }

  function initQuickSkuAndStock() {
    var page = document.getElementById('bap-products-page');
    if (!page) { return; }
    page.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && e.target.matches('[data-bap-quick-sku] input')) {
        e.preventDefault();
        var button = e.target.closest('[data-bap-quick-sku]').querySelector('[data-bap-save-sku]');
        if (button) { button.click(); }
      }
    });
    page.addEventListener('click', function (e) {
      var button = e.target.closest('[data-bap-save-sku]');
      if (button && !button.disabled) {
        var box = button.closest('[data-bap-quick-sku]');
        var input = box && box.querySelector('input');
        if (!box || !input) { return; }
        button.disabled = true; input.disabled = true;
        ajax('quick_save_product', { product_id: box.getAttribute('data-product-id'), field: 'sku', value: input.value.trim(), expected: box.getAttribute('data-original') }).then(function (data) {
          box.setAttribute('data-original', data.sku); input.value = data.sku;
          var display = box.parentNode.querySelector('[data-bap-sku-display]');
          if (display) { display.textContent = data.sku || '—'; }
          toast('شناسه کالا ذخیره شد.', 'success');
        }).catch(function (err) { toast(err.message || 'ذخیره شناسه ناموفق بود.', 'error'); }).then(function () { button.disabled = false; input.disabled = false; });
        return;
      }
      var stockButton = e.target.closest('[data-bap-stock-change]');
      if (!stockButton || stockButton.disabled) { return; }
      var stockBox = stockButton.closest('[data-bap-quick-stock]');
      if (!stockBox || stockBox.getAttribute('data-busy') === '1') { return; }
      var op = stockButton.getAttribute('data-bap-stock-change');
      var qty = parseFloat(stockBox.getAttribute('data-qty'));
      stockBox.setAttribute('data-busy', '1');
      var controls = stockBox.querySelectorAll('button');
      controls.forEach(function (control) { control.disabled = true; });
      var approval = op === 'decrease' && qty < 1 ? confirmDialog({ title: 'موجودی منفی', message: 'کاهش موجودی ممکن است آن را منفی کند. ادامه می‌دهید؟', danger: true, confirmText: 'ادامه' }) : Promise.resolve(true);
      approval.then(function (ok) {
        if (!ok) { return; }
        return ajax('update_stock', { product_id: stockBox.getAttribute('data-product-id'), operation: op, qty: '1', reason: 'تغییر سریع از فهرست محصولات', quick_list: '1' }).then(function (data) {
          stockBox.setAttribute('data-qty', data.new_qty);
          var cell = stockBox.closest('td');
          var number = cell && cell.querySelector('[data-bap-stock-qty]');
          if (number) { number.textContent = String(data.new_qty); }
          var badge = cell && cell.querySelector('.bap-badge');
          if (badge) {
            badge.textContent = data.stock_label;
            var tone = ['success','neutral','warning','danger','info'].indexOf(data.stock_tone) >= 0 ? data.stock_tone : 'neutral';
            badge.className = 'bap-badge tone-' + tone;
          }
          toast('موجودی به‌روزرسانی شد.', 'success');
        });
      }).catch(function (err) { toast(err.message || 'تغییر موجودی ناموفق بود.', 'error'); }).then(function () {
        stockBox.removeAttribute('data-busy'); controls.forEach(function (control) { control.disabled = false; });
      });
    });
  }

  /* ---------------- Bulk select ---------------- */
  function initBulkSelect() {
    var table = document.querySelector('[data-bap-bulk-table]');
    if (!table) { return; }
    var checkAll = table.querySelector('[data-bap-check-all]');
    var boxes = function () { return Array.prototype.slice.call(table.querySelectorAll('input[name="ids[]"]')); };
    var bar = document.querySelector('[data-bap-bulkbar]');
    var countEl = bar ? bar.querySelector('.bap-bulk-count') : null;

    function refresh() {
      var checked = boxes().filter(function (b) { return b.checked; });
      boxes().forEach(function (b) { var tr = b.closest('tr'); if (tr) { tr.classList.toggle('is-selected', b.checked); } });
      if (checkAll) { checkAll.checked = checked.length > 0 && checked.length === boxes().length; checkAll.indeterminate = checked.length > 0 && checked.length < boxes().length; }
      if (bar) {
        bar.classList.toggle('is-visible', checked.length > 0);
        if (countEl) { countEl.textContent = checked.length + ' مورد انتخاب شد'; }
      }
    }
    if (checkAll) {
      checkAll.addEventListener('change', function () {
        boxes().forEach(function (b) { b.checked = checkAll.checked; });
        refresh();
      });
    }
    table.addEventListener('change', function (e) {
      if (e.target && e.target.name === 'ids[]') { refresh(); }
    });
    refresh();

    // Bulk form submit: confirm + confirm deletion.
    var form = table.closest('form');
    if (form) {
      form.addEventListener('submit', function (e) {
        var actionSel = form.querySelector('[data-bap-bulk-action]');
        if (actionSel && actionSel.value && actionSel.value.indexOf('delete') !== -1) {
          e.preventDefault();
          confirmDialog({ title: 'حذف گروهی', message: t('confirmDelete', 'موارد انتخاب‌شده حذف می‌شوند. آیا مطمئن هستید؟'), danger: true, confirmText: 'حذف کن' })
            .then(function (ok) { if (ok) { form.submit(); } });
        }
      });
    }
  }

  /* ---------------- Generic confirm links/buttons ---------------- */
  function initConfirms() {
    document.addEventListener('click', function (e) {
      var el = e.target.closest('[data-bap-confirm]');
      if (!el) { return; }
      e.preventDefault();
      var msg = el.getAttribute('data-bap-confirm') || t('confirm', 'آیا مطمئن هستید؟');
      confirmDialog({ message: msg, danger: el.hasAttribute('data-bap-danger'), confirmText: el.getAttribute('data-bap-confirm-ok') || 'تأیید' })
        .then(function (ok) {
          if (!ok) { return; }
          if (el.tagName === 'A') { window.location.href = el.href; }
          else if (el.form) { el.form.submit(); }
          else if (el.hasAttribute('data-bap-submit-form')) { document.getElementById(el.getAttribute('data-bap-submit-form')).submit(); }
        });
    });
  }

  /* ---------------- AJAX forms ---------------- */
  function initAjaxForms() {
    document.querySelectorAll('form[data-bap-ajax]').forEach(function (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var action = form.getAttribute('data-bap-ajax');
        var btn = form.querySelector('[type="submit"]');
        var data = $(form).serializeArray();
        setLoading(btn, true);
        var payload = {};
        data.forEach(function (p) {
          if (p.name in payload) {
            if (!Array.isArray(payload[p.name])) { payload[p.name] = [payload[p.name]]; }
            payload[p.name].push(p.value);
          } else { payload[p.name] = p.value; }
        });
        ajax(action, payload).then(function (res) {
          setLoading(btn, false);
          if (form.hasAttribute('data-bap-ajax-reload')) { window.location.reload(); return; }
          if (res && res.redirect) { window.location.href = res.redirect; return; }
          toast((res && res.message) || t('saved', 'ذخیره شد.'), 'success');
          form.dispatchEvent(new CustomEvent('bap:ajax-success', { detail: res, bubbles: true }));
          if (form.hasAttribute('data-bap-ajax-reset')) { form.reset(); }
        }).catch(function (err) {
          setLoading(btn, false);
          toast(err.message, 'error', 6000);
        });
      });
    });
  }

  /* ---------------- Collapse panels ---------------- */
  function initCollapse() {
    document.addEventListener('click', function (e) {
      var head = e.target.closest('.bap-collapse-head');
      if (!head) { return; }
      head.closest('.bap-collapse').classList.toggle('is-closed');
    });
  }

  /* ---------------- Tabs ---------------- */
  function initTabs() {
    document.querySelectorAll('[data-bap-tabs]').forEach(function (wrap) {
      var tabs = wrap.querySelectorAll('[data-bap-tab]');
      tabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
          tabs.forEach(function (x) { x.classList.remove('is-active'); x.setAttribute('aria-selected', 'false'); });
          tab.classList.add('is-active');
          tab.setAttribute('aria-selected', 'true');
          var target = tab.getAttribute('data-bap-tab');
          wrap.querySelectorAll('[data-bap-tab-panel]').forEach(function (p) {
            p.hidden = p.getAttribute('data-bap-tab-panel') !== target;
          });
          // Redraw charts in newly visible panel.
          if (window.BAPCharts) { setTimeout(function () { window.BAPCharts.renderAll(wrap); }, 60); }
        });
      });
    });
  }

  /* ---------------- Media picker (WP media modal) ---------------- */
  var mediaFrames = {};

  function openMediaModal(opts) {
    if (!window.wp || !window.wp.media) { return null; }
    var frame = window.wp.media({
      title: opts.title || 'انتخاب تصویر',
      button: { text: opts.button || 'استفاده از این تصویر' },
      multiple: opts.multiple === true,
      library: { type: opts.type || 'image' }
    });
    frame.on('select', function () {
      var sel = frame.state().get('selection');
      var items = [];
      sel.each(function (att) { items.push(att.toJSON()); });
      if (opts.onSelect) { opts.onSelect(items); }
    });
    frame.open();
    return frame;
  }

  function initMediaPickers() {
    var frames = document.querySelectorAll('[data-bap-image-id]');
    if (!frames.length) { return; }

    // Ensure WP media scripts are present when the page uses pickers.
    function ensureMedia(cb) {
      if (window.wp && window.wp.media) { cb(); return; }
      var s = document.createElement('script');
      s.src = '/wp-includes/js/media-editor.min.js';
      // Fallback: enqueue via wp_enqueue_media() on server side; if unavailable, load wp.media wrapper.
      cb();
    }

    document.addEventListener('click', function (e) {
      var pick = e.target.closest('[data-bap-pick-image]');
      if (pick) {
        e.preventDefault();
        var field = pick.closest('[data-bap-image-field]');
        if (!field) { return; }
        openMediaModal({
          multiple: field.getAttribute('data-bap-multiple') === '1',
          onSelect: function (items) {
            if (!items.length) { return; }
            var inputId = field.querySelector('[data-bap-image-id]');
            var preview = field.querySelector('[data-bap-image-preview]');
            var inputIds = field.querySelector('[data-bap-image-ids]');
            var gallery = field.querySelector('[data-bap-image-gallery]');
            if (inputIds) {
              // gallery mode
              var ids = (inputIds.value || '').split(',').filter(Boolean).map(Number);
              var html = gallery.innerHTML;
              items.forEach(function (it) {
                if (ids.indexOf(it.id) !== -1) { return; }
                ids.push(it.id);
                var url = (it.sizes && it.sizes.thumbnail ? it.sizes.thumbnail.url : it.url);
                html += '<div class="bap-gallery-item" data-id="' + it.id + '"><img src="' + url + '" alt="">' +
                  '<button type="button" class="bap-gallery-remove" data-bap-remove-gallery="' + it.id + '" aria-label="حذف">✕</button></div>';
              });
              gallery.innerHTML = html;
              inputIds.value = ids.join(',');
            } else {
              var it = items[0];
              if (inputId) { inputId.value = it.id; }
              var url = (it.sizes && it.sizes.medium ? it.sizes.medium.url : it.url);
              if (preview) { preview.innerHTML = '<img src="' + url + '" alt="">'; }
              field.dispatchEvent(new CustomEvent('bap:image-picked', { detail: it, bubbles: true }));
            }
          }
        });
      }

      var clear = e.target.closest('[data-bap-clear-image]');
      if (clear) {
        e.preventDefault();
        var field = clear.closest('[data-bap-image-field]');
        if (!field) { return; }
        var idInput = field.querySelector('[data-bap-image-id]');
        var preview = field.querySelector('[data-bap-image-preview]');
        var idsInput = field.querySelector('[data-bap-image-ids]');
        var gallery = field.querySelector('[data-bap-image-gallery]');
        if (idsInput) {
          idsInput.value = '';
          if (gallery) { gallery.innerHTML = ''; }
        } else {
          if (idInput) { idInput.value = ''; }
          if (preview) { preview.innerHTML = 'بدون تصویر'; }
        }
      }

      var removeGallery = e.target.closest('[data-bap-remove-gallery]');
      if (removeGallery) {
        e.preventDefault();
        var field2 = removeGallery.closest('[data-bap-image-field]');
        var item = removeGallery.closest('.bap-gallery-item');
        var idsInput2 = field2 ? field2.querySelector('[data-bap-image-ids]') : null;
        var rid = String(removeGallery.getAttribute('data-bap-remove-gallery'));
        if (idsInput2) {
          idsInput2.value = (idsInput2.value || '').split(',').filter(function (x) { return x && x !== rid; }).join(',');
        }
        if (item) { item.remove(); }
      }
    });
  }

  /* ---------------- Tag input ---------------- */
  function initTagInputs() {
    document.querySelectorAll('[data-bap-tags]').forEach(function (wrap) {
      var input = wrap.querySelector('.bap-tags-input');
      var hidden = wrap.parentNode.querySelector('[data-bap-tags-value]') || wrap.querySelector('[data-bap-tags-value]');
      function sync() {
        if (!hidden) { return; }
        var vals = [];
        wrap.querySelectorAll('.bap-tag').forEach(function (tag) { vals.push(tag.getAttribute('data-value')); });
        hidden.value = vals.join(',');
      }
      function addTag(value) {
        value = value.trim();
        if (!value) { return; }
        var exists = Array.prototype.some.call(wrap.querySelectorAll('.bap-tag'), function (el) { return el.getAttribute('data-value') === value; });
        if (exists) { return; }
        var tag = document.createElement('span');
        tag.className = 'bap-tag';
        tag.setAttribute('data-value', value);
        tag.innerHTML = '<span></span><button type="button" aria-label="حذف">✕</button>';
        tag.querySelector('span').textContent = value;
        tag.querySelector('button').addEventListener('click', function () { tag.remove(); sync(); });
        wrap.insertBefore(tag, input);
        sync();
      }
      if (input) {
        input.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ',') {
            e.preventDefault();
            addTag(input.value);
            input.value = '';
          }
          if (e.key === 'Backspace' && input.value === '') {
            var last = wrap.querySelector('.bap-tag:last-of-type');
            if (last) { last.remove(); sync(); }
          }
        });
        input.addEventListener('blur', function () { if (input.value.trim()) { addTag(input.value); input.value = ''; } });
      }
      sync();
    });
  }

  /* ---------------- Qty steppers ---------------- */
  function initSteppers() {
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-bap-step]');
      if (!btn) { return; }
      e.preventDefault();
      var input = btn.closest('[data-bap-stepper]').querySelector('input');
      var step = parseFloat(btn.getAttribute('data-bap-step')) || 1;
      var val = parseFloat(input.value) || 0;
      var min = input.getAttribute('min') !== null ? parseFloat(input.getAttribute('min')) : -Infinity;
      var next = Math.max(min, val + step);
      input.value = next;
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
  }

  /* ---------------- Auto-submit filters ---------------- */
  function initAutoSubmitFilters() {
    document.querySelectorAll('[data-bap-autosubmit]').forEach(function (el) {
      el.addEventListener('change', function () {
        var form = el.closest('form');
        if (!form) { return; }
        // Reset page when filters change.
        var paged = form.querySelector('input[name="paged"]');
        if (paged) { paged.value = '1'; }
        form.submit();
      });
    });
  }

  /* ---------------- Print button ---------------- */
  function initPrint() {
    document.addEventListener('click', function (e) {
      if (e.target.closest('[data-bap-print]')) {
        e.preventDefault();
        window.print();
      }
    });
  }

  /* ---------------- Copy to clipboard ---------------- */
  function initCopy() {
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-bap-copy]');
      if (!btn) { return; }
      e.preventDefault();
      var text = btn.getAttribute('data-bap-copy');
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () { toast(t('copied', 'کپی شد.'), 'success', 1800); });
      }
    });
  }

  /* ---------------- Dismiss alerts ---------------- */
  function initAlerts() {
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('.bap-alert-close');
      if (!btn) { return; }
      var alert = btn.closest('.bap-alert');
      if (alert) { alert.remove(); }
    });
  }

  /* ---------------- Product editor specifics ---------------- */
  var productEditor = {
    init: function () {
      var form = document.getElementById('bap-product-form');
      if (!form) { return; }

      // Product type switching panels.
      var typeSel = form.querySelector('#product_type');
      function syncType() {
        if (!typeSel) { return; }
        var type = typeSel.value;
        form.querySelectorAll('[data-bap-type-panel]').forEach(function (panel) {
          var types = panel.getAttribute('data-bap-type-panel').split(',');
          panel.hidden = types.indexOf(type) === -1;
        });
      }
      if (typeSel) { typeSel.addEventListener('change', syncType); syncType(); }

      // SKU uniqueness check on blur.
      var sku = form.querySelector('#sku');
      var skuNote = document.getElementById('bap-sku-note');
      var productId = form.querySelector('input[name="product_id"]') ? form.querySelector('input[name="product_id"]').value : '0';
      if (sku && skuNote) {
        sku.addEventListener('blur', function () {
          var val = sku.value.trim();
          if (!val) { skuNote.textContent = ''; return; }
          ajax('check_sku', { sku: val, product_id: productId }).then(function (data) {
            if (data && data.exists === false) {
              skuNote.textContent = 'این SKU قابل استفاده است.';
              skuNote.style.color = '#17915c';
            } else {
              skuNote.textContent = 'این SKU قبلاً برای محصول دیگری ثبت شده است: ' + ((data && data.name) || '');
              skuNote.style.color = '#c93a3a';
            }
          }).catch(function () {});
        });
      }

      // Sale price < regular price hint.
      var reg = form.querySelector('#regular_price');
      var sale = form.querySelector('#sale_price');
      var saleNote = document.getElementById('bap-sale-note');
      function checkSale() {
        if (!reg || !sale || !saleNote) { return; }
        var r = parseFloat(String(reg.value).replace(/[^\d.]/g, '')) || 0;
        var s = parseFloat(String(sale.value).replace(/[^\d.]/g, '')) || 0;
        if (s > 0 && r > 0 && s >= r) { saleNote.textContent = 'قیمت فروش ویژه باید کمتر از قیمت اصلی باشد.'; }
        else { saleNote.textContent = ''; }
      }
      if (reg && sale) { reg.addEventListener('input', checkSale); sale.addEventListener('input', checkSale); }

      // Submit requires at least a name.
      var nameInput = form.querySelector('#product_name');
      form.addEventListener('submit', function (e) {
        if (nameInput && !nameInput.value.trim()) {
          e.preventDefault();
          nameInput.classList.add('is-invalid');
          nameInput.focus();
          toast('نام محصول را وارد کنید.', 'error');
        }
      });
    }
  };

  /* ---------------- Variation editor (product page) ---------------- */
  var variationEditor = {
    init: function () {
      var wrap = document.getElementById('bap-variations');
      if (!wrap) { return; }
      var productId = wrap.getAttribute('data-product-id');

      // "Create variations from all attributes" — handled server-side via form, no JS needed.
      // Toggle enable status + delete via AJAX.
      wrap.addEventListener('click', function (e) {
        var del = e.target.closest('[data-bap-variation-delete]');
        if (del) {
          e.preventDefault();
          var vid = del.getAttribute('data-bap-variation-delete');
          confirmDialog({ title: 'حذف متغیر', message: 'این متغیر حذف می‌شود. آیا مطمئن هستید؟', danger: true, confirmText: 'حذف' })
            .then(function (ok) {
              if (!ok) { return; }
              setLoading(del, true);
              ajax('delete_variation', { variation_id: vid, product_id: productId }).then(function () {
                var row = del.closest('tr') || del.closest('.bap-collapse');
                if (row) { row.remove(); }
                toast('متغیر حذف شد.', 'success');
              }).catch(function (err) { setLoading(del, false); toast(err.message, 'error'); });
            });
        }
        var toggle = e.target.closest('[data-bap-variation-toggle]');
        if (toggle) {
          e.preventDefault();
          var vid2 = toggle.getAttribute('data-bap-variation-toggle');
          setLoading(toggle, true);
          ajax('toggle_variation', { variation_id: vid2, product_id: productId }).then(function (data) {
            setLoading(toggle, false);
            var row = toggle.closest('tr') || toggle.closest('.bap-collapse') || toggle.parentNode;
            if (row) {
              var badge = row.querySelector('.bap-var-status');
              if (badge) {
                badge.textContent = data.enabled ? 'فعال' : 'غیرفعال';
                badge.className = 'bap-badge bap-var-status tone-' + (data.enabled ? 'success' : 'neutral');
              }
              // Keep the status <select> in this row in sync so saving the form does not revert the change.
              var sel = row.querySelector('select[name^="var_status"]');
              if (sel) { sel.value = data.enabled ? 'publish' : 'private'; }
            }
            toast(data.enabled ? 'متغیر فعال شد.' : 'متغیر غیرفعال شد.', 'success');
          }).catch(function (err) { setLoading(toggle, false); toast(err.message, 'error'); });
        }
      });
    }
  };

  /* ---------------- Order page actions ---------------- */
  var orderPage = {
    init: function () {
      var wrap = document.getElementById('bap-order-page');
      if (!wrap) { return; }

      // Add product to order: live product search using AJAX.
      var search = document.getElementById('bap-order-product-search');
      var results = document.getElementById('bap-order-product-results');
      var chosen = document.getElementById('bap-order-chosen-product');
      var qtyInput = document.getElementById('bap-order-new-qty');
      var addBtn = document.getElementById('bap-order-add-product');
      if (search && results) {
        var timer = null;
        search.addEventListener('input', function () {
          var q = search.value.trim();
          clearTimeout(timer);
          if (q.length < 2) { results.innerHTML = ''; results.hidden = true; return; }
          timer = setTimeout(function () {
            ajax('search_products', { q: q, limit: 8 }).then(function (data) {
              var items = (data && data.items) || [];
              if (!items.length) { results.innerHTML = '<div class="bap-search-empty">محصولی یافت نشد.</div>'; results.hidden = false; return; }
              results.innerHTML = items.map(function (it) {
                return '<button type="button" class="bap-search-item" style="width:100%;background:none;border:0;text-align:right;cursor:pointer" data-pid="' + it.id + '" data-name="' + escapeHtml(it.title) + '">' +
                  (it.thumb ? '<img class="bap-search-item-thumb" src="' + it.thumb + '" alt="">' : '<span class="bap-search-item-thumb"></span>') +
                  '<span class="bap-search-item-meta"><span class="bap-search-item-title">' + escapeHtml(it.title) + '</span>' +
                  '<span class="bap-search-item-sub">' + escapeHtml(it.sub) + '</span></span></button>';
              }).join('');
              results.hidden = false;
            }).catch(function (err) { results.innerHTML = '<div class="bap-search-empty">' + escapeHtml(err.message) + '</div>'; results.hidden = false; });
          }, 300);
        });
        results.addEventListener('click', function (e) {
          var btn = e.target.closest('[data-pid]');
          if (!btn) { return; }
          chosen.value = btn.getAttribute('data-pid');
          search.value = btn.getAttribute('data-name');
          results.hidden = true;
          if (qtyInput && !qtyInput.value) { qtyInput.value = 1; }
          if (addBtn) { addBtn.disabled = false; }
        });
      }
      if (addBtn) {
        addBtn.addEventListener('click', function () {
          if (!chosen || !chosen.value) { toast('ابتدا محصول را جستجو و انتخاب کنید.', 'warning'); return; }
          var qty = parseFloat(qtyInput.value) || 1;
          setLoading(addBtn, true);
          ajax('add_order_item', { order_id: wrap.getAttribute('data-order-id'), product_id: chosen.value, qty: qty }).then(function () {
            window.location.reload();
          }).catch(function (err) { setLoading(addBtn, false); toast(err.message, 'error', 6000); });
        });
      }

      // Remove item.
      wrap.addEventListener('click', function (e) {
        var rm = e.target.closest('[data-bap-remove-item]');
        if (rm) {
          e.preventDefault();
          var itemId = rm.getAttribute('data-bap-remove-item');
          var itemName = rm.getAttribute('data-item-name') || '';
          confirmDialog({ title: 'حذف محصول از سفارش', message: 'آیا «' + itemName + '» از این سفارش حذف شود؟', danger: true, confirmText: 'حذف' })
            .then(function (ok) {
              if (!ok) { return; }
              setLoading(rm, true);
              ajax('remove_order_item', { order_id: wrap.getAttribute('data-order-id'), item_id: itemId }).then(function () {
                window.location.reload();
              }).catch(function (err) { setLoading(rm, false); toast(err.message, 'error', 6000); });
            });
        }
      });
    }
  };

  /* ---------------- Inventory quick adjust ---------------- */
  var inventoryPage = {
    init: function () {
      var wrap = document.getElementById('bap-inventory-page');
      if (!wrap) { return; }

      // Open adjust modal.
      wrap.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-bap-stock-adjust]');
        if (btn) {
          e.preventDefault();
          var pid = btn.getAttribute('data-bap-stock-adjust');
          var name = btn.getAttribute('data-name');
          var qty = btn.getAttribute('data-qty');
          var itemId = btn.getAttribute('data-item-id') || pid;
          var isVar = btn.getAttribute('data-is-var') === '1';
          openStockModal({ productId: pid, variationId: isVar ? pid : 0, name: name, current: qty, itemId: itemId });
        }
      });
    }
  };

  function openStockModal(opts) {
    var backdrop = document.createElement('div');
    backdrop.className = 'bap-modal-backdrop';
    backdrop.innerHTML =
      '<div class="bap-modal" role="dialog" aria-modal="true">' +
      '<div class="bap-modal-head"><div class="bap-modal-title">تنظیم موجودی</div><button type="button" class="bap-icon-btn" data-close aria-label="بستن">✕</button></div>' +
      '<div class="bap-modal-body">' +
      '<p style="font-size:13px;margin-bottom:12px">محصول: <strong class="bap-stock-name"></strong> <span class="bap-badge tone-neutral bap-stock-current" style="margin-right:6px"></span></p>' +
      '<div class="bap-form-grid">' +
      '<div class="bap-field span-6"><label class="bap-label">عملیات</label><select class="bap-select" id="bap-stock-op"><option value="set">تنظیم به عدد</option><option value="increase">افزایش (+)</option><option value="decrease">کاهش (−)</option></select></div>' +
      '<div class="bap-field span-6"><label class="bap-label">مقدار</label><input type="number" class="bap-input" id="bap-stock-qty" step="any" min="0" placeholder="مثلاً 10"></div>' +
      '<div class="bap-field"><label class="bap-label">دلیل تغییر <span class="req">*</span></label><input type="text" class="bap-input" id="bap-stock-reason" placeholder="مثلاً: شمارش انبار، خرید جدید، مرجوعی…"></div>' +
      '<div class="bap-field" style="margin-top:6px"><label class="bap-check"><input type="checkbox" id="bap-stock-notify" checked> ثبت در گزارش تغییرات موجودی</label></div>' +
      '</div></div>' +
      '<div class="bap-modal-foot"><button type="button" class="bap-btn bap-btn-outline" data-close>انصراف</button><button type="button" class="bap-btn bap-btn-primary" id="bap-stock-save">ثبت تغییر موجودی</button></div>' +
      '</div>';
    document.body.appendChild(backdrop);
    backdrop.querySelector('.bap-stock-name').textContent = opts.name || '';
    backdrop.querySelector('.bap-stock-current').textContent = 'موجودی فعلی: ' + (opts.current === '' || opts.current === null || typeof opts.current === 'undefined' ? 'مدیریت نمی‌شود' : opts.current);

    function close() { backdrop.remove(); }
    backdrop.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', close); });
    backdrop.addEventListener('mousedown', function (e) { if (e.target === backdrop) { close(); } });

    var save = backdrop.querySelector('#bap-stock-save');
    save.addEventListener('click', function () {
      var op = backdrop.querySelector('#bap-stock-op').value;
      var qty = backdrop.querySelector('#bap-stock-qty').value;
      var reason = backdrop.querySelector('#bap-stock-reason').value.trim();
      if (qty === '' || isNaN(parseFloat(qty))) { toast('مقدار موجودی را وارد کنید.', 'warning'); return; }
      if (!reason) { toast('دلیل تغییر موجودی را وارد کنید.', 'warning'); backdrop.querySelector('#bap-stock-reason').focus(); return; }
      setLoading(save, true);
      ajax('update_stock', {
        product_id: opts.productId,
        variation_id: opts.variationId || 0,
        operation: op,
        qty: qty,
        reason: reason
      }).then(function (data) {
        close();
        toast('موجودی به‌روزرسانی شد. موجودی جدید: ' + (data && data.new_qty !== null ? data.new_qty : '—'), 'success');
        setTimeout(function () { window.location.reload(); }, 500);
      }).catch(function (err) { setLoading(save, false); toast(err.message, 'error', 6000); });
    });
  }

  /* ---------------- Customers page ---------------- */
  var customersPage = {
    init: function () {
      var wrap = document.getElementById('bap-customers-page');
      if (!wrap) { return; }
      // (New customer form is a normal POST form to admin-post.php; nothing JS-specific.)
    }
  };

  /* ---------------- Coupon editor ---------------- */
  var couponPage = {
    init: function () {
      var form = document.getElementById('bap-coupon-form');
      if (!form) { return; }
      var typeSel = form.querySelector('#discount_type');
      function sync() {
        if (!typeSel) { return; }
        var isPercent = typeSel.value === 'percent';
        var hint = form.querySelector('#bap-amount-hint');
        if (hint) { hint.textContent = isPercent ? 'مقدار درصد از ۱۰۰' : 'مبلغ به واحد پول فروشگاه'; }
        var maxInput = form.querySelector('#maximum_amount');
        if (maxInput) { maxInput.closest('.bap-field').style.opacity = isPercent ? '1' : '.55'; }
      }
      if (typeSel) { typeSel.addEventListener('change', sync); sync(); }

      // Usage limit zero disables.
      var zeroToggles = form.querySelectorAll('[data-bap-zero-unlimited]');
      zeroToggles.forEach(function (inp) {
        inp.addEventListener('change', function () {
          if (inp.value === '' || parseInt(inp.value, 10) === 0) { inp.value = ''; }
        });
      });
    }
  };

  /* ---------------- Product list (trash/restore via JS) ---------------- */
  var productsPage = {
    init: function () {
      if (!document.getElementById('bap-products-page')) { return; }
      // handled by standard links/forms; nothing else needed.
    }
  };

  /* ---------------- Notifications full page ---------------- */
  var notificationsPage = {
    init: function () {
      var wrap = document.getElementById('bap-notifications-page');
      if (!wrap) { return; }
      wrap.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-bap-mark-read]');
        if (!btn) { return; }
        e.preventDefault();
        var id = btn.getAttribute('data-bap-mark-read');
        ajax('read_notifications', { ids: id }).then(function () {
          var item = btn.closest('.bap-notif-item');
          if (item) { item.classList.remove('is-unread'); }
          btn.remove();
        }).catch(function (err) { toast(err.message, 'error'); });
      });
    }
  };

  /* ---------------- Settings page ---------------- */
  var settingsPage = {
    init: function () {
      var form = document.getElementById('bap-settings-form');
      if (!form) { return; }
      var fontSel = form.querySelector('#font_source');
      function syncFont() {
        if (!fontSel) { return; }
        var wrap = form.querySelector('#bap-font-url-wrap');
        if (wrap) { wrap.hidden = fontSel.value !== 'url'; }
      }
      if (fontSel) { fontSel.addEventListener('change', syncFont); syncFont(); }
    }
  };

  /* ---------------- Content/media pages ---------------- */
  var mediaPage = {
    init: function () {
      var zone = document.getElementById('bap-upload-zone');
      var input = document.getElementById('bap-upload-input');
      if (!zone || !input) { return; }
      zone.addEventListener('click', function () { input.click(); });
      zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('is-dragover'); });
      zone.addEventListener('dragleave', function () { zone.classList.remove('is-dragover'); });
      zone.addEventListener('drop', function (e) {
        e.preventDefault();
        zone.classList.remove('is-dragover');
        if (e.dataTransfer.files.length) {
          input.files = e.dataTransfer.files;
          input.dispatchEvent(new Event('change', { bubbles: true }));
        }
      });
      input.addEventListener('change', function () {
        if (input.files.length) {
          var form = document.getElementById('bap-upload-form');
          if (form) {
            zone.querySelector('.bap-upload-text').textContent = 'در حال بارگذاری ' + input.files.length + ' فایل…';
            form.submit();
          }
        }
      });
    }
  };

  /* ---------------- Boot ---------------- */
  $(function () {
    initSidebar();
    initDropdowns();
    initNotifications();
    initDesktopNotifications();
    initGlobalSearch();
    initQuickPrices();
    initQuickSkuAndStock();
    initBulkSelect();
    initConfirms();
    initAjaxForms();
    initCollapse();
    initTabs();
    initMediaPickers();
    initTagInputs();
    initSteppers();
    initAutoSubmitFilters();
    initPrint();
    initCopy();
    initAlerts();
    productEditor.init();
    variationEditor.init();
    orderPage.init();
    inventoryPage.init();
    customersPage.init();
    couponPage.init();
    productsPage.init();
    notificationsPage.init();
    settingsPage.init();
    mediaPage.init();
    if (window.BAPCharts) { window.BAPCharts.renderAll(); }
    // reveal body now that JS is ready (prevents FOUC for interactive widgets)
    document.body.classList.add('bap-ready');
  });

  // Expose for inline scripts / modules.
  window.BAPUI = {
    toast: toast,
    confirm: confirmDialog,
    ajax: ajax,
    openMediaModal: openMediaModal,
    openStockModal: openStockModal,
    setLoading: setLoading
  };
})(window.jQuery);
