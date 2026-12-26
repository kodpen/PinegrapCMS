<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The orders list's actions on many selected orders (edit_orders.php).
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');

/**
 * Deletes the selected orders one by one. An order somebody else deleted
 * meanwhile is counted and passed over; the ones after it are still deleted.
 *
 * One being cancelled or restored at this moment is left as it is, and so is
 * an open order whose payment turned out to be taken.
 *
 * @param array     $order_ids
 * @param callable  $delete function ($request): array status (delete_order())
 * @param bool|null $put_stock_back false puts no order's stock back, null
 *                                  takes each order's default
 * @return array deleted, gone, busy, units (put back in stock), notes (of
 *               every order, pg_stock_put_back_notes()), payments (what the
 *               operator is told of the open orders' payments, as text)
 */
function pg_order_bulk_delete(array $order_ids, $delete, $put_stock_back = null)
{
    $out = array('deleted' => 0, 'gone' => 0, 'busy' => 0, 'units' => 0, 'notes' => array(), 'payments' => array());

    foreach ($order_ids as $order_id) {
        $response = $delete(array('order' => array('id' => (int) $order_id, 'put_stock_back' => $put_stock_back)));

        if (($response['status'] ?? '') === 'success') {
            $out['deleted']++;
            $out['units'] += (int) ($response['stock_put_back'] ?? 0);
            $out['notes'] = array_merge($out['notes'], (array) ($response['stock_put_back_notes'] ?? array()));

            if (($response['payment_note'] ?? '') !== '') {
                $out['payments'][] = (string) $response['payment_note'];
            }
        } elseif (!empty($response['paid'])) {
            $out['payments'][] = (string) ($response['message'] ?? '');
        } else {
            $out[!empty($response['busy']) ? 'busy' : 'gone']++;
        }
    }

    return $out;
}

/**
 * The sentence about selected orders that were deleted before the action
 * reached them, '' for none.
 *
 * @param int $count
 * @return string
 */
function pg_order_bulk_gone_text($count)
{
    return ((int) $count > 0)
        ? lang(array('string' => '{var:1} of the selected orders had already been deleted by somebody else.', 'vars' => array(pg_format_number($count, 0))))
        : '';
}

/**
 * What the list says about the selected orders an action left as they are:
 * how many, why, and which (by order number).
 *
 * @param string $action cancel or mark_shipped
 * @param array  $left   reason => order numbers; 'gone' orders have no
 *                       number any more and are only counted
 * @return array list of array('text' => plain text, 'error' => bool)
 */
function pg_order_bulk_left_texts($action, array $left)
{
    $texts = array();

    foreach ($left as $reason => $numbers) {
        if (!$numbers) {
            continue;
        }

        if ($reason === 'gone') {
            $texts[] = array('text' => pg_order_bulk_gone_text(count($numbers)), 'error' => false);
            continue;
        }

        $vars = array(pg_format_number(count($numbers), 0));

        switch ($reason) {
            case 'already':
                $text = lang(array('string' => '{var:1} order(s) were already cancelled and skipped', 'vars' => $vars));
                break;
            case 'cancelled':
                $text = lang(array('string' => '{var:1} order(s) were cancelled and skipped', 'vars' => $vars));
                break;
            case 'incomplete':
                $text = lang(array('string' => '{var:1} order(s) were never completed and skipped', 'vars' => $vars));
                break;
            case 'no_address':
                $text = lang(array('string' => '{var:1} order(s) have no shipping address and were skipped', 'vars' => $vars));
                break;
            case 'shipped_in_full':
                $text = lang(array('string' => '{var:1} order(s) were already shipped in full and skipped', 'vars' => $vars));
                break;
            case 'not_in':
                $text = lang(array('string' => '{var:1} order(s) wait for goods that are not in the shop yet and were skipped', 'vars' => $vars));
                break;
            case 'refunded':
                $text = lang(array('string' => '{var:1} order(s) were refunded in full before sending and skipped', 'vars' => $vars));
                break;
            case 'refunded_in_box':
                $text = lang(array('string' => '{var:1} order(s) have refunded units in a packed box and were skipped: mark them on the order', 'vars' => $vars));
                break;
            case 'proof':
                $text = lang(array('string' => '{var:1} order(s) wait for the buyer to approve a proof and were skipped', 'vars' => $vars));
                break;
            case 'shipped':
                $text = ($action === 'cancel')
                    ? lang(array('string' => '{var:1} order(s) had already shipped and were skipped', 'vars' => $vars))
                    : lang(array('string' => '{var:1} order(s) already have a tracking number and were skipped', 'vars' => $vars));
                break;
            case 'changed':
                $text = lang(array('string' => '{var:1} order(s) were changed after this list was opened and were skipped: check them and mark them again', 'vars' => $vars));
                break;
            case 'busy':
                $text = lang(array('string' => '{var:1} order(s) were being saved by somebody else at that moment and were skipped', 'vars' => $vars));
                break;
            case 'money_elsewhere':
                $text = lang(array('string' => '{var:1} order(s) were not cancelled: money to be given back already pays another invoice. Cancel them one by one on their own screen, which asks you to confirm', 'vars' => $vars));
                break;
            default:
                $text = ($action === 'cancel')
                    ? lang(array('string' => '{var:1} order(s) could not be cancelled', 'vars' => $vars))
                    : lang(array('string' => '{var:1} order(s) could not be marked shipped', 'vars' => $vars));
        }

        $texts[] = array(
            'text' => $text . ': ' . pg_bulk_result_names(array_map(function ($number) {
                return '#' . $number;
            }, $numbers)),
            'error' => ($reason === 'failed'),
        );
    }

    return $texts;
}
