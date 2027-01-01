/* BUNYAN analytics charts (Chart.js, local). Data comes from a JSON block
   rendered by PHP from real records; currencies are never merged.
   Clicking a bar/slice/point shows its details in a panel under the chart. */
(function () {
  'use strict';
  var el = document.getElementById('analytics-data');
  if (!el || typeof Chart === 'undefined') return;
  var data;
  try { data = JSON.parse(el.textContent || '{}'); } catch (e) { return; }

  var PRIMARY = '#183D32';
  var GOLD = '#C99B52';
  var PALETTE = ['#183D32', '#C99B52', '#2E6B57', '#9A7434', '#5B8A7A', '#D9B87C', '#3E4A45', '#B7C4BC'];
  var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  Chart.defaults.font.family = "'IBM Plex Sans Arabic', sans-serif";
  Chart.defaults.color = '#4C554F';
  Chart.defaults.borderColor = 'rgba(24,61,50,.08)';
  Chart.defaults.plugins.legend.labels.usePointStyle = true;
  Chart.defaults.plugins.legend.labels.boxWidth = 8;
  Chart.defaults.elements.bar.borderRadius = 6;
  Chart.defaults.elements.bar.maxBarThickness = 54;
  Chart.defaults.elements.point.radius = 3;
  Chart.defaults.elements.point.hoverRadius = 5;
  Chart.defaults.animation = reduced ? false : { duration: 350, easing: 'easeOutQuart' };

  function money(v) {
    return Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 2 });
  }
  var tooltipMoney = {
    callbacks: {
      label: function (ctx) {
        return ' ' + ctx.dataset.label + ': ' + money(ctx.parsed.y !== undefined && ctx.parsed.y !== null ? ctx.parsed.y : ctx.parsed.x);
      }
    }
  };

  // Detail panel created under each chart (or reuses a server-rendered
  // [data-chart-detail] element inside the same panel when present).
  function detailPanel(canvas) {
    var panel = canvas.closest ? canvas.closest('.panel') : null;
    var host = panel || canvas.parentNode;
    var box = host.querySelector('[data-chart-detail]');
    if (!box) {
      box = document.createElement('div');
      box.className = 'chart-detail alert alert-light border mt-3 mb-0';
      box.setAttribute('data-chart-detail', '');
      box.setAttribute('aria-live', 'polite');
      host.appendChild(box);
    }
    if (!box.textContent.trim()) {
      box.textContent = 'انقر على أي عمود أو شريحة أو نقطة في الرسم لعرض تفاصيلها هنا.';
    }
    return box;
  }

  function showDetail(box, rows) {
    box.textContent = '';
    var list = document.createElement('dl');
    list.className = 'row mb-0';
    rows.forEach(function (row) {
      var dt = document.createElement('dt');
      dt.className = 'col-sm-4';
      dt.textContent = row[0];
      var dd = document.createElement('dd');
      dd.className = 'col-sm-8 mb-1 num';
      dd.textContent = row[1];
      list.appendChild(dt);
      list.appendChild(dd);
    });
    box.appendChild(list);
  }

  // options.detail: {title, unit(ctx)->string, currency(ctx)->string|null,
  // percent: 'dataset'|'index'|'value'|null}
  function makeChart(canvas, config, detail) {
    var box = detailPanel(canvas);
    config.options = config.options || {};
    config.options.onHover = function (event, elements) {
      if (event.native && event.native.target) {
        event.native.target.style.cursor = elements.length ? 'pointer' : '';
      }
    };
    config.options.onClick = function (event, elements, chart) {
      if (!elements.length) return;
      var hit = elements[0];
      var dataset = chart.data.datasets[hit.datasetIndex];
      var label = chart.data.labels[hit.index];
      var raw = dataset.data[hit.index];
      var value = Number(raw && typeof raw === 'object' ? (raw.y !== undefined ? raw.y : raw.x) : raw) || 0;
      var rows = [['العنصر', String(label)]];
      if (dataset.label && chart.data.datasets.length > 1) rows.push(['السلسلة', dataset.label]);
      var currency = detail && detail.currency ? detail.currency(label, dataset) : null;
      var unit = detail && detail.unit ? detail.unit(label, dataset) : '';
      rows.push(['القيمة', money(value) + (currency ? ' ' + currency : unit ? ' ' + unit : '')]);
      if (currency) rows.push(['العملة', currency]);
      var percent = null;
      if (detail && detail.percent === 'dataset') {
        var total = dataset.data.reduce(function (sum, v) { return sum + (Number(v) || 0); }, 0);
        percent = total > 0 ? value / total * 100 : null;
      } else if (detail && detail.percent === 'index') {
        var indexTotal = chart.data.datasets.reduce(function (sum, ds) {
          return sum + (Number(ds.data[hit.index]) || 0);
        }, 0);
        percent = indexTotal > 0 ? value / indexTotal * 100 : null;
      } else if (detail && detail.percent === 'value') {
        percent = value;
      }
      if (percent !== null && isFinite(percent)) {
        rows.push(['النسبة', percent.toLocaleString('en-US', { maximumFractionDigits: 2 }) + '%']);
      }
      showDetail(box, rows);
      if (chart.setActiveElements) {
        chart.setActiveElements([{ datasetIndex: hit.datasetIndex, index: hit.index }]);
        chart.update();
      }
    };
    return new Chart(canvas, config);
  }

  function currencyInParens(text) {
    var match = /\(([A-Z]{3})\)/.exec(String(text || ''));
    return match ? match[1] : null;
  }

  var budget = document.getElementById('chart-budget');
  if (budget && data.budget_vs_actual) {
    var currencies = Object.keys(data.budget_vs_actual);
    makeChart(budget, {
      type: 'bar',
      data: {
        labels: currencies,
        datasets: [
          { label: 'الميزانية المخططة', backgroundColor: PRIMARY, data: currencies.map(function (c) { return data.budget_vs_actual[c].planned || 0; }) },
          { label: 'المصروفات الفعلية', backgroundColor: GOLD, data: currencies.map(function (c) { return data.budget_vs_actual[c].actual || 0; }) }
        ]
      },
      options: { responsive: true, maintainAspectRatio: false, plugins: { tooltip: tooltipMoney }, scales: { y: { beginAtZero: true, ticks: { callback: money } } } }
    }, { percent: 'index', currency: function (label) { return /^[A-Z]{3}$/.test(label) ? label : null; } });
  }

  var stages = document.getElementById('chart-stages');
  if (stages && data.stage_costs) {
    var stageKeys = Object.keys(data.stage_costs);
    makeChart(stages, {
      type: 'doughnut',
      data: {
        labels: stageKeys.map(function (k) { var p = k.split('|'); return p[1] + ' (' + p[0] + ')'; }),
        datasets: [{ label: 'التكلفة الفعلية', backgroundColor: PALETTE, data: stageKeys.map(function (k) { return data.stage_costs[k]; }) }]
      },
      options: { responsive: true, maintainAspectRatio: false, plugins: { tooltip: { callbacks: { label: function (ctx) { return ' ' + ctx.label + ': ' + money(ctx.parsed); } } }, legend: { position: 'bottom' } } }
    }, { percent: 'dataset', currency: function (label) { return currencyInParens(label); } });
  }

  var monthly = document.getElementById('chart-monthly');
  if (monthly && data.monthly_spending) {
    var monthSet = {};
    Object.keys(data.monthly_spending).forEach(function (c) {
      Object.keys(data.monthly_spending[c]).forEach(function (m) { monthSet[m] = true; });
    });
    var months = Object.keys(monthSet).sort();
    var series = Object.keys(data.monthly_spending).map(function (currency, i) {
      return {
        label: 'الإنفاق (' + currency + ')',
        borderColor: PALETTE[i % PALETTE.length],
        backgroundColor: PALETTE[i % PALETTE.length],
        tension: 0.25,
        fill: false,
        data: months.map(function (m) { return data.monthly_spending[currency][m] || 0; })
      };
    });
    makeChart(monthly, {
      type: 'line',
      data: { labels: months, datasets: series },
      options: { responsive: true, maintainAspectRatio: false, plugins: { tooltip: tooltipMoney }, scales: { y: { beginAtZero: true, ticks: { callback: money } } } }
    }, { percent: 'index', currency: function (label, dataset) { return currencyInParens(dataset.label); } });
  }

  var materials = document.getElementById('chart-materials');
  if (materials && data.top_materials && data.top_materials.length) {
    makeChart(materials, {
      type: 'bar',
      data: {
        labels: data.top_materials.map(function (m) { return m.label; }),
        datasets: [{ label: 'إجمالي الشراء المحول', backgroundColor: PRIMARY, data: data.top_materials.map(function (m) { return m.total; }) }]
      },
      options: {
        indexAxis: 'y', responsive: true, maintainAspectRatio: false,
        plugins: { tooltip: { callbacks: { label: function (ctx) { return ' ' + money(ctx.parsed.x); } } }, legend: { display: false } },
        scales: { x: { beginAtZero: true, ticks: { callback: money } } }
      }
    }, { percent: 'dataset', currency: function (label) { return currencyInParens(label); } });
  }

  var progress = document.getElementById('chart-progress');
  if (progress && data.progress) {
    var names = Object.keys(data.progress);
    makeChart(progress, {
      type: 'bar',
      data: { labels: names, datasets: [{ label: 'نسبة الإنجاز %', backgroundColor: GOLD, data: names.map(function (n) { return data.progress[n]; }) }] },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { tooltip: { callbacks: { label: function (ctx) { return ' ' + ctx.parsed.y + '%'; } } }, legend: { display: false } },
        scales: { y: { min: 0, max: 100, ticks: { callback: function (v) { return v + '%'; } } } }
      }
    }, { percent: 'value', unit: function () { return '%'; } });
  }

  var status = document.getElementById('chart-status');
  if (status && data.by_status) {
    var labels = Object.keys(data.by_status);
    makeChart(status, {
      type: 'pie',
      data: { labels: labels, datasets: [{ label: 'عدد المشاريع', backgroundColor: PALETTE, data: labels.map(function (l) { return data.by_status[l]; }) }] },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    }, { percent: 'dataset', unit: function () { return 'مشروع'; } });
  }
})();
