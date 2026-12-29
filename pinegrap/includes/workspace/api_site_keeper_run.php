<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an application agent that is the Site keeper has beside
 * its request's own routes: its duties, the notebook of the duty at work,
 * and one single wake. The three of a run carry the job's token and pass the
 * check of every call of that run (ws_keeper_outside_call()); what a line or
 * a wake may be is judged by the functions the site's own runner calls
 * (site_keeper_notebook.php, site_keeper_single_wakes.php). A run is closed
 * by its request's answer. The routes themselves: api_site_keeper.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The duties as the agent is told them. Pure but for the wakes' words.
 *
 * @param array|null $keeper ws_site_keeper()
 * @param array      $paused duty key => when, ws_keeper_stops()
 * @param array      $viewer the application's owner, whose words name a wake's place
 * @param array      $flows  duty key => ws_flows row, ws_site_keeper_live_flows()
 * @return array state, duties
 */
function ws_api_keeper_duties_present($keeper, $paused, $viewer, $flows = array())
{
    $out = array('state' => (string) $keeper['state'], 'duties' => array());
    $plan = ws_site_keeper_acts($keeper) ? ws_keeper_permission($keeper)['allowed'] : null;

    foreach ($plan ? $plan['duties'] : array() as $duty) {
        if (empty($duty['can'])) {
            continue;
        }

        $out['duties'][] = array(
            'key'    => (string) $duty['key'],
            'name'   => (string) $duty['name'],
            'text'   => (string) $duty['text'],
            'wakes'  => array_map(function ($wake) use ($viewer) {
                return (string) ws_keeper_wake_text($viewer, $wake);
            }, array_values((array) $duty['wakes'])),
            'paused' => isset($paused[$duty['key']]),
            'rhythm' => (int) ($flows[$duty['key']]['id'] ?? 0),
        );
    }

    return $out;
}

function ws_api_keeper_duties($params)
{
    $agent = ws_api_agent_caller();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
    $keeper = ws_site_keeper();
    $assistant = 'agent:' . (int) $agent['id'];

    if (!$keeper || !$keeper['living'] || ($keeper['assistant'] !== $assistant) || !ws_keeper_outside_may($assistant)) {
        api_fail(403, 'forbidden', lang('This agent is not the Site keeper.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes.php');
    api_ok(ws_api_keeper_duties_present($keeper, ws_keeper_stops($keeper['id'])['stops']['paused'], ws_api_viewer(), ws_site_keeper_live_flows()));
}

/**
 * The job of a call of a run, once it passed the check of every call.
 *
 * @param string $tool the tool of the site's own runner it stands for
 * @param array  $args
 * @return array ws_assist_jobs row, read anew
 */
function ws_api_keeper_run_job($tool, $args)
{
    ws_api_agent_caller();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');
    $job = ws_assist_api_job();

    if (!$job || !ws_keeper_outside_is($job)) {
        api_fail(403, 'job_token_invalid', lang('Send the token of this job in the X-Pinegrap-Job header.'));
    }

    ws_keeper_outside_call($job, $tool, $args);

    return ws_assist_job((int) $job['id']);
}

function ws_api_keeper_notebook($params)
{
    $job = ws_api_keeper_run_job('keeper_notebook', array());
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');
    $given = ws_keeper_notebook_given($job);

    api_ok(array('page' => (string) $given['page'], 'common' => (string) $given['common'], 'size' => ws_keeper_outside_words($given['size'])));
}

/**
 * What a function of a run answered, as the API gives it.
 *
 * @param array  $done  note, or error and the field it is about
 * @param string $field where it names none
 * @param string $would what a rehearsal says would have happened
 */
function ws_api_keeper_said($done, $field, $would)
{
    if (isset($done['error'])) {
        api_fail_validation(ws_keeper_outside_words($done['error']), $done['field'] ?? $field);
    }

    api_dry_run_stop($would, 'workspace_site_keeper', array());
    api_ok(array('note' => ws_keeper_outside_words($done['note'] ?? '')));
}

function ws_api_keeper_note($params)
{
    // The lines every duty reads are not an outside agent's to write: what it
    // read is not seen here.
    $args = array_intersect_key($params, array_flip(array('text', 'kind', 'about', 'record', 'drop')));
    $job = ws_api_keeper_run_job('keeper_note', $args);
    ws_api_keeper_trial_stop($job);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_notebook.php');

    // A rehearsal is judged as the call is, and keeps nothing.
    ws_api_keeper_said(ws_keeper_note_run($job, $args, time(), !api_dry_run_requested()), 'text', 'noted');
}

function ws_api_keeper_wake($params)
{
    $args = array_intersect_key($params, array_flip(array('at', 'matter', 'note')));
    $job = ws_api_keeper_run_job('set_wake', $args);
    ws_api_keeper_trial_stop($job);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');

    ws_api_keeper_said(ws_site_keeper_wake_run($job, $args, time(), !api_dry_run_requested()), 'at', 'set');
}

/**
 * A job that is tried keeps nothing.
 *
 * @param array $job
 */
function ws_api_keeper_trial_stop($job)
{
    if (!empty($job['trial'])) {
        api_ok(array('note' => 'This run is a trial: nothing is kept.'));
    }
}
