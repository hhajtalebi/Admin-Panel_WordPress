/**
 * BAPCharts — tiny dependency-free Canvas chart library (RTL aware) for Bagheri Admin Panel.
 * Supports: line, area, bar (vertical/horizontal), donut, sparkline.
 * Colors follow the panel palette. No external requests, no third-party code.
 */
(function (window, document) {
  'use strict';

  var PALETTE = ['#172D49', '#F28C28', '#2a6fb8', '#17915c', '#b46a08', '#8b5cf6', '#c93a3a', '#5b6b7f'];

  function isRtl() {
    return document.documentElement.dir === 'rtl' || document.body.classList.contains('rtl');
  }

  function formatNumber(n) {
    try {
      return new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 0 }).format(n);
    } catch (e) {
      return String(Math.round(n));
    }
  }

  function compactNumber(n) {
    var abs = Math.abs(n);
    if (abs >= 1e9) { return formatNumber(n / 1e9) + ' میلیارد'; }
    if (abs >= 1e6) { return formatNumber(n / 1e6) + ' م'; }
    if (abs >= 1e3) { return formatNumber(n / 1e3) + ' ه'; }
    return formatNumber(n);
  }

  function setupCanvas(canvas) {
    var ratio = window.devicePixelRatio || 1;
    var rect = canvas.getBoundingClientRect();
    var w = Math.max(rect.width, 100);
    var h = Math.max(rect.height, 100);
    canvas.width = Math.round(w * ratio);
    canvas.height = Math.round(h * ratio);
    var ctx = canvas.getContext('2d');
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.font = '12px Vazirmatn, Tahoma, sans-serif';
    ctx.textBaseline = 'middle';
    return { ctx: ctx, w: w, h: h };
  }

  function niceMax(max) {
    if (max <= 0) { return 10; }
    var pow = Math.pow(10, Math.floor(Math.log10(max)));
    var n = max / pow;
    var step = n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10;
    return step * pow;
  }

  function drawGrid(ctx, plot, max, steps) {
    ctx.strokeStyle = '#E5E9EF';
    ctx.fillStyle = '#8b98a9';
    ctx.lineWidth = 1;
    ctx.textAlign = isRtl() ? 'right' : 'left';
    var xText = isRtl() ? plot.x + plot.w + 6 : plot.x - 6;
    for (var i = 0; i <= steps; i++) {
      var val = max * i / steps;
      var y = plot.y + plot.h - (plot.h * i / steps);
      ctx.beginPath();
      ctx.moveTo(plot.x, y);
      ctx.lineTo(plot.x + plot.w, y);
      ctx.stroke();
      ctx.fillText(compactNumber(val), xText, y);
    }
  }

  function drawXLabels(ctx, plot, labels) {
    ctx.fillStyle = '#8b98a9';
    ctx.textAlign = 'center';
    var n = labels.length;
    if (!n) return;
    var maxLabels = Math.max(2, Math.floor(plot.w / 68));
    var every = Math.ceil(n / maxLabels);
    for (var i = 0; i < n; i += every) {
      var x = plot.x + (n === 1 ? plot.w / 2 : (plot.w * i / (n - 1)));
      ctx.fillText(String(labels[i]), x, plot.y + plot.h + 16);
    }
  }

  function pointOnLine(plot, i, n, val, max) {
    var x = plot.x + (n === 1 ? plot.w / 2 : (plot.w * i / (n - 1)));
    var y = plot.y + plot.h - (max > 0 ? (plot.h * val / max) : 0);
    return [x, y];
  }

  function drawLine(canvas, config, fill) {
    var s = setupCanvas(canvas);
    var ctx = s.ctx, w = s.w, h = s.h;
    ctx.clearRect(0, 0, w, h);
    var datasets = config.datasets || [];
    var labels = config.labels || [];
    var allVals = [];
    datasets.forEach(function (d) { (d.data || []).forEach(function (v) { allVals.push(Number(v) || 0); }); });
    var max = niceMax(Math.max.apply(null, allVals.concat([1])));
    var plot = { x: 56, y: 12, w: w - 70, h: h - 44 };
    drawGrid(ctx, plot, max, 4);

    datasets.forEach(function (ds, di) {
      var color = ds.color || PALETTE[di % PALETTE.length];
      var data = ds.data || [];
      var n = data.length;
      if (!n) return;
      var pts = data.map(function (v, i) { return pointOnLine(plot, i, n, Number(v) || 0, max); });

      if (fill && n > 1) {
        var grad = ctx.createLinearGradient(0, plot.y, 0, plot.y + plot.h);
        grad.addColorStop(0, hexToRgba(color, 0.22));
        grad.addColorStop(1, hexToRgba(color, 0.02));
        ctx.beginPath();
        ctx.moveTo(pts[0][0], plot.y + plot.h);
        pts.forEach(function (p) { ctx.lineTo(p[0], p[1]); });
        ctx.lineTo(pts[n - 1][0], plot.y + plot.h);
        ctx.closePath();
        ctx.fillStyle = grad;
        ctx.fill();
      }

      ctx.beginPath();
      ctx.strokeStyle = color;
      ctx.lineWidth = 2.4;
      ctx.lineJoin = 'round';
      pts.forEach(function (p, i) { if (i === 0) ctx.moveTo(p[0], p[1]); else ctx.lineTo(p[0], p[1]); });
      ctx.stroke();

      if (n <= 40) {
        pts.forEach(function (p) {
          ctx.beginPath();
          ctx.arc(p[0], p[1], 3.2, 0, Math.PI * 2);
          ctx.fillStyle = '#fff';
          ctx.fill();
          ctx.strokeStyle = color;
          ctx.lineWidth = 2;
          ctx.stroke();
        });
      }
    });
    drawXLabels(ctx, plot, labels);
  }

  function drawBars(canvas, config) {
    var s = setupCanvas(canvas);
    var ctx = s.ctx, w = s.w, h = s.h;
    ctx.clearRect(0, 0, w, h);
    var data = config.data || [];
    var labels = config.labels || [];
    var allVals = data.map(function (v) { return Number(v) || 0; });
    var max = niceMax(Math.max.apply(null, allVals.concat([1])));
    var plot = { x: 56, y: 12, w: w - 70, h: h - 44 };
    drawGrid(ctx, plot, max, 4);
    var n = data.length;
    if (!n) return;
    var slot = plot.w / n;
    var bw = Math.max(6, Math.min(44, slot * 0.58));
    for (var i = 0; i < n; i++) {
      var val = Number(data[i]) || 0;
      var bh = max > 0 ? plot.h * val / max : 0;
      var cx = plot.x + slot * i + slot / 2;
      var y = plot.y + plot.h - bh;
      var grad = ctx.createLinearGradient(0, y, 0, plot.y + plot.h);
      grad.addColorStop(0, config.color || '#F28C28');
      grad.addColorStop(1, hexToRgba(config.color || '#F28C28', 0.55));
      ctx.fillStyle = grad;
      roundRect(ctx, cx - bw / 2, y, bw, bh, 5);
      ctx.fill();
    }
    ctx.fillStyle = '#8b98a9';
    ctx.textAlign = 'center';
    var every = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(plot.w / 64))));
    for (var j = 0; j < n; j += every) {
      var x = plot.x + slot * j + slot / 2;
      ctx.fillText(String(labels[j] || ''), x, plot.y + plot.h + 16);
    }
  }

  function drawDonut(canvas, config) {
    var s = setupCanvas(canvas);
    var ctx = s.ctx, w = s.w, h = s.h;
    ctx.clearRect(0, 0, w, h);
    var items = config.items || [];
    var total = items.reduce(function (acc, it) { return acc + (Number(it.value) || 0); }, 0);
    var cx = w / 2, cy = h / 2;
    var radius = Math.min(w, h) / 2 - 12;
    var inner = radius * 0.62;
    if (total <= 0) {
      ctx.beginPath();
      ctx.arc(cx, cy, (radius + inner) / 2, 0, Math.PI * 2);
      ctx.strokeStyle = '#E5E9EF';
      ctx.lineWidth = radius - inner;
      ctx.stroke();
      ctx.fillStyle = '#8b98a9';
      ctx.textAlign = 'center';
      ctx.fillText('داده‌ای نیست', cx, cy);
      return;
    }
    var start = -Math.PI / 2;
    items.forEach(function (it, i) {
      var val = Number(it.value) || 0;
      if (val <= 0) return;
      var angle = (val / total) * Math.PI * 2;
      ctx.beginPath();
      ctx.arc(cx, cy, (radius + inner) / 2, start, start + angle);
      ctx.strokeStyle = it.color || PALETTE[i % PALETTE.length];
      ctx.lineWidth = radius - inner;
      ctx.stroke();
      start += angle;
    });
    ctx.fillStyle = '#172D49';
    ctx.textAlign = 'center';
    ctx.font = '700 16px Vazirmatn, Tahoma, sans-serif';
    ctx.fillText(formatNumber(total), cx, cy - 4);
    ctx.font = '12px Vazirmatn, Tahoma, sans-serif';
    ctx.fillStyle = '#8b98a9';
    ctx.fillText('مجموع', cx, cy + 14);
  }

  function drawHBar(canvas, config) {
    var s = setupCanvas(canvas);
    var ctx = s.ctx, w = s.w, h = s.h;
    ctx.clearRect(0, 0, w, h);
    var items = config.items || [];
    var max = Math.max.apply(null, items.map(function (it) { return Number(it.value) || 0; }).concat([1]));
    var labelW = Math.min(160, w * 0.42);
    var rowH = items.length ? Math.min(38, (h - 8) / items.length) : 30;
    items.forEach(function (it, i) {
      var y = 10 + i * rowH;
      var val = Number(it.value) || 0;
      var barMax = w - labelW - 76;
      var bw = max > 0 ? barMax * val / max : 0;
      ctx.fillStyle = '#263445';
      ctx.textAlign = 'right';
      ctx.save();
      ctx.beginPath();
      ctx.rect(0, y, labelW - 8, rowH);
      ctx.clip();
      ctx.fillText(String(it.label || '').slice(0, 26), labelW - 8, y + rowH / 2);
      ctx.restore();
      ctx.fillStyle = '#eef1f5';
      roundRect(ctx, labelW, y + rowH / 2 - 5, barMax, 10, 5);
      ctx.fill();
      ctx.fillStyle = it.color || '#F28C28';
      roundRect(ctx, labelW, y + rowH / 2 - 5, Math.max(2, bw), 10, 5);
      ctx.fill();
      ctx.fillStyle = '#5b6b7f';
      ctx.textAlign = 'left';
      ctx.fillText(compactNumber(val), w - 4, y + rowH / 2);
    });
  }

  function roundRect(ctx, x, y, w, h, r) {
    if (h < 0) { y += h; h = -h; }
    r = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.lineTo(x + w - r, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + r);
    ctx.lineTo(x + w, y + h - r);
    ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
    ctx.lineTo(x + r, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - r);
    ctx.lineTo(x, y + r);
    ctx.quadraticCurveTo(x, y, x + r, y);
    ctx.closePath();
  }

  function hexToRgba(hex, alpha) {
    hex = (hex || '#000').replace('#', '');
    if (hex.length === 3) { hex = hex.split('').map(function (c) { return c + c; }).join(''); }
    var r = parseInt(hex.substring(0, 2), 16), g = parseInt(hex.substring(2, 4), 16), b = parseInt(hex.substring(4, 6), 16);
    return 'rgba(' + r + ',' + g + ',' + b + ',' + alpha + ')';
  }

  var registry = [];

  function render(canvas) {
    var type = canvas.getAttribute('data-chart');
    var raw = canvas.getAttribute('data-series');
    if (!raw) return;
    var config;
    try { config = JSON.parse(raw); } catch (e) { return; }
    if (type === 'line') drawLine(canvas, config, false);
    else if (type === 'area') drawLine(canvas, config, true);
    else if (type === 'bar') drawBars(canvas, config);
    else if (type === 'donut') drawDonut(canvas, config);
    else if (type === 'hbar') drawHBar(canvas, config);
  }

  function renderAll(root) {
    (root || document).querySelectorAll('canvas[data-chart]').forEach(function (c) {
      render(c);
      if (registry.indexOf(c) === -1) registry.push(c);
    });
  }

  var resizeTimer = null;
  window.addEventListener('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () {
      registry.forEach(function (c) { if (document.body.contains(c)) render(c); });
    }, 160);
  });

  window.BAPCharts = {
    renderAll: renderAll,
    render: render,
    colors: PALETTE,
    formatNumber: formatNumber,
    compactNumber: compactNumber
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { renderAll(); });
  } else {
    renderAll();
  }
})(window, document);
