<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the leave a person gives the assistant of their talk for one
 * job. A job is the request a line of the person asks and the requests the
 * buttons of its own answers start ("Go on"); a line the person types is a
 * new job. When a job's answer proposes more than one change, or says more
 * steps follow, a card asks above its first proposal: "For this job"
 * applies each change of the job that may be applied at once as it comes,
 * "This time" the one change under the card, "No" none. A change that
 * cannot be undone, or that sends something out of the site, is still
 * asked one by one. Taken back, the leave stops from the next change on.
 *
 * The leave and the job's requests are kept in the first request's work
 * file (data/assistant_talk/request-<id>.json, assistant_talk_cards.php);
 * no table or column. Only the card's buttons write them
 * (ws_talk_leave_decide(), ws_talk_job_continue()). A change applied under
 * the leave goes through ws_change_apply() with every check of a person's
 * approval, in the asker's name, marked applied_by_kind 'assist' with no
 * job, so ws_agent_change_undo() undoes it for 7 days.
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
 * How many requests one job links after its first; past it "Go on" is no
 * longer offered and the person asks again.
 */
if (!defined('WS_TALK_JOB_MOST')) {
    define('WS_TALK_JOB_MOST', 20);
}

/**
 * Every kind of record change, classed for a leave: "may" is applied at
 * once under a leave when its tier allows it; "asks" is asked one by one
 * whatever the leave, as it sends something out of the site (a reply to a
 * visitor's comment, a page published, an order whose fields reach the
 * customer) or cannot be undone. A kind not listed asks, and the test of
 * this list fails, so a new kind is classed before a leave reaches it.
 * Pure.
 *
 * @return array kind => may | asks
 */
function ws_talk_leave_kinds()
{
    return array(
        'product'        => 'may',
        'stock'          => 'may',
        'order'          => 'asks',
        'contact'        => 'may',
        'erp_account'    => 'asks',
        'erp_quote'      => 'asks',
        'product_group'  => 'may',
        'variant_set'    => 'may',
        'channel'        => 'may',
        'user'           => 'asks',
        'page'           => 'may',
        'file'           => 'may',
        'offer'          => 'may',
        'form'           => 'may',
        'calendar_event' => 'may',
        'task'           => 'may',
        'task_note'      => 'may',
        'task_file'      => 'may',
        // A person's own note and a hand-over are pressed every time; a copy
        // posts its card in the channel (ai_task_kinds.php).
        'task_note_edit' => 'asks',
        'task_restore'   => 'may',
        'task_copy'      => 'asks',
        'task_item'      => 'may',
        'task_repeat'    => 'may',
        'task_handover'  => 'asks',
        'task_time'      => 'may',
        'task_timer'     => 'may',
        // A board's columns and task fields go back as they came; a choice
        // list is a tier 3 field and a delete is asked. An import makes a
        // channel with its tasks (ai_board_kinds.php).
        'board_column'   => 'may',
        'board_statuses' => 'may',
        'board_field'    => 'may',
        'board_import'   => 'asks',
        'note'           => 'may',
        // A flow run and a mail sent are tier 3 fields, asked one by one
        // (ai_ws_kinds.php); a row, a switch, a plan item, a memory entry and
        // a drafted answer may go at once.
        'table_row'      => 'may',
        'flow_state'     => 'may',
        'plan_item'      => 'may',
        'memory'         => 'may',
        'mail_reply'     => 'may',
        // An e-mail conversation's status and holder go back as they were
        // (ai_mail_kinds.php).
        'mail_state'     => 'may',
        // A note kept in a group, shared to change, copied, a group: back as
        // it was; a move into a channel is a tier 3 field and a delete is
        // asked. A note or a Word file posted in a channel tells its members
        // (ai_note_kinds.php).
        'note_keep'      => 'may',
        'note_copy'      => 'may',
        'note_group'     => 'may',
        'channel_note'   => 'asks',
        'note_word'      => 'asks',
        // The person's own status and quiet hours, set again as easily
        // (ai_plan_kinds.php).
        'own_status'      => 'may',
        'own_quiet_hours' => 'may',
        'page_text'      => 'may',
        'comment'        => 'asks',
        'form_new'       => 'may',
        'record_new'     => 'may',
        'product_new'    => 'may',
        'page_new'       => 'may',
        'page_publish'   => 'asks',
        'setting'        => 'asks',
        // A return's move mails the customer or sends money back; a gift
        // card is money (ai_store_kinds.php).
        'return'         => 'asks',
        'gift_card'      => 'asks',
        // A commission's move is announced and paid records a payment; a
        // cart quote is announced and neither its making nor its cancel has
        // an undo (ai_store_kinds.php).
        'commission'     => 'asks',
        'cart_quote'     => 'asks',
        // An attribute's name and label go back as they came; its options
        // reach every product in them, so they and a delete are tier 3.
        'product_attribute' => 'may',
        // A tax rate and an exchange rate change what every customer pays; the
        // other settings of the store go back as they came, their amounts and
        // lists tier 3 fields (ai_store_setting_kinds.php).
        'tax_zone'             => 'asks',
        'currency'             => 'asks',
        'exchange_rates'       => 'asks',
        'shipping_method'      => 'may',
        'shipping_zone'        => 'may',
        'country'              => 'may',
        'state'                => 'may',
        'arrival_date'         => 'may',
        'ship_date_adjustment' => 'may',
        'verified_address'     => 'may',
        'referral_source'      => 'may',
        // A menu item and a folder go back as they came; a short link's name
        // and destination are tier 3 fields, its delete is asked
        // (ai_content_kinds.php).
        'menu_item'      => 'may',
        'short_link'     => 'may',
        'folder'         => 'may',
        // A calendar goes back as it came (its delete is asked); a booking
        // mails the customer (ai_agenda_kinds.php).
        'calendar'       => 'may',
        'booking'        => 'asks',
        // A campaign made ready is sent (ai_campaign_kinds.php); a contact
        // group and an event location go back as they came (a delete is asked).
        'campaign'       => 'asks',
        'contact_group'  => 'may',
        'event_location' => 'may',
        // A glossary term goes back as it came (a delete is asked). An
        // update sends the texts to an engine; members who move are
        // announced and start flows (ai_content_more_kinds.php).
        'glossary_term'         => 'may',
        'translation_update'    => 'asks',
        'group_members' => 'asks',
        // A file posted in a channel or a message's file edited reaches the
        // channel's members at once (ai_file_kinds.php).
        'channel_file'   => 'asks',
        'message_file'   => 'asks',
        // An earlier version of a page, a bundle and a page's times change
        // the site at once: a person presses every time
        // (ai_design_kinds.php). An ad, an auto dialog and a region go back
        // as they came; a region's name and a delete are asked.
        'page_restore'   => 'asks',
        'bundle_publish' => 'asks',
        'page_times'     => 'asks',
        'ad'             => 'may',
        'ad_region'      => 'may',
        'auto_dialog'    => 'may',
        'common_region'  => 'may',
    );
}

/**
 * Whether a proposed change may be applied at once under a leave: its kind
 * is classed "may" and ws_change_tier() keeps it below tier 3 (a deletion,
 * an invoice, a money field, an order's status, a field it does not know).
 * Pure but for the catalogue.
 *
 * @param string     $type   a kind of ws_change_types()
 * @param string     $action
 * @param string[]   $fields the fields it writes
 * @param array|null $types  the catalogue
 * @return bool
 */
function ws_talk_leave_may($type, $action, $fields = array(), $types = null)
{
    $kinds = ws_talk_leave_kinds();

    if (($kinds[(string) $type] ?? 'asks') !== 'may') {
        return false;
    }

    // Many e-mail conversations on one card go back as one does; any other
    // bulk change is asked.
    if (((string) $type === 'mail_state') && ((string) $action === 'bulk')) {
        return true;
    }

    return ws_change_tier((string) $type, (string) $action, (array) $fields, $types) < WS_TIER_IRREVERSIBLE;
}

/**
 * ws_talk_leave_may() for a ws_ai_changes row.
 *
 * @param array      $row
 * @param array|null $types
 * @return bool
 */
function ws_talk_leave_row_may($row, $types = null)
{
    $fields = json_decode((string) ($row['fields'] ?? ''), true);
    $names = array();

    foreach (is_array($fields) ? $fields : array() as $field) {
        $names[] = (string) ($field['name'] ?? '');
    }

    return ws_talk_leave_may((string) ($row['record_type'] ?? ''), (string) ($row['action'] ?? 'update'), $names, $types);
}

/**
 * The leave as a request's work file keeps it, cleaned: the choice (job or
 * no), who gave it and when, and when it was taken back. Pure.
 *
 * @param mixed $leave
 * @return array|null choice, by, at, back_at
 */
function ws_talk_leave_clean($leave)
{
    if (!is_array($leave) || !in_array((string) ($leave['choice'] ?? ''), array('job', 'no'), true) || ((int) ($leave['by'] ?? 0) <= 0)) {
        return null;
    }

    return array(
        'choice'  => (string) $leave['choice'],
        'by'      => (int) $leave['by'],
        'at'      => (int) ($leave['at'] ?? 0),
        'back_at' => max(0, (int) ($leave['back_at'] ?? 0)),
    );
}

/**
 * Whether a leave stands for a request of the job asked by this person: the
 * first request's person gave "For this job", it was not taken back, and
 * the request is that same person's. Pure.
 *
 * @param array|null $leave    ws_talk_leave_clean()
 * @param int        $owner_id the job's first request's asker
 * @param int        $asker_id the request's asker
 * @return bool
 */
function ws_talk_leave_stands($leave, $owner_id, $asker_id)
{
    return is_array($leave) && ($leave['choice'] === 'job') && ((int) $leave['back_at'] === 0)
        && ((int) $owner_id > 0) && ((int) $leave['by'] === (int) $owner_id) && ((int) $asker_id === (int) $owner_id);
}

/**
 * What the leave card of a job shows: ask (its question and three buttons),
 * given (the quiet line with Take it back), back (the quiet line that says
 * it was taken back) or none. The card asks while a change of the job is
 * waiting or the job says more steps follow; "No" leaves nothing. Pure.
 *
 * @param array|null $leave   ws_talk_leave_clean()
 * @param int        $cards   how many changes the job's first answer proposes
 * @param bool       $more    an answer of the job says more steps follow and was not taken up yet
 * @param int        $waiting how many changes of the job wait for a decision
 * @return string ask | given | back | none
 */
function ws_talk_leave_state($leave, $cards, $more, $waiting)
{
    if (is_array($leave)) {
        if ($leave['choice'] === 'no') {
            return 'none';
        }

        return ((int) $leave['back_at'] > 0) ? 'back' : 'given';
    }

    if (((int) $cards < 2) && !$more) {
        return 'none';
    }

    return (((int) $waiting > 0) || $more) ? 'ask' : 'none';
}

/**
 * A request of the person's talk, as the leave reads it: one of this talk,
 * asked by this person. Null for any other.
 *
 * @param array $viewer
 * @param array $talk
 * @param int   $request_id
 * @return array|null id, channel_id, requested_by, status, reply_message_id
 */
function ws_talk_leave_request($viewer, $talk, $request_id)
{
    if ((int) $request_id <= 0) {
        return null;
    }

    $row = db_item("SELECT id, channel_id, requested_by, status, reply_message_id FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'");

    if (!is_array($row) || ((int) $row['channel_id'] !== (int) $talk['id']) || ((int) $row['requested_by'] !== (int) $viewer['id'])) {
        return null;
    }

    return $row;
}

/**
 * The first request of a request's job: the one its work file says it
 * continues, or itself. A file that names a request of another talk or
 * person, or a first request whose job does not list this one, is not
 * followed.
 *
 * @param array $row ws_ai_requests (id, channel_id, requested_by)
 * @return int
 */
function ws_talk_job_first_of($row)
{
    $first = (int) (ws_talk_work_file((int) $row['id'])['continues'] ?? 0);

    if (($first <= 0) || ($first === (int) $row['id']) || !ws_talk_job_holds($first, ws_talk_work_file($first), (int) $row['id'])) {
        return (int) $row['id'];
    }

    $head = db_item("SELECT channel_id, requested_by FROM ws_ai_requests WHERE id = '" . $first . "'");

    return (is_array($head) && ((int) $head['channel_id'] === (int) $row['channel_id']) && ((int) $head['requested_by'] === (int) $row['requested_by']))
        ? $first : (int) $row['id'];
}

/**
 * The requests of a job, its first one first. Pure.
 *
 * @param int   $first_id
 * @param array $file the first request's work file
 * @return int[]
 */
function ws_talk_job_ids($first_id, $file)
{
    $ids = array((int) $first_id);

    foreach (array_slice((array) ($file['job'] ?? array()), 0, WS_TALK_JOB_MOST) as $id) {
        if (((int) $id > 0) && !in_array((int) $id, $ids, true)) {
            $ids[] = (int) $id;
        }
    }

    return $ids;
}

/**
 * Whether a job lists a request among its own (ws_talk_job_ids()). Pure.
 *
 * @param int   $first_id
 * @param array $file the first request's work file
 * @param int   $id
 * @return bool
 */
function ws_talk_job_holds($first_id, $file, $id)
{
    return ((int) $id > 0) && in_array((int) $id, ws_talk_job_ids($first_id, $file), true);
}

/**
 * The changes of a job's requests that wait for a decision, oldest first,
 * in the talk only.
 *
 * @param int   $channel_id
 * @param int[] $ids
 * @return array[] ws_ai_changes
 */
function ws_talk_job_waiting($channel_id, $ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $ids)));

    if (!$ids) {
        return array();
    }

    return (array) db_items("SELECT * FROM ws_ai_changes WHERE channel_id = '" . (int) $channel_id . "'
        AND request_id IN (" . implode(',', $ids) . ") AND status = 'pending' ORDER BY id");
}

/**
 * Applies at once, in the person's name, the waiting changes of a job that
 * may be applied under a leave (ws_talk_leave_row_may()); with $one, only
 * the first of them. Each goes through ws_change_apply() with every check
 * of a person's approval: a change the person could not make themselves is
 * refused there and stays a proposal. With $first_id, the job's leave is
 * read again before each change: taken back meanwhile, the one being
 * applied finishes and the next waits.
 *
 * @param array   $viewer   the person
 * @param array[] $rows     ws_talk_job_waiting()
 * @param bool    $one
 * @param int     $first_id the job's first request, whose leave must still stand
 * @return int how many were applied
 */
function ws_talk_leave_apply($viewer, $rows, $one = false, $first_id = 0)
{
    if (!is_array($viewer) || !function_exists('ws_agent_undo_ready') || !ws_agent_undo_ready()) {
        return 0;
    }

    $types = ws_change_types();
    $applied = 0;

    foreach ((array) $rows as $row) {
        if (!ws_talk_leave_row_may($row, $types)) {
            continue;
        }

        if (((int) $first_id > 0) && !ws_talk_leave_stands(ws_talk_leave_clean(ws_talk_work_file((int) $first_id)['leave'] ?? null), (int) $viewer['id'], (int) $viewer['id'])) {
            break;
        }

        $done = ws_change_apply($viewer, (int) $row['id'], 'assist');

        if ($done['ok']) {
            $applied++;
        }

        if ($one) {
            break;
        }
    }

    return $applied;
}

/**
 * After an answer of a talk's request is stored (ws_ai_deliver(), Claude's
 * answer route): whether it says more steps follow is kept in its work
 * file, and where the job's leave stands its changes are applied at once
 * as they come.
 *
 * @param array $row  the request (id, channel_id, requested_by)
 * @param bool  $more the answer says more steps follow
 * @return int how many were applied
 */
function ws_talk_job_answered($row, $more)
{
    $channel_id = (int) ($row['channel_id'] ?? 0);
    $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;

    if (!is_array($channel) || !function_exists('ws_channel_is_assistant_talk') || !ws_channel_is_assistant_talk($channel)) {
        return 0;
    }

    ws_talk_work_file_change((int) $row['id'], function ($file) use ($more) {
        $file['more'] = (bool) $more;

        return $file;
    });

    return ws_talk_job_leave_run($row);
}

/**
 * The changes of a later request of a job applied at once where the job's
 * leave stands for its asker: after its answer is stored, or once "Go on"
 * tied it, should its answer have come first.
 *
 * @param array $row the request (id, channel_id, requested_by)
 * @return int how many were applied
 */
function ws_talk_job_leave_run($row)
{
    $first = ws_talk_job_first_of($row);

    if ($first === (int) $row['id']) {
        return 0;
    }

    $head = db_item("SELECT requested_by FROM ws_ai_requests WHERE id = '" . $first . "'");
    $leave = ws_talk_leave_clean(ws_talk_work_file($first)['leave'] ?? null);

    if (!is_array($head) || !ws_talk_leave_stands($leave, (int) $head['requested_by'], (int) $row['requested_by'])) {
        return 0;
    }

    return ws_talk_leave_apply(ws_ai_viewer((int) $row['requested_by']), ws_talk_job_waiting((int) $row['channel_id'], array((int) $row['id'])), false, $first);
}

/**
 * A button of the leave card: "For this job" (job), "This time" (once),
 * "No" (no) or "Take it back" (back), for a job the person asked in their
 * own talk. Only this writes a leave.
 *
 * @param array  $viewer
 * @param array  $talk
 * @param int    $request_id the job's first request
 * @param string $choice     job | once | no | back
 * @return array ok, error, applied, messages (the answers whose lines changed)
 */
function ws_talk_leave_decide($viewer, $talk, $request_id, $choice)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'applied' => 0, 'messages' => array());
    };

    $row = ws_talk_leave_request($viewer, $talk, $request_id);

    if (!$row || !in_array($choice, array('job', 'once', 'no', 'back'), true) || (ws_talk_job_first_of($row) !== (int) $row['id'])) {
        return $fail(lang('That job could not be found.'));
    }

    $file = ws_talk_work_file((int) $row['id']);
    $leave = ws_talk_leave_clean($file['leave'] ?? null);
    $now = time();

    if ($choice === 'back') {
        if (!ws_talk_leave_stands($leave, (int) $row['requested_by'], (int) $viewer['id'])) {
            return $fail(lang('No leave stands for this job.'));
        }

        ws_talk_work_file_change((int) $row['id'], function ($file) use ($now) {
            $file['leave']['back_at'] = $now;

            return $file;
        });
    } elseif ($leave !== null) {
        return $fail(lang('A choice was made for this job already.'));
    } elseif ($choice !== 'once') {
        $given = array('choice' => $choice, 'by' => (int) $viewer['id'], 'at' => $now, 'back_at' => 0);
        $taken = false;

        // Read again under the lock: two holders of the talk pressing
        // "For this job" and "No" at once keep the first.
        ws_talk_work_file_change((int) $row['id'], function ($file) use ($given, &$taken) {
            if (ws_talk_leave_clean($file['leave'] ?? null) !== null) {
                return null;
            }

            $file['leave'] = $given;
            $taken = true;

            return $file;
        });

        if (!$taken) {
            return $fail(lang('A choice was made for this job already.'));
        }
    }

    $ids = ws_talk_job_ids((int) $row['id'], ws_talk_work_file((int) $row['id']));
    $applied = in_array($choice, array('job', 'once'), true)
        ? ws_talk_leave_apply($viewer, ws_talk_job_waiting((int) $talk['id'], $ids), $choice === 'once', ($choice === 'job') ? (int) $row['id'] : 0)
        : 0;

    $messages = array_map('intval', (array) db_values("SELECT reply_message_id FROM ws_ai_requests
        WHERE id IN (" . implode(',', $ids) . ") AND reply_message_id > 0 ORDER BY id"));

    return array('ok' => true, 'error' => '', 'applied' => $applied, 'messages' => $messages);
}

/**
 * Whether "Go on" may take up an answered request: the person's own, of
 * their talk, answered, its answer saying more steps follow, not taken up
 * yet, and its job not at its most. Pure.
 *
 * @param array $row  ws_ai_requests
 * @param array $file its work file
 * @param int   $job  how many requests its job holds after its first
 * @return bool
 */
function ws_talk_job_can_go_on($row, $file, $job)
{
    return is_array($row) && ((string) ($row['status'] ?? '') === 'answered') && !empty($file['more'])
        && ((int) ($file['continued_by'] ?? 0) === 0) && ((int) $job < WS_TALK_JOB_MOST);
}

/**
 * "Go on" under an answer: before the line is sent, whether the request it
 * takes up may be taken up. Answers the job's first request, 0 when not.
 *
 * @param array $viewer
 * @param array $talk
 * @param int   $request_id the answered request
 * @return int
 */
function ws_talk_job_go_on_check($viewer, $talk, $request_id)
{
    $row = ws_talk_leave_request($viewer, $talk, $request_id);

    if (!$row) {
        return 0;
    }

    $first = ws_talk_job_first_of($row);
    $job = count(ws_talk_job_ids($first, ws_talk_work_file($first))) - 1;

    return ws_talk_job_can_go_on($row, ws_talk_work_file((int) $row['id']), $job) ? $first : 0;
}

/**
 * "Go on" sent: the request the new line asked is tied to the job of the
 * one it takes up, which cannot be taken up twice. Each step is decided
 * under its file's lock: the taken-up request is claimed only while no
 * other "Go on" took it, the job lists it only below its most, and the new
 * request names its job last, so a leave never reaches a request its job
 * does not list. An answer stored before the tie has its changes applied
 * under the leave here.
 *
 * @param array $talk
 * @param int   $request_id the answered request taken up
 * @param int   $first_id   its job's first request
 * @param int   $message_id the "Go on" line
 * @return int the new request, 0 when none was asked
 */
function ws_talk_job_continue($talk, $request_id, $first_id, $message_id)
{
    $new = (int) db_value("SELECT id FROM ws_ai_requests WHERE channel_id = '" . (int) $talk['id'] . "' AND message_id = '" . (int) $message_id . "' ORDER BY id LIMIT 1");

    if ($new <= 0) {
        return 0;
    }

    $claimed = false;

    ws_talk_work_file_change((int) $request_id, function ($file) use ($new, &$claimed) {
        if ((int) ($file['continued_by'] ?? 0) !== 0) {
            return null;
        }

        $file['continued_by'] = $new;
        $claimed = true;

        return $file;
    });

    if (!$claimed) {
        return $new;
    }

    $listed = false;

    ws_talk_work_file_change((int) $first_id, function ($file) use ($first_id, $new, &$listed) {
        $job = ws_talk_job_add((int) $first_id, $file, $new);

        if ($job === null) {
            return null;
        }

        $file['job'] = $job;
        $listed = true;

        return $file;
    });

    if (!$listed) {
        return $new;
    }

    ws_talk_work_file_change($new, function ($file) use ($first_id) {
        $file['continues'] = (int) $first_id;

        return $file;
    });

    $row = db_item("SELECT id, channel_id, requested_by, status FROM ws_ai_requests WHERE id = '" . $new . "'");

    if (is_array($row) && ((string) $row['status'] === 'answered')) {
        ws_talk_job_leave_run($row);
    }

    return $new;
}

/**
 * A job's list with one more request, or null when its job is at its most
 * (WS_TALK_JOB_MOST) or it is the first request. Pure.
 *
 * @param int   $first_id
 * @param array $file the first request's work file
 * @param int   $new
 * @return int[]|null
 */
function ws_talk_job_add($first_id, $file, $new)
{
    $ids = ws_talk_job_ids($first_id, $file);

    if (((int) $new <= 0) || ((int) $new === (int) $first_id)) {
        return null;
    }

    if (in_array((int) $new, $ids, true)) {
        return array_slice($ids, 1);
    }

    return (count($ids) - 1 < WS_TALK_JOB_MOST) ? array_merge(array_slice($ids, 1), array((int) $new)) : null;
}

/**
 * The leave card and "Go on" of the answers of a talk, by answer line:
 * leave (state, request, waiting) on the first answer of a job whose card
 * stands, go_on (the request) under an answer that says more steps follow,
 * asks (change ids that stay asked though a leave stands).
 *
 * @param array   $viewer
 * @param array[] $requests answer line id => ws_ai_requests (id, channel_id, requested_by, status)
 * @param array   $cards    answer line id => how many changes it proposes
 * @return array answer line id => leave, go_on, asks
 */
function ws_talk_leave_lines($viewer, $requests, $cards)
{
    $out = array();
    $types = null;

    foreach ((array) $requests as $line_id => $row) {
        if ((int) $row['requested_by'] !== (int) $viewer['id']) {
            continue;
        }

        $file = ws_talk_work_file((int) $row['id']);
        $first = ws_talk_job_first_of($row);
        $head = ($first === (int) $row['id']) ? $file : ws_talk_work_file($first);
        $ids = ws_talk_job_ids($first, $head);
        $leave = ws_talk_leave_clean($head['leave'] ?? null);
        $entry = array('leave' => null, 'go_on' => 0, 'asks' => array());

        if (ws_talk_job_can_go_on($row, $file, count($ids) - 1)) {
            $entry['go_on'] = (int) $row['id'];
        }

        $waiting = ws_talk_job_waiting((int) $row['channel_id'], $ids);
        $types = ($types === null) ? ws_change_types() : $types;

        if (ws_talk_leave_stands($leave, (int) $row['requested_by'], (int) $viewer['id'])) {
            foreach ($waiting as $change) {
                // A kind a person presses every time says so itself: it can
                // be taken back, which the line under these would deny.
                if (((int) $change['request_id'] === (int) $row['id']) && !ws_talk_leave_row_may($change, $types)
                    && !ws_change_person_only((string) ($change['record_type'] ?? ''), $types)) {
                    $entry['asks'][] = (int) $change['id'];
                }
            }
        }

        if ($first === (int) $row['id']) {
            $more = false;

            foreach ($ids as $id) {
                $one = ($id === (int) $row['id']) ? $file : ws_talk_work_file($id);
                $more = $more || (!empty($one['more']) && ((int) ($one['continued_by'] ?? 0) === 0));
            }

            $may = 0;

            foreach ($waiting as $change) {
                $may += ws_talk_leave_row_may($change, $types) ? 1 : 0;
            }

            $state = ws_talk_leave_state($leave, (int) ($cards[$line_id] ?? 0), $more, count($waiting));

            if ($state !== 'none') {
                $entry['leave'] = array('state' => $state, 'request' => (int) $row['id'], 'once' => $may > 0);
            }
        }

        $out[$line_id] = $entry;
    }

    return $out;
}
