<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 *
 * All sessions - every live sign-in token across every account, with per-row
 * sign-out and a per-user sign-out-everything action. The same screen answers
 * the POSTs from the sessions block on the edit-user screen (send_back).
 * Every sign-in carries an auth token, so every session is listed here;
 * sessions from before universal binding are bound automatically on their
 * next request.
 */

include('init.php');

$user = validate_user();
validate_area_access($user, 'manager');

// Device notifications are listed beside the sessions: a subscription outlives
// the page that made it and is invisible everywhere else, so this is the only
// screen that can show one - or take it away.
include_once(dirname(__FILE__) . '/includes/push.php');

// ---------------------------------------------------------------------------
// Actions (POST + CSRF): sign out one session, or every session of one user.
// The role rule matches login_as_user.php: a non-administrator may only act
// on users with a strictly lower-privileged role, and always on themselves.
// ---------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    validate_token_field();

    // A field sent as an array (name[]) reads as empty, not as a PHP warning.
    $post_text = function ($name) {
        return (isset($_POST[$name]) && is_scalar($_POST[$name])) ? (string) $_POST[$name] : '';
    };

    $session_action = $post_text('pg_session_action');
    $send_back = pg_safe_back_url($post_text('send_back'), PATH . SOFTWARE_DIRECTORY . '/view_sessions.php');

    $target_user_id = 0;
    $target_selector = '';

    if ($session_action === 'revoke') {
        $target_selector = $post_text('pg_selector');
        if (!preg_match('/^[a-f0-9]{24}$/', $target_selector)) {
            go($send_back);
        }
        $target_user_id = (int) db_value("SELECT user_id FROM auth_tokens WHERE selector = '" . escape($target_selector) . "'");
    } elseif (($session_action === 'pin') || ($session_action === 'unpin')) {
        $target_selector = $post_text('pg_selector');
        if (!preg_match('/^[a-f0-9]{24}$/', $target_selector)) {
            go($send_back);
        }
        // Only a website session is locked: a lock on a row of another kind
        // would promise that it outlives "sign out of all devices".
        $target_user_id = (int) db_value("SELECT user_id FROM auth_tokens WHERE selector = '" . escape($target_selector) . "'" . pg_auth_token_web_sql());
    } elseif (($session_action === 'revoke_push') || ($session_action === 'test_push')) {

        // The subscription's owner decides who may end it or send to it, so the
        // role rule below needs no branch of its own.
        $target_push_id = (int) $post_text('pg_push_id');

        if (($target_push_id > 0) && (pg_push_schema_available())) {
            $target_user_id = (int) db_value("SELECT user_id FROM push_subscriptions WHERE id = '" . $target_push_id . "'");
        }

    } elseif ($session_action === 'revoke_user') {
        $target_user_id = (int) $post_text('pg_user_id');
    } else {
        go($send_back);
    }

    // Nothing to act on (already revoked, or bad id): just go back.
    if ($target_user_id <= 0) {
        go($send_back);
    }

    $target_role = db_value("SELECT user_role FROM user WHERE user_id = '" . $target_user_id . "'");
    if (($target_role === '') || ($target_role === null)) {
        go($send_back);
    }
    if (($target_user_id !== (int) USER_ID) && (USER_ROLE > 0) && (USER_ROLE >= (int) $target_role)) {
        log_activity(lang(array('string' => 'access denied for user to sign out sessions of a higher-role user ({var:1})', 'vars' => array((string) $target_user_id))), USER_USERNAME);
        output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    $target_username = db_value("SELECT user_username FROM user WHERE user_id = '" . $target_user_id . "'");

    if ($session_action === 'revoke') {
        pg_auth_token_revoke($target_selector);
        log_activity(lang(array('string' => 'signed out one device of user ({var:1})', 'vars' => array($target_username))), USER_USERNAME);

    } elseif (($session_action === 'pin') || ($session_action === 'unpin')) {

        // The column arrives with migration 4.17; on a database that has not
        // been upgraded the button simply does nothing rather than erroring.
        if (pg_auth_tokens_have_pin()) {
            db("UPDATE auth_tokens SET pinned = '" . (($session_action === 'pin') ? 1 : 0) . "'
                WHERE selector = '" . escape($target_selector) . "'");

            log_activity(lang(array(
                'string' => (($session_action === 'pin') ? 'locked a device of user ({var:1})' : 'unlocked a device of user ({var:1})'),
                'vars'   => array($target_username))), USER_USERNAME);
        }

    } elseif ($session_action === 'revoke_push') {

        // A native push row is an endpoint at the push broker, which is told
        // to forget it first.
        if (pg_push_has_provider()) {
            $broker_endpoints = db_values("SELECT endpoint FROM push_subscriptions
                WHERE id = '" . $target_push_id . "' AND provider <> ''");

            if ($broker_endpoints) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/push_broker.php');
                pg_push_broker_forget_endpoints($broker_endpoints);
            }
        }

        db("DELETE FROM push_subscriptions WHERE id = '" . $target_push_id . "'");

        log_activity(lang(array('string' => 'stopped notifications on one device of user ({var:1})', 'vars' => array($target_username))), USER_USERNAME);

    } elseif ($session_action === 'test_push') {

        // One device, now, so that "is this actually working" has an answer
        // that does not involve waiting for somebody to place an order. The
        // push carries no text, as every push here does; the device wakes, asks
        // this site what is waiting, and shows whatever that is - the generic
        // wording when nothing is.
        $test_subscription = db_item("SELECT id, user_id, endpoint, p256dh, auth, user_agent, "
            . ((pg_push_has_provider()) ? "provider" : "'' AS provider") . ", "
            . ((pg_push_has_last_error()) ? "last_error" : "'' AS last_error") . "
            FROM push_subscriptions WHERE id = '" . $target_push_id . "'");

        // A native push row shows the person's unread count as its badge.
        $test_badge = ($test_subscription && ((string) $test_subscription['provider'] !== '')) ? pg_push_badge((int) $test_subscription['user_id']) : 0;

        $test_result = ($test_subscription) ? pg_push_send_to_subscription($test_subscription, $test_badge) : array('ok' => false);

        log_activity(lang(array('string' => 'sent a test notification to one device of user ({var:1})', 'vars' => array($target_username))), USER_USERNAME);

        // The outcome travels in the address because the screen answers with a
        // redirect. Only whether it worked: the reason, when there is one, is
        // recorded on the row and shown in the table.
        $send_back .= ((strpos($send_back, '?') !== false) ? '&' : '?')
            . 'push_test=' . (($test_result['ok']) ? 'ok' : 'fail');

    } else {
        pg_auth_token_revoke_user($target_user_id);
        log_activity(lang(array('string' => 'signed out all devices of user ({var:1})', 'vars' => array($target_username))), USER_USERNAME);
    }

    // If that included this very browser's token, the next request ends this
    // session too (token-bound check) - intended.
    go($send_back);
}

// ---------------------------------------------------------------------------
// Listing. ?user=ID narrows to one account (linked from the user screen).
// ---------------------------------------------------------------------------
$filter_user_id = (int) ($_GET['user'] ?? 0);

$where = "WHERE auth_tokens.expires_at > '" . time() . "'" . pg_auth_token_web_sql('auth_tokens.');
if ($filter_user_id > 0) {
    $where .= " AND auth_tokens.user_id = '" . $filter_user_id . "'";
}

// The pinned column arrives with migration 4.17; on a database that has not
// been upgraded yet the query must not name it at all.
$pin_column = pg_auth_tokens_have_pin();

// With a limit of one, refusing new sign-ins already ties the account to a
// single device: the member's only way to another device is to sign out here
// first, and pinning does not stop that either. So the button would promise
// something it cannot add - it is shown inert instead, with the reason
// printed above the table.
// From two devices upward pinning does add something (it stops the member
// freeing a slot by signing out one of their OTHER devices), so it stays live.
$pin_redundant = (pg_device_limit_strict() && (pg_device_limit() === 1));

$sessions = db_items(
    "SELECT
        auth_tokens.selector,
        auth_tokens.user_id,
        auth_tokens.user_agent,
        auth_tokens.ip_address,
        auth_tokens.created_at,
        auth_tokens.last_used_at,
        auth_tokens.expires_at,
        user.user_username,
        user.user_role,
        user.user_password_algo" . ($pin_column ? ", auth_tokens.pinned" : "") . "
    FROM auth_tokens
    LEFT JOIN user ON auth_tokens.user_id = user.user_id
    " . $where . "
    ORDER BY GREATEST(auth_tokens.last_used_at, auth_tokens.created_at) DESC");

// Whether the POST rule above lets the viewer act on an account's rows:
// their own, any as administrator, else only a strictly lower role. Rows it
// would refuse are drawn without their action buttons.
$may_act_on = function ($target_user_id, $target_role) use ($user) {
    return ((int) $target_user_id === (int) USER_ID) || ((int) $user['role'] === 0)
        || (($target_role !== null) && ($target_role !== '') && ((int) $user['role'] < (int) $target_role));
};

// An account name links to edit_user.php only where that screen lets the
// viewer in (never their own account below administrator).
$user_name_cell = function ($target_user_id, $username, $target_role) use ($user) {
    $output_name = h((string) $username);
    if (($target_role !== null) && ($target_role !== '') && pg_can_open_user($user, $target_role)) {
        $output_name = '<a href="edit_user.php?id=' . (int) $target_user_id . '">' . $output_name . '</a>';
    }
    return '<td class="align-middle">' . $output_name . '</td>';
};

// This very browser's selector, to badge "this device".
$current_selector = '';
if (isset($_COOKIE['software']['auth'])) {
    $auth_parts = explode(':', (string) $_COOKIE['software']['auth'], 2);
    $current_selector = (string) $auth_parts[0];
}

$self_url = PATH . SOFTWARE_DIRECTORY . '/view_sessions.php' . (($filter_user_id > 0) ? '?user=' . $filter_user_id : '');

// Live session count per account, for the connected-accounts table below.
$session_counts = array();
$counts_result = db_q(
    "SELECT user_id, COUNT(*) AS live
    FROM auth_tokens
    WHERE expires_at > ?" . pg_auth_token_web_sql() . "
    GROUP BY user_id", array((string) time()));
if ($counts_result) {
    while ($count_row = mysqli_fetch_assoc($counts_result)) {
        $session_counts[(int) $count_row['user_id']] = (int) $count_row['live'];
    }
}

// Every account with an external sign-in (Google, Microsoft, Apple)
// connected to it. Sessions come and go; a connection outlives them, and it
// is the thing an operator has to be able to find - "who can get in with
// Google" is not answerable from a list of current sessions alone.
$connected_accounts = !pg_signin_schema_ready() ? array() : db_items(
    "SELECT user_id, user_username, user_email, user_role, user_password_algo
    FROM user
    WHERE user_id IN (SELECT user_id FROM user_identities)
    ORDER BY user_username");

// The sign-in providers of those accounts and of the sessions' accounts.
$identity_providers = pg_signin_identities_of(array_merge(
    array_column($connected_accounts, 'user_id'),
    array_column($sessions, 'user_id')));

$output_connected_rows = '';
foreach ($connected_accounts as $account) {
    $account_id = (int) $account['user_id'];
    $output_connected_rows .=
        '<tr>'
        . $user_name_cell($account_id, $account['user_username'], $account['user_role'])
        . '<td class="align-middle">' . h((string) $account['user_email']) . '</td>'
        . '<td class="align-middle">' . h(pg_user_role_name($account['user_role'])) . '</td>'
        . '<td class="align-middle">' . pg_connected_account_label(isset($identity_providers[$account_id]) ? $identity_providers[$account_id] : array(), $account['user_password_algo']) . '</td>'
        . '<td class="align-middle">' . (isset($session_counts[$account_id]) ? (int) $session_counts[$account_id] : 0) . '</td>'
        . '<td class="align-middle text-end">' . (pg_can_open_user($user, $account['user_role']) ? '<a href="edit_user.php?id=' . $account_id . '" class="btn btn-sm btn-outline theme-secondary">' . lang('Manage') . '</a>' : '') . '</td>'
        . '</tr>';
}

if ($output_connected_rows === '') {
    $output_connected_rows = '<tr><td colspan="6">' . lang('No connected accounts.') . '</td></tr>';
}

// Devices that have asked to be notified.
//
// A subscription is not a session: it belongs to a browser, survives a closed
// window, and until now had no screen of its own. Listing it here answers the
// question an operator actually has - "what is this account being notified on"
// - and gives them the one control that matters, which is stopping it.
$push_available = pg_push_schema_available();
$push_subscriptions = array();

if ($push_available) {

    $push_where = ($filter_user_id > 0) ? " WHERE push_subscriptions.user_id = '" . $filter_user_id . "'" : '';

    $push_subscriptions = db_items(
        "SELECT
            push_subscriptions.id,
            push_subscriptions.user_id,
            push_subscriptions.user_agent,
            push_subscriptions.created_timestamp,
            push_subscriptions.last_ok_timestamp,
            push_subscriptions.fail_count,
            " . ((pg_push_has_selector()) ? "push_subscriptions.auth_selector," : "'' AS auth_selector,") . "
            " . ((pg_push_has_last_error()) ? "push_subscriptions.last_error," : "'' AS last_error,") . "
            user.user_username,
            user.user_role
        FROM push_subscriptions
        LEFT JOIN user ON push_subscriptions.user_id = user.user_id"
        . $push_where . "
        ORDER BY push_subscriptions.created_timestamp DESC");
}

// Which of them still have a live sign-in behind them. A subscription whose
// session has gone is not an error - a browser can be signed out somewhere the
// software never hears about - but it is worth showing, because that device
// can only be told that something happened, never what.
$push_live_selectors = array();

if (($push_subscriptions) && (pg_push_has_selector())) {

    foreach (db_values("SELECT selector FROM auth_tokens WHERE expires_at > '" . time() . "'" . pg_auth_token_web_sql()) as $live_selector) {
        $push_live_selectors[(string) $live_selector] = true;
    }
}

// What the test button reports back. The redirect carries only whether the
// push was accepted by the push service - whether the device then drew a
// banner is between the device and its owner, and the row's own status column
// carries the reason when there was a failure.
$output_push_test_note = '';

if (isset($_GET['push_test'])) {

    $output_push_test_note = (($_GET['push_test'] === 'ok')
        ? '<div class="alert theme-success">' . lang('A test notification was sent to that device. It can take a few seconds to arrive, and a browser that is completely closed receives it when it is next opened.') . '</div>'
        : '<div class="alert theme-warning">' . lang('The test notification could not be sent. The reason is on the device\'s row, under the delivery column.') . '</div>');
}

$output_push_rows = '';

foreach ($push_subscriptions as $subscription) {

    $subscription_selector = (string) $subscription['auth_selector'];
    $is_this_device = (($current_selector !== '') && ($subscription_selector !== '') && hash_equals($subscription_selector, $current_selector));
    $has_session = (($subscription_selector !== '') && isset($push_live_selectors[$subscription_selector]));

    if (((int) $subscription['fail_count']) > 0) {
        // The notice above the tables sends the reader here for the reason,
        // so the error is printed under the badge rather than in a hover title.
        $last_error = trim((string) $subscription['last_error']);
        $status = '<span class="badge bg-subtle-warning fg-emphasis-warning fw-light">'
            . h(lang(array('string' => '{var:1} failed attempts', 'vars' => array((int) $subscription['fail_count'])))) . '</span>'
            . (($last_error !== '') ? '<div class="small fg-secondary text-break">' . h($last_error) . '</div>' : '');
    } elseif (((int) $subscription['last_ok_timestamp']) > 0) {
        $status = get_relative_time(array('timestamp' => (int) $subscription['last_ok_timestamp']));
    } else {
        $status = '<span class="fg-secondary">' . h(lang('Nothing sent yet')) . '</span>';
    }

    $output_push_rows .=
        '<tr>'
        . $user_name_cell($subscription['user_id'], $subscription['user_username'], $subscription['user_role'])
        . '<td class="align-middle"><span class="no-popover" data-bs-toggle="tooltip" tabindex="0" title="' . h(trim((string) $subscription['user_agent'])) . '">' . h(pg_user_agent_label($subscription['user_agent'])) . '</span>'
        . ($is_this_device ? ' <span class="badge theme-success fw-light">' . h(lang('This device')) . '</span>' : '')
        . '</td>'
        . '<td class="align-middle">'
        . (($subscription_selector === '')
            ? '<span class="fg-secondary" aria-hidden="true">&mdash;</span><div class="small fg-secondary">' . h(lang('This subscription was made before the software started recording which browser a subscription belongs to, so it cannot be matched to a sign-in. Turning notifications off and on again on that device records it.')) . '</div>'
            : ($has_session
                ? '<span class="badge bg-subtle-success fg-emphasis-success fw-light">' . h(lang('Signed in')) . '</span>'
                : '<span class="badge bg-subtle-secondary fg-secondary fw-light">' . h(lang('Signed out')) . '</span><div class="small fg-secondary">' . h(lang('This browser has no live sign-in, so it can only be told that something happened - never what.')) . '</div>'))
        . '</td>'
        . '<td class="align-middle text-nowrap">' . get_absolute_time(array('timestamp' => (int) $subscription['created_timestamp'])) . '</td>'
        . '<td class="align-middle">' . $status . '</td>'
        . '<td class="align-middle text-end">'
        . (!$may_act_on($subscription['user_id'], $subscription['user_role']) ? '' : '<div class="d-inline-flex gap-1">'
        . '<form method="post" action="view_sessions.php" style="margin:0">' . get_token_field()
        . '<input type="hidden" name="pg_session_action" value="test_push"/>'
        . '<input type="hidden" name="pg_push_id" value="' . (int) $subscription['id'] . '"/>'
        . '<input type="hidden" name="send_back" value="' . h($self_url) . '"/>'
        . '<button type="submit" class="btn btn-sm btn-outline theme-secondary no-popover" data-bs-toggle="tooltip" title="' . h(lang('Sends one notification to this device now, so you can see whether it arrives.')) . '">' . h(lang('Test')) . '</button>'
        . '</form>'
        . '<form method="post" action="view_sessions.php" style="margin:0">' . get_token_field()
        . '<input type="hidden" name="pg_session_action" value="revoke_push"/>'
        . '<input type="hidden" name="pg_push_id" value="' . (int) $subscription['id'] . '"/>'
        . '<input type="hidden" name="send_back" value="' . h($self_url) . '"/>'
        . '<button type="submit" class="btn btn-sm btn-outline theme-danger no-popover" data-bs-toggle="tooltip" title="' . h(lang('The device stops receiving notifications. Whoever uses it can turn them on again from Notifications in their own panel.')) . '">' . h(lang('Stop')) . '</button>'
        . '</form>'
        . '</div>')
        . '</td>'
        . '</tr>';
}

if ($output_push_rows === '') {
    $output_push_rows = '<tr><td colspan="6">' . lang('No device is subscribed to notifications.') . '</td></tr>';
}

$output_rows = '';
foreach ($sessions as $s) {
    $is_current = (($current_selector !== '') && hash_equals((string) $s['selector'], $current_selector));
    $fresh = max((int) $s['last_used_at'], (int) $s['created_at']);
    $is_pinned = ($pin_column && isset($s['pinned']) && (((int) $s['pinned']) === 1));
    // get_relative_time() returns a <time> element, not plain text: escaping
    // it printed the markup instead of the date.
    $last = ((time() - $fresh) < 300)
        ? '<span class="badge theme-success fw-light">' . h(lang('Online')) . '</span>'
        : get_relative_time(array('timestamp' => $fresh));
    $output_rows .=
        '<tr>'
        . $user_name_cell($s['user_id'], $s['user_username'], $s['user_role'])
        . '<td class="align-middle"><span class="no-popover" data-bs-toggle="tooltip" tabindex="0" title="' . h(trim((string) $s['user_agent'])) . '">' . h(pg_user_agent_label($s['user_agent'])) . '</span>'
        . ($is_current ? ' <span class="badge theme-success fw-light">' . h(lang('This device')) . '</span>' : '')
        . ($is_pinned ? ' <span class="badge theme-secondary fw-light"><i class="bi bi-pin-angle-fill" aria-hidden="true"></i> ' . h(lang('Locked')) . '</span><div class="small fg-secondary">' . h(lang('Locked by the site owner: the device limit cannot evict it and the member cannot sign it out.')) . '</div>' : '')
        . '</td>'
        . '<td class="align-middle">' . pg_connected_account_label(isset($identity_providers[(int) $s['user_id']]) ? $identity_providers[(int) $s['user_id']] : array(), $s['user_password_algo']) . '</td>'
        . '<td class="align-middle">' . h((string) $s['ip_address']) . '</td>'
        . '<td class="align-middle text-nowrap">' . get_absolute_time(array('timestamp' => (int) $s['created_at'])) . '</td>'
        . '<td class="align-middle">' . $last . '</td>'
        . '<td class="align-middle text-nowrap">' . get_absolute_time(array('timestamp' => (int) $s['expires_at'])) . '</td>'
        . '<td class="align-middle text-end">'
        . (!$may_act_on($s['user_id'], $s['user_role']) ? '' : '<div class="d-inline-flex gap-1">'
        . ($pin_column
            ? (($pin_redundant && !$is_pinned)
                // Not disabled: a disabled button takes no focus and no
                // pointer, so its reason could not be reached. The reason is
                // printed once above the table and named by every such button.
                ? ('<button type="button" class="btn btn-sm btn-outline theme-secondary pg-btn-inert" aria-disabled="true" aria-describedby="pg_pin_redundant_reason"><i class="bi bi-pin-angle me-1" aria-hidden="true"></i>' . h(lang('Lock')) . '</button>')
                : ('<form method="post" action="view_sessions.php" style="margin:0">' . get_token_field()
                . '<input type="hidden" name="pg_session_action" value="' . ($is_pinned ? 'unpin' : 'pin') . '"/>'
                . '<input type="hidden" name="pg_selector" value="' . h((string) $s['selector']) . '"/>'
                . '<input type="hidden" name="send_back" value="' . h($self_url) . '"/>'
                . '<button type="submit" class="btn btn-sm btn-outline theme-secondary no-popover" data-bs-toggle="tooltip" title="' . h($is_pinned
                    ? lang('Unlocks this session: the device limit may sign it out again when the account is full, and the member can sign it out from their own screen.')
                    : lang('Locks this session: the device limit cannot sign it out and the member cannot sign it out from their own screen. Different from the setting "Refuse new sign-ins when the limit is full", which only stops new devices.')) . '">'
                . '<i class="bi ' . ($is_pinned ? 'bi-unlock' : 'bi-pin-angle') . ' me-1"></i>'
                . h($is_pinned ? lang('Unlock') : lang('Lock')) . '</button></form>'))
            : '')
        . '<form method="post" action="view_sessions.php" style="margin:0">' . get_token_field()
        . '<input type="hidden" name="pg_session_action" value="revoke"/>'
        . '<input type="hidden" name="pg_selector" value="' . h((string) $s['selector']) . '"/>'
        . '<input type="hidden" name="send_back" value="' . h($self_url) . '"/>'
        . '<button type="submit" class="btn btn-sm btn-outline theme-danger" data-confirm-content="' . h($is_current
            ? lang('Sign out this session? It is this browser, so you are signed out of the panel too.')
            : lang(array('string' => 'Sign out this session of {var:1}? They have to sign in again on that device.', 'vars' => array((string) $s['user_username'])))) . '">' . lang('Sign out') . '</button>'
        . '</form>'
        . '</div>')
        . '</td>'
        . '</tr>';
}

if ($output_rows === '') {
    $output_rows = '<tr><td colspan="8">' . lang('No active sessions.') . '</td></tr>';
}

// The trail carries real ancestry only, which this screen has just one of:
// the whole list, when it has been narrowed to a single account. The settings
// are not above it -- they are a dialog that opens over whatever is on screen,
// and the back control at the head of the strip is what offers them.
$breadcrumb = array();
$sessions_heading = lang('All sessions');

if ($filter_user_id > 0) {
    $breadcrumb[] = array('label' => lang('All sessions'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_sessions.php');

    // An account that does not exist (any more) gets no empty crumb: the
    // trail ends at the whole list, which is what the link leads back to.
    $filter_username = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . $filter_user_id . "'");
    if ($filter_username !== '') {
        $breadcrumb[] = array('label' => $filter_username);
        $sessions_heading = lang(array('string' => 'Sessions of {var:1}', 'vars' => array($filter_username)));
    }
}

echo pg_page_shell(array(
    'title' => lang('Sessions and connected accounts'),
    'extra classes' => 'users pg-measure-list',
    'icon' => 'devices',
    'heading' => lang('Sessions and connected accounts'),
    'heading_description' => lang('Active sign-ins on all accounts'),
    'breadcrumb' => $breadcrumb,
));

print '<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="row mb-3 flex-wrap">
                <div class="col-12 text-center md:text-start">
                    <h2 class="d-inline-block">' . h($sessions_heading) . '</h2>
                </div>
            </div>
            <div class="alert theme-secondary">' . lang('Every sign-in carries a session token and is listed here. Sessions started before this feature are bound automatically on their next request.') . '</div>
            ' . (($pin_column && $pin_redundant) ? '<p class="form-text" id="pg_pin_redundant_reason">' . h(lang('With a limit of one, the setting "Refuse new sign-ins when the limit is full" already keeps every account on this site to a single device, so locking a session adds nothing here. It becomes useful with a limit of two or more, where it stops the member freeing a slot by signing out one of their other devices.')) . '</p>' : '') . '
            <div class="card my-7">
                <div class="card-body p-0 position-relative">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 w-100">
                            <thead>
                                <tr>
                                    <th>' . lang('User') . '</th>
                                    <th>' . lang('Device') . '</th>
                                    <th>' . lang('Connected account') . '</th>
                                    <th>' . lang('IP address') . '</th>
                                    <th>' . lang('Created') . '</th>
                                    <th>' . lang('Last used') . '</th>
                                    <th>' . lang('Expires') . '</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>' . $output_rows . '</tbody>
                        </table>
                    </div>
                </div>
            </div>
' . (($push_available) ? '
            <div class="row mb-3 flex-wrap mt-7">
                <div class="col-12 text-center md:text-start">
                    <h2 class="d-inline-block">' . lang('Notification subscriptions') . '</h2>
                </div>
            </div>
            ' . $output_push_test_note . '
            <div class="alert theme-secondary">' . lang('Every browser an operator turned notifications on in is listed here. A subscription belongs to the browser rather than to the sign-in, so it survives a closed window; signing out of a device ends it, and so does Stop on its row.') . '</div>
            <div class="card my-7">
                <div class="card-body p-0 position-relative">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 w-100">
                            <thead>
                                <tr>
                                    <th>' . lang('User') . '</th>
                                    <th>' . lang('Device') . '</th>
                                    <th>' . lang('Sign-in') . '</th>
                                    <th>' . lang('Subscribed') . '</th>
                                    <th>' . lang('Last delivery') . '</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>' . $output_push_rows . '</tbody>
                        </table>
                    </div>
                </div>
            </div>
' : '') . '
            <div class="row mb-3 flex-wrap mt-7">
                <div class="col-12 text-center md:text-start">
                    <h2 class="d-inline-block">' . lang('Connected accounts') . '</h2>
                </div>
            </div>
            <div class="alert theme-secondary">' . lang('Accounts that can sign in through an external provider. The connection is tied to the provider account itself, not to the email address, and it outlives any session - remove it on the user screen.') . '</div>
            <div class="card my-7">
                <div class="card-body p-0 position-relative">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 w-100">
                            <thead>
                                <tr>
                                    <th>' . lang('User') . '</th>
                                    <th>' . lang('Email') . '</th>
                                    <th>' . lang('Role') . '</th>
                                    <th>' . lang('Connected account') . '</th>
                                    <th>' . lang('Sessions') . '</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>' . $output_connected_rows . '</tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>';

echo output_footer();
