<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product that requires another one (products.required_product) on the
 * counter's cart: a bottle or keg and its deposit. The required product goes
 * on the cart as a line of its own by the site's rule
 * (pg_required_product_add()): one unit, and only when the order holds none.
 * Unlike the site, the person at the till may take it off, as they see
 * whether the customer brought the empty back; the order's history then says
 * who did.
 *
 * It is added once, when the product that asks for it comes onto the cart,
 * so nothing brings back a line that was taken off: not a second scan, not a
 * quantity, not the completion. An order made through the external API does
 * not come through here and stays as it was sent.
 *
 * Loaded by includes/local_sale.php, not by functions.php.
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
 * What the given products require. One that is inside a set among them is
 * there already and is left out.
 *
 * @param array $product_ids
 * @return array product id => id (the required product), name ('' when it is
 *               no longer in the catalogue)
 */
function pg_counter_requirements(array $product_ids)
{
    $product_ids = array_filter(array_unique(array_map('intval', $product_ids)));

    if (!$product_ids) {
        return array();
    }

    $recycled = pg_schema_has('products', 'recycled') ? " AND rp.recycled = '0'" : '';
    $rows = db_items(
        "SELECT p.id AS product_id, p.required_product, rp.name, rp.short_description
         FROM products p
         LEFT JOIN products rp ON rp.id = p.required_product" . $recycled . "
         WHERE p.id IN (" . implode(', ', $product_ids) . ") AND p.required_product > 0"
    );
    $requirements = array();

    if (!$rows) {
        return $requirements;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');
    $in_sets = pg_required_products_in_sets($product_ids);

    foreach ((array) $rows as $row) {
        if (isset($in_sets[(int) $row['required_product']])) {
            continue;
        }

        $requirements[(int) $row['product_id']] = array('id' => (int) $row['required_product'], 'name' => local_sale_product_label($row));
    }

    return $requirements;
}

/**
 * Tells each cart line which products of the cart ask for it, and what it
 * asks for itself that the cart does not hold. Pure.
 *
 * @param array $lines        cart lines: product_id and the names
 *                            local_sale_product_label() reads
 * @param array $requirements pg_counter_requirements()
 * @return array the lines with required_by (names) and required_missing
 *               (null, or id and name of the product that is not there)
 */
function pg_counter_required_marks(array $lines, array $requirements)
{
    $in_cart = array();
    $asked_by = array();

    foreach ($lines as $line) {
        $product_id = (int) $line['product_id'];
        $in_cart[$product_id] = true;

        if (isset($requirements[$product_id])) {
            $asked_by[$requirements[$product_id]['id']][$product_id] = local_sale_product_label($line);
        }
    }

    foreach ($lines as $index => $line) {
        $product_id = (int) $line['product_id'];
        $required = $requirements[$product_id] ?? null;

        $lines[$index]['required_by'] = array_values($asked_by[$product_id] ?? array());
        $lines[$index]['required_missing'] = (($required !== null) && !isset($in_cart[$required['id']])) ? $required : null;
    }

    return $lines;
}

/**
 * The lines a cart no longer needs once a product left it: the till put them
 * there for that product, nobody changed their quantity, and no line left
 * asks for them. One that goes may have brought another. Pure.
 *
 * @param array $lines        the lines left: id, product_id, quantity
 * @param array $requirements pg_counter_requirements()
 * @param int   $product_id   the product that left
 * @param array $added        line ids the till added => true
 * @return array ids of the lines to take off
 */
function pg_counter_required_leftovers(array $lines, array $requirements, $product_id, array $added)
{
    $leftovers = array();
    $gone = (int) $product_id;

    while (isset($requirements[$gone])) {
        $wanted = $requirements[$gone]['id'];
        $found = null;

        foreach ($lines as $index => $line) {
            $asks = $requirements[(int) $line['product_id']]['id'] ?? 0;

            if (((int) $line['product_id'] === $gone) || (($asks === $wanted) && ((int) $line['product_id'] !== $wanted))) {
                return $leftovers;
            }

            if (((int) $line['product_id'] === $wanted) && ((int) $line['quantity'] === 1) && isset($added[(int) $line['id']])) {
                $found = $index;
            }
        }

        if ($found === null) {
            return $leftovers;
        }

        $leftovers[] = (int) $lines[$found]['id'];
        unset($lines[$found]);
        $gone = $wanted;
    }

    return $leftovers;
}

/**
 * What the till remembers of the required products of the open cart: the
 * lines it added and who took a required product off. It goes with the cart.
 *
 * @param int $order_id the open cart
 * @return array added (line id => true), off (product id => user name)
 */
function pg_counter_required_kept($order_id)
{
    $kept = $_SESSION['ecommerce']['local_sale_required'] ?? null;

    if (!is_array($kept) || ((int) ($kept['cart'] ?? 0) !== (int) $order_id)) {
        return array('added' => array(), 'off' => array());
    }

    return array('added' => (array) $kept['added'], 'off' => (array) $kept['off']);
}

/**
 * @param int   $order_id
 * @param array $kept pg_counter_required_kept()
 */
function pg_counter_required_keep($order_id, array $kept)
{
    $_SESSION['ecommerce']['local_sale_required'] = array('cart' => (int) $order_id, 'added' => $kept['added'], 'off' => $kept['off']);
}

/**
 * The open cart's lines, with the marks of pg_counter_required_marks().
 *
 * @param int $order_id
 * @return array lines, requirements
 */
function pg_counter_required_cart($order_id)
{
    $lines = (array) db_items(
        "SELECT oi.id, oi.product_id, oi.product_name, oi.quantity, p.name, p.short_description
         FROM order_items oi
         LEFT JOIN products p ON p.id = oi.product_id
         WHERE oi.order_id = '" . (int) $order_id . "' AND oi.saved_for_later = '0'
         ORDER BY oi.id"
    );
    $requirements = pg_counter_requirements(array_column($lines, 'product_id'));

    return array('lines' => pg_counter_required_marks($lines, $requirements), 'requirements' => $requirements);
}

/**
 * Why the counter cannot sell a required product now, or '' when it can.
 *
 * @param array|null $product
 * @return string
 */
function pg_counter_required_refusal($product)
{
    if (!$product || ((int) $product['enabled'] !== 1)) {
        return lang('Product not found or is disabled.');
    }

    $refusal = local_sale_product_refusal($product);

    return ($refusal !== '') ? $refusal : local_sale_stock_error($product, 1);
}

/**
 * Puts what a product just added to the cart requires on the cart too, and
 * what that one requires in turn. One that cannot be sold now does not stop
 * the sale, as the person at the till could take it off anyway; they are
 * told.
 *
 * @param array $product id and the names of the product just added
 * @param int   $line_id its line
 * @return array notice (sentences for the operator), level
 */
function pg_counter_required_add($product, $line_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');

    $order_id = local_sale_order_id();
    $kept = pg_counter_required_kept($order_id);
    $in_cart = pg_required_products_held($order_id);
    $notices = array();
    $level = 'success';
    $asking_id = (int) $product['id'];
    $asking = local_sale_product_label($product);

    while ($required = (pg_counter_requirements(array($asking_id))[$asking_id] ?? null)) {
        if (isset($in_cart[$required['id']])) {
            break;
        }

        // Asked for anew: who took it off an earlier product is over.
        unset($kept['off'][$required['id']]);

        if ($required['name'] === '') {
            $level = 'warning';
            $notices[] = lang(array('string' => '{var:1} requires a product that is no longer in the catalog, so nothing was added for it.', 'vars' => array($asking)));
            break;
        }

        $row = db_item("SELECT id, name, short_description, enabled, inventory, inventory_quantity, backorder, gift_card, selection_type, price FROM products WHERE id = '" . $required['id'] . "' LIMIT 1");
        $refusal = pg_counter_required_refusal($row);

        if ($refusal === '') {
            // The line that asks goes along, for the recipient of the new
            // one. The site's own stock check holds whatever passed here: it
            // counts the till's location among the places it sells from.
            $rule = array($required['id'], (int) $line_id);
            $added = local_sale_with_cart(function () use ($rule) {
                return pg_required_product_add(...$rule);
            });
            $refusal = $added ? '' : lang('Product not found or is disabled.');
        }

        if ($refusal !== '') {
            $level = 'warning';
            $notices[] = lang(array('string' => '{var:1} requires {var:2}, which could not be added: {var:3}', 'vars' => array($asking, $required['name'], $refusal)));
            break;
        }

        $line_id = (int) db_value("SELECT id FROM order_items WHERE order_id = '" . (int) $order_id . "' AND product_id = '" . $required['id'] . "' AND added_by_offer = '0' ORDER BY id DESC LIMIT 1");
        $kept['added'][$line_id] = true;
        $in_cart[$required['id']] = true;
        $notices[] = lang(array('string' => '{var:1} requires {var:2}, so {var:2} was added too.', 'vars' => array($asking, $required['name'])));
        $asking_id = $required['id'];
        $asking = $required['name'];
    }

    pg_counter_required_keep($order_id, $kept);

    return array('notice' => implode(' ', $notices), 'level' => $level);
}

/**
 * After a line was taken off the cart: what the till had added for that
 * product goes with it, and a product the cart still requires is noted as
 * taken off by this person.
 *
 * @param int    $order_id
 * @param int    $product_id the product of the line taken off
 * @param string $by         the user name
 * @return string a sentence for the operator, '' when nothing went with it
 */
function pg_counter_required_removed($order_id, $product_id, $by)
{
    $kept = pg_counter_required_kept($order_id);
    $cart = pg_counter_required_cart($order_id);
    $requirements = $cart['requirements'] + pg_counter_requirements(array($product_id));
    $leftovers = pg_counter_required_leftovers($cart['lines'], $requirements, $product_id, $kept['added']);
    $names = array();
    $wanted = array();

    foreach ($cart['lines'] as $line) {
        if (in_array((int) $line['id'], $leftovers, true)) {
            db("DELETE FROM order_items WHERE id = '" . (int) $line['id'] . "' AND order_id = '" . (int) $order_id . "'");
            unset($kept['added'][(int) $line['id']]);
            $names[] = local_sale_product_label($line);
        } elseif (isset($requirements[(int) $line['product_id']])) {
            $wanted[$requirements[(int) $line['product_id']]['id']] = true;
        }
    }

    if (isset($wanted[(int) $product_id])) {
        $kept['off'][(int) $product_id] = (string) $by;
    }

    pg_counter_required_keep($order_id, $kept);

    return $names ? lang(array('string' => 'Removed with it, as no other product in the cart requires it: {var:1}', 'vars' => array(implode(', ', $names)))) : '';
}

/**
 * The required products a cart is about to be sold without, read before the
 * sale is completed.
 *
 * @param int $order_id
 * @return array id, name, asking (names), by (who took it off, '' when it
 *               never was on the cart)
 */
function pg_counter_required_left_out($order_id)
{
    $off = pg_counter_required_kept($order_id)['off'];
    $left_out = array();

    foreach (pg_counter_required_cart($order_id)['lines'] as $line) {
        $missing = $line['required_missing'];

        // One that is no longer in the catalogue has no name to write.
        if (($missing === null) || ($missing['name'] === '')) {
            continue;
        }

        $left_out[$missing['id']]['id'] = $missing['id'];
        $left_out[$missing['id']]['name'] = $missing['name'];
        $left_out[$missing['id']]['asking'][] = local_sale_product_label($line);
        $left_out[$missing['id']]['by'] = (string) ($off[$missing['id']] ?? '');
    }

    return array_values($left_out);
}

/**
 * Writes them to the completed order's history: a line in the Site Log under
 * the person who took the product off, and one in the audit trail, which
 * keeps only the fields that changed: the product asking goes with the other.
 *
 * @param array  $result   pg_local_order_complete()'s result
 * @param array  $left_out pg_counter_required_left_out()
 * @param string $operator the user name of who completed the sale
 */
function pg_counter_required_log($result, array $left_out, $operator)
{
    foreach ($left_out as $product) {
        $asking = implode(', ', array_unique($product['asking']));
        $vars = array((string) $result['order_number'], $product['name'], $asking, $product['by']);

        log_activity(($product['by'] !== '')
            ? pg_log_lang(array('string' => 'Order ({var:1}) was sold at the counter without {var:2}, which is required by {var:3}: {var:4} took it off the sale.', 'vars' => $vars))
            : pg_log_lang(array('string' => 'Order ({var:1}) was sold at the counter without {var:2}, which is required by {var:3}.', 'vars' => $vars)), ($product['by'] !== '') ? $product['by'] : $operator);

        pg_audit('update', 'order', (int) $result['order_id'],
            array('required_product' => $product['name'], 'required_by' => $asking),
            array('required_product' => '', 'required_by' => '') + (($product['by'] !== '') ? array('taken_off_by' => $product['by']) : array()),
            (string) $result['order_number']);
    }
}

/**
 * The words under a cart line's name: which products ask for it, or what it
 * asks for that the cart does not hold. HTML.
 *
 * @param array $line a line of pg_counter_required_marks()
 * @return string
 */
function pg_counter_required_text(array $line)
{
    $text = array();

    if (!empty($line['required_by'])) {
        $text[] = lang(array('string' => 'Required by {var:1}', 'vars' => array(implode(', ', $line['required_by']))));
    }

    if (!empty($line['required_missing']) && ($line['required_missing']['name'] !== '')) {
        $text[] = lang(array('string' => 'Not in the cart: {var:1}, which it requires', 'vars' => array($line['required_missing']['name'])));
    }

    return $text ? '<span class="pg-sale-psub">' . h(implode(' · ', $text)) . '</span>' : '';
}
