<?php
/**
 * Admin Settings page (`settings` table: id, parameter, value).
 * Matches the layout of `operators.php`, `password_resets.php`, and `monthly_benchmark.php`.
 *
 * @var array<int, array<string, mixed>> $rows
 * @var array<string, array{
 *     label: string,
 *     group: string,
 *     unit: string,
 *     type: string,
 *     min: float,
 *     max: float,
 *     default: string,
 *     help: string
 * }> $definitions
 * @var array<int, array<string, mixed>> $history
 * @var bool $showModal
 * @var array{parameter: string, value: string} $form
 * @var string $formError
 * @var string|null $dbError
 * @var string $csrfToken
 * @var string $cspNonce
 * @var callable $url
 * @var callable $asset
 */
require_once __DIR__ . '/partials/Helpers.php';

$rows = is_array($rows ?? null) ? $rows : [];
$definitions = is_array($definitions ?? null) ? $definitions : [];
$history = is_array($history ?? null) ? $history : [];
$showModal = !empty($showModal);
$form = is_array($form ?? null) ? $form : ['parameter' => '', 'value' => ''];
$formError = (string) ($formError ?? '');

$pageTitle = 'Settings';
$active    = 'settings';
$heading   = 'Settings';
$crumb     = 'Admin / Settings';
$mainClass = 'page gap-20';

$builtInCount = 0;
foreach ($rows as $r) {
    if (isset($definitions[(string) ($r['parameter'] ?? '')])) {
        $builtInCount++;
    }
}
$customCount = count($rows) - $builtInCount;

require __DIR__ . '/partials/LayoutStart.php';
?>
      <div class="row-wrap" style="align-items:flex-start">
        <div style="flex:1 1 360px">
          <h2 class="page-title">System settings</h2>
          <p class="page-sub" style="max-width:680px">Manage all parameters stored in the <code>settings</code> table (extra drop rate, extra KM rate, F3 surcharge, bill limits, and custom parameters). Saved changes take effect immediately.</p>
        </div>
        <div class="actions">
          <a class="btn btn-primary" href="<?= e($url('/admin/settings/create')) ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>Add parameter
          </a>
        </div>
      </div>

      <?php if (!empty($dbError)): ?>
        <div class="flash flash-error" role="alert"><?= e($dbError) ?></div>
      <?php endif; ?>

      <section class="card table-card">
        <div class="card-head">
          <div class="grow">
            <h3 class="card-title">All parameters</h3>
            <span class="card-sub"><?= count($rows) ?> total · <?= $builtInCount ?> built-in, <?= $customCount ?> custom</span>
          </div>
          <label for="sq" class="sr-only">Search parameters</label>
          <input class="input sm" id="sq" type="search" placeholder="Search parameter or value..." style="width:260px;max-width:100%">
          <label for="st" class="sr-only">Filter by type</label>
          <select class="select sm" id="st">
            <option value="">All types</option>
            <option value="Built-in">Built-in</option>
            <option value="Custom">Custom</option>
          </select>
        </div>

        <div class="scroll-x">
          <table id="settings-table">
            <thead>
              <tr>
                <th style="width:72px">ID</th>
                <th>Parameter</th>
                <th>Type</th>
                <th style="width:240px">Value</th>
                <th class="right">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($rows === []): ?>
                <tr><td colspan="5" class="empty">No parameters found. Click <strong>Add parameter</strong> to create one.</td></tr>
              <?php endif; ?>
              <?php foreach ($rows as $row):
                  $id = (int) ($row['id'] ?? 0);
                  $param = (string) ($row['parameter'] ?? '');
                  $val = (string) ($row['value'] ?? '');
                  $meta = $definitions[$param] ?? null;
                  $isBuiltIn = $meta !== null;
                  $typeLabel = $isBuiltIn ? 'Built-in' : 'Custom';
                  $inputMode = $isBuiltIn ? ($meta['type'] === 'int' ? 'numeric' : 'decimal') : 'text';
                  $formId = 'sf-' . $id;
              ?>
                <tr data-type="<?= e($typeLabel) ?>" data-search="<?= e(strtolower($param . ' ' . $val . ' ' . ($meta['label'] ?? ''))) ?>">
                  <td class="muted nowrap"><strong>#<?= $id ?></strong></td>
                  <td>
                    <code style="font-size:13px;font-weight:700;background:var(--page-bg);padding:2px 8px;border-radius:6px"><?= e($param) ?></code>
                    <?php if ($isBuiltIn): ?>
                      <div class="card-sub" style="margin-top:4px"><?= e($meta['label']) ?> (<?= e($meta['unit']) ?>)</div>
                    <?php else: ?>
                      <div class="card-sub" style="margin-top:4px">Custom parameter</div>
                    <?php endif; ?>
                  </td>
                  <td><?= $isBuiltIn ? chip('Built-in', 'blue') : chip('Custom', 'purple') ?></td>
                  <td>
                    <input class="input sm" form="<?= e($formId) ?>" name="value" type="text"
                           inputmode="<?= e($inputMode) ?>" maxlength="255"
                           value="<?= e($val) ?>" aria-label="Value for <?= e($param) ?>"
                           style="width:100%;max-width:220px;height:34px" required>
                  </td>
                  <td class="right nowrap">
                    <form id="<?= e($formId) ?>" action="<?= e($url('/admin/settings/update')) ?>" method="post" class="inline-form">
                      <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                      <input type="hidden" name="id" value="<?= $id ?>">
                      <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </form>
                    <?php if (!$isBuiltIn): ?>
                      <form action="<?= e($url('/admin/settings/delete')) ?>" method="post" class="inline-form" style="margin-left:6px">
                        <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <button type="submit"
                                data-confirm="Delete custom parameter <?= e($param) ?>?"
                                class="btn btn-outline btn-sm btn-danger">Delete</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
      <p class="card-sub">
        Built-in billing parameters are protected from deletion because PAX billing relies on them; you can update their values anytime. Custom parameters can be added, updated, or deleted freely.
      </p>

      <section class="card table-card">
        <h3 class="card-title" style="margin-bottom:4px">Change history</h3>
        <span class="card-sub">Latest additions, updates, and deletions in <code>settings</code></span>
        <?php if ($history === []): ?>
          <div class="empty">No changes have been recorded yet.</div>
        <?php else: ?>
          <div class="scroll-x" style="margin-top:8px">
            <table>
              <thead><tr><th>When</th><th>Action</th><th>Change</th><th>Updated by</th></tr></thead>
              <tbody>
                <?php foreach ($history as $h):
                    $act = strtoupper(trim((string) ($h['action_type'] ?? 'UPDATE')));
                    $actChip = $act === 'CREATE' ? chip('Added', 'green')
                        : ($act === 'DELETE' ? chip('Deleted', 'yellow') : chip('Updated', 'blue'));
                ?>
                  <tr>
                    <td class="muted nowrap"><?= e(fmt_dt($h['created_at'] ?? '')) ?></td>
                    <td><?= $actChip ?></td>
                    <td><?= e($h['description'] ?? '') ?></td>
                    <td><?= e($h['actor_username'] ?? '') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>

<?php if ($showModal): ?>
      <div class="modal-backdrop">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="dlg-setting">
          <div class="modal-head">
            <div class="grow">
              <h2 id="dlg-setting">Add new parameter</h2>
              <p>Add a new key/value entry to the <code>settings</code> table.</p>
            </div>
            <a class="modal-close" href="<?= e($url('/admin/settings')) ?>" aria-label="Close">&times;</a>
          </div>

          <form action="<?= e($url('/admin/settings/create')) ?>" method="post">
            <input type="hidden" name="_token" value="<?= e($csrfToken) ?>">
            <div class="modal-body">
              <div class="field">
                <label for="param_name">Parameter name <span class="req">*</span></label>
                <input class="input" id="param_name" name="parameter" type="text"
                       minlength="2" maxlength="100" pattern="[a-zA-Z][a-zA-Z0-9_]{1,99}"
                       value="<?= e($form['parameter']) ?>" placeholder="e.g. waiting_charge_rate" required>
                <span class="hint">2 to 100 letters, digits, or underscores (saved in lowercase snake_case).</span>
              </div>
              <div class="field">
                <label for="param_value">Value <span class="req">*</span></label>
                <input class="input" id="param_value" name="value" type="text"
                       maxlength="255" value="<?= e($form['value']) ?>" placeholder="e.g. 250.00" required>
                <span class="hint">Numeric rate, limit, or text value (up to 255 characters).</span>
              </div>
              <?php if ($formError !== ''): ?>
                <div class="alert alert-error" role="alert"><?= e($formError) ?></div>
              <?php endif; ?>
            </div>
            <div class="modal-foot">
              <a class="btn btn-outline" href="<?= e($url('/admin/settings')) ?>">Cancel</a>
              <button type="submit" class="btn btn-primary">Add parameter</button>
            </div>
          </form>
        </div>
      </div>
<?php endif; ?>

<script nonce="<?= e($cspNonce ?? '') ?>">
  (function () {
    var sq = document.getElementById('sq');
    var st = document.getElementById('st');
    var rows = document.querySelectorAll('#settings-table tbody tr[data-type]');
    function apply() {
      var text = sq ? sq.value.trim().toLowerCase() : '';
      var type = st ? st.value : '';
      rows.forEach(function (tr) {
        var hay = tr.getAttribute('data-search') || tr.textContent.toLowerCase();
        var okText = !text || hay.indexOf(text) !== -1;
        var okType = !type || tr.getAttribute('data-type') === type;
        tr.style.display = (okText && okType) ? '' : 'none';
      });
    }
    if (sq) sq.addEventListener('input', apply);
    if (st) st.addEventListener('change', apply);

    document.addEventListener('click', function (ev) {
      var btn = ev.target instanceof Element ? ev.target.closest('button[data-confirm]') : null;
      if (btn && !window.confirm(btn.getAttribute('data-confirm'))) {
        ev.preventDefault();
      }
    });
  })();
</script>
<?php require __DIR__ . '/partials/LayoutEnd.php'; ?>
