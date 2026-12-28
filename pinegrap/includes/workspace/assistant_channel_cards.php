<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an assistant makes in a channel, a discussion or a
 * direct message: a picture (draw_picture), a video of a canvas
 * (make_video) and a document (write_document), as in a person's talk.
 *
 * A picture and a video are saved in the channel's own folder, with the
 * upload right of the person who asked (ws_upload_check()); a document
 * stays in the request's work file. The answer carries the talk's cards
 * (assistant_talk_picture.php, assistant_talk_results.php) for everybody
 * who may read the channel, and each reader gets the buttons they may
 * press: "Edit in Artifact Canvas" follows their right on the file,
 * "Draw again" is the asker's alone. What this server cannot draw is drawn
 * by an open panel tab of the asker (assistant_talk_pieces.php).
 *
 * Files only: no table or column.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most characters read_channel gives of the newest document. */
if (!defined('WS_AI_MADE_TOLD_MAX')) {
    define('WS_AI_MADE_TOLD_MAX', 8000);
}

/**
 * Where a request may draw a picture, make a video or write a document: a
 * person's talk, a channel, a discussion or a direct message, or a task. A
 * note's is made as the asker's talk's (ws_ai_note_made_run()); a flow's
 * job, a page's request and an MCP server's answer have no place for the
 * cards. Pure but for ws_channel().
 *
 * @param array      $row     ws_ai_requests row
 * @param array|null $channel its channel, when it is at hand
 * @return string talk, channel, task or ''
 */
function ws_ai_made_window($row, $channel = null)
{
    if ((int) ($row['task_id'] ?? 0) > 0) {
        foreach (array('note_id', 'page_id', 'assist_job_id', 'mcp_server_id') as $other) {
            if ((int) ($row[$other] ?? 0) > 0) {
                return '';
            }
        }

        return 'task';
    }

    $channel = is_array($channel) ? $channel : (((int) ($row['channel_id'] ?? 0) > 0) ? ws_channel((int) $row['channel_id']) : null);

    if (!is_array($channel)) {
        return '';
    }

    if (ws_channel_is_assistant_talk($channel)) {
        return 'talk';
    }

    foreach (array('note_id', 'page_id', 'assist_job_id', 'mcp_server_id') as $other) {
        if ((int) ($row[$other] ?? 0) > 0) {
            return '';
        }
    }

    return 'channel';
}

/**
 * Whether something made for this request may be drawn from a file: only
 * from one the request's answer may tell of (ws_files_opened()).
 *
 * @param array $asker   ws_ai_viewer() of the person who asked
 * @param array $row     ws_ai_requests
 * @param int   $file_id
 * @return bool
 */
function ws_ai_made_from_open($asker, $row, $file_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_readers.php');

    return in_array((int) $file_id, ws_file_ids_opened(ws_ai_asker($row, $asker), array((int) $file_id)), true);
}

/**
 * The tools a channel's or a task's request makes things with. Unlike a pin or a post
 * they need no word of the asking message: what they make stands under the
 * answer.
 *
 * @param callable $tool   ws_ai_tools()'s maker
 * @param string   $window channel | task
 * @return array[]
 */
function ws_ai_made_tools($tool, $window = 'channel')
{
    $tools = array();
    $picture = ws_talk_picture_tool($tool, $window);

    if ($picture) {
        $tools[] = $picture;
        $tools[] = ws_talk_video_tool($tool);
    }

    $tools[] = ws_talk_document_tool($tool);

    return $tools;
}

/**
 * The folder a channel's files are kept in; a discussion's is its channel's.
 *
 * @param array $channel
 * @return array id, name; 0 and '' when it has none yet
 */
function ws_ai_made_folder($channel)
{
    $parent = ws_thread_parent_channel($channel);
    $id = ws_channel_folder_id($parent ? $parent : $channel, 0, false);

    return array('id' => (int) $id, 'name' => ($id > 0) ? (string) db_value("SELECT folder_name FROM folder WHERE folder_id = '" . (int) $id . "'") : '');
}

/**
 * What the assistant is told of a file kept in a channel: where it lies,
 * for its answer to say.
 *
 * @param array $channel
 * @return string
 */
function ws_ai_made_told($channel)
{
    return ' It is saved in this channel\'s own folder in Files, "' . ws_ai_made_folder($channel)['name'] . '": say so in your answer.';
}

/**
 * What the assistant is told when the asker may add no file to the channel,
 * with what can be done instead.
 *
 * @param string $error ws_upload_check()'s sentence
 * @return string
 */
function ws_ai_made_refused($error)
{
    return (string) $error . ' Nothing was drawn or saved elsewhere. Tell the person so in your answer, and that they can ask you for a document here or for the same in their own talk with you.';
}

/* ---------------------------------------------------------------------------
   The cards under an answer
   ------------------------------------------------------------------------ */

/**
 * What a reader is told of a piece that is still to be drawn. Pure but for
 * lang().
 *
 * @param array  $piece way (server | tab), kind, done, count
 * @param bool   $mine  the reader asked for it
 * @param string $name  the asker's name; '' for a reader outside the team
 * @param bool   $task  asked on a task, not in a channel
 * @return string
 */
function ws_ai_made_waiting_text($piece, $mine, $name, $task = false)
{
    if ($name === '' && !$mine) {
        return lang('It is being drawn and appears here when it is done.');
    }

    if ((string) ($piece['way'] ?? '') === 'server') {
        return lang('The server is drawing the video; it appears here when it is done.');
    }

    if ($task) {
        return $mine ? lang('Your open tab draws it. Keep this page open: it appears here when it is done.')
            : lang(array('string' => 'It is drawn on {var:1}\'s screen and appears here when it is done. If {var:1} closed it, the drawing goes on when they open this task again, within a day.', 'vars' => array($name)));
    }

    if ($mine) {
        return lang('Your open tab draws it. Keep this channel open: it appears here when it is done.');
    }

    return lang(array('string' => 'It is drawn on {var:1}\'s screen and appears here when it is done. If {var:1} closed it, the drawing goes on when they open this channel again, within a day.', 'vars' => array($name)));
}

/**
 * The buttons a picture's or a video's card has for one reader, as its
 * addresses: '' is no button. A press goes to a screen that asks the right
 * again. Pure.
 *
 * @param array $card   ws_talk_picture_card() or ws_talk_video_card()
 * @param bool  $edits  the reader may edit the file (a video's: its canvas)
 * @param bool  $member the reader is of the team
 * @return array the card, its addresses the reader's
 */
function ws_ai_made_card_for($card, $edits, $member)
{
    // A channel's file is sent on by nobody: ws_library_file() refuses it.
    $card['send'] = '';

    if (isset($card['open'])) {
        $card['open'] = ($edits && $member) ? $card['open'] : $card['url'];

        return $card;
    }

    $card['edit'] = ($edits && $member) ? $card['edit'] : '';
    $card['no_edit'] = $member && !$edits;

    return $card;
}

/**
 * The words of the cards, for the scripts that draw them.
 *
 * @return array
 */
function ws_ai_made_words()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

    return array_intersect_key(pg_assistant_panel_words(), array_flip(array('edit_canvas', 'send_channel', 'draw_again', 'drawing', 'open', 'save_note',
        'doc_title', 'doc_channel', 'doc_note_line', 'doc_send_line', 'doc_saved', 'doc_sent', 'doc_open_note', 'doc_no_channel', 'download', 'download_pdf',
        'download_busy', 'download_done', 'download_failed', 'cancel', 'close', 'send', 'failed'))) + array(
        'no_edit'    => lang('Only somebody who may edit this file can open it in the Artifact Canvas.'),
        'again_done' => lang('Asked again. The new one comes as a new answer.'),
    );
}

/**
 * The script that draws the cards (the pg_assistant bundle). The panel's
 * header prints it only for a person who may use the assistants; whoever
 * may read a channel reads the cards of its answers, so its screen asks
 * for the script too. Nothing on a site no assistant was ever asked on.
 *
 * @return string
 */
function ws_ai_made_script()
{
    if (!ws_claude_schema_ready() || !db_value("SELECT id FROM ws_ai_requests LIMIT 1")) {
        return '';
    }

    return pg_js_bundle_tags_once('assets/js/pg_assistant.min.js');
}

/**
 * The pictures, videos and documents under the answers of a channel.
 *
 * @param array $viewer
 * @param int[] $message_ids the answers
 * @return array message id => id, channel, pictures, videos, documents,
 *               lines, looks (ws_look_row()), again, watch, member, words
 */
function ws_ai_made_map($viewer, $message_ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $message_ids)));
    $out = array();

    if (!$ids || !ws_claude_schema_ready()) {
        return $out;
    }

    foreach ((array) db_items("SELECT * FROM ws_ai_requests WHERE reply_message_id IN (" . implode(',', $ids) . ") ORDER BY id") as $row) {
        // A video that waits, with nothing made before it, is in the
        // person's list of pieces alone.
        $there = is_file(ws_talk_work_path((int) $row['id'])) || is_file(ws_talk_pieces_path((int) $row['requested_by']));
        $made = $there ? ws_ai_made_of($viewer, $row) : null;

        if ($made) {
            $out[(int) $row['reply_message_id']] = $made;
        }
    }

    return $out;
}

/**
 * What the answers among a channel's messages made, as an assistant that
 * reads the channel is told it: a picture and a video by name and file id,
 * a document by its title and words.
 *
 * @param array   $viewer
 * @param array[] $rows   ws_messages, the oldest first
 * @param int     $per    the most characters of a document
 * @param bool    $whole  the newest document up to WS_AI_MADE_TOLD_MAX
 * @return string[] message id => text
 */
function ws_ai_answers_made_told($viewer, $rows, $per, $whole)
{
    $answers = array_filter((array) $rows, function ($row) {
        return ((string) $row['sender_kind'] === 'app') && ((int) $row['deleted_at'] <= 0);
    });

    return $answers ? ws_ai_answers_made_lines(ws_ai_made_map($viewer, array_column($answers, 'id')), $per, $whole) : array();
}

/**
 * The lines of ws_ai_answers_made_told(). Pure.
 *
 * @param array $map   ws_ai_made_map()
 * @param int   $per
 * @param bool  $whole
 * @return string[] message id => text
 */
function ws_ai_answers_made_lines($map, $per, $whole)
{
    $out = array();
    krsort($map);

    foreach ($map as $id => $made) {
        $lines = array();

        foreach (array('pictures' => 'picture', 'videos' => 'video') as $list => $kind) {
            foreach ((array) ($made[$list] ?? array()) as $card) {
                $lines[] = '(it made the ' . $kind . ' ' . $card['name'] . ', file ' . (int) $card['file_id'] . (!empty($card['failed']) ? ', never drawn' : (!empty($card['pending']) ? ', still being drawn' : '')) . ')';
            }
        }

        foreach (array_reverse((array) ($made['documents'] ?? array())) as $card) {
            $most = $whole ? WS_AI_MADE_TOLD_MAX : (int) $per;
            $text = (string) $card['text'];
            $cut = mb_strlen($text) > $most;
            $lines[] = '(it wrote the document "' . $card['title'] . '":' . "\n" . ($cut ? rtrim(mb_substr($text, 0, $most)) . '…' : $text) . "\n"
                . '(end of the document' . (!$cut ? '' : ($whole ? ', cut here' : ', cut here: read_channel reads more of the newest one')) . '))';
            $whole = false;
        }

        if ($lines) {
            $out[(int) $id] = implode("\n", $lines);
        }
    }

    return $out;
}

/**
 * What became of the proposals under answers others read, as an assistant is
 * told it: how many wait, were applied, dismissed or failed. Without it a
 * card that waits and one that was turned down read the same. No value and
 * no record is named.
 *
 * @param string $by  message_id or request_id
 * @param int[]  $ids of the answers' messages, or of the requests
 * @return string[] id => line
 */
function ws_ai_answers_cards_told($by, $ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $ids)));
    $counts = array();

    if (!$ids || !in_array($by, array('message_id', 'request_id'), true)) {
        return array();
    }

    foreach (array('ws_ai_changes', 'ws_ai_drafts') as $table) {
        foreach ((array) db_items("SELECT " . $by . " AS answer, status, COUNT(*) AS cards FROM " . $table . "
            WHERE " . $by . " IN (" . implode(',', $ids) . ") GROUP BY " . $by . ", status") as $row) {
            $counts[(int) $row['answer']][(string) $row['status']] = ($counts[(int) $row['answer']][(string) $row['status']] ?? 0) + (int) $row['cards'];
        }
    }

    return array_filter(array_map('ws_ai_answer_cards_line', $counts));
}

/**
 * The line of ws_ai_answers_cards_told(). Pure.
 *
 * @param int[] $counts status => cards
 * @return string '' for none
 */
function ws_ai_answer_cards_line($counts)
{
    $said = array();

    foreach (array(
        'pending'   => 'still waiting for a person, nothing changed yet',
        'applying'  => 'being applied',
        'applied'   => 'applied',
        'accepted'  => 'made into a task',
        'dismissed' => 'dismissed, never applied',
        'stale'     => 'not applied, the record had changed',
        'failed'    => 'failed, not applied',
        'undone'    => 'applied and taken back since',
    ) as $status => $words) {
        if ((int) ($counts[$status] ?? 0) > 0) {
            $said[] = (int) $counts[$status] . ' ' . $words;
        }
    }

    return $said ? '(what it proposed, as it stands now: ' . implode('; ', $said) . ')' : '';
}

/**
 * One answer's cards as a reader sees them; on a task, a run's
 * (ws_task_delegation_detail()), for whoever may see the task.
 *
 * @param array $viewer
 * @param array $row    ws_ai_requests row with its answer
 * @return array|null null when nothing was made, or neither in a channel nor
 *                    on a task
 */
function ws_ai_made_of($viewer, $row)
{
    $file = ws_talk_work_file((int) $row['id']);
    $pieces = array_values(array_filter(ws_talk_pieces_read((int) $row['requested_by']), function ($piece) use ($row) {
        return ((int) ($piece['request'] ?? 0) === (int) $row['id']) && ((string) ($piece['state'] ?? '') === 'waiting') && !ws_talk_piece_expired($piece, time());
    }));

    $on_task = ((int) ($row['task_id'] ?? 0) > 0);
    // A video that was given up leaves its line; on a task a picture too,
    // which had no file yet.
    $given_up = array_filter((array) ($file['lines'] ?? array()), function ($line) use ($on_task) {
        return ws_ai_made_given_up($line, $on_task);
    });

    if (empty($file['pictures']) && empty($file['videos']) && empty($file['documents']) && empty($file['designs']) && empty($file['pages']) && empty($file['refused']) && empty($file['looks']) && !$pieces && !$given_up) {
        return null;
    }

    $channel = ws_channel((int) $row['channel_id']);

    if (!in_array(ws_ai_made_window($row, $channel), array('channel', 'task'), true)) {
        return null;
    }

    $task = $on_task ? ws_task((int) $row['task_id']) : null;

    if ($on_task && !$task) {
        return null;
    }

    $member = !empty($viewer['member']);
    $mine = $member && ((int) $row['requested_by'] === (int) $viewer['id']);
    $folder = $on_task ? array('id' => 0, 'name' => '') : ws_ai_made_folder($channel);
    $place = ($member && ($folder['name'] !== '')) ? ' · ' . lang(array('string' => 'Saved in the folder {var:1}', 'vars' => array($folder['name']))) : '';
    $people = ($mine || !$member) ? array() : ws_people(array((int) $row['requested_by']));
    $name = (string) ($people[(int) $row['requested_by']]['name'] ?? '');
    $files = $on_task ? ws_ai_task_made_files($viewer, $task, ws_ai_made_file_ids($file)) : ws_ai_made_files($viewer, $file, $folder['id']);
    $lies = function ($id) use ($files, $place) {
        return !empty($files[$id]['attached']) ? ' · ' . lang('Attached to the task') : $place;
    };
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $said = array();
    $lines = array();

    foreach ($pieces as $piece) {
        $text = ws_ai_made_waiting_text($piece, $mine, $name, $on_task);

        if (($piece['kind'] === 'picture') && ((int) $piece['file_id'] > 0)) {
            $said[(int) $piece['file_id']] = $text;
        } else {
            // On a task a canvas's card says the same words over it, so the
            // line names what it is about.
            $lines[] = ($on_task ? $piece['name'] . (($piece['kind'] === 'video') ? '.' . $piece['format'] : '') . ' · ' : '') . $text;
        }
    }

    $pictures = array();

    foreach ((array) ($file['pictures'] ?? array()) as $picture) {
        $id = (int) ($picture['file_id'] ?? 0);
        $card = isset($files[$id]) ? ws_talk_picture_card($picture, $files[$id]['name'], $base, PATH) : null;

        if ($card) {
            $card['failed'] = !empty($picture['failed']);
            $card['size'] = $card['failed'] ? ws_talk_work_label((string) $picture['failed'])
                : $card['width'] . ' × ' . $card['height'] . $lies($id);
            $card['said'] = $said[$id] ?? '';
            $pictures[] = ws_ai_made_card_for($card, $files[$id]['edits'], $member);
        }
    }

    $videos = array();

    foreach ((array) ($file['videos'] ?? array()) as $video) {
        $id = (int) ($video['file_id'] ?? 0);
        $source = $files[(int) ($video['source'] ?? 0)] ?? null;
        $card = isset($files[$id]) ? ws_talk_video_card($video, $files[$id]['name'], (bool) $source, $base, PATH) : null;

        if ($card) {
            $card['meta'] .= $lies($id);
            $videos[] = ws_ai_made_card_for($card, $source && $source['edits'], $member);
        }
    }

    foreach ($given_up as $line) {
        $lines[] = ws_talk_work_label((string) $line['tool']);
    }

    // What a task holds of the channel: its canvases, its live pages, and
    // the sentence of what could not be attached.
    $designs = array();
    $pages = array();

    if ($on_task) {
        $lines = array_merge($lines, array_values((array) ($file['refused'] ?? array())));

        foreach (ws_talk_design_cards(array(1 => $file))[1] ?? array() as $card) {
            $id = (int) $card['file_id'];

            if (isset($files[$id])) {
                $card['size'] .= $lies($id);
                $card['said'] = $said[$id] ?? '';
                $card['rows'] = ws_talk_design_reach($viewer, $id) ? $card['rows'] : array();
                $designs[] = ws_ai_made_card_for($card, $files[$id]['edits'], $member);
            }
        }

        $pages = ws_ai_task_made_pages($viewer, $file['pages'] ?? array());

        if (ws_ai_task_made_hidden($file, $files, count($pages))) {
            $lines[] = lang('Something made here stands in the task\'s channel, which you cannot read.');
        }
    }

    $documents = ws_talk_result_cards(array(1 => array('documents' => (array) ($file['documents'] ?? array()))))[1]['documents'];

    // The looks at what is still there for this reader (ai_look_rounds.php).
    $looks = ($member && !empty($file['looks'])) ? ws_ai_made_looks($file['looks'], (int) $row['channel_id'], $on_task ? array_keys($files) : null, !$on_task || $mine) : array();

    if (!$pictures && !$videos && !$documents && !$designs && !$pages && !$lines && !$looks) {
        return null;
    }

    $again = $mine && ($pictures || $videos);

    if ($on_task) {
        return array(
            'id'        => 0,
            'request'   => (int) $row['id'],
            'task'      => (int) $row['task_id'],
            'channel'   => 0,
            'pictures'  => $pictures,
            'videos'    => $videos,
            'designs'   => $designs,
            'documents' => $documents,
            'pages'     => $pages,
            'lines'     => $lines,
            'looks'     => $looks,
            'again'     => $again && ws_ai_task_made_again_open($viewer, $row, $task),
            'watch'     => $mine && (count($pieces) > 0),
            'waiting'   => count($pieces) > 0,
            'member'    => $member,
            'words'     => ws_ai_made_words(),
        );
    }

    return array(
        'id'        => (int) $row['reply_message_id'],
        'channel'   => (int) $row['channel_id'],
        'pictures'  => $pictures,
        'videos'    => $videos,
        'documents' => $documents,
        'lines'     => $lines,
        'looks'     => $looks,
        'again'     => $again && ws_can_post_channel($viewer, $channel),
        // The asker's screen draws what waits for it.
        'watch'     => $mine && (count($pieces) > 0),
        'member'    => $member,
        'words'     => ws_ai_made_words(),
    );
}

/**
 * What the looks of a request came to, of the canvases a reader may still
 * see: on a task the files they see, in a channel those of its messages.
 * The pages it proposed to change stand on the answer's own cards in a
 * channel; on a task only who asked is shown them.
 *
 * @param array      $looks
 * @param int        $channel_id
 * @param int[]|null $seen  the files a task's reader sees, null in a channel
 * @param bool       $pages the looks at pages too
 * @return array[] ws_look_row()'s
 */
function ws_ai_made_looks($looks, $channel_id, $seen, $pages)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_look_rounds.php');

    $ids = array_filter(array_map(function ($thing) {
        return (strncmp((string) $thing, 'canvas:', 7) === 0) ? (int) substr((string) $thing, 7) : 0;
    }, array_keys((array) ($looks['things'] ?? array()))));

    if ($ids && ($seen === null)) {
        $seen = array_column((array) db_items("SELECT file_id FROM ws_messages WHERE channel_id = '" . (int) $channel_id . "' AND deleted_at = 0 AND file_id IN (" . implode(',', $ids) . ")"), 'file_id');
    }

    $seen = array_map('intval', (array) $seen);
    $looks['things'] = array_filter((array) ($looks['things'] ?? array()), function ($thing) use ($seen, $pages) {
        return (strncmp((string) $thing, 'pages:', 6) === 0) ? $pages : in_array((int) substr((string) $thing, 7), $seen, true);
    }, ARRAY_FILTER_USE_KEY);

    return ws_look_summary($looks);
}

/**
 * Whether a work list's line is a video that was given up. Pure.
 *
 * @param array $line
 * @param bool  $picture a picture too
 * @return bool
 */
function ws_ai_made_given_up($line, $picture = false)
{
    return in_array((string) ($line['tool'] ?? ''), array_merge(array('piece_ended_video', 'piece_shut_video', 'piece_failed_video'), $picture ? array('piece_ended_picture', 'piece_shut_picture', 'piece_failed_picture') : array()), true);
}

/**
 * The ids of the files a request made, a video's canvas among them. Pure.
 *
 * @param array $file ws_talk_work_file()
 * @return int[]
 */
function ws_ai_made_file_ids($file)
{
    $ids = array();

    foreach (array('pictures', 'videos', 'designs') as $kind) {
        foreach ((array) ($file[$kind] ?? array()) as $one) {
            $ids[] = (int) ($one['file_id'] ?? 0);
            $ids[] = (int) ($one['source'] ?? 0);
        }
    }

    return array_values(array_filter(array_unique($ids)));
}

/**
 * The files a request made, by id, as a reader may see them: one that was
 * deleted, or moved to a place whose files the reader may not open, is not
 * there. A video's canvas is told of for its own rights.
 *
 * @param array $viewer
 * @param array $file      ws_talk_work_file()
 * @param int   $folder_id the channel's folder
 * @return array id => name, edits
 */
function ws_ai_made_files($viewer, $file, $folder_id)
{
    $ids = ws_ai_made_file_ids($file);
    $member = !empty($viewer['member']);
    $rows = $ids ? (array) db_items("SELECT id, name, folder, attachment FROM files WHERE id IN (" . implode(',', $ids) . ")") : array();
    $moved = array_filter($member ? $rows : array(), function ($row) use ($folder_id) {
        return ((int) $row['folder'] !== (int) $folder_id) && !pg_folder_binned((int) $row['folder']);
    });
    $out = array();

    if ($moved) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_readers.php');
        $moved = ws_files_opened($viewer, $moved);
    }

    foreach ($rows as $row) {
        $folder = (int) $row['folder'];

        if (($folder === (int) $folder_id) || isset($moved[(int) $row['id']])) {
            $out[(int) $row['id']] = array('name' => (string) $row['name'], 'edits' => $member && pg_folder_edit_access($folder, (int) $viewer['id'], (int) $viewer['role']));
        }
    }

    return $out;
}

/**
 * What an answer made, for the guest of the channel: each file from the
 * guest page's own address, a document's text with the names a guest reads
 * (ws_guest_refs()), and no button of the team's.
 *
 * @param int[]  $message_ids the agents' lines the guest page lists
 * @param string $endpoint    the guest page's address
 * @return array message id => files (ws_guest_messages() file), documents
 *               (title, html), lines
 */
function ws_ai_made_guest_map($message_ids, $endpoint)
{
    $out = array();

    foreach (ws_ai_made_map(array('id' => 0, 'role' => 3, 'member' => false), $message_ids) as $id => $made) {
        $one = array('files' => array(), 'documents' => array(), 'lines' => $made['lines']);

        foreach (array_merge($made['pictures'], $made['videos']) as $card) {
            // A picture nobody drew is a blank: the guest reads that.
            if (!empty($card['failed'])) {
                $one['lines'][] = $card['name'] . ' · ' . $card['size'];

                continue;
            }

            $one['files'][] = array(
                'name'    => (string) $card['name'],
                'url'     => $endpoint . '?file=' . (int) $id . '&made=' . (int) $card['file_id'] . (empty($card['pending']) ? '&v=1' : ''),
                'kind'    => ws_file_kind($card['name']),
                'ext'     => strtolower((string) pathinfo((string) $card['name'], PATHINFO_EXTENSION)),
                'canvas'  => true,
                'pending' => !empty($card['pending']),
            );
        }

        foreach ($made['documents'] as $card) {
            $one['documents'][] = array('title' => (string) $card['title'],
                'html' => ws_render_body($card['text'], ws_guest_refs(array($card['text'])), null, false, null, null, true));
        }

        $out[(int) $id] = $one;
    }

    return $out;
}

/**
 * The name of a file an answer made, for the guest page to send it: only a
 * file the answer's own card shows to somebody outside the team.
 *
 * @param int $message_id
 * @param int $file_id
 * @return string '' when it is not there
 */
function ws_ai_made_guest_file($message_id, $file_id)
{
    $made = ws_ai_made_map(array('id' => 0, 'role' => 3, 'member' => false), array($message_id))[(int) $message_id] ?? null;

    foreach ($made ? array_merge($made['pictures'], $made['videos']) : array() as $card) {
        if (((int) $card['file_id'] === (int) $file_id) && empty($card['pending']) && empty($card['failed'])) {
            return (string) $card['name'];
        }
    }

    return '';
}

/* ---------------------------------------------------------------------------
   What waits to be drawn, and "Draw again"
   ------------------------------------------------------------------------ */

/**
 * Whether a finished piece may still be saved in the channel it was asked
 * in: the person who asked may add files there now, and their answer was
 * not deleted. A talk's piece always may.
 *
 * @param int   $user_id
 * @param array $piece   channel, request
 * @return bool
 */
function ws_ai_made_may_keep($user_id, $piece)
{
    $channel = ws_channel((int) $piece['channel']);

    if (!is_array($channel) || ws_channel_is_assistant_talk($channel)) {
        return is_array($channel);
    }

    $asker = ws_ai_viewer((int) $user_id);
    $row = db_item("SELECT message_id, reply_message_id FROM ws_ai_requests WHERE id = '" . (int) $piece['request'] . "'");

    if (!$asker || !ws_can_post_channel($asker, $channel) || !is_array($row) || (ws_agent_request_message_check($row) !== '')) {
        return false;
    }

    $answer = ((int) $row['reply_message_id'] > 0) ? ws_message((int) $row['reply_message_id']) : null;

    // Not answered yet: the answer brings the card with it.
    return ((int) $row['reply_message_id'] <= 0) || (is_array($answer) && ((int) $answer['deleted_at'] <= 0));
}

/**
 * Tells the open conversations that an answer's cards changed. A talk's
 * poll reads its pieces itself.
 *
 * @param array $piece ws_talk_piece_add() row
 */
function ws_ai_made_touch($piece)
{
    // The loop of a 3D drawing is made in a talk alone.
    if (((string) $piece['kind'] === 'loop') || (((string) $piece['kind'] === 'video') && ((string) ($piece['window'] ?? '') !== 'channel'))) {
        return;
    }

    $row = db_item("SELECT channel_id, reply_message_id FROM ws_ai_requests WHERE id = '" . (int) $piece['request'] . "'");
    $channel = is_array($row) ? ws_channel((int) $row['channel_id']) : null;

    if (is_array($channel) && !ws_channel_is_assistant_talk($channel) && ((int) $row['reply_message_id'] > 0)) {
        ws_message_touch((int) $row['reply_message_id']);
    }
}

/**
 * The open channel's word on the asker's own waiting pieces there, as the
 * talk's sync brings them: the server draws a little of its own, and a
 * tab's are offered.
 *
 * On a task (task_id) the same, for its asker's pieces there.
 *
 * @param array $user
 * @param array $request channel_id or task_id, drawing
 * @return array status, data (waiting, rows, offered)
 */
function ws_ai_made_sync($user, $request)
{
    $viewer = ws_viewer($user);
    $task_id = (int) ($request['task_id'] ?? 0);

    // The pieces are the caller's own, on a task they may no longer see too:
    // the keep refuses those, and they end.
    if ($task_id > 0) {
        ws_talk_pieces_poll_run((int) $viewer['id']);

        return array('status' => 'success', 'data' => ws_talk_pieces_sync((int) $viewer['id'], 0, $request['drawing'] ?? null, $task_id));
    }

    $channel = ws_channel((int) ($request['channel_id'] ?? 0));

    if (!is_array($channel) || !ws_can_read_channel($viewer, $channel)) {
        return array('status' => 'error', 'message' => lang('Invalid request.'));
    }

    ws_talk_pieces_poll_run((int) $viewer['id']);

    return array('status' => 'success', 'data' => ws_talk_pieces_sync((int) $viewer['id'], (int) $channel['id'], $request['drawing'] ?? null));
}

/**
 * "Draw again" under a run on a task: the same instruction handed over
 * again, by a run's own checks (ws_ai_permission_ask_again()).
 *
 * @param array $user
 * @param int   $request_id
 * @return array ok, error
 */
function ws_ai_made_again_task($user, $request_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };

    $viewer = ws_viewer($user);
    $row = ws_claude_schema_ready() ? db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'") : null;
    $task = is_array($row) ? ws_task((int) $row['task_id']) : null;

    if (!$task || (ws_ai_made_window($row) !== 'task') || !ws_can_see_task($viewer, $task)) {
        return $fail(lang('The answer could not be found.'));
    }

    if ((int) $row['requested_by'] !== (int) $viewer['id']) {
        return $fail(lang('Only the person who asked can have it drawn again.'));
    }

    if (!ws_task_is_open($task['status'])) {
        return $fail(lang('The task is closed, so nothing is drawn for it again.'));
    }

    // One run at a time on a task, so two presses start one: the second is
    // told that an assistant is at work.
    $lock = 'pg_assistant_again_task_' . (int) $task['id'];

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $fail(lang('That could not be sent. Please try again.'));
    }

    try {
        $check = ws_task_delegation_run_check($viewer, $task, (string) ($row['agent'] ?? 'claude'));

        if (!$check['ok']) {
            return $fail($check['error']);
        }

        return (ws_ai_permission_ask_again($row) > 0) ? array('ok' => true, 'error' => '') : $fail(lang('That could not be sent. Please try again.'));
    } finally {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }
}

/**
 * "Draw again" under an answer in a channel: the same request asked again
 * for the person who asked it. Two presses at once start one request.
 *
 * @param array $user
 * @param int   $message_id the answer
 * @return array ok, error
 */
function ws_ai_made_again($user, $message_id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };

    $viewer = ws_viewer($user);
    $answer = ((int) $message_id > 0) ? ws_message((int) $message_id) : null;
    $channel = is_array($answer) ? ws_channel((int) $answer['channel_id']) : null;

    if (!is_array($channel) || ((int) $answer['deleted_at'] > 0) || !ws_can_read_channel($viewer, $channel) || !ws_claude_schema_ready()) {
        return $fail(lang('The answer could not be found.'));
    }

    $row = db_item("SELECT * FROM ws_ai_requests WHERE reply_message_id = '" . (int) $answer['id'] . "' ORDER BY id DESC LIMIT 1");

    if (!is_array($row) || (ws_ai_made_window($row, $channel) !== 'channel')) {
        return $fail(lang('The answer could not be found.'));
    }

    if ((int) $row['requested_by'] !== (int) $viewer['id']) {
        return $fail(lang('Only the person who asked can have it drawn again.'));
    }

    if (!ws_can_post_channel($viewer, $channel)) {
        return $fail(lang('You cannot post in that channel.'));
    }

    $refused = ws_agent_request_message_check($row);

    if ($refused !== '') {
        return $fail($refused);
    }

    $lock = 'pg_assistant_again_' . (int) $row['id'];

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $fail(lang('That could not be sent. Please try again.'));
    }

    try {
        return (ws_ai_permission_ask_again($row) > 0) ? array('ok' => true, 'error' => '') : $fail(lang('That could not be sent. Please try again.'));
    } finally {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }
}
