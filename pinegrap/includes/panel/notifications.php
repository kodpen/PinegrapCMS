<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - the notification bell and browser push notifications.
 *
 *   check_unread_notifications  the bell's unread count; with it a ringing
 *                               Workspace call and a look at this screen
 *   edit_notifications          deletes, marks read or unread the chosen
 *                               notification, or marks read every one
 *                               the caller sees
 *   get_notifications           the bell's list; it marks nothing read
 *   remove_notifications        deletes every notification the caller can
 *                               see
 *   push_config                 the VAPID public key a browser subscribes
 *                               with
 *   push_subscribe              stores this browser's push subscription
 *   push_unsubscribe            drops this browser's push subscription
 *   push_test                   sends a test notification to the caller's
 *                               devices
 *   push_pending                what the service worker shows when a push
 *                               arrives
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

function pg_panel_check_unread_notifications($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt: an ended session gets the JSON refusal here, before
    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    // Polled every 20 seconds and never writes the session: release its
    // file lock so the person's other panel requests are not queued behind it.
    session_write_close();
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    // Read state is per person, so the unread filter is a join rather than a
    // column test; the visibility ladder then drops what is not this
    // person's to see.
    $number_of_unread = 0;

    foreach (pg_notification_rows_ahead(pg_notification_unread_rows($user['id']), $user['id']) as $notification) {
        if (pg_notification_visible_to($notification, $user)) {
            $number_of_unread++;
        }
    }

    //return success json output
    $response = array(
        'status' => 'success',
        'number_of_unread_notifications' => $number_of_unread,
        'message' => 'Check Success'
    );

    // A Workspace call ringing the person, for the card on every screen
    // (assets/js/pg_call_ring.js); nothing while no call is live.
    $calls = pg_panel_call_look($user);

    if ($calls !== null) {
        $response['calls'] = $calls;
    }

    // A connection of the person's looks at this screen, or its values wait
    // for them: asked only by a tab whose Assistant column watches.
    if (isset($request['assistant_screen'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen.php');
        $response['assistant_screen'] = ws_ai_outside_poll((int) $user['id'], $request['assistant_screen']);
    }

    echo encode_json($response);
    exit();
}

/**
 * The bell's look at Workspace calls (ws_call_frame_look()). While no call
 * is live the stamp file is missing and this is one file check: the
 * Workspace's code is not loaded. Where data/temp cannot be written there is
 * no stamp to trust and the Workspace answers each time.
 *
 * @param array $user
 * @return array|null
 */
function pg_panel_call_look($user)
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED) {
        return null;
    }

    // The same file as ws_calls_stamp_path() (includes/workspace/calls.php).
    $stamp = PG_FUNCTIONS_DIR . '/data/temp/ws_calls_live';

    if (!is_file($stamp) && is_dir(dirname($stamp)) && is_writable(dirname($stamp))) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    return ws_call_frame_look($user);
}

function pg_panel_edit_notifications($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    $id = (int) $request['id'];
    $do_action = $request['do_action'];

    validate_token();
    $user = validate_user();
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    // A row is read when it is opened or ticked, never by drawing the
    // list. Both reading jobs touch only the rows the caller may see.
    $sees = function ($row) use ($user) {
        return pg_notification_visible_to($row, $user);
    };

    if ($do_action === 'mark_all_read') {
        $rows = db_items("SELECT " . pg_notification_ladder_columns() . " FROM notifications");
        pg_notification_mark_read(pg_notification_readable_ids(pg_notification_rows_ahead($rows, $user['id']), $sees), $user['id']);
        pg_notification_mark_rest_read($user);
        // The main menu's Forms count is kept for a minute; the next page
        // counts it again.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_unread.php');
        pg_form_unread_forget();

        respond(array(
            'status' => 'success',
            'message' => 'Mark All Read Success',
            // The Workspace count after it, as a single row's answer carries.
            'notices' => pg_notification_notice_count($user['id']),
            'menu_notices' => pg_notification_menu_count($user['id'])
        ));
    }

    $notification = db_item("SELECT " . pg_notification_ladder_columns() . " FROM notifications WHERE id = '" . $id . "'");

    // Acting on a notification requires being allowed to see it. The
    // branches this replaced agreed on that everywhere except comments,
    // where the test was missing and any signed-in account could delete
    // one.
    if (($notification) && (pg_notification_visible_to($notification, $user))) {

        if ($do_action === 'remove') {
            pg_notification_delete($id);
        } elseif ($do_action == 'mark_unread') {
            pg_notification_mark_unread($id, $user['id']);
        } elseif ($do_action === 'mark_read') {
            // A fold's head reads the runs drawn under it; each one is
            // asked about like the head.
            $rows = array($notification);
            $runs = pg_notification_run_ids($request['runs'] ?? array(), $id);

            if ($runs) {
                $rows = array_merge($rows, db_items("SELECT " . pg_notification_ladder_columns() . " FROM notifications
                    WHERE id IN (" . implode(',', $runs) . ")"));
            }

            pg_notification_mark_read(pg_notification_readable_ids($rows, $sees), $user['id']);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_unread.php');
        pg_form_unread_forget();
    }

    //return success json output
    $response = array(
        'status' => 'success',
        'message' => 'Delete Notification Success',
        // The Workspace count after the change: a read or a delete of a
        // workspace row moves it, and the menu repaints it from here.
        'notices' => pg_notification_notice_count($user['id']),
        // The menu's Workspace row as a whole, for a page whose Workspace
        // list is not loaded.
        'menu_notices' => pg_notification_menu_count($user['id'])
    );
    echo encode_json($response);
    exit();
}

function pg_panel_get_notifications($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    $array = array();

    validate_token();
    $user = validate_user();
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    // Drawing the list reads nothing: a row is read when it is opened
    // (edit_notifications, mark_read / mark_all_read).
    $notifications = db_items("SELECT * FROM notifications ORDER BY timestamp DESC");
    $now = time();
    $date_format = defined('DATE_FORMAT') ? (string) DATE_FORMAT : 'month_day';
    // The reader's own zone when they keep one, the zone the full time in
    // the row's title is written in (get_absolute_time()): the day heading
    // and the short time read the same clock, '' being the site's.
    $zone = pg_time_uses_user_zone(array()) ? pg_timezone_canonical(USER_TIMEZONE) : '';

    foreach (pg_notification_rows_ahead($notifications, $user['id'], true) as $notification) {

        if (!pg_notification_visible_to($notification, $user)) {
            continue;
        }

        $display = pg_notification_display($notification, $user['role']);

        $item = array(
            'id' => $notification['id'],
            'type' => $notification['type'],
            // The short title says what happened and with what ("New order
            // #1044", "Ada asked you"); a Workspace row's channel is its
            // place (ws_bell_title()). The device banner keeps the sentence.
            'title' => (($display['short'] !== '') ? $display['short'] : $display['title']),
            'place' => $display['place'],
            'description' => $display['description'],
            'details' => (($display['brief'] !== '') ? $display['brief'] : $display['details']),
            'user' => $notification['user'],
            'readed' => (pg_notification_is_read($notification, $user['id']) ? 1 : 0),
            'url' => $display['url'],
            'action' => $display['action'],
            // The short time the row's head shows ("5 min", "Yesterday",
            // "9 Nov"), the full date and time for its title attribute and
            // the moment for its datetime attribute.
            'time' => pg_notification_short_time((int) $notification['timestamp'], $now, $zone, $date_format),
            'time_title' => get_absolute_time(array('timestamp' => (int) $notification['timestamp'], 'format' => 'plain_text', 'size' => 'short', 'year' => true)),
            'datetime' => gmdate('Y-m-d\TH:i:s\Z', (int) $notification['timestamp']),
            // What the workspace told this person, or the rest of the site.
            'group' => ((($notification['action'] ?? '') === 'workspace') ? 'workspace' : 'site'),
            'glyph' => $display['glyph'],
            'join' => $display['join'],
            // A missed call's Call back: the conversation, opened to call.
            'call_back' => $display['call_back'],
            'unwatched' => $display['unwatched'],
            'fold' => $display['fold'],
            // Drawn as the dashboard's Next up row: the module's tag, the
            // day heading it stands under and the one button's job.
            'module' => pg_notification_module($notification['action'] ?? ''),
            'day' => pg_notification_day((int) $notification['timestamp'], $now, $zone),
            // A Workspace row with nowhere to go (a flow's notice with the
            // Workspace off) is read with Mark as read, not opened.
            'button' => ((($display['action'] === 'workspace') && ((string) $display['url'] === '')) ? '' : (($display['button'] !== '') ? $display['button'] : pg_notification_button($display['action'], $display['kind'], $display['join']))),
            // The "Asked of me" chip: a mention, a question or an approval.
            'ask' => (pg_notification_asks($display['action'], $display['kind']) ? 1 : 0),
            // What the row's button does in place (approve, try again, a task
            // done), only when this reader may (ws_bell_act()).
            'act' => ((($display['action'] === 'workspace') && function_exists('ws_bell_row_act') && (ws_bell_act_kind($display['kind'], 'failed') !== ''))
                ? ws_bell_row_act((int) ($notification['reference_id'] ?? 0), (int) $user['id'])
                : null)
        );

        array_push($array, $item);
    }

    // The runs of one flow are one line, opened on a click.
    $array = pg_notification_fold($array);

    //return success json output
    $response = array(
        'status' => 'success',
        'data' => $array,
        'message' => 'Get Notifications Success'
    );
    echo encode_json($response);
    exit();
}

function pg_panel_remove_notifications($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    validate_token();
    $user = validate_user();
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    // returned in the response below; this branch never fills it
    $array = array();
    $i = 0;

    $notifications = db_items("SELECT " . pg_notification_ladder_columns() . " FROM notifications ORDER BY timestamp DESC");
    $ids = array();

    foreach (pg_notification_rows_ahead($notifications, $user['id']) as $notification) {

        if (pg_notification_visible_to($notification, $user)) {
            $ids[] = (int) $notification['id'];
            $i++;
        }
    }

    // All at once: the workspace lines they stand for are read in one go.
    pg_notification_delete($ids);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_unread.php');
    pg_form_unread_forget();

    log_activity(lang(array('string' => '{var:1} notifications have been deleted.', 'vars' => $i)), $_SESSION['sessionusername']);

    //return success json output
    $response = array(
        'status' => 'success',
        'data' => $array,
        'message' => 'Delete Notifications Success',
        'notices' => pg_notification_notice_count($user['id']),
        // The menu's Workspace row as a whole, for a page whose Workspace
        // list is not loaded.
        'menu_notices' => pg_notification_menu_count($user['id'])
    );
    echo encode_json($response);
    exit();
}

function pg_panel_push_config($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt from the general gate, which answered a request without a
    // session this way; the same answer is kept.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    validate_token();
    $user = validate_user();
    include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

    // The public key is what a browser needs to ask its push service for a
    // subscription. It is made on the first request that wants it, so a
    // site that never turns notifications on never grows a key pair.
    // A "Log in as User" session gets none: the browser is the operator's and
    // may hold their own subscription, which stays as it is.
    $public_key = empty($_SESSION['software']['logged_in_as_different_user']) ? pg_push_vapid_public_key() : '';

    // The browser holds its own subscription and would go on reporting
    // itself subscribed after an operator ended it from the sessions
    // screen. It asks here whether this site still sends this person's news
    // to the endpoint: at a shared computer a colleague may have turned the
    // notifications on, and theirs are not this person's.
    $known = false;

    if ((isset($request['endpoint'])) && ($request['endpoint'] != '')) {
        $known = pg_push_subscription_exists($request['endpoint'], (int) $user['id']);
    }

    //return success json output
    $response = array(
        'status' => 'success',
        'data' => array(
            'available'  => (($public_key != '') ? true : false),
            'public_key' => $public_key,
            'known'      => $known
        ),
        'message' => 'Push Config Success'
    );
    echo encode_json($response);
    exit();
}

function pg_panel_push_subscribe($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt from the general gate, which answered a request without a
    // session this way; the same answer is kept.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    validate_token();
    $user = validate_user();
    include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

    // The operator's browser is tied to nobody while they are logged in as
    // another user (pg_panel_push_config()).
    if (!empty($_SESSION['software']['logged_in_as_different_user'])) {
        echo encode_json(array('status' => 'error', 'message' => 'Push Subscribe Failed'));
        exit();
    }

    $subscription = isset($request['subscription']) ? $request['subscription'] : array();
    $endpoint     = isset($subscription['endpoint']) ? $subscription['endpoint'] : '';
    $p256dh       = isset($subscription['keys']['p256dh']) ? $subscription['keys']['p256dh'] : '';
    $auth         = isset($subscription['keys']['auth']) ? $subscription['keys']['auth'] : '';

    // A browser that rotated its subscription reports what it had before;
    // the old row would otherwise sit there until a send failed on it.
    if ((isset($request['old_endpoint'])) && ($request['old_endpoint'] != '')) {
        pg_push_subscription_delete($request['old_endpoint']);
    }

    $saved = pg_push_subscription_save(
        $user['id'],
        $endpoint,
        $p256dh,
        $auth,
        (isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '')
    );

    //return success json output
    $response = array(
        'status' => (($saved) ? 'success' : 'error'),
        'message' => (($saved) ? 'Push Subscribe Success' : 'Push Subscribe Failed')
    );
    echo encode_json($response);
    exit();
}

function pg_panel_push_unsubscribe($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt from the general gate, which answered a request without a
    // session this way; the same answer is kept.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    validate_token();
    $user = validate_user();
    include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

    pg_push_subscription_delete(isset($request['endpoint']) ? $request['endpoint'] : '');

    //return success json output
    $response = array(
        'status' => 'success',
        'message' => 'Push Unsubscribe Success'
    );
    echo encode_json($response);
    exit();
}

function pg_panel_push_test($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Exempt from the general gate, which answered a request without a
    // session this way; the same answer is kept.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    validate_token();
    $user = validate_user();
    include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

    // Wakes this person's own devices and nobody else's. What each one then
    // shows is whatever the bell would show it, because the worker asks for
    // that itself - the push carries no text.
    $sent = pg_push_notify_user($user['id']);

    //return success json output
    $response = array(
        'status' => 'success',
        'data' => $sent,
        'message' => 'Push Test Success'
    );
    echo encode_json($response);
    exit();
}

// The title a device banner shows. pg_notification_display() returns it as
// escaped markup for the bell; the operating system shows text, so the
// markup is dropped and the entities decoded, as pg_notification_body()
// does for the body beside it.
function pg_panel_push_title($title)
{
    return trim(html_entity_decode(strip_tags((string) $title), ENT_QUOTES, 'UTF-8'));
}

// Whether a bell row is left out of the device banners: a Workspace row
// while the person is inside quiet hours ($quiet, seconds to the range's
// end). Its own push is queued for that end; another push waking the device
// meanwhile must not draw it. The row stays unread for the bell and badge.
function pg_panel_push_held($notification, $quiet)
{
    return ((int) $quiet > 0) && is_array($notification) && ((string) ($notification['action'] ?? '') === 'workspace');
}

// How many bell rows the worker is named: more than it draws, so that a line
// held back until now (quiet hours) is found behind newer ones already drawn.
if (!defined('PG_PUSH_PENDING_MAX')) {
    define('PG_PUSH_PENDING_MAX', 20);
}

// Whether a bell row's kind has its device notice switched off in Site
// Settings: an operations alert, the overdue receivables digest. Its own push
// is not sent (pg_ops_alert(), erp_overdue_send()), so the wake-up of an order
// must not draw it either; the bell shows it as before. So does a row marked
// for the bell alone (PG_NOTICE_BELL_ONLY): a WhatsApp reaction or a correction
// of a message sent before. Pure.
//
// @param array $notification
// @param bool  $ops_push     OPS_ALERT_PUSH
// @param bool  $overdue_push ERP_OVERDUE_NOTIFY_PUSH
function pg_panel_push_switched_off($notification, $ops_push, $overdue_push)
{
    include_once(PG_FUNCTIONS_DIR . '/includes/push.php');

    $action = is_array($notification) ? (string) ($notification['action'] ?? '') : '';

    return (($action === 'ops') && !$ops_push) || (($action === 'erp_overdue') && !$overdue_push)
        || (($action === 'whatsapp_message') && ((string) ($notification['send_to'] ?? '') === PG_NOTICE_BELL_ONLY));
}

// What waits for the person in one list, the newest first: the bell's rows and
// the chat's conversations. The push says only "look", so what woke the device
// is found by its time: behind older unread rows it would never be drawn. Rows
// of one second keep the order given. Pure.
function pg_panel_push_newest_first($bell, $chat)
{
    $items = array();

    foreach (array_merge(array_values((array) $bell), array_values((array) $chat)) as $place => $item) {
        $items[] = array('at' => (int) ($item['timestamp'] ?? 0), 'place' => $place, 'item' => $item);
    }

    usort($items, function ($a, $b) {
        return ($b['at'] <=> $a['at']) ?: ($a['place'] <=> $b['place']);
    });

    return array_column($items, 'item');
}

function pg_panel_push_pending($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    // Asked by the service worker, which has the session cookie but no way
    // to hold a form token: it is woken by the operating system, with no
    // page of its own to have been handed one. The request only reads, and
    // it reads exactly what the bell would have shown the same person.
    // Exempt from the general gate, which answered a request without a
    // session this way; the same answer is kept.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    $array = array();

    // Seconds left of the person's quiet hours, 0 outside them: Workspace
    // lines held for the range's end are not drawn by another wake. With the
    // Workspace off the lines of flows, mail and Data still wake a device
    // (pg_notification_off_kinds()), so the range holds them too.
    $quiet = 0;
    if ((defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) || pg_notification_off_lines_on()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $quiet = (int) ws_quiet_hours_delay($user['id']);
    }

    $ops_push = defined('OPS_ALERT_PUSH') && OPS_ALERT_PUSH;
    $overdue_push = defined('ERP_OVERDUE_NOTIFY_PUSH') && ERP_OVERDUE_NOTIFY_PUSH;

    // The rows that only carry a banner first: no bell shows them.
    $rows = array_merge(pg_notification_banner_only_rows($user['id']), (array) pg_notification_unread_rows($user['id'], true));

    foreach (pg_notification_rows_ahead($rows, $user['id'], true) as $notification) {

        if (!pg_notification_visible_to($notification, $user) || pg_panel_push_held($notification, $quiet)
            || pg_panel_push_switched_off($notification, $ops_push, $overdue_push)) {
            continue;
        }

        $display = pg_notification_display($notification, $user['role']);

        $array[] = array(
            'id'        => $notification['id'],
            'title'     => pg_panel_push_title($display['title']),
            'body'      => pg_notification_body($display),
            'url'       => $display['url'],
            'icon'      => $display['icon'],
            'badge'     => $display['badge'],
            'tag'       => 'pg-notification-' . $notification['id'],
            'timestamp' => (int) $notification['timestamp'],
            // A call ringing: the worker tells the open panel pages, whose
            // look then draws its card at once (sw.js).
            'call'      => ($display['kind'] === 'call')
        );

        // A device banner is not a list: the worker draws three at most, and
        // of these only the ones it has not drawn before (sw.js).
        if (count($array) >= PG_PUSH_PENDING_MAX) {
            break;
        }
    }

    // Conversations nobody has answered belong in the same list: the worker
    // is woken by both kinds. They are read whatever the bell holds, and the
    // newest of all come first.
    include_once(PG_FUNCTIONS_DIR . '/chat.php');

    $chat = pg_chat_unread_for_push($user['id'], 3);

    // Mentions and hand-overs in the workspace, the same way - unless the
    // bell carries them already (addressed rows, 4.83), which the loop
    // above has just listed - and not inside quiet hours, as above.
    if (($quiet <= 0) && (count($array) < 3) && defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED && !pg_notification_targets_available()) {

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');
        if (ws_ready()) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
            foreach (ws_push_pending($user, 3 - count($array)) as $item) {
                $array[] = $item;
            }
        }
    }

    $array = pg_panel_push_newest_first($array, $chat);

    //return success json output
    $response = array(
        'status' => 'success',
        'data' => $array,
        'message' => 'Push Pending Success'
    );
    echo encode_json($response);
    exit();
}
