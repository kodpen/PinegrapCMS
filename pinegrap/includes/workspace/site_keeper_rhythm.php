<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - another rhythm for a duty of the Site keeper, proposed and
 * never set by an assistant: the kind of change keeper_rhythm
 * (ws_change_types()) and the tool propose_rhythm of a keeper's run. Its card
 * shows the rhythm of now, the new one and what each costs; an
 * administrator's press writes it the way "Change" does
 * (ws_keeper_propose(), ws_keeper_allow()). It is applied under no leave, by
 * no permission and by no setting ('person_only').
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

/** Characters of the reason a run gives for another rhythm. */
define('WS_KEEPER_RHYTHM_REASON', 300);

/** The files the duties, their figures and their words are in. */
function ws_keeper_rhythm_load()
{
    foreach (array('site_keeper_gate', 'site_keeper_wakes', 'site_keeper_allowance', 'site_keeper_plan_difference', 'site_keeper_week') as $file) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php');
    }
}

/**
 * The kind this file adds to ws_change_types(). Its record is the duty's
 * flow, which stays the same over every change of the duty. cost is written
 * by the site alone (ws_keeper_rhythm_filled()).
 *
 * @return array kind => as ws_change_types() holds one
 */
function ws_keeper_rhythm_kinds()
{
    if (!ws_site_keeper_ready() || !ws_flows_ready()) {
        return array();
    }

    return array('keeper_rhythm' => array(
        'label'       => lang('Rhythm of a duty'),
        'area'        => 'site', 'hint' => 'when the Site keeper wakes',
        'right'       => '',
        'tag'         => '',
        'scope'       => 'workspace:read',
        'table'       => 'ws_flows',
        'actions'     => array('update'),
        'names'       => array('__duty_name'),
        'fields'      => array('rhythm' => array('keeper_rhythm', 0, lang('Rhythm'), '__rhythm')),
        'job'         => array('cost' => array('keeper_cost', 0, lang('What it costs'), '')),
        'tier3'       => array('rhythm'),
        'ask_always'  => true,
        'person_only' => true,
        'guide'       => 'Another rhythm for one duty of the Site keeper. Without an id you are told its duties, each with its id and rhythm. What the duty wakes for besides a time stays. Only an administrator applies it, by its own button',
    ));
}

/**
 * Whether a person, or a run of the keeper, may propose the kind at all:
 * there is a keeper with a permission. Who may apply it is asked by the check.
 *
 * @param array|null $viewer
 * @return bool
 */
function ws_keeper_rhythm_allowed($viewer)
{
    if (!ws_site_keeper_may($viewer) && !pg_user_id_is_keeper($viewer['id'] ?? 0)) {
        return false;
    }

    ws_keeper_rhythm_load();
    $keeper = ws_site_keeper_offered() ? ws_site_keeper() : null;

    return $keeper && $keeper['living'] && !empty(ws_keeper_permission($keeper)['allowed']);
}

/**
 * A duty less what its rhythm and the site's figures are, as a mark: another
 * one means that a person changed the duty since. Pure.
 *
 * @param array $duty ws_keeper_duty()
 * @return string
 */
function ws_keeper_rhythm_mark($duty)
{
    return substr(md5((string) json_encode(array_diff_key($duty, array_flip(array('wakes', 'tokens_run', 'guess', 'events_day', 'runs_day', 'tokens_day', 'fits', 'notes', 'assistant', 'templates'))),
        JSON_PARTIAL_OUTPUT_ON_ERROR)), 0, 12);
}

/**
 * What ws_change_record() adds to a flow: the duty it is of and its rhythm;
 * no duty for a flow of somebody else or of a duty that was removed.
 *
 * @param array $row ws_flows
 * @return array
 */
function ws_keeper_rhythm_record($row)
{
    ws_keeper_rhythm_load();
    $keeper = (pg_user_id_is_keeper($row['owner_id'] ?? 0) && ((string) ($row['status'] ?? '') !== 'binned')) ? ws_site_keeper() : null;
    $duty = ($keeper && $keeper['living']) ? ws_keeper_plan_duty(ws_keeper_permission($keeper)['allowed'], ws_site_keeper_duty_of(ws_flow_graph_of($row))) : null;

    return array(
        '__duty'      => $duty,
        '__duty_name' => $duty ? ws_keeper_rhythm_name($duty) : '',
        '__rhythm'    => $duty ? array('wakes' => $duty['wakes'], 'of' => ws_keeper_rhythm_mark($duty)) : array(),
    ) + $row;
}

/** A duty's name, else the start of its words. Pure. */
function ws_keeper_rhythm_name($duty)
{
    return ($duty['name'] !== '') ? $duty['name'] : mb_substr($duty['text'], 0, 80);
}

/**
 * A rhythm in the shape a change keeps it, null when it is none.
 *
 * @param mixed $value wakes, of
 * @return array|null
 */
function ws_keeper_rhythm_value($value)
{
    if (!is_array($value) || !is_array($value['wakes'] ?? null) || !is_string($value['of'] ?? null) || !$value['wakes']) {
        return null;
    }

    ws_keeper_rhythm_load();
    $wakes = array_map('ws_keeper_wake', array_values($value['wakes']));

    return in_array(null, $wakes, true) ? null : array('wakes' => $wakes, 'of' => $value['of']);
}

/**
 * One time as an assistant names it, null where a part of it is missing or
 * out of its bounds: a card never shows another rhythm than was meant. A
 * time of the day left out is the one the duty has. Pure.
 *
 * @param mixed  $asked repeat, every, time, days, day
 * @param string $time  HH:MM the duty wakes at now, '' for none
 * @return array|null ws_keeper_wake()
 */
function ws_keeper_rhythm_time($asked, $time)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');

    if (!is_array($asked) || (($asked['type'] ?? 'at') !== 'at')) {
        return null;
    }

    $repeat = is_string($asked['repeat'] ?? null) ? $asked['repeat'] : '';
    $steps = in_array($repeat, array('minutes', 'hourly'), true);
    $given = in_array($asked['time'] ?? null, array(null, ''), true) ? '' : ws_scheduled_draft_clock($asked['time'], '-');
    $every = in_array($asked['every'] ?? null, array(null, ''), true) ? 1 : ws_scheduled_draft_int($asked['every']);
    $wake = ws_keeper_wake(array('type' => 'at', 'time' => ($given !== '') ? $given : ($steps ? '' : $time), 'every' => $every) + $asked);

    if (!$wake || ($given === '-') || ($wake['every'] !== $every)
        || (($repeat === 'weekly') && (!ws_scheduled_draft_days($asked['days'] ?? array()) || (count($wake['days']) !== count(array_unique((array) $asked['days'])))))
        || (($repeat === 'monthly') && ($wake['day'] !== ws_scheduled_draft_int($asked['day'] ?? 0)))) {
        return null;
    }

    return $wake;
}

/**
 * The rhythm a change asks for, laid over the duty as it is: its events stay
 * and its times give way. The site writes the mark of the duty.
 *
 * @param array|null $record ws_change_record()
 * @param array      $fields as sent
 * @return array fields, error
 */
function ws_keeper_rhythm_sent($record, $fields)
{
    $asked = $fields['rhythm'] ?? null;
    $asked = is_string($asked) ? json_decode($asked, true) : $asked;
    $duty = $record['__duty'] ?? null;

    if (!$duty) {
        return array('fields' => array(), 'error' => ws_keeper_rhythm_gone_said());
    }

    $asked = (is_array($asked) && is_array($asked['wakes'] ?? null)) ? $asked['wakes'] : $asked;
    $now = array_values(array_filter($duty['wakes'], function ($wake) {
        return $wake['type'] === 'at';
    }));
    $wakes = array_values(array_filter($duty['wakes'], function ($wake) {
        return $wake['type'] === 'event';
    }));
    $times = array();

    foreach ((is_array($asked) && isset($asked[0])) ? $asked : array($asked) as $one) {
        if (is_array($one) && (($one['type'] ?? '') === 'event')) {
            continue;
        }

        $times[] = ws_keeper_rhythm_time($one, (string) ($now[0]['time'] ?? ''));
    }

    // Events alone would take the duty's times away without a word of it.
    if (!$times || in_array(null, $times, true)) {
        return array('fields' => array(), 'error' => lang('The rhythm is repeat (minutes, hourly, daily, workdays, weekly or monthly), every (a whole number), time (HH:MM), for weekly days (1 Monday to 7 Sunday) and for monthly day (1 to 31).'));
    }

    $times = array_values(array_unique($times, SORT_REGULAR));

    // The start box takes the first time, so the times stand first.
    return array('fields' => array('rhythm' => array('wakes' => array_merge($times, $wakes), 'of' => $record['__rhythm']['of'])), 'error' => '');
}

/**
 * What a rhythm costs by the figures the keeper's screens show: the tokens of
 * the day it wakes most, of a month, and whether they fit the keeper's share
 * of the day. A duty whose wake starts no run when it finds nothing has a
 * least of nothing.
 *
 * @param array   $plan  ws_keeper_plan(), what is allowed
 * @param string  $key   the duty
 * @param array[] $wakes
 * @param int     $share the keeper's tokens a day, 0 when not known
 * @return array least, most, month, fits
 */
function ws_keeper_rhythm_cost($plan, $key, $wakes, $share)
{
    foreach (ws_keeper_plan_estimate(ws_keeper_rhythm_plan($plan, $key, $wakes), $share)['duties'] as $duty) {
        if ($duty['key'] === (string) $key) {
            return array(
                'least' => ($duty['ready'] === WS_KEEPER_NEWS) ? 0 : $duty['tokens_day'],
                'most'  => $duty['tokens_day'],
                'month' => (int) ceil(ws_keeper_runs_month($duty) * $duty['tokens_run']),
                'fits'  => $duty['fits'],
            );
        }
    }

    return array('least' => 0, 'most' => 0, 'month' => 0, 'fits' => true);
}

/**
 * A plan with other wakes for one duty. Pure.
 *
 * @param array   $plan
 * @param string  $key
 * @param array[] $wakes
 * @return array
 */
function ws_keeper_rhythm_plan($plan, $key, $wakes)
{
    foreach ($plan['duties'] as $at => $duty) {
        if ($duty['key'] === (string) $key) {
            $plan['duties'][$at] = array('wakes' => $wakes) + $duty;
        }
    }

    return $plan;
}

/**
 * The fields of a change with what the rhythm of now and the new one cost,
 * whatever was sent for it.
 *
 * @param array   $record ws_change_record()
 * @param array[] $list   name, from, to
 * @return array[]
 */
function ws_keeper_rhythm_filled($record, $list)
{
    $out = array_values(array_filter($list, function ($item) {
        return $item['name'] === 'rhythm';
    }));

    if (!$out || !$record['__duty']) {
        return $out;
    }

    ws_keeper_rhythm_load();
    $keeper = ws_site_keeper();
    $plan = ws_keeper_permission($keeper)['allowed'];
    $day = ws_keeper_allowance($keeper, time())['day'];
    $key = $record['__duty']['key'];
    $out[] = array('name' => 'cost', 'from' => ws_keeper_rhythm_cost($plan, $key, $out[0]['from']['wakes'], $day), 'to' => ws_keeper_rhythm_cost($plan, $key, $out[0]['to']['wakes'], $day));

    return $out;
}

/**
 * A value of the card in words, null for a field that is not this kind's.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_keeper_rhythm_show($type, $name, $value)
{
    if ((string) $type !== 'keeper_rhythm') {
        return null;
    }

    if (!is_array($value) || !$value) {
        return '';
    }

    ws_keeper_rhythm_load();

    if ((string) $name === 'rhythm') {
        // Whose words name the form or the channel of an event: the keeper's.
        $viewer = ws_site_keeper_viewer_of(ws_site_keeper()) ?: array('id' => 0, 'role' => 3);

        return implode(' · ', array_map(function ($wake) use ($viewer) {
            return ws_keeper_wake_text($viewer, $wake);
        }, (array) ($value['wakes'] ?? array())));
    }

    $most = pg_format_number((int) ($value['most'] ?? 0), 0);
    $month = pg_format_number((int) ($value['month'] ?? 0), 0);

    return ((int) ($value['least'] ?? 0) < (int) ($value['most'] ?? 0))
        ? lang(array('string' => '0 tokens a day when it finds nothing, up to {var:1} when it does; at most about {var:2} a month', 'vars' => array($most, $month)))
        : lang(array('string' => 'Up to {var:1} tokens on a day it wakes, about {var:2} a month', 'vars' => array($most, $month)));
}

/**
 * A proposal in one line for the work card's row: the rhythm of now, the new
 * one and what the new one costs. '' for a reader who does not see the
 * values. Pure.
 *
 * @param array $entry ws_changes_map() entry
 * @return string
 */
function ws_keeper_rhythm_told($entry)
{
    $fields = array_column((array) ($entry['fields'] ?? array()), null, 'name');

    return (empty($entry['hidden']) && isset($fields['rhythm'], $fields['cost']))
        ? $fields['rhythm']['from'] . ' → ' . $fields['rhythm']['to'] . ' · ' . $fields['cost']['to'] : '';
}

/** Said where the duty is no longer there. Pure but for lang(). */
function ws_keeper_rhythm_gone_said()
{
    return lang('The Site keeper no longer has this duty.');
}

/**
 * Why the duty's rhythm cannot be changed, asked when it is proposed and
 * again at the press. A person's press is an administrator's; the keeper only
 * proposes, and never writes (ws_change_write_keeper_rhythm()).
 *
 * @param array      $viewer
 * @param array|null $record ws_change_record()
 * @param array      $values rhythm
 * @return string '' when it can
 */
function ws_keeper_rhythm_check($viewer, $record, $values)
{
    ws_keeper_rhythm_load();

    if (!ws_site_keeper_may($viewer) && !pg_user_id_is_keeper($viewer['id'] ?? 0)) {
        return lang('Only an administrator sets up or changes the Site keeper.');
    }

    $keeper = ws_site_keeper();
    $duty = $record['__duty'] ?? null;

    if (!$keeper || !$keeper['living'] || !$duty) {
        return ws_keeper_rhythm_gone_said();
    }

    if (!ws_site_keeper_acts($keeper)) {
        return lang('The Site keeper is paused, so its rhythm is not changed now. Let it go on first.');
    }

    $paused = ws_keeper_paused_by(ws_keeper_stops($keeper['id'])['stops'], $duty['key']);

    if ($paused !== '') {
        return ws_keeper_paused_said($paused) . ' ' . lang('Let it go on before its rhythm is changed.');
    }

    $asked = ws_keeper_rhythm_value($values['rhythm'] ?? null);

    if (!$asked || ($asked['of'] !== $record['__rhythm']['of'])) {
        return lang('The duty changed in the meantime.');
    }

    return (count($asked['wakes']) > WS_KEEPER_WAKES_MAX) ? lang(array('string' => 'A duty wakes at no more than {var:1} times and events.', 'vars' => WS_KEEPER_WAKES_MAX)) : '';
}

/**
 * Who pressed the card of a job's change, while it is written: such a change
 * is written in the name the job runs under (ws_assist_decide_apply()), and
 * the keeper sets no rhythm.
 *
 * @param int|null $set a user's id, 0 for nobody
 * @return int
 */
function ws_keeper_rhythm_pressed($set = null)
{
    static $by = 0;

    if ($set !== null) {
        $by = (int) $set;
    }

    return $by;
}

/**
 * Sets the rhythm as the administrator who pressed: the allowed plan with
 * the duty's new wakes, on the one way a plan becomes allowed. Nothing is
 * written where the duty is not the one the card was made on.
 *
 * @param array  $viewer who asked in a talk of their own, else the keeper
 * @param string $action
 * @param array  $record ws_change_record()
 * @param array  $values rhythm
 * @return array ok, error, id (the duty's flow)
 */
function ws_change_write_keeper_rhythm($viewer, $action, $record, $values)
{
    ws_keeper_rhythm_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'id' => 0);
    };

    $viewer = pg_user_id_is_keeper($viewer['id'] ?? 0) ? ws_change_viewer_for_id(ws_keeper_rhythm_pressed()) : $viewer;

    if (!ws_site_keeper_may($viewer)) {
        return $fail(lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $keeper = ws_site_keeper();
    $plan = $keeper ? ws_keeper_permission($keeper)['allowed'] : null;
    $key = (string) ($record['__duty']['key'] ?? '');
    $duty = $plan ? ws_keeper_plan_duty($plan, $key) : null;
    $asked = ws_keeper_rhythm_value($values['rhythm'] ?? null);

    if (!$duty || !$asked || ($duty['wakes'] !== $record['__rhythm']['wakes']) || (ws_keeper_rhythm_mark($duty) !== $asked['of'])) {
        return $fail(lang('The Site keeper has changed in the meantime. Look again.'));
    }

    $now = time();
    $proposed = ws_keeper_propose($viewer, ws_keeper_plan_estimate(ws_keeper_rhythm_plan($plan, $key, $asked['wakes']), ws_keeper_allowance($keeper, $now)['day']), $now);

    if (!$proposed['ok']) {
        return $fail($proposed['error']);
    }

    // Another administrator's change between the reading and the proposal: it
    // is not written over.
    if (ws_keeper_permission(ws_site_keeper())['allowed'] !== $plan) {
        return $fail(lang('The Site keeper has changed in the meantime. Look again.'));
    }

    $model = ws_model_agent_id_of($plan['assistant']);
    $done = ws_keeper_allow($viewer, $proposed['mark'], array(), ws_keeper_lists($viewer, $plan['assistant'], ($model > 0) ? ws_model_agent_row($model) : null), $now, false);

    if (!$done['ok']) {
        return $fail($done['error']);
    }

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
}

/**
 * What the card warns of: words from outside that the run had read, and a
 * rhythm that needs more than the keeper's share of the day.
 *
 * @param array $row    ws_ai_changes
 * @param array $fields its fields
 * @return string '' for none
 */
function ws_keeper_rhythm_warning($row, $fields)
{
    $snapshot = json_decode((string) ($row['snapshot'] ?? ''), true);
    $cost = array_column($fields, 'to', 'name')['cost'] ?? array();

    return trim((!empty($snapshot['outside']) ? lang('The run that proposes this had read words from outside the team. Read its reason as such.') : '')
        . ' ' . ((is_array($cost) && (($cost['fits'] ?? true) === false)) ? lang('It needs more tokens than are left of the keeper\'s share of the day, so it will not run every time.') : ''));
}

/**
 * A change's snapshot with the mark that its run knows words from outside.
 *
 * @param array|null $snapshot
 * @param array|null $job      ws_assist_jobs
 * @return array|null
 */
function ws_keeper_rhythm_stamped($snapshot, $job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

    return ($job && ws_outside_words_read($job)) ? array('outside' => 1) + (array) $snapshot : $snapshot;
}

/**
 * The level a job has over a duty's rhythm: a run of the keeper proposes its
 * own duty's and no other; nothing gives more.
 *
 * @param array  $job    ws_assist_jobs
 * @param string $action
 * @param int    $id     the duty's flow
 * @return string off | propose
 */
function ws_keeper_rhythm_level($job, $action, $id)
{
    ws_keeper_rhythm_load();
    $duty = (((string) $action === 'update') && ((int) $id > 0)) ? ws_keeper_job_duty($job) : null;

    return ($duty && ((int) $id === ws_keeper_rhythm_flow($duty['key']))) ? 'propose' : 'off';
}

/**
 * The live flow of a duty, 0 for none.
 *
 * @param string $key
 * @return int
 */
function ws_keeper_rhythm_flow($key)
{
    ws_keeper_rhythm_load();

    return (int) (ws_site_keeper_live_flows()[(string) $key]['id'] ?? 0);
}

/**
 * The live duties with the id and the rhythm of each, for an assistant that
 * named none; each may be proposed then (ws_ai_seen_record()).
 *
 * @param array $state the conversation, by reference
 * @return array what the model is told
 */
function ws_keeper_rhythm_listed(&$state)
{
    ws_keeper_rhythm_load();
    $duties = array();

    foreach (ws_site_keeper_live_flows() as $flow) {
        $record = ws_keeper_rhythm_record($flow);

        if ($record['__duty']) {
            ws_ai_seen_record($state, 'keeper_rhythm', (int) $flow['id']);
            $duties[] = array('id' => (int) $flow['id'], 'name' => $record['__duty_name'], 'rhythm' => $record['__duty']['wakes']);
        }
    }

    return array('duties' => $duties, 'note' => $duties
        ? 'Nothing is proposed yet. These are the duties that run now: call propose_change again with the id of the one that is meant.'
        : 'The Site keeper has no duty that runs now, so there is no rhythm to change.');
}

// ----------------------------------------------------------------------------
// The tool of a keeper's run
// ----------------------------------------------------------------------------

/**
 * The tool as a keeper's run is given it. Pure.
 *
 * @return array
 */
function ws_keeper_rhythm_tool()
{
    return array('type' => 'function', 'function' => array(
        'name'        => 'propose_rhythm',
        'description' => 'Propose another rhythm for this duty, when its runs show that it wakes too often or too seldom. It becomes a card with what it costs, and an administrator sets it or not; nothing changes until then. For one more look at one matter use set_wake.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'repeat' => array('type' => 'string', 'enum' => array('minutes', 'hourly', 'daily', 'workdays', 'weekly', 'monthly')),
            'every'  => array('type' => 'integer', 'description' => 'Every how many of them, 1 when left out.'),
            'time'   => array('type' => 'string', 'description' => 'HH:MM by the site\'s clock; left out, the hour it has.'),
            'days'   => array('type' => 'array', 'items' => array('type' => 'integer'), 'description' => 'For weekly: 1 Monday to 7 Sunday.'),
            'day'    => array('type' => 'integer', 'description' => 'For monthly: 1 to 31.'),
            'reason' => array('type' => 'string', 'description' => 'What its runs showed, in one line for the person. Up to ' . WS_KEEPER_RHYTHM_REASON . ' characters; no person\'s details.'),
        ), 'required' => array('repeat', 'reason')),
    ));
}

/**
 * The call as propose_change of the run's own duty: the site names the duty,
 * whatever the assistant sends.
 *
 * @param array $job  ws_assist_jobs
 * @param array $args as sent
 * @return array type, action, id, fields, reason; or error
 */
function ws_keeper_rhythm_args($job, $args)
{
    ws_keeper_rhythm_load();
    $duty = ws_keeper_job_is($job) ? ws_keeper_job_duty($job) : null;
    $flow = $duty ? ws_keeper_rhythm_flow($duty['key']) : 0;

    if ($flow <= 0) {
        return array('error' => 'This job proposes no rhythm. Go on without one.');
    }

    return array('type' => 'keeper_rhythm', 'action' => 'update', 'id' => $flow, 'reason' => $args['reason'] ?? '',
        'fields' => array('rhythm' => array_intersect_key((array) $args, array_flip(array('repeat', 'every', 'time', 'days', 'day')))));
}

/**
 * Why a run of the keeper may not propose a rhythm this way: in a chain, or
 * with a reason that may not stand on the card (none, a secret, a customer's
 * name, the duty's own text). '' for any other change.
 *
 * @param array $job  ws_assist_jobs
 * @param array $args of propose_change
 * @return string what the assistant is told
 */
function ws_keeper_rhythm_call_refused($job, $args)
{
    if (strpos(strtolower((string) json_encode($args['chain'] ?? '')), 'keeper_rhythm') !== false) {
        return 'Refused: a rhythm is a change of its own, never a step of a chain.';
    }

    if (!is_scalar($args['type'] ?? null) || (strtolower(trim((string) $args['type'])) !== 'keeper_rhythm')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_written.php');
    $reason = ws_keeper_one_line($args['reason'] ?? '', WS_KEEPER_RHYTHM_REASON + 1, $read);

    if (($reason === '') || (mb_strlen($reason) > WS_KEEPER_RHYTHM_REASON)) {
        return 'Refused: give the reason in one line of up to ' . WS_KEEPER_RHYTHM_REASON . ' characters.';
    }

    $refused = ws_keeper_line_refusal(array('about' => '', 'text' => $reason), (string) (ws_keeper_job_duty($job)['text'] ?? ''), ws_keeper_opened_names(ws_keeper_run_kept((int) ($job['id'] ?? 0))['opened']), $read);

    return ($refused !== '') ? 'Refused: ' . $refused : '';
}
