<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whose is what waits about a person who is erased: an event for a webhook
 * or a flow, a flow's queued start, a flow's run. Each is a copy of a record
 * and goes as the erasure goes with that record. One whose record is gone
 * goes by the contact or account it names, then by the name it carries; one
 * without a name by the ticks for what carries the address or the number
 * alone. What is left out in doubt is counted.
 *
 * pg_privacy_webhook_names_person() is the judge; it asks here. A record is
 * read once an erasure, those of a piece of rows together
 * (pg_privacy_waiting_read()).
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
 * The record an event was made from, where the erasure judges that record:
 * its table and its id. Pure.
 *
 * @param string $event
 * @param array  $data
 * @return array  table ('' for none), id
 */
function pg_privacy_waiting_record($event, array $data)
{
    $tables = array(
        'order.'              => 'orders',
        'marketplace.order.'  => 'orders',
        'shipment.problem'    => 'orders',
        'booking.'            => 'bookings',
        'queue.'              => 'waiting_tickets',
        'form.'               => 'forms',
        'application.'        => 'forms',
        'customer.'           => 'contacts',
        'affiliate.'          => 'contacts',
        'contact_group.joined' => 'contacts',
        'user.'               => 'user',
        'whatsapp.'           => 'whatsapp_inbox',
        'feedback.'           => 'feedback_responses',
        'prototype.'          => 'prototype_links',
    );
    $id = $data['id'] ?? 0;

    if (((string) $event === 'content.review_due') && (($data['kind'] ?? '') === 'record')) {
        return array('forms', is_scalar($id) ? (int) $id : 0);
    }

    foreach ($tables as $start => $table) {
        if (strpos((string) $event, $start) === 0) {
            $id = ($table === 'prototype_links') ? ($data['link_id'] ?? 0) : $id;

            return array($table, is_scalar($id) ? (int) $id : 0);
        }
    }

    return array('', 0);
}

/**
 * Whom an event names by itself: what is asked when its record is gone or it
 * has none. The contact of a bounce was only looked up by its address and
 * says nothing. Pure.
 *
 * @param string $event
 * @param array  $data
 * @return array  contact_ids, user_id, account (an ERP record's current
 *                account), name, profile
 */
function pg_privacy_waiting_named($event, array $data)
{
    $event = (string) $event;
    $starts = function (array $with) use ($event) {
        foreach ($with as $start) {
            if (strpos($event, $start) === 0) {
                return true;
            }
        }

        return false;
    };
    $id = function ($key) use ($data) {
        return is_scalar($data[$key] ?? null) ? (int) $data[$key] : 0;
    };
    $text = function ($key) use ($data) {
        return is_scalar($data[$key] ?? null) ? (string) $data[$key] : '';
    };
    $contacts = array($id('contact_id'), $id('customer_id'));

    if ($starts(array('customer.', 'affiliate.', 'contact_group.joined'))) {
        $contacts = array($id('id'));
    } elseif ($starts(array('mail.'))) {
        $contacts = array();
    }

    foreach ((array) ($data['cells'] ?? array()) as $cell) {
        if (is_array($cell) && (($cell['kind'] ?? '') === 'contact') && is_scalar($cell['id'] ?? null)) {
            $contacts[] = (int) $cell['id'];
        }
    }

    return array(
        'contact_ids' => array_values(array_unique(array_filter($contacts))),
        'user_id'     => $starts(array('booking.', 'course.')) ? $id('user_id') : ($starts(array('credit.')) ? $id('account_id') : ($starts(array('user.')) ? $id('id') : 0)),
        'account'     => $starts(array('erp.account.')) ? $id('id') : ($starts(array('erp.')) ? $id('account_id') : 0),
        // What a run keeps of its customer has no event.
        'name'        => ($starts(array('booking.', 'queue.', 'credit.')) || (($event === '') && isset($data['contact_id']))) ? $text('name') : '',
        'profile'     => $starts(array('whatsapp.')) ? $text('profile_name') : '',
    );
}

/**
 * An erasure's scope, ready to judge what waits: the records it takes of the
 * tables events are made from (waiting_<table>_ids), read before anything is
 * written, and waiting, where what was asked once is kept.
 *
 * @param array $scope  see pg_privacy_erase_scope()
 * @param array $found  pg_privacy_export_find()
 * @param array $input  number_only
 * @return array
 */
function pg_privacy_waiting_scope(array $scope, array $found, array $input)
{
    $tables = pg_privacy_erase_tables();

    foreach (array('bookings', 'waiting_tickets', 'whatsapp_inbox', 'feedback_responses') as $table) {
        $find = array_filter($tables[$table]['find'], function ($column) use ($table) {
            return pg_schema_has($table, $column);
        }, ARRAY_FILTER_USE_KEY);
        $where = $find ? pg_privacy_erase_where($find, $scope, $table) : '';
        // With those an earlier run of the same erasure had found.
        $scope['waiting_' . $table . '_ids'] = _pg_privacy_export_ids(array_merge((array) ($scope['waiting_' . $table . '_ids'] ?? array()),
            ($where === '') ? array() : (array) db_values("SELECT id FROM `" . $table . "` WHERE " . $where)));
    }

    $is = array();

    foreach (array('orders', 'bookings', 'waiting_tickets', 'forms', 'contacts', 'user', 'whatsapp_inbox', 'feedback_responses', 'prototype_links') as $table) {
        $is[$table] = array_fill_keys(pg_privacy_waiting_taken($table, $scope), 'taken') + array_fill_keys(pg_privacy_address_left_ids($table), 'left');
    }

    $scope['waiting'] = (object) array(
        'found'   => $found,
        'ticked'  => !empty($input['number_only']),
        // table => id => taken or left
        'is'      => $is,
        // what an event is looked through for: every address and number of
        // theirs, shared or not
        // and those they had before, where the record alone decides
        'emails'  => array_flip(pg_email_spellings(array_merge((array) $scope['emails'], (array) ($scope['former_emails'] ?? array())))),
        'pattern' => pg_privacy_addresses_pattern(array_merge((array) $scope['emails'], (array) ($scope['former_emails'] ?? array()))),
        // table => id => whose it is, false for a record that is gone
        'rows'    => array(),
        // contacts, users: id => whether it still exists
        'live'    => array('contacts' => array(), 'users' => array()),
        // the numbers found shared though no record of them was in doubt
        'shared'  => null,
        // place:id => number, why (only, named, profile)
        'numbers' => array(),
        // place => ids left out, and the addresses they stand under, not
        // counted yet
        'left'    => array(),
        'left_by' => array(),
    );

    return $scope;
}

/**
 * The ids of a table an erasure takes. Pure.
 *
 * @param string $table
 * @param array  $scope
 * @return int[]
 */
function pg_privacy_waiting_taken($table, array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    // An event has no day beside a contact's number: only one nobody else had.
    if ($table === 'contacts') {
        return pg_privacy_scope_contact_numbers($scope);
    }

    $lists = array('orders' => 'order_ids', 'forms' => 'form_ids', 'user' => 'user_ids', 'prototype_links' => 'prototype_link_ids');

    return array_map('intval', array_merge((array) ($scope[$lists[$table] ?? ''] ?? array()), (array) ($scope['waiting_' . $table . '_ids'] ?? array()),
        ($table === 'bookings') ? (array) ($scope['booking_ids'] ?? array()) : array()));
}

/**
 * Whether an event's record is one the erasure takes, or one it leaves out
 * as nobody can be told from it. Pure.
 *
 * @param string $event
 * @param array  $data
 * @param array  $scope
 * @return string  taken, left or ''
 */
function pg_privacy_waiting_record_is($event, array $data, array $scope)
{
    list($table, $id) = pg_privacy_waiting_record($event, $data);

    return ($id > 0) ? ($scope['waiting']->is[$table][$id] ?? '') : '';
}

/**
 * Reads whose the records of some events are, and which contacts and
 * accounts they name still exist, all those not known yet together.
 *
 * @param array[] $events  event, data
 * @param array   $scope   pg_privacy_waiting_scope()
 */
function pg_privacy_waiting_read(array $events, array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

    $known = $scope['waiting'];
    $ask = array();
    $named = array('contacts' => array(), 'users' => array());

    foreach ($events as $one) {
        list($table, $id) = pg_privacy_waiting_record($one[0], $one[1]);
        $says = pg_privacy_waiting_named($one[0], $one[1]);
        $named['contacts'] = array_merge($named['contacts'], $says['contact_ids']);
        $named['users'][] = $says['user_id'];

        if (($id > 0) && !in_array($table, array('contacts', 'user'), true) && !isset($known->rows[$table][$id])) {
            $ask[$table][$id] = $id;
        }
    }

    foreach ($ask as $table => $ids) {
        $rows = !pg_schema_has($table) ? array() : (($table === 'forms') ? _pg_privacy_form_rows($ids) : _pg_privacy_address_rows($table, 'id', $ids));
        $known->rows[$table] = ($known->rows[$table] ?? array()) + array_column(pg_privacy_tied_since($table, $rows), null, 'id') + array_fill_keys($ids, false);

        foreach ($rows as $row) {
            $named['contacts'][] = (int) $row['contact_id'];
            $named['users'][] = (int) $row['user_id'];
        }
    }

    foreach (array('contacts' => array('contacts', 'id'), 'users' => array('user', 'user_id')) as $kind => $of) {
        $new = array_diff(array_unique(array_filter($named[$kind])), array_keys($known->live[$kind]));

        if ($new) {
            $known->live[$kind] += array_fill_keys(_pg_privacy_people_live($of[0], $of[1], $new), true) + array_fill_keys($new, false);
        }
    }
}

/**
 * The person's addresses and numbers an event carries as a value of its own.
 * Pure.
 *
 * @param array $data
 * @param array $scope  emails, phones
 * @return array  emails, phones: the values as they stand there
 */
function pg_privacy_waiting_values(array $data, array $scope)
{
    $emails = pg_email_spellings((array) ($scope['emails'] ?? array()));
    $phones = (array) ($scope['phones'] ?? array());
    $values = array('emails' => array(), 'phones' => array());

    array_walk_recursive($data, function ($value) use ($emails, $phones, &$values) {
        if (!is_string($value) || ($value === '')) {
            return;
        }

        if (in_array(mb_strtolower(trim($value)), $emails, true)) {
            $values['emails'][] = mb_strtolower(trim($value));
        } elseif (pg_privacy_webhook_is_phone($value, $phones)) {
            $values['phones'][] = $value;
        }
    });

    return $values;
}

/**
 * Whether a number is shared though the person's records left no doubt about
 * it, so nobody was asked (pg_privacy_people_with_numbers()): another contact
 * has it, or it is marked. Asked once an erasure.
 *
 * @param string $value
 * @param array  $scope
 * @return bool
 */
function pg_privacy_waiting_number_shared($value, array $scope)
{
    $known = $scope['waiting'];

    if ($known->shared === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');
        $known->shared = pg_privacy_numbers_shared(array_map('strval', (array) $scope['phones']), array(), $known->found, pg_privacy_waiting_names($scope['meant'], $scope))['shared'];
    }

    return pg_privacy_webhook_is_phone($value, $known->shared);
}

/**
 * The person's names an event's is compared with, folded: those ticked; of
 * one person all they have and had. Pure.
 *
 * @param array $meant  pg_privacy_whose() or pg_privacy_number_meant()
 * @param array $scope
 * @return string[]
 */
function pg_privacy_waiting_names(array $meant, array $scope)
{
    return empty($meant['one']) ? (array) $meant['names']
        : array_values(array_unique(array_merge($meant['called'], array_map('pg_privacy_name_fold', (array) ($scope['names'] ?? array())))));
}

/**
 * Whether a record the erasure takes is taken by the tick of a shared number
 * alone: what waits of it is counted beside the tick, ticked or not.
 *
 * @param array $row     contact_id, user_id, name; profile where it has one
 * @param array $values  pg_privacy_waiting_values()
 * @param array $scope
 * @return string  only or profile, '' for no
 */
function pg_privacy_waiting_by_tick(array $row, array $values, array $scope)
{
    $by_number = $scope['number_meant'] ?? array();
    $live = $scope['waiting']->live;
    $profile = pg_privacy_name_fold($row['profile'] ?? '');

    if (empty($by_number['by_number']) || !$scope['waiting']->ticked || $values['emails'] || !$values['phones'] || (pg_privacy_name_fold($row['name']) !== '')
        || !empty($live['contacts'][(int) $row['contact_id']]) || !empty($live['users'][(int) $row['user_id']])
        || in_array($profile, $by_number['profiles'], true) || pg_privacy_webhook_is_phone($values['phones'][0], (array) $by_number['own'])) {
        return '';
    }

    return ($profile !== '') ? 'profile' : 'only';
}

/**
 * What the erasure does with an event that touches the person, as with the
 * record it was made from.
 *
 * @param string $event
 * @param array  $data
 * @param array  $scope  pg_privacy_waiting_scope()
 * @return array  is: theirs, others (somebody else's record), left (in
 *                doubt, or in the name of somebody not meant) or '' (about no
 *                record of a person); emails (those a left one stands under),
 *                number and why (only, named, profile) of one that is asked
 *                about by a number, also when its tick takes it
 */
function pg_privacy_waiting_verdict($event, array $data, array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    pg_privacy_waiting_read(array(array($event, $data)), $scope);

    $known = $scope['waiting'];
    $meant = $scope['meant'];
    $answer = function ($is, array $emails = array(), $number = '', $why = '') {
        return array('is' => $is, 'emails' => $emails, 'number' => $number, 'why' => $why);
    };
    list($table, $id) = pg_privacy_waiting_record($event, $data);
    $record = pg_privacy_waiting_record_is($event, $data, $scope);
    $values = pg_privacy_waiting_values($data, $scope);

    $row = $known->rows[$table][$id] ?? false;

    if ($record === 'left') {
        return $answer('left', $values['emails']);
    }

    if ($record === 'taken') {
        $ticked = ($row !== false) ? pg_privacy_waiting_by_tick($row, $values, $scope) : '';

        return $answer('theirs', array(), ($ticked !== '') ? $values['phones'][0] : '', $ticked);
    }

    $says = pg_privacy_waiting_named($event, $data);
    $held = array_map('intval', (array) ($scope['held_contact_ids'] ?? array()));
    $contacts = array_diff($says['contact_ids'], $held);

    if ($row !== false) {
        $contacts = array(pg_privacy_held_contact($table, $row, $meant));
        $says = array('contact_ids' => $contacts, 'user_id' => (int) $row['user_id'], 'name' => (string) $row['name'], 'profile' => (string) ($row['profile'] ?? '')) + $says;
    }

    $name = pg_privacy_name_fold($says['name']);
    $theirs = array_intersect($contacts, $meant['contact_ids']) || in_array($says['user_id'], $meant['user_ids'], true);
    $others = array_filter($contacts, function ($contact) use ($known) {
        return !empty($known->live['contacts'][$contact]);
    }) || !empty($known->live['users'][$says['user_id']])
        || (($says['account'] > 0) && !in_array($says['account'], array_map('intval', (array) ($scope['account_ids'] ?? array())), true));
    // A booking is whose name it carries, whoever's account made it.
    $names = pg_privacy_waiting_names($meant, $scope);
    $for_them = ($table === 'bookings') && ($name !== '') && in_array($name, $names, true);
    $for_other = ($table === 'bookings') && ($name !== '') && $names && !$for_them;

    // The contact of a bounce was looked up by the address, which decides.
    $names_record = !$others && !($values['emails'] && (strpos((string) $event, 'mail.') === 0)) && pg_privacy_webhook_names_record($event, $data, $scope);

    if (!$for_other && ($theirs || $names_record)) {
        return $answer('theirs');
    }

    if (!$theirs && $others && !$for_them) {
        return $answer('others');
    }

    $emails = $values['emails'];
    $doubt = null;

    if ($emails) {
        if (($name !== '') && $names) {
            $is = in_array($name, $names, true);
        } else {
            $is = ($name === '') ? ($meant['address_only'] || array_intersect($emails, pg_email_spellings((array) $meant['own']))) : !empty($meant['one']);
        }

        if ($is) {
            return $answer('theirs');
        }

        $doubt = $answer('left', $emails);
    }

    // By a number: it has a tick of its own.
    $by_number = $scope['number_meant'] ?? $meant;
    $names = pg_privacy_waiting_names($by_number, $scope);
    $profile = pg_privacy_name_fold($says['profile']);

    foreach ($values['phones'] as $value) {
        if (($name !== '') && ($names || empty($by_number['one']))) {
            if (in_array($name, $names, true)) {
                return $answer('theirs');
            }

            $doubt = $doubt ?? $answer('left', array(), $value, 'named');
            continue;
        }

        $asked = !empty($by_number['by_number']);
        $known_profile = ($profile !== '') && in_array($profile, $asked ? $by_number['profiles'] : $names, true);
        $own = $asked ? pg_privacy_webhook_is_phone($value, (array) $by_number['own'])
            : ((($profile === '') || !$names) && !pg_privacy_waiting_number_shared($value, $scope));

        if ($known_profile || $own) {
            return $answer('theirs');
        }

        $why = ($profile !== '') ? 'profile' : 'only';

        if ($known->ticked) {
            return $answer('theirs', array(), $value, $why);
        }

        $doubt = $doubt ?? $answer('left', array(), $value, $why);
    }

    // A record of nobody, found by no address and no number of theirs.
    return $doubt ?? $answer(($row !== false) ? 'others' : '');
}

/**
 * Counts what is left out with the records that are: by an address, or by a
 * number, whose tick says how many it is about.
 *
 * @param string $place    the table it waits in
 * @param int    $id
 * @param array  $verdict  pg_privacy_waiting_verdict()
 * @param array  $scope
 */
function pg_privacy_waiting_count($place, $id, array $verdict, array $scope)
{
    if ($verdict['number'] !== '') {
        $scope['waiting']->numbers[$place . ':' . (int) $id] = array('number' => preg_replace('/\D/', '', $verdict['number']), 'why' => $verdict['why']);
    } elseif ($verdict['is'] === 'left') {
        $scope['waiting']->left[$place][] = (int) $id;
        $scope['waiting']->left_by += array_flip($verdict['emails']);
    }
}

/**
 * Puts what was counted among the records left out, all at once.
 *
 * @param array $scope
 */
function pg_privacy_waiting_counted(array $scope)
{
    if (!isset($scope['waiting'])) {
        return;
    }

    foreach ($scope['waiting']->left as $place => $ids) {
        pg_privacy_address_left($place, $ids);
    }

    pg_privacy_address_left_by(array_map('strval', array_keys($scope['waiting']->left_by)));
    $scope['waiting']->left = array();
    $scope['waiting']->left_by = array();
}

/**
 * The person's addresses taken out of the words of an event that is not
 * theirs: of somebody's record, or one in doubt, those only they have.
 * Pure.
 *
 * @param string $is     pg_privacy_waiting_verdict()
 * @param array  $scope
 * @return string[]
 */
function pg_privacy_waiting_said_emails($is, array $scope)
{
    return ($is === '') ? (array) $scope['plain_emails'] : (array) $scope['meant']['own'];
}

/**
 * Whether a value is the address or the number a record carries of its own
 * holder, which stays with it. Pure.
 *
 * @param string $key
 * @param string $value
 * @return bool
 */
function pg_privacy_waiting_own_field($key, $value)
{
    return in_array((string) $key, array('email', 'address', 'phone', 'from'), true) && (preg_match('/\s/', trim((string) $value)) !== 1);
}

/**
 * An event's or a run's values with some words replaced; what a record
 * carries of its own holder stays. Pure.
 *
 * @param mixed    $value     decoded as objects: an empty {} stays one
 * @param string[] $patterns  pg_privacy_addresses_pattern(), pg_privacy_names_pattern()
 * @param string   $name      what stands there from now on
 * @param bool     $keep_own  pg_privacy_waiting_own_field()
 * @param string   $key
 * @return mixed
 */
function pg_privacy_waiting_replaced($value, array $patterns, $name, $keep_own, $key = '')
{
    if (is_array($value) || is_object($value)) {
        foreach ($value as $at => $inner) {
            $new = pg_privacy_waiting_replaced($inner, $patterns, $name, $keep_own, (string) $at);

            if (is_object($value)) {
                $value->$at = $new;
            } else {
                $value[$at] = $new;
            }
        }

        return $value;
    }

    if (!is_string($value) || ($keep_own && pg_privacy_waiting_own_field($key, $value))) {
        return $value;
    }

    return array_reduce($patterns, function ($text, $pattern) use ($name) {
        return pg_privacy_name_replaced($text, $pattern, $name);
    }, $value);
}
