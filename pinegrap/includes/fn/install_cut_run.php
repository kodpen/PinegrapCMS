<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A new installation cut between its tables being put in place and its site
 * being ready for the versions (phase 'swapped'): who goes on with it, what
 * the installer says to everybody else, and what the request that goes on
 * finds done. Loaded by install/index.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether the recorded run is a new installation whose tables are in place
 * and whose site is not ready yet. A restored backup never is: its lock
 * belongs to the administrators it brought. Pure.
 *
 * The rename of the tables ends in the database even when PHP is killed
 * while it waits, and is then not recorded: phase 'loaded' with the names it
 * was to rename, and no loaded table left under the restore's prefix.
 *
 * @param array|null $state         pg_restore_state_read()
 * @param array      $starters      the starter sites' folder names
 * @param bool       $tables_waiting loaded tables still wait for the rename
 * @return bool
 */
function pg_install_cut_new_site($state, array $starters, $tables_waiting)
{
    if (!is_array($state) || !isset($state['phase'], $state['folder']) || !is_string($state['folder'])) {
        return false;
    }

    if (!pg_restore_is_baseline($state['folder']) && !in_array($state['folder'], $starters, true)) {
        return false;
    }

    if ($state['phase'] === 'loaded') {
        return !empty($state['swap_tables']) && !$tables_waiting;
    }

    return $state['phase'] === 'swapped';
}

/**
 * pg_install_cut_new_site() for the database this request is connected to.
 *
 * @param array|null $state
 * @param array      $starters
 * @return bool
 */
function pg_install_cut_new_site_here($state, array $starters)
{
    $waiting = is_array($state) && isset($state['phase']) && ($state['phase'] === 'loaded')
        && (count(pg_restore_tables(pg_restore_prefix_new())) > 0);

    return pg_install_cut_new_site($state, $starters, $waiting);
}

/**
 * Whether a posted installation form goes on with the installation that put
 * the site in this database in place: the window that started it, by the
 * rule of pg_restore_upgrade_continues() (the run's id posted and in the
 * session, within the window), into the same database. In phase 'upgrade'
 * for every installation, before it only for a new one ($new_site). Whether
 * the site has an administrator is never asked: an empty user table opens
 * nothing. Pure.
 *
 * @param array|null $state
 * @param bool       $new_site   pg_install_cut_new_site()
 * @param array      $post       the posted form
 * @param mixed      $session_id the id kept in the session
 * @param int        $now
 * @return bool
 */
function pg_install_cut_continues($state, $new_site, array $post, $session_id, $now)
{
    if (!is_array($state) || !isset($state['database'], $state['host'], $post['db_database'], $post['db_host'])) {
        return false;
    }

    if (!is_string($post['db_database']) || !is_string($post['db_host'])
        || (trim($post['db_database']) !== (string) $state['database']) || (trim($post['db_host']) !== (string) $state['host'])) {
        return false;
    }

    if ($new_site) {
        $state['phase'] = 'upgrade';
    }

    return pg_restore_upgrade_continues($state, isset($post['restore_id']) ? $post['restore_id'] : '', $session_id, $now);
}

/**
 * Whether nobody can sign in to the site a cut installation left: true only
 * when the user table was read and holds no administrator.
 *
 * @return bool
 */
function pg_install_cut_without_administrator()
{
    $count = db_value("SELECT COUNT(*) FROM user WHERE user_role = '0'");

    return is_numeric($count) && ((int) $count === 0);
}

/**
 * Whether the installer opened by an administrator says that the site's
 * installation was cut before it was ready: for a day, the time an owed
 * design is kept too. Pure.
 *
 * @param array|null $state
 * @param bool       $new_site
 * @param int        $now
 * @return bool
 */
function pg_install_cut_told($state, $new_site, $now)
{
    return $new_site && is_array($state) && isset($state['updated']) && (((int) $now - (int) $state['updated']) <= 86400);
}

/**
 * The software's tables an earlier site left in the database, which the
 * request that renamed the new ones did not get to drop. Asked before any
 * version ran, so a table the installation did not load is not its own. Pure.
 *
 * @param array $state
 * @param array $system_tables every table the software creates
 * @param array $live          the tables in the database
 * @return array
 */
function pg_install_cut_leftovers(array $state, array $system_tables, array $live)
{
    if (!isset($state['phase']) || ($state['phase'] !== 'swapped') || empty($state['swapped_tables'])) {
        return array();
    }

    return array_values(array_diff(array_intersect($system_tables, $live), (array) $state['swapped_tables']));
}

/**
 * Drops them.
 *
 * @param array $state
 * @param array $system_tables
 * @return int tables dropped
 */
function pg_install_cut_drop_leftovers(array $state, array $system_tables)
{
    $dropped = 0;

    foreach (pg_install_cut_leftovers($state, $system_tables, pg_restore_tables('')) as $table) {
        if (@mysqli_query(db::$con, 'DROP TABLE IF EXISTS `' . str_replace('`', '``', $table) . '`')) {
            $dropped++;
        }
    }

    return $dropped;
}

/**
 * What to do with an installation nobody can sign in to, as markup: the
 * window it was started in, else a new start by who can reach the database
 * or the server's files.
 *
 * @return string
 */
function pg_install_cut_way_on()
{
    return '<p>' . h(lang('If the window it was started in is still open, go back to it: for an hour it can go on from where it stopped.')) . '</p>'
        . '<p>' . h(lang('Otherwise start the installation again. Empty the database, or delete the content of the data/config.php file on the server, then refresh this page. The installation asks for the user name and password of the database.')) . '</p>';
}

/**
 * Marks the run of a progress file as alive for as long as this request
 * lives: the lock beside the file goes with the process, however it ends. A
 * browser is never told that an answer was cut off (its frame stays at
 * "loading"), so this is how the screen finds out. Each run writes a word of
 * its own, which tells its end from the end of the run before it.
 *
 * @param string $progress_file full path of install_progress_<id>.json
 * @return resource|null the lock to keep, null where files cannot be locked
 */
function pg_install_run_hold($progress_file)
{
    $file = $progress_file . '.lock';
    $handle = @fopen($file, 'c');

    if ($handle === false) {
        return null;
    }

    $would_block = 0;

    if (!@flock($handle, LOCK_EX | LOCK_NB, $would_block)) {
        fclose($handle);

        // Without a lock the file would read as a run that has ended.
        if (!$would_block) {
            @unlink($file);
        }

        return null;
    }

    ftruncate($handle, 0);
    fwrite($handle, bin2hex(random_bytes(6)));
    fflush($handle);

    return $handle;
}

/**
 * The run a progress file belongs to: its word, and whether it is gone.
 *
 * @param string $progress_file
 * @return array array('run' => string, 'gone' => bool); '' and false where
 *               nothing is known
 */
function pg_install_run_state($progress_file)
{
    $file = $progress_file . '.lock';
    $handle = is_file($file) ? @fopen($file, 'r') : false;

    if ($handle === false) {
        return array('run' => '', 'gone' => false);
    }

    $gone = @flock($handle, LOCK_SH | LOCK_NB);
    $run = (string) @fread($handle, 32);
    fclose($handle);

    // An empty word is a run that has the file open and not written it yet.
    $known = (preg_match('/^[a-f0-9]{12}$/', $run) === 1);

    return array('run' => $known ? $run : '', 'gone' => $known && $gone);
}

/**
 * The progress file's text as the screen gets it, with the state of its run.
 *
 * @param string $contents
 * @param array  $run      pg_install_run_state()
 * @return string
 */
function pg_install_progress_answer($contents, array $run)
{
    $progress = json_decode((string) $contents, true);

    return is_array($progress) ? (string) json_encode($progress + $run) : (string) $contents;
}
