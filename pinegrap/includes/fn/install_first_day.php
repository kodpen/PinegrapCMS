<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The installer's "Site name" field on the Administrator step: how the
 * posted value is cleaned, when it is refused, and the two config values
 * a new installation writes from it (the site's title and the
 * organization name). Loaded by install/index.php only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The longest site name, in characters: config.organization_name is
// varchar(100), the narrower of the two columns the name is written to.
function pg_install_site_name_max_length()
{
    return 100;
}

// The posted site name as it is stored: anything but a string is empty,
// control characters (a pasted tab or line break) become spaces, runs of
// white space become one, and the ends are trimmed.
function pg_install_site_name_clean($value)
{
    if (!is_string($value)) {
        return '';
    }

    $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);

    // Not valid UTF-8: preg_replace() returned null.
    if (!is_string($value)) {
        return '';
    }

    return trim((string) preg_replace('/\s+/u', ' ', $value));
}

// Why the site name cannot be taken, or '' when it can. $posted is false
// for a request without the field (a scripted installation, or a backup
// restore whose screen hides it): such a request is never refused here and
// keeps the starter's names.
function pg_install_site_name_refusal($value, $posted)
{
    if ($posted == false) {
        return '';
    }

    $name = pg_install_site_name_clean($value);

    if ($name === '') {
        return lang('Site name is required.');
    }

    if (mb_strlen($name, 'UTF-8') > pg_install_site_name_max_length()) {
        return lang(array('string' => 'The site name can be at most {var:1} characters long.', 'vars' => array(pg_install_site_name_max_length())));
    }

    return '';
}

// The config columns a new installation writes from the site name, after
// the starter site is loaded: column => value. Empty when there is no name,
// so the starter's title and organization name stay.
function pg_install_site_name_values($value)
{
    $name = pg_install_site_name_clean($value);

    if ($name === '') {
        return array();
    }

    $name = mb_substr($name, 0, pg_install_site_name_max_length(), 'UTF-8');

    return array(
        'title' => $name,
        'organization_name' => $name,
    );
}
