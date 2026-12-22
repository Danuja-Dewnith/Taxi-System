(() => {
    'use strict';

    const app  = document.getElementById('pay-app');
    const BASE = app.dataset.base;
    const HOME = app.dataset.home;
    const CSRF = document.querySelector('meta[name="csrf-token"]').content;

    const $ = (s) => app.querySelector(s);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g,
        (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const money = (n) => 'LKR ' + Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const svg = (d, extra = '') =>
        `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" ${extra}>${d}</svg>`;
    const I = {
        okCircle: svg('<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>'),
        car: svg('<path d="M5 17H3v-5l2-5h14l2 5v5h-2"/><circle cx="7.5" cy="17" r="1.8"/><circle cx="16.5" cy="17" r="1.8"/>'),
        phone: svg('<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"/>'),
        cal: svg('<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>'),
        arrow: svg('<path d="M5 12h14M13 6l6 6-6 6"/>', 'stroke-width="2.4"'),
    };

    const state = {
        step: 1,
        self: false,
        nic: '',
        driver: null,
        vehicleId: 0,
        monthlyFee: 0,
        months: null,
        month: '',
        year: 0,
        quote: null,
        receipt: null,
    };

    function authPayload(extra = {}) {
        return state.self
            ? Object.assign({ self: true }, extra)
            : Object.assign({ nic: state.nic }, extra);
    }

    // ---------- helpers ----------

    async function api(path, body) {
        const res = await fetch(BASE + path, {
            method: body ? 'POST' : 'GET',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': CSRF },
            body: body ? JSON.stringify(body) : undefined,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) {
            const err = new Error(data.error || 'Something went wrong. Please try again.');
            err.status = res.status;
            throw err;
        }
        return data;
    }

    function busy(btn, on, label) {
        if (!btn) return;
        if (on) {
            btn.dataset.html = btn.innerHTML;
            btn.innerHTML = `<span class="spin"></span><span>${label}</span>`;
        } else if (btn.dataset.html) {
            btn.innerHTML = btn.dataset.html;
        }
        btn.disabled = on;
    }

    function go(step) {
        state.step = step;
        app.querySelectorAll('.step').forEach((s) => s.classList.toggle('is-on', +s.dataset.step === step));
        app.querySelectorAll('#stepper .st').forEach((li, i) => {
            li.classList.toggle('is-done', i + 1 < step);
            li.classList.toggle('is-active', i + 1 === step);
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // ---------- Step 1: verify Driver or Owner NIC ----------

    const nicIn = $('#nic'), plateIn = $('#plate'), nicBtn = $('#nicBtn'), nicErr = $('#nicErr'), nicOut = $('#nicResult');
    const isLoggedIn = app.dataset.loggedIn === '1';

    async function verifySelf(requestedVehicleId = 0) {
        nicOut.hidden = true;
        nicErr.textContent = '';
        busy(nicBtn, true, 'Loading account…');
        try {
            const payload = { self: true };
            if (requestedVehicleId > 0) payload.vehicle_id = requestedVehicleId;
            const { driver, months, monthly_fee } = await api('/verify', payload);
            state.self = true;
            state.nic = '';
            state.driver = driver;
            state.months = months || null;
            state.monthlyFee = Number(monthly_fee ?? driver?.monthly_fee ?? 0);
            state.month = '';
            state.vehicleId = Number(driver.vehicle_id || 0);
            renderDriver(driver);
        } catch (e) {
            nicErr.textContent = e.message;
        } finally {
            busy(nicBtn, false);
        }
    }

    async function checkNic(requestedVehicleId = 0) {
        const nic = nicIn.value.replace(/\s+/g, '').toUpperCase();
        const plate = plateIn ? plateIn.value.trim().toUpperCase() : '';
        nicIn.value = nic;
        if (plateIn) plateIn.value = plate;
        nicOut.hidden = true;
        nicErr.textContent = '';

        if (!/^(\d{9}[VX]|\d{12})$/.test(nic)) {
            nicErr.textContent = 'Enter a valid NIC: 9 digits + V/X, or 12 digits.';
            return;
        }
        if (!isLoggedIn && !plate) {
            nicErr.textContent = 'Enter your vehicle registration number to verify.';
            if (plateIn) plateIn.focus();
            return;
        }
        busy(nicBtn, true, 'Checking…');
        try {
            const payload = { nic };
            if (plate) payload.vehicle_no = plate;
            if (requestedVehicleId > 0) payload.vehicle_id = requestedVehicleId;
            const { driver, months, monthly_fee } = await api('/verify', payload);
            state.self = false;
            state.nic = nic;
            state.driver = driver;
            state.months = months || null;
            state.monthlyFee = Number(monthly_fee ?? driver?.monthly_fee ?? 0);
            state.month = '';
            state.vehicleId = Number(driver.vehicle_id || 0);
            renderDriver(driver);
        } catch (e) {
            if (e.status === 404) {
                nicOut.innerHTML = `<div class="not-found">${esc(e.message || 'No matching account found. Check your NIC and vehicle registration number.')}</div>`;
                nicOut.hidden = false;
            } else {
                nicErr.textContent = e.message;
            }
        } finally {
            busy(nicBtn, false);
        }
    }

    function renderDriver(d) {
        const initials = d.name.split(/\s+/).map((w) => w[0]).slice(0, 2).join('').toUpperCase();
        const roleLabel = d.account_role === 'owner' ? 'Vehicle Owner' : 'Driver';
        const vehicles = Array.isArray(d.vehicles) ? d.vehicles : [];
        const hasMultipleVehicles = vehicles.length > 1;

        const pickerHtml = hasMultipleVehicles ? `
            <div class="veh-pick">
                <label class="lbl-sm" for="vehiclePick">Select vehicle to pay for</label>
                <select id="vehiclePick">
                    ${vehicles.map((v) => {
                        const sel = Number(v.vehicle_id) === Number(state.vehicleId) ? ' selected' : '';
                        const exp = v.expiry_date ? ` · Exp: ${v.expiry_date}` : '';
                        return `<option value="${esc(v.vehicle_id)}"${sel}>${esc(v.registration_no)} — ${esc(v.vehicle_type)}${esc(exp)}</option>`;
                    }).join('')}
                </select>
            </div>` : '';

        nicOut.innerHTML = `
            <div class="driver-card">
                <div class="d-top">
                    <span class="avatar">${esc(initials)}</span>
                    <div>
                        <div class="d-name">${esc(d.name)}</div>
                        <div class="d-nic mono">${esc(roleLabel)} · ${esc(d.nic)}</div>
                    </div>
                    <span class="status ${esc(d.status)}">${d.status === 'active' ? I.okCircle : ''}${esc(d.status)}</span>
                </div>
                ${pickerHtml}
                <div class="d-grid">
                    <div><div class="k">${I.car}Vehicle number</div><div class="v mono" id="cardVehNo">${esc(d.vehicle_no)}</div></div>
                    <div><div class="k">${I.car}Vehicle type</div><div class="v" id="cardVehType">${esc(d.vehicle_type)}</div></div>
                    ${d.phone ? `<div><div class="k">${I.phone}Phone</div><div class="v mono">${esc(d.phone)}</div></div>` : ''}
                </div>
            </div>
            <p class="confirm-q">Are these details correct?</p>
            <div class="confirm-btns">
                <button type="button" class="btn btn-y" data-act="yes">Yes, continue ${I.arrow}</button>
                <button type="button" class="btn btn-o" data-act="no">No, re-enter NIC</button>
            </div>`;
        nicOut.hidden = false;

        const pick = $('#vehiclePick');
        if (pick) {
            pick.addEventListener('change', () => {
                const chosenId = Number(pick.value || 0);
                const chosen = vehicles.find((v) => Number(v.vehicle_id) === chosenId);
                if (chosen) {
                    state.month = '';
                    state.vehicleId = chosenId;
                    state.driver.vehicle_id = chosenId;
                    state.driver.vehicle_no = chosen.registration_no;
                    state.driver.vehicle_type = chosen.vehicle_type;
                    const noEl = $('#cardVehNo');
                    const typeEl = $('#cardVehType');
                    if (noEl) noEl.textContent = chosen.registration_no;
                    if (typeEl) typeEl.textContent = chosen.vehicle_type;
                    // Paid months differ per vehicle: reload them.
                    api('/verify', authPayload({ vehicle_id: chosenId }))
                        .then((r) => {
                            state.months = r.months || null;
                            if (r.monthly_fee !== undefined) state.monthlyFee = Number(r.monthly_fee || 0);
                        })
                        .catch((err) => { nicErr.textContent = err.message; });
                }
            });
        }
    }

    nicBtn.addEventListener('click', () => checkNic(0));
    nicIn.addEventListener('keydown', (e) => { if (e.key === 'Enter') checkNic(0); });
    if (plateIn) plateIn.addEventListener('keydown', (e) => { if (e.key === 'Enter') checkNic(0); });
    nicOut.addEventListener('click', async (e) => {
        const act = e.target.closest('[data-act]')?.dataset.act;
        if (act === 'no') { nicOut.hidden = true; nicIn.value = ''; if (plateIn) plateIn.value = ''; state.self = false; state.nic = ''; state.monthlyFee = 0; nicIn.focus(); }
        if (act === 'yes') {
            const btn = e.target.closest('[data-act]');
            busy(btn, true, 'Loading…');
            nicErr.textContent = '';
            try {
                state.month = '';
                renderMonths();
                go(2);
            } finally {
                busy(btn, false);
            }
        }
    });

    // ---------- Step 2: select ONE payment month ----------

    const monthGrid = $('#monthGrid'), yearSeg = $('#yearSeg'), monthNext = $('#monthNext'), monthErr = $('#monthErr');

    function monthLabel(ym) {
        const [y, m] = ym.split('-').map(Number);
        return new Date(y, m - 1, 1).toLocaleString('en-US', { month: 'long', year: 'numeric' });
    }

    function renderMonths() {
        const cal = state.months;
        monthErr.textContent = '';
        if (!cal || !Array.isArray(cal.years) || !cal.years.length) {
            monthGrid.innerHTML = '';
            yearSeg.innerHTML = '';
            monthErr.textContent = 'Could not load months. Please go back and verify again.';
            monthNext.disabled = true;
            return;
        }
        if (!state.month && cal.default) state.month = cal.default;
        if (!state.year || !cal.years.some((y) => y.year === state.year)) {
            state.year = state.month ? Number(state.month.slice(0, 4)) : cal.years[0].year;
        }
        yearSeg.innerHTML = cal.years.map((y) =>
            `<button type="button" role="tab" data-year="${y.year}" class="${y.year === state.year ? 'on' : ''}">${y.year}</button>`).join('');
        const yr = cal.years.find((y) => y.year === state.year) || cal.years[0];
        monthGrid.innerHTML = yr.months.map((m) => {
            const sel = m.month === state.month && m.state === 'available';
            const off = m.state !== 'available';
            const cls = 'mo' + (m.state === 'paid' ? ' m-paid' : '') + (m.state === 'locked' ? ' m-unavailable' : '') + (sel ? ' is-sel' : '');
            const sub = m.state === 'paid' ? 'Paid' : (m.state === 'locked' ? 'N/A' : (sel ? 'Selected' : 'Available'));
            const ic = m.state === 'paid' ? `<span class="ic">${I.okCircle}</span>` : '';
            return `<button type="button" class="${cls}" role="radio" aria-checked="${sel}" data-month="${m.month}" ${off ? 'disabled' : ''}>`
                + `${ic}<span class="n">${esc(m.short)}</span><span class="s">${esc(sub)}</span></button>`;
        }).join('');
        updateMonthBar();
    }

    function updateMonthBar() {
        const has = !!state.month;
        const hasFee = state.monthlyFee > 0;
        $('#monthSel').textContent = has ? `${monthLabel(state.month)} · 1 month` : 'No month selected';
        $('#monthAmt').textContent = (has && hasFee) ? money(state.monthlyFee) : '';
        if (!hasFee) {
            monthErr.textContent = 'Monthly licence fee is not configured for this account. Please contact AASL Administration.';
        }
        monthNext.disabled = !has || !hasFee;
    }

    yearSeg.addEventListener('click', (e) => {
        const b = e.target.closest('[data-year]');
        if (!b) return;
        state.year = Number(b.dataset.year);
        renderMonths();
    });
    monthGrid.addEventListener('click', (e) => {
        const b = e.target.closest('[data-month]');
        if (!b || b.disabled) return;
        state.month = b.dataset.month; // exactly one month; replaces any previous choice
        renderMonths();
    });
    $('#monthBack').addEventListener('click', () => go(1));
    monthNext.addEventListener('click', async () => {
        if (!state.month) return;
        busy(monthNext, true, 'Loading…');
        monthErr.textContent = '';
        try {
            state.quote = await api('/summary', authPayload({
                vehicle_id: state.vehicleId,
                month: state.month,
            }));
            renderSummary(state.quote);
            go(3);
        } catch (err) {
            monthErr.textContent = err.message;
            if (err.status === 409 && state.driver) {
                // Month was just paid elsewhere: refresh the paid list.
                api('/verify', authPayload({ vehicle_id: state.vehicleId }))
                    .then((r) => { state.months = r.months || null; state.month = ''; renderMonths(); monthErr.textContent = err.message; })
                    .catch(() => {});
            }
        } finally {
            busy(monthNext, false);
            updateMonthBar();
        }
    });

    // ---------- Step 3: summary ----------

    function renderSummary(q) {
        const d = q.driver, l = q.lines;
        const initials = d.name.split(/\s+/).map((w) => w[0]).slice(0, 2).join('').toUpperCase();
        const roleLabel = d.account_role === 'owner' ? 'Owner' : 'Driver';

        $('#sumDriver').innerHTML = `
            <div class="sum-top">
                <span class="avatar">${esc(initials)}</span>
                <div>
                    <div class="d-name">${esc(d.name)}</div>
                    <div class="d-nic mono">${esc(roleLabel)} · NIC: ${esc(d.nic)}</div>
                </div>
                <div class="vh">Vehicle<b class="mono">${esc(d.vehicle_no)}</b></div>
            </div>
            <div class="chips-l">Payment month: <b>${esc(q.month_label)}</b> (1 month)</div>
            <div class="chips">
                <span class="chip">${I.cal}${esc(q.period_label)}</span>
            </div>`;

        $('#sumLines').innerHTML =
            `<div class="line"><span>Monthly fleet fee · ${esc(q.month_label)}</span><b>${money(l.fee)}</b></div>`;
        $('#sumTotal').textContent = money(q.total);
        $('#sumErr').textContent = '';
    }

    $('#sumBack').addEventListener('click', () => go(2));
    $('#payNow').addEventListener('click', pay);

    // ---------- Step 4: pay ----------

    function showPay(which) {
        ['Connecting', 'Success', 'Failed'].forEach((n) => { $('#pay' + n).hidden = n.toLowerCase() !== which; });
    }

    async function pay() {
        go(4);
        showPay('connecting');
        const heading = $('#payConnecting h2');
        if (heading) heading.textContent = 'Connecting to secure gateway…';
        try {
            const data = await api('/start', authPayload({
                vehicle_id: state.vehicleId,
                month: state.month,
            }));
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = data.checkout_url;
            Object.entries(data.fields).forEach(([k, v]) => {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = k;
                inp.value = v;
                form.appendChild(inp);
            });
            document.body.appendChild(form);
            form.submit();
        } catch (e) {
            $('#failMsg').textContent = e.message;
            showPay('failed');
        }
    }

    async function pollPaymentStatus(ref) {
        go(4);
        showPay('connecting');
        const heading = $('#payConnecting h2');
        if (heading) heading.textContent = 'Confirming your payment…';

        for (let attempt = 0; attempt < 20; attempt++) {
            try {
                const r = await api(`/status?ref=${encodeURIComponent(ref)}`);
                if (r.status === 'success') {
                    state.receipt = r;
                    $('#okSub').textContent = `Vehicle ${r.vehicle_no} is now eligible for cycles from ${r.valid_from} to ${r.valid_until}.`;
                    $('#okRef').textContent = r.reference;
                    $('#okDate').textContent = r.paid_at_label.replace(/\b(am|pm)\b/i, (x) => x.toUpperCase());
                    const monthEl = $('#okMonth');
                    if (monthEl) monthEl.textContent = r.month_label || '';
                    const cycleEl = $('#okCycle');
                    if (cycleEl) cycleEl.textContent = r.period_label;
                    $('#okAmt').textContent = money(r.amount);
                    showPay('success');
                    return;
                }
                if (r.status === 'failed' || r.status === 'cancelled' || r.status === 'chargedback') {
                    $('#failMsg').textContent = r.status === 'cancelled'
                        ? 'Payment was cancelled before completion.'
                        : 'Payment was declined by the gateway. Please try again.';
                    showPay('failed');
                    return;
                }
            } catch (err) {
                $('#failMsg').textContent = err.message;
                showPay('failed');
                return;
            }
            await new Promise((res) => setTimeout(res, 2000));
        }

        $('#failMsg').textContent = 'Still waiting for PayHere confirmation. Check http://127.0.0.1:4040 for POST /pay/notify.';
        showPay('failed');
    }

    $('#retryPay').addEventListener('click', () => {
        if (state.driver) pay();
        else window.location.href = BASE;
    });
    $('#failBack').addEventListener('click', () => {
        if (state.quote) go(3);
        else window.location.href = BASE;
    });
    $('#dlReceipt').addEventListener('click', () =>
        window.open(`${BASE}/receipt?ref=${encodeURIComponent(state.receipt.reference)}&print=1`, '_blank'));
    $('#toHome').addEventListener('click', () => { window.location.href = HOME; });

    // Handle PayHere return/cancel OR auto-verify NIC when launched from Owner/Driver portal
    const params = new URLSearchParams(window.location.search);
    const returnedRef = (params.get('ref') || '').trim();
    if (params.get('returned') === '1' && returnedRef) {
        pollPaymentStatus(returnedRef);
    } else if (params.get('cancelled') === '1') {
        go(4);
        $('#failMsg').textContent = 'Payment was cancelled. You can try again anytime.';
        showPay('failed');
    } else {
        const prefillVehicleId = Number(app.dataset.prefillVehicleId || params.get('vehicle_id') || 0);
        if (isLoggedIn) {
            verifySelf(prefillVehicleId);
        }
    }
})();
