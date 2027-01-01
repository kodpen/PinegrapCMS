<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The user the site's files belong to, for a run root started from the
 * command line. What root writes under data/ the web server can no longer
 * change: a scheduled job goes on as the web server's user
 * (pg_site_user_take()), and an installation or upgrade, which may have to
 * write where only root can, hands over what it made when it ends
 * (pg_site_user_hand_over_site()).
 *
 * Loaded by includes/cron_start_wait.php and install/index.php before the
 * software's functions, so it uses PHP and nothing of the software.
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
 * The user a command-line run goes on as, or null to stay as it is. Pure.
 *
 * Only root can change to another user, and only root has to: what it writes
 * under data/ (a picture's sizes, a page's layout, the list of bans) belongs
 * to root and the web server can no longer change it, or write into the
 * folder root made. The owner of data/temp is who the web server writes as;
 * where that is root too there is nobody to change to.
 *
 * @param string    $sapi  PHP_SAPI.
 * @param int|null  $user  The effective user id of this run, null when unknown.
 * @param int|false $owner The owner of data/temp (fileowner()).
 *
 * @return int|null
 */
function pg_site_user_for($sapi, $user, $owner)
{
    return (($sapi === 'cli') && ($user === 0) && is_int($owner) && ($owner > 0)) ? $owner : null;
}

/**
 * Gives the web server's user what an earlier run of root left in one of the
 * folders it writes to. A link is changed itself, never what it points to,
 * and a file with a second name elsewhere is left.
 *
 * @param string $path  The folder.
 * @param int    $owner The user.
 * @param int    $group The group.
 *
 * @return void
 */
function pg_site_user_hand_over($path, $owner, $group)
{
    $entries = @scandir($path);

    foreach (is_array($entries) ? $entries : array() as $name) {
        if (($name === '.') || ($name === '..')) {
            continue;
        }

        $entry = $path . '/' . $name;
        $stat = @lstat($entry);

        if (!is_array($stat)) {
            continue;
        }

        $folder = is_dir($entry) && !is_link($entry);

        if (($stat['uid'] === 0) && ($folder || ($stat['nlink'] === 1))) {
            @lchgrp($entry, $group);
            @lchown($entry, $owner);
        }

        if ($folder) {
            pg_site_user_hand_over($entry, $owner, $group);
        }
    }
}

/**
 * Hands over the folders of data/ that belong to the web server's user, and
 * where data/ is that user's too, a folder root made there as well.
 *
 * @param string $data  The data folder.
 * @param int    $owner The user.
 * @param int    $group The group.
 *
 * @return void
 */
function pg_site_user_hand_over_data($data, $owner, $group)
{
    $theirs = (@fileowner($data) === $owner);

    foreach ((array) @glob($data . '/*', GLOB_ONLYDIR) as $folder) {
        if (is_link($folder)) {
            continue;
        }

        $made = $theirs && (@fileowner($folder) === 0);

        if ($made) {
            @lchgrp($folder, $group);
            @lchown($folder, $owner);
        }

        if ($made || (@fileowner($folder) === $owner)) {
            pg_site_user_hand_over($folder, $owner, $group);
        }
    }
}

/**
 * At the end of an installation or upgrade root ran: what it wrote under
 * data/, the configuration, and the server rules in the web root go to the
 * web server's user, each where the folder it stands in is that user's.
 *
 * @param string $path The software directory.
 *
 * @return void
 */
function pg_site_user_hand_over_site($path)
{
    if (!function_exists('posix_geteuid') || !function_exists('lchown') || !function_exists('lchgrp')) {
        return;
    }

    clearstatcache();
    $data = $path . '/data';
    $owner = pg_site_user_for(PHP_SAPI, posix_geteuid(), @fileowner($data . '/temp'));

    if ($owner === null) {
        return;
    }

    $group = (int) @filegroup($data . '/temp');
    pg_site_user_hand_over_data($data, $owner, $group);

    foreach (array($data . '/config.php', dirname($path) . '/.htaccess', dirname($path) . '/nginx.conf.sample', dirname($path) . '/web.config') as $file) {
        if (is_file($file) && !is_link($file) && (@fileowner($file) === 0) && (@fileowner(dirname($file)) === $owner)) {
            @lchgrp($file, $group);
            @lchown($file, $owner);
        }
    }
}

/**
 * A job root started goes on as the web server's user (pg_site_user_for()),
 * before anything is written. What earlier runs of root left is handed over
 * first, or the job itself could no longer write its own state files; they
 * lie in data/temp after every such run, so the other folders are only walked
 * when one is found there. A folder of data/ with another owner than
 * data/temp is the administrator's own arrangement and stays.
 *
 * Without the posix extension, or where a host disabled these functions, the
 * job runs on as root.
 *
 * @param string $path The software directory.
 *
 * @return bool whether the user was changed
 */
function pg_site_user_take($path)
{
    foreach (array('posix_setuid', 'posix_setgid', 'posix_getpwuid', 'posix_initgroups', 'lchown', 'lchgrp') as $function) {
        if (!function_exists($function)) {
            return false;
        }
    }

    $data = $path . '/data';
    $owner = pg_site_user_for(PHP_SAPI, function_exists('posix_geteuid') ? posix_geteuid() : null, @fileowner($data . '/temp'));

    if ($owner === null) {
        return false;
    }

    $group = (int) @filegroup($data . '/temp');
    $left = false;

    foreach ((array) @glob($data . '/temp/*') as $file) {
        if (@fileowner($file) === 0) {
            $left = true;
            break;
        }
    }

    if ($left) {
        pg_site_user_hand_over_data($data, $owner, $group);
    }

    $account = posix_getpwuid($owner);

    if (is_array($account)) {
        @posix_initgroups($account['name'], $group);
    }

    return posix_setgid($group) && posix_setuid($owner);
}
