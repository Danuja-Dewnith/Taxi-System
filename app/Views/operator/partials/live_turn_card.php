<?php
/**
 * Operator Dashboard — Live Turn Vehicle & Special Turn Number card (removable partial).
 *
 * Expects `$liveTurnStatus`, `$e`, `$url`, `$icon` from `app/Views/operator/dashboard.php`.
 */
$lts = is_array($liveTurnStatus ?? null) ? $liveTurnStatus : [];
$currentCycle = (int) ($lts['currentCycle'] ?? 1);
$curVeh = is_array($lts['currentVehicle'] ?? null) ? $lts['currentVehicle'] : null;
$specialNext = is_array($lts['specialNext'] ?? null) ? $lts['specialNext'] : [];
$lastSpecial = is_array($lts['lastSpecialTurn'] ?? null) ? $lts['lastSpecialTurn'] : null;
$onTripCount = (int) ($lts['onTripCount'] ?? 0);
$dashCap = isset($lts['monthlyCap']) && is_numeric($lts['monthlyCap']) ? (float) $lts['monthlyCap'] : null;

$curTurnNo = $curVeh !== null ? trim((string) ($curVeh['turn_no'] ?? '')) : '';
$curPlate = $curVeh !== null ? trim((string) ($curVeh['registration_no'] ?? '')) : '';
$curType = $curVeh !== null ? trim((string) ($curVeh['type_name'] ?? 'Taxi')) : '';
$curCap = $curVeh !== null ? trim((string) ($curVeh['capacity'] ?? '')) : '';
$curAc = $curVeh !== null ? trim((string) ($curVeh['actype'] ?? '')) : '';
$curDriver = $curVeh !== null ? trim((string) ($curVeh['driver_name'] ?? '')) : '';

$lastSpTurn = $lastSpecial !== null ? trim((string) ($lastSpecial['turn_no'] ?? '')) : '';
$lastSpPlate = $lastSpecial !== null ? trim((string) ($lastSpecial['registration_no'] ?? '')) : '';
$lastSpType = $lastSpecial !== null ? trim((string) ($lastSpecial['type_name'] ?? '')) : '';
$lastSpCap = $lastSpecial !== null ? trim((string) ($lastSpecial['capacity'] ?? '')) : '';
$lastSpAc = $lastSpecial !== null ? trim((string) ($lastSpecial['actype'] ?? '')) : '';
$lastSpSrc = $lastSpecial !== null ? (int) ($lastSpecial['src'] ?? 0) : 0;
$lastSpCount = $lastSpecial !== null ? (int) ($lastSpecial['src_count'] ?? 0) : 0;
$lastSpAtRaw = $lastSpecial !== null ? trim((string) ($lastSpecial['recorded_at'] ?? '')) : '';
$lastSpAtTs = $lastSpAtRaw !== '' ? strtotime($lastSpAtRaw) : false;
$lastSpAt = $lastSpAtTs !== false ? date('d M Y, h:i A', $lastSpAtTs) : $lastSpAtRaw;
?>
<section class="card live-turn-card" aria-label="Current turn vehicle and special turn number">
    <!-- Left: Current Turn Vehicle (Normal Queue) -->
    <div class="lt-panel lt-current">
        <header class="lt-head">
            <div class="lt-title">
                <span class="tile tone-yellow"><?= $icon('car') ?></span>
                <div>
                    <small class="lt-eyebrow">Current Turn Vehicle</small>
                    <h3>Next in Dispatch Queue</h3>
                </div>
            </div>
            <div class="lt-badges">
                <span class="chip pax">Cycle #<?= $currentCycle ?></span>
                <?php if ($onTripCount > 0): ?>
                    <span class="chip reg"><?= $onTripCount ?> on trip</span>
                <?php endif; ?>
            </div>
        </header>

        <?php if ($curVeh !== null): ?>
            <div class="lt-hero">
                <div class="lt-turn-box">
                    <small>Turn Number</small>
                    <strong class="mono"><?= $e($curTurnNo !== '' ? $curTurnNo : '—') ?></strong>
                </div>
                <div class="lt-veh-meta">
                    <div class="lt-plate-row">
                        <span class="plate-pill"><?= $e($curPlate !== '' ? $curPlate : '—') ?></span>
                        <span class="chip done"><?= $e($curType) ?><?= $curCap !== '' ? ' · ' . $e($curCap) : '' ?></span>
                        <?php if ($curAc !== ''): ?>
                            <span class="chip sale"><?= $e($curAc) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="lt-sub-row">
                        <span><strong>Driver:</strong> <?= $e($curDriver !== '' ? $curDriver : '—') ?></span>
                        <?php if ($dashCap !== null && isset($curVeh['remaining_cap'])): ?>
                            <span><strong>Cap Left:</strong> LKR <?= number_format((float) $curVeh['remaining_cap'], 0) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="lt-empty">
                <strong>No vehicle currently available in queue</strong>
                <span>Check RFID turn check-in or monthly benchmark limits on Issue Bill to PAX.</span>
            </div>
        <?php endif; ?>

        <footer class="lt-foot">
            <a href="<?= $e($url('/operator/pax-bill/create')) ?>" class="btn-sm">Issue PAX Bill →</a>
            <a href="<?= $e($url('/operator/dashboard')) ?>" class="link">Refresh Queue</a>
        </footer>
    </div>

    <!-- Right: Special Turn Numbers -->
    <div class="lt-panel lt-special">
        <header class="lt-head">
            <div class="lt-title">
                <span class="tile tone-blue"><?= $icon('clip') ?></span>
                <div>
                    <small class="lt-eyebrow">Special Request Queue</small>
                    <h3>Special Turn Numbers</h3>
                </div>
            </div>
            <?php if ($lastSpTurn !== ''): ?>
                <span class="chip reg">Last SRC: <?= $e($lastSpTurn) ?></span>
            <?php else: ?>
                <span class="chip muted">No SRC yet</span>
            <?php endif; ?>
        </header>

        <div class="lt-special-grid">
            <?php foreach ($specialNext as $slot): ?>
                <?php
                $sv = is_array($slot['vehicle'] ?? null) ? $slot['vehicle'] : null;
                $sTurn = $sv !== null ? trim((string) ($sv['turn_no'] ?? '')) : '';
                $sPlate = $sv !== null ? trim((string) ($sv['registration_no'] ?? '')) : '';
                $isSkip = $sv !== null && $curTurnNo !== '' && $sTurn !== '' && strcasecmp($sTurn, $curTurnNo) !== 0;
                ?>
                <div class="lt-slot<?= $sv === null ? ' is-none' : ($isSkip ? ' is-skip' : '') ?>">
                    <span class="lt-slot-lbl"><?= $e((string) ($slot['label'] ?? '')) ?></span>
                    <?php if ($sv !== null): ?>
                        <strong class="mono"><?= $e($sTurn !== '' ? $sTurn : '—') ?></strong>
                        <small><?= $e($sPlate) ?></small>
                    <?php else: ?>
                        <strong class="muted">—</strong>
                        <small>None</small>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="lt-last-special">
            <?php if ($lastSpTurn !== ''): ?>
                <span>
                    <strong>Last Special Dispatched:</strong>
                    <span class="mono"><?= $e($lastSpTurn) ?></span> · <?= $e($lastSpPlate) ?>
                    (<?= $e(trim($lastSpType . ' ' . $lastSpCap . ' ' . $lastSpAc)) ?>)
                </span>
                <small class="muted">
                    SRC Cycle #<?= $lastSpSrc ?> · Count <?= $lastSpCount ?><?= $lastSpAt !== '' ? ' · ' . $e($lastSpAt) : '' ?>
                </small>
            <?php else: ?>
                <span class="muted">No special request turn has been dispatched yet.</span>
            <?php endif; ?>
        </div>
    </div>
</section>
