<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The note between the last two requests of an installation made with a
 * design template: includes/install_design_template.php leaves it,
 * includes/install_search_index.php takes it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INSTALL_DESIGN_TEMPLATE') && !defined('PG_INSTALL_SEARCH_INDEX') && !defined('PG_TEST_RUNNER')) {
    exit;
}

function pg_isi_note_path()
{
    return dirname(__FILE__) . '/../data/temp/install_search_index.json';
}

/**
 * Leaves the note.
 *
 * @param string $path
 * @param string $language the site's language, two letters
 * @param int    $now
 * @return string the key to ask with, '' when the note cannot be written
 */
function pg_isi_note_write($path, $language, $now)
{
    $key = bin2hex(random_bytes(16));
    $note = json_encode(array('key' => hash('sha256', $key), 'language' => (string) $language, 'created' => (int) $now));

    return (@file_put_contents($path, $note, LOCK_EX) === false) ? '' : $key;
}

/**
 * Takes the note when the key is its own and it is not an hour old; a wrong
 * key leaves it.
 *
 * @param mixed  $key
 * @param string $path
 * @param int    $now
 * @return string the site's language, '' when there is nothing to do
 */
function pg_isi_note_take($key, $path, $now)
{
    if (!is_string($key) || (preg_match('/^[a-f0-9]{32}$/', $key) !== 1) || !is_file($path)) {
        return '';
    }

    $note = json_decode((string) @file_get_contents($path), true);

    if (!is_array($note) || !isset($note['key'], $note['created']) || !hash_equals((string) $note['key'], hash('sha256', $key))) {
        return '';
    }

    // Two requests with the key: only the one that removes the note runs.
    if (!@unlink($path) || ((int) $note['created'] < $now - 3600)) {
        return '';
    }

    return (isset($note['language']) && is_string($note['language']) && (preg_match('/^[a-z]{2}$/', $note['language']) === 1)) ? $note['language'] : 'en';
}
