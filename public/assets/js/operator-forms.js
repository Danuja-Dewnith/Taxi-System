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
        setVal('editAddress1', btn.dataset.address1);
        setVal('editAddress2', btn.dataset.address2);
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

    // ---------- Edit Vehicle Modal (Vehicles page) ----------
    var editVehicleOwnerSel = document.getElementById('editVehicleOwnerId');
    var editDriverSel = document.getElementById('editDriverId');
    if (editVehicleOwnerSel && editDriverSel) {
        editVehicleOwnerSel.addEventListener('change', function () {
            filterDriversByOwner(editVehicleOwnerSel, editDriverSel, null, '');
        });
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-edit-vehicle]');
        if (!btn) return;

        var vehicleId = btn.dataset.vehicleId || '';
        var turnName = btn.dataset.turnName || ('#' + vehicleId);
        var title = document.getElementById('editVehicleModalTitle');
        var sub = document.getElementById('editVehicleSub');
        if (title) title.textContent = 'Edit Vehicle — #' + vehicleId + ' (' + turnName + ')';
        if (sub) sub.textContent = 'Registration No: ' + (btn.dataset.plate || '');

        var setVal = function (elId, val) {
            var el = document.getElementById(elId);
            if (!el) return;
            if (el.tagName === 'SELECT' && val) {
                var exists = Array.prototype.some.call(el.options, function (o) { return o.value === val; });
                if (!exists) {
                    var opt = document.createElement('option');
                    opt.value = val;
                    opt.textContent = val;
                    el.appendChild(opt);
                }
            }
            el.value = val || '';
        };

        setVal('editVehicleId', vehicleId);
        setVal('editPlate', btn.dataset.plate);
        setVal('editVtype', btn.dataset.vtype);
        setVal('editActype', btn.dataset.actype || 'AC');
        setVal('editCapacity', btn.dataset.capacity || 'F0');
        setVal('editArea', btn.dataset.area || '');
        setVal('editTaxiGroupId', btn.dataset.taxiGroupId || '');
        setVal('editTurnId', btn.dataset.turnId || '');
        setVal('editVehicleOwnerId', btn.dataset.ownerId || '');
        filterDriversByOwner(editVehicleOwnerSel, editDriverSel, null, btn.dataset.driverId || '');
        setVal('editYear', btn.dataset.manufactureDate || '');
        setVal('editRegDate', btn.dataset.regDate || '');
        setVal('editIssueDate', btn.dataset.issueDate || '');
        setVal('editExpDate', btn.dataset.expDate || '');
        setVal('editSuspended', btn.dataset.suspended || '0');
        setVal('editPagged', btn.dataset.pagged || 'No');
        setVal('editRemark', btn.dataset.remark || '');

        openModal('editModal');
    });

<<<<<<< Updated upstream
=======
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

>>>>>>> Stashed changes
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

    // 4. Select Registered Owner -> Filter Drivers & Turn Inline Creation on Vehicle Registration modal
    var ownerSelect = document.getElementById('ownerSelect');
    var ownerCard = document.getElementById('ownerCard');
    var driverSelect = document.getElementById('driverSelect');
    var driverHint = document.getElementById('driverFilterHint');
    var turnSelect = document.getElementById('turnSelect');
    var newTurnFields = document.getElementById('newTurnFields');
    var newTurnNo = document.getElementById('newTurnNo');
    var newTurnName = document.getElementById('newTurnName');

    function syncOwnerCard(announce) {
        if (!ownerSelect || !ownerCard) return;
        var opt = ownerSelect.options[ownerSelect.selectedIndex];
        var labelSpan = ownerCard.querySelector('span');
        if (opt && opt.value) {
            var ownerName = opt.dataset.name || '';
            var ownerNic = opt.dataset.nic || '';
            ownerCard.classList.add('set');
            if (labelSpan) labelSpan.textContent = ownerName + (ownerNic ? ' — ' + ownerNic : '');
            if (announce) showToast('Owner selected: ' + ownerName);
        } else {
            ownerCard.classList.remove('set');
            if (labelSpan) labelSpan.textContent = 'No owner selected';
        }
        filterDriversByOwner(ownerSelect, driverSelect, driverHint, '');
    }

    function syncTurnFields() {
        if (!turnSelect || !newTurnFields) return;
        var isNew = turnSelect.value === '__new__';
        newTurnFields.hidden = !isNew;
        if (newTurnNo) newTurnNo.required = isNew;
        if (newTurnName) newTurnName.required = isNew;
    }

    if (ownerSelect) {
        ownerSelect.addEventListener('change', function () {
            syncOwnerCard(true);
        });
        syncOwnerCard(false);
    }

    if (turnSelect) {
        turnSelect.addEventListener('change', syncTurnFields);
        syncTurnFields();
    }

    if (newTurnNo && newTurnName) {
        newTurnNo.addEventListener('input', function () {
            if (!newTurnName.dataset.touched) {
                newTurnName.value = newTurnNo.value ? ('T-' + newTurnNo.value) : '';
            }
        });
        newTurnName.addEventListener('input', function () {
            newTurnName.dataset.touched = '1';
        });
    }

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
            if (ownerSelect) syncOwnerCard(false);
            if (turnSelect) syncTurnFields();
            showToast('Form reset');
        }, 0);
    });
})();
