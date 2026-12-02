<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An application key that may send Workspace e-mail by itself: the rule the
 * send gate (ws_api_mail_send_gate()) asks. An application is allowed per
 * mailbox (api_apps.mail_send_boxes, ws_mail_boxes ids, comma separated;
 * empty: not allowed) and up to a number of mails a day
 * (api_apps.mail_send_daily). A key that is not allowed keeps drafts.
 *
 * Pure: the caller reads the application's row and counts its out items of
 * the day (ws_mail_items.sent_app_id).
 *
 * Loaded by includes/workspace/api_mail.php, Application Access
 * (api_settings.php) and the mailbox removal (mail_settings.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The daily limit Application Access offers first, and its bounds.
define('PG_APP_MAIL_SEND_DAILY_DEFAULT', 50);
define('PG_APP_MAIL_SEND_DAILY_MIN', 1);
define('PG_APP_MAIL_SEND_DAILY_MAX', 500);

/**
 * The mailbox ids an application may send from, read from its stored list:
 * positive whole numbers only, each once, in the stored order.
 *
 * @param mixed $stored api_apps.mail_send_boxes
 * @return int[]
 */
function pg_app_mail_send_boxes($stored)
{
    $boxes = array();

    if (!is_string($stored) && !is_int($stored)) {
        return $boxes;
    }

    foreach (explode(',', (string) $stored) as $part) {
        $part = trim($part);

        if (($part === '') || !ctype_digit($part)) {
            continue;
        }

        $id = (int) $part;

        if (($id > 0) && !in_array($id, $boxes, true)) {
            $boxes[] = $id;
        }
    }

    return $boxes;
}

/**
 * Whether an application key may send one more mail from a mailbox by
 * itself: 'allowed', 'not_allowed' (no mailbox list, or the box is not in
 * it) or 'daily' (the day's mails reached the daily limit; a limit of 0
 * lets none through).
 *
 * @param array $app        the application's row: mail_send_boxes, mail_send_daily
 * @param int   $box_id     the mailbox the mail leaves from
 * @param int   $sent_today the application's out items of the site's calendar day, failed ones included
 * @return string
 */
function pg_app_mail_send_verdict($app, $box_id, $sent_today)
{
    $app = is_array($app) ? $app : array();
    $box_id = (int) $box_id;

    if (($box_id <= 0) || !in_array($box_id, pg_app_mail_send_boxes($app['mail_send_boxes'] ?? ''), true)) {
        return 'not_allowed';
    }

    $daily = max(0, (int) ($app['mail_send_daily'] ?? 0));

    if (max(0, (int) $sent_today) >= $daily) {
        return 'daily';
    }

    return 'allowed';
}

/**
 * A typed daily limit: a whole number from PG_APP_MAIL_SEND_DAILY_MIN to
 * PG_APP_MAIL_SEND_DAILY_MAX, else false.
 *
 * @param mixed $value
 * @return int|false
 */
function pg_app_mail_send_daily_in($value)
{
    if (is_int($value)) {
        $value = (string) $value;
    }

    if (!is_string($value)) {
        return false;
    }

    $value = trim($value);

    if (($value === '') || !ctype_digit($value) || (strlen($value) > 4)) {
        return false;
    }

    $value = (int) $value;

    return (($value >= PG_APP_MAIL_SEND_DAILY_MIN) && ($value <= PG_APP_MAIL_SEND_DAILY_MAX)) ? $value : false;
}

/**
 * The stored list kept to the mailboxes that still exist, in its order, as
 * it is stored. A removed mailbox leaves the list.
 *
 * @param mixed $stored  api_apps.mail_send_boxes
 * @param int[] $box_ids the e-mail mailboxes there are
 * @return string
 */
function pg_app_mail_send_keep($stored, $box_ids)
{
    $box_ids = array_map('intval', is_array($box_ids) ? $box_ids : array());

    return implode(',', array_values(array_filter(pg_app_mail_send_boxes($stored), function ($id) use ($box_ids) {
        return in_array($id, $box_ids, true);
    })));
}

/**
 * What Application Access's save writes into the two columns, from the
 * posted switch, mailboxes and daily limit: array('boxes' => string,
 * 'daily' => int), or array('error' => 'boxes' | 'daily') and nothing is
 * written. Off clears both columns at once; on needs one mailbox at least
 * of $box_ids and a daily limit within the bounds.
 *
 * @param mixed $on     the posted switch ('1' on)
 * @param mixed $boxes  the posted mailbox ids, comma separated
 * @param mixed $daily  the posted daily limit
 * @param int[] $box_ids the e-mail mailboxes there are
 * @return array
 */
function pg_app_mail_send_posted($on, $boxes, $daily, $box_ids)
{
    if ((string) (is_scalar($on) ? $on : '') !== '1') {
        return array('boxes' => '', 'daily' => 0);
    }

    $kept = pg_app_mail_send_keep(is_scalar($boxes) ? (string) $boxes : '', $box_ids);

    if ($kept === '') {
        return array('error' => 'boxes');
    }

    $daily = pg_app_mail_send_daily_in($daily);

    if ($daily === false) {
        return array('error' => 'daily');
    }

    return array('boxes' => $kept, 'daily' => $daily);
}

/**
 * What a save changed, for the Site Log: 'on' (allowed now, or its mailboxes
 * or limit changed), 'off' (no longer allowed) or '' (as before).
 *
 * @param array $before mail_send_boxes, mail_send_daily as stored
 * @param array $after  boxes, daily as written
 * @return string
 */
function pg_app_mail_send_change($before, $after)
{
    $before_boxes = pg_app_mail_send_boxes($before['mail_send_boxes'] ?? '');
    $after_boxes = pg_app_mail_send_boxes($after['boxes'] ?? '');

    if (!$after_boxes) {
        return $before_boxes ? 'off' : '';
    }

    if (($before_boxes === $after_boxes) && ((int) ($before['mail_send_daily'] ?? 0) === (int) ($after['daily'] ?? 0))) {
        return '';
    }

    return 'on';
}

/**
 * The queries that take a removed mailbox out of every application's list;
 * an application left with none is no longer allowed, so its limit is
 * cleared too.
 *
 * @param int $box_id
 * @return string[] SQL
 */
function pg_app_mail_send_drop_box_queries($box_id)
{
    $box_id = (int) $box_id;

    if ($box_id <= 0) {
        return array();
    }

    return array(
        "UPDATE api_apps SET mail_send_boxes = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', mail_send_boxes, ','), '," . $box_id . ",', ','))
            WHERE FIND_IN_SET('" . $box_id . "', mail_send_boxes) > 0",
        "UPDATE api_apps SET mail_send_daily = 0 WHERE mail_send_boxes = '' AND mail_send_daily <> 0",
    );
}

/**
 * What GET /auth/me tells a caller about sending e-mail, so it does not
 * learn it from a refusal. A device session or an OAuth connection sends as
 * the person: allowed, and the person's own mailbox rights decide (box_ids
 * null). An application key sends only from its listed mailboxes that are
 * still e-mail mailboxes, while the day's mails are under its limit.
 *
 * @param bool  $person     a device session or an OAuth connection
 * @param array $app        the application's row: mail_send_boxes, mail_send_daily
 * @param int[] $box_ids    the e-mail mailboxes there are
 * @param int   $sent_today the application's out items of the site's calendar day
 * @return array as, allowed, box_ids, daily_limit, sent_today
 */
function pg_app_mail_send_reach($person, $app, $box_ids, $sent_today)
{
    if ($person) {
        return array('as' => 'person', 'allowed' => true, 'box_ids' => null, 'daily_limit' => null, 'sent_today' => null);
    }

    $app = is_array($app) ? $app : array();
    $boxes = array_values(array_intersect(pg_app_mail_send_boxes($app['mail_send_boxes'] ?? ''), array_map('intval', (array) $box_ids)));
    $daily = max(0, (int) ($app['mail_send_daily'] ?? 0));
    $sent = max(0, (int) $sent_today);

    return array('as' => 'application', 'allowed' => ($boxes !== array()) && ($sent < $daily), 'box_ids' => $boxes, 'daily_limit' => $daily, 'sent_today' => $sent);
}

/**
 * Whether the day's mails have reached an application's daily limit, so the
 * person it acts for is told: only for an application allowed to send (a
 * limit above 0). Pure.
 *
 * @param int $daily      api_apps.mail_send_daily
 * @param int $sent_today the application's out items of the site's calendar day
 * @return bool
 */
function pg_app_mail_send_limit_reached($daily, $sent_today)
{
    return ((int) $daily > 0) && ((int) $sent_today >= (int) $daily);
}
