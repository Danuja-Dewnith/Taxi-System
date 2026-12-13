<?php
/**
 * Desktop Protected Owner Dashboard view (/owner/dashboard).
 *
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $owner
 * @var array<int, array<string, mixed>> $vehicles
 * @var array<int, array<string, mixed>> $drivers
 * @var array{total: int, active: int, inactive: int, suspended: int} $vehicleStats
 * @var array{total: int, active: int, inactive: int} $driverStats
 * @var array<int, array<string, mixed>> $payments
 * @var array{total: int, success: int, pending: int, paid: float} $paymentStats
 * @var string $csrfToken
 * @var callable $e
 * @var callable $url
 */

use App\Services\MobileUi as UI;

$name = (string) ($owner['name'] ?? $sessionUser['name'] ?? 'Owner');
$ownerId = (int) ($owner['owner_id'] ?? $sessionUser['owner_id'] ?? 0);
$nic = (string) ($owner['nic_number'] ?? $sessionUser['nic'] ?? '-');
$phone = (string) ($owner['contact'] ?? $sessionUser['phone'] ?? '-');
$phone2 = (string) ($owner['contact2'] ?? '');
$address = trim(((string) ($owner['address1'] ?? '')) . ', ' . ((string) ($owner['address2'] ?? '')), ', ');
$ownerNic = (string) ($owner['nic_number'] ?? $sessionUser['nic'] ?? '');
$quickPayUrl = $ownerNic !== '' ? '/pay?nic=' . rawurlencode($ownerNic) : '/pay';
?>
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-900 mb-2">
            Owner Portal · #<?= $ownerId ?>
        </span>
        <h1 class="text-2xl font-bold text-slate-900">Welcome back, <?= $e($name) ?></h1>
        <p class="text-sm text-slate-600 mt-1">View your registered vehicles, manage your drivers, and pay revenue licence fees.</p>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <a href="<?= $e($url($quickPayUrl)) ?>" class="px-4 py-2.5 rounded-lg text-sm font-semibold bg-amber-400 text-slate-900 hover:bg-amber-300 transition">
            Pay Licence Fee &rarr;
        </a>
        <a href="<?= $e($url('/owner/payments')) ?>" class="px-4 py-2.5 rounded-lg text-sm font-semibold border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition">
            Fleet Payments
        </a>
        <form method="POST" action="<?= $e($url('/logout')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <button type="submit" class="px-4 py-2.5 rounded-lg text-sm font-semibold border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition">
                Sign Out
            </button>
        </form>
    </div>
</div>

<!-- KPI Summary Strip -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
        <p class="text-xs font-medium text-slate-500">Total Vehicles</p>
        <p class="text-2xl font-bold text-slate-900 mt-1"><?= (int) $vehicleStats['total'] ?></p>
        <p class="text-xs text-emerald-700 mt-1"><?= (int) $vehicleStats['active'] ?> active</p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
        <p class="text-xs font-medium text-slate-500">Registered Drivers</p>
        <p class="text-2xl font-bold text-slate-900 mt-1"><?= (int) $driverStats['total'] ?></p>
        <p class="text-xs text-emerald-700 mt-1"><?= (int) $driverStats['active'] ?> active</p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
        <p class="text-xs font-medium text-slate-500">Fleet Paid Total</p>
        <p class="text-2xl font-bold text-slate-900 mt-1"><?= $e(UI::lkr($paymentStats['paid'])) ?></p>
        <p class="text-xs text-slate-500 mt-1"><?= (int) $paymentStats['success'] ?> successful txns</p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm">
        <p class="text-xs font-medium text-slate-500">Pending Payments</p>
        <p class="text-2xl font-bold text-amber-700 mt-1"><?= (int) $paymentStats['pending'] ?></p>
        <p class="text-xs text-slate-500 mt-1"><?= (int) $paymentStats['total'] ?> total records</p>
    </div>
</div>

<!-- My Vehicles -->
<section class="bg-white rounded-xl border border-slate-200 shadow-sm mb-6 overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-4">
        <div>
            <h2 class="text-base font-semibold text-slate-900">My Vehicles</h2>
            <p class="text-xs text-slate-500">All vehicles registered under your owner account.</p>
        </div>
        <a href="<?= $e($url('/owner/vehicles')) ?>" class="text-xs font-semibold text-blue-700 hover:underline">Mobile View &rarr;</a>
    </div>
    <?php if ($vehicles === []): ?>
        <p class="p-6 text-sm text-slate-500">No vehicles registered under your account yet.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-200">
                    <tr>
                        <th class="px-6 py-3">Reg. No</th>
                        <th class="px-4 py-3">Type / AC</th>
                        <th class="px-4 py-3">Turn</th>
                        <th class="px-4 py-3">Assigned Driver</th>
                        <th class="px-4 py-3">Permit Expiry</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-6 py-3 text-right">Payment</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($vehicles as $v): ?>
                        <?php
                        $stKey = (string) ($v['status_key'] ?? 'active');
                        $badgeCls = $stKey === 'active'
                            ? 'bg-emerald-100 text-emerald-700'
                            : ($stKey === 'suspended' ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-600');
                        $vId = (int) ($v['vehicle_id'] ?? 0);
                        $payHref = $ownerNic !== ''
                            ? '/pay?nic=' . rawurlencode($ownerNic) . ($vId > 0 ? '&vehicle_id=' . $vId : '')
                            : (!empty($v['driver_nic']) ? '/pay?nic=' . rawurlencode((string) $v['driver_nic']) : '/pay');
                        ?>
                        <tr class="hover:bg-slate-50">
                            <td class="px-6 py-3 font-mono font-semibold text-slate-900"><?= $e((string) ($v['registration_no'] ?? '-')) ?></td>
                            <td class="px-4 py-3 text-slate-700">
                                <?= $e((string) ($v['vehicle_type'] ?? 'Taxi')) ?>
                                <?php if (!empty($v['actype'])): ?>
                                    <span class="text-xs text-slate-500">· <?= $e((string) $v['actype']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 font-mono text-slate-700"><?= $e((string) ($v['turn_name'] ?? '—')) ?></td>
                            <td class="px-4 py-3 text-slate-800">
                                <?= $e((string) ($v['driver_name'] ?? 'Unassigned')) ?>
                                <?php if (!empty($v['driver_contact'])): ?>
                                    <div class="text-xs font-mono text-slate-500"><?= $e((string) $v['driver_contact']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3 font-mono text-slate-600"><?= $e(!empty($v['expiry_date']) ? (string) $v['expiry_date'] : '—') ?></td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $badgeCls ?>">
                                    <?= $e((string) ($v['status_label'] ?? 'Active')) ?>
                                </span>
                            </td>
                            <td class="px-6 py-3 text-right">
                                <a href="<?= $e($url($payHref)) ?>" class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-semibold bg-amber-400 text-slate-900 hover:bg-amber-300 transition">
                                    Pay Licence &rarr;
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- My Drivers -->
    <section class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-semibold text-slate-900">My Drivers</h2>
                <p class="text-xs text-slate-500">Drivers linked to your owner account.</p>
            </div>
            <a href="<?= $e($url('/owner/drivers')) ?>" class="text-xs font-semibold text-blue-700 hover:underline">View All &rarr;</a>
        </div>
        <?php if ($drivers === []): ?>
            <p class="p-6 text-sm text-slate-500">No drivers registered under your account yet.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500 border-b border-slate-200">
                        <tr>
                            <th class="px-6 py-3">Driver</th>
                            <th class="px-4 py-3">NIC</th>
                            <th class="px-4 py-3">Contact</th>
                            <th class="px-4 py-3">Vehicle</th>
                            <th class="px-4 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($drivers as $d): ?>
                            <?php $dActive = ($d['status_key'] ?? 'active') === 'active'; ?>
                            <tr class="hover:bg-slate-50">
                                <td class="px-6 py-3 font-medium text-slate-900"><?= $e((string) ($d['name'] ?? '')) ?></td>
                                <td class="px-4 py-3 font-mono text-slate-700"><?= $e((string) ($d['nic_number'] ?? '-')) ?></td>
                                <td class="px-4 py-3 font-mono text-slate-700"><?= $e((string) ($d['contact'] ?? '-')) ?></td>
                                <td class="px-4 py-3 font-mono text-slate-700"><?= $e(!empty($d['vehicle_no']) ? (string) $d['vehicle_no'] : 'Unassigned') ?></td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $dActive ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' ?>">
                                        <?= $dActive ? 'Active' : 'Inactive' ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Owner Profile -->
    <section class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900 mb-4">Owner Profile</h2>
        <dl class="divide-y divide-slate-100 text-sm">
            <div class="py-2.5 flex justify-between gap-4">
                <dt class="text-slate-500">Owner ID</dt>
                <dd class="font-mono font-semibold text-slate-900">#<?= $ownerId ?></dd>
            </div>
            <div class="py-2.5 flex justify-between gap-4">
                <dt class="text-slate-500">Full Name</dt>
                <dd class="font-medium text-slate-900"><?= $e($name) ?></dd>
            </div>
            <div class="py-2.5 flex justify-between gap-4">
                <dt class="text-slate-500">NIC Number</dt>
                <dd class="font-mono text-slate-900"><?= $e($nic) ?></dd>
            </div>
            <div class="py-2.5 flex justify-between gap-4">
                <dt class="text-slate-500">Contact</dt>
                <dd class="font-mono text-slate-900"><?= $e($phone) ?></dd>
            </div>
            <?php if ($phone2 !== ''): ?>
                <div class="py-2.5 flex justify-between gap-4">
                    <dt class="text-slate-500">Contact 2</dt>
                    <dd class="font-mono text-slate-900"><?= $e($phone2) ?></dd>
                </div>
            <?php endif; ?>
            <div class="py-2.5 flex justify-between gap-4">
                <dt class="text-slate-500">Address</dt>
                <dd class="text-slate-900 text-right"><?= $e($address !== '' ? $address : '-') ?></dd>
            </div>
        </dl>
    </section>
</div>
