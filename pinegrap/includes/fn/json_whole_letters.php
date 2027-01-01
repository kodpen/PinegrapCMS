<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A JSON body a browser wrote with half a letter in it. A script cuts a text
 * by UTF-16 units, so an emoji at the cut leaves a lone surrogate escape
 * ("\ud83c"), for which json_decode() refuses the whole body.
 *
 * Loaded by path where a body was refused for it (JSON_ERROR_UTF16), not by
 * functions.php: api.php needs it before the software is loaded.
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
 * A JSON text without the halves of letters outside the basic plane. A pair,
 * and a backslash that is itself escaped, stay as they are. Pure.
 *
 * @param string $json
 * @return string
 */
function pg_json_whole_letters($json)
{
    return (string) preg_replace_callback('/\\\\(?:u[dD][89abAB][0-9a-fA-F]{2}\\\\u[dD][c-fC-F][0-9a-fA-F]{2}|(u[dD][89a-fA-F][0-9a-fA-F]{2})|.)/s', function ($m) {
        return isset($m[1]) ? '' : $m[0];
    }, $json);
}
