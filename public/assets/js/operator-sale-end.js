(function () {
  'use strict';

  var closeModalEl = document.getElementById('closeShiftModal');
  var manualModalEl = document.getElementById('manualSaleModal');
  var modals = [closeModalEl, manualModalEl];

  function syncBody() {
    var open = modals.some(function (m) { return m && !m.hidden; });
    document.body.classList.toggle('modal-open', open);
  }

  function openModal(el) {
    if (!el) return;
    el.hidden = false;
    syncBody();
  }

  function closeModal(el) {
    if (!el) return;
    el.hidden = true;
    syncBody();
  }

  var btnOpenClose = document.getElementById('btnOpenCloseModal');
  if (btnOpenClose) {
    btnOpenClose.addEventListener('click', function () { openModal(closeModalEl); });
  }

  var btnOpenManual = document.getElementById('btnOpenManualModal');
  if (btnOpenManual) {
    btnOpenManual.addEventListener('click', function () {
      recalcManualTotal();
      openModal(manualModalEl);
    });
  }

  modals.forEach(function (m) {
    if (!m) return;
    m.addEventListener('click', function (ev) {
      if (ev.target === m || ev.target.closest('[data-close-modal]')) {
        closeModal(m);
      }
    });
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape') return;
    modals.forEach(function (m) {
      if (m && !m.hidden) closeModal(m);
    });
  });

  // Live total calculation for Manual Sales form
  var cashIn = document.getElementById('msCash');
  var cardIn = document.getElementById('msCard');
  var voucherIn = document.getElementById('msVoucher');
  var totalOut = document.getElementById('msTotalDisplay');

  function numVal(el) {
    var v = el ? parseFloat(el.value) : 0;
    return isFinite(v) && v > 0 ? v : 0;
  }

  function recalcManualTotal() {
    if (!totalOut) return;
    var sum = numVal(cashIn) + numVal(cardIn) + numVal(voucherIn);
    totalOut.value = 'LKR ' + sum.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  [cashIn, cardIn, voucherIn].forEach(function (el) {
    if (!el) return;
    el.addEventListener('input', recalcManualTotal);
    el.addEventListener('change', recalcManualTotal);
  });
  recalcManualTotal();

  // Recent Shifts table search & status filter
  var table = document.getElementById('shiftsTable');
  var searchIn = document.getElementById('shiftSearch');
  var statusSel = document.getElementById('shiftStatusFilter');
  var emptyEl = document.getElementById('shiftEmpty');

  if (table && (searchIn || statusSel)) {
    var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr'));
    var applyFilter = function () {
      var q = searchIn ? (searchIn.value || '').trim().toLowerCase() : '';
      var st = statusSel ? (statusSel.value || '').trim().toLowerCase() : '';
      var shown = 0;
      rows.forEach(function (row) {
        var okStatus = !st || (row.dataset.status || '').toLowerCase() === st;
        var okSearch = !q || (row.dataset.search || '').indexOf(q) !== -1;
        var hit = okStatus && okSearch;
        row.hidden = !hit;
        if (hit) shown++;
      });
      if (emptyEl) emptyEl.hidden = shown > 0;
    };
    if (searchIn) searchIn.addEventListener('input', applyFilter);
    if (statusSel) statusSel.addEventListener('change', applyFilter);
  }
})();
