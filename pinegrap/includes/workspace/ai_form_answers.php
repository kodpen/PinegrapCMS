<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a propose_change call on a form record that names the form's
 * own fields ("body") where the record takes one field, answers, a JSON
 * object of field name => answer. The call is turned into that shape before
 * the first check reads it, so each of them answers it as if it had been
 * written so. Only the shape changes: what may not be written in answers is
 * refused where it always was, and a record the conversation does not know
 * or whose form the person may not edit is not looked at.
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
 * A call as it came in, with the answers of a form record under answers.
 *
 * @param array  $row   the request: requested_by, assist_job_id
 * @param array  $state seen, proposals, new_last
 * @param string $name  the tool
 * @param mixed  $args  the call's arguments
 * @return array args, and error: what is wrong with the call's shape, or ''
 */
function ws_ai_form_answers_call($row, $state, $name, $args)
{
    $as_is = array('args' => $args, 'error' => '');

    if (($name !== 'propose_change') || !is_array($args)) {
        return $as_is;
    }

    if (empty($args['chain'])) {
        $form_id = ws_ai_form_answers_form($row, $state, $args, array());

        $given = ($form_id > 0) ? ws_ai_form_answers_given($row, $args) : null;

        return ($form_id > 0) ? ws_ai_form_answers_put($args, ws_ai_form_answers_own($args), $given ?? ws_ai_form_answers_names($form_id), ws_ai_form_answers_before($state, $args), false, $given !== null) : $as_is;
    }

    $steps = is_string($args['chain']) ? json_decode($args['chain'], true) : $args['chain'];
    $steps = is_array($steps) ? array_values($steps) : array();
    $errors = array();
    $turned = false;

    foreach ($steps as $index => $step) {
        $form_id = is_array($step) ? ws_ai_form_answers_form($row, $state, $step, $steps) : 0;

        if ($form_id <= 0) {
            continue;
        }

        $given = ws_ai_form_answers_given($row, $step);
        $put = ws_ai_form_answers_put($step, ws_ai_form_answers_own($step), $given ?? ws_ai_form_answers_names($form_id), array(), true, $given !== null);

        if ($put['error'] !== '') {
            $errors[] = 'chain[' . $index . ']: ' . $put['error'];
        }

        $turned = $turned || ($put['args'] !== $step);
        $steps[$index] = $put['args'];
    }

    if ($errors) {
        return array('args' => $args, 'error' => implode(' ', $errors));
    }

    $text = ($turned && is_string($args['chain'])) ? ws_ai_form_answers_json($steps) : '';

    return $turned ? array('args' => array('chain' => ($text !== '') ? $text : $steps) + $args, 'error' => '') : $as_is;
}

/**
 * The form whose fields a change may name: the record's own, or the one a
 * new record is made in. 0 for any other change, for a record the
 * conversation does not know and for a form the person may not edit.
 *
 * @param array $row
 * @param array $state
 * @param array $change type, action, id, fields, field, value, new
 * @param array $steps  the steps of its chain
 * @return int
 */
function ws_ai_form_answers_form($row, $state, $change, $steps)
{
    $type = ws_ai_form_answers_word($change, 'type');
    $action = ws_ai_form_answers_word($change, 'action', 'update');
    $job = (int) ($row['assist_job_id'] ?? 0) > 0;

    if (!in_array($action, array('update', 'create'), true) || (($type !== 'form') && ($job || ($type !== 'record_new')))) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');
    $id = is_scalar($change['id'] ?? null) ? (string) $change['id'] : '';
    $made = ($action === 'update') ? ws_change_chain_ref($id) : 0;

    if ($made > 0) {
        $step = $steps[$made - 1] ?? null;
        $form_id = (is_array($step) && (ws_ai_form_answers_word($step, 'type') === 'form') && (ws_ai_form_answers_word($step, 'action', 'update') === 'create')) ? ws_ai_form_answers_said($step) : 0;
    } elseif (($action === 'update') && ((int) $id > 0)) {
        $form_id = in_array('form:' . (int) $id, (array) ($state['seen'] ?? array()), true) ? (int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $id . "'") : 0;
    } else {
        $form_id = ws_ai_form_answers_said($change) ?: ws_ai_form_answers_said(ws_ai_form_answers_new($state, $change));
    }

    if ($form_id <= 0) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
    // Who ws_changes_input() asks for.
    $viewer = ws_change_viewer_for_id((int) ($row['requested_by'] ?? 0));

    return (ws_change_allowed($viewer, 'form') && ws_answer_form_open($viewer, $form_id)) ? $form_id : 0;
}

/**
 * A word of a change as the tool reads it. Pure.
 *
 * @param array  $change
 * @param string $name
 * @param string $else
 * @return string
 */
function ws_ai_form_answers_word($change, $name, $else = '')
{
    $word = is_scalar($change[$name] ?? null) ? strtolower(trim((string) $change[$name])) : '';

    return ($word !== '') ? $word : $else;
}

/**
 * The form a new record's change names, 0 where it names none. Pure.
 *
 * @param array $change
 * @return int
 */
function ws_ai_form_answers_said($change)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');
    $sent = (array) ws_ai_fields_sent($change);
    $form_id = $sent['form_id'] ?? ((ws_ai_form_answers_word($change, 'type') === 'record_new') ? ($sent['form'] ?? 0) : 0);

    return is_scalar($form_id) ? (int) $form_id : 0;
}

/**
 * What the answer proposes already for the new record a call is about: the
 * one it names, else the one the call before was about. Pure.
 *
 * @param array $state
 * @param array $args
 * @return array a change, or an empty one
 */
function ws_ai_form_answers_new($state, $args)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_new_records.php');
    $new = ws_ai_new_asked($args) ?: (string) ($state['new_last']['form'] ?? '');

    return (array) ($state['proposals']['changes']['form:create:' . $new] ?? array());
}

/**
 * The answers proposed by an earlier call for the same record, which a field
 * by its own name adds to. Pure.
 *
 * @param array $state
 * @param array $args
 * @return array field name => answer
 */
function ws_ai_form_answers_before($state, $args)
{
    $id = (int) (is_scalar($args['id'] ?? null) ? $args['id'] : 0);
    $change = ($id > 0) ? ($state['proposals']['changes']['form:update:' . $id] ?? array()) : ws_ai_form_answers_new($state, $args);
    $answers = $change['fields']['answers'] ?? array();

    return is_array($answers) ? $answers : array();
}

/**
 * The fields the record itself takes, which keep their meaning also where
 * the form has one of the same name. Pure but for the catalogue.
 *
 * @param array $change type, action
 * @return string[]
 */
function ws_ai_form_answers_own($change)
{
    $own = array_keys(ws_change_fields_for(ws_change_types()['form'], ws_ai_form_answers_word($change, 'action', 'update')));
    // A new record named by an id is a change of what the answer proposes.
    $own = ((int) (is_scalar($change['id'] ?? null) ? $change['id'] : 0) > 0) ? $own : array_merge($own, array('form_id', 'contact_id'));

    return array_merge($own, (ws_ai_form_answers_word($change, 'type') === 'record_new') ? array('form') : array());
}

/**
 * The names of a form's fields that hold an answer.
 *
 * @param int $form_id
 * @return string[]
 */
function ws_ai_form_answers_names($form_id)
{
    return array_values(array_unique(array_filter(array_map('strval', (array) db_values(
        "SELECT name FROM form_fields WHERE page_id = '" . (int) $form_id . "' AND name != '' AND type != 'information' ORDER BY sort_order")), 'strlen')));
}

/**
 * The fields of a record the Site keeper's run may answer, which a written
 * name is laid against there: every other name goes on as it was written, to
 * be refused by one answer (ws_keeper_field_refused()). Null for any other
 * run and for a new record.
 *
 * @param array $row
 * @param array $change
 * @return string[]|null
 */
function ws_ai_form_answers_given($row, $change)
{
    if (((int) ($row['assist_job_id'] ?? 0) <= 0) || (ws_ai_form_answers_word($change, 'action', 'update') !== 'update')) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    $job = ws_assist_job((int) $row['assist_job_id']);

    if (!$job || !ws_keeper_job_is($job)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_shown.php');

    return ws_keeper_settable((int) (is_scalar($change['id'] ?? null) ? $change['id'] : 0), 'answers', (string) ($job['node_id'] ?? ''));
}

/**
 * The fields of the form a written name fits: by its whole name, else in
 * another letter case, else by what stands after its last dot. Pure.
 *
 * @param string   $name
 * @param string[] $names
 * @return string[] one where it is clear, several where it is not
 */
function ws_ai_form_answers_named($name, $names)
{
    $name = trim((string) $name);
    $dot = strrpos($name, '.');

    foreach (array_unique(array($name, ($dot === false) ? $name : trim(substr($name, $dot + 1)))) as $word) {
        if (in_array($word, $names, true)) {
            return array($word);
        }

        $fit = array_values(array_filter($names, function ($one) use ($word) {
            return ($word !== '') && (mb_strtolower(trim($one)) === mb_strtolower($word));
        }));

        if ($fit) {
            return $fit;
        }
    }

    return array();
}

/**
 * JSON as a writer sends it, '' where it cannot be written. Pure.
 *
 * @param array $value
 * @return string
 */
function ws_ai_form_answers_json($value)
{
    return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
}

/**
 * The object a value is or holds as JSON, null where it is none. Pure.
 *
 * @param mixed $value
 * @return array|null
 */
function ws_ai_form_answers_object($value)
{
    $value = (is_string($value) && (substr(ltrim($value), 0, 1) === '{')) ? json_decode($value, true) : $value;

    return (is_array($value) && !isset($value[0])) ? $value : null;
}

/**
 * One change with the form's fields under answers. What needs no turning
 * comes back as it was, and so does what another check refuses. Pure.
 *
 * @param array    $args   field, value, fields
 * @param string[] $own    ws_ai_form_answers_own()
 * @param string[] $names  ws_ai_form_answers_names()
 * @param array    $before answers proposed earlier, added where answers is not sent
 * @param bool     $step   a step of a chain, which is read by fields alone
 * @param bool     $later  a name that fits no field is refused by a later check
 * @return array args, error
 */
function ws_ai_form_answers_put($args, $own, $names, $before = array(), $step = false, $later = false)
{
    $as_is = array('args' => $args, 'error' => '');
    $blank = array(null, '', '{}', '[]', 'null', array());
    $fields = is_string($args['fields'] ?? null) ? trim($args['fields']) : ($args['fields'] ?? null);
    $several = !in_array($fields, $blank, true);
    $sent = $several ? ws_ai_form_answers_object($fields) : array();

    if ($sent === null) {
        return $as_is;
    }

    $list = array();

    foreach ($sent as $name => $value) {
        $list[] = array((string) $name, $value, true);
    }

    $field = is_scalar($args['field'] ?? null) ? trim((string) $args['field']) : '';

    if ($field !== '') {
        $list[] = array($field, $args['value'] ?? '', isset($args['value']));
    } else {
        foreach ((array) ws_ai_form_answers_object($args['value'] ?? null) as $name => $value) {
            $list[] = array((string) $name, $value, true);
        }
    }

    $rest = array();
    $given = array();
    $named = array();
    $wrong = array();

    foreach ($list as $one) {
        list($name, $value, $came) = $one;
        $word = strtolower(trim($name));
        $word = (strpos($word, '.') !== false) ? substr($word, strrpos($word, '.') + 1) : $word;

        if ($word === 'answers') {
            $given[] = $value;
        } elseif (($word === '') || in_array($word, $own, true)) {
            // A step's one field without a value sets nothing, as ever.
            $rest += ($came || !$step) ? array($name => $value) : array();
        } else {
            $fit = ws_ai_form_answers_named($name, $names) ?: ($later ? array(trim($name)) : array());
            $told = '"' . mb_substr(trim($name), 0, 100) . '"';

            if (count($fit) !== 1) {
                $wrong[] = $told . ($fit ? ' fits more than one field of this form: write it letter for letter.' : ' is no field of this form, nor one of the record.');
            } elseif (!$came) {
                $wrong[] = 'No value came for ' . $told . '.';
            } else {
                $named[] = array($fit[0], $value);
            }
        }
    }

    // A step says its one field in fields; a call's value may be an object.
    $moved = ($field === '') ? (count($list) > count($sent)) : ($step && isset($args['value']));

    if (!$wrong && !$named && (count($given) < 2) && !$moved) {
        return $as_is;
    }

    $answers = array();
    $put = function ($name, $value) use (&$answers, &$wrong) {
        $same = function ($value) {
            return (is_scalar($value) && !is_bool($value)) ? (string) $value : $value;
        };

        if (array_key_exists($name, $answers) && ($same($answers[$name]) !== $same($value))) {
            $wrong[$name] = '"' . mb_substr((string) $name, 0, 100) . '" is given twice with two values: give it once.';
        }

        $answers += array($name => $value);
    };

    foreach ($given as $value) {
        $object = in_array(is_string($value) ? trim($value) : $value, $blank, true) ? array() : ws_ai_form_answers_object($value);

        // Alone it is refused where its value is read.
        if (($object === null) && (count($given) === 1) && !$named && !$wrong) {
            $answers = $value;
            break;
        }

        if ($object === null) {
            $wrong['answers'] = 'answers is no JSON object.';
        }

        foreach ((array) $object as $name => $answer) {
            $put($name, $answer);
        }
    }

    foreach ($named as $one) {
        $put($one[0], $one[1]);
    }

    if ($wrong) {
        return array('args' => $args, 'error' => implode(' ', $wrong)
            . ' A form\'s answers go together in field answers, with value a JSON object of field name => answer, {"name": "answer"}, by the names read_record gives and not by their labels.');
    }

    $answers = ($named && !$given) ? $answers + $before : $answers;
    $out = array_diff_key($args, array('field' => 1, 'value' => 1, 'fields' => 1));

    if (!$rest && !$several && !$step) {
        $text = is_array($answers) ? ws_ai_form_answers_json($answers) : $answers;

        return array('args' => $out + array('field' => 'answers', 'value' => ($text === '') ? $answers : $text), 'error' => '');
    }

    $fields = $rest + (($given || $named) ? array('answers' => $answers) : array());
    $text = (is_string($args['fields'] ?? null) || (!$several && !$step)) ? ws_ai_form_answers_json($fields) : '';

    return array('args' => $out + array('fields' => ($text === '') ? $fields : $text), 'error' => '');
}
