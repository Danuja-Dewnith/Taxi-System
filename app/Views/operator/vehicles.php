<?php
/**
 * Operator: Vehicles Management Page (`vehicle` + `turn` + `taxigroups` tables).
 *
 * @var string $title, $name, $initials, $role
 * @var int $unread
 * @var array<int, array<string, mixed>> $vehicles
 * @var array<int, array{id: int, name: string, nic: string}> $owners
 * @var array<int, array{id: int, owner_id: int, name: string, nic: string, owner_name: string}> $drivers
 * @var array<string, string> $ownerOptions, $driverOptions, $turnOptions, $taxiGroupOptions
 * @var int $nextTurnNo
 * @var array<string, int> $stats
 * @var bool $openCreate
 * @var array<string, mixed> $old
 * @var array<string, string> $errors
 * @var string|null $dbError
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var callable $e, $url, $asset
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$title = $title ?? 'Vehicles Management';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA Operator';
$unread = (int) ($unread ?? 0);
$vehicles = $vehicles ?? [];
$owners = $owners ?? [];
$drivers = $drivers ?? [];
$ownerOptions = $ownerOptions ?? [];
$driverOptions = $driverOptions ?? [];
$turnOptions = $turnOptions ?? [];
$taxiGroupOptions = $taxiGroupOptions ?? [];
$nextTurnNo = (int) ($nextTurnNo ?? 1);
$nextTurnCode = $nextTurnCode ?? sprintf('T%04d', $nextTurnNo);
$stats = $stats ?? ['total' => 0, 'active' => 0, 'inactive' => 0, 'ac' => 0];
$openCreate = !empty($openCreate);
$old = $old ?? [];
$errors = $errors ?? [];
$dbError = $dbError ?? null;
$activeNav = 'vehicle';

$vehicleTypes = ['Sedan', 'Mini', 'Van', 'SUV', 'Car', 'Three-Wheeler', 'Mini Bus'];
$capacities = ['F0', 'F1', 'F2', 'F3'];
$areas = ['R', 'D'];
$today = date('Y-m-d');
$nextYear = date('Y-m-d', strtotime('+1 year'));

$makeHelpers = require __DIR__ . '/partials/form_helpers.php';
$h = $makeHelpers($old, $errors);
['icon' => $icon, 'input' => $input, 'select' => $select] = $h;

$uniqueTypes = [];
foreach ($vehicles as $v) {
    if ($v['type'] !== '') {
        $uniqueTypes[$v['type']] = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title) ?> | MeterGo</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/operator.css')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/operator-forms.css')) ?>">
</head>
<body>
<div class="shell">

    <!-- Sidebar -->
    <?php require __DIR__ . '/partials/sidebar.php'; ?>

    <div class="main">
        <!-- Top bar -->
        <header class="topbar no-search">
            <button class="menu-btn" id="menuBtn" aria-label="Toggle menu">☰</button>
            <div class="title-block">
                <h1><?= $e($title) ?></h1>
                <small>Dashboard / Vehicles</small>
            </div>
            <div class="top-actions">
                <a href="<?= $e($url('/operator/notifications')) ?>" class="round-btn<?= $unread > 0 ? ' has-dot' : '' ?>" aria-label="Notifications"><?= $icon('bell') ?></a>
                <a href="<?= $e($url('/operator/help')) ?>" class="round-btn" aria-label="Help"><?= $icon('help') ?></a>
                <div class="user-chip">
                    <span class="avatar"><?= $e($initials) ?></span>
                    <div><strong><?= $e($name) ?></strong><small><?= $e($role) ?></small></div>
                </div>
            </div>
        </header>

        <main class="content">
            <?php if (is_array($flash) && !empty($flash['message'])): ?>
                <?php
                $flashCls = ($flash['type'] ?? '') === 'error'
                    ? 'is-error'
                    : (($flash['type'] ?? '') === 'success' ? 'is-success' : 'is-info');
                ?>
                <div class="flash-bar <?= $flashCls ?>" role="status">
                    <?= $e($flash['message']) ?>
                </div>
            <?php endif; ?>

            <?php if ($dbError !== null): ?>
                <div class="flash-bar is-error" role="alert"><?= $e($dbError) ?></div>
            <?php endif; ?>

            <!-- Header + Primary CTA -->
            <div class="page-head">
                <div>
                    <h2>Fleet Vehicles Directory</h2>
                    <p>View registered vehicles, assign owners, drivers and turns, edit details, and manage fleet status.</p>
                </div>
                <button type="button" class="btn-primary" data-open-modal="createModal">
                    <?= $icon('plus') ?>Register New Vehicle
                </button>
            </div>

            <!-- KPI Stats -->
            <section class="stats">
                <article class="card stat">
                    <div>
                        <small>Total Vehicles</small>
                        <strong><?= $e($stats['total']) ?></strong>
                        <span class="sub blue">Registered fleet</span>
                    </div>
                    <span class="tile tone-blue"><?= $icon('car') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Active Vehicles</small>
                        <strong><?= $e($stats['active']) ?></strong>
                        <span class="sub green">Ready for service</span>
                    </div>
                    <span class="tile tone-green"><?= $icon('tick') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Inactive / Suspended</small>
                        <strong><?= $e($stats['inactive']) ?></strong>
                        <span class="sub muted">Offline or suspended</span>
                    </div>
                    <span class="tile tone-orange"><?= $icon('sale') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>AC Fleet</small>
                        <strong><?= $e($stats['ac']) ?></strong>
                        <span class="sub muted">Air-conditioned</span>
                    </div>
                    <span class="tile tone-yellow"><?= $icon('car') ?></span>
                </article>
            </section>

            <!-- Vehicles Table -->
            <section class="card table-card">
                <div class="table-head">
                    <div>
                        <h3>Registered Vehicles</h3>
                        <p>Manage active status, owner/driver assignments, turns, capacity, and permit expiry dates.</p>
                    </div>
                    <div class="filters">
                        <label class="filter-search">
                            <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                            <input type="search" id="manageSearch" placeholder="Search plate, turn, driver, owner...">
                        </label>
                        <select id="manageType" aria-label="Vehicle type filter">
                            <option value="">All Types</option>
                            <?php foreach (array_keys($uniqueTypes) as $t): ?>
                                <option value="<?= $e(strtolower($t)) ?>"><?= $e($t) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select id="manageStatus" aria-label="Status filter">
                            <option value="">All Statuses</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive / Suspended</option>
                        </select>
                    </div>
                </div>

                <div class="table-wrap">
                    <table id="manageTable">
                        <thead>
                            <tr>
                                <th>Turn</th>
                                <th>Registration No</th>
                                <th>Type &amp; AC</th>
                                <th>Capacity &amp; Area</th>
                                <th>Driver</th>
                                <th>Owner</th>
                                <th>Expiry</th>
                                <th>Status</th>
                                <th class="r">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($vehicles as $v): ?>
                            <?php
                            $isActive = !empty($v['active']);
                            $statusKey = $isActive ? 'active' : 'inactive';
                            ?>
                            <tr data-type="<?= $e(strtolower($v['type'])) ?>" data-status="<?= $statusKey ?>">
                                <td>
<<<<<<< Updated upstream
                                    <strong class="mono"><?= $e($v['turn_name']) ?></strong>
                                    <div class="muted mono" style="font-size:10px">No. <?= $e($v['turn_no']) ?></div>
=======
                                    <?php if ((int) ($v['turn_no'] ?? 0) > 0): ?>
                                        <strong class="mono"><?= $e($v['turn_code'] ?? sprintf('T%04d', (int) $v['turn_no'])) ?></strong>
                                        <div class="muted" style="font-size:10.5px"><?= $e($v['turn_name']) ?></div>
                                    <?php else: ?>
                                        <strong class="mono">—</strong>
                                        <div class="muted" style="font-size:10px">Unassigned</div>
                                    <?php endif; ?>
>>>>>>> Stashed changes
                                </td>
                                <td>
                                    <strong class="mono"><?= $e($v['plate']) ?></strong>
                                    <?php if ($v['taxi_group_name'] !== ''): ?>
                                        <div class="muted" style="font-size:10.5px"><?= $e($v['taxi_group_name']) ?></div>
                                    <?php elseif ($v['manufacture_date'] !== ''): ?>
                                        <div class="muted" style="font-size:10.5px">Mfg: <?= $e($v['manufacture_date']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="chip reg"><?= $e($v['type']) ?></span>
                                    <span class="chip"><?= $e($v['actype']) ?></span>
                                </td>
                                <td>
                                    <span class="chip pax"><?= $e($v['capacity'] !== '' ? $v['capacity'] : '—') ?></span>
                                    <?php if ($v['area'] !== ''): ?>
                                        <span class="chip"><?= $e('Area ' . $v['area']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= $e($v['driver_name']) ?>
                                    <div class="muted mono" style="font-size:10px">#<?= $e($v['driver_id']) ?></div>
                                </td>
                                <td>
                                    <?= $e($v['owner_name']) ?>
                                    <div class="muted mono" style="font-size:10px">#<?= $e($v['owner_id']) ?></div>
                                </td>
                                <td class="muted mono"><?= $e($v['exp_date'] !== '' ? $v['exp_date'] : '—') ?></td>
                                <td>
                                    <span class="chip <?= $isActive ? 'done' : 'off' ?>">
                                        <?= $e($v['status_label']) ?>
                                    </span>
                                </td>
                                <td class="r">
                                    <div class="row-actions">
                                        <button type="button"
                                                class="act-btn act-edit"
                                                data-edit-vehicle
                                                data-vehicle-id="<?= $e($v['id']) ?>"
                                                data-turn-id="<?= $e($v['turn_id']) ?>"
                                                data-turn-name="<?= $e($v['turn_name']) ?>"
                                                data-plate="<?= $e($v['plate']) ?>"
                                                data-vtype="<?= $e($v['type']) ?>"
                                                data-actype="<?= $e($v['actype']) ?>"
                                                data-capacity="<?= $e($v['capacity']) ?>"
                                                data-area="<?= $e($v['area']) ?>"
                                                data-taxi-group-id="<?= $e($v['taxi_group_id']) ?>"
                                                data-driver-id="<?= $e($v['driver_id']) ?>"
                                                data-owner-id="<?= $e($v['owner_id']) ?>"
                                                data-manufacture-date="<?= $e($v['manufacture_date']) ?>"
                                                data-reg-date="<?= $e($v['registration_date']) ?>"
                                                data-issue-date="<?= $e($v['issue_date']) ?>"
                                                data-exp-date="<?= $e($v['exp_date']) ?>"
                                                data-suspended="<?= !empty($v['is_suspended']) ? '1' : '0' ?>"
                                                data-pagged="<?= $e($v['pagged']) ?>"
                                                data-remark="<?= $e($v['remark']) ?>">
                                            Edit
                                        </button>
                                        <form method="post" action="<?= $e($url('/operator/vehicles/toggle')) ?>" class="inline-form"
                                              data-confirm="<?= $e(($isActive ? 'Deactivate ' : 'Activate ') . 'vehicle ' . $v['plate'] . ' (' . $v['turn_name'] . ')?') ?>">
                                            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="vehicle_id" value="<?= $e($v['id']) ?>">
                                            <input type="hidden" name="target_active" value="<?= $isActive ? '0' : '1' ?>">
                                            <button type="submit" class="act-btn <?= $isActive ? 'act-deact' : 'act-act' ?>">
                                                <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="empty" id="manageEmpty" <?= $vehicles === [] ? '' : 'hidden' ?>>No vehicles match your filters.</p>
                </div>

                <footer class="table-foot">
                    <span id="manageCount">Showing <?= count($vehicles) ?> vehicle<?= count($vehicles) === 1 ? '' : 's' ?></span>
                    <div class="pager" id="managePager"></div>
                </footer>
            </section>
        </main>
    </div>
</div>

<!-- Pop-up Modal 1: Register New Vehicle -->
<div class="modal-backdrop<?= $openCreate ? ' open' : '' ?>" id="createModal" role="dialog" aria-modal="true" aria-labelledby="createVehicleModalTitle" <?= $openCreate ? '' : 'hidden' ?>>
    <div class="modal modal-lg">
        <header class="modal-head">
            <div>
                <h2 id="createVehicleModalTitle">Register New Vehicle</h2>
                <p>Add a vehicle with Owner, Driver, Turn, capacity, and permit details.</p>
            </div>
            <button type="button" class="modal-close" data-close-modal aria-label="Close popup">&times;</button>
        </header>

        <form id="regForm" method="post" action="<?= $e($url('/operator/vehicles')) ?>" novalidate>
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

            <div class="modal-body">
                <?php if ($owners === [] || $drivers === []): ?>
                    <div class="flash-bar is-info" role="status">
                        Vehicles require both an existing Owner and a Driver assigned to that Owner.
                        <?php if ($owners === []): ?>
                            <a href="<?= $e($url('/operator/owners?modal=create')) ?>" style="font-weight:700;text-decoration:underline">Register Owner</a>
                        <?php else: ?>
                            <a href="<?= $e($url('/operator/drivers?modal=create')) ?>" style="font-weight:700;text-decoration:underline">Register Driver</a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- 01 Owner & Driver Assignment -->
                <section class="form-card">
                    <header>
                        <span class="step">01</span>
                        <div class="grow"><h3>Owner &amp; Driver Assignment</h3><p>Select an owner first — drivers are automatically filtered to match that owner.</p></div>
                        <a href="<?= $e($url('/operator/owners?modal=create')) ?>" class="btn-line"><?= $icon('userplus') ?>New Owner</a>
                    </header>
                    <div class="owner-row" style="margin-bottom:12px">
                        <label class="field">
                            <span class="lbl">Registered Owner <span class="req">*</span></span>
                            <select name="owner_id" id="ownerSelect" required>
                                <option value="">Select a registered owner...</option>
                                <?php foreach ($owners as $o): ?>
                                    <option value="<?= $e($o['id']) ?>"
                                            data-name="<?= $e($o['name']) ?>"
                                            data-nic="<?= $e($o['nic']) ?>">
                                        <?= $e($o['name'] . ' (#' . $o['id'] . ' · ' . $o['nic'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="owner-card" id="ownerCard">
                            <?= $icon('owner') ?>
                            <span>No owner selected</span>
                        </div>
                    </div>
                    <div class="grid2">
                        <label class="field span2">
                            <span class="lbl">Assigned Driver <span class="req">*</span></span>
                            <select name="driver_id" id="driverSelect" required>
                                <option value="">Select owner first...</option>
                                <?php foreach ($drivers as $d): ?>
                                    <option value="<?= $e($d['id']) ?>"
                                            data-owner-id="<?= $e($d['owner_id']) ?>">
                                        <?= $e($d['name'] . ' (#' . $d['id'] . ' · ' . $d['nic'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small id="driverFilterHint" style="font-size:11px;color:#64748b;margin-top:4px;display:block">
                                Drivers must belong to the chosen owner. <a href="<?= $e($url('/operator/drivers?modal=create')) ?>" style="color:#0a6ea8;font-weight:600">Register a driver</a>
                            </small>
                        </label>
                    </div>
                </section>

                <!-- 02 Vehicle Identification & Classification -->
                <section class="form-card">
                    <header><span class="step">02</span><h3>Vehicle Identification &amp; Classification</h3><span class="req-note">* Required fields</span></header>
                    <div class="grid2">
                        <?= $input('Registration Number', 'registration_no', ['placeholder' => 'e.g. WP CAB-1234', 'mono' => true, 'attrs' => 'maxlength="50"']) ?>
                        <?= $select('Vehicle Type', 'vehicle_type', $vehicleTypes, ['placeholder' => 'Select vehicle type']) ?>
                        <?= $select('AC Type', 'actype', ['AC', 'NON-AC'], ['placeholder' => 'Select AC type', 'default' => 'AC']) ?>
<<<<<<< Updated upstream
                        <?= $select('Capacity', 'capacity', $capacities, ['placeholder' => 'Select capacity (F0–F3)']) ?>
                        <?= $select('Area', 'area', $areas, ['placeholder' => 'Select area (Optional)', 'required' => false]) ?>
                        <?= $select('Taxi Group', 'taxi_group_id', $taxiGroupOptions, ['placeholder' => 'Select taxi group (Optional)', 'required' => false, 'assoc' => true]) ?>
                    </div>
                </section>

                <!-- 03 Turn Assignment -->
                <section class="form-card">
                    <header><span class="step">03</span><h3>Turn Assignment</h3><span class="req-note">* Required</span></header>
                    <div class="grid2">
                        <label class="field span2">
                            <span class="lbl">Turn <span class="req">*</span></span>
                            <select name="turn_id" id="turnSelect" required>
                                <?php if ($turnOptions !== []): ?>
                                    <option value="">Select an existing turn...</option>
                                    <?php foreach ($turnOptions as $tId => $tLabel): ?>
                                        <option value="<?= $e($tId) ?>"><?= $e($tLabel) ?></option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                                <option value="__new__"<?= $turnOptions === [] ? ' selected' : '' ?>>+ Create New Turn</option>
                            </select>
                        </label>
                    </div>
                    <div class="grid2" id="newTurnFields" style="margin-top:12px"<?= $turnOptions !== [] ? ' hidden' : '' ?>>
                        <label class="field mono-in">
                            <span class="lbl">New Turn Number <span class="req">*</span></span>
                            <input type="number" name="new_turn_no" id="newTurnNo" min="1" value="<?= $e($nextTurnNo) ?>" placeholder="e.g. 101">
=======
                        <?= $select('Area', 'area', $areas, ['placeholder' => 'Select area (R / D)']) ?>
                        <?= $input('Registration Date', 'registration_date', ['type' => 'date', 'value' => (string) ($old['registration_date'] ?? $today)]) ?>
                        <label class="field">
                            <span class="lbl">Active State <span class="req">*</span></span>
                            <select name="is_active" id="createActive" required>
                                <option value="1"<?= (string) ($old['is_active'] ?? '1') === '1' ? ' selected' : '' ?>>Yes</option>
                                <option value="0"<?= (string) ($old['is_active'] ?? '1') === '0' ? ' selected' : '' ?>>No</option>
                            </select>
                        </label>
                        <label class="field mono-in">
                            <span class="lbl">Turn Number (Auto-Assigned)</span>
                            <input type="text" id="createAutoTurnCode" class="turn-code-display" value="<?= $e($nextTurnCode) ?>" readonly>
                        </label>
                        <label class="field">
                            <span class="lbl">Turn Name <span class="req">*</span></span>
                            <input type="text" name="turn_name" id="createTurnName" maxlength="150" placeholder="Enter turn name..." value="<?= $e((string) ($old['turn_name'] ?? '')) ?>" required>
>>>>>>> Stashed changes
                        </label>
                        <label class="field">
                            <span class="lbl">New Turn Name <span class="req">*</span></span>
                            <input type="text" name="new_turn_name" id="newTurnName" maxlength="150" value="T-<?= $e($nextTurnNo) ?>" placeholder="e.g. T-101">
                        </label>
                    </div>
                </section>

                <!-- 04 Permit Dates, Status & Remarks -->
                <section class="form-card">
                    <header><span class="step">04</span><h3>Dates, Status &amp; Remarks</h3></header>
                    <div class="grid2">
                        <?= $input('Manufacture Year / Date', 'manufacture_date', ['placeholder' => 'e.g. 2020', 'required' => false, 'optional' => true, 'attrs' => 'maxlength="50"']) ?>
                        <?= $input('Registration Date', 'registration_date', ['type' => 'date', 'value' => $today, 'required' => false]) ?>
                        <?= $input('Permit Issue Date', 'issue_date', ['type' => 'date', 'value' => $today, 'required' => false]) ?>
                        <?= $input('Permit Expiry Date', 'expiry_date', ['type' => 'date', 'value' => $nextYear, 'required' => false]) ?>
                        <?= $select('Active Status', 'is_active', ['Active', 'Inactive'], ['placeholder' => 'Select status', 'default' => 'Active', 'required' => false]) ?>
                        <?= $select('Pagged', 'pagged', ['No', 'Yes'], ['placeholder' => 'Select', 'default' => 'No', 'required' => false]) ?>
                        <?= $input('Remark', 'remark', ['placeholder' => 'e.g. Toyota Axio · Pearl White', 'required' => false, 'optional' => true, 'span' => true]) ?>
                    </div>
                </section>
            </div>

            <footer class="modal-foot">
                <button type="button" class="btn-line pill" data-close-modal>Cancel</button>
                <button type="reset" class="btn-line pill">Reset Form</button>
                <button type="submit" class="btn-primary push">Register Vehicle</button>
            </footer>
        </form>
    </div>
</div>

<!-- Pop-up Modal 2: Edit Vehicle -->
<div class="modal-backdrop" id="editModal" role="dialog" aria-modal="true" aria-labelledby="editVehicleModalTitle" hidden>
    <div class="modal modal-md">
        <header class="modal-head">
            <div>
                <h2 id="editVehicleModalTitle">Edit Vehicle</h2>
                <p id="editVehicleSub">Update vehicle details and assignments.</p>
            </div>
            <button type="button" class="modal-close" data-close-modal aria-label="Close popup">&times;</button>
        </header>

        <form id="editVehicleForm" method="post" action="<?= $e($url('/operator/vehicles/update')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="vehicle_id" id="editVehicleId">

            <div class="modal-body">
                <section class="form-card">
                    <div class="grid2">
                        <label class="field mono-in">
                            <span class="lbl">Registration Number <span class="req">*</span></span>
                            <input type="text" name="registration_no" id="editPlate" maxlength="50" required>
                        </label>
                        <label class="field">
                            <span class="lbl">Vehicle Type <span class="req">*</span></span>
                            <select name="vehicle_type" id="editVtype" required>
                                <?php foreach ($vehicleTypes as $vt): ?>
                                    <option value="<?= $e($vt) ?>"><?= $e($vt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">AC Type <span class="req">*</span></span>
                            <select name="actype" id="editActype" required>
                                <option value="AC">AC</option>
                                <option value="NON-AC">NON-AC</option>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">Capacity <span class="req">*</span></span>
                            <select name="capacity" id="editCapacity" required>
                                <?php foreach ($capacities as $cap): ?>
                                    <option value="<?= $e($cap) ?>"><?= $e($cap) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">Area</span>
                            <select name="area" id="editArea">
                                <option value="">None</option>
                                <option value="R">R</option>
                                <option value="D">D</option>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">Taxi Group</span>
                            <select name="taxi_group_id" id="editTaxiGroupId">
                                <option value="">None</option>
                                <?php foreach ($taxiGroupOptions as $gId => $gLabel): ?>
                                    <option value="<?= $e($gId) ?>"><?= $e($gLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field span2">
                            <span class="lbl">Turn <span class="req">*</span></span>
                            <select name="turn_id" id="editTurnId" required>
                                <?php foreach ($turnOptions as $tId => $tLabel): ?>
                                    <option value="<?= $e($tId) ?>"><?= $e($tLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">Registered Owner <span class="req">*</span></span>
                            <select name="owner_id" id="editVehicleOwnerId" required>
                                <?php foreach ($ownerOptions as $oId => $oLabel): ?>
                                    <option value="<?= $e($oId) ?>"><?= $e($oLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">Assigned Driver <span class="req">*</span></span>
                            <select name="driver_id" id="editDriverId" required>
                                <option value="">Select driver</option>
                                <?php foreach ($drivers as $d): ?>
                                    <option value="<?= $e($d['id']) ?>" data-owner-id="<?= $e($d['owner_id']) ?>">
                                        <?= $e($d['name'] . ' (#' . $d['id'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">Manufacture Year / Date</span>
                            <input type="text" name="manufacture_date" id="editYear" maxlength="50" placeholder="e.g. 2020">
                        </label>
                        <label class="field">
                            <span class="lbl">Registration Date</span>
                            <input type="date" name="registration_date" id="editRegDate">
                        </label>
                        <label class="field">
<<<<<<< Updated upstream
                            <span class="lbl">Permit Issue Date</span>
                            <input type="date" name="issue_date" id="editIssueDate">
=======
                            <span class="lbl">Turn No <span class="opt">(Optional)</span></span>
                            <select name="turn_id" id="editTurnId">
                                <option value="">None (Unassigned)</option>
                                <?php foreach ($turns as $t): ?>
                                    <option value="<?= $e($t['id']) ?>"
                                            data-turn-name="<?= $e($t['turn_name']) ?>">
                                        <?= $e($t['turn_code'] ?? sprintf('T%04d', (int) $t['turn_no'])) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field mono-in">
                            <span class="lbl">Turn Name</span>
                            <input type="text" id="editTurnName" readonly placeholder="Auto-filled from Turn No">
                        </label>
                        <label class="field">
                            <span class="lbl">Active State <span class="req">*</span></span>
                            <select name="is_active" id="editActive" required>
                                <option value="1">Yes</option>
                                <option value="0">No</option>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">Suspend State <span class="req">*</span></span>
                            <select name="is_suspended" id="editSuspended" required>
                                <option value="0">No</option>
                                <option value="1">Yes</option>
                            </select>
>>>>>>> Stashed changes
                        </label>
                        <label class="field">
                            <span class="lbl">Permit Expiry Date</span>
                            <input type="date" name="expiry_date" id="editExpDate">
                        </label>
                        <label class="field">
                            <span class="lbl">Suspended</span>
                            <select name="is_suspended" id="editSuspended">
                                <option value="0">No</option>
                                <option value="1">Yes (Suspended)</option>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">Pagged</span>
                            <select name="pagged" id="editPagged">
                                <option value="No">No</option>
                                <option value="Yes">Yes</option>
                            </select>
                        </label>
                        <label class="field span2">
                            <span class="lbl">Remark</span>
                            <input type="text" name="remark" id="editRemark" placeholder="Notes or vehicle details">
                        </label>
                    </div>
                </section>
            </div>

            <footer class="modal-foot">
                <button type="button" class="btn-line pill" data-close-modal>Cancel</button>
                <button type="submit" class="btn-primary push">Save Changes</button>
            </footer>
        </form>
    </div>
</div>

<div class="toast" id="toast" role="status"></div>
<script src="<?= $e($asset('assets/js/operator.js')) ?>" defer></script>
<script src="<?= $e($asset('assets/js/operator-forms.js')) ?>" defer></script>
</body>
</html>
