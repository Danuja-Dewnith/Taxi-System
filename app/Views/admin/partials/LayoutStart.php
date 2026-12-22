<?php
/**
 * partials/LayoutStart.php
 * Opens the page: <head>, sidebar, top bar and <main>.
 *
 * Provided by AdminController::render(): $admin, $accessLevel, $pendingApprovals,
 * $csrfToken, $flash, $url, $asset.
 *
 * Set these variables BEFORE requiring this file:
 *   $pageTitle  (string)  browser tab title
 *   $active     (string)  dashboard | monthly-benchmark | monthly-fee | settings | operators | password-resets | sale-approvals
 *   $heading    (string)  title in the top bar
 *   $crumb      (string)  small breadcrumb text
 *   $mainClass  (string)  optional, default "page"
 */
require_once __DIR__ . '/Helpers.php';

$mainClass = $mainClass ?? 'page';
$pendingApprovals = (int) ($pendingApprovals ?? 0);
$accessLevel = strtoupper((string) ($accessLevel ?? ($admin['access_level'] ?? 'ADMIN')));
$adminName = trim((string) ($admin['name'] ?? '')) !== '' ? (string) $admin['name'] : 'Administrator';

$roleLabels = [
    'ADMIN' => 'System Admin',
    'ASA_SUP' => 'ASA Supervisor',
    'DUTY_MANAGER' => 'Duty Manager',
    'SYNC' => 'ERP Sync Officer',
];
$roleLabel = $roleLabels[$accessLevel] ?? $accessLevel;

$initials = '';
foreach (preg_split('/\s+/', $adminName) ?: [] as $part) {
    if ($part !== '' && mb_strlen($initials) < 2) {
        $initials .= mb_strtoupper(mb_substr($part, 0, 1));
    }
}

$nav = [
    'dashboard'         => ['Dashboard',                '/admin/dashboard',         'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z', 0],
    'monthly-benchmark' => ['Monthly Income Benchmark', '/admin/monthly-benchmark', 'M12 2v20M17 6H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6', 0],
];
if (in_array($accessLevel, ['ADMIN', 'ASA_SUP'], true)) {
    $nav['monthly-fee'] = ['Monthly Fee', '/admin/monthly-fee', 'M3 5h18a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2zM1 10h22', 0];
    $nav['settings'] = ['Settings', '/admin/settings', 'M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6', 0];
}
$nav['operators'] = [$accessLevel === 'ADMIN' ? 'Users' : 'Operators', '/admin/operators', 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8', 0];
if (in_array($accessLevel, ['ADMIN', 'ASA_SUP'], true)) {
    $nav['password-resets'] = ['Reset Passwords', '/admin/password-resets', 'M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4', 0];
}
$nav['sale-approvals'] = ['Sale Approvals', '/admin/sale-approvals', 'M9 12l2 2 4-4M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z', $pendingApprovals];
$flashType = is_array($flash ?? null) ? (string) ($flash['type'] ?? 'info') : '';
$flashText = is_array($flash ?? null) ? (string) ($flash['message'] ?? '') : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> — AASL Taxi Go</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e($asset('assets/css/Admin.css')) ?>">
</head>
<body>
<div class="app">

  <aside class="sidebar">
    <div class="brand">
      <div class="brand-logo">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#14213D" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h18M5 21V9l7-5 7 5v12M9 21v-6h6v6"/></svg>
      </div>
      <div class="brand-text"><strong>AASL Taxi Go</strong><span><?= e($roleLabel) ?></span></div>
    </div>

    <nav class="nav">
      <?php foreach ($nav as $key => [$label, $href, $icon, $badge]): ?>
        <a href="<?= e($url($href)) ?>"<?= $key === $active ? ' class="active"' : '' ?>>
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?= e($icon) ?>"/></svg>
          <span class="label"><?= e($label) ?></span>
          <?php if ($badge > 0 && $key !== $active): ?>
            <span class="nav-badge"><?= (int) $badge ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>

    <form class="logout" method="post" action="<?= e($url('/logout')) ?>">
      <input type="hidden" name="_token" value="<?= e($csrfToken ?? '') ?>">
      <button type="submit" class="logout-btn">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
        <span>Logout</span>
      </button>
    </form>
  </aside>

  <div class="main-col">
    <header class="topbar">
      <div class="title">
        <h1><?= e($heading) ?></h1>
        <span class="crumb"><?= e($crumb) ?></span>
      </div>
      <div class="user">
        <div class="avatar"><?= e($initials !== '' ? $initials : 'AD') ?></div>
        <div class="user-text"><strong><?= e($adminName) ?></strong><span><?= e($accessLevel) ?></span></div>
      </div>
    </header>

    <main class="<?= e($mainClass) ?>">
      <?php if ($flashText !== ''): ?>
        <div class="flash flash-<?= e(in_array($flashType, ['error', 'success', 'info'], true) ? $flashType : 'info') ?>" role="<?= $flashType === 'error' ? 'alert' : 'status' ?>"><?= e($flashText) ?></div>
      <?php endif; ?>
