<?php
/**
 * Operator: Vehicles Management Page (`vehicle` + `vehicle_type` + `turn` + `taxigroups` tables).
 *
 * @var string $title, $name, $initials, $role
 * @var int $unread
 * @var array<int, array<string, mixed>> $vehicles
 * @var array<int, array{id: int, name: string, capacities: string}> $vehicleTypes
 * @var array<string, string> $capacityLabels
 * @var array<int, array{id: int, name: string, nic: string}> $owners
 * @var array<int, array{id: int, owner_id: int, name: string, nic: string, owner_name: string}> $drivers
 * @var array<int, array{id: int, turn_no: int, turn_name: string}> $turns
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
$vehicleTypes = $vehicleTypes ?? [];
$vehicleTypeOptions = $vehicleTypeOptions ?? [];
$capacityLabels = $capacityLabels ?? [
    'F0' => 'F0 — Car / Wagon',
    'F1' => 'F1 — Van / Wagon',
    'F2' => 'F2 — Van',
    'F3' => 'F3 — Van',
];
$owners = $owners ?? [];
$drivers = $drivers ?? [];
$turns = $turns ?? [];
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

$areas = ['R', 'D'];
$today = date('Y-m-d');
$nextYear = date('Y-m-d', strtotime('+1 year'));

$makeHelpers = require __DIR__ . '/partials/form_helpers.php';
$h = $makeHelpers($old, $errors);
['icon' => $icon, 'input' => $input, 'select' => $select] = $h;

$uniqueTypes = [];
foreach ($vehicleTypes as $vt) {
    if (($vt['name'] ?? '') !== '') {
        $uniqueTypes[$vt['name']] = true;
    }
}
foreach ($vehicles as $v) {
    if (($v['type'] ?? '') !== '') {
        $uniqueTypes[$v['type']] = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title) ?> | AASL Taxi Go</title>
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
                            <option value="inactive">Inactive</option>
                            <option value="suspended">Suspended</option>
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
                            $isSuspended = !empty($v['is_suspended']);
                            $isActive = !empty($v['active']);
                            $statusKey = $isSuspended ? 'suspended' : ($isActive ? 'active' : 'inactive');
                            $chipCls = $isSuspended ? 'susp' : ($isActive ? 'done' : 'off');
                            ?>
                            <tr data-type="<?= $e(strtolower($v['type'])) ?>" data-status="<?= $statusKey ?>">
                                <td>
                                    <?php if ((int) ($v['turn_no'] ?? 0) > 0): ?>
                                        <strong class="mono"><?= $e($v['turn_code'] ?? sprintf('T%04d', (int) $v['turn_no'])) ?></strong>
                                        <div class="muted" style="font-size:10.5px"><?= $e($v['turn_name']) ?></div>
                                    <?php else: ?>
                                        <strong class="mono">—</strong>
                                        <div class="muted" style="font-size:10px">Unassigned</div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong class="mono"><?= $e($v['plate']) ?></strong>
                                    <?php if (!empty($v['rfid_uid'])): ?>
                                        <div class="muted mono" style="font-size:10px">RFID: <?= $e($v['rfid_uid']) ?></div>
                                    <?php endif; ?>
                                    <?php if ($v['remark'] !== ''): ?>
                                        <div class="muted" style="font-size:10.5px"><?= $e($v['remark']) ?></div>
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
                                    <span class="chip <?= $chipCls ?>">
                                        <?= $e($v['status_label']) ?>
                                    </span>
                                </td>
                                <td class="r">
                                    <div class="row-actions">
                                        <button type="button"
                                                class="act-btn act-edit"
                                                data-edit-vehicle
                                                data-vehicle-id="<?= $e($v['id']) ?>"
                                                data-turn-id="<?= $e($v['turn_id'] > 0 ? $v['turn_id'] : '') ?>"
                                                data-turn-name="<?= $e($v['turn_id'] > 0 ? $v['turn_name'] : '') ?>"
                                                data-plate="<?= $e($v['plate']) ?>"
                                                data-rfid-uid="<?= $e($v['rfid_uid'] ?? '') ?>"
                                                data-vehicle-type-id="<?= $e($v['vehicle_type_id'] > 0 ? $v['vehicle_type_id'] : '') ?>"
                                                data-vtype="<?= $e($v['type']) ?>"
                                                data-actype="<?= $e($v['actype']) ?>"
                                                data-capacity="<?= $e($v['capacity']) ?>"
                                                data-area="<?= $e($v['area']) ?>"
                                                data-driver-id="<?= $e($v['driver_id']) ?>"
                                                data-owner-id="<?= $e($v['owner_id']) ?>"
                                                data-reg-date="<?= $e($v['registration_date']) ?>"
                                                data-exp-date="<?= $e($v['exp_date']) ?>"
                                                data-active="<?= !empty($v['is_active_row']) ? '1' : '0' ?>"
                                                data-suspended="<?= $isSuspended ? '1' : '0' ?>"
                                                data-remark="<?= $e($v['remark']) ?>">
                                            Edit
                                        </button>
                                        <?php if (!$isSuspended): ?>
                                            <form method="post" action="<?= $e($url('/operator/vehicles/toggle')) ?>" class="inline-form"
                                                  data-confirm="<?= $e(($isActive ? 'Deactivate ' : 'Activate ') . 'vehicle ' . $v['plate'] . '?') ?>">
                                                <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                                                <input type="hidden" name="vehicle_id" value="<?= $e($v['id']) ?>">
                                                <input type="hidden" name="target_active" value="<?= $isActive ? '0' : '1' ?>">
                                                <button type="submit" class="act-btn <?= $isActive ? 'act-deact' : 'act-act' ?>">
                                                    <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($isSuspended): ?>
                                            <form method="post" action="<?= $e($url('/operator/vehicles/suspend')) ?>" class="inline-form"
                                                  data-confirm="<?= $e('Unsuspend vehicle ' . $v['plate'] . '?') ?>">
                                                <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                                                <input type="hidden" name="vehicle_id" value="<?= $e($v['id']) ?>">
                                                <input type="hidden" name="target_suspended" value="0">
                                                <button type="submit" class="act-btn act-unsusp">Unsuspend</button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button"
                                                    class="act-btn act-susp"
                                                    data-open-suspend
                                                    data-action="<?= $e($url('/operator/vehicles/suspend')) ?>"
                                                    data-entity="Vehicle"
                                                    data-id="<?= $e($v['id']) ?>"
                                                    data-label="<?= $e($v['plate'] . ' (#' . $v['id'] . ')') ?>">
                                                Suspend
                                            </button>
                                        <?php endif; ?>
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

        <form id="regForm" method="post" action="<?= $e($url('/operator/vehicles')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

            <div class="modal-body">
                <?php if ($openCreate && is_array($flash) && !empty($flash['message'])): ?>
                    <?php
                    $modalFlashCls = ($flash['type'] ?? '') === 'error'
                        ? 'is-error'
                        : (($flash['type'] ?? '') === 'success' ? 'is-success' : 'is-info');
                    ?>
                    <div class="flash-bar <?= $modalFlashCls ?>" role="alert">
                        <?= $e($flash['message']) ?>
                    </div>
                <?php endif; ?>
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
                        <div class="grow"><h3>Owner &amp; Driver Assignment</h3><p>Select by name — Owner ID and Driver ID appear beside each dropdown for verification.</p></div>
                        <a href="<?= $e($url('/operator/owners?modal=create')) ?>" class="btn-line"><?= $icon('userplus') ?>New Owner</a>
                    </header>
                    <div class="owner-row" style="margin-bottom:12px">
                        <label class="field">
                            <span class="lbl">Registered Owner <span class="req">*</span></span>
                            <select name="owner_id" id="ownerSelect" required>
                                <option value="">Select owner name...</option>
                                <?php foreach ($owners as $o): ?>
                                    <?php $hasVehicle = (int) ($o['vehicle_id'] ?? 0) > 0; ?>
                                    <option value="<?= $e($o['id']) ?>"
                                            data-name="<?= $e($o['name']) ?>"
                                            data-nic="<?= $e($o['nic']) ?>"<?= $hasVehicle ? ' disabled' : '' ?><?= !$hasVehicle && (string) ($old['owner_id'] ?? '') === (string) $o['id'] ? ' selected' : '' ?>>
                                        <?= $e($o['name']) ?><?= $hasVehicle ? ' — already has vehicle ' . $e($o['vehicle_plate']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="owner-card" id="ownerCard">
                            <?= $icon('owner') ?>
                            <span>Owner ID: —</span>
                        </div>
                    </div>
                    <div class="owner-row">
                        <label class="field">
                            <span class="lbl">Assigned Driver <span class="req">*</span></span>
                            <select name="driver_id" id="driverSelect" data-old-driver="<?= $e((string) ($old['driver_id'] ?? '')) ?>" required>
                                <option value="">Select owner first...</option>
                                <?php foreach ($drivers as $d): ?>
                                    <option value="<?= $e($d['id']) ?>"
                                            data-owner-id="<?= $e($d['owner_id']) ?>"
                                            data-name="<?= $e($d['name']) ?>"
                                            data-nic="<?= $e($d['nic']) ?>"<?= (string) ($old['driver_id'] ?? '') === (string) $d['id'] ? ' selected' : '' ?>>
                                        <?= $e($d['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="owner-card" id="driverCard">
                            <?= $icon('driver') ?>
                            <span>Driver ID: —</span>
                        </div>
                    </div>
                    <small id="driverFilterHint" style="font-size:11px;color:#64748b;margin-top:6px;display:block">
                        Drivers are filtered to the chosen owner. <a href="<?= $e($url('/operator/drivers?modal=create')) ?>" style="color:#0a6ea8;font-weight:600">Register a driver</a>
                    </small>
                </section>

                <!-- 02 Vehicle Details -->
                <section class="form-card">
                    <header><span class="step">02</span><h3>Vehicle Details</h3><span class="req-note">* Required fields</span></header>
                    <div class="grid2">
                        <?= $input('Registration Number', 'registration_no', ['placeholder' => 'e.g. WP CAB-1234', 'mono' => true, 'attrs' => 'maxlength="50"']) ?>
                        <label class="field">
                            <span class="lbl">Vehicle Capacity <span class="req">*</span></span>
                            <select name="vehicle_type_id" id="createVehicleTypeId" required>
                                <option value="">Select vehicle capacity...</option>
                                <?php foreach ($vehicleTypeOptions as $vto): ?>
                                    <option value="<?= $e($vto['id']) ?>"<?= (string) ($old['vehicle_type_id'] ?? '') === (string) $vto['id'] ? ' selected' : '' ?>>
                                        <?= $e($vto['label']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <?= $select('AC Type', 'actype', ['AC', 'NON-AC'], ['placeholder' => 'Select AC type', 'default' => 'AC']) ?>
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
                            <input type="text" class="turn-code-display" value="<?= $e($nextTurnCode) ?>" readonly>
                        </label>
                        <label class="field">
                            <span class="lbl">Turn Name <span class="req">*</span></span>
                            <input type="text" name="turn_name" id="createTurnName" maxlength="150" placeholder="Enter turn name..." value="<?= $e((string) ($old['turn_name'] ?? '')) ?>" required>
                        </label>
                        <label class="field mono-in">
                            <span class="lbl">RFID Tag UID <span class="opt">(Optional)</span></span>
                            <input type="text" name="rfid_uid" id="createRfidUid" maxlength="64" placeholder="Tap RFID card or enter tag UID" value="<?= $e((string) ($old['rfid_uid'] ?? '')) ?>">
                        </label>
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
    <div class="modal modal-lg">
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
                <section class="form-card" style="margin-bottom:14px">
                    <div class="owner-row" style="margin-bottom:12px">
                        <label class="field">
                            <span class="lbl">Registered Owner <span class="req">*</span></span>
                            <select name="owner_id" id="editVehicleOwnerId" required>
                                <option value="">Select owner name...</option>
                                <?php foreach ($owners as $o): ?>
                                    <option value="<?= $e($o['id']) ?>"
                                            data-name="<?= $e($o['name']) ?>"
                                            data-nic="<?= $e($o['nic']) ?>"
                                            data-label="<?= $e($o['name']) ?>"
                                            data-vehicle-id="<?= (int) ($o['vehicle_id'] ?? 0) ?: '' ?>"
                                            data-vehicle-plate="<?= $e($o['vehicle_plate'] ?? '') ?>">
                                        <?= $e($o['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="owner-card" id="editOwnerCard">
                            <?= $icon('owner') ?>
                            <span>Owner ID: —</span>
                        </div>
                    </div>
                    <div class="owner-row">
                        <label class="field">
                            <span class="lbl">Assigned Driver <span class="req">*</span></span>
                            <select name="driver_id" id="editDriverId" required>
                                <option value="">Select owner first...</option>
                                <?php foreach ($drivers as $d): ?>
                                    <option value="<?= $e($d['id']) ?>"
                                            data-owner-id="<?= $e($d['owner_id']) ?>"
                                            data-name="<?= $e($d['name']) ?>"
                                            data-nic="<?= $e($d['nic']) ?>">
                                        <?= $e($d['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="owner-card" id="editDriverCard">
                            <?= $icon('driver') ?>
                            <span>Driver ID: —</span>
                        </div>
                    </div>
                </section>

                <section class="form-card">
                    <div class="grid2">
                        <label class="field mono-in">
                            <span class="lbl">Registration Number <span class="req">*</span></span>
                            <input type="text" name="registration_no" id="editPlate" maxlength="50" required>
                        </label>
                        <label class="field mono-in">
                            <span class="lbl">RFID Tag UID <span class="opt">(Optional)</span></span>
                            <input type="text" name="rfid_uid" id="editRfidUid" maxlength="64" placeholder="Tap RFID card or enter tag UID">
                        </label>
                        <label class="field">
                            <span class="lbl">Vehicle Capacity <span class="req">*</span></span>
                            <select name="vehicle_type_id" id="editVehicleTypeId" required>
                                <option value="">Select vehicle capacity...</option>
                                <?php foreach ($vehicleTypeOptions as $vto): ?>
                                    <option value="<?= $e($vto['id']) ?>"><?= $e($vto['label']) ?></option>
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
                            <span class="lbl">Area <span class="req">*</span></span>
                            <select name="area" id="editArea" required>
                                <option value="">Select area (R / D)</option>
                                <option value="R">R</option>
                                <option value="D">D</option>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">Registration Date</span>
                            <input type="date" name="registration_date" id="editRegDate">
                        </label>
                        <label class="field">
                            <span class="lbl">Turn No <span class="opt">(Optional)</span></span>
                            <select name="turn_id" id="editTurnId">
                                <option value="">None (Unassigned)</option>
                                <?php foreach ($turns as $t): ?>
                                    <?php $turnLabel = (string) ($t['turn_code'] ?? sprintf('T%04d', (int) $t['turn_no'])); ?>
                                    <option value="<?= $e($t['id']) ?>"
                                            data-turn-name="<?= $e($t['turn_name']) ?>"
                                            data-label="<?= $e($turnLabel) ?>"
                                            data-vehicle-id="<?= (int) ($t['vehicle_id'] ?? 0) ?: '' ?>"
                                            data-vehicle-plate="<?= $e($t['vehicle_plate'] ?? '') ?>">
                                        <?= $e($turnLabel) ?>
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
                        </label>
                        <label class="field">
                            <span class="lbl">Permit Expiry Date</span>
                            <input type="date" name="expiry_date" id="editExpDate">
                        </label>
                        <label class="field">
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

<?php require __DIR__ . '/partials/suspend_modal.php'; ?>

<div class="toast" id="toast" role="status"></div>
<script src="<?= $e($asset('assets/js/operator.js')) ?>" defer></script>
<script src="<?= $e($asset('assets/js/operator-forms.js')) ?>" defer></script>
</body>
</html>
