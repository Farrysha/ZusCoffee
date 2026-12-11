<?php
/**
 * One-shot messages that survive a redirect (post/redirect/get), so a
 * successful registration or logout can be announced on the next page.
 */
declare(strict_types=1);

function flash_set(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** @return array<int, array{type: string, message: string}> */
function flash_take(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function flash_render(): string
{
    $html = '';
    foreach (flash_take() as $f) {
        $type = in_array($f['type'], ['success', 'error', 'info', 'warning'], true)
            ? $f['type'] : 'info';
        $html .= '<div class="alert alert--' . $type . '" role="'
            . ($type === 'error' ? 'alert' : 'status') . '">'
            . e($f['message']) . '</div>';
    }
    return $html;
}
