<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper's watch duties cannot read yet, as the
 * application its assistant works with lacks a permission of Application
 * Access, and the press that gives it. Each assistant has its own
 * application, so what is missing is said for the one that is chosen. It is
 * given through pg_assistant_permission_give(), only on a person's confirmed
 * press; anybody who may not give it reads who does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_ready.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_permission.php');

/**
 * What is missing, an entry an application: the assistants that work with it,
 * and what each watch duty lacks. An agent of an application is offered no
 * watch duty, so it is not asked about.
 *
 * @param array    $viewer
 * @param string[] $assistants keys of ws_assistants()
 * @return array[] id, name, assistants, lacking (ws_keeper_ready_lacking()), may (duty => bool)
 */
function ws_keeper_lacking_apps($viewer, $assistants)
{
    $out = array();
    $groups = pg_assistant_permission_facts()['groups'];
    $mine = pg_assistant_permission_person_scopes((int) $viewer['id']);

    foreach ($assistants as $key) {
        if (!preg_match('/^(ai|model:\d+)$/', (string) $key)) {
            continue;
        }

        $app = pg_assistant_permission_app((string) $key);

        if (!$app) {
            continue;
        }

        $id = (int) $app['id'];

        if (isset($out[$id])) {
            $out[$id]['assistants'][] = (string) $key;
            continue;
        }

        $lacking = ws_keeper_ready_lacking($app['scopes'], $groups);

        if (!$lacking) {
            continue;
        }

        $owner = ((int) $app['owner_user_id'] > 0) ? db_value("SELECT user_role FROM user WHERE user_id = '" . (int) $app['owner_user_id'] . "'") : null;
        $out[$id] = array('id' => $id, 'name' => (string) $app['name'], 'assistants' => array((string) $key), 'lacking' => $lacking, 'may' => array());

        foreach ($lacking as $duty => $one) {
            $out[$id]['may'][$duty] = ((string) $app['status'] === 'active')
                && pg_assistant_permission_may_give((int) $viewer['role'], ($owner === false) ? null : $owner, $one['scopes'], $mine);
        }
    }

    return array_values($out);
}

/**
 * The lines, one a duty and application, each hidden until the script finds
 * its duty picked and its assistant chosen. Pure but for lang().
 *
 * @param array[] $apps  ws_keeper_lacking_apps()
 * @param array   $shown ready duties whose lines stand open from the start
 * @return string HTML
 */
function ws_keeper_lacking_html($apps, $shown = array())
{
    $html = '';

    foreach ($apps as $app) {
        foreach ($app['lacking'] as $duty => $one) {
            $many = (count($one['permissions']) === 1) ? '' : 's';
            $named = implode(', ', $one['permissions']);
            $keeps = lang('The application keeps this outside the duty too: every assistant that works with it, and whoever holds its key, can then read these.');

            $html .= '<div class="alert theme-warning small py-3 mb-0" data-ws-keeper-lacks="' . h($duty) . '" data-assistants="' . h(implode(' ', $app['assistants'])) . '"' . (in_array($duty, $shown, true) ? '' : ' hidden') . '><strong>' . h(ws_keeper_ready_duties()[$duty]['label']) . '</strong><br>'
                . h(lang(array('string' => 'It cannot read these yet: {var:1}. The application “{var:2}” lacks the permission{suffix:1}: {var:3}.', 'vars' => array(implode(', ', $one['reads']), $app['name'], $named), 'suffix' => $many)))
                . ' ' . (empty($app['may'][$duty]) ? h(lang('An administrator gives this permission in Application Access.')) : h($keeps))
                . '<div class="d-flex flex-wrap align-items-center gap-3 mt-2">'
                . (empty($app['may'][$duty]) ? '' : '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-give="' . h($duty) . '" data-assistant="' . h($app['assistants'][0]) . '" data-app="' . (int) $app['id'] . '" data-title="'
                    . h(lang(array('string' => 'Give “{var:1}” the permission{suffix:1} {var:2}?', 'vars' => array($app['name'], $named), 'suffix' => $many))) . '" data-message="' . h($keeps) . '" data-failed="' . h(lang('The permission could not be given.')) . '"><i class="bi bi-key" aria-hidden="true"></i>' . h(lang('Give the permission')) . '</button>')
                . '<a href="api_settings.php" target="_blank" rel="noopener">' . h(lang('Application Access')) . '</a></div><div role="status" data-ws-keeper-give-says></div></div>';
        }
    }

    return $html;
}

/**
 * The lines on the step "Permission": what the plan's own assistant still
 * lacks for the plan's watch duties.
 *
 * @param array $viewer
 * @param array $plan   ws_keeper_plan_read()
 * @return string HTML, '' where nothing is missing
 */
function ws_keeper_lacking_plan_html($viewer, $plan)
{
    $ready = array_values(array_intersect(array_column($plan['duties'], 'ready'), array_keys(ws_keeper_ready_watches())));
    $apps = $ready ? ws_keeper_lacking_apps($viewer, array((string) $plan['assistant'])) : array();
    $lines = ws_keeper_lacking_html($apps, $ready);

    return (($lines !== '') && array_intersect($ready, array_keys($apps[0]['lacking'])))
        ? '<div class="ws-keeper-lacks" data-ws-keeper-lacks-of="' . h(implode(' ', $ready)) . '" data-assistant="' . h((string) $plan['assistant']) . '">' . $lines . '</div>' : '';
}

/**
 * "Give the permission" of a line, confirmed. The permissions are read from
 * the duty here, never from the request.
 *
 * @param array $viewer
 * @param array $request duty, assistant, app
 * @return array for the panel: status, message, data (html: the lines as they are now)
 */
function ws_keeper_lacking_give($viewer, $request)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/delegation.php');

    if (!ws_site_keeper_may($viewer)) {
        return ws_action_error(lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $duty = is_string($request['duty'] ?? null) ? $request['duty'] : '';
    $assistant = is_string($request['assistant'] ?? null) ? $request['assistant'] : '';
    $app = is_scalar($request['app'] ?? null) ? (int) $request['app'] : 0;

    if (!ws_site_keeper_ready() || !ws_site_keeper_offered() || !isset(ws_keeper_ready_watches()[$duty], ws_assistants()[$assistant]) || !preg_match('/^(ai|model:\d+)$/', $assistant) || ($app < 1)) {
        return ws_action_error(lang('Sorry, we could not accept your request.'));
    }

    $done = pg_assistant_permission_give($viewer, $assistant, ws_keeper_ready_scopes($duty), $app);

    return $done['ok'] ? ws_action_ok(array('html' => ws_keeper_lacking_html(ws_keeper_lacking_apps($viewer, array_keys(ws_assistants()))))) : ws_action_error($done['error']);
}
