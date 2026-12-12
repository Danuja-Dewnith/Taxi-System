<?php
/**
 * Mobile driver profile (/driver/profile).
 *
 * @var callable $e
 * @var callable $url
 * @var string $csrfToken
 * @var array<string, mixed> $sessionUser
 * @var array<string, mixed>|null $driver
 */

use App\Services\MobileUi as UI;

$title = 'My Profile';
$barIcon = 'user';
$active = 'profile';
$barAction = '<span class="tag success">Verified Driver</span>';

$fullName = (string) ($driver['name'] ?? $sessionUser['name'] ?? 'Driver');
$driverId = (string) ($driver['driver_id'] ?? $sessionUser['driver_id'] ?? '');
$phone = (string) ($driver['contact'] ?? $sessionUser['phone'] ?? '');
$phoneNice = preg_replace('/^0(\d{2})(\d{3})(\d{4})$/', '+94 $1 $2 $3', $phone) ?? $phone;
$nic = (string) ($driver['nic_number'] ?? $sessionUser['nic'] ?? '');

$row = static function (string $href, string $icon, string $label, string $extra = '') use ($e): string {
    return '<a class="row-link" href="' . $e($href) . '" data-soon>' . UI::icon($icon)
        . '<span class="grow">' . $e($label) . '</span>'
        . ($extra !== '' ? '<small>' . $e($extra) . '</small>' : '')
        . UI::icon('chevron') . '</a>';
};
require __DIR__ . '/partials/top.php';
?>
<section class="panel who">
  <span class="avatar dark big"><?= $e(UI::initials($fullName)) ?></span>
  <div>
    <h3><?= $e($fullName) ?></h3>
    <span class="mono"><?= $e($phoneNice !== '' ? $phoneNice : '—') ?></span><br>
    <small><?= $e($nic !== '' ? 'NIC: ' . $nic . ' · ' : '') ?>ID: <?= $e($driverId) ?></small>
  </div>
</section>

<h4>ACCOUNT</h4>
<nav class="list">
  <?= $row('#personal', 'user', 'Personal Information') ?>
  <?= $row('#contact', 'phone', 'Contact Information') ?>
  <?= $row('#password', 'lock', 'Change Password') ?>
</nav>

<h4>PREFERENCES</h4>
<nav class="list">
  <label class="row-link" for="notify">
    <?= UI::icon('bell') ?><span class="grow">Notifications</span>
    <input type="checkbox" id="notify" data-pref="notify" checked>
  </label>
  <?= $row('#language', 'globe', 'Language', 'English') ?>
</nav>

<h4>SUPPORT</h4>
<nav class="list">
  <?= $row('#help', 'help', 'Help & Support') ?>
  <?= $row('#contact-us', 'chat', 'Contact Us') ?>
  <?= $row('#privacy', 'shield', 'Privacy Policy') ?>
  <?= $row('#terms', 'file', 'Terms and Conditions') ?>
</nav>

<form method="post" action="<?= $e($url('/logout')) ?>">
  <input type="hidden" name="_token" value="<?= $e($csrfToken ?? '') ?>">
  <button class="btn danger block" type="submit"><?= UI::icon('logout') ?> Logout</button>
</form>
<?php require __DIR__ . '/partials/bottom.php'; ?>
