<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mail addresses and phone numbers a person had before their contact or
 * account was given others, in a personal data request. They are read from
 * the lines the audit trail keeps of each change (pg_privacy_old_changes()),
 * so they are known as long as those lines are.
 *
 * At such an address or number a record is the person's by its own tie or by
 * the name it carries. One that names nobody waits for a tick of its own, as
 * the address may have been typed wrong or be somebody else's since; one with
 * another name, or tied to somebody else, is never taken. Both are counted.
 * What is taken travels as row ids: a lookup by the addresses the person has
 * now is the same with and without them.
 *
 * A former address another person has on their card today is a shared one:
 * "Who is meant?" is asked, as for the addresses of today.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

/**
 * What one contact or account had before, each value with the day it was
 * changed. Older lines than a delete line are about another holder of the
 * number. Pure but for the site's country.
 *
 * @param array   $now   the record's row
 * @param array[] $rows  pg_privacy_old_changes() of it, the newest first
 * @return array  emails, numbers: value => day
 */
function pg_privacy_former_of(array $now, array $rows)
{
    $read = function (array $row) {
        $email = pg_privacy_normalize_email((string) ($row['email_address'] ?? ($row['user_email'] ?? '')));

        // An erasure leaves a mark in the place of an address.
        return array('emails' => (strpos($email, '@') !== false) ? array($email) : array(), 'numbers' => pg_privacy_export_phones(array($row)));
    };
    $has = $read($now);
    $had = array('emails' => array(), 'numbers' => array());

    foreach ($rows as $row) {
        if ($row['action'] === 'delete') {
            break;
        }

        $now = $row['before'] + $now;

        foreach ($read($now) as $kind => $values) {
            $had[$kind] += array_fill_keys(array_diff($values, $has[$kind]), $row['at']);
        }
    }

    return $had;
}

/**
 * The names of the person found, folded: their contacts' and those ticked.
 * Pure.
 *
 * @param array $found
 * @return string[]
 */
function pg_privacy_former_names(array $found)
{
    $names = array_map('pg_privacy_name_fold', array_map('pg_privacy_contact_name', array_values($found['contacts'])));

    return array_values(array_unique(array_filter(array_merge($names, $found['meant']['names'] ?? array()), 'strlen')));
}

/**
 * The changes of the contacts and accounts of a person, and of the contacts
 * deleted or merged before that had one of the addresses.
 *
 * @param array   $found  contacts, users
 * @param array[] $lines  pg_privacy_old_lines()
 * @return array  contact and user: id => pg_privacy_old_changes()
 */
function pg_privacy_former_trail(array $found, array $lines)
{
    return array(
        'contact' => pg_privacy_old_changes('contact', array_merge(array_keys($found['contacts']), array_column($lines, 'contact_id'))),
        'user'    => pg_privacy_old_changes('user', array_keys($found['users'])),
    );
}

/**
 * The addresses and numbers a person had before and has no more. Of the
 * contacts deleted or merged before, those with the person's name are the
 * person too. Pure but for the site's country.
 *
 * @param array   $found
 * @param array[] $lines  pg_privacy_old_lines()
 * @param array   $trail  pg_privacy_former_trail()
 * @return array  emails, numbers: value => the last day it was theirs
 */
function pg_privacy_former_had(array $found, array $lines, array $trail)
{
    $all = array();

    foreach (array('contact' => 'contacts', 'user' => 'users') as $type => $list) {
        foreach ($found[$list] as $id => $row) {
            $all[] = pg_privacy_former_of($row, $trail[$type][(int) $id] ?? array());
        }
    }

    $names = pg_privacy_former_names($found);

    foreach ($lines as $line) {
        $rows = in_array(pg_privacy_name_fold(pg_privacy_contact_name($line)), $names, true) ? ($trail['contact'][$line['contact_id']] ?? array()) : array();

        foreach ($rows as $index => $row) {
            if ($row['id'] === $line['id']) {
                // What it had when it went, and what it had before that.
                $all[] = pg_privacy_former_of(array(), array(array('action' => 'merge') + $row));
                $all[] = pg_privacy_former_of($row['before'], array_slice($rows, $index + 1));
            }
        }
    }

    $had = array('emails' => array(), 'numbers' => array());

    foreach ($all as $one) {
        foreach ($one as $kind => $values) {
            foreach ($values as $value => $day) {
                $had[$kind][$value] = max($had[$kind][$value] ?? 0, $day);
            }
        }
    }

    return array(
        'emails'  => array_diff_key($had['emails'], array_flip($found['person']['emails'])),
        'numbers' => array_diff_key($had['numbers'], array_flip(pg_privacy_export_phones(array_values($found['contacts'])))),
    );
}

/**
 * Of a person's former addresses, those somebody with another name has today.
 *
 * @param array $emails  address => day
 * @param array $found
 * @return array  address => day
 */
function pg_privacy_former_given(array $emails, array $found)
{
    $names = pg_privacy_former_names($found);
    $given = array();
    $add = function ($email, $name) use ($names, &$given) {
        $name = pg_privacy_name_fold($name);

        if (($name !== '') && !in_array($name, $names, true)) {
            $given[pg_privacy_normalize_email((string) $email)] = true;
        }
    };

    $of_contact = _pg_privacy_export_in('email_address', array_map('strval', array_keys($emails)));
    $of_user = _pg_privacy_export_in('user_email', array_map('strval', array_keys($emails)));

    if ($of_contact === '') {
        return array();
    }

    foreach ((array) db_items("SELECT id, email_address, first_name, last_name FROM contacts WHERE " . $of_contact) as $row) {
        if (!isset($found['contacts'][(int) $row['id']])) {
            $add($row['email_address'], pg_privacy_contact_name($row));
        }
    }

    foreach ((array) db_items("SELECT user.user_id, user.user_email, user.user_username, user.user_contact, contacts.first_name, contacts.last_name FROM user LEFT JOIN contacts ON contacts.id = user.user_contact WHERE " . $of_user) as $row) {
        if (!isset($found['users'][(int) $row['user_id']]) && !isset($found['contacts'][(int) $row['user_contact']])) {
            $name = pg_privacy_contact_name($row);
            $add($row['user_email'], ($name !== '') ? $name : $row['user_username']);
        }
    }

    return array_intersect_key($emails, $given);
}

/**
 * The mark of a shared address (pg_privacy_address_kept()) where somebody
 * else has a former one today. Pure.
 *
 * @param array|null $kept
 * @param array      $given  pg_privacy_former_given()
 * @return array|null
 */
function pg_privacy_former_kept($kept, array $given)
{
    if (!$given) {
        return $kept;
    }

    $kept = $kept ?? array('emails' => array(), 'at' => max($given), 'by' => 'leave', 'left' => 0);
    $kept['emails'] = array_values(array_unique(array_merge($kept['emails'], array_map('strval', array_keys($given)))));

    return $kept;
}

/**
 * The person narrowed to who is meant, with the former addresses of theirs
 * that somebody else has today: the ticks decide there. Where nobody was
 * asked, their own name does instead, and the accounts of the contact asked
 * for stay theirs. An address they have today that nobody else has is theirs
 * alone all the same. Pure but for the site's country.
 *
 * @param array   $found    pg_privacy_people_narrow()
 * @param array   $given    pg_privacy_former_given()
 * @param array[] $lines
 * @param array   $trail
 * @param array   $everybody  contacts, users (of the addresses), names
 *                            (pg_privacy_address_names())
 * @return array  $found
 */
function pg_privacy_former_shared(array $found, array $given, array $lines, array $trail, array $everybody)
{
    if (!$given) {
        return $found;
    }

    if (!empty($found['choose'])) {
        $found['users'] += array_filter($everybody['users'], function ($user) use ($found) {
            return isset($found['contacts'][(int) $user['user_contact']]);
        });
        $found['person'] = pg_privacy_export_merge($found['person'], $found['users'], array());
        $found['meant']['user_ids'] = $found['person']['user_ids'];
        $found['meant']['names'] = pg_privacy_former_names($found);
    }

    $mine = pg_privacy_export_merge(array(), $found['users'], $found['contacts'])['emails'];
    $others = pg_privacy_export_merge(array(), array_diff_key($everybody['users'], $found['users']), array_diff_key($everybody['contacts'], $found['contacts']))['emails'];
    $named = array_column(array_diff_key($everybody['names'], array_flip($found['meant']['names'])), 'emails');
    $found['meant']['own'] = array_values(array_unique(array_merge($found['meant']['own'], pg_privacy_people_own($mine, array_merge($others, $found['people']['kept']['emails'] ?? array(), ...array_values($named))))));

    if (empty($found['choose'])) {
        $had = array_intersect_key($given, pg_privacy_former_had($found, $lines, $trail)['emails']);
        $found['person']['emails'] = array_values(array_unique(array_merge($found['person']['emails'], array_map('strval', array_keys($had)))));
    }

    return $found;
}

/**
 * The records of some former addresses, each with the address and whose it
 * is. Those of an address's token, hash or other spelling are among them.
 *
 * @param string[] $emails
 * @return array[]  table, id, had, contact_id, user_id, name
 */
function pg_privacy_former_rows(array $emails)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');

    $of = array('emails' => array(), 'tokens' => array(), 'feedback_hashes' => array(), 'bounce_keys' => array());

    foreach ($emails as $email) {
        $of['emails'] += array_fill_keys(array_merge(array($email), pg_email_spellings(array($email))), $email);
        $of['tokens'] += array_fill_keys(pg_person_marks($email), $email);
        $of['feedback_hashes'] += array_fill_keys(pg_feedback_person_hashes(array($email)), $email);
        $of['bounce_keys'] += array_fill_keys(pg_mail_bounce_spellings_of(array($email)), $email);
    }

    $places = pg_privacy_value_places(array_keys($of));

    foreach (pg_privacy_address_owners() as $table => $owners) {
        if (isset($owners['email']) && pg_schema_has($table, $owners['email'])) {
            $places[] = array($table, $owners['email'], 'emails');
        }
    }

    $rows = array();

    foreach (array_unique($places, SORT_REGULAR) as $place) {
        list($table, $column, $key) = $place;
        $only = pg_privacy_address_owners()[$table]['where'] ?? '';

        foreach (pg_privacy_tied_since($table, _pg_privacy_address_rows($table, $column, ($key === 'emails') ? $emails : array_map('strval', array_keys($of[$key])), $only)) as $row) {
            // The database compares without accents, the address does not.
            $had = $of[$key][(string) $row['value']] ?? ($of[$key][mb_strtolower(trim((string) $row['value']), 'UTF-8')] ?? '');

            if ($had !== '') {
                // A message goes by the name on the record it is about.
                $row['name'] = (trim((string) $row['name']) !== '') ? $row['name'] : (string) ($row['about_name'] ?? '');
                $rows[] = array('table' => $table, 'had' => (string) $had) + $row;
            }
        }
    }

    return $rows;
}

/**
 * The submissions sent with a former address as the sender's own, and the
 * fields of other submissions and orders that hold one: such a field names
 * nobody beside the address.
 *
 * @param string[] $emails
 * @param array    $whose  contact_ids, user_ids, names
 * @return array[]  as pg_privacy_former_rows(), of forms and form_data
 */
function pg_privacy_former_answers(array $emails, array $whose)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');

    $rows = array();
    $nobody = array('contact_id' => 0, 'user_id' => 0, 'name' => '');

    foreach ($emails as $email) {
        $cells = (array) db_items("SELECT id, form_id, order_id, form_field_id, data FROM form_data WHERE " . _pg_privacy_export_in('data', array($email)));

        if (!$cells) {
            continue;
        }

        $sent = pg_privacy_address_only_forms(array($email), $whose['user_ids'], null);
        $forms = _pg_privacy_form_rows(array_filter(_pg_privacy_export_column($cells, 'form_id')));
        $tied = pg_privacy_tied_rows('forms', $forms, $whose + array('called' => $whose['names']));
        $fields = $tied ? pg_privacy_sender_fields(array_column($tied, 'id')) : array();
        $skip = array('forms' => $sent, 'orders' => array());

        foreach ($forms as $form) {
            $id = (int) $form['id'];
            $theirs = in_array($id, $sent, true) || array_filter($cells, function ($cell) use ($id, $fields) {
                return ((int) $cell['form_id'] === $id) && in_array((int) $cell['form_field_id'], $fields[$id] ?? array(), true);
            });

            if ($theirs) {
                $rows[] = array('table' => 'forms', 'had' => $email) + $form;
            }

            if (pg_privacy_row_is_meant($form['contact_id'], $form['user_id'], $form['name'], array('address_only' => false) + $whose, array('contacts' => array(), 'users' => array()))) {
                $skip['forms'][] = $id;
            }
        }

        $orders = array_filter(_pg_privacy_export_column($cells, 'order_id'));

        foreach ($orders ? _pg_privacy_address_rows('orders', 'id', $orders) : array() as $order) {
            if (pg_privacy_row_is_meant($order['contact_id'], $order['user_id'], $order['name'], array('address_only' => false) + $whose, array('contacts' => array(), 'users' => array()))) {
                $skip['orders'][] = (int) $order['id'];
            }
        }

        $left = pg_privacy_cells_not_tied($cells, $whose + array('called' => $whose['names']));

        foreach ($cells as $cell) {
            if (in_array((int) $cell['id'], $left, true) && !in_array((int) $cell['form_id'], $skip['forms'], true) && !in_array((int) $cell['order_id'], $skip['orders'], true)) {
                $rows[] = array('table' => 'form_data', 'id' => $cell['id'], 'had' => $email) + $nobody;
            }
        }
    }

    return $rows;
}

/**
 * Whose a record of a former address or number is. A WhatsApp profile name
 * that is the person's makes a message theirs; any other is no name of a
 * person. Pure.
 *
 * @param array $row         contact_id, user_id, name; profile (folded)
 * @param array $whose       contact_ids, user_ids, names (folded)
 * @param array $live        contacts, users: ids that still exist
 * @param bool  $name_first  the name says more than the tie
 * @return string  mine, nobody, named (another name) or tied (somebody
 *                 else's who still exists)
 */
function pg_privacy_former_is(array $row, array $whose, array $live, $name_first = false)
{
    $by_name = $name_first && (pg_privacy_name_fold($row['name']) !== '');
    $contact_id = $by_name ? 0 : (int) $row['contact_id'];
    $user_id = $by_name ? 0 : (int) $row['user_id'];
    $is = pg_privacy_row_is_meant($contact_id, $user_id, $row['name'], array('address_only' => false) + $whose, $live);

    if (($is === null) && (($row['profile'] ?? '') !== '') && in_array($row['profile'], $whose['names'], true)) {
        $is = true;
    }

    if ($is !== false) {
        return $is ? 'mine' : 'nobody';
    }

    return (in_array($contact_id, $live['contacts'], true) || in_array($user_id, $live['users'], true)) ? 'tied' : 'named';
}

/**
 * The person found, with the records of some former addresses or numbers.
 *
 * @param array   $found
 * @param array[] $rows    pg_privacy_former_rows(), pg_privacy_former_answers()
 * @param array   $days    address or number => the last day it was theirs
 * @param bool    $ticked  the tick of the records that name nobody
 * @return array  $found with former: ticked, emails and numbers (value => day),
 *                rows (table => ids taken), left (how many name nobody), values
 *                (the addresses and numbers those carry => day), named and tied
 *                (how many are left out for another name or holder), marks (the
 *                values what is left out without a holder carries), seen
 */
function pg_privacy_former_sort(array $found, array $rows, array $days, $ticked)
{
    $former = $found['former'] ?? array('ticked' => (bool) $ticked, 'emails' => array(), 'numbers' => array(), 'rows' => array(), 'left' => 0, 'values' => array(), 'named' => 0, 'tied' => 0, 'marks' => array(), 'seen' => array());

    foreach ($days as $value => $day) {
        $former[(strpos((string) $value, '@') !== false) ? 'emails' : 'numbers'][$value] = $day;
    }

    $whose = array('contact_ids' => $found['person']['contact_ids'], 'user_ids' => $found['person']['user_ids'], 'names' => pg_privacy_former_names($found));
    $live = array(
        'contacts' => _pg_privacy_people_live('contacts', 'id', array_column($rows, 'contact_id')),
        'users'    => _pg_privacy_people_live('user', 'user_id', array_column($rows, 'user_id')),
    );
    $held = pg_privacy_held_meant(array(), $found);
    $of = array('mine' => array(), 'nobody' => array(), 'named' => array(), 'tied' => array());

    foreach ($rows as $row) {
        $row['contact_id'] = pg_privacy_held_contact($row['table'], $row, $held);
        $is = pg_privacy_former_is($row, $whose, $live, !empty(pg_privacy_address_owners()[$row['table']]['name_first']));

        // pg_privacy_person_accounts() says whose an account is and counts it.
        if (($row['table'] === 'erp_accounts') && ($is !== 'tied')) {
            $is = 'mine';
        }

        $of[$is][$row['table'] . ':' . (int) $row['id']] = array($row['table'], (int) $row['id'], $row['had']);
    }

    $seen = $former['seen'];

    foreach ($of as $is => $records) {
        foreach (array_diff_key($records, $seen) as $key => $record) {
            list($table, $id, $had) = $record;
            $seen[$key] = true;

            if (($is === 'mine') || (($is === 'nobody') && $former['ticked'])) {
                $former['rows'][$table][] = $id;
            }

            if ($is === 'nobody') {
                $former['left']++;
                $former['values'][$had] = $days[$had] ?? 0;
            } elseif ($is !== 'mine') {
                $former[$is]++;
            }

            if (($is === 'named') || (($is === 'nobody') && !$former['ticked'])) {
                $former['marks'][$had] = $had;
            }
        }
    }

    $former['seen'] = $seen;
    $found['former'] = $former;

    return $found;
}

/**
 * The person found, with what stands under the addresses they had before.
 *
 * @param array   $found   pg_privacy_export_find()
 * @param array[] $lines   pg_privacy_old_lines()
 * @param array   $trail   pg_privacy_former_trail()
 * @param bool    $ticked
 * @return array  $found, with former when there are any (pg_privacy_former_sort())
 */
function pg_privacy_former_add(array $found, array $lines, array $trail, $ticked)
{
    $days = pg_privacy_former_had($found, $lines, $trail)['emails'];

    if (!$days) {
        return $found;
    }

    $emails = array_map('strval', array_keys($days));
    $whose = array('contact_ids' => $found['person']['contact_ids'], 'user_ids' => $found['person']['user_ids'], 'names' => pg_privacy_former_names($found));

    return pg_privacy_former_sort($found, array_merge(pg_privacy_former_rows($emails), pg_privacy_former_answers($emails, $whose)), $days, $ticked);
}

/**
 * The same of the phone numbers they had before, and what the screens ask:
 * people gets the tick when records name nobody. A number of an order of
 * theirs is no former one.
 *
 * @param array   $found   pg_privacy_people_with_numbers()
 * @param array[] $lines
 * @param array   $trail
 * @param bool    $ticked
 * @return array  $found
 */
function pg_privacy_former_with_numbers(array $found, array $lines, array $trail, $ticked)
{
    $days = pg_privacy_former_had($found, $lines, $trail)['numbers'];
    $days = $days ? array_diff_key($days, array_flip(pg_privacy_person_numbers($found))) : array();

    if ($days) {
        $of_table = array();
        $rows = array();

        foreach (pg_privacy_number_rows(array_map('strval', array_keys($days))) as $row) {
            $of_table[$row['table']][] = array('had' => $row['number']) + $row;
        }

        foreach ($of_table as $table => $of) {
            foreach (pg_privacy_tied_since($table, $of) as $row) {
                $rows[] = pg_privacy_number_named($table, $row);
            }
        }

        $found = pg_privacy_former_sort($found, $rows, $days, $ticked);
    }

    if (empty($found['choose']) && !empty($found['former']['left'])) {
        $found['people'] = array('former' => $found['former']) + ($found['people'] ?? array('people' => array(), 'nameless_ids' => array(), 'kept' => null));
    }

    return $found;
}

/**
 * The rows taken at the former addresses and numbers, for a lookup that asks
 * whom it is for. Pure.
 *
 * @param array $found
 * @return array  former: table => ids; nothing when there are none
 */
function pg_privacy_former_meant(array $found)
{
    return !empty($found['former']['rows']) ? array('former' => $found['former']['rows']) : array();
}

/**
 * The erasure's scope lists of those rows: former_<table>_ids. Submissions
 * and fields go with the lists of their own. Pure.
 *
 * @param array $found
 * @return array[]
 */
function pg_privacy_former_scope(array $found)
{
    $scope = array();

    foreach (array_diff_key($found['former']['rows'] ?? array(), array('forms' => 1, 'form_data' => 1)) as $table => $ids) {
        $scope['former_' . $table . '_ids'] = _pg_privacy_export_ids($ids);
    }

    return $scope;
}

/**
 * The condition on the rows of a table taken at a former address or number.
 * Pure.
 *
 * @param string $table
 * @param array  $scope
 * @return string  '' for none
 */
function pg_privacy_former_where($table, array $scope)
{
    return _pg_privacy_export_in('id', (array) ($scope['former_' . $table . '_ids'] ?? array()));
}

/**
 * The former addresses themselves, where what carries one alone is taken: a
 * list or a text that holds it names the person. One under which a record of
 * another name stands is not among them. Pure.
 *
 * @param array $found
 * @return string[]
 */
function pg_privacy_former_plain(array $found)
{
    $former = $found['former'] ?? null;

    return (is_array($former) && $former['ticked']) ? array_map('strval', array_keys(array_diff_key($former['emails'], $former['marks']))) : array();
}

/**
 * What stays out of an export or erasure at the former addresses and numbers.
 * Pure.
 *
 * @param array $found
 * @return array  left (count), emails and numbers (those a later request asks
 *                about as shared ones)
 */
function pg_privacy_former_left(array $found)
{
    $former = $found['former'] ?? null;

    if (!is_array($former)) {
        return array('left' => 0, 'emails' => array(), 'numbers' => array());
    }

    $marks = array_map('strval', array_values($former['marks']));
    $emails = array_values(array_filter($marks, function ($value) {
        return strpos($value, '@') !== false;
    }));

    return array('left' => ($former['ticked'] ? 0 : $former['left']) + $former['named'] + $former['tied'], 'emails' => $emails, 'numbers' => array_values(array_diff($marks, $emails)));
}

/**
 * The marks of those (pg_privacy_person_token(), pg_privacy_number_token()).
 *
 * @param array $found
 * @return string[]
 */
function pg_privacy_former_marks(array $found)
{
    $left = pg_privacy_former_left($found);

    return array_values(array_filter(array_merge(array_map('pg_privacy_person_token', $left['emails']), array_map('pg_privacy_number_token', $left['numbers'])), 'strlen'));
}

/**
 * The sentence beside the tick: how many records name nobody, and until which
 * day each address or number they carry was the person's. Pure but for lang()
 * and the date format.
 *
 * @param array $former  found['former']
 * @return string
 */
function pg_privacy_former_text(array $former)
{
    $until = array();

    foreach ($former['values'] as $value => $at) {
        $until[] = lang(array('string' => '{var:1} was theirs until {var:2}.', 'vars' => array((strpos((string) $value, '@') === false) ? '+' . $value : (string) $value, get_absolute_time(array('timestamp' => (int) $at, 'type' => 'date', 'format' => 'plain_text')))));
    }

    return (((int) $former['left'] === 1)
        ? lang('1 record names nobody.')
        : lang(array('string' => '{var:1} records name nobody.', 'vars' => array(pg_format_number((int) $former['left'], 0))))) . ' ' . implode(' ', $until);
}

/**
 * The sentence for the records of a former address or number that are another
 * person's; '' for none. Names nobody. Pure but for lang().
 *
 * @param array $found
 * @return string
 */
function pg_privacy_former_others_text(array $found)
{
    $count = empty($found['choose']) ? (int) ($found['former']['named'] ?? 0) + (int) ($found['former']['tied'] ?? 0) : 0;

    if ($count <= 0) {
        return '';
    }

    return ($count === 1)
        ? lang('1 record of an address or phone number the person had before is left out: it carries another name or belongs to somebody else.')
        : lang(array('string' => '{var:1} records of an address or phone number the person had before are left out: they carry another name or belong to somebody else.', 'vars' => array(pg_format_number($count, 0))));
}
