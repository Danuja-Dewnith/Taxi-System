(function () {
  'use strict';
  var PER_PAGE = 5;

  // Mobile sidebar
  var menuBtn = document.getElementById('menuBtn');
  var sidebar = document.getElementById('sidebar');
  if (menuBtn && sidebar) {
    menuBtn.addEventListener('click', function () { sidebar.classList.toggle('open'); });
  }

  // Table filtering + pagination
  var table = document.getElementById('billTable');
  if (!table) return;

  var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr'));
  var search = document.getElementById('billSearch');
  var dateSel = document.getElementById('dateFilter');
  var opSel = document.getElementById('opFilter');
  var statusSel = document.getElementById('statusFilter');
  var pager = document.getElementById('pager');
  var count = document.getElementById('billCount');
  var empty = document.getElementById('billEmpty');
  var page = 1;

  function matches(row) {
    var q = (search.value || '').trim().toLowerCase();
    if (q && row.textContent.toLowerCase().indexOf(q) === -1) return false;
    if (dateSel.value && row.dataset.date !== dateSel.value) return false;
    if (opSel.value && row.dataset.type !== opSel.value) return false;
    if (statusSel.value && row.dataset.status !== statusSel.value) return false;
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

    empty.hidden = hits.length > 0;
    count.textContent = hits.length
      ? 'Showing ' + (start + 1) + '–' + Math.min(start + PER_PAGE, hits.length) + ' of ' + hits.length + ' records'
      : 'Showing 0 records';

    pager.innerHTML = '';
    pager.appendChild(button('Previous', { disabled: page === 1, click: function () { page--; render(); } }));
    for (var i = 1; i <= pages; i++) {
      (function (n) {
        pager.appendChild(button(String(n), { on: n === page, click: function () { page = n; render(); } }));
      })(i);
    }
    pager.appendChild(button('Next', { disabled: page === pages, click: function () { page++; render(); } }));
  }

  [search, dateSel, opSel, statusSel].forEach(function (el) {
    el.addEventListener(el.tagName === 'INPUT' ? 'input' : 'change', function () { page = 1; render(); });
  });

  render();
})();