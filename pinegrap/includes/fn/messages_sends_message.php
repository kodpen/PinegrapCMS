<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Communication › Sends opened from the bell's failed e-mail notice
 * (pg_notification_display(), includes/notifications.php): one message by
 * its id (messages_sends.php?message=<mail_outbox id>), or the failed ones,
 * and the line that says what became of them. The queue deletes a failed
 * message after 30 days and a sent one after 7 (pg_mail_queue_sweep()), so
 * a notice can outlive its message.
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
 * The state of one queued e-mail.
 *
 * @param int $id mail_outbox.id
 * @return string|false the stored status, '' when the queue no longer keeps
 *                      the message, false when the database did not answer
 */
function pg_messages_sends_message_state($id)
{
    if (!pg_mail_queue_ready()) {
        return '';
    }

    $result = db_q("SELECT status FROM mail_outbox WHERE id = ?", array((int) $id));

    if (!$result) {
        return false;
    }

    $row = mysqli_fetch_assoc($result);

    return is_array($row) ? (string) $row['status'] : '';
}

/**
 * The filters of the e-mails given up, over the longest period.
 *
 * @return array pg_messages_sends_filters()'s shape
 */
function pg_messages_sends_failed_filters()
{
    return pg_messages_sends_filters(array('channel' => 'email', 'state' => 'failed', 'period' => '90'));
}

/**
 * The line over the list that shows one message (pure but for lang()): what
 * became of it, and the way to the other failed ones. A message no longer
 * kept has no such button, as the screen then lists those itself.
 *
 * @param string $state pg_messages_sends_message_state()'s answer
 * @return string HTML
 */
function pg_messages_sends_message_note($state)
{
    $texts = array(
        'failed' => lang('This is the e-mail the notice is about. Retry sends it again.'),
        'sent' => lang('This e-mail has been sent since the notice was written.'),
        'queued' => lang('This e-mail is waiting to be sent again.'),
        'sending' => lang('This e-mail is being sent again.'),
        'suppressed' => lang('Not sent: the address bounced or complained.'),
    );

    if (!isset($texts[$state])) {
        return pg_messages_note(lang('The e-mail the notice is about is no longer kept: a failed e-mail is deleted after 30 days, a sent one after 7, or it was deleted by hand.'));
    }

    return pg_messages_note($texts[$state], lang('All failed e-mails'), pg_messages_sends_url(pg_messages_sends_failed_filters()), ($state === 'sent') ? 'teal' : 'amber');
}

/**
 * The line over an empty list of failed e-mails: a notice led there, and an
 * empty list alone would not say where they went. Pure but for lang().
 *
 * @param array $filters pg_messages_sends_filters()'s answer
 * @param int   $total   the rows found
 * @return string HTML, '' when there is nothing to say
 */
function pg_messages_sends_none_failed_note(array $filters, $total)
{
    if (((int) $total > 0) || ($filters !== pg_messages_sends_failed_filters())) {
        return '';
    }

    return pg_messages_note(lang('No failed e-mail is left here: each was sent since, was deleted by hand, or was deleted after 30 days.'));
}
