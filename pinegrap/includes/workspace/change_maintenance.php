<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the maintenance page turned on as a kind of change
 * (maintenance_page) of ws_change_types(): a person applies it on its card
 * and takes it back there, also while the site is closed.
 *
 * The mode is written by pg_maintenance_write() alone
 * (includes/fn/maintenance_mode.php), the function of the Maintenance Mode
 * card. A mark kept with the change tells its Undo whether the mode is still
 * the one this change turned on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

/**
 * The kind this file adds to ws_change_types() (through ws_ai_wk_kinds()),
 * where the mode and its mark can be kept. It closes the whole site to its
 * visitors, so it is tier 3 and a person presses it every time, but for the
 * one exception of ws_mp_emergency_writes().
 *
 * @param bool|null $ready whether they can be kept, probed when null
 * @return array kind => as ws_change_types() holds one
 */
function ws_mp_kinds($ready = null)
{
    if (!(($ready === null) ? (pg_schema_has('config', 'maintenance_mode') && pg_schema_has('config_text')) : $ready)) {
        return array();
    }

    return array(
        'maintenance_page' => array(
            'label'       => lang('Maintenance Mode'),
            'area'        => 'site', 'hint' => 'close the site to visitors',
            'right'       => '',
            'tag'         => '',
            'table'       => 'config',
            'actions'     => array('update'),
            'names'       => array(),
            'ask_always'  => true,
            'person_only' => true,
            'tier3'       => array('on'),
            'fields'      => array(
                'on' => array('bool', 0, lang('Visitors see the maintenance page'), '__on'),
            ),
            'guide'       => 'Turns the maintenance page on: every visitor meets it instead of the site until a person turns it off. id is 1, on is true and nothing else: opening the site is a person\'s, with Undo on the card or in Site Settings > Updates and maintenance > Maintenance Mode. Propose it only when the person asks for it or the site must not be seen as it is, and say why. Asked every time',
        ),
    );
}

/**
 * The mode as a record: whether it holds, and the switch and the end time it
 * is written over. Nothing else of the settings row is read.
 *
 * @param int $id
 * @return array|null
 */
function ws_mp_record($id)
{
    $state = ((int) $id === 1) ? pg_maintenance_state() : null;

    return $state ? array(
        'id'      => 1,
        '__on'    => pg_maintenance_holds($state['on'], $state['until'], time()) ? 1 : 0,
        '__mode'  => $state['on'],
        '__until' => $state['until'],
    ) : null;
}

/**
 * Why the person may not turn the maintenance page on: asked when it is
 * proposed and by the writer before it writes. Pure but for lang().
 *
 * @param array      $viewer
 * @param array|null $record ws_mp_record()
 * @param array      $values field => new value
 * @return string why not, or ''
 */
function ws_mp_check($viewer, $record, $values)
{
    if (!ws_change_setting_allowed($viewer['role'] ?? 9)) {
        return lang('Access denied.');
    }

    if (empty($values['on'])) {
        return lang('Only turning the maintenance page on can be proposed. A person turns it off, with Undo on its card or in Site Settings.');
    }

    return !empty($record['__on']) ? lang('The maintenance page is already on.') : '';
}

/**
 * Turns the maintenance page on, with no end time: an end that has passed
 * would leave the site open, one ahead would open it with nobody looking.
 * The addresses that still see the site stay as they are. Refused, nothing
 * is written.
 *
 * @return array ok, error, id, undo (what the way back needs)
 */
function ws_change_write_maintenance_page($viewer, $action, $record, $values)
{
    $refusal = ws_mp_check($viewer, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $was = array('on' => (int) $record['__mode'], 'until' => (int) $record['__until']);
    $mark = bin2hex(random_bytes(16));
    $before = pg_audit_fetch('config');
    $done = pg_maintenance_write(array('on' => 1, 'until' => 0, 'mark' => $mark), $was, (int) ($viewer['id'] ?? 0), true);

    if (!$done['ok']) {
        return array('ok' => false, 'id' => 0, 'error' => $done['moved']
            ? lang('Somebody changed Maintenance Mode at the same moment, so it was left as they set it.')
            : lang('The maintenance page could not be turned on: the setting could not be saved. The site is open as before.'));
    }

    pg_audit_record('update', 'config', 0, $before, lang('Maintenance Mode'));
    ws_change_log(pg_user_id_is_keeper($viewer['id'] ?? 0) ? lang('Maintenance mode was switched on by the Site keeper, as its emergency step says.')
        : lang('Maintenance mode was switched on in the Workspace, on Claude\'s proposal.'));

    return array('ok' => true, 'error' => '', 'id' => 1, 'undo' => array('mark' => $mark) + $was);
}

/**
 * The closing the Site keeper's emergency step applies at this moment, 0 for
 * none. Set by ws_keeper_emergency() alone, around its one call.
 *
 * @param int|null $change_id null to ask
 * @return int
 */
function ws_mp_emergency_at_work($change_id = null)
{
    static $at_work = 0;
    $at_work = ($change_id === null) ? $at_work : (int) $change_id;

    return $at_work;
}

/**
 * The one exception to "a person presses it every time": the maintenance
 * page, turned on by the Site keeper's emergency step
 * (site_keeper_emergency.php), while that step applies this very change.
 * Every other caller and every other kind is refused as before.
 *
 * @param array  $change  ws_ai_changes row
 * @param string $by_kind ws_change_apply()'s
 * @return bool
 */
function ws_mp_emergency_writes($change, $by_kind)
{
    return ($by_kind === 'assist') && ws_mp_keepers_own($change) && ((int) $change['id'] > 0) && (ws_mp_emergency_at_work() === (int) $change['id']);
}

/**
 * Is a change the closing the Site keeper put up itself, with no job behind
 * it? Pure.
 *
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_mp_keepers_own($change)
{
    return ((string) ($change['record_type'] ?? '') === 'maintenance_page') && pg_user_id_is_keeper($change['requested_by'] ?? 0) && ((int) ($change['assist_job_id'] ?? 0) === 0);
}

/**
 * May the person decide on the keeper's own closing: an administrator who
 * reads its channel, as on every proposal of the keeper. The keeper itself
 * passes only while its emergency step applies this very change.
 *
 * @param array $viewer
 * @param array $change ws_ai_changes row
 * @return bool false for any other change
 */
function ws_mp_keeper_decides($viewer, $change)
{
    if (!ws_mp_keepers_own($change)) {
        return false;
    }

    if (pg_user_id_is_keeper($viewer['id'] ?? 0) && ws_mp_emergency_writes($change, 'assist')) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    return ws_keeper_decides($viewer, $change);
}

/**
 * What an applied change keeps for its way back: the mark of the mode it
 * turned on, the switch and the end time before it. Pure.
 *
 * @param array $row ws_ai_changes
 * @return array|null mark, on, until
 */
function ws_mp_undo_of($row)
{
    $snapshot = json_decode((string) ($row['snapshot'] ?? ''), true);
    $kept = is_array($snapshot) ? ($snapshot['task_undo'] ?? null) : null;

    if (!is_array($kept) || !is_string($kept['mark'] ?? null) || !preg_match('/^[0-9a-f]{32}$/D', $kept['mark'])) {
        return null;
    }

    return array('mark' => $kept['mark'], 'on' => empty($kept['on']) ? 0 : 1, 'until' => max(0, (int) ($kept['until'] ?? 0)));
}

/**
 * Opens the site again as it was before the change, only while the mode is
 * the one the change turned on: turned off since, off and on again, or given
 * an end time by somebody, it stays as they chose.
 *
 * @param array $viewer
 * @param array $change ws_ai_changes, applied
 * @return array ok, error, said
 */
function ws_mp_undo($viewer, $change)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'said' => '');
    };
    $kept = ws_mp_undo_of($change);

    if ($kept === null) {
        return $fail(lang('This change can no longer be undone.'));
    }

    if (!ws_change_setting_allowed($viewer['role'] ?? 9)) {
        return $fail(lang('Access denied.'));
    }

    $before = pg_audit_fetch('config');
    $done = pg_maintenance_write(array('on' => $kept['on'], 'until' => $kept['until']), array('on' => 1, 'until' => 0, 'mark' => $kept['mark']), (int) ($viewer['id'] ?? 0), true);

    if (!$done['ok']) {
        return $fail($done['moved']
            ? lang('Somebody changed Maintenance Mode after this change, so it stays as they set it. It is in Site Settings, Updates and maintenance.')
            : lang('The maintenance page could not be turned off: the setting could not be saved. The site is still closed.'));
    }

    pg_audit_record('update', 'config', 0, $before, lang('Maintenance Mode'));
    ws_change_log(lang('Maintenance mode was switched off in the Workspace: its change was undone.'));

    return array('ok' => true, 'error' => '', 'said' => lang('Undone: the maintenance page is off and visitors see the site again.'));
}
