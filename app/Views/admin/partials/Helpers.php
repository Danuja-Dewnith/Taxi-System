<?php
// partials/Helpers.php - small presentation helpers shared by every admin page.
// Sessions, CSRF, flash messages and data access all live in AdminController / Core\Controller.

if (!function_exists('e')) {
    /** Escape text for safe output in HTML. */
    function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('chip')) {
    /** Coloured pill. $color: blue | yellow | green | grey | purple | red */
    function chip(string $text, string $color): string
    {
        return '<span class="chip chip-' . e($color) . '">' . e($text) . '</span>';
    }
}

if (!function_exists('money')) {
    /** Format a number like 186500 => "186,500.00" */
    function money($amount): string
    {
        return number_format((float) $amount, 2);
    }
}

if (!function_exists('fmt_dt')) {
    /** Format a DB datetime like "18 Dec 2026, 2:02 PM"; "—" when empty. */
    function fmt_dt($raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '—';
        }
        $ts = strtotime($raw);
        return $ts !== false ? date('d M Y, g:i A', $ts) : $raw;
    }
}

if (!function_exists('status_chip')) {
    /** Chip for a shift_sale status. */
    function status_chip(string $status, string $label): string
    {
        $color = match ($status) {
            'open' => 'blue',
            'closed' => 'yellow',
            'sup_approved' => 'grey',
            'manager_approved' => 'purple',
            'synced' => 'green',
            default => 'grey',
        };
        return chip($label !== '' ? $label : $status, $color);
    }
}

if (!function_exists('role_chip')) {
    /** Chip for a staff access_level. */
    function role_chip(string $level): string
    {
        $upper = strtoupper(trim($level));
        $color = match ($upper) {
            'ASA_USER' => 'blue',
            'ASA_SUP' => 'yellow',
            'DUTY_MANAGER' => 'green',
            'SYNC' => 'grey',
            'ADMIN' => 'red',
            default => 'grey',
        };
        return chip($upper, $color);
    }
}

if (!function_exists('role_option_label')) {
    /** Human-readable dropdown label for a staff access_level. */
    function role_option_label(string $level): string
    {
        $upper = strtoupper(trim($level));
        return match ($upper) {
            'ASA_USER' => 'ASA_USER — ASA Counter Operator',
            'ASA_SUP' => 'ASA_SUP — ASA Supervisor (Step 1 Approval)',
            'DUTY_MANAGER' => 'DUTY_MANAGER — Duty Manager (Step 2 Approval)',
            'SYNC' => 'SYNC — ERP Sync Officer (Step 3 Approval)',
            'ADMIN' => 'ADMIN — System Administrator',
            default => $upper,
        };
    }
}
