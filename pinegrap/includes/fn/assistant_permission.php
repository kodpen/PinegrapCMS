<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one giver of a permission an assistant's application lacks.
 *
 * Claude and Pinegrap AI each work through an application of Application
 * Access. The card "Permission needed" under an answer
 * (includes/workspace/assistant_permission_card.php), the Studio's picker
 * and the two rows of Site Settings > Assistants and agents
 * (designer_ai_permission.php) all give through
 * pg_assistant_permission_give(), and only on a person's confirmed press:
 * nothing an assistant, a page or an answer says reaches it.
 *
 * Who may give is Application Access's own rule: roles 0 to 2, never on an
 * application whose owner outranks them, and only a permission they could
 * hand to an application of their own (api_owner_scopes()). The giving is
 * one write of the application's scopes, kept in the audit trail and written
 * to the Site Log.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   The rules, pure
   ------------------------------------------------------------------------ */

/**
 * Permission codes in order, once each, a read left out where the write
 * that includes it is there.
 *
 * @param mixed $scopes
 * @return string[]
 */
function pg_assistant_permission_reduce($scopes)
{
    $out = array();

    foreach ((array) $scopes as $scope) {
        $scope = is_string($scope) ? strtolower(trim($scope)) : '';

        if ($scope !== '') {
            $out[$scope] = $scope;
        }
    }

    foreach ($out as $scope) {
        if (substr($scope, -6) === ':write') {
            unset($out[substr($scope, 0, -6) . ':read']);
        }
    }

    $out = array_values($out);
    sort($out);

    return $out;
}

/**
 * An application's stored scopes once permissions are given: a write takes
 * its read's place, as Application Access stores a group, the rest stays.
 *
 * @param mixed    $stored api_apps.scopes, decoded
 * @param string[] $scopes the permissions given
 * @return string[]
 */
function pg_assistant_permission_scopes_given($stored, $scopes)
{
    return pg_assistant_permission_reduce(array_merge(array_values((array) $stored), array_values((array) $scopes)));
}

/**
 * Whether Application Access offers a permission on an assistant's
 * application now: one of its groups, not one no application's key is ever
 * given, and its module on.
 *
 * @param string $scope
 * @param array  $facts pg_assistant_permission_facts()
 * @return bool
 */
function pg_assistant_permission_offered($scope, $facts)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');
    pg_api_panel_require('missing_permission');
    pg_api_panel_require('scopes');

    return (api_missing_label($facts['groups'], (string) $scope) !== null)
        && !in_array((string) $scope, (array) $facts['never'], true)
        && (api_scope_module_off((string) $scope, !empty($facts['shop_on']), !empty($facts['calendars_on'])) === '');
}

/**
 * May this person give these permissions to an application?
 *
 * @param int             $giver_role
 * @param int|string|null $owner_role   the application owner's role, null or
 *                                      '' for no owner
 * @param string[]        $scopes       the permissions asked for
 * @param string[]        $giver_scopes what the person may hand to an
 *                                      application (api_owner_scopes())
 * @return bool
 */
function pg_assistant_permission_may_give($giver_role, $owner_role, $scopes, $giver_scopes)
{
    if (((int) $giver_role < 0) || ((int) $giver_role > 2) || empty($scopes)) {
        return false;
    }

    if (($owner_role !== null) && ((string) $owner_role !== '') && ((int) $owner_role < (int) $giver_role)) {
        return false;
    }

    return !array_diff((array) $scopes, (array) $giver_scopes);
}

/**
 * Permissions by their Application Access labels, "Page design · Read and
 * write", in the site's language.
 *
 * @param string[] $scopes
 * @param array    $groups api_scope_groups()
 * @param string   $part   label | group (the group's name alone)
 * @return string[]
 */
function pg_assistant_permission_labels($scopes, $groups, $part = 'label')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');
    pg_api_panel_require('missing_permission');

    $labels = array();

    foreach ((array) $scopes as $scope) {
        $label = api_missing_label($groups, (string) $scope);
        $labels[] = $label ? $label[$part] : (string) $scope;
    }

    return array_values(array_unique($labels));
}

/* ---------------------------------------------------------------------------
   What the site holds now
   ------------------------------------------------------------------------ */

/**
 * The files the rules above and the reads below need, on demand: the
 * editor's and the settings' doors load neither the API's nor the
 * Workspace's.
 */
function pg_assistant_permission_load()
{
    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');

    // Some of them open only behind the entry gate, as in
    // ws_report_ai_api_load(); without it the request ends unanswered.
    if (!defined('PG_API_ENTRY')) {
        define('PG_API_ENTRY', true);
    }

    pg_api_panel_require('db');
    pg_api_panel_require('scopes');
    pg_api_panel_require('owner');
    pg_api_panel_require('auth');
    pg_api_panel_require('missing_permission');
}

/**
 * What Application Access offers on this site now.
 *
 * @return array groups, never, shop_on, calendars_on
 */
function pg_assistant_permission_facts()
{
    pg_assistant_permission_load();

    return array(
        'groups'       => api_scope_groups('server'),
        'never'        => api_missing_never('server'),
        'shop_on'      => defined('ECOMMERCE') && (ECOMMERCE === true),
        'calendars_on' => !defined('CALENDARS') || (CALENDARS === true),
    );
}

/**
 * The row of the model assistant a tag names, null for any other tag and
 * for one that is no more.
 *
 * @param string $agent
 * @return array|null ws_agents
 */
function pg_assistant_permission_model($agent)
{
    if (!preg_match('/^model:([1-9][0-9]{0,9})$/', (string) $agent, $match)) {
        return null;
    }

    pg_assistant_permission_load();

    if (!function_exists('ws_agents_ready')) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_agents.php');

    return ws_model_agent_row((int) $match[1]);
}

/**
 * The application an assistant works through. A model assistant's is the
 * one on its own row; one without an application has none, never another
 * assistant's.
 *
 * @param string $agent claude | ai | model:<id>
 * @return array|null ws_claude_app()
 */
function pg_assistant_permission_app($agent)
{
    pg_assistant_permission_load();

    if (strpos((string) $agent, 'model:') === 0) {
        $model = pg_assistant_permission_model($agent);

        return ($model && ((int) $model['app_id'] > 0) && function_exists('ws_claude_app')) ? ws_claude_app((int) $model['app_id']) : null;
    }

    if ($agent === 'claude') {
        return function_exists('ws_claude_app') ? ws_claude_app() : null;
    }

    if (($agent !== 'ai') || !function_exists('ws_ai_app')) {
        return null;
    }

    // Pinegrap AI's own, also while a model assistant's request runs, whose
    // application ws_ai_app() gives then.
    if (function_exists('ws_model_running') && ws_model_running()) {
        return ws_model_run_as(null, function () {
            return ws_ai_app();
        });
    }

    return ws_ai_app();
}

/**
 * An assistant's name as a refusal and the Site Log write it.
 *
 * @param string $agent claude | ai | model:<id>
 * @return string '' for a model assistant that is no more
 */
function pg_assistant_permission_name($agent)
{
    if (strpos((string) $agent, 'model:') === 0) {
        return (string) (pg_assistant_permission_model($agent)['name'] ?? '');
    }

    return ($agent === 'claude') ? 'Claude' : 'Pinegrap AI';
}

/**
 * What a person may hand to an application, none for an account that is
 * not active.
 *
 * @param int $user_id
 * @return string[]
 */
function pg_assistant_permission_person_scopes($user_id)
{
    pg_assistant_permission_load();
    $person = api_load_owner((int) $user_id);

    return $person ? api_owner_scopes($person) : array();
}

/**
 * May this person give these permissions to this application now?
 *
 * @param array|null $user   role, id
 * @param array      $app    pg_assistant_permission_app()
 * @param string[]   $scopes
 * @return bool
 */
function pg_assistant_permission_can($user, $app, $scopes)
{
    if (!is_array($user) || !isset($user['role'], $user['id']) || ((int) $user['role'] > 2)) {
        return false;
    }

    $owner = ((int) $app['owner_user_id'] > 0) ? db_value("SELECT user_role FROM user WHERE user_id = '" . (int) $app['owner_user_id'] . "' LIMIT 1") : null;

    return pg_assistant_permission_may_give((int) $user['role'], (($owner === false) ? null : $owner), $scopes, pg_assistant_permission_person_scopes((int) $user['id']));
}

/* ---------------------------------------------------------------------------
   The giving
   ------------------------------------------------------------------------ */

/**
 * Gives an assistant's application the permissions it lacks of these, on
 * the person's confirmed yes. The caller has checked the token; the
 * person's right and the application are read again here.
 *
 * @param array    $user   validate_user()
 * @param string   $agent  claude | ai | model:<id>
 * @param string[] $scopes
 * @param int      $app_id the application the person was shown, 0 where the
 *                         assistant's own row names it
 * @return array ok, error, app_name, given (codes written now; none when it
 *               had them all)
 */
function pg_assistant_permission_give($user, $agent, $scopes, $app_id = 0)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'app_name' => '', 'given' => array());
    };

    $model = (strpos((string) $agent, 'model:') === 0);
    $name = pg_assistant_permission_name($agent);

    if ((!$model && !in_array($agent, array('claude', 'ai'), true)) || ($name === '') || empty($scopes)) {
        return $fail(lang('Sorry, we could not accept your request.'));
    }

    $app = pg_assistant_permission_app($agent);

    if (!$app && $model) {
        return $fail(lang(array('string' => 'No application is chosen for {var:1}.', 'vars' => $name)));
    }

    if (!$app) {
        return $fail(($agent === 'claude') ? lang('No application is chosen for Claude.') : lang('No application is chosen for Pinegrap AI.'));
    }

    if ((int) $app_id > 0) {
        if ((int) $app['id'] !== (int) $app_id) {
            return $fail(lang('Another application is chosen for this assistant now.'));
        }

        if ((string) $app['status'] !== 'active') {
            return $fail(lang('This application is switched off in Application Access.'));
        }
    }

    $facts = pg_assistant_permission_facts();
    $lacking = pg_assistant_permission_reduce(array_diff((array) $scopes, (array) $app['scopes']));

    if (empty($lacking)) {
        return array('ok' => true, 'error' => '', 'app_name' => (string) $app['name'], 'given' => array());
    }

    foreach ($lacking as $scope) {
        if (!pg_assistant_permission_offered($scope, $facts)) {
            return $fail(lang('Application Access does not offer this permission.'));
        }
    }

    if (!pg_assistant_permission_can($user, $app, $lacking)) {
        return $fail(lang('An administrator gives this permission in Application Access.'));
    }

    $id = (int) $app['id'];
    $before = function_exists('pg_audit_fetch') ? pg_audit_fetch('api_apps', $id) : array();
    $written = false;

    // Written only over the scopes just read, so a save of Application
    // Access in between is not lost; read once more when it was.
    for ($try = 0; ($try < 2) && !$written; $try++) {
        $stored = (string) db_value("SELECT scopes FROM api_apps WHERE id = '" . $id . "'");
        $held = json_decode($stored, true);
        $done = db("UPDATE api_apps SET scopes = '" . e(json_encode(api_scopes_for_kind(pg_assistant_permission_scopes_given(is_array($held) ? $held : array(), $lacking), 'server'))) . "', updated_timestamp = UNIX_TIMESTAMP()
            WHERE id = '" . $id . "' AND COALESCE(scopes, '') = '" . e($stored) . "'" . (((int) $app_id > 0) ? " AND status = 'active'" : ''));
        $written = ($done !== false) && (mysqli_affected_rows(db::$con) > 0);
    }

    if (!$written) {
        return $fail(lang('The permission could not be given.'));
    }

    // One given again comes alone: "Without asking" is chosen by itself.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_site_card.php');
    ws_standing_site_follow($user, $id, $stored);

    if (function_exists('pg_audit_record')) {
        pg_audit_record('update', 'api_apps', $id, (array) $before);
    }

    log_activity(lang(array(
        'string' => 'API application ({var:1}) was given the permission {var:2} for {var:3}.',
        'vars'   => array((string) $app['name'], implode(', ', pg_assistant_permission_labels($lacking, $facts['groups'])), $name),
    )), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('ok' => true, 'error' => '', 'app_name' => (string) $app['name'], 'given' => $lacking);
}
