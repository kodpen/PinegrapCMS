<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a person chooses as they press Apply on a proposed
 * change (changes.php). A kind of record declares its choices under
 * 'choices' in ws_change_types(), key => array:
 *   form     'switch': starts off, and the change runs without it;
 *            'tick': the change does not run until it is set;
 *            'text': nor until this is written, filled in for who presses
 *            (one or more e-mail addresses)
 *   actions  the actions of the kind it belongs to
 *   file     the file under includes/workspace/ holding its functions
 *   label    its words on the card
 *   shows    function(action, record id, values): null where the choice has
 *            nothing to say, else off and on, the sentence the card gives
 *            while it is unset and while it is set; of a text, off for who
 *            does not press, on for who does, and value
 *   refuses  of a text, function(text): why it cannot be used, or ''
 *   starts   optional function(viewer, action, record id): called before
 *            the write where it is set; what it answers is called after a
 *            write that succeeded and answers the facts to keep
 *   said     optional function(set, facts): what was chosen and what came of
 *            it, for the decision and the applied card; it names nobody
 *
 * What was set comes as an argument of the press, never from the proposal:
 * an assistant, a tier, a leave, a job, a flow, "Apply all" and an
 * application pass none, so a switch stays off there and a change that
 * needs a tick is not written. Loaded by ws_change_choices_load().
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
 * The choices a change offers, each with the sentences it gives.
 *
 * @param array  $declared  the kind's 'choices'
 * @param string $action
 * @param int    $record_id
 * @param array  $values    field => new value
 * @param array  $row       ws_ai_changes, where the change is stored
 * @return array key => the declaration with off and on, and a text's value
 */
function ws_change_choices_shown($declared, $action, $record_id, $values, $row = array())
{
    $shown = array();

    foreach ((array) $declared as $key => $choice) {
        if (!in_array((string) $action, $choice['actions'], true)) {
            continue;
        }

        ws_change_choice_file($choice);
        $says = call_user_func($choice['shows'], (string) $action, (int) $record_id, (array) $values, (array) $row);

        if (is_array($says)) {
            $shown[(string) $key] = $says + $choice;
        }
    }

    return $shown;
}

/**
 * Loads the file a choice's functions live in.
 *
 * @param array $choice
 */
function ws_change_choice_file($choice)
{
    if (!empty($choice['file'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . basename((string) $choice['file']));
    }
}

/**
 * The choices offered by a proposal as it is stored.
 *
 * @param array $declared
 * @param array $change   ws_ai_changes row
 * @return array ws_change_choices_shown()
 */
function ws_change_choices_of_change($declared, $change)
{
    $fields = json_decode((string) ($change['fields'] ?? ''), true);

    return ws_change_choices_shown($declared, (string) ($change['action'] ?? 'update'), (int) ($change['record_id'] ?? 0), array_column(is_array($fields) ? $fields : array(), 'to', 'name'), $change);
}

/**
 * The choices a press set, of those the change offers. Pure.
 *
 * @param array $shown ws_change_choices_shown()
 * @param mixed $given the keys as the press sent them; a text's as key=text
 * @return string[] the keys; a text's key=text beside its key
 */
function ws_change_choices_set($shown, $given)
{
    $given = is_array($given) ? array_filter($given, 'is_string') : array();
    $set = array();

    foreach ($shown as $key => $choice) {
        if (($choice['form'] ?? '') !== 'text') {
            if (in_array((string) $key, $given, true)) {
                $set[] = (string) $key;
            }

            continue;
        }

        $typed = trim(ws_change_choices_typed($given, (string) $key));

        if ($typed !== '') {
            array_push($set, (string) $key, $key . '=' . mb_substr($typed, 0, 1000));
        }
    }

    return $set;
}

/**
 * What a press typed for a text choice, or ''. Pure.
 *
 * @param string[] $set
 * @param string   $key
 * @return string
 */
function ws_change_choices_typed($set, $key)
{
    foreach ((array) $set as $one) {
        if (strpos((string) $one, $key . '=') === 0) {
            return (string) substr((string) $one, strlen($key) + 1);
        }
    }

    return '';
}

/**
 * Why a change is not written: a tick it needs is not set, or what a text
 * needs is not there (the choice's 'refuses').
 *
 * @param array    $shown ws_change_choices_shown()
 * @param string[] $set   ws_change_choices_set()
 * @return string '' when nothing is missing
 */
function ws_change_choices_missing($shown, $set)
{
    foreach ($shown as $key => $choice) {
        if (($choice['form'] === 'tick') && !in_array((string) $key, $set, true)) {
            return lang(array('string' => 'This is applied only by a person who ticks "{var:1}" on its card.', 'vars' => (string) $choice['label']));
        }

        $refusal = ($choice['form'] === 'text') ? (string) call_user_func($choice['refuses'], ws_change_choices_typed($set, (string) $key)) : '';

        if ($refusal !== '') {
            return $refusal;
        }
    }

    return '';
}

/**
 * Starts what the set choices do, before the change is written.
 *
 * @param array    $shown
 * @param string[] $set
 * @param array    $viewer
 * @param string   $action
 * @param int      $record_id
 * @return callable[] key => to be called once the change is written
 */
function ws_change_choices_start($shown, $set, $viewer, $action, $record_id)
{
    $begun = array();

    foreach ($set as $key) {
        if (!empty($shown[$key]['starts'])) {
            $begun[$key] = call_user_func($shown[$key]['starts'], $viewer, (string) $action, (int) $record_id);
        }
    }

    return $begun;
}

/**
 * Does what the set choices do, the change being written.
 *
 * @param array      $shown
 * @param string[]   $set
 * @param callable[] $begun ws_change_choices_start()
 * @return array key => set, facts: what ws_change_choices_keep() keeps
 */
function ws_change_choices_finish($shown, $set, $begun)
{
    $kept = array();

    foreach (array_keys($shown) as $key) {
        $on = in_array((string) $key, $set, true);
        $kept[$key] = array('set' => $on, 'facts' => ($on && isset($begun[$key])) ? (array) call_user_func($begun[$key]) : array());
    }

    return $kept;
}

/**
 * Keeps what was chosen with the change, beside what else its snapshot holds.
 *
 * @param int   $change_id ws_ai_changes
 * @param array $kept      ws_change_choices_finish()
 */
function ws_change_choices_keep($change_id, $kept)
{
    if (!$kept) {
        return;
    }

    $held = (string) db_value("SELECT snapshot FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'");
    $held = ($held === '') ? array() : json_decode($held, true);

    if (is_array($held)) {
        db_q("UPDATE ws_ai_changes SET snapshot = ? WHERE id = ?", array(json_encode(array('choices' => $kept) + $held, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $change_id));
    }
}

/**
 * What was chosen and what came of it, a sentence a choice.
 *
 * @param array $declared the kind's 'choices'
 * @param mixed $kept     ws_change_choices_finish(), or a snapshot's 'choices'
 * @return string[]
 */
function ws_change_choices_said($declared, $kept)
{
    $lines = array();

    foreach (is_array($kept) ? $kept : array() as $key => $one) {
        if (empty($declared[$key]['said']) || !is_array($one)) {
            continue;
        }

        ws_change_choice_file($declared[$key]);
        $lines[] = (string) call_user_func($declared[$key]['said'], !empty($one['set']), (array) ($one['facts'] ?? array()));
    }

    return array_values(array_filter($lines, 'strlen'));
}

/**
 * The choices on a waiting card: each one's sentence, and its switch or tick
 * for who may set it. The sentence follows the switch, as it does in the
 * event screen's own question (pg_calendar_event_notice_question()). A press
 * reads the set ones by their data-ws-choice. Pure but for lang().
 *
 * @param array $shown     ws_change_choices_shown()
 * @param int   $change_id
 * @param bool  $offered   whether the reader's press may set them
 * @return string HTML
 */
function ws_change_choices_html($shown, $change_id, $offered)
{
    $html = '';

    foreach ($shown as $key => $choice) {
        $id = 'ws_choice_' . (int) $change_id . '_' . $key;

        // A box to type in: what is in it is for who presses, so the others
        // read the sentence alone.
        if ($choice['form'] === 'text') {
            $html .= '<div class="ws-change-choice"><p class="ws-change-warning mb-0" id="' . h($id) . '_said">' . h($offered ? $choice['on'] : $choice['off']) . '</p>'
                . ($offered ? '<label class="pg-text-2 d-block mt-2 mb-1" for="' . h($id) . '">' . h($choice['label']) . '</label><input class="pg-input" type="email" multiple required maxlength="500" autocomplete="off" id="' . h($id) . '" data-ws-choice="' . h((string) $key) . '" value="' . h($choice['value']) . '" aria-describedby="' . h($id) . '_said">' : '')
                . '</div>';

            continue;
        }

        $html .= '<div class="ws-change-choice"><p class="ws-change-warning mb-0" id="' . h($id) . '_said" aria-live="polite" data-off="' . h($choice['off']) . '" data-on="' . h($choice['on']) . '">' . h($choice['off']) . '</p>';

        if ($offered) {
            $tick = ($choice['form'] === 'tick');
            $html .= '<label class="d-inline-flex align-items-center gap-2 mt-2"><input class="' . ($tick ? 'pg-checkbox' : 'pg-switch') . '" type="checkbox"' . ($tick ? ' required' : '') . ' autocomplete="off" data-ws-choice="' . h((string) $key) . '" data-alone="' . h(lang('What is switched on beside a change goes only with that change\'s own button; approved together, it stays off.')) . '" aria-describedby="' . h($id) . '_said"'
                . ' onchange="var t = this.closest(\'.ws-change-choice\').firstElementChild; t.textContent = t.getAttribute(this.checked ? \'data-on\' : \'data-off\');">'
                . '<span class="pg-text-2">' . h($choice['label']) . '</span></label>';
        }

        $html .= '</div>';
    }

    return $html;
}
