<?php
/**
 * Operator: Vehicles Management Page (table + pop-up Register & Edit modals).
 *
 * @var string $title, $name, $initials, $role
 * @var int $unread
 * @var array<int, array<string, mixed>> $vehicles
 * @var array<int, array{id: string, name: string, nic: string}> $owners
 * @var array<string, string> $ownerOptions, $driverOptions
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
$ownerOptions = $ownerOptions ?? [];
$driverOptions = $driverOptions ?? [];
$stats = $stats ?? ['total' => 0, 'active' => 0, 'inactive' => 0, 'ac' => 0];
$openCreate = !empty($openCreate);
$old = $old ?? [];
$errors = $errors ?? [];
$dbError = $dbError ?? null;
$activeNav = 'vehicle';

$vehicleTypes = ['Sedan', 'Mini', 'Van', 'SUV', 'Car', 'Three-Wheeler', 'Mini Bus'];
$vehicleCategories = ['Economy', 'Comfort', 'Premium', 'Van / Group'];
$fuelTypes = ['Petrol', 'Diesel', 'Hybrid', 'Electric', 'CNG'];

$makeHelpers = require __DIR__ . '/partials/form_helpers.php';
$h = $makeHelpers($old, $errors);
['icon' => $icon, 'input' => $input, 'select' => $select, 'phone' => $phone] = $h;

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
                    <p>View registered vehicles, assign owners or drivers, edit details, and activate or deactivate turns.</p>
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
                        <p>Manage active status, owner/driver assignments, and permit expiry dates.</p>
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
                                <th>Plate Number</th>
                                <th>Type &amp; AC</th>
                                <th>Capacity</th>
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
                                <td class="mono"><?= $e($v['turn_name']) ?></td>
                                <td>
                                    <strong class="mono"><?= $e($v['plate']) ?></strong>
                                    <?php if ($v['year'] !== ''): ?>
                                        <div class="muted" style="font-size:10.5px">Mfg: <?= $e($v['year']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="chip reg"><?= $e($v['type']) ?></span>
                                    <span class="chip"><?= $e($v['actype']) ?></span>
                                </td>
                                <td class="muted"><?= $e($v['capacity'] !== '' ? $v['capacity'] : '—') ?></td>
                                <td>
                                    <?= $e($v['driver_name']) ?>
                                    <div class="muted mono" style="font-size:10px"><?= $e($v['driver_id']) ?></div>
                                </td>
                                <td>
                                    <?= $e($v['owner_name']) ?>
                                    <div class="muted mono" style="font-size:10px"><?= $e($v['owner_id']) ?></div>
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
                                                data-turn="<?= $e($v['turn']) ?>"
                                                data-turn-name="<?= $e($v['turn_name']) ?>"
                                                data-plate="<?= $e($v['plate']) ?>"
                                                data-vtype="<?= $e($v['type']) ?>"
                                                data-actype="<?= $e($v['actype']) ?>"
                                                data-capacity="<?= $e($v['capacity']) ?>"
                                                data-driver-id="<?= $e($v['driver_id']) ?>"
                                                data-owner-id="<?= $e($v['owner_id']) ?>"
                                                data-year="<?= $e($v['year']) ?>"
                                                data-exp-date="<?= $e($v['exp_date']) ?>"
                                                data-remark="<?= $e($v['remark']) ?>">
                                            Edit
                                        </button>
                                        <form method="post" action="<?= $e($url('/operator/vehicles/toggle')) ?>" class="inline-form"
                                              data-confirm="<?= $e(($isActive ? 'Deactivate ' : 'Activate ') . 'vehicle ' . $v['plate'] . ' (' . $v['turn_name'] . ')?') ?>">
                                            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="turn" value="<?= $e($v['turn']) ?>">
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
                <p>Add a new vehicle, owner assignment, and revenue licence details.</p>
            </div>
            <button type="button" class="modal-close" data-close-modal aria-label="Close popup">&times;</button>
        </header>

        <form id="regForm" method="post" action="<?= $e($url('/operator/vehicles')) ?>" novalidate>
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

            <div class="modal-body">
                <!-- Select owner -->
                <section class="form-card">
                    <header>
                        <div class="grow"><h3>Select Owner</h3><p>Choose a registered owner to assign this vehicle, or enter owner details manually below.</p></div>
                        <a href="<?= $e($url('/operator/drivers?modal=create&type=owner')) ?>" class="btn-line"><?= $icon('userplus') ?>New Owner</a>
                    </header>
                    <div class="owner-row">
                        <label class="field">
                            <span class="lbl">Registered Owner</span>
                            <select name="owner_id" id="ownerSelect">
                                <option value="">Select a registered owner...</option>
                                <?php foreach ($owners as $o): ?>
                                    <option value="<?= $e($o['id']) ?>"
                                            data-name="<?= $e($o['name']) ?>"
                                            data-nic="<?= $e($o['nic']) ?>">
                                        <?= $e($o['name'] . ' — ' . $o['nic']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="owner-card" id="ownerCard">
                            <?= $icon('owner') ?>
                            <span>No owner selected</span>
                        </div>
                    </div>
                </section>

                <!-- 01 Vehicle identification -->
                <section class="form-card">
                    <header><span class="step">01</span><h3>Vehicle Identification</h3><span class="req-note">* Required fields</span></header>
                    <div class="grid2">
                        <?= $input('Registration Plate Number', 'plate', ['placeholder' => 'E.G. WP CAB-1234', 'mono' => true]) ?>
                        <?= $select('Vehicle Type', 'vehicle_type', $vehicleTypes, ['placeholder' => 'Select vehicle type']) ?>
                        <?= $input('Vehicle Make', 'make', ['placeholder' => 'e.g. Toyota', 'required' => false]) ?>
                        <?= $input('Vehicle Model', 'model', ['placeholder' => 'e.g. Axio', 'required' => false]) ?>
                        <?= $input('Year of Manufacture', 'year', ['type' => 'number', 'placeholder' => 'e.g. 2019', 'required' => false, 'attrs' => 'min="1980" max="' . ((int) date('Y') + 1) . '"']) ?>
                        <?= $input('Body Color', 'color', ['placeholder' => 'e.g. Pearl White', 'required' => false]) ?>
                        <?= $select('Vehicle Category', 'category', $vehicleCategories, ['placeholder' => 'Select category', 'required' => false]) ?>
                        <?= $select('Fuel Type', 'fuel', $fuelTypes, ['placeholder' => 'Select fuel type', 'required' => false]) ?>
                    </div>
                </section>

                <!-- 02 Engine & chassis -->
                <section class="form-card">
                    <header><span class="step">02</span><h3>Engine &amp; Chassis Details</h3></header>
                    <div class="grid2">
                        <?= $input('Chassis Number', 'chassis', ['placeholder' => 'E.G. NKE165-7094812', 'mono' => true, 'required' => false]) ?>
                        <?= $input('Engine Number', 'engine_no', ['placeholder' => 'E.G. 1NZ-0401620', 'mono' => true, 'required' => false]) ?>
                        <?= $input('Engine Capacity (cc)', 'engine_cc', ['type' => 'number', 'placeholder' => 'e.g. 1490', 'required' => false, 'attrs' => 'min="50"']) ?>
                        <?= $input('Seating Capacity', 'seats', ['type' => 'number', 'placeholder' => 'e.g. 4', 'required' => false, 'attrs' => 'min="1" max="60"']) ?>
                    </div>
                </section>

                <!-- 03 Owner & driver assignment -->
                <section class="form-card">
                    <header><span class="step">03</span><h3>Owner &amp; Driver Assignment</h3></header>
                    <div class="grid2">
                        <?= $input('Registered Owner Name', 'owner_name', ['placeholder' => 'e.g. Nimal Jayasinghe', 'required' => false]) ?>
                        <?= $input('Owner NIC Number', 'owner_nic', ['placeholder' => '198612345678 or 861234567V', 'mono' => true, 'required' => false]) ?>
                        <?= $phone('Owner Contact Number', 'owner_phone') ?>
                        <?= $select('Vehicle Status', 'vehicle_status', ['Active', 'Inactive', 'Under Maintenance'], ['placeholder' => 'Select status', 'default' => 'Active', 'required' => false]) ?>
                        <?= $input('Assigned Driver (NIC or Driver ID)', 'driver_ref', ['placeholder' => 'e.g. DRV001 or 199421801452', 'required' => false, 'optional' => true, 'span' => true]) ?>
                    </div>
                </section>

                <!-- 04 Revenue licence & insurance -->
                <section class="form-card">
                    <header><span class="step">04</span><h3>Revenue Licence &amp; Insurance</h3></header>
                    <div class="grid2">
                        <?= $input('Revenue Licence Number', 'rev_licence', ['placeholder' => 'E.G. RL-WP-2026-88412', 'mono' => true, 'required' => false]) ?>
                        <?= $input('Licence Expiry Date', 'rev_expiry', ['type' => 'date', 'required' => false]) ?>
                        <?= $input('Insurance Policy Number', 'ins_policy', ['placeholder' => 'E.G. POL-CM-992014', 'mono' => true, 'required' => false]) ?>
                        <?= $input('Insurance Expiry Date', 'ins_expiry', ['type' => 'date', 'required' => false]) ?>
                        <?= $input('MeterGo Hardware / GPS Unit ID', 'gps_unit', ['placeholder' => 'E.G. MG-MTR-44019', 'mono' => true, 'required' => false, 'optional' => true, 'span' => true]) ?>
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
            <input type="hidden" name="turn" id="editTurn">

            <div class="modal-body">
                <section class="form-card">
                    <div class="grid2">
                        <label class="field mono-in">
                            <span class="lbl">Registration Plate <span class="req">*</span></span>
                            <input type="text" name="plate" id="editPlate" required>
                        </label>
                        <label class="field">
                            <span class="lbl">Vehicle Type <span class="req">*</span></span>
                            <select name="vtype" id="editVtype" required>
                                <?php foreach ($vehicleTypes as $vt): ?>
                                    <option value="<?= $e($vt) ?>"><?= $e($vt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">AC Type</span>
                            <select name="actype" id="editActype">
                                <option value="AC">AC</option>
                                <option value="NON-AC">NON-AC</option>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">Capacity</span>
                            <input type="text" name="capacity" id="editCapacity" placeholder="e.g. 4 Pax">
                        </label>
                        <label class="field">
                            <span class="lbl">Assigned Driver</span>
                            <select name="driver_id" id="editDriverId">
                                <option value="">Keep current driver</option>
                                <?php foreach ($driverOptions as $dId => $dLabel): ?>
                                    <option value="<?= $e($dId) ?>"><?= $e($dLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">Registered Owner</span>
                            <select name="owner_id" id="editVehicleOwnerId">
                                <option value="">Keep current owner</option>
                                <?php foreach ($ownerOptions as $oId => $oLabel): ?>
                                    <option value="<?= $e($oId) ?>"><?= $e($oLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span class="lbl">Manufacture Year</span>
                            <input type="text" name="year" id="editYear" placeholder="e.g. 2020">
                        </label>
                        <label class="field">
                            <span class="lbl">Permit Expiry Date</span>
                            <input type="date" name="exp_date" id="editExpDate">
                        </label>
                        <label class="field span2">
                            <span class="lbl">Remarks</span>
                            <input type="text" name="remark" id="editRemark" placeholder="Notes or vehicle condition">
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
