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
 * The run stays, with its flow, its boxes and how it ended. What another
 * person's event says of them inside a longer text is taken out of it, and
 * the event, the start or the run goes on.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_webhook_queue.php');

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
 * A kept JSON text of another person's event or run without the address and
 * the names in its words; null when nothing in it changes. Pure.
 *
 * @param string $json
 * @param array  $patterns  pg_privacy_addresses_pattern(), pg_privacy_names_pattern()
 * @param string $name      what stands there from now on
 * @param bool   $keep_own  the address its record carries of its own holder
 *                          stays (pg_privacy_waiting_own_field())
 * @return string|null
 */
function pg_privacy_flow_text_without($json, array $patterns, $name, $keep_own = false)
{
    // As objects: an empty {} must not come back as [].
    $kept = pg_privacy_waiting_replaced(json_decode((string) $json), $patterns, $name, $keep_own);
    $changed = (pg_json_encode_answer($kept) !== pg_json_encode_answer(json_decode((string) $json)));
    $new = $changed ? pg_json_encode_answer($kept) : null;

    return ($new === null) ? null : (string) $new;
}

/**
 * Did the account being erased start this run? Its start box then reads
 * "Started by ..." with the name as it was, kept in the step's result. Pure.
 *
 * @param array $row   ws_flow_runs: started_by
 * @param array $scope pg_privacy_erase_scope(): user_ids
 * @return bool
 */
function pg_privacy_flow_run_started_by(array $row, array $scope)
{
    return ((int) ($row['started_by'] ?? 0) > 0) && in_array((int) $row['started_by'], array_map('intval', (array) ($scope['user_ids'] ?? array())), true);
}

/**
 * The runs, starts and events about the person, added to an erasure's scope:
 * flow_run_ids (every run), flow_open_ids (those still going), flow_start_ids
 * (queued starts) and flow_event_ids (events kept for flows). A run another
 * run of theirs started is theirs too: it carries what that run handed on.
 * One of somebody else's record is not touched, one in doubt is counted.
 * flow_said_run_ids, flow_said_start_ids and flow_said_event_ids are other
 * people's that mention them, the runs they only started with them; what each reads from now on is in copied.
 *
 * @param array $scope pg_privacy_erase_scope()
 * @return array the scope
 */
function pg_privacy_flow_scope(array $scope)
{
    $scope += array('flow_run_ids' => array(), 'flow_open_ids' => array(), 'flow_start_ids' => array(), 'flow_event_ids' => array(),
        'flow_said_run_ids' => array(), 'flow_said_start_ids' => array(), 'flow_said_event_ids' => array());

    if (!pg_schema_has('ws_flow_run_steps')) {
        return $scope;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    $subjects = array('contact' => 'contact_ids', 'order' => 'order_ids', 'form' => 'form_ids');
    // is 2: theirs, 1: somebody else's that mentions them, 0: neither; and
    // for 1 whose words change (pg_privacy_waiting_said_emails()).
    $about = function ($event, $payload) use ($scope) {
        $verdict = null;

        if (!is_array($payload) || !pg_privacy_webhook_names_person((string) $event, $payload, $scope, false, $verdict)) {
            return array('is' => 0, 'verdict' => $verdict);
        }

        $theirs = ($verdict !== null) ? ($verdict['is'] === 'theirs') : pg_privacy_webhook_names_person((string) $event, $payload, $scope, true);

        return array('is' => $theirs ? 2 : 1, 'verdict' => $verdict);
    };
    // The events of a piece's rows, those that do not touch the person without
    // what they carry; the records of the others are read together.
    $read = function (array $carried) use ($scope) {
        $touched = array();

        foreach ($carried as $index => $events) {
            foreach ($events as $at => $one) {
                if (is_array($one[1]) && pg_privacy_webhook_touches_person((string) $one[0], $one[1], $scope)) {
                    $touched[] = $one;
                } else {
                    $carried[$index][$at][1] = null;
                }
            }
        }

        if ($touched && isset($scope['waiting'])) {
            pg_privacy_waiting_read($touched, $scope);
        }

        return $carried;
    };
    $count = function ($place, $id, $verdict) use ($scope) {
        if ($verdict !== null) {
            pg_privacy_waiting_count($place, $id, $verdict, $scope);
        }
    };
    $name = lang('Deleted customer');
    $names = pg_privacy_names_pattern((array) ($scope['names'] ?? array()));
    $without = function ($json, $is) use ($scope, $names, $name) {
        return pg_privacy_flow_text_without($json, array(pg_privacy_addresses_pattern(pg_privacy_waiting_said_emails($is, $scope)), $names), $name, $is !== '');
    };
    // A piece at a time from a cursor: a site keeps a month of runs, each with
    // what its event carried. $events gives the events a row carries.
    $each = function ($sql, $events, $use) use ($read) {
        $last = 0;

        do {
            $rows = (array) db_items(str_replace('{after}', (string) $last, $sql) . ' ORDER BY id LIMIT 500');
            $carried = $read(array_map($events, $rows));

            foreach ($rows as $index => $row) {
                $last = (int) $row['id'];
                $use($row, $carried[$index]);
            }
        } while (count($rows) === 500);
    };
    $runs = array();
    $children = array();
    $said = array();

    $each("SELECT id, status, subject_type, subject_id, context, start_key, started_by FROM ws_flow_runs WHERE id > {after}", function ($row) {
        $context = json_decode((string) $row['context'], true);

        return array(array('', $context['customer'] ?? null), array($context['event'] ?? '', $context['event_payload'] ?? null));
    }, function ($row, $events) use (&$runs, &$children, &$said, $subjects, $scope, $about, $count) {
        $list = $subjects[(string) $row['subject_type']] ?? '';
        $open = in_array((string) $row['status'], array('running', 'waiting'), true);

        // Started by a box of another run (ws_flow_chain_key()).
        if (preg_match('/^flow:(\d+)-/', (string) $row['start_key'], $match)) {
            $children[(int) $match[1]][(int) $row['id']] = $open;
        }

        $ids = ($list === 'contact_ids') ? pg_privacy_scope_contact_numbers($scope) : (array) ($scope[$list] ?? array());
        $is = array('is' => 2, 'verdict' => null);

        // The contact of a bounce was only looked up by its address.
        $bounce = isset($scope['waiting']) && (strpos((string) $events[1][0], 'mail.') === 0);

        if ($bounce || ($list === '') || !in_array((int) $row['subject_id'], array_map('intval', $ids), true)) {
            $customer = $about(...$events[0]);
            $event = $about(...$events[1]);
            $is = (($customer['is'] > $event['is']) || ($event['verdict'] === null)) ? $customer : $event;
        }

        if ($is['is'] === 2) {
            $runs[(int) $row['id']] = $open;
        } elseif (($is['is'] === 1) || pg_privacy_flow_run_started_by($row, $scope)) {
            // A run they only started stays; its start box names them.
            $said[(int) $row['id']] = $is['verdict']['is'] ?? '';
        }

        $count('ws_flow_runs', $row['id'], $is['verdict']);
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
    $scope['copied']['ws_flow_runs_said'] = array();
    $scope['copied']['ws_flow_run_steps_said'] = array();
    $touched = array();

    foreach (array_chunk(array_values(array_diff(array_keys($said), $scope['flow_run_ids'])), 200) as $ids) {
        $in = implode(',', $ids);

        foreach ((array) db_items("SELECT id, context FROM ws_flow_runs WHERE id IN (" . $in . ")") as $row) {
            $new = $without($row['context'], $said[(int) $row['id']]);

            if ($new !== null) {
                $scope['copied']['ws_flow_runs_said'][(int) $row['id']] = array('context' => $new);
                $touched[(int) $row['id']] = true;
            }
        }

        foreach ((array) db_items("SELECT id, run_id, result FROM ws_flow_run_steps WHERE run_id IN (" . $in . ") AND result IS NOT NULL AND result <> ''") as $row) {
            $new = $without($row['result'], $said[(int) $row['run_id']]);

            if ($new !== null) {
                $scope['copied']['ws_flow_run_steps_said'][(int) $row['id']] = array('result' => $new);
                $touched[(int) $row['run_id']] = true;
            }
        }
    }

    $scope['flow_said_run_ids'] = array_keys($touched);
    $scope['copied']['ws_scheduled_queue_said'] = array();
    $scope['copied']['ws_events_in_said'] = array();

    if (pg_schema_has('ws_scheduled_queue', 'context')) {
        $each("SELECT id, context FROM ws_scheduled_queue WHERE id > {after} AND context LIKE '%\"payload\"%'", function ($row) {
            $context = json_decode((string) $row['context'], true);

            return array(array($context['event'] ?? '', $context['payload'] ?? null));
        }, function ($row, $events) use (&$scope, $about, $without, $count) {
            $is = $about(...$events[0]);
            $new = ($is['is'] === 1) ? $without($row['context'], $is['verdict']['is'] ?? '') : null;
            $count('ws_scheduled_queue', $row['id'], $is['verdict']);

            if ($is['is'] === 2) {
                $scope['flow_start_ids'][] = (int) $row['id'];
            } elseif ($new !== null) {
                $scope['copied']['ws_scheduled_queue_said'][(int) $row['id']] = array('context' => $new);
            }
        });
        $scope['flow_said_start_ids'] = array_keys($scope['copied']['ws_scheduled_queue_said']);
    }

    if (pg_schema_has('ws_events_in', 'payload')) {
        $each("SELECT id, event, payload FROM ws_events_in WHERE id > {after}", function ($row) {
            return array(array($row['event'], json_decode((string) $row['payload'], true)));
        }, function ($row, $events) use (&$scope, $about, $without, $count) {
            $is = $about(...$events[0]);
            $new = ($is['is'] === 1) ? $without($row['payload'], $is['verdict']['is'] ?? '') : null;
            $count('ws_events_in', $row['id'], $is['verdict']);

            if ($is['is'] === 2) {
                $scope['flow_event_ids'][] = (int) $row['id'];
            } elseif ($new !== null) {
                $scope['copied']['ws_events_in_said'][(int) $row['id']] = array('payload' => $new);
            }
        });
        $scope['flow_said_event_ids'] = array_keys($scope['copied']['ws_events_in_said']);
    }

    pg_privacy_waiting_counted($scope);

    return $scope;
}

/**
 * The erasure's steps for another person's events, starts and runs that
 * mention the person: their words alone change.
 */
function _pg_privacy_erase_apply_ws_events_in_said($where, array $fields, array $scope, $name)
{
    pg_privacy_copied_write('ws_events_in', 'id', $scope['copied']['ws_events_in_said']);
}

function _pg_privacy_erase_apply_ws_scheduled_queue_said($where, array $fields, array $scope, $name)
{
    pg_privacy_copied_write('ws_scheduled_queue', 'id', $scope['copied']['ws_scheduled_queue_said']);
}

function _pg_privacy_erase_apply_ws_flow_runs_said($where, array $fields, array $scope, $name)
{
    pg_privacy_copied_write('ws_flow_run_steps', 'id', $scope['copied']['ws_flow_run_steps_said']);
    pg_privacy_copied_write('ws_flow_runs', 'id', $scope['copied']['ws_flow_runs_said']);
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
