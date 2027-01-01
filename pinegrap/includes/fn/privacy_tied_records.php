<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which records found by an address or a phone number are tied to another
 * contact or account that still exists. Such a record is its own holder's:
 * where one person alone has the address it is left out of what a personal
 * data request or a retention rule takes, every other record of the address
 * is taken (pg_privacy_address_where()). Where several people share it, the
 * people ticked decide (privacy_people.php).
 *
 * A message says whose it is by the record it was sent about: a text or
 * WhatsApp message by its reference, an e-mail by its source.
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
 * Whom a lookup by an address asks for: the people ticked where it is
 * shared, else the one person who has it (one), of whose address everything
 * is taken but what is tied to somebody else. Pure.
 *
 * @param array $found  pg_privacy_export_find()
 * @return array  what pg_privacy_people_choice() gives, with own; for one
 *                person also one, emails and called (their names, folded);
 *                former: table => ids, when there are any
 */
function pg_privacy_whose(array $found)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

    // What was found at an address they had before (privacy_former.php).
    $former = !empty($found['former']['rows']) ? array('former' => $found['former']['rows']) : array();

    if (is_array($found['meant'] ?? null)) {
        return $former + $found['meant'];
    }

    $called = array();

    foreach ($found['contacts'] ?? array() as $contact) {
        $called[] = pg_privacy_name_fold(pg_privacy_contact_name($contact));
    }

    return $former + array(
        'one'          => true,
        'contact_ids'  => array_map('intval', $found['person']['contact_ids'] ?? array()),
        'user_ids'     => array_map('intval', $found['person']['user_ids'] ?? array()),
        'names'        => array(),
        'called'       => array_values(array_filter($called, 'strlen')),
        'address_only' => true,
        'own'          => $found['person']['emails'] ?? array(),
        'emails'       => $found['person']['emails'] ?? array(),
    );
}

/**
 * Whether a record is tied to somebody else who still exists. One of a table
 * whose name says more than its tie (name_first) is the person's when it
 * carries their name. Pure.
 *
 * @param array $row         contact_id, user_id, name
 * @param array $whose       pg_privacy_whose() of one person
 * @param array $live        contacts, users: ids that still exist
 * @param bool  $name_first
 * @return bool
 */
function pg_privacy_row_is_tied(array $row, array $whose, array $live, $name_first = false)
{
    if ($name_first && in_array(pg_privacy_name_fold($row['name'] ?? ''), $whose['called'], true)) {
        return false;
    }

    $contact_id = (int) $row['contact_id'];
    $user_id = (int) $row['user_id'];

    if (in_array($contact_id, $whose['contact_ids'], true) || in_array($user_id, $whose['user_ids'], true)) {
        return false;
    }

    return in_array($contact_id, $live['contacts'], true) || in_array($user_id, $live['users'], true);
}

/**
 * Of records with whose they are, the ids of those tied to somebody else.
 *
 * @param string  $table
 * @param array[] $rows   id, contact_id, user_id, name
 * @param array   $whose  pg_privacy_whose() of one person
 * @return int[]
 */
function pg_privacy_tied_ids($table, array $rows, array $whose)
{
    return _pg_privacy_export_ids(array_column(pg_privacy_tied_rows($table, $rows, $whose), 'id'));
}

/**
 * Of records with whose they are, those tied to somebody else, each with the
 * contact it has by its own day.
 *
 * @param string  $table
 * @param array[] $rows
 * @param array   $whose
 * @return array[]
 */
function pg_privacy_tied_rows($table, array $rows, array $whose)
{
    $owners = pg_privacy_address_owners()[$table] ?? array();

    if (!$rows || (($owners['by_address'] ?? false) === true)) {
        return array();
    }

    $rows = pg_privacy_tied_since($table, $rows);
    $live = array(
        'contacts' => _pg_privacy_people_live('contacts', 'id', array_column($rows, 'contact_id')),
        'users'    => _pg_privacy_people_live('user', 'user_id', array_column($rows, 'user_id')),
    );

    return array_values(array_filter($rows, function ($row) use ($whose, $live, $owners) {
        return pg_privacy_row_is_tied($row, $whose, $live, !empty($owners['name_first']));
    }));
}

/**
 * The records of a table that one person's address or number finds and that
 * are tied to somebody else. A table that ties its rows to nobody is not
 * read, of the others only the rows with a tie that is not the person's.
 *
 * @param string $table
 * @param string $column
 * @param array  $values
 * @param array  $whose  pg_privacy_whose() of one person
 * @return int[]
 */
function pg_privacy_tied_by_value($table, $column, array $values, array $whose)
{
    return _pg_privacy_export_ids(array_column(pg_privacy_tied_rows_by_value($table, $column, $values, $whose), 'id'));
}

/**
 * The same as rows (pg_privacy_tied_rows()).
 *
 * @param string $table
 * @param string $column
 * @param array  $values
 * @param array  $whose
 * @return array[]
 */
function pg_privacy_tied_rows_by_value($table, $column, array $values, array $whose)
{
    $owners = pg_privacy_address_owners()[$table] ?? array();
    $ties = array();

    if (in_array($owners['by_address'] ?? false, array(true, $column), true)) {
        return array();
    }

    foreach (array('contact' => 'contact_ids', 'user' => 'user_ids') as $kind => $key) {
        $tie = $owners[$kind] ?? '';

        if (($tie !== '') && (!preg_match('/^[a-z_]+$/', $tie) || pg_schema_has($table, $tie))) {
            $mine = _pg_privacy_export_ids($whose[$key]);
            $ties[] = "((" . $tie . " > 0)" . ($mine ? " AND (" . $tie . " NOT IN (" . implode(', ', $mine) . "))" : '') . ")";
        }
    }

    if (isset($owners['about']) && pg_schema_has($table, $owners['about'])) {
        $ties[] = "(" . $owners['about'] . " LIKE '%:%')";
    }

    return $ties ? pg_privacy_tied_rows($table, _pg_privacy_address_rows($table, $column, $values, '(' . implode(' OR ', $ties) . ')'), $whose) : array();
}

/**
 * Of records tied to somebody else who still exists, whose they are, where
 * that one has another name: a sign that the address or number the records
 * were found by is or was not one person's alone. A record that carries a
 * name of the person asked for is none, whoever opened it.
 *
 * @param array[]  $rows    pg_privacy_tied_rows(): value, contact_id,
 *                          user_id, name; about_name and profile
 * @param string[] $called  the person's names, folded
 * @return array[]  value, name
 */
function pg_privacy_tied_signs(array $rows, array $called)
{
    $rows = array_filter($rows, function ($row) use ($called) {
        foreach (array('name', 'about_name', 'profile') as $key) {
            $name = pg_privacy_name_fold($row[$key] ?? '');

            if (($name !== '') && in_array($name, $called, true)) {
                return false;
            }
        }

        return true;
    });
    $of_user = _pg_privacy_export_in('user_id', array_filter(_pg_privacy_export_column($rows, 'user_id')));
    $users = ($of_user !== '') ? array_column((array) db_items("SELECT user_id, user_username, user_contact FROM user WHERE " . $of_user), null, 'user_id') : array();
    $of_contact = _pg_privacy_export_in('id', array_filter(array_merge(_pg_privacy_export_column($rows, 'contact_id'), _pg_privacy_export_column($users, 'user_contact'))));
    $contacts = ($of_contact !== '') ? array_column((array) db_items("SELECT id, first_name, last_name FROM contacts WHERE " . $of_contact), null, 'id') : array();
    $signs = array();

    foreach ($rows as $row) {
        $user = $users[(int) $row['user_id']] ?? array();
        // The contact decides, as it does for the record.
        $contact = $contacts[(int) $row['contact_id']] ?? ($contacts[(int) ($user['user_contact'] ?? 0)] ?? array());
        $name = pg_privacy_contact_name($contact);
        $name = (($name === '') && !isset($contacts[(int) $row['contact_id']])) ? (string) ($user['user_username'] ?? '') : $name;

        if (($name !== '') && !in_array(pg_privacy_name_fold($name), $called, true)) {
            $signs[] = array('value' => (string) $row['value'], 'name' => $name);
        }
    }

    return $signs;
}

/**
 * The signs among the records of some addresses (pg_privacy_tied_signs()):
 * those of each table that says whose a record is, and the submissions sent
 * with one of them as the sender's own address.
 *
 * @param string[] $emails
 * @param array    $whose   contact_ids, user_ids and called of everybody who
 *                          has one of the addresses
 * @return array[]  folded name => name, emails
 */
function pg_privacy_address_signs(array $emails, array $whose)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');

    $places = array_map(function ($place) {
        return array($place[0], $place[1]);
    }, pg_privacy_value_places(array('emails')));

    foreach (pg_privacy_address_owners() as $table => $owners) {
        if (isset($owners['email']) && pg_schema_has($table, $owners['email'])) {
            $places[] = array($table, $owners['email']);
        }
    }

    $rows = array();

    foreach (array_unique($places, SORT_REGULAR) as $place) {
        $rows = array_merge($rows, pg_privacy_tied_rows_by_value($place[0], $place[1], $emails, $whose));
    }

    $where = _pg_privacy_export_in('data', $emails);
    $cells = ($where !== '') ? (array) db_items("SELECT form_id, form_field_id, data FROM form_data WHERE (form_id > 0) AND " . $where . " LIMIT 5000") : array();
    $forms = $cells ? pg_privacy_tied_rows('forms', _pg_privacy_form_rows(_pg_privacy_export_column($cells, 'form_id')), $whose) : array();
    $fields = $forms ? pg_privacy_sender_fields(array_column($forms, 'id')) : array();

    foreach ($forms as $form) {
        foreach ($cells as $cell) {
            if (((int) $cell['form_id'] === (int) $form['id']) && in_array((int) $cell['form_field_id'], $fields[(int) $form['id']] ?? array(), true)) {
                $rows[] = array('value' => $cell['data']) + $form;
            }
        }
    }

    $names = array();

    foreach (pg_privacy_tied_signs($rows, $whose['called']) as $sign) {
        $key = pg_privacy_name_fold($sign['name']);
        $names[$key]['name'] = $names[$key]['name'] ?? $sign['name'];
        $names[$key]['emails'] = array_values(array_unique(array_merge($names[$key]['emails'] ?? array(), array(pg_privacy_normalize_email($sign['value'])))));
    }

    return $names;
}

/**
 * Rows with contact_id 0 where the record is an earlier holder's of the
 * number: it is tied to a contact that is gone. One that does not say when
 * it was made stays with whoever has the number.
 *
 * @param string  $table
 * @param array[] $rows   id, contact_id; made where the rows say it
 * @return array[]
 */
function pg_privacy_tied_since($table, array $rows)
{
    $since = pg_contact_since_list(array_column($rows, 'contact_id'));

    if (!$since) {
        return $rows;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $day = pg_privacy_old_tables()[$table][1] ?? '';
    $days = array();
    $asked = array_filter($rows, function ($row) use ($since) {
        return isset($since[(int) $row['contact_id']]);
    });

    if ($asked && ($day !== '') && pg_schema_has($table, $day)) {
        foreach ((array) db_items("SELECT id, " . $day . " AS made FROM `" . $table . "` WHERE " . _pg_privacy_export_in('id', _pg_privacy_export_column($asked, 'id'))) as $row) {
            $days[(int) $row['id']] = (int) $row['made'];
        }

        // An order not paid yet has the day of what it is the fee of.
        $undated = ($table === 'orders') ? array_keys(array_diff_key($days, array_filter($days))) : array();
        $days = ($undated ? pg_contact_since_fee_days($undated) : array()) + $days;
    }

    foreach (array_keys($asked) as $index) {
        $made = $days[(int) $rows[$index]['id']] ?? (int) ($rows[$index]['made'] ?? 0);

        if (($made > 0) && !pg_contact_since_holds((int) $rows[$index]['contact_id'], $made)) {
            $rows[$index]['contact_id'] = 0;
        }
    }

    return $rows;
}

/**
 * What a message is about, by its reference or its source: the table and the
 * record, or the contact itself for a campaign's. Pure.
 *
 * @param mixed $about
 * @return array|null  table, id; null when it names no person's record
 */
function pg_privacy_message_about($about)
{
    // The place of the record's number among the parts.
    $kinds = array(
        'order'       => array('orders', 1),
        'form'        => array('forms', 1),
        'feedback'    => array('feedback_responses', 1),
        'queue'       => array('waiting_tickets', 1),
        'booking'     => array('bookings', 1),
        'stock'       => array('stock_notify', 1),
        'erp_overdue' => array('erp_accounts', 1),
        'volunteer'   => array('volunteers', 2),
        'smscampaign' => array('contacts', 2),
    );
    $parts = is_scalar($about) ? explode(':', (string) $about) : array('');

    if (!isset($kinds[$parts[0]])) {
        return null;
    }

    list($table, $place) = $kinds[$parts[0]];
    $id = $parts[$place] ?? '';

    return (ctype_digit($id) && ((int) $id > 0)) ? array('table' => $table, 'id' => (int) $id) : null;
}

/**
 * Messages with the contact and the account of the record each is about,
 * where the message names no contact itself, and the name on it (about_name;
 * an ERP account's is mostly a company's and is not read). A message about an order or a
 * form went to its own customer only when the record carries the address or
 * number it was sent to: a guest's ticket or a note to staff goes to
 * somebody else.
 *
 * @param array[] $rows  id, value, contact_id, user_id, about, made
 * @return array[]
 */
function pg_privacy_message_owners(array $rows)
{
    $about = array();
    $ids = array();

    foreach ($rows as $index => $row) {
        $one = ((int) $row['contact_id'] > 0) ? null : pg_privacy_message_about($row['about']);

        if ($one !== null) {
            $about[$index] = $one;
            $ids[$one['table']][$one['id']] = $one['id'];
        }
    }

    $owners = array();

    foreach ($ids as $table => $of) {
        if (($table !== 'contacts') && pg_schema_has($table)) {
            $read = ($table === 'forms') ? _pg_privacy_form_rows($of) : _pg_privacy_address_rows($table, 'id', $of);
            $owners[$table] = array_column(pg_privacy_tied_since($table, $read), null, 'id');
        }
    }

    $sent_to = pg_privacy_message_addressees($ids);

    foreach ($about as $index => $one) {
        $row = $rows[$index];

        if ($one['table'] === 'contacts') {
            $rows[$index]['contact_id'] = ($row['made'] > 0) && !pg_contact_since_holds($one['id'], (int) $row['made']) ? 0 : $one['id'];
            continue;
        }

        $owner = $owners[$one['table']][$one['id']] ?? null;
        $to = $sent_to[$one['table']][$one['id']] ?? array();

        if (($owner !== null) && (!isset($sent_to[$one['table']]) || in_array((string) $row['value'], $to, true) || in_array(pg_privacy_normalize_email($row['value']), $to, true))) {
            $rows[$index]['contact_id'] = (int) $owner['contact_id'];
            $rows[$index]['user_id'] = (int) $owner['user_id'];
            $rows[$index]['about_name'] = ($one['table'] === 'erp_accounts') ? '' : (string) $owner['name'];
        }
    }

    return $rows;
}

/**
 * The addresses and numbers some orders and forms carry of their own
 * customer or sender.
 *
 * @param array[] $ids  table => ids
 * @return array[]  orders, forms: id => addresses and numbers; a table that
 *                  was not asked about is not in the answer
 */
function pg_privacy_message_addressees(array $ids)
{
    $to = array();

    if (!empty($ids['orders'])) {
        $to['orders'] = array();

        foreach ((array) db_items("SELECT id, billing_email_address, billing_phone_number, billing_country FROM orders WHERE " . _pg_privacy_export_in('id', $ids['orders'])) as $row) {
            $to['orders'][(int) $row['id']] = array_merge(array(pg_privacy_normalize_email($row['billing_email_address'])), pg_privacy_export_phones(array($row)));
        }
    }

    if (!empty($ids['forms'])) {
        $to['forms'] = array();
        $fields = pg_privacy_sender_fields($ids['forms']);

        foreach ($fields ? (array) db_items("SELECT form_id, form_field_id, data FROM form_data WHERE " . _pg_privacy_export_in('form_id', array_keys($fields))) : array() as $row) {
            if (in_array((int) $row['form_field_id'], $fields[(int) $row['form_id']], true)) {
                $to['forms'][(int) $row['form_id']][] = pg_privacy_normalize_email($row['data']);
            }
        }
    }

    return $to;
}

/**
 * The fields of some submissions that hold their own sender's address, by
 * the rule of pg_privacy_form_sender(): those filed with the contact's
 * address, else the form's only e-mail field where a contact is behind the
 * record.
 *
 * @param int[] $form_ids
 * @return array[]  form id => field ids, forms without one left out
 */
function pg_privacy_sender_fields(array $form_ids)
{
    $where = _pg_privacy_export_in('id', _pg_privacy_export_ids($form_ids));
    $forms = ($where !== '') ? (array) db_items("SELECT id, page_id, contact_id FROM forms WHERE " . $where) : array();
    $pages = array_filter(_pg_privacy_export_column($forms, 'page_id'));
    $filed = array();
    $typed = array();
    $fields = array();

    foreach ($pages ? (array) db_items("SELECT id, page_id, contact_field, type FROM form_fields WHERE " . _pg_privacy_export_in('page_id', $pages) . " AND ((contact_field = 'email_address') OR (type = 'email address'))") : array() as $row) {
        if ((string) $row['contact_field'] === 'email_address') {
            $filed[(int) $row['page_id']][] = (int) $row['id'];
        } else {
            $typed[(int) $row['page_id']][] = (int) $row['id'];
        }
    }

    foreach ($forms as $form) {
        $only = $typed[(int) $form['page_id']] ?? array();
        $own = $filed[(int) $form['page_id']] ?? ((((int) $form['contact_id'] > 0) && (count($only) === 1)) ? $only : array());

        if ($own) {
            $fields[(int) $form['id']] = $own;
        }
    }

    return $fields;
}

/**
 * Of form fields that hold one person's address, those that are not another
 * record's own: a submission or an order tied to somebody else keeps the
 * address it carries of its own sender or customer. A field that names a
 * further person (a second parent, a referee) is about the one asked for.
 *
 * @param array[] $cells  form_data rows: id, form_id, order_id,
 *                        form_field_id, data
 * @param array   $whose  pg_privacy_whose() of one person
 * @return int[]  form_data ids
 */
function pg_privacy_cells_not_tied(array $cells, array $whose)
{
    $forms = pg_privacy_tied_ids('forms', _pg_privacy_form_rows(array_filter(_pg_privacy_export_column($cells, 'form_id'))), $whose);
    $order_ids = array_filter(_pg_privacy_export_column($cells, 'order_id'));
    $orders = $order_ids ? pg_privacy_tied_ids('orders', _pg_privacy_address_rows('orders', 'id', $order_ids), $whose) : array();
    $fields = $forms ? pg_privacy_sender_fields($forms) : array();
    $billed = $orders ? pg_privacy_message_addressees(array('orders' => $orders))['orders'] : array();

    return _pg_privacy_export_column(array_filter($cells, function ($cell) use ($fields, $billed) {
        return !in_array((int) $cell['form_field_id'], $fields[(int) $cell['form_id']] ?? array(), true)
            && !in_array(pg_privacy_normalize_email($cell['data']), $billed[(int) $cell['order_id']] ?? array(), true);
    }), 'id');
}

/**
 * Of submissions an earlier revision of which held one person's address,
 * those where it says something of that person: all but the ones tied to
 * somebody else whose revisions hold it as their own sender's address only.
 *
 * @param int[] $form_ids
 * @param array $whose  pg_privacy_whose() of one person
 * @return int[]
 */
function pg_privacy_revised_not_tied(array $form_ids, array $whose)
{
    $tied = pg_privacy_tied_ids('forms', _pg_privacy_form_rows($form_ids), $whose);

    if (!$tied) {
        return $form_ids;
    }

    $fields = pg_privacy_sender_fields($tied);
    $emails = pg_email_spellings($whose['emails']);
    $about = array();

    foreach ((array) db_items("SELECT form_id, values_json FROM record_revisions WHERE " . _pg_privacy_export_in('form_id', $tied)) as $row) {
        foreach ((array) json_decode((string) $row['values_json'], true) as $field_id => $values) {
            $values = array_map('mb_strtolower', array_filter((array) $values, 'is_string'));

            if (!in_array((int) $field_id, $fields[(int) $row['form_id']] ?? array(), true) && array_intersect($values, $emails)) {
                $about[] = (int) $row['form_id'];
            }
        }
    }

    return array_values(array_diff(array_map('intval', $form_ids), array_diff($tied, $about)));
}

/**
 * The ERP accounts that carry one person's address as their own and are
 * linked to another contact that still exists: a document or a letter sent
 * to it is of that account's holder. An account of an earlier holder of the
 * number (pg_contact_account_holder()) is linked to nobody.
 *
 * @param array $scope  meant (pg_privacy_whose()), emails
 * @return int[]
 */
function pg_privacy_tied_accounts(array $scope)
{
    if (!is_array($scope['meant'] ?? null) || empty($scope['emails']) || !pg_schema_has('erp_accounts', 'contact_id')) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

    $where = _pg_privacy_export_any(array(
        _pg_privacy_export_in('email', $scope['emails']),
        pg_schema_has('erp_accounts', 'invoice_email') ? _pg_privacy_export_in('invoice_email', $scope['emails']) : '',
    ));
    $rows = array_map(function ($row) {
        return $row + array('user_id' => 0, 'name' => '');
    }, (array) db_items("SELECT id, contact_id FROM erp_accounts WHERE (contact_id > 0) AND " . $where));
    $rows = array_filter($rows, function ($row) {
        return pg_contact_account_holder($row['id'], $row['contact_id']) !== 'earlier';
    });
    $live = array('contacts' => _pg_privacy_people_live('contacts', 'id', array_column($rows, 'contact_id')), 'users' => array());

    return _pg_privacy_export_column(array_filter($rows, function ($row) use ($scope, $live) {
        return pg_privacy_row_is_tied($row, $scope['meant'], $live);
    }), 'id');
}

/**
 * Of the audit trail's lines about contacts found by an address in their
 * label, those about another contact that still exists. A line of whoever had
 * the number before, up to that one's delete line, is not among them.
 *
 * @param string[] $emails
 * @param int[]    $contact_ids  the person's
 * @return int[]  audit_log ids
 */
function pg_privacy_tied_contact_lines(array $emails, array $contact_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    $where = _pg_privacy_export_in('label', $emails);
    $lines = ($where !== '') ? (array) db_items("SELECT id, entity_id FROM audit_log WHERE (entity_type = 'contact') AND " . $where) : array();
    $live = array_values(array_diff(_pg_privacy_people_live('contacts', 'id', array_column($lines, 'entity_id')), array_map('intval', $contact_ids)));
    $held = $live ? pg_privacy_held_numbers($live, $live) : array();

    return _pg_privacy_export_ids(array_column(array_filter($lines, function ($line) use ($live, $held) {
        return in_array((int) $line['entity_id'], $live, true) && ((int) $line['id'] > ($held[(int) $line['entity_id']]['line'] ?? 0));
    }), 'id'));
}
