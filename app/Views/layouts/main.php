<?php
/**
 * Main layout template.
 *
 * @var string $content
 * @var string $pageTitle
 * @var array<string, mixed> $appConfig
 * @var array{type: string, message: string}|null $flash
 * @var array<string, mixed>|null $authUser
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 */
$appName = (string) ($appConfig['name'] ?? 'Taxi System');
$title = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' — ' . $appName : $appName;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $e($title) ?></title>
    <link rel="stylesheet" href="<?= $e($asset('assets/vendor/tailwind/tailwind.css')) ?>">
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased flex flex-col">
    <header class="bg-slate-900 text-white shadow-sm">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <a href="<?= $e($url('/')) ?>" class="flex items-center gap-3 font-semibold text-lg tracking-tight text-white">
                <span class="inline-flex items-center justify-center w-9 h-9 rounded-lg bg-amber-400 text-slate-900 font-bold text-sm">TX</span>
                <span><?= $e($appName) ?></span>
            </a>

            <nav class="flex items-center gap-2 sm:gap-3">
                <a href="<?= $e($url('/')) ?>" class="px-3 py-2 rounded-lg text-sm font-medium text-slate-200 hover:bg-slate-800 hover:text-white transition">
                    Home
                </a>
                <a href="<?= $e($url('/pay')) ?>" class="px-3 py-2 rounded-lg text-sm font-semibold bg-amber-400/20 text-amber-300 hover:bg-amber-400/30 transition">
                    Driver Payment
                </a>
                <a href="<?= $e($url('/bookings')) ?>" class="px-3 py-2 rounded-lg text-sm font-medium text-slate-200 hover:bg-slate-800 hover:text-white transition">
                    Bookings
                </a>
                <?php if (!empty($authUser) && is_array($authUser)): ?>
                    <?php
                    $userRole = (string) ($authUser['role'] ?? '');
                    $dashUrl = $userRole === 'admin'
                        ? '/admin/dashboard'
                        : ($userRole === 'operator'
                            ? '/operator/dashboard'
                            : ($userRole === 'owner' ? '/owner/dashboard' : '/driver/dashboard'));
                    ?>
                    <?php if ($userRole === 'admin'): ?>
                        <a href="<?= $e($url('/admin/sale-approvals')) ?>" class="px-3 py-2 rounded-lg text-sm font-medium text-slate-200 hover:bg-slate-800 hover:text-white transition">
                            Shift Sales
                        </a>
                    <?php endif; ?>
                    <a href="<?= $e($url($dashUrl)) ?>" class="px-3 py-1.5 rounded-full text-xs font-semibold bg-slate-800 text-amber-300 hover:bg-slate-700 transition">
                        <?= $e(($authUser['name'] ?? 'User') . ' · ' . ucfirst((string) ($authUser['role'] ?? ''))) ?>
                    </a>
                    <form method="POST" action="<?= $e($url('/logout')) ?>" class="inline">
                        <input type="hidden" name="_token" value="<?= $e($csrfToken ?? '') ?>">
                        <button type="submit" class="px-3 py-2 rounded-lg text-sm font-medium text-slate-300 hover:bg-slate-800 hover:text-white transition">
                            Sign Out
                        </button>
                    </form>
                <?php else: ?>
                    <a href="<?= $e($url('/driver/login')) ?>" class="px-3 py-2 rounded-lg text-sm font-medium text-slate-200 hover:bg-slate-800 hover:text-white transition">
                        Driver Login
                    </a>
                    <a href="<?= $e($url('/owner/login')) ?>" class="px-3 py-2 rounded-lg text-sm font-medium text-slate-200 hover:bg-slate-800 hover:text-white transition">
                        Owner Login
                    </a>
                    <a href="<?= $e($url('/admin/login')) ?>" class="px-3 py-2 rounded-lg text-sm font-medium text-slate-200 hover:bg-slate-800 hover:text-white transition">
                        Admin Login
                    </a>
                <?php endif; ?>
                <a href="<?= $e($url('/bookings/create')) ?>" class="px-4 py-2 rounded-lg text-sm font-semibold bg-amber-400 text-slate-900 hover:bg-amber-300 transition">
                    + New Booking
                </a>
            </nav>
        </div>
    </header>

    <main class="flex-1 max-w-6xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <?php if ($flash !== null): ?>
            <?php
            $isError = ($flash['type'] ?? '') === 'error';
            $flashClasses = $isError
                ? 'bg-red-50 border-red-200 text-red-800'
                : 'bg-emerald-50 border-emerald-200 text-emerald-800';
            ?>
            <div data-flash class="mb-6 rounded-xl border px-4 py-3 text-sm font-medium flex items-center justify-between <?= $flashClasses ?>">
                <span><?= $e($flash['message'] ?? '') ?></span>
                <button type="button" data-dismiss-flash class="ml-4 text-xs font-semibold uppercase tracking-wide opacity-75 hover:opacity-100">
                    Dismiss
                </button>
            </div>
        <?php endif; ?>

        <?= $content ?>
    </main>

    <footer class="border-t border-slate-200 bg-white mt-auto">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-4 text-xs text-slate-500 flex flex-col sm:flex-row items-center justify-between gap-2">
            <span><?= $e($appName) ?> &mdash; PHP MVC + Tailwind CSS Starter</span>
            <span>&copy; <?= date('Y') ?></span>
        </div>
    </footer>

    <script src="<?= $e($asset('assets/app.js')) ?>" defer></script>
</body>
</html>
