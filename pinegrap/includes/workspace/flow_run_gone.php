<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a flow's run about somebody who is gone. A run is about a
 * person when it was started by their joining a channel, or by what happened
 * to a contact or an account. Once they left that channel, their account was
 * closed or the contact was deleted, the run ends at its next step: left,
 * neither done nor failed, so its owner is told of no failure
 * (ws_flow_run_leave()). It holds for every flow and is no setting. Loaded
 * by the runner (flow_runs.php) and by a start (flow_anchors.php).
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
 * Who a run is about: the newcomer and the channel they joined, the account,
 * the contact. A run another flow's box started has no subject; it is about
 * the contact or the account its event names itself, never about the contact
 * of an order or a form. Pure.
 *
 * @param array $run     ws_flow_runs: subject_type, subject_id
 * @param array $context ws_flow_run_context()
 * @return array account, channel (of a newcomer), contact; 0 for none
 */
function ws_flow_run_about($run, $context)
{
    $type = (string) ($run['subject_type'] ?? '');
    $id = (int) ($run['subject_id'] ?? 0);

    if (($type === '') && ((string) ($context['event'] ?? '') !== '')) {
        list($type, $id) = ws_events_record_of((string) $context['event'], (array) ($context['event_payload'] ?? array()));
    }

    $newcomer = (int) ($context['newcomer'] ?? 0);

    return array(
        'account' => ($newcomer > 0) ? $newcomer : (((string) $type === 'user_account') ? (int) $id : 0),
        'channel' => ($newcomer > 0) ? (int) ($context['join_channel_id'] ?? 0) : 0,
        'contact' => ((string) $type === 'contact') ? (int) $id : 0,
    );
}

/**
 * Which of them is gone, of what a read found. A read that failed (null) is
 * no answer, so the run goes on. Pure.
 *
 * @param array $about ws_flow_run_about()
 * @param array $found account, member, contact: how many rows, null for no answer
 * @return string account | channel | contact, '' for nobody
 */
function ws_flow_run_gone_who($about, $found)
{
    foreach (array('account' => 'account', 'channel' => 'member', 'contact' => 'contact') as $who => $row) {
        if (((int) ($about[$who] ?? 0) > 0) && isset($found[$row]) && ((int) $found[$row] === 0)) {
            return $who;
        }
    }

    return '';
}

/**
 * Counts rows, null when the read failed.
 *
 * @param string $sql
 * @return int|null
 */
function ws_flow_run_gone_count($sql)
{
    $count = db_value($sql);

    return is_numeric($count) ? (int) $count : null;
}

/**
 * Why a run is about somebody who is gone, in words for its history; '' when
 * it is about nobody, or they are still there.
 *
 * @param array $run ws_flow_runs row
 * @return string
 */
function ws_flow_run_gone($run)
{
    $about = ws_flow_run_about($run, ws_flow_run_context($run));
    $found = array();

    if ($about['account'] > 0) {
        $found['account'] = ws_flow_run_gone_count("SELECT COUNT(*) FROM user WHERE user_id = '" . $about['account'] . "'"
            . (pg_user_has_disabled_at() ? ' AND user_disabled_at = 0' : ''));
    }

    if ($about['channel'] > 0) {
        $found['member'] = ws_flow_run_gone_count("SELECT COUNT(*) FROM ws_channel_members
            WHERE channel_id = '" . $about['channel'] . "' AND user_id = '" . $about['account'] . "'");
    }

    if ($about['contact'] > 0) {
        $found['contact'] = ws_flow_run_gone_count("SELECT COUNT(*) FROM contacts WHERE id = '" . $about['contact'] . "'");
    }

    switch (ws_flow_run_gone_who($about, $found)) {
        case 'account':
            return lang('The person\'s account was closed');

        case 'channel':
            return lang('The person left the channel');

        case 'contact':
            return lang('The contact was deleted');
    }

    return '';
}

/**
 * Ends a run about somebody who is gone.
 *
 * @param array $run ws_flow_runs row
 * @return bool whether the run left now
 */
function ws_flow_run_leave_gone($run)
{
    $why = ws_flow_run_open($run['status']) ? ws_flow_run_gone($run) : '';

    return ($why !== '') && ws_flow_run_leave($run, $why);
}

/**
 * What a run an event starts is about when its contact was deleted before
 * it: an order or a form outlives its contact and keeps the old number, so
 * the run is about the record alone and goes on.
 *
 * @param array  $subject ws_flow_leave_run_subject()
 * @param string $event
 * @param array  $payload
 * @return array type, id
 */
function ws_flow_run_start_subject($subject, $event, $payload)
{
    if ((string) $subject[0] !== 'contact') {
        return $subject;
    }

    $record = ws_events_record_of((string) $event, (array) $payload);

    return (((string) $record[0] !== 'contact')
        && (ws_flow_run_gone_count("SELECT COUNT(*) FROM contacts WHERE id = '" . (int) $subject[1] . "'") === 0)) ? $record : $subject;
}
