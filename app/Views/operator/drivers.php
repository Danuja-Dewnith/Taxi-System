<?php
/**
 * Operator: Drivers Management Page (`driver` table + Register & Edit modals).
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
$title = $title ?? 'Drivers Management';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA Operator';
$unread = (int) ($unread ?? 0);
$records = $records ?? [];
$ownerOptions = $ownerOptions ?? [];
// One owner = one driver: the create form only offers owners without a driver yet.
$freeOwnerOptions = $freeOwnerOptions ?? $ownerOptions;
$ownerDriverInfo = $ownerDriverInfo ?? [];
$stats = $stats ?? ['total' => 0, 'active' => 0, 'inactive' => 0, 'owners' => 0];
$openCreate = !empty($openCreate);
$old = $old ?? [];
$errors = $errors ?? [];
$dbError = $dbError ?? null;
$activeNav = 'driver';

$makeHelpers = require __DIR__ . '/partials/form_helpers.php';
$h = $makeHelpers($old, $errors);
['icon' => $icon, 'input' => $input, 'select' => $select, 'phone' => $phone] = $h;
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
                <small>Dashboard / Drivers</small>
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
                    <h2>Drivers Directory</h2>
                    <p>View, register, edit, and activate or deactivate fleet drivers.</p>
                </div>
                <button type="button" class="btn-primary" data-open-modal="createModal">
                    <?= $icon('plus') ?>Register Driver
                </button>
            </div>

            <!-- KPI Stats -->
            <section class="stats">
                <article class="card stat">
                    <div>
                        <small>Total Drivers</small>
                        <strong><?= $e($stats['total']) ?></strong>
                        <span class="sub blue">Registered in fleet</span>
                    </div>
                    <span class="tile tone-blue"><?= $icon('driver') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Active Drivers</small>
                        <strong><?= $e($stats['active']) ?></strong>
                        <span class="sub green">Cleared for dispatch</span>
                    </div>
                    <span class="tile tone-green"><?= $icon('tick') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Inactive Drivers</small>
                        <strong><?= $e($stats['inactive']) ?></strong>
                        <span class="sub muted">Deactivated accounts</span>
                    </div>
                    <span class="tile tone-orange"><?= $icon('user') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Available Owners</small>
                        <strong><?= $e($stats['owners']) ?></strong>
                        <span class="sub muted">Registered vehicle owners</span>
                    </div>
                    <span class="tile tone-yellow"><?= $icon('owner') ?></span>
                </article>
            </section>

            <!-- Drivers Table -->
            <section class="card table-card">
                <div class="table-head">
                    <div>
                        <h3>Registered Drivers</h3>
                        <p>Manage driver details, addresses, assigned owners, and active status.</p>
                    </div>
                    <div class="filters">
                        <label class="filter-search">
                            <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                            <input type="search" id="manageSearch" placeholder="Search ID, name, NIC, phone, owner, address...">
                        </label>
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
                                <th>Driver ID</th>
                                <th>Driver Name</th>
                                <th>NIC Number</th>
                                <th>Contact</th>
                                <th>Address</th>
                                <th>Owner</th>
                                <th>Status</th>
                                <th class="r">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($records as $rec): ?>
                            <?php
                            $isSuspended = !empty($rec['is_suspended']);
                            $isActive = !empty($rec['active']);
                            $statusKey = (string) ($rec['status_key'] ?? ($isSuspended ? 'suspended' : ($isActive ? 'active' : 'inactive')));
                            $statusLabel = (string) ($rec['status_label'] ?? ($isSuspended ? 'Suspended' : ($isActive ? 'Active' : 'Inactive')));
                            $chipCls = $isSuspended ? 'susp' : ($isActive ? 'done' : 'off');
                            ?>
                            <tr data-type="driver" data-status="<?= $e($statusKey) ?>">
                                <td class="mono">#<?= $e($rec['id']) ?></td>
                                <td><strong><?= $e($rec['name']) ?></strong></td>
                                <td class="mono"><?= $e($rec['nic'] !== '' ? $rec['nic'] : '—') ?></td>
                                <td>
                                    <div class="mono"><?= $e($rec['contact']) ?></div>
                                    <?php if ($rec['contact2'] !== ''): ?>
                                        <div class="muted mono" style="font-size:10.5px"><?= $e($rec['contact2']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="muted">
                                    <div><?= $e($rec['address'] !== '' ? $rec['address'] : '—') ?></div>
                                </td>
                                <td class="muted">
                                    <?= $e($rec['owner_name'] !== '' ? $rec['owner_name'] : '—') ?>
                                    <?php if (!empty($rec['owner_id'])): ?>
                                        <div class="mono" style="font-size:10.5px">#<?= $e($rec['owner_id']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="chip <?= $chipCls ?>">
                                        <?= $e($statusLabel) ?>
                                    </span>
                                    <?php if (!empty($rec['remark'])): ?>
                                        <div class="muted" style="font-size:10.5px;margin-top:3px;max-width:200px"><?= $e($rec['remark']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="r">
                                    <div class="row-actions">
                                        <button type="button"
                                                class="act-btn act-edit"
                                                data-edit-person
                                                data-type="driver"
                                                data-id="<?= $e($rec['id']) ?>"
                                                data-name="<?= $e($rec['name']) ?>"
                                                data-nic="<?= $e($rec['nic']) ?>"
                                                data-contact="<?= $e($rec['contact']) ?>"
                                                data-contact2="<?= $e($rec['contact2']) ?>"
                                                data-address="<?= $e($rec['address']) ?>"
                                                data-owner-id="<?= $e($rec['owner_id']) ?>">
                                            Edit
                                        </button>
                                        <?php if (!$isSuspended): ?>
                                            <form method="post" action="<?= $e($url('/operator/drivers/toggle')) ?>" class="inline-form"
                                                  data-confirm="<?= $e(($isActive ? 'Deactivate driver ' : 'Activate driver ') . $rec['name'] . ' (#' . $rec['id'] . ')?') ?>">
                                                <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                                                <input type="hidden" name="record_type" value="driver">
                                                <input type="hidden" name="record_id" value="<?= $e($rec['id']) ?>">
                                                <input type="hidden" name="target_active" value="<?= $isActive ? '0' : '1' ?>">
                                                <button type="submit" class="act-btn <?= $isActive ? 'act-deact' : 'act-act' ?>">
                                                    <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($isSuspended): ?>
                                            <form method="post" action="<?= $e($url('/operator/drivers/suspend')) ?>" class="inline-form"
                                                  data-confirm="<?= $e('Unsuspend driver ' . $rec['name'] . ' (#' . $rec['id'] . ')?') ?>">
                                                <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                                                <input type="hidden" name="record_id" value="<?= $e($rec['id']) ?>">
                                                <input type="hidden" name="target_suspended" value="0">
                                                <button type="submit" class="act-btn act-unsusp">Unsuspend</button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button"
                                                    class="act-btn act-susp"
                                                    data-open-suspend
                                                    data-action="<?= $e($url('/operator/drivers/suspend')) ?>"
                                                    data-entity="Driver"
                                                    data-id="<?= $e($rec['id']) ?>"
                                                    data-label="<?= $e($rec['name'] . ' (#' . $rec['id'] . ')') ?>">
                                                Suspend
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="empty" id="manageEmpty" <?= $records === [] ? '' : 'hidden' ?>>No drivers match your filters.</p>
                </div>

                <footer class="table-foot">
                    <span id="manageCount">Showing <?= count($records) ?> driver<?= count($records) === 1 ? '' : 's' ?></span>
                    <div class="pager" id="managePager"></div>
                </footer>
            </section>
        </main>
    </div>
</div>

<!-- Pop-up Modal 1: Register New Driver -->
<div class="modal-backdrop<?= $openCreate ? ' open' : '' ?>" id="createModal" role="dialog" aria-modal="true" aria-labelledby="createModalTitle" <?= $openCreate ? '' : 'hidden' ?>>
    <div class="modal modal-lg">
        <header class="modal-head">
            <div>
                <h2 id="createModalTitle">Register New Driver</h2>
                <p>Add a new fleet driver directly into the driver table.</p>
            </div>
            <button type="button" class="modal-close" data-close-modal aria-label="Close popup">&times;</button>
        </header>

        <form id="regForm" method="post" action="<?= $e($url('/operator/drivers')) ?>" novalidate>
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="account_type" value="driver">

            <div class="modal-body">
                <?php if ($ownerOptions === []): ?>
                    <div class="flash-bar is-info" role="status">
                        No owners found yet. <a href="<?= $e($url('/operator/owners?modal=create')) ?>" style="font-weight:700;text-decoration:underline">Register an Owner first</a> before creating a driver.
                    </div>
                <?php elseif ($freeOwnerOptions === []): ?>
                    <div class="flash-bar is-info" role="status">
                        Every registered owner already has a driver (each owner can have only one).
                        <a href="<?= $e($url('/operator/vehicle-reg')) ?>" style="font-weight:700;text-decoration:underline">Use Vehicle Registration</a> to add a new owner, driver and vehicle together.
                    </div>
                <?php endif; ?>

                <!-- 01 Personal & Contact -->
                <section class="form-card">
                    <header><span class="step">01</span><h3>Driver Details &amp; Contact</h3><span class="req-note">* Required fields</span></header>
                    <div class="grid2">
                        <?= $input('Full Name', 'full_name', ['placeholder' => 'e.g. Kasun Ranjan Perera', 'span' => true, 'attrs' => 'maxlength="150"']) ?>
                        <?= $input('NIC Number', 'nic_number', ['placeholder' => '199612345678 or 961234567V', 'mono' => true, 'attrs' => 'maxlength="20"']) ?>
                        <?= $select('Account Status', 'status', ['Active', 'Inactive'], ['placeholder' => 'Select status', 'default' => 'Active', 'required' => false]) ?>
                        <?= $phone('Primary Contact', 'contact', ['placeholder' => '77 482 9104', 'attrs' => 'maxlength="20"']) ?>
                        <?= $phone('Secondary Contact', 'contact2', ['placeholder' => '71 234 5678', 'required' => false, 'optional' => true, 'attrs' => 'maxlength="20"']) ?>
                    </div>
                </section>

                <!-- 02 Address -->
                <section class="form-card">
                    <header><span class="step">02</span><h3>Address Information</h3></header>
                    <div class="grid2">
                        <?= $input('Address', 'address', ['placeholder' => 'e.g. No. 42, Galle Road, Dehiwala, Colombo', 'span' => true, 'attrs' => 'maxlength="255"']) ?>
                    </div>
                </section>

                <!-- 03 Owner Assignment & Auto Portal Account -->
                <section class="form-card">
                    <header>
                        <span class="step">03</span><h3>Owner Assignment &amp; Portal Account</h3>
                        <span class="grow"></span>
                        <a href="<?= $e($url('/operator/owners?modal=create')) ?>" class="btn-line"><?= $icon('userplus') ?>New Owner</a>
                    </header>
                    <div class="grid2">
                        <?= $select('Assigned Owner', 'owner_id', $freeOwnerOptions, ['placeholder' => 'Select vehicle owner (owners without a driver)', 'required' => true, 'span' => true, 'assoc' => true]) ?>
                        <div class="flash-bar is-info span2" role="note" style="margin:0">
                            <strong>Automatic Driver Login:</strong> A Driver Portal account will be created automatically using the driver's <strong>NIC number</strong> as both the initial username and password. On first sign-in, the driver will be required to change their password and can set a new username.
                        </div>
                    </div>
                </section>
            </div>

            <footer class="modal-foot">
                <button type="button" class="btn-line pill" data-close-modal>Cancel</button>
                <button type="reset" class="btn-line pill">Reset Form</button>
                <button type="submit" class="btn-primary push" id="createSubmitBtn">Register Driver</button>
            </footer>
        </form>
    </div>
</div>

<!-- Pop-up Modal 2: Edit Driver -->
<div class="modal-backdrop" id="editModal" role="dialog" aria-modal="true" aria-labelledby="editModalTitle" hidden>
    <div class="modal modal-md">
        <header class="modal-head">
            <div>
                <h2 id="editModalTitle">Edit Driver</h2>
                <p id="editModalSub">Update driver details in the driver table.</p>
            </div>
            <button type="button" class="modal-close" data-close-modal aria-label="Close popup">&times;</button>
        </header>

        <form id="editPersonForm" method="post" action="<?= $e($url('/operator/drivers/update')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="record_type" id="editType" value="driver">
            <input type="hidden" name="record_id" id="editId">

            <div class="modal-body">
                <section class="form-card">
                    <div class="grid2">
                        <label class="field span2">
                            <span class="lbl">Full Name <span class="req">*</span></span>
                            <input type="text" name="name" id="editName" maxlength="150" required>
                        </label>
                        <label class="field mono-in">
                            <span class="lbl">NIC Number <span class="req">*</span></span>
                            <input type="text" name="nic_number" id="editNic" maxlength="20" required>
                        </label>
                        <label class="field mono-in">
                            <span class="lbl">Primary Contact <span class="req">*</span></span>
                            <input type="text" name="contact" id="editContact" maxlength="20" required>
                        </label>
                        <label class="field mono-in">
                            <span class="lbl">Secondary Contact <span class="opt">(Optional)</span></span>
                            <input type="text" name="contact2" id="editContact2" maxlength="20">
                        </label>
                        <label class="field" id="editOwnerWrap">
                            <span class="lbl">Assigned Owner <span class="req">*</span></span>
                            <select name="owner_id" id="editOwnerId" required>
                                <option value="">Select owner</option>
                                <?php foreach ($ownerOptions as $oId => $oLabel): ?>
                                    <?php $ownersDriver = $ownerDriverInfo[(string) $oId] ?? null; ?>
                                    <option value="<?= $e($oId) ?>"
                                            data-label="<?= $e($oLabel) ?>"
                                            data-driver-id="<?= $e((string) ($ownersDriver['driver_id'] ?? '')) ?>"
                                            data-driver-name="<?= $e((string) ($ownersDriver['name'] ?? '')) ?>"><?= $e($oLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field span2">
                            <span class="lbl">Address <span class="req">*</span></span>
                            <input type="text" name="address" id="editAddress" maxlength="255" placeholder="House No., Street / Road, City" required>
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
