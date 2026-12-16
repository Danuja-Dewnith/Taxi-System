<?php
/**
 * Protected Admin Dashboard view.
 *
 * @var array<string, mixed> $admin
 * @var array<string, int> $stats
 * @var array<int, array<string, mixed>> $recentBills
 * @var string $csrfToken
 * @var callable $e
 * @var callable $url
 */
?>
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-900 text-amber-300 mb-2">
            Admin Portal · <?= $e($admin['access_level'] ?? $admin['accesslevel'] ?? 'ADMIN') ?>
        </span>
        <h1 class="text-2xl font-bold text-slate-900">Welcome, <?= $e($admin['name'] ?? 'Administrator') ?></h1>
        <p class="text-sm text-slate-600 mt-1">Enterprise fleet operations overview connected to the <code class="font-mono text-xs bg-slate-200 px-1.5 py-0.5 rounded">taxi_f</code> database.</p>
    </div>

    <div class="flex items-center gap-3">
        <a href="<?= $e($url('/bookings')) ?>" class="px-4 py-2 rounded-lg text-sm font-semibold bg-slate-900 text-white hover:bg-slate-800 transition">
            Manage Bookings
        </a>
        <form method="POST" action="<?= $e($url('/logout')) ?>">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <button type="submit" class="px-4 py-2 rounded-lg text-sm font-semibold border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 transition">
                Sign Out
            </button>
        </form>
    </div>
</div>

<section class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Registered Drivers</p>
        <p class="text-2xl font-bold text-slate-900 mt-2"><?= $e($stats['drivers']) ?></p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Total Vehicles</p>
        <p class="text-2xl font-bold text-slate-900 mt-2"><?= $e($stats['vehicles']) ?></p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Active Vehicles</p>
        <p class="text-2xl font-bold text-emerald-600 mt-2"><?= $e($stats['active_vehicles']) ?></p>
    </div>
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Total Bills</p>
        <p class="text-2xl font-bold text-blue-700 mt-2"><?= $e($stats['bills']) ?></p>
    </div>
</section>

<section class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
        <h2 class="text-base font-semibold text-slate-900">Recent Airport Bills</h2>
        <span class="text-xs text-slate-500">Loaded via QueryBuilder (no raw SQL)</span>
    </div>

    <?php if ($recentBills === []): ?>
        <div class="p-6 text-sm text-slate-500">No bill records found yet.</div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Ref #</th>
                        <th class="px-5 py-3">Date</th>
                        <th class="px-5 py-3">Destination</th>
                        <th class="px-5 py-3">Turn</th>
                        <th class="px-5 py-3">Type</th>
                        <th class="px-5 py-3">Operator</th>
                        <th class="px-5 py-3 text-right">Amount (LKR)</th>
                        <th class="px-5 py-3">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($recentBills as $bill): ?>
                        <?php $cancelled = strtoupper((string) ($bill['CancelState'] ?? 'N')) === 'Y'; ?>
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 font-mono font-semibold text-slate-900">#<?= $e($bill['refNo']) ?></td>
                            <td class="px-5 py-3 text-slate-600"><?= $e($bill['bdate'] ?? '-') ?></td>
                            <td class="px-5 py-3 font-mono text-slate-700"><?= $e($bill['DesNO'] ?? '-') ?></td>
                            <td class="px-5 py-3 text-slate-600"><?= $e($bill['turn_label'] ?? $bill['turn_id'] ?? '-') ?></td>
                            <td class="px-5 py-3 text-slate-600"><?= $e($bill['BillType'] ?? '-') ?></td>
                            <td class="px-5 py-3 text-slate-600"><?= $e($bill['operator'] ?? '-') ?></td>
                            <td class="px-5 py-3 text-right font-semibold text-slate-900"><?= number_format((float) ($bill['price'] ?? 0), 2) ?></td>
                            <td class="px-5 py-3">
                                <?php if ($cancelled): ?>
                                    <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">Cancelled</span>
                                <?php else: ?>
                                    <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">Issued</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
