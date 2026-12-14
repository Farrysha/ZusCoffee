<?php
/**
 * MF-02 Item Details & Customisation  (FR-03)
 * Owner: Member 3 - Nurirzam Zeana Binti Muhammad Zamri (102885)
 *
 * What lives here
 *   1. catalogue_load()     reads one product, its option groups, options
 *                           and conflict rules from MySQL (prepared statements)
 *   2. customize_quote()    the AUTHORITATIVE price + validation. Pure PHP,
 *                           no database, so tests/selftest_order.php can
 *                           prove it without MySQL.
 *   3. money helpers        all arithmetic is done in integer sen (cents)
 *
 * Why the server recalculates the price (Q&A)
 *   assets/js/customize.js shows a live total while the customer clicks, but
 *   anything in the browser can be edited in DevTools. A customer could post
 *   unit_price=0.10. So the browser only sends WHAT was chosen (option
 *   codes); the PRICE is rebuilt here from the database every time an item
 *   is added. The client's total is never read.
 *
 * Why integer sen (Q&A)
 *   0.1 + 0.2 = 0.30000000000000004 in both PHP and JavaScript floats.
 *   RM 11.90 is stored as 1190 sen, added as integers, and only formatted
 *   back to "11.90" for display, so totals never drift by a sen.
 */
declare(strict_types=1);

const CUSTOMIZE_QTY_MIN  = 1;
const CUSTOMIZE_QTY_MAX  = 10;    // per line; protects the outlet from joke orders
const CUSTOMIZE_NOTE_MAX = 120;   // matches cart_items.barista_note VARCHAR(120)

/* ------------------------------------------------------------------ *
 * Money
 * ------------------------------------------------------------------ */

/** "11.90" / 11.9 -> 1190. round() removes float noise from DECIMAL reads. */
function money_cents(string|int|float $rm): int
{
    return (int) round(((float) $rm) * 100);
}

/** 1190 -> "11.90" (always two decimals, dot separator, no thousands comma). */
function cents_rm(int $cents): string
{
    return number_format($cents / 100, 2, '.', '');
}

/* ------------------------------------------------------------------ *
 * Reading the catalogue  (LU5 & LU6 - database extraction)
 * ------------------------------------------------------------------ */

/** Image names come from the DB but are still whitelisted before use. */
function safe_image_name(?string $name): string
{
    $name = basename((string) $name);                     // no ../ ever
    return preg_match('/^[a-z0-9-]{1,50}\.svg$/', $name) ? $name : 'logo-monogram.svg';
}

/** Light list for the product picker on product.html (no id given). */
function catalogue_list(): array
{
    $rows = db_run(
        'SELECT id, name, category, description, base_price, image
           FROM products
          WHERE is_active = 1
       ORDER BY CASE category WHEN \'coffee\' THEN 1 WHEN \'non-coffee\' THEN 2 ELSE 3 END, id'
    )->fetchAll();

    return array_map(static fn(array $r): array => [
        'id'          => (int) $r['id'],
        'name'        => $r['name'],
        'category'    => $r['category'],
        'description' => $r['description'],
        'basePrice'   => cents_rm(money_cents($r['base_price'])),
        'image'       => safe_image_name($r['image']),
    ], $rows);
}

/**
 * One product with everything the customisation screen needs.
 * Returns null when the product does not exist or is switched off.
 *
 * Every query below is a prepared statement: :pid is sent to MySQL
 * separately from the SQL text, so "1 OR 1=1" is just a bad number,
 * never extra SQL (SQL injection, requirement 7.ii).
 */
function catalogue_load(int $productId): ?array
{
    $product = db_run(
        'SELECT id, name, category, description, base_price, image
           FROM products
          WHERE id = :pid AND is_active = 1',
        [':pid' => $productId]
    )->fetch();

    if (!$product) {
        return null;
    }

    // Groups this product asks + their active options, in display order.
    $rows = db_run(
        'SELECT g.id AS group_id, g.code AS group_code, g.label AS group_label,
                g.selection, g.is_required, g.max_select,
                o.id AS option_id, o.code AS option_code, o.label AS option_label,
                o.price_delta, o.is_default
           FROM product_option_groups pog
           JOIN option_groups g ON g.id = pog.group_id
           JOIN options o       ON o.group_id = g.id AND o.is_active = 1
          WHERE pog.product_id = :pid
       ORDER BY g.sort_order, o.sort_order',
        [':pid' => $productId]
    )->fetchAll();

    $groups   = [];
    $optionId = [];                                   // option id -> "group:code"
    foreach ($rows as $r) {
        $g = $r['group_code'];
        if (!isset($groups[$g])) {
            $groups[$g] = [
                'code'      => $g,
                'label'     => $r['group_label'],
                'selection' => $r['selection'],
                'required'  => (bool) $r['is_required'],
                'max'       => (int) $r['max_select'],
                'options'   => [],
            ];
        }
        $groups[$g]['options'][$r['option_code']] = [
            'code'       => $r['option_code'],
            'label'      => $r['option_label'],
            'deltaCents' => money_cents($r['price_delta']),
            'default'    => (bool) $r['is_default'],
        ];
        $optionId[(int) $r['option_id']] = $g . ':' . $r['option_code'];
    }

    // Conflict rules, kept only when both options belong to this product.
    $rules = [];
    if ($optionId) {
        foreach (db_run('SELECT option_id, blocks_id, reason FROM option_rules')->fetchAll() as $r) {
            $when   = $optionId[(int) $r['option_id']] ?? null;
            $blocks = $optionId[(int) $r['blocks_id']] ?? null;
            if ($when !== null && $blocks !== null) {
                $rules[] = ['when' => $when, 'blocks' => $blocks, 'reason' => $r['reason']];
            }
        }
    }

    return [
        'product' => [
            'id'          => (int) $product['id'],
            'name'        => $product['name'],
            'category'    => $product['category'],
            'description' => $product['description'],
            'baseCents'   => money_cents($product['base_price']),
            'image'       => safe_image_name($product['image']),
        ],
        'groups' => $groups,
        'rules'  => $rules,
    ];
}

/** Shape sent to the browser: lists instead of keyed maps, prices as "2.00". */
function catalogue_public(array $cat): array
{
    $groups = [];
    foreach ($cat['groups'] as $g) {
        $opts = [];
        foreach ($g['options'] as $o) {
            $opts[] = [
                'code'    => $o['code'],
                'label'   => $o['label'],
                'delta'   => cents_rm($o['deltaCents']),
                'default' => $o['default'],
            ];
        }
        $groups[] = [
            'code'      => $g['code'],
            'label'     => $g['label'],
            'selection' => $g['selection'],
            'required'  => $g['required'],
            'max'       => $g['max'],
            'options'   => $opts,
        ];
    }

    $p = $cat['product'];
    return [
        'product' => [
            'id'          => $p['id'],
            'name'        => $p['name'],
            'category'    => $p['category'],
            'description' => $p['description'],
            'basePrice'   => cents_rm($p['baseCents']),
            'image'       => $p['image'],
        ],
        'groups'  => $groups,
        'rules'   => $cat['rules'],
        'limits'  => [
            'qtyMin'  => CUSTOMIZE_QTY_MIN,
            'qtyMax'  => CUSTOMIZE_QTY_MAX,
            'noteMax' => CUSTOMIZE_NOTE_MAX,
        ],
    ];
}

/* ------------------------------------------------------------------ *
 * Validation  (server side is the one that counts - LU7)
 * ------------------------------------------------------------------ */

/**
 * Special Barista Note: optional, max 120 characters, letters (any
 * language, so Malay and Mandarin work), digits, spaces and . , ! ? ' - ( ) /
 * Angle brackets, quotes, braces and semicolons are refused, so a note can
 * never carry markup. It is ALSO escaped on output (defence in depth).
 */
function validate_barista_note(string $note): ?string
{
    if ($note === '') {
        return null;
    }
    if (mb_strlen($note) > CUSTOMIZE_NOTE_MAX) {
        return 'Barista note can be at most ' . CUSTOMIZE_NOTE_MAX . ' characters.';
    }
    if (!preg_match("/^[\\p{L}\\p{N}\\p{M} .,!?'()\\/-]+$/u", $note)) {
        return 'Barista note may use letters, numbers, spaces and . , ! ? \' - ( ) / only.';
    }
    return null;
}

/**
 * Validate a customer's choices against the catalogue and price them.
 *
 * @param array $cat        result of catalogue_load()
 * @param mixed $selections decoded JSON from the browser, e.g.
 *                          {"temperature":"iced","size":"large","addons":["caramel"]}
 * @param mixed $quantity   raw quantity from the request
 * @param string $note      already passed through clean()
 *
 * @return array{ok:bool, errors:array<string,string>, item?:array}
 */
function customize_quote(array $cat, mixed $selections, mixed $quantity, string $note): array
{
    $errors = [];

    // ---- quantity: whole number 1..10. filter_var rejects "2abc", "1.5", "-1".
    $qty = filter_var($quantity, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => CUSTOMIZE_QTY_MIN, 'max_range' => CUSTOMIZE_QTY_MAX],
    ]);
    if ($qty === false) {
        $errors['quantity'] = 'Quantity must be a whole number from '
            . CUSTOMIZE_QTY_MIN . ' to ' . CUSTOMIZE_QTY_MAX . '.';
    }

    // ---- note
    if (($noteError = validate_barista_note($note)) !== null) {
        $errors['note'] = $noteError;
    }

    // ---- selections must be an object of known group codes
    if (!is_array($selections)) {
        $selections = [];
    }
    foreach (array_keys($selections) as $key) {
        if (!is_string($key) || !isset($cat['groups'][$key])) {
            // A group this product does not have (e.g. "milk" on an Americano)
            // means the request was not made by our page: refuse it outright.
            $errors['options'] = 'One of the selected options is not available for this item.';
        }
    }

    $chosen = [];                 // "group:code" => true
    $lines  = [];                 // ordered, for the receipt and the cart page
    $total  = $cat['product']['baseCents'];

    foreach ($cat['groups'] as $code => $g) {
        $raw = $selections[$code] ?? null;

        if ($g['selection'] === 'single') {
            if ($raw === null || $raw === '') {
                if ($g['required']) {
                    $errors[$code] = 'Choose a ' . strtolower($g['label']) . '.';
                }
                continue;
            }
            if (!is_string($raw) || !isset($g['options'][$raw])) {
                $errors[$code] = 'That ' . strtolower($g['label']) . ' is not available.';
                continue;
            }
            $picked = [$raw];
        } else {
            $picked = $raw === null ? [] : $raw;
            if (!is_array($picked)) {
                $errors[$code] = 'Invalid ' . strtolower($g['label']) . '.';
                continue;
            }
            $picked = array_values(array_unique(array_filter($picked, 'is_string')));
            if (count($picked) > $g['max']) {
                $errors[$code] = 'Choose up to ' . $g['max'] . ' ' . strtolower($g['label']) . '.';
                continue;
            }
            foreach ($picked as $p) {
                if (!isset($g['options'][$p])) {
                    $errors[$code] = 'One of the ' . strtolower($g['label']) . ' is not available.';
                    continue 2;
                }
            }
            if ($g['required'] && !$picked) {
                $errors[$code] = 'Choose at least one ' . strtolower($g['label']) . '.';
                continue;
            }
        }

        foreach ($picked as $p) {
            $o = $g['options'][$p];
            $chosen[$code . ':' . $p] = true;
            $total += $o['deltaCents'];
            $lines[] = [
                'group'      => $code,
                'groupLabel' => $g['label'],
                'code'       => $p,
                'label'      => $o['label'],
                'delta'      => cents_rm($o['deltaCents']),
            ];
        }
    }

    // ---- conflict rules, re-checked here even though the page disables them
    foreach ($cat['rules'] as $rule) {
        if (isset($chosen[$rule['when']], $chosen[$rule['blocks']])) {
            $errors[explode(':', $rule['blocks'])[0]] = $rule['reason'];
        }
    }

    if ($errors) {
        return ['ok' => false, 'errors' => $errors];
    }

    // ---- build the hand-off item (the exact structure Member 4 receives)
    $p = $cat['product'];
    $normalised = [];
    foreach ($lines as $l) {
        $normalised[$l['group']][] = $l['code'];
    }
    ksort($normalised);
    $itemHash = hash('sha256', $p['id'] . '|' . json_encode($normalised) . '|' . mb_strtolower($note));

    // Hot drinks show the hot cup art; anything else keeps the product image.
    $image = $p['image'];
    if (isset($chosen['temperature:hot'])) {
        $image = 'hot-latte.svg';
    } elseif (isset($chosen['temperature:iced'])) {
        $image = 'iced-latte.svg';
    }

    return [
        'ok'     => true,
        'errors' => [],
        'item'   => [
            'item_hash'  => $itemHash,
            'product_id' => $p['id'],
            'name'       => $p['name'],
            'category'   => $p['category'],
            'image'      => $image,
            'quantity'   => (int) $qty,
            'base_price' => cents_rm($p['baseCents']),
            'unit_cents' => $total,
            'unit_price' => cents_rm($total),
            'line_cents' => $total * (int) $qty,
            'line_total' => cents_rm($total * (int) $qty),
            'options'    => $lines,
            'summary'    => $lines ? implode(', ', array_column($lines, 'label')) : 'As served',
            'note'       => $note,
        ],
    ];
}
