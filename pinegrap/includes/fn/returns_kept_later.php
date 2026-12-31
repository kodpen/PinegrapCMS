<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A kept part of a returned set that comes back later. The buyer returned a
 * set and kept some of its parts, whose share was taken off the refund; until
 * the return period ends those parts can come back as a return of their own.
 *
 * Such a return is an order_returns row like any other. Its order_return_items
 * row for the set has a quantity of 0, since the set itself is back already,
 * and its order_return_item_parts rows say which parts come: quantity units,
 * of which kept_quantity did not arrive after all and refunded_quantity were
 * paid for by its refund, whatever was said of the arrival afterwards.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');

/**
 * The kept parts of an order's returned sets and the later returns of them,
 * sorted out from their rows. Pure.
 *
 * @param array $rows return_id, status, shipped_at, received_at, refunded_at,
 *                    order_item_id, item_quantity (0: a later return),
 *                    product_id, quantity, kept_quantity, kept_amount,
 *                    refunded_quantity (units the refund of a later return
 *                    paid for; null or left out: those that arrived)
 * @return array order item id => product id => kept (list of return_id,
 *               units, amount: the returned sets, the first received first), later (return
 *               id => units that come back, paid (the units its money is
 *               counted from), refunded_at), open (units still
 *               with the buyer that no return holds)
 */
function pg_return_later_states(array $rows)
{
    $states = array();

    usort($rows, function ($a, $b) {
        return array((int) $a['received_at'], (int) $a['return_id']) <=> array((int) $b['received_at'], (int) $b['return_id']);
    });

    foreach ($rows as $row) {
        $item_id = (int) $row['order_item_id'];
        $product_id = (int) $row['product_id'];
        $kept = min((int) $row['quantity'], max(0, (int) $row['kept_quantity']));

        if (!pg_return_holds_goods($row)) {
            continue;
        }

        if ((int) $row['item_quantity'] > 0) {
            if ($kept > 0) {
                $states[$item_id][$product_id]['kept'][] = array('return_id' => (int) $row['return_id'], 'units' => $kept, 'amount' => max(0, (int) $row['kept_amount']));
            }

            continue;
        }

        $units = (int) $row['quantity'] - $kept;
        $states[$item_id][$product_id]['later'][(int) $row['return_id']] = array(
            'units'       => $units,
            'paid'        => (((int) $row['refunded_at'] > 0) && isset($row['refunded_quantity'])) ? (int) $row['refunded_quantity'] : $units,
            'refunded_at' => (int) $row['refunded_at'],
        );
    }

    foreach ($states as $item_id => $of_line) {
        foreach ($of_line as $product_id => $state) {
            $state += array('kept' => array(), 'later' => array());
            $state['open'] = max(0, array_sum(array_column($state['kept'], 'units')) - array_sum(array_column($state['later'], 'units')));
            $states[$item_id][$product_id] = $state;
        }
    }

    return $states;
}

/**
 * What the first $units kept units took off the refunds: the returned sets
 * laid one after another, one taken in part giving its share. Pure.
 *
 * @param array $kept  list of units, amount
 * @param int   $units
 * @param int   $step  the currency's smallest unit in hundredths
 * @return int minor units, never more than all amounts together
 */
function pg_return_later_first(array $kept, $units, $step = 1)
{
    $amount = 0;

    foreach ($kept as $piece) {
        $over = min((int) $piece['units'], (int) $units);

        if ($over <= 0) {
            break;
        }

        $units -= $over;
        $amount += ($over === (int) $piece['units'])
            ? (int) $piece['amount']
            : min((int) $piece['amount'], (int) pg_round_to_step((int) round($piece['amount'] * $over / $piece['units']), $step));
    }

    return $amount;
}

/**
 * What a later return of a kept part gives back: the share its units took off
 * the first refund, after the units earlier refunds gave back. The later
 * returns of a part add up to that share however each was rounded. Pure.
 *
 * @param array $state     one part's of pg_return_later_states()
 * @param int   $return_id the later return
 * @param int   $step
 * @return int minor units
 */
function pg_return_later_worth(array $state, $return_id, $step = 1)
{
    $own = $state['later'][(int) $return_id] ?? null;

    if (($own === null) || ($own['paid'] <= 0)) {
        return 0;
    }

    $before = pg_return_later_paid_before($state, $return_id);

    return max(0, pg_return_later_first($state['kept'], $before + $own['paid'], $step) - pg_return_later_first($state['kept'], $before, $step));
}

/**
 * How many units of a part the refunds before a later return's own paid for.
 * Pure.
 *
 * @param array $state     one part's of pg_return_later_states()
 * @param int   $return_id the later return
 * @return int
 */
function pg_return_later_paid_before(array $state, $return_id)
{
    $own = $state['later'][(int) $return_id];
    $before = 0;

    foreach ($state['later'] as $id => $later) {
        if (($id !== (int) $return_id) && ($later['refunded_at'] > 0)
            && (($own['refunded_at'] <= 0) || (array($later['refunded_at'], $id) < array($own['refunded_at'], (int) $return_id)))) {
            $before += $later['paid'];
        }
    }

    return $before;
}

/**
 * The units of a refunded later return that arrived without being paid for:
 * said to be missing when its money went back, and here after all. No return
 * can give their share any more, since none can name them again. A unit another
 * refund paid for though it never arrived makes up for one. Pure.
 *
 * @param array $state     one part's of pg_return_later_states()
 * @param int   $return_id the later return
 * @param int   $step      the currency's smallest unit in hundredths
 * @return array units, amount (minor units); 0 and 0 when nothing is owed
 */
function pg_return_later_unpaid(array $state, $return_id, $step = 1)
{
    $none = array('units' => 0, 'amount' => 0);
    $own = $state['later'][(int) $return_id] ?? null;

    if (($own === null) || ($own['refunded_at'] <= 0) || ($own['units'] <= $own['paid'])) {
        return $none;
    }

    $refunded = array_filter($state['later'], function ($later) {
        return $later['refunded_at'] > 0;
    });
    $came = array_sum(array_column($refunded, 'units'));
    $paid = array_sum(array_column($refunded, 'paid'));
    $before = pg_return_later_paid_before($state, $return_id);
    $amount = min(
        pg_return_later_first($state['kept'], $came, $step) - pg_return_later_first($state['kept'], $paid, $step),
        pg_return_later_first($state['kept'], $before + $own['units'], $step) - pg_return_later_first($state['kept'], $before + $own['paid'], $step)
    );

    return ($amount > 0) ? array('units' => min($own['units'] - $own['paid'], $came - $paid), 'amount' => $amount) : $none;
}

/**
 * pg_return_later_states() of an order.
 *
 * @param int $order_id
 * @param int $order_item_id one line alone, 0 for every line
 * @return array
 */
function pg_return_later_of_order($order_id, $order_item_id = 0)
{
    if (!pg_return_stock_parts_ready()) {
        return array();
    }

    $counted = pg_return_later_paid_ready();
    $exchanged = $counted && pg_schema_has('order_returns', 'exchange_order_id');
    $rows = (array) db_items(
        "SELECT
            order_returns.id AS return_id,
            order_returns.status,
            order_returns.shipped_at,
            order_returns.received_at,
            order_returns.refunded_at,
            order_return_items.order_item_id,
            order_return_items.quantity AS item_quantity,
            order_return_item_parts.product_id,
            order_return_item_parts.quantity,
            order_return_item_parts.kept_quantity,
            order_return_item_parts.kept_amount" . ($counted ? ",
            order_return_item_parts.refunded_quantity" : "") . ($exchanged ? ",
            order_returns.exchange_order_id,
            order_returns.refund_amount,
            order_returns.refund_unclear" : "") . "
        FROM order_returns
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        INNER JOIN order_return_item_parts ON order_return_item_parts.return_item_id = order_return_items.id
        WHERE (order_returns.order_id = '" . (int) $order_id . "')" . (((int) $order_item_id > 0) ? "
            AND (order_return_items.order_item_id = '" . (int) $order_item_id . "')" : "") . "
        ORDER BY order_returns.id, order_return_item_parts.id");

    // An exchange order took all of the return's worth and was cancelled since:
    // no money went back for its units yet, so those that are here count.
    foreach ($rows as $index => $row) {
        if (isset($row['refunded_quantity']) && ((int) ($row['exchange_order_id'] ?? 0) > 0) && ((int) $row['refund_amount'] === 0) && pg_return_exchange_freed($row)) {
            $rows[$index]['refunded_quantity'] = null;
        }
    }

    return pg_return_later_states($rows);
}

/**
 * Whether the database keeps how many units a later return's refund paid for.
 *
 * @return bool
 */
function pg_return_later_paid_ready()
{
    return pg_schema_has('order_return_item_parts', 'refunded_quantity');
}

/**
 * Keeps how many units of each kept part the refund of a later return pays
 * for: those said to have arrived by then. Under the lock of the order's
 * returns, which the stock of a return is said under too. A return of whole
 * sets keeps none.
 *
 * @param int $return_id
 * @return void
 */
function pg_return_later_paid_keep($return_id)
{
    if (pg_return_later_paid_ready()) {
        db("UPDATE order_return_item_parts
            INNER JOIN order_return_items ON order_return_items.id = order_return_item_parts.return_item_id
            SET order_return_item_parts.refunded_quantity = order_return_item_parts.quantity - LEAST(order_return_item_parts.kept_quantity, order_return_item_parts.quantity)
            WHERE (order_return_items.return_id = '" . (int) $return_id . "') AND (order_return_items.quantity = 0)");
    }
}

/**
 * Takes the figures off a later return whose refund did not go out: they are
 * counted again when its money does go back.
 *
 * @param int $return_id
 * @return void
 */
function pg_return_later_paid_clear($return_id)
{
    if (pg_return_later_paid_ready()) {
        db("UPDATE order_return_item_parts
            INNER JOIN order_return_items ON order_return_items.id = order_return_item_parts.return_item_id
            SET order_return_item_parts.refunded_quantity = NULL
            WHERE order_return_items.return_id = '" . (int) $return_id . "'");
    }
}

/**
 * What a refunded later return still owes for units that arrived after all,
 * as the sentence its screen says: no return can give it. The order's own
 * refund can where a payment service took the money, but not with the ERP on:
 * it is chosen by whole lines there, and a part of a set is none.
 *
 * @param array $return pg_return_load()
 * @return string plain text, '' when nothing is owed or left on the order
 */
function pg_return_later_unpaid_text(array $return)
{
    if (((int) ($return['refunded_at'] ?? 0) <= 0) || !in_array(0, array_map('intval', array_column((array) $return['items'], 'quantity')), true)) {
        return '';
    }

    $step = pg_order_money_step((int) $return['order_id']);
    $parts = array();
    $amount = 0;

    foreach (pg_return_later_of_order((int) $return['order_id']) as $of_line) {
        foreach ($of_line as $product_id => $state) {
            $unpaid = pg_return_later_unpaid($state, (int) $return['id'], $step);

            if ($unpaid['amount'] > 0) {
                $parts[] = array('product_id' => $product_id, 'units' => $unpaid['units']);
                $amount += $unpaid['amount'];
            }
        }
    }

    $plan = $parts ? pg_return_refund_plan($return) : null;

    if (($plan === null) || ((int) $plan['credit_remaining'] <= 0) || !pg_return_refund_order_open($plan['order']['status'])) {
        return '';
    }

    $names = pg_return_kept_names(array_column($parts, 'product_id'), (int) $return['order_id']);

    foreach ($parts as $index => $part) {
        $parts[$index]['name'] = (string) pg_tr_data_text((string) $names[$part['product_id']]);
    }

    $vars = array(pg_return_kept_list($parts), pg_return_money_text(min($amount, (int) $plan['credit_remaining']), $plan['order']));

    return (($plan['driver'] !== '') && !(defined('ERP_ENABLED') && ERP_ENABLED))
        ? lang(array('string' => 'Arrived, but not counted in this refund: {var:1}, worth {var:2}. No return can give this amount back any more. If the buyer has not had it yet, give it back with the Refund button on the order\'s screen.', 'vars' => $vars))
        : lang(array('string' => 'Arrived, but not counted in this refund: {var:1}, worth {var:2}. No return can give this amount back any more. If the buyer has not had it yet, give it back another way, such as a bank transfer.', 'vars' => $vars));
}

/**
 * The lines of an order, each with the parts of its returned sets that are
 * still with the buyer and can come back. Read once an order, and not at all
 * while no return holds a line.
 *
 * @param int   $order_id
 * @param array $lines order item id => line: held
 * @return array the lines, each with kept_parts: product id => product_id,
 *               name, open (units)
 */
function pg_return_later_lines($order_id, array $lines)
{
    foreach ($lines as $id => $line) {
        $lines[$id]['kept_parts'] = array();
    }

    if (!array_filter(array_column($lines, 'held'))) {
        return $lines;
    }

    $open = array();

    foreach (array_intersect_key(pg_return_later_of_order($order_id), $lines) as $id => $of_line) {
        foreach ($of_line as $product_id => $state) {
            if (($state['open'] > 0) && empty($lines[$id]['gift_card'])) {
                $open[$id][$product_id] = $state['open'];
            }
        }
    }

    $names = $open ? pg_return_kept_names(array_merge(...array_map('array_keys', array_values($open))), $order_id) : array();

    foreach ($open as $id => $of_line) {
        foreach ($of_line as $product_id => $units) {
            $lines[$id]['kept_parts'][$product_id] = array('product_id' => $product_id, 'name' => $names[$product_id], 'open' => $units);
        }
    }

    return $lines;
}

/**
 * How many units of some lines can still be returned, the kept parts of their
 * returned sets counted. Pure.
 *
 * @param array $lines returnable, kept_parts
 * @return int
 */
function pg_return_later_left(array $lines)
{
    $left = 0;

    foreach ($lines as $line) {
        $left += (int) $line['returnable'] + array_sum(array_column($line['kept_parts'] ?? array(), 'open'));
    }

    return $left;
}

/**
 * The kept parts a request names, as counts; an empty box and a zero are left
 * out. A value that is no whole number stays as it was sent, to be refused.
 * Pure.
 *
 * @param mixed $sent order item id => product id => units, as sent
 * @return array order item id => product id => units
 */
function pg_return_later_asked($sent)
{
    $asked = array();

    foreach (is_array($sent) ? $sent : array() as $id => $of_line) {
        foreach (is_array($of_line) ? $of_line : array() as $product_id => $units) {
            if (is_string($units) && (preg_match('/^\s*\d{1,9}\s*$/', $units) === 1)) {
                $units = (int) $units;
            }

            if (($units !== 0) && !(is_string($units) && (trim($units) === ''))) {
                $asked[(int) $id][(int) $product_id] = $units;
            }
        }
    }

    foreach ($asked as $id => $of_line) {
        ksort($asked[$id]);
    }

    ksort($asked);

    return $asked;
}

/**
 * The kept parts a request names, checked against the lines of the delivery:
 * only parts the buyer still has, never more than those, and not beside
 * another unit of the same set, whose own parts are not known until it is
 * here. Pure.
 *
 * @param mixed $sent       order item id => product id => units, as sent
 * @param array $lines      order item id => name, kept_parts
 * @param mixed $quantities order item id => quantity of the lines, as sent
 * @return array ok, error, parts (order item id => product id => units)
 */
function pg_return_later_check($sent, array $lines, $quantities = array())
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'parts' => array());
    };
    $asked = pg_return_later_asked($sent);

    foreach ($asked as $id => $of_line) {
        if (!isset($lines[$id])) {
            return $refuse(lang('An item is not part of this delivery.'));
        }

        $set = (string) pg_tr_data_text((string) $lines[$id]['name']);

        foreach ($of_line as $product_id => $units) {
            $part = $lines[$id]['kept_parts'][$product_id] ?? null;

            if ($part === null) {
                return $refuse(lang(array('string' => '{var:1}: no kept part of this set can be returned.', 'vars' => array($set))));
            }

            $name = (string) pg_tr_data_text((string) $part['name']);

            if (!is_int($units) || ($units < 0)) {
                return $refuse(lang(array('string' => '{var:1}: enter the number of items to return as a whole number.', 'vars' => array($name))));
            }

            if ($units > (int) $part['open']) {
                return $refuse(lang(array('string' => '{var:1}: at most {var:2} can be returned.', 'vars' => array($name, (int) $part['open']))));
            }
        }

        $count = is_array($quantities) ? ($quantities[$id] ?? 0) : 0;

        if (is_scalar($count) && ((int) $count > 0)) {
            return $refuse(lang(array('string' => '{var:1}: return the set and the part you kept of another one separately.', 'vars' => array($set))));
        }
    }

    return array('ok' => true, 'error' => '', 'parts' => $asked);
}

/**
 * What the stock of a return says of its sets, checked against the later
 * returns of their kept parts: units another return holds were kept, or did
 * not arrive with this one. Pure.
 *
 * @param array $checked pg_return_stock_check()'s, ok
 * @param array $lines   pg_return_stock_lines()
 * @param array $states  pg_return_later_of_order()
 * @return array $checked, or its refusal
 */
function pg_return_later_stock_check(array $checked, array $lines, array $states)
{
    foreach ($checked['targets'] as $id => $target) {
        foreach ($lines[$id]['parts'] as $product_id => $part) {
            $state = $states[$id][$product_id] ?? null;

            if (($state === null) || !$state['later'] || ($part['kept'] === null)) {
                continue;
            }

            if ($state['open'] + ($target['kept'][$product_id] ?? 0) - $part['kept'] < 0) {
                return array('ok' => false, 'field' => 'parts', 'item' => (int) $id, 'targets' => array(),
                    'error' => lang(array('string' => '{var:1}: units the buyer kept are already in another return, so fewer cannot be kept here.', 'vars' => array($part['name'])))) + $checked;
            }
        }
    }

    return $checked;
}

/**
 * Whether kept parts of a return's sets are in another return: its goods
 * cannot go back to the buyer any more, who has already returned the rest.
 * Pure.
 *
 * @param int   $return_id
 * @param array $states pg_return_later_of_order()
 * @return bool
 */
function pg_return_later_in_the_way($return_id, array $states)
{
    foreach ($states as $of_line) {
        foreach ($of_line as $state) {
            foreach ($state['kept'] as $kept) {
                if (($kept['return_id'] === (int) $return_id) && $state['later'] && ($state['open'] < $kept['units'])) {
                    return true;
                }
            }
        }
    }

    return false;
}

/**
 * What a return received as it is recorded says of the stock of its kept
 * parts: all of them fit for sale, at the one place its form names. Pure.
 *
 * @param array  $lines pg_return_stock_lines() of the recorded return
 * @param string $into  the form's fit_into: '' for not into stock
 * @return array as pg_return_stock_check() takes it
 */
function pg_return_later_stock_said(array $lines, $into)
{
    $said = array();

    foreach (($into !== '') ? $lines : array() as $id => $line) {
        $parts = !empty($line['later']) ? array_filter($line['parts'], function ($part) {
            return $part['asks'];
        }) : array();

        if ($parts) {
            $said[$id] = array('parts' => array_column($parts, 'units', 'product_id'), 'location' => (int) $into);
        }
    }

    return $said;
}

/**
 * The boxes of a line's kept parts that can still come back, under the
 * line's name in a return form. Pure but for lang().
 *
 * @param array         $line  id, kept_parts
 * @param array         $typed product id => what was typed, after a refusal
 * @param callable|null $panel function ($field) => bool: whether staff's own
 *                             form marks the box; null on the site
 * @return string HTML, '' when none can
 */
function pg_return_later_form_html(array $line, array $typed, $panel = null)
{
    $html = '';

    foreach ($line['kept_parts'] ?? array() as $product_id => $part) {
        $name = (string) pg_tr_data_text((string) $part['name']);
        $box = pg_return_quantity_box(isset($typed[$product_id]) ? (string) $typed[$product_id] : null, (int) $part['open']);
        $wrong = $box['invalid'] || ($panel && $panel('kept_part_' . (int) $line['id'] . '_' . $product_id));
        $field = ($panel ? 'kept_part_' : 'pg-ov-return-kept-') . (int) $line['id'] . ($panel ? '_' : '-') . $product_id;
        // The name stands above its box: beside it a phone's column breaks the
        // name in mid-word, and a site theme that draws every box as a block
        // puts the name under it.
        $html .= '<div class="' . ($panel ? 'mt-3' : 'mt-2') . '">'
            . '<label class="small text-break d-block mb-1" style="white-space:normal" for="' . $field . '">' . h(lang(array('string' => '{var:1}, up to {var:2}', 'vars' => array($name, (int) $part['open'])))) . '</label>'
            . '<input type="text" inputmode="numeric" autocomplete="off" maxlength="20" class="form-control form-control-sm text-end' . ($wrong ? ' is-invalid" aria-invalid="true' : '') . '" style="width:4rem"'
            . ' id="' . $field . '" name="' . ($panel ? $field : 'parts[' . (int) $line['id'] . '][' . $product_id . ']') . '" value="' . h($box['value']) . '"></div>';
    }

    return ($html === '') ? '' : '<div class="small mt-2 ' . ($panel ? 'fg-secondary' : 'text-muted') . '" style="white-space:normal">' . h(lang('Kept from a returned set. How many come back now?')) . '</div>' . $html;
}

/**
 * The kept parts typed into a return form, read with the site's own
 * separators: a figure becomes its digits, anything else stays as typed, to
 * be refused.
 *
 * @param mixed $sent order item id => product id => what was typed
 * @return array as pg_return_later_asked() takes it
 */
function pg_return_later_posted($sent)
{
    $posted = array();

    foreach (is_array($sent) ? $sent : array() as $id => $of_line) {
        foreach (is_array($of_line) ? $of_line : array() as $product_id => $typed) {
            if (((int) $id <= 0) || ((int) $product_id <= 0) || !is_scalar($typed)) {
                continue;
            }

            $typed = trim(mb_substr((string) $typed, 0, 20, 'UTF-8'));
            $count = pg_cart_posted_quantity($typed);
            $posted[(int) $id][(int) $product_id] = ($count !== null) ? (string) $count : $typed;
        }
    }

    return $posted;
}

/**
 * What the staff's form typed for the kept parts of its lines, a flat field a
 * part: kept_part_<order item id>_<product id>. Pure.
 *
 * @param array $lines  pg_return_order_lines()
 * @param array $posted the posted or kept fields
 * @return array order item id => product id => what was typed
 */
function pg_return_later_typed(array $lines, array $posted)
{
    $typed = array();

    foreach ($lines as $line) {
        foreach (array_keys($line['kept_parts'] ?? array()) as $product_id) {
            $field = 'kept_part_' . (int) $line['id'] . '_' . $product_id;

            if (isset($posted[$field]) && is_scalar($posted[$field])) {
                $typed[(int) $line['id']][$product_id] = (string) $posted[$field];
            }
        }
    }

    return $typed;
}

/**
 * Write the parts a later return names, inside the transaction that writes
 * the return.
 *
 * @param int   $return_id
 * @param array $parts pg_return_later_check()['parts']
 */
function pg_return_later_write($return_id, array $parts)
{
    foreach ($parts as $item_id => $of_line) {
        $row_id = (int) db_value("SELECT id FROM order_return_items WHERE (return_id = '" . (int) $return_id . "') AND (order_item_id = '" . (int) $item_id . "')");
        $values = array();

        foreach ($of_line as $product_id => $units) {
            $values[] = "('" . $row_id . "', '" . (int) $product_id . "', '" . (int) $units . "', '0', NULL, '0')";
        }

        db("INSERT INTO order_return_item_parts (return_item_id, product_id, quantity, kept_quantity, fit_quantity, kept_amount) VALUES " . implode(', ', $values));
    }
}

/**
 * The items of returns, those of a later return with the parts that come
 * back. One read, and none while every item has a quantity.
 *
 * @param array $items return id => list of items: order_item_id, quantity
 * @return array the same, a later return's item with coming: list of
 *               product_id, name, quantity (units asked for), units (those
 *               that come or came)
 */
function pg_return_later_items(array $items)
{
    $ids = array();

    foreach ($items as $return_id => $of_return) {
        if (in_array(0, array_column($of_return, 'quantity'), true)) {
            $ids[] = (int) $return_id;
        }
    }

    $rows = $ids ? pg_return_stock_part_rows($ids) : array();

    if (!$rows) {
        return $items;
    }

    $orders = array_column((array) db_items("SELECT id, order_id FROM order_returns WHERE id IN (" . implode(',', $ids) . ")"), 'order_id', 'id');

    foreach ($rows as $return_id => $of_return) {
        foreach ($items[$return_id] as $index => $item) {
            $parts = $of_return[$item['order_item_id']] ?? array();

            if (($item['quantity'] > 0) || !$parts) {
                continue;
            }

            $names = pg_return_kept_names(array_keys($parts), $orders[$return_id] ?? 0);

            foreach ($parts as $product_id => $part) {
                $items[$return_id][$index]['coming'][] = array(
                    'product_id' => $product_id,
                    'name'       => $names[$product_id],
                    'quantity'   => $part['quantity'],
                    'units'      => $part['quantity'] - $part['kept_quantity'],
                );
            }
        }
    }

    return $items;
}

/**
 * A line of a return as every list shows it: a later return's says that it is
 * the kept parts of its set and counts their units. Pure but for lang().
 *
 * @param array $item name, quantity, coming (pg_return_later_items())
 * @return array the same item; any other line unchanged
 */
function pg_return_later_shown(array $item)
{
    return empty($item['coming']) ? $item : array(
        'name'     => lang(array('string' => 'Kept parts of {var:1}', 'vars' => array((string) pg_tr_data_text((string) $item['name'])))),
        'quantity' => array_sum(array_column($item['coming'], 'quantity')),
    ) + $item;
}

/**
 * What a later return's kept parts give back, line by line: the share taken
 * off the refund of the set they belong to. Once it is refunded, the units are
 * those its refund paid for.
 *
 * @param int $order_id
 * @param int $return_id
 * @param int $step      the currency's smallest unit in hundredths
 * @return array amount, lines (order item id => product id => units, amount);
 *               only parts that came, are still to come or were paid for
 */
function pg_return_later_of_return($order_id, $return_id, $step = 1)
{
    $later = array('amount' => 0, 'lines' => array());

    if ((int) $return_id <= 0) {
        return $later;
    }

    foreach (pg_return_later_of_order($order_id) as $item_id => $of_line) {
        foreach ($of_line as $product_id => $state) {
            $units = $state['later'][(int) $return_id]['paid'] ?? 0;

            if ($units > 0) {
                $amount = pg_return_later_worth($state, $return_id, $step);
                $later['lines'][$item_id][$product_id] = array('units' => $units, 'amount' => $amount);
                $later['amount'] += $amount;
            }
        }
    }

    return $later;
}

/**
 * How far a later return's refund brings back what the kept parts of each of
 * its lines took off, of all of it: 0 when every unit is still kept, 1 when
 * the last one's money is back.
 *
 * @param int $order_id
 * @param int $return_id
 * @return array order item id => sources (return id => true: the returned
 *               sets), from, upto (0..1, before the refund and after it)
 */
function pg_return_later_steps($order_id, $return_id)
{
    $steps = array();

    foreach (((int) $return_id > 0) ? pg_return_later_of_order($order_id) : array() as $item_id => $of_line) {
        $all = 0;
        $before = 0;
        $own = 0;
        $sources = array();

        foreach ($of_line as $state) {
            $all += array_sum(array_column($state['kept'], 'amount'));
            $sources += array_fill_keys(array_column($state['kept'], 'return_id'), true);
            $own += pg_return_later_worth($state, $return_id);

            foreach ($state['later'] as $id => $later) {
                $before += (($id !== (int) $return_id) && ($later['refunded_at'] > 0)) ? pg_return_later_worth($state, $id) : 0;
            }
        }

        if (($own > 0) && ($all > 0)) {
            $steps[$item_id] = array('sources' => $sources, 'from' => min(1, $before / $all), 'upto' => min(1, ($before + $own) / $all));
        }
    }

    return $steps;
}

/**
 * What the kept parts of some returns give back, by line. Reads nothing more
 * for returns of whole lines alone.
 *
 * @param int[] $return_ids
 * @return array return id => order item id => minor units
 */
function pg_return_later_amounts(array $return_ids)
{
    $return_ids = array_filter(array_map('intval', $return_ids));
    $amounts = array();

    if (!$return_ids || !pg_schema_has('order_return_item_parts', 'kept_amount')) {
        return $amounts;
    }

    foreach ((array) db_items("SELECT DISTINCT order_returns.id, order_returns.order_id
        FROM order_returns
        INNER JOIN order_return_items ON order_return_items.return_id = order_returns.id
        INNER JOIN order_return_item_parts ON order_return_item_parts.return_item_id = order_return_items.id
        WHERE (order_returns.id IN (" . implode(',', $return_ids) . ")) AND (order_return_items.quantity = 0)") as $row) {
        foreach (pg_return_later_of_return((int) $row['order_id'], (int) $row['id'])['lines'] as $item_id => $parts) {
            $amounts[(int) $row['id']][$item_id] = array_sum(array_column($parts, 'amount'));
        }
    }

    return $amounts;
}

/**
 * What the refunded later returns of an order gave back of its kept parts, by
 * line: that much of a set's price the buyer does not keep any more.
 *
 * @param int $order_id
 * @param int $step
 * @param int $with      a return counted though its refund is still to come
 * @return array order item id => return id => amount
 */
function pg_return_later_given($order_id, $step = 1, $with = 0)
{
    $given = array();

    foreach (pg_return_later_of_order($order_id) as $item_id => $of_line) {
        foreach ($of_line as $state) {
            foreach ($state['later'] as $return_id => $later) {
                if (($later['refunded_at'] > 0) || ($return_id === (int) $with)) {
                    $given[$item_id][$return_id] = ($given[$item_id][$return_id] ?? 0) + pg_return_later_worth($state, $return_id, $step);
                }
            }
        }
    }

    return $given;
}

/**
 * What the later returns of an order gave back that no return invoice credits
 * yet.
 *
 * @param int        $order_id
 * @param array|null $source    erp_order_refund_lines() when the caller counts
 *                              the return invoices itself; null: none does
 * @param int        $step
 * @param int        $return_id a return counted though its refund is still to
 *                              come
 * @return int minor units
 */
function pg_return_later_uncredited($order_id, $source, $step = 1, $return_id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_invoice_found.php');

    $of_returns = array();

    foreach (pg_return_later_given($order_id, $step, $return_id) as $of_line) {
        foreach ($of_line as $id => $amount) {
            $of_returns[$id] = ($of_returns[$id] ?? 0) + $amount;
        }
    }

    foreach (($source !== null) ? array_keys($of_returns) : array() as $id) {
        if (pg_return_invoice_paper($id, $source) !== null) {
            unset($of_returns[$id]);
        }
    }

    return array_sum($of_returns);
}

/**
 * What the ERP is handed for a return invoice, the kept parts of a later
 * return counted: their lines go with a quantity of 0, as the document finds
 * the parts by the return (erp_return_later_parts()). Pure.
 *
 * @param array $figures pg_return_refund_figures()
 * @param array $lines   pg_return_later_of_return()['lines']
 * @return array invoice_id, invoice_number, quantities
 */
function pg_return_later_hand_off(array $figures, array $lines)
{
    $erp = $figures['erp'];
    $source = $figures['source'];

    if (!$lines || !is_array($source) || ($source['source'] !== 'invoice') || ($figures['credited'] !== null) || ($figures['map'] === null)) {
        return $erp;
    }

    foreach ($lines as $item_id => $parts) {
        // Parts that give nothing back stand on no return invoice.
        if (isset($figures['map'][$item_id]) && (array_sum(array_column($parts, 'amount')) > 0)) {
            $erp = array('invoice_id' => (int) $source['invoice_id'], 'invoice_number' => (string) $source['invoice_number'],
                'quantities' => $erp['quantities'] + array((int) $figures['map'][$item_id] => 0));
        }
    }

    return $erp;
}

/**
 * The goods of a later return's carrier label: the parts in the parcel and
 * not the set of their line, each unit at its share of what was paid for it.
 *
 * @param array $items     pg_shipment_label_items_as_paid() of the return's
 *                         lines: id, price, quantity
 * @param int   $order_id
 * @param int   $return_id
 * @return array the lines; unchanged for a return of whole lines
 */
function pg_return_later_label_items(array $items, $order_id, $return_id)
{
    if (!in_array(0, array_map('intval', array_column($items, 'quantity')), true)) {
        return $items;
    }

    $later = pg_return_later_of_return($order_id, $return_id)['lines'];
    $out = array();

    foreach ($items as $item) {
        if ((int) $item['quantity'] > 0) {
            $out[] = $item;
            continue;
        }

        $parts = $later[(int) $item['id']] ?? array();
        $goods = $parts ? array_column((array) db_items("SELECT products.id, products.name AS sku, products.weight, products.length, products.width, products.height" . pg_shipment_label_customs_columns() . "
            FROM products WHERE products.id IN (" . implode(',', array_map('intval', array_keys($parts))) . ")"), null, 'id') : array();
        $names = pg_return_kept_names(array_keys($parts), $order_id);
        // The label's prices carry no tax that stands beside them.
        $sold = $parts ? db_item("SELECT order_items.quantity, order_items.tax_total, orders.prices_include_tax FROM order_items
            INNER JOIN orders ON orders.id = order_items.order_id WHERE order_items.id = '" . (int) $item['id'] . "'") : array();
        $net = (int) $item['price'] * (int) ($sold['quantity'] ?? 0);
        $gross = $net + (empty($sold['prices_include_tax']) ? (int) ($sold['tax_total'] ?? 0) : 0);

        foreach ($parts as $product_id => $part) {
            $out[] = array(
                'id'           => (int) $item['id'],
                'product_name' => (string) $names[$product_id],
                'description'  => (string) $names[$product_id],
                'quantity'     => $part['units'],
                'price'        => ($gross > 0) ? (int) round($part['amount'] * ($net / $gross) / $part['units']) : 0,
            ) + ($goods[$product_id] ?? array());
        }
    }

    return $out;
}
