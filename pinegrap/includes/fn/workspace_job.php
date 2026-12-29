<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Workspace's scheduled job, Repeating tasks: it joins the general job's
 * list when the Workspace is switched on, and where the Workspace is on and
 * nothing runs the job, Scheduled jobs and Team and working hours say so in
 * one line, with a button that switches it on. A running site's list is
 * changed by neither but that button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The job, a key of pg_cron_jobs(), and the button's name in both forms. */
define('PG_WORKSPACE_JOB', 'workspace_recurring_job');
define('PG_WORKSPACE_JOB_BUTTON', 'workspace_job_on');

/**
 * Adds the job to the general job's list when the Workspace is switched on.
 *
 * @param bool $was_on the Workspace was on before this save
 * @return bool the job is in the list
 */
function pg_workspace_job_switch_on($was_on)
{
    return pg_cron_job_join(PG_WORKSPACE_JOB, $was_on);
}

/**
 * What to say of the job while the Workspace is on: 'off' where the general
 * job runs the jobs and this one is not in its list, 'task' where the site
 * runs each job on its own and none runs this one, '' where it runs or a
 * server task of its own ran it lately. Pure.
 *
 * @param bool  $workspace_on
 * @param array $standing     pg_cron_job_standing()
 * @return string
 */
function pg_workspace_job_missing($workspace_on, $standing)
{
    $state = (string) ($standing['state'] ?? '');

    return ($workspace_on && in_array($state, array('off', 'task'), true)) ? $state : '';
}

/**
 * pg_workspace_job_missing() of this site, the list read as it is now: a
 * save of this request may have changed it.
 *
 * @return string
 */
function pg_workspace_job_missing_now()
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !pg_schema_has('config', 'job_dispatch')) {
        return '';
    }

    $row = db_item("SELECT job_dispatch_enabled, job_dispatch FROM config LIMIT 1");
    $enabled = ((int) ($row['job_dispatch_enabled'] ?? 0) === 1);

    return pg_workspace_job_missing(true, pg_cron_job_standing(PG_WORKSPACE_JOB, pg_cron_jobs(), pg_cron_health_last_runs(),
        pg_cron_dispatch_names($enabled, (string) ($row['job_dispatch'] ?? '')), $enabled, time()));
}

/**
 * The line and, where the job only has to be switched on and the reader may
 * do that, its button. Pure but for lang().
 *
 * @param string $missing pg_workspace_job_missing()
 * @param string $label   the job's name in pg_cron_jobs()
 * @param bool   $may     the reader may change the scheduled jobs
 * @param string $url     the job's row under Scheduled jobs, '' for no link
 * @return string HTML, '' when there is nothing to say
 */
function pg_workspace_job_line_html($missing, $label, $may, $url = '')
{
    if ($missing === '') {
        return '';
    }

    $said = ($missing === 'off')
        ? lang(array('string' => 'No repeating task is handed out and no calendar address is read: the scheduled job "{var:1}" is switched off.', 'vars' => $label))
        : lang(array('string' => 'No repeating task is handed out and no calendar address is read: no server task runs the scheduled job "{var:1}".', 'vars' => $label));
    $more = '';

    if ($may && ($missing === 'off')) {
        $more = '<button type="submit" name="' . PG_WORKSPACE_JOB_BUTTON . '" value="1" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Switch the job on')) . '</button>';
    } elseif ($may && ($url !== '')) {
        $more = '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($url) . '">' . h(lang('Scheduled jobs')) . '</a>';
    }

    return '<div class="alert theme-warning py-3 small d-flex flex-wrap align-items-center gap-3" data-pg-workspace-job><span class="flex-grow-1 min-w-0">' . h($said) . '</span>' . $more . '</div>';
}

/**
 * The line for this site and reader.
 *
 * @param array $user validate_user()'s row
 * @param bool  $link leads to the job's row where a button would not help
 * @return string HTML
 */
function pg_workspace_job_line($user, $link)
{
    $missing = pg_workspace_job_missing_now();

    if ($missing === '') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_cron_list.php');
    $may = pg_settings_may_open('maintenance', $user);

    return pg_workspace_job_line_html($missing, pg_cron_jobs()[PG_WORKSPACE_JOB]['label'], $may,
        ($may && $link) ? pg_settings_link('maintenance', pg_maintenance_cron_row_id(PG_WORKSPACE_JOB)) : '');
}

/**
 * The button pressed on a screen that does not post the list of jobs: the
 * right to change the scheduled jobs is asked again.
 *
 * @param array $user
 * @return bool the job was switched on
 */
function pg_workspace_job_press($user)
{
    if (((string) (is_scalar($_POST[PG_WORKSPACE_JOB_BUTTON] ?? '') ? ($_POST[PG_WORKSPACE_JOB_BUTTON] ?? '') : '') !== '1') || !pg_settings_may_open('maintenance', $user)) {
        return false;
    }

    return pg_cron_job_join(PG_WORKSPACE_JOB, false);
}
