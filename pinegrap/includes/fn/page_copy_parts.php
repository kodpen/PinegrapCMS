<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a page keeps outside its own row in `page`, copied to its duplicate:
 * the texts of its page regions, the fields and settings of its form, and
 * the settings of its page type. Shared by Duplicate Page
 * (duplicate_page_f.php) and the copy of a visual design with its pages
 * (duplicate_style.php).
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
 * The lists a page type keeps in tables of their own, as table => the column
 * that names the page. Pure.
 *
 * @param string $page_type
 * @return array
 */
function pg_page_copy_list_tables($page_type)
{
    $tables = array(
        'form list view'      => array(
            'form_list_view_filters'       => 'page_id',
            'form_list_view_browse_fields' => 'page_id'),
        'form view directory' => array('form_view_directories_form_list_views_xref' => 'form_view_directory_page_id'),
        'calendar view'       => array('calendar_views_calendars_xref' => 'page_id'),
        'calendar event view' => array('calendar_event_views_calendars_xref' => 'page_id'),
    );

    return $tables[(string) $page_type] ?? array();
}

/**
 * The name of a copied form: the next one in the [n] series no form has,
 * cut before its number to fit the column (100 characters).
 *
 * @param string        $form_name
 * @param callable|null $taken whether a form has this name; asks the database when null
 * @return string
 */
function pg_page_copy_form_name($form_name, $taken = null)
{
    if ($taken === null) {
        $taken = function ($name) {
            return db_value("SELECT COUNT(*) FROM custom_form_pages WHERE form_name = '" . e($name) . "'") > 0;
        };
    }

    do {
        $form_name = pg_bracket_suffix_name($form_name, 100);
    } while ($taken($form_name));

    return $form_name;
}

/**
 * A form widget's row as the copy of it for one page, what "Make a copy for
 * this page" of the visual editor makes (_swForkForThisPage()): the same
 * layout and settings under the page's name. The controls' row ids belong to
 * the original's pages, and so does a form name kept on the widget for all
 * its pages: the copy starts without either. Pure.
 *
 * @param array  $widget    _pg_cf_page_form_widgets() entry: tree, config
 * @param string $page_name the copy's page
 * @return array a row for pg_shared_component_insert()
 */
function pg_page_copy_form_widget_row($widget, $page_name)
{
    $strip = function ($node) use (&$strip) {
        if (!is_array($node)) {
            return $node;
        }

        if (isset($node['props']['_cf']) && is_array($node['props']['_cf'])) {
            unset($node['props']['_cf']['ids']);

            // An empty list would come back to the editor as a list, not as
            // the record it keeps the field's settings in.
            if (!$node['props']['_cf']) {
                unset($node['props']['_cf']);
            }
        }

        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $i => $child) {
            $node['children'][$i] = $strip($child);
        }

        return $node;
    };

    $config = (array) $widget['config'];
    unset($config['form_name']);

    $slug = strtr((string) $page_name, array('ı' => 'i', 'İ' => 'i', 'ş' => 's', 'Ş' => 's', 'ğ' => 'g', 'Ğ' => 'g',
        'ü' => 'u', 'Ü' => 'u', 'ö' => 'o', 'Ö' => 'o', 'ç' => 'c', 'Ç' => 'c'));
    $slug = substr(trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($slug)), '-'), 0, 40);

    return array(
        'name' => (($slug !== '') ? $slug : 'page') . '-form-widget',
        'tree_json' => pg_designer_tree_encode($strip($widget['tree'])),
        'system_region_config' => json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    );
}

/**
 * Gives a copied page form widgets of its own in place of the ones it was
 * copied with, so a question changed on one page stays as it is on the
 * other. Only the widgets that are the page's own form: every other widget,
 * and one that shows another page's form, is meant to be shared and stays.
 * Called before pg_page_copy_designed_form() writes the copy's fields; not
 * for a draft that is written back onto the page it was copied from, which
 * keeps that page's form.
 *
 * @param int   $to_page_id
 * @param int   $user_id
 * @param array $made original widget id => its copy's, for pages copied
 *                    together (a design): pages that share a form go on
 *                    sharing one
 */
function pg_page_copy_own_form_widgets($to_page_id, $user_id, &$made = array())
{
    $widgets = pg_multi_page_design_ready() ? _pg_cf_page_form_widgets($to_page_id) : array();

    if (!$widgets) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_leftovers.php');

    $page = db_item("SELECT page_name, page_tree_json, page_tree_code FROM page WHERE page_id = '" . (int) $to_page_id . "' LIMIT 1");
    $map = array();

    foreach ($widgets as $widget) {
        $id = (int) $widget['id'];

        if (!isset($made[$id])) {
            $copy = pg_shared_component_insert(pg_page_copy_form_widget_row($widget, $page['page_name']), $user_id);

            if ($copy === null) {
                continue;
            }

            $made[$id] = (int) $copy['id'];
            pg_audit_record('create', 'shared_components', $copy['id']);
        }

        $map[$id] = $made[$id];
    }

    if ($map) {
        db_q("UPDATE page SET page_tree_json = ?, page_tree_code = ? WHERE page_id = ?", array(
            pg_design_leftover_remap($page['page_tree_json'], $map),
            pg_design_leftover_remap($page['page_tree_code'], $map),
            (int) $to_page_id));
    }
}

/**
 * The fields a form widget in the copied layout describes: they belong to
 * the page, not to the widget, so the copy gets rows of its own, as on a save
 * in the visual editor. A page of another type than custom form takes the
 * original form's settings first (pg_page_copy_type_settings() carries a
 * custom form's), and its settings that name a field then point at the
 * copy's own field. Does nothing on a page without a form.
 */
function pg_page_copy_designed_form($from_page_id, $to_page_id, $page_type, $user_id)
{
    $copied_fields = false;

    if (($page_type != 'custom form') && _pg_cf_page_form_widgets($to_page_id)) {
        $form_name = (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . (int) $from_page_id . "' LIMIT 1");

        if ($form_name !== '') {
            $copied_fields = pg_cf_copy_form_settings($from_page_id, $to_page_id, pg_page_copy_form_name($form_name));
        }
    }

    pg_cf_reconcile_page_form($to_page_id, $user_id);

    if ($copied_fields !== false) {
        pg_cf_copy_form_field_settings($to_page_id, $copied_fields);
    }
}

/**
 * The texts of a page's regions.
 *
 * @param int          $from_page_id
 * @param int          $to_page_id
 * @param int          $user_id
 * @param array|string $keywords find_replace() keywords, '' for none
 */
function pg_page_copy_region_texts($from_page_id, $to_page_id, $user_id, $keywords = '')
{
    foreach ((array) db_items("SELECT pregion_content, pregion_order, collection FROM pregion WHERE pregion_page = '" . (int) $from_page_id . "' ORDER BY pregion_order") as $region) {
        if ($keywords) {
            $region['pregion_content'] = find_replace(array(
                'content' => $region['pregion_content'],
                'keywords' => $keywords));
        }

        db_q("INSERT INTO pregion (pregion_name, pregion_content, pregion_page, pregion_order, collection, pregion_user, pregion_timestamp) VALUES (?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP())", array(time() . '_' . $region['pregion_order'], (string) $region['pregion_content'], (string) $to_page_id, (string) $region['pregion_order'], (string) $region['collection'], (string) $user_id)) or output_error('Query failed');
    }
}

/**
 * The fields, lists and settings a page has by its type.
 */
function pg_page_copy_type_settings($from_page_id, $to_page_id, $page_type, $user_id)
{
    $from = (int) $from_page_id;
    $to = (int) $to_page_id;

    if (in_array($page_type, array('custom form', 'shipping address and arrival', 'billing information', 'express order'), true)) {
        // Every column of the fields, their choices and pick list targets;
        // fields a designed form widget on the copy already wrote are kept.
        pg_cf_copy_page_fields($from, $to, $user_id);
    }

    foreach (pg_page_copy_list_tables($page_type) as $table => $column) {
        foreach ((array) db_items("SELECT * FROM " . $table . " WHERE " . $column . " = '" . $from . "'") as $row) {
            pg_cf_insert_copied_row($table, pg_cf_copy_row($row, array($column => $to)));
        }
    }

    // The tag cloud of a search results page.
    if ($page_type == 'search results') {
        $search = db_item("SELECT search_catalog_items, product_group_id FROM search_results_pages WHERE page_id = '" . $from . "'");

        if ($search) {
            update_tag_cloud_keywords_for_search_results_page_type($to, $search['search_catalog_items'], $search['product_group_id']);
        }
    }

    if (!check_for_page_type_properties($page_type)) {
        return;
    }

    // A form list or item view keeps a second set for collection B.
    $collections = (($page_type == 'form list view') || ($page_type == 'form item view')) ? array('a', 'b') : array('');

    foreach ($collections as $collection) {
        $properties = get_page_type_properties($from, $page_type, $collection);

        if (!$properties) {
            continue;
        }

        unset($properties['id']);
        $properties['page_id'] = $to;

        if ($page_type == 'custom form') {
            $properties['form_name'] = pg_page_copy_form_name($properties['form_name']);
        }

        create_or_update_page_type_record($page_type, $properties);
    }
}
