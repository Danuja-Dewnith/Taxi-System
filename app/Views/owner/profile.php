<?php
/**
 * Owner Desktop Profile page (/owner/profile).
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $owner
 * @var string $ownerName
 * @var string $initials
 * @var string $ownerNic
 * @var string $quickPayUrl
 * @var array{total: int, active: int, inactive: int, suspended: int} $vehicleStats
 * @var array{total: int, active: int, inactive: int} $driverStats
 * @var array{total: int, success: int, pending: int, paid: float} $paymentStats
 * @var array<string, mixed> $monthlyIncome
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$activeNav = 'profile';

$ownerId = (int) ($owner['owner_id'] ?? $sessionUser['owner_id'] ?? 0);
$username = (string) ($sessionUser['username'] ?? '');
$phone = (string) ($owner['contact'] ?? $sessionUser['phone'] ?? '');
$phone2 = (string) ($owner['contact2'] ?? '');
$address = trim((string) ($owner['address'] ?? ''));
$rawStatus = strtolower(trim((string) ($owner['status'] ?? 'active')));
$statusLabel = $rawStatus === 'suspended' ? 'Suspended' : ($rawStatus === 'inactive' ? 'Inactive' : 'Active');
$statusCls = $rawStatus === 'suspended' ? 'off' : ($rawStatus === 'inactive' ? 'muted' : 'done');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($pageTitle ?? 'My Profile · Owner Portal') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $e($asset('assets/css/operator.css')) ?>">
</head>
<body>
<div class="shell">
    <?php require __DIR__ . '/partials/sidebar.php'; ?>

    <div class="main">
        <header class="topbar">
            <button class="menu-btn" id="menuBtn" aria-label="Toggle menu">☰</button>
            <h1 class="page-title">My Profile</h1>
            <div class="top-actions">
                <a href="<?= $e($url('/owner/dashboard')) ?>" class="link">← Back to Dashboard</a>
                <div class="user-chip">
                    <span class="avatar"><?= $e($initials) ?></span>
                    <div><strong><?= $e($ownerName) ?></strong><small>Vehicle Owner</small></div>
                </div>
            </div>
        </header>

        <main class="content">
            <?php if (is_array($flash) && !empty($flash['message'])): ?>
                <?php
                $fType = (string) ($flash['type'] ?? 'info');
                $fCls = $fType === 'error' ? 'is-error' : ($fType === 'success' ? 'is-success' : 'is-info');
                ?>
                <div class="flash-bar <?= $fCls ?>" role="status"><?= $e($flash['message']) ?></div>
            <?php endif; ?>

            <section class="profile-grid">
                <article class="card profile-card">
                    <div class="profile-head">
                        <span class="avatar lg"><?= $e($initials) ?></span>
                        <div>
                            <h2 style="margin-bottom:2px"><?= $e($ownerName) ?></h2>
                            <p style="font-size:12px">Registered Vehicle Owner · <?= $ownerId > 0 ? 'Owner #' . $ownerId : 'Verified Account' ?></p>
                        </div>
                        <span class="chip <?= $statusCls ?>" style="margin-left:auto"><?= $e($statusLabel) ?></span>
                    </div>

                    <div class="detail-grid">
                        <div>
                            <small>Owner ID</small>
                            <strong class="mono"><?= $ownerId > 0 ? '#' . $ownerId : '—' ?></strong>
                        </div>
                        <div>
                            <small>Login Username</small>
                            <strong class="mono"><?= $e($username !== '' ? $username : '—') ?></strong>
                        </div>
                        <div>
                            <small>NIC Number</small>
                            <strong class="mono"><?= $e($ownerNic !== '' ? $ownerNic : '—') ?></strong>
                        </div>
                        <div>
                            <small>Account Status</small>
                            <strong><?= $e($statusLabel) ?></strong>
                        </div>
                        <div>
                            <small>Primary Contact</small>
                            <strong class="mono"><?= $e($phone !== '' ? $phone : '—') ?></strong>
                        </div>
                        <div>
                            <small>Secondary Contact</small>
                            <strong class="mono"><?= $e($phone2 !== '' ? $phone2 : '—') ?></strong>
                        </div>
                        <div class="full">
                            <small>Registered Address</small>
                            <strong><?= $e($address !== '' ? $address : '—') ?></strong>
                        </div>
                    </div>
                </article>

                <article class="card profile-card" style="display:flex;flex-direction:column;gap:16px">
                    <div>
                        <h3 style="margin-bottom:4px">Fleet &amp; Account Summary</h3>
                        <p style="font-size:12px">Live totals linked to your owner record in AASL Taxi Go.</p>
                    </div>

                    <div class="detail-grid">
                        <div>
                            <small>Fleet Vehicles</small>
                            <strong><?= (int) $vehicleStats['total'] ?> total (<?= (int) $vehicleStats['active'] ?> active)</strong>
                        </div>
                        <div>
                            <small>Fleet Drivers</small>
                            <strong><?= (int) $driverStats['total'] ?> total (<?= (int) $driverStats['active'] ?> active)</strong>
                        </div>
                        <div>
                            <small>Monthly Income (<?= $e((string) ($monthlyIncome['current_month_label'] ?? date('F Y'))) ?>)</small>
                            <strong>LKR <?= number_format((float) ($monthlyIncome['current_total'] ?? 0), 2) ?></strong>
                        </div>
                        <div>
                            <small>Total Licence Paid</small>
                            <strong>LKR <?= number_format((float) $paymentStats['paid'], 2) ?></strong>
                        </div>
                    </div>

                    <div style="margin-top:auto;padding-top:14px;border-top:1px solid var(--line);display:flex;flex-direction:column;gap:10px">
                        <p style="font-size:11.5px">To update your NIC, phone number, or address, please contact the ASA Taxi Operations Desk.</p>
                        <div style="display:flex;gap:10px;flex-wrap:wrap">
                            <a href="<?= $e($url($quickPayUrl)) ?>" class="btn btn-yellow" style="padding:0 16px;margin-top:0">Make Payment →</a>
                            <a href="<?= $e($url('/owner/payments')) ?>" class="btn btn-navy" style="padding:0 16px;margin-top:0">Payment History</a>
                            <a href="<?= $e($url('/owner/trips')) ?>" class="btn btn-blue" style="padding:0 16px;margin-top:0">Turn History</a>
                        </div>
                    </div>
                </article>
            </section>
        </main>
    </div>
</div>
<script src="<?= $e($asset('assets/js/operator.js')) ?>" defer></script>
</body>
</html>
