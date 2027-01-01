<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Store credit that ends: why the notice of it is no longer due when its mail
 * is about to go (the card is spent, taken back or over, or its customer's
 * account is disabled), and the cancelling of the campaign that held it.
 * Loaded by what sends such a mail, not on every request.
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
 * Why nobody is told any more that a card ends: it is spent, taken back or
 * over, or its customer cannot sign in to spend it. Asked by a campaign
 * profile's mail and by a flow's e-mail box.
 *
 * @param array|null $content pg_credit_mail_content()
 * @param int        $now
 * @return string '' while the notice is due
 */
function pg_credit_expiring_not_due($content, $now)
{
    if (!$content || !pg_credit_card_open($content['card'], $now)) {
        return lang('The store credit was spent or has ended, so nothing was sent.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');

    return pg_email_campaign_account_disabled('credit_expiring', (string) $content['card']['user_email'])
        ? lang('The customer\'s account is disabled, so nothing was sent.') : '';
}

/**
 * Cancels a credit_expiring campaign about to be sent when its card is no
 * longer one to be told about. Its recipient goes on waiting and keeps the
 * reason, so the list of sent messages reads Cancelled with it: marked as
 * suppressed it read Blocked, as if the address had bounced. A mail on its
 * way out is left to the run that took it.
 *
 * @param int    $campaign_id
 * @param int    $card_id
 * @param int    $now
 * @param string $log_user
 * @return string the reason, '' when the mail is still due
 */
function pg_credit_expiring_close_campaign($campaign_id, $card_id, $now, $log_user)
{
    if (!pg_credit_ready()) {
        return '';
    }

    $why = pg_credit_expiring_not_due(pg_credit_mail_content((int) $card_id), (int) $now);

    if ($why === '') {
        // Put back to Scheduled after its account was opened again: the mail
        // goes now, so the row no longer says that nothing was sent.
        if (pg_email_retry_ready()) {
            db(
                "UPDATE email_recipients
                SET last_error = ''
                WHERE
                    (email_campaign_id = '" . (int) $campaign_id . "')
                    AND (complete = '0')
                    AND (attempts = 0)
                    AND (last_error != '')");
        }

        return '';
    }

    db(
        "UPDATE email_campaigns
        SET
            status = 'cancelled',
            last_modified_user_id = '" . (defined('USER_ID') ? (int) USER_ID : 0) . "',
            last_modified_timestamp = '" . (int) $now . "'
        WHERE
            (id = '" . (int) $campaign_id . "')
            AND (status = 'ready')");

    // Of two runs, the one that changed the row goes on.
    if (mysqli_affected_rows(db::$con) !== 1) {
        return $why;
    }

    if (pg_email_retry_ready()) {
        db(
            "UPDATE email_recipients
            SET last_error = '" . e(pg_mail_clip($why, 500)) . "'
            WHERE
                (email_campaign_id = '" . (int) $campaign_id . "')
                AND (complete = '0')
                AND (claimed_at = 0)");
    }

    log_activity(pg_log_lang(array(
        'string' => 'The mail about store credit card #{var:1} was not sent: {var:2}',
        'vars'   => array((int) $card_id, $why),
    )), $log_user);

    return $why;
}

/**
 * pg_credit_expiring_close_campaign() for every such campaign that is due,
 * before the campaign job takes its recipients.
 *
 * @param int    $now
 * @param string $log_user
 * @return int  campaigns closed
 */
function pg_credit_expiring_close_not_due($now, $log_user)
{
    if (!pg_credit_ready()) {
        return 0;
    }

    $closed = 0;

    foreach ((array) db_items(
        "SELECT email_campaigns.id, email_campaigns.action_item_id
        FROM email_campaigns
        WHERE
            (email_campaigns.action = 'credit_expiring')
            AND (email_campaigns.status = 'ready')
            AND (email_campaigns.start_time <= NOW())
            AND EXISTS (
                SELECT 1 FROM email_recipients
                WHERE (email_recipients.email_campaign_id = email_campaigns.id)
                AND (email_recipients.complete = '0')" . (pg_email_retry_ready() ? " AND (email_recipients.claimed_at = 0)" : '') . ")
        ORDER BY email_campaigns.id") as $campaign) {
        if (pg_credit_expiring_close_campaign($campaign['id'], $campaign['action_item_id'], $now, $log_user) !== '') {
            $closed++;
        }
    }

    return $closed;
}
