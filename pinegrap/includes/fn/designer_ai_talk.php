<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Studio's Assistant tab and the person's one talk with an assistant
 * (includes/workspace/assistant_talk*.php): a request asked in the tab is a
 * line of the asker's talk with the chosen assistant, asked on the page
 * (place studio:<page id>), and its answer is the talk's next line. The tab
 * lists the talk's lines: those asked on its page as the request cards,
 * those asked elsewhere as plain lines folded under their place.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How many lines of the talk the tab reads at once ("Show earlier" reads as many again). */
define('PG_DESIGN_AI_TAB_LINES', 20);

/** The characters of a line the tab shows. */
define('PG_DESIGN_AI_TAB_TEXT', 4000);

/** The rows a read-only card shows. */
define('PG_DESIGN_AI_TAB_CARD_ROWS', 6);

/**
 * The assistant whose talk the tab shows: the one asked for while it is
 * ready, else the first ready one, '' for none. Pure.
 *
 * @param array[] $agents pg_design_ai_agents(): agent, ready
 * @param string  $wanted
 * @return string
 */
function pg_design_ai_tab_agent($agents, $wanted)
{
    $first = '';

    foreach ((array) $agents as $agent) {
        if (empty($agent['ready'])) {
            continue;
        }

        if ((string) $agent['agent'] === (string) $wanted) {
            return (string) $wanted;
        }

        $first = ($first === '') ? (string) $agent['agent'] : $first;
    }

    return $first;
}

/**
 * The tag of the place a line asked in the tab carries. Pure.
 *
 * @param int $page_id
 * @return string
 */
function pg_design_ai_tab_place($page_id)
{
    return ((int) $page_id > 0) ? 'studio:' . (int) $page_id : 'studio';
}

/**
 * A designer as the Workspace knows them, or null when they are not of its
 * team.
 *
 * @param array $user validate_user()
 * @return array|null ws_viewer()
 */
function pg_design_ai_tab_viewer($user)
{
    return (pg_design_ai_workspace() && function_exists('ws_ai_viewer')) ? ws_ai_viewer((int) ($user['id'] ?? 0)) : null;
}

/**
 * The person's talk with an assistant when it is there and theirs to read,
 * or null. Nothing is made.
 *
 * @param array  $viewer ws_viewer()
 * @param string $agent  ai | claude
 * @return array|null ws_channels row
 */
function pg_design_ai_tab_talk($viewer, $agent)
{
    if (!is_array($viewer) || !function_exists('ws_talk_ids') || !ws_talk_ready()) {
        return null;
    }

    $id = ws_talk_ids((int) $viewer['id'], (string) $agent)[0] ?? 0;
    $channel = ($id > 0) ? ws_channel($id) : null;

    return (is_array($channel) && ws_channel_is_assistant_talk($channel) && ws_can_read_channel($viewer, $channel)) ? $channel : null;
}

/**
 * Opens the asker's talk with the assistant and writes their words as its
 * line, asked on the page. Asking nobody: the request is the tab's own
 * (pg_design_ai_ask()).
 *
 * @param array  $user
 * @param string $agent
 * @param int    $page_id
 * @param string $words
 * @return array ok, error, channel_id, message_id
 */
function pg_design_ai_tab_ask_line($user, $agent, $page_id, $words)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'channel_id' => 0, 'message_id' => 0);
    };

    $viewer = pg_design_ai_tab_viewer($user);

    if (!$viewer || !function_exists('ws_talk_open')) {
        return $fail(lang('Only members of the workspace can ask an assistant.'));
    }

    $opened = ws_talk_open($viewer, $agent);

    if (!$opened['ok']) {
        return $fail($opened['error']);
    }

    $channel = ws_channel((int) $opened['channel_id']);
    $sent = $channel ? ws_message_send($viewer, $channel, (string) $words, array(
        'asked_place' => ws_talk_place_for($viewer, array('place' => 'studio', 'place_id' => (int) $page_id)),
    )) : array('ok' => false, 'error' => lang('The message could not be saved.'));

    if (!$sent['ok']) {
        return $fail($sent['error']);
    }

    return array('ok' => true, 'error' => '', 'channel_id' => (int) $channel['id'], 'message_id' => (int) $sent['message_id']);
}

/**
 * Writes the answer of a request asked in the tab as its talk's next line,
 * through the talk's person, so the panel and the Workspace show it too. A
 * request asked before the tab joined the talk has none.
 *
 * @param array  $row  ws_ai_requests
 * @param string $text
 * @return int the line's message id, 0 for none
 */
function pg_design_ai_tab_answer($row, $text)
{
    $channel = ((int) ($row['channel_id'] ?? 0) > 0) ? ws_channel((int) $row['channel_id']) : null;

    if (!ws_channel_is_assistant_talk($channel) || (trim((string) $text) === '')) {
        return 0;
    }

    $app = pg_assistant_permission_app((string) $row['agent']);
    $writer = ws_talk_answer_writer(ws_ai_viewer((int) $row['requested_by']), $channel);

    if (!$writer || !$app) {
        return 0;
    }

    $sent = ws_talk_answer_send($writer, $channel, $row, (string) $text, array('app_id' => (int) $app['id']));

    if (!$sent['ok']) {
        return 0;
    }

    db("UPDATE ws_ai_requests SET reply_message_id = '" . (int) $sent['message_id'] . "' WHERE id = '" . (int) $row['id'] . "'");

    return (int) $sent['message_id'];
}

/**
 * The talk whose open request takes the words written in the tab, or null:
 * a request about the same page. Words for the whole site or with an
 * attachment, "Go on" and "Fix what is found" ask on their own, for what
 * they bring belongs to a request of its own.
 *
 * @param array  $user
 * @param string $agent
 * @param array  $args  pg_design_ai_ask()'s
 * @return array|null ws_channels row
 */
function pg_design_ai_ask_joins($user, $agent, $args)
{
    if (!empty($args['continues']) || !empty($args['fix']) || !empty($args['attachments']) || ((string) ($args['scope'] ?? '') === 'site') || ((int) ($args['page_id'] ?? 0) <= 0)) {
        return null;
    }

    $viewer = pg_design_ai_tab_viewer($user);
    $talk = pg_design_ai_tab_talk($viewer, $agent);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');

    return ($talk && ws_talk_added_open($viewer, $talk, $agent, 0, (int) $args['page_id'])) ? $talk : null;
}

/**
 * The talk's lines as the tab draws them, oldest first. A line of anybody
 * but the talk's person or an assistant is left out. A line asked on the
 * tab's page is "here": the person's line of a request is drawn as its card
 * (request), and the answer that card shows is left out. Pure.
 *
 * @param array[] $rows      oldest first: id, sender_kind, sender_id, text, asked_place, label, created_at, cards
 * @param int     $person_id the talk's person
 * @param string  $here      pg_design_ai_tab_place() of the tab's page
 * @param array   $requests  question message id => request id, design requests only
 * @param int[]   $merged    answer ids a card of the page shows
 * @return array[] id, from (me | ai | note), text, at, place, label, here, request, cards, pieces
 */
function pg_design_ai_tab_lines($rows, $person_id, $here, $requests, $merged)
{
    $out = array();
    $merged = array_flip(array_map('intval', (array) $merged));

    foreach ((array) $rows as $row) {
        $id = (int) $row['id'];
        $kind = (string) $row['sender_kind'];

        if (($kind === 'user') && ((int) $row['sender_id'] !== (int) $person_id)) {
            continue;
        }

        // A tag without words is a mark of the sender (WS_MESSAGE_UNATTENDED),
        // not a place the talk was asked in.
        $place = ((string) ($row['label'] ?? '') !== '') ? (string) ($row['asked_place'] ?? '') : '';
        $at_here = ($place !== '') && ($place === (string) $here);
        $request = ($at_here && ($kind === 'user')) ? (int) ($requests[$id] ?? 0) : 0;

        if ($at_here && ($kind === 'app') && isset($merged[$id])) {
            continue;
        }

        $out[] = array(
            'id'      => $id,
            'from'    => ($kind === 'user') ? 'me' : (($kind === 'app') ? 'ai' : 'note'),
            'text'    => (string) $row['text'],
            'at'      => (int) $row['created_at'],
            'place'   => $place,
            'label'   => (string) ($row['label'] ?? ''),
            'here'    => $at_here,
            'request' => $request,
            'cards'   => array_values((array) ($row['cards'] ?? array())),
            'pieces'  => (string) ($row['pieces'] ?? ''),
        );
    }

    return $out;
}

/**
 * What stands under a talk's answers, read as the Workspace's talk reads it
 * (ws_talk_extras()): the cards of records and pages the viewer may see, what
 * was made, the feedback drafted.
 *
 * @param array   $viewer  ws_viewer()
 * @param array[] $rows    ws_messages rows (id, body)
 * @param int[]   $answers the answers' ids
 * @return array answer id => its line
 */
function pg_design_ai_tab_extras($viewer, $rows, $answers)
{
    if (!$answers || !$viewer || !function_exists('ws_talk_extras')) {
        return array();
    }

    $lines = array();

    foreach ($answers as $id) {
        $lines[] = array('id' => (int) $id, 'mine' => false, 'quiet' => false);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    return array_column(ws_talk_extras($viewer, $rows, ws_changes_map($viewer, $answers), $lines), null, 'id');
}

/**
 * A card of the talk as a line asked elsewhere shows it, read only: its
 * title, its state and its first rows as plain words. Pure but for lang().
 *
 * @param array $card ws_talk_change_card(), pg_design_ai_talk_card()
 * @return array title, state, waiting, rows
 */
function pg_design_ai_tab_card($card)
{
    $plain = function ($html) {
        return trim(html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8'));
    };
    $name = ((string) ($card['name'] ?? '') !== '') ? (string) $card['name'] : $plain($card['record_html'] ?? '');
    $kind = implode(' · ', array_filter(array((string) ($card['action'] ?? ''), (string) ($card['kind'] ?? '')), 'strlen'));
    $waiting = ((string) ($card['status'] ?? '') === 'pending');
    $rows = array();

    foreach (array_slice((array) ($card['rows'] ?? array()), 0, PG_DESIGN_AI_TAB_CARD_ROWS) as $row) {
        $to = ((string) ($row['to'] ?? '') !== '') ? (string) $row['to'] : (((string) ($row['html'] ?? '') !== '') ? $plain($row['html']) : (string) ($row['from'] ?? ''));
        $rows[] = pg_design_ai_first_words((((string) ($row['label'] ?? '') !== '') ? $row['label'] . ': ' : '') . $to, 160);
    }

    return array(
        'title'   => $kind . ((($kind !== '') && ($name !== '')) ? ': ' : '') . $name,
        'state'   => $waiting ? lang('Waiting') : (string) ($card['line'] ?? ''),
        'waiting' => $waiting,
        'rows'    => array_values(array_filter($rows, 'strlen')),
    );
}

/**
 * The cards of what a request of the tab proposes and makes beside the page:
 * records, tasks, flows and the feedback drafted, with their "Apply all" row,
 * then a canvas, a video, a document and a live page (ws_ai_studio_made()). The
 * page's own proposals are the request's card and are left out. Only for the
 * person who asked: the talk is theirs alone.
 *
 * @param array      $row       ws_ai_requests
 * @param int        $viewer_id
 * @param array|null $line      its answer's line when it was read already
 * @return array|null id (the answer's line), cards, bulk, feedback, and what
 *                    was made: designs, pages, videos, documents, voices, drawing,
 *                    lines
 */
function pg_design_ai_tab_records($row, $viewer_id, $line = null)
{
    $answer = (int) ($row['reply_message_id'] ?? 0);

    if (($answer <= 0) || ((int) $viewer_id <= 0) || ((int) $row['requested_by'] !== (int) $viewer_id)) {
        return null;
    }

    if ($line === null) {
        $viewer = pg_design_ai_tab_viewer(array('id' => (int) $viewer_id));
        $talk = $viewer ? ws_channel((int) $row['channel_id']) : null;

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

        if (!ws_channel_is_assistant_talk($talk) || !ws_can_read_channel($viewer, $talk)) {
            return null;
        }

        $line = pg_design_ai_tab_extras($viewer, (array) db_items("SELECT id, body FROM ws_messages
            WHERE id = '" . $answer . "' AND channel_id = '" . (int) $talk['id'] . "' AND deleted_at = 0"), array($answer))[$answer] ?? array();
    }

    $cards = array_values(array_filter((array) ($line['cards'] ?? array()), function ($card) {
        return pg_design_ai_talk_proposal_of($card['id'] ?? '') <= 0;
    }));

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $made = ws_ai_studio_made($row, $line, ws_talk_pieces_read((int) $viewer_id), ws_talk_work_file((int) $row['id']), time());

    return ($cards || !empty($line['feedback']) || $made)
        ? array('id' => $answer, 'cards' => $cards, 'bulk' => $line['bulk'] ?? null, 'feedback' => $line['feedback'] ?? null) + (array) $made
        : null;
}

/**
 * A line's words as the tab shows them: a tag as the name its reader may
 * see, without the tag itself, which only an assistant reads.
 *
 * @param array|null $viewer ws_viewer()
 * @param string     $text
 * @param array|null $refs   resolved already, to spare the queries
 * @param int        $limit
 * @return string
 */
function pg_design_ai_tab_words($viewer, $text, $refs = null, $limit = 0)
{
    $tag = '/ ?<[@#][a-z_]+:[0-9]{1,10}>/';

    if ($viewer && (($limit > 0) || preg_match($tag, $text))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $text = ws_ai_text($viewer, $text, $refs, $limit);
    }

    return (string) preg_replace($tag, '', $text);
}

/**
 * The words of the talk's own cards, for the tab's script.
 *
 * @return array key => words
 */
function pg_design_ai_tab_card_words()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

    return array_intersect_key(pg_assistant_panel_words(), array_flip(array('apply', 'compare', 'dismiss', 'undo', 'found_fix', 'apply_all', 'apply_ask', 'apply_gone', 'apply_gone_one', 'dismiss_all', 'bulk_title', 'bulk_does', 'bulk_dismiss', 'card_open', 'cancel',
        'more_one', 'more', 'rows_all', 'rows_fewer', 'take_out', 'apply_row', 'compare_title', 'field_name', 'field_value', 'working', 'before', 'after', 'nothing', 'close', 'rows_title', 'record', 'list_read', 'list_next', 'failed',
        // What was made: a canvas, a video, a document, a live page.
        'open', 'send_channel', 'send', 'draw_again', 'draw_again_video_text', 'drawing', 'download', 'download_pdf', 'download_busy', 'download_done', 'download_failed',
        'page', 'page_open', 'voice', 'voice_text', 'save_note', 'doc_title', 'doc_channel', 'doc_note_line', 'doc_send_line', 'doc_saved', 'doc_sent', 'doc_open_note', 'doc_no_channel')));
}

/**
 * The pieces an answer made that a line asked elsewhere only names: its
 * pictures, videos, documents, designs, live pages and link buttons, counted
 * by kind. Pure.
 *
 * @param array $line pg_design_ai_tab_extras()' line
 * @return array kind => count
 */
function pg_design_ai_tab_piece_counts($line)
{
    $counts = array();

    foreach (array('pictures', 'videos', 'documents', 'designs', 'pages', 'voices', 'links') as $kind) {
        $counts[$kind] = count((array) ($line[$kind] ?? array()));
    }

    return $counts;
}

/**
 * The words naming an answer's pieces the tab does not draw ("2 pictures
 * · 1 link"); '' with none. Pure.
 *
 * @param array $counts kind => count (pictures, videos, documents, designs, pages, voices, links)
 * @return string
 */
function pg_design_ai_tab_pieces_text($counts)
{
    $n = array();

    foreach (array('pictures', 'videos', 'documents', 'designs', 'pages', 'voices', 'links') as $kind) {
        $n[$kind] = max(0, (int) ($counts[$kind] ?? 0));
    }

    // Each kind's words written out, so the translation check finds them.
    $words = array(
        'pictures'  => ($n['pictures'] === 1) ? lang('1 picture') : lang(array('string' => '{var:1} pictures', 'vars' => (string) $n['pictures'])),
        'videos'    => ($n['videos'] === 1) ? lang('1 video') : lang(array('string' => '{var:1} videos', 'vars' => (string) $n['videos'])),
        'documents' => ($n['documents'] === 1) ? lang('1 document') : lang(array('string' => '{var:1} documents', 'vars' => (string) $n['documents'])),
        'designs'   => ($n['designs'] === 1) ? lang('1 design') : lang(array('string' => '{var:1} designs', 'vars' => (string) $n['designs'])),
        'pages'     => ($n['pages'] === 1) ? lang('1 live page') : lang(array('string' => '{var:1} live pages', 'vars' => (string) $n['pages'])),
        'voices'    => ($n['voices'] === 1) ? lang('1 voice message') : lang(array('string' => '{var:1} voice messages', 'vars' => (string) $n['voices'])),
        'links'     => ($n['links'] === 1) ? lang('1 link') : lang(array('string' => '{var:1} links', 'vars' => (string) $n['links'])),
    );
    $out = array();

    foreach ($words as $kind => $text) {
        if ($n[$kind] > 0) {
            $out[] = $text;
        }
    }

    return implode(' · ', $out);
}

/**
 * One page of the talk for the tab, newest lines first read: the lines
 * since the last New conversation, before line `$before` (0: the newest),
 * the cards of those asked on the page, and whether earlier ones are left.
 *
 * @param array $viewer  ws_viewer()
 * @param array $talk    pg_design_ai_tab_talk()
 * @param int   $page_id
 * @param int   $before
 * @return array lines (oldest first), requests (newest first, pg_design_ai_request_present()), more
 */
function pg_design_ai_tab_page($viewer, $talk, $page_id, $before = 0)
{
    $channel_id = (int) $talk['id'];
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $floor = ws_channel_floor($channel_id);
    $rows = (array) db_items("SELECT id, sender_kind, sender_id, body, file_name, parent_id, asked_place, created_at FROM ws_messages
        WHERE channel_id = '" . $channel_id . "' AND deleted_at = 0 AND id > '" . $floor . "'"
        . (((int) $before > 0) ? " AND id < '" . (int) $before . "'" : '') . "
        ORDER BY id DESC LIMIT " . (PG_DESIGN_AI_TAB_LINES + 1));
    $more = (count($rows) > PG_DESIGN_AI_TAB_LINES);
    // A canvas or a live page an answer made has a line of its own, which no
    // view of the talk draws: its card stands under the answer. Nor is the
    // line New conversation wrote.
    $marks = ws_talk_marks($rows);
    $rows = array_values(array_filter(array_reverse(array_slice($rows, 0, PG_DESIGN_AI_TAB_LINES)), function ($row) use ($marks) {
        return !isset($marks[(int) $row['id']]) && !ws_talk_design_line(array('parent_id' => (int) $row['parent_id'], 'sender_kind' => (string) $row['sender_kind'], 'file' => array('name' => (string) $row['file_name'])));
    }));

    $questions = array();

    foreach ($rows as $row) {
        if ($row['sender_kind'] === 'user') {
            $questions[] = (int) $row['id'];
        }
    }

    $by_question = array();
    $merged = array();
    $here = pg_design_ai_tab_place($page_id);
    $present = array();

    foreach ($questions ? (array) db_items("SELECT * FROM ws_ai_requests
        WHERE channel_id = '" . $channel_id . "' AND message_id IN (" . implode(',', $questions) . ") ORDER BY id DESC") : array() as $request) {
        if (!pg_design_ai_is_design_request($request)) {
            continue;
        }

        $by_question[(int) $request['message_id']] = (int) $request['id'];

        $present[(int) $request['message_id']] = $request;
    }

    $tokens = array();

    foreach ($rows as $row) {
        $tokens = array_merge($tokens, ws_tokens((string) $row['body']));
    }

    $refs = $rows ? ws_refs_resolve($viewer, $tokens) : array();
    $labels = array();
    $answers = array();

    foreach ($rows as $row) {
        if ($row['sender_kind'] === 'app') {
            $answers[] = (int) $row['id'];
        }
    }

    $extras = pg_design_ai_tab_extras($viewer, $rows, $answers);
    $requests = array();

    foreach ($rows as &$row) {
        $tag = (string) $row['asked_place'];

        if (($tag !== '') && !isset($labels[$tag])) {
            $labels[$tag] = ws_talk_place_label($tag, $viewer);
        }

        $row['label'] = ($tag !== '') ? $labels[$tag] : '';
        $row['text'] = pg_design_ai_tab_words($viewer, (string) $row['body'], $refs, PG_DESIGN_AI_TAB_TEXT);

        if ((trim($row['text']) === '') && ((string) $row['file_name'] !== '')) {
            $row['text'] = (string) $row['file_name'];
        }

        // A card of the page shows its answer and its proposals itself.
        $request = $present[(int) $row['id']] ?? null;

        if ($request && ($tag === $here)) {
            $merged[] = (int) $request['reply_message_id'];
            $requests[] = pg_design_ai_request_present($request, (int) $viewer['id'], $extras[(int) $request['reply_message_id']] ?? array());
        }

        $under = $extras[(int) $row['id']] ?? array();
        $row['cards'] = array_map('pg_design_ai_tab_card', (array) ($under['cards'] ?? array()));
        $row['pieces'] = pg_design_ai_tab_pieces_text(pg_design_ai_tab_piece_counts($under));
    }

    unset($row);

    $lines = pg_design_ai_tab_lines($rows, (int) $talk['created_by'], $here, $by_question, $merged);

    // Lines written while the assistant worked (assistant_talk_added.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');

    foreach (ws_talk_added_requests($channel_id, array_diff($questions, array_keys($present))) as $id => $held) {
        foreach ($lines as $index => $line) {
            $mark = ((int) $line['id'] === (int) $id) ? ws_talk_added_mark($held['entry'], $held['status']) : '';

            if ($mark !== '') {
                $lines[$index]['added'] = $mark;
                $lines[$index]['short'] = $held['entry']['said'];
            }
        }
    }

    // The permission an answer's application lacked
    // (assistant_permission_card.php).
    foreach (function_exists('ws_ai_permission_map') ? ws_ai_permission_map($viewer, $answers) : array() as $answer_id => $card) {
        foreach ($lines as $index => $line) {
            if ((int) $line['id'] === (int) $answer_id) {
                $lines[$index]['permission'] = $card;
            }
        }
    }

    return array(
        'lines'    => $lines,
        'requests' => array_reverse($requests),
        'more'     => $more,
    );
}

/**
 * The switch "Read my plans" as the tab draws it (ai_own_plans.php), for a
 * person of the team in their talk with Pinegrap AI; null where there is none.
 *
 * @param array|null $viewer ws_viewer()
 * @param string     $agent
 * @return array|null ws_ai_own_plans_view()
 */
function pg_design_ai_tab_plans($viewer, $agent)
{
    if (!is_array($viewer)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    return ws_ai_own_plans_view($agent);
}

/**
 * "My memory" of the tab (ws_my_memory_view()); null for nobody of the team.
 *
 * @param array|null $viewer
 * @return array|null
 */
function pg_design_ai_tab_memory($viewer)
{
    if (!is_array($viewer)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_my_memory.php');

    return ws_my_memory_view($viewer);
}

/**
 * What the tab knows of the talk beside its lines: its assistant, the
 * page's place and its words, its last New conversation (floor), the Context
 * of the conversation (ws_talk_context(), without the talk's own tools) with
 * the assistant's window, the switch "Read my plans" and the link "My
 * memory".
 *
 * @param array      $viewer  ws_viewer() of the signed-in person where there is a talk
 * @param array|null $talk
 * @param string     $agent
 * @param int        $page_id
 * @return array
 */
function pg_design_ai_tab_head($viewer, $talk, $agent, $page_id)
{
    $here = pg_design_ai_tab_place($page_id);
    if ($talk) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_continue.php');
    }

    $floor = $talk ? ws_channel_floor((int) $talk['id']) : 0;

    return array(
        'agent'      => (string) $agent,
        'id'         => $talk ? (int) $talk['id'] : 0,
        'here'       => $here,
        'here_label' => (is_array($viewer) && function_exists('ws_talk_place_label')) ? ws_talk_place_label($here, $viewer) : '',
        'floor'      => $floor,
        'continued'  => $talk ? ws_talk_continued_view($viewer, $talk) : null,
        'window'     => function_exists('ws_talk_window') ? ws_talk_window($agent) : 0,
        'context'    => $talk ? ws_talk_context($talk, $viewer, 0, false) : null,
        'plans'      => pg_design_ai_tab_plans($viewer, $agent),
        'memory'     => pg_design_ai_tab_memory($viewer),
    );
}

/**
 * The tab's talk with the chosen assistant: its lines (pg_design_ai_tab_page())
 * and, for the newest, its head (pg_design_ai_tab_head()). Empty for a
 * person out of the team, before the talk's step has run, or with no talk
 * yet.
 *
 * @param array  $user
 * @param string $agent   pg_design_ai_tab_agent()
 * @param int    $page_id
 * @param int    $before
 * @param bool   $lines   false: the head alone
 * @return array talk (the newest only), lines, requests, more
 */
function pg_design_ai_tab_state($user, $agent, $page_id, $before = 0, $lines = true)
{
    $viewer = pg_design_ai_tab_viewer($user);
    $talk = ($agent !== '') ? pg_design_ai_tab_talk($viewer, $agent) : null;
    $page = ($talk && $lines) ? pg_design_ai_tab_page($viewer, $talk, $page_id, $before) : array('lines' => array(), 'requests' => array(), 'more' => false);

    return (((int) $before === 0) ? array('talk' => pg_design_ai_tab_head($talk ? ws_viewer($user) : $viewer, $talk, $agent, $page_id)) : array()) + $page;
}

/**
 * The marks of the lines written while the assistant worked, as they stand
 * now; a line a cut run left is asked first.
 *
 * @param array  $user
 * @param string $agent
 * @return array[] ws_talk_added_now()
 */
function pg_design_ai_tab_added($user, $agent)
{
    $viewer = ((string) $agent !== '') ? pg_design_ai_tab_viewer($user) : null;
    $talk = $viewer ? pg_design_ai_tab_talk($viewer, (string) $agent) : null;

    if (!$talk) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
    ws_talk_added_open_now($viewer, $talk);

    return ws_talk_added_now($viewer, $talk);
}

/**
 * The short answer to a line written while the assistant works
 * (assistant_talk_short.php). The model may take a while: the person's
 * other screens are not held up by the session.
 *
 * @param array  $user
 * @param string $agent
 * @param int    $message_id the line
 * @return string '' for the mark alone
 */
function pg_design_ai_tab_short($user, $agent, $message_id)
{
    $viewer = (((string) $agent !== '') && pg_design_ai_may_use($user)) ? pg_design_ai_tab_viewer($user) : null;
    $talk = $viewer ? pg_design_ai_tab_talk($viewer, (string) $agent) : null;

    if (!$talk) {
        return '';
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_short.php');

    return ws_talk_short($viewer, $talk, (int) $message_id);
}

/**
 * New conversation or Compress for the person's talk with the assistant
 * (ws_talk_new(), ws_talk_compress()).
 *
 * @param array  $user
 * @param string $agent
 * @param string $act new | compress
 * @return array ok, error
 */
function pg_design_ai_tab_act($user, $agent, $act)
{
    $viewer = pg_design_ai_tab_viewer($user);
    $talk = pg_design_ai_tab_talk($viewer, (string) $agent);

    if (!$talk) {
        return array('ok' => false, 'error' => lang('Nothing was asked of this assistant yet.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    // As the signed-in person: the parts a talk goes on from open to an
    // assistant's viewer for an open request alone.
    $viewer = ws_viewer($user);
    $done = ($act === 'new') ? ws_talk_new($viewer, $talk) : ws_talk_compress($viewer, $talk);

    return array('ok' => $done['ok'], 'error' => $done['error']);
}

/**
 * What a request asked in the tab is told of its talk, before its brief
 * (ws_talk_told_parts()): none for a request outside a talk.
 *
 * @param array $row ws_ai_requests
 * @return string[]
 */
function pg_design_ai_tab_told($row)
{
    $channel = (((int) ($row['channel_id'] ?? 0) > 0) && function_exists('ws_talk_told_parts')) ? ws_channel((int) $row['channel_id']) : null;
    $asker = ws_channel_is_assistant_talk($channel) ? ws_ai_viewer((int) $row['requested_by']) : null;

    return $asker ? ws_talk_told_parts($asker, $channel, $row, ((string) $row['agent'] === 'claude')) : array();
}
