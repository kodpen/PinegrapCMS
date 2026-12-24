<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The order of the Search Results widget's rows (its "Order of results" setting):
 * products first, pages first, or by relevance; and the order of the shop's own
 * search, where the name that carries the typed text comes first.
 *
 * Relevance reads the title alone and knows no language: a title and a query
 * are folded the same way (letter case, accents, the dotted and dotless i,
 * ß and ss, the Arabic and Persian forms of one letter) and compared as text
 * within text, so a German compound, a Turkish ending, the Arabic article or
 * a Korean particle written on a word does not hide it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The widget's "Order of results" (cfg `result_order`): 'products', the default,
 * 'pages' or 'relevance'. Pure.
 *
 * @param mixed $cfg
 * @return string
 */
function pg_search_order_setting($cfg)
{
    $order = (is_array($cfg) && isset($cfg['result_order'])) ? $cfg['result_order'] : '';
    return in_array($order, array('pages', 'relevance'), true) ? $order : 'products';
}

/**
 * The widget's rows in the order chosen. The rows come as featured, catalog,
 * pages; featured rows stay first in every order, and rows that tie keep the
 * order they came in. Pure.
 *
 * @param array  $rows  rows with 'title' and 'group' (featured, catalog or pages)
 * @param string $query the search text
 * @param string $order pg_search_order_setting()
 * @return array
 */
function pg_search_order_rows(array $rows, $query, $order)
{
    if ($order !== 'pages' && $order !== 'relevance') return $rows;
    $terms = ($order === 'relevance') ? pg_search_order_terms($query) : null;
    // Placed in turn, not sorted: sort() is not stable before PHP 8.0.
    $places = array(array(), array(), array(), array());
    foreach ($rows as $r) {
        $group = isset($r['group']) ? $r['group'] : '';
        if ($group === 'featured') {
            $place = 0;
        } elseif ($order === 'pages') {
            $place = ($group === 'pages') ? 1 : 2;
        } else {
            $place = pg_search_title_rank(isset($r['title']) ? $r['title'] : '', $terms);
        }
        $places[$place][] = $r;
    }
    return array_merge($places[0], $places[1], $places[2], $places[3]);
}

/**
 * How well a title answers a query: 1 it holds the whole query, 2 it holds
 * every word of it, 3 neither. Pure.
 *
 * @param mixed $title
 * @param array $terms pg_search_order_terms()
 * @return int
 */
function pg_search_title_rank($title, array $terms)
{
    if ($terms['whole'] === '') return 3;
    $title = pg_search_order_fold($title);
    if ($title === '') return 3;
    if (strpos($title, $terms['whole']) !== false) return 1;
    foreach ($terms['words'] as $word) {
        if (strpos($title, $word) === false) return 3;
    }
    return 2;
}

/**
 * The step a found product or product group stands on in the shop's own
 * search: 0 the typed text is its whole code, 1 a name holds the whole text,
 * 2 a name holds every word of it, 3 the whole text stands elsewhere, 4 only
 * its words do. Pure.
 *
 * @param string[] $names the names the buyer sees: the item's own and, for a
 *                        variant set, its variants'
 * @param array    $terms pg_search_order_terms()
 * @param bool     $code  the typed text is the item's whole code
 * @param bool     $whole the whole text was found, not its words alone
 * @return int
 */
function pg_shop_search_step(array $names, array $terms, $code, $whole)
{
    if ($code) return 0;
    $step = 3;
    foreach ($names as $name) {
        $step = min($step, pg_search_title_rank($name, $terms));
        if ($step === 1) break;
    }
    return (($step === 3) && !$whole) ? 4 : $step;
}

/**
 * Keys in the order of their steps (pg_shop_search_step()); keys on one step
 * keep the order they came in. Pure.
 *
 * @param array $steps key => 0 to 4
 * @return array the keys
 */
function pg_shop_search_places(array $steps)
{
    // Placed in turn, not sorted: sort() is not stable before PHP 8.0.
    $places = array(array(), array(), array(), array(), array());
    foreach ($steps as $key => $step) $places[$step][] = $key;
    return array_merge($places[0], $places[1], $places[2], $places[3], $places[4]);
}

/**
 * The ids of the products the shop's search found, best match first. The
 * rows come in the listing's own order, each product once; they are read one
 * by one, so a database result is not copied into memory. Pure in the site's
 * source language.
 *
 * @param iterable $rows  id, name and short_description; is_code and is_whole
 *                        as pg_shop_search_step() reads them, a row without
 *                        them was found by the whole text and by no code
 * @param string   $query the typed text
 * @return int[]
 */
function pg_shop_search_ids($rows, $query)
{
    $terms = pg_search_order_terms($query);
    $steps = array();
    foreach ($rows as $row) {
        $name = pg_shop_search_name($row['short_description'], $row['name']);
        $steps[(int) $row['id']] = pg_shop_search_step(array($name), $terms, !empty($row['is_code']), !isset($row['is_whole']) || $row['is_whole']);
    }
    return pg_shop_search_places($steps);
}

/**
 * The name the buyer sees on the card of a product or a product group, in
 * the language the page is served in. The translation is looked up without
 * being counted as a text of the page: most of the names a search ranks are
 * never drawn.
 *
 * @param string|null $short_description
 * @param string|null $name the Product ID / SKU, shown when there is no other
 * @return string
 */
function pg_shop_search_name($short_description, $name)
{
    $shown = pg_product_store_name($short_description, $name);
    if (!pg_tr_active()) return $shown;
    pg_tr_load();
    $language = pg_tr_language();
    // The whole language at once, not a query for every name.
    if (pg_tr_map_if_loaded($language) === null) pg_tr_map_load($language);
    $text = pg_tr_normalize($shown, 'text');
    if ($text === '' || !pg_tr_translatable($text)) return $shown;
    $found = pg_tr_lookup(pg_tr_hash($text, 'text'), $language);
    return ($found === null) ? $shown : (string) $found['text'];
}

/**
 * The items of a classic catalog page's search, best match first. They come
 * from get_catalog_search_results(), which lists what only the words found
 * last, so that part of the order is kept here. A variant set is also read by
 * its variants' names and codes.
 *
 * @param array  $items get_catalog_search_results()
 * @param string $query the typed text
 * @return array
 */
function pg_shop_search_items(array $items, $query)
{
    if (count($items) < 2) return $items;
    $terms = pg_search_order_terms($query);
    $groups = array();
    foreach ($items as $item) {
        if ($item['type'] === 'product group') $groups[] = (int) $item['id'];
    }
    // The products whose whole code was typed, and the groups they are in.
    $coded = array('product' => array(), 'product group' => array());
    foreach (db_items("SELECT products.id, xref.product_group
        FROM products
        LEFT JOIN products_groups_xref xref ON xref.product = products.id
        WHERE products.enabled = 1
          AND " . pg_product_search_whole_sql($query, 'products', null, false)) as $row) {
        $coded['product'][(int) $row['id']] = true;
        $coded['product group'][(int) $row['product_group']] = true;
    }
    $variants = array();
    if ($groups) {
        foreach (db_items("SELECT xref.product_group, products.name, products.short_description
            FROM products_groups_xref xref
            INNER JOIN products ON products.id = xref.product
            WHERE products.enabled = 1
              AND xref.product_group IN (" . implode(',', $groups) . ")") as $row) {
            $variants[(int) $row['product_group']][] = pg_shop_search_name($row['short_description'], $row['name']);
        }
    }
    $steps = array();
    foreach ($items as $key => $item) {
        $id = (int) $item['id'];
        $names = array(pg_shop_search_name($item['short_description'], $item['name']));
        if ($item['type'] === 'product group' && isset($variants[$id])) $names = array_merge($names, $variants[$id]);
        $steps[$key] = pg_shop_search_step($names, $terms, isset($coded[$item['type']][$id]), true);
    }
    $ordered = array();
    foreach (pg_shop_search_places($steps) as $key) $ordered[] = $items[$key];
    return $ordered;
}

/**
 * A query as pg_search_title_rank() compares it, folded: 'whole', its text
 * without search operators, and 'words', each of its words. A quoted phrase
 * is one word; a word excluded with a leading "-" is left out. Pure.
 *
 * @param mixed $query
 * @return array
 */
function pg_search_order_terms($query)
{
    $whole = array();
    $words = array();
    preg_match_all('/([+\-]?)"([^"]*)"|(\S+)/u', (string) $query, $matches, PREG_SET_ORDER);
    foreach ($matches ? $matches : array() as $m) {
        $quoted = !isset($m[3]);
        $text = $quoted ? $m[2] : $m[3];
        if ($quoted ? ($m[1] === '-') : ($text[0] === '-')) continue;
        $text = pg_search_order_fold($text);
        if ($text === '') continue;
        $whole[] = $text;
        if ($quoted) {
            $words[] = $text;
            continue;
        }
        foreach (explode(' ', $text) as $word) {
            foreach (pg_search_order_word_parts($word) as $part) $words[] = $part;
        }
    }
    return array('whole' => implode(' ', $whole), 'words' => array_values(array_unique($words)));
}

/**
 * The words inside a run of letters written without spaces, for Chinese and
 * Japanese: ideographs are read in pairs, the usual length of a word there,
 * katakana as one word, and hiragana, which joins the words as "of" and
 * "to" do, only when there is nothing else. Any other word comes back alone,
 * a run of Thai, Lao, Khmer or Burmese among them: finding its words takes a
 * dictionary. Pure.
 *
 * @param string $word a folded word
 * @return string[]
 */
function pg_search_order_word_parts($word)
{
    if (!preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $word)) return array($word);
    preg_match_all('/(\p{Han}+)|(\p{Hiragana}+)|[\p{Katakana}\x{30FC}]+|[^\p{Han}\p{Hiragana}\p{Katakana}\x{30FC}]+/u', $word, $runs, PREG_SET_ORDER);
    $parts = array();
    $joining = array();
    foreach ($runs as $run) {
        if (isset($run[2]) && $run[2] !== '') {
            $joining[] = $run[0];
        } elseif (isset($run[1]) && $run[1] !== '') {
            preg_match_all('/..?/u', $run[0], $pairs);
            foreach ($pairs[0] as $pair) $parts[] = $pair;
        } else {
            $parts[] = $run[0];
        }
    }
    return $parts ? $parts : $joining;
}

/**
 * A text folded for comparing: lower case, without accents and vowel marks,
 * one letter for i, ı, I and İ, "ss" for ß, one form for a letter Arabic and
 * Persian keyboards write differently, apostrophes gone and everything else
 * between words one space. Without the intl extension accents stay, so a
 * word matches as it is written. '' for a text that is not UTF-8. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_search_order_fold($text)
{
    $text = (string) $text;
    // A title in plain English letters needs none of the steps below.
    if (!preg_match('/[\x80-\xFF]/', $text)) {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', str_replace("'", '', strtolower($text))));
    }
    if (!preg_match('//u', $text)) return '';
    $intl = class_exists('Normalizer', false);
    if ($intl) $text = (string) Normalizer::normalize($text, Normalizer::FORM_KD);
    $text = mb_strtolower($text, 'UTF-8');
    // The marks of the Latin, Greek, Cyrillic, Hebrew and Arabic scripts, the
    // Arabic stretching line, joiners and apostrophes. Other scripts' marks
    // tell words apart (Japanese ka and ga, the vowels of Hindi and Thai).
    $text = (string) preg_replace('/[\x{0300}-\x{036F}\x{0591}-\x{05C7}\x{0610}-\x{061A}\x{0640}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{00AD}\x{200B}-\x{200F}\x{2060}\'\x{2018}\x{2019}\x{02BC}]+/u', '', $text);
    if ($intl) $text = (string) Normalizer::normalize($text, Normalizer::FORM_C);
    $text = strtr($text, array(
        'ı' => 'i', 'ß' => 'ss', 'ς' => 'σ',
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ؤ' => 'و', 'ئ' => 'ی',
        'ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', 'ة' => 'ه',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ));
    return trim((string) preg_replace('/[^\p{L}\p{N}\p{M}]+/u', ' ', $text));
}
