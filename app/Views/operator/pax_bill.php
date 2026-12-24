<?php
/**
 * Operator: Issue Bill to PAX (/operator/pax-bill).
 * - Main view: today's KPIs + recent bills table (search by bill no, passenger, destination).
 * - Pop-up: "Create PAX Bill" form with destination, taxi type, extras and one or more passengers.
 *
 * @var string $title, $name, $initials, $role, $activeNav
 * @var int $unread
 * @var array<int, array<string, mixed>> $bills
 * @var array<int, array<int, array<string, mixed>>> $passengersByRef
 * @var array<int, array<string, mixed>> $destinations
 * @var array<string, string> $destNames
 * @var array<int, array<string, mixed>> $turns
 * @var array<int, string> $turnLabels
 * @var array<string, mixed>|null $nextVehicle
 * @var array{bills: int, revenue: float, passengers: int, cancelled: int} $stats
 * @var string|null $dbError
 * @var bool $openCreate
 * @var array{f3: float, drop: float, mile: float, maxPassengers: int} $pricing
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var callable $e, $url, $asset
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$title = $title ?? 'Issue Bill to PAX';
$name = $name ?? 'Operator';
$initials = $initials ?? 'OP';
$role = $role ?? 'ASA Operator';
$unread = (int) ($unread ?? 0);
$activeNav = $activeNav ?? 'pax';
$bills = $bills ?? [];
$passengersByRef = $passengersByRef ?? [];
$destinations = $destinations ?? [];
$destNames = $destNames ?? [];
$turns = $turns ?? [];
$turnLabels = $turnLabels ?? [];
$nextVehicle = is_array($nextVehicle ?? null) ? $nextVehicle : null;
$openShift = is_array($openShift ?? null) ? $openShift : null;
$monthlyCap = isset($monthlyCap) && is_numeric($monthlyCap) && (float) $monthlyCap > 0 ? (float) $monthlyCap : null;
$cappedVehicles = is_array($cappedVehicles ?? null) ? $cappedVehicles : [];
$nextCap = in_array((string) ($nextVehicle['capacity'] ?? ''), ['F0', 'F1', 'F2', 'F3'], true)
    ? (string) $nextVehicle['capacity']
    : 'F0';
$stats = $stats ?? ['bills' => 0, 'revenue' => 0.0, 'passengers' => 0, 'cancelled' => 0];
$dbError = $dbError ?? null;
$openCreate = !empty($openCreate);
$pricing = $pricing ?? ['f3' => 1000.0, 'drop' => 300.0, 'mile' => 130.0, 'maxPassengers' => 8];

$icons = [
    'bell'   => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>',
    'help'   => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 1-1 1.7M12 17h.01"/>',
    'plus'   => '<path d="M12 5v14M5 12h14"/>',
    'bill'   => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'users'  => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="M16 5.2a3.2 3.2 0 0 1 0 5.6M18 14.5a6 6 0 0 1 3 5.5"/>',
    'cash'   => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
    'cancel' => '<circle cx="12" cy="12" r="9"/><path d="M8 8l8 8M16 8l-8 8"/>',
    'check'  => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
    'trash'  => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
    'search' => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
];
$icon = static function (string $name) use ($icons): string {
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($icons[$name] ?? '')
        . '</svg>';
};
$money = static fn($v): string => number_format((float) $v, 2);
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
    <link rel="stylesheet" href="<?= $e($asset('assets/css/operator-pax-bill.css')) ?>">
</head>
<body>
<div class="shell">

    <?php require __DIR__ . '/partials/sidebar.php'; ?>

    <div class="main">
        <header class="topbar no-search">
            <button class="menu-btn" id="menuBtn" aria-label="Toggle menu">☰</button>
            <div class="title-block">
                <h1><?= $e($title) ?></h1>
                <small>Dashboard / Issue Bill to PAX</small>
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

            <?php if ($openShift === null && $dbError === null): ?>
                <div class="flash-bar is-error" role="alert">
                    No shift is open yet — PAX billing is disabled until the first shift starts.
                    <a href="<?= $e($url('/operator/sale-end')) ?>" style="font-weight:800;text-decoration:underline;margin-left:6px">Go to Sale End →</a>
                </div>
            <?php endif; ?>

            <div class="page-head">
                <div>
                    <h2>Issue Bill to Passenger</h2>
                    <p>
                        Create a bill for a trip. One bill can carry several passengers.
                        <?php if ($openShift !== null): ?>
                            Active shift: <strong>#<?= (int) ($openShift['shift_sale_id'] ?? 0) ?> (<?= $e((string) ($openShift['type_code'] ?? '')) ?> · <?= $e((string) ($openShift['type_name'] ?? '')) ?>)</strong>.
                        <?php endif; ?>
                        <?php if ($monthlyCap !== null): ?>
                            Monthly vehicle cap: <strong class="mono">LKR <?= $e($money($monthlyCap)) ?></strong><?php if ($cappedVehicles !== []): ?> (<?= count($cappedVehicles) ?> at cap)<?php endif; ?>.
                        <?php endif; ?>
                    </p>
                </div>
                <button type="button" class="btn-confirm-yellow" id="btnOpenPaxModal"<?= $openShift === null ? ' disabled title="Start a shift on Sale End first"' : '' ?>>
                    <?= $icon('plus') ?><span>Create PAX Bill</span>
                </button>
            </div>

            <section class="stats">
                <article class="card stat">
                    <div><small>Bills Today</small><strong><?= (int) $stats['bills'] ?></strong><span class="sub blue">Issued today</span></div>
                    <span class="tile tone-blue"><?= $icon('bill') ?></span>
                </article>
                <article class="card stat">
                    <div><small>Revenue Today</small><strong>LKR <?= $e($money($stats['revenue'])) ?></strong><span class="sub green">Excluding cancelled</span></div>
                    <span class="tile tone-green"><?= $icon('cash') ?></span>
                </article>
                <article class="card stat">
                    <div><small>Passengers Today</small><strong><?= (int) $stats['passengers'] ?></strong><span class="sub blue">On today's bills</span></div>
                    <span class="tile tone-blue"><?= $icon('users') ?></span>
                </article>
                <article class="card stat">
                    <div><small>Cancelled Today</small><strong><?= (int) $stats['cancelled'] ?></strong><span class="sub muted">Bills cancelled</span></div>
                    <span class="tile tone-blue"><?= $icon('cancel') ?></span>
                </article>
            </section>

            <section class="card table-card pb-rfid-card">
                <div class="table-head">
                    <div>
                        <h3>RFID Turn Activation &amp; Vehicles on Trip</h3>
                        <p>Turns are marked <strong>Inactive</strong> when assigned to a bill. Scan the vehicle's RFID tag on return to reactivate its turn into the cycle.</p>
                    </div>
                    <form class="pb-rfid-form" id="pbRfidForm"
                          data-rfid-url="<?= $e($url('/operator/rfid-activate')) ?>"
                          data-csrf="<?= $e($csrfToken) ?>">
                        <input type="text"
                               id="pbRfidInput"
                               class="pb-rfid-input"
                               maxlength="64"
                               autocomplete="off"
                               placeholder="Scan RFID tag, Turn No (T0001), or Plate…"
                               aria-label="Scan vehicle RFID tag, turn number, or plate">
                        <button type="submit" class="btn-confirm-yellow" id="btnRfidActivate">
                            <?= $icon('check') ?><span>Activate Turn</span>
                        </button>
                    </form>
                </div>
                <div class="pb-rfid-msg" id="pbRfidMsg" hidden role="status"></div>
                <div class="table-wrap" id="pbOnTripWrap"<?= empty($onTrip) ? ' hidden' : '' ?>>
                    <table id="pbOnTripTable">
                        <thead>
                            <tr>
                                <th>Turn</th>
                                <th>Vehicle</th>
                                <th>RFID Tag</th>
                                <th>Turn Status</th>
                                <th>Left at</th>
                                <th class="r">Manual Fallback</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($onTrip as $v): ?>
                                <tr data-turn-id="<?= (int) $v['turn_id'] ?>">
                                    <td class="mono"><strong><?= $e($v['turn_no']) ?></strong></td>
                                    <td><strong><?= $e($v['registration_no']) ?></strong></td>
                                    <td class="mono muted"><?= $e(!empty($v['rfid_uid']) ? (string) $v['rfid_uid'] : '—') ?></td>
                                    <td><span class="chip off">Inactive</span></td>
                                    <td class="muted"><?= $e(!empty($v['left_at']) ? date('d M, g:i A', strtotime((string) $v['left_at'])) : '—') ?></td>
                                    <td class="r">
                                        <form method="post" action="<?= $e($url('/operator/check-in')) ?>">
                                            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="turn_id" value="<?= (int) $v['turn_id'] ?>">
                                            <button type="submit" class="btn-sm">Check in</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="empty pb-ontrip-empty" id="pbOnTripEmpty"<?= !empty($onTrip) ? ' hidden' : '' ?>>
                    All active vehicles' turns are currently active in the cycle.
                </p>
            </section>

            <section class="card table-card">
                <div class="table-head">
                    <div>
                        <h3>Recent Bills</h3>
                        <p>Latest <?= count($bills) ?> bills. Search by bill number, passenger name or destination.</p>
                    </div>
                    <div class="filters">
                        <label class="filter-search">
                            <?= $icon('search') ?>
                            <input type="search" id="pbFilter" placeholder="Search bills..." aria-label="Search bills">
                        </label>
                    </div>
                </div>

                <?php if ($bills === []): ?>
                    <div class="empty-box">
                        <strong>No bills yet</strong>
                        Click <b>Create PAX Bill</b> above to issue the first one.
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table id="pbTable">
                            <thead>
                                <tr>
                                    <th>Bill No</th>
                                    <th>Date &amp; Time</th>
                                    <th>Destination</th>
                                    <th>Taxi</th>
                                    <th>Passengers</th>
                                    <th>Payment</th>
                                    <th class="r">Amount (LKR)</th>
                                    <th>Status</th>
                                    <th class="r">Bill</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bills as $b): ?>
                                    <?php
                                    $ref = (int) ($b['refNo'] ?? 0);
                                    $code = (string) ($b['DesNO'] ?? '');
                                    $destName = $destNames[$code] ?? $code;
                                    $pax = $passengersByRef[$ref] ?? [];
                                    $paxNames = array_map(static fn(array $p): string => (string) ($p['passenger_name'] ?? ''), $pax);
                                    $cancelled = strtoupper((string) ($b['CancelState'] ?? 'N')) === 'Y';
                                    $dateRaw = trim((string) ($b['bdate'] ?? ''));
                                    $timeRaw = substr(trim((string) ($b['btime'] ?? '')), 0, 5);
                                    $ts = $dateRaw !== '' ? strtotime($dateRaw . ' ' . ($timeRaw !== '' ? $timeRaw : '00:00')) : false;
                                    $search = strtolower($ref . ' ' . $destName . ' ' . $code . ' ' . implode(' ', $paxNames));
                                    ?>
                                    <tr data-search="<?= $e($search) ?>">
                                        <td class="mono">#<?= $e($ref) ?></td>
                                        <td class="muted"><?= $e($ts !== false ? date('d M Y, g:i A', $ts) : $dateRaw) ?></td>
                                        <td><strong><?= $e($destName) ?></strong></td>
                                        <td>
                                            <span class="chip reg"><?= $e((string) ($b['actype'] ?? '')) ?></span>
                                            <span class="chip muted"><?= $e((string) ($b['capacity'] ?? '')) ?></span>
                                        </td>
                                        <td>
                                            <span class="pb-count"><?= (int) ($b['NoOfPassenger'] ?? count($pax)) ?></span>
                                            <span class="pb-names"><?= $e($paxNames === [] ? '—' : implode(', ', array_slice($paxNames, 0, 3)) . (count($paxNames) > 3 ? ' +' . (count($paxNames) - 3) : '')) ?></span>
                                        </td>
                                        <td><span class="chip pax"><?= $e((string) ($b['BillType'] ?? '')) ?></span></td>
                                        <td class="r amount"><?= $e($money($b['price'] ?? 0)) ?></td>
                                        <td><span class="chip <?= $cancelled ? 'off' : 'done' ?>"><?= $cancelled ? 'Cancelled' : 'Issued' ?></span></td>
                                        <td class="r"><a class="btn-sm" href="<?= $e($url('/operator/bills/' . $ref)) ?>">View</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p class="empty" id="pbEmpty" hidden>No bills match your search.</p>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>

<!-- Pop-up: Create PAX Bill -->
<div class="modal-backdrop<?= $openCreate ? ' open' : '' ?>" id="paxModal" role="dialog" aria-modal="true" aria-labelledby="paxModalTitle" <?= $openCreate ? '' : 'hidden' ?>>
    <div class="modal modal-lg"
         id="paxBillApp"
         data-csrf="<?= $e($csrfToken) ?>"
         data-store-url="<?= $e($url('/operator/pax-bill')) ?>"
         data-next-url="<?= $e($url('/operator/pax-bill/next-vehicle')) ?>"
         data-next-vehicle="<?= $e((string) json_encode($nextVehicle, JSON_UNESCAPED_UNICODE)) ?>"
         data-f3="<?= $e((string) $pricing['f3']) ?>"
         data-drop="<?= $e((string) $pricing['drop']) ?>"
         data-mile="<?= $e((string) $pricing['mile']) ?>"
         data-max-passengers="<?= (int) $pricing['maxPassengers'] ?>">

        <header class="modal-head">
            <div>
                <h2 id="paxModalTitle">Create PAX Bill</h2>
                <p>Choose the destination and taxi, add every passenger on this trip, then issue the bill.</p>
            </div>
            <button type="button" class="modal-close" id="btnClosePaxModal" aria-label="Close popup">&times;</button>
        </header>

        <div class="modal-body" id="paxFormBody">
            <section class="form-card">
                <header>
                    <span class="step">01</span>
                    <div class="grow">
                        <h3>Trip Details</h3>
                        <p>Destination and taxi type decide the fare.</p>
                    </div>
                    <span class="req-note"><span class="req">*</span> Required</span>
                </header>

                <div class="grid2">
                    <div class="field span2">
                        <label class="lbl" for="pbDestination">Destination <span class="req">*</span></label>
                        <select id="pbDestination" required>
                            <option value="">Select destination…</option>
                            <?php foreach ($destinations as $d): ?>
                                <?php $code = trim((string) ($d['desNO'] ?? '')); if ($code === '') { continue; } ?>
                                <option value="<?= $e($code) ?>"
                                        data-price="<?= $e(number_format((float) ($d['price'] ?? 0), 2, '.', '')) ?>"
                                        data-acprice="<?= $e(number_format((float) ($d['acprice'] ?? 0), 2, '.', '')) ?>">
                                    <?= $e((string) ($d['name'] ?? $code)) ?> (<?= $e($code) ?>) — LKR <?= $e(number_format((float) ($d['price'] ?? 0), 0)) ?> / AC <?= $e(number_format((float) ($d['acprice'] ?? 0), 0)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($destinations === []): ?>
                            <span class="err" style="display:block">No destinations found. Load the destination rates into the Destination table first.</span>
                        <?php endif; ?>
                    </div>

                    <div class="field span2">
                        <div class="pb-next-bar<?= $nextVehicle === null ? ' is-empty' : '' ?>" id="pbNextBar">
                            <div class="pb-next-info">
                                <small id="pbNextLabel">Next Turn Vehicle</small>
                                <div class="pb-next-main">
                                    <strong id="pbNextVehicleText">
                                        <?php if ($nextVehicle !== null): ?>
                                            <?= $e((string) ($nextVehicle['turn_no'] ?? '')) ?> · <?= $e((string) ($nextVehicle['registration_no'] ?? '')) ?>
                                        <?php else: ?>
                                            No active vehicle available in queue
                                        <?php endif; ?>
                                    </strong>
                                    <span class="pb-next-chips" id="pbNextVehicleChips">
                                        <?php if ($nextVehicle !== null): ?>
                                            <?php if (!empty($nextVehicle['type_name'])): ?>
                                                <span class="chip muted"><?= $e((string) $nextVehicle['type_name']) ?></span>
                                            <?php endif; ?>
                                            <span class="chip pax"><?= $e($nextCap) ?></span>
                                            <span class="chip reg"><?= $e((string) ($nextVehicle['actype'] ?? '')) ?></span>
                                            <?php if (isset($nextVehicle['remaining_cap']) && $nextVehicle['remaining_cap'] !== null): ?>
                                                <span class="chip done">Rem: LKR <?= $e(number_format((float) $nextVehicle['remaining_cap'], 0)) ?></span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <span class="pb-next-note" id="pbNextNote" hidden></span>
                            </div>
                            <label class="pb-special-toggle" for="pbSpecialRequest">
                                <input type="checkbox" id="pbSpecialRequest">
                                <span>Special Request</span>
                            </label>
                        </div>
                    </div>

                    <div class="field">
                        <label class="lbl" for="pbAc">Taxi Type <span class="req">*</span></label>
                        <select id="pbAc">
                            <option value="AC">AC</option>
                            <option value="NON-AC">Non-AC</option>
                        </select>
                    </div>

                    <div class="field">
                        <label class="lbl" for="pbCapacity">Category <span class="req">*</span></label>
                        <select id="pbCapacity" disabled>
                            <option value="F0"<?= $nextCap === 'F0' ? ' selected' : '' ?>>F0</option>
                            <option value="F1"<?= $nextCap === 'F1' ? ' selected' : '' ?>>F1</option>
                            <option value="F2"<?= $nextCap === 'F2' ? ' selected' : '' ?>>F2</option>
                            <option value="F3"<?= $nextCap === 'F3' ? ' selected' : '' ?>>F3 (+ LKR <?= $e(number_format($pricing['f3'], 0)) ?> on Special Request)</option>
                        </select>
                        <small class="pb-cap-hint" id="pbCapacityHint">Auto-set from next turn vehicle. Tick Special Request to change.</small>
                    </div>

                    <div class="field">
                        <label class="lbl" for="pbBillType">Payment Type <span class="req">*</span></label>
                        <select id="pbBillType">
                            <option value="CASH">Cash</option>
                            <option value="CARD">Card</option>
                        </select>
                    </div>

                    <div class="field">
                        <label class="lbl" for="pbDrops">Extra Drops <span class="opt">(LKR <?= $e(number_format($pricing['drop'], 0)) ?> each)</span></label>
                        <input type="number" id="pbDrops" min="0" max="<?= (int) ($pricing['maxExtraDrops'] ?? 20) ?>" step="1" value="0" inputmode="numeric">
                    </div>

                    <div class="field">
                        <label class="lbl" for="pbMiles">Extra KM <span class="opt">(LKR <?= $e(number_format($pricing['mile'], 0)) ?> per km)</span></label>
                        <input type="number" id="pbMiles" min="0" max="<?= $e(rtrim(rtrim(number_format((float) ($pricing['maxExtraKm'] ?? 500), 2, '.', ''), '0'), '.')) ?>" step="0.5" value="0" inputmode="decimal">
                    </div>

                    <div class="field">
                        <label class="lbl" for="pbBags">Number of Bags</label>
                        <input type="number" id="pbBags" min="0" max="<?= (int) ($pricing['maxBags'] ?? 20) ?>" step="1" value="0" inputmode="numeric">
                    </div>

                    <div class="field span2">
                        <label class="lbl" for="pbRemarks">Remarks <span class="opt">(optional)</span></label>
                        <textarea id="pbRemarks" rows="2" maxlength="500" placeholder="e.g. Flight UL-226, hotel drop-off"></textarea>
                    </div>
                </div>
            </section>

            <section class="form-card">
                <header>
                    <span class="step">02</span>
                    <div class="grow">
                        <h3>Passengers</h3>
                        <p>Add every passenger travelling on this bill (up to <?= (int) $pricing['maxPassengers'] ?>). Sri Lankan NIC or any passport number can be entered in the same box (optional).</p>
                    </div>
                    <span class="pill-tag" id="pbPaxCount">1 Passenger</span>
                </header>

                <div class="pb-pax-head" aria-hidden="true">
                    <span>#</span><span>Full name *</span><span>NIC / Passport</span><span></span>
                </div>
                <div id="pbPaxList"></div>

                <button type="button" class="btn-line pill" id="btnAddPax"><?= $icon('plus') ?><span>Add another passenger</span></button>
            </section>

            <div class="mp-alert is-error" id="pbError" hidden role="alert"></div>
        </div>

        <!-- Success state (shown after the bill is saved) -->
        <div class="modal-body" id="paxSuccess" hidden>
            <div class="pb-success">
                <span class="pb-success-ic"><?= $icon('check') ?></span>
                <h3 id="pbOkTitle">Bill issued</h3>
                <p id="pbOkText">—</p>
                <div class="pb-success-actions">
                    <a class="btn-confirm-yellow" id="pbOkView" href="#"><span>View &amp; Print Bill</span></a>
                    <button type="button" class="btn-line pill" id="btnIssueAnother">Issue another bill</button>
                    <a class="btn-line pill" href="<?= $e($url('/operator/pax-bill')) ?>">Close &amp; refresh list</a>
                </div>
            </div>
        </div>

        <footer class="modal-foot" id="paxFoot">
            <div class="pb-total">
                <small>Total fare</small>
                <strong id="pbTotal">LKR 0.00</strong>
                <span id="pbBreakdown">Select a destination to see the fare.</span>
            </div>
            <button type="button" class="btn-line pill" id="btnCancelPax">Cancel</button>
            <button type="button" class="btn-confirm-yellow push" id="btnIssueBill">
                <?= $icon('check') ?><span>Issue Bill</span>
            </button>
        </footer>
    </div>
</div>

<script src="<?= $e($asset('assets/js/operator.js')) ?>" defer></script>
<script src="<?= $e($asset('assets/js/operator-pax-bill.js')) ?>" defer></script>
</body>
</html>
