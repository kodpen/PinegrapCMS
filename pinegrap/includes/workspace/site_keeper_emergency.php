<?php
/**
 *
 * Workspace - the Site keeper's emergency steps: a step a person allowed
 * beforehand for the keeper as a whole, bound to the one alert that starts
 * it. There is one, the maintenance page on when files of the software were
 * changed. The site takes it itself as the alert is raised
 * (pg_ops_alerts_check_integrity()), once nobody writes the files any more;
 * no assistant is asked. It closes and
 * never opens, never loosens a guard and never deletes; a person takes it
 * back with Undo on its card. After that, and after somebody changed the
 * mode by hand, it rests until an administrator turns it on again.
 *
 * The step is a change of the kind maintenance_page (change_maintenance.php)
 * written through ws_change_apply(). A caller loads this file itself.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The row of config_text with the keeper's change after which the step was turned on. */
define('WS_KEEPER_EMERGENCY_ROW', 'ws_site_keeper_emergency');

// ----------------------------------------------------------------------------
// In the plan
// ----------------------------------------------------------------------------

/**
 * The steps there are, by the alert (pg_ops_alert_codes()) that starts each.
 * Only an alert that neither a visitor nor a quiet day can bring about
 * belongs here. Pure but for lang().
 *
 * @return array code => label, help
 */
function ws_keeper_emergency_steps()
{
    return array(
        'integrity' => array(
            'label' => lang('Turn the maintenance page on when the software\'s files were changed'),
            'help'  => lang('Visitors then see the maintenance page until a person opens the site again. A file of the software that somebody changes by hand closes the site too.'),
        ),
    );
}

/**
 * The steps a plan allows. Pure.
 *
 * @param array|null $plan
 * @return string[]
 */
function ws_keeper_emergency_of($plan)
{
    $held = is_array($plan['emergency'] ?? null) ? array_filter($plan['emergency'], 'is_string') : array();

    return array_values(array_intersect(array_keys(ws_keeper_emergency_steps()), $held));
}

/**
 * A plan with these steps; without any it has no such entry. Pure.
 *
 * @param array    $plan
 * @param string[] $steps
 * @return array
 */
function ws_keeper_emergency_put($plan, $steps)
{
    $steps = ws_keeper_emergency_of(array('emergency' => $steps));
    unset($plan['emergency']);

    return $steps ? $plan + array('emergency' => $steps) : $plan;
}

/**
 * The steps once a person decided at the Permission step: what they turned
 * off goes, and "emergency:<code>" turns one on where the plan says where to
 * report. Pure.
 *
 * @param array $plan ws_keeper_plan()
 * @param mixed $off  emergency: the steps' codes, true for all
 * @param mixed $on   "emergency:<code>" among the duties' keys
 * @return array ws_keeper_plan()
 */
function ws_keeper_emergency_chosen($plan, $off, $on = array())
{
    $off = is_array($off) ? ($off['emergency'] ?? null) : null;
    $steps = ($off === true) ? array() : array_diff(ws_keeper_emergency_of($plan), ws_keeper_texts($off));

    return ws_keeper_emergency_put($plan, (!empty($plan['report_to']) && (($plan['report_channel'] ?? 0) > 0)) ? array_merge($steps, ws_keeper_emergency_asked($on)) : $steps);
}

/**
 * The steps a list of switches turns on. Pure.
 *
 * @param mixed $on
 * @return string[]
 */
function ws_keeper_emergency_asked($on)
{
    $on = ws_keeper_texts($on);

    return array_values(array_filter(array_keys(ws_keeper_emergency_steps()), function ($code) use ($on) {
        return in_array('emergency:' . $code, $on, true);
    }));
}

// ----------------------------------------------------------------------------
// Whether it may be taken
// ----------------------------------------------------------------------------

/**
 * Why a step rests: a person took the last closing back, or the mode it
 * turned on is no longer that one. '' while it does not. Pure.
 *
 * @param array|null $last  the keeper's newest closing, applied or undone: id, status, mark
 * @param int        $after the change the step was turned on after
 * @param bool       $on    whether the maintenance page holds
 * @param string     $mark  the mark the mode carries now
 * @return string '' | undone | changed
 */
function ws_keeper_emergency_rests($last, $after, $on, $mark)
{
    if (!$last || ($last['id'] <= (int) $after)) {
        return '';
    }

    if ($last['status'] === 'undone') {
        return 'undone';
    }

    return ($on && ($last['mark'] !== '') && ((string) $mark === $last['mark'])) ? '' : 'changed';
}

/**
 * What keeps a step from being taken now, '' when nothing does. Pure.
 *
 * @param array $facts acts, allowed, report, closed (bools), rests
 * @return string '' | stopped | off | report | closed | rests
 */
function ws_keeper_emergency_held($facts)
{
    foreach (array('stopped' => !$facts['acts'], 'off' => !$facts['allowed'], 'report' => !$facts['report'], 'closed' => $facts['closed'], 'rests' => ($facts['rests'] !== '')) as $why => $holds) {
        if ($holds) {
            return $why;
        }
    }

    return '';
}

/**
 * How a step stands, read anew.
 *
 * @param array|null $keeper ws_site_keeper()
 * @param string     $code   ws_keeper_emergency_steps()
 * @return array acts, allowed, report, closed, rests, waits (the closing that
 *               waits for a person, 0 for none)
 */
function ws_keeper_emergency_facts($keeper, $code)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_maintenance.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_channel.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');

    $state = pg_maintenance_state();
    $on = $state && pg_maintenance_holds($state['on'], $state['until'], time());
    $kept = &pg_config_texts_kept();
    unset($kept[WS_KEEPER_EMERGENCY_ROW], $kept[pg_maintenance_mark_name()]);
    $mine = ws_keeper_emergency_changes();
    $row = db_item("SELECT id, status, snapshot FROM ws_ai_changes WHERE " . $mine . " AND status IN ('applied', 'undone') ORDER BY id DESC LIMIT 1");
    $last = is_array($row) ? array('id' => (int) $row['id'], 'status' => (string) $row['status'], 'mark' => (string) (ws_mp_undo_of($row)['mark'] ?? '')) : null;

    return array(
        'acts'    => ws_site_keeper_acts($keeper),
        'allowed' => in_array((string) $code, ws_keeper_emergency_of($keeper ? ws_keeper_permission($keeper)['allowed'] : null), true),
        'report'  => $keeper && ws_keeper_report_to($keeper) && (ws_site_keeper_channel_refusal(null, (int) ($keeper['report']['channel_id'] ?? 0)) === ''),
        // A mode nobody could turn on counts as one that is on.
        'closed'  => !$state || $on,
        'rests'   => ws_keeper_emergency_rests($last, (int) pg_config_text(WS_KEEPER_EMERGENCY_ROW), $on, pg_config_text(pg_maintenance_mark_name())),
        'waits'   => (int) db_value("SELECT id FROM ws_ai_changes WHERE " . $mine . " AND status = 'pending' ORDER BY id DESC LIMIT 1"),
    );
}

/**
 * The keeper's own closings, as a condition on ws_ai_changes. Pure.
 *
 * @return string SQL
 */
function ws_keeper_emergency_changes()
{
    return "requested_by = '" . PG_SITE_KEEPER_ID . "' AND record_type = 'maintenance_page' AND assist_job_id = 0";
}

/**
 * Ends the rest of the steps an administrator just turned on.
 *
 * @return bool
 */
function ws_keeper_emergency_wake()
{
    return pg_config_text_save(WS_KEEPER_EMERGENCY_ROW, (string) (int) db_value("SELECT MAX(id) FROM ws_ai_changes WHERE " . ws_keeper_emergency_changes()));
}

/**
 * The switch of a step on the keeper's screen: off takes it out of the
 * permission, on ends its rest. A step that is not allowed is allowed at the
 * Permission step alone.
 *
 * @param array|null $viewer
 * @param string     $code
 * @param bool       $on
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_emergency_switch($viewer, $code, $on, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');

    if (!$on) {
        return ws_keeper_narrow($viewer, array('emergency' => array((string) $code)), $now);
    }

    $open = ws_keeper_permission_open($viewer);

    if (!$open['keeper']) {
        return array('ok' => false, 'error' => $open['error']);
    }

    $facts = ws_keeper_emergency_facts($open['keeper'], $code);

    if (!$facts['allowed']) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    if (!$facts['report']) {
        return array('ok' => false, 'error' => lang('An emergency step needs a report address and a report channel. Give both, then turn it on.'));
    }

    if (!ws_keeper_emergency_wake()) {
        return array('ok' => false, 'error' => lang('The Site keeper could not be saved. Try again.'));
    }

    log_activity(lang('the Site keeper\'s emergency step was turned on again'));

    return array('ok' => true, 'error' => '');
}

// ----------------------------------------------------------------------------
// The step
// ----------------------------------------------------------------------------

/**
 * Takes the step bound to an alert that was just raised: turns the
 * maintenance page on, or puts up a card for a person while the keeper does
 * nothing by itself, and tells the report addresses at once, quiet hours or
 * not.
 *
 * @param string   $code  the alert
 * @param callable $still how sure what raised it is, asked last:
 *                        pg_ops_integrity_sure(). Unsure, a person decides
 * @param int      $now
 * @return array done ('' | closed | card | failed), why (wait: to be tried
 *               again), change
 */
function ws_keeper_emergency($code, $still, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit.php');

    $nothing = function ($why) {
        return array('done' => '', 'why' => $why, 'change' => 0);
    };
    $keeper = ws_site_keeper();
    $facts = isset(ws_keeper_emergency_steps()[$code]) ? ws_keeper_emergency_facts($keeper, $code) : null;
    $why = $facts ? ws_keeper_emergency_held($facts) : 'off';
    $alone = $keeper && ws_keeper_acts_alone($keeper) && (ws_keeper_permission($keeper)['trial_until'] <= (int) $now);

    if ($why !== '') {
        return $nothing($why);
    }

    // The card of an earlier alert is the one closing there is.
    if (($facts['waits'] > 0) && !$alone) {
        return $nothing('waits');
    }

    $sure = $still();

    if (($sure === '') || ($sure === 'wait')) {
        return $nothing(($sure === '') ? 'gone' : 'wait');
    }

    $alone = $alone && ($sure === 'so');

    if (($facts['waits'] > 0) && !$alone) {
        return $nothing('waits');
    }

    $as_job = pg_audit_as_job(true);
    $name = pg_audit_job_name(lang('Site keeper'));

    try {
        $viewer = ws_site_keeper_viewer();
        $change_id = !$viewer ? 0 : (($facts['waits'] > 0) ? $facts['waits'] : ws_keeper_emergency_card($viewer, $code, $alone, $now));

        if ($change_id <= 0) {
            log_activity(lang('the Site keeper could not put up the card of its emergency step'));

            return $nothing('card');
        }

        $done = array('ok' => false, 'error' => '');

        if ($alone) {
            ws_mp_emergency_at_work($change_id);

            try {
                $done = ws_change_apply($viewer, $change_id, 'assist');
            } finally {
                ws_mp_emergency_at_work(0);
            }
        }
    } finally {
        pg_audit_job_name($name);
        pg_audit_as_job($as_job);
    }

    $out = array('done' => $done['ok'] ? 'closed' : ($alone ? 'failed' : 'card'), 'why' => (string) $done['error'], 'change' => $change_id);
    ws_keeper_emergency_mail($keeper, $code, $out, $now);

    return $out;
}

/**
 * Puts the closing up as the keeper's own proposal in its report channel,
 * and mentions the administrators there.
 *
 * @param array  $viewer ws_site_keeper_viewer()
 * @param string $code
 * @param bool   $alone  it is applied right after
 * @param int    $now
 * @return int ws_ai_changes, 0 when it could not be kept
 */
function ws_keeper_emergency_card($viewer, $code, $alone, $now)
{
    $channel = ws_channel((int) $viewer['report_channel']);
    $alert = (string) (pg_ops_alert_codes()[$code]['label'] ?? $code);
    $checked = ws_changes_input(array(array('type' => 'maintenance_page', 'action' => 'update', 'id' => 1, 'fields' => array('on' => true),
        'reason' => lang(array('string' => 'The site raised an alert: {var:1}', 'vars' => $alert)))), PG_SITE_KEEPER_ID, (int) $viewer['report_channel']);

    if (!is_array($channel) || !$checked['ok'] || (count($checked['rows']) !== 1)) {
        return 0;
    }

    $people = implode(' ', array_map(function ($id) {
        return '<@user:' . (int) $id . '>';
    }, ws_site_keeper_administrators()));

    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();
    db_q("INSERT INTO ws_ai_requests (channel_id, message_id, requested_by, status, agent, created_at, answered_at" . $pv_column . ") VALUES (?, 0, ?, 'answered', 'keeper', ?, ?" . $pv_value . ")",
        array((int) $channel['id'], PG_SITE_KEEPER_ID, (int) $now, (int) $now));
    $request_id = (int) mysqli_insert_id(db::$con);
    $sent = ($request_id > 0) ? ws_message_send($viewer, $channel, trim($people . ' ' . lang(array('string' => 'The site raised an alert: {var:1}', 'vars' => $alert)) . '. '
        . ($alone ? lang('The Site keeper turns the maintenance page on.') : lang('The Site keeper would turn the maintenance page on; a person decides.'))), array('unattended' => true)) : array('ok' => false);

    if (!$sent['ok']) {
        db_q("DELETE FROM ws_ai_requests WHERE id = ?", array($request_id));

        return 0;
    }

    db_q("UPDATE ws_ai_requests SET reply_message_id = ? WHERE id = ?", array((int) $sent['message_id'], $request_id));
    $ids = ws_changes_store(array('id' => $request_id, 'channel_id' => (int) $channel['id'], 'task_id' => 0, 'requested_by' => PG_SITE_KEEPER_ID), (int) $sent['message_id'], $checked['rows']);
    ws_message_touch((int) $sent['message_id']);

    return (int) ($ids[0] ?? 0);
}

/**
 * Tells the report addresses what the step did. The link opens the card,
 * where a signed-in person decides or undoes; the mail does nothing itself.
 *
 * @param array  $keeper
 * @param string $code
 * @param array  $out    ws_keeper_emergency()
 * @param int    $now
 * @return array ws_keeper_report_send()
 */
function ws_keeper_emergency_mail($keeper, $code, $out, $now)
{
    $change = (array) db_item("SELECT channel_id, message_id FROM ws_ai_changes WHERE id = '" . (int) $out['change'] . "'");
    $url = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/workspace.php?channel=' . (int) ($change['channel_id'] ?? 0) . '&message=' . (int) ($change['message_id'] ?? 0);
    $trial = ws_keeper_permission($keeper)['trial_until'] > (int) $now;

    $done = ws_keeper_report_send($keeper, function () use ($code, $out, $url, $trial) {
        $titles = array('closed' => lang('The Site keeper closed the site to visitors'), 'card' => lang('The Site keeper asks whether to close the site'), 'failed' => lang('The Site keeper could not close the site'));
        $said = array(
            'closed' => lang('Visitors see the maintenance page until a person opens the site. Undo on the card opens it again.'),
            'card'   => lang('The site is open. The maintenance page is turned on only if a person allows it on the card.'),
            'failed' => lang('The site is open. The reason stands on the card.'),
        );
        $title = $titles[$out['done']];

        return array(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(ws_keeper_report_site(), $title))), ws_keeper_report_html($title, array(
            array('title' => lang('What it saw'), 'lines' => array(lang(array('string' => 'The site raised an alert: {var:1}', 'vars' => (string) (pg_ops_alert_codes()[$code]['label'] ?? $code))))),
            array('title' => ($out['done'] === 'closed') ? lang('What it did') : lang('What waits for you'), 'lines' => array($said[$out['done']]), 'link' => array('url' => $url, 'text' => lang('Open the card'))),
        ), $trial));
    });

    if (!$done['sent']) {
        log_activity(lang('the mail about the Site keeper\'s emergency step could not be sent'), 'SYSTEM');
    }

    return $done;
}

// ----------------------------------------------------------------------------
// On the screens
// ----------------------------------------------------------------------------

/**
 * How an allowed step stands, in words; '' for one that is ready. Pure but
 * for lang().
 *
 * @param array $facts  ws_keeper_emergency_facts()
 * @param bool  $alerts pg_ops_alerts_enabled()
 * @return string
 */
function ws_keeper_emergency_said($facts, $alerts)
{
    if ($facts['rests'] !== '') {
        return ($facts['rests'] === 'undone')
            ? lang('It rests: a person undid the last closing. It closes nothing until an administrator turns it on again.')
            : lang('It rests: a person changed Maintenance Mode after the last closing. It closes nothing until an administrator turns it on again.');
    }

    if (!$facts['report']) {
        return lang('It does nothing now: a report address or the report channel is missing. The alert itself still goes out.');
    }

    return $alerts ? '' : lang('It does nothing now: the site\'s operations alerts are off, and one of them starts it.');
}

/**
 * "Emergency steps" of the Permission step: one switch each, off until a
 * person turns it on, and off for one that rests.
 *
 * @param array $plan   what is proposed
 * @param array $keeper ws_site_keeper()
 * @return string HTML
 */
function ws_keeper_emergency_allow_html($plan, $keeper)
{
    $rows = '';

    foreach (ws_keeper_emergency_steps() as $code => $step) {
        $facts = ws_keeper_emergency_facts($keeper, $code);
        $rests = $facts['allowed'] && ($facts['rests'] !== '');
        $rows .= ws_keeper_allow_switch_html('ws-keeper-emergency-' . $code, 'amber', 'bi-cone-striped', $step['label'],
            $step['help'] . ' ' . ($rests ? ws_keeper_emergency_said($facts, true) : lang('It needs a report address and a channel, both below: you hear of it at once.')),
            in_array($code, ws_keeper_emergency_of($plan), true) && !$rests, ' data-ws-keeper-emergency="' . h($code) . '"', true);
    }

    return '<div><div class="pg-group-label mb-3">' . h(lang('Emergency steps')) . '</div><div class="pg-set-fold">' . $rows . '</div></div>';
}

/**
 * The allowed steps under "Permission" of the keeper's screen, with their
 * switch and how they stand; a line where none is allowed.
 *
 * @param array $keeper ws_site_keeper()
 * @param array $plan   what is allowed
 * @return string HTML
 */
function ws_keeper_emergency_kept_html($keeper, $plan)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');
    $rows = '';

    foreach (array_intersect_key(ws_keeper_emergency_steps(), array_flip(ws_keeper_emergency_of($plan))) as $code => $step) {
        $facts = ws_keeper_emergency_facts($keeper, $code);
        $said = ws_keeper_emergency_said($facts, pg_ops_alerts_enabled());
        $rows .= ws_keeper_allow_switch_html('ws-keeper-emergency-' . $code, 'amber', 'bi-cone-striped', $step['label'], ($said !== '') ? $said : $step['help'],
            $facts['rests'] === '', ' data-ws-keeper-do="ws_site_keeper_emergency" data-key="' . h($code) . '"', true,
            $facts['report'] ? '' : ' <a href="#ws-keeper-report">' . h(lang('Report')) . '</a>');
    }

    return '<div><div class="pg-group-label mb-3">' . h(lang('Emergency steps')) . '</div>'
        . (($rows !== '') ? '<div class="pg-set-fold">' . $rows . '</div>' : '<p class="pg-text-2 mb-0">' . h(lang('None is allowed. One is turned on at the last step of a changed plan.')) . '</p>') . '</div>';
}

/**
 * The summary's part about steps that rest or cannot act, null when there is
 * nothing to say.
 *
 * @param array $keeper ws_site_keeper()
 * @return array|null ws_keeper_report_html()'s part
 */
function ws_keeper_emergency_part($keeper)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $lines = array();

    foreach (array_intersect_key(ws_keeper_emergency_steps(), array_flip(ws_keeper_emergency_of(ws_keeper_permission($keeper)['allowed']))) as $code => $step) {
        $said = ws_keeper_emergency_said(ws_keeper_emergency_facts($keeper, $code), pg_ops_alerts_enabled());

        if ($said !== '') {
            array_push($lines, $step['label'], $said);
        }
    }

    return $lines ? array('title' => lang('Emergency steps'), 'lines' => $lines) : null;
}
