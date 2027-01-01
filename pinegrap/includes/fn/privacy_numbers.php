<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whose the records of a phone number are in a personal data request. A
 * number is shared when a contact with another name has it, or when it is
 * marked (includes/fn/privacy_left_behind.php), or when a record of it that no
 * contact and no account holds carries another name. The records that carry
 * only a shared number are taken with a tick of their own; the others go by the
 * contact, account or name they carry (pg_privacy_row_is_meant()): one with
 * another name is never taken by the number, it is counted. Who else has the
 * number is never listed. Numbers are read as the text messages read them
 * (pg_sms_number()).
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
 * @return array[]  table, id, number, contact_id, user_id, name; profile and
 *                  about_name where a table has them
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

    // No request erases a conversation, so the erasure's tables do not name it
    // by its number.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_number_talks.php');

    return array_merge($rows, pg_privacy_talk_rows($numbers));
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
        + pg_privacy_old_scope($found) + array('own' => array('emails' => $meant['own']), 'former_orders_ids' => $found['former']['rows']['orders'] ?? array());
    $where = _pg_privacy_export_in('id', pg_privacy_erase_order_ids($scope));

    return pg_privacy_export_phones(array_merge(
        array_values($found['contacts']),
        ($where !== '') ? (array) db_items("SELECT billing_phone_number, billing_country FROM orders WHERE " . $where) : array()));
}

/**
 * A record found by a number, with the names it carries put where they are
 * read: a message without a name goes by that of the record it is about, and
 * the name a conversation got from WhatsApp is a profile name. A profile name
 * is no name of a person, who writes it themselves. Pure.
 *
 * @param string $table
 * @param array  $row    _pg_privacy_address_rows()
 * @return array  $row with name, and profile folded
 */
function pg_privacy_number_named($table, array $row)
{
    $talk = ($table === 'ws_mail_conversations');
    $row['profile'] = pg_privacy_name_fold($talk ? $row['name'] : ($row['profile'] ?? ''));
    $name = $talk ? '' : trim((string) $row['name']);
    $row['name'] = ($name !== '') ? $name : (string) ($row['about_name'] ?? '');

    return $row;
}

/**
 * The WhatsApp profile names that are the person's: their own names, and
 * those seen in messages tied to their contact. One seen in another
 * contact's messages too tells nobody apart. Pure.
 *
 * @param array[] $rows      messages: contact_id, profile
 * @param array   $mine      contact_ids
 * @param string[] $called   the person's names, folded
 * @param int[]   $contacts  ids that still exist
 * @return string[]  folded
 */
function pg_privacy_number_profiles(array $rows, array $mine, array $called, array $contacts)
{
    $seen = array();
    $others = array();

    foreach ($rows as $row) {
        $profile = pg_privacy_name_fold($row['profile'] ?? '');

        if ($profile === '') {
            continue;
        }

        if (in_array((int) $row['contact_id'], $mine['contact_ids'], true)) {
            $seen[] = $profile;
        } elseif (in_array((int) $row['contact_id'], $contacts, true)) {
            $others[] = $profile;
        }
    }

    return array_values(array_unique(array_merge($called, array_diff($seen, $others))));
}

/**
 * Which of the person's numbers are shared, and how many records carry only
 * one of those or stand under another name. The records are read first: a
 * number all of whose records say they are the person's needs no look through
 * the contacts. Where the person has no name, one name on a number's records
 * is no second person. Pure.
 *
 * @param array[]  $rows     pg_privacy_number_rows(), each through
 *                           pg_privacy_number_named()
 * @param array    $mine     contact_ids, user_ids, names (folded); called
 *                           (their names where names holds those ticked) and
 *                           profiles (pg_privacy_number_profiles())
 * @param array    $live     contacts, users: ids that still exist
 * @param callable $sharing  numbers, those shared by what a record says =>
 *                           those of them that are shared
 * @return array  shared, only (numbers a record carries alone), left (count),
 *                profiles (of those, the ones with another profile name),
 *                named (records under another name, never taken by the
 *                number), named_only (their numbers), by_record (numbers
 *                shared by what a record says), others (conversations of
 *                another contact or account, of any number)
 */
function pg_privacy_numbers_sort(array $rows, array $mine, array $live, $sharing)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

    $mine['address_only'] = false;
    $called = $mine['called'] ?? $mine['names'];
    $alone = array();
    $profiles = array();
    $named = array();
    $names = array();
    $asked = array();
    $others = array();

    foreach ($rows as $row) {
        $is = pg_privacy_row_is_meant((int) $row['contact_id'], (int) $row['user_id'], $row['name'], $mine, $live);
        $profile = (string) ($row['profile'] ?? '');
        $key = $row['table'] . ':' . (int) $row['id'];

        if (($is === null) && ($profile !== '') && in_array($profile, $mine['profiles'] ?? array(), true)) {
            $is = true;
        }

        if ($is !== true) {
            $asked[$row['number']] = true;
        }

        if ($is === null) {
            $alone[$row['number']][$key] = true;

            if ($profile !== '') {
                $profiles[$row['number']][$key] = true;
            }
        } elseif (($is === false) && !in_array((int) $row['contact_id'], $live['contacts'], true) && !in_array((int) $row['user_id'], $live['users'], true)) {
            $named[$row['number']][$key] = true;
            $name = pg_privacy_name_fold($row['name']);
            $names[$row['number']] = ($names[$row['number']] ?? array()) + (in_array($name, $called, true) ? array() : array($name => true));
        } elseif (($is === false) && ($row['table'] === 'ws_mail_conversations')) {
            $others[$key] = true;
        }
    }

    $by_record = array_map('strval', array_keys($profiles + array_filter($names, function ($of) use ($called) {
        return count($of) > ($called ? 0 : 1);
    })));
    $shared = $asked ? array_values(array_unique(array_merge($by_record, array_map('strval', $sharing(array_map('strval', array_keys($asked)), $by_record))))) : array();
    $of_shared = array_flip($shared);
    $alone = array_intersect_key($alone, $of_shared);
    $named = array_intersect_key($named, $of_shared);

    return array(
        'shared'     => $shared,
        'only'       => array_map('strval', array_keys($alone)),
        'left'       => array_sum(array_map('count', $alone)),
        'profiles'   => array_sum(array_map('count', $profiles)),
        'named'      => array_sum(array_map('count', $named)),
        'named_only' => array_map('strval', array_keys($named)),
        'by_record'  => $by_record,
        'others'     => count($others),
    );
}

/**
 * A person found, with what is to be asked about their numbers: number holds
 * the shared ones and the tick; people gets it as well when records carry
 * only such a number, for the screens to draw the tick. talks holds their
 * Workspace conversations (pg_privacy_talks_found()).
 *
 * @param array   $found  pg_privacy_export_find()
 * @param array   $input  number_only
 * @param array[] $said   pg_privacy_address_names(): one person's address
 *                        carries their name
 * @return array  $found
 */
function pg_privacy_people_with_numbers(array $found, array $input, array $said = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

    $numbers = pg_privacy_person_numbers($found);
    $rows = $numbers ? pg_privacy_number_rows($numbers) : array();

    if (!$rows) {
        return $found;
    }

    $meant = $found['meant'] ?? null;
    $names = array_values(array_filter(array_map('pg_privacy_name_fold', array_map('pg_privacy_contact_name', $found['contacts'])), 'strlen'));

    foreach (is_array($meant) ? array() : $said as $name => $one) {
        if ($one['counts'] && !in_array((string) $name, $names, true)) {
            $names[] = (string) $name;
        }
    }

    $mine = is_array($meant) ? $meant : array('contact_ids' => $found['person']['contact_ids'], 'user_ids' => $found['person']['user_ids'], 'names' => $names);
    $mine['called'] = array_values(array_unique(array_merge($mine['names'], $names)));
    $of_table = array();

    foreach ($rows as $row) {
        $of_table[$row['table']][] = $row;
    }

    $rows = array();

    // What an earlier holder of a number left is not today's holder's by it.
    foreach ($of_table as $table => $of) {
        foreach (pg_privacy_tied_since($table, $of) as $row) {
            $row['contact_id'] = pg_privacy_held_contact($table, $row, pg_privacy_held_meant(array(), $found));
            $rows[] = pg_privacy_number_named($table, $row);
        }
    }

    $live = array(
        'contacts' => _pg_privacy_people_live('contacts', 'id', array_column($rows, 'contact_id')),
        'users'    => _pg_privacy_people_live('user', 'user_id', array_column($rows, 'user_id')),
    );
    $mine['profiles'] = pg_privacy_number_profiles($rows, $mine, $mine['called'], $live['contacts']);

    // A profile name may be seen on their contact's messages and conversations
    // alone, which are read once, and only when a record is in doubt.
    $doubt = array_filter($rows, function ($row) use ($mine, $live) {
        return ($row['profile'] !== '') && !in_array($row['profile'], $mine['profiles'], true) && !in_array((int) $row['contact_id'], $live['contacts'], true);
    });
    $of_contact = $doubt ? _pg_privacy_export_in('contact_id', $mine['contact_ids']) : '';

    if ($of_contact !== '') {
        $told = array();

        foreach ((array) db_items("SELECT id, contact_id, profile_name AS profile FROM whatsapp_inbox WHERE (profile_name <> '') AND " . $of_contact) as $row) {
            $row['contact_id'] = pg_privacy_held_contact('whatsapp_inbox', $row, pg_privacy_held_meant(array(), $found));
            $told[] = $row;
        }

        foreach (pg_schema_has('ws_mail_conversations', 'customer_phone') ? (array) db_items("SELECT id, contact_id, customer_name AS profile FROM ws_mail_conversations WHERE (customer_phone <> '') AND (customer_name <> '') AND " . $of_contact) : array() as $row) {
            $row['contact_id'] = pg_privacy_held_contact('ws_mail_conversations', $row, pg_privacy_held_meant(array(), $found));
            $told[] = $row;
        }

        $mine['profiles'] = pg_privacy_number_profiles(array_merge($rows, $told), $mine, $mine['called'], $live['contacts']);
    }

    $kept = null;
    // A record of a number tied to somebody else who still exists says that
    // the number is or was theirs, whatever number they have now.
    $signs = array_column(pg_privacy_tied_signs(array_map(function ($row) {
        return array('value' => $row['number']) + $row;
    }, array_filter($rows, function ($row) use ($mine, $live) {
        return pg_privacy_row_is_tied($row, $mine, $live);
    })), $mine['called']), 'value');

    $sorted = pg_privacy_numbers_sort($rows, $mine, $live, function (array $asked, array $by_record) use ($found, $names, $signs, &$kept) {
        $of = pg_privacy_numbers_shared($asked, $by_record, $found, $names);
        $kept = $of['kept'];

        return array_merge($of['shared'], array_intersect($signs, $asked));
    });

    $found['talks'] = pg_privacy_talks_found($rows, $mine, $live, $sorted, !empty($input['number_only']));

    if (!$sorted['shared']) {
        return $found;
    }

    $found['number'] = array('ticked' => !empty($input['number_only']), 'kept' => $kept, 'names' => $names, 'profile_names' => $mine['profiles'],
        'nobody_else' => !array_diff($sorted['shared'], $sorted['by_record']) && ($sorted['named'] === 0)) + $sorted;

    return pg_privacy_number_asked($found);
}

/**
 * The tick of a shared number among what the screens ask, when there is
 * something to tick. Pure.
 *
 * @param array $found  with number
 * @return array  $found
 */
function pg_privacy_number_asked(array $found)
{
    if ($found['number']['left'] > 0) {
        // Until the person is chosen their own name is another one too.
        $found['people'] = array('number' => (!empty($found['choose']) ? array('named' => 0) : array()) + $found['number']) + ($found['people'] ?? array('people' => array(), 'nameless_ids' => array(), 'kept' => null));
    }

    return $found;
}

/**
 * Of some numbers, those that are shared whatever the records say: marked,
 * or another contact with another name has them.
 *
 * @param string[] $asked
 * @param string[] $by_record  known to be shared already, not looked for
 * @param array    $found      contacts, meant
 * @param string[] $names      the person's, folded
 * @return array  shared, kept (pg_privacy_marks_kept())
 */
function pg_privacy_numbers_shared(array $asked, array $by_record, array $found, array $names)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');
    $kept = pg_privacy_marks_kept(pg_person_number_marks_of($asked));
    $shared = array_merge($kept['emails'] ?? array(), array_intersect($found['meant']['others_phones'] ?? array(), $asked));

    foreach (pg_privacy_number_holders(array_values(array_diff($asked, $shared, $by_record))) as $number => $contacts) {
        foreach ($contacts as $contact) {
            $name = pg_privacy_name_fold(pg_privacy_contact_name($contact));

            if (!isset($found['contacts'][(int) $contact['id']]) && ($name !== '') && !in_array($name, $names, true)) {
                $shared[] = (string) $number;
            }
        }
    }

    return array('shared' => array_values(array_unique($shared)), 'kept' => $kept);
}

/**
 * A person found, with what waits in a queue under one of their numbers and
 * is asked about as its records are: counted beside the tick, which is
 * offered for it too. Pure.
 *
 * @param array   $found    pg_privacy_export_find()
 * @param array[] $waiting  number, why (only, named, profile)
 * @param bool    $ticked
 * @return array  $found
 */
function pg_privacy_number_with_waiting(array $found, array $waiting, $ticked)
{
    if (!$waiting) {
        return $found;
    }

    $number = ($found['number'] ?? array()) + array('ticked' => (bool) $ticked, 'kept' => null, 'names' => array(), 'profile_names' => array(), 'nobody_else' => false,
        'shared' => array(), 'only' => array(), 'left' => 0, 'profiles' => 0, 'named' => 0, 'named_only' => array(), 'by_record' => array());

    foreach ($waiting as $one) {
        $named = ($one['why'] === 'named');
        $number[$named ? 'named' : 'left']++;
        $number['profiles'] += ($one['why'] === 'profile') ? 1 : 0;
        $number['nobody_else'] = $number['nobody_else'] && !$named;

        foreach (array('shared', $named ? 'named_only' : 'only') as $list) {
            $number[$list] = array_values(array_unique(array_merge($number[$list], array((string) $one['number']))));
        }
    }

    $found['number'] = $number;

    return pg_privacy_number_asked($found);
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
    $names = $number['names'];

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    return array('own' => $own, 'address_only' => $number['ticked'], 'by_number' => true, 'profiles' => $number['profile_names'])
        + (!empty($found['former']['rows']) ? array('former' => $found['former']['rows']) : array())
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
 * What the lookups by a number leave out: the records that carry only a shared
 * one, unless they are ticked, and always those under another name and the
 * conversations of another contact, whose number that does not mark.
 *
 * @param array $found  pg_privacy_people_with_numbers()
 * @return array  left (count), numbers (those they carry)
 */
function pg_privacy_number_left(array $found)
{
    $number = $found['number'] ?? null;
    $others = (int) ($found['talks']['others'] ?? 0);

    if (!is_array($number)) {
        return array('left' => $others, 'numbers' => array());
    }

    return array(
        'left'    => ($number['ticked'] ? 0 : $number['left']) + $number['named'] + $others,
        'numbers' => array_values(array_unique(array_merge($number['ticked'] ? array() : $number['only'], $number['named_only']))),
    );
}

/**
 * The sentence for the records of a number that stand under another name; ''
 * for none. Names nobody. Pure but for lang().
 *
 * @param int $count
 * @return string
 */
function pg_privacy_number_named_text($count)
{
    if ((int) $count <= 0) {
        return '';
    }

    return ((int) $count === 1)
        ? lang('1 record of the phone number carries another name and is left out.')
        : lang(array('string' => '{var:1} records of the phone number carry another name and are left out.', 'vars' => array(pg_format_number((int) $count, 0))));
}

/**
 * The sentence beside the tick of a shared number: how many records carry
 * only it, how many of them came with another WhatsApp name, and why they are
 * asked about. Names nobody.
 *
 * @param array $number  found['number']
 * @return string
 */
function pg_privacy_number_text(array $number)
{
    $text = ((int) $number['left'] === 1)
        ? lang('1 record carries only the phone number.')
        : lang(array('string' => '{var:1} records carry only the phone number.', 'vars' => array(pg_format_number((int) $number['left'], 0))));

    $profiles = (int) ($number['profiles'] ?? 0);

    if ($profiles > 0) {
        $text .= ' ' . (($profiles === 1)
            ? lang('1 of them came with another WhatsApp name.')
            : lang(array('string' => '{var:1} of them came with another WhatsApp name.', 'vars' => array(pg_format_number($profiles, 0)))));
    }

    // Only a WhatsApp name speaks for somebody else, which is no person's.
    if (!is_array($number['kept']) && !empty($number['nobody_else'])) {
        return $text . ' ' . lang('So it cannot be told about whom.');
    }

    if (!is_array($number['kept'])) {
        return $text . ' ' . lang('Another person has the same number, so it cannot be told about whom.');
    }

    $day = get_absolute_time(array('timestamp' => (int) $number['kept']['at'], 'type' => 'date', 'format' => 'plain_text'));

    return $text . ' ' . (($number['kept']['by'] === 'leave')
        ? lang(array('string' => 'Another contact had the same number until it was deleted, merged or changed on {var:1}, so it cannot be told about whom.', 'vars' => array($day)))
        : lang(array('string' => 'An erasure found the number shared on {var:1}, so it cannot be told about whom.', 'vars' => array($day))));
}
