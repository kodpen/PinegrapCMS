<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a customer may ask back of a product without the right of withdrawal
 * (products.withdrawal_exempt, includes/fn/withdrawals.php). The mark closes a
 * change of mind, never a fault: such a line is returned with the reasons that
 * are the shop's fault alone, until the same last day as every other line.
 * My Account's order pages, the storefront API and the API's customer rules
 * ask here. Staff take any return.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');

/**
 * Whether a customer may name a line with a reason. Pure.
 *
 * @param array  $line   a line of pg_return_order_lines(): exempt
 * @param string $reason a code of pg_return_reasons()
 * @return bool
 */
function pg_return_exempt_allows(array $line, $reason)
{
    return ((string) ($line['exempt'] ?? '') === '') || pg_return_reason_is_fault($reason);
}

/**
 * The reasons a delivery's form offers: only those that are the shop's fault
 * where every line that can still be returned is without the right, else all
 * of them. Pure but for lang().
 *
 * @param array $lines returnable, kept_parts, exempt
 * @return array code => label
 */
function pg_return_exempt_reasons(array $lines)
{
    $open = array_filter($lines, function ($line) { return ((int) ($line['returnable'] ?? 0) > 0) || !empty($line['kept_parts']); });

    foreach ($open as $line) {
        if ((string) ($line['exempt'] ?? '') === '') {
            return pg_return_reasons();
        }
    }

    return $open ? array_filter(pg_return_reasons(), 'pg_return_reason_is_fault', ARRAY_FILTER_USE_KEY) : pg_return_reasons();
}

/**
 * What the form says beside a line without the right, '' for any other line
 * and for one with nothing left to ask back. Pure but for lang().
 *
 * @param array $line returnable, exempt
 * @return string plain text
 */
function pg_return_exempt_text(array $line)
{
    if (((string) ($line['exempt'] ?? '') === '') || ((int) ($line['returnable'] ?? 0) <= 0)) {
        return '';
    }

    return lang(array('string' => 'No right of withdrawal: {var:1}', 'vars' => array(pg_withdrawal_line_reason($line['exempt'])))) . '. ' . pg_return_exempt_fault_text();
}

/**
 * That a fault is never closed. Pure but for lang().
 *
 * @return string plain text
 */
function pg_return_exempt_fault_text()
{
    return lang('It can be returned if it arrived damaged, is faulty, is the wrong item or is not as described.');
}

/**
 * pg_return_exempt_text() as the form's markup.
 *
 * @param array  $line
 * @param string $class
 * @return string HTML
 */
function pg_return_exempt_html(array $line, $class)
{
    $text = pg_return_exempt_text($line);

    // A sentence in a table's cell: a theme may keep those on one line on a
    // phone, which would push the quantity off the screen.
    return ($text !== '') ? '<div class="' . h($class) . '" style="white-space:normal">' . h($text) . '</div>' : '';
}

/**
 * Why a customer's request cannot stand as asked: the first line it names
 * without the right, with a reason that is no fault. Pure but for lang().
 *
 * @param array  $asked  order item id => quantity, as pg_return_check_lines()
 *                       read them
 * @param array  $lines  pg_return_order_lines()
 * @param string $reason a code of pg_return_reasons()
 * @return string plain text, '' when it can stand
 */
function pg_return_exempt_refusal(array $asked, array $lines, $reason)
{
    foreach (array_keys($asked) as $id) {
        $line = $lines[$id] ?? array();

        if (!pg_return_exempt_allows($line, $reason)) {
            return pg_withdrawal_refusal('line_exempt', array((string) $line['name'], pg_withdrawal_line_reason($line['exempt']))) . ' ' . pg_return_exempt_fault_text();
        }
    }

    return '';
}
