<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Unsplash: the site's access key, typed on its page of Connections
 * (connections.php?service=unsplash) and kept as the client_id of the
 * connect_apps row of provider "unsplash". The key is Unsplash's public
 * client id: the image editor's From Unsplash and the rich text editor's
 * Unsplash dialog send it from the browser of people who edit images, so it
 * is stored readable and shown back on its page. Without a key neither
 * offers Unsplash.
 *
 * The pure part (a typed key's form) is tested in tests/unsplash_test.php.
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
 * The connect_apps provider key the access key is kept under.
 *
 * @return string
 */
function pg_unsplash_provider()
{
    return 'unsplash';
}

/**
 * A typed access key as it is stored, or '' when it cannot be one: spaces
 * around it are dropped; Unsplash's keys are letters, digits, "-" and "_".
 * Pure.
 *
 * @param mixed $typed
 * @return string
 */
function pg_unsplash_key_clean($typed)
{
    if (!is_string($typed)) {
        return '';
    }

    $typed = trim($typed);

    return preg_match('~^[A-Za-z0-9_-]{20,128}$~D', $typed) ? $typed : '';
}

/**
 * The site's Unsplash access key, '' when none is stored or the row is
 * switched off. Read once per request.
 *
 * @param bool $fresh read the row again (after a save or a removal)
 * @return string
 */
function pg_unsplash_key($fresh = false)
{
    static $key = null;

    if (($key !== null) && !$fresh) {
        return $key;
    }

    $key = '';

    if (!function_exists('pg_connect_schema_ready') || !pg_connect_schema_ready()) {
        return $key;
    }

    $row = db_item(
        "SELECT client_id, enabled
        FROM connect_apps
        WHERE provider = '" . e(pg_unsplash_provider()) . "'");

    if (is_array($row) && ((int) $row['enabled'] === 1)) {
        $key = pg_unsplash_key_clean((string) $row['client_id']);
    }

    return $key;
}

/**
 * Stores the access key, switched on. It needs no encryption key: nothing
 * of it is secret, so the row's secret stays empty.
 *
 * @param string $key     a key pg_unsplash_key_clean() accepted
 * @param int    $user_id
 * @return bool false when the key is not one or the table is missing
 */
function pg_unsplash_key_save($key, $user_id)
{
    $key = pg_unsplash_key_clean($key);

    if (($key === '') || !pg_connect_schema_ready()) {
        return false;
    }

    $provider = e(pg_unsplash_provider());

    $columns = "client_id = '" . e($key) . "',
        secret = '',
        options = '[]',
        enabled = '1',
        updated_user_id = '" . (int) $user_id . "',
        updated_timestamp = UNIX_TIMESTAMP()";

    if (db_value("SELECT COUNT(*) FROM connect_apps WHERE provider = '" . $provider . "'")) {
        $done = db("UPDATE connect_apps SET " . $columns . " WHERE provider = '" . $provider . "'");
    } else {
        $done = db("INSERT INTO connect_apps SET provider = '" . $provider . "', " . $columns);
    }

    pg_unsplash_key(true);

    return ($done !== false);
}

/**
 * Deletes the access key: Unsplash leaves the image editor and the picker.
 *
 * @return void
 */
function pg_unsplash_key_remove()
{
    if (pg_connect_schema_ready()) {
        pg_connect_app_remove(pg_unsplash_provider());
    }

    pg_unsplash_key(true);
}

/**
 * Why the page takes no key on this site, '' when it does: a demonstration
 * site, or a database not upgraded yet.
 *
 * @return string
 */
function pg_unsplash_settings_refusal()
{
    if (function_exists('pg_demo') && pg_demo()) {
        return lang('This is a demonstration site: no Unsplash access key can be set up here.');
    }

    if (!pg_connect_schema_ready()) {
        return lang('The database has not been upgraded yet. Run the software update first.');
    }

    return '';
}
