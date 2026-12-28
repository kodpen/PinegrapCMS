<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Pinegrap AI: which requests are given the tools that write.
 *
 * No list of verbs holds every way to ask for a change ("make it Friday",
 * "tie it to its contact"), so the change group is called by what kind of
 * sentence a request is: every request takes it but one that plainly asks or
 * reads (ws_ai_only_asks()). The other groups that write are called by their
 * nouns, kept for the next lines of the same conversation
 * (ws_ai_groups_kept()), and an answer that denies a tool the request was not
 * given is sent back once (ws_ai_denied_told()).
 *
 * What a tool may do is not decided here: each keeps its own gate.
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
 * How many earlier lines of a conversation are looked at for the groups a
 * short line goes on with.
 */
define('WS_AI_GROUPS_KEPT_LINES', 5);

/**
 * The groups of ws_ai_tool_groups() whose tools make or change something.
 * Pure.
 *
 * @return string[]
 */
function ws_ai_writing_groups()
{
    return array('change', 'task', 'schedule', 'flow', 'voice', 'design', 'live_page', 'canvas', 'drawing3d', 'picture', 'post', 'document');
}

/**
 * The sentences of a request as its rules read them: in small letters, both
 * letters i as one, and x for a name in quotes, a tag and a mention. Pure but
 * for lang().
 *
 * @param string $request
 * @return string[]
 */
function ws_ai_request_sentences($request)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen.php');
    $text = ws_ai_request_plain(preg_replace(array('/<[@#][^>]*>/u', '/["“„«][^"”“»\n]*["”“»]/u', "/(^|\\s)'[^'\\n]*'/u", '/(^|\s)@[\w.-]+/u'), ' x ', ws_talk_person_words($request)));

    return preg_split('/(?<=[.!?;:])\s+|\n+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: array();
}

/**
 * Small letters with both letters i read as one: a capital I may be either.
 * Pure.
 *
 * @param string $text
 * @return string
 */
function ws_ai_request_plain($text)
{
    return str_replace(array('ı', "i\u{0307}"), 'i', mb_strtolower((string) $text, 'UTF-8'));
}

/**
 * The parts of a sentence, "cancel it, tell the customer and open a task" in
 * three, without its greetings. Pure.
 *
 * @param string $sentence ws_ai_request_sentences()
 * @return string[]
 */
function ws_ai_sentence_parts($sentence)
{
    $greeting = '/^(?:merhaba|selam|günaydin|iyi\s\S+|teşekkür\w*(?:\s\S+)?|sağ\s?ol\w*|hello|hi|hey|good\s\w+|thanks?(?:\s\w+)?|please|lütfen|x)?$/u';
    $parts = array();

    foreach (preg_split('/,\s|\s(?:ve|sonra|ama|and|then|but)\s/u', $sentence) as $part) {
        $part = trim($part, " \t\r.!?;:()\"'");

        if (!preg_match($greeting, $part)) {
            $parts[] = preg_replace('/^(?:lütfen|please|peki|so|ok|also)\s/u', '', $part);
        }
    }

    return $parts;
}

/**
 * Does a request plainly ask or read: every sentence of it is a question, asks
 * to be shown or told something, or is a greeting. Turkish and English are
 * told apart; in another language only a question mark says so. A doubtful
 * request is none, and so is a polite one ("could you move it"). Names in
 * quotes, tags and mentions are not read. Pure.
 *
 * @param string   $request
 * @param string[] $work    word stems that speak of a change, for a part of a
 *                          question that is one ("cancel it, when is it paid
 *                          back?")
 * @return bool
 */
function ws_ai_only_asks($request, $work)
{
    $work = array_map('ws_ai_request_plain', (array) $work);

    $asks = '/\b(?:ne|nedir|neler\w*|neyi|neye|neyin|neydi|nasil\w*|neden|niçin|niye|kim|kimin|kime|kimler\w*|kimde|kaç\w*|hangi\w*|nere\w*|m[iuü]|m[iuü]y[dms]\w*|m[iuü]d[iuü]r)\b'
        . '|^(?:\w+\s)?(?:what\w*|which|who\w*|why|how)\b'
        . '|^(?:\w+\s)?(?:when|where)\s(?:is|are|was|were|do|does|did|will|can|has|have|had|should)\b'
        . '|^(?:is|are|was|were|does|did|has|have|had|am|can i|may i|should|any|do (?:i|we|you|they|the|our|my|any))\b/u';
    // "Whichever is left", "wherever it goes": a question word that asks nothing.
    $whichever = '/\b(?:ise|\w+(?:s[ae]|s[ae]l[ae]r))$|\b(?:ise|\w+(?:[aeiuü]rs[ae]|[dt][iuü]ys[ae]|c[ae]ks[ae]|m[iuü]şs[ae]|yors[ae]))\b/u';
    $reads = '/\b(?:listele|özetle|söyle|anlat|açikla|karşilaştir|hesapla|bul|say|oku|incele|raporla|bana\s(?:\S+\s)*göster)(?:y?[ae]bilir|[iuüae]?r)?(?:\sm[iuü]s[iuü]n(?:[iuü]z)?)?$'
        . '|^(?:list|show me|tell me|summari[sz]e|explain|compare|count|find|describe|look up|search|read)\b'
        . '|\b(?:can|could|would|will)\s(?:you|we)\s(?:please\s)?(?:list|show|tell|summari[sz]e|explain|compare|count|find|describe|look|search|read|see|check)\b/u';
    // "Could you ...", "would it be possible for us to cancel", "shall we".
    $polite = '/r\sm[iuü](?:s[iuü]n|y[iuü]z|y[iuü]m)(?:[iuü]z)?\b|(?:s[ae]k)\b(?:\sm[iuü])?$|\b(?:can|could|would|will)\s(?:you|we)\b/u';

    foreach (ws_ai_request_sentences($request) as $sentence) {
        $marked = (bool) preg_match('/[?؟][\s"\')]*$/u', $sentence);
        $parts = ws_ai_sentence_parts($sentence);

        foreach ($parts as $i => $part) {
            if (preg_match($reads, $part)) {
                continue;
            }

            if (preg_match($polite, $part)) {
                return false;
            }

            $last = ($i === count($parts) - 1);

            if (($last && $marked) || (preg_match($asks, $part) && !preg_match($whichever, $part))) {
                continue;
            }

            // What ends a sentence that asks nothing is said or wanted; an
            // earlier part may be a list of names before its question.
            if ($last) {
                return false;
            }

            foreach ($work as $stem) {
                if (mb_strpos($part, $stem) !== false) {
                    return false;
                }
            }
        }
    }

    return true;
}

/**
 * What a line goes on with ("yes, do that", "make it Friday"): what is read in
 * the newest earlier line that has any. A question goes on with nothing, and
 * one between the two ends the subject.
 *
 * @param string   $request
 * @param string[] $earlier the person's earlier lines, the newest first
 * @param callable $read    line => what it names, a list
 * @return array
 */
function ws_ai_lines_kept($request, $earlier, $read)
{
    $work = ws_ai_tool_groups()['change']['words'];

    foreach (array_merge(array($request), array_slice(array_values((array) $earlier), 0, WS_AI_GROUPS_KEPT_LINES)) as $index => $line) {
        if (ws_ai_only_asks($line, $work)) {
            return array();
        }

        $found = ($index > 0) ? $read($line) : array();

        if ($found) {
            return $found;
        }
    }

    return array();
}

/**
 * The groups that write a line goes on with (ws_ai_lines_kept()). Pure.
 *
 * @param string   $request
 * @param string[] $earlier the person's earlier lines, the newest first
 * @return string[]
 */
function ws_ai_groups_kept($request, $earlier)
{
    // Every line that asks nothing calls the change group.
    return ws_ai_lines_kept($request, $earlier, function ($line) {
        return array_values(array_diff(array_intersect(ws_ai_writing_groups(), ws_ai_tool_groups_called($line, false, array())), array('change')));
    });
}

/**
 * The lines the person wrote in their own talk before a request, the newest
 * first: since its last New conversation and its Compress mark, with the
 * parts it goes on from. None for a request of a channel, a task or a note.
 *
 * @param array $row   ws_ai_requests
 * @param array $asker ws_ai_viewer()
 * @return string[]
 */
function ws_ai_lines_before($row, $asker)
{
    $channel = (((int) ($row['message_id'] ?? 0) > 0) && ((int) ($row['channel_id'] ?? 0) > 0)) ? ws_channel((int) $row['channel_id']) : null;

    if (!ws_channel_is_assistant_talk($channel) || ((int) $channel['created_by'] !== (int) $asker['id'])) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_continue.php');
    $channel = ws_talk_whole($asker, $channel, $row);

    return ws_talk_rows_words(ws_talk_lines($asker, $channel, " AND sender_kind = 'user' AND sender_id = '" . (int) $asker['id'] . "'
        AND id < '" . (int) $row['message_id'] . "' AND id > '" . (int) ($channel['assistant_compact_after'] ?? 0) . "'", 'DESC', WS_AI_GROUPS_KEPT_LINES), 'text');
}

/**
 * Does an answer say that the assistant has no tool, or knows no kind of
 * change, for what was asked? One that names a right, a permission or the PIN
 * tells a true refusal. Read in Turkish and in English. Pure.
 *
 * @param string $text
 * @return bool
 */
function ws_ai_denies_tool($text)
{
    $text = str_replace('ı', 'i', mb_strtolower(str_replace('İ', 'i', (string) $text), 'UTF-8'));

    if (preg_match('/\b(?:yetki|izin|izni|pin\b|permission|not allowed|(?:access|user) rights?\b)/u', $text)) {
        return false;
    }

    $none = '(?:yok\w*|bulamad\w*|bulamiyor\w*|bulunmuyor\w*|bulunmamakta\w*|göremiyor\w*|göremed\w*|sahip değil\w*|mevcut değil\w*|tanimli değil\w*)';
    // "araç" is a vehicle too: the assistant's own, or one that would do it.
    $tool = '(?:arac(?:im|imiz)|araçlar(?:im|imiz)\w*|(?:\w+[ae]c[ae][kğ]\w*|\w+[ae]n|için|\w+m[ae])\s(?:bir\s|uygun\s|herhangi\sbir\s)*ara[çc]\w*|(?:değişiklik|işlem|öneri)\s(?:tür|çeşi[dt])\w*|yeteneğim\w*)';

    return (bool) preg_match('/\b' . $tool . '\b[^.!?\n]{0,60}\b' . $none . '\b/u', $text)
        || (bool) preg_match('/\b(?:no|not have|don[\'’]t have|do not have|haven[\'’]t|lack|without|not given|(?:can(?:not|[\'’]t)|could(?:n[\'’]t| not)) find|isn[\'’]t|not)\s(?:\w+\s){0,3}(?:tools?\b(?=\s(?:to|for|that|which|available|here|with)\b|\s*(?:[.,;!)]|$))|(?:kind|type)s?\sof\schange|change\s(?:kind|type)s?)/u', $text);
}

/**
 * What a model that denies a tool is told, once a request: the change group
 * is loaded where the request was not given it, and the other groups that
 * write are named. Nothing when something was made or proposed already, when
 * no such group is left (the asker's rights gave none), and where the tools
 * are not picked by the request's words (the Studio, a flow's job, the daily
 * digest, an MCP server's alias).
 *
 * @param array  $row   ws_ai_requests
 * @param array  $state by reference: denied_nudged, tools_loaded
 * @param string $text  the answer, or the reason of fail
 * @return string '' when the answer may go
 */
function ws_ai_denied_told($row, &$state, $text)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');

    if (!empty($state['denied_nudged']) || array_filter((array) ($state['proposals'] ?? array())) || !ws_ai_denies_tool($text)
        || !ws_ai_tools_picked_for($row) || (ws_assistant_window_of($row) === 'studio')) {
        return '';
    }

    $groups = array_intersect_key(ws_ai_tool_groups(), array_flip(ws_ai_writing_groups()));
    $writes = array_filter(array_merge(...array_values(array_column($groups, 'tools'))), function ($name) {
        return !preg_match('/^(?:read|find|check)_/', $name);
    });

    // A tool that writes was called: there is one, and a card may stand.
    foreach ((array) ($state['messages'] ?? array()) as $message) {
        foreach ((array) ($message['tool_calls'] ?? array()) as $call) {
            if (in_array((string) ($call['function']['name'] ?? ''), $writes, true)) {
                return '';
            }
        }
    }

    $names = function ($tools) {
        return array_map(function ($tool) {
            return (string) ($tool['function']['name'] ?? '');
        }, $tools);
    };
    $all = ws_ai_request_tools($row);
    $left = array_diff($names($all), $names(ws_ai_tools_offered($row, $state, $all)));
    $named = array();
    $loaded = false;

    foreach ($groups as $key => $group) {
        $tools = array_intersect($group['tools'], $left, $writes);

        if ($tools && ($key === 'change')) {
            $state['tools_loaded'][] = 'change';
            $loaded = true;
        } elseif ($tools) {
            $named[] = implode(', ', $tools) . ' (' . $group['about'] . ')';
        }
    }

    if (!$loaded && !$named) {
        return '';
    }

    $state['denied_nudged'] = 1;

    return 'You were not given every tool, so do not say that there is none.'
        . ($loaded ? ' propose_change is loaded now: its description names the records and fields it takes.' : '')
        . ($named ? ' load_tools ' . ($loaded ? 'also ' : '') . 'brings: ' . implode('; ', $named) . '.' : '')
        . ' If one of these does what was asked, use it, then finish. If none does, say what cannot be done, without a word on tools.';
}

/**
 * The first fail of a Studio's request that proposes nothing is asked about:
 * a model told that its words change nothing calls fail with what is an
 * answer or a question to the person, and the request would close as one
 * that did not finish. A second fail is a failure. Pure.
 *
 * @param array  $state  the request's state: design, proposals, fail_asked
 * @param string $reason what fail was called with
 * @return string what the call is sent back with, '' to let the request fail
 */
function ws_ai_studio_fail_meant($state, $reason)
{
    if (empty($state['design']) || !empty($state['proposals']['pages']) || !empty($state['fail_asked']) || (trim((string) $reason) === '')) {
        return '';
    }

    return 'fail closes the request as one that could not be done. Is a change that was asked for impossible? Then call fail again with the reason. If the request asks for no change and your words answer it, or if they ask the person something you must know first, call answer with those words instead.';
}
