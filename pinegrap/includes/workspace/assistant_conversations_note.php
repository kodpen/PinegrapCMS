<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: "Save as note" of a person's conversation with an assistant: a
 * note of their own, shared with nobody, that holds their words, the answers,
 * the files by name and the proposals by title. A record keeps its tag, so
 * the note names it as its reader may see it that day.
 *
 * The note is the person's own copy: it stands in My Notes like any other,
 * and goes only when they delete it there.
 *
 * Loaded by its caller (includes/panel/assistant.php), never with the module.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversations_view.php');

/** Lines read at a time while a note is written. */
define('WS_CONVERSATION_NOTE_ROWS', 100);

/** Characters of the note kept for the sentence that says it was cut. */
define('WS_CONVERSATION_NOTE_END', 300);

/**
 * The tags of the records these proposals are about.
 *
 * @param int[] $ids ws_ai_changes ids
 * @return string[] change id => tag; no entry for a kind without one, a
 *                  record not made yet and one deleted by the proposal
 */
function ws_conversation_note_tags($ids)
{
    // The kinds in files of their own: without them the list is shorter.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    $ids = array_filter(array_map('intval', $ids));
    $types = $ids ? ws_change_types() : array();
    $tags = array();

    $changes = $ids ? (array) db_items("SELECT id, record_type, record_id, action, status FROM ws_ai_changes WHERE id IN (" . implode(',', $ids) . ") AND record_id > 0") : array();

    foreach ($changes as $change) {
        $tag = (string) ($types[(string) $change['record_type']]['tag'] ?? '');

        if (($tag !== '') && !(((string) $change['action'] === 'delete') && ((string) $change['status'] === 'applied'))) {
            $tags[(int) $change['id']] = '<#' . $tag . ':' . (int) $change['record_id'] . '>';
        }
    }

    return $tags;
}

/**
 * A file of a conversation as a line of the note: its name, with its address
 * where its person may open it. Pure.
 *
 * @param array  $file name, url
 * @param string $site the site's address, for one that is given without it
 * @return string
 */
function ws_conversation_note_file($file, $site)
{
    $name = trim(str_replace(array('[', ']', "\n"), ' ', (string) ($file['name'] ?? '')));
    $url = (string) ($file['url'] ?? '');

    if (($url !== '') && ($url[0] === '/')) {
        $url = $site . $url;
    }

    // An address with a bracket in it would end the link early.
    return preg_match('#^https?://[^()\s]+$#i', $url) ? '[' . $name . '](' . $url . ')' : $name;
}

/**
 * One line of a conversation as the note holds it: who wrote it and when,
 * its words as they are kept, then its files, its documents by title and its
 * proposals. Pure but for the site's date order.
 *
 * @param array    $line  ws_conversation_line()
 * @param string   $words the line's text as it is stored
 * @param string   $who   its writer's name
 * @param int      $at    when it was written
 * @param array[]  $cards ws_talk_view_lines() cards of the line
 * @param string[] $tags  ws_conversation_note_tags()
 * @param string   $site  as ws_conversation_note_file()
 * @return string
 */
function ws_conversation_note_line($line, $words, $who, $at, $cards, $tags, $site)
{
    $out = array('**' . trim(str_replace('*', '', $who)) . '** · ' . pg_short_time_text($at, 'date') . ' ' . pg_short_time_text($at, 'time'));
    $files = (array) $line['files'];

    if (!empty($line['file']['name'])) {
        array_unshift($files, $line['file']);
    }

    if (trim($words) !== '') {
        $out[] = trim($words);
    }

    if ((string) ($line['file_gone'] ?? '') !== '') {
        $out[] = str_replace(array('[', ']'), ' ', $line['file_gone']);
    }

    foreach ($files as $file) {
        $out[] = ws_conversation_note_file($file, $site);
    }

    foreach ((array) $line['documents'] as $document) {
        $out[] = '- ' . $document['title'];
    }

    foreach (array_values((array) $line['cards']) as $index => $card) {
        $source = array_values($cards)[$index] ?? array();
        $tag = is_int($source['id'] ?? null) ? ($tags[$source['id']] ?? '') : '';
        $title = ($tag !== '')
            ? implode(': ', array_filter(array(implode(' · ', array_filter(array((string) ($source['action'] ?? ''), (string) ($source['kind'] ?? '')), 'strlen')), $tag), 'strlen'))
            : (string) $card['title'];
        $out[] = '- ' . implode(' · ', array_filter(array($title, (string) $card['state']), 'strlen'));
    }

    return implode("\n", $out);
}

/**
 * The words of a conversation as a note: its lines oldest first, as many as
 * a note holds whole; the last sentence says when some were left out.
 *
 * @param array   $viewer
 * @param array[] $parts ws_conversation_parts()
 * @return string '' when it holds no line
 */
function ws_conversation_note_text($viewer, $parts)
{
    $me = ws_person_name((int) $viewer['id']);
    $site = URL_SCHEME . HOSTNAME_SETTING;
    $names = array();
    $text = array();
    $length = 0;
    $after = 0;

    foreach ($parts as $part) {
        $names[(int) $part['talk']] = ws_talk_assistant_name($part['assistant']);
    }

    do {
        $rows = (array) db_items("SELECT * FROM ws_messages WHERE " . ws_conversation_spans_sql($parts) . " AND id > '" . $after . "' ORDER BY id LIMIT " . WS_CONVERSATION_NOTE_ROWS);
        $talks = array();
        $drawn = array();
        $files = array();

        foreach ($rows as $row) {
            $talks[(int) $row['channel_id']][] = $row;
            $after = (int) $row['id'];
        }

        foreach ($talks as $of_talk) {
            $drawn = array_merge($drawn, ws_talk_view_lines($viewer, $of_talk));
        }

        usort($drawn, function ($a, $b) { return $a['id'] - $b['id']; });

        foreach ($drawn as $line) {
            $files = array_merge($files, ws_conversation_line_files($line));
        }

        $seen = ws_conversation_files_seen($viewer, $files);
        $tags = ws_conversation_note_tags(array_filter(array_merge(array(), ...array_map(function ($line) { return array_column((array) ($line['cards'] ?? array()), 'id'); }, $drawn)), 'is_int'));
        $words = array_column(ws_rows_as_read($viewer, $rows), 'body', 'id');
        $of = array_column($rows, null, 'id');

        foreach ($drawn as $line) {
            if (!empty($line['quiet'])) {
                continue;
            }

            $id = (int) $line['id'];
            $one = ws_conversation_note_line(ws_conversation_line($line, $seen), (string) $words[$id], !empty($line['mine']) ? $me : $names[(int) $of[$id]['channel_id']], (int) $of[$id]['created_at'], (array) ($line['cards'] ?? array()), $tags, $site);

            if (($length + mb_strlen($one) + 2) > (WS_NOTE_MAX - WS_CONVERSATION_NOTE_END)) {
                $text[] = lang('The rest of this conversation did not fit into the note.');

                return implode("\n\n", $text);
            }

            $text[] = $one;
            $length += mb_strlen($one) + 2;
        }
    } while (count($rows) === WS_CONVERSATION_NOTE_ROWS);

    return implode("\n\n", $text);
}

/**
 * assistant_conversation_note: keeps a conversation in its person's notes.
 * The same conversation pressed again, in another window or on another day,
 * is told the note it has already, as long as neither has changed since.
 *
 * @param array $viewer  ws_viewer()
 * @param array $request key, begins (ws_conversation_moved())
 * @return array a respond() answer: text (what was done), url (of the note), existing
 */
function ws_conversation_note($viewer, $request)
{
    if (!ws_notes_ready()) {
        return array('status' => 'error', 'message' => lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    $key = is_string($request['key'] ?? null) ? $request['key'] : '';
    $parts = ws_conversation_parts($viewer, $key);

    if (!$parts) {
        return ws_conversation_missing();
    }

    $moved = ws_conversation_moved($parts, $request);

    if ($moved) {
        return $moved;
    }

    $body = ws_conversation_note_text($viewer, $parts);

    if ($body === '') {
        return array('status' => 'error', 'message' => lang('This conversation holds no line to save.'));
    }

    // Two presses at once: the second finds the first one's note.
    $lock = 'pg_conversation_note_' . (int) $viewer['id'];

    if ((int) db_value("SELECT GET_LOCK('" . $lock . "', 10)") !== 1) {
        return array('status' => 'error', 'message' => lang('The note could not be saved.'));
    }

    $title = ws_conversation_note_title($viewer, $parts);
    $body = rtrim(ws_tokens_normalise($body));
    $saved = array('ok' => true, 'error' => '', 'note_id' => 0);
    $existing = false;

    foreach ((array) db_items("SELECT id, body FROM ws_notes WHERE user_id = '" . (int) $viewer['id'] . "' AND title = '" . e($title) . "'" . ws_note_own_sql('') . " ORDER BY id DESC LIMIT 20") as $note) {
        if ((string) $note['body'] === $body) {
            $saved['note_id'] = (int) $note['id'];
            $existing = true;
            break;
        }
    }

    if (!$existing) {
        $saved = ws_note_save($viewer, array('note_id' => 0, 'title' => $title, 'body' => $body));
    }

    db_value("SELECT RELEASE_LOCK('" . $lock . "')");

    if (!$saved['ok']) {
        return array('status' => 'error', 'message' => $saved['error']);
    }

    return array('status' => 'success', 'data' => array(
        'text'     => $existing ? lang('This conversation is in your notes already.') : lang('Saved to your notes. Only you see it.'),
        'url'      => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/workspace_notes.php?note=' . (int) $saved['note_id'],
        'existing' => $existing,
    ));
}

/**
 * The note's title: the name the conversation was given, else its person's
 * first words. First words that name a record by its tag give none, as the
 * note would keep that name when the record's own is gone.
 *
 * @param array   $viewer
 * @param array[] $parts ws_conversation_parts()
 * @return string
 */
function ws_conversation_note_title($viewer, $parts)
{
    $title = ws_conversation_title($parts, ws_conversation_first_words($viewer, $parts, false));

    if ($title !== '') {
        return $title;
    }

    return lang(array('string' => 'Conversation with {var:1}', 'vars' => ws_talk_assistant_name($parts[count($parts) - 1]['assistant'])));
}
