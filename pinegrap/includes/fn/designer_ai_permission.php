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
 * is one write of the application's scopes, kept in the audit trail and
 * written to the Site Log.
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
    if ((int) $giver_role > 1) {
        return false;
    }

    if (($owner_role === null) || ((string) $owner_role === '')) {
        return true;
    }

    return (int) $owner_role >= (int) $giver_role;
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
    $out = array();

    foreach ((array) $stored as $scope) {
        $scope = strtolower(trim((string) $scope));

        if (($scope !== '') && ($scope !== 'design:read') && !in_array($scope, $out, true)) {
            $out[] = $scope;
        }
    }

    if (!in_array('design:write', $out, true)) {
        $out[] = 'design:write';
    }

    sort($out);

    return $out;
}

/**
 * The confirm's question for an assistant.
 *
 * @param string $agent claude | ai
 * @return string
 */
function pg_design_ai_give_question($agent)
{
    return ($agent === 'claude')
        ? lang('Give Claude\'s application the permission to read and change page designs?')
        : lang('Give Pinegrap AI\'s application the permission to read and change page designs?');
}

/**
 * An assistant's application and what it lacks for page work, as the
 * picker and the settings rows draw it.
 *
 * @param string     $agent claude | ai
 * @param array|null $user  the viewer (role), for may_give
 * @return array|null null without an application; else app_id, app_name,
 *                    lacking (codes), labels (translated), may_give
 */
function pg_design_ai_permission($agent, $user = null)
{
    // The assistants are connected in the Workspace, which the editor's
    // door does not load by itself.
    if (!function_exists('ws_claude_app') && defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    }

    if (!function_exists('ws_claude_app')) {
        return null;
    }

    $app = ($agent === 'claude') ? ws_claude_app() : (function_exists('ws_ai_app') ? ws_ai_app() : null);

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

    return api_scope_groups();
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
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'app_name' => '');
    };

    if (!in_array($agent, array('claude', 'ai'), true)) {
        return $fail(lang('Sorry, we could not accept your request.'));
    }

    $permission = pg_design_ai_permission($agent, $user);

    if (!$permission) {
        return $fail(($agent === 'claude') ? lang('No application is chosen for Claude.') : lang('No application is chosen for Pinegrap AI.'));
    }

    if (empty($permission['lacking'])) {
        return array('ok' => true, 'error' => '', 'app_name' => $permission['app_name']);
    }

    if (!$permission['may_give']) {
        return $fail(lang('An administrator gives this permission in Application Access.'));
    }

    $app_id = (int) $permission['app_id'];
    $stored = json_decode((string) db_value("SELECT scopes FROM api_apps WHERE id = '" . $app_id . "'"), true);
    $before = function_exists('pg_audit_fetch') ? pg_audit_fetch('api_apps', $app_id) : array();

    $done = db("UPDATE api_apps SET scopes = '" . escape(json_encode(pg_design_ai_scopes_given(is_array($stored) ? $stored : array()))) . "', updated_timestamp = UNIX_TIMESTAMP()
        WHERE id = '" . $app_id . "'");

    if ($done === false) {
        return $fail(lang('The permission could not be given.'));
    }

    if (function_exists('pg_audit_record')) {
        pg_audit_record('update', 'api_apps', $app_id, (array) $before);
    }

    log_activity(lang(array(
        'string' => 'API application ({var:1}) was given the permission Page design for {var:2}.',
        'vars'   => array($permission['app_name'], ($agent === 'claude') ? 'Claude' : 'Pinegrap AI'),
    )), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '', 'app_name' => $permission['app_name']);
}
