<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: an assistant drafts a message to Kodpen in a person's own talk
 * with it (a fault of the software met on the way, or a wish), and the
 * person sends it.
 *
 * draft_feedback (Pinegrap AI) and POST
 * /workspace/claude/requests/{id}/feedback (Claude) keep one draft in the
 * request's work file as `feedback` (text, by, state, at); neither sends
 * anything. The card under the answer (assets/js/pg_assistant_feedback.js)
 * shows it in a text field, and its "Send feedback" posts the panel action
 * feedback_send with what the field then holds: the one road to
 * api.kodpen.com, as the Send feedback window. What the person decided
 * comes back through assistant_talk_decide as sent or dismiss.
 *
 * A draft is kept, and drawn, only when the problem report's scan
 * (pg_problem_report_leaks()) finds nothing in it, and only where the
 * Feedback row itself is drawn (pg_vendor_feedback_shown()). Files only: no
 * table or column.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/vendor_feedback.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report.php');

/** A feedback card's id: this and its request's. */
if (!defined('WS_AI_FEEDBACK_CARD')) {
    define('WS_AI_FEEDBACK_CARD', 'feedback:');
}

/** From this share of common words on, two drafts tell of the same fault. */
if (!defined('WS_AI_FEEDBACK_SAME')) {
    define('WS_AI_FEEDBACK_SAME', 0.6);
}

/* ---------------------------------------------------------------------------
   The tool
   ------------------------------------------------------------------------ */

/**
 * The tools of this file. Pure.
 *
 * @return string[]
 */
function ws_ai_feedback_tool_names()
{
    return array('draft_feedback');
}

/**
 * Does this site send feedback at all: not under a private label, not in
 * demo mode.
 *
 * @return bool
 */
function ws_ai_feedback_shown()
{
    return pg_vendor_feedback_shown(defined('PRIVATE_LABEL') && PRIVATE_LABEL, function_exists('pg_demo') && pg_demo());
}

/**
 * The rule of the tool: the asker's own talk with Pinegrap AI, on a site
 * that sends feedback. Pure.
 *
 * @param array      $row     ws_ai_requests
 * @param array|null $channel the request's channel
 * @param bool       $shown   ws_ai_feedback_shown()
 * @return bool
 */
function ws_ai_feedback_allowed($row, $channel, $shown)
{
    return $shown && ws_ai_own_plans_talk($row, $channel);
}

/**
 * What a draft holds and what it never holds, for both assistants. Pure.
 *
 * @return string
 */
function ws_ai_feedback_holds()
{
    return 'The text says what was tried, what happened, the name of the screen and the error as the panel worded it, at most ' . PG_VENDOR_FEEDBACK_MAX_TEXT . ' characters, in the language of the request. It leaves the site: never put in it a customer\'s or a colleague\'s name, an e-mail, a phone number, an order, the words of a message, a note or a plan, a page address, a key or a password.';
}

/**
 * When a report is offered and when it is not, for both assistants. Pure.
 *
 * @return string
 */
function ws_ai_feedback_when()
{
    return 'when they ask to report a fault or a wish about the software; or, when a tool failed twice for a reason of the software or the software lacks what they asked for, offer it in one sentence of your answer and draft it once they say yes. Never offer it for a missing permission or scope, a used-up allowance, an assistant that cannot be reached or a value typed wrong. A fault whose card they dismissed is not offered again in the same talk.';
}

/**
 * What every request is told about reporting to Kodpen; none where the site
 * sends no feedback. Pure but for the model assistant that runs.
 *
 * @param bool $shown ws_ai_feedback_shown()
 * @return string[]
 */
function ws_ai_feedback_rules($shown)
{
    // A model assistant has no such draft (ws_ai_feedback_allowed()).
    if ($shown && function_exists('ws_model_running') && ws_model_running()) {
        return array('- A fault of the software or a wish is reported to Kodpen, its maker, by the person, never by you: asked to report something, say that they send it themselves from the account menu at the top right, Help & Support > Feedback.');
    }

    return $shown
        ? array('- A fault of the software or a wish is reported to Kodpen, its maker, by the person, never by you. In their own talk with you, draft it with draft_feedback ' . ws_ai_feedback_when() . ' Anywhere else there is no draft: asked to report something, say that they send it themselves from the account menu at the top right, Help & Support > Feedback.')
        : array();
}

/**
 * The tool, while it is offered.
 *
 * @param callable $tool ws_ai_tools()'s builder
 * @param array    $row
 * @return array[]
 */
function ws_ai_feedback_tools($tool, $row)
{
    if (((int) ($row['channel_id'] ?? 0) <= 0) || !ws_ai_feedback_shown() || !ws_ai_feedback_allowed($row, ws_channel((int) $row['channel_id']), true)) {
        return array();
    }

    return array($tool('draft_feedback', 'Draft a message to Kodpen, the maker of this software, as a card under your answer. It sends nothing: the person reads it, changes it and sends it with the card\'s button, so never write that it was reported. Use it ' . ws_ai_feedback_when() . ' One card an answer. ' . ws_ai_feedback_holds() . ' Do not repeat the text in your answer.', array(
        'text'        => array('type' => 'string', 'description' => 'The message. Its first line "Pinegrap AI:" is put there for you.'),
        'asked_again' => array('type' => 'boolean', 'description' => 'True only when the person\'s newest line itself asks to report a fault whose card they dismissed before.'),
    ), array('text')));
}

/* ---------------------------------------------------------------------------
   The draft
   ------------------------------------------------------------------------ */

/**
 * A draft as the card shows it: its line ends made \n, one first line that
 * names who wrote it. Pure but for a model assistant's name.
 *
 * @param mixed  $text
 * @param string $by   ai | claude | model:<id>
 * @return string '' for no text
 */
function ws_ai_feedback_text($text, $by)
{
    $name = (ws_talk_model_id($by) > 0) ? ws_talk_assistant_name($by) : (($by === 'claude') ? 'Claude' : 'Pinegrap AI');
    $text = trim(str_replace(array("\r\n", "\r"), "\n", is_string($text) ? $text : ''));
    $text = trim(preg_replace('/^(?:Pinegrap AI|Claude|' . preg_quote($name, '/') . '):[ \t]*/iu', '', $text) ?? '');

    return ($text !== '') ? $name . ":\n" . $text : '';
}

/**
 * What in a text could name a person or the server, as the problem report
 * looks for it.
 *
 * @param string $text
 * @return string[] pg_problem_report_leaks()
 */
function ws_ai_feedback_leaks($text)
{
    return pg_problem_report_leaks($text, pg_problem_report_roots(), pg_problem_report_site_hosts());
}

/**
 * Do two drafts tell of the same fault: the share of their words, four
 * letters or longer, that both hold. Pure.
 *
 * @param string $one
 * @param string $other
 * @return bool
 */
function ws_ai_feedback_same($one, $other)
{
    $words = function ($text) {
        preg_match_all('/[\p{L}\p{N}_]{4,}/u', mb_strtolower(ws_ai_feedback_text($text, 'ai'), 'UTF-8'), $found);

        return array_diff(array_unique((array) ($found[0] ?? array())), array('pinegrap'));
    };
    $one = $words($one);
    $other = $words($other);
    $all = count(array_unique(array_merge($one, $other)));

    return ($all > 0) && ((count(array_intersect($one, $other)) / $all) >= WS_AI_FEEDBACK_SAME);
}

/**
 * Why a draft is not kept, for the assistant; '' when it may be. Pure.
 *
 * @param string   $text      ws_ai_feedback_text()
 * @param string[] $leaks     ws_ai_feedback_leaks()
 * @param string[] $dismissed the drafts set aside in this conversation
 * @param bool     $again     the person asks for a dismissed one themselves
 * @return string
 */
function ws_ai_feedback_refused($text, $leaks, $dismissed, $again)
{
    if ($text === '') {
        return 'The draft is empty. Nothing was kept.';
    }

    if (pg_vendor_feedback_length($text) > PG_VENDOR_FEEDBACK_MAX_TEXT) {
        return 'The draft is longer than ' . PG_VENDOR_FEEDBACK_MAX_TEXT . ' characters with its first line. Nothing was kept; shorten it.';
    }

    if ($leaks) {
        $names = array('email' => 'an e-mail address', 'ip' => 'an IP address', 'host' => 'a site or server name', 'path' => 'a path on the server', 'query' => 'an address with its values');
        $found = array_map(function ($kind) use ($names) {
            return $names[$kind] ?? $kind;
        }, array_values($leaks));

        return 'The draft holds ' . implode(', ', $found) . '. Nothing was kept; write it without.';
    }

    if (!$again) {
        foreach ((array) $dismissed as $one) {
            if (ws_ai_feedback_same($text, $one)) {
                return 'The person dismissed a card on this fault in this talk. Do not offer it again; only when they ask for it themselves, call with asked_again true.';
            }
        }
    }

    return '';
}

/**
 * The drafts of these work files the person set aside. Pure.
 *
 * @param array[] $files ws_talk_work_file()
 * @return string[]
 */
function ws_ai_feedback_dismissed($files)
{
    $out = array();

    foreach ((array) $files as $file) {
        if (((string) ($file['feedback']['state'] ?? '')) === 'dismissed') {
            $out[] = (string) ($file['feedback']['text'] ?? '');
        }
    }

    return $out;
}

/**
 * The work files of a talk's requests since its last New conversation.
 *
 * @param int $channel_id
 * @return array[]
 */
function ws_ai_feedback_talk_files($channel_id)
{
    $files = array();

    foreach (db_items("SELECT id FROM ws_ai_requests WHERE channel_id = '" . (int) $channel_id . "' AND message_id > '" . ws_channel_floor((int) $channel_id) . "'") as $request) {
        $files[] = ws_talk_work_file((int) $request['id']);
    }

    return $files;
}

/**
 * Keeps a draft for the answer's card, one a request: a second is refused.
 * Nothing is sent.
 *
 * @param int    $request_id
 * @param string $text ws_ai_feedback_text(), let through by ws_ai_feedback_refused()
 * @param string $by   ai | claude | model:<id>
 * @return array error, or ok and note; second when a card is already there
 */
function ws_ai_feedback_keep($request_id, $text, $by)
{
    $second = false;
    $written = ws_talk_work_file_change((int) $request_id, function ($file) use ($text, $by, &$second) {
        if (!empty($file['feedback'])) {
            $second = true;

            return $file;
        }

        $file['feedback'] = array('text' => $text, 'by' => $by, 'state' => 'draft', 'at' => time());

        return $file;
    });

    if ($second) {
        return array('error' => 'This answer already carries a feedback card; an answer has one. Nothing was kept.', 'second' => true);
    }

    return $written
        ? array('ok' => true, 'note' => 'Shown under your answer, not sent: the person sends it with the card\'s button. Do not repeat its text, and do not say it was reported.')
        : array('error' => 'The draft could not be kept.');
}

/**
 * draft_feedback for a request of the asker's own talk.
 *
 * @param array $row
 * @param array $args text, asked_again
 * @return array error, or ok and note
 */
function ws_ai_feedback_tool_run($row, $args)
{
    $shown = ws_ai_feedback_shown();
    $channel = ((int) ($row['channel_id'] ?? 0) > 0) ? ws_channel((int) $row['channel_id']) : null;

    if (!ws_ai_feedback_allowed($row, $channel, $shown)) {
        return array('error' => $shown
            ? 'A report is drafted only in the person\'s own talk with you. Here say that they send it from the account menu, Help & Support > Feedback.'
            : 'This site sends no feedback to Kodpen. Do not offer it.');
    }

    $by = (string) ($row['agent'] ?? 'ai');
    $text = ws_ai_feedback_text($args['text'] ?? '', $by);
    $refused = ws_ai_feedback_refused($text, ws_ai_feedback_leaks($text), ws_ai_feedback_dismissed(ws_ai_feedback_talk_files((int) $channel['id'])), !empty($args['asked_again']));

    return ($refused !== '') ? array('error' => $refused) : ws_ai_feedback_keep((int) $row['id'], $text, $by);
}

/* ---------------------------------------------------------------------------
   The card
   ------------------------------------------------------------------------ */

/**
 * A draft's card under its answer. None where the site sends no feedback,
 * and none for a draft not yet sent that the scan finds something in. Pure
 * but for lang() and ws_time_label().
 *
 * @param int        $request_id
 * @param array|null $feedback the work file's feedback: text, by, state, at
 * @param bool       $shown    ws_ai_feedback_shown()
 * @param callable   $leaks    fn(string text): string[] (ws_ai_feedback_leaks())
 * @return array|null id, assistant, state (draft, sent, dismissed), title,
 *                    text, line, max, words
 */
function ws_ai_feedback_card($request_id, $feedback, $shown, $leaks)
{
    $text = is_array($feedback) ? (string) ($feedback['text'] ?? '') : '';
    $state = is_array($feedback) ? (string) ($feedback['state'] ?? '') : '';

    if (($text === '') || !in_array($state, array('draft', 'sent', 'dismissed'), true)) {
        return null;
    }

    if (($state === 'draft') && (!$shown || $leaks($text))) {
        return null;
    }

    $lines = array(
        'draft'     => '',
        'sent'      => lang(array('string' => 'Sent · {var:1}', 'vars' => ws_time_label((int) ($feedback['at'] ?? 0)))),
        'dismissed' => lang('Dismissed'),
    );

    return array(
        'id'        => WS_AI_FEEDBACK_CARD . (int) $request_id,
        'assistant' => ws_talk_assistant_known((string) ($feedback['by'] ?? '')) ? (string) $feedback['by'] : 'ai',
        'state'     => $state,
        'title'     => lang('Feedback to Kodpen'),
        'text'      => ($state === 'draft') ? $text : '',
        'line'      => $lines[$state],
        'max'       => PG_VENDOR_FEEDBACK_MAX_TEXT,
        'words'     => array(
            'field'   => lang('Your feedback'),
            'site'    => lang('Include this site\'s address'),
            'meta'    => pg_vendor_feedback_sent_with(),
            'send'    => lang('Send feedback'),
            'dismiss' => lang('Dismiss'),
            'email'   => lang('Add an e-mail for an answer'),
            'empty'   => lang('Write your feedback first.'),
            'failed'  => lang('Your feedback could not be sent now. Please try again later.'),
            'sent'    => lang('Sent'),
            'does'    => lang('Sends this text to Kodpen. A sent message cannot be taken back.'),
            'open'    => lang('Show the card'),
        ),
    );
}

/**
 * The card of a work file, as the site stands now.
 *
 * @param int   $request_id
 * @param array $file ws_talk_work_file()
 * @return array|null ws_ai_feedback_card()
 */
function ws_ai_feedback_card_of($request_id, $file)
{
    return empty($file['feedback']) ? null
        : ws_ai_feedback_card($request_id, $file['feedback'], ws_ai_feedback_shown(), 'ws_ai_feedback_leaks');
}

/**
 * What a later turn of the talk is told of a draft: that it was there and
 * what the person did with it. Pure.
 *
 * @param array $file ws_talk_work_file()
 * @return array[] title, state, rows, handle; none without a draft
 */
function ws_ai_feedback_told($file)
{
    $states = array('draft' => 'drafted, not sent', 'sent' => 'sent by the person', 'dismissed' => 'dismissed, do not offer it again');
    $state = (string) ($file['feedback']['state'] ?? '');

    if (!isset($states[$state])) {
        return array();
    }

    return array(array(
        'title'  => 'Feedback to Kodpen',
        'state'  => $states[$state],
        'rows'   => array('text: ' . mb_substr(preg_replace('/\s+/u', ' ', (string) ($file['feedback']['text'] ?? '')), 0, 220)),
        'handle' => '',
    ));
}

/* ---------------------------------------------------------------------------
   The person's decision
   ------------------------------------------------------------------------ */

/**
 * The request a feedback card's id names. Pure.
 *
 * @param mixed $card_id "feedback:12"
 * @return int 0 for none
 */
function ws_ai_feedback_of($card_id)
{
    return (is_string($card_id) && preg_match('/^' . preg_quote(WS_AI_FEEDBACK_CARD, '/') . '([1-9][0-9]{0,9})$/', $card_id, $match)) ? (int) $match[1] : 0;
}

/**
 * A draft after a decision: dismiss sets it aside, sent marks one that
 * feedback_send has just taken. One already decided stays. Pure.
 *
 * @param array  $feedback
 * @param string $decision dismiss | sent
 * @param int    $now
 * @return array|null null for an unknown decision
 */
function ws_ai_feedback_after($feedback, $decision, $now)
{
    $states = array('dismiss' => 'dismissed', 'sent' => 'sent');

    if (!isset($states[$decision])) {
        return null;
    }

    if (($feedback['state'] ?? '') === 'draft') {
        $feedback['state'] = $states[$decision];
        $feedback['at'] = (int) $now;
    }

    return $feedback;
}

/**
 * Keeps what the person did with the card of a request of their own talk.
 * Nothing is sent here: the card has posted feedback_send before `sent`.
 *
 * @param array  $viewer
 * @param array  $talk       the talk's channel row
 * @param int    $request_id
 * @param string $decision   dismiss | sent
 * @return array ok, error, card
 */
function ws_ai_feedback_decide($viewer, $talk, $request_id, $decision)
{
    $none = array('ok' => false, 'error' => lang('That proposal could not be found.'), 'card' => null);
    $row = db_item("SELECT id, channel_id, requested_by FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'");

    if (!is_array($row) || ((int) ($row['channel_id'] ?? 0) !== (int) $talk['id']) || ((int) ($row['requested_by'] ?? 0) !== (int) $viewer['id'])) {
        return $none;
    }

    $kept = null;

    if (empty(ws_talk_work_file((int) $request_id)['feedback'])) {
        return $none;
    }

    $written = ws_talk_work_file_change((int) $request_id, function ($file) use ($decision, &$kept) {
        $kept = ws_ai_feedback_after((array) ($file['feedback'] ?? array()), $decision, time());

        if ($kept !== null) {
            $file['feedback'] = $kept;
        }

        return $file;
    });

    return ($written && ($kept !== null))
        ? array('ok' => true, 'error' => '', 'card' => ws_ai_feedback_card_of((int) $request_id, array('feedback' => $kept)))
        : $none;
}

/* ---------------------------------------------------------------------------
   Claude's half
   ------------------------------------------------------------------------ */

/**
 * What Claude's brief says of the feedback route for a request of a talk;
 * '' where the site sends no feedback. Pure.
 *
 * @param int  $request_id
 * @param bool $shown ws_ai_feedback_shown()
 * @return string
 */
function ws_claude_feedback_told($request_id, $shown)
{
    return $shown
        ? ' A fault of the software or a wish is reported to Kodpen, its maker, by the person: draft it as a card under your answer with POST /workspace/claude/requests/' . (int) $request_id . '/feedback (text) ' . ws_ai_feedback_when() . ' It sends nothing, so never write that it was reported. ' . ws_ai_feedback_holds()
        : '';
}
