<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the sums of a side read's list. The site adds up the amounts
 * of exactly the rows its reader was handed, from the stored hundredths and
 * the currency's code: the model never adds, and two currencies that share a
 * sign stay two sums.
 *
 * Loaded by an open side read alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');

/** The key a row carries its amounts under, from the read to ws_side_read_page(). */
define('WS_SIDE_READ_AMOUNTS', '_amounts');

/** Fields of one list whose sums are told. */
define('WS_SIDE_READ_SUMS', 12);

/**
 * Puts beside each row of a list its amounts as currency and hundredths,
 * which their written form no longer tells apart.
 *
 * @param array  $told a route's body with its amounts written
 * @param array  $body the same body in hundredths
 * @param string $kind a kind of read_site or read_module
 * @return array $told
 */
function ws_side_read_amounts_put($told, $body, $kind)
{
    if (!is_array($body['data'] ?? null) || (array_values($body['data']) !== $body['data'])) {
        return $told;
    }

    // Walked by the rule that writes them, so both agree on the currency.
    $marked = ws_ai_money_tell($body, $kind, '', function ($minor, $currency) {
        return "\x01" . (int) round((float) $minor) . '|' . $currency;
    });

    foreach ($body['data'] as $place => $row) {
        if (is_array($row) && is_array($told['data'][$place] ?? null)) {
            $told['data'][$place][WS_SIDE_READ_AMOUNTS] = ws_side_read_row_amounts($row, $marked['data'][$place], $kind);
        }
    }

    return $told;
}

/**
 * The amounts of one row, by path as ws_side_read_flat() names them. Pure.
 *
 * @param array  $row    in hundredths
 * @param array  $marked the row walked by ws_side_read_amounts_put()
 * @param string $kind
 * @return array path => array(currency, hundredths), or null: money that hundredths do not hold
 */
function ws_side_read_row_amounts($row, $marked, $kind)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_side_read_list.php');
    $base = defined('BASE_CURRENCY_CODE') ? strtoupper((string) BASE_CURRENCY_CODE) : '';
    $marked = ws_side_read_flat($marked);
    $out = array();

    foreach (ws_side_read_flat($row) as $path => $value) {
        if (!is_int($value) && !is_float($value)) {
            continue;
        }

        if (preg_match('/^\x01(-?\d+)\|(.*)$/D', is_string($marked[$path] ?? null) ? $marked[$path] : '', $part)) {
            $out[$path] = array(($part[2] !== '') ? strtoupper($part[2]) : $base, (int) $part[1]);
        } elseif (ws_ai_money_is($kind, (string) preg_replace('/^.*\./', '', (string) $path))) {
            $out[$path] = null;
        }
    }

    return $out;
}

/**
 * The sums with one more row. An order's refund counts up to its total, as
 * under the total of the Orders list (pg_customer_value_order_refunded_sql()).
 * Pure.
 *
 * @param array  $sums    path => sum: currency => status => array(hundredths, rows); refunded: currency => hundredths; not: true
 * @param array  $amounts ws_side_read_row_amounts()
 * @param string $status  the row's own, '' for none
 * @return array
 */
function ws_side_read_sums_add($sums, $amounts, $status)
{
    foreach ($amounts as $path => $amount) {
        $sums += array($path => array('sum' => array(), 'refunded' => array()));

        if ($amount === null) {
            $sums[$path]['not'] = true;
            continue;
        }

        list($currency, $minor) = $amount;
        $had = $sums[$path]['sum'][$currency][$status] ?? array(0, 0);
        $sums[$path]['sum'][$currency][$status] = array($had[0] + $minor, $had[1] + 1);

        if (($path === 'totals.total') && isset($amounts['refunded_amount'])) {
            $sums[$path]['refunded'][$currency] = ($sums[$path]['refunded'][$currency] ?? 0) + max(0, min($minor, $amounts['refunded_amount'][1]));
        }
    }

    return $sums;
}

/**
 * The sums of the lists gone through, in the site's words. Pure but for the
 * money's text.
 *
 * @param array[]  $lists $aside['lists']
 * @param callable $text  function ($minor, $currency): string
 * @return string '' when none has an amount
 */
function ws_side_read_sums_told($lists, $text = 'ws_ai_money_text')
{
    $told = $before = array();

    foreach ($lists as $list) {
        $fields = array_slice(array_intersect_key((array) ($list['sums'] ?? array()), array_flip((array) ($list['sum_of'] ?? array()))), 0, WS_SIDE_READ_SUMS, true);
        $rows = ($list['key'] ?? '') . '|' . ($list['from'] ?? 0);
        $texts = $not = array();

        // The same sum of the same rows, read again in a second pass, is said once.
        $fields = array_filter($fields, function ($field, $path) use ($before, $rows) {
            return !isset($before[$rows][$path]) || ($before[$rows][$path] !== $field);
        }, ARRAY_FILTER_USE_BOTH);
        $before[$rows] = $fields + ($before[$rows] ?? array());

        foreach ($fields as $path => $field) {
            if (!empty($field['not'])) {
                $not[] = $path;
                continue;
            }

            foreach ($field['sum'] as $currency => $by) {
                $texts[] = $path . ' ' . ws_side_read_sum_told((string) $currency, $by, (int) ($field['refunded'][$currency] ?? 0), count($field['sum']) > 1, $text);
            }
        }

        if ($texts || $not) {
            $told[] = ($texts ? 'Added up by the site over the ' . str_replace('_', ' ', (string) $list['kind']) . ' looked at: ' . implode('; ', $texts) . '.' : '')
                . ($not ? ' No sum of ' . implode(', ', $not) . ': an amount in it is finer than the currency\'s smallest unit.' : '')
                . (($texts && empty($list['whole'])) ? ' The sum covers these rows alone, not the whole list.' : '');
        }
    }

    return $told ? trim(implode(' ', $told)) . ' Give a sum as it stands, with how many rows it covers and which, and never put two currencies together.' : '';
}

/**
 * One currency's sum of a field: over how many rows, by their status where
 * they have several, and what of it was refunded. Pure but for the money's
 * text.
 *
 * @param string $currency
 * @param array  $by       status => array(hundredths, rows)
 * @param int      $refunded
 * @param bool     $named    whether the code is written, as another currency stands beside
 * @param callable $text
 * @return string
 */
function ws_side_read_sum_told($currency, $by, $refunded, $named, $text)
{
    $sum = array_sum(array_column($by, 0));
    $rows = array_sum(array_column($by, 1));
    $parts = array();

    foreach ((count($by) > 1) ? $by : array() as $status => $of) {
        $parts[] = (((string) $status !== '') ? $status : 'no status') . ' ' . call_user_func($text, $of[0], $currency) . ' in ' . $of[1];
    }

    $written = (string) call_user_func($text, $sum, $currency);

    return $written . (($named && (strpos($written, $currency) === false)) ? ' (' . $currency . ')' : '') . ' in ' . $rows . ' rows'
        . (($rows > 1) ? ', ' . call_user_func($text, round($sum / $rows), $currency) . ' on average' : '')
        . ($parts ? ' (' . implode(', ', $parts) . ')' : '')
        . (($refunded > 0) ? ', ' . call_user_func($text, $refunded, $currency) . ' of it was refunded, without it ' . call_user_func($text, $sum - $refunded, $currency) . ' is left' : '');
}
