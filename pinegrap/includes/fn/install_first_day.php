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

// How long the last screen's "Set up your site" can still sign the
// installing administrator in, in seconds.
function pg_install_first_sign_in_seconds()
{
    return 3600;
}

// What the installation request keeps in the installing browser's session
// for the last screen's "Set up your site": the administrator it created,
// the hash of the key printed into that screen's form, and when it lapses.
// The installation streams its output, so it cannot sign anyone in itself
// (a sign-in renews the session id, which needs headers); the button's own
// request does (includes/install_first_sign_in.php). Empty when there is
// no administrator or no usable key.
function pg_install_first_sign_in_grant($user_id, $key, $now)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !is_string($key) || (strlen($key) < 32)) {
        return array();
    }

    return array(
        'user_id' => $user_id,
        'key' => hash('sha256', $key),
        'until' => (int) $now + pg_install_first_sign_in_seconds(),
    );
}

// The administrator a grant from the session signs in for the posted key,
// or 0: no grant (another browser, or one already used), a lapsed one, or
// a key that is not the one the screen was given.
function pg_install_first_sign_in_user($grant, $key, $now)
{
    if (!is_array($grant) || !isset($grant['user_id'], $grant['key'], $grant['until'])) {
        return 0;
    }

    if (!is_string($key) || ($key === '') || ((int) $grant['until'] < (int) $now)) {
        return 0;
    }

    if (!hash_equals((string) $grant['key'], hash('sha256', $key))) {
        return 0;
    }

    return max(0, (int) $grant['user_id']);
}

// The buttons of a new installation's last screen. With a key, the filled
// "Set up your site" posts it to the sign-in ($sign_in_url) and the quiet
// "View site" opens the site; without one (the backup already had the
// administrator, so the installer created none) the filled button is the
// plain "Control Panel" link. The URLs are printed as given: the caller
// passes them escaped.
function pg_install_last_screen_buttons($key, $sign_in_url, $panel_url, $site_url)
{
    $view_site = '<a class="btn btn-outline theme-secondary" href="' . $site_url . '" target="_blank"><i class="bi bi-eye me-1"></i>' . lang('View site') . '</a>';

    if (!is_string($key) || ($key === '')) {
        return '<div class="d-flex gap-3 flex-wrap mt-3">
            <a class="btn btn-solid theme-primary" href="' . $panel_url . '"><i class="bi bi-arrow-right me-1"></i>' . lang('Control Panel') . '</a>
            ' . $view_site . '
        </div>';
    }

    return '<form class="d-flex gap-3 flex-wrap mt-3" method="post" action="' . $sign_in_url . '">
            <input type="hidden" name="key" value="' . h($key) . '">
            <button type="submit" class="btn btn-solid theme-primary"><i class="bi bi-arrow-right me-1"></i>' . lang('Set up your site') . '</button>
            ' . $view_site . '
        </form>';
}
