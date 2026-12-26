<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
include('init.php');

// A background run (crontab, or the general job's dispatcher) has no user.
// Every other request is a web request and must come from a signed-in user
// who may open backups.php, the screen this job stands in for. Without the
// gate an anonymous GET wrote a full database dump and a copy of every file
// into a folder whose name is the current week. Checked before the job is
// recorded as having run, so a refused request does not count as a run.
if (!pg_cron_is_background_run()) {
    $user = validate_user();
    validate_area_access($user, 'manager');
}

// This feature can take a long time to run for a large site,
// so increase the allowed execution time for the PHP script. The limit it
// had is noted first: where it cannot be lifted, the run ends before it.
pg_cron_clock();
pg_ini_set('max_execution_time', 0);
pg_ini_set('memory_limit', '-1');

// Scheduled-task health: recorded here rather than at the end, because the
// backup routine returns from inside its own success branch and the end of
// this script is not reached on a successful run. It is also the honest
// place: what the maintenance panel reports is whether the scheduled task
// fires at all. Whether the extension needed to write a backup is installed
// is a different question, and the settings screen answers that one next to
// this job's command.
pg_cron_ran('auto_backup');

if (!extension_loaded('pdo_mysql') ) {
    echo lang('pdo_mysql.dll is not enabled. Please enable it for Auto Backup feature.');

    // The run was due and could not start: the same failure as a dump that
    // broke half-way, as far as whoever relies on the backup is concerned.
    if (defined('LAST_SOFTWARE_AUTO_BACKUP') && (!defined('SOFTWARE_AUTO_BACKUP') || SOFTWARE_AUTO_BACKUP != false)) {
        pg_ops_alert('backup_failed', lang('pdo_mysql.dll is not enabled. Please enable it for Auto Backup feature.'));
    }

    exit();
}



// One backup at a time, whoever starts it: a crontab line and a manager's
// request take the job's lock in cron_runs as the general job's dispatcher
// does (it has taken it already for a dispatched run, and releases it
// itself). The last backup time is written only when the archive is done,
// so without the lock every start during a long backup found it a day old
// and wrote another full backup of the same week beside the first.
if (defined('LAST_SOFTWARE_AUTO_BACKUP') && (!defined('SOFTWARE_AUTO_BACKUP') || SOFTWARE_AUTO_BACKUP != false)) {

    if (!defined('PG_CRON_DISPATCH')) {
        if (!pg_cron_claim('auto_backup')) {
            exit();
        }

        register_shutdown_function('pg_cron_release', 'auto_backup');
    }

    // Read again under the lock: the value init.php loaded may predate a
    // backup that finished while this request waited to start.
    $last_software_auto_backup = (int) db_value("SELECT last_software_auto_backup FROM config");

    // 0: the job has never run.
    if ($last_software_auto_backup === 0) {
        $last_software_auto_backup = time() - 86401;
    }

    // At most one backup a day, whatever starts the script; one that is not
    // whole yet goes on.
    if (((time() - $last_software_auto_backup) > 86400) || pg_backup_parts_waiting()) {
        software_auto_backup();
    }
}

// One run of the backup (includes/fn/backup_auto.php): it writes as much as
// its time allows, and the next run goes on from there.
function software_auto_backup(){
    // Asked for before the work starts: a run the server stops never gets to
    // ask, and the next one would come a week later.
    pg_cron_due_again('auto_backup', 60);

    $answer = pg_backup_run_auto();

    if (($answer === 'more') || ($answer === 'busy')) {
        return;
    }

    pg_cron_ran('auto_backup');

    // A failed run is logged where it failed; the alert names the same
    // reason (pg_backup_last_error()) to whoever was not reading the log.
    if ($answer === 'failed') {
        $reason = pg_backup_last_error();

        pg_ops_alert('backup_failed', ($reason !== '') ? $reason : lang('The backup could not be written completely. The activity log has the details.'));
    }
}
