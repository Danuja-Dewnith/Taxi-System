<?php
/**
 * Mobile owner vehicles list (/owner/vehicles).
 *
 * @var callable $e
 * @var callable $url
 * @var array<int, array<string, mixed>> $vehicles
 * @var array{total: int, active: int, inactive: int, suspended: int} $vehicleStats
 * @var string $status
 */

use App\Services\MobileUi as UI;

$title = 'My Vehicles';
$subtitle = 'All fleet vehicles registered under you.';
$barIcon = 'car';
$active = 'vehicles';
$ownerNic = (string) ($owner['nic_number'] ?? $sessionUser['nic'] ?? '');
$barAction = '<a class="chip-btn" href="' . $e($url('/owner/payments')) . '">Pay</a>';
require __DIR__ . '/partials/top.php';
?>
<div data-list>
    <div class="stats">
        <div><span>Total</span><b><?= (int) $vehicleStats['total'] ?></b></div>
        <div><span>Active</span><b class="green"><?= (int) $vehicleStats['active'] ?></b></div>
        <div><span>Inactive</span><b class="red"><?= (int) ($vehicleStats['inactive'] + $vehicleStats['suspended']) ?></b></div>
    </div>

    <input class="search" type="search" data-search placeholder="Search plate, type, driver or turn…" aria-label="Search vehicles">

    <div class="filters single">
        <select data-status aria-label="Vehicle status">
            <option value="">All Statuses</option>
            <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'suspended' => 'Suspended'] as $v => $l): ?>
                <option value="<?= $e($v) ?>" <?= $status === $v ? 'selected' : '' ?>><?= $e($l) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <?php foreach ($vehicles as $v): ?>
        <?php
        $stKey = (string) ($v['status_key'] ?? 'active');
        $tagCls = $stKey === 'active' ? 'success' : ($stKey === 'suspended' ? 'danger' : 'muted');
        $plate = (string) ($v['registration_no'] ?? 'Unassigned');
        $expRaw = (string) ($v['expiry_date'] ?? '');
        $expNice = $expRaw !== '' ? UI::niceDate($expRaw) : '—';
        $areaLabel = ($v['area'] ?? '') === 'R' ? 'R (Regular)' : (($v['area'] ?? '') === 'D' ? 'D (Domestic)' : '—');
        $vId = (int) ($v['vehicle_id'] ?? 0);
        $payHref = $ownerNic !== ''
            ? '/pay?nic=' . rawurlencode($ownerNic) . ($vId > 0 ? '&vehicle_id=' . $vId : '')
            : (!empty($v['driver_nic']) ? '/pay?nic=' . rawurlencode((string) $v['driver_nic']) : '/pay');
        $searchText = trim($plate . ' ' . ($v['vehicle_type'] ?? '') . ' ' . ($v['driver_name'] ?? '') . ' ' . ($v['turn_name'] ?? '') . ' ' . ($v['taxi_group_name'] ?? ''));
        ?>
        <article class="panel item" data-item data-state="<?= $e($stKey) ?>" data-text="<?= $e($searchText) ?>">
            <div class="line">
                <span class="plate"><?= $e($plate) ?></span>
                <span class="tag <?= $tagCls ?>"><?= $e((string) ($v['status_label'] ?? 'Active')) ?></span>
            </div>

            <div class="meta-grid">
                <div>
                    <span>Vehicle Type</span>
                    <b><?= $e((string) ($v['vehicle_type'] ?? 'Taxi')) ?><?= !empty($v['actype']) ? ' · ' . $e((string) $v['actype']) : '' ?></b>
                </div>
                <div>
                    <span>Turn / Capacity</span>
                    <b class="mono"><?= $e((string) ($v['turn_name'] ?? '—')) ?><?= !empty($v['capacity']) ? ' · ' . $e((string) $v['capacity']) : '' ?></b>
                </div>
                <div>
                    <span>Assigned Driver</span>
                    <b><?= $e((string) ($v['driver_name'] ?? 'Unassigned')) ?></b>
                </div>
                <div>
                    <span>Permit Expiry</span>
                    <b><?= $e($expNice) ?></b>
                </div>
                <?php if (!empty($v['taxi_group_name'])): ?>
                    <div>
                        <span>Taxi Group</span>
                        <b><?= $e((string) $v['taxi_group_name']) ?></b>
                    </div>
                <?php endif; ?>
                <div>
                    <span>Area</span>
                    <b><?= $e($areaLabel) ?></b>
                </div>
            </div>

            <div class="line foot">
                <small><?= !empty($v['driver_contact']) ? 'Tel: ' . $e((string) $v['driver_contact']) : 'Ready for online renewal' ?></small>
                <a class="pill-pay" href="<?= $e($url($payHref)) ?>">Pay Licence &rarr;</a>
            </div>
        </article>
    <?php endforeach; ?>

    <p class="empty" data-empty <?= $vehicles === [] ? '' : 'hidden' ?>>
        <?= $vehicles === [] ? 'No vehicles registered under your account yet.' : 'No vehicles match your search.' ?>
    </p>
</div>
<?php require __DIR__ . '/partials/bottom.php'; ?>
