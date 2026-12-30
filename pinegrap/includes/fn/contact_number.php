<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one place a row of the contacts table is inserted. A new contact never
 * takes a number used before: the highest number ever given is kept in the
 * config_text row contact_number_highest, and pg_contact_insert() gives the
 * next one explicitly instead of leaving it to the table's counter, which
 * older database servers set back when they restart. Loaded with require_once
 * by the files that create a contact, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The config_text row that keeps the highest contact number ever given. */
const PG_CONTACT_NUMBER_ROW = 'contact_number_highest';

/**
 * The number of the next contact: above the kept value and above every
 * number in the contacts table. Pure.
 *
 * @param int|string|null $kept     the highest number ever given
 * @param int|string|null $highest  the highest number in the contacts table
 * @return int
 */
function pg_contact_number_next($kept, $highest)
{
    return max(0, (int) $kept, (int) $highest) + 1;
}

/**
 * The highest contact number the database knows: in the contacts table, given
 * by its counter, in the audit trail, or left by a deleted contact in a table
 * that keeps its number. Asked only while no value is kept yet.
 *
 * @return int
 */
function pg_contact_number_found()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_number.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    $highest = (int) db_value("SELECT MAX(id) FROM contacts");
    $result = db_q("SHOW CREATE TABLE contacts");
    $row = $result ? mysqli_fetch_row($result) : null;

    if ($row) {
        $highest = max($highest, pg_user_number_from_counter($row[1]));
    }

    if (pg_schema_has('audit_log')) {
        $highest = max($highest, (int) db_value("SELECT MAX(entity_id) FROM audit_log WHERE entity_type = 'contact'"));
    }

    foreach (array_keys(pg_privacy_old_tables()) as $table) {
        if (pg_schema_has($table, 'contact_id')) {
            $highest = max($highest, (int) db_value("SELECT MAX(contact_id) FROM `" . $table . "`"));
        }
    }

    return $highest;
}

/**
 * The kept value, read from the row itself: pg_config_text() answers a
 * second contact of the same request with the value of the first. The read
 * takes the row's lock, so inside a transaction it sees what others kept
 * since the transaction began.
 *
 * @return int  0 while none is kept or config_text is not there yet
 */
function pg_contact_number_kept()
{
    return pg_schema_has('config_text')
        ? (int) db_value("SELECT value FROM config_text WHERE name = '" . PG_CONTACT_NUMBER_ROW . "' FOR UPDATE")
        : 0;
}

/**
 * Inserts a row into the contacts table under a number never used before and
 * keeps that number. The number is the answer: mysqli_insert_id() no longer
 * knows it when this returns.
 *
 * Contacts created at once take their numbers one after the other under a
 * named lock. The number is kept before the row is written, so a failed
 * insert skips a number rather than leaving one to be given twice; where the
 * lock is not had in time, the primary key refuses the second row.
 *
 * Before the upgrade has made config_text (a restored backup of an older
 * version, a site whose files are newer than its database) nothing can be
 * kept, and the floor is read from the database each time.
 *
 * @param string $set         the columns without id, as the SET list of an INSERT
 * @param array  $parameters  the values of its ? placeholders, as db_q() takes
 *                            them; without any, a ? is plain text
 * @return int  the new contact's number. A failed statement answers 0 where
 *              there are parameters, as db_q() does, and ends the request
 *              where there are none, as db() does
 */
function pg_contact_insert($set, array $parameters = array())
{
    // GET_LOCK names belong to the whole database server, hence the database.
    $lock = "CONCAT('pg_contact_number_', MD5(DATABASE()))";
    $locked = ((int) db_value("SELECT GET_LOCK(" . $lock . ", 10)") === 1);

    try {
        $kept = pg_contact_number_kept();

        if ($kept === 0) {
            $kept = pg_contact_number_found();
        }

        $number = pg_contact_number_next($kept, db_value("SELECT MAX(id) FROM contacts"));

        if (pg_schema_has('config_text') && !pg_config_text_save(PG_CONTACT_NUMBER_ROW, (string) $number)) {
            if (!$parameters) {
                output_error(lang('Query failed.'));
            }

            return 0;
        }

        $sql = "INSERT INTO contacts SET id = " . $number . ", " . $set;

        if (!($parameters ? db_q($sql, $parameters) : db($sql))) {
            return 0;
        }
    } finally {
        // Also where a failed statement is thrown and the job goes on.
        if ($locked) {
            db_q("SELECT RELEASE_LOCK(" . $lock . ")");
        }
    }

    return $number;
}
