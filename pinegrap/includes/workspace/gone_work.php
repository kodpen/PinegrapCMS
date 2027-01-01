<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the work that waits for a person who is gone: the account was
 * deleted, disabled or taken out of the team. The e-mail conversations they
 * hold go back to nobody, so the rest of the team sees them as free, and an
 * approval request only they could still settle says so in its channel and to
 * whoever asked. Their running task timer stops. Called where their channels
 * pass on (channel_gone.php). A
 * conversation still in their name goes back to nobody when its customer
 * writes again (mail.php, mail_phone.php).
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
 * Stops the task timer of a gone person: only its owner can stop a running
 * timer, so it would run on, and what was worked could never be billed. One
 * that ran past a working day is kept as not billable, as a task that goes to
 * the bin keeps it (ws_task_time_close()).
 *
 * @param int  $user_id
 * @param bool $deleted the account is deleted: nobody is there to tell
 * @return int how many were stopped
 */
function ws_gone_timer_stop($user_id, $deleted)
{
    if (((int) $user_id <= 0) || !function_exists('ws_task_time_ready') || !ws_task_time_ready()) {
        return 0;
    }

    $running = (array) db_items("SELECT * FROM ws_task_time WHERE user_id = '" . (int) $user_id . "' AND minutes = 0 AND started_at > 0");

    foreach ($running as $row) {
        ws_task_time_close($row, null, !$deleted);
    }

    return count($running);
}

/**
 * Lets go of the e-mail conversations a gone person holds: nobody holds them
 * after. A closed one keeps the name of whoever answered it while the
 * account exists; a deleted account lets go of those too, as a customer who
 * writes again would reach an account that is not there.
 *
 * @param int  $user_id
 * @param bool $deleted the account is deleted, not only out of the team
 * @return int how many conversations were let go
 */
function ws_gone_mail_release($user_id, $deleted)
{
    if (((int) $user_id <= 0) || !function_exists('ws_mail_ready') || !ws_mail_ready()) {
        return 0;
    }

    $held = (array) db_items("SELECT id, message_id FROM ws_mail_conversations
        WHERE assignee_id = '" . (int) $user_id . "'" . ($deleted ? '' : " AND status <> 'closed'"));

    foreach ($held as $row) {
        db("UPDATE ws_mail_conversations SET assignee_id = 0, updated_at = '" . time() . "'
            WHERE id = '" . (int) $row['id'] . "' AND assignee_id = '" . (int) $user_id . "'");

        // The card is drawn again for everybody reading the channel.
        if ((int) $row['message_id'] > 0) {
            ws_message_touch((int) $row['message_id']);
        }
    }

    return count($held);
}

/**
 * Lets go of a conversation whose customer wrote again while somebody who is
 * gone still holds it: one closed when they left, or held since before
 * ws_gone_mail_release(). Nobody holds it after, and its channel gets a line
 * that says why; the mail itself is unread for the whole channel. Left in
 * their name, only an account nobody signs in to would hear of it.
 *
 * @param array $conversation ws_mail_conversations row
 * @param array $box          its ws_mail_boxes row
 * @param array $channel      its channel
 * @param int   $now
 * @return array the row, its assignee_id 0 when it was let go
 */
function ws_gone_mail_take_back($conversation, $box, $channel, $now)
{
    $holder = (int) ($conversation['assignee_id'] ?? 0);

    if (($holder <= 0) || ws_user_in_team_now($holder)) {
        return $conversation;
    }

    $conversation['assignee_id'] = 0;

    // One update names the holder: of two mails read at once one writes the
    // line, and somebody who took it meanwhile keeps it.
    db("UPDATE ws_mail_conversations SET assignee_id = 0, updated_at = '" . (int) $now . "'
        WHERE id = '" . (int) $conversation['id'] . "' AND assignee_id = '" . $holder . "'");

    if (mysqli_affected_rows(db::$con) !== 1) {
        return $conversation;
    }

    if ((int) $conversation['message_id'] > 0) {
        ws_message_touch((int) $conversation['message_id']);
    }

    // A plain box shows no holder, so there is nothing to say of one.
    if (ws_channel_gone_has_lines($channel) && ws_mail_box_is_support($box)) {
        $about = array_filter(array_map('trim', array((string) $conversation['subject'], (string) ($conversation['customer_name'] ?? ''),
            ((string) ($conversation['customer_phone'] ?? '') !== '') ? '+' . $conversation['customer_phone'] : '')), 'strlen');

        ws_message_system((int) $channel['id'], ws_gone_mail_line(ws_channel_gone_person_name($holder), (string) reset($about)));
    }

    return $conversation;
}

/**
 * The line of a conversation that went back to nobody. The subject is the
 * sender's own text: no tag in it stays live. Pure.
 *
 * @param string $name  who held it, '' for a deleted account
 * @param string $about the conversation's subject, or its customer
 * @return string
 */
function ws_gone_mail_line($name, $about)
{
    $name = ws_channel_gone_name($name);
    $about = mb_substr(trim((string) preg_replace('/\s+/u', ' ', ws_channel_gone_name($about))), 0, 200);
    $about = ($about !== '') ? $about : lang('(no subject)');

    return ($name !== '')
        ? lang(array('string' => '{var:1} is no longer on the team, so nobody holds this conversation now: {var:2}', 'vars' => array($name, $about)))
        : lang(array('string' => 'Whoever held this conversation is no longer on the team, so nobody holds it now: {var:1}', 'vars' => array($about)));
}

/**
 * Can an open approval request no longer be approved once one of those asked
 * is gone? Everybody has to approve, or nobody else is left to answer. Pure.
 *
 * @param string $rule      any | all
 * @param array  $decisions ws_approval_decisions(): 'user:7' => pending | …
 * @param int    $user_id   the person who is gone
 * @param int[]  $team      ws_team_ids(): somebody asked who left before
 *                          answers no more than this one
 * @return bool
 */
function ws_gone_approval_stuck($rule, $decisions, $user_id, $team)
{
    $key = 'user:' . (int) $user_id;

    if (($decisions[$key] ?? '') !== 'pending') {
        return false;
    }

    if ((string) $rule === 'all') {
        return true;
    }

    unset($decisions[$key]);

    foreach ($decisions as $who => $decision) {
        $asked = (strpos((string) $who, 'user:') === 0) ? (int) substr((string) $who, 5) : 0;

        if (($decision === 'pending') && (($asked === 0) || in_array($asked, $team, true))) {
            return false;
        }
    }

    return true;
}

/**
 * The line in a request's channel: who will not answer it any more, named in
 * words, and what can be done. Pure.
 *
 * @param string $name
 * @param string $title the request's title
 * @return string
 */
function ws_gone_approval_line($name, $title)
{
    return lang(array('string' => '{var:1} is no longer on the team and will not answer this approval request: {var:2}. Take it back and ask somebody else.', 'vars' => array(ws_channel_gone_name($name), (string) $title)));
}

/**
 * Says of every open approval request that waits for a gone person and that
 * nobody else can approve, in its channel and to whoever asked: without it
 * the request, and a flow waiting on it, stood open without a word. The
 * request itself is left as it is; its asker or staff take it back.
 *
 * @param int    $user_id
 * @param string $name  the person's name as it reads
 * @param bool   $quiet the inbox line only, no push
 * @return int how many requests were said
 */
function ws_gone_approvals_tell($user_id, $name, $quiet = false)
{
    if (((int) $user_id <= 0) || !function_exists('ws_approvals_ready') || !ws_approvals_ready()) {
        return 0;
    }

    $told = 0;
    $team = ws_team_ids();

    foreach ((array) db_items("SELECT a.* " . ws_approvals_waiting_from_sql($user_id, time()) . " ORDER BY a.id") as $approval) {
        if (!ws_gone_approval_stuck($approval['rule'], ws_approval_decisions($approval['id']), $user_id, $team)) {
            continue;
        }

        $channel = ws_channel($approval['channel_id']);

        if (!$channel || ((int) $channel['archived_at'] > 0)) {
            continue;
        }

        ws_message_system($channel['id'], ws_gone_approval_line($name, $approval['title']));

        if ((int) $approval['created_by'] !== (int) $user_id) {
            ws_notify_reader((int) $approval['created_by'], 'approval_answered', array('channel_id' => (int) $channel['id'], 'message_id' => (int) $approval['message_id'], 'actor_id' => (int) $user_id, 'separate' => true, 'quiet' => $quiet));
        }

        $told++;
    }

    return $told;
}

/**
 * The inbox line of ws_gone_approvals_tell() (approval_answered with the
 * gone person as its actor).
 *
 * @param array  $viewer
 * @param array  $row  ws_inbox row
 * @param string $base the panel's address
 * @return array title, body, url, icon
 */
function ws_gone_approval_describe($viewer, $row, $base)
{
    $approval = ws_approval_of_message((int) $row['message_id']);

    return array(
        'title' => lang('Somebody you asked to approve is no longer on the team'),
        'body'  => $approval ? (string) ws_titles_as_read($viewer, array($approval))[0]['title'] : '',
        'url'   => $base . 'workspace.php?channel=' . (int) $row['channel_id'] . '&message=' . (int) $row['message_id'],
        'icon'  => 'bi-patch-exclamation',
    );
}
