<?php
/**
 * Create booking form view.
 *
 * @var array<string, string> $vehicleTypes
 * @var array<string, float> $baseFares
 * @var array<string, string> $errors
 * @var array<string, string> $old
 * @var array<string, mixed> $appConfig
 * @var string $csrfToken
 * @var callable $e
 * @var callable $url
 */
$currency = (string) ($appConfig['currency'] ?? 'LKR');
$selectedVehicle = (string) ($old['vehicle_type'] ?? 'sedan');
$initialFare = $baseFares[$selectedVehicle] ?? 4000.00;
?>

<div class="max-w-2xl mx-auto">
    <div class="mb-6">
        <a href="<?= $e($url('/bookings')) ?>" class="text-sm font-medium text-slate-600 hover:text-slate-900 transition">
            &larr; Back to Bookings
        </a>
        <h1 class="text-2xl font-bold text-slate-900 mt-2">New Taxi Booking</h1>
        <p class="text-sm text-slate-600 mt-1">Enter passenger and trip details to dispatch a vehicle.</p>
    </div>

    <form action="<?= $e($url('/bookings')) ?>" method="POST" class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 space-y-5">
        <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="passenger_name" class="block text-sm font-medium text-slate-700 mb-1">Passenger Name</label>
                <input
                    type="text"
                    id="passenger_name"
                    name="passenger_name"
                    value="<?= $e($old['passenger_name'] ?? '') ?>"
                    required
                    placeholder="e.g. Nimal Perera"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-900 focus:outline-none"
                >
                <?php if (isset($errors['passenger_name'])): ?>
                    <p class="text-xs text-red-600 mt-1"><?= $e($errors['passenger_name']) ?></p>
                <?php endif; ?>
            </div>

            <div>
                <label for="passenger_phone" class="block text-sm font-medium text-slate-700 mb-1">Phone Number</label>
                <input
                    type="tel"
                    id="passenger_phone"
                    name="passenger_phone"
                    value="<?= $e($old['passenger_phone'] ?? '') ?>"
                    required
                    placeholder="+94 77 123 4567"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-900 focus:outline-none"
                >
                <?php if (isset($errors['passenger_phone'])): ?>
                    <p class="text-xs text-red-600 mt-1"><?= $e($errors['passenger_phone']) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="pickup_location" class="block text-sm font-medium text-slate-700 mb-1">Pickup Location</label>
                <input
                    type="text"
                    id="pickup_location"
                    name="pickup_location"
                    value="<?= $e($old['pickup_location'] ?? '') ?>"
                    required
                    placeholder="Arrival Terminal Gate 2"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-900 focus:outline-none"
                >
                <?php if (isset($errors['pickup_location'])): ?>
                    <p class="text-xs text-red-600 mt-1"><?= $e($errors['pickup_location']) ?></p>
                <?php endif; ?>
            </div>

            <div>
                <label for="dropoff_location" class="block text-sm font-medium text-slate-700 mb-1">Drop-off Location</label>
                <input
                    type="text"
                    id="dropoff_location"
                    name="dropoff_location"
                    value="<?= $e($old['dropoff_location'] ?? '') ?>"
                    required
                    placeholder="Colombo Fort Station"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-900 focus:outline-none"
                >
                <?php if (isset($errors['dropoff_location'])): ?>
                    <p class="text-xs text-red-600 mt-1"><?= $e($errors['dropoff_location']) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="vehicle_type" class="block text-sm font-medium text-slate-700 mb-1">Vehicle Type</label>
                <select
                    id="vehicle_type"
                    name="vehicle_type"
                    data-fare-select
                    data-currency="<?= $e($currency) ?>"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white focus:border-slate-900 focus:outline-none"
                >
                    <?php foreach ($vehicleTypes as $value => $label): ?>
                        <?php $fare = $baseFares[$value] ?? 4000.00; ?>
                        <option
                            value="<?= $e($value) ?>"
                            data-fare="<?= $e(number_format($fare, 2, '.', '')) ?>"
                            <?= $selectedVehicle === $value ? 'selected' : '' ?>
                        >
                            <?= $e($label) ?> (Est. <?= $e($currency . ' ' . number_format($fare, 2)) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['vehicle_type'])): ?>
                    <p class="text-xs text-red-600 mt-1"><?= $e($errors['vehicle_type']) ?></p>
                <?php endif; ?>
            </div>

            <div>
                <label for="pickup_time" class="block text-sm font-medium text-slate-700 mb-1">Pickup Date &amp; Time</label>
                <input
                    type="datetime-local"
                    id="pickup_time"
                    name="pickup_time"
                    value="<?= $e($old['pickup_time'] ?? '') ?>"
                    required
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-900 focus:outline-none"
                >
                <?php if (isset($errors['pickup_time'])): ?>
                    <p class="text-xs text-red-600 mt-1"><?= $e($errors['pickup_time']) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div>
            <label for="notes" class="block text-sm font-medium text-slate-700 mb-1">Notes (Optional)</label>
            <textarea
                id="notes"
                name="notes"
                rows="3"
                placeholder="Flight number, luggage count, special instructions..."
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-slate-900 focus:outline-none"
            ><?= $e($old['notes'] ?? '') ?></textarea>
        </div>

        <div class="rounded-lg bg-slate-50 border border-slate-200 px-4 py-3 flex items-center justify-between text-sm">
            <span class="text-slate-600">Estimated Base Fare</span>
            <span data-fare-preview class="font-bold text-slate-900">
                <?= $e($currency . ' ' . number_format($initialFare, 2)) ?>
            </span>
        </div>

        <div class="flex items-center justify-end gap-3 pt-2">
            <a href="<?= $e($url('/bookings')) ?>" class="px-4 py-2 rounded-lg text-sm font-medium text-slate-600 hover:bg-slate-100 transition">
                Cancel
            </a>
            <button type="submit" class="px-5 py-2.5 rounded-lg text-sm font-semibold bg-slate-900 text-white hover:bg-slate-800 transition">
                Confirm Booking
            </button>
        </div>
    </form>
</div>
