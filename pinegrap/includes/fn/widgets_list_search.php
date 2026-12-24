<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The search box of a form data list beside the form's own fields: the
 * columns of the record itself a list may name in search_fields (the
 * reference code, the record's number, the sender, the order's number), and
 * how the typed text is read for each.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The names of the record columns a list's search can read, the one place
 * they are listed. Pure.
 *
 * @param bool $payment whether forms has the fee columns
 *                      (pg_form_payment_ready())
 * @return string[]
 */
function pg_sw_list_search_names($payment)
{
    $names = array('reference_code', 'submitted_form_id', 'submitter_name', 'submitter');
    if ($payment) $names[] = 'order_number';

    return $names;
}

/**
 * The record columns the designer's "Searchable fields" offers beside a
 * form's own fields, each with its label. A column whose name a field of the
 * form has is left out, as that field is what the search reads.
 *
 * @param array $form_field_names names of the form's fields
 * @param bool  $payment          pg_form_payment_ready()
 * @return array[] rows of name, label
 */
function pg_sw_list_search_choices($form_field_names, $payment)
{
    $standard = pg_sw_standard_fields();
    $choices  = array();
    foreach (pg_sw_list_search_columns(pg_sw_list_search_names($payment), $form_field_names, $payment) as $name) {
        $label = isset($standard[$name]) ? $standard[$name]['label'] : '';
        if ($name === 'order_number') $label = lang('Order Number');
        $choices[] = array('name' => $name, 'label' => (string)$label);
    }

    return $choices;
}

/**
 * The searched columns a list itself gives its visitor: those its rows
 * print, and the reference code when their links carry it. Pure.
 *
 * @param string[] $columns     pg_sw_list_search_columns()'s answer
 * @param array    $tokens      the identifiers the rows print, as keys
 * @param bool     $code_linked whether the link to the record holds its code
 * @return string[]
 */
function pg_sw_list_search_shown($columns, $tokens, $code_linked)
{
    $shown = array();
    foreach ($columns as $column) {
        if (isset($tokens[$column])
            || ($column === 'reference_code' && $code_linked && (isset($tokens['form_item_view']) || isset($tokens['__detail_url'])))
        ) {
            $shown[] = $column;
        }
    }

    return $shown;
}

/**
 * The record columns this visitor's search reads: all of them for staff, for
 * whoever may edit the form and on a page in a private folder, otherwise
 * those the list shows (pg_sw_list_search_shown()).
 *
 * @param string[] $columns             pg_sw_list_search_columns()'s answer
 * @param array    $tokens              the identifiers the rows print, as keys
 * @param int      $detail_page_id      the list's detail page
 * @param int      $custom_form_page_id the list's form
 * @return string[]
 */
function pg_sw_list_search_allowed($columns, $tokens, $detail_page_id, $custom_form_page_id)
{
    if (!$columns) return array();

    $viewer = pg_preview_as_viewer();
    if (!$viewer['preview'] && $viewer['signed_in']) {
        if ($viewer['role'] !== null && (int)$viewer['role'] < 3) return $columns;
        $folder_id = (int)db_value("SELECT page_folder FROM page WHERE page_id = '" . (int)$custom_form_page_id . "'");
        if ($folder_id > 0 && check_edit_access($folder_id) === true) return $columns;
    }
    if (pg_sw_feed_page_access(_pg_sw_current_page_id()) === 'private') return $columns;

    // A name the form's own field answers to prints that field, not the column.
    foreach (pg_sw_form_yields($tokens, $custom_form_page_id) as $name) unset($tokens[$name]);
    $target = pg_sw_list_detail_target($detail_page_id, $custom_form_page_id);

    return pg_sw_list_search_shown($columns, $tokens, $target['page_name'] !== '' && !$target['pretty']);
}

/**
 * The record columns among a list's search_fields. A field of the form with
 * the same name wins, as such a list already searches it. Pure.
 *
 * @param array $search_fields    the list's search_fields
 * @param array $form_field_names names of the form's fields found among them
 * @param bool  $payment          whether forms has the fee columns
 *                                (pg_form_payment_ready())
 * @return string[]
 */
function pg_sw_list_search_columns($search_fields, $form_field_names, $payment)
{
    $taken = array();
    foreach ((array)$form_field_names as $name) {
        $taken[mb_strtolower(trim((string)$name), 'UTF-8')] = true;
    }

    $known   = pg_sw_list_search_names($payment);
    $columns = array();
    foreach ((array)$search_fields as $name) {
        if (!is_scalar($name)) continue;
        $name = trim((string)$name);
        if (in_array($name, $known, true) && !isset($taken[$name]) && !in_array($name, $columns, true)) $columns[] = $name;
    }

    return $columns;
}

/**
 * Typed text without what only its writing adds: invisible marks and
 * blanks go, full-width letters and digits and the Arabic and Persian digits
 * become plain ones. '' for text that is not UTF-8. Pure.
 *
 * @param string $text
 * @return string
 */
function _pg_sw_list_search_plain($text)
{
    $text = preg_replace('/[\p{Cf}\p{Z}\s]+/u', '', (string)$text);
    if (!is_string($text)) return '';

    $digits = array();
    for ($i = 0; $i < 10; $i++) {
        $digits["\xD9" . chr(0xA0 + $i)] = (string)$i;
        $digits["\xDB" . chr(0xB0 + $i)] = (string)$i;
    }

    return strtr(mb_convert_kana($text, 'a', 'UTF-8'), $digits);
}

/**
 * Typed text as a reference code or a part of one: 3 to 10 of 0-9 and A-Z.
 * Hyphens, dots, slashes and # between them go; ı and İ, which a Turkish
 * keyboard gives, are I. '' for text that can be no part of a code, and for
 * one or two characters, which stand in too many codes. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_sw_list_search_code($text)
{
    $code = preg_replace('/[\p{Pd}\x{2212}.\/#:_]+/u', '', _pg_sw_list_search_plain($text));
    $code = strtoupper(str_replace(array("i\xCC\x87", 'ı', 'İ'), 'I', (string)$code));

    return preg_match('/^[0-9A-Z]{3,10}$/D', $code) ? $code : '';
}

/**
 * Typed text as a record's or an order's number, '' when it is none. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_sw_list_search_number($text)
{
    $number = ltrim(_pg_sw_list_search_plain($text), '#');

    return preg_match('/^[1-9][0-9]{0,17}$/D', $number) ? $number : '';
}

/**
 * The conditions that find a record by its own columns, to be joined with OR
 * beside the one of the form's fields. Empty when the text can be in none
 * of the columns.
 *
 * A whole code is compared, four characters or more are looked for anywhere
 * in it, as the panel's Forms screen does, and three only at its end. A
 * number is found whole: 12 is not 1284. The sender is read with
 * subqueries, so the count and the rows need no join of their own.
 *
 * @param string[] $columns pg_sw_list_search_columns()'s answer
 * @param string   $query   the typed text
 * @return string[]
 */
function pg_sw_list_search_record_sql($columns, $query)
{
    $code   = pg_sw_list_search_code($query);
    $number = pg_sw_list_search_number($query);
    $sql    = array();

    foreach ($columns as $column) {
        switch ($column) {
            case 'reference_code':
                if ($code === '') break;
                if (strlen($code) === 10) {
                    $sql[] = "forms.reference_code = '$code'";
                } else {
                    $sql[] = "forms.reference_code LIKE '%" . $code . (strlen($code) > 3 ? '%' : '') . "'";
                }
                break;

            case 'submitted_form_id':
                if ($number !== '') $sql[] = "forms.id = '$number'";
                break;

            case 'submitter_name':
                $sql[] = "EXISTS (SELECT 1 FROM contacts contact_q
                                  WHERE contact_q.id = forms.contact_id
                                    AND " . pg_sw_submitter_name_sql('contact_q') . " LIKE '" . e(pg_list_like_pattern($query)) . "')";
                break;

            case 'submitter':
                $sql[] = "EXISTS (SELECT 1 FROM user user_q
                                  WHERE user_q.user_id = forms.user_id
                                    AND user_q.user_username LIKE '" . e(pg_list_like_pattern($query)) . "')";
                break;

            case 'order_number':
                if ($number !== '') {
                    $sql[] = "EXISTS (SELECT 1 FROM orders
                                      WHERE orders.id = forms.order_id
                                        AND orders.order_number = '$number')";
                }
                break;
        }
    }

    return $sql;
}
