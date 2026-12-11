<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The System Info page (si.php) and its switch: who may open it, the
 * config_text row "Public System Info page" of Site Settings > Firewall and
 * HTTPS keeps, and the pass/fail lines the database error page shows in the
 * page's place.
 *
 * Off (the default, and whenever the row cannot be read) the page and the
 * PHP information it draws open only for a signed-in Administrator; on, for
 * everybody. The Security Scan reports the switch on as a critical finding
 * (system_info_public, includes/fn/security_scan_accounts.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The config_text row of the switch: '1' on, no row off.
define('PG_SYSTEM_INFO_PUBLIC_SETTING', 'system_info_public');

/**
 * Whether a stored value of the switch means on. Pure.
 *
 * @param mixed $text
 * @return bool
 */
function pg_system_info_public_on($text)
{
    return is_string($text) && (trim($text) === '1');
}

/**
 * Whether the System Info page is open to everybody. Any failure to read
 * the row (no database, no table yet) answers off.
 *
 * @return bool
 */
function pg_system_info_public()
{
    if (!function_exists('pg_config_text')) {
        return false;
    }

    try {
        return pg_system_info_public_on(pg_config_text(PG_SYSTEM_INFO_PUBLIC_SETTING));
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Turn the switch on or off.
 *
 * @param bool $on
 * @return bool false when the row could not be written
 */
function pg_system_info_public_save($on)
{
    return pg_config_text_save(PG_SYSTEM_INFO_PUBLIC_SETTING, $on ? '1' : '');
}

/**
 * Whether a reader may open the System Info page. Pure.
 *
 * @param bool     $public the switch
 * @param int|null $role   the signed-in reader's role, null for nobody signed in
 * @return bool
 */
function pg_system_info_open($public, $role)
{
    if ($public) {
        return true;
    }

    return ($role !== null) && ((int) $role === 0);
}

/**
 * The checks the database error page lists, as label and passed. No line
 * names a version or a path: the page is shown to anybody. Pure.
 *
 * $env keys:
 * - 'php_version': PHP_VERSION
 * - 'mysqli': the mysqli functions exist
 * - 'config_read': config.php gave the database settings
 * - 'connected': the database server answered
 * - 'config_table': the config table was found; null when it could not be asked
 *
 * @param array $env
 * @return array of array(label, ok)
 */
function pg_system_info_error_checks(array $env)
{
    $checks = array(
        array(lang('PHP version is supported'), version_compare((string) ($env['php_version'] ?? ''), '7.1.0', '>=')),
        array(lang('MySQL support in PHP'), !empty($env['mysqli'])),
        array(lang('Configuration file read'), !empty($env['config_read'])),
        array(lang('Database server reached'), !empty($env['connected'])),
    );

    if (!empty($env['connected']) && array_key_exists('config_table', $env) && ($env['config_table'] !== null)) {
        $checks[] = array(lang('Software tables found'), (bool) $env['config_table']);
    }

    return $checks;
}

/**
 * The error page's check lines as HTML.
 *
 * @param array $checks From pg_system_info_error_checks()
 * @return string
 */
function pg_system_info_error_checks_html(array $checks)
{
    $html = '';

    foreach ($checks as $check) {
        $html .= '<li class="d-flex align-items-center gap-2 mb-2"><span class="material-icons ' . ($check[1] ? 'fg-success' : 'fg-danger') . '" aria-hidden="true">' . ($check[1] ? 'check_circle' : 'cancel') . '</span><span>' . h($check[0]) . ': ' . h($check[1] ? lang('Passed') : lang('Failed')) . '</span></li>';
    }

    return ($html !== '') ? '<p class="mt-5">' . h(lang('Server checks')) . ':</p><ul class="list-unstyled mb-3">' . $html . '</ul>' : '';
}
