<?php
/**
 * Operator Printable Manual Payment Bill (/operator/manual-payment/bill?ref=...&print=1).
 *
 * @var array<string, mixed> $payment
 * @var array<string, mixed>|null $owner
 * @var array<string, mixed>|null $vehicle
 * @var array<string, mixed>|null $driver
 * @var array<string, mixed>|null $turn
 * @var string $operatorName
 * @var string $operatorUsername
 * @var bool $print
 * @var callable $e, $url
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;

$receiptNo = (string) ($payment['reference'] ?? '');
$ownerName = (string) ($owner['name'] ?? $payment['payer_name'] ?? '—');
$ownerId = (int) ($owner['owner_id'] ?? $payment['owner_id'] ?? 0);
$ownerNic = \Core\Security::displayNic($owner['nic_number'] ?? ($payment['payer_nic'] ?? null), '—');
$ownerContact = (string) ($owner['contact'] ?? '—');

$vehicleNo = (string) ($vehicle['registration_no'] ?? $payment['vehicle_no'] ?? '—');
$vehicleType = is_array($vehicle) ? trim((string) ($vehicle['vehicle_type'] ?? 'Taxi')) : 'Taxi';
$capacity = is_array($vehicle) ? trim((string) ($vehicle['capacity'] ?? '')) : '';
$acType = is_array($vehicle) ? strtoupper(trim((string) ($vehicle['actype'] ?? ''))) : '';
$area = is_array($vehicle) ? strtoupper(trim((string) ($vehicle['area'] ?? ''))) : '';
$driverName = is_array($driver) && !empty($driver['name']) ? (string) $driver['name'] : '—';
$turnName = \App\Models\Turn::displayNo(is_array($turn) ? $turn : null, 'Not Assigned');

$validFrom = (string) ($payment['valid_from'] ?? '');
$validUntil = (string) ($payment['valid_until'] ?? '');
$vfTs = $validFrom !== '' ? strtotime($validFrom) : false;
$vuTs = $validUntil !== '' ? strtotime($validUntil) : false;
$cycleLabel = ($vfTs !== false && $vuTs !== false)
    ? date('d M Y', $vfTs) . ' – ' . date('d M Y', $vuTs)
    : trim($validFrom . ' – ' . $validUntil, ' –');

$paidRaw = (string) ($payment['paid_at'] ?? $payment['created_at'] ?? '');
$paidTs = $paidRaw !== '' ? strtotime($paidRaw) : false;
$paidLabel = $paidTs !== false ? date('d M Y, h:i A', $paidTs) : date('d M Y, h:i A');
$paymentDateLabel = $paidTs !== false ? date('d M Y', $paidTs) : $paidLabel;
$monthLabel = $vfTs !== false ? date('F Y', $vfTs) : '—';
$amount = (float) ($payment['amount'] ?? 0.0);
$method = \App\Models\VehiclePayments::methodLabel($payment['payment_method'] ?? null);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment Bill <?= $e($receiptNo) ?> | AASL Taxi Go</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; }
        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
            background: #f4f6fa;
            color: #10233a;
            padding: 28px 16px 40px;
            font-size: 13.5px;
            line-height: 1.5;
        }
        .sheet {
            max-width: 620px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #dfe6ee;
            border-radius: 16px;
            padding: 32px 34px;
            box-shadow: 0 10px 30px rgba(11, 35, 62, 0.06);
        }
        .head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            padding-bottom: 18px;
            border-bottom: 2px solid #0b3d6b;
        }
        .brand-row { display: flex; align-items: center; gap: 10px; }
        .logo-box {
            width: 38px; height: 38px; border-radius: 10px;
            background: #ffc400; color: #10233a;
            display: grid; place-items: center; font-weight: 800; font-size: 16px;
        }
        .head h1 { font-size: 20px; font-weight: 800; color: #0b3d6b; line-height: 1.2; }
        .head small { display: block; color: #6b7a90; font-size: 12px; }
        .status-badge {
            padding: 5px 12px; border-radius: 999px;
            background: #e1f6ec; color: #0d7a50;
            font-size: 11px; font-weight: 800; letter-spacing: 0.04em;
            white-space: nowrap;
        }
        .receipt-strip {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin: 18px 0;
            padding: 14px 16px;
            border-radius: 11px;
            background: #fffdf4;
            border: 1.5px solid #ffc400;
        }
        .receipt-strip small { display: block; font-size: 10.5px; font-weight: 700; color: #8a6100; text-transform: uppercase; letter-spacing: 0.04em; }
        .receipt-strip strong { font-size: 15px; font-weight: 800; color: #10233a; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        .sec-title {
            margin: 16px 0 6px;
            font-size: 11px; font-weight: 800; letter-spacing: 0.06em;
            color: #6b7a90; text-transform: uppercase;
        }
        .row {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            padding: 8px 0;
            border-bottom: 1px solid #eef1f5;
        }
        .row span { color: #5b6b80; }
        .row strong { color: #10233a; text-align: right; }
        .row.total {
            border-bottom: 0;
            border-top: 2px solid #0b3d6b;
            margin-top: 10px;
            padding-top: 14px;
            font-size: 18px;
        }
        .row.total strong { color: #0b3d6b; font-weight: 800; }
        .sigs {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 32px;
            margin-top: 34px;
            padding-top: 12px;
        }
        .sig-line {
            border-top: 1px dashed #94a3b8;
            padding-top: 6px;
            text-align: center;
            font-size: 11.5px;
            color: #6b7a90;
        }
        .foot-note {
            margin-top: 18px;
            text-align: center;
            font-size: 11px;
            color: #6b7a90;
        }
        .actions {
            max-width: 620px;
            margin: 18px auto 0;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .btn {
            flex: 1;
            min-width: 160px;
            height: 44px;
            border-radius: 999px;
            border: 1px solid transparent;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font: inherit;
            font-size: 13.5px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
        }
        .btn-yellow { background: #ffc400; color: #10233a; }
        .btn-navy { background: #0b3d6b; color: #ffffff; }
        .btn-line { background: #ffffff; border-color: #d5dde8; color: #10233a; }
        @media (max-width: 560px) {
            .sheet { padding: 22px 18px; }
            .receipt-strip { grid-template-columns: 1fr; }
            .sigs { grid-template-columns: 1fr; gap: 22px; }
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .sheet { border: 0; box-shadow: none; padding: 12px 0; max-width: 100%; }
            .actions { display: none !important; }
        }
    </style>
</head>
<body>
<div class="sheet">
    <div class="head">
        <div class="brand-row">
            <span class="logo-box">TG</span>
            <div>
                <h1>AASL Taxi Go · Payment Bill</h1>
                <small>ASA Airport Taxi Operations · Manual Revenue Licence Receipt</small>
            </div>
        </div>
        <span class="status-badge">PAID · <?= $e($method) ?></span>
    </div>

    <div class="receipt-strip">
        <div>
            <small>Receipt No</small>
            <strong class="mono"><?= $e($receiptNo) ?></strong>
        </div>
        <div>
            <small>Vehicle No</small>
            <strong class="mono"><?= $e($vehicleNo) ?></strong>
        </div>
        <div>
            <small>Payment Date</small>
            <strong><?= $e($paymentDateLabel) ?></strong>
        </div>
    </div>

    <div class="sec-title">Owner Information</div>
    <div class="row"><span>Owner Name</span><strong><?= $e($ownerName) ?><?= $ownerId > 0 ? ' (#' . $ownerId . ')' : '' ?></strong></div>
    <div class="row"><span>Owner NIC</span><strong class="mono"><?= $e($ownerNic) ?></strong></div>
    <div class="row"><span>Contact Number</span><strong class="mono"><?= $e($ownerContact !== '' ? $ownerContact : '—') ?></strong></div>

    <div class="sec-title">Vehicle &amp; Allocation Details</div>
    <div class="row"><span>Vehicle Registration No</span><strong class="mono"><?= $e($vehicleNo) ?></strong></div>
    <div class="row"><span>Vehicle Type &amp; Category</span><strong><?= $e($vehicleType) ?><?= $capacity !== '' ? ' · ' . $e($capacity) : '' ?></strong></div>
    <div class="row"><span>A/C &amp; Area</span><strong><?= $e($acType !== '' ? $acType : '—') ?><?= $area !== '' ? ' · Area ' . $e($area) : '' ?></strong></div>
    <div class="row"><span>Assigned Driver</span><strong><?= $e($driverName) ?></strong></div>
    <div class="row"><span>Assigned Turn</span><strong><?= $e($turnName) ?></strong></div>

    <div class="sec-title">Payment Summary</div>
    <div class="row"><span>Paid Month</span><strong><?= $e($monthLabel) ?></strong></div>
    <div class="row"><span>Eligibility Cycle</span><strong><?= $e($cycleLabel) ?></strong></div>
    <div class="row"><span>Recorded Timestamp</span><strong><?= $e($paidLabel) ?></strong></div>
    <div class="row"><span>Payment Method</span><strong><?= $e($method) ?></strong></div>
    <div class="row"><span>Recorded By</span><strong><?= $e($operatorName) ?><?= $operatorUsername !== '' ? ' (' . $e($operatorUsername) . ')' : '' ?></strong></div>
    <div class="row total"><span>Total Amount Paid</span><strong>LKR <?= number_format($amount, 2) ?></strong></div>

    <div class="sigs">
        <div class="sig-line">Operator Signature (<?= $e($operatorName) ?>)</div>
        <div class="sig-line">Owner / Payer Signature</div>
    </div>

    <div class="foot-note">This is an official AASL Taxi Go ASA counter manual payment bill. Keep Receipt No <span class="mono"><?= $e($receiptNo) ?></span> for your records.</div>
</div>

<div class="actions">
    <button type="button" class="btn btn-yellow" id="btnPrintBill">Print / Save as PDF</button>
    <a class="btn btn-navy" href="<?= $e($url('/operator/manual-payment')) ?>">Record Another Payment</a>
    <a class="btn btn-line" href="<?= $e($url('/operator/dashboard')) ?>">Back to Dashboard</a>
</div>

<script nonce="<?= $e($cspNonce ?? '') ?>">
(function () {
    var btn = document.getElementById('btnPrintBill');
    if (btn) {
        btn.addEventListener('click', function () { window.print(); });
    }
    <?php if (!empty($print)): ?>
    window.addEventListener('load', function () {
        setTimeout(function () { window.print(); }, 250);
    });
    <?php endif; ?>
})();
</script>
</body>
</html>
