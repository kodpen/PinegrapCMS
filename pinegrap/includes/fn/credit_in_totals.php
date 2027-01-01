<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Store credit in the totals of an order. orders.gift_card_discount is what
 * the applied cards pay together, a customer's store credit among them: the
 * totals name each by its own name, "Store credit" and "Gift Card", on the
 * checkout, the order page, the mails, the papers and the order screen. A
 * designed page whose layout has the one gift card line gets the name, or a
 * second line, while it is drawn; the saved layout is not written.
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

/**
 * How much of a gift card discount is store credit and how much the plain
 * gift cards pay: the cards pay in the order they were applied, each what it
 * can (pg_order_complete_gift_cards()). What no card accounts for goes to
 * the plain cards, or to the credit when it alone was applied. Pure.
 *
 * @param array $cards list of credit (bool) and amount (minor units), in the
 *                     order they pay
 * @param int   $paid  the discount, minor units
 * @return array credit, cards: minor units; their sum is $paid
 */
function pg_credit_discount_split($cards, $paid)
{
    $left = max(0, (int) $paid);
    $parts = array('credit' => 0, 'cards' => 0);
    $kinds = pg_credit_applied_kinds($cards);

    foreach ($cards as $card) {
        $take = min($left, max(0, (int) $card['amount']));
        $parts[!empty($card['credit']) ? 'credit' : 'cards'] += $take;
        $left -= $take;
    }

    $parts[($kinds['credit'] && !$kinds['cards']) ? 'credit' : 'cards'] += $left;

    return $parts;
}

/**
 * The cards an open order takes an amount from: a card applied after the
 * total was covered gives nothing. Pure.
 *
 * @param array $cards pg_credit_applied_cards()
 * @param int   $paid  the discount, minor units
 * @return array the cards that pay, in their order
 */
function pg_credit_cards_paying($cards, $paid)
{
    $left = max(0, (int) $paid);
    $paying = array();

    foreach ($cards as $card) {
        $take = min($left, max(0, (int) $card['amount']));
        $left -= $take;

        if ($take > 0) {
            $paying[] = $card;
        }
    }

    return $paying;
}

/**
 * The rows of Order Preview's applied cards that list an amount, as
 * pg_credit_cards_paying() for rows whose amount is worked out already. Pure.
 *
 * @param array $rows rows with amount (currency units); one without it gives
 *                    nothing
 * @return array
 */
function pg_credit_rows_taken($rows)
{
    return array_values(array_filter((array) $rows, function ($row) {
        return round((float) ($row['amount'] ?? 0) * 100) > 0;
    }));
}

/**
 * How many of the applied cards are store credit and how many are not. Pure.
 *
 * @param array $cards pg_credit_applied_cards()
 * @return array credit, cards
 */
function pg_credit_applied_kinds($cards)
{
    $credit = count(array_filter(array_column($cards, 'credit')));

    return array('credit' => $credit, 'cards' => count($cards) - $credit);
}

/**
 * The cards applied to an order, in the order they pay: what each paid of a
 * placed order, what each holds for an open one, in the order's currency.
 *
 * @param int $order_id
 * @return array list of credit (bool), amount (minor units)
 */
function pg_credit_applied_cards($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return array();
    }

    $rows = db_items("SELECT id, old_balance, amount FROM applied_gift_cards WHERE order_id = '" . $order_id . "' ORDER BY id ASC");

    if (!is_array($rows) || ($rows === array())) {
        return array();
    }

    $placed = ((string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'") !== 'incomplete');
    $rate = $placed ? null : pg_order_card_rate_for($order_id);
    $credit_ids = pg_credit_applied_ids($order_id);
    $cards = array();

    foreach ($rows as $row) {
        $cards[] = array(
            'credit' => isset($credit_ids[(int) $row['id']]),
            'amount' => $placed ? (int) $row['amount'] : pg_order_card_from_base($row['old_balance'], $rate),
        );
    }

    return $cards;
}

/**
 * The totals lines of an order's gift card discount, each with its name:
 * store credit first, then the gift cards. Pure but for lang().
 *
 * @param array $cards pg_credit_applied_cards()
 * @param int   $paid  the discount, minor units
 * @return array list of key ('credit' or 'cards'), label, amount (minor
 *               units); empty for no discount
 */
function pg_credit_totals_lines($cards, $paid)
{
    $parts = pg_credit_discount_split($cards, $paid);
    $kinds = pg_credit_applied_kinds(pg_credit_cards_paying($cards, $paid));
    $lines = array();

    if ($parts['credit'] > 0) {
        $lines[] = array('key' => 'credit', 'label' => lang('Store credit'), 'amount' => $parts['credit']);
    }

    if ($parts['cards'] > 0) {
        $lines[] = array('key' => 'cards', 'label' => ($kinds['cards'] > 1) ? lang('Gift Cards') : lang('Gift Card'), 'amount' => $parts['cards']);
    }

    return $lines;
}

/**
 * pg_credit_totals_lines() of an order.
 *
 * @param int       $order_id
 * @param int|float $paid minor units
 * @return array
 */
function pg_credit_order_totals_lines($order_id, $paid)
{
    return pg_credit_totals_lines(pg_credit_applied_cards($order_id), (int) round($paid));
}

/**
 * pg_credit_order_totals_lines() for staff, where a payment made afterwards
 * for the part the cards left short has a line of its own and the cards' lines
 * are what they gave.
 *
 * @param int       $order_id
 * @param int|float $paid orders.gift_card_discount, minor units
 * @return array with a last line of key 'rest'
 */
function pg_credit_order_totals_lines_staff($order_id, $paid)
{
    $rest = min(max(0, (int) round($paid)), pg_order_gift_card_rest($order_id));
    $lines = pg_credit_order_totals_lines($order_id, (int) round($paid) - $rest);

    if ($rest > 0) {
        $lines[] = array('key' => 'rest', 'label' => lang('Paid afterwards (not covered by gift cards)'), 'amount' => $rest);
    }

    return $lines;
}

/**
 * What a page's own layout file reads: the two figures, '' for one that is
 * not in the totals, their label and the heading of the list of cards.
 *
 * @param int       $order_id
 * @param int|float $paid  minor units
 * @param callable  $money minor units => HTML
 * @param bool      $every the page lists every applied card, also one that
 *                         gives nothing (Express Order)
 * @return array store_credit_info, plain_gift_card_info, gift_card_label,
 *               applied_gift_cards_label
 */
function pg_credit_layout_fields($order_id, $paid, $money, $every = false)
{
    $cards = pg_credit_applied_cards($order_id);
    $fields = array(
        'store_credit_info'        => '',
        'plain_gift_card_info'     => '',
        'gift_card_label'          => lang('Gift Card'),
        'applied_gift_cards_label' => pg_credit_applied_heading($cards, $every ? null : (int) round($paid)),
    );

    foreach (pg_credit_totals_lines($cards, (int) round($paid)) as $line) {
        if ($line['key'] === 'credit') {
            $fields['store_credit_info'] = call_user_func($money, $line['amount']);
        } else {
            $fields['plain_gift_card_info'] = call_user_func($money, $line['amount']);
            $fields['gift_card_label'] = $line['label'];
        }
    }

    return $fields;
}

/**
 * The heading over the list of an order's applied cards. Pure but for lang().
 *
 * @param array    $cards pg_credit_applied_cards()
 * @param int|null $paid  the discount, minor units, where only the cards that
 *                        pay are listed (Order Preview); null where every
 *                        applied card is: Express Order, a placed order
 * @return string
 */
function pg_credit_applied_heading($cards, $paid = null)
{
    if ($paid !== null) {
        $cards = pg_credit_cards_paying($cards, $paid);
    }

    $kinds = pg_credit_applied_kinds($cards);

    if (($kinds['credit'] > 0) && ($kinds['cards'] === 0)) {
        return lang('Store credit');
    }

    return (count($cards) > 1) ? lang('Applied Gift Cards') : lang('Applied Gift Card');
}

/**
 * Names the gift card line of a layout about to be drawn by what pays it.
 * Where store credit alone pays, the line takes its name; where both pay,
 * a copy of the line for the credit stands above it, and the layout's own
 * line is the plain cards' alone. A layout that places the credit's token
 * itself, or whose figure has no label beside it, is left as it is. Pure but
 * for lang().
 *
 * @param array    $tree   the copy being drawn, never the saved one
 * @param string   $token  the gift card figure's token, without ^^
 * @param string   $credit the credit figure's token
 * @param bool     $has_credit
 * @param bool     $has_cards
 * @return bool the gift card token stands for the plain cards alone, its
 *              line shown by has_gift_card_line and the credit's by
 *              has_store_credit_line
 */
function pg_credit_name_line(&$tree, $token, $credit, $has_credit, $has_cards)
{
    if (!is_array($tree) || !pg_sw_placed($tree, $token)) {
        return false;
    }

    if (pg_sw_placed($tree, $credit)) {
        return true;
    }

    if (!$has_credit) {
        return false;
    }

    $lines = array();
    $whole = true;
    $find = function ($node, $path) use (&$find, &$lines, &$whole, $token) {
        foreach ((isset($node['children']) && is_array($node['children'])) ? array_values($node['children']) : array() as $i => $child) {
            if (!is_array($child) || !pg_sw_placed($child, $token)) {
                continue;
            }

            // The line: this child when the figure and its label are all it
            // shows, or the figure's cell with the label cell before it.
            $shows = _pg_credit_line_shows($child);

            if (($shows['label'] !== null) && (count($shows['tokens']) === 1)) {
                $lines[] = array('parent' => $path, 'from' => $i, 'to' => $i);
            } elseif (count($shows['tokens']) === 1) {
                $before = ($i > 0) ? _pg_credit_line_shows($node['children'][$i - 1]) : array('label' => null, 'tokens' => array());

                if (($before['label'] !== null) && ($before['tokens'] === array())) {
                    $lines[] = array('parent' => $path, 'from' => $i - 1, 'to' => $i);
                } else {
                    $whole = false;
                }
            } elseif (!empty($child['children'])) {
                $find($child, array_merge($path, array($i)));
            } else {
                $whole = false;
            }
        }
    };
    $find($tree, array());

    // One figure that cannot be named keeps the whole amount, and so must all.
    if (($lines === array()) || (!$whole && $has_cards)) {
        return false;
    }

    foreach (array_reverse($lines) as $line) {
        $parent = &$tree;

        foreach ($line['parent'] as $i) {
            $parent['children'] = array_values($parent['children']);
            $parent = &$parent['children'][$i];
        }

        $parent['children'] = array_values($parent['children']);
        $rows = array_slice($parent['children'], $line['from'], $line['to'] - $line['from'] + 1);
        $named = false;
        $credit_rows = array();

        foreach ($rows as $row) {
            _pg_credit_line_name($row, $named);

            if ($has_cards) {
                $row = _pg_credit_line_when(_pg_credit_line_copy($row, $token, $credit), 'has_store_credit_line');
            }

            $credit_rows[] = $row;
        }

        foreach ($has_cards ? array_keys($rows) : array() as $i) {
            $rows[$i] = _pg_credit_line_when($rows[$i], 'has_gift_card_line');
        }

        array_splice($parent['children'], $line['from'], count($rows), $has_cards ? array_merge($credit_rows, $rows) : $credit_rows);
        unset($parent);
    }

    return $has_cards;
}

// What a part of a layout shows: its first fixed text with a letter in it
// (null for none) and the tokens it places.
function _pg_credit_line_shows($node)
{
    $shows = array('label' => null, 'tokens' => array());
    $walk = function ($node) use (&$walk, &$shows) {
        $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
        $bound = (string) ($props['_bindings']['text'] ?? '');
        $said = array($bound);

        foreach (array('text', 'html') as $key) {
            if (($bound === '') && isset($props[$key]) && is_scalar($props[$key])) {
                $said[] = (string) $props[$key];
            }
        }

        foreach ($said as $text) {
            if (preg_match_all('/__[a-z][a-z0-9_]*/', $text, $found)) {
                foreach ($found[0] as $token) {
                    $shows['tokens'][$token] = true;
                }
            } elseif (($shows['label'] === null) && preg_match('/\pL/u', strip_tags($text))) {
                $shows['label'] = $text;
            }
        }

        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
            if (is_array($child)) {
                $walk($child);
            }
        }
    };
    $walk($node);

    return $shows;
}

// Writes "Store credit" over the first fixed text of the line, a colon after
// it kept.
function _pg_credit_line_name(&$node, &$named)
{
    $props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();

    foreach (array('text', 'html') as $key) {
        if (!$named && empty($props['_bindings']['text']) && isset($props[$key]) && is_scalar($props[$key])
            && (strpos((string) $props[$key], '__') === false) && preg_match('/\pL/u', strip_tags((string) $props[$key]))) {
            $node['props'][$key] = lang('Store credit') . ((substr(rtrim(strip_tags((string) $props[$key])), -1) === ':') ? ':' : '');
            $named = true;
        }
    }

    foreach ((isset($node['children']) && is_array($node['children'])) ? array_keys($node['children']) : array() as $i) {
        if (!$named && is_array($node['children'][$i])) {
            _pg_credit_line_name($node['children'][$i], $named);
        }
    }
}

// The line shown under a condition of its own.
function _pg_credit_line_when($node, $flag)
{
    $node['props']['_bindings'] = array('eo_visible_if' => $flag) + (array) ($node['props']['_bindings'] ?? array());

    return $node;
}

// The line with the credit's token in place of the gift cards', and without
// the ids of the elements it is copied from.
function _pg_credit_line_copy($node, $token, $credit)
{
    unset($node['id']);

    if (isset($node['props']) && is_array($node['props'])) {
        array_walk_recursive($node['props'], function (&$value) use ($token, $credit) {
            if (is_string($value)) {
                $value = preg_replace('/(?<![A-Za-z0-9_])' . preg_quote($token, '/') . '(?![A-Za-z0-9_])/', $credit, $value);
            }
        });
        $node['props']['_attrs'] = array_values(array_filter((array) ($node['props']['_attrs'] ?? array()), function ($attr) {
            return !is_array($attr) || (strtolower((string) ($attr['name'] ?? '')) !== 'id');
        }));
    }

    foreach ((isset($node['children']) && is_array($node['children'])) ? array_keys($node['children']) : array() as $i) {
        if (is_array($node['children'][$i])) {
            $node['children'][$i] = _pg_credit_line_copy($node['children'][$i], $token, $credit);
        }
    }

    return $node;
}
