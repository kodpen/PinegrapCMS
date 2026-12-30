<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the row "Permissions" of Site Settings > Assistants and agents:
 * a line an assistant with a tile an area of Application Access (off, reads,
 * proposes, does without asking), how many permissions it has and what it
 * does without asking; the Site keeper stands last. The levels are read from
 * what is stored today: the scopes of the assistant's application
 * (api_app_reach()), the standing permissions of the whole site
 * (standing_leave.php) and the keeper's own permission. Nothing is written
 * here. Pure but for lang(), except ws_assistants_permissions_apps(),
 * ws_assistants_permissions_leaves() and ws_assistants_permissions_keeper().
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_permissions_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_app_reach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_permission_window.php');

/* ---------------------------------------------------------------------------
   What an assistant may do, area by area
   ------------------------------------------------------------------------ */

/**
 * An assistant's level in each area: off without a permission, read, propose
 * where one writes (each change is asked on a card), alone where a standing
 * permission lets it make one of them without asking. A standing permission
 * counts only where the application may write that kind at all.
 *
 * @param array    $scopes the scopes of the assistant's application
 * @param string[] $kinds  the kinds of change it makes without asking
 *                         (ws_change_standing_kinds())
 * @param array    $groups api_scope_groups()
 * @return array areas (key => off | read | propose | alone), permissions, alone (how many)
 */
function ws_assistants_permissions_reach($scopes, $kinds, $groups)
{
    $reach = api_app_reach($scopes, $groups, array());
    $words = array('' => 'off', 'read' => 'read', 'write' => 'propose');
    $areas = array();
    $alone = 0;

    foreach ($reach['areas'] as $key => $area) {
        $areas[$key] = $words[$area['level']];
    }

    foreach (array_unique((array) $kinds) as $kind) {
        // The kinds "product" and "offer" are the rows "products" and "offers".
        $group = $groups[$kind . 's'] ?? null;

        if ($group && (api_app_reach_choice($scopes, $group) === 'write')) {
            $areas[api_app_permission_area($kind . 's', $group)] = 'alone';
            $alone++;
        }
    }

    return array('areas' => $areas, 'permissions' => $reach['permissions'], 'alone' => $alone);
}

/**
 * The row of the permission picker each area of a duty belongs to.
 *
 * @return array ws_assist_area_rows() key => api_scope_groups() key
 */
function ws_assistants_permissions_duty_rows()
{
    return array(
        'page_info'    => 'pages',
        'page_text'    => 'pages',
        'page_design'  => 'design',
        'page_new'     => 'pages',
        'records'      => 'forms',
        'form_new'     => 'forms',
        'translations' => 'translations',
        'comments'     => 'comments',
        'redirects'    => 'seo',
        'files'        => 'files',
        'makes'        => 'files',
        'products'     => 'products',
        'review_dates' => 'content_review',
        'workspace'    => 'workspace',
    );
}

/**
 * The Site keeper's level in each area: the highest any of its duties has
 * there.
 *
 * @param array    $duties the duties of its permission (ws_keeper_plan())
 * @param bool     $alone  it changes by itself what they allow
 *                         (ws_keeper_acts_alone(), and no trial week)
 * @param callable $scope_of the scope a kind of record is read with
 * @return array areas (key => off | read | propose | alone), duties, alone (how many duties)
 */
function ws_assistants_permissions_duties($duties, $alone, $scope_of)
{
    $order = array('off', 'read', 'propose', 'alone');
    $areas = array_fill_keys(array_keys(api_app_permission_areas()), 'off');
    $rows = ws_assistants_permissions_duty_rows();
    $words = array('read' => 'read', 'propose' => 'propose', 'apply' => $alone ? 'alone' : 'propose');
    $count = 0;
    $by_itself = 0;

    foreach ((array) $duties as $duty) {
        if (empty($duty['can'])) {
            continue;
        }

        $count++;
        $levels = array();

        foreach ((array) $duty['areas'] as $area => $level) {
            if (isset($rows[$area], $words[$level])) {
                $levels[] = array(api_app_permission_area($rows[$area]), $words[$level]);
            }
        }

        foreach ((array) $duty['reads'] as $kind) {
            $levels[] = array(api_app_permission_area(strtok((string) $scope_of($kind), ':')), 'read');
        }

        foreach ($levels as $level) {
            if (array_search($level[1], $order, true) > array_search($areas[$level[0]], $order, true)) {
                $areas[$level[0]] = $level[1];
            }
        }

        $by_itself += in_array('alone', array_column($levels, 1), true) ? 1 : 0;
    }

    return array('areas' => $areas, 'duties' => $count, 'alone' => $by_itself);
}

/**
 * The key a row's standing permissions are kept under.
 *
 * @param string $key    a row's key (ws_assistants_list_rows())
 * @param array  $agents ws_agents_list(), by id
 * @return string ai | claude | agent:<id> | model:<id> | mcp:<id>
 */
function ws_assistants_permissions_leave_key($key, $agents)
{
    if (strpos($key, 'agent-') === 0) {
        $agent = $agents[(int) substr($key, 6)] ?? null;

        return $agent ? ws_agent_request_value($agent) : '';
    }

    return str_replace('mcp-', 'mcp:', $key);
}

/* ---------------------------------------------------------------------------
   The words and the markup
   ------------------------------------------------------------------------ */

/**
 * The four levels: words, and the tile's look with its dot
 * (api_app_reach_tile_html()).
 *
 * @return array level => words, look, dot
 */
function ws_assistants_permissions_levels()
{
    return array(
        'off'     => array(lang('Off'), '', false),
        'read'    => array(lang('Reads'), 'outline', false),
        'propose' => array(lang('Proposes'), 'write', false),
        'alone'   => array(lang('Does without asking'), 'write', true),
    );
}

/**
 * How many changes it makes without asking, '' for none.
 *
 * @param int $alone
 * @return string plain text
 */
function ws_assistants_permissions_alone_text($alone)
{
    return ((int) $alone === 0) ? '' : lang(array('string' => '{var:1} job{suffix:1} without asking', 'vars' => (int) $alone, 'suffix' => ((int) $alone === 1) ? '' : 's'));
}

/**
 * The line beside an assistant's tiles: "31 permissions · 2 jobs without
 * asking".
 *
 * @param array $reach ws_assistants_permissions_reach()
 * @return string plain text
 */
function ws_assistants_permissions_count_text($reach)
{
    if ($reach['permissions'] === 0) {
        return lang('No permission yet');
    }

    return implode(' · ', array_filter(array(
        lang(array('string' => '{var:1} permission{suffix:1}', 'vars' => $reach['permissions'], 'suffix' => ($reach['permissions'] === 1) ? '' : 's')),
        ws_assistants_permissions_alone_text($reach['alone']),
    ), 'strlen'));
}

/**
 * The seven tiles and the line beside them. The tiles are one picture whose
 * name says every area's level; a tile's own tooltip says its area's.
 *
 * @param array  $areas area key => level
 * @param string $count plain text
 * @return string HTML
 */
function ws_assistants_permissions_tiles_html($areas, $count)
{
    $levels = ws_assistants_permissions_levels();
    $tiles = '';
    $words = array();

    foreach (api_app_permission_areas() as $key => $face) {
        $level = $levels[$areas[$key] ?? 'off'];
        $said = lang(array('string' => '{var:1}: {var:2}', 'vars' => array($face[0], $level[0])));
        $tiles .= api_app_reach_tile_html($face[1], $level[1], $level[2], $said);
        $words[] = $said;
    }

    return '<div class="pg-areas"><span class="pg-area-tiles" role="img" aria-label="' . h(implode('; ', $words)) . '">' . $tiles . '</span>'
        . '<span class="pg-area-sum">' . h($count) . '</span></div>';
}

/**
 * The line under the list that says the four levels in words.
 *
 * @return string HTML
 */
function ws_assistants_permissions_legend_html()
{
    $items = '';

    foreach (ws_assistants_permissions_levels() as $level) {
        $items .= '<li>' . api_app_reach_tile_html('bi-bag', $level[1], $level[2]) . h($level[0]) . '</li>';
    }

    return '<ul class="pg-area-legend">' . $items . '</ul>';
}

/**
 * One assistant.
 *
 * @param array $row face (HTML), name, handle, areas, count, note, key,
 *                   drawer (its id) or link (an address), label
 * @return string HTML
 */
function ws_assistants_permissions_row_html($row)
{
    // The keeper has no @name, and its link names it.
    $said = ($row['handle'] !== '') ? ' aria-label="' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array($row['label'], '@' . $row['handle'])))) . '"' : '';
    $class = 'pg-button pg-button-quiet pg-button-sm ws-agset-edit';

    return '
            <div class="ws-agset-row" data-ws-permission-row="' . h($row['key']) . '">
                ' . $row['face'] . '
                <div class="ws-agset-main">
                    <div class="ws-agset-name">
                        <strong class="pg-list-row-title">' . h($row['name']) . '</strong>
                        ' . (($row['handle'] !== '') ? '<span class="pg-text-meta">@' . h($row['handle']) . '</span>' : '') . '
                    </div>
                    ' . ws_assistants_permissions_tiles_html($row['areas'], $row['count']) . '
                    ' . (($row['note'] !== '') ? '<div class="pg-text-meta">' . h($row['note']) . '</div>' : '') . '
                </div>
                ' . ((($row['link'] ?? '') !== '')
                    ? '<a class="' . $class . '" href="' . h($row['link']) . '"' . $said . '><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span class="pg-btn-label">' . h($row['label']) . '</span></a>'
                    : '<button type="button" class="' . $class . '" data-bs-toggle="drawer" data-bs-target="#' . h($row['drawer']) . '" aria-controls="' . h($row['drawer']) . '"' . $said . '><i class="bi bi-pencil" aria-hidden="true"></i><span class="pg-btn-label">' . h($row['label']) . '</span></button>') . '
            </div>';
}

/**
 * The card: at most five assistants, "Show all N" for the rest, the Site
 * keeper last, the legend, and three lines under them.
 *
 * @param array  $rows ws_assistants_permissions_rows()
 * @param array  $v    keeper (a row or null), people (HTML), bulk (HTML)
 * @param string $all  by reference: every row, for "Show all N"; '' while all fit
 * @return string HTML
 */
function ws_assistants_permissions_card_html($rows, $v, &$all = '')
{
    $all = '';
    $shown = '';
    $every = '';

    foreach (array_values($rows) as $at => $row) {
        $html = ws_assistants_permissions_row_html($row);
        $every .= $html;
        $shown .= ($at < 5) ? $html : '';
    }

    $keeper = $v['keeper'] ? ws_assistants_permissions_row_html($v['keeper']) : '';
    $legend = ws_assistants_permissions_legend_html();

    if (count($rows) > 5) {
        $all = '<div class="pg-card-inner ws-agset-list">' . $every . $keeper . '</div>';
    }

    return '
    <div id="pgset-ws-permissions" class="pg-set-card">
        <div class="card">
            <div class="card-body">
                ' . (($shown . $keeper !== '')
                    ? '<div class="pg-card-inner ws-agset-list">' . $shown . $keeper . $legend . '</div>'
                    : '<p class="pg-text-2 mb-0">' . h(lang('No agent yet')) . '</p>') . '
                ' . ws_assistants_show_all_html('ws-permissions', count($rows) + ($v['keeper'] ? 1 : 0), $v['keeper'] ? 6 : 5) . '
                ' . $v['people'] . $v['bulk'] . '
                <p class="pg-field-help pg-text-meta fg-secondary mt-3 mb-0">' . h(lang('When an assistant lacks a permission it needs, it asks for it under its answer.')) . '</p>
            </div>
        </div>
    </div>';
}

/**
 * The folded row's line: how many of them do something without asking.
 *
 * @param array      $rows   ws_assistants_permissions_rows()
 * @param array|null $keeper ws_assistants_permissions_keeper()
 * @return array line, pill, attention
 */
function ws_assistants_fold_permissions($rows, $keeper)
{
    $alone = 0;

    foreach (array_merge(array_values($rows), $keeper ? array($keeper) : array()) as $row) {
        $alone += in_array('alone', $row['areas'], true) ? 1 : 0;
    }

    if ($alone === 0) {
        $line = lang('Every change is asked first');
    } elseif ($alone === 1) {
        $line = lang('1 of them does something without asking');
    } else {
        $line = lang(array('string' => '{var:1} of them do something without asking', 'vars' => $alone));
    }

    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/* ---------------------------------------------------------------------------
   The rows
   ------------------------------------------------------------------------ */

/**
 * A line for each assistant of the pane's list, in its order.
 *
 * @param array[] $list   ws_assistants_list_rows()
 * @param array   $agents ws_agents_list()
 * @param array   $facts  own (ai and claude => application id), apps
 *                        (ws_assistants_permissions_apps()), leaves
 *                        (ws_assistants_permissions_leaves()), wide (keys of
 *                        the rows whose key works outside its requests too),
 *                        groups (api_scope_groups()), viewer
 * @return array[] ws_assistants_permissions_row_html(), window (it has one),
 *                 may (the person may change it)
 */
function ws_assistants_permissions_rows($list, $agents, $facts)
{
    $agents = array_column((array) $agents, null, 'id');
    $rows = array();

    foreach ($list as $one) {
        $key = (string) $one['key'];
        $app_id = (strpos($key, 'agent-') === 0) ? (int) ($agents[(int) substr($key, 6)]['app_id'] ?? 0) : (int) ($facts['own'][$key] ?? 0);
        $app = $facts['apps'][$app_id] ?? null;
        $scopes = ($app && $app['active']) ? $app['scopes'] : array();
        $reach = ws_assistants_permissions_reach($scopes, $facts['leaves'][ws_assistants_permissions_leave_key($key, $agents)] ?? array(), $facts['groups']);
        $note = '';

        if (strpos($key, 'mcp-') === 0) {
            $note = lang('It answers with its own server\'s tools and has no permission on the site.');
        } elseif ($app && !$app['active']) {
            $note = lang('Its application is not active, so it can do nothing here.');
        } elseif (in_array($key, $facts['wide'], true) && in_array('propose', str_replace('alone', 'propose', $reach['areas']), true)) {
            $note = lang('Its key also works when nobody asks it, and then it changes things at once.');
        }

        // With an application it opens its permission window
        // (assistants_permission_window.php), else its drawer in the list.
        $window = ($app !== null);

        $rows[] = array('window' => $window, 'may' => $window && ws_permission_window_may($facts['viewer'] ?? array(), $app['owner_role'] ?? null), 'key' => $key, 'face' => $one['face'], 'name' => $one['name'], 'handle' => $one['handle'], 'areas' => $reach['areas'],
            'count' => ws_assistants_permissions_count_text($reach), 'note' => $note, 'drawer' => $window ? ws_permission_window_id($key) : $one['drawer'], 'label' => lang('Edit'));
    }

    return $rows;
}

/**
 * The applications the assistants work through, in one query however many
 * there are.
 *
 * @param int[] $ids
 * @param int   $now
 * @return array id => scopes, active (switched on and not run out), owner_role
 */
function ws_assistants_permissions_apps($ids, $now)
{
    $ids = array_filter(array_unique(array_map('intval', $ids)));
    $out = array();

    foreach ($ids ? (array) db_items("SELECT api_apps.id, api_apps.scopes, api_apps.status, api_apps.expires_at, user.user_role AS owner_role
        FROM api_apps LEFT JOIN user ON user.user_id = api_apps.owner_user_id WHERE api_apps.id IN (" . implode(',', $ids) . ")") : array() as $app) {
        $out[(int) $app['id']] = array('scopes' => ws_claude_scopes_of($app['scopes']), 'active' => ((string) $app['status'] === 'active') && (((int) $app['expires_at'] === 0) || ((int) $app['expires_at'] > $now)), 'owner_role' => $app['owner_role'] ?? null);
    }

    return $out;
}

/**
 * The standing permissions of the whole site in force now.
 *
 * @return array assistant => kinds
 */
function ws_assistants_permissions_leaves()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');
    $holds = array();
    $out = array();

    foreach (ws_standing_site_rows() as $assistant => $kinds) {
        foreach ($kinds as $kind => $leave) {
            $by = (int) $leave['given_by'] . ' ' . $kind;
            $holds[$by] = $holds[$by] ?? ws_standing_holds($leave, $kind);

            if ($holds[$by]) {
                $out[(string) $assistant][] = (string) $kind;
            }
        }
    }

    return $out;
}

/**
 * The Site keeper's line, null while it has no permission and for whoever
 * may not see it.
 *
 * @param array $viewer
 * @param int   $now
 * @return array|null ws_assistants_permissions_row_html()
 */
function ws_assistants_permissions_keeper($viewer, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

    if (!ws_site_keeper_ready() || !ws_site_keeper_offered() || !ws_site_keeper_may($viewer)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    $keeper = ws_site_keeper();
    $permission = ($keeper && $keeper['living']) ? ws_keeper_permission($keeper) : null;

    if (!$permission || !$permission['allowed']) {
        return null;
    }

    $reach = ws_assistants_permissions_duties($permission['allowed']['duties'], ws_keeper_acts_alone($keeper) && ($permission['trial_until'] <= (int) $now), 'ws_ai_type_scope');

    return array('key' => 'keeper', 'face' => '<span class="pg-icon-tile ws-agset-face pg-tone-teal" aria-hidden="true"><i class="bi bi-house-check"></i></span>',
        'name' => lang('Site keeper'), 'handle' => '', 'areas' => $reach['areas'],
        'count' => ws_assistants_permissions_duties_text($reach, ws_site_keeper_state($keeper) === 'paused'),
        'note' => '', 'link' => 'site_keeper.php', 'label' => lang('Open the Site keeper'));
}

/**
 * The line beside the keeper's tiles: "Paused · 3 duties · 2 jobs without
 * asking".
 *
 * @param array $reach  ws_assistants_permissions_duties()
 * @param bool  $paused
 * @return string plain text
 */
function ws_assistants_permissions_duties_text($reach, $paused)
{
    return implode(' · ', array_filter(array(
        $paused ? lang('Paused') : '',
        ($reach['duties'] === 1) ? lang('1 duty') : lang(array('string' => '{var:1} duties', 'vars' => $reach['duties'])),
        ws_assistants_permissions_alone_text($reach['alone']),
    ), 'strlen'));
}
