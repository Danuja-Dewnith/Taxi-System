(function () {
  'use strict';

  // ---------- Modal Helpers ----------
  var wizardModal = document.getElementById('wizardModal');
  var wizardModalBody = document.getElementById('wizardModalBody');
  var viewDetailModal = document.getElementById('viewDetailModal');
  var suspendModal = document.getElementById('suspendModal');

  function syncBodyModalState() {
    var anyOpen = [wizardModal, viewDetailModal, suspendModal].some(function (m) {
      return m && !m.hidden;
    });
    document.body.classList.toggle('modal-open', anyOpen);
  }

  function openModal(el) {
    if (!el) return;
    el.hidden = false;
    syncBodyModalState();
  }

  function closeModal(el) {
    if (!el) return;
    el.hidden = true;
    syncBodyModalState();
  }

  [wizardModal, viewDetailModal, suspendModal].forEach(function (modal) {
    if (!modal) return;
    modal.addEventListener('click', function (e) {
      if (e.target === modal) closeModal(modal);
    });
  });

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (suspendModal && !suspendModal.hidden) { closeModal(suspendModal); return; }
    if (viewDetailModal && !viewDetailModal.hidden) { closeModal(viewDetailModal); return; }
    if (wizardModal && !wizardModal.hidden) { closeModal(wizardModal); }
  });

  // ---------- Registered Vehicles Overview Table Filtering & Pagination ----------
  var regTable = document.getElementById('regTable');
  if (regTable) {
    var PER_PAGE = 10;
    var rows = Array.prototype.slice.call(regTable.querySelectorAll('tbody tr'));
    var searchIn = document.getElementById('regSearch');
    var statusSel = document.getElementById('regStatusFilter');
    var emptyEl = document.getElementById('regEmpty');
    var countEl = document.getElementById('regCount');
    var pagerEl = document.getElementById('regPager');
    var page = 1;

    function rowMatches(row) {
      var q = searchIn ? (searchIn.value || '').trim().toLowerCase() : '';
      var st = statusSel ? (statusSel.value || '').trim().toLowerCase() : '';
      if (st && (row.dataset.status || '').toLowerCase() !== st) return false;
      if (q) {
        var hay = (row.dataset.search || row.textContent || '').toLowerCase();
        if (hay.indexOf(q) === -1) return false;
      }
      return true;
    }

    function makePageBtn(label, opts) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = label;
      if (opts.on) b.className = 'on';
      if (opts.disabled) b.disabled = true;
      b.addEventListener('click', opts.click);
      return b;
    }

    function renderTable() {
      var hits = rows.filter(rowMatches);
      var pages = Math.max(1, Math.ceil(hits.length / PER_PAGE));
      if (page > pages) page = pages;
      var start = (page - 1) * PER_PAGE;

      rows.forEach(function (r) { r.hidden = true; });
      hits.slice(start, start + PER_PAGE).forEach(function (r) { r.hidden = false; });

      if (emptyEl) emptyEl.hidden = hits.length > 0;
      if (countEl) {
        if (hits.length === 0) {
          countEl.textContent = 'Showing 0 of ' + rows.length;
        } else {
          countEl.textContent = 'Showing ' + (start + 1) + '–' + Math.min(start + PER_PAGE, hits.length) + ' of ' + hits.length;
        }
      }

      if (pagerEl) {
        pagerEl.innerHTML = '';
        if (pages > 1) {
          pagerEl.appendChild(makePageBtn('‹', {
            disabled: page <= 1,
            click: function () { page--; renderTable(); }
          }));
          for (var p = 1; p <= pages; p++) {
            (function (targetPage) {
              pagerEl.appendChild(makePageBtn(String(targetPage), {
                on: targetPage === page,
                click: function () { page = targetPage; renderTable(); }
              }));
            })(p);
          }
          pagerEl.appendChild(makePageBtn('›', {
            disabled: page >= pages,
            click: function () { page++; renderTable(); }
          }));
        }
      }
    }

    if (searchIn) searchIn.addEventListener('input', function () { page = 1; renderTable(); });
    if (statusSel) statusSel.addEventListener('change', function () { page = 1; renderTable(); });
    renderTable();
  }

  // ---------- View (Eye Icon) Full Details Pop-up Modal ----------
  var regMap = {};
  var dataNode = document.getElementById('registrationsData');
  if (dataNode) {
    try {
      regMap = JSON.parse(dataNode.textContent || '{}') || {};
    } catch (err) {
      regMap = {};
    }
  }

  function setText(id, val, fallback) {
    var el = document.getElementById(id);
    if (!el) return;
    var s = (val === null || val === undefined) ? '' : String(val).trim();
    el.textContent = s !== '' ? s : (fallback || '—');
  }

  function setStatusChip(id, statusKey, statusLabel) {
    var el = document.getElementById(id);
    if (!el) return;
    var key = String(statusKey || 'active').toLowerCase();
    var cls = key === 'suspended' ? 'susp' : (key === 'active' ? 'done' : 'off');
    el.className = 'chip ' + cls;
    el.textContent = statusLabel || (key === 'suspended' ? 'Suspended' : (key === 'active' ? 'Active' : 'Inactive'));
  }

  document.addEventListener('click', function (e) {
    var closeDetailBtn = e.target.closest('[data-close-detail-modal]');
    if (closeDetailBtn) {
      closeModal(viewDetailModal);
      return;
    }

    var viewBtn = e.target.closest('[data-view-reg]');
    if (!viewBtn) return;

    var rec = regMap[String(viewBtn.dataset.viewReg || '')];
    if (!rec) return;

    var owner = rec.owner || {};
    var driver = rec.driver || {};

    // Modal header
    setText('vdTitle', rec.plate, '—');
    var turnChip = document.getElementById('vdTurnChip');
    if (turnChip) {
      var hasTurn = Number(rec.turn_no || 0) > 0;
      turnChip.textContent = hasTurn ? (rec.turn_code + (rec.turn_name ? ' · ' + rec.turn_name : '')) : 'No Turn';
    }
    setStatusChip('vdStatusChip', rec.status_key, rec.status_label);
    setText('vdSub', 'Owner: ' + (owner.name || '—') + ' · Driver: ' + (driver.name || '—'));

    // Table 1: Owner Details
    setStatusChip('vdOwnerStatus', owner.status_key, owner.status_label);
    setText('vdOwnerId', owner.id ? ('#' + owner.id) : '—');
    setText('vdOwnerName', owner.name);
    setText('vdOwnerNic', owner.nic);
    setText('vdOwnerStatusTxt', owner.status_label);
    setText('vdOwnerContact', owner.contact);
    setText('vdOwnerContact2', owner.contact2, 'Not Provided');
    setText('vdOwnerAddress', owner.address);
    setText('vdOwnerRemark', owner.remark, '—');

    // Table 2: Driver Details
    setStatusChip('vdDriverStatus', driver.status_key, driver.status_label);
    setText('vdDriverId', driver.id ? ('#' + driver.id) : '—');
    setText('vdDriverName', driver.name);
    setText('vdDriverNic', driver.nic);
    setText('vdDriverStatusTxt', driver.status_label);
    setText('vdDriverContact', driver.contact);
    setText('vdDriverContact2', driver.contact2, 'Not Provided');
    setText('vdDriverAddress', driver.address);
    setText('vdDriverRemark', driver.remark, '—');

    // Table 3: Vehicle & Turn Details
    setStatusChip('vdVehStatus', rec.status_key, rec.status_label);
    setText('vdVehId', rec.id ? ('#' + rec.id) : '—');
    setText('vdVehPlate', rec.plate);
    setText('vdVehCapacity', rec.capacity, '—');
    setText('vdVehType', rec.type_name || rec.type_label, '—');
    setText('vdVehAcType', rec.actype);
    setText('vdVehArea', rec.area_label);
    setText('vdVehTurnCode', Number(rec.turn_no || 0) > 0 ? rec.turn_code : 'Unassigned');
    setText('vdVehTurnName', rec.turn_name);
    setText('vdVehRegDate', rec.registration_date);
    setText('vdVehStatusTxt', rec.status_label);
    setText('vdVehActiveDate', rec.active_date);

    var expEl = document.getElementById('vdVehExpiryDate');
    if (expEl) {
      expEl.textContent = (rec.expiry_date || 'Not Set') + (rec.is_expired ? ' (Expired)' : '');
      expEl.classList.toggle('exp-date-bad', Boolean(rec.is_expired));
    }
    setText('vdVehRemark', rec.remark, '—');

    var detailBody = viewDetailModal ? viewDetailModal.querySelector('.modal-body') : null;
    if (detailBody) detailBody.scrollTop = 0;

    openModal(viewDetailModal);
  });

  // ---------- Suspend Reason Pop-up Modal & Confirm Forms ----------
  document.addEventListener('click', function (e) {
    var closeBtn = e.target.closest('[data-close-modal]');
    if (closeBtn) {
      var parentModal = closeBtn.closest('.modal-backdrop');
      if (parentModal) closeModal(parentModal);
      return;
    }

    var suspBtn = e.target.closest('[data-open-suspend]');
    if (!suspBtn) return;

    var sForm = document.getElementById('suspendReasonForm');
    var sTitle = document.getElementById('suspendModalTitle');
    var sSub = document.getElementById('suspendModalSub');
    var sRecId = document.getElementById('suspendRecordId');
    var sVehId = document.getElementById('suspendVehicleId');
    var sReturnTo = document.getElementById('suspendReturnTo');
    var sRemark = document.getElementById('suspendRemarkInput');

    var entity = suspBtn.dataset.entity || 'Vehicle';
    var id = suspBtn.dataset.id || '';
    var label = suspBtn.dataset.label || ('#' + id);

    if (sForm) sForm.action = suspBtn.dataset.action || '';
    if (sTitle) sTitle.textContent = 'Suspend ' + entity;
    if (sSub) sSub.textContent = entity + ': ' + label + ' — Enter the suspension reason below.';
    if (sRecId) sRecId.value = id;
    if (sVehId) sVehId.value = id;
    if (sReturnTo) sReturnTo.value = suspBtn.dataset.returnTo || '/operator/vehicle-reg';
    if (sRemark) sRemark.value = '';

    openModal(suspendModal);
    if (sRemark) setTimeout(function () { sRemark.focus(); }, 50);
  });

  document.addEventListener('submit', function (e) {
    var confirmForm = e.target.closest('form[data-confirm]');
    if (!confirmForm) return;
    if (!window.confirm(confirmForm.dataset.confirm)) {
      e.preventDefault();
    }
  });

  // ---------- Pop-up 3-Step Registration Wizard ----------
  var form = document.getElementById('stepRegForm');
  if (!form) return;

  var btnOpenWizard = document.getElementById('btnOpenWizardModal');
  var btnCloseWizard = document.getElementById('btnCloseWizardModal');
  var btnCancelWizard = document.getElementById('btnCancelWizard');

  var wizardError = document.getElementById('wizardError');
  var panes = [
    form.querySelector('[data-step-pane="1"]'),
    form.querySelector('[data-step-pane="2"]'),
    form.querySelector('[data-step-pane="3"]')
  ];
  var indicators = [
    document.querySelector('[data-step-indicator="1"]'),
    document.querySelector('[data-step-indicator="2"]'),
    document.querySelector('[data-step-indicator="3"]')
  ];

  // Step 1 controls
  var ownerModeRadios = form.querySelectorAll('input[name="owner_mode"]');
  var existingOwnerBox = document.getElementById('existingOwnerBox');
  var newOwnerBox = document.getElementById('newOwnerBox');
  var existingOwnerSel = document.getElementById('srExistingOwner');
  var ownerCard = document.getElementById('srOwnerCard');
  var ownerNameIn = document.getElementById('srOwnerName');
  var ownerNicIn = document.getElementById('srOwnerNic');
  var ownerContactIn = document.getElementById('srOwnerContact');
  var ownerContact2In = document.getElementById('srOwnerContact2');
  var ownerAddressIn = document.getElementById('srOwnerAddress');

  // Step 2 controls
  var driverModeCard = document.getElementById('driverModeCard');
  var driverModeRadios = form.querySelectorAll('input[name="driver_mode"]');
  var existingDriverBox = document.getElementById('existingDriverBox');
  var newDriverBox = document.getElementById('newDriverBox');
  var existingDriverSel = document.getElementById('srExistingDriver');
  var driverCard = document.getElementById('srDriverCard');
  var driverNameIn = document.getElementById('srDriverName');
  var driverNicIn = document.getElementById('srDriverNic');
  var driverContactIn = document.getElementById('srDriverContact');
  var driverContact2In = document.getElementById('srDriverContact2');
  var driverAddressIn = document.getElementById('srDriverAddress');
  var btnCopyOwner = document.getElementById('btnCopyOwnerToDriver');

  // Step 3 controls
  var plateIn = document.getElementById('srPlate');
  var vehicleTypeSel = document.getElementById('srVehicleTypeId');
  var areaSel = document.getElementById('srArea');
  var regDateIn = document.getElementById('srRegDate');
  var turnNameIn = document.getElementById('srTurnName');

  // Summaries & footer navigation buttons
  var sumOwnerStep2 = document.getElementById('sumOwnerStep2');
  var sumOwnerStep3 = document.getElementById('sumOwnerStep3');
  var sumDriverStep3 = document.getElementById('sumDriverStep3');
  var btnNextToStep2 = document.getElementById('btnNextToStep2');
  var btnBackToStep1 = document.getElementById('btnBackToStep1');
  var btnNextToStep3 = document.getElementById('btnNextToStep3');
  var btnBackToStep2 = document.getElementById('btnBackToStep2');
  var btnSubmitWizard = document.getElementById('btnSubmitWizard');

  function showError(msg) {
    if (!wizardError) return;
    if (msg) {
      wizardError.textContent = msg;
      wizardError.hidden = false;
      if (wizardModalBody) wizardModalBody.scrollTo({ top: 0, behavior: 'smooth' });
    } else {
      wizardError.textContent = '';
      wizardError.hidden = true;
    }
  }

  function getOwnerMode() {
    var mode = 'new';
    ownerModeRadios.forEach(function (r) {
      if (r.type === 'radio' && r.checked) mode = r.value;
      else if (r.type === 'hidden') mode = r.value;
    });
    return mode;
  }

  function getDriverMode() {
    if (getOwnerMode() === 'new') return 'new';
    var mode = 'new';
    driverModeRadios.forEach(function (r) {
      if (r.checked) mode = r.value;
    });
    return mode;
  }

  function syncRadioCards(radios) {
    radios.forEach(function (r) {
      if (r.type !== 'radio') return;
      var card = r.closest('.type-card');
      if (card) card.classList.toggle('on', r.checked);
    });
  }

  function syncIdCard(sel, card, label) {
    if (!sel || !card) return;
    var opt = sel.options[sel.selectedIndex];
    var span = card.querySelector('span');
    if (opt && opt.value) {
      card.classList.add('set');
      if (span) span.textContent = label + ': #' + opt.value + (opt.dataset.nic ? ' · ' + opt.dataset.nic : '');
    } else {
      card.classList.remove('set');
      if (span) span.textContent = label + ': —';
    }
  }

  function filterExistingDrivers() {
    if (!existingOwnerSel || !existingDriverSel) return;
    var ownerId = existingOwnerSel.value || '';
    var matchCount = 0;
    Array.prototype.forEach.call(existingDriverSel.options, function (opt) {
      if (!opt.value) return;
      var ok = ownerId !== '' && opt.dataset.ownerId === ownerId;
      opt.hidden = !ok;
      opt.disabled = !ok;
      if (ok) matchCount++;
    });

    var currentOpt = existingDriverSel.options[existingDriverSel.selectedIndex];
    if (currentOpt && currentOpt.disabled) {
      existingDriverSel.value = '';
    }
    var placeholder = existingDriverSel.options[0];
    if (placeholder && !placeholder.value) {
      placeholder.textContent = matchCount > 0
        ? 'Select driver (' + matchCount + ' available)...'
        : 'No existing drivers under this owner';
    }
    syncIdCard(existingDriverSel, driverCard, 'Driver ID');
  }

  function syncModes() {
    syncRadioCards(ownerModeRadios);
    syncRadioCards(driverModeRadios);

    var oMode = getOwnerMode();
    if (existingOwnerBox) existingOwnerBox.hidden = oMode !== 'existing';
    if (newOwnerBox) newOwnerBox.hidden = oMode === 'existing';

    if (driverModeCard) driverModeCard.hidden = oMode !== 'existing';
    if (oMode === 'new') {
      driverModeRadios.forEach(function (r) {
        if (r.value === 'new') r.checked = true;
      });
      syncRadioCards(driverModeRadios);
    }

    var dMode = getDriverMode();
    if (existingDriverBox) existingDriverBox.hidden = dMode !== 'existing';
    if (newDriverBox) newDriverBox.hidden = dMode === 'existing';

    if (btnCopyOwner) btnCopyOwner.hidden = oMode !== 'new';
    filterExistingDrivers();
  }

  function getOwnerSummaryText() {
    if (getOwnerMode() === 'existing' && existingOwnerSel) {
      var opt = existingOwnerSel.options[existingOwnerSel.selectedIndex];
      if (opt && opt.value) {
        return (opt.dataset.name || opt.textContent) + ' (#' + opt.value + (opt.dataset.nic ? ' · ' + opt.dataset.nic : '') + ')';
      }
      return '—';
    }
    var n = (ownerNameIn ? ownerNameIn.value.trim() : '');
    var nic = (ownerNicIn ? ownerNicIn.value.trim().toUpperCase() : '');
    return n ? (n + (nic ? ' · ' + nic : '') + ' (New)') : '—';
  }

  function getDriverSummaryText() {
    if (getDriverMode() === 'existing' && existingDriverSel) {
      var opt = existingDriverSel.options[existingDriverSel.selectedIndex];
      if (opt && opt.value) {
        return (opt.dataset.name || opt.textContent) + ' (#' + opt.value + (opt.dataset.nic ? ' · ' + opt.dataset.nic : '') + ')';
      }
      return '—';
    }
    var n = (driverNameIn ? driverNameIn.value.trim() : '');
    var nic = (driverNicIn ? driverNicIn.value.trim().toUpperCase() : '');
    return n ? (n + (nic ? ' · ' + nic : '') + ' (New)') : '—';
  }

  function validateStep1() {
    showError('');
    if (getOwnerMode() === 'existing') {
      if (!existingOwnerSel || !existingOwnerSel.value) {
        showError('Step 1: Please select an existing owner.');
        if (existingOwnerSel) existingOwnerSel.focus();
        return false;
      }
      return true;
    }
    if (!ownerNameIn.value.trim()) { showError('Step 1: Enter Owner Full Name.'); ownerNameIn.focus(); return false; }
    if (!ownerNicIn.value.trim()) { showError('Step 1: Enter Owner NIC Number.'); ownerNicIn.focus(); return false; }
    if (!ownerContactIn.value.trim()) { showError('Step 1: Enter Owner Primary Contact.'); ownerContactIn.focus(); return false; }
    if (!ownerAddressIn.value.trim()) { showError('Step 1: Enter Owner Address.'); ownerAddressIn.focus(); return false; }
    return true;
  }

  function validateStep2() {
    showError('');
    if (getDriverMode() === 'existing') {
      if (!existingDriverSel || !existingDriverSel.value) {
        showError('Step 2: Please select an existing driver (or switch to Register New Driver).');
        if (existingDriverSel) existingDriverSel.focus();
        return false;
      }
      return true;
    }
    if (!driverNameIn.value.trim()) { showError('Step 2: Enter Driver Full Name.'); driverNameIn.focus(); return false; }
    if (!driverNicIn.value.trim()) { showError('Step 2: Enter Driver NIC Number.'); driverNicIn.focus(); return false; }
    if (!driverContactIn.value.trim()) { showError('Step 2: Enter Driver Primary Contact.'); driverContactIn.focus(); return false; }
    if (!driverAddressIn.value.trim()) { showError('Step 2: Enter Driver Address.'); driverAddressIn.focus(); return false; }
    return true;
  }

  function validateStep3() {
    showError('');
    if (!turnNameIn.value.trim()) { showError('Step 3: Enter a Turn Name for the auto-assigned Turn Number.'); turnNameIn.focus(); return false; }
    if (!plateIn.value.trim()) { showError('Step 3: Enter Vehicle Registration Number.'); plateIn.focus(); return false; }
    if (!vehicleTypeSel.value) { showError('Step 3: Select Vehicle Capacity.'); vehicleTypeSel.focus(); return false; }
    if (!areaSel.value) { showError('Step 3: Select Area (R / D).'); areaSel.focus(); return false; }
    if (!regDateIn.value) { showError('Step 3: Select Registration Date.'); regDateIn.focus(); return false; }
    return true;
  }

  function showStep(step) {
    showError('');
    panes.forEach(function (pane, idx) {
      if (!pane) return;
      var active = (idx + 1) === step;
      pane.hidden = !active;
      pane.style.display = active ? 'flex' : 'none';
    });
    indicators.forEach(function (ind, idx) {
      if (!ind) return;
      var n = idx + 1;
      ind.classList.toggle('active', n === step);
      ind.classList.toggle('done', n < step);
    });

    if (btnCancelWizard) btnCancelWizard.hidden = step !== 1;
    if (btnBackToStep1) btnBackToStep1.hidden = step !== 2;
    if (btnBackToStep2) btnBackToStep2.hidden = step !== 3;
    if (btnNextToStep2) btnNextToStep2.hidden = step !== 1;
    if (btnNextToStep3) btnNextToStep3.hidden = step !== 2;
    if (btnSubmitWizard) btnSubmitWizard.hidden = step !== 3;

    if (sumOwnerStep2) sumOwnerStep2.textContent = getOwnerSummaryText();
    if (sumOwnerStep3) sumOwnerStep3.textContent = getOwnerSummaryText();
    if (sumDriverStep3) sumDriverStep3.textContent = getDriverSummaryText();
    if (wizardModalBody) wizardModalBody.scrollTo({ top: 0, behavior: 'smooth' });
  }

  // Open / close wizard modal
  if (btnOpenWizard) {
    btnOpenWizard.addEventListener('click', function () {
      showStep(1);
      openModal(wizardModal);
    });
  }
  if (btnCloseWizard) {
    btnCloseWizard.addEventListener('click', function () { closeModal(wizardModal); });
  }
  if (btnCancelWizard) {
    btnCancelWizard.addEventListener('click', function () { closeModal(wizardModal); });
  }

  // Wizard field listeners
  ownerModeRadios.forEach(function (r) {
    if (r.type === 'radio') r.addEventListener('change', syncModes);
  });
  driverModeRadios.forEach(function (r) {
    r.addEventListener('change', syncModes);
  });
  if (existingOwnerSel) {
    existingOwnerSel.addEventListener('change', function () {
      syncIdCard(existingOwnerSel, ownerCard, 'Owner ID');
      filterExistingDrivers();
    });
    syncIdCard(existingOwnerSel, ownerCard, 'Owner ID');
  }
  if (existingDriverSel) {
    existingDriverSel.addEventListener('change', function () {
      syncIdCard(existingDriverSel, driverCard, 'Driver ID');
    });
  }

  if (btnCopyOwner) {
    btnCopyOwner.addEventListener('click', function () {
      if (driverNameIn && ownerNameIn) driverNameIn.value = ownerNameIn.value;
      if (driverNicIn && ownerNicIn) driverNicIn.value = ownerNicIn.value;
      if (driverContactIn && ownerContactIn) driverContactIn.value = ownerContactIn.value;
      if (driverContact2In && ownerContact2In) driverContact2In.value = ownerContact2In.value;
      if (driverAddressIn && ownerAddressIn) driverAddressIn.value = ownerAddressIn.value;
    });
  }

  if (btnNextToStep2) {
    btnNextToStep2.addEventListener('click', function () {
      if (validateStep1()) showStep(2);
    });
  }
  if (btnBackToStep1) {
    btnBackToStep1.addEventListener('click', function () { showStep(1); });
  }
  if (btnNextToStep3) {
    btnNextToStep3.addEventListener('click', function () {
      if (validateStep2()) showStep(3);
    });
  }
  if (btnBackToStep2) {
    btnBackToStep2.addEventListener('click', function () { showStep(2); });
  }

  form.addEventListener('submit', function (e) {
    if (!validateStep1()) { e.preventDefault(); showStep(1); return; }
    if (!validateStep2()) { e.preventDefault(); showStep(2); return; }
    if (!validateStep3()) { e.preventDefault(); showStep(3); return; }
  });

  syncModes();
  showStep(1);
})();
