<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The quantities and donation amounts a cart form was sent with: how they are
 * written to the cart's lines, for every button of the designed cart
 * (cart_action.php) and for the links that take something off the cart or the
 * payment page (remove_item_from_cart.php, remove_gift_card_from_order.php),
 * with the script that sends the typed boxes along with such a link. Loaded
 * by its callers.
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
 * The boxes of a list a button other than Update writes: those that came back
 * changed. A box sent as the page drew it says nothing, so a page left open
 * does not put its old figure over a newer one. Pure.
 *
 * @param mixed $boxes item id => value, as posted
 * @param mixed $drawn item id => the value the page drew; an id without one is kept
 * @return array
 */
function pg_cart_boxes_touched($boxes, $drawn)
{
    $touched = array();

    foreach (is_array($boxes) ? $boxes : array() as $id => $value) {
        if (!is_array($drawn) || !isset($drawn[$id]) || ($drawn[$id] !== $value)) {
            $touched[$id] = $value;
        }
    }

    return $touched;
}

/**
 * The hidden fields that say which figures the cart form was drawn with.
 * Pure.
 *
 * @param array $items the cart's rows: item_id, qty, added_by_offer, selection_type
 * @param callable $donation row => the text its amount box is filled with
 * @return string HTML
 */
function pg_cart_boxes_drawn_html($items, $donation)
{
    $html = '';

    foreach ($items as $item) {
        $gift = (($item['selection_type'] ?? '') === 'donation');

        if (!$gift && !empty($item['added_by_offer'])) {
            continue;
        }

        $html .= '<input type="hidden" name="' . ($gift ? 'donations_drawn' : 'quantities_drawn') . '[' . (int) $item['item_id'] . ']" value="'
            . h($gift ? (string) $donation($item) : (string) (int) $item['qty']) . '">';
    }

    return $html;
}

/**
 * Whether the amount boxes sent with "Complete Order" differ from the cart's
 * donations. The figure a box was filled with is the stored amount, in any
 * currency it was shown in (pg_market_cart_typed_minor).
 *
 * @param array $order_items the cart's lines: id, price
 * @param mixed $posted      $_POST['donations'], item id => value
 * @return bool
 */
function pg_cart_donations_changed($order_items, $posted)
{
    foreach (is_array($posted) ? $order_items : array() as $item) {
        $typed = $posted[$item['id']] ?? null;

        if (is_string($typed) && (pg_donation_amount_unreadable($typed)
            || ((int) pg_market_cart_typed_minor(pg_parse_amount($typed), $item['price']) !== (int) $item['price']))) {
            return true;
        }
    }

    return false;
}

/**
 * Writes the posted quantities and donation amounts to the order's lines. A
 * figure that cannot be taken leaves its line as it is and is marked on its
 * box. Prices and offers are the caller's to work out again.
 *
 * @param liveform $lf      the form the refusals are marked on
 * @param int      $oid     the session's order
 * @param array    $post    $_POST: quantities (the designed cart's name) or
 *                          quantity (the other pages'), donations, and what was drawn
 * @param array    $options as_drawn: a box nobody touched is written too;
 *                          skip: the line on its way out, whose boxes are not read
 * @return bool whether a line changed
 */
function pg_cart_posted_lines_save($lf, $oid, $post, $options = array())
{
    $oid = (int) $oid;
    $as_drawn = !empty($options['as_drawn']);
    $skip = (int) ($options['skip'] ?? 0);
    $box = (isset($post['quantities']) && is_array($post['quantities'])) ? 'quantities' : 'quantity';
    $changed = false;

    if ($oid <= 0) {
        return false;
    }

    $qty_arr = (isset($post[$box]) && is_array($post[$box])) ? $post[$box] : array();
    $don_arr = (isset($post['donations']) && is_array($post['donations'])) ? $post['donations'] : array();

    if (!$as_drawn) {
        $qty_arr = pg_cart_boxes_touched($qty_arr, $post['quantities_drawn'] ?? null);
        $don_arr = pg_cart_boxes_touched($don_arr, $post['donations_drawn'] ?? null);
    }

    $shipping_due = array();
    foreach ($qty_arr as $iid => $q) {
        $iid = (int)$iid;
        // Only a whole number is a quantity (pg_cart_posted_quantity()): an
        // emptied box, a minus sign, a typo or quantities[<id>][]= read as 0
        // through (int) and removed the row. The row keeps its quantity.
        $typed = is_string($q) ? mb_substr(trim($q), 0, 50) : '';
        $q = pg_cart_posted_quantity($q);
        if ($iid <= 0 || $iid === $skip) continue;
        // Anti-tamper: the row must belong to THIS session's order.
        $line = db_item("SELECT order_items.ship_to_id, order_items.quantity, order_items.added_by_offer, ship_tos.complete
                         FROM order_items
                         LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id
                         WHERE order_items.id = '$iid' AND order_items.order_id = '$oid' LIMIT 1");
        if (!$line) continue;
        // A gift line keeps the quantity its offer sets; only 0 removes it.
        if (!pg_cart_line_takes_posted_quantity($q, $line['added_by_offer'])) continue;
        if ($q === null) {
            // The box says so and holds the checkout, which would go on to
            // the payment with the old quantity.
            $lf->assign_field_value($box . '[' . $iid . ']', $typed);
            $lf->mark_error($box . '[' . $iid . ']', lang('Please enter a valid quantity.'));
            continue;
        }
        if ($q <= 0) {
            // 0 = remove, the way every removal goes: the recipient it leaves
            // empty goes too (express order would ask an address for it and
            // charge its shipping), and a gift is not put straight back.
            pg_cart_remove_line($iid);
            $changed = true;
        } elseif (($q_refusal = pg_order_item_quantity_refusal($iid, $q, 'cart')) !== '') {
            // A gift card line, or one with a product form for each piece,
            // over its limit keeps its quantity: it would be charged for
            // cards it never issues or pieces nobody is asked about.
            $lf->mark_error($box . '[' . $iid . ']', h($q_refusal));
        } else {
            pg_cart_line_quantity_write($oid, $iid, $q, $line['quantity']);
            // A recipient that already has an address and a shipping method
            // is charged for what it now holds.
            if (($q != (int)$line['quantity']) && $line['ship_to_id'] && ($line['complete'] == 1)) {
                $shipping_due[] = $line['ship_to_id'];
            }
            if ($q != (int)$line['quantity']) $changed = true;
        }
    }
    if ($shipping_due) {
        require_once(PG_FUNCTIONS_DIR . '/shipping.php');
        pg_shipping_costs_update($shipping_due);
    }
    // ── Donation rows ──────────────────────────────────────────────────
    // Products with selection_type='donation' have no meaningful quantity —
    // the visitor edits the AMOUNT, posted as donations[<order_item_id>].
    // Legacy shopping_cart.php:228-247 does the same three steps: strip
    // thousand separators, convert the visitor's currency back to the base
    // currency, store as cents. A non-positive amount removes the row, which
    // is how a visitor cancels a donation (there is no qty box to zero out).
    foreach ($don_arr as $iid => $raw) {
        $iid = (int)$iid;
        if ($iid <= 0 || $iid === $skip) continue;
        // An amount posted as an array parsed as 0, which removed the row;
        // it keeps its amount instead.
        if (!is_string($raw)) continue;
        // Anti-tamper: the row must belong to THIS session's order.
        $owns = db_item("SELECT id, price FROM order_items
                         WHERE id = '$iid' AND order_id = '$oid' LIMIT 1");
        if (!$owns || ((int)$owns['id'] !== $iid)) continue;

        // A text with no figure in it is no amount: the gift stays as it is
        // and the visitor is told, where 0 or a blank box takes it out.
        if (pg_donation_amount_unreadable($raw)) {
            $lf->mark_error('donations[' . $iid . ']', lang('Please enter an amount.'));
            continue;
        }

        // "1.250,00" / "1,250.00" / "1250,5" all arrive depending on how the
        // visitor types; the site language settles "1.250" vs "1,250".
        $amount = pg_parse_amount($raw);

        // The cart's own currency in a market's cart, else the visitor's
        // display currency divided back into base, rounded (never cut); the
        // figure the box was filled with keeps the stored amount.
        $cents = pg_market_cart_typed_minor($amount, $owns['price']);

        $too_large = ($amount > 0) ? pg_donation_amount_refusal($raw, max(1, $cents)) : '';

        if ($too_large !== '') {
            $lf->mark_error('donations[' . $iid . ']', $too_large);
            continue;
        }

        if ($cents <= 0) {
            remove_order_item($iid);
        } else {
            db("UPDATE order_items SET price = '" . (int)$cents . "'
                WHERE id = '$iid' AND order_id = '$oid'");
        }
        if ($cents != (int)$owns['price']) $changed = true;
    }

    return $changed;
}

/**
 * Keeps what was typed in the cart's boxes when a link of the page takes a
 * line or a gift card off: the script of pg_cart_remove_link_script() posts
 * the changed boxes along with the link. Refusals wait on the form of the
 * screen the visitor comes back to.
 *
 * @param int    $order_id
 * @param array  $post    $_POST
 * @param string $screen  the link's screen value
 * @param int    $leaving the line being removed
 * @return void
 */
function pg_cart_posted_lines_keep($order_id, $post, $screen, $leaving = 0)
{
    if (!isset($post['quantities']) && !isset($post['quantity']) && !isset($post['donations'])) {
        return;
    }

    pg_cart_posted_lines_save(new liveform(($screen === 'express_order') ? 'express_order' : 'shopping_cart'),
        $order_id, $post, array('skip' => (int) $leaving));
}

/**
 * The script of the links that take a line or a gift card off the cart or the
 * payment page: when a quantity or an amount was typed and not sent yet, the
 * link is followed as a post that carries those boxes. Without a change, or
 * without JavaScript, it stays the plain link it is. It also follows the
 * address of an element that is no link (data-pg-remove-href). Once a page.
 *
 * @return string HTML
 */
function pg_cart_remove_link_script()
{
    if (defined('PG_REMOVE_FROM_CART_JS_EMITTED')) return '';
    define('PG_REMOVE_FROM_CART_JS_EMITTED', true);
    return <<<'HTML'
<script>
(function(){
    if (window.__pgRemoveFromCart) return; window.__pgRemoveFromCart = 1;
    // The boxes changed since the page was drawn, without the leaving line's.
    function typed(leaving){
        var boxes = document.querySelectorAll('input[name^="quantities["], input[name^="quantity["], input[name^="donations["]');
        return Array.prototype.filter.call(boxes, function(box){
            var name = /^(?:quantities|quantity|donations)\[(\d+)\]$/.exec(box.name);
            return name && name[1] !== leaving && !box.disabled && box.value !== box.defaultValue
                && box.form && /\/(?:cart_action|shopping_cart|express_order)\.php/.test(box.form.getAttribute('action') || '');
        });
    }
    document.addEventListener('click', function(e){
        if (e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        var t = e.target && e.target.closest && e.target.closest('[data-pg-remove-href], a[href*="/remove_item_from_cart.php?"], a[href*="/remove_gift_card_from_order.php?"]');
        if (!t) return;
        var plain = t.getAttribute('data-pg-remove-href');
        var url = plain || t.getAttribute('href');
        if (!url || url === '#') return;
        var line = /[?&]order_item_id=(\d+)/.exec(url);
        var boxes = typed(line ? line[1] : '');
        if (!boxes.length) {
            if (plain) { e.preventDefault(); window.location.href = url; }
            return;
        }
        e.preventDefault();
        var form = document.createElement('form');
        form.method = 'post';
        form.action = url;
        form.hidden = true;
        boxes.forEach(function(box){
            var field = document.createElement('input');
            field.type = 'hidden';
            field.name = box.name;
            field.value = box.value;
            form.appendChild(field);
        });
        document.body.appendChild(form);
        form.submit();
    });
})();
</script>
HTML;
}
