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
 * Loaded by includes/workspace/api_mail.php.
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
