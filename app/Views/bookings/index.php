<?php
/**
 * Bookings index view.
 *
 * @var array<int, array<string, mixed>> $bookings
 * @var array<string, int> $summary
 * @var string $activeStatus
 * @var array<int, string> $statuses
 * @var array<string, string> $vehicleTypes
 * @var bool $usingSampleData
 * @var array<string, mixed> $appConfig
 * @var callable $e
 * @var callable $url
 */
$currency = (string) ($appConfig['currency'] ?? 'LKR');

$badgeClass = static function (string $status): string {
    switch ($status) {
        case 'confirmed':
            return 'bg-blue-100 text-blue-800';
        case 'completed':
            return 'bg-emerald-100 text-emerald-800';
        case 'cancelled':
            return 'bg-red-100 text-red-800';
        default:
            return 'bg-amber-100 text-amber-800';
    }
};
?>

<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900">Taxi Bookings</h1>
        <p class="text-sm text-slate-600 mt-1">Manage airport and city taxi dispatches from one place.</p>
    </div>
    <a href="<?= $e($url('/bookings/create')) ?>" class="inline-flex items-center justify-center px-4 py-2.5 rounded-lg text-sm font-semibold bg-slate-900 text-white hover:bg-slate-800 transition">
        + Create Booking
    </a>
</div>

<?php if ($usingSampleData): ?>
    <div class="mb-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <strong>Sample Mode:</strong> Showing built-in example data because the MySQL database is not connected yet.
        Import <code class="font-mono text-xs bg-amber-100 px-1.5 py-0.5 rounded">database/schema.sql</code> and copy
        <code class="font-mono text-xs bg-amber-100 px-1.5 py-0.5 rounded">config/database.local.php.example</code> to
        <code class="font-mono text-xs bg-amber-100 px-1.5 py-0.5 rounded">config/database.local.php</code> to use live storage.
    </div>
<?php endif; ?>

<section class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Total Bookings</p>
        <p class="text-2xl font-bold text-slate-900 mt-2"><?= $e($summary['total']) ?></p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Pending</p>
        <p class="text-2xl font-bold text-amber-600 mt-2"><?= $e($summary['pending']) ?></p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Confirmed</p>
        <p class="text-2xl font-bold text-blue-600 mt-2"><?= $e($summary['confirmed']) ?></p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Completed</p>
        <p class="text-2xl font-bold text-emerald-600 mt-2"><?= $e($summary['completed']) ?></p>
    </div>
</section>

<div class="flex flex-wrap items-center gap-2 mb-4">
    <?php $allActive = $activeStatus === ''; ?>
    <a href="<?= $e($url('/bookings')) ?>" class="px-3 py-1.5 rounded-full text-xs font-semibold transition <?= $allActive ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-100' ?>">
        All
    </a>
    <?php foreach ($statuses as $status): ?>
        <?php $isActive = $activeStatus === $status; ?>
        <a href="<?= $e($url('/bookings') . '?status=' . rawurlencode($status)) ?>" class="px-3 py-1.5 rounded-full text-xs font-semibold capitalize transition <?= $isActive ? 'bg-slate-900 text-white' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-100' ?>">
            <?= $e(ucfirst($status)) ?>
        </a>
    <?php endforeach; ?>
</div>

<section class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <?php if ($bookings === []): ?>
        <div class="p-10 text-center">
            <p class="text-slate-600 text-sm">No bookings found for this filter.</p>
            <a href="<?= $e($url('/bookings/create')) ?>" class="inline-block mt-4 px-4 py-2 rounded-lg text-sm font-semibold bg-amber-400 text-slate-900 hover:bg-amber-300 transition">
                Add First Booking
            </a>
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Code</th>
                        <th class="px-5 py-3">Passenger</th>
                        <th class="px-5 py-3">Route</th>
                        <th class="px-5 py-3">Vehicle</th>
                        <th class="px-5 py-3">Pickup Time</th>
                        <th class="px-5 py-3">Est. Fare</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    <?php foreach ($bookings as $booking): ?>
                        <?php
                        $vehicleKey = (string) ($booking['vehicle_type'] ?? 'sedan');
                        $vehicleLabel = $vehicleTypes[$vehicleKey] ?? ucfirst($vehicleKey);
                        $status = (string) ($booking['status'] ?? 'pending');
                        $pickupTs = strtotime((string) ($booking['pickup_time'] ?? ''));
                        $pickupFormatted = $pickupTs !== false ? date('M d, Y H:i', $pickupTs) : (string) ($booking['pickup_time'] ?? '');
                        ?>
                        <tr class="hover:bg-slate-50 transition">
                            <td class="px-5 py-4 font-mono font-semibold text-slate-900 whitespace-nowrap">
                                <?= $e($booking['booking_code']) ?>
                            </td>
                            <td class="px-5 py-4">
                                <div class="font-medium text-slate-900"><?= $e($booking['passenger_name']) ?></div>
                                <div class="text-xs text-slate-500"><?= $e($booking['passenger_phone']) ?></div>
                            </td>
                            <td class="px-5 py-4">
                                <div class="text-slate-900"><?= $e($booking['pickup_location']) ?></div>
                                <div class="text-xs text-slate-500">&rarr; <?= $e($booking['dropoff_location']) ?></div>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap text-slate-700">
                                <?= $e($vehicleLabel) ?>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap text-slate-600">
                                <?= $e($pickupFormatted) ?>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap font-medium text-slate-900">
                                <?= $e($currency . ' ' . number_format((float) $booking['fare_estimate'], 2)) ?>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold <?= $badgeClass($status) ?>">
                                    <?= $e(ucfirst($status)) ?>
                                </span>
                            </td>
                            <td class="px-5 py-4 whitespace-nowrap text-right">
                                <a href="<?= $e($url('/bookings/' . (int) $booking['id'])) ?>" class="text-slate-900 font-semibold hover:text-amber-600 transition">
                                    View
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
