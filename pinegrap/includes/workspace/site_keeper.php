<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's record: the one assistant of a site that is
 * given its daily duties. A row of ws_site_keepers holds which assistant it
 * is, its state, its permission, its share of the day and its report.
 * `living` is 1 on the keeper the site has and NULL on one that ended, and
 * its unique key lets no second one in, also when two people press at once.
 * Nothing runs by this file: it keeps the record and says who may touch it.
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
 * Whether a site can have a keeper at all. Off until a keeper can run: no
 * row is drawn, its screen says one sentence and none can be set up. data/config.php names true
 * for a test server. The step that turns it on adds the row pgset-ws-keeper
 * to the search of the settings (includes/settings/registry.php).
 */
if (!defined('WS_SITE_KEEPER_OPEN')) {
    define('WS_SITE_KEEPER_OPEN', false);
}

/**
 * The assistant that may be set up as the keeper without a test, '' for
 * none: Pinegrap AI, whose test on this site is not built yet. A stand-in for
 * as long as a keeper does not act alone (WS_SITE_KEEPER_ALONE); the step
 * that brings its test empties this line.
 */
define('WS_SITE_KEEPER_UNTESTED', 'ai');

/**
 * Whether the table is there: between the new files and the upgrade it is not.
 *
 * @return bool
 */
function ws_site_keeper_ready()
{
    return pg_schema_has('ws_site_keepers');
}

/**
 * Whether the keeper is offered on this site. Every screen, route and tool
 * of the keeper asks here and nowhere else.
 *
 * @return bool
 */
function ws_site_keeper_offered()
{
    return WS_SITE_KEEPER_OPEN && (ws_ai_license_problem() === '');
}

/**
 * Whether a person may read and change the record: an administrator.
 *
 * @param array|null $viewer ws_viewer()
 * @return bool
 */
function ws_site_keeper_may($viewer)
{
    return is_array($viewer) && !empty($viewer['member']) && ((int) ($viewer['id'] ?? 0) > 0) && ((int) ($viewer['role'] ?? 3) === 0);
}

/**
 * A row of ws_site_keepers with its values typed. Pure.
 *
 * @param array $row
 * @return array
 */
function ws_site_keeper_row($row)
{
    $out = array('living' => ((int) ($row['living'] ?? 0) === 1), 'state' => (string) $row['state'], 'assistant' => (string) $row['assistant']);

    foreach (array('id', 'share', 'allowed_by', 'allowed_at', 'created_by', 'created_at', 'updated_by', 'updated_at', 'ended_at') as $name) {
        $out[$name] = (int) $row[$name];
    }

    foreach (array('permission', 'report') as $name) {
        $kept = json_decode((string) $row[$name], true);
        $out[$name] = is_array($kept) ? $kept : array();
    }

    return $out;
}

/**
 * The keeper of the site or, when it has none now, the last one that ended.
 * Read each time, never kept for the request: a pause has to hold at once.
 *
 * @return array|null ws_site_keeper_row()
 */
function ws_site_keeper()
{
    // NULL comes last in a descending order.
    $row = ws_site_keeper_ready() ? db_item("SELECT * FROM ws_site_keepers ORDER BY living DESC, id DESC LIMIT 1") : null;

    return is_array($row) ? ws_site_keeper_row($row) : null;
}

/**
 * The state of a record: none, set_up, paused or ended. Pure.
 *
 * @param array|null $keeper ws_site_keeper()
 * @return string
 */
function ws_site_keeper_state($keeper)
{
    return is_array($keeper) ? (string) $keeper['state'] : 'none';
}

/**
 * The states each state may be left for. An ended keeper is left for none:
 * the site sets up a new one. Pure.
 *
 * @return array state => string[]
 */
function ws_site_keeper_moves()
{
    return array(
        'set_up' => array('paused', 'ended'),
        'paused' => array('set_up', 'ended'),
    );
}

/**
 * Why an application agent cannot be the keeper now, '' when it can: it is
 * active, works only on what it is asked, so that every call names its job,
 * passed its security test, and its key belongs to somebody of the staff.
 *
 * @param string $key agent:<id>
 * @return string
 */
function ws_site_keeper_agent_refusal($key)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_security_test.php');
    $agent = ws_assist_agent_row($key);

    if (!$agent) {
        return lang('This agent is not active.');
    }

    if (!ws_agent_asked_only($agent['id'])) {
        return lang('Turn on "Works only on what it is asked" for this agent first (Settings > Application, AI agent tab).');
    }

    $app = ws_claude_app((int) $agent['app_id']);
    $owner = $app ? ws_change_viewer_for_id((int) $app['owner_user_id']) : null;

    if (!$owner || ((int) $owner['role'] > 2) || pg_user_id_is_disabled((int) $owner['id'])) {
        return lang('The owner of this agent\'s application is not on the staff, so the agent could read nothing for the site.');
    }

    return ws_agent_test_passed($agent) ? '' : lang('This agent has not passed its security test yet, so it cannot be the Site keeper.');
}

/**
 * Why an assistant cannot be the keeper now, '' when it can. An unattended
 * assistant is a tested one: a model assistant whose test (model_test.php)
 * holds for the model it runs on. The one exception is
 * WS_SITE_KEEPER_UNTESTED, and it ends once a keeper acts alone.
 *
 * @param string $key a key of ws_assistants()
 * @return string
 */
function ws_site_keeper_assistant_refusal($key)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/delegation.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test.php');

    if (!ws_assistant((string) $key)) {
        return lang('Choose an assistant of this site.');
    }

    if ((WS_SITE_KEEPER_UNTESTED !== '') && ((string) $key === WS_SITE_KEEPER_UNTESTED) && !(defined('WS_SITE_KEEPER_ALONE') && WS_SITE_KEEPER_ALONE)) {
        return '';
    }

    if (strpos((string) $key, 'mcp:') === 0) {
        return lang('An MCP server answers and makes no calls to this site, so the site could not hold it to the duties you allow.');
    }

    if (strpos((string) $key, 'agent:') === 0) {
        return ws_site_keeper_agent_refusal((string) $key);
    }

    if (((string) $key !== 'ai') && !preg_match('/^model:[1-9][0-9]*$/D', (string) $key)) {
        return lang('This assistant cannot be the Site keeper yet.');
    }

    return ws_model_test_passed((string) $key) ? '' : lang('This assistant has not passed its test yet, so it cannot be the Site keeper.');
}

/**
 * Sets up the site's keeper with nothing allowed yet.
 *
 * @param array|null $viewer
 * @param string     $assistant a key of ws_assistants()
 * @param int        $now
 * @return array ok, error, id
 */
function ws_site_keeper_create($viewer, $assistant, $now)
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'id' => 0);
    };

    if (!ws_site_keeper_may($viewer)) {
        return $refuse(lang('Only an administrator sets up or changes the Site keeper.'));
    }

    if (!ws_site_keeper_ready()) {
        return $refuse(lang('The database has to be updated first.'));
    }

    if (!ws_site_keeper_offered()) {
        return $refuse(lang('The Site keeper is not open on this site yet.'));
    }

    if (pg_site_keeper_number_taken()) {
        return $refuse(lang('An account of this site has the number the Site keeper works under, so it cannot be set up. System Status names it.'));
    }

    $refused = ws_site_keeper_assistant_refusal((string) $assistant);

    if ($refused !== '') {
        return $refuse($refused);
    }

    $chosen = ws_assistant((string) $assistant);

    // No look before the write: the table's key answers for a keeper that is
    // there and for one set up in the same moment alike.
    $written = db_q("INSERT INTO ws_site_keepers (living, state, assistant, created_by, created_at, updated_by, updated_at)
        VALUES (1, 'set_up', ?, ?, ?, ?, ?)", array((string) $assistant, (int) $viewer['id'], (int) $now, (int) $viewer['id'], (int) $now));
    $keeper = ws_site_keeper();

    if (!$written || !$keeper) {
        return $refuse(($keeper && $keeper['living'])
            ? lang('This site has a Site keeper already; a site has one.')
            : lang('The Site keeper could not be saved. Try again.'));
    }

    log_activity(lang(array('string' => 'the Site keeper was set up with {var:1}', 'vars' => (string) $chosen['name'])));

    return array('ok' => true, 'error' => '', 'id' => $keeper['id']);
}

/**
 * Moves the site's keeper to another state: a pause, its end, or on again.
 * It asks nothing of the offer, so a keeper can be stopped anywhere.
 *
 * @param array|null $viewer
 * @param string     $to  set_up | paused | ended
 * @param int        $now
 * @return array ok, error
 */
function ws_site_keeper_move($viewer, $to, $now)
{
    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $keeper = ws_site_keeper();
    $from = ws_site_keeper_state($keeper);
    $to = (string) $to;

    if (!in_array($to, ws_site_keeper_moves()[$from] ?? array(), true)) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    // The state it was read in is asked again by the write: of two people
    // who press at once one moves it. Its waiting wakes go with it.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');
    db("START TRANSACTION");
    db_q("UPDATE ws_site_keepers SET state = ?, living = " . (($to === 'ended') ? 'NULL' : '1') . ", ended_at = ?, updated_by = ?, updated_at = ?
        WHERE id = ? AND living = 1 AND state = ?",
        array($to, ($to === 'ended') ? (int) $now : 0, (int) $viewer['id'], (int) $now, $keeper['id'], $from));

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        db("ROLLBACK");

        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    if ($to === 'ended') {
        ws_site_keeper_wakes_drop($keeper['id'], array(), (int) $viewer['id'], $now);
    } elseif ($to === 'set_up') {
        ws_site_keeper_wakes_resume($keeper['id'], $now);
    }

    db("COMMIT");

    $said = array(
        'set_up' => lang('the Site keeper was turned on again'),
        'paused' => lang('the Site keeper was paused'),
        'ended'  => lang('the Site keeper was removed'),
    );
    log_activity($said[$to]);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
    ws_site_keeper_duties_sync($now);

    return array('ok' => true, 'error' => '');
}
