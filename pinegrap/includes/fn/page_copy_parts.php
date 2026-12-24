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
