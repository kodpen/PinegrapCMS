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
 * @return string
 */
function ws_ai_pp_fold($text)
{
    return trim(preg_replace('/[._\-\s]+/', '-', strtolower(pg_ascii_file_name(trim((string) $text)))), '-');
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
        $code = ws_ai_pp_fold($product['name']);

        if ($code !== '') {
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
