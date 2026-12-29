<?php
/**
 * Live DB Turn Cycle Simulator view (`/simulator`).
 *
 * Expects: $pageTitle, $user, $backUrl, $dbName, $initialState, $initialPreview,
 *          $dbError, $csrfToken, $cspNonce, $e, $url, $asset.
 */
$vehicleTypes = is_array($initialState['vehicleTypes'] ?? null) && $initialState['vehicleTypes'] !== []
    ? $initialState['vehicleTypes']
    : [
        ['vehicle_type_id' => 0, 'type_name' => 'Car',   'capacity' => 'F0'],
        ['vehicle_type_id' => 0, 'type_name' => 'Wagon', 'capacity' => 'F0'],
        ['vehicle_type_id' => 0, 'type_name' => 'Wagon', 'capacity' => 'F1'],
        ['vehicle_type_id' => 0, 'type_name' => 'Van',   'capacity' => 'F1'],
        ['vehicle_type_id' => 0, 'type_name' => 'Van',   'capacity' => 'F2'],
        ['vehicle_type_id' => 0, 'type_name' => 'Van',   'capacity' => 'F3'],
    ];

$initialPayload = json_encode(
    [
        'state'   => $initialState,
        'preview' => $initialPreview,
        'dbError' => $dbError,
    ],
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
);
$userName = trim((string) ($user['name'] ?? $user['username'] ?? 'Staff'));
$userRole = strtoupper(trim((string) ($user['access_level'] ?? $user['role'] ?? 'STAFF')));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $e($pageTitle ?? 'Turn Cycle DB Simulator') ?> — AASL Taxi Go</title>
  <link rel="stylesheet" href="<?= $e($asset('assets/css/cycle-simulator.css')) ?>">
</head>
<body>
  <div id="simRoot"
       data-csrf="<?= $e($csrfToken ?? '') ?>"
       data-api-base="<?= $e($url('/simulator/api')) ?>"
       data-db-name="<?= $e($dbName ?? 'taxi_f') ?>">

    <header class="topbar">
      <div class="brand">
        <div class="brand-logo" aria-hidden="true">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#14213D" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
        </div>
        <div class="brand-text">
          <strong>AASL Taxi Go — Live DB Turn Cycle Simulator</strong>
          <span>Connected to MySQL (<code><?= $e($dbName ?? 'taxi_f') ?></code>) · Runs real <code>CycleService.php</code> &amp; <code>Turn.php</code></span>
        </div>
      </div>
      <div class="actions">
        <a href="<?= $e($url($backUrl ?? '/admin/dashboard')) ?>" class="btn btn-outline btn-sm">← Dashboard</a>
        <button type="button" class="btn btn-outline btn-sm" id="btnRefreshDb">Refresh DB</button>
        <button type="button" class="btn btn-outline btn-sm btn-danger" id="btnCleanupSim" hidden>Clean Up SIM Vehicles (0)</button>
        <button type="button" class="btn btn-primary btn-sm" id="btnRunTests">Run 6 Self-Tests (Offline)</button>
      </div>
    </header>

    <main class="container">
      <!-- Live DB Banner -->
      <section class="sim-banner">
        <div class="sim-banner-left">
          <span class="chip chip-red">LIVE DB · <?= $e($dbName ?? 'taxi_f') ?></span>
          <span>
            <strong>Cycle-Only Mode:</strong> Executes real <code>CycleService</code> updates on
            <code>vehicle_run_cycle</code>, <code>turn</code>, <code>month_income</code>, and <code>activation_log</code>.
            Does <strong>not</strong> insert <code>billdetail</code> rows or require an open shift.
          </span>
        </div>
        <div class="sim-banner-right">
          <span>Signed in: <strong><?= $e($userName) ?></strong> (<?= $e($userRole) ?>)</span>
          <span>·</span>
          <span id="simSyncTime">Synced: —</span>
        </div>
      </section>

      <div class="sim-alert" id="simDbAlert"<?= $dbError ? '' : ' hidden' ?>>
        <?= $e($dbError ?? '') ?>
      </div>

      <!-- Offline 6-Check Algorithm Self-Test Results -->
      <section class="sim-tests" id="simTestPanel" hidden>
        <div class="sim-tests-head">
          <div>
            <h3 class="card-title" id="simTestSummary">Algorithm Self-Test Results</h3>
            <span class="card-sub">In-memory offline assertions verifying all 6 CycleService + Turn rules (zero DB writes)</span>
          </div>
          <button type="button" class="btn btn-outline btn-sm" id="btnCloseTests">Hide</button>
        </div>
        <div class="sim-tests-grid" id="simTestGrid"></div>
      </section>

      <!-- Live Cycle KPI Strip -->
      <section class="sim-kpis" aria-label="Cycle summary metrics">
        <div class="sim-kpi highlight">
          <small>Current Cycle</small>
          <strong id="kpiCycle">#1</strong>
          <span>Latest normal (non-SRC) vrc</span>
        </div>
        <div class="sim-kpi">
          <small>Missed-Cycle Floor</small>
          <strong id="kpiFloor">0</strong>
          <span>effective_vrc = max(vrc, floor)</span>
        </div>
        <div class="sim-kpi">
          <small>Eligible in Queue</small>
          <strong id="kpiEligible">0</strong>
          <span>Active &amp; under benchmark</span>
        </div>
        <div class="sim-kpi">
          <small>On Trip</small>
          <strong id="kpiOnTrip">0</strong>
          <span>turn.is_active = 0</span>
        </div>
        <div class="sim-kpi">
          <small>Skipped / Blocked</small>
          <strong id="kpiSkipped">0</strong>
          <span>Capped, suspended, or expired</span>
        </div>
      </section>

      <!-- Interactive Control Deck -->
      <section class="sim-controls">
        <!-- 1. Live Cycle Dispatch -->
        <article class="sim-card">
          <div>
            <h3 class="card-title">1. Cycle Dispatch Check (<code>CycleService::dispatch</code>)</h3>
            <span class="card-sub">Preview calls real PHP <code>peekDispatch()</code>; Dispatch advances the real DB turn cycle without creating a PAX bill.</span>
          </div>

          <div class="sim-form-row">
            <div class="field">
              <label for="simAc">Taxi Type</label>
              <select class="select" id="simAc">
                <option value="AC">AC</option>
                <option value="NON-AC">Non-AC</option>
              </select>
            </div>
            <div class="field">
              <label for="simCap">Category</label>
              <select class="select" id="simCap" disabled>
                <option value="F0">F0 (Car/Wagon)</option>
                <option value="F1">F1 (Wagon/Van)</option>
                <option value="F2">F2 (Van)</option>
                <option value="F3">F3 (Large Van)</option>
              </select>
            </div>
            <div class="field">
              <label for="simFare">Test Fare (LKR)</label>
              <input class="input" id="simFare" type="number" min="0" step="100" value="4800">
            </div>
            <div class="field">
              <label for="simBenchmark">DB Benchmark Cap (LKR)</label>
              <div class="input-inline">
                <input class="input" id="simBenchmark" type="number" min="0" step="1000" value="0" title="Set 0 to disable monthly benchmark in DB">
                <button type="button" class="btn btn-outline btn-sm" id="btnApplyBenchmark">Apply</button>
              </div>
            </div>
          </div>

          <div class="sim-btn-row">
            <label class="sim-check-pill" for="simSpecial">
              <input type="checkbox" id="simSpecial">
              <span>Special Request (filter category)</span>
            </label>
            <button type="button" class="btn btn-primary btn-sm" id="btnDispatchOne">Dispatch 1 Trip</button>
            <button type="button" class="btn btn-outline btn-sm" id="btnAutoRun">Auto-Run 5 Trips</button>
            <button type="button" class="btn btn-outline btn-sm btn-success" id="btnCheckInAll">RFID Check-In All</button>
          </div>

          <div class="sim-preview" id="simPreview">
            <div class="sim-preview-main" id="simPreviewText">Loading live DB fleet preview...</div>
          </div>
        </article>

        <!-- 2. Mid-Cycle Registration -->
        <article class="sim-card">
          <div>
            <h3 class="card-title">2. Mid-Cycle Seed Test (<code>seedNewVehicle</code>)</h3>
            <span class="card-sub">Inserts a tagged <code>SIM-XXXX</code> test vehicle in MySQL and calls real <code>CycleService::seedNewVehicle()</code>. Remove anytime with <strong>Clean Up SIM Vehicles</strong>.</span>
          </div>

          <div class="sim-form-row cols-3">
            <div class="field">
              <label for="regSeries">Owner Type</label>
              <select class="select" id="regSeries">
                <option value="new">New Owner (Auto TN)</option>
                <option value="existing">Old System (Custom)</option>
              </select>
            </div>
            <div class="field" id="regOldTurnWrap" hidden>
              <label for="regOldTurn">Old Turn No</label>
              <input class="input" id="regOldTurn" type="text" maxlength="20" placeholder="e.g. T0020 or A-05">
            </div>
            <div class="field">
              <label for="regVehType">Category</label>
              <select class="select" id="regVehType">
                <?php foreach ($vehicleTypes as $vt): ?>
                  <?php
                    $tId = (int) ($vt['vehicle_type_id'] ?? 0);
                    $tName = (string) ($vt['type_name'] ?? 'Car');
                    $tCap = strtoupper((string) ($vt['capacity'] ?? 'F0'));
                  ?>
                  <option value="<?= $e($tId . '|' . $tName . '|' . $tCap) ?>"><?= $e($tName . ' · ' . $tCap) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="regAc">AC Type</label>
              <select class="select" id="regAc">
                <option value="AC">AC</option>
                <option value="NON-AC">Non-AC</option>
              </select>
            </div>
          </div>

          <div class="sim-btn-row" style="margin-top:auto">
            <button type="button" class="btn btn-primary btn-sm" id="btnAddVehicle">Register &amp; Seed in DB</button>
            <span class="card-sub">Seeds at <code>vrc = max(currentCycle, maxActiveVrc)</code> so it joins the next cycle.</span>
          </div>
        </article>
      </section>

      <!-- Lane 1: Visual Active Dispatch Queue -->
      <section class="sim-lane">
        <div class="sim-lane-head">
          <div>
            <h3 class="card-title">Active Dispatch Queue (Exact DB Pick Order)</h3>
            <span class="card-sub">Ordered by PHP <code>effective_vrc ASC</code> → Old-System turns (natural order) → New <code>TN</code> turns → <code>vehicle_id ASC</code></span>
          </div>
          <span class="card-sub" id="queueLegend"></span>
        </div>
        <div class="sim-track" id="simQueueTrack"></div>
      </section>

      <!-- Lane 2: On Trip -->
      <section class="sim-lane">
        <div class="sim-lane-head">
          <div>
            <h3 class="card-title">Vehicles On Trip (<code>turn.is_active = 0</code>)</h3>
            <span class="card-sub">Click <strong>Scan RFID Check-In</strong> to run <code>CycleService::activateTurn()</code>, or <strong>Rollback Trip</strong> to delete its latest <code>vehicle_run_cycle</code> row and restore the turn.</span>
          </div>
        </div>
        <div class="sim-track" id="simOnTripTrack"></div>
      </section>

      <!-- Lane 3: Skipped / Blocked -->
      <section class="sim-lane">
        <div class="sim-lane-head">
          <div>
            <h3 class="card-title">Skipped / Ineligible Vehicles</h3>
            <span class="card-sub">Excluded from dispatch due to Monthly Benchmark Cap, Suspended/Inactive status, Expired Permit, or Missing Turn.</span>
          </div>
        </div>
        <div class="sim-track" id="simSkippedTrack"></div>
      </section>

      <!-- Bottom Split: Real vehicle_run_cycle Table + Live Decision Trace -->
      <section class="sim-bottom">
        <article class="card table-card">
          <div class="card-head">
            <div class="grow">
              <h3 class="card-title">Live <code>vehicle_run_cycle</code> Table (Last 30 Rows)</h3>
              <span class="card-sub">Real rows directly from MySQL (newest at top)</span>
            </div>
          </div>
          <div class="sim-table-scroll">
            <table>
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Turn</th>
                  <th>Vehicle</th>
                  <th>vrc</th>
                  <th>src</th>
                  <th>src_count</th>
                  <th>Type</th>
                  <th>Recorded At</th>
                </tr>
              </thead>
              <tbody id="simHistoryBody"></tbody>
            </table>
          </div>
        </article>

        <article class="card">
          <div class="card-head">
            <div class="grow">
              <h3 class="card-title">Live DB Decision Trace</h3>
              <span class="card-sub">Step-by-step trace of real DB cycle dispatches, RFID check-ins, rollbacks, and seeds</span>
            </div>
            <button type="button" class="btn btn-outline btn-sm" id="btnClearLog">Clear</button>
          </div>
          <ul class="sim-log-list" id="simLogList"></ul>
        </article>
      </section>
    </main>
  </div>

  <script type="application/json" id="simInitialData" nonce="<?= $e($cspNonce ?? '') ?>"><?= $initialPayload !== false ? $initialPayload : '{}' ?></script>
  <script defer src="<?= $e($asset('assets/js/cycle-simulator.js')) ?>"></script>
</body>
</html>
