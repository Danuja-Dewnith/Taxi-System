<?php
/**
 * Operator: Register New Vehicle view.
 *
 * @var string $title
 * @var string $name, $initials, $role
 * @var int $unread
 * @var array<string, mixed> $old                 Previous input after a failed POST
 * @var array<string, string> $errors             Field => message
 * @var array<int, array{id: int|string, name: string, nic: string}> $owners
 * @var array<int, string> $vehicleTypes, $vehicleCategories, $fuelTypes
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$title = $title ?? 'Register New Vehicle';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA User';
$unread = $unread ?? 0;
$old = $old ?? [];
$errors = $errors ?? [];
$owners = $owners ?? [];
$activeNav = 'vehicle';

$vehicleTypes = $vehicleTypes ?? ['Car', 'Van', 'Three-Wheeler', 'Motorcycle', 'Mini Bus', 'Bus'];
$vehicleCategories = $vehicleCategories ?? ['Economy', 'Comfort', 'Premium', 'Van / Group'];
$fuelTypes = $fuelTypes ?? ['Petrol', 'Diesel', 'Hybrid', 'Electric', 'CNG'];

$makeHelpers = require __DIR__ . '/partials/form_helpers.php';
$h = $makeHelpers($old, $errors);
['icon' => $icon, 'nav' => $nav, 'input' => $input, 'select' => $select, 'phone' => $phone] = $h;

// Currently selected owner (if the form is being re-shown after a failed POST)
$selectedOwnerId = (string) ($old['owner_id'] ?? '');
$selectedOwner = null;
foreach ($owners as $o) {
    if ((string) $o['id'] === $selectedOwnerId) {
        $selectedOwner = $o;
        break;
    }
}
$ownerError = $errors['owner_id'] ?? null;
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
                        <p>Add a new vehicle, owner assignment, and revenue licence details to the MeterGo platform.</p>
                    </div>
                    <a href="<?= $e($url('/operator/vehicles')) ?>" class="btn-line"><?= $icon('back') ?>Back to Vehicles</a>
                </div>

                <form id="regForm" class="form-page" style="max-width:none;padding:0" method="post" action="<?= $e($url('/operator/vehicles')) ?>" novalidate>
                    <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

                    <!-- Select owner -->
                    <section class="form-card">
                        <header>
                            <div class="grow"><h3>Select Owner</h3><p>Choose a registered owner to assign this vehicle, or enter owner details manually below.</p></div>
                            <a href="<?= $e($url('/operator/drivers/create?type=owner')) ?>" class="btn-line"><?= $icon('userplus') ?>New Owner</a>
                        </header>
                        <div class="owner-row">
                            <label class="field<?= is_string($ownerError) ? ' invalid' : '' ?>">
                                <span class="lbl">Registered Owner</span>
                                <select name="owner_id" id="ownerSelect">
                                    <option value="">Select a registered owner...</option>
                                    <?php foreach ($owners as $o): ?>
                                        <option value="<?= $e($o['id']) ?>"
                                                data-name="<?= $e($o['name']) ?>"
                                                data-nic="<?= $e($o['nic']) ?>"<?= (string) $o['id'] === $selectedOwnerId ? ' selected' : '' ?>>
                                            <?= $e($o['name'] . ' — ' . $o['nic']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (is_string($ownerError)): ?><small class="err"><?= $e($ownerError) ?></small><?php endif; ?>
                            </label>
                            <div class="owner-card<?= $selectedOwner ? ' set' : '' ?>" id="ownerCard">
                                <?= $icon('owner') ?>
                                <span><?= $selectedOwner ? $e($selectedOwner['name'] . ' — ' . $selectedOwner['nic']) : 'No owner selected' ?></span>
                            </div>
                        </div>
                    </section>

                    <!-- 01 Vehicle identification -->
                    <section class="form-card">
                        <header><span class="step">01</span><h3>Vehicle Identification</h3><span class="req-note">* Required fields</span></header>
                        <div class="grid2">
                            <?= $input('Registration Plate Number', 'plate', ['placeholder' => 'E.G. WP CAB-1234', 'mono' => true]) ?>
                            <?= $select('Vehicle Type', 'vehicle_type', $vehicleTypes, ['placeholder' => 'Select vehicle type']) ?>
                            <?= $input('Vehicle Make', 'make', ['placeholder' => 'e.g. Toyota']) ?>
                            <?= $input('Vehicle Model', 'model', ['placeholder' => 'e.g. Axio']) ?>
                            <?= $input('Year of Manufacture', 'year', ['type' => 'number', 'placeholder' => 'e.g. 2019', 'attrs' => 'min="1980" max="' . ((int) date('Y') + 1) . '"']) ?>
                            <?= $input('Body Color', 'color', ['placeholder' => 'e.g. Pearl White']) ?>
                            <?= $select('Vehicle Category', 'category', $vehicleCategories, ['placeholder' => 'Select category']) ?>
                            <?= $select('Fuel Type', 'fuel', $fuelTypes, ['placeholder' => 'Select fuel type']) ?>
                        </div>
                    </section>

                    <!-- 02 Engine & chassis -->
                    <section class="form-card">
                        <header><span class="step">02</span><h3>Engine &amp; Chassis Details</h3></header>
                        <div class="grid2">
                            <?= $input('Chassis Number', 'chassis', ['placeholder' => 'E.G. NKE165-7094812', 'mono' => true]) ?>
                            <?= $input('Engine Number', 'engine_no', ['placeholder' => 'E.G. 1NZ-0401620', 'mono' => true]) ?>
                            <?= $input('Engine Capacity (cc)', 'engine_cc', ['type' => 'number', 'placeholder' => 'e.g. 1490', 'attrs' => 'min="50"']) ?>
                            <?= $input('Seating Capacity', 'seats', ['type' => 'number', 'placeholder' => 'e.g. 4', 'attrs' => 'min="1" max="60"']) ?>
                        </div>
                    </section>

                    <!-- 03 Owner & driver assignment -->
                    <section class="form-card">
                        <header><span class="step">03</span><h3>Owner &amp; Driver Assignment</h3></header>
                        <div class="grid2">
                            <?= $input('Registered Owner Name', 'owner_name', ['placeholder' => 'e.g. Nimal Jayasinghe']) ?>
                            <?= $input('Owner NIC Number', 'owner_nic', ['placeholder' => '198612345678 or 861234567V', 'mono' => true]) ?>
                            <?= $phone('Owner Contact Number', 'owner_phone') ?>
                            <?= $select('Vehicle Status', 'vehicle_status', ['Active', 'Inactive', 'Under Maintenance'], ['placeholder' => 'Select status', 'default' => 'Active']) ?>
                            <?= $input('Assigned Driver (NIC or Driver ID)', 'driver_ref', ['placeholder' => 'e.g. Kasun Perera — DRV-1042', 'required' => false, 'optional' => true, 'span' => true]) ?>
                        </div>
                    </section>

                    <!-- 04 Revenue licence & insurance -->
                    <section class="form-card">
                        <header><span class="step">04</span><h3>Revenue Licence &amp; Insurance</h3></header>
                        <div class="grid2">
                            <?= $input('Revenue Licence Number', 'rev_licence', ['placeholder' => 'E.G. RL-WP-2026-88412', 'mono' => true]) ?>
                            <?= $input('Licence Expiry Date', 'rev_expiry', ['type' => 'date']) ?>
                            <?= $input('Insurance Policy Number', 'ins_policy', ['placeholder' => 'E.G. POL-CM-992014', 'mono' => true]) ?>
                            <?= $input('Insurance Expiry Date', 'ins_expiry', ['type' => 'date']) ?>
                            <?= $input('MeterGo Hardware / GPS Unit ID', 'gps_unit', ['placeholder' => 'E.G. MG-MTR-44019', 'mono' => true, 'required' => false, 'optional' => true, 'span' => true]) ?>
                        </div>
                    </section>

                    <div class="form-actions">
                        <a href="<?= $e($url('/operator/dashboard')) ?>" class="btn-line pill">Cancel</a>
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