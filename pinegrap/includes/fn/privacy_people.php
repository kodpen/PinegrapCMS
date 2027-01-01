<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who a personal data request is about when several people share an
 * address: a request answered for one person never hands out or erases
 * another person's records. Staff tick the people meant
 * (pg_privacy_people_choice()); each record found by the address is then
 * taken by its own contact or account, else by the name it carries, and one
 * that carries neither only with a tick of its own
 * (pg_privacy_address_where()). An address an erasure has once found shared
 * stays shared for the requests after it (pg_privacy_address_kept()).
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
 * A name as two of them are compared: without letter case and repeated
 * spaces. Accents tell names apart: staff tick both. Pure.
 *
 * @param mixed $name
 * @return string
 */
function pg_privacy_name_fold($name)
{
    $name = is_scalar($name) ? str_replace(array('İ', 'I', 'ı'), 'i', (string) $name) : '';

    return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($name, 'UTF-8')));
}

/**
 * A contact's own name, '' when it has none. Pure.
 *
 * @param array $contact  first_name, last_name
 * @return string
 */
function pg_privacy_contact_name(array $contact)
{
    return trim((string) preg_replace('/\s+/u', ' ', ($contact['first_name'] ?? '') . ' ' . ($contact['last_name'] ?? '')));
}

/**
 * Whether the contacts of an address carry different names. Pure.
 *
 * @param array[] $contacts
 * @return bool
 */
function pg_privacy_people_shared(array $contacts)
{
    $names = array();

    foreach ($contacts as $contact) {
        $name = pg_privacy_name_fold(pg_privacy_contact_name($contact));

        if ($name !== '') {
            $names[$name] = true;
        }
    }

    return count($names) > 1;
}

/**
 * The people staff choose from: one line a name, with its contacts and
 * accounts, an account whose contact is not among them by its username, and
 * the names records of the address carry without a contact or an account.
 * Pure.
 *
 * @param array[]  $contacts
 * @param array[]  $users
 * @param string[] $names     of records that no contact and no account holds
 * @return array  people (key => name, contact_ids, user_ids), nameless_ids
 *                (contacts without a name)
 */
function pg_privacy_people(array $contacts, array $users, array $names)
{
    $people = array();
    $nameless = array();
    $key_of = array();

    $add = function ($name) use (&$people) {
        $key = 'n' . substr(hash('sha256', pg_privacy_name_fold($name)), 0, 24);

        if (!isset($people[$key])) {
            $people[$key] = array('name' => trim((string) preg_replace('/\s+/u', ' ', (string) $name)), 'contact_ids' => array(), 'user_ids' => array());
        }

        return $key;
    };

    foreach ($contacts as $contact) {
        $name = pg_privacy_contact_name($contact);

        if ($name === '') {
            $nameless[] = (int) $contact['id'];
            continue;
        }

        $key = $add($name);
        $people[$key]['contact_ids'][] = (int) $contact['id'];
        $key_of[(int) $contact['id']] = $key;
    }

    foreach ($users as $user) {
        $key = $key_of[(int) ($user['user_contact'] ?? 0)] ?? '';

        if ($key === '') {
            $key = 'u' . (int) $user['user_id'];
            $people[$key] = array('name' => (string) ($user['user_username'] ?? ''), 'contact_ids' => array(), 'user_ids' => array());
        }

        $people[$key]['user_ids'][] = (int) $user['user_id'];
    }

    foreach ($names as $name) {
        if (pg_privacy_name_fold($name) !== '') {
            $add($name);
        }
    }

    return array('people' => $people, 'nameless_ids' => $nameless);
}

/**
 * What the ticks of a form take. A key that is not on the list counts as
 * not ticked. Pure.
 *
 * @param array $people        pg_privacy_people()
 * @param mixed $ticked        keys, null when the form was not sent yet
 * @param bool  $address_only  the tick of the records without a name
 * @return array|null  contact_ids, user_ids, names (folded), address_only;
 *                     null when nothing is ticked
 */
function pg_privacy_people_choice(array $people, $ticked, $address_only)
{
    $meant = array('contact_ids' => array(), 'user_ids' => array(), 'names' => array(), 'address_only' => (bool) $address_only);
    $any = (bool) $address_only;

    foreach ($people['people'] as $key => $person) {
        if (!is_array($ticked) || !in_array((string) $key, array_filter($ticked, 'is_string'), true)) {
            continue;
        }

        $any = true;
        $meant['contact_ids'] = array_merge($meant['contact_ids'], $person['contact_ids']);
        $meant['user_ids'] = array_merge($meant['user_ids'], $person['user_ids']);

        // A username is no name a record carries.
        if (((string) $key)[0] === 'n') {
            $meant['names'][] = pg_privacy_name_fold($person['name']);
        }
    }

    if ($address_only) {
        $meant['contact_ids'] = array_merge($meant['contact_ids'], $people['nameless_ids']);
    }

    return $any ? $meant : null;
}

/**
 * The names of the people of a shared address who are not meant, folded.
 * Pure.
 *
 * @param array $found  pg_privacy_export_find(): people, meant, choose
 * @return string[]  none when the address is not shared
 */
function pg_privacy_people_other_names(array $found)
{
    $names = array();

    foreach ($found['people']['people'] ?? array() as $key => $person) {
        $name = pg_privacy_name_fold($person['name']);

        // A username is no name a record carries.
        if ((((string) $key)[0] === 'n') && !in_array($name, $found['meant']['names'] ?? array(), true)) {
            $names[] = $name;
        }
    }

    return $names;
}

/**
 * Whether a record found by a shared address is about the people meant: by
 * its contact or account; one of somebody else is not, whatever it says;
 * then by the name it carries; one without a name only with its own tick.
 * Pure.
 *
 * @param int    $contact_id
 * @param int    $user_id
 * @param string $name
 * @param array  $meant       pg_privacy_people_choice()
 * @param array  $live        contacts, users: ids that still exist
 * @return bool|null  null for a record nobody can be told from, left out
 */
function pg_privacy_row_is_meant($contact_id, $user_id, $name, array $meant, array $live)
{
    if (in_array((int) $contact_id, $meant['contact_ids'], true) || in_array((int) $user_id, $meant['user_ids'], true)) {
        return true;
    }

    if (in_array((int) $contact_id, $live['contacts'], true) || in_array((int) $user_id, $live['users'], true)) {
        return false;
    }

    $name = pg_privacy_name_fold($name);

    if ($name !== '') {
        return in_array($name, $meant['names'], true);
    }

    return $meant['address_only'] ? true : null;
}

/**
 * The addresses, numbers and keys only the people meant have: a record found
 * by one of these is theirs without a name. Pure.
 *
 * @param string[] $mine
 * @param string[] $others  those somebody of the address who is not meant has
 * @return string[]
 */
function pg_privacy_people_own(array $mine, array $others)
{
    return array_values(array_unique(array_diff(array_map('strval', $mine), array_map('strval', $others))));
}

/**
 * The tables a person is looked up in by address, number or a key of them,
 * and how each says whose a record is: email (the address column), contact,
 * user, name (columns, or SQL where a column alone would mislead), about (the
 * column that names the record a message was sent about), profile (the name a
 * sender gave themselves, which is no name of theirs). One person's
 * address alone takes every row of a table with by_address; where that names a
 * column, by that column alone. A table that is not here says nothing of the
 * person.
 *
 * @return array
 */
function pg_privacy_address_owners()
{
    return array(
        // A counter sale keeps the cashier in user_id.
        'orders'                => array('email' => 'billing_email_address', 'contact' => 'contact_id', 'user' => pg_schema_has('orders', 'type') ? "IF(type = 'local', 0, user_id)" : 'user_id', 'name' => array('billing_first_name', 'billing_last_name')),
        // A parent's account books for each child: the name says who comes.
        'bookings'              => array('email' => 'email', 'user' => 'user_id', 'name' => array('name'), 'name_first' => true),
        'order_withdrawals'     => array('email' => 'email', 'user' => 'user_id', 'name' => array('name')),
        'waiting_tickets'       => array('email' => 'email', 'contact' => 'contact_id', 'name' => array('name')),
        // pg_privacy_person_accounts() says whose each account found is.
        'erp_accounts'          => array('email' => 'email', 'contact' => 'contact_id', 'name' => array('title'), 'by_address' => true),
        'chat_conversations'    => array('by_address' => true, 'email' => 'party_email', 'user' => 'initiator_user_id', 'name' => array('party_name')),
        'ws_mail_conversations' => array('by_address' => 'customer_email', 'email' => 'customer_email', 'contact' => 'contact_id', 'user' => 'user_id', 'name' => array('customer_name')),
        'ws_approval_guests'    => array('email' => 'email', 'name' => array('name')),
        'prototype_links'       => array('email' => 'approver_email', 'name' => array('approver_name')),
        'application_reviewers' => array('email' => 'email', 'user' => 'user_id', 'name' => array('name')),
        // A request is tied to a contact by its address, so the name the
        // person gave says more; an unproven one names nobody.
        'privacy_requests'      => array('email' => 'email', 'contact' => 'contact_id', 'user' => 'user_id', 'name' => array('name'), 'name_first' => true, 'where' => '(received_at > 0)'),
        // Found by an answer: the account and the name are read by
        // _pg_privacy_form_rows(), the address by pg_privacy_form_sender().
        'forms'                 => array('contact' => 'contact_id'),
        'watchers'              => array('user' => 'user_id'),
        'stock_notify'          => array('user' => 'user_id'),
        'email_confirmations'   => array('user' => 'user_id'),
        'consent_log'           => array('contact' => 'contact_id', 'user' => 'user_id'),
        'email_recipients'      => array('contact' => 'contact_id'),
        'feedback_responses'    => array('contact' => 'contact_id'),
        'whatsapp_outbox'       => array('contact' => 'contact_id', 'about' => 'reference'),
        'whatsapp_inbox'        => array('contact' => 'contact_id', 'profile' => 'profile_name'),
        'sms_outbox'            => array('about' => 'reference'),
        'mail_outbox'           => array('about' => 'properties'),
        'membership_activations' => array('contact' => 'contact_id', 'user' => 'user_id'),
        'customer_rhythm'       => array('contact' => 'contact_id'),
        'volunteers'            => array('contact' => 'contact_id'),
    );
}

/**
 * The records of a shared address left out because they name nobody, or
 * somebody not ticked who has no contact and no account, counted once each: what the screens say beside a pack or an erasure.
 *
 * @param string|null $table  null to read the count
 * @param int[]       $ids
 * @param bool        $reset  start again
 * @param array[]|null $rows  is set to them: table => id => place
 * @return int
 */
function pg_privacy_address_left($table = null, array $ids = array(), $reset = false, &$rows = null)
{
    static $left = array();

    if ($reset) {
        $left = array();
    }

    if ($table !== null) {
        $left[$table] = ($left[$table] ?? array()) + array_flip($ids);
    }

    $rows = $left;

    return array_sum(array_map('count', $left));
}

/**
 * The records of a table left out so far.
 *
 * @param string $table
 * @return int[]
 */
function pg_privacy_address_left_ids($table)
{
    $rows = array();
    pg_privacy_address_left(null, array(), false, $rows);

    return array_keys($rows[$table] ?? array());
}

/**
 * The values the records left out were found by, lower-cased: an address,
 * or what a table keeps in its place (its token, another spelling, a hash).
 *
 * @param string[]|null $values  null to read them
 * @param bool          $reset   start again
 * @return string[]
 */
function pg_privacy_address_left_by($values = null, $reset = false)
{
    static $by = array();

    if ($reset) {
        $by = array();
    }

    foreach ((array) $values as $value) {
        $by[mb_strtolower((string) $value, 'UTF-8')] = true;
    }

    return array_map('strval', array_keys($by));
}

/**
 * The marks of the addresses records were left out for: the person tokens an
 * erasure's audit line keeps, never an address. A record whose address is
 * not known ('') or is written in a way of its own (the database compares
 * without accents) counts for each address that is not the person's alone.
 *
 * @param string[]    $emails  the person's
 * @param string[]    $own     those only they have
 * @param string[]    $by      pg_privacy_address_left_by()
 * @param string|null $key     see pg_privacy_person_token()
 * @return string[]
 */
function pg_privacy_address_marks(array $emails, array $own, array $by, $key = null)
{
    $as = array();
    $marks = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');

    foreach ($emails as $email) {
        $as[$email] = array_merge(array((string) $email), ($key === null) ? pg_person_marks($email) : array(pg_privacy_person_token($email, $key)), pg_mail_bounce_spellings_of(array($email)), pg_feedback_person_hashes(array($email)));
    }

    $unknown = array_filter(array_diff($by, $as ? array_merge(...array_values($as)) : array()), function ($value) {
        return ($value === '') || (strpos($value, '@') !== false);
    });

    foreach (array_diff($emails, $own) as $email) {
        if ($unknown || array_intersect($as[$email], $by)) {
            $marks[] = pg_privacy_person_token($email, $key);
        }
    }

    return array_values(array_unique(array_filter($marks, 'strlen')));
}

/**
 * The statement reading the lines that name one of some marks, newest
 * first: an erasure's, and that of a contact that stopped carrying the
 * address or number (action leave). The index on type, id and time keeps it to the lines about people,
 * whatever else the trail holds. Pure.
 *
 * @param string[] $marks  person tokens
 * @return string  '' for none
 */
function pg_privacy_address_kept_query(array $marks)
{
    $likes = array();

    foreach ($marks as $mark) {
        if (pg_privacy_is_person_token($mark)) {
            $likes[] = "(after_json LIKE '%" . $mark . "%')";
        }
    }

    return $likes
        ? "SELECT created_at, action, after_json FROM audit_log WHERE (entity_type = 'person') AND (entity_id = 0) AND (action IN ('erase', 'leave')) AND (" . implode(' OR ', $likes) . ") ORDER BY created_at DESC"
        : '';
}

/**
 * Of some addresses or numbers, those a line marks, with the newest such
 * line. Pure.
 *
 * @param array   $marks  mark => address or number (pg_person_marks_of())
 * @param array[] $lines  created_at, action, after_json, newest first
 * @return array|null  emails (the addresses or numbers), at (unix time), by
 *                     (erase | leave), left (records an erasure left out);
 *                     null for none
 */
function pg_privacy_address_kept_from(array $marks, array $lines)
{
    $kept = null;

    foreach ($lines as $line) {
        $after = json_decode((string) ($line['after_json'] ?? ''), true);
        $named = is_array($after) && is_array($after['marks'] ?? null) ? array_filter($after['marks'], 'is_string') : array();
        $emails = array_values(array_unique(array_map('strval', array_intersect_key($marks, array_flip($named)))));

        if (!$emails) {
            continue;
        }

        if ($kept === null) {
            $kept = array('emails' => array(), 'at' => (int) $line['created_at'], 'by' => (($line['action'] ?? '') === 'leave') ? 'leave' : 'erase', 'left' => (int) ($after['left'] ?? 0));
        }

        $kept['emails'] = array_values(array_unique(array_merge($kept['emails'], $emails)));
    }

    return $kept;
}

/**
 * Whether one of some addresses is marked: such an address is shared from
 * then on, however many names are left on it.
 *
 * @param string[] $emails  normalised
 * @return array|null  pg_privacy_address_kept_from()
 */
function pg_privacy_address_kept(array $emails)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');

    return pg_privacy_marks_kept(pg_person_marks_of($emails));
}

/**
 * Of some addresses or numbers, those a line of the audit trail marks.
 *
 * @param array $marks  mark => address or number (pg_person_marks_of())
 * @return array|null  pg_privacy_address_kept_from()
 */
function pg_privacy_marks_kept(array $marks)
{
    $query = pg_privacy_address_kept_query(array_map('strval', array_keys($marks)));

    return (($query !== '') && pg_audit_ready()) ? pg_privacy_address_kept_from($marks, (array) db_items($query)) : null;
}

/**
 * The ids of some that still exist.
 *
 * @param string $table
 * @param string $column
 * @param int[]  $ids
 * @return int[]
 */
function _pg_privacy_people_live($table, $column, array $ids)
{
    $where = _pg_privacy_export_in($column, _pg_privacy_export_ids($ids));

    return ($where === '') ? array() : _pg_privacy_export_ids((array) db_values("SELECT " . $column . " FROM `" . $table . "` WHERE " . $where));
}

/**
 * The records of a table that hold one of some values, each with whose it
 * is: id, value, contact_id, user_id, name; profile of a table that has one,
 * about_name of messages.
 *
 * @param string $table
 * @param string $column
 * @param array  $values
 * @param string $only    a further condition, '' for none
 * @return array[]
 */
function _pg_privacy_address_rows($table, $column, array $values, $only = '')
{
    $where = _pg_privacy_export_in($column, $values);

    if ($where === '') {
        return array();
    }

    $owners = pg_privacy_address_owners()[$table] ?? array();
    $has = function ($sql) use ($table) {
        return preg_match('/^[a-z_]+$/', $sql) ? pg_schema_has($table, $sql) : true;
    };
    $names = array();

    foreach ($owners['name'] ?? array() as $name) {
        if ($has($name)) {
            $names[] = "IFNULL(" . $name . ", '')";
        }
    }

    // The source stands in an e-mail's properties as they are written: a quote
    // inside the message's own text is escaped there.
    $about = $owners['about'] ?? '';
    $about = (($about !== '') && $has($about))
        ? (($about === 'properties') ? "CASE WHEN LOCATE('\"source\":\"', properties) > 0 THEN SUBSTRING_INDEX(SUBSTRING_INDEX(properties, '\"source\":\"', -1), '\"', 1) ELSE '' END" : $about) : '';

    $rows = (array) db_items("SELECT id, " . $column . " AS value,
            " . ((isset($owners['contact']) && $has($owners['contact'])) ? $owners['contact'] : '0') . " AS contact_id,
            " . ((isset($owners['user']) && $has($owners['user'])) ? $owners['user'] : '0') . " AS user_id,
            " . ($names ? "CONCAT_WS(' ', " . implode(', ', $names) . ")" : "''") . " AS name" . ((isset($owners['profile']) && $has($owners['profile'])) ? ", " . $owners['profile'] . " AS profile" : '') . (($about !== '') ? ", created_at AS made, " . $about . " AS about" : '') . "
        FROM `" . $table . "`
        WHERE " . $where . (($only !== '') ? ' AND ' . $only : ''));

    if (($about === '') || !$rows) {
        return $rows;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

    return pg_privacy_message_owners($rows);
}

/**
 * Of records with whose they are, the ids about the people meant. One of
 * nobody that was found by a value only they have is theirs. One without a
 * contact and an account that is not taken is counted as left out, unless
 * only those without a name are asked for (nameless).
 *
 * @param string  $table
 * @param array[] $rows   _pg_privacy_address_rows()
 * @param array   $meant
 * @param array   $at     id => the address a record was found by, where the
 *                        row's value does not say it
 * @return int[]
 */
function _pg_privacy_address_ids($table, array $rows, array $meant, array $at = array())
{
    if (!empty($meant['one'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

        return _pg_privacy_export_ids(array_diff(_pg_privacy_export_column($rows, 'id'), pg_privacy_tied_ids($table, $rows, $meant)));
    }

    $live = array(
        'contacts' => _pg_privacy_people_live('contacts', 'id', array_column($rows, 'contact_id')),
        'users'    => _pg_privacy_people_live('user', 'user_id', array_column($rows, 'user_id')),
    );
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');
    $own = pg_email_spellings($meant['own'] ?? array());
    $name_first = !empty(pg_privacy_address_owners()[$table]['name_first']);
    $ids = array();
    $left = array();
    $by = array();

    if (!empty($meant['by_number'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');
    }

    foreach (pg_privacy_tied_since($table, $rows) as $row) {
        $row = empty($meant['by_number']) ? $row : pg_privacy_number_named($table, $row);
        $by_name = $name_first && (pg_privacy_name_fold($row['name']) !== '');
        $is = pg_privacy_row_is_meant($by_name ? 0 : pg_privacy_held_contact($table, $row, $meant), $by_name ? 0 : (int) $row['user_id'], $row['name'], $meant, $live);

        if (($is === null) && (in_array(mb_strtolower((string) $row['value']), $own, true) || (!empty($meant['by_number']) && ($row['profile'] !== '') && in_array($row['profile'], $meant['profiles'], true)))) {
            $is = true;
        }

        // One in the name of somebody not ticked, with nobody behind it, is
        // left out as well as one that names nobody.
        $named = ($is === false) && empty($meant['nameless']) && !in_array((int) $row['contact_id'], $live['contacts'], true) && !in_array((int) $row['user_id'], $live['users'], true);

        if ($is) {
            $ids[] = (int) $row['id'];
        } elseif (($is === null) || $named) {
            $left[] = (int) $row['id'];
            $by = array_merge($by, $at[(int) $row['id']] ?? array($row['value']));
        }
    }

    // Those of a shared number are counted by themselves (found['number']).
    if (empty($meant['by_number'])) {
        pg_privacy_address_left($table, $left);
        pg_privacy_address_left_by($by);
    }

    return _pg_privacy_export_ids($ids);
}

/**
 * The condition finding a person's records in a table by an address, a
 * number or a key of them. For one person it is "column IN (…)" without the
 * records tied to somebody else; with a choice made, the ids of the records
 * about the people meant.
 *
 * @param string     $table
 * @param string     $column
 * @param array      $values
 * @param array|null $meant   pg_privacy_whose(); null asks nobody whose a
 *                            record is; former in it: table => ids taken
 *                            beside those
 * @param string     $alias   the table's alias in the query, with its dot
 * @return string  '' when there is nothing to find
 */
function pg_privacy_address_where($table, $column, array $values, $meant, $alias = '')
{
    if (!is_array($meant)) {
        return _pg_privacy_export_in($alias . $column, $values);
    }

    // Those found at an address or number they had before (privacy_former.php).
    if (!empty($meant['former'])) {
        return _pg_privacy_export_any(array(
            pg_privacy_address_where($table, $column, $values, array('former' => array()) + $meant, $alias),
            _pg_privacy_export_in($alias . 'id', _pg_privacy_export_ids($meant['former'][$table] ?? array())),
        ));
    }

    if (!$values || !pg_schema_has($table, $column)) {
        return '';
    }

    if (!empty($meant['one'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');
        $found = _pg_privacy_export_in($alias . $column, $values);
        $tied = _pg_privacy_export_in($alias . 'id', pg_privacy_tied_by_value($table, $column, $values, $meant));

        return ($tied === '') ? $found : '(' . $found . ' AND NOT ' . $tied . ')';
    }

    return _pg_privacy_export_in($alias . 'id', _pg_privacy_address_ids($table, _pg_privacy_address_rows($table, $column, $values), $meant));
}

/**
 * Whose some form submissions are: the contact, the account when a visitor
 * sent it for nobody else, and the name answered in the fields filed as the
 * contact's first and last name.
 *
 * @param int[] $form_ids
 * @return array[]  id, value (''), contact_id, user_id, name
 */
function _pg_privacy_form_rows(array $form_ids)
{
    $where = _pg_privacy_export_in('id', _pg_privacy_export_ids($form_ids));

    if ($where === '') {
        return array();
    }

    $rows = array();

    $found = (array) db_items("SELECT id, contact_id, user_id, ip_address FROM forms WHERE " . $where);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');
    $member_ids = pg_privacy_member_accounts(pg_privacy_own_forms_asked($found));
    $another = pg_privacy_forms_for_another($found);

    foreach ($found as $row) {
        $rows[(int) $row['id']] = array('id' => $row['id'], 'contact_id' => $row['contact_id'], 'user_id' => in_array((int) $row['id'], $another, true) ? 0 : pg_privacy_own_form_user_id($row, $member_ids), 'value' => '', 'name' => '', 'parts' => array());
    }

    foreach ((array) db_items("SELECT d.form_id, d.data, f.contact_field FROM form_data AS d INNER JOIN form_fields AS f ON f.id = d.form_field_id WHERE " . _pg_privacy_export_in('d.form_id', array_keys($rows) ?: array(0)) . " AND (f.contact_field IN ('first_name', 'last_name')) ORDER BY d.id") as $answer) {
        $rows[(int) $answer['form_id']]['parts'] += array((string) $answer['contact_field'] => trim((string) $answer['data']));
    }

    foreach ($rows as $id => $row) {
        $rows[$id]['name'] = trim(($row['parts']['first_name'] ?? '') . ' ' . ($row['parts']['last_name'] ?? ''));
    }

    return array_values($rows);
}

/**
 * Of form submissions an earlier revision of which held an address in a
 * field, those about the people meant (pg_privacy_revised_not_tied() for one
 * person).
 *
 * @param int[]      $form_ids
 * @param array|null $meant
 * @param array      $at        id => addresses, see _pg_privacy_address_ids()
 * @return int[]
 */
function pg_privacy_address_form_ids(array $form_ids, $meant, array $at = array())
{
    if (!empty($meant['one'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

        return pg_privacy_revised_not_tied($form_ids, $meant);
    }

    return is_array($meant) ? _pg_privacy_address_ids('forms', _pg_privacy_form_rows($form_ids), $meant, $at) : $form_ids;
}

/**
 * Of form fields that hold an address, those in a submission or an order
 * about the people meant (pg_privacy_cells_not_tied() for one person).
 *
 * @param int[]      $cell_ids  form_data ids
 * @param array|null $meant
 * @return int[]
 */
function pg_privacy_address_cell_ids(array $cell_ids, $meant)
{
    if (!is_array($meant) || !$cell_ids) {
        return $cell_ids;
    }

    $cells = (array) db_items("SELECT id, form_id, order_id, form_field_id, data FROM form_data WHERE " . _pg_privacy_export_in('id', $cell_ids));

    if (!empty($meant['one'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

        return pg_privacy_cells_not_tied($cells, $meant);
    }

    $at = array('form_id' => array(), 'order_id' => array());

    foreach ($cells as $cell) {
        foreach (array_keys($at) as $column) {
            $at[$column][(int) $cell[$column]][] = pg_privacy_normalize_email((string) $cell['data']);
        }
    }

    $forms = pg_privacy_address_form_ids(_pg_privacy_export_column($cells, 'form_id'), $meant, $at['form_id']);
    $orders = _pg_privacy_address_ids('orders', _pg_privacy_address_rows('orders', 'id', _pg_privacy_export_column($cells, 'order_id')), $meant, $at['order_id']);

    return _pg_privacy_export_column(array_filter($cells, function ($cell) use ($forms, $orders) {
        return in_array((int) $cell['form_id'], $forms, true) || in_array((int) $cell['order_id'], $orders, true);
    }), 'id');
}

/**
 * The names records of some addresses carry that no contact and no account
 * holds: people staff can tick though they have no contact.
 *
 * @param string[] $emails
 * @return array[]  folded name => name, emails (those its records carry), and
 *                  counts: false when only tables one person's address alone
 *                  takes (by_address) carry it, which do not make the address
 *                  shared
 */
function pg_privacy_address_names(array $emails)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

    $names = array();
    $rows = array();

    foreach (pg_privacy_address_owners() as $table => $owners) {
        if (isset($owners['email'], $owners['name']) && pg_schema_has($table, $owners['email'])) {
            $found = pg_privacy_tied_since($table, _pg_privacy_address_rows($table, $owners['email'], $emails));

            // One whose person is erased names nobody.
            if ($found && ($table === 'privacy_requests')) {
                $held = pg_privacy_erase_held_requests();
                $found = array_filter($found, function ($row) use ($held) {
                    return !in_array((int) $row['id'], $held, true);
                });
            }

            if (isset($owners['where'])) {
                $kept = array_flip(_pg_privacy_export_ids((array) db_values("SELECT id FROM `" . $table . "` WHERE " . $owners['where'] . " AND " . _pg_privacy_export_in('id', _pg_privacy_export_column($found, 'id') ?: array(0)))));
                $found = array_filter($found, function ($row) use ($kept) {
                    return isset($kept[(int) $row['id']]);
                });
            }

            foreach ($found as $row) {
                $rows[] = array('counts' => empty($owners['by_address'])) + $row;
            }
        }
    }

    $by_address = _pg_privacy_export_in('data', $emails);

    if ($by_address !== '') {
        $rows = array_merge($rows, pg_privacy_tied_since('forms', _pg_privacy_form_rows((array) db_values("SELECT DISTINCT form_id FROM form_data WHERE (form_id > 0) AND " . $by_address . " LIMIT 5000"))));
    }

    $contacts = _pg_privacy_people_live('contacts', 'id', array_column($rows, 'contact_id'));
    $users = _pg_privacy_people_live('user', 'user_id', array_column($rows, 'user_id'));

    foreach ($rows as $row) {
        if (!in_array((int) $row['contact_id'], $contacts, true) && !in_array((int) $row['user_id'], $users, true) && (pg_privacy_name_fold($row['name']) !== '')) {
            $name = pg_privacy_name_fold($row['name']);
            $one = $names[$name] ?? array('emails' => array(), 'counts' => false);
            $counts = !empty($row['counts'] ?? true);
            // A form does not say which of the addresses it was found by.
            $at = !$counts ? array() : (((string) $row['value'] === '') ? $emails : array(pg_privacy_normalize_email($row['value'])));
            $names[$name] = array('name' => $row['name'], 'emails' => array_values(array_unique(array_merge($one['emails'], $at))), 'counts' => $one['counts'] || $counts);
        }
    }

    return $names;
}

/**
 * A person found by a shared address, narrowed to the people meant. Until
 * staff have chosen it holds no more than the contact and the account asked
 * for by id, so a caller that cannot ask never takes several people.
 *
 * @param array      $found  person, users, contacts: everybody of the address;
 *                           merged of pg_privacy_merged_add()
 * @param array      $seed   pg_privacy_export_seed()
 * @param array      $input  people (the ticked keys), address_only
 * @param array|null $kept   pg_privacy_address_kept()
 * @param array[]    $names  pg_privacy_address_names()
 * @return array  found with people (and in it kept), choose (bool), meant
 */
function pg_privacy_people_narrow(array $found, array $seed, array $input, $kept = null, array $names = array())
{
    $people = pg_privacy_people(array_values($found['contacts']), array_values($found['users']), array_column($names, 'name'));

    if (!empty($found['merged'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_merged.php');
        $people = pg_privacy_merged_people($people, $found['merged'], $found['users']);
    }

    foreach ($people['people'] as $key => $person) {
        // One who has a contact or an account, with another address now.
        if (!$person['contact_ids'] && !$person['user_ids'] && !empty($names[pg_privacy_name_fold($person['name'])]['tied'])) {
            $people['people'][$key]['tied'] = true;
        }
    }

    $people += array('kept' => $kept);
    $meant = pg_privacy_people_choice($people, $input['people'] ?? null, !empty($input['address_only']));
    $choose = ($meant === null);

    if ($choose) {
        $meant = array('contact_ids' => $seed['contact_ids'], 'user_ids' => $seed['user_ids'], 'names' => array(), 'address_only' => false);
    } elseif (!$meant['address_only']) {
        // A contact without a name carries only the address, as a record does.
        $nameless = array_intersect_key($found['contacts'], array_flip($people['nameless_ids']));
        pg_privacy_address_left('contacts', array_keys($nameless));
        pg_privacy_address_left_by(array_map('pg_privacy_normalize_email', array_column($nameless, 'email_address')));
    }

    $contacts = array_intersect_key($found['contacts'], array_flip($meant['contact_ids']));
    $users = array_intersect_key($found['users'], array_flip($meant['user_ids']));
    $person = pg_privacy_export_merge(array('emails' => $seed['emails'], 'user_ids' => array(), 'contact_ids' => array(), 'actors' => $seed['actors']), array(), $contacts);

    foreach ($users as $user) {
        $person['emails'] = pg_privacy_export_merge(array('emails' => $person['emails']), array(array('user_email' => $user['user_email'])), array())['emails'];
    }

    $person['user_ids'] = _pg_privacy_export_ids($meant['user_ids']);
    $person['contact_ids'] = _pg_privacy_export_ids($meant['contact_ids']);

    // What somebody of the address who is not meant has too says nothing,
    // nor does one with the name of such a person on a record of it,
    // nor does an address an earlier erasure found shared.
    $others = pg_privacy_export_merge(array(), array_diff_key($found['users'], $users), array_diff_key($found['contacts'], $contacts));
    $meant['others_phones'] = pg_privacy_export_phones(array_values(array_diff_key($found['contacts'], $contacts)));
    $named = array_column(array_diff_key($names, array_flip($meant['names'])), 'emails');
    $meant['own'] = pg_privacy_people_own($person['emails'], array_merge($others['emails'], $seed['emails'], $kept['emails'] ?? array(), ...array_values($named)));

    return array('person' => $person, 'users' => $users, 'contacts' => $contacts, 'people' => $people, 'choose' => $choose, 'meant' => $meant);
}

/**
 * The contact and account a new request is tied to: with a shared address
 * the ones that carry the name the person gave, or none.
 *
 * @param string $email
 * @param string $name
 * @param int    $user_id  the account that sent it, 0 for none
 * @return array  contact_id, user_id
 */
function pg_privacy_request_person($email, $name, $user_id = 0)
{
    $found = pg_privacy_export_find(array('email' => $email));

    // A shared number alone leaves no doubt who has the address.
    if (!isset($found['meant'])) {
        return array(
            'contact_id' => (int) (reset($found['person']['contact_ids']) ?: 0),
            'user_id'    => ((int) $user_id > 0) ? (int) $user_id : (int) (reset($found['person']['user_ids']) ?: 0),
        );
    }

    $person = array('contact_ids' => array(), 'user_ids' => array());

    foreach ($found['people']['people'] as $one) {
        if (((int) $user_id > 0) ? in_array((int) $user_id, $one['user_ids'], true) : (pg_privacy_name_fold($one['name']) === pg_privacy_name_fold($name))) {
            $person = $one;
            break;
        }
    }

    return array(
        'contact_id' => (int) (reset($person['contact_ids']) ?: 0),
        'user_id'    => ((int) $user_id > 0) ? (int) $user_id : (int) (reset($person['user_ids']) ?: 0),
    );
}

/**
 * The ticks: who is meant, and the records that carry only the address. Pure
 * but for lang().
 *
 * @param array  $people   pg_privacy_people()
 * @param mixed  $ticked   keys ticked, null for none yet
 * @param bool   $address_only
 * @param string $id       a prefix for the fields' ids
 * @return string markup, inside a form
 */
function pg_privacy_people_fields(array $people, $ticked, $address_only, $id = 'privacy')
{
    $ticked = is_array($ticked) ? array_filter($ticked, 'is_string') : array();
    $row = function ($name, $value, $checked, $label, $note) use ($id) {
        $field = $id . '_' . preg_replace('/[^a-z0-9_]/', '', $name . '_' . $value);

        return '<div class="form-field mb-3"><div class="d-flex align-items-start gap-3"><input type="checkbox" class="pg-checkbox mt-1" id="' . h($field) . '" name="' . h($name) . '" value="' . h($value) . '"' . ($checked ? ' checked' : '') . '>'
            . '<label class="pg-text-2 text-break" for="' . h($field) . '">' . h($label) . (($note !== '') ? '<span class="d-block pg-text-meta">' . h($note) . '</span>' : '') . '</label></div></div>';
    };
    $html = '';

    foreach ($people['people'] as $key => $person) {
        $notes = array();

        if ($person['user_ids']) {
            $notes[] = lang('User account');
        }

        if ($person['contact_ids']) {
            $notes[] = lang('Contact');
        }

        $html .= $row('people[]', (string) $key, in_array((string) $key, $ticked, true), $person['name'], implode(' · ', $notes ?: array(!empty($person['tied']) ? lang('Has a record of this address') : lang('Named on a record, without a contact'))));
    }

    $kept = $people['kept'] ?? null;
    $number = $people['number'] ?? null;
    if (is_array($number)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');
    }

    $number_row = !is_array($number) ? '' : $row('number_only', '1', $number['ticked'], lang('Also the records that carry only the phone number'), trim(pg_privacy_number_text($number) . ' ' . pg_privacy_number_named_text($number['named'] ?? 0)))
        . '<input type="hidden" name="number_shown" value="1">';

    // So is one they had before (privacy_former.php). number_shown says that
    // the form may be sent with nothing ticked.
    $former = $people['former'] ?? null;
    $former_set = '';

    if (is_array($former)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_former.php');
        $former_set = '<fieldset class="border-0 p-0 m-0"><legend class="pg-title-status">' . h(lang('A former address or phone number')) . '</legend>'
            . $row('former_only', '1', $former['ticked'], lang('Also the records that carry only what the person had before'), pg_privacy_former_text($former))
            . '<input type="hidden" name="number_shown" value="1"></fieldset>';
    }

    // Only a number is shared: the person is clear, nobody else is listed.
    if (!$people['people'] && !$people['nameless_ids'] && !is_array($kept) && (($number_row !== '') || ($former_set !== ''))) {
        return (($number_row !== '') ? '<fieldset class="border-0 p-0 m-0"><legend class="pg-title-status">' . h(lang('A shared phone number')) . '</legend>' . $number_row . '</fieldset>' : '') . $former_set;
    }

    return '<fieldset class="border-0 p-0 m-0"><legend class="pg-title-status">' . h(lang('Who is meant?')) . '</legend>'
        . '<p class="pg-text-2">' . h((is_array($kept) && (count($people['people']) < 2))
            ? (($kept['by'] === 'leave')
                ? lang('Another contact had this address before. Tick what the request is about: only that is taken.')
                : lang('An earlier erasure found this address shared. Tick what the request is about: only that is taken.'))
            : lang('Several people share this address. Tick the person the request is about: only their records are taken.')) . '</p>'
        . $html
        . $row('address_only', '1', $address_only, lang('Also the records that carry only the address'), is_array($kept)
            ? pg_privacy_address_kept_text($kept)
            : lang('They name nobody, so they may be about any of these people.'))
        . $number_row . '</fieldset>' . $former_set;
}

/**
 * The ticks a form sent.
 *
 * @param array $post
 * @return array  people (null when the form had none), address_only,
 *                number_only, former_only
 */
function pg_privacy_people_input(array $post)
{
    return array(
        'people'       => isset($post['people']) && is_array($post['people']) ? array_values(array_filter($post['people'], 'is_string')) : null,
        'address_only' => (($post['address_only'] ?? '') === '1'),
        'number_only'  => (($post['number_only'] ?? '') === '1'),
        'former_only'  => (($post['former_only'] ?? '') === '1'),
    );
}

/**
 * The sentence for the records pg_privacy_address_left() counts; '' for
 * none. Pure but for lang().
 *
 * @param int $count
 * @return string
 */
function pg_privacy_address_left_text($count)
{
    if ((int) $count <= 0) {
        return '';
    }

    return ((int) $count === 1)
        ? lang('1 record of this address is left out: it carries only the address, or the name of somebody who is not ticked.')
        : lang(array('string' => '{var:1} records of this address are left out: they carry only the address, or the name of somebody who is not ticked.', 'vars' => array(pg_format_number((int) $count, 0))));
}

/**
 * The sentence beside the tick of a marked address: the day of the erasure
 * and how many records it left out, or the day a contact stopped carrying it.
 *
 * @param array $kept  pg_privacy_address_kept()
 * @return string
 */
function pg_privacy_address_kept_text(array $kept)
{
    $day = get_absolute_time(array('timestamp' => (int) $kept['at'], 'type' => 'date', 'format' => 'plain_text'));

    if ($kept['by'] === 'leave') {
        return lang(array('string' => 'Another contact had this address until it was deleted, merged or changed on {var:1}: it cannot be told whose they are.', 'vars' => array($day)));
    }

    return ((int) $kept['left'] === 1)
        ? lang(array('string' => 'The erasure of {var:1} left 1 record out: it could not be told whose it is.', 'vars' => array($day)))
        : lang(array('string' => 'The erasure of {var:1} left {var:2} records out: it could not be told whose they are.', 'vars' => array($day, pg_format_number((int) $kept['left'], 0))));
}

/**
 * The choice as hidden fields, for the forms that act on a person already
 * chosen. Pure.
 *
 * @param array $input  people, address_only, number_only, former_only
 * @return string markup
 */
function pg_privacy_people_hidden(array $input)
{
    $html = !empty($input['address_only']) ? '<input type="hidden" name="address_only" value="1">' : '';
    $html .= !empty($input['number_only']) ? '<input type="hidden" name="number_only" value="1">' : '';
    $html .= !empty($input['former_only']) ? '<input type="hidden" name="former_only" value="1">' : '';

    foreach (is_array($input['people'] ?? null) ? $input['people'] : array() as $key) {
        $html .= '<input type="hidden" name="people[]" value="' . h((string) $key) . '">';
    }

    return $html;
}

/**
 * The card of the export and erasure screens that asks who is meant; ''
 * when neither the address nor a number is shared. Records left out, and
 * those of the number under another name, are said where there is no tick to
 * say it beside.
 *
 * @param string $action  the screen the form goes to
 * @param array  $found   pg_privacy_export_find()
 * @param array  $input   email, user_id, contact_id, fediverse, people,
 *                        address_only
 * @param bool   $sent    the ticks were sent, so none is an error
 * @param int    $left    pg_privacy_address_left()
 * @return string markup
 */
function pg_privacy_people_card($action, array $found, array $input, $sent, $left)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_number_talks.php');
    // The Workspace conversations of the number are said with or without a tick.
    $named_text = trim(((empty($found['choose']) && empty($found['people']['number'])) ? pg_privacy_number_named_text($found['number']['named'] ?? 0) : '') . ' ' . pg_privacy_talks_said($found));
    $named_text = ($named_text !== '') ? '
            <div class="alert theme-warning">' . h($named_text) . '</div>' : '';

    $left_text = empty($found['choose']) ? pg_privacy_address_left_text($left) : '';
    $left_text = ($left_text !== '') ? '<div class="alert theme-warning">' . h($left_text) . '</div>' : '';

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_former.php');
    $former_text = pg_privacy_former_others_text($found);
    $named_text .= ($former_text !== '') ? '
            <div class="alert theme-warning">' . h($former_text) . '</div>' : '';

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_merged.php');
    $merged_text = pg_privacy_merged_text($found);
    $named_text = (($merged_text !== '') ? '
            <div class="alert theme-info">' . h($merged_text) . '</div>' : '') . $named_text;

    if (empty($found['people'])) {
        return $named_text . $left_text;
    }

    $hidden = '';

    foreach (array('email', 'user_id', 'contact_id', 'fediverse') as $name) {
        $hidden .= '<input type="hidden" name="' . $name . '" value="' . h((string) ($input[$name] ?? '')) . '">';
    }

    return $named_text . '
            <div class="card mb-12">
                <div class="card-body">'
        . (($sent && !empty($found['choose'])) ? '<div class="alert theme-danger" role="alert">' . h($found['people']['people'] ? pg_privacy_people_none_text() : lang('Nothing is ticked. Nobody is named at this address any more: only its records can be ticked.')) . '</div>' : '')
        . $left_text . '
                    <form action="' . h($action) . '" method="post" class="disable_shortcut">
                        ' . get_token_field() . $hidden . '<input type="hidden" name="choose" value="1">
                        ' . pg_privacy_people_fields($found['people'], $input['people'] ?? null, !empty($input['address_only'])) . '
                        <button type="submit" class="pg-button pg-button-fill">' . h(lang('Show their records')) . '</button>
                    </form>
                </div>
            </div>';
}

/**
 * What is said when nobody is ticked. Pure but for lang().
 *
 * @return string
 */
function pg_privacy_people_none_text()
{
    return lang('Nobody is ticked. Tick the person the request is about.');
}

/**
 * Keeps, for the session, who staff ticked on a request's drawer.
 *
 * @param int   $request_id
 * @param array $choice      pg_privacy_people_input()
 * @return bool  whether anything is ticked
 */
function pg_privacy_request_people_keep($request_id, array $choice)
{
    $_SESSION['pg_privacy_request_people'] = array('id' => (int) $request_id) + $choice;

    return !empty($choice['people']) || !empty($choice['address_only']);
}

/**
 * The ticks kept for a request.
 *
 * @param int $request_id
 * @return array  people (null for none), address_only
 */
function pg_privacy_request_people_kept($request_id)
{
    $kept = $_SESSION['pg_privacy_request_people'] ?? null;

    return (is_array($kept) && ((int) ($kept['id'] ?? 0) === (int) $request_id))
        ? array('people' => $kept['people'] ?? null, 'address_only' => !empty($kept['address_only']), 'number_only' => !empty($kept['number_only']), 'former_only' => !empty($kept['former_only']))
        : array('people' => null, 'address_only' => false, 'number_only' => false, 'former_only' => false);
}

/**
 * Whether the ticks sent are the ones whose records were shown. An erasure
 * under way goes on with the ticks it began with: its screen draws none that
 * could be compared.
 *
 * @param int   $request_id
 * @param array $choice      pg_privacy_people_input()
 * @param bool  $begun       whether the request's erasure is under way
 * @return bool
 */
function pg_privacy_request_people_same($request_id, array $choice, $begun = false)
{
    if ($begun) {
        return true;
    }

    $plain = function (array $one) {
        $people = array_map('strval', is_array($one['people'] ?? null) ? $one['people'] : array());
        sort($people);

        return array($people, !empty($one['address_only']), !empty($one['number_only']), !empty($one['former_only']));
    };

    return $plain($choice) === $plain(pg_privacy_request_people_kept($request_id));
}
