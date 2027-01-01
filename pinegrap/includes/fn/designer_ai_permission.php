<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - the permission an assistant's application lacks for
 * page work, said and given where the assistant is chosen.
 *
 * Claude and Pinegrap AI each work through an application of Application
 * Access. One that lacks "Page design" (design:read, design:write) cannot
 * change pages: the Studio's picker and the two rows of Site Settings ›
 * Assistants and agents name the permission by its Application Access label
 * and offer "Give the permission" to a person who may change that
 * application there. Nothing is given without that person's yes; the giving
 * itself is the one of every assistant permission
 * (pg_assistant_permission_give()).
 *
 * The rules (what is lacking, its label, who may give it, the scopes after)
 * are pure; pg_design_ai_permission() and pg_design_ai_give() read and write.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_permission.php');

/**
 * The permissions an assistant's application needs to work on pages.
 *
 * @return string[]
 */
function pg_design_ai_scopes()
{
    return array('design:read', 'design:write');
}

/**
 * What an application lacks for page work.
 *
 * @param string[] $scopes the application's scopes with the reads its
 *                         writes include (ws_claude_scopes_of())
 * @return string[] scope codes, in pg_design_ai_scopes() order
 */
function pg_design_ai_lacking($scopes)
{
    return array_values(array_diff(pg_design_ai_scopes(), array_map('strval', (array) $scopes)));
}

/**
 * The Application Access labels of the lacking scopes: one label a group,
 * however many of its halves are lacking. A scope of no group keeps its
 * code.
 *
 * @param string[] $lacking
 * @param array    $groups  api_scope_groups(): key => label, read, write
 * @return string[] English labels, for lang()
 */
function pg_design_ai_lacking_labels($lacking, $groups)
{
    $labels = array();

    foreach ((array) $lacking as $scope) {
        $label = (string) $scope;

        foreach ((array) $groups as $group) {
            if (($scope === ($group['read'] ?? '')) || ($scope === ($group['write'] ?? ''))) {
                $label = (string) $group['label'];
                break;
            }
        }

        if (!in_array($label, $labels, true)) {
            $labels[] = $label;
        }
    }

    return $labels;
}

/**
 * May this person give an application the page permission? Only roles 0
 * and 1 may hand design:* to an application (api_owner_scopes()), and
 * Application Access refuses a row whose owner outranks the editor
 * (api_app_row_locked()).
 *
 * @param int             $giver_role
 * @param int|string|null $owner_role the application owner's role, null or
 *                                    '' for no owner
 * @return bool
 */
function pg_design_ai_may_give($giver_role, $owner_role)
{
    return pg_assistant_permission_may_give($giver_role, $owner_role, pg_design_ai_scopes(), ((int) $giver_role <= 1) ? pg_design_ai_scopes() : array());
}

/**
 * An application's stored scopes once the page permission is given: Page
 * design on Write, the rest as it was. Application Access stores a group's
 * write alone (its read is implied), sorted.
 *
 * @param string[] $stored the scopes as stored (api_apps.scopes, decoded)
 * @return string[]
 */
function pg_design_ai_scopes_given($stored)
{
    return pg_assistant_permission_scopes_given($stored, array('design:write'));
}

/**
 * The confirm's question for an assistant.
 *
 * @param string $agent claude | ai | model:<id>
 * @param string $name  a model assistant's name where it is at hand
 * @return string
 */
function pg_design_ai_give_question($agent, $name = '')
{
    if (strpos((string) $agent, 'model:') === 0) {
        return lang(array('string' => 'Give {var:1}\'s application the permission to read and change page designs?', 'vars' => ($name !== '') ? $name : pg_assistant_permission_name((string) $agent)));
    }

    return ($agent === 'claude')
        ? lang('Give Claude\'s application the permission to read and change page designs?')
        : lang('Give Pinegrap AI\'s application the permission to read and change page designs?');
}

/**
 * Does the request's assistant answer through Pinegrap AI's own steps, as a
 * model assistant does? Claude and an application work over the API. Pure.
 *
 * @param string $agent ws_ai_requests.agent
 * @return bool
 */
function pg_design_ai_in_steps($agent)
{
    return ((string) $agent === 'ai') || (preg_match('/^model:[1-9][0-9]{0,9}$/D', (string) $agent) === 1);
}

/**
 * The model assistants the Studio offers beside Claude and Pinegrap AI, in
 * the shape of pg_design_ai_agents(). Their applications are read with one
 * query, none on a site without a model assistant a person can talk with.
 *
 * @param array|null $viewer whose right to give a lacking permission is told
 * @return array[] "model:<id>" => agent, label, handle, set_up, ready,
 *                 problem; with a lacking page permission also lacking,
 *                 app_name, may_give, question
 */
function pg_design_ai_model_agents($viewer = null)
{
    $rows = ws_talk_model_rows();

    if (empty($rows)) {
        return array();
    }

    $apps = array();

    foreach ((array) db_items("SELECT api_apps.id, api_apps.name, api_apps.status, api_apps.scopes, user.user_role AS owner_role FROM api_apps
        LEFT JOIN user ON user.user_id = api_apps.owner_user_id
        WHERE api_apps.id IN (" . implode(',', array_unique(array_map('intval', array_column($rows, 'app_id')))) . ")") as $app) {
        $apps[(int) $app['id']] = $app;
    }

    $out = array();

    foreach ($rows as $agent => $row) {
        $out[$agent] = pg_design_ai_model_entry($agent, $row, $apps[(int) $row['app_id']] ?? null, $viewer);
    }

    return $out;
}

/**
 * One model assistant as the Studio's picker has it. A lacking permission is
 * given there by who may give it to Claude's and Pinegrap AI's application.
 *
 * @param string     $agent "model:<id>"
 * @param array      $row   ws_talk_model_rows()
 * @param array|null $app   api_apps: name, status, scopes as stored;
 *                          owner_role, null for no owner
 * @param array|null $viewer role
 * @return array
 */
function pg_design_ai_model_entry($agent, $row, $app, $viewer = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $lacking = $app ? pg_design_ai_lacking(ws_claude_scopes_of($app['scopes'])) : array();
    $problem = '';

    if (!$app) {
        $problem = lang('It has no application to write through: open it in Site Settings and save it, and one is made.');
    } elseif ((string) $app['status'] !== 'active') {
        $problem = lang('The application it writes through is not active.');
    } elseif (!empty($lacking)) {
        $problem = lang('Its application cannot change pages yet');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test.php');
    $entry = array('agent' => (string) $agent, 'sees_screen' => ws_model_test_passed((string) $agent, 'pictures'), 'label' => ws_talk_assistant_name($agent), 'handle' => (string) $row['handle'],
        'set_up' => true, 'ready' => ($problem === ''), 'problem' => $problem);

    return empty($lacking) ? $entry : $entry + array(
        'lacking'  => array_map('lang', pg_design_ai_lacking_labels($lacking, pg_design_ai_scope_groups())),
        'app_name' => (string) $app['name'],
        // A closed application is opened in Application Access first.
        'may_give' => ((string) $app['status'] === 'active') && isset($viewer['role']) && pg_design_ai_may_give((int) $viewer['role'], $app['owner_role'] ?? null),
        'question' => pg_design_ai_give_question($agent, $entry['label']),
    );
}

/**
 * An assistant's application and what it lacks for page work, as the
 * picker and the settings rows draw it.
 *
 * @param string     $agent claude | ai | model:<id>
 * @param array|null $user  the viewer (role), for may_give
 * @return array|null null without an application; else app_id, app_name,
 *                    lacking (codes), labels (translated), may_give
 */
function pg_design_ai_permission($agent, $user = null)
{
    // The assistants are connected in the Workspace, which the editor's
    // door does not load by itself.
    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    }

    if (!function_exists('ws_claude_app')) {
        return null;
    }

    $app = pg_assistant_permission_app((string) $agent);

    if (!$app) {
        return null;
    }

    $lacking = pg_design_ai_lacking($app['scopes']);
    $may_give = false;

    if (!empty($lacking) && is_array($user) && isset($user['role'])) {
        $owner = ((int) $app['owner_user_id'] > 0) ? db_value("SELECT user_role FROM user WHERE user_id = '" . (int) $app['owner_user_id'] . "' LIMIT 1") : null;
        $may_give = pg_design_ai_may_give((int) $user['role'], (($owner === false) ? null : $owner));
    }

    return array(
        'app_id'   => (int) $app['id'],
        'app_name' => (string) $app['name'],
        'lacking'  => $lacking,
        'labels'   => array_map('lang', pg_design_ai_lacking_labels($lacking, pg_design_ai_scope_groups())),
        'may_give' => $may_give,
    );
}

/**
 * Application Access's scope groups, loaded on demand.
 *
 * @return array
 */
function pg_design_ai_scope_groups()
{
    if (!function_exists('api_scope_groups')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');
        pg_api_panel_require('scopes');
    }

    return api_scope_groups('server');
}

/**
 * Gives an assistant's application the page permission, on the person's
 * yes. The caller has checked the token.
 *
 * @param array  $user  validate_user()
 * @param string $agent claude | ai
 * @return array ok, error, app_name
 */
function pg_design_ai_give($user, $agent)
{
    $given = pg_assistant_permission_give($user, $agent, pg_design_ai_scopes());

    return array('ok' => $given['ok'], 'error' => $given['error'], 'app_name' => $given['app_name']);
}
