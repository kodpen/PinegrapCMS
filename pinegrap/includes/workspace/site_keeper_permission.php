<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's permission, kept in its row
 * (ws_site_keepers.permission) as one JSON: what is allowed (a plan of
 * site_keeper_plan.php), what is proposed and waits for a person, and the
 * history of what was allowed and taken away. A plan becomes allowed on one
 * way alone: an administrator allows the proposal they were shown, named by
 * its mark (ws_keeper_permission_allow()), and it keeps who allowed which part. What only takes rights away needs
 * no permission and is written at once. Nothing the keeper does writes here.
 *
 * A caller loads bootstrap.php, site_keeper.php, site_keeper_plan.php and
 * this file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The shape of the stored text; one of another version allows nothing. */
define('WS_KEEPER_PERMISSION_VERSION', 1);

/** How long a proposal waits to be allowed. */
define('WS_KEEPER_PROPOSAL_SECONDS', 86400);

/** How long a new keeper only tries, when the person leaves that on. */
define('WS_KEEPER_TRIAL_SECONDS', 7 * 86400);

/** Entries the history keeps, the newest, and lines of one entry. */
define('WS_KEEPER_HISTORY_MAX', 200);
define('WS_KEEPER_HISTORY_LINES', 100);

/**
 * The permission as the row keeps it, read through the plan's own reader.
 * rev counts the writes, so that a write knows the text it was read from.
 * Pure.
 *
 * @param array|null $keeper ws_site_keeper()
 * @return array rev, allowed (ws_keeper_plan() or null), proposed (plan,
 *               mark, base, by, at; or null), given (who allowed which
 *               part, ws_keeper_permission_given()), trial_until (0 for
 *               no trial week), alone (whether the yes was given while the
 *               keeper acts by itself), history (at, by, code, lines)
 */
function ws_keeper_permission($keeper)
{
    $kept = is_array($keeper['permission'] ?? null) ? $keeper['permission'] : array();
    $out = array('rev' => max(0, (int) ($kept['rev'] ?? 0)), 'allowed' => null, 'proposed' => null, 'given' => array(), 'trial_until' => 0, 'alone' => false, 'history' => array());

    if ((int) ($kept['v'] ?? 0) !== WS_KEEPER_PERMISSION_VERSION) {
        return $out;
    }

    $out['trial_until'] = max(0, (int) ($kept['trial_until'] ?? 0));
    $out['alone'] = ($kept['alone'] ?? null) === true;
    $out['allowed'] = is_array($kept['allowed'] ?? null) ? ws_keeper_plan($kept['allowed']) : null;
    $proposed = is_array($kept['proposed'] ?? null) ? $kept['proposed'] : array();
    $plan = is_array($proposed['plan'] ?? null) ? ws_keeper_plan($proposed['plan']) : null;

    // A text that was changed by any other way than a proposal has not its mark.
    if ($plan && is_string($proposed['mark'] ?? null) && hash_equals(ws_keeper_mark($plan, (string) ($proposed['base'] ?? ''), (int) ($proposed['at'] ?? 0)), $proposed['mark'])) {
        $out['proposed'] = array('plan' => $plan, 'mark' => $proposed['mark'], 'base' => (string) $proposed['base'], 'by' => (int) ($proposed['by'] ?? 0), 'at' => (int) $proposed['at']);
    }

    foreach (is_array($kept['given'] ?? null) ? $kept['given'] : array() as $part => $person) {
        $out['given'][(string) $part] = (int) $person;
    }

    foreach (is_array($kept['history'] ?? null) ? $kept['history'] : array() as $entry) {
        if (is_array($entry) && is_string($entry['code'] ?? null)) {
            $out['history'][] = array('at' => (int) ($entry['at'] ?? 0), 'by' => (int) ($entry['by'] ?? 0), 'code' => $entry['code'], 'lines' => is_array($entry['lines'] ?? null) ? $entry['lines'] : array());
        }
    }

    return $out;
}

/**
 * The mark of a proposal: the plan, what it was proposed on and when. Pure.
 *
 * @param array  $plan ws_keeper_plan()
 * @param string $base ws_keeper_permission_base()
 * @param int    $at
 * @return string
 */
function ws_keeper_mark($plan, $base, $at)
{
    return hash('sha256', json_encode(array($plan, (string) $base, (int) $at), JSON_PARTIAL_OUTPUT_ON_ERROR));
}

/**
 * What a proposal stands on: the keeper, its assistant, its share and what
 * is allowed. A proposal whose ground moved is not allowed any more. Pure.
 *
 * @param array $keeper ws_site_keeper()
 * @return string
 */
function ws_keeper_permission_base($keeper)
{
    return hash('sha256', json_encode(array((int) $keeper['id'], (string) $keeper['assistant'], (int) $keeper['share'], ws_keeper_permission($keeper)['allowed']), JSON_PARTIAL_OUTPUT_ON_ERROR));
}

/**
 * A plan of some duties laid over the allowed one: a duty of the same key is
 * replaced, a new one comes after, the others stay as they are allowed. The
 * switch only a person turns on is never the plan's: it stands where it is on
 * for the same words and is off anywhere else. Pure.
 *
 * @param array|null $allowed ws_keeper_plan()
 * @param array      $plan    ws_keeper_plan() of the duties asked about
 * @return array ws_keeper_plan()
 */
function ws_keeper_plan_over($allowed, $plan)
{
    $duties = array();
    $unticked = ws_keeper_plan_unticked($allowed, $plan)['duties'];

    foreach (array_merge($allowed ? $allowed['duties'] : array(), $plan['duties']) as $duty) {
        $was = ws_keeper_plan_duty($allowed, $duty['key']);
        $asked = $duty['outside_texts'] || ($was && $was['outside_texts']);
        $duty['outside_texts'] = $was && $was['outside_texts'] && ($was['text'] === $duty['text']);

        if ($asked && !$duty['outside_texts']) {
            $duty['notes'][] = array('code' => 'person', 'about' => 'outside_texts');
        }

        // Who gives the right to publish hears of it at once; the summary is
        // theirs to choose afterwards. One whose switch waits for them is not
        // given yet (ws_keeper_permission_allow()).
        foreach (array('publish', 'after_web') as $key) {
            $duty['report'] = ($duty[$key] && (!$was || !$was[$key]) && empty($unticked[$duty['key']][$key])) ? 'at_once' : $duty['report'];
        }

        // A person's figure too, never the plan's.
        $duty['publish_day'] = $was ? $was['publish_day'] : 1;

        // Nor are the "Do not touch" lines a person took off.
        $duty['touch'] = ($was && ($was['text'] === $duty['text'])) ? $was['touch'] : array();

        // Nor is the tick of a connected service.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_services.php');
        $duty['services'] = ws_keeper_services_stay($was, $duty);

        // A key of digits alone is a number here and stays one key.
        $duties['k' . $duty['key']] = $duty;
    }

    return ws_keeper_plan(array('duties' => array_values($duties)) + $plan);
}

/**
 * A plan with rights taken out of it. It only takes: a level is lowered,
 * never raised, and what is not in the plan is not added. Pure.
 *
 * @param array $plan ws_keeper_plan()
 * @param mixed $off  duty key => true for the whole duty, or areas (key =>
 *                    the level it goes down to), and lists of what goes:
 *                    tier3, reads, web, alone (names), mcp (server ids), wakes (positions);
 *                    touch (lines put back);
 *                    publish, after_web, at_night, outside_texts and web_search as true; report_to a list of
 *                    addresses and report_channel true for the keeper's own
 * @return array ws_keeper_plan()
 */
function ws_keeper_plan_narrow($plan, $off)
{
    $off = is_array($off) ? $off : array();
    $plan['report_to'] = array_values(array_diff($plan['report_to'], ws_keeper_texts($off['report_to'] ?? null)));

    if (!empty($off['report_channel'])) {
        $plan['report_channel'] = 0;
    }

    $duties = array();

    foreach ($plan['duties'] as $duty) {
        $less = is_array($off['duties'] ?? null) ? ($off['duties'][$duty['key']] ?? null) : null;

        if ($less === true) {
            continue;
        }

        $less = is_array($less) ? $less : array();
        $was = $duty['tier3'];

        foreach (is_array($less['areas'] ?? null) ? $less['areas'] : array() as $area => $level) {
            if (isset($duty['areas'][$area])) {
                $duty['areas'][$area] = ws_assist_area_level_kept($area, ws_assist_level_min($duty['areas'][$area], is_string($level) ? $level : 'off'));
            }
        }

        foreach (array('tier3', 'reads', 'web', 'touch', 'services') as $key) {
            $duty[$key] = array_values(array_diff($duty[$key], ws_keeper_texts($less[$key] ?? null)));
        }

        // A source taken away takes its tick with it (ws_keeper_duty()).
        if (!empty($duty['pictures'])) {
            $duty['pictures'] = array_diff($duty['pictures'], ws_keeper_texts($less['pictures'] ?? null));
        }

        foreach (array('publish', 'after_web', 'at_night', 'outside_texts', 'web_search') as $key) {
            $duty[$key] = $duty[$key] && empty($less[$key]);
        }

        // One turned off without its name, as an older script sends it, takes them all.
        $gone = (($less['alone'] ?? null) === true) ? array_column($duty['alone'], 'name') : ws_keeper_texts($less['alone'] ?? null);
        $duty['alone'] = array_values(array_filter($duty['alone'], function ($entry) use ($gone) {
            return !in_array($entry['name'], $gone, true);
        }));

        $servers = ws_keeper_texts($less['mcp'] ?? null);
        $duty['mcp'] = array_values(array_filter($duty['mcp'], function ($server) use ($servers) {
            return !in_array((string) $server['id'], $servers, true);
        }));
        $duty['wakes'] = array_values(array_diff_key($duty['wakes'], array_flip(ws_keeper_texts($less['wakes'] ?? null))));

        // Which area a tier 3 name belongs to, for the names whose area no
        // longer changes anything.
        $names = array();

        foreach (array_merge($duty['tier3'], $was) as $name) {
            $parts = explode('.', $name);
            $names[$name] = array('area' => ws_assist_area_of($parts[0], $parts[1] ?? ''));
        }

        $duties[] = $duty['can'] ? ws_keeper_duty_settle(ws_keeper_duty($duty), $names) : $duty;
    }

    return ws_keeper_plan(array('duties' => $duties) + $plan);
}

/**
 * A plan with the switch only a person turns on turned on in these duties,
 * and the "Do not touch" lines taken off that the person named; no other
 * value of the plan is touched. Pure.
 *
 * @param array $plan ws_keeper_plan()
 * @param mixed $on   the duties' keys, and touch (duty key => lines)
 * @return array ws_keeper_plan()
 */
function ws_keeper_plan_switched($plan, $on)
{
    $touch = (is_array($on) && is_array($on['touch'] ?? null)) ? $on['touch'] : array();
    $services = (is_array($on) && is_array($on['services'] ?? null)) ? $on['services'] : array();
    $on = ws_keeper_texts($on);

    foreach ($plan['duties'] as $at => $duty) {
        if ($duty['can'] && in_array((string) $duty['key'], $on, true)) {
            $plan['duties'][$at]['outside_texts'] = true;
            $plan['duties'][$at]['notes'] = array_values(array_filter($duty['notes'], function ($note) {
                return ($note['code'] !== 'person') || ($note['about'] !== 'outside_texts');
            }));
        }

        if ($duty['can'] && isset($services[$duty['key']])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_services.php');
            $plan['duties'][$at]['services'] = ws_keeper_services(array_merge($duty['services'], ws_keeper_texts($services[$duty['key']])), $duty['mcp']);
        }

        if ($duty['can'] && isset($touch[$duty['key']])) {
            $plan['duties'][$at]['touch'] = ws_keeper_duty(array('touch' => array_merge($duty['touch'], ws_keeper_texts($touch[$duty['key']]))))['touch'];
        }
    }

    return $plan;
}

/**
 * A plan with the figures the person wrote beside its switches: how many a
 * duty publishes by itself in a day. One left out stays as it was, one that is
 * no number of 1 or more is 1. Pure.
 *
 * @param array $plan ws_keeper_plan()
 * @param mixed $off  as for ws_keeper_plan_narrow(); a duty's publish_day
 * @return array ws_keeper_plan()
 */
function ws_keeper_plan_figures($plan, $off)
{
    foreach ($plan['duties'] as $at => $duty) {
        $given = is_array($off['duties'] ?? null) ? ($off['duties'][$duty['key']] ?? null) : null;

        if (is_array($given) && isset($given['publish_day'])) {
            $plan['duties'][$at]['publish_day'] = ws_keeper_publish_day($given['publish_day']);
        }
    }

    return $plan;
}

/**
 * The texts and numbers of a list as texts, nothing else. Pure.
 *
 * @param mixed $list
 * @return string[]
 */
function ws_keeper_texts($list)
{
    return array_values(array_map('strval', array_filter(is_array($list) ? $list : array(), function ($value) {
        return is_string($value) || is_int($value);
    })));
}

/**
 * The permission with a plan proposed on it, in the place of the one that
 * waited. Nothing is allowed by it. Pure.
 *
 * @param array $keeper ws_site_keeper()
 * @param array $plan   ws_keeper_plan() of the duties asked about
 * @param int   $by
 * @param int   $now
 * @return array ws_keeper_permission()
 */
function ws_keeper_permission_propose($keeper, $plan, $by, $now)
{
    $permission = ws_keeper_permission($keeper);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');
    $plan = ws_keeper_plan_over($permission['allowed'], ws_keeper_page_carried($permission['allowed'], $plan));
    // The emergency steps are a person's, never the plan's: what is allowed stands.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');
    $plan = ws_keeper_emergency_put($plan, ws_keeper_emergency_of($permission['allowed']));
    $base = ws_keeper_permission_base($keeper);
    $permission['proposed'] = array('plan' => $plan, 'mark' => ws_keeper_mark($plan, $base, $now), 'base' => $base, 'by' => (int) $by, 'at' => (int) $now);

    return $permission;
}

/**
 * The proposal a mark names, as long as it may be allowed: the same one the
 * person was shown, less than a day old, on a ground that did not move. Pure.
 *
 * @param array  $keeper ws_site_keeper()
 * @param string $mark
 * @param int    $now
 * @return array|null
 */
function ws_keeper_proposal($keeper, $mark, $now)
{
    $proposed = ws_keeper_permission($keeper)['proposed'];

    if (!$proposed || !is_string($mark) || !hash_equals($proposed['mark'], $mark) || !hash_equals(ws_keeper_permission_base($keeper), $proposed['base'])) {
        return null;
    }

    $age = (int) $now - $proposed['at'];

    return (($age >= 0) && ($age < WS_KEEPER_PROPOSAL_SECONDS)) ? $proposed : null;
}

/**
 * The permission once a person allowed the proposal of this mark, less what
 * they turned off and what they do not hold: the one way a plan becomes
 * allowed. Null when the mark names no proposal that may be allowed. Pure.
 *
 * @param array  $keeper ws_site_keeper()
 * @param string $mark
 * @param mixed  $off    ws_keeper_plan_narrow()
 * @param array  $holder ws_keeper_holder() of the person
 * @param int    $by
 * @param int    $now
 * @param mixed  $on     ws_keeper_plan_switched()
 * @return array|null ws_keeper_permission()
 */
function ws_keeper_permission_allow($keeper, $mark, $off, $holder, $by, $now, $on = array())
{
    $proposed = ws_keeper_proposal($keeper, $mark, $now);

    if (!$proposed || ((int) $by <= 0)) {
        return null;
    }

    $permission = ws_keeper_permission($keeper);
    $before = $permission['allowed'];
    $permission['allowed'] = ws_keeper_plan_cut_new($before, ws_keeper_plan_figures(ws_keeper_plan_switched(ws_keeper_plan_narrow($proposed['plan'], $off), $on), $off), $holder);

    // What is put back is narrowed again to what the person may allow. A wake
    // is named by its place in the plan shown and says nothing about another.
    foreach (is_array($off['duties'] ?? null) ? $off['duties'] : array() as $key => $less) {
        $off['duties'][$key] = is_array($less) ? array_diff_key($less, array('wakes' => 1)) : $less;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');
    $permission['allowed'] = ws_keeper_emergency_chosen(ws_keeper_plan_narrow($permission['allowed'], $off), $off, $on);

    // A right to publish whose switch stood off and was turned on here.
    foreach (ws_keeper_plan_unticked($before, $proposed['plan'])['duties'] as $key => $new) {
        foreach ($permission['allowed']['duties'] as $at => $duty) {
            if (((string) $duty['key'] === (string) $key) && ((!empty($new['publish']) && $duty['publish']) || (!empty($new['after_web']) && $duty['after_web']))) {
                $permission['allowed']['duties'][$at]['report'] = 'at_once';
            }
        }
    }

    $permission['proposed'] = null;

    return ws_keeper_permission_told($permission, $before, 'allowed', $by, $now);
}

/**
 * The permission with rights taken out of what is allowed. A proposal that
 * waited stood on what was allowed before and goes. Null when nothing is
 * allowed or nothing would change. Pure.
 *
 * @param array $keeper ws_site_keeper()
 * @param mixed $off    ws_keeper_plan_narrow()
 * @param int   $by
 * @param int   $now
 * @return array|null ws_keeper_permission()
 */
function ws_keeper_permission_narrow($keeper, $off, $by, $now)
{
    $permission = ws_keeper_permission($keeper);
    $before = $permission['allowed'];
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');
    $after = $before ? ws_keeper_emergency_chosen(ws_keeper_plan_narrow($before, $off), $off) : null;

    if (!$after || ($after === $before)) {
        return null;
    }

    $permission['allowed'] = $after;
    $permission['proposed'] = null;

    return ws_keeper_permission_told($permission, $before, 'narrowed', $by, $now);
}

/**
 * Who allowed which part of what is allowed: a part that was new is the
 * person's who allowed it now, one that stood keeps its name, and one that
 * is gone has none. Pure.
 *
 * @param array      $given  the parts before
 * @param array|null $before what was allowed
 * @param array      $after  what is allowed now
 * @param int        $by
 * @return array part (duty key|code|about, the key empty for the keeper's own) => user id
 */
function ws_keeper_permission_given($given, $before, $after, $by)
{
    $part = function ($item) {
        return $item['key'] . '|' . $item['code'] . '|' . (is_array($item['about']) ? json_encode($item['about']) : $item['about']);
    };
    $new = array();

    foreach (ws_keeper_plan_difference($before, $after) as $item) {
        $new[$part($item)] = true;
        $new[$item['key'] . '|' . $item['code']] = true;

        // An area is one part, its level and what it is narrowed to.
        if ($item['code'] === 'scope') {
            $new[$part(array('code' => 'level') + $item)] = true;
        }
    }

    // Every part there is: what the whole plan asks for beside one whose
    // duties hold their words alone.
    $bare = array('report_to' => array(), 'report_channel' => 0, 'assistant' => '', 'emergency' => array()) + $after;

    foreach ($bare['duties'] as $at => $duty) {
        $bare['duties'][$at] = ws_keeper_duty(array('key' => $duty['key'], 'text' => '', 'can' => true));
    }

    $out = array();

    foreach (ws_keeper_plan_difference($bare, $after) as $item) {
        $key = $item['key'];
        $name = $part($item);
        // Changed words make the whole duty this person's.
        $mine = isset($new[$name]) || (($key !== '') && (isset($new[$key . '|duty']) || isset($new[$key . '|text'])));
        $out[$name] = $mine ? (int) $by : (int) ($given[$name] ?? ($given[$key . '|text|'] ?? $by));
    }

    return $out;
}

/**
 * The permission with a line in its history: who, when, what came and what
 * went, as codes. Pure.
 *
 * @param array      $permission ws_keeper_permission() with the new allowed
 * @param array|null $before     what was allowed
 * @param string     $code       allowed | narrowed
 * @param int        $by
 * @param int        $now
 * @return array ws_keeper_permission()
 */
function ws_keeper_permission_told($permission, $before, $code, $by, $now)
{
    $permission['given'] = ws_keeper_permission_given($permission['given'], $before, $permission['allowed'], $by);
    $lines = array();
    $sides = array('came' => ws_keeper_plan_difference($before, $permission['allowed']), 'went' => $before ? ws_keeper_plan_difference($permission['allowed'], $before) : array());

    foreach ($sides as $side => $items) {
        foreach ($items as $item) {
            // A changed text is said once.
            if (($side === 'came') || ($item['code'] !== 'text')) {
                $lines[] = array('side' => $side) + $item;
            }
        }
    }

    $permission['history'][] = array('at' => (int) $now, 'by' => (int) $by, 'code' => (string) $code, 'lines' => array_slice($lines, 0, WS_KEEPER_HISTORY_LINES));
    $permission['history'] = array_slice($permission['history'], -WS_KEEPER_HISTORY_MAX);

    return $permission;
}

/**
 * Writes a permission into the row it was read from, and nothing when the
 * row has changed since: another person's write, a pause, its end.
 *
 * @param array $keeper     ws_site_keeper()
 * @param array $permission ws_keeper_permission()
 * @param array $more       columns written with it: assistant, allowed_by,
 *                          allowed_at
 * @param array|null $report the report's keys that change with it; the others
 *                          are another writer's and stay
 * @param int   $by
 * @param int   $now
 * @param bool  $within the caller's transaction is open: none is begun or
 *                      ended here, as a START TRANSACTION would commit it
 * @return bool
 */
function ws_keeper_permission_write($keeper, $permission, $more, $by, $now, $report = null, $within = false)
{
    $before = ws_keeper_permission($keeper)['rev'];
    $text = json_encode(array('v' => WS_KEEPER_PERMISSION_VERSION, 'rev' => $before + 1) + $permission, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (!is_string($text)) {
        return false;
    }

    $set = array('permission' => $text, 'updated_by' => (int) $by, 'updated_at' => (int) $now) + array_intersect_key($more, array('assistant' => 1, 'allowed_by' => 1, 'allowed_at' => 1));

    if ($report !== null) {
        $row = db_item("SELECT report FROM ws_site_keepers WHERE id = '" . (int) $keeper['id'] . "'");
        $stood = is_array($row) ? (string) $row['report'] : '';
        $kept = json_decode($stood, true);
        $kept = is_array($kept) ? $kept : array();

        if (isset($report['to'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_readers.php');
            $report['whose'] = ws_keeper_readers_whose($report['to'], $kept);
        }

        $set['report'] = json_encode($report + $kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    $names = implode(' = ?, ', array_keys($set)) . ' = ?';
    $read = ($before > 0) ? array("permission LIKE ?", array('{"v":' . WS_KEEPER_PERMISSION_VERSION . ',"rev":' . $before . ',%')) : array("COALESCE(permission, '') = ''", array());

    if ($report !== null) {
        $read = array($read[0] . " AND COALESCE(report, '') = ?", array_merge($read[1], array($stood)));
    }

    // The waiting wakes of a duty that is no longer allowed go with it.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');

    if (!$within) {
        db("START TRANSACTION");
    }

    $written = db_q("UPDATE ws_site_keepers SET " . $names . " WHERE id = ? AND living = 1 AND state = ? AND assistant = ? AND share = ? AND " . $read[0],
        array_merge(array_values($set), array($keeper['id'], $keeper['state'], $keeper['assistant'], $keeper['share']), $read[1]))
        && ((int) mysqli_affected_rows(db::$con) === 1);

    if ($written) {
        ws_site_keeper_wakes_drop($keeper['id'], array_column(array_filter((array) ($permission['allowed']['duties'] ?? array()), function ($duty) {
            return !empty($duty['can']);
        }), 'key'), $by, $now);
    }

    if (!$within) {
        db($written ? "COMMIT" : "ROLLBACK");
    }

    return $written;
}

/**
 * The living keeper for a person who changes its permission, or why not.
 *
 * @param array|null $viewer
 * @return array keeper, error
 */
function ws_keeper_permission_open($viewer)
{
    $keeper = ws_site_keeper_may($viewer) ? ws_site_keeper() : null;

    if (!ws_site_keeper_may($viewer)) {
        return array('keeper' => null, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    return ($keeper && $keeper['living']) ? array('keeper' => $keeper, 'error' => '') : array('keeper' => null, 'error' => lang('This site has no Site keeper.'));
}

/**
 * Keeps the keeper's plan as a proposal and says what it asks for.
 *
 * @param array|null $viewer
 * @param array      $plan   ws_keeper_ask()'s
 * @param int        $now
 * @param bool       $within ws_keeper_permission_write()
 * @return array ok, error, mark, plan (whole), asks (ws_keeper_plan_difference())
 */
function ws_keeper_propose($viewer, $plan, $now, $within = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');

    $open = ws_keeper_permission_open($viewer);
    $plan = ws_keeper_plan($plan);
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'mark' => '', 'plan' => null, 'asks' => array());
    };

    if (!$open['keeper'] || !$plan || !ws_site_keeper_offered()) {
        return $fail(($open['error'] !== '') ? $open['error'] : lang('The Site keeper is not open on this site yet.'));
    }

    $permission = ws_keeper_permission_propose($open['keeper'], $plan, (int) $viewer['id'], $now);

    if (!ws_keeper_permission_write($open['keeper'], $permission, array(), (int) $viewer['id'], $now, null, $within)) {
        return $fail(lang('The Site keeper has changed in the meantime. Look again.'));
    }

    return array('ok' => true, 'error' => '', 'mark' => $permission['proposed']['mark'], 'plan' => $permission['proposed']['plan'], 'asks' => ws_keeper_plan_difference($permission['allowed'], $permission['proposed']['plan']));
}

/**
 * Brings the duties' flows into line with the permission just written.
 *
 * @param int $now
 * @return array duty key => why it does not start, for those that do not
 */
function ws_keeper_duties_follow($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
    $synced = ws_site_keeper_duties_sync((int) $now);

    return array_filter((array) ($synced['duties'] ?? array()), 'strlen');
}

/**
 * "Allow and start": the person allows the proposal they were shown.
 *
 * @param array|null $viewer
 * @param string     $mark  ws_keeper_propose()'s
 * @param mixed      $off   ws_keeper_plan_narrow()
 * @param array      $lists ws_keeper_lists() of this person and the plan's assistant
 * @param int        $now
 * @param bool       $trial "Try for a week first", asked at the first permission alone
 * @param mixed      $on    the duties whose ws_keeper_person_switch() the person turned on
 * @param bool       $whole the person was shown the whole plan and that it works by itself: their yes covers the work by itself of every duty.
 *                          Without it `alone` stays as it stood
 * @return array ok, error, stopped (allowed, but it does not start: duty key => why)
 */
function ws_keeper_allow($viewer, $mark, $off, $lists, $now, $trial = true, $on = array(), $whole = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    $open = ws_keeper_permission_open($viewer);

    if (!$open['keeper'] || !ws_site_keeper_offered()) {
        return array('ok' => false, 'error' => ($open['error'] !== '') ? $open['error'] : lang('The Site keeper is not open on this site yet.'));
    }

    $keeper = $open['keeper'];
    $proposed = ws_keeper_proposal($keeper, $mark, $now);

    // Who runs and where it reports are asked again as it is allowed: a test
    // may have ended and a guest come in since the plan was made.
    if ($proposed) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_channel.php');

        foreach (array(ws_site_keeper_assistant_refusal($proposed['plan']['assistant']), ws_site_keeper_channel_refusal($viewer, $proposed['plan']['report_channel']),
            ws_site_keeper_channel_assistant_refusal($proposed['plan']['assistant'], $proposed['plan']['report_channel'])) as $refused) {
            if ($refused !== '') {
                return array('ok' => false, 'error' => $refused);
            }
        }
    }

    $permission = ws_keeper_permission_allow($keeper, $mark, $off, ws_keeper_holder($viewer, $lists), (int) $viewer['id'], $now, $on);

    if (!$permission) {
        return array('ok' => false, 'error' => lang('What you were shown has changed since, or is more than a day old. Look at the plan again.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');

    if (array_diff(ws_keeper_emergency_asked($on), ws_keeper_emergency_of($permission['allowed']))) {
        return array('ok' => false, 'error' => lang('An emergency step needs a report address and a report channel. Give both, then turn it on.'));
    }

    if ($trial && ($keeper['allowed_at'] === 0)) {
        $permission['trial_until'] = (int) $now + WS_KEEPER_TRIAL_SECONDS;
    }

    if ($whole) {
        $permission['alone'] = WS_SITE_KEEPER_ALONE;
    }

    $allowed = $permission['allowed'];
    $written = ws_keeper_permission_write($keeper, $permission, array(
        'assistant'  => $allowed['assistant'],
        'allowed_by' => (int) $viewer['id'],
        'allowed_at' => (int) $now,
    ), (int) $viewer['id'], $now, array('to' => $allowed['report_to'], 'channel_id' => $allowed['report_channel']));

    if (!$written) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    log_activity(lang('the Site keeper\'s permission was given'));

    // Turned on here, a step that rested goes on.
    if (ws_keeper_emergency_asked($on)) {
        ws_keeper_emergency_wake();
    }

    return array('ok' => true, 'error' => '', 'stopped' => ws_keeper_duties_follow($now));
}

/**
 * Takes rights out of what is allowed, at once. It asks nothing of the
 * offer, so a right can be taken anywhere. A keeper whose last duty goes has
 * nothing allowed and is not ended.
 *
 * @param array|null $viewer
 * @param mixed      $off    ws_keeper_plan_narrow()
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_narrow($viewer, $off, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');

    $open = ws_keeper_permission_open($viewer);

    if (!$open['keeper']) {
        return array('ok' => false, 'error' => $open['error']);
    }

    $keeper = $open['keeper'];
    $permission = ws_keeper_permission_narrow($keeper, $off, (int) $viewer['id'], $now);

    if (!$permission) {
        return array('ok' => false, 'error' => lang('There is nothing to take away.'));
    }

    $allowed = $permission['allowed'];

    if (!ws_keeper_permission_write($keeper, $permission, array(), (int) $viewer['id'], $now, array('to' => $allowed['report_to'], 'channel_id' => $allowed['report_channel']))) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    log_activity(lang('the Site keeper\'s permission was narrowed'));
    ws_keeper_duties_follow($now);

    return array('ok' => true, 'error' => '');
}

/**
 * "Start now": ends the trial week before its time.
 *
 * @param array|null $viewer
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_trial_end($viewer, $now)
{
    $open = ws_keeper_permission_open($viewer);

    if (!$open['keeper']) {
        return array('ok' => false, 'error' => $open['error']);
    }

    $permission = ws_keeper_permission($open['keeper']);

    // Ended already, by itself or by another person.
    if ($permission['trial_until'] <= (int) $now) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    $permission['trial_until'] = 0;

    if (!ws_keeper_permission_write($open['keeper'], $permission, array(), (int) $viewer['id'], $now)) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    log_activity(lang('the Site keeper\'s trial week was ended'));

    return array('ok' => true, 'error' => '');
}

/**
 * The mark of what is allowed, so that a yes is for what the person was
 * shown. Pure.
 *
 * @param array $allowed ws_keeper_plan()
 * @return string
 */
function ws_keeper_alone_mark($allowed)
{
    return hash('sha256', json_encode($allowed, JSON_PARTIAL_OUTPUT_ON_ERROR));
}

/**
 * The one yes to a permission given while the keeper only proposed: from now
 * on it does by itself what stands there. Nothing is added to the permission.
 *
 * @param array|null $viewer
 * @param string     $mark ws_keeper_alone_mark()
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_alone_allow($viewer, $mark, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    $open = ws_keeper_permission_open($viewer);

    if (!$open['keeper'] || !WS_SITE_KEEPER_ALONE || !ws_site_keeper_offered()) {
        return array('ok' => false, 'error' => ($open['error'] !== '') ? $open['error'] : lang('The Site keeper is not open on this site yet.'));
    }

    $permission = ws_keeper_permission($open['keeper']);

    if (!$permission['allowed'] || !hash_equals(ws_keeper_alone_mark($permission['allowed']), (string) $mark)) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    $permission['alone'] = true;
    $permission = ws_keeper_permission_told($permission, $permission['allowed'], 'allowed', (int) $viewer['id'], $now);

    if (!ws_keeper_permission_write($open['keeper'], $permission, array(), (int) $viewer['id'], $now)) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    log_activity(lang('the Site keeper was allowed to work by itself'));

    return array('ok' => true, 'error' => '');
}
