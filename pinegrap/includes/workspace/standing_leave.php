<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a person allows an assistant one of two changes for good and
 * takes it back: a product's "on sale" and an offer's status
 * (ws_change_standing_kinds(), agent_tiers.php), which are asked of a person
 * every time otherwise. A row of ws_standing_leaves is one of three: a
 * person's (user_id, their own work with that assistant), a channel's
 * (channel_id, an application working there by itself) or the site's (both
 * 0). It takes the asking away and gives no right: whoever the assistant
 * works for must be able to make the change, and it holds only while its
 * giver may too. That is read as it is used; anything unreadable asks.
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
 * Whether the table is there: between the new files and the upgrade it is not.
 *
 * @return bool
 */
function ws_standing_ready()
{
    return pg_schema_has('ws_standing_leaves');
}

/**
 * Whether a value names an assistant a permission may be kept for: Pinegrap
 * AI, Claude, a connected server, an application's or a model's agent. Pure.
 *
 * @param string $key
 * @return bool
 */
function ws_standing_key_is($key)
{
    return preg_match('/^(ai|claude|(mcp|agent|model):[1-9][0-9]{0,9})\z/', (string) $key) === 1;
}

/**
 * Whether a change is one a permission may cover: one record of a kind in
 * the register updated, writing the register's field and no other field that
 * is asked every time. A step of a chain is none. Pure but for the catalogue.
 *
 * @param string        $type
 * @param string        $action
 * @param int           $record_id
 * @param string[]|null $names the fields it writes
 * @param array|null    $types
 * @return bool
 */
function ws_standing_covers($type, $action, $record_id, $names, $types = null)
{
    $fields = ws_change_standing_kinds()[(string) $type] ?? array();

    if (!$fields || ((string) $action !== 'update') || ((int) $record_id <= 0) || !is_array($names)) {
        return false;
    }

    $asked = array_values(array_intersect(array_map('strval', $names), ws_change_asks_fields($type, $types)));

    return ($asked !== array()) && (array_diff($asked, $fields) === array());
}

/**
 * ws_standing_covers() for a ws_ai_changes row. Pure but for the catalogue.
 *
 * @param array      $row
 * @param array|null $types
 * @return bool
 */
function ws_standing_covers_row($row, $types = null)
{
    return ((int) ($row['chain_id'] ?? 0) === 0)
        && ws_standing_covers($row['record_type'] ?? '', $row['action'] ?? 'update', $row['record_id'] ?? 0, ws_change_row_names($row), $types);
}

/**
 * Whether a change writes the register's field and nothing beside it: what a
 * permission alone lets through. What stands beside it in a mixed change
 * goes by the tier, the job's leave or the box that change came under. Pure
 * but for the catalogue.
 *
 * @param array      $row
 * @param array|null $types
 * @return bool
 */
function ws_standing_alone($row, $types = null)
{
    return ws_standing_covers_row($row, $types)
        && (array_diff((array) ws_change_row_names($row), ws_change_standing_kinds()[(string) $row['record_type']]) === array());
}

/**
 * What was asked, by whom and of which assistant, by request id: a page of
 * cards reads its own together (ws_changes_map()). Where a change is written
 * it is read again, and the permissions themselves are never kept.
 *
 * @param int[] $ids   ws_ai_requests
 * @param bool  $fresh read again
 * @return array id => row
 */
function ws_standing_requests($ids, $fresh = false)
{
    static $read = array();

    $ids = array_filter(array_map('intval', $ids));
    $read = $fresh ? array() : $read;
    $missing = array_diff($ids, array_keys($read));

    if ($missing) {
        foreach ((array) db_items("SELECT r.id, r.channel_id, r.message_id, r.note_id, r.task_id, r.requested_by, r.agent, r.mcp_server_id, r.assist_job_id,
                m.sender_kind, m.sender_id, m.via_client_id
            FROM ws_ai_requests r LEFT JOIN ws_messages m ON m.id = r.message_id
            WHERE r.id IN (" . implode(',', $missing) . ")") as $row) {
            $read[(int) $row['id']] = $row;
        }
    }

    return array_intersect_key($read, array_flip($ids));
}

/**
 * Whose work a change is and which assistant made it: the person it runs
 * for, or the channel an application works in by itself. Null where it cannot
 * be told, and there a person is asked: a task, a note, a change whose words
 * the person did not write themselves, an application with no agent in the
 * channel.
 *
 * @param array $row   ws_ai_changes
 * @param bool  $fresh the request is read again
 * @return array|null person (whom it works for), user_id and channel_id (the
 *                    row it reads: one of them is 0), assistant, job (an
 *                    assistant's job of a flow, or null)
 */
function ws_standing_place($row, $fresh = false)
{
    $person = (int) ($row['requested_by'] ?? 0);
    $request_id = (int) ($row['request_id'] ?? 0);

    if (($person <= 0) || ($request_id <= 0)) {
        return null;
    }

    $request = ws_standing_requests(array($request_id), $fresh)[$request_id] ?? null;

    if (!is_array($request) || ((int) $request['requested_by'] !== $person)) {
        return null;
    }

    $job_id = max((int) ($row['assist_job_id'] ?? 0), (int) $request['assist_job_id']);

    if ($job_id > 0) {
        return ws_standing_job_place(db_item("SELECT * FROM ws_assist_jobs WHERE id = '" . $job_id . "'"), $person);
    }

    if (((int) $request['task_id'] > 0) || ((int) $request['note_id'] > 0)) {
        return null;
    }

    if ((int) $request['message_id'] === 0) {
        $agent_id = ws_standing_channel_agent((int) $request['channel_id'], (string) $request['agent']);

        return ($agent_id > 0)
            ? array('person' => $person, 'user_id' => 0, 'channel_id' => (int) $request['channel_id'], 'assistant' => 'agent:' . $agent_id, 'job' => null)
            : null;
    }

    // Words an application wrote in the person's name are not the person's.
    if (((string) $request['sender_kind'] !== 'user') || ((int) $request['sender_id'] !== $person) || ((int) $request['via_client_id'] > 0)) {
        return null;
    }

    $key = ws_task_run_key($request);

    return ws_standing_key_is($key) ? array('person' => $person, 'user_id' => $person, 'channel_id' => 0, 'assistant' => $key, 'job' => null) : null;
}

/**
 * ws_standing_place() of an assistant's job in a flow: the work of the person
 * the run acts for. Null for a job with nobody, and for a trial. Pure.
 *
 * @param array|null $job    ws_assist_jobs row
 * @param int        $person whom the change is kept for; 0 to take the job's
 * @return array|null
 */
function ws_standing_job_place($job, $person = 0)
{
    $actor = is_array($job) ? (int) ($job['actor_id'] ?? 0) : 0;

    if (($actor <= 0) || !empty($job['trial']) || (((int) $person > 0) && ((int) $person !== $actor)) || !ws_standing_key_is($job['assistant'] ?? '')) {
        return null;
    }

    return array('person' => $actor, 'user_id' => $actor, 'channel_id' => 0, 'assistant' => (string) $job['assistant'], 'job' => $job);
}

/**
 * The application agent a proposal in a channel came from: the active one
 * allowed there that works through the application, the highest tier first.
 *
 * @param int    $channel_id
 * @param string $agent_key ws_ai_requests.agent (app:<id>)
 * @return int ws_agents.id, 0 for none
 */
function ws_standing_channel_agent($channel_id, $agent_key)
{
    if (((int) $channel_id <= 0) || (preg_match('/^app:([1-9][0-9]{0,9})\z/', (string) $agent_key, $match) !== 1)) {
        return 0;
    }

    return (int) db_value("SELECT ca.agent_id FROM ws_channel_agents ca JOIN ws_agents a ON a.id = ca.agent_id
        WHERE ca.channel_id = '" . (int) $channel_id . "' AND ca.allowed = 1
            AND a.kind = 'app' AND a.status = 'active' AND a.app_id = '" . (int) $match[1] . "'
        ORDER BY ca.tier DESC, a.id LIMIT 1");
}

/**
 * The permission a change is applied under, null for none: the person's or
 * the channel's own, else the site's, the first that holds now.
 *
 * @param array      $row   ws_ai_changes
 * @param bool       $fresh the rights of the people it rests on are read anew
 * @param array|null $types
 * @return array|null ws_standing_leaves row
 */
function ws_standing_of_row($row, $fresh = false, $types = null)
{
    if (!ws_standing_covers_row($row, $types) || !ws_standing_ready()) {
        return null;
    }

    $place = ws_standing_place($row, $fresh);

    return $place ? ws_standing_find($place, (string) $row['record_type'], (int) $row['record_id'], $fresh) : null;
}

/**
 * The permission an assistant's job has for a change it is about to make,
 * read before there is a row of it (ws_assist_gate()).
 *
 * @param array    $job       ws_assist_jobs row
 * @param string   $type
 * @param string   $action
 * @param int      $record_id
 * @param string[] $names
 * @return array|null ws_standing_leaves row
 */
function ws_standing_of_job($job, $type, $action, $record_id, $names)
{
    if (!ws_standing_covers($type, $action, $record_id, $names) || !ws_standing_ready()) {
        return null;
    }

    $place = ws_standing_job_place($job);

    return $place ? ws_standing_find($place, (string) $type, (int) $record_id, true) : null;
}

/**
 * The first permission of a place that holds for a record now: the people it
 * rests on may make the change at this moment.
 *
 * @param array  $place ws_standing_place()
 * @param string $type
 * @param int    $record_id
 * @param bool   $fresh
 * @return array|null
 */
function ws_standing_find($place, $type, $record_id, $fresh = false)
{
    $rows = db_items("SELECT * FROM ws_standing_leaves
        WHERE assistant = '" . e($place['assistant']) . "' AND kind = '" . e($type) . "'
            AND ((user_id = '" . (int) $place['user_id'] . "' AND channel_id = '" . (int) $place['channel_id'] . "') OR (user_id = 0 AND channel_id = 0))
        ORDER BY user_id DESC, channel_id DESC");

    if (!is_array($rows) || !$rows || !ws_change_allowed(ws_standing_person($place['person'], $fresh), $type, $record_id)) {
        return null;
    }

    foreach ($rows as $leave) {
        if (ws_standing_holds($leave, $type, $record_id, $fresh)) {
            return $leave;
        }
    }

    return null;
}

/**
 * Whether a permission's giver could give it now: may make the change
 * themself and, for a channel's, manages the channel; for the site's, is a
 * site manager or above; for a person's, is that person.
 *
 * @param array  $leave ws_standing_leaves row
 * @param string $type
 * @param int    $record_id 0 for the kind as a whole
 * @param bool   $fresh
 * @return bool
 */
function ws_standing_holds($leave, $type, $record_id = 0, $fresh = false)
{
    $giver = ws_standing_person((int) $leave['given_by'], $fresh);

    if (!$giver || !ws_change_allowed($giver, $type, $record_id)) {
        return false;
    }

    if ((int) $leave['user_id'] > 0) {
        return (int) $leave['user_id'] === (int) $leave['given_by'];
    }

    if ((int) $leave['channel_id'] > 0) {
        $channel = ws_channel((int) $leave['channel_id']);

        return is_array($channel) && ws_can_manage_channel($giver, $channel);
    }

    return ws_standing_site_may($giver);
}

/**
 * A person as the change is laid against them, null for one who is gone,
 * disabled or out of the team.
 *
 * @param int  $user_id
 * @param bool $fresh read past what this request already kept of them
 * @return array|null
 */
function ws_standing_person($user_id, $fresh = false)
{
    if ((int) $user_id <= 0) {
        return null;
    }

    if ($fresh) {
        ws_person_ask_again((int) $user_id);
    }

    return ws_ai_viewer((int) $user_id);
}

/**
 * Who allows a change for the whole site: roles 0 to 2. Pure.
 *
 * @param array|null $viewer
 * @return bool
 */
function ws_standing_site_may($viewer)
{
    return is_array($viewer) && isset($viewer['role']) && ((int) $viewer['id'] > 0) && ((int) $viewer['role'] < 3);
}

/**
 * The place a waiting card's "Allow for good" keeps the permission of, null
 * where the card has no such button: the person whose work it is, on a
 * change that writes only that field; for an application working in a channel
 * by itself, a manager of the channel, and only where the tier it is allowed
 * there covers the change; in a flow, only where the box would apply it.
 *
 * @param array      $viewer
 * @param array      $row    ws_ai_changes, pending
 * @param array|null $types
 * @return array|null ws_standing_place()
 */
function ws_standing_offer_place($viewer, $row, $types = null)
{
    if ((string) ($row['status'] ?? '') !== 'pending' || !ws_standing_alone($row, $types) || !ws_standing_ready()) {
        return null;
    }

    $place = ws_standing_place($row);
    $type = (string) $row['record_type'];

    if (!$place || ((int) $place['person'] !== (int) ($viewer['id'] ?? 0)) || !ws_change_allowed($viewer, $type, (int) $row['record_id'])) {
        return null;
    }

    if ($place['channel_id'] > 0) {
        $channel = ws_channel($place['channel_id']);
        $tier = (int) db_value("SELECT tier FROM ws_channel_agents WHERE channel_id = '" . (int) $place['channel_id'] . "' AND agent_id = '" . (int) substr($place['assistant'], 6) . "' AND allowed = 1");

        return (is_array($channel) && ws_can_manage_channel($viewer, $channel) && ws_agent_tier_allows($tier, ws_change_row_tier($row, $types))) ? $place : null;
    }

    if ($place['job']) {
        // Named deciders: the change is theirs, not one person's to allow.
        if (ws_assist_decide_context($row) !== null) {
            return null;
        }

        return (ws_assist_gate(array('as_allowed' => true) + $place['job'], $type, 'update', (int) $row['record_id'], ws_change_row_names($row)) === 'apply') ? $place : null;
    }

    return $place;
}

/**
 * The card's quiet button: its text and the sentence that says what it means.
 *
 * @param array      $viewer
 * @param array      $row    ws_ai_changes, pending
 * @param array|null $types
 * @return array|null text, help
 */
function ws_standing_offer($viewer, $row, $types = null)
{
    $place = ws_standing_offer_place($viewer, $row, $types);

    if (!$place) {
        return null;
    }

    $name = ws_standing_assistant_name($place['assistant']);

    if ((string) $row['record_type'] === 'product') {
        $help = ($place['channel_id'] > 0)
            ? lang(array('string' => 'Allowed for good, {var:1} puts products on and off sale in this channel without asking.', 'vars' => $name))
            : lang(array('string' => 'Allowed for good, {var:1} puts products on and off sale in your own work without asking.', 'vars' => $name));
    } else {
        $help = ($place['channel_id'] > 0)
            ? lang(array('string' => 'Allowed for good, {var:1} switches offers on and off in this channel without asking.', 'vars' => $name))
            : lang(array('string' => 'Allowed for good, {var:1} switches offers on and off in your own work without asking.', 'vars' => $name));
    }

    return array('text' => lang('Allow for good'), 'help' => $help);
}

/**
 * "Allow for good" on a card: this change is applied as the person's own
 * press, and once it is the permission is kept. A change that is refused
 * keeps none.
 *
 * @param array    $viewer
 * @param int      $change_id
 * @param string[] $choices
 * @return array ws_change_apply()'s answer
 */
function ws_standing_allow($viewer, $change_id, $choices = array())
{
    $row = db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'");
    $place = is_array($row) ? ws_standing_offer_place($viewer, $row) : null;

    if (!$place) {
        return array('ok' => false, 'error' => lang('This change cannot be allowed for good. Allow it once instead.'), 'stale' => false, 'decision_id' => 0);
    }

    $done = ws_change_apply($viewer, (int) $change_id, false, $choices);

    if (!empty($done['ok'])) {
        ws_standing_give($viewer, $place['user_id'], $place['channel_id'], $place['assistant'], (string) $row['record_type']);
    }

    return $done;
}

/**
 * Keeps a permission, one row for a place, an assistant and a kind however
 * often it is pressed; one whose giver is another is the presser's from now
 * on. Who may is the caller's check.
 *
 * @param array  $viewer
 * @param int    $user_id    0 on a channel's and the site's
 * @param int    $channel_id 0 on a person's and the site's
 * @param string $assistant
 * @param string $kind
 * @return bool whether something was written
 */
function ws_standing_give($viewer, $user_id, $channel_id, $assistant, $kind)
{
    $giver = (int) ($viewer['id'] ?? 0);

    if (($giver <= 0) || !ws_standing_key_is($assistant) || !isset(ws_change_standing_kinds()[(string) $kind]) || !ws_standing_ready()) {
        return false;
    }

    // given_at is laid first: it reads the giver the row still has.
    db("INSERT INTO ws_standing_leaves (user_id, channel_id, assistant, kind, given_by, given_at)
        VALUES ('" . (int) $user_id . "', '" . (int) $channel_id . "', '" . e($assistant) . "', '" . e($kind) . "', '" . $giver . "', '" . time() . "')
        ON DUPLICATE KEY UPDATE given_at = IF(given_by = '" . $giver . "', given_at, '" . time() . "'), given_by = '" . $giver . "'");

    if ((int) mysqli_affected_rows(db::$con) <= 0) {
        return false;
    }

    ws_standing_log(true, array('user_id' => (int) $user_id, 'channel_id' => (int) $channel_id, 'assistant' => (string) $assistant, 'kind' => (string) $kind));

    return true;
}

/**
 * Takes a permission back: its row goes, and the next change is asked again.
 * A person takes back their own, a channel's manager the channel's, roles 0
 * to 2 the site's.
 *
 * @param array $viewer
 * @param int   $id
 * @return bool
 */
function ws_standing_take_back($viewer, $id)
{
    $leave = (((int) $id > 0) && ws_standing_ready()) ? db_item("SELECT * FROM ws_standing_leaves WHERE id = '" . (int) $id . "'") : null;

    if (!is_array($leave) || !ws_standing_may_take_back($viewer, $leave)) {
        return false;
    }

    db("DELETE FROM ws_standing_leaves WHERE id = '" . (int) $leave['id'] . "'");

    if ((int) mysqli_affected_rows(db::$con) > 0) {
        ws_standing_log(false, $leave);
    }

    return true;
}

/**
 * Whether a person may take this permission back (ws_standing_take_back()).
 *
 * @param array $viewer
 * @param array $leave ws_standing_leaves row
 * @return bool
 */
function ws_standing_may_take_back($viewer, $leave)
{
    if ((int) ($viewer['id'] ?? 0) <= 0) {
        return false;
    }

    if ((int) $leave['user_id'] > 0) {
        return (int) $leave['user_id'] === (int) $viewer['id'];
    }

    if ((int) $leave['channel_id'] > 0) {
        $channel = ws_channel((int) $leave['channel_id']);

        return is_array($channel) && ws_can_manage_channel($viewer, $channel);
    }

    return ws_standing_site_may($viewer);
}

/**
 * The permissions of a place that stand, for the list they are taken back
 * from: a person's for one assistant, or a channel's. One whose giver may no
 * longer give it is listed as resting, as it lets nothing through.
 *
 * @param int    $user_id
 * @param int    $channel_id
 * @param string $assistant '' for every one
 * @return array[] id, assistant, kind, text, given, holds
 */
function ws_standing_list($user_id, $channel_id, $assistant = '')
{
    if ((((int) $user_id <= 0) === ((int) $channel_id <= 0)) || !ws_standing_ready()) {
        return array();
    }

    $out = array();
    // One place's list: a giver and a kind are looked at once for it.
    $holds = array();

    foreach ((array) db_items("SELECT * FROM ws_standing_leaves WHERE user_id = '" . (int) $user_id . "' AND channel_id = '" . (int) $channel_id . "'"
        . (((string) $assistant !== '') ? " AND assistant = '" . e($assistant) . "'" : '') . " ORDER BY assistant, kind DESC") as $leave) {
        $by = (int) $leave['given_by'] . ' ' . $leave['kind'];
        $holds[$by] = $holds[$by] ?? array(ws_standing_holds($leave, (string) $leave['kind']), ws_standing_person_name((int) $leave['given_by']));
        $out[] = array(
            'id'        => (int) $leave['id'],
            'assistant' => (string) $leave['assistant'],
            'kind'      => (string) $leave['kind'],
            'text'      => ws_standing_kind_label((string) $leave['kind']),
            'given'     => lang(array('string' => 'Allowed by {var:1} on {var:2}', 'vars' => array($holds[$by][1], ws_standing_day((int) $leave['given_at'])))),
            'holds'     => $holds[$by][0],
            'rests'     => lang('Not in force now: whoever allowed it may not make this change any more.'),
        );
    }

    return $out;
}

/**
 * The site's permissions as the switches of the Settings read them.
 *
 * @return array assistant => kind => row
 */
function ws_standing_site_rows()
{
    $out = array();

    foreach (ws_standing_ready() ? (array) db_items("SELECT * FROM ws_standing_leaves WHERE user_id = 0 AND channel_id = 0") : array() as $leave) {
        $out[(string) $leave['assistant']][(string) $leave['kind']] = $leave;
    }

    return $out;
}

/**
 * The rows of an assistant that is gone, or out of one channel, go with it.
 *
 * @param string $assistant  '' for every one of the channel
 * @param int    $channel_id 0 for every place
 */
function ws_standing_forget($assistant, $channel_id = 0)
{
    $where = array_filter(array(
        ((string) $assistant !== '') ? "assistant = '" . e($assistant) . "'" : '',
        ((int) $channel_id > 0) ? "channel_id = '" . (int) $channel_id . "'" : '',
    ));

    if ($where && ws_standing_ready()) {
        db("DELETE FROM ws_standing_leaves WHERE " . implode(' AND ', $where));
    }
}

/**
 * What a permission lets an assistant do, as the switches of the Settings
 * and the lists call it. Pure but for lang().
 *
 * @param string $kind
 * @return string
 */
function ws_standing_kind_label($kind)
{
    return ((string) $kind === 'product') ? lang('May put a product on or off sale') : lang('May switch an offer on or off');
}

/**
 * @param string $key
 * @return string the assistant's name; its key once it is gone
 */
function ws_standing_assistant_name($key)
{
    return (string) (ws_assistant($key)['name'] ?? $key);
}

/**
 * @param int $user_id
 * @return string
 */
function ws_standing_person_name($user_id)
{
    $name = trim((string) ws_person_name((int) $user_id));

    return ($name !== '') ? $name : '#' . (int) $user_id;
}

/**
 * @param int $stamp
 * @return string
 */
function ws_standing_day($stamp)
{
    return ws_day_label(date('Y-m-d', (int) $stamp), true);
}

/**
 * The sentence a decision ends with when its change was applied under a
 * permission: whose it is, who gave it and when.
 *
 * @param array $leave    ws_standing_leaves row
 * @param bool  $undoable
 * @return string
 */
function ws_standing_said($leave, $undoable)
{
    $vars = array(ws_standing_person_name((int) $leave['given_by']), ws_standing_day((int) $leave['given_at']));

    if ((int) $leave['user_id'] > 0) {
        $said = lang(array('string' => 'Applied without asking: {var:1} allowed it for good for their own work on {var:2}.', 'vars' => $vars));
    } elseif ((int) $leave['channel_id'] > 0) {
        $said = lang(array('string' => 'Applied without asking: {var:1} allowed it for good in this channel on {var:2}.', 'vars' => $vars));
    } else {
        $said = lang(array('string' => 'Applied without asking: {var:1} allowed it for good for the whole site on {var:2}.', 'vars' => $vars));
    }

    return $said . ($undoable ? ' ' . lang('It may be undone on its card for 7 days.') : '');
}

/**
 * What a change applied under a permission keeps of it in its snapshot:
 * whose, who gave it and when, by id, since the row may be taken back.
 *
 * @param mixed $snapshot ws_ai_changes.snapshot
 * @param array $leave    ws_standing_leaves row
 * @return string JSON
 */
function ws_standing_kept($snapshot, $leave)
{
    $kept = json_decode((string) $snapshot, true);
    $kept = is_array($kept) ? $kept : array();
    $kept['standing'] = array_map('intval', array_intersect_key($leave, array('user_id' => 0, 'channel_id' => 0, 'given_by' => 0, 'given_at' => 0)));

    return json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

/**
 * @param mixed $snapshot ws_ai_changes.snapshot
 * @return string ws_standing_said() of the permission it keeps; '' for none
 */
function ws_standing_kept_said($snapshot)
{
    $kept = json_decode((string) $snapshot, true)['standing'] ?? null;

    return (is_array($kept) && isset($kept['user_id'], $kept['channel_id'], $kept['given_by'], $kept['given_at'])) ? ws_standing_said($kept, false) : '';
}

/**
 * The line of the site log as a permission is given or taken back.
 *
 * @param bool  $given
 * @param array $leave user_id, channel_id, assistant, kind
 */
function ws_standing_log($given, $leave)
{
    $vars = array(ws_standing_assistant_name((string) $leave['assistant']), ws_standing_kind_label((string) $leave['kind']));

    if ((int) $leave['user_id'] > 0) {
        $vars[] = ws_standing_person_name((int) $leave['user_id']);
        $said = $given
            ? lang(array('string' => 'An assistant was allowed a change for good: {var:1}, "{var:2}", in the work of {var:3}', 'vars' => $vars))
            : lang(array('string' => 'An assistant\'s permission was taken back: {var:1}, "{var:2}", in the work of {var:3}', 'vars' => $vars));
    } elseif ((int) $leave['channel_id'] > 0) {
        $vars[] = (string) (ws_channel((int) $leave['channel_id'])['name'] ?? '#' . (int) $leave['channel_id']);
        $said = $given
            ? lang(array('string' => 'An assistant was allowed a change for good: {var:1}, "{var:2}", in the channel {var:3}', 'vars' => $vars))
            : lang(array('string' => 'An assistant\'s permission was taken back: {var:1}, "{var:2}", in the channel {var:3}', 'vars' => $vars));
    } else {
        $said = $given
            ? lang(array('string' => 'An assistant was allowed a change for good: {var:1}, "{var:2}", for the whole site', 'vars' => $vars))
            : lang(array('string' => 'An assistant\'s permission was taken back: {var:1}, "{var:2}", for the whole site', 'vars' => $vars));
    }

    log_activity($said, (string) ($_SESSION['sessionusername'] ?? ''));
}

/**
 * Applies the waiting changes of an answer a permission alone lets through,
 * in the name of the person who asked, once the answer is stored. One it
 * does not cover, or that is refused, stays a card; so does every one left
 * when the person wrote a line the answer never read: it may take them back.
 *
 * @param int $request_id
 * @return int how many were applied
 */
function ws_standing_run($request_id)
{
    if (((int) $request_id <= 0) || !ws_standing_ready() || !ws_agent_undo_ready()) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
    $applied = 0;
    $kinds = "'" . implode("', '", array_map('e', array_keys(ws_change_standing_kinds()))) . "'";

    foreach ((array) db_items("SELECT * FROM ws_ai_changes WHERE request_id = '" . (int) $request_id . "' AND status = 'pending' AND assist_job_id = 0 AND record_type IN (" . $kinds . ") ORDER BY id") as $row) {
        $leave = ws_standing_alone($row) ? ws_standing_of_row($row, true) : null;

        // An application in a channel goes by its tier (ws_agent_apply_within_tier()).
        if (!$leave || (strpos((string) db_value("SELECT agent FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'"), 'app:') === 0)) {
            continue;
        }

        if (ws_talk_added_unread((int) $request_id)) {
            break;
        }

        $viewer = ws_ai_viewer((int) $row['requested_by']);
        $done = $viewer ? ws_change_apply($viewer, (int) $row['id'], 'assist') : array('ok' => false);

        $applied += empty($done['ok']) ? 0 : 1;
    }

    return $applied;
}
