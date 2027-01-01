<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the permission window of Site Settings > Assistants and agents:
 * a drawer an assistant, opened from the row "Permissions". It is the
 * permission picker of Application Access (includes/api/app_permissions_view.php)
 * with four stops a track: Off, Reads and Proposes are the scopes of the
 * assistant's application, Without asking is the write scope with the
 * standing permission of the whole site (standing_leave.php). Where no
 * standing permission exists the fourth stop is a lock.
 *
 * The drawer stands empty in the pane; its body is a part read when it is
 * first opened (ws_permission_window_part()). What it posts is written by
 * assistants_permission_save.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

pg_api_panel_require('scopes');
pg_api_panel_require('keys');
pg_api_panel_require('app_access');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_permissions_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_app_reach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_site_card.php');

/* ---------------------------------------------------------------------------
   The four stops
   ------------------------------------------------------------------------ */

/**
 * The permissions that have a standing permission today, and its kind.
 *
 * @return array api_scope_groups() key => ws_change_standing_kinds() key
 */
function ws_permission_window_kinds()
{
    $out = array();

    foreach (array_keys(ws_change_standing_kinds()) as $kind) {
        // The kinds "product" and "offer" are the rows "products" and "offers".
        $out[$kind . 's'] = $kind;
    }

    return $out;
}

/**
 * The stop each permission stands on. A standing permission counts only
 * where the application holds the write scope it needs. Pure.
 *
 * @param array    $scopes the scopes of the application
 * @param string[] $given  the kinds a standing permission is stored for
 * @param array    $groups api_scope_groups()
 * @return array group => '' | read | write | alone
 */
function ws_permission_window_levels($scopes, $given, $groups)
{
    $kinds = ws_permission_window_kinds();
    $out = array();

    foreach ($groups as $key => $group) {
        $level = api_app_reach_choice($scopes, $group);
        $out[$key] = (($level === 'write') && isset($kinds[$key]) && in_array($kinds[$key], (array) $given, true)) ? 'alone' : $level;
    }

    return $out;
}

/**
 * The choices that were moved, checked: a permission posted as it was drawn
 * changes nothing, so what another screen wrote meanwhile stays. Pure.
 *
 * @param array $groups api_scope_groups()
 * @param mixed $was    group => the stop as it was drawn
 * @param mixed $posted group => the stop as it was posted
 * @return array|null group => '' | read | write | alone; null when a choice is not offered
 */
function ws_permission_window_moved($groups, $was, $posted)
{
    $kinds = ws_permission_window_kinds();
    $moved = array();

    foreach (is_array($posted) ? $posted : array() as $key => $choice) {
        $drawn = is_array($was) ? ($was[$key] ?? null) : null;

        if (!is_string($choice) || !is_string($drawn) || !isset($groups[$key])) {
            return null;
        }

        if ($choice === $drawn) {
            continue;
        }

        $offered = array(
            ''      => true,
            'read'  => $groups[$key]['read'] !== '',
            'write' => $groups[$key]['write'] !== '',
            'alone' => ($groups[$key]['write'] !== '') && isset($kinds[$key]),
        );

        if (empty($offered[$choice])) {
            return null;
        }

        $moved[(string) $key] = $choice;
    }

    return $moved;
}

/**
 * The application's scopes after the moves: a moved permission's own scopes
 * are replaced, every other scope stays as it is stored. Pure.
 *
 * @param array $stored the scopes stored now
 * @param array $moved  ws_permission_window_moved()
 * @param array $groups api_scope_groups()
 * @return string[]
 */
function ws_permission_window_scopes($stored, $moved, $groups)
{
    $scopes = array_values((array) $stored);

    foreach ($moved as $key => $choice) {
        $scopes = array_values(array_diff($scopes, array($groups[$key]['read'], $groups[$key]['write'])));

        if ($choice !== '') {
            $scopes[] = $groups[$key][($choice === 'alone') ? 'write' : $choice];
        }
    }

    // Not api_scopes_normalise(): it would drop the scopes of a module that is
    // switched off now.
    $scopes = array_values(array_unique($scopes));
    sort($scopes);

    return $scopes;
}

/**
 * The names of the stops, as the heads of the columns say them.
 *
 * @return array '' | read | write | alone => plain text
 */
function ws_permission_window_words()
{
    return array('' => lang('Off'), 'read' => lang('Reads'), 'write' => lang('Proposes'), 'alone' => lang('Without asking'));
}

/* ---------------------------------------------------------------------------
   The assistant
   ------------------------------------------------------------------------ */

/**
 * The assistant a window is about, with its application as stored now.
 *
 * @param string $key ai | claude | agent-<id>
 * @return array|null key, name, agent (ws_agent_shape() or null), leave_key,
 *                    app (id, name, api_key, scopes, active, owner_role);
 *                    null without an application
 */
function ws_permission_window_subject($key)
{
    $key = (string) $key;
    $agent = null;

    if ($key === 'ai') {
        $app_id = ws_ai_schema_ready() ? (int) ws_ai_config()['app_id'] : 0;
        $name = lang('Pinegrap AI');
    } elseif ($key === 'claude') {
        $app_id = ws_claude_schema_ready() ? (int) ws_claude_config()['app_id'] : 0;
        $name = lang('Claude');
    } else {
        $agent = (preg_match('~^agent-([1-9][0-9]{0,9})$~', $key, $match) && ws_agents_ready()) ? ws_agent((int) $match[1]) : null;
        $app_id = $agent ? (int) $agent['app_id'] : 0;
        $name = $agent ? (string) $agent['name'] : '';
    }

    $app = ($app_id > 0) ? db_item("SELECT api_apps.id, api_apps.name, api_apps.api_key, api_apps.scopes, api_apps.status, api_apps.expires_at, user.user_role AS owner_role
        FROM api_apps LEFT JOIN user ON user.user_id = api_apps.owner_user_id WHERE api_apps.id = '" . $app_id . "'") : null;

    if (!is_array($app) || empty($app['id'])) {
        return null;
    }

    return array(
        'key'       => $key,
        'name'      => $name,
        'agent'     => $agent,
        'leave_key' => $agent ? ws_agent_request_value($agent) : $key,
        'app'       => array(
            'id'         => (int) $app['id'],
            'name'       => (string) $app['name'],
            'api_key'    => (string) $app['api_key'],
            'scopes'     => ws_claude_scopes_of($app['scopes']),
            'active'     => ((string) $app['status'] === 'active') && (((int) $app['expires_at'] === 0) || ((int) $app['expires_at'] > time())),
            'owner_role' => $app['owner_role'],
        ),
    );
}

/**
 * Whether the person may change the application's permissions: the two checks
 * of Application Access, its screen's roles and the lock of a row whose owner
 * outranks the person. Pure.
 *
 * @param array           $viewer
 * @param int|string|null $owner_role the role of the application's owner
 * @return bool
 */
function ws_permission_window_may($viewer, $owner_role)
{
    pg_api_panel_require('keys');

    return ((int) ($viewer['id'] ?? 0) > 0) && ((int) ($viewer['role'] ?? 3) < 3) && !api_app_row_locked($owner_role, (int) $viewer['role']);
}

/**
 * The switch "Works only on what it is asked": its state and whether this
 * person may move it.
 *
 * @param array $subject ws_permission_window_subject()
 * @param array $viewer
 * @return array on, may, lines (plain text)
 */
function ws_permission_window_asked($subject, $viewer)
{
    $admin = ((int) $viewer['role'] === 0);
    $agent = $subject['agent'];
    $line = lang('It reads and writes what the request it works on may reach, not everything its permissions allow.');

    if ($agent && ($agent['kind'] === 'app')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');
        $on = ws_agent_asked_only($agent['id']);
        $kept = $on ? ws_agent_asked_only_kept($agent) : '';

        return array('on' => $on, 'may' => $admin && ($kept === ''), 'lines' => array_filter(array(
            $line,
            $on ? '' : lang('Switched on, a script that uses the same key outside its requests stops reaching the rest: give it an application of its own.'),
            $kept,
            $admin ? '' : lang('An administrator changes this.'),
        ), 'strlen'));
    }

    if ($subject['key'] === 'claude') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude_key_reach.php');
        $on = (ws_claude_key_state() === 'narrow');

        return array('on' => $on, 'may' => $admin && !$on, 'lines' => $on ? array($line, lang('It cannot be switched off for Claude.')) : array_filter(array(
            $line, ws_claude_key_narrow_text(), lang('This cannot be undone.'), $admin ? '' : lang('An administrator changes this.'),
        ), 'strlen'));
    }

    return array('on' => true, 'may' => false, 'lines' => array($line, lang('It runs inside this site, so this is always on.')));
}

/* ---------------------------------------------------------------------------
   The markup
   ------------------------------------------------------------------------ */

/**
 * The id of an assistant's window.
 *
 * @param string $key
 * @return string
 */
function ws_permission_window_id($key)
{
    return 'pgset-ws-permission-' . $key;
}

/**
 * A track of four columns. A stop that cannot be chosen is a lock; a write
 * scope with no read scope keeps the column "Reads" empty.
 *
 * @param string      $name
 * @param string      $id
 * @param array       $levels read, write, alone => bool
 * @param string|null $value  null is mixed
 * @param string      $by     id of the element that names it
 * @param string      $about  id of the element that describes it, or ''
 * @param array       $data   attributes of every radio
 * @param string      $lock   why the fourth stop is a lock
 * @return string HTML
 */
function ws_permission_window_track_html($name, $id, $levels, $value, $by, $about, $data, $lock)
{
    $icons = array('' => 'bi-lock-fill', 'read' => 'bi-eye-fill', 'write' => 'bi-pencil-fill', 'alone' => 'bi-lightning-charge-fill');
    $stops = array();

    foreach (ws_permission_window_words() as $level => $label) {
        if (($level === '') || !empty($levels[$level])) {
            $stops[] = array('value' => $level, 'label' => $label, 'icon' => $icons[$level], 'data' => array('id' => $id . '_' . (($level === '') ? 'off' : $level)) + $data);
        } else {
            $stops[] = ($level === 'alone') ? array('lock' => true, 'label' => $lock) : null;
        }
    }

    return pg_reach_scale($name, $stops, $value, $by, $about);
}

/**
 * One permission.
 *
 * @param string $key
 * @param array  $group api_scope_groups() entry
 * @param array  $v     ws_permission_window_values()
 * @return string HTML
 */
function ws_permission_window_row_html($key, $group, $v)
{
    $text = api_settings_group_text($key, $group);
    $id = $v['id'] . '_' . $key;
    $name = '[' . $v['key'] . '][' . $key . ']';
    $level = $v['levels'][$key];
    $leave = $v['alone'][$key] ?? null;
    $money = api_app_permission_money($group, $v['money']);
    $lock = lang('This is always asked first.');
    $line = '';

    if ($leave !== null) {
        $line = $leave['line'];
        $lock = ($line !== '') ? $line : $lock;
    }

    $data = $v['may'] ? array('form' => $v['form']) : array('form' => '', 'disabled' => 'disabled');

    return '
            <div class="api-perm" data-group="' . h($key) . '" data-read="' . (($group['read'] !== '') ? 1 : 0) . '" data-write="' . (($group['write'] !== '') ? 1 : 0) . '" data-money="' . $money . '">
                <i class="bi ' . h($text[2]) . '" aria-hidden="true"></i>
                <div class="api-perm-text"><b id="' . h($id) . '_label"><span data-perm-name>' . h($text[0]) . '</span>'
        . (($money !== '') ? ' <small class="pg-pill pg-tone-amber api-pick-money">' . h(lang('Moves money')) . '</small>' : '') . '</b><span>' . h($text[1]) . '</span>'
        . (($line !== '') ? '<span id="' . h($id) . '_leave">' . h($line) . '</span>' : '') . '</div>
                ' . ws_permission_window_track_html('ws_permission' . $name, $id, array(
            'read'  => $group['read'] !== '',
            'write' => $group['write'] !== '',
            'alone' => ($group['write'] !== '') && ($leave !== null) && $leave['may'],
        ), $level, $id . '_label', ($line !== '') ? $id . '_leave' : '', $data, $lock)
        . ($v['may'] ? '<input type="hidden" name="ws_permission_was' . h($name) . '" value="' . h($level) . '" form="' . h($v['form']) . '">' : '') . '
            </div>';
}

/**
 * One area: its row, whose track sets every permission of it, and its
 * permissions, shut at first. The area's own radios are never posted, and its
 * fourth stop is always a lock: what is done without asking is chosen one
 * permission at a time.
 *
 * @param string $area
 * @param array  $head   api_app_permission_areas() entry
 * @param array  $groups the area's permissions
 * @param array  $v      ws_permission_window_values()
 * @return string HTML
 */
function ws_permission_window_area_html($area, $head, $groups, $v)
{
    $id = $v['id'] . '_area_' . $area;
    $rows = '';
    $offers = array('read' => false, 'write' => false, 'alone' => false);

    foreach ($groups as $key => $group) {
        $offers['read'] = $offers['read'] || ($group['read'] !== '');
        $offers['write'] = $offers['write'] || ($group['write'] !== '');
        $rows .= ws_permission_window_row_html($key, $group, $v);
    }

    $levels = array_intersect_key($v['levels'], $groups);
    $level = api_app_area_choice($groups, $levels);
    $mixed = ($level === 'custom');

    return '
        <section class="api-pick-area" data-area="' . h($area) . '" aria-labelledby="' . h($id) . '">
            <div class="api-pick-head">
                <button type="button" class="api-pick-toggle" data-pick-toggle aria-expanded="false" aria-controls="' . h($id) . '_rows" aria-labelledby="' . h($id) . '" aria-describedby="' . h($id) . '_line">
                    <i class="bi bi-chevron-right api-pick-chevron" aria-hidden="true"></i>
                    <span class="pg-icon-tile pg-tone-' . h($head[2]) . '" aria-hidden="true"><i class="bi ' . h($head[1]) . '"></i></span>
                    <span class="api-pick-what"><b id="' . h($id) . '">' . h($head[0]) . '</b><span id="' . h($id) . '_line">' . h($head[3]) . '</span></span>
                </button>
                <span class="api-pick-state" id="' . h($id) . '_state" data-area-state>' . ($mixed ? h(lang(array('string' => 'Custom · {var:1} of {var:2}', 'vars' => array(count(array_filter($levels, 'strlen')), count($levels))))) : '') . '</span>
                ' . ws_permission_window_track_html($id, $id . '_all', $offers, $mixed ? null : $level, $id, $id . '_state',
            array('form' => '', 'data-area-level' => '') + ($v['may'] ? array() : array('disabled' => 'disabled')), lang('Chosen one permission at a time.')) . '
            </div>
            <div class="api-pick-rows" id="' . h($id) . '_rows" hidden>' . $rows . '
            </div>
        </section>';
}

/**
 * The fourth stop of a permission that may stand: whether it can be chosen,
 * and the line that says who gave it or why it cannot. Pure but for lang().
 *
 * @param bool       $given  it stands now
 * @param array|null $switch may, line (ws_standing_site_card_values()); null
 *                           for an assistant that is not switched on
 * @param bool       $on     the assistant is switched on
 * @return array may, line
 */
function ws_permission_window_alone($given, $switch, $on)
{
    return array(
        'may'  => $given || ($switch && $switch['may']),
        'line' => $switch ? (string) $switch['line'] : ($on ? '' : lang('This assistant is not switched on.')),
    );
}

/**
 * What a window shows. The fourth stop is offered where the person may make
 * the change themself, and where it already stands, to be taken back.
 *
 * @param array  $subject ws_permission_window_subject()
 * @param array  $viewer
 * @param string $form    the settings form's id
 * @return array key, id, form, app, active, may, groups, money, levels,
 *               alone (group => may, line), asked, where
 */
function ws_permission_window_values($subject, $viewer, $form)
{
    $groups = api_scope_groups('server');
    $given = array();

    foreach (ws_standing_ready() ? (ws_standing_site_rows()[$subject['leave_key']] ?? array()) : array() as $kind => $leave) {
        $given[$kind] = $leave;
    }

    $switches = ws_standing_site_card_values($viewer);
    $switches = $switches ? (array_column($switches['assistants'], 'switches', 'key')[$subject['leave_key']] ?? array()) : array();
    $alone = array();

    foreach (ws_permission_window_kinds() as $key => $kind) {
        $alone[$key] = ws_permission_window_alone(isset($given[$kind]), $switches[$kind] ?? null, isset(ws_assistants()[$subject['leave_key']]));
    }

    return array(
        'key'    => $subject['key'],
        'id'     => 'ws_permission_' . str_replace('-', '_', $subject['key']),
        'form'   => $form,
        'app'    => $subject['app'],
        'may'    => ws_permission_window_may($viewer, $subject['app']['owner_role']),
        'groups' => $groups,
        'money'  => api_app_permission_money_scopes(),
        'levels' => ws_permission_window_levels($subject['app']['scopes'], array_keys($given), $groups),
        'alone'  => $alone,
        'asked'  => ws_permission_window_asked($subject, $viewer),
        'where'  => ws_permission_window_where($subject, $viewer),
    );
}

/**
 * Where the assistant may be asked, in one sentence.
 *
 * @param array $subject
 * @param array $viewer
 * @return string plain text
 */
function ws_permission_window_where($subject, $viewer)
{
    if (!$subject['agent']) {
        return lang('In every public channel that is not closed to it, and in a private channel opened to it. Each channel\'s settings decide.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_card.php');
    $names = array_map(function ($channel) {
        return '#' . $channel['name'];
    }, ws_agent_reader_channels($viewer, $subject['agent']['id']));

    // A channel the reader may not read is not named.
    return $names ? lang(array('string' => 'In the channels it was added to that you can read: {var:1}', 'vars' => implode(', ', $names)))
        : lang('In no channel you can read yet. It is added in a channel\'s settings.');
}

/**
 * The body of the window. Pure but for lang().
 *
 * @param array $v ws_permission_window_values()
 * @return string HTML
 */
function ws_permission_window_body_html($v)
{
    $rows = array();
    $sections = '';
    $words = ws_permission_window_words();

    foreach ($v['groups'] as $key => $group) {
        $rows[api_app_permission_area($key, $group)][$key] = $group;
    }

    foreach (api_app_permission_areas() as $area => $head) {
        $sections .= isset($rows[$area]) ? ws_permission_window_area_html($area, $head, $rows[$area], $v) : '';
    }

    $bulk = '';

    foreach ($v['may'] ? array('none' => lang('None'), 'read' => lang('All read'), 'write' => lang('All propose')) : array() as $which => $label) {
        $bulk .= '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-bulk="' . $which . '">' . h($label) . '</button>';
    }

    $notes = '';

    if (!$v['may']) {
        $notes .= '<p class="pg-text-2 mt-0 mb-3">' . h(lang('You can look at these permissions. Whoever may change the application in Application Access changes them.')) . '</p>';
    }

    if (!$v['app']['active']) {
        $notes .= '<p class="pg-text-2 mt-0 mb-3">' . h(lang('Its application is not active, so it can do nothing here.')) . '</p>';
    }

    $sums = '';

    foreach (array('read' => $words['read'], 'write' => $words['write'], 'alone' => $words['alone']) as $level => $word) {
        $sums .= '<p data-sum-level="' . $level . '" hidden>' . (($level === 'alone') ? '<span class="pg-pill pg-tone-amber api-pick-money">' . h($word) . '</span>' : '<b>' . h($word) . ':</b>') . ' <span data-sum-names></span></p>';
    }

    return $notes . '
<div class="api-pick ws-permission-pick" data-pg-app-access
    data-count-text="' . h(lang('{var:1} of {var:2} chosen')) . '"
    data-custom-text="' . h(lang('Custom · {var:1} of {var:2}')) . '"
    data-money-title="' . h(lang('Give permissions that move money?')) . '"
    data-money-text="' . h(lang('Every permission shown is set to Proposes. Those among them that move money: {var:1} ({var:2}).')) . '"
    data-money-yes="' . h(lang('All propose')) . '">
    <div class="api-pick-bar">
        <div class="api-pick-tools">
            <div class="api-pick-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" class="pg-input pg-input-sm" id="' . h($v['id']) . '_search" form="" data-pick-search placeholder="' . h(lang('Find a permission')) . '" aria-label="' . h(lang('Find a permission')) . '" autocomplete="off">
            </div>
            <span class="pg-text-meta text-nowrap" data-pick-count></span>
            ' . (($bulk !== '') ? '<div class="api-pick-bulk" role="group" aria-label="' . h(lang('Choose for every permission')) . '">' . $bulk . '</div>' : '') . '
        </div>
        <div class="api-pick-cols" aria-hidden="true">
            <div class="api-pick-stops"><span>' . implode('</span><span>', array_map('h', $words)) . '</span></div>
        </div>
    </div>
    <p class="visually-hidden" data-pick-said role="status"></p>
    <div class="api-pick-cols">
        <div class="api-pick-areas">' . $sections . '
            <p class="pg-text-meta py-5 text-center mb-0" data-pick-empty hidden>' . h(lang('No permission matches the search.')) . '</p>
        </div>
        <p class="pg-field-help m-0">' . h(lang('A change it proposes is asked on a card first. Without asking, it makes the change in the work of everybody who may make it themself; what it may do in a channel still decides there, and the change can be undone for 7 days. A lock: this is always asked.')) . '</p>
        <section class="pg-card-inner api-pick-sum" aria-labelledby="' . h($v['id']) . '_sum">
            <b id="' . h($v['id']) . '_sum">' . h(lang('What this assistant can do')) . '</b>
            ' . $sums . '
            <p data-pick-sum-none>' . h(lang('No permission yet')) . '</p>
        </section>
    </div>
</div>
' . ws_permission_window_asked_html($v) . '
<div class="pg-field-label mt-5">' . h(lang('Where it may be asked')) . '</div>
<p class="pg-text-2 mt-1 mb-0">' . h($v['where']) . '</p>
' . ($v['may'] ? '<input type="hidden" name="ws_permission_app[' . h($v['key']) . ']" value="' . (int) $v['app']['id'] . '" form="' . h($v['form']) . '">' : '');
}

/**
 * The switch "Works only on what it is asked".
 *
 * @param array $v ws_permission_window_values()
 * @return string HTML
 */
function ws_permission_window_asked_html($v)
{
    $id = $v['id'] . '_asked';
    $may = $v['may'] && $v['asked']['may'];

    return '<div class="pg-card-inner mt-5">
    <div class="pg-card-inner-row">
        <div class="flex-grow-1 min-w-0">
            <label class="pg-list-row-title" for="' . h($id) . '">' . h(lang('Works only on what it is asked')) . '</label>
            <div class="pg-text-meta" id="' . h($id) . '_help">' . h(implode(' ', $v['asked']['lines'])) . '</div>
        </div>
        ' . ($may ? '<input type="hidden" name="ws_permission_asked_was[' . h($v['key']) . ']" value="' . ($v['asked']['on'] ? '1' : '0') . '" form="' . h($v['form']) . '">' : '') . '
        <input type="checkbox" class="pg-switch" id="' . h($id) . '" aria-describedby="' . h($id) . '_help"' . ($may ? ' name="ws_permission_asked[' . h($v['key']) . ']" value="1" form="' . h($v['form']) . '"' : ' disabled') . ($v['asked']['on'] ? ' checked' : '') . '>
    </div>
</div>';
}

/**
 * The layout of four columns over the picker's own (api_app_permission_style()).
 *
 * @return string HTML
 */
function ws_permission_window_style()
{
    return api_app_permission_style() . '
<style>
@layer custom {
    .ws-permission-pick { --api-pick-rail: 17.5rem; }
    .ws-permission-pick .api-pick-stops { grid-template-columns: repeat(4, 1fr); align-items: end; line-height: 1.2; }
    .ws-permission-pick :is(.api-pick-head, .api-perm) > .pg-reach { width: calc(100% * var(--pg-reach-stops) / 4); }
    .ws-permission-pick .api-perm { padding-inline-start: 24px; }
    .ws-permission-pick .api-pick-sum p b { font-weight: var(--pg-weight-strong); }
    .pg-sm-drawer-body .ws-permission-pick .api-pick-bar { top: -1.25rem; padding-top: 1.25rem; margin-top: -1.25rem; }
    @container (max-width: 559.98px) {
        .pg-sm-drawer-body .ws-permission-pick .api-pick-stops { top: -1.25rem; padding-top: 1.25rem; margin-top: 0; }
    }
}
</style>';
}

/**
 * The tags the windows need, printed once with the card. The late part brings
 * its style, as a script in a part would not run.
 *
 * @return string HTML
 */
function ws_permission_window_script()
{
    return pg_reach_script_tag() . api_app_permission_script_tag();
}

/**
 * An assistant's window: a drawer whose body is read when it is first opened.
 *
 * @param array  $row       a line of ws_assistants_permissions_rows() that has a window
 * @param string $form      the settings form's id
 * @param bool   $in_dialog
 * @return string HTML
 */
function ws_settings_permission_drawer($row, $form, $in_dialog)
{
    $id = ws_permission_window_id($row['key']);
    $foot = $row['may'] ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-pick-reset="' . h($id) . '" ' . ($in_dialog ? 'data-pgdrawer-close' : 'data-bs-dismiss="drawer"') . '>' . h(lang('Cancel')) . '</button>
                        <button type="submit" name="ws_permission_save" value="' . h($row['key']) . '" form="' . h($form) . '" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Save')) . '</button>' : '';

    return pg_settings_drawer($id, h(lang(array('string' => '{var:1}\'s permissions', 'vars' => $row['name']))),
        pg_settings_later_html(pg_settings_later_url('workspace_assistants', 'permission-' . $row['key'], $in_dialog)), $in_dialog, $foot);
}

/**
 * The body of a window, read when it is first opened
 * (includes/settings/later.php).
 *
 * @param string $key
 * @param array  $viewer
 * @param string $form
 * @return string|null HTML, null for an assistant without an application
 */
function ws_permission_window_part($key, $viewer, $form)
{
    $subject = ws_permission_window_subject($key);

    return $subject ? ws_permission_window_style() . ws_permission_window_body_html(ws_permission_window_values($subject, $viewer, $form)) : null;
}
