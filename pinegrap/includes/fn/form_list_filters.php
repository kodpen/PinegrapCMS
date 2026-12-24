<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The stored filters of a classic Form List View (form_list_view_filters):
 * which of them cannot be applied, and whether the list is closed for it.
 * Every path that turns those rows into SQL asks here first: the page, the
 * form view directory, the feed, the sitemap and the search index.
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
