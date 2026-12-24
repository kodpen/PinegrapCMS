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
 */
function pg_design_ai_tab_answer($row, $text)
{
    $channel = ((int) ($row['channel_id'] ?? 0) > 0) ? ws_channel((int) $row['channel_id']) : null;

    if (!ws_channel_is_assistant_talk($channel) || (trim((string) $text) === '')) {
        return;
    }

    $config = ((string) $row['agent'] === 'ai') ? ws_ai_config() : ws_claude_config();
    $writer = ws_talk_answer_writer(ws_ai_viewer((int) $row['requested_by']), $channel);

    if (!$writer || ((int) ($config['app_id'] ?? 0) <= 0)) {
        return;
    }

    $sent = ws_talk_answer_send($writer, $channel, $row, (string) $text, array('app_id' => (int) $config['app_id']));

    if ($sent['ok']) {
        db("UPDATE ws_ai_requests SET reply_message_id = '" . (int) $sent['message_id'] . "' WHERE id = '" . (int) $row['id'] . "'");
    }
}

/**
 * The talk's lines as the tab draws them, oldest first. A line of anybody
 * but the talk's person or an assistant is left out. A line asked on the
 * tab's page since the last New conversation is "here": the person's line
 * of a request is drawn as its card (request), and the answer that card
 * shows is left out. A system line just after a New conversation is the
 * mark. Pure.
 *
 * @param array[] $rows      oldest first: id, sender_kind, sender_id, text, asked_place, label, created_at, cards
 * @param int     $person_id the talk's person
 * @param string  $here      pg_design_ai_tab_place() of the tab's page
 * @param int     $floor     the talk's last New conversation (ws_channel_floor())
 * @param array   $requests  question message id => request id, design requests only
 * @param int[]   $merged    answer ids a card of the page shows
 * @param int[]   $marks     system line ids that start a conversation
 * @return array[] id, from (me | ai | note), text, at, place, label, here, past, request, mark, cards, pieces
 */
function pg_design_ai_tab_lines($rows, $person_id, $here, $floor, $requests, $merged, $marks)
{
    $out = array();
    $merged = array_flip(array_map('intval', (array) $merged));
    $marks = array_flip(array_map('intval', (array) $marks));

    foreach ((array) $rows as $row) {
        $id = (int) $row['id'];
        $kind = (string) $row['sender_kind'];

        if (($kind === 'user') && ((int) $row['sender_id'] !== (int) $person_id)) {
            continue;
        }

        $place = (string) ($row['asked_place'] ?? '');
        $past = ($id <= (int) $floor);
        $at_here = !$past && ($place !== '') && ($place === (string) $here);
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
            'past'    => $past,
            'request' => $request,
            'mark'    => ($kind === 'system') && isset($marks[$id]),
            'cards'   => array_values((array) ($row['cards'] ?? array())),
            'pieces'  => (string) ($row['pieces'] ?? ''),
        );
    }

    return $out;
}

/**
 * The system lines of a talk that start a conversation: the first line
 * after each kept version's last.
 *
 * @param int $channel_id
 * @return int[]
 */
function pg_design_ai_tab_marks($channel_id)
{
    if (!ws_eras_ready()) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT (SELECT MIN(m.id) FROM ws_messages m WHERE m.channel_id = e.channel_id AND m.id > e.last_message_id)
        FROM ws_channel_eras e WHERE e.channel_id = '" . (int) $channel_id . "'"));
}

/**
 * The read-only cards of a talk's answers drawn outside their place: a
 * record's change (ws_talk_card()) and a page's proposals, one card a
 * request ("Design proposal · Home page").
 *
 * @param int[]   $answer_ids
 * @param array[] $designs answer id => ws_ai_requests row of a design request
 * @return array answer id => [title, state, waiting, rows]
 */
function pg_design_ai_tab_cards($answer_ids, $designs)
{
    $cards = array();
    $states = array('pending' => lang('Waiting'), 'applied' => lang('Applied'), 'dismissed' => lang('Dismissed'));

    foreach ($answer_ids ? (array) db_items("SELECT message_id, record_type, action, record_id, fields, status FROM ws_ai_changes
        WHERE message_id IN (" . implode(',', array_map('intval', $answer_ids)) . ") ORDER BY id") : array() as $change) {
        $card = ws_talk_card($change);
        $card['waiting'] = ($card['state'] === 'pending');
        $card['state'] = $states[$card['state']] ?? $card['state'];
        $card['rows'] = array_slice($card['rows'], 0, PG_DESIGN_AI_TAB_CARD_ROWS);
        $cards[(int) $change['message_id']][] = $card;
    }

    foreach ((array) $designs as $answer_id => $request) {
        $rows = (array) db_items("SELECT page_id, summary, status FROM design_proposals
            WHERE request_id = '" . (int) $request['id'] . "' AND " . PG_DESIGN_AI_ROWS . " ORDER BY id LIMIT " . PG_DESIGN_AI_TAB_CARD_ROWS);

        if (!$rows) {
            continue;
        }

        $page = pg_design_ai_page((int) $request['page_id']);
        $cards[(int) $answer_id][] = array(
            'title' => lang(array('string' => 'Design proposal · {var:1}', 'vars' => $page ? (string) $page['page_name'] : (string) $request['page_id'])),
            'state' => $states[(string) $rows[0]['status']] ?? (string) $rows[0]['status'],
            'waiting' => ((string) $rows[0]['status'] === 'pending'),
            'rows'  => array_map(function ($row) {
                return pg_design_ai_first_words((string) $row['summary'], 160);
            }, $rows),
        );
    }

    return $cards;
}

/**
 * The pieces each answer made that the tab does not draw: its pictures,
 * videos, documents, designs and link buttons, read as the Workspace's talk
 * reads them (ws_talk_extras()), counted by kind.
 *
 * @param array   $viewer  ws_viewer()
 * @param array[] $rows    ws_messages rows (id, body)
 * @param int[]   $answers the answers' ids
 * @return array answer id => kind => count, only answers with any
 */
function pg_design_ai_tab_piece_counts($viewer, $rows, $answers)
{
    if (!$answers || !function_exists('ws_talk_extras')) {
        return array();
    }

    $lines = array();

    foreach ($answers as $id) {
        $lines[] = array('id' => (int) $id, 'mine' => false, 'quiet' => false);
    }

    $out = array();

    foreach (ws_talk_extras($viewer, $rows, array(), $lines) as $line) {
        $counts = array();

        foreach (array('pictures', 'videos', 'documents', 'designs', 'links') as $kind) {
            $counts[$kind] = count((array) ($line[$kind] ?? array()));
        }

        if (array_sum($counts) > 0) {
            $out[(int) $line['id']] = $counts;
        }
    }

    return $out;
}

/**
 * The words naming an answer's pieces the tab does not draw ("2 pictures
 * · 1 link"); '' with none. Pure.
 *
 * @param array $counts kind => count (pictures, videos, documents, designs, links)
 * @return string
 */
function pg_design_ai_tab_pieces_text($counts)
{
    $n = array();

    foreach (array('pictures', 'videos', 'documents', 'designs', 'links') as $kind) {
        $n[$kind] = max(0, (int) ($counts[$kind] ?? 0));
    }

    // Each kind's words written out, so the translation check finds them.
    $words = array(
        'pictures'  => ($n['pictures'] === 1) ? lang('1 picture') : lang(array('string' => '{var:1} pictures', 'vars' => (string) $n['pictures'])),
        'videos'    => ($n['videos'] === 1) ? lang('1 video') : lang(array('string' => '{var:1} videos', 'vars' => (string) $n['videos'])),
        'documents' => ($n['documents'] === 1) ? lang('1 document') : lang(array('string' => '{var:1} documents', 'vars' => (string) $n['documents'])),
        'designs'   => ($n['designs'] === 1) ? lang('1 design') : lang(array('string' => '{var:1} designs', 'vars' => (string) $n['designs'])),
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
 * since the last New conversation (or, with $past, the ones before it),
 * before line `$before` (0: the newest), the cards of those asked on the
 * page, and whether earlier ones are left.
 *
 * @param array $viewer  ws_viewer()
 * @param array $talk    pg_design_ai_tab_talk()
 * @param int   $page_id
 * @param int   $before
 * @param bool  $past
 * @return array lines (oldest first), requests (newest first, pg_design_ai_request_present()), more
 */
function pg_design_ai_tab_page($viewer, $talk, $page_id, $before = 0, $past = false)
{
    $channel_id = (int) $talk['id'];
    $floor = ws_channel_floor($channel_id);
    $rows = (array) db_items("SELECT id, sender_kind, sender_id, body, file_name, asked_place, created_at FROM ws_messages
        WHERE channel_id = '" . $channel_id . "' AND deleted_at = 0 AND id " . ($past ? '<=' : '>') . " '" . $floor . "'"
        . (((int) $before > 0) ? " AND id < '" . (int) $before . "'" : '') . "
        ORDER BY id DESC LIMIT " . (PG_DESIGN_AI_TAB_LINES + 1));
    $more = (count($rows) > PG_DESIGN_AI_TAB_LINES);
    $rows = array_reverse(array_slice($rows, 0, PG_DESIGN_AI_TAB_LINES));

    $questions = array();

    foreach ($rows as $row) {
        if ($row['sender_kind'] === 'user') {
            $questions[] = (int) $row['id'];
        }
    }

    $by_question = array();
    $designs = array();
    $merged = array();
    $here = pg_design_ai_tab_place($page_id);
    $present = array();

    foreach ($questions ? (array) db_items("SELECT * FROM ws_ai_requests
        WHERE channel_id = '" . $channel_id . "' AND message_id IN (" . implode(',', $questions) . ") ORDER BY id DESC") : array() as $request) {
        if (!pg_design_ai_is_design_request($request)) {
            continue;
        }

        $by_question[(int) $request['message_id']] = (int) $request['id'];

        if ((int) $request['reply_message_id'] > 0) {
            $designs[(int) $request['reply_message_id']] = $request;
        }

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

    $cards = pg_design_ai_tab_cards($answers, $designs);
    $pieces = pg_design_ai_tab_piece_counts($viewer, $rows, $answers);
    $requests = array();

    foreach ($rows as &$row) {
        $tag = (string) $row['asked_place'];

        if (($tag !== '') && !isset($labels[$tag])) {
            $labels[$tag] = ws_talk_place_label($tag, $viewer);
        }

        $row['label'] = ($tag !== '') ? $labels[$tag] : '';
        $row['text'] = ws_ai_text($viewer, (string) $row['body'], $refs, PG_DESIGN_AI_TAB_TEXT);

        if ((trim($row['text']) === '') && ((string) $row['file_name'] !== '')) {
            $row['text'] = (string) $row['file_name'];
        }

        // A card of the page shows its answer and its proposals itself.
        $request = $present[(int) $row['id']] ?? null;

        if ($request && !$past && ($tag === $here)) {
            $merged[] = (int) $request['reply_message_id'];
            $requests[] = pg_design_ai_request_present($request, (int) $viewer['id']);
        }

        $row['cards'] = $cards[(int) $row['id']] ?? array();
        $row['pieces'] = isset($pieces[(int) $row['id']]) ? pg_design_ai_tab_pieces_text($pieces[(int) $row['id']]) : '';
    }

    unset($row);

    $lines = pg_design_ai_tab_lines($rows, (int) $talk['created_by'], $here, $floor, $by_question, $merged, pg_design_ai_tab_marks($channel_id));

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
 * What the tab knows of the talk beside its lines: its assistant, the
 * page's place and its words, the lines of the conversations before the
 * last New conversation, and the Context of the next request
 * (ws_talk_context()) with the assistant's window.
 *
 * @param array      $viewer
 * @param array|null $talk
 * @param string     $agent
 * @param int        $page_id
 * @return array
 */
function pg_design_ai_tab_head($viewer, $talk, $agent, $page_id)
{
    $here = pg_design_ai_tab_place($page_id);
    $floor = $talk ? ws_channel_floor((int) $talk['id']) : 0;

    return array(
        'agent'      => (string) $agent,
        'id'         => $talk ? (int) $talk['id'] : 0,
        'here'       => $here,
        'here_label' => (is_array($viewer) && function_exists('ws_talk_place_label')) ? ws_talk_place_label($here, $viewer) : '',
        'floor'      => $floor,
        'previous'   => ($floor > 0) ? (int) db_value("SELECT COUNT(*) FROM ws_messages
            WHERE channel_id = '" . (int) $talk['id'] . "' AND id <= '" . $floor . "' AND deleted_at = 0 AND sender_kind <> 'system'") : 0,
        'window'     => function_exists('ws_talk_window') ? ws_talk_window($agent) : 0,
        'context'    => $talk ? ws_talk_context($talk, $viewer) : null,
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
 * @param bool   $past
 * @param bool   $lines   false: the head alone
 * @return array talk (the newest only), lines, requests, more
 */
function pg_design_ai_tab_state($user, $agent, $page_id, $before = 0, $past = false, $lines = true)
{
    $viewer = pg_design_ai_tab_viewer($user);
    $talk = ($agent !== '') ? pg_design_ai_tab_talk($viewer, $agent) : null;
    $page = ($talk && $lines) ? pg_design_ai_tab_page($viewer, $talk, $page_id, $before, $past) : array('lines' => array(), 'requests' => array(), 'more' => false);

    return ((((int) $before === 0) && !$past) ? array('talk' => pg_design_ai_tab_head($viewer, $talk, $agent, $page_id)) : array()) + $page;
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

    return $asker ? ws_talk_told_parts($asker, $channel, $row, ((string) $row['agent'] !== 'ai')) : array();
}
