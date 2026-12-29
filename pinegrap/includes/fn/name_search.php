<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The search of names: a person's or a company's name is found whether it
 * is typed with its marks, without them or in the two-letter form its
 * language gives them, and the other way round. "Ozturk" and "Oeztuerk" find
 * "Öztürk", "Öztürk" finds all three.
 *
 * It only finds. What decides that two records are one person (a contact
 * matched by e-mail, an import, a sign-in) never asks it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/name_search_rules.php');

/**
 * A column of names, as pg_list_search_where(), ws_text_like_sql() and
 * ws_ref_search_like_sql() take it.
 *
 * @param string $expr SQL expression, written into the query as it is, so
 *                     never from a request
 * @param string $in   the open subquery of another table's column
 *                     (pg_list_search_where()), '' for none
 * @return array
 */
function pg_name_search_column($expr, $in = '')
{
    return array('expr' => (string) $expr, 'name' => true) + (($in !== '') ? array('in' => (string) $in) : array());
}

/**
 * @param string[] $exprs
 * @return array[] pg_name_search_column() of each
 */
function pg_name_search_columns(array $exprs)
{
    return array_map('pg_name_search_column', array_values($exprs));
}

/**
 * @param mixed $column
 * @return bool whether it is a pg_name_search_column()
 */
function pg_name_search_is_column($column)
{
    return is_array($column) && !empty($column['name']);
}

/**
 * The marked letters each two-letter form stands for, over all languages.
 *
 * @return array two letters => lower-case letters
 */
function pg_name_search_pairs()
{
    static $pairs = null;

    if ($pairs === null) {
        $pairs = array();

        foreach (pg_name_search_rules() as $letters) {
            foreach ($letters as $letter => $pair) {
                $pairs[$pair][$letter] = $letter;
            }
        }

        $pairs = array_map('array_values', $pairs);
    }

    return $pairs;
}

/**
 * A text with its marked letters in the two-letter form, in lower case. İ,
 * I and ı become i.
 *
 * @param string        $text
 * @param string[]|null $only the forms to write (pg_name_search_held()),
 *                            null for all
 * @return string
 */
function pg_name_search_written($text, $only = null)
{
    $map = array();

    foreach (pg_name_search_pairs() as $pair => $letters) {
        if (($only === null) || in_array($pair, $only, true)) {
            $map += array_fill_keys($letters, $pair);
        }
    }

    $text = pg_list_search_fold($text);

    return $map ? strtr($text, $map) : $text;
}

/**
 * The word as it is looked for: in lower case, and in the two-letter form
 * when it holds a marked letter. ß is always ss.
 *
 * @param string $word
 * @return string[] one or two, the typed one first
 */
function pg_name_search_forms($word)
{
    $word = (string) $word;

    // A Mac may send a letter and its mark as two characters.
    if (preg_match('/\p{Mn}/u', $word) && class_exists('Normalizer', false)) {
        $word = (string) (Normalizer::normalize($word, Normalizer::FORM_C) ?: $word);
    }

    $typed = pg_name_search_written($word, array('ss'));

    return array_values(array_unique(array($typed, pg_name_search_written($typed))));
}

/**
 * @param string $form
 * @return string[] the two-letter forms a word of pg_name_search_forms() holds
 */
function pg_name_search_held($form)
{
    return array_values(array_filter(array_keys(pg_name_search_pairs()), function ($pair) use ($form) {
        return strpos($form, $pair) !== false;
    }));
}

/**
 * A cheap LIKE pattern that every name the form can be written as fits: a
 * two-letter form is '%', an i is '_' (utf8mb4_unicode_520_ci holds i and ı
 * for two letters). It is wider than the word, so what fits is read again.
 *
 * @param string   $form
 * @param string[] $held pg_name_search_held()
 * @return string
 */
function pg_name_search_wide_pattern($form, $held)
{
    $covered = array();

    foreach ($held as $pair) {
        for ($at = strpos($form, $pair); $at !== false; $at = strpos($form, $pair, $at + 1)) {
            $covered[$at] = $covered[$at + 1] = true;
        }
    }

    $pattern = '';
    $length = strlen($form);

    for ($at = 0; $at < $length; $at++) {
        $letter = $form[$at];

        if (!isset($covered[$at])) {
            $pattern .= ($letter === 'i') ? '_' : ((strpos('\\%_', $letter) !== false) ? '\\' . $letter : $letter);
        } elseif (!isset($covered[$at - 1])) {
            // Every letter of ue and aa folds to its first one; the œ of oe,
            // the æ of ae, the þ of th and the ß of ss do not.
            $alone = in_array(substr($form, $at, 2), array('ue', 'aa'), true) && !isset($covered[$at + 2]);
            $pattern .= ($alone ? $letter : '') . '%';
        }
    }

    return '%' . $pattern . '%';
}

/**
 * The condition that a name holds a word.
 *
 * utf8mb4_unicode_520_ci holds ø, ł, đ and ħ for o, l, d and h, which the
 * columns' own utf8mb4_unicode_ci does not, and every pair that one folds.
 * CONVERT lets it stand on a column or a connection of any charset, where
 * COLLATE alone ends in an error. A word with a two-letter form or an i is
 * asked in two steps: the wide pattern first, then the name written out the
 * same way, for the few rows that fit, so "Poet" finds "Pöt" and never "Pot".
 *
 * @param string $expr SQL expression, never from a request
 * @param string $word as typed
 * @return array array('sql' => '(…)', 'params' => its values)
 */
function pg_name_search_where($expr, $word)
{
    $name = 'CONVERT(' . $expr . ' USING utf8mb4)';
    $like = ' COLLATE utf8mb4_unicode_520_ci LIKE ?';
    $any = array();
    $params = array();
    $exact = true;

    foreach (pg_name_search_forms($word) as $form) {
        $held = pg_name_search_held($form);
        $with_i = (strpos($form, 'i') !== false);
        $exact = !$held && !$with_i;
        $written = $with_i ? 'REPLACE(' . $name . ", 'ı', 'i')" : $name;

        // REPLACE tells the two cases of a letter apart.
        foreach ($held as $pair) {
            foreach (pg_name_search_pairs()[$pair] as $letter) {
                foreach (array($letter, ($letter === 'ß') ? 'ẞ' : mb_strtoupper($letter, 'UTF-8')) as $case) {
                    $written = 'REPLACE(' . $written . ", '" . $case . "', '" . $pair . "')";
                }
            }
        }

        $any[] = $written . $like;
        $params[] = pg_list_like_pattern($form);
    }

    if ($exact) {
        return array('sql' => '(' . $any[0] . ')', 'params' => $params);
    }

    // The last form's pattern fits what the typed one finds too, so a name
    // that holds neither costs one comparison.
    array_unshift($params, pg_name_search_wide_pattern($form, $held));

    return array('sql' => '(' . $name . $like . ' AND (' . implode(' OR ', $any) . '))', 'params' => $params);
}

/**
 * pg_name_search_where() with its values written in, for a query built as
 * text.
 *
 * @param string $expr
 * @param string $word
 * @return string '(…)'
 */
function pg_name_search_sql($expr, $word)
{
    return pg_list_search_filled(pg_name_search_where($expr, $word));
}

/**
 * A name without its marks, in lower case, for a comparison in PHP.
 *
 * @param string $text
 * @return string
 */
function pg_name_search_plain($text)
{
    return strtr(pg_list_search_bare(pg_list_search_fold($text)), array(
        'ø' => 'o', 'ł' => 'l', 'đ' => 'd', 'ð' => 'd', 'ħ' => 'h',
        // What pg_list_search_bare() leaves on a server without intl.
        'å' => 'a', 'ã' => 'a', 'ă' => 'a', 'ą' => 'a', 'ā' => 'a', 'ć' => 'c', 'č' => 'c', 'ď' => 'd',
        'ě' => 'e', 'ę' => 'e', 'ė' => 'e', 'ē' => 'e', 'ģ' => 'g', 'ì' => 'i', 'ï' => 'i', 'ī' => 'i',
        'į' => 'i', 'ķ' => 'k', 'ļ' => 'l', 'ľ' => 'l', 'ĺ' => 'l', 'ń' => 'n', 'ň' => 'n', 'ņ' => 'n',
        'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ő' => 'o', 'ō' => 'o', 'ř' => 'r', 'ŕ' => 'r', 'ś' => 's',
        'š' => 's', 'ș' => 's', 'ť' => 't', 'ț' => 't', 'ţ' => 't', 'ù' => 'u', 'ů' => 'u', 'ű' => 'u',
        'ū' => 'u', 'ų' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ź' => 'z', 'ž' => 'z', 'ż' => 'z',
    ));
}

/**
 * Whether a name holds a word, by the rule of pg_name_search_where(), for a
 * list already read. nameHolds() of assets/js/workspace.js is its twin.
 *
 * @param string $name
 * @param string $word as typed; '' is in every name
 * @return bool
 */
function pg_name_search_matches($name, $word)
{
    foreach (pg_name_search_forms(trim((string) $word)) as $form) {
        $written = pg_name_search_written($name, pg_name_search_held($form));

        if (($form === '') || (mb_strpos(pg_name_search_plain($written), pg_name_search_plain($form), 0, 'UTF-8') !== false)) {
            return true;
        }
    }

    return false;
}

/**
 * An ORDER BY part that puts the names holding the word as it was typed
 * before those found by another spelling, for a search that answers a few
 * rows only. Letters that differ by a mark are one to the columns'
 * collation, so "Ozturk" and "Öztürk" stay side by side.
 *
 * @param string[] $exprs SQL expressions, never from a request
 * @param string   $word
 * @return string '(…) DESC, ', or '' when the word has one spelling only
 */
function pg_name_search_first_sql(array $exprs, $word)
{
    $forms = pg_name_search_forms($word);

    if ((count($forms) < 2) && !pg_name_search_held($forms[0])) {
        return '';
    }

    $like = " LIKE '" . e(pg_list_like_pattern($word)) . "'";

    return '(COALESCE(' . implode($like . ', 0) OR COALESCE(', $exprs) . $like . ', 0)) DESC, ';
}
