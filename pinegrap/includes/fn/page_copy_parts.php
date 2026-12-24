<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a page keeps outside its own row in `page`, copied to its duplicate:
 * the texts of its page regions, the fields and settings of its form, and
 * the settings of its page type. Shared by Duplicate Page
 * (duplicate_page_f.php) and the copy of a visual design with its pages
 * (duplicate_style.php). The same for a live page a draft was written onto:
 * a new version (page_versions.php), an experiment's winner or its running
 * variant (experiments_sheet.php).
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
 * A design's list of stylesheets or scripts (style_custom_css,
 * style_custom_js) with a second page named wherever the first one is: a
 * file limited to some pages of the design (its `pages`) loads on $to_page_id
 * too when it loads on $from_page_id for being named there. A file of every
 * page names none and stays as it is. The same text when nothing changes.
 * Pure.
 *
 * @param string $json
 * @param int    $from_page_id
 * @param int    $to_page_id
 * @return string
 */
function pg_page_copy_file_pages($json, $from_page_id, $to_page_id)
{
    $list = json_decode((string) $json, true);
    $from = (string) (int) $from_page_id;
    $to = (string) (int) $to_page_id;
    $changed = false;

    foreach (is_array($list) ? $list : array() as $i => $entry) {
        if (!is_array($entry) || empty($entry['pages']) || !is_array($entry['pages'])) {
            continue;
        }

        $pages = array_map('strval', array_filter($entry['pages'], 'is_scalar'));

        if (in_array($from, $pages, true) && !in_array($to, $pages, true)) {
            $list[$i]['pages'][] = $to;
            $changed = true;
        }
    }

    return $changed ? json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $json;
}

/**
 * Lets the files a design limits to one of its pages load on another of its
 * pages: on a copy, or on the live page a draft was written onto.
 *
 * @param int $from_page_id
 * @param int $to_page_id
 * @return bool whether the design changed
 */
function pg_page_copy_design_files($from_page_id, $to_page_id)
{
    if (((int) $from_page_id <= 0) || ((int) $to_page_id <= 0) || !pg_multi_page_design_ready()) {
        return false;
    }

    $style = db_item("SELECT style.style_id, style.style_custom_css, style.style_custom_js
        FROM page INNER JOIN style ON style.style_id = page.page_style
        WHERE page.page_id = '" . (int) $to_page_id . "' LIMIT 1");

    if (!is_array($style)) {
        return false;
    }

    $css = pg_page_copy_file_pages($style['style_custom_css'], $from_page_id, $to_page_id);
    $js = pg_page_copy_file_pages($style['style_custom_js'], $from_page_id, $to_page_id);

    if (($css === (string) $style['style_custom_css']) && ($js === (string) $style['style_custom_js'])) {
        return false;
    }

    db_q("UPDATE style SET style_custom_css = ?, style_custom_js = ? WHERE style_id = ?", array($css, $js, (int) $style['style_id']));

    return true;
}

/**
 * The fields a live page's form is written with when visitors get a draft's
 * layout under its address: the ones the draft draws, on the page's own
 * field of the same name where it has one, then the page's other fields, so
 * no submitted answer is deleted. A page has one form, and a required field
 * no visitor is shown refuses every message, so on a page the draft was
 * written onto ($beside false) the fields it draws no more are not required
 * any longer. While both layouts are shown ($beside, an experiment) the
 * page's own fields stay as they are, and a field only the draft draws is
 * not required, or the page's own form would be refused. Pure.
 *
 * @param array[] $drawn  _pg_cf_controls() of the draft's form
 * @param array[] $fields pg_cf_load_page_fields() of the live page, each
 *                        with its stored `rules`
 * @param bool    $beside
 * @return array[] array() when the draft draws no form, or none the page lacks
 */
function pg_page_copy_form_fields($drawn, $fields, $beside)
{
    $key = function ($field) {
        return mb_strtolower(trim((string) $field['name']), 'UTF-8');
    };
    $own = array();
    $out = array();
    $new = 0;
    $dropped = 0;

    foreach ((array) $fields as $field) {
        $own[$key($field)] = $field;
    }

    foreach ((array) $drawn as $field) {
        $name = $key($field);

        if (isset($out[$name])) {
            continue;
        }

        if (isset($own[$name])) {
            // A field that comes back into the design is asked for again.
            if (!$beside && ((!empty($field['required']) !== !empty($own[$name]['required']))
                || (!empty($field['rules']) && empty($own[$name]['rules'])))) {
                $dropped++;
            }

            $field = $beside ? $own[$name] : array_merge($field, array('id' => (int) $own[$name]['id']));
        } else {
            $field['id'] = 0;
            $new++;

            if ($beside && $own) {
                $field['required'] = 0;
            }
        }

        $out[$name] = $field;
    }

    foreach ($out ? $own : array() as $name => $field) {
        if (!isset($out[$name])) {
            if (!$beside && (!empty($field['required']) || !empty($field['rules']))) {
                $field['required'] = 0;
                $field['rules'] = array();
                $dropped++;
            }

            $out[$name] = $field;
        }
    }

    return (($new + $dropped) > 0) ? array_values($out) : array();
}

/**
 * Gives a live page the form of the draft whose layout visitors get under
 * its address: a draft written onto it, or an experiment's variant. A form's
 * fields and settings belong to a page, not to the form widget, so a form
 * added in the draft has none on the live page, and what a visitor sent
 * there was stored nowhere. A page with no form takes the draft's settings
 * under the draft's form name (the draft's own form gets the next free one);
 * a page that has one keeps its settings. Named twice, a page's own layout
 * says which of its fields are asked for: a page taken back.
 *
 * @param int  $draft_page_id
 * @param int  $live_page_id
 * @param int  $user_id
 * @param bool $beside the live page's own layout is shown too
 * @return bool whether the live page's form was written
 */
function pg_page_copy_form_onto($draft_page_id, $live_page_id, $user_id, $beside = false)
{
    $draft = (int) $draft_page_id;
    $live = (int) $live_page_id;

    if (($draft <= 0) || ($live <= 0) || !pg_cf_page_form_ready()) {
        return false;
    }

    $widgets = _pg_cf_page_form_widgets($live, json_decode((string) pg_page_tree_json($draft), true));
    $drawn = array();

    foreach ($widgets as $widget) {
        $drawn = array_merge($drawn, array_values(_pg_cf_controls($widget['tree'], $live)));
    }

    $own = $drawn ? pg_cf_load_page_fields($live) : array();

    // The writer sets a field's visitor rules from what it is given.
    if ($own && pg_schema_has('form_fields', 'rules')) {
        $rules = array_column((array) db_items("SELECT id, rules FROM form_fields WHERE page_id = '$live' AND form_type = 'custom'"), 'rules', 'id');

        foreach ($own as $i => $field) {
            $stored = json_decode((string) ($rules[$field['id']] ?? ''), true);
            $own[$i]['rules'] = is_array($stored) ? $stored : array();
        }
    }

    $fields = $drawn ? pg_page_copy_form_fields($drawn, $own, $beside) : array();

    if (!$fields) {
        return false;
    }

    $live_name = (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '$live' LIMIT 1");
    $name = ($live_name !== '') ? $live_name : (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '$draft' LIMIT 1");
    $copied = false;

    if (($live_name === '') && ($name !== '')) {
        db_q("UPDATE custom_form_pages SET form_name = ? WHERE page_id = ?", array(pg_page_copy_form_name($name), $draft));
        $copied = pg_cf_copy_form_settings($draft, $live, $name);
    }

    pg_cf_sync_page_form($live, $fields, $name, (int) $user_id);

    $ids = array();

    foreach (pg_cf_load_page_fields($live) as $field) {
        $ids[mb_strtolower((string) $field['name'], 'UTF-8')] = (int) $field['id'];
    }

    // The writer drops an upload folder the signed-in person may not edit;
    // in the general job nobody is signed in. The draft's own field has the
    // folder its designer was allowed to choose.
    if (pg_cf_form_fields_has_column('upload_folder_id')) {
        db("UPDATE form_fields own_field, form_fields draft_field
            SET own_field.upload_folder_id = draft_field.upload_folder_id
            WHERE own_field.page_id = '$live' AND draft_field.page_id = '$draft'
                AND own_field.form_type = 'custom' AND draft_field.form_type = 'custom'
                AND own_field.name = draft_field.name AND own_field.upload_folder_id = 0");
    }

    foreach ($widgets as $widget) {
        _pg_cf_stamp_ids($widget, $live, $ids);
    }

    if ($copied !== false) {
        pg_cf_copy_form_field_settings($live, $copied);
    }

    return true;
}

/**
 * What a page needs beside its layout when a draft was written onto it: the
 * files the design limits to the draft, and the draft's form.
 *
 * @param int $draft_page_id
 * @param int $live_page_id
 * @param int $user_id
 */
function pg_page_copy_onto_live($draft_page_id, $live_page_id, $user_id)
{
    pg_page_copy_design_files($draft_page_id, $live_page_id);
    pg_page_copy_form_onto($draft_page_id, $live_page_id, $user_id);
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
