<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The people one message goes to, when not all of them can be reached: an
 * address nothing can be sent to is left out and the others get the message,
 * and one the mail server refused is told apart from those it took, so nobody
 * gets the same message again. email() (includes/fn/mail.php) loads this file.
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
 * Adds addresses to a message with addAddress, addCC, addBCC or addReplyTo.
 * One PHPMailer refuses is left out; a blank one is passed over. A domain in
 * letters beyond ASCII is added in the xn-- form it is sent to: PHPMailer
 * would keep such an address aside until it writes the message, where a
 * malformed one stops the whole message, and a sending service, which is
 * handed the message before that, would never see it.
 *
 * @param PgMailMessage $mail
 * @param string        $method
 * @param mixed         $addresses an address or a list of them
 * @param string        $name
 * @param string[]      $left_out  address => reason, added to
 * @return \Exception|null why the first address left out was refused, when none was added
 */
function pg_mail_add_people($mail, $method, $addresses, $name, array &$left_out)
{
    $added = false;
    $refusal = null;

    foreach ((array) $addresses as $address) {
        if (trim((string) $address) === '') {
            continue;
        }

        try {
            $sent_to = pg_email_one_spelling(trim((string) $address));

            if (preg_match('/@.*[\x80-\xFF]/s', $sent_to) === 1) {
                throw new \PHPMailer\PHPMailer\Exception(trim((string) ($mail->getTranslations()['invalid_address'] ?? 'Invalid address:')) . ' ' . $address);
            }

            $mail->$method($sent_to, $name);
            $added = true;
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            $refusal = $refusal ?: $e;
            $left_out[(string) $address] = $e->getMessage();
        }
    }

    // The message is not at fault: a later failure has a reason of its own.
    if ($added || ($method !== 'addAddress')) {
        $mail->ErrorInfo = '';
    }

    return $added ? null : $refusal;
}

/**
 * The addresses that have the last message, which email() still answered with
 * false because none of its main recipients has it. A message kept to be sent
 * again passes them by.
 *
 * @param string[]|null $set
 * @return string[]
 */
function pg_mail_last_delivered($set = null)
{
    static $delivered = array();

    if ($set !== null) {
        $delivered = array_values((array) $set);
    }

    return $delivered;
}

/**
 * Who did not get the last message email() sent, by the reason, and who got
 * it, for a sender that follows its recipients ('on_missed',
 * pg_mail_missed_call()). One refused for now whom a later try is kept for is
 * in neither. After a message that failed, missed holds the server's word on
 * each address it refused.
 *
 * @param array|null $set missed (address => reason), got (addresses)
 * @return array
 */
function pg_mail_last_missed($set = null)
{
    static $last = array('missed' => array(), 'got' => array());

    if ($set !== null) {
        $last = $set + array('missed' => array(), 'got' => array());
    }

    return $last;
}

/**
 * The properties of a message to be sent again, with the addresses that have
 * it already in 'delivered'. Pure.
 *
 * @param array    $properties
 * @param string[] $delivered
 * @return array
 */
function pg_mail_with_delivered(array $properties, array $delivered)
{
    if ($delivered) {
        $properties['delivered'] = array_values(array_unique(array_merge((array) ($properties['delivered'] ?? array()), $delivered)));
    }

    return $properties;
}

/**
 * The recipients of a message who do not have it yet, in To, Cc, Bcc order as
 * they are written in it. Pure.
 *
 * @param array $properties
 * @return string[]
 */
function pg_mail_still_waiting(array $properties)
{
    $one = function ($address) {
        return strtolower(pg_email_one_spelling(trim((string) $address)));
    };
    $have = array_map($one, array_values((array) ($properties['delivered'] ?? array())));
    $waiting = array();

    foreach (array('to', 'cc', 'bcc') as $list) {
        foreach ((array) ($properties[$list] ?? array()) as $address) {
            if (($one($address) !== '') && !in_array($one($address), $have, true)) {
                $waiting[] = (string) $address;
            }
        }
    }

    return $waiting;
}

/**
 * Whom staff are told of when a stored message is given up: its recipient,
 * or, when some have it, those who do not. The row itself keeps its recipient,
 * by which a person's messages are found and erased. Pure.
 *
 * @param string      $recipient  mail_outbox.recipient
 * @param array|false $properties
 * @return string
 */
function pg_mail_missed_by($recipient, $properties)
{
    $waiting = (is_array($properties) && !empty($properties['delivered'])) ? pg_mail_still_waiting($properties) : array();

    return $waiting ? implode(', ', $waiting) : (string) $recipient;
}

/**
 * Everybody a message that is given up did not reach, each with the server's
 * own word on that address where it gave one, else the reason the message was
 * given up for. Pure.
 *
 * @param array    $properties
 * @param string   $error
 * @param string[] $said       address => reason (pg_mail_last_missed()'s missed)
 * @return string[] address => reason
 */
function pg_mail_missed_reasons(array $properties, $error, array $said = array())
{
    $one = function ($address) {
        return strtolower(pg_email_one_spelling(trim((string) $address)));
    };
    $words = array();
    $missed = array();

    foreach ($said as $address => $reason) {
        $words[$one($address)] = (string) $reason;
    }

    foreach (pg_mail_still_waiting($properties) as $address) {
        $missed[$address] = $words[$one($address)] ?? (string) $error;
    }

    return $missed;
}

// Tells the handler a message names in 'on_missed' who of its recipients did
// not get it: it gets the row id (0 for a message sent at once), the
// message's 'missed_ref', address => reason, and the addresses that did get
// it. Told after a message went out and after one left for the rest of the
// recipients (pg_mail_for_the_rest()) was given up; not while a later try is
// kept. A message that names no handler tells nobody.
//
// Returns whether a handler was called. $handlers is for the tests.
function pg_mail_missed_call($properties, $outbox_id, array $missed, array $got, $handlers = null)
{
    $name = (is_array($properties) && isset($properties['on_missed']) && is_string($properties['on_missed'])) ? $properties['on_missed'] : '';
    $ref = (isset($properties['missed_ref']) && is_scalar($properties['missed_ref'])) ? (string) $properties['missed_ref'] : '';

    return ($missed || $got) && pg_mail_handler_run($name, $outbox_id, array((int) $outbox_id, $ref, $missed, $got), $handlers);
}

// pg_mail_missed_call() for a message that is given up. One with an outcome
// of its own (the whole message failed) tells that and nothing more. $before
// and $after are its properties before and after this attempt, $said the
// server's word on single addresses.
function pg_mail_missed_given_up($before, $after, $outbox_id, $error, array $said = array(), $handlers = null)
{
    if (!is_array($before) || !is_array($after) || empty($after['on_missed']) || !empty($after['on_outcome'])) {
        return false;
    }

    return pg_mail_missed_call($after, $outbox_id, pg_mail_missed_reasons($after, $error, $said),
        array_values(array_diff(pg_mail_still_waiting($before), pg_mail_still_waiting($after))), $handlers);
}

/**
 * The reason a message for the rest is stored with: who was refused for now,
 * and the server's answer. Pure.
 *
 * @param array[] $refused address => array('code', 'reason')
 * @return string
 */
function pg_mail_refused_for_now(array $refused)
{
    $reasons = array();

    foreach ($refused as $address => $answer) {
        if ($answer['code'] < 500) {
            $reasons[] = $address . ': ' . $answer['reason'];
        }
    }

    return implode('; ', $reasons);
}

/**
 * The message for those the server refused for now (a 4xx answer), or null
 * when nobody is left: everybody who has it, and everybody refused for good,
 * is passed by. What the caller of the first message follows (its outcome,
 * the copy it keeps) belongs to the first message; whom it did not reach
 * ('on_missed') is told of the rest as well. Pure.
 *
 * @param array    $properties
 * @param string[] $taken
 * @param array[]  $refused address => array('code', 'reason')
 * @return array|null
 */
function pg_mail_for_the_rest(array $properties, array $taken, array $refused)
{
    $gone = array_keys(array_filter($refused, function ($answer) {
        return $answer['code'] >= 500;
    }));

    if (count($gone) === count($refused)) {
        return null;
    }

    foreach (array('on_outcome', 'outcome_ref', 'resend_ref', 'bounce_ref', 'keep_mime', 'answer_wait', 'sent_again', 'notify_sender') as $own) {
        unset($properties[$own]);
    }

    return pg_mail_with_delivered($properties, array_merge($taken, array_map('strval', $gone)));
}

/**
 * What the activity log says of a message that went out: a line for each
 * recipient who did not get it, and for each reply address it went without.
 *
 * @param string   $subject
 * @param string[] $left_out address => reason
 * @param string[] $no_reply address => reason
 * @return string[]
 */
function pg_mail_left_out_lines($subject, array $left_out, array $no_reply)
{
    $lines = array();

    foreach ($left_out as $address => $reason) {
        $lines[] = pg_log_lang(array(
            'string' => 'The e-mail "{var:1}" was sent, but not to {var:2}: {var:3}',
            'vars'   => array($subject, $address, pg_mail_error_printable($reason, array())),
        ));
    }

    foreach ($no_reply as $address => $reason) {
        $lines[] = pg_log_lang(array(
            'string' => 'The e-mail "{var:1}" was sent without the reply address {var:2}: {var:3}',
            'vars'   => array($subject, $address, pg_mail_error_printable($reason, array())),
        ));
    }

    return $lines;
}

/**
 * After a message went out: those refused for now are left to the job, and
 * the activity log names everybody else who did not get it.
 *
 * @param array         $properties
 * @param PgMailMessage $mail
 * @param string[]      $left_out address => reason
 * @param string[]      $no_reply address => reason
 */
function pg_mail_after_partly_sent(array $properties, $mail, array $left_out, array $no_reply = array())
{
    $refused = $mail->refusedRecipients();
    $rest = $refused ? pg_mail_for_the_rest($properties, $mail->takenRecipients(), $refused) : null;
    $waits = ($rest !== null) && pg_mail_job_alive()
        && (pg_mail_enqueue($rest, pg_mail_now_failed_state(pg_mail_refused_for_now($refused), false, true)) > 0);

    foreach ($refused as $address => $answer) {
        if (!$waits || ($answer['code'] >= 500)) {
            $left_out[$address] = $answer['reason'];
        }
    }

    // One who waits for a later try has not missed the message yet.
    $have = array_map('strval', array_merge((array) ($properties['delivered'] ?? array()), array_keys($left_out), array_keys($refused)));
    pg_mail_last_missed(array('missed' => $left_out, 'got' => pg_mail_still_waiting(array('delivered' => $have) + $properties)));

    foreach (pg_mail_left_out_lines(pg_mail_subject_line($properties['subject'] ?? ''), $left_out, $no_reply) as $line) {
        log_activity(pg_mail_failure_unnamed($line, $properties['to'] ?? '', $properties));
    }
}
