<?php
/**
 * Operator: Drivers & Owners Management Page (table + pop-up Register & Edit modals).
 *
 * @var string $title, $name, $initials, $role
 * @var int $unread
 * @var array<int, array<string, mixed>> $records
 * @var array<string, string> $ownerOptions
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
$title = $title ?? 'Drivers & Owners';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA Operator';
$unread = (int) ($unread ?? 0);
$records = $records ?? [];
$ownerOptions = $ownerOptions ?? [];
$stats = $stats ?? ['drivers' => 0, 'active_drivers' => 0, 'owners' => 0, 'inactive' => 0];
$openCreate = !empty($openCreate);
$old = $old ?? [];
$errors = $errors ?? [];
$dbError = $dbError ?? null;
$activeNav = 'driver';

$districts = ['Ampara', 'Anuradhapura', 'Badulla', 'Batticaloa', 'Colombo', 'Galle', 'Gampaha', 'Hambantota', 'Jaffna', 'Kalutara', 'Kandy', 'Kegalle', 'Kilinochchi', 'Kurunegala', 'Mannar', 'Matale', 'Matara', 'Monaragala', 'Mullaitivu', 'Nuwara Eliya', 'Polonnaruwa', 'Puttalam', 'Ratnapura', 'Trincomalee', 'Vavuniya'];
$provinces = ['Central', 'Eastern', 'North Central', 'Northern', 'North Western', 'Sabaragamuwa', 'Southern', 'Uva', 'Western'];
$vehicleTypes = ['Sedan', 'Mini', 'Van', 'SUV', 'Car', 'Three-Wheeler', 'Mini Bus'];
$vehicleCategories = ['Economy', 'Comfort', 'Premium', 'Van / Group'];

$makeHelpers = require __DIR__ . '/partials/form_helpers.php';
$h = $makeHelpers($old, $errors);
['icon' => $icon, 'input' => $input, 'select' => $select, 'phone' => $phone, 'password' => $password] = $h;

$accountType = (string) ($old['account_type'] ?? 'driver');
$vehicleCount = max(1, count((array) ($old['vehicle_reg'] ?? [])));

$vehicleBlock = static function (int $i, bool $blank) use ($input, $select, $old, $vehicleTypes, $vehicleCategories): string {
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
        . $input('Vehicle Registration Number', 'vehicle_reg[]', ['placeholder' => 'e.g. WP CAB-1234', 'mono' => true, 'required' => false, 'value' => $get('vehicle_reg'), 'key' => $key('vehicle_reg')])
        . $select('Vehicle Type', 'vehicle_type[]', $vehicleTypes, ['placeholder' => 'Select type', 'required' => false, 'value' => $get('vehicle_type'), 'key' => $key('vehicle_type')])
        . $input('Vehicle Make', 'vehicle_make[]', ['placeholder' => 'e.g. Toyota', 'required' => false, 'value' => $get('vehicle_make'), 'key' => $key('vehicle_make')])
        . $input('Vehicle Model', 'vehicle_model[]', ['placeholder' => 'e.g. Axio', 'required' => false, 'value' => $get('vehicle_model'), 'key' => $key('vehicle_model')])
        . $select('Vehicle Category', 'vehicle_category[]', $vehicleCategories, ['placeholder' => 'Select category', 'required' => false, 'span' => true, 'value' => $get('vehicle_category'), 'key' => $key('vehicle_category')])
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
            <div class="title-block">
                <h1><?= $e($title) ?></h1>
                <small>Dashboard / Drivers &amp; Owners</small>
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
                    <h2>Drivers &amp; Owners Directory</h2>
                    <p>View, register, edit, and activate or deactivate drivers and vehicle owners.</p>
                </div>
                <button type="button" class="btn-primary" data-open-modal="createModal">
                    <?= $icon('plus') ?>Register Driver / Owner
                </button>
            </div>

            <!-- KPI Stats -->
            <section class="stats">
                <article class="card stat">
                    <div>
                        <small>Total Drivers</small>
                        <strong><?= $e($stats['drivers']) ?></strong>
                        <span class="sub blue">Registered in fleet</span>
                    </div>
                    <span class="tile tone-blue"><?= $icon('driver') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Active Drivers</small>
                        <strong><?= $e($stats['active_drivers']) ?></strong>
                        <span class="sub green">Cleared for dispatch</span>
                    </div>
                    <span class="tile tone-green"><?= $icon('tick') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Total Owners</small>
                        <strong><?= $e($stats['owners']) ?></strong>
                        <span class="sub muted">Vehicle owners</span>
                    </div>
                    <span class="tile tone-yellow"><?= $icon('owner') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Inactive / Suspended</small>
                        <strong><?= $e($stats['inactive']) ?></strong>
                        <span class="sub muted">Deactivated accounts</span>
                    </div>
                    <span class="tile tone-orange"><?= $icon('user') ?></span>
                </article>
            </section>

            <!-- Directory Table -->
            <section class="card table-card">
                <div class="table-head">
                    <div class="seg-tabs" id="typeTabs" role="tablist" aria-label="Filter by account type">
                        <button type="button" class="tab-btn active" data-tab="">All (<?= count($records) ?>)</button>
                        <button type="button" class="tab-btn" data-tab="driver">Drivers (<?= (int) $stats['drivers'] ?>)</button>
                        <button type="button" class="tab-btn" data-tab="owner">Owners (<?= (int) $stats['owners'] ?>)</button>
                    </div>
                    <div class="filters">
                        <label class="filter-search">
                            <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                            <input type="search" id="manageSearch" placeholder="Search ID, name, NIC, phone...">
                        </label>
                        <select id="manageStatus" aria-label="Status filter">
                            <option value="">All Statuses</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="table-wrap">
                    <table id="manageTable">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Account Type</th>
                                <th>NIC Number</th>
                                <th>Mobile</th>
                                <th>Owner / Fleet</th>
                                <th>Status</th>
                                <th class="r">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($records as $rec): ?>
                            <?php
                            $isDriver = $rec['type'] === 'driver';
                            $isActive = !empty($rec['active']);
                            $statusKey = $isActive ? 'active' : 'inactive';
                            ?>
                            <tr data-type="<?= $e($rec['type']) ?>" data-status="<?= $statusKey ?>">
                                <td class="mono"><?= $e($rec['id']) ?></td>
                                <td>
                                    <strong><?= $e($rec['name']) ?></strong>
                                    <?php if ($rec['address2'] !== ''): ?>
                                        <div class="muted" style="font-size:10.5px"><?= $e($rec['address2']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="chip <?= $isDriver ? 'pax' : 'reg' ?>">
                                        <?= $isDriver ? 'Driver' : 'Owner' ?>
                                    </span>
                                </td>
                                <td class="mono"><?= $e($rec['nic'] !== '' ? $rec['nic'] : '—') ?></td>
                                <td class="mono"><?= $e($rec['contact']) ?></td>
                                <td class="muted">
                                    <?php if ($isDriver): ?>
                                        <?= $e($rec['vehicle_label']) ?>
                                        <?php if ($rec['owner_name'] !== ''): ?>
                                            <div style="font-size:10.5px">Owner: <?= $e($rec['owner_name']) ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?= $e($rec['vehicle_label']) ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="chip <?= $isActive ? 'done' : 'off' ?>">
                                        <?= $isActive ? 'Active' : 'Inactive' ?>
                                    </span>
                                </td>
                                <td class="r">
                                    <div class="row-actions">
                                        <button type="button"
                                                class="act-btn act-edit"
                                                data-edit-person
                                                data-type="<?= $e($rec['type']) ?>"
                                                data-id="<?= $e($rec['id']) ?>"
                                                data-name="<?= $e($rec['name']) ?>"
                                                data-nic="<?= $e($rec['nic']) ?>"
                                                data-contact="<?= $e($rec['contact']) ?>"
                                                data-contact2="<?= $e($rec['contact2']) ?>"
                                                data-address1="<?= $e($rec['address1']) ?>"
                                                data-address2="<?= $e($rec['address2']) ?>"
                                                data-owner-id="<?= $e($rec['owner_id']) ?>">
                                            Edit
                                        </button>
                                        <form method="post" action="<?= $e($url('/operator/drivers/toggle')) ?>" class="inline-form"
                                              data-confirm="<?= $e(($isActive ? 'Deactivate ' : 'Activate ') . ($isDriver ? 'driver ' : 'owner ') . $rec['name'] . ' (' . $rec['id'] . ')?') ?>">
                                            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="record_type" value="<?= $e($rec['type']) ?>">
                                            <input type="hidden" name="record_id" value="<?= $e($rec['id']) ?>">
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
                    <p class="empty" id="manageEmpty" <?= $records === [] ? '' : 'hidden' ?>>No drivers or owners match your filters.</p>
                </div>

                <footer class="table-foot">
                    <span id="manageCount">Showing <?= count($records) ?> record<?= count($records) === 1 ? '' : 's' ?></span>
                    <div class="pager" id="managePager"></div>
                </footer>
            </section>
        </main>
    </div>
</div>

<!-- Pop-up Modal 1: Register New Driver / Owner -->
<div class="modal-backdrop<?= $openCreate ? ' open' : '' ?>" id="createModal" role="dialog" aria-modal="true" aria-labelledby="createModalTitle" <?= $openCreate ? '' : 'hidden' ?>>
    <div class="modal modal-lg">
        <header class="modal-head">
            <div>
                <h2 id="createModalTitle"><?= $accountType === 'owner' ? 'Register New Owner' : 'Register New Driver' ?></h2>
                <p>Add a new driver or vehicle owner directly into the database.</p>
            </div>
            <button type="button" class="modal-close" data-close-modal aria-label="Close popup">&times;</button>
        </header>

        <form id="regForm" method="post" action="<?= $e($url('/operator/drivers')) ?>" novalidate>
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

            <div class="modal-body">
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
                        <?= $input('Date of Birth', 'dob', ['type' => 'date', 'required' => false, 'optional' => true]) ?>
                        <?= $select('Gender', 'gender', ['Male', 'Female', 'Other'], ['placeholder' => 'Select gender', 'required' => false]) ?>
                        <?= $input('Email Address', 'email', ['type' => 'email', 'placeholder' => 'driver@example.lk', 'required' => false, 'optional' => true]) ?>
                        <?= $phone('Mobile Number', 'phone', ['span' => true]) ?>
                    </div>
                </section>

                <!-- 02 Address -->
                <section class="form-card">
                    <header><span class="step">02</span><h3>Address Information</h3></header>
                    <div class="grid2">
                        <?= $input('House Number / Street', 'address', ['placeholder' => 'e.g. No. 42, Galle Road, Dehiwala', 'span' => true]) ?>
                        <?= $input('City', 'city', ['placeholder' => 'e.g. Colombo']) ?>
                        <?= $select('District', 'district', $districts, ['placeholder' => 'Select district', 'required' => false]) ?>
                        <?= $select('Province', 'province', $provinces, ['placeholder' => 'Select province', 'required' => false]) ?>
                        <?= $input('Postal Code', 'postal', ['placeholder' => 'e.g. 10350', 'mono' => true, 'required' => false, 'optional' => true]) ?>
                    </div>
                </section>

                <!-- 03 Account & Owner Link -->
                <section class="form-card" data-driver-only>
                    <header><span class="step">03</span><h3>Account &amp; Owner Assignment</h3></header>
                    <div class="grid2">
                        <?= $select('Assigned Owner', 'owner_id', $ownerOptions, ['placeholder' => 'Select owner (default first)', 'required' => false]) ?>
                        <?= $select('Account Status', 'status', ['Active', 'Inactive'], ['placeholder' => 'Select status', 'default' => 'Active', 'required' => false]) ?>
                        <?= $password('Portal Password (Optional, min 8 chars)', 'password', 'Min 8 characters') ?>
                        <?= $password('Confirm Password', 'password_confirm', 'Re-enter password') ?>
                    </div>
                </section>

                <!-- 04 Vehicles (Driver only) -->
                <section class="form-card" data-driver-only>
                    <header>
                        <span class="step">04</span><h3>Vehicle Information (Optional)</h3><span class="grow"></span>
                        <button type="button" class="btn-line" id="addVehicle"><?= $icon('plus') ?>Add Another Vehicle</button>
                    </header>
                    <div id="vehicleList">
                        <?php for ($i = 0; $i < $vehicleCount; $i++): ?>
                            <?= $vehicleBlock($i, false) ?>
                        <?php endfor; ?>
                    </div>
                </section>
                <template id="vehicleTpl"><?= $vehicleBlock(0, true) ?></template>
            </div>

            <footer class="modal-foot">
                <button type="button" class="btn-line pill" data-close-modal>Cancel</button>
                <button type="reset" class="btn-line pill">Reset Form</button>
                <button type="submit" class="btn-primary push" id="createSubmitBtn">
                    <?= $accountType === 'owner' ? 'Register Owner' : 'Register Driver' ?>
                </button>
            </footer>
        </form>
    </div>
</div>

<!-- Pop-up Modal 2: Edit Driver / Owner -->
<div class="modal-backdrop" id="editModal" role="dialog" aria-modal="true" aria-labelledby="editModalTitle" hidden>
    <div class="modal modal-md">
        <header class="modal-head">
            <div>
                <h2 id="editModalTitle">Edit Driver</h2>
                <p id="editModalSub">Update record details in the database.</p>
            </div>
            <button type="button" class="modal-close" data-close-modal aria-label="Close popup">&times;</button>
        </header>

        <form id="editPersonForm" method="post" action="<?= $e($url('/operator/drivers/update')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="record_type" id="editType">
            <input type="hidden" name="record_id" id="editId">

            <div class="modal-body">
                <section class="form-card">
                    <div class="grid2">
                        <label class="field span2">
                            <span class="lbl">Full Name <span class="req">*</span></span>
                            <input type="text" name="name" id="editName" required>
                        </label>
                        <label class="field mono-in">
                            <span class="lbl">NIC Number</span>
                            <input type="text" name="nic" id="editNic">
                        </label>
                        <label class="field mono-in">
                            <span class="lbl">Primary Mobile <span class="req">*</span></span>
                            <input type="text" name="contact" id="editContact" required>
                        </label>
                        <label class="field mono-in">
                            <span class="lbl">Secondary Contact <span class="opt">(Optional)</span></span>
                            <input type="text" name="contact2" id="editContact2">
                        </label>
                        <label class="field" id="editOwnerWrap">
                            <span class="lbl">Assigned Owner</span>
                            <select name="owner_id" id="editOwnerId">
                                <option value="">Keep current owner</option>
                                <?php foreach ($ownerOptions as $oId => $oLabel): ?>
                                    <option value="<?= $e($oId) ?>"><?= $e($oLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field span2">
                            <span class="lbl">Address Line 1 <span class="req">*</span></span>
                            <input type="text" name="address1" id="editAddress1" required>
                        </label>
                        <label class="field span2">
                            <span class="lbl">City / Address Line 2</span>
                            <input type="text" name="address2" id="editAddress2">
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
