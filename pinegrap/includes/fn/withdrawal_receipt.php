<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The receipt of an online withdrawal (includes/fn/withdrawals.php): what was
 * stated and when, as the page withdraw.php shows it and as it is mailed to
 * the buyer (Directive 2011/83/EU, art. 11a(4)).
 *
 *   pg_withdrawal_receipt_rows()   the statement in words
 *   pg_withdrawal_receipt_send()   the mail, for whoever wrote a statement
 *   pg_withdrawal_receipt_sent()   the mail queue's answer: receipt_sent_at
 *   pg_withdrawal_receipts_run()   the general job: a receipt never handed over
 *
 * The mail goes to the address the statement gives, and to the order's own
 * when that is another one; receipt_sent_at is of the first. The mail queue
 * tries a message several times and then gives it up on the panel bell. One
 * that was refused while no job worked the queue, or was never handed over, is
 * put into the queue once more by the general job, so its tries have an end.
 *
 * Loaded by its callers with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_online.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

// How long after a statement the job still looks for a receipt that did not
// leave; the queue's record of one is kept longer.
define('PG_WITHDRAWAL_RECEIPT_SECONDS', 259200);

/* ---------------------------------------------------------------------------
   The words
   --------------------------------------------------------------------------- */

/**
 * A moment on the site's clock with its zone, by its short mark and its name:
 * a mark alone (CST, IST) stands for several zones.
 *
 * @param int $time
 * @return string plain text
 */
function pg_withdrawal_time_text($time)
{
    $text = (string) get_absolute_time(array('timestamp' => (int) $time, 'type' => 'date_and_time', 'size' => 'long', 'timezone_type' => 'site', 'format' => 'plain_text'));
    $zone = date_default_timezone_get();

    return ($zone === 'UTC') ? $text : $text . ' (' . $zone . ')';
}

/**
 * A line's name with the event date it reserved: several dates of one
 * product read the same without it. Pure.
 *
 * @param string $name
 * @param string $event pg_return_event_lines(), '' for none
 * @return string plain text
 */
function pg_withdrawal_line_name($name, $event)
{
    return ((string) $event === '') ? (string) $name : $name . ' - ' . $event;
}

/**
 * The names of order lines as the buyer knows them, with the event date of
 * those that reserved one, in the language held. Two sizes of one name are
 * told apart by their code (pg_order_line_apart_codes()).
 *
 * @param int[] $ids
 * @param bool  $typed also what the buyer typed, where one product stands on
 *                     several lines (pg_order_line_apart_told()); never for a
 *                     card or a log that is kept
 * @return array order line id => plain text; a line that is gone is left out
 */
function pg_withdrawal_line_names(array $ids, $typed = false)
{
    $names = array();
    $ids = array_filter(array_map('intval', $ids));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
    $events = array_column(pg_return_event_lines(array_map(function ($id) {
        return array('id' => $id, 'event' => '');
    }, $ids)), 'event', 'id');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_apart.php');
    $apart = $typed ? pg_order_line_apart_told($ids) : pg_order_line_apart_codes($ids);

    foreach ($ids ? (array) db_items(
        "SELECT order_items.id, order_items.product_name, " . pg_order_line_title_sql() . " AS title
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.id IN (" . implode(',', $ids) . ")") : array() as $row) {
        $names[(int) $row['id']] = pg_withdrawal_line_name(
            pg_order_line_apart_name(pg_tr_data_text(pg_product_store_name(trim((string) $row['title']), $row['product_name'])), $apart[(int) $row['id']] ?? ''),
            $events[(int) $row['id']] ?? '');
    }

    return $names;
}

/**
 * What a statement is about, a line each: "2 × Mug". Pure.
 *
 * @param array $lines order line id => pieces
 * @param array $names pg_withdrawal_line_names()
 * @return string[] plain text
 */
function pg_withdrawal_lines_text(array $lines, array $names)
{
    $texts = array();

    foreach ($lines as $id => $quantity) {
        $texts[] = (int) $quantity . ' × ' . ($names[$id] ?? ('#' . (int) $id));
    }

    return $texts;
}

/**
 * A statement in words. Pure but for lang().
 *
 * @param array  $statement name, email, whole, note
 * @param string $number    the order's number
 * @param array  $lines     pg_withdrawal_lines_text()
 * @param string $time      pg_withdrawal_time_text(), '' before it is made
 * @return array label => the lines under it, plain text
 */
function pg_withdrawal_receipt_rows(array $statement, $number, array $lines, $time)
{
    $rows = array(
        lang('Order Number') => array((string) $number),
        lang('Name') => array((string) $statement['name']),
        lang('Withdrawn from') => array_merge(!empty($statement['whole']) ? array(lang('The whole order')) : array(), $lines),
    );

    if ((string) $statement['note'] !== '') {
        $rows[lang('Your note')] = explode("\n", (string) $statement['note']);
    }

    $rows[lang('Confirmation goes to')] = array((string) $statement['email']);

    if ((string) $time !== '') {
        $rows[lang('Stated on')] = array((string) $time);
    }

    return $rows;
}

/* ---------------------------------------------------------------------------
   The mail
   --------------------------------------------------------------------------- */

/**
 * The body of the receipt mail; the mail sender makes its plain text part.
 * Pure but for lang().
 *
 * @param array  $rows   pg_withdrawal_receipt_rows()
 * @param string $name   the buyer
 * @param string $number the order's number
 * @param string $from   the shop
 * @return string HTML
 */
function pg_withdrawal_receipt_body(array $rows, $name, $number, $from)
{
    $html = '';

    foreach ($rows as $label => $lines) {
        $html .= '<p style="margin:0 0 12px;"><strong>' . h($label) . '</strong><br>' . implode('<br>', array_map('h', $lines)) . '</p>';
    }

    return pg_withdrawal_mail_html(lang('We received your withdrawal'),
        '<p style="margin:0 0 12px;">' . h(trim(lang('Hello') . ' ' . $name)) . ',</p>'
        . '<p style="margin:0 0 12px;">' . h(lang(array('string' => 'This confirms that your withdrawal from order #{var:1} reached us. Keep this e-mail: it is your receipt.', 'vars' => array($number)))) . '</p>'
        . '<div style="margin:0 0 12px;padding:12px 12px 1px;background:#f1f3f5;border-radius:4px;">' . $html . '</div>'
        . '<p style="margin:0 0 12px;">' . h(lang('We will write to you about what happens next.')) . '</p>', $from);
}

/**
 * The frame of a mail about a statement. Pure.
 *
 * @param string $title plain text
 * @param string $html  what stands under it
 * @param string $from  the shop
 * @return string HTML
 */
function pg_withdrawal_mail_html($title, $html, $from)
{
    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;overflow-wrap:anywhere;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h($title) . '</h2>' . $html
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h($from) . '</p>'
        . '</div></body></html>';
}

/**
 * The messages of a statement's receipt, as email() takes them.
 *
 * @param array $statement pg_withdrawal_load()
 * @return array pg_withdrawal_buyer_messages()'s, each with its answer from
 *               the mail queue
 */
function pg_withdrawal_receipt_messages(array $statement)
{
    $messages = pg_withdrawal_buyer_messages($statement, function ($order, $from) use ($statement) {
        $lines = pg_withdrawal_lines_text($statement['lines'], pg_withdrawal_line_names(array_keys($statement['lines']), true));

        return array(
            'subject' => lang(array('string' => 'We received your withdrawal from order #{var:1}', 'vars' => array($order['order_number']))),
            'body' => pg_withdrawal_receipt_body(
                pg_withdrawal_receipt_rows($statement, $order['order_number'], $lines, pg_withdrawal_time_text($statement['submitted_at'])),
                $statement['name'], $order['order_number'], $from),
        );
    });

    foreach (array_keys($messages) as $which) {
        $messages[$which] += array('on_outcome' => 'withdrawal_receipt', 'outcome_ref' => (int) $statement['id'] . ':' . $which);
    }

    return $messages;
}

/**
 * A mail to the buyer about their statement, in the language it was made in,
 * to the address it gives and to the order's own when that is another one. An
 * address that was erased gets none.
 *
 * @param array    $statement pg_withdrawal_load()
 * @param callable $build     (pg_withdrawal_order(), the shop's name) =>
 *                            subject, body
 * @return array 'given' (to the address of the statement), 'order' (to the
 *               order's own), as email() takes them; empty when the site has
 *               no sender or the order is gone
 */
function pg_withdrawal_buyer_messages(array $statement, callable $build)
{
    $order = pg_withdrawal_order($statement['order_id']);

    if (!$order || !defined('EMAIL_ADDRESS') || ((string) EMAIL_ADDRESS === '')) {
        return array();
    }

    $from = (defined('ORGANIZATION_NAME') && ((string) ORGANIZATION_NAME !== '')) ? (string) ORGANIZATION_NAME : HOSTNAME_SETTING;
    $held = function () use ($build, $order, $from) {
        return $build($order, $from);
    };

    $mail = ((string) $statement['language'] !== '') ? pg_tr_hold_language($statement['language'], $held) : pg_site_lang($held);
    $to = array('given' => (string) pg_privacy_shown_address($statement['email']), 'order' => pg_order_mail_address((int) $order['id']));

    if (($to['order'] === '') || (pg_email_fold($to['order']) === pg_email_fold($to['given']))) {
        unset($to['order']);
    }

    $to = array_filter($to, 'strlen');

    $messages = array();

    foreach ($to as $which => $address) {
        $messages[$which] = array(
            'to' => $address,
            'to_name' => ($which === 'given') ? (string) $statement['name'] : '',
            'from_name' => $from,
            'from_email_address' => EMAIL_ADDRESS,
            'subject' => $mail['subject'],
            'format' => 'html',
            'body' => $mail['body'],
            'type' => 'system',
            'source' => 'order:' . (int) $order['id'],
        );
    }

    return $messages;
}

/**
 * Sends the receipt of a statement just written. For whoever called
 * pg_withdrawal_create(), and not for one that is repeated.
 *
 * @param int $id
 * @return bool handed over to the address of the statement
 */
function pg_withdrawal_receipt_send($id)
{
    $statement = pg_withdrawal_load($id);
    $done = false;

    foreach ($statement ? pg_withdrawal_receipt_messages($statement) : array() as $which => $message) {
        $handed = (bool) email($message + array('queue' => true));

        if ($which === 'given') {
            $done = $handed;

            // Not left for the job: it was sent here and now.
            if ($handed && !pg_mail_last_queued()) {
                pg_withdrawal_receipt_sent(0, 'sent', $message['outcome_ref']);
            }
        }
    }

    return $done;
}

/**
 * Called by the mail queue when a receipt was sent, given up or blocked
 * (pg_mail_outcome_handlers()): the first that is sent to the address of the
 * statement stamps it.
 *
 * @param int    $outbox_id
 * @param string $outcome sent, failed or suppressed
 * @param string $ref     statement:given or statement:order
 * @return void
 */
function pg_withdrawal_receipt_sent($outbox_id, $outcome, $ref)
{
    if (($outcome === 'sent') && (preg_match('/^(\d+):given\z/', (string) $ref, $match) === 1)) {
        db_q("UPDATE order_withdrawals SET receipt_sent_at = ?, updated_at = ? WHERE (id = ?) AND (receipt_sent_at = 0)", array(time(), time(), (int) $match[1]));
    }
}

/* ---------------------------------------------------------------------------
   The general job
   --------------------------------------------------------------------------- */

/**
 * Whether the job puts a receipt into the queue: none of its messages is
 * there, or its only one was refused while no job worked the queue, for a
 * reason that may pass. Pure.
 *
 * @param array $rows the queue's rows of one address: status, attempts
 * @return bool
 */
function pg_withdrawal_receipt_due(array $rows)
{
    if (count($rows) > 1) {
        return false;
    }

    $row = reset($rows);

    // pg_mail_refused_state(): a failure that may pass has no attempt.
    return !$row || (((string) $row['status'] === 'failed') && ((int) $row['attempts'] === 0));
}

/**
 * Puts the receipts that did not leave into the mail queue, which the same
 * run of the general job works after this.
 *
 * @param int $now
 * @return int the messages put there
 */
function pg_withdrawal_receipts_run($now)
{
    if (!pg_withdrawals_ready() || !pg_mail_queue_ready()) {
        return 0;
    }

    // A minute old: the request that wrote a newer one may still be sending.
    $statements = (array) db_items(
        "SELECT id, submitted_at
        FROM order_withdrawals
        WHERE (status IN ('" . implode("', '", pg_withdrawal_statuses()) . "')) AND (receipt_sent_at = 0)
            AND (submitted_at > '" . ((int) $now - PG_WITHDRAWAL_RECEIPT_SECONDS) . "')
            AND (submitted_at < '" . ((int) $now - 60) . "')
        ORDER BY id
        LIMIT 20");
    $count = 0;

    foreach ($statements as $row) {
        $messages = pg_withdrawal_receipt_messages(pg_withdrawal_load($row['id']));

        foreach ($messages as $message) {
            $held = array_filter((array) db_items(
                "SELECT status, attempts, properties
                FROM mail_outbox
                WHERE (created_at >= '" . (int) $row['submitted_at'] . "') AND (mail_type = 'order') AND (recipient = '" . e($message['to']) . "')"),
                function ($sent) use ($message) {
                    return (pg_mail_properties_decode($sent['properties'])['outcome_ref'] ?? '') === $message['outcome_ref'];
                });

            if (pg_withdrawal_receipt_due($held) && (pg_mail_enqueue($message) > 0)) {
                $count++;
            }
        }
    }

    return $count;
}
