<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A flow's Wait box that counts from the start or the end of a booking a box
 * before it read (Read a record) moves when the booking does. Without it a
 * booking moved to an earlier day is over before the wait for a day before
 * its old start ends, and nobody is reminded of it.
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
 * The box and the value a Wait box counts from, when that is the start or the
 * end of a booking a Read a record box read. Pure.
 *
 * @param array $graph  the run's graph
 * @param array $config the Wait box's settings
 * @return string[] the box's id, start or end; empty for any other wait
 */
function pg_booking_flow_wait_source($graph, $config)
{
    $config = ws_flow_delay_normalize($config);

    if (($config['mode'] !== 'until') || !preg_match('/^\{\{\s*node\.([\w-]+)\.(start|end)\s*\}\}$/', $config['at'], $match)) {
        return array();
    }

    $node = ws_flow_graph_node($graph, $match[1]);

    if (!$node || ((string) $node['kind'] !== 'record_get') || ((string) ($node['config']['record'] ?? '') !== 'booking')) {
        return array();
    }

    return array($match[1], $match[2]);
}

/**
 * The row a Wait box's date was read from: the box's latest pass up to the
 * wait's own. Pure.
 *
 * @param array[] $steps   ws_flow_run_steps()
 * @param string  $node_id the box that read the booking
 * @param int     $pass    the wait's pass
 * @return array|null
 */
function pg_booking_flow_wait_read_row($steps, $node_id, $pass)
{
    $found = null;

    foreach ($steps as $step) {
        if (((string) $step['node_id'] === (string) $node_id) && ((string) $step['status'] === 'done') && ((int) $step['pass'] <= (int) $pass)
            && (($found === null) || ((int) $step['pass'] > (int) $found['pass']))) {
            $found = $step;
        }
    }

    return $found;
}

/**
 * Moves one waiting Wait box to the moment its settings give for the
 * booking's new time: one that has passed ends the wait at the next look, or
 * the run where the box says so. A moment further away than a box may wait
 * leaves it as it is. What the box says of it is staff's to read, so it is
 * in the panel's language, whoever moved the booking.
 *
 * @param array  $step   ws_flow_run_steps row, waiting
 * @param array  $config the box's settings
 * @param int    $moment the booking's new start or end
 * @param int    $now
 * @return bool whether the box now waits for the new time
 */
function pg_booking_flow_wait_move($step, $config, $moment, $now)
{
    $config = ws_flow_delay_normalize($config);
    $date = ws_flow_delay_until_date($config, (string) (int) $moment, $now);

    if ($date['until'] === 0) {
        return false;
    }

    if ($date['passed'] && ($config['passed'] === 'end')) {
        ws_flow_step_settle($step, 'waiting', 'done', '', pg_staff_lang(function () {
            return lang('The moment has passed, so the run ends here.');
        }), array('waited_until' => ws_flow_time($date['until'])));

        return false;
    }

    $key = ws_flow_delay_key($date['until']);

    // The time of day can bring a new start to the same moment.
    if ($key === (string) $step['wait_key']) {
        return true;
    }

    $text = pg_staff_lang(function () use ($date) {
        return lang(array('string' => 'Waits until {var:1}.', 'vars' => pg_short_time_text($date['until'])));
    });

    // One whose wait ended since it was read has gone on.
    $written = db_q(
        "UPDATE ws_flow_run_steps SET effect = ?, wait_key = ?, wake_at = ?, result = ?
        WHERE (id = ?) AND (status = 'waiting') AND (wait_key = ?)",
        array($key, $key, (string) $date['until'], ws_flow_result_pack($text, array('waited_until' => ws_flow_time($date['until']))),
            (string) (int) $step['id'], (string) $step['wait_key']));

    return $written && ((int) mysqli_affected_rows(db::$con) === 1);
}

/**
 * Moves the waits of the open flow runs that count from a booking's start or
 * end, after the booking moved. The start and the end the reading box keeps
 * become the new ones with the wait, so the boxes after it write the time
 * that was waited for, and a box that compares the two reads finds them the
 * same.
 *
 * @param int $booking_id
 * @param int $start the booking's start now, unix time
 * @param int $end   its end now
 * @return int how many waits follow the new time
 */
function pg_booking_flow_waits_follow($booking_id, $start, $end)
{
    if (((int) $booking_id <= 0) || ((int) $start <= 0) || !pg_schema_has('ws_flow_run_steps')) {
        return 0;
    }

    // A run is kept by its person or its event, not by the booking it read:
    // the few that wait for a time (idx_wait) are asked what they read, each
    // by its run, never every box that ever ran.
    $waiting = array_map('intval', array_column((array) db_items(
        "SELECT DISTINCT run_id FROM ws_flow_run_steps
        WHERE (status = 'waiting') AND (wait_event = '') AND (wait_key LIKE 'delay:%')"), 'run_id'));

    $read = $waiting ? array_map('intval', array_column((array) db_items(
        "SELECT DISTINCT run_id FROM ws_flow_run_steps
        WHERE (run_id IN (" . implode(', ', $waiting) . ")) AND (status = 'done') AND (result LIKE '%\"record_id\":" . (int) $booking_id . ",%')"), 'run_id')) : array();

    if (!$read) {
        return 0;
    }

    $runs = (array) db_items(
        "SELECT * FROM ws_flow_runs
        WHERE (id IN (" . implode(', ', $read) . ")) AND (status IN ('running', 'waiting'))");

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $moments = array('start' => (int) $start, 'end' => (int) $end);
    // Written as the box that reads a booking writes them.
    $kept = array_intersect_key(ws_step_record_get_data('booking', array('start_at' => (int) $start, 'end_at' => (int) $end)), $moments);
    $now = time();
    $moved = 0;

    foreach ($runs as $run) {
        $graph = ws_flow_run_graph($run);
        $steps = ws_flow_run_steps($run['id']);
        $reads = array();

        foreach ($steps as $step) {
            if (((string) $step['status'] !== 'waiting') || (ws_flow_delay_key_until($step['wait_key']) <= 0)) {
                continue;
            }

            $config = (array) (ws_flow_graph_node($graph, $step['node_id'])['config'] ?? array());
            $source = pg_booking_flow_wait_source($graph, $config);
            $read = $source ? pg_booking_flow_wait_read_row($steps, $source[0], $step['pass']) : null;
            $result = $read ? json_decode((string) $read['result'], true) : null;

            if ((int) ($result['data']['record_id'] ?? 0) !== (int) $booking_id) {
                continue;
            }

            if (pg_booking_flow_wait_move($step, $config, $moments[$source[1]], $now)) {
                $reads[(int) $read['id']] = $result;
                $moved++;
            }
        }

        foreach ($reads as $id => $result) {
            db_q("UPDATE ws_flow_run_steps SET result = ? WHERE id = ?", array(ws_flow_result_pack((string) ($result['text'] ?? ''), $kept + $result['data']), (string) $id));
        }
    }

    return $moved;
}
