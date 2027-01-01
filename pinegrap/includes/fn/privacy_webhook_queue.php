<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The events about an erased person that wait to be sent to an application
 * or a chat service, or to be tried again (api_webhook_queue): each keeps
 * what it said and is sent without their name, address and number, as the
 * record it was made from now reads. An event is theirs by a record or an
 * address it names, never by the name alone; one of somebody else's record
 * is sent as it is (includes/fn/privacy_waiting.php). One already delivered
 * is gone from the queue.
 *
 * pg_privacy_webhook_names_person() is the one rule that says whether an
 * event is about a person, wherever it waits: here, or as what a flow heard,
 * is to start with or runs on (includes/fn/privacy_flows.php).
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_copied_texts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_waiting.php');

/**
 * What an event about the person says of them, by the start of its name:
 * the value the erasure gives the same field of the record ('{name}' is the
 * erased person's name; an address reads null, as the API answers it). Pure.
 *
 * @param string $event
 * @return array  field of data => value
 */
function pg_privacy_webhook_fields($event)
{
    $fields = array(
        'booking.'       => array('name' => '{name}', 'email' => null),
        'queue.'         => array('name' => '', 'phone' => '', 'email' => ''),
        'credit.'        => array('name' => '{name}'),
        'customer.'      => array('email' => null),
        'user.'          => array('username' => '{name}', 'email' => null),
        'affiliate.'     => array('affiliate_name' => '{name}', 'affiliate_code' => ''),
        'order.created'  => array('notes' => '', 'tax_number' => '', 'tax_office' => ''),
        'order.cancelled' => array('reason' => ''),
        'marketplace.order.imported' => array('tax_number' => '', 'tax_office' => ''),
        'feedback.'      => array('comment' => ''),
        'prototype.approved'          => array('name' => '{name}', 'note' => ''),
        'prototype.changes_requested' => array('name' => '{name}', 'note' => ''),
        'mail.'          => array('address' => null),
        'whatsapp.'      => array('from' => '', 'profile_name' => '', 'body' => ''),
        'erp.account.'   => array('title' => '{name}', 'tax_number' => ''),
        'erp.quote.'     => array('signer_name' => '{name}', 'note' => ''),
    );
    $of = array();

    foreach ($fields as $start => $values) {
        if (strpos((string) $event, $start) === 0) {
            $of += $values;
        }
    }

    return $of;
}

/**
 * Whether a record is one of the person's, or what an event carries names one
 * of their contacts or orders under its own name, a contact, an order or a
 * submission linked in a table row's cell. Pure.
 *
 * @param array $data
 * @param array $scope   see pg_privacy_erase_scope()
 * @param array $record  type (contact, order, form), id
 * @return bool
 */
function pg_privacy_event_names_record(array $data, array $scope, array $record = array('', 0))
{
    // An event has no day beside the number: only one nobody else had.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $scope['contact_ids'] = pg_privacy_scope_contact_numbers($scope);
    $lists = array('contact' => 'contact_ids', 'order' => 'order_ids', 'form' => 'form_ids');
    $holds = function ($list, $id) use ($scope) {
        return ((int) $id > 0) && in_array((int) $id, array_map('intval', (array) ($scope[$list] ?? array())), true);
    };
    $records = array($record, array($data['record_type'] ?? '', $data['record_id'] ?? 0));

    foreach ((array) ($data['cells'] ?? array()) as $cell) {
        $records[] = is_array($cell) ? array($cell['kind'] ?? '', $cell['id'] ?? 0) : array('', 0);
    }

    foreach ($records as $one) {
        if (is_scalar($one[0]) && isset($lists[(string) $one[0]]) && $holds($lists[(string) $one[0]], $one[1])) {
            return true;
        }
    }

    $keys = array('contact_id' => 'contact_ids', 'customer_id' => 'contact_ids', 'order_id' => 'order_ids');
    $found = false;

    array_walk_recursive($data, function ($value, $key) use ($holds, $keys, &$found) {
        if ((is_int($value) || (is_string($value) && ctype_digit($value))) && isset($keys[(string) $key]) && $holds($keys[(string) $key], $value)) {
            $found = true;
        }
    });

    return $found;
}

/**
 * Whether an event is about the person: it goes as the record it was made
 * from (pg_privacy_waiting_verdict()), or its words mention an address only
 * they have. Without who is meant (a scope of lists alone) whatever touches
 * them is theirs.
 *
 * @param string $event
 * @param array  $data   the event's data
 * @param array  $scope  see pg_privacy_erase_scope()
 * @param bool   $theirs  only one that is theirs: an address inside a longer
 *                        text does not count, as the event may be another
 *                        person's whose words mention them
 * @param array|null $verdict  is set to pg_privacy_waiting_verdict(), null for
 *                        an event that does not touch the person
 * @return bool
 */
function pg_privacy_webhook_names_person($event, array $data, array $scope, $theirs = false, &$verdict = null)
{
    $verdict = null;

    if (!isset($scope['waiting'])) {
        return pg_privacy_webhook_touches_person($event, $data, $scope, $theirs);
    }

    if (!pg_privacy_webhook_touches_person($event, $data, $scope)) {
        return false;
    }

    $verdict = pg_privacy_waiting_verdict($event, $data, $scope);

    if (($verdict['is'] === 'theirs') || $theirs) {
        return $verdict['is'] === 'theirs';
    }

    $address = pg_privacy_addresses_pattern(pg_privacy_waiting_said_emails($verdict['is'], $scope));

    return ($address !== '') && (pg_privacy_waiting_replaced($data, array($address), '', $verdict['is'] !== '') !== $data);
}

/**
 * Whether an event touches the person at all: the record it is about or
 * names is theirs, or one of its values is or holds their address or is
 * their number. Of an erasure every address and number of theirs, shared or
 * not, and a record it leaves out in doubt. Pure.
 *
 * @param string $event
 * @param array  $data
 * @param array  $scope
 * @param bool   $theirs  not by an address inside a longer text
 * @return bool
 */
function pg_privacy_webhook_touches_person($event, array $data, array $scope, $theirs = false)
{
    $known = $scope['waiting'] ?? null;

    if ((($known !== null) && (pg_privacy_waiting_record_is($event, $data, $scope) !== '')) || pg_privacy_webhook_names_record($event, $data, $scope)) {
        return true;
    }

    // An address, also inside a longer text, and a number.
    $emails = ($known !== null) ? $known->emails : array_flip(pg_email_spellings((array) ($scope['plain_emails'] ?? array())));
    $address = $theirs ? '' : (($known !== null) ? $known->pattern : pg_privacy_addresses_pattern((array) ($scope['plain_emails'] ?? array())));
    $meant = ($known !== null) ? null : ($scope['number_meant'] ?? null);
    $phones = (is_array($meant) && empty($meant['address_only'])) ? (array) $meant['own'] : (array) ($scope['phones'] ?? array());
    $found = false;

    array_walk_recursive($data, function ($value) use ($emails, $address, $phones, &$found) {
        $found = $found || (is_string($value) && ($value !== '') && ((strpos($value, '@') === false) ? pg_privacy_webhook_is_phone($value, $phones)
            : (isset($emails[mb_strtolower(trim($value))]) || (($address !== '') && (preg_match($address, $value) === 1)))));
    });

    return $found;
}

/**
 * Whether the record an event is about, or one it names, is the person's.
 * Pure.
 *
 * @param string $event
 * @param array  $data
 * @param array  $scope
 * @return bool
 */
function pg_privacy_webhook_names_record($event, array $data, array $scope)
{
    $records = array('customer.' => 'contact', 'affiliate.' => 'contact', 'order.' => 'order', 'marketplace.order.' => 'order', 'form.' => 'form', 'application.' => 'form');
    $id = (int) ($data['id'] ?? 0);

    foreach ($records as $start => $type) {
        if ((strpos((string) $event, $start) === 0) && pg_privacy_event_names_record(array(), $scope, array($type, $id))) {
            return true;
        }
    }

    // Records only some events are about: the start of their names, the field
    // that holds the id, the list it is looked for in.
    $lists = array(
        array('user.', 'id', 'user_ids'),
        array('booking.', 'id', 'booking_ids'),
        array('booking.', 'user_id', 'user_ids'),
        array('course.', 'user_id', 'user_ids'),
        array('credit.', 'account_id', 'user_ids'),
        array('contact_group.joined', 'id', 'contact_ids'),
        array('marketplace.order.imported', 'id', 'order_ids'),
        array('shipment.problem', 'id', 'order_ids'),
        array('erp.account.', 'id', 'account_ids'),
        array('erp.', 'account_id', 'account_ids'),
        array('prototype.', 'link_id', 'prototype_link_ids'),
    );

    foreach ($lists as $row) {
        if ((strpos((string) $event, $row[0]) === 0) && ((int) ($data[$row[1]] ?? 0) > 0) && in_array((int) $data[$row[1]], array_map('intval', (array) ($scope[$row[2]] ?? array())), true)) {
            return true;
        }
    }

    $record = (((string) $event === 'content.review_due') && (($data['kind'] ?? '') === 'record')) ? array('form', $id) : array('', 0);

    return pg_privacy_event_names_record($data, $scope, $record);
}

/**
 * Whether a value is one of the numbers, however it is written. Pure.
 *
 * @param string   $value
 * @param string[] $phones  as pg_sms_number() writes them
 * @return bool
 */
function pg_privacy_webhook_is_phone($value, array $phones)
{
    if (!$phones || (preg_match('/^[+\d][\d\s().-]{6,24}$/', $value) !== 1)) {
        return false;
    }

    return in_array(preg_replace('/\D/', '', $value), array_map(function ($phone) {
        return preg_replace('/\D/', '', (string) $phone);
    }, $phones), true);
}

/**
 * A waiting event's text without the person; null when it is not about them
 * or nothing in it changes. A chat message has no fields: it is theirs by
 * their address alone, and an address in it becomes the name's replacement,
 * as the service it goes to takes no null. An event that is not theirs loses
 * the mention of them alone.
 *
 * @param array    $row      webhook_id, event, payload
 * @param array    $scope    see pg_privacy_erase_scope(), with names
 * @param string   $pattern  pg_privacy_names_pattern() of the names
 * @param string   $name     what stands where the name was
 * @param array|null $verdict  see pg_privacy_webhook_names_person()
 * @return string|null
 */
function pg_privacy_webhook_payload(array $row, array $scope, $pattern, $name, &$verdict = null)
{
    $chat = ((int) $row['webhook_id'] === 0);
    $part = $chat ? 'body' : 'data';
    $values = json_decode((string) $row['payload'], true);

    if (!is_array($values) || !is_array($values[$part] ?? null) || !pg_privacy_webhook_names_person($chat ? '' : $row['event'], $values[$part], $scope, false, $verdict)) {
        return null;
    }

    // As objects from here on: an empty {} must not come back as [].
    $body = json_decode((string) $row['payload']);

    if (($verdict !== null) && ($verdict['is'] !== 'theirs')) {
        $address = pg_privacy_addresses_pattern(pg_privacy_waiting_said_emails($verdict['is'], $scope));
        $body->$part = pg_privacy_waiting_replaced($body->$part, array($address, $pattern), $name, $verdict['is'] !== '');

        return pg_json_encode_answer($body);
    }

    $address = pg_privacy_addresses_pattern((array) ($scope['emails'] ?? array()));
    $phones = (array) ($scope['phones'] ?? array());
    $replace = function ($value) use (&$replace, $address, $phones, $pattern, $name, $chat) {
        if (is_array($value) || is_object($value)) {
            foreach ($value as $key => $inner) {
                if (is_object($value)) {
                    $value->$key = $replace($inner);
                } else {
                    $value[$key] = $replace($inner);
                }
            }

            return $value;
        }

        if (!is_string($value) || ($value === '')) {
            return $value;
        }

        if (pg_privacy_webhook_is_phone($value, $phones)) {
            return '';
        }

        $without = pg_privacy_name_replaced($value, $address, $name);

        if (!$chat && ($without === $name) && ($value !== $name)) {
            return null;
        }

        return pg_privacy_name_replaced($without, $pattern, $name);
    };

    foreach ($chat ? array() : pg_privacy_webhook_fields($row['event']) as $field => $value) {
        if (isset($body->data->$field)) {
            $body->data->$field = ($value === '{name}') ? (string) $name : $value;
        }
    }

    // The words a payment took from the bank's line go whole, as on the payment.
    if ((strpos((string) $row['event'], 'erp.receipt.') === 0) && isset($body->data->description) && in_array((int) ($body->data->id ?? 0), (array) ($scope['bank_cash_ids'] ?? array()), true)) {
        $body->data->description = lang('Bank statement line');
    }

    $body->$part = $replace($body->$part);
    $new = pg_json_encode_answer($body);

    return (($new === null) || ($new === pg_json_encode_answer(json_decode((string) $row['payload'])))) ? null : $new;
}

/**
 * Goes through the queue a piece at a time and hands on every event that has
 * to change.
 *
 * @param array    $scope
 * @param callable $use  the row's id, its new payload
 */
function _pg_privacy_webhook_queue_each(array $scope, $use)
{
    if (!pg_schema_has('api_webhook_queue', 'payload')) {
        return;
    }

    $name = lang('Deleted customer');
    $pattern = pg_privacy_names_pattern((array) ($scope['names'] ?? array()));
    $last = 0;

    do {
        $rows = (array) db_items("SELECT id, webhook_id, event, payload FROM api_webhook_queue WHERE id > " . $last . " ORDER BY id LIMIT " . PG_PRIVACY_COPIED_PIECE);

        $touched = array();

        foreach ($rows as $row) {
            $last = (int) $row['id'];
            $values = json_decode((string) $row['payload'], true);
            $chat = ((int) $row['webhook_id'] === 0);
            $data = is_array($values) ? ($values[$chat ? 'body' : 'data'] ?? null) : null;

            if (is_array($data) && pg_privacy_webhook_touches_person($chat ? '' : $row['event'], $data, $scope)) {
                $touched[] = array($chat ? '' : (string) $row['event'], $data, $row);
            }
        }

        if ($touched && isset($scope['waiting'])) {
            pg_privacy_waiting_read($touched, $scope);
        }

        foreach ($touched as $one) {
            $new = pg_privacy_webhook_payload($one[2], $scope, $pattern, $name, $verdict);

            if ($verdict !== null) {
                pg_privacy_waiting_count('api_webhook_queue', (int) $one[2]['id'], $verdict, $scope);
            }

            if ($new !== null) {
                $use((int) $one[2]['id'], $new);
            }
        }
    } while (count($rows) === PG_PRIVACY_COPIED_PIECE);

    pg_privacy_waiting_counted($scope);
}

/**
 * The waiting events about the person.
 *
 * @param array $scope  see pg_privacy_copied_scope()
 * @return array  the scope with webhook_event_ids
 */
function pg_privacy_webhook_scope(array $scope)
{
    $scope['webhook_event_ids'] = array();

    _pg_privacy_webhook_queue_each($scope, function ($id) use (&$scope) {
        $scope['webhook_event_ids'][] = $id;
    });

    return $scope;
}

/**
 * The erasure's step for the entry webhook_queue. Reads the queue again
 * rather than the ids found, so an event announced since then is reached;
 * run once more when the records are done, for one announced meanwhile. A
 * row delivered in between is gone and nothing brings it back.
 */
function _pg_privacy_erase_apply_webhook_queue($where, array $fields, array $scope, $name)
{
    _pg_privacy_webhook_queue_each($scope, function ($id, $payload) {
        db("UPDATE api_webhook_queue SET payload = '" . e($payload) . "' WHERE id = '" . (int) $id . "'");
    });
}

/**
 * Whether one of these subscriptions may have told an outside program of a
 * person: it listens to an event that can be about one, and it is sent events
 * now or was sent some before it, or its application, was switched off. An
 * event counts unless its name says it is about the shop's or the site's own
 * things. Pure.
 *
 * @param array $hooks  rows: events (JSON), status, last_success, app_status
 * @return bool
 */
function pg_privacy_webhook_may_hold_person(array $hooks)
{
    $things = '/^(?:product(?!\.review\.)|product_group|inventory|stock|offer|page|experiment|file|content|campaign|zone|tax_zone|shipping_method|currency|calendar_day)\./';

    foreach ($hooks as $hook) {
        $sent = ((string) ($hook['status'] ?? '') !== 'disabled') && ((string) ($hook['app_status'] ?? '') === 'active');

        if (!$sent && ((int) ($hook['last_success'] ?? 0) <= 0)) {
            continue;
        }

        foreach ((array) json_decode((string) ($hook['events'] ?? ''), true) as $event) {
            if (is_string($event) && ($event !== '') && !preg_match($things, $event)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The line beside the confirmation of an erasure: no event tells a connected
 * program of it, so whoever erases deletes the person there too.
 *
 * @return string  markup, '' on a site whose subscriptions tell of nobody
 */
function pg_privacy_webhook_not_told_html()
{
    if (!pg_schema_has('api_webhooks') || !pg_schema_has('api_apps')) {
        return '';
    }

    $hooks = db_items("SELECT api_webhooks.events, api_webhooks.status, api_webhooks.last_success, api_apps.status AS app_status
        FROM api_webhooks INNER JOIN api_apps ON api_apps.id = api_webhooks.app_id");

    return (is_array($hooks) && pg_privacy_webhook_may_hold_person($hooks))
        ? '<div class="alert theme-warning small py-3">' . h(lang('Programs connected by webhook are not told. Delete this person there too.')) . '</div>'
        : '';
}
