<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Claude's halves of what Pinegrap AI leaves under an answer in
 * a person's talk with it:
 *
 * - POST /workspace/claude/requests/{id}/document: a document, as
 *   write_document keeps it (assistant_talk_results.php): in the request's
 *   work file, never as a file or a row, until the person saves or sends it;
 * - POST /workspace/claude/requests/{id}/work: the rows of the work list
 *   under the answer (what was read, searched, proposed); a report read
 *   gives the answer its link button to the report's screen, as
 *   read_report does for Pinegrap AI;
 * - POST /workspace/claude/requests/{id}/voice: a voice message, as
 *   send_voice_message sends it into the talk (voice_talk.php), when the
 *   person's message asks for one;
 * - POST /workspace/claude/requests/{id}/feedback: a message to Kodpen, as
 *   draft_feedback drafts it (ai_feedback.php); the person sends it.
 *
 * These write the request's work file, the voice message a line of the talk
 * too; ws_talk_extras() draws the cards, the work list and the link buttons
 * from it with the same code for either assistant.
 *
 * - POST /workspace/claude/requests/{id}/questions: a round of questions
 *   before the job, as ask_person asks it (assistant_talk_questions.php);
 *   the person answers it in the talk.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most work rows one call of POST …/work adds. */
if (!defined('WS_CLAUDE_TALK_WORK_STEPS')) {
    define('WS_CLAUDE_TALK_WORK_STEPS', 10);
}

/**
 * The kinds of a work row Claude names, and the Pinegrap AI tool whose row
 * the list draws for each, so both assistants' rows read alike. Pure.
 *
 * @return string[] kind => tool
 */
function ws_claude_talk_work_kinds()
{
    return array(
        'read'     => 'read_record',
        'search'   => 'search_records',
        'report'   => 'read_report',
        'proposal' => 'propose_change',
    );
}

/**
 * The work row of one step Claude names, as ws_talk_work_line() keeps it
 * for a tool call, or null for an unknown kind. A report's key is kept
 * only when the step was done and the key is one of $reports (the reports
 * the person who asked may open), so a link button never opens a screen
 * that was not read for them. Pure but for ws_talk_work_line().
 *
 * @param array    $step    kind, ok, report, page_id, from, to
 * @param string[] $reports report keys the asker may open
 * @param int      $now
 * @return array|null
 */
function ws_claude_talk_work_line($step, $reports, $now)
{
    $kinds = ws_claude_talk_work_kinds();
    $kind = is_scalar($step['kind'] ?? null) ? (string) $step['kind'] : '';

    if (!isset($kinds[$kind])) {
        return null;
    }

    $ok = !array_key_exists('ok', (array) $step) || !empty($step['ok']);
    $args = array();
    $result = $ok ? array('ok' => true) : array('error' => 'refused');

    if ($kind === 'report') {
        $report = is_scalar($step['report'] ?? null) ? (string) $step['report'] : '';

        if ($ok && in_array($report, (array) $reports, true)) {
            $args['report'] = $report;
            $result['figures'] = array(
                'page_id' => (int) ($step['page_id'] ?? 0),
                'from'    => is_scalar($step['from'] ?? null) ? (string) $step['from'] : '',
                'to'      => is_scalar($step['to'] ?? null) ? (string) $step['to'] : '',
            );
        }
    }

    return ws_talk_work_line($kinds[$kind], $args, $result, $now);
}

/**
 * The report keys whose link buttons a request of the asker may carry: the
 * reports Pinegrap AI is offered for that request (the assistants' app
 * scopes) that the asker's own scopes open and that have a panel screen.
 *
 * @param array $row   the request
 * @param array $asker ws_ai_viewer()
 * @return string[]
 */
function ws_claude_talk_reports($row, $asker)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

    $offered = array_values(array_intersect(ws_report_ai_offered($row, $asker), array_keys(ws_talk_report_screens())));

    if (empty($offered)) {
        return array();
    }

    ws_report_ai_api_load();
    $owner = api_load_owner((int) $asker['id']);

    if ($owner === null) {
        return array();
    }

    $scopes = ws_report_ai_scopes($owner);
    $catalogue = ws_report_ai_catalogue();
    $out = array();

    foreach ($offered as $key) {
        if (isset($catalogue[$key]['scope']) && api_has_scope($scopes, $catalogue[$key]['scope'])) {
            $out[] = $key;
        }
    }

    return $out;
}

/**
 * What Claude's brief says of the document and the work list routes for a
 * request of a talk; of the Studio, what its other routes make beside the
 * page. Pure.
 *
 * @param int  $request_id
 * @param bool $studio asked in the Page Design Studio
 * @return string
 */
function ws_claude_talk_tools_told($request_id, $studio = false)
{
    $base = 'POST /workspace/claude/requests/' . (int) $request_id;
    $added = ' What they write in this talk while you work is read between your steps, and once before you answer, with ' . $base . '/added.';

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_feedback.php');

    if ($studio) {
        return 'What the person asks for beside the page is kept in this talk and stands on a card of its own, apart from the page change: a document (a report, a letter, a list) with ' . $base . '/document (title, text in Markdown); a drawing, a diagram, a chart, a poster or slides with ' . $base . '/canvas (action draw, read, edit), with free photos from GET /workspace/claude/requests/' . (int) $request_id . '/canvas-photos; something people use (a filter, a calculator) that is no page of the site with ' . $base . '/page (action make, read, edit). Say in one short sentence what you made and do not repeat its text. '
            . 'What the page itself should show is proposed for the page, a picture of it drawn with ' . $base . '/picture.' . $added
            . ws_claude_feedback_told($request_id, ws_ai_feedback_shown());
    }

    return 'A document the person asks for (a report, a letter, a list, a plan) goes under your answer as its own card with ' . $base . '/document (title, text in Markdown): say in one short sentence what you wrote and do not repeat its text. '
        . 'The steps you took for the answer go in its work list with ' . $base . '/work (steps of kind read, search, report or proposal); a report step with its key (and page_id, from and to for the page report) gives the answer a button that opens that report\'s screen. A screen you link and a record you tag get their buttons without a step.' . $added
        . ws_claude_talk_questions_told($request_id)
        . ' What is drafted, scheduled or waiting for approval and the person may open is read with GET /workspace/claude/requests/' . (int) $request_id . '/drafts?kind=<posts, form_submissions, invoices or content_changes>, only when they ask about it; never tell it as live.'
        . ws_claude_feedback_told($request_id, ws_ai_feedback_shown());
}

/**
 * POST /workspace/claude/requests/{id}/document: write_document for Claude
 * in the person's talk, a channel, on a task or for a note.
 */
function ws_api_claude_document($params)
{
    ws_ai_cards_load();
    $viewer = ws_api_claude_guard('workspace.claude.requests.document');
    $talk = ws_api_claude_talk_request($viewer, $params['id'], lang('A document is written this way only for a request of a channel, of a task, of a note, of a talk with an assistant or of the Page Design Studio.'), array('talk', 'studio', 'channel', 'task', 'note'));
    $row = $talk['row'];
    $args = array('title' => (string) ($params['title'] ?? ''), 'text' => (string) ($params['text'] ?? ''));
    $document = ws_talk_document_clean($args);

    if (!$document) {
        api_fail_validation(lang(array('string' => 'The document is empty or longer than {var:1} characters; shorten it or split it in two.', 'vars' => WS_TALK_DOCUMENT_MAX)), 'text');
    }

    api_dry_run_stop('written', 'workspace_claude_request', array('id' => (int) $row['id']));

    $written = ws_ai_note_made_run($row, $talk['asker'], 'write_document', $args, function ($asked) use ($args) {
        return ws_talk_document_write($asked, $args);
    });

    if (isset($written['error'])) {
        api_fail(500, 'server_error', lang('The document could not be kept.'));
    }

    ws_api_claude_made_listed($row, 'write_document', $args, $written);
    ws_api_log(lang('Claude wrote a document'));

    api_ok(array('request_id' => (int) $row['id'], 'title' => $document['title'], 'length' => mb_strlen($document['text'])));
}

/**
 * What POST /workspace/claude/requests/{id}/document returns.
 *
 * @return array
 */
function ws_api_claude_document_schema()
{
    return array('request_id' => 'integer', 'title' => 'string', 'length' => 'integer');
}

/**
 * POST /workspace/claude/requests/{id}/voice: send_voice_message for Claude
 * in the person's talk, asked in the Studio's tab too. The rehearsal meets
 * every refusal but the speech service's own.
 */
function ws_api_claude_voice($params)
{
    $viewer = ws_api_claude_guard('workspace.claude.requests.voice');
    $talk = ws_api_claude_talk_request($viewer, $params['id'], lang('A voice message is sent this way only for a request of a talk with an assistant or of the Page Design Studio; in a channel, use POST /workspace/messages/voice.'), array('talk', 'studio'));
    $row = ws_api_claude_made_row($talk['row']);
    $channel = $talk['channel'];
    $app = ws_claude_app();
    $writer = $app ? ws_assistant_writer(null, $talk['asker'], $channel) : null;

    if (!$writer) {
        api_fail(403, 'forbidden', lang('You cannot post in that channel.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/voice_talk.php');

    $text = (string) $params['text'];
    $options = array('app_id' => (int) $app['id'], 'voice' => (string) ($params['voice'] ?? ''));
    $checked = ws_talk_answering($channel, function () use ($writer, $channel, $text, $options, $row) {
        return ws_voice_message_check($writer, $channel, $text, $options + array('request' => $row, 'parent_id' => (int) $row['message_id']));
    });

    if (!$checked['ok']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

        ws_api_voice_message_refuse($checked);
    }

    api_dry_run_stop('created', 'workspace_claude_request', array('id' => (int) $row['id'], 'characters' => mb_strlen($checked['text'])));

    $sent = ws_voice_talk_send($row, $writer, $channel, $text, $options);
    ws_api_claude_made_listed($talk['row'], 'send_voice_message', array(), $sent['ok'] ? array('ok' => true) : array('error' => $sent['error']));

    if (!$sent['ok']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

        ws_api_voice_message_refuse($sent);
    }

    ws_api_log(lang('Claude sent a voice message'));

    api_ok(array('request_id' => (int) $row['id'], 'message_id' => (int) $sent['message_id'], 'characters' => mb_strlen($checked['text'])));
}

/**
 * What POST /workspace/claude/requests/{id}/voice returns.
 *
 * @return array
 */
function ws_api_claude_voice_schema()
{
    return array('request_id' => 'integer', 'message_id' => 'integer', 'characters' => 'integer');
}

/**
 * POST /workspace/claude/requests/{id}/work: rows of the work list under
 * Claude's answer in the person's talk.
 */
function ws_api_claude_work($params)
{
    $viewer = ws_api_claude_guard('workspace.claude.requests.work');
    $talk = ws_api_claude_talk_request($viewer, $params['id'], lang('A work list is kept only for a request of a talk with an assistant.'));
    $row = $talk['row'];
    $steps = array_values(is_array($params['steps'] ?? null) ? $params['steps'] : array());

    if (empty($steps) || (count($steps) > WS_CLAUDE_TALK_WORK_STEPS)) {
        api_fail_validation(lang(array('string' => 'Send from 1 to {var:1} steps.', 'vars' => WS_CLAUDE_TALK_WORK_STEPS)), 'steps');
    }

    $reports = ws_claude_talk_reports($row, $talk['asker']);
    $lines = array();
    $now = time();

    foreach ($steps as $index => $step) {
        $line = ws_claude_talk_work_line(is_array($step) ? $step : array(), $reports, $now);

        if (!$line) {
            api_fail_validation(lang(array('string' => 'Step {var:1} has no known kind: read, search, report or proposal.', 'vars' => $index + 1)), 'steps');
        }

        $lines[] = $line;
    }

    api_dry_run_stop('kept', 'workspace_claude_request', array('id' => (int) $row['id']));

    $kept = ws_talk_work_file_change((int) $row['id'], function ($file) use ($lines) {
        foreach ($lines as $line) {
            $file['lines'] = ws_talk_work_append((array) ($file['lines'] ?? array()), $line);
        }

        return $file;
    });

    if (!$kept) {
        api_fail(500, 'server_error', lang('The work list could not be kept.'));
    }

    $buttons = 0;

    foreach ($lines as $line) {
        $buttons += ((string) $line['report'] !== '') ? 1 : 0;
    }

    api_ok(array('request_id' => (int) $row['id'], 'kept' => count($lines), 'report_buttons' => $buttons));
}

/**
 * What POST /workspace/claude/requests/{id}/work returns.
 *
 * @return array
 */
function ws_api_claude_work_schema()
{
    return array('request_id' => 'integer', 'kept' => 'integer', 'report_buttons' => 'integer');
}

/**
 * POST /workspace/claude/requests/{id}/feedback: draft_feedback for Claude
 * in the person's talk (ai_feedback.php).
 */
function ws_api_claude_feedback($params)
{
    $viewer = ws_api_claude_guard('workspace.claude.requests.feedback');
    $talk = ws_api_claude_talk_request($viewer, $params['id'], lang('Feedback is drafted this way only for a request of a talk with an assistant.'), array('talk', 'studio'));
    $row = $talk['row'];

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_feedback.php');

    if (!ws_ai_feedback_shown()) {
        api_fail(409, 'not_offered', lang('This site sends no feedback to Kodpen.'));
    }

    $text = ws_ai_feedback_text($params['text'] ?? '', 'claude');
    $refused = ws_ai_feedback_refused($text, ws_ai_feedback_leaks($text), ws_ai_feedback_dismissed(ws_ai_feedback_talk_files((int) $row['channel_id'])), !empty($params['asked_again']));

    if ($refused !== '') {
        api_fail_validation($refused, 'text');
    }

    if (!empty(ws_talk_work_file((int) $row['id'])['feedback'])) {
        api_fail(409, 'exists', lang('This answer already carries a feedback card.'));
    }

    api_dry_run_stop('drafted', 'workspace_claude_request', array('id' => (int) $row['id']));

    $kept = ws_ai_feedback_keep((int) $row['id'], $text, 'claude');

    if (isset($kept['error'])) {
        if (!empty($kept['second'])) {
            api_fail(409, 'exists', lang('This answer already carries a feedback card.'));
        }

        api_fail(500, 'server_error', lang('The draft could not be kept.'));
    }

    ws_talk_work_tool($row, 'draft_feedback', array(), $kept);
    ws_api_log(lang('Claude drafted feedback'));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/vendor_feedback.php');
    api_ok(array('request_id' => (int) $row['id'], 'length' => pg_vendor_feedback_length($text)));
}

/**
 * What POST /workspace/claude/requests/{id}/feedback returns.
 *
 * @return array
 */
function ws_api_claude_feedback_schema()
{
    return array('request_id' => 'integer', 'length' => 'integer');
}

/**
 * What Claude's brief says of asking the person before the job. Pure.
 *
 * @param int $request_id
 * @return string
 */
function ws_claude_talk_questions_told($request_id)
{
    return ' When only the person knows something that changes what you would do, and neither the site nor the talk tells it, ask before you make anything, once a job and all in one call: POST /workspace/claude/requests/' . (int) $request_id . '/questions (1 to 4 questions of 2 to 4 choices each). It ends this request, so do not answer it; their answers come in the brief of a new one. Never ask for a permission or whether to go on.';
}

/**
 * POST /workspace/claude/requests/{id}/questions: ask_person for Claude in
 * the person's own talk, by the functions Pinegrap AI's tool goes through
 * (assistant_talk_questions.php). The request ends with its questions.
 */
function ws_api_claude_questions($params)
{
    $viewer = ws_api_claude_guard('workspace.claude.requests.questions');
    $talk = ws_api_claude_talk_request($viewer, $params['id'], lang('Questions are asked this way only for a request of a person\'s own talk with Claude.'));
    $row = $talk['row'];

    // Only the run that claimed the request asks for it.
    if ((string) $row['status'] !== 'running') {
        api_fail(409, 'not_claimed', lang('Claim the request first: only the run that claimed it asks its questions.'));
    }

    // The words the questions are about may be changing (edit_hold.php).
    if (function_exists('ws_edit_hold_answer_guard')) {
        ws_edit_hold_answer_guard($row, function () use ($row) {
            ws_claude_react((int) $row['message_id'], '👀', false);
        });
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_questions.php');

    $args = empty($params['screen']) ? array('questions' => $params['questions'] ?? null) : array('screen' => true);

    if (!empty($params['screen']) && !empty($params['questions'])) {
        api_fail_validation(lang('Ask about the screen and your own questions in two requests: the screen first.'), 'screen');
    }

    $ready = ws_talk_questions_prepare($row, array(), $args);

    if ($ready['code'] !== '') {
        ws_api_claude_questions_fail($ready['code'], $ready['error']);
    }

    api_dry_run_stop('asked', 'workspace_claude_request', array('id' => (int) $row['id'], 'questions' => count($ready['questions'])));

    $code = '';
    $error = ws_talk_questions_ask($row, array(), $args, $code);

    if ($code !== '') {
        ws_api_claude_questions_fail($code, $error);
    }

    ws_api_log(lang('Claude asked a person before a job'));
    ws_claude_added_settle($row);

    api_ok(array('request_id' => (int) $row['id'], 'status' => 'answered', 'questions' => count($ready['questions'])));
}

/**
 * The refusal of a round, by its code (ws_talk_questions_ask()).
 *
 * @param string $code
 * @param string $error what is wrong with the questions
 */
function ws_api_claude_questions_fail($code, $error)
{
    switch ($code) {
        case 'invalid':
            api_fail_validation($error, 'questions');
            break;

        case 'begun':
            api_fail(409, 'begun', lang('This request has already made or proposed something: a question comes before the job.'));
            break;

        case 'asked':
            api_fail(409, 'already_asked', lang('This job has already asked its questions.'));
            break;

        case 'screen_asked':
            api_fail(409, 'already_asked', lang('The person was already asked about their screen in this conversation.'));
            break;

        case 'waiting':
            api_fail(409, 'waiting', lang('Questions of an earlier job still wait for the person.'));
            break;

        case 'closed':
            api_fail(409, 'closed', lang('This request is already closed.'));
            break;

        case 'not_offered':
            api_fail(409, 'not_offered', lang('Questions are asked this way only for a request of a person\'s own talk with Claude.'));
            break;
    }

    api_fail(500, 'server_error', lang('The questions could not be asked.'));
}

/**
 * What POST /workspace/claude/requests/{id}/added returns
 * (api_claude_added.php).
 *
 * @return array
 */
function ws_api_claude_added_schema()
{
    return array('request_id' => 'integer', 'lines' => 'object[]', 'text' => 'string');
}

/**
 * What POST /workspace/claude/requests/{id}/questions returns.
 *
 * @return array
 */
function ws_api_claude_questions_schema()
{
    return array('request_id' => 'integer', 'status' => 'string', 'questions' => 'integer');
}
