<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the boxes that start a flow on their own: at a time, when
 * something happens on the site, when somebody joins a channel. Each keeps
 * its rule as a scheduled action keeps its "when", and publishing the flow
 * writes it into a hidden scheduled action of the flow (the anchor:
 * ws_scheduled_actions.flow_id), which ws_scheduled_execute() runs by
 * starting a run of the flow instead of a step (its action reads
 * {type: flow} and is no step ws_scheduled_do() knows).
 * The scheduled actions engine then keeps the time, hears the events and
 * the newcomers, takes its lock and runs it as the flow's owner; the anchor
 * is left out of every list of scheduled actions, its card, its history and
 * its report (ws_scheduled_action(), ws_scheduled_anchors_out()).
 * A row box starts the flow when a row of one workflow table is added,
 * changed or deleted: its rule (type row) waits for the store's
 * workspace.wtable.row.* event, kept by ws_event() and matched in watch.php.
 * A scheduled action converted into a flow is an anchor too, marked
 * converted (ws_scheduled_actions.anchor): it stays the action it was, in
 * the lists, on its card and in its history; by hand and by a chain it
 * starts its flow as well, and the run's outcome is written back to the
 * action's run with its news (ws_flow_anchor_run_ended()).
 * A mention box starts the flow when a person writes @ and its name in one
 * channel: its rule (type mention) waits for workspace.flow.mentioned
 * (flow_mention.php).
 * A box on customers who stopped ordering keeps an hourly rule; each run of
 * its anchor starts the flow once per customer (flow_no_order.php).
 * A flow that starts at a time is also run now by hand from its canvas
 * through its anchor (ws_flow_run_now()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

/**
 * The kinds of box that start a flow through its anchor, and the rule of a
 * scheduled action each is.
 *
 * @return array kind => label, rule
 */
function ws_flow_anchor_kinds()
{
    return array(
        'schedule' => array('label' => lang('At a time'), 'rule' => 'at'),
        'event'    => array('label' => lang('When something happens'), 'rule' => 'event'),
        'join'     => array('label' => lang('When somebody joins a channel'), 'rule' => 'join'),
        'row'      => array('label' => lang('When a table row changes'), 'rule' => 'row'),
        'mention'  => array('label' => lang('When the flow is mentioned in a channel'), 'rule' => 'mention'),
        'no_order' => array('label' => lang('When a customer stops ordering'), 'rule' => 'at'),
    );
}

/**
 * What happens to a row that a row box starts its flow on, by the word its
 * settings keep (the first is the one a new box takes), and the event the
 * store keeps for it (ws_wtable_row_announce()).
 *
 * @return array what => label, event
 */
function ws_flow_row_whats()
{
    return array(
        'created' => array('label' => lang('A row is added'), 'event' => 'workspace.wtable.row.created'),
        'updated' => array('label' => lang('A row is changed'), 'event' => 'workspace.wtable.row.updated'),
        'deleted' => array('label' => lang('A row is deleted'), 'event' => 'workspace.wtable.row.deleted'),
    );
}

/**
 * The values a row box gives {{trigger.<field>}}: the table, the row, who
 * wrote it, then one value per column of the table (cell_<column id>, the
 * column's name as its label), as ws_wtable_row_present() keys the cells,
 * and beside a choice, money or date one the value as the table writes it
 * (cell_<column id>_text, ws_flow_row_cell_written()).
 * A lookup or rollup only when the box reads the row itself ($joined): the
 * event a row start box hears is built once, for no reader, without them.
 * Pure.
 *
 * @param array[] $columns ws_wtable_columns() of the table: id, name, type
 * @param bool    $joined  lookups and rollups too (Read a row)
 * @return array[] key, type, label
 */
function ws_flow_row_outputs($columns, $joined = false)
{
    $out = array(
        array('key' => 'table_id', 'type' => 'number', 'label' => lang('Table')),
        array('key' => 'table_name', 'type' => 'text', 'label' => lang('The name of the table')),
        array('key' => 'row_id', 'type' => 'number', 'label' => lang('Row')),
        array('key' => 'actor_id', 'type' => 'number', 'label' => lang('The person who did it')),
    );

    foreach ((array) $columns as $column) {
        if (((int) ($column['id'] ?? 0) > 0) && ($joined || !ws_wtable_joined_type($column['type'] ?? ''))) {
            $number = in_array((string) ($column['type'] ?? ''), array('number', 'money', 'rollup'), true);
            $out[] = array('key' => 'cell_' . (int) $column['id'], 'type' => $number ? 'number' : 'text', 'label' => (string) ($column['name'] ?? ''));

            // What a joined column shows is known only to its reader, so it
            // always has the written value.
            if (ws_flow_row_written_type($column['type'] ?? '') || ws_wtable_joined_type($column['type'] ?? '')) {
                $out[] = array('key' => 'cell_' . (int) $column['id'] . '_text', 'type' => 'text',
                    'label' => lang(array('string' => '{var:1}, as the table writes it', 'vars' => (string) ($column['name'] ?? ''))));
            }
        }
    }

    return $out;
}

/**
 * Does the table keep a cell of this type another way than it writes it: a
 * choice by its key, money in minor units, a date as YYYY-MM-DD? Pure.
 *
 * @param string $type
 * @return bool
 */
function ws_flow_row_written_type($type)
{
    return in_array((string) $type, array('status', 'money', 'date'), true);
}

/**
 * A cell as the text {{trigger.cell_<id>_text}} gives, as the table's
 * screen writes it: a choice's name, money with its currency, a date in
 * the site's format; '' for an empty cell and for a choice deleted since.
 * A lookup or rollup is written by the column it shows, one of any other
 * kind as ws_flow_row_cell_text() says it. Pure but for the site's formats.
 *
 * @param array      $column id, type, options
 * @param mixed      $value  a cell of ws_wtable_row_present()
 * @param array|null $target the column a lookup or rollup shows (ws_wtable_joined_targets()), null when its reader reads none
 * @return string
 */
function ws_flow_row_cell_written($column, $value, $target = null)
{
    if (ws_wtable_joined_type($column['type'] ?? '')) {
        if (!is_array($target)) {
            return '';
        }

        $column = $target;
    }

    if (!ws_flow_row_written_type($column['type'] ?? '')) {
        return ws_flow_row_cell_text($value);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');

    // A waiting run may hold a value from before the column became money.
    if (!is_scalar($value) || (($column['type'] === 'money') && !is_numeric($value))) {
        return '';
    }

    return ws_wtable_screen_cell_text($column, $value);
}

/**
 * The columns whose written value (cell_<id>_text) a flow reads: named in a
 * text of a box or among the fields of a For each box. Pure.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @return int[] column ids
 */
function ws_flow_row_written_reads($graph)
{
    $text = (string) json_encode(array_column((array) ($graph['nodes'] ?? array()), 'config'), JSON_PARTIAL_OUTPUT_ON_ERROR);

    preg_match_all('/(?<![a-z0-9_])cell_(\d+)_text(?![a-z0-9_])/', $text, $found);

    return array_values(array_unique(array_map('intval', $found[1])));
}

/**
 * A figure as a flow's texts give it: with the point, written out in full.
 * PHP writes one below 0.0001 as 4.0E-5 and one from 1.0E+15 on the same
 * way; every other figure stays as PHP writes it. Pure.
 *
 * @param float $value
 * @return string
 */
function ws_flow_figure_text($value)
{
    // Before PHP 8 a server's locale can give the decimal mark.
    $text = str_replace(',', '.', (string) $value);

    if (!preg_match('/^(-?)(\d)(?:\.(\d+))?E([+-]\d+)$/', $text, $match)) {
        return $text;
    }

    $exponent = (int) $match[4];

    if ($exponent < 0) {
        return $match[1] . '0.' . str_repeat('0', -$exponent - 1) . rtrim($match[2] . ($match[3] ?? ''), '0');
    }

    // Read from the number itself, whose text above was cut at 14 digits; a
    // float holds 15, so decimals are left only below that.
    $decimals = max(0, 14 - $exponent);
    $text = sprintf('%.' . $decimals . 'F', $value);

    return ($decimals > 0) ? rtrim(rtrim($text, '0'), '.') : $text;
}

/**
 * A cell of a row as the text {{trigger.cell_<id>}} gives: a number, a text
 * or a person's id as it is, a ticked box 1 (not ticked empty), a record
 * link the record's id, a list its JSON list (["a","b"], [1,2.5]);
 * anything else is empty. Pure.
 *
 * @param mixed $value a cell of ws_wtable_row_present()
 * @return string
 */
function ws_flow_row_cell_text($value)
{
    if (is_bool($value)) {
        return $value ? '1' : '';
    }

    if (is_float($value)) {
        return ws_flow_figure_text($value);
    }

    if (is_scalar($value)) {
        return (string) $value;
    }

    if (is_array($value) && isset($value['kind'], $value['id']) && is_scalar($value['id']) && !is_bool($value['id'])) {
        return (string) $value['id'];
    }

    // A list cell is its JSON list, which a For each box goes through.
    if (is_array($value) && !empty($value) && ($value === array_values($value))) {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        return ($json === false) ? '' : $json;
    }

    return '';
}

/**
 * The columns of a row box's table, for its values: those given, or read
 * from the store (none where tables are not installed).
 *
 * @param array $config table_id, and columns when the caller read them
 * @return array[]
 */
function ws_flow_row_columns($config)
{
    if (is_array($config['columns'] ?? null)) {
        return $config['columns'];
    }

    $table_id = (int) ($config['table_id'] ?? 0);

    return (($table_id > 0) && function_exists('ws_wtable_columns')) ? array_values(ws_wtable_columns($table_id)) : array();
}

/**
 * The tables a row box may start a flow on, for the canvas: those the
 * person reaches, the latest changed first, at most 200, each with its
 * columns (id, name, type, options) for the values the box gives, and
 * whether the person may change its rows (edit), as a box that adds or
 * changes a row needs (ws_step_row_check()).
 *
 * @param array $viewer
 * @return array[] id, name, edit, columns
 */
function ws_flow_row_tables($viewer)
{
    if (!function_exists('ws_wtables_reached') || !ws_wtables_ready()) {
        return array();
    }

    $tables = array();

    foreach (array_slice(ws_wtables_reached($viewer, 'all'), 0, 200) as $table) {
        $tables[(int) $table['id']] = array('id' => (int) $table['id'], 'name' => (string) $table['name'],
            'edit' => ws_wtable_access_rank((string) $table['access']) >= ws_wtable_access_rank('edit'), 'columns' => array());
    }

    if (empty($tables)) {
        return array();
    }

    foreach ((array) db_items("SELECT id, table_id, name, type, options FROM ws_wtable_columns
        WHERE table_id IN ('" . implode("','", array_keys($tables)) . "') ORDER BY position, id") as $column) {
        $options = json_decode((string) $column['options'], true);

        $tables[(int) $column['table_id']]['columns'][] = array('id' => (int) $column['id'], 'name' => (string) $column['name'],
            'type' => (string) $column['type'], 'options' => (object) (is_array($options) ? $options : array()));
    }

    return array_values($tables);
}

/**
 * The values what started a run gives its boxes ({{trigger.<field>}}), as
 * the start box is set up, in the shape of a box's outputs (key, type,
 * label): an event its name, the id of its record and what its payload
 * says of it (ws_flow_event_outputs()); a join the newcomer and the channel
 * joined; a row box the table, the row and its cells (ws_flow_row_outputs(),
 * the columns read from the store unless $config gives them). Started by
 * hand or at a time: none. Pure but for a row box's columns.
 *
 * @param string $kind   the start box's kind
 * @param array  $config ws_flow_anchor_normalize(), a row box's columns
 * @return array[] key, type, label
 */
function ws_flow_trigger_outputs($kind, $config = array())
{
    $value = function ($key, $type, $label) {
        return array('key' => $key, 'type' => $type, 'label' => $label);
    };

    if ($kind === 'row') {
        return ws_flow_row_outputs(ws_flow_row_columns($config));
    }

    if ($kind === 'no_order') {
        return ws_flow_no_order_outputs();
    }

    if ($kind === 'web') {
        return function_exists('ws_flow_web_outputs') ? ws_flow_web_outputs($config) : array();
    }

    if ($kind === 'mention') {
        return ws_flow_mention_outputs();
    }

    if ($kind === 'join') {
        return array(
            $value('newcomer_id', 'number', lang('The person who joined')),
            $value('newcomer_name', 'text', lang('The name of the person who joined')),
            $value('channel_id', 'number', lang('The channel joined')),
            $value('channel_name', 'text', lang('The name of the channel joined')),
        );
    }

    if ($kind !== 'event') {
        return array();
    }

    $out = array($value('event', 'text', lang('What happened')), $value('record_id', 'number', lang('Record')));
    $keys = array('event', 'record_id');

    foreach ((ws_flow_event_outputs()[(string) ($config['event'] ?? '')] ?? array()) as $output) {
        if (!in_array($output['key'], $keys, true)) {
            $keys[] = $output['key'];
            $out[] = $output;
        }
    }

    // A task's event narrowed to one channel gives that channel's own task
    // fields too.
    $channel_id = (int) ($config['channel_id'] ?? 0);
    $fields = (ws_flow_task_field_channel((string) ($config['event'] ?? ''), $channel_id) > 0) && function_exists('ws_task_fields') ? ws_task_fields($channel_id) : array();

    return array_merge($out, ws_flow_task_field_outputs($fields));
}

/**
 * A value of what started a run as a text prints it: a moment (ISO-8601,
 * kept in UTC) in the site's date order, clock and time zone; the last day
 * something ending at a moment may still be used, one ending at midnight
 * the day before; minor units with the site's currency; a stored code by its
 * name, one without a name as it is. '' for no value.
 *
 * @param string $as    moment, last_day, money or a list of ws_flow_code_lists()
 * @param mixed  $value the raw value
 * @return string
 */
function ws_flow_trigger_worded($as, $value)
{
    if (!is_scalar($value) || is_bool($value) || (trim((string) $value) === '')) {
        return '';
    }

    if ($as === 'money') {
        return is_numeric($value) ? ws_money_out((int) $value) : '';
    }

    if (!in_array($as, array('moment', 'last_day'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_code_names.php');

        return (string) (ws_flow_code_names($as)[(string) $value] ?? $value);
    }

    $time = strtotime((string) $value);

    if ($time === false) {
        return '';
    }

    return ($as === 'last_day') ? pg_short_time_text($time - 1, 'date') : pg_short_time_text($time);
}

/**
 * The channel whose task fields an event start gives: the one it is
 * narrowed to when it waits for a task's event; else 0. Pure.
 *
 * @param string $event
 * @param int    $channel_id the start box's channel_id
 * @return int
 */
function ws_flow_task_field_channel($event, $channel_id)
{
    return ((strpos((string) $event, 'workspace.task.') === 0) && ((int) $channel_id > 0)) ? (int) $channel_id : 0;
}

/**
 * A channel's task fields as values of what started a run
 * ({{trigger.task_field_<id>}}), in the order of the channel's "Task
 * fields" window: a number and money as numbers, the rest as texts; group
 * task_fields, so the value picker lists them under "Task fields". Pure.
 *
 * @param array[] $fields ws_task_fields()
 * @return array[] key, type, label, group
 */
function ws_flow_task_field_outputs($fields)
{
    $out = array();

    foreach ((array) $fields as $field) {
        $out[] = array('key' => 'task_field_' . (int) $field['id'], 'type' => in_array((string) $field['type'], array('number', 'money'), true) ? 'number' : 'text',
            'label' => (string) $field['name'], 'group' => 'task_fields');
    }

    return $out;
}

/**
 * The field id a value of the run names when it is a task field, else 0.
 * Pure.
 *
 * @param string $ref {{trigger.<field>}}
 * @return int
 */
function ws_flow_task_field_ref($ref)
{
    return (preg_match('/^\{\{trigger\.task_field_([1-9][0-9]{0,17})\}\}$/', trim((string) $ref), $match) === 1) ? (int) $match[1] : 0;
}

/**
 * The task fields the canvas offers for an event start narrowed to a
 * channel: those of the channels the person reads, by channel id.
 *
 * @param array $viewer
 * @return array channel id => list of id, name, type, options
 */
function ws_flow_task_field_lists($viewer)
{
    if (!function_exists('ws_task_fields_ready') || !ws_task_fields_ready()) {
        return array();
    }

    $ids = ws_channel_ids_for($viewer);
    $out = array();

    if (empty($ids)) {
        return array();
    }

    foreach ((array) db_items("SELECT id, channel_id, name, type, options FROM ws_channel_task_fields
        WHERE channel_id IN ('" . implode("','", $ids) . "') ORDER BY position, id") as $row) {
        $options = json_decode((string) $row['options'], true);
        $column = ws_task_field_column(array('type' => $row['type'], 'options' => is_array($options) ? $options : array()));

        $out[(int) $row['channel_id']][] = array('id' => (int) $row['id'], 'name' => (string) $row['name'], 'type' => $column['type'], 'options' => (object) $column['options']);
    }

    return $out;
}

/**
 * Where a submitted form's record came from, as form.submitted says it in
 * source (api_webhook_event_payloads()): each value with the words the flow
 * editor shows for it. Pure.
 *
 * @return array value => label
 */
function ws_flow_form_sources()
{
    return array(
        'site'      => lang('Sent on the site'),
        'draft'     => lang('Saved for later, completed afterwards'),
        'panel'     => lang('Added in the panel'),
        'api'       => lang('Added through the API'),
        'workspace' => lang('Added in the Workspace'),
        'order'     => lang('Made by an order'),
    );
}

/**
 * What an application's decision can be, as application.decided says it
 * (pg_application_decision_key(), none for none made): each value with the
 * words the flow editor shows for it. Pure.
 *
 * @return array value => label
 */
function ws_flow_application_decisions()
{
    return array(
        'none'       => lang('No decision'),
        'accepted'   => lang('Accepted'),
        'rejected'   => lang('Rejected'),
        'waitlisted' => lang('Waitlisted'),
        'declined'   => lang('Declined the place'),
    );
}

/**
 * What each event's payload gives {{trigger.<field>}} beside its name and
 * record: the single values the code that announces it always sends
 * (pg_announce(), ws_event()); a list (a task's assignees, a delivery's
 * parcels) is never one. A value that is one of a few carries them in
 * values (value => label), so a condition offers a list. A value a text can
 * print beside the raw one (a moment, an amount) names it in from and how
 * it is written in as (ws_flow_trigger_worded()). Pure.
 *
 * @return array event => list of key, type, label, values, from, as
 */
function ws_flow_event_outputs()
{
    $value = function ($key, $type, $label) {
        return array('key' => $key, 'type' => $type, 'label' => $label);
    };
    $worded = function ($key, $from, $as, $label) {
        return array('key' => $key, 'type' => 'text', 'label' => $label, 'from' => $from, 'as' => $as);
    };
    // A stored code: the code itself, which a condition offers by name, and
    // its name for a text (flow_code_names.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_code_names.php');
    $coded = function ($key, $list, $label) use ($value, $worded) {
        return array($value($key, 'text', $label) + array('values' => ws_flow_code_names($list)),
            $worded($key . '_text', $key, $list, lang(array('string' => '{var:1}, in words', 'vars' => $label))));
    };
    $start_text = $worded('start_text', 'start_at', 'moment', lang('Start, as the site writes a time'));
    $end_text = $worded('end_text', 'end_at', 'moment', lang('End, as the site writes a time'));
    $order = $value('order_number', 'text', lang('Order number'));
    // The order an order follows (pg_order_follow_event_fields()); empty for a
    // sale of its own.
    $follows = array($coded('follows_kind', 'follow_kind', lang('Exchange or sent again')),
        $value('follows_order_number', 'text', lang('Follows order')));
    $task = array($value('title', 'text', lang('Title')), $coded('status', 'task_status', lang('Status')));
    $channel = $value('channel_id', 'number', lang('Channel'));
    $actor = $value('actor_id', 'number', lang('The person who did it'));
    $return = array($order, $value('return_id', 'number', lang('Return No.')), $coded('reason', 'return_reason', lang('Reason')), $value('exchange_order_number', 'text', lang('Exchange order')));
    $invoice = array($value('number', 'text', lang('Invoice number')), $coded('direction', 'invoice_direction', lang('Direction')), $coded('doc_type', 'invoice_type', lang('Type')),
        $coded('status', 'invoice_status', lang('Status')), $value('account_id', 'number', lang('Current account')), $value('order_id', 'number', lang('Order')), $order,
        $value('issue_date', 'text', lang('Issue date')), $value('due_date', 'text', lang('Due date')), $value('currency', 'text', lang('Currency')),
        $coded('edoc_status', 'edoc_status', lang('E-document status')));
    $quote = array($value('number', 'text', lang('Quote number')), $coded('status', 'erp_quote_status', lang('Status')), $value('account_id', 'number', lang('Current account')),
        $value('issue_date', 'text', lang('Issue date')), $value('valid_until', 'text', lang('Valid until')), $value('currency', 'text', lang('Currency')));
    $credit = array($value('customer_id', 'number', lang('Contact')), $value('account_id', 'number', lang('User')),
        $coded('kind', 'credit_kind', lang('Kind')),
        $value('reason', 'text', lang('Reason')), $value('expires_at', 'text', lang('Expires')),
        $value('amount', 'number', lang('Amount in minor units')), $value('balance', 'number', lang('Balance in minor units')),
        $value('source', 'text', lang('Where the credit came from')), $value('name', 'text', lang('The customer\'s name')),
        $worded('amount_text', 'amount', 'money', lang('Amount with its currency')),
        $worded('last_day_text', 'expires_at', 'last_day', lang('Last day it can be used')));
    $subscription = array($value('customer_id', 'number', lang('Contact')), $value('product_id', 'number', lang('Product')), $coded('status', 'subscription_status', lang('Status')),
        $coded('previous_status', 'subscription_status', lang('Previous status')), $value('order_id', 'number', lang('Order')), $value('retry_count', 'number', lang('Retries')),
        $value('product_name', 'text', lang('The name of the product')), $value('order_number', 'text', lang('Order number')),
        $value('amount', 'number', lang('Amount in minor units')), $value('currency', 'text', lang('Currency')), $value('next_charge_at', 'text', lang('Next charge')));
    // The values a shipment mail fills: the tracking values
    // (pg_shipment_event_values()), whose parcel it is, empty for an order
    // with one address, and what has not left yet, empty when all of it has
    // (pg_event_workspace_payload()).
    $tracking = array($value('tracking_numbers_text', 'text', lang('Tracking numbers')), $value('carrier_name', 'text', lang('Carrier')),
        $value('tracking_url', 'text', lang('Tracking link')),
        $value('recipient_names', 'text', lang('Recipient names (order to several addresses)')),
        $value('still_to_come', 'text', lang('Still to come (what has not been sent yet)')));
    // A delivery problem (pg_delivery_tower_event_payload()); usual_days may
    // be a fraction or empty, so it is offered as text.
    $problem = array($order, $coded('order_type', 'order_type', lang('Order type')), $value('number', 'text', lang('Tracking number')),
        $coded('carrier', 'carrier', lang('Carrier')), $coded('kind', 'problem_kind', lang('Kind of problem')), $value('province', 'text', lang(pg_address_state_words()[0])),
        $value('days_in_transit', 'number', lang('Days in transit')), $value('usual_days', 'text', lang('Usual days')));
    // Customer rhythm (pg_customer_rhythm_event_payload()); the amounts in
    // minor units are not offered.
    $rhythm = array($coded('stage', 'rhythm_stage', lang('Rhythm stage')), $coded('previous_stage', 'rhythm_stage', lang('Stage before')),
        $value('interval_days', 'number', lang('Days between orders')), $value('days_since_last_order', 'number', lang('Days since the last order')),
        $value('chance', 'number', lang('Chance of ordering again (%)')), $value('last_order_number', 'text', lang('Last order number')));
    // A hot or returning contact (pg_lead_event_payload()): the scores and
    // the strongest interest, so a condition box can test a range or a topic.
    $lead = array($value('id', 'number', lang('Contact')), $value('score', 'number', lang('Interest score')), $value('fit', 'number', lang('Fit score')),
        $value('topic', 'text', lang('Strongest interest')));
    // A satisfaction survey's answer (pg_feedback_event_payload()).
    $feedback = array($value('survey_name', 'text', lang('Survey')), $coded('kind', 'survey_kind', lang('Kind')), $coded('touchpoint', 'survey_touchpoint', lang('Touchpoint')),
        $coded('record_type', 'survey_record', lang('Record type')), $value('record_id', 'number', lang('Record')), $value('contact_id', 'number', lang('Contact')),
        $value('score', 'number', lang('Score')), $coded('band', 'survey_band', lang('Band')), $value('comment', 'text', lang('Comment')));
    // A guest's answer on a prototype share link (pg_proto_verdict_event_payload(),
    // pg_proto_comment_event_payload()): the guest's words are outside text.
    $prototype = array($value('page_name', 'text', lang('Page')), $value('design_id', 'number', lang('Design')), $value('link_id', 'number', lang('Share link')),
        $value('name', 'text', lang('Guest\'s name')));
    // Volunteer shifts (pg_volunteer_event_payload()).
    $volunteer = array($value('programme', 'text', lang('Programme')), $value('contact_id', 'number', lang('Contact')));
    $place = array_merge($volunteer, array($value('shift_id', 'number', lang('Shift')), $value('role_name', 'text', (lang(array('string' => 'Role (of a volunteer)', 'if_known' => true)) ?? lang('Role'))), $value('place', 'text', lang('Place')),
        $value('start_at', 'text', lang('Start')), $start_text));
    $booking = array($value('name', 'text', lang('Name')), $value('email', 'text', lang('E-mail')), $value('start_at', 'text', lang('Start')),
        $value('end_at', 'text', lang('End')), $coded('status', 'booking_status', lang('Status')), $value('service_name', 'text', (lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service'))),
        $value('staff_name', 'text', lang('Staff member')), $start_text, $end_text);
    // An affiliate's application or approval (pg_affiliate_applied_event()).
    $affiliate = array($value('affiliate_code', 'text', lang('Affiliate code')), $value('affiliate_name', 'text', lang('Affiliate name')));
    // A reservation of an event's date (pg_event_ticket_line_event()).
    $reservation = array($value('recurrence_number', 'number', lang('Repeat')), $value('quantity', 'number', lang('Quantity')), $value('places', 'number', lang('Places')), $value('order_id', 'number', lang('Order')), $order, $value('contact_id', 'number', lang('Contact')),
        $value('start_at', 'text', lang('The reserved start')), $value('end_at', 'text', lang('The reserved end')), $start_text, $end_text);
    // A walk-in queue number (pg_waiting_event_payload()).
    $queue = array($value('number', 'text', lang('Queue number')), $value('place_name', 'text', lang('Place')), $value('service_name', 'text', (lang(array('string' => 'Service (booked)', 'if_known' => true)) ?? lang('Service'))),
        $value('desk_name', 'text', (lang(array('string' => 'Desk (of a queue)', 'if_known' => true)) ?? lang('Desk'))), $coded('state', 'queue_state', lang('Status')), $value('name', 'text', lang('Name')),
        $value('phone', 'text', lang('Mobile number')), $value('email', 'text', lang('E-mail')), $value('contact_id', 'number', lang('Contact')),
        $value('booking_id', 'number', lang('Booking')));

    // A statement of withdrawal (pg_withdrawal_event_payload()).
    $withdrawal = array($order, $value('withdrawal_id', 'number', lang('Withdrawal')), $value('refund_due_by', 'text', lang('Refund due by')));

    // A proof of an order line (pg_order_proof_event_payload()).
    $proof = array($order, $value('order_item_id', 'number', lang('Order line')), $value('version', 'number', lang('Version')), $value('proof_id', 'number', lang('Proof')));

    $events = array(
        'order.created'          => array_merge(array($order), $follows),
        'order.status_changed'   => array_merge(array($order, $coded('status', 'order_status', lang('Status')), $coded('previous', 'order_status', lang('Previous status'))), $follows),
        'order.shipped'          => array_merge(array($order), $tracking, $follows),
        'order.delivered'        => array_merge(array($order, $value('delivery_date', 'text', lang('Delivery date'))), $tracking, $follows),
        'order.cancelled'        => array_merge(array($order), $follows),
        'order.return.requested' => array($order),
        'order.packed'           => array_merge(array($order, $value('units', 'number', lang('Units')), $value('wave_id', 'number', lang('Wave'))), $follows),
        'order.pack_short'       => array_merge(array($order, $value('units', 'number', lang('Units')), $value('scanned', 'number', lang('Units in the box')), $value('wave_id', 'number', lang('Wave'))), $follows),
        'order.return.approved'  => $return,
        'order.return.received'  => $return,
        'order.return.refunded'  => array_merge($return, array($coded('refund_method', 'refund_method', lang('How it was refunded')))),
        'order.withdrawal.received' => $withdrawal,
        'order.withdrawal.handled' => $withdrawal,
        'order.withdrawal.refused' => $withdrawal,
        'order.proof.sent'       => $proof,
        'order.proof.approved'   => array_merge($proof, array($coded('answered_by', 'proof_answered_by', lang('Answered by (buyer or staff)')))),
        'order.proof.changes_requested' => $proof,
        'order.abandoned'        => array($order),
        'order.review_due'       => array_merge(array($order), $follows),
        'order.product_ordered'  => array_merge(array($order), $follows, array($value('product_id', 'number', lang('Product')), $value('product_name', 'text', lang('The name of the product')), $value('quantity', 'number', lang('Quantity')))),
        'marketplace.order.imported' => array($order, $coded('provider', 'marketplace', lang('Marketplace')), $value('remote_order_id', 'text', lang('The marketplace\'s order number'))),
        'shipment.problem'       => $problem,
        'shipment.problem_resolved' => array_merge($problem, array($coded('reason', 'problem_settled', lang('What settled it')))),
        'customer.rhythm_stage_changed' => $rhythm,
        'customer.hot'           => $lead,
        'customer.returned'      => $lead,
        'affiliate.applied'      => $affiliate,
        'affiliate.approved'     => $affiliate,
        'customer.reorder_due'   => array_merge($rhythm, array($value('products_text', 'text', lang('Products due')), $value('reorder_url', 'text', lang('Reorder link')))),
        'cart_quote.created'     => array($coded('status', 'cart_quote_status', lang('Status')), $value('contact_id', 'number', lang('Contact'))),
        'cart_quote.ordered'     => array($coded('status', 'cart_quote_status', lang('Status')), $value('contact_id', 'number', lang('Contact')), $order),
        'subscription.renewed'   => $subscription,
        'subscription.failed'    => $subscription,
        'subscription.cancelled' => $subscription,
        'subscription.skipped'   => array_merge($subscription, array($value('skipped_date', 'text', lang('Delivery left out')))),
        'subscription.price_changed' => array_merge($subscription, array($value('new_amount', 'number', lang('New amount in minor units')), $value('new_amount_date', 'text', lang('The day the new amount starts')))),
        'subscription.updated'   => $subscription,
        'product.review.created' => array($value('item_id', 'number', lang('Product')), $value('rating', 'number', lang('Rating')), $coded('status', 'review_status', lang('Status'))),
        'form.paid'              => array($value('reference_code', 'text', lang('Reference code')), $value('contact_id', 'number', lang('Contact')), $order),
        'inventory.changed'      => array($value('product_id', 'number', lang('Product')), $value('quantity', 'number', lang('Quantity'))),
        'stock.low'              => array($value('name', 'text', lang('Product')), $value('quantity', 'number', lang('Quantity')), $value('threshold', 'number', lang('Threshold'))),
        'customer.created'       => array($value('email', 'text', lang('E-mail'))),
        'customer.updated'       => array($value('email', 'text', lang('E-mail'))),
        // order_id and its number only for a record an order made.
        'form.submitted'         => array($coded('source', 'form_source', lang('Where the record came from')), $value('order_id', 'number', lang('Order')), $order),
        'application.scored'     => array($value('reference_code', 'text', lang('Reference code')), $value('program_name', 'text', lang('Programme')), $value('category', 'text', lang('Category')),
            $value('round', 'number', lang('Round')), $value('total', 'number', lang('Weighted total')), $value('score_raw', 'number', lang('Mean')), $value('reviews_sent', 'number', lang('Reviews sent'))),
        'application.decided'    => array($value('reference_code', 'text', lang('Reference code')), $value('program_name', 'text', lang('Programme')), $value('category', 'text', lang('Category')),
            $value('round', 'number', lang('Round')), $coded('decision', 'application_decision', lang('Decision')), $coded('previous_decision', 'application_decision', lang('Previous decision')), $value('score_raw', 'number', lang('Mean'))),
        'contact_group.joined'   => array($value('contact_id', 'number', lang('Contact')), $value('group_id', 'number', lang('Contact group')), $value('group_name', 'text', lang('The name of the contact group'))),
        'user.created'           => array($value('username', 'text', lang('Username')), $value('email', 'text', lang('E-mail')), $coded('role', 'user_role', lang('Role'))),
        'customer.consent_changed' => array($coded('consent_channel', 'consent_channel', lang('Channel')), $coded('consent_purpose', 'consent_purpose', lang('Purpose')), $coded('consent_status', 'consent_status', lang('Status')), $coded('consent_source', 'consent_source', lang('Source'))),
        'mail.bounced'           => array($value('address', 'text', lang('E-mail')), $coded('kind', 'bounce_kind', lang('Kind')), $coded('source', 'bounce_source', lang('Source')),
            $value('suppressed', 'number', lang('Mail to it is stopped')), $value('contact_id', 'number', lang('Contact')), $value('campaign_id', 'number', lang('Campaign'))),
        'whatsapp.received'      => array($value('from', 'text', lang('Mobile number')), $value('profile_name', 'text', lang('Name on WhatsApp')), $coded('type', 'whatsapp_type', lang('Type')),
            $value('body', 'text', lang('Message')), $value('contact_id', 'number', lang('Contact'))),
        'campaign.sent'          => array($value('id', 'number', lang('Campaign')), $coded('channel', 'campaign_channel', lang('Channel')), $coded('type', 'campaign_type', lang('Type'))),
        'page.created'           => array($value('name', 'text', lang('Page'))),
        'page.updated'           => array($value('name', 'text', lang('Page'))),
        'content.review_due'     => array($coded('kind', 'review_kind', lang('Kind')), $value('name', 'text', lang('Name')), $value('user_id', 'number', lang('Assigned person')),
            $value('person', 'text', lang('The name of the assigned person')), $value('review_on', 'text', lang('Review by'))),
        'prototype.approved'     => $prototype,
        'prototype.changes_requested' => array_merge($prototype, array($value('note', 'text', lang('Note')))),
        'prototype.commented'    => array_merge($prototype, array($value('text', 'text', lang('Comment')), $value('parent_id', 'number', lang('Answers comment')))),
        'calendar_event.reserved' => $reservation,
        'calendar_event.reservation_moved' => array_merge($reservation, array($value('from_recurrence_number', 'number', lang('The repeat it was on')))),
        'calendar_event.reservation_reduced' => array_merge($reservation, array($value('quantity_was', 'number', lang('The quantity before')))),
        'calendar_day.closed'    => array($value('day', 'text', lang('Day'))),
        'booking.created'        => $booking,
        'booking.confirmed'      => $booking,
        'booking.rescheduled'    => $booking,
        'booking.cancelled'      => $booking,
        'booking.completed'      => $booking,
        'queue.joined'           => $queue,
        'queue.called'           => $queue,
        'queue.served'           => $queue,
        'queue.no_show'          => $queue,
        'ticket.checked_in'      => array($value('order_id', 'number', lang('Order')), $order, $value('product_id', 'number', lang('Product')),
            $value('recurrence_number', 'number', lang('Repeat')), $value('checked_in_at', 'text', lang('Checked in at')), $value('checked_in_by', 'number', lang('Checked in by'))),
        'erp.invoice.created'    => $invoice,
        'erp.invoice.paid'       => $invoice,
        'erp.invoice.overdue'    => array_merge($invoice, array($value('days_overdue', 'number', lang('Days overdue')))),
        'erp.invoice.edoc_changed' => $invoice,
        'erp.receipt.created'    => array($value('number', 'text', lang('Document number')), $coded('direction', 'receipt_direction', lang('Direction')), $value('date', 'text', lang('Date')), $value('currency', 'text', lang('Currency')),
            $value('account_id', 'number', lang('Current account')), $value('cash_account_id', 'number', lang('Till or bank account')), $coded('payment_method', 'receipt_method', lang('Payment method')),
            $value('invoice_id', 'number', lang('Invoice')), $value('invoice_number', 'text', lang('Invoice number')), $value('description', 'text', lang('Description'))),
        'erp.edoc.received'      => array($value('gib_number', 'text', lang('Document number')), $coded('invoice_type', 'edoc_invoice_type', lang('Type')), $value('issue_date', 'text', lang('Issue date')),
            $value('supplier_title', 'text', lang('Supplier')), $value('supplier_tax_number', 'text', lang('Tax number')), $value('currency', 'text', lang('Currency'))),
        'erp.quote.accepted'     => $quote,
        'erp.quote.rejected'     => array_merge($quote, array($coded('answered_by', 'quote_answered_by', lang('Answered by')), $value('note', 'text', lang('Note')))),
        'erp.quote.change_requested' => array_merge($quote, array($value('note', 'text', lang('Note')))),
        'course.completed'       => array($value('name', 'text', lang('Course')), $value('user_id', 'number', lang('User')), $value('contact_id', 'number', lang('Contact')),
            $value('completed_at', 'text', lang('Completed on'))),
        'feedback.received'      => $feedback,
        'volunteer.applied'      => array_merge($volunteer, array($value('skills', 'text', lang('Skills')))),
        'volunteer.approved'     => array_merge($volunteer, array($value('approved_by', 'number', lang('Approved by')))),
        'shift.signed_up'        => array_merge($place, array($value('end_at', 'text', lang('End')), $end_text,
            $coded('how', 'shift_how', lang('How')))),
        'shift.unfilled'         => array($value('programme', 'text', lang('Programme')), $value('place', 'text', lang('Place')), $value('start_at', 'text', lang('Start')),
            $value('end_at', 'text', lang('End')), $start_text, $end_text, $value('needed', 'number', lang('Places still free')), $value('asked', 'number', lang('Volunteers asked'))),
        'volunteer.checked_in'   => array_merge($place, array($value('checked_in_at', 'text', lang('Checked in at')))),
        'volunteer.hours_approved' => array($value('programme', 'text', lang('Programme')), $value('contact_id', 'number', lang('Contact')), $value('day', 'text', lang('Day')),
            $value('minutes', 'number', lang('Minutes')), $value('approved_by', 'number', lang('Approved by'))),
        'feedback.detractor'     => array_merge($feedback, array($value('owner_id', 'number', lang('Owner')), $value('task_id', 'number', lang('Task')))),
        'credit.issued'          => $credit,
        'credit.expired'         => $credit,
        'credit.expiring'        => $credit,
        'access.ending'          => array($value('user_id', 'number', lang('User')), $value('folder_id', 'number', lang('Folder')), $value('folder_name', 'text', lang('The name of the folder')),
            $value('last_day', 'text', lang('Last day')), $value('days_before', 'number', lang('Days before the last day')), $value('order_id', 'number', lang('Order')), $order),
        'referral.rewarded'      => array($value('customer_id', 'number', lang('Contact')), $value('order_id', 'number', lang('Order')), $order, $value('amount', 'number', lang('Amount')),
            $value('affiliate_code', 'text', lang('Referral code'))),
        'workspace.task.completed'      => array_merge($task, array($coded('priority', 'task_priority', lang('Priority')), $channel, $actor)),
        'workspace.task.status_changed' => array_merge($task, array($coded('previous_status', 'task_status', lang('Previous status')), $coded('priority', 'task_priority', lang('Priority')), $channel, $actor)),
        'workspace.task.overdue'        => array_merge($task, array($channel, $value('due_date', 'text', lang('Due date')))),
        'workspace.task.column_changed' => array_merge($task, array($value('stage_id', 'number', lang('Column')), $value('stage_name', 'text', lang('Column name')),
            $value('previous_stage_id', 'number', lang('Previous column')), $value('previous_stage_name', 'text', lang('Previous column name')), $channel, $actor)),
        'workspace.task.subtasks_completed' => array_merge($task, array($value('subtasks', 'number', lang('Sub-tasks')), $value('subtask_id', 'number', lang('The last sub-task')), $channel, $actor)),
        'workspace.approval.decided'    => array_merge($task, array($channel, $value('message_id', 'number', lang('Message')), $actor)),
        'workspace.guest.message'       => array($value('guest', 'text', lang('Guest')), $value('text', 'text', lang('What the guest wrote')), $channel, $value('message_id', 'number', lang('Message'))),
        'workspace.mail.received'       => array($value('customer', 'text', lang('Customer')), $value('customer_email', 'text', lang('E-mail')), $value('subject', 'text', lang('Subject')),
            $value('conversation_id', 'number', lang('Conversation')), $channel, $value('message_id', 'number', lang('Message')),
            $coded('transport', 'mail_transport', lang('How it came')), $value('customer_phone', 'text', lang('Phone number'))),
        'workspace.flow.run.failed'     => array($value('flow_id', 'number', lang('Flow')), $value('flow_name', 'text', lang('The name of the flow')), $value('run_id', 'number', lang('Flow run')),
            $value('box', 'text', lang('The box that failed')), $value('sentence', 'text', lang('What went wrong')), $channel),
    );

    // A coded value stands in a list as the two values it gives.
    return array_map(function ($outputs) {
        $flat = array();

        foreach ($outputs as $output) {
            $flat = array_merge($flat, isset($output['key']) ? array($output) : $output);
        }

        return $flat;
    }, $events);
}

/**
 * Does an event start box take the setting "Also when no tracking number is
 * entered" (untracked)? Pure.
 *
 * @param string $event
 * @return bool
 */
function ws_flow_event_takes_untracked($event)
{
    return (string) $event === 'order.shipped';
}

/**
 * Does an event start box take "Days before the last day" (days_before)?
 * Pure.
 *
 * @param string $event
 * @return bool
 */
function ws_flow_event_takes_days($event)
{
    return (string) $event === 'access.ending';
}

/**
 * The settings of a box that starts a flow, as its rule keeps them; unknown
 * keys are dropped. Pure: ws_flow_anchor_check() asks the rest.
 *
 * schedule: date (YYYY-MM-DD), time (HH:MM), repeat, every, days (1-7),
 *           until ('' or YYYY-MM-DD)
 * event:    event, page_id (a form), status ('' for any), channel_id;
 *           untracked (true) with order.shipped alone, kept only when on;
 *           days_before (1 to PG_EVENT_DAYS_BEFORE_MAX) with access.ending
 *           alone
 * join:     channel_id (0 for any public channel)
 * row:      table_id, what (created, updated, deleted), column_id (a change
 *           counts only when it writes this column; 0 for any, and 0 for
 *           what is not updated)
 * no_order: days (1 to WS_FLOW_NO_ORDER_DAYS_MAX) since the last order
 * mention:  channel_id (the channel a mention of the flow is written in)
 *
 * @param string $kind
 * @param mixed  $config
 * @return array
 */
function ws_flow_anchor_normalize($kind, $config)
{
    $config = is_array($config) ? $config : array();
    $number = function ($value) {
        return (is_bool($value) || !is_numeric($value)) ? 0 : max(0, (int) $value);
    };

    switch ($kind) {
        case 'schedule':
            $days = array();

            foreach ((is_array($config['days'] ?? null) ? $config['days'] : array()) as $day) {
                if (($number($day) >= 1) && ($number($day) <= 7)) {
                    $days[$number($day)] = $number($day);
                }
            }

            sort($days);

            return array(
                'date'   => ws_flow_token($config['date'] ?? '', 10),
                'time'   => ws_flow_token($config['time'] ?? '', 5),
                'repeat' => ws_flow_token($config['repeat'] ?? 'none', 16),
                'every'  => max(1, min(720, $number($config['every'] ?? 1))),
                'days'   => array_values($days),
                'until'  => ws_flow_token($config['until'] ?? '', 10),
            );

        case 'event':
            $event = array(
                'event'      => ws_flow_token($config['event'] ?? '', 64),
                'page_id'    => $number($config['page_id'] ?? 0),
                'status'     => ws_flow_token($config['status'] ?? '', 32),
                'channel_id' => $number($config['channel_id'] ?? 0),
            );

            // An address marked shipped without a tracking number starts it
            // too. A box without the key hears a recorded number alone.
            if (ws_flow_event_takes_untracked($event['event']) && !empty($config['untracked'])) {
                $event['untracked'] = true;
            }

            if (ws_flow_event_takes_days($event['event'])) {
                $event['days_before'] = pg_event_days_before($config['days_before'] ?? null);
            }

            // A flow an e-mail campaign profile became keeps the profile and
            // the second it was switched off: events around that second
            // start it only where the profile did not serve them
            // (pg_profile_flow_switch_starts()). Other flows carry neither.
            if (($number($config['profile_id'] ?? 0) > 0) && ($number($config['switched_at'] ?? 0) > 0)) {
                $event['profile_id'] = $number($config['profile_id']);
                $event['switched_at'] = $number($config['switched_at']);
            }

            return $event;

        case 'join':
        case 'mention':
            return array('channel_id' => $number($config['channel_id'] ?? 0));

        case 'row':
            $what = (string) ($config['what'] ?? '');
            $what = isset(ws_flow_row_whats()[$what]) ? $what : 'created';

            return array(
                'table_id'  => $number($config['table_id'] ?? 0),
                'what'      => $what,
                'column_id' => ($what === 'updated') ? $number($config['column_id'] ?? 0) : 0,
            );

        case 'no_order':
            $days = array_key_exists('days', $config) ? $number($config['days']) : WS_FLOW_NO_ORDER_DAYS;

            return array('days' => max(1, min(WS_FLOW_NO_ORDER_DAYS_MAX, $days)));
    }

    return array();
}

/**
 * What a box that starts a flow still lacks, in sentences. Pure.
 *
 * @param string $kind
 * @param array  $config ws_flow_anchor_normalize()
 * @param string $name   the box's name in the sentences
 * @return string[]
 */
function ws_flow_anchor_problems($kind, $config, $name)
{
    if (($kind === 'schedule') && (($config['date'] === '') || ($config['time'] === ''))) {
        return array(lang(array('string' => 'The box {var:1} needs the day and the time it starts the flow.', 'vars' => $name)));
    }

    if (($kind === 'event') && ($config['event'] === '')) {
        return array(lang(array('string' => 'The box {var:1} needs what happens.', 'vars' => $name)));
    }

    if (($kind === 'row') && ((int) $config['table_id'] <= 0)) {
        return array(lang(array('string' => 'The box {var:1} needs the table.', 'vars' => $name)));
    }

    if (($kind === 'mention') && ((int) $config['channel_id'] <= 0)) {
        return array(lang(array('string' => 'The box {var:1} needs the channel.', 'vars' => $name)));
    }

    return array();
}

/**
 * A box's settings as the rule of a scheduled action. Pure.
 *
 * @param string $kind
 * @param array  $config ws_flow_anchor_normalize()
 * @return array
 */
function ws_flow_anchor_rule($kind, $config)
{
    // A row box's rule names the store's event, so the events awaited are
    // read from the rules as an event rule's are (ws_events_awaited()).
    if ($kind === 'row') {
        return array(
            'type'      => 'row',
            'event'     => (string) (ws_flow_row_whats()[(string) ($config['what'] ?? '')]['event'] ?? ''),
            'table_id'  => (int) ($config['table_id'] ?? 0),
            'column_id' => (int) ($config['column_id'] ?? 0),
        );
    }

    if ($kind === 'mention') {
        return ws_flow_mention_rule($config);
    }

    // A box on customers who stopped ordering looks for them every hour;
    // its days stay in the box (ws_flow_no_order_scan()).
    if ($kind === 'no_order') {
        return ws_flow_no_order_rule(time());
    }

    $rule = array('type' => (string) (ws_flow_anchor_kinds()[$kind]['rule'] ?? ''));

    foreach ((array) $config as $key => $value) {
        if (($key === 'days') && empty($value)) {
            continue;
        }

        $rule[$key] = $value;
    }

    return $rule;
}

/**
 * Checks a box that starts a flow with somebody's rights, as a scheduled
 * action's "when" is checked: the owner as they publish. A time that has
 * passed and does not come again starts nothing.
 *
 * @param array  $viewer
 * @param string $kind
 * @param array  $config ws_flow_anchor_normalize()
 * @return array ok, error, rule, next_run_at
 */
function ws_flow_anchor_check($viewer, $kind, $config)
{
    if (!isset(ws_flow_anchor_kinds()[$kind])) {
        return array('ok' => false, 'error' => lang('This kind of box cannot start a flow.'), 'rule' => null, 'next_run_at' => 0);
    }

    if ($kind === 'row') {
        return ws_flow_row_check($viewer, $config);
    }

    if ($kind === 'mention') {
        return ws_flow_mention_check($viewer, $config);
    }

    if (($kind === 'no_order') && (ws_flow_no_order_refusal($viewer) !== '')) {
        return array('ok' => false, 'error' => ws_flow_no_order_refusal($viewer), 'rule' => null, 'next_run_at' => 0);
    }

    $checked = ws_scheduled_rule_input($viewer, ws_flow_anchor_rule($kind, $config));

    if (!$checked['ok']) {
        return $checked + array('next_run_at' => 0);
    }

    $next = 0;

    if ($checked['rule']['type'] === 'at') {
        $next = ws_scheduled_next_run($checked['rule'], time() - 1);

        if ($next <= 0) {
            return array('ok' => false, 'error' => lang('That time has passed, and the box does not start the flow again.'), 'rule' => null, 'next_run_at' => 0);
        }
    }

    return $checked + array('next_run_at' => $next);
}

/**
 * Does a row rule match a row event of the same name (ws_events_rule_matches()
 * compared the names)? A row of its table, and a change only when it wrote
 * the rule's column, if it names one. Pure.
 *
 * @param array $rule    type row: event, table_id, column_id
 * @param array $payload ws_wtable_row_flow_payload()
 * @return bool
 */
function ws_flow_row_rule_matches($rule, $payload)
{
    $column_id = (int) ($rule['column_id'] ?? 0);

    return ((int) ($rule['table_id'] ?? 0) > 0) && ((int) ($payload['table_id'] ?? 0) === (int) $rule['table_id'])
        && (($column_id <= 0) || in_array($column_id, array_map('intval', (array) ($payload['changed'] ?? array())), true));
}

/**
 * Why a row box may not start a flow, '' when it may. Pure.
 *
 * @param string $gate       ws_wtable_flow_check() of the table at view
 * @param int    $column_id  the column a change has to write, 0 for any
 * @param int[]  $column_ids the columns of the table
 * @return string
 */
function ws_flow_row_refusal($gate, $column_id, $column_ids)
{
    if ($gate === 'paused') {
        return lang('The owner of this table has left the team; it starts no flow until they are back.');
    }

    if ($gate !== '') {
        return lang('Choose a table you may read.');
    }

    if (((int) $column_id > 0) && !in_array((int) $column_id, array_map('intval', (array) $column_ids), true)) {
        return lang('That column is not in the table.');
    }

    return '';
}

/**
 * Checks a row box with somebody's rights, the owner as they publish: the
 * table read by them (ws_wtable_flow_check()), the column one of its own.
 *
 * @param array $viewer
 * @param array $config ws_flow_anchor_normalize('row')
 * @return array ok, error, rule, next_run_at
 */
function ws_flow_row_check($viewer, $config)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'rule' => null, 'next_run_at' => 0);
    };

    if (!function_exists('ws_wtable_flow_check') || !ws_wtables_ready() || !function_exists('ws_events_ready') || !ws_events_ready()) {
        return $fail(lang('The workspace is not installed yet: the database has to be updated first.'));
    }

    $table_id = (int) ($config['table_id'] ?? 0);

    if ($table_id <= 0) {
        return $fail(ws_flow_list_refusal($viewer, 'tables', 0) ?: lang('Choose a table you may read.'));
    }

    $gate = ws_wtable_flow_check($viewer, $table_id, 'view');
    $error = ($gate === 'refused') ? ws_flow_list_refusal($viewer, 'tables', $table_id) : '';

    if ($error !== '') {
        return $fail($error);
    }

    $error = ws_flow_row_refusal($gate, (int) ($config['column_id'] ?? 0), array_keys(ws_wtable_columns($table_id)));

    if ($error !== '') {
        return $fail($error);
    }

    return array('ok' => true, 'error' => '', 'rule' => ws_flow_anchor_rule('row', $config), 'next_run_at' => 0);
}

/**
 * How a row box's start reads: what happens to a row, in which table, and
 * the column a change has to write. Pure.
 *
 * @param array  $config ws_flow_anchor_normalize('row')
 * @param string $table  the table's name, '' when not known
 * @param string $column the column's name, '' for any
 * @return string
 */
function ws_flow_row_said($config, $table, $column = '')
{
    $what = ws_flow_row_whats()[(string) ($config['what'] ?? '')] ?? null;

    if (($what === null) || ((string) $table === '')) {
        return lang('When a table row changes');
    }

    $text = lang(array('string' => '{var:1} in “{var:2}”', 'vars' => array($what['label'], $table)));

    return ((string) $column !== '') ? $text . ' · ' . $column : $text;
}

/**
 * ws_flow_row_said() for a person: the table and the column named only
 * when they read the table.
 *
 * @param array $viewer
 * @param array $config ws_flow_anchor_normalize('row')
 * @return string
 */
function ws_flow_row_start_text($viewer, $config)
{
    $table = function_exists('ws_wtable') ? ws_wtable((int) ($config['table_id'] ?? 0)) : null;

    if (!$table || (ws_wtable_access($viewer, $table) === '')) {
        return ws_flow_row_said($config, '');
    }

    $column = ((int) ($config['column_id'] ?? 0) > 0) ? (ws_wtable_columns((int) $table['id'])[(string) (int) $config['column_id']] ?? null) : null;

    return ws_flow_row_said($config, (string) $table['name'], $column ? (string) $column['name'] : '');
}

/**
 * The next times a box's rule starts the flow after a moment, at most
 * $count of them: none for an event or a join, which have no time of their
 * own. Pure.
 *
 * @param array $rule  ws_flow_anchor_check()'s rule
 * @param int   $after
 * @param int   $count
 * @return int[]
 */
function ws_flow_anchor_next_times($rule, $after, $count = 3)
{
    $times = array();

    if (((string) ($rule['type'] ?? '') !== 'at')) {
        return $times;
    }

    for ($i = 0; $i < (int) $count; $i++) {
        $after = ws_scheduled_next_run($rule, $after);

        if ($after <= 0) {
            break;
        }

        $times[] = $after;
    }

    return $times;
}

/**
 * The anchor of a flow, decoded; null for none.
 *
 * @param int $flow_id
 * @return array|null
 */
function ws_flow_anchor($flow_id)
{
    if (!ws_flows_ready() || ((int) $flow_id <= 0)) {
        return null;
    }

    $id = (int) db_value("SELECT id FROM ws_scheduled_actions WHERE flow_id = '" . (int) $flow_id . "' ORDER BY id LIMIT 1");

    return ($id > 0) ? ws_scheduled($id) : null;
}

/**
 * Does the flow carry out a converted scheduled action? Read once a request
 * for every flow: lists ask it of each flow they show.
 *
 * @param int  $flow_id
 * @param bool $forget read again (after a conversion)
 * @return bool
 */
function ws_flow_converted($flow_id, $forget = false)
{
    static $ids = null;

    if ($forget) {
        $ids = null;
    }

    if (((int) $flow_id <= 0) || !function_exists('ws_scheduled_anchor_ready') || !ws_scheduled_anchor_ready()) {
        return false;
    }

    if ($ids === null) {
        $ids = array();

        foreach ((array) db_items("SELECT flow_id FROM ws_scheduled_actions WHERE anchor = 'converted' AND flow_id > 0") as $row) {
            $ids[(int) $row['flow_id']] = true;
        }
    }

    return isset($ids[(int) $flow_id]);
}

/**
 * Writes a flow's anchor from the box that starts its live version, as the
 * flow is published: made, or changed in place (its id, lock and history
 * kept), active with the rule's next time. A flow started by hand has no
 * anchor; one it had is cancelled, so nothing starts it on its own.
 *
 * @param array $viewer the publisher, the flow's owner
 * @param array $flow
 * @param array $graph  the version published
 * @return array ok, error
 */
function ws_flow_anchor_sync($viewer, $flow, $graph)
{
    $trigger = ws_flow_trigger_node($graph);
    $anchor = ws_flow_anchor($flow['id']);

    // A converted action started by hand waits, as before, for its card's
    // Run now or another action's chain.
    if ($anchor && ws_scheduled_anchor_converted($anchor) && $trigger && ((string) $trigger['kind'] === 'manual')) {
        db("UPDATE ws_scheduled_actions SET name = '" . e(mb_substr((string) $flow['name'], 0, 160)) . "', created_by = '" . (int) $flow['owner_id'] . "',
                rules = '" . e(json_encode(array(array('type' => 'trigger')))) . "', status = 'active', next_run_at = 0,
                updated_by = '" . (int) $viewer['id'] . "', updated_at = '" . time() . "'
            WHERE id = '" . (int) $anchor['id'] . "'");

        return array('ok' => true, 'error' => '');
    }

    if (!$trigger || !isset(ws_flow_anchor_kinds()[$trigger['kind']])) {
        if ($anchor) {
            ws_flow_anchor_set_status($flow['id'], 'cancelled');
        }

        return array('ok' => true, 'error' => '');
    }

    $check = ws_flow_anchor_check($viewer, $trigger['kind'], $trigger['config']);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error']);
    }

    $now = time();
    $rules = "'" . e(json_encode(array($check['rule']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "'";
    $action = "'" . e(json_encode(array('type' => 'flow', 'flow_id' => (int) $flow['id']))) . "'";
    $name = mb_substr((string) $flow['name'], 0, 160);

    if ($anchor) {
        db("UPDATE ws_scheduled_actions SET name = '" . e($name) . "', created_by = '" . (int) $flow['owner_id'] . "', rules = " . $rules . ",
                action = " . $action . ", status = 'active', next_run_at = '" . (int) $check['next_run_at'] . "',
                updated_by = '" . (int) $viewer['id'] . "', updated_at = '" . $now . "'
            WHERE id = '" . (int) $anchor['id'] . "'");

        return array('ok' => true, 'error' => '');
    }

    $follow = ws_scheduled_chains_ready() ? array('follow' => "'[]'") : array('then_action' => "''");

    if (ws_scheduled_anchor_ready()) {
        $follow['anchor'] = "'hidden'";
    }

    db("INSERT INTO ws_scheduled_actions (name, kind, flow_id, channel_id, note_id, created_by, rules, action, " . implode(', ', array_keys($follow)) . ",
            status, next_run_at, updated_by, created_at, updated_at)
        VALUES ('" . e($name) . "', 'action', '" . (int) $flow['id'] . "', 0, 0, '" . (int) $flow['owner_id'] . "', " . $rules . ", " . $action . ",
            " . implode(', ', $follow) . ", 'active', '" . (int) $check['next_run_at'] . "', '" . (int) $viewer['id'] . "', '" . $now . "', '" . $now . "')");

    return array('ok' => true, 'error' => '');
}

/**
 * Pauses or cancels a flow's anchor as the flow is paused or deleted; a
 * paused flow starts again only when it is published, which writes its
 * anchor anew.
 *
 * @param int    $flow_id
 * @param string $status paused | cancelled
 */
function ws_flow_anchor_set_status($flow_id, $status)
{
    if (!ws_flows_ready() || ((int) $flow_id <= 0) || !in_array($status, array('paused', 'cancelled'), true)) {
        return;
    }

    db("UPDATE ws_scheduled_actions SET status = '" . e($status) . "', updated_at = '" . time() . "'
        WHERE flow_id = '" . (int) $flow_id . "' AND status <> 'cancelled'");
}

/**
 * The kind of start a run had: its start box's, but for a flow with a start
 * box at a time that an event started, as a duty of the Site keeper with a
 * wake of each kind (site_keeper_wakes.php). What reads the event's record
 * and marks words from outside asks for this kind. Pure.
 *
 * @param string $kind the start box's kind
 * @param array  $fill what ws_scheduled_execute() hands its step
 * @return string
 */
function ws_flow_anchor_started_by($kind, $fill)
{
    // A single wake of a duty is a time, whatever its start box waits for.
    if (strpos((string) ($fill['start_key'] ?? ''), 'wake:') === 0) {
        return 'schedule';
    }

    return (($kind === 'schedule') && ((string) ($fill['event'] ?? '') !== '')) ? 'event' : (string) $kind;
}

/**
 * The context a run started by its anchor keeps: what started it (the kind
 * of box), the anchor's run, and what the start carried: the event and its
 * record, or the newcomer and the channel they joined. An event's payload is
 * kept whole, however long a text it holds (the queue's TEXT column bounds
 * it): without it the run knows neither its record nor its values. Pure.
 *
 * @param array $flow
 * @param array $trigger the box that starts the flow
 * @param array $fill    what ws_scheduled_execute() hands its step, and by_hand, by_user
 * @return array
 */
function ws_flow_anchor_context($flow, $trigger, $fill)
{
    $context = array(
        'trigger'    => ws_flow_anchor_started_by((string) $trigger['kind'], $fill),
        'node'       => (string) $trigger['id'],
        'channel_id' => max(0, (int) ($flow['channel_id'] ?? 0)),
        'flow_name'  => (string) ($flow['name'] ?? ''),
        'sched_run'  => (int) ($fill['run_id'] ?? 0),
    );

    // Who pressed Run now (ws_flow_run_starter()).
    if (!empty($fill['by_hand']) && ((int) ($fill['by_user'] ?? 0) > 0)) {
        $context['by_hand'] = (int) $fill['by_user'];

        // What a person told the Site keeper (site_keeper_person.php).
        if ((string) ($fill['told'] ?? '') !== '') {
            $context['told'] = (string) $fill['told'];
        }
    }

    // A converted action's run: its steps write as the action, and the end
    // of the run is written back to the action's run.
    if (ws_scheduled_anchor_converted((array) ($fill['row'] ?? array()))) {
        $context['anchor_id'] = (int) $fill['row']['id'];
    }

    if ((string) ($fill['source'] ?? '') !== '') {
        $context['source'] = (string) $fill['source'];
        $context['source_result'] = (string) ($fill['source_result'] ?? '');
    }

    if ((string) ($fill['event'] ?? '') !== '') {
        $context['event'] = (string) $fill['event'];
        $kept = (array) ($fill['event_payload'] ?? array());
        // The event's number and its key name the start alone (ws_flow_anchor_start_key()).
        unset($kept['_event'], $kept['_key']);
        $context['event_payload'] = $kept;
    }

    if ((int) ($fill['newcomer'] ?? 0) > 0) {
        $context['newcomer'] = (int) $fill['newcomer'];
        $context['join_channel_id'] = (int) ($fill['join_channel_id'] ?? 0);
    }

    return $context;
}

/**
 * Why a join box may not start its flow, '' when it may: its channel is
 * asked again as each newcomer starts the flow, as at publish
 * (ws_scheduled_rule_input()): one people join, that the owner reads
 * still. A box on any public channel names none. Pure.
 *
 * @param int        $channel_id the box's channel, 0 for any public one
 * @param array|null $channel    ws_channel()
 * @param bool       $reads      ws_can_read_channel() of the owner
 * @return string
 */
function ws_flow_join_refusal($channel_id, $channel, $reads)
{
    return (((int) $channel_id <= 0) || ($reads && ws_scheduled_greets($channel))) ? '' : lang('Choose a channel people join.');
}

/**
 * The start key of a run by the key an event carries (_key in its payload),
 * for the events a record starts a flow with once (pg_event_mail_starts()):
 * told again, the same record finds its run. The key is lower-case letters,
 * digits and . _ : -, as the column tells no capitals apart; one the column
 * has no room for (64 characters) is kept as its sum. Pure.
 *
 * @param string $event
 * @param mixed  $key such as an order's number, or 'order:product'
 * @return string '' for another event, or a key that is none
 */
function ws_flow_event_own_key($event, $key)
{
    if (!in_array((string) $event, pg_event_mail_starts(), true) || !is_scalar($key) || !preg_match('/^[a-z0-9][a-z0-9_.:-]*$/D', (string) $key)) {
        return '';
    }

    $start_key = 'key:' . $event . ':' . $key;

    return (strlen($start_key) <= 64) ? $start_key : 'key:' . sha1($start_key);
}

/**
 * The start key of a run an anchor starts, unique per flow
 * (ws_flow_runs.start_key): the record its event names
 * (ws_flow_event_own_key()), else the event that started it
 * (event:<number>-<second it was queued>, ws_events_start()), the time it was due
 * (at:<anchor>:<time>), else the anchor's run (sched:<run id>). A request that dies after its flow started
 * leaves the start to be carried out again, by a new run of the anchor:
 * under a key of that run the flow would start a second time and send
 * everything twice. Pure.
 *
 * @param array  $row  the anchor, as its run read it: id, next_run_at
 * @param string $kind the start box's kind
 * @param array  $fill what ws_scheduled_execute() hands its step, and by_hand, start_key
 * @param int    $now
 * @return string
 */
function ws_flow_anchor_start_key($row, $kind, $fill, $now)
{
    if ((string) ($fill['start_key'] ?? '') !== '') {
        return (string) $fill['start_key'];
    }

    $own_key = ws_flow_event_own_key((string) ($fill['event'] ?? ''), ((array) ($fill['event_payload'] ?? array()))['_key'] ?? '');

    if ($own_key !== '') {
        return $own_key;
    }

    $event = ((array) ($fill['event_payload'] ?? array()))['_event'] ?? '';

    if (is_string($event) && preg_match('/^[1-9][0-9]*-[0-9]+$/', $event)) {
        return 'event:' . $event;
    }

    $due = (int) ($row['next_run_at'] ?? 0);
    $on_time = ((string) $kind === 'schedule') && empty($fill['by_hand']) && ((string) ($fill['source'] ?? '') === '')
        && ((string) ($fill['event'] ?? '') === '') && ((int) ($fill['newcomer'] ?? 0) <= 0);

    if ($on_time && ($due > 0) && ($due <= (int) $now)) {
        return 'at:' . (int) ($row['id'] ?? 0) . ':' . $due;
    }

    return 'sched:' . (int) ($fill['run_id'] ?? 0);
}

/**
 * Starts a run of a flow from its anchor's step, as its owner: the flow
 * live, started by the box its anchor was written from, the owner on the
 * staff, the open runs and the starts of the hour within their limits. The
 * start key names what started it (ws_flow_anchor_start_key()), so a start
 * carried out twice starts one run; a Run now on the canvas hands the key of
 * its client's token instead (ws_flow_run_now()), so the same token sent
 * again finds the run. A converted action also starts a flow whose start box is
 * by hand: its card's Run now, or another action's chain.
 *
 * @param array $viewer the anchor's creator, the flow's owner
 * @param array $row    the anchor, decoded
 * @param array $fill   what ws_scheduled_execute() hands its step, and by_hand, start_key
 * @return array ok, text, message_id, run_id (the run started now, 0 for none), waits (true: none now, and nothing failed)
 */
function ws_flow_anchor_start($viewer, $row, $fill)
{
    $refuse = function ($text) {
        return array('ok' => false, 'text' => $text, 'message_id' => 0, 'run_id' => 0);
    };

    $flow = ws_flow((int) ($row['flow_id'] ?? 0));

    if (!is_array($flow) || ((string) $flow['status'] !== 'live') || ((int) $flow['owner_id'] !== (int) $viewer['id'])) {
        return $refuse(lang('Only a published flow that is live can be run.'));
    }

    // A disabled owner's flow starts on no box of its own; the anchor stays
    // active, so enabling the account starts it again.
    if (ws_flow_owner_disabled($flow['owner_id'])) {
        return $refuse(lang('The owner of this flow is no longer on the staff, so it cannot run.'));
    }

    // A duty of the Site keeper whose channel may take no card any more. One
    // that is shut by the site's own line is not told of its channel.
    if (pg_user_id_is_keeper($flow['owner_id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

        if (WS_SITE_KEEPER_OPEN && (($viewer['report_channel'] ?? 0) <= 0)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_channel.php');

            return $refuse(ws_site_keeper_channel_lost($flow, time()));
        }
    }

    $version = ws_flow_version($flow['version_id']);
    $graph = is_array($version) ? ws_flow_graph_of($version) : null;
    $trigger = $graph ? ws_flow_trigger_node($graph) : null;

    // A duty does not begin past what the Site keeper may spend: it waits
    // for its next time, which is no failure.
    if (pg_user_id_is_keeper($flow['owner_id'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_week.php');
        $waits = ws_keeper_wake_skipped($graph, $row, $fill, time()) ? lang('A person skipped this wake.') : ws_keeper_start_waits($graph, time(), !empty($fill['by_hand']));

        // The duty that follows sources begins only when one has news.
        if ($waits === '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news.php');
            $waits = ws_keeper_news_waits((int) $flow['id'], $graph, $fill, time());
        }

        if ($waits !== '') {
            return array('ok' => true, 'waits' => true, 'text' => $waits, 'message_id' => 0, 'run_id' => 0);
        }
    }

    // Nobody waits for the answer of a start on its own: the owner hears
    // that it did not happen. Who pressed Run now reads it on the screen,
    // and a converted action gives its own news (ws_scheduled_report()).
    $fail = function ($text) use ($refuse, $row, $fill, $flow, $graph) {
        if (empty($fill['by_hand']) && !ws_scheduled_anchor_converted($row)) {
            ws_flow_start_missed($flow, $graph, lang(array('string' => 'Flow “{var:1}” did not start on its own: {var:2}', 'vars' => array($flow['name'], $text))));
        }

        return $refuse($text);
    };

    $converted = ws_scheduled_anchor_converted($row);

    if (!$trigger || !(isset(ws_flow_anchor_kinds()[$trigger['kind']]) || ($converted && ((string) $trigger['kind'] === 'manual')))) {
        return $fail(lang('This flow is not started on its own.'));
    }

    // A row box's table is asked again as each row starts the flow: the
    // owner reads it still, its own owner is on the team.
    if (((string) $trigger['kind'] === 'row') && function_exists('ws_wtable_flow_check')) {
        $refused = ws_flow_row_refusal(ws_wtable_flow_check($viewer, ws_flow_anchor_normalize('row', $trigger['config'] ?? array())['table_id'], 'view'), 0, array());

        if ($refused !== '') {
            return $fail($refused);
        }
    }

    // A mention box's channel is asked again as a mention starts the flow:
    // the owner reads it still.
    if ((string) $trigger['kind'] === 'mention') {
        $checked = ws_flow_mention_check($viewer, ws_flow_anchor_normalize('mention', $trigger['config'] ?? array()));

        if (!$checked['ok']) {
            return $fail($checked['error']);
        }
    }

    // A join box's channel too: its newcomers are its readers' to know.
    if ((string) $trigger['kind'] === 'join') {
        $channel_id = (int) ws_flow_anchor_normalize('join', $trigger['config'] ?? array())['channel_id'];
        $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;
        $refused = ws_flow_join_refusal($channel_id, $channel, is_array($channel) && ws_can_read_channel($viewer, $channel));

        if ($refused !== '') {
            return $fail($refused);
        }
    }

    // A role-3 member's own flow: an event box asked again with the rights
    // they hold now (one they no longer see starts nothing), and the cap of
    // starts of all their flows (flow_member.php).
    if (ws_flow_builder_kind($viewer) === 'member') {
        if ((string) $trigger['kind'] === 'event') {
            $checked = ws_scheduled_rule_input($viewer, ws_flow_anchor_rule('event', $trigger['config'] ?? array()));

            if (!$checked['ok']) {
                return $fail($checked['error']);
            }
        }

        $refused = ws_flow_member_starts_check($viewer);

        if ($refused !== '') {
            return $fail($refused);
        }
    }

    // A box on customers who stopped ordering starts one run per customer
    // whose threshold passed, each under a key of its own.
    if ((string) $trigger['kind'] === 'no_order') {
        $scan = ws_flow_no_order_scan($viewer, $flow, $version, $trigger, $fill);

        return $scan['ok'] ? $scan : $fail($scan['text']);
    }

    $flow_id = (int) $flow['id'];
    $start_key = ws_flow_anchor_start_key($row, (string) $trigger['kind'], $fill, time());

    if ((int) db_value("SELECT id FROM ws_flow_runs WHERE flow_id = '" . $flow_id . "' AND start_key = '" . e($start_key) . "'") > 0) {
        return array('ok' => true, 'text' => lang('the flow was started already'), 'message_id' => 0, 'run_id' => 0);
    }

    $open = (int) db_value("SELECT COUNT(*) FROM ws_flow_runs WHERE flow_id = '" . $flow_id . "' AND status IN ('running', 'waiting')");
    $recent = (int) db_value("SELECT COUNT(*) FROM ws_flow_runs WHERE flow_id = '" . $flow_id . "' AND started_at > '" . (time() - 3600) . "'");

    switch (ws_flow_start_refusal($open, $recent)) {
        case 'open_runs':
            return $fail(lang(array('string' => 'This flow has {var:1} runs open already; it starts again once some of them end.', 'vars' => WS_FLOW_MAX_OPEN_RUNS)));

        case 'hourly':
            return $fail(lang(array('string' => 'This flow was started {var:1} times in the last hour; try again later.', 'vars' => WS_FLOW_STARTS_HOURLY)));
    }

    $context = json_encode(ws_flow_anchor_context($flow, $trigger, $fill), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $now = time();

    // A run an event started is about what the event names (its person's
    // contact first), so a leave rule finds it (flow_leave.php).
    list($subject_type, $subject_id) = ws_flow_leave_run_subject((string) ($fill['event'] ?? ''), (array) ($fill['event_payload'] ?? array()), 'ws_flow_leave_contact_of');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_run_gone.php');
    list($subject_type, $subject_id) = ws_flow_run_start_subject(array($subject_type, $subject_id), (string) ($fill['event'] ?? ''), (array) ($fill['event_payload'] ?? array()));

    // Not db(): the duplicate start key of a step carried out twice is an
    // answer here.
    $written = db_q("INSERT INTO ws_flow_runs (flow_id, version_id, status, started_by, actor_id, start_key,
            subject_type, subject_id, context, depth, boxes_run, started_at, updated_at, finished_at)
        SELECT ?, ?, 'running', ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, 0
        FROM ws_flows WHERE id = ? AND status = 'live'",
        array($flow_id, (int) $version['id'], (int) $flow['owner_id'], (int) $flow['owner_id'], (string) $start_key, (string) $subject_type, (int) $subject_id, (string) $context,
            (int) ($fill['depth'] ?? 0), $now, $now, $flow_id));

    if (!$written) {
        return ((int) mysqli_errno(db::$con) === 1062)
            ? array('ok' => true, 'text' => lang('the flow was started already'), 'message_id' => 0, 'run_id' => 0)
            : $fail(lang('The run could not be started.'));
    }

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return $fail(lang('Only a published flow that is live can be run.'));
    }

    $run_id = (int) mysqli_insert_id(db::$con);

    db("INSERT IGNORE INTO ws_flow_run_steps (run_id, node_id, pass, status, outcome, attempt, ready_at, claimed_at, finished_at, result)
        VALUES ('" . $run_id . "', '" . e((string) $trigger['id']) . "', 0, 'done', 'next', 1, '" . $now . "', '" . $now . "', '" . $now . "',
            '" . e(ws_flow_result_pack(ws_flow_anchor_start_said(ws_flow_anchor_started_by((string) $trigger['kind'], $fill), $fill))) . "')");

    ws_flow_run_announce_started($run_id, (string) $trigger['id']);
    $text = lang(array('string' => 'flow “{var:1}” started, run {var:2}', 'vars' => array($flow['name'], $run_id)));

    // What the flow leaves on may have happened while the start waited in
    // the queue: such a run ends here, before a box of it is ready.
    if (ws_flow_leave_before_start($run_id, $graph, array($subject_type, $subject_id), ws_flow_leave_start_event_id($fill['event_payload'] ?? array()))) {
        $text .= '; ' . lang(array('string' => 'flow run {var:1} left the flow', 'vars' => $run_id));
    } else {
        ws_flow_run_refresh($run_id);
    }

    return array('ok' => true, 'text' => $text, 'message_id' => 0, 'run_id' => $run_id);
}

/**
 * Sweeps the starts that ended more than WS_FLOW_RUNS_KEEP ago (carried out,
 * or let go), a batch at a time (the Workspace's scheduled job). A start
 * carries what started it, a guest's message or an e-mail's sender included,
 * so it is kept no longer than the run it began (ws_flow_runs_sweep()). One
 * that still waits stays; the hour's limit counts the last hour alone.
 *
 * @param int $limit
 * @return int how many went
 */
function ws_flow_starts_sweep($limit = 1000)
{
    if (!ws_scheduled_chains_ready()) {
        return 0;
    }

    db("DELETE FROM ws_scheduled_queue
        WHERE status IN ('done', 'dropped') AND due_at < '" . (time() - WS_FLOW_RUNS_KEEP) . "'
        LIMIT " . max(1, (int) $limit));

    return (int) mysqli_affected_rows(db::$con);
}

/** How long the same sentence about a missed start is not told again, in seconds. */
define('WS_FLOW_MISSED_QUIET', 86400);

/**
 * Tells a flow's owner that a start of it did not happen: no run was
 * written, so neither the runs nor the notice of a run's end say it. One
 * line a day for the same sentence, kept beside the line
 * (ws_scheduled_notices), which is also what finds it again: a form that is
 * sent in a hundred times over the limit is told once. An owner who chose to
 * be told nothing (ws_flow_tell_choices()) is told nothing.
 *
 * @param array      $flow  ws_flows row
 * @param array|null $graph its live version's graph
 * @param string     $text  the sentence, naming the flow
 * @return int the inbox line, 0 when none was written
 */
function ws_flow_start_missed($flow, $graph, $text)
{
    $owner_id = (int) ($flow['owner_id'] ?? 0);

    // Of the Site keeper's flow those who answer for it hear.
    if (pg_user_id_is_keeper($owner_id)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
        $told = 0;

        foreach (ws_site_keeper_told() as $user_id) {
            $told = max($told, ws_flow_start_missed(array('owner_id' => $user_id) + $flow, $graph, $text));
        }

        return $told;
    }

    if (($owner_id <= 0) || (is_array($graph) && (ws_flow_tell_of($graph) === 'never')) || !ws_scheduled_chains_ready() || !ws_is_team_member($owner_id)) {
        return 0;
    }

    $text = mb_substr((string) $text, 0, 1000);

    if (db_value("SELECT i.id FROM ws_inbox i INNER JOIN ws_scheduled_notices n ON n.inbox_id = i.id
        WHERE i.user_id = '" . $owner_id . "' AND i.kind = 'flow_finished' AND i.created_at > '" . (time() - WS_FLOW_MISSED_QUIET) . "'
        AND n.action_id = 0 AND n.text = '" . e($text) . "' LIMIT 1")) {
        return 0;
    }

    $inbox_id = ws_notify($owner_id, 'flow_finished', array('channel_id' => 0, 'message_id' => 0, 'actor_id' => 0, 'separate' => true));

    if ($inbox_id > 0) {
        db("REPLACE INTO ws_scheduled_notices (inbox_id, action_id, text, created_at)
            VALUES ('" . (int) $inbox_id . "', 0, '" . e($text) . "', '" . time() . "')");
    }

    return $inbox_id;
}

/**
 * What the start box of a run its anchor started says: another action's
 * chain names that action, a run by hand says so, the rest the kind of box.
 * Pure.
 *
 * @param string $kind the start box's kind
 * @param array  $fill what ws_scheduled_execute() hands its step, and by_hand
 * @return string
 */
function ws_flow_anchor_start_said($kind, $fill)
{
    if ((string) ($fill['source'] ?? '') !== '') {
        return lang(array('string' => 'Started by {var:1}.', 'vars' => '“' . $fill['source'] . '”'));
    }

    if (!empty($fill['by_hand']) || !isset(ws_flow_anchor_kinds()[$kind])) {
        return lang('Started by hand.');
    }

    return lang(array('string' => 'Started on its own: {var:1}.', 'vars' => ws_flow_anchor_kinds()[$kind]['label']));
}

/**
 * Why a flow may not be run now by hand, '' when it may: only whoever may
 * change it, only a live flow whose live version starts at a time (a
 * schedule box; the starts by an event, a join, a row, a mention, a web
 * address or customers who stopped ordering wait for what they wait for),
 * and only while its anchor still runs (active or failed): a paused flow's
 * anchor is paused, and a flow that starts once and ran has none left.
 * Pure.
 *
 * @param string $access        ws_flow_access()
 * @param array  $flow          ws_flows row: status, version_id
 * @param string $trigger_kind  the kind of its live version's start box, '' for none
 * @param string $anchor_status its anchor's status, '' for no anchor
 * @return string '' | access | not_live | not_time | over
 */
function ws_flow_run_now_refusal($access, $flow, $trigger_kind, $anchor_status)
{
    if ((string) $access !== 'edit') {
        return 'access';
    }

    if (((string) ($flow['status'] ?? '') !== 'live') || ((int) ($flow['version_id'] ?? 0) <= 0)) {
        return 'not_live';
    }

    if ((string) $trigger_kind !== 'schedule') {
        return 'not_time';
    }

    return in_array((string) $anchor_status, array('active', 'failed'), true) ? '' : 'over';
}

/**
 * The start box of a flow's live version and the status of its anchor, as
 * ws_flow_run_now_refusal() reads them.
 *
 * @param array $flow ws_flows row
 * @return array trigger_kind ('' for none), anchor (decoded, null for none)
 */
function ws_flow_run_now_facts($flow)
{
    $version = ((int) ($flow['version_id'] ?? 0) > 0) ? ws_flow_version($flow['version_id']) : null;
    $trigger = is_array($version) ? ws_flow_trigger_node(ws_flow_graph_of($version)) : null;

    return array(
        'trigger_kind' => $trigger ? (string) $trigger['kind'] : '',
        'anchor'       => ws_flow_anchor((int) ($flow['id'] ?? 0)),
    );
}

/**
 * Whether the canvas offers Run now on a flow: asked only of a live flow
 * that starts at a time and that the person may change, so no other flow
 * costs a read.
 *
 * @param array  $flow  ws_flow_for()
 * @param string $start how its live version starts (ws_flow_start_kind())
 * @return bool
 */
function ws_flow_run_now_offered($flow, $start)
{
    if (((string) $start !== 'time') || ((string) ($flow['access'] ?? '') !== 'edit') || ((string) ($flow['status'] ?? '') !== 'live')) {
        return false;
    }

    $facts = ws_flow_run_now_facts($flow);

    return ws_flow_run_now_refusal($flow['access'], $flow, $facts['trigger_kind'], $facts['anchor'] ? (string) $facts['anchor']['status'] : '') === '';
}

/**
 * The checks of Run now, made before the anchor runs: a token of the right
 * shape (one that started a run already answers that run as existing), a
 * flow the person may change, live, starting at a time, its anchor still
 * waiting.
 *
 * @param array      $viewer
 * @param array|null $flow
 * @param array      $data token (optional)
 * @return array ok, error, status, field, existing (run id, 0 for none), anchor
 */
function ws_flow_run_now_check($viewer, $flow, $data = array())
{
    $refuse = function ($error, $status = 409, $field = '') {
        return array('ok' => false, 'error' => $error, 'status' => $status, 'field' => $field, 'existing' => 0, 'anchor' => null);
    };

    if (!ws_flows_ready()) {
        return $refuse(lang('The database has to be updated first.'), 503);
    }

    $token = $data['token'] ?? '';

    if (($token !== '') && ($token !== null) && !ws_flow_start_token_valid($token)) {
        return $refuse(lang(array('string' => 'The token of a run is 1-{var:1} letters, digits and . _ : - characters.', 'vars' => WS_FLOW_TOKEN_MAX)), 422, 'token');
    }

    $retried = ws_flow_run_for_token($viewer, is_array($flow) ? (int) $flow['id'] : 0, $token);

    if ($retried) {
        return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'existing' => (int) $retried['id'], 'anchor' => null);
    }

    $access = ws_flow_access($viewer, $flow);

    if ($access === '') {
        return $refuse(lang('That flow could not be found.'), 404);
    }

    $facts = ws_flow_run_now_facts($flow);
    $anchor = $facts['anchor'];

    switch (ws_flow_run_now_refusal($access, $flow, $facts['trigger_kind'], $anchor ? (string) $anchor['status'] : '')) {
        case 'access':
            return $refuse(lang('Only whoever may change this flow can run it now.'), 403);

        case 'not_live':
            return $refuse(lang('Only a published flow that is live can be run.'));

        case 'not_time':
            return $refuse(lang('Only a flow that starts at a time can be run now.'));

        case 'over':
            return $refuse(lang('It is running already, or it cannot run any more.'));
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'existing' => 0, 'anchor' => $anchor);
}

/**
 * Runs a flow that starts at a time now, by hand: Run now on its canvas.
 * It goes through the flow's anchor as on its time, the way a converted
 * action's Run now does (ws_scheduled_execute() by hand): the run is the
 * owner's, its start box says it was started by hand, and the anchor goes
 * on as after a run on its time (one that repeats keeps its next time, one
 * that starts once has had its run). The client's token becomes the run's
 * start key, so the same token sent again (a second click, an answer that
 * was lost) answers the run the first one started, while the person reads
 * it.
 *
 * @param array      $viewer
 * @param array|null $flow
 * @param array      $data token (optional, ws_flow_start_token_valid())
 * @return array ok, error, status, field, run_id, started
 */
function ws_flow_run_now($viewer, $flow, $data = array())
{
    $refuse = function ($error, $status = 409, $field = '') {
        return array('ok' => false, 'error' => $error, 'status' => $status, 'field' => $field, 'run_id' => 0, 'started' => false);
    };
    $answer = function ($run_id, $started) {
        return array('ok' => true, 'error' => '', 'status' => $started ? 201 : 200, 'field' => '', 'run_id' => (int) $run_id, 'started' => (bool) $started);
    };

    $checked = ws_flow_run_now_check($viewer, $flow, $data);

    if (!$checked['ok']) {
        return $refuse($checked['error'], $checked['status'], $checked['field']);
    }

    if ($checked['existing'] > 0) {
        return $answer($checked['existing'], false);
    }

    $token = $data['token'] ?? '';
    $flow_id = (int) $flow['id'];
    $anchor = $checked['anchor'];

    // A start sent without a token gets a key of its own.
    if (!ws_flow_start_token_valid($token)) {
        $token = 'now.' . bin2hex(random_bytes(16));
    }

    $ran = ws_request_carry(function () use ($anchor, $token, $viewer) {
        return ws_scheduled_execute($anchor['id'], true, array('start_key' => ws_flow_start_key($token), 'by_user' => (int) $viewer['id']));
    });
    $run = ws_flow_run_for_token($viewer, $flow_id, $token);

    // Not run: another request holds the anchor (the same token's run is
    // then answered once it is there), or its rules did not hold or the
    // flow could not start, said by the anchor's run.
    if ($run) {
        return $answer($run['id'], $ran !== '');
    }

    if ($ran === '') {
        return $refuse(lang('It is running already, or it cannot run any more.'));
    }

    $kept = db_item("SELECT detail FROM ws_scheduled_runs WHERE action_id = '" . (int) $anchor['id'] . "' AND by_hand = 1 ORDER BY id DESC LIMIT 1");
    $said = is_array($kept) ? ws_scheduled_runs_said($viewer, $anchor, array($kept))[0] : '';

    return $refuse(($said !== '') ? $said : lang('The run could not be started.'));
}

/**
 * How a run's end is written back to the converted action that started it.
 * Pure.
 *
 * @param string $state done | failed | cancelled | left
 * @return string done | failed | skipped, '' for a run still open
 */
function ws_flow_anchor_run_status($state)
{
    $map = array('done' => 'done', 'failed' => 'failed', 'cancelled' => 'skipped', 'left' => 'skipped');

    return $map[(string) $state] ?? '';
}

/**
 * Why a run of a converted action counts as skipped: the sentence of a
 * condition box (one of the action's conditions) that left on no, '' when
 * every condition held. Pure.
 *
 * @param array|null $graph the run's graph
 * @param array[]    $steps ws_flow_run_steps()
 * @return string
 */
function ws_flow_anchor_skip_reason($graph, $steps)
{
    $conditions = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if ((string) ($node['kind'] ?? '') === 'condition') {
            $conditions[(string) $node['id']] = true;
        }
    }

    foreach ((array) $steps as $step) {
        if (isset($conditions[(string) $step['node_id']]) && ((string) $step['status'] === 'done') && ((string) $step['outcome'] === 'no')) {
            $text = ws_flow_result_text((string) ($step['result'] ?? ''));

            return ($text !== '') ? $text : lang('A condition did not hold.');
        }
    }

    return '';
}

/**
 * Writes the end of a run a converted action started back to that action's
 * run (its context's anchor_id and sched_run): the outcome, a line naming
 * the run, the moment; a single action whose run failed reads failed. Then
 * the action's news, as a scheduled action's run gives it: the line under
 * its card, its creator's inbox when it newly failed, the Site Log
 * (ws_scheduled_report()). Called once, by the request whose UPDATE ended
 * the run; a hidden anchor's run writes nothing back.
 *
 * @param array  $run   ws_flow_runs row
 * @param string $state done | failed | cancelled
 */
function ws_flow_anchor_run_ended($run, $state)
{
    $context = ws_flow_run_context($run);
    $anchor_id = (int) ($context['anchor_id'] ?? 0);
    $sched_run = (int) ($context['sched_run'] ?? 0);
    $status = ws_flow_anchor_run_status($state);

    if (($anchor_id <= 0) || ($sched_run <= 0) || ($status === '') || !ws_scheduled_anchor_ready()) {
        return;
    }

    $row = ws_scheduled($anchor_id);
    $kept = db_item("SELECT id, detail, by_hand FROM ws_scheduled_runs WHERE id = '" . $sched_run . "' AND action_id = '" . $anchor_id . "'");

    if (!$row || !ws_scheduled_anchor_converted($row) || !is_array($kept)) {
        return;
    }

    // A condition that did not hold skipped the action, as its rules did
    // before it was converted, with the reason.
    $skipped = ($status === 'done') ? ws_flow_anchor_skip_reason(ws_flow_run_graph($run), ws_flow_run_steps($run['id'])) : '';

    if ($skipped !== '') {
        $status = 'skipped';
    }

    $said = array(
        'done'      => 'flow run {var:1} finished',
        'failed'    => 'flow run {var:1} failed',
        'cancelled' => 'flow run {var:1} was cancelled',
        'left'      => 'flow run {var:1} left the flow',
    );
    $steps = json_decode((string) $kept['detail'], true);
    $steps = is_array($steps) ? $steps : array();
    $steps[] = array('step' => 'flow', 'ok' => $status === 'done', 'text' => lang(array('string' => $said[$state], 'vars' => (int) $run['id'])));

    if ($skipped !== '') {
        $steps[] = array('step' => 'rules', 'ok' => false, 'text' => $skipped);
    }

    db("UPDATE ws_scheduled_runs SET status = '" . e($status) . "', finished_at = '" . time() . "',
            detail = '" . e(json_encode($steps, JSON_UNESCAPED_UNICODE)) . "'
        WHERE id = '" . $sched_run . "'");

    if ($status === 'failed') {
        db("UPDATE ws_scheduled_actions SET status = 'failed' WHERE id = '" . $anchor_id . "' AND status = 'done'");
    }

    ws_scheduled_report($row, $status, $steps, ws_scheduled_run_news($row, $sched_run, $status, !empty($kept['by_hand'])));
}
