<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - the dashboard, the account menu and the background jobs
 * every panel page runs.
 *
 *   user_online_check            marks the signed-in person online
 *   sitemap_check                regenerates the sitemap and pings the
 *                                search engines when it is due
 *   get_widget_data              one dashboard widget's data
 *                                (includes/dashboard/widgets.php)
 *   get_widgets_data             several dashboard widgets in one request
 *   get_dashboard_brief          a fresh line for the dashboard greeting
 *                                (includes/dashboard/brief.php)
 *   user_pinned_app_update       the apps pinned to the caller's own menu
 *   update_dashboard_widgets     the caller's dashboard widget layout
 *   update_dashboard_appearance  the dashboard's backdrop and look
 *   dashboard_switch             the caller's new dashboard on or off
 *   dashboard_status             the new dashboard's System Status card,
 *                                when the page left it for later
 *                                (includes/dashboard/v2/page_status.php)
 *   dashboard_cards              the new dashboard's card data
 *                                (includes/dashboard/v2/run.php)
 *   dashboard_layout_save        the caller's new dashboard layout and look
 *                                (includes/dashboard/v2/layout.php)
 *   dashboard_role_default       the caller's layout and look as a role's
 *                                default, locked or not
 *   dashboard_role_default_remove  a role's default and lock removed
 *   dashboard_personal_save      the caller's goals or pins on the
 *                                new dashboard (includes/dashboard/v2/
 *                                personal.php)
 *   dashboard_goal_history       one of the caller's goals over its last
 *                                six spans (includes/dashboard/v2/cards/
 *                                goals.php)
 *   launch_journey_save          the set-up card's purpose, a step not for
 *                                this site, Hide set-up, "Later" or Go live
 *                                (administrators)
 *   launch_summary               the agency summary's lines and signed link:
 *                                read, add, remove, a line's answer kind,
 *                                a new link, withdraw
 *                                (administrators)
 *   tour_seen                    a guided tour has been watched or skipped
 *   contact_quick_save           the account menu's quick form for one's own
 *                                name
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

function pg_panel_user_online_check($request, $action)
{
    validate_token();
    // A heartbeat from every panel page; who_is_online() only reads the
    // session, so its file lock is released before the database work.
    session_write_close();

    if (USER_LOGGED_IN && defined('DB_CONNECTED')) {
        who_is_online(50);
        $response = array(
            'status' => 'success',
            'message' => 'Online status updated.'
        );
    } else {
        $response = array(
            'status' => 'error',
            'message' => 'Not logged in.'
        );
    }
    respond($response);
}

// Whether a page belongs to another person than the one signed in now. A page
// that names nobody (drawn before the update, the service worker) is not
// judged. Pure.
function pg_panel_page_of_another($page_user, $user)
{
    $page_user = is_scalar($page_user) ? (int) $page_user : 0;

    return ($page_user > 0) && ($page_user !== (int) $user);
}

// The form token of the caller's session. A page keeps the token it was
// drawn with; when the server drops an idle session overnight, the
// remember-me cookie signs the person in again on the next request and the
// sign-in renews the token, so the page's writes are refused although the
// person is still signed in. The page asks here once and sends again. The
// general gate has already refused a request without a signed-in session.
// Another site cannot read this answer: api.php sends no CORS header that
// lets a browser show it a credentialed response.
function pg_panel_session_token($request, $action)
{
    // A caller that signed in with a password in the request holds no page
    // and no session token to renew.
    if (defined('API_AUTHENTICATED') || defined('API_USERNAME')) {
        return panel_login_refusal();
    }

    // The page was drawn for somebody else: its work is not this person's, and
    // is refused as the work of an ended sign-in is.
    if (pg_panel_page_of_another($request['user'] ?? 0, $_SESSION['sessionuserid'] ?? 0)) {
        return array(
            'status' => 'error',
            'code' => 'session',
            'other' => true,
            'message' => lang('Another sign-in is open in this browser now, so this was not done. What you typed stays on this page: sign in with your own account in a new tab, come back here and try again.')
        );
    }

    initialize_token();

    return array(
        'status' => 'success',
        'data' => array('token' => (string) $_SESSION['software']['token'])
    );
}

function pg_panel_sitemap_check($request, $action)
{
    // The action sits on the general gate's exemption list because every
    // panel role's pages fire it, and that gate would turn away anyone
    // above role 1. The exemption also skips the session and token checks,
    // so they happen here: regenerating the sitemap and pinging the search
    // engines is work an anonymous request must not be able to start.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    validate_token();
    // Fired from every panel page and may wait on the search engines' ping;
    // nothing below writes the session, so its file lock is released here.
    session_write_close();

    if (defined('DB_CONNECTED')) {
        $current_timestamp = time();
        if ($current_timestamp >= (LAST_SITEMAP_CHECK_TIMESTAMP + 259200)) {
            $pinged = update_sitemap_and_ping();
            $response = array(
                'status' => 'success',
                'message' => 'Sitemap check triggered. Pinged: ' . ($pinged ? 'yes' : 'no')
            );
        } else {
            $response = array(
                'status' => 'skipped',
                'message' => 'Time threshold not met.'
            );
        }
    } else {
        $response = array(
            'status' => 'error',
            'message' => 'Database not connected.'
        );
    }
    respond($response);
}

function pg_panel_get_widget_data($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    $user = validate_user();
    // Release the session file lock immediately after authentication so that
    // concurrent widget AJAX requests are not serialized waiting for each other.
    session_write_close();

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    respond(pg_dashboard_widget_run($request, $user));
}

function pg_panel_get_widgets_data($request, $action)
{
    // Kept global for the same reason as get_widget_data above.
    global $user;

    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    $user = validate_user();
    session_write_close();

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');

    respond(pg_dashboard_widgets_run_many($request, $user));
}

function pg_panel_dashboard_status($request, $action)
{
    // Kept global: the status checks reach helpers that read `global $user`.
    global $user;

    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    $user = validate_user();

    // The checks can take seconds (file integrity, the write permission
    // walk, the CA store probe); the session is not held through them.
    session_write_close();

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_status.php');

    // A role the card is not drawn for gets an empty card: the page gave it
    // no frame to fill either.
    respond(array(
        'status' => 'success',
        'message' => 'Action Success',
        'html' => pg_dashboard_v2_status($user),
    ));
}

function pg_panel_get_dashboard_brief($request, $action)
{
    // Kept global: the brief reaches helpers that read `global $user`.
    global $user;

    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    $user = validate_user();

    // The session stays open here, unlike the widget calls above. The brief
    // remembers what it said last so the next line can say something else,
    // and that memory is in the session; a single request has nothing to
    // queue behind it.
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');

    // The new dashboard asks for its own wording and the reader's own hour.
    if (isset($request['dashboard']) && ($request['dashboard'] === 'v2')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_greeting.php');

        $brief = pg_dashboard_v2_brief_data($user, time());
    } else {
        $brief = pg_dashboard_brief($user, pg_changelog_sections());
    }

    session_write_close();

    respond(array(
        'status' => 'success',
        'message' => 'Action Success',
        'data' => array(
            'icon' => $brief['icon'],
            'greeting' => $brief['greeting'],
            'line' => $brief['line'],
            'strip' => $brief['strip'],
            'next' => $brief['next'],
        ),
    ));
}

function pg_panel_user_pinned_app_update($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // The list is written straight into the operator's own user row, so it
    // has to come from a signed-in session with a valid token, and the
    // entries can only be menu item numbers.
    // Exempt from the general gate, which answered a request without a
    // session this way; the same answer is kept.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    validate_token();

    $list = array();
    if (isset($request['list']) && is_array($request['list'])) {
        foreach ($request['list'] as $list_item) {
            $list[] = (int) $list_item;
        }
    }
    $list = implode(',', $list);
    $query =
        "UPDATE user
            SET selected_appmenu_items_array = ?
            WHERE user_id = ?";
    $result = db_q($query, array((string) $list, (string) (int) $user['id'])) or output_error('Query failed.');

    //return success json output
    $response = array(
        'status' => 'success',
        'message' => 'Editing Success'
    );
    echo encode_json($response);
    exit();
}

function pg_panel_update_dashboard_widgets($request, $action)
{
    // The action sits on the general gate's exemption list because every
    // panel role may arrange its dashboard, and that gate would turn away
    // anyone above role 1. The exemption also skips the session and token
    // checks, so they happen here: without them an anonymous POST could
    // reset or reorder the site-wide layout.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    validate_token();

    // What the dashboard stores is positions: one widget id per position,
    // in order, hidden cards included. The only other value the screen
    // sends is the word "default", which Reset Widgets writes to mean
    // "factory order" -- welcome.php reads it as an empty arrangement and
    // falls back to its registry order.
    //
    // Hidden ids are part of the list on purpose. A card that a setting has
    // switched off still owns a position, and welcome.php merges it back in
    // before saving; dropping it here would put it back at square one.
    //
    // The list is filtered to those two shapes rather than stored as it
    // arrives. It used to be joined and interpolated into the UPDATE
    // straight out of the request body, and no validation stood between the
    // browser and the statement.
    $message_text = (((string) ($request['message_text'] ?? '')) == 'restart') ? 'restart' : 'repositioning';

    $widgets = (isset($request['widgets']) && is_array($request['widgets'])) ? $request['widgets'] : array();

    if ((count($widgets) == 1) && (((string) reset($widgets)) == 'default')) {

        $order_widgets = 'default';

    } else {

        $widget_ids = array();

        foreach ($widgets as $widget_id) {

            $widget_id = (int) $widget_id;

            if (($widget_id > 0) && (!in_array($widget_id, $widget_ids, true))) {
                $widget_ids[] = $widget_id;
            }
        }

        // An empty list is refused rather than written. An empty column
        // reads as "no positions at all", and every load afterwards would
        // have to invent an arrangement -- which is a silent way to lose
        // one somebody built.
        if (empty($widget_ids)) {

            $response = array(
                'status' => 'error',
                'message' => 'No widget positions received.'
            );
            echo encode_json($response);
            exit();
        }

        $order_widgets = implode(',', $widget_ids);
    }

    db("UPDATE dashboard SET order_widgets = '" . escape($order_widgets) . "'");

    //return success json output
    $response = array(
        'status' => 'success',
        'message' => 'widget ' . $message_text . ' process successful.'
    );
    echo encode_json($response);
    exit();
}

function pg_panel_dashboard_cards($request, $action)
{
    // Kept global like get_widget_data: helpers read `global $user`.
    global $user;

    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    $user = validate_user();
    session_write_close();

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');

    respond(pg_dashboard_v2_cards_run($request, $user));
}

function pg_panel_dashboard_switch($request, $action)
{
    // Exempt from the general gate because every panel role reaches the
    // dashboard; the session and the token are checked here. The choice is
    // the caller's own row, never anyone else's.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');

    $on = !empty($request['on']);

    if (!pg_dashboard_v2_set_enabled((int) $_SESSION['sessionuserid'], $on)) {
        respond(array(
            'status' => 'error',
            'message' => lang('The change could not be saved.'),
        ));
    }

    respond(array(
        'status' => 'success',
        'on' => $on,
    ));
}

function pg_panel_dashboard_layout_save($request, $action)
{
    // Every panel role arranges its own dashboard; the session and the
    // token are checked here, the row written is the caller's own.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    validate_token();

    global $user;
    $user = validate_user();

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/presets.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php');

    $refused = function ($message) {
        respond(array('status' => 'error', 'message' => $message));
    };

    if (pg_dashboard_v2_locked_for($user)) {
        $refused(lang('Your dashboard layout is locked by an administrator.'));
    }

    $row = pg_dashboard_v2_row($user['id']);
    $old = json_decode((string) ($row['layout'] ?? ''), true);

    $visible = array_keys(pg_dashboard_v2_cards_for($user));
    $shortcuts = pg_dashboard_v2_shortcuts_allowed($user);
    $figures = pg_dashboard_v2_figures_allowed($user);
    $shop = defined('ECOMMERCE') && (ECOMMERCE === true);

    // A card's own save (its period, Card settings, Remove, Undo) changes
    // only that card, so a tab opened earlier never puts back the layout
    // another tab saved since; edit mode's Save stores the whole layout.
    $layout = (isset($request['card']) && is_string($request['card']))
        ? pg_dashboard_v2_layout_card_save($request['layout'] ?? null, $old, $request['card'], $visible, $shortcuts, $figures, $shop)
        : pg_dashboard_v2_layout_clean($request['layout'] ?? null, $old, $visible, $shortcuts, $figures, $shop,
            array_keys(pg_dashboard_v2_shortcuts()), array_keys(pg_dashboard_v2_figures()));

    if ($layout === null) {
        $refused(lang('The change could not be saved.'));
    }

    $json = json_encode($layout, JSON_UNESCAPED_UNICODE);
    $look = isset($request['look']) ? json_encode(pg_dashboard_v2_look_clean($request['look'])) : null;

    if (($json === false) || (strlen($json) > PG_DASHBOARD_V2_MAX_LAYOUT) || !pg_dashboard_v2_layout_write($user['id'], $json, $look)) {
        $refused(lang('The change could not be saved.'));
    }

    respond(array('status' => 'success', 'layout' => $layout));
}

function pg_panel_dashboard_role_default($request, $action)
{
    // Keeps the general gate (signed in, role 1 or better); checked again
    // here so the rule lives beside the write.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    validate_token();

    global $user;
    $user = validate_user();

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/presets.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php');

    $refused = function ($message) {
        respond(array('status' => 'error', 'message' => $message));
    };

    if (!pg_dashboard_v2_can_share((int) $user['role'])) {
        $refused(lang('Only administrators and designers can share a dashboard layout.'));
    }

    $role = $request['role'] ?? null;

    if (!pg_dashboard_v2_share_role_valid($role)) {
        $refused(lang('The change could not be saved.'));
    }

    // The layout on the sharer's screen, cleaned as their own save would
    // clean it; each person later sees only the cards they may see.
    $layout = pg_dashboard_v2_layout_clean(
        $request['layout'] ?? null,
        null,
        array_keys(pg_dashboard_v2_cards_for($user)),
        pg_dashboard_v2_shortcuts_allowed($user),
        pg_dashboard_v2_figures_allowed($user),
        defined('ECOMMERCE') && (ECOMMERCE === true)
    );

    if ($layout === null) {
        $refused(lang('The change could not be saved.'));
    }

    $json = json_encode($layout, JSON_UNESCAPED_UNICODE);
    $look = isset($request['look']) ? json_encode(pg_dashboard_v2_look_clean($request['look'])) : '';
    // A lock on administrators or designers would bind nobody.
    $locked = !empty($request['locked']) && pg_dashboard_v2_share_lockable((int) $role);

    if (($json === false) || (strlen($json) > PG_DASHBOARD_V2_MAX_LAYOUT) || !pg_dashboard_v2_role_default_write((int) $role, $json, (string) $look, $locked, $user['id'])) {
        $refused(lang('The change could not be saved.'));
    }

    respond(array(
        'status'   => 'success',
        'message'  => pg_dashboard_v2_share_done((int) $role, $locked),
        'defaults' => pg_dashboard_v2_share_states(pg_dashboard_v2_share_rows()),
    ));
}

function pg_panel_dashboard_role_default_remove($request, $action)
{
    // Same gate as dashboard_role_default: api.php's general gate (role 1
    // or better), checked again here beside the delete.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    validate_token();

    global $user;
    $user = validate_user();

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');

    $refused = function ($message) {
        respond(array('status' => 'error', 'message' => $message));
    };

    if (!pg_dashboard_v2_can_share((int) $user['role'])) {
        $refused(lang('Only administrators and designers can share a dashboard layout.'));
    }

    $role = $request['role'] ?? null;

    if (!pg_dashboard_v2_share_role_valid($role) || !pg_dashboard_v2_role_default_remove((int) $role)) {
        $refused(lang('The change could not be saved.'));
    }

    respond(array(
        'status'   => 'success',
        'message'  => pg_dashboard_v2_share_removed((int) $role),
        'defaults' => pg_dashboard_v2_share_states(pg_dashboard_v2_share_rows()),
    ));
}

function pg_panel_dashboard_personal_save($request, $action)
{
    // Every panel role keeps its own goals and pins; the session and
    // the token are checked here, the row written is the caller's own.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    validate_token();

    global $user;
    $user = validate_user();

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/personal.php');

    if (pg_dashboard_v2_locked_for($user)) {
        respond(array('status' => 'error', 'message' => lang('Your dashboard layout is locked by an administrator.')));
    }

    $saved = pg_dashboard_v2_personal_save($user, (string) ($request['part'] ?? ''), $request['value'] ?? null);

    if ($saved === null) {
        respond(array('status' => 'error', 'message' => lang('The change could not be saved.')));
    }

    respond(array('status' => 'success', 'value' => $saved['value']));
}

function pg_panel_dashboard_goal_history($request, $action)
{
    // Every panel role reads its own goals; the session is checked here and
    // the goal is found in the caller's own stored layout.
    global $user;

    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    $user = validate_user();
    session_write_close();

    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/goals.php');

    respond(pg_dashboard_v2_goal_history_answer($user, $request['index'] ?? null));
}

function pg_panel_launch_journey_save($request, $action)
{
    // Behind the general gate (signed in, role 1 or better); the set-up
    // card and its choices are an administrator's alone.
    validate_token();

    global $user;
    $user = validate_user();

    if ((int) $user['role'] !== 0) {
        respond(array('status' => 'error', 'message' => lang('Only an administrator can change the set-up.')));
    }

    // "Go live" reads the go-live check again and makes its own changes.
    if (!empty($request['go_live'])) {
        $refused = pg_launch_journey_go_live($user, $request);

        if ($refused !== '') {
            respond(array('status' => 'error', 'message' => $refused));
        }

        respond(array('status' => 'success'));
    }

    // "Later" on the purpose dialog: this person's own, kept with the
    // sign-in and in no column (pg_dashboard_v2_launch_asks() reads it).
    if (!empty($request['later'])) {
        $_SESSION['software']['launch_ask_later'] = (string) ($_SESSION['software']['token'] ?? '');

        respond(array('status' => 'success'));
    }

    $changes = pg_launch_journey_request_changes($request);

    if (!$changes || !pg_launch_journey_store($changes)) {
        respond(array('status' => 'error', 'message' => lang('The change could not be saved.')));
    }

    respond(array('status' => 'success'));
}

function pg_panel_launch_summary($request, $action)
{
    // Behind the general gate; the agency summary is an administrator's
    // alone, from the set-up card or Site Settings > Appearance. Every answer is
    // the drawer's data after the change.
    validate_token();

    global $user;
    $user = validate_user();

    if ((int) $user['role'] !== 0) {
        respond(array('status' => 'error', 'message' => lang('Only an administrator can change the set-up.')));
    }

    if (!pg_launch_summary_ready()) {
        respond(array('status' => 'error', 'message' => lang('Run the upgrade to use this setting.')));
    }

    $op = (string) ($request['op'] ?? 'get');
    $ok = true;

    if ($op === 'add') {
        $ok = pg_launch_summary_line_add($request['text'] ?? '', (int) $user['id']);
    } elseif ($op === 'remove') {
        $ok = pg_launch_summary_line_remove((int) ($request['id'] ?? 0));
    } elseif ($op === 'kind') {
        $ok = pg_launch_summary_line_kind((int) ($request['id'] ?? 0), $request['kind'] ?? 0);
    } elseif ($op === 'link') {
        $link = pg_launch_summary_link_new(time(), (int) ($request['days'] ?? 0), pg_booking_key());
        $ok = ($link['hash'] !== '') && pg_launch_summary_link_store($link);
        if ($ok) {
            log_activity('Agency summary link made, working until ' . date('Y-m-d', $link['expires_at']));
        }
    } elseif ($op === 'withdraw') {
        $link = pg_launch_summary_link();
        $ok = ($link['hash'] !== '') && pg_launch_summary_link_store(array('withdrawn_at' => time()) + $link);
        if ($ok) {
            log_activity('Agency summary link withdrawn');
        }
    } elseif ($op !== 'get') {
        $ok = false;
    }

    if (!$ok) {
        respond(array('status' => 'error', 'message' => lang('The change could not be saved.')));
    }

    $answer = array('status' => 'success', 'summary' => pg_launch_summary_drawer_data());

    // Opened from Site Settings or the bell line, the drawer has no card to
    // take its texts from: the first read brings them.
    if ($op === 'get') {
        $answer['labels'] = pg_launch_summary_labels();

        // Opening the drawer reads the bell rows of the lines it shows.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
        pg_notification_record_opened('launch_line', array_column($answer['summary']['lines'], 'id'), $user, true);
    }

    respond($answer);
}

function pg_panel_update_dashboard_appearance($request, $action)
{
    // A write from the panel session needs the session token like every
    // other one; a password-authenticated API request is waived inside
    // validate_token().
    validate_token();

    // How the dashboard looks: which of the four treatments the cards wear,
    // and what sits behind them. Both are site-wide and live on the
    // dashboard row beside the widget order. The panel sets them on the
    // Dashboard card of Site Settings > Appearance, whose save writes them
    // itself (includes/settings/appearance.save.php); this action sets one
    // of them per request, for a caller of api.php.
    //
    // Deliberately not exempt from the general gate (its row in
    // includes/panel/actions.php says exempt => false), so the gate applies:
    // signed in, and role 1 or better. That is the same reach as the
    // settings card (pg_dashboard_appearance_allowed()).
    //
    // Field and value are whitelisted rather than validated. One of them
    // becomes a column name and the other a stored slug, and neither has a
    // legitimate free-text form; the list is the one the dashboard and the
    // settings card read (pg_dashboard_appearance_choices()).
    $appearance_fields = pg_dashboard_appearance_choices();

    $appearance_field = (string) ($request['field'] ?? '');
    $appearance_value = (string) ($request['value'] ?? '');

    if ((!isset($appearance_fields[$appearance_field]))
        || (!in_array($appearance_value, $appearance_fields[$appearance_field], true))) {

        $response = array(
            'status' => 'error',
            'message' => 'Unknown appearance setting.'
        );
        echo encode_json($response);
        exit();
    }

    // The columns arrive with 2026.4.4. An installation whose files are
    // ahead of its database is told to run the upgrade rather than handed a
    // failed query: the caller cannot know which columns the row has.
    if (!pg_schema_has('dashboard', $appearance_field)) {

        $response = array(
            'status' => 'error',
            'message' => lang('Run the upgrade to use this setting.')
        );
        echo encode_json($response);
        exit();
    }

    db("UPDATE dashboard SET " . $appearance_field . " = '" . escape($appearance_value) . "'");

    //return success json output
    $response = array(
        'status' => 'success',
        'message' => 'dashboard appearance updated.'
    );
    echo encode_json($response);
    exit();
}

function pg_panel_tour_seen($request, $action)
{
    // A guided tour has been watched, or skipped -- which is the same answer to
    // the only question stored: do not open it by itself again.  The key is
    // checked against a pattern in pg_tour_mark() before it reaches the row.

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt: an ended session gets the JSON refusal here, before
    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    validate_token();

    pg_tour_mark($user['id'], (isset($request['key']) ? (string) $request['key'] : ''));

    respond(array('status' => 'success'));
}

function pg_panel_contact_quick_save($request, $action)
{
    // The account menu's quick form: the signed-in person's own first and
    // last name, into their address-book contact (includes/fn/contacts.php).

    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt: an ended session gets the JSON refusal here, before
    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    validate_token();

    $result = pg_contact_quick_save($user['id'], (string) ($request['first_name'] ?? ''), (string) ($request['last_name'] ?? ''), (string) ($request['mobile_phone'] ?? ''), (string) ($request['photo'] ?? ''));

    respond($result['ok'] ? array('status' => 'success') : array('status' => 'error', 'message' => $result['error']));
}
