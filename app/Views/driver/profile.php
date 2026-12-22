<?php
/**
 * Driver Desktop Profile page (/driver/profile).
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfToken
 * @var array{type: string, message: string}|null $flash
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $driver
 * @var array<string, mixed>|null $vehicle
 * @var array<string, mixed>|null $owner
 * @var string $driverName
 * @var string $initials
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$url = $url ?? static fn(string $path = '/'): string => $path;
$asset = $asset ?? static fn(string $path): string => '/' . ltrim($path, '/');
$csrfToken = $csrfToken ?? '';
$flash = $flash ?? null;
$activeNav = 'profile';

$driverId = (int) ($driver['driver_id'] ?? $sessionUser['driver_id'] ?? 0);
$username = (string) ($sessionUser['username'] ?? '');
$nic = \Core\Security::displayNic($driver['nic_number'] ?? ($sessionUser['nic'] ?? null), '');
$phone = (string) ($driver['contact'] ?? $sessionUser['phone'] ?? '');
$phone2 = (string) ($driver['contact2'] ?? '');
$address = trim((string) ($driver['address'] ?? ''));

$rawStatus = strtolower(trim((string) ($driver['status'] ?? 'active')));
$statusLabel = $rawStatus === 'suspended' ? 'Suspended' : ($rawStatus === 'inactive' ? 'Inactive' : 'Active');
$statusCls = $rawStatus === 'suspended' ? 'off' : ($rawStatus === 'inactive' ? 'muted' : 'done');

$hasVehicle = is_array($vehicle) && !empty($vehicle['registration_no']);
$expRaw = $hasVehicle ? trim((string) ($vehicle['expiry_date'] ?? '')) : '';
$expNice = $expRaw !== '' && strtotime($expRaw) !== false ? date('d M Y', strtotime($expRaw)) : '—';
$vehRawStatus = $hasVehicle ? strtolower(trim((string) ($vehicle['status'] ?? 'active'))) : '';
$vehStatusLabel = $vehRawStatus === 'suspended' ? 'Suspended' : ($vehRawStatus === 'inactive' ? 'Inactive' : ($hasVehicle ? 'Active' : 'Unassigned'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $e($pageTitle ?? 'My Profile · Driver Portal') ?></title>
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
                <a href="<?= $e($url('/driver/dashboard')) ?>" class="link">← Back to Dashboard</a>
                <div class="user-chip">
                    <span class="avatar"><?= $e($initials) ?></span>
                    <div><strong><?= $e($driverName) ?></strong><small>Taxi Driver</small></div>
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
                            <h2 style="margin-bottom:2px"><?= $e($driverName) ?></h2>
                            <p style="font-size:12px">Registered Taxi Driver · <?= $driverId > 0 ? 'Driver #' . $driverId : 'Verified Account' ?></p>
                        </div>
                        <span class="chip <?= $statusCls ?>" style="margin-left:auto"><?= $e($statusLabel) ?></span>
                    </div>

                    <div class="detail-grid">
                        <div>
                            <small>Driver ID</small>
                            <strong class="mono"><?= $driverId > 0 ? '#' . $driverId : '—' ?></strong>
                        </div>
                        <div>
                            <small>Login Username</small>
                            <strong class="mono"><?= $e($username !== '' ? $username : '—') ?></strong>
                        </div>
                        <div>
                            <small>NIC Number</small>
                            <strong class="mono"><?= $e($nic !== '' ? $nic : '—') ?></strong>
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
                        <h3 style="margin-bottom:4px">Assigned Vehicle &amp; Fleet Owner</h3>
                        <p style="font-size:12px">Current vehicle allocation and owner record linked to your driver account.</p>
                    </div>

                    <div class="detail-grid">
                        <div>
                            <small>Vehicle Registration</small>
                            <strong>
                                <?php if ($hasVehicle): ?>
                                    <span class="plate-pill"><?= $e((string) $vehicle['registration_no']) ?></span>
                                <?php else: ?>
                                    Unassigned
                                <?php endif; ?>
                            </strong>
                        </div>
                        <div>
                            <small>Type &amp; Capacity</small>
                            <strong>
                                <?php if ($hasVehicle): ?>
                                    <?= $e((string) ($vehicle['vehicle_type'] ?? 'Taxi')) ?><?= !empty($vehicle['capacity']) ? ' · ' . $e((string) $vehicle['capacity']) : '' ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </strong>
                        </div>
                        <div>
                            <small>Assigned Turn</small>
                            <strong><?= $e($hasVehicle && !empty($vehicle['turn_name']) ? (string) $vehicle['turn_name'] : 'Not Assigned') ?></strong>
                        </div>
                        <div>
                            <small>Vehicle Status</small>
                            <strong><?= $e($vehStatusLabel) ?></strong>
                        </div>
                        <div>
                            <small>A/C &amp; Area</small>
                            <strong>
                                <?php if ($hasVehicle): ?>
                                    <?= $e((string) ($vehicle['actype'] ?? '—')) ?><?= !empty($vehicle['area']) ? ' · Area ' . $e((string) $vehicle['area']) : '' ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </strong>
                        </div>
                        <div>
                            <small>Licence Expiry</small>
                            <strong><?= $e($expNice) ?></strong>
                        </div>
                        <div>
                            <small>Fleet Owner</small>
                            <strong><?= $e(is_array($owner) && !empty($owner['name']) ? (string) $owner['name'] : '—') ?></strong>
                        </div>
                        <div>
                            <small>Owner Contact</small>
                            <strong class="mono"><?= $e(is_array($owner) && !empty($owner['contact']) ? (string) $owner['contact'] : '—') ?></strong>
                        </div>
                    </div>

                    <div style="margin-top:auto;padding-top:14px;border-top:1px solid var(--line);display:flex;flex-direction:column;gap:10px">
                        <p style="font-size:11.5px">To update your personal details or vehicle assignment, please contact your fleet owner or the ASA Taxi Operations Desk.</p>
                        <div style="display:flex;gap:10px;flex-wrap:wrap">
                            <a href="<?= $e($url('/driver/trips')) ?>" class="btn btn-yellow" style="padding:0 16px;margin-top:0">Trip History →</a>
                            <a href="<?= $e($url('/driver/dashboard')) ?>" class="btn btn-blue" style="padding:0 16px;margin-top:0">Dashboard</a>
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
