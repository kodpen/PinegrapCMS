<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a page's content and design, when an assistant is asked for it
 * on a task or in a note.
 *
 * The page tools run there as in a channel. What they propose stands in the
 * asker's own talk with that assistant, under a line that names the task or
 * the note, and is decided there (designer_ai_reach.php) with the right the
 * asker has at the press. The task's run and the note hold one link line:
 * who reads them may not read the page, so neither names it.
 *
 * Pinegrap AI's proposals are kept with the answer, Claude's before it
 * (POST /design/pages/{id}/proposals), under no message until then.
 *
 * Loaded by ws_ai_cards_load(). No table or column.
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
 * Why a page proposal of a task's or a note's request has no place now, ''
 * when it has one and for any other request: the asker has no talk with the
 * assistant, or may no longer read the task or the note, or it is locked.
 *
 * @param array      $row   ws_ai_requests
 * @param array|null $asker ws_ai_viewer() of the person who asked
 * @return string
 */
function ws_ai_page_place_refusal($row, $asker)
{
    $note_id = (int) ($row['note_id'] ?? 0);
    $task_id = (int) ($row['task_id'] ?? 0);

    if (($note_id <= 0) && ($task_id <= 0)) {
        return '';
    }

    if (!ws_ai_talk_holds($row, $asker)) {
        return lang('What is proposed has no place to stand: the person who asked has no talk with the assistant. Answer with text only.');
    }

    if ($note_id > 0) {
        $note = ws_note_for($asker, $note_id, 'view');

        return ($note && !ws_note_locked_by_owner($note)) ? '' : lang('The note could not be found.');
    }

    $task = ws_task($task_id);

    return ($task && ws_can_see_task($asker, $task)) ? '' : lang('The task could not be found, or the person who asked may no longer see it.');
}

/**
 * Why a page may not be proposed for a request now, '' when it may: on a
 * task and in a note the asker changes pages, and the proposal has a place.
 *
 * @param array $row ws_ai_requests
 * @return string
 */
function ws_ai_page_propose_refusal($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    if (((int) ($row['note_id'] ?? 0) <= 0) && ((int) ($row['task_id'] ?? 0) <= 0)) {
        return '';
    }

    $asker = ws_ai_viewer((int) $row['requested_by']);

    return pg_design_ai_user_may($asker) ? ws_ai_page_place_refusal($row, $asker) : lang('Only designers can ask an assistant to change a page.');
}

/**
 * Checks an answer's page proposals before anything of it is written.
 *
 * @param array   $row
 * @param array[] $pages the conversation's: page_id, ops, summary
 * @return string what is wrong, '' for nothing
 */
function ws_ai_pages_check($row, $pages)
{
    if (!$pages || !ws_design_ai()) {
        return '';
    }

    foreach ($pages as $page) {
        $check = pg_design_ai_proposal_create(array('page_id' => (int) $page['page_id'], 'ops' => $page['ops'], 'request' => $row, 'dry_run' => true));

        if (!$check['ok']) {
            return (string) $check['error'];
        }
    }

    return ws_ai_page_place_refusal($row, ws_ai_viewer((int) $row['requested_by']));
}

/**
 * The proposals of a request that stand under no message yet.
 *
 * @param int $request_id
 * @return int
 */
function ws_ai_pages_unplaced($request_id)
{
    return ws_design_ai() ? (int) db_value("SELECT COUNT(*) FROM design_proposals
        WHERE request_id = '" . (int) $request_id . "' AND message_id = 0 AND " . PG_DESIGN_AI_ROWS) : 0;
}

/**
 * Puts a request's page proposals under a line of the asker's talk. The
 * answer stands elsewhere, so a proposal without a summary takes its words.
 *
 * @param array   $row
 * @param string  $text    the answer
 * @param array[] $pages   Pinegrap AI's, still to be kept
 * @param int     $line_id
 * @param int     $app_id
 */
function ws_ai_pages_place($row, $text, $pages, $line_id, $app_id)
{
    $line = ((int) $line_id > 0) ? ws_message((int) $line_id) : null;

    if (!$line || !ws_design_ai()) {
        return;
    }

    foreach ($pages as $index => $page) {
        if ((string) ($page['summary'] ?? '') === '') {
            $pages[$index]['summary'] = pg_design_ai_first_words(pg_design_ai_answer_words($text), 300);
        }
    }

    if ($pages) {
        pg_design_ai_store_proposals($row, $pages, (string) $row['agent'], (int) $app_id, (int) $line['channel_id'], (int) $line['id']);
    }

    pg_design_ai_attach((int) $row['id'], (int) $line['channel_id'], (int) $line['id']);
}

/**
 * Sets aside a request's proposals that got no line: nobody could decide them.
 *
 * @param int $request_id
 */
function ws_ai_pages_drop($request_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

    db("UPDATE design_proposals SET status = 'dismissed', decided_at = '" . time() . "'
        WHERE request_id = '" . (int) $request_id . "' AND message_id = 0 AND status = 'pending' AND " . PG_DESIGN_AI_ROWS);
}

/**
 * Keeps the answer of a run on a task, once, with its page proposals in the
 * asker's talk.
 *
 * @param array   $row
 * @param string  $text
 * @param array[] $pages   ws_ai_pages_place()
 * @param array   $options app_id, via_client_id of the assistant's words
 * @return bool ws_task_delegation_answer()
 */
function ws_ai_task_answer($row, $text, $pages, $options)
{
    $text = ws_answer_tags_said($text, (int) $row['requested_by'], (int) $row['channel_id']);
    $count = count($pages) + ws_ai_pages_unplaced((int) $row['id']);
    $asker = ($count > 0) ? ws_ai_viewer((int) $row['requested_by']) : null;
    $placed = ($count > 0) && (ws_ai_page_place_refusal($row, $asker) === '');

    if (($count > 0) && !$placed) {
        $text = ws_ai_new_worded($text, lang('No proposal stands under this answer.'));
    }

    if (!ws_task_delegation_answer($row, $text)) {
        return false;
    }

    if ($count > 0) {
        $line = $placed ? ws_ai_task_talk_post($row, $asker, $options) : 0;

        if ($line > 0) {
            ws_ai_pages_place($row, $text, $pages, $line, (int) ($options['app_id'] ?? 0));
        } else {
            ws_ai_pages_drop((int) $row['id']);
        }
    }

    return true;
}

/**
 * Writes the line of the asker's talk a task's page proposals stand under.
 *
 * @param array $row
 * @param array $asker
 * @param array $options
 * @return int the line's message id, 0 when it could not be written
 */
function ws_ai_task_talk_post($row, $asker, $options)
{
    $asked = trim(mb_substr(preg_replace('/\s+/u', ' ', ws_plain_text($asker, (string) $row['note_text'])), 0, 300));
    $tag = '<#task:' . (int) $row['task_id'] . '>';

    return ws_ai_talk_line_send($row, $asker, ($asked !== '')
        ? lang(array('string' => 'Asked on the task {var:1}: {var:2}', 'vars' => array($tag, $asked)))
        : lang(array('string' => 'Asked on the task {var:1}', 'vars' => $tag)), $options);
}

/**
 * Where the page proposals of requests stand, read once for all of them.
 *
 * @param int[] $request_ids
 * @return array request id => channel_id, message_id, count
 */
function ws_ai_pages_places($request_ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $request_ids)));
    $out = array();

    if (!$ids || !ws_design_ai()) {
        return $out;
    }

    foreach ((array) db_items("SELECT request_id, channel_id, message_id, COUNT(*) AS proposals FROM design_proposals
        WHERE request_id IN (" . implode(',', $ids) . ") AND message_id > 0 AND " . PG_DESIGN_AI_ROWS . "
        GROUP BY request_id, channel_id, message_id") as $row) {
        $out[(int) $row['request_id']] = array('channel_id' => (int) $row['channel_id'], 'message_id' => (int) $row['message_id'], 'count' => (int) $row['proposals']);
    }

    return $out;
}

/**
 * The line a task's run ends with where it proposed a page: a link to the
 * cards for the asker, whose talk nobody else opens, and the sentence for
 * everybody else.
 *
 * @param array      $viewer
 * @param array      $row
 * @param array|null $place an entry of ws_ai_pages_places()
 * @return string '' for a run without one
 */
function ws_ai_task_page_line($viewer, $row, $place)
{
    if (!$place) {
        return '';
    }

    $words = ws_ai_note_line_words($row, (int) $place['count']);

    return ((int) $row['requested_by'] === (int) $viewer['id']) ? ws_ai_talk_line_link($words, (int) $place['channel_id'], (int) $place['message_id']) : $words;
}

/**
 * What Pinegrap AI is told of changing a page from a task or a note. Pure.
 *
 * @param string $name the person who asked
 * @return string
 */
function ws_ai_page_place_rule($name)
{
    return '- A change of a page made with the page tools (page_set, page_css and the others) is a proposal too: it waits in the talk of ' . $name
        . ' with you, and the site adds a line with the link to it under your answer. Others read this answer and may not read the page: say in one short sentence that you propose a change of the page, without its name or its words.';
}

/**
 * What Claude's brief says of it, nothing where the asker changes no page.
 *
 * @param array $row
 * @param array $asker
 * @return string[]
 */
function ws_claude_page_place_told($row, $asker)
{
    if (!ws_design_ai() || !pg_design_ai_user_may($asker) || !ws_ai_talk_holds($row, $asker)) {
        return array();
    }

    $id = (int) $row['id'];

    return array('A page of a visual design (a <#page:ID> tag): read it with GET /design/pages/{ID}?request=' . $id . ' and propose its change with POST /design/pages/{ID}/proposals and "request_id": ' . $id
        . ', before you answer. The proposal waits in the talk of the person who asked with you, and the site adds a line with the link to it under your answer. Others read this answer and may not read the page: say in one short sentence that you propose a change of the page, without its name or its words.');
}
