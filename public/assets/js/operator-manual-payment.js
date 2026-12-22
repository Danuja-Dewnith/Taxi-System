(function () {
  'use strict';

  // =========================================================================
  // 1. ALL PAYMENTS HISTORY TABLE — Filter by Owner NIC, Vehicle No, Status, Method + Pagination
  // =========================================================================
  var historyTable = document.getElementById('payHistoryTable');
  if (historyTable) {
    var PER_PAGE = 10;
    var historyRows = Array.prototype.slice.call(historyTable.querySelectorAll('tbody tr'));
    var filterNic = document.getElementById('filterNic');
    var filterVehicle = document.getElementById('filterVehicle');
    var filterStatus = document.getElementById('filterStatus');
    var filterMethod = document.getElementById('filterMethod');
    var btnClearFilters = document.getElementById('btnClearFilters');
    var historyCount = document.getElementById('payHistoryCount');
    var historyPager = document.getElementById('payHistoryPager');
    var historyEmpty = document.getElementById('payHistoryEmpty');
    var page = 1;

    function rowMatches(row) {
      var nicQ = filterNic ? (filterNic.value || '').replace(/\s+/g, '').toLowerCase() : '';
      if (nicQ) {
        var rowNic = (row.dataset.nic || '').replace(/\s+/g, '');
        if (rowNic.indexOf(nicQ) === -1) return false;
      }

      var vehQ = filterVehicle ? (filterVehicle.value || '').trim().toLowerCase() : '';
      if (vehQ && (row.dataset.vehicle || '').indexOf(vehQ) === -1) return false;

      if (filterStatus && filterStatus.value && (row.dataset.status || '') !== filterStatus.value) return false;
      if (filterMethod && filterMethod.value && (row.dataset.method || '') !== filterMethod.value) return false;

      return true;
    }

    function pageBtn(label, opts) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = label;
      if (opts.on) b.className = 'on';
      if (opts.disabled) b.disabled = true;
      b.addEventListener('click', opts.click);
      return b;
    }

    function renderHistory() {
      var hits = historyRows.filter(rowMatches);
      var pages = Math.max(1, Math.ceil(hits.length / PER_PAGE));
      if (page > pages) page = pages;
      var start = (page - 1) * PER_PAGE;

      historyRows.forEach(function (r) { r.hidden = true; });
      hits.slice(start, start + PER_PAGE).forEach(function (r) { r.hidden = false; });

      if (historyEmpty) historyEmpty.hidden = hits.length > 0;
      if (historyCount) {
        historyCount.textContent = hits.length
          ? 'Showing ' + (start + 1) + '–' + Math.min(start + PER_PAGE, hits.length) + ' of ' + hits.length + ' payment' + (hits.length === 1 ? '' : 's')
          : 'Showing 0 payments';
      }

      if (historyPager) {
        historyPager.innerHTML = '';
        if (pages > 1) {
          historyPager.appendChild(pageBtn('Previous', { disabled: page === 1, click: function () { page--; renderHistory(); } }));
          for (var i = 1; i <= pages; i++) {
            (function (n) {
              historyPager.appendChild(pageBtn(String(n), { on: n === page, click: function () { page = n; renderHistory(); } }));
            })(i);
          }
          historyPager.appendChild(pageBtn('Next', { disabled: page === pages, click: function () { page++; renderHistory(); } }));
        }
      }
    }

    [filterNic, filterVehicle, filterStatus, filterMethod].forEach(function (el) {
      if (!el) return;
      el.addEventListener(el.tagName === 'INPUT' ? 'input' : 'change', function () {
        page = 1;
        renderHistory();
      });
    });

    if (btnClearFilters) {
      btnClearFilters.addEventListener('click', function () {
        if (filterNic) filterNic.value = '';
        if (filterVehicle) filterVehicle.value = '';
        if (filterStatus) filterStatus.value = '';
        if (filterMethod) filterMethod.value = '';
        page = 1;
        renderHistory();
      });
    }

    renderHistory();
  }

  // =========================================================================
  // 2. MANUAL PAYMENT FORM POP-UP MODAL + CONFIRMATION POP-UP MODAL
  // =========================================================================
  var app = document.getElementById('manualPaymentApp');
  var manualPayModal = document.getElementById('manualPayModal');
  if (!app || !manualPayModal) return;

  var csrf = app.dataset.csrf || '';
  var lookupUrl = app.dataset.lookupUrl || '';
  var finalizeUrl = app.dataset.finalizeUrl || '';
  var defaultDate = app.dataset.defaultDate || '';
  var defaultAmount = app.dataset.defaultAmount || '';

  // Form modal buttons
  var btnOpenManualPayModal = document.getElementById('btnOpenManualPayModal');
  var btnCloseManualPayModal = document.getElementById('btnCloseManualPayModal');
  var btnCancelManualPayModal = document.getElementById('btnCancelManualPayModal');

  // Form controls
  var dateInput = document.getElementById('mpDate');
  var cyclePreview = document.getElementById('cyclePreview');
  var monthSelect = document.getElementById('mpMonth');
  var monthCyclePill = document.getElementById('monthCyclePill');
  var nicInput = document.getElementById('mpNic');
  var btnCheckNic = document.getElementById('btnCheckNic');
  var nicError = document.getElementById('nicError');

  // Owner strip
  var ownerVerified = document.getElementById('ownerVerified');
  var ovId = document.getElementById('ovId');
  var ovName = document.getElementById('ovName');
  var ovNic = document.getElementById('ovNic');
  var ovContact = document.getElementById('ovContact');
  var ovMonthlyFee = document.getElementById('ovMonthlyFee');
  var ovStatus = document.getElementById('ovStatus');
  var feeMissingError = document.getElementById('feeMissingError');

  // Vehicle step
  var stepVehicle = document.getElementById('stepVehicle');
  var vehicleStepSub = document.getElementById('vehicleStepSub');
  var vehicleCountTag = document.getElementById('vehicleCountTag');
  var noVehiclesWarn = document.getElementById('noVehiclesWarn');
  var vehiclePicker = document.getElementById('vehiclePicker');
  var vehicleDetailBox = document.getElementById('vehicleDetailBox');
  var vdPlate = document.getElementById('vdPlate');
  var vdTypeCap = document.getElementById('vdTypeCap');
  var vdStatus = document.getElementById('vdStatus');
  var vdAcArea = document.getElementById('vdAcArea');
  var vdDriver = document.getElementById('vdDriver');
  var vdDriverContact = document.getElementById('vdDriverContact');
  var vdTurn = document.getElementById('vdTurn');
  var vdExpiry = document.getElementById('vdExpiry');
  var vdNewCycle = document.getElementById('vdNewCycle');
  var vdSuspendedWarn = document.getElementById('vdSuspendedWarn');

  // Receipt step & actions
  var stepReceipt = document.getElementById('stepReceipt');
  var receiptInput = document.getElementById('mpReceiptNo');
  var amountInput = document.getElementById('mpAmount');
  var methodGroup = document.getElementById('mpMethodGroup');
  var methodRadios = Array.prototype.slice.call(methodGroup.querySelectorAll('input[name="payment_method"]'));
  var receiptError = document.getElementById('receiptError');
  var btnResetForm = document.getElementById('btnResetForm');
  var btnOpenConfirm = document.getElementById('btnOpenConfirm');

  // Confirmation modal (Modal 2)
  var confirmModal = document.getElementById('confirmModal');
  var btnCloseModal = document.getElementById('btnCloseModal');
  var btnCancelConfirm = document.getElementById('btnCancelConfirm');
  var btnFinalizePrint = document.getElementById('btnFinalizePrint');
  var modalError = document.getElementById('modalError');
  var cmReceiptNo = document.getElementById('cmReceiptNo');
  var cmVehicleNo = document.getElementById('cmVehicleNo');
  var cmDate = document.getElementById('cmDate');
  var cmOwner = document.getElementById('cmOwner');
  var cmOwnerNic = document.getElementById('cmOwnerNic');
  var cmVehicleType = document.getElementById('cmVehicleType');
  var cmDriver = document.getElementById('cmDriver');
  var cmTurn = document.getElementById('cmTurn');
  var cmCycle = document.getElementById('cmCycle');
  var cmAmount = document.getElementById('cmAmount');
  var cmMethod = document.getElementById('cmMethod');
  var cmSuspendedWarn = document.getElementById('cmSuspendedWarn');

  // State
  var verifiedOwner = null;
  var verifiedOwnerRawNic = '';
  var verifiedOwnerFee = null;
  var ownerVehicles = [];
  var selectedVehicle = null;
  var isSubmitting = false;

  var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  function syncBodyScroll() {
    var anyOpen = (!manualPayModal.hidden) || (confirmModal && !confirmModal.hidden);
    document.body.classList.toggle('modal-open', anyOpen);
  }

  function openManualPayModal() {
    manualPayModal.hidden = false;
    manualPayModal.classList.add('open');
    syncBodyScroll();
    updateCycleDisplay();
    if (nicInput) setTimeout(function () { nicInput.focus(); }, 40);
  }

  function closeManualPayModal() {
    if (isSubmitting) return;
    manualPayModal.hidden = true;
    manualPayModal.classList.remove('open');
    syncBodyScroll();
  }

  function formatNiceDate(iso) {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '—';
    var parts = iso.split('-');
    var y = parseInt(parts[0], 10);
    var m = parseInt(parts[1], 10) - 1;
    var d = parseInt(parts[2], 10);
    if (m < 0 || m > 11 || d < 1 || d > 31) return iso;
    return (d < 10 ? '0' + d : String(d)) + ' ' + MONTHS[m] + ' ' + y;
  }

  function addOneMonthIso(iso) {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
    var parts = iso.split('-');
    var y = parseInt(parts[0], 10);
    var m = parseInt(parts[1], 10) - 1;
    var d = parseInt(parts[2], 10);
    var target = new Date(Date.UTC(y, m + 1, d));
    var ny = target.getUTCFullYear();
    var nm = target.getUTCMonth() + 1;
    var nd = target.getUTCDate();
    return ny + '-' + (nm < 10 ? '0' + nm : String(nm)) + '-' + (nd < 10 ? '0' + nd : String(nd));
  }

  var FULL_MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

  function selectedMonthValue() {
    var v = monthSelect ? (monthSelect.value || '') : '';
    return /^\d{4}-(0[1-9]|1[0-2])$/.test(v) ? v : '';
  }

  function monthName(ym) {
    var p = ym.split('-');
    return FULL_MONTHS[parseInt(p[1], 10) - 1] + ' ' + p[0];
  }

  function currentCycleLabel() {
    var ym = selectedMonthValue();
    if (!ym) return '—';
    var p = ym.split('-');
    var y = parseInt(p[0], 10);
    var m = parseInt(p[1], 10);
    var lastDay = new Date(Date.UTC(y, m, 0)).getUTCDate();
    return monthName(ym) + ' (' + formatNiceDate(ym + '-01') + ' – ' + formatNiceDate(ym + '-' + (lastDay < 10 ? '0' + lastDay : lastDay)) + ')';
  }

  // Fill the single-month dropdown from the selected vehicle's paid / available months.
  function populateMonths() {
    if (!monthSelect) return;
    monthSelect.innerHTML = '';
    var cal = selectedVehicle && selectedVehicle.months ? selectedVehicle.months : null;
    var any = false;
    if (cal && Array.isArray(cal.years)) {
      cal.years.forEach(function (yr) {
        yr.months.forEach(function (m) {
          if (m.state === 'locked') return;
          var opt = document.createElement('option');
          opt.value = m.month;
          opt.textContent = m.label + (m.state === 'paid' ? ' (Paid)' : '');
          if (m.state === 'paid') opt.disabled = true; else any = true;
          monthSelect.appendChild(opt);
        });
      });
      if (cal.default) monthSelect.value = cal.default;
    }
    if (!any) {
      var none = document.createElement('option');
      none.value = '';
      none.textContent = 'No unpaid month available';
      monthSelect.insertBefore(none, monthSelect.firstChild);
      monthSelect.value = '';
    }
    calYear = 0;
    renderMonthCalendar();
  }

  // Calendar-style month picker (one month at a time) backed by the hidden #mpMonth select.
  var calYear = 0;
  var SHORT_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  function renderMonthCalendar() {
    var grid = document.getElementById('mpMonthGrid');
    var yearEl = document.getElementById('mpCalYear');
    var prev = document.getElementById('mpCalPrev');
    var next = document.getElementById('mpCalNext');
    if (!grid || !yearEl) return;
    grid.innerHTML = '';
    var cal = selectedVehicle && selectedVehicle.months ? selectedVehicle.months : null;
    if (!cal || !Array.isArray(cal.years) || !cal.years.length) { yearEl.textContent = '—'; return; }
    var years = cal.years.map(function (y) { return y.year; });
    var cur = selectedMonthValue();
    if (!calYear || years.indexOf(calYear) === -1) calYear = cur ? parseInt(cur.slice(0, 4), 10) : years[0];
    yearEl.textContent = String(calYear);
    if (prev) prev.disabled = years.indexOf(calYear - 1) === -1;
    if (next) next.disabled = years.indexOf(calYear + 1) === -1;
    var yr = cal.years.filter(function (y) { return y.year === calYear; })[0];
    yr.months.forEach(function (m) {
      var b = document.createElement('button');
      b.type = 'button';
      var sel = m.month === cur && m.state === 'available';
      b.className = 'mp-mo' + (m.state === 'paid' ? ' is-paid' : '') + (m.state === 'locked' ? ' is-off' : '') + (sel ? ' is-sel' : '');
      b.disabled = m.state !== 'available';
      b.setAttribute('role', 'radio');
      b.setAttribute('aria-checked', sel ? 'true' : 'false');
      b.innerHTML = '<span class="n">' + SHORT_MONTHS[parseInt(m.month.slice(5), 10) - 1] + '</span><span class="s">' + (m.state === 'paid' ? 'Paid' : (m.state === 'locked' ? 'N/A' : (sel ? 'Selected' : 'Open'))) + '</span>';
      b.addEventListener('click', function () {
        monthSelect.value = m.month;
        updateCycleDisplay();
        renderMonthCalendar();
      });
      grid.appendChild(b);
    });
  }

  function updateCycleDisplay() {
    var lbl = currentCycleLabel();
    if (monthCyclePill) monthCyclePill.textContent = lbl === '—' ? 'Select a month' : lbl;
    if (vdNewCycle) vdNewCycle.textContent = lbl;
  }

  function setStatusChip(el, statusKey, label) {
    if (!el) return;
    el.textContent = label || 'Active';
    el.className = 'chip ' + (statusKey === 'active' ? 'done' : (statusKey === 'suspended' ? 'susp' : 'off'));
  }

  function formatLkr(num) {
    var n = parseFloat(num);
    if (isNaN(n)) n = 0;
    return 'LKR ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function showBox(el, msg) {
    if (!el) return;
    if (msg) {
      el.textContent = msg;
      el.hidden = false;
    } else {
      el.textContent = '';
      el.hidden = true;
    }
  }

  function clearLookupResults() {
    verifiedOwner = null;
    verifiedOwnerRawNic = '';
    verifiedOwnerFee = null;
    ownerVehicles = [];
    selectedVehicle = null;
    ownerVerified.hidden = true;
    stepVehicle.hidden = true;
    stepReceipt.hidden = true;
    btnOpenConfirm.hidden = true;
    vehiclePicker.innerHTML = '';
    vehiclePicker.hidden = true;
    vehicleDetailBox.hidden = true;
    noVehiclesWarn.hidden = true;
    if (ovMonthlyFee) ovMonthlyFee.textContent = '—';
    if (amountInput) amountInput.value = '';
    showBox(feeMissingError, '');
    showBox(receiptError, '');
  }

  function selectVehicleById(vId) {
    selectedVehicle = null;
    for (var i = 0; i < ownerVehicles.length; i++) {
      if (ownerVehicles[i].vehicle_id === vId) {
        selectedVehicle = ownerVehicles[i];
        break;
      }
    }
    if (!selectedVehicle) return;

    var cards = vehiclePicker.querySelectorAll('.veh-option');
    Array.prototype.forEach.call(cards, function (c) {
      var id = parseInt(c.getAttribute('data-vehicle-id') || '0', 10);
      c.classList.toggle('selected', id === selectedVehicle.vehicle_id);
    });

    vdPlate.textContent = selectedVehicle.registration_no || '—';
    vdTypeCap.textContent = selectedVehicle.vehicle_type + (selectedVehicle.capacity ? ' · ' + selectedVehicle.capacity : '');
    setStatusChip(vdStatus, selectedVehicle.status, selectedVehicle.status_label);
    vdAcArea.textContent = selectedVehicle.actype + (selectedVehicle.area_label && selectedVehicle.area_label !== '—' ? ' · ' + selectedVehicle.area_label : '');
    vdDriver.textContent = selectedVehicle.driver_name + (selectedVehicle.driver_id ? ' (#' + selectedVehicle.driver_id + ')' : '');
    vdDriverContact.textContent = selectedVehicle.driver_contact || '—';
    vdTurn.textContent = selectedVehicle.turn_name || 'Not Assigned';
    vdExpiry.textContent = selectedVehicle.expiry_label || 'Not Set';
    populateMonths();
    updateCycleDisplay();
    vdSuspendedWarn.hidden = selectedVehicle.status !== 'suspended';

    vehicleDetailBox.hidden = false;
    stepReceipt.hidden = false;
    btnOpenConfirm.hidden = false;
    showBox(receiptError, '');
  }

  function renderVehicles() {
    stepVehicle.hidden = false;
    vehicleCountTag.textContent = ownerVehicles.length + (ownerVehicles.length === 1 ? ' Vehicle' : ' Vehicles');

    if (ownerVehicles.length === 0) {
      noVehiclesWarn.hidden = false;
      vehiclePicker.hidden = true;
      vehicleDetailBox.hidden = true;
      stepReceipt.hidden = true;
      btnOpenConfirm.hidden = true;
      vehicleStepSub.textContent = 'No registered vehicles found under this owner.';
      return;
    }

    noVehiclesWarn.hidden = true;

    if (ownerVehicles.length > 1) {
      vehicleStepSub.textContent = 'This owner has multiple vehicles. Select the vehicle for this manual payment.';
      vehiclePicker.innerHTML = '';
      ownerVehicles.forEach(function (v) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'veh-option';
        btn.setAttribute('data-vehicle-id', String(v.vehicle_id));

        var top = document.createElement('div');
        top.className = 'veh-option-top';

        var plate = document.createElement('span');
        plate.className = 'plate-pill';
        plate.textContent = v.registration_no;

        var chip = document.createElement('span');
        setStatusChip(chip, v.status, v.status_label);

        top.appendChild(plate);
        top.appendChild(chip);

        var meta = document.createElement('small');
        meta.style.color = '#6b7a90';
        meta.style.fontWeight = '600';
        meta.textContent = v.vehicle_type + (v.capacity ? ' · ' + v.capacity : '') + ' · ' + v.driver_name;

        btn.appendChild(top);
        btn.appendChild(meta);
        btn.addEventListener('click', function () {
          selectVehicleById(v.vehicle_id);
        });
        vehiclePicker.appendChild(btn);
      });
      vehiclePicker.hidden = false;
    } else {
      vehicleStepSub.textContent = 'Verified vehicle details linked to this owner.';
      vehiclePicker.hidden = true;
    }

    selectVehicleById(ownerVehicles[0].vehicle_id);
    if (receiptInput) receiptInput.focus();
  }

  function checkNic() {
    var rawNic = (nicInput.value || '').replace(/\s+/g, '').toUpperCase();
    nicInput.value = rawNic;
    showBox(nicError, '');
    clearLookupResults();

    if (!/^(\d{9}[VX]|\d{12})$/.test(rawNic)) {
      showBox(nicError, 'Enter a valid Sri Lankan NIC (9 digits + V/X, or 12 digits).');
      nicInput.focus();
      return;
    }

    btnCheckNic.disabled = true;
    var origText = btnCheckNic.innerHTML;
    btnCheckNic.textContent = 'Checking...';

    fetch(lookupUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': csrf
      },
      body: JSON.stringify({ nic: rawNic, _token: csrf })
    })
      .then(function (res) {
        return res.json().then(function (data) {
          return { ok: res.ok, data: data };
        });
      })
      .then(function (result) {
        if (!result.ok) {
          showBox(nicError, (result.data && result.data.error) ? result.data.error : 'Could not verify owner NIC.');
          return;
        }
        verifiedOwner = result.data.owner || null;
        ownerVehicles = Array.isArray(result.data.vehicles) ? result.data.vehicles : [];

        if (!verifiedOwner) {
          showBox(nicError, 'No owner details returned.');
          return;
        }

        verifiedOwnerRawNic = rawNic;
        ovId.textContent = '#' + verifiedOwner.owner_id;
        ovName.textContent = verifiedOwner.name || '—';
        ovNic.textContent = verifiedOwner.nic_number || '—';
        ovContact.textContent = verifiedOwner.contact || '—';
        setStatusChip(ovStatus, verifiedOwner.status, verifiedOwner.status_label);

        var rawFee = (result.data.default_amount !== undefined && result.data.default_amount !== null)
          ? parseFloat(result.data.default_amount)
          : NaN;
        verifiedOwnerFee = (!isNaN(rawFee) && rawFee > 0) ? Math.round(rawFee * 100) / 100 : null;

        if (ovMonthlyFee) {
          ovMonthlyFee.textContent = verifiedOwnerFee !== null ? formatLkr(verifiedOwnerFee) : 'Not set';
        }
        ownerVerified.hidden = false;

        if (verifiedOwnerFee === null) {
          if (amountInput) amountInput.value = '';
          showBox(
            feeMissingError,
            'Monthly fee is not configured for this owner. Please ask System Admin or ASA Supervisor to set the monthly fee before recording payment.'
          );
          return;
        }

        showBox(feeMissingError, '');
        if (amountInput) {
          amountInput.value = verifiedOwnerFee.toFixed(2);
        }

        renderVehicles();
      })
      .catch(function () {
        showBox(nicError, 'Network error while verifying NIC. Please try again.');
      })
      .finally(function () {
        btnCheckNic.disabled = false;
        btnCheckNic.innerHTML = origText;
      });
  }

  function selectedMethod() {
    return methodRadios.filter(function (r) { return r.checked; })[0] || null;
  }

  methodRadios.forEach(function (r) {
    r.addEventListener('change', function () {
      methodGroup.classList.remove('is-bad');
      showBox(receiptError, '');
    });
  });

  function openConfirmModal() {
    showBox(receiptError, '');
    showBox(modalError, '');

    var payDate = (dateInput.value || '').trim();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(payDate)) {
      showBox(receiptError, 'Please select a valid Payment Date.');
      dateInput.focus();
      return;
    }

    if (!verifiedOwner || !selectedVehicle) {
      showBox(receiptError, 'Please check Owner NIC and select a vehicle first.');
      nicInput.focus();
      return;
    }

    if (!selectedMonthValue()) {
      showBox(receiptError, 'Please select one unpaid payment month.');
      if (monthSelect) monthSelect.focus();
      return;
    }

    var method = selectedMethod();
    if (!method) {
      methodGroup.classList.add('is-bad');
      showBox(receiptError, 'Please select the payment method (Manual Cash or Manual Card).');
      methodRadios[0].focus();
      return;
    }

    var receiptNo = (receiptInput.value || '').trim().replace(/\s+/g, ' ').toUpperCase();
    receiptInput.value = receiptNo;
    if (receiptNo.length < 2 || receiptNo.length > 40 || !/^[A-Z0-9\-\/_. ]+$/.test(receiptNo)) {
      showBox(receiptError, 'Enter a valid Receipt No (2–40 characters: letters, numbers, -, /, _, .).');
      receiptInput.focus();
      return;
    }

    if (verifiedOwnerFee === null || verifiedOwnerFee <= 0) {
      showBox(receiptError, 'Monthly fee is not configured for this owner. Payment cannot proceed.');
      return;
    }

    var amount = verifiedOwnerFee;
    if (amountInput) {
      amountInput.value = amount.toFixed(2);
    }

    cmReceiptNo.textContent = receiptNo;
    cmVehicleNo.textContent = selectedVehicle.registration_no;
    cmDate.textContent = formatNiceDate(payDate);
    cmOwner.textContent = verifiedOwner.name + ' (Owner #' + verifiedOwner.owner_id + ')';
    cmOwnerNic.textContent = verifiedOwner.nic_number || '—';
    cmVehicleType.textContent = selectedVehicle.vehicle_type + (selectedVehicle.capacity ? ' · ' + selectedVehicle.capacity : '') + ' (' + selectedVehicle.actype + ')';
    cmDriver.textContent = selectedVehicle.driver_name;
    cmTurn.textContent = selectedVehicle.turn_name || 'Not Assigned';
    cmCycle.textContent = currentCycleLabel();
    cmMethod.textContent = method.dataset.label;
    cmAmount.textContent = formatLkr(amount);
    cmSuspendedWarn.hidden = selectedVehicle.status !== 'suspended';

    confirmModal.hidden = false;
    syncBodyScroll();
    btnFinalizePrint.focus();
  }

  function closeConfirmModal() {
    if (isSubmitting) return;
    confirmModal.hidden = true;
    showBox(modalError, '');
    syncBodyScroll();
  }

  function finalizeAndPrint() {
    if (isSubmitting || !verifiedOwner || !selectedVehicle || verifiedOwnerFee === null) return;
    showBox(modalError, '');

    var method = selectedMethod();
    var payload = {
      _token: csrf,
      payment_date: (dateInput.value || '').trim(),
      billing_month: selectedMonthValue(),
      owner_id: verifiedOwner.owner_id,
      owner_nic: verifiedOwnerRawNic,
      vehicle_id: selectedVehicle.vehicle_id,
      payment_method: method ? method.value : '',
      receipt_no: (receiptInput.value || '').trim().toUpperCase(),
      amount: verifiedOwnerFee
    };

    isSubmitting = true;
    btnFinalizePrint.disabled = true;
    btnCancelConfirm.disabled = true;
    var origBtn = btnFinalizePrint.innerHTML;
    btnFinalizePrint.textContent = 'Finalizing Payment...';

    fetch(finalizeUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': csrf
      },
      body: JSON.stringify(payload)
    })
      .then(function (res) {
        return res.json().then(function (data) {
          return { ok: res.ok, data: data };
        });
      })
      .then(function (result) {
        if (!result.ok || !result.data || !result.data.ok) {
          showBox(modalError, (result.data && result.data.error) ? result.data.error : 'Could not finalize payment.');
          isSubmitting = false;
          btnFinalizePrint.disabled = false;
          btnCancelConfirm.disabled = false;
          btnFinalizePrint.innerHTML = origBtn;
          return;
        }

        window.location.href = result.data.bill_url;
      })
      .catch(function () {
        showBox(modalError, 'Network error while finalizing payment. Please try again.');
        isSubmitting = false;
        btnFinalizePrint.disabled = false;
        btnCancelConfirm.disabled = false;
        btnFinalizePrint.innerHTML = origBtn;
      });
  }

  function resetAll() {
    dateInput.value = defaultDate;
    nicInput.value = '';
    receiptInput.value = '';
    methodRadios.forEach(function (r) { r.checked = false; });
    methodGroup.classList.remove('is-bad');
    amountInput.value = '';
    showBox(nicError, '');
    clearLookupResults();
    updateCycleDisplay();
    if (nicInput) nicInput.focus();
  }

  // Modal open/close events
  if (btnOpenManualPayModal) btnOpenManualPayModal.addEventListener('click', openManualPayModal);
  if (btnCloseManualPayModal) btnCloseManualPayModal.addEventListener('click', closeManualPayModal);
  if (btnCancelManualPayModal) btnCancelManualPayModal.addEventListener('click', closeManualPayModal);
  manualPayModal.addEventListener('click', function (e) {
    if (e.target === manualPayModal) closeManualPayModal();
  });

  // Form & confirmation events
  dateInput.addEventListener('change', updateCycleDisplay);
  if (monthSelect) monthSelect.addEventListener('change', updateCycleDisplay);
  var calPrev = document.getElementById('mpCalPrev');
  var calNext = document.getElementById('mpCalNext');
  if (calPrev) calPrev.addEventListener('click', function () { calYear--; renderMonthCalendar(); });
  if (calNext) calNext.addEventListener('click', function () { calYear++; renderMonthCalendar(); });
  btnCheckNic.addEventListener('click', checkNic);
  nicInput.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      checkNic();
    }
  });
  nicInput.addEventListener('input', function () {
    if (verifiedOwner) {
      var cur = (nicInput.value || '').replace(/\s+/g, '').toUpperCase();
      if (cur !== verifiedOwnerRawNic) {
        clearLookupResults();
      }
    }
  });
  receiptInput.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      openConfirmModal();
    }
  });

  btnOpenConfirm.addEventListener('click', openConfirmModal);
  btnResetForm.addEventListener('click', resetAll);
  btnCloseModal.addEventListener('click', closeConfirmModal);
  btnCancelConfirm.addEventListener('click', closeConfirmModal);
  btnFinalizePrint.addEventListener('click', finalizeAndPrint);

  confirmModal.addEventListener('click', function (e) {
    if (e.target === confirmModal) closeConfirmModal();
  });

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (!confirmModal.hidden) {
      closeConfirmModal();
    } else if (!manualPayModal.hidden) {
      closeManualPayModal();
    }
  });

  updateCycleDisplay();
  syncBodyScroll();
})();
