<?php
/**
 * Shared presentation helpers for Duty Manager views.
 *
 * Included via `require __DIR__ . '/_helpers.php';` so closures are bound
 * directly into the calling view's local variable scope.
 *
 * Defines:
 *   $money       (mixed $amount): string
 *   $fmtDt       (mixed $raw, bool $withDate = true): string
 *   $statusChip  (string $status, string $label = ''): string
 *   $typeChip    (string $saleType): string
 *   $chain       (int $step): string
 */

$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

/** Format a numeric amount like 186500 => "186,500.00". */
$money = static function ($amount): string {
    return number_format((float) $amount, 2);
};

/** Format a DB datetime string like "18 Dec 2026, 2:02 PM"; "—" when empty. */
$fmtDt = static function ($raw, bool $withDate = true): string {
    $raw = trim((string) $raw);
    if ($raw === '') {
        return '—';
    }
    $ts = strtotime($raw);
    if ($ts === false) {
        return $raw;
    }
    return $withDate ? date('d M Y, g:i A', $ts) : date('g:i A', $ts);
};

/** Coloured status pill for a shift_sales.status value. */
$statusChip = static function (string $status, string $label = '') use ($e): string {
    $norm = strtolower(trim($status));
    $defaults = [
        'open'             => ['Open',             'chip-blue'],
        'closed'           => ['Closed',           'chip-muted'],
        'sup_approved'     => ['Waiting for you',  'chip-warn'],
        'manager_approved' => ['Manager Approved', 'chip-purple'],
        'synced'           => ['Synced',           'chip-green'],
    ];
    [$defaultLabel, $cls] = $defaults[$norm] ?? [ucfirst($norm !== '' ? $norm : 'Unknown'), 'chip-muted'];
    $text = trim($label) !== '' ? $label : $defaultLabel;

    return '<span class="chip ' . $cls . '">' . $e($text) . '</span>';
};

/** Coloured pill for SYSTEM, MANUAL, or COMBINED shift sale type. */
$typeChip = static function (string $saleType) use ($e): string {
    $norm = strtoupper(trim($saleType));
    if ($norm === 'COMBINED') {
        return '<span class="chip chip-purple">System + Manual</span>';
    }
    $isManual = $norm === 'MANUAL';
    $cls = $isManual ? 'chip-manual' : 'chip-system';
    $label = $isManual ? 'Manual' : 'System';

    return '<span class="chip ' . $cls . '">' . $e($label) . '</span>';
};

/**
 * Render the 3-step approval chain indicator:
 *   1: ASA SUP  ->  2: Duty Manager (You)  ->  3: Sync  ->  ERP
 *
 * Pass $step = 1..4 (4 means all three approval steps are complete / synced).
 */
$chain = static function (int $step = 2) use ($e): string {
    $steps = [
        1 => ['ASA SUP',      false],
        2 => ['Duty Manager', true],
        3 => ['Sync',         false],
    ];

    $checkSvg = '<svg class="chain-check" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 8.5l3 3 6-6.5"/></svg>';

    $html = '<section class="card chain-bar" aria-label="Shift approval workflow">';
    foreach ($steps as $num => [$name, $isYou]) {
        $state = $num < $step ? 'is-done' : ($num === $step ? 'is-current' : 'is-next');
        $dotContent = $num < $step ? $checkSvg : (string) $num;

        $html .= '<div class="chain-step ' . $state . '">';
        $html .= '<span class="chain-dot">' . $dotContent . '</span>';
        $html .= '<span class="chain-name">' . $e($name) . '</span>';
        if ($isYou) {
            $html .= '<span class="chain-you">You</span>';
        }
        $html .= '</div>';

        if ($num < 3) {
            $lineDone = $num < $step ? ' is-done' : '';
            $html .= '<span class="chain-line' . $lineDone . '" aria-hidden="true"></span>';
        }
    }

    $erpDone = $step > 3 ? ' is-done' : '';
    $html .= '<span class="chain-line' . $erpDone . '" aria-hidden="true"></span>';
    $html .= '<span class="chain-end' . $erpDone . '">' . ($step > 3 ? 'Synced to ERP' : 'Then sent to ERP') . '</span>';
    $html .= '</section>';

    return $html;
};
