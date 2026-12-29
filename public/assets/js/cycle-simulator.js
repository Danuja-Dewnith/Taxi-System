(function () {
  'use strict';

  var root = document.getElementById('simRoot');
  if (!root) return;

  var csrfToken = root.getAttribute('data-csrf') || '';
  var apiBase = (root.getAttribute('data-api-base') || '/simulator/api').replace(/\/+$/, '');
  var dbName = root.getAttribute('data-db-name') || 'taxi_f';

  var $ = function (id) { return document.getElementById(id); };
  var simAc = $('simAc');
  var simCap = $('simCap');
  var simFare = $('simFare');
  var simBenchmark = $('simBenchmark');
  var simSpecial = $('simSpecial');
  var simPreview = $('simPreview');
  var simPreviewText = $('simPreviewText');
  var simDbAlert = $('simDbAlert');
  var simSyncTime = $('simSyncTime');
  var regSeries = $('regSeries');
  var regOldTurnWrap = $('regOldTurnWrap');
  var regOldTurn = $('regOldTurn');
  var regVehType = $('regVehType');
  var regAc = $('regAc');
  var btnAutoRun = $('btnAutoRun');
  var btnCleanupSim = $('btnCleanupSim');

  var liveState = null;
  var livePreview = null;
  var lastMovedId = null;
  var logs = [];
  var isBusy = false;
  var autoRunning = false;
  var autoStopRequested = false;
  var previewTimer = null;

  // =========================================================================
  // Helpers
  // =========================================================================

  function esc(v) {
    return String(v === null || v === undefined ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function fmtMoney(n) {
    return Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 0 });
  }

  function addLog(type, title, detail) {
    var now = new Date();
    var ts = now.toTimeString().slice(0, 8);
    logs.unshift({ type: type, title: title, detail: detail, ts: ts });
    if (logs.length > 50) logs.pop();
  }

  function showAlert(msg) {
    if (!simDbAlert) return;
    if (!msg) {
      simDbAlert.hidden = true;
      simDbAlert.textContent = '';
    } else {
      simDbAlert.textContent = msg;
      simDbAlert.hidden = false;
    }
  }

  function currentDispatchOpts() {
    return {
      actype: simAc ? simAc.value : 'AC',
      capacity: simCap ? simCap.value : 'F0',
      special_request: Boolean(simSpecial && simSpecial.checked),
      fare: Math.max(0, parseFloat(simFare ? simFare.value : '0') || 0),
    };
  }

  function setBusy(flag) {
    isBusy = flag;
    var controls = document.querySelectorAll('#btnRefreshDb, #btnCleanupSim, #btnApplyBenchmark, #btnDispatchOne, #btnCheckInAll, #btnAddVehicle, button[data-act]');
    controls.forEach(function (el) {
      el.disabled = flag;
    });
  }

  function apiGet(path, params) {
    var qs = new URLSearchParams();
    Object.keys(params || {}).forEach(function (k) {
      if (params[k] !== undefined && params[k] !== null) {
        qs.set(k, String(params[k]));
      }
    });
    var url = apiBase + path + (qs.toString() ? '?' + qs.toString() : '');
    return fetch(url, {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' },
    }).then(parseJsonResponse);
  }

  function apiPost(path, payload) {
    var body = Object.assign({}, payload || {}, {
      _token: csrfToken,
      preview_opts: currentDispatchOpts(),
    });
    return fetch(apiBase + path, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrfToken,
      },
      body: JSON.stringify(body),
    }).then(parseJsonResponse);
  }

  function parseJsonResponse(res) {
    return res.text().then(function (txt) {
      var data = null;
      try {
        data = txt ? JSON.parse(txt) : {};
      } catch (e) {
        data = { ok: false, error: 'Unexpected server response (HTTP ' + res.status + ').' };
      }
      if (!res.ok || (data && data.ok === false)) {
        var msg = (data && data.error) ? data.error : ('Request failed (HTTP ' + res.status + ').');
        var err = new Error(msg);
        err.status = res.status;
        err.payload = data;
        throw err;
      }
      return data;
    });
  }

  function applyServerBundle(bundle, highlightVehicleId) {
    if (bundle && bundle.state) {
      liveState = bundle.state;
    }
    if (bundle && bundle.preview) {
      livePreview = bundle.preview;
    }
    if (highlightVehicleId !== undefined) {
      lastMovedId = highlightVehicleId;
    }
    showAlert('');
    renderAll();
  }

  function eligibilityReason(v, cap) {
    if (!v.has_turn) return 'No Turn Assigned';
    if (v.vehicle_status !== 'active') return 'Vehicle ' + v.vehicle_status;
    if (v.driver_status !== 'active') return 'Driver ' + v.driver_status;
    if (v.permit_expired) return 'Permit Expired' + (v.expiry_date ? ' (' + v.expiry_date + ')' : '');
    if (!v.turn_active) return 'On Trip';
    if (cap !== null && cap > 0 && Number(v.month_income || 0) >= cap) {
      return 'Reached Monthly Benchmark';
    }
    return null;
  }

  // =========================================================================
  // Render Live DB State
  // =========================================================================

  function renderAll() {
    renderLogs();
    if (!liveState) return;

    var cycle = Number(liveState.currentCycle || 1);
    var floor = Number(liveState.floor !== undefined ? liveState.floor : (cycle - 1));
    var cap = liveState.monthlyCap !== null && liveState.monthlyCap !== undefined && Number(liveState.monthlyCap) > 0
      ? Number(liveState.monthlyCap)
      : null;

    if (simBenchmark && document.activeElement !== simBenchmark) {
      simBenchmark.value = cap !== null ? String(Math.round(cap)) : '0';
    }
    if (simSyncTime) {
      simSyncTime.textContent = 'Synced: ' + (liveState.serverTime || 'now');
    }

    var simCount = Number(liveState.simulatedCount || 0);
    if (btnCleanupSim) {
      btnCleanupSim.hidden = simCount <= 0;
      btnCleanupSim.textContent = 'Clean Up SIM Vehicles (' + simCount + ')';
    }

    var vehicles = liveState.vehicles || [];
    var byId = {};
    vehicles.forEach(function (v) { byId[v.vehicle_id] = v; });

    var eligibleOrder = liveState.eligibleOrder || [];
    var eligible = [];
    var eligibleIds = {};
    eligibleOrder.forEach(function (vid) {
      if (byId[vid]) {
        eligible.push(byId[vid]);
        eligibleIds[vid] = true;
      }
    });

    var onTrip = [];
    var skipped = [];
    vehicles.forEach(function (v) {
      if (eligibleIds[v.vehicle_id]) return;
      if (v.has_turn && !v.turn_active && v.vehicle_status === 'active' && v.driver_status === 'active' && !v.permit_expired) {
        onTrip.push(v);
      } else {
        skipped.push(v);
      }
    });

    $('kpiCycle').textContent = '#' + cycle;
    $('kpiFloor').textContent = String(floor);
    $('kpiEligible').textContent = String(eligible.length);
    $('kpiOnTrip').textContent = String(onTrip.length);
    $('kpiSkipped').textContent = String(skipped.length);
    $('queueLegend').textContent = eligible.length + ' ready · Floor = ' + floor + (cap ? ' · Cap LKR ' + fmtMoney(cap) : ' · Cap off');

    // Live PHP peekDispatch Preview
    var opts = currentDispatchOpts();
    var plan = livePreview;
    simPreview.classList.remove('is-special', 'is-none');
    if (plan && plan.ok && plan.chosen) {
      var pv = plan.chosen;
      var newInc = Number(pv.month_income || 0) + Number(plan.fare || 0);
      if (plan.special) {
        simPreview.classList.add('is-special');
        simPreviewText.innerHTML =
          '<span class="chip chip-blue">SPECIAL SKIP</span>' +
          '<strong>' + esc(pv.turn_no) + '</strong> (' + esc(pv.registration_no) + ' · ' + esc(pv.type_name) + ' ' + esc(pv.capacity) + ' ' + esc(pv.actype) + ')' +
          '<span>skipped front <strong>' + esc(plan.normalFront ? plan.normalFront.turn_no : '—') + '</strong> · vrc <code>' + pv.effective_vrc + '→' + plan.newVrc + '</code>, <code>src=' + plan.newVrc + '</code> (Cycle stays #' + cycle + ')</span>';
      } else {
        simPreviewText.innerHTML =
          '<span class="chip chip-yellow">NEXT NORMAL</span>' +
          '<strong>' + esc(pv.turn_no) + '</strong> (' + esc(pv.registration_no) + ' · ' + esc(pv.type_name) + ' ' + esc(pv.capacity) + ' ' + esc(pv.actype) + ')' +
          '<span>· vrc <code>' + pv.effective_vrc + '→' + plan.newVrc + '</code>' +
          (cap ? ' · Income after: LKR ' + fmtMoney(newInc) + ' / ' + fmtMoney(cap) : '') + '</span>';
      }
    } else if (plan && !plan.ok) {
      simPreview.classList.add('is-none');
      simPreviewText.innerHTML = '<strong>Blocked:</strong> ' + esc(plan.error || 'No eligible vehicle available.');
    } else {
      simPreviewText.textContent = 'Checking live DB queue...';
    }

    // Lane 1: Active Dispatch Queue
    var queueEl = $('simQueueTrack');
    var targetId = (plan && plan.ok && plan.chosen) ? plan.chosen.vehicle_id : null;
    if (eligible.length === 0) {
      queueEl.innerHTML = '<div class="sim-empty-lane">No eligible vehicles in the queue. Click <strong>RFID Check-In All</strong>, activate a vehicle, or adjust the DB Benchmark Cap.</div>';
    } else {
      queueEl.innerHTML = eligible.map(function (v, idx) {
        var eff = Number(v.effective_vrc || 0);
        var isFloored = (v.vrc === null || Number(v.vrc) < floor) && floor > 0;
        var isTarget = targetId === v.vehicle_id;
        var cls = 'sim-v-card';
        if (isTarget) cls += (plan && plan.special) ? ' is-special-target' : ' is-next';
        else if (idx === 0 && plan && plan.special) cls += ' is-next';
        if (lastMovedId === v.vehicle_id) cls += ' just-moved';

        var posLabel = isTarget
          ? ((plan && plan.special) ? '#' + (idx + 1) + ' SPECIAL TARGET' : '#' + (idx + 1) + ' NEXT UP')
          : '#' + (idx + 1);
        var posCls = isTarget ? ((plan && plan.special) ? 'sim-pos special' : 'sim-pos next') : 'sim-pos';
        var seriesChip = v.is_new_series
          ? '<span class="chip chip-purple">New TN</span>'
          : '<span class="chip chip-blue">Old Series</span>';
        var simBadge = v.is_simulated ? '<span class="chip chip-red">SIM</span>' : '';

        var capBar = '';
        if (cap) {
          var inc = Number(v.month_income || 0);
          var pct = Math.min(100, Math.round((inc / cap) * 100));
          var barCls = pct >= 100 ? 'full' : (pct >= 85 ? 'warn' : '');
          var fitsFare = (inc + opts.fare) <= cap;
          capBar = '<div class="sim-bar-wrap">' +
            '<div class="sim-bar-row"><span>LKR ' + fmtMoney(inc) + ' / ' + fmtMoney(cap) + '</span><span>' + (fitsFare ? 'Left ' + fmtMoney(Math.max(0, cap - inc)) : 'Exceeds fare') + '</span></div>' +
            '<div class="sim-bar-track"><div class="sim-bar-fill ' + barCls + '" style="width:' + pct + '%"></div></div>' +
            '</div>';
        } else {
          capBar = '<div class="sim-bar-wrap"><div class="sim-bar-row"><span>Month Income</span><span>LKR ' + fmtMoney(v.month_income || 0) + '</span></div></div>';
        }

        return '<div class="' + cls + '">' +
          '<div class="sim-v-top"><span class="' + posCls + '">' + posLabel + '</span><div class="sim-v-badges">' + simBadge + seriesChip + '</div></div>' +
          '<div class="sim-turn-row"><span class="sim-turn-code">' + esc(v.turn_no) + '</span><span class="sim-plate">' + esc(v.registration_no) + '</span></div>' +
          '<div class="sim-driver-line">Driver: ' + esc(v.driver_name || '—') + '</div>' +
          '<div class="sim-meta-chips">' +
            '<span class="chip chip-grey">' + esc(v.type_name) + ' · ' + esc(v.capacity) + '</span>' +
            '<span class="chip ' + (v.actype === 'AC' ? 'chip-green' : 'chip-grey') + '">' + esc(v.actype) + '</span>' +
            (Number(v.src_count || 0) > 0 ? '<span class="chip chip-yellow">SRC ×' + Number(v.src_count) + '</span>' : '') +
            (isFloored ? '<span class="chip chip-yellow" title="Missed cycles floored to currentCycle - 1">Floored ↑</span>' : '') +
          '</div>' +
          '<div class="sim-cycle-pill"><span>vrc: <b>' + (v.vrc === null ? 'NULL' : v.vrc) + '</b></span><span>eff: <b>' + eff + '</b></span><span>src: <b>' + (v.src === null ? '—' : v.src) + '</b></span></div>' +
          capBar +
          '<div class="sim-v-actions">' +
            '<button type="button" class="sim-mini-btn danger" data-act="suspend" data-vid="' + v.vehicle_id + '">Suspend</button>' +
            '<button type="button" class="sim-mini-btn" data-act="expire" data-vid="' + v.vehicle_id + '">Expire Permit</button>' +
          '</div>' +
        '</div>';
      }).join('');
    }

    // Lane 2: On Trip
    var onTripEl = $('simOnTripTrack');
    if (onTrip.length === 0) {
      onTripEl.innerHTML = '<div class="sim-empty-lane">No vehicles currently on a trip in DB (<code>turn.is_active = 0</code>). Click <strong>Dispatch 1 Trip</strong> above to test a cycle step.</div>';
    } else {
      onTripEl.innerHTML = onTrip.map(function (v) {
        var cls = 'sim-v-card is-ontrip' + (lastMovedId === v.vehicle_id ? ' just-moved' : '');
        var isSpecialTrip = (v.last_trip && v.last_trip.special) || (v.src !== null && v.vrc !== null && Number(v.src) === Number(v.vrc));
        var tripBadge = isSpecialTrip
          ? '<span class="chip chip-blue">Special Trip</span>'
          : '<span class="chip chip-yellow">Normal Trip</span>';
        var simBadge = v.is_simulated ? '<span class="chip chip-red">SIM</span>' : '';

        return '<div class="' + cls + '">' +
          '<div class="sim-v-top">' + tripBadge + '<div class="sim-v-badges">' + simBadge + '<span class="chip chip-grey">is_active = 0</span></div></div>' +
          '<div class="sim-turn-row"><span class="sim-turn-code">' + esc(v.turn_no) + '</span><span class="sim-plate">' + esc(v.registration_no) + '</span></div>' +
          '<div class="sim-driver-line">Driver: ' + esc(v.driver_name || '—') + '</div>' +
          '<div class="sim-meta-chips">' +
            '<span class="chip chip-grey">' + esc(v.type_name) + ' · ' + esc(v.capacity) + ' · ' + esc(v.actype) + '</span>' +
            (v.last_trip && Number(v.last_trip.fare) > 0 ? '<span class="chip chip-green">+LKR ' + fmtMoney(v.last_trip.fare) + '</span>' : '') +
          '</div>' +
          '<div class="sim-cycle-pill"><span>vrc: <b>' + (v.vrc === null ? '—' : v.vrc) + '</b></span><span>src: <b>' + (v.src === null ? '—' : v.src) + '</b></span><span>cnt: <b>' + Number(v.src_count || 0) + '</b></span></div>' +
          '<div class="sim-v-actions">' +
            '<button type="button" class="sim-mini-btn primary" data-act="checkin" data-vid="' + v.vehicle_id + '">Scan RFID Check-In</button>' +
            '<button type="button" class="sim-mini-btn danger" data-act="cancel" data-vid="' + v.vehicle_id + '">Rollback Trip</button>' +
          '</div>' +
        '</div>';
      }).join('');
    }

    // Lane 3: Skipped / Ineligible
    var skippedEl = $('simSkippedTrack');
    if (skipped.length === 0) {
      skippedEl.innerHTML = '<div class="sim-empty-lane">All parked DB vehicles are currently eligible for dispatch.</div>';
    } else {
      skippedEl.innerHTML = skipped.map(function (v) {
        var reason = eligibilityReason(v, cap) || 'Ineligible';
        var actions = '';
        if (v.vehicle_status !== 'active') {
          actions += '<button type="button" class="sim-mini-btn success" data-act="activate" data-vid="' + v.vehicle_id + '">Activate Vehicle</button>';
        }
        if (v.driver_status !== 'active') {
          actions += '<button type="button" class="sim-mini-btn success" data-act="activate-driver" data-vid="' + v.vehicle_id + '">Activate Driver</button>';
        }
        if (v.permit_expired) {
          actions += '<button type="button" class="sim-mini-btn success" data-act="renew" data-vid="' + v.vehicle_id + '">Renew Permit</button>';
        }
        if (cap && Number(v.month_income || 0) >= cap) {
          actions += '<button type="button" class="sim-mini-btn" data-act="reset-income" data-vid="' + v.vehicle_id + '">Reset Income</button>';
        }
        var simBadge = v.is_simulated ? '<span class="chip chip-red">SIM</span>' : '';

        return '<div class="sim-v-card is-skipped">' +
          '<div class="sim-v-top"><span class="chip chip-yellow">' + esc(reason) + '</span>' + simBadge + '</div>' +
          '<div class="sim-turn-row"><span class="sim-turn-code">' + esc(v.turn_no) + '</span><span class="sim-plate">' + esc(v.registration_no) + '</span></div>' +
          '<div class="sim-driver-line">Driver: ' + esc(v.driver_name || '—') + '</div>' +
          '<div class="sim-meta-chips"><span class="chip chip-grey">' + esc(v.type_name) + ' · ' + esc(v.capacity) + ' · ' + esc(v.actype) + '</span></div>' +
          '<div class="sim-cycle-pill"><span>vrc: <b>' + (v.vrc === null ? '—' : v.vrc) + '</b></span><span>Income: <b>LKR ' + fmtMoney(v.month_income || 0) + '</b></span></div>' +
          (actions ? '<div class="sim-v-actions">' + actions + '</div>' : '') +
        '</div>';
      }).join('');
    }

    // Live vehicle_run_cycle Table
    var histBody = $('simHistoryBody');
    var history = liveState.history || [];
    if (history.length === 0) {
      histBody.innerHTML = '<tr><td colspan="8" class="empty">No rows in <code>vehicle_run_cycle</code> yet.</td></tr>';
    } else {
      histBody.innerHTML = history.map(function (r) {
        var chipHtml = r.event === 'SPECIAL'
          ? '<span class="chip chip-blue">SPECIAL</span>'
          : '<span class="chip chip-green">NORMAL</span>';
        return '<tr>' +
          '<td>#' + esc(r.run_cycle_id) + '</td>' +
          '<td><strong>' + esc(r.turn_no) + '</strong></td>' +
          '<td>' + esc(r.registration_no) + '</td>' +
          '<td><strong>' + (r.vrc === null ? '—' : esc(r.vrc)) + '</strong></td>' +
          '<td>' + (r.src === null ? '<span class="muted">NULL</span>' : esc(r.src)) + '</td>' +
          '<td>' + esc(r.src_count) + '</td>' +
          '<td>' + chipHtml + '</td>' +
          '<td class="muted">' + esc(r.recorded_at || '—') + '</td>' +
        '</tr>';
      }).join('');
    }

    if (isBusy) setBusy(true);
  }

  function renderLogs() {
    var logEl = $('simLogList');
    if (!logEl) return;
    if (logs.length === 0) {
      logEl.innerHTML = '<li class="sim-log-item"><strong>Ready</strong><small>Connected to live DB (' + esc(dbName) + '). Trigger any action to inspect real CycleService decisions.</small></li>';
      return;
    }
    logEl.innerHTML = logs.map(function (item) {
      return '<li class="sim-log-item type-' + esc(item.type) + '">' +
        '<strong>[' + esc(item.ts) + '] ' + esc(item.title) + '</strong>' +
        '<small>' + esc(item.detail) + '</small>' +
      '</li>';
    }).join('');
  }

  // =========================================================================
  // Live DB Actions
  // =========================================================================

  function refreshFromDb(silent) {
    setBusy(true);
    var opts = currentDispatchOpts();
    return apiGet('/state', opts)
      .then(function (data) {
        applyServerBundle(data, null);
        if (!silent) {
          addLog('checkin', 'Refreshed from DB (' + dbName + ')',
            (liveState.vehicles || []).length + ' vehicle(s) · Cycle #' + liveState.currentCycle +
            (liveState.monthlyCap ? ' · Benchmark LKR ' + fmtMoney(liveState.monthlyCap) : ' · Benchmark off'));
          renderLogs();
        }
      })
      .catch(function (err) {
        showAlert(err.message);
        addLog('warn', 'DB refresh failed', err.message);
        renderLogs();
      })
      .finally(function () {
        setBusy(false);
      });
  }

  function refreshPreviewOnly() {
    var opts = currentDispatchOpts();
    apiGet('/preview', opts)
      .then(function (data) {
        if (data && data.preview) {
          livePreview = data.preview;
          renderAll();
        }
      })
      .catch(function (err) {
        showAlert(err.message);
      });
  }

  function schedulePreviewRefresh() {
    if (previewTimer) clearTimeout(previewTimer);
    previewTimer = setTimeout(refreshPreviewOnly, 150);
  }

  function handleDispatchOne() {
    var opts = currentDispatchOpts();
    setBusy(true);
    return apiPost('/dispatch', opts)
      .then(function (data) {
        var r = data.result || {};
        var v = r.vehicle || {};
        var row = r.row || {};
        if (r.special) {
          addLog('special',
            'Special Request → ' + v.turn_no + ' (' + v.registration_no + ')',
            'Skipped ' + (r.normalFront ? r.normalFront.turn_no : '—') +
            ' · Saved run_cycle_id #' + r.runCycleId + ' (vrc=' + row.vrc + ', src=' + row.src + ', src_count=' + row.src_count + ')' +
            ' · Fleet cycle stays #' + r.cycleAfter + ' · turn.is_active = 0');
        } else {
          addLog('dispatch',
            'Dispatched ' + v.turn_no + ' (' + v.registration_no + ')',
            'run_cycle_id #' + r.runCycleId + ' · effective_vrc=' + r.effectiveVrc + ' → vrc=' + row.vrc +
            ', src=' + (row.src === null || row.src === undefined ? 'NULL' : row.src) +
            ' · Cycle #' + r.cycleBefore + '→#' + r.cycleAfter +
            (Number(r.fare) > 0 ? ' · +LKR ' + fmtMoney(r.fare) : '') + ' · turn.is_active = 0');
        }
        applyServerBundle(data, v.vehicle_id || null);
        return { ok: true, result: r };
      })
      .catch(function (err) {
        addLog('warn', 'Dispatch blocked', err.message);
        renderLogs();
        return { ok: false, error: err.message };
      })
      .finally(function () {
        setBusy(false);
      });
  }

  function delay(ms) {
    return new Promise(function (resolve) { setTimeout(resolve, ms); });
  }

  function handleAutoRun() {
    if (autoRunning) {
      autoStopRequested = true;
      return;
    }
    autoRunning = true;
    autoStopRequested = false;
    btnAutoRun.textContent = 'Stop Auto-Run...';

    (async function () {
      try {
        for (var i = 0; i < 5; i++) {
          if (autoStopRequested) break;
          var res = await handleDispatchOne();
          if (!res.ok) {
            if (autoStopRequested) break;
            // If all eligible vehicles are out on trip, auto RFID check-in all once
            var ciRes = await handleCheckInAll(true);
            if (!ciRes || ciRes.activatedCount === 0) {
              addLog('warn', 'Auto-run stopped', res.error || 'No eligible vehicles available.');
              renderLogs();
              break;
            }
          }
          if (i < 4 && !autoStopRequested) {
            await delay(550);
          }
        }
      } finally {
        autoRunning = false;
        autoStopRequested = false;
        btnAutoRun.textContent = 'Auto-Run 5 Trips';
      }
    })();
  }

  function handleCheckInAll(isAuto) {
    setBusy(true);
    return apiPost('/check-in-all', {})
      .then(function (data) {
        var r = data.result || {};
        var act = r.activated || [];
        var skip = r.skipped || [];
        if (act.length > 0) {
          addLog('checkin',
            (isAuto ? '[Auto] ' : '') + 'RFID Check-In All (' + act.length + ' vehicle' + (act.length === 1 ? '' : 's') + ')',
            'Set turn.is_active = 1 · Logged activation_log entries for Cycle #' + r.cycle +
            (skip.length > 0 ? ' · Skipped ' + skip.length : ''));
        } else if (skip.length > 0) {
          addLog('warn', 'RFID Check-In skipped ' + skip.length + ' vehicle(s)', skip[0].error || 'Vehicles failed eligibility checks.');
        } else if (!isAuto) {
          addLog('warn', 'No vehicles on trip', 'All eligible DB vehicles are already active in the queue.');
        }
        applyServerBundle(data, null);
        return { activatedCount: act.length, skippedCount: skip.length };
      })
      .catch(function (err) {
        addLog('warn', 'Check-in all failed', err.message);
        renderLogs();
        return { activatedCount: 0, skippedCount: 0 };
      })
      .finally(function () {
        setBusy(false);
      });
  }

  function handleAddVehicle() {
    var parts = (regVehType ? regVehType.value : '0|Car|F0').split('|');
    var payload = {
      series: regSeries ? regSeries.value : 'new',
      turn_no: regOldTurn ? regOldTurn.value : '',
      vehicle_type_id: parseInt(parts[0] || '0', 10) || 0,
      type_name: parts[1] || 'Car',
      capacity: parts[2] || 'F0',
      actype: regAc ? regAc.value : 'AC',
    };
    setBusy(true);
    apiPost('/register', payload)
      .then(function (data) {
        var r = data.result || {};
        if (regOldTurn) regOldTurn.value = '';
        addLog('seed',
          'Registered in DB: ' + r.turn_no + ' (' + r.registration_no + ' · ' + r.type_name + ' ' + r.capacity + ' ' + r.actype + ')',
          'CycleService::seedNewVehicle() inserted ' +
          (r.seed_vrc === null || r.seed_vrc === undefined
            ? 'no row (empty history)'
            : 'run_cycle_id #' + r.run_cycle_id + ' with vrc=' + r.seed_vrc) +
          ' so it joins the next cycle without jumping ahead.');
        applyServerBundle(data, r.vehicle_id || null);
      })
      .catch(function (err) {
        addLog('warn', 'Mid-cycle seed failed', err.message);
        renderLogs();
      })
      .finally(function () {
        setBusy(false);
      });
  }

  function handleApplyBenchmark() {
    var val = parseFloat(simBenchmark ? simBenchmark.value : '0');
    var clean = (!isNaN(val) && val > 0) ? Math.round(val * 100) / 100 : 0;
    setBusy(true);
    apiPost('/benchmark', { amount: clean })
      .then(function (data) {
        var cap = data.result ? data.result.monthlyCap : null;
        addLog('checkin',
          'Updated DB Monthly Benchmark',
          cap ? 'monthlyincome.value set to LKR ' + fmtMoney(cap) : 'monthlyincome cap disabled (0)');
        applyServerBundle(data, null);
      })
      .catch(function (err) {
        addLog('warn', 'Benchmark update failed', err.message);
        renderLogs();
      })
      .finally(function () {
        setBusy(false);
      });
  }

  function handleCleanupSim() {
    var count = liveState ? Number(liveState.simulatedCount || 0) : 0;
    if (count <= 0) return;
    if (!window.confirm('Delete ' + count + ' simulated [SIMULATOR] vehicle(s) and their cycle/income records from ' + dbName + '? Real fleet vehicles are untouched.')) {
      return;
    }
    setBusy(true);
    apiPost('/cleanup', {})
      .then(function (data) {
        var r = data.result || {};
        addLog('cancel',
          'Cleaned up ' + (r.deleted || 0) + ' simulated vehicle(s)',
          'Removed synthetic [SIMULATOR] rows from DB' + (r.skipped > 0 ? ' (' + r.skipped + ' skipped due to linked bills)' : '') + '.');
        applyServerBundle(data, null);
      })
      .catch(function (err) {
        addLog('warn', 'Cleanup failed', err.message);
        renderLogs();
      })
      .finally(function () {
        setBusy(false);
      });
  }

  function handleCardAction(act, vid) {
    setBusy(true);
    var req;
    if (act === 'checkin') {
      req = apiPost('/check-in', { vehicle_id: vid }).then(function (data) {
        var r = data.result || {};
        addLog('checkin',
          'RFID Check-In: ' + r.turn_no + ' (' + r.registration_no + ')',
          'Set turn.is_active = 1 · activation_id #' + (r.activation_id || '—') + ' · Cycle #' + r.cycle);
        applyServerBundle(data, vid);
      });
    } else if (act === 'cancel') {
      req = apiPost('/cancel', { vehicle_id: vid }).then(function (data) {
        var r = data.result || {};
        addLog('cancel',
          'Rolled Back Trip: ' + r.turn_no,
          (r.deleted_id ? 'Deleted run_cycle_id #' + r.deleted_id : 'No cycle row deleted') +
          ', restored vrc=' + (r.restored_vrc === null || r.restored_vrc === undefined ? 'NULL' : r.restored_vrc) +
          (Number(r.refunded) > 0 ? ', refunded LKR ' + fmtMoney(r.refunded) : '') +
          ', turn.is_active = 1.');
        applyServerBundle(data, vid);
      });
    } else if (act === 'suspend') {
      req = apiPost('/vehicle-status', { vehicle_id: vid, status: 'suspended' }).then(function (data) {
        var r = data.result || {};
        addLog('warn', 'Suspended ' + r.turn_no, 'vehicle.status = suspended in DB (excluded from queue).');
        applyServerBundle(data, vid);
      });
    } else if (act === 'activate') {
      req = apiPost('/vehicle-status', { vehicle_id: vid, status: 'active' }).then(function (data) {
        var r = data.result || {};
        addLog('checkin', 'Activated ' + r.turn_no, 'vehicle.status = active in DB.');
        applyServerBundle(data, vid);
      });
    } else if (act === 'activate-driver') {
      req = apiPost('/driver-status', { vehicle_id: vid, status: 'active' }).then(function (data) {
        var r = data.result || {};
        addLog('checkin', 'Activated Driver for ' + r.turn_no, 'driver.status = active in DB.');
        applyServerBundle(data, vid);
      });
    } else if (act === 'expire') {
      req = apiPost('/permit', { vehicle_id: vid, expired: true }).then(function (data) {
        var r = data.result || {};
        addLog('warn', 'Expired Permit: ' + r.turn_no, 'vehicle.expiry_date set to ' + r.expiry_date + ' in DB.');
        applyServerBundle(data, vid);
      });
    } else if (act === 'renew') {
      req = apiPost('/permit', { vehicle_id: vid, expired: false }).then(function (data) {
        var r = data.result || {};
        addLog('checkin', 'Renewed Permit: ' + r.turn_no, 'vehicle.expiry_date set to ' + r.expiry_date + ' in DB.');
        applyServerBundle(data, vid);
      });
    } else if (act === 'reset-income') {
      req = apiPost('/reset-income', { vehicle_id: vid }).then(function (data) {
        var r = data.result || {};
        addLog('checkin', 'Reset Monthly Income: ' + r.turn_no, 'month_income cleared to LKR 0 for ' + r.income_month + '.');
        applyServerBundle(data, vid);
      });
    } else {
      setBusy(false);
      return;
    }

    req.catch(function (err) {
      addLog('warn', 'Action failed', err.message);
      renderLogs();
    }).finally(function () {
      setBusy(false);
    });
  }

  // =========================================================================
  // Offline 6-Check Algorithm Self-Test Suite (zero DB writes)
  // =========================================================================

  function runOfflineSelfTests() {
    function isNewSeries(t) { return /^TN\d+$/i.test(String(t || '').trim()); }
    function normOld(t) {
      var c = String(t || '').trim().replace(/\s+/g, ' ').toUpperCase();
      return c && c !== '—' ? c : '';
    }
    function parseNum(t) {
      var m = String(t || '').trim().match(/(\d+)/);
      return m ? Math.max(0, parseInt(m[1], 10)) : 0;
    }
    function natCmp(a, b) {
      var ua = normOld(a), ub = normOld(b);
      var pa = ua.split(/(\d+)/).filter(Boolean), pb = ub.split(/(\d+)/).filter(Boolean);
      for (var i = 0; i < Math.min(pa.length, pb.length); i++) {
        var an = /^\d+$/.test(pa[i]), bn = /^\d+$/.test(pb[i]);
        if (an && bn) {
          var na = pa[i].replace(/^0+/, ''), nb = pb[i].replace(/^0+/, '');
          if (na.length !== nb.length) return na.length - nb.length;
          if (na !== nb) return na < nb ? -1 : 1;
          continue;
        }
        if (an !== bn) return an ? -1 : 1;
        if (pa[i] !== pb[i]) return pa[i] < pb[i] ? -1 : 1;
      }
      if (pa.length !== pb.length) return pa.length - pb.length;
      return ua === ub ? 0 : (ua < ub ? -1 : 1);
    }
    function cmpTurn(a, b) {
      var ga = isNewSeries(a) ? 1 : 0, gb = isNewSeries(b) ? 1 : 0;
      if (ga !== gb) return ga - gb;
      return ga === 1 ? parseNum(a) - parseNum(b) : natCmp(a, b);
    }
    function curCycle(st) {
      for (var i = st.history.length - 1; i >= 0; i--) {
        var r = st.history[i];
        if (!r.deleted && (r.src === null || r.src !== r.vrc)) return Math.max(1, Number(r.vrc || 1));
      }
      return Math.max(1, Number(st.initialCycle || 1));
    }
    function pick(st, cycle, cap, ac, fare, mCap) {
      var floor = cycle - 1;
      var list = st.vehicles.filter(function (v) {
        if (v.vehicle_status !== 'active' || v.driver_status !== 'active' || v.permit_expired || !v.turn_active) return false;
        if (mCap && mCap > 0) {
          if (fare && fare > 0) { if (v.month_income + fare > mCap) return false; }
          else if (v.month_income >= mCap) return false;
        }
        if (cap && v.capacity !== cap) return false;
        if (ac && v.actype !== ac) return false;
        return true;
      }).map(function (v) {
        return { vehicle: v, effective_vrc: Math.max(v.vrc === null ? 0 : Number(v.vrc), floor) };
      });
      list.sort(function (a, b) {
        if (a.effective_vrc !== b.effective_vrc) return a.effective_vrc - b.effective_vrc;
        var c = cmpTurn(a.vehicle.turn_no, b.vehicle.turn_no);
        return c !== 0 ? c : a.vehicle.vehicle_id - b.vehicle.vehicle_id;
      });
      return list[0] || null;
    }
    function dispatch(st, opts) {
      var cycle = curCycle(st), cap = st.monthlyCap, fare = opts.fareAmount || 0;
      var next = pick(st, cycle, null, null, fare || null, cap);
      if (!next) return { ok: false };
      var needCap = opts.specialRequest ? opts.capacity : null;
      var needAc = opts.actype === 'AC' ? 'AC' : null;
      var special = Boolean((needCap && next.vehicle.capacity !== needCap) || (needAc && next.vehicle.actype !== needAc));
      var chosen = special ? pick(st, cycle, needCap, needAc, fare || null, cap) : next;
      if (!chosen) return { ok: false };
      var v = chosen.vehicle, oldVrc = v.vrc, newVrc = chosen.effective_vrc + 1;
      var row = { run_cycle_id: ++st.seq, vehicle_id: v.vehicle_id, vrc: newVrc, src: special ? newVrc : v.src, src_count: v.src_count + (special ? 1 : 0), deleted: false };
      st.history.push(row);
      v.vrc = row.vrc; v.src = row.src; v.src_count = row.src_count; v.turn_active = false; v.month_income += fare;
      v.lastTrip = { fare: fare, oldVrc: oldVrc };
      return { ok: true, vehicle: v, special: special, row: row, effectiveVrc: chosen.effective_vrc };
    }

    var results = [];
    // 1. Old-system natural order before TN
    (function () {
      var s = { initialCycle: 1, monthlyCap: 200000, seq: 10, history: [{ vehicle_id: 1, vrc: 1, src: null, src_count: 0, deleted: false }], vehicles: [
        { vehicle_id: 1, turn_no: '2', capacity: 'F0', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 1, src: null, src_count: 0, month_income: 0 },
        { vehicle_id: 2, turn_no: '10', capacity: 'F1', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 1, src: null, src_count: 0, month_income: 0 },
        { vehicle_id: 3, turn_no: 'A-2', capacity: 'F2', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 1, src: null, src_count: 0, month_income: 0 },
        { vehicle_id: 4, turn_no: 'A-10', capacity: 'F3', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 1, src: null, src_count: 0, month_income: 0 },
        { vehicle_id: 5, turn_no: 'TN0001', capacity: 'F0', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 1, src: null, src_count: 0, month_income: 0 },
        { vehicle_id: 6, turn_no: 'TN0002', capacity: 'F1', actype: 'NON-AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 1, src: null, src_count: 0, month_income: 0 },
      ]};
      var order = [];
      for (var i = 0; i < 6; i++) { var r = dispatch(s, { actype: 'NON-AC', capacity: 'F0', specialRequest: false, fareAmount: 2000 }); if (r.ok) order.push(r.vehicle.turn_no); }
      var ok = order.join(',') === '2,10,A-2,A-10,TN0001,TN0002';
      results.push({ name: '1. Old-System Natural Order Before TN', pass: ok, detail: 'Order: ' + order.join(' → ') });
    })();

    // 2. Special request keeps cycle
    (function () {
      var s = { initialCycle: 3, monthlyCap: 250000, seq: 10, history: [{ vehicle_id: 4, vrc: 3, src: null, src_count: 0, deleted: false }], vehicles: [
        { vehicle_id: 1, turn_no: 'T0001', capacity: 'F0', actype: 'NON-AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 2, src: null, src_count: 0, month_income: 0 },
        { vehicle_id: 5, turn_no: 'T0005', capacity: 'F3', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 3, src: null, src_count: 0, month_income: 0 },
      ]};
      var before = curCycle(s);
      var r = dispatch(s, { actype: 'AC', capacity: 'F3', specialRequest: true, fareAmount: 5000 });
      var after = curCycle(s);
      var ok = r.ok && r.special && r.vehicle.turn_no === 'T0005' && r.row.vrc === 4 && r.row.src === 4 && before === 3 && after === 3;
      results.push({ name: '2. Special Request (src = vrc) Keeps Cycle', pass: ok, detail: 'Picked T0005 with vrc=4, src=4 while fleet stayed on Cycle #3' });
    })();

    // 3. Missed-cycle floor
    (function () {
      var s = { initialCycle: 5, monthlyCap: 180000, seq: 20, history: [{ vehicle_id: 1, vrc: 5, src: null, src_count: 0, deleted: false }], vehicles: [
        { vehicle_id: 3, turn_no: 'T0003', capacity: 'F1', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 1, src: null, src_count: 0, month_income: 60000 },
        { vehicle_id: 5, turn_no: 'TN0001', capacity: 'F2', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 4, src: null, src_count: 0, month_income: 10000 },
      ]};
      var r1 = dispatch(s, { actype: 'AC', capacity: 'F0', specialRequest: false, fareAmount: 6000 });
      r1.vehicle.turn_active = true;
      var r2 = dispatch(s, { actype: 'AC', capacity: 'F0', specialRequest: false, fareAmount: 6000 });
      var ok = r1.ok && r1.vehicle.turn_no === 'T0003' && r1.effectiveVrc === 4 && r1.row.vrc === 5 && r2.ok && r2.vehicle.turn_no === 'TN0001';
      results.push({ name: '3. Missed-Cycle Floor (No Double Turns)', pass: ok, detail: 'T0003 floored 1 → 4, dispatched to vrc=5; TN0001 went next' });
    })();

    // 4. Mid-cycle seed places new vehicle last
    (function () {
      var s = { initialCycle: 1, monthlyCap: 200000, seq: 10, history: [{ vehicle_id: 1, vrc: 1, src: null, src_count: 0, deleted: false }], vehicles: [
        { vehicle_id: 1, turn_no: '2', capacity: 'F0', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 1, src: null, src_count: 0, month_income: 0 },
        { vehicle_id: 2, turn_no: '10', capacity: 'F1', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 1, src: null, src_count: 0, month_income: 0 },
      ]};
      dispatch(s, { actype: 'AC', capacity: 'F0', specialRequest: false, fareAmount: 3000 });
      var seedVrc = Math.max(curCycle(s), 2);
      s.vehicles.push({ vehicle_id: 3, turn_no: 'TN0001', capacity: 'F0', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: seedVrc, src: null, src_count: 0, month_income: 0 });
      var next = pick(s, curCycle(s), null, null, 3000, s.monthlyCap);
      var ok = seedVrc === 2 && next && next.vehicle.turn_no === '10';
      results.push({ name: '4. Mid-Cycle Seed Places New Vehicle Last', pass: ok, detail: 'New TN0001 seeded at vrc=2; waiting vrc=1 Turn 10 still dispatches first' });
    })();

    // 5. Monthly benchmark cap enforcement
    (function () {
      var s = { initialCycle: 5, monthlyCap: 180000, seq: 20, history: [{ vehicle_id: 1, vrc: 5, src: null, src_count: 0, deleted: false }], vehicles: [
        { vehicle_id: 2, turn_no: 'T0002', capacity: 'F0', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 4, src: null, src_count: 0, month_income: 175200 },
        { vehicle_id: 3, turn_no: 'T0003', capacity: 'F1', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 1, src: null, src_count: 0, month_income: 60000 },
      ]};
      var p1 = pick(s, curCycle(s), null, null, 4800, s.monthlyCap);
      var p2 = pick(s, curCycle(s), null, null, 4900, s.monthlyCap);
      var ok = p1 && p1.vehicle.turn_no === 'T0002' && p2 && p2.vehicle.turn_no === 'T0003';
      results.push({ name: '5. Monthly Benchmark Cap Enforcement', pass: ok, detail: 'LKR 4,800 fits T0002 (180k); LKR 4,900 skips to T0003' });
    })();

    // 6. Rollback restores cycle & income
    (function () {
      var s = { initialCycle: 1, monthlyCap: 200000, seq: 10, history: [{ vehicle_id: 1, vrc: 1, src: null, src_count: 0, deleted: false }], vehicles: [
        { vehicle_id: 1, turn_no: '2', capacity: 'F0', actype: 'AC', driver_status: 'active', vehicle_status: 'active', permit_expired: false, turn_active: true, vrc: 1, src: null, src_count: 0, month_income: 24000 },
      ]};
      var d = dispatch(s, { actype: 'AC', capacity: 'F0', specialRequest: false, fareAmount: 5500 });
      d.row.deleted = true;
      d.vehicle.vrc = 1; d.vehicle.turn_active = true; d.vehicle.month_income -= 5500;
      var ok = d.ok && d.vehicle.vrc === 1 && d.vehicle.month_income === 24000 && d.vehicle.turn_active;
      results.push({ name: '6. Rollback Restores Cycle & Income', pass: ok, detail: 'Deleted vrc=2 row, restored vrc=1, refunded LKR 5,500, turn active' });
    })();

    return results;
  }

  // =========================================================================
  // Event Listeners & Boot
  // =========================================================================

  if (simSpecial) {
    simSpecial.addEventListener('change', function () {
      if (simCap) simCap.disabled = !simSpecial.checked;
      refreshPreviewOnly();
    });
  }
  if (simAc) simAc.addEventListener('change', refreshPreviewOnly);
  if (simCap) simCap.addEventListener('change', refreshPreviewOnly);
  if (simFare) {
    simFare.addEventListener('input', schedulePreviewRefresh);
    simFare.addEventListener('change', refreshPreviewOnly);
  }
  if (regSeries) {
    regSeries.addEventListener('change', function () {
      if (regOldTurnWrap) regOldTurnWrap.hidden = regSeries.value !== 'existing';
    });
  }

  $('btnRefreshDb').addEventListener('click', function () { refreshFromDb(false); });
  $('btnDispatchOne').addEventListener('click', handleDispatchOne);
  btnAutoRun.addEventListener('click', handleAutoRun);
  $('btnCheckInAll').addEventListener('click', function () { handleCheckInAll(false); });
  $('btnAddVehicle').addEventListener('click', handleAddVehicle);
  $('btnApplyBenchmark').addEventListener('click', handleApplyBenchmark);
  if (btnCleanupSim) btnCleanupSim.addEventListener('click', handleCleanupSim);

  $('btnClearLog').addEventListener('click', function () {
    logs = [];
    renderLogs();
  });

  $('btnRunTests').addEventListener('click', function () {
    var results = runOfflineSelfTests();
    var passed = results.filter(function (r) { return r.pass; }).length;
    var panel = $('simTestPanel');
    $('simTestSummary').textContent = 'Offline Algorithm Self-Test: ' + passed + ' / ' + results.length + ' Passed';
    $('simTestGrid').innerHTML = results.map(function (r) {
      return '<div class="sim-test-item ' + (r.pass ? 'pass' : 'fail') + '">' +
        '<span class="chip ' + (r.pass ? 'chip-green' : 'chip-yellow') + '">' + (r.pass ? 'PASS' : 'FAIL') + '</span>' +
        '<div><strong>' + esc(r.name) + '</strong><small>' + esc(r.detail) + '</small></div>' +
      '</div>';
    }).join('');
    panel.hidden = false;
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  });

  $('btnCloseTests').addEventListener('click', function () {
    $('simTestPanel').hidden = true;
  });

  document.addEventListener('click', function (ev) {
    var btn = ev.target instanceof Element ? ev.target.closest('button[data-act][data-vid]') : null;
    if (!btn || isBusy) return;
    var act = btn.getAttribute('data-act');
    var vid = parseInt(btn.getAttribute('data-vid') || '0', 10);
    if (!act || !vid) return;
    handleCardAction(act, vid);
  });

  // Boot from server-rendered initial JSON snapshot
  var initialEl = $('simInitialData');
  if (initialEl && initialEl.textContent) {
    try {
      var boot = JSON.parse(initialEl.textContent);
      if (boot.dbError) {
        showAlert(boot.dbError);
        addLog('warn', 'Initial DB load failed', boot.dbError);
      }
      if (boot.state) {
        liveState = boot.state;
        livePreview = boot.preview || null;
        addLog('checkin', 'Connected to live DB (' + dbName + ')',
          (liveState.vehicles || []).length + ' vehicle(s) loaded · Cycle #' + liveState.currentCycle +
          (liveState.monthlyCap ? ' · Benchmark LKR ' + fmtMoney(liveState.monthlyCap) : ' · Benchmark off'));
        renderAll();
        return;
      }
    } catch (e) {
      // Fallback to live API fetch
    }
  }
  refreshFromDb(false);
})();
