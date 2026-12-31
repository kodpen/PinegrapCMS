<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Store credit mails and expiry (2026.11.0): the campaign profile actions
 * credit_issued (sent when a card is written for a customer) and
 * credit_expiring (sent once, PG_CREDIT_EXPIRING_DAYS before a card ends),
 * their mail-merge fields, and the general job's passes: the notices whose
 * moment fell since the last pass, and the cards whose end has come, which
 * are closed with a note line and an audit line. No column: the notice pass
 * keeps its last pass time in config_text credit_mails_at.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Days before a card ends that its customer is told. */
define('PG_CREDIT_EXPIRING_DAYS', 14);

/** Cards one expiry pass closes at most; the next pass takes the rest. */
define('PG_CREDIT_EXPIRE_BATCH', 200);

/**
 * The campaign profile actions of store credit, in the order the form lists
 * them.
 *
 * @return string[]
 */
function pg_credit_mail_actions()
{
    return array('credit_issued', 'credit_expiring');
}

/**
 * Whether both action columns take the actions: an ENUM the upgrade has not
 * widened stores a value it does not list as '', plain text takes it.
 *
 * @return bool
 */
function pg_credit_mail_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_credit_ready();

        foreach (array('email_campaign_profiles', 'email_campaigns') as $table) {
            $column = $ready ? db_item("SHOW COLUMNS FROM " . $table . " WHERE Field = 'action'") : null;
            $ready = $ready && is_array($column) && (preg_match("/^varchar\\(|'credit_expiring'/i", (string) ($column['Type'] ?? '')) === 1);
        }
    }

    return $ready;
}

/**
 * The mail-merge fields a store credit profile fills in, as the profile
 * form lists them.
 *
 * @return array field name => what it holds
 */
function pg_credit_mail_field_meanings()
{
    return array(
        'credit_amount'      => lang('the amount of the card'),
        'credit_left'        => lang('what is left on the card'),
        'credit_balance'     => lang('the customer\'s whole store credit balance'),
        'credit_source'      => lang('where the credit came from (reward points, refund, issued by staff)'),
        'credit_reason'      => lang('the reason given for the credit'),
        'credit_last_day'    => lang('the last day the card can be used, empty when it never ends'),
        'credit_name'        => lang('the customer\'s name'),
        'credit_account_url' => lang('a link to the customer\'s account page'),
    );
}

/**
 * The mail-merge fields of a card (pure), every one of
 * pg_credit_mail_field_meanings() in the shape replace_variables() takes.
 *
 * @param array $values  amount, left, balance, source, reason, last_day,
 *                       name, account_url (text)
 * @return array
 */
function pg_credit_mail_fields(array $values)
{
    $fields = array();

    foreach (array_keys(pg_credit_mail_field_meanings()) as $name) {
        $fields[] = array(
            'name' => $name,
            'data' => (string) ($values[substr($name, strlen('credit_'))] ?? ''),
            'type' => '',
        );
    }

    return $fields;
}

/**
 * The moment a card's expiring notice is due (pure): PG_CREDIT_EXPIRING_DAYS
 * before its end, 0 when it never ends.
 *
 * @param int $expires_at
 * @return int
 */
function pg_credit_expiring_moment($expires_at)
{
    $expires_at = (int) $expires_at;

    return ($expires_at > 0) ? $expires_at - PG_CREDIT_EXPIRING_DAYS * 86400 : 0;
}

/**
 * Whether a card's expiring notice is due in this pass (pure): its moment
 * fell in (last, now], the card can still pay (not ended, something left,
 * no expiration_date staff set on the gift card screen gone by) and was
 * written before the moment (a card given with less than the notice period
 * left is told nothing more: the issued mail named its last day).
 *
 * @param array $card  balance, expires_at, expiration_date, created_timestamp
 * @param int   $last  the previous pass
 * @param int   $now
 * @return bool
 */
function pg_credit_expiring_due(array $card, $last, $now)
{
    $expires = (int) ($card['expires_at'] ?? 0);
    $moment = pg_credit_expiring_moment($expires);

    return ($moment > 0)
        && ($moment > (int) $last)
        && ($moment <= (int) $now)
        && pg_credit_card_open($card, (int) $now)
        && ((int) ($card['created_timestamp'] ?? 0) <= $moment);
}

/**
 * The start of the window a pass reads (pure): the stored pass time, no
 * further back than the notice period after a long stop (a job stopped or
 * maintenance mode holding the notices, pg_credit_mails_run()), so a notice
 * whose card is still open is not lost; a first pass looks back one job
 * tick.
 *
 * @param string $stored  config_text credit_mails_at
 * @param int    $now
 * @return int
 */
function pg_credit_mail_window_start($stored, $now)
{
    $now = (int) $now;

    return ((string) $stored !== '') ? max((int) $stored, $now - PG_CREDIT_EXPIRING_DAYS * 86400) : $now - 900;
}

/**
 * A customer's card and the mail-merge fields it gives as it stands now:
 * what its mail says when it is written and, while the mail waits, what it
 * says when it goes out (includes/fn/campaign_present_text.php).
 *
 * @param int $card_id
 * @return array|null  card, fields; null without a customer or an address
 */
function pg_credit_mail_content($card_id)
{
    $card = db_item(
        "SELECT
            gift_cards.id,
            gift_cards.user_id,
            gift_cards.kind,
            gift_cards.reason,
            gift_cards.amount,
            gift_cards.balance,
            gift_cards.expires_at,
            gift_cards.expiration_date,
            user.user_email,
            user.user_contact,
            contacts.first_name,
            contacts.last_name
        FROM gift_cards
        INNER JOIN user ON user.user_id = gift_cards.user_id
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE gift_cards.id = '" . (int) $card_id . "' AND gift_cards.user_id > 0");

    if (!is_array($card) || ((string) ($card['user_email'] ?? '') === '')) {
        return null;
    }

    $rows = pg_credit_account_cards(array($card), array(), time());
    $money = function ($cents) {
        return html_entity_decode(pg_format_money((int) $cents / 100, BASE_CURRENCY_SYMBOL), ENT_QUOTES, 'UTF-8');
    };
    $account = get_page_type_url('my account');

    // The names of the source and of the month beside the profile's own text,
    // whether a member of staff, the job or an order gave the credit.
    $values = pg_site_lang(function () use ($card, $rows, $money, $account) {
        $kinds = pg_credit_kinds();

        return array(
            'amount'      => $money($card['amount']),
            'left'        => $money($card['balance']),
            'balance'     => $money(pg_credit_balance((int) $card['user_id'])),
            'source'      => isset($kinds[$card['kind']]) ? $kinds[$card['kind']] : '',
            'reason'      => (string) $card['reason'],
            'last_day'    => ($rows[0]['last_day'] !== '')
                ? get_absolute_time(array('timestamp' => strtotime($rows[0]['last_day']), 'type' => 'date', 'format' => 'plain_text'))
                : '',
            'name'        => pg_person_name($card['first_name'], $card['last_name']),
            'account_url' => ($account && defined('URL_SCHEME')) ? URL_SCHEME . HOSTNAME_SETTING . $account : '',
        );
    });

    return array('card' => $card, 'fields' => pg_credit_mail_fields($values));
}

/**
 * Mails a card's customer for one action. Quiet: no profile of the action,
 * no address, or the actions not there yet sends nothing and stops nothing.
 *
 * @param int    $card_id
 * @param string $action  credit_issued or credit_expiring
 * @return bool  whether the campaigns were asked for
 */
function pg_credit_mail_send($card_id, $action)
{
    if (!in_array($action, pg_credit_mail_actions(), true) || !pg_credit_mail_ready()) {
        return false;
    }

    $content = pg_credit_mail_content($card_id);

    if ($content === null) {
        return false;
    }

    $card = $content['card'];

    create_auto_email_campaigns(array(
        'action'           => $action,
        'campaign_item_id' => (int) $card['id'],
        'contact_id'       => (int) $card['user_contact'],
        'email_address'    => (string) $card['user_email'],
        'fields'           => $content['fields'],
        'data'             => array('store_credit' => $card),
    ));

    return true;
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

/**
 * The credit_issued mail of a card just written (pg_credit_issue()). A
 * throw is logged and stops nothing: the card stands.
 *
 * @param int $card_id
 * @return void
 */
function pg_credit_mail_issued($card_id)
{
    try {
        pg_credit_mail_send((int) $card_id, 'credit_issued');
    } catch (\Throwable $exception) {
        log_activity(pg_log_lang(array(
            'string' => 'The store credit mail of card {var:1} could not be prepared: {var:2}',
            'vars'   => array((int) $card_id, $exception->getMessage()),
        )), 'UNKNOWN');
    }
}

/**
 * The day an expired card's note line names (pure): the day its end fell
 * on, so a pass after a stopped job or a full batch does not date the
 * expiry on its own day; the pass day when no end is known.
 *
 * @param int $expires_at
 * @param int $now
 * @return string  Y-m-d
 */
function pg_credit_expired_on($expires_at, $now)
{
    $expires_at = (int) $expires_at;

    return date('Y-m-d', (($expires_at > 0) && ($expires_at <= (int) $now)) ? $expires_at : (int) $now);
}

/**
 * Close a customer's card whose end has come: its balance becomes 0 over
 * the one read (an order spending it meanwhile wins), a note line keeps what
 * was left, and the audit trail gets a revoke line.
 *
 * @param array $card  id, code, user_id, kind, amount, balance, reason,
 *                     issued_by, expires_at, notes
 * @param int   $now
 * @return bool
 */
function pg_credit_expire_card(array $card, $now)
{
    $left = (int) $card['balance'];

    if (($left <= 0) || ((int) $card['user_id'] <= 0)) {
        return false;
    }

    $line = lang(array('string' => 'Store credit expired on {var:1} with {var:2} unused.', 'vars' => array(
        pg_credit_expired_on((int) ($card['expires_at'] ?? 0), (int) $now),
        html_entity_decode(pg_format_money($left / 100, BASE_CURRENCY_SYMBOL), ENT_QUOTES, 'UTF-8'),
    )));
    $notes = trim((string) $card['notes']);
    $notes = ($notes === '') ? $line : $notes . "\n" . $line;

    $written = db_q(
        "UPDATE gift_cards SET balance = 0, notes = ?, last_modified_user_id = 0, last_modified_timestamp = ? WHERE id = ? AND balance = ?",
        array($notes, (int) $now, (int) $card['id'], $left));

    if (!$written || (mysqli_affected_rows(db::$con) !== 1)) {
        return false;
    }

    $after = $card;
    $after['balance'] = 0;
    $after['void_reason'] = 'expired';

    pg_audit('revoke', 'store_credit', (int) $card['id'], pg_credit_audit_fields($card), pg_credit_audit_fields($after), pg_credit_audit_label($card['code']));

    if (function_exists('pg_credit_announce')) {
        pg_credit_announce('credit.expired', (int) $card['id'], array('expired_amount' => $left));
    }

    return true;
}

/**
 * The general job's store credit passes: the expiring notices whose moment
 * fell since the last pass, then the cards whose end has come. The pass
 * time is written before anything is sent, so a pass that dies loses its
 * notices rather than sending them twice, and only while it still holds the
 * time this pass read, so two overlapping runs never both send.
 *
 * While maintenance mode holds the notices wait (pg_cron_waits()): the pass
 * time is neither claimed nor moved, so the first pass after maintenance
 * reads the notices whose moment fell meanwhile. Ended cards are still
 * closed.
 *
 * @param int $now
 * @return array  notified, expired
 */
function pg_credit_mails_run($now)
{
    $now = (int) $now;
    $out = array('notified' => 0, 'expired' => 0);

    // While the shop moves to another base currency the pass waits for the
    // cards: its mails and its notes name their balances.
    if (!pg_credit_ready() || !function_exists('pg_config_text_save') || !pg_base_move_settle('gift_cards')) {
        return $out;
    }

    $stored = pg_config_text('credit_mails_at');
    $last = pg_credit_mail_window_start($stored, $now);

    // Claimed against the value read: of two general job runs that read the
    // same pass time, only the one whose write changed the row sends.
    if (!pg_cron_waits('store_credit_notice') && pg_config_text_claim('credit_mails_at', $stored, (string) $now)) {
        $days = PG_CREDIT_EXPIRING_DAYS * 86400;
        $rows = db_items(
            "SELECT id, balance, expires_at, expiration_date, created_timestamp FROM gift_cards
            WHERE
                user_id > 0
                AND balance > 0
                AND expires_at > '" . $now . "'
                AND expires_at > '" . ($last + $days) . "'
                AND expires_at <= '" . ($now + $days) . "'
            ORDER BY expires_at, id");

        foreach ((array) $rows as $card) {
            if (!pg_credit_expiring_due($card, $last, $now)) {
                continue;
            }

            try {
                if (pg_credit_mail_send((int) $card['id'], 'credit_expiring')) {
                    $out['notified']++;
                }
            } catch (\Throwable $exception) {
                log_activity(pg_log_lang(array(
                    'string' => 'The store credit mail of card {var:1} could not be prepared: {var:2}',
                    'vars'   => array((int) $card['id'], $exception->getMessage()),
                )), 'UNKNOWN');
            }

            // A flow's e-mail of the same moment, whatever became of the
            // profile's.
            try {
                pg_credit_expiring_announce((int) $card['id']);
            } catch (\Throwable $exception) {
                log_activity(pg_log_lang(array(
                    'string' => 'No flow could be told that the store credit of card {var:1} ends soon: {var:2}',
                    'vars'   => array((int) $card['id'], $exception->getMessage()),
                )), 'UNKNOWN');
            }
        }
    }

    $ended = db_items(
        "SELECT id, code, user_id, kind, amount, balance, reason, issued_by, expires_at, notes FROM gift_cards
        WHERE user_id > 0 AND balance > 0 AND expires_at > 0 AND expires_at <= '" . $now . "'
        ORDER BY expires_at, id
        LIMIT " . PG_CREDIT_EXPIRE_BATCH);

    foreach ((array) $ended as $card) {
        if (pg_credit_expire_card($card, $now)) {
            $out['expired']++;
        }
    }

    if ($out['expired'] > 0) {
        log_activity(pg_log_lang(array('string' => 'Store credit: {var:1} expired card(s) closed.', 'vars' => array($out['expired']))), 'UNKNOWN');
    }

    return $out;
}
