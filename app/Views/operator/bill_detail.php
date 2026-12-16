<?php
/**
 * Operator: printable passenger bill (/operator/bills/{refNo}).
 *
 * @var string $title
 * @var array<string, mixed> $bill
 * @var array<int, array<string, mixed>> $passengers
 * @var array<string, mixed>|null $destination
 * @var string $turnLabel
 * @var bool $autoPrint
 * @var callable $e, $url, $asset
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$bill = $bill ?? [];
$passengers = $passengers ?? [];
$destination = $destination ?? null;
$turnLabel = $turnLabel ?? '';
$autoPrint = !empty($autoPrint);

$ref = (int) ($bill['refNo'] ?? 0);
$cancelled = strtoupper((string) ($bill['CancelState'] ?? 'N')) === 'Y';
$dateRaw = trim((string) ($bill['bdate'] ?? ''));
$timeRaw = substr(trim((string) ($bill['btime'] ?? '')), 0, 5);
$ts = $dateRaw !== '' ? strtotime($dateRaw . ' ' . ($timeRaw !== '' ? $timeRaw : '00:00')) : false;
$destName = $destination !== null ? (string) ($destination['name'] ?? '') : '';
if ($destName === '') {
    $destName = (string) ($bill['DesNO'] ?? '—');
}
$extMiles = (float) ($bill['extMiles'] ?? 0);
$extDrops = (int) ($bill['extDrops'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($title ?? ('Bill #' . $ref)) ?> | AASL Taxi Go</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/operator.css')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/operator-forms.css')) ?>">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/operator-pax-bill.css')) ?>">
</head>
<body>
<div class="pb-sheet-wrap">
    <div class="pb-toolbar">
        <button type="button" class="btn-confirm-yellow" id="btnPrintBill"<?= $autoPrint ? ' data-autoprint="1"' : '' ?>><span>Print Bill</span></button>
        <a class="btn-line pill" href="<?= $e($url('/operator/pax-bill')) ?>">Back to bills</a>
        <a class="btn-line pill" href="<?= $e($url('/operator/pax-bill/create')) ?>">Issue another bill</a>
    </div>

    <article class="pb-sheet">
        <div class="pb-sheet-head">
            <div>
                <h1>AASL Taxi Go</h1>
                <small>Passenger Bill</small>
            </div>
            <div class="pb-ref">
                <small>Bill No</small>
                <strong>#<?= $e($ref) ?></strong>
            </div>
        </div>

        <?php if ($cancelled): ?>
            <div class="pb-cancelled">This bill has been cancelled.</div>
        <?php endif; ?>

        <div class="pb-grid">
            <div><small>Date &amp; time</small><strong><?= $e($ts !== false ? date('d M Y, g:i A', $ts) : $dateRaw) ?></strong></div>
            <div><small>Issued by</small><strong><?= $e((string) ($bill['operator'] ?? '—')) ?></strong></div>
            <div><small>Destination</small><strong><?= $e($destName) ?> (<?= $e((string) ($bill['DesNO'] ?? '')) ?>)</strong></div>
            <div><small>Taxi</small><strong><?= $e((string) ($bill['actype'] ?? '')) ?> · <?= $e((string) ($bill['capacity'] ?? '')) ?></strong></div>
            <div><small>Payment type</small><strong><?= $e((string) ($bill['BillType'] ?? '')) ?></strong></div>
            <div><small>Turn</small><strong><?= $e($turnLabel !== '' ? $turnLabel : 'Not assigned') ?></strong></div>
            <div><small>Extra drops</small><strong><?= $e($extDrops) ?></strong></div>
            <div><small>Extra miles</small><strong><?= $e(rtrim(rtrim(number_format($extMiles, 2, '.', ''), '0'), '.') ?: '0') ?></strong></div>
            <div><small>Bags</small><strong><?= $e((int) ($bill['NoOfBages'] ?? 0)) ?></strong></div>
            <div><small>Passengers</small><strong><?= $e((int) ($bill['NoOfPassenger'] ?? count($passengers))) ?></strong></div>
        </div>

        <table>
            <thead>
                <tr><th style="width:44px">#</th><th>Passenger</th><th>NIC / Passport</th></tr>
            </thead>
            <tbody>
                <?php if ($passengers === []): ?>
                    <tr><td colspan="3" class="muted">No passenger details recorded.</td></tr>
                <?php else: ?>
                    <?php foreach ($passengers as $i => $p): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><?= $e((string) ($p['passenger_name'] ?? '')) ?></td>
                            <td><?= $e((string) ($p['nic_number'] ?? '') !== '' ? (string) $p['nic_number'] : '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php $remarks = trim((string) ($bill['Remarks'] ?? '')); ?>
        <?php if ($remarks !== ''): ?>
            <p style="margin-bottom:14px"><strong>Remarks:</strong> <?= $e($remarks) ?></p>
        <?php endif; ?>

        <div class="pb-sheet-total">
            <span>Total fare</span>
            <strong>LKR <?= $e(number_format((float) ($bill['price'] ?? 0), 2)) ?></strong>
        </div>

        <p class="pb-sheet-foot">Thank you for travelling with AASL Taxi Go.</p>
    </article>
</div>

<script src="<?= $e($asset('assets/js/operator-pax-bill.js')) ?>" defer></script>
</body>
</html>
