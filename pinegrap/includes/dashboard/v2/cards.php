<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's card list: the cards a layout may hold, each
 * with its title, icon, category, default width and period, the gate that
 * decides who may see it, and whether its card function is built yet. The
 * page, the gallery and the layout save all read this one list.
 *
 * Card ids are strings and permanent (layouts store them); they never take a
 * widget number, which stays the old dashboard's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * The categories in gallery order.
 *
 * @return array key => title
 */
function pg_dashboard_v2_categories()
{
    return array(
        'general'  => lang('General'),
        'content'  => lang('Content'),
        'visitors' => lang('Visitors'),
        'security' => lang('Security'),
        'team'     => lang('Team'),
        'shop'     => lang('Ecommerce'),
        'system'   => lang('System'),
    );
}

/**
 * The periods a card with a period cycles through; a layout stores the index.
 *
 * @return array index => title
 */
function pg_dashboard_v2_periods()
{
    return array(
        0 => lang('Today'),
        1 => lang('Last 7 Days'),
        2 => lang('Last 30 Days'),
    );
}

/**
 * The period names of one card: the common ones, but for a card whose
 * periods cover other days. Google Search counts back from the last day
 * Google gave figures for (two or three days ago) and its longest span is
 * Search Console's 28 days, so "Today" and "Last 30 Days" misnamed them.
 *
 * @param string $id
 * @return array index => name
 */
function pg_dashboard_v2_card_periods($id)
{
    if ($id === 'gsearch') {
        return array(
            0 => lang('Latest day'),
            1 => lang('Last 7 Days'),
            2 => lang('Last 28 Days'),
        );
    }

    return pg_dashboard_v2_periods();
}

/**
 * The cards, in the gallery's order.
 *
 * width:  S narrow (one track), M medium (two), L full (every track).
 * period: index into pg_dashboard_v2_periods(), null for a card without one.
 * compare: the card reads the compare it is asked for (the period before,
 *         last year or off), so its settings offer the Compare row.
 * gate:   a key of pg_dashboard_v2_gate().
 * built:  its card function exists; a card not built yet is neither drawn
 *         nor offered.
 *
 * @return array id => array(title, icon, category, width, period, compare,
 *               gate, built)
 */
function pg_dashboard_v2_cards()
{
    // The cards whose function exists.
    $built = array('visitors', 'engagement', 'gsearch', 'ga', 'content', 'comments', 'files', 'activity', 'firewall', 'team', 'mytasks', 'waiting', 'week', 'calendars', 'queue', 'pipeline', 'goals', 'notes', 'flows');
    $built = array_merge($built, array('shop', 'salesmap', 'orders', 'offers', 'fx', 'ops', 'recovery'));
    $built[] = 'ai';
    $built = array_merge($built, array('pins', 'perf'));
    $built[] = 'visitmap';
    $built[] = 'mail';
    $built[] = 'packing';
    $built[] = 'launch';
    $built = array_merge($built, array('firstweek', 'starthere'));
    $built = array_merge($built, array('sitesearch', 'notfound'));
    $built = array_merge($built, array('seo', 'forms'));
    $built = array_merge($built, array('customers', 'markets'));
    $built = array_merge($built, array('bookings', 'chats'));
    $built[] = 'moves';

    $card = function ($title, $icon, $category, $width, $period, $gate) {
        return array(
            'title'    => $title,
            'icon'     => $icon,
            'category' => $category,
            'width'    => $width,
            'period'   => $period,
            'compare'  => false,
            'gate'     => $gate,
            'built'    => false,
        );
    };

    $cards = array(

        // General
        'launch'     => $card(lang('Set up your site'), 'bi-rocket-takeoff', 'general', 'L', null, 'launch'),
        'firstweek'  => $card(lang('First week'), 'bi-calendar-week', 'general', 'M', null, 'firstweek'),
        'starthere'  => $card(lang('Start here'), 'bi-signpost-split', 'general', 'M', null, 'starthere'),
        'ai'         => $card(lang('Assistant'), 'bi-stars', 'general', 'M', null, 'workspace'),
        'goals'      => $card(lang('My goals'), 'bi-bullseye', 'general', 'S', null, 'goals'),
        'pipeline'   => $card(lang('Work line'), 'bi-funnel', 'general', 'L', 2, 'pipeline'),
        'queue'      => $card(lang('Next up'), 'bi-list-ol', 'general', 'M', null, 'all'),
        'activity'   => $card(lang('Activity'), 'bi-activity', 'general', 'S', null, 'all'),
        'flows'      => $card(lang('Automation flows'), 'bi-diagram-3', 'general', 'S', null, 'flows'),
        'pins'       => $card(lang('Pinned'), 'bi-pin-angle', 'general', 'S', null, 'all'),
        'notes'      => $card(lang('My notes'), 'bi-journal-text', 'general', 'S', null, 'notes'),
        'mail'       => $card(lang('Incoming e-mail'), 'bi-envelope', 'general', 'S', null, 'mail'),
        // Content
        'content'    => $card(lang('Content and design'), 'bi-layout-text-window', 'content', 'M', null, 'files'),
        'comments'   => $card(lang('Comment Moderation'), 'bi-chat-square-quote', 'content', 'S', null, 'files'),
        'files'      => $card(lang('File Management'), 'bi-hdd-stack', 'content', 'S', null, 'files'),
        'seo'        => $card(lang('SEO health'), 'bi-clipboard2-pulse', 'content', 'S', null, 'seo'),
        'forms'      => $card(lang('Form submissions'), 'bi-ui-checks', 'content', 'S', 1, 'submitted_forms'),
        // Visitors
        'visitors'   => $card(lang('Visitor Summaries'), 'bi-graph-up', 'visitors', 'M', 0, 'visitors'),
        'moves'      => $card(lang('Content moves'), 'bi-arrow-down-up', 'visitors', 'S', null, 'visitors'),
        'visitmap'   => $card(lang('Visitor map'), 'bi-geo-alt', 'visitors', 'S', 2, 'visitors'),
        'engagement' => $card(lang('Online Engagement'), 'bi-broadcast-pin', 'visitors', 'S', null, 'staff'),
        'gsearch'    => $card(lang('Google Search'), 'bi-google', 'visitors', 'S', 1, 'gsearch'),
        'ga'         => $card(lang('Google Analytics'), 'bi-bar-chart-line', 'visitors', 'M', null, 'ga'),
        'sitesearch' => $card(lang('Site search'), 'bi-search', 'visitors', 'S', 1, 'sitesearch'),
        'notfound'   => $card(lang('Not found (404)'), 'bi-sign-dead-end', 'visitors', 'S', null, 'notfound'),
        'chats'      => $card(lang('Site chat'), 'bi-chat-dots', 'visitors', 'S', null, 'chats'),
        // Security
        'firewall'   => $card(lang('Firewall'), 'bi-shield-check', 'security', 'S', 0, 'staff'),
        // Team
        'team'       => $card(lang('Team Pulse'), 'bi-people', 'team', 'S', null, 'team'),
        'mytasks'    => $card(lang('My Tasks'), 'bi-list-check', 'team', 'S', null, 'workspace'),
        'waiting'    => $card(lang('Waiting on Me'), 'bi-hourglass-split', 'team', 'S', null, 'workspace'),
        'week'       => $card(lang('My Week'), 'bi-calendar-week', 'team', 'S', null, 'workspace'),
        'calendars'  => $card(lang('Calendars'), 'bi-calendar3', 'team', 'S', null, 'calendars'),
        'bookings'   => $card(lang('Bookings'), 'bi-calendar-check', 'team', 'S', null, 'bookings'),
        // Ecommerce
        'shop'       => $card(lang('Ecommerce Summary'), 'bi-cash-stack', 'shop', 'M', 2, 'shop_summary'),
        'salesmap'   => $card(lang('Sales Map'), 'bi-map', 'shop', 'M', null, 'shop_reports'),
        'ops'        => $card(lang('Operations Desk'), 'bi-clipboard-check', 'shop', 'M', null, 'shop'),
        'orders'     => $card(lang('Orders'), 'bi-cart4', 'shop', 'S', null, 'shop'),
        'offers'     => $card(lang('Offers'), 'bi-tag', 'shop', 'S', null, 'shop'),
        'recovery'   => $card(lang('Recovered carts'), 'bi-cart-check', 'shop', 'S', 2, 'shop_summary'),
        'fx'         => $card(lang('Exchange rates'), 'bi-currency-exchange', 'shop', 'S', null, 'shop'),
        'packing'    => $card(lang('Packing'), 'bi-box-seam', 'shop', 'M', null, 'shop'),
        'customers'  => $card(lang('Customers'), 'bi-person-hearts', 'shop', 'M', null, 'customers'),
        'markets'    => $card(lang('Marketplaces'), 'bi-shop', 'shop', 'S', null, 'markets'),
        // System
        'perf'       => $card(lang('Performance'), 'bi-speedometer2', 'system', 'S', null, 'perf'),
        'subs'       => $card(lang('Subscriptions'), 'bi-patch-check', 'system', 'S', null, 'designer'),
    );

    foreach ($built as $id) {
        $cards[$id]['built'] = true;
    }

    // Firewall, Google Search and the visitor map have a period but no
    // comparison to switch: Google Search always sets its figures against
    // the period before.
    foreach (array('pipeline', 'visitors', 'shop', 'recovery') as $id) {
        $cards[$id]['compare'] = true;
    }

    return $cards;
}

/**
 * The cards that stand for a main menu row, and that row's menu_icon name
 * (output_menu()): their head draws the row's drawing (pg_menu_icon_cite())
 * in place of the bi icon of pg_dashboard_v2_cards().
 *
 * @return array card id => menu_icon name
 */
function pg_dashboard_v2_card_menu_icons()
{
    return array(
        'flows'     => 'flows',
        'notes'     => 'notes',
        'mail'      => 'mail',
        'files'     => 'folders',
        'calendars' => 'calendars',
        'orders'    => 'orders',
        'offers'    => 'offers',
    );
}

/**
 * The cards drawn again at the session's refresh time (their content moves
 * minute to minute), and the slow ones asked for on their own beside the
 * batch so they do not hold the others back.
 *
 * @return array refresh => ids, solo => ids
 */
function pg_dashboard_v2_card_timing()
{
    return array(
        'refresh' => array('engagement', 'firewall', 'visitors', 'mail', 'chats'),
        'solo'    => array('gsearch', 'ga', 'flows'),
    );
}

/**
 * The named parts a card may hold, each switched on or off by the person in
 * the card's settings under "Parts". A part off is neither read nor sent.
 *
 * label:   what the settings' check says.
 * default: 1 on from the start, 0 off; a layout stores only what a person
 *          changed, so a default changed later reaches everyone else.
 * every:   on a timed refresh, the seconds between two reads of the part
 *          (0 for every refresh); the page keeps the last answer between.
 *
 * @return array card id => part key => array(label, default, every)
 */
function pg_dashboard_v2_card_parts()
{
    return array(
        'engagement' => array(
            // The users table has no index on user_online_timestamp: the
            // read sorts it, so it runs at most once a minute.
            'people' => array('label' => lang('Users'), 'default' => 1, 'every' => 60),
        ),
        'shop' => array(
            'stock' => array('label' => lang('Stock'), 'default' => 1, 'every' => 0),
        ),
        'files' => array(
            'optimize' => array('label' => lang('Needs optimizing'), 'default' => 0, 'every' => 0),
        ),
        'ga' => array(
            'pages' => array('label' => lang('Top pages'), 'default' => 0, 'every' => 0),
        ),
        'team' => array(
            'overloaded' => array('label' => lang('Overloaded'), 'default' => 0, 'every' => 0),
        ),
    );
}

/**
 * The parts a layout entry stores, cleaned: only that card's keys, each 0 or
 * 1; anything else is left out, so a key not sent follows the default. Pure.
 *
 * @param string $id
 * @param mixed  $sent
 * @return array key => 0|1
 */
function pg_dashboard_v2_parts_clean($id, $sent)
{
    $parts = pg_dashboard_v2_card_parts();
    $out = array();

    if (!isset($parts[$id]) || !is_array($sent)) {
        return $out;
    }

    foreach (array_keys($parts[$id]) as $key) {
        if (isset($sent[$key]) && in_array($sent[$key], array(0, 1), true)) {
            $out[$key] = $sent[$key];
        }
    }

    return $out;
}

/**
 * Every part of a card as on or off: the stored value, else the default.
 * Pure.
 *
 * @param string $id
 * @param mixed  $stored
 * @return array key => bool
 */
function pg_dashboard_v2_parts_on($id, $stored)
{
    $parts = pg_dashboard_v2_card_parts();
    $clean = pg_dashboard_v2_parts_clean($id, $stored);
    $out = array();

    foreach ((isset($parts[$id]) ? $parts[$id] : array()) as $key => $part) {
        $out[$key] = isset($clean[$key]) ? ($clean[$key] === 1) : ((int) $part['default'] === 1);
    }

    return $out;
}

/**
 * A card's parts as the page's configuration lists them, in order.
 *
 * @param string $id
 * @return array[] key, label, default, every
 */
function pg_dashboard_v2_parts_config($id)
{
    $parts = pg_dashboard_v2_card_parts();
    $out = array();

    foreach ((isset($parts[$id]) ? $parts[$id] : array()) as $key => $part) {
        $out[] = array('key' => $key, 'label' => $part['label'], 'default' => (int) $part['default'], 'every' => (int) $part['every']);
    }

    return $out;
}

/**
 * The gate keys a card may name.
 *
 * @return string[]
 */
function pg_dashboard_v2_gates()
{
    return array('all', 'staff', 'designer', 'files', 'visitors', 'gsearch', 'ga', 'workspace', 'team', 'notes', 'calendars', 'shop', 'shop_summary', 'shop_reports', 'perf', 'flows', 'mail', 'launch', 'firstweek', 'starthere', 'sitesearch', 'notfound', 'seo', 'submitted_forms', 'customers', 'markets', 'bookings', 'chats', 'goals', 'pipeline');
}

/**
 * May the person see the Site search card: whoever may open the Visitors
 * overview, while site_search_daily is there (pg_site_search_stats_ready()),
 * without which its Site Search section draws nothing. Pure.
 *
 * @param bool $visitors the Visitors screen's access (role < 3 or manage_visitors)
 * @param bool $ready    pg_site_search_stats_ready()
 * @return bool
 */
function pg_dashboard_v2_sitesearch_gate($visitors, $ready)
{
    return (bool) $visitors && (bool) $ready;
}

/**
 * May the person see the Not found (404) card: whoever may open the 404 log
 * (view_not_found_log.php: managers and up, role < 3), while not_found_log
 * is there (pg_not_found_log_ready()), without which the screen only asks
 * for the upgrade. Pure.
 *
 * @param int  $role
 * @param bool $ready pg_not_found_log_ready()
 * @return bool
 */
function pg_dashboard_v2_notfound_gate($role, $ready)
{
    return ((int) $role < 3) && (bool) $ready;
}

/**
 * May the person see the SEO health card: staff (role < 3), who see the
 * Pages screen's SEO summary it repeats, while the SEO columns are there
 * (pg_seo_schema_ready()). A user (role 3) never: their Pages list is cut to
 * their folders, so a site-wide count would tell of pages they cannot open.
 * Pure.
 *
 * @param int  $role
 * @param bool $ready pg_seo_schema_ready()
 * @return bool
 */
function pg_dashboard_v2_seo_gate($role, $ready)
{
    return ((int) $role < 3) && (bool) $ready;
}

/**
 * May the person see the Form submissions card: whoever may open Submitted
 * Forms (validate_forms_access(): role < 3, or a user who manages forms),
 * while the Forms module is on. A user's card counts their folders' forms
 * only, as the list does. Pure.
 *
 * @param int  $role
 * @param bool $manage_forms the user row's manage_forms
 * @param bool $module       FORMS is on
 * @return bool
 */
function pg_dashboard_v2_forms_gate($role, $manage_forms, $module)
{
    return (bool) $module && (((int) $role < 3) || (bool) $manage_forms);
}

/**
 * May the person see the Customers card: whoever may open the Customers
 * Report (validate_ecommerce_report_access(): role < 3, or a user with the
 * commerce reports right), while commerce is on. Pure.
 *
 * @param int  $role
 * @param bool $reports the user row's manage_ecommerce_reports
 * @param bool $shop    ECOMMERCE is on
 * @return bool
 */
function pg_dashboard_v2_customers_gate($role, $reports, $shop)
{
    return (bool) $shop && (((int) $role < 3) || (bool) $reports);
}

/**
 * May the person see the Marketplaces card: whoever may open the
 * Marketplaces screen (manager and above, validate_area_access() 'manager'),
 * while commerce is on and at least one account is connected. Pure.
 *
 * @param int  $role
 * @param bool $shop     ECOMMERCE is on
 * @param int  $accounts how many marketplace accounts there are (0 before the tables)
 * @return bool
 */
function pg_dashboard_v2_markets_gate($role, $shop, $accounts)
{
    return (bool) $shop && ((int) $role < 3) && ((int) $accounts > 0);
}

/**
 * May the person see the Bookings card: whoever the agenda opens to
 * (pg_booking_agenda_user_scope() not false: roles 0-2, a role-3 staff
 * member), while the Calendars module is on, the booking tables are there
 * and at least one service exists, as the menu offers Bookings. Pure.
 *
 * @param bool           $module   CALENDARS is on
 * @param bool           $ready    pg_booking_ready()
 * @param int            $services how many booking services there are
 * @param int|null|false $scope    pg_booking_agenda_user_scope()
 * @return bool
 */
function pg_dashboard_v2_bookings_gate($module, $ready, $services, $scope)
{
    return (bool) $module && (bool) $ready && ((int) $services > 0) && ($scope !== false);
}

/**
 * May the person see the Site chat card: while site chat is on
 * (pg_chat_site_enabled(): the chat, its site switch and an operator). The
 * card lists only the chats the person's own chat list holds. Pure.
 *
 * @param bool $site_chat pg_chat_site_enabled()
 * @return bool
 */
function pg_dashboard_v2_chats_gate($site_chat)
{
    return (bool) $site_chat;
}

/**
 * May the person see the Incoming e-mail card: whoever may open the tab of
 * Communication (pg_messages_mail_visible(): mail is on and a mailbox
 * writes where they read), while the unread marks' table is there, without
 * which the screen refuses. The card lists what the tab lists, so it stands
 * behind the tab's own gate. Pure.
 *
 * @param bool $visible pg_messages_mail_visible()
 * @param bool $ready   ws_mail_reads_ready()
 * @return bool
 */
function pg_dashboard_v2_mail_gate($visible, $ready)
{
    return (bool) $visible && (bool) $ready;
}

/**
 * May the person see the set-up card: an administrator (role 0), while the
 * card was not closed (Hide set-up, or every step done). Pure.
 *
 * @param int  $role
 * @param bool $closed
 * @return bool
 */
function pg_dashboard_v2_launch_gate($role, $closed)
{
    return ((int) $role === 0) && !$closed;
}

/**
 * May the person see the "First week" card: an administrator (role 0)
 * during the seven days after going live (pg_launch_journey_first_week()).
 * Pure.
 *
 * @param int  $role
 * @param bool $open
 * @return bool
 */
function pg_dashboard_v2_firstweek_gate($role, $open)
{
    return ((int) $role === 0) && (bool) $open;
}

/**
 * May the person see the "Start here" card: a team member (Designer,
 * Manager or User) whose account is new (pg_launch_journey_is_new()) and
 * who has not hidden it. Pure.
 *
 * @param int  $role
 * @param bool $hidden PG_LAUNCH_JOURNEY_PATH_KEY is in their tours_seen
 * @param bool $new
 * @return bool
 */
function pg_dashboard_v2_starthere_gate($role, $hidden, $new)
{
    return ((int) $role >= 1) && ((int) $role <= 3) && !$hidden && (bool) $new;
}

/**
 * The drawn layout with the launch journey's cards first while the person
 * may see them and they are not in the layout: the set-up card and the
 * "First week" card come to an administrator, "Start here" to a new team
 * member, by themselves, whatever layout or preset they keep. Pure.
 *
 * @param array|null $stored  the layout's cards list, null when every card is drawn
 * @param array      $visible id => card
 * @return array|null
 */
function pg_dashboard_v2_launch_first($stored, $visible)
{
    if (!is_array($stored)) {
        return $stored;
    }

    $kept = array();
    foreach ($stored as $entry) {
        if (is_array($entry) && isset($entry['id'])) {
            $kept[(string) $entry['id']] = true;
        }
    }

    $first = array();
    foreach (array('launch' => 'L', 'firstweek' => 'M', 'starthere' => 'M') as $id => $width) {
        if (isset($visible[$id]) && !isset($kept[$id])) {
            $first[] = array('id' => $id, 'w' => $width);
        }
    }

    return array_merge($first, $stored);
}

/**
 * May the person keep notes in My Notes: a member of the team (the rights
 * pg_dashboard_workspace_rights() returns, null outside the team) while the
 * notes' tables are there. The notes card adds to My Notes and lists it, so
 * it stands behind this. Pure.
 *
 * @param array|null $rights
 * @param bool       $ready  ws_notes_ready()
 * @return bool
 */
function pg_dashboard_v2_notes_gate($rights, $ready)
{
    return is_array($rights) && !empty($rights['member']) && (bool) $ready;
}

/**
 * May the person see a card behind this gate? The rules are the old
 * dashboard's `show` rules for the widget each card grows from, so a person
 * sees the same things on both dashboards. An unknown gate is closed.
 *
 * @param string $gate a key of pg_dashboard_v2_gates()
 * @param array  $user the row validate_user() returned
 * @return bool
 */
function pg_dashboard_v2_gate($gate, $user)
{
    $role = (int) $user['role'];
    $visitors = ($role < 3) || !empty($user['manage_visitors']);
    $shop = (defined('ECOMMERCE') && (ECOMMERCE === true));

    switch ((string) $gate) {
        case 'all':
            return true;
        case 'staff':
            return $role < 3;
        case 'designer':
            return $role < 2;
        case 'files':
            return ($role < 3) || no_acl_check($user['id']);
        case 'visitors':
            return $visitors;
        case 'gsearch':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/search_console.php');
            return $visitors && pg_gsc_linked();
        case 'ga':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/google_analytics.php');
            return $visitors && pg_ga_linked();
        case 'workspace':
        case 'team':
            require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
            $rights = pg_dashboard_workspace_rights($user, 'dashboard');
            if ($rights === null) {
                return false;
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');
            return ($gate === 'workspace') || !empty($rights['board']) || !empty(ws_led_people($rights['id']));
        case 'notes':
            require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
            $rights = pg_dashboard_workspace_rights($user, 'dashboard');
            return pg_dashboard_v2_notes_gate($rights, ($rights !== null) && function_exists('ws_notes_ready') && ws_notes_ready());
        case 'calendars':
            return defined('CALENDARS') && (CALENDARS === true) && (validate_calendars_access($user, true) != false);
        case 'shop':
            return $shop && (($role < 3) || !empty($user['manage_ecommerce']));
        case 'shop_summary':
            return $shop && (($role < 3) || (defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE) || (defined('USER_MANAGE_ECOMMERCE_REPORTS') && USER_MANAGE_ECOMMERCE_REPORTS));
        case 'shop_reports':
            return $shop && defined('USER_MANAGE_ECOMMERCE_REPORTS') && USER_MANAGE_ECOMMERCE_REPORTS;
        case 'perf':
            return ($role < 3) && ((!defined('PERF_MONITOR_ENABLED')) || PERF_MONITOR_ENABLED);
        case 'flows':
            // What the Flows screen asks, with the Workspace on or off.
            return pg_flows_user_may($user);
        case 'launch':
            // The set-up card is for administrators, while it was not closed.
            return pg_dashboard_v2_launch_gate($role, pg_launch_journey_stored()['closed']);
        case 'firstweek':
            return pg_dashboard_v2_firstweek_gate($role, pg_launch_journey_first_week(pg_launch_journey_stored()['live_at'], time())['open']);
        case 'starthere':
            // The cheap answers first: the stored marks are on the user row.
            return pg_dashboard_v2_starthere_gate($role, ($role < 1) || pg_tour_seen(PG_LAUNCH_JOURNEY_PATH_KEY, $user), ($role >= 1) && pg_launch_journey_newcomer($user));
        case 'mail':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_area.php');
            // The mail check and the unread marks' check are both in the
            // Workspace's frame file; the card itself loads the module.
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');
            $visible = pg_messages_mail_visible($user);
            return pg_dashboard_v2_mail_gate($visible, $visible && ws_mail_reads_ready());
        case 'sitesearch':
            return pg_dashboard_v2_sitesearch_gate($visitors, $visitors && pg_site_search_stats_ready());
        case 'notfound':
            return pg_dashboard_v2_notfound_gate($role, ($role < 3) && pg_not_found_log_ready());
        case 'seo':
            if ($role >= 3) {
                return false;
            }
            require_once(PG_FUNCTIONS_DIR . '/seo.php');
            return pg_dashboard_v2_seo_gate($role, pg_seo_schema_ready());
        case 'submitted_forms':
            return pg_dashboard_v2_forms_gate($role, !empty($user['manage_forms']), defined('FORMS') && (FORMS === true));
        case 'customers':
            return pg_dashboard_v2_customers_gate($role, !empty($user['manage_ecommerce_reports']), $shop);
        case 'markets':
            if (!$shop || ($role >= 3)) {
                return false;
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_status.php');
            return pg_dashboard_v2_markets_gate($role, $shop, pg_marketplace_status_ready() ? pg_marketplace_account_count() : 0);
        case 'bookings':
            // The cheap answers first: the module, then the tables.
            if (!defined('CALENDARS') || (CALENDARS !== true)) {
                return false;
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
            if (!pg_booking_ready()) {
                return false;
            }
            return pg_dashboard_v2_bookings_gate(true, true, (int) db_value("SELECT COUNT(*) FROM booking_services"), pg_booking_agenda_user_scope($user));
        case 'chats':
            require_once(PG_FUNCTIONS_DIR . '/chat.php');
            return pg_dashboard_v2_chats_gate(pg_chat_site_enabled());
        case 'goals':
            // A goal is set on a figure the person may count; with none open
            // to them the card would ask for a goal they cannot add.
            require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/personal.php');
            return pg_dashboard_v2_goal_metrics_allowed($user) !== array();
        case 'pipeline':
            // Without a step open to them on any line there is nothing to draw.
            require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php');
            return pg_dashboard_v2_pipeline_line('', pg_dashboard_v2_pipeline_steps_open($user)) !== '';
    }

    return false;
}

/**
 * The cards the person may see and that are built, in list order.
 *
 * @param array $user
 * @return array id => card
 */
function pg_dashboard_v2_cards_for($user)
{
    $cards = array();

    foreach (pg_dashboard_v2_cards() as $id => $card) {
        if ($card['built'] && pg_dashboard_v2_gate($card['gate'], $user)) {
            $cards[$id] = $card;
        }
    }

    return $cards;
}
