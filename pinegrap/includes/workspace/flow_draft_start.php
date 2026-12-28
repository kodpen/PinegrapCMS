<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the start of a drafted flow, checked as Publish checks it.
 * ws_flow_problems() asks a start box only whether its settings are filled
 * in; whether the site has the event, and whether the person may start on it,
 * is asked by ws_flow_anchor_check() as a flow is published. A draft an
 * assistant or an application makes is asked the same here
 * (ws_flow_draft_start_problems()), so a start that can never be published
 * goes back to whoever drew it, with the nearest events the site has
 * (ws_flow_draft_event_hint()). The canvas and saved flows do not use it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most events named beside one the site does not have. */
define('WS_FLOW_DRAFT_EVENTS_NEAR', 12);

/** The most events named when none is near it. */
define('WS_FLOW_DRAFT_EVENTS_ALL', 40);

/**
 * How an event stands on this site.
 *
 * @param string $event
 * @return string offered (a flow may start on it) | off (kept by the site, no
 *                start as it is set up) | unknown | '' when it cannot be told
 */
function ws_flow_draft_event_state($event)
{
    if (!function_exists('ws_events_catalog') || ((string) $event === '')) {
        return '';
    }

    if (isset(ws_events_catalog()[$event])) {
        return 'offered';
    }

    return (function_exists('pg_event_workspace_events') && in_array((string) $event, pg_event_workspace_events(), true)) ? 'off' : 'unknown';
}

/**
 * The start boxes of a drafted graph that Publish would refuse, in
 * sentences. With no viewer only an event the site does not offer is told:
 * nobody's rights are asked.
 *
 * @param array|null    $viewer  who publishes the flow, null for nobody in particular
 * @param array         $graph   ws_flow_graph_normalize()
 * @param string[]|null $touched the boxes a change adds or sets, null for all
 * @param string[]      $told    boxes whose problem is told already
 * @return string[]
 */
function ws_flow_draft_start_problems($viewer, $graph, $touched = null, $told = array())
{
    $kinds = ws_flow_anchor_kinds();
    $touched = ($touched !== null) ? array_map('strval', (array) $touched) : null;
    $told = array_map('strval', (array) $told);
    $names = null;
    $texts = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $id = (string) ($node['id'] ?? '');
        $kind = (string) ($node['kind'] ?? '');

        if (!isset($kinds[$kind]) || in_array($id, $told, true) || (($touched !== null) && !in_array($id, $touched, true))) {
            continue;
        }

        $config = ws_flow_anchor_normalize($kind, $node['config'] ?? array());
        $event = ($kind === 'event') ? (string) $config['event'] : '';
        $state = ws_flow_draft_event_state($event);

        if ($state === 'unknown') {
            $error = lang(array('string' => 'This site has no event {var:1}.', 'vars' => $event));
        } elseif ($state === 'off') {
            $error = lang(array('string' => 'A flow cannot start on {var:1} on this site as it is set up.', 'vars' => $event));
        } elseif ($viewer === null) {
            continue;
        } elseif (($state === 'offered') && empty($viewer[ws_events_catalog()[$event]['right']])) {
            $error = lang(array('string' => 'The records of the event {var:1} are not open to the person who would publish the flow.', 'vars' => $event));
        } else {
            $checked = ws_flow_anchor_check($viewer, $kind, $config);

            if ($checked['ok']) {
                continue;
            }

            $error = (string) $checked['error'];
        }

        $names = $names ?? ws_flow_box_names($graph['nodes']);
        $texts[] = lang(array('string' => 'The box {var:1}: {var:2}', 'vars' => array($names[$id] ?? ws_flow_box_name($node), $error)));
    }

    return $texts;
}

/**
 * The events nearest to one a flow cannot start on: those of its family (the
 * word before the first dot), then those that share a word with it. Of an
 * event whose part is switched off only its family: an event of another part
 * is no stand-in for it. All of them, up to a limit, when none is near. Pure.
 *
 * @param string   $event
 * @param string[] $events the events to choose from
 * @param bool     $off    the site knows the event and offers no start for it
 * @return string[]
 */
function ws_flow_draft_events_near($event, $events, $off = false)
{
    $words = function ($name) {
        return array_map(function ($word) {
            return rtrim($word, 's');
        }, preg_split('/[._]+/', strtolower((string) $name), -1, PREG_SPLIT_NO_EMPTY));
    };
    $family = function ($name) {
        return rtrim(strtolower((string) strstr($name . '.', '.', true)), 's');
    };
    $asked = $words($event);
    // What happened, the last word (created, paid), says less than to what.
    $things = array_slice($asked, 0, -1);
    $found = array();

    foreach (array_values((array) $events) as $place => $name) {
        $same = ($family($name) === $family($event));
        $has = $words($name);
        $score = ($same ? 100 : 0) + 10 * count(array_intersect($things, $has)) + count(array_intersect(array_slice($asked, -1), $has));

        if (($score > 0) && ($same || !$off)) {
            $found[] = array($score, $place, (string) $name);
        }
    }

    if (!$found) {
        return $off ? array() : array_slice(array_values((array) $events), 0, WS_FLOW_DRAFT_EVENTS_ALL);
    }

    usort($found, function ($a, $b) {
        return ($b[0] <=> $a[0]) ?: ($a[1] <=> $b[1]);
    });

    return array_column(array_slice($found, 0, WS_FLOW_DRAFT_EVENTS_NEAR), 2);
}

/**
 * The nearest events for each start box whose event the site does not offer,
 * in one sentence for whoever drew the flow; '' when there is none. The card
 * does not carry it.
 *
 * @param array         $graph   ws_flow_graph_normalize()
 * @param array|null    $viewer  names only events they may start on; null for all
 * @param string[]|null $touched as ws_flow_draft_start_problems() takes it
 * @return string
 */
function ws_flow_draft_event_hint($graph, $viewer = null, $touched = null)
{
    $touched = ($touched !== null) ? array_map('strval', (array) $touched) : null;
    $near = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if (((string) ($node['kind'] ?? '') !== 'event') || (($touched !== null) && !in_array((string) $node['id'], $touched, true))) {
            continue;
        }

        $event = (string) ($node['config']['event'] ?? '');
        $state = ws_flow_draft_event_state($event);

        if (!in_array($state, array('unknown', 'off'), true)) {
            continue;
        }

        $events = array_keys(array_filter(ws_events_catalog(), function ($info) use ($viewer) {
            return ($viewer === null) || !empty($viewer[$info['right']]);
        }));
        $near = array_merge($near, ws_flow_draft_events_near($event, $events, $state === 'off'));
    }

    return $near ? lang(array('string' => 'The nearest events of this site: {var:1}.', 'vars' => implode(', ', array_unique($near)))) : '';
}

/**
 * Why the flow an application or an agent proposes is refused for its start:
 * an event this site does not offer. What else it leaves unfinished stays on
 * the card, the person's to choose. '' when it is taken.
 *
 * @param array      $graph  the draft, as ws_flow_draft_proposal_row() keeps it
 * @param array|null $viewer who it is proposed to
 * @return string
 */
function ws_flow_draft_start_refusal($graph, $viewer = null)
{
    $graph = ws_flow_graph_normalize($graph);
    $problems = ws_flow_draft_start_problems(null, $graph);

    return $problems ? implode(' ', array_filter(array_merge($problems, array(ws_flow_draft_event_hint($graph, $viewer))), 'strlen')) : '';
}
