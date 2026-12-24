<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The file manager's "Where used" sub-action for a page: the menu items and
 * short links that lead to it, the content that links to its address, the
 * pages whose settings send visitors or e-mails to it, the products, offers
 * and calendar events that name it, the ads that link to it and the site
 * settings that choose it.
 * The handler answers through respond(), which ends the request.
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

// Whether a text links to the page's address. A page is reached at
// OUTPUT_PATH . page_name, so a link carries "/<name>" (a site path or a
// full address; "\/<name>" in JSON), "{path}<name>" as the rich text editor
// stores it (prepare_rich_text_editor_content_for_input()) or the bare name
// in an href, followed by the end of the address: a quote, a query, a
// fragment, a space, the full stop of a sentence or the end of the text.
// "/about" is not found in "/about-us", "/about.html" nor "/about/team",
// which no page answers.
function pg_explorer_page_link_found($text, $name)
{
    $text = (string) $text;
    $name = (string) $name;

    if (($name === '') || ($text === '')) {
        return false;
    }

    $forms = array();

    foreach (pg_explorer_file_usage_name_forms($name) as $form) {
        $forms[] = preg_quote($form, '~');
    }

    return (bool) preg_match('~(?:/|\{path\}|\bhref=\\\\*["\'])(?:' . implode('|', $forms) . ')(?=$|["\'?#<>\s)\\\\&,;]|[.!:](?:$|[\s<]))~i', $text);
}

// The LIKE patterns that narrow a table to the rows whose text may link to
// the page: every way of writing the link pg_explorer_page_link_found()
// takes, which then drops the longer names.
function pg_explorer_page_link_likes($name)
{
    $likes = array();

    foreach (pg_explorer_file_usage_name_forms($name) as $form) {
        foreach (array('/', '{path}', 'href="', "href='", 'href=\\"', "href=\\'") as $start) {
            $likes[] = '%' . escape_like($start . $form) . '%';
        }
    }

    return $likes;
}

// The columns of a table that hold a page another page or record chooses:
// every "<something>_page_id", never the owner's own page_id, and the cart
// page's two next pages (next_page_id_with_shipping, ..._without_shipping).
// The product table's two older columns (send_to_page, email_page) are named
// outright.
function pg_explorer_page_usage_pointer_columns($columns)
{
    $out = array();

    foreach ((array) $columns as $column) {
        $column = (string) $column;

        if (($column !== 'page_id') && (preg_match('/^[a-z0-9_]+_page_id(_with(out)?_shipping)?$/', $column) || in_array($column, array('send_to_page', 'email_page'), true))) {
            $out[] = $column;
        }
    }

    return $out;
}

// The site settings that hold the page's id, one item each, in the order of
// the labels.
function pg_explorer_page_usage_setting_hits($config, $labels, $page_id)
{
    $hits = array();
    $page_id = (int) $page_id;

    if ($page_id <= 0) {
        return $hits;
    }

    foreach ($labels as $column => $label) {
        if (isset($config[$column]) && ((int) $config[$column] === $page_id)) {
            $hits[] = array('name' => $label, 'note' => '', 'url' => '');
        }
    }

    return $hits;
}

// Rows that pass $keep, capped: 'items' are what $item makes of them,
// 'truncated' whether more passed than the cap.
function pg_explorer_page_usage_take($rows, $keep, $item, $cap)
{
    $items = array();
    $truncated = false;

    foreach ((is_array($rows) ? $rows : array()) as $row) {
        if (!$keep($row)) {
            continue;
        }

        if (count($items) >= $cap) {
            $truncated = true;
            break;
        }

        $items[] = $item($row);
    }

    return array('items' => $items, 'truncated' => $truncated);
}

// Rows read window by window ($fetch($offset, $limit), in a fixed order)
// until the cap is filled, the rows run out or $max_rows were read. A LIKE
// on "/<name>" also matches every longer address ("/en" in "/engine",
// "/en-us"), so on a large site the first window could be all such rows
// while the real links sat past it, and the answer said "not used".
// 'truncated' when more passed than the cap, or rows were left unread.
function pg_explorer_page_usage_take_paged($fetch, $keep, $item, $cap, $window, $max_rows)
{
    $items = array();
    $offset = 0;
    $window = max(1, (int) $window);

    while ($offset < $max_rows) {
        $rows = $fetch($offset, $window);
        $rows = is_array($rows) ? $rows : array();

        foreach ($rows as $row) {
            if (!$keep($row)) {
                continue;
            }

            if (count($items) >= $cap) {
                return array('items' => $items, 'truncated' => true);
            }

            $items[] = $item($row);
        }

        if (count($rows) < $window) {
            return array('items' => $items, 'truncated' => false);
        }

        $offset += $window;
    }

    $rest = $fetch($offset, 1);

    return array('items' => $items, 'truncated' => is_array($rest) && (count($rest) > 0));
}

// "Can I delete, move or rename this page?" Menus, short links and settings
// keep the page by id, so deleting it leaves them pointing nowhere; content
// keeps its address, so renaming or moving it under another name breaks
// those links. On demand only: the content scan walks text columns without
// an index.
function pg_explorer_handle_page_usage($type, $request, $user, $folders_that_user_has_access_to)
{
    $usage_page = db_item(
        "SELECT page_id, page_name, page_folder
        FROM page
        WHERE page_id = '" . (int) (isset($request['page_id']) ? $request['page_id'] : 0) . "'");

    if (!$usage_page) {
        respond(array('status' => 'error', 'message' => lang('Page not found.')));
    }

    if (pg_explorer_folder_visible($usage_page['page_folder'], $folders_that_user_has_access_to) == false) {
        log_activity(lang('access denied to page usage because user does not have access to page'), $_SESSION['sessionusername']);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    $usage_page_id = (int) $usage_page['page_id'];
    $usage_name = pg_explorer_usage_search_name($usage_page['page_name'], $usage_page_id);
    $usage_likes = pg_explorer_page_link_likes($usage_name);
    $usage_groups = array();
    $usage_total = 0;
    $usage_cap = 40;
    $usage_window = 200;
    $usage_max_rows = 5000;
    $usage_truncated = false;
    $usage_role = (int) $user['role'];
    $usage_commerce = defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE;

    // Columns are asked for: several arrived with later upgrades.
    $usage_column_cache = array();

    $usage_columns = function ($table, $wanted = null) use (&$usage_column_cache) {

        if (!isset($usage_column_cache[$table])) {
            $have = array();

            foreach ((array) db_items("SHOW COLUMNS FROM " . $table) as $row) {
                $have[] = (string) $row['Field'];
            }

            $usage_column_cache[$table] = $have;
        }

        return ($wanted === null) ? $usage_column_cache[$table] : array_values(array_intersect($wanted, $usage_column_cache[$table]));
    };

    // The texts of a table that can hold a link: one list with a file's.
    $usage_text_columns = pg_explorer_file_usage_text_columns();
    $usage_texts = function ($table) use ($usage_columns, $usage_text_columns) {
        return $usage_columns($table, $usage_text_columns[$table]);
    };

    $usage_folder_answers = array();

    $usage_folder_editable = function ($folder_id) use (&$usage_folder_answers) {
        $folder_id = (int) $folder_id;

        if (!isset($usage_folder_answers[$folder_id])) {
            $usage_folder_answers[$folder_id] = (bool) check_edit_access($folder_id);
        }

        return $usage_folder_answers[$folder_id];
    };

    // A kind of record found both by id and by address (a product that
    // sends to the page and links to it) is one group, each record once:
    // an item another source already listed is not added again.
    $usage_add = function ($label, $taken) use (&$usage_groups, &$usage_total, &$usage_truncated) {

        if ($taken['items']) {
            $at = null;

            foreach ($usage_groups as $index => $group) {
                if ($group['label'] === $label) {
                    $at = $index;
                    break;
                }
            }

            if ($at === null) {
                $usage_groups[] = array('label' => $label, 'items' => array());
                $at = count($usage_groups) - 1;
            }

            $listed = $usage_groups[$at]['items'];

            foreach ($taken['items'] as $taken_item) {
                if (!in_array($taken_item, $listed, true)) {
                    $usage_groups[$at]['items'][] = $taken_item;
                    $usage_total++;
                }
            }
        }

        if ($taken['truncated']) {
            $usage_truncated = true;
        }
    };

    $usage_page_item = function ($row) use ($usage_folder_editable) {
        return array(
            'name' => (string) $row['page_name'],
            'note' => pg_explorer_page_type_name($row['page_type']),
            'url' => $usage_folder_editable($row['page_folder']) ? ('edit_page.php?id=' . (int) $row['page_id']) : '');
    };

    // Menu items: chosen by id, or a typed address that is the page's, also
    // one stored without its start (pg_menu_item_url_whole()).
    if (count($usage_columns('menu_items', array('link_page_id', 'link_url'))) == 2) {
        $usage_menus = ($usage_role == 3) ? array_map('intval', (array) get_items_user_can_edit('menus', $user['id'])) : array();

        $usage_add(lang('Menu Items'), pg_explorer_page_usage_take_paged(
            function ($offset, $limit) use ($usage_page_id, $usage_likes, $usage_name) {
                return db_items(
                    "SELECT menu_items.id, menu_items.name, menu_items.menu_id, menu_items.link_page_id, menu_items.link_url, menus.name AS menu_name
                    FROM menu_items
                    LEFT JOIN menus ON menus.id = menu_items.menu_id
                    WHERE menu_items.link_page_id = '" . $usage_page_id . "'
                    OR " . pg_explorer_file_usage_like_where(array('menu_items.link_url'), $usage_likes) . "
                    OR menu_items.link_url LIKE '" . e(escape_like($usage_name)) . "%'
                    ORDER BY menus.name, menu_items.sort_order, menu_items.id
                    LIMIT " . (int) $offset . ", " . (int) $limit);
            },
            function ($row) use ($usage_page_id, $usage_name) {
                return ((int) $row['link_page_id'] === $usage_page_id) || pg_explorer_page_link_found(pg_menu_item_url_whole($row['link_url'], PATH), $usage_name);
            },
            function ($row) use ($usage_role, $usage_menus) {
                return array(
                    'name' => (string) $row['name'],
                    'note' => (string) $row['menu_name'],
                    'url' => (($usage_role < 3) || in_array((int) $row['menu_id'], $usage_menus, true)) ? ('edit_menu_item.php?id=' . (int) $row['id']) : '');
            },
            $usage_cap,
            $usage_window,
            $usage_max_rows));
    }

    // Short links whose destination is this page (a page, a catalog or a
    // catalog detail page keep it in page_id).
    if (count($usage_columns('short_links', array('page_id', 'name'))) == 2) {
        $usage_add(lang('Short Links'), pg_explorer_page_usage_take(
            db_items(
                "SELECT id, name
                FROM short_links
                WHERE page_id = '" . $usage_page_id . "'
                ORDER BY name
                LIMIT " . $usage_window),
            function ($row) {
                return true;
            },
            function ($row) use ($usage_role) {
                return array(
                    'name' => ((string) $row['name'] !== '') ? ('/' . $row['name']) : ('#' . (int) $row['id']),
                    'note' => '',
                    'url' => ($usage_role <= 2) ? ('edit_short_link.php?id=' . (int) $row['id']) : '');
            },
            $usage_cap));
    }

    // Content that links to the page's address. LIKE narrows the rows, the
    // address test drops "/about-us" for "/about".
    $usage_scan = function ($table, $columns, $select, $label, $item, $order) use ($usage_likes, $usage_name, $usage_window, $usage_max_rows, $usage_cap, $usage_add) {

        if (count($columns) == 0) {
            return;
        }

        $where = pg_explorer_file_usage_like_where($columns, $usage_likes);

        $usage_add($label, pg_explorer_page_usage_take_paged(
            function ($offset, $limit) use ($select, $columns, $table, $where, $order) {
                return db_items("SELECT " . $select . ", " . implode(', ', $columns) . " FROM " . $table . " WHERE (" . $where . ") ORDER BY " . $order . " LIMIT " . (int) $offset . ", " . (int) $limit);
            },
            function ($row) use ($columns, $usage_name) {
                foreach ($columns as $column) {
                    $key = (($dot = strrpos($column, '.')) !== false) ? substr($column, $dot + 1) : $column;

                    if (pg_explorer_page_link_found(isset($row[$key]) ? $row[$key] : '', $usage_name)) {
                        return true;
                    }
                }

                return false;
            },
            $item,
            $usage_cap,
            $usage_window,
            $usage_max_rows));
    };

    $usage_scan(
        'pregion LEFT JOIN page ON pregion.pregion_page = page.page_id',
        $usage_texts('pregion') ? array('pregion.pregion_content') : array(),
        'pregion.pregion_name, page.page_id, page.page_name, page.page_folder',
        lang('Page Regions'),
        function ($row) use ($usage_folder_editable) {
            return array(
                'name' => ($row['page_name'] !== null) ? (string) $row['page_name'] : (string) $row['pregion_name'],
                'note' => (string) $row['pregion_name'],
                'url' => (($row['page_id'] > 0) && $usage_folder_editable($row['page_folder'])) ? ('edit_page.php?id=' . (int) $row['page_id']) : '');
        },
        'pregion.pregion_id');

    $usage_scan(
        'page',
        $usage_texts('page'),
        'page_id, page_name, page_folder, page_type',
        lang('Pages'),
        $usage_page_item,
        'page_id');

    $usage_scan(
        'cregion',
        $usage_texts('cregion'),
        'cregion_id, cregion_name, cregion_designer_type',
        lang('Common Regions'),
        function ($row) use ($usage_role) {
            return array(
                'name' => (string) $row['cregion_name'],
                'note' => '',
                'url' => ($usage_role <= 1) ? ((($row['cregion_designer_type'] == 'yes') ? 'edit_designer_region.php?id=' : 'edit_common_region.php?id=') . (int) $row['cregion_id']) : '');
        },
        'cregion_id');

    $usage_scan(
        'style',
        $usage_texts('style'),
        'style_id, style_name, style_layout',
        lang('Styles'),
        function ($row) use ($usage_role) {
            if ($row['style_layout'] == 'visual_designer') {
                $url = 'edit_system_style.php?id=' . (int) $row['style_id'];
            } else {
                $url = ($usage_role <= 1) ? ('edit_custom_style.php?id=' . (int) $row['style_id']) : '';
            }

            return array('name' => (string) $row['style_name'], 'note' => '', 'url' => $url);
        },
        'style_id');

    // Edited inside whichever design uses them: named without a link.
    $usage_scan(
        'shared_components',
        $usage_texts('shared_components'),
        'id, name',
        lang('Shared Components'),
        function ($row) {
            return array('name' => (string) $row['name'], 'note' => '', 'url' => '');
        },
        'id');

    // Ads link to pages in their content and caption. A role-3 user opens an
    // ad only in a region they edit (edit_ad.php).
    if (defined('ADS') && ADS === true) {
        $usage_ad_regions = ($usage_role == 3) ? array_map('intval', (array) get_items_user_can_edit('ad_regions', $user['id'])) : array();

        $usage_scan(
            'ads',
            $usage_texts('ads'),
            'id, name, ad_region_id',
            lang('Ads'),
            function ($row) use ($usage_role, $usage_ad_regions) {
                return array(
                    'name' => (string) $row['name'],
                    'note' => '',
                    'url' => (($usage_role < 3) || in_array((int) $row['ad_region_id'], $usage_ad_regions, true)) ? ('edit_ad.php?id=' . (int) $row['id']) : '');
            },
            'id');
    }

    // The texts of products, product groups and calendar events and e-mail
    // campaign bodies link to pages too.
    $usage_calendars = (bool) validate_calendars_access($user, true);

    $usage_event_item = function ($row) use ($usage_role, $usage_calendars, $user) {
        $open = pg_explorer_usage_event_open($usage_role, $usage_calendars, ($usage_role < 3) || ($usage_calendars && validate_calendar_event_access((int) $row['id'])), !empty($user['publish_calendar_events']), !empty($row['published']));

        return array(
            'name' => ((string) $row['name'] !== '') ? (string) $row['name'] : ('#' . (int) $row['id']),
            'note' => '',
            'url' => $open ? ('edit_calendar_event.php?id=' . (int) $row['id']) : '');
    };

    if (defined('ECOMMERCE') && ECOMMERCE === true) {
        $usage_commerce_item = function ($url) use ($usage_role, $usage_commerce) {
            return function ($row) use ($url, $usage_role, $usage_commerce) {
                return array(
                    'name' => ((string) $row['name'] !== '') ? (string) $row['name'] : ('#' . (int) $row['id']),
                    'note' => '',
                    'url' => ($usage_commerce || ($usage_role < 3)) ? ($url . (int) $row['id']) : '');
            };
        };

        $usage_scan('products', $usage_texts('products'), 'id, name', lang('Products'), $usage_commerce_item('edit_product.php?id='), 'id');
        $usage_scan('product_groups', $usage_texts('product_groups'), 'id, name', lang('Product Groups'), $usage_commerce_item('edit_product_group.php?id='), 'id');
    }

    $usage_scan('calendar_events', $usage_texts('calendar_events'), 'id, name, published', lang('Calendar Events'), $usage_event_item, 'id');

    $usage_scan(
        'email_campaigns',
        $usage_texts('email_campaigns'),
        'id, subject, created_user_id',
        lang('Email Campaigns'),
        function ($row) use ($usage_role, $user) {
            $open = pg_explorer_usage_campaign_open($usage_role, !empty($user['manage_emails']), $row['created_user_id'], $user['id']);

            return array('name' => ((string) $row['subject'] !== '') ? (string) $row['subject'] : ('#' . (int) $row['id']), 'note' => '', 'url' => $open ? ('edit_email_campaign.php?id=' . (int) $row['id']) : '');
        },
        'id');

    // Pages whose settings send visitors or e-mails to this page: a form's
    // next or confirmation page, a cart's next page, a catalog's detail page.
    // The settings live on one table per page type ("<type>_pages", keyed by
    // page_id) and on the page itself; every "<something>_page_id" column
    // is asked, so a column a later upgrade adds is asked too.
    $usage_setting_tables = array('page');

    foreach ((array) db_items("SHOW TABLES") as $usage_row) {
        $usage_table = (string) reset($usage_row);

        if (preg_match('/^[a-z0-9_]+_pages$/', $usage_table)) {
            $usage_setting_tables[] = $usage_table;
        }
    }

    $usage_setting_rows = array();

    foreach ($usage_setting_tables as $usage_table) {
        $usage_pointers = pg_explorer_page_usage_pointer_columns($usage_columns($usage_table));

        if (!$usage_pointers || !in_array('page_id', $usage_columns($usage_table), true)) {
            continue;
        }

        $usage_where = array();

        foreach ($usage_pointers as $usage_pointer) {
            $usage_where[] = $usage_table . '.' . $usage_pointer . " = '" . $usage_page_id . "'";
        }

        $usage_from = ($usage_table === 'page') ? 'page' : ($usage_table . ' INNER JOIN page ON page.page_id = ' . $usage_table . '.page_id');

        foreach ((array) db_items(
            "SELECT page.page_id, page.page_name, page.page_folder, page.page_type
            FROM " . $usage_from . "
            WHERE (" . implode(' OR ', $usage_where) . ")
            LIMIT " . $usage_window) as $usage_row) {
            $usage_setting_rows[(int) $usage_row['page_id']] = $usage_row;
        }
    }

    $usage_setting_rows = pg_geo_sort_by_label($usage_setting_rows, 'page_name');

    $usage_add(lang('Page Settings'), pg_explorer_page_usage_take($usage_setting_rows, function ($row) {
        return true;
    }, $usage_page_item, $usage_cap));

    // Records of other kinds that choose the page by id.
    $usage_records = array();

    if (defined('ECOMMERCE') && ECOMMERCE === true) {
        $usage_records[] = array('products', 'name', lang('Products'), $usage_commerce_item('edit_product.php?id='), '');
        $usage_records[] = array('offers', 'code', lang('Offers'), $usage_commerce_item('edit_offer.php?id='), '');
    }

    // An event is opened by the rule of its own screen, its calendars and
    // its published state included.
    $usage_records[] = array('calendar_events', 'name', lang('Calendar Events'), $usage_event_item, ', published');

    foreach ($usage_records as $usage_record) {
        list($usage_table, $usage_name_column, $usage_label, $usage_record_item, $usage_extra) = $usage_record;

        $usage_pointers = pg_explorer_page_usage_pointer_columns($usage_columns($usage_table));

        if (!$usage_pointers || !in_array($usage_name_column, $usage_columns($usage_table), true)) {
            continue;
        }

        $usage_where = array();

        foreach ($usage_pointers as $usage_pointer) {
            $usage_where[] = $usage_pointer . " = '" . $usage_page_id . "'";
        }

        $usage_add($usage_label, pg_explorer_page_usage_take(
            db_items(
                "SELECT id, " . $usage_name_column . " AS name" . $usage_extra . "
                FROM " . $usage_table . "
                WHERE (" . implode(' OR ', $usage_where) . ")
                ORDER BY " . $usage_name_column . "
                LIMIT " . $usage_window),
            function ($row) {
                return true;
            },
            $usage_record_item,
            $usage_cap));
    }

    // Site settings that choose the page.
    $usage_setting_labels = array(
        'ecommerce_retrieve_order_next_page_id' => lang('Reorder/Retrieve Order Next Page'),
        'ecommerce_reward_program_email_page_id' => lang('Reward Program, Reward Points'),
        'ecommerce_kvkk_page_id' => lang('KVKK Notice Page'),
        'membership_expiration_warning_email_page_id' => lang('Send Expiration Warning E-mail to Members'));

    $usage_setting_columns = $usage_columns('config', array_keys($usage_setting_labels));

    if ($usage_setting_columns) {
        $usage_config = db_item("SELECT " . implode(', ', $usage_setting_columns) . " FROM config LIMIT 1");
        $usage_setting_hits = $usage_config ? pg_explorer_page_usage_setting_hits($usage_config, $usage_setting_labels, $usage_page_id) : array();

        $usage_add(lang('Settings'), array('items' => $usage_setting_hits, 'truncated' => false));
    }

    respond(array(
        'status' => 'success',
        'request' => $type,
        'page' => $usage_name,
        'total' => $usage_total,
        'truncated' => $usage_truncated,
        'groups' => $usage_groups));
}
