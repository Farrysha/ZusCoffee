<?php
/**
 * Image choices for the admin product form (FR-08).
 *
 * customize.php's safe_image_name() only serves /^[a-z0-9-]{1,50}\.svg$/ from
 * assets/img/, so the admin picks one of those existing files instead of
 * uploading. That also removes the whole file-upload attack surface
 * (directory traversal / file inclusion, requirement 7).
 */
declare(strict_types=1);

/** @return string[] file names such as 'hot-latte.svg' */
function product_image_choices(): array
{
    $dir   = __DIR__ . '/../assets/img/';
    $files = glob($dir . '*.svg') ?: [];
    $names = [];
    foreach ($files as $path) {
        $name = basename($path);
        if (preg_match('/^[a-z0-9-]{1,50}\.svg$/', $name)) {
            $names[] = $name;
        }
    }
    sort($names);
    return $names;
}
