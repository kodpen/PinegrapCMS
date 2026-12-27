<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An assistant asks the person whether it may watch their screen, on the
 * stack of its own talk with them: "Watch my screen", "Also as a picture"
 * or no. The question and its choices are the server's; the assistant only
 * says that it asks (Pinegrap AI's and a model assistant's tool
 * ask_to_watch_screen, Claude's POST
 * /workspace/claude/requests/{id}/questions with screen).
 *
 * It goes the way of a job's own questions (assistant_talk_questions.php),
 * but does not take the job's one round: it comes before that round, and
 * is asked once in a conversation, whatever came back. Which lines it was
 * asked on is kept a talk, in data/assistant_talk/asked-screen-<talk>.json.
 *
 * Loaded by assistant_talk_questions.php, never by bootstrap.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_conversations.php');

// Lines a talk remembers it was asked on; the oldest go.
define('WS_TALK_SCREEN_ASKS', 100);

/**
 * The assistant whose request may ask to see the screen: the own talk with
 * Pinegrap AI, Claude or a model assistant, and a request that assistant
 * works on. '' everywhere else, as ws_talk_questions_assistant(). Pure.
 *
 * @param array      $row     ws_ai_requests
 * @param array|null $channel the request's channel
 * @return string ai, claude, model:<id> or ''
 */
function ws_talk_screen_ask_assistant($row, $channel)
{
    $key = is_array($channel) ? (string) ($channel['assistant'] ?? '') : '';

    if (((string) ($row['agent'] ?? 'claude') !== $key) || !preg_match('/^(ai|claude|model:[1-9][0-9]{0,9})$/D', $key)) {
        return '';
    }

    return ws_ai_own_plans_talk($row, array('assistant' => 'ai') + $channel) ? $key : '';
}

/**
 * The file that keeps on which lines of a talk the question was asked.
 *
 * @param int $talk_id
 * @return string
 */
function ws_talk_screen_asks_path($talk_id)
{
    return PG_FUNCTIONS_DIR . '/data/assistant_talk/asked-screen-' . (int) $talk_id . '.json';
}

/**
 * The lines a talk was asked on.
 *
 * @param int $talk_id
 * @return int[] message id => the request that asked
 */
function ws_talk_screen_asks($talk_id)
{
    $path = ws_talk_screen_asks_path($talk_id);
    $asks = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

    return is_array($asks) ? array_map('intval', $asks) : array();
}

/**
 * Changes a talk's lines under one lock, so two requests do not both ask.
 *
 * @param int      $talk_id
 * @param callable $change int[] in, int[] out; null writes nothing
 * @return bool written
 */
function ws_talk_screen_asks_change($talk_id, $change)
{
    $path = ws_talk_screen_asks_path($talk_id);
    $dir = dirname($path);
    $handle = (is_dir($dir) || @mkdir($dir, 0755, true) || is_dir($dir)) ? @fopen($path, 'c+') : false;

    if (!$handle) {
        return false;
    }

    flock($handle, LOCK_EX);
    $asks = json_decode((string) stream_get_contents($handle), true);
    $asks = $change(is_array($asks) ? array_map('intval', $asks) : array());
    $written = false;

    if (is_array($asks)) {
        ksort($asks);
        ftruncate($handle, 0);
        rewind($handle);
        $written = (fwrite($handle, (string) json_encode((object) array_slice($asks, -WS_TALK_SCREEN_ASKS, null, true))) !== false);
        fflush($handle);
    }

    flock($handle, LOCK_UN);
    fclose($handle);

    return $written;
}

/**
 * The request that asked in the conversation, by its parts. Pure.
 *
 * @param array[] $parts ws_conversation_parts(): talk, first, last
 * @param array[] $asks  talk id => ws_talk_screen_asks()
 * @return int 0 when nobody did
 */
function ws_talk_screen_asked_by($parts, $asks)
{
    foreach ((array) $parts as $part) {
        foreach ((array) ($asks[(int) $part['talk']] ?? array()) as $message_id => $request_id) {
            if (((int) $message_id >= (int) $part['first']) && ((int) $message_id <= (int) $part['last'])) {
                return max(1, (int) $request_id);
            }
        }
    }

    return 0;
}

/**
 * The parts of the conversation a request stands in. Where conversations
 * are not kept, the talk's lines since it was last cleared.
 *
 * @param array $row ws_ai_requests
 * @return array[] talk, first, last
 */
function ws_talk_screen_ask_parts($row)
{
    $talk_id = (int) $row['channel_id'];
    $parts = ws_conversation_parts(ws_ai_viewer((int) $row['requested_by']), 'now-' . $talk_id, $row);

    return $parts ?: array(array('talk' => $talk_id, 'first' => ws_channel_floor($talk_id) + 1, 'last' => WS_CONVERSATION_OPEN));
}

/**
 * Why a request may not ask to see the screen, or ''. Read without a write.
 *
 * @param array      $row     ws_ai_requests
 * @param array|null $channel the request's channel
 * @param mixed      $state   the request's ai_state
 * @return string not_offered, begun, asked, screen_asked or ''
 */
function ws_talk_screen_ask_refusal($row, $channel, $state)
{
    $request_id = (int) ($row['id'] ?? 0);

    if (!ws_talk_questions_on() || ($request_id <= 0) || (ws_talk_screen_ask_assistant($row, $channel) === '')) {
        return 'not_offered';
    }

    $line = ws_message((int) $row['message_id']);
    $place = is_array($line) ? ws_talk_place_parse($line['asked_place'] ?? '') : null;
    $file = ws_talk_work_file($request_id);

    // Only a line of the panel's column has the question: the Studio's tab
    // has the switch at hand. One read or watched already needs none.
    if (!ws_talk_screen_place($place['origin'] ?? '') || ($place['origin'] === 'studio') || !empty($file['screen_view']) || ws_ai_screen_watching((int) $row['requested_by'])) {
        return 'not_offered';
    }

    if (ws_talk_questions_begun($state, $row, $file)) {
        return 'begun';
    }

    // Asked before the job's own questions, never after them.
    $first = ws_talk_job_first_of($row);

    $turn = ws_talk_questions_turn($first, ($first === $request_id) ? $file : ws_talk_work_file($first), 0);

    if ($turn !== '') {
        return ($turn === 'asked') ? 'asked' : 'not_offered';
    }

    $parts = ws_talk_screen_ask_parts($row);
    $asks = array();

    foreach ($parts as $part) {
        $asks[(int) $part['talk']] = ws_talk_screen_asks((int) $part['talk']);
    }

    // Its own, begun and cut short, it may ask again.
    return in_array(ws_talk_screen_asked_by($parts, $asks), array(0, $request_id), true) ? '' : 'screen_asked';
}

/**
 * The tool, offered only where the question may be asked now. When to ask
 * stands here, so the brief is the same with and without it.
 *
 * @param callable   $tool    ws_ai_tools()'s builder
 * @param array      $row     ws_ai_requests
 * @param array|null $channel the request's channel
 * @return array[]
 */
function ws_talk_screen_ask_tools($tool, $row, $channel)
{
    if (!is_array($channel) || (ws_talk_screen_ask_prepare($row, null)['code'] !== '')) {
        return array();
    }

    return array($tool('ask_to_watch_screen', 'Ask the person whether you may see the panel screen they are on. ' . ws_talk_screen_ask_when()
        . ' It ends your turn; what they choose comes in a new request of the same job, and questions of your own (ask_person) come after it.', array(), array()));
}

/**
 * The question in Claude's brief, only where it may be asked now.
 *
 * @param array $row ws_ai_requests
 * @return string[]
 */
function ws_talk_screen_ask_claude_told($row)
{
    if (ws_talk_screen_ask_prepare($row, null)['code'] !== '') {
        return array();
    }

    return array('', 'The person is on a panel screen you cannot see. POST /workspace/claude/requests/' . (int) $row['id'] . '/questions with {"screen": true} asks them whether you may see it. ' . ws_talk_screen_ask_when()
        . ' It ends this request; what they choose comes in the brief of a new one, and questions of your own come after it.');
}

/**
 * When an assistant asks, told to each of them in the same words. Pure.
 *
 * @return string
 */
function ws_talk_screen_ask_when()
{
    return 'Call it first, before any words, any other question and anything you make, when what they ask is about something on that screen (a field, a button, a message, "this", "here") and seeing it would make your answer better;'
        . ' never for a question the screen has no part in. It is asked once in a conversation: the person chooses between their screen\'s text, also a picture, and no. Never ask for the screen in your own words.';
}

/**
 * The question as ws_poll_create() takes it, in the reader's language. No
 * "Other": each choice does something. Pure but for lang().
 *
 * @return array
 */
function ws_talk_screen_ask_question()
{
    return array(
        'question' => lang('May I see your screen to help with this?'),
        'options'  => array(
            array('label' => lang('Watch my screen'), 'description' => lang('The text of the screen goes with your messages until you turn it off. Passwords and secret fields never go.')),
            array('label' => lang('Also as a picture'), 'description' => lang('Your browser then asks which tab to share: choose this one.')),
            array('label' => lang('No'), 'description' => lang('I will help as well as I can without it.')),
        ),
        'multiple' => 0,
        'picture'  => null,
    );
}

/**
 * The question before it is asked, as ws_talk_questions_prepare() reads a
 * round.
 *
 * @param array $row   ws_ai_requests
 * @param mixed $state the request's ai_state
 * @return array ws_talk_questions_prepare()'s, with screen
 */
function ws_talk_screen_ask_prepare($row, $state)
{
    $channel = ws_channel((int) ($row['channel_id'] ?? 0));
    $code = ws_talk_screen_ask_refusal($row, $channel, $state);
    $assistant = ($code === '') ? ws_talk_screen_ask_assistant($row, $channel) : '';
    $writer = $assistant ? ws_talk_answer_writer(ws_ai_viewer((int) $row['requested_by']), $channel) : null;
    $app_id = $assistant ? ws_talk_questions_app($assistant) : 0;

    if (($code === '') && (!$writer || ($app_id <= 0) || !ws_talk_questions_written())) {
        $code = 'not_offered';
    }

    if (($code === '') && !in_array((int) $row['id'], ws_talk_screen_asks((int) $channel['id']), true) && ws_talk_questions_open((int) $channel['id'])) {
        $code = 'waiting';
    }

    return array('code' => $code, 'error' => ($code === '') ? '' : ws_talk_screen_ask_told($code), 'questions' => array(ws_talk_screen_ask_question()),
        'channel' => $channel, 'writer' => $writer, 'app_id' => $app_id, 'assistant' => $assistant, 'screen' => true);
}

/**
 * What the model is told when it may not ask. Pure.
 *
 * @param string $code ws_talk_screen_ask_refusal(), or waiting
 * @return string
 */
function ws_talk_screen_ask_told($code)
{
    $why = array(
        'begun'        => 'You have begun the job: a question comes before it.',
        'asked'        => 'You already asked your questions in this job.',
        'screen_asked' => 'The person was already asked in this conversation.',
        'waiting'      => 'Questions of an earlier job still wait for the person.',
    );

    return ($why[$code] ?? 'The screen cannot be asked for in this request.') . ' Help as well as you can without seeing it, and do not ask for it.';
}

/**
 * Takes the conversation's one question for a request, before it is written.
 *
 * @param array $row ws_ai_requests
 * @return string '' (taken), again (its own, cut short) or lost
 */
function ws_talk_screen_ask_take($row)
{
    $talk_id = (int) $row['channel_id'];
    $request_id = (int) $row['id'];
    $parts = ws_talk_screen_ask_parts($row);
    $turn = 'lost';

    $kept = ws_talk_screen_asks_change($talk_id, function ($asks) use ($row, $request_id, $talk_id, $parts, &$turn) {
        $by = ws_talk_screen_asked_by($parts, array($talk_id => $asks));

        if (!in_array($by, array(0, $request_id), true)) {
            return null;
        }

        $turn = ($by > 0) ? 'again' : '';
        $asks[(int) $row['message_id']] = $request_id;

        return $asks;
    });

    return $kept ? $turn : 'lost';
}

/**
 * Gives the question back when it could not be written.
 *
 * @param array $row ws_ai_requests
 */
function ws_talk_screen_ask_give_back($row)
{
    ws_talk_screen_asks_change((int) $row['channel_id'], function ($asks) use ($row) {
        return array_diff($asks, array((int) $row['id']));
    });
}

/**
 * What the choices of the question written stand for, kept with the round.
 *
 * @param int $poll_id
 * @return int[] watch, picture: option ids
 */
function ws_talk_screen_ask_choices($poll_id)
{
    $ids = array_map('intval', (array) db_values("SELECT id FROM ws_poll_options WHERE poll_id = '" . (int) $poll_id . "' ORDER BY id"));

    return array('watch' => (int) ($ids[0] ?? 0), 'picture' => (int) ($ids[1] ?? 0));
}

/**
 * What the person chose. Pure.
 *
 * @param array $round   the work file's asked: screen, polls
 * @param array $answers ws_talk_questions_check(): poll id => chosen
 * @return string watch, picture or no (passed over as well); '' for a round
 *                that is not the screen's
 */
function ws_talk_screen_ask_answer($round, $answers)
{
    if (!is_array($round['screen'] ?? null)) {
        return '';
    }

    $chosen = (int) ($answers[(int) ($round['polls'][0] ?? 0)]['chosen'][0] ?? 0);
    $found = ($chosen > 0) ? array_search($chosen, array_map('intval', $round['screen']), true) : false;

    return in_array($found, array('watch', 'picture'), true) ? (string) $found : 'no';
}

/**
 * Follows a yes: the switch goes on for the session that pressed Send, and
 * what its browser read of the screen goes to the request the answer wakes.
 * Nothing but a yes of the talk's own person turns the switch on.
 *
 * @param array      $viewer  the talk's person
 * @param int        $message_id the line the job was asked with
 * @param string     $answer  ws_talk_screen_ask_answer()
 * @param array|null $request the browser's: place, screen_view, screen_form,
 *                            screen_picture
 * @return array files (keys of the woken request's work file), screen: what
 *               came of it (answer, text, picture), kept in its ai_state
 */
function ws_talk_screen_ask_follow($viewer, $message_id, $answer, $request)
{
    $came = array('answer' => $answer, 'text' => false, 'picture' => false);
    $files = array();

    // A yes no browser stands behind turns nothing on, so it is none.
    if (!in_array($answer, array('watch', 'picture'), true) || !is_array($request)) {
        $came['answer'] = 'no';

        return array('files' => $files, 'screen' => $came);
    }

    ws_talk_screen_view_keep_switch(true, (int) $viewer['id']);

    $place = pg_assistant_panel_place($request['place'] ?? '');
    $text = ws_talk_screen_view_of_request($request, $place);

    if ($text === '') {
        return array('files' => $files, 'screen' => $came);
    }

    $came['text'] = true;
    $files['screen_view'] = $text;
    // A screen marked secret gives no field either, whatever was sent.
    $form = in_array($text, ws_talk_screen_picture_secret_words(), true) ? array() : ws_ai_fill_look_clean($request['screen_form'] ?? null);

    if ($form) {
        $files['screen_form'] = $form;
    }

    $picture = ($answer === 'picture') ? ws_talk_screen_picture_of_request($request, $place, $text) : null;

    if ($picture && ws_talk_screen_picture_write('screen-' . (int) $message_id, $picture['jpeg'])) {
        $came['picture'] = true;
        $files['screen_picture'] = array('w' => (int) $picture['w'], 'h' => (int) $picture['h']);
    }

    return array('files' => $files, 'screen' => $came);
}

/**
 * What the assistant is told of the answer. Pure.
 *
 * @param array $round  ws_talk_questions_of(): by, screen
 * @param int   $claude the request's id when the brief is Claude's
 * @return string[]
 */
function ws_talk_screen_ask_brief_lines($round, $claude = 0)
{
    $came = (array) $round['screen'];
    $by = (string) ($round['by'] ?? '');

    if (!in_array($came['answer'] ?? '', array('watch', 'picture'), true)) {
        return array('', 'You asked ' . $by . ' whether you may see their screen; they did not allow it. Help as well as you can without it: say where things are and what to look for. Do not ask for the screen again and do not regret in the answer that you cannot see it.');
    }

    $line = 'You asked ' . $by . ' whether you may see their screen and they turned "Watch my screen" on.';

    if (empty($came['text'])) {
        $line .= ' Nothing could be read of it with this answer: look at it first (' . (((int) $claude > 0) ? 'GET /workspace/claude/requests/' . (int) $claude . '/screen' : 'look_at_screen') . '), then help; if it still cannot be seen, help as well as you can without it.';
    } else {
        $line .= ' It stands in this brief: read it before your first words and answer from what it shows.';

        if ($came['answer'] === 'picture') {
            $line .= empty($came['picture'])
                ? ' They also chose a picture, but none came: work from the text, and do not ask for the picture.'
                : ' A picture of it came as well.';
        }
    }

    return array('', $line . ' A question of your own that only they can answer may still be asked once, before you begin.');
}
