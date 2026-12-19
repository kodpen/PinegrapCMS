<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a design template installed at installation takes of the starter
 * site beside its pages and page styles: the menu items whose page is gone,
 * the common regions no page uses and the starter's folders left empty.
 * The pickers here are pure (rows in, ids out); the installer's second
 * request (includes/install_design_template.php) reads the rows and deletes.
 * Only the starter's own rows are ever picked: the rows the template wrote
 * are not in the starter's id lists. The lists of the columns naming a page
 * that pg_idt_remove_starter() clears are here too, so a test can hold them
 * against the schema.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The menu items to remove. $items: every menu item row (id, parent_id,
// link_page_id, link_url); $starter_ids: the items the starter site had;
// $pages_left: page id => page name of the pages still there.
//
// An item carries a link when it links to a kept page, has an address (one
// written "{path}<page name>..." only while that page is kept), is not the
// starter's, or has an item under it that carries one. A starter item that
// carries none goes when it links to a page that is gone (by id or by its
// "{path}" address), when it had
// sub-items (a heading, or a mega menu column marked "#mega-menu", "#title",
// "#hide"), or when the item above it goes (a column's label). So a kept
// item never loses its parent, and a starter heading standing alone with no
// sub-items stays.
function pg_idt_menu_items_to_remove(array $items, array $starter_ids, array $pages_left)
{
    $starter = array_fill_keys(array_map('intval', $starter_ids), true);
    $names = array();
    foreach ($pages_left as $name) $names[strtolower((string)$name)] = true;
    $rows = array();
    $children = array();
    foreach ($items as $item) {
        $id = (int)$item['id'];
        $rows[$id] = $item;
        $children[(int)$item['parent_id']][] = $id;
    }

    $carries = array();
    $dead_link = array();
    $carry = function ($id, $depth) use (&$carry, &$carries, &$dead_link, $rows, $children, $starter, $pages_left, $names) {
        if (isset($carries[$id])) return $carries[$id];
        $item = $rows[$id];
        $page = (int)$item['link_page_id'];
        $url  = trim((string)$item['link_url']);
        if (!isset($starter[$id])) {
            $own = true;
        } elseif ($page > 0) {
            $own = isset($pages_left[$page]);
            if (!$own) $dead_link[$id] = true;
        } elseif ($url === '' || $url[0] === '#') {
            $own = false;
        } elseif (stripos($url, '{path}') === 0) {
            $name = strtolower((string)preg_replace('/[\/?#].*$/s', '', substr($url, 6)));
            $own = ($name === '') || isset($names[$name]);
            if (!$own) $dead_link[$id] = true;
        } else {
            $own = true;
        }
        $result = $own;
        foreach ((isset($children[$id]) ? $children[$id] : array()) as $kid) {
            if ($depth >= 50 || $carry($kid, $depth + 1)) $result = true;
        }
        return $carries[$id] = $result;
    };

    $gone = array();
    $decide = function ($id, $parent_goes, $depth) use (&$decide, &$gone, &$dead_link, $carry, $children, $starter) {
        $kids = isset($children[$id]) ? $children[$id] : array();
        $goes = isset($starter[$id]) && !$carry($id, 0)
            && (isset($dead_link[$id]) || $kids || $parent_goes);
        if ($goes) $gone[$id] = $id;
        if ($depth < 50) {
            foreach ($kids as $kid) $decide($kid, $goes, $depth + 1);
        }
    };
    foreach ($rows as $id => $item) {
        // Start from the tops; an item whose parent is not a menu item is one.
        if (!isset($rows[(int)$item['parent_id']])) $decide($id, false, 0);
    }

    $gone = array_values($gone);
    sort($gone);
    return $gone;
}
// Whether $text names the common region $name: its <cregion> tag (a page
// style's code, a page region, a designer region) or a region node of a
// designer tree (JSON "regionName").
function pg_idt_text_names_region($text, $name)
{
    $text = (string)$text;
    $name = (string)$name;
    if ($name === '' || $text === '') return false;
    if (stripos($text, '<cregion>' . $name . '</cregion>') !== false) return true;
    if (strpos($text, '"regionName"') === false) return false;
    foreach (array(json_encode($name), json_encode($name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) as $quoted) {
        if (is_string($quoted) && preg_match('/"regionName"\s*:\s*' . preg_quote($quoted, '/') . '/', $text)) return true;
    }
    return false;
}

// The common regions to remove. $regions: region id => array(name, content)
// for every region; $starter_ids: the regions the starter site had; $texts:
// what the site still draws from (the page styles' code and trees, the kept
// pages' regions and trees, the shared components' trees); $converted_ids:
// the regions a shared component draws (kept while the component exists).
//
// A region is used when a text names it, or when a used region's content
// names it (a designer region printing another). A starter region nothing
// uses goes; every other region stays.
function pg_idt_regions_to_remove(array $regions, array $starter_ids, array $texts, array $converted_ids)
{
    $used = array();
    foreach (array_map('intval', $converted_ids) as $id) $used[$id] = true;
    $todo = array();
    foreach ($regions as $id => $region) {
        $id = (int)$id;
        if (isset($used[$id])) {
            $todo[] = $id;
            continue;
        }
        foreach ($texts as $text) {
            if (pg_idt_text_names_region($text, $region['name'])) {
                $used[$id] = true;
                $todo[] = $id;
                break;
            }
        }
    }
    // A used region's content uses the regions it names, through any depth.
    while ($todo) {
        $id = array_pop($todo);
        $content = isset($regions[$id]['content']) ? (string)$regions[$id]['content'] : '';
        if ($content === '') continue;
        foreach ($regions as $other => $region) {
            $other = (int)$other;
            if (!isset($used[$other]) && pg_idt_text_names_region($content, $region['name'])) {
                $used[$other] = true;
                $todo[] = $other;
            }
        }
    }

    $gone = array();
    foreach (array_map('intval', $starter_ids) as $id) {
        if (isset($regions[$id]) && !isset($used[$id])) $gone[$id] = $id;
    }
    $gone = array_values($gone);
    sort($gone);
    return $gone;
}

// The folders to remove. $folders: folder id => parent id for every folder;
// $starter_ids: the folders the starter site had; $held: folder ids
// something still names (a page, a file, a product's private folder, an
// upload folder, the site's Recycle Bin or Drafts folder...).
//
// A starter folder goes when nothing names it and every folder under it
// goes. The root folder (no parent) and every folder the starter did not
// have stay, and so does every folder above one that stays.
function pg_idt_folders_to_remove(array $folders, array $starter_ids, array $held)
{
    $starter = array_fill_keys(array_map('intval', $starter_ids), true);
    $keep    = array_fill_keys(array_map('intval', $held), true);
    $children = array();
    foreach ($folders as $id => $parent) {
        $children[(int)$parent][] = (int)$id;
    }

    $gone = array();
    $decide = function ($id, $depth) use (&$decide, &$gone, $folders, $children, $starter, $keep) {
        $child_stays = false;
        $kids = isset($children[$id]) ? $children[$id] : array();
        if ($depth < 100) {
            foreach ($kids as $kid) {
                if ($kid !== $id && !$decide($kid, $depth + 1)) $child_stays = true;
            }
        } elseif ($kids) {
            $child_stays = true;
        }
        $goes = !$child_stays && isset($starter[$id]) && !isset($keep[$id]) && ((int)$folders[$id] > 0);
        if ($goes) $gone[$id] = $id;
        return $goes;
    };
    foreach ($folders as $id => $parent) {
        if (!isset($folders[(int)$parent])) $decide((int)$id, 0);
    }

    $gone = array_values($gone);
    sort($gone);
    return $gone;
}

// The rows that hang on a page, as (table, column naming the page) pairs:
// pg_idt_remove_starter() deletes every one whose page is gone. A table the
// site's database lacks is skipped there.
function pg_idt_page_row_columns()
{
    $pairs = array();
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
        'page_drafts'                                => 'page_id',
        'page_translations'                          => 'page_id',
        'page_item_translations'                     => 'page_id',
    );
    foreach ($by_page as $table => $column) $pairs[] = array($table, $column);
    $pairs[] = array('form_view_directories_form_list_views_xref', 'form_view_directory_page_id');
    $pairs[] = array('form_view_directories_form_list_views_xref', 'form_list_view_page_id');
    return $pairs;
}

// The rows going with their page that hold an upload by id, table => file
// column: pg_idt_remove_starter() reads their file ids before the rows go
// and deletes the uploads nothing else names (record_files.php). A short
// link only opens a file, so its file is not its own. form_data hangs on
// forms, not on a page, and is read through it.
function pg_idt_page_upload_columns()
{
    return array(
        'form_signatures' => 'file_id',
        'comments'        => 'file_id',
    );
}

// The settings that choose a page, table => columns: pg_idt_remove_starter()
// sets the ones naming a removed page to 0 ("none chosen" for every one).
function pg_idt_page_setting_columns()
{
    return array(
        'config'                  => array('ecommerce_retrieve_order_next_page_id', 'membership_expiration_warning_email_page_id', 'ecommerce_reward_program_email_page_id', 'ecommerce_kvkk_page_id'),
        'products'                => array('send_to_page', 'email_page', 'recurring_profile_disabled_email_page_id', 'submit_form_custom_form_page_id', 'add_comment_page_id', 'gift_card_email_page_id'),
        'offers'                  => array('upsell_action_page_id'),
        'email_campaign_profiles' => array('page_id'),
        'calendar_events'         => array('next_page_id'),
    );
}
