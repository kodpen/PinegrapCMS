<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Pinegrap AI: the new records of one answer, and the words of
 * an answer against the proposals that are kept under it.
 *
 * A new record may be put together in several calls, so a call has to say which
 * one it goes on: `new`, a name the model gives it (change_new.php) or the number
 * the tool answered. propose_task proposes a whole task, under a name of the
 * same list. Before an answer is written every proposal is checked on its own
 * (ws_ai_new_settle()): one that cannot be kept is left out and never takes
 * the others with it, and the same new record proposed twice is one card. The
 * model is told once what is not kept; what its words still leave open the
 * server says under them (ws_ai_new_line()). No part of it reads the answer's
 * words: they come in the language of the request.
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
 * The parameters propose_change and propose_task share about a new record.
 *
 * @param bool $talk asked in the person's own talk, whose cards have handles
 * @return array name => JSON schema
 */
function ws_ai_new_params($talk)
{
    $out = array(
        'new'   => array('type' => 'string', 'description' => 'For a new record: a short name you give it in this answer, such as a, b or c. Every call for the same new record carries the same name, and each new record its own. A later change names it as new:a in a field that takes record ids (a note on a new task: task_id new:a).'),
        'again' => array('type' => 'boolean', 'description' => 'True only when the request itself asks for one more new record equal to another one you propose; without it two equal ones are one card.'),
    );

    if ($talk) {
        $out['replaces'] = array('type' => 'string', 'description' => 'Only when this corrects a card of an earlier answer that still waits: its handle, such as c12 or t5. That card is set aside, and so is what named it: propose that again too.');
    }

    return $out;
}

/**
 * The new record a call names: `new`, or an id written as "new:a". Pure.
 *
 * @param array $args the call's arguments
 * @return string
 */
function ws_ai_new_asked($args)
{
    $name = ws_change_new_name($args['new'] ?? '');

    return ($name !== '') ? $name : ws_change_new_ref($args['id'] ?? '');
}

/**
 * The new records an answer proposes so far, in the order they are stored:
 * the proposed tasks, then the changes. Pure.
 *
 * @param array       $proposals tasks, changes
 * @param string|null $before    a change's key: only what stands before it
 * @return array name => kind
 */
function ws_ai_new_names($proposals, $before = null)
{
    $out = array();

    foreach ((array) ($proposals['tasks'] ?? array()) as $task) {
        if (is_array($task) && (string) ($task['new'] ?? '') !== '') {
            $out[(string) $task['new']] = 'task';
        }
    }

    foreach ((array) ($proposals['changes'] ?? array()) as $key => $change) {
        if (($before !== null) && ((string) $key === (string) $before)) {
            break;
        }

        if ((string) ($change['new'] ?? '') !== '') {
            $out[(string) $change['new']] = (string) $change['type'];
        }
    }

    return $out;
}

/**
 * Whether the proposed changes hold one of a kind, alone or as a step of a
 * chain. Pure.
 *
 * @param array  $changes the answer's changes
 * @param string $type    a key of ws_change_types()
 * @return bool
 */
function ws_ai_changes_have($changes, $type)
{
    foreach ((array) $changes as $change) {
        if (in_array((string) $type, array_column((array) ($change['chain'] ?? array($change)), 'type'), true)) {
            return true;
        }
    }

    return false;
}

/**
 * A number no new record of the answer has as its name. Pure.
 *
 * @param array $names ws_ai_new_names()
 * @return string
 */
function ws_ai_new_free($names)
{
    $number = 1;

    while (isset($names[(string) $number])) {
        $number++;
    }

    return (string) $number;
}

/**
 * Which new record a call goes on, by the field that leads it. The name decides; a
 * call without one goes on the only record it can mean, begins another one
 * when it gives a record's own name (its title) anew, and is sent back when
 * two records could be meant: a guess would write one record's value into
 * another. Pure.
 *
 * @param array    $proposals tasks, changes
 * @param string   $type
 * @param string   $field
 * @param mixed    $value
 * @param string   $name     ws_ai_new_asked()
 * @param string[] $required the kind's required fields
 * @param string   $last     the new record of the kind the last call went on
 * @return array name, error
 */
function ws_ai_new_pick($proposals, $type, $field, $value, $name, $required, $last = '')
{
    $names = ws_ai_new_names($proposals);
    $said = function ($name, $error = '') {
        return array('name' => (string) $name, 'error' => $error);
    };
    $own = array();
    $drafted = array();

    foreach ((array) ($proposals['tasks'] ?? array()) as $task) {
        $drafted[(string) ($task['new'] ?? '')] = true;
    }

    foreach ((array) ($proposals['changes'] ?? array()) as $change) {
        if (($change['action'] === 'create') && ($change['type'] === $type) && ((string) ($change['new'] ?? '') !== '')) {
            $own[(string) $change['new']] = (array) $change['fields'];
        }
    }

    if ($name !== '') {
        if (isset($drafted[$name])) {
            return $said('', 'new:' . $name . ' is a task proposed with propose_task: call propose_task with new ' . $name . ' again, with the whole task, to change it.');
        }

        return (isset($names[$name]) && !isset($own[$name]))
            ? $said('', 'new:' . $name . ' is the name of a new ' . $names[$name] . ' of this answer: give this new ' . $type . ' another name.')
            : $said($name);
    }

    if (empty($own)) {
        return $said(ws_ai_new_free($names));
    }

    $open = array();
    $same = array();

    foreach ($own as $key => $fields) {
        if (!array_key_exists($field, $fields)) {
            $open[] = (string) $key;
        } elseif ($fields[$field] === $value) {
            $same[] = (string) $key;
        }
    }

    // The same call made again, or the one record that still lacks the field.
    if (in_array((string) $last, $same, true)) {
        return $said($last);
    }

    if ($open === array((string) $last) || ((count($own) === 1) && $open)) {
        return $said($open[0]);
    }

    if (!$open && (count($same) === 1)) {
        return $said($same[0]);
    }

    if (!$open && !$same && (in_array($field, (array) $required, true) || empty($required))) {
        return $said(ws_ai_new_free($names));
    }

    return $said('', 'This answer has more than one new ' . $type . ' this could go on: say which one in new ('
        . implode(', ', array_map('strval', array_keys($own))) . '), or give new another name for one more new ' . $type . '.');
}

/**
 * The person a proposed task names: an id as it stands, or the tag of one a
 * model copied from the conversation (<@user:5>). "5-x" names nobody; taking
 * its digits read it as person 5. Pure.
 *
 * @param mixed $value
 * @return int 0 when it names nobody
 */
function ws_ai_person_id($value)
{
    if (is_string($value) && preg_match('/^\s*<@user:([0-9]{1,10})>\s*$/D', $value, $match)) {
        $value = $match[1];
    }

    return (pg_is_whole_number($value) && ((int) $value > 0)) ? (int) $value : 0;
}

/**
 * The people of a proposed task: the members of the team among those named,
 * and what is no person's id at all, for the refusal. Pure.
 *
 * @param mixed $assignees
 * @param int[] $team
 * @return array people (int[]), unread (string[])
 */
function ws_ai_assignees_read($assignees, $team)
{
    $out = array('people' => array(), 'unread' => array());

    foreach ((array) $assignees as $person) {
        if (($person === null) || ($person === '')) {
            continue;
        }

        $id = ws_ai_person_id($person);

        if ($id === 0) {
            $out['unread'][] = mb_substr((string) json_encode($person, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 40);
        } elseif (in_array($id, $team, true) && !in_array($id, $out['people'], true)) {
            $out['people'][] = $id;
        }
    }

    return $out;
}

/**
 * A proposed task as it is compared with another: what the card holds, read
 * the way a person reads it. Pure.
 *
 * @param array $task propose_task's arguments
 * @return string
 */
function ws_ai_new_task_mark($task)
{
    $people = array_unique(array_map('ws_ai_person_id', array_filter((array) ($task['assignees'] ?? array()), 'is_scalar')));
    sort($people);
    $text = function ($name) use ($task) {
        return is_scalar($task[$name] ?? '') ? trim(preg_replace('/\s+/u', ' ', (string) ($task[$name] ?? ''))) : '';
    };

    return (string) json_encode(array($text('title'), $text('description'), $people, $text('due_date'), ($text('priority') !== '') ? $text('priority') : 'normal'));
}

/**
 * Where a proposed task goes among the ones of the answer: in the place of
 * the one with its name, with no name in the place of the very same one (a
 * model that repeats itself), else as one more, ten at most. Pure.
 *
 * @param array $proposals tasks, changes
 * @param array $args      propose_task's arguments
 * @return array at (int|null), name, error, over (refused for the limit)
 */
function ws_ai_new_task_place($proposals, $args)
{
    $tasks = (array) ($proposals['tasks'] ?? array());
    $names = ws_ai_new_names($proposals);
    $name = ws_ai_new_asked($args);
    $out = array('at' => null, 'name' => $name, 'error' => '', 'over' => false);

    foreach ($tasks as $index => $task) {
        if (($name !== '') ? ((string) ($task['new'] ?? '') === $name)
            : (empty($args['again']) && (ws_ai_new_task_mark($task) === ws_ai_new_task_mark($args)))) {
            return array('at' => $index, 'name' => (string) ($task['new'] ?? '')) + $out;
        }
    }

    if (($name !== '') && isset($names[$name])) {
        return array('error' => 'new:' . $name . ' is the name of a new ' . $names[$name] . ' of this answer already: give this task another name.') + $out;
    }

    if (count($tasks) >= 10) {
        return array('error' => 'An answer takes at most 10 tasks.', 'over' => true) + $out;
    }

    return array('name' => ($name !== '') ? $name : ws_ai_new_free($names)) + $out;
}

/**
 * Takes a new record out of the answer being put together: the model proposed
 * one it gives up. Changes that name it are left out with it when the answer
 * is written.
 *
 * @param array  $state by reference
 * @param string $name
 * @return array what the model is told
 */
function ws_ai_new_take_out(&$state, $name)
{
    foreach (array('tasks', 'changes') as $list) {
        foreach ((array) ($state['proposals'][$list] ?? array()) as $key => $one) {
            if ((string) ($one['new'] ?? '') === (string) $name) {
                unset($state['proposals'][$list][$key]);
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');

                return array('ok' => true, 'note' => 'new:' . $name . ' is taken out of the answer: no card is drawn for it.'
                    . ws_change_twins_left_told($state, ($list === 'tasks') ? 'draft:' . $name : $key));
            }
        }
    }

    return array('error' => 'No new record of this answer is named new:' . $name . '.');
}

/**
 * What the model is told of a new record a call went on. Pure.
 *
 * @param string $name
 * @return string
 */
function ws_ai_new_told_name($name)
{
    return ' Its name in this answer is new:' . $name . ': give new ' . $name . ' on every further call for it, and another name for each other new record.';
}

/**
 * The names of a change's fields replaced: a reference to a record that is
 * one card with another becomes a reference to that one. Pure.
 *
 * @param array $change
 * @param array $alias name => the name it stands as
 * @return array
 */
function ws_ai_new_aliased($change, $alias)
{
    $swap = function ($value) use ($alias) {
        $name = ws_change_new_ref($value);

        return (($name !== '') && isset($alias[$name])) ? 'new:' . $alias[$name] : $value;
    };

    foreach (array('fields', 'product_ids') as $list) {
        foreach ((array) ($change[$list] ?? array()) as $key => $value) {
            if (is_string($value) && (strpos($value, ',') !== false) && (stripos($value, 'new:') !== false)) {
                $value = preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
            }

            $change[$list][$key] = is_array($value) ? array_map($swap, $value) : $swap($value);
        }
    }

    return $change;
}

/**
 * Each new record once: one proposed twice is one, unless the request asked
 * for two equal ones (again). A task proposed both with propose_task and as a
 * new record of propose_change is the latter, which holds more of it. Pure.
 *
 * @param array $proposals tasks, changes
 * @return array proposals, twins (int, how many were left out)
 */
function ws_ai_new_once($proposals)
{
    $fold = function ($text) {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $text)));
    };
    $people = function ($value) {
        $value = is_array($value) ? $value : preg_split('/[^0-9]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY);
        $value = array_values(array_unique(array_map('intval', $value)));
        sort($value);

        return $value;
    };
    $alias = array();
    $twins = 0;
    $tasks = array();
    $changes = array();
    $kept = array();
    $front = array();

    foreach ((array) ($proposals['tasks'] ?? array()) as $task) {
        $made = 'proposed ' . ws_ai_new_task_mark((array) $task);
        $as = null;

        if (empty($task['again'])) {
            $as = $kept[$made] ?? null;

            foreach (($as === null) ? (array) ($proposals['changes'] ?? array()) : array() as $change) {
                $to = $people($change['fields']['assignees'] ?? array());
                $of = $people($task['assignees'] ?? array());

                if (($change['type'] === 'task') && ($change['action'] === 'create') && empty($change['again']) && ((string) ($change['new'] ?? '') !== '')
                    && ($fold($change['fields']['title'] ?? '') === $fold($task['title'] ?? '')) && (!$to || !$of || ($to === $of))) {
                    $as = (string) $change['new'];
                    // It stands where the task stood: before what names it.
                    $front[$as] = true;
                    break;
                }
            }
        }

        if ($as !== null) {
            $alias[(string) ($task['new'] ?? '')] = $as;
            $twins++;
            continue;
        }

        $kept[$made] = (string) ($task['new'] ?? '');
        $tasks[] = $task;
    }

    foreach ((array) ($proposals['changes'] ?? array()) as $key => $change) {
        $change = ws_ai_new_aliased($change, $alias);

        if (($change['action'] === 'create') && ((string) ($change['new'] ?? '') !== '')) {
            $fields = (array) $change['fields'];
            ksort($fields);
            $made = $change['type'] . ' ' . json_encode($fields);

            if (isset($kept[$made]) && empty($change['again'])) {
                $alias[(string) $change['new']] = $kept[$made];
                $twins++;
                continue;
            }

            $kept[$made] = (string) $change['new'];
        }

        $changes[$key] = $change;
    }

    foreach (array_reverse($changes, true) as $key => $change) {
        if (isset($front[(string) ($change['new'] ?? '')])) {
            $changes = array($key => $change) + $changes;
        }
    }

    $proposals['tasks'] = $tasks;
    $proposals['changes'] = $changes;

    return array('proposals' => $proposals, 'twins' => $twins);
}

/**
 * Whether an answer's proposals are settled here: not a flow's job, which
 * keeps its own limits and card, nor a request that proposes nothing here (the
 * daily digest, an MCP server's alias), nor a test's, whose records are made up.
 *
 * @param array $row the request
 * @return bool
 */
function ws_ai_new_settles($row)
{
    return ((int) ($row['assist_job_id'] ?? 0) === 0) && ((int) ($row['mcp_server_id'] ?? 0) === 0)
        && !ws_digest_ai_is_request($row) && !ws_ai_test_site($row);
}

/**
 * The proposals of an answer as they will be stored: each new record once,
 * and each proposal checked on its own the way the answer checks it, so one
 * that cannot be kept (a plan item without its end, a note on a record that
 * was left out) does not refuse the others.
 *
 * @param array $row   the request
 * @param array $state
 * @return array proposals, left (key in changes, name, why, said: why as the person reads
 *               it, stays: the waiting cards it leaves as they are), gone (the chains
 *               another one took the place of, ws_ai_chain_undone()), twins, cards (how many proposals stand under the answer)
 */
function ws_ai_new_settle($row, $state)
{
    $proposals = (array) ($state['proposals'] ?? array());
    $left = array();
    $gone = array();
    $twins = 0;

    if (ws_ai_new_settles($row)) {
        $once = ws_ai_new_once($proposals);
        $proposals = $once['proposals'];
        $twins = $once['twins'];
        $names = array();
        $kept = array();
        $rows = array();
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');

        foreach (ws_ai_drafts_input($proposals['tasks'])['rows'] as $at => $task) {
            $rows['task ' . $at] = array('requested_by' => (int) $row['requested_by'], 'again' => !empty($task['again'])) + ws_change_twin_draft(array('task_id' => 0) + $task);
        }

        foreach ($proposals['tasks'] as $task) {
            if ((string) ($task['new'] ?? '') !== '') {
                $names[(string) $task['new']] = 'task';
            }
        }

        foreach ($proposals['changes'] as $key => $change) {
            $checked = ws_changes_input(array(ws_ai_change_out($change)), (int) $row['requested_by'], ((int) ($row['task_id'] ?? 0) > 0) ? 0 : (int) $row['channel_id'], (int) ($row['task_id'] ?? 0), false, false, $names);

            if (!$checked['ok']) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
                $why = ws_contact_values_refusal($row, preg_replace('/^changes\[0\]: /', '', (string) $checked['error']), $change);
                $left[$key] = array('key' => $key, 'name' => ws_ai_new_called($change), 'why' => $why, 'said' => ws_ai_new_labelled($why, ws_change_types()[(string) $change['type']] ?? array(), (string) $change['type']));
                continue;
            }

            $kept[$key] = $change;
            $rows[$key] = ws_change_twin_row($checked['rows'][0], $row);

            if ((string) ($change['new'] ?? '') !== '') {
                $names[(string) $change['new']] = (string) $change['type'];
            }
        }

        // A bulk change whose every row stands on a card of its own.
        foreach (ws_change_twins_whole($rows) as $key) {
            unset($kept[$key]);
            $twins++;
        }

        $proposals['changes'] = $kept;

        // What it would have taken the place of stays (change_twins.php).
        foreach ($left as $key => $one) {
            $left[$key]['stays'] = ws_change_twins_left_told(array('proposals' => $proposals) + $state, $key);
        }

        if (!empty($state['chain_gone'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');
            $gone = ws_ai_chain_undone($state, $proposals);
        }
    }

    return array('proposals' => $proposals, 'left' => array_values($left), 'gone' => $gone, 'twins' => $twins, 'cards' => ws_ai_new_cards($proposals));
}

/**
 * How many proposals stand under an answer. Pure.
 *
 * @param array $proposals
 * @return int
 */
function ws_ai_new_cards($proposals)
{
    $count = 0;

    foreach (array('tasks', 'changes', 'pages', 'scheduled', 'flows', 'mcp_calls') as $list) {
        $count += count((array) ($proposals[$list] ?? array()));
    }

    return $count;
}

/**
 * What a proposal is called to the person: its kind and the name it gives the
 * record.
 *
 * @param array $change
 * @return string
 */
function ws_ai_new_called($change)
{
    if (isset($change['chain'])) {
        return lang(array('string' => '{var:1} steps applied in order', 'vars' => count((array) $change['chain'])));
    }

    $kind = ws_change_types()[(string) $change['type']] ?? array();
    $names = array();

    foreach ((array) ($change['fields'] ?? array()) as $name => $value) {
        $field = $kind ? ws_change_field($kind, (string) $name) : null;

        if ($field && is_scalar($value) && in_array($field[3], $kind['names'] ?? array(), true)) {
            $names[$field[3]] = $value;
        }
    }

    $label = (string) ($kind['label'] ?? $change['type']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
    $name = ws_change_card_name((string) $change['type'], ws_change_is_submission($change['type']) ? $names + (array) ($change['fields'] ?? array()) : $names);

    return ($name !== '') ? $label . ' “' . mb_substr($name, 0, 80) . '”' : $label;
}

/**
 * A refusal with the fields it names by the words of their screen: the model
 * needs a field's key ("start_date is required"), the person its label. Pure.
 *
 * @param string $why
 * @param array  $kind a kind of ws_change_types()
 * @param string $type its name
 * @return string
 */
function ws_ai_new_labelled($why, $kind, $type = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');

    // A field an assistant knows by another name, first.
    foreach (ws_change_fields_renamed()[$type] ?? array() as $key => $name) {
        $why = preg_replace('/(?<![\w.])' . preg_quote($name, '/') . '(?![\w.:])/u', $key, $why);
    }

    foreach ((array) ($kind['fields'] ?? array()) + (array) ($kind['create'] ?? array()) as $name => $field) {
        if ((strpos((string) $name, '_') !== false) || in_array($name, (array) ($kind['required'] ?? array()), true)) {
            $why = preg_replace('/(?<![\w.])' . preg_quote((string) $name, '/') . '(?![\w.:])/u', str_replace(array('\\', '$'), array('\\\\', '\\$'), (string) $field[2]), $why);
        }
    }

    return $why;
}

/**
 * The records whose chain gave its place to another one of the answer, as
 * the words of the answer name them; '' for none.
 *
 * @param array $settled ws_ai_new_settle()
 * @return string
 */
function ws_ai_new_gone($settled)
{
    if (empty($settled['gone'])) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');

    return implode(', ', array_unique(array_map('ws_ai_chain_about_said', $settled['gone'])));
}

/**
 * The same for the model, as a line of what is not kept.
 *
 * @param array $settled ws_ai_new_settle()
 * @return string
 */
function ws_ai_new_gone_told($settled)
{
    $gone = ws_ai_new_gone($settled);

    return ($gone !== '') ? "\n- The chain about " . $gone . ' has no card, as an answer holds one chain. Do not send it again now: say that the person can ask for it in the next message.' : '';
}

/**
 * What the model is told once before its answer is written, when its words
 * and the proposals that are kept do not agree. Read from counts alone. Pure.
 *
 * @param int|null $said    how many proposals the answer says stand under it,
 *                          null when it did not say
 * @param array    $settled ws_ai_new_settle()
 * @param bool     $refused a proposal of this answer was refused as it was made
 * @return string '' when they agree
 */
function ws_ai_new_told($said, $settled, $refused)
{
    $cards = (int) $settled['cards'];
    $lines = array();

    foreach ($settled['left'] as $one) {
        $lines[] = '- ' . $one['name'] . ' is not kept: ' . $one['why'] . ($one['stays'] ?? '');
    }

    if (!$lines && !(($said !== null) && ((int) $said > $cards)) && !(($said === null) && $refused && ($cards === 0))) {
        return '';
    }

    return (($cards === 0) ? 'Nothing you proposed is kept: no card stands under this answer.' : 'Only ' . $cards . ' of your proposals stand under this answer.')
        . ($lines ? "\n" . implode("\n", $lines) : '')
        . (($settled['twins'] > 0) ? "\n- " . $settled['twins'] . ' equal another new record of this answer and are one card with it. When the request asks for equal ones, propose them with again true.' : '')
        . ws_ai_new_gone_told($settled)
        . "\nPropose again what the request asks for and can be mended, then call answer with words that name only what is kept, and proposals as their number.";
}

/**
 * The line the server writes under an answer for what the model was told and
 * did not settle: what could not be proposed, that no proposal stands there,
 * and that an answer holds no more. Pure but for lang().
 *
 * @param int|null $said    as ws_ai_new_told()
 * @param array    $settled ws_ai_new_settle()
 * @param bool     $refused as ws_ai_new_told()
 * @param int      $over    the most changes an answer takes, 0 when none was
 *                          refused for it
 * @return string '' for none
 */
function ws_ai_new_line($said, $settled, $refused, $over)
{
    $cards = (int) $settled['cards'];
    $lines = array();

    foreach ($settled['left'] as $one) {
        $lines[] = lang(array('string' => 'Not proposed: {var:1}. {var:2}', 'vars' => array($one['name'], $one['said'] ?? $one['why'])));
    }

    $gone = ws_ai_new_gone($settled);

    if ($gone !== '') {
        // Named by its record, so the line below, which names none, is not needed.
        $lines[] = lang(array('string' => 'The steps for {var:1} are not proposed yet: an answer holds one set of steps applied in order. Ask for them in your next message.', 'vars' => $gone));
    }

    if (($cards === 0) && ($lines || (($said !== null) ? ((int) $said > 0) : $refused))) {
        array_unshift($lines, lang('No proposal stands under this answer.'));
    } elseif (($cards > 0) && ($said !== null) && !$lines && ((int) $said > $cards + (int) ($settled['twins'] ?? 0))) {
        // What is not kept has no name here: the words are not to be taken
        // for the cards, and the cards are counted by whoever sees them.
        $lines[] = lang('Not everything this answer names stands under it.');
    }

    if ((int) $over > 0) {
        $lines[] = lang(array('string' => 'An answer takes at most {var:1} changes, so the rest is not proposed yet. Ask for the rest in your next message.', 'vars' => (int) $over));
    }

    return implode("\n", $lines);
}

/**
 * An answer with the server's line under it, the words cut where both would
 * not fit into a message. Pure.
 *
 * @param string $text
 * @param string $line ws_ai_new_line()
 * @return string
 */
function ws_ai_new_worded($text, $line)
{
    $text = rtrim((string) $text);

    if ($line === '') {
        return $text;
    }

    $line = (mb_strlen($line) > 1200) ? rtrim(mb_substr($line, 0, 1199)) . '…' : $line;
    $room = 3600 - mb_strlen($line);

    if (mb_strlen($text) > $room) {
        $text = rtrim(mb_substr($text, 0, $room - 1)) . '…';
    }

    return ($text !== '') ? $text . "\n\n" . $line : $line;
}

/**
 * An answer with the server's line (ws_ai_new_worded()). Words that count a
 * proposal where none stands are not left to say so: the line takes the place
 * of a short answer and opens a long one. Pure.
 *
 * @param string $text
 * @param string $line ws_ai_new_line()
 * @param bool   $none the words count a proposal and none stands
 * @return string
 */
function ws_ai_new_none_first($text, $line, $none)
{
    $text = trim((string) $text);

    if (!$none || ($line === '') || ($text === '')) {
        return ws_ai_new_worded($text, $line);
    }

    $line = ws_ai_new_worded('', $line);
    $room = 3600 - mb_strlen($line);

    return (mb_strlen($text) <= 240) ? $line : $line . "\n\n" . ((mb_strlen($text) > $room) ? rtrim(mb_substr($text, 0, $room - 1)) . '…' : $text);
}

/**
 * An answer's words and proposals made to agree, for an answer the model is
 * not asked about again (its last turn, the allowance used up).
 *
 * @param array    $row
 * @param array    $state
 * @param string   $text
 * @param int|null $said
 * @param array|null $settled ws_ai_new_settle() when it was read already
 * @return array text, proposals
 */
function ws_ai_new_agreed($row, $state, $text, $said = null, $settled = null)
{
    // What was refused and is claimed all the same.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_writes_at_once.php');
    $text = ws_ai_writes_worded($row, $state, $text);

    if (!ws_ai_new_settles($row)) {
        return array('text' => (string) $text, 'proposals' => (array) ($state['proposals'] ?? array()));
    }

    $settled = $settled ?: ws_ai_new_settle($row, $state);
    $line = ws_ai_new_line($said, $settled, !empty($state['propose_refused']), (int) ($state['changes_over'] ?? 0));

    return array(
        'text'      => ws_ai_new_none_first($text, $line, ((int) $settled['cards'] === 0) && ((int) $said > 0)),
        'proposals' => $settled['proposals'],
    );
}

/**
 * The proposals of an answer in words, for the turn that asks the model for
 * its final words: what is kept, or that nothing is.
 *
 * @param array $settled ws_ai_new_settle()
 * @param bool  $refused
 * @return string '' when nothing was proposed
 */
function ws_ai_new_final_told($settled, $refused)
{
    $stays = implode('', array_column($settled['left'], 'stays'));

    if ((int) $settled['cards'] > 0) {
        $names = array();

        foreach ((array) ($settled['proposals']['tasks'] ?? array()) as $task) {
            $names[] = ws_ai_new_called(array('type' => 'task', 'fields' => array('title' => (string) ($task['title'] ?? ''))));
        }

        foreach ((array) ($settled['proposals']['changes'] ?? array()) as $change) {
            $names[] = ws_ai_new_called($change);
        }

        return ' ' . (int) $settled['cards'] . ' proposals are shown under your answer and nothing else' . ($names ? ': ' . implode(', ', $names) : '')
            . '. Say that you propose them, never that they are done, and name no other card.' . $stays . str_replace("\n- ", ' ', ws_ai_new_gone_told($settled));
    }

    return ($settled['left'] || $refused) ? ' No proposal of yours is kept and none is shown under your answer: never say that one is.' . $stays : '';
}
