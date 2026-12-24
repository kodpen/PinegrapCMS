<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The order of the Search Results widget's rows (its "Order of results" setting):
 * products first, pages first, or by relevance.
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
