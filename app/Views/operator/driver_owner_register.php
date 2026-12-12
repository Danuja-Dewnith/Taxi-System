<?php
/**
 * Operator: Standalone Register New Driver / Owner view (2-part address & new schema).
 *
 * @var string $title
 * @var string $name, $initials, $role
 * @var int $unread
 * @var array<string, string> $ownerOptions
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
$title = $title ?? 'Register New Driver';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA Operator';
$unread = $unread ?? 0;
$ownerOptions = $ownerOptions ?? [];
$old = $old ?? [];
$errors = $errors ?? [];
$activeNav = 'driver';

$makeHelpers = require __DIR__ . '/partials/form_helpers.php';
$h = $makeHelpers($old, $errors);
['icon' => $icon, 'input' => $input, 'select' => $select, 'phone' => $phone] = $h;

$accountType = (string) ($old['account_type'] ?? 'driver');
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
            <div class="title-block"><h1><?= $e($title) ?></h1><small>Dashboard / Drivers / Register</small></div>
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
                        <p>Add a new driver or owner record to the MeterGo database.</p>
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

                    <!-- 01 Personal & Contact -->
                    <section class="form-card">
                        <header><span class="step">01</span><h3>Personal &amp; Contact Information</h3><span class="req-note">* Required fields</span></header>
                        <div class="grid2">
                            <?= $input('Full Name', 'full_name', ['placeholder' => 'e.g. Kasun Ranjan Perera', 'span' => true, 'attrs' => 'maxlength="150"']) ?>
                            <?= $input('NIC Number', 'nic_number', ['placeholder' => '199612345678 or 961234567V', 'mono' => true, 'attrs' => 'maxlength="20"']) ?>
                            <?= $select('Account Status', 'status', ['Active', 'Inactive'], ['placeholder' => 'Select status', 'default' => 'Active', 'required' => false]) ?>
                            <?= $phone('Primary Contact', 'contact', ['placeholder' => '77 482 9104', 'attrs' => 'maxlength="20"']) ?>
                            <?= $phone('Secondary Contact', 'contact2', ['placeholder' => '71 234 5678', 'required' => false, 'optional' => true, 'attrs' => 'maxlength="20"']) ?>
                        </div>
                    </section>

                    <!-- 02 Address (Divided into 2 parts) -->
                    <section class="form-card">
                        <header><span class="step">02</span><h3>Address Information</h3></header>
                        <div class="grid2">
                            <?= $input('Address Line 1', 'address1', ['placeholder' => 'e.g. No. 42, Galle Road', 'span' => true, 'attrs' => 'maxlength="255"']) ?>
                            <?= $input('Address Line 2', 'address2', ['placeholder' => 'e.g. Dehiwala, Colombo', 'required' => false, 'optional' => true, 'span' => true, 'attrs' => 'maxlength="255"']) ?>
                        </div>
                    </section>

                    <!-- 03 Driver Owner Assignment & Portal Account -->
                    <section class="form-card" data-driver-only>
                        <header><span class="step">03</span><h3>Owner Assignment &amp; Portal Account</h3></header>
                        <div class="grid2">
                            <?= $select('Assigned Owner', 'owner_id', $ownerOptions, ['placeholder' => 'Select vehicle owner', 'required' => true, 'span' => true, 'assoc' => true]) ?>
                            <div class="flash-bar is-info span2" role="note" style="margin:0">
                                <strong>Automatic Driver Login:</strong> A Driver Portal account will be created automatically using the driver's <strong>NIC number</strong> as both the initial username and password. On first sign-in, the driver will set a new password and can update their username.
                            </div>
                        </div>
                    </section>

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
