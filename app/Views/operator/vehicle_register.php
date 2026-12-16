<?php
/**
 * Operator: Standalone Register New Vehicle view (`vehicle` + `turn` + `taxigroups` tables).
 *
 * @var string $title, $name, $initials, $role
 * @var int $unread
 * @var array<int, array{id: int, name: string, nic: string}> $owners
 * @var array<int, array{id: int, owner_id: int, name: string, nic: string}> $drivers
 * @var array<string, string> $turnOptions, $taxiGroupOptions
 * @var int $nextTurnNo
 * @var array<string, mixed> $old
 * @var array<string, string> $errors
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var callable $e, $url, $asset
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$title = $title ?? 'Register New Vehicle';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA Operator';
$unread = $unread ?? 0;
$owners = $owners ?? [];
$drivers = $drivers ?? [];
$turnOptions = $turnOptions ?? [];
$taxiGroupOptions = $taxiGroupOptions ?? [];
$nextTurnNo = (int) ($nextTurnNo ?? 101);
$old = $old ?? [];
$errors = $errors ?? [];
$activeNav = 'vehicle';

$vehicleTypes = ['Sedan', 'Mini', 'Van', 'SUV', 'Car', 'Three-Wheeler', 'Mini Bus'];
$capacities = ['F0', 'F1', 'F2', 'F3'];
$areas = ['R', 'D'];
$today = date('Y-m-d');
$nextYear = date('Y-m-d', strtotime('+1 year'));

$makeHelpers = require __DIR__ . '/partials/form_helpers.php';
$h = $makeHelpers($old, $errors);
['icon' => $icon, 'input' => $input, 'select' => $select] = $h;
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
        <header class="topbar no-search">
            <button class="menu-btn" id="menuBtn" aria-label="Toggle menu">☰</button>
            <div class="title-block"><h1><?= $e($title) ?></h1><small>Dashboard / Vehicles / Register Vehicle</small></div>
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
                <div class="flash-bar <?= ($flash['type'] ?? '') === 'error' ? 'is-error' : 'is-info' ?>" role="status">
                    <?= $e($flash['message']) ?>
                </div>
            <?php endif; ?>

            <div class="form-page">
                <nav class="crumbs" aria-label="Breadcrumb">
                    <a href="<?= $e($url('/operator/dashboard')) ?>">Dashboard</a> <span>/</span>
                    <a href="<?= $e($url('/operator/vehicles')) ?>">Vehicles</a> <span>/</span>
                    <b>Register Vehicle</b>
                </nav>
                <div class="page-head">
                    <div>
                        <h2>Register New Vehicle</h2>
                        <p>Add a new vehicle with owner, driver, turn, and permit details.</p>
                    </div>
                    <a href="<?= $e($url('/operator/vehicles')) ?>" class="btn-line"><?= $icon('back') ?>Back to Vehicles</a>
                </div>

                <form id="regForm" class="form-page" style="max-width:none;padding:0" method="post" action="<?= $e($url('/operator/vehicles')) ?>" novalidate>
                    <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

                    <!-- 01 Owner & Driver -->
                    <section class="form-card">
                        <header>
                            <span class="step">01</span>
                            <div class="grow"><h3>Owner &amp; Driver Assignment</h3><p>Select an owner first — drivers are filtered to match that owner.</p></div>
                            <a href="<?= $e($url('/operator/owners?modal=create')) ?>" class="btn-line"><?= $icon('userplus') ?>New Owner</a>
                        </header>
                        <div class="owner-row" style="margin-bottom:12px">
                            <label class="field">
                                <span class="lbl">Registered Owner <span class="req">*</span></span>
                                <select name="owner_id" id="ownerSelect" required>
                                    <option value="">Select a registered owner...</option>
                                    <?php foreach ($owners as $o): ?>
                                        <option value="<?= $e($o['id']) ?>" data-name="<?= $e($o['name']) ?>" data-nic="<?= $e($o['nic']) ?>">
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
                                        <option value="<?= $e($d['id']) ?>" data-owner-id="<?= $e($d['owner_id']) ?>">
                                            <?= $e($d['name'] . ' (#' . $d['id'] . ' · ' . $d['nic'] . ')') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small id="driverFilterHint" style="font-size:11px;color:#64748b;margin-top:4px;display:block">Drivers must belong to the chosen owner.</small>
                            </label>
                        </div>
                    </section>

                    <!-- 02 Vehicle Classification -->
                    <section class="form-card">
                        <header><span class="step">02</span><h3>Vehicle Identification &amp; Classification</h3><span class="req-note">* Required fields</span></header>
                        <div class="grid2">
                            <?= $input('Registration Number', 'registration_no', ['placeholder' => 'e.g. WP CAB-1234', 'mono' => true, 'attrs' => 'maxlength="50"']) ?>
                            <?= $select('Vehicle Type', 'vehicle_type', $vehicleTypes, ['placeholder' => 'Select vehicle type']) ?>
                            <?= $select('AC Type', 'actype', ['AC', 'NON-AC'], ['placeholder' => 'Select AC type', 'default' => 'AC']) ?>
                            <?= $select('Capacity', 'capacity', $capacities, ['placeholder' => 'Select capacity (F0–F3)']) ?>
                            <?= $select('Area', 'area', $areas, ['placeholder' => 'Select area (Optional)', 'required' => false]) ?>
                            <?= $select('Taxi Group', 'taxi_group_id', $taxiGroupOptions, ['placeholder' => 'Select taxi group (Optional)', 'required' => false, 'assoc' => true]) ?>
                        </div>
                    </section>

                    <!-- 03 Turn Assignment -->
                    <section class="form-card">
                        <header><span class="step">03</span><h3>Turn Assignment</h3><span class="req-note">* Required</span></header>
                        <div class="grid2">
<<<<<<< Updated upstream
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
=======
                            <label class="field">
                                <span class="lbl">Turn No <span class="opt">(Optional)</span></span>
                                <select name="turn_id" id="createTurnSelect">
                                    <option value="">None (Assign later)</option>
                                    <?php foreach ($turns as $t): ?>
                                        <option value="<?= $e($t['id']) ?>"
                                                data-turn-name="<?= $e($t['turn_name']) ?>">
                                            <?= $e($t['turn_code'] ?? $t['turn_no']) ?>
                                        </option>
                                    <?php endforeach; ?>
>>>>>>> Stashed changes
                                </select>
                            </label>
                        </div>
                        <div class="grid2" id="newTurnFields" style="margin-top:12px"<?= $turnOptions !== [] ? ' hidden' : '' ?>>
                            <label class="field mono-in">
                                <span class="lbl">New Turn Number <span class="req">*</span></span>
                                <input type="number" name="new_turn_no" id="newTurnNo" min="1" value="<?= $e($nextTurnNo) ?>">
                            </label>
                            <label class="field">
                                <span class="lbl">New Turn Name <span class="req">*</span></span>
                                <input type="text" name="new_turn_name" id="newTurnName" maxlength="150" value="T-<?= $e($nextTurnNo) ?>">
                            </label>
                        </div>
                    </section>

                    <!-- 04 Dates & Remarks -->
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

                    <div class="form-actions">
                        <a href="<?= $e($url('/operator/vehicles')) ?>" class="btn-line pill">Cancel</a>
                        <button type="reset" class="btn-line pill">Reset Form</button>
                        <button type="submit" class="btn-primary push">Register Vehicle</button>
                    </div>
                </form>
            </div>
        </main>
    </div>
</div>
<div class="toast" id="toast" role="status"></div>
<script src="<?= $e($asset('assets/js/operator.js')) ?>" defer></script>
<script src="<?= $e($asset('assets/js/operator-forms.js')) ?>" defer></script>
</body>
</html>
