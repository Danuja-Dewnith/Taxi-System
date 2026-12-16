(() => {
    'use strict';

    const app  = document.getElementById('pay-app');
    const BASE = app.dataset.base;
    const HOME = app.dataset.home;
    const CSRF = document.querySelector('meta[name="csrf-token"]').content;

    const $ = (s) => app.querySelector(s);
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g,
        (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const money  = (n) => 'LKR ' + Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const money0 = (n) => 'LKR ' + Number(n).toLocaleString('en-US');
    const MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    const svg = (d, extra = '') =>
        `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" ${extra}>${d}</svg>`;
    const I = {
        check: svg('<path d="M5 12l5 5 9-10"/>', 'stroke-width="3.4"'),
        okCircle: svg('<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>'),
        lock: svg('<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/>'),
        car: svg('<path d="M5 17H3v-5l2-5h14l2 5v5h-2"/><circle cx="7.5" cy="17" r="1.8"/><circle cx="16.5" cy="17" r="1.8"/>'),
        phone: svg('<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"/>'),
        cal: svg('<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>'),
        arrow: svg('<path d="M5 12h14M13 6l6 6-6 6"/>', 'stroke-width="2.4"'),
    };

    const state = {
        step: 1, driver: null, year: null, years: [], fee: 4500,
        grid: {}, selected: new Set(), quote: null,
    };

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
        if (on) {
            btn.dataset.html = btn.innerHTML;
            btn.innerHTML = `<span class="spin"></span><span>${label}</span>`;
        } else if (btn.dataset.html) {
            btn.innerHTML = btn.dataset.html;
        }
        btn.disabled = on;
    }

    const labelOf = (key) => { const [y, m] = key.split('-'); return `${MON[+m - 1]} ${y}`; };

    /** "Mar, Apr 2026" (same year) or "Dec 2025, Jan 2026" */
    function periodLabel(keys) {
        const k = [...keys].sort();
        const years = new Set(k.map((x) => x.slice(0, 4)));
        return years.size === 1
            ? `${k.map((x) => MON[+x.slice(5) - 1]).join(', ')} ${k[0].slice(0, 4)}`
            : k.map(labelOf).join(', ');
    }

    /** "Mar & Apr 2026", "Mar, Apr & May 2026" */
    function sentence(keys) {
        const k = [...keys].sort();
        const years = new Set(k.map((x) => x.slice(0, 4)));
        const names = years.size === 1 ? k.map((x) => MON[+x.slice(5) - 1]) : k.map(labelOf);
        const list = names.length > 1 ? `${names.slice(0, -1).join(', ')} & ${names.at(-1)}` : names[0];
        return years.size === 1 ? `${list} ${k[0].slice(0, 4)}` : list;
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

    // ---------- Step 1: verify ----------

    const nicIn = $('#nic'), nicBtn = $('#nicBtn'), nicErr = $('#nicErr'), nicOut = $('#nicResult');

    async function checkNic() {
        const nic = nicIn.value.replace(/\s+/g, '').toUpperCase();
        nicIn.value = nic;
        nicOut.hidden = true;
        nicErr.textContent = '';

        if (!/^(\d{9}[VX]|\d{12})$/.test(nic)) {
            nicErr.textContent = 'Enter a valid NIC: 9 digits + V/X, or 12 digits.';
            return;
        }
        busy(nicBtn, true, 'Checking…');
        try {
            const { driver } = await api('/verify', { nic });
            state.driver = driver;
            state.grid = {}; state.selected.clear();
            renderDriver(driver);
        } catch (e) {
            if (e.status === 404) {
                nicOut.innerHTML = `<div class="not-found">No driver found for NIC ${esc(nic)}. Check the number and try again.</div>`;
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
        nicOut.innerHTML = `
            <div class="driver-card">
                <div class="d-top">
                    <span class="avatar">${esc(initials)}</span>
                    <div><div class="d-name">${esc(d.name)}</div><div class="d-nic mono">${esc(d.nic)}</div></div>
                    <span class="status ${esc(d.status)}">${d.status === 'active' ? I.okCircle : ''}${esc(d.status)}</span>
                </div>
                <div class="d-grid">
                    <div><div class="k">${I.car}Vehicle number</div><div class="v mono">${esc(d.vehicle_no)}</div></div>
                    <div><div class="k">${I.car}Vehicle type</div><div class="v">${esc(d.vehicle_type)}</div></div>
                    <div><div class="k">${I.phone}Phone</div><div class="v mono">${esc(d.phone)}</div></div>
                </div>
            </div>
            <p class="confirm-q">Are these details correct?</p>
            <div class="confirm-btns">
                <button type="button" class="btn btn-y" data-act="yes">Yes, continue ${I.arrow}</button>
                <button type="button" class="btn btn-o" data-act="no">No, re-enter NIC</button>
            </div>`;
        nicOut.hidden = false;
    }

    nicBtn.addEventListener('click', checkNic);
    nicIn.addEventListener('keydown', (e) => { if (e.key === 'Enter') checkNic(); });
    nicOut.addEventListener('click', async (e) => {
        const act = e.target.closest('[data-act]')?.dataset.act;
        if (act === 'no') { nicOut.hidden = true; nicIn.value = ''; nicIn.focus(); }
        if (act === 'yes') {
            const btn = e.target.closest('[data-act]');
            busy(btn, true, 'Loading…');
            try { await loadYear(state.year ?? new Date().getFullYear()); go(2); }
            catch (err) { nicErr.textContent = err.message; }
            finally { busy(btn, false); }
        }
    });

    // ---------- Step 2: period ----------

    async function loadYear(year) {
        if (!state.grid[year]) {
            const d = await api(`/months?nic=${encodeURIComponent(state.driver.nic)}&year=${year}`);
            state.grid[year] = d.months;
            state.years = d.years;
            state.fee = d.fee;
        }
        state.year = year;
        renderMonths();
    }

    function renderMonths() {
        $('#monthSub').innerHTML =
            `Select one or more months to pay for <b>${esc(state.driver.name)}</b> (${esc(state.driver.vehicle_no)}).`;

        $('#yearToggle').innerHTML = state.years
            .map((y) => `<button type="button" data-year="${y}" class="${y === state.year ? 'on' : ''}">${y}</button>`).join('');

        $('#monthGrid').innerHTML = state.grid[state.year].map((m) => {
            const sel = state.selected.has(m.key);
            const off = m.state === 'paid' || m.state === 'unavailable';
            let ic = '', sub;
            if (m.state === 'paid')             { ic = I.okCircle; sub = 'Paid'; }
            else if (m.state === 'unavailable') { ic = I.lock;     sub = 'Unavailable'; }
            else if (sel)                       { ic = `<span class="tick">${I.check}</span>`; sub = m.state === 'expired' ? 'Expired · Selected' : 'Selected'; }
            else                                { sub = m.state === 'expired' ? 'Expired' : money0(m.amount); }

            return `<button type="button" class="mo m-${m.state}${sel ? ' is-sel' : ''}" data-key="${m.key}"
                        ${off ? 'disabled' : `aria-pressed="${sel}"`}>
                        <span class="n">${esc(m.label)}</span><span class="ic">${ic}</span><span class="s">${sub}</span>
                    </button>`;
        }).join('');

        const n = state.selected.size;
        $('#periodCount').textContent = n
            ? `${n} month${n > 1 ? 's' : ''} selected (${periodLabel([...state.selected])})`
            : 'No months selected';
        $('#periodTotal').textContent = money(n * state.fee);
        $('#periodNext').disabled = n === 0;
    }

    $('#yearToggle').addEventListener('click', async (e) => {
        const y = e.target.closest('[data-year]')?.dataset.year;
        if (y) { try { await loadYear(+y); } catch (err) { alert(err.message); } }
    });
    $('#monthGrid').addEventListener('click', (e) => {
        const key = e.target.closest('.mo:not([disabled])')?.dataset.key;
        if (!key) return;
        state.selected.has(key) ? state.selected.delete(key) : state.selected.add(key);
        renderMonths();
    });
    $('#periodBack').addEventListener('click', () => go(1));
    $('#periodNext').addEventListener('click', loadSummary);

    // ---------- Step 3: summary ----------

    async function loadSummary() {
        const btn = $('#periodNext');
        busy(btn, true, 'Loading…');
        try {
            state.quote = await api('/summary', { nic: state.driver.nic, months: [...state.selected].sort() });
            renderSummary(state.quote);
            go(3);
        } catch (e) {
            alert(e.message);
        } finally {
            busy(btn, false);
            $('#periodNext').disabled = state.selected.size === 0;
        }
    }

    function renderSummary(q) {
        const d = q.driver, l = q.lines;
        const initials = d.name.split(/\s+/).map((w) => w[0]).slice(0, 2).join('').toUpperCase();

        $('#sumDriver').innerHTML = `
            <div class="sum-top">
                <span class="avatar">${esc(initials)}</span>
                <div><div class="d-name">${esc(d.name)}</div><div class="d-nic mono">NIC: ${esc(d.nic)}</div></div>
                <div class="vh">Vehicle<b class="mono">${esc(d.vehicle_no)}</b></div>
            </div>
            <div class="chips-l">Selected period</div>
            <div class="chips">${q.months.map((m) => `<span class="chip">${I.cal}${esc(labelOf(m))}</span>`).join('')}</div>`;

        const lateLabel = q.expired.length === 1
            ? `Late fee (${labelOf(q.expired[0])} expired)`
            : `Late fee (${q.expired.length} months expired)`;

        $('#sumLines').innerHTML =
            `<div class="line"><span>Monthly fleet fee (${money0(l.unit_fee)} × ${l.count} month${l.count > 1 ? 's' : ''})</span><b>${money(l.fee)}</b></div>` +
            (l.late_fee > 0 ? `<div class="line"><span>${esc(lateLabel)}</span><b>${money(l.late_fee)}</b></div>` : '') +
            `<div class="line"><span>Gateway service charge</span><b>${money(l.gateway_fee)}</b></div>`;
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
        try {
            const r = await api('/confirm', { nic: state.driver.nic, months: [...state.selected].sort() });
            state.receipt = r;
            $('#okSub').textContent = `Your fleet dues for ${sentence(r.months)} are now settled.`;
            $('#okRef').textContent = r.reference;
            $('#okDate').textContent = r.paid_at_label.replace(/\b(am|pm)\b/i, (x) => x.toUpperCase());
            $('#okAmt').textContent = money(r.amount);
            state.selected.clear(); state.grid = {};
            showPay('success');
        } catch (e) {
            $('#failMsg').textContent = e.message;
            showPay('failed');
        }
    }

<<<<<<< Updated upstream
    $('#retryPay').addEventListener('click', pay);
    $('#failBack').addEventListener('click', () => go(3));
=======
    async function pollPaymentStatus(ref) {
        go(3);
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

        $('#failMsg').textContent = 'Still waiting for payment confirmation. Please check your payment status again shortly or contact support with your reference.';
        showPay('failed');
    }

    $('#retryPay').addEventListener('click', () => {
        if (state.driver) pay();
        else window.location.href = BASE;
    });
    $('#failBack').addEventListener('click', () => {
        if (state.quote) go(2);
        else window.location.href = BASE;
    });
>>>>>>> Stashed changes
    $('#dlReceipt').addEventListener('click', () =>
        window.open(`${BASE}/receipt?ref=${encodeURIComponent(state.receipt.reference)}&print=1`, '_blank', 'noopener'));
    $('#toHome').addEventListener('click', () => { window.location.href = HOME; });
})();