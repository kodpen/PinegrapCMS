<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the hourly rates of an invoice draft made from a channel's
 * time: one for everybody, or a person's own beside it, and the lines they
 * make. The form opens with the stored rates (time_rates.php); what is typed
 * over them belongs to that draft alone.
 * Loaded by the draft form's requests, not with the module.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/time_rates.php');

/**
 * The rates typed on the draft form. An empty box of a person takes the rate
 * for everybody, which may itself stay empty only beside a person's own. A
 * rate of 0 is a rate, work that is not charged.
 *
 * @param string $typed    the rate for everybody
 * @param mixed  $people   user id => typed rate
 * @param string $currency the draft's currency
 * @return array ok, error, field, rates (default: minor units, null for an
 *               empty box; people: user id => minor units)
 */
function ws_task_time_rates_read($typed, $people, $currency)
{
    $rates = array('default' => null, 'people' => array());
    $refused = function ($error, $field) use ($rates) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'rates' => $rates);
    };
    $boxes = array('rate' => trim((string) $typed));

    foreach (is_array($people) ? $people : array() as $user_id => $rate) {
        if (((int) $user_id > 0) && is_scalar($rate) && (trim((string) $rate) !== '')) {
            $boxes['rates[' . (int) $user_id . ']'] = trim((string) $rate);
            $rates['people'][(int) $user_id] = 0;
        }
    }

    if (($boxes['rate'] === '') && empty($rates['people'])) {
        return $refused(lang('Write the hourly rate.'), 'rate');
    }

    foreach ($boxes as $field => $box) {
        $read = ws_time_rate_typed($box, $currency);

        if (!$read['ok']) {
            return $refused($read['error'], $field);
        }

        if ($field === 'rate') {
            $rates['default'] = $read['rate'];
        } else {
            $rates['people'][(int) substr($field, 6)] = $read['rate'];
        }
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'rates' => $rates);
}

/**
 * Somebody whose time is billed and who has no rate, 0 when all have one.
 * Pure.
 *
 * @param array $rows  ws_task_time rows
 * @param array $rates from ws_task_time_rates_read()
 * @return int user id
 */
function ws_task_time_rates_missing($rows, $rates)
{
    foreach ($rows as $row) {
        if (($rates['people'][(int) $row['user_id']] ?? $rates['default']) === null) {
            return (int) $row['user_id'];
        }
    }

    return 0;
}

/**
 * The lines of a draft: one a task while everybody on it has the same rate,
 * one a task and person as soon as two rates differ. Pure.
 *
 * @param array $rows  task_id, user_id, minutes, worked_on; by task
 * @param array $rates from ws_task_time_rates_read()
 * @return array list of task_id, user_id (0 for everybody), minutes, rate, first, last
 */
function ws_task_time_bill_lines($rows, $rates)
{
    $rate_of = array();

    foreach ($rows as $row) {
        $rate_of[(int) $row['user_id']] = (int) ($rates['people'][(int) $row['user_id']] ?? $rates['default']);
    }

    $by_person = (count(array_unique($rate_of)) > 1);
    $lines = array();

    foreach ($rows as $row) {
        $task_id = (int) $row['task_id'];
        $user_id = $by_person ? (int) $row['user_id'] : 0;
        $day = (string) $row['worked_on'];
        $line = $lines[$task_id][$user_id] ?? array(
            'task_id' => $task_id, 'user_id' => $user_id, 'minutes' => 0,
            'rate' => $rate_of[(int) $row['user_id']], 'first' => $day, 'last' => $day,
        );

        $line['minutes'] += (int) $row['minutes'];
        $line['first'] = min($line['first'], $day);
        $line['last'] = max($line['last'], $day);
        $lines[$task_id][$user_id] = $line;
    }

    return empty($lines) ? array() : array_merge(...array_map('array_values', array_values($lines)));
}

/**
 * The rates of a draft with those of people the form did not show: somebody
 * whose time was written after it was opened is billed at the rate stored
 * for them, and at the one for everybody where they have none. Pure.
 *
 * @param array $rates  from ws_task_time_rates_read()
 * @param array $shown  user ids the form had a box for; none for a form that named nobody
 * @param array $stored ws_time_rates_for()
 * @return array rates
 */
function ws_task_time_rates_unshown($rates, $shown, $stored)
{
    foreach ($shown ? $stored : array() as $user_id => $pick) {
        if (!in_array((int) $user_id, array_map('intval', $shown), true) && in_array($pick['from'] ?? '', array('channel_person', 'account_person', 'person'), true)) {
            $rates['people'][(int) $user_id] = $pick['rate'];
        }
    }

    return $rates;
}

/**
 * What the draft form's rate boxes open with. Everybody's box holds the rate
 * for everyone, a person's box only a rate of their own; with one person
 * alone the one box holds theirs. Pure but for lang().
 *
 * @param int[]  $user_ids whose time the days hold
 * @param array  $stored   ws_time_rates_for(), 0 with them
 * @param string $currency
 * @return array user id (0 for everybody's box) => rate (as a box holds it), from (where it came from, in words)
 */
function ws_task_time_rate_boxes($user_ids, $stored, $currency)
{
    $boxes = array();
    $alone = (count($user_ids) === 1) ? (int) reset($user_ids) : 0;

    foreach (array_merge(array(0), $user_ids) as $user_id) {
        $pick = $stored[($user_id === 0) ? $alone : (int) $user_id] ?? null;

        if (($user_id !== 0) && in_array($pick['from'] ?? '', array('channel', 'account'), true)) {
            $pick = null;
        }

        $boxes[(int) $user_id] = array(
            'rate' => ($pick === null) ? '' : erp_money_input($pick['rate'], $currency),
            'from' => ($pick === null) ? '' : ws_time_rate_source($pick['from']),
        );
    }

    return $boxes;
}

/**
 * The people whose time a draft of these days would bill, for its form,
 * with the rates its boxes open with. The caller asked whether the reader
 * may make the draft; who may, reads the rates (ws_time_rates_may()).
 *
 * @param array  $channel ws_task_time_can_invoice() was asked
 * @param string $from    as typed
 * @param string $to      as typed
 * @return array people (id, name, label (their time), rate, from; none for
 *               a day that is none), everyone (rate, from)
 */
function ws_task_time_invoice_people($channel, $from, $to)
{
    if (!function_exists('erp_money_input')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    }

    $from = ws_date_or_null($from);
    $to = ws_date_or_null($to);

    if (($from === false) || ($to === false)) {
        return array('people' => array(), 'everyone' => array('rate' => '', 'from' => ''));
    }

    $rows = (array) db_items("SELECT tt.user_id, SUM(tt.minutes) AS minutes " . ws_task_time_unbilled_sql($channel['id'], $from ?: '0000-00-00', $to ?: date('Y-m-d')) . "
        GROUP BY tt.user_id ORDER BY minutes DESC, tt.user_id");
    $user_ids = array_map('intval', array_column($rows, 'user_id'));
    $people = ws_people($user_ids);
    $currency = erp_base_currency();
    $boxes = ws_task_time_rate_boxes($user_ids, ws_time_rates_for(array_merge(array(0), $user_ids), ws_channel_customer_of($channel)[1], $channel['id'], $currency), $currency);
    $out = array('people' => array(), 'everyone' => $boxes[0]);

    foreach ($rows as $row) {
        $out['people'][] = array(
            'id'    => (int) $row['user_id'],
            'name'  => (string) ($people[(int) $row['user_id']]['name'] ?? ''),
            'label' => ws_task_time_label($row['minutes']),
        ) + $boxes[(int) $row['user_id']];
    }

    return $out;
}
