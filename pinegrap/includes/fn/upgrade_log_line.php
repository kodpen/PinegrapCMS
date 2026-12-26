<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site Log's line of an update made from the upgrade screen. The screen
 * applies one version per request, and a request a proxy cut goes on while
 * the screen asks again: the version the update started from is kept in
 * data/temp, and the request that takes it away writes the line, so an
 * update is named once and with its real start. Loaded by install/index.php.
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
 * @return string
 */
function pg_upgrade_start_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/upgrade_started.json';
}

/**
 * The version the update to $to started from, as kept, or '' when nothing
 * usable is: a note of another update, or of a database that has since been
 * put back to an older version. Pure.
 *
 * @param mixed  $kept    the note's content
 * @param string $version the version in the database
 * @param string $to      the software's version
 * @return string
 */
function pg_upgrade_start_from($kept, $version, $to)
{
    $kept = is_string($kept) ? json_decode($kept, true) : null;

    if (!is_array($kept) || !isset($kept['from'], $kept['to']) || !is_string($kept['from']) || ($kept['from'] === '') || ($kept['to'] !== $to)) {
        return '';
    }

    return version_compare($kept['from'], $version, '<=') ? $kept['from'] : '';
}

/**
 * Keeps the version an update starts from, before a request applies one.
 *
 * @param string $version the version in the database
 * @param string $to      the software's version
 * @param string $path
 * @return bool whether a note is kept for this update
 */
function pg_upgrade_start_keep($version, $to, $path)
{
    if (version_compare($version, $to, '>=')) {
        return is_file($path);
    }

    if (pg_upgrade_start_from(is_file($path) ? file_get_contents($path) : '', $version, $to) !== '') {
        return true;
    }

    return @file_put_contents($path, json_encode(array('from' => $version, 'to' => $to)), LOCK_EX) !== false;
}

/**
 * The version the line of a finished update names as its start, or '' when
 * this request writes no line. The note is taken away by one request only,
 * and that one writes it. Where no note could be kept, the request that
 * applied a version writes it with the version it found.
 *
 * @param bool   $kept    pg_upgrade_start_keep()'s answer
 * @param array  $applied the versions this request applied
 * @param string $version the version this request found in the database
 * @param string $to      the software's version
 * @param string $path
 * @return string
 */
function pg_upgrade_line_from($kept, array $applied, $version, $to, $path)
{
    if (!$kept) {
        return (count($applied) > 0) ? $version : '';
    }

    $from = pg_upgrade_start_from(@file_get_contents($path), $version, $to);

    return @unlink($path) ? $from : '';
}
