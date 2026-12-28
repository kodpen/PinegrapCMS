<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A person's conversations with the assistants, which nobody else reads: they
 * go with the account, at its deletion (pg_user_delete()) and at an erasure
 * (pg_privacy_own_talks_erasure(), the ws_own_talks entry of
 * pg_privacy_erase_tables()), and stand in the
 * personal data export. What goes and what stays of one is told in
 * includes/workspace/assistant_conversation_delete.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Talks of accounts that are gone, deleted in one run of the job. */
define('PG_PRIVACY_TALKS_SWEEP', 5);

/**
 * The condition on ws_channels of the talks whose person's account is gone:
 * no row of user, so never one that is closed or switched off.
 *
 * @return string SQL
 */
function pg_privacy_own_talks_gone_sql()
{
    return "ws_channels.kind = 'assistant' AND ws_channels.created_by > 0 AND NOT EXISTS (SELECT 1 FROM user u WHERE u.user_id = ws_channels.created_by)";
}

/**
 * Loads what reads and deletes a talk.
 *
 * @return bool false where the site has no talk
 */
function _pg_privacy_own_talks_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

    if (!pg_user_ws_load() || !pg_schema_has('ws_channels', 'assistant') || !pg_schema_has('ws_channel_eras')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversation_delete.php');

    return true;
}

/**
 * Counts the conversations of these accounts, and deletes them whole when
 * the account goes.
 *
 * @param array $user_ids
 * @param bool  $apply
 * @return int how many conversations
 */
function pg_privacy_own_talks_erase(array $user_ids, $apply)
{
    $user_ids = array_filter(array_unique(array_map('intval', $user_ids)), function ($id) { return $id > 0; });

    if (!$user_ids || !_pg_privacy_own_talks_load()) {
        return 0;
    }

    $count = 0;

    foreach ($user_ids as $user_id) {
        $count += ws_conversation_delete_count(array('id' => $user_id));

        if ($apply) {
            _pg_privacy_own_talks_delete((array) db_items("SELECT id, created_by, folder_id FROM ws_channels WHERE kind = 'assistant' AND created_by = '" . $user_id . "' ORDER BY id"));
        }
    }

    return $count;
}

/**
 * The erasure's entry: the changes applied from these conversations keep
 * their values and dates as the record of what was changed, without the
 * reason the assistant wrote, which can repeat what the person said; a
 * page proposal of the Studio keeps what it changed, without its summary.
 *
 * @param array $user_ids
 * @param bool  $apply
 * @return int how many conversations
 */
function pg_privacy_own_talks_erasure(array $user_ids, $apply)
{
    $in = implode(',', array_filter(array_map('intval', $user_ids), function ($id) { return $id > 0; }));

    // Before the talks go: a change is found by its talk.
    if ($apply && ($in !== '') && pg_schema_has('ws_channels', 'assistant')) {
        foreach (array('ws_ai_changes' => 'reason', 'design_proposals' => 'summary') as $table => $column) {
            if (pg_schema_has($table, $column)) {
                db("UPDATE " . $table . " SET " . $column . " = '' WHERE " . $column . " <> '' AND channel_id IN (SELECT id FROM ws_channels WHERE kind = 'assistant' AND created_by IN (" . $in . "))");
            }
        }
    }

    if ($apply && ($in !== '') && pg_schema_has('ws_ai_changes', 'snapshot')) {
        _pg_privacy_own_memory_changes_empty($in);
    }

    return pg_privacy_own_talks_erase($user_ids, $apply);
}

/**
 * Empties the change records of what an assistant wrote, or proposed to
 * write, into these people's own memory: the memory goes with the erasure,
 * and its words stand there too. One that waits is dismissed; one being
 * written at this moment is left to its writer.
 *
 * @param string $in user ids, for SQL
 */
function _pg_privacy_own_memory_changes_empty($in)
{
    $ids = array();

    foreach ((array) db_items("SELECT id, fields, snapshot FROM ws_ai_changes WHERE record_type = 'memory_record' AND requested_by IN (" . $in . ") AND fields <> '[]'") as $row) {
        $kept = (array) json_decode((string) $row['snapshot'], true);
        $memory = array_column((array) json_decode((string) $row['fields'], true), 'to', 'name')['memory'] ?? '';

        if (((int) ($kept['user_id'] ?? 0) > 0) || ($memory === 'mine')) {
            $ids[] = (int) $row['id'];
        }
    }

    foreach (array_chunk($ids, 500) as $some) {
        $of = "id IN (" . implode(',', $some) . ")";
        db("UPDATE ws_ai_changes SET status = 'dismissed', decided_at = '" . time() . "' WHERE " . $of . " AND status = 'pending'");
        db("UPDATE ws_ai_changes SET fields = '[]', snapshot = NULL, reason = '', error = '' WHERE " . $of . " AND status <> 'applying'");
    }
}

/**
 * Deletes talks with their lines, and their folders as a note's: a file that
 * something else uses stays.
 *
 * @param array[] $talks id, created_by, folder_id
 */
function _pg_privacy_own_talks_delete(array $talks)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_notes.php');

    foreach ($talks as $talk) {
        $folder = (int) $talk['folder_id'];
        ws_conversation_delete_talk($talk);

        if (($folder > 0) && !db_value("SELECT 1 FROM ws_channels WHERE folder_id = '" . $folder . "' LIMIT 1")) {
            _pg_privacy_own_note_files_delete(_pg_privacy_own_note_folders($folder), lang('Files of deleted conversations'));
        }
    }
}

/**
 * The job's pass: the talks left by accounts deleted before their talks went
 * with them, and by a deletion that was cut short; a few a run.
 *
 * @return int how many talks went
 */
function pg_privacy_own_talks_sweep()
{
    if (!pg_schema_has('ws_channels', 'assistant')) {
        return 0;
    }

    $talks = (array) db_items("SELECT id, created_by, folder_id FROM ws_channels WHERE " . pg_privacy_own_talks_gone_sql() . " ORDER BY id LIMIT " . PG_PRIVACY_TALKS_SWEEP);

    if (!$talks || !_pg_privacy_own_talks_load()) {
        return 0;
    }

    _pg_privacy_own_talks_delete($talks);

    log_activity(lang(array('string' => 'general job deleted {var:1} conversation space(s) with an assistant of deleted accounts', 'vars' => count($talks))), 'UNKNOWN');

    return count($talks);
}

/**
 * The conversations for the export: number, dates and how many lines; for
 * the accounts that read the file themselves the name, the person's words
 * and the answers too.
 *
 * @param array $user_ids
 * @param int[] $readers  pg_privacy_own_memory_readers()
 * @return array rows, truncated
 */
function pg_privacy_own_talks_export(array $user_ids, array $readers)
{
    $user_ids = array_filter(array_map('intval', $user_ids), function ($id) { return $id > 0; });

    if (!$user_ids || !_pg_privacy_own_talks_load()) {
        return array('rows' => array(), 'truncated' => false);
    }

    $talks = array_column((array) db_items("SELECT id, assistant, created_by, created_at, era_floor FROM ws_channels WHERE kind = 'assistant' AND created_by IN (" . implode(',', $user_ids) . ") ORDER BY id"), null, 'id');
    $read = $talks ? _pg_privacy_export_select("SELECT id, channel_id, title, first_message_id, last_message_id, started_at, ended_at FROM ws_channel_eras
        WHERE channel_id IN (" . implode(',', array_keys($talks)) . ") ORDER BY id", $talks) : array('rows' => array(), 'truncated' => false);
    $rows = array();

    // The conversations of now stand last.
    foreach ($talks as $id => $talk) {
        $read['rows'][] = array('id' => 0, 'channel_id' => $id, 'title' => '', 'first_message_id' => (int) $talk['era_floor'] + 1, 'last_message_id' => 4294967295, 'started_at' => 0, 'ended_at' => 0);
    }

    foreach ($read['rows'] as $row) {
        $talk = $talks[(int) $row['channel_id']];
        $of = "channel_id = '" . (int) $row['channel_id'] . "' AND id >= '" . (int) $row['first_message_id'] . "' AND id <= '" . (int) $row['last_message_id'] . "' AND deleted_at = 0 AND sender_kind <> 'system'";
        $has = db_item("SELECT COUNT(*) AS n, MIN(created_at) AS began, MAX(created_at) AS ended FROM ws_messages WHERE " . $of);

        if ((int) ($has['n'] ?? 0) === 0) {
            continue;
        }

        $rows[] = array(
            'record'     => 'conversation',
            'id'         => (int) $row['id'],
            'started_at' => (int) $has['began'],
            'ended_at'   => (int) $has['ended'],
            'lines'      => (int) $has['n'],
        ) + (in_array((int) $talk['created_by'], $readers, true) ? array(
            'assistant'  => ws_talk_assistant_name($talk['assistant']),
            'name'       => (string) $row['title'],
            'text'       => _pg_privacy_own_talks_text((int) $talk['created_by'], $of, ws_talk_assistant_name($talk['assistant'])),
        ) : array());
    }

    return array('rows' => $rows, 'truncated' => $read['truncated']);
}

/**
 * The lines of a conversation as text, each under who wrote it and when; a
 * record tagged in one reads as a word of its kind.
 *
 * @param int    $user_id
 * @param string $of        the rows of ws_messages, SQL
 * @param string $assistant its name
 * @return string
 */
function _pg_privacy_own_talks_text($user_id, $of, $assistant)
{
    $viewer = array('id' => $user_id, 'role' => 3, 'member' => true);
    $rows = (array) db_items("SELECT sender_kind, body, file_name, created_at FROM ws_messages WHERE " . $of . " ORDER BY id");
    $tokens = $rows ? call_user_func_array('array_merge', array_map(function ($row) { return ws_tokens((string) $row['body']); }, $rows)) : array();
    $people = array_filter($tokens, function ($token) { return (string) ($token['sigil'] ?? '') !== '#'; });
    $refs = ws_plain_refs_neutral($tokens) + ($people ? ws_refs_resolve($viewer, $people) : array());

    return implode("\n\n", array_map(function ($row) use ($viewer, $refs, $assistant) {
        $file = ((string) $row['file_name'] !== '') ? ' [' . $row['file_name'] . ']' : '';

        return (($row['sender_kind'] === 'user') ? lang('You') : $assistant) . ', ' . pg_short_time_text((int) $row['created_at'], 'date') . ' ' . pg_short_time_text((int) $row['created_at'], 'time') . ":\n"
            . trim(ws_plain_text($viewer, (string) $row['body'], $refs) . $file);
    }, $rows));
}

/**
 * The line an export carries that lists conversations without what they
 * say, on the screen, in the JSON file and in the PDF summary.
 *
 * @param array $rows the export's Workspace rows
 * @return string '' when it lists none that way
 */
function pg_privacy_own_talks_line(array $rows)
{
    foreach ($rows as $row) {
        if ((($row['record'] ?? '') === 'conversation') && !isset($row['text'])) {
            return lang('Own conversations with assistants are listed here by number, dates and line count only, as nobody else may read them. The names and texts are in the file the person downloads by the link of an answered request sent to their account\'s e-mail address.');
        }
    }

    return '';
}
