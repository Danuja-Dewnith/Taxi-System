<?php
/**
 * Operator: All Payments History & Manual Counter Payment Pop-up (/operator/manual-payment).
 * - Main view: Payment KPI stats + All Payments History table with Owner NIC, Vehicle No, Status & Method filters.
 * - Pop-up Modal 1: 3-step Manual Payment form (Date + Owner NIC Check -> Vehicle Details -> Receipt No & Amount).
 * - Pop-up Modal 2: Verify & Finalize Confirmation pop-up -> Finalize & Print Bill.
 *
 * @var string $title, $name, $initials, $role, $activeNav
 * @var int $unread
 * @var string $defaultDate
 * @var float|null $defaultAmount
 * @var array<int, array<string, mixed>> $allPayments
 * @var array{total: int, success: int, pending: int, failed: int, collected: float, online: int, manual_cash: int, manual_card: int, manual: int} $paymentStats
 * @var bool $openCreate
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var callable $e, $url, $asset
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$title = $title ?? 'Payments & Manual Counter';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA Operator';
$unread = (int) ($unread ?? 0);
$activeNav = $activeNav ?? 'manual_payment';
$defaultDate = $defaultDate ?? date('Y-m-d');
$defaultAmount = isset($defaultAmount) && is_numeric($defaultAmount) && (float) $defaultAmount > 0
    ? round((float) $defaultAmount, 2)
    : null;
$allPayments = $allPayments ?? [];
$paymentStats = $paymentStats ?? ['total' => 0, 'success' => 0, 'pending' => 0, 'failed' => 0, 'collected' => 0.0, 'online' => 0, 'manual_cash' => 0, 'manual_card' => 0, 'manual' => 0];
$openCreate = !empty($openCreate);

$icons = [
    'bell'   => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>',
    'help'   => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 1-1 1.7M12 17h.01"/>',
    'plus'   => '<path d="M12 5v14M5 12h14"/>',
    'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
    'check'  => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'card'   => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
    'cash'   => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
    'ccard'  => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
    'bill'   => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'print'  => '<path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="7"/>',
];
$icon = static function (string $name) use ($icons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($icons[$name] ?? '')
        . '</svg>';
};

$statusBadge = static function (string $status): array {
    $s = strtolower(trim($status));
    if ($s === 'success') {
        return ['done', 'Successful'];
    }
    if ($s === 'pending') {
        return ['pend', 'Pending'];
    }
    if ($s === 'cancelled') {
        return ['off', 'Cancelled'];
    }
    if ($s === 'chargedback') {
        return ['susp', 'Charged Back'];
    }
    return ['off', 'Failed'];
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
<body>
<div class="shell">

    <?php require __DIR__ . '/partials/sidebar.php'; ?>

    <div class="main">
        <header class="topbar no-search">
            <button class="menu-btn" id="menuBtn" aria-label="Toggle menu">☰</button>
            <div class="title-block">
                <h1><?= $e($title) ?></h1>
                <small>Dashboard / Payments &amp; Manual Counter</small>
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

            <!-- Header + Primary CTA (opens Manual Payment Form Pop-up) -->
            <div class="page-head">
                <div>
                    <h2>Payments History &amp; Manual Counter</h2>
                    <p>Filter all licence payments by Owner NIC, Vehicle No, or Payment Status, or record a new manual counter payment.</p>
                </div>
                <button type="button" class="btn-confirm-yellow" id="btnOpenManualPayModal">
                    <?= $icon('plus') ?><span>Record Manual Payment</span>
                </button>
            </div>

            <!-- Payment KPI Stats -->
            <section class="stats">
                <article class="card stat">
                    <div>
                        <small>Total Payments</small>
                        <strong><?= (int) $paymentStats['total'] ?></strong>
                        <span class="sub blue"><?= (int) $paymentStats['online'] ?> online · <?= (int) $paymentStats['manual_cash'] ?> cash · <?= (int) $paymentStats['manual_card'] ?> card<?= $paymentStats['manual'] > 0 ? ' · ' . (int) $paymentStats['manual'] . ' manual' : '' ?></span>
                    </div>
                    <span class="tile tone-blue"><?= $icon('bill') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Successful</small>
                        <strong><?= (int) $paymentStats['success'] ?></strong>
                        <span class="sub green">Verified &amp; paid</span>
                    </div>
                    <span class="tile tone-green"><?= $icon('check') ?></span>
                </article>
                <article class="card stat">
                    <div>
                        <small>Pending / Failed</small>
                        <strong><?= (int) ($paymentStats['pending'] + $paymentStats['failed']) ?></strong>
                        <span class="sub muted"><?= (int) $paymentStats['pending'] ?> pending · <?= (int) $paymentStats['failed'] ?> failed</span>
                    </div>
                    <span class="tile tone-orange"><?= $icon('clock') ?></span>
                </article>
                <article class="card stat highlight">
                    <div>
                        <small>Total Collected</small>
                        <strong>LKR <?= number_format((float) $paymentStats['collected'], 2) ?></strong>
                        <span class="sub green">Successful licence fees</span>
                    </div>
                    <span class="tile tone-yellow"><?= $icon('card') ?></span>
                </article>
            </section>

            <!-- All Payments History Table with Owner NIC, Vehicle No & Status Filters -->
            <section class="card table-card">
                <div class="table-head">
                    <div>
                        <h3>All Payments History</h3>
                        <p>Search and filter every manual and online licence payment recorded across the fleet.</p>
                    </div>
                    <div class="filters">
                        <label class="filter-search">
                            <?= $icon('search') ?>
                            <input type="search" id="filterNic" placeholder="Owner NIC (last 4)..." aria-label="Filter by Owner NIC">
                        </label>
                        <label class="filter-search">
                            <?= $icon('search') ?>
                            <input type="search" id="filterVehicle" placeholder="Vehicle No..." aria-label="Filter by Vehicle No">
                        </label>
                        <select id="filterStatus" aria-label="Filter by payment status">
                            <option value="">All Statuses</option>
                            <option value="success">Successful</option>
                            <option value="pending">Pending</option>
                            <option value="failed">Failed</option>
                            <option value="cancelled">Cancelled</option>
                            <option value="chargedback">Charged Back</option>
                        </select>
                        <select id="filterMethod" aria-label="Filter by payment method">
                            <option value="">All Methods</option>
                            <option value="online">Online</option>
                            <option value="manual_cash">Manual Cash</option>
                            <option value="manual_card">Manual Card</option>
                            <?php if ($paymentStats['manual'] > 0): ?>
                                <option value="manual">Manual (cash/card not recorded)</option>
                            <?php endif; ?>
                        </select>
                        <button type="button" class="btn-line" id="btnClearFilters" style="height:32px;padding:0 12px;font-size:11.5px">Clear</button>
                    </div>
                </div>

                <?php if ($allPayments === []): ?>
                    <div class="empty-box">
                        <strong>No payments recorded yet</strong>
                        Click <b>Record Manual Payment</b> above to record your first counter payment, or wait for online payments to arrive.
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table id="payHistoryTable">
                            <thead>
                                <tr>
                                    <th>Receipt / Ref No</th>
                                    <th>Owner / Payer &amp; NIC</th>
                                    <th>Vehicle No</th>
                                    <th>Eligibility Cycle</th>
                                    <th>Payment Date</th>
                                    <th>Method</th>
                                    <th class="r">Amount (LKR)</th>
                                    <th>Status</th>
                                    <th class="r">Bill</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($allPayments as $p): ?>
                                    <?php
                                    $ref = (string) ($p['reference'] ?? '');
                                    $payerName = (string) ($p['payer_name'] ?? '—');
                                    $payerNic = \Core\Security::displayNic($p['payer_nic'] ?? null, '');
                                    $vehNo = (string) ($p['vehicle_no'] ?? '—');
                                    $vf = (string) ($p['valid_from'] ?? '');
                                    $vu = (string) ($p['valid_until'] ?? '');
                                    $vfTs = $vf !== '' ? strtotime($vf) : false;
                                    $vuTs = $vu !== '' ? strtotime($vu) : false;
                                    $cycle = ($vfTs !== false && $vuTs !== false)
                                        ? date('d M Y', $vfTs) . ' – ' . date('d M Y', $vuTs)
                                        : '—';
                                    $paidRaw = (string) ($p['paid_at'] ?? $p['created_at'] ?? '');
                                    $paidTs = $paidRaw !== '' ? strtotime($paidRaw) : false;
                                    $methodKey = \App\Models\VehiclePayments::methodKey($p['payment_method'] ?? null);
                                    $methodLabel = \App\Models\VehiclePayments::methodLabel($p['payment_method'] ?? null);
                                    $stKey = strtolower(trim((string) ($p['status'] ?? 'pending')));
                                    [$chipCls, $chipLabel] = $statusBadge($stKey);
                                    ?>
                                    <tr data-nic="<?= $e(strtolower($payerNic)) ?>"
                                        data-vehicle="<?= $e(strtolower($vehNo)) ?>"
                                        data-status="<?= $e($stKey) ?>"
                                        data-method="<?= $e($methodKey) ?>">
                                        <td class="mono"><?= $e($ref) ?></td>
                                        <td>
                                            <strong><?= $e($payerName) ?></strong>
                                            <?php if ($payerNic !== ''): ?>
                                                <br><small class="muted mono"><?= $e($payerNic) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="plate-pill"><?= $e($vehNo) ?></span></td>
                                        <td class="muted"><?= $e($cycle) ?></td>
                                        <td class="muted"><?= $e($paidTs !== false ? date('d M Y, g:i A', $paidTs) : $paidRaw) ?></td>
                                        <td><span class="chip <?= $methodKey === 'online' ? 'reg' : 'pax' ?>"><?= $e($methodLabel) ?></span></td>
                                        <td class="r amount">LKR <?= number_format((float) ($p['amount'] ?? 0), 2) ?></td>
                                        <td><span class="chip <?= $chipCls ?>"><?= $e($chipLabel) ?></span></td>
                                        <td class="r">
                                            <?php if ($stKey === 'success' && $ref !== ''): ?>
                                                <a class="btn-sm" href="<?= $e($url('/operator/manual-payment/bill?ref=' . rawurlencode($ref) . '&print=1')) ?>">Print Bill</a>
                                            <?php else: ?>
                                                <span class="muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p class="empty" id="payHistoryEmpty" hidden>No payments match your filters. Try clearing one of the filters.</p>
                    </div>
                    <footer class="table-foot">
                        <span id="payHistoryCount">Showing 0 payments</span>
                        <div class="pager" id="payHistoryPager"></div>
                    </footer>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>

<!-- Pop-up Modal 1: Manual Payment Form -->
<div class="modal-backdrop<?= $openCreate ? ' open' : '' ?>"
     id="manualPayModal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="manualPayModalTitle"
     <?= $openCreate ? '' : 'hidden' ?>>
    <div class="modal modal-lg"
         id="manualPaymentApp"
         data-csrf="<?= $e($csrfToken) ?>"
         data-lookup-url="<?= $e($url('/operator/manual-payment/lookup')) ?>"
         data-finalize-url="<?= $e($url('/operator/manual-payment/finalize')) ?>"
         data-operator-name="<?= $e($name) ?>"
         data-default-date="<?= $e($defaultDate) ?>"
         data-default-amount="<?= $e($defaultAmount !== null ? number_format($defaultAmount, 2, '.', '') : '') ?>">

        <header class="modal-head">
            <div>
                <h2 id="manualPayModalTitle">Record Manual Licence Payment</h2>
                <p>Select date, verify Owner NIC, confirm vehicle details, choose the payment month, enter receipt number, and print the bill.</p>
            </div>
            <button type="button" class="modal-close" id="btnCloseManualPayModal" aria-label="Close popup">&times;</button>
        </header>

        <div class="modal-body">
            <!-- Step 01: Payment Date & Owner NIC Lookup -->
            <section class="form-card">
                <header>
                    <span class="step">01</span>
                    <div class="grow">
                        <h3>Payment Date &amp; Owner NIC Verification</h3>
                        <p>Select the payment date and verify the registered owner using their Sri Lankan NIC number.</p>
                    </div>
                    <span class="req-note"><span class="req">*</span> Required</span>
                </header>

                <div class="grid2">
                    <div class="field">
                        <label class="lbl" for="mpDate">Payment Date <span class="req">*</span></label>
                        <input type="date" id="mpDate" name="payment_date" value="<?= $e($defaultDate) ?>" required>
                        <span class="cycle-preview-pill" id="cyclePreview">Collection date — month is chosen in step 03</span>
                    </div>

                    <div class="field mono-in">
                        <label class="lbl" for="mpNic">Owner NIC Number <span class="req">*</span></label>
                        <div class="nic-lookup-row">
                            <input type="text" id="mpNic" name="owner_nic" placeholder="e.g. 197512304512 or 782345671V" autocomplete="off" maxlength="15">
                            <button type="button" class="btn-check-nic" id="btnCheckNic">
                                <?= $icon('search') ?><span>Check NIC</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="mp-alert is-error" id="nicError" hidden role="alert"></div>

                <!-- Verified Owner Summary Strip -->
                <div class="owner-verified-strip" id="ownerVerified" hidden>
                    <div class="ov-meta">
                        <div>
                            <small>Owner ID</small>
                            <strong class="mono" id="ovId">—</strong>
                        </div>
                        <div>
                            <small>Owner Name</small>
                            <strong id="ovName">—</strong>
                        </div>
                        <div>
                            <small>NIC Number</small>
                            <strong class="mono" id="ovNic">—</strong>
                        </div>
                        <div>
                            <small>Contact</small>
                            <strong class="mono" id="ovContact">—</strong>
                        </div>
                        <div>
                            <small>Monthly Fee</small>
                            <strong class="mono" id="ovMonthlyFee">—</strong>
                        </div>
                        <div>
                            <small>Owner Status</small>
                            <span class="chip done" id="ovStatus">Active</span>
                        </div>
                    </div>
                    <span class="chip done">✓ NIC Verified</span>
                </div>

                <div class="mp-alert is-error" id="feeMissingError" hidden role="alert"></div>
            </section>

            <!-- Step 02: Vehicle Details -->
            <section class="form-card" id="stepVehicle" hidden>
                <header>
                    <span class="step">02</span>
                    <div class="grow">
                        <h3>Vehicle Details</h3>
                        <p id="vehicleStepSub">Review the vehicle details linked to this owner.</p>
                    </div>
                    <span class="pill-tag" id="vehicleCountTag">0 Vehicles</span>
                </header>

                <div class="mp-alert is-warn" id="noVehiclesWarn" hidden>
                    No vehicles are registered under this owner yet. Please register a vehicle first before recording a payment.
                </div>

                <div class="veh-picker-grid" id="vehiclePicker" hidden></div>

                <div class="veh-detail-box" id="vehicleDetailBox" hidden>
                    <div class="veh-detail-head">
                        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                            <span class="plate-pill" id="vdPlate">—</span>
                            <strong id="vdTypeCap" style="font-size:13.5px">—</strong>
                        </div>
                        <span class="chip done" id="vdStatus">Active</span>
                    </div>

                    <div class="veh-detail-grid">
                        <div>
                            <small>A/C Type &amp; Area</small>
                            <strong id="vdAcArea">—</strong>
                        </div>
                        <div>
                            <small>Assigned Driver</small>
                            <strong id="vdDriver">—</strong>
                        </div>
                        <div>
                            <small>Driver Contact</small>
                            <strong class="mono" id="vdDriverContact">—</strong>
                        </div>
                        <div>
                            <small>Current Turn</small>
                            <strong id="vdTurn">—</strong>
                        </div>
                        <div>
                            <small>Current Licence Expiry</small>
                            <strong id="vdExpiry">—</strong>
                        </div>
                        <div>
                            <small>Selected Month Cycle</small>
                            <strong id="vdNewCycle" style="color:var(--blue)">—</strong>
                        </div>
                    </div>

                    <div class="mp-alert is-warn" id="vdSuspendedWarn" hidden>
                        Note: This vehicle is currently <strong>Suspended</strong>. The manual payment will be recorded, but the vehicle will remain suspended until lifted by an operator.
                    </div>
                </div>
            </section>

            <!-- Step 03: Receipt No & Amount -->
            <section class="form-card" id="stepReceipt" hidden>
                <header>
                    <span class="step">03</span>
                    <div class="grow">
                        <h3>Receipt Number &amp; Confirmation</h3>
                        <p>Enter the counter receipt number and verify the payment amount, then click Confirm to review and finalize.</p>
                    </div>
                    <span class="pill-tag">Manual Counter</span>
                </header>

                <div class="grid2">
                    <div class="field">
                        <label class="lbl" for="mpMonth">Payment Month (one month only) <span class="req">*</span></label>
                        <select id="mpMonth" name="billing_month" required hidden></select>
                        <div class="mp-cal" id="mpMonthCal">
                            <div class="mp-cal-head">
                                <button type="button" class="mp-cal-nav" id="mpCalPrev" aria-label="Previous year">&lsaquo;</button>
                                <strong id="mpCalYear">—</strong>
                                <button type="button" class="mp-cal-nav" id="mpCalNext" aria-label="Next year">&rsaquo;</button>
                            </div>
                            <div class="mp-cal-grid" id="mpMonthGrid" role="radiogroup" aria-label="Payment month"></div>
                            <div class="mp-cal-legend"><span><i class="lg-sel"></i>Selected</span><span><i class="lg-paid"></i>Paid</span><span><i class="lg-off"></i>N/A</span></div>
                        </div>
                        <span class="cycle-preview-pill" id="monthCyclePill">—</span>
                    </div>

                    <div class="mp-pay-col">
                    <fieldset class="mp-method" id="mpMethodGroup">
                        <legend>Payment Method <span class="req">*</span></legend>
                        <div class="mp-method-grid">
                            <?php foreach (\App\Models\VehiclePayments::MANUAL_METHODS as $mCode => $mLabel): ?>
                                <label class="mp-method-card">
                                    <input type="radio" name="payment_method" value="<?= $e($mCode) ?>" data-label="<?= $e($mLabel) ?>" required>
                                    <span class="mp-method-ico"><?= $icon($mCode === 'MANUAL_CASH' ? 'cash' : 'ccard') ?></span>
                                    <span class="mp-method-name"><?= $e($mLabel) ?></span>
                                    <span class="mp-method-dot" aria-hidden="true"></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>

                    <div class="field mono-in">
                        <label class="lbl" for="mpReceiptNo">Receipt No/Reference No <span class="req">*</span></label>
                        <input type="text" id="mpReceiptNo" name="receipt_no" placeholder="e.g. RCP-2026-001" maxlength="40" autocomplete="off" required>
                    </div>

                    <div class="field mono-in">
                        <label class="lbl" for="mpAmount">Payment Amount (LKR) <span class="req">*</span></label>
                        <input type="text" id="mpAmount" name="amount" value="" placeholder="Set from owner monthly fee" readonly required aria-readonly="true">
                        <span class="cycle-preview-pill">Locked to owner's configured monthly fee</span>
                    </div>
                    </div>
                </div>

                <div class="mp-alert is-error" id="receiptError" hidden role="alert"></div>
            </section>
        </div>

        <footer class="modal-foot">
            <button type="button" class="btn-line pill" id="btnCancelManualPayModal">Cancel</button>
            <button type="button" class="btn-line pill" id="btnResetForm">Reset Form</button>
            <button type="button" class="btn-confirm-yellow push" id="btnOpenConfirm" hidden>
                <?= $icon('check') ?><span>Confirm Payment →</span>
            </button>
        </footer>
    </div>
</div>

<!-- Pop-up Modal 2: Verify & Finalize Confirmation -->
<div class="modal-backdrop" id="confirmModal" hidden role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle" style="z-index:70">
    <div class="modal modal-md">
        <div class="modal-head">
            <div>
                <h2 id="confirmModalTitle">Verify &amp; Finalize Manual Payment</h2>
                <p>Please check and remember all details carefully before finalizing the payment and printing the bill.</p>
            </div>
            <button type="button" class="modal-close" id="btnCloseModal" aria-label="Close confirmation dialog">&times;</button>
        </div>

        <div class="modal-body">
            <div class="confirm-banner">
                <div>
                    <small>Receipt No</small>
                    <strong class="mono" id="cmReceiptNo">—</strong>
                </div>
                <div>
                    <small>Vehicle No</small>
                    <strong class="mono" id="cmVehicleNo">—</strong>
                </div>
                <div>
                    <small>Payment Date</small>
                    <strong id="cmDate">—</strong>
                </div>
            </div>

            <div class="confirm-list">
                <div class="confirm-row">
                    <span>Owner</span>
                    <strong id="cmOwner">—</strong>
                </div>
                <div class="confirm-row">
                    <span>Owner NIC</span>
                    <strong class="mono" id="cmOwnerNic">—</strong>
                </div>
                <div class="confirm-row">
                    <span>Vehicle Type &amp; Category</span>
                    <strong id="cmVehicleType">—</strong>
                </div>
                <div class="confirm-row">
                    <span>Assigned Driver</span>
                    <strong id="cmDriver">—</strong>
                </div>
                <div class="confirm-row">
                    <span>Current Turn</span>
                    <strong id="cmTurn">—</strong>
                </div>
                <div class="confirm-row">
                    <span>Payment Month &amp; Cycle</span>
                    <strong id="cmCycle" style="color:var(--blue)">—</strong>
                </div>
                <div class="confirm-row">
                    <span>Payment Method</span>
                    <strong id="cmMethod">—</strong>
                </div>
                <div class="confirm-row">
                    <span>Recorded By</span>
                    <strong id="cmOperator"><?= $e($name) ?></strong>
                </div>
                <div class="confirm-row total">
                    <span>Amount to Collect</span>
                    <strong id="cmAmount">LKR 0.00</strong>
                </div>
            </div>

            <div class="mp-alert is-warn" id="cmSuspendedWarn" hidden>
                Reminder: This vehicle is currently <strong>Suspended</strong>. Payment will be saved, and vehicle status will remain suspended.
            </div>

            <div class="mp-alert is-error" id="modalError" hidden role="alert"></div>
        </div>

        <div class="modal-foot">
            <button type="button" class="btn-line" id="btnCancelConfirm">Go Back &amp; Edit</button>
            <button type="button" class="btn-confirm-yellow push" id="btnFinalizePrint">
                <?= $icon('print') ?><span>Finalize Payment &amp; Print Bill</span>
            </button>
        </div>
    </div>
</div>

<script src="<?= $e($asset('assets/js/operator.js')) ?>" defer></script>
<script src="<?= $e($asset('assets/js/operator-manual-payment.js')) ?>" defer></script>
</body>
</html>
