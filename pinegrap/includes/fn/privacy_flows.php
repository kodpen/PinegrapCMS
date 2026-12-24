<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The runs of flows about a person who is erased (pg_privacy_erase()). A run
 * keeps the person's name and what the event that started it carried in its
 * context, and the values its boxes read in their results; one that waits
 * goes on weeks later and writes the name anew. The erasure cancels the runs
 * still going, empties the names and values of every run about the person,
 * and deletes the starts and events about them that no run has taken yet.
 * The run stays, with its flow, its boxes and how it ended.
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
 * Does what an event carried, or the customer a run was started for, name
 * the person: one of their contacts, orders or submissions as the record it
 * is about, a contact id under its own name, a contact linked in a table
 * row's cell, or one of their addresses as a value. Pure.
 *
 * @param string $event   '' for no event
 * @param array  $payload
 * @param array  $scope   pg_privacy_erase_scope(): contact_ids, order_ids, form_ids, plain_emails
 * @param array  $record  the event's record: type, id (ws_events_record_of())
 * @return bool
 */
function pg_privacy_flow_names_person($event, array $payload, array $scope, array $record = array('', 0))
{
    $lists = array('contact' => 'contact_ids', 'order' => 'order_ids', 'form' => 'form_ids');
    $holds = function ($list, $id) use ($scope) {
        return ((int) $id > 0) && in_array((int) $id, array_map('intval', (array) ($scope[$list] ?? array())), true);
    };

    if (isset($lists[(string) $record[0]]) && $holds($lists[(string) $record[0]], $record[1])) {
        return true;
    }

    if (isset($lists[(string) ($payload['record_type'] ?? '')]) && $holds($lists[(string) $payload['record_type']], $payload['record_id'] ?? 0)) {
        return true;
    }

    $emails = array_map('mb_strtolower', array_map('strval', (array) ($scope['plain_emails'] ?? array())));
    $keys = array('contact_id' => 'contact_ids', 'customer_id' => 'contact_ids', 'order_id' => 'order_ids');
    $found = false;

    array_walk_recursive($payload, function ($value, $key) use ($holds, $keys, $emails, &$found) {
        if ((is_int($value) || (is_string($value) && ctype_digit($value))) && isset($keys[(string) $key]) && $holds($keys[(string) $key], $value)) {
            $found = true;
        } elseif (is_string($value) && ($value !== '') && in_array(mb_strtolower(trim($value)), $emails, true)) {
            $found = true;
        }
    });

    foreach ((array) ($payload['cells'] ?? array()) as $cell) {
        if (is_array($cell) && isset($lists[(string) ($cell['kind'] ?? '')]) && $holds($lists[(string) $cell['kind']], $cell['id'] ?? 0)) {
            $found = true;
        }
    }

    return $found;
}

/**
 * What a run of an erased person keeps of its context: which flow and box it
 * began with, the channel it is read through and what ties it to the runs
 * and starts around it. The person's name, the event and its values go.
 * erased says so to whoever would try the run again
 * (ws_flow_step_mend_check()). Pure.
 *
 * @param array $context
 * @return array
 */
function pg_privacy_flow_context_emptied(array $context)
{
    return array_intersect_key($context, array_flip(array('trigger', 'node', 'channel_id', 'flow_name', 'sched_run', 'anchor_id', 'chain_root'))) + array('erased' => true);
}

/**
 * The runs, starts and events about the person, added to an erasure's scope:
 * flow_run_ids (every run), flow_open_ids (those still going), flow_start_ids
 * (queued starts) and flow_event_ids (events kept for flows). A run another
 * run of theirs started is theirs too: it carries what that run handed on.
 *
 * @param array $scope pg_privacy_erase_scope()
 * @return array the scope
 */
function pg_privacy_flow_scope(array $scope)
{
    $scope += array('flow_run_ids' => array(), 'flow_open_ids' => array(), 'flow_start_ids' => array(), 'flow_event_ids' => array());

    if (!pg_schema_has('ws_flow_run_steps')) {
        return $scope;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $subjects = array('contact' => 'contact_ids', 'order' => 'order_ids', 'form' => 'form_ids');
    $names = function ($event, $payload) use ($scope) {
        return is_array($payload) && !empty($payload) && pg_privacy_flow_names_person((string) $event, $payload, $scope, ws_events_record_of((string) $event, $payload));
    };
    // A row at a time from a cursor: a site keeps a month of runs, each with
    // what its event carried.
    $each = function ($sql, $use) {
        $last = 0;

        do {
            $rows = (array) db_items(str_replace('{after}', (string) $last, $sql) . ' ORDER BY id LIMIT 500');

            foreach ($rows as $row) {
                $last = (int) $row['id'];
                $use($row);
            }
        } while (count($rows) === 500);
    };
    $runs = array();
    $children = array();

    $each("SELECT id, status, subject_type, subject_id, context, start_key FROM ws_flow_runs WHERE id > {after}", function ($row) use (&$runs, &$children, $subjects, $scope, $names) {
        $context = json_decode((string) $row['context'], true);
        $context = is_array($context) ? $context : array();
        $list = $subjects[(string) $row['subject_type']] ?? '';
        $open = in_array((string) $row['status'], array('running', 'waiting'), true);

        // Started by a box of another run (ws_flow_chain_key()).
        if (preg_match('/^flow:(\d+)-/', (string) $row['start_key'], $match)) {
            $children[(int) $match[1]][(int) $row['id']] = $open;
        }

        if ((($list !== '') && in_array((int) $row['subject_id'], array_map('intval', (array) $scope[$list]), true))
            || $names('', $context['customer'] ?? null) || $names($context['event'] ?? '', $context['event_payload'] ?? null)) {
            $runs[(int) $row['id']] = $open;
        }
    });

    for ($look = array_keys($runs); !empty($look);) {
        foreach ($children[(int) array_pop($look)] ?? array() as $id => $open) {
            if (!isset($runs[$id])) {
                $runs[$id] = $open;
                $look[] = $id;
            }
        }
    }

    $scope['flow_run_ids'] = array_keys($runs);
    $scope['flow_open_ids'] = array_keys(array_filter($runs));

    if (pg_schema_has('ws_scheduled_queue', 'context')) {
        $each("SELECT id, context FROM ws_scheduled_queue WHERE id > {after} AND context LIKE '%\"payload\"%'", function ($row) use (&$scope, $names) {
            $context = json_decode((string) $row['context'], true);

            if (is_array($context) && $names($context['event'] ?? '', $context['payload'] ?? null)) {
                $scope['flow_start_ids'][] = (int) $row['id'];
            }
        });
    }

    if (pg_schema_has('ws_events_in', 'payload')) {
        $each("SELECT id, event, payload FROM ws_events_in WHERE id > {after}", function ($row) use (&$scope, $names) {
            if ($names($row['event'], json_decode((string) $row['payload'], true))) {
                $scope['flow_event_ids'][] = (int) $row['id'];
            }
        });
    }

    return $scope;
}

/**
 * The person's runs still going are cancelled, as a deleted flow's are: the
 * tasks and approval requests they opened stay for people to settle.
 */
function _pg_privacy_erase_apply_ws_flow_runs_open($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    ws_flow_runs_cancel_ids($scope['flow_open_ids'], lang('Cancelled: the person this run was about was erased.'));
}

/**
 * Every run about the person loses who it was about, what its event carried
 * and the values its boxes read; the bell's lines about it lose their
 * sentence, which may have named them.
 */
function _pg_privacy_erase_apply_ws_flow_runs($where, array $fields, array $scope, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    foreach (array_chunk(array_map('intval', $scope['flow_run_ids']), 200) as $ids) {
        $in = implode(',', $ids);

        foreach ((array) db_items("SELECT id, context FROM ws_flow_runs WHERE id IN (" . $in . ")") as $run) {
            $kept = pg_privacy_flow_context_emptied(ws_flow_run_context($run));

            db("UPDATE ws_flow_runs SET subject_type = '', subject_id = 0, context = '" . e((string) json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "'
                WHERE id = '" . (int) $run['id'] . "'");
        }

        db("UPDATE ws_flow_run_steps SET result = '" . e(ws_flow_result_pack(lang('Emptied: the person this run was about was erased.'))) . "'
            WHERE run_id IN (" . $in . ") AND result IS NOT NULL AND result <> ''");

        if (ws_scheduled_chains_ready()) {
            db("UPDATE ws_scheduled_notices SET text = '" . e(lang('The person this run was about was erased.')) . "'
                WHERE action_id IN (" . $in . ") AND inbox_id IN (SELECT id FROM ws_inbox WHERE kind = 'flow_finished')");
        }
    }
}
