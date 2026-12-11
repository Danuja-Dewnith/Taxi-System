<?php
/**
 * Operator: Register New Driver view.
 *
 * @var string $title
 * @var string $name, $initials, $role
 * @var int $unread
 * @var array<string, mixed> $old                 Previous input after a failed POST
 * @var array<string, string> $errors             Field => message
 * @var array<int, string> $districts, $provinces, $vehicleTypes, $vehicleCategories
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
$title = $title ?? 'Register New Driver';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA User';
$unread = $unread ?? 0;
$old = $old ?? [];
$errors = $errors ?? [];
$activeNav = 'driver';

$districts = $districts ?? ['Ampara', 'Anuradhapura', 'Badulla', 'Batticaloa', 'Colombo', 'Galle', 'Gampaha', 'Hambantota', 'Jaffna', 'Kalutara', 'Kandy', 'Kegalle', 'Kilinochchi', 'Kurunegala', 'Mannar', 'Matale', 'Matara', 'Monaragala', 'Mullaitivu', 'Nuwara Eliya', 'Polonnaruwa', 'Puttalam', 'Ratnapura', 'Trincomalee', 'Vavuniya'];
$provinces = $provinces ?? ['Central', 'Eastern', 'North Central', 'Northern', 'North Western', 'Sabaragamuwa', 'Southern', 'Uva', 'Western'];
$vehicleTypes = $vehicleTypes ?? ['Car', 'Van', 'Three-Wheeler', 'Motorcycle', 'Mini Bus', 'Bus'];
$vehicleCategories = $vehicleCategories ?? ['Economy', 'Comfort', 'Premium', 'Van / Group'];

$makeHelpers = require __DIR__ . '/partials/form_helpers.php';
$h = $makeHelpers($old, $errors);
['icon' => $icon, 'nav' => $nav, 'input' => $input, 'select' => $select, 'phone' => $phone, 'password' => $password] = $h;

$accountType = (string) ($old['account_type'] ?? 'driver');
$vehicleCount = max(1, count((array) ($old['vehicle_reg'] ?? [])));

/** One vehicle block. $blank = true renders the empty copy used by the "Add Another Vehicle" template. */
$vehicleBlock = static function (int $i, bool $blank) use ($input, $select, $old, $vehicleTypes, $vehicleCategories, $icon): string {
    $get = static function (string $k) use ($old, $i, $blank): string {
        if ($blank) {
            return '';
        }
        $arr = (array) ($old[$k] ?? []);
        return isset($arr[$i]) && is_scalar($arr[$i]) ? (string) $arr[$i] : '';
    };
    $key = static fn(string $k): string => $blank ? '_none' : $k . '.' . $i;

    return '<div class="veh-block">'
        . '<div class="veh-head"' . ($i === 0 && !$blank ? ' style="display:none"' : '') . '><strong data-veh-title>Vehicle ' . ($i + 1) . '</strong>'
        . ($i > 0 || $blank ? '<button type="button" class="link-btn" data-remove-vehicle>Remove</button>' : '') . '</div>'
        . '<div class="grid2">'
        . $input('Vehicle Registration Number', 'vehicle_reg[]', ['placeholder' => 'e.g. WP CAB-1234', 'mono' => true, 'value' => $get('vehicle_reg'), 'key' => $key('vehicle_reg')])
        . $select('Vehicle Type', 'vehicle_type[]', $vehicleTypes, ['placeholder' => 'Select type', 'value' => $get('vehicle_type'), 'key' => $key('vehicle_type')])
        . $input('Vehicle Make', 'vehicle_make[]', ['placeholder' => 'e.g. Toyota', 'value' => $get('vehicle_make'), 'key' => $key('vehicle_make')])
        . $input('Vehicle Model', 'vehicle_model[]', ['placeholder' => 'e.g. Axio', 'value' => $get('vehicle_model'), 'key' => $key('vehicle_model')])
        . $select('Vehicle Category', 'vehicle_category[]', $vehicleCategories, ['placeholder' => 'Select category', 'span' => true, 'value' => $get('vehicle_category'), 'key' => $key('vehicle_category')])
        . '</div></div>';
};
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
            <div class="title-block"><h1><?= $e($title) ?></h1><small>Dashboard / Drivers / Register Driver</small></div>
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
                    <a href="<?= $e($url('/operator/drivers')) ?>">Drivers</a> <span>/</span>
                    <b>Register Driver</b>
                </nav>
                <div class="page-head">
                    <div>
                        <h2>Register New Driver</h2>
                        <p>Add a new driver and their vehicle information to the MeterGo platform.</p>
                    </div>
                    <a href="<?= $e($url('/operator/drivers')) ?>" class="btn-line"><?= $icon('back') ?>Back to Drivers</a>
                </div>

                <form id="regForm" class="form-page" style="max-width:none;padding:0" method="post" action="<?= $e($url('/operator/drivers')) ?>" novalidate>
                    <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

                    <!-- Account type -->
                    <section class="form-card">
                        <header>
                            <div class="grow"><h3>Select Account Type</h3><p>Choose whether you are registering a Vehicle Owner or a Driver.</p></div>
                            <span class="pill-tag">Required</span>
                        </header>
                        <div class="type-grid">
                            <label class="type-card<?= $accountType === 'driver' ? ' on' : '' ?>">
                                <input type="radio" name="account_type" value="driver"<?= $accountType === 'driver' ? ' checked' : '' ?>>
                                <span class="tile"><?= $icon('driver') ?></span>
                                <span><strong>Driver</strong><small>Operates a vehicle on MeterGo</small></span>
                                <span class="tick"><?= $icon('tick') ?></span>
                            </label>
                            <label class="type-card<?= $accountType === 'owner' ? ' on' : '' ?>">
                                <input type="radio" name="account_type" value="owner"<?= $accountType === 'owner' ? ' checked' : '' ?>>
                                <span class="tile"><?= $icon('owner') ?></span>
                                <span><strong>Owner</strong><small>Owns one or more vehicles</small></span>
                                <span class="tick"><?= $icon('tick') ?></span>
                            </label>
                        </div>
                    </section>

                    <!-- 01 Personal -->
                    <section class="form-card">
                        <header><span class="step">01</span><h3>Personal Information</h3><span class="req-note">* Required fields</span></header>
                        <div class="grid2">
                            <?= $input('Full Name', 'full_name', ['placeholder' => 'e.g. Kasun Ranjan Perera', 'span' => true]) ?>
                            <?= $input('NIC Number', 'nic', ['placeholder' => '199612345678 or 961234567V', 'mono' => true]) ?>
                            <?= $input('Date of Birth', 'dob', ['type' => 'date']) ?>
                            <?= $select('Gender', 'gender', ['Male', 'Female', 'Other'], ['placeholder' => 'Select gender']) ?>
                            <?= $input('Email Address', 'email', ['type' => 'email', 'placeholder' => 'driver@example.lk']) ?>
                            <?= $phone('Mobile Number', 'phone', ['span' => true]) ?>
                        </div>
                    </section>

                    <!-- 02 Address -->
                    <section class="form-card">
                        <header><span class="step">02</span><h3>Address Information</h3></header>
                        <div class="grid2">
                            <?= $input('House Number / Street', 'address', ['placeholder' => 'e.g. No. 42, Galle Road, Dehiwala', 'span' => true]) ?>
                            <?= $input('City', 'city', ['placeholder' => 'e.g. Colombo']) ?>
                            <?= $select('District', 'district', $districts, ['placeholder' => 'Select district']) ?>
                            <?= $select('Province', 'province', $provinces, ['placeholder' => 'Select province']) ?>
                            <?= $input('Postal Code', 'postal', ['placeholder' => 'e.g. 10350', 'mono' => true]) ?>
                        </div>
                    </section>

                    <!-- 03 Account -->
                    <section class="form-card">
                        <header><span class="step">03</span><h3>Account Information</h3></header>
                        <div class="grid2">
                            <?= $input('Username', 'username', ['placeholder' => 'e.g. kasun.perera']) ?>
                            <?= $select('Account Status', 'status', ['Active', 'Inactive', 'Suspended'], ['placeholder' => 'Select status', 'default' => 'Active']) ?>
                            <?= $password('Password', 'password', 'Min 8 characters') ?>
                            <?= $password('Confirm Password', 'password_confirm', 'Re-enter password') ?>
                        </div>
                    </section>

                   
                    <template id="vehicleTpl"><?= $vehicleBlock(0, true) ?></template>

                    <div class="form-actions">
                        <a href="<?= $e($url('/operator/dashboard')) ?>" class="btn-line pill">Cancel</a>
                        <button type="reset" class="btn-line pill">Reset Form</button>
                        <button type="submit" class="btn-primary push">Register Driver</button>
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