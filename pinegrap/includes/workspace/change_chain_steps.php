<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a chain of changes as it is proposed: two to eight changes on
 * one record and on what hangs on it, checked together and written together
 * or not at all (rows of ws_ai_changes, change_chain.php). They are applied
 * one after the other by change_chain_apply.php.
 *
 * A step may name the record an earlier step of the same chain makes, as
 * "step:<number>", where a field takes ids and as its own id. A step refused
 * now only by what an earlier one ends (ws_change_refusal_key(), and "lifts"
 * of its kind) is taken and waits for it.
 *
 * What the chain knows of a step beside the change itself is kept in the
 * row's snapshot under "chain" (ws_change_chain_meta()).
 *
 * Loaded with require_once where a chain is proposed or stored.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_records.php');

/**
 * How few and how many changes make a chain.
 */
define('WS_CHAIN_STEPS_MIN', 2);
define('WS_CHAIN_STEPS_MAX', 8);

/**
 * The position of the step a value names: 2 for "step:2", 0 for anything
 * else. Pure.
 *
 * @param mixed $value
 * @return int
 */
function ws_change_chain_ref($value)
{
    return (is_string($value) && preg_match('/^step:([1-9])$/i', trim($value), $match)) ? (int) $match[1] : 0;
}

/**
 * The kind of record a step makes, which a later one may name; '' when it
 * makes none. Pure.
 *
 * @param string $type
 * @param string $action
 * @return string
 */
function ws_change_chain_makes($type, $action)
{
    // A note or a file of a task, a time and the like point at the task.
    return ((string) $action === 'create') ? (string) $type : '';
}

/**
 * Why a change is never a step of a chain, or ''. What is pressed on its own
 * card, what covers many records and what cannot be taken back by any means
 * stays out: a deletion that is final, a receipt of money going out, a link
 * that sets somebody's password. Pure but for the catalogue.
 *
 * @param string $type
 * @param string $action
 * @param array  $fields field => value
 * @param array  $types  ws_change_types()
 * @return string
 */
function ws_change_chain_kept_out($type, $action, $fields, $types)
{
    if (!isset($types[(string) $type])) {
        return lang(array('string' => 'type is one of {var:1}.', 'vars' => implode(', ', array_keys($types))));
    }

    if ((string) $action === 'bulk') {
        return lang('Many records at once are proposed on a card of their own, never as a step.');
    }

    if (ws_change_person_only((string) $type, $types)) {
        return lang('This kind of change is proposed on a card of its own, never as a step.');
    }

    if (((string) $action === 'delete') && !ws_change_binned((string) $type)) {
        return lang('A deletion for good is never a step: propose it on a card of its own.');
    }

    if ((strpos((string) $type, 'receipt') !== false) && ((string) ($fields['direction'] ?? '') === 'payment')) {
        return lang('Money paid out is never a step: propose it on a card of its own.');
    }

    if (strpos((string) $type . '.' . (string) $action, 'password') !== false) {
        return lang('A link that sets a password is never a step.');
    }

    return '';
}

/**
 * The refusal of a change that an earlier step of its chain may end, by a
 * key: what the "lifts" of ws_change_types() name. '' when anything else
 * refuses it as well, or nothing does.
 *
 * - order_cancelled: the order is cancelled, and nothing but that stands in
 *   the way.
 * - order_open, no_invoice, waybill_turn: of an order's documents
 *   (ws_order_document_plan()).
 *
 * @param array      $viewer the person who asked
 * @param string     $type
 * @param string     $action
 * @param array|null $record as it is now
 * @param array      $values field => new value
 * @return string
 */
function ws_change_refusal_key($viewer, $type, $action, $record, $values)
{
    if (is_array($record) && ws_order_document_is($type, $action)) {
        return ws_order_documents_refusal_key($viewer, (string) $action, $record, $values);
    }

    // An invoice still a draft, which its issue step ends.
    if (is_array($record) && ((string) $type === 'erp_invoice') && ((string) $action !== 'create')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_invoice.php');
        $read = ws_erp_invoice_read((string) $action, (int) $record['id']);

        if (((string) $action === 'payment') && is_array($read['invoice'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');

            return ws_erp_payment_check(array('invoice' => $read['invoice'] + array('chain_paid' => $record['chain_paid'] ?? 0)) + $read, $values)['key'];
        }

        return $read['key'];
    }

    if (is_array($record) && ((string) $type === 'erp_account') && ((string) $action === 'remind')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_reminder.php');
        return ws_erp_reminder_read((int) $record['id'])['key'];
    }

    if (((string) $type !== 'order') || !is_array($record) || ((string) ($record['status'] ?? '') !== 'cancelled')) {
        return '';
    }

    if ((string) $action !== 'ship') {
        // A status of its own would be a second restore.
        $open = array('status' => 'complete') + $record;

        return (!array_key_exists('status', $values) && (ws_change_check($viewer, $type, $action, $open, $values) === '')) ? 'order_cancelled' : '';
    }

    $addresses = ws_order_ship_addresses((int) $record['id']);

    if (ws_order_ship_refusal('complete', $addresses, $values, date('Y-m-d')) !== '') {
        return '';
    }

    ws_order_ship_load();
    $address_id = ws_order_ship_address_id($values, $addresses);
    $mark = pg_order_ship_mark_read((int) $record['id'], $address_id);

    if (!is_array($mark)
        || !pg_order_ship_mark_offered('complete', count($addresses), pg_order_ship_mark_has_told((int) $record['id'], $address_id), $mark['items'])
        || pg_shipping_mark_rest($mark['items'], $mark['recipient']['pack'])) {
        return '';
    }

    return 'order_cancelled';
}

/**
 * The refusals a step ends once it is applied, by the "lifts" of its kind.
 * Pure.
 *
 * @param array $kind its entry of ws_change_types()
 * @param array $row  a checked row: action, fields
 * @return string[]
 */
function ws_change_chain_lifts($kind, $row)
{
    $values = array_column((array) $row['fields'], 'to', 'name');
    $lifts = array();

    foreach ((array) ($kind['lifts'][(string) $row['action']] ?? array()) as $key => $when) {
        if (($when === true) || in_array($values[$when[0]] ?? null, $when[1], true)) {
            $lifts[] = (string) $key;
        }
    }

    return $lifts;
}

/**
 * A record in the words a chain compares: its kind's tag, where it has one,
 * so that a tag in a note and an id in a field name the same record. Pure.
 *
 * @param array  $types ws_change_types()
 * @param string $type
 * @param int    $id
 * @return string
 */
function ws_change_chain_record($types, $type, $id)
{
    $tag = (string) ($types[(string) $type]['tag'] ?? '');

    return (($tag !== '') ? $tag : (string) $type) . ':' . (int) $id;
}

/**
 * The records a step is about, as "kind:id": its own first ("step:2" for one
 * it makes), then those it hangs on. A step hangs on
 *
 * - every record its fields name by id, and the one its record holds there
 * - every record tagged in its words, such as <#order:12> in a note, or
 *   linked to it, as the refs of a task name them
 * - what its kind declares under "hangs": kind => the column of the record
 *   that holds the other one's id
 *
 * @param array      $types    ws_change_types()
 * @param array      $row      a checked row: type, action, record_id, fields, reason
 * @param array|null $record
 * @param int        $position its place in the chain
 * @param int        $on       the step whose record it is made on, or 0
 * @return array own, hangs, declared (each "kind:id" lists but own)
 */
function ws_change_chain_about($types, $row, $record, $position, $on)
{
    $kind = $types[(string) $row['type']];
    $own = ($on > 0) ? 'step:' . $on : ((((string) $row['action'] === 'create') || ((int) $row['record_id'] <= 0)) ? 'step:' . (int) $position : ws_change_chain_record($types, $row['type'], (int) $row['record_id']));
    $hangs = array();
    $declared = array();
    $words = array((string) $row['reason']);

    foreach ((array) $row['fields'] as $item) {
        $field = ws_change_field($kind, (string) $item['name']);

        if (is_string($item['to'] ?? null)) {
            $words[] = $item['to'];
        }

        // Kept as "kind:id" already (ws_task_whole_refs()).
        if ((string) ($field[0] ?? '') === 'task_refs') {
            $hangs = array_merge($hangs, array_values((array) ($item['to'] ?? array())));
        }

        if ((string) ($field[0] ?? '') !== 'ids') {
            continue;
        }

        foreach ((array) ($item['to'] ?? array()) as $id) {
            $hangs[] = ws_change_chain_record($types, $field[1], (int) $id);
        }

        foreach ((array) ($item['new'] ?? array()) as $name) {
            $hangs[] = preg_replace('/^step/', 'step:', (string) $name);
        }
    }

    foreach ((array) $kind['fields'] as $field) {
        if (($field[0] === 'ids') && is_scalar($record[$field[3] ?? ''] ?? null) && ((int) $record[$field[3]] > 0)) {
            $hangs[] = ws_change_chain_record($types, $field[1], (int) $record[$field[3]]);
        }
    }

    foreach ((array) ($kind['hangs'] ?? array()) as $other => $column) {
        if ((int) ($record[$column] ?? 0) > 0) {
            $declared[] = ws_change_chain_record($types, $other, (int) $record[$column]);
        }
    }

    foreach (ws_tokens(implode("\n", $words)) as $token) {
        $hangs[] = $token['type'] . ':' . (int) $token['id'];
    }

    return array('own' => $own, 'hangs' => array_values(array_unique(array_merge($hangs, $declared))), 'declared' => $declared);
}

/**
 * The one record the steps are about: a step is made on it or declares it,
 * and every other step is made on it, hangs on it, or is made on what it
 * hangs on. Pure.
 *
 * @param array[] $abouts ws_change_chain_about(), in order
 * @return string "kind:id" or "step:<position>"; '' when there is none
 */
function ws_change_chain_related($abouts)
{
    $hangs_of = array();
    $candidates = array();

    foreach ($abouts as $about) {
        $candidates[] = $about['own'];
        $candidates = array_merge($candidates, $about['declared']);
        $hangs_of[$about['own']] = array_merge($hangs_of[$about['own']] ?? array(), $about['hangs']);
    }

    foreach (array_unique($candidates) as $one) {
        $apart = array_filter($abouts, function ($about) use ($one, $hangs_of) {
            return ($about['own'] !== $one) && !in_array($one, $about['hangs'], true) && !in_array($about['own'], $hangs_of[$one] ?? array(), true);
        });

        if (!$apart) {
            return $one;
        }
    }

    return '';
}

/**
 * The fields of a step with the records of earlier steps written the way a
 * change names a new one (change_new.php): "step:2" as "new:step2". Only in
 * a field that takes ids; words that read "step:2" stay words.
 *
 * @param array $fields  field => value, as sent
 * @param array $kind    its entry of ws_change_types()
 * @param array $aliases name an earlier step gave its record => stepN
 * @return array fields, after (positions named)
 */
function ws_change_chain_named_fields($fields, $kind, $aliases)
{
    $after = array();

    $one = function ($value) use (&$after, $aliases) {
        $position = ws_change_chain_ref($value);
        $name = ($position > 0) ? 'step' . $position : ($aliases[ws_change_new_ref($value)] ?? '');

        if ($name === '') {
            return $value;
        }

        $after[] = (int) substr($name, 4);

        return 'new:' . $name;
    };

    foreach ((array) $fields as $name => $value) {
        if ((string) (ws_change_field($kind, (string) $name)[0] ?? '') !== 'ids') {
            continue;
        }

        if (is_array($value)) {
            $fields[$name] = array_map($one, $value);
        } elseif (is_string($value)) {
            $fields[$name] = implode(', ', array_map($one, array_map('trim', explode(',', $value))));
        }
    }

    return array('fields' => (array) $fields, 'after' => array_values(array_unique($after)));
}

/**
 * A step made on the record an earlier step makes: there is nothing to lay
 * it against yet, so its rights, its field names and its values are checked
 * now, and the whole change again right before it is applied
 * (ws_change_chain_ready()).
 *
 * @param array  $asker
 * @param string $type
 * @param string $action
 * @param array  $fields field => value
 * @param array  $kind   its entry of ws_change_types()
 * @param array  $named  name => kind of the records made before it
 * @param string $reason
 * @return array ok, error, row
 */
function ws_change_chain_later($asker, $type, $action, $fields, $kind, $named, $reason)
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'row' => array());
    };

    // The card shows who a reply goes to, and a new submission takes its
    // contact as it is made.
    if (($type === 'form') && in_array($action, array('reply', 'contact'), true)) {
        return $refuse(lang('Only a submission that is stored already is answered or tied to a contact.'));
    }

    if (in_array($action, array('create', 'delete'), true) || !in_array($action, $kind['actions'], true)) {
        return $refuse(lang(array('string' => 'A {var:1} takes the actions {var:2}.', 'vars' => array($type, implode(', ', array_diff($kind['actions'], array('create', 'delete')))))));
    }

    if (!ws_change_allowed($asker, $type, 0)) {
        return $refuse(lang(array('string' => 'The person who asked may not change a record of this kind ({var:1}). Say so in the answer instead of proposing it.', 'vars' => $kind['label'])));
    }

    $allowed = ws_change_fields_for($kind, $action);
    // By the names an assistant knows them by, or their keys.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    $fields = ws_change_fields_keyed($type, $fields);
    $list = array();

    // What the site is not set up for is said before anything is written.
    if ($type === 'erp_invoice') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_invoice.php');
        $never = ws_erp_invoice_never($action);

        if ($never !== '') {
            return $refuse($never);
        }
    }

    // An account made by an earlier step owes nothing yet.
    if (($type === 'erp_account') && ($action === 'remind')) {
        return $refuse(lang('An account added in the same chain owes nothing yet, so there is no reminder to send it.'));
    }

    if (!$fields && !in_array($action, array('ship', 'invoice', 'issue', 'edocument', 'accept', 'reject', 'reopen', 'email', 'label', 'return_inv'), true)) {
        return $refuse(lang('fields names at least one field and its new value.'));
    }

    foreach ($fields as $name => $value) {
        if (!isset($allowed[(string) $name])) {
            return $refuse(ws_change_field_unknown($type, $action, (string) $name) . ' ' . lang(array('string' => 'The fields are: {var:1}.', 'vars' => implode(', ', array_map(function ($key) use ($type) {
                return ws_change_field_called($type, $key);
            }, array_keys($allowed))))));
        }

        $field = $allowed[(string) $name];
        $split = ws_change_new_split($field, $value);
        $problem = $split ? ws_change_new_refusal($field, $split['names'], $named) : '';

        if ($problem !== '') {
            return $refuse($problem);
        }

        $to = ($split && !$split['rest']) ? array() : ws_change_value($field, $split ? $split['rest'] : $value);

        if ($to === null) {
            return $refuse(ws_change_value_refusal($field, $value, ws_change_field_called($type, $name)));
        }

        $list[] = array('name' => (string) $name, 'from' => null, 'to' => $to) + ($split ? array('new' => $split['names']) : array());
    }

    return array('ok' => true, 'error' => '', 'row' => array('type' => $type, 'action' => $action, 'record_id' => 0, 'fields' => $list,
        'reason' => trim(mb_substr(preg_replace('/\s+/u', ' ', ws_answer_tags_said($reason)), 0, 500)), 'snapshot' => null));
}

/**
 * The steps of a proposed chain, checked one by one and as a whole. A
 * refusal names the step ("chain[1]: ..."), counted from 0 as they were
 * sent, and nothing of the chain is taken.
 *
 * @param mixed $chain        the changes in order, each as for ws_changes_input()
 * @param array $asker        ws_change_viewer_for_id()
 * @param int   $channel_id
 * @param int   $task_id
 * @param bool  $for_proposal
 * @return array ok, error, rows (as ws_changes_input()'s, each with chain:
 *               what is kept of the step, ws_change_chain_meta())
 */
function ws_change_chain_input($chain, $asker, $channel_id, $task_id, $for_proposal)
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'rows' => array());
    };

    if (!pg_schema_has('ws_ai_changes', 'chain_id')) {
        return $refuse(lang('This site cannot take proposed changes yet: its database has to be upgraded.'));
    }

    $chain = is_array($chain) ? array_values($chain) : array();

    if ((count($chain) < WS_CHAIN_STEPS_MIN) || (count($chain) > WS_CHAIN_STEPS_MAX)) {
        return $refuse(lang(array('string' => 'chain is a list of {var:1} to {var:2} changes, in the order they are applied. Propose one change on its own.', 'vars' => array(WS_CHAIN_STEPS_MIN, WS_CHAIN_STEPS_MAX))));
    }

    $types = ws_change_types();
    $named = array();
    $aliases = array();
    $lifted = array();
    $written = array();
    $deleted = array();
    $moves = array();
    $abouts = array();
    $rows = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_booking_chain.php');
    $bookings = ws_booking_chain_cancelled($asker, $chain);

    foreach ($chain as $index => $item) {
        $position = $index + 1;
        $at = 'chain[' . $index . ']: ';

        if (!is_array($item) || isset($item['chain'])) {
            return $refuse($at . lang('each change is an object of {type, action, id, fields, reason}.'));
        }

        $type = is_scalar($item['type'] ?? '') ? (string) ($item['type'] ?? '') : '';
        $action = is_scalar($item['action'] ?? '') ? (string) ($item['action'] ?? 'update') : '';
        $fields = is_array($item['fields'] ?? null) ? $item['fields'] : array();
        $kept_out = ws_change_chain_kept_out($type, $action, $fields, $types);

        if ($kept_out !== '') {
            return $refuse($at . $kept_out);
        }

        $laid = ws_change_chain_named_fields($fields, $types[$type], $aliases);
        $meta = array('after' => $laid['after']);
        $on = ws_change_chain_ref($item['id'] ?? null);
        $alias = ($action === 'create') ? ws_change_new_name($item['new'] ?? '') : '';
        $record = null;
        unset($item['new'], $item['replaces']);
        $item['fields'] = $laid['fields'];

        if ($on > 0) {
            $hands = ws_change_chain_hands_on($types, $rows[$on - 1] ?? array(), $type);

            if ((($named['step' . $on] ?? '') !== $type) && !$hands) {
                return $refuse($at . lang(array('string' => 'step:{var:1} names no record of this kind that an earlier step of the chain makes.', 'vars' => $on)));
            }

            // Amounts and texts as ws_changes_input() lays those of a step on
            // a record that is there.
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');
            $laid = ws_change_currency_apply($type, $action, null, $item['fields'], $item['currency'] ?? '');

            if ($laid['error'] !== '') {
                return $refuse($at . $laid['error']);
            }

            $foreign = $laid['named'];
            $item['fields'] = ws_plain_fields_worded($asker, $type, null, $laid['fields'], ws_change_fields_for($types[$type], $action));
            $later = ws_change_chain_later($asker, $type, $action, $item['fields'], $types[$type], $named, is_scalar($item['reason'] ?? '') ? (string) ($item['reason'] ?? '') : '');

            if (!$later['ok']) {
                return $refuse($at . $later['error']);
            }

            // Refused now: at its own press the steps before it are written.
            $markup = ws_plain_fields_refusal($type, null, $later['row']['fields']);

            if ($markup !== '') {
                return $refuse($at . $markup);
            }

            // A payment is laid on the invoice as the earlier step will write it.
            if (($type === 'erp_invoice') && ($action === 'payment')) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
                $laid = ws_erp_payment_later($asker, $later['row'], $rows[$on - 1], $moves['step:' . $on]['left'] ?? array());

                if ($laid['error'] !== '') {
                    return $refuse($at . $laid['error']);
                }

                $later['row'] = $laid['row'];
                $item['fields'] = $laid['raw'];
            }

            $row = $later['row'];

            foreach ($row['fields'] as $key => $set) {
                if (isset($foreign[$set['name'] ?? ''])) {
                    $row['fields'][$key]['named'] = $foreign[$set['name']];
                }
            }

            $meta['on'] = $on;
            $meta['after'][] = $on;
            $meta['raw'] = array('type' => $type, 'action' => $action, 'fields' => $item['fields']);
        } else {
            if (ws_change_chain_makes($type, $action) !== '') {
                $item['new'] = 'step' . $position;
            }

            // A return invoice where the step before makes a cancellation
            // possible would be a second document nobody takes back.
            if (($type === 'order') && ($action === 'return_inv') && isset($lifted['order:' . (int) ($item['id'] ?? 0)]['order_open'])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_advice.php');
                $return = ws_order_chain_return_refusal($asker, (int) $item['id']);

                if ($return !== '') {
                    return $refuse($at . $return);
                }
            }

            $apart = $bookings ? ws_booking_chain_refusal($asker, $item, $bookings) : '';

            if ($apart !== '') {
                return $refuse($at . $apart);
            }

            $checked = ws_changes_input(array($item), (int) $asker['id'], $channel_id, $task_id, $for_proposal, false, $named, array_keys($lifted[$type . ':' . (int) ($item['id'] ?? 0)] ?? array()),
                $moves[$type . ':' . (int) ($item['id'] ?? 0)]['left'] ?? array());

            if (!$checked['ok']) {
                return $refuse($at . preg_replace('/^changes\[0\]: /', '', (string) $checked['error']));
            }

            $row = $checked['rows'][0];
            $row['fields'] = $bookings ? ws_booking_chain_fields($type, $row, $position, $bookings) : $row['fields'];
            $record = ($row['record_id'] > 0) ? ws_change_record($type, (int) $row['record_id']) : null;

            if (isset($row['waits'])) {
                $meta['waits'] = $row['waits'];
                $meta['after'][] = $lifted[$type . ':' . (int) $row['record_id']][$row['waits']];
            }
        }

        $own = ($on > 0) ? 'step:' . $on : $type . ':' . (int) $row['record_id'];

        if (isset($deleted[$own])) {
            return $refuse($at . lang(array('string' => 'Step {var:1} deletes this record, so no later step can work on it.', 'vars' => $deleted[$own])));
        }

        if ($action === 'delete') {
            $deleted[$own] = $position;
        }

        $follows = ws_change_chain_followed($moves, $types, $row, $record, $own, $position, (int) ($asker['id'] ?? 0));

        if ($follows['error'] !== '') {
            return $refuse($at . $follows['error']);
        }

        if ($follows['after'] > 0) {
            $meta['after'][] = $follows['after'];
        }

        // The later of two steps on one field would find it changed.
        foreach ($row['fields'] as $field) {
            $key = $own . '.' . $field['name'];

            if (($action === 'update') && empty($types[$type]['follows']) && isset($written[$key])) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');

                return $refuse($at . lang(array('string' => 'Step {var:1} already changes {var:2} of this record: put both into one step.', 'vars' => array($written[$key], ws_change_field_called($type, $field['name'])))));
            }

            if ($action === 'update') {
                $written[$key] = $position;
            }
        }

        foreach (ws_change_chain_lifts($types[$type], $row) as $key) {
            $lifted[$type . ':' . (int) $row['record_id']][$key] = $position;
        }

        if (ws_change_chain_makes($type, $action) !== '') {
            $named['step' . $position] = $type;

            if ($alias !== '') {
                $aliases[$alias] = 'step' . $position;
            }
        }

        $meta['after'] = array_values(array_unique(array_map('intval', $meta['after'])));
        sort($meta['after']);
        $abouts[] = ws_change_chain_about($types, $row, $record, $position, $on);

        // What a quote's step makes hangs on that quote.
        if (($on > 0) && $hands) {
            $abouts[$index]['hangs'][] = $abouts[$on - 1]['own'];
        }

        $rows[] = $row + array('chain' => $meta);
    }

    $about = ws_change_chain_related($abouts);

    if ($about === '') {
        return $refuse(lang('The steps of a chain are about one record and what hangs on it: name that record in each of them (its id in a field, or its tag in the words), or propose the others apart.'));
    }

    $rows[0]['chain']['about'] = $about;

    return array('ok' => true, 'error' => '', 'rows' => $rows);
}

/**
 * What the chain keeps of a step, from its row:
 *
 * - about: the record the chain is about, on its first step
 * - after: the positions of the earlier steps it needs
 * - waits: the refusal one of them ends (ws_change_refusal_key())
 * - on: the step whose record it is made on, raw: the change as it was sent,
 *   checked again with that record's id; gone once it was applied
 * - began: while it is being written, so that a write that died is known
 * - moved: its record changed under it once, so the reason given with the
 *   proposal is not shown any more
 * - already: it was done before; made: the record it made or found (type, id)
 *
 * @param array $row ws_ai_changes
 * @return array
 */
function ws_change_chain_meta($row)
{
    $snapshot = json_decode((string) ($row['snapshot'] ?? ''), true);

    return (is_array($snapshot) && is_array($snapshot['chain'] ?? null)) ? $snapshot['chain'] : array();
}

/**
 * Writes a chain's steps as proposals: every one of them, or none when one
 * cannot be written.
 *
 * @param array $request    ws_ai_requests row
 * @param int   $message_id
 * @param array $rows       ws_change_chain_input()'s
 * @param array $made       as for ws_changes_store()
 * @param bool  $within     the caller holds a transaction open, which a START
 *                          TRANSACTION here would commit
 * @return int[] the rows' ids in order; empty when none was written
 */
function ws_change_chain_store($request, $message_id, $rows, $made = array(), $within = false)
{
    $ids = array();
    db($within ? "SAVEPOINT ws_change_chain" : "START TRANSACTION");

    foreach (array_values($rows) as $index => $row) {
        $row['snapshot'] = array('chain' => $row['chain']) + (array) $row['snapshot'];
        $id = ws_change_store_row($request, $message_id, $row, $made);
        $kept = ($id > 0) && db_q("UPDATE ws_ai_changes SET chain_id = ?, chain_position = ? WHERE id = ?", array($ids[0] ?? $id, $index + 1, $id));

        if (!$kept) {
            db($within ? "ROLLBACK TO SAVEPOINT ws_change_chain" : "ROLLBACK");

            return array();
        }

        $ids[] = $id;

        if ((string) ($row['new'] ?? '') !== '') {
            $made[(string) $row['new']] = 'change:' . $id;
        }
    }

    db($within ? "RELEASE SAVEPOINT ws_change_chain" : "COMMIT");

    return $ids;
}
