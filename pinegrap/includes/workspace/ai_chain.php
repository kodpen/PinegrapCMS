<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a chain of changes as Pinegrap AI and the assistant of a
 * flow's job propose one: propose_change with action chain, the steps in
 * order. Each step meets what a change proposed on its own meets (the
 * application's permissions, records that were read), then the chain is
 * checked as it will be stored (change_chain_steps.php).
 *
 * Here as well is what the answer of a change or a task proposed on its own
 * says of a chain: changes asked for together go as one, in the order they
 * were asked for, and its card takes the place of the single ones.
 *
 * Loaded with require_once when propose_change or propose_task is called.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');

/**
 * The steps of a call in the shape ws_changes_input() reads, as models write
 * them: a JSON string or a list, "product.name" for a field, a product's
 * quantity as the stock kind it is. Pure.
 *
 * @param mixed $chain
 * @return array[]
 */
function ws_ai_chain_steps($chain)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_standing.php');

    $chain = is_string($chain) ? json_decode($chain, true) : $chain;
    $steps = array();

    foreach (is_array($chain) ? array_values($chain) : array() as $step) {
        $step = is_array($step) ? $step : array();
        $word = function ($name, $else = '') use ($step) {
            return (is_scalar($step[$name] ?? null) && (trim((string) $step[$name]) !== '')) ? strtolower(trim((string) $step[$name])) : $else;
        };
        $sent = is_string($step['fields'] ?? null) ? json_decode($step['fields'], true) : ($step['fields'] ?? null);
        $fields = array();

        foreach (is_array($sent) ? $sent : array() as $name => $value) {
            $name = strtolower(trim((string) $name));
            $fields[(strpos($name, '.') !== false) ? substr($name, strrpos($name, '.') + 1) : $name] = $value;
        }

        $out = array('type' => $word('type'), 'action' => $word('action', 'update'));

        if (($out['type'] === 'product') && ($out['action'] === 'update') && (array_keys($fields) === array('quantity'))) {
            $out['type'] = 'stock';
        }

        if ($out['action'] !== 'create') {
            $out['id'] = ws_ai_standing_id($out['type']) ?: (ctype_digit($word('id')) ? (int) $step['id'] : $word('id'));
        }

        $out['fields'] = $fields;

        if (!empty($step['currency'])) {
            $out['currency'] = $step['currency'];
        }

        foreach (array('reason' => 400, 'new' => 40) as $name => $most) {
            if (is_scalar($step[$name] ?? null) && (trim((string) $step[$name]) !== '')) {
                $out[$name] = trim(mb_substr((string) $step[$name], 0, $most));
            }
        }

        $steps[] = $out;
    }

    return $steps;
}

/**
 * A name as two proposals of one record are compared by it. Pure.
 *
 * @param mixed $name
 * @return string
 */
function ws_ai_chain_fold($name)
{
    return is_scalar($name) ? mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $name))) : '';
}

/**
 * What names a new record: its fields that hold the name, by their column.
 * Pure but for the catalogue.
 *
 * @param string $type
 * @param array  $fields field => value
 * @return array column => name, without the empty ones
 */
function ws_ai_chain_names($type, $fields)
{
    $kind = ws_change_types()[(string) $type] ?? array();
    $out = array();

    foreach ($kind ? (array) $fields : array() as $name => $value) {
        $column = (string) (ws_change_field($kind, (string) $name)[3] ?? '');

        if (in_array($column, (array) ($kind['names'] ?? array()), true) && (ws_ai_chain_fold($value) !== '')) {
            $out[$column] = ws_ai_chain_fold($value);
        }
    }

    ksort($out);

    return $out;
}

/**
 * Does a step do all that a change proposed on its own does? For a stored
 * record the same action with every field it sets, whatever the values: the
 * later call is the one that counts. For a new one the name it was given in
 * the answer, or what it is called. Pure but for the catalogue.
 *
 * @param array $step   ws_ai_chain_steps()
 * @param array $change type, action, id, fields, product_ids, new
 * @return bool
 */
function ws_ai_chain_step_does($step, $change)
{
    if (((string) $step['type'] !== (string) $change['type']) || ((string) $step['action'] !== (string) $change['action'])) {
        return false;
    }

    $fields = (array) ($step['fields'] ?? array());
    $own = (array) ($change['fields'] ?? array());

    if ((string) $change['action'] === 'create') {
        $new = ws_change_new_name($step['new'] ?? '');
        $names = ws_ai_chain_names($change['type'], $own);

        return (($new !== '') && ($new === (string) ($change['new'] ?? ''))) || ($names && ($names === ws_ai_chain_names($step['type'], $fields)));
    }

    if ((int) ($step['id'] ?? 0) !== (int) ($change['id'] ?? 0)) {
        return false;
    }

    $ids = $fields['product_ids'] ?? array();
    $ids = is_array($ids) ? $ids : preg_split('/[\s,;]+/', (string) $ids, -1, PREG_SPLIT_NO_EMPTY);

    return !array_diff_key($own, $fields) && !array_diff(array_map('strval', (array) ($change['product_ids'] ?? array())), array_map('strval', $ids));
}

/**
 * The proposals of an answer that stay on cards of their own beside a chain:
 * without the chain before it and without the changes and tasks a step does.
 * One that another of them names stays, as that one could not be made
 * without it.
 *
 * @param array   $proposals tasks, changes...
 * @param array[] $steps     ws_ai_chain_steps()
 * @return array proposals
 */
function ws_ai_chain_beside($proposals, $steps)
{
    unset($proposals['changes']['chain']);
    $does = function ($change) use ($steps) {
        foreach ($steps as $step) {
            if (ws_ai_chain_step_does($step, $change)) {
                return true;
            }
        }

        return false;
    };
    $stay = $proposals;

    foreach ((array) ($proposals['changes'] ?? array()) as $key => $change) {
        if ($does($change)) {
            unset($stay['changes'][$key]);
        }
    }

    foreach ((array) ($proposals['tasks'] ?? array()) as $key => $task) {
        if ($does(array('type' => 'task', 'action' => 'create', 'fields' => array('title' => $task['title'] ?? ''), 'new' => $task['new'] ?? ''))) {
            unset($stay['tasks'][$key]);
        }
    }

    // What stays may name a new record that went: that one stays too, and
    // with it what it names itself.
    do {
        $back = false;
        $words = (string) json_encode(array($stay['tasks'] ?? array(), array_map(function ($change) {
            return array($change['fields'] ?? array(), $change['product_ids'] ?? array());
        }, (array) ($stay['changes'] ?? array()))), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        foreach (array('changes', 'tasks') as $list) {
            foreach (array_diff_key((array) ($proposals[$list] ?? array()), (array) ($stay[$list] ?? array())) as $key => $one) {
                if (((string) ($one['new'] ?? '') !== '') && preg_match('/\bnew:' . preg_quote((string) $one['new'], '/') . '(?![\w-])/i', $words)) {
                    $stay[$list][$key] = $one;
                    $back = true;
                }
            }
        }
    } while ($back);

    foreach (array('changes', 'tasks') as $list) {
        if (isset($stay[$list])) {
            // In the order they were proposed.
            $stay[$list] = array_intersect_key((array) $proposals[$list], (array) $stay[$list]);
        }
    }

    if (isset($stay['tasks'])) {
        $stay['tasks'] = array_values($stay['tasks']);
    }

    return $stay;
}

/**
 * The cards of an answer as the model is told of them.
 *
 * @param array $proposals tasks, changes
 * @return string[]
 */
function ws_ai_chain_cards($proposals)
{
    $cards = array();

    foreach ((array) ($proposals['changes'] ?? array()) as $change) {
        $cards[] = $change['type'] . ' ' . $change['action'] . (((int) ($change['id'] ?? 0) > 0) ? ' ' . (int) $change['id'] : '') . (((string) ($change['new'] ?? '') !== '') ? ' new:' . $change['new'] : '');
    }

    foreach ((array) ($proposals['tasks'] ?? array()) as $task) {
        $cards[] = 'task create new:' . ($task['new'] ?? '') . ' "' . mb_substr((string) ($task['title'] ?? ''), 0, 60) . '"';
    }

    return $cards;
}

/**
 * What the model is told of the cards that stand beside its chain, '' when
 * there is none.
 *
 * @param array $proposals ws_ai_chain_beside()
 * @return string
 */
function ws_ai_chain_beside_told($proposals)
{
    $cards = ws_ai_chain_cards($proposals);

    return $cards ? ' On cards of their own beside it still stand: ' . implode(', ', $cards) . '. One that belongs to the chain: send the whole chain again with it as a step, and its own card goes. A new record a step makes already: propose_change with its type, action delete and its name in new takes the card out.' : '';
}

/**
 * What a change or a task proposed on its own is told of a chain: the rest
 * of what was asked for together joins it in one, in the order it was asked
 * for. '' where a chain cannot be proposed, for a job, which proposes for
 * the record it has in hand, and for a kind that is never a step.
 *
 * @param array  $row    the request
 * @param array  $state  the conversation: proposals
 * @param string $type
 * @param string $action
 * @param array  $fields field => value
 * @param int    $id     the record, 0 for a new one
 * @return string
 */
function ws_ai_chain_told($row, $state, $type, $action, $fields, $id = 0)
{
    if (((int) ($row['assist_job_id'] ?? 0) > 0) || !pg_schema_has('ws_ai_changes', 'chain_id')) {
        return '';
    }

    $types = ws_change_types();

    if (ws_change_chain_kept_out($type, $action, $fields, $types) !== '') {
        return '';
    }

    if (!empty($state['proposals']['changes']['chain'])) {
        return 'A chain of this answer is kept already: when this was asked for together with it, send the whole chain again with this as a step in its place, and this card goes. ';
    }

    $tag = (string) ($types[$type]['tag'] ?? '');
    $tag = (($tag !== '') && ((int) $id > 0)) ? ', <#' . $tag . ':' . (int) $id . '>,' : '';

    if ((string) $type === 'task') {
        return 'When the request also asks to change the record this task is about, they are one chain and not two cards: call propose_change with action chain, every change in the order asked for, this task among them as type task, action create, with the record\'s tag in its refs. Its card takes the place of this one. ';
    }

    return 'Before you answer: does the request ask for more, on this record or on what hangs on it? Then it is one chain and not cards of their own: call propose_change now with action chain, every change in the order asked for, this one among them. Its card takes the place of this one. '
        . 'A task about the record is a step of it: type task, action create, the record\'s tag' . $tag . ' in its refs. Only a task about something else goes with propose_task; a task only written in the answer cannot be opened. ';
}

/**
 * The answer of propose_task with the word of the chain, once.
 *
 * @param array $row
 * @param array $state
 * @param array $result ws_ai_propose_task()
 * @return array
 */
function ws_ai_chain_task_told($row, $state, $result)
{
    if (empty($result['ok']) || !isset($result['note']) || (strpos($result['note'], 'chain') !== false)) {
        return $result;
    }

    $told = ws_ai_chain_told($row, $state, 'task', 'create', array());
    $result['note'] .= ($told !== '') ? ' ' . trim($told) : '';

    return $result;
}

/**
 * What one chain does and another, with the cards beside it, does not. A new
 * value of a field, another place in the order and a new record called
 * otherwise lose nothing; a new record of a chain about another record is
 * the same one only when nothing in it differs. Pure but for the catalogue.
 *
 * @param array[] $before the steps that went
 * @param array[] $after  the steps that stand
 * @param bool    $apart  the two are about different records
 * @param bool    $pairs  a new record without a match may stand for one of its kind
 * @return array[] steps of $before; of an update only the fields not set,
 *                 with only => true when others are
 */
function ws_ai_chain_lost($before, $after, $apart, $pairs = false)
{
    $before = array_values($before);
    $on = function ($step) {
        return (ws_change_chain_ref($step['id'] ?? null) > 0) ? 'step' : (int) ($step['id'] ?? 0);
    };
    $ids = function ($fields) {
        $sent = $fields['product_ids'] ?? array();

        return array_map('strval', is_array($sent) ? $sent : preg_split('/[\s,;]+/', (string) $sent, -1, PREG_SPLIT_NO_EMPTY));
    };
    $equal = function ($one, $other) {
        ksort($one);
        ksort($other);

        return json_encode($one) === json_encode($other);
    };
    $makes = function ($step, $made) use ($apart, $equal) {
        if (($step['type'] !== $made['type']) || ($step['action'] !== $made['action'])) {
            return false;
        }

        // A record named by its step is another one in another chain.
        return $apart ? ($equal($step['fields'], $made['fields']) && !preg_match('/\b(step|new):/', (string) json_encode($made['fields'])))
            : ($equal($step['fields'], $made['fields']) || ws_ai_chain_step_does($step, $made));
    };
    $lost = array();

    foreach ($before as $at => $step) {
        if ($step['action'] !== 'create') {
            continue;
        }

        if (!array_filter($after, function ($one) use ($step, $makes) { return $makes($one, $step); })) {
            $lost[$at] = $step;
        }
    }

    // One called otherwise this time.
    $free = array_filter($pairs ? $after : array(), function ($one) use ($before, $makes) {
        return ($one['action'] === 'create') && !array_filter($before, function ($step) use ($one, $makes) { return $makes($one, $step); });
    });

    foreach ($free ? $lost : array() as $at => $step) {
        foreach ($free as $key => $one) {
            if ($one['type'] === $step['type']) {
                unset($lost[$at], $free[$key]);
                break;
            }
        }
    }

    foreach ($before as $at => $step) {
        if ($step['action'] === 'create') {
            continue;
        }

        $same = array_filter($after, function ($one) use ($step, $on) {
            return ($one['type'] === $step['type']) && ($one['action'] === $step['action']) && ($on($one) === $on($step));
        });

        if (!$same || isset($lost[ws_change_chain_ref($step['id'] ?? null) - 1])) {
            $lost[$at] = $step;
            continue;
        }

        $left = array();

        if ($step['action'] === 'update') {
            $left = $step['fields'];

            foreach ($same as $one) {
                $left = array_diff_key($left, $one['fields']);
            }
        } elseif (array_diff($ids($step['fields']), array_merge(array(), ...array_values(array_map(function ($one) use ($ids) { return $ids($one['fields']); }, $same))))) {
            $left = array('product_ids' => $step['fields']['product_ids']);
        }

        if ($left) {
            $lost[$at] = array('fields' => $left) + $step + ((count($left) < count($step['fields'])) ? array('only' => true) : array());
        }
    }

    ksort($lost);

    return array_values($lost);
}

/**
 * The record a chain that went was about, for the model and the person: its
 * tag, which each reader sees by their own right, or the word of its kind.
 *
 * @param array $went about, steps
 * @return string
 */
function ws_ai_chain_about_said($went)
{
    $types = ws_change_types();
    $about = explode(':', (string) $went['about']);

    if (in_array($about[0], ws_tag_type_keys(), true) && ((int) ($about[1] ?? 0) > 0)) {
        return '<#' . $about[0] . ':' . (int) $about[1] . '>';
    }

    $type = isset($types[$about[0]]) ? $about[0] : (string) (array_column((array) $went['steps'], 'type')[0] ?? '');

    return (string) ($types[$type]['label'] ?? $type);
}

/**
 * The chains of an answer that gave their place to another one and still
 * have steps no proposal of the answer does.
 *
 * @param array $state     chain_gone
 * @param array $proposals as they will be stored
 * @return array[] about, steps
 */
function ws_ai_chain_undone($state, $proposals)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain_apart.php');
    $cards = empty($state['chain_gone']) ? array() : array_column(ws_ai_apart_cards($proposals), 'step');
    $out = array();

    foreach ((array) ($state['chain_gone'] ?? array()) as $went) {
        $steps = ws_ai_chain_lost((array) $went['steps'], $cards, true);

        if ($steps) {
            $out[] = array('steps' => $steps) + $went;
        }
    }

    return $out;
}

/**
 * Notes the chain that gives its place to the one kept now, and says what
 * went with it that nothing else of the answer does. '' when nothing did.
 *
 * @param array   $state by reference: chain_about, chain_gone; proposals as
 *                       they stood before
 * @param array[] $steps ws_ai_chain_steps() of the chain kept now
 * @param array[] $rows  its checked rows
 * @param array   $alone ws_ai_chain_beside()
 * @return string
 */
function ws_ai_chain_went(&$state, $steps, $rows, $alone)
{
    $types = ws_change_types();
    $chains = (array) ($state['chain_gone'] ?? array());
    $kept = (array) ($state['proposals']['changes']['chain']['chain'] ?? array());
    $was = (string) ($state['chain_about'] ?? '');
    $now = (string) ($rows[0]['chain']['about'] ?? '');

    // A request begun before the record of a chain was kept with it.
    foreach (($was === '') ? $kept : array() as $step) {
        if ((ws_change_chain_ref($step['id'] ?? null) === 0) && ((int) ($step['id'] ?? 0) > 0)) {
            $was = ws_change_chain_record($types, $step['type'], (int) $step['id']);
            break;
        }
    }

    if ($kept) {
        $chains[] = array('about' => $was, 'steps' => $kept);
    }

    $records = array();

    foreach ($chains ? $rows : array() as $index => $row) {
        $about = ws_change_chain_about($types, $row, null, $index + 1, (int) ($row['chain']['on'] ?? 0));
        $records = array_merge($records, array($about['own']), $about['hangs']);
    }

    $gone = array();
    $less = array();

    foreach ($chains as $went) {
        $stored = ((string) $went['about'] !== '') && (strpos((string) $went['about'], 'step:') !== 0);
        $apart = $stored && ((string) $went['about'] !== $now) && !in_array($went['about'], $records, true);
        $lost = ws_ai_chain_lost((array) $went['steps'], $steps, $apart, $stored && !$apart);

        if (!$lost) {
            continue;
        }

        // A chain about a new record is the same one while that is made.
        $same = $stored ? ((string) $went['about'] === $now) : !in_array('create', array_column($lost, 'action'), true);

        if ($same) {
            $less = $lost;
        } else {
            $gone[$stored ? $went['about'] : json_encode($lost)] = array('about' => (string) $went['about'], 'steps' => $lost);
        }
    }

    $state['chain_about'] = $now;
    $state['chain_gone'] = array_values($gone);
    $does = function ($steps) {
        return implode(', ', array_map(function ($step) {
            return trim(ws_ai_chain_cards(array('changes' => array($step)))[0]) . (empty($step['only']) ? '' : ' (' . implode(', ', array_keys($step['fields'])) . ')');
        }, $steps));
    };
    $chains = array_map(function ($went) use ($does) {
        return 'the chain about ' . ws_ai_chain_about_said($went) . ' (' . $does($went['steps']) . ')';
    }, ws_ai_chain_undone($state, $alone));
    // What a card beside it does is not left out.
    $less = $less ? ws_ai_chain_lost($less, array_column(ws_ai_apart_cards($alone), 'step'), true) : array();

    return ($less ? ' This chain leaves out of the one before it: ' . $does($less) . '. When that was not meant, send the whole chain again with it.' : '')
        . ($chains ? ' An answer holds one chain: this one took the place of ' . implode(' and ', $chains) . ', which has no card now. When the request asks for that too, say in your answer which record has a card and which has none yet, and that the person can ask for the other in the next message; do not send it again in this answer.' : '');
}

/**
 * Keeps a chain for the answer being put together. An answer holds one:
 * another call puts its steps in place of the ones before, which the model is
 * told when something is lost by it, and a change or a task proposed on its
 * own that a step does goes with its card.
 *
 * @param array $row
 * @param array $state by reference: proposals, seen
 * @param array $args  chain, reason
 * @return array what the model is told
 */
function ws_ai_propose_chain($row, &$state, $args)
{
    $steps = ws_ai_chain_steps($args['chain'] ?? null);
    $fixed = 'Leave out a step that cannot be done, call propose_change again with the whole chain, and say in your answer which step you left out and why.';

    if (empty($steps)) {
        return array('error' => 'chain is a JSON list of ' . WS_CHAIN_STEPS_MIN . ' to ' . WS_CHAIN_STEPS_MAX . ' objects of {type, action, id, fields, reason}, in the order they are applied.');
    }

    // A field by the name it was told by, as in a change of its own.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_kinds.php');
    $given = array();

    foreach ($steps as $index => $step) {
        list($step['type'], $step['fields']) = ws_ai_change_kind_mapped($row, $step['type'], $step['action'], $step['fields']);
        $steps[$index] = $step;
        $given += (array) ($step['fields'] ?? array());
    }

    $rules = ws_ai_change_kinds_gate($row, $state, array_column($steps, 'type'), $given);

    if ($rules !== null) {
        return $rules;
    }

    $misread = ws_change_fields_misread(array(array('chain' => $steps)));

    if ($misread !== '') {
        return array('error' => $misread);
    }

    $types = ws_change_types();

    foreach ($steps as $index => $step) {
        $step['fields'] = $steps[$index]['fields'] = ws_change_fields_keyed($step['type'], $step['fields']);

        if (!isset($types[$step['type']])) {
            return array('error' => 'chain[' . $index . ']: type is one of: ' . implode(', ', array_keys($types)) . '.');
        }

        // A record a step before it makes has no id to have been read.
        $made = ($step['action'] !== 'create') && (ws_change_chain_ref($step['id']) > 0);

        // A booking that rests on no order has no order to be read first.
        if (($step['type'] === 'order') && ($step['action'] === 'refund') && !$made && ((int) ($step['id'] ?? 0) <= 0)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_booking_chain.php');
            $asker = ws_ai_viewer((int) $row['requested_by']);
            $apart = !$asker ? '' : ws_booking_chain_refusal($asker, $step, ws_booking_chain_cancelled($asker, array_slice($steps, 0, $index)));

            if ($apart !== '') {
                return array('error' => 'chain[' . $index . ']: ' . $apart . ' ' . $fixed);
            }
        }

        foreach ($step['fields'] ?: array('' => '') as $field => $value) {
            $refused = ws_ai_propose_refusal($row, $state, $step['type'], $made ? 'create' : $step['action'], (int) ($step['id'] ?? 0), $field, $value);

            if ($refused !== '') {
                return array('error' => 'chain[' . $index . ']: ' . $refused);
            }
        }

        $unsaid = ws_change_measures_unsaid($types[$step['type']], $step['fields']);

        if ($unsaid !== '') {
            return array('error' => 'chain[' . $index . ']: ' . $unsaid);
        }

        if ($step['type'] === 'mail_state') {
            $steps[$index]['fields'] = ws_ai_mk_fields($step['fields'], (int) $row['requested_by']);
        }
    }

    // A card the model was told to take in goes under another name as well.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain_apart.php');
    $named = ws_ai_apart_named($state, $steps);
    $alone = ws_ai_chain_beside((array) ($state['proposals'] ?? array()), $named['steps']);
    $others = (array) ($alone['changes'] ?? array());
    $most = (int) ($state['changes_max'] ?? WS_CHANGES_PER_ANSWER);

    if (ws_ai_changes_count($others) + count($steps) > $most) {
        $state['changes_over'] = $most;

        return array('error' => 'An answer takes at most ' . $most . ' changes, each step of a chain counted.');
    }

    // One currency said for the whole chain is each step's that names none.
    foreach (empty($args['currency']) ? array() : $steps as $index => $step) {
        $steps[$index] += array('currency' => $args['currency']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
    $unsaid = ws_change_currency_refusal($row, (string) ($state['request'] ?? ''), $steps);

    if ($unsaid !== '') {
        return array('error' => $unsaid);
    }

    $change = array(
        'type'   => (string) $steps[0]['type'],
        'action' => 'chain',
        'id'     => 0,
        'chain'  => $steps,
        'fields' => array(),
        'reason' => '',
    );
    $checked = ws_changes_input(array(ws_ai_change_out($change)), (int) $row['requested_by'], (int) $row['channel_id'], (int) ($row['task_id'] ?? 0));

    if (!$checked['ok']) {
        return array('error' => $checked['error'] . ' ' . $fixed);
    }

    $went = ws_ai_chain_went($state, $steps, $checked['rows'], $alone);
    $state['proposals'] = $alone;
    $state['proposals']['changes']['chain'] = $change;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    $cards = ws_change_cards_fields_told($checked['rows'], true, ws_change_told_to_others($row));
    // It holds the answer of the same turn back (ws_ai_holds_answer()).
    $apart = ws_ai_apart_told($row, $state);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
    $asker = ws_ai_viewer((int) $row['requested_by']);

    return array(
        'ok' => true,
        // What the card of each step writes, for the words of the answer.
        'card' => $cards,
        'words' => ws_change_card_told_note($cards),
        'note' => 'Proposed, not done: the ' . count($steps) . ' steps are shown under your answer, and the person who asked applies them one after another.' . $went . $named['told'] . (($apart !== '') ? '' : ws_ai_chain_beside_told($alone) . ' Then call answer, saying that you propose them.'),
    ) + (($apart !== '') ? array('mend' => $apart) : array()) + ws_off_sale_told($checked['rows'], $asker) + ws_change_card_warns_answer($row, $checked['rows'], $asker);
}

/**
 * Why a job may not propose a chain, '' when it may: every step stands
 * within the job's permission and is no text the job writes with
 * write_translation, a turn of a list proposes for its record in hand alone,
 * and a trial, which keeps one change at a time, takes none.
 *
 * @param array $job   ws_assist_jobs
 * @param array $state
 * @param array $args
 * @return string
 */
function ws_assist_chain_refusal($job, $state, $args)
{
    if (!empty($job['trial'])) {
        return 'A trial keeps single changes only: propose each change on its own.';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_translation.php');

    $steps = ws_ai_chain_steps($args['chain'] ?? null);
    $named = array();

    foreach ($steps as $step) {
        $named[] = $step['type'] . ':' . (int) ($step['id'] ?? 0);
    }

    if (isset($state['record']) && !in_array($state['record'], $named, true)) {
        ws_assist_log((int) $job['id'], 'refused', array('tool' => 'propose_change', 'record_type' => (string) ($steps[0]['type'] ?? ''), 'action' => 'other', 'record_id' => 0));

        return 'This turn is about the record <#' . $state['record'] . '> only: a chain of this turn changes that record in one of its steps.';
    }

    foreach ($steps as $index => $step) {
        $id = (int) ($step['id'] ?? 0);
        $why = ws_assist_tr_propose_refusal($step['type'], !empty($state['tr_writing']));

        if ($why !== '') {
            return 'chain[' . $index . ']: ' . $why;
        }

        if (($id > 0) && isset($state['record']) && ($state['record'] !== $step['type'] . ':' . $id)) {
            $why = 'this turn is about the record <#' . $state['record'] . '> only.';
        } elseif (!in_array(ws_assist_gate($job, $step['type'], $step['action'], $id, array_map('strval', array_keys($step['fields'])), null, ws_change_chain_ref($step['id'] ?? null) > 0), array('propose', 'apply'), true)) {
            $why = 'outside the job\'s permission: this change cannot be proposed in this job.';
        }

        if ($why !== '') {
            ws_assist_log((int) $job['id'], 'refused', array('tool' => 'propose_change', 'record_type' => $step['type'], 'action' => $step['action'], 'record_id' => $id)
                + ws_assist_held($job, $step['type'], $step['action'], $id, array_keys($step['fields']), ws_change_chain_ref($step['id'] ?? null) > 0));

            return 'chain[' . $index . ']: ' . $why . ' Leave that step out.';
        }
    }

    return '';
}
