<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The questions an assistant asks a person in their own talk before a job:
 * a round of one to four, each an agent question of the talk
 * (agent_question.php) read by the channels' stack
 * (agent_question_stack.php). The answers come in one call and the
 * assistant is woken once with all of them.
 *
 * A round is kept in the work file of the request that asked it
 * (ws_talk_work_file(), key "asked"); that a job had its round, in the file
 * of the job's first request (key "asked_round"). Whether it may watch the
 * person's screen is asked beside that round (assistant_screen_question.php).
 *
 * Pinegrap AI asks with its tool ask_person, Claude with POST
 * /workspace/claude/requests/{id}/questions (api_claude_talk.php); both go
 * through the functions here.
 *
 * Loaded where it is needed, never by bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_screen_question.php');

// Questions of one round.
define('WS_TALK_QUESTIONS_MOST', 4);

// Choices of one question, beside "Other", which the server adds.
define('WS_TALK_QUESTIONS_CHOICES', 4);

// Characters of a question.
define('WS_TALK_QUESTIONS_TEXT', 300);

/**
 * The assistant whose request may ask its person: the own talk with
 * Pinegrap AI or with Claude, and a request that assistant works on. ''
 * everywhere else: a channel, a note, a task, the Studio, a flow's job, an
 * MCP server's request, another person's talk. Pure.
 *
 * @param array      $row     ws_ai_requests
 * @param array|null $channel the request's channel
 * @return string ai, claude or ''
 */
function ws_talk_questions_assistant($row, $channel)
{
    $key = is_array($channel) ? (string) ($channel['assistant'] ?? '') : '';

    if (!in_array($key, array('ai', 'claude'), true) || ((string) ($row['agent'] ?? 'claude') !== $key)) {
        return '';
    }

    // The rule of the own talk is one for both assistants.
    return ws_ai_own_plans_talk($row, array('assistant' => 'ai') + $channel) ? $key : '';
}

/**
 * The tool as Pinegrap AI is offered it: array() while the talk draws no
 * stack (ws_talk_questions_on()) and outside the asker's own talk. The rule
 * of when to ask stands here, so the brief is the same with and without it.
 *
 * @param callable $tool ws_ai_tools()'s builder
 * @param array    $row  ws_ai_requests
 * @param array|null $channel the request's channel
 * @return array[]
 */
function ws_talk_questions_tools($tool, $row, $channel)
{
    if (!ws_talk_questions_on() || !ws_ai_own_plans_talk($row, $channel)) {
        return array();
    }

    return array($tool('ask_person', 'Ask the person before you begin a job, only when their answer changes what you would do and it can be read neither from the site nor from the talk: look there first. Never ask for a permission or whether to go on, which the cards do. Once a job, all questions in this one call, before any other work; it ends your turn and the answers come back to you.', array(
        'questions' => array('type' => 'string', 'description' => 'JSON list of 1 to 4 questions: [{"question":"...","choices":[{"label":"...","description":"what it means","recommended":true}],"multiple":false,"picture":0}]. 2 to 4 choices, at most one recommended; "Other" is added for you. multiple: several answers may be chosen. picture: the message id of an image in this talk to show with it, 0 for none. Written in the person\'s language.'),
    ), array('questions')));
}

/**
 * A round as the model sent it, checked: a question's text, its choices as
 * ws_poll_create() takes them with "Other" last, several answers, the
 * message whose picture it carries. Pure but for lang() in "Other".
 *
 * @param mixed $questions a JSON text or the list itself
 * @return array error ('' when it may be asked), questions
 */
function ws_talk_questions_input($questions)
{
    $fail = function ($error) {
        return array('error' => $error, 'questions' => array());
    };

    $list = is_string($questions) ? json_decode($questions, true) : $questions;

    // One question sent without its list.
    if (is_array($list) && isset($list['question'])) {
        $list = array($list);
    }

    if (!is_array($list) || !$list) {
        return $fail('questions is a JSON list of 1 to ' . WS_TALK_QUESTIONS_MOST . ' questions.');
    }

    if (count($list) > WS_TALK_QUESTIONS_MOST) {
        return $fail('At most ' . WS_TALK_QUESTIONS_MOST . ' questions: keep those whose answer changes the job most.');
    }

    $out = array();

    foreach (array_values($list) as $index => $item) {
        $place = 'Question ' . ($index + 1);
        $text = (is_array($item) && is_scalar($item['question'] ?? null)) ? trim(preg_replace('/\s+/u', ' ', (string) $item['question'])) : '';

        if ($text === '') {
            return $fail($place . ' has no text.');
        }

        if (mb_strlen($text) > WS_TALK_QUESTIONS_TEXT) {
            return $fail($place . ' is longer than ' . WS_TALK_QUESTIONS_TEXT . ' characters.');
        }

        $options = array();
        $recommended = false;

        foreach (is_array($item['choices'] ?? null) ? $item['choices'] : array() as $choice) {
            $choice = is_array($choice) ? $choice : array('label' => $choice);
            $label = is_scalar($choice['label'] ?? null) ? trim(preg_replace('/\s+/u', ' ', (string) $choice['label'])) : '';

            // "Other" is the server's row; one the model wrote is left out.
            if (($label === '') || !empty($choice['other']) || in_array(mb_strtolower($label), array('other', mb_strtolower(lang('Other'))), true)) {
                continue;
            }

            $options[mb_strtolower($label)] = array(
                'label'       => $label,
                'description' => is_scalar($choice['description'] ?? null) ? (string) $choice['description'] : '',
                'recommended' => !$recommended && !empty($choice['recommended']),
            );
            $recommended = $recommended || !empty($choice['recommended']);
        }

        if ((count($options) < 2) || (count($options) > WS_TALK_QUESTIONS_CHOICES)) {
            return $fail($place . ' needs 2 to ' . WS_TALK_QUESTIONS_CHOICES . ' different choices beside "Other".');
        }

        $out[] = array(
            'question' => $text,
            'options'  => array_merge(array_values($options), array(array('label' => lang('Other'), 'other' => 1))),
            'multiple' => empty($item['multiple']) ? 0 : 1,
            'picture'  => is_scalar($item['picture'] ?? 0) ? max(0, (int) ($item['picture'] ?? 0)) : 0,
        );
    }

    return array('error' => '', 'questions' => $out);
}

/**
 * Has a request already made something the person is shown or that stands on
 * the site? A question then comes too late. One rule for every assistant:
 * what the run's own state says (Claude keeps none), what was left in the
 * work file, and the changes, tasks and page designs written for it.
 *
 * @param mixed $state the request's ai_state
 * @param array $row   ws_ai_requests; without its id only the rest is read
 * @param array $file  its work file
 * @return bool
 */
function ws_talk_questions_begun($state, $row = array(), $file = array())
{
    foreach (array('canvas_done', 'live_page_done', 'screen_filled', 'scheduled_todo') as $key) {
        if (!empty($state[$key])) {
            return true;
        }
    }

    foreach ((array) ($state['proposals'] ?? array()) as $made) {
        if (!empty($made)) {
            return true;
        }
    }

    foreach (array('documents', 'pictures', 'designs', 'drawings3d', 'videos', 'pages', 'posts', 'canvas', 'screen_fill', 'screen_filled', 'feedback', 'voices') as $key) {
        if (!empty($file[$key])) {
            return true;
        }
    }

    $id = (int) ($row['id'] ?? 0);

    // A page design started from the talk is a request of its own on the
    // same line.
    return ($id > 0) && (((int) db_value("SELECT id FROM ws_ai_changes WHERE request_id = '" . $id . "' LIMIT 1") > 0)
        || ((int) db_value("SELECT id FROM ws_ai_drafts WHERE request_id = '" . $id . "' LIMIT 1") > 0)
        || ((int) db_value("SELECT id FROM ws_ai_requests WHERE message_id = '" . (int) $row['message_id'] . "' AND page_id > 0 AND id > '" . $id . "' LIMIT 1") > 0));
}

/**
 * Why a request may not ask its person, told to the model, or ''. Pure.
 *
 * @param bool       $on      ws_talk_questions_on()
 * @param array      $row     ws_ai_requests
 * @param array|null $channel the request's channel
 * @param mixed      $state   the request's ai_state
 * @return string
 */
function ws_talk_questions_refusal($on, $row, $channel, $state)
{
    if (!$on || (ws_talk_questions_assistant($row, $channel) === '')) {
        return 'ask_person is not one of the tools of this request. Go on with your best reading and say in the answer what you took for granted.';
    }

    return ws_talk_questions_begun($state) ? 'You have begun the job: a question comes before it. Go on with your best reading.' : '';
}

/**
 * Whether a request may take its job's one round, by the file of the job's
 * first request: '' (it may), again (its own, begun and not ended), asked,
 * or full (the job takes no further request, so no answer could wake it).
 * Pure.
 *
 * @param int   $first_id
 * @param array $file       the first request's work file
 * @param int   $request_id
 * @return string
 */
function ws_talk_questions_turn($first_id, $file, $request_id)
{
    $by = (int) ($file['asked_round'] ?? 0);

    if ($by > 0) {
        return ($by === (int) $request_id) ? 'again' : 'asked';
    }

    return (count(ws_talk_job_ids($first_id, $file)) > WS_TALK_JOB_MOST) ? 'full' : '';
}

/**
 * The questions of a talk that wait: asked by the assistant, neither
 * answered, taken back nor deleted, oldest first.
 *
 * @param int $talk_id
 * @return array[] ws_polls rows with body
 */
function ws_talk_questions_open($talk_id)
{
    if (!ws_interact_ready() || !ws_agent_question_ready() || !ws_poll_again_ready()) {
        return array();
    }

    return (array) db_items("SELECT p.*, m.body FROM ws_polls p INNER JOIN ws_messages m ON m.id = p.message_id
        WHERE p.channel_id = '" . (int) $talk_id . "' AND p.agent_question = 1 AND p.closed_at = 0 AND p.withdrawn_at = 0 AND m.deleted_at = 0
        ORDER BY p.id");
}

/**
 * Takes the waiting questions of a talk back.
 *
 * @param int $talk_id
 * @param int $by      the talk's person
 * @return int how many were taken back
 */
function ws_talk_questions_withdraw($talk_id, $by)
{
    $taken = 0;

    foreach (ws_talk_questions_open($talk_id) as $poll) {
        $taken += ws_poll_withdraw_write($poll, $by) ? 1 : 0;
    }

    return $taken;
}

/**
 * The picture a question carries: the image of a message of the same talk,
 * named by the message, never by a file. null for none.
 *
 * @param int $talk_id
 * @param int $message_id
 * @return array|null file_id, file_name
 */
function ws_talk_questions_picture($talk_id, $message_id)
{
    $row = ((int) $message_id > 0) ? db_item("SELECT file_id, file_name FROM ws_messages
        WHERE id = '" . (int) $message_id . "' AND channel_id = '" . (int) $talk_id . "' AND deleted_at = 0 AND file_id > 0") : null;

    return (is_array($row) && $row && (ws_file_kind($row['file_name']) === 'image'))
        ? array('file_id' => (int) $row['file_id'], 'file_name' => (string) $row['file_name']) : null;
}

/**
 * A round before it is asked, read without a write: whether this request may
 * ask, whether the questions are whole and whether the job still has its
 * round. ws_talk_questions_ask() begins with it; a dry run ends with it.
 *
 * @param array $row   ws_ai_requests
 * @param mixed $state the request's ai_state
 * @param array $args  questions, or screen for the question about the screen
 * @return array code ('' when it may be asked: not_offered, begun, invalid,
 *               asked, screen_asked, waiting), error (told to the model),
 *               questions, channel, writer, app_id, assistant, screen
 */
function ws_talk_questions_prepare($row, $state, $args)
{
    if (!empty($args['screen'])) {
        return ws_talk_screen_ask_prepare($row, $state);
    }

    $fail = function ($code, $error) {
        return array('code' => $code, 'error' => $error);
    };

    $channel = ws_channel((int) ($row['channel_id'] ?? 0));
    $refused = ws_talk_questions_refusal(ws_talk_questions_on(), $row, $channel, $state);

    if ($refused !== '') {
        return $fail(ws_talk_questions_begun($state) ? 'begun' : 'not_offered', $refused);
    }

    $assistant = ws_talk_questions_assistant($row, $channel);
    $request_id = (int) $row['id'];
    $talk_id = (int) $channel['id'];

    if (ws_talk_questions_begun($state, $row, ws_talk_work_file($request_id))) {
        return $fail('begun', 'You have begun the job: a question comes before it. Go on with your best reading.');
    }

    $read = ws_talk_questions_input($args['questions'] ?? null);

    if ($read['error'] !== '') {
        return $fail('invalid', $read['error']);
    }

    $app_id = ws_talk_questions_app($assistant);
    $writer = ws_talk_answer_writer(ws_ai_viewer((int) $row['requested_by']), $channel);

    if (!$writer || ($app_id <= 0) || !ws_talk_questions_written()) {
        return $fail('not_offered', 'Questions cannot be asked here. Go on with your best reading.');
    }

    foreach ($read['questions'] as $index => $question) {
        $read['questions'][$index]['picture'] = ws_talk_questions_picture($talk_id, $question['picture']);

        if (($question['picture'] > 0) && !$read['questions'][$index]['picture']) {
            return $fail('invalid', 'Question ' . ($index + 1) . ': message ' . $question['picture'] . ' of this talk has no image.');
        }
    }

    $first = ws_talk_job_first_of($row);
    $turn = ws_talk_questions_turn($first, ws_talk_work_file($first), $request_id);

    if (($turn === 'asked') || ($turn === 'full')) {
        return $fail('asked', ws_talk_questions_turn_told($turn));
    }

    // Its own, begun and cut short, are taken back when it asks again.
    if (($turn !== 'again') && ws_talk_questions_open($talk_id)) {
        return $fail('waiting', 'Questions of an earlier job still wait for the person. Go on with your best reading.');
    }

    return array('code' => '', 'error' => '', 'questions' => $read['questions'], 'channel' => $channel, 'writer' => $writer,
        'app_id' => $app_id, 'assistant' => $assistant, 'screen' => false);
}

/**
 * The application an assistant asks as.
 *
 * @param string $assistant ai | claude | model:<id>
 * @return int 0 when it cannot ask
 */
function ws_talk_questions_app($assistant)
{
    if (ws_talk_model_id($assistant) > 0) {
        return (int) (ws_talk_model_rows()[$assistant]['app_id'] ?? 0);
    }

    $config = ($assistant === 'claude') ? ws_claude_config() : ws_ai_config();

    return (int) ($config['app_id'] ?? 0);
}

/**
 * Whether the database can keep a question of an assistant.
 *
 * @return bool
 */
function ws_talk_questions_written()
{
    return ws_interact_ready() && ws_agent_question_ready() && ws_poll_again_ready() && ws_poll_parts_ready();
}

/**
 * What the model is told when its job has no round left. Pure.
 *
 * @param string $turn ws_talk_questions_turn()
 * @return string
 */
function ws_talk_questions_turn_told($turn)
{
    return ($turn === 'asked') ? 'You already asked once in this job. Go on with your best reading.' : 'Questions cannot be asked now. Go on with your best reading.';
}

/**
 * Asks a round and ends the request that asked it; the answers come to a
 * request of their own (ws_talk_questions_wake()).
 *
 * @param array  $row   ws_ai_requests
 * @param mixed  $state the request's ai_state
 * @param array  $args  questions, or screen for the question about the screen
 * @param string $code  set to why it was not asked: a code of
 *                      ws_talk_questions_prepare(), failed (not written) or
 *                      closed (stopped meanwhile, told to no model)
 * @return string '' when it was asked, else why not, told to the model
 */
function ws_talk_questions_ask($row, $state, $args, &$code = '')
{
    $ready = ws_talk_questions_prepare($row, $state, $args);
    $code = $ready['code'];

    if ($code !== '') {
        return $ready['error'];
    }

    $asker_id = (int) $row['requested_by'];
    $request_id = (int) $row['id'];
    $channel = $ready['channel'];
    $talk_id = (int) $channel['id'];
    $app_id = $ready['app_id'];
    $writer = $ready['writer'];
    $screen = $ready['screen'];

    // The job's one round is taken before anything is written; for the
    // question about the screen, the conversation's one.
    $first = ws_talk_job_first_of($row);
    $turn = $screen ? ws_talk_screen_ask_take($row) : 'lost';
    $kept = $screen ? ($turn !== 'lost') : ws_talk_work_file_change($first, function ($file) use ($first, $request_id, &$turn) {
        $turn = ws_talk_questions_turn($first, $file, $request_id);

        if (($turn !== '') && ($turn !== 'again')) {
            return null;
        }

        $file['asked_round'] = $request_id;

        return $file;
    });

    if (!$kept && $screen) {
        $code = 'screen_asked';

        return ws_talk_screen_ask_told($code);
    }

    if (!$kept) {
        $code = ($turn === 'asked') ? 'asked' : 'failed';

        return ws_talk_questions_turn_told($turn);
    }

    // Begun before and cut short: what it left is taken back.
    if ($turn === 'again') {
        ws_talk_questions_withdraw($talk_id, $asker_id);
    }

    $give_back = function () use ($first, $request_id, $row, $screen) {
        if ($screen) {
            ws_talk_screen_ask_give_back($row);

            return;
        }

        ws_talk_work_file_change($first, function ($file) use ($request_id) {
            if ((int) ($file['asked_round'] ?? 0) === $request_id) {
                unset($file['asked_round']);
            }

            return $file;
        });
    };

    if (ws_talk_questions_open($talk_id)) {
        $give_back();
        $code = 'waiting';

        return 'Questions of an earlier job still wait for the person. Go on with your best reading.';
    }

    $polls = array();
    $last = 0;
    $failed = '';

    foreach ($ready['questions'] as $question) {
        $made = ws_talk_answering($channel, function () use ($writer, $channel, $question, $app_id) {
            return ws_poll_create(array('role' => 3) + $writer, $channel, $question, $app_id);
        });

        if (!$made['ok']) {
            $failed = (string) $made['error'];
            break;
        }

        $polls[] = (int) $made['poll_id'];
        $last = (int) $made['message_id'];
    }

    $choices = ($screen && ($failed === '')) ? ws_talk_screen_ask_choices($polls[0]) : null;

    if (($failed === '') && !ws_talk_work_file_change($request_id, function ($file) use ($polls, $choices) {
        $file['asked'] = array('polls' => $polls, 'state' => 'open', 'at' => time()) + ($choices ? array('screen' => $choices) : array());

        return $file;
    })) {
        $failed = 'they could not be kept.';
    }

    if ($failed !== '') {
        ws_talk_questions_withdraw($talk_id, $asker_id);
        $give_back();
        $code = 'failed';

        return 'The questions were not asked: ' . $failed;
    }

    db("UPDATE ws_ai_requests SET status = 'answered', reply_message_id = '" . $last . "', answered_at = '" . time() . "', error = '', ai_state = NULL
        WHERE id = '" . $request_id . "' AND status IN ('queued', 'sent', 'running')");

    // Stopped while the questions were written: they wait for nobody.
    if (mysqli_affected_rows(db::$con) < 1) {
        ws_talk_questions_withdraw($talk_id, $asker_id);
        $code = 'closed';

        return '';
    }

    if ($ready['assistant'] === 'claude') {
        ws_claude_react((int) $row['message_id'], '👀', false);
    } else {
        ws_ai_react((int) $row['message_id'], '👀', false);
    }

    return '';
}

/**
 * The answers of one Send against the questions that wait, every one checked
 * before any is written: a question of another round, a choice the question
 * does not have, "Other" without words and, unless the rest is passed over,
 * a question left out refuse the whole. Pure but for lang().
 *
 * @param array[] $open    poll id => multiple, valid (option ids), other_id
 * @param mixed   $answers list of poll_id, option_ids, other_text
 * @param bool    $skip    go on without the questions left out
 * @return array error, poll_id (the question it is about, 0), answers: poll id => chosen, text
 */
function ws_talk_questions_check($open, $answers, $skip)
{
    $fail = function ($error, $poll_id = 0) {
        return array('error' => $error, 'poll_id' => (int) $poll_id, 'answers' => array());
    };

    $out = array();

    foreach (is_array($answers) ? $answers : array() as $answer) {
        $poll_id = (int) (is_array($answer) ? ($answer['poll_id'] ?? 0) : 0);
        $chosen = (is_array($answer) && is_array($answer['option_ids'] ?? null)) ? $answer['option_ids'] : array();

        if (!isset($open[$poll_id]) || isset($out[$poll_id])) {
            return $fail(lang('That question no longer waits for an answer.'), $poll_id);
        }

        $choice = ws_poll_vote_choice($chosen, $open[$poll_id]['valid'], !empty($open[$poll_id]['multiple']));

        if (!$choice['ok']) {
            return $fail(lang('That option is no longer in the poll.'), $poll_id);
        }

        // Sent with nothing chosen: left out.
        if (!$choice['chosen']) {
            continue;
        }

        $text = ws_poll_other_text($answer['other_text'] ?? '');
        $worded = ws_poll_other_check($choice['chosen'], $open[$poll_id]['other_id'], $text);

        if (!$worded['ok']) {
            return $fail($worded['error'], $poll_id);
        }

        $out[$poll_id] = array('chosen' => $choice['chosen'], 'text' => $text);
    }

    foreach ($skip ? array() : array_keys($open) as $poll_id) {
        if (!isset($out[$poll_id])) {
            return $fail(lang('Answer every question, or go on without answering.'), $poll_id);
        }
    }

    return array('error' => '', 'poll_id' => 0, 'answers' => $out);
}

/**
 * The one Send of a round: the answers are written, the questions passed
 * over taken back, and the assistant is woken once with all of them.
 *
 * @param array $viewer     ws_viewer(), the talk's person
 * @param array $talk       their talk
 * @param int   $request_id the request that asked
 * @param mixed $answers    list of poll_id, option_ids, other_text
 * @param bool  $skip       "Go on without answering": the rest is passed over
 * @param array|null $screen what the browser of the person's own press read
 *                          of their screen, for a yes to its question
 *                          (ws_talk_screen_ask_follow()); null from any other door
 * @return array ok, error, poll_id, request_id (the one woken), messages (ids written or changed), watch (a yes turned the switch on)
 */
function ws_talk_questions_send($viewer, $talk, $request_id, $answers, $skip = false, $screen = null)
{
    $fail = function ($error, $poll_id = 0) {
        return array('ok' => false, 'error' => $error, 'poll_id' => (int) $poll_id, 'request_id' => 0, 'messages' => array(), 'watch' => false);
    };

    $assistant = (string) ($talk['assistant'] ?? '');
    $asked = (ws_talk_questions_on() && ws_channel_is_assistant_talk($talk) && (in_array($assistant, array('ai', 'claude'), true) || (ws_talk_model_id($assistant) > 0))
        && ((int) ($talk['created_by'] ?? 0) === (int) $viewer['id'])) ? ws_talk_leave_request($viewer, $talk, $request_id) : null;
    $round = $asked ? (array) (ws_talk_work_file((int) $asked['id'])['asked'] ?? array()) : array();

    if (empty($round['polls'])) {
        return $fail(lang('These questions could not be found.'));
    }

    if (($round['state'] ?? '') !== 'open') {
        return $fail(lang('These questions were already answered.'));
    }

    if (!ws_can_post_channel($viewer, $talk)) {
        return $fail(lang('You cannot post in that channel.'));
    }

    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $asked['id'] . "'");
    $line = is_array($row) ? ws_message((int) $row['message_id']) : null;
    $polls = array();
    $open = array();

    foreach (ws_talk_questions_open((int) $talk['id']) as $poll) {
        if (in_array((int) $poll['id'], array_map('intval', $round['polls']), true) && !ws_poll_in_past($poll)) {
            $polls[(int) $poll['id']] = $poll;
            $open[(int) $poll['id']] = array(
                'multiple' => (int) $poll['multiple'] === 1,
                'valid'    => array_map('intval', (array) db_values("SELECT id FROM ws_poll_options WHERE poll_id = '" . (int) $poll['id'] . "'")),
                'other_id' => ws_poll_other_id((int) $poll['id']),
            );
        }
    }

    // Stopped, cleared or deleted: nobody waits for an answer.
    if (!$open || !is_array($line) || ((int) $line['deleted_at'] > 0)) {
        return $fail(lang('These questions no longer wait for an answer.'));
    }

    $read = ws_talk_questions_check($open, $answers, $skip);

    if ($read['error'] !== '') {
        return $fail($read['error'], $read['poll_id']);
    }

    // Asked before anything is written, so no answer is given that nobody
    // is told.
    if (!ws_talk_questions_reach($assistant, $talk)) {
        return $fail(lang('This assistant is not available.'));
    }

    $refused = ws_talk_ask_refusal($assistant, 0, ($assistant === 'ai') ? ws_talk_ai_spent() : false);

    if ($refused !== '') {
        return $fail($refused);
    }

    $claimed = false;
    ws_talk_work_file_change((int) $asked['id'], function ($file) use (&$claimed) {
        if (($file['asked']['state'] ?? '') !== 'open') {
            return null;
        }

        $file['asked']['state'] = 'sent';
        $claimed = true;

        return $file;
    });

    if (!$claimed) {
        return $fail(lang('These questions were already answered.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_vote_write.php');

    $reader = ws_viewer_of_app($viewer, (array) db_item("SELECT scopes FROM api_apps WHERE id = '" . ws_talk_questions_app($assistant) . "'"));
    $told = array();
    $messages = array();

    foreach ($polls as $poll_id => $poll) {
        $answer = $read['answers'][$poll_id] ?? null;

        // Taken back between the check and here: it is told of nothing.
        if (!($answer ? ws_agent_question_settle($viewer, $poll) : ws_poll_withdraw_write($poll, (int) $viewer['id']))) {
            continue;
        }

        $messages[] = (int) $poll['message_id'];
        $words = '';

        if ($answer) {
            ws_poll_vote_write($poll_id, (int) $viewer['id'], 0, $answer['chosen'], $open[$poll_id]['other_id'], $answer['text'], true);
            $messages[] = (int) ws_agent_question_line_write($viewer, $poll);
            ws_message_touch($poll['message_id']);
            $words = ws_agent_question_answer_text(ws_agent_question_answer_of($poll_id));
        }

        $told[] = array('question' => ws_plain_text($reader, ws_tokens_normalise((string) $poll['body'])), 'answer' => $words);
    }

    if (!$told) {
        return $fail(lang('These questions no longer wait for an answer.'));
    }

    $answer = ws_talk_screen_ask_answer($round, $read['answers']);
    $followed = ($answer !== '') ? ws_talk_screen_ask_follow($viewer, (int) $row['message_id'], $answer, $screen) : array('files' => array(), 'screen' => null);
    $woken = ws_talk_questions_wake($row, $told, ws_person_name((int) $viewer['id']), $followed);

    if ($woken <= 0) {
        ws_message_system((int) $talk['id'], lang(array(
            'string' => '{var:1} was not told the answer to its question: it is not set up or not allowed in this channel.',
            'vars'   => ws_talk_assistant_name($assistant),
        )));
    }

    return array('ok' => true, 'error' => '', 'poll_id' => 0, 'request_id' => $woken, 'messages' => array_values(array_unique(array_filter($messages))),
        'watch' => is_array($screen) && in_array($answer, array('watch', 'picture'), true));
}

/**
 * Whether an assistant can be woken by an answer in its talk now.
 *
 * @param string $assistant ai | claude | model:<id>
 * @param array  $talk
 * @return bool
 */
function ws_talk_questions_reach($assistant, $talk)
{
    if (ws_talk_model_id($assistant) > 0) {
        $agent = ws_talk_assistant_on($assistant) ? ws_model_agent_row(ws_talk_model_id($assistant)) : null;
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_setup.php');

        return $agent && (ws_setup_sentence($agent) === '');
    }

    return ($assistant === 'claude') ? (ws_claude_ready() && ws_claude_channel_allowed($talk)) : (ws_ai_ready() && ws_ai_channel_allowed($talk));
}

/**
 * What a request was asked with and its job goes on with: the open canvas,
 * the person's plans, "Think deeply", what stood on their screen. Pure.
 *
 * @param array $file the asking request's work file
 * @return array
 */
function ws_talk_questions_carried($file)
{
    return array_intersect_key((array) $file, array_flip(array('canvas_asked', 'own_plans', 'think', 'screen_view')));
}

/**
 * The one wake of a round: a request on the line the job was asked with,
 * its brief carrying every question and answer (ws_talk_questions_of()). It
 * is one more request of the same job, so what the person allowed for the
 * job holds. Claude's run is started here; Pinegrap AI is carried on by the
 * screen that waits for it.
 *
 * @param array   $row  the request that asked
 * @param array[] $told question, answer ('' passed over)
 * @param string  $by   the person's name
 * @param array   $followed ws_talk_screen_ask_follow()
 * @return int the request's id, 0 when none was made
 */
function ws_talk_questions_wake($row, $told, $by, $followed)
{
    $round = array('request' => (int) $row['id'], 'by' => (string) $by, 'answers' => $told) + ($followed['screen'] ? array('screen' => $followed['screen']) : array());
    $state = (string) json_encode(array('asked_round' => $round), JSON_UNESCAPED_UNICODE);

    $agent = (string) ($row['agent'] ?? '');
    $agent = (($agent === 'claude') || (ws_talk_model_id($agent) > 0)) ? $agent : 'ai';

    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

    $done = db("INSERT INTO ws_ai_requests (channel_id, message_id, requested_by, status, agent, created_at, ai_state" . $pv_column . ")
        VALUES ('" . (int) $row['channel_id'] . "', '" . (int) $row['message_id'] . "', '" . (int) $row['requested_by'] . "', 'queued', '" . e($agent) . "', '" . time() . "', '" . e($state) . "'" . $pv_value . ")");
    $new = ($done === false) ? 0 : (int) mysqli_insert_id(db::$con);

    if ($new <= 0) {
        return 0;
    }

    $first = ws_talk_job_first_of($row);
    // Before Claude is called: its run may begin at once.
    $carried = $followed['files'] + ws_talk_questions_carried(ws_talk_work_file((int) $row['id']));

    ws_talk_work_file_change((int) $row['id'], function ($file) use ($new) {
        $file['continued_by'] = $new;

        return $file;
    });

    ws_talk_work_file_change($first, function ($file) use ($first, $new) {
        $job = ws_talk_job_add($first, $file, $new);

        if ($job === null) {
            return null;
        }

        $file['job'] = $job;

        return $file;
    });

    ws_talk_work_file_change($new, function ($file) use ($first, $carried) {
        return array('continues' => $first) + $carried + (array) $file;
    });

    ws_message_touch((int) $row['message_id']);

    if ($agent === 'claude') {
        ws_claude_dispatch();
    }

    return $new;
}

/**
 * The round a request carries the answers of, or null. Pure.
 *
 * @param array $row ws_ai_requests: ai_state
 * @return array|null request, by, answers; screen for the question about the
 *                    screen
 */
function ws_talk_questions_of($row)
{
    $state = json_decode((string) ($row['ai_state'] ?? ''), true);

    return (is_array($state) && is_array($state['asked_round']['answers'] ?? null)) ? $state['asked_round'] : null;
}

/**
 * What the assistant is told of a round, in English as the rest of the
 * brief; people's words go in data blocks. Pure.
 *
 * @param array|null $round  ws_talk_questions_of()
 * @param int        $claude the request's id when the brief is Claude's
 * @return string[]
 */
function ws_talk_questions_brief_lines($round, $claude = 0)
{
    if (!is_array($round)) {
        return array();
    }

    if (is_array($round['screen'] ?? null)) {
        return ws_talk_screen_ask_brief_lines($round, $claude);
    }

    $lines = array('', 'Before this job you asked ' . (string) ($round['by'] ?? '') . ' ' . count($round['answers']) . ' question(s). What came back:');
    $passed = false;

    foreach (array_values($round['answers']) as $index => $item) {
        $answer = (string) ($item['answer'] ?? '');
        $passed = $passed || ($answer === '');
        $lines[] = 'Question ' . ($index + 1) . ':';
        $lines[] = pg_ai_data_block('question', (string) ($item['question'] ?? ''));
        $lines[] = ($answer === '') ? 'Passed over without an answer.' : 'The answer:';

        if ($answer !== '') {
            $lines[] = pg_ai_data_block('answer', $answer);
        }
    }

    $lines[] = 'Do the job now with these answers and do not ask again.' . ($passed ? ' Where a question was passed over, take your best reading and say in the answer what you took for granted.' : '');

    return $lines;
}

/**
 * The questions that wait in a talk, as its screen draws them: the
 * channels' stack (ws_question_stack()) and the request its one Send names.
 * null when the screen holds it already or the talk draws none.
 *
 * @param array       $viewer
 * @param array       $talk
 * @param string|null $known the stamp the screen holds
 * @return array|null request_id (0 for none), screen (the option ids of the
 *                    question about the screen, null for any other), stamp,
 *                    total, more, items
 */
function ws_talk_questions_view($viewer, $talk, $known = null)
{
    if (!ws_talk_questions_on()) {
        return null;
    }

    $stack = ws_question_stack($viewer, $talk, $known);

    if ($stack === null) {
        return null;
    }

    $request_id = 0;
    $screen = null;
    $item = $stack['items'][0] ?? null;

    // The request that asked was answered with the last of its questions.
    foreach ($item ? (array) db_values("SELECT id FROM ws_ai_requests WHERE channel_id = '" . (int) $talk['id'] . "' AND requested_by = '" . (int) $viewer['id'] . "'
        AND reply_message_id >= '" . (int) $item['message_id'] . "' ORDER BY id LIMIT 5") : array() as $id) {
        $round = (array) (ws_talk_work_file((int) $id)['asked'] ?? array());

        if (in_array((int) $item['poll_id'], array_map('intval', (array) ($round['polls'] ?? array())), true)) {
            $request_id = (int) $id;
            $screen = is_array($round['screen'] ?? null) ? $round['screen'] : null;
            break;
        }
    }

    return array('request_id' => $request_id, 'screen' => $screen) + $stack;
}
