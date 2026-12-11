<?php
/**
 * Inline SVG icon set (24x24, 1.75 stroke) - one small function instead of an
 * icon font or a sprite image request. Inline SVG inherits currentColor, so an
 * icon always matches the text beside it, and nothing extra is downloaded.
 */
declare(strict_types=1);

function icon(string $name, string $class = '', int $size = 20): string
{
    static $paths = [
        'mail'       => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'lock'       => '<rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/>',
        'eye'        => '<path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="2.6"/>',
        'eye-off'    => '<path d="M10.6 6.2A9.9 9.9 0 0 1 12 6c6.4 0 10 6 10 6a17 17 0 0 1-3.1 3.6M6.3 7.8A16.8 16.8 0 0 0 2 12s3.6 6 10 6a9.7 9.7 0 0 0 4-.8"/><path d="m3 3 18 18"/>',
        'arrow-right'=> '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
        'arrow-left' => '<path d="M19 12H5"/><path d="m11 18-6-6 6-6"/>',
        'shield'     => '<path d="M12 3 5 6v5.5c0 4.3 3 7.7 7 9.5 4-1.8 7-5.2 7-9.5V6Z"/><path d="m9 12 2 2 4-4"/>',
        'box'        => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9Z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/>',
        'bag'        => '<path d="M6 8h12l1 12H5Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'chart'      => '<path d="M4 19V5"/><path d="M4 19h16"/><path d="m7 15 3.5-4 3 2.5L18 8"/>',
        'grid'       => '<rect x="3" y="3" width="7.5" height="7.5" rx="1.6"/><rect x="13.5" y="3" width="7.5" height="7.5" rx="1.6"/><rect x="3" y="13.5" width="7.5" height="7.5" rx="1.6"/><rect x="13.5" y="13.5" width="7.5" height="7.5" rx="1.6"/>',
        'users'      => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="M16.5 5.3a3.2 3.2 0 0 1 0 5.6M18 14.4A6 6 0 0 1 21 20"/>',
        'user'       => '<circle cx="12" cy="8" r="3.4"/><path d="M5 20a7 7 0 0 1 14 0"/>',
        'list'       => '<path d="M8 6h12M8 12h12M8 18h12"/><circle cx="4" cy="6" r="1"/><circle cx="4" cy="12" r="1"/><circle cx="4" cy="18" r="1"/>',
        'clock'      => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.2l3.2 2"/>',
        'settings'   => '<circle cx="12" cy="12" r="3"/><path d="M19.4 14.5a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-2.7 1.1V21a2 2 0 1 1-4 0v-.1a1.6 1.6 0 0 0-2.7-1.1l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.6 1.6 0 0 0-1.1-2.7H3a2 2 0 1 1 0-4h.1a1.6 1.6 0 0 0 1.1-2.7l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.6 1.6 0 0 0 2.7-1.1V3a2 2 0 1 1 4 0v.1a1.6 1.6 0 0 0 2.7 1.1l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.6 1.6 0 0 0 1.1 2.7H21a2 2 0 1 1 0 4h-.1a1.6 1.6 0 0 0-1.5 1Z"/>',
        'logout'     => '<path d="M14 19H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h8"/><path d="m16 15 4-3-4-3"/><path d="M20 12H10"/>',
        'search'     => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
        'bell'       => '<path d="M18 9a6 6 0 0 0-12 0c0 5-2 6-2 6h16s-2-1-2-6"/><path d="M10.5 20a2 2 0 0 0 3 0"/>',
        'cart'       => '<circle cx="9.5" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M3 4h2.2l2.4 11.2a1.6 1.6 0 0 0 1.6 1.3h8.1a1.6 1.6 0 0 0 1.6-1.2L21 8H6"/>',
        'check'      => '<circle cx="12" cy="12" r="9"/><path d="m8.2 12.3 2.6 2.6 5-5.2"/>',
        'alert'      => '<path d="M12 4 2.8 20h18.4Z"/><path d="M12 10v4"/><circle cx="12" cy="17.2" r=".6" fill="currentColor"/>',
        'info'       => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><circle cx="12" cy="8" r=".7" fill="currentColor"/>',
        'menu'       => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'download'   => '<path d="M12 4v10"/><path d="m8 11 4 4 4-4"/><path d="M5 19h14"/>',
        'filter'     => '<path d="M4 6h16l-6 7v5l-4 2v-7Z"/>',
        'store'      => '<path d="M4 9h16v10a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1Z"/><path d="M3.5 9 5 4h14l1.5 5"/><path d="M9 20v-6h6v6"/>',
    ];

    $body = $paths[$name] ?? $paths['info'];
    $cls  = $class !== '' ? ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"' : '';

    return '<svg' . $cls . ' width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24"'
        . ' fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"'
        . ' stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
}

/** Brand lock-up. $tone: 'light' on cream, 'navy' on a dark panel. */
function brand_mark(string $tone = 'light', bool $plate = false, string $sub = 'COFFEE'): string
{
    $classes = 'brand brand--' . ($tone === 'navy' ? 'on-navy' : 'light') . ($plate ? ' brand--plate' : '');
    return '<a class="' . $classes . '" href="' . e(BASE_URL) . '/index.php">'
        . '<span class="brand__mark" aria-hidden="true">Z</span>'
        . '<span class="brand__name">' . e(APP_NAME_SHORT) . '<small>' . e($sub) . '</small></span>'
        . '</a>';
}

/** Alert box with the matching icon. */
function alert_box(string $type, string $message): string
{
    $map = ['success' => 'check', 'error' => 'alert', 'warning' => 'alert', 'info' => 'info'];
    $type = array_key_exists($type, $map) ? $type : 'info';
    return '<div class="alert alert--' . $type . '" role="' . ($type === 'error' ? 'alert' : 'status') . '">'
        . icon($map[$type]) . '<span>' . e($message) . '</span></div>';
}
