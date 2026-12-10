<?php
/**
 * Single booking detail view.
 *
 * @var array<string, mixed> $booking
 * @var array<string, string> $vehicleTypes
 * @var bool $usingSampleData
 * @var array<string, mixed> $appConfig
 * @var callable $e
 * @var callable $url
 */
$currency = (string) ($appConfig['currency'] ?? 'LKR');
$vehicleKey = (string) ($booking['vehicle_type'] ?? 'sedan');
$vehicleLabel = $vehicleTypes[$vehicleKey] ?? ucfirst($vehicleKey);
$status = (string) ($booking['status'] ?? 'pending');

$pickupTs = strtotime((string) ($booking['pickup_time'] ?? ''));
$pickupFormatted = $pickupTs !== false ? date('M d, Y H:i', $pickupTs) : (string) ($booking['pickup_time'] ?? '');
$badgeClasses = [
    'pending' => 'bg-amber-100 text-amber-800',
    'confirmed' => 'bg-blue-100 text-blue-800',
    'completed' => 'bg-emerald-100 text-emerald-800',
    'cancelled' => 'bg-red-100 text-red-800',
];
$badgeClass = $badgeClasses[$status] ?? 'bg-amber-100 text-amber-800';
?>

<div class="max-w-2xl mx-auto">
    <div class="mb-6">
        <a href="<?= $e($url('/bookings')) ?>" class="text-sm font-medium text-slate-600 hover:text-slate-900 transition">
            &larr; Back to Bookings
        </a>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="px-6 py-5 border-b border-slate-200 flex items-center justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Booking Reference</p>
                <h1 class="text-2xl font-bold font-mono text-slate-900 mt-1"><?= $e($booking['booking_code']) ?></h1>
            </div>
            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold <?= $badgeClass ?>">
                <?= $e(ucfirst($status)) ?>
            </span>
        </div>

        <dl class="divide-y divide-slate-200 text-sm">
            <div class="px-6 py-4 grid grid-cols-1 sm:grid-cols-3 gap-2">
                <dt class="font-medium text-slate-500">Passenger</dt>
                <dd class="sm:col-span-2 text-slate-900 font-medium">
                    <?= $e($booking['passenger_name']) ?>
                    <span class="block text-xs text-slate-500 font-normal mt-0.5"><?= $e($booking['passenger_phone']) ?></span>
                </dd>
            </div>
            <div class="px-6 py-4 grid grid-cols-1 sm:grid-cols-3 gap-2">
                <dt class="font-medium text-slate-500">Pickup Location</dt>
                <dd class="sm:col-span-2 text-slate-900"><?= $e($booking['pickup_location']) ?></dd>
            </div>
            <div class="px-6 py-4 grid grid-cols-1 sm:grid-cols-3 gap-2">
                <dt class="font-medium text-slate-500">Drop-off Location</dt>
                <dd class="sm:col-span-2 text-slate-900"><?= $e($booking['dropoff_location']) ?></dd>
            </div>
            <div class="px-6 py-4 grid grid-cols-1 sm:grid-cols-3 gap-2">
                <dt class="font-medium text-slate-500">Vehicle Type</dt>
                <dd class="sm:col-span-2 text-slate-900"><?= $e($vehicleLabel) ?></dd>
            </div>
            <div class="px-6 py-4 grid grid-cols-1 sm:grid-cols-3 gap-2">
                <dt class="font-medium text-slate-500">Pickup Time</dt>
                <dd class="sm:col-span-2 text-slate-900"><?= $e($pickupFormatted) ?></dd>
            </div>
            <div class="px-6 py-4 grid grid-cols-1 sm:grid-cols-3 gap-2">
                <dt class="font-medium text-slate-500">Estimated Fare</dt>
                <dd class="sm:col-span-2 font-semibold text-slate-900">
                    <?= $e($currency . ' ' . number_format((float) $booking['fare_estimate'], 2)) ?>
                </dd>
            </div>
            <div class="px-6 py-4 grid grid-cols-1 sm:grid-cols-3 gap-2">
                <dt class="font-medium text-slate-500">Notes</dt>
                <dd class="sm:col-span-2 text-slate-700">
                    <?= !empty($booking['notes']) ? $e($booking['notes']) : 'No additional notes.' ?>
                </dd>
            </div>
        </dl>
    </div>
</div>
