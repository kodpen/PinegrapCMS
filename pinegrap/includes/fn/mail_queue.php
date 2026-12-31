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
// same schedule as the webhook deliveries. Without a scheduled job email()
// sends at once; a message refused then is kept here as failed
// (pg_mail_keep_refused()), so a person can send it again.
//
// Nothing here uses PHPMailer: the 'use' aliases of mail.php do not reach
// this file, so an unqualified Exception here would be the global one.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// pg_product_picture_outside(): an address outside ASCII in its encoded form.
require_once(__DIR__ . '/asset_version.php');

// Seconds to wait before attempt number $attempts + 1. Six attempts
// (pg_mail_max_attempts()) over about eight and a half hours: long enough to
// ride out an SMTP outage, short enough that a dead address stops being
// retried. The sixth attempt is the last, so the day's wait after it is not
// used. 0 means no further attempt. The waits are api_webhook_backoff()'s,
// kept as a separate function so mail does not depend on the API module
// being loaded.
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
// trying it again for hours.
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
    return pg_log_lang(array('string' => 'The server cannot send e-mail with PHP mail(). Set up an SMTP server in Site Settings › E-mail › How e-mail leaves.'));
}

// What email() records for a failure: the reason, whether a later attempt
// can succeed, and whether the sender may be told by e-mail. A failure of
// the PHP mail() transport is permanent and stores the product's sentence
// instead of PHPMailer's; the "Email delivery failed" notice is not sent
// for it, as it would go through the same mail() that just failed. Nor is it
// sent when the site's own server did not answer ($server_silent,
// pg_mail_notice_server_silent()): the request would wait on it once more.
function pg_mail_failure_outcome($error, $permanent, $transport_failed, $server_silent = false)
{
    if ($transport_failed) {
        return array('error' => pg_mail_transport_failure_sentence(), 'permanent' => true, 'notify' => false);
    }

    return array('error' => (string) $error, 'permanent' => (bool) $permanent, 'notify' => !$server_silent);
}

// Whether the "Email delivery failed" notice would leave through the server
// that has just failed to answer. The notice is a system e-mail: a campaign
// server or a mailbox's own server ($route campaign, mailbox) stands in its
// way only when it is the same host as the system's. $unanswered is
// pg_smtp_tls_port_failure() or a repair that found no port answering.
function pg_mail_notice_server_silent($unanswered, $route, $host, $system_host)
{
    if (!$unanswered || ((string) $route === '')) {
        return false;
    }

    return ((string) $route === 'system') || (strcasecmp(trim((string) $host), trim((string) $system_host)) === 0);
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

    // The second is the first one's wording in older versions, still stored
    // with the messages that failed then.
    $sentences = array(
        'The server cannot send e-mail with PHP mail(). Set up an SMTP server in Site Settings › E-mail › How e-mail leaves.',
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
// count, so the reading holds after a manual retry too. A failed row with no
// attempt is one the queue never tried: refused where it was sent at once,
// for a reason that may pass (pg_mail_refused_state()).
function pg_mail_failed_permanently($status, $attempts)
{
    return ((string) $status === 'failed') && ((int) $attempts > 0) && ((int) $attempts < pg_mail_max_attempts());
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

// Whether the runs of one job say that the next one is near: the last one
// lies within fifteen minutes and none of the three gaps before it is longer
// than seventeen (a job every fifteen minutes, with room for a longer run). A
// job that ran ten minutes ago may as well come once an hour, and an order's
// e-mails would wait for it. Three gaps, so two runs by hand beside an hourly
// job do not make it a frequent one, while a job every five minutes may miss
// a run or two. An unknown run or a gap below zero (the clock was set back)
// says nothing, and then nothing waits. $runs: unix times, newest first
// (pg_cron_kept_runs()). Pure.
function pg_mail_job_comes_soon(array $runs, $now)
{
    $runs = array_map('intval', array_values($runs));

    if ((count($runs) < 4) || (abs((int) $now - $runs[0]) > 900)) {
        return false;
    }

    for ($index = 0; $index < 3; $index++) {
        $gap = $runs[$index] - $runs[$index + 1];

        if (($runs[$index + 1] <= 0) || ($gap < 0) || ($gap > 1020)) {
            return false;
        }
    }

    return true;
}

// pg_mail_job_comes_soon() for this site, asked once per request. Each of the
// two jobs is judged by its own runs.
function pg_mail_job_soon()
{
    static $soon = null;

    if ($soon !== null) {
        return $soon;
    }

    $soon = false;

    if (!pg_mail_job_alive()) {
        return $soon;
    }

    $names = array();

    foreach (array('job', 'mail_job') as $job) {
        $names[$job] = array_merge(array($job), array_reverse(array_keys(pg_cron_kept_runs($job))));
    }

    $at = array();

    foreach ((array) db_items("SELECT job_name, last_run_at FROM cron_runs WHERE job_name IN ('" . implode("', '", array_merge($names['job'], $names['mail_job'])) . "')") as $row) {
        $at[$row['job_name']] = (int) $row['last_run_at'];
    }

    foreach ($names as $kept) {
        $runs = array_map(function ($name) use ($at) {
            return isset($at[$name]) ? $at[$name] : 0;
        }, $kept);

        $soon = $soon || pg_mail_job_comes_soon($runs, time());
    }

    return $soon;
}

// Whether one request sends another message itself while a job runs, but not
// soon: up to five, and none once ten seconds went into them. A mail server
// that does not answer takes fifteen (pg_smtp_tls_waits()), so it holds the
// visitor once, not once a message. Pure.
function pg_mail_now_room($count, $seconds)
{
    return ((int) $count < 5) && ((float) $seconds < 10);
}

// What this request sent itself in place of the queue: array(messages,
// seconds). $seconds adds one message, false starts again from none.
function pg_mail_now_spent($seconds = null)
{
    static $spent = array(0, 0.0);

    if ($seconds === false) {
        $spent = array(0, 0.0);
    } elseif ($seconds !== null) {
        $spent = array($spent[0] + 1, $spent[1] + (float) $seconds);
    }

    return $spent;
}

// Whether a message of this request is handed to the job rather than sent in
// it: the job comes soon, the message may wait for a job that runs at all
// ($may_wait), or the request sent its share itself. Never while no job runs.
function pg_mail_waits_for_job($may_wait = false)
{
    if (!pg_mail_job_alive()) {
        return false;
    }

    $spent = pg_mail_now_spent();

    return $may_wait || pg_mail_job_soon() || !pg_mail_now_room($spent[0], $spent[1]);
}

// Whether the last email() asked to queue its message left it in the queue
// (or among the refused ones) instead of sending it.
function pg_mail_last_queued($set = null)
{
    static $queued = false;

    if ($set !== null) {
        $queued = (bool) $set;
    }

    return $queued;
}

// How a message that did not leave where it was sent at once is stored: a job
// that runs, though not soon, tries it again; without one, or refused for
// good, pg_mail_refused_state(). Pure.
function pg_mail_now_failed_state($error, $permanent, $job_alive)
{
    if ($job_alive && !$permanent) {
        return array('status' => 'queued', 'attempts' => 1, 'last_error' => pg_mail_clip($error, 500));
    }

    return pg_mail_refused_state($error, $permanent);
}

// What email() does with 'queue' => true, or 'wait' for a message that may
// wait for any job that runs: hand it to the job, or send it now where no job
// comes soon, so nothing waits on a queue for an hour or for good.
// $keep_refused: pg_mail_refused_mode(). Returns email()'s answer.
function pg_mail_queue_or_send(array $properties, $keep_refused, $queue)
{
    $job_alive = pg_mail_job_alive();
    $stored = pg_mail_waits_for_job($queue === 'wait') && (pg_mail_enqueue($properties) > 0);

    if (!$stored) {
        $message = $properties;

        // The job tries again what may still go: the server gets less time to
        // answer, and the sender is told now only of a failure for good.
        if ($job_alive) {
            $message['sent_again'] = true;

            if (!isset($message['notify_sender']) || $message['notify_sender']) {
                $message['notify_sender'] = 'permanent';
            }
        }

        $started = microtime(true);
        $sent = email($message);

        if ($job_alive) {
            pg_mail_now_spent(microtime(true) - $started);
        }

        if ($sent) {
            pg_mail_last_queued(false);

            return true;
        }

        $error = pg_mail_last_error();
        $permanent = pg_mail_last_error_permanent();
        $properties = pg_mail_kept_with_delivered($properties);
        $stored = $job_alive && !$permanent && (pg_mail_enqueue($properties, pg_mail_now_failed_state($error, $permanent, $job_alive)) > 0);

        if (!$stored) {
            $kept = $keep_refused && (pg_mail_keep_refused($properties, $error, $permanent) > 0);
            pg_mail_last_queued($kept);

            if (!$kept || ($keep_refused !== 'handed')) {
                return false;
            }
        }
    }

    pg_mail_last_queued(true);
    pg_mail_last_error('');
    pg_mail_last_error_permanent(false);

    return true;
}

// The properties of a message email() just answered false for, with those who
// have it all the same (pg_mail_last_delivered()), to be stored.
function pg_mail_kept_with_delivered(array $properties)
{
    return function_exists('pg_mail_last_delivered')
        ? pg_mail_with_delivered($properties, pg_mail_last_delivered())
        : $properties;
}

// Write a message to the queue. Returns the row id, or 0 when it could not be
// written - the caller then sends the message itself. $state, when given
// (pg_mail_refused_state()), is what the row starts as in place of a message
// that waits.
//
// db_q() rather than db(): db() ends the request on a failed query,
// and a request that only wanted to send an e-mail must not die because the
// queue refused a row.
function pg_mail_enqueue(array $properties, $state = null)
{
    $state = is_array($state) ? $state : array('status' => 'queued', 'attempts' => 0, 'last_error' => '');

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
        "INSERT INTO mail_outbox (created_at, send_after, status, attempts, last_error, mail_type, recipient, subject, properties)
        VALUES (UNIX_TIMESTAMP(), 0, ?, ?, ?, ?, ?, ?, ?)",
        array(
            (string) $state['status'],
            (int) $state['attempts'],
            (string) $state['last_error'],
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

// What email() does with a queued message refused where it was sent at once,
// from its 'keep_refused' property. true, when it is left out: kept to be
// sent again (pg_mail_keep_refused()), and the answer is still false: it did
// not go, and a screen says so. 'handed': kept and answered true, as queueing
// does, for a caller that would send again, or undo its record, on false; a
// flow's e-mail box is one, as a box that fails may try itself again. false:
// nothing is kept, for a caller whose own waiting record, or whose person,
// sends it again: a message kept as well could go twice. Pure.
function pg_mail_refused_mode(array $properties)
{
    if (isset($properties['keep_refused'])) {
        return ($properties['keep_refused'] === 'handed') ? 'handed' : (bool) $properties['keep_refused'];
    }

    return (pg_mail_source_kind($properties) === 'flow') ? 'handed' : true;
}

// How a message refused where it was sent at once is kept. No job would pick
// up a waiting row, so it is failed, not queued: Communication › Sends shows
// the reason and Retry, and nothing sends it unasked weeks later when a job
// is set up. A failure for good counts the attempt, which reads Permanent
// there; one that may pass has none (pg_mail_failed_permanently()). Pure.
function pg_mail_refused_state($error, $permanent)
{
    return array(
        'status'     => 'failed',
        'attempts'   => $permanent ? 1 : 0,
        'last_error' => pg_mail_clip($error, 500),
    );
}

// Keeps a message email() was asked to queue but sent at once, no job being
// alive, and the mail server refused; the panel bell tells it. Returns the
// row id, 0 when it could not be kept.
function pg_mail_keep_refused(array $properties, $error, $permanent)
{
    if (!pg_mail_queue_ready()) {
        return 0;
    }

    $id = pg_mail_enqueue($properties, pg_mail_refused_state($error, $permanent));

    if ($id > 0) {
        $to = isset($properties['to']) ? $properties['to'] : '';

        pg_mail_refused_tell(array(
            'id'        => $id,
            'recipient' => is_array($to) ? (string) reset($to) : (string) $to,
            'reason'    => (string) $error,
        ), time());

        // The queue's run sweeps old rows, and here it may never run.
        pg_mail_queue_sweep(time());
    }

    return $id;
}

// What the bell does with one more refused message: null for a notice of its
// own, else the columns the newest mail_failed notice ($last: title, form_id,
// timestamp) gets, turned into the count of its messages. A notice nobody has
// opened takes every message of a day and comes up again; one somebody opened
// takes those of its first hour, so an outage tells once an hour at most and
// never once a message. Pure.
function pg_mail_refused_fold($last, $opened, $now)
{
    if (!is_array($last) || !isset($last['timestamp'])) {
        return null;
    }

    if (((int) $now - (int) $last['timestamp']) >= ($opened ? 3600 : 86400)) {
        return null;
    }

    // One message has its row in form_id; a summary has its count in title.
    $count = ((int) $last['form_id'] > 0) ? 1 : max(1, (int) $last['title']);

    return array(
        'title'       => (string) ($count + 1),
        'form_id'     => '',
        'order_total' => '',
        'timestamp'   => $opened ? (int) $last['timestamp'] : (int) $now,
    );
}

// Tells the panel bell of a refused message (id, recipient, reason), folded
// into the notice before it when they belong together. The lock keeps two
// requests refused at once from writing a notice each; without it the notice
// is written all the same. Invoices' e-mails have a notice of their own
// (erp_alert_invoice_mail_failed()), for other readers, and are left out.
function pg_mail_refused_tell(array $message, $now)
{
    $lock = "CONCAT('pg_mail_refused_', MD5(DATABASE()))";
    $locked = ((int) _pg_mail_value("SELECT GET_LOCK(" . $lock . ", 3)") === 1);

    $result = db_q(
        "SELECT id, title, form_id, timestamp, readed
        FROM notifications
        WHERE (action = 'mail_failed') AND ((order_total IS NULL) OR (order_total <> 'erp_invoice'))
        ORDER BY id DESC
        LIMIT 1");

    $last = ($result instanceof mysqli_result) ? mysqli_fetch_assoc($result) : null;
    $opened = false;

    if (is_array($last)) {
        $opened = pg_schema_has('notification_reads')
            ? ((int) _pg_mail_value("SELECT COUNT(*) FROM notification_reads WHERE notification_id = ?", array((int) $last['id'])) > 0)
            : ((int) $last['readed'] > 0);
    }

    $fold = pg_mail_refused_fold($last, $opened, $now);

    if ($fold !== null) {
        db_q(
            "UPDATE notifications SET title = ?, form_id = ?, order_total = ?, timestamp = ? WHERE id = ?",
            array($fold['title'], $fold['form_id'], $fold['order_total'], $fold['timestamp'], (int) $last['id']));
    } else {
        foreach (pg_mail_given_up_notices(array($message)) as $notice) {
            create_notification($notice);
        }
    }

    if ($locked) {
        _pg_mail_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }
}

// The first value of a query, null when it fails or finds nothing. db_value()
// ends the request on a failed query, and a visitor's request must not end
// because a refused e-mail could not be told.
function _pg_mail_value($sql, array $params = array())
{
    $result = db_q($sql, $params);
    $row = ($result instanceof mysqli_result) ? mysqli_fetch_row($result) : null;

    return is_array($row) ? $row[0] : null;
}

// Whether a message that did not leave may be sent again when what asked for
// it is asked again: refused for a reason that may pass, or left waiting by a
// Retry while no job works the queue. One that waits for a job that runs is
// on its way, and a permanent failure would only fail again. Pure.
function pg_mail_refused_again_due($status, $attempts, $job_alive)
{
    if ((string) $status === 'failed') {
        return !pg_mail_failed_permanently($status, $attempts);
    }

    return ((string) $status === 'queued') && !$job_alive;
}

// Sends again the newest message to $recipient that carries $ref in its
// 'resend_ref' property and did not leave since $since. For a caller that
// writes to an address once a day: a message that never left must not use up
// the day, and the kept one going is still one message. Returns
// pg_mail_queue_retry()'s answer, '' when there is nothing to send.
function pg_mail_refused_again($recipient, $ref, $since)
{
    if (((string) $ref === '') || !pg_mail_queue_ready()) {
        return '';
    }

    $rows = db_items(
        "SELECT id, status, attempts, properties
        FROM mail_outbox
        WHERE
            (created_at >= '" . (int) $since . "')
            AND (recipient = '" . e(pg_mail_clip((string) $recipient, 255)) . "')
        ORDER BY id DESC
        LIMIT 20");

    foreach ((array) $rows as $row) {
        $properties = pg_mail_properties_decode($row['properties']);

        if (!is_array($properties) || !isset($properties['resend_ref']) || ((string) $properties['resend_ref'] !== (string) $ref)) {
            continue;
        }

        if (!pg_mail_refused_again_due($row['status'], $row['attempts'], pg_mail_job_alive())) {
            return '';
        }

        $outcome = pg_mail_queue_retry($row['id']);

        // Refused once more with no job to try it later: it goes back to
        // failed, as it was kept, rather than wait for a run nobody starts.
        if (($outcome === 'unsent') && !pg_mail_job_alive()) {
            db_q("UPDATE mail_outbox SET status = 'failed', attempts = 0, send_after = 0 WHERE (id = ?) AND (status = 'queued')", array((int) $row['id']));
        }

        return $outcome;
    }

    return '';
}

// Sent rows are kept a week and failed ones a month, so the mail queue
// screen can show what happened, then swept.
function pg_mail_queue_sweep($now)
{
    db_q("DELETE FROM mail_outbox WHERE (status = 'sent') AND (sent_at < " . ((int) $now - 604800) . ")");
    db_q("DELETE FROM mail_outbox WHERE (status IN ('failed', 'suppressed')) AND (created_at < " . ((int) $now - 2592000) . ")");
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

// The queued and sent messages about records, whoever they went to: the
// notice of a submission or an order to the staff holds the sender's name,
// address and answers. $about: 'form' and 'order' => the records' ids.
// 'source' is read as pg_mail_properties_encode() writes it; a quote inside
// the message's own text is escaped there, so no text can match.
function pg_mail_about_ids(array $about)
{
    $about = array_filter(array_intersect_key($about, array('form' => 0, 'order' => 0)));

    if (!$about || !pg_mail_queue_ready()) {
        return array();
    }

    $rows = db_items(
        "SELECT id, mail_type, status, SUBSTRING_INDEX(SUBSTRING_INDEX(properties, CONCAT('\"source\":\"', mail_type, ':'), -1), '\"', 1) AS about
        FROM mail_outbox
        WHERE (mail_type IN ('" . implode("', '", array_keys($about)) . "')) AND (properties LIKE CONCAT('%\"source\":\"', mail_type, ':%'))
        ORDER BY id");

    return pg_mail_about_pick((array) $rows, $about);
}

// The rows of pg_mail_about_ids() that are about these records. An order's
// message that still waits is left out: it may be somebody else's ticket or
// key, and it goes out first. Pure.
function pg_mail_about_pick(array $rows, array $about)
{
    $ids = array();

    foreach ($rows as $row) {
        $kind = (string) $row['mail_type'];
        $waits = ($kind === 'order') && in_array($row['status'], array('queued', 'sending'), true);

        if (!$waits && in_array((int) $row['about'], array_map('intval', $about[$kind] ?? array()), true)) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

// Sends a queued or failed message again (the Sends list's Retry). A message
// being sent is left alone and a sent one is not sent again. While no
// scheduled job works the queue, or none comes soon, it is sent now on its
// own. Returns 'queued', '' when no row changed, or, for the send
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

    if (pg_mail_waits_for_job()) {
        return 'queued';
    }

    $started = microtime(true);
    $sent = pg_mail_queue_run(1, 20, $id)['sent'];
    pg_mail_now_spent(microtime(true) - $started);

    return pg_mail_queue_retry_outcome($sent, (string) db_value("SELECT status FROM mail_outbox WHERE id = '" . $id . "'"));
}

// The addresses the site's own mail leaves from, as the config row holds
// them now. Read before a save of the settings and compared after it.
function pg_mail_queue_senders()
{
    $row = db_item("SELECT email_address, ecommerce_email_address FROM config");

    return is_array($row) ? $row : array('email_address' => '', 'ecommerce_email_address' => '');
}

// Which of those addresses a save replaced: old => new, old in lower case.
// The shop's address is the site's while its own box is empty. An address
// still in use in the other box is left out, as is one with no valid
// successor. Pure.
function pg_mail_queue_senders_changed($before, $after)
{
    $read = function ($row) {
        $site = trim((string) ($row['email_address'] ?? ''));
        $shop = trim((string) ($row['ecommerce_email_address'] ?? ''));

        return array('site' => $site, 'shop' => ($shop !== '') ? $shop : $site);
    };

    $before = $read($before);
    $after = $read($after);
    $used = array_map('strtolower', $after);
    $moved = array();

    foreach ($before as $box => $address) {
        $address = strtolower($address);

        if (($address === '') || isset($moved[$address]) || in_array($address, $used, true) || !filter_var($after[$box], FILTER_VALIDATE_EMAIL)) {
            continue;
        }

        $moved[$address] = $after[$box];
    }

    return $moved;
}

// A stored message with its From and Reply-To at the new address, or null
// when it is not one of the site's own: a mailbox's mail (its own server,
// account or outcome handler) and a campaign keep the sender they name. The
// text is never touched. Pure.
function pg_mail_queue_sender_moved($properties, $moved)
{
    if (!empty($properties['smtp']) || !empty($properties['connection']) || !empty($properties['on_outcome']) || (($properties['type'] ?? 'system') === 'campaign')) {
        return null;
    }

    $changed = false;

    foreach (array('from_email_address', 'reply_to') as $field) {
        $address = is_string($properties[$field] ?? null) ? strtolower(trim($properties[$field])) : '';

        if (isset($moved[$address])) {
            $properties[$field] = $moved[$address];
            $changed = true;
        }
    }

    return $changed ? $properties : null;
}

// After a save of the settings: the messages that wait, and the given-up ones
// a Retry would send, leave from the new address. A sending service refuses a
// From at a domain it does not know, for good. One being sent now is changed
// too: the run has read it already, and one that fails waits for another try.
// Returns how many were changed.
function pg_mail_queue_senders_follow($before)
{
    $moved = pg_mail_queue_senders_changed($before, pg_mail_queue_senders());

    if (!$moved || !pg_mail_queue_ready()) {
        return 0;
    }

    $count = 0;

    foreach (array_keys($moved) as $old) {
        $like = "'%" . escape(escape_like($old)) . "%'";
        $last = 0;

        // A few rows at a time: a row carries its attachments.
        do {
            $rows = db_items(
                "SELECT id, properties
                FROM mail_outbox
                WHERE
                    (id > '" . $last . "')
                    AND (status IN ('queued', 'sending', 'failed'))
                    AND (LOWER(properties) LIKE " . $like . ")
                ORDER BY id
                LIMIT 20");

            foreach ($rows as $row) {
                $last = (int) $row['id'];
                $properties = json_decode((string) $row['properties'], true);
                $properties = is_array($properties) ? pg_mail_queue_sender_moved($properties, $moved) : null;
                $json = is_array($properties) ? pg_mail_properties_encode($properties) : false;

                if ($json === false) {
                    continue;
                }

                db_q("UPDATE mail_outbox SET properties = ? WHERE (id = ?) AND (status IN ('queued', 'sending', 'failed'))", array($json, $last));
                $count += (mysqli_affected_rows(db::$con) > 0) ? 1 : 0;
            }
        } while (count($rows) === 20);
    }

    return $count;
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
        // Who of its recipients did not get it ('on_missed').
        'workspace_mail_missed' => array('function' => 'ws_mail_send_missed', 'file' => 'includes/workspace/mail_missed.php'),
        // The receipt of an online withdrawal: the statement holds when it left.
        'withdrawal_receipt' => array('function' => 'pg_withdrawal_receipt_sent', 'file' => 'includes/fn/withdrawal_receipt.php'),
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
    $ref = (isset($properties['outcome_ref']) && is_scalar($properties['outcome_ref'])) ? (string) $properties['outcome_ref'] : '';

    return pg_mail_handler_run($name, $outbox_id,
        array((int) $outbox_id, (string) $outcome, $ref, (string) $error, empty($properties['keep_mime']) ? '' : (string) $mime), $handlers);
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

    require_once(PG_FUNCTIONS_DIR . '/includes/mail/recipients.php');

    return pg_mail_missed_call($after, $outbox_id, pg_mail_missed_reasons($after, $error, $said),
        array_values(array_diff(pg_mail_still_waiting($before), pg_mail_still_waiting($after))), $handlers);
}

// Calls one handler of pg_mail_outcome_handlers() by its name, as
// pg_mail_outcome_call() says.
function pg_mail_handler_run($name, $outbox_id, array $arguments, $handlers = null)
{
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

    try {
        call_user_func_array($function, $arguments);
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
        $properties = pg_mail_properties_decode($row['properties']);

        pg_mail_outcome_call($properties, $id, $outcome, lang('It was deleted from the mail queue before it was sent.'), '');
        pg_mail_missed_given_up($properties, $properties, $id, lang('It was deleted from the mail queue before it was sent.'));
    }

    return true;
}

// The order due messages leave in, as SQL conditions: first what a person
// is waiting for (a password reset, an order's e-mail), then the rest. A day
// of junk forms and comments queues hundreds of notices, and in plain queue
// order a customer's reset link waited behind them all.
function pg_mail_queue_lanes()
{
    return array("(mail_type IN ('account', 'order'))", "(mail_type NOT IN ('account', 'order'))");
}

// The next due message to send: the oldest of the first lane that has one,
// or the one row named when it is due. 0 when nothing is.
function pg_mail_queue_next_id($only_id = 0)
{
    $lanes = ((int) $only_id > 0) ? array("(id = '" . (int) $only_id . "')") : pg_mail_queue_lanes();

    foreach ($lanes as $lane) {
        $id = (int) db_value(
            "SELECT id
            FROM mail_outbox
            WHERE
                (status = 'queued')
                AND (send_after <= UNIX_TIMESTAMP())
                AND " . $lane . "
            ORDER BY send_after, id
            LIMIT 1");

        if ($id) {
            return $id;
        }
    }

    return 0;
}

// The 'to' a queued message is sent with once the blocked addresses are out of
// it, null when nobody is left. One who has the message already is not sent to
// again, so a block on them does not keep it from the others it waits for.
// $blocked_among: pg_mail_bounce_blocked_among(). Pure.
function pg_mail_queue_gate(array $properties, callable $blocked_among)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/mail/recipients.php');

    $to = $properties['to'];
    $delivered = (array) ($properties['delivered'] ?? array());
    $blocked = call_user_func($blocked_among, pg_mail_bounce_lookup_addresses(pg_mail_still_waiting(array('to' => $to, 'delivered' => $delivered))));

    if (!$blocked) {
        return $to;
    }

    $keep = pg_mail_bounce_split($to, $blocked)['keep'];

    if (!$keep || ($delivered && !pg_mail_still_waiting(array('to' => $keep) + $properties))) {
        return null;
    }

    return is_array($to) ? $keep : $keep[0];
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

    require_once(PG_FUNCTIONS_DIR . '/includes/mail/recipients.php');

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

            // Only a row given up is read whole, for its outcome handler.
            $lost = pg_mail_properties_decode(db_value("SELECT properties FROM mail_outbox WHERE id = '" . (int) $row['id'] . "'"));

            $given_up[] = array('id' => (int) $row['id'], 'recipient' => pg_mail_missed_by($row['recipient'], $lost), 'reason' => $update['last_error']);

            pg_mail_outcome_call($lost, $row['id'], 'failed', $update['last_error'], '');
            pg_mail_missed_given_up($lost, $lost, $row['id'], $update['last_error']);
        }
    }

    for ($looked = 0; ($looked < (int) $limit) && (microtime(true) < $deadline); $looked++) {

        $id = pg_mail_queue_next_id($only_id);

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

        $whole = $properties;

        // The send gate, before the send and never after: an address that
        // bounced hard, complained or soft-bounced past the limit gets
        // nothing more. Only those recipients are dropped; a message left
        // with none is suppressed, a queue outcome rather than a failure:
        // no attempt counted, no notice, no retry.
        if (isset($properties['to']) && function_exists('pg_mail_bounce_blocked_among')) {
            $properties['to'] = pg_mail_queue_gate($properties, 'pg_mail_bounce_blocked_among');

            if ($properties['to'] === null) {
                db(
                    "UPDATE mail_outbox
                    SET
                        status = 'suppressed',
                        last_error = '" . e(pg_mail_clip(lang('Not sent: the address bounced or complained.'), 500)) . "',
                        claimed_at = 0
                    WHERE id = '" . $id . "'");

                $result['suppressed']++;

                pg_mail_outcome_call($properties, $id, 'suppressed', lang('Not sent: the address bounced or complained.'), '');
                pg_mail_missed_given_up($whole, $whole, $id, lang('Not sent: the address bounced or complained.'));

                continue;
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
            $told = pg_mail_last_missed();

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

            // Those the gate took out did not get it either.
            $stopped = array_diff(pg_mail_still_waiting($whole), pg_mail_still_waiting($properties));
            pg_mail_missed_call($properties, $id, $told['missed'] + array_fill_keys($stopped, lang('Not sent: the address bounced or complained.')), $told['got']);

            continue;
        }

        $result['failed']++;

        $error = pg_mail_clip(pg_mail_last_error(), 500);

        $permanent = pg_mail_last_error_permanent();
        $told = pg_mail_last_missed();

        // Who has it already is passed by at the next attempt, or when staff
        // press Retry.
        $stored = pg_mail_properties_decode($row['properties']);
        $kept = pg_mail_kept_with_delivered($stored);

        if ($kept !== $stored) {
            db_q("UPDATE mail_outbox SET properties = ? WHERE id = ?", array((string) pg_mail_properties_encode($kept), (string) $id));
        }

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
                'vars'   => array(pg_mail_missed_by($row['recipient'], $kept), $attempt, $error),
            )), 'UNKNOWN');

            $given_up[] = array('id' => $id, 'recipient' => pg_mail_missed_by($row['recipient'], $kept), 'reason' => $error);

            pg_mail_outcome_call($properties, $id, 'failed', $error, '');
            pg_mail_missed_given_up($stored, $kept, $id, $error, $told['missed']);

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

    pg_mail_queue_sweep(time());

    return $result;
}

// List-Unsubscribe headers for a commercial message (RFC 2369, RFC 8058).
// The URL is the one-click address: a mail client POSTs
// "List-Unsubscribe=One-Click" to it, without a page or a confirmation,
// which is what List-Unsubscribe-Post announces. Without a URL there is
// nothing a client could post to, and no header is sent.
//
// Both addresses are plain ASCII, as the header must be: a domain written with
// other letters in its xn-- form, everything else percent-encoded. A mailto
// address the form cannot be made for is left out.
function pg_mail_list_unsubscribe_headers($mailto, $url)
{
    $mailto = (string) $mailto;
    $url = pg_product_picture_outside($url);

    if ($url === '') {
        return array();
    }

    $value = '<' . $url . '>';
    $at = strrpos($mailto, '@');
    $domain = ($at === false) ? '' : pg_email_domain_ascii(substr($mailto, $at + 1));

    if ($at && (preg_match('/^[A-Za-z0-9.\-\[\]:]+$/D', $domain) === 1)) {
        $value = '<mailto:' . rawurlencode(substr($mailto, 0, $at)) . '@' . $domain . '?subject=unsubscribe>, ' . $value;
    }

    return array(
        'List-Unsubscribe'      => $value,
        'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
    );
}

// The headers for one recipient. The URL carries the same id and signature
// as the preferences link in the footer, so a site without ENCRYPTION_KEY -
// which cannot sign - sends no header rather than a link that cannot work,
// and neither does an empty address or one without "@". $contact_id is the
// contact the message goes to, 0 for none.
function pg_mail_list_unsubscribe_for($email_address, $mailto, $contact_id = 0)
{
    $url = pg_email_preferences_url($email_address, $contact_id);

    if ($url === '') {
        return array();
    }

    return pg_mail_list_unsubscribe_headers($mailto, $url . '&unsubscribe=1');
}
