<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which address the work this site keeps outside itself belongs to: the
 * uploaded files in the object store, the remote backup copies and the
 * calendars written in people's own accounts. A backup restored at another address carries the same
 * accounts, and from the database a copy cannot be told from a site that
 * moved. So after a change of address nothing is written or deleted there
 * until an administrator says that the site itself moved.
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
 * An address in the one form it is kept and compared in: lower case, no
 * "www.", its path behind it. '' without a host name. Pure.
 *
 * @param string $host
 * @param string $path
 * @return string
 */
function pg_outside_address($host, $path)
{
    $host = preg_replace('/^www\./', '', strtolower(trim((string) $host)));

    if ($host === '') {
        return '';
    }

    $path = trim((string) $path, '/');

    return $host . (($path === '') ? '' : '/' . $path);
}

/**
 * Whether outside work waits: an owner is on record and this is another
 * address. A site without a Hostname is not held. Pure.
 *
 * @param string $owner pg_outside_address() on record, '' for none
 * @param string $here  pg_outside_address() of this site
 * @return bool
 */
function pg_outside_differs($owner, $here)
{
    return ((string) $owner !== '') && ((string) $here !== '') && ((string) $owner !== (string) $here);
}

/**
 * What the record holds after the site's address changed: nothing when
 * nothing is kept outside; else the first owner, so a second change before
 * an answer still names the site the work belongs to. Pure.
 *
 * @param string $owner the record now
 * @param string $old   the address before the change
 * @param bool   $used  pg_outside_used()
 * @return string
 */
function pg_outside_after_move($owner, $old, $used)
{
    if (!$used) {
        return '';
    }

    return ((string) $owner !== '') ? (string) $owner : (string) $old;
}

/**
 * This site's address. The path is the stored one: the scheduled task and
 * the web server read the same value there.
 *
 * @return string
 */
function pg_outside_here()
{
    static $path = null;

    if (!defined('HOSTNAME_SETTING')) {
        return '';
    }

    if ($path === null) {
        $path = (string) db_value("SELECT path FROM config");
    }

    return pg_outside_address(HOSTNAME_SETTING, $path);
}

/**
 * The address the outside work belongs to, when that is not this one.
 *
 * @return string '' when nothing waits
 */
function pg_outside_other_site()
{
    $owner = pg_config_text('outside_site');

    return pg_outside_differs($owner, pg_outside_here()) ? $owner : '';
}

/**
 * Asked before outside work is written or deleted. The first time, this
 * address goes on record as its owner.
 *
 * @return bool
 */
function pg_outside_waits()
{
    if (pg_outside_other_site() !== '') {
        return true;
    }

    if ((pg_config_text('outside_site') === '') && (pg_outside_here() !== '')) {
        pg_config_text_save('outside_site', pg_outside_here());
    }

    return false;
}

/**
 * Whether anything is kept outside: a store that is set up, files in one, a
 * calendar written, a remote backup copy in a place two sites would share. Counted by row, not opened: a restored site may lack
 * the key that opens its credentials.
 *
 * @return bool
 */
function pg_outside_used()
{
    $counts = array();

    if (pg_schema_has('connect_apps')) {
        $counts[] = "SELECT COUNT(*) FROM connect_apps WHERE provider = '" . e(pg_os_app_key()) . "'";
    }

    if (pg_schema_has('connect_accounts')) {
        $counts[] = "SELECT COUNT(*) FROM connect_accounts WHERE provider = 'service' AND external_id LIKE 'ws\\_calsync:%'";
    }

    if (pg_schema_has('files', 'storage')) {
        $counts[] = "SELECT COUNT(*) FROM files WHERE storage = 's3'";
    }

    foreach ($counts as $sql) {
        if ((int) db_value($sql) > 0) {
            return true;
        }
    }

    if (!pg_schema_has('config', 'backup_remote_type')) {
        return false;
    }

    // Read here: pg_backup_settings() keeps what it read before a restore.
    $row = db_item("SELECT backup_remote_type, backup_remote_settings FROM config");
    $type = is_array($row) ? pg_backup_remote_type($row['backup_remote_type']) : '';

    return ($type !== '') && pg_backup_remote_shared($type, pg_backup_remote_decode((string) $row['backup_remote_settings'])[$type]);
}

/**
 * The site's address changed (a new Hostname, a backup restored elsewhere).
 *
 * @param string $old_host
 * @param string $old_path
 * @param string $new_host
 * @param string $new_path
 * @return string the address the outside work belongs to, '' when nothing waits
 */
function pg_outside_moved($old_host, $old_path, $new_host, $new_path)
{
    $owner = pg_outside_after_move(
        pg_config_text('outside_site'),
        pg_outside_address($old_host, $old_path),
        pg_outside_used()
    );

    pg_config_text_save('outside_site', $owner);

    return pg_outside_differs($owner, pg_outside_address($new_host, $new_path)) ? $owner : '';
}

/**
 * What the screen says after a move while outside work waits.
 *
 * @param string $owner pg_outside_moved()
 * @return string
 */
function pg_outside_line($owner)
{
    return lang(array('string' => 'The file storage, the remote backup copies and the calendars written in people\'s own accounts still belong to {var:1}, so nothing is sent or deleted there. If the site itself moved, say so under Site address in Site Settings > General; if this is a copy, leave it.', 'vars' => array($owner)));
}

/**
 * An administrator said the site itself moved here: the outside work is
 * this address's from now on.
 *
 * @return void
 */
function pg_outside_take()
{
    pg_config_text_save('outside_site', pg_outside_here());
}
