<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The row of a record widget that came from a classic page (the widget's
// setting classic_row): its conditions, dates and check box texts read as the
// classic form list and form item views read them. Loaded by the two record
// widgets when the setting is on.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The form's fields a layout may name, lower case name => type.
 *
 * @param int $form_page_id
 * @return array
 */
function pg_classic_row_fields($form_page_id)
{
    $out = array();
    foreach ((array)db_items("SELECT name, type FROM form_fields WHERE page_id = '" . (int)$form_page_id . "'") as $f) {
        $out[mb_strtolower((string)$f['name'], 'UTF-8')] = (string)$f['type'];
    }
    return $out;
}

/**
 * The records' values by field name as a classic layout reads them: what is
 * stored, a file by its name alone (the layout writes {path} before it),
 * several answers joined by ", ". A field with no answer is there, empty.
 * Pure.
 *
 * @param array $data_rows  the widgets' form_data rows
 * @param array $fields     pg_classic_row_fields()
 * @return array  record id => name => array('data', 'type', 'wysiwyg',
 *                'rich_profile', 'file_id')
 */
function pg_classic_row_values($data_rows, $fields)
{
    $out = array();
    foreach ((array)$data_rows as $r) {
        $name = mb_strtolower((string)($r['field_name'] ?? ''), 'UTF-8');
        if (!isset($fields[$name])) continue;
        $data = (string)(((string)($r['file_name'] ?? '') !== '') ? $r['file_name'] : ($r['data'] ?? ''));
        $id = (int)$r['form_id'];
        if (isset($out[$id][$name])) {
            $out[$id][$name]['data'] .= (($out[$id][$name]['data'] !== '') ? ', ' : '') . $data;
            continue;
        }
        $out[$id][$name] = array('data' => $data, 'type' => $fields[$name], 'wysiwyg' => !empty($r['field_wysiwyg']) ? 1 : 0,
            'rich_profile' => (string)($r['rich_profile'] ?? 'visitor'), 'file_id' => (int)($r['data_file_id'] ?? 0));
    }
    return $out;
}

/**
 * A classic layout's conditions decided for one record: "{if}", "[[…||…]]"
 * and the value conditions of its elements, all on the value as it is
 * stored. A condition on a name the form has not stays as it is written.
 * Pure.
 *
 * @param string $template  the row as drawn, its tokens still in it
 * @param array  $row       the record's own columns
 * @param array  $values    the record's pg_classic_row_values()
 * @param array  $fields    pg_classic_row_fields()
 * @return string
 */
function pg_classic_row_conditions($template, $row, $values, $fields)
{
    $standard = array_column(get_standard_fields_for_view(), 'type', 'value');
    $stored = function ($name) use ($row, $values, $fields, $standard) {
        $name = mb_strtolower((string)$name, 'UTF-8');
        $own = isset($fields[$name]) && (pg_sw_form_field_wins($name) || !isset($standard[$name]));
        if ($own) return (string)($values[$name]['data'] ?? '');
        return isset($standard[$name]) ? (string)($row[$name] ?? '') : null;
    };
    $template = preg_replace_callback('/\{if\s*(.*?\^\^(.*?)\^\^.*?)?(\s*(.*?)\s*)?(\'(.*?)\')?(\s*\}(.*?))?(\{\s*else\s*\}(.*?))?\{\s*endif\s*\}/si', function ($m) use ($stored) {
        $value = $stored($m[2] ?? '');
        if ($value === null) return $m[0];
        $holds = pg_form_item_view_if_holds($value, $m[4] ?? '', $m[6] ?? '');
        return ($holds === null) ? '' : ($holds ? ($m[8] ?? '') : ($m[10] ?? ''));
    }, $template);
    $template = preg_replace_callback('/\[\[(.*?\^\^(.*?)\^\^.*?)(\|\|(.*?))?\]\]/si', function ($m) use ($stored) {
        $name = $m[2];
        // The reference code is always there: the next name decides.
        if (mb_strtolower($name, 'UTF-8') === 'reference_code' && preg_match('/\[\[(.*?\^\^reference_code\^\^.*?\^\^(.*?)\^\^.*?)(\|\|(.*?))?\]\]/si', $m[0], $second)) $name = $second[2];
        $value = $stored($name);
        if ($value === null) return $m[0];
        return ($value !== '') ? $m[1] : ($m[4] ?? '');
    }, $template);
    // An element shown with or without a value asks the stored one: a count
    // of none is drawn as 0 and is still no value.
    $nonce = preg_quote(pg_sw_marker_nonce(), '/');
    preg_match_all('/<!--pg-if:' . $nonce . ':(\d+):(?:not_empty|empty):-->/', $template, $asks);
    foreach ($asks[1] as $n) {
        $template = preg_replace_callback('/(<!--pg-cv:' . $nonce . ':' . $n . '-->)\^\^([^^]+)\^\^/', function ($m) use ($stored) {
            $value = $stored($m[2]);
            return ($value === null) ? $m[0] : $m[1] . (($value !== '') ? '1' : '');
        }, $template);
    }
    return $template;
}

/**
 * One record drawn in a classic layout.
 *
 * @param string $template
 * @param array  $row     the record's own columns
 * @param array  $values  the record's pg_classic_row_values()
 * @param array  $fields  pg_classic_row_fields()
 * @param array  $extra   the widget's finished values
 * @param bool   $list    the form list's own rules: a link that holds only
 *                        fields goes when they are blank
 * @return string
 */
function pg_classic_row_html($template, $row, $values, $fields, $extra, $list)
{
    $template = pg_cf_fill_mail_links((string)$template, pg_cf_mail_link_values(), 'html');
    // A list's link to the record stands there before its conditions are read.
    if ($list) $template = str_replace('^^form_item_view^^', '~~form_item_view~~', $template);
    $template = pg_classic_row_conditions($template, $row, $values, $fields);
    if ($list) {
        $template = str_replace('~~form_item_view~~', '^^form_item_view^^', $template);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_list_links.php');
        $template = pg_form_list_mark_field_links($template);
    }
    $standard = array_column(get_standard_fields_for_view(), 'type', 'value');
    $n = 0;
    $template = preg_replace_callback('/\^\^(.*?)\^\^(%%(.*?)%%)?/', function ($m) use ($row, $values, $fields, $standard, $list, &$extra, &$n) {
        $name = mb_strtolower($m[1], 'UTF-8');
        if (isset($extra[$name])) return $m[0];
        $own = isset($fields[$name]) && (pg_sw_form_field_wins($name) || !isset($standard[$name]));
        if (!$own && !isset($standard[$name])) return $m[0];
        $type = $own ? $fields[$name] : $standard[$name];
        $data = $own ? (string)($values[$name]['data'] ?? '') : (string)($row[$name] ?? '');
        $format = unhtmlspecialchars($m[3] ?? '');
        $done = null;
        if (in_array($type, array('date', 'date and time', 'time'), true)) {
            $done = prepare_form_data_for_output($own ? $data : pg_form_standard_shown($name, $data), $type, true, $format);
        } elseif ($type === 'check box') {
            $done = pg_cf_checkbox_format_text($data, $m[3] ?? '');
        } elseif ($type === 'signature') {
            if (!$list) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_view_signature.php');
                $words = pg_form_view_signature_text($data, (int)($values[$name]['file_id'] ?? 0));
                if ($words !== null) $done = h($words);
            }
            if ($done === null) $done = prepare_form_data_for_output($data, $type);
        }
        // Only a date and a check box read what stands after the name.
        if ($done === null) return ($own && !isset($values[$name])) ? '' : '^^' . $m[1] . '^^';
        $extra['__classic_' . (++$n)] = $done;
        return '^^__classic_' . $n . '^^';
    }, $template);
    $html = pg_sw_apply_tokens($template, $row, $values, $extra);
    // A name the form has not is printed as it is written; the widget's own go.
    $html = preg_replace('/\^\^__[a-z0-9_]*\^\^(%%.*?%%)?/i', '', $html);
    return $list ? pg_form_list_drop_blank_links($html) : $html;
}

/**
 * The address of a record with the list to go back to, as the classic list
 * writes it.
 *
 * @param string $url  '#' stays as it is
 * @return string  escaped for HTML
 */
function pg_classic_row_url($url)
{
    if ($url === '#' || !defined('REQUEST_URL')) return $url;
    return $url . ((strpos($url, '?') === false) ? '?' : '&amp;') . 'send_to=' . h(urlencode(pg_form_list_back_url(pg_market_link_strip(REQUEST_URL))));
}

/**
 * The name of the classic list page being drawn when its records are opened
 * under it ("/<list>/<name>"): its type still answers there. '' on any other
 * page, and when the form writes no such addresses.
 *
 * @param int $detail_page_id
 * @param int $form_page_id
 * @return string
 */
function pg_classic_row_list_name($detail_page_id, $form_page_id)
{
    if (!pg_sw_form_pretty_urls($form_page_id)) return '';
    return (string)db_value("SELECT page.page_name FROM page INNER JOIN form_list_view_pages ON form_list_view_pages.page_id = page.page_id AND form_list_view_pages.collection = 'a'
        WHERE page.page_id = '" . (int)_pg_sw_current_page_id() . "' AND page.page_type = 'form list view'
          AND form_list_view_pages.custom_form_page_id = '" . (int)$form_page_id . "' AND form_list_view_pages.form_item_view_page_id = '" . (int)$detail_page_id . "' LIMIT 1");
}
