<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who is told that a connected account stopped (connect_accounts.status
 * 'reauth': the provider no longer accepts the permission) and has to be
 * connected again. One of the site's own accounts raises the operations
 * alert 'connection_stopped'; a person's own account writes a bell row for
 * that person alone. Both are told once a stop, name the provider and the
 * account, open the account's place, and go when the account is connected
 * again or removed.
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
 * The panel screen where an account is connected again. One of the site's:
 * its provider's page or drawer on Connections, an MCP server's drawer of
 * Site Settings. A person's own: the screen that asked them to connect it, ''
 * when no screen does. Pure.
 *
 * @param string   $provider_key
 * @param string[] $purposes
 * @param int      $user_id 0 for the site's own account
 * @return string relative to the software directory
 */
function pg_connect_stopped_place($provider_key, array $purposes, $user_id)
{
    $provider_key = (string) $provider_key;
    $mcp = preg_match('/^mcp_([0-9]+)$/', $provider_key, $match) ? (int) $match[1] : 0;

    if ((int) $user_id > 0) {
        $places = array(
            'calendar_sync' => 'workspace_calendar_feed.php#ws-calendar-sync',
            'notes'         => 'workspace_notes.php',
            'file_picker'   => 'view_folders.php?view=files&upload=1',
            'mcp'           => 'workspace.php',
        );

        foreach ($places as $purpose => $place) {
            if (in_array($purpose, $purposes, true)) {
                return $place;
            }
        }

        return '';
    }

    if ($mcp > 0) {
        return 'settings_workspace_assistants.php#pgset-ws-mcp-' . $mcp;
    }

    // The providers with a page of their own; the others open as a drawer.
    if (in_array($provider_key, array('google', 'microsoft', 'github', 'xero', 'quickbooks', 'parasut'), true)) {
        return 'connections.php?service=' . $provider_key;
    }

    return preg_match('/^[a-z0-9_]+$/', $provider_key) ? 'connections.php#connections-' . $provider_key : 'connections.php';
}

/**
 * The place of one of the site's accounts, '' when it is gone.
 *
 * @param int $id
 * @return string
 */
function pg_connect_stopped_url($id)
{
    $account = ((int) $id > 0) ? pg_connect_account((int) $id) : null;

    return is_array($account) ? pg_connect_stopped_place($account['provider'], $account['purposes'], $account['user_id']) : '';
}

/**
 * What stopped, in a sentence: the provider, the account and the features
 * that wait. Plain text.
 *
 * @param array $account pg_connect_account_public()
 * @return string
 */
function pg_connect_stopped_text($account)
{
    $provider = pg_connect_provider($account['provider']);
    $uses = array();

    foreach ($account['purposes'] as $key) {
        // The base permission names no feature.
        $purpose = ($key === 'account') ? null : pg_connect_purpose($key);

        if (is_array($purpose)) {
            $uses[] = (string) $purpose['label'];
        }
    }

    $vars = array(is_array($provider) ? (string) $provider['label'] : (string) $account['provider'], (string) $account['label'], implode(', ', $uses));

    return $uses
        ? lang(array('string' => '{var:1}, {var:2}: the permission was withdrawn or has ended. Waiting until it is connected again: {var:3}.', 'vars' => $vars))
        : lang(array('string' => '{var:1}, {var:2}: the permission was withdrawn or has ended.', 'vars' => $vars));
}

/**
 * The subject the operations alert is kept under, one per account.
 *
 * @param int $id
 * @return string
 */
function pg_connect_stopped_subject($id)
{
    return 'account' . (int) $id;
}

/**
 * Tells that an account stopped. Called once a stop, by the call that found
 * it (pg_connect_mark_reauth()).
 *
 * @param array $row a connect_accounts row
 * @return bool whether somebody was told
 */
function pg_connect_stopped_tell($row)
{
    $account = pg_connect_account_public($row);

    if ($account['user_id'] === 0) {
        $told = pg_ops_alert('connection_stopped', pg_connect_stopped_text($account), pg_connect_stopped_subject($account['id']), $account['id']);

        return !empty($told['sent']);
    }

    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (!pg_notification_targets_available()) {
        return false;
    }

    // The words are made when the row is shown, in the reader's language
    // (pg_connect_stopped_bell_display()).
    return (bool) db_q("INSERT INTO notifications (action, type, title, order_total, target_user_id, reference_id, user, readed, timestamp)
        VALUES ('connection_stopped', 'warning', ?, ?, ?, ?, 'system', '0', UNIX_TIMESTAMP())",
        array(mb_substr($account['label'], 0, 250, 'UTF-8'), mb_substr($account['provider'], 0, 100, 'UTF-8'), (string) $account['user_id'], (string) $account['id']));
}

/**
 * The condition on notifications that keeps the operations alerts raised for
 * an account: the row's product_id carries the account, as pg_ops_alert()
 * was given it. Pure.
 *
 * @param int $id
 * @return string
 */
function pg_connect_stopped_alert_where($id)
{
    return "(action = 'ops') AND (order_total = 'connection_stopped') AND (product_id = '" . (int) $id . "')";
}

/**
 * An account was connected again or removed: what was told of it goes, and
 * its next stop is told again, on the same day too.
 *
 * @param int $id
 * @return void
 */
function pg_connect_stopped_clear($id)
{
    $id = (int) $id;

    if ($id <= 0) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');

    pg_notification_delete_for_record('connection', $id);

    $rows = db_values("SELECT id FROM notifications WHERE " . pg_connect_stopped_alert_where($id));

    if ($rows) {
        pg_notification_delete($rows);
    }

    $key = pg_ops_alert_key('connection_stopped', pg_connect_stopped_subject($id));
    $state = pg_ops_alert_state();

    if (is_array($state) && isset($state['sent'][$key])) {
        pg_ops_alert_state(function ($state) use ($key) {
            unset($state['sent'][$key]);

            return $state;
        });
    }
}

/**
 * Whether one of the site's accounts is stopped and its alert went out, so
 * another alert for the same cause (the remote backup copy, the e-mail that
 * cannot be sent) is left out. An account that stopped while alerts were off
 * was never told, and the other alert goes.
 *
 * @param int $id
 * @param int $within only when it was told in the last so many seconds; 0 for
 *                    whenever
 * @return bool
 */
function pg_connect_stopped_told($id, $within = 0)
{
    $account = ((int) $id > 0) ? pg_connect_account((int) $id) : null;

    if (!is_array($account) || ($account['status'] !== 'reauth') || ($account['user_id'] !== 0)) {
        return false;
    }

    $state = pg_ops_alert_state();
    $key = pg_ops_alert_key('connection_stopped', pg_connect_stopped_subject($id));
    $sent = max(
        is_array($state) ? (int) ($state['sent'][$key] ?? 0) : 0,
        (int) db_value("SELECT MAX(timestamp) FROM notifications WHERE " . pg_connect_stopped_alert_where($id)));

    return ($sent > 0) && (((int) $within === 0) || ((time() - $sent) < (int) $within));
}

/**
 * The words of the bell row of a person's own account. Plain text: the
 * caller escapes it.
 *
 * @param array $notification title (the account), order_total (the
 *                            provider), reference_id (the account's id)
 * @return array title, description, url
 */
function pg_connect_stopped_bell_display($notification)
{
    $account = pg_connect_account((int) ($notification['reference_id'] ?? 0));

    if (!is_array($account)) {
        $account = array(
            'provider' => (string) ($notification['order_total'] ?? ''),
            'label'    => (string) ($notification['title'] ?? ''),
            'purposes' => array(),
            'user_id'  => (int) ($notification['target_user_id'] ?? 0),
        );
    }

    $place = pg_connect_stopped_place($account['provider'], $account['purposes'], $account['user_id']);

    return array(
        'title'       => lang('Your connected account has to be connected again'),
        'description' => pg_connect_stopped_text($account),
        'url'         => ($place !== '') ? $place : '#!',
    );
}

/**
 * The start of the error an e-mail keeps when a stopped account refused it
 * (pg_mail_connection_deliver(): the account, the provider's refusal).
 * Pure.
 *
 * @param array $account label
 * @return string
 */
function pg_connect_stopped_mail_error($account)
{
    return $account['label'] . ': invalid_grant';
}

/**
 * What the check of e-mails that cannot be sent (pg_ops_alerts_check_mail())
 * leaves out of its count: those refused because the account they leave
 * through stopped, once that stop was told, also while they stand in the
 * queue after it was connected again.
 *
 * @return string a condition on mail_outbox starting with AND, or ''
 */
function pg_connect_stopped_mail_sql()
{
    $sql = '';

    foreach (pg_connect_accounts(array('user_id' => 0)) as $account) {
        if (!in_array('mail', $account['purposes'], true) && !in_array('mail_read', $account['purposes'], true)) {
            continue;
        }

        if (($account['status'] === 'reauth') && !pg_connect_stopped_told($account['id'])) {
            continue;
        }

        // AADSTS65001 is no stop (pg_connect_grant_lost()).
        $sql .= " AND NOT ((LOCATE('" . e(pg_connect_stopped_mail_error($account)) . "', last_error) = 1) AND (LOCATE('AADSTS65001', last_error) = 0))";
    }

    return $sql;
}
