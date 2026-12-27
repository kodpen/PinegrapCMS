<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Memory screen (assets/js/workspace_memory.js) reads
 * and saves: its tabs General, This channel and Mine, the rows of the tab
 * that is open with who wrote each last, and a save that notices a record
 * changed meanwhile. Who may read and write is channel_memory.php's gate
 * alone. Loaded by the ws_memory_ cases of actions.php, nowhere else.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Seconds a record an assistant wrote carries the mark "New". */
define('WS_MEMORY_PANEL_NEW', 604800);

/**
 * The tabs the Memory screen shows this person, in their order. A channel a
 * guest reads shows its own memory alone (ws_memory_guests_read()): the
 * other two open from the Workspace list.
 *
 * @param array      $viewer
 * @param array|null $channel the channel the screen was opened from
 * @return string[] general | channel | person
 */
function ws_memory_panel_tabs($viewer, $channel)
{
    if ($channel && ws_memory_guests_read($channel)) {
        return array('channel');
    }

    $tabs = array();

    if (ws_memory_general_reach($viewer, false)) {
        $tabs[] = 'general';
    }

    if ($channel) {
        $tabs[] = 'channel';
    }

    if (ws_memory_person_ready() && ws_memory_person_is($viewer, $viewer['id'] ?? 0)) {
        $tabs[] = 'person';
    }

    return $tabs;
}

/**
 * An assistant as written_via names it: its name and its mark, the shape
 * avatar() of workspace.js draws. Pure but for lang().
 *
 * @param string $via pinegrap_ai | claude | model, '' for none
 * @return array|null name, avatar, ai
 */
function ws_memory_panel_assistant($via)
{
    if ((string) $via === '') {
        return null;
    }

    $ai = ($via === 'pinegrap_ai');

    return array(
        'name'   => $ai ? 'Pinegrap AI' : (($via === 'claude') ? 'Claude' : lang('AI assistant')),
        'avatar' => PATH . SOFTWARE_DIRECTORY . '/assets/images/' . ($ai ? 'pinegrap-ai-static.svg' : 'ws-assistant.svg'),
        'ai'     => $ai,
    );
}

/**
 * Whether a record carries the mark "New": an assistant wrote it last,
 * within WS_MEMORY_PANEL_NEW seconds. Pure.
 *
 * @param bool $assistant  an assistant wrote it last
 * @param int  $updated_at
 * @param int  $now
 * @return bool
 */
function ws_memory_panel_new($assistant, $updated_at, $now)
{
    return $assistant && ((int) $updated_at > (int) $now - WS_MEMORY_PANEL_NEW);
}

/**
 * What a record stood at when a drawer opened it: another value at the save
 * says somebody changed it meanwhile. Its content is in it beside the time,
 * which counts in whole seconds. Pure.
 *
 * @param array $row ws_channel_memory
 * @return string
 */
function ws_memory_panel_version($row)
{
    $parts = array();

    foreach (array('title', 'project', 'text', 'tags', 'pinned', 'expires_at', 'updated_at') as $key) {
        $parts[] = (string) ($row[$key] ?? '');
    }

    return sha1(json_encode($parts, JSON_PARTIAL_OUTPUT_ON_ERROR));
}

/**
 * A record as the Memory screen takes it: ws_memory_present() with the
 * row's line, who wrote it last as a face, the assistant it was written
 * through, "New" and the version its drawer saves over.
 *
 * @param array    $row   ws_channel_memory
 * @param string[] $terms ws_memory_search_terms(), none for no search
 * @return array
 */
function ws_memory_panel_entry($row, $terms = array())
{
    $id = (int) $row['updated_by_id'];
    $app = ((string) $row['updated_by_kind'] === 'app');
    $who = ($id > 0) ? ($app ? ws_app_sender($id) : (ws_people(array($id))[$id] ?? array())) : array();
    $via = ws_memory_panel_assistant($row['written_via'] ?? '');
    $face = array_intersect_key($who, array_flip(array('name', 'avatar', 'avatar_kind', 'tone', 'initials', 'ai')));

    // A picture of letters is drawn from initials and tone: left out, a
    // long list weighs a quarter less.
    if (strpos((string) ($face['avatar'] ?? ''), 'data:') === 0) {
        unset($face['avatar']);
    }

    return ws_memory_present($row) + array(
        'kind'       => ws_memory_kind($row),
        'first_line' => ws_memory_panel_line($row['text'], $terms),
        'writer'     => array('app' => $app) + $face,
        'via'        => $via,
        'new'        => ws_memory_panel_new($via || !empty($who['claude']) || !empty($who['ai']), $row['updated_at'], time()),
        'version'    => ws_memory_panel_version($row),
    );
}

/**
 * The records of one tab under their project headings (ws_memory_groups()).
 * With a search only the records holding every word, the expired ones too,
 * WS_MEMORY_PANEL_SEARCH at most.
 *
 * @param array    $viewer
 * @param array    $place    a channel row, ws_memory_general_channel() or
 *                           ws_memory_person_place()
 * @param bool     $can_move its records move to the general memory
 * @param string[] $terms    ws_memory_search_terms(), none for every record
 * @return array key, can_post, read_only (why the viewer only reads, ''
 *               when they write), can_move, count, more (a search found more
 *               than it shows), groups
 */
function ws_memory_panel_part($viewer, $place, $can_move, $terms = array())
{
    $kind = ws_memory_kind($place, 'id');
    $user_id = ($kind === 'person') ? (int) $place['user_id'] : 0;
    $more = false;

    if ($terms) {
        $page = ws_memory_search_page($place['id'], $terms, array('expired' => true, 'limit' => WS_MEMORY_PANEL_SEARCH, 'user_id' => $user_id));
        $rows = $page['rows'];
        $more = $page['more'];
    } else {
        $rows = ws_memory_rows($place['id'], true, $user_id);
    }

    // Everybody named in the rows in one read.
    $people = array();

    foreach ($rows as $row) {
        foreach (array('author', 'updated_by') as $who) {
            if ((string) $row[$who . '_kind'] !== 'app') {
                $people[] = (int) $row[$who . '_id'];
            }
        }
    }

    ws_people(array_unique($people));

    $entries = array();

    foreach ($rows as $row) {
        $entries[] = ws_memory_panel_entry($row, $terms);
    }

    $can_post = ws_memory_can_write($viewer, $place);

    return array(
        'key'       => $kind,
        'can_post'  => $can_post,
        'read_only' => $can_post ? '' : ws_memory_write_refusal($kind),
        'can_move'  => (bool) $can_move,
        'count'     => count($entries),
        'more'      => $more,
        'groups'    => ws_memory_groups($entries),
    );
}

/**
 * ws_memory_list: the tab asked for (general=1, mine=1, else the channel's)
 * and the tabs beside it. channel_id goes along on every tab of a screen
 * opened from a channel; search=<words> keeps the records holding every word.
 *
 * @param array $viewer
 * @param array $request
 * @return array
 */
function ws_memory_panel_list($viewer, $request)
{
    $place = ws_memory_action_channel($viewer, $request);

    if (!is_array($place)) {
        return ws_action_error($place);
    }

    $channel = null;

    if ((int) ($request['channel_id'] ?? 0) > 0) {
        $channel = ws_action_channel($viewer, $request);
        $channel = is_array($channel) ? $channel : null;
    }

    $terms = ws_memory_search_terms($request['search'] ?? '');
    $move = (ws_memory_kind($place, 'id') === 'channel') && ws_agent_channel_is($place) && ws_memory_can_write($viewer, ws_memory_general_channel());

    $part = ws_memory_panel_part($viewer, $place, $move, $terms);

    // "Use my memory" stands at the end of the tab Mine's first line.
    if ($part['key'] === 'person') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_my_memory.php');
        $part['use'] = ws_my_memory_ready($viewer) ? ws_memory_person_on($viewer['id']) : null;
    }

    return ws_action_ok(array(
        'tabs'   => ws_memory_panel_tabs($viewer, $channel),
        'part'   => $part,
        'search' => (bool) $terms,
    ));
}

/**
 * ws_memory_save: a new record, or one changed. version is what the drawer
 * opened: a record changed since then is not written over but answered with
 * (code memory_changed, entry), and one no longer in this memory answers memory_gone, with
 * no word on whether it is elsewhere.
 *
 * @param array $viewer
 * @param array $request
 * @return array
 */
function ws_memory_panel_save($viewer, $request)
{
    $place = ws_memory_action_channel($viewer, $request);

    if (!is_array($place)) {
        return ws_action_error($place);
    }

    if (!ws_memory_can_write($viewer, $place)) {
        return ws_action_error(ws_memory_write_refusal(ws_memory_kind($place, 'id')));
    }

    $id = (int) ($request['id'] ?? 0);

    if ($id <= 0) {
        return ws_memory_panel_write($viewer, $place, $request, null);
    }

    // Two saves of one record are read and written one after the other, or
    // both would find it unchanged. GET_LOCK names belong to the whole
    // database server, hence the database.
    $lock = "CONCAT('pg_ws_memory_', MD5(CONCAT(DATABASE(), ':', " . $id . ")))";
    db_value("SELECT GET_LOCK(" . $lock . ", 5)");

    $current = ws_memory_row($id);

    if (!$current || !ws_memory_in_place($current, $place)) {
        $answer = ws_action_error(lang('This record is no longer in this memory. What you typed is still here: save again to keep it as a new record.')) + array('code' => 'memory_gone');
    } else {
        $answer = ws_memory_panel_write($viewer, $place, $request, $current);
    }

    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    return $answer;
}

/**
 * The checked write of ws_memory_panel_save().
 *
 * @param array      $viewer
 * @param array      $place
 * @param array      $request title, text, tags, project, pinned, expires, expires_kept, version
 * @param array|null $current the record changed, null for a new one
 * @return array
 */
function ws_memory_panel_write($viewer, $place, $request, $current)
{
    // The expiry comes as the date field's day, kept to its end; a day left
    // as it was keeps the stored moment.
    $expires = trim((string) ($request['expires'] ?? ''));
    $input = array(
        'title'      => (string) ($request['title'] ?? ''),
        'text'       => (string) ($request['text'] ?? ''),
        'tags'       => (string) ($request['tags'] ?? ''),
        'pinned'     => !empty($request['pinned']),
        'expires_at' => ws_memory_panel_expiry($expires, !empty($request['expires_kept']), $current),
    );

    if (array_key_exists('project', $request)) {
        $input['project'] = (string) $request['project'];
    }

    $check = ws_memory_check($viewer, $place, $input, $current);

    if (!$check['ok']) {
        return ws_action_error($check['error'], $check['field']);
    }

    if ($current && isset($request['version']) && ((string) $request['version'] !== ws_memory_panel_version($current))
        && !ws_memory_unchanged($current, $check['values'], ws_memory_project_ready())) {
        $entry = ws_memory_panel_entry($current);

        return ws_action_error(lang(array(
            'string' => '{var:1} changed this record while you had it open. What you typed is still here: look at it and save again.',
            'vars'   => ($entry['updated_by']['name'] !== '') ? $entry['updated_by']['name'] : lang('Somebody'),
        ))) + array('code' => 'memory_changed', 'entry' => $entry);
    }

    $id = ws_memory_save($place['id'], $check['values'], 'user', $viewer['id'], $current);
    $row = ws_memory_row($id);

    return $row ? ws_action_ok(array('entry' => ws_memory_panel_entry($row))) : ws_action_error(lang('The record could not be saved.'));
}
