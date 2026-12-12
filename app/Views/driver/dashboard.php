<?php
/**
 * Protected Driver Dashboard view.
 *
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $driver
 * @var array<string, mixed>|null $vehicle
 * @var string $csrfToken
 * @var callable $e
 * @var callable $url
 */
$name = (string) ($driver['name'] ?? $sessionUser['name'] ?? 'Driver');
$driverId = (string) ($driver['driver_id'] ?? $sessionUser['driver_id'] ?? '');
$nic = (string) ($driver['nic_number'] ?? $sessionUser['nic'] ?? '-');
$phone = (string) ($driver['contact'] ?? $sessionUser['phone'] ?? '-');
$address = trim(((string) ($driver['address1'] ?? '')) . ', ' . ((string) ($driver['address2'] ?? '')), ', ');
$vehicleNo = (string) ($vehicle['registration_no'] ?? $sessionUser['vehicle_no'] ?? 'Unassigned');
$vehicleType = (string) ($vehicle['vehicle_type'] ?? $sessionUser['vehicle_type'] ?? '-');
$turnName = (string) ($vehicle['turn_name'] ?? $sessionUser['turn_name'] ?? '-');
$expDate = (string) ($vehicle['expiry_date'] ?? '-');
?>
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-900 mb-2">
            Driver Portal · <?= $e($driverId) ?>
        </span>
        <h1 class="text-2xl font-bold text-slate-900">Welcome back, <?= $e($name) ?></h1>
        <p class="text-sm text-slate-600 mt-1">Your verified driver profile and assigned fleet vehicle details.</p>
    </div>

    <div class="flex items-center gap-3">
        <a href="<?= $e($url('/pay')) ?>" class="px-4 py-2.5 rounded-lg text-sm font-semibold bg-amber-400 text-slate-900 hover:bg-amber-300 transition">
            Pay Licence Fee &rarr;
        </a>
        <form method="POST" action="<?= $e($url('/logout')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <button type="submit" class="px-4 py-2.5 rounded-lg text-sm font-semibold border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition">
                Sign Out
            </button>
        </form>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <section class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900 mb-4">Driver Profile</h2>
        <dl class="divide-y divide-slate-100 text-sm">
            <div class="py-2.5 flex justify-between gap-4">
                <dt class="text-slate-500">Driver ID</dt>
                <dd class="font-mono font-semibold text-slate-900"><?= $e($driverId) ?></dd>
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
            <div class="py-2.5 flex justify-between gap-4">
                <dt class="text-slate-500">Address</dt>
                <dd class="text-slate-900 text-right"><?= $e($address !== '' ? $address : '-') ?></dd>
            </div>
        </dl>
    </section>

    <section class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
        <h2 class="text-base font-semibold text-slate-900 mb-4">Assigned Vehicle</h2>
        <dl class="divide-y divide-slate-100 text-sm">
            <div class="py-2.5 flex justify-between gap-4">
                <dt class="text-slate-500">Vehicle Number</dt>
                <dd class="font-mono font-semibold text-slate-900"><?= $e($vehicleNo) ?></dd>
            </div>
            <div class="py-2.5 flex justify-between gap-4">
                <dt class="text-slate-500">Vehicle Type</dt>
                <dd class="font-medium text-slate-900"><?= $e($vehicleType) ?></dd>
            </div>
            <div class="py-2.5 flex justify-between gap-4">
                <dt class="text-slate-500">Turn Number</dt>
                <dd class="font-mono text-slate-900"><?= $e($turnName) ?></dd>
            </div>
            <div class="py-2.5 flex justify-between gap-4">
                <dt class="text-slate-500">Permit Expiry</dt>
                <dd class="font-mono text-slate-900"><?= $e($expDate) ?></dd>
            </div>
            <div class="py-2.5 flex justify-between gap-4">
                <dt class="text-slate-500">Fleet Status</dt>
                <dd>
                    <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">
                        Active
                    </span>
                </dd>
            </div>
        </dl>
    </section>
</div>
