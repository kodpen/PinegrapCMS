<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file manager's "Where used" sub-action: the places content lives that
 * name a file, the settings that hold it, the Workspace messages and tasks
 * that carry it, and the submitted forms, comments and contacts bound to it
 * by id. The handler answers through respond(), which ends the
 * request.
 * Called by pg_explorer_handle() and loaded by view_folder_and_files_f.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

// The name a file or page is searched by. A row in the Recycle Bin is
// parked under "pgbin_<id>_<name>" (pg_recycle_park_name()), while the
// content that names it still carries its own name, the one a restore gives
// back; searching the parked name found nothing and answered "not used"
// right beside Delete permanently.
function pg_explorer_usage_search_name($name, $id)
{
    $original = function_exists('pg_recycle_parked_original') ? pg_recycle_parked_original((string) $name, (int) $id) : '';

    return ($original !== '') ? $original : (string) $name;
}

// The texts searched for the file's name, by their table: every column that
// can hold a link to a file and is shown from there. A copy (revisions, the
// Recycle Bin, stored order documents) is not one: the file is not shown
// from it. The settings are matched whole where one holds a bare file name
// (pg_explorer_file_usage_setting_hits()) and are not in this list then.
function pg_explorer_file_usage_text_columns()
{
    return array(
        'pregion' => array('pregion_content'),
        'cregion' => array('cregion_content'),
        'dregion' => array('dregion_code'),
        'login_regions' => array('not_logged_in_header', 'not_logged_in_footer', 'logged_in_header', 'logged_in_footer'),
        'page' => array('page_tree_code', 'page_tree_json', 'page_meta_tags', 'custom_jsonld', 'system_region_header', 'system_region_footer', 'page_custom_css', 'page_custom_js', 'comments_message', 'comments_disallow_new_comment_message'),
        'style' => array('style_code', 'style_head', 'style_tree_json', 'style_custom_css', 'style_custom_js', 'style_meta_tags'),
        'shared_components' => array('tree_json'),
        'system_theme_css_rules' => array('value'),
        'custom_form_pages' => array('submitter_email_body', 'administrator_email_body', 'confirmation_message', 'return_message'),
        'express_order_pages' => array('order_receipt_email_header', 'order_receipt_email_footer'),
        'order_preview_pages' => array('order_receipt_email_header', 'order_receipt_email_footer'),
        'form_list_view_pages' => array('layout', 'search_advanced_layout', 'header', 'footer'),
        'form_item_view_pages' => array('layout'),
        'form_fields' => array('information'),
        'menu_items' => array('link_url'),
        'auto_dialogs' => array('url'),
        'products' => array('image_name', 'full_description', 'details', 'short_description', 'order_receipt_message', 'out_of_stock_message', 'add_comment_message', 'gift_card_email_body', 'code'),
        'offers' => array('description', 'upsell_message'),
        'product_groups' => array('image_name', 'full_description', 'details', 'short_description', 'code'),
        'calendar_events' => array('full_description', 'notes', 'no_remaining_spots_message'),
        'email_campaigns' => array('body'),
        'email_campaign_profiles' => array('body'),
        'ads' => array('content', 'caption'),
        'config' => array_keys(pg_explorer_usage_setting_labels()),
        'config_text' => array('value'));
}

// The site settings that hold a text or an address, by their label on
// screen: columns of config.
function pg_explorer_usage_setting_labels()
{
    return array(
        'custom_css' => lang('Panel CSS'),
        'opt_in_label' => lang('Opt-In Label'),
        'ecommerce_product_restriction_message' => lang('Product restriction message'),
        'ecommerce_no_shipping_methods_message' => lang('No shipping methods message'),
        'ecommerce_preinfo_template' => lang('Pre-Information Form'),
        'ecommerce_contract_template' => lang('Distance Sales Contract'),
        'cookie_consent_policy_url' => lang('Cookie Policy Address'),
        'custom_jsonld' => lang('Site-Wide JSON-LD'),
        'additional_sitemap_content' => lang('Additional sitemap.xml Content'),
        'additional_robots_content' => lang('Additional robots.txt Content'),
        'additional_llms_content' => lang('Additional llms.txt Content'));
}

// The same for the settings kept as rows of config_text, by their name; the
// other rows hold keys, switches and state, no text a visitor reads.
function pg_explorer_usage_setting_text_labels()
{
    return array(
        'ecommerce_kvkk_consent_text' => lang('Explicit Consent Sentence'),
        'booking_texts' => lang('Bookings'));
}

// The tables that hold a page type's own settings, one row a page.
function pg_explorer_file_usage_page_setting_tables()
{
    return array('custom_form_pages', 'express_order_pages', 'order_preview_pages', 'form_list_view_pages', 'form_item_view_pages');
}

// The WHERE of a search: any of the columns holds any form of the name.
function pg_explorer_file_usage_like_where($columns, $likes)
{
    $where = array();

    foreach ($columns as $column) {
        foreach ($likes as $like) {
            $where[] = $column . " LIKE '" . e($like) . "'";
        }
    }

    return implode(' OR ', $where);
}

// The WHERE of a record's rich text (an article's body), with a ? for each
// form of the name: its pictures and links carry the name, not the id.
function pg_explorer_file_usage_record_text_where($likes)
{
    return "(form_data.type = 'html' AND (" . implode(' OR ', array_fill(0, count($likes), 'form_data.data LIKE ?')) . '))';
}

// The ways content writes a file's name: as stored, and URL-encoded. An
// editor writes a name kept from before today's naming rules ("my
// photo.jpg", a plus, a comma, parentheses) as "my%20photo.jpg" or fully
// encoded, which a LIKE on the stored name never finds.
function pg_explorer_file_usage_name_forms($name)
{
    $name = (string) $name;
    $forms = array();

    foreach (array($name, str_replace(' ', '%20', $name), rawurlencode($name)) as $form) {
        if (($form !== '') && !in_array($form, $forms, true)) {
            $forms[] = $form;
        }
    }

    return $forms;
}

// Edit Calendar Event admits a Manager and above; a role-3 user needs the
// calendars right, a calendar of the event (validate_calendar_event_access())
// and, for a published event, the right to publish events.
function pg_explorer_usage_event_open($role, $calendars, $event_access, $publish_right, $published)
{
    if ((int) $role < 3) {
        return true;
    }

    return $calendars && $event_access && ($publish_right || !$published);
}

// Edit E-mail Campaign admits a Manager and above, and a role-3 user with
// the e-mail right only on a campaign they created.
function pg_explorer_usage_campaign_open($role, $manage_emails, $creator_id, $user_id)
{
    if ((int) $role < 3) {
        return true;
    }

    return $manage_emails && ((int) $user_id > 0) && ((int) $creator_id === (int) $user_id);
}

// The settings that hold the file's name outright, one item each, in the
// order of the columns asked. Matched whole rather than by LIKE: these hold
// one file name, not a document that mentions one.
function pg_explorer_file_usage_setting_hits($config, $columns, $labels, $name)
{
    $hits = array();

    foreach ($columns as $column) {
        if (((string) $config[$column]) === $name) {
            $hits[] = array('name' => $labels[$column], 'note' => '', 'url' => '');
        }
    }

    return $hits;
}

// The devices the file is the site's live theme for, one item each, linked to
// the All Themes screen where another theme is activated when the viewer may
// open it. None for a file that is not live. $file is a files row with its
// two activated columns.
function pg_explorer_file_usage_live_theme_items($file, $can_open)
{
    $labels = array(
        'activated_desktop_theme' => lang('Activated for Desktop'),
        'activated_mobile_theme' => lang('Activated for Mobile'));
    $items = array();

    foreach ($labels as $column => $label) {
        if ((int) $file[$column] == 1) {
            $items[] = array('name' => $label, 'note' => '', 'url' => $can_open ? 'view_themes.php' : '');
        }
    }

    return $items;
}

// The same as one text, for the row the detail panel always shows; '' for a
// file that is not live.
function pg_explorer_live_theme_label($file)
{
    return implode(', ', array_column(pg_explorer_file_usage_live_theme_items($file, false), 'name'));
}

// Whether the edit screen a hit would link to admits the viewer, so the
// list keeps every name but links only where the screen will open; a hit
// without a link is drawn as plain text. 'page' takes whether the page's
// folder is editable (edit_page.php, check_edit_access()), 'commerce'
// whether the viewer holds the commerce right (validate_ecommerce_access()),
// 'ad' whether a role-3 viewer edits the ad's region (edit_ad.php), 'menu'
// the same for a menu (edit_menu_item.php); 'designer', 'manager' and
// 'administrator' are the screens' validate_area_access().
function pg_explorer_file_usage_screen_open($screen, $role, $allowed)
{
    $role = (int) $role;

    switch ($screen) {
        case 'page':
            return (bool) $allowed;
        case 'designer':
            return $role <= 1;
        case 'administrator':
            return $role === 0;
        case 'manager':
            return $role <= 2;
        case 'commerce':
        case 'ad':
        case 'menu':
            return ($role < 3) || (bool) $allowed;
    }

    return false;
}

// Products and product groups keep every photo but the cover by file name
// in their gallery tables (Edit Product, Edit Product Group). Each source
// names the table, its column of the file's name, the one holding the owner's
// id, the owner's table and the screen that edits it. The swatch of an
// attribute's option and a product's picture of an option are kept so too.
function pg_explorer_file_usage_gallery_sources()
{
    return array(
        array(
            'xref' => 'products_images_xref',
            'column' => 'file_name',
            'owner_column' => 'product',
            'owner_table' => 'products',
            'url' => 'edit_product.php?id=',
            'label' => lang('Product Gallery Photos')),
        array(
            'xref' => 'product_groups_images_xref',
            'column' => 'file_name',
            'owner_column' => 'product_group',
            'owner_table' => 'product_groups',
            'url' => 'edit_product_group.php?id=',
            'label' => lang('Product Group Gallery Photos')),
        array(
            'xref' => 'product_attribute_options',
            'column' => 'image_name',
            'owner_column' => 'product_attribute_id',
            'owner_table' => 'product_attributes',
            'url' => 'edit_product_attribute.php?id=',
            'label' => lang('Product Attribute Option Pictures')),
        array(
            'xref' => 'products_attributes_xref',
            'column' => 'image_name',
            'owner_column' => 'product_id',
            'owner_table' => 'products',
            'url' => 'edit_product.php?id=',
            'label' => lang('Product Pictures by Attribute')));
}

// A column that holds one file name is matched whole: a LIKE would also
// list photo.jpg.bak for photo.jpg. The caller passes the name escaped
// (e()).
function pg_explorer_file_usage_exact_where($table, $column, $escaped_name)
{
    return $table . '.' . $column . " = '" . $escaped_name . "'";
}

// One gallery hit: the owner's name, linked only when its screen admits
// the viewer.
function pg_explorer_file_usage_gallery_item($row, $source, $can_open)
{
    return array(
        'name' => (string) $row['name'],
        'note' => '',
        'url' => $can_open ? ($source['url'] . (int) $row['id']) : '');
}

// One group of records bound to the file by id. Rows the viewer may not
// open ($can_open) are dropped before anything is counted, so a person
// without the right sees neither the rows nor a number that gives them
// away; the cap applies to what is left. 'group' is null when nothing is
// left.
function pg_explorer_file_usage_bound_group($label, $rows, $item, $can_open, $cap)
{
    $items = array();
    $truncated = false;

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (!$can_open($row)) {
            continue;
        }

        if (count($items) >= $cap) {
            $truncated = true;
            break;
        }

        $items[] = $item($row);
    }

    return array(
        'group' => $items ? array('label' => $label, 'items' => $items) : null,
        'truncated' => $truncated);
}

// Edit Submitted Form admits a Manager and above, or a user with the forms
// right who edits the folder of the form's page (edit_submitted_form.php).
function pg_explorer_file_usage_form_open($role, $manage_forms, $folder_editable)
{
    return ((int) $role <= 2) || ($manage_forms && $folder_editable);
}

// A submitted form: its form's name, its reference code as the note.
function pg_explorer_file_usage_form_item($row)
{
    $name = (string) $row['form_name'];

    return array(
        'name' => ($name !== '') ? $name : ('#' . (int) $row['id']),
        'note' => (string) $row['reference_code'],
        'url' => 'edit_submitted_form.php?id=' . (int) $row['id']);
}

// A comment: who wrote it, and the page it sits on.
function pg_explorer_file_usage_comment_item($row)
{
    $name = trim((string) $row['name']);

    return array(
        'name' => ($name !== '') ? $name : ('#' . (int) $row['id']),
        'note' => pg_comment_page_label($row['page_name'], $row['page_id']),
        'url' => 'edit_comment.php?id=' . (int) $row['id']);
}

// A contact: its name on the panel (pg_contact_heading_name()), the e-mail
// address as the note unless it is the name already.
function pg_explorer_file_usage_contact_item($row)
{
    $email = trim((string) $row['email_address']);
    $name = pg_contact_heading_name($row);

    return array(
        'name' => ($name !== '') ? $name : ('#' . (int) $row['id']),
        'note' => ($email !== $name) ? $email : '',
        'url' => 'edit_contact.php?id=' . (int) $row['id']);
}

// A version of an order line's proof: the order, the line's name and the
// version as the note, linked to the line's block on View Order.
function pg_explorer_file_usage_proof_item($row)
{
    $title = pg_product_title_text($row['short_description']);
    $number = (string) $row['order_number'];

    return array(
        'name' => '#' . ((($number !== '') && ($number !== '0')) ? $number : (int) $row['order_id']),
        'note' => trim((($title !== '') ? $title : (string) $row['product_name']) . ' · ' . lang(array('string' => 'Version {var:1}', 'vars' => array((int) $row['version'])))),
        'url' => 'view_order.php?id=' . (int) $row['order_id'] . '#order_proof_' . (int) $row['order_item_id']);
}

// The tables of the shared list that hold one record a row, each with where
// its rows are read from, what names them, their label and how a found row is
// shown: its name for everyone who may ask, a link only where its own screen
// admits the viewer. A file's search and a page's both walk this list, so a
// table added to it and to pg_explorer_file_usage_text_columns() is found by
// both. The settings of a page's type and the site settings are read apart.
function pg_explorer_usage_text_sources($user, $usage_open, $usage_page_folder_editable)
{
    $sources = array();
    $usage_role = (int) $user['role'];
    $usage_commerce = defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE;

    // Page regions, named by the page they belong to: a region id means
    // nothing to anybody, and the page is where it is edited from.
    $sources['pregion'] = array(
        'from' => 'pregion LEFT JOIN page ON pregion.pregion_page = page.page_id',
        'select' => 'pregion.pregion_id, pregion.pregion_name, page.page_id, page.page_name, page.page_folder',
        'label' => lang('Page Regions'),
        'item' => function ($row) use ($usage_open, $usage_page_folder_editable) {
            return array(
                'name' => ($row['page_name'] !== null) ? (string) $row['page_name'] : (string) $row['pregion_name'],
                'note' => (string) $row['pregion_name'],
                'url' => (($row['page_id'] > 0) && $usage_open('page', $usage_page_folder_editable($row['page_folder']))) ? ('edit_page.php?id=' . (int) $row['page_id']) : '');
        });

    $sources['cregion'] = array(
        'from' => 'cregion',
        'select' => 'cregion_id, cregion_name, cregion_designer_type',
        'label' => lang('Common Regions'),
        'item' => function ($row) use ($usage_open) {
            return array(
                'name' => (string) $row['cregion_name'],
                'note' => '',
                'url' => $usage_open('designer', false) ? ((($row['cregion_designer_type'] == 'yes') ? 'edit_designer_region.php?id=' : 'edit_common_region.php?id=') . (int) $row['cregion_id']) : '');
        });

    $sources['dregion'] = array(
        'from' => 'dregion',
        'select' => 'dregion_id, dregion_name',
        'label' => lang('Dynamic Regions'),
        'item' => function ($row) use ($usage_open) {
            return array('name' => (string) $row['dregion_name'], 'note' => '', 'url' => $usage_open('administrator', false) ? ('edit_dynamic_region.php?id=' . (int) $row['dregion_id']) : '');
        });

    $sources['login_regions'] = array(
        'from' => 'login_regions',
        'select' => 'id, name',
        'label' => lang('Login Regions'),
        'item' => function ($row) use ($usage_open) {
            return array('name' => (string) $row['name'], 'note' => '', 'url' => $usage_open('designer', false) ? ('edit_login_region.php?id=' . (int) $row['id']) : '');
        });

    // The visual designer keeps a page's markup on the page itself and
    // the design's assets on the style; both columns arrived in 4.4. A
    // page's meta tags and structured data may name its share picture.
    $sources['page'] = array(
        'from' => 'page',
        'select' => 'page_id, page_name, page_folder, page_type',
        'label' => lang('Pages'),
        'item' => function ($row) use ($usage_open, $usage_page_folder_editable) {
            return array('name' => (string) $row['page_name'], 'note' => '', 'url' => $usage_open('page', $usage_page_folder_editable($row['page_folder'])) ? ('edit_page.php?id=' . (int) $row['page_id']) : '');
        });

    $sources['style'] = array(
        'from' => 'style',
        'select' => 'style_id, style_name, style_layout',
        'label' => lang('Styles'),
        'item' => function ($row) use ($usage_open) {
            // The visual designer admits Managers and users at content
            // level (pg_designer_access()); a classic style is Designer's.
            if ($row['style_layout'] == 'visual_designer') {
                $url = 'edit_system_style.php?id=' . (int) $row['style_id'];
            } else {
                $url = $usage_open('designer', false) ? ('edit_custom_style.php?id=' . (int) $row['style_id']) : '';
            }

            return array(
                'name' => (string) $row['style_name'],
                'note' => '',
                'url' => $url);
        });

    // A field's information text, named by its page. A product form's field
    // has no page and opens by the commerce right (edit_field.php).
    $sources['form_fields'] = array(
        'from' => 'form_fields LEFT JOIN page ON page.page_id = form_fields.page_id',
        'select' => 'form_fields.id, form_fields.name, form_fields.form_type, page.page_name, page.page_folder',
        'label' => lang('Form Fields'),
        'item' => function ($row) use ($usage_open, $usage_commerce, $usage_page_folder_editable) {
            if ($row['page_name'] !== null) {
                $open = $usage_open('page', $usage_page_folder_editable($row['page_folder']));
            } else {
                $open = in_array($row['form_type'], array('product', 'product_group'), true) && $usage_open('commerce', $usage_commerce);
            }

            return array(
                'name' => ((string) $row['name'] !== '') ? (string) $row['name'] : ('#' . (int) $row['id']),
                'note' => (string) $row['page_name'],
                'url' => $open ? ('edit_field.php?id=' . (int) $row['id']) : '');
        });

    // A menu item's typed address, named with its menu. A role-3 user opens
    // the items of the menus they edit.
    $usage_menus = ($usage_role == 3) ? array_map('intval', (array) get_items_user_can_edit('menus', $user['id'])) : array();

    $sources['menu_items'] = array(
        'from' => 'menu_items LEFT JOIN menus ON menus.id = menu_items.menu_id',
        'select' => 'menu_items.id, menu_items.name, menu_items.menu_id, menus.name AS menu_name',
        'label' => lang('Menu Items'),
        'item' => function ($row) use ($usage_open, $usage_menus) {
            return array(
                'name' => (string) $row['name'],
                'note' => (string) $row['menu_name'],
                'url' => $usage_open('menu', in_array((int) $row['menu_id'], $usage_menus, true)) ? ('edit_menu_item.php?id=' . (int) $row['id']) : '');
        });

    $sources['auto_dialogs'] = array(
        'from' => 'auto_dialogs',
        'select' => 'id, name',
        'label' => lang('Auto Dialogs'),
        'item' => function ($row) use ($usage_open) {
            return array('name' => (string) $row['name'], 'note' => '', 'url' => $usage_open('manager', false) ? ('edit_auto_dialog.php?id=' . (int) $row['id']) : '');
        });

    // The pictures and styles chosen in the theme designer; the theme is
    // named by its own file, and once however many of its rules match.
    $sources['system_theme_css_rules'] = array(
        'from' => 'system_theme_css_rules INNER JOIN files ON files.id = system_theme_css_rules.file_id',
        'select' => 'files.id, files.name',
        'label' => lang('Themes'),
        'item' => function ($row) use ($usage_open) {
            return array('name' => (string) $row['name'], 'note' => '', 'url' => $usage_open('designer', false) ? ('edit_theme_css.php?id=' . (int) $row['id']) : '');
        });

    // Shared components and system widgets have no screen of their own
    // -- they are edited inside whichever design uses them -- so they
    // are reported by name and without a link rather than with one that
    // goes nowhere.
    $sources['shared_components'] = array(
        'from' => 'shared_components',
        'select' => 'id, name',
        'label' => lang('Shared Components'),
        'item' => function ($row) {
            return array('name' => (string) $row['name'], 'note' => '', 'url' => '');
        });

    if (defined('ECOMMERCE') && ECOMMERCE === true) {
        $sources['products'] = array(
            'from' => 'products',
            'select' => 'id, name, short_description',
            'label' => lang('Products'),
            'item' => function ($row) use ($usage_open, $usage_commerce) {
                return array(
                    'name' => ((string) $row['name'] !== '') ? (string) $row['name'] : ('#' . (int) $row['id']),
                    'note' => trim(strip_tags((string) ($row['short_description'] ?? ''))),
                    'url' => $usage_open('commerce', $usage_commerce) ? ('edit_product.php?id=' . (int) $row['id']) : '');
            });

        $sources['offers'] = array(
            'from' => 'offers',
            'select' => 'id, code',
            'label' => lang('Offers'),
            'item' => function ($row) use ($usage_open, $usage_commerce) {
                return array('name' => ((string) $row['code'] !== '') ? (string) $row['code'] : ('#' . (int) $row['id']), 'note' => '', 'url' => $usage_open('commerce', $usage_commerce) ? ('edit_offer.php?id=' . (int) $row['id']) : '');
            });

        $sources['product_groups'] = array(
            'from' => 'product_groups',
            'select' => 'id, name',
            'label' => lang('Product Groups'),
            'item' => function ($row) use ($usage_open, $usage_commerce) {
                return array('name' => ((string) $row['name'] !== '') ? (string) $row['name'] : ('#' . (int) $row['id']), 'note' => '', 'url' => $usage_open('commerce', $usage_commerce) ? ('edit_product_group.php?id=' . (int) $row['id']) : '');
            });
    }

    // A calendar event's description and an e-mail campaign's body are rich
    // text with pictures; a campaign already sent still loads them from the
    // site.
    $usage_calendars = (bool) validate_calendars_access($user, true);

    $sources['calendar_events'] = array(
        'from' => 'calendar_events',
        'select' => 'id, name, published',
        'label' => lang('Calendar Events'),
        'item' => function ($row) use ($usage_role, $usage_calendars, $user) {
            $open = pg_explorer_usage_event_open($usage_role, $usage_calendars, ($usage_role < 3) || ($usage_calendars && validate_calendar_event_access((int) $row['id'])), !empty($user['publish_calendar_events']), !empty($row['published']));

            return array('name' => ((string) $row['name'] !== '') ? (string) $row['name'] : ('#' . (int) $row['id']), 'note' => '', 'url' => $open ? ('edit_calendar_event.php?id=' . (int) $row['id']) : '');
        });

    $sources['email_campaigns'] = array(
        'from' => 'email_campaigns',
        'select' => 'id, subject, created_user_id',
        'label' => lang('Email Campaigns'),
        'item' => function ($row) use ($usage_role, $user) {
            $open = pg_explorer_usage_campaign_open($usage_role, !empty($user['manage_emails']), $row['created_user_id'], $user['id']);

            return array('name' => ((string) $row['subject'] !== '') ? (string) $row['subject'] : ('#' . (int) $row['id']), 'note' => '', 'url' => $open ? ('edit_email_campaign.php?id=' . (int) $row['id']) : '');
        });

    // A profile opens by a campaign's rule (edit_email_campaign_profile.php).
    $sources['email_campaign_profiles'] = array(
        'from' => 'email_campaign_profiles',
        'select' => 'id, name, created_user_id',
        'label' => lang('Campaign Profiles'),
        'item' => function ($row) use ($usage_role, $user) {
            $open = pg_explorer_usage_campaign_open($usage_role, !empty($user['manage_emails']), $row['created_user_id'], $user['id']);

            return array('name' => (string) $row['name'], 'note' => '', 'url' => $open ? ('edit_email_campaign_profile.php?id=' . (int) $row['id']) : '');
        });

    if (defined('ADS') && ADS === true) {

        // A role-3 user opens an ad only in a region they edit (edit_ad.php).
        $usage_ad_regions = array();

        if ($usage_role == 3) {
            foreach ((array) get_items_user_can_edit('ad_regions', $user['id']) as $usage_ad_region) {
                $usage_ad_regions[] = (int) $usage_ad_region;
            }
        }

        $sources['ads'] = array(
            'from' => 'ads',
            'select' => 'id, name, ad_region_id',
            'label' => lang('Ads'),
            'item' => function ($row) use ($usage_open, $usage_ad_regions) {
                return array('name' => (string) $row['name'], 'note' => '', 'url' => $usage_open('ad', in_array((int) $row['ad_region_id'], $usage_ad_regions, true)) ? ('edit_ad.php?id=' . (int) $row['id']) : '');
            });
    }

    return $sources;
}

// "Can I delete this?" is the question the file manager could not
// answer, and the way it was answered instead was by deleting it and
// waiting to see what broke.
//
// files.name IS the address -- every reader resolves a file as
// FILE_DIRECTORY_PATH . '/' . name -- so the name is what the content
// carries, and a LIKE over the places content lives finds it. The
// Workspace ties a file to a message or a task by its id, and is asked
// by id.
//
// On demand only. This walks several text columns without an index
// that could help, which is fine for a button somebody pressed and
// would not be fine on a listing.
function pg_explorer_handle_file_usage($type, $request, $user, $folders_that_user_has_access_to)
{
    $usage_file = pg_explorer_file_row((int) (isset($request['file_id']) ? $request['file_id'] : 0));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    // A language's picture of a Design Canvas file is no file of its own here.
    if ($usage_file && pg_picture_tr_is_picture((int) $usage_file['id'])) {
        $usage_file = null;
    }

    if (!$usage_file || pg_folder_hidden($usage_file['folder'])) {
        respond(array('status' => 'error', 'message' => lang('Sorry, we could not find the file.')));
    }

    // The same rule the listing applies: a file is only a question
    // for someone who can see its folder.
    if (pg_explorer_folder_visible($usage_file['folder'], $folders_that_user_has_access_to) == false) {
        log_activity(lang('access denied because user does not have access to file'), $_SESSION['sessionusername']);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    $usage_name = pg_explorer_usage_search_name($usage_file['name'], $usage_file['id']);
    $usage_likes = array();

    foreach (pg_explorer_file_usage_name_forms($usage_name) as $usage_form) {
        $usage_likes[] = '%' . escape_like($usage_form) . '%';
    }

    $usage_groups = array();
    $usage_total = 0;
    $usage_cap = 40;
    $usage_truncated = false;

    // Columns are asked for rather than assumed: half of these arrived
    // with the visual designer and are simply absent on a database that
    // has taken the code but not the upgrade.
    $usage_columns = function ($table, $wanted) {

        $rows = db_items("SHOW COLUMNS FROM " . $table);

        if (!$rows) {
            return array();
        }

        $have = array();

        foreach ($rows as $row) {
            $have[$row['Field']] = true;
        }

        $out = array();

        foreach ($wanted as $column) {
            if (isset($have[$column])) {
                $out[] = $column;
            }
        }

        return $out;
    };

    $usage_role = (int) $user['role'];

    $usage_open = function ($screen, $allowed) use ($usage_role) {
        return pg_explorer_file_usage_screen_open($screen, $usage_role, $allowed);
    };

    // The folder answer is asked once per folder: many hits share one.
    $usage_folder_answers = array();

    $usage_page_folder_editable = function ($folder_id) use (&$usage_folder_answers) {
        $folder_id = (int) $folder_id;

        if (!isset($usage_folder_answers[$folder_id])) {
            $usage_folder_answers[$folder_id] = (bool) check_edit_access($folder_id);
        }

        return $usage_folder_answers[$folder_id];
    };

    $usage_commerce = defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE;

    // The site's live theme stands first: no content names it, the site is
    // drawn with it, and the bin refuses it.
    $usage_live_theme = db_item("SELECT activated_desktop_theme, activated_mobile_theme FROM files WHERE id = '" . (int) $usage_file['id'] . "'");
    $usage_live_items = $usage_live_theme ? pg_explorer_file_usage_live_theme_items($usage_live_theme, $usage_open('designer', false)) : array();

    if ($usage_live_items) {
        $usage_total += count($usage_live_items);
        $usage_groups[] = array('label' => lang('Live theme of the site'), 'items' => $usage_live_items);
    }

    // The columns of a table to search, those this database has.
    $usage_text_columns = pg_explorer_file_usage_text_columns();
    $usage_texts = function ($table) use ($usage_columns, $usage_text_columns) {
        return $usage_columns($table, $usage_text_columns[$table]);
    };

    // One source: a table, the columns worth scanning, and how to name
    // and reach what was found.
    $usage_scan = function ($table, $columns, $select, $label, $link) use ($usage_likes, &$usage_groups, &$usage_total, &$usage_truncated, $usage_cap) {

        if (count($columns) == 0) {
            return;
        }

        $rows = db_items(
            "SELECT DISTINCT " . $select . "
            FROM " . $table . "
            WHERE (" . pg_explorer_file_usage_like_where($columns, $usage_likes) . ")
            LIMIT " . ($usage_cap + 1));

        if (!$rows) {
            return;
        }

        if (count($rows) > $usage_cap) {
            $usage_truncated = true;
            $rows = array_slice($rows, 0, $usage_cap);
        }

        $items = array();

        foreach ($rows as $row) {
            $items[] = $link($row);
        }

        $usage_total += count($items);
        $usage_groups[] = array('label' => $label, 'items' => $items);
    };

    foreach (pg_explorer_usage_text_sources($user, $usage_open, $usage_page_folder_editable) as $usage_table => $usage_source) {
        $usage_scan($usage_source['from'], $usage_texts($usage_table), $usage_source['select'], $usage_source['label'], $usage_source['item']);
    }

    // The settings of a page's type: a form's e-mails and messages, the
    // receipt e-mail's texts, a form view's layouts. Each page is listed
    // once, whichever of them names the file.
    $usage_setting_pages = array();

    foreach (pg_explorer_file_usage_page_setting_tables() as $usage_table) {
        $usage_table_columns = array();

        foreach ($usage_texts($usage_table) as $usage_column) {
            $usage_table_columns[] = $usage_table . '.' . $usage_column;
        }

        if (!$usage_table_columns) {
            continue;
        }

        $usage_rows = db_items(
            "SELECT page.page_id, page.page_name, page.page_folder
            FROM " . $usage_table . "
            INNER JOIN page ON page.page_id = " . $usage_table . ".page_id
            WHERE (" . pg_explorer_file_usage_like_where($usage_table_columns, $usage_likes) . ")
            ORDER BY page.page_name
            LIMIT " . ($usage_cap + 1));

        foreach ((is_array($usage_rows) ? $usage_rows : array()) as $usage_row) {
            $usage_setting_pages[(int) $usage_row['page_id']] = $usage_row;
        }
    }

    if ($usage_setting_pages) {
        $usage_setting_pages = pg_geo_sort_by_label($usage_setting_pages, 'page_name');

        if (count($usage_setting_pages) > $usage_cap) {
            $usage_truncated = true;
            $usage_setting_pages = array_slice($usage_setting_pages, 0, $usage_cap);
        }

        $usage_setting_page_items = array();

        foreach ($usage_setting_pages as $usage_row) {
            $usage_setting_page_items[] = array(
                'name' => (string) $usage_row['page_name'],
                'note' => '',
                'url' => $usage_open('page', $usage_page_folder_editable($usage_row['page_folder'])) ? ('edit_page.php?id=' . (int) $usage_row['page_id']) : '');
        }

        $usage_total += count($usage_setting_page_items);
        $usage_groups[] = array('label' => lang('Page Settings'), 'items' => $usage_setting_page_items);
    }

    // A short link leads to a file by its id, or by a typed address. Only
    // the column of the destination it has now is read.
    if (count($usage_columns('short_links', array('destination_type', 'file_id', 'url'))) == 3) {
        $usage_short_links = db_items(
            "SELECT short_links.id, short_links.name
            FROM short_links
            WHERE (short_links.destination_type = 'file' AND short_links.file_id = '" . (int) $usage_file['id'] . "')
            OR (short_links.destination_type = 'url' AND (" . pg_explorer_file_usage_like_where(array('short_links.url'), $usage_likes) . "))
            ORDER BY short_links.name
            LIMIT " . ($usage_cap + 1));

        if ($usage_short_links) {
            $usage_short_link_group = pg_explorer_file_usage_bound_group(
                lang('Short Links'),
                $usage_short_links,
                function ($row) use ($usage_open) {
                    return array('name' => '/' . $row['name'], 'note' => '', 'url' => $usage_open('manager', false) ? ('edit_short_link.php?id=' . (int) $row['id']) : '');
                },
                function () {
                    return true;
                },
                $usage_cap);

            $usage_total += count($usage_short_link_group['group']['items']);
            $usage_groups[] = $usage_short_link_group['group'];
            $usage_truncated = $usage_truncated || $usage_short_link_group['truncated'];
        }
    }

    if (defined('ECOMMERCE') && ECOMMERCE === true) {

        // Gallery photos: every photo but the cover, kept by file name, so
        // renaming or converting one drops it from the gallery.
        foreach (pg_explorer_file_usage_gallery_sources() as $usage_gallery) {

            if (count($usage_columns($usage_gallery['xref'], array($usage_gallery['column'], $usage_gallery['owner_column']))) < 2) {
                continue;
            }

            $usage_gallery_rows = db_items(
                "SELECT DISTINCT " . $usage_gallery['owner_table'] . ".id, " . $usage_gallery['owner_table'] . ".name
                FROM " . $usage_gallery['xref'] . "
                INNER JOIN " . $usage_gallery['owner_table'] . " ON " . $usage_gallery['owner_table'] . ".id = " . $usage_gallery['xref'] . "." . $usage_gallery['owner_column'] . "
                WHERE " . pg_explorer_file_usage_exact_where($usage_gallery['xref'], $usage_gallery['column'], e($usage_name)) . "
                ORDER BY " . $usage_gallery['owner_table'] . ".name
                LIMIT " . ($usage_cap + 1));

            if (!$usage_gallery_rows) {
                continue;
            }

            if (count($usage_gallery_rows) > $usage_cap) {
                $usage_truncated = true;
                $usage_gallery_rows = array_slice($usage_gallery_rows, 0, $usage_cap);
            }

            $usage_gallery_items = array();

            foreach ($usage_gallery_rows as $usage_gallery_row) {
                $usage_gallery_items[] = pg_explorer_file_usage_gallery_item($usage_gallery_row, $usage_gallery, $usage_open('commerce', $usage_commerce));
            }

            $usage_total += count($usage_gallery_items);
            $usage_groups[] = array('label' => $usage_gallery['label'], 'items' => $usage_gallery_items);
        }
    }

    // Records that hold the file by id rather than by name: submitted form
    // attachments, comment attachments and contact pictures; a form record
    // also by a link or picture in its rich text. Deleting the
    // file takes it away from them, so they count. Each group keeps only
    // the records whose edit screen admits the viewer (the same checks
    // those screens make); a wider window than the cap is read so rows
    // the viewer may not open do not crowd out the ones they may.
    $usage_file_id = (int) $usage_file['id'];
    $usage_window = 200;
    $usage_bound = array();

    if (count($usage_columns('form_data', array('file_id', 'form_id'))) == 2) {
        $usage_manage_forms = !empty($user['manage_forms']);

        $usage_bound[] = array(
            lang('Submitted Forms'),
            db_q(
                "SELECT DISTINCT forms.id, forms.reference_code, custom_form_pages.form_name, page.page_folder
                FROM form_data
                INNER JOIN forms ON forms.id = form_data.form_id
                LEFT JOIN custom_form_pages ON custom_form_pages.page_id = forms.page_id
                LEFT JOIN page ON page.page_id = forms.page_id
                WHERE form_data.file_id = ? OR " . pg_explorer_file_usage_record_text_where($usage_likes) . "
                ORDER BY forms.id DESC
                LIMIT " . $usage_window,
                array_merge(array($usage_file_id), $usage_likes)),
            'pg_explorer_file_usage_form_item',
            function ($row) use ($usage_role, $usage_manage_forms, $usage_page_folder_editable) {
                return pg_explorer_file_usage_form_open($usage_role, $usage_manage_forms, ($usage_role > 2) && $usage_manage_forms && $usage_page_folder_editable($row['page_folder']));
            });
    }

    if (count($usage_columns('comments', array('file_id'))) == 1) {
        $usage_bound[] = array(
            lang('Comments'),
            db_q(
                "SELECT comments.id, comments.name, comments.page_id, page.page_name, page.page_folder
                FROM comments
                LEFT JOIN page ON page.page_id = comments.page_id
                WHERE comments.file_id = ?
                ORDER BY comments.id DESC
                LIMIT " . $usage_window,
                array($usage_file_id)),
            'pg_explorer_file_usage_comment_item',
            function ($row) use ($usage_page_folder_editable) {
                return $usage_page_folder_editable($row['page_folder']);
            });
    }

    if ((count($usage_columns('contacts', array('file_id'))) == 1) && validate_contacts_access($user, true)) {
        $usage_bound[] = array(
            lang('Contacts'),
            db_q(
                "SELECT id, first_name, last_name, company, email_address, business_country
                FROM contacts
                WHERE contacts.file_id = ?
                ORDER BY id DESC
                LIMIT " . $usage_window,
                array($usage_file_id)),
            'pg_explorer_file_usage_contact_item',
            function ($row) use ($user) {
                return validate_contact_access($user, (int) $row['id']);
            });
    }

    if ($usage_commerce && (count($usage_columns('order_item_proofs', array('file_id'))) == 1)) {
        $usage_bound[] = array(
            lang('Proofs of order lines'),
            db_q(
                "SELECT order_item_proofs.order_id, order_item_proofs.order_item_id, order_item_proofs.version, orders.order_number, order_items.product_name, " . pg_order_line_title_sql() . " AS short_description
                FROM order_item_proofs
                INNER JOIN orders ON orders.id = order_item_proofs.order_id
                LEFT JOIN order_items ON order_items.id = order_item_proofs.order_item_id
                LEFT JOIN products ON products.id = order_items.product_id
                WHERE order_item_proofs.file_id = ?
                ORDER BY order_item_proofs.id DESC
                LIMIT " . $usage_window,
                array($usage_file_id)),
            'pg_explorer_file_usage_proof_item',
            function ($row) {
                return true;
            });
    }

    foreach ($usage_bound as $usage_source) {
        $usage_rows = array();

        if ($usage_source[1]) {
            while ($usage_row = mysqli_fetch_assoc($usage_source[1])) {
                $usage_rows[] = $usage_row;
            }
        }

        $usage_bound_group = pg_explorer_file_usage_bound_group($usage_source[0], $usage_rows, $usage_source[2], $usage_source[3], $usage_cap);

        if ($usage_bound_group['group']) {
            $usage_total += count($usage_bound_group['group']['items']);
            $usage_groups[] = $usage_bound_group['group'];
        }

        if ($usage_bound_group['truncated']) {
            $usage_truncated = true;
        }
    }

    // A photo gallery page shows the images of its folder and of the
    // albums below it, chosen by folder rather than by name, so the
    // pages whose folder holds the file, or a folder above it, use it.
    // A Photo Gallery widget shows the folder its settings choose, or its
    // page's folder when none is chosen (pg_gal_widget_pages_showing()).
    // A page in the Recycle Bin shows nothing, and no gallery shows a file
    // in the bin. A form or comment attachment is shown by no gallery.
    pg_widget_load('photo_gallery');

    if (pg_gal_file_is_photo($usage_file)) {
        $usage_gallery_folders = pg_gal_folders_showing($usage_file['folder'], function ($folder_id) {
            return (int) db_value("SELECT folder_parent FROM folder WHERE folder_id = '" . (int) $folder_id . "'");
        }, (int) pg_recycle_bin_folder_id());
        $usage_gallery_folders = array_values(array_diff($usage_gallery_folders, pg_recycle_bin_folder_ids()));

        if ($usage_gallery_folders) {
            $usage_gallery_pages = db_items(
                "SELECT page_id, page_name, page_folder
                FROM page
                WHERE page_type = 'photo gallery'
                AND page_folder IN (" . implode(', ', array_map('intval', $usage_gallery_folders)) . ")
                ORDER BY page_name
                LIMIT " . ($usage_cap + 1));
            $usage_gallery_pages = is_array($usage_gallery_pages) ? $usage_gallery_pages : array();

            // The designed pages, each page once, all in name order.
            $usage_gallery_by_id = array();

            foreach (array_merge($usage_gallery_pages, pg_gal_widget_pages_showing($usage_gallery_folders)) as $usage_row) {
                $usage_gallery_by_id[(int) $usage_row['page_id']] = $usage_row;
            }

            $usage_gallery_pages = pg_geo_sort_by_label($usage_gallery_by_id, 'page_name');

            if (count($usage_gallery_pages) > $usage_cap) {
                $usage_truncated = true;
                $usage_gallery_pages = array_slice($usage_gallery_pages, 0, $usage_cap);
            }

            $usage_gallery_page_items = array();

            foreach ($usage_gallery_pages as $usage_row) {
                $usage_gallery_page_items[] = array(
                    'name' => (string) $usage_row['page_name'],
                    'note' => '',
                    'url' => $usage_open('page', $usage_page_folder_editable($usage_row['page_folder'])) ? ('edit_page.php?id=' . (int) $usage_row['page_id']) : '');
            }

            if ($usage_gallery_page_items) {
                $usage_total += count($usage_gallery_page_items);
                $usage_groups[] = array('label' => lang('Photo Gallery'), 'items' => $usage_gallery_page_items);
            }
        }
    }

    // A folder view page lists the files of its folder and of those below it,
    // chosen by folder as a gallery's photos are.
    $usage_listing_items = array();

    pg_widget_load('folder_view');

    foreach (pg_fv_pages_listing_file($usage_file) as $usage_row) {
        $usage_listing_items[] = array(
            'name' => (string) $usage_row['page_name'],
            'note' => '',
            'url' => $usage_open('page', $usage_page_folder_editable($usage_row['page_folder'])) ? ('edit_page.php?id=' . (int) $usage_row['page_id']) : '');
    }

    if (count($usage_listing_items) > $usage_cap) {
        $usage_truncated = true;
        $usage_listing_items = array_slice($usage_listing_items, 0, $usage_cap);
    }

    if ($usage_listing_items) {
        $usage_total += count($usage_listing_items);
        $usage_groups[] = array('label' => lang('Folder View'), 'items' => $usage_listing_items);
    }

    // Settings that name a file outright. Matched whole rather than by
    // LIKE: these hold one file name, not a document that mentions one.
    $usage_settings = array(
        'og_default_image' => lang('Default Share Image'),
        'organization_logo' => lang('Organization Logo'),
        'app_icon' => lang('Application Icon'));

    $usage_setting_columns = $usage_columns('config', array_keys($usage_settings));
    $usage_setting_hits = array();

    if (count($usage_setting_columns) > 0) {

        $usage_config = db_item("SELECT " . implode(', ', $usage_setting_columns) . " FROM config LIMIT 1");

        if ($usage_config) {
            $usage_setting_hits = pg_explorer_file_usage_setting_hits($usage_config, $usage_setting_columns, $usage_settings, $usage_name);
        }
    }

    // The settings that hold a text, or the panel's own CSS, may link to it.
    $usage_text_settings = pg_explorer_usage_setting_labels();
    $usage_text_selects = array();

    foreach ($usage_texts('config') as $usage_column) {
        $usage_text_selects[] = '(' . pg_explorer_file_usage_like_where(array($usage_column), $usage_likes) . ') AS ' . $usage_column;
    }

    $usage_config = $usage_text_selects ? db_item("SELECT " . implode(', ', $usage_text_selects) . " FROM config LIMIT 1") : null;

    foreach ($usage_text_settings as $usage_column => $usage_label) {
        if ($usage_config && !empty($usage_config[$usage_column])) {
            $usage_setting_hits[] = array('name' => $usage_label, 'note' => '', 'url' => '');
        }
    }

    $usage_text_settings = pg_explorer_usage_setting_text_labels();

    if ($usage_texts('config_text')) {
        foreach ((array) db_items(
            "SELECT name FROM config_text
            WHERE name IN ('" . implode("', '", array_keys($usage_text_settings)) . "')
            AND (" . pg_explorer_file_usage_like_where(array('value'), $usage_likes) . ")
            ORDER BY name") as $usage_row) {
            $usage_setting_hits[] = array('name' => $usage_text_settings[$usage_row['name']], 'note' => '', 'url' => '');
        }
    }

    // The site icon is a settings text (includes/fn/site_icon.php), not a
    // config column.
    if (function_exists('pg_site_icon_name') && (pg_site_icon_name() === $usage_name)) {
        $usage_setting_hits[] = array('name' => lang('Site Icon'), 'note' => '', 'url' => '');
    }

    if (count($usage_setting_hits) > 0) {
        $usage_total += count($usage_setting_hits);
        $usage_groups[] = array('label' => lang('Settings'), 'items' => $usage_setting_hits);
    }

    // The Workspace messages that carry the file or tag it, and the
    // tasks that tag it, read by id through idx_file and idx_ref
    // rather than by name. Only channels and tasks the person may
    // read are listed or counted (ws_file_usage()).
    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

        if (ws_enabled()) {
            $usage_viewer = ws_viewer($user);

            if ($usage_viewer['member']) {
                $usage_workspace = ws_file_usage($usage_viewer, (int) $usage_file['id'], $usage_cap);

                foreach (ws_file_usage_groups($usage_workspace) as $usage_group) {
                    $usage_total += count($usage_group['items']);
                    $usage_groups[] = $usage_group;
                }

                if ($usage_workspace['truncated']) {
                    $usage_truncated = true;
                }
            }
        }
    }

    respond(array(
        'status' => 'success',
        'request' => $type,
        'file' => $usage_name,
        'total' => $usage_total,
        'truncated' => $usage_truncated,
        'groups' => $usage_groups));
}
