(function () {
  'use strict';

  var closeModalEl = document.getElementById('closeShiftModal');
  var modalBox = document.getElementById('saleEndModalBox');
  var closeForm = document.getElementById('closeShiftForm');
  var btnOpenClose = document.getElementById('btnOpenCloseModal');

  var tabBtnSystem = document.getElementById('seTabBtnSystem');
  var tabBtnManual = document.getElementById('seTabBtnManual');
  var panelSystem = document.getElementById('sePanelSystem');
  var panelManual = document.getElementById('sePanelManual');
  var manualTabBadge = document.getElementById('seManualTabBadge');

  var includeManualChk = document.getElementById('seIncludeManual');
  var manualToggleBox = document.getElementById('seManualToggleBox');
  var manualFieldsWrap = document.getElementById('seManualFieldsWrap');
  var modalErrBox = document.getElementById('seModalError');

  var openNoIn = document.getElementById('msOpenNo');
  var closeNoIn = document.getElementById('msCloseNo');
  var downFromIn = document.getElementById('msDownFrom');
  var downToIn = document.getElementById('msDownTo');
  var reasonIn = document.getElementById('msReason');
  var billCountIn = document.getElementById('msBillCount');
  var cancelCountIn = document.getElementById('msCancelCount');
  var cashIn = document.getElementById('msCash');
  var cardIn = document.getElementById('msCard');
  var totalOut = document.getElementById('msTotalDisplay');

  var grandManualEl = document.getElementById('seGrandManual');
  var grandTotalEl = document.getElementById('seGrandTotal');
  var modeChipEl = document.getElementById('seModeChip');

  var sysTotal = modalBox ? (parseFloat(modalBox.dataset.sysTotal || '0') || 0) : 0;
  var hasSysBills = modalBox ? modalBox.dataset.hasSysBills === '1' : false;

  function fmtLkr(val) {
    return 'LKR ' + Number(val || 0).toLocaleString('en-US', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
  }

  function numVal(el) {
    var v = el ? parseFloat(el.value) : 0;
    return isFinite(v) && v > 0 ? v : 0;
  }

  function showModalError(msg) {
    if (!modalErrBox) return;
    if (!msg) {
      modalErrBox.hidden = true;
      modalErrBox.textContent = '';
    } else {
      modalErrBox.textContent = msg;
      modalErrBox.hidden = false;
      modalErrBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
  }

  function setActiveTab(tab) {
    var isManual = tab === 'manual';
    if (tabBtnSystem) {
      tabBtnSystem.classList.toggle('is-active', !isManual);
      tabBtnSystem.setAttribute('aria-selected', isManual ? 'false' : 'true');
    }
    if (tabBtnManual) {
      tabBtnManual.classList.toggle('is-active', isManual);
      tabBtnManual.setAttribute('aria-selected', isManual ? 'true' : 'false');
    }
    if (panelSystem) {
      panelSystem.hidden = isManual;
      panelSystem.style.display = isManual ? 'none' : 'flex';
    }
    if (panelManual) {
      panelManual.hidden = !isManual;
      panelManual.style.display = isManual ? 'flex' : 'none';
    }
  }

  function syncManualState() {
    var included = Boolean(includeManualChk && includeManualChk.checked);
    var manSum = numVal(cashIn) + numVal(cardIn);
    var grandSum = sysTotal + (included ? manSum : 0);

    if (totalOut) {
      totalOut.value = fmtLkr(manSum);
    }
    if (manualToggleBox) {
      manualToggleBox.classList.toggle('is-checked', included);
    }
    if (manualFieldsWrap) {
      manualFieldsWrap.classList.toggle('is-dim', !included);
    }
    if (manualTabBadge) {
      if (included) {
        manualTabBadge.textContent = '+' + fmtLkr(manSum);
        manualTabBadge.classList.add('is-on');
      } else {
        manualTabBadge.textContent = 'Optional';
        manualTabBadge.classList.remove('is-on');
      }
    }
    if (grandManualEl) {
      grandManualEl.textContent = included ? fmtLkr(manSum) : 'Not included';
    }
    if (grandTotalEl) {
      grandTotalEl.textContent = fmtLkr(grandSum);
    }
    if (modeChipEl) {
      modeChipEl.classList.remove('reg', 'comb', 'susp');
      if (!included) {
        modeChipEl.classList.add('reg');
        modeChipEl.textContent = 'SYSTEM ONLY';
      } else if (hasSysBills) {
        modeChipEl.classList.add('comb');
        modeChipEl.textContent = 'SYSTEM + MANUAL';
      } else {
        modeChipEl.classList.add('susp');
        modeChipEl.textContent = 'MANUAL ONLY';
      }
    }
  }

  function openModal() {
    if (!closeModalEl) return;
    showModalError('');
    setActiveTab('system');
    syncManualState();
    closeModalEl.hidden = false;
    document.body.classList.add('modal-open');
  }

  function closeModal() {
    if (!closeModalEl) return;
    closeModalEl.hidden = true;
    document.body.classList.remove('modal-open');
  }

  if (btnOpenClose) {
    btnOpenClose.addEventListener('click', openModal);
  }

  if (closeModalEl) {
    closeModalEl.addEventListener('click', function (ev) {
      if (ev.target === closeModalEl || ev.target.closest('[data-close-modal]')) {
        closeModal();
      }
    });
  }

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && closeModalEl && !closeModalEl.hidden) {
      closeModal();
    }
  });

  if (tabBtnSystem) {
    tabBtnSystem.addEventListener('click', function () {
      setActiveTab('system');
    });
  }
  if (tabBtnManual) {
    tabBtnManual.addEventListener('click', function () {
      setActiveTab('manual');
    });
  }

  if (includeManualChk) {
    includeManualChk.addEventListener('change', function () {
      showModalError('');
      syncManualState();
    });
  }

  // Typing into any manual field automatically enables "Include Manual Downtime Sales"
  if (manualFieldsWrap) {
    manualFieldsWrap.addEventListener('input', function (ev) {
      if (includeManualChk && !includeManualChk.checked) {
        var val = ev.target && typeof ev.target.value === 'string' ? ev.target.value.trim() : '';
        if (val !== '' && val !== '0' && val !== '0.00') {
          includeManualChk.checked = true;
        }
      }
      showModalError('');
      syncManualState();
    });
    manualFieldsWrap.addEventListener('change', function () {
      syncManualState();
    });
  }

  if (closeForm) {
    closeForm.addEventListener('submit', function (ev) {
      showModalError('');
      if (!includeManualChk || !includeManualChk.checked) {
        return;
      }

      var openNo = openNoIn ? openNoIn.value.trim() : '';
      var closeNo = closeNoIn ? closeNoIn.value.trim() : '';
      var reason = reasonIn ? reasonIn.value.trim() : '';
      var dFrom = downFromIn ? downFromIn.value.trim() : '';
      var dTo = downToIn ? downToIn.value.trim() : '';

      var fail = function (msg, focusEl) {
        ev.preventDefault();
        setActiveTab('manual');
        showModalError(msg);
        if (focusEl) focusEl.focus();
      };

      if (!openNo) return fail('Enter the Manual Opening Bill No before closing.', openNoIn);
      if (!closeNo) return fail('Enter the Manual Closing Bill No before closing.', closeNoIn);
      if (reason.length < 3) return fail('Enter a Downtime / Manual Reason (at least 3 characters).', reasonIn);
      if (dFrom && dTo && dTo < dFrom) return fail('Downtime To must be on or after Downtime From.', downToIn);

      var bCnt = billCountIn ? Number(billCountIn.value) : 0;
      var cCnt = cancelCountIn ? Number(cancelCountIn.value) : 0;
      if (!isFinite(bCnt) || bCnt < 0 || Math.floor(bCnt) !== bCnt) {
        return fail('Manual Issued Bill Count must be a non-negative whole number.', billCountIn);
      }
      if (!isFinite(cCnt) || cCnt < 0 || Math.floor(cCnt) !== cCnt) {
        return fail('Manual Cancelled Bill Count must be a non-negative whole number.', cancelCountIn);
      }
      if (cashIn && (parseFloat(cashIn.value) < 0 || cashIn.value === '')) {
        return fail('Manual Cash Total must be 0 or greater.', cashIn);
      }
      if (cardIn && (parseFloat(cardIn.value) < 0 || cardIn.value === '')) {
        return fail('Manual Card Total must be 0 or greater.', cardIn);
      }
    });
  }

  syncManualState();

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
