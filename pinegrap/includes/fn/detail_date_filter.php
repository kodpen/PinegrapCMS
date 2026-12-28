<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A detail widget keeps back what its list keeps back: the date fields the
 * public lists of a form hold their records to, and the Site health hint of
 * a detail widget of that form without a filter on such a field.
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

require_once(PG_FUNCTIONS_DIR . '/includes/record_files.php');

// How many widgets the Site health hint names; the rest are counted.
const PG_DETAIL_DATE_FILTER_NAMED = 20;

/**
 * The fields a widget's filters compare with today or now, by the lower-case
 * name the filters compare: 'until' those that hold a record back until its
 * date, 'ahead' those that ask for a date still to come. Pure.
 *
 * @param mixed $cfg the widget's system_region_config
 * @return array array('until' => name => true, 'ahead' => name => true)
 */
function pg_detail_date_filter_fields($cfg)
{
    $out = array('until' => array(), 'ahead' => array());
    $sides = array(
        'is less than'                => 'until',
        'is less than or equal to'    => 'until',
        'is greater than'             => 'ahead',
        'is greater than or equal to' => 'ahead',
    );

    foreach ((array) (is_array($cfg) ? ($cfg['filters'] ?? array()) : array()) as $filter) {
        if (!is_array($filter) || !is_scalar($filter['field'] ?? null) || !is_string($filter['operator'] ?? null)) {
            continue;
        }

        $field = mb_strtolower(trim((string) $filter['field']), 'UTF-8');

        if (($field !== '')
            && ((string) ($filter['value'] ?? '') === '')
            && in_array($filter['dynamic_value'] ?? '', array('current date', 'current date and time'), true)
            && isset($sides[$filter['operator']])) {
            $out[$sides[$filter['operator']]][$field] = true;
        }
    }

    return $out;
}

/**
 * The fields the public lists of one form hold records back by. A field
 * another public list asks dates still to come of (a list of what is coming)
 * is left out: those records are shown on purpose. Pure.
 *
 * @param array[] $lists the configs of the form's lists
 * @return string[]
 */
function pg_detail_date_filter_held(array $lists)
{
    $until = array();
    $ahead = array();

    foreach ($lists as $cfg) {
        if (pg_record_file_widget_public($cfg)) {
            $fields = pg_detail_date_filter_fields($cfg);
            $until += $fields['until'];
            $ahead += $fields['ahead'];
        }
    }

    return array_map('strval', array_keys(array_diff_key($until, $ahead)));
}

/**
 * The public detail widgets that lack a filter their form's lists have. Pure.
 *
 * @param array[] $widgets id => array('form' => the form's page id, 'cfg' =>
 *                         the widget's config)
 * @return int[] ids
 */
function pg_detail_date_filter_missing(array $widgets)
{
    $types = pg_record_file_widget_types();
    $lists = array();
    $views = array();

    foreach ($widgets as $id => $widget) {
        $type = $types[(string) ($widget['cfg']['regionType'] ?? '')] ?? '';

        if (((int) $widget['form'] <= 0) || !pg_record_file_widget_public($widget['cfg'])) {
            continue;
        }

        if ($type === 'form_list_view') {
            $lists[(int) $widget['form']][] = $widget['cfg'];
        } elseif ($type === 'form_item_view') {
            $views[(int) $id] = $widget;
        }
    }

    $missing = array();

    foreach ($views as $id => $view) {
        $held = pg_detail_date_filter_held($lists[(int) $view['form']] ?? array());

        if (array_diff($held, array_map('strval', array_keys(pg_detail_date_filter_fields($view['cfg'])['until'])))) {
            $missing[] = $id;
        }
    }

    return $missing;
}

/**
 * The rows of the Site health hint: each widget by its name and its page,
 * linked to where the page is edited, and one row that counts those not
 * named. Pure.
 *
 * @param array[] $widgets name, page, href
 * @return array[]
 */
function pg_detail_date_filter_rows(array $widgets)
{
    $rows = array();

    foreach (array_slice($widgets, 0, PG_DETAIL_DATE_FILTER_NAMED) as $widget) {
        $rows[] = array(
            'label' => $widget['name'] . ' (' . $widget['page'] . ')',
            'state' => 'info',
            'when'  => '',
            'href'  => $widget['href'],
        );
    }

    if (count($widgets) > count($rows)) {
        $rows[] = array(
            'label' => lang(array('string' => '{var:1} more', 'vars' => pg_format_number(count($widgets) - count($rows), 0))),
            'state' => 'info',
            'when'  => '',
        );
    }

    return $rows;
}

/**
 * The detail widgets on pages open to more than the staff that lack a date
 * filter a list of their form has, for Site health. One query over the
 * widgets' settings, without their layouts; the pages' layouts are read only
 * when a widget lacks the filter.
 *
 * @return array|null count and rows (pg_detail_date_filter_rows()), null
 *                    when there is none
 */
function pg_detail_date_filter_status()
{
    $widgets = array();
    $names = array();
    $dated = false;

    foreach ((array) db_items(
        "SELECT id, name, system_region_config FROM shared_components
        WHERE system_region_config LIKE '%\"form_item_view\"%' OR system_region_config LIKE '%\"current date%'
        ORDER BY name, id") as $row) {
        $cfg = json_decode((string) $row['system_region_config'], true);

        if (is_array($cfg)) {
            $widgets[(int) $row['id']] = array('form' => 0, 'cfg' => $cfg);
            $names[(int) $row['id']] = (string) $row['name'];
            $dated = $dated || pg_detail_date_filter_fields($cfg)['until'];
        }
    }

    if (!$dated) {
        return null;
    }

    foreach ($widgets as $id => $widget) {
        $widgets[$id]['form'] = pg_sw_form_widget_form_page_id($widget['cfg']);
    }

    $missing = pg_detail_date_filter_missing($widgets);

    if (!$missing) {
        return null;
    }

    $index = pg_sw_widget_page_index();
    $found = array();

    foreach ($missing as $id) {
        foreach ($index['by_sid'][$id] ?? array() as $position) {
            $page = $index['pages'][$position];
            $folder = (int) $page['page_folder'];

            if (!pg_page_is_draft($folder) && (get_access_control_type($folder) !== 'private')) {
                $found[] = array(
                    'name' => $names[$id],
                    'page' => (string) $page['page_name'],
                    'href' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . pg_page_edit_url_by_id((int) $page['page_id']),
                );

                break;
            }
        }
    }

    return $found ? array('count' => count($found), 'rows' => pg_detail_date_filter_rows($found)) : null;
}
