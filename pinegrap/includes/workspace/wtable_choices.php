<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a status choice taken away from a workflow table's column. The
 * rows that hold it take another choice, or are left empty, as the person or
 * the API's caller says for each choice (choice_targets); without that
 * nothing is changed. It is written as a type change from status to status
 * (ws_wtable_column_retype()): one transaction over the rows and the deleted
 * ones, with what flows, rollups and Data widgets typed for the choice
 * following its rows.
 *
 * A choice no row holds goes without a question. Nothing takes its place, so
 * a condition naming it is told and left as it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype_flows.php');

/**
 * The choices a status column no longer has: a choice given another label
 * keeps its key, so it is not one of them. Pure.
 *
 * @param array $was the column's choices (key, label)
 * @param array $now the choices it is given
 * @return array key => label, in the column's order
 */
function ws_wtable_choices_removed($was, $now)
{
    $removed = array();

    foreach ((array) $was as $choice) {
        $removed[(string) ($choice['key'] ?? '')] = (string) ($choice['label'] ?? '');
    }

    foreach ((array) $now as $choice) {
        unset($removed[(string) ($choice['key'] ?? '')]);
    }

    unset($removed['']);

    return $removed;
}

/**
 * How many rows, and how many deleted ones, hold each choice. Pure.
 *
 * @param int     $column_id
 * @param array[] $rows ws_wtable_retype_read()
 * @return array rows (key => count), bin (key => count)
 */
function ws_wtable_choice_counts($column_id, $rows)
{
    $counts = array('rows' => array(), 'bin' => array());

    foreach ((array) $rows as $row) {
        $key = $row['cells'][(string) (int) $column_id] ?? null;
        $where = !empty($row['bin']) ? 'bin' : 'rows';

        if (is_string($key) && ($key !== '')) {
            $counts[$where][$key] = ($counts[$where][$key] ?? 0) + 1;
        }
    }

    return $counts;
}

/**
 * What becomes of each choice taken away: the choice its rows take, '' for
 * an empty cell, null for one that no row holds and nobody gave a target.
 * While rows hold one without a target it is choices_held, with those
 * choices; its move is '' meanwhile. A target is a choice the column keeps
 * or gets in the same save, never one that goes with it. Pure.
 *
 * @param array $was     the column's choices
 * @param array $now     the choices it is given
 * @param array $held    key => rows
 * @param array $bin     key => deleted rows
 * @param mixed $targets key => key, null or '' for empty; null when none is given
 * @return array error, moves, choices (key, label, rows, bin)
 */
function ws_wtable_choice_moves($was, $now, $held, $bin, $targets)
{
    $out = array('error' => '', 'moves' => array(), 'choices' => array());

    if (($targets !== null) && !is_array($targets)) {
        return array('error' => 'choice_targets_invalid') + $out;
    }

    $kept = array_map('strval', array_column((array) $now, 'key'));

    foreach (ws_wtable_choices_removed($was, $now) as $key => $label) {
        $key = (string) $key;

        if (is_array($targets) && array_key_exists($key, $targets)) {
            $target = $targets[$key] ?? '';

            if (!is_scalar($target) || is_bool($target) || (((string) $target !== '') && !in_array((string) $target, $kept, true))) {
                return array('error' => 'choice_target_unknown') + $out;
            }

            $out['moves'][$key] = (string) $target;
            continue;
        }

        $holds = !empty($held[$key]) || !empty($bin[$key]);
        $out['moves'][$key] = $holds ? '' : null;

        if ($holds) {
            $out['error'] = 'choices_held';
            $out['choices'][] = array('key' => $key, 'label' => $label, 'rows' => (int) ($held[$key] ?? 0), 'bin' => (int) ($bin[$key] ?? 0));
        }
    }

    return $out;
}

/**
 * Is this change of a column one of a status column's choices? Pure.
 *
 * @param array $from
 * @param array $to
 * @return bool
 */
function ws_wtable_choice_change($from, $to)
{
    return ((string) ($from['type'] ?? '') === 'status') && ((string) ($to['type'] ?? '') === 'status');
}

/**
 * A condition on the column once choices are taken away. "Is" and "is not"
 * a choice whose rows were left empty ask for the empty cell. Pure.
 *
 * @param array  $moves ws_wtable_choice_moves()
 * @param string $op
 * @param string $value
 * @return array op, value, left (it names a choice that goes and nothing takes its place)
 */
function ws_wtable_choice_condition($moves, $op, $value)
{
    if (!ws_wtable_where_takes_value($op) || !array_key_exists($value, $moves)) {
        return array('op' => $op, 'value' => $value, 'left' => false);
    }

    if ($moves[$value] === null) {
        return array('op' => $op, 'value' => $value, 'left' => true);
    }

    return ($moves[$value] === '')
        ? array('op' => ($op === 'neq') ? 'not_empty' : 'empty', 'value' => '', 'left' => false)
        : array('op' => $op, 'value' => $moves[$value], 'left' => false);
}

/**
 * A value typed for a column as a list of what names it shows it: a status
 * choice by its label, anything else as typed. Pure.
 *
 * @param array $column
 * @param mixed $value
 * @return mixed
 */
function ws_wtable_choice_said($column, $value)
{
    foreach (((string) ($column['type'] ?? '') === 'status') ? (array) ($column['options']['choices'] ?? array()) : array() as $choice) {
        if (is_scalar($value) && ((string) $choice['key'] === (string) $value)) {
            return (string) $choice['label'];
        }
    }

    return $value;
}

/**
 * How many rows hold a choice, in words. Pure but for lang().
 *
 * @param array $choice rows, bin
 * @return string
 */
function ws_wtable_choice_rows_text($choice)
{
    $all = (int) $choice['rows'] + (int) ($choice['bin'] ?? 0);

    return empty($choice['bin']) ? lang(array('string' => '{var:1} row(s)', 'vars' => $all))
        : lang(array('string' => '{var:1} row(s), {var:2} of them deleted', 'vars' => array($all, (int) $choice['bin'])));
}

/**
 * The choices rows hold in one line, by label or, for an API caller, by
 * key: "Finished (12 row(s)), Waiting (3 row(s))". Pure but for lang().
 *
 * @param array[] $choices ws_wtable_choice_moves()
 * @param string  $by      label | key
 * @return string
 */
function ws_wtable_choices_text($choices, $by = 'label')
{
    return implode(', ', array_map(function ($choice) use ($by) {
        return (string) $choice[$by] . ' (' . ws_wtable_choice_rows_text($choice) . ')';
    }, (array) $choices));
}

/**
 * The targets the question was answered with, for the store: a choice left
 * at "Choose…" is not sent on, so it is asked again. Pure.
 *
 * @param mixed $post key => key, "(empty)" for an empty cell, '' for none chosen
 * @return array
 */
function ws_wtable_choice_targets_input($post)
{
    $targets = array();

    foreach ((is_array($post) ? $post : array()) as $key => $target) {
        if (is_string($target) && ($target !== '')) {
            $targets[(string) $key] = ($target === '(empty)') ? '' : $target;
        }
    }

    return $targets;
}

/**
 * The question of a save that takes away choices rows hold: for each, how
 * many rows and which choice they take; then the flows and pages that name
 * one, and the button that saves the column with the answers. The other
 * fields of the refused save go along as they were typed.
 *
 * @param array  $state    ws_wtable_retype_flows_state()
 * @param string $self_url
 * @return string HTML, '' without a question
 */
function ws_wtable_choice_question_html($state, $self_url)
{
    if (empty($state['choices']) || empty($state['post'])) {
        return '';
    }

    $options = '<option value="">' . h(lang('Choose…')) . '</option>';

    foreach ((array) $state['kept'] as $choice) {
        $options .= '<option value="' . h((string) $choice['key']) . '">' . h((string) $choice['label']) . '</option>';
    }

    $options .= '<option value="(empty)">' . h(lang('Leave empty')) . '</option>';
    $fields = '';

    foreach ($state['choices'] as $place => $choice) {
        $id = 'ws_wt_choice_' . (int) $place;
        $fields .= '<div class="mb-4"><label class="pg-field-label text-break" for="' . $id . '">' . h((string) $choice['label']) . ' <span class="fw-normal fg-secondary">· ' . h(ws_wtable_choice_rows_text($choice)) . '</span></label>'
            . '<select class="pg-input pg-input-sm" name="choice_targets[' . h((string) $choice['key']) . ']" id="' . $id . '" required>' . $options . '</select></div>';
    }

    $hidden = '';

    foreach ($state['post'] as $name => $value) {
        $hidden .= '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '">';
    }

    return '
    <dialog class="dialog pg-dialog-centered" id="ws_wt_choices" aria-labelledby="ws_wt_choices_title" data-pg-question data-ws-wt-ask="1">
        <form method="post" action="' . h($self_url) . '" class="d-contents disable_shortcut">
            ' . get_token_field() . $hidden . '
            <input type="hidden" name="flows_seen" value="1">
            <div class="dialog-header">
                <h5 class="dialog-title" id="ws_wt_choices_title">' . h(lang('Which choice do the rows take?')) . '</h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="dialog-body">
                <p class="small fg-secondary">' . h(lang('Rows still hold what you take away. Nothing is changed until you save here.')) . '</p>
                ' . $fields . '<div class="small">' . ws_wtable_retype_named_html($state, true) . '</div>
            </div>
            <div class="dialog-footer">
                <button type="button" class="pg-button pg-button-ghost pg-button-sm" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
                <button type="submit" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Save the column')) . '</button>
            </div>
        </form>
    </dialog>';
}
