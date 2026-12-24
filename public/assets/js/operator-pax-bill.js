(function () {
  'use strict';

  // =========================================================================
  // 0. Printable bill page (/operator/bills/{id})
  // =========================================================================
  var printBtn = document.getElementById('btnPrintBill');
  if (printBtn) {
    printBtn.addEventListener('click', function () { window.print(); });
    if (printBtn.dataset.autoprint === '1') {
      window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });
    }
  }

  var cancelModal = document.getElementById('cancelBillModal');
  var btnOpenCancel = document.getElementById('btnOpenCancelBill');
  if (cancelModal && btnOpenCancel) {
    var cancelReason = document.getElementById('cancelBillReason');
    var closeCancel = function () {
      cancelModal.hidden = true;
      cancelModal.classList.remove('open');
      document.body.style.overflow = '';
    };
    btnOpenCancel.addEventListener('click', function () {
      cancelModal.hidden = false;
      cancelModal.classList.add('open');
      document.body.style.overflow = 'hidden';
      if (cancelReason) setTimeout(function () { cancelReason.focus(); }, 30);
    });
    cancelModal.addEventListener('click', function (ev) {
      if (ev.target === cancelModal || ev.target.closest('[data-close-cancel-bill]')) closeCancel();
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && !cancelModal.hidden) closeCancel();
    });
  }

  // =========================================================================
  // 1. Bills table: live search
  // =========================================================================
  var table = document.getElementById('pbTable');
  var filter = document.getElementById('pbFilter');
  var emptyMsg = document.getElementById('pbEmpty');
  if (table && filter) {
    var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr'));
    filter.addEventListener('input', function () {
      var q = (filter.value || '').trim().toLowerCase();
      var shown = 0;
      rows.forEach(function (row) {
        var hit = q === '' || (row.dataset.search || '').indexOf(q) !== -1;
        row.hidden = !hit;
        if (hit) shown++;
      });
      if (emptyMsg) emptyMsg.hidden = shown > 0;
    });
  }

  // =========================================================================
  // 2. Create PAX Bill pop-up
  // =========================================================================
  var modal = document.getElementById('paxModal');
  var app = document.getElementById('paxBillApp');
  if (!modal || !app) return;

  var csrf = app.dataset.csrf || '';
  var storeUrl = app.dataset.storeUrl || '';
  var nextUrl = app.dataset.nextUrl || '';
  var F3 = parseFloat(app.dataset.f3) || 0;
  var DROP = parseFloat(app.dataset.drop) || 0;
  var MILE = parseFloat(app.dataset.mile) || 0;
  var MAX_PAX = parseInt(app.dataset.maxPassengers, 10) || 8;
  var nextVehicle = null;
  var normalVehicle = null;
  var isSpecialDispatch = false;
  var nextVehicleMessage = null;
  var previewSeq = 0;
  var previewDebounce = null;
  try {
    nextVehicle = app.dataset.nextVehicle ? JSON.parse(app.dataset.nextVehicle) : null;
    normalVehicle = nextVehicle;
  } catch (err) {
    nextVehicle = null;
    normalVehicle = null;
  }

  var $ = function (id) { return document.getElementById(id); };
  var destination = $('pbDestination');
  var nextBar = $('pbNextBar');
  var nextLabel = $('pbNextLabel');
  var nextText = $('pbNextVehicleText');
  var nextChips = $('pbNextVehicleChips');
  var nextNote = $('pbNextNote');
  var specialRequest = $('pbSpecialRequest');
  var acType = $('pbAc');
  var capacity = $('pbCapacity');
  var capacityHint = $('pbCapacityHint');
  var billType = $('pbBillType');
  var drops = $('pbDrops');
  var miles = $('pbMiles');
  var bags = $('pbBags');
  var remarks = $('pbRemarks');
  var paxList = $('pbPaxList');
  var paxCount = $('pbPaxCount');
  var btnAddPax = $('btnAddPax');
  var errorBox = $('pbError');
  var totalEl = $('pbTotal');
  var breakdownEl = $('pbBreakdown');
  var formBody = $('paxFormBody');
  var successBody = $('paxSuccess');
  var foot = $('paxFoot');
  var btnIssue = $('btnIssueBill');
  var issuedAny = false;

  function money(n) {
    return 'LKR ' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function validCap(cap) {
    var c = String(cap || '').toUpperCase().trim();
    return ['F0', 'F1', 'F2', 'F3'].indexOf(c) !== -1 ? c : 'F0';
  }

  function makeChip(text, cls) {
    var span = document.createElement('span');
    span.className = 'chip ' + cls;
    span.textContent = text;
    return span;
  }

  function renderNextVehicle() {
    if (!nextBar || !nextText || !nextChips) return;
    var isSpecialChecked = Boolean(specialRequest && specialRequest.checked);
    var highlightSpecial = isSpecialChecked || isSpecialDispatch;

    nextBar.classList.toggle('is-empty', !nextVehicle);
    nextBar.classList.toggle('is-special', highlightSpecial && Boolean(nextVehicle));
    nextChips.innerHTML = '';

    if (nextLabel) {
      if (isSpecialChecked) {
        nextLabel.textContent = 'Selected Special Request Vehicle (' + validCap(capacity.value) + ' · ' + acType.value + ')';
      } else if (isSpecialDispatch) {
        nextLabel.textContent = 'Selected Vehicle (' + acType.value + ' Match)';
      } else {
        nextLabel.textContent = 'Next Turn Vehicle';
      }
    }

    if (nextVehicle) {
      var turnNo = nextVehicle.turn_no || '';
      var regNo = nextVehicle.registration_no || '';
      nextText.textContent = turnNo && regNo ? (turnNo + ' · ' + regNo) : (turnNo || regNo || 'Next vehicle');
      if (nextVehicle.type_name) {
        nextChips.appendChild(makeChip(nextVehicle.type_name, 'muted'));
      }
      nextChips.appendChild(makeChip(validCap(nextVehicle.capacity), 'pax'));
      if (nextVehicle.actype) {
        nextChips.appendChild(makeChip(nextVehicle.actype, 'reg'));
      }
      if (nextVehicle.remaining_cap !== null && nextVehicle.remaining_cap !== undefined) {
        nextChips.appendChild(makeChip('Rem: LKR ' + Math.round(Number(nextVehicle.remaining_cap)).toLocaleString('en-US'), 'done'));
      }
    } else {
      nextText.textContent = nextVehicleMessage || 'No active vehicle available in queue';
    }

    if (nextNote) {
      var noteText = '';
      if (nextVehicle && isSpecialDispatch && normalVehicle && Number(normalVehicle.vehicle_id) !== Number(nextVehicle.vehicle_id)) {
        noteText = 'Skips normal front turn ' + (normalVehicle.turn_no || '') + ' (' + validCap(normalVehicle.capacity) + ' · ' + (normalVehicle.actype || '') + ')';
      } else if (nextVehicle && isSpecialChecked && !isSpecialDispatch) {
        noteText = 'Matches the next normal turn in queue (no skip needed)';
      } else if (!nextVehicle && normalVehicle && (isSpecialChecked || isSpecialDispatch)) {
        noteText = 'Normal front turn in queue: ' + (normalVehicle.turn_no || '') + ' (' + validCap(normalVehicle.capacity) + ' · ' + (normalVehicle.actype || '') + ')';
      }
      nextNote.textContent = noteText;
      nextNote.hidden = !noteText;
    }
  }

  function syncCapacityLock(shouldFetch) {
    var isSpecial = Boolean(specialRequest && specialRequest.checked);
    capacity.disabled = !isSpecial;
    if (!isSpecial) {
      var refVeh = nextVehicle || normalVehicle;
      capacity.value = refVeh ? validCap(refVeh.capacity) : 'F0';
    }
    if (capacityHint) {
      if (isSpecial) {
        if (nextVehicle) {
          capacityHint.textContent = 'Special request enabled — selected ' + (nextVehicle.turn_no || 'vehicle') + ' (' + validCap(nextVehicle.capacity) + ' · ' + (nextVehicle.actype || '') + ').';
        } else {
          capacityHint.textContent = nextVehicleMessage || 'Special request enabled — choose another category or taxi type.';
        }
      } else if (nextVehicle) {
        capacityHint.textContent = 'Auto-set from ' + (nextVehicle.turn_no || 'next turn') + ' (' + validCap(nextVehicle.capacity) + '). Tick Special Request to change.';
      } else {
        capacityHint.textContent = 'No active vehicle in queue. Tick Special Request to choose a category.';
      }
    }
    renderNextVehicle();
    recalc();
    if (shouldFetch) {
      refreshNextVehicle(false);
    }
  }

  function currentPreviewFare() {
    var opt = destination && destination.options[destination.selectedIndex];
    if (!opt || !opt.value) return 0;
    var price = parseFloat(opt.dataset.price) || 0;
    var acPrice = parseFloat(opt.dataset.acprice) || 0;
    var base = acType.value === 'AC' ? (acPrice > 0 ? acPrice : price) : price;
    var isSpecialReq = Boolean(specialRequest && specialRequest.checked);
    var f3 = (isSpecialReq && capacity.value === 'F3') ? F3 : 0;
    var d = Math.max(0, parseInt(drops.value, 10) || 0) * DROP;
    var m = Math.max(0, parseFloat(miles.value) || 0) * MILE;
    return Math.round((base + f3 + d + m) * 100) / 100;
  }

  function buildNextVehicleUrl() {
    if (!nextUrl) return '';
    var params = new URLSearchParams();
    params.set('special_request', (specialRequest && specialRequest.checked) ? '1' : '0');
    params.set('capacity', validCap(capacity.value));
    params.set('actype', acType.value || 'AC');
    var fare = currentPreviewFare();
    if (fare > 0) {
      params.set('fare', String(fare));
    }
    return nextUrl + (nextUrl.indexOf('?') === -1 ? '?' : '&') + params.toString();
  }

  function refreshNextVehicle(debounced) {
    if (!nextUrl) return;
    if (previewDebounce) {
      clearTimeout(previewDebounce);
      previewDebounce = null;
    }

    var run = function () {
      var reqId = ++previewSeq;
      var url = buildNextVehicleUrl();
      if (!url) return;
      if (nextBar) nextBar.classList.add('is-loading');

      fetch(url, {
        method: 'GET',
        headers: { 'Accept': 'application/json' },
        cache: 'no-store'
      })
        .then(function (res) {
          if (!res.ok) return null;
          return res.json();
        })
        .then(function (body) {
          if (reqId !== previewSeq) return;
          if (!body || !body.ok) return;
          nextVehicle = body.vehicle || null;
          if ('normalVehicle' in body) {
            normalVehicle = body.normalVehicle || null;
          } else {
            normalVehicle = nextVehicle;
          }
          isSpecialDispatch = Boolean(body.special);
          nextVehicleMessage = body.message || null;
          syncCapacityLock(false);
        })
        .catch(function () {
          // Keep the last known vehicle if offline/transient error
        })
        .finally(function () {
          if (reqId === previewSeq && nextBar) {
            nextBar.classList.remove('is-loading');
          }
        });
    };

    if (debounced) {
      previewDebounce = setTimeout(run, 150);
    } else {
      run();
    }
  }

  // ---- open / close -------------------------------------------------------
  function openModal() {
    showForm();
    modal.hidden = false;
    modal.classList.add('open');
    document.body.style.overflow = 'hidden';
    refreshNextVehicle();
    setTimeout(function () { destination.focus(); }, 30);
  }

  function closeModal() {
    if (issuedAny) {
      window.location.href = storeUrl || window.location.pathname;
      return;
    }
    modal.hidden = true;
    modal.classList.remove('open');
    document.body.style.overflow = '';
  }

  function showForm() {
    formBody.hidden = false;
    foot.hidden = false;
    successBody.hidden = true;
  }

  var btnOpen = $('btnOpenPaxModal');
  if (btnOpen) btnOpen.addEventListener('click', function () { resetForm(); openModal(); });
  $('btnClosePaxModal').addEventListener('click', closeModal);
  $('btnCancelPax').addEventListener('click', closeModal);
  $('btnIssueAnother').addEventListener('click', function () { resetForm(); showForm(); refreshNextVehicle(); destination.focus(); });
  modal.addEventListener('mousedown', function (ev) {
    if (ev.target === modal && successBody.hidden) closeModal();
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && !modal.hidden) closeModal();
  });

  // ---- passenger rows -----------------------------------------------------
  function makeInput(name, placeholder, label, maxlength) {
    var input = document.createElement('input');
    input.type = 'text';
    input.name = name;
    input.placeholder = placeholder;
    input.maxLength = maxlength;
    input.autocomplete = 'off';
    input.setAttribute('aria-label', label);
    return input;
  }

  var ID_HINT = 'NIC / passport number is not valid. Check it against the document. NIC: 9 digits + V or X, or 12 digits. Passport: 6-9 letters and digits.';

  function cleanId(value) {
    return value.replace(/[\s-]+/g, '').toUpperCase();
  }

  // Sri Lankan NIC or passport of any country; same rule as isValidNicOrPassport() on the server
  function isValidId(id) {
    return /^\d{2}(?!000|500)(?:[0-2]\d\d|3[0-5]\d|36[0-6]|[5-7]\d\d|8[0-5]\d|86[0-6])\d{4}[VX]$/.test(id) ||
      /^(?:19\d\d|20[0-2]\d)(?!000|500)(?:[0-2]\d\d|3[0-5]\d|36[0-6]|[5-7]\d\d|8[0-5]\d|86[0-6])\d{5}$/.test(id) ||
      /^(?!\d+[VX]$)(?=.*\d)[A-Z0-9]{6,9}$/.test(id) ||
      /^[CFGHJKLMNPRTVWXYZ]{9}$/.test(id);
  }

  function addPassenger(focus) {
    var rowsNow = paxList.children.length;
    if (rowsNow >= MAX_PAX) return;

    var row = document.createElement('div');
    row.className = 'pb-pax-row';

    var no = document.createElement('span');
    no.className = 'pb-no';

    var nameInput = makeInput('name', 'e.g. John Smith', 'Passenger full name', 100);
    var nicInput = makeInput('nic', 'e.g. 956123456V or P8812341', 'NIC or passport number', 20);
    nicInput.addEventListener('input', function () { nicInput.value = nicInput.value.toUpperCase(); });
    nicInput.addEventListener('change', function () {
      nicInput.value = cleanId(nicInput.value);
      var bad = nicInput.value !== '' && !isValidId(nicInput.value);
      nicInput.classList.toggle('bad', bad);
      if (bad) showError('Passenger ' + row.querySelector('.pb-no').textContent + ': ' + ID_HINT);
      else hideError();
    });

    [nameInput, nicInput].forEach(function (input) {
      input.addEventListener('input', function () { input.classList.remove('bad'); });
    });

    var remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'pb-remove';
    remove.setAttribute('aria-label', 'Remove passenger');
    remove.innerHTML = '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>';
    remove.addEventListener('click', function () {
      if (paxList.children.length <= 1) return;
      paxList.removeChild(row);
      renumber();
    });

    row.appendChild(no);
    row.appendChild(nameInput);
    row.appendChild(nicInput);
    row.appendChild(remove);
    paxList.appendChild(row);
    renumber();
    if (focus) nameInput.focus();
  }

  function renumber() {
    var list = paxList.children;
    for (var i = 0; i < list.length; i++) {
      list[i].querySelector('.pb-no').textContent = String(i + 1);
      list[i].querySelector('.pb-remove').disabled = list.length <= 1;
    }
    paxCount.textContent = list.length + (list.length === 1 ? ' Passenger' : ' Passengers');
    btnAddPax.disabled = list.length >= MAX_PAX;
  }

  btnAddPax.addEventListener('click', function () { addPassenger(true); });

  // Enter in a passenger name moves to NIC, Enter in NIC adds the next passenger
  paxList.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Enter' || ev.target.tagName !== 'INPUT') return;
    ev.preventDefault();
    var row = ev.target.closest('.pb-pax-row');
    if (ev.target.name === 'name') {
      row.querySelector('input[name="nic"]').focus();
    } else if (row === paxList.lastElementChild) {
      addPassenger(true);
    } else {
      row.nextElementSibling.querySelector('input[name="name"]').focus();
    }
  });

  // ---- fare preview (the server recalculates the real price) ---------------
  function recalc() {
    var opt = destination.options[destination.selectedIndex];
    if (!opt || !opt.value) {
      totalEl.textContent = 'LKR 0.00';
      breakdownEl.textContent = 'Select a destination to see the fare.';
      return 0;
    }
    var price = parseFloat(opt.dataset.price) || 0;
    var acPrice = parseFloat(opt.dataset.acprice) || 0;
    var base = acType.value === 'AC' ? (acPrice > 0 ? acPrice : price) : price;
    var isSpecialReq = Boolean(specialRequest && specialRequest.checked);
    var f3 = (isSpecialReq && capacity.value === 'F3') ? F3 : 0;
    var d = Math.max(0, parseInt(drops.value, 10) || 0) * DROP;
    var m = Math.max(0, parseFloat(miles.value) || 0) * MILE;
    var total = base + f3 + d + m;

    var parts = ['Fare ' + base.toLocaleString('en-US')];
    if (f3) parts.push('F3 +' + f3.toLocaleString('en-US'));
    if (d) parts.push('drops +' + d.toLocaleString('en-US'));
    if (m) parts.push('km +' + m.toLocaleString('en-US'));
    totalEl.textContent = money(total);
    breakdownEl.textContent = parts.join('  ·  ');
    return total;
  }

  [acType, capacity].forEach(function (el) {
    el.addEventListener('change', function () {
      recalc();
      refreshNextVehicle(false);
    });
  });
  destination.addEventListener('change', function () {
    recalc();
    refreshNextVehicle(false);
  });
  [drops, miles].forEach(function (el) {
    el.addEventListener('input', function () {
      recalc();
      refreshNextVehicle(true);
    });
    el.addEventListener('change', function () {
      recalc();
      refreshNextVehicle(false);
    });
  });
  if (specialRequest) {
    specialRequest.addEventListener('change', function () {
      syncCapacityLock(true);
    });
  }

  // ---- reset / validation ---------------------------------------------------
  function hideError() {
    errorBox.hidden = true;
    errorBox.textContent = '';
  }

  function showError(msg) {
    errorBox.textContent = msg;
    errorBox.hidden = false;
    errorBox.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }

  function resetForm() {
    destination.value = '';
    acType.value = 'AC';
    if (specialRequest) specialRequest.checked = false;
    billType.value = 'CASH';
    drops.value = '0';
    miles.value = '0';
    bags.value = '0';
    remarks.value = '';
    paxList.innerHTML = '';
    addPassenger(false);
    hideError();
    nextVehicle = normalVehicle;
    isSpecialDispatch = false;
    nextVehicleMessage = null;
    syncCapacityLock(false);
    btnIssue.disabled = false;
    btnIssue.querySelector('span').textContent = 'Issue Bill';
  }

  function collect() {
    var passengers = [];
    var firstBad = null;
    var badMessage = '';
    Array.prototype.forEach.call(paxList.children, function (row, i) {
      var nameInput = row.querySelector('input[name="name"]');
      var nicInput = row.querySelector('input[name="nic"]');
      var name = nameInput.value.replace(/\s+/g, ' ').trim();
      var nic = cleanId(nicInput.value);
      if (name.length < 2 && !firstBad) { firstBad = nameInput; badMessage = 'Passenger ' + (i + 1) + ': enter a name (2+ letters).'; }
      if (nic && !isValidId(nic) && !firstBad) { firstBad = nicInput; badMessage = 'Passenger ' + (i + 1) + ': ' + ID_HINT; }
      passengers.push({ name: name, nic: nic });
    });
    return { passengers: passengers, firstBad: firstBad, badMessage: badMessage };
  }

  // ---- submit ---------------------------------------------------------------
  btnIssue.addEventListener('click', function () {
    hideError();

    if (!destination.value) { showError('Please select a destination.'); destination.focus(); return; }
    var data = collect();
    if (data.firstBad) {
      data.firstBad.classList.add('bad');
      data.firstBad.focus();
      showError(data.badMessage);
      return;
    }

    var payload = {
      destination: destination.value,
      actype: acType.value,
      capacity: capacity.value,
      special_request: Boolean(specialRequest && specialRequest.checked),
      bill_type: billType.value,
      ext_drops: parseInt(drops.value, 10) || 0,
      ext_miles: parseFloat(miles.value) || 0,
      bags: parseInt(bags.value, 10) || 0,
      remarks: remarks.value.trim(),
      passengers: data.passengers,
      _token: csrf
    };

    btnIssue.disabled = true;
    btnIssue.querySelector('span').textContent = 'Issuing…';

    fetch(storeUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-Token': csrf
      },
      body: JSON.stringify(payload)
    })
      .then(function (res) {
        return res.json().then(function (body) { return { ok: res.ok, body: body }; });
      })
      .then(function (result) {
        if (!result.ok || !result.body || !result.body.ok) {
          showError((result.body && result.body.error) || 'The bill could not be saved. Please try again.');
          btnIssue.disabled = false;
          btnIssue.querySelector('span').textContent = 'Issue Bill';
          return;
        }
        issuedAny = true;
        var b = result.body;
        if ('nextVehicle' in b) {
          normalVehicle = b.nextVehicle || null;
          nextVehicle = normalVehicle;
          isSpecialDispatch = false;
          nextVehicleMessage = null;
          renderNextVehicle();
        }
        $('pbOkTitle').textContent = 'Bill #' + b.refNo + ' issued';
        $('pbOkText').textContent = 'Vehicle ' + b.vehicle + (b.special ? ' (special request)' : '') + ' · ' + b.destination + ' · ' + b.passengers + (b.passengers === 1 ? ' passenger' : ' passengers') + ' · ' + money(b.total);
        $('pbOkView').href = b.billUrl + '?print=1';
        formBody.hidden = true;
        foot.hidden = true;
        successBody.hidden = false;
      })
      .catch(function () {
        showError('Network error. The bill was not confirmed, so please check the bills list before trying again.');
        btnIssue.disabled = false;
        btnIssue.querySelector('span').textContent = 'Issue Bill';
      });
  });

  // ---- RFID scan to reactivate an inactive turn into the cycle --------------
  var rfidForm = $('pbRfidForm');
  var rfidInput = $('pbRfidInput');
  var rfidBtn = $('btnRfidActivate');
  var rfidMsg = $('pbRfidMsg');
  var onTripWrap = $('pbOnTripWrap');
  var onTripTable = $('pbOnTripTable');
  var onTripEmpty = $('pbOnTripEmpty');

  function showRfidMessage(type, text) {
    if (!rfidMsg) return;
    rfidMsg.className = 'pb-rfid-msg is-' + type;
    rfidMsg.textContent = text;
    rfidMsg.hidden = false;
  }

  function removeInactiveTurnRow(turnId) {
    if (!onTripTable || !turnId) return;
    var row = onTripTable.querySelector('tbody tr[data-turn-id="' + String(turnId) + '"]');
    if (row && row.parentNode) {
      row.parentNode.removeChild(row);
    }
    var remaining = onTripTable.querySelectorAll('tbody tr').length;
    if (onTripWrap) onTripWrap.hidden = remaining === 0;
    if (onTripEmpty) onTripEmpty.hidden = remaining > 0;
  }

  if (rfidForm && rfidInput && rfidBtn) {
    var rfidUrl = rfidForm.dataset.rfidUrl || '';
    var rfidCsrf = rfidForm.dataset.csrf || csrf;

    rfidForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var code = (rfidInput.value || '').trim();
      if (!code) {
        showRfidMessage('error', 'Scan a vehicle RFID tag or enter a turn number / plate first.');
        rfidInput.focus();
        return;
      }

      rfidBtn.disabled = true;
      rfidBtn.querySelector('span').textContent = 'Activating…';

      fetch(rfidUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-Token': rfidCsrf
        },
        body: JSON.stringify({ code: code, _token: rfidCsrf })
      })
        .then(function (res) {
          return res.json().then(function (body) { return { ok: res.ok, body: body }; });
        })
        .then(function (result) {
          var b = result.body || {};
          if (!result.ok || !b.ok) {
            showRfidMessage('error', b.error || 'Could not activate turn. Please verify the RFID tag or vehicle status.');
            return;
          }
          if (b.already_active) {
            showRfidMessage('info', b.message || ('Turn ' + (b.turn_no || '') + ' is already active.'));
          } else {
            showRfidMessage('success', b.message || ('Turn ' + (b.turn_no || '') + ' activated via RFID.'));
            removeInactiveTurnRow(b.turn_id);
          }
          if ('nextVehicle' in b) {
            normalVehicle = b.nextVehicle || null;
            nextVehicle = normalVehicle;
            isSpecialDispatch = false;
            nextVehicleMessage = null;
            syncCapacityLock(!modal.hidden && !formBody.hidden);
          }
          rfidInput.value = '';
        })
        .catch(function () {
          showRfidMessage('error', 'Network error while activating turn via RFID. Please try again.');
        })
        .finally(function () {
          rfidBtn.disabled = false;
          rfidBtn.querySelector('span').textContent = 'Activate Turn';
          rfidInput.focus();
        });
    });
  }

  // ---- start ------------------------------------------------------------------
  resetForm();
  if (!modal.hidden) {
    document.body.style.overflow = 'hidden';
    refreshNextVehicle();
  }
})();
