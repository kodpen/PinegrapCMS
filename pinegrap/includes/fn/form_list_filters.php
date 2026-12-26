<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The stored filters of a classic Form List View (form_list_view_filters):
 * which of them cannot be applied, and whether the list is closed for it.
 * Every path that turns those rows into SQL asks here first: the page, the
 * form view directory, the feed, the sitemap and the search index. Also the
 * fields the page's search, browse, advanced search and script, the feed and
 * the search index read.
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
 * The operators a filter of a classic Form List View may have, as
 * prepare_sql_operation() knows them and the column's ENUM holds them.
 *
 * @return string[]
 */
function pg_form_list_view_filter_operators()
{
    return array(
        'contains', 'does not contain', 'is equal to', 'is not equal to',
        'is less than', 'is less than or equal to', 'is greater than', 'is greater than or equal to',
    );
}

/**
 * Why one stored filter cannot be applied: 'field' for a field that is
 * neither a standard field a view filters by
 * (pg_form_list_view_field_values()) nor in the view's custom form, 'operator' for an
 * operator outside the list, '' when it can be applied. A row with no field
 * is blank and has no problem. Pure.
 *
 * @param array $filter          a form_list_view_filters row
 * @param array $custom_fields   the form's fields, each with an `id`
 * @param array $standard_fields get_standard_fields_for_view()
 * @return string
 */
function pg_form_list_view_filter_problem($filter, $custom_fields, $standard_fields)
{
    $standard = isset($filter['standard_field']) ? (string) $filter['standard_field'] : '';
    $field_id = isset($filter['form_field_id']) ? (int) $filter['form_field_id'] : 0;

    if (($standard === '') && ($field_id === 0)) {
        return '';
    }

    $found = false;

    if ($standard !== '') {
        foreach ($standard_fields as $standard_field) {
            if (((string) $standard_field['value'] === $standard) && in_array($standard, pg_form_list_view_field_values(), true)) {
                $found = true;
                break;
            }
        }
    } else {
        foreach ($custom_fields as $custom_field) {
            if ((int) $custom_field['id'] === $field_id) {
                $found = true;
                break;
            }
        }
    }

    if (!$found) {
        return 'field';
    }

    $operator = isset($filter['operator']) ? (string) $filter['operator'] : '';

    return in_array($operator, pg_form_list_view_filter_operators(), true) ? '' : 'operator';
}

/**
 * Whether the stored filters of a classic Form List View show no record at
 * all. Counted as pg_sw_form_list_filter_sql() counts a designed list's and
 * decided by the same pg_sw_filter_sql_closed(). Pure.
 *
 * @param array $filters         the view's form_list_view_filters rows, without
 *                               the browse filter a visitor picked
 * @param array $custom_fields   the form's fields, each with an `id`
 * @param array $standard_fields get_standard_fields_for_view()
 * @return bool
 */
function pg_form_list_view_filters_closed($filters, $custom_fields, $standard_fields)
{
    $counts = array('missing' => 0, 'invalid' => 0);

    foreach ($filters as $filter) {
        $problem = pg_form_list_view_filter_problem($filter, $custom_fields, $standard_fields);

        if ($problem === 'field') {
            $counts['missing']++;
        } elseif ($problem === 'operator') {
            $counts['invalid']++;
        }
    }

    return pg_sw_filter_sql_closed($counts);
}

/**
 * The date field that holds a post planned ahead off a classic Form List
 * View until its time, and its rules, by the reading of the designed lists,
 * the flows and the Fediverse posts (ws_flow_records_live_field()): the one
 * field the filters compare with now or today by "less than (or equal to)".
 * The filters of a classic list all hold together, so each of them counts.
 *
 * @param array $filters       the filters the list applies, none when closed
 * @param array $custom_fields the form's fields, each with an `id` and a `type`
 * @return array array(field id, rules); 0 and none when no such field holds it
 */
function pg_form_list_view_live_filter($filters, $custom_fields)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_records.php');

    // By id: two fields of a form can have one name.
    $named = array();

    foreach ($filters as $filter) {
        $standard = (string) $filter['standard_field'];
        $named[] = array('field' => ($standard !== '') ? $standard : '#' . (int) $filter['form_field_id']) + $filter;
    }

    $live = ws_flow_records_live_field($named);

    foreach ($custom_fields as $custom_field) {
        if (($live === '#' . (int) $custom_field['id']) && in_array((string) $custom_field['type'], array('date', 'date and time'), true)) {
            return array((int) $custom_field['id'], ws_flow_records_live_rules($named, $live));
        }
    }

    return array(0, array());
}

/**
 * The form's fields a classic Form List View searches, lists under browse
 * and offers in its advanced search: all of them for whoever may edit the form's records, for anybody else those that
 * are not for office use only, whether the layout shows them or not. Pure.
 *
 * @param array $custom_fields the form's fields, each with `office_use_only`
 * @param bool  $edits         pg_sw_can_edit_submitted_forms() of the form
 * @return array
 */
function pg_form_list_view_search_fields($custom_fields, $edits)
{
    if ($edits) {
        return $custom_fields;
    }

    return array_values(array_filter($custom_fields, function ($custom_field) {
        return empty($custom_field['office_use_only']);
    }));
}

/**
 * The fields of a form with one RSS element that everybody may read, in the
 * order given. The feed of a list and the site search's index are one text
 * for all, so they take the fields a visitor searches. Pure.
 *
 * @param array  $fields    the form's fields or a record's values, each with
 *                          `rss_field` and `office_use_only`
 * @param string $rss_field the RSS element
 * @return array
 */
function pg_form_list_view_rss_fields($fields, $rss_field)
{
    return array_values(array_filter(pg_form_list_view_search_fields($fields, false), function ($field) use ($rss_field) {
        return (string) $field['rss_field'] === (string) $rss_field;
    }));
}

/**
 * The dynamic fields of an advanced search as its script needs them
 * (init_form_list_view(), frontend.src.js): each field's name and pick list,
 * and for each choice the records that hold it. The script only compares the
 * records with each other, so they are numbered within the page. Pure.
 *
 * @param array $dynamic_fields the page's dynamic fields with their filters
 * @return array
 */
function pg_form_list_view_script_fields($dynamic_fields)
{
    $numbers = array();
    $out = array();

    foreach ($dynamic_fields as $field) {
        $filters = array();

        foreach ($field['filters'] ?? array() as $filter) {
            $forms = array();

            foreach ($filter['forms'] as $form_id) {
                if (!isset($numbers[$form_id])) {
                    $numbers[$form_id] = count($numbers) + 1;
                }

                $forms[] = $numbers[$form_id];
            }

            $filters[] = array('name' => $filter['name'], 'forms' => $forms);
        }

        $out[] = array(
            'name' => $field['name'],
            'html_field_name' => $field['html_field_name'] ?? '',
            'filters' => $filters,
        );
    }

    return $out;
}

/**
 * Whether a saved field was readable by everybody and now is for office use
 * only: the site search's index then holds text to be written again
 * (pg_search_index_rebuild_soon()). Pure.
 *
 * @param mixed $was the field's stored `office_use_only`
 * @param mixed $is  the saved one
 * @return bool
 */
function pg_form_field_leaves_index($was, $is)
{
    return empty($was) && !empty($is);
}

/**
 * The browse fields of a view without those its reader does not see. A row
 * whose field is not in the view's form is left as it is. Pure.
 *
 * @param array $browse_fields the view's browse fields, each with an `id`
 * @param array $custom_fields the form's fields
 * @param array $reader_fields pg_form_list_view_search_fields()
 * @return array
 */
function pg_form_list_view_reader_browse($browse_fields, $custom_fields, $reader_fields)
{
    $left_out = array_diff(array_column($custom_fields, 'id'), array_column($reader_fields, 'id'));

    return array_values(array_filter($browse_fields, function ($browse_field) use ($left_out) {
        return !in_array($browse_field['id'], $left_out);
    }));
}

/**
 * Whether an advanced search tag names a field of the form that its reader
 * does not see. A name that is no field of the form is not one. Pure.
 *
 * @param string $name          the tag's name in lower case
 * @param array  $custom_fields the form's fields
 * @param array  $reader_fields pg_form_list_view_search_fields()
 * @return bool
 */
function pg_form_list_view_reader_lacks($name, $custom_fields, $reader_fields)
{
    $names = function ($fields) {
        return array_map('mb_strtolower', array_column($fields, 'name'));
    };

    return in_array($name, $names($custom_fields), true) && !in_array($name, $names($reader_fields), true);
}

/**
 * The names a row of a classic Form List View prints whoever's record it is,
 * as keys. A part between {if} and {endif} is left out, and of a [[...||...]]
 * part only the name it asks for counts, as it is printed whenever it has a
 * value. A link to the record counts as its code, unless the form's records
 * have readable addresses. Read in the order the page draws a row. Pure.
 *
 * @param string $layout      the layout of a row
 * @param bool   $pretty_urls check_if_pretty_urls_are_enabled() of the form
 * @return array
 */
function pg_form_list_view_shown_names($layout, $pretty_urls)
{
    $layout = str_replace('^^form_item_view^^', $pretty_urls ? '' : '^^reference_code^^', (string) $layout);

    // A name no field has stands in for the {if} part, so a [[...]] part
    // around it is not taken to ask for the name that follows.
    $layout = preg_replace('/\{if\s*(.*?\^\^(.*?)\^\^.*?)?(\s*(.*?)\s*)?(\'(.*?)\')?(\s*\}(.*?))?(\{\s*else\s*\}(.*?))?\{\s*endif\s*\}/si', '^^{if}^^', $layout);

    if (!is_string($layout)) {
        return array();
    }

    $layout = preg_replace_callback('/\[\[(.*?\^\^(.*?)\^\^.*?)(\|\|(.*?))?\]\]/si', function ($part) {
        $name = mb_strtolower($part[2]);

        // The page asks for the next name after the code, if there is one.
        if (($name === 'reference_code') && preg_match('/\^\^reference_code\^\^.*?\^\^(.*?)\^\^/si', $part[1], $next)) {
            $name = mb_strtolower($next[1]);
        }

        return '^^' . $name . '^^';
    }, $layout);

    return is_string($layout) ? pg_sw_template_tokens($layout) : array();
}

/**
 * The record's own columns a classic Form List View searches and offers in
 * its advanced search, by the rule of the designed lists
 * (pg_sw_list_search_reads()): those its rows show, or all of them for
 * whoever may edit the form's records. Pure.
 *
 * @param array  $standard_fields        get_standard_fields_for_view()
 * @param array  $layout_standard_fields those the layout's names stand for
 *                                       (pg_form_view_standard_fields())
 * @param string $layout                 the layout of a row
 * @param bool   $pretty_urls            check_if_pretty_urls_are_enabled()
 * @param bool   $edits                  pg_sw_can_edit_submitted_forms()
 * @return array rows of $standard_fields
 */
function pg_form_list_view_search_standard($standard_fields, $layout_standard_fields, $layout, $pretty_urls, $edits)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_list_search.php');

    $shown = array_intersect_key(
        pg_form_list_view_shown_names($layout, $pretty_urls),
        array_flip(array_column($layout_standard_fields, 'value')));

    // The names already hold the code a link carries.
    $reads = pg_sw_list_search_reads(array_column($standard_fields, 'value'), array(), $shown, false, $edits);

    return array_values(array_filter($standard_fields, function ($standard_field) use ($reads) {
        return in_array($standard_field['value'], $reads['columns'], true);
    }));
}
