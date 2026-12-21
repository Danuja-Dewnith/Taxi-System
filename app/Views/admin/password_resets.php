<?php
/**
 * Dedicated Admin Password Reset page (/admin/password-resets).
 * Resets a staff user's password back to their Service Number and forces a change on next sign-in.
 *
 * @var array<int, array<string, mixed>> $operators
 * @var array<int, array<string, mixed>> $recentResets
 * @var bool $isFullUserAdmin
 * @var int $currentUserId
 * @var string|null $dbError
 * @var string $csrfToken
 * @var string $cspNonce
 * @var callable $url
 * @var callable $asset
 */
require_once __DIR__ . '/partials/Helpers.php';

$isFullUserAdmin = !empty($isFullUserAdmin);
$currentUserId = (int) ($currentUserId ?? 0);

$pageTitle = 'Reset passwords';
$active    = 'password-resets';
$heading   = 'Reset Passwords';
$crumb     = 'Admin / Reset Passwords';
$mainClass = 'page gap-20';

$pendingCount = 0;
$missingServiceCount = 0;
foreach ($operators as $o) {
    if ((int) ($o['must_change_credentials'] ?? 0) === 1) {
        $pendingCount++;
    }
    if (trim((string) ($o['service_no'] ?? '')) === '') {
        $missingServiceCount++;
    }
}

require __DIR__ . '/partials/LayoutStart.php';
?>
      <div class="row-wrap" style="align-items:flex-start">
        <div style="flex:1 1 360px">
          <h2 class="page-title"><?= $isFullUserAdmin ? 'Reset user passwords' : 'Reset operator passwords' ?></h2>
          <p class="page-sub" style="max-width:680px">When a user forgets their password, reset it back to their <strong>Service Number</strong> here. Their active session ends immediately and they will be required to set a new password on their next sign-in.</p>
        </div>
        <a class="btn btn-outline" href="<?= e($url('/admin/operators')) ?>"><?= $isFullUserAdmin ? 'Manage Users' : 'Manage Operators' ?></a>
      </div>

      <?php if (!empty($dbError)): ?>
        <div class="flash flash-error" role="alert"><?= e($dbError) ?></div>
      <?php endif; ?>

      <section class="note-yellow">
        <strong>How reset works:</strong> clicking <strong>Reset to Service No</strong> sets the user's password to their Service Number and turns on first-login setup. They can sign in using either their username or Service Number, with their Service Number as the temporary password.
      </section>

      <section class="card table-card">
        <div class="card-head">
          <div class="grow">
            <h3 class="card-title"><?= $isFullUserAdmin ? 'Staff accounts' : 'Operator accounts' ?></h3>
            <span class="card-sub">
              <?= count($operators) ?> total<?= $pendingCount > 0 ? ', ' . $pendingCount . ' awaiting password setup' : '' ?><?= $missingServiceCount > 0 ? ', ' . $missingServiceCount . ' missing service no' : '' ?>
            </span>
          </div>
          <label for="rq" class="sr-only">Search accounts</label>
          <input class="input sm" id="rq" type="search" placeholder="Search service no, name, username..." style="width:280px;max-width:100%">
        </div>

        <div class="scroll-x">
          <table id="reset-table">
            <thead>
              <tr>
                <th>Service No</th>
                <th>Name</th>
                <th>Username</th>
                <th>Role</th>
                <th>Account</th>
                <th>Credential State</th>
                <th class="right">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($operators === []): ?>
                <tr><td colspan="7" class="empty">No user accounts found.</td></tr>
              <?php endif; ?>
              <?php foreach ($operators as $o):
                  $uid = (int) ($o['user_id'] ?? 0);
                  $isSelf = $uid > 0 && $uid === $currentUserId;
                  $serviceNo = trim((string) ($o['service_no'] ?? ''));
                  $isActive = (int) ($o['is_active'] ?? 0) === 1;
                  $mustChange = (int) ($o['must_change_credentials'] ?? 0) === 1;
                  $roleCode = strtoupper(trim((string) ($o['access_level'] ?? '')));
              ?>
                <tr data-row>
                  <td class="mono"><?= $serviceNo !== '' ? '<strong>' . e($serviceNo) . '</strong>' : '<span class="muted">Not set</span>' ?></td>
                  <td>
                    <strong><?= e($o['name'] ?? '') ?></strong>
                    <?php if ($isSelf): ?><span class="muted" style="font-size:12px"> (You)</span><?php endif; ?>
                  </td>
                  <td class="muted"><?= e($o['username'] ?? '') ?></td>
                  <td><?= role_chip($roleCode) ?></td>
                  <td><?= chip($isActive ? 'Active' : 'Inactive', $isActive ? 'green' : 'grey') ?></td>
                  <td><?= $mustChange ? chip('Must change on login', 'yellow') : chip('Configured', 'grey') ?></td>
                  <td class="right nowrap">
                    <?php if ($isSelf): ?>
                      <span class="muted" style="font-size:12px">Signed in</span>
                    <?php elseif ($serviceNo !== ''): ?>
                      <form action="<?= e($url('/admin/password-resets/reset')) ?>" method="post" class="inline-form">
                        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="user_id" value="<?= $uid ?>">
                        <button type="submit"
                                data-confirm="Reset password for <?= e($o['username'] ?? '') ?> back to Service Number <?= e($serviceNo) ?>? They will be signed out and required to set a new password on next login."
                                class="btn btn-primary btn-sm">
                          Reset to Service No
                        </button>
                      </form>
                    <?php else: ?>
                      <form action="<?= e($url('/admin/password-resets/service-no')) ?>" method="post" class="inline-form" style="display:inline-flex;gap:6px;align-items:center">
                        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="user_id" value="<?= $uid ?>">
                        <input class="input sm" name="service_no" type="text" minlength="4" maxlength="50" pattern="[A-Za-z0-9._-]{4,50}" placeholder="Set Service No" style="width:140px;height:34px" required>
                        <button type="submit" class="btn btn-outline btn-sm">Save No</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>

      <section class="card table-card">
        <h3 class="card-title" style="margin-bottom:4px">Recent password resets</h3>
        <span class="card-sub">Latest resets recorded in the activity log</span>
        <?php if ($recentResets === []): ?>
          <div class="empty">No password resets have been recorded yet.</div>
        <?php else: ?>
          <div class="scroll-x" style="margin-top:8px">
            <table>
              <thead><tr><th>When</th><th>Details</th><th>Reset by</th></tr></thead>
              <tbody>
                <?php foreach ($recentResets as $log): ?>
                  <tr>
                    <td class="muted nowrap"><?= e(fmt_dt($log['created_at'] ?? '')) ?></td>
                    <td><?= e($log['description'] ?? '') ?></td>
                    <td><?= e($log['actor_username'] ?? '') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>

<script nonce="<?= e($cspNonce ?? '') ?>">
  (function () {
    var q = document.getElementById('rq');
    var rows = document.querySelectorAll('#reset-table tbody tr[data-row]');
    if (q) {
      q.addEventListener('input', function () {
        var text = q.value.trim().toLowerCase();
        rows.forEach(function (tr) {
          tr.style.display = tr.textContent.toLowerCase().indexOf(text) !== -1 ? '' : 'none';
        });
      });
    }

    document.addEventListener('click', function (ev) {
      var btn = ev.target instanceof Element ? ev.target.closest('button[data-confirm]') : null;
      if (btn && !window.confirm(btn.getAttribute('data-confirm'))) {
        ev.preventDefault();
      }
    });
  })();
</script>
<?php require __DIR__ . '/partials/LayoutEnd.php'; ?>
