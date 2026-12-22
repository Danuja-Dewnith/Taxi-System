<?php
/**
 * Mobile owner drivers list (/owner/drivers).
 *
 * @var callable $e
 * @var callable $url
 * @var array<int, array<string, mixed>> $drivers
 * @var array{total: int, active: int, inactive: int} $driverStats
 * @var string $status
 */

use App\Services\MobileUi as UI;

$title = 'My Drivers';
$subtitle = 'Drivers registered under your fleet.';
$barIcon = 'users';
$active = 'drivers';
$barAction = '<a class="chip-btn" href="' . $e($url('/owner/payments')) . '">Pay</a>';
require __DIR__ . '/partials/top.php';
?>
<div data-list>
    <div class="stats">
        <div><span>Total</span><b><?= (int) $driverStats['total'] ?></b></div>
        <div><span>Active</span><b class="green"><?= (int) $driverStats['active'] ?></b></div>
        <div><span>Inactive</span><b class="red"><?= (int) $driverStats['inactive'] ?></b></div>
    </div>

    <input class="search" type="search" data-search placeholder="Search driver name, NIC, phone or plate…" aria-label="Search drivers">

    <div class="filters single">
        <select data-status aria-label="Driver status">
            <option value="">All Statuses</option>
            <?php foreach (['active' => 'Active', 'inactive' => 'Inactive'] as $v => $l): ?>
                <option value="<?= $e($v) ?>" <?= $status === $v ? 'selected' : '' ?>><?= $e($l) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <?php foreach ($drivers as $d): ?>
        <?php
        $stKey = (string) ($d['status_key'] ?? 'active');
        $dName = (string) ($d['name'] ?? 'Driver');
        $nic = \Core\Security::displayNic($d['nic_number'] ?? null, '');
        $phone = (string) ($d['contact'] ?? '');
        $phone2 = (string) ($d['contact2'] ?? '');
        $telClean = preg_replace('/[^+\d]/', '', $phone) ?? '';
        $addr = trim((string) ($d['address'] ?? ''));
        $vId = (int) ($d['vehicle_id'] ?? 0);
        $payHref = '/pay' . ($vId > 0 ? '?vehicle_id=' . $vId : '');
        $searchText = trim($dName . ' ' . $nic . ' ' . $phone . ' ' . ($d['vehicle_no'] ?? '') . ' ' . $addr);
        ?>
        <article class="panel item" data-item data-state="<?= $e($stKey) ?>" data-text="<?= $e($searchText) ?>">
            <div class="line">
                <div class="drv-row">
                    <span class="avatar dark"><?= $e(UI::initials($dName)) ?></span>
                    <div>
                        <b><?= $e($dName) ?></b><br>
                        <small class="mono">ID #<?= (int) ($d['driver_id'] ?? 0) ?> · <?= $e($nic !== '' ? $nic : '—') ?></small>
                    </div>
                </div>
                <span class="tag <?= $stKey === 'active' ? 'success' : 'danger' ?>"><?= $stKey === 'active' ? 'Active' : 'Inactive' ?></span>
            </div>

            <div class="meta-grid">
                <div>
                    <span>Primary Contact</span>
                    <b>
                        <?php if ($telClean !== ''): ?>
                            <a class="tel-link mono" href="tel:<?= $e($telClean) ?>"><?= $e($phone) ?></a>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </b>
                </div>
                <div>
                    <span>Assigned Vehicle</span>
                    <b class="mono"><?= $e(!empty($d['vehicle_no']) ? (string) $d['vehicle_no'] : 'Unassigned') ?></b>
                </div>
                <?php if ($phone2 !== ''): ?>
                    <div>
                        <span>Secondary Contact</span>
                        <b class="mono"><?= $e($phone2) ?></b>
                    </div>
                <?php endif; ?>
                <div>
                    <span>Address</span>
                    <b><?= $e($addr !== '' ? $addr : '—') ?></b>
                </div>
            </div>

            <div class="line foot">
                <small><?= !empty($d['turn_name']) ? 'Turn: ' . $e((string) $d['turn_name']) : 'No turn assigned' ?></small>
                <a class="pill-pay" href="<?= $e($url($payHref)) ?>">Pay Licence &rarr;</a>
            </div>
        </article>
    <?php endforeach; ?>

    <p class="empty" data-empty <?= $drivers === [] ? '' : 'hidden' ?>>
        <?= $drivers === [] ? 'No drivers registered under your account yet.' : 'No drivers match your search.' ?>
    </p>
</div>
<?php require __DIR__ . '/partials/bottom.php'; ?>
