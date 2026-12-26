<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site log line of an installer request that may meet a database without
 * a site: a load that failed, an unfinished restore that is discarded.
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
 * Writes a site log line when the database has the log table. log_activity()
 * ends the request when its INSERT fails (no table yet, a full disk), and the
 * screen would then show that instead of what the request has to say; here
 * the line is left out.
 *
 * @param string $description
 * @param string $user
 * @return bool whether the line was written
 */
function pg_install_log_activity($description, $user = '')
{
    if (empty(db::$con)) {
        return false;
    }

    $throws = pg_error_throws();

    pg_error_throws(true);

    try {
        if (count(db_values("SHOW TABLES LIKE 'log'")) === 0) {
            return false;
        }

        log_activity($description, $user);

        return true;
    } catch (Exception $e) {
        error_log('Pinegrap: the installer could not write to the site log: ' . $e->getMessage());

        return false;
    } finally {
        pg_error_throws($throws);
    }
}
