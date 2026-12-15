(function () {
  'use strict';

  // Mobile sidebar drawer toggle
  var menuBtn = document.getElementById('menuBtn');
  var sidebar = document.getElementById('sidebar');
  if (menuBtn && sidebar) {
    menuBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      sidebar.classList.toggle('open');
    });
    document.addEventListener('click', function (e) {
      if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && e.target !== menuBtn) {
        sidebar.classList.remove('open');
      }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') sidebar.classList.remove('open');
    });
  }

  // Table filtering + pagination (Operator, Owner, Driver desktop tables)
  var table = document.getElementById('billTable');
  if (!table) return;

  var PER_PAGE = parseInt(table.getAttribute('data-per-page') || '5', 10) || 5;
  var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr'));
  var search = document.getElementById('billSearch');
  var globalSearch = document.querySelector('[data-sync-search]');
  var dateSel = document.getElementById('dateFilter');
  var opSel = document.getElementById('opFilter');
  var statusSel = document.getElementById('statusFilter');
  var pager = document.getElementById('pager');
  var count = document.getElementById('billCount');
  var empty = document.getElementById('billEmpty');
  var page = 1;

  function matches(row) {
    var q = search ? (search.value || '').trim().toLowerCase() : '';
    if (q && row.textContent.toLowerCase().indexOf(q) === -1) return false;

    if (dateSel && dateSel.value) {
      var val = dateSel.value;
      var rowDate = row.dataset.date || '';
      if (val.indexOf('|') !== -1) {
        var bounds = val.split('|');
        if (rowDate < bounds[0] || rowDate > bounds[1]) return false;
      } else if (rowDate !== val) {
        return false;
      }
    }

    if (opSel && opSel.value && (row.dataset.type || '') !== opSel.value) return false;
    if (statusSel && statusSel.value && (row.dataset.status || '') !== statusSel.value) return false;
    return true;
  }

  function button(label, opts) {
    var b = document.createElement('button');
    b.type = 'button';
    b.textContent = label;
    if (opts.on) b.className = 'on';
    if (opts.disabled) b.disabled = true;
    b.addEventListener('click', opts.click);
    return b;
  }

  function render() {
    var hits = rows.filter(matches);
    var pages = Math.max(1, Math.ceil(hits.length / PER_PAGE));
    if (page > pages) page = pages;
    var start = (page - 1) * PER_PAGE;

    rows.forEach(function (r) { r.hidden = true; });
    hits.slice(start, start + PER_PAGE).forEach(function (r) { r.hidden = false; });

    if (empty) empty.hidden = hits.length > 0;
    if (count) {
      count.textContent = hits.length
        ? 'Showing ' + (start + 1) + '–' + Math.min(start + PER_PAGE, hits.length) + ' of ' + hits.length + ' records'
        : 'Showing 0 records';
    }

    if (pager) {
      pager.innerHTML = '';
      pager.appendChild(button('Previous', { disabled: page === 1, click: function () { page--; render(); } }));
      for (var i = 1; i <= pages; i++) {
        (function (n) {
          pager.appendChild(button(String(n), { on: n === page, click: function () { page = n; render(); } }));
        })(i);
      }
      pager.appendChild(button('Next', { disabled: page === pages, click: function () { page++; render(); } }));
    }
  }

  [search, dateSel, opSel, statusSel].forEach(function (el) {
    if (!el) return;
    el.addEventListener(el.tagName === 'INPUT' ? 'input' : 'change', function () {
      page = 1;
      render();
    });
  });

  if (globalSearch && search) {
    globalSearch.addEventListener('input', function () {
      search.value = globalSearch.value;
      page = 1;
      render();
    });
  }

  render();
})();
