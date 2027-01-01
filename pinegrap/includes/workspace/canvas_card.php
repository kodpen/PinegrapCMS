<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the joined card of a canvas with two parts (a drawing and a
 * live page, canvas_parts.php): what the conversation's payload carries for
 * it (file.joined), the one list of versions over both parts, and a chosen
 * version of a part put back as the newest one.
 *
 * The card itself is drawn by assets/js/workspace_page_card.js (joined());
 * the page part keeps the page card's frame, bridge and first-write
 * question, read through the page part's file.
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
 * The versions of both parts as the card's drawer lists them: newest
 * first, each with its part, number, how it was made, by whom and when,
 * and whether it is the part's newest. Pure.
 *
 * @param array[] $parts part => file_versions rows oldest first (version_no,
 *                       source, user_id, created_at, and for an agent's
 *                       version its maker as by, the handle, or as app the
 *                       application a person's connection is)
 * @return array[] part, version, source, by, person, app, user_id, created_at, current
 */
function ws_canvas_card_versions($parts)
{
    $list = array();

    foreach ($parts as $part => $rows) {
        $rows = array_values((array) $rows);
        $last = count($rows) - 1;

        foreach ($rows as $i => $row) {
            $list[] = array(
                'part'       => (string) $part,
                'version'    => (int) $row['version_no'],
                'source'     => (string) $row['source'],
                'by'         => (string) ($row['by'] ?? ''),
                // The person an OAuth connection drew it for.
                'person'     => !empty($row['by_person']) ? ws_person_name((int) $row['user_id']) : '',
                'app'        => (string) ($row['app'] ?? ''),
                'user_id'    => (int) $row['user_id'],
                'created_at' => (int) $row['created_at'],
                'current'    => ($i === $last),
            );
        }
    }

    // Newest first; versions of one second keep their part's order.
    usort($list, function ($a, $b) {
        if ($a['created_at'] !== $b['created_at']) {
            return ($a['created_at'] > $b['created_at']) ? -1 : 1;
        }

        if ($a['part'] !== $b['part']) {
            return strcmp($a['part'], $b['part']);
        }

        return ($a['version'] === $b['version']) ? 0 : (($a['version'] > $b['version']) ? -1 : 1);
    });

    return $list;
}

/**
 * What the versions list takes of several drawings' versions, in one query:
 * each with its agent's handle, never the documents.
 *
 * @param int[] $file_ids
 * @return array file id => rows oldest first (version_no, source, user_id, created_at, by)
 */
function ws_canvas_card_drawing_rows_map($file_ids)
{
    pg_picture_load();

    $ids = array_unique(array_filter(array_map('intval', (array) $file_ids), function ($id) {
        return $id > 0;
    }));
    $map = array();

    if (!$ids || !pg_file_versions_ready()) {
        return $map;
    }

    foreach ((array) db_items("SELECT file_id, version_no, source, user_id, created_at,
            IF(source = 'agent', SUBSTRING(doc_json, LOCATE('\"by\":{', doc_json), 300), '') AS by_part
        FROM file_versions WHERE file_id IN (" . implode(',', $ids) . ") ORDER BY file_id, version_no") as $row) {
        $map[(int) $row['file_id']][] = array(
            'version_no' => $row['version_no'],
            'source'     => $row['source'],
            'user_id'    => $row['user_id'],
            'created_at' => $row['created_at'],
            'by'         => ws_canvas_by_handle((string) $row['by_part']),
            'by_person'  => ws_canvas_by_person((string) $row['by_part']),
            'app'        => ws_canvas_by_app((string) $row['by_part']),
        );
    }

    return $map;
}

/**
 * The version rows of a page with each version's maker. Pure but for the
 * application's name.
 *
 * @param array[] $rows ws_page_versions()
 * @return array[]
 */
function ws_canvas_card_page_rows($rows)
{
    foreach ($rows as $i => $row) {
        $by = ws_page_version_by($row['doc_json'] ?? '');
        $rows[$i]['by'] = $by ? $by['handle'] : '';
        $rows[$i]['app'] = $by ? '' : ws_page_version_app($row['doc_json'] ?? '');
        $rows[$i]['by_person'] = ($rows[$i]['app'] !== '');
    }

    return $rows;
}

/**
 * What the cards of live pages and joined canvases on a page of messages
 * are drawn from, one query a kind: the pages' versions, the drawings'
 * versions, the tables bound to them and those tables with their shares.
 * Rows alone: what of them this reader may see is asked by each card
 * (ws_canvas_tables_card()). A drawing's own document stays unread here, as
 * one may be megabytes.
 *
 * @param array $viewer
 * @param array $files  message id => file id, of the messages whose file is an .html
 * @param array $joined message id => file id, of the messages with a part row
 * @param array $parts  ws_canvas_part_rows_map()
 * @return array pages, drawings (file id => versions), bindings (message id
 *               => rows), tables, shares (ws_wtables_with_shares())
 */
function ws_canvas_cards_read($viewer, $files, $joined, $parts)
{
    $page_ids = array_values($files + $joined);
    $drawing_ids = array_values($joined);

    foreach ($joined as $id => $file_id) {
        $page_ids[] = (int) ($parts[$id]['page'] ?? 0);
        $drawing_ids[] = (int) ($parts[$id]['drawing'] ?? 0);
    }

    $pages = ws_page_versions_map($page_ids);
    $bindings = function_exists('ws_canvas_tables_map') ? ws_canvas_tables_map(array_keys($files + $joined)) : array();

    return array(
        'pages'    => $pages,
        'drawings' => ws_canvas_card_drawing_rows_map(array_diff($drawing_ids, array_keys($pages))),
        'bindings' => $bindings,
    ) + ($bindings ? ws_wtables_with_shares($viewer, array_column(array_merge(...array_values($bindings)), 'table_id')) : array('tables' => array(), 'shares' => array()));
}

/**
 * What the payload carries for a canvas with two parts, or null for a
 * canvas with one (its own card stays): the drawing's picture and state,
 * the page card's state read from the page part, the versions over both,
 * and which part's versions this reader may put back.
 *
 * @param array      $message  ws_messages row
 * @param bool       $can_post may the reader write in the channel
 * @param bool       $can_edit may the reader edit the message
 * @param array      $viewer
 * @param array|null $read     ws_message_files_read() of the page the message
 *                             is on; null reads for this one message
 * @return array|null
 */
function ws_canvas_joined_card($message, $can_post, $can_edit, $viewer, $read = null)
{
    if (!isset($read['cards'])) {
        $read = ws_message_files_read(array($message), $viewer);
    }

    $parts = $read['canvas_parts'][(int) $message['id']] ?? array();

    if (!$parts) {
        return null;
    }

    $own = (int) $message['file_id'];
    $names = $read['file_names'];
    $kind = isset($read['cards']['pages'][$own]) ? 'page' : (ws_canvas_open_doc($own, (string) ($names[$own] ?? '')) ? 'drawing' : '');
    $drawing_id = ws_canvas_part_file_pick('drawing', $own, $kind, $parts);
    $page_id = ws_canvas_part_file_pick('page', $own, $kind, $parts);
    $page = ($page_id > 0) ? ws_page_card((int) $message['id'], $page_id, $can_post, $viewer, $read['cards']) : null;
    $stored = (string) ($names[$drawing_id] ?? '');
    $state = ($stored !== '') ? ($read['canvas_states'][$drawing_id] ?? null) : null;

    if (!$page || !$state) {
        return null;
    }

    return array(
        'name'     => (string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', (string) $message['file_name']),
        'drawing'  => array(
            'url'     => ws_canvas_picture_url(PATH . encode_url_path($stored), $state),
            'version' => (int) $state['version_no'],
            // The version a browser draws and posts, 0 for none.
            'pending' => (($state['pending'] || $state['server']) && $can_post) ? (int) $state['version_no'] : 0,
            // A data layer in it: drawn again from the reader's rows.
            'data'    => !empty($state['data']),
            // A list of scenes in it: the pill and Present on this part.
            'scenes'  => !empty($state['scenes']),
        ),
        'page'     => $page,
        'versions' => ws_canvas_card_versions(array(
            'drawing' => $read['cards']['drawings'][$drawing_id] ?? array(),
            'page'    => ws_canvas_card_page_rows($read['cards']['pages'][$page_id] ?? array()),
        )),
        'can_restore' => ws_canvas_restore_parts((string) $message['sender_kind'], $can_post, $can_edit),
    );
}

/**
 * Who may put an earlier version of a canvas's part back, the one rule of
 * the panel and the API: in an application's message whoever may write in
 * the channel, in any other whoever may edit that part. Each part is asked
 * for itself, whatever stands beside it. Pure.
 *
 * @param string $sender_kind the message's sender kind
 * @param bool   $can_post    may the caller write in the channel
 * @param bool   $can_edit    may the caller edit this part
 * @return bool
 */
function ws_canvas_restore_may($sender_kind, $can_post, $can_edit)
{
    return $can_post && (((string) $sender_kind === 'app') || $can_edit);
}

/**
 * ws_canvas_restore_may() for a reader of the panel, part by part. The
 * drawing is edited by whoever may edit the message; the page by whoever may
 * write in the channel, as its Undo (ws_page_undo()). Pure.
 *
 * @param string $sender_kind the message's sender kind
 * @param bool   $can_post    may the reader write in the channel
 * @param bool   $can_edit    may the reader edit the message
 * @return array drawing, page
 */
function ws_canvas_restore_parts($sender_kind, $can_post, $can_edit)
{
    return array(
        'drawing' => ws_canvas_restore_may($sender_kind, $can_post, $can_edit),
        'page'    => ws_canvas_restore_may($sender_kind, $can_post, $can_post),
    );
}

/**
 * Whether a message's menu offers Versions, and of which part its drawer
 * may put one back; null for no entry. A canvas of two parts has it always, as its
 * card's foot does. A live page has it from its second version on for every
 * reader, whom View source shows each of them. A drawing alone shows
 * nothing but the way back, so it has it from its second version on for
 * whoever may take that way: on a person's message its writer, as Undo does,
 * on an application's whoever may write in the channel. Pure.
 *
 * @param array|null $drawing     ws_canvas_message_state() of the message's picture
 * @param array|null $page        ws_page_card()
 * @param array|null $joined      ws_canvas_joined_card()
 * @param string     $sender_kind the message's sender kind
 * @param bool       $can_post    may the reader write in the channel
 * @param bool       $can_edit    may the reader edit the message
 * @return array|null can_restore (drawing, page)
 */
function ws_canvas_versions_offer($drawing, $page, $joined, $sender_kind, $can_post, $can_edit)
{
    if ($joined) {
        return array('can_restore' => $joined['can_restore']);
    }

    $may = ws_canvas_restore_parts($sender_kind, $can_post, $can_edit);

    if ($page) {
        return ((int) ($page['versions'] ?? 0) > 1) ? array('can_restore' => $may) : null;
    }

    return ($may['drawing'] && ((int) ($drawing['version_no'] ?? 0) > 1)) ? array('can_restore' => $may) : null;
}

/**
 * The versions the drawer lists for a message whose menu offers them
 * (ws_canvas_versions_offer()), read when it is opened.
 *
 * @param array $viewer
 * @param array $message ws_messages row the reader may read
 * @return array|null versions, can_restore; null where the menu offers none
 */
function ws_canvas_versions_open($viewer, $message)
{
    $payload = ws_message_payloads($viewer, array($message));
    $file = $payload[0]['file'] ?? null;
    $offer = $file['canvas_versions'] ?? null;

    if (!$offer) {
        return null;
    }

    if (!empty($file['joined'])) {
        return array('versions' => $file['joined']['versions']) + $offer;
    }

    $file_id = (int) $message['file_id'];

    return array('versions' => ws_canvas_card_versions(!empty($file['page'])
        ? array('page' => ws_canvas_card_page_rows(ws_page_versions($file_id)))
        : array('drawing' => ws_canvas_card_drawing_rows_map(array($file_id))[$file_id] ?? array()))) + $offer;
}

/**
 * Puts a chosen version of a part back as its newest one, as a new version
 * (source restore), so every version stays. Only for whom
 * ws_canvas_restore_may() names; the newest version is already there. An
 * agent's restore of a drawing in a person's message is an edit: kept under
 * the agent, so the message names it with Undo, and its author is told.
 *
 * @param array  $viewer
 * @param array  $message    ws_messages row
 * @param string $part       drawing | page
 * @param int    $version    the version_no to put back
 * @param bool   $check_only make every check and write nothing (the API's dry run)
 * @param array|null $by     null for a person; for an application the agent it
 *                           edits the part as (id, kind, handle), an empty
 *                           array when it may not edit it
 * @return array ok, status (HTTP), error
 */
function ws_canvas_part_restore($viewer, $message, $part, $version, $check_only = false, $by = null)
{
    $refuse = function ($error, $status = 409) {
        return array('ok' => false, 'status' => $status, 'error' => $error);
    };

    $channel = ws_channel($message['channel_id']);

    if (!$channel || ((int) $message['deleted_at'] > 0) || !ws_can_post_channel($viewer, $channel)) {
        return $refuse(lang('You cannot write in this channel.'), 403);
    }

    $page = ($part === 'page');
    $mine = !$page && ($by === null) && ws_message_is_own($message, $viewer['id']);

    // A person changes the page as its Undo does: whoever may write here.
    $edit = $mine ? ws_message_edit_check($viewer, $message, (string) $message['body'])
        : array('ok' => !empty($by) || ($page && ($by === null)), 'error' => '');

    if (!ws_canvas_restore_may((string) $message['sender_kind'], true, $edit['ok'])) {
        if ($mine) {
            return $refuse($edit['error'], 403);
        }

        return $refuse($page
            ? lang('An application can put an earlier version of this page back only as an agent of the channel, or when the person who posted the page signed in to it.')
            : lang('Only the person who posted this drawing, or an agent of the channel with its own key, can put an earlier version of it back.'), 403);
    }

    $target = in_array($part, ws_canvas_part_names(), true) ? ws_canvas_part_message($message, $part) : null;
    $file_id = $target ? (int) $target['file_id'] : 0;
    $row = ($file_id > 0) ? db_item("SELECT * FROM file_versions WHERE file_id = '" . $file_id . "' AND version_no = '" . (int) $version . "' LIMIT 1") : null;

    pg_picture_load();

    $newest = ($file_id > 0) ? pg_file_versions_newest($file_id) : null;

    if (!$row || !$newest || !is_file(pg_file_versions_path($row))) {
        return $refuse(lang('That version could not be read.'), 404);
    }

    if ((int) $row['version_no'] === (int) $newest['version_no']) {
        return $refuse(lang('That is the version shown now.'));
    }

    $data = @file_get_contents(pg_file_versions_path($row));

    if (!is_string($data) || ($data === '')) {
        return $refuse(lang('That version could not be read.'), 500);
    }

    if ($part === 'page') {
        $by = ws_page_version_maker($row['doc_json'] ?? '');

        if ($check_only) {
            return array('ok' => true, 'status' => 200, 'error' => '');
        }

        return ws_page_write($target, $data, $by ?: array('id' => 0, 'kind' => 'ai', 'handle' => ''), (int) $viewer['id'], ws_page_version_libraries($row['doc_json'] ?? ''), 'restore')
            ? array('ok' => true, 'status' => 200, 'error' => '') : $refuse(lang('The file could not be saved.'), 500);
    }

    if (ws_canvas_doc_pending(json_decode((string) $row['doc_json'], true), $row['source'])) {
        return $refuse(lang('That version has no picture yet. Try again in a moment.'));
    }

    $json = (string) $row['doc_json'];
    $as_edit = !empty($by) && ((string) $message['sender_kind'] === 'user');

    if ($as_edit) {
        $json = ws_canvas_restore_signed($json, (string) $row['source'], $by);

        // Without a document there is nothing that could name the agent.
        if ($json === '') {
            return $refuse(lang('That version could not be read.'));
        }
    }

    if ($check_only) {
        return array('ok' => true, 'status' => 200, 'error' => '');
    }

    // Written in the file directory, as the picture's take writes it.
    $name = basename((string) db_value("SELECT name FROM files WHERE id = '" . $file_id . "'"));
    $path = FILE_DIRECTORY_PATH . '/' . $name;

    if (!pg_image_editor_put($path, $data) || !pg_file_versions_add($file_id, $path, $json, $as_edit ? 'agent' : 'restore', (int) $viewer['id'], (int) $row['redacted'] === 1)) {
        return $refuse(lang('The file could not be saved.'), 500);
    }

    pg_file_versions_prune($file_id);
    db_q("UPDATE files SET size = ?, timestamp = " . pg_file_next_stamp_sql() . " WHERE id = ?", array(strlen($data), $file_id));

    if (function_exists('pg_file_cache_forget')) {
        pg_file_cache_forget($file_id);
    }

    ws_message_touch((int) $message['id']);

    if ($as_edit && ((int) $message['sender_id'] !== (int) $viewer['id'])) {
        ws_notify((int) $message['sender_id'], 'canvas_edited', array('channel_id' => (int) $message['channel_id'], 'message_id' => (int) $message['id'], 'actor_id' => 0));
    }

    return array('ok' => true, 'status' => 200, 'error' => '');
}

/**
 * A version's document signed by the agent that puts it back, '' when it
 * has none that can be kept. A mark of a picture not drawn yet stays only
 * where it held: a person's save may have carried one along.
 *
 * @param string $json   the version's doc_json
 * @param string $source the version's source
 * @param array  $agent  id, kind, handle
 * @return string
 */
function ws_canvas_restore_signed($json, $source, $agent)
{
    $doc = json_decode($json);

    if (!is_object($doc)) {
        return '';
    }

    if (ws_canvas_doc_mark($doc, $source) === '') {
        unset($doc->picture);
    }

    // The document's last member, where the card reads it (canvas.php).
    unset($doc->by);
    $doc->by = (object) $agent;

    return pg_image_editor_canvas_doc_json($doc);
}
