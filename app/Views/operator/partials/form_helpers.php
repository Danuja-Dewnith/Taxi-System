<?php
declare(strict_types=1);

/**
 * Shared helpers for the operator form pages (driver / vehicle registration).
 *
 * Usage inside a view:
 *   $makeHelpers = require __DIR__ . '/partials/form_helpers.php';
 *   $h = $makeHelpers($old, $errors);
 *
 * @param array<string, mixed>  $old     Previous input (repopulates fields after a failed POST)
 * @param array<string, string> $errors  Field name => error message
 */
return static function (array $old = [], array $errors = []): array {
    $e = static fn($v): string => htmlspecialchars(is_array($v) ? '' : (string) $v, ENT_QUOTES, 'UTF-8');

    $icons = [
        'dash'   => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
        'bill'   => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'reg'    => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h3"/>',
        'car'    => '<path d="M5 16l1.5-5a2 2 0 0 1 1.9-1.4h7.2a2 2 0 0 1 1.9 1.4L19 16M3 16h18v3H3zM7 19v1.5M17 19v1.5"/>',
        'sale'   => '<path d="M3 21h18M5 21V9l7-5 7 5v12M9 21v-6h6v6"/>',
        'hist'   => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
        'chart'  => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'bell'   => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/>',
        'help'   => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 1-1 1.7M12 17h.01"/>',
        'user'   => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'out'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'plus'   => '<path d="M12 5v14M5 12h14"/>',
        'eye'    => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'back'   => '<path d="M19 12H5M12 19l-7-7 7-7"/>',
        'driver' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'owner'  => '<path d="M3 21h18M5 21V8l7-5 7 5v13M9 12h6M9 16h6"/>',
        'userplus' => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M19 8v6M16 11h6"/>',
        'tick'   => '<path d="M5 12l5 5 9-10"/>',
    ];
    $icon = static function (string $name) use ($icons): string {
        return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($icons[$name] ?? '') . '</svg>';
    };

    // [label, icon, href, key]  (key is compared with $activeNav in each view)
    $nav = [
        ['Dashboard',            'dash',  '/operator/dashboard',        'dashboard'],
        ['Issue Bill to PAX',    'bill',  '/operator/pax-bill',         'pax'],
        ['Driver Registration',  'reg',   '/operator/drivers/create',   'driver'],
        ['Vehicle Registration', 'car',   '/operator/vehicles/create',  'vehicle'],
        ['Sale End',             'sale',  '/operator/sale-end',         'sale'],
        ['Bill History',         'hist',  '/operator/bills',            'bills'],
        ['Reports',              'chart', '/operator/reports',          'reports'],
        ['Notifications',        'bell',  '/operator/notifications',    'notifications'],
    ];

    $label = static function (string $text, bool $required, bool $optional) use ($e): string {
        return '<span class="lbl">' . $e($text)
            . ($required ? ' <span class="req">*</span>' : '')
            . ($optional ? ' <span class="opt">(Optional)</span>' : '')
            . '</span>';
    };

    $field = static function (string $cls, string $key, string $inner) use ($errors, $e): string {
        $msg = $errors[$key] ?? null;
        $has = is_string($msg) && $msg !== '';
        return '<label class="field' . ($cls !== '' ? ' ' . $cls : '') . ($has ? ' invalid' : '') . '">'
            . $inner . ($has ? '<small class="err">' . $e($msg) . '</small>' : '')
            . '</label>';
    };

    /** Text / number / date / email input. Options: type, placeholder, required, optional, span, mono, attrs, value, key */
    $input = static function (string $text, string $name, array $o = []) use ($old, $e, $label, $field): string {
        $req   = $o['required'] ?? true;
        $cls   = trim((($o['span'] ?? false) ? 'span2 ' : '') . (($o['mono'] ?? false) ? 'mono-in' : ''));
        $value = $o['value'] ?? ($old[$name] ?? '');
        $inner = $label($text, $req, $o['optional'] ?? false)
            . '<input type="' . $e($o['type'] ?? 'text') . '" name="' . $e($name) . '"'
            . ' placeholder="' . $e($o['placeholder'] ?? '') . '" value="' . $e($value) . '"'
            . ($req ? ' required' : '') . ' ' . ($o['attrs'] ?? '') . '>';
        return $field($cls, $o['key'] ?? $name, $inner);
    };

    /** Select. $options is a list of strings, or value => text. Options: placeholder, required, span, default, value, key, assoc */
    $select = static function (string $text, string $name, array $options, array $o = []) use ($old, $e, $label, $field): string {
        $req     = $o['required'] ?? true;
        $current = (string) (is_array($o['value'] ?? null) ? '' : ($o['value'] ?? ($old[$name] ?? ($o['default'] ?? ''))));
        $isList  = !($o['assoc'] ?? false)
            && ($options === [] || array_keys($options) === range(0, count($options) - 1));
        $opts    = '<option value="">' . $e($o['placeholder'] ?? 'Select') . '</option>';
        foreach ($options as $k => $t) {
            $v = $isList ? (string) $t : (string) $k;
            $opts .= '<option value="' . $e($v) . '"' . ($v === $current ? ' selected' : '') . '>' . $e($t) . '</option>';
        }
        $inner = $label($text, $req, false)
            . '<select name="' . $e($name) . '"' . ($req ? ' required' : '') . '>' . $opts . '</select>';
        return $field(($o['span'] ?? false) ? 'span2' : '', $o['key'] ?? $name, $inner);
    };

    /** Sri Lankan mobile number with a fixed +94 prefix. */
    $phone = static function (string $text, string $name, array $o = []) use ($old, $e, $label, $field): string {
        $req = $o['required'] ?? true;
        $inner = $label($text, $req, $o['optional'] ?? !$req)
            . '<div class="phone"><b>+94</b><input type="tel" name="' . $e($name) . '" inputmode="tel"'
            . ' placeholder="' . $e($o['placeholder'] ?? '77 482 9104') . '" value="' . $e($old[$name] ?? '') . '"'
            . ($req ? ' required' : '') . ' ' . ($o['attrs'] ?? '') . '></div>';
        return $field(($o['span'] ?? false) ? 'span2' : '', $name, $inner);
    };

    /** Password field with a show/hide button. Never repopulated. */
    $password = static function (string $text, string $name, string $placeholder, bool $required = true) use ($e, $label, $field, $icon): string {
        $inner = $label($text, $required, !$required)
            . '<div class="pw"><input type="password" name="' . $e($name) . '" placeholder="' . $e($placeholder) . '" autocomplete="new-password"' . ($required ? ' required' : '') . '>'
            . '<button type="button" data-toggle-pw aria-label="Show password">' . $icon('eye') . '</button></div>';
        return $field('', $name, $inner);
    };

    return compact('e', 'icon', 'nav', 'input', 'select', 'phone', 'password');
};