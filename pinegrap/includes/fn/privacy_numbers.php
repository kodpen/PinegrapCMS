<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whose the records of a phone number are in a personal data request. A
 * number is shared when a contact with another name has it, or when it is
 * marked (includes/fn/privacy_left_behind.php). The records that carry only
 * a shared number are taken with a tick of their own; the others go by the
 * contact, account or name they carry (pg_privacy_row_is_meant()). Who else
 * has the number is never listed. Numbers are read as the text messages read
 * them (pg_sms_number()).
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
 * The mark of a phone number: as pg_privacy_person_token() for an address,
 * with a prefix of its own. Pure but for the key.
 *
 * @param mixed       $number  pg_sms_number()
 * @param string|null $key     ENCRYPTION_KEY when null
 * @return string  '' for no number, or without a key
 */
function pg_privacy_number_token($number, $key = null)
{
    $number = is_scalar($number) ? (string) $number : '';

    if ($key === null) {
        $key = defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '';
    }

    return ((preg_match('/^[1-9]\d{7,14}$/D', $number) === 1) && ((string) $key !== '')) ? hash_hmac('sha256', 'number:' . $number, (string) $key) : '';
}

/**
 * Where records are found by some values, as the erasure finds them: table,
 * column and the scope list it is compared with (pg_privacy_erase_tables()).
 *
 * @param string[] $keys  phones, emails, tokens, feedback_hashes
 * @return array[]  table, column, key
 */
function pg_privacy_value_places(array $keys)
{
    $places = array();

    foreach (pg_privacy_erase_tables() as $name => $spec) {
        foreach ($spec['find'] as $column => $key) {
            $table = $spec['table'] ?? $name;

            if (in_array($key, $keys, true) && pg_schema_has($table, $column)) {
                $places[$table . '.' . $column] = array($table, $column, $key);
            }
        }
    }

    return array_values($places);
}

/**
 * The records of some numbers, each with the number and whose it is.
 *
 * @param string[] $numbers
 * @return array[]  table, id, number, contact_id, user_id, name
 */
function pg_privacy_number_rows(array $numbers)
{
    $of_hash = array();
    $rows = array();

    foreach ($numbers as $number) {
        foreach (pg_feedback_person_hashes(array((string) $number)) as $hash) {
            $of_hash[$hash] = (string) $number;
        }
    }

    foreach (pg_privacy_value_places(array('phones', 'feedback_hashes')) as $place) {
        list($table, $column, $key) = $place;
        $hashed = ($key === 'feedback_hashes');

        foreach (_pg_privacy_address_rows($table, $column, $hashed ? array_map('strval', array_keys($of_hash)) : array_map('strval', $numbers)) as $row) {
            $row['table'] = $table;
            $row['number'] = $hashed ? (string) ($of_hash[$row['value']] ?? '') : (string) $row['value'];
            $rows[] = $row;
        }
    }

    return $rows;
}

/**
 * The statement reading the contacts whose phones may be one of some
 * numbers. No index serves it: the phones are stored as typed. Asked for a
 * few numbers, the last digits in their order are looked for first, which
 * costs a fraction of taking the separators out of every phone; for many it
 * would cost more. Pure.
 *
 * @param string[] $numbers
 * @return string  '' for none
 */
function pg_privacy_number_holders_query(array $numbers)
{
    $variants = array();
    $tails = array();

    foreach ($numbers as $number) {
        $variants = array_merge($variants, pg_sms_number_variants((string) $number));
        // No form of a number is shorter than its last five digits.
        $tails[] = "'%" . implode('%', str_split(substr((string) $number, -5))) . "%'";
    }

    if (!$variants) {
        return '';
    }

    $in = " IN ('" . implode("', '", array_map('e', array_unique($variants))) . "')";
    $any = array();

    foreach (array('mobile_phone', 'home_phone', 'business_phone') as $column) {
        $first = (count($numbers) <= 5) ? " AND ((" . $column . " LIKE " . implode(") OR (" . $column . " LIKE ", $tails) . "))" : '';
        $any[] = "((" . $column . " <> '')" . $first . " AND (" . pg_sms_number_sql($column) . $in . "))";
    }

    return "SELECT id, first_name, last_name, mobile_phone, home_phone, business_phone, home_country, business_country FROM contacts WHERE " . implode(' OR ', $any);
}

/**
 * The contacts that have one of some numbers, each phone read by the
 * contact's own country.
 *
 * @param string[] $numbers
 * @return array  number => contacts rows
 */
function pg_privacy_number_holders(array $numbers)
{
    $holders = array();

    foreach (array_chunk(array_values(array_unique(array_map('strval', $numbers))), 500) as $chunk) {
        $query = pg_privacy_number_holders_query($chunk);

        foreach (($query !== '') ? (array) db_items($query) : array() as $row) {
            foreach (array_intersect(pg_privacy_export_phones(array($row)), $chunk) as $number) {
                $holders[$number][] = $row;
            }
        }
    }

    return $holders;
}

/**
 * The person's own numbers: their contacts' and their orders'.
 *
 * @param array $found  person, contacts, meant
 * @return string[]
 */
function pg_privacy_person_numbers(array $found)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');
    $meant = pg_privacy_whose($found);
    $scope = array('meant' => $meant, 'contact_ids' => $found['person']['contact_ids'], 'user_ids' => $found['person']['user_ids'], 'emails' => $found['person']['emails'])
        + pg_privacy_old_scope($found) + array('own' => array('emails' => $meant['own']));
    $where = _pg_privacy_export_in('id', pg_privacy_erase_order_ids($scope));

    return pg_privacy_export_phones(array_merge(
        array_values($found['contacts']),
        ($where !== '') ? (array) db_items("SELECT billing_phone_number, billing_country FROM orders WHERE " . $where) : array()));
}

/**
 * Which of the person's numbers are shared, and how many records carry only
 * one of those. The records are read first: a number all of whose records
 * say they are the person's needs no look through the contacts. Pure.
 *
 * @param array[]  $rows     pg_privacy_number_rows()
 * @param array    $mine     contact_ids, user_ids, names (folded)
 * @param array    $live     contacts, users: ids that still exist
 * @param callable $sharing  numbers => those of them that are shared
 * @return array  shared, only (numbers a record carries alone), left (count)
 */
function pg_privacy_numbers_sort(array $rows, array $mine, array $live, $sharing)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

    $mine['address_only'] = false;
    $alone = array();
    $asked = array();

    foreach ($rows as $row) {
        $is = pg_privacy_row_is_meant((int) $row['contact_id'], (int) $row['user_id'], $row['name'], $mine, $live);

        if ($is !== true) {
            $asked[$row['number']] = true;
        }

        if ($is === null) {
            $alone[$row['number']][$row['table'] . ':' . (int) $row['id']] = true;
        }
    }

    $shared = $asked ? array_map('strval', $sharing(array_map('strval', array_keys($asked)))) : array();
    $alone = array_intersect_key($alone, array_flip($shared));

    return array('shared' => $shared, 'only' => array_map('strval', array_keys($alone)), 'left' => array_sum(array_map('count', $alone)));
}

/**
 * A person found, with what is to be asked about their numbers: number holds
 * the shared ones and the tick; people gets it as well when records carry
 * only such a number, for the screens to draw the tick.
 *
 * @param array $found  pg_privacy_export_find()
 * @param array $input  number_only
 * @return array  $found
 */
function pg_privacy_people_with_numbers(array $found, array $input)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

    $numbers = pg_privacy_person_numbers($found);
    $rows = $numbers ? pg_privacy_number_rows($numbers) : array();

    if (!$rows) {
        return $found;
    }

    $meant = $found['meant'] ?? null;
    $names = array_values(array_filter(array_map('pg_privacy_name_fold', array_map('pg_privacy_contact_name', $found['contacts'])), 'strlen'));
    $mine = is_array($meant) ? $meant : array('contact_ids' => $found['person']['contact_ids'], 'user_ids' => $found['person']['user_ids'], 'names' => $names);

    // What an earlier holder of a number of theirs left is not theirs by it.
    foreach ($rows as $index => $row) {
        $rows[$index]['contact_id'] = pg_privacy_held_contact($row['table'], $row, pg_privacy_held_meant(array(), $found));
    }

    $live = array(
        'contacts' => _pg_privacy_people_live('contacts', 'id', array_column($rows, 'contact_id')),
        'users'    => _pg_privacy_people_live('user', 'user_id', array_column($rows, 'user_id')),
    );
    $kept = null;

    $sorted = pg_privacy_numbers_sort($rows, $mine, $live, function (array $asked) use ($found, $names, $meant, &$kept) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');
        $kept = pg_privacy_marks_kept(pg_person_number_marks_of($asked));
        $shared = array_merge($kept['emails'] ?? array(), array_intersect($meant['others_phones'] ?? array(), $asked));

        foreach (pg_privacy_number_holders(array_values(array_diff($asked, $shared))) as $number => $contacts) {
            foreach ($contacts as $contact) {
                $name = pg_privacy_name_fold(pg_privacy_contact_name($contact));

                if (!isset($found['contacts'][(int) $contact['id']]) && ($name !== '') && !in_array($name, $names, true)) {
                    $shared[] = (string) $number;
                }
            }
        }

        return array_values(array_unique($shared));
    });

    if (!$sorted['shared']) {
        return $found;
    }

    $found['number'] = array('ticked' => !empty($input['number_only']), 'kept' => $kept) + $sorted;

    if ($sorted['left'] > 0) {
        $found['people'] = array('number' => $found['number']) + ($found['people'] ?? array('people' => array(), 'nameless_ids' => array(), 'kept' => null));
    }

    return $found;
}

/**
 * Who is meant where a record is found by a phone number: what
 * pg_privacy_address_where() asks. Pure.
 *
 * @param array    $found
 * @param string[] $phones  the person's
 * @return array  of one person when neither an address nor a number is
 *                shared (pg_privacy_whose())
 */
function pg_privacy_number_meant(array $found, array $phones)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

    $meant = $found['meant'] ?? null;
    $number = $found['number'] ?? null;

    if (!is_array($number)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

        return array('own' => is_array($meant) ? pg_privacy_people_own($phones, $meant['others_phones']) : array_values(array_unique(array_map('strval', $phones)))) + pg_privacy_whose($found);
    }

    $own = pg_privacy_people_own($phones, array_merge($number['shared'], $meant['others_phones'] ?? array()));
    $names = array_values(array_filter(array_map('pg_privacy_name_fold', array_map('pg_privacy_contact_name', $found['contacts'])), 'strlen'));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    return array('own' => $own, 'address_only' => $number['ticked'], 'by_number' => true)
        + pg_privacy_held_meant(array(), $found) + (is_array($meant) ? $meant : array('contact_ids' => $found['person']['contact_ids'], 'user_ids' => $found['person']['user_ids'], 'names' => $names));
}

/**
 * The condition finding a person's survey answers by the hash of an address
 * or of a number: each goes by its own tick.
 *
 * @param string[]   $emails
 * @param string[]   $phones
 * @param array|null $meant         of the addresses
 * @param array|null $number_meant  pg_privacy_number_meant()
 * @param string     $alias
 * @return string
 */
function pg_privacy_feedback_where(array $emails, array $phones, $meant, $number_meant, $alias = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

    $hashed = function ($of) {
        return is_array($of) ? array('own' => pg_feedback_person_hashes($of['own'])) + $of : null;
    };

    return _pg_privacy_export_any(array(
        pg_privacy_address_where('feedback_responses', 'person_hash', pg_feedback_person_hashes($emails), $hashed($meant), $alias),
        pg_privacy_address_where('feedback_responses', 'person_hash', pg_feedback_person_hashes($phones), $hashed($number_meant), $alias),
    ));
}

/**
 * The sentence beside the tick of a shared number: how many records carry
 * only it, and why they are asked about. Names nobody.
 *
 * @param array $number  found['number']
 * @return string
 */
function pg_privacy_number_text(array $number)
{
    $text = ((int) $number['left'] === 1)
        ? lang('1 record carries only the phone number.')
        : lang(array('string' => '{var:1} records carry only the phone number.', 'vars' => array(pg_format_number((int) $number['left'], 0))));

    if (!is_array($number['kept'])) {
        return $text . ' ' . lang('Another person has the same number, so it cannot be told about whom.');
    }

    $day = get_absolute_time(array('timestamp' => (int) $number['kept']['at'], 'type' => 'date', 'format' => 'plain_text'));

    return $text . ' ' . (($number['kept']['by'] === 'leave')
        ? lang(array('string' => 'Another contact had the same number until it was deleted, merged or changed on {var:1}, so it cannot be told about whom.', 'vars' => array($day)))
        : lang(array('string' => 'An erasure found the number shared on {var:1}, so it cannot be told about whom.', 'vars' => array($day))));
}
