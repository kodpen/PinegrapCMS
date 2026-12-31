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
    $widgets = pg_multi_page_design_ready() ? _pg_cf_page_direct_forms($to_page_id) : array();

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

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_binding_save.php');

    if (($refused = pg_cf_contact_field_refused_text()) !== '') {
        log_activity($refused);
    }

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
    $choices = function ($field) {
        return array_map(function ($option) {
            return array((string) $option['value'], (string) $option['label']);
        }, pg_cf_option_list($field['options'] ?? array()));
    };
    // What a field asks of a visitor: a rule the draft adds beside one the
    // page's own field has already is a change too.
    $asks = function ($field) {
        return pg_cf_visitor_rules($field['rules'] ?? array(), (string) ($field['type'] ?? ''));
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
            // A field that comes back into the design is asked for again, the
            // site takes only the choices the page's own field has, and what
            // the field is (a number box) is told by its kind alone.
            if (!$beside && ((!empty($field['required']) !== !empty($own[$name]['required']))
                || ($asks($field) !== $asks($own[$name]))
                || (pg_cf_field_kind($field) !== pg_cf_field_kind($own[$name]))
                || ($choices($field) !== $choices($own[$name])))) {
                $dropped++;
            }

            // Drawn again, so asked again.
            $field = $beside ? array_merge($own[$name], array('retired' => false)) : array_merge($field, array('id' => (int) $own[$name]['id']));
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
            if (!$beside && (!empty($field['required']) || $asks($field))) {
                $field['required'] = 0;
                // Its answers stay, and are read by what the field is.
                $field['rules'] = array_diff_key(pg_cf_rules_clean($field['rules'] ?? array(), (string) ($field['type'] ?? '')), $asks($field));
                $dropped++;
            }

            $out[$name] = $field;
        }
    }

    return (($new + $dropped) > 0) ? array_values($out) : array();
}

/**
 * The fields a live page's form is written with, a new one with the
 * "Include in translation" switch of the draft's own row. The control in the
 * draft's design holds only the value the row began with. A field the live
 * page has keeps its row's switch (pg_cf_translate_flag()) until
 * pg_page_copy_form_switches_onto(). The value goes over whole, so one nobody
 * turned keeps following the default (pg_tr_field_on()). Pure.
 *
 * @param array[] $fields pg_page_copy_form_fields()
 * @param array[] $rows   pg_cf_load_page_fields() of the draft
 * @return array[]
 */
function pg_page_copy_form_switches($fields, $rows)
{
    $switches = array();

    foreach ((array) $rows as $row) {
        if (isset($row['translate'])) {
            $switches[mb_strtolower(trim((string) $row['name']), 'UTF-8')] = $row['translate'];
        }
    }

    foreach ($fields as $i => $field) {
        $name = mb_strtolower(trim((string) $field['name']), 'UTF-8');

        if (empty($field['id']) && isset($switches[$name])) {
            $fields[$i]['translate'] = $switches[$name];
        }
    }

    return $fields;
}

/**
 * Carries the "Include in translation" switches of a draft's fields to the
 * fields of the same name the live page's form has. Only a closed one is
 * carried: publishing must not start sending a field's answers to the
 * translation service, so a field open in the draft and closed on the live
 * page stays closed and the activity log names it. The texts of a field
 * closed here leave the store. Both are asked as fields of the live form: a
 * page keeps its own "Use as a collection" when a draft is written onto it.
 * A field opened by hand on the live page is closed only by one closed by
 * hand in the draft, not by the default of a staff-only field.
 *
 * @param int     $draft
 * @param int     $live
 * @param int     $user_id
 * @param array[] $drawn the fields the draft draws
 */
function pg_page_copy_form_switches_onto($draft, $live, $user_id, $drawn)
{
    $draft = (int) $draft;
    $live = (int) $live;

    if (($draft === $live) || !pg_schema_has('form_fields', 'translate_values')) {
        return;
    }

    $key = function ($field) {
        return mb_strtolower(trim((string) $field['name']), 'UTF-8');
    };
    // Any other type has no switch and its row says 1.
    $switches = function ($page_id) use ($key) {
        $out = array();

        foreach (pg_cf_load_page_fields($page_id) as $field) {
            if (in_array($field['type'], array('text box', 'text area'), true)) {
                $out[$key($field)] = $field;
            }
        }

        return $out;
    };
    $wanted = array_intersect_key($switches($draft), array_flip(array_map($key, $drawn)));
    $collects = pg_tr_form_collects($live);
    $close = array();
    $page_name = null;

    foreach (array_intersect_key($switches($live), $wanted) as $name => $field) {
        $said = $wanted[$name]['translate'];
        $on = pg_tr_field_on($said, $wanted[$name]['office_use_only'], $collects);

        if (!$on && ($field['translate'] !== 0) && (($said === 0) || ($field['translate'] === 1 && $field['translate_on']))) {
            $close[] = (int) $field['id'];
        }

        if (!$on || $field['translate_on']) {
            continue;
        }

        if ($page_name === null) {
            $page_name = (string) db_value("SELECT page_name FROM page WHERE page_id = '$live'");
        }

        log_activity(lang(array(
            'string' => 'The field "{var:1}" was not opened for translation on the page ({var:2}): "Include in translation" is on in the draft and off in the live form. Turn it on in the live form if its answers are to be translated.',
            'vars'   => array(($field['label'] !== '') ? $field['label'] : $field['name'], $page_name),
        )));
    }

    if ($close && db("UPDATE form_fields SET translate_values = '0', user = '" . (int) $user_id . "', timestamp = UNIX_TIMESTAMP() WHERE page_id = '$live' AND form_type = 'custom' AND id IN (" . implode(',', $close) . ")")) {
        require_once(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php');
        pg_tr_form_fields_saved($live);
    }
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
            // Not the values its options had, which are no rule and which the
            // writer keeps by itself.
            $own[$i]['rules'] = is_array($stored) ? array_diff_key($stored, array('earlier' => true, 'option_keys' => true, 'retired' => true)) : array();
        }
    }

    $fields = $drawn ? pg_page_copy_form_fields($drawn, $own, $beside) : array();

    if (!$fields) {
        // The same form, whose switches may still differ.
        pg_page_copy_form_switches_onto($draft, $live, $user_id, $drawn);

        return false;
    }

    if ($draft !== $live) {
        $fields = pg_page_copy_form_switches($fields, pg_cf_load_page_fields($draft));
    }

    $live_name = (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '$live' LIMIT 1");
    $name = ($live_name !== '') ? $live_name : (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '$draft' LIMIT 1");
    $copied = false;

    if (($live_name === '') && ($name !== '')) {
        db_q("UPDATE custom_form_pages SET form_name = ? WHERE page_id = ?", array(pg_page_copy_form_name($name), $draft));
        $copied = pg_cf_copy_form_settings($draft, $live, $name);
    }

    pg_cf_sync_page_form($live, $fields, $name, (int) $user_id);
    pg_page_copy_form_switches_onto($draft, $live, $user_id, $drawn);

    // Written without a screen of its own (a release bundle, an experiment).
    foreach (pg_cf_option_notes() as $note) {
        log_activity($note['text']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_binding_save.php');

    if (($refused = pg_cf_contact_field_refused_text()) !== '') {
        log_activity($refused);
    }

    $ids = array();

    foreach (pg_cf_load_page_fields($live) as $field) {
        $ids[mb_strtolower((string) $field['name'], 'UTF-8')] = (int) $field['id'];
    }

    // The writer refuses a new upload folder the signed-in person may not
    // edit; in the general job nobody is signed in. The draft's own field has
    // the folder its designer was allowed to choose.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_upload_folder.php');
    pg_form_upload_folder_refused();

    if (pg_cf_form_fields_has_column('upload_folder_id')) {
        db("UPDATE form_fields own_field, form_fields draft_field
            SET own_field.upload_folder_id = draft_field.upload_folder_id
            WHERE own_field.page_id = '$live' AND draft_field.page_id = '$draft'
                AND own_field.form_type = 'custom' AND draft_field.form_type = 'custom'
                AND own_field.name = draft_field.name AND own_field.upload_folder_id != draft_field.upload_folder_id");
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
 * files the design limits to the draft, and the draft's form. The page's trail
 * says which draft its words are from.
 *
 * @param int $draft_page_id
 * @param int $live_page_id
 * @param int $user_id
 */
function pg_page_copy_onto_live($draft_page_id, $live_page_id, $user_id)
{
    // First: the layout is on the page already, should a later step fail.
    pg_audit_copied('page', $live_page_id, $draft_page_id);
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
            require_once(PG_FUNCTIONS_DIR . '/find_replace.php');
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
        // A designed checkout page keeps its settings in a row of its own, which
        // the copy would otherwise start anew: its Terms Page and whether it
        // offers offline payment on every order.
        if (pg_checkout_page_widget($to, 'express_order') !== null) {
            $checkout = db_item("SELECT * FROM express_order_pages WHERE page_id = '" . $from . "'");

            if ($checkout) {
                pg_cf_insert_copied_row('express_order_pages', pg_cf_copy_row($checkout, array('page_id' => $to)));
            }
        }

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

/**
 * The settings that name a page, a folder or a form field, as table => its
 * columns; every table holds the page the row belongs to in page_id (a form
 * view directory's in form_view_directory_page_id). Pure.
 *
 * @param string $kind 'page', 'folder' or 'field'
 * @return array
 */
function pg_page_copy_link_columns($kind)
{
    $orders = array('order_by_1_form_field_id', 'order_by_2_form_field_id', 'order_by_3_form_field_id', 'browse_show_by_default_form_field_id');
    $columns = array(
        'page' => array(
            'page' => array('comments_submitter_email_page_id', 'comments_watcher_email_page_id'),
            'custom_form_pages' => array('confirmation_page_id', 'confirmation_alternative_page_id', 'return_page_id', 'return_alternative_page_id',
                'submitter_email_page_id', 'administrator_email_page_id', 'watcher_page_id', 'membership_start_page_id', 'private_start_page_id'),
            'custom_form_confirmation_pages' => array('next_page_id'),
            'form_list_view_pages' => array('custom_form_page_id', 'form_item_view_page_id'),
            'form_item_view_pages' => array('custom_form_page_id'),
            'form_view_directories_form_list_views_xref' => array('form_list_view_page_id'),
            'calendar_view_pages' => array('calendar_event_view_page_id'),
            'catalog_pages' => array('catalog_detail_page_id'),
            'catalog_detail_pages' => array('next_page_id'),
            'search_results_pages' => array('catalog_detail_page_id'),
            'email_a_friend_pages' => array('next_page_id'),
            'affiliate_sign_up_form_pages' => array('next_page_id', 'terms_page_id'),
            'order_form_pages' => array('add_button_next_page_id', 'skip_button_next_page_id'),
            'shopping_cart_pages' => array('next_page_id_with_shipping', 'next_page_id_without_shipping'),
            'shipping_address_and_arrival_pages' => array('next_page_id', 'address_type_page_id'),
            'shipping_method_pages' => array('next_page_id'),
            'billing_information_pages' => array('next_page_id'),
            'order_preview_pages' => array('next_page_id', 'terms_page_id', 'card_verification_number_page_id', 'order_receipt_email_page_id'),
            'express_order_pages' => array('next_page_id', 'terms_page_id', 'card_verification_number_page_id', 'order_receipt_email_page_id'),
            'update_address_book_pages' => array('address_type_page_id')),
        'folder' => array(
            'custom_form_pages' => array('private_folder_id'),
            'form_fields' => array('upload_folder_id'),
            'form_field_options' => array('upload_folder_id'),
            'search_results_pages' => array('search_folder_id')),
        'field' => array(
            'form_list_view_pages' => $orders,
            'form_list_view_filters' => array('form_field_id'),
            'form_list_view_browse_fields' => array('form_field_id'),
            'form_view_directories_form_list_views_xref' => array('subject_form_field_id')),
    );

    return $columns[(string) $kind] ?? array();
}

/**
 * The columns of a copied row whose number has a copy of its own, with the
 * copy's number. A number copied by nobody is left out: the copy goes on
 * naming the original. Pure.
 *
 * @param array $row
 * @param array $columns
 * @param array $map original id => copy's id
 * @return array column => new id
 */
function pg_page_copy_moved_links(array $row, array $columns, array $map)
{
    $moved = array();

    foreach ($columns as $column) {
        $id = (int) ($row[$column] ?? 0);

        if (($id > 0) && isset($map[$id])) {
            $moved[$column] = (int) $map[$id];
        }
    }

    return $moved;
}

/**
 * A page tree with the links kept by page id (props._bindParams.*.page_id)
 * moved to the copies. Read as objects, so an empty object is written back as
 * one; a tree with no such link comes back byte for byte. Pure.
 *
 * @param string $json page.page_tree_json
 * @param array  $map  original page id => copy's id
 * @return string
 */
function pg_page_copy_tree_links($json, array $map)
{
    $tree = json_decode((string) $json);
    $moved = false;

    $walk = function ($node, $depth) use (&$walk, &$moved, $map) {
        if (!is_object($node) || ($depth > 80)) {
            return;
        }

        $params = $node->props->_bindParams ?? null;

        foreach (is_object($params) ? $params : array() as $spec) {
            $id = is_object($spec) ? ($spec->page_id ?? 0) : 0;

            if ((is_int($id) || (is_string($id) && ctype_digit($id))) && ((int) $id > 0) && isset($map[(int) $id])) {
                $spec->page_id = (int) $map[(int) $id];
                $moved = true;
            }
        }

        foreach (is_array($node->children ?? null) ? $node->children : array() as $child) {
            $walk($child, $depth + 1);
        }
    };

    $walk($tree, 0);
    $written = $moved ? json_encode($tree, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : false;

    return ($written === false) ? (string) $json : $written;
}

/**
 * The same links in a page's drawn body (data-pg-page-link). Pure.
 *
 * @param string $html page.page_tree_code
 * @param array  $map  original page id => copy's id
 * @return string
 */
function pg_page_copy_code_links($html, array $map)
{
    $moved = preg_replace_callback('/(\sdata-pg-page-link=")([0-9]+)(")/', function ($match) use ($map) {
        return $match[1] . ($map[(int) $match[2]] ?? $match[2]) . $match[3];
    }, (string) $html);

    return ($moved === null) ? (string) $html : $moved;
}

/**
 * Pages copied together lead to one another. duplicate_page() copies a
 * setting that names a page as it stands, which is right for one page alone;
 * in a copied folder or design the copied form went on to the original's
 * confirmation page and the copied list showed the original form's records.
 * Called once every page is copied. A page, folder or field that was not
 * copied stays named.
 *
 * @param array $page_map   original page id => copy's id
 * @param array $folder_map original folder id => copy's id
 */
function pg_page_copy_relink(array $page_map, array $folder_map = array())
{
    if (!$page_map) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

    // The copied forms' fields, which a list orders, filters and browses by.
    $field_map = array();
    $fields = array();
    $page_ids = array_map('intval', array_merge(array_keys($page_map), array_values($page_map)));

    foreach ((array) db_items("SELECT id, name, form_type, page_id FROM form_fields WHERE page_id IN (" . implode(',', $page_ids) . ") ORDER BY sort_order, id") as $field) {
        $fields[(int) $field['page_id']][] = $field;
    }

    foreach ($page_map as $from => $to) {
        $field_map += pg_layout_field_id_map($fields[(int) $from] ?? array(), $fields[(int) $to] ?? array());
    }

    $copies = implode(',', array_map('intval', $page_map));

    foreach (array('page' => $page_map, 'folder' => $folder_map, 'field' => $field_map) as $kind => $map) {
        foreach ($map ? pg_page_copy_link_columns($kind) : array() as $table => $columns) {
            $directory = ($table === 'form_view_directories_form_list_views_xref');
            $where = ($directory ? 'form_view_directory_page_id' : 'page_id') . " IN (" . $copies . ")";

            // A directory's list that was not copied still shows the
            // original form, so its subject stays that form's field.
            if ($directory && ($kind === 'field')) {
                $where .= " AND form_list_view_page_id IN (" . $copies . ")";
            }

            // Each column in one pass: an id that is both an original and a
            // copy (the copy of a copy) is not moved twice.
            foreach ($columns as $column) {
                $cases = '';
                $moved = array();

                foreach ((array) db_items("SELECT DISTINCT " . $column . " FROM " . $table . " WHERE " . $where) as $row) {
                    foreach (pg_page_copy_moved_links($row, array($column), $map) as $id) {
                        $cases .= " WHEN " . (int) $row[$column] . " THEN " . $id;
                        $moved[] = (int) $row[$column];
                    }
                }

                if ($moved) {
                    db("UPDATE " . $table . " SET " . $column . " = CASE " . $column . $cases . " ELSE " . $column . " END
                        WHERE " . $where . " AND " . $column . " IN (" . implode(',', $moved) . ")");
                }
            }
        }
    }

    // A record page now on a copied form came with the comments on the
    // original form's records, which it can no longer show.
    $record_pages = array_map('intval', array_column((array) db_items("SELECT page_id FROM form_item_view_pages WHERE page_id IN (" . $copies . ") AND custom_form_page_id IN (" . $copies . ")"), 'page_id'));

    if ($record_pages) {
        $record_pages = implode(',', $record_pages);
        db("DELETE FROM comments WHERE page_id IN (" . $record_pages . ") AND item_type = 'submitted_form'");
        db("DELETE FROM allow_new_comments_for_items WHERE page_id IN (" . $record_pages . ") AND item_type = 'submitted_form'");
        db("DELETE FROM submitted_form_info WHERE page_id IN (" . $record_pages . ")");
    }

    if (!pg_multi_page_design_ready()) {
        return;
    }

    foreach ((array) db_items("SELECT page_id, page_tree_json, page_tree_code FROM page WHERE page_id IN (" . $copies . ") AND page_tree_json != ''") as $page) {
        $tree = pg_page_copy_tree_links($page['page_tree_json'], $page_map);
        $code = pg_page_copy_code_links($page['page_tree_code'], $page_map);

        if (($tree !== (string) $page['page_tree_json']) || ($code !== (string) $page['page_tree_code'])) {
            db_q("UPDATE page SET page_tree_json = ?, page_tree_code = ? WHERE page_id = ?", array($tree, $code, (int) $page['page_id']));
        }
    }
}
