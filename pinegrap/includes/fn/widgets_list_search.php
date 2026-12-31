<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The search box of a form data list beside the form's own fields: the
 * columns of the record itself a list may name in search_fields (the
 * reference code, the record's number, the sender, the order's number), how
 * the typed text is read for each, and the titles of the records its
 * Reference fields name.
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
 * What a list's search reads for this visitor. Whoever may edit the form's
 * records searches all that is named. For anybody else a column of the
 * record is searched when the rows show it (the reference code also when
 * their links carry it), and a field of the form unless it is for office use
 * only. What is left out counts as never named. Pure.
 *
 * @param string[] $columns     pg_sw_list_search_columns()'s answer
 * @param array[]  $fields      the form's fields among the names: id,
 *                              office_use_only
 * @param array    $shown       the identifiers the rows show, as keys
 * @param bool     $code_linked whether the link to a record holds its code
 * @param bool     $edits       whether the visitor may edit the records
 * @return array{columns:string[],field_ids:int[]}
 */
function pg_sw_list_search_reads($columns, $fields, $shown, $code_linked, $edits)
{
    $links = $code_linked && (isset($shown['form_item_view']) || isset($shown['__detail_url']));
    $reads = array('columns' => array(), 'field_ids' => array());
    foreach ($columns as $column) {
        if ($edits || isset($shown[$column]) || ($column === 'reference_code' && $links)) $reads['columns'][] = $column;
    }
    foreach ($fields as $field) {
        if ($edits || empty($field['office_use_only'])) $reads['field_ids'][] = (int)$field['id'];
    }

    return $reads;
}

/**
 * The identifiers a list's rows show whoever sees the row, as keys: those of
 * the row template outside parts that a condition may leave out, and those a
 * drawn link to another page carries. Pure.
 *
 * @param string $template the row template, its conditions marked
 * @param array  $links    pg_sw_page_link_bindings(), resolved
 * @return array
 */
function pg_sw_list_search_row_tokens($template, $links)
{
    $template = preg_replace(array(
        '/<!--pg-vis:(?!has_records:)[a-z0-9_]+:(\d+)-->.*?<!--\/pg-vis:\1-->/s',
        '/<!--pg-if:([^:]+):(\d+):.*?-->.*?<!--\/pg-if:\1:\2-->/s',
    ), '', (string)$template);
    if (!is_string($template)) return array();

    $tokens = pg_sw_template_tokens($template);
    $drawn  = array();
    foreach ((array)$links as $token => $link) {
        if (isset($tokens[$token]) && !empty($link['base'])) $drawn[] = $link;
    }

    return $tokens + pg_sw_page_link_tokens($drawn);
}

/**
 * Whether the visitor of this request may edit the form's records, for what a
 * list lets them search by. The visitor a preview draws for may not.
 *
 * @param int $custom_form_page_id the list's form
 * @return bool
 */
function pg_sw_list_visitor_edits($custom_form_page_id)
{
    $viewer = pg_preview_as_viewer();

    return $viewer['signed_in'] && !$viewer['preview'] && pg_sw_can_edit_submitted_forms($custom_form_page_id);
}

/**
 * pg_sw_list_search_reads() for the visitor of this request.
 *
 * @param string[] $columns             pg_sw_list_search_columns()'s answer
 * @param array[]  $fields              the form's fields among the names
 * @param string   $template            the list's row template
 * @param array    $links               the template's links to other pages
 * @param int      $detail_page_id      the list's detail page
 * @param int      $custom_form_page_id the list's form
 * @return array{columns:string[],field_ids:int[]}
 */
function pg_sw_list_search_visitor_reads($columns, $fields, $template, $links, $detail_page_id, $custom_form_page_id)
{
    $edits  = pg_sw_list_visitor_edits($custom_form_page_id);
    $shown  = array();
    $target = array('page_name' => '', 'pretty' => false);
    if ($columns && !$edits) {
        $shown = pg_sw_list_search_row_tokens($template, $links);
        // A name the form's own field answers to shows that field, not the column.
        foreach (pg_sw_form_yields($shown, $custom_form_page_id) as $name) unset($shown[$name]);
        $target = pg_sw_list_detail_target($detail_page_id, $custom_form_page_id);
    }

    return pg_sw_list_search_reads($columns, $fields, $shown, $target['page_name'] !== '' && !$target['pretty'], $edits);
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
                                  WHERE contact_q.id = forms.contact_id" . pg_contact_since_sql('forms', null) . "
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

/**
 * The Reference fields among the fields a list searches, each with the form
 * it points into, that form's title field and the condition its records are
 * told by. A form with no title field has nothing to search. Pure but for
 * the callables.
 *
 * @param int[]    $field_ids the fields the list searches for this visitor
 * @param array    $kinds     pg_coll_field_kinds() of the list's form
 * @param callable $title_of  form page id => id of its title field, 0 for none
 * @param callable $shown_of  form page id => the condition on `forms` that
 *                            holds its records to those the visitor is
 *                            shown, null for all
 * @return array[] rows of field, form, title, shown
 */
function pg_sw_list_search_reference_fields($field_ids, $kinds, $title_of, $shown_of)
{
    $references = array();
    foreach ($field_ids as $field_id) {
        $kind = isset($kinds[$field_id]) ? $kinds[$field_id] : array('kind' => '', 'reference_page_id' => 0);
        $form = (int)$kind['reference_page_id'];
        if ($kind['kind'] !== 'reference' || $form <= 0) continue;
        $title = (int)call_user_func($title_of, $form);
        if ($title <= 0) continue;
        $references[] = array('field' => (int)$field_id, 'form' => $form, 'title' => $title, 'shown' => call_user_func($shown_of, $form));
    }

    return $references;
}

/**
 * The title field of a form, by which a search finds its records; 0 for a
 * form without one or whose title is for office use only.
 *
 * @param int $form
 * @return int
 */
function pg_sw_list_search_title_field($form)
{
    return (int)db_value(
        "SELECT id FROM form_fields
         WHERE page_id = '" . (int)$form . "' AND rss_field = 'title' AND office_use_only = 0
         LIMIT 1");
}

/**
 * pg_sw_list_search_reference_fields() for the visitor of this request, who
 * searches the titles the page would print for them
 * (pg_reference_told_names()).
 *
 * @param int   $custom_form_page_id the list's form
 * @param int[] $field_ids           the fields the list searches
 * @return array[]
 */
function pg_sw_list_search_visitor_references($custom_form_page_id, $field_ids)
{
    return pg_sw_list_search_reference_fields($field_ids, pg_coll_field_kinds($custom_form_page_id), 'pg_sw_list_search_title_field', function ($form) {
        return pg_sw_can_edit_submitted_forms($form) ? null : pg_reference_shown_sql($form);
    });
}

/**
 * The queries that give the ids of the records whose Reference field names a
 * record with the typed title, one a field. The titles are read first and
 * the answers found by their code, so the index on form_data.data serves.
 * Pure.
 *
 * @param array[] $references pg_sw_list_search_reference_fields()
 * @param string  $found      the condition that finds the text in title_q.data
 * @return string[]
 */
function pg_sw_list_search_reference_sql($references, $found)
{
    $sql = array();
    foreach ($references as $reference) {
        $named = array();
        // An answer holds the record's code or its address name.
        foreach (array('reference_code', 'address_name') as $column) {
            $named[] = "SELECT forms.$column AS code FROM form_data title_q
                        INNER JOIN forms ON forms.id = title_q.form_id
                        WHERE title_q.form_field_id = '" . (int)$reference['title'] . "'
                          AND $found
                          AND forms.page_id = '" . (int)$reference['form'] . "'
                          AND forms.complete = 1
                          AND forms.$column != ''" . (($reference['shown'] !== null) ? ' AND ' . $reference['shown'] : '');
        }
        $sql[] = "SELECT fd_r.form_id AS id FROM (" . implode(' UNION ', $named) . ") named_q
                  INNER JOIN form_data fd_r ON fd_r.data = named_q.code
                  WHERE fd_r.form_field_id = '" . (int)$reference['field'] . "'";
    }

    return $sql;
}

/**
 * The Record rows fields among the fields a list searches, each with the
 * title field of its rows' form. Pure but for $title_of.
 *
 * @param int[]    $field_ids the fields the list searches for this visitor
 * @param array    $kinds     pg_coll_field_kinds() of the list's form
 * @param callable $title_of  form page id => id of its title field, 0 for none
 * @return array[] rows of field, form, title
 */
function pg_sw_list_search_rows_fields($field_ids, $kinds, $title_of)
{
    $fields = array();
    foreach ($field_ids as $field_id) {
        $kind = isset($kinds[$field_id]) ? $kinds[$field_id] : array('kind' => '', 'reference_page_id' => 0);
        $form = (int)$kind['reference_page_id'];
        if ($kind['kind'] !== 'rows' || $form <= 0) continue;
        $title = (int)call_user_func($title_of, $form);
        if ($title > 0) $fields[] = array('field' => (int)$field_id, 'form' => $form, 'title' => $title);
    }

    return $fields;
}

/**
 * The searched fields whose stored text is read: all but the Record rows
 * fields, which hold only the codes of their rows. In the ten characters of
 * a dozen codes a short word is found by chance. array(0), which is no
 * field, when none is left. Pure.
 *
 * @param int[] $field_ids the fields the list searches for this visitor
 * @param array $kinds     pg_coll_field_kinds() of the list's form
 * @return int[]
 */
function pg_sw_list_search_text_ids($field_ids, $kinds)
{
    $ids = array();
    foreach ($field_ids as $field_id) {
        if (!isset($kinds[$field_id]) || $kinds[$field_id]['kind'] !== 'rows') $ids[] = (int)$field_id;
    }

    return $ids ? $ids : array(0);
}

/**
 * The records each row stands in, by the row's code. Pure.
 *
 * @param array[] $lists rows of form_id and data, the codes a list holds
 * @return array code => int[]
 */
function pg_sw_list_search_rows_holders($lists)
{
    $holders = array();
    foreach ($lists as $list) {
        foreach (pg_coll_rows_codes((string)$list['data']) as $code) $holders[$code][] = (int)$list['form_id'];
    }

    return $holders;
}

/**
 * The queries that give the ids of the records one of whose rows has the
 * typed title, one a field: "aubergine" finds the recipe that names it only
 * among its ingredients. A row is told by the record it stands in, so it
 * needs no page of its own. The lists are read here and not in the query,
 * where taking the codes apart costs ten times as much.
 *
 * @param array[] $fields pg_sw_list_search_rows_fields()
 * @param string  $found  the condition that finds the text in title_q.data
 * @param callable|null $translated on a page in another language: a row of
 *                        $fields => ids of the rows whose title there has
 *                        the text
 * @return string[]
 */
function pg_sw_list_search_rows_sql($fields, $found, $translated = null)
{
    static $holders = array();

    $sql = array();
    foreach ($fields as $field) {
        $row_ids = ($translated !== null) ? array_map('intval', (array)call_user_func($translated, $field)) : array();
        $codes = (array)db_values(
            "SELECT forms.reference_code FROM form_data title_q
             INNER JOIN forms ON forms.id = title_q.form_id
             WHERE title_q.form_field_id = '" . (int)$field['title'] . "'
               AND " . ($row_ids ? "($found OR title_q.form_id IN (" . implode(',', $row_ids) . "))" : $found) . "
               AND forms.page_id = '" . (int)$field['form'] . "'
               AND forms.complete = 1");
        if (!$codes) continue;
        if (!isset($holders[$field['field']])) {
            $holders[$field['field']] = pg_sw_list_search_rows_holders((array)db_items(
                "SELECT form_id, data FROM form_data
                 WHERE form_field_id = '" . (int)$field['field'] . "' AND data != ''"));
        }
        $ids = array();
        foreach ($codes as $code) {
            foreach ((isset($holders[$field['field']][$code]) ? $holders[$field['field']][$code] : array()) as $id) $ids[$id] = $id;
        }
        if ($ids) $sql[] = 'SELECT forms.id FROM forms WHERE forms.id IN (' . implode(',', $ids) . ')';
    }

    return $sql;
}

/**
 * The titles a Reference field can name, as a derived table of code and
 * title: a record stands in it by its reference code and by its address
 * name. One row a code, so joining it repeats no record. The code is cut to
 * 240 characters: at 255 utf8mb4 ones it passes the 1,000 bytes a key of a
 * derived table holds, and every record would read the whole table. Pure.
 *
 * @param array $reference a row of pg_sw_list_search_reference_fields()
 * @return string
 */
function pg_sw_list_reference_titles_sql($reference)
{
    $named = array();
    foreach (array('reference_code', 'address_name') as $column) {
        $named[] = "SELECT forms.$column AS code, LEFT(title_q.data, 100) AS title FROM form_data title_q
                    INNER JOIN forms ON forms.id = title_q.form_id
                    WHERE title_q.form_field_id = '" . (int)$reference['title'] . "'
                      AND forms.page_id = '" . (int)$reference['form'] . "'
                      AND forms.complete = 1
                      AND forms.$column != ''" . (($reference['shown'] !== null) ? ' AND ' . $reference['shown'] : '');
    }

    return "(SELECT LEFT(code, 240) AS code, MIN(title) AS title FROM (" . implode(' UNION ', $named) . ") title_u GROUP BY title_u.code)";
}

/**
 * The condition of the form's fields, the record's columns and the titles
 * its references name as one set of ids: the server builds it once, while an
 * OR beside an EXISTS reads the fields again for every record. Pure.
 *
 * @param int      $custom_form_page_id the list's form
 * @param string   $field_ids           the searched fields, joined by commas
 * @param string   $found               the condition on fd_q.data
 * @param string[] $record_or           conditions on `forms`, may be empty
 * @param string[] $selects             queries that give record ids as `id`
 * @return string
 */
function pg_sw_list_search_union_sql($custom_form_page_id, $field_ids, $found, $record_or, $selects)
{
    $parts = array("SELECT fd_q.form_id AS id FROM form_data fd_q
                     WHERE fd_q.form_field_id IN ($field_ids)
                       AND $found");
    if ($record_or) {
        $parts[] = "SELECT forms.id FROM forms
                     WHERE forms.page_id = '" . (int)$custom_form_page_id . "'
                       AND (" . implode(' OR ', $record_or) . ")";
    }

    return "forms.id IN (SELECT found_q.id FROM (" . implode(' UNION ', array_merge($parts, $selects)) . ") found_q)";
}

/**
 * The condition of a list's search box: the whole typed text in one of the
 * columns or, where several words are typed, every word in any of them, as
 * the shop's search reads them (pg_product_search_words()): "Orwell George"
 * finds the title whose author is "Orwell, George". A text in quotes, one
 * word, a day (4. 3. 2027) and more than eight words are looked for whole
 * alone. Pure but for $match.
 *
 * @param string   $query the typed text
 * @param callable $match a text => the conditions that find it, joined with
 *                        OR; none when no column can hold it
 * @param string   $format the page's date format, by which a day is told
 * @return array 'where' => the condition, 'whole' => the one of the whole
 *               text, to list those records first; '' when it is the same
 */
function pg_sw_list_search_conditions($query, $match, $format = '')
{
    // A text that can be in none of the columns finds nothing, not every record.
    $any = function ($text) use ($match) {
        $sql = call_user_func($match, $text);

        return '(' . ($sql ? implode(' OR ', $sql) : '0 = 1') . ')';
    };

    $whole = $any(pg_list_search_phrase($query));
    $words = (pg_sw_list_search_day($query, $format) === '') ? pg_product_search_words($query) : array();

    if (!$words) {
        return array('where' => $whole, 'whole' => '');
    }

    return array('where' => '(' . $whole . ' OR (' . implode(' AND ', array_map($any, $words)) . '))', 'whole' => $whole);
}

/**
 * A day typed the way the page prints its dates, as the answers store it:
 * 4/3/2027 is 2027-03-04 where the day comes first and 2027-04-03 where the
 * month does. A year typed first is always year, month, day. '' for text
 * that is no whole day. Pure.
 *
 * @param string $text   the typed text
 * @param string $format the page's date format (pg_sw_default_date_format())
 * @return string
 */
function pg_sw_list_search_day($text, $format)
{
    $plain = _pg_sw_list_search_plain($text);
    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})\.?$/D', $plain, $m)) {
        list(, $year, $month, $day) = $m;
    } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})\.?$/D', $plain, $m)) {
        $year = $m[3];
        list($day, $month) = (strcspn($format, 'nm') < strcspn($format, 'jd')) ? array($m[2], $m[1]) : array($m[1], $m[2]);
    } else {
        return '';
    }

    return checkdate((int)$month, (int)$day, (int)$year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : '';
}

/**
 * The condition that finds an answer by the typed text, with the one that
 * finds a date, or a date and time, by its day when the text is a day.
 *
 * @param string $found  the condition of the text as typed
 * @param string $column the column that holds the answers
 * @param string $query  the typed text
 * @param string $format the page's date format
 * @return string
 */
function pg_sw_list_search_found($found, $column, $query, $format)
{
    $day = pg_sw_list_search_day($query, $format);

    return ($day === '') ? $found : "($found OR $column LIKE '$day%')";
}
