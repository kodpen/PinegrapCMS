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
 * The message for those the server refused for now (a 4xx answer), or null
 * when nobody is left: everybody who has it, and everybody refused for good,
 * is passed by. What the caller of the first message follows (its outcome,
 * the copy it keeps) belongs to the first message. Pure.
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
 * After a message went out: those refused for now are left to the job, and
 * the activity log names everybody else who did not get it.
 *
 * @param array         $properties
 * @param PgMailMessage $mail
 * @param string[]      $left_out address => reason
 */
function pg_mail_after_partly_sent(array $properties, $mail, array $left_out)
{
    $refused = $mail->refusedRecipients();
    $rest = $refused ? pg_mail_for_the_rest($properties, $mail->takenRecipients(), $refused) : null;
    $waits = ($rest !== null) && pg_mail_job_alive()
        && (pg_mail_enqueue($rest, pg_mail_now_failed_state(implode('; ', array_column($refused, 'reason')), false, true)) > 0);

    foreach ($refused as $address => $answer) {
        if (!$waits || ($answer['code'] >= 500)) {
            $left_out[$address] = $answer['reason'];
        }
    }

    foreach ($left_out as $address => $reason) {
        log_activity(pg_mail_failure_unnamed(pg_log_lang(array(
            'string' => 'The e-mail "{var:1}" was sent, but not to {var:2}: {var:3}',
            'vars'   => array(pg_mail_subject_line($properties['subject'] ?? ''), $address, pg_mail_error_printable($reason, array())),
        )), $properties['to'] ?? '', $properties));
    }
}
