<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The marks of a person: what the consent log, the audit trail and an erased
 * record hold in the place of an e-mail address or a phone number
 * (pg_privacy_person_token(), pg_privacy_number_token()). A mark is made with
 * the site's encryption key and cannot be made again from the mark, so a
 * reset of the key keeps the key it takes the place of, sealed with the new
 * one, and a person is looked for by the mark of every key.
 *
 * A kept key serves the marks made with it and nothing else: it is opened
 * here alone and opens no stored value. What is written now carries the mark
 * of the site's own key.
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

// The config_text row of the kept keys: a JSON list of sealed texts.
if (!defined('PG_PERSON_KEYS_ROW')) {
    define('PG_PERSON_KEYS_ROW', 'person_mark_keys');
}

/**
 * The sealed entries of the row. Pure.
 *
 * @param string $raw
 * @return string[]
 */
function pg_person_keys_entries($raw)
{
    $entries = json_decode((string) $raw, true);

    return is_array($entries) ? array_values(array_unique(array_filter($entries, function ($entry) {
        return is_string($entry) && ($entry !== '');
    }))) : array();
}

/**
 * The kept keys a key opens, each once and without that key itself. An entry
 * it does not open is passed over. Pure.
 *
 * @param string $raw  the row
 * @param string $key  the site's key
 * @return string[]
 */
function pg_person_keys_open($raw, $key)
{
    $keys = array();

    foreach (pg_person_keys_entries($raw) as $entry) {
        $kept = pg_sealed_value_open($entry, (string) $key);

        if (is_string($kept) && ($kept !== '') && ($kept !== (string) $key) && !in_array($kept, $keys, true)) {
            $keys[] = $kept;
        }
    }

    return $keys;
}

/**
 * The row as it has to stand before a new key is written into config.php:
 * the entries there are, and beside them the old key and the keys it opens,
 * sealed with the new one. Whichever of the two keys the file holds when the
 * reset is cut short, that one opens all it needs. Pure.
 *
 * @param string $raw
 * @param string $old_key  '' for none
 * @param string $new_key
 * @return string|null  null when a key could not be sealed
 */
function pg_person_keys_with($raw, $old_key, $new_key)
{
    $entries = pg_person_keys_entries($raw);
    $there = pg_person_keys_open($raw, $new_key);

    foreach (array_merge(((string) $old_key === '') ? array() : array((string) $old_key), pg_person_keys_open($raw, $old_key)) as $key) {
        if (($key === (string) $new_key) || in_array($key, $there, true)) {
            continue;
        }

        $sealed = pg_sealed_value_seal($key, (string) $new_key);

        if ($sealed === '') {
            return null;
        }

        $entries[] = $sealed;
        $there[] = $key;
    }

    return $entries ? (string) json_encode($entries) : '';
}

/**
 * The row once the new key is in config.php: without the entries the old key
 * opens, which stand there sealed with the new one as well. An entry neither
 * opens stays. Pure.
 *
 * @param string $raw
 * @param string $old_key
 * @return string
 */
function pg_person_keys_without($raw, $old_key)
{
    $entries = array_values(array_filter(pg_person_keys_entries($raw), function ($entry) use ($old_key) {
        return pg_sealed_value_open($entry, (string) $old_key) === null;
    }));

    return $entries ? (string) json_encode($entries) : '';
}

/**
 * Keeps the old key before a reset writes the new one
 * (pg_encryption_key_reset_write()).
 *
 * @param string $old_key
 * @param string $new_key
 * @return bool  false when it could not be kept: no new key may be written
 */
function pg_person_keys_keep($old_key, $new_key)
{
    if ((string) $old_key === '') {
        return true;
    }

    // Without the table nothing can be kept; without the log there are no
    // answers to lose either.
    if (!pg_schema_has('config_text')) {
        return !pg_consent_log_ready();
    }

    $row = pg_person_keys_with(pg_person_keys_stored(), $old_key, $new_key);

    return ($row !== null) && pg_config_text_save(PG_PERSON_KEYS_ROW, $row);
}

/**
 * Takes the entries of a key that is no longer the site's out of the row:
 * the old one's after a reset, the new one's when it was not written.
 *
 * @param string $key
 */
function pg_person_keys_drop($key)
{
    if (((string) $key === '') || !pg_schema_has('config_text')) {
        return;
    }

    $raw = pg_person_keys_stored();
    $row = pg_person_keys_without($raw, $key);

    if ($row !== $raw) {
        pg_config_text_save(PG_PERSON_KEYS_ROW, $row);
    }
}

/**
 * The row as it is in the database now, past what this request has read.
 *
 * @return string
 */
function pg_person_keys_stored()
{
    return (string) db_value("SELECT value FROM config_text WHERE name = '" . PG_PERSON_KEYS_ROW . "'");
}

/**
 * The marks of some values under the site's key, then those under each kept
 * key: the first is the one a write carries.
 *
 * @param array    $values
 * @param callable $mark  (value, key or null for the site's own) => mark, ''
 *                        for a value that has none
 * @return array  mark => value
 */
function _pg_person_marks(array $values, $mark)
{
    static $opened = array();

    $key = defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '';
    $raw = (($key !== '') && function_exists('pg_config_text')) ? pg_config_text(PG_PERSON_KEYS_ROW) : '';

    if (!isset($opened[$raw])) {
        $opened = array($raw => ($raw === '') ? array() : pg_person_keys_open($raw, $key));
    }

    $marks = array();

    foreach (array_merge(array(null), $opened[$raw]) as $of) {
        foreach ($values as $value) {
            $made = (string) $mark($value, $of);

            if ($made !== '') {
                $marks += array($made => $value);
            }
        }
    }

    return $marks;
}

/**
 * The marks some e-mail addresses may stand under, those of the site's own
 * key first.
 *
 * @param array $emails
 * @return array  mark => address as given
 */
function pg_person_marks_of(array $emails)
{
    return _pg_person_marks($emails, function ($email, $key) {
        return ($key === null) ? pg_privacy_person_token($email) : pg_privacy_person_token($email, $key);
    });
}

/**
 * pg_person_marks_of() as a list.
 *
 * @param array|string $emails
 * @return string[]
 */
function pg_person_marks($emails)
{
    return array_map('strval', array_keys(pg_person_marks_of((array) $emails)));
}

/**
 * The same for phone numbers (pg_sms_number()).
 *
 * @param array $numbers
 * @return array  mark => number as given
 */
function pg_person_number_marks_of(array $numbers)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');

    return _pg_person_marks($numbers, function ($number, $key) {
        return ($key === null) ? pg_privacy_number_token($number) : pg_privacy_number_token($number, $key);
    });
}

/**
 * pg_person_number_marks_of() as a list.
 *
 * @param array|string $numbers
 * @return string[]
 */
function pg_person_number_marks($numbers)
{
    return array_map('strval', array_keys(pg_person_number_marks_of((array) $numbers)));
}

/**
 * The condition of the consent_log rows of an address, '' for none.
 *
 * @param array|string $emails
 * @return string
 */
function pg_person_marks_sql($emails)
{
    $marks = pg_person_marks($emails);

    return $marks ? "person_token IN ('" . implode("', '", array_map('e', $marks)) . "')" : '';
}
