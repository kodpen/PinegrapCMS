<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one place a row of the user table is inserted. A new account never
 * takes a number used before: the highest number ever given is kept in the
 * config_text row user_number_highest, and pg_user_insert() gives the next
 * one explicitly instead of leaving it to the table's counter. Loaded with
 * require_once by the files that create an account, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

/** The config_text row that keeps the highest account number ever given. */
const PG_USER_NUMBER_ROW = 'user_number_highest';

/**
 * The number of the next account: above the kept value and above every
 * number in the user table. Pure.
 *
 * @param int|string|null $kept     the highest number ever given
 * @param int|string|null $highest  the highest number in the user table
 * @return int
 */
function pg_user_number_next($kept, $highest)
{
    return max(0, (int) $kept, (int) $highest) + 1;
}

/**
 * The last number a table's counter gave, from its SHOW CREATE TABLE text.
 * Pure.
 *
 * @param string $create_table
 * @return int  0 when the text names no counter
 */
function pg_user_number_from_counter($create_table)
{
    return (preg_match('/\) ENGINE=.*\bAUTO_INCREMENT=(\d+)/', (string) $create_table, $match) === 1)
        ? max(0, (int) $match[1] - 1)
        : 0;
}

/**
 * Whether a column holds an account's number, by its name and type. Pure.
 *
 * @param string $table
 * @param string $column
 * @param string $type  the DATA_TYPE of information_schema.COLUMNS
 * @return bool
 */
function pg_user_number_column($table, $column, $type)
{
    if (!in_array(strtolower((string) $type), array('int', 'bigint', 'mediumint'), true)) {
        return false;
    }

    // A date and the id of a translated record.
    if (in_array($table . '.' . $column, array('pick_wave_orders.ship_by', 'translation_uses.owner_id'), true)) {
        return false;
    }

    return preg_match('/^(.+_)?(user|user_id|by|sender_id)$|^(owner|author|actor|creator|assignee)_id$/', (string) $column) === 1;
}

/**
 * The highest account number the database knows. Reads whole tables, so it
 * is asked only while no value is kept yet.
 *
 * @return int
 */
function pg_user_number_found()
{
    $highest = 0;

    $result = db_q("SHOW CREATE TABLE user");
    $row = $result ? mysqli_fetch_row($result) : null;

    if ($row) {
        $highest = pg_user_number_from_counter($row[1]);
    }

    // Two reads, not a join of the two: for a join, MariaDB opens the tables of
    // every database the account can see.
    $base_tables = array();
    $result = db_q("SELECT TABLE_NAME FROM information_schema.TABLES WHERE (TABLE_SCHEMA = DATABASE()) AND (TABLE_TYPE = 'BASE TABLE')");

    while ($result && ($row = mysqli_fetch_row($result))) {
        $base_tables[$row[0]] = true;
    }

    $result = db_q("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()");

    $tables = array();

    while ($result && ($row = mysqli_fetch_row($result))) {
        if (isset($base_tables[$row[0]]) && pg_user_number_column($row[0], $row[1], $row[2])) {
            // The numbers from the Site keeper's on are nobody's account.
            $tables[$row[0]][] = "MAX(IF(`" . $row[1] . "` >= " . PG_SITE_KEEPER_ID . ", 0, `" . $row[1] . "`))";
        }
    }

    // One read per table, whatever the number of its columns.
    foreach ($tables as $table => $columns) {
        $result = db_q("SELECT " . implode(', ', $columns) . " FROM `" . $table . "`");
        $row = $result ? mysqli_fetch_row($result) : null;

        if ($row) {
            $highest = max($highest, max(array_map('intval', $row)));
        }
    }

    if (pg_schema_has('audit_log')) {
        $highest = max($highest, (int) db_value("SELECT MAX(entity_id) FROM audit_log WHERE entity_type = 'user'"));
    }

    return $highest;
}

/**
 * The kept value, read from the row itself: pg_config_text() answers a
 * second account of the same request with the value of the first.
 *
 * @return int  0 while none is kept or config_text is not there yet
 */
function pg_user_number_kept()
{
    return pg_schema_has('config_text')
        ? (int) db_value("SELECT value FROM config_text WHERE name = '" . PG_USER_NUMBER_ROW . "'")
        : 0;
}

/**
 * Inserts a row into the user table under a number never used before and
 * keeps that number. A failed statement ends the request, as db() does.
 *
 * Accounts created at once take their numbers one after the other under a
 * named lock. The number is kept before the row is written, so a failed
 * insert skips a number rather than leaving one to be given twice; where the
 * lock is not had in time, the primary key refuses the second row.
 *
 * Before the upgrade has made config_text (a restored backup of an older
 * version, a site whose files are newer than its database) nothing can be
 * kept, and the floor is read from the database each time.
 *
 * @param string $columns  the column list without user_id, as SQL
 * @param string $values   the values in the same order, as SQL
 * @return int  the new account's number
 */
function pg_user_insert($columns, $values)
{
    // GET_LOCK names belong to the whole database server, hence the database.
    $lock = "CONCAT('pg_user_number_', MD5(DATABASE()))";
    $locked = ((int) db_value("SELECT GET_LOCK(" . $lock . ", 10)") === 1);

    $kept = pg_user_number_kept();

    if ($kept === 0) {
        $kept = pg_user_number_found();
    }

    $number = pg_user_number_next($kept, db_value("SELECT MAX(user_id) FROM user"));

    // The numbers from there on stand for the Site keeper and for nobody.
    if ($number >= PG_SITE_KEEPER_ID) {
        output_error(lang('No account can be made: the account numbers of this site have run out.'));
    }

    if (pg_schema_has('config_text') && !pg_config_text_save(PG_USER_NUMBER_ROW, (string) $number)) {
        output_error(lang('Query failed.'));
    }

    db("INSERT INTO user (user_id, " . $columns . ") VALUES (" . $number . ", " . $values . ")");

    if ($locked) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }

    return $number;
}
