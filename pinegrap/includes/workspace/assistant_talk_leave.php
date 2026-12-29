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
 * How long, in seconds, an answer stays taken by a "Go on" whose line was
 * never sent (its request broke off).
 */
if (!defined('WS_TALK_JOB_CLAIM')) {
    define('WS_TALK_JOB_CLAIM', 60);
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
        'erp_invoice'    => 'asks',
        'erp_make'       => 'asks',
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
        // A mark reads as the person's own decision, an approval tells the
        // people asked (talk_work.php).
        'message_mark'   => 'asks',
        'message_task'   => 'may',
        'approval'       => 'asks',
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
        // An administrator's own press (site_keeper_rhythm.php).
        'keeper_rhythm'  => 'asks',
        'plan_item'      => 'may',
        // Many read it later, a flow's job too: seen before it is written.
        'memory'         => 'asks',
        // Written with the answer or asked by its own rule
        // (assistant_memory_write.php), whatever the leave.
        'memory_record'  => 'asks',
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
        'channel_message' => 'asks',
        // The person's own status, quiet hours and plan, set again as easily
        // (ai_plan_kinds.php).
        'own_status'      => 'may',
        'own_quiet_hours' => 'may',
        'own_plan'        => 'may',
        'page_text'      => 'may',
        'comment'        => 'asks',
        'form_new'       => 'may',
        'record_new'     => 'may',
        'product_new'    => 'may',
        'page_new'       => 'may',
        'page_publish'   => 'asks',
        'setting'        => 'asks',
        // Closes the site to its visitors (change_maintenance.php).
        'maintenance_page' => 'asks',
        // A return's move mails the customer or sends money back; a gift
        // card is money (ai_store_kinds.php).
        'return'         => 'asks',
        'gift_card'      => 'asks',
        // A commission's move is announced and paid records a payment; a
        // cart quote is announced and neither its making nor its cancel has
        // an undo (ai_store_kinds.php).
        'commission'     => 'asks',
        'cart_quote'     => 'asks',
        // A subscription's move is about the customer's money; a cancel has
        // no way back (change_subscription.php).
        'subscription'   => 'asks',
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
        // Mails everybody who reserved (change_calendar_day.php).
        'calendar_day'   => 'asks',
        // Which times the site offers (ai_booking_room_kinds.php).
        'booking_room'   => 'asks',
        'booking_needs'  => 'asks',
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
 * A change asked every time (ws_change_asks_always()) is asked. Pure but for the catalogue.
 *
 * @param string     $type   a kind of ws_change_types()
 * @param string     $action
 * @param string[]   $fields the fields it writes
 * @param array|null $types  the catalogue
 * @param array|null $values field => value where they are known
 * @return bool
 */
function ws_talk_leave_may($type, $action, $fields = array(), $types = null, $values = null)
{
    $kinds = ws_talk_leave_kinds();

    if (($kinds[(string) $type] ?? 'asks') !== 'may') {
        return false;
    }

    if (ws_change_asks_always($type, $action, $fields, $types, $values)) {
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
    // A chain always asks the person, step by step.
    if ((int) ($row['chain_id'] ?? 0) > 0) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');

    if (ws_content_rules_marked($row)) {
        return false;
    }

    // Many tasks or plan items: undone together, so held to what one is.
    if (ws_bulk_work_row_is($row)) {
        return ws_bulk_work_leave_may($row, $types);
    }

    if (ws_change_deletes_upload($row) || ws_change_takes_canvas($row) || ws_change_replaces($row, $types) || (ws_flow_unread_turned_on($row) !== '')) {
        return false;
    }

    $fields = json_decode((string) ($row['fields'] ?? ''), true);
    $names = array();

    foreach (is_array($fields) ? $fields : array() as $field) {
        $names[] = (string) ($field['name'] ?? '');
    }

    return ws_talk_leave_may((string) ($row['record_type'] ?? ''), (string) ($row['action'] ?? 'update'), $names, $types, ws_change_row_values($row));
}

/**
 * Whether a change that writes a field asked every time goes under the leave
 * all the same: that field is allowed for good (standing_leave.php) and what
 * stands beside it goes under the leave by itself.
 *
 * @param array      $row
 * @param array|null $types
 * @return bool
 */
function ws_talk_leave_standing($row, $types = null)
{
    $type = (string) ($row['record_type'] ?? '');
    $rest = array_diff((array) ws_change_row_names($row), ws_change_standing_kinds()[$type] ?? array());

    return ws_talk_leave_may($type, (string) ($row['action'] ?? 'update'), $rest, $types) && (ws_change_standing_leave($row, $types) !== null);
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
 * A line taken into a run ends the leave "For this job" of its job: it was
 * given for the work as it was asked then. So does one no step read, before
 * a change of its answer is applied (ws_talk_leave_apply()). The card asks
 * again under the newest answer. A leave taken back and a "No" stay as they
 * are.
 *
 * @param array $row ws_ai_requests
 * @return bool no such leave stands now
 */
function ws_talk_leave_ended_by_line($row)
{
    $first = ws_talk_job_first_of($row);
    $given = function ($file) {
        $leave = ws_talk_leave_clean($file['leave'] ?? null);

        return is_array($leave) && ($leave['choice'] === 'job') && ((int) $leave['back_at'] === 0);
    };

    if (!$given(ws_talk_work_file($first))) {
        return true;
    }

    return ws_talk_work_file_change($first, function ($file) use ($given) {
        if ($given($file)) {
            unset($file['leave']);
        }

        return $file;
    });
}

/**
 * What the leave card of a job shows: ask (its question and three buttons),
 * given (the quiet line with Take it back), back (the quiet line that says
 * it was taken back) or none. The card asks while something is left to
 * decide: a change of the job waits, or the job says more steps follow and
 * has proposed nothing yet. Once every change is decided it closes, and
 * "Go on" is what stays. "No" leaves nothing. Pure.
 *
 * @param array|null $leave    ws_talk_leave_clean()
 * @param int        $cards    how many changes the answer the card stands on proposes
 * @param bool       $more     an answer of the job says more steps follow and was not taken up yet
 * @param int        $waiting  how many changes of the job wait for a decision
 * @param int|null   $proposed how many changes the whole job proposed; null: $cards
 * @return string ask | given | back | none
 */
function ws_talk_leave_state($leave, $cards, $more, $waiting, $proposed = null)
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

    $proposed = ($proposed === null) ? (int) $cards : (int) $proposed;

    return (((int) $waiting > 0) || ($more && ($proposed === 0))) ? 'ask' : 'none';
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
 * applied finishes and the next waits. A line written since the leave was
 * given that no step read ends it the same way. A change refused here keeps the
 * refusal's sentence in its request's work file (refused), which its card
 * says (ws_talk_cards_refused()).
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

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
    $types = ws_change_types();
    $applied = 0;

    foreach ((array) $rows as $row) {
        if (!ws_talk_leave_row_may($row, $types) && !ws_talk_leave_standing($row, $types)) {
            continue;
        }

        if ((int) $first_id > 0) {
            $leave = ws_talk_leave_clean(ws_talk_work_file((int) $first_id)['leave'] ?? null);

            if (!ws_talk_leave_stands($leave, (int) $viewer['id'], (int) $viewer['id'])) {
                break;
            }

            // A line no step read may take the change back: its card asks.
            if (ws_talk_added_unread((int) $row['request_id'], $leave['at'])) {
                ws_talk_leave_ended_by_line(array('id' => (int) $first_id) + $row);
                break;
            }
        }

        $done = ws_change_apply($viewer, (int) $row['id'], 'assist');

        if ($done['ok']) {
            $applied++;
        } else {
            ws_talk_refused_keep((int) $row['request_id'], array(
                (int) $row['id'] => ((string) ($done['error'] ?? '') !== '') ? (string) $done['error'] : lang('It could not be applied.'),
            ));
        }

        if ($one) {
            break;
        }
    }

    return $applied;
}

/**
 * Keeps why changes of a request were not applied, in its work file, for
 * their cards while they still wait (ws_talk_cards_refused()).
 *
 * @param int   $request_id
 * @param array $refused change id => sentence
 */
function ws_talk_refused_keep($request_id, $refused)
{
    if (((int) $request_id <= 0) || !$refused) {
        return;
    }

    ws_talk_work_file_change((int) $request_id, function ($file) use ($refused) {
        $file['refused'] = (array) $refused + (array) ($file['refused'] ?? array());

        return $file;
    });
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

    $applied = ws_talk_job_leave_run($row);
    ws_talk_job_settled($row);

    return $applied;
}

/**
 * Takes ws_talk_job_settle()'s mark off: the answer's changes are applied,
 * or it was sent back and is not stored yet.
 *
 * @param array $row the request (id)
 */
function ws_talk_job_settled($row)
{
    if (!isset(ws_talk_work_file((int) $row['id'])['settling'])) {
        return;
    }

    ws_talk_work_file_change((int) $row['id'], function ($file) {
        unset($file['settling']);

        return $file;
    });
}

/**
 * Before an answer of a talk's request is stored: its line stands in the
 * talk before ws_talk_job_answered() has kept whether more steps follow and
 * applied its changes. An open talk that read it in between would draw it
 * half done and never go on, so it waits for the mark to go
 * (ws_talk_job_settled_lines()).
 *
 * @param array $row the request (id, channel_id)
 */
function ws_talk_job_settle($row)
{
    $channel = ((int) ($row['channel_id'] ?? 0) > 0) ? ws_channel((int) $row['channel_id']) : null;

    if (!is_array($channel) || !function_exists('ws_channel_is_assistant_talk') || !ws_channel_is_assistant_talk($channel)) {
        return;
    }

    ws_talk_work_file_change((int) $row['id'], function ($file) {
        $file['settling'] = time();

        return $file;
    });
}

/**
 * Whether a request's answer is still being settled; a mark older than
 * WS_TALK_JOB_CLAIM seconds was left by a call that broke off. Pure.
 *
 * @param array    $file the request's work file
 * @param int|null $now
 * @return bool
 */
function ws_talk_job_settling($file, $now = null)
{
    $at = (int) ($file['settling'] ?? 0);

    return ($at > 0) && ((($now === null) ? time() : (int) $now) - $at <= WS_TALK_JOB_CLAIM);
}

/**
 * The new lines an open talk may draw: the ones before the first answer
 * still being settled. That one comes with the next read.
 *
 * @param array   $talk
 * @param array[] $lines ws_talk_since()
 * @return array[]
 */
function ws_talk_job_settled_lines($talk, $lines)
{
    $ids = array();

    foreach ((array) $lines as $line) {
        if (empty($line['mine']) && empty($line['quiet'])) {
            $ids[] = (int) $line['id'];
        }
    }

    if (!$ids) {
        return (array) $lines;
    }

    $files = array();

    foreach ((array) db_items("SELECT id, reply_message_id FROM ws_ai_requests WHERE channel_id = '" . (int) $talk['id'] . "'
        AND reply_message_id IN (" . implode(',', $ids) . ")") as $row) {
        $files[(int) $row['reply_message_id']] = ws_talk_work_file((int) $row['id']);
    }

    return ws_talk_job_lines_before($lines, $files);
}

/**
 * The lines before the first answer still being settled, all of them where
 * none is. Pure.
 *
 * @param array[]  $lines
 * @param array    $files answer line id => its request's work file
 * @param int|null $now
 * @return array[]
 */
function ws_talk_job_lines_before($lines, $files, $now = null)
{
    $out = array();

    foreach ((array) $lines as $line) {
        if (isset($files[(int) $line['id']]) && ws_talk_job_settling($files[(int) $line['id']], $now)) {
            break;
        }

        $out[] = $line;
    }

    return $out;
}

/**
 * Of a later answer's changes, which nobody saw before they are applied,
 * those its leave still reaches: once the person's own was opened in the
 * conversation, not what others read (ws_ai_own_rows_at_once()).
 *
 * @param array   $row  the request (id, requested_by)
 * @param array[] $rows ws_ai_changes
 * @return array[]
 */
function ws_talk_leave_at_once($row, $rows)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');

    return ws_ai_own_rows_at_once(ws_talk_work_file((int) $row['id']), $rows, function ($id) use ($row) {
        return ws_personal_plan((int) $row['requested_by'], $id);
    });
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

    return ws_talk_leave_apply(ws_ai_viewer((int) $row['requested_by']), ws_talk_leave_at_once($row, ws_talk_job_waiting((int) $row['channel_id'], array((int) $row['id']))), false, $first);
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

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');

    // The answers whose cards closed with one applied here are drawn again.
    return array('ok' => true, 'error' => '', 'applied' => $applied, 'messages' => array_values(array_unique(array_merge($messages, ws_change_twins_touched()))));
}

/**
 * Whether "Go on" may take up an answered request: the person's own, of
 * their talk, answered, its answer saying more steps follow, not taken up
 * yet, and its job not at its most. Pure.
 *
 * @param array    $row  ws_ai_requests
 * @param array    $file its work file
 * @param int      $job  how many requests its job holds after its first
 * @param int|null $now
 * @return bool
 */
function ws_talk_job_can_go_on($row, $file, $job, $now = null)
{
    return is_array($row) && ((string) ($row['status'] ?? '') === 'answered') && !empty($file['more'])
        && !ws_talk_job_taken($file, $now) && ((int) $job < WS_TALK_JOB_MOST);
}

/**
 * Whether an answered request was taken up: by the request its continued_by
 * names, or by a "Go on" being sent now (a claim, the time it was made as a
 * negative number, WS_TALK_JOB_CLAIM seconds long). Pure.
 *
 * @param array    $file the request's work file
 * @param int|null $now
 * @return bool
 */
function ws_talk_job_taken($file, $now = null)
{
    $by = (int) ($file['continued_by'] ?? 0);
    $now = ($now === null) ? time() : (int) $now;

    return ($by > 0) || (($by < 0) && ($now + $by <= WS_TALK_JOB_CLAIM));
}

/**
 * Takes an answered request up before the "Go on" line is sent, under its
 * work file's lock: of two presses, two tabs or a reload only the first
 * sends a line.
 *
 * @param int      $request_id
 * @param int|null $now
 * @return int the claim, for ws_talk_job_continue() or
 *             ws_talk_job_release(); 0 when it is taken already
 */
function ws_talk_job_claim($request_id, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $claim = 0;

    ws_talk_work_file_change((int) $request_id, function ($file) use ($now, &$claim) {
        if (ws_talk_job_taken($file, $now)) {
            return null;
        }

        $claim = -$now;
        $file['continued_by'] = $claim;

        return $file;
    });

    return $claim;
}

/**
 * Gives a claim back: its line was not sent. Another's claim, or a request
 * that took the answer up, stays.
 *
 * @param int $request_id
 * @param int $claim ws_talk_job_claim()
 */
function ws_talk_job_release($request_id, $claim)
{
    ws_talk_work_file_change((int) $request_id, function ($file) use ($claim) {
        if (((int) $claim >= 0) || ((int) ($file['continued_by'] ?? 0) !== (int) $claim)) {
            return null;
        }

        unset($file['continued_by']);

        return $file;
    });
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

    // A job of a conversation put away since is not carried into the new one.
    if (!$row || ((int) $row['reply_message_id'] <= ws_channel_floor((int) $talk['id']))) {
        return 0;
    }

    $first = ws_talk_job_first_of($row);
    $job = count(ws_talk_job_ids($first, ws_talk_work_file($first))) - 1;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_after_look.php');

    return ws_talk_job_can_go_on($row, ws_after_look_more((int) $row['id'], ws_talk_work_file((int) $row['id']), false), $job) ? $first : 0;
}

/**
 * "Go on" sent: the request the new line asked is tied to the job of the
 * one it takes up, which cannot be taken up twice. Each step is decided
 * under its file's lock: the taken-up request keeps the new one only where
 * this "Go on" holds its claim, the job lists it only below its most, and the new
 * request names its job last, so a leave never reaches a request its job
 * does not list. An answer stored before the tie has its changes applied
 * under the leave here.
 *
 * @param array $talk
 * @param int   $request_id the answered request taken up
 * @param int   $first_id   its job's first request
 * @param int   $message_id the "Go on" line
 * @param int   $claim      ws_talk_job_claim() of the request taken up
 * @return int the new request, 0 when none was asked
 */
function ws_talk_job_continue($talk, $request_id, $first_id, $message_id, $claim)
{
    $new = (int) db_value("SELECT id FROM ws_ai_requests WHERE channel_id = '" . (int) $talk['id'] . "' AND message_id = '" . (int) $message_id . "' ORDER BY id LIMIT 1");

    if ($new <= 0) {
        // The line asked nobody: "Go on" is offered again.
        ws_talk_job_release((int) $request_id, (int) $claim);

        return 0;
    }

    $claimed = false;

    ws_talk_work_file_change((int) $request_id, function ($file) use ($new, $claim, &$claimed) {
        if (((int) $claim >= 0) || ((int) ($file['continued_by'] ?? 0) !== (int) $claim)) {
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
 * The newest request of a job that was answered: the one its asking card
 * stands on. The first one while none is.
 *
 * @param int[] $ids ws_talk_job_ids()
 * @return int
 */
function ws_talk_job_last_answered($ids)
{
    $ids = array_values(array_map('intval', (array) $ids));

    if (count($ids) < 2) {
        return (int) ($ids[0] ?? 0);
    }

    $last = (int) db_value("SELECT MAX(id) FROM ws_ai_requests WHERE id IN (" . implode(',', $ids) . ") AND reply_message_id > 0");

    return ($last > 0) ? $last : $ids[0];
}

/**
 * What becomes of a job once an answer's cards are decided: it goes on by
 * itself where its leave stands, the answer says more steps follow, the
 * answer is the talk's newest and nothing of the job waits. A card that
 * failed or was refused, or that the person dismissed or undid, stops it.
 * Pure.
 *
 * @param array   $entry the answer's of ws_talk_leave_lines()
 * @param array[] $cards the answer's cards (status, trouble)
 * @return string on | failed | dismissed | '' ("Go on" is pressed, or
 *                something still waits)
 */
function ws_talk_job_next($entry, $cards)
{
    if (empty($entry['stands']) || ((int) ($entry['go_on'] ?? 0) <= 0) || empty($entry['newest'])) {
        return '';
    }

    $seen = array();

    foreach ((array) $cards as $card) {
        $status = (string) ($card['status'] ?? '');
        $seen[(($status === 'pending') && ((string) ($card['trouble'] ?? '') !== '')) ? 'failed' : $status] = true;
    }

    if (isset($seen['failed']) || isset($seen['stale'])) {
        return 'failed';
    }

    if (isset($seen['dismissed']) || isset($seen['undone'])) {
        return 'dismissed';
    }

    return (isset($seen['pending']) || isset($seen['applying']) || ((int) ($entry['waiting'] ?? 0) > 0)) ? '' : 'on';
}

/**
 * Why a job did not go on by itself, above its "Go on"; '' where nothing
 * stopped it. Pure but for lang().
 *
 * @param string $next ws_talk_job_next()
 * @return string
 */
function ws_talk_job_stopped($next)
{
    if ($next === 'failed') {
        return lang('The job stopped here: a step could not be applied. Its card says why.');
    }

    return ($next === 'dismissed') ? lang('The job stopped here: you did not take one of its steps.') : '';
}

/**
 * What the answers of a job show after a decision on one of them: the leave
 * card, "Go on", why the job stopped, and the request that goes on by itself
 * now (on). The screen draws these again beside the decided card.
 *
 * @param array $viewer
 * @param array $talk
 * @param int   $message_id an answer of the person's talk
 * @return array[] id, leave, go_on, stopped, on
 */
function ws_talk_job_marks($viewer, $talk, $message_id)
{
    $row = ((int) $message_id > 0) ? db_item("SELECT id, channel_id, requested_by FROM ws_ai_requests
        WHERE reply_message_id = '" . (int) $message_id . "' AND channel_id = '" . (int) $talk['id'] . "' ORDER BY id DESC LIMIT 1") : null;

    if (!is_array($row) || ((int) $row['requested_by'] !== (int) $viewer['id'])) {
        return array();
    }

    $first = ws_talk_job_first_of($row);
    $ids = ws_talk_job_ids($first, ws_talk_work_file($first));
    $requests = array();
    $counts = array();

    foreach ((array) db_items("SELECT r.id, r.reply_message_id, r.channel_id, r.requested_by, r.status,
            (SELECT COUNT(*) FROM ws_ai_changes c WHERE c.request_id = r.id) AS changes
        FROM ws_ai_requests r WHERE r.id IN (" . implode(',', $ids) . ") AND r.reply_message_id > 0 ORDER BY r.id") as $one) {
        $requests[(int) $one['reply_message_id']] = $one;
        $counts[(int) $one['reply_message_id']] = (int) $one['changes'];
    }

    $out = array();

    foreach (ws_talk_leave_lines($viewer, $requests, $counts) as $line_id => $entry) {
        $next = ($entry['go_on'] > 0) ? ws_talk_job_next($entry, ws_talk_answer_all_cards($viewer, (int) $line_id)) : '';
        $out[] = array('id' => (int) $line_id, 'leave' => $entry['leave'], 'go_on' => (int) $entry['go_on'],
            'stopped' => ws_talk_job_stopped($next), 'on' => ($next === 'on') ? (int) $entry['go_on'] : 0);
    }

    return $out;
}

/**
 * The leave card and "Go on" of the answers of a talk, by answer line:
 * leave (state, request, waiting) - the card that asks on the job's newest
 * answer, where what waits stands, its quiet line on the first one -, go_on
 * (the request) under an answer that says more steps follow, asks (change
 * ids that stay asked though a leave stands), held (those a leave would
 * reach but for ws_talk_leave_at_once()), refused (change id => why it
 * was not applied under the leave), and what ws_talk_job_next() reads
 * (stands, waiting, newest).
 *
 * @param array   $viewer
 * @param array[] $requests answer line id => ws_ai_requests (id, channel_id, requested_by, status)
 * @param array   $cards    answer line id => how many changes it proposes
 * @return array answer line id => leave, go_on, asks, held, refused, stands, waiting, newest
 */
function ws_talk_leave_lines($viewer, $requests, $cards)
{
    $out = array();
    $types = null;
    $newest = array();

    foreach ((array) $requests as $line_id => $row) {
        if ((int) $row['requested_by'] !== (int) $viewer['id']) {
            continue;
        }

        $file = ws_talk_work_file((int) $row['id']);
        $first = ws_talk_job_first_of($row);
        $head = ($first === (int) $row['id']) ? $file : ws_talk_work_file($first);
        $ids = ws_talk_job_ids($first, $head);
        $leave = ws_talk_leave_clean($head['leave'] ?? null);
        $entry = array('leave' => null, 'go_on' => 0, 'asks' => array(), 'held' => array(), 'refused' => (array) ($file['refused'] ?? array()),
            'stands' => ws_talk_leave_stands($leave, (int) $row['requested_by'], (int) $viewer['id']), 'waiting' => 0, 'newest' => false);

        $waiting = ws_talk_job_waiting((int) $row['channel_id'], $ids);
        $entry['waiting'] = count($waiting);
        $types = ($types === null) ? ws_change_types() : $types;

        // Under a leave that stands, what was found on its cards is mended too.
        $follows = $file;

        if ($entry['stands']) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_after_look.php');
            $follows = ws_after_look_more((int) $row['id'], $file, true);
        }

        if (ws_talk_job_can_go_on($row, $follows, count($ids) - 1)) {
            $entry['go_on'] = (int) $row['id'];
            $channel_id = (int) $row['channel_id'];

            // Asked something else since, the person began a new job.
            if (!isset($newest[$channel_id])) {
                $newest[$channel_id] = (int) db_value("SELECT MAX(id) FROM ws_ai_requests WHERE channel_id = '" . $channel_id . "' AND requested_by = '" . (int) $viewer['id'] . "'");
            }

            $entry['newest'] = ($newest[$channel_id] === (int) $row['id']);
        }

        if ($entry['stands']) {
            foreach ($waiting as $change) {
                // A kind a person presses every time says so itself, and so
                // does a change asked every time: it can be taken back,
                // which the line under these would deny.
                if (((int) $change['request_id'] === (int) $row['id']) && !ws_talk_leave_row_may($change, $types)
                    && !ws_change_person_only((string) ($change['record_type'] ?? ''), $types)
                    && !((ws_change_row_asks_always($change, $types) || ws_agent_undo_asked($change, $types)) && (ws_change_row_tier($change, $types) === WS_TIER_REVERSIBLE))) {
                    $entry['asks'][] = (int) $change['id'];
                } elseif (((int) $change['request_id'] === (int) $row['id']) && ws_talk_leave_row_may($change, $types) && !ws_talk_leave_at_once($row, array($change))) {
                    $entry['held'][] = (int) $change['id'];
                }
            }
        }

        if ((int) $row['id'] === (($leave !== null) ? $first : ws_talk_job_last_answered($ids))) {
            $more = false;

            foreach ($ids as $id) {
                $one = ($id === (int) $row['id']) ? $file : ws_talk_work_file($id);
                $more = $more || (!empty($one['more']) && !ws_talk_job_taken($one));
            }

            $may = 0;

            foreach ($waiting as $change) {
                $may += ws_talk_leave_row_may($change, $types) ? 1 : 0;
            }

            // What the whole job proposed is asked only where it decides:
            // nothing waits and more steps follow.
            $proposed = max((int) ($cards[$line_id] ?? 0), count($waiting));

            if (($leave === null) && $more && ($proposed === 0)) {
                $proposed = (int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE request_id IN (" . implode(',', $ids) . ")");
            }

            // With nothing to follow, only what a leave could apply is left
            // to it: a card that is asked every time has its own buttons.
            $state = ws_talk_leave_state($leave, max((int) ($cards[$line_id] ?? 0), count($waiting)), $more, $more ? count($waiting) : $may, $proposed);

            if ($state !== 'none') {
                $entry['leave'] = array('state' => $state, 'request' => $first, 'once' => $may > 0);
            }
        }

        $out[$line_id] = $entry;
    }

    return $out;
}
