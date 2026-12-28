<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a condition on the record that starts a flow ("tell me of
 * orders over 5,000"), asked of Pinegrap AI. A scheduled action's drafting
 * call checks days, hours and counts of the site, not that record; a ready
 * setup or a flow with a condition box does. Here is how the condition is
 * found in a sentence and what the conversation is told to do with it, and
 * the words both drafting tools use for the draft's card.
 *
 * Loaded with require_once by scheduled_draft.php and flow_draft.php where
 * they draft.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');

/**
 * The sums of a text that something is compared with: "5.000 TL üstü",
 * "500 doları geçerse", "over $500", "€500 or more". One in quotation marks
 * is part of a title or a message and is none. Read in Turkish and English.
 *
 * @param string $text
 * @return array[] text, minors (ws_change_currency_named())
 */
function ws_draft_start_sums($text)
{
    $text = (string) preg_replace('/"[^"]*"|“[^”]*”|«[^»]*»/u', ' ', (string) $text);
    $out = array();

    foreach (ws_change_currency_named($text, ws_change_currencies())['figures'] as $figure) {
        $said = preg_quote($figure['text'], '~');
        $after = '[\'’]?\p{L}{0,4}\s+(?:ve\s+|veya\s+|ya\s+da\s+)?(?:daha\s+)?(?:üst|üzer|yukarı|fazla|büyük|yüksek|çok(?!\p{L})|aş[ıaty]|geç(?!ik|m[iı]ş\p{L}*\s+gün)|alt[ıi]n?[dt]?|az(?!\p{L})|düşük|küçük)';
        $after_en = '\s+(?:(?:or|and)\s+)?(?:more|over|above|up|less|under|below)(?!\p{L})';
        $before = '(?<!\p{L})(?:over|above|under|below|than|exceed(?:s|ing|ed)?|pass(?:es|ed)?|reach(?:es|ed)?|at\s+least|at\s+most|en\s+az|en\s+çok|en\s+fazla)\s+(?:a\s+total\s+of\s+)?';

        if (preg_match('~' . $said . '(?:' . $after . '|' . $after_en . ')|' . $before . $said . '~ui', $text)) {
            $out[] = array('text' => $figure['text'], 'minors' => $figure['minors']);
        }
    }

    return $out;
}

/**
 * What a drafting call's answer asks of the record that starts the flow: the
 * conditions it named so, or a sum the sentence compares with that no count
 * of the draft is compared with.
 *
 * @param array  $draft ws_scheduled_draft_parse()
 * @param string $text  the sentence
 * @return array|null asks (in words), sum (a sum is compared); null for none
 */
function ws_draft_start_asked($draft, $text)
{
    $asks = array();
    $values = array();

    foreach ((array) ($draft['conditions'] ?? array()) as $condition) {
        $type = is_array($condition) ? ($condition['type'] ?? '') : '';

        if ($type === 'record') {
            $asks[] = trim(is_scalar($condition['asks'] ?? null) ? mb_substr((string) $condition['asks'], 0, 200) : '');
        } elseif (($type === 'metric') && is_numeric($condition['value'] ?? null)) {
            $values[] = (int) round((float) $condition['value'] * 100);
        }
    }

    $event = (is_array($draft['when'] ?? null) ? ($draft['when']['type'] ?? '') : '') === 'event';
    $sums = array_values(array_filter(ws_draft_start_sums($text), function ($sum) use ($values) {
        return !array_intersect($sum['minors'], $values);
    }));

    if (empty($asks) && (!$event || empty($sums))) {
        return null;
    }

    $asks = array_values(array_unique(array_filter($asks, 'strlen')));

    return array('asks' => $asks ? implode('; ', $asks) : 'compared with ' . implode(', ', array_column($sums, 'text')), 'sum' => !empty($sums));
}

/**
 * The ready setups that start with the same event and ask for an amount
 * themselves, whole, as read_flow gives them: only those this person is
 * offered and the site can run.
 *
 * @param array  $asker
 * @param string $event a key of ws_events_catalog()
 * @return array[] ws_flow_ready_ai_entry()
 */
function ws_draft_start_ready($asker, $event)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_ready.php');

    $out = array();

    foreach (ws_flow_ready_for($asker, 'setup') as $entry) {
        if (($entry['start'] === 'event:' . $event) && ($entry['amount_in'] !== '') && $entry['usable']) {
            $made = ws_flow_ready_ai_entry($entry, '');
            unset($made['area']);
            $out[] = $made;
        }
    }

    return array_slice($out, 0, 3);
}

/**
 * What the conversation is told of a sentence with a condition on the record
 * that starts it: the ready setup that does it, or to draft it with
 * propose_flow, which is given from the next step on. The sentence is kept,
 * so that it is not drafted as a scheduled action again.
 *
 * @param array  $row      the request
 * @param array  $state    the conversation, by reference: scheduled_flow, tools_loaded
 * @param int    $steps    the step that drafted
 * @param string $sentence
 * @param array  $result   ws_scheduled_draft(): start (ws_draft_start_asked()), when
 * @param array  $asker
 * @return string
 */
function ws_draft_start_told($row, &$state, $steps, $sentence, $result, $asker)
{
    $state['scheduled_flow'][] = $sentence;
    $when = is_array($result['when'] ?? null) ? $result['when'] : array();
    $event = (($when['type'] ?? '') === 'event') ? (string) ($when['event'] ?? '') : '';
    $ready = ($result['start']['sum'] && ($event !== '')) ? ws_draft_start_ready($asker, $event) : array();
    $told = 'Nothing was drafted yet from "' . $sentence . '": it is only for records that meet a condition (' . $result['start']['asks'] . '), which a flow checks and this tool does not.'
        . ' Never write that the condition cannot be checked, and never draft it without the condition.';

    if ($ready) {
        $told .= ' Ready for this: ' . json_encode($ready, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            . ' When one does all that is asked, draft nothing: name it as its note says, with the amount to type.';
    }

    // The last call of a request only writes words (ws_ai_step()): the flow
    // needs one before it.
    $turn = ($steps + 1) < (ws_ai_request_turns($row, $state) - 1);
    $given = $turn ? ws_ai_load_tools_run($row, $state, array('names' => array('propose_flow'))) : array('error' => '');

    if (isset($given['error'])) {
        return $told . ($ready ? ' Otherwise say' : ' It could not be drafted in this answer: say') . ' that it is built on the Flows canvas with its start, the box "' . lang('Read a record') . '" and the box "' . lang('Condition') . '".';
    }

    return $told . ($ready ? ' Otherwise call' : ' Call') . ' propose_flow with the same request: '
        . (($event !== '')
            ? 'the start (read as ' . json_encode($when, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . '), a record_get box with id {{trigger.record_id}}, a condition box on what that box read ({{node.ID.total}} for an order\'s total)'
            : 'its start, and a records_find box whose where holds the condition')
        . ', then the rest. An amount is compared in whole units, as the person wrote it, with its currency.'
        . ($result['start']['sum'] ? ' If the amount is only part of a text to send, call propose_scheduled_action again with that text in quotation marks.' : '');
}

/**
 * Why a new flow is sent back once: an event starts it, the person's line
 * compares something with a sum, and no box of it compares anything.
 *
 * @param string $request the person's line
 * @param mixed  $boxes   the boxes as they were sent: kind, settings
 * @return string '' when it stands
 */
function ws_draft_start_unchecked($request, $boxes)
{
    $event = false;

    foreach (array_filter((array) $boxes, 'is_array') as $box) {
        $config = (array) ($box['settings'] ?? array());
        $kind = $box['kind'] ?? '';
        $event = $event || ($kind === 'event');

        if (($kind === 'condition') || !empty($config['where'])) {
            return '';
        }
    }

    if (!$event) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen.php');
    $sums = ws_draft_start_sums(ws_talk_person_words($request));

    return !$sums ? '' : 'Not drafted yet: the person compares something with "' . $sums[0]['text'] . '", and no box of this flow does. After the start add a record_get box with id {{trigger.record_id}} and a condition box on what it read ({{node.ID.total}} for an order\'s total), in whole units as the person wrote it, with its currency, and call propose_flow again with all of it. If the sum is no condition, send the flow again as it is.';
}

/**
 * What an answer calls the button of a draft's card, as it is written on it,
 * and how it writes an amount.
 *
 * @return string
 */
function ws_draft_button_told()
{
    return ' The button is called “' . lang('Open as a flow') . '”: write exactly that, no other name.'
        . ' Write an amount as money alone (14 dollars), never with the figure a box keeps (1400).';
}
