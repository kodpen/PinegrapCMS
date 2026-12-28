<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the cards a model leaves outside the chain they belong to: a
 * task proposed first and then a chain without it, or cards one by one and
 * no chain at all. The model is told once in an answer to send them as one
 * chain, or to say why they stand apart. Meanwhile everything stays kept,
 * so nothing is lost when no second chain comes.
 *
 * It is told only of cards that would really make one chain, checked by the
 * reader of a chain itself (ws_change_chain_input()), and only when one
 * sentence of the person asks for them together.
 *
 * Loaded with require_once as a chain is kept (ai_chain.php) and before an
 * answer with several cards is taken (ws_ai_finish_answer()).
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
 * Does a request ask for this many changes together? One sentence that asks
 * holds all it asks for together; of several, one that has as many parts as
 * there are changes. Greetings and questions are not counted, and a request
 * that wants its changes one by one asks for none together. Pure.
 *
 * @param string $request the person's words
 * @param int    $count   how many changes
 * @return bool
 */
function ws_ai_apart_together($request, $count)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_request_asks.php');

    $sentences = ws_ai_request_sentences($request);

    // The dotless i is read as a dotted one there.
    if (preg_match('/\b(?:ayri|tek tek|teker teker|birer birer|bağimsiz|separate(?:ly)?|individually|independently|one by one|on (?:its|their) own)\b/u', implode("\n", $sentences))) {
        return false;
    }

    $work = ws_ai_tool_groups()['change']['words'];
    $asking = array_filter($sentences, function ($sentence) use ($work) {
        return !ws_ai_only_asks($sentence, $work);
    });

    if (count($asking) === 1) {
        return true;
    }

    foreach ($asking as $sentence) {
        if (count(ws_ai_sentence_parts($sentence)) >= $count) {
            return true;
        }
    }

    return false;
}

/**
 * The cards of an answer that could be steps, as the steps they would be:
 * no chain, no bulk change, nothing that takes an earlier card's place and
 * no kind that is never a step.
 *
 * @param array $proposals tasks, changes
 * @return array[] list (changes or tasks), key, step
 */
function ws_ai_apart_cards($proposals)
{
    $types = ws_change_types();
    $cards = array();

    foreach ((array) ($proposals['changes'] ?? array()) as $key => $change) {
        if (isset($change['chain']) || ((string) ($change['replaces'] ?? '') !== '')) {
            continue;
        }

        $step = array_intersect_key(ws_ai_change_out($change), array('type' => 1, 'action' => 1, 'id' => 1, 'fields' => 1, 'currency' => 1, 'reason' => 1, 'new' => 1));
        $step['fields'] = (array) ($step['fields'] ?? array()) + (empty($change['product_ids']) ? array() : array('product_ids' => $change['product_ids']));

        if (ws_change_chain_kept_out($step['type'], $step['action'], $step['fields'], $types) === '') {
            $cards[] = array('list' => 'changes', 'key' => $key, 'step' => $step);
        }
    }

    foreach ((array) ($proposals['tasks'] ?? array()) as $key => $task) {
        if (((string) ($task['replaces'] ?? '') === '') && (ws_change_chain_kept_out('task', 'create', array(), $types) === '')) {
            // What says which record it is about; the rest was checked as it
            // was proposed.
            $cards[] = array('list' => 'tasks', 'key' => $key, 'step' => array('type' => 'task', 'action' => 'create',
                'fields' => array('title' => (string) ($task['title'] ?? ''), 'description' => (string) ($task['description'] ?? '')), 'new' => (string) ($task['new'] ?? '')));
        }
    }

    return $cards;
}

/**
 * The most cards that make one chain, with the steps kept already or among
 * themselves.
 *
 * @param array[]  $cards ws_ai_apart_cards()
 * @param array[]  $steps the steps of the chain that is kept, none when there is none
 * @param callable $holds steps => whether they are one chain
 * @return array[] cards
 */
function ws_ai_apart_joined($cards, $steps, $holds)
{
    $best = array();

    // With no chain to start from, each card is tried as the first one.
    foreach ($steps ? array(null) : array_keys($cards) as $first) {
        $in = ($first === null) ? array() : array($first => $cards[$first]);

        foreach (array_diff_key($cards, $in) as $at => $card) {
            $tried = $in + array($at => $card);
            ksort($tried);

            if ($holds(array_merge($steps, array_column($tried, 'step')))) {
                $in = $tried;
            }
        }

        $best = (count($in) > count($best)) ? $in : $best;

        if (count($best) === count($cards)) {
            break;
        }
    }

    return ($steps || (count($best) > 1)) ? $best : array();
}

/**
 * What the model is told of the cards it left outside a chain, once in an
 * answer; '' when there are none, or they may stand apart. It needs two calls
 * more, the chain and the answer: those the request no longer has are added to
 * it, and no more, so that no other hint finds room in them.
 *
 * @param array      $row       ws_ai_requests
 * @param array      $state     by reference: request, proposals, chain_apart, chain_turns
 * @param array|null $proposals as they will be stored, those of $state when null
 * @param int|null   $next      the step of the next call, the one after the request's own when null
 * @return string
 */
function ws_ai_apart_told($row, &$state, $proposals = null, $next = null)
{
    $proposals = $proposals ?? (array) ($state['proposals'] ?? array());

    if (!empty($state['chain_apart']) || (count((array) ($proposals['changes'] ?? array())) + count((array) ($proposals['tasks'] ?? array())) < 2)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_new_records.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');

    if (!ws_ai_new_settles($row) || !pg_schema_has('ws_ai_changes', 'chain_id')) {
        return '';
    }

    $kept = (array) ($proposals['changes']['chain']['chain'] ?? array());
    $cards = ws_ai_apart_cards($proposals);

    if (!$cards || !ws_ai_apart_together((string) ($state['request'] ?? ''), max(2, count($kept) + 1))) {
        return '';
    }

    $most = (int) ($state['changes_max'] ?? WS_CHANGES_PER_ANSWER);
    $joined = ws_ai_apart_joined($cards, $kept, function ($steps) use ($row, $state, $proposals, $most) {
        $last = end($steps);

        return (count($steps) <= WS_CHAIN_STEPS_MAX)
            && (ws_ai_changes_count((array) (ws_ai_chain_beside($proposals, $steps)['changes'] ?? array())) + count($steps) <= $most)
            // A plain task as a step needs what a change needs.
            && (($last['type'] !== 'task') || (ws_ai_propose_refusal($row, $state, 'task', $last['action'], (int) ($last['id'] ?? 0), 'title', $last['fields']['title'] ?? '') === ''))
            && ws_changes_input(array(array('chain' => $steps)), (int) $row['requested_by'], (int) $row['channel_id'], (int) ($row['task_id'] ?? 0))['ok'];
    });

    if (!$joined || !ws_ai_apart_together((string) $state['request'], count($kept) + count($joined))) {
        return '';
    }

    $named = array('changes' => array(), 'tasks' => array());

    foreach ($joined as $card) {
        $named[$card['list']][$card['key']] = $proposals[$card['list']][$card['key']];
    }

    // A task with more than a plain one holds, such as refs, is kept as a change.
    $task = $named['tasks'] || in_array('task.create', array_map(function ($change) {
        return $change['type'] . '.' . $change['action'];
    }, $named['changes']), true);

    // What the next chain is laid against (ws_ai_apart_named()).
    $state['chain_apart'] = array('cards' => $named, 'steps' => $kept);
    $short = ($next ?? (int) ($row['ai_steps'] ?? 0) + 1) + 2 - ws_ai_request_turns($row, $state);

    if ($short > 0) {
        $state['chain_turns'] = $short;
    }

    return ($kept ? 'Asked for together with the chain and on the same record, but left outside it: ' : 'Asked for together and on one record, but proposed as cards of their own and not as one chain: ')
        . implode(', ', ws_ai_chain_cards($named)) . '. Call propose_change with action chain and ' . ($kept ? 'the whole chain again, with this in it' : 'all of them as its steps')
        . ', in the order asked for, each new record by the same name in new' . ($task ? '; a task is a step of type task, action create, with its title, description and the rest in fields, the record\'s tag in its refs' : '')
        . '. The cards go then. Or say in your answer why they stand apart. You are told this once, and what you proposed is kept as it is until then.';
}

/**
 * Closes a request that can make no further call with the answer that was sent
 * back, for one chain or as it proposed nothing, and the cards kept with it.
 *
 * @param array  $row    ws_ai_requests
 * @param string $reason why no further call is made, told when the answer cannot be written
 * @return bool false when no answer was sent back
 */
function ws_ai_apart_answered($row, $reason)
{
    $state = json_decode((string) ($row['ai_state'] ?? ''), true);

    if (((string) ($state['chain_apart']['answer'] ?? '') === '') && empty($state['answer_held']) && empty($state['answer_before'])) {
        return false;
    }

    ws_ai_quota_close($row, $reason);

    return true;
}

/**
 * The steps of a chain as they are laid against the cards the model was told
 * of: a new record it called otherwise this time carries the name of the card
 * it stands for, so that the card goes and nothing is made twice. Only a step
 * the chain before it did not have, and that is no other card, stands for one.
 *
 * @param array   $state proposals, chain_apart
 * @param array[] $steps ws_ai_chain_steps()
 * @return array steps (to compare by, not to keep), told
 */
function ws_ai_apart_named($state, $steps)
{
    $asked = (array) ($state['chain_apart']['cards'] ?? array());
    $before = (array) ($state['chain_apart']['steps'] ?? array());
    $cards = array_column(ws_ai_apart_cards(array_intersect_key((array) ($state['proposals'] ?? array()), array('changes' => 1, 'tasks' => 1))), 'step');
    $free = array_filter($asked ? $steps : array(), function ($step) use ($before, $cards) {
        foreach (array_merge($before, $cards) as $one) {
            if (ws_ai_chain_step_does($step, $one)) {
                return false;
            }
        }

        return $step['action'] === 'create';
    });
    $took = array();

    foreach ($free ? ws_ai_apart_cards($asked) : array() as $card) {
        $own = $card['step'];
        $name = (string) ($own['new'] ?? '');
        $stands = in_array($own, $cards, true) && !array_filter($steps, function ($step) use ($own) {
            return ws_ai_chain_step_does($step, $own);
        });

        foreach (($stands && ($name !== '') && ($own['action'] === 'create')) ? $free : array() as $at => $step) {
            if ($step['type'] === $own['type']) {
                $steps[$at]['new'] = $name;
                $took[$card['list']][$card['key']] = $asked[$card['list']][$card['key']];
                unset($free[$at]);
                break;
            }
        }
    }

    return array('steps' => $steps, 'told' => $took ? ' A step of the same kind took the place of: ' . implode(', ', ws_ai_chain_cards($took)) . '. When that is another record, propose it again.' : '');
}
