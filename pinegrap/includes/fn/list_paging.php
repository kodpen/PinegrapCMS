<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The parts the panel's big lists share with the list table driver
 * (includes/fn/list_table.php): the page number, the search box read as
 * every word somewhere in the row, the sort state, and a row written once as
 * cells.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/name_search.php');

/**
 * A list's remembered filter value checked against the ids its pick list
 * offers. An id that is no longer offered (the record was deleted, or the
 * user lost access to it) selects no option, so the browser shows the first
 * one, '[All] (N)', while the WHERE clause still narrows to the gone id and
 * the list comes up empty. Such a value falls back to '[All]'.
 *
 * @param mixed  $value the remembered value
 * @param array  $ids   the ids the pick list offers
 * @param string $all   the value that stands for every record
 * @return string
 */
function pg_list_filter_known($value, array $ids, $all = '[All]')
{
    if (!is_string($value) || ($value === $all)) {
        return is_string($value) ? $value : $all;
    }

    foreach ($ids as $id) {
        if ((string) $id === $value) {
            return $value;
        }
    }

    return $all;
}

/**
 * The page number a list screen's address asks for (?screen=N), counted
 * from 1. Anything but a whole number of 1 or more is the first page. The
 * value is compared as a float before it becomes an integer: 1e400 is INF
 * and 1e19 is past PHP_INT_MAX, and both cast to 0, which made the offset
 * negative and broke the query and the pager. A number past $max is held at
 * $max, so the offset stays an integer that LIMIT accepts.
 *
 * @param mixed $value the page asked for
 * @param int   $max   the highest page number handed back
 * @return int 1 to $max
 */
function pg_list_page_number($value, $max = 1000000)
{
    $max = max(1, (int) $max);

    if (!is_scalar($value) || is_bool($value) || !is_numeric($value)) {
        return 1;
    }

    $number = (float) $value;

    if (is_nan($number) || ($number < 1) || ($number != floor($number))) {
        return 1;
    }

    return ($number >= $max) ? $max : (int) $number;
}

/**
 * A page number held to the pages a list has: 1 to ceil(total / per_page),
 * or 1 when the list is empty or a page holds no rows. A screen that reloads
 * after rows left the list (a bulk accept keeps ?page=N) shows its last page
 * instead of an empty one past the end.
 *
 * @param mixed $page     the page asked for, counted from 1
 * @param mixed $total    the rows of the list
 * @param mixed $per_page the rows of one page
 * @return int
 */
function pg_list_page_clamp($page, $total, $per_page)
{
    $page = (int) $page;
    $total = (int) $total;
    $per_page = (int) $per_page;

    if (($per_page <= 0) || ($total <= 0) || ($page < 1)) {
        return 1;
    }

    return min($page, (int) ceil($total / $per_page));
}

/**
 * The words of a search box:
 * at spaces, with a "quoted phrase" kept as one word. A phrase may open
 * with " or “ and close with " or ” (a phone's smart punctuation); a quote
 * that closes no phrase is dropped from its word, as pgListTurkishMatch()
 * reads the same box in a list printed whole. A !"quoted phrase" is one
 * word that keeps its ! (pg_list_table_search_where() leaves out the rows
 * holding it). Empty words and repeats are dropped; at most ten words of
 * the first 200 characters count.
 *
 * @param mixed $value  the search box
 * @param bool  $phones a phone number typed with spaces is one word
 *                      (pg_list_search_phone_words()); for a list that has a
 *                      phone search column (pg_list_table_search_terms())
 * @return array list of strings
 */
function pg_list_search_terms($value, $phones = false)
{
    if (!is_scalar($value)) {
        return array();
    }

    $value = mb_substr(trim((string) $value), 0, 200, 'UTF-8');

    if ($value === '') {
        return array();
    }

    preg_match_all('/(!?)["“]([^"“”]*)["”]|(\S+)/u', $value, $matches, PREG_SET_ORDER);

    if ($phones) {
        $matches = pg_list_search_phone_words($matches);
    }

    $terms = array();

    foreach ($matches as $match) {
        $term = isset($match[3]) ? trim(str_replace(array('"', '“', '”'), '', $match[3])) : $match[1] . trim($match[2]);

        if (($term === '') || in_array($term, $terms, true)) {
            continue;
        }

        $terms[] = $term;

        if (count($terms) === 10) {
            break;
        }
    }

    return $terms;
}

/**
 * The pieces of a search box with a phone number typed in groups put back
 * together: "Ali +90 532 000 00 01" is Ali and one number. Neighbouring
 * pieces of digits and phone separators are joined when they make a whole
 * number: ten digits or more (pg_phone_search_digits()), nine with the
 * calling code before them (+298 123 456), eight in the dialled form of a
 * short area code (030 123456, 01 234 5678). Eight or nine digits with
 * neither stay words, as they may be a tax number. A + begins a new
 * number. A piece that is a whole number by itself takes only a country code or
 * the leading 0 before it, so a postcode or a second number beside it stays
 * a word of its own. Quoted phrases and !words are left as they are.
 *
 * @param array $matches the matches of pg_list_search_terms()'s pattern
 * @return array the same, a joined number in one match
 */
function pg_list_search_phone_words(array $matches)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');

    $separators = pg_sms_number_separators();
    $answer = array();
    $run = array();

    $close = function () use (&$run, &$answer) {
        $long = false;

        foreach ($run as $piece) {
            $long = $long || (strlen(ltrim($piece['digits'], '+')) >= 10);
        }

        $number = implode(' ', array_column($run, 'text'));
        $typed = implode('', array_column($run, 'digits'));
        $whole = 10;

        if (preg_match('/^(?:\+|00)[1-9]/', $typed)) {
            $whole = 9;
        } elseif ($run && preg_match('/^0[1-9]\d{0,2}$/D', $run[0]['digits'])) {
            $whole = 8;
        }

        $joins = (count($run) > 1)
            && (strlen(pg_phone_search_digits($number)) >= $whole)
            && (!$long || ((count($run) === 2) && preg_match('/^(?:\+\d{1,3}|0|90|00\d{1,3})$/D', $run[0]['digits'])));

        if ($joins) {
            $answer[] = array($number, '', '', $number);
        } else {
            foreach ($run as $piece) {
                $answer[] = $piece['match'];
            }
        }

        $run = array();
    };

    foreach ($matches as $match) {
        $digits = isset($match[3]) ? str_replace($separators, '', $match[3]) : null;

        if (($digits === null) || !preg_match('/^\+?\d*$/D', $digits)) {
            $close();
            $answer[] = $match;
            continue;
        }

        if (substr($digits, 0, 1) === '+') {
            $close();
        }

        $run[] = array('text' => $match[3], 'digits' => $digits, 'match' => $match);
    }

    $close();

    return $answer;
}

/**
 * A word as a LIKE pattern that finds it anywhere in a value: the LIKE
 * wildcards and the escape character in it stand for themselves. The
 * pattern is a value to bind (db_q()), never text for the query.
 *
 * @param string $term
 * @return string
 */
function pg_list_like_pattern($term)
{
    return '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string) $term) . '%';
}

/**
 * The charset a list search matches I and ı in under Turkish case rules:
 * the connection's ('utf8' for a utf8/utf8mb3 connection, else 'utf8mb4')
 * when the panel or the pages are in Turkish, '' otherwise or without a
 * connection.
 *
 * @return string
 */
function pg_list_search_turkish_charset()
{
    $turkish = (strtolower(substr((string) lang(array('info' => '')), 0, 2)) === 'tr')
        || (function_exists('pg_tr_source_language') && (strtolower(substr((string) pg_tr_source_language(), 0, 2)) === 'tr'));

    return $turkish ? pg_list_search_connection_charset() : '';
}

/**
 * The connection's charset as CONVERT() names it: 'utf8' for a utf8/utf8mb3
 * connection, else 'utf8mb4'; '' without a connection.
 *
 * @return string
 */
function pg_list_search_connection_charset()
{
    if (!class_exists('db', false) || !isset(db::$con) || !db::$con) {
        return '';
    }

    $charset = strtolower((string) @mysqli_character_set_name(db::$con));

    return in_array($charset, array('utf8', 'utf8mb3'), true) ? 'utf8' : 'utf8mb4';
}

/**
 * A search word folded the Turkish way for a list search: İ, I and ı become
 * i, the rest is lower cased, so "YILDIZ", "yildiz" and "Yıldız" are one
 * word (the rule of ws_fold()). One letter for one letter.
 *
 * @param string $text
 * @return string
 */
function pg_list_search_fold($text)
{
    return mb_strtolower(str_replace(array('İ', 'I', 'ı'), 'i', (string) $text), 'UTF-8');
}

/**
 * A search word as it may be written: with ß as ss, œ as oe and æ as ae, and
 * each the other way round. LIKE compares letter by letter, so "WEISSGERBER"
 * never found "Weißgerber", nor "coeur" typed on a French keyboard "Cœur".
 * Pure.
 *
 * @param string $term
 * @return string[] the word as typed first
 */
function pg_list_search_spellings($term)
{
    $term = (string) $term;
    $forms = array($term, str_replace(array('ß', 'ẞ'), 'ss', $term), (string) preg_replace('/ẞ|ss/iu', 'ß', $term));

    foreach (array('œ' => 'oe', 'æ' => 'ae') as $letter => $letters) {
        $forms[] = (string) preg_replace('/' . $letter . '/iu', $letters, $term);
        $forms[] = (string) preg_replace('/' . $letters . '/iu', $letter, $term);
    }

    return array_values(array_unique($forms));
}

/**
 * Text with its marks stripped for a list search's label match: Ş is S, é
 * is e, İ is I (ı has no mark and stays). The columns are searched under the
 * connection's accent-insensitive collation and a list printed whole strips
 * the marks too (pgListTurkishMatch()), so a shown label is matched the same
 * way. Case is left alone.
 *
 * @param string $text
 * @return string
 */
function pg_list_search_bare($text)
{
    $text = (string) $text;

    if (class_exists('Normalizer', false)) {
        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);

        if (is_string($decomposed)) {
            return (string) preg_replace('/\p{Mn}+/u', '', $decomposed);
        }
    }

    return strtr($text, array(
        'Ş' => 'S', 'ş' => 's', 'Ç' => 'C', 'ç' => 'c', 'Ğ' => 'G', 'ğ' => 'g', 'Ö' => 'O', 'ö' => 'o',
        'Ü' => 'U', 'ü' => 'u', 'İ' => 'I', 'Â' => 'A', 'â' => 'a', 'Î' => 'I', 'î' => 'i', 'Û' => 'U',
        'û' => 'u', 'É' => 'E', 'é' => 'e', 'È' => 'E', 'è' => 'e', 'Ê' => 'E', 'ê' => 'e', 'Ë' => 'E',
        'ë' => 'e', 'Á' => 'A', 'á' => 'a', 'À' => 'A', 'à' => 'a', 'Ä' => 'A', 'ä' => 'a', 'Í' => 'I',
        'í' => 'i', 'Ó' => 'O', 'ó' => 'o', 'Ú' => 'U', 'ú' => 'u', 'Ñ' => 'N', 'ñ' => 'n',
    ));
}

/**
 * A typed product code without its dashes, slashes, dots and blanks:
 * "ab1200 3" and "AB-1200/3" are both "ab12003", with I, İ, ı and i as one
 * letter. '' for a text that is no code: another sign in it, no digit, an
 * amount of money (1.234,50), under three characters, or under five without
 * a letter (a number that short would match across the dashes of codes it
 * has nothing to do with).
 *
 * @param string $term
 * @return string
 */
function pg_list_search_code($term)
{
    // Invisible marks (a right-to-left mark, a zero width space) come along
    // when a code is copied out of a page.
    $term = (string) preg_replace('/\p{Cf}+/u', '', (string) $term);

    if (!preg_match('/^[\p{L}\p{M}\p{N}\s\-\x{2010}-\x{2014}\/._,:+()]+$/u', $term)
        || preg_match('/^\s*(?:\d+(?:[.,]\d{3})*[.,]\d{1,2}|\d{1,3}(?:[.,]\d{3})+)\s*$/', $term)) {
        return '';
    }

    $code = (string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', $term);
    $least = preg_match('/\p{L}/u', $code) ? 3 : 5;

    return ((mb_strlen($code, 'UTF-8') >= $least) && preg_match('/\d/', $code)) ? pg_list_search_fold($code) : '';
}

/**
 * The SQL of a product code column read as pg_list_search_code() reads the
 * typed one; '' for a column that holds no such code. The signs are the ones
 * codes are written with; a code holding another sign is still found as it
 * is written. Search keywords, where the codes a part replaces are kept,
 * stay apart: their blanks and commas are left in.
 *
 * @param string      $column  a trusted column name
 * @param string      $charset the connection charset, '' leaves out the İ/ı fold
 * @param string|null $as      the code column $column is read as, when it is
 *                             written otherwise (p.name is products.name)
 * @return string
 */
function pg_list_search_code_sql($column, $charset, $as = null)
{
    $signs = array('-', '/', '.', '_', ':', '+', '(', ')');
    $as = ($as === null) ? $column : $as;

    if (in_array($as, array('products.name', 'products.gtin', 'products.mpn', 'product_barcodes.barcode'), true)) {
        $signs = array_merge($signs, array(' ', ',', '–', "\u{00A0}"));
    } elseif ($as !== 'products.keywords') {
        return '';
    }

    $sql = ((string) $charset !== '')
        ? 'REPLACE(REPLACE(CONVERT(' . $column . ' USING ' . $charset . "), 'İ', 'i'), 'ı', 'i')"
        : $column;

    foreach ($signs as $sign) {
        $sql = 'REPLACE(' . $sql . ", '" . $sign . "', '')";
    }

    return $sql;
}

/**
 * The columns every product search looks a word up in, for
 * pg_list_search_where(). This is the one list: a search a person types a
 * product into asks this function, pg_product_search_sql() or
 * pg_product_search_whole_sql() and writes no LIKE of its own, so a code
 * added here is found everywhere (tests/product_search_doors_test.php).
 *
 * - 'panel': the ID / SKU, the name, MPN, GTIN and the barcodes; for people
 *   and keys that may read the product's codes.
 * - 'site': MPN, GTIN and the brand, which a product's own page gives out;
 *   never the barcodes, which are the shop's own. The caller keeps to the products a
 *   visitor may see.
 * - 'options': the labels of the product's attribute options.
 *
 * @param string    $where    'panel', 'site' or 'options'
 * @param string    $alias    the name the query gives the products table
 * @param bool|null $barcodes the barcodes table is there; null looks
 * @return array
 */
function pg_product_search_columns($where = 'panel', $alias = 'products', $barcodes = null)
{
    if ($where === 'options') {
        return array(array(
            'expr' => 'search_options.label',
            'code' => 'products.keywords',
            'in' => $alias . '.id IN (SELECT search_xref.product_id FROM products_attributes_xref AS search_xref'
                . ' INNER JOIN product_attribute_options AS search_options ON search_options.id = search_xref.option_id WHERE ',
        ));
    }

    $columns = array();

    if ($where === 'panel') {
        $columns[] = array('expr' => $alias . '.name', 'code' => 'products.name');
        $columns[] = $alias . '.short_description';
    }

    $columns[] = array('expr' => $alias . '.mpn', 'code' => 'products.mpn');
    $columns[] = array('expr' => $alias . '.gtin', 'code' => 'products.gtin');

    if ($where === 'site') {
        $columns[] = $alias . '.brand';
    } else {
        if ($barcodes === null) {
            $barcodes = function_exists('pg_schema_has') && pg_schema_has('product_barcodes', 'barcode');
        }

        if ($barcodes) {
            // Read once for the whole query, not once a product.
            $columns[] = array(
                'expr' => 'search_barcodes.barcode',
                'code' => 'product_barcodes.barcode',
                'in' => $alias . '.id IN (SELECT search_barcodes.product_id FROM product_barcodes AS search_barcodes WHERE ',
            );
        }
    }

    return $columns;
}

/**
 * The condition of one column of pg_product_search_columns(): the word as
 * typed, and the code without its signs. Pure.
 *
 * A GTIN and a barcode are long numbers any short one is found somewhere in:
 * four digits are looked for at their end, as people read them out, and
 * fewer only as the whole number. A UPC is the same number as the EAN with a
 * 0 in front, so the zeros in front of 12 to 14 digits are not asked for. A
 * book is found by either of its two numbers (pg_isbn_twin()).
 *
 * @param string $term
 * @param array  $column  array('expr' => SQL expression, 'code' => the code
 *                        column it is read as, 'in' => the open subquery the
 *                        condition stands in)
 * @param string $charset the connection charset, '' leaves out the İ/ı fold
 * @return array array('sql' => '(…)' or '', 'params' => array)
 */
function pg_product_search_column_where($term, $column, $charset)
{
    $term = (string) $term;
    $code = pg_list_search_code($term);
    $number = in_array($column['code'], array('products.gtin', 'product_barcodes.barcode'), true);
    $pattern = pg_list_like_pattern($term);

    if ($number && preg_match('/^[0-9]{1,4}$/', trim($term))) {
        $pattern = ((strlen(trim($term)) === 4) ? '%' : '') . trim($term);
    }

    if (($column['code'] !== 'products.keywords') && preg_match('/^(?=[0-9]{12,14}$)0+([0-9]{8,})$/', $code, $match)) {
        $code = $match[1];
    }

    $parts = array($column['expr'] . ' LIKE ?');
    $params = array($pattern);

    if (((string) $charset !== '') && preg_match('/[iIıİ]/u', $term)) {
        $parts[] = 'REPLACE(REPLACE(CONVERT(' . $column['expr'] . ' USING ' . $charset . "), 'İ', 'i'), 'ı', 'i') LIKE ?";
        $params[] = pg_list_like_pattern(pg_list_search_fold($term));
    }

    if ($code !== '') {
        $parts[] = pg_list_search_code_sql($column['expr'], $charset, $column['code']) . ' LIKE ?';
        $params[] = pg_list_like_pattern($code);
    }

    if ($column['code'] !== 'products.keywords') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/isbn.php');
        $twin = pg_isbn_twin($code);

        if ($twin !== '') {
            $parts[] = pg_list_search_code_sql($column['expr'], $charset, $column['code']) . ' LIKE ?';
            $params[] = $twin;
        }
    }

    $sql = '(' . implode(' OR ', $parts) . ')';

    return array('sql' => isset($column['in']) ? '(' . $column['in'] . $sql . '))' : $sql, 'params' => $params);
}

/**
 * The text to look for whole: what stands between the quotes when all of it
 * is put in quotes, straight or as a phone writes them, else the text as
 * typed. A single mark (12") belongs to the text. Pure.
 *
 * @param string $query
 * @return string
 */
function pg_list_search_phrase($query)
{
    return preg_match('/^\s*["\x{201C}-\x{201F}\x{00AB}](.*[^\s].*)["\x{201C}-\x{201F}\x{00BB}]\s*$/usD', (string) $query, $phrase)
        ? trim($phrase[1])
        : (string) $query;
}

/**
 * The words of a product search that are also looked for each on its own, so
 * "kapak büyük" finds "Kapak Contası Büyük". None for one word, a text in
 * quotes (a phrase) and more than eight words. Pure.
 *
 * @param string $query as typed
 * @return string[] two to eight words, or none
 */
function pg_product_search_words($query)
{
    $query = (string) $query;

    if ((strpos($query, '"') !== false) || (pg_list_search_phrase($query) !== $query)) {
        return array();
    }

    // A dash standing alone between two words is no word.
    $words = array_values(array_unique((array) preg_grep('/[\p{L}\p{N}]/u', (array) preg_split('/\s+/u', trim($query)))));

    if ((count($words) < 2) || (count($words) > 8)) {
        return array();
    }

    // The rarest first, so a product is given up at its first word: a word
    // with a digit, then the longer one.
    $order = array_flip($words);

    usort($words, function ($a, $b) use ($order) {
        return (preg_match('/\d/', $b) <=> preg_match('/\d/', $a))
            ?: (mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'))
            ?: ($order[$a] <=> $order[$b]);
    });

    return $words;
}

/**
 * The condition of a product search over some columns: the whole text in one
 * of them or, where several words are typed, every word in any of them.
 * What only the words find is sorted below by the caller. Pure.
 *
 * @param string $query
 * @param array  $columns as pg_list_search_where() takes them
 * @param string $charset
 * @return array array('sql' => '(…)', 'params' => array)
 */
function pg_product_search_where($query, $columns, $charset)
{
    $where = pg_list_search_where(array(pg_list_search_phrase($query)), $columns, array(), (string) $charset);
    $words = pg_product_search_words($query);

    if (!$words) {
        return $where;
    }

    $each = pg_list_search_where($words, $columns, array(), (string) $charset);

    return array('sql' => '(' . $where['sql'] . ' OR (' . $each['sql'] . '))', 'params' => array_merge($where['params'], $each['params']));
}

/**
 * The condition of a product search with its values written in, for a query
 * built as text: the text typed, whole or word by word
 * (pg_product_search_where()), in any column of pg_product_search_columns().
 * Pure apart from e() when the last two arguments are given.
 *
 * @param string      $query    as typed; '' matches every product
 * @param string      $alias    the name the query gives the products table
 * @param string      $where    'panel', 'site' or 'options'
 * @param string[]    $more     further columns of the query, never input
 * @param string|null $charset  null asks pg_list_search_connection_charset()
 * @param bool|null   $barcodes null looks for the barcodes table
 * @return string '(…)'
 */
function pg_product_search_sql($query, $alias = 'products', $where = 'panel', $more = array(), $charset = null, $barcodes = null)
{
    $query = mb_substr(trim((string) $query), 0, 100, 'UTF-8');

    if ($query === '') {
        return '(1 = 1)';
    }

    $charset = ($charset === null) ? pg_list_search_connection_charset() : (string) $charset;

    return pg_list_search_filled(pg_product_search_where($query, array_merge(pg_product_search_columns($where, $alias, $barcodes), $more), $charset));
}

/**
 * The condition of the products a code names as a whole, its signs aside: a
 * scan or a typed code that must be one product, never a part of another
 * one's code. The ID / SKU, MPN, GTIN and barcodes; a UPC is the EAN with a
 * 0 in front, and a ten-digit ISBN is the 978 number of the same book. Pure
 * apart from e() when the last two arguments are given.
 *
 * @param string      $query    as typed; '' matches no product
 * @param string      $alias
 * @param string|null $charset
 * @param bool|null   $barcodes
 * @return string '(…)'
 */
function pg_product_search_whole_sql($query, $alias = 'products', $charset = null, $barcodes = null)
{
    $query = trim((string) $query);

    if ($query === '') {
        return '(1 = 0)';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/isbn.php');
    $code = pg_list_search_code($query);
    $twin = pg_isbn_twin($code);
    $charset = ($charset === null) ? pg_list_search_connection_charset() : (string) $charset;
    $parts = array();

    foreach (pg_product_search_columns('panel', $alias, $barcodes) as $column) {
        if (!is_array($column)) {
            continue;
        }

        $stored = pg_list_search_code_sql($column['expr'], $charset, $column['code']);
        $same = '(' . $column['expr'] . " = '" . e($query) . "')";

        if (preg_match('/^[0-9]{12,14}$/', $code)) {
            $same .= ' OR ((CHAR_LENGTH(' . $stored . ') BETWEEN 11 AND 14) AND (LPAD(' . $stored . ", 14, '0') = '" . str_pad($code, 14, '0', STR_PAD_LEFT) . "'))";
        } elseif ($code !== '') {
            $same .= ' OR (' . $stored . " = '" . e($code) . "')";
        }

        if ($twin !== '') {
            $same .= ' OR (' . $stored . " = '" . $twin . "')";
        }

        $parts[] = '(' . (isset($column['in']) ? $column['in'] . '(' . $same . '))' : $same) . ')';
    }

    return '(' . implode(' OR ', $parts) . ')';
}

/**
 * How well a found product matches, as a SQL number: 0 its ID / SKU, MPN,
 * GTIN or barcode is the typed text, 1 the text stands in its ID / SKU or
 * name, 2 in another code, 3 only its words were found.
 *
 * @param string    $query
 * @param string    $alias
 * @param bool|null $barcodes
 * @return string
 */
function pg_product_search_rank_sql($query, $alias = 'products', $barcodes = null)
{
    $query = mb_substr(trim((string) $query), 0, 100, 'UTF-8');

    if ($query === '') {
        return '0';
    }

    $like = e(pg_list_like_pattern($query));
    $rest = '2';

    if (pg_product_search_words($query)) {
        $columns = pg_product_search_columns('panel', $alias, $barcodes);
        $rest = 'WHEN ' . pg_list_search_filled(pg_list_search_where(array($query), $columns, array(), pg_list_search_connection_charset())) . ' THEN 2 ELSE 3';
    }

    return 'CASE WHEN ' . pg_product_search_whole_sql($query, $alias, null, $barcodes) . ' THEN 0'
        . ' WHEN ' . $alias . ".name LIKE '" . $like . "' OR " . $alias . ".short_description LIKE '" . $like . "' THEN 1 "
        . (($rest === '2') ? 'ELSE 2' : $rest) . ' END';
}

/**
 * The sort of a short product list, the best match first
 * (pg_product_search_rank_sql()), so a part of somebody's barcode or a word
 * never pushes a product out of the ten lines a box shows.
 *
 * @param string    $query
 * @param string    $alias
 * @param bool|null $barcodes
 * @return string SQL ending in a comma, before the caller's own sort
 */
function pg_product_search_order_sql($query, $alias = 'products', $barcodes = null)
{
    return (trim((string) $query) === '') ? '' : pg_product_search_rank_sql($query, $alias, $barcodes) . ', ';
}

/**
 * A condition of pg_list_search_where() with its values written in as
 * escaped literals. The placeholders are its only "?": the columns are
 * trusted names. Pure apart from e(), which adds slashes without a
 * connection.
 *
 * @param array $where array('sql', 'params')
 * @return string
 */
function pg_list_search_filled($where)
{
    $pieces = explode('?', $where['sql']);
    $sql = array_shift($pieces);

    foreach ($pieces as $index => $piece) {
        $sql .= "'" . e(isset($where['params'][$index]) ? (string) $where['params'][$index] : '') . "'" . $piece;
    }

    return $sql;
}

/**
 * The condition that a visitor's search text stands in a column, for a query
 * built as text. I, İ, ı and i are one letter, as in the shop's search
 * (pg_catalog_search_condition()): "ışık" and "ISIK" find "Işık". Folding
 * only adds matches, so it runs whatever the site's language. Pure apart
 * from e() when $charset is given.
 *
 * @param string      $column  SQL expression, written into the query as it is
 * @param string      $query   as typed
 * @param string|null $charset null asks pg_list_search_connection_charset()
 * @return string '(…)'
 */
function pg_list_search_text_sql($column, $query, $charset = null)
{
    $charset = ($charset === null) ? pg_list_search_connection_charset() : (string) $charset;

    return pg_list_search_filled(pg_list_search_where(array((string) $query), array((string) $column), array(), $charset));
}

/**
 * The search condition of a list: every word must be found in one of the
 * columns, or name one of the labels a column shows for a stored value (a
 * role number shown as "Manager"). Answers '' and no values when there is
 * no word.
 *
 * @param array $terms   pg_list_search_terms()'s answer
 * @param array $columns SQL expressions the words are looked for in; written
 *                       into the query as they are, so never from a request.
 *                       A column may instead be array('expr' => SQL
 *                       expression, 'term' => callable): the callable turns
 *                       the word into what the column holds (a shown amount
 *                       into stored digits), or answers '' when the word
 *                       cannot be in that column. A column of another table
 *                       is array('expr' => its SQL, 'in' => 'id IN (SELECT …
 *                       WHERE …'), the open subquery its condition is added
 *                       to, read once instead of for each row; its 'expr'
 *                       may be a column with a 'term' itself, and its 'and'
 *                       a condition that costs a lookup for each row, asked
 *                       after the word and so of the matching rows only.
 *                       A 'can' beside any of these is a callable that takes
 *                       the word and answers whether to look in the column;
 *                       array('expr' => SQL, 'can' => callable) is a plain
 *                       column otherwise. A product
 *                       code column is written by pg_product_search_columns(),
 *                       a column of names by pg_name_search_column()
 * @param array $labels  list of array('expr' => SQL expression,
 *                       'labels' => stored value => shown label)
 * @param string|null $turkish the connection charset ('utf8mb4' or 'utf8')
 *                       when a word with I or ı is also matched under
 *                       Turkish case rules (I = ı, İ = i) and a word with
 *                       any i letter also folded (pg_list_search_fold()),
 *                       '' when it is not; null asks
 *                       pg_list_search_turkish_charset()
 * @return array array('sql' => '(…) AND (…)' or '', 'params' => values for
 *               its placeholders, in order)
 */
function pg_list_search_where($terms, $columns, $labels = array(), $turkish = null)
{
    if ($turkish === null) {
        $turkish = pg_list_search_turkish_charset();
    }

    $turkish = (string) $turkish;

    $parts = array();
    $params = array();

    foreach ((array) $terms as $term) {
        $term = (string) $term;
        $alternatives = array();
        // An address with a domain like 例え.jp is stored in its xn-- form.
        $address = pg_email_search_spelling($term);

        foreach ($columns as $column) {
            if (is_array($column) && isset($column['can'])) {
                if (!call_user_func($column['can'], $term)) {
                    continue;
                }

                unset($column['can']);
                $column = (count($column) === 1) ? $column['expr'] : $column;
            }

            if (is_array($column) && isset($column['in']) && !isset($column['code'])) {
                $in_where = pg_list_search_where(array($term), array(pg_name_search_is_column($column) ? pg_name_search_column($column['expr']) : $column['expr']), array(), $turkish);

                // Its 'term' answered that the word cannot be in the column.
                if ($in_where['sql'] === '(1 = 0)') {
                    continue;
                }

                $alternatives[] = $column['in'] . ' AND ' . $in_where['sql'] . (isset($column['and']) ? ' AND ' . $column['and'] : '') . ')';
                $params = array_merge($params, $in_where['params']);

                continue;
            }

            $names = pg_name_search_is_column($column);

            if ($names) {
                $column = $column['expr'];
                $name_where = pg_name_search_where($column, $term);
                $alternatives[] = $name_where['sql'];
                $params = array_merge($params, $name_where['params']);
            }

            if (is_array($column) && !isset($column['term'])) {
                $code_where = pg_product_search_column_where($term, $column, $turkish);

                if ($code_where['sql'] !== '') {
                    $alternatives[] = $code_where['sql'];
                    $params = array_merge($params, $code_where['params']);
                }

                continue;
            }

            $column_term = $term;
            $plain = !is_array($column);

            if (is_array($column)) {
                $column_term = (string) call_user_func($column['term'], $term);
                $column = $column['expr'];

                if ($column_term === '') {
                    continue;
                }
            }

            // utf8mb4_unicode_ci folds I with i, not with ı, so "YILDIZ" missed
            // "Yıldız". The plain LIKE stays: turkish_ci alone loses the ş/s and
            // ç/c folding and finds "iPhone" for "IPHONE" no more. CONVERT, not
            // COLLATE alone, so a numeric or utf8 (mb3) expression takes it too.
            foreach ($names ? array() : ($plain ? pg_list_search_spellings($column_term) : array($column_term)) as $spelling) {
                $alternatives[] = $column . ' LIKE ?';
                $params[] = pg_list_like_pattern($spelling);
            }

            if ($plain && ($address !== '') && ((strpos($address, '@') !== false) || (stripos($column, 'mail') !== false))) {
                $alternatives[] = $column . ' LIKE ?';
                $params[] = pg_list_like_pattern($address);
            }

            if ($plain && !$names && ($turkish !== '') && preg_match('/[Iı]/u', $column_term)) {
                $alternatives[] = 'CONVERT(' . $column . ' USING ' . $turkish . ') COLLATE ' . $turkish . '_turkish_ci LIKE ?';
                $params[] = pg_list_like_pattern($column_term);
            }

            // I, İ, ı and i as one letter, so "yildiz" finds "Yıldız" and
            // "isik" finds "Işık": the word folded here, the column folded by
            // REPLACE (case-sensitive, so İ and ı each need one; I already
            // equals i under the charset's case-insensitive collation). LIKE
            // '%…%' scans anyway, so no index is lost.
            if ($plain && !$names && ($turkish !== '') && preg_match('/[iIıİ]/u', $column_term)) {
                $alternatives[] = 'REPLACE(REPLACE(CONVERT(' . $column . ' USING ' . $turkish . "), 'İ', 'i'), 'ı', 'i') LIKE ?";
                $params[] = pg_list_like_pattern(pg_list_search_fold($column_term));
            }

            // A product code is read off a worn part without its dashes and
            // slashes, or with others.
            $code = $plain ? pg_list_search_code($column_term) : '';
            $code_sql = ($code !== '') ? pg_list_search_code_sql($column, $turkish) : '';

            if ($code_sql !== '') {
                $alternatives[] = $code_sql . ' LIKE ?';
                $params[] = pg_list_like_pattern($code);
            }
        }

        // A label is found as the word is, or both without their marks
        // ("yonetici" finds "Yönetici"), or both folded on a Turkish panel.
        $bare_term = pg_list_search_bare($term);

        foreach ($labels as $label_column) {
            $values = array();

            foreach ($label_column['labels'] as $value => $label) {
                $bare_label = pg_list_search_bare($label);

                if ((mb_stripos((string) $label, $term, 0, 'UTF-8') !== false)
                    || (($bare_term !== '') && (mb_stripos($bare_label, $bare_term, 0, 'UTF-8') !== false))
                    || (($turkish !== '') && ($bare_term !== '') && (mb_strpos(pg_list_search_fold($bare_label), pg_list_search_fold($bare_term), 0, 'UTF-8') !== false))) {
                    $values[] = (string) $value;
                }
            }

            if ($values) {
                $alternatives[] = $label_column['expr'] . ' IN (' . implode(', ', array_fill(0, count($values), '?')) . ')';
                $params = array_merge($params, $values);
            }
        }

        $parts[] = $alternatives ? '(' . implode(' OR ', $alternatives) . ')' : '(1 = 0)';
    }

    return array('sql' => implode(' AND ', $parts), 'params' => $params);
}

/**
 * A sort expression that orders a column of stored codes by the labels the
 * list shows for them (a page type code shown as "Shopping Cart"), in the
 * order of the current language (pg_geo_label_compare()). The answer is
 * FIELD($expr, 'code', ...) with the codes in label order, for a sort map
 * that pg_list_order_by() adds asc or desc to; a code outside the list
 * sorts before every listed one. Only codes made of letters, digits,
 * spaces, '_' and '-' are written into the query; the others are left out.
 *
 * @param string $expr   SQL expression of the stored code; written into the
 *                       query as it is, so never from a request
 * @param array  $labels stored code => shown label
 * @return string
 */
function pg_list_label_order($expr, array $labels)
{
    $codes = array();

    foreach ($labels as $code => $label) {
        $code = (string) $code;

        if (preg_match('/^[A-Za-z0-9 _-]*$/', $code)) {
            $codes[] = array('code' => $code, 'label' => (string) $label);
        }
    }

    if (!$codes) {
        return (string) $expr;
    }

    $quoted = array();

    foreach (pg_geo_sort_by_label($codes) as $code) {
        $quoted[] = "'" . $code['code'] . "'";
    }

    return 'FIELD(' . $expr . ', ' . implode(', ', $quoted) . ')';
}

/**
 * A list read into PHP sorted by its levels the way a database list sorts:
 * a number key as a number, a key that shows a label for a stored code by
 * that label, any other text the way the panel language orders it
 * (pg_geo_label_compare(): case does not matter, "Çanta" comes before "D").
 * Items that tie on every level keep the order of their first key's text.
 *
 * @param array $items   list of arrays
 * @param array $levels  pg_list_state()'s sorts: array('sort', 'order')
 * @param array $keys    sort code => the item key it orders by
 * @param array $numbers item keys compared as numbers (a size, a time)
 * @param array $labels  item key => array(stored code => shown label)
 * @return array the items, renumbered
 */
function pg_list_sort_items(array $items, array $levels, array $keys, array $numbers = array(), array $labels = array())
{
    $first_key = $keys ? reset($keys) : '';

    usort($items, function ($a, $b) use ($levels, $keys, $numbers, $labels, $first_key) {
        foreach ($levels as $level) {
            $key = $keys[$level['sort'] ?? ''] ?? null;

            if ($key === null) {
                continue;
            }

            $x = $a[$key] ?? '';
            $y = $b[$key] ?? '';

            if (in_array($key, $numbers, true)) {
                $result = ((float) $x <=> (float) $y);
            } else {
                if (isset($labels[$key])) {
                    $x = $labels[$key][$x] ?? $x;
                    $y = $labels[$key][$y] ?? $y;
                }

                $result = pg_geo_label_compare((string) $x, (string) $y);
            }

            if ($result !== 0) {
                return (($level['order'] ?? '') === 'desc') ? -$result : $result;
            }
        }

        return pg_geo_label_compare((string) ($a[$first_key] ?? ''), (string) ($b[$first_key] ?? ''));
    });

    return $items;
}

/**
 * Product groups and products in their sort order, ties by name the way the
 * panel language orders it (pg_geo_label_compare(): "Çanta" before "D").
 * An empty sort order counts as 0, as the forms save it.
 *
 * @param array $items list of arrays with 'sort_order' and 'name'
 * @return array the items, renumbered
 */
function pg_list_sort_by_order_and_name(array $items)
{
    usort($items, function ($a, $b) {
        $result = ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0));

        return ($result !== 0) ? $result : pg_geo_label_compare((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
    });

    return $items;
}

/**
 * One cell of a list row.
 *
 * @param string $html       the cell's content, already escaped
 * @param string $class      the cell's classes
 * @param array  $attributes further attributes of the cell, name => value,
 *                           not escaped (a quick edit's data-pg-edit, a tip)
 * @return array
 */
function pg_list_cell($html, $class = 'align-middle', $attributes = array())
{
    $cell = array('class' => (string) $class, 'html' => (string) $html);

    if ($attributes) {
        $cell['attributes'] = array_map('strval', $attributes);
    }

    return $cell;
}

/**
 * Gives a list cell the value the file writes instead of the text of its
 * HTML. The cell is drawn as before; the value never goes to the browser
 * (pg_list_table_row_data() sends only what it draws).
 *
 * Types: number (an int or a float), money (integer minor units in the
 * site's currency, rounded, never cut), date (Y-m-d, or a Unix time read in
 * the site's time zone), datetime (Y-m-d H:i[:s], or a Unix time) and text.
 * null or '' writes an empty cell. A value that is not of its type, or a
 * date the workbook has no number for (before 1900), leaves the cell as it
 * was, so it is written as its shown text.
 *
 * @param array  $cell  pg_list_cell()
 * @param string $type  see above
 * @param mixed  $value
 * @return array the cell
 */
function pg_list_cell_export(array $cell, $type, $value)
{
    $type = (string) $type;

    if (!in_array($type, array('number', 'money', 'date', 'datetime', 'text'), true)) {
        return $cell;
    }

    if (($value === null) || ($value === '')) {
        $cell['export'] = array('type' => 'text', 'value' => '');

        return $cell;
    }

    switch ($type) {
        case 'number':
        case 'money':
            if ((!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric(trim($value)))) || !is_finite((float) $value)) {
                return $cell;
            }

            $number = is_string($value) ? trim($value) + 0 : $value;

            if ($type === 'money') {
                $number = (int) round((float) $number);
            }

            $cell['export'] = array('type' => $type, 'value' => $number);

            return $cell;

        case 'date':
        case 'datetime':
            if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                $value = ((int) $value > 0) ? date(($type === 'date') ? 'Y-m-d' : 'Y-m-d H:i:s', (int) $value) : '';
            }

            $value = is_string($value) ? trim($value) : '';
            $pattern = ($type === 'date') ? '/^\d{4}-\d{2}-\d{2}$/' : '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/';

            if (!preg_match($pattern, $value) || (pg_xlsx_date_serial($value) === null)) {
                return $cell;
            }

            if (strlen($value) === 16) {
                $value .= ':00';
            }

            $cell['export'] = array('type' => $type, 'value' => $value);

            return $cell;
    }

    $cell['export'] = array('type' => 'text', 'value' => is_scalar($value) ? (string) $value : '');

    return $cell;
}

/**
 * Gives several cells of a row their export values at once
 * (pg_list_cell_export()). A key the row has no cell for is skipped; a
 * value of false leaves its cell as its shown text (a dash or a word with
 * no figure behind it). Pure.
 *
 * @param array $cells   key => pg_list_cell()
 * @param array $figures key => array(type, value)
 * @return array the cells
 */
function pg_list_cells_export(array $cells, array $figures)
{
    foreach ($figures as $key => $figure) {
        if (isset($cells[$key]) && is_array($cells[$key]) && is_array($figure) && isset($figure[0]) && array_key_exists(1, $figure) && ($figure[1] !== false)) {
            $cells[$key] = pg_list_cell_export($cells[$key], $figure[0], $figure[1]);
        }
    }

    return $cells;
}

/**
 * A Unix time as an export value: the time, or null (an empty cell) when
 * it is not known (0, empty, NULL from a join), never 1970. Pure.
 *
 * @param mixed $timestamp
 * @return int|null
 */
function pg_list_export_time($timestamp)
{
    return (is_numeric($timestamp) && ((int) $timestamp > 0)) ? (int) $timestamp : null;
}

/**
 * When a record was last changed and, when known, by whom ("15 days ago by
 * ali"); an unknown user leaves the time alone instead of a dangling "by".
 * A time that is not known (0, empty, NULL from a join) is an empty cell,
 * not the Unix epoch read as "56 years ago".
 *
 * @param mixed  $timestamp
 * @param string $username
 * @return string escaped HTML
 */
function pg_list_when($timestamp, $username)
{
    if (!is_numeric($timestamp) || ((float) $timestamp <= 0)) {
        return '';
    }

    $html = get_relative_time(array('timestamp' => $timestamp));

    if (trim((string) $username) !== '') {
        $html .= ' ' . lang(array('string' => 'by {var:1}', 'vars' => array(h($username))));
    }

    return $html;
}

/**
 * A list row as table markup.
 *
 * @param array $row array('class' => row classes, 'cells' => list of
 *                   pg_list_cell()[, 'id' => the row's id attribute])
 * @return string
 */
function pg_list_row_html($row)
{
    $output = '<tr' . (isset($row['id']) ? ' id="' . h($row['id']) . '"' : '') . ' class="' . h($row['class'] ?? '') . '">';

    foreach ($row['cells'] as $cell) {
        $output .= '<td' . (($cell['class'] !== '') ? ' class="' . h($cell['class']) . '"' : '');

        foreach ($cell['attributes'] ?? array() as $name => $value) {
            $output .= ' ' . h($name) . '="' . h($value) . '"';
        }

        $output .= '>' . $cell['html'] . '</td>';
    }

    return $output . '</tr>';
}

