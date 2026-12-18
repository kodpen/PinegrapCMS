<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Development mode: on when config.php defines ENVIRONMENT as 'development'
 * or when the Development mode switch of Site Settings > Updates and
 * maintenance is on (a config_text row). While it is on the scripts and
 * styles are served from their sources, the file integrity check is off and
 * the Security Scan raises no alert.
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
 * The config_text name of the switch.
 *
 * @return string
 */
function pg_development_mode_setting_name()
{
    return 'development_mode';
}

/**
 * Whether config.php switches the mode on (ENVIRONMENT = 'development').
 *
 * @return bool
 */
function pg_development_mode_config()
{
    return defined('ENVIRONMENT') && (ENVIRONMENT == 'development');
}

/**
 * The mode from its two sources. Pure.
 *
 * @param bool   $config  config.php says development
 * @param string $setting the stored value of the switch, '1' for on
 * @return bool
 */
function pg_development_mode_from($config, $setting)
{
    return ($config === true) || ((string) $setting === '1');
}

/**
 * The stored value of the switch, read once a request. The read is quiet:
 * the router's error page asks while the database may be gone, so a missing
 * connection, table or row reads as ''.
 *
 * @param bool $reset forget the value read (after a save)
 * @return string
 */
function pg_development_mode_setting($reset = false)
{
    static $value = null;

    if ($reset) {
        $value = null;
        return '';
    }

    if ($value !== null) {
        return $value;
    }

    $value = '';

    if (!class_exists('db') || empty(db::$con)) {
        return $value;
    }

    $result = @mysqli_query(
        db::$con,
        "SELECT value FROM config_text WHERE name = '" . pg_development_mode_setting_name() . "'");

    if ($result instanceof mysqli_result) {
        $row = mysqli_fetch_row($result);
        $value = isset($row[0]) ? (string) $row[0] : '';
    }

    return $value;
}

/**
 * Whether the site runs in development mode.
 *
 * @return bool
 */
function pg_development_mode()
{
    $config = pg_development_mode_config();

    return pg_development_mode_from($config, $config ? '' : pg_development_mode_setting());
}

/**
 * The Site Log line of a change of the mode, as Maintenance mode has its own:
 * the screen's line names only the category saved.
 *
 * @param bool $on the mode after the change
 * @return string
 */
function pg_development_mode_log_line($on)
{
    return $on ? lang('Development mode was switched on.') : lang('Development mode was switched off.');
}

/**
 * Turn the switch on or off and write an audit row when it changed.
 *
 * @param bool $on
 * @return bool false when the write failed
 */
function pg_development_mode_save($on)
{
    $before = pg_development_mode_setting();
    $after = $on ? '1' : '';

    if ($before === $after) {
        return true;
    }

    if (!pg_config_text_save(pg_development_mode_setting_name(), $after)) {
        return false;
    }

    pg_development_mode_setting(true);

    if (function_exists('pg_audit')) {
        pg_audit(
            'update',
            'settings',
            0,
            array('on' => ($before === '1') ? 1 : 0),
            array('on' => $on ? 1 : 0),
            pg_development_mode_setting_name());
    }

    return true;
}
