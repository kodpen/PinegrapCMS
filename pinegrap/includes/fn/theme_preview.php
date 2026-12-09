<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page panel's theme and style preview (preview_theme.php,
 * preview_style.php): which theme a request may put into the preview, and
 * whether the theme and style it names still exist.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The theme a preview request asks for. Pure.
 *
 * '' is the "-None-" option (no theme stylesheet); a positive whole number
 * is a theme id, given back as a string as the session has always held it;
 * anything else (not given, 0, "abc", "5x") is null: the caller previews
 * the activated theme instead.
 *
 * @param mixed $value the request's id
 * @return string|null
 */
function pg_theme_preview_requested_id($value)
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }

    $value = trim((string) $value);

    if ($value === '') {
        return '';
    }

    if (!preg_match('/^[0-9]{1,10}$/', $value) || ((int) $value <= 0)) {
        return null;
    }

    return (string) (int) $value;
}

/**
 * Whether a file id is a theme the preview can wear: a design CSS file
 * marked as a theme, as the panel's theme list offers them.
 *
 * @param mixed $id
 * @return bool
 */
function pg_theme_preview_theme_exists($id)
{
    $id = (int) $id;

    if ($id <= 0) {
        return false;
    }

    return (bool) db_value(
        "SELECT id FROM files
        WHERE (id = '" . $id . "') AND (type = 'css') AND (design = '1') AND (theme = '1')");
}

/**
 * Whether a style id names a style that exists.
 *
 * @param mixed $id
 * @return bool
 */
function pg_theme_preview_style_exists($id)
{
    $id = (int) $id;

    return ($id > 0) && (bool) db_value("SELECT style_id FROM style WHERE style_id = '" . $id . "'");
}
