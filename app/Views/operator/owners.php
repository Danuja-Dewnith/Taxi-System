<?php
/**
 * Operator: Owners Management Page (`owner` table + Register & Edit modals).
 *
 * @var string $title, $name, $initials, $role
 * @var int $unread
 * @var array<int, array<string, mixed>> $records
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
$title = $title ?? 'Owners Management';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA Operator';
$unread = (int) ($unread ?? 0);
$records = $records ?? [];
$stats = $stats ?? ['total' => 0, 'active' => 0, 'inactive' => 0, 'drivers' => 0];
$openCreate = !empty($openCreate);
$old = $old ?? [];
$errors = $errors ?? [];
$dbError = $dbError ?? null;
$activeNav = 'owner';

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
                <small>Dashboard / Owners</small>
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
                    <h2>Owners Directory</h2>
                    <p>View, register, edit, and activate or deactivate vehicle owners.</p>
                </div>
                <button type="button" class="btn-primary" data-open-modal="createModal">
                    <?= $icon('plus') ?>Register Owner
                </button>
            </div>

            <!-- KPI Stats -->
            <section class="stats">
                <article class="card stat">
                    <div>
                        <small>Total Owners</small>
                        <strong><?= $e($stats['total']) ?></strong>
                        <span class="sub blue">Registered vehicle owners</span>
                    </div>
                    <span class="tile tone-blue"><?= $icon('owner') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Active Owners</small>
                        <strong><?= $e($stats['active']) ?></strong>
                        <span class="sub green">Active fleet accounts</span>
                    </div>
                    <span class="tile tone-green"><?= $icon('tick') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Inactive Owners</small>
                        <strong><?= $e($stats['inactive']) ?></strong>
                        <span class="sub muted">Deactivated accounts</span>
                    </div>
                    <span class="tile tone-orange"><?= $icon('user') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Assigned Drivers</small>
                        <strong><?= $e($stats['drivers']) ?></strong>
                        <span class="sub muted">Drivers under owners</span>
                    </div>
                    <span class="tile tone-yellow"><?= $icon('driver') ?></span>
                </article>
            </section>

            <!-- Owners Table -->
            <section class="card table-card">
                <div class="table-head">
                    <div>
                        <h3>Registered Owners</h3>
                        <p>Manage owner contact details, addresses, linked drivers, and active status.</p>
                    </div>
                    <div class="filters">
                        <label class="filter-search">
                            <svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                            <input type="search" id="manageSearch" placeholder="Search owner ID, name, NIC, phone, address...">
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
                                <th>Owner ID</th>
                                <th>Owner Name</th>
                                <th>NIC Number</th>
                                <th>Contact</th>
                                <th>Address</th>
                                <th>Drivers</th>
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
                            <tr data-type="owner" data-status="<?= $e($statusKey) ?>">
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
                                <td class="muted"><?= $e($rec['driver_label']) ?></td>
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
                                                data-type="owner"
                                                data-id="<?= $e($rec['id']) ?>"
                                                data-name="<?= $e($rec['name']) ?>"
                                                data-nic="<?= $e($rec['nic']) ?>"
                                                data-contact="<?= $e($rec['contact']) ?>"
                                                data-contact2="<?= $e($rec['contact2']) ?>"
                                                data-address="<?= $e($rec['address']) ?>">
                                            Edit
                                        </button>
                                        <?php if (!$isSuspended): ?>
                                            <form method="post" action="<?= $e($url('/operator/owners/toggle')) ?>" class="inline-form"
                                                  data-confirm="<?= $e(($isActive ? 'Deactivate owner ' : 'Activate owner ') . $rec['name'] . ' (#' . $rec['id'] . ')?') ?>">
                                                <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                                                <input type="hidden" name="record_type" value="owner">
                                                <input type="hidden" name="record_id" value="<?= $e($rec['id']) ?>">
                                                <input type="hidden" name="target_active" value="<?= $isActive ? '0' : '1' ?>">
                                                <button type="submit" class="act-btn <?= $isActive ? 'act-deact' : 'act-act' ?>">
                                                    <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($isSuspended): ?>
                                            <form method="post" action="<?= $e($url('/operator/owners/suspend')) ?>" class="inline-form"
                                                  data-confirm="<?= $e('Unsuspend owner ' . $rec['name'] . ' (#' . $rec['id'] . ')?') ?>">
                                                <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                                                <input type="hidden" name="record_id" value="<?= $e($rec['id']) ?>">
                                                <input type="hidden" name="target_suspended" value="0">
                                                <button type="submit" class="act-btn act-unsusp">Unsuspend</button>
                                            </form>
                                        <?php else: ?>
                                            <button type="button"
                                                    class="act-btn act-susp"
                                                    data-open-suspend
                                                    data-action="<?= $e($url('/operator/owners/suspend')) ?>"
                                                    data-entity="Owner"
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
                    <p class="empty" id="manageEmpty" <?= $records === [] ? '' : 'hidden' ?>>No owners match your filters.</p>
                </div>

                <footer class="table-foot">
                    <span id="manageCount">Showing <?= count($records) ?> owner<?= count($records) === 1 ? '' : 's' ?></span>
                    <div class="pager" id="managePager"></div>
                </footer>
            </section>
        </main>
    </div>
</div>

<!-- Pop-up Modal 1: Register New Owner -->
<div class="modal-backdrop<?= $openCreate ? ' open' : '' ?>" id="createModal" role="dialog" aria-modal="true" aria-labelledby="createModalTitle" <?= $openCreate ? '' : 'hidden' ?>>
    <div class="modal modal-lg">
        <header class="modal-head">
            <div>
                <h2 id="createModalTitle">Register New Owner</h2>
                <p>Add a new vehicle owner directly into the owner table.</p>
            </div>
            <button type="button" class="modal-close" data-close-modal aria-label="Close popup">&times;</button>
        </header>

        <form id="regForm" method="post" action="<?= $e($url('/operator/owners')) ?>" novalidate>
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="account_type" value="owner">

            <div class="modal-body">
                <div class="flash-bar is-info" style="margin-bottom:14px">
                    An Owner Portal login account will be created automatically using the owner's <strong>NIC Number</strong> as both initial username and password. The owner will be prompted to set a new username and password on first sign-in.
                </div>

                <!-- 01 Personal & Contact -->
                <section class="form-card">
                    <header><span class="step">01</span><h3>Owner Details &amp; Contact</h3><span class="req-note">* Required fields</span></header>
                    <div class="grid2">
                        <?= $input('Full Name', 'full_name', ['placeholder' => 'e.g. Nimal Jayasinghe', 'span' => true, 'attrs' => 'maxlength="150"']) ?>
                        <?= $input('NIC Number', 'nic_number', ['placeholder' => '198012345678 or 801234567V', 'mono' => true, 'attrs' => 'maxlength="20"']) ?>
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
            </div>

            <footer class="modal-foot">
                <button type="button" class="btn-line pill" data-close-modal>Cancel</button>
                <button type="reset" class="btn-line pill">Reset Form</button>
                <button type="submit" class="btn-primary push" id="createSubmitBtn">Register Owner</button>
            </footer>
        </form>
    </div>
</div>

<!-- Pop-up Modal 2: Edit Owner -->
<div class="modal-backdrop" id="editModal" role="dialog" aria-modal="true" aria-labelledby="editModalTitle" hidden>
    <div class="modal modal-md">
        <header class="modal-head">
            <div>
                <h2 id="editModalTitle">Edit Owner</h2>
                <p id="editModalSub">Update owner details in the owner table.</p>
            </div>
            <button type="button" class="modal-close" data-close-modal aria-label="Close popup">&times;</button>
        </header>

        <form id="editPersonForm" method="post" action="<?= $e($url('/operator/owners/update')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="record_type" id="editType" value="owner">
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
                        <label class="field mono-in span2">
                            <span class="lbl">Secondary Contact <span class="opt">(Optional)</span></span>
                            <input type="text" name="contact2" id="editContact2" maxlength="20">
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
