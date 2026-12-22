(function () {
  'use strict';

  // ---------- Modal Helpers ----------
  var wizardModal = document.getElementById('wizardModal');
  var wizardModalBody = document.getElementById('wizardModalBody');
  var viewDetailModal = document.getElementById('viewDetailModal');
  var suspendModal = document.getElementById('suspendModal');
  var editRegModal = document.getElementById('editRegModal');

  function syncBodyModalState() {
    var anyOpen = [wizardModal, viewDetailModal, editRegModal, suspendModal].some(function (m) {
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

  [wizardModal, viewDetailModal, editRegModal, suspendModal].forEach(function (modal) {
    if (!modal) return;
    modal.addEventListener('click', function (e) {
      if (e.target === modal) closeModal(modal);
    });
  });

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if (suspendModal && !suspendModal.hidden) { closeModal(suspendModal); return; }
    if (editRegModal && !editRegModal.hidden) { closeModal(editRegModal); return; }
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

  var currentViewId = '';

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
    var hasTurn = Number(rec.turn_id || 0) > 0 && String(rec.turn_code || '').trim() !== '' && String(rec.turn_code || '').trim() !== '—';
    if (turnChip) {
      var turnCode = String(rec.turn_code || '').trim();
      var turnName = String(rec.turn_name || '').trim();
      var turnLabel = turnName && turnName.toUpperCase() !== turnCode.toUpperCase()
        ? turnCode + ' · ' + turnName
        : turnCode;
      turnChip.textContent = hasTurn ? turnLabel : 'No Turn';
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
    setText('vdVehTurnCode', hasTurn ? rec.turn_code : 'Unassigned');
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
    setText('vdVehRfid', rec.rfid_uid, 'Not Assigned');
    currentViewId = String(rec.id || '');

    var detailBody = viewDetailModal ? viewDetailModal.querySelector('.modal-body') : null;
    if (detailBody) detailBody.scrollTop = 0;

    openModal(viewDetailModal);
  });

  // ---------- Edit Registration Pop-up Modal ----------
  var editForm = document.getElementById('editRegForm');
  var editError = document.getElementById('editRegError');

  function setVal(id, val) {
    var el = document.getElementById(id);
    if (el) el.value = (val === null || val === undefined) ? '' : String(val);
  }

  // Phone shown in form without the +94 prefix box; strip a leading "+94" for editing.
  function phoneForEdit(v) {
    var s = String(v || '').trim();
    if (s === '' || s === '—') return '';
    return s.replace(/^\+94\s*/, '');
  }

  function showEditError(msg, input) {
    if (!editError) return false;
    editError.textContent = msg;
    editError.hidden = false;
    var body = document.getElementById('editRegBody');
    if (body) body.scrollTo({ top: 0, behavior: 'smooth' });
    if (input) input.focus();
    return false;
  }

  function openEditModal(id) {
    var rec = regMap[String(id || '')];
    if (!rec || !editForm) return;
    var owner = rec.owner || {};
    var driver = rec.driver || {};

    if (editError) { editError.hidden = true; editError.textContent = ''; }
    setText('editRegTitle', 'Edit Registration · ' + (rec.plate || ''), 'Edit Registration');
    setVal('erVehicleId', rec.id);

    setVal('erOwnerName', owner.name);
    setVal('erOwnerNic', '');
    var erOwnerNicEl = document.getElementById('erOwnerNic');
    if (erOwnerNicEl) {
      erOwnerNicEl.placeholder = (owner.nic && owner.nic !== '—')
        ? ('Current: ' + owner.nic + ' (leave blank to keep)')
        : 'Leave blank to keep current NIC';
    }
    setVal('erOwnerStatus', owner.status_key || 'active');
    setVal('erOwnerContact', phoneForEdit(owner.contact));
    setVal('erOwnerContact2', phoneForEdit(owner.contact2));
    setVal('erOwnerAddress', owner.address === '—' ? '' : owner.address);
    setVal('erOwnerRemark', owner.remark);

    setVal('erDriverName', driver.name);
    setVal('erDriverNic', '');
    var erDriverNicEl = document.getElementById('erDriverNic');
    if (erDriverNicEl) {
      erDriverNicEl.placeholder = (driver.nic && driver.nic !== '—')
        ? ('Current: ' + driver.nic + ' (leave blank to keep)')
        : 'Leave blank to keep current NIC';
    }
    setVal('erDriverStatus', driver.status_key || 'active');
    setVal('erDriverContact', phoneForEdit(driver.contact));
    setVal('erDriverContact2', phoneForEdit(driver.contact2));
    setVal('erDriverAddress', driver.address === '—' ? '' : driver.address);
    setVal('erDriverRemark', driver.remark);

    var hasTurn = Number(rec.turn_id || 0) > 0 && String(rec.turn_code || '').trim() !== '' && String(rec.turn_code || '').trim() !== '—';
    setVal('erTurnCode', hasTurn ? rec.turn_code : 'Unassigned');
    setVal('erTurnName', hasTurn ? rec.turn_name : '');
    var turnNameEl = document.getElementById('erTurnName');
    if (turnNameEl) turnNameEl.disabled = !hasTurn;
    setVal('erPlate', rec.plate);
    setVal('erRfid', rec.rfid_uid);
    setVal('erTypeId', rec.vehicle_type_id || '');
    setVal('erAcType', rec.actype || 'AC');
    setVal('erArea', rec.area || '');
    setVal('erVehicleStatus', rec.status_key || 'active');
    setVal('erRegDate', rec.registration_date_raw);
    setVal('erExpDate', rec.expiry_date_raw);
    setVal('erRemark', rec.remark);

    var body = document.getElementById('editRegBody');
    if (body) body.scrollTop = 0;
    closeModal(viewDetailModal);
    openModal(editRegModal);
  }

  document.addEventListener('click', function (e) {
    var editBtn = e.target.closest('[data-edit-reg]');
    if (editBtn) { openEditModal(editBtn.dataset.editReg); return; }
    if (e.target.closest('#btnViewToEdit')) openEditModal(currentViewId);
  });

  if (editForm) {
    editForm.addEventListener('submit', function (e) {
      var v = function (id) { var el = document.getElementById(id); return el ? el.value.trim() : ''; };
      var f = function (id) { return document.getElementById(id); };
      var bad = null;
      if (!v('erOwnerName') || !isValidName(v('erOwnerName'))) bad = ['Owner: enter a valid Full Name.', f('erOwnerName')];
      else if (v('erOwnerNic') && !isValidNic(v('erOwnerNic'))) bad = ['Owner: NIC must be 9 digits + V/X or 12 digits.', f('erOwnerNic')];
      else if (!isValidPhone(v('erOwnerContact'))) bad = ['Owner: enter a valid Primary Contact.', f('erOwnerContact')];
      else if (v('erOwnerContact2') && !isValidPhone(v('erOwnerContact2'))) bad = ['Owner: Secondary Contact is not valid.', f('erOwnerContact2')];
      else if (!v('erOwnerAddress')) bad = ['Owner: enter Address.', f('erOwnerAddress')];
      else if (v('erOwnerStatus') === 'suspended' && !v('erOwnerRemark')) bad = ['Owner: enter a suspension reason in Remark.', f('erOwnerRemark')];
      else if (!v('erDriverName') || !isValidName(v('erDriverName'))) bad = ['Driver: enter a valid Full Name.', f('erDriverName')];
      else if (v('erDriverNic') && !isValidNic(v('erDriverNic'))) bad = ['Driver: NIC must be 9 digits + V/X or 12 digits.', f('erDriverNic')];
      else if (!isValidPhone(v('erDriverContact'))) bad = ['Driver: enter a valid Primary Contact.', f('erDriverContact')];
      else if (v('erDriverContact2') && !isValidPhone(v('erDriverContact2'))) bad = ['Driver: Secondary Contact is not valid.', f('erDriverContact2')];
      else if (!v('erDriverAddress')) bad = ['Driver: enter Address.', f('erDriverAddress')];
      else if (v('erDriverStatus') === 'suspended' && !v('erDriverRemark')) bad = ['Driver: enter a suspension reason in Remark.', f('erDriverRemark')];
      else if (!v('erPlate')) bad = ['Vehicle: enter Registration Number.', f('erPlate')];
      else if (!v('erTypeId')) bad = ['Vehicle: select Vehicle Category.', f('erTypeId')];
      else if (!v('erArea')) bad = ['Vehicle: select Area (R / D).', f('erArea')];
      else if (v('erVehicleStatus') === 'suspended' && !v('erRemark')) bad = ['Vehicle: enter a suspension reason in Remark.', f('erRemark')];
      if (bad) { e.preventDefault(); showEditError(bad[0], bad[1]); }
    });
  }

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

  // Step 1 controls (Existing old-system owner vs New owner + Owner details)
  var nextNewTurnCode = form.dataset.nextNewTurn || 'TN0001';
  var regTypeRadios = Array.prototype.slice.call(form.querySelectorAll('input[name="owner_reg_type"]'));
  var regTypeCards = Array.prototype.slice.call(form.querySelectorAll('[data-reg-type-card]'));
  var existingTurnWrap = document.getElementById('existingTurnWrap');
  var newTurnPreviewWrap = document.getElementById('newTurnPreviewWrap');
  var turnNoIn = document.getElementById('srTurnNo');
  var ownerNameIn = document.getElementById('srOwnerName');
  var ownerNicIn = document.getElementById('srOwnerNic');
  var ownerContactIn = document.getElementById('srOwnerContact');
  var ownerContact2In = document.getElementById('srOwnerContact2');
  var ownerAddressIn = document.getElementById('srOwnerAddress');

  // Step 2 controls (always a new driver linked to the owner)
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
  var turnNoPreview = document.getElementById('srTurnNoPreview');
  var step3TurnBadge = document.getElementById('step3TurnBadge');
  var step3TurnHint = document.getElementById('step3TurnHint');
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

  // ---- Field format checks (same rules as OperatorController nameError / nicError / phoneError) ----
  function isValidName(value) {
    var v = String(value || '').trim();
    return v.length >= 2 && v.length <= 150 && /^[\p{L}][\p{L} .'\-]*$/u.test(v);
  }

  // Sri Lankan NIC: 9 digits + V/X (old) or 12 digits (new). Spaces ignored, case-insensitive.
  function isValidNic(value) {
    var v = String(value || '').replace(/\s+/g, '').toUpperCase();
    return /^(\d{9}[VX]|\d{12})$/.test(v);
  }

  // Mirrors formatSriLankaPhone(): "+..." kept as typed, otherwise leading zeros dropped and +94 added.
  function isValidPhone(value) {
    var v = String(value || '').trim();
    if (v === '') return false;
    var formatted = v.charAt(0) === '+' ? v : '+94 ' + v.replace(/^0+/, '');
    if (!/^\+[\d ]+$/.test(formatted)) return false;
    var digits = formatted.replace(/\D/g, '');
    return digits.indexOf('94') === 0
      ? digits.length === 11
      : digits.length >= 8 && digits.length <= 15;
  }

  function fail(msg, input) {
    showError(msg);
    if (input) input.focus();
    return false;
  }

  var NAME_HINT = ' Use letters only (spaces, dots, apostrophes and hyphens allowed).';
  var NIC_HINT = ' Use 9 digits followed by V (e.g. 881234567V) or 12 digits (e.g. 199012345678).';
  var PHONE_HINT = ' Enter a 9-digit number after +94 (digits only), e.g. 77 123 4567.';

  function selectedOwnerRegType() {
    for (var i = 0; i < regTypeRadios.length; i++) {
      if (regTypeRadios[i].checked) return regTypeRadios[i].value;
    }
    return '';
  }

  function normalizeOldTurnCode(raw) {
    return String(raw || '').trim().replace(/\s+/g, ' ').toUpperCase();
  }

  function isValidOldTurnCode(code) {
    if (!code || code.length > 20) return false;
    if (/^TN\d+$/i.test(code)) return false;
    return /^[A-Z0-9][A-Z0-9\-\/_. ]{0,19}$/.test(code);
  }

  function syncStep3TurnPreview() {
    var mode = selectedOwnerRegType();
    if (mode === 'existing') {
      var code = normalizeOldTurnCode(turnNoIn ? turnNoIn.value : '');
      if (turnNoPreview) turnNoPreview.value = code || 'Not entered';
      if (step3TurnBadge) step3TurnBadge.textContent = 'Old System (Legacy)';
      if (step3TurnHint) step3TurnHint.textContent = 'Old turn entered in Step 1 (saved as entered). Runs in the cycle before new TN turns.';
    } else if (mode === 'new') {
      if (turnNoPreview) turnNoPreview.value = nextNewTurnCode + ' (Auto)';
      if (step3TurnBadge) step3TurnBadge.textContent = 'New Owner (Auto TN)';
      if (step3TurnHint) step3TurnHint.textContent = 'Auto-assigned on save. Runs in the cycle after all old-system turns finish.';
    } else {
      if (turnNoPreview) turnNoPreview.value = '—';
      if (step3TurnBadge) step3TurnBadge.textContent = 'Select in Step 1';
      if (step3TurnHint) step3TurnHint.textContent = 'Go back to Step 1 to choose Existing Owner or New Owner.';
    }
  }

  function syncOwnerRegTypeUi(shouldFocus) {
    var mode = selectedOwnerRegType();
    regTypeCards.forEach(function (card) {
      card.classList.toggle('on', card.dataset.regTypeCard === mode);
    });
    if (existingTurnWrap) existingTurnWrap.hidden = mode !== 'existing';
    if (newTurnPreviewWrap) newTurnPreviewWrap.hidden = mode !== 'new';
    if (turnNoIn) {
      turnNoIn.disabled = mode !== 'existing';
      if (mode === 'new') {
        turnNoIn.value = '';
      } else if (mode === 'existing' && shouldFocus) {
        setTimeout(function () { turnNoIn.focus(); }, 20);
      }
    }
    syncStep3TurnPreview();
  }

  function getOwnerSummaryText() {
    var n = (ownerNameIn ? ownerNameIn.value.trim() : '');
    var nic = (ownerNicIn ? ownerNicIn.value.trim().toUpperCase() : '');
    var mode = selectedOwnerRegType();
    var tag = '';
    if (mode === 'existing') {
      var code = normalizeOldTurnCode(turnNoIn ? turnNoIn.value : '');
      tag = ' (Existing · ' + (code || 'Old Turn') + ')';
    } else if (mode === 'new') {
      tag = ' (New · Auto ' + nextNewTurnCode + ')';
    }
    return n ? (n + (nic ? ' · ' + nic : '') + tag) : '—';
  }

  function getDriverSummaryText() {
    var n = (driverNameIn ? driverNameIn.value.trim() : '');
    var nic = (driverNicIn ? driverNicIn.value.trim().toUpperCase() : '');
    return n ? (n + (nic ? ' · ' + nic : '') + ' (New)') : '—';
  }

  // Validate required old-system turn number (any legacy format 1–20 chars, except reserved TN<digits>).
  function turnNoProblem() {
    var code = normalizeOldTurnCode(turnNoIn ? turnNoIn.value : '');
    if (code === '') return 'Enter the Existing Owner\'s Old Turn Number.';
    if (/^TN\d+$/i.test(code)) {
      return 'TN numbers (e.g. TN0001) are reserved for New Owners. Enter the old system turn number.';
    }
    if (!isValidOldTurnCode(code)) {
      return 'Old Turn Number must be 1–20 characters (letters, numbers, -, /, _, ., or space).';
    }
    var holder = Object.keys(regMap).map(function (k) { return regMap[k]; }).filter(function (r) {
      return normalizeOldTurnCode(r.turn_code) === code;
    })[0];
    return holder
      ? 'Old Turn ' + holder.turn_code + ' is already assigned to vehicle ' + holder.plate + '.'
      : '';
  }

  function validateStep1() {
    showError('');
    var mode = selectedOwnerRegType();
    if (mode !== 'existing' && mode !== 'new') {
      return fail('Step 1: Select whether this is an Existing Owner (Old System) or a New Owner.', document.getElementById('srOwnerTypeExisting'));
    }
    if (mode === 'existing') {
      var tp = turnNoProblem();
      if (tp) return fail('Step 1: ' + tp, turnNoIn);
    }
    if (!ownerNameIn.value.trim()) return fail('Step 1: Enter Owner Full Name.', ownerNameIn);
    if (!isValidName(ownerNameIn.value)) return fail('Step 1: Owner Full Name is not valid.' + NAME_HINT, ownerNameIn);
    if (!ownerNicIn.value.trim()) return fail('Step 1: Enter Owner NIC Number.', ownerNicIn);
    if (!isValidNic(ownerNicIn.value)) return fail('Step 1: Owner NIC Number is not valid.' + NIC_HINT, ownerNicIn);
    if (!ownerContactIn.value.trim()) return fail('Step 1: Enter Owner Primary Contact.', ownerContactIn);
    if (!isValidPhone(ownerContactIn.value)) return fail('Step 1: Owner Primary Contact is not valid.' + PHONE_HINT, ownerContactIn);
    if (ownerContact2In && ownerContact2In.value.trim() && !isValidPhone(ownerContact2In.value)) {
      return fail('Step 1: Owner Secondary Contact is not valid.' + PHONE_HINT, ownerContact2In);
    }
    if (!ownerAddressIn.value.trim()) return fail('Step 1: Enter Owner Address.', ownerAddressIn);
    return true;
  }

  function validateStep2() {
    showError('');
    if (!driverNameIn.value.trim()) return fail('Step 2: Enter Driver Full Name.', driverNameIn);
    if (!isValidName(driverNameIn.value)) return fail('Step 2: Driver Full Name is not valid.' + NAME_HINT, driverNameIn);
    if (!driverNicIn.value.trim()) return fail('Step 2: Enter Driver NIC Number.', driverNicIn);
    if (!isValidNic(driverNicIn.value)) return fail('Step 2: Driver NIC Number is not valid.' + NIC_HINT, driverNicIn);
    if (!driverContactIn.value.trim()) return fail('Step 2: Enter Driver Primary Contact.', driverContactIn);
    if (!isValidPhone(driverContactIn.value)) return fail('Step 2: Driver Primary Contact is not valid.' + PHONE_HINT, driverContactIn);
    if (driverContact2In && driverContact2In.value.trim() && !isValidPhone(driverContact2In.value)) {
      return fail('Step 2: Driver Secondary Contact is not valid.' + PHONE_HINT, driverContact2In);
    }
    if (!driverAddressIn.value.trim()) return fail('Step 2: Enter Driver Address.', driverAddressIn);
    return true;
  }

  function validateStep3() {
    showError('');
    if (!turnNameIn.value.trim()) { showError('Step 3: Enter a Turn Name.'); turnNameIn.focus(); return false; }
    if (!plateIn.value.trim()) { showError('Step 3: Enter Vehicle Registration Number.'); plateIn.focus(); return false; }
    if (!vehicleTypeSel.value) { showError('Step 3: Select Vehicle Category.'); vehicleTypeSel.focus(); return false; }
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
    syncStep3TurnPreview();
    if (wizardModalBody) wizardModalBody.scrollTo({ top: 0, behavior: 'smooth' });
  }

  // Owner Registration Type (Existing old-system vs New owner) listeners
  regTypeRadios.forEach(function (radio) {
    radio.addEventListener('change', function () {
      showError('');
      syncOwnerRegTypeUi(true);
    });
  });
  if (turnNoIn) {
    turnNoIn.addEventListener('input', syncStep3TurnPreview);
  }

  // Open / close wizard modal
  if (btnOpenWizard) {
    btnOpenWizard.addEventListener('click', function () {
      syncOwnerRegTypeUi(false);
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

    if (btnSubmitWizard) {
      btnSubmitWizard.disabled = true;
      btnSubmitWizard.textContent = 'Submitting...';
    }
  });

  syncOwnerRegTypeUi(false);
  showStep(1);
})();
