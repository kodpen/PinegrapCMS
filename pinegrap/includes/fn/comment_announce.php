<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The announcement of a comment: the e-mails to the topic's author and to its
 * followers, sent once, when the comment is first published.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: comment_announce.
//
// comments.announced_timestamp is when the comment was announced, 0 while it
// was not. Every path that publishes a comment calls pg_comment_announce(),
// which asks and writes that stamp in one UPDATE: of two saves at once one
// mails, and a comment hidden and shown again mails nobody.
//
// The messages are built first and kept (pg_comment_announce_mail(), called by
// the two comment e-mails in mail.php); then their mail queue rows and the stamp are written in one
// transaction. A run that is cut leaves both or neither, never a stamped
// comment with half of its followers told. A comment left published without a
// stamp is announced by the general job (pg_comment_announce_missed()).
//
// An address gets one e-mail about a comment, whatever roles it has: these two
// go to nobody the administrators' or the asker's e-mail went to
// (pg_comment_mail_recipients()).
//
// A path that publishes without announcing (an imported comment, a staff
// answer to a product question) writes the stamp with the row.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// A comment published this many seconds ago and still without a stamp was cut
// off while it was announced; one older than the second limit is left alone.
const PG_COMMENT_ANNOUNCE_MISSED_AFTER = 600;
const PG_COMMENT_ANNOUNCE_MISSED_UNTIL = 86400;

/**
 * Whether comments.announced_timestamp is there. False until the upgrade has
 * run, since files land before it.
 *
 * @return bool
 */
function pg_comment_announce_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('comments', 'announced_timestamp');
    }

    return $ready;
}

/**
 * The UPDATE that asks for a comment's announcement and takes it: one changed
 * row is a yes, none is a comment that is not published or was announced
 * before. Pure.
 *
 * @param int $comment_id
 * @return string
 */
function pg_comment_announce_claim_sql($comment_id)
{
    return
        "UPDATE comments
        SET announced_timestamp = UNIX_TIMESTAMP()
        WHERE
            (id = '" . (int) $comment_id . "')
            AND (published = '1')
            AND (announced_timestamp = 0)";
}

/**
 * @param int $comment_id
 * @return bool whether this call is the one that announces the comment
 */
function pg_comment_announce_claim($comment_id)
{
    return db_q(pg_comment_announce_claim_sql($comment_id)) && (mysqli_affected_rows(db::$con) === 1);
}

/**
 * The stamp of a comment written together with its row by a path that
 * announces nothing: the time given for a published comment (never 0, which
 * reads as not announced), 0 for one that waits, whose first publishing
 * announces it. Pure.
 *
 * @param mixed $published
 * @param mixed $time
 * @return int
 */
function pg_comment_announce_stamp($published, $time)
{
    return ((string) $published === '1') ? max(1, (int) $time) : 0;
}

/**
 * The stamp of a comment copied with its page: the original's own; a
 * published original without one gives its writing time. Pure.
 *
 * @param array $comment the original row
 * @return int
 */
function pg_comment_announce_copy_stamp(array $comment)
{
    $stamp = max(0, (int) ($comment['announced_timestamp'] ?? 0));

    return ($stamp > 0) ? $stamp : pg_comment_announce_stamp($comment['published'] ?? '0', $comment['created_timestamp'] ?? 0);
}

/**
 * Who a comment's announcement goes to, from the settings of its page: the
 * topic's author (pg_comment_submitter_mail_due()) and the followers. Pure.
 *
 * @param mixed $row pg_comment_announce_row()
 * @return array submitter, watchers
 */
function pg_comment_announce_targets($row)
{
    if (!is_array($row)) {
        return array('submitter' => false, 'watchers' => false);
    }

    return array(
        'submitter' => pg_comment_submitter_mail_due((string) $row['item_type'], (int) $row['item_id'], (int) $row['comments_submitter_email_page_id'], (int) $row['created_user_id'], (int) $row['submitter_user_id'], !empty($row['filled_for_other'])),
        'watchers'  => ((int) $row['comments_watcher_email_page_id'] > 0),
    );
}

/**
 * The comment with what decides its announcement.
 *
 * @param int $comment_id
 * @return array|null
 */
function pg_comment_announce_row($comment_id)
{
    $row = db_item(
        "SELECT
            comments.id,
            comments.item_type,
            comments.item_id,
            comments.published,
            comments.created_user_id,
            writer.user_email AS writer_address,
            " . (pg_product_questions_ready() ? 'comments.kind' : "'comment' AS kind") . ",
            " . (pg_comment_announce_ready() ? 'comments.announced_timestamp' : '0 AS announced_timestamp') . ",
            page.comments_submitter_email_page_id,
            page.comments_watcher_email_page_id,
            forms.user_id AS submitter_user_id
        FROM comments
        LEFT JOIN page ON page.page_id = comments.page_id
        LEFT JOIN user AS writer ON writer.user_id = comments.created_user_id
        LEFT JOIN forms ON (comments.item_type = 'submitted_form') AND (forms.id = comments.item_id)
        WHERE comments.id = '" . (int) $comment_id . "'");

    if (!is_array($row) || !$row) {
        return null;
    }

    $row['filled_for_other'] = ((int) $row['created_user_id'] > 0)
        && ((int) $row['created_user_id'] === (int) $row['submitter_user_id'])
        && ((int) $row['comments_submitter_email_page_id'] > 0)
        && pg_comment_form_filled_for_other(pg_comment_record_id($row['item_type'], $row['item_id']), $row['created_user_id']);

    return $row;
}

/**
 * Whether publishing this comment now would send an announcement, for a dry
 * run. Sends and stamps nothing.
 *
 * @param int $comment_id
 * @return bool
 */
function pg_comment_announce_would_mail($comment_id)
{
    $row = pg_comment_announce_row($comment_id);

    return ($row !== null) && ((int) $row['announced_timestamp'] === 0) && in_array(true, pg_comment_announce_targets($row), true);
}

/**
 * The messages of the announcement being built.
 *
 * @param string     $step    'open' starts a list, 'add' keeps $message in the
 *                            open list, 'close' ends it
 * @param array|null $message email() properties
 * @return bool|array 'add': whether a list is open; 'close': its messages
 */
function pg_comment_announce_list($step, $message = null)
{
    static $list = null;

    if ($step === 'open') {
        $list = array();

        return true;
    }

    if ($step === 'close') {
        $messages = (array) $list;
        $list = null;

        return $messages;
    }

    if ($list === null) {
        return false;
    }

    $list[] = $message;

    return true;
}

/**
 * The send of the two comment e-mails (send_comment_email_to_watchers(),
 * send_comment_email_to_custom_form_submitter()): while an announcement is
 * being built the message is kept for it, else it goes to email().
 *
 * @param array $properties email() properties
 * @return bool
 */
function pg_comment_announce_mail(array $properties)
{
    return pg_comment_announce_list('add', $properties) || email($properties);
}

/**
 * The messages of one comment e-mail, built without sending one.
 *
 * @param callable $send sends it
 * @return array of email() properties
 */
function pg_comment_announce_collect($send)
{
    $messages = array();
    pg_comment_announce_list('open');

    try {
        $send();
    } finally {
        $messages = pg_comment_announce_list('close');
    }

    return $messages;
}

/**
 * The built messages that go out: one to an address, none to one that hears
 * of the comment another way (pg_comment_mail_recipients()). Pure.
 *
 * @param array $built  email() properties by role: submitter, watcher
 * @param array $told   addresses that hear of it another way, by role: administrator, asker
 * @param mixed $writer the writer's address, '' for a guest
 * @return array of email() properties
 */
function pg_comment_announce_kept(array $built, array $told, $writer)
{
    $lists = $told;

    foreach ($built as $role => $messages) {
        $lists[$role] = array_column($messages, 'to');
    }

    $recipients = pg_comment_mail_recipients($lists, $writer);
    $kept = array();

    foreach ($built as $role => $messages) {
        foreach ($messages as $message) {
            $at = array_search(trim((string) $message['to']), $recipients[$role], true);

            if ($at !== false) {
                unset($recipients[$role][$at]);
                $kept[] = $message;
            }
        }
    }

    return $kept;
}

/**
 * Builds the announcement's messages without sending one.
 *
 * @param int   $comment_id
 * @param array $targets pg_comment_announce_targets()
 * @param array $told    see pg_comment_announce_kept()
 * @param mixed $writer  the writer's address, '' for a guest
 * @return array of email() properties
 */
function pg_comment_announce_messages($comment_id, array $targets, array $told, $writer)
{
    $built = array();

    if ($targets['submitter']) {
        $built['submitter'] = pg_comment_announce_collect(function () use ($comment_id) {
            send_comment_email_to_custom_form_submitter($comment_id);
        });
    }

    if ($targets['watchers']) {
        $built['watcher'] = pg_comment_announce_collect(function () use ($comment_id) {
            send_comment_email_to_watchers($comment_id);
        });
    }

    return pg_comment_announce_kept($built, $told, $writer);
}

/**
 * Announces a published comment to its topic's author and followers, unless
 * it was announced before. Every path that publishes a comment calls it after
 * the comment is written as published and the record's counters are rebuilt.
 *
 * @param int   $comment_id
 * @param array $options claim_first: the stamp is taken before the messages
 *                       are built, so a comment whose drawing ends the process
 *                       is not tried again (pg_comment_announce_missed());
 *                       skip_submitter: the author is left out, for a caller
 *                       that knows a guest wrote under their own record;
 *                       told: the administrators' addresses this comment was
 *                       mailed to, for a caller that knows them (none:
 *                       array()); left out, they are those it was mailed to
 *                       when it was written (pg_comment_admin_told())
 * @return bool whether this call announced it
 */
function pg_comment_announce($comment_id, array $options = array())
{
    $claim_first = !empty($options['claim_first']);
    $comment_id = (int) $comment_id;
    $row = ($comment_id > 0) ? pg_comment_announce_row($comment_id) : null;

    if (($row === null) || ((string) $row['published'] !== '1') || ((int) $row['announced_timestamp'] > 0)) {
        return false;
    }

    $targets = pg_comment_announce_targets($row);

    if (!empty($options['skip_submitter'])) {
        $targets['submitter'] = false;
    }

    $told = array('administrator' => array(), 'asker' => array());
    $writer = (string) $row['writer_address'];

    // One comment, one e-mail to an address.
    if (in_array(true, $targets, true)) {
        $told['administrator'] = isset($options['told']) ? (array) $options['told'] : pg_comment_admin_told($comment_id);
        $told['asker'] = ((string) $row['kind'] === 'answer') ? array_filter(array(pg_product_question_asker_address($comment_id))) : array();
    }

    // The submitter's page is not drawn for an address it does not go to.
    if ($targets['submitter']
        && !pg_comment_mail_recipients($told + array('submitter' => array(pg_comment_submitter_address($row['item_id']))), $writer)['submitter']) {
        $targets['submitter'] = false;
    }

    // Before the upgrade there is nothing to ask: mailed each time.
    if (!pg_comment_announce_ready()) {
        foreach (pg_comment_announce_messages($comment_id, $targets, $told, $writer) as $properties) {
            email($properties);
        }

        return true;
    }

    if ($claim_first && !pg_comment_announce_claim($comment_id)) {
        return false;
    }

    // A visitor who leaves the page does not end the work half way.
    if (function_exists('ignore_user_abort')) {
        pg_ignore_user_abort(true);
    }

    // A demonstration site sends nothing and queues nothing, as email().
    $messages = pg_demo() ? array() : pg_comment_announce_messages($comment_id, $targets, $told, $writer);

    if (!$messages) {
        return $claim_first || pg_comment_announce_claim($comment_id);
    }

    $stored = pg_comment_announce_store($comment_id, $messages, $claim_first);

    if ($stored === null) {
        return false;
    }

    // A message the queue could not take goes out as any other e-mail does.
    foreach ($stored['left'] as $properties) {
        email($properties);
    }

    // Without a scheduled job nobody works the queue: sent in this request.
    // While one runs, but not soon, the first few are; the rest wait for it.
    foreach ($stored['ids'] as $id) {
        if (pg_mail_waits_for_job()) {
            break;
        }

        $started = microtime(true);
        pg_comment_announce_send_row($id);
        pg_mail_now_spent(microtime(true) - $started);
    }

    return true;
}

/**
 * Writes the messages to the mail queue and takes the stamp, all or nothing.
 * The rows come before the stamp: on a comments table that is still MyISAM
 * the stamp cannot be rolled back, and this way it is only there once the
 * rows are.
 *
 * @param int   $comment_id
 * @param array $messages
 * @param bool  $claimed the stamp was taken before
 * @return array|null ids (queue rows), left (messages the queue refused);
 *                    null when another run announced the comment or the
 *                    database failed, and nothing was written
 */
function pg_comment_announce_store($comment_id, array $messages, $claimed)
{
    if (!db_q("START TRANSACTION")) {
        return null;
    }

    $ids = array();
    $left = array();

    foreach ($messages as $properties) {
        $id = pg_mail_enqueue($properties);

        if ($id > 0) {
            $ids[] = $id;
        } else {
            $left[] = $properties;
        }
    }

    if ((!$claimed && !pg_comment_announce_claim($comment_id)) || !db_q("COMMIT")) {
        db_q("ROLLBACK");

        return null;
    }

    return array('ids' => $ids, 'left' => $left);
}

/**
 * Sends one row of the announcement in this request, on a site whose queue no
 * job works or none comes soon. A sent row is taken away; a refused one is
 * left for a job that runs, or kept as failed with its notice, as email()
 * does. A run cut in between leaves the
 * other rows waiting in the mail queue, where Run now or the first job sends
 * them.
 *
 * @param int $id
 */
function pg_comment_announce_send_row($id)
{
    $id = (int) $id;

    if (!db_q("UPDATE mail_outbox SET status = 'sending', claimed_at = UNIX_TIMESTAMP() WHERE (id = '" . $id . "') AND (status = 'queued')")
        || (mysqli_affected_rows(db::$con) !== 1)) {
        return;
    }

    $row = db_item("SELECT recipient, properties FROM mail_outbox WHERE id = '" . $id . "'");
    $properties = $row ? pg_mail_properties_decode($row['properties']) : false;

    if (is_array($properties) && email($properties)) {
        db_q("DELETE FROM mail_outbox WHERE id = '" . $id . "'");

        return;
    }

    $state = is_array($properties)
        ? pg_mail_now_failed_state(pg_mail_last_error(), pg_mail_last_error_permanent(), pg_mail_job_alive())
        : pg_mail_refused_state(lang('The stored message could not be read.'), true);

    db_q("UPDATE mail_outbox SET status = ?, attempts = ?, last_error = ?, claimed_at = 0 WHERE id = ?",
        array($state['status'], (string) $state['attempts'], $state['last_error'], (string) $id));

    // One the job tries again is not given up yet.
    if ($state['status'] === 'failed') {
        pg_mail_refused_tell(array('id' => $id, 'recipient' => (string) ($row['recipient'] ?? ''), 'reason' => $state['last_error']), time());
    }
}

/**
 * The published comments whose announcement was cut off: written or changed
 * within the last day, not touched for ten minutes, no stamp. Each half reads
 * an index of its own. A comment of no page (a reply to a form submission)
 * is announced nowhere. Pure.
 *
 * @param int $now
 * @return string
 */
function pg_comment_announce_missed_sql($now)
{
    $from = (int) $now - PG_COMMENT_ANNOUNCE_MISSED_UNTIL;
    $until = (int) $now - PG_COMMENT_ANNOUNCE_MISSED_AFTER;
    $halves = array();

    foreach (array('created_timestamp', 'last_modified_timestamp') as $column) {
        $halves[] =
            "(SELECT id
            FROM comments
            WHERE
                (" . $column . " >= " . $from . ")
                AND (created_timestamp <= " . $until . ")
                AND (last_modified_timestamp <= " . $until . ")
                AND (published = '1')
                AND (announced_timestamp = 0)
                AND (page_id > 0))";
    }

    return implode(' UNION ', $halves) . ' ORDER BY id LIMIT 20';
}

/**
 * Announces what a cut run left (the general job). Each comment is stamped
 * first, so this is its last try. Nothing is done while an upgrade is under
 * way: the step that adds the stamp fills it for the comments published
 * before, and until it has, they read as not announced.
 *
 * @return int comments announced
 */
function pg_comment_announce_missed()
{
    if (!pg_comment_announce_ready() || pg_schema_upgrade_pending()) {
        return 0;
    }

    $announced = 0;

    foreach (db_values(pg_comment_announce_missed_sql(time())) as $id) {
        if (pg_comment_announce($id, array('claim_first' => true))) {
            $announced++;
        }
    }

    return $announced;
}
