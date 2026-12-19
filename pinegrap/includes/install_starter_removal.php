<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Taking a starter site's content away: its pages and page styles with what
 * belonged only to them (pg_idt_remove_starter()), then the menu items,
 * common regions and folders left with nothing
 * (pg_idt_remove_starter_leftovers()). The design template's second request
 * (includes/install_design_template.php) runs them after writing the
 * template, and tools/build_install_baseline.php runs them on a fresh
 * english_default installation to build the install baseline.
 *
 * Needs init.php: the functions query the site's database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INSTALL_DESIGN_TEMPLATE')) {
    exit;
}

// The tables and columns this database has, for the clean-up below: a
// starter site from an older package may lack a table a newer one has, and
// a failed query ends the request (db() -> output_error()).
function pg_idt_columns()
{
    static $columns = null;
    if ($columns !== null) return $columns;
    $columns = array();
    foreach ((array)db_items(
        "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()") as $row) {
        $columns[strtolower($row['t'])][strtolower($row['c'])] = true;
    }
    return $columns;
}

function pg_idt_has($table, $column)
{
    $columns = pg_idt_columns();
    return isset($columns[strtolower($table)][strtolower($column)]);
}

// What belonged only to the starter site's pages and page styles, and the
// pages and styles themselves. Settings elsewhere that named one of those
// pages are cleared (0 is "none chosen" for every one of them); the folders
// and the administrator's start page are pointed at the new design. Menus,
// products, contacts, calendars and files stay; the dead menu items, unused
// common regions and empty folders go after (pg_idt_remove_starter_leftovers()).
function pg_idt_remove_starter($page_ids, $style_ids, $style_id, $start_page_id)
{
    $removed = array('pages' => 0, 'styles' => 0);
    $pages  = implode(',', array_map('intval', $page_ids));
    $styles = implode(',', array_map('intval', $style_ids));

    if ($pages !== '') {
        // The layouts the starter site's pages had of their own (one file
        // per page, named by its id).
        if (defined('LAYOUT_DIRECTORY_PATH')) {
            foreach ($page_ids as $pid) {
                $file = LAYOUT_DIRECTORY_PATH . '/' . (int)$pid . '.php';
                if (is_file($file)) @unlink($file);
            }
        }

        db("DELETE FROM page WHERE page_id IN ($pages)");
        $removed['pages'] = (int)mysqli_affected_rows(db::$con);

        // The pages' "content change waiting" bell rows and their read marks.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
        pg_notification_delete_for_record('page', $page_ids);

        // What hangs on a page goes with it: every row below whose page is
        // not there any more, which also takes the rows the starter data
        // carries for pages it never had. 0 is no page (a product form's
        // fields), so those stay.
        $gone = "> 0 AND %s NOT IN (SELECT page_id FROM page)";

        // The submissions of the old forms, before the rows they hang on.
        if (pg_idt_has('form_data', 'form_id') && pg_idt_has('forms', 'page_id')) {
            db("DELETE form_data FROM form_data INNER JOIN forms ON form_data.form_id = forms.id WHERE forms.page_id " . sprintf($gone, 'forms.page_id'));
        }
        $by_page = array(
            'forms'                                      => 'page_id',
            'pregion'                                    => 'pregion_page',
            'affiliate_sign_up_form_pages'               => 'page_id',
            'billing_information_pages'                  => 'page_id',
            'calendar_event_view_pages'                  => 'page_id',
            'calendar_view_pages'                        => 'page_id',
            'catalog_detail_pages'                       => 'page_id',
            'catalog_pages'                              => 'page_id',
            'custom_form_confirmation_pages'             => 'page_id',
            'custom_form_pages'                          => 'page_id',
            'email_a_friend_pages'                       => 'page_id',
            'express_order_pages'                        => 'page_id',
            'folder_view_pages'                          => 'page_id',
            'form_item_view_pages'                       => 'page_id',
            'form_list_view_pages'                       => 'page_id',
            'form_view_directory_pages'                  => 'page_id',
            'order_form_pages'                           => 'page_id',
            'order_preview_pages'                        => 'page_id',
            'order_receipt_pages'                        => 'page_id',
            'photo_gallery_pages'                        => 'page_id',
            'search_results_pages'                       => 'page_id',
            'shipping_address_and_arrival_pages'         => 'page_id',
            'shipping_method_pages'                      => 'page_id',
            'shopping_cart_pages'                        => 'page_id',
            'update_address_book_pages'                  => 'page_id',
            'calendar_event_views_calendars_xref'        => 'page_id',
            'calendar_views_calendars_xref'              => 'page_id',
            'form_list_view_browse_fields'               => 'page_id',
            'form_list_view_filters'                     => 'page_id',
            'form_field_options'                         => 'page_id',
            'form_fields'                                => 'page_id',
            'form_signatures'                            => 'page_id',
            'submitted_form_info'                        => 'page_id',
            'submitted_form_views'                       => 'page_id',
            'submitted_form_view_stats'                  => 'page_id',
            'comments'                                   => 'page_id',
            'allow_new_comments_for_items'               => 'page_id',
            'watchers'                                   => 'page_id',
            'tag_cloud_keywords_xref'                    => 'search_results_page_id',
            'search_items'                               => 'page_id',
            'target_options'                             => 'page_id',
            'short_links'                                => 'page_id',
            'preview_styles'                             => 'page_id',
        );
        foreach ($by_page as $table => $column) {
            if (pg_idt_has($table, $column)) db("DELETE FROM `$table` WHERE `$column` " . sprintf($gone, "`$column`"));
        }
        // The bell rows of the submissions and comments deleted above, with their read marks.
        foreach (array('form_id', 'comment_id') as $kind) pg_notification_delete_record_gone($kind);
        foreach (array('form_view_directory_page_id', 'form_list_view_page_id') as $column) {
            if (pg_idt_has('form_view_directories_form_list_views_xref', $column)) {
                db("DELETE FROM form_view_directories_form_list_views_xref WHERE `$column` " . sprintf($gone, "`$column`"));
            }
        }
        if (pg_idt_has('seo_issue', 'entity_id')) db("DELETE FROM seo_issue WHERE entity_type = 'page' AND entity_id " . sprintf($gone, 'entity_id'));
        if (pg_idt_has('seo_link', 'from_id')) db("DELETE FROM seo_link WHERE from_type = 'page' AND from_id " . sprintf($gone, 'from_id'));
        if (pg_idt_has('recycle_bin', 'item_id')) db("DELETE FROM recycle_bin WHERE item_type = 'page' AND item_id " . sprintf($gone, 'item_id'));

        $page_settings = array(
            'config'                  => array('ecommerce_retrieve_order_next_page_id', 'membership_expiration_warning_email_page_id', 'ecommerce_reward_program_email_page_id'),
            'products'                => array('send_to_page', 'email_page', 'recurring_profile_disabled_email_page_id', 'submit_form_custom_form_page_id', 'add_comment_page_id', 'gift_card_email_page_id'),
            'offers'                  => array('upsell_action_page_id'),
            'email_campaign_profiles' => array('page_id'),
            'calendar_events'         => array('next_page_id'),
        );
        foreach ($page_settings as $table => $list) {
            foreach ($list as $column) {
                if (pg_idt_has($table, $column)) db("UPDATE `$table` SET `$column` = 0 WHERE `$column` IN ($pages)");
            }
        }
        if (pg_idt_has('user', 'user_home')) {
            db("UPDATE user SET user_home = '" . (int)$start_page_id . "' WHERE user_home IN ($pages)");
        }
    }

    if ($styles !== '') {
        foreach (array('system_style_cells', 'preview_styles') as $table) {
            if (pg_idt_has($table, 'style_id')) db("DELETE FROM `$table` WHERE style_id IN ($styles)");
        }
        // The root folder is what the site's pages fall back to, so it takes
        // the new design; any other folder falls back to its parent again.
        db("UPDATE folder SET folder_style = '" . (int)$style_id . "' WHERE folder_parent = '0' AND folder_style IN ($styles)");
        db("UPDATE folder SET folder_style = 0 WHERE folder_style IN ($styles)");
        if (pg_idt_has('folder', 'mobile_style_id')) db("UPDATE folder SET mobile_style_id = 0 WHERE mobile_style_id IN ($styles)");
        db("DELETE FROM style WHERE style_id IN ($styles)");
        $removed['styles'] = (int)mysqli_affected_rows(db::$con);
        // Their prototype share links end with them: a later design may get
        // one of their ids.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/prototype_links.php');
        pg_proto_links_revoke_design($style_ids, 0);
        pg_proto_comments_delete_design($style_ids);
    }

    return $removed;
}

// The starter site's menu items, common regions and folders, read before the
// template writes its own: only these are ever taken afterwards.
function pg_idt_starter_rows()
{
    $rows = array('menu_items' => array(), 'regions' => array(), 'folders' => array());
    if (pg_idt_has('menu_items', 'id')) $rows['menu_items'] = array_map('intval', (array)db_values("SELECT id FROM menu_items"));
    if (pg_idt_has('cregion', 'cregion_id')) $rows['regions'] = array_map('intval', (array)db_values("SELECT cregion_id FROM cregion"));
    $rows['folders'] = array_map('intval', (array)db_values("SELECT folder_id FROM folder"));
    return $rows;
}

// The folders something still names: every whole-number column called
// "folder", "..._folder" or "...folder_id" outside the folder tables
// (a page's, a file's, a product's private folder, a form's upload folder,
// the site's Recycle Bin and Drafts folders in config...).
function pg_idt_held_folders()
{
    $held = array();
    $cols = db_items(
        "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND DATA_TYPE IN ('int', 'smallint', 'mediumint', 'bigint')
           AND TABLE_NAME NOT IN ('folder', 'aclfolder')
           AND (COLUMN_NAME = 'folder' OR COLUMN_NAME LIKE '%\\_folder' OR COLUMN_NAME LIKE '%folder\\_id')");
    foreach ((array)$cols as $col) {
        $t = str_replace('`', '', (string)$col['t']);
        $c = str_replace('`', '', (string)$col['c']);
        foreach ((array)db_values("SELECT DISTINCT `$c` FROM `$t` WHERE `$c` > 0") as $id) {
            $held[(int)$id] = (int)$id;
        }
    }
    return array_values($held);
}

// What the starter site leaves once its pages are gone: the menu items whose
// page is gone, the common regions nothing uses and its folders left empty
// (includes/fn/install_starter_leftovers.php picks them). Menus, sample
// products, contacts, calendars and files stay, and every row the template
// wrote.
function pg_idt_remove_starter_leftovers(array $starter)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_starter_leftovers.php');
    $removed = array('menu_items' => 0, 'regions' => 0, 'folders' => 0);
    $pages_left = array();
    foreach ((array)db_items("SELECT page_id, page_name FROM page") as $row) {
        $pages_left[(int)$row['page_id']] = (string)$row['page_name'];
    }

    if ($starter['menu_items'] && pg_idt_has('menu_items', 'link_page_id')) {
        $ids = pg_idt_menu_items_to_remove(
            (array)db_items("SELECT id, parent_id, link_page_id, link_url FROM menu_items"),
            $starter['menu_items'], $pages_left);
        if ($ids) {
            db("DELETE FROM menu_items WHERE id IN (" . implode(',', $ids) . ")");
            $removed['menu_items'] = (int)mysqli_affected_rows(db::$con);
        }
    }

    if ($starter['regions'] && pg_idt_has('cregion', 'cregion_content')) {
        $regions = array();
        foreach ((array)db_items("SELECT cregion_id, cregion_name, cregion_content FROM cregion") as $row) {
            $regions[(int)$row['cregion_id']] = array('name' => (string)$row['cregion_name'], 'content' => (string)$row['cregion_content']);
        }
        // What the site still draws from.
        $texts = array();
        $sources = array(
            array('style', 'style_code'), array('style', 'style_tree_json'),
            array('page', 'page_tree_json'), array('pregion', 'pregion_content'),
            array('shared_components', 'tree_json'),
        );
        foreach ($sources as $src) {
            if (!pg_idt_has($src[0], $src[1])) continue;
            foreach ((array)db_values("SELECT `{$src[1]}` FROM `{$src[0]}` WHERE `{$src[1]}` IS NOT NULL AND `{$src[1]}` != ''") as $text) {
                $texts[] = (string)$text;
            }
        }
        // A region made a shared component stays while the component exists.
        $converted = array();
        if (pg_idt_has('shared_components', 'category')) {
            $converted = pg_common_region_ids_from_categories(
                (array)db_values("SELECT category FROM shared_components WHERE category LIKE 'common\\_region:%'"));
        }
        $ids = pg_idt_regions_to_remove($regions, $starter['regions'], $texts, $converted);
        if ($ids) {
            $in = implode(',', $ids);
            db("DELETE FROM cregion WHERE cregion_id IN ($in)");
            $removed['regions'] = (int)mysqli_affected_rows(db::$con);
            if (pg_idt_has('users_common_regions_xref', 'common_region_id')) db("DELETE FROM users_common_regions_xref WHERE common_region_id IN ($in)");
        }
    }

    if ($starter['folders']) {
        $folders = array();
        foreach ((array)db_items("SELECT folder_id, folder_parent FROM folder") as $row) {
            $folders[(int)$row['folder_id']] = (int)$row['folder_parent'];
        }
        $ids = pg_idt_folders_to_remove($folders, $starter['folders'], pg_idt_held_folders());
        if ($ids) {
            $in = implode(',', $ids);
            db("DELETE FROM folder WHERE folder_id IN ($in)");
            $removed['folders'] = (int)mysqli_affected_rows(db::$con);
            if (pg_idt_has('aclfolder', 'aclfolder_folder')) db("DELETE FROM aclfolder WHERE aclfolder_folder IN ($in)");
            if (pg_idt_has('recycle_bin', 'item_id')) db("DELETE FROM recycle_bin WHERE item_type = 'folder' AND item_id IN ($in)");
        }
    }

    return $removed;
}
