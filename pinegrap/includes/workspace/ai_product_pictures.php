<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Pinegrap AI pairs the pictures of a folder with products
 * (the tool match_product_pictures): a file whose name starts with a
 * product's Product ID / SKU is that product's. It only reads; what it
 * found is proposed as one card (bulk_pictures.php), and the files it could
 * not place are named with the reason.
 *
 * The files are those the image picker offers the person who asked
 * (pg_picker_where_for()), so a folder closed to them is as good as not
 * there. Names are compared as an upload stores them (pg_ascii_file_name()):
 * without Turkish and accented letters, upper and lower case alike, every
 * run of spaces, dots, dashes and underscores the same. The code has to end
 * where a word of the file name ends ("SHIRT-1" is not the start of
 * "SHIRT-10.jpg"), and of several codes that fit the longest is taken.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_placeholder.php');

// The most files of a folder one call reads, by name.
define('WS_AI_PP_FILES_MAX', 2000);

// The most folders named when none, or no single one, was asked for.
define('WS_AI_PP_FOLDERS_MAX', 40);

// The characters of an answer the pairs take, and those the files that
// could not be placed take after them (WS_AI_ANSWER_MAX for the whole).
define('WS_AI_PP_PAIRS_CHARS', 7500);
define('WS_AI_PP_LEFT_CHARS', 2800);

/**
 * The tools of this file. Pure.
 *
 * @return string[]
 */
function ws_ai_pp_tool_names()
{
    return array('match_product_pictures');
}

/**
 * The tool, for whoever may propose a product change.
 *
 * @param callable $tool ws_ai_tools()'s maker: name, description, properties, required
 * @return array
 */
function ws_ai_pp_tool($tool)
{
    return $tool('match_product_pictures', 'Pair the pictures of a File Manager folder with products: a picture whose file name starts with a product\'s Product ID / SKU is that product\'s. Reads only. Propose the pairs it gives with one propose_bulk_change (operation pictures), and name the files it could not place in your answer; never guess a product for them.', array(
        'folder' => array('type' => 'string', 'description' => 'The folder\'s name or id. Left out: the folders that hold pictures.'),
        'offset' => array('type' => 'integer', 'description' => 'The next an earlier answer gave, for the pairs after it.'),
    ), array());
}

/**
 * A Product ID / SKU or a file name in the form the two are compared in.
 * Pure.
 *
 * @param string $text
 * @param bool   $all_letters pg_ascii_file_name()'s
 * @return string
 */
function ws_ai_pp_fold($text, $all_letters = false)
{
    return trim(preg_replace('/[._\-\s]+/', '-', strtolower(pg_ascii_file_name(trim((string) $text), $all_letters))), '-');
}

/**
 * The starts of file names that write a Product ID / SKU: as an upload stores
 * its letters, and as uploads stored them while the letters of other alphabets
 * were left out ("Ж-12" is "zh-12", and "12" on a file stored before). Pure.
 *
 * @param string $code
 * @return string[]
 */
function ws_ai_pp_codes($code)
{
    return array_values(array_unique(array_filter(array(ws_ai_pp_fold($code, true), ws_ai_pp_fold($code)), 'strlen')));
}

/**
 * A file name without its extension. Pure.
 *
 * @param string $name
 * @return string
 */
function ws_ai_pp_base($name)
{
    $dot = strrpos((string) $name, '.');

    return ($dot === false) ? (string) $name : substr((string) $name, 0, $dot);
}

/**
 * May a product's code end at this place of a folded file name: at its end,
 * or before a character that is neither a letter nor a digit. Pure.
 *
 * @param string $base
 * @param int    $length
 * @return bool
 */
function ws_ai_pp_ends($base, $length)
{
    return ($length >= strlen($base)) || !ctype_alnum($base[$length]);
}

/**
 * Every start of the files' folded names: a product is read into memory
 * only when its folded code is one of them. Pure.
 *
 * @param string[] $files
 * @return array folded start => true
 */
function ws_ai_pp_starts($files)
{
    $starts = array();

    foreach ((array) $files as $name) {
        $base = ws_ai_pp_fold(ws_ai_pp_base($name));

        for ($length = strlen($base); $length > 0; $length--) {
            $starts[substr($base, 0, $length)] = true;
        }
    }

    return $starts;
}

/**
 * Of products whose codes fold alike, the one the file name writes: letter
 * for letter, then with upper and lower case alike. Pure.
 *
 * @param string  $file
 * @param array[] $products id, name
 * @return array the products left: one, or all where the name tells none apart
 */
function ws_ai_pp_told_apart($file, $products)
{
    if (count($products) < 2) {
        return $products;
    }

    foreach (array('strval', function ($text) { return mb_strtolower($text, 'UTF-8'); }) as $form) {
        $exact = array_values(array_filter($products, function ($product) use ($file, $form) {
            return strpos($form((string) $file), $form(trim((string) $product['name']))) === 0;
        }));

        if (count($exact) === 1) {
            return $exact;
        }
    }

    return $products;
}

/**
 * Files paired with products by the code at the start of their names. Pure.
 *
 * @param string[] $files
 * @param array[]  $products each id, name (the Product ID / SKU)
 * @return array pairs (product id => file names: the one named by the code
 *               alone first, the others in natural order), several (file
 *               => codes it fits alike), longer (file => the code it starts
 *               with and goes on from without a break), none (file names)
 */
function ws_ai_pp_pair($files, $products)
{
    $by_code = array();
    $out = array('pairs' => array(), 'several' => array(), 'longer' => array(), 'none' => array());
    $rest = array();

    foreach ((array) $products as $product) {
        foreach (ws_ai_pp_codes($product['name']) as $code) {
            $by_code[$code][] = $product;
        }
    }

    foreach ((array) $files as $file) {
        $file = (string) $file;
        $base = ws_ai_pp_fold(ws_ai_pp_base($file));
        $fits = array();
        $near = '';

        for ($length = strlen($base); $length > 0; $length--) {
            $start = substr($base, 0, $length);

            if (!isset($by_code[$start])) {
                continue;
            }

            if (ws_ai_pp_ends($base, $length)) {
                $fits = ws_ai_pp_told_apart($file, $by_code[$start]);
                break;
            }

            // A code of one or two characters starts most names by chance.
            if (($near === '') && ($length > 2)) {
                $near = (string) $by_code[$start][0]['name'];
            }
        }

        // A longer code the name goes on from without a break may be the one
        // meant ("AB-12x.jpg" for AB-12 beside a product AB).
        if ($near !== '') {
            $out['longer'][$file] = $near;
        } elseif (count($fits) > 1) {
            $out['several'][$file] = array_map('strval', array_column($fits, 'name'));
        } elseif ($fits) {
            $out['pairs'][(int) $fits[0]['id']][] = $file;
            $rest[$file] = trim(substr($base, $length), '-');
        } else {
            $out['none'][] = $file;
        }
    }

    foreach ($out['pairs'] as $id => $names) {
        usort($names, function ($a, $b) use ($rest) {
            $order = strnatcmp($rest[$a], $rest[$b]);

            return ($order !== 0) ? $order : strcmp($a, $b);
        });
        $out['pairs'][$id] = $names;
    }

    return $out;
}

/**
 * The folder asked for among those that hold pictures the person may use:
 * by its id, by its name, else by a part of its name that only one holds.
 * Pure.
 *
 * @param array[] $folders each id, name
 * @param string  $asked
 * @return array the folders that fit: one when it is known which
 */
function ws_ai_pp_folders_named($folders, $asked)
{
    $asked = trim((string) $asked);
    $name = ws_ai_pp_fold($asked);

    if ($asked === '') {
        return array();
    }

    $fits = function ($test) use ($folders) {
        return array_values(array_filter((array) $folders, $test));
    };

    $named = $fits(function ($folder) use ($asked) {
        return trim((string) $folder['name']) === $asked;
    });

    if (!$named && ctype_digit($asked)) {
        $named = $fits(function ($folder) use ($asked) {
            return (int) $folder['id'] === (int) $asked;
        });
    }

    if (!$named && ($name !== '')) {
        $named = $fits(function ($folder) use ($name) {
            return ws_ai_pp_fold($folder['name']) === $name;
        });
    }

    if (!$named && ($name !== '')) {
        $named = $fits(function ($folder) use ($name) {
            return strpos(ws_ai_pp_fold($folder['name']), $name) !== false;
        });
    }

    return $named;
}

/**
 * The folders that hold pictures the image picker offers this person, the
 * fullest first. The placeholders' folder is not one: its files are the
 * tiles the site drew (product_placeholder.php).
 *
 * @param array $viewer
 * @return array[] id, name, path (the folders above it, as far as the
 *                 person may see them), pictures
 */
function ws_ai_pp_folders($viewer)
{
    require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

    $kind = pg_picker_kinds()['image'];
    $granted = pg_picker_granted_folders($viewer, $kind);
    $map = pg_explorer_folder_map();
    $tiles = pg_product_placeholder_folder_id();
    // The map is the request's own person's; the names are for the one who asked.
    $map = array_diff_key($map, array_flip(pg_folders_hidden_ids($viewer)));
    $out = array();

    foreach ((array) db_items("SELECT folder, COUNT(*) AS pictures FROM files WHERE " . pg_picker_where_for($kind, $viewer) . " GROUP BY folder ORDER BY pictures DESC, folder") as $row) {
        $id = (int) $row['folder'];

        if (!isset($map[$id]) || ($id === $tiles)) {
            continue;
        }

        $path = array_column(pg_picker_visible_path(pg_picker_folder_path($id, $map), $granted), 'name');
        array_pop($path);
        $out[] = array('id' => $id, 'name' => (string) $map[$id]['folder_name'], 'path' => implode(' / ', $path), 'pictures' => (int) $row['pictures']);
    }

    return $out;
}

/**
 * The products outside the Recycle Bin whose code starts one of the files'
 * names, read a part of the table at a time.
 *
 * @param array $starts ws_ai_pp_starts()
 * @return array[] product id => id, name, short_description, image_name
 */
function ws_ai_pp_products($starts)
{
    $out = array();
    $last = 0;
    $live = waf_table_has_column('products', 'recycled') ? " AND recycled = '0'" : '';

    do {
        $rows = (array) db_items("SELECT id, name, short_description, image_name FROM products WHERE id > '" . (int) $last . "'" . $live . " AND name <> '' ORDER BY id LIMIT 5000");

        foreach ($rows as $row) {
            $last = (int) $row['id'];

            if (array_intersect_key(array_fill_keys(ws_ai_pp_codes($row['name']), true), $starts)) {
                $out[$last] = $row;
            }
        }
    } while (count($rows) === 5000);

    return $out;
}

/**
 * What the model reads of the pairs: from an offset as many as one answer
 * and one card hold, a product whose pictures are all on it already told
 * apart, and with the first part the files that could not be placed. Pure.
 *
 * @param array $found    ws_ai_pp_pair()
 * @param array $products product id => name, short_description, images (the
 *                        ones it has), placeholders (those of them that are
 *                        placeholder tiles)
 * @param int   $offset
 * @return array pairs, next, already, unplaced, unplaced_count
 */
function ws_ai_pp_answer($found, $products, $offset = 0)
{
    $pairs = array();
    $already = array();
    $most = 30;

    foreach ($found['pairs'] as $id => $names) {
        $product = $products[$id];
        $has = (array) $product['images'];
        $new = ws_bulk_pictures_new($names, $has, 'add', (array) $product['placeholders']);

        if (!$new) {
            $already[] = (string) $product['name'];
            continue;
        }

        $kept = count($has) - count((array) $product['placeholders']);
        $row = array('id' => (int) $id, 'sku' => (string) $product['name'], 'name' => (string) $product['short_description'], 'images' => array_slice($new, 0, $most), 'has' => $kept);

        if (!empty($product['placeholders'])) {
            $row['has_placeholder'] = true;
        }

        if (count($new) > $most) {
            $row['left_out'] = count($new) - $most;
        }

        $pairs[] = $row;
    }

    usort($pairs, function ($a, $b) {
        return strnatcasecmp($a['sku'], $b['sku']) ?: ($a['id'] - $b['id']);
    });

    $offset = max(0, (int) $offset);
    $out = array('products_found' => count($pairs), 'pairs' => array());
    $length = 0;

    foreach (array_slice($pairs, $offset, WS_BULK_PICTURES_MAX) as $row) {
        $length += ws_ai_answer_length($row) + 1;

        if ($out['pairs'] && ($length > WS_AI_PP_PAIRS_CHARS)) {
            break;
        }

        $out['pairs'][] = $row;
    }

    if (($offset + count($out['pairs'])) < count($pairs)) {
        $out['next'] = $offset + count($out['pairs']);
    }

    if ($offset > 0) {
        return $out;
    }

    $length = 0;
    $lists = array('already_on_their_product' => $already, 'no_product' => $found['none'], 'several_products' => array(), 'name_goes_on_after_the_code' => array());

    foreach ($found['several'] as $file => $codes) {
        $lists['several_products'][] = array('file' => (string) $file, 'products' => $codes);
    }

    foreach ($found['longer'] as $file => $code) {
        $lists['name_goes_on_after_the_code'][] = array('file' => (string) $file, 'code' => $code);
    }

    foreach ($lists as $key => $list) {
        if (!$list) {
            continue;
        }

        $out[$key . '_count'] = count($list);

        foreach ($list as $entry) {
            $length += ws_ai_answer_length($entry) + 1;

            if ($length > WS_AI_PP_LEFT_CHARS) {
                break;
            }

            $out[$key][] = $entry;
        }
    }

    return $out;
}

/**
 * Runs match_product_pictures for the person who asked.
 *
 * @param array $asker
 * @param array $state the conversation, by reference
 * @param array $args  folder, offset
 * @return array what the model is told
 */
function ws_ai_pp_tool_run($asker, &$state, $args)
{
    if (!$asker || !ws_change_allowed($asker, 'product', 0)) {
        return array('error' => 'The person who asked may not change products. Say so in the answer.');
    }

    ws_pr_load();

    $asked = is_scalar($args['folder'] ?? null) ? trim((string) $args['folder']) : '';
    $folders = ws_ai_pp_folders($asker);
    $named = ws_ai_pp_folders_named($folders, $asked);

    if (count($named) !== 1) {
        $shown = array_slice($named ?: $folders, 0, WS_AI_PP_FOLDERS_MAX);

        if (!$shown) {
            return array('error' => 'There is no folder with pictures the person who asked may use.');
        }

        return array(
            'folders' => $shown,
            'more'    => count($named ?: $folders) - count($shown),
            'note'    => ($asked === '')
                ? 'Call this again with the id of the folder the request means. When it does not say which, ask in your answer.'
                : ($named ? 'More than one folder has that name: call this again with the id of the one meant, or ask in your answer.' : 'No folder with pictures of that name is open to the person who asked. These are.'),
        );
    }

    $folder = $named[0];
    $files = array_map('strval', (array) db_values("SELECT name FROM files WHERE " . pg_picker_where_for(pg_picker_kinds()['image'], $asker, (int) $folder['id']) . " ORDER BY name LIMIT " . WS_AI_PP_FILES_MAX));
    $products = ws_ai_pp_products(ws_ai_pp_starts($files));
    $found = ws_ai_pp_pair($files, $products);
    $more = $found['pairs'] ? pg_product_more_images(array_keys($found['pairs'])) : array();
    $names = array();

    foreach (array_keys($found['pairs']) as $id) {
        $products[$id]['images'] = ws_bulk_pictures_names(array_merge(array($products[$id]['image_name']), (array) ($more[$id] ?? array())));
        $names = array_merge($names, $products[$id]['images']);
    }

    $tiles = ws_bulk_pictures_placeholders($names);

    foreach (array_keys($found['pairs']) as $id) {
        $products[$id]['placeholders'] = ws_bulk_pictures_less($products[$id]['images'], ws_bulk_pictures_less($products[$id]['images'], $tiles));
    }

    $answer = array('folder' => $folder['name'], 'pictures' => count($files)) + ws_ai_pp_answer($found, $products, (int) ($args['offset'] ?? 0));

    if ($folder['pictures'] > count($files)) {
        $answer['not_read'] = $folder['pictures'] - count($files);
    }

    foreach ($answer['pairs'] as $row) {
        ws_ai_seen_record($state, 'product', $row['id']);
    }

    $answer['note'] = $answer['pairs']
        ? 'Propose these pairs with one propose_bulk_change: type product, action update, operation pictures, rows a JSON list of {"id", "images"} as given here, value add (they go after the pictures a product has; a placeholder gives way) or replace (in place of them). Where has is above 0 and the request does not say which, use add and say so.'
            . (isset($answer['next']) ? ' There are more products: once these are proposed, call this again with offset ' . $answer['next'] . ' for another card.' : '')
            . ' Name in your answer the files that could not be placed and why.'
        : 'No picture here is new to a product. Say so in your answer, and name the files that could not be placed.';

    return $answer;
}
