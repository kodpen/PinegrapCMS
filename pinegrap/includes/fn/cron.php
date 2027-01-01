<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: Scheduled jobs: the job list, dispatch, run records, WAF AI range refresh.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Record that a scheduled job finished.
 *
 * The cron entries themselves live outside the software — a crontab, Windows
 * Task Scheduler, a hosting control panel — so nothing here can ask whether a
 * job is scheduled. Recording that one finished is the only evidence the panel
 * will ever have, and it is enough: a job that used to finish and no longer
 * does is a job whose schedule has stopped.
 *
 * Written on COMPLETION, not at the start. One timestamp can carry one fact,
 * and "the work got done" is the more useful of the two: a job that is
 * scheduled correctly but fatals halfway through would report green forever if
 * the write happened first, which is the worst thing a health indicator can do.
 *
 * Not conditional on the request being CLI. Cron reaches these scripts as a
 * shell command on some hosts and as an HTTP request on others, and a manual
 * run from the panel still means the work happened — which is the question
 * this answers. Attributing the run to a scheduler rather than a person would
 * be a distinction without a difference here.
 *
 * Silent when the table is absent: these calls sit at the end of scripts that
 * have to keep working on an installation where the 2026.4.2 upgrade has not
 * been run yet.
 *
 * @param string $job_name Script base name, e.g. "email_campaign_job".
 * @return bool True when the run was recorded.
 */
function pg_cron_ran($job_name)
{
    if (!pg_schema_has('cron_runs')) {
        return false;
    }

    // A dispatched job that calls this has reached its real end, so its
    // completion marker moves too. The dispatcher's own stamp after every
    // tick (pg_cron_stamp()) leaves the marker alone: the health screens read
    // the marker, and a crashed or unfinished tick must not look healthy.
    $values = "('" . e($job_name) . "', UNIX_TIMESTAMP())";
    $marker = pg_cron_done_marker($job_name, pg_cron_jobs());

    if ($marker !== '') {
        $values .= ", ('" . e($marker) . "', UNIX_TIMESTAMP())";
    }

    // The runs before it move one place back in the same write.
    $kept = pg_cron_kept_runs($job_name);

    if ($kept) {
        $rows = array_column((array) db_items("SELECT job_name, last_run_at FROM cron_runs WHERE job_name IN ('" . implode("', '", array_map('e', $kept)) . "')"), 'last_run_at', 'job_name');

        foreach ($kept as $to => $from) {
            if (isset($rows[$from])) {
                $values .= ", ('" . e($to) . "', " . (int) $rows[$from] . ")";
            }
        }
    }

    db(
        "INSERT INTO cron_runs (job_name, last_run_at)
         VALUES " . $values . "
         ON DUPLICATE KEY UPDATE last_run_at = VALUES(last_run_at)");

    return true;
}

/**
 * The marker rows that keep the runs before a job's last one, for the two
 * jobs that work the mail queue: how often they come decides whether an
 * e-mail may wait for them (pg_mail_job_comes_soon(), three runs). The
 * general job keeps nine: the Scheduled jobs card measures its interval from
 * them (pg_maintenance_cron_interval()). The oldest first. Pure.
 *
 * @param string $job_name
 * @return array<string,string> row to write => row it is taken from
 */
function pg_cron_kept_runs($job_name)
{
    $kept = array();

    for ($place = array('job' => 9, 'mail_job' => 3)[$job_name] ?? 0; $place > 0; $place--) {
        $kept[$job_name . '_before' . $place] = ($place > 1) ? $job_name . '_before' . ($place - 1) : $job_name;
    }

    return $kept;
}

/**
 * Stamp a job's run without its completion marker: the dispatcher's record
 * that a tick handed the job its turn, whatever the job did with it.
 *
 * @param string $job_name
 * @param int|null $at Unix time; null for now.
 * @return void
 */
function pg_cron_stamp($job_name, $at = null)
{
    if (!pg_schema_has('cron_runs')) {
        return;
    }

    $sql_at = ($at === null) ? 'UNIX_TIMESTAMP()' : (string) (int) $at;

    db(
        "INSERT INTO cron_runs (job_name, last_run_at)
         VALUES ('" . e($job_name) . "', " . $sql_at . ")
         ON DUPLICATE KEY UPDATE last_run_at = " . $sql_at);
}

/**
 * Name of a job's completion marker in cron_runs, '' for a job that has none.
 *
 * Only a dispatched job gets one: its plain row is also stamped by the
 * dispatcher after every tick, finished or not. The general job and the
 * inline jobs run whole on every tick, and a name outside the catalogue (a
 * throttle or a pass's own marker) is not a job. Pure.
 *
 * @param string $job_name
 * @param array $jobs pg_cron_jobs()
 * @return string
 */
function pg_cron_done_marker($job_name, $jobs)
{
    if (!isset($jobs[$job_name]) || empty($jobs[$job_name]['dispatch']) || !empty($jobs[$job_name]['inline'])) {
        return '';
    }

    return $job_name . '_done';
}

/**
 * Run times as the health screens read them: a job's completion marker
 * stands for its run when there is one. A job that has not finished since the
 * marker came (or never reached its end) keeps its plain row. Pure.
 *
 * @param array<string,int>|null $runs pg_cron_last_runs()
 * @return array<string,int>|null
 */
function pg_cron_health_runs($runs)
{
    if ($runs === null) {
        return null;
    }

    foreach ($runs as $name => $at) {

        if ((strlen($name) > 5) && (substr($name, -5) === '_done')) {
            $runs[substr($name, 0, -5)] = $at;
        }
    }

    return $runs;
}

/**
 * pg_cron_last_runs() for System Status, the operations alerts and the
 * accessibility screen: completion markers in place of the dispatcher's
 * stamps (pg_cron_health_runs()).
 *
 * @return array<string,int>|null
 */
function pg_cron_health_last_runs()
{
    return pg_cron_health_runs(pg_cron_last_runs());
}

/**
 * The process time limit a scheduled pass must finish inside: the
 * JOB_TIME_LIMIT setting when above zero, else PHP's max_execution_time.
 * 0 means none. Pure.
 *
 * @param mixed $setting JOB_TIME_LIMIT, null when not defined.
 * @param mixed $php_limit ini_get('max_execution_time').
 * @return int
 */
function pg_cron_time_limit_choice($setting, $php_limit)
{
    if (((int) $setting) > 0) {
        return (int) $setting;
    }

    return max(0, (int) $php_limit);
}

/**
 * The moment a process's time limit counts from. Pure.
 *
 * JOB_TIME_LIMIT is a runner's limit: it counts from the start of the
 * process, so the start wait of a command-line run
 * (includes/cron_start_wait.php) is inside it. Without the setting the job's
 * own start counts: PHP's limit does not count time spent asleep.
 *
 * @param mixed      $setting JOB_TIME_LIMIT, null when not defined.
 * @param float|null $process When PHP started the process, null if unknown.
 * @param float|null $waited  When the start wait ended (PG_CRON_STARTED),
 *                            null when none was kept.
 * @param float|null $given   The start the caller names, null for none.
 * @param float      $now     microtime(true).
 * @return float
 */
function pg_cron_clock_start($setting, $process, $waited, $given, $now)
{
    if ((((int) $setting) > 0) && ($process !== null)) {
        return (float) $process;
    }

    foreach (array($given, $waited, $process) as $started) {
        if ($started !== null) {
            return (float) $started;
        }
    }

    return (float) $now;
}

/**
 * Note when the process started and how long it may run. Called by job.php
 * at its top; a job script run alone uses the request's start time.
 *
 * @param float|null $started microtime(true); null reads the clock.
 * @return array{started:float,limit:int}
 */
function pg_cron_clock($started = null)
{
    static $clock = null;

    if (($started !== null) || ($clock === null)) {

        $setting = defined('JOB_TIME_LIMIT') ? JOB_TIME_LIMIT : null;

        $clock = array(
            'started' => pg_cron_clock_start(
                $setting,
                isset($_SERVER['REQUEST_TIME_FLOAT']) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : null,
                defined('PG_CRON_STARTED') ? (float) PG_CRON_STARTED : null,
                $started,
                microtime(true)
            ),
            'limit'   => pg_cron_time_limit_choice($setting, ini_get('max_execution_time')),
        );
    }

    return $clock;
}

/**
 * Seconds a pass may work in this tick: its own budget, capped by the time
 * the process has left before its limit, less a margin for the closing
 * writes (a fifth of the limit, at most 15 s). Never below 1, so a pass that
 * starts late still keeps its place and leaves. Pure.
 *
 * @param int $budget The pass's own seconds per run.
 * @param float $started Process start, microtime.
 * @param int $limit Process time limit in seconds, 0 for none.
 * @param float $now microtime.
 * @return int
 */
function pg_cron_tick_budget($budget, $started, $limit, $now)
{
    $budget = (int) $budget;
    $limit = (int) $limit;

    if ($limit > 0) {
        $margin = min(15, max(1, (int) floor($limit / 5)));
        $budget = min($budget, (int) floor(((float) $started + $limit - $margin) - (float) $now));
    }

    return max(1, $budget);
}

/**
 * pg_cron_tick_budget() for this process.
 *
 * @param int $budget
 * @return int
 */
function pg_cron_time_left($budget)
{
    $clock = pg_cron_clock();

    return pg_cron_tick_budget($budget, $clock['started'], $clock['limit'], microtime(true));
}

/**
 * The last_run_at that makes a job of $interval due again $seconds from
 * $now; never later than now, so a wait longer than the interval is the
 * interval. Pure.
 *
 * @param int $now
 * @param int $interval
 * @param int $seconds
 * @return int
 */
function pg_cron_due_again_stamp($now, $interval, $seconds)
{
    $now = (int) $now;

    return min($now, $now - (int) $interval + max(0, (int) $seconds));
}

/**
 * Ask for a job to be due again in $seconds rather than after its interval:
 * a resumable pass that stopped at its budget with work left. Its run is
 * moved back now, and pg_cron_dispatch_finished() keeps that instead of
 * stamping the tick. Jobs due longer still go first.
 *
 * @param string $name Catalogue name.
 * @param int $seconds
 * @return void
 */
function pg_cron_due_again($name, $seconds)
{
    $jobs = pg_cron_jobs();

    if (!isset($jobs[$name])) {
        return;
    }

    pg_cron_due_again_noted($name);

    pg_cron_stamp($name, pg_cron_due_again_stamp(time(), (int) $jobs[$name]['interval'], $seconds));
}

/**
 * Names of the jobs that asked to be due again in this process.
 *
 * @param string|null $name A name to add.
 * @return array<int,string>
 */
function pg_cron_due_again_noted($name = null)
{
    static $names = array();

    if ($name !== null) {
        $names[] = (string) $name;
    }

    return $names;
}

/**
 * One batch of a job that writes the repeats that have come due (repeating
 * invoices, repeating expenses). A repeat that fails keeps its date and so
 * stays first in the list: a batch taken up by such repeats alone is taken
 * again further down. 'more' says that repeats are left which the next batch
 * can write; what only fails waits for the next day.
 *
 * @param callable $run Given the most repeats to read; answers the counts
 *                      'written' and 'skipped' and the list 'errors'.
 * @param callable $waiting How many repeats are due now.
 * @param int $batch
 * @return array{written: int, skipped: int, errors: array<int,string>, more: bool}
 */
function pg_cron_due_batch($run, $waiting, $batch = 50)
{
    $batch = max(1, (int) $batch);
    $limit = $batch;

    do {
        $result = $run($limit);
        $done = (int) $result['written'] + (int) $result['skipped'];
        $failed = count($result['errors']);
        $blocked = ($done === 0) && ($failed >= $limit);
        $limit += $batch;
    } while ($blocked);

    $result['more'] = ($done > 0) && ((int) $waiting() > $failed);

    return $result;
}

/**
 * Last completion time per job, keyed by job name.
 *
 * Returns null — not an empty array — when the table does not exist yet, so a
 * caller can tell "nothing recorded" apart from "cannot know" and stay quiet
 * rather than reporting every job as broken on an installation that simply has
 * not been upgraded.
 *
 * @return array<string,int>|null
 */
function pg_cron_last_runs()
{
    if (!pg_schema_has('cron_runs')) {
        return null;
    }

    $runs = array();

    foreach (db_items("SELECT job_name, last_run_at FROM cron_runs") as $row) {
        $runs[$row['job_name']] = (int) $row['last_run_at'];
    }

    return $runs;
}

/**
 * Catalogue of the scheduled jobs this software ships with.
 *
 * One table, three readers: the settings screen builds its switches from it,
 * the maintenance panel builds its health list from it, and the general job
 * dispatches from it. A job present in one of those places and missing from
 * another is the failure this exists to prevent.
 *
 * Keys are the names each script writes through pg_cron_ran(), which is what
 * ties a row in cron_runs back to an entry here.
 *
 * - label       Shown to the operator.
 * - script      File to run, relative to this directory.
 * - interval    How long the dispatcher waits before running it again, in
 *               seconds. Follows the recommended schedule printed next to the
 *               job's command on the settings screen.
 * - stale_after How long the maintenance panel waits before calling a job
 *               that used to finish stalled. Deliberately generous: an alert
 *               that cries wolf teaches the operator to scroll past it.
 * - dispatch    False for the general job, which is the host rather than a
 *               candidate.
 * - lane        Concurrency class for the dispatcher, 'light' or 'heavy'. At
 *               most one job per lane holds a dispatch lock at a time, so a
 *               long heavy job (a backup, a full SEO pass) runs alongside the
 *               short light ones instead of holding them all up, while two
 *               heavy jobs never overlap. Missing means 'light'.
 * - sends       True for a job that sends e-mail, text messages or notices to
 *               people: while work of an assistant waits it is picked before a
 *               job due longer (pg_cron_dispatch_next()). The queues of
 *               job.php itself are worked on every tick and take no turn.
 * - after       Jobs whose result this one reads: while one of them is due it
 *               waits, a day at most (pg_cron_after_wait()).
 * - lock        Optional dispatch lock length in seconds, for a job that can
 *               outlast JOB_DISPATCH_LOCK_SECONDS. The lock is the safety net
 *               for a process killed outright; a lock shorter than the run
 *               would let the next tick start the same job a second time.
 *
 * Order is the display order, and it is also the tie-break used when several
 * jobs are equally overdue - which is why the SEO score job is listed before
 * the structure job, whose input it produces.
 *
 * @return array<string,array>
 */
function pg_cron_jobs()
{
    return array(
        // Two hours: the general job is scheduled every minute and records its
        // run before it dispatches anything, so even a backup that runs for
        // hours in one tick does not hold the stamp back. A site whose host
        // only allows an hourly schedule still finishes well inside it. The
        // operations alert (includes/fn/ops_alerts.php) reads the same
        // number, so the tile and the e-mail agree on when the job counts as
        // stopped.
        'job' => array(
            'label'       => lang('General job'),
            'script'      => 'job.php',
            'interval'    => 60,
            'stale_after' => 7200,
            'dispatch'    => false,
            'lane'        => 'light',
        ),
        'email_campaign_job' => array(
            'label'       => lang('Email Campaigns'),
            'script'      => 'email_campaign_job.php',
            'interval'    => 300,
            'stale_after' => 21600,
            'dispatch'    => true,
            'lane'        => 'light',
            'sends'       => true,
        ),
        'recurring_payment_job' => array(
            'label'       => lang('Recurring payments'),
            'script'      => 'recurring_payment_job.php',
            'interval'    => 86400,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
            'sends'       => true,
        ),
        'membership_job' => array(
            'label'       => lang('Memberships'),
            'script'      => 'membership_job.php',
            'interval'    => 86400,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
            'sends'       => true,
        ),
        'update_exchange_rates' => array(
            'label'       => lang('Exchange rates'),
            'script'      => 'update_exchange_rates.php',
            'interval'    => 86400,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        'update_search_index' => array(
            'label'       => lang('Search index'),
            'script'      => 'update_search_index.php',
            // Hourly: a run between full passes only re-indexes what changed
            // since its row; a full pass starts once a day
            // (pg_search_index_full_due()).
            'interval'    => 3600,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'heavy',
            // A dispatched tick and a panel window request work within a
            // budget (pg_cron_time_left(), SEO_ANALYZE_BUTTON_BUDGET), so the
            // lock is minutes: a run killed outright, which releases nothing,
            // keeps the heavy lane that long, not hours. A command-line run
            // does the whole pass in one process and claims a longer lock of
            // its own (pg_search_index_claim_seconds()). Every start takes
            // the same lock (pg_cron_claim()); an expired one lets a second
            // run start, whose rows the first one's sweep spares
            // (pg_search_index_sweep_sql()).
            'lock'        => 600,
        ),
        'seo_score_job' => array(
            'label'       => lang('SEO scores'),
            'script'      => 'seo_score_job.php',
            'interval'    => 86400,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'heavy',
        ),
        'seo_analyze_job' => array(
            'label'       => lang('HTML structure'),
            'script'      => 'seo_analyze_job.php',
            'interval'    => 86400,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'heavy',
            // Resumable like the accessibility pass: one budget per tick.
            'lock'        => 600,
        ),
        // Records its run (and seo_a11y_job_done) only when a pass reaches
        // the last page; an unfinished pass asks to be due again in a minute
        // (pg_cron_due_again()). A tick works at most its budget, so the lock
        // is minutes, not hours.
        'seo_a11y_job' => array(
            'label'       => lang('Accessibility report'),
            'script'      => 'seo_a11y_job.php',
            'interval'    => 86400,
            'stale_after' => 259200,
            'dispatch'    => true,
            'lane'        => 'heavy',
            'lock'        => 600,
        ),
        // The maintenance scan, the Security Scan's file walk included:
        // reads the disk, so heavy. Hourly, as its own schedule (daily,
        // weekly, monthly or by hand only, pg_maintenance_scan_due()) says
        // whether a tick scans; a tick with nothing due ends at once.
        // Resumable like the accessibility pass: an unfinished run asks to
        // be due again in a minute. It took the place of security_scan_job
        // (pg_cron_job_renamed()).
        'maintenance_scan_job' => array(
            'label'       => lang('Maintenance scan'),
            'script'      => 'maintenance_scan_job.php',
            'interval'    => 3600,
            'stale_after' => 259200,
            'dispatch'    => true,
            'lane'        => 'heavy',
            'lock'        => 600,
        ),
        'auto_backup' => array(
            'label'       => lang('Auto backup'),
            'script'      => 'auto_backup.php',
            'interval'    => 604800,
            'stale_after' => 1209600,
            'dispatch'    => true,
            'lane'        => 'heavy',
            // Extended after every part of the backup and before the remote
            // copy (pg_cron_lock_extend()); a run the server stops frees the
            // lane in minutes, and the next one goes on where it stopped.
            'lock'        => 1200,
        ),
        'waf_ranges_job' => array(
            'label'       => lang('Bot IP lists'),
            'script'      => 'waf_ranges_job.php',
            'interval'    => 86400,
            'stale_after' => 604800,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        // Event notifications wait in a queue until this runs, so its interval
        // is the delay an integration sees between something happening here and
        // hearing about it. A minute is the shortest the dispatcher is worth
        // running at; the queue is empty on a site with no webhooks, which is
        // one indexed read.
        // Runs inline, not in the rotation.
        //
        // The rotation hands out one job per tick, so a webhook would wait its
        // turn behind every other due job in its lane, one tick each. The
        // whole value of a webhook is that it is prompt, and this one is cheap
        // enough not to need a turn: on a site with no subscriptions it is a
        // single indexed read. job.php therefore calls it on every tick, and
        // the dispatcher skips it.
        //
        // It stays a real script as well, so an operator who wants delivery
        // within a minute can point a dedicated cron entry at
        // api_webhook_job.php instead of waiting for the general job.
        'api_webhook_job' => array(
            'label'       => lang('Webhook delivery'),
            'script'      => 'api_webhook_job.php',
            'interval'    => 60,
            'stale_after' => 3600,
            'dispatch'    => true,
            'lane'        => 'light',
            'inline'      => true,
        ),
        // Marketplace synchronisation. In the rotation rather than inline, and
        // that is the difference between it and the two queues above.
        //
        // A webhook is a message and is worth being prompt about; a stock level
        // is a state, and being five minutes behind on it costs nothing that
        // being one minute behind would save. What it does cost is a request
        // against a rate limit counted per minute, and a batch that can carry a
        // thousand products - so running it less often makes the batches larger
        // and the calls fewer, which is the right direction for both sides.
        //
        // stale_after is generous because a shop with no marketplace account
        // has nothing for this to do and should not be told a job is overdue.
        'api_sync_job' => array(
            'label'       => lang('Marketplace synchronisation'),
            'script'      => 'api_sync_job.php',
            'interval'    => 300,
            'stale_after' => 86400,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        // Device notifications wait in the same shape of queue and for the same
        // reason: the request that caused one must not wait on a push service.
        // Runs inline, not in the rotation - a banner that arrives after the
        // operator has already seen the order is not worth sending.
        //
        // The delay an operator feels is this interval plus the wait a chat
        // message serves before it counts as unanswered.
        'push_job' => array(
            'label'       => lang('Device notifications'),
            'script'      => 'push_job.php',
            'interval'    => 60,
            'stale_after' => 3600,
            'dispatch'    => true,
            'lane'        => 'light',
            'inline'      => true,
        ),
        // Queued e-mail (includes/fn/mail_queue.php). Inline, and with no
        // switch: job.php works the queue on every run unconditionally.
        //
        // email() only queues a message while the general job has finished
        // in the last fifteen minutes, and sends it at once otherwise. The
        // queue therefore exists exactly when the general job runs, and the
        // general job is what empties it. A switch an operator could turn off
        // would break that promise: rows would keep being written and never
        // sent. dispatch false keeps it off the settings screen's switches
        // and out of the rotation.
        //
        // mail_job.php remains a script of its own for an operator who wants
        // a dedicated cron entry for mail.
        'mail_job' => array(
            'label'       => lang('Mail queue'),
            'script'      => 'mail_job.php',
            'interval'    => 60,
            'stale_after' => 3600,
            'dispatch'    => false,
            'lane'        => 'light',
            'inline'      => true,
        ),
        // Overdue receivable reminders. Once a day is the finest the setting
        // offers; the script itself decides whether this period's digest is
        // still owed, so the tick it lands on does not matter.
        'erp_overdue_job' => array(
            'label'       => lang('Overdue receivable reminders'),
            'script'      => 'erp_overdue_job.php',
            'interval'    => 86400,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
            'sends'       => true,
        ),
        // The accountant's monthly pack. Daily, and the script decides: it
        // builds last month's pack once, on the first run of a month that
        // finds it missing, and only when the accountant card asks for it.
        'erp_accountant_job' => array(
            'label'       => lang('Accountant pack'),
            'script'      => 'erp_accountant_job.php',
            'interval'    => 86400,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
            'sends'       => true,
            // Last month's pack is built once: a repeat of the month's last
            // days written after it would be left out of it for good.
            'after'       => array('erp_invoice_recurring_job', 'erp_expense_recurring_job'),
        ),
        // Repeating invoices (maintenance contracts, rents): writes each one
        // that has come due. Daily; a visit to the invoice list runs it too.
        'erp_invoice_recurring_job' => array(
            'label'       => lang('Repeating invoices'),
            'script'      => 'erp_invoice_recurring_job.php',
            'interval'    => 86400,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        // Low stock notices: the products newly at or below their minimum,
        // to the bell and the subscribed devices. Hourly, so a sale anywhere
        // is told within the hour; with the notice off, or nothing new, a run
        // is one or two indexed reads. The same run announces the open quotes
        // about to run out (8.58).
        'erp_stock_alert_job' => array(
            'label'       => lang('Low stock and quote notices'),
            'script'      => 'erp_stock_alert_job.php',
            'interval'    => 3600,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
            'sends'       => true,
        ),
        // The daily stock record behind stock planning (erp_stock_days):
        // yesterday's units and stock, the last 14 days counted again, and
        // once the 365 days of sales before the record began. Hourly so the
        // first tick after midnight records the day; once a night is done a
        // run is one indexed read. The first fill resumes across ticks.
        'erp_stock_plan_job' => array(
            'label'       => lang('Daily stock record'),
            'script'      => 'erp_stock_plan_job.php',
            'interval'    => 3600,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        // Repeating expenses (rent, subscriptions): writes each one that has
        // come due. Daily; a visit to the expenses list runs it too.
        'erp_expense_recurring_job' => array(
            'label'       => lang('Repeating expenses'),
            'script'      => 'erp_expense_recurring_job.php',
            'interval'    => 86400,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        // Each finished order's costs and net profit (erp_order_profit):
        // orders marked by a real cost, new orders, then a rolling recheck of
        // the computed ones. Hourly, within a budget per tick; a pass with
        // work left asks to come back in a minute. With Accounting off it
        // reads and writes nothing.
        'erp_order_profit_job' => array(
            'label'       => lang('Order profit'),
            'script'      => 'erp_order_profit_job.php',
            'interval'    => 3600,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        // Repeating workspace tasks, and the requests to Claude and Pinegrap AI
        // that waited. Every five minutes, so a copy due today is handed out in
        // the first minutes of the day and a request held back by a failed call
        // is tried again soon after; a run with nothing due is one indexed read.
        //
        // Scheduled actions are not left to this turn. They are set for a
        // minute, and a turn in the rotation can come late behind a long job,
        // so job.php runs them itself on every tick.
        'workspace_recurring_job' => array(
            'label'       => lang('Repeating tasks'),
            'script'      => 'workspace_recurring_job.php',
            'interval'    => 300,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        // Workspace mailboxes read over IMAP (includes/workspace/mail_fetch.php).
        // Inline and with no switch, like the scheduled actions: job.php reads
        // the boxes on every tick while one has a server, so a customer's mail
        // reaches its channel within a minute and adding a mailbox is all an
        // operator does. A box is read at most once a minute whatever the
        // schedule. dispatch false keeps it off the settings screen's switches
        // and out of the rotation; workspace_mail_job.php stays a script for a
        // dedicated cron entry. stale_after is generous: a site whose last box
        // was removed stops recording runs and should not be told at once.
        'workspace_mail_job' => array(
            'label'       => lang('Incoming e-mail'),
            'script'      => 'workspace_mail_job.php',
            'interval'    => 60,
            'stale_after' => 86400,
            'dispatch'    => false,
            'lane'        => 'light',
            'inline'      => true,
        ),
        // "Update translations" jobs the server engines work (Google Cloud
        // Translation), and the ones left open for a day to close. Every five
        // minutes: a job started from the panel gets twenty seconds there and
        // the rest is finished here; a run with nothing open is one indexed
        // read.
        'translation_job' => array(
            'label'       => lang('Translations'),
            'script'      => 'translation_job.php',
            'interval'    => 300,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        // Google Search Console figures: yesterday's and the few days before,
        // which Google keeps revising. Daily; a site that is not linked to
        // Search Console records the run and calls nothing. Linking puts it in
        // the dispatch list.
        'seo_search_job' => array(
            'label'       => lang('Google Search Console'),
            'script'      => 'seo_search_job.php',
            'interval'    => 86400,
            'stale_after' => 604800,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        // Google Analytics figures for the dashboard card: read again once
        // the kept report is older than PG_GA_TTL. Hourly, so a reading is
        // never much older than the window; a site with no GA4 property chosen
        // records the run and calls nothing. Choosing a property puts it in
        // the dispatch list.
        'google_analytics_job' => array(
            'label'       => lang('Google Analytics'),
            'script'      => 'google_analytics_job.php',
            'interval'    => 3600,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        // Refunds of returns falling due: the staff's bell rings for each
        // return whose refund is due within three days, and once more when it
        // is late. Daily; a run with no goods on their way back is one indexed
        // read. The first return whose goods leave puts it in the dispatch
        // list (pg_return_reminder_job_switch_on()).
        'return_reminder_job' => array(
            'label'       => lang('Return refund reminders'),
            'script'      => 'return_reminder_job.php',
            'interval'    => 86400,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
            'sends'       => true,
        ),
        // Product feeds for shopping agents and Merchant Center: each feed
        // that is on is rebuilt into data/feeds/. Daily, as the platforms
        // read them; a site with no feed on records the run and reads
        // nothing. Switching a feed on puts it in the dispatch list.
        'product_feed_job' => array(
            'label'       => lang('Product feeds'),
            'script'      => 'product_feed_job.php',
            'interval'    => 86400,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        // İYS consent sync (includes/iys/client.php): the e-mail marketing
        // answers of the consent log go to İYS, the refusals recipients gave
        // through İYS come back. Daily, well inside the three business days
        // İYS allows; without an İYS account a run records itself and reads
        // nothing.
        'iys_job' => array(
            'label'       => lang('İYS consent sync'),
            'script'      => 'iys_job.php',
            'interval'    => 86400,
            'stale_after' => 259200,
            'dispatch'    => true,
            'lane'        => 'light',
        ),
        // Parcels a carrier label service opened: each open one is asked
        // where it stands and the answer written back, its arrival
        // announced once (includes/fn/shipment_tracking.php). Hourly; a run
        // asks a hundred parcels at most and starts nothing after ninety
        // seconds, so the light lane is not held, and more open parcels than
        // that are asked in turns over the next runs. Saving a service that
        // can track puts it in the dispatch list; with none on a run records
        // itself and reads nothing.
        'shipment_tracking_job' => array(
            'label'       => lang('Shipment Tracking'),
            'script'      => 'shipment_tracking_job.php',
            'interval'    => 3600,
            'stale_after' => 172800,
            'dispatch'    => true,
            'lane'        => 'light',
            'sends'       => true,
        ),
    );
}

/**
 * Published IP range lists for AI bots, one URL per waf_bot_ranges row.
 *
 * These are the operators' own declarations of every address their bots
 * egress from. OpenAI publishes one file per bot; Anthropic one combined file
 * for ClaudeBot, Claude-User and Claude-SearchBot (the split of intent between
 * those comes from the UA token - the IP only proves origin); Perplexity one
 * file per bot. All share the same shape: {"prefixes":[{"ipv4Prefix":...}]}.
 */
function pg_waf_ai_range_sources()
{
    return array(
        'openai-chatgpt-user' => 'https://openai.com/chatgpt-user.json',
        'openai-searchbot'    => 'https://openai.com/searchbot.json',
        'anthropic-bots'      => 'https://claude.com/crawling/bots.json',
        'perplexity-user'     => 'https://www.perplexity.ai/perplexity-user.json',
    );
}

/**
 * Store one fetched list in its waf_bot_ranges row.
 *
 * @param string $provider
 * @param array  $list address prefixes, or keys of pg_waf_signature_keys()
 */
function pg_waf_bot_ranges_store($provider, array $list)
{
    db(
        "INSERT INTO waf_bot_ranges (provider, fetched_at, prefixes)
         VALUES (
             '" . e($provider) . "',
             " . time() . ",
             '" . e(json_encode($list)) . "')
         ON DUPLICATE KEY UPDATE
             fetched_at = VALUES(fetched_at),
             prefixes = VALUES(prefixes)"
    );
}

/**
 * The thumbprint of an Ed25519 key (RFC 7638 with RFC 8037, appendix A.3),
 * the key id a Web Bot Auth signature names.
 *
 * @param string $x the key's x value, base64url
 * @return string
 */
function pg_waf_signature_thumbprint($x)
{
    return rtrim(strtr(base64_encode(hash('sha256', '{"crv":"Ed25519","kty":"OKP","x":"' . $x . '"}', true)), '+/', '-_'), '=');
}

/**
 * The usable keys of an AI agent's key directory (a JSON Web Key Set), as
 * waf_signature_verdict() reads them. Pure.
 *
 * Only Ed25519 signing keys are kept. The test key printed in RFC 9421 is
 * dropped: its private half is public.
 *
 * @param string $body the directory's answer
 * @return array rows of x, kid, thumb, nbf and exp (0 for none); empty when the answer is not a directory
 */
function pg_waf_signature_keys($body)
{
    $decoded = json_decode((string) $body, true);

    if (!is_array($decoded) || empty($decoded['keys']) || !is_array($decoded['keys']) || count($decoded['keys']) > 64) {
        return array();
    }

    $keys = array();

    foreach ($decoded['keys'] as $key) {
        if (!is_array($key)) {
            continue;
        }

        $key += array('kty' => '', 'crv' => '', 'x' => '', 'kid' => '', 'use' => 'sig', 'alg' => 'EdDSA', 'nbf' => 0, 'exp' => 0);

        if ($key['kty'] !== 'OKP' || $key['crv'] !== 'Ed25519' || $key['use'] !== 'sig'
            || !in_array($key['alg'], array('EdDSA', 'Ed25519'), true)
            || !is_string($key['x']) || !preg_match('/^[A-Za-z0-9_-]{43}$/', $key['x'])
            || $key['x'] === 'JrQLj5P_89iXES9-vFgrIy29clF9CC_oPPsw3c5D0bs'
            || !is_numeric($key['nbf']) || !is_numeric($key['exp'])
        ) {
            continue;
        }

        $keys[] = array(
            'x'     => $key['x'],
            'kid'   => is_string($key['kid']) ? substr($key['kid'], 0, 200) : '',
            'thumb' => pg_waf_signature_thumbprint($key['x']),
            'nbf'   => (int) $key['nbf'],
            'exp'   => (int) $key['exp'],
        );
    }

    return $keys;
}

/**
 * Refresh the stored AI bot IP ranges from the operators' published lists,
 * and the signing keys of the agents of waf_signature_agents() from their key
 * directories. Only addresses written in the code are fetched.
 *
 * waf.php only READS these rows; every outbound fetch lives here, because
 * this function runs from admin screens, the WAF dashboard widgets and the
 * daily cron job - all places where functions.php is loaded and a couple of
 * seconds of network wait is affordable. Nothing in the visitor request path
 * ever waits on a remote server.
 *
 * Failure discipline: a failed or empty fetch leaves the stored row exactly
 * as it was. A stale list still verifies positives correctly (operators grow
 * their lists far more than they shrink them), while overwriting a good list
 * with a bad fetch would instantly misclassify every real AI fetcher as
 * forged. waf_verify_bot_ranges() handles staleness on its own: after 30 days
 * without a refresh a miss stops being treated as proof of forgery.
 *
 * @param  bool $force Skip the attempt throttle and per-row freshness checks
 *                     (the settings-screen button; the daily job passes false)
 * @return array|false Per-provider result rows, or false when unavailable
 */
function pg_waf_refresh_ai_ranges($force = false)
{
    // Schema gate: both objects arrive with 2026.4.4. On an install that took
    // the code without the upgrade this quietly does nothing.
    if (!pg_schema_has('waf_bot_ranges')) {
        return false;
    }

    $has_throttle_column = pg_schema_has('config', 'waf_ai_ranges_checked');

    // Attempt throttle, 6 hours. The callers piggybacking on panel traffic
    // must not turn every dashboard load into four outbound HTTP requests
    // when the lists' servers are down - the timestamp records the ATTEMPT,
    // not the success, so a broken source is retried a few times a day
    // rather than on every page view.
    if (!$force && $has_throttle_column) {
        $checked = (int) db_value("SELECT waf_ai_ranges_checked FROM config");

        if ($checked > time() - 21600) {
            return false;
        }
    }

    if ($has_throttle_column) {
        db("UPDATE config SET waf_ai_ranges_checked = " . time());
    }

    $current = array();
    $rows = db_items("SELECT provider, fetched_at FROM waf_bot_ranges");

    if (is_array($rows)) {
        foreach ($rows as $row) {
            $current[$row['provider']] = (int) $row['fetched_at'];
        }
    }

    $results = array();
    $sources = pg_waf_ai_range_sources();
    $directories = array();

    // Without sodium no signature can be checked, so no key is fetched.
    if (function_exists('waf_signature_supported') && waf_signature_supported()) {
        foreach (waf_signature_agents() as $id => $agent) {
            $provider = waf_signature_provider($id);
            $sources[$provider] = $agent['url'] . '/.well-known/http-message-signatures-directory';
            $directories[$provider] = true;
        }
    }

    foreach ($sources as $provider => $url) {

        $fetched_at = isset($current[$provider]) ? $current[$provider] : 0;

        // Fresh enough for a daily cadence; the button overrides.
        if (!$force && $fetched_at > time() - 72000) {
            $results[$provider] = array('status' => 'fresh', 'fetched_at' => $fetched_at);
            continue;
        }

        // This channel decides who gets to impersonate a search-visible bot,
        // so it verifies TLS like the update channel does (pg_curl_run()).
        // A key directory is never read through a redirect (Web Bot Auth 5.5).
        $answer = pg_curl_run('GET', $url, array(
            'timeout'         => 12,
            'connect_timeout' => 5,
            'follow'          => isset($directories[$provider]) ? 0 : 3,
        ));

        $body  = ($answer['errno'] === 0 && $answer['error'] === '') ? $answer['body'] : false;
        $errno = $answer['errno'];
        $error = $answer['error'];
        $http  = $answer['status'];

        if ($body === false || $http !== 200 || strlen($body) > 1048576) {

            // The reason is carried back to the settings screen. "4 lists
            // failed" with no cause sends the operator hunting blind; "cURL
            // 60" plus the CA-bundle hint names the fix.
            if ($errno) {
                $reason = 'cURL ' . $errno . ': ' . $error;

                if (function_exists('pg_curl_tls_hint')) {
                    $reason .= pg_curl_tls_hint($errno);
                }
            } elseif ($http !== 200) {
                $reason = 'HTTP ' . $http;
            } else {
                $reason = 'oversized response';
            }

            $results[$provider] = array('status' => 'failed', 'fetched_at' => $fetched_at, 'reason' => $reason);
            continue;
        }

        if (isset($directories[$provider])) {
            $keys = pg_waf_signature_keys($body);

            if (!$keys) {
                $results[$provider] = array('status' => 'failed', 'fetched_at' => $fetched_at, 'reason' => 'no valid keys');
                continue;
            }

            pg_waf_bot_ranges_store($provider, $keys);
            $results[$provider] = array('status' => 'updated', 'fetched_at' => time(), 'count' => count($keys));
            continue;
        }

        $decoded = json_decode($body, true);

        if (!is_array($decoded) || empty($decoded['prefixes']) || !is_array($decoded['prefixes'])) {
            $results[$provider] = array('status' => 'failed', 'fetched_at' => $fetched_at, 'reason' => 'invalid JSON');
            continue;
        }

        // Validate every prefix down to inet_pton. The stored list feeds a
        // security decision on the visitor path; a malformed entry must fail
        // here, at fetch time, not there.
        $prefixes = array();

        foreach ($decoded['prefixes'] as $entry) {

            if (!is_array($entry)) {
                continue;
            }

            foreach (array('ipv4Prefix', 'ipv6Prefix') as $key) {

                if (empty($entry[$key]) || !is_string($entry[$key])) {
                    continue;
                }

                $cidr = trim($entry[$key]);
                $parts = explode('/', $cidr, 2);
                $address_bin = @inet_pton($parts[0]);

                if ($address_bin === false) {
                    continue;
                }

                $max_bits = strlen($address_bin) * 8;

                if (isset($parts[1])
                    && (!ctype_digit($parts[1]) || (int) $parts[1] > $max_bits)
                ) {
                    continue;
                }

                $prefixes[$cidr] = $cidr;
            }
        }

        $prefixes = array_values($prefixes);

        // An empty result is a failed fetch wearing a 200 status. Keep the
        // old row. The cap bounds the stored blob against a compromised or
        // broken source - the real lists run between 4 and ~200 entries.
        if (!$prefixes || count($prefixes) > 4096) {
            $results[$provider] = array('status' => 'failed', 'fetched_at' => $fetched_at, 'reason' => 'no valid prefixes');
            continue;
        }

        pg_waf_bot_ranges_store($provider, $prefixes);

        $results[$provider] = array(
            'status'     => 'updated',
            'fetched_at' => time(),
            'count'      => count($prefixes),
        );
    }

    return $results;
}

/**
 * Human wording for a dispatch interval, for the settings screen.
 *
 * A minute, five minutes, a day and a week get a sentence of their own.
 * Anything else shorter than an hour is said in minutes and the rest in
 * hours: rounded to hours, a job that runs every minute was once shown as
 * running once an hour.
 *
 * @param int $seconds
 * @return string
 */
function pg_cron_interval_label($seconds)
{
    $seconds = (int) $seconds;

    if ($seconds <= 60) {
        return lang('every minute');
    }

    if ($seconds == 300) {
        return lang('every 5 minutes');
    }

    if ($seconds < 3600) {
        return lang(array(
            'string' => 'every {var:1} minutes',
            'vars'   => (int) round($seconds / 60),
        ));
    }

    if ($seconds == 86400) {
        return lang('once a day');
    }

    if ($seconds == 604800) {
        return lang('once a week');
    }

    $hours = (int) round($seconds / 3600);

    if ($hours < 1) {
        $hours = 1;
    }

    return lang(array(
        'string' => 'every {var:1} hour{suffix:1}',
        'vars'   => $hours,
        'suffix' => (($hours == 1) ? '' : 's'),
    ));
}

/**
 * Job names the operator has allowed the general job to dispatch.
 *
 * Empty whenever the master switch is off, so a caller never has to check
 * both. The constants come from the config row like every other feature flag,
 * and default to off when the columns are not there yet.
 *
 * @return array<int,string>
 */
function pg_cron_dispatch_list()
{
    return pg_cron_dispatch_names(defined('JOB_DISPATCH_ENABLED') && JOB_DISPATCH_ENABLED, defined('JOB_DISPATCH') ? (string) JOB_DISPATCH : '');
}

/**
 * The job names of a stored selection, a job that took another's place
 * named by its new name (pg_cron_job_renamed()), so a choice made before
 * the change holds. Pure.
 *
 * @param bool   $enabled job_dispatch_enabled
 * @param string $stored  job_dispatch, comma separated
 * @return array<int,string>
 */
function pg_cron_dispatch_names($enabled, $stored)
{
    if (!$enabled || ((string) $stored === '')) {
        return array();
    }

    $renamed = pg_cron_job_renamed();
    $names = array();

    foreach (explode(',', (string) $stored) as $name) {

        $name = trim($name);
        $name = isset($renamed[$name]) ? $renamed[$name] : $name;

        if (($name !== '') && !in_array($name, $names, true)) {
            $names[] = $name;
        }
    }

    return $names;
}

/**
 * The stored job list with a feature's job added, null when there is nothing
 * to write: the job is in it, or the feature was on before, so a job missing
 * from the list is one a person switched off. Pure.
 *
 * @param string $stored job_dispatch, comma separated
 * @param string $job
 * @param bool   $was_on the feature was on before this save
 * @return string|null
 */
function pg_cron_list_with_job($stored, $job, $was_on)
{
    $list = pg_cron_dispatch_names(true, $stored);

    if ($was_on || in_array($job, $list, true)) {
        return null;
    }

    $list[] = $job;

    return implode(',', $list);
}

/**
 * Adds a feature's job to the ones the general job runs when the feature is
 * switched on. A site that schedules each job on its own keeps its own
 * schedule, and a job switched off under Scheduled jobs stays off while its
 * feature stays on. Every switch that brings a job goes through here. The
 * list is read as it is now: one save may switch two features on.
 *
 * @param string $job    a name of pg_cron_jobs()
 * @param bool   $was_on the feature was on before this save
 * @return bool the job is (now) in the list
 */
function pg_cron_job_join($job, $was_on)
{
    if (!pg_schema_has('config', 'job_dispatch')) {
        return false;
    }

    $row = db_item("SELECT job_dispatch_enabled, job_dispatch FROM config LIMIT 1");

    if (!is_array($row) || ((int) ($row['job_dispatch_enabled'] ?? 0) !== 1)) {
        return false;
    }

    $list = pg_cron_list_with_job((string) $row['job_dispatch'], $job, $was_on);

    if ($list === null) {
        return in_array($job, pg_cron_dispatch_names(true, (string) $row['job_dispatch']), true);
    }

    return db("UPDATE config SET job_dispatch = '" . e($list) . "'") !== false;
}

/**
 * Whether a scheduled job has run on this site.
 *
 * @param string $job a name of pg_cron_jobs()
 * @return bool
 */
function pg_cron_job_ran($job)
{
    $runs = pg_cron_last_runs();

    return is_array($runs) && !empty($runs[$job]);
}

/**
 * Jobs that took the place of another: old name => new name. The maintenance
 * scan runs the Security Scan on its own schedule. Pure.
 *
 * @return array<string,string>
 */
function pg_cron_job_renamed()
{
    return array('security_scan_job' => 'maintenance_scan_job');
}

/**
 * Whether the operator switched a particular scheduled job on.
 *
 * The inline jobs need this on its own: they never reach pg_cron_dispatch_next(),
 * which is where the selection normally happens.
 */
function pg_cron_job_is_enabled($name)
{
    return in_array($name, pg_cron_dispatch_list(), true);
}

/**
 * Whether anything runs a dispatchable job, for a setting that states a
 * schedule the job keeps:
 *
 * - 'ok': it runs, or cron_runs is not there to ask.
 * - 'off': the general job starts the jobs and this one is switched off.
 * - 'aside': switched off as well, yet it finished within its last two
 *   intervals: a server task of its own runs it, or it was switched off a
 *   moment ago. cron_runs does not say which.
 * - 'general': switched on, and the general job has not run or has stopped.
 * - 'task': the general job starts no jobs, and no server task of its own has
 *   run it or the last run is too old.
 *
 * Expected and stopped are judged as on the Scheduled Tasks check
 * (pg_ops_cron_expected(), pg_system_status_cron_state()). Pure.
 *
 * @param string                 $name             a key of $jobs
 * @param array                  $jobs             pg_cron_jobs()
 * @param array<string,int>|null $runs             pg_cron_health_last_runs()
 * @param array                  $dispatched       pg_cron_dispatch_list()
 * @param bool                   $dispatch_enabled JOB_DISPATCH_ENABLED
 * @param int                    $now
 * @return array state, last (its last finish, 0 for none)
 */
function pg_cron_job_standing($name, array $jobs, $runs, array $dispatched, $dispatch_enabled, $now)
{
    if (($runs === null) || !isset($jobs[$name])) {
        return array('state' => 'ok', 'last' => 0);
    }

    $last = isset($runs[$name]) ? (int) $runs[$name] : 0;
    $recent = ($last > 0) && (((int) $now - $last) <= (2 * (int) $jobs[$name]['interval']));
    $runs_well = function ($job) use ($jobs, $runs, $now) {
        return pg_system_status_cron_state(isset($runs[$job]) ? (int) $runs[$job] : 0, (int) $jobs[$job]['stale_after'], $now, true) === 'ok';
    };

    if (!pg_ops_cron_expected($name, $jobs[$name], $dispatched, $dispatch_enabled)) {
        $state = $recent ? 'aside' : 'off';
    } elseif ($dispatch_enabled) {
        $state = ($recent || $runs_well('job')) ? 'ok' : 'general';
    } else {
        $state = $runs_well($name) ? 'ok' : 'task';
    }

    return array('state' => $state, 'last' => $last);
}

/**
 * pg_cron_job_standing() of a job as the site stands now.
 *
 * @param string $name
 * @return array state, last
 */
function pg_cron_job_standing_now($name)
{
    return pg_cron_job_standing($name, pg_cron_jobs(), pg_cron_health_last_runs(), pg_cron_dispatch_list(), defined('JOB_DISPATCH_ENABLED') && JOB_DISPATCH_ENABLED, time());
}

/**
 * Whether cron_runs carries the per-job dispatch lock (2026.4.8).
 *
 * Until the upgrade adds the column the dispatcher keeps the site-wide lock in
 * config.job_dispatch_lock_until; reading a column that is not there would end
 * the general job in output_error() on every tick. Asked once per request: the
 * dispatcher and the shutdown handler that releases its lock must agree on
 * which lock was taken.
 *
 * @return bool
 */
function pg_cron_lock_ready()
{
    return pg_schema_has('cron_runs', 'locked_until');
}

/**
 * Run record and dispatch lock per job, keyed by job name.
 *
 * pg_cron_last_runs() answers the health readers with timestamps alone; the
 * dispatcher needs the lock beside each one. locked_until reads as 0 while the
 * column is not there yet.
 *
 * @return array<string,array{last_run_at:int,locked_until:int}>|null Null when
 *         the table does not exist.
 */
function pg_cron_run_rows()
{
    if (!pg_schema_has('cron_runs')) {
        return null;
    }

    $lock_column = pg_cron_lock_ready() ? 'locked_until' : '0 AS locked_until';

    $runs = array();

    foreach (db_items("SELECT job_name, last_run_at, " . $lock_column . " FROM cron_runs") as $row) {
        $runs[$row['job_name']] = array(
            'last_run_at'  => (int) $row['last_run_at'],
            'locked_until' => (int) $row['locked_until'],
        );
    }

    return $runs;
}

/**
 * Dispatch lane of a catalogue entry: 'heavy' when it says so, otherwise
 * 'light', so an entry written without a lane joins the short jobs.
 *
 * @param array $job One pg_cron_jobs() entry.
 * @return string
 */
function pg_cron_lane($job)
{
    return (isset($job['lane']) && ($job['lane'] === 'heavy')) ? 'heavy' : 'light';
}

/**
 * The job each dispatch lane would run next. Pure: no database, no files.
 *
 * A lane is a concurrency class: while any job of a lane holds an unexpired
 * lock, that lane hands out nothing. Otherwise its candidate is the job that
 * has been due longest - the smallest last_run_at plus interval, with the
 * catalogue order deciding a tie because the comparison is strict. A job is
 * due once its interval has passed since it last finished. Due time rather
 * than last run, as between lanes (pg_cron_lane_choice()): a resumable daily
 * pass that asks to come back in a minute (pg_cron_due_again()) carries a
 * stamp almost a day old, and compared on that it beat the hourly search
 * index on every tick until the whole pass had ended.
 *
 * The lock check covers every dispatchable job in $jobs, $allowed or not: a
 * job switched off while it runs is still running, and its lane is still
 * busy. $allowed only narrows who may be chosen; the caller puts there the
 * jobs that are switched on, present on disk and not held back by their own
 * config gate.
 *
 * @param array    $jobs    Catalogue in pg_cron_jobs() form. Reads dispatch,
 *                          inline, interval and lane (missing lane = light).
 * @param array    $runs    name => array('last_run_at' => int, 'locked_until' => int).
 * @param int      $now     Unix time.
 * @param array|null $allowed Names that may be chosen; null for all.
 * @param string[] $first   Names picked before the others while they are due.
 * @return array{light:string|null,heavy:string|null}
 */
function pg_cron_pick($jobs, $runs, $now, $allowed = null, $first = array())
{
    $now = (int) $now;
    $locked = array('light' => false, 'heavy' => false);
    $due = array('light' => array(), 'heavy' => array());

    foreach ($jobs as $name => $job) {

        // The general job is the host, and an inline job is run by job.php
        // itself on every tick; neither takes a turn or a lock here.
        if (empty($job['dispatch']) || !empty($job['inline'])) {
            continue;
        }

        $lane = pg_cron_lane($job);

        $last_run = isset($runs[$name]['last_run_at']) ? (int) $runs[$name]['last_run_at'] : 0;
        $locked_until = isset($runs[$name]['locked_until']) ? (int) $runs[$name]['locked_until'] : 0;

        if ($locked_until > $now) {
            $locked[$lane] = true;
            continue;
        }

        if (($allowed !== null) && !in_array($name, $allowed, true)) {
            continue;
        }

        // A job that also has its own crontab entry writes last_run_at itself,
        // whoever started it, so it never looks overdue here and is never run
        // twice.
        if (($now - $last_run) < (int) $job['interval']) {
            continue;
        }

        $due[$lane][$name] = $last_run + (int) $job['interval'];
    }

    $due = pg_cron_after_wait($jobs, $due, $now);
    $pick = array('light' => null, 'heavy' => null);

    foreach (array('light', 'heavy') as $lane) {

        if ($locked[$lane]) {
            continue;
        }

        $pick[$lane] = pg_cron_due_choice($due[$lane], $first);
    }

    return $pick;
}

/**
 * The due job that goes next: one of $first before every other, and among
 * equals the one due longest, the catalogue order deciding a tie. Pure.
 *
 * @param array    $due   name => the time it became due, in catalogue order
 * @param string[] $first names that go before the others
 * @return string|null null when none is due
 */
function pg_cron_due_choice($due, $first = array())
{
    $ahead = array_intersect_key($due, array_flip($first));
    $selected = null;

    foreach ($ahead ? $ahead : $due as $name => $due_at) {
        if (($selected === null) || ($due_at < $due[$selected])) {
            $selected = $name;
        }
    }

    return $selected;
}

/**
 * The due lists without the jobs that wait for another one that is due
 * ('after' in the catalogue). A day at most, so a job that comes back every
 * minute with work it cannot finish does not hold them for good; one that
 * never ran waits as well. Pure.
 *
 * @param array $jobs pg_cron_jobs()
 * @param array $due  lane => (name => the time it became due)
 * @param int   $now
 * @return array $due
 */
function pg_cron_after_wait($jobs, $due, $now)
{
    $all = array_merge(...array_values($due));

    foreach ($due as $lane => $names) {
        foreach ($names as $name => $due_at) {
            $before = array_intersect_key($all, array_flip($jobs[$name]['after'] ?? array()));

            $never_ran = ($due_at <= (int) $jobs[$name]['interval']);

            if ($before && ($never_ran || (($now - $due_at) < 86400))) {
                unset($due[$lane][$name]);
            }
        }
    }

    return $due;
}

/** Ticks in a row in which the job due longest may be left without its turn, for an assistant's work or a sending job. */
define('PG_CRON_ORDER_MOST', 3);

/** Seconds past its time after which the job due longest goes before both. */
define('PG_CRON_ORDER_LATE', 43200);

/** Ticks in a row in which it goes first for being that late; the next one is the assistants'. */
define('PG_CRON_ORDER_LATE_ROW', 2);

/** The row of config_text with the count; none while it is nought. */
define('PG_CRON_ORDER_ROW', 'cron_order');

/**
 * How many ticks in a row the job due longest was left without its turn, as
 * it stands now: another tick may have changed it while this one waited for
 * an assistant. Below nought: ticks in a row in which it went first for being
 * late (PG_CRON_ORDER_LATE_ROW).
 *
 * @return int
 */
function pg_cron_order_now()
{
    $kept = &pg_config_texts_kept();
    unset($kept[PG_CRON_ORDER_ROW]);

    return (int) pg_config_text(PG_CRON_ORDER_ROW);
}

/**
 * Keeps that count.
 *
 * @param int $count
 * @return void
 */
function pg_cron_order_count($count)
{
    if (pg_cron_order_now() !== (int) $count) {
        pg_config_text_save(PG_CRON_ORDER_ROW, $count ? (string) (int) $count : '');
    }
}

/**
 * Whether the job due longest goes before an assistant's work and before a
 * job that sends. One count for both: two limits side by side would multiply.
 * On a site whose cron runs each hour the ticks alone would let a daily job
 * come days late, so the time it waits counts too, two ticks in a row at most:
 * the assistants' work keeps every third one. Pure.
 *
 * @param int $count  pg_cron_order_now()
 * @param int $waited seconds past its time
 * @return bool
 */
function pg_cron_order_job_first($count, $waited)
{
    return ($count >= PG_CRON_ORDER_MOST) || (($waited >= PG_CRON_ORDER_LATE) && ($count > -PG_CRON_ORDER_LATE_ROW));
}

/**
 * The count after a tick in which that job went first. Pure.
 *
 * @param int $count  pg_cron_order_now()
 * @param int $waited seconds past its time
 * @return int
 */
function pg_cron_order_job_went($count, $waited)
{
    return ($waited >= PG_CRON_ORDER_LATE) ? min(0, (int) $count) - 1 : 0;
}

/**
 * The jobs of the catalogue that send something to people. Pure.
 *
 * @param array $jobs pg_cron_jobs()
 * @return string[]
 */
function pg_cron_senders($jobs)
{
    return array_keys(array_filter($jobs, function ($job) {
        return !empty($job['sends']);
    }));
}

/**
 * Which lane's pick runs in this tick. Both lanes free and both with a job
 * due: the one that has been due longer (last run plus interval) goes first,
 * light on a tie; the other lane is offered again next tick. Due time rather
 * than last run, because a resumable heavy pass that asks to come back in a
 * minute (pg_cron_due_again()) carries a last run a day old, and compared on
 * that it would win every tick while the light jobs waited. Pure.
 *
 * @param array $jobs Catalogue in pg_cron_jobs() form.
 * @param array $runs name => array('last_run_at' => int, ...).
 * @param array $pick pg_cron_pick().
 * @param string[] $first names that go before the others, as given to pg_cron_pick()
 * @return string|null
 */
function pg_cron_lane_choice($jobs, $runs, $pick, $first = array())
{
    if (($pick['light'] === null) || ($pick['heavy'] === null)) {
        return ($pick['light'] !== null) ? $pick['light'] : $pick['heavy'];
    }

    $due = array();

    foreach (array('light', 'heavy') as $lane) {
        $name = $pick[$lane];
        $due[$name] = (isset($runs[$name]['last_run_at']) ? (int) $runs[$name]['last_run_at'] : 0) + (int) $jobs[$name]['interval'];
    }

    return pg_cron_due_choice($due, $first);
}

/**
 * Whether an e-mail campaign has a message to send now: a recipient that is
 * free, or one that waits for the pick at its sending time.
 *
 * @return bool
 */
function pg_cron_campaign_waits()
{
    $free = pg_email_retry_ready()
        ? ' AND (email_recipients.claimed_at = 0) AND (email_recipients.next_attempt_at <= UNIX_TIMESTAMP())'
        : '';

    return (bool) db_value("SELECT email_campaigns.id FROM email_campaigns
        WHERE (email_campaigns.status = 'ready') AND (email_campaigns.start_time <= NOW())
            AND EXISTS (SELECT 1 FROM email_recipients
                WHERE (email_recipients.email_campaign_id = email_campaigns.id) AND (email_recipients.complete = '0')" . $free . ')
        LIMIT 1');
}

/**
 * The jobs that may run in this tick, due or not: switched on, on disk, their
 * own config gate open and not held back by maintenance.
 *
 * @param array    $jobs    pg_cron_jobs()
 * @param string[] $allowed pg_cron_dispatch_list()
 * @return string[]
 */
function pg_cron_candidates($jobs, $allowed)
{
    $candidates = array();

    foreach ($jobs as $name => $job) {

        if (empty($job['dispatch']) || !empty($job['inline'])) {
            continue;
        }

        if (!in_array($name, $allowed, true)) {
            continue;
        }

        if (!file_exists(PG_FUNCTIONS_DIR . '/' . $job['script'])) {
            continue;
        }

        // A job whose config gate is closed would start, log a complaint and
        // exit without doing anything. Skipping it here keeps that noise out
        // of the activity log entirely.
        if (!pg_cron_job_active($name)) {
            continue;
        }

        // Passed over without a stamp while maintenance holds: still due, it
        // runs first once maintenance ends.
        if (pg_cron_waits($name)) {
            continue;
        }

        $candidates[] = $name;
    }

    return $candidates;
}

/**
 * Seconds the job due longest is past its time.
 *
 * @return int|null null when no job is due, 0 where the times are not known
 */
function pg_cron_order_waited()
{
    $allowed = pg_cron_dispatch_list();
    $runs = $allowed ? pg_cron_run_rows() : null;

    if ($runs === null) {
        return null;
    }

    if (!pg_cron_lock_ready()) {
        return 0;
    }

    $jobs = pg_cron_jobs();
    $now = time();
    $name = pg_cron_lane_choice($jobs, $runs, pg_cron_pick($jobs, $runs, $now, pg_cron_candidates($jobs, $allowed)));

    return ($name === null) ? null : pg_cron_overdue($jobs, $runs, $name, $now);
}

/**
 * Seconds a job is past its time. One that never ran has no time to be late
 * against and counts as half a day late: it is always the one due longest, and
 * the jobs behind it would wait for days. Pure.
 *
 * @param array  $jobs pg_cron_jobs()
 * @param array  $runs name => array('last_run_at' => int, ...)
 * @param string $name
 * @param int    $now
 * @return int
 */
function pg_cron_overdue($jobs, $runs, $name, $now)
{
    $last = (int) ($runs[$name]['last_run_at'] ?? 0);

    return ($last > 0) ? max(0, (int) $now - $last - (int) $jobs[$name]['interval']) : PG_CRON_ORDER_LATE;
}

/**
 * Choose the job the general job should run in this tick, and take its lock.
 *
 * Returns a path rather than running anything itself, because the caller has
 * to include it at global scope: included from inside a function, a job's
 * top-level code would execute in that function's local scope and every
 * variable it sets would be invisible to the functions it calls.
 *
 * Still one job per tick, though two lanes may be busy at once. Several of the
 * dispatched scripts call exit() from inside their own flow, and each one is
 * written as a whole request, so two of them cannot be included one after the
 * other in the same process. Parallelism comes from the ticks instead: tick N
 * starts the backup in the heavy lane, tick N+1 finds that lane locked and
 * hands a light job its turn while the backup is still running.
 *
 * After a tick that carried an assistant's work on ($senders_first) a due job
 * that sends goes before one due longer, the campaign job only while it has
 * something to send. How often is for the caller to limit
 * (pg_cron_order_job_first()).
 *
 * @param bool $senders_first
 * @return string Absolute path of the script to include, or '' for nothing.
 */
function pg_cron_dispatch_next($senders_first = false)
{
    $allowed = pg_cron_dispatch_list();

    if (!$allowed) {
        return '';
    }

    if (!pg_cron_lock_ready()) {
        return pg_cron_dispatch_next_legacy();
    }

    // null means the cron_runs table does not exist, and that table is the
    // whole basis of the decision below. Without it every job would look
    // overdue on every tick.
    $runs = pg_cron_run_rows();

    if ($runs === null) {
        return '';
    }

    $jobs = pg_cron_jobs();
    $candidates = pg_cron_candidates($jobs, $allowed);
    $now = time();
    $longest = pg_cron_lane_choice($jobs, $runs, pg_cron_pick($jobs, $runs, $now, $candidates));
    $selected = $longest;

    if ($senders_first) {
        $first = pg_cron_senders($jobs);

        if (!pg_cron_campaign_waits()) {
            $first = array_diff($first, array('email_campaign_job'));
        }

        $selected = pg_cron_lane_choice($jobs, $runs, pg_cron_pick($jobs, $runs, $now, $candidates, $first), $first);

        // The count was raised before the assistants' calls and stays so.
        if ($selected === $longest) {
            pg_cron_order_count(0);
        }
    }

    if ($selected === null) {
        return '';
    }

    if (!pg_cron_claim($selected)) {
        return '';
    }

    // The claim is atomic for the job, the lane check above was a read. Two
    // ticks that read the same moment can claim two different jobs of one
    // lane; whichever sees the other's lock after claiming gives its own
    // back. Both may give back, which runs nothing this tick - the safe
    // direction.
    $lane = pg_cron_lane($jobs[$selected]);
    $lane_mates = array();

    foreach ($jobs as $name => $job) {

        if (($name === $selected) || empty($job['dispatch']) || !empty($job['inline'])) {
            continue;
        }

        if (pg_cron_lane($job) === $lane) {
            $lane_mates[] = "'" . e($name) . "'";
        }
    }

    if ($lane_mates && db_value(
        "SELECT COUNT(*)
         FROM cron_runs
         WHERE
             (job_name IN (" . implode(', ', $lane_mates) . "))
             AND (locked_until > UNIX_TIMESTAMP())")
    ) {
        pg_cron_release($selected);

        return '';
    }

    pg_cron_dispatch_current($selected);

    return PG_FUNCTIONS_DIR . '/' . $jobs[$selected]['script'];
}

/**
 * Seconds a job's lock lasts: its catalogue 'lock', else
 * JOB_DISPATCH_LOCK_SECONDS (an hour when not set), at least a minute. Pure.
 *
 * @param array $jobs pg_cron_jobs()
 * @param string $name
 * @param int|null $default JOB_DISPATCH_LOCK_SECONDS, null when not defined.
 * @return int
 */
function pg_cron_lock_seconds($jobs, $name, $default)
{
    if (isset($jobs[$name]['lock'])) {
        $seconds = (int) $jobs[$name]['lock'];
    } else {
        $seconds = ($default !== null) ? (int) $default : 3600;
    }

    return max(60, $seconds);
}

/**
 * Take a job's lock in cron_runs, whoever starts it: the dispatcher, the
 * panel button or the job's own crontab entry. False when another run holds
 * an unexpired lock. True without taking anything before the 2026.4.8
 * upgrade (no locked_until column) or without the table: nothing to lock in.
 *
 * The lock expires on its own after pg_cron_lock_seconds(), or after
 * $seconds when the caller knows its run is longer than the job's ticks.
 * Release it with pg_cron_release() from a shutdown handler, which runs after
 * a normal end, an exit() and a fatal error; a process killed outright runs
 * none, and a lock nothing can clear would keep the job, and its lane, out
 * for good.
 *
 * @param string $name Catalogue name.
 * @param int|null $seconds Lock length of this claim, at least a minute;
 *                          null for the catalogue's.
 * @return bool
 */
function pg_cron_claim($name, $seconds = null)
{
    if (!pg_cron_lock_ready()) {
        return true;
    }

    $seconds = ($seconds !== null)
        ? max(60, (int) $seconds)
        : pg_cron_lock_seconds(pg_cron_jobs(), $name, defined('JOB_DISPATCH_LOCK_SECONDS') ? JOB_DISPATCH_LOCK_SECONDS : null);

    // Claimed in one statement, because a job that never ran has no row yet
    // and a read followed by a write would let two starts both take it. The
    // new row carries last_run_at 0, which every reader takes for "never ran".
    //
    // With ON DUPLICATE KEY UPDATE, affected rows is 1 for an insert, 2 for an
    // update that changed the row, and 0 when the row was left as it was -
    // here, when the IF() kept an unexpired lock held by another run. Two
    // claims in the same second also see 0 on the second one, because the
    // first one's lock has not expired.
    db(
        "INSERT INTO cron_runs (job_name, last_run_at, locked_until)
         VALUES ('" . e($name) . "', 0, UNIX_TIMESTAMP() + " . (int) $seconds . ")
         ON DUPLICATE KEY UPDATE
             locked_until = IF(locked_until < UNIX_TIMESTAMP(), VALUES(locked_until), locked_until)");

    if (mysqli_affected_rows(db::$con) < 1) {
        return false;
    }

    // The stamp just written is this run's token for pg_cron_release(). Read
    // back at once: nobody else can change it until it expires, a minute at
    // the least.
    pg_cron_lock_stamp($name, (int) db_value("SELECT locked_until FROM cron_runs WHERE job_name = '" . e($name) . "'"));

    return true;
}

/**
 * The lock stamp (cron_runs.locked_until) this request's claim of a job
 * wrote, 0 for none. Stores it when $stamp is given; 0 forgets it.
 *
 * A later claim always writes a later stamp: it can only take a lock whose
 * stamp has passed, and its own lies at least a minute ahead. So the stamp
 * tells this run's lock from the next run's without a column of its own.
 *
 * @param string $name
 * @param int|null $stamp
 * @return int
 */
function pg_cron_lock_stamp($name, $stamp = null)
{
    static $stamps = array();

    if ($stamp !== null) {

        if ((int) $stamp > 0) {
            $stamps[$name] = (int) $stamp;
        } else {
            unset($stamps[$name]);
        }
    }

    return isset($stamps[$name]) ? $stamps[$name] : 0;
}

/**
 * Keep the lock this request's pg_cron_claim() took for another stretch from
 * now: a job that works in parts takes a short lock and extends it after each,
 * so a run the server stops does not hold its lane for hours. A lock that ran
 * out and was taken by another run is left alone.
 *
 * @param string   $name
 * @param int|null $seconds null for the catalogue's
 * @return void
 */
function pg_cron_lock_extend($name, $seconds = null)
{
    static $extended = array();

    $stamp = pg_cron_lock_stamp($name);

    if (($stamp <= 0) || !pg_cron_lock_ready()) {
        return;
    }

    // Once a minute is enough, whatever the size of the parts.
    if (($seconds === null) && isset($extended[$name]) && ((time() - $extended[$name]) < 60)) {
        return;
    }

    $extended[$name] = time();

    $seconds = ($seconds !== null) ? max(60, (int) $seconds) : pg_cron_lock_seconds(pg_cron_jobs(), $name, null);
    $until = (int) db_value("SELECT UNIX_TIMESTAMP()") + $seconds;

    if ($until <= $stamp) {
        return;
    }

    db("UPDATE cron_runs SET locked_until = " . $until . " WHERE (job_name = '" . e($name) . "') AND (locked_until = " . $stamp . ")");

    if (mysqli_affected_rows(db::$con) > 0) {
        pg_cron_lock_stamp($name, $until);
    }
}

/**
 * The statement that gives back the lock carrying $stamp, '' when there is
 * none to give back. Pure.
 *
 * @param string $name
 * @param int $stamp pg_cron_lock_stamp()
 * @return string
 */
function pg_cron_release_query($name, $stamp)
{
    if ((int) $stamp <= 0) {
        return '';
    }

    return "UPDATE cron_runs SET locked_until = 0 WHERE (job_name = '" . e($name) . "') AND (locked_until = " . (int) $stamp . ")";
}

/**
 * Give back the lock this request's pg_cron_claim() took. Only that lock: a
 * run that outlasted its lock finds the row stamped by the next run, which
 * claimed it after expiry, and leaves it alone. Nothing claimed here, or a
 * second call, changes nothing.
 *
 * @param string $name
 * @return void
 */
function pg_cron_release($name)
{
    if (!pg_cron_lock_ready()) {
        return;
    }

    $query = pg_cron_release_query($name, pg_cron_lock_stamp($name));

    if ($query === '') {
        return;
    }

    db($query);

    pg_cron_lock_stamp($name, 0);
}

/**
 * The dispatcher as it works before the 2026.4.8 upgrade: one site-wide lock
 * in config.job_dispatch_lock_until, whatever the job.
 *
 * Kept for an installation that took the code without the upgrade, where
 * cron_runs has no locked_until column to lock per job.
 *
 * @return string Absolute path of the script to include, or '' for nothing.
 */
function pg_cron_dispatch_next_legacy()
{
    $allowed = pg_cron_dispatch_list();

    if (!$allowed) {
        return '';
    }

    // null means the cron_runs table does not exist, and that table is the
    // whole basis of the decision below. Without it every job would look
    // overdue on every tick.
    $runs = pg_cron_last_runs();

    if ($runs === null) {
        return '';
    }

    $jobs = pg_cron_jobs();
    $now = time();
    $due = array();

    foreach ($jobs as $name => $job) {

        if (!$job['dispatch']) {
            continue;
        }

        // An inline job is run by job.php itself, before this choice is made.
        // Leaving it in the rotation would run it twice on the tick it won.
        if (!empty($job['inline'])) {
            continue;
        }

        if (!in_array($name, $allowed, true)) {
            continue;
        }

        if (!file_exists(PG_FUNCTIONS_DIR . '/' . $job['script'])) {
            continue;
        }

        // A job whose config gate is closed would start, log a complaint and
        // exit without doing anything. Skipping it here keeps that noise out
        // of the activity log entirely.
        if (!pg_cron_job_active($name)) {
            continue;
        }

        // Passed over without a stamp while maintenance holds: still due, it
        // runs first once maintenance ends.
        if (pg_cron_waits($name)) {
            continue;
        }

        $last_run = isset($runs[$name]) ? (int) $runs[$name] : 0;

        // A job that also has its own crontab entry writes this timestamp
        // itself, whoever started it, so it never looks overdue here and is
        // never run twice. That is the entire double-run guard - the measure
        // corrects itself and there is no second bookkeeping to keep in step.
        if (($now - $last_run) < (int) $job['interval']) {
            continue;
        }

        $due[$name] = $last_run + (int) $job['interval'];
    }

    if (!$due) {
        return '';
    }

    // Due longest first (last run plus interval), so a rotation forms by
    // itself and nothing starves: compared on the last run alone, a resumable
    // daily pass coming back every minute (pg_cron_due_again()) beat every
    // shorter job until it had ended. Strict comparison keeps the catalogue
    // order on a tie, which is what puts the SEO score job ahead of the
    // structure job on a site where both were just switched on.
    $selected = '';
    $selected_due = 0;

    foreach ($due as $name => $due_at) {

        if (($selected === '') || ($due_at < $selected_due)) {
            $selected = $name;
            $selected_due = $due_at;
        }
    }

    // One dispatched job at a time for the whole site. The general job runs
    // every minute or every few minutes and several of these take longer than
    // that, so without a lock a slow campaign send or a large backup would be
    // started again while the first one is still running.
    //
    // The lock expires on its own. pg_cron_dispatch_finished() releases it at
    // the end of a normal run and after a fatal error, but a process killed
    // outright runs no shutdown handler, and a lock that nothing can clear
    // would stop every tick from then on.
    $lock_seconds = defined('JOB_DISPATCH_LOCK_SECONDS') ? (int) JOB_DISPATCH_LOCK_SECONDS : 3600;

    if ($lock_seconds < 60) {
        $lock_seconds = 60;
    }

    db(
        "UPDATE config
        SET job_dispatch_lock_until = UNIX_TIMESTAMP() + " . (int) $lock_seconds . "
        WHERE job_dispatch_lock_until < UNIX_TIMESTAMP()");

    // Nothing updated means another tick holds the lock. Two ticks landing in
    // the same second also report nothing updated, because the value would be
    // identical - which errs towards running nothing, the safe direction.
    if (mysqli_affected_rows(db::$con) < 1) {
        return '';
    }

    pg_cron_dispatch_current($selected);

    return PG_FUNCTIONS_DIR . '/' . $jobs[$selected]['script'];
}

/**
 * Name of the job the general job is running in this tick.
 *
 * Set once by pg_cron_dispatch_next(); read by the output handler, which has
 * no other way to know whose message it is holding.
 *
 * @param string|null $name
 * @return string
 */
function pg_cron_dispatch_current($name = null)
{
    static $value = '';

    if ($name !== null) {
        $value = (string) $name;
    }

    return $value;
}

/**
 * Output buffer handler for a dispatched job.
 *
 * These scripts are each written to be a whole request, and some of them print
 * an error page and stop when their own settings are missing - the campaign job
 * does exactly that without SMTP settings. Printed from inside the general job
 * that lands in its output: mailed by cron every five minutes on a
 * misconfigured site, or rendered into the page when someone opens job.php in a
 * browser to trigger it by hand.
 *
 * Returning an empty string discards it. A buffer handler is used rather than a
 * shutdown handler because it runs however the buffer ends - a normal return,
 * exit() from the middle of the job's own flow, or a fatal error - and does not
 * depend on the order shutdown handlers were registered in.
 *
 * The message is not lost: it goes to the site log, once a day per job. The
 * job's health signal is unaffected either way, because a script that stops
 * early never reaches its own pg_cron_ran() call and the maintenance panel
 * goes on reporting it as never having finished.
 *
 * @param string $buffer
 * @return string
 */
function pg_cron_dispatch_output($buffer)
{
    $message = trim(preg_replace('/\s+/', ' ', strip_tags((string) $buffer)));

    if ($message === '') {
        return '';
    }

    // A fatal error can end the run with the connection already gone, and
    // there is no reporting anything from here without it.
    if (!isset(db::$con) || !db::$con) {
        return '';
    }

    $name = pg_cron_dispatch_current();

    if ($name === '') {
        return '';
    }

    // Once a day per job, the same throttle the structure job uses for its
    // missing-DOM warning. A job that prints because its own settings are
    // missing prints on every turn, which is 288 identical log lines a day.
    $marker = $name . '_output';
    $last_logged = (int) db_value("SELECT last_run_at FROM cron_runs WHERE job_name = '" . e($marker) . "'");

    if ($last_logged < (time() - 86400)) {

        $jobs = pg_cron_jobs();
        $label = isset($jobs[$name]) ? $jobs[$name]['label'] : $name;

        log_activity(
            lang(array(
                'string' => '{var:1} printed a message while running with the general job: {var:2}',
                'vars'   => array($label, truncate($message, 500)),
            )),
            '');

        pg_cron_ran($marker);
    }

    return '';
}

/**
 * Release the dispatch lock.
 *
 * Registered as a shutdown handler by the general job so that it also runs
 * when the dispatched script calls exit(), which several of them do from
 * inside their own control flow, and when the run ends in a fatal error.
 *
 * Releases the lock pg_cron_dispatch_next() took: the job's own row in
 * cron_runs, or the site-wide one in config before the 2026.4.8 upgrade.
 * Clearing a lock that is already clear changes nothing, so a second call
 * does no harm.
 *
 * @return void
 */
function pg_cron_dispatch_finished()
{
    // Rotation must advance even when the dispatched script declined to run.
    //
    // email_campaign_job.php exits on its config gate BEFORE its own
    // pg_cron_ran() call. With no run ever recorded its last_run stayed at
    // zero, the longest-waiting rule selected it again on every single tick,
    // and every other job starved behind it while the log filled with the
    // same "not activated" line. Ten visits to job.php ran nothing but the
    // general job.
    //
    // Registered as a shutdown function, this runs after a clean finish, an
    // exit() and a fatal alike - so the attempt is recorded here regardless
    // of what the script did. A job that stamps itself is merely re-stamped
    // with the same clock second; a job that declined or crashed waits out
    // its interval instead of monopolising every tick.
    //
    // Only the plain row: the completion marker the health screens read moves
    // only when the job itself calls pg_cron_ran() at its real end. A
    // resumable pass that asked to be due again (pg_cron_due_again()) keeps
    // the time it asked for.
    $name = pg_cron_dispatch_current();

    if (($name !== '') && !in_array($name, pg_cron_due_again_noted(), true)) {
        pg_cron_stamp($name);
    }

    // Stamped above before the lock is released here, so a tick that finds
    // the lock gone also finds the job no longer due and does not start it
    // again.
    if (pg_cron_lock_ready()) {

        if ($name !== '') {
            pg_cron_release($name);
        }

        return;
    }

    db("UPDATE config SET job_dispatch_lock_until = 0");
}

/**
 * Whether the running job script was started in the background.
 *
 * True for a command-line run (the crontab entries the settings screen hands
 * out) and for a script the general job pulled in through the dispatcher,
 * which defines PG_CRON_DISPATCH right before the include. Anything else is an
 * ordinary web request and has to authenticate like a panel screen: the job
 * scripts once skipped that whenever the redirect parameter was absent, so an
 * anonymous GET could run them.
 */
function pg_cron_is_background_run()
{
    return pg_command_line() || defined('PG_CRON_DISPATCH');
}

/**
 * Whether a catalogued job's own config gate would let it do any work.
 *
 * The dispatcher skips inactive jobs instead of starting a script whose first
 * act is to log a complaint and exit, and the settings screen prints the
 * reason next to the job's switch. Only jobs with a hard config gate belong
 * here; everything else is active by definition.
 *
 * This is an optimisation on top of pg_cron_dispatch_finished()'s recorded
 * attempt, not a replacement for it: the two layers fail independently, so a
 * future job with a gate nobody registers here still cannot starve the queue.
 */
function pg_cron_job_active($name)
{
    if ($name === 'email_campaign_job') {
        return email_campaign_job_enabled();
    }

    return true;
}

/**
 * The dispatchable jobs whose own config gate keeps them from working
 * (pg_cron_job_active()), and those waiting for maintenance to end
 * (pg_cron_waits()): the dispatcher passes them over and their script ends at
 * once, so they record no run. The stopped-job checks leave them out.
 *
 * @return array<int,string>
 */
function pg_cron_inactive_jobs()
{
    $inactive = array();

    foreach (pg_cron_jobs() as $name => $job) {
        if (!empty($job['dispatch']) && (!pg_cron_job_active($name) || pg_cron_waits($name))) {
            $inactive[] = $name;
        }
    }

    return $inactive;
}

/**
 * The scheduled sends that wait while maintenance mode holds: each goes to a
 * customer or visitor and calls them to the site, which answers 503 until
 * maintenance ends. Catalogue job names, plus the passes job.php runs
 * itself: 'sms_marketing' (SMS campaigns put in the queue and the queue's
 * marketing lane), 'site_push' (visitor notifications), 'whatsapp_marketing'
 * (the WhatsApp queue's marketing rows, pg_whatsapp_queue_due_condition())
 * 'store_credit_notice' (the credit_expiring mails of pg_credit_mails_run();
 * ended cards are still closed), 'access_ending_notice' (the mails before
 * bought access ends, pg_access_ending_mails_run()), 'stock_notify'
 * (back-in-stock notices and the event waiting list,
 * includes/fn/stock_notify.php), 'volunteer_calls' (shift calls and
 * day-before reminders, pg_volunteer_job_run()) and 'order_proof_reminder'
 * (proofs their buyer has not answered, pg_order_proof_reminders_run()).
 *
 * The abandoned-cart e-mails are e-mail campaigns, sent by
 * email_campaign_job. Housekeeping, backups, syncs, order import, İYS,
 * payments, staff notices and the messages that answer a person's own action
 * (the mail queue, the service SMS lane) keep running.
 *
 * @return array<int,string>
 */
function pg_cron_maintenance_waiting()
{
    return array(
        'email_campaign_job',
        'membership_job',
        'erp_overdue_job',
        'sms_marketing',
        'site_push',
        'whatsapp_marketing',
        'store_credit_notice',
        'access_ending_notice',
        'stock_notify',
        'volunteer_calls',
        'order_proof_reminder',
    );
}

/**
 * Whether a job or pass waits in this run. A waiting job is passed over, not
 * marked: its run record, cursors and queue rows stay as they were, so the
 * first run after maintenance sends from where it stopped. Pure.
 *
 * @param string $name        catalogue job name or pass name
 * @param bool   $maintenance whether maintenance mode holds now
 * @return bool
 */
function pg_cron_waits_in_maintenance($name, $maintenance)
{
    return (bool) $maintenance && in_array((string) $name, pg_cron_maintenance_waiting(), true);
}

/**
 * Whether a pass waits because the shop is switched off: the back-in-stock
 * notices, the expiring store credit mails and those before bought access
 * ends call a customer to a product or a checkout that is not there, and a
 * reminder of a proof to a page the shop's switch closes. Passed
 * over as in maintenance, so the first run with the shop on again sends what
 * is still true. Pure.
 *
 * @param string $name    catalogue job name or pass name
 * @param bool   $shop_on ECOMMERCE
 * @return bool
 */
function pg_cron_waits_for_shop($name, $shop_on)
{
    return !$shop_on && in_array((string) $name, array('stock_notify', 'store_credit_notice', 'access_ending_notice', 'order_proof_reminder'), true);
}

/**
 * pg_cron_waits_in_maintenance() and pg_cron_waits_for_shop() for now.
 *
 * @param string $name
 * @return bool
 */
function pg_cron_waits($name)
{
    return pg_cron_waits_in_maintenance($name, function_exists('pg_maintenance_active') && pg_maintenance_active())
        || pg_cron_waits_for_shop($name, !defined('ECOMMERCE') || (ECOMMERCE == true));
}

/**
 * Ends a job script that waits for maintenance to end (pg_cron_waits())
 * before it does any work or records a run. A person who started it by hand
 * is told why; a dispatched run prints nothing.
 *
 * @param string $name catalogue job name
 * @return void
 */
function pg_cron_wait_for_maintenance($name)
{
    if (!pg_cron_waits($name)) {
        return;
    }

    if (!defined('PG_CRON_DISPATCH')) {
        print lang('Maintenance mode is on: this job waits until maintenance ends.') . "\n";
    }

    exit();
}
