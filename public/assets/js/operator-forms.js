(function () {
    'use strict';

    var toastEl = document.getElementById('toast');
    var toastTimer = null;

    function showToast(text) {
        if (!toastEl) return;
        toastEl.textContent = text;
        toastEl.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            toastEl.classList.remove('show');
        }, 2600);
    }

    // ---------- Pop-up Modal System ----------
    function syncBodyScroll() {
        var anyOpen = document.querySelector('.modal-backdrop:not([hidden])');
        document.body.classList.toggle('modal-open', !!anyOpen);
    }

    function openModal(id) {
        var modal = document.getElementById(id);
        if (!modal) return;
        modal.hidden = false;
        modal.classList.add('open');
        syncBodyScroll();
        var firstInput = modal.querySelector('input:not([type="hidden"]):not([type="radio"]), select');
        if (firstInput) setTimeout(function () { firstInput.focus(); }, 40);
    }

    function closeModal(modal) {
        if (!modal) return;
        modal.hidden = true;
        modal.classList.remove('open');
        syncBodyScroll();
    }

    document.addEventListener('click', function (e) {
        var openBtn = e.target.closest('[data-open-modal]');
        if (openBtn) {
            openModal(openBtn.dataset.openModal);
            return;
        }

        var closeBtn = e.target.closest('[data-close-modal]');
        if (closeBtn) {
            closeModal(closeBtn.closest('.modal-backdrop'));
            return;
        }

        if (e.target.classList && e.target.classList.contains('modal-backdrop')) {
            closeModal(e.target);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            var openModals = document.querySelectorAll('.modal-backdrop:not([hidden])');
            if (openModals.length) {
                closeModal(openModals[openModals.length - 1]);
            }
        }
    });

    syncBodyScroll();

    // ---------- Edit Person Modal (Drivers & Owners page) ----------
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-edit-person]');
        if (!btn) return;

        var type = btn.dataset.type || 'driver';
        var id = btn.dataset.id || '';
        var isOwner = type === 'owner';

        var title = document.getElementById('editModalTitle');
        var sub = document.getElementById('editModalSub');
        var ownerWrap = document.getElementById('editOwnerWrap');

        if (title) title.textContent = (isOwner ? 'Edit Owner — #' : 'Edit Driver — #') + id;
        if (sub) sub.textContent = isOwner ? 'Update owner details in the owner table.' : 'Update driver details in the driver table.';
        if (ownerWrap) ownerWrap.hidden = isOwner;

        var setVal = function (elId, val) {
            var el = document.getElementById(elId);
            if (el) el.value = val || '';
        };
        setVal('editType', type);
        setVal('editId', id);
        setVal('editName', btn.dataset.name);
        setVal('editNic', btn.dataset.nic);
        setVal('editContact', btn.dataset.contact);
        setVal('editContact2', btn.dataset.contact2);
        setVal('editAddress', btn.dataset.address || '');

        // One owner = one driver: owners that already have a different driver can't be picked.
        var editOwnerSel = document.getElementById('editOwnerId');
        if (editOwnerSel && !isOwner) {
            Array.prototype.forEach.call(editOwnerSel.options, function (o) {
                if (!o.value || o.dataset.label === undefined) return;
                var otherDriver = o.dataset.driverId || '';
                var taken = otherDriver !== '' && otherDriver !== String(id);
                o.disabled = taken;
                o.textContent = o.dataset.label + (taken ? ' — already has driver ' + (o.dataset.driverName || '#' + otherDriver) : '');
            });
        }
        setVal('editOwnerId', btn.dataset.ownerId);

        openModal('editModal');
    });

    // ---------- Helper: Filter Driver Dropdown by Selected Owner (composite FK safe) ----------
    function filterDriversByOwner(ownerSel, driverSel, hintEl, preferredDriverId) {
        if (!ownerSel || !driverSel) return;
        var ownerId = ownerSel.value || '';
        var matchCount = 0;
        var firstMatchValue = '';

        Array.prototype.forEach.call(driverSel.options, function (opt) {
            if (!opt.value) return;
            var matches = ownerId !== '' && opt.dataset.ownerId === ownerId;
            opt.hidden = !matches;
            opt.disabled = !matches;
            if (matches) {
                matchCount++;
                if (!firstMatchValue) firstMatchValue = opt.value;
            }
        });

        var placeholder = driverSel.options[0];
        if (placeholder && !placeholder.value) {
            if (!ownerId) {
                placeholder.textContent = 'Select owner first...';
            } else if (matchCount === 0) {
                placeholder.textContent = 'No drivers assigned to this owner';
            } else {
                placeholder.textContent = 'Select assigned driver (' + matchCount + ' available)...';
            }
        }

        if (preferredDriverId) {
            var prefOpt = Array.prototype.find.call(driverSel.options, function (o) {
                return o.value === String(preferredDriverId) && !o.disabled;
            });
            driverSel.value = prefOpt ? prefOpt.value : '';
        } else {
            var currentOpt = driverSel.options[driverSel.selectedIndex];
            if (!currentOpt || currentOpt.disabled) {
                driverSel.value = matchCount === 1 ? firstMatchValue : '';
            }
        }

        if (hintEl) {
            if (!ownerId) {
                hintEl.style.color = '#64748b';
            } else if (matchCount === 0) {
                hintEl.style.color = '#b91c1c';
            } else {
                hintEl.style.color = '#15803d';
            }
        }
    }

    // ---------- Helper: Side Verification Card (Owner ID / Driver ID) ----------
    function syncIdCard(selectEl, cardEl, idLabel) {
        if (!selectEl || !cardEl) return;
        var opt = selectEl.options[selectEl.selectedIndex];
        var labelSpan = cardEl.querySelector('span');
        if (opt && opt.value) {
            var nic = opt.dataset.nic || '';
            cardEl.classList.add('set');
            if (labelSpan) {
                labelSpan.textContent = idLabel + ': #' + opt.value + (nic ? ' · ' + nic : '');
            }
        } else {
            cardEl.classList.remove('set');
            if (labelSpan) {
                labelSpan.textContent = idLabel + ': —';
            }
        }
    }

    // ---------- Helper: Filter Capacity Options by Selected Vehicle Type ----------
    function syncCapacityByVehicleType(typeSel, capSel, preferredCap) {
        if (!typeSel || !capSel) return;
        var opt = typeSel.options[typeSel.selectedIndex];
        var rawCaps = opt && opt.value ? (opt.dataset.capacities || '') : '';
        var allowed = rawCaps
            ? rawCaps.split(',').map(function (c) { return c.trim().toUpperCase(); }).filter(Boolean)
            : [];

        var matchCount = 0;
        var firstMatch = '';
        Array.prototype.forEach.call(capSel.options, function (cOpt) {
            if (!cOpt.value) return;
            var ok = allowed.length === 0 || allowed.indexOf(cOpt.value.toUpperCase()) !== -1;
            cOpt.hidden = !ok;
            cOpt.disabled = !ok;
            if (ok) {
                matchCount++;
                if (!firstMatch) firstMatch = cOpt.value;
            }
        });

        var placeholder = capSel.options[0];
        if (placeholder && !placeholder.value) {
            placeholder.textContent = allowed.length > 0
                ? 'Select capacity (' + allowed.join(', ') + ')'
                : 'Select capacity (F0–F3)';
        }

        var target = preferredCap !== undefined && preferredCap !== null ? String(preferredCap) : capSel.value;
        var validTarget = target && Array.prototype.some.call(capSel.options, function (o) {
            return o.value === target && !o.disabled;
        });

        if (validTarget) {
            capSel.value = target;
        } else if (allowed.length > 0 && matchCount === 1) {
            capSel.value = firstMatch;
        } else {
            capSel.value = '';
        }
    }

    // ---------- Helper: Auto-fill Turn Name from Selected Turn No ----------
    function syncTurnName(turnSel, turnNameInput) {
        if (!turnSel || !turnNameInput) return;
        var opt = turnSel.options[turnSel.selectedIndex];
        turnNameInput.value = (opt && opt.value) ? (opt.dataset.turnName || '') : '';
    }

    // ---------- Helper: Sync Active State & Suspend State (Yes/No -> 1/0) ----------
    function bindActiveSuspendPair(activeSel, suspendSel) {
        if (!activeSel || !suspendSel) return;
        suspendSel.addEventListener('change', function () {
            if (suspendSel.value === '1') {
                activeSel.value = '0';
                showToast('Suspended vehicles are automatically set to Active: No');
            }
        });
        activeSel.addEventListener('change', function () {
            if (activeSel.value === '1' && suspendSel.value === '1') {
                suspendSel.value = '0';
                showToast('Suspend state set to No for an Active vehicle');
            }
        });
    }

    // ---------- Edit Vehicle Modal (Vehicles page) ----------
    var editVehicleOwnerSel = document.getElementById('editVehicleOwnerId');
    var editOwnerCard = document.getElementById('editOwnerCard');
    var editDriverSel = document.getElementById('editDriverId');
    var editDriverCard = document.getElementById('editDriverCard');
    var editVehicleTypeSel = document.getElementById('editVehicleType');
    var editCapacitySel = document.getElementById('editCapacity');
    var editTurnSel = document.getElementById('editTurnId');
    var editTurnNameIn = document.getElementById('editTurnName');
    var editActiveSel = document.getElementById('editActive');
    var editSuspendedSel = document.getElementById('editSuspended');

    if (editVehicleOwnerSel && editDriverSel) {
        editVehicleOwnerSel.addEventListener('change', function () {
            syncIdCard(editVehicleOwnerSel, editOwnerCard, 'Owner ID');
            filterDriversByOwner(editVehicleOwnerSel, editDriverSel, null, '');
            syncIdCard(editDriverSel, editDriverCard, 'Driver ID');
        });
        editDriverSel.addEventListener('change', function () {
            syncIdCard(editDriverSel, editDriverCard, 'Driver ID');
        });
    }

    if (editVehicleTypeSel && editCapacitySel) {
        editVehicleTypeSel.addEventListener('change', function () {
            syncCapacityByVehicleType(editVehicleTypeSel, editCapacitySel);
        });
    }

    if (editTurnSel && editTurnNameIn) {
        editTurnSel.addEventListener('change', function () {
            syncTurnName(editTurnSel, editTurnNameIn);
        });
    }

    bindActiveSuspendPair(editActiveSel, editSuspendedSel);

    var editRemarkIn = document.getElementById('editRemark');
    function syncEditRemarkRequirement() {
        if (!editSuspendedSel || !editRemarkIn) return;
        var isSusp = editSuspendedSel.value === '1';
        editRemarkIn.required = isSusp;
        editRemarkIn.placeholder = isSusp
            ? 'Required: Enter suspension reason...'
            : 'Notes or vehicle details';
    }
    if (editSuspendedSel && editRemarkIn) {
        editSuspendedSel.addEventListener('change', syncEditRemarkRequirement);
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-edit-vehicle]');
        if (!btn) return;

        var vehicleId = btn.dataset.vehicleId || '';
        var turnName = btn.dataset.turnName || ('#' + vehicleId);
        var title = document.getElementById('editVehicleModalTitle');
        var sub = document.getElementById('editVehicleSub');
        if (title) title.textContent = 'Edit Vehicle — #' + vehicleId + (btn.dataset.turnName ? ' (' + turnName + ')' : '');
        if (sub) sub.textContent = 'Registration No: ' + (btn.dataset.plate || '');

        var setVal = function (elId, val, fallbackLabel) {
            var el = document.getElementById(elId);
            if (!el) return;
            if (el.tagName === 'SELECT' && val) {
                var exists = Array.prototype.some.call(el.options, function (o) { return o.value === val; });
                if (!exists) {
                    var opt = document.createElement('option');
                    opt.value = val;
                    opt.textContent = fallbackLabel || val;
                    el.appendChild(opt);
                }
            }
            el.value = val || '';
        };

        // One owner = one vehicle, one turn = one vehicle: owners/turns used by a different
        // vehicle can't be picked (the server enforces the same rule).
        var lockTakenOptions = function (elId, phrase) {
            var sel = document.getElementById(elId);
            if (!sel) return;
            Array.prototype.forEach.call(sel.options, function (o) {
                if (!o.value || o.dataset.label === undefined) return;
                var takenBy = o.dataset.vehicleId || '';
                var taken = takenBy !== '' && takenBy !== String(vehicleId);
                o.disabled = taken;
                o.textContent = o.dataset.label + (taken ? ' — ' + phrase + ' ' + (o.dataset.vehiclePlate || '#' + takenBy) : '');
            });
        };
        lockTakenOptions('editVehicleOwnerId', 'already has vehicle');
        lockTakenOptions('editTurnId', 'used by vehicle');

        var typeFallback = (btn.dataset.capacity ? btn.dataset.capacity + ' — ' : '') + (btn.dataset.vtype || '');
        setVal('editVehicleId', vehicleId);
        setVal('editPlate', btn.dataset.plate);
        setVal('editRfidUid', btn.dataset.rfidUid || '');
        setVal('editVehicleTypeId', btn.dataset.vehicleTypeId || '', typeFallback || btn.dataset.vehicleTypeId);
        if (editVehicleTypeSel && editCapacitySel) {
            setVal('editVehicleType', btn.dataset.vtype || '');
            syncCapacityByVehicleType(editVehicleTypeSel, editCapacitySel, btn.dataset.capacity || '');
        }
        setVal('editActype', btn.dataset.actype || 'AC');
        setVal('editArea', btn.dataset.area || '');
        setVal('editTurnId', btn.dataset.turnId || '');
        syncTurnName(editTurnSel, editTurnNameIn);
        setVal('editVehicleOwnerId', btn.dataset.ownerId || '');
        syncIdCard(editVehicleOwnerSel, editOwnerCard, 'Owner ID');
        filterDriversByOwner(editVehicleOwnerSel, editDriverSel, null, btn.dataset.driverId || '');
        syncIdCard(editDriverSel, editDriverCard, 'Driver ID');
        setVal('editRegDate', btn.dataset.regDate || '');
        setVal('editExpDate', btn.dataset.expDate || '');
        setVal('editActive', btn.dataset.active || '0');
        setVal('editSuspended', btn.dataset.suspended || '0');
        setVal('editRemark', btn.dataset.remark || '');
        syncEditRemarkRequirement();

        openModal('editModal');
    });

    // ---------- Suspend Reason Pop-up Modal (Owners, Drivers, Vehicles) ----------
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-open-suspend]');
        if (!btn) return;

        var sForm = document.getElementById('suspendReasonForm');
        var sTitle = document.getElementById('suspendModalTitle');
        var sSub = document.getElementById('suspendModalSub');
        var sRecId = document.getElementById('suspendRecordId');
        var sVehId = document.getElementById('suspendVehicleId');
        var sReturnTo = document.getElementById('suspendReturnTo');
        var sRemark = document.getElementById('suspendRemarkInput');

        var entity = btn.dataset.entity || 'Record';
        var id = btn.dataset.id || '';
        var label = btn.dataset.label || ('#' + id);

        if (sForm) sForm.action = btn.dataset.action || '';
        if (sTitle) sTitle.textContent = 'Suspend ' + entity;
        if (sSub) sSub.textContent = entity + ': ' + label + ' — Enter the suspension reason below.';
        if (sRecId) sRecId.value = id;
        if (sVehId) sVehId.value = id;
        if (sReturnTo) sReturnTo.value = btn.dataset.returnTo || '';
        if (sRemark) sRemark.value = '';

        openModal('suspendModal');
        if (sRemark) setTimeout(function () { sRemark.focus(); }, 50);
    });

    // ---------- Activate / Deactivate Confirmation ----------
    document.addEventListener('submit', function (e) {
        var confirmForm = e.target.closest('form[data-confirm]');
        if (!confirmForm) return;
        if (!window.confirm(confirmForm.dataset.confirm)) {
            e.preventDefault();
        }
    });

    // ---------- Management Table Filtering, Tabs & Pagination ----------
    var manageTable = document.getElementById('manageTable');
    if (manageTable) {
        var PER_PAGE = 8;
        var rows = Array.prototype.slice.call(manageTable.querySelectorAll('tbody tr'));
        var searchIn = document.getElementById('manageSearch');
        var statusSel = document.getElementById('manageStatus');
        var typeSel = document.getElementById('manageType');
        var typeTabs = document.getElementById('typeTabs');
        var emptyMsg = document.getElementById('manageEmpty');
        var countEl = document.getElementById('manageCount');
        var pagerEl = document.getElementById('managePager');
        var activeTab = '';
        var page = 1;

        function rowMatches(row) {
            var q = searchIn ? (searchIn.value || '').trim().toLowerCase() : '';
            if (q && row.textContent.toLowerCase().indexOf(q) === -1) return false;
            if (activeTab && row.dataset.type !== activeTab) return false;
            if (typeSel && typeSel.value && row.dataset.type !== typeSel.value) return false;
            if (statusSel && statusSel.value && row.dataset.status !== statusSel.value) return false;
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

            if (emptyMsg) emptyMsg.hidden = hits.length > 0;
            if (countEl) {
                countEl.textContent = hits.length
                    ? 'Showing ' + (start + 1) + '–' + Math.min(start + PER_PAGE, hits.length) + ' of ' + hits.length + ' records'
                    : 'Showing 0 records';
            }

            if (pagerEl) {
                pagerEl.innerHTML = '';
                if (pages > 1) {
                    pagerEl.appendChild(makePageBtn('Previous', { disabled: page === 1, click: function () { page--; renderTable(); } }));
                    for (var i = 1; i <= pages; i++) {
                        (function (n) {
                            pagerEl.appendChild(makePageBtn(String(n), { on: n === page, click: function () { page = n; renderTable(); } }));
                        })(i);
                    }
                    pagerEl.appendChild(makePageBtn('Next', { disabled: page === pages, click: function () { page++; renderTable(); } }));
                }
            }
        }

        if (typeTabs) {
            typeTabs.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-tab]');
                if (!btn) return;
                activeTab = btn.dataset.tab || '';
                typeTabs.querySelectorAll('.tab-btn').forEach(function (b) {
                    b.classList.toggle('active', b === btn);
                });
                page = 1;
                renderTable();
            });
        }

        [searchIn, statusSel, typeSel].forEach(function (el) {
            if (!el) return;
            el.addEventListener(el.tagName === 'INPUT' ? 'input' : 'change', function () {
                page = 1;
                renderTable();
            });
        });

        renderTable();
    }

    // ---------- Registration Form Interactions (Modal & Standalone) ----------
    var form = document.getElementById('regForm');
    if (!form) return;

    // 1. Account type toggle (Driver / Owner)
    var typeRadios = form.querySelectorAll('input[name="account_type"]');
    if (typeRadios.length) {
        var modalTitle = document.getElementById('createModalTitle');
        var pageH2 = document.querySelector('.form-page .page-head h2');
        var topH1 = document.querySelector('.form-page') ? document.querySelector('.title-block h1') : null;
        var crumbLast = document.querySelector('.crumbs b');
        var submitBtn = document.getElementById('createSubmitBtn') || form.querySelector('button[type="submit"]');
        var driverOnlySections = form.querySelectorAll('[data-driver-only]');

        function syncAccountType() {
            var selected = 'driver';
            typeRadios.forEach(function (radio) {
                var card = radio.closest('.type-card');
                if (card) card.classList.toggle('on', radio.checked);
                if (radio.checked) selected = radio.value;
            });
            var isOwner = selected === 'owner';
            var heading = isOwner ? 'Register New Owner' : 'Register New Driver';
            if (modalTitle) modalTitle.textContent = heading;
            if (pageH2) pageH2.textContent = heading;
            if (topH1) topH1.textContent = heading;
            if (crumbLast) crumbLast.textContent = isOwner ? 'Register Owner' : 'Register Driver';
            if (submitBtn) submitBtn.textContent = isOwner ? 'Register Owner' : 'Register Driver';
            driverOnlySections.forEach(function (sec) { sec.hidden = isOwner; });
        }

        typeRadios.forEach(function (radio) {
            radio.addEventListener('change', syncAccountType);
        });
        syncAccountType();
    }

    // 2. Show / hide password toggles
    form.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-toggle-pw]');
        if (!btn) return;
        var wrap = btn.closest('.pw');
        var input = wrap ? wrap.querySelector('input') : null;
        if (!input) return;
        var showing = input.type === 'text';
        input.type = showing ? 'password' : 'text';
        btn.classList.toggle('showing', !showing);
        btn.setAttribute('aria-label', showing ? 'Show password' : 'Hide password');
    });

    // 3. Add / remove vehicle blocks
    var addBtn = document.getElementById('addVehicle');
    var vehicleList = document.getElementById('vehicleList');
    var vehicleTpl = document.getElementById('vehicleTpl');

    function renumberVehicles() {
        if (!vehicleList) return;
        var blocks = vehicleList.querySelectorAll('.veh-block');
        blocks.forEach(function (block, idx) {
            var head = block.querySelector('.veh-head');
            var title = block.querySelector('[data-veh-title]');
            if (title) title.textContent = 'Vehicle ' + (idx + 1);
            if (head) head.style.display = blocks.length > 1 || idx > 0 ? 'flex' : 'none';
        });
    }

    if (addBtn && vehicleList && vehicleTpl) {
        addBtn.addEventListener('click', function () {
            var frag = vehicleTpl.content.cloneNode(true);
            vehicleList.appendChild(frag);
            renumberVehicles();
            showToast('Added another vehicle section');
        });

        vehicleList.addEventListener('click', function (e) {
            var removeBtn = e.target.closest('[data-remove-vehicle]');
            if (!removeBtn) return;
            var block = removeBtn.closest('.veh-block');
            if (block && vehicleList.querySelectorAll('.veh-block').length > 1) {
                block.remove();
                renumberVehicles();
                showToast('Vehicle removed');
            }
        });
    }

    // 4. Vehicle Registration Form Interactions (Owner/Driver ID cards, Type->Capacity, Turn Name, Active/Suspend)
    var ownerSelect = document.getElementById('ownerSelect');
    var ownerCard = document.getElementById('ownerCard');
    var driverSelect = document.getElementById('driverSelect');
    var driverCard = document.getElementById('driverCard');
    var driverHint = document.getElementById('driverFilterHint');
    var createVehicleTypeSel = document.getElementById('createVehicleType');
    var createCapacitySel = document.getElementById('createCapacity');
    var createTurnSel = document.getElementById('createTurnSelect');
    var createTurnNameIn = document.getElementById('createTurnName');
    var createActiveSel = document.getElementById('createActive');
    var createSuspendedSel = document.getElementById('createSuspended');

    function syncCreateOwnerAndDriver(announce, preferredDriver) {
        if (!ownerSelect) return;
        syncIdCard(ownerSelect, ownerCard, 'Owner ID');
        if (announce && ownerSelect.value) {
            var opt = ownerSelect.options[ownerSelect.selectedIndex];
            showToast('Owner selected: ' + (opt ? (opt.dataset.name || opt.textContent) : '') + ' (#' + ownerSelect.value + ')');
        }
        filterDriversByOwner(ownerSelect, driverSelect, driverHint, preferredDriver || '');
        syncIdCard(driverSelect, driverCard, 'Driver ID');
    }

    if (ownerSelect) {
        ownerSelect.addEventListener('change', function () {
            syncCreateOwnerAndDriver(true, '');
        });
        syncCreateOwnerAndDriver(false, driverSelect ? (driverSelect.dataset.oldDriver || '') : '');
    }

    if (driverSelect) {
        driverSelect.addEventListener('change', function () {
            syncIdCard(driverSelect, driverCard, 'Driver ID');
        });
        syncIdCard(driverSelect, driverCard, 'Driver ID');
    }

    if (createVehicleTypeSel && createCapacitySel) {
        createVehicleTypeSel.addEventListener('change', function () {
            syncCapacityByVehicleType(createVehicleTypeSel, createCapacitySel);
        });
        syncCapacityByVehicleType(createVehicleTypeSel, createCapacitySel);
    }

    if (createTurnSel && createTurnNameIn) {
        createTurnSel.addEventListener('change', function () {
            syncTurnName(createTurnSel, createTurnNameIn);
        });
        syncTurnName(createTurnSel, createTurnNameIn);
    }

    bindActiveSuspendPair(createActiveSel, createSuspendedSel);

    // 5. Clear invalid styling when editing a field
    form.addEventListener('input', function (e) {
        var field = e.target.closest('.field');
        if (field) field.classList.remove('invalid');
    });

    // 6. Clean form reset handling
    form.addEventListener('reset', function () {
        setTimeout(function () {
            form.querySelectorAll('.field.invalid').forEach(function (f) {
                f.classList.remove('invalid');
            });
            if (vehicleList) {
                var blocks = vehicleList.querySelectorAll('.veh-block');
                for (var i = blocks.length - 1; i >= 1; i--) {
                    blocks[i].remove();
                }
                renumberVehicles();
            }
            if (typeRadios.length) {
                typeRadios.forEach(function (r) {
                    var card = r.closest('.type-card');
                    if (card) card.classList.toggle('on', r.checked);
                });
            }
            if (ownerSelect) syncCreateOwnerAndDriver(false);
            if (createVehicleTypeSel && createCapacitySel) syncCapacityByVehicleType(createVehicleTypeSel, createCapacitySel, '');
            if (createTurnSel && createTurnNameIn) syncTurnName(createTurnSel, createTurnNameIn);
            showToast('Form reset');
        }, 0);
    });
})();
