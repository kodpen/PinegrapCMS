<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - the panel's search box.
 *
 *   backend_search  pages, files, products, contacts and the rest the user
 *                   may see, plus the screen shortcuts that match the query;
 *                   `types` (optional): only records of these kinds
 *
 * Called by pg_panel_dispatch() (includes/panel/actions.php); see that file
 * for the contract.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_PANEL_ACTIONS')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/panel_screens.php');
// The record kinds this box shares with the Workspace's: their columns, screens
// and scope. Read whether the Workspace is on or not.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');

function pg_panel_backend_search($request, $action)
{
    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    $user = validate_user();

    $search = isset($request['search']) ? trim($request['search']) : '';

    $offset = isset($request['offset']) ? max(0, (int) $request['offset']) : 0;
    // Every call reads the same candidates, best first, whatever the
    // offset: a limit that grew with it let a better match found by a later
    // call jump ahead of rows already shown, so Load More repeated one and
    // never showed the other.
    $per_limit = PG_PANEL_SEARCH_PER_TYPE;
    $results = array();

    // Role helpers
    $role = (int) $user['role']; // 0=admin,1=designer,2=manager,3=user
    $can_design = ($role <= 1);
    $can_manage = ($role <= 2);
    $can_ecommerce = ($role <= 2) || !empty($user['manage_ecommerce']);
    $can_manage_forms = ($role <= 2) || !empty($user['manage_forms']);
    $can_contacts = ($role <= 2) || !empty($user['manage_contacts']);

    // Each chip is offered under the rule of the main-menu entry that opens
    // the same screen (output_menu() in includes/fn/output.php).
    $gate = pg_panel_search_viewer_gates($user);

    // Build quick actions based on role (used for both empty and typed searches)
    $base_url = PATH . SOFTWARE_DIRECTORY;
    $actions = array();

    // Every screen chip listed before the settings ones, in the list's order.
    foreach (pg_panel_search_screens() as $screen) {
        if (!$screen['after_settings'] && $gate[$screen['gate']]) {
            $actions[] = pg_panel_search_screen_action($screen, $base_url);
        }
    }

    // ── Settings and system tools ─────────────────────────────────────────
    // A manager, or a holder of the Workspace settings right, who finds the
    // Workspace categories alone (pg_settings_categories_for()).
    if (!defined('PG_SETTINGS_MENU')) {
        define('PG_SETTINGS_MENU', true);
    }

    include_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');

    $settings_reader = pg_settings_reader($user);

    if ($gate['manage'] || $settings_reader['workspace']) {
        // Every settings section the reader may open, from the one list the
        // hub and the sidebar of the dialog draw from
        // (includes/settings/registry.php).
        // Registering them is what answers "where is that setting": the
        // operator types the thing itself (ssl, waf, cron, kargo) and the
        // settings open on the card holding it instead of on a long page.
        // The keywords are the field names of the section, not just its
        // title, because nobody searches for "Feature Options" when they
        // are looking for the cart.

        // Plain "Settings" opens on the category last used, which may be
        // any of them: the managers' alone. The ones below each name one.
        if ($gate['manage']) {
            $actions[] = array('label' => lang('Settings'), 'icon' => 'bi-gear', 'url' => $base_url . '/' . pg_settings_link(), 'keys' => array('ayar', 'ayarlar', 'setting', 'settings', 'set', 'aya'));
        }

        foreach (pg_settings_categories_for($user, $settings_reader) as $settings_key => $settings_category) {

            $actions[] = array(
                'label' => lang('Settings') . ' - ' . $settings_category['label'],
                'icon'  => $settings_category['icon'],
                'url'   => $base_url . '/' . pg_settings_url($settings_key),
                'keys'  => array_merge(
                    array(mb_strtolower($settings_category['label'], 'UTF-8')),
                    call_user_func_array('array_merge', array_values($settings_category['keywords']))));

            foreach ($settings_category['sections'] as $settings_section_id => $settings_section_label) {

                $actions[] = array(
                    'label' => lang('Settings') . ' - ' . $settings_section_label,
                    'icon'  => $settings_category['icon'],
                    'url'   => $base_url . '/' . pg_settings_url($settings_key) . '#' . $settings_section_id,
                    'keys'  => pg_connections_place_words(
                        '#settings/' . $settings_key . '/' . $settings_section_id,
                        isset($settings_category['keywords'][$settings_section_id])
                            ? $settings_category['keywords'][$settings_section_id]
                            : array()));
            }
        }
        // The System tools screen and every tool on it, from the groups the
        // screen draws (pg_settings_tool_groups()), so each tool keeps the
        // gate it has there. Those screens are the managers'.
        if ($gate['manage']) {
            $actions = array_merge($actions, pg_panel_search_tool_actions(pg_settings_tool_groups($user), $base_url, $actions));
        }
    }

    // The design chips and the help dialog, after the settings ones.
    foreach (pg_panel_search_screens() as $screen) {
        if ($screen['after_settings'] && $gate[$screen['gate']]) {
            $actions[] = pg_panel_search_screen_action($screen, $base_url);
        }
    }

    // Empty search: return only quick actions (no DB query needed)
    if (strlen($search) < 1) {
        echo encode_json(array('status' => 'success', 'results' => array(), 'actions' => $actions, 'has_more' => false));
        exit();
    }

    // Matched as the panel lists match (pg_list_search_where()): on a
    // Turkish panel I, İ, ı and i are one letter, so "yildiz" finds "Yıldız";
    // utf8mb4_unicode_ci alone pairs I with i only.
    $turkish = pg_list_search_turkish_charset();

    $like = pg_list_like_pattern($search);
    $s_exact = escape($search);
    $s_prefix = escape(substr($like, 1));

    // ORDER BY of a type's query: exact name, then starts with, then the
    // rest, the order pg_panel_search_score() ranks them in. $query: the
    // text to rank by when it is not the query as typed.
    $rank = function ($column, $tie, $query = null) use ($s_exact, $s_prefix) {
        if ($query !== null) {
            $s_exact = escape($query);
            $s_prefix = escape(substr(pg_list_like_pattern($query), 1));
        }

        return "ORDER BY CASE WHEN $column = '$s_exact' THEN 0 WHEN $column LIKE '$s_prefix' THEN 1 ELSE 2 END, $tie";
    };

    $score_fn = function ($name, $secondary = '') use ($search) {
        return pg_panel_search_score($name, $search, $secondary);
    };

    // Each type's query keeps to the records its edit screen would open for
    // this viewer (ws_record_search_scope()), so a result never ends on
    // "Access denied" and the per-type cap counts only those.
    $reader = array(
        'id' => (int) $user['id'],
        'role' => $role,
        'folder_ids' => ($role == 3) ? get_folders_that_user_has_access_to($user['id']) : array()
    );

    // The query as the shared kinds match it: spaces typed twice are one, and
    // "#1045" is the number 1045.
    $words = ws_record_search_spaced($search);
    $words = (ws_ref_search_number($words) !== '') ? ws_ref_search_number($words) : $words;

    // The matching records of a kind of ws_record_kinds(), best first.
    // $columns: what the result shows; $where: a narrower condition; $tie: the
    // order of records that match equally well.
    $find = function ($kind, $columns, $where = '', $tie = '') use ($search, $words, $turkish, $reader, $rank, $per_limit) {
        $entry = ws_record_kinds()[$kind]['search'];

        return db_items(
            "SELECT " . $entry['id'] . " AS id, $columns
             FROM " . $entry['from'] . "
             WHERE " . pg_panel_search_record_sql($kind, $search, $turkish) . ws_record_search_scope($kind, $reader) . $where . "
             " . $rank($entry['title'], ($tie !== '') ? $tie : $entry['id'], $words) . "
             LIMIT $per_limit"
        );
    };

    $add = function ($type, $id, $name, $sub, $score, $extra = array ()) use (&$results, $base_url) {
        $results[] = array_merge(array(
            'type' => $type,
            'id' => $id,
            'name' => $name,
            'sub' => $sub,
            'score' => $score,
            'url' => pg_panel_search_address($type, $id, $base_url . '/')
        ), $extra);
    };

    // ── Pages (folders the viewer may edit) ──────────────────────────────
    // Pages, forms and files in the Recycle Bin are left out everywhere
    // below: they are found on the Recycle Bin screen only.
    $rows = $find('page', 'page.page_name AS name, page.page_type AS type');
    foreach ($rows as $r) {
        // The type's name as the page list shows it; the stored code goes
        // along for the result's icon (PAGE_ICONS, backend.src.js).
        $page_type_name = get_page_type_name($r['type']);
        $add('page', $r['id'], $r['name'], ($page_type_name !== null) ? $page_type_name : $r['type'], $score_fn($r['name']), array('page_type' => $r['type']));
    }

    // ── Files (folders the viewer may edit) ──────────────────────────────
    // Design files only for designers and up, and never a document the ERP
    // module keeps: the file window refuses both.
    $rows = $find('file', 'files.name, files.folder AS folder_id, files.design');
    foreach ($rows as $r) {
        $add(
            'file',
            $r['id'],
            $r['name'],
            '',
            $score_fn($r['name']),
            array('folder_id' => (int) $r['folder_id'], 'design' => (bool) $r['design'])
        );
    }

    // ── Menus (designer+, as edit_menu.php) ──────────────────────────────
    if ($can_design) {
        $rows = db_items(
            "SELECT id, name
             FROM menus
             WHERE " . pg_panel_search_match_sql(array('name'), $search, $turkish) . "
             " . $rank('name', 'id') . "
             LIMIT $per_limit"
        );
        foreach ($rows as $r) {
            $add('menu', $r['id'], $r['name'], '', $score_fn($r['name']));
        }
    }

    // ── Calendars (manager+) ──────────────────────────────────────────────
    if ($can_manage) {
        $rows = db_items(
            "SELECT id, name
             FROM calendars
             WHERE " . pg_panel_search_match_sql(array('name'), $search, $turkish) . "
             " . $rank('name', 'id') . "
             LIMIT $per_limit"
        );
        foreach ($rows as $r) {
            $add('calendar', $r['id'], $r['name'], '', $score_fn($r['name']));
        }
    }

    // ── Email campaign profiles (manager+) ────────────────────────────────
    if ($can_manage) {
        $rows = db_items(
            "SELECT id, name
             FROM email_campaign_profiles
             WHERE " . pg_panel_search_match_sql(array('name'), $search, $turkish) . "
             " . $rank('name', 'id') . "
             LIMIT $per_limit"
        );
        foreach ($rows as $r) {
            $add('email_campaign', $r['id'], $r['name'], '', $score_fn($r['name']));
        }
    }

    // ── Forms (manager+ or manage_forms) ──────────────────────────────────
    if ($can_manage_forms) {
        $rows = $find('page', 'page.page_name AS name', ' AND ' . pg_form_page_sql('page'));
        foreach ($rows as $r) {
            $add('form', $r['id'], $r['name'], '', $score_fn($r['name']));
        }
    }

    // ── Users (manager+; only accounts below the viewer's role) ──────────
    if ($can_manage) {
        $rows = $find('user_account', 'user.user_username AS name, user.user_email AS sub');
        foreach ($rows as $r) {
            $add('user', $r['id'], $r['name'], $r['sub'], $score_fn($r['name'], $r['sub']));
        }
    }

    // ── E-commerce (manager+ or manage_ecommerce) ────────────────────────
    if ($can_ecommerce) {
        // Products; not those in the Recycle Bin, which the catalogue lists
        // no longer show either.
        $rows = $find('product', 'products.name, products.short_description, products.image_name');
        foreach ($rows as $r) {
            $add(
                'product',
                $r['id'],
                $r['name'],
                $r['short_description'],
                $score_fn($r['name'], $r['short_description']),
                array('image' => pg_panel_search_picture($r['image_name']))
            );
        }

        // Product groups
        $rows = $find('product_group', 'product_groups.name, product_groups.short_description');
        foreach ($rows as $r) {
            $add('product_group', $r['id'], $r['name'], $r['short_description'], $score_fn($r['name'], $r['short_description']));
        }

        // Offers
        $rows = $find('offer', 'offers.code, offers.description');
        foreach ($rows as $r) {
            $add(
                'offer',
                $r['id'],
                $r['code'],
                $r['description'],
                $score_fn($r['code'], $r['description'])
            );
        }

        // Orders: the customer is the contact, else who was billed (an
        // order placed without an account).
        $rows = $find(
            'order',
            "orders.order_number,
             COALESCE(NULLIF(TRIM(" . ws_record_name_sql('contacts.first_name', 'contacts.last_name') . "), ''),
                 NULLIF(TRIM(" . ws_record_name_sql('orders.billing_first_name', 'orders.billing_last_name') . "), ''),
                 orders.billing_company) AS customer",
            '',
            'orders.order_date DESC, orders.id'
        );
        foreach ($rows as $r) {
            $add(
                'order',
                $r['id'],
                '#' . $r['order_number'],
                $r['customer'],
                pg_panel_search_score($r['order_number'], $words, $r['customer'])
            );
        }
    }

    // ── Design: styles + design files (designer+) ────────────────────────
    if ($can_design) {
        $rows = db_items(
            "SELECT style_id AS id, style_name AS name, style_type AS style_type
             FROM style
             WHERE " . pg_panel_search_match_sql(array('style_name'), $search, $turkish) . "
             " . $rank('style_name', 'style_id') . "
             LIMIT $per_limit"
        );
        foreach ($rows as $r) {
            // Only the two edit screens that exist; else the style list.
            $style_url = in_array($r['style_type'], array('system', 'custom'), true)
                ? '/edit_' . $r['style_type'] . '_style.php?id=' . (int) $r['id']
                : '/view_styles.php';
            $add('style', $r['id'], $r['name'], '', $score_fn($r['name']), array('url' => $base_url . $style_url));
        }
    }

    // ── Contacts / Rehber (manager+ or manage_contacts) ──────────────────
    if ($can_contacts) {
        // The picture's file is read apart, as the join is this box's alone.
        $rows = $find(
            'contact',
            'TRIM(' . ws_record_name_sql('contacts.first_name', 'contacts.last_name') . ") AS name,
             COALESCE(NULLIF(contacts.email_address,''), NULLIF(contacts.company,'')) AS sub,
             (SELECT files.name FROM files WHERE files.id = contacts.file_id AND contacts.file_id > 0) AS file_name,
             contacts.image"
        );
        foreach ($rows as $r) {
            $name = $r['name'] ?: lang('Unknown');
            $add(
                'contact',
                $r['id'],
                $name,
                $r['sub'],
                pg_panel_search_score($r['name'], $words, $r['sub']),
                array('image' => pg_panel_search_picture($r['file_name'], $r['image']))
            );
        }
    }

    // ── Regions (designer+) ───────────────────────────────────────────────
    if ($can_design) {
        $rows = db_items(
            "SELECT cregion_id AS id, cregion_name AS name
             FROM cregion
             WHERE cregion_designer_type = 'no'
               AND " . pg_panel_search_match_sql(array('cregion_name'), $search, $turkish) . "
             " . $rank('cregion_name', 'cregion_id') . "
             LIMIT $per_limit"
        );
        foreach ($rows as $r) {
            $add('common_region', $r['id'], $r['name'], '', $score_fn($r['name']));
        }

        $rows = db_items(
            "SELECT cregion_id AS id, cregion_name AS name
             FROM cregion
             WHERE cregion_designer_type = 'yes'
               AND " . pg_panel_search_match_sql(array('cregion_name'), $search, $turkish) . "
             " . $rank('cregion_name', 'cregion_id') . "
             LIMIT $per_limit"
        );
        foreach ($rows as $r) {
            $add('design_region', $r['id'], $r['name'], '', $score_fn($r['name']));
        }

        $rows = db_items(
            "SELECT id, name
             FROM login_regions
             WHERE " . pg_panel_search_match_sql(array('name'), $search, $turkish) . "
             " . $rank('name', 'id') . "
             LIMIT $per_limit"
        );
        foreach ($rows as $r) {
            $add('login_region', $r['id'], $r['name'], '', $score_fn($r['name']));
        }
    }

    // ── Short links (manager+) ────────────────────────────────────────────
    if ($can_manage) {
        $rows = db_items(
            "SELECT id, name, destination_type
             FROM short_links
             WHERE " . pg_panel_search_match_sql(array('name'), $search, $turkish) . " AND name <> ''
             " . $rank('name', 'id') . "
             LIMIT $per_limit"
        );
        foreach ($rows as $r) {
            $add('short_link', $r['id'], $r['name'], $r['destination_type'], $score_fn($r['name']));
        }
    }

    // ── Bookings (the agenda's viewers: roles 0-2, a role-3 staff member
    //    their own) by the customer, the service or the number ───────────
    if (pg_booking_ready()) {
        $rows = $find('booking', 'bookings.name, bookings.email, bookings.start_at', '', 'bookings.start_at DESC, bookings.id');

        foreach ($rows as $r) {
            $sub = pg_booking_agenda_time($r['start_at'], true) . (((string) $r['email'] !== '') ? ' · ' . $r['email'] : '');
            $add('booking', $r['id'], $r['name'], $sub, $score_fn($r['name'], $r['email']));
        }
    }

    $page = pg_panel_search_page(pg_panel_search_of_types($results, pg_panel_search_asked_types($request)), $offset, 20);

    echo encode_json(array('status' => 'success', 'results' => $page['results'], 'actions' => $actions, 'has_more' => $page['has_more']));
    exit();
}

// The WHERE condition of one record type: the query found in any of
// $columns under the panel lists' rule (pg_list_search_where(), one word:
// the query as it is typed), its values written in as escaped literals for
// db_items(). $columns are SQL expressions of this file, never a request's.
// $turkish: the connection charset when I and ı fold (Turkish panel), ''
// when not, null to ask pg_list_search_turkish_charset().
function pg_panel_search_match_sql($columns, $search, $turkish = null)
{
    $where = pg_list_search_where(array((string) $search), $columns, array(), $turkish);
    $params = $where['params'];
    $i = 0;

    return preg_replace_callback('/\?/', function () use ($params, &$i) {
        return "'" . escape((string) $params[$i++]) . "'";
    }, $where['sql']);
}

// The WHERE condition of a kind of ws_record_kinds(): the columns the
// Workspace's search asks too, under the panel lists' match.
function pg_panel_search_record_sql($kind, $search, $turkish = null)
{
    return ws_record_search_where($kind, $search, function ($names, $exact, $words) use ($turkish) {
        return pg_panel_search_match_sql(array_merge($names, $exact), $words, $turkish);
    });
}

// The address a result of a kind opens: the shared kinds' from
// ws_record_kinds(), a form being found by its page, the panel's own kinds'
// from here. '' for a kind that has none (a style brings its own).
function pg_panel_search_address($type, $id, $base)
{
    $shared = array('form' => 'page', 'user' => 'user_account');
    $own = array(
        'menu'           => 'edit_menu.php',
        'calendar'       => 'edit_calendar.php',
        'email_campaign' => 'edit_email_campaign_profile.php',
        'common_region'  => 'edit_common_region.php',
        'design_region'  => 'edit_designer_region.php',
        'login_region'   => 'edit_login_region.php',
        'short_link'     => 'edit_short_link.php'
    );

    if (isset($own[$type])) {
        return $base . $own[$type] . '?id=' . (int) $id;
    }

    return ws_record_address($shared[$type] ?? $type, $id, $base);
}

// The whole address of a result's picture, or null when it has none: a file
// name after the site's path, else a contact's picture kept as an address
// (contacts.image: an Unsplash pick as it is, an older bare file name after
// the path, pg_contact_image_address()).
function pg_panel_search_picture($file_name, $address = '')
{
    if ((string) $file_name !== '') {
        return PATH . encode_url_path((string) $file_name);
    }

    $address = pg_contact_image_address($address);

    return ($address !== '') ? $address : null;
}

// Results read per type on every call, Load More or not.
if (!defined('PG_PANEL_SEARCH_PER_TYPE')) {
    define('PG_PANEL_SEARCH_PER_TYPE', 100);
}

// The kinds of record the search reads, in the order that breaks a tie.
function pg_panel_search_types()
{
    return array(
        'page', 'file', 'menu', 'calendar', 'email_campaign', 'form', 'user',
        'product', 'product_group', 'offer', 'order', 'style', 'contact',
        'common_region', 'design_region', 'login_region', 'short_link',
        'booking'
    );
}

// The kinds a request names in `types`, or null when it names none and every
// kind is meant. A kind the search does not know is left out, so a list of
// unknown kinds alone finds nothing.
function pg_panel_search_asked_types($request)
{
    if (!isset($request['types'])) {
        return null;
    }

    $asked = is_array($request['types']) ? $request['types'] : array();

    return array_values(array_filter(pg_panel_search_types(), function ($type) use ($asked) {
        return in_array($type, $asked, true);
    }));
}

// The results of $types, all of them for null. It only takes away from what
// the viewer's own rights let each query read.
function pg_panel_search_of_types($results, $types)
{
    if ($types === null) {
        return $results;
    }

    return array_values(array_filter($results, function ($result) use ($types) {
        return in_array($result['type'], $types, true);
    }));
}

// One page of the merged results, $limit long from $offset, and whether
// more follow. Each result has one fixed place (pg_panel_search_compare()),
// so pages asked for at two offsets never share a result and together are
// the best results.
function pg_panel_search_page($results, $offset, $limit)
{
    usort($results, 'pg_panel_search_compare');
    return array(
        'results'  => array_slice($results, $offset, $limit),
        'has_more' => count($results) > $offset + $limit
    );
}

// Order of two results: score high to low, then the type's place in
// pg_panel_search_types(), then id low to high. usort() is not stable before PHP 8.0,
// so equal scores need the full tie-break to keep their place between calls.
function pg_panel_search_compare($a, $b)
{
    static $types = null;
    if ($types === null) {
        $types = pg_panel_search_types();
    }
    if ($a['score'] != $b['score']) {
        return $a['score'] < $b['score'] ? 1 : -1;
    }
    $rank_a = array_search($a['type'], $types, true);
    $rank_b = array_search($b['type'], $types, true);
    $rank_a = $rank_a === false ? count($types) : $rank_a;
    $rank_b = $rank_b === false ? count($types) : $rank_b;
    if ($rank_a !== $rank_b) {
        return $rank_a < $rank_b ? -1 : 1;
    }
    if ($a['type'] !== $b['type']) {
        return strcmp($a['type'], $b['type']);
    }
    return (int) $a['id'] - (int) $b['id'];
}

// Relevance score of one result: exact=100, starts-with=60, contains=30, plus
// 15 when the secondary text contains the query. Both sides are folded with
// fold_keyword_for_matching() (I, İ and ı read as i, marks removed): the
// database, being utf8mb4_unicode_ci, finds "Çerez" for "cerez", and a
// mark read as another letter scored the exact record 0, below every
// weaker match. mb_strtolower() alone turned İ into i + U+0307.
function pg_panel_search_score($name, $query, $secondary = '')
{
    $n = fold_keyword_for_matching((string) ($name ?? ''));
    $q = fold_keyword_for_matching((string) $query);
    $sc = fold_keyword_for_matching((string) ($secondary ?? ''));
    $score = 0;
    if ($q === '')
        return $score;
    if ($n === $q)
        $score += 100;
    elseif (mb_strpos($n, $q) === 0)
        $score += 60;
    elseif (mb_strpos($n, $q) !== false)
        $score += 30;
    if ($sc !== '' && mb_strpos($sc, $q) !== false)
        $score += 15;
    return $score;
}

// Palette rows for the System tools screen and each of its tools, from
// pg_settings_tool_groups(), found by the names of the outside services a
// tool holds too (pg_connections_place_words()). A tool that asks first (a confirm) opens the
// screen, where the question is asked: the palette follows its row without
// one. A screen the palette already lists ($actions) is not repeated. No
// tool, no row, not even the screen's.
function pg_panel_search_tool_actions($groups, $base_url, $actions)
{
    $keys = pg_settings_tool_keys();
    $screen_url = $base_url . '/system_tools.php';

    $listed = array();

    foreach ((array) $actions as $action) {
        $listed[$action['url']] = true;
    }

    $rows = array();

    foreach ((array) $groups as $group) {

        foreach ($group['items'] as $item) {

            $script = strtok($item['url'], '?#');
            $url = isset($item['confirm']) ? $screen_url : $base_url . '/' . $item['url'];

            if (isset($listed[$url]) && !isset($item['confirm'])) {
                continue;
            }

            $listed[$url] = true;

            $rows[] = array(
                'label' => $item['label'],
                'icon'  => $item['icon'],
                'url'   => $url,
                'keys'  => pg_connections_place_words($script, array_merge(
                    array(mb_strtolower($item['label'], 'UTF-8')),
                    isset($keys[$script]) ? $keys[$script] : array())),
            );
        }
    }

    if (count($rows) === 0) {
        return array();
    }

    array_unshift($rows, array(
        'label' => lang('System tools'),
        'icon'  => 'bi-tools',
        'url'   => $screen_url,
        'keys'  => $keys['system_tools.php'],
    ));

    return $rows;
}
