<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The events about an erased person that wait to be sent to an application
 * or a chat service, or to be tried again (api_webhook_queue): each keeps
 * what it said and is sent without their name, address and number, as the
 * record it was made from now reads. An event is theirs by a record or an
 * address it names, never by the name alone. One already delivered is gone
 * from the queue.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_flows.php');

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
 * Whether an event is about the person: the record it is about or names is
 * theirs, or one of its values is or holds their address or is their number.
 * Pure.
 *
 * @param string $event
 * @param array  $data   the event's data
 * @param array  $scope  see pg_privacy_erase_scope()
 * @return bool
 */
function pg_privacy_webhook_names_person($event, array $data, array $scope)
{
    $records = array('customer.' => 'contact', 'affiliate.' => 'contact', 'order.' => 'order', 'marketplace.order.' => 'order', 'form.' => 'form', 'application.' => 'form');
    $id = (int) ($data['id'] ?? 0);

    foreach ($records as $start => $type) {
        if ((strpos((string) $event, $start) === 0) && pg_privacy_flow_names_person($event, array(), $scope, array($type, $id))) {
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
        array('erp.account.', 'id', 'account_ids'),
        array('erp.', 'account_id', 'account_ids'),
        array('prototype.', 'link_id', 'prototype_link_ids'),
    );

    foreach ($lists as $row) {
        if ((strpos((string) $event, $row[0]) === 0) && ((int) ($data[$row[1]] ?? 0) > 0) && in_array((int) $data[$row[1]], array_map('intval', (array) ($scope[$row[2]] ?? array())), true)) {
            return true;
        }
    }

    if (pg_privacy_flow_names_person($event, $data, $scope)) {
        return true;
    }

    // An address inside a longer text, and a number that is theirs alone.
    $address = pg_privacy_addresses_pattern((array) ($scope['plain_emails'] ?? array()));
    $meant = $scope['number_meant'] ?? null;
    $phones = (is_array($meant) && empty($meant['address_only'])) ? (array) $meant['own'] : (array) ($scope['phones'] ?? array());
    $found = false;

    array_walk_recursive($data, function ($value) use ($address, $phones, &$found) {
        $found = $found || (is_string($value) && ((($address !== '') && (preg_match($address, $value) === 1)) || pg_privacy_webhook_is_phone($value, $phones)));
    });

    return $found;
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
 * as the service it goes to takes no null. Pure.
 *
 * @param array    $row      webhook_id, event, payload
 * @param array    $scope    see pg_privacy_erase_scope(), with names
 * @param string   $pattern  pg_privacy_names_pattern() of the names
 * @param string   $name     what stands where the name was
 * @return string|null
 */
function pg_privacy_webhook_payload(array $row, array $scope, $pattern, $name)
{
    $chat = ((int) $row['webhook_id'] === 0);
    $part = $chat ? 'body' : 'data';
    $values = json_decode((string) $row['payload'], true);

    if (!is_array($values) || !is_array($values[$part] ?? null) || !pg_privacy_webhook_names_person($chat ? '' : $row['event'], $values[$part], $scope)) {
        return null;
    }

    // As objects from here on: an empty {} must not come back as [].
    $body = json_decode((string) $row['payload']);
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

        foreach ($rows as $row) {
            $last = (int) $row['id'];
            $new = pg_privacy_webhook_payload($row, $scope, $pattern, $name);

            if ($new !== null) {
                $use($last, $new);
            }
        }
    } while (count($rows) === PG_PRIVACY_COPIED_PIECE);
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
