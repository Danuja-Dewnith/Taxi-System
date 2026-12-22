<?php
/**
 * Operator: Vehicle Registration Overview + Pop-up 3-Step Registration Wizard + Full Details (Eye) Modal.
 *
 * @var string $title, $name, $initials, $role, $activeNav
 * @var int $unread, $nextTurnNo
 * @var string $nextTurnCode, $today
 * @var array<int, array<string, mixed>> $registrations
 * @var array{total: int, active: int, inactive: int, suspended: int} $regStats
 * @var array<int, array{id: int, type_name: string, capacity: string, label: string}> $vehicleTypeOptions
 * @var bool $openCreate
 * @var array<string, mixed> $old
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
$title = $title ?? 'Vehicle Registration';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA Operator';
$unread = (int) ($unread ?? 0);
$activeNav = $activeNav ?? 'vehicle_reg';
$registrations = $registrations ?? [];
$regStats = $regStats ?? ['total' => 0, 'active' => 0, 'inactive' => 0, 'suspended' => 0];
$vehicleTypeOptions = $vehicleTypeOptions ?? [];
$nextTurnNo = (int) ($nextTurnNo ?? 1);
$nextTurnCode = $nextTurnCode ?? sprintf('TN%04d', $nextTurnNo);
$today = $today ?? date('Y-m-d');
$openCreate = !empty($openCreate);
$old = $old ?? [];
$oldRegType = strtolower(trim((string) ($old['owner_reg_type'] ?? '')));
if (!in_array($oldRegType, ['existing', 'new'], true)) {
    $oldRegType = '';
}
$dbError = $dbError ?? null;

// Lookup map keyed by vehicle_id for the View (Eye) details modal
$regMap = [];
foreach ($registrations as $r) {
    $regMap[(string) ((int) ($r['id'] ?? 0))] = $r;
}
$regJson = json_encode(
    $regMap,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
);
if ($regJson === false) {
    $regJson = '{}';
}

$icons = [
    'bell'   => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>',
    'help'   => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 1-1 1.7M12 17h.01"/>',
    'plus'   => '<path d="M12 5v14M5 12h14"/>',
    'car'    => '<path d="M5 13l2-5h10l2 5M4 13h16v5h-2v-1H6v1H4z"/><circle cx="7.5" cy="15.5" r="1"/><circle cx="16.5" cy="15.5" r="1"/>',
    'owner'  => '<path d="M3 21h18M5 21V8l7-5 7 5v13M9 12h6M9 16h6"/>',
    'driver' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    'tick'   => '<path d="M5 12l5 5 9-10"/>',
    'alert'  => '<circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/>',
    'hash'   => '<path d="M5 9h14M5 15h14M10 4L8 20M16 4l-2 16"/>',
    'eye'    => '<path d="M2 12s3.8-7 10-7 10 7 10 7-3.8 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>',
    'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
];
$icon = static function (string $name) use ($icons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($icons[$name] ?? '')
        . '</svg>';
};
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
<body<?= $openCreate ? ' class="modal-open"' : '' ?>>
<div class="shell">

    <?php require __DIR__ . '/partials/sidebar.php'; ?>

    <div class="main">
        <header class="topbar no-search">
            <button class="menu-btn" id="menuBtn" aria-label="Toggle menu">☰</button>
            <div class="title-block">
                <h1>Vehicle Registration</h1>
                <small>Dashboard / Vehicle Registration</small>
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
                $fType = (string) ($flash['type'] ?? 'info');
                $fCls = $fType === 'error' ? 'is-error' : ($fType === 'success' ? 'is-success' : 'is-info');
                ?>
                <div class="flash-bar <?= $fCls ?>" role="status"><?= $e($flash['message']) ?></div>
            <?php endif; ?>

            <?php if ($dbError !== null): ?>
                <div class="flash-bar is-error" role="alert"><?= $e($dbError) ?></div>
            <?php endif; ?>

            <!-- Header + Primary Registration Pop-up Trigger -->
            <div class="page-head">
                <div>
                    <h2>Vehicle Registration Directory</h2>
                    <p>Review registered owners, vehicles, active-to-expiration dates, and fleet status, or launch the 3-step registration wizard.</p>
                </div>
                <button type="button" class="btn-confirm-yellow" id="btnOpenWizardModal">
                    <?= $icon('plus') ?>Register New Vehicle
                </button>
            </div>

            <!-- KPI Stat Cards -->
            <section class="stats">
                <article class="card stat">
                    <div>
                        <small>Total Registered</small>
                        <strong><?= $e($regStats['total']) ?></strong>
                        <span class="sub blue">Registered vehicles</span>
                    </div>
                    <span class="tile tone-blue"><?= $icon('car') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Active Vehicles</small>
                        <strong><?= $e($regStats['active']) ?></strong>
                        <span class="sub green">Ready for service</span>
                    </div>
                    <span class="tile tone-green"><?= $icon('tick') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Inactive / Suspended</small>
                        <strong><?= $e($regStats['inactive'] + $regStats['suspended']) ?></strong>
                        <span class="sub muted"><?= $e($regStats['inactive']) ?> inactive · <?= $e($regStats['suspended']) ?> suspended</span>
                    </div>
                    <span class="tile tone-orange"><?= $icon('alert') ?></span>
                </article>
                <article class="card stat highlight">
                    <div>
                        <small>Next New Owner Turn</small>
                        <strong class="mono"><?= $e($nextTurnCode) ?></strong>
                        <span class="sub muted">TN series (after old turns)</span>
                    </div>
                    <span class="tile tone-yellow"><?= $icon('hash') ?></span>
                </article>
            </section>

            <!-- Registered Fleet Table -->
            <section class="card table-card">
                <div class="table-head">
                    <div>
                        <h3>Registered Owners, Drivers &amp; Vehicles</h3>
                        <p>Click the eye icon on any row to view full Owner, Driver, and Vehicle details in structured tables.</p>
                    </div>
                    <div class="filters">
                        <label class="filter-search">
                            <?= $icon('search') ?>
                            <input type="search" id="regSearch" placeholder="Search owner, driver, plate, NIC, turn...">
                        </label>
                        <select id="regStatusFilter" aria-label="Status filter">
                            <option value="">All Statuses</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="suspended">Suspended</option>
                        </select>
                    </div>
                </div>

                <div class="table-wrap">
                    <table id="regTable">
                        <thead>
                            <tr>
                                <th>Turn No</th>
                                <th>Owner</th>
                                <th>Driver</th>
                                <th>Vehicle</th>
                                <th>Active Date → Expiration Date</th>
                                <th>Status</th>
                                <th class="r">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($registrations as $r): ?>
                            <?php
                            $owner = is_array($r['owner'] ?? null) ? $r['owner'] : [];
                            $driver = is_array($r['driver'] ?? null) ? $r['driver'] : [];
                            $statusKey = (string) ($r['status_key'] ?? 'active');
                            $isSuspended = !empty($r['is_suspended']);
                            $isActive = !empty($r['is_active']);
                            $isExpired = !empty($r['is_expired']);
                            $chipCls = $isSuspended ? 'susp' : ($isActive ? 'done' : 'off');
                            $searchBlob = strtolower(implode(' ', [
                                (string) ($owner['name'] ?? ''),
                                (string) ($owner['nic'] ?? ''),
                                (string) ($owner['contact'] ?? ''),
                                (string) ($driver['name'] ?? ''),
                                (string) ($driver['nic'] ?? ''),
                                (string) ($driver['contact'] ?? ''),
                                (string) ($r['plate'] ?? ''),
                                (string) ($r['turn_code'] ?? ''),
                                (string) ($r['turn_name'] ?? ''),
                                (string) ($r['type_label'] ?? ''),
                            ]));
                            ?>
                            <tr data-status="<?= $e($statusKey) ?>" data-search="<?= $e($searchBlob) ?>">
                                <td>
                                    <?php $hasTurn = ((int) ($r['turn_id'] ?? 0) > 0) && trim((string) ($r['turn_code'] ?? '')) !== '' && trim((string) ($r['turn_code'] ?? '')) !== '—'; ?>
                                    <?php if ($hasTurn): ?>
                                        <span class="pill-tag mono"><?= $e($r['turn_code'] ?? '—') ?></span>
                                        <?php if (strcasecmp(trim((string) ($r['turn_name'] ?? '')), trim((string) ($r['turn_code'] ?? ''))) !== 0 && trim((string) ($r['turn_name'] ?? '')) !== ''): ?>
                                            <div class="muted" style="font-size:11px;margin-top:2px"><?= $e($r['turn_name']) ?></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <strong class="mono muted">—</strong>
                                        <div class="muted" style="font-size:10.5px">Unassigned</div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= $e($owner['name'] ?? '—') ?></strong>
                                </td>
                                <td>
                                    <strong><?= $e($driver['name'] ?? '—') ?></strong>
                                </td>
                                <td>
                                    <strong class="mono"><?= $e($r['plate'] ?? '—') ?></strong>
                                    <div class="muted" style="font-size:11px;margin-top:2px">
                                        <?= $e($r['type_label'] ?? '—') ?> · <?= $e($r['actype'] ?? 'AC') ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="date-range-cell">
                                        <span class="mono"><?= $e($r['active_date'] ?? 'Not Set') ?></span>
                                        <span class="date-arrow" aria-hidden="true">→</span>
                                        <span class="mono<?= $isExpired ? ' exp-date-bad' : '' ?>"><?= $e($r['expiry_date'] ?? 'Not Set') ?></span>
                                        <?php if ($isExpired): ?>
                                            <span class="exp-warn">Expired</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="muted" style="font-size:10.5px;margin-top:2px">
                                        Reg: <?= $e($r['registration_date'] ?? '—') ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="chip <?= $chipCls ?>"><?= $e($r['status_label'] ?? 'Active') ?></span>
                                    <?php if ($isSuspended && ($r['remark'] ?? '') !== ''): ?>
                                        <div class="muted" style="font-size:10.5px;margin-top:3px;max-width:190px;white-space:normal">
                                            Reason: <?= $e($r['remark']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="r">
                                    <div class="row-actions">
                                        <button type="button"
                                                class="act-btn act-view"
                                                data-view-reg="<?= (int) ($r['id'] ?? 0) ?>"
                                                title="View full Owner, Driver &amp; Vehicle details"
                                                aria-label="View full details for <?= $e($r['plate'] ?? '') ?>">
                                            <?= $icon('eye') ?><span>View</span>
                                        </button>

                                        <button type="button"
                                                class="act-btn act-edit"
                                                data-edit-reg="<?= (int) ($r['id'] ?? 0) ?>"
                                                title="Edit Owner, Driver &amp; Vehicle details"
                                                aria-label="Edit registration <?= $e($r['plate'] ?? '') ?>">
                                            Edit
                                        </button>

                                        <?php if (!$isSuspended): ?>
                                            <form class="inline-form" method="post" action="<?= $e($url('/operator/vehicle-reg/toggle')) ?>"
                                                  data-confirm="<?= $isActive ? 'Deactivate vehicle ' . $e($r['plate'] ?? '') . '?' : 'Activate vehicle ' . $e($r['plate'] ?? '') . '?' ?>">
                                                <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                                                <input type="hidden" name="vehicle_id" value="<?= (int) ($r['id'] ?? 0) ?>">
                                                <input type="hidden" name="target_active" value="<?= $isActive ? '0' : '1' ?>">
                                                <input type="hidden" name="return_to" value="/operator/vehicle-reg">
                                                <button type="submit" class="act-btn <?= $isActive ? 'act-deact' : 'act-act' ?>">
                                                    <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                                </button>
                                            </form>

                                            <button type="button"
                                                    class="act-btn act-susp"
                                                    data-open-suspend
                                                    data-action="<?= $e($url('/operator/vehicle-reg/suspend')) ?>"
                                                    data-entity="Vehicle"
                                                    data-id="<?= (int) ($r['id'] ?? 0) ?>"
                                                    data-label="<?= $e($r['plate'] ?? '') ?>"
                                                    data-return-to="/operator/vehicle-reg">
                                                Suspend
                                            </button>
                                        <?php else: ?>
                                            <form class="inline-form" method="post" action="<?= $e($url('/operator/vehicle-reg/suspend')) ?>"
                                                  data-confirm="Remove suspension on vehicle <?= $e($r['plate'] ?? '') ?>?">
                                                <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                                                <input type="hidden" name="vehicle_id" value="<?= (int) ($r['id'] ?? 0) ?>">
                                                <input type="hidden" name="target_suspended" value="0">
                                                <input type="hidden" name="return_to" value="/operator/vehicle-reg">
                                                <button type="submit" class="act-btn act-unsusp">Unsuspend</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p class="empty-msg" id="regEmpty"<?= $registrations !== [] ? ' hidden' : '' ?>>
                        <?= $registrations === []
                            ? 'No vehicles registered yet. Click "Register New Vehicle" to complete your first 3-step registration.'
                            : 'No matching vehicle registrations found.' ?>
                    </p>
                </div>

                <div class="table-foot">
                    <span id="regCount">Showing <?= count($registrations) ?> of <?= count($registrations) ?></span>
                    <div class="pager" id="regPager"></div>
                </div>
            </section>
        </main>
    </div>
</div>

<!-- Embedded registration payload for the View (Eye) Details Modal -->
<script type="application/json" id="registrationsData"><?= $regJson ?></script>

<!-- ==================== POP-UP MODAL 1: 3-STEP REGISTRATION WIZARD ==================== -->
<div class="modal-backdrop" id="wizardModal" role="dialog" aria-modal="true" aria-labelledby="wizardModalTitle"<?= $openCreate ? '' : ' hidden' ?>>
    <div class="modal modal-lg">
        <header class="modal-head">
            <div>
                <h2 id="wizardModalTitle">Register New Vehicle</h2>
                <p>3-step registration: <strong>1. Owner → 2. Driver → 3. Vehicle &amp; Turn</strong></p>
            </div>
            <button type="button" class="modal-close" id="btnCloseWizardModal" aria-label="Close registration popup">&times;</button>
        </header>

        <form id="stepRegForm" method="post" action="<?= $e($url('/operator/vehicle-reg')) ?>" data-next-new-turn="<?= $e($nextTurnCode) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

            <div class="modal-body" id="wizardModalBody">
                <?php if ($openCreate && is_array($flash) && ($flash['type'] ?? '') === 'error' && !empty($flash['message'])): ?>
                    <div class="flash-bar is-error" role="alert" style="margin:0"><?= $e($flash['message']) ?></div>
                <?php endif; ?>

                <!-- Visual 3-Step Indicator -->
                <div class="wizard-steps" id="wizardSteps" aria-label="Registration steps">
                    <div class="wizard-step active" data-step-indicator="1">
                        <span class="ws-num">01</span>
                        <div><strong>Owner &amp; Turn Type</strong><small>Existing old or new owner</small></div>
                    </div>
                    <div class="wizard-step" data-step-indicator="2">
                        <span class="ws-num">02</span>
                        <div><strong>Driver Details</strong><small>Link driver to owner</small></div>
                    </div>
                    <div class="wizard-step" data-step-indicator="3">
                        <span class="ws-num">03</span>
                        <div><strong>Vehicle &amp; Turn</strong><small>Confirm turn &amp; vehicle</small></div>
                    </div>
                </div>

                <div class="mp-alert is-error" id="wizardError" hidden role="alert" style="margin-top:0"></div>

                <!-- ==================== STEP 1: OWNER TYPE & DETAILS ==================== -->
                <div data-step-pane="1" style="display:flex;flex-direction:column;gap:14px">
                    <!-- First identify Existing Owner (Old System) vs New Owner -->
                    <section class="form-card" id="ownerRegTypeBox">
                        <header>
                            <span class="step">01</span>
                            <div class="grow">
                                <h3>Owner Type &amp; Turn Number</h3>
                                <p>First select whether this owner is re-entering from the old taxi system or registering as a new owner.</p>
                            </div>
                            <span class="req-note"><span class="req">*</span> Required</span>
                        </header>

                        <div class="type-grid" id="ownerRegTypeGrid" role="radiogroup" aria-label="Owner registration type">
                            <label class="type-card<?= $oldRegType === 'existing' ? ' on' : '' ?>" data-reg-type-card="existing">
                                <input type="radio" name="owner_reg_type" value="existing" id="srOwnerTypeExisting"<?= $oldRegType === 'existing' ? ' checked' : '' ?>>
                                <span class="tile"><?= $icon('owner') ?></span>
                                <div>
                                    <strong>Existing Owner (Old System)</strong>
                                    <small>Enter their old turn number (any format)</small>
                                </div>
                                <span class="tick"><?= $icon('tick') ?></span>
                            </label>

                            <label class="type-card<?= $oldRegType === 'new' ? ' on' : '' ?>" data-reg-type-card="new">
                                <input type="radio" name="owner_reg_type" value="new" id="srOwnerTypeNew"<?= $oldRegType === 'new' ? ' checked' : '' ?>>
                                <span class="tile"><?= $icon('plus') ?></span>
                                <div>
                                    <strong>New Owner</strong>
                                    <small>Auto-assign next new turn (<?= $e($nextTurnCode) ?>)</small>
                                </div>
                                <span class="tick"><?= $icon('tick') ?></span>
                            </label>
                        </div>

                        <div class="auto-turn-box" id="existingTurnWrap" style="margin-top:12px;margin-bottom:0"<?= $oldRegType === 'existing' ? '' : ' hidden' ?>>
                            <div class="auto-turn-head">
                                <strong>Old System Turn Number</strong>
                                <span class="pill-tag">Old System (Any Format)</span>
                            </div>
                            <label class="field mono-in">
                                <span class="lbl">Old Turn No <span class="req">*</span></span>
                                <input type="text" name="turn_no" id="srTurnNo" maxlength="20" autocomplete="off"
                                       placeholder="Enter old turn number (e.g. 12, T0012, A-05, OLD/104)"
                                       value="<?= $e((string) ($old['turn_no'] ?? '')) ?>"<?= $oldRegType === 'existing' ? '' : ' disabled' ?>>
                                <small class="muted">Saved exactly as entered (1–20 characters). All old-system turns run in natural order before new <code>TN</code> turns.</small>
                            </label>
                        </div>

                        <div class="auto-turn-box" id="newTurnPreviewWrap" style="margin-top:12px;margin-bottom:0"<?= $oldRegType === 'new' ? '' : ' hidden' ?>>
                            <div class="auto-turn-head" style="margin-bottom:4px">
                                <strong>Auto-Assigned New Turn Number</strong>
                                <span class="pill-tag mono" id="newTurnPreviewBadge"><?= $e($nextTurnCode) ?></span>
                            </div>
                            <small class="muted">Assigned automatically from the <code>TN</code> series on save (never collides with old-system turns) and runs after old turns finish.</small>
                        </div>
                    </section>

                    <!-- Owner Details Form -->
                    <section class="form-card" id="newOwnerBox">
                        <header>
                            <span class="step">01</span>
                            <div class="grow"><h3>Owner Information</h3><p>Each owner has one vehicle and one driver. Portal login is created automatically using the Owner's NIC as initial username &amp; password.</p></div>
                            <span class="req-note"><span class="req">*</span> Required</span>
                        </header>
                        <div class="grid2">
                            <label class="field span2">
                                <span class="lbl">Owner Full Name <span class="req">*</span></span>
                                <input type="text" name="owner_name" id="srOwnerName" maxlength="150" placeholder="e.g. Sunil Jayawardena" value="<?= $e((string) ($old['owner_name'] ?? '')) ?>">
                            </label>
                            <label class="field mono-in">
                                <span class="lbl">Owner NIC Number <span class="req">*</span></span>
                                <input type="text" name="owner_nic" id="srOwnerNic" maxlength="20" placeholder="197512304512 or 782345671V" value="<?= $e((string) ($old['owner_nic'] ?? '')) ?>">
                            </label>
                            <label class="field">
                                <span class="lbl">Owner Status</span>
                                <select name="owner_status" id="srOwnerStatus">
                                    <option value="active"<?= (string) ($old['owner_status'] ?? 'active') === 'active' ? ' selected' : '' ?>>Active</option>
                                    <option value="inactive"<?= (string) ($old['owner_status'] ?? 'active') === 'inactive' ? ' selected' : '' ?>>Inactive</option>
                                </select>
                            </label>
                            <label class="field">
                                <span class="lbl">Primary Contact <span class="req">*</span></span>
                                <div class="phone"><b>+94</b><input type="tel" name="owner_contact" id="srOwnerContact" maxlength="20" placeholder="77 111 2201" value="<?= $e((string) ($old['owner_contact'] ?? '')) ?>"></div>
                            </label>
                            <label class="field">
                                <span class="lbl">Secondary Contact <span class="opt">(Optional)</span></span>
                                <div class="phone"><b>+94</b><input type="tel" name="owner_contact2" id="srOwnerContact2" maxlength="20" placeholder="11 225 4001" value="<?= $e((string) ($old['owner_contact2'] ?? '')) ?>"></div>
                            </label>
                            <label class="field span2">
                                <span class="lbl">Owner Address <span class="req">*</span></span>
                                <input type="text" name="owner_address" id="srOwnerAddress" maxlength="255" placeholder="e.g. No. 12, Airport Road, Katunayake" value="<?= $e((string) ($old['owner_address'] ?? '')) ?>">
                            </label>
                        </div>
                    </section>
                </div>

                <!-- ==================== STEP 2: DRIVER ==================== -->
                <div data-step-pane="2" hidden style="display:none;flex-direction:column;gap:14px">
                    <div class="wizard-summary">
                        <div><small>Step 1 · Owner</small><strong id="sumOwnerStep2">—</strong></div>
                    </div>

                    <!-- New Driver Form -->
                    <section class="form-card" id="newDriverBox">
                        <header>
                            <span class="step">02</span>
                            <div class="grow"><h3>New Driver Information</h3><p>Linked to Step 1 Owner. Same NIC as Owner is allowed for owner-drivers.</p></div>
                            <button type="button" class="btn-line" id="btnCopyOwnerToDriver" style="height:32px;font-size:11.5px">Same as Owner</button>
                        </header>
                        <div class="grid2">
                            <label class="field span2">
                                <span class="lbl">Driver Full Name <span class="req">*</span></span>
                                <input type="text" name="driver_name" id="srDriverName" maxlength="150" placeholder="e.g. Kamal Perera" value="<?= $e((string) ($old['driver_name'] ?? '')) ?>">
                            </label>
                            <label class="field mono-in">
                                <span class="lbl">Driver NIC Number <span class="req">*</span></span>
                                <input type="text" name="driver_nic" id="srDriverNic" maxlength="20" placeholder="199421801452 or 881234567V" value="<?= $e((string) ($old['driver_nic'] ?? '')) ?>">
                            </label>
                            <label class="field">
                                <span class="lbl">Driver Status</span>
                                <select name="driver_status" id="srDriverStatus">
                                    <option value="active"<?= (string) ($old['driver_status'] ?? 'active') === 'active' ? ' selected' : '' ?>>Active</option>
                                    <option value="inactive"<?= (string) ($old['driver_status'] ?? 'active') === 'inactive' ? ' selected' : '' ?>>Inactive</option>
                                </select>
                            </label>
                            <label class="field">
                                <span class="lbl">Primary Contact <span class="req">*</span></span>
                                <div class="phone"><b>+94</b><input type="tel" name="driver_contact" id="srDriverContact" maxlength="20" placeholder="77 412 8890" value="<?= $e((string) ($old['driver_contact'] ?? '')) ?>"></div>
                            </label>
                            <label class="field">
                                <span class="lbl">Secondary Contact <span class="opt">(Optional)</span></span>
                                <div class="phone"><b>+94</b><input type="tel" name="driver_contact2" id="srDriverContact2" maxlength="20" placeholder="71 412 8890" value="<?= $e((string) ($old['driver_contact2'] ?? '')) ?>"></div>
                            </label>
                            <label class="field span2">
                                <span class="lbl">Driver Address <span class="req">*</span></span>
                                <input type="text" name="driver_address" id="srDriverAddress" maxlength="255" placeholder="e.g. No. 21, Station Road, Katunayake" value="<?= $e((string) ($old['driver_address'] ?? '')) ?>">
                            </label>
                        </div>
                    </section>
                </div>

                <!-- ==================== STEP 3: VEHICLE & AUTO TURN ==================== -->
                <div data-step-pane="3" hidden style="display:none;flex-direction:column;gap:14px">
                    <div class="wizard-summary">
                        <div><small>Step 1 · Owner</small><strong id="sumOwnerStep3">—</strong></div>
                        <div><small>Step 2 · Driver</small><strong id="sumDriverStep3">—</strong></div>
                    </div>

                    <section class="form-card">
                        <header>
                            <span class="step">03</span>
                            <div class="grow"><h3>Vehicle Details &amp; Turn Assignment</h3><p>Review the turn number selected in Step 1, enter the Turn Name, and complete the vehicle details.</p></div>
                            <span class="req-note"><span class="req">*</span> Required</span>
                        </header>

                        <!-- Turn Assignment Summary (mirrors Step 1 selection) + Turn Name -->
                        <div class="auto-turn-box">
                            <div class="auto-turn-head">
                                <strong>Turn Assignment</strong>
                                <span class="pill-tag" id="step3TurnBadge">Select in Step 1</span>
                            </div>
                            <div class="grid2">
                                <label class="field mono-in">
                                    <span class="lbl">Assigned Turn No</span>
                                    <input type="text" id="srTurnNoPreview" class="turn-code-display" value="—" readonly aria-readonly="true">
                                    <small class="muted" id="step3TurnHint">Go back to Step 1 to change between Existing Owner and New Owner.</small>
                                </label>
                                <label class="field">
                                    <span class="lbl">Turn Name <span class="req">*</span></span>
                                    <input type="text" name="turn_name" id="srTurnName" maxlength="150" placeholder="Enter turn name (e.g. Colombo Express)" value="<?= $e((string) ($old['turn_name'] ?? '')) ?>" required>
                                </label>
                            </div>
                        </div>

                        <div class="grid2">
                            <label class="field mono-in">
                                <span class="lbl">Registration Number <span class="req">*</span></span>
                                <input type="text" name="registration_no" id="srPlate" maxlength="50" placeholder="e.g. WP CAB-1234" value="<?= $e((string) ($old['registration_no'] ?? '')) ?>" required>
                            </label>
                            <label class="field mono-in">
                                <span class="lbl">RFID Tag UID <span class="opt">(Optional)</span></span>
                                <input type="text" name="rfid_uid" id="srRfidUid" maxlength="64" placeholder="Tap RFID card or enter tag UID" value="<?= $e((string) ($old['rfid_uid'] ?? '')) ?>">
                            </label>
                            <label class="field">
                                <span class="lbl">Vehicle Category <span class="req">*</span></span>
                                <select name="vehicle_type_id" id="srVehicleTypeId" required>
                                    <option value="">Select vehicle category...</option>
                                    <?php foreach ($vehicleTypeOptions as $vto): ?>
                                        <option value="<?= $e($vto['id']) ?>"<?= (string) ($old['vehicle_type_id'] ?? '') === (string) $vto['id'] ? ' selected' : '' ?>>
                                            <?= $e($vto['label']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="field">
                                <span class="lbl">AC Type <span class="req">*</span></span>
                                <select name="actype" id="srAcType" required>
                                    <option value="AC"<?= (string) ($old['actype'] ?? 'AC') === 'AC' ? ' selected' : '' ?>>AC</option>
                                    <option value="NON-AC"<?= (string) ($old['actype'] ?? 'AC') === 'NON-AC' ? ' selected' : '' ?>>NON-AC</option>
                                </select>
                            </label>
                            <label class="field">
                                <span class="lbl">Area <span class="req">*</span></span>
                                <select name="area" id="srArea" required>
                                    <option value="">Select area (R / D)</option>
                                    <option value="R"<?= (string) ($old['area'] ?? '') === 'R' ? ' selected' : '' ?>>R</option>
                                    <option value="D"<?= (string) ($old['area'] ?? '') === 'D' ? ' selected' : '' ?>>D</option>
                                </select>
                            </label>
                            <label class="field">
                                <span class="lbl">Registration Date <span class="req">*</span></span>
                                <input type="date" name="registration_date" id="srRegDate" value="<?= $e((string) ($old['registration_date'] ?? $today)) ?>" required>
                            </label>
                            <label class="field">
                                <span class="lbl">Active State <span class="req">*</span></span>
                                <select name="is_active" id="srActive" required>
                                    <option value="1"<?= (string) ($old['is_active'] ?? '1') === '1' ? ' selected' : '' ?>>Yes</option>
                                    <option value="0"<?= (string) ($old['is_active'] ?? '1') === '0' ? ' selected' : '' ?>>No</option>
                                </select>
                            </label>
                            <label class="field span2">
                                <span class="lbl">Remark <span class="opt">(Optional)</span></span>
                                <input type="text" name="remark" id="srRemark" placeholder="e.g. Toyota Axio · Pearl White" value="<?= $e((string) ($old['remark'] ?? '')) ?>">
                            </label>
                        </div>
                    </section>
                </div>
            </div>

            <footer class="modal-foot">
                <button type="button" class="btn-line pill" id="btnCancelWizard">Cancel</button>
                <button type="button" class="btn-line pill" id="btnBackToStep1" hidden>← Previous: Owner</button>
                <button type="button" class="btn-line pill" id="btnBackToStep2" hidden>← Previous: Driver</button>
                <button type="button" class="btn-primary push" id="btnNextToStep2">Next: Driver Details →</button>
                <button type="button" class="btn-primary push" id="btnNextToStep3" hidden>Next: Vehicle &amp; Turn →</button>
                <button type="submit" class="btn-confirm-yellow push" id="btnSubmitWizard" hidden>Complete Registration →</button>
            </footer>
        </form>
    </div>
</div>

<!-- ==================== POP-UP MODAL 2: VIEW FULL DETAILS (EYE ICON) ==================== -->
<div class="modal-backdrop" id="viewDetailModal" role="dialog" aria-modal="true" aria-labelledby="vdTitle" hidden>
    <div class="modal modal-lg">
        <header class="modal-head">
            <div>
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    <h2 id="vdTitle" class="mono">—</h2>
                    <span class="pill-tag mono" id="vdTurnChip">—</span>
                    <span class="chip done" id="vdStatusChip">—</span>
                </div>
                <p id="vdSub">Complete Owner, Driver, and Vehicle Registration Details</p>
            </div>
            <button type="button" class="modal-close" data-close-detail-modal aria-label="Close details popup">&times;</button>
        </header>

        <div class="modal-body">
            <!-- Table 1: Owner Details -->
            <section class="detail-sec">
                <div class="detail-sec-head">
                    <span class="step">01</span>
                    <h4>Owner Details</h4>
                    <span class="chip done" id="vdOwnerStatus">—</span>
                </div>
                <div class="detail-tbl-wrap">
                    <table class="detail-tbl">
                        <tbody>
                            <tr>
                                <th>Owner ID</th>
                                <td class="mono" id="vdOwnerId">—</td>
                                <th>Full Name</th>
                                <td id="vdOwnerName">—</td>
                            </tr>
                            <tr>
                                <th>NIC Number</th>
                                <td class="mono" id="vdOwnerNic">—</td>
                                <th>Status</th>
                                <td id="vdOwnerStatusTxt">—</td>
                            </tr>
                            <tr>
                                <th>Primary Contact</th>
                                <td class="mono" id="vdOwnerContact">—</td>
                                <th>Secondary Contact</th>
                                <td class="mono" id="vdOwnerContact2">—</td>
                            </tr>
                            <tr>
                                <th>Address</th>
                                <td colspan="3" id="vdOwnerAddress">—</td>
                            </tr>
                            <tr>
                                <th>Remark</th>
                                <td colspan="3" id="vdOwnerRemark">—</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Table 2: Driver Details -->
            <section class="detail-sec">
                <div class="detail-sec-head">
                    <span class="step">02</span>
                    <h4>Driver Details</h4>
                    <span class="chip done" id="vdDriverStatus">—</span>
                </div>
                <div class="detail-tbl-wrap">
                    <table class="detail-tbl">
                        <tbody>
                            <tr>
                                <th>Driver ID</th>
                                <td class="mono" id="vdDriverId">—</td>
                                <th>Full Name</th>
                                <td id="vdDriverName">—</td>
                            </tr>
                            <tr>
                                <th>NIC Number</th>
                                <td class="mono" id="vdDriverNic">—</td>
                                <th>Status</th>
                                <td id="vdDriverStatusTxt">—</td>
                            </tr>
                            <tr>
                                <th>Primary Contact</th>
                                <td class="mono" id="vdDriverContact">—</td>
                                <th>Secondary Contact</th>
                                <td class="mono" id="vdDriverContact2">—</td>
                            </tr>
                            <tr>
                                <th>Address</th>
                                <td colspan="3" id="vdDriverAddress">—</td>
                            </tr>
                            <tr>
                                <th>Remark</th>
                                <td colspan="3" id="vdDriverRemark">—</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Table 3: Vehicle & Turn Details -->
            <section class="detail-sec">
                <div class="detail-sec-head">
                    <span class="step">03</span>
                    <h4>Vehicle &amp; Turn Details</h4>
                    <span class="chip done" id="vdVehStatus">—</span>
                </div>
                <div class="detail-tbl-wrap">
                    <table class="detail-tbl">
                        <tbody>
                            <tr>
                                <th>Vehicle ID</th>
                                <td class="mono" id="vdVehId">—</td>
                                <th>Registration No</th>
                                <td class="mono" id="vdVehPlate">—</td>
                            </tr>
                            <tr>
                                <th>Vehicle Category</th>
                                <td class="mono" id="vdVehCapacity">—</td>
                                <th>Vehicle Type</th>
                                <td id="vdVehType">—</td>
                            </tr>
                            <tr>
                                <th>A/C Type</th>
                                <td id="vdVehAcType">—</td>
                                <th>Area</th>
                                <td id="vdVehArea">—</td>
                            </tr>
                            <tr>
                                <th>Turn Number</th>
                                <td class="mono" id="vdVehTurnCode">—</td>
                                <th>Turn Name</th>
                                <td id="vdVehTurnName">—</td>
                            </tr>
                            <tr>
                                <th>Registration Date</th>
                                <td class="mono" id="vdVehRegDate">—</td>
                                <th>Status</th>
                                <td id="vdVehStatusTxt">—</td>
                            </tr>
                            <tr>
                                <th>Active Date</th>
                                <td class="mono" id="vdVehActiveDate">—</td>
                                <th>Expiration Date</th>
                                <td class="mono" id="vdVehExpiryDate">—</td>
                            </tr>
                            <tr>
                                <th>RFID Tag UID</th>
                                <td class="mono" id="vdVehRfid">—</td>
                                <th>Vehicle Remark</th>
                                <td id="vdVehRemark">—</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <footer class="modal-foot">
            <button type="button" class="btn-line pill" data-close-detail-modal>Close</button>
            <button type="button" class="btn-primary push" id="btnViewToEdit">Edit Details</button>
        </footer>
    </div>
</div>

<!-- ==================== POP-UP MODAL: EDIT REGISTRATION ==================== -->
<div class="modal-backdrop" id="editRegModal" role="dialog" aria-modal="true" aria-labelledby="editRegTitle" hidden>
    <div class="modal modal-lg">
        <header class="modal-head">
            <div>
                <h2 id="editRegTitle">Edit Registration</h2>
                <p id="editRegSub">Update Owner, Driver, Vehicle &amp; Turn details.</p>
            </div>
            <button type="button" class="modal-close" data-close-modal aria-label="Close edit popup">&times;</button>
        </header>

        <form id="editRegForm" method="post" action="<?= $e($url('/operator/vehicle-reg/update')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="vehicle_id" id="erVehicleId" value="">

            <div class="modal-body" id="editRegBody">
                <div class="mp-alert is-error" id="editRegError" hidden role="alert" style="margin-top:0"></div>

                <section class="form-card">
                    <header>
                        <span class="step">01</span>
                        <div class="grow"><h3>Owner Details</h3></div>
                        <span class="req-note"><span class="req">*</span> Required</span>
                    </header>
                    <div class="grid2">
                        <label class="field span2"><span class="lbl">Owner Full Name <span class="req">*</span></span>
                            <input type="text" name="owner_name" id="erOwnerName" maxlength="150"></label>
                        <label class="field mono-in"><span class="lbl">Owner NIC Number <span class="opt">(Leave blank to keep)</span></span>
                            <input type="text" name="owner_nic" id="erOwnerNic" maxlength="20" placeholder="Leave blank to keep current NIC"></label>
                        <label class="field"><span class="lbl">Owner Status</span>
                            <select name="owner_status" id="erOwnerStatus">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="suspended">Suspended</option>
                            </select></label>
                        <label class="field"><span class="lbl">Primary Contact <span class="req">*</span></span>
                            <div class="phone"><b>+94</b><input type="tel" name="owner_contact" id="erOwnerContact" maxlength="20"></div></label>
                        <label class="field"><span class="lbl">Secondary Contact <span class="opt">(Optional)</span></span>
                            <div class="phone"><b>+94</b><input type="tel" name="owner_contact2" id="erOwnerContact2" maxlength="20"></div></label>
                        <label class="field span2"><span class="lbl">Owner Address <span class="req">*</span></span>
                            <input type="text" name="owner_address" id="erOwnerAddress" maxlength="255"></label>
                        <label class="field span2"><span class="lbl">Owner Remark <span class="opt">(Required when suspended)</span></span>
                            <input type="text" name="owner_remark" id="erOwnerRemark" maxlength="500"></label>
                    </div>
                </section>

                <section class="form-card">
                    <header>
                        <span class="step">02</span>
                        <div class="grow"><h3>Driver Details</h3></div>
                    </header>
                    <div class="grid2">
                        <label class="field span2"><span class="lbl">Driver Full Name <span class="req">*</span></span>
                            <input type="text" name="driver_name" id="erDriverName" maxlength="150"></label>
                        <label class="field mono-in"><span class="lbl">Driver NIC Number <span class="opt">(Leave blank to keep)</span></span>
                            <input type="text" name="driver_nic" id="erDriverNic" maxlength="20" placeholder="Leave blank to keep current NIC"></label>
                        <label class="field"><span class="lbl">Driver Status</span>
                            <select name="driver_status" id="erDriverStatus">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="suspended">Suspended</option>
                            </select></label>
                        <label class="field"><span class="lbl">Primary Contact <span class="req">*</span></span>
                            <div class="phone"><b>+94</b><input type="tel" name="driver_contact" id="erDriverContact" maxlength="20"></div></label>
                        <label class="field"><span class="lbl">Secondary Contact <span class="opt">(Optional)</span></span>
                            <div class="phone"><b>+94</b><input type="tel" name="driver_contact2" id="erDriverContact2" maxlength="20"></div></label>
                        <label class="field span2"><span class="lbl">Driver Address <span class="req">*</span></span>
                            <input type="text" name="driver_address" id="erDriverAddress" maxlength="255"></label>
                        <label class="field span2"><span class="lbl">Driver Remark <span class="opt">(Required when suspended)</span></span>
                            <input type="text" name="driver_remark" id="erDriverRemark" maxlength="500"></label>
                    </div>
                </section>

                <section class="form-card">
                    <header>
                        <span class="step">03</span>
                        <div class="grow"><h3>Vehicle &amp; Turn Details</h3></div>
                    </header>
                    <div class="grid2">
                        <label class="field mono-in"><span class="lbl">Turn Number</span>
                            <input type="text" id="erTurnCode" class="turn-code-display" readonly></label>
                        <label class="field"><span class="lbl">Turn Name</span>
                            <input type="text" name="turn_name" id="erTurnName" maxlength="150"></label>
                        <label class="field mono-in"><span class="lbl">Registration Number <span class="req">*</span></span>
                            <input type="text" name="registration_no" id="erPlate" maxlength="50"></label>
                        <label class="field mono-in"><span class="lbl">RFID Tag UID <span class="opt">(Optional)</span></span>
                            <input type="text" name="rfid_uid" id="erRfid" maxlength="64"></label>
                        <label class="field"><span class="lbl">Vehicle Category <span class="req">*</span></span>
                            <select name="vehicle_type_id" id="erTypeId">
                                <option value="">Select vehicle category...</option>
                                <?php foreach ($vehicleTypeOptions as $vto): ?>
                                    <option value="<?= $e($vto['id']) ?>"><?= $e($vto['label']) ?></option>
                                <?php endforeach; ?>
                            </select></label>
                        <label class="field"><span class="lbl">AC Type <span class="req">*</span></span>
                            <select name="actype" id="erAcType">
                                <option value="AC">AC</option>
                                <option value="NON-AC">NON-AC</option>
                            </select></label>
                        <label class="field"><span class="lbl">Area <span class="req">*</span></span>
                            <select name="area" id="erArea">
                                <option value="">Select area (R / D)</option>
                                <option value="R">R</option>
                                <option value="D">D</option>
                            </select></label>
                        <label class="field"><span class="lbl">Vehicle Status</span>
                            <select name="vehicle_status" id="erVehicleStatus">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="suspended">Suspended</option>
                            </select></label>
                        <label class="field"><span class="lbl">Registration Date</span>
                            <input type="date" name="registration_date" id="erRegDate"></label>
                        <label class="field"><span class="lbl">Permit Expiry Date</span>
                            <input type="date" name="expiry_date" id="erExpDate"></label>
                        <label class="field span2"><span class="lbl">Vehicle Remark <span class="opt">(Required when suspended)</span></span>
                            <input type="text" name="remark" id="erRemark" maxlength="500"></label>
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

<!-- ==================== POP-UP MODAL 3: SUSPEND REASON ==================== -->
<?php require __DIR__ . '/partials/suspend_modal.php'; ?>

<script src="<?= $e($asset('assets/js/operator.js')) ?>" defer></script>
<script src="<?= $e($asset('assets/js/operator-step-registration.js')) ?>" defer></script>
</body>
</html>
