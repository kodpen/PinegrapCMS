<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the outgoing mail queue (mail_outbox), the retry
// schedule shared by the queue and the e-mail campaign job, and the
// List-Unsubscribe headers of commercial campaigns.
//
// Loaded by functions.php through require_once, never on its own.
//
// Why a queue: email() talks to an SMTP server inside the request that asked
// for the message. A slow or unreachable server then holds the visitor's
// request - and its database connection - for as long as PHPMailer waits,
// and a message that fails is lost. A caller that passes 'queue' => true
// gets a row here instead, and the general job sends it, retrying on the
// same schedule as the webhook deliveries.
//
// Nothing here uses PHPMailer: the 'use' aliases of mail.php do not reach
// this file, so an unqualified Exception here would be the global one.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Seconds to wait before attempt number $attempts + 1. Six attempts over
// about a day and a half: long enough to ride out an SMTP outage or a full
// mailbox, short enough that a dead address stops being retried. 0 means no
// further attempt. The same ladder as api_webhook_backoff(), kept as a
// separate function so mail does not depend on the API module being loaded.
function pg_mail_backoff($attempts)
{
    $schedule = array(60, 300, 1800, 7200, 21600, 86400);

    $index = (int) $attempts - 1;

    if ($index < 0) {
        $index = 0;
    }

    if ($index >= count($schedule)) {
        return 0;
    }

    return $schedule[$index];
}

function pg_mail_max_attempts()
{
    return 6;
}

// The reason the last email() call in this request failed, '' after one that
// succeeded. email() returns a bare boolean; the queue and the campaign job
// read this to store what went wrong next to the row they will retry.
function pg_mail_last_error($set = null)
{
    static $error = '';

    if ($set !== null) {
        $error = (string) $set;
    }

    return $error;
}

// The sentence a screen shows after email() returned false: the mail server's
// reason from pg_mail_last_error() when email() left one, else $fallback.
// Read it right after the failed call, before any other email() resets the
// reason. $test words it for a test message. Returned raw: escape it with
// h() where it is printed.
function pg_mail_failure_sentence($fallback, $test = false)
{
    $reason = trim(pg_mail_last_error());

    if ($reason === '') {
        return (string) $fallback;
    }

    if ($test) {
        return lang(array('string' => 'The test e-mail could not be sent: {var:1}', 'vars' => array($reason)));
    }

    return lang(array('string' => 'The e-mail could not be sent: {var:1}', 'vars' => array($reason)));
}

// Whether the last email() call in this request failed in a way that no
// later attempt can change: the message as stored has no content, no
// recipient, or an address PHPMailer refuses. Set next to
// pg_mail_last_error(); the queue gives such a message up at once instead of
// trying it again over a day and a half.
function pg_mail_last_error_permanent($set = null)
{
    static $permanent = false;

    if ($set !== null) {
        $permanent = (bool) $set;
    }

    return $permanent;
}

// The reason stored and shown when the server cannot send e-mail with PHP
// mail() (pg_mail_send_built()). PHPMailer's own text for it says nothing of
// the cause or the remedy, and its Turkish translation is wrong.
function pg_mail_transport_failure_sentence()
{
    return lang('The server cannot send e-mail with PHP mail(). Set up an SMTP server in SMTP Settings.');
}

// What email() records for a failure: the reason, whether a later attempt
// can succeed, and whether the sender may be told by e-mail. A failure of
// the PHP mail() transport is permanent and stores the product's sentence
// instead of PHPMailer's; the "Email delivery failed" notice is not sent
// for it, as it would go through the same mail() that just failed.
function pg_mail_failure_outcome($error, $permanent, $transport_failed)
{
    if ($transport_failed) {
        return array('error' => pg_mail_transport_failure_sentence(), 'permanent' => true, 'notify' => false);
    }

    return array('error' => (string) $error, 'permanent' => (bool) $permanent, 'notify' => true);
}

// Whether the mail queue screen warns that the server cannot send e-mail
// without an SMTP server: the newest message the queue tried ($row, with
// status and last_error) failed because PHP mail() refused it or is
// disabled. A message sent after that, once SMTP Settings are filled in,
// ends the warning. The stored reason is the product's own sentence,
// written in the language of the run, so both the English source and the
// current translation are accepted. $site_way is the way system e-mail
// leaves now (pg_mail_way_read('system')['way']): while an account, a
// sending service or a server is set, a row that failed on PHP mail() is
// one that went around it, and the warning would send the reader to set up
// what is already there.
function pg_mail_transport_warning_shown($row, $site_way = 'mail')
{
    if (!in_array((string) $site_way, array('mail', 'none'), true)) {
        return false;
    }

    if (!is_array($row) || !isset($row['status']) || ((string) $row['status'] !== 'failed')) {
        return false;
    }

    $error = trim(isset($row['last_error']) ? (string) $row['last_error'] : '');

    if ($error === '') {
        return false;
    }

    $sentences = array(
        'The server cannot send e-mail with PHP mail(). Set up an SMTP server in SMTP Settings.',
        'Email could not be sent because the PHP mail() function is disabled.',
    );

    foreach ($sentences as $sentence) {
        if (($error === $sentence) || ($error === lang($sentence))) {
            return true;
        }
    }

    return false;
}

// What rules a message out before anything is built from it, read from the
// email() properties alone: 'no_recipient' when 'to' holds no address,
// 'empty_body' when the body is empty or only white space, '' otherwise.
// The recipient comes first: a message to nobody is wrong whatever it says.
// Whether an address is well formed is left to PHPMailer, which knows
// internationalised domains; email() marks its refusal permanent as well.
function pg_mail_permanent_problem(array $properties)
{
    $to = isset($properties['to']) ? $properties['to'] : '';

    $recipients = is_array($to) ? $to : array($to);

    $has_recipient = false;

    foreach ($recipients as $recipient) {
        if (is_string($recipient) && (trim($recipient) !== '')) {
            $has_recipient = true;
            break;
        }
    }

    if (!$has_recipient) {
        return 'no_recipient';
    }

    $body = isset($properties['body']) ? $properties['body'] : '';

    if (!is_scalar($body) || (trim((string) $body) === '')) {
        return 'empty_body';
    }

    return '';
}

// Whether the queue stops trying a message that failed on attempt number
// $attempt: at once when the failure is permanent, otherwise once the
// attempts run out or the retry schedule has no further step.
function pg_mail_queue_gives_up($attempt, $max_attempts, $permanent)
{
    if ($permanent) {
        return true;
    }

    return ((int) $attempt >= (int) $max_attempts) || (pg_mail_backoff($attempt) === 0);
}

// Whether a mail_outbox row was given up because of a permanent failure: a
// failed row that did not use up its attempts. The retry button resets the
// count, so the reading holds after a manual retry too.
function pg_mail_failed_permanently($status, $attempts)
{
    return ((string) $status === 'failed') && ((int) $attempts < pg_mail_max_attempts());
}

// The panel notifications for the messages one queue run gave up on, as
// create_notification() properties. Each message is told once: one row per
// message, recipient in order_total, the outbox id in form_id and the reason
// in title. More than $limit in one run (an SMTP server down for a day lets a
// whole day's mail run out of attempts together) become a single row whose
// title is the count and whose form_id is empty, so the bell is not flooded.
function pg_mail_given_up_notices(array $given_up, $limit = 3)
{
    if (!$given_up) {
        return array();
    }

    if (count($given_up) > (int) $limit) {
        return array(array(
            'action' => 'mail_failed',
            'type'   => 'error',
            'title'  => (string) count($given_up),
            'user'   => 'system',
        ));
    }

    $notices = array();

    foreach ($given_up as $message) {
        $reason = isset($message['reason']) ? trim((string) $message['reason']) : '';

        $notices[] = array(
            'action'      => 'mail_failed',
            'type'        => 'error',
            'title'       => pg_mail_clip(($reason !== '') ? $reason : '-', 255),
            'order_total' => pg_mail_clip(isset($message['recipient']) ? (string) $message['recipient'] : '', 100),
            'form_id'     => (int) $message['id'],
            'user'        => 'system',
        );
    }

    return $notices;
}

// Cut a string for a VARCHAR column without splitting a UTF-8 sequence: a
// broken sequence makes a strict-mode INSERT fail outright.
function pg_mail_clip($text, $length)
{
    $text = (string) $text;

    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $length, 'UTF-8');
    }

    return substr($text, 0, $length);
}

// The mail_outbox columns for a row a dead run left in 'sending' with
// $attempts counted before it: the lost attempt is counted, and the row
// goes back to the queue on the retry ladder, or is failed once the attempts
// run out (pg_mail_queue_gives_up()). $now is the current Unix time.
function pg_mail_stale_claim_update($attempts, $max_attempts, $now)
{
    $attempt = (int) $attempts + 1;

    $update = array(
        'status'     => 'failed',
        'attempts'   => $attempt,
        'last_error' => pg_mail_clip(lang('The job stopped while sending this message.'), 500),
        'claimed_at' => 0,
    );

    if (!pg_mail_queue_gives_up($attempt, $max_attempts, false)) {
        $update['status'] = 'queued';
        $update['send_after'] = (int) $now + pg_mail_backoff($attempt);
    }

    return $update;
}

// Whether the 2026.4.8 upgrade has created mail_outbox.
function pg_mail_queue_ready()
{
    return pg_schema_has('mail_outbox');
}

// email() properties as stored in mail_outbox.properties.
//
// 'queue' is dropped, so that the job's own email() call sends instead of
// queueing the message again. Attachment bytes are carried base64-encoded:
// a PDF or an image is not valid UTF-8, and json_encode() refuses such a
// string by returning false for the whole document. Attachments given by
// path travel as the path; the file is read when the message is sent.
//
// False when the properties cannot be encoded at all; the caller then sends
// the message at once instead of losing it.
function pg_mail_properties_encode(array $properties)
{
    unset($properties['queue']);

    if (isset($properties['attachments']) && is_array($properties['attachments'])) {
        $attachments = array();

        foreach ($properties['attachments'] as $attachment) {
            if (!is_array($attachment)) {
                continue;
            }

            if (array_key_exists('content', $attachment)) {
                $attachment['content_base64'] = base64_encode((string) $attachment['content']);
                unset($attachment['content']);
            }

            $attachments[] = $attachment;
        }

        $properties['attachments'] = $attachments;
    }

    // JSON_INVALID_UTF8_SUBSTITUTE exists from PHP 7.2; on 7.1 a stray byte
    // in the body makes json_encode() return false and the message is sent
    // synchronously, as before.
    $flags = JSON_UNESCAPED_UNICODE;

    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE; // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined() above
    }

    $json = json_encode($properties, $flags);

    if (!is_string($json)) {
        return false;
    }

    return $json;
}

// The inverse of pg_mail_properties_encode(). False when the stored value is
// not a JSON object.
function pg_mail_properties_decode($json)
{
    $properties = json_decode((string) $json, true);

    if (!is_array($properties)) {
        return false;
    }

    if (isset($properties['attachments']) && is_array($properties['attachments'])) {
        foreach ($properties['attachments'] as $key => $attachment) {
            if (is_array($attachment) && array_key_exists('content_base64', $attachment)) {
                $attachment['content'] = (string) base64_decode((string) $attachment['content_base64']);
                unset($attachment['content_base64']);
                $properties['attachments'][$key] = $attachment;
            }
        }
    }

    return $properties;
}

// Whether a queued message would be picked up soon: a job that works the
// queue (the general job on every run, or mail_job.php on a cron entry of its
// own) finished within the last fifteen minutes. A site without a cron
// schedule never gets there, and its mail keeps going out synchronously
// instead of waiting for a job that will not come.
function pg_mail_should_queue($last_job_run_at, $now)
{
    $last_job_run_at = (int) $last_job_run_at;

    return ($last_job_run_at > 0) && (((int) $now - $last_job_run_at) <= 900);
}

// pg_mail_should_queue() for this site, asked once per request. Either job
// counts: a site may schedule only mail_job.php and leave job.php off cron.
function pg_mail_job_alive()
{
    static $alive = null;

    if ($alive !== null) {
        return $alive;
    }

    $alive = false;

    if (!pg_mail_queue_ready() || !pg_schema_has('cron_runs')) {
        return $alive;
    }

    $alive = pg_mail_should_queue((int) db_value("SELECT MAX(last_run_at) FROM cron_runs WHERE job_name IN ('job', 'mail_job')"), time());

    return $alive;
}

// Write a message to the queue. Returns the row id, or 0 when it could not be
// written - the caller then sends the message itself.
//
// db_q() rather than db(): db() ends the request on a failed query,
// and a request that only wanted to send an e-mail must not die because the
// queue refused a row.
function pg_mail_enqueue(array $properties)
{
    $json = pg_mail_properties_encode($properties);

    if ($json === false) {
        return 0;
    }

    $recipient = isset($properties['to']) ? $properties['to'] : '';

    if (is_array($recipient)) {
        $recipient = (string) reset($recipient);
    }

    $type = pg_mail_source_kind($properties);

    $subject = isset($properties['subject']) ? (string) $properties['subject'] : '';

    $result = db_q(
        "INSERT INTO mail_outbox (created_at, send_after, status, mail_type, recipient, subject, properties)
        VALUES (UNIX_TIMESTAMP(), 0, 'queued', ?, ?, ?, ?)",
        array(
            (string) pg_mail_clip($type, 16),
            (string) pg_mail_clip((string) $recipient, 255),
            (string) pg_mail_clip($subject, 255),
            (string) $json,
        ));

    if ($result === false) {
        return 0;
    }

    return (int) mysqli_insert_id(db::$con);
}

// The kinds a queued message's 'source' may name (Communication › Sends
// filters and searches them through mail_type).
function pg_mail_source_kinds()
{
    return array('order', 'form', 'account', 'comment', 'flow', 'workspace', 'campaign', 'system');
}

// What mail_type holds for a queued message: the kind its caller named in
// 'source' ('order:1044' is an order's mail), else its 'type' (system or
// campaign) as before. A copy for the screen: the SMTP connection is still
// chosen from 'type' in the properties, never from this column.
function pg_mail_source_kind(array $properties)
{
    if (isset($properties['source']) && is_string($properties['source'])) {
        $kind = strtolower((string) strtok($properties['source'], ':'));

        if (in_array($kind, pg_mail_source_kinds(), true)) {
            return $kind;
        }
    }

    return (isset($properties['type']) && is_string($properties['type']) && ($properties['type'] !== '')) ? (string) $properties['type'] : 'system';
}

// Sends a queued or failed message again (the Sends list's Retry). A message
// being sent is left alone and a sent one is not sent again. While no
// scheduled job works the queue, nothing would pick it up, so it is sent now
// on its own. Returns 'queued', '' when no row changed, or, for the send
// made now, pg_mail_queue_retry_outcome().
function pg_mail_queue_retry($id)
{
    $id = (int) $id;

    db(
        "UPDATE mail_outbox
        SET status = 'queued', send_after = 0, attempts = 0
        WHERE
            (id = '" . $id . "')
            AND (status IN ('queued', 'failed'))");

    if (mysqli_affected_rows(db::$con) <= 0) {
        return '';
    }

    if (pg_mail_job_alive()) {
        return 'queued';
    }

    $sent = pg_mail_queue_run(1, 20, $id)['sent'];

    return pg_mail_queue_retry_outcome($sent, (string) db_value("SELECT status FROM mail_outbox WHERE id = '" . $id . "'"));
}

// How a Retry sent at once ended, from the run's sent count and the row's
// status after it: 'sent'; 'given_up' when the failure was permanent (the
// queue tries it no more); 'blocked' when the send gate stopped every
// recipient; otherwise 'unsent', a message that waits for its next try.
// Pure.
function pg_mail_queue_retry_outcome($sent, $status)
{
    if ((int) $sent > 0) {
        return 'sent';
    }

    if ((string) $status === 'failed') {
        return 'given_up';
    }

    if ((string) $status === 'suppressed') {
        return 'blocked';
    }

    return 'unsent';
}

// The handlers a queued message may name in 'on_outcome': name =>
// array('function' => ..., 'file' => a path under includes/, relative to
// PG_FUNCTIONS_DIR). A row carries only the name and its reference
// ('outcome_ref'), never a function name. The handler's file loads what it
// needs itself: the queue runs in job.php, mail_job.php and on the mail
// queue screen, with no person behind the request.
function pg_mail_outcome_handlers()
{
    return array(
        // A mail sent from the Workspace: its item reads sent or Not sent.
        'workspace_mail' => array('function' => 'ws_mail_send_outcome', 'file' => 'includes/workspace/mail_send.php'),
    );
}

// Tells the handler a queued message names how it ended: 'sent', 'failed'
// (given up) or 'suppressed' (blocked), called once the row's status is
// written. The handler gets the row id, the outcome, the row's
// 'outcome_ref', the error and the sent text, which only a row asking
// 'keep_mime' gets. An unknown name, a file outside includes/ or missing, or
// a missing function is skipped; a handler's error is caught and logged, and
// never stops the run or changes the row.
//
// Returns whether a handler was called. $handlers is for the tests.
function pg_mail_outcome_call($properties, $outbox_id, $outcome, $error, $mime, $handlers = null)
{
    $name = (is_array($properties) && isset($properties['on_outcome']) && is_string($properties['on_outcome'])) ? $properties['on_outcome'] : '';

    if ($name === '') {
        return false;
    }

    $handlers = is_array($handlers) ? $handlers : pg_mail_outcome_handlers();

    if (!isset($handlers[$name]['function'], $handlers[$name]['file'])) {
        return false;
    }

    $file = (string) $handlers[$name]['file'];
    $function = (string) $handlers[$name]['function'];

    if ((strpos($file, 'includes/') !== 0) || (strpos($file, '..') !== false) || !is_file(PG_FUNCTIONS_DIR . '/' . $file)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/' . $file);

    if (!function_exists($function)) {
        return false;
    }

    $ref = (isset($properties['outcome_ref']) && is_scalar($properties['outcome_ref'])) ? (string) $properties['outcome_ref'] : '';

    try {
        call_user_func($function, (int) $outbox_id, (string) $outcome, $ref, (string) $error, empty($properties['keep_mime']) ? '' : (string) $mime);
    } catch (\Throwable $e) {
        // Logged only with a database: the Site Log is a table.
        if (function_exists('log_activity') && class_exists('db', false) && isset(db::$con) && db::$con) {
            log_activity(pg_log_lang(array(
                'string' => 'The outcome handler {var:1} of queued e-mail {var:2} failed: {var:3}',
                'vars'   => array($name, (int) $outbox_id, pg_mail_clip($e->getMessage(), 500)),
            )), 'UNKNOWN');
        }
    }

    return true;
}

// The outcome a deleted queue row ends with, '' for none. A row still
// waiting or being sent will never leave once it is gone, so it ends
// 'failed'; a sent, given up or blocked row has told its handler already.
function pg_mail_queue_delete_outcome($status)
{
    return in_array((string) $status, array('queued', 'sending'), true) ? 'failed' : '';
}

// Deletes one row of the mail queue (the Mail queue screen's Delete). A
// message that had not left is reported to its outcome handler as failed,
// so a Workspace mail waiting on it reads Not sent instead of waiting for
// ever. Returns whether a row was deleted.
function pg_mail_queue_delete($id)
{
    $id = (int) $id;
    $row = db_item("SELECT status, properties FROM mail_outbox WHERE id = '" . $id . "'");

    if (!is_array($row)) {
        return false;
    }

    db("DELETE FROM mail_outbox WHERE id = '" . $id . "'");

    if (mysqli_affected_rows(db::$con) <= 0) {
        return false;
    }

    $outcome = pg_mail_queue_delete_outcome($row['status']);

    if ($outcome !== '') {
        pg_mail_outcome_call(pg_mail_properties_decode($row['properties']), $id, $outcome, lang('It was deleted from the mail queue before it was sent.'), '');
    }

    return true;
}

// Send what is due in the queue. Called by job.php on every run and by
// mail_job.php. Bounded by both a row count and wall-clock time: an SMTP
// server that has stopped answering costs PHPMailer its whole timeout per
// message, and this must not hold the general job past its next tick.
//
// Returns array('sent' => n, 'failed' => n), failed counting attempts that
// did not get through in this run, whether or not they will be retried, and
// 'suppressed' => n, the messages the send gate stopped.
//
// $only_id, when given, sends that one message and no other: the mail queue
// screen's Retry while no scheduled job works the queue.
function pg_mail_queue_run($limit = 25, $seconds = 20, $only_id = 0)
{
    $result = array('sent' => 0, 'failed' => 0, 'suppressed' => 0);

    if (!pg_mail_queue_ready()) {
        return $result;
    }

    $deadline = microtime(true) + $seconds;

    $max_attempts = pg_mail_max_attempts();

    // The messages given up on in this run, told on the panel bell at the end.
    $given_up = array();

    // A run that died while sending (fatal error, killed process) leaves its
    // row in 'sending'. Fifteen minutes is far longer than any send takes, so
    // such a row goes back to the queue, counting the attempt: a message
    // whose send kills the process every time is given up after the last
    // one instead of being picked first by every run forever. If the message
    // did leave before the process died it is sent twice; losing it would be
    // worse. The claim time in the WHERE keeps two overlapping runs from
    // counting the same attempt twice.
    $stale = db_items(
        "SELECT id, attempts, recipient, claimed_at
        FROM mail_outbox
        WHERE
            (status = 'sending')
            AND (claimed_at < " . (time() - 900) . ")");

    foreach ($stale as $row) {
        $update = pg_mail_stale_claim_update($row['attempts'], $max_attempts, time());

        $set = array();

        foreach ($update as $column => $value) {
            $set[] = $column . " = '" . e((string) $value) . "'";
        }

        db(
            "UPDATE mail_outbox
            SET " . implode(', ', $set) . "
            WHERE
                (id = '" . (int) $row['id'] . "')
                AND (status = 'sending')
                AND (claimed_at = '" . (int) $row['claimed_at'] . "')");

        if (($update['status'] === 'failed') && (mysqli_affected_rows(db::$con) > 0)) {
            $result['failed']++;

            $given_up[] = array('id' => (int) $row['id'], 'recipient' => $row['recipient'], 'reason' => $update['last_error']);

            // Only a row given up is read whole, for its outcome handler.
            pg_mail_outcome_call(pg_mail_properties_decode(db_value("SELECT properties FROM mail_outbox WHERE id = '" . (int) $row['id'] . "'")), $row['id'], 'failed', $update['last_error'], '');
        }
    }

    for ($looked = 0; ($looked < (int) $limit) && (microtime(true) < $deadline); $looked++) {

        $id = (int) db_value(
            "SELECT id
            FROM mail_outbox
            WHERE
                (status = 'queued')
                AND (send_after <= UNIX_TIMESTAMP())" . (((int) $only_id > 0) ? "
                AND (id = '" . (int) $only_id . "')" : '') . "
            ORDER BY send_after, id
            LIMIT 1");

        if (!$id) {
            break;
        }

        // Claimed before it is sent. The condition on status makes the UPDATE
        // the arbiter: InnoDB locks the row for the statement, so when two
        // runs overlap exactly one of them changes it, and the other sees no
        // affected row and moves on.
        db(
            "UPDATE mail_outbox
            SET status = 'sending', claimed_at = UNIX_TIMESTAMP()
            WHERE
                (id = '" . $id . "')
                AND (status = 'queued')");

        if (mysqli_affected_rows(db::$con) < 1) {
            continue;
        }

        $row = db_item("SELECT id, attempts, recipient, properties FROM mail_outbox WHERE id = '" . $id . "'");

        $attempt = (int) $row['attempts'] + 1;

        $properties = pg_mail_properties_decode($row['properties']);

        if ($properties === false) {
            $error = lang('The stored message could not be read.');

            db(
                "UPDATE mail_outbox
                SET
                    status = 'failed',
                    attempts = '" . $attempt . "',
                    last_error = '" . e($error) . "',
                    claimed_at = 0
                WHERE id = '" . $id . "'");

            $result['failed']++;

            $given_up[] = array('id' => $id, 'recipient' => $row['recipient'], 'reason' => $error);

            continue;
        }

        unset($properties['queue']);

        // The send gate, before the send and never after: an address that
        // bounced hard, complained or soft-bounced past the limit gets
        // nothing more. Only those recipients are dropped; a message left
        // with none is suppressed, a queue outcome rather than a failure:
        // no attempt counted, no notice, no retry.
        if (isset($properties['to']) && function_exists('pg_mail_bounce_blocked_among')) {
            $blocked = pg_mail_bounce_blocked_among(pg_mail_bounce_lookup_addresses($properties['to']));

            if ($blocked) {
                $split = pg_mail_bounce_split($properties['to'], $blocked);

                if (!$split['keep']) {
                    db(
                        "UPDATE mail_outbox
                        SET
                            status = 'suppressed',
                            last_error = '" . e(pg_mail_clip(lang('Not sent: the address bounced or complained.'), 500)) . "',
                            claimed_at = 0
                        WHERE id = '" . $id . "'");

                    $result['suppressed']++;

                    pg_mail_outcome_call($properties, $id, 'suppressed', lang('Not sent: the address bounced or complained.'), '');

                    continue;
                }

                $properties['to'] = is_array($properties['to']) ? $split['keep'] : $split['keep'][0];
            }
        }

        // The return path's reference: a bounce names this row.
        $properties['bounce_ref'] = pg_mail_bounce_ref('queue', $id);

        // The sender hears about a failure once, when the message is given
        // up on, rather than after every attempt. Before the last attempt
        // email() is asked to tell only a permanent failure, which ends the
        // message as well.
        $notify_sender = array_key_exists('notify_sender', $properties) ? (bool) $properties['notify_sender'] : true;

        if (!$notify_sender) {
            $properties['notify_sender'] = false;
        } else {
            $properties['notify_sender'] = ($attempt >= $max_attempts) ? true : 'permanent';
        }

        if (email($properties)) {
            // Before anything else can call email() and clear it.
            $sent_mime = pg_mail_last_sent_mime();

            // A mail server takes seconds to answer. A database restarted
            // meanwhile would leave the row in 'sending', and the message
            // would be sent once more after fifteen minutes.
            if (function_exists('pg_db_guard_wait_back')) {
                pg_db_guard_wait_back((PHP_SAPI === 'cli') ? 120 : 20);
            }

            db(
                "UPDATE mail_outbox
                SET
                    status = 'sent',
                    attempts = '" . $attempt . "',
                    last_error = '',
                    sent_at = UNIX_TIMESTAMP(),
                    claimed_at = 0
                WHERE id = '" . $id . "'");

            $result['sent']++;

            pg_mail_outcome_call($properties, $id, 'sent', '', $sent_mime);

            continue;
        }

        $result['failed']++;

        $error = pg_mail_clip(pg_mail_last_error(), 500);

        $permanent = pg_mail_last_error_permanent();

        $retry_in = pg_mail_backoff($attempt);

        if (pg_mail_queue_gives_up($attempt, $max_attempts, $permanent)) {
            db(
                "UPDATE mail_outbox
                SET
                    status = 'failed',
                    attempts = '" . $attempt . "',
                    last_error = '" . e($error) . "',
                    claimed_at = 0
                WHERE id = '" . $id . "'");

            log_activity(pg_log_lang(array(
                'string' => 'An e-mail to {var:1} was given up after {var:2} attempts: {var:3}',
                'vars'   => array($row['recipient'], $attempt, $error),
            )), 'UNKNOWN');

            $given_up[] = array('id' => $id, 'recipient' => $row['recipient'], 'reason' => $error);

            pg_mail_outcome_call($properties, $id, 'failed', $error, '');

        } else {
            db(
                "UPDATE mail_outbox
                SET
                    status = 'queued',
                    attempts = '" . $attempt . "',
                    last_error = '" . e($error) . "',
                    send_after = " . (time() + $retry_in) . ",
                    claimed_at = 0
                WHERE id = '" . $id . "'");
        }
    }

    foreach (pg_mail_given_up_notices($given_up) as $notice) {
        create_notification($notice);
    }

    // Sent rows are kept a week and failed ones a month, so the mail queue
    // screen can show what happened, then swept.
    db("DELETE FROM mail_outbox WHERE (status = 'sent') AND (sent_at < " . (time() - 604800) . ")");
    db("DELETE FROM mail_outbox WHERE (status IN ('failed', 'suppressed')) AND (created_at < " . (time() - 2592000) . ")");

    return $result;
}

// List-Unsubscribe headers for a commercial message (RFC 2369, RFC 8058).
// The URL is the one-click address: a mail client POSTs
// "List-Unsubscribe=One-Click" to it, without a page or a confirmation,
// which is what List-Unsubscribe-Post announces. Without a URL there is
// nothing a client could post to, and no header is sent.
function pg_mail_list_unsubscribe_headers($mailto, $url)
{
    $mailto = (string) $mailto;
    $url = (string) $url;

    if ($url === '') {
        return array();
    }

    $value = '<' . $url . '>';

    if ($mailto !== '') {
        $value = '<mailto:' . $mailto . '?subject=unsubscribe>, ' . $value;
    }

    return array(
        'List-Unsubscribe'      => $value,
        'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
    );
}

// The headers for one recipient. The URL carries the same id and signature
// as the preferences link in the footer, so a site without ENCRYPTION_KEY -
// which cannot sign - sends no header rather than a link that cannot work,
// and neither does an empty address or one without "@".
function pg_mail_list_unsubscribe_for($email_address, $mailto)
{
    $url = pg_email_preferences_url($email_address);

    if ($url === '') {
        return array();
    }

    return pg_mail_list_unsubscribe_headers($mailto, $url . '&unsubscribe=1');
}
