<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the hourly rates of an invoice draft made from a channel's
 * time: one for everybody, or a person's own beside it, and the lines they
 * make. The rates belong to that draft alone and are kept nowhere else.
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

/**
 * The rates typed on the draft form. An empty box of a person takes the rate
 * for everybody, which may itself stay empty only beside a person's own.
 *
 * @param string $typed    the rate for everybody
 * @param mixed  $people   user id => typed rate
 * @param string $currency the draft's currency
 * @return array ok, error, field, rates (default, people: user id => minor units)
 */
function ws_task_time_rates_read($typed, $people, $currency)
{
    $rates = array('default' => 0, 'people' => array());
    $refused = function ($error, $field) use ($rates) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'rates' => $rates);
    };
    $boxes = array('rate' => trim((string) $typed));

    foreach (is_array($people) ? $people : array() as $user_id => $rate) {
        if (((int) $user_id > 0) && is_scalar($rate) && (trim((string) $rate) !== '')) {
            $boxes['rates[' . (int) $user_id . ']'] = trim((string) $rate);
            $rates['people'][(int) $user_id] = erp_kurus((string) $rate);
        }
    }

    $rates['default'] = erp_kurus($boxes['rate']);

    foreach ($boxes as $field => $box) {
        $left_empty = ($field === 'rate') && ($box === '') && !empty($rates['people']);

        if (!$left_empty && (erp_kurus($box) <= 0)) {
            return $refused(lang('Write the hourly rate.'), $field);
        }

        if (($refusal = erp_price_decimals_refusal(lang('Hourly rate'), $box, $currency)) !== '') {
            return $refused($refusal, $field);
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
        if (($rates['people'][(int) $row['user_id']] ?? $rates['default']) <= 0) {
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
 * The people whose time a draft of these days would bill, for its form.
 *
 * @param array  $channel ws_task_time_can_invoice() was asked
 * @param string $from    as typed
 * @param string $to      as typed
 * @return array list of id, name, label (their time); empty for a day that is none
 */
function ws_task_time_invoice_people($channel, $from, $to)
{
    $from = ws_date_or_null($from);
    $to = ws_date_or_null($to);

    if (($from === false) || ($to === false)) {
        return array();
    }

    $rows = (array) db_items("SELECT tt.user_id, SUM(tt.minutes) AS minutes " . ws_task_time_unbilled_sql($channel['id'], $from ?: '0000-00-00', $to ?: date('Y-m-d')) . "
        GROUP BY tt.user_id ORDER BY minutes DESC, tt.user_id");
    $people = ws_people(array_column($rows, 'user_id'));
    $out = array();

    foreach ($rows as $row) {
        $out[] = array(
            'id'    => (int) $row['user_id'],
            'name'  => (string) ($people[(int) $row['user_id']]['name'] ?? ''),
            'label' => ws_task_time_label($row['minutes']),
        );
    }

    return $out;
}
