<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the cards of what an assistant made in a person's talk with
 * it, besides pictures (assistant_talk_picture.php):
 *
 * - a video drawn in the background (assistant_talk_pieces.php keeps it in
 *   the request's work file as `videos`): its first frame, name, length
 *   and size; "Open" opens the canvas it was made of in the Artifact
 *   Canvas, "Send to channel" the File Manager's send with the video
 *   chosen, "Draw again" puts its words in the writing box;
 * - a document Pinegrap AI wrote with write_document (a report, a letter,
 *   a list): kept in the request's work file as `documents`, never as a
 *   file, until the person saves or sends it. Its card shows the title and
 *   the first lines; "Save as note" and "Send to channel" open a window of
 *   the talk whose last button writes it through the Workspace's own
 *   actions (ws_note_save, ws_note_channel_write), "Open" reads it in a
 *   window.
 *
 * ws_talk_extras() gives each answer `videos` and `documents`;
 * pg_assistant_cards.js draws them in the panel, the Workspace and the
 * Artifact Canvas's tab alike.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The longest document an assistant writes in a talk, in characters. */
if (!defined('WS_TALK_DOCUMENT_MAX')) {
    define('WS_TALK_DOCUMENT_MAX', 20000);
}

/** The longest title of a document, in characters. */
if (!defined('WS_TALK_DOCUMENT_TITLE_MAX')) {
    define('WS_TALK_DOCUMENT_TITLE_MAX', 120);
}

/** The most documents one answer carries. */
if (!defined('WS_TALK_DOCUMENTS')) {
    define('WS_TALK_DOCUMENTS', 4);
}

/* ---------------------------------------------------------------------------
   Documents
   ------------------------------------------------------------------------ */

/**
 * Pinegrap AI's write_document in a talk, in the chat API's function format.
 *
 * @param callable $tool ws_ai_tools()'s maker
 * @return array
 */
function ws_talk_document_tool($tool)
{
    return $tool('write_document', 'Write a document the person asked for (a report, a letter, a list, a plan) as its own card under your answer, where they read it, save it as a note or send it to a channel. Markdown is kept. Nothing is saved before they press a button there. Do not repeat its text in your answer: say in one short sentence what you wrote. At most ' . WS_TALK_DOCUMENT_MAX . ' characters.', array(
        'title' => array('type' => 'string', 'description' => 'The document\'s title, short, in the language of the request.'),
        'text'  => array('type' => 'string', 'description' => 'The whole document, in Markdown, without its title.'),
    ), array('title', 'text'));
}

/**
 * A document as the work file keeps it, from write_document's arguments:
 * the title cut to its limit (the first line of the text when none), the
 * text trimmed, its line ends made \n. Pure.
 *
 * @param array $args title, text
 * @return array|null title, text; null when the text is empty or too long
 */
function ws_talk_document_clean($args)
{
    $text = trim(str_replace(array("\r\n", "\r"), "\n", is_string($args['text'] ?? null) ? $args['text'] : ''));

    if (($text === '') || (mb_strlen($text) > WS_TALK_DOCUMENT_MAX)) {
        return null;
    }

    $title = trim(preg_replace('/\s+/u', ' ', is_string($args['title'] ?? null) ? $args['title'] : ''));

    if ($title === '') {
        $title = trim(preg_replace('/^[#>*\-\s]+/u', '', strtok($text, "\n")));
    }

    return array('title' => mb_substr($title, 0, WS_TALK_DOCUMENT_TITLE_MAX), 'text' => $text);
}

/**
 * The first lines a document's card shows: its first non-empty lines with
 * the Markdown marks at their start taken off, joined with a space, at
 * most $max characters with an ellipsis past it. Pure.
 *
 * @param string $text
 * @param int    $max
 * @return string
 */
function ws_talk_document_lines($text, $max = 220)
{
    $out = array();

    foreach (explode("\n", (string) $text) as $line) {
        $line = trim(preg_replace('/^\s*(#{1,6}\s+|>\s*|[-*+]\s+(\[[ xX]\]\s+)?|\d+[.)]\s+)/u', '', $line));
        $line = trim(str_replace(array('**', '__', '`'), '', $line));

        if ($line !== '') {
            $out[] = $line;
        }

        if (mb_strlen(implode(' ', $out)) >= $max) {
            break;
        }
    }

    $joined = implode(' ', $out);

    return (mb_strlen($joined) > $max) ? rtrim(mb_substr($joined, 0, $max - 1)) . '…' : $joined;
}

/**
 * A document added to those a request keeps: the newest WS_TALK_DOCUMENTS
 * stay. Pure.
 *
 * @param array[] $kept     the work file's documents
 * @param array   $document ws_talk_document_clean()
 * @return array documents, left (the titles of those that made room)
 */
function ws_talk_documents_add($kept, $document)
{
    $all = array_merge(array_values((array) $kept), array($document));

    return array(
        'documents' => array_slice($all, -WS_TALK_DOCUMENTS),
        'left'      => array_map('strval', array_column(array_slice($all, 0, -WS_TALK_DOCUMENTS), 'title')),
    );
}

/**
 * What the assistant is told of a document it wrote, and of one that is no
 * longer shown because of it. Pure.
 *
 * @param string   $title
 * @param string[] $left ws_talk_documents_add() left
 * @return string
 */
function ws_talk_document_note($title, $left)
{
    $note = 'Shown under your answer as "' . $title . '". Do not repeat its text.';

    return $left
        ? $note . ' An answer carries at most ' . WS_TALK_DOCUMENTS . ' documents, so "' . implode('", "', $left) . '" is no longer shown: say so in your answer, or write several as one document.'
        : $note;
}

/**
 * write_document for a request of a talk: the document kept in the
 * request's work file for the answer's card. Nothing else is written.
 *
 * @param array $row  the request (ws_ai_requests)
 * @param array $args title, text
 * @return array error, or ok and note
 */
function ws_talk_document_write($row, $args)
{
    $channel = ((int) ($row['channel_id'] ?? 0) > 0) ? ws_channel((int) $row['channel_id']) : null;

    if (!is_array($channel) || !ws_channel_is_assistant_talk($channel)) {
        return array('error' => 'A document is written here only in the person\'s talk with you. Nothing was kept.');
    }

    $document = ws_talk_document_clean($args);

    if (!$document) {
        return array('error' => 'The document is empty or longer than ' . WS_TALK_DOCUMENT_MAX . ' characters. Nothing was kept; shorten it or split it in two.');
    }

    $left = array();
    $written = ws_talk_work_file_change((int) $row['id'], function ($data) use ($document, &$left) {
        $added = ws_talk_documents_add($data['documents'] ?? array(), $document);
        $data['documents'] = $added['documents'];
        $left = $added['left'];

        return $data;
    });

    if (!$written) {
        return array('error' => 'The document could not be kept.');
    }

    return array('ok' => true, 'note' => ws_talk_document_note($document['title'], $left));
}

/**
 * A document's card under an answer. Pure but for lang() and the text's
 * markup (a $render of the Workspace's own).
 *
 * @param array    $document ws_talk_document_clean()
 * @param callable $render   fn(string text): string html
 * @param string   $base     the panel's address, ending in /
 * @return array|null title, lines, text, html, notes
 */
function ws_talk_document_card($document, $render, $base)
{
    $text = (string) ($document['text'] ?? '');

    if ($text === '') {
        return null;
    }

    $title = (string) ($document['title'] ?? '');

    return array(
        'title' => ($title !== '') ? $title : lang('Document'),
        'lines' => ws_talk_document_lines($text),
        'text'  => $text,
        'html'  => (string) $render($text),
        // The note opened from "Saved to your notes." (its id follows).
        'notes' => $base . 'workspace_notes.php?note=',
    );
}

/* ---------------------------------------------------------------------------
   Videos
   ------------------------------------------------------------------------ */

/**
 * A video's length as a card shows it: "0:12", "1:05". Pure.
 *
 * @param int $ms
 * @return string
 */
function ws_talk_video_length($ms)
{
    $seconds = (int) round(max(0, (int) $ms) / 1000);

    return floor($seconds / 60) . ':' . str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
}

/**
 * A video's card under an answer: its file, name, length and size, and the
 * addresses of "Open" (the canvas it was made of, in the Artifact Canvas;
 * the video's own window when that canvas is gone or was not kept) and
 * "Send to channel" (the File Manager's send with the video chosen). A file
 * no longer there gives none. Pure but for lang().
 *
 * @param array  $video  the work file's videos entry: file_id, width,
 *                       height, ms, size, format, source
 * @param string $name   the video's stored name now, '' when it is gone
 * @param bool   $source the canvas it was made of is still there
 * @param string $base   the panel's address, ending in /
 * @param string $site   the site's path for files (PATH)
 * @return array|null file_id, name, url, width, height, meta, open, send
 */
function ws_talk_video_card($video, $name, $source, $base, $site)
{
    $file_id = (int) ($video['file_id'] ?? 0);

    if (($file_id <= 0) || ((string) $name === '')) {
        return null;
    }

    $size = (int) ($video['size'] ?? 0);
    $meta = array(ws_talk_video_length((int) ($video['ms'] ?? 0)));

    if ($size > 0) {
        $meta[] = function_exists('convert_bytes_to_string') ? convert_bytes_to_string($size, 'auto') : round($size / 1048576, 1) . ' MB';
    }

    $meta[] = strtoupper((string) ($video['format'] ?? ''));

    return array(
        'file_id' => $file_id,
        'name'    => pg_row_own_name((string) $name, $file_id),
        'url'     => $site . (function_exists('encode_url_path') ? encode_url_path((string) $name) : rawurlencode((string) $name)),
        'width'   => (int) ($video['width'] ?? 0),
        'height'  => (int) ($video['height'] ?? 0),
        'meta'    => implode(' · ', array_filter($meta, 'strlen')),
        'open'    => $source ? $base . 'view_folders.php?file=' . (int) $video['source'] . '&canvas=1' : $base . 'view_folders.php?file=' . $file_id . '&window=1',
        'send'    => $base . 'view_folders.php?file=' . $file_id . '&send=1',
    );
}

/* ---------------------------------------------------------------------------
   An answer's cards
   ------------------------------------------------------------------------ */

/**
 * The videos and documents each request made, by answer, from the work
 * files ws_talk_extras() has read: one query for the files still there.
 *
 * @param array $files answer id => ws_talk_work_file()
 * @return array answer id => array(videos => card[], documents => card[])
 */
function ws_talk_result_cards($files)
{
    $ids = array();

    foreach ((array) $files as $file) {
        foreach ((array) ($file['videos'] ?? array()) as $video) {
            $ids[] = (int) ($video['file_id'] ?? 0);
            $ids[] = (int) ($video['source'] ?? 0);
        }
    }

    $ids = array_values(array_filter(array_unique($ids)));
    $names = array();

    foreach ($ids ? (array) db_items("SELECT id, name FROM files WHERE id IN (" . implode(',', $ids) . ")") : array() as $row) {
        $names[(int) $row['id']] = (string) $row['name'];
    }

    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $render = function ($text) {
        // As a note is drawn: its headings and rules too.
        return function_exists('ws_render_body') ? ws_render_body($text, array(), null, false, null, null, true) : nl2br(h($text));
    };
    $out = array();

    foreach ((array) $files as $answer_id => $file) {
        $videos = array();
        $documents = array();

        foreach ((array) ($file['videos'] ?? array()) as $video) {
            $card = ws_talk_video_card((array) $video, $names[(int) ($video['file_id'] ?? 0)] ?? '', isset($names[(int) ($video['source'] ?? 0)]), $base, PATH);

            if ($card) {
                $videos[] = $card;
            }
        }

        foreach ((array) ($file['documents'] ?? array()) as $document) {
            $card = ws_talk_document_card((array) $document, $render, $base);

            if ($card) {
                $documents[] = $card;
            }
        }

        $out[(int) $answer_id] = array('videos' => $videos, 'documents' => $documents);
    }

    return $out;
}
