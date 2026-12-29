<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Lets one request at a time do a piece of work that reads, writes and then
 * takes away: the list a record owns, a request kept once for an address, a
 * number that follows the highest one. Two saves of one list that met wrote
 * their rows and then each took the other's away, so the record was left with
 * no list at all; two requests that both looked before either wrote left two
 * rows.
 *
 * A turn is a named lock of the database, so it holds on MyISAM tables too
 * and between two web servers. It ends with the connection when the request
 * stops before giving it back. Loaded by the file that takes a turn
 * (require_once), not by bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Seconds a request waits for its turn.
define('PG_TURN_WAIT', 10);

/**
 * The name of a turn's lock. GET_LOCK names belong to the whole database
 * server, so the database is part of the name; hashed, so it never passes the
 * 64 characters a name may have. Pure.
 *
 * @param string $database
 * @param string $what the work and its record, 'product_bundle_items:7'
 * @return string
 */
function pg_turn_lock_name($database, $what)
{
    return 'pg_turn_' . md5((string) $database . ':' . (string) $what);
}

/**
 * Waits until nobody else does this work. What the work goes by is read after
 * this call: read before it, it may be what the one before has changed. A
 * request that waited PG_TURN_WAIT seconds goes on without the lock, as a
 * save must not be lost to a stuck one.
 *
 * @param string $what the work and its record
 * @return string for pg_turn_give()
 */
function pg_turn_take($what)
{
    $lock = pg_turn_lock_name(defined('DB_DATABASE') ? DB_DATABASE : '', $what);

    return ((int) db_value("SELECT GET_LOCK('" . $lock . "', " . PG_TURN_WAIT . ")") === 1) ? $lock : '';
}

/**
 * Gives the turn to the next one.
 *
 * @param string $lock what pg_turn_take() answered
 */
function pg_turn_give($lock)
{
    if ($lock !== '') {
        db_value("SELECT RELEASE_LOCK('" . $lock . "')");
    }
}
