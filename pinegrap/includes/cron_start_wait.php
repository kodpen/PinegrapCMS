<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The wait a scheduled job started from the command line keeps before it
 * loads the application, and the user it runs as: a job started by root goes
 * on as the web server's (includes/site_user.php).
 *
 * Sites that share one hosting account run their cron lines on the same
 * schedule (every five minutes), so their jobs start on the same second and
 * each loads the whole application at once: on a small account that is some
 * thirty PHP starts on two cores, and every web request of every site on it
 * slows down. Each install waits a number of seconds fixed for it, taken from
 * its own path, so the starts of the sites on one account are spread. A
 * runner's short time limit (JOB_TIME_LIMIT) shortens the wait.
 *
 * Loaded by job.php, email_campaign_job.php and update_search_index.php
 * before init.php, so it uses PHP and nothing of the software (no database,
 * no lang()). A run from the browser or by URL, a job job.php dispatches in
 * its own process, and a run given the argument --now start at once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_CRON_ENTRY') && !defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Seconds an install waits before a command-line job starts: fixed for the
 * install's path, from 0 to $max. Pure.
 *
 * crc32() is read unsigned (sprintf %u), so a 32-bit PHP, where it can be
 * negative, gives the same seconds as a 64-bit one.
 *
 * @param string $path The software directory.
 * @param int    $max  Longest wait in seconds.
 *
 * @return int
 */
function pg_cron_start_wait_seconds($path, $max = 40)
{
    $max = (int) $max;

    if ($max <= 0) {
        return 0;
    }

    $path = rtrim(str_replace('\\', '/', (string) $path), '/');

    return (int) fmod((float) sprintf('%u', crc32($path)), (float) ($max + 1));
}

/**
 * The longest wait an install may keep: 40 seconds, or a tenth of the
 * runner's limit when the configuration names one (JOB_TIME_LIMIT). With a
 * limit of 30 seconds a longer wait would end the run before the job began.
 * Pure.
 *
 * The text is searched because the configuration is loaded by init.php,
 * after the wait; a line that is commented out is not read.
 *
 * @param string $config The text of data/config.php, '' when there is none.
 *
 * @return int
 */
function pg_cron_start_wait_max($config)
{
    if (preg_match('/^[ \t]*define\(\s*[\'"]JOB_TIME_LIMIT[\'"]\s*,\s*[\'"]?(\d+)/mi', (string) $config, $match) && ((int) $match[1] > 0)) {
        return min(40, (int) floor((int) $match[1] / 10));
    }

    return 40;
}

/**
 * Whether this run keeps the start wait: only a command-line run that was not
 * dispatched by job.php in its own process and was not given --now. Pure.
 *
 * @param string $sapi       PHP_SAPI.
 * @param array  $argv       The command-line arguments.
 * @param bool   $dispatched Whether job.php includes the job (PG_CRON_DISPATCH).
 *
 * @return bool
 */
function pg_cron_start_wait_applies($sapi, $argv, $dispatched)
{
    if (($sapi !== 'cli') || $dispatched) {
        return false;
    }

    if (is_array($argv) && in_array('--now', $argv, true)) {
        return false;
    }

    return true;
}

/**
 * Keep the start wait when this run should, once per process, then note when
 * the job really started (PG_CRON_STARTED). The wait counts in the limit of a
 * runner (JOB_TIME_LIMIT), not in PHP's own (pg_cron_clock_start()).
 *
 * @param string $path The software directory.
 *
 * @return void
 */
function pg_cron_start_wait($path)
{
    if (defined('PG_CRON_STARTED')) {
        return;
    }

    require_once(dirname(__FILE__) . '/site_user.php');
    pg_site_user_take($path);

    $argv = (isset($_SERVER['argv']) && is_array($_SERVER['argv'])) ? $_SERVER['argv'] : array();

    if (pg_cron_start_wait_applies(PHP_SAPI, $argv, defined('PG_CRON_DISPATCH'))) {

        $config = $path . '/data/config.php';
        $seconds = pg_cron_start_wait_seconds($path, pg_cron_start_wait_max(is_file($config) ? (string) @file_get_contents($config) : ''));

        if ($seconds > 0) {
            sleep($seconds);
        }

        define('PG_CRON_STARTED', microtime(true));
    }
}
