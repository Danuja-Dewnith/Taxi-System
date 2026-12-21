<?php
/** @var array $receipt @var bool $print @var callable|null $url */
$e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$accountRole = (($receipt['driver']['account_role'] ?? '') === 'owner') ? 'Owner' : 'Driver';
$cycleLabel = (string) ($receipt['period_label'] ?? trim(((string) ($receipt['valid_from'] ?? '')) . ' – ' . ((string) ($receipt['valid_until'] ?? '')), ' –'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt <?= $e($receipt['reference']) ?> | AASL Taxi Go</title>
    <style>
        body { margin: 0; padding: 32px; font: 15px/1.55 system-ui, sans-serif; color: #1c2530; background: #f4f6fa; }
        .sheet { max-width: 560px; margin: 0 auto; background: #fff; border: 1px solid #dfe6ee; border-radius: 14px; padding: 36px; }
        h1 { margin: 0 0 4px; font-size: 24px; color: #0b3a5f; }
        .muted { color: #6b7684; font-size: 14px; }
        .row { display: flex; justify-content: space-between; gap: 16px; padding: 10px 0; border-bottom: 1px solid #eef1f5; }
        .row.total { border: 0; border-top: 2px solid #0b3a5f; margin-top: 8px; font-weight: 800; font-size: 18px; }
        .mono { font-family: ui-monospace, Menlo, Consolas, monospace; }
        button { margin-top: 22px; width: 100%; height: 46px; border: 0; border-radius: 99px; background: #ffc400; font: inherit; font-weight: 700; cursor: pointer; }
        .back-link { display: block; margin-top: 12px; text-align: center; font-size: 14px; font-weight: 600; color: #0b3a5f; text-decoration: none; }
        .back-link:hover { text-decoration: underline; }
        @media (max-width: 520px) { body { padding: 16px; } .sheet { padding: 24px; } .row { gap: 10px; } }
        @media print { body { background: #fff; padding: 0; } .sheet { border: 0; } button, .back-link { display: none; } }
    </style>
</head>
<body>
<div class="sheet">
    <h1>AASL Taxi Go · Payment receipt</h1>
    <div class="muted">Vehicle revenue licence fee (1 calendar month)</div>
    <div style="height:14px"></div>

    <div class="row"><span>Reference</span><b class="mono"><?= $e($receipt['reference']) ?></b></div>
    <div class="row"><span>Date &amp; time</span><span><?= $e($receipt['paid_at_label']) ?></span></div>
    <div class="row"><span><?= $e($accountRole) ?></span><span><?= $e($receipt['driver']['name']) ?></span></div>
    <div class="row"><span>NIC</span><span class="mono"><?= $e($receipt['driver']['nic']) ?></span></div>
    <div class="row"><span>Vehicle</span><span class="mono"><?= $e($receipt['driver']['vehicle_no']) ?></span></div>
    <div class="row"><span>Paid month</span><b><?= $e($receipt['month_label'] ?? '') ?></b></div>
    <div class="row"><span>Eligibility cycle</span><b><?= $e($cycleLabel) ?></b></div>
    <div class="row"><span>Monthly fleet fee</span><span>LKR <?= number_format((float) ($receipt['fee'] ?? $receipt['amount']), 2) ?></span></div>
    <div class="row total"><span>Amount paid</span><span>LKR <?= number_format((float) $receipt['amount'], 2) ?></span></div>

    <button type="button" id="btnPrintReceipt">Print / Save as PDF</button>
    <a class="back-link" href="<?= $e($url('/pay')) ?>">Make another payment</a>
    <a class="back-link" href="<?= $e($url('/')) ?>">Back to Home</a>
</div>
<script nonce="<?= $e($cspNonce ?? '') ?>">
(function () {
    var btn = document.getElementById('btnPrintReceipt');
    if (btn) {
        btn.addEventListener('click', function () { window.print(); });
    }
    <?php if (!empty($print)): ?>
    window.addEventListener('load', function () { window.print(); });
    <?php endif; ?>
})();
</script>
</body>
</html>
