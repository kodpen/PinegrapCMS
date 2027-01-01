<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A page's content or design asked in the panel's or the Workspace's talk
 * with an assistant: the talk's assistant starts the Studio's own request
 * for the page (pg_design_ai_ask(), scope Page) on the person's line, so the
 * same tools, operations, server checks and allowance run as in the Studio.
 * The request's proposals are cards under its answer in the talk, applied,
 * dismissed and taken back through the Workspace card's own calls
 * (pg_design_ai_ws_action()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The prefix of a design proposal's card id in the talk, apart from a record's change. */
define('PG_DESIGN_AI_TALK_CARD', 'design:');

/**
 * Why a page's change asked in a talk is not started, '' when it is. The
 * permission is said first: a person without it is never asked which page.
 * Pure but for lang().
 *
 * @param bool $may_design pg_design_ai_editor_config() enabled for the asker
 * @param int  $page_id    the page the assistant names, 0 for none
 * @param bool $page_found the page is there
 * @return string
 */
function pg_design_ai_reach_refusal($may_design, $page_id, $page_found)
{
    if (!$may_design) {
        return lang('Changing a page\'s content this way needs the Page design permission.');
    }

    if ((int) $page_id <= 0) {
        return lang('Ask which page should change: no page was named.');
    }

    return $page_found ? '' : lang('That page is not there any more.');
}

/**
 * What pg_design_ai_reach_start() checks before it writes anything, so a
 * rehearsal refuses what the start would.
 *
 * @param array $row     ws_ai_requests: the talk's request
 * @param int   $page_id
 * @return array error ('' when the page's change may be asked), asker
 */
function pg_design_ai_reach_check($row, $page_id)
{
    $channel = ((int) ($row['channel_id'] ?? 0) > 0) ? ws_channel((int) $row['channel_id']) : null;

    if (!ws_channel_is_assistant_talk($channel) || ((int) ($row['message_id'] ?? 0) <= 0) || ((int) ($row['note_id'] ?? 0) > 0) || ((int) ($row['task_id'] ?? 0) > 0)
        || pg_design_ai_is_design_request($row)) {
        return array('error' => lang('A page is changed this way only from a talk with an assistant.'), 'asker' => null);
    }

    $asker = ws_ai_viewer((int) $row['requested_by']);
    $config = $asker ? pg_design_ai_editor_config($asker) : array();
    $page = ((int) $page_id > 0) ? pg_design_ai_page((int) $page_id) : null;

    return array('error' => pg_design_ai_reach_refusal(!empty($config['enabled']), (int) $page_id, (bool) $page), 'asker' => $asker);
}

/**
 * Starts the Studio's request for a page from a request of the person's
 * talk: the asker's words on the page, with scope Page, on the talk's line
 * that asked. The request runs as one asked over the API with no Studio
 * open; its answer becomes the talk's next line with its proposals' cards.
 *
 * @param array  $row     ws_ai_requests: the talk's request
 * @param int    $page_id
 * @param string $words   what should change on the page
 * @return array ok, error, request_id
 */
function pg_design_ai_reach_start($row, $page_id, $words)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'request_id' => 0);
    };

    $checked = pg_design_ai_reach_check($row, $page_id);

    if ($checked['error'] !== '') {
        return $fail($checked['error']);
    }

    $asker = $checked['asker'];

    $asked = pg_design_ai_ask($asker, array(
        'page_id' => (int) $page_id,
        'scope'   => 'page',
        'agent'   => (string) $row['agent'],
        'prompt'  => (string) $words,
    ), array('channel_id' => (int) $row['channel_id'], 'message_id' => (int) $row['message_id']));

    if (!$asked['ok']) {
        // Stopped because the application lacks Page design: the card under
        // the answer asks for it. Assistants switched off for the person is
        // the person's own right, and asks for nothing.
        $permission = pg_design_ai_may_use($asker) ? pg_design_ai_permission((string) $row['agent']) : null;

        return $fail($asked['error'] . (($permission && ws_ai_permission_keep($row, $permission['lacking'])) ? ' ' . ws_ai_permission_note() : ''));
    }

    return array('ok' => true, 'error' => '', 'request_id' => (int) $asked['request']['id']);
}

/**
 * The id a design proposal's card carries in the talk. Pure.
 *
 * @param int $proposal_id
 * @return string
 */
function pg_design_ai_talk_card_id($proposal_id)
{
    return PG_DESIGN_AI_TALK_CARD . (int) $proposal_id;
}

/**
 * The design proposal a card's id names, 0 for a record's change. Pure.
 *
 * @param mixed $card_id
 * @return int
 */
function pg_design_ai_talk_proposal_of($card_id)
{
    if (!is_string($card_id) || !preg_match('/^' . preg_quote(PG_DESIGN_AI_TALK_CARD, '/') . '([1-9][0-9]*)$/', $card_id, $match)) {
        return 0;
    }

    return (int) $match[1];
}

/**
 * A design proposal as the talk's card draws it, in the shape of a record's
 * change (ws_talk_change_card()): the summary, "4 changes on Home", a line
 * a details operation, "Rewrites the whole page", the server's check and the
 * browser's line; Apply where the saved page takes it, otherwise the line
 * that sends it to the Studio. Decided: one quiet line, with Take back while
 * the page is as the change left it. Pure but for lang().
 *
 * @param array  $proposal   pg_design_ai_proposal_present(), with design_details
 *                           (its operations hold design details)
 * @param bool   $revertible pg_design_ai_revertible()
 * @param string $decided    the time it was decided, as the talk writes it
 * @param string $open_url   the Studio on the proposal, '' for none
 * @param bool   $may        the reader changes pages: without it no button
 * @param string $by         who decided it, '' where it is not known
 * @return array
 */
function pg_design_ai_talk_card($proposal, $revertible, $decided, $open_url, $may = true, $by = '')
{
    $status = (string) ($proposal['status'] ?? 'pending');
    $page = (string) ($proposal['page_name'] ?? '');
    $count = (int) ($proposal['ops_count'] ?? 0);
    $texts = array();
    $design = false;

    if ((string) ($proposal['summary'] ?? '') !== '') {
        $texts[] = pg_design_ai_first_words((string) $proposal['summary'], 160);
    }

    if ($count > 0) {
        $texts[] = ($count === 1)
            ? lang(array('string' => '1 change on {var:1}', 'vars' => array($page)))
            : lang(array('string' => '{var:1} changes on {var:2}', 'vars' => array($count, $page)));
    }

    // Which designs show it, when that is not the open one alone.
    if ((string) ($proposal['designs_told'] ?? '') !== '') {
        $texts[] = (string) $proposal['designs_told'];
    }

    // The rules of the page's CSS that go, change and are added; the ones
    // that go stand by name, a long list after the other lines.
    $rules = array();

    foreach ((array) ($proposal['css'] ?? array()) as $css) {
        $long = (count($css['rules']) > PG_DESIGN_AI_TAB_CARD_ROWS);
        $texts[] = $css['line'] . ': ' . implode(' · ', array_slice($css['rules'], 0, $long ? 3 : PG_DESIGN_AI_TAB_CARD_ROWS)) . ($long ? ' …' : '');
        $rules = ($long && ($css['kind'] === 'lost')) ? $css['rules'] : $rules;
    }

    foreach ((array) ($proposal['details'] ?? array()) as $detail) {
        $texts[] = (string) ($detail['line'] ?? '');
        $design = $design || ((string) ($detail['kind'] ?? '') === 'design');
    }

    $design = $design || !empty($proposal['design_details']);

    if (!empty($proposal['whole_page'])) {
        $texts[] = lang('Rewrites the whole page');
    }

    // Looked at again once applied: what stands now is told, not the check
    // of the proposal.
    $found = ($status === 'applied') ? ($proposal['found'] ?? null) : null;

    foreach ($found ? array('browser') : array('check', 'browser') as $key) {
        if (is_array($proposal[$key] ?? null) && ((string) ($proposal[$key]['line'] ?? '') !== '')) {
            $texts[] = (string) $proposal[$key]['line'];
        }
    }

    $rows = array();

    foreach ($texts as $text) {
        if ($text !== '') {
            $rows[] = array('label' => '', 'from' => '', 'to' => $text, 'html' => '');
        }
    }

    // Folded past the first rows, every rule that goes can be read, and
    // the lines past them with it.
    $more = $rules ? 0 : max(0, count($rows) - PG_DESIGN_AI_TAB_CARD_ROWS);
    $rows = $rules ? $rows : array_slice($rows, 0, PG_DESIGN_AI_TAB_CARD_ROWS);

    foreach ($rules as $rule) {
        $rows[] = array('label' => lang('Goes from the page\'s CSS'), 'from' => '', 'to' => $rule, 'html' => '');
    }

    // Design details, a palette block, a bound list and a shared component
    // are applied in the Studio alone (pg_design_ai_apply_plan()).
    $studio = $design || !empty($proposal['studio_only']) || ((int) ($proposal['component_id'] ?? 0) > 0);
    $open = in_array($status, array('pending', 'stale'), true);
    // Deleted or in the Recycle Bin since: nothing to open or apply.
    $gone = !empty($proposal['gone']);
    $line = '';
    $shown = $status;

    if ($status === 'applied') {
        $line = ws_talk_decided_line('Applied', $by, ((string) ($proposal['applied_to'] ?? '') === 'page') ? $decided : '');
    } elseif ($status === 'dismissed') {
        $line = ws_talk_decided_line('Dismissed', $by, $decided);
    } elseif ($status === 'reverted') {
        $shown = 'undone';
        $line = ws_talk_decided_line('Undone', $by, $decided);
    } elseif ($status === 'stale') {
        $shown = 'failed';
        $line = lang('No longer fits the page; ask again.');
    } elseif ($status === 'failed') {
        $line = ((string) ($proposal['error'] ?? '') !== '') ? (string) $proposal['error'] : lang('It could not be applied.');
    }

    $elsewhere = '';

    if ($status === 'pending') {
        $elsewhere = $gone ? lang('The page is not there any more: it was deleted or put in the Recycle Bin.') : ($studio ? lang('Open the page in the Page Design Studio to apply it.') : '');
    }

    return array(
        'id'          => pg_design_ai_talk_card_id((int) ($proposal['id'] ?? 0)),
        'ask'         => 'design',
        'does'        => $studio
            ? lang('Open the page in the Page Design Studio to apply it.')
            : ($gone ? $elsewhere : lang('Writes this change to the page. It can be undone until the page is saved again.')),
        'icon'        => 'bi-palette',
        'kind'        => lang('Design proposal'),
        'action'      => '',
        'name'        => $page,
        'record_html' => '',
        'rows'        => $rows,
        'more'        => $more,
        'fold'        => $rules ? PG_DESIGN_AI_TAB_CARD_ROWS : 0,
        'hidden'      => false,
        'warning'     => '',
        'status'      => $shown,
        'line'        => $line,
        'found'       => $found,
        'can_apply'   => ($status === 'pending') && !$studio && !$gone && $may,
        'can_dismiss' => $open && $may,
        'can_undo'    => $may && ($status === 'applied') && ((string) ($proposal['applied_to'] ?? '') === 'page') && $revertible,
        'no_right'    => (!$may && ($status === 'pending')) ? lang('Only designers can apply a page change an assistant proposes.') : '',
        'elsewhere'   => $elsewhere,
        'compare'     => array(),
        'open_url'    => ($may && !$gone) ? (string) $open_url : '',
        'open'        => lang('Open in the Studio'),
    );
}

/**
 * The design proposals' cards of the talk's answers, read once for all the
 * requests given: request id => cards, in the order they were made.
 *
 * @param int[] $request_ids design requests of the talk
 * @param array $viewer
 * @return array request id => array[] pg_design_ai_talk_card()
 */
function pg_design_ai_talk_cards($request_ids, $viewer)
{
    $ids = array_values(array_filter(array_map('intval', (array) $request_ids)));
    $out = array();

    if (!$ids) {
        return $out;
    }

    $rows = (array) db_items("SELECT * FROM design_proposals
        WHERE request_id IN (" . implode(',', $ids) . ") AND " . PG_DESIGN_AI_ROWS . " ORDER BY id");
    $pages = pg_design_ai_talk_pages($rows);
    $people = ws_people(array_filter(array_map('intval', array_column($rows, 'decided_by'))));

    foreach ($rows as $row) {
        $out[(int) $row['request_id']][] = pg_design_ai_talk_row_card($row, $viewer, $pages[(int) $row['page_id']] ?? array(), $people);
    }

    return $out;
}

/**
 * The pages of a talk's proposals, read once for all of them.
 *
 * @param array[] $rows design_proposals
 * @return array page id => page_id, page_name, gone (in the Recycle Bin)
 */
function pg_design_ai_talk_pages($rows)
{
    $ids = array_unique(array_filter(array_map('intval', array_column((array) $rows, 'page_id'))));
    $out = array();

    if (!$ids) {
        return $out;
    }

    $binned = array_map('intval', pg_recycle_bin_folder_ids());

    foreach ((array) db_items("SELECT page_id, page_name, page_folder FROM page WHERE page_id IN (" . implode(',', $ids) . ")") as $page) {
        $out[(int) $page['page_id']] = array('page_id' => (int) $page['page_id'], 'page_name' => (string) $page['page_name'], 'gone' => in_array((int) $page['page_folder'], $binned, true));
    }

    return $out;
}

/**
 * The card of one proposal of a talk.
 *
 * @param array $row    design_proposals
 * @param array $viewer
 * @param array $page   its entry of pg_design_ai_talk_pages(), empty when the
 *                      page is deleted
 * @param array $people ws_people() of who decided them
 * @return array pg_design_ai_talk_card()
 */
function pg_design_ai_talk_row_card($row, $viewer, $page, $people)
{
    $present = pg_design_ai_proposal_present($row, false, $page);
    // As the apply reads them (pg_design_ai_apply_plan()): the stored
    // operations, not only the details the card can show.
    $present['design_details'] = pg_design_ai_details_kinds(json_decode((string) $row['ops'], true))['design'];
    $present['gone'] = ((int) $row['page_id'] > 0) && in_array((string) $row['status'], array('pending', 'applied', 'stale'), true) && (!$page || !empty($page['gone']));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_after_look.php');
    $card = 'design:' . (int) $row['id'];
    $present['found'] = ((string) $row['status'] === 'applied') ? (ws_after_look_found((int) $viewer['id'], array($card => (int) $row['request_id']))[$card] ?? null) : null;
    $decided = ((int) $row['decided_at'] > 0) ? ws_time_label((int) $row['decided_at']) : '';
    $url = ((string) $present['edit_url'] !== '') ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/' . (string) $present['edit_url'] : '';

    $card = pg_design_ai_talk_card($present, pg_design_ai_revertible($row), $decided, $url, pg_design_ai_user_may($viewer), (string) ($people[(int) $row['decided_by']]['name'] ?? ''));

    // The page it wrote or put back a moment ago, for the screens that are
    // open (change_open_records.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_open_records.php');

    if (((int) $row['page_id'] > 0) && ((int) $row['decided_at'] >= time() - WS_CHANGE_OPEN_SECONDS)
        && (((string) $row['status'] === 'reverted') || (((string) $row['status'] === 'applied') && ((string) $row['applied_to'] === 'page')))) {
        $card['changed'] = array(array('kind' => 'page', 'id' => (int) $row['page_id']));
    }

    return $card;
}

/**
 * The design proposals' cards of a talk's answers: those that stand under
 * the answer itself (asked in the talk, on a task or in a note), and those
 * of a page's request the answer closes, which stand under no message.
 *
 * @param int[] $answers  the answers' message ids
 * @param array $requests answer id => the design request it closes
 * @param array $viewer
 * @return array answer id => array[] pg_design_ai_talk_card()
 */
function pg_design_ai_answer_cards($answers, $requests, $viewer)
{
    $ids = array_values(array_filter(array_map('intval', (array) $answers)));
    $by_request = array_flip(array_filter(array_map('intval', (array) $requests)));
    $out = array();

    if (!$ids) {
        return $out;
    }

    $rows = (array) db_items("SELECT * FROM design_proposals
        WHERE (message_id IN (" . implode(',', $ids) . ")" . ($by_request ? " OR request_id IN (" . implode(',', array_keys($by_request)) . ")" : '') . ")
            AND " . PG_DESIGN_AI_ROWS . " ORDER BY id");
    $pages = pg_design_ai_talk_pages($rows);
    $people = ws_people(array_filter(array_map('intval', array_column($rows, 'decided_by'))));

    foreach ($rows as $row) {
        $answer = in_array((int) $row['message_id'], $ids, true) ? (int) $row['message_id'] : (int) ($by_request[(int) $row['request_id']] ?? 0);
        $out[$answer][] = pg_design_ai_talk_row_card($row, $viewer, $pages[(int) $row['page_id']] ?? array(), $people);
    }

    return $out;
}

/**
 * Apply, Dismiss or Undo on a design card of the person's own talk:
 * the proposal must stand in that talk or come from a request of it; then the Workspace
 * card's own call decides it, with the person's rights. A page open in the
 * Studio is not written under anybody: the apply's refusal is the answer.
 *
 * @param array  $viewer      ws_viewer()
 * @param array  $talk        the talk
 * @param int    $proposal_id
 * @param string $decision    apply | dismiss | undo
 * @return array ok, error, card (pg_design_ai_talk_card() as it stands after)
 */
function pg_design_ai_talk_decide($viewer, $talk, $proposal_id, $decision)
{
    $actions = array('apply' => 'apply', 'dismiss' => 'dismiss', 'undo' => 'revert');
    $row = ((int) $proposal_id > 0) ? db_item("SELECT p.request_id, p.channel_id AS stands_in, r.channel_id FROM design_proposals p
        JOIN ws_ai_requests r ON r.id = p.request_id WHERE p.id = '" . (int) $proposal_id . "' LIMIT 1") : null;

    if (!isset($actions[$decision]) || !is_array($row) || !in_array((int) $talk['id'], array((int) $row['stands_in'], (int) $row['channel_id']), true)) {
        return array('ok' => false, 'error' => lang('That proposal could not be found.'), 'card' => null);
    }

    $done = pg_design_ai_ws_action($viewer, $actions[$decision], (int) $proposal_id);

    if (!$done['ok'] && !ws_talk_decision_over($decision, (string) db_value("SELECT status FROM design_proposals WHERE id = '" . (int) $proposal_id . "'"))) {
        return array('ok' => false, 'error' => $done['error'], 'card' => null);
    }

    $card = null;

    foreach ((array) (pg_design_ai_talk_cards(array((int) $row['request_id']), $viewer)[(int) $row['request_id']] ?? array()) as $one) {
        if ($one['id'] === pg_design_ai_talk_card_id($proposal_id)) {
            $card = $one;
        }
    }

    return array('ok' => true, 'error' => '', 'card' => $card);
}
