<?php
/**
 * Staff Users / Operators list + "Add user" modal (Service Number provisioning).
 *
 * @var array<int, array<string, mixed>> $operators
 * @var array{name: string, service_no: string, level?: string}|null $created
 * @var bool $showModal
 * @var array{full_name: string, service_no: string, level: string} $form
 * @var string $formError
 * @var bool $canManage
 * @var array<int, string> $allowedLevels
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
$allowedLevels = $allowedLevels ?? ['ASA_USER'];
$currentUserId = (int) ($currentUserId ?? 0);

$pageTitle = $isFullUserAdmin ? 'Users' : 'Operators';
$active    = 'operators';
$heading   = $isFullUserAdmin ? 'Users' : 'Operators';
$crumb     = $isFullUserAdmin ? 'Admin / Users' : 'Admin / Operators';
$mainClass = 'page gap-20';

$activeCount = 0;
foreach ($operators as $o) {
    if ((int) ($o['is_active'] ?? 0) === 1) {
        $activeCount++;
    }
}
$inactiveCount = count($operators) - $activeCount;

require __DIR__ . '/partials/LayoutStart.php';
?>
      <div class="row-wrap" style="align-items:flex-start">
        <div style="flex:1 1 360px">
          <h2 class="page-title"><?= $isFullUserAdmin ? 'Staff users' : 'Operators' ?></h2>
          <p class="page-sub" style="max-width:660px">
            <?php if ($isFullUserAdmin): ?>
              Manage all staff accounts (ASA Users, Supervisors, Duty Managers, Sync Officers, and Admins). New users start with their Service Number as both username and password and must change them on first sign-in.
            <?php else: ?>
              People who issue passenger bills at the counter. New operators start with their Service Number as both username and password and must change them on first sign-in.
            <?php endif; ?>
          </p>
        </div>
        <?php if ($canManage): ?>
          <div class="actions">
            <a class="btn btn-outline" href="<?= e($url('/admin/password-resets')) ?>">Reset Passwords</a>
            <a class="btn btn-primary" href="<?= e($url('/admin/operators/create')) ?>">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><?= $isFullUserAdmin ? 'Add user' : 'Add operator' ?>
            </a>
          </div>
        <?php endif; ?>
      </div>

      <?php if (!empty($dbError)): ?>
        <div class="flash flash-error" role="alert"><?= e($dbError) ?></div>
      <?php endif; ?>

      <?php if ($created): ?>
        <div class="alert-success" role="status">
          <span>
            User <strong><?= e($created['name'] ?? '') ?></strong>
            <?= !empty($created['level']) ? '(' . e($created['level']) . ')' : '' ?>
            was created. Initial username &amp; password (Service No):
          </span>
          <code><?= e($created['service_no'] ?? '') ?></code>
          <span style="font-size:13px">They will be prompted to set a personal username and new password on first login.</span>
        </div>
      <?php endif; ?>

      <section class="card table-card">
        <div class="card-head">
          <div class="grow">
            <h3 class="card-title"><?= $isFullUserAdmin ? 'All staff users' : 'All operators' ?></h3>
            <span class="card-sub"><?= (int) $activeCount ?> active, <?= (int) $inactiveCount ?> inactive</span>
          </div>
          <label for="q" class="sr-only">Search users</label>
          <input class="input sm" id="q" type="search" placeholder="Search service no, name, username..." style="width:260px;max-width:100%">
          <?php if ($isFullUserAdmin): ?>
            <label for="rl" class="sr-only">Filter by role</label>
            <select class="select sm" id="rl">
              <option value="">All roles</option>
              <?php foreach ($allowedLevels as $opt): ?>
                <option value="<?= e($opt) ?>"><?= e($opt) ?></option>
              <?php endforeach; ?>
            </select>
          <?php endif; ?>
          <label for="st" class="sr-only">Filter by status</label>
          <select class="select sm" id="st">
            <option value="">All statuses</option>
            <option value="Active">Active</option>
            <option value="Inactive">Inactive</option>
          </select>
        </div>

        <div class="scroll-x">
          <table id="operators-table">
            <thead><tr><th>Service No</th><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th>Last login</th><?php if ($canManage): ?><th class="right">Actions</th><?php endif; ?></tr></thead>
            <tbody>
              <?php if ($operators === []): ?>
                <tr><td colspan="<?= $canManage ? 7 : 6 ?>" class="empty">No user accounts found.</td></tr>
              <?php endif; ?>
              <?php foreach ($operators as $o):
                  $isActive = (int) ($o['is_active'] ?? 0) === 1;
                  $statusText = $isActive ? 'Active' : 'Inactive';
                  $uid = (int) ($o['user_id'] ?? 0);
                  $isSelf = $uid > 0 && $uid === $currentUserId;
                  $serviceNo = trim((string) ($o['service_no'] ?? ''));
                  $roleCode = strtoupper(trim((string) ($o['access_level'] ?? '')));
                  $mustChange = (int) ($o['must_change_credentials'] ?? 0) === 1;
              ?>
                <tr data-status="<?= e($statusText) ?>" data-role="<?= e($roleCode) ?>">
                  <td class="mono"><?= $serviceNo !== '' ? '<strong>' . e($serviceNo) . '</strong>' : '<span class="muted">—</span>' ?></td>
                  <td>
                    <strong><?= e($o['name'] ?? '') ?></strong>
                    <?php if ($isSelf): ?><span class="muted" style="font-size:12px"> (You)</span><?php endif; ?>
                    <?php if ($mustChange): ?>
                      <div><?= chip('First login pending', 'yellow') ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="muted"><?= e($o['username'] ?? '') ?></td>
                  <td><?= role_chip($roleCode) ?></td>
                  <td><?= chip($statusText, $isActive ? 'green' : 'grey') ?></td>
                  <td class="muted"><?= e(!empty($o['last_login']) ? fmt_dt($o['last_login']) : 'Never') ?></td>
                  <?php if ($canManage): ?>
                    <td class="right nowrap">
                      <?php if ($isSelf): ?>
                        <span class="muted" style="font-size:12px">Signed in</span>
                      <?php else: ?>
                        <form action="<?= e($url('/admin/operators/action')) ?>" method="post" class="inline-form">
                          <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                          <input type="hidden" name="user_id" value="<?= $uid ?>">
                          <?php if ($isActive): ?>
                            <button type="submit" name="action" value="deactivate" data-confirm="Deactivate <?= e($o['username'] ?? '') ?>? They will be signed out on their next click." class="btn btn-outline btn-sm btn-danger">Deactivate</button>
                          <?php else: ?>
                            <button type="submit" name="action" value="activate" class="btn btn-outline btn-sm btn-success">Activate</button>
                          <?php endif; ?>
                        </form>
                      <?php endif; ?>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
      <p class="card-sub">
        Accounts are deactivated rather than deleted to preserve billing and approval history. To reset a forgotten password back to a user's Service Number, use the <a href="<?= e($url('/admin/password-resets')) ?>">Reset Passwords</a> page.
      </p>

<?php if ($showModal && $canManage): ?>
      <div class="modal-backdrop">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="dlg">
          <div class="modal-head">
            <div class="grow">
              <h2 id="dlg"><?= $isFullUserAdmin ? 'Add staff user' : 'Add operator' ?></h2>
              <p>The Service Number is saved as both the initial username and password. The user must change them on first sign-in.</p>
            </div>
            <a class="modal-close" href="<?= e($url('/admin/operators')) ?>" aria-label="Close">&times;</a>
          </div>

          <form action="<?= e($url('/admin/operators')) ?>" method="post">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <div class="modal-body">
              <div class="field">
                <label for="nm">Full name <span class="req">*</span></label>
                <input class="input" id="nm" name="full_name" type="text" maxlength="150" value="<?= e($form['full_name']) ?>" required>
              </div>
              <div class="field">
                <label for="sn">Service number <span class="req">*</span></label>
                <input class="input" id="sn" name="service_no" type="text" minlength="4" maxlength="50" pattern="[A-Za-z0-9._-]{4,50}" value="<?= e($form['service_no']) ?>" placeholder="e.g. SVC1024" required>
                <span class="hint">4 to 50 letters, digits, or . _ - (used as initial username &amp; password).</span>
              </div>
              <div class="field">
                <label for="lv">Role / Access level <span class="req">*</span></label>
                <select class="select" id="lv" name="level">
                  <?php foreach ($allowedLevels as $opt): ?>
                    <option value="<?= e($opt) ?>"<?= $form['level'] === $opt ? ' selected' : '' ?>><?= e(role_option_label($opt)) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <?php if ($formError !== ''): ?>
                <div class="alert alert-error" role="alert"><?= e($formError) ?></div>
              <?php endif; ?>
            </div>
            <div class="modal-foot">
              <a class="btn btn-outline" href="<?= e($url('/admin/operators')) ?>">Cancel</a>
              <button type="submit" class="btn btn-primary"><?= $isFullUserAdmin ? 'Create user' : 'Create operator' ?></button>
            </div>
          </form>
        </div>
      </div>
<?php endif; ?>

<script nonce="<?= e($cspNonce ?? '') ?>">
  (function () {
    var q = document.getElementById('q');
    var st = document.getElementById('st');
    var rl = document.getElementById('rl');
    var rows = document.querySelectorAll('#operators-table tbody tr[data-status]');
    function apply() {
      var text = q.value.trim().toLowerCase();
      var status = st.value;
      var role = rl ? rl.value : '';
      rows.forEach(function (tr) {
        var okText = tr.textContent.toLowerCase().indexOf(text) !== -1;
        var okStatus = !status || tr.getAttribute('data-status') === status;
        var okRole = !role || tr.getAttribute('data-role') === role;
        tr.style.display = (okText && okStatus && okRole) ? '' : 'none';
      });
    }
    q.addEventListener('input', apply);
    st.addEventListener('change', apply);
    if (rl) rl.addEventListener('change', apply);

    document.addEventListener('click', function (ev) {
      var btn = ev.target instanceof Element ? ev.target.closest('button[data-confirm]') : null;
      if (btn && !window.confirm(btn.getAttribute('data-confirm'))) {
        ev.preventDefault();
      }
    });
  })();
</script>
<?php require __DIR__ . '/partials/LayoutEnd.php'; ?>
