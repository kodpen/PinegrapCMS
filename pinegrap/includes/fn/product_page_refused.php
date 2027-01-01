<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An add to cart the server refuses goes back to the product page with what
 * the visitor chose and typed in place: the address of the variant chosen,
 * and the values the designed product page puts back in its boxes. The
 * classic product page reads the same form from the session by itself.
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
 * Where a refused add to cart goes back to: the page its form was on, at the
 * address of the variant chosen when the page of a variant set says which
 * part of its address it was drawn for (drawn_address). The form in the
 * session takes the same address, as liveform drops the values and the error
 * of a form kept for another one.
 *
 * @param liveform $liveform
 * @param string   $address_name products.address_name of the product posted
 * @return string a path of this site
 */
function pg_product_page_refused_path($liveform, $address_name)
{
    $to = pg_stock_notify_return_to(
        pg_safe_redirect_path($liveform->get_field_value('current_url')),
        (string) $liveform->get_field_value('drawn_address'),
        (string) $address_name);

    $liveform->assign_field_value('current_url', $to);

    return $to;
}

/**
 * What a form that was sent back held. Nothing for a form the page did not
 * send, and nothing when the product itself was refused: it is not chosen
 * again. Read before the page's messages are drawn, which empty the form.
 * Pure.
 *
 * @param mixed $fields the form as the session holds it
 * @return array product_id (int, 0 for none); quantity, ship_to and add_name
 *               (string, null when the form had no such box); quantity_error
 *               (bool)
 */
function pg_product_page_typed($fields)
{
    $typed = array('product_id' => 0, 'quantity' => null, 'ship_to' => null, 'add_name' => null, 'quantity_error' => false);

    if (!is_array($fields) || (($fields['__posted'] ?? false) !== true) || !empty($fields['product_id']['error'])) {
        return $typed;
    }

    $product_id = $fields['product_id']['value'] ?? '';

    if (!is_scalar($product_id) || !preg_match('/^[1-9]\d{0,9}\z/', (string) $product_id)) {
        return $typed;
    }

    $typed['product_id'] = (int) $product_id;
    $typed['quantity_error'] = !empty($fields['quantity']['error']);

    foreach (array('quantity', 'ship_to', 'add_name') as $field) {
        if (isset($fields[$field]['value']) && is_scalar($fields[$field]['value'])) {
            $typed[$field] = (string) $fields[$field]['value'];
        }
    }

    return $typed;
}

/**
 * A page's markup with the typed quantity and the new recipient's name back
 * in their boxes. A box left empty keeps the value it was drawn with. Pure.
 *
 * @param string $html
 * @param array  $typed    pg_product_page_typed()
 * @param bool   $new_name whether the list stands on "+ Add new recipient":
 *                         the name's box is hidden otherwise
 * @return string
 */
function pg_product_page_typed_boxes($html, $typed, $new_name)
{
    $html = pg_product_page_typed_box($html, 'quantity', (string) $typed['quantity']);

    if (!$new_name) {
        return $html;
    }

    $html = pg_product_page_typed_box($html, 'add_name', (string) $typed['add_name']);

    return preg_replace_callback('~<input\b[^>]*\bdata-pg-recipient-input="1"[^>]*>~', function ($box) {
        return preg_replace('~(\sstyle=")display:\s*none;?\s*~', '$1', $box[0], 1);
    }, $html);
}

/**
 * @param string $html
 * @param string $name  the box's name
 * @param string $value as typed; '' changes nothing
 * @return string
 */
function pg_product_page_typed_box($html, $name, $value)
{
    if ($value === '') {
        return $html;
    }

    return preg_replace_callback('~<input\b[^>]*\sname="' . preg_quote($name, '~') . '"[^>]*>~', function ($box) use ($value) {
        return preg_replace_callback('~\sname="[^"]*"~', function ($found) use ($value) {
            return $found[0] . ' value="' . h($value) . '"';
        }, preg_replace('~\svalue="[^"]*"~', '', $box[0]), 1);
    }, $html);
}
