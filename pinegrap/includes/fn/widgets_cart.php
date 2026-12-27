<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: System widgets for the shopping cart and quick add.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The software's wording of a button label, in the language the page is drawn
// in and in the site's source language: a cart saved in the designer carries
// the source wording, and a page served in another language still has to
// recognise it as the default the label setting replaces.
function _pg_cart_default_labels($keys)
{
    $labels = array();
    foreach ($keys as $key) {
        $labels[] = lang($key);
        if (function_exists('pg_tr_source_language')) {
            $labels[] = lang(array('string' => $key, 'language' => pg_tr_source_language()));
        }
    }
    return array_values(array_unique($labels));
}

/**
 * The price a shopping cart row strikes through: the product's price, which
 * an offer or a member price may have lowered the row below. A donation's
 * amount is what the visitor chose to give, so a donation below the product's
 * suggested amount is no discount and its row strikes nothing through (the
 * classic cart shows a discount only for a row an offer lowered).
 *
 * @param int             $unit_cents     the row's price
 * @param int|string|null $product_cents  the product's price, null when the product is gone
 * @param string          $selection_type the product's selection type
 * @return int
 */
function _pg_cart_row_reference_cents($unit_cents, $product_cents, $selection_type)
{
    if ($selection_type === 'donation' || $product_cents === null) return (int)$unit_cents;
    return (int)$product_cents;
}

/**
 * The page id the shopping cart and express order widgets record as the
 * visitor's cart page (shopping_cart_page_id, express_order_page_id): the
 * page the address names, else the page being rendered. The home page at the
 * site root has no name in the address; without the fallback a cart there
 * was never recorded, so the cart link and remove_item_from_cart.php went to
 * a cart page seen earlier.
 *
 * @param int|string|null $named_page_id    the page whose name $_GET['page'] holds, 0 when none
 * @param int|string      $rendered_page_id pg_rendered_page()
 * @return int
 */
function _pg_cart_widget_page_id($named_page_id, $rendered_page_id)
{
    $named_page_id = (int)$named_page_id;
    return ($named_page_id > 0) ? $named_page_id : max(0, (int)$rendered_page_id);
}

/**
 * The empty cart's own block: the message as a plain paragraph and a
 * Continue Shopping button to the shop, like the legacy cart page prints a
 * plain paragraph rather than a success alert. A part with no text is left
 * out; with neither part the block is empty.
 *
 * @param string $message  Message text, unescaped.
 * @param string $shop_url Shop address, unescaped; '' for no link.
 * @return string
 */
function pg_cart_empty_state_html($message, $shop_url)
{
    $message = (string)$message;
    $shop_url = (string)$shop_url;
    if ($message === '' && $shop_url === '') {
        return '';
    }
    $html = '<div class="pg-cart-empty text-center py-5">';
    if ($message !== '') {
        $html .= '<p class="text-body-secondary mb-3">' . h($message) . '</p>';
    }
    if ($shop_url !== '') {
        $html .= '<a class="btn btn-primary" href="' . h($shop_url) . '">' . h(lang('Continue Shopping')) . '</a>';
    }
    return $html . '</div>';
}

/**
 * The flags a cart row is shown by: which of a classic layout's two tables
 * it stands in (today's charges, the recurring charges) and which of its
 * controls it draws there, decided as the classic cart decides. A recurring
 * product whose first payment is today stands in both; its quantity and
 * amount are edited in the first only. Pure.
 *
 * @param array $item   a row of the widget's items: 'selection_type',
 *                      'added_by_offer', 'recurring', 'is_recurring' (charged
 *                      later), 'image'
 * @param array $values its row values: '__item_out_of_stock_message',
 *                      '__item_calendar_event_name', '__item_calendar_event_dates'
 * @return array flag => bool
 */
function pg_cart_row_flags($item, $values = array())
{
    $donation = (string)($item['selection_type'] ?? '') === 'donation';
    $offer = !empty($item['added_by_offer']);
    $recurring = !empty($item['recurring']);
    $today = empty($item['is_recurring']);
    $later_donation = $donation && !$today;
    $_cart_row_flags = array(
        'cart_item_today'                       => $today,
        'cart_item_recurring'                   => $recurring,
        'cart_item_recurring_only'              => $recurring && !$today,
        'cart_item_donation'                    => $donation,
        'cart_item_not_donation'                => !$donation,
        'cart_item_added_by_offer'              => $offer,
        'cart_item_quantity_editable'           => !$offer,
        'cart_item_recurring_quantity_fixed'    => $offer || $today,
        'cart_item_recurring_quantity_editable' => !$offer && !$today,
        'cart_item_recurring_donation'          => $later_donation,
        'cart_item_recurring_amount'            => !$later_donation,
        'cart_item_has_image'                   => trim((string)($item['image'] ?? '')) !== '',
        'cart_item_out_of_stock'                => (string)($values['__item_out_of_stock_message'] ?? '') !== '',
        'cart_item_has_calendar_event'          => ((string)($values['__item_calendar_event_name'] ?? '') . (string)($values['__item_calendar_event_dates'] ?? '')) !== '',
    );
    return $_cart_row_flags;
}

/**
 * The cart's flags around its rows that a classic layout's tables and
 * totals are shown by. Pure.
 *
 * @param array  $items          the widget's items (pg_cart_row_flags())
 * @param int    $discount_cents the order's discount
 * @param bool   $offer_code     whether the offer code box is shown (a label,
 *                               a message or a code given)
 * @param string $currency_code  the visitor's currency code
 * @return array flag => bool
 */
function pg_cart_layout_flags($items, $discount_cents, $offer_code, $currency_code)
{
    $today = $today_paid = $recurring = $recurring_paid = false;
    foreach ((array)$items as $item) {
        $rf = pg_cart_row_flags($item);
        $paid = $rf['cart_item_not_donation'];
        if ($rf['cart_item_today']) { $today = true; $today_paid = $today_paid || $paid; }
        if ($rf['cart_item_recurring']) { $recurring = true; $recurring_paid = $recurring_paid || $paid; }
    }
    $_cart_layout_flags = array(
        'has_today_items'             => $today,
        'has_today_non_donations'     => $today_paid,
        'has_recurring_products'      => $recurring,
        'has_recurring_non_donations' => $recurring_paid,
        'has_discount'                => (int)$discount_cents > 0,
        'has_special_offer_code'      => (bool)$offer_code,
        'has_currency_code'           => trim((string)$currency_code) !== '',
    );
    return $_cart_layout_flags;
}

/**
 * The recurring products' amount per payment period, in the order the
 * periods first come: the customer's period where they chose one, else
 * the product's, Monthly when neither is set. Pure.
 *
 * @param array $items the widget's items: 'recurring', 'line_cents',
 *                     'recurring_payment_period', 'payment_period'
 * @return array period => cents
 */
function pg_cart_payment_periods($items)
{
    $out = array();
    foreach ((array)$items as $item) {
        if (empty($item['recurring'])) continue;
        $period = trim((string)($item['recurring_payment_period'] ?? ''));
        if ($period === '') $period = trim((string)($item['payment_period'] ?? ''));
        if ($period === '') $period = 'Monthly';
        $out[$period] = (int)($out[$period] ?? 0) + (int)($item['line_cents'] ?? 0);
    }
    return $out;
}

/**
 * The recurring totals a classic cart lists per payment period, as a table
 * (the payment_periods section). Pure.
 *
 * @param array $amounts period => the amount, already formatted (markup)
 * @return string
 */
function pg_cart_payment_periods_html($amounts)
{
    if (!$amounts) return '';
    $rows = '';
    foreach ($amounts as $period => $amount) {
        $rows .= '<tr><th scope="row" class="text-end w-100">' . h(lang(array('string' => '{var:1} Subtotal:', 'vars' => array(lang((string)$period))))) . '</th>'
            . '<td class="text-end text-nowrap">' . $amount . '</td></tr>';
    }
    return '<table class="table pg-cart-payment-periods"><tbody>' . $rows . '</tbody></table>';
}

/**
 * The elements that take a shopping cart section's place when the designer
 * opens it ("Convert to design elements"), the twin of _sdCartPart(): the
 * applied offers box (pg_cart_applied_offers_html()) and the recurring
 * totals (pg_cart_payment_periods_html()), each around a list of
 * pg_sw_list_cart_rows()'s rows in the markup the section prints. Empty for
 * any other section.
 *
 * @param string $section
 * @return array tree nodes
 */
function pg_cart_part($section)
{
    $list = function ($source, $kids) {
        return array('type' => 'loop_area', 'props' => array('source' => $source), 'children' => $kids);
    };
    $bound = function ($tag, $class, $name, $token) {
        return pg_sw_part_el($tag, $class, $name, array('_bindings' => array('text' => $token)));
    };
    if ($section === 'applied_offers') {
        // One offer or several: the heading in its own words for each.
        $heading = function ($text, $when) {
            return pg_sw_part_el('div', 'fw-semibold small mb-1', lang('Heading'), $when, array(
                pg_sw_part_el('i', 'bi bi-tag-fill me-1', lang('Icon')),
                pg_sw_part_el('span', '', lang('Text'), array('text' => $text)),
            ));
        };
        return array(pg_sw_part_el('div', 'pg-cart-applied-offers alert alert-success py-2 px-3 mb-2', lang('Applied Offers'),
            pg_sw_part_when('__applied_offers_count', 'gt', '0'), array(
                $heading(lang('Applied Offers'), pg_sw_part_when('__applied_offers_count', 'gt', '1')),
                $heading(lang('Applied Offer'), pg_sw_part_when('__applied_offers_count', 'eq', '1')),
                pg_sw_part_el('ul', 'mb-0 ps-3 small', lang('Offers applied to the cart'), array(), array(
                    $list('cart.offers', array($bound('li', '', lang('Offer text'), '__offer_text'))),
                )),
            )));
    }
    if ($section === 'payment_periods') {
        return array(pg_sw_part_el('table', 'table pg-cart-payment-periods', lang('Recurring totals by period'),
            array('_bindings' => array('eo_visible_if' => 'has_recurring_products')), array(
                pg_sw_part_el('tbody', '', lang('Body'), array(), array(
                    $list('cart.periods', array(
                        pg_sw_part_el('tr', '', lang('Payment Period'), array(), array(
                            // The words in an element of their own: the canvas draws a
                            // table cell's children alone, not a sentence it holds.
                            pg_sw_part_el('th', 'text-end w-100', lang('Payment Period'), array('_attrs' => array(array('name' => 'scope', 'value' => 'row'))), array(
                                pg_sw_part_sentence('span', '', lang('Text'), lang('{var:1} Subtotal:'), '__period_name'),
                            )),
                            $bound('td', 'text-end text-nowrap', lang('Subtotal'), '__period_subtotal'),
                        )),
                    )),
                )),
            )));
    }
    return array();
}

/**
 * A row's marked spans (_pg_sw_mark_visibility()) resolved for the row's
 * own flags only: a span under any other flag stays for the surround's
 * pass. Pure.
 *
 * @param string $html  one drawn row
 * @param array  $flags flag => bool (pg_cart_row_flags())
 * @return string
 */
function pg_cart_row_visibility($html, $flags)
{
    if (!is_string($html) || strpos($html, '<!--pg-vis:') === false || !$flags) return $html;
    $names = implode('|', array_map(function ($k) { return preg_quote((string)$k, '/'); }, array_keys($flags)));
    return preg_replace_callback('/<!--pg-vis:(' . $names . '):(\d+)-->(.*?)<!--\/pg-vis:\2-->/s', function ($m) use ($flags) {
        return !empty($flags[$m[1]]) ? pg_cart_row_visibility($m[3], $flags) : '';
    }, $html);
}

/**
 * The cart's further places for its rows: every main loop area after the
 * first (a classic layout lists today's charges and the recurring charges
 * in two tables) is taken out of the tree and a marker
 * (<!--pg-cart-loop-N-->) left in its place. Pure.
 *
 * @param array $node the tree, changed in place
 * @return array the row templates (children) of the places taken out
 */
function pg_cart_extra_loops(&$node)
{
    $seen = 0;
    $out = array();
    _pg_cart_extra_loops_walk($node, $seen, $out);
    return $out;
}

function _pg_cart_extra_loops_walk(&$node, &$seen, &$out)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return;
    foreach ($node['children'] as $i => $child) {
        if (!is_array($child)) continue;
        if (($child['type'] ?? '') === 'loop_area' && !pg_sw_list_is_sourced($child)) {
            if (++$seen > 1) {
                $node['children'][$i] = array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '<!--pg-cart-loop-' . count($out) . '-->'), 'children' => array());
                $out[] = (array)($child['children'] ?? array());
            }
            continue;
        }
        _pg_cart_extra_loops_walk($node['children'][$i], $seen, $out);
    }
}

/**
 * The offer code a cart form was sent with; null when the page has no box.
 *
 * The code box is part of the cart form, so Checkout and Update send it too.
 * A design may show the box twice (one for phones, one for wide screens), so
 * the boxes arrive as a list and the one that differs from the order's code
 * is the one the visitor changed. Case and outer spaces make no difference.
 * A box in a form of its own posts special_offer_code. Pure.
 *
 * @param array       $post   $_POST
 * @param string|null $stored orders.special_offer_code
 * @return string|null
 */
function pg_cart_posted_offer_code($post, $stored)
{
    $boxes = (isset($post['special_offer_codes']) && is_array($post['special_offer_codes']))
        ? $post['special_offer_codes'] : array($post['special_offer_code'] ?? null);
    $boxes = array_map('trim', array_values(array_filter($boxes, 'is_string')));

    foreach ($boxes as $code) {
        if (!pg_offer_codes_same($code, trim((string)$stored))) return $code;
    }

    return $boxes ? $boxes[0] : null;
}

/**
 * Whether a part of the cart tree holds the wired Apply button of the offer
 * code box. Pure.
 */
function _pg_cart_has_apply_button($node)
{
    if (!is_array($node)) return false;
    if (($node['type'] ?? '') === 'component' && ($node['props']['componentType'] ?? '') === 'btn'
        && ($node['props']['_bindings']['action'] ?? '') === 'apply_coupon') return true;
    foreach ((array)($node['children'] ?? array()) as $child) {
        if (_pg_cart_has_apply_button($child)) return true;
    }
    return false;
}

/**
 * The token a shopping cart section's box is filled with, '' for a section
 * the cart does not build. Pure.
 *
 * @param mixed $section the box's _bindings.section
 * @return string
 */
function pg_cart_section_token($section)
{
    $tokens = array(
        'applied_offers'  => '__applied_offers',
        'pending_offers'  => '__pending_offers',
        'quick_add'       => '__quick_add_form',
        'payment_periods' => '__cart_payment_periods_html',
    );

    return (is_string($section) && isset($tokens[$section])) ? $tokens[$section] : '';
}

/**
 * A box bound to a section, holding the section alone: what stood in it was
 * the designer's sample. An empty section takes its box along
 * (pg-hide-if-empty), so no empty card or margin is left. Pure.
 *
 * @param array  $node
 * @param string $token pg_cart_section_token()
 * @return void
 */
function pg_cart_fill_section_box(&$node, $token)
{
    // A section is a box, a form or a table, which none of these may hold.
    if (preg_match('/^(p|h[1-6]|span|a|button|label|ul|ol|dl|table)$/i', (string)($node['props']['tag'] ?? ''))) {
        $node['props']['tag'] = 'div';
    }
    unset($node['props']['text'], $node['props']['_sentence'], $node['props']['_bindings']['text']);
    $node['props']['cssClass'] = trim((string)($node['props']['cssClass'] ?? '') . ' pg-hide-if-empty');
    $node['children'] = array(array('type' => 'content',
        'props' => array('contentType' => 'custom_html', 'html' => '^^' . $token . '^^'), 'children' => array()));
}

/**
 * Walk the cart tree and apply per-node bindings the designer set on btn /
 * input nodes. Recognized bindings:
 *   • component btn _bindings.action='cart_checkout'
 *       → renders as <a href={checkout_url}> with btnText defaulting to
 *         the configured checkout label
 *   • component btn _bindings.action='cart_update'
 *       → renders as <button type=submit name=submit_update_cart form=cart_form>
 *         with btnText defaulting to the configured update label
 *   • semantic input _bindings.value='cart_qty' (inside loop_area)
 *       → during per-row substitution this is replaced by a real qty input
 *         with name="quantities[N]" form=cart_form_id
 *
 * Lets the designer drop a real Bootstrap button (variant, size, icon, etc.)
 * instead of the static `^^__update_button^^` HTML token. Both paths coexist
 * — token-based nodes keep working unchanged.
 */
function _apply_shopping_cart_bindings(&$node, $context)
{
    if (!is_array($node)) return;
    $bindings = (isset($node['props']['_bindings']) && is_array($node['props']['_bindings']))
                    ? $node['props']['_bindings'] : array();

    // ── Component btn: cart_checkout / cart_update ───────────────────────
    // A semantic <button> (a classic layout's own, converted) is wired the
    // same way; its words stay its own.
    $_semantic_btn = isset($node['type']) && $node['type'] === 'semantic'
        && strtolower((string)($node['props']['tag'] ?? '')) === 'button';
    if (isset($node['type']) && ($_semantic_btn || ($node['type'] === 'component'
        && isset($node['props']['componentType']) && $node['props']['componentType'] === 'btn'))
        && isset($bindings['action'])) {
        $action = $bindings['action'];
        if ($_semantic_btn && in_array($action, array('cart_checkout', 'cart_update'), true)) {
            $kept = array();
            foreach ((array)($node['props']['_attrs'] ?? array()) as $a) {
                if (is_array($a) && isset($a['name']) && !in_array($a['name'], array('type', 'name', 'value', 'form', 'formnovalidate'), true)) $kept[] = $a;
            }
            $kept[] = array('name' => 'type',  'value' => 'submit');
            $kept[] = array('name' => 'name',  'value' => ($action === 'cart_checkout') ? 'submit_checkout' : 'submit_update_cart');
            $kept[] = array('name' => 'value', 'value' => '1');
            $kept[] = array('name' => 'form',  'value' => isset($context['cart_form_id']) ? $context['cart_form_id'] : '');
            $kept[] = array('name' => 'formnovalidate', 'value' => '');
            $node['props']['_attrs'] = $kept;
        } elseif ($action === 'cart_checkout') {
            // A submit button of the cart form, like Update: cart_action.php
            // saves what the visitor changed (quantities, donation amounts,
            // gift card and form fields, schedules) and then goes on to the
            // checkout page. A plain link to that page dropped the edits.
            $node['props']['btnElement'] = 'button';
            $node['props']['btnType']    = 'submit';
            unset($node['props']['href']);
            $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                            ? $node['props']['_attrs'] : array();
            $managed  = array('type' => 1, 'name' => 1, 'value' => 1, 'form' => 1, 'formnovalidate' => 1, 'href' => 1);
            $kept     = array();
            foreach ($existing as $a) {
                if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) {
                    $kept[] = $a;
                }
            }
            $kept[] = array('name' => 'name',  'value' => 'submit_checkout');
            $kept[] = array('name' => 'value', 'value' => '1');
            $kept[] = array('name' => 'form',  'value' => isset($context['cart_form_id']) ? $context['cart_form_id'] : '');
            // Required fields are enforced on the checkout page, which says
            // which item they belong to; a browser bubble on a collapsed
            // panel here would just block the button.
            $kept[] = array('name' => 'formnovalidate', 'value' => '');
            $node['props']['_attrs'] = $kept;
            // The label setting also replaces the starter's own wording
            // ("Proceed to Checkout"): the button every new cart carries
            // ignored the setting. Text the designer typed on the canvas wins.
            $_lbl = (string)($context['checkout_button_label'] ?? '');
            if (empty($node['props']['text']) || $node['props']['text'] === 'Click Me'
                || $node['props']['text'] === 'Button'
                || ($_lbl !== '' && in_array($node['props']['text'], _pg_cart_default_labels(array('Proceed to Checkout', 'Checkout')), true))) {
                $node['props']['text'] = ($_lbl !== '') ? $_lbl : lang('Checkout');
            }
        } elseif ($action === 'cart_update') {
            // Submit button against the cart form.
            $node['props']['btnElement'] = 'button';
            $node['props']['btnType']    = 'submit';
            $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                            ? $node['props']['_attrs'] : array();
            // `formnovalidate` is also managed so we can force it on every
            // designer-placed Update button (mirrors the token-emitted button
            // at line 24723). Without it, per-item product-form fields with
            // `required` would block the qty update — see that block's
            // comment for the rationale.
            $managed  = array('type' => 1, 'name' => 1, 'value' => 1, 'form' => 1, 'formnovalidate' => 1);
            $kept     = array();
            foreach ($existing as $a) {
                if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) {
                    $kept[] = $a;
                }
            }
            $kept[] = array('name' => 'name',  'value' => 'submit_update_cart');
            $kept[] = array('name' => 'value', 'value' => '1');
            $kept[] = array('name' => 'form',  'value' => isset($context['cart_form_id']) ? $context['cart_form_id'] : '');
            $kept[] = array('name' => 'formnovalidate', 'value' => '');
            $node['props']['_attrs'] = $kept;
            $_lbl = (string)($context['update_button_label'] ?? '');
            if (empty($node['props']['text']) || $node['props']['text'] === 'Click Me'
                || $node['props']['text'] === 'Button'
                || ($_lbl !== '' && in_array($node['props']['text'], _pg_cart_default_labels(array('Update')), true))) {
                $node['props']['text'] = ($_lbl !== '') ? $_lbl : lang('Update');
            }
        }
    }

    // ── Semantic input: cart_qty (inside loop_area) ──────────────────────
    // Designer placed a real <input> bound to cart_qty. Set the right name /
    // value / form / type attrs so the input becomes a working qty editor.
    // The per-row loop substitutes ^^__item_id^^ / ^^__item_qty^^ tokens so
    // each rendered row gets its own input — the tree node stays a SINGLE
    // real <input> the designer can style, position, and give a label to.
    if (isset($node['type']) && $node['type'] === 'semantic'
        && isset($node['props']['tag']) && $node['props']['tag'] === 'input'
        && isset($bindings['value']) && $bindings['value'] === 'cart_qty') {
        $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                        ? $node['props']['_attrs'] : array();
        $managed  = array('type' => 1, 'name' => 1, 'value' => 1, 'form' => 1, 'min' => 1, 'step' => 1, 'inputmode' => 1, 'autocomplete' => 1);
        $kept     = array();
        foreach ($existing as $a) {
            if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) {
                $kept[] = $a;
            }
        }
        // A number box loses a comma typed in it ("1,5" is sent as 15).
        $kept[] = array('name' => 'type',  'value' => 'text');
        $kept[] = array('name' => 'inputmode', 'value' => 'numeric');
        $kept[] = array('name' => 'autocomplete', 'value' => 'off');
        $kept[] = array('name' => 'name',  'value' => 'quantities[^^__item_id^^]');
        $kept[] = array('name' => 'value', 'value' => '^^__item_qty^^');
        $kept[] = array('name' => 'form',  'value' => isset($context['cart_form_id']) ? $context['cart_form_id'] : '');
        $node['props']['_attrs'] = $kept;
        // Default Bootstrap class if designer hasn't set anything obvious.
        if (empty($node['props']['cssClass'])) {
            $node['props']['cssClass'] = 'form-control form-control-sm';
        }
    }

    // ── Qty stepper buttons: cart_qty_inc / cart_qty_dec ─────────────────
    // Designer placed a <button> bound to one of these actions. We force
    // type="button" (so it doesn't accidentally submit the form) and stamp
    // the `data-pg-qty-action="inc|dec"` data attribute that the global
    // qty-stepper JS handler watches for. The handler finds the nearest
    // qty input inside the same .input-group / .pg-qty-stepper wrapper —
    // or honours an explicit `data-pg-qty-target="<input-id>"` when the
    // designer placed +/- far from the input. Works on both component-btn
    // and semantic-button nodes.
    $is_qty_btn_action = isset($bindings['action'])
        && ($bindings['action'] === 'cart_qty_inc' || $bindings['action'] === 'cart_qty_dec');
    if ($is_qty_btn_action && isset($node['type'])) {
        $qty_dir = ($bindings['action'] === 'cart_qty_inc') ? 'inc' : 'dec';
        $is_btn_target = ($node['type'] === 'semantic'
                            && isset($node['props']['tag'])
                            && in_array($node['props']['tag'], array('button', 'a', 'span', 'i'), true))
                      || ($node['type'] === 'component'
                            && isset($node['props']['componentType'])
                            && $node['props']['componentType'] === 'btn');
        if ($is_btn_target) {
            if (!isset($node['props']['_attrs']) || !is_array($node['props']['_attrs'])) $node['props']['_attrs'] = array();
            // Strip any prior data-pg-qty-action / type entries we manage.
            $managed = array('type' => 1, 'data-pg-qty-action' => 1);
            $kept = array();
            foreach ($node['props']['_attrs'] as $a) {
                if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) {
                    $kept[] = $a;
                }
            }
            // For component btn: rewire to a real <button type="button">.
            if ($node['type'] === 'component') {
                $node['props']['btnElement'] = 'button';
                $node['props']['btnType']    = 'button';
            } else {
                // Semantic button — force type="button" so a parent <form>
                // doesn't submit when the visitor clicks +/-.
                if (isset($node['props']['tag']) && $node['props']['tag'] === 'button') {
                    $kept[] = array('name' => 'type', 'value' => 'button');
                }
            }
            $kept[] = array('name' => 'data-pg-qty-action', 'value' => $qty_dir);
            $node['props']['_attrs'] = $kept;
        }
    }

    // The row's picture says the name the store shows: designs bind it to
    // __item_name, which is the product's code.
    if (($bindings['src'] ?? '') === '__item_image' && ($bindings['alt'] ?? '') === '__item_name') {
        $node['props']['_bindings']['alt'] = '__item_short_description';
    }

    // ── remove_from_cart action — universal per-row remove ─────────────
    // Designer wires `_bindings.action='remove_from_cart'` on any clickable
    // element inside the cart loop_area. Handler is element-aware:
    //   • content[contentType=link]  → sets props.href to per-row token
    //   • semantic <a>                → sets href attr to per-row token
    //   • semantic <button|span|div>  → stamps data-pg-remove-href; the
    //                                    cart widget's inline JS handles
    //                                    the click → navigate.
    // The per-row token `^^__item_remove_url^^` is substituted later by
    // the loop renderer with the actual CSRF-tokenized remove URL.
    if (isset($bindings['action']) && $bindings['action'] === 'remove_from_cart') {
        _eo_name_remove_link($node);
        if (isset($node['type']) && $node['type'] === 'content'
            && isset($node['props']['contentType']) && $node['props']['contentType'] === 'link') {
            $node['props']['href'] = '^^__item_remove_url^^';
        } elseif (isset($node['type']) && $node['type'] === 'semantic') {
            $tag_lc = isset($node['props']['tag']) ? strtolower((string)$node['props']['tag']) : '';
            if (!isset($node['props']['_attrs']) || !is_array($node['props']['_attrs'])) $node['props']['_attrs'] = array();
            if ($tag_lc === 'a') {
                $node['props']['_attrs'] = array_values(array_filter($node['props']['_attrs'], function ($a) {
                    return !(is_array($a) && isset($a['name'])
                              && in_array($a['name'], array('href', 'rel'), true));
                }));
                $node['props']['_attrs'][] = array('name' => 'href', 'value' => '^^__item_remove_url^^');

                // Destructive action link, same as the legacy cart's remove
                // button. Stamped by the server rather than left to the
                // designer: whether a crawler may follow "remove this item" is
                // not a design choice.
                $node['props']['_attrs'][] = array('name' => 'rel', 'value' => 'nofollow');
            } elseif (in_array($tag_lc, array('button', 'span', 'i', 'div'), true)) {
                $node['props']['_attrs'] = array_values(array_filter($node['props']['_attrs'], function ($a) {
                    return !(is_array($a) && isset($a['name'])
                              && in_array($a['name'], array('data-pg-remove-href', 'role', 'type'), true));
                }));
                $node['props']['_attrs'][] = array('name' => 'data-pg-remove-href', 'value' => '^^__item_remove_url^^');
                $node['props']['_attrs'][] = array('name' => 'role', 'value' => 'button');
                if ($tag_lc === 'button') {
                    $node['props']['_attrs'][] = array('name' => 'type', 'value' => 'button');
                }
            }
        }
    }

    // ── Semantic form: coupon_form ────────────────────────────────────────
    // Designer places a real <form> + <input> + button so the coupon UI is
    // styleable end-to-end. We rewrite the form's action/method via _attrs
    // and inject a hidden token field + send_to + page_id as children so
    // cart_action.php can read them on POST.
    if (isset($node['type']) && $node['type'] === 'semantic'
        && isset($node['props']['tag']) && $node['props']['tag'] === 'form'
        && isset($bindings['action']) && $bindings['action'] === 'coupon_form') {
        $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                        ? $node['props']['_attrs'] : array();
        $managed  = array('action' => 1, 'method' => 1);
        $kept     = array();
        foreach ($existing as $a) {
            if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) {
                $kept[] = $a;
            }
        }
        $kept[] = array('name' => 'action', 'value' => isset($context['cart_action_url']) ? $context['cart_action_url'] : '');
        $kept[] = array('name' => 'method', 'value' => 'post');
        $node['props']['_attrs'] = $kept;
        // Inject hidden CSRF + send_to + page_id as the FIRST child if not
        // already there. Marker `_pg_coupon_hidden` prevents duplicates on
        // subsequent render passes.
        $has_hidden = false;
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $ch) {
                if (is_array($ch) && isset($ch['type']) && $ch['type'] === 'content'
                    && isset($ch['props']['contentType']) && $ch['props']['contentType'] === 'custom_html'
                    && isset($ch['props']['_pg_coupon_hidden'])) {
                    $has_hidden = true; break;
                }
            }
        }
        if (!$has_hidden) {
            $hidden_node = array(
                'type'     => 'content',
                'props'    => array(
                    'contentType' => 'custom_html',
                    'html'        => (function_exists('get_token_field') ? get_token_field() : '')
                                   . '<input type="hidden" name="send_to" value="'
                                   . h(isset($context['request_uri']) ? $context['request_uri'] : '') . '">'
                                   . '<input type="hidden" name="page_id" value="'
                                   . (isset($context['page_id']) ? (int)$context['page_id'] : 0) . '">',
                    '_pg_coupon_hidden' => true,
                ),
                'children' => array(),
            );
            if (!isset($node['children']) || !is_array($node['children'])) $node['children'] = array();
            array_unshift($node['children'], $hidden_node);
        }
        // Its box and Apply button belong to the cart form (below). With a
        // button of the design's own the box stays in this form, the only
        // one that button sends.
        if (!_pg_cart_has_apply_button($node)) $context['coupon_own_form'] = true;
    }

    // ── Semantic input: coupon_code ──────────────────────────────────────
    // Sets the name + the current value so the field round-trips after a
    // failed apply attempt. The form attribute makes the box part of the cart
    // form, so a code typed and not applied goes with Checkout and Update.
    if (isset($node['type']) && $node['type'] === 'semantic'
        && isset($node['props']['tag']) && $node['props']['tag'] === 'input'
        && isset($bindings['value']) && $bindings['value'] === 'coupon_code') {
        $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                        ? $node['props']['_attrs'] : array();
        $managed  = array('type' => 1, 'name' => 1, 'value' => 1, 'form' => 1);
        $kept     = array();
        foreach ($existing as $a) {
            if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) {
                $kept[] = $a;
            }
        }
        $kept[] = array('name' => 'type',  'value' => 'text');
        if (empty($context['coupon_own_form'])) {
            $kept[] = array('name' => 'name', 'value' => 'special_offer_codes[]');
            $kept[] = array('name' => 'form', 'value' => isset($context['cart_form_id']) ? $context['cart_form_id'] : '');
        } else {
            $kept[] = array('name' => 'name', 'value' => 'special_offer_code');
        }
        $kept[] = array('name' => 'value', 'value' => isset($context['special_offer_code']) ? $context['special_offer_code'] : '');
        $node['props']['_attrs'] = $kept;
        if (empty($node['props']['cssClass'])) {
            $node['props']['cssClass'] = 'form-control';
        }
    }

    // ── A box bound to a section ─────────────────────────────────────────
    // The box stays as the designer made it, with its classes, "Hide on"
    // and conditions, and what the widget builds stands in place of its
    // content (as _eo_apply_section_bindings() fills Express Order's). The
    // content is known only after the cart is read, so its token waits here.
    if (isset($node['type'], $bindings['section']) && $node['type'] === 'semantic'
        && pg_cart_section_token($bindings['section']) !== '') {
        pg_cart_fill_section_box($node, pg_cart_section_token($bindings['section']));
        return;
    }

    // ── Component btn: apply_coupon ──────────────────────────────────────
    // Drives `submit_special_offer_code=1`, from the cart form like the box.
    // `formnovalidate` for the same reason as on Update: a product's required
    // field must not hold back the code.
    if (isset($node['type']) && $node['type'] === 'component'
        && isset($node['props']['componentType']) && $node['props']['componentType'] === 'btn'
        && isset($bindings['action']) && $bindings['action'] === 'apply_coupon') {
        $node['props']['btnElement'] = 'button';
        $node['props']['btnType']    = 'submit';
        $existing = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs']))
                        ? $node['props']['_attrs'] : array();
        $managed  = array('type' => 1, 'name' => 1, 'value' => 1, 'form' => 1, 'formnovalidate' => 1);
        $kept     = array();
        foreach ($existing as $a) {
            if (is_array($a) && isset($a['name']) && !isset($managed[$a['name']])) {
                $kept[] = $a;
            }
        }
        $kept[] = array('name' => 'name',  'value' => 'submit_special_offer_code');
        $kept[] = array('name' => 'value', 'value' => '1');
        $kept[] = array('name' => 'form',  'value' => isset($context['cart_form_id']) ? $context['cart_form_id'] : '');
        $kept[] = array('name' => 'formnovalidate', 'value' => '');
        $node['props']['_attrs'] = $kept;
        if (empty($node['props']['text']) || $node['props']['text'] === 'Click Me' || $node['props']['text'] === 'Button') {
            $node['props']['text'] = (($context['special_offer_code_label'] ?? '') !== '') ? $context['special_offer_code_label'] : lang('Apply');
        }
    }

    // ── Gift card controls (the cart.item_gift_cards list) ──────────────
    // What a control sends and whether it is required are the system's
    // (pg_sw_cart_gift_card_control()); a card without its required
    // recipient control gets it back.
    if (pg_sw_list_is_sourced($node) && $node['props']['source'] === 'cart.item_gift_cards') {
        pg_sw_cart_gift_card_restore($node);
    }
    if (isset($bindings['value']) && pg_sw_cart_gift_card_control_spec($bindings['value']) !== null) {
        pg_sw_cart_gift_card_control($node, isset($context['cart_form_id']) ? (string)$context['cart_form_id'] : '');
    }

    // ── Product form controls (the cart.item_form_fields list) ──────────
    // The same split: names, values, limits and whether a field is required
    // are the system's, row by row (pg_sw_cart_form_control()); a field box
    // without one of its controls gets it back.
    if (pg_sw_list_is_sourced($node) && $node['props']['source'] === 'cart.item_form_fields') {
        pg_sw_cart_form_restore($node);
    }
    if (isset($bindings['value']) && pg_sw_cart_form_control_kind($bindings['value']) !== '') {
        pg_sw_cart_form_control($node, isset($context['cart_form_id']) ? (string)$context['cart_form_id'] : '');
    }

    // ── Recurring schedule controls (the cart.item_schedule list) ───────
    // The same split: the names, values and the gateway's rules are the
    // system's (pg_sw_cart_schedule_control()); a schedule without a
    // control the gateway requires gets it back.
    if (pg_sw_list_is_sourced($node) && $node['props']['source'] === 'cart.item_schedule') {
        pg_sw_cart_schedule_restore($node, pg_cart_schedule_rules());
    }
    if (isset($bindings['value']) && pg_sw_cart_schedule_control_spec($bindings['value']) !== null) {
        pg_sw_cart_schedule_control($node, isset($context['cart_form_id']) ? (string)$context['cart_form_id'] : '', pg_cart_schedule_rules());
    }

    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) {
            if (is_array($child)) _apply_shopping_cart_bindings($child, $context);
        }
        unset($child);
        pg_sw_cart_gift_card_label_for($node);
        pg_sw_form_label_for($node, array_keys(pg_sw_cart_form_control_tags()));
    }
}

// Render a 'shopping_cart' system widget. Reads the current session cart
// (via $_SESSION['ecommerce']['order_id']), iterates order_items in loop_area,
// and exposes the full set of cart tokens used by the designer template.
//
// Static tokens — summary numbers (currency-formatted; do NOT h() these):
//   ^^__cart_subtotal^^, ^^__cart_tax^^, ^^__cart_surcharge^^,
//   ^^__cart_discount^^, ^^__cart_shipping^^, ^^__cart_total^^,
//   ^^__cart_count^^, ^^__has_shippable_item^^
// Static tokens — labels / messages (text):
//   ^^__shopping_cart_label^^, ^^__quick_add_label^^,
//   ^^__special_offer_code_label^^, ^^__special_offer_code_message^^,
//   ^^__update_button_label^^, ^^__checkout_button_label^^,
//   ^^__empty_message^^, ^^__reference_code^^, ^^__special_offer_code^^,
//   ^^__checkout_url^^
// Static tokens — pre-built HTML (already markup):
//   ^^__special_offer_code_form^^, ^^__update_button^^, ^^__checkout_button^^,
//   ^^__applied_offers^^,
//   ^^__quick_add_form^^     quick-add box (own <form>) for the product group
//                            chosen in the settings panel. Empty when unset.
//                            Also available as section binding 'quick_add'.
//   ^^__pending_offers^^     claimable "gift with purchase" block. Carries its
//                            OWN <form> → must sit OUTSIDE the cart-update
//                            form (nested forms are dropped by the parser).
//                            Also available as section binding 'pending_offers'.
// Static tokens — notices (plain text):
//   ^^__tax_shipping_notice^^  "Vergi ve kargo ödeme adımında hesaplanacaktır."
//                              Names only what is actually still unknown; empty
//                              on an all-digital cart at a tax-free site.
// Loop tokens (per item):
//   ^^__item_name^^, ^^__item_qty^^, ^^__item_qty_input^^,
//   ^^__item_price^^, ^^__item_total^^, ^^__item_image^^,
//   ^^__item_url^^, ^^__item_remove_url^^
// Loop tokens — row kind (drives which control the qty column shows):
//   ^^__item_is_donation^^      selection_type='donation' → the qty control is
//                               a currency amount box (donations[<id>]), and
//                               the row has no meaningful unit price
//   ^^__item_added_by_offer^^   order_items.added_by_offer → qty is printed,
//                               not editable (the offer owns the quantity)
// Loop tokens — stock:
//   ^^__item_has_low_stock^^, ^^__item_stock_warning^^,
//   ^^__item_inventory_quantity^^, ^^__item_out_of_stock^^,
//   ^^__item_out_of_stock_message^^ (product's own WYSIWYG message, inlined)
//   ^^__item_preorder_label^^ ("Pre-order, ships from <date>" or empty)
//   ^^__item_customer_quantity_label^^ (the product's most for one customer
//                               over all of their orders, or empty)
//
// Architecture notes:
//   • A single empty <form id="pg-cart-form-wN"> is rendered up front; every
//     qty input + the Update button reference it via the HTML5 `form` attr.
//     This avoids nesting other forms (coupon) inside the cart-update form.
//   • Currency-bearing tokens are emitted RAW (not h()'d) because
//     VISITOR_CURRENCY_SYMBOL may be an HTML entity ("&#8378;") and
//     htmlspecialchars would double-encode it.
//   • Next-page redirect picks shipping vs. no-shipping target based on
//     whether the cart has at least one shippable item.
//
// Note: requires ECOMMERCE to be active. Returns empty if ECOMMERCE is off.
function _render_system_widget_shopping_cart($tree_json, $widget_id, $cfg = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    // The order this visitor has just placed; the only part drawn while the
    // shop is off.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/completed_order_line.php');
    $_pg_cart_received = pg_completed_order_line();

    if (!defined('ECOMMERCE') || ECOMMERCE !== true) return pg_completed_order_line_boxed($_pg_cart_received);

    // Register the cart page for legacy callers (initialize_recipients,
    // remove_item_from_cart redirects, etc.) so the back/forward navigation
    // through the checkout flow keeps working. $_pg_cart_pid is reused
    // further down by the hidden page_id fields on the coupon + update
    // forms — those fields are what shopping_cart.php's POST handler reads
    // to look up properties for this cart page.
    // A page reached without its name (the home page at the site root) is
    // the page being rendered, as for the express order widget.
    $_pg_cart_pid = _pg_cart_widget_page_id(
        isset($_GET['page']) ? db_value("SELECT page_id FROM page WHERE page_name = '" . e((string)$_GET['page']) . "' LIMIT 1") : 0,
        pg_rendered_page()
    );
    if ($_pg_cart_pid > 0) {
        $_SESSION['ecommerce']['shopping_cart_page_id'] = $_pg_cart_pid;
        unset($_SESSION['ecommerce']['express_order_page_id']);
    }

    // ── POST-handling moved to cart_action.php ─────────────────────────────
    // The cart-update + coupon forms now POST to /software/cart_action.php
    // which processes the mutation and 302-redirects back. Handling POST in
    // the widget render itself was unreliable: PHP output buffering inside
    // the page-render pipeline made `header('Location: …')` race the page
    // string-builder, and the visitor saw the "form yeniden gönderme" prompt
    // on F5. The dedicated handler runs in a clean request lifecycle so the
    // redirect always fires.
    //
    // We still need a liveform handle for inventory checks below — it shares
    // the 'shopping_cart' name so notices set by cart_action.php on the
    // PREVIOUS request flow into this render.
    $_pg_cart_form_lf = class_exists('liveform') ? new liveform('shopping_cart') : null;

    // Saved-cart link restore: visitor came from `/Sepet?r=REFERENCE_CODE`
    // (their previous session\'s saved cart). Swap session order_id BEFORE
    // initialize_order() runs.
    if (function_exists('_eo_restore_cart_from_reference_code')) {
        _eo_restore_cart_from_reference_code();
    }

    // A link whose cart was ordered or removed meanwhile says so.
    if (pg_preview_as_may_write()) {
        pg_cart_link_note_add($_pg_cart_form_lf);
        pg_checkout_gone_tell($_pg_cart_form_lf);
    }

    // Make sure offers/prices/inventory checks have run for this cart so the
    // discount / shipping / tax computed below reflect the latest state.
    // initialize_order() only runs for an order already in the session (it
    // binds it to a visitor who signed in since): viewing the cart must not
    // create one. Like the legacy cart, the first real write does
    // (cart_action.php, add_to_cart.php); every signed-out open, bots
    // included, used to leave an empty incomplete order behind.
    // A background render (the designer's Preview) reads the order as it
    // stands: the session's order is the operator's own cart there.
    $_pg_cart_write = pg_preview_as_may_write();
    if ($_pg_cart_write && function_exists('initialize_order') && !empty($_SESSION['ecommerce']['order_id'])) initialize_order(true);
    // The product's minimum and maximum quantity and the calendar event's
    // places are checked around the stock, as the legacy cart does: left to
    // the submit, the cart showed and totalled a quantity the payment step
    // then refused.
    // The visitor is back at the cart: units held for a payment they left
    // (includes/fn/stock_holds.php) are freed for other checkouts before the
    // stock is checked, as get_shopping_cart.php does; a submit holds them
    // again.
    if ($_pg_cart_write) pg_stock_hold_release((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
    if ($_pg_cart_write && function_exists('check_quantity') && $_pg_cart_form_lf) check_quantity($_pg_cart_form_lf);
    if ($_pg_cart_write && function_exists('check_inventory') && $_pg_cart_form_lf) check_inventory($_pg_cart_form_lf);
    if ($_pg_cart_write && function_exists('check_reservations') && $_pg_cart_form_lf) check_reservations($_pg_cart_form_lf);
    if ($_pg_cart_write && function_exists('update_order_item_prices')) update_order_item_prices();
    // The code a link left in the session (?o=, an affiliate's or a referral
    // link) goes onto the order, as the classic cart page does.
    if ($_pg_cart_write) pg_cart_take_session_offer_code();
    // Capture offers result so the cart widget can render upsell banners
    // (e.g. "Spend ₺X more, get free shipping") and an applied-offers
    // summary. Same data shape express_order uses.
    $_pg_cart_offers = ($_pg_cart_write && function_exists('apply_offers_to_cart')) ? apply_offers_to_cart() : array();
    if (!is_array($_pg_cart_offers)) $_pg_cart_offers = array();

    // ── Decode + split widget tree ────────────────────────────────────────
    // We delay rendering the static_html until AFTER we've also processed any
    // cfg-injected forms (coupon, update, quick-add) so widget-defined token
    // placeholders pick up the live HTML.
    $tree_decoded = json_decode($tree_json, true);
    if (!is_array($tree_decoded)) return '';

    // Cart action URL (dedicated POST handler) — needed in the bindings
    // context so coupon_form / cart_update buttons point at the right place.
    // Computed here (not later with the form HTML strings) because the
    // bindings pass runs before the form HTML is built.
    $output_base_for_action  = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $software_dir_for_action = defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software';
    $cart_action_url         = $output_base_for_action . $software_dir_for_action . '/cart_action.php';

    // No checkout target configured → the "Ödemeye Geç" button renders as
    // href="#" and does nothing when clicked, with no explanation anywhere.
    // That silent dead end reads like a code bug when it is a missing setting.
    // Surface it through the widget's message area, but only to staff
    // (role < 3): a customer can't fix it and shouldn't be shown site config
    // problems, while the operator is told exactly what to set.
    //
    // Raised HERE, before the messages node is rendered a few lines down —
    // liveform messages are consumed at render time, so anything added after
    // that point would not appear until the NEXT page load.
    //
    // Only fires when BOTH targets are missing (config and session fallback
    // alike), which is unambiguous. The narrower "shipping page unset while
    // the cart holds a shippable item" case needs the item loop and so can't
    // be detected this early.
    if ($_pg_cart_form_lf
        && defined('USER_LOGGED_IN') && USER_LOGGED_IN
        && defined('USER_ROLE') && USER_ROLE < 3
        && (int)(isset($cfg['next_page_id_with_shipping'])    ? $cfg['next_page_id_with_shipping']    : 0) <= 0
        && (int)(isset($cfg['next_page_id_without_shipping']) ? $cfg['next_page_id_without_shipping'] : 0) <= 0
        && empty($_SESSION['ecommerce']['shipping_address_and_arrival_page_id'])
        && empty($_SESSION['ecommerce']['billing_information_page_id'])) {
        $_pg_cart_form_lf->add_warning(lang(
            'Checkout page is not set, so the checkout button has nowhere to go. Set the billing information page (and the shipping page when the cart contains shippable items) in the e-commerce settings.'
        ));
    }

    // ── Empty cart ─────────────────────────────────────────────────────────
    // Decided before the messages node is drawn (it consumes the liveform):
    // the notice added after it only surfaced on the NEXT page — on a first
    // visit the empty cart said nothing, and a later page said "your cart is
    // empty" out of the blue. A tree that does not use the has_items flag
    // has nothing but empty labels, a ₺0.00 summary, a saved-cart link and a
    // checkout button to show for an empty cart; like the legacy cart it
    // shows the message alone, as a plain paragraph with a Continue Shopping
    // link to the shop (not as a success notice). The Messages area keeps
    // only what the last action left, such as "the item was removed".
    // The Preview's case "Empty" draws the cart with no order.
    $_pg_cart_oid   = pg_preview_as_flag('empty') ? 0 : (int)($_SESSION['ecommerce']['order_id'] ?? 0);
    $_pg_cart_empty = ($_pg_cart_oid <= 0)
        || ((int)db_value("SELECT COUNT(*) FROM order_items WHERE order_id = '" . $_pg_cart_oid . "'" . pg_order_item_active_sql()) === 0);
    if ($_pg_cart_empty) {
        $_pg_cart_empty_msg = (string)(isset($cfg['empty_message']) ? $cfg['empty_message'] : lang('Your cart is empty.'));
        if (strpos(pg_sw_cond_tree_json((string)$tree_json), '"has_items"') === false && function_exists('_pg_sw_render_message_only')) {
            // The legacy empty cart still offers the quick add box.
            $_pg_cart_qa_gid = (int)(isset($cfg['quick_add_product_group_id']) ? $cfg['quick_add_product_group_id'] : 0);
            $_pg_cart_qa_html = ($_pg_cart_qa_gid > 0)
                ? _pg_render_quick_add($_pg_cart_qa_gid,
                    (string)(isset($cfg['quick_add_label']) ? $cfg['quick_add_label'] : lang('Quick Add')),
                    $cart_action_url,
                    function_exists('get_request_uri') ? get_request_uri() : (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/'))
                : '';
            $_pg_cart_shop_url = function_exists('pg_wishlist_widget_shop_url') ? (string)pg_wishlist_widget_shop_url(0) : '';
            return _pg_sw_render_message_only($tree_decoded, 'shopping_cart', '', 'notice',
                $_pg_cart_received . pg_cart_empty_state_html($_pg_cart_empty_msg, $_pg_cart_shop_url)
                . ($_pg_cart_qa_html !== '' ? '<div class="pg-cart-quick-add-auto mb-3">' . $_pg_cart_qa_html . '</div>' : ''));
        }
        if ($_pg_cart_form_lf && $_pg_cart_empty_msg !== '') {
            $_pg_cart_form_lf->add_notice(h($_pg_cart_empty_msg));
        }
    }

    // A signed-in customer below their contact group's minimum order value is
    // told before checkout, with the words the refusal at submit uses
    // (includes/fn/minimum_order.php); added before the messages are drawn.
    if ($_pg_cart_form_lf && !$_pg_cart_empty) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');
        $_pg_cart_minimum = pg_minimum_order_check(pg_minimum_order_customer(), (int) round((float) get_order_subtotal()), 1.0, 'cart');
        if (!$_pg_cart_minimum['ok']) {
            pg_minimum_order_add_warning_once($_pg_cart_form_lf, $_pg_cart_minimum['message']);
        }
    }

    // Per-widget messages safety net — same pattern as the other system widgets.
    if (function_exists('_pg_inject_messages_node')) {
        _pg_inject_messages_node($tree_decoded, 'shopping_cart');
    }

    // Inject upsell offers as a custom_html content node right after the
    // messages node so the alert renders INSIDE the cart widget\'s message
    // area (not as a floating banner before the widget container).
    // _pg_inject_html_after_messages walks the tree, finds the messages
    // content node, and splices a sibling node directly after it.
    $_pg_cart_upsell_html = (function_exists('_eo_render_upsell_offers') && !empty($_pg_cart_offers['upsell_offers']))
        ? _eo_render_upsell_offers($_pg_cart_offers['upsell_offers'])
        : '';
    if ($_pg_cart_upsell_html !== '') {
        _pg_inject_html_after_messages($tree_decoded,
            '<div class="pg-cart-upsell-auto mb-3">' . $_pg_cart_upsell_html . '</div>');
    }
    // What a quantity of timed access gives.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');
    _pg_inject_html_after_messages($tree_decoded, pg_order_access_quantity_line($_SESSION['ecommerce']['order_id'] ?? 0));
    // Put in last, so it stands above the upsell offers.
    if ($_pg_cart_received !== '') {
        _pg_inject_html_after_messages($tree_decoded, $_pg_cart_received);
    }

    // Cart bindings pass — converts designer-placed btn / input nodes with
    // `_bindings.action='cart_checkout'`, `_bindings.action='cart_update'`,
    // `_bindings.value='cart_qty'` into the right submit/href/form attrs.
    // Lets the designer drop a real Bootstrap button/input where they want
    // (instead of the static `^^__update_button^^` HTML token). Both styles
    // work side-by-side — token nodes keep rendering as before.
    // checkout_url + button labels are unknown at this point, so we pass
    // token placeholders that the static_values substitution swaps later.
    _apply_shopping_cart_bindings($tree_decoded, array(
        'checkout_url'             => '^^__checkout_url^^',
        'checkout_button_label'    => isset($cfg['checkout_button_label'])    ? (string)$cfg['checkout_button_label']    : '',
        'update_button_label'      => isset($cfg['update_button_label'])      ? (string)$cfg['update_button_label']      : '',
        'special_offer_code_label' => isset($cfg['special_offer_code_label']) ? (string)$cfg['special_offer_code_label'] : '',
        // Coupon binding context — cart_action_url is the dedicated POST
        // handler that processes coupon/qty submits + redirects.
        // request_uri is the send_to value the handler uses for the redirect.
        // The special_offer_code token placeholder is replaced during
        // static_values substitution.
        'request_uri'              => function_exists('get_request_uri') ? get_request_uri() : (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/'),
        'cart_action_url'          => $cart_action_url,
        'page_id'                  => isset($_pg_cart_pid) ? (int)$_pg_cart_pid : 0,
        'special_offer_code'       => '^^__special_offer_code^^',
        'cart_form_id'             => 'pg-cart-form-w' . (int)$widget_id,
    ));

    // The messages node prints and CONSUMES the 'shopping_cart' liveform when
    // the static tree is drawn a few lines down — before the item rows are
    // built. The gift-card and recurring-schedule blocks in those rows
    // re-fill the visitor's rejected values and mark the rejected fields, so
    // the fields are copied out first; the copy answers the three questions
    // the row builders ask and nothing ever consumes it.
    $_pg_cart_lf_snapshot = new pg_liveform_snapshot(
        ($_pg_cart_form_lf && isset($_SESSION['software']['liveforms']['shopping_cart'][0])
            && is_array($_SESSION['software']['liveforms']['shopping_cart'][0]))
            ? $_SESSION['software']['liveforms']['shopping_cart'][0] : array()
    );

    // The tree is drawn before the items are read, so visibility bindings
    // (the recurring summary shows only for a cart with a subscription) are
    // marked here and resolved once the totals are known.
    _pg_sw_mark_visibility($tree_decoded);

    // The Total holds the stored shipping cost: a saved layout that names it
    // nowhere gets a row for it.
    pg_cart_add_shipping_row($tree_decoded);
    $_pg_cart_names_shipping = pg_sw_placed($tree_decoded, '__cart_shipping');

    // What a subscription charges after today, above the Checkout button of
    // a layout that places the notice nowhere.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/renewal_words.php');
    pg_renewal_place($tree_decoded);
    $_pg_cart_renewals = '';

    // A classic layout lists the rows in two tables: the second place is
    // drawn row by row with the first.
    $_cart_extra_tpl = array();
    foreach (pg_cart_extra_loops($tree_decoded) as $_k => $_kids) {
        $_cart_extra_tpl[$_k] = '';
        foreach ($_kids as $_kid) $_cart_extra_tpl[$_k] .= _render_tree_node($_kid, 0, 0);
    }
    $_cart_extra_rows = array_fill_keys(array_keys($_cart_extra_tpl), '');

    $split = _split_widget_tree($tree_decoded);

    if ($split['loop_children'] === null) {
        $loop_template = trim(_render_tree_node($tree_decoded, 0, 0));
        $static_html   = '';
    } else {
        $loop_template = '';
        foreach ($split['loop_children'] as $child) {
            $loop_template .= _render_tree_node($child, 0, 0);
        }
        $loop_template = trim($loop_template);
        $static_html   = trim(_render_tree_node($split['static_tree'], 0, 0));
    }

    $output_base  = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $software_dir = defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software';
    $request_uri  = function_exists('get_request_uri') ? get_request_uri() : (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/');

    // ── Currency symbol ────────────────────────────────────────────────────
    // Important: VISITOR_CURRENCY_SYMBOL may be either a literal unicode glyph
    // (e.g. ₺) OR an HTML entity string (e.g. &#8378;) — the legacy convention
    // is documented in prepare_price_for_output(). We must NEVER pass the
    // symbol through htmlspecialchars() because that would double-encode the
    // entity form (& → &amp;) and the visitor sees the raw `&#8378;299.95`
    // string. The numeric portion of the price is digits + . + , so it's
    // already HTML-safe; we concatenate the symbol AS-IS.
    $currency_symbol = defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '$';
    if (!empty($cfg['currency']) && is_string($cfg['currency'])) {
        $currency_symbol = $cfg['currency'];
    }
    $_cart_currency_code = defined('VISITOR_CURRENCY_CODE_FOR_OUTPUT') ? (string)VISITOR_CURRENCY_CODE_FOR_OUTPUT : '';
    $fmt_money = function ($cents) use ($currency_symbol) {
        // Pinegrap stores money as integer cents in the base currency; shown
        // in the visitor's currency, the site language decides the separators
        // and the symbol goes first (pg_visitor_money()).
        return pg_visitor_money(((int)$cents) / 100, $currency_symbol);
    };

    // ── Cart settings (from cfg, with sensible defaults) ───────────────────
    $shopping_cart_label    = (string)(isset($cfg['shopping_cart_label'])    ? $cfg['shopping_cart_label']    : lang('Shopping Cart'));
    $quick_add_label        = (string)(isset($cfg['quick_add_label'])        ? $cfg['quick_add_label']        : lang('Quick Add'));
    $quick_add_group_id     = (int)(isset($cfg['quick_add_product_group_id']) ? $cfg['quick_add_product_group_id'] : 0);
    $special_offer_lbl      = (string)(isset($cfg['special_offer_code_label']) ? $cfg['special_offer_code_label'] : lang('Special Offer Code'));
    $special_offer_msg      = (string)(isset($cfg['special_offer_code_message']) ? $cfg['special_offer_code_message'] : '');
    $update_button_label    = (string)(isset($cfg['update_button_label'])    ? $cfg['update_button_label']    : lang('Update'));
    $checkout_button_label  = (string)(isset($cfg['checkout_button_label'])  ? $cfg['checkout_button_label']  : lang('Checkout'));
    $next_pid_with_ship     = (int)(isset($cfg['next_page_id_with_shipping']) ? $cfg['next_page_id_with_shipping'] : 0);
    $next_pid_no_ship       = (int)(isset($cfg['next_page_id_without_shipping']) ? $cfg['next_page_id_without_shipping'] : 0);
    $empty_message          = (string)(isset($cfg['empty_message'])          ? $cfg['empty_message']     : lang('Your cart is empty.'));

    // Persist next-page ids in session for legacy callers (remove_item_from_cart,
    // shopping_cart.php submit handler) that read these slots.
    if ($next_pid_with_ship > 0) {
        $_SESSION['ecommerce']['shipping_address_and_arrival_page_id'] = $next_pid_with_ship;
    }
    if ($next_pid_no_ship > 0) {
        $_SESSION['ecommerce']['billing_information_page_id'] = $next_pid_no_ship;
    }

    // ── Resolve the active order + summary fields ──────────────────────────
    // CRITICAL: orders.subtotal/tax/total/etc. are NOT updated until checkout
    // submission. Reading them here always returned 0 — the user reported the
    // entire summary panel showing zeros even with items in the cart.
    //
    // Compute LIVE instead:
    //   • subtotal       → sum(price * quantity) from order_items (cents)
    //   • discount       → $_SESSION['ecommerce']['order_discount'] in cents
    //                      (set by apply_offers_to_cart when an order-level
    //                      discount offer applies)
    //   • shipping       → sum(shipping_cost) from ship_tos for this order
    //                      (only meaningful after the visitor has gone through
    //                      the shipping step; usually 0 in cart phase)
    //   • tax            → estimated, the order discount's share off
    //                      (pg_cart_estimate_tax())
    //   • surcharge      → 0 in cart phase (computed at checkout). The token
    //                      still surfaces so the designer can hide the row.
    //   • total          → subtotal + tax + shipping + surcharge − discount
    //   • special_offer_code / reference_code → from orders row (string cols
    //                      are kept current by shopping_cart.php / our POST
    //                      handler above).
    $order_id = (isset($_SESSION['ecommerce']['order_id']) && !pg_preview_as_flag('empty')) ? (int)($_SESSION['ecommerce']['order_id'] ?? '') : 0;
    $sub_cents      = 0;
    $tax_cents      = 0;
    $_pg_named_taxes = array();
    // Until the checkout took the tax on the buyer's address.
    $_pg_tax_estimated = true;
    $surcharge_cents= 0;
    $discount_cents = 0;
    $shipping_cents = 0;
    $total_cents    = 0;
    $special_offer_code_value = '';
    $reference_code = '';
    $items     = array();
    $has_shippable_item = false;
    $applied_offers_html  = '';
    $applied_offers_count = 0;
    // The offers of that box as rows (id, code, description), for the
    // cart.offers list.
    $_cart_offers = array();

    // Cart form id — computed EARLY so per-item product-form inputs
    // (rendered inside the items loop) can use HTML5 form="..." to
    // submit alongside the cart-update form even when nested under
    // a different parent in the designer's row template.
    $cart_form_id = 'pg-cart-form-w' . $widget_id;
    // HTML5 `form="…"` attribute for inputs rendered OUTSIDE the cart-update
    // <form> element. The designer is free to nest the item rows anywhere, so
    // per-item inputs can't rely on being descendants of the form — this
    // attribute keeps them submitting with it regardless of DOM position.
    $_pg_cart_form_attr = ' form="' . h($cart_form_id) . '"';

    if ($order_id > 0) {
        $oid_esc = e($order_id);
        // String columns from orders — these ARE kept current.
        $order_row = db_item(
            "SELECT special_offer_code, reference_code
             FROM orders WHERE id = '$oid_esc' LIMIT 1"
        );
        if (is_array($order_row)) {
            $special_offer_code_value = (string)$order_row['special_offer_code'];
            $reference_code  = (string)$order_row['reference_code'];
        }
        // The amounts, as the storefront API gives them too.
        $_pg_cart_totals = pg_cart_totals($order_id);
        $sub_cents         = $_pg_cart_totals['subtotal'];
        $discount_cents    = $_pg_cart_totals['discount'];
        $shipping_cents    = $_pg_cart_totals['shipping'];
        $tax_cents         = $_pg_cart_totals['tax'];
        $total_cents       = $_pg_cart_totals['total'];
        $_pg_tax_estimated = $_pg_cart_totals['tax_estimated'];
        $_pg_include       = $_pg_cart_totals['tax_included'] ? 1 : 0;
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_lines.php');
        $_pg_named_taxes   = pg_cart_tax_lines($order_id, $_pg_cart_totals['tax_lines'], $tax_cents, $_pg_cart_totals['estimate']);

        // The amounts charged again, with the tax this page counts.
        if (array_filter(array_column($_pg_cart_totals['tax_lines'], 'recurring'))) {
            $_pg_cart_renewals = pg_renewal_notice_html(pg_renewal_order_lines($order_id, $_pg_cart_totals['line_taxes']));
        }

        // ── Applied / eligible offers info ──────────────────────────────
        // Two sources of offer descriptions:
        //
        // 1) APPLIED offers — already touched the cart state. Includes:
        //      • orders.discount_offer_id        (order-level discount)
        //      • order_items.offer_id (DISTINCT) (per-item discount)
        //    NOTE: ship_tos.offer_id is INTENTIONALLY excluded — shipping
        //    discounts belong on checkout pages, not the cart summary.
        //
        // 2) ELIGIBLE auto offers — enabled offers without a required code
        //    whose offer_rule (subtotal/qty threshold) is currently met AND
        //    whose action targets are present in the cart. Listed even when
        //    not yet "applied" to the order_items state, so the visitor
        //    sees what's coming. Skips shipping-only offers (same reason
        //    as #1).
        //
        // Combined and de-duplicated by id.
        $_pg_applied_ids = array();
        $_pg_doi = (int)db_value("SELECT discount_offer_id FROM orders WHERE id = '$oid_esc' LIMIT 1");
        if ($_pg_doi > 0) $_pg_applied_ids[$_pg_doi] = 1;
        $_pg_oi_offers = db_items(
            "SELECT DISTINCT offer_id FROM order_items WHERE order_id = '$oid_esc' AND offer_id > 0" . pg_order_item_active_sql()
        );
        if (is_array($_pg_oi_offers)) {
            foreach ($_pg_oi_offers as $_pg_oi) { $_pg_applied_ids[(int)$_pg_oi['offer_id']] = 1; }
        }

        // Eligible auto offers — pull every enabled offer in date range that
        // either doesn't require a code OR matches the order's special_offer_
        // code. Then check BOTH the offer's rule AND its actions:
        //
        //   • Rule check: validate_offer() — subtotal/quantity threshold met?
        //   • Action check: for 'discount product' actions, the targeted
        //     product must actually be in the cart. Otherwise an offer like
        //     "Yeşil Sandalye'de %10 indirim" would falsely list itself even
        //     when only the Mocha chair is in the cart (rule satisfied but
        //     no matching item to discount).
        //
        // Excluded action types:
        //   • 'discount shipping' — shipping is calculated during the
        //     checkout steps, so it is not shown in the cart. The cart
        //     screen only surfaces order/item level offers.
        //   • 'add product' — pending offer (visitor must opt-in via button)
        //     not a passive applied/eligible offer.
        //
        // Only 'discount order' (applies when the rule is met and, with a
        // ladder, the first rung is reached) and 'discount product' (when
        // target product is in cart) make the list.
        $_pg_auto_ids   = array();
        $_pg_auto_label = array();   // id => 'description'
        $_pg_offer_rows = array();   // id => the offer's row
        $_pg_order_code = (string)db_value(
            "SELECT special_offer_code FROM orders WHERE id = '$oid_esc' LIMIT 1"
        );
        $_pg_offer_code = '';
        if ($_pg_order_code !== '' && function_exists('get_offer_code_for_special_offer_code')) {
            $_pg_offer_code = (string)get_offer_code_for_special_offer_code($_pg_order_code);
        }
        $_pg_auto_query = "SELECT id, description, code, require_code, scope
                           FROM offers
                           WHERE status = 'enabled'
                             AND start_date <= CURRENT_DATE()
                             AND CURRENT_DATE() <= end_date
                             AND (require_code = 0 "
                          . ($_pg_offer_code !== ''
                                ? "OR code = '" . e($_pg_offer_code) . "'"
                                : "")
                          . ")";
        $_pg_auto_rows = db_items($_pg_auto_query);
        if (is_array($_pg_auto_rows) && function_exists('validate_offer')) {
            // Distinct product_ids in the current cart — used to gate
            // 'discount product' offers.
            $_pg_cart_pids = array();
            $_pg_cart_pid_rows = db_items(
                "SELECT DISTINCT product_id FROM order_items WHERE order_id = '$oid_esc' AND product_id > 0" . pg_order_item_active_sql()
            );
            if (is_array($_pg_cart_pid_rows)) {
                foreach ($_pg_cart_pid_rows as $_pg_cpr) {
                    $_pg_cart_pids[(int)$_pg_cpr['product_id']] = 1;
                }
            }
            foreach ($_pg_auto_rows as $_pg_aor) {
                $_pg_aid = (int)$_pg_aor['id'];
                if ($_pg_aid <= 0) continue;
                // Step 1 — rule must be met (subtotal/quantity threshold).
                if (validate_offer($_pg_aid, 0, $sub_cents) !== true) continue;
                // Step 2 — at least one of the offer's actions must be an
                // applicable order-level or item-level discount whose target
                // is in the cart. Shipping/add-product actions don't count
                // toward "show in sepet özeti".
                $_pg_actions = db_items(
                    "SELECT oa.type, oa.discount_product_product_id, oa.discount_product_group_id, oa.discount_product_target
                     FROM offers_offer_actions_xref xref
                     LEFT JOIN offer_actions oa ON oa.id = xref.offer_action_id
                     WHERE xref.offer_id = '$_pg_aid'"
                );
                if (!is_array($_pg_actions) || empty($_pg_actions)) continue;
                // First pass: if ANY action is shipping-related, skip the
                // ENTIRE offer (mixed-type defensive check). Shipping
                // discounts stay out of the cart — they are calculated in
                // the later checkout steps. Shipping discounts only become
                // meaningful after address+method selection, so they belong
                // on checkout pages, not the cart summary.
                $_pg_has_shipping = false;
                foreach ($_pg_actions as $_pg_act) {
                    if (isset($_pg_act['type']) && $_pg_act['type'] === 'discount shipping') {
                        $_pg_has_shipping = true;
                        break;
                    }
                }
                if ($_pg_has_shipping) continue;
                // Second pass: at least one action must be applicable.
                $_pg_has_applicable = false;
                foreach ($_pg_actions as $_pg_act) {
                    $_pg_at = isset($_pg_act['type']) ? (string)$_pg_act['type'] : '';
                    if ($_pg_at === 'discount order') {
                        // Only one order discount is taken off, the one
                        // apply_offers_to_cart() kept as the best; another
                        // whose rule is met never applies.
                        if ($_pg_aid !== $_pg_doi) {
                            continue;
                        }
                        // A ladder discounts nothing below its first rung,
                        // so the offer is not listed until the cart gets there.
                        if (pg_offer_tiers($_pg_aid) && (pg_offer_tier_percentage($_pg_aid, $sub_cents) <= 0)) {
                            continue;
                        }
                        $_pg_has_applicable = true;
                        break;
                    }
                    if ($_pg_at === 'discount product') {
                        // A group target counts when the cart holds any
                        // product of that group, the same test the discount
                        // loop applies item by item.
                        if (pg_offer_action_target($_pg_act) === 'cheapest') {
                            if (pg_offer_cheapest_applies($_pg_aid, $_pg_aor['scope'], $_pg_act)) {
                                $_pg_has_applicable = true;
                                break;
                            }
                        }
                        $_pg_group = isset($_pg_act['discount_product_group_id']) ? (int)$_pg_act['discount_product_group_id'] : 0;
                        if ($_pg_group > 0) {
                            foreach (pg_offer_group_products($_pg_group) as $_pg_gp) {
                                if (isset($_pg_cart_pids[(int)$_pg_gp])) {
                                    $_pg_has_applicable = true;
                                    break;
                                }
                            }
                            if ($_pg_has_applicable) {
                                break;
                            }
                        } else {
                            $_pg_target = (int)$_pg_act['discount_product_product_id'];
                            if ($_pg_target > 0 && isset($_pg_cart_pids[$_pg_target])) {
                                $_pg_has_applicable = true;
                                break;
                            }
                        }
                    }
                    // 'add product' — pending offers, surfaced separately
                    // (not in the auto-applied list).
                }
                if ($_pg_has_applicable) {
                    $_pg_auto_ids[$_pg_aid]   = 1;
                    $_pg_auto_label[$_pg_aid] = pg_offer_public_label($_pg_aor);
                    $_pg_offer_rows[$_pg_aid] = $_pg_aor;
                }
            }
        }

        // Merge: applied first, eligible-only after (de-dup by id).
        $_pg_all_ids = $_pg_applied_ids + $_pg_auto_ids;
        $applied_offers_html  = '';
        $applied_offers_count = count($_pg_all_ids);
        if ($applied_offers_count > 0) {
            // Pull descriptions for any IDs we don't already have a label for.
            $_pg_need_lookup = array_diff(array_keys($_pg_all_ids), array_keys($_pg_auto_label));
            $_pg_lookup_labels = $_pg_auto_label;
            if (!empty($_pg_need_lookup)) {
                $_pg_ids_str = implode(',', array_map('intval', $_pg_need_lookup));
                // The code comes along because the offer editor's message
                // field is optional: an offer without one used to drop out of
                // this list, so the total carried a discount the page never
                // explained.
                $_pg_desc_rows = db_items(
                    "SELECT id, code, description FROM offers WHERE id IN ($_pg_ids_str)"
                );
                if (is_array($_pg_desc_rows)) {
                    foreach ($_pg_desc_rows as $_pg_dr) {
                        $_pg_lookup_labels[(int)$_pg_dr['id']] = pg_offer_public_label($_pg_dr);
                        $_pg_offer_rows[(int)$_pg_dr['id']] = $_pg_dr;
                    }
                }
            }
            $_pg_offer_labels = array();
            foreach ($_pg_all_ids as $_pg_oid_each => $_unused) {
                $_pg_desc = isset($_pg_lookup_labels[$_pg_oid_each]) ? $_pg_lookup_labels[$_pg_oid_each] : '';
                if ($_pg_desc === '') continue;
                $_pg_offer_labels[] = $_pg_desc;
                $_cart_offers[] = $_pg_offer_rows[$_pg_oid_each];
            }
            // The token counts what the visitor can actually see, so a
            // designer binding on it does not announce offers the list does
            // not name.
            $applied_offers_count = count($_pg_offer_labels);
            $applied_offers_html  = pg_cart_applied_offers_html($_pg_offer_labels);
        }

        // Build the items list — join products to get address_name + image_name
        // for the per-row detail link. Detail page preference:
        //   1) cfg.detail_page_id (designer-picked)
        //   2) the site's catalog detail page (pg_sw_catalog_detail_page_name)
        // Without either, or for a switched-off product, the row links to '#'.
        $detail_page_name = pg_sw_catalog_detail_page_name(isset($cfg['detail_page_id']) ? (int)$cfg['detail_page_id'] : 0);
        // SELECT also includes products.short_description + full_description
        // because Pinegrap installs typically use products.short_description
        // as the user-facing display name (products.name is treated as an
        // internal/SKU code). Surfaced as `__item_short_description` and
        // `__item_description` tokens so designer templates can bind to
        // either — the cart starter defaults to short_description.
        // Also pull `p.price` (original sticker) so we can detect when
        // apply_offers_to_cart() has mutated `oi.price` below the sticker
        // — that's the trigger for the strike-through visual the user
        // wants in cart rows. When equal, no discount → no strike-through.
        // Plus `p.id` + `p.form` + `p.form_quantity_type` so we can render
        // the per-row product-form data (a gift card's recipient email,
        // sender name, message, delivery date, …) when the product carries a
        // form (`p.form = 1`).
        // `p.form_name` mirrors what the express order widget shows above the
        // custom form block — keeps cart and checkout visually consistent.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_screens.php');
        $_customer_quantity = pg_customer_quantity_line_labels($order_id);
        $rows = db_items(
            "SELECT oi.id AS item_id, oi.product_id, oi.product_name, oi.quantity, oi.price,
                    oi.added_by_offer,
                    p.address_name, p.image_name, p.shippable,
                    p.enabled AS product_enabled,
                    p.short_description, p.full_description,
                    p.price AS product_orig_price,
                    p.form AS product_has_form,
                    p.form_name,
                    p.form_quantity_type,
                    p.selection_type,
                    p.inventory, " . pg_stock_web_sql('p') . " AS inventory_quantity, p.backorder,
                    p.out_of_stock_message" . pg_preorder_select_sql('p', pg_product_preorder_ready()) . ",
                    p.gift_card AS product_is_gift_card,
                    oi.ship_to_id, st.ship_to_name,
                    oi.calendar_event_id, oi.recurrence_number,
                    p.recurring, p.payment_period,
                    p.recurring_schedule_editable_by_customer,
                    p.number_of_payments AS product_number_of_payments,
                    p.start AS recurring_start_days,
                    oi.recurring_start_date, oi.recurring_payment_period,
                    oi.recurring_number_of_payments
             FROM order_items oi
             LEFT JOIN products p ON oi.product_id = p.id
             LEFT JOIN ship_tos st ON oi.ship_to_id = st.id
             WHERE oi.order_id = '$oid_esc'" . pg_order_item_active_sql('oi') . "
             ORDER BY oi.ship_to_id ASC, oi.id ASC"
        );

        // A recurring row gets its schedule written the first time it is
        // shown. The columns are only ever written by a cart update; the
        // legacy cart forces one on the way to checkout (its checkout button
        // posts the form), this widget's checkout is a plain link, so a
        // visitor who never presses Update would reach the gateway with a
        // blank schedule. Product defaults, same as the legacy update writes
        // for a row the customer may not edit; the customer's own choice
        // (cart_action.php) overwrites them. A row the customer may not edit
        // gets them again once its stored start date has passed, as the
        // legacy update rewrites them on every update. A background render
        // (the editor's Preview, the SEO score) belongs to no visit and
        // writes nothing.
        if (is_array($rows) && !pg_seo_rendering()) {
            foreach ($rows as $_ri => $_rr) {
                if (!_pg_cart_recurring_needs_defaults($_rr, date('Y-m-d'))) continue;
                $_def = _pg_cart_recurring_defaults($_rr);
                db("UPDATE order_items
                    SET recurring_payment_period = '" . e($_def['period']) . "',
                        recurring_number_of_payments = '" . (int)$_def['payments'] . "',
                        recurring_start_date = '" . e($_def['start_date']) . "'
                    WHERE id = '" . (int)$_rr['item_id'] . "' AND order_id = '$oid_esc'");
                $rows[$_ri]['recurring_payment_period']     = $_def['period'];
                $rows[$_ri]['recurring_number_of_payments'] = $_def['payments'];
                $rows[$_ri]['recurring_start_date']         = $_def['start_date'];
            }
        }

        // Pre-load saved gift-card recipient data so the inputs re-fill across
        // submit roundtrips. Indexed item_id → quantity_number. Mirrors the
        // express order widget's preload (see _render_system_widget_express_order).
        $cart_gift_card_data = array();
        if (is_array($rows) && $rows) {
            $_has_gc = false;
            foreach ($rows as $_r) { if (!empty($_r['product_is_gift_card'])) { $_has_gc = true; break; } }
            if ($_has_gc) {
                $gc_rows = db_items(
                    "SELECT order_item_id, quantity_number, from_name,
                            recipient_email_address, message, delivery_date
                     FROM order_item_gift_cards
                     WHERE order_id = '$oid_esc'"
                );
                if (is_array($gc_rows)) {
                    foreach ($gc_rows as $g) {
                        $cart_gift_card_data[(int)$g['order_item_id']][(int)$g['quantity_number']] = $g;
                    }
                }
            }
        }
        // No picture whose file was deleted, asked once for the cart.
        if (is_array($rows)) $rows = pg_shop_rows_pictures($rows, 'product_id');
        // part_forms: the forms the parts of a set ask.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
        foreach (pg_bundle_order_part_forms($order_id) as $_part_line => $_part_forms) {
            foreach (array_keys(array_column((array)$rows, 'item_id'), $_part_line) as $_ri) $rows[$_ri]['part_forms'] = $_part_forms;
        }
        if (is_array($rows)) _pg_cart_item_forms_keep($rows, 'product_has_form');
        // The Preview's case "Long": the lines with the most text first.
        if (is_array($rows)) $rows = pg_preview_as_rows($rows, array('product_name', 'short_description', 'full_description'));
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $qty        = (int)$r['quantity'];
                $unit_cents = (int)$r['price'];                  // effective (post-offer)
                // The sticker price to strike through, as this cart charges
                // the product (a market's cart is not in base currency); a
                // donation has none.
                $orig_cents = _pg_cart_row_reference_cents($unit_cents, isset($r['product_orig_price'])
                    ? pg_market_cart_line_list($r['product_orig_price'], $r['product_id'], $unit_cents, true, $r['item_id']) : null, (string)($r['selection_type'] ?? ''));
                $line_cents = $unit_cents * $qty;
                $orig_line_cents = $orig_cents * $qty;
                $has_d      = ($unit_cents < $orig_cents) ? 1 : 0;
                if (!empty($r['shippable'])) $has_shippable_item = true;

                $image_url = pg_product_picture_url($r['image_name'] ?? '', $output_base);
                // The product under the detail page; '#' for a switched-off
                // product or a site without a detail page, where a bare
                // /<address_name> answers 404.
                $detail_url = pg_sw_order_item_url((string)$r['address_name'], !empty($r['product_enabled']), $detail_page_name, $output_base);
                if ($detail_url === '') $detail_url = '#';
                // Build with RAW `&` separators — get_token_query_string_field()
                // returns `&amp;token=...` (already HTML-escaped) which would
                // double-encode through the h() pass below, breaking the
                // `token=` query param name. Use the bare token directly so
                // the single h() in row_values produces a valid URL.
                $remove_url = $output_base . $software_dir . '/remove_item_from_cart.php'
                    . '?order_item_id=' . (int)$r['item_id']
                    . '&screen=shopping_cart'
                    . '&send_to=' . urlencode($request_uri)
                    . '&token=' . (isset($_SESSION['software']['token']) ? $_SESSION['software']['token'] : '');

                // Per-row product-form HTML — populated only for products
                // that carry an order form (a gift card's recipient email,
                // message, delivery date …). Empty string for everything
                // else, so the designer's `^^__item_form_data_html^^`
                // token quietly disappears for non-form rows.
                $form_data_html = '';
                $form_blocks    = array();
                if (!empty($r['product_has_form'])) {
                    // Pass $cart_form_id so the inputs use HTML5 form="..."
                    // and submit alongside the cart-update form even when
                    // designer's layout nests them under a different parent.
                    // The admin-set `form_name` becomes the fieldset legend —
                    // no separate heading, no icon. Anything printed above the
                    // block would be copy the operator never wrote and can't
                    // change from the product editor.
                    $cart_form_name = isset($r['form_name']) ? trim((string)$r['form_name']) : '';
                    // The same blocks feed the product form part's lists
                    // (cart.item_forms, widgets_lists_cart.php).
                    $form_blocks = _pg_cart_item_form(
                        (int)$r['item_id'],
                        (int)$r['product_id'],
                        $qty,
                        (string)$r['product_name'],
                        (string)$r['form_quantity_type'],
                        $cart_form_name !== '' ? (string)lang($cart_form_name) : ''
                    );
                }
                // The forms of a set's parts after its own.
                if (!empty($r['part_forms'])) {
                    $form_blocks = array_merge($form_blocks, pg_bundle_item_part_form_blocks($r));
                }
                if ($form_blocks) {
                    // A field the last save refused shows its message.
                    $form_blocks = _pg_cart_item_form_mark_errors($form_blocks, $_pg_cart_lf_snapshot->field_errors());
                    $form_data_html = _pg_render_cart_item_form_html((int)$r['item_id'], $form_blocks, $cart_form_id);
                }

                // Gift-card recipient block. Gift cards are NOT driven by
                // `products.form` — they use their own `products.gift_card`
                // flag and a fixed four-field block (recipient e-mail, from
                // name, message, delivery date) stored in order_item_gift_cards.
                // The legacy cart (get_shopping_cart.php) and the express order
                // widget both render it; this widget did not, so a cart holding
                // a gift card showed no recipient inputs at all — and because
                // `recipient_email_address` is required further down the flow,
                // checkout silently refused to advance.
                $gift_card_html = '';
                $gift_cards     = array();
                if (!empty($r['product_is_gift_card']) && $qty > 0) {
                    $_gc_iid   = (int)$r['item_id'];
                    $_gc_count = min($qty, 100);   // same cap as legacy
                    $_gc_rows_html = '';
                    for ($_qn = 1; $_qn <= $_gc_count; $_qn++) {
                        $_fp = 'order_item_' . $_gc_iid . '_quantity_number_' . $_qn . '_gift_card_';
                        // Value precedence: visitor's just-submitted value (the
                        // liveform copy taken before the messages node consumed
                        // it) → saved DB row → empty.
                        $_gcv = function ($col) use ($_fp, $_pg_cart_lf_snapshot, $cart_gift_card_data, $_gc_iid, $_qn) {
                            $key = $_fp . $col;
                            $v = $_pg_cart_lf_snapshot->get_field_value($key);
                            if ($v !== '' && $v !== null) return (string)$v;
                            $mapped = function_exists('_eo_gc_col_map') ? _eo_gc_col_map($col) : $col;
                            if (isset($cart_gift_card_data[$_gc_iid][$_qn][$mapped])) {
                                return (string)$cart_gift_card_data[$_gc_iid][$_qn][$mapped];
                            }
                            return '';
                        };
                        // Bootstrap 5.3 CONTROL classes, but no LAYOUT opinion:
                        // every field is its own full-width row, stacked. The
                        // earlier version paired fields into col-md-6 / col-md-8
                        // / col-md-4 because it happened to look tidy for these
                        // four known fields — but the very same renderer shape is
                        // used for operator-defined product forms, where the next
                        // field could be a select, a rich-text editor or a file
                        // picker. Any fixed pairing falls apart the moment the
                        // field mix changes, leaving half the form at col-6 and
                        // half at col-12. Full-width stacking is the only
                        // arrangement that stays correct for every field order.
                        // <fieldset> + <legend> — identical shape to the express
                        // order widget and to the product-form renderer, so a
                        // gift card looks the same wherever the visitor meets it.
                        // Legend is just "Gift card" (+ "(n / m)"): the wording
                        // legacy uses, with no invented banner above the box.
                        $_gc_legend = '<legend class="float-none w-auto px-2 fs-6 fw-semibold">'
                                    . h(lang('Gift card'))
                                    . ($_gc_count > 1 ? ' (' . $_qn . ' / ' . $_gc_count . ')' : '')
                                    . '</legend>';
                        $_gc_field = function ($suffix, $label, $control, $required = false, $help = '') use ($_fp) {
                            return '<div class="mb-3 pg-cart-gc-field" data-pg-gc-field="' . h($suffix) . '">'
                                 . '<label class="form-label" for="' . h($_fp . $suffix) . '">' . h($label)
                                 . ($required ? ' <span class="text-danger">*</span>' : '') . '</label>'
                                 . $control
                                 . ($help !== '' ? '<div class="form-text">' . h($help) . '</div>' : '')
                                 . '</div>';
                        };
                        // The same values for the gift card part's list
                        // (cart.item_gift_cards, widgets_lists_cart.php).
                        $gift_cards[] = array(
                            'number' => $_qn, 'count' => $_gc_count, 'prefix' => $_fp,
                            'recipient_email_address' => $_gcv('recipient_email_address'),
                            'from_name'     => $_gcv('from_name'),
                            'message'       => $_gcv('message'),
                            'delivery_date' => $_gcv('delivery_date'),
                        );
                        $_gc_rows_html .=
                            '<fieldset class="pg-cart-gc-set border rounded p-3 mb-3" data-pg-gc-set="' . $_qn . '">' . $_gc_legend
                          . $_gc_field('recipient_email_address', lang('Recipient Email'),
                                '<input type="email" required class="form-control"' . $_pg_cart_form_attr
                              . ' id="' . h($_fp) . 'recipient_email_address" name="' . h($_fp) . 'recipient_email_address"'
                              . ' value="' . h($_gcv('recipient_email_address')) . '">', true)
                          . $_gc_field('from_name', lang('From Name'),
                                '<input type="text" class="form-control"' . $_pg_cart_form_attr
                              . ' id="' . h($_fp) . 'from_name" name="' . h($_fp) . 'from_name"'
                              . ' value="' . h($_gcv('from_name')) . '" maxlength="100">')
                          . $_gc_field('message', lang('Message'),
                                '<textarea class="form-control" rows="3"' . $_pg_cart_form_attr
                              . ' id="' . h($_fp) . 'message" name="' . h($_fp) . 'message"'
                              . ' maxlength="500">' . h($_gcv('message')) . '</textarea>')
                          . $_gc_field('delivery_date', lang('Delivery Date'),
                                '<input type="date" class="form-control"' . $_pg_cart_form_attr
                              . ' id="' . h($_fp) . 'delivery_date" name="' . h($_fp) . 'delivery_date"'
                              . ' value="' . h($_gcv('delivery_date')) . '">', false,
                                lang('Leave blank to send immediately.'))
                          . '</fieldset>';
                    }
                    $gift_card_html =
                        '<div class="pg-cart-gift-cards" data-pg-cart-gc-item="' . $_gc_iid . '">'
                      . $_gc_rows_html
                      . '</div>';
                }

                // Recurring schedule the customer may set (frequency, number
                // of payments, start date). Only when the product allows it;
                // every other recurring row keeps the product's schedule and
                // shows it through the read-only tokens.
                $recurring_editable = ((int)($r['recurring'] ?? 0) === 1)
                                   && ((int)($r['recurring_schedule_editable_by_customer'] ?? 0) === 1);
                $recurring_schedule_html = $recurring_editable
                    ? _pg_render_cart_item_recurring_schedule($r, $_pg_cart_lf_snapshot, $_pg_cart_form_attr)
                    : '';
                // The same values for the schedule part's list
                // (cart.item_schedule, widgets_lists_cart.php).
                $schedule = $recurring_editable ? _pg_cart_recurring_schedule($r, $_pg_cart_lf_snapshot) : null;
                // Discount strike-through values — emit EMPTY when no
                // discount applies so designer-bound strike-through spans
                // auto-hide (via the `[data-pg-bind*="original_price"]:empty`
                // CSS rule). Same auto-hide pattern as catalog/product
                // detail discount tokens.
                $unit_orig_price_str = $has_d ? $fmt_money($orig_cents) : '';
                $line_orig_total_str = $has_d ? $fmt_money($orig_line_cents) : '';
                $items[] = array(
                    'item_id'                  => (int)$r['item_id'],
                    'name'                     => (string)$r['product_name'],
                    'short_description'        => isset($r['short_description']) ? (string)$r['short_description'] : '',
                    'description'              => isset($r['full_description'])  ? (string)$r['full_description']  : '',
                    'qty'                      => $qty,
                    'unit_price'               => $fmt_money($unit_cents),
                    'line_total'               => $fmt_money($line_cents),
                    'image'                    => $image_url,
                    'url'                      => $detail_url,
                    'remove_url'               => $remove_url,
                    // Discount tokens for cart rows — same visual as
                    // catalog cards / product detail / cross-sell so the
                    // visitor sees a consistent "this was discounted"
                    // strike-through everywhere their product is shown.
                    'unit_tax_note'            => pg_tax_note_cart_html($order_id, (int)$r['item_id'], (int)$r['product_id']),
                    // "No right of withdrawal", under the price.
                    'no_withdrawal_note'       => pg_withdrawal_exempt_cart_note_html($order_id, (int)$r['product_id']),
                    'unit_orig_price'          => $unit_orig_price_str,
                    'line_orig_total'          => $line_orig_total_str,
                    'has_discount'             => (string)$has_d,
                    'unit_price_block'         => _pg_format_price_with_discount($orig_cents, $unit_cents, $currency_symbol),
                    'line_total_block'         => _pg_format_price_with_discount($orig_line_cents, $line_cents, $currency_symbol),
                    // Per-row product-form data block (read-only review).
                    'form_data_html'           => $form_data_html,
                    'form'                     => $form_blocks,
                    'gift_card_html'           => $gift_card_html,
                    'gift_cards'               => $gift_cards,
                    'recurring_editable'       => $recurring_editable ? 1 : 0,
                    'recurring_schedule_html'  => $recurring_schedule_html,
                    'schedule'                 => $schedule,
                    // Row kind — drives which control the qty column shows.
                    //   donation      → currency amount box, no unit price
                    //   added_by_offer→ plain number, not editable (the offer
                    //                   decides the quantity, not the visitor)
                    //   otherwise     → the normal qty stepper
                    // Legacy get_shopping_cart.php:770-815 branches the same way.
                    'selection_type'           => isset($r['selection_type']) ? (string)$r['selection_type'] : '',
                    'added_by_offer'           => !empty($r['added_by_offer']) ? 1 : 0,
                    'line_cents'               => $line_cents,
                    // Inventory feeds the low-stock warning tokens
                    // (ECOMMERCE_LOW_STOCK_THRESHOLD, 2026.1.28) and the
                    // per-row out-of-stock notice below. These columns were
                    // never selected before, so every isset($item['inventory'])
                    // read false and the low-stock tokens could never fire.
                    'inventory'                => (int)($r['inventory'] ?? 0),
                    'inventory_quantity'       => (int)($r['inventory_quantity'] ?? 0),
                    'backorder'                => (int)($r['backorder'] ?? 0),
                    'out_of_stock_message'     => (string)($r['out_of_stock_message'] ?? ''),
                    'preorder'                 => (int)($r['preorder'] ?? 0),
                    'preorder_date'            => (string)($r['preorder_date'] ?? ''),
                    'preorder_parts_date'      => (string)($r['preorder_parts_date'] ?? ''),
                    // Recipient grouping. The query now orders by ship_to_id
                    // first (matching legacy, which loops ship_tos in id order
                    // and items within each), so rows for one recipient are
                    // contiguous and the loop below can mark group starts.
                    'ship_to_id'               => (int)($r['ship_to_id'] ?? 0),
                    'ship_to_name'             => (string)($r['ship_to_name'] ?? ''),
                    // Calendar reservation rows carry the event they booked.
                    // Legacy appends name + date range to the description
                    // (get_shopping_cart.php:754); we expose it as its own
                    // token so the designer can place it independently.
                    'calendar_event_id'        => (int)($r['calendar_event_id'] ?? 0),
                    'recurrence_number'        => (int)($r['recurrence_number'] ?? 0),
                    // Recurring subscription rows. Legacy splits the cart into
                    // "Today's Charges" and "Recurring Charges"
                    // (get_shopping_cart.php:1155). A recurring product still
                    // counts as "today" when its first payment is today —
                    // otherwise the visitor sees a ₺0 total for an order they
                    // are about to be charged for.
                    'recurring'                => (int)($r['recurring'] ?? 0),
                    'payment_period'           => (string)($r['payment_period'] ?? ''),
                    'recurring_start_date'     => (string)($r['recurring_start_date'] ?? ''),
                    'recurring_start_days'     => (int)($r['recurring_start_days'] ?? 0),
                    'recurring_payment_period' => (string)($r['recurring_payment_period'] ?? ''),
                    'recurring_number_of_payments' => (int)($r['recurring_number_of_payments'] ?? 0),
                );
            }
        }
    }
    // ── Recurring vs. today's charges ────────────────────────────────────
    // A row belongs to "Today's Charges" when submit_order() charges it with
    // the order (pg_order_line_charged_today()): it is not recurring, or its
    // first payment falls on or before today. On ClearCommerce every
    // recurring row is a later charge: that gateway bills them itself.
    $_today_cents     = 0;
    $_recurring_cents = 0;
    $_today_str = date('Y-m-d');
    $_cc_gateway = (defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD == true)
                && (defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY === 'ClearCommerce');
    foreach ($items as $_i => $_it) {
        $_is_rec = _pg_cart_row_charged_later($_it, $_today_str, $_cc_gateway);
        $items[$_i]['is_recurring'] = $_is_rec ? 1 : 0;
        if ($_is_rec) $_recurring_cents += (int)$_it['line_cents'];
        else          $_today_cents     += (int)$_it['line_cents'];
    }
    // Group rows so each bucket is contiguous: recipient first (matching the
    // SQL order), then today's charges before recurring, then insertion order.
    // Done in PHP because is_recurring depends on a date comparison the query
    // can't express cheaply.
    usort($items, function ($a, $b) {
        if ($a['ship_to_id'] !== $b['ship_to_id']) return $a['ship_to_id'] - $b['ship_to_id'];
        if ($a['is_recurring'] !== $b['is_recurring']) return $a['is_recurring'] - $b['is_recurring'];
        return $a['item_id'] - $b['item_id'];
    });

    $cart_count = count($items);

    // The empty-cart notice is raised before the tree is drawn (see
    // "Empty cart" above), so it lands on this page.

    // ── Next-page redirect URL ─────────────────────────────────────────────
    // Pick the shipping vs. no-shipping target based on whether the cart has
    // at least one shippable item. Falls back to the legacy session slots,
    // then to '#' (so the button is visible but inert).
    $next_pid = $has_shippable_item ? $next_pid_with_ship : $next_pid_no_ship;
    if ($next_pid <= 0) {
        if ($has_shippable_item && !empty($_SESSION['ecommerce']['shipping_address_and_arrival_page_id'])) {
            $next_pid = (int)$_SESSION['ecommerce']['shipping_address_and_arrival_page_id'];
        } elseif (!empty($_SESSION['ecommerce']['billing_information_page_id'])) {
            $next_pid = (int)$_SESSION['ecommerce']['billing_information_page_id'];
        }
    }
    $checkout_url = '#';
    if ($next_pid > 0) {
        $next_page_name = db_value("SELECT page_name FROM page WHERE page_id = '" . e($next_pid) . "' LIMIT 1");
        if ($next_page_name) $checkout_url = $output_base . encode_url_path((string)$next_page_name);
    }

    // ── Special offer code (coupon) form ───────────────────────────────────
    // Posts to cart_action.php (dedicated handler) so the redirect after
    // applying a coupon doesn't get tripped up by the page-render output
    // pipeline. The handler validates the code, updates orders.special_
    // offer_code, refreshes offers, then 302s back to send_to.
    // The box and its button name the cart form, so Checkout and Update send
    // a typed code as well; the <form> around them stays for the page's CSS.
    $special_offer_form = '<form method="post" action="' . h($cart_action_url)
                        . '" class="pg-cart-coupon-form">'
                        . get_token_field()
                        . '<input type="hidden" name="send_to" value="' . h($request_uri) . '">'
                        . '<input type="hidden" name="page_id" value="' . (isset($_pg_cart_pid) ? (int)$_pg_cart_pid : 0) . '">'
                        . '<div class="input-group input-group-sm">'
                        .   '<input type="text" name="special_offer_codes[]" form="' . h($cart_form_id) . '" class="form-control" value="' . h($special_offer_code_value) . '" placeholder="' . h($special_offer_lbl) . '">'
                        .   '<button type="submit" name="submit_special_offer_code" value="1" form="' . h($cart_form_id) . '" formnovalidate class="btn btn-outline-primary">' . h($special_offer_lbl) . '</button>'
                        . '</div>'
                        . '</form>';

    // ── Quantity-update form (HTML5 form-association strategy) ─────────────
    // Cannot wrap the whole cart in <form>: the coupon code form would be
    // nested inside it and HTML5 closes the outer form on a nested <form>
    // open tag — orphaning the closing </form> and breaking submission.
    //
    // Instead: render an empty placeholder <form id="pg-cart-form-XXX">
    // before the cart body, and have each qty input + the Update button
    // declare `form="pg-cart-form-XXX"` (HTML5 attribute that lets inputs
    // outside a form still submit through it). The offer code box and its
    // Apply button do the same — no nesting, no breakage.
    // Cart-update form points at cart_action.php (dedicated POST handler
    // that processes + redirects). Posting to the current URL caused a
    // "form yeniden gönderme" prompt because the in-widget header()
    // PRG sometimes fired AFTER intermediate output buffering, so the
    // browser stayed on the POST URL.
    // $cart_action_url is computed earlier (above the bindings call) so the
    // bindings context can use it.
    // NOTE: $cart_form_id is now computed BEFORE the items loop so per-item
    // form-data inputs (rendered by _pg_render_cart_item_form_data) can use
    // HTML5 form="..." to bind to the cart-update form even when the inputs
    // sit nested under a different parent element.
    // multipart: a product form's File Upload field sends its file with the
    // update (cart_action.php).
    // Enter in a box presses the form's first submit button, wherever the
    // design puts its own: the form starts with an Update of its own, so
    // Enter saves the quantities and the offer code and stays on the cart.
    // Out of sight rather than display:none, which some browsers skip.
    $update_form_html = '<form id="' . $cart_form_id . '" method="post" action="'
                      . h($cart_action_url)
                      . '" enctype="multipart/form-data" class="pg-cart-update-form" style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)">'
                      . '<button type="submit" name="submit_update_cart" value="1" formnovalidate tabindex="-1" aria-hidden="true">' . h($update_button_label) . '</button>'
                      . get_token_field()
                      . '<input type="hidden" name="send_to" value="' . h($request_uri) . '">'
                      . '<input type="hidden" name="page_id" value="' . (isset($_pg_cart_pid) ? (int)$_pg_cart_pid : 0) . '">'
                      // Where "Proceed to Checkout" continues once the cart
                      // is saved (cart_action.php, submit_checkout).
                      . '<input type="hidden" name="checkout_to" value="' . h($checkout_url) . '">'
                      . '</form>';
    // Update button HTML — submits through the cart form via form="..." attr.
    // w-100 so it fills the d-grid container in the default layout (designer
    // can override the class via wrapper if a smaller button is preferred).
    //
    // `formnovalidate` is intentional: per-item product-form fields
    // (rendered by _pg_render_cart_item_form_data) bind to this same cart
    // form via HTML5 `form="..."`. Without `formnovalidate`, clicking
    // Update on a cart that contains a product with required form fields
    // (e.g. a gift card's recipient name/email) would block the qty update
    // until every required field is filled — even when the visitor just
    // wants to bump the quantity. Required-field enforcement happens at
    // checkout, not at every quantity update.
    $update_button_html = '<button type="submit" name="submit_update_cart" value="1" form="' . h($cart_form_id) . '" formnovalidate class="btn btn-outline-secondary w-100">' . h($update_button_label) . '</button>';

    // Checkout button — submits the cart form (saving the visitor's edits)
    // and cart_action.php continues to the resolved next page. A link to
    // that page lost whatever was typed since the last Update.
    // w-100 to match the d-grid container in the default layout.
    $checkout_button_html = '<button type="submit" name="submit_checkout" value="1" form="' . h($cart_form_id) . '" formnovalidate class="btn btn-primary w-100">' . h($checkout_button_label) . '</button>';

    // ── Build per-row HTML ─────────────────────────────────────────────────
    // Each row exposes both display tokens (price, total, name) AND an
    // editable quantity <input> (so the visitor can change qty + hit Update).
    // CRITICAL: do NOT h() the price strings — they may contain HTML entity
    // currency symbols (&#8378;) that htmlspecialchars would double-encode.
    $loop_rendered = '';
    // Recipient-grouping cursor: tracks which ship_to the previous row
    // belonged to, so the loop can mark the first row of each run. Starts at
    // 0 because ship_to_id 0 means "myself" and never gets a heading.
    $_pg_prev_rcp = 0;
    // Same cursor for the recurring block. Only ever flips false→true because
    // usort() puts every recurring row after every non-recurring one.
    $_pg_prev_rec = false;
    // A tree with no loop_area has nowhere to put rows: the whole tree is the
    // surround and it renders once. Building the rows anyway meant laying out
    // the entire template per record and then discarding it — every starter
    // tree carries a loop_area, so this only ever happened to a tree from
    // before loop_area existed.
    if ($loop_template !== '' && $static_html !== '' && $cart_count > 0) {
        // The row blocks the item template places (pg_sw_placed()).
        $_cart_row_tree    = array('type' => 'root', 'children' => $split['loop_children']);
        $_cart_form_placed = pg_sw_placed($_cart_row_tree, array('__item_form_data_html', 'cart.item_forms'));
        $_cart_gift_placed = pg_sw_placed($_cart_row_tree, array('__item_gift_card_html', 'cart.item_gift_cards'));
        $_cart_sched_placed = pg_sw_placed($_cart_row_tree, array('__item_recurring_schedule_html', 'cart.item_schedule'));
        foreach ($items as $idx => $item) {
            // Qty input emitted as an input-group with attached -/+ steppers.
            // JS (see _pg_qty_stepper_inline_js below) handles the click → input
            // bump. Designers who want full control can replace this token with
            // a real <input> bound to `cart_qty` + <button>s bound to
            // `cart_qty_inc` / `cart_qty_dec` inside their loop_area template.
            // The qty column is not one control but three, chosen by row kind
            // — same branching as legacy get_shopping_cart.php:770-815.
            $_it_is_donation = (isset($item['selection_type']) && $item['selection_type'] === 'donation');
            $_it_by_offer    = !empty($item['added_by_offer']);

            if ($_it_is_donation) {
                // A donation has no meaningful quantity — the visitor edits the
                // AMOUNT. Field name `donations[<item_id>]` matches what the
                // legacy cart posts, so the handler logic is shared.
                // type=text, not number: the value uses the site's decimal
                // separator ("1250,00") and a number input would reject it.
                $_don_amount = pg_format_input_amount(pg_visitor_amount((int)$item['line_cents'] / 100));
                $qty_input = '<div class="input-group input-group-sm pg-cart-donation" style="max-width:11rem;display:inline-flex">'
                           // Symbol emitted RAW, like every other price in this
                           // widget: VISITOR_CURRENCY_SYMBOL may already be an
                           // entity ("&#8378;") and h() would turn it into the
                           // literal text "&#8378;". See $fmt_money above.
                           .   '<span class="input-group-text">' . $currency_symbol . '</span>'
                           .   '<input type="text" inputmode="decimal" name="donations[' . (int)$item['item_id'] . ']"'
                           .         ' value="' . h($_don_amount) . '" form="' . h($cart_form_id) . '"'
                           .         ' class="form-control form-control-sm text-end"'
                           .         ' aria-label="' . h(lang('Amount')) . '">'
                           . '</div>';
            } elseif ($_it_by_offer) {
                // Added by an offer: the promotion fixes the quantity. Showing
                // an editable box would invite a change the next
                // apply_offers_to_cart() pass silently reverts.
                $qty_input = '<span class="pg-cart-qty-fixed">' . (int)$item['qty'] . '</span>';
            } else {
                // max-width rather than width: inside a narrow grid column a hard
                // 9rem forced horizontal overflow instead of shrinking.
                $qty_input = '<div class="input-group input-group-sm pg-qty-stepper" style="max-width:9rem;display:inline-flex">'
                           .   '<button type="button" class="btn btn-outline-secondary" data-pg-qty-action="dec"'
                           .          ' aria-label="' . h(lang('Decrease')) . '" tabindex="-1">&minus;</button>'
                           .   '<input type="text" inputmode="numeric" autocomplete="off" name="quantities[' . (int)$item['item_id'] . ']" value="' . (int)$item['qty']
                           .         '" form="' . h($cart_form_id) . '" class="form-control form-control-sm text-center">'
                           .   '<button type="button" class="btn btn-outline-secondary" data-pg-qty-action="inc"'
                           .          ' aria-label="' . h(lang('Increase')) . '" tabindex="-1">+</button>'
                           . '</div>';
            }
            $row_values = array(
                '__item_id'                => (string)(int)$item['item_id'],   // numeric ID, safe
                '__item_name'              => h($item['name']),                 // products.name (often SKU)
                '__item_short_description' => h(pg_product_store_name($item['short_description'], $item['name'])), // the name the store shows
                // RAW HTML — products.full_description is the operator's rich
                // text, printed raw by every classic template and by the
                // catalog and express-order widgets. short_description above
                // is plain text and stays escaped.
                '__item_description'       => pg_defuse_php_tags($item['description']),
                '__item_summary'           => h(pg_sw_item_summary($item['description'])),   // plain one-liner for rows
                '__item_qty'               => (string)$item['qty'],            // numeric, safe
                '__item_qty_input'         => $qty_input,                       // editable input (legacy token)
                // Item price tokens — when discount is active, expand to
                // the unified strike+new HTML block (red strike-through
                // original + green discounted) so binding to "Birim fiyat"
                // / "Satır toplamı" Just Works without composing two spans.
                '__item_price'             => (!empty($item['has_discount']) ? $item['unit_price_block'] : $item['unit_price']) . ($item['unit_tax_note'] ?? '') . ($item['no_withdrawal_note'] ?? ''),
                '__item_total'             => !empty($item['has_discount']) ? $item['line_total_block'] : $item['line_total'],
                '__item_image'             => h($item['image']),
                '__item_url'               => h($item['url']),
                '__item_remove_url'        => h($item['remove_url']),
                // The accessible name of the row's remove link (_eo_name_remove_link()).
                '__item_remove_label'      => h(pg_sw_remove_label(pg_product_store_name($item['short_description'], $item['name']))),
                // Discount tokens — empty when no discount applies (auto-
                // hides strike-through via CSS :empty rule). When discount
                // is active, designer can strike+colour these to show savings.
                '__item_original_price'    => isset($item['unit_orig_price']) ? $item['unit_orig_price'] : '',
                '__item_original_total'    => isset($item['line_orig_total']) ? $item['line_orig_total'] : '',
                '__item_has_discount'      => isset($item['has_discount']) ? $item['has_discount'] : '0',
                // Pre-rendered strike+new HTML — drop-in for designers
                // who want the unified discount visual without composing
                // their own bound spans.
                '__item_price_block_html'  => (isset($item['unit_price_block']) ? $item['unit_price_block'] : $item['unit_price']) . ($item['unit_tax_note'] ?? '') . ($item['no_withdrawal_note'] ?? ''),
                '__item_total_block_html'  => isset($item['line_total_block']) ? $item['line_total_block'] : $item['line_total'],
                // Per-item product-form data (a gift card's recipient,
                // message, delivery date …). Empty for products without
                // a form. Designer drops `^^__item_form_data_html^^`
                // inside the cart row template to render this block.
                '__item_form_data_html'    => isset($item['form_data_html']) ? $item['form_data_html'] : '',
                // Gift-card recipient block (products.gift_card = 1). Separate
                // token from __item_form_data_html because the two are driven
                // by different product flags and a product can carry either.
                '__item_gift_card_html'    => isset($item['gift_card_html']) ? $item['gift_card_html'] : '',
                // Recurring schedule controls (products.recurring_schedule_
                // editable_by_customer = 1): frequency, number of payments,
                // start date. Empty for every other row. The flag lets the
                // designer show a "you can change the schedule" hint.
                '__item_recurring_editable'      => !empty($item['recurring_editable']) ? '1' : '',
                '__item_recurring_schedule_html' => isset($item['recurring_schedule_html']) ? $item['recurring_schedule_html'] : '',
                // Row-kind flags. Empty string (not '0') for the false case so
                // the standard `[data-pg-bind]:empty` rule hides anything bound
                // to them, and so `eo_visible_if` reads them as falsy.
                '__item_is_donation'       => (isset($item['selection_type']) && $item['selection_type'] === 'donation') ? '1' : '',
                '__item_added_by_offer'    => !empty($item['added_by_offer']) ? '1' : '',
            );

            // Low-stock warning tokens. Threshold is opt-in via
            // ECOMMERCE_LOW_STOCK_THRESHOLD config define (0 / undefined =
            // feature off). The warning only fires when inventory is tracked
            // (inventory=1), backorder is NOT allowed, and the remaining
            // quantity is > 0 and <= threshold. Empty tokens collapse via the
            // standard preg_replace cleanup line below — designer who doesn't
            // place the token sees no change.
            $_low_thresh = pg_product_stock_threshold();
            $_inv_tracked = (int)(isset($item['inventory']) ? $item['inventory'] : 0);
            $_inv_qty     = (int)(isset($item['inventory_quantity']) ? $item['inventory_quantity'] : 0);
            $_inv_backord = (int)(isset($item['backorder']) ? $item['backorder'] : 0);
            $_low_stock = ($_low_thresh > 0 && $_inv_tracked === 1 && $_inv_backord !== 1
                           && $_inv_qty > 0 && $_inv_qty <= $_low_thresh);
            $row_values['__item_has_low_stock']      = $_low_stock ? '1' : '';
            $row_values['__item_stock_warning']      = $_low_stock
                ? h(lang(array(
                    'string' => 'Last {var:1} left',
                    'vars'   => $_inv_qty,
                  )))
                : '';
            $row_values['__item_inventory_quantity'] = ($_inv_tracked === 1) ? (string)$_inv_qty : '';

            // Per-row out-of-stock notice — the product's OWN message, shown
            // on the cart line rather than only on the product page. Same gate
            // as the catalog widgets (inventory tracked, nothing left,
            // backorder not allowed), so a row can never claim to be out of
            // stock while the site is happily accepting backorders.
            //
            // The stored message is WYSIWYG (it arrives wrapped in <p>…</p>),
            // so it goes through _pg_rich_text_to_inline() before being bound
            // to anything — a block element inside the designer's <p> would
            // make the browser close that paragraph early and orphan the text.
            $_item_oos = ($_inv_tracked === 1 && $_inv_backord !== 1 && $_inv_qty <= 0);
            $row_values['__item_out_of_stock']         = $_item_oos ? '1' : '';
            $row_values['__item_out_of_stock_message'] = ($_item_oos && !empty($item['out_of_stock_message']))
                ? _pg_rich_text_to_inline((string)$item['out_of_stock_message'])
                : '';

            // "Pre-order, ships from <date>" while the product's pre-order
            // runs (includes/fn/preorder.php); empty otherwise.
            $row_values['__item_preorder_label'] = h(pg_preorder_label($item, pg_preorder_today()));
            $row_values['__item_customer_quantity_label'] = h($_customer_quantity[(int) $item['item_id']] ?? '');

            // ── Recipient grouping ─────────────────────────────────────
            // Legacy prints a "Ship to <name>" band above each recipient's
            // block, and ONLY under three conditions (get_shopping_cart.php
            // :1373): shipping is on, the site is in multi-recipient mode,
            // and the row belongs to a real ship_to (id 0 = "myself", which
            // gets no band because there is nothing to distinguish).
            //
            // The widget loop is flat, so instead of a band we mark the
            // FIRST row of each recipient run. Rows arrive grouped because
            // the query orders by ship_to_id. The designer binds a heading's
            // visibility to __item_starts_recipient and its text to
            // __item_ship_to_name; on every other row both are empty and the
            // element collapses.
            $_rcp_multi = (!defined('ECOMMERCE_SHIPPING') || ECOMMERCE_SHIPPING == true)
                       && (defined('ECOMMERCE_RECIPIENT_MODE') && ECOMMERCE_RECIPIENT_MODE === 'multi-recipient');
            $_rcp_id    = (int)(isset($item['ship_to_id']) ? $item['ship_to_id'] : 0);
            $_rcp_name  = (string)(isset($item['ship_to_name']) ? $item['ship_to_name'] : '');
            $_rcp_show  = ($_rcp_multi && $_rcp_id > 0 && $_rcp_name !== '');
            // $_pg_prev_rcp persists across iterations of this foreach.
            $_rcp_start = ($_rcp_show && $_rcp_id !== $_pg_prev_rcp);
            if ($_rcp_show) $_pg_prev_rcp = $_rcp_id;

            // ── Calendar event reservation ─────────────────────────────
            // Same gate as legacy: the CALENDARS module must be on AND the
            // row must actually reference an event. A weekly class with
            // places of its own per date shows the date the visitor booked;
            // one whose dates share their places shows the whole series.
            $_cal_name  = '';
            $_cal_range = '';
            if (defined('CALENDARS') && CALENDARS == true
                && !empty($item['calendar_event_id'])
                && function_exists('get_calendar_event')) {
                $_cal = pg_calendar_event_reserved((int)$item['calendar_event_id'], (int)$item['recurrence_number']);
                if (is_array($_cal)) {
                    $_cal_name  = (string)($_cal['name'] ?? '');
                    // date_and_time_range is pre-formatted markup from the
                    // calendar module — not h()'d, same as legacy.
                    $_cal_range = (string)($_cal['date_and_time_range'] ?? '');
                }
            }
            $row_values['__item_calendar_event_name']  = h($_cal_name);
            $row_values['__item_calendar_event_dates'] = $_cal_range;
            $row_values['__item_calendar_event']       = ($_cal_name !== '' || $_cal_range !== '')
                ? '<div class="pg-cart-calendar-event small text-muted mt-1">'
                  . ($_cal_name !== '' ? '<span class="fw-semibold">' . h($_cal_name) . '</span><br>' : '')
                  . $_cal_range
                  . '</div>'
                : '';

            // ── Recurring grouping ─────────────────────────────────────
            // Same "mark the first row of the run" trick as recipients. The
            // period label comes from the order item's own choice when the
            // customer was allowed to pick one, otherwise the product default.
            $_rec_is    = !empty($item['is_recurring']);
            $_rec_start = ($_rec_is && !$_pg_prev_rec);
            if ($_rec_is) $_pg_prev_rec = true;

            $_rec_period = (string)($item['recurring_payment_period'] !== ''
                ? $item['recurring_payment_period'] : $item['payment_period']);
            $row_values['__item_is_recurring']       = $_rec_is ? '1' : '';
            $row_values['__item_recurring_period']   = $_rec_period !== '' ? h(lang($_rec_period)) : '';
            $row_values['__item_recurring_payments'] = ((int)$item['recurring_number_of_payments'] > 0)
                ? (string)(int)$item['recurring_number_of_payments'] : '';
            // First charge date in the site's date format; blank when the row
            // is not recurring or the schedule has not been written yet.
            $_rec_start_raw = (string)$item['recurring_start_date'];
            $row_values['__item_recurring_start_date'] = ($_rec_is && $_rec_start_raw !== '' && $_rec_start_raw !== '0000-00-00')
                ? h(prepare_form_data_for_output($_rec_start_raw, 'date', false)) : '';
            $row_values['__item_starts_recurring']   = $_rec_start ? '1' : '';
            $row_values['__item_recurring_heading']  = $_rec_start
                ? '<div class="pg-cart-recurring-heading fw-semibold mt-3 mb-2">'
                  . h(lang('Recurring Charges')) . '</div>'
                : '';

            $row_values['__item_ship_to_name']      = $_rcp_show ? h($_rcp_name) : '';
            $row_values['__item_starts_recipient']  = $_rcp_start ? '1' : '';
            // Pre-built band for designers who just want the legacy look
            // without composing a bound heading themselves.
            $row_values['__item_recipient_heading'] = $_rcp_start
                ? '<div class="pg-cart-recipient-heading fw-semibold mt-3 mb-2">'
                  . h(lang('Ship to')) . ' <span class="text-primary">' . h($_rcp_name) . '</span></div>'
                : '';

            // A row is swept before the static values are filled: the
            // currency beside a donation's amount box is the row's too.
            $row_values['__currency_symbol'] = $currency_symbol;
            $row_values['__currency_code']   = h($_cart_currency_code);
            $_cart_row_flags = pg_cart_row_flags($item, $row_values);
            $row_html = pg_sw_fill_longest($loop_template, $row_values);
            $row_html = pg_cart_row_visibility(pg_sw_sweep_tokens($row_html), $_cart_row_flags);
            if ($_it_is_donation || $_it_by_offer) {
                $row_html = _pg_cart_retarget_qty_box($row_html, 'quantities[' . (int)$item['item_id'] . ']',
                    (int)$item['item_id'], $_it_is_donation ? $_don_amount : null);
            }
            $row_html = pg_cart_refused_qty_box($row_html, 'quantities[' . (int)$item['item_id'] . ']', $_pg_cart_lf_snapshot);
            foreach ($_cart_extra_tpl as $_k => $_tpl) {
                $_x = pg_cart_row_visibility(pg_sw_sweep_tokens(pg_sw_fill_longest($_tpl, $row_values)), $_cart_row_flags);
                if ($_it_is_donation || $_it_by_offer) {
                    $_x = _pg_cart_retarget_qty_box($_x, 'quantities[' . (int)$item['item_id'] . ']',
                        (int)$item['item_id'], $_it_is_donation ? $_don_amount : null);
                }
                $_x = pg_cart_refused_qty_box($_x, 'quantities[' . (int)$item['item_id'] . ']', $_pg_cart_lf_snapshot);
                $_cart_extra_rows[$_k] .= pg_sw_uniquify_row_ids($_x, $widget_id, ($_k + 1) * 100000 + $idx);
            }

            // Auto-append form data when the row HAS form_data_html AND the
            // item template places no `__item_form_data_html`. Without this
            // fallback, products with order
            // forms (a gift card's recipient email, message, delivery date)
            // would silently lose the data the visitor entered at add-to-
            // cart time on legacy cart trees that pre-date the new token.
            // Designer who DOES place the token retains full control over
            // where the form data appears within the row.
            if (!empty($row_values['__item_form_data_html']) && !$_cart_form_placed) {
                $row_html .= $row_values['__item_form_data_html'];
            }
            // Same fallback for the gift-card recipient block. Required here,
            // not merely convenient: `recipient_email_address` is validated
            // downstream, so a cart tree without the token would block checkout
            // with no visible cause.
            if (!empty($row_values['__item_gift_card_html']) && !$_cart_gift_placed) {
                $row_html .= $row_values['__item_gift_card_html'];
            }
            // And for the recurring schedule: without the controls the row
            // would silently keep the product's schedule while the product
            // promises the customer may change it.
            if (!empty($row_values['__item_recurring_schedule_html']) && !$_cart_sched_placed) {
                $row_html .= $row_values['__item_recurring_schedule_html'];
            }

            // Uniquify Bootstrap component IDs per item row.
            // `for="…"` is suffixed alongside `id="…"` — the product-form and
            // gift-card blocks appended above pair every input with a
            // <label for="…">, and rewriting only the id would break that
            // association (clicking the label would stop focusing its field,
            // and screen readers would announce the input unlabelled).
            // `name=` is deliberately NOT rewritten: the server matches those
            // verbatim (order_item_<id>_quantity_number_<n>_…).
            $row_html = pg_sw_uniquify_row_ids($row_html, $widget_id, $idx);

            $loop_rendered .= $row_html;
        }
    }

    // The recurring amount of each payment period, formatted.
    $_cart_periods = array();
    foreach (pg_cart_payment_periods($items) as $_period => $_cents) $_cart_periods[$_period] = $fmt_money($_cents);

    // The rows of the cart's lists (widgets_lists_cart.php), filed only when
    // the tree drew one.
    $_cart_lists = pg_sw_list_wanted('cart');
    if ($_cart_lists) pg_sw_list_publish('cart', pg_sw_list_cart_rows($items, $_cart_offers, $_cart_periods));

    // ── Static tokens ──────────────────────────────────────────────────────
    // Currency-bearing tokens are NOT h()'d (entity preservation, see note
    // above). Plain text fields are h()'d as usual.
    // What a classic layout's tables and totals are shown by.
    $_cart_layout_flags = array('has_recurring_items' => $_recurring_cents > 0, 'has_items' => $cart_count > 0,
        // The Total holds a shipping cost. Not has_shipping_cost, which on the
        // express order says that the cart needs shipping.
        'has_shipping_charge' => $shipping_cents > 0)
        + pg_cart_layout_flags($items, $discount_cents,
            $special_offer_lbl !== '' || $special_offer_msg !== '' || $special_offer_code_value !== '', $_cart_currency_code);

    $static_values = array(
        // The key the cart list reads: the whole cart.
        '__ship_to_key'                => '0',
        // Summary numbers (currency symbol included)
        '__cart_subtotal'              => $fmt_money($sub_cents),
        '__cart_tax'                   => pg_cart_tax_estimate_html(
            pg_order_tax_amount_html($order_id, $fmt_money($tax_cents), $tax_cents, true, $_pg_named_taxes), $_pg_tax_estimated && $tax_cents > 0),
        '__cart_surcharge'             => $fmt_money($surcharge_cents),
        '__cart_discount'              => $fmt_money($discount_cents),
        '__cart_shipping'              => pg_order_shipping_amount_html($order_id, $fmt_money($shipping_cents)),
        '__cart_total'                 => $fmt_money($total_cents),
        '__cart_count'                 => (string)$cart_count,
        '__has_shippable_item'         => $has_shippable_item ? '1' : '0',

        // Labels (h()'d — pure text)
        '__shopping_cart_label'        => h($shopping_cart_label),
        '__quick_add_label'            => h($quick_add_label),

        // Quick add box — pick a product from the configured group and add it
        // without leaving the cart. Own <form>, so it goes OUTSIDE the
        // cart-update form (the designer drops it above or beside the table).
        // Empty when no group is set or nothing in it can be bought now.
        // Read only where the design shows it (pg_sw_late()).
        '__quick_add_form'             => pg_sw_late(function () use ($quick_add_group_id, $quick_add_label, $cart_action_url, $request_uri) {
            return _pg_render_quick_add($quick_add_group_id, $quick_add_label, $cart_action_url, $request_uri);
        }),
        '__special_offer_code_label'   => h($special_offer_lbl),
        '__special_offer_code_message' => h($special_offer_msg),
        '__update_button_label'        => h($update_button_label),
        '__checkout_button_label'      => h($checkout_button_label),

        // URLs + messages
        '__checkout_url'               => h($checkout_url),
        '__empty_message'         => h($empty_message),
        '__reference_code'             => h($reference_code),

        // Pre-built form / button HTML (NOT h()'d — these ARE HTML)
        '__special_offer_code_form'    => $special_offer_form,
        '__update_button'              => $update_button_html,
        '__checkout_button'            => $checkout_button_html,

        // Current coupon value (for display "Applied: COUPON123")
        '__special_offer_code'         => h($special_offer_code_value),

        // Applied offers info — alert-style block listing every offer
        // currently affecting the cart (item-level + order-level discount +
        // shipping discount). Empty string when no offers apply.
        '__applied_offers'             => pg_sw_box_mark('offers', $applied_offers_html),

        // Pending offers — bonus products the cart has QUALIFIED for but that
        // only join the basket once the visitor claims them. Own <form>
        // (posts add_pending_offer_… to cart_action.php), so it must not be
        // nested inside the cart-update form — the designer places it in the
        // sidebar or above the item list. Empty when nothing is claimable.
        '__pending_offers'             => pg_sw_late(function () use ($_pg_cart_offers, $cart_action_url, $request_uri) {
            return _pg_render_pending_offers(
                isset($_pg_cart_offers['pending_offers']) ? $_pg_cart_offers['pending_offers'] : array(),
                $cart_action_url,
                $request_uri
            );
        }),

        // Tax / shipping disclaimer — legacy prints this under the cart
        // totals so a visitor doesn't read the subtotal as the final price.
        // Wording adapts to what is actually still unknown: shipping is only
        // mentioned when the cart holds a shippable item AND the site charges
        // shipping; tax only when the site charges tax. Empty when neither
        // applies (all-digital cart on a tax-free site) — no filler sentence.
        // A tax figure already on screen is called an estimate until the
        // checkout took it on the buyer's address; the sentence is then
        // silent about it.
        '__tax_shipping_notice'        => _pg_cart_tax_shipping_notice($has_shippable_item, $tax_cents > 0,
            $_pg_cart_names_shipping && $shipping_cents > 0, $_pg_include, $_pg_tax_estimated),

        // Offline-payment toggle. NOT a customer control — legacy gates it on
        // ECOMMERCE_OFFLINE_PAYMENT plus a logged-in user who is either staff
        // (role < 3) or explicitly flagged `set_offline_payment`. It lets an
        // operator taking an order on the phone mark this cart as payable by
        // bank transfer. Empty string for everyone else, so a visitor never
        // sees a checkbox that would let them skip paying.
        // Submits with the cart-update form via the HTML5 form attribute.
        '__offline_payment_checkbox'   => _pg_cart_offline_payment_checkbox(
            $order_id, $cart_form_id, $shopping_cart_label
        ),

        // Currency switcher. Own <form> posting to update_currency.php — keep
        // it OUTSIDE the cart-update form. Empty unless multicurrency is on
        // and more than one currency is usable.
        '__currency_selector'          => _pg_cart_currency_selector($request_uri),

        // Recurring split. "Bugünün Ücretleri" is what the card is charged
        // now; "Sürekli Yinelenen Ücretler" is what will be billed on each
        // future period. Showing only one number for a cart that mixes the
        // two misstates the amount either way. Both are empty strings when
        // the cart has no recurring rows, so the labels collapse.
        '__cart_today_total'           => $_recurring_cents > 0 ? $fmt_money($_today_cents) : '',
        '__cart_recurring_total'       => $_recurring_cents > 0 ? $fmt_money($_recurring_cents) : '',
        '__has_recurring_items'        => $_recurring_cents > 0 ? '1' : '',
        // A sentence per subscription: what is charged after today, how much
        // and how often. Empty when nothing is.
        '__renewal_notice'             => $_pg_cart_renewals,
        '__applied_offers_count'       => (string)$applied_offers_count,

        // Saved-cart link alert: same UX as Express Order. Visitor sees a
        // dismissible alert with the URL they can revisit later to restore
        // THIS exact cart (orders.reference_code). The function returns ''
        // when the visitor has no in-flight order (initial visit / empty
        // cart), so the token simply renders as nothing in that case.
        // Designer drops `^^__saved_cart_link^^` wherever they want the
        // alert to appear (typically above the cart table).
        '__saved_cart_link'            => _eo_render_saved_cart_link(),
        // A classic layout's own words around the saved cart's address.
        '__retrieve_order_url'         => h(_eo_saved_cart_url()),
        // Raw, like every amount here: the symbol may be an entity.
        '__currency_symbol'            => $currency_symbol,
        '__currency_code'              => h($_cart_currency_code),
        '__cart_payment_periods_html'  => pg_cart_payment_periods_html($_cart_periods),
    );

    // Two-pass token replacement. First the static template, then we wrap the
    // whole thing in the cart-update <form> so EVERY qty input + the Update
    // button submit through it.
    if ($static_html === '') {
        // No loop_area split — the template is the loop body, render once.
        $rendered = pg_sw_fill_longest($loop_template, $static_values);
        $rendered = pg_sw_sweep_tokens($rendered);
        // Same applied_offers placeholder substitution as above.
        if (strpos($rendered, '<!--pg-applied-offers-placeholder-->') !== false) {
            $rendered = str_replace('<!--pg-applied-offers-placeholder-->', pg_sw_box_mark('offers', $applied_offers_html), $rendered);
        }
        $rendered = _pg_sw_resolve_visibility(pg_sw_box_auto('offers', $applied_offers_html) . $rendered, $_cart_layout_flags);
        return _pg_widget_layout_css_once() . $update_form_html . $rendered . _pg_qty_stepper_inline_js() . _pg_remove_from_cart_inline_js();
    }

    $static_html = pg_sw_fill_longest($static_html, $static_values);
    $static_html = pg_sw_sweep_tokens($static_html);

    $body = str_replace('<!--pg-loop-slot-->', $loop_rendered, $static_html);
    foreach ($_cart_extra_rows as $_k => $_rows) $body = str_replace('<!--pg-cart-loop-' . $_k . '-->', $_rows, $body);
    // Replace the applied-offers content type marker with the live alert HTML.
    // Designer drops a `<content contentType="applied_offers">` node in the
    // tree → backend renders `<!--pg-applied-offers-placeholder-->` → we swap
    // it here for the actual alert. Empty replacement when there are no
    // active offers (so the placeholder simply disappears).
    $body = str_replace('<!--pg-applied-offers-placeholder-->', pg_sw_box_mark('offers', $applied_offers_html), $body);

    // Upsell offers were injected as a tree node (right after messages)
    // BEFORE the tree was rendered to HTML, so they\'re already inside
    // $body at the proper position — no string-level prepend needed.
    // The applied offers are added there too. The finish pass keeps that box
    // only while the design shows none (pg_sw_box_settle()): not the content
    // element, not a box bound to the section, not the cart.offers list.
    if ($applied_offers_html !== '') {
        $_offers_auto = pg_sw_box_auto('offers', $applied_offers_html);
        // Inject applied offers right after messages in $body via simple
        // marker swap. The messages node emits a known wrapper we can split
        // on; if not present, prepend to the form body as a last resort.
        $body = preg_replace(
            '/(<div[^>]*class="[^"]*pg-cart-upsell-auto[^"]*"[^>]*>.*?<\/div>)/s',
            '$1' . pg_regex_replacement($_offers_auto),
            $body,
            1,
            $_replaced
        );
        if (empty($_replaced)) {
            // No upsell anchor — prepend applied to the body.
            $body = $_offers_auto . $body;
        }
    }

    $body = _pg_sw_resolve_visibility($body, $_cart_layout_flags);
    return _pg_widget_layout_css_once() . $update_form_html . $body . _pg_qty_stepper_inline_js() . _pg_remove_from_cart_inline_js();
}

/**
 * The addresses the express order widget takes the tax on when it draws the
 * page: the ones its form shows and will post, so the tax shown is the tax
 * submit_order() recomputes from them.
 *
 * A recipient takes the form's country and state when the form holds a
 * country for it, else its stored row (an empty row until the first submit).
 * Billing takes the form's own values, except when "billing same as
 * shipping" is ticked on an order with exactly one recipient that has a
 * country: then it is that recipient's address, as express_order.php copies
 * it on submit.
 *
 * @param array  $recipients        list of ship_tos rows: id, country, state
 * @param array  $fields            the form's values: billing_country, billing_state,
 *                                  shipping_<id>_country, shipping_<id>_state
 * @param string $same_as_shipping  the billing_same_as_shipping value
 * @return array billing => [country, state], ship_tos => [id => [country, state]]
 */
function pg_express_order_tax_addresses($recipients, $fields, $same_as_shipping)
{
    $fields = (array) $fields;
    $value = function ($key) use ($fields) {
        return isset($fields[$key]) ? trim((string) $fields[$key]) : '';
    };

    $ship_tos = array();
    foreach ((array) $recipients as $recipient) {
        $id = (int) ($recipient['id'] ?? 0);
        if ($id <= 0) continue;
        $country = $value('shipping_' . $id . '_country');
        if ($country !== '') {
            $ship_tos[$id] = array('country' => $country, 'state' => $value('shipping_' . $id . '_state'));
        } else {
            $ship_tos[$id] = array(
                'country' => (string) ($recipient['country'] ?? ''),
                'state'   => (string) ($recipient['state'] ?? ''),
            );
        }
    }

    $billing = array('country' => $value('billing_country'), 'state' => $value('billing_state'));
    if (((string) $same_as_shipping === '1') && (count($ship_tos) === 1)) {
        $only = reset($ship_tos);
        if ($only['country'] !== '') $billing = $only;
    }

    return array('billing' => $billing, 'ship_tos' => $ship_tos);
}

/**
 * Takes the tax of the session's order on the address the express order page
 * shows: the billing address is written to orders.billing_country /
 * billing_state (the tax pass reads it there for lines without a recipient),
 * the recipients are taxed on the form's address through
 * update_order_item_taxes()'s map. Nothing is written to ship_tos: the
 * shipping method, `complete` and the order screens read that row, and it
 * gets the address only on submit. Shared by the widget's render and the
 * eo_tax_totals action, so both take the tax the same way.
 *
 * @param int    $order_id          the session's order; 0 takes the tax on the stored addresses
 * @param array  $ship_tos          the order's ship_tos rows (id, country, state)
 * @param array  $fields            billing_country, billing_state, shipping_<id>_country / _state
 * @param string $same_as_shipping  billing_same_as_shipping as posted
 */
function pg_express_order_tax_pass($order_id, $ship_tos, $fields, $same_as_shipping)
{
    if (!defined('ECOMMERCE_TAX') || ECOMMERCE_TAX !== true || !function_exists('update_order_item_taxes')) return;

    $map = array();
    if ((int) $order_id > 0) {
        $addresses = pg_express_order_tax_addresses($ship_tos, $fields, $same_as_shipping);
        $map = $addresses['ship_tos'];
        // Drawing the page is no form of the visit's: an order somebody else is
        // paying keeps its billing address.
        if ($addresses['billing']['country'] !== '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');
            pg_order_under_payment_bill((int) $order_id, function () use ($addresses, $order_id) {
                db("UPDATE orders SET billing_country = '" . e($addresses['billing']['country']) . "',"
                 . " billing_state = '" . e($addresses['billing']['state']) . "'"
                 . " WHERE id = '" . (int) $order_id . "'");
            });
        }
    }

    update_order_item_taxes($map);
}

/**
 * The cart lines as pg_express_order_charged_totals() reads them, from the
 * order_items rows joined to their product (price, quantity, tax_total,
 * line_tax_rate, recurring, recurring_start_date, recurring_start_days,
 * gift_card, selection_type).
 *
 * @param array $items
 * @return array
 */
function pg_express_order_total_lines($items)
{
    $lines = array();
    foreach ((array) $items as $it) {
        $lines[] = array(
            'id'                   => (int) ($it['item_id'] ?? 0),
            'price'                => $it['price'],
            'quantity'             => $it['quantity'],
            'tax_total'            => $it['tax_total'],
            'tax_rate'             => isset($it['line_tax_rate']) ? $it['line_tax_rate'] : null,
            'recurring'            => $it['recurring'],
            'recurring_start_date' => $it['recurring_start_date'],
            'start_days'           => $it['recurring_start_days'],
            'gift_card'            => $it['gift_card'],
            'donation'             => (($it['selection_type'] ?? '') === 'donation'),
        );
    }
    return $lines;
}

/**
 * The express order page's totals as submit_order() will charge them
 * (pg_express_order_charged_totals()), with the cart's order discount, the
 * applied gift cards and the recipients' shipping as they are charged it
 * (pg_order_shipping_costs()), plus that shipping as shipping_drawn: the
 * totals may charge it a minor unit lower (pg_order_charges_reachable()), and
 * the page's shipping script keeps that while the methods picked are the
 * stored ones. shipping_untaxed is the line that says it is without tax,
 * tax_included the tax as a cart whose prices hold it says it ('' else) and
 * tax_taken_out the line about a tax taken out of the prices; tax_lines the
 * tax by name (pg_order_tax_lines()).
 *
 * @param int   $order_id
 * @param array $lines           pg_express_order_total_lines()
 * @param bool  $needs_shipping  shipping on and a shippable line in the cart
 * @return array  pg_express_order_charged_totals()'s keys, shipping_drawn, and what the
 *                applied cards could pay of another total (pg_gift_card_applied_discount()'s
 *                arguments): gift_card_credit, gift_card_cards, gift_card_lines; minor units
 */
function pg_express_order_live_totals($order_id, $lines, $needs_shipping)
{
    // A gift card is not taken on an order of gift cards alone; submit_order()
    // removes the applied ones then.
    $gift_card_balance = array('credit' => 0, 'cards' => 0);
    if ((int) $order_id > 0 && defined('ECOMMERCE_GIFT_CARD') && ECOMMERCE_GIFT_CARD == true) {
        $gift_card_balance = pg_gift_card_applied_balances($order_id);
    }
    $shipping_costs = ((int) $order_id > 0 && $needs_shipping) ? pg_order_shipping_costs($order_id) : array();
    $shipping_drawn = (int) array_sum(array_column($shipping_costs, 'cost'));
    $order_discount = isset($_SESSION['ecommerce']['order_discount']) ? $_SESSION['ecommerce']['order_discount'] : 0;
    $clearcommerce = (defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD == true)
        && (defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce');
    $by_id = array_column((array) $lines, null, 'id');
    $lines = array_values(pg_order_shipping_apart($order_id, array_filter($by_id, function ($line) use ($clearcommerce) {
        return pg_order_line_charged_today(!empty($line['recurring']), $line['recurring_start_date'], $line['start_days'], date('Y-m-d'), $clearcommerce);
    }), 'tax_rate') + $by_id);
    $step = pg_order_money_step((int) $order_id);
    $include = pg_order_include_tax($order_id);
    $totals = pg_express_order_charged_totals(
        $lines,
        $order_discount,
        $shipping_drawn,
        $gift_card_balance,
        defined('ECOMMERCE_SURCHARGE_PERCENTAGE') ? (float) ECOMMERCE_SURCHARGE_PERCENTAGE : 0,
        date('Y-m-d'),
        $clearcommerce,
        pg_order_charges_settle_rates(),
        $step,
        $include
    );
    $totals['tax_included'] = pg_order_tax_included_text($include, $totals['tax']);
    $totals['tax_taken_out'] = pg_cart_tax_taken_out_text($order_id);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_lines.php');
    $totals['tax_lines'] = pg_order_tax_lines($order_id, $totals['tax'], $order_discount);
    $totals['shipping_drawn'] = $shipping_drawn;
    $totals['shipping_untaxed'] = pg_order_shipping_untaxed_text($shipping_costs, false);
    return $totals + pg_express_order_gift_card_room($lines, $order_discount, $gift_card_balance, date('Y-m-d'), $clearcommerce, $step, $include);
}

/**
 * What the applied cards could pay of the express order page's total once
 * the shipping changes, for the page's script: their balances, none on an
 * order of gift cards alone, and the part of the total that is gift card
 * lines, which no card pays (pg_gift_card_applied_discount()). Pure.
 *
 * @param array  $lines             pg_express_order_total_lines()
 * @param int    $order_discount
 * @param array  $gift_card_balance pg_gift_card_applied_balances()
 * @param string $today             Y-m-d
 * @param bool   $clearcommerce     the gateway charges recurring lines itself
 * @param int    $step              the cart currency's smallest unit in hundredths
 * @param mixed  $include           whether the prices hold their tax (pg_order_include_tax())
 * @return array gift_card_credit, gift_card_cards, gift_card_lines, minor units
 */
function pg_express_order_gift_card_room($lines, $order_discount, $gift_card_balance, $today, $clearcommerce, $step = 1, $include = 0)
{
    $room = array('gift_card_credit' => 0, 'gift_card_cards' => 0, 'gift_card_lines' => 0);
    $credit = max(0, (int) ($gift_card_balance['credit'] ?? 0));
    $cards = max(0, (int) ($gift_card_balance['cards'] ?? 0));
    if ($credit + $cards === 0) return $room;

    foreach ((array) $lines as $line) {
        if (!empty($line['gift_card'])) continue;
        $charged = pg_order_charged_today_totals($lines, $order_discount, $today, $clearcommerce, $step, $include);
        return array(
            'gift_card_credit' => $credit,
            'gift_card_cards'  => $cards,
            'gift_card_lines'  => (int) pg_gift_card_lines_part($charged['charged'], $charged['discount'], $step, $include),
        );
    }
    return $room;
}

/**
 * The address fields the eo_tax_totals action takes from a request: the
 * billing country and state, and the country and state of the order's own
 * recipients only (a shipping_<id>_ field of any other id is dropped), as
 * trimmed strings, the shipping ones only while shipping is on.
 *
 * @param array $request
 * @param array $ship_to_ids  the ids of the session order's ship_tos rows
 * @param bool  $shipping     ECOMMERCE_SHIPPING
 * @return array  ['fields' => name => value, 'same_as_shipping' => '1' or '']
 */
function pg_express_order_live_tax_fields($request, $ship_to_ids, $shipping)
{
    $value = function ($name) use ($request) {
        $v = isset($request[$name]) && is_scalar($request[$name]) ? trim((string) $request[$name]) : '';
        return mb_substr($v, 0, 100);
    };

    $fields = array('billing_country' => $value('billing_country'), 'billing_state' => $value('billing_state'));
    if ($shipping) {
        foreach ((array) $ship_to_ids as $id) {
            $prefix = 'shipping_' . (int) $id . '_';
            $fields[$prefix . 'country'] = $value($prefix . 'country');
            $fields[$prefix . 'state']   = $value($prefix . 'state');
        }
    }

    $same = $value('billing_same_as_shipping');

    return array('fields' => $fields, 'same_as_shipping' => ($same === '1' || $same === 'true') ? '1' : '');
}

/**
 * The eo_tax_totals action's answer: the figures the express order page
 * redraws, in the base currency's minor units.
 *
 * @param array $totals  pg_express_order_live_totals()
 * @return array
 */
function pg_express_order_live_tax_answer($totals)
{
    $answer = array('status' => 'success');
    foreach (array('subtotal', 'discount', 'tax', 'total', 'total_with_surcharge', 'surcharge', 'shipping_drawn', 'shipping',
        'gift_card_discount', 'gift_card_credit', 'gift_card_cards', 'gift_card_lines') as $key) {
        $answer[$key] = (int) ($totals[$key] ?? 0);
    }
    foreach (array('shipping_untaxed', 'tax_included', 'tax_taken_out') as $key) {
        $answer[$key] = (string) ($totals[$key] ?? '');
    }
    $answer['tax_lines'] = array_map(function ($line) {
        return array('name' => pg_tax_line_name($line), 'amount' => (int) $line['amount']);
    }, $totals['tax_lines'] ?? array());
    return $answer;
}

/**
 * The rates one cart line is taxed at now, by the rules of the checkout's
 * tax pass (update_order_item_taxes()): its address's zone or EU list rate,
 * the product's own rate and rate class, the tax-exempt box and the reverse
 * charge. The address of a recipient can be on the checkout's form only and
 * not in ship_tos; its line is then trusted at any rate that is in use, and
 * previewed on the billing address. Pure.
 *
 * @param array      $line    ship_to_id, taxable, tax_rate and tax_class of the product
 * @param array|null $address country, zone_rate (pg_tax_buyer_zone_rate()) and list_country
 *                            (pg_tax_buyer_list_country()); null when the order has none
 * @param bool       $known   the address is the line's own; false for a stand-in or none
 * @param array      $order   mode (pg_vat_order_tax_mode()), site_country, date (Y-m-d)
 *                            and rates: every tax zone's and listed rate of now
 * @return array today_rate => float|null (null without an address), today_rates => float[],
 *               today_known => bool: the line's own address (or the exempt box) gives the rate
 */
function pg_cart_line_today_rates($line, $address, $known, $order)
{
    if ($order['mode'] === 'exempt') {
        return array('today_rate' => 0.0, 'today_rates' => array(0.0), 'today_known' => true);
    }

    $rate = null;

    if ($address !== null) {
        $rate = pg_tax_class_line_rate(true, $line['taxable'] ?? 0, $line['tax_rate'] ?? null, $address['zone_rate'],
            (string) $address['list_country'], (string) ($line['tax_class'] ?? 'standard'), $order['date']);
        $charged = pg_vat_reverse_charge_lines(array(array(
            'rate'       => $rate,
            'country'    => (string) $address['country'],
            'ship_to_id' => (int) ($line['ship_to_id'] ?? 0),
        )), $order['mode'], $order['site_country']);
        $rate = (float) $charged[0]['rate'];
    }

    if ($known && ($rate !== null)) {
        return array('today_rate' => $rate, 'today_rates' => array($rate), 'today_known' => true);
    }

    // No tax is always possible: an address in no zone, or the reverse charge.
    $rates = array(0.0);

    if (!empty($line['taxable'])) {
        $own = $line['tax_rate'] ?? null;
        $rates = array_merge($rates, array_map('floatval', (($own === null) || ($own === '')) ? $order['rates'] : array($own)));
    }

    return array('today_rate' => $rate, 'today_rates' => array_values(array_unique($rates)), 'today_known' => false);
}

/**
 * Whether the order's billing address is the buyer's own. Opening the express
 * order page writes the shop's default country on the order before anybody
 * typed an address: that country alone is nobody's.
 *
 * @param array  $order           billing_country, billing_state, billing_address_1, billing_city, billing_zip_code
 * @param string $default_country the country the checkout's form starts with
 * @return bool
 */
function pg_cart_billing_is_buyers($order, $default_country)
{
    $country = trim((string) ($order['billing_country'] ?? ''));

    if ($country === '') return false;
    if (strcasecmp($country, trim((string) $default_country)) !== 0) return true;

    foreach (array('billing_state', 'billing_address_1', 'billing_city', 'billing_zip_code') as $field) {
        if (trim((string) ($order[$field] ?? '')) !== '') return true;
    }

    return false;
}

/**
 * The cart's lines with the rates the order's own address gives now
 * (pg_cart_line_today_rates()), for pg_cart_estimate_tax().
 *
 * @param array $lines    rows: ship_to_id, taxable, tax_rate, tax_class
 * @param int   $order_id the cart
 * @param array $addresses ship_to_id => [country, state] taken instead of the stored ones
 * @return array the lines, each with today_rate, today_rates and today_known
 */
function pg_cart_tax_lines_today($lines, $order_id, $addresses = array())
{
    $order_id = (int) $order_id;
    $with_vat = function_exists('pg_vat_order_ready') && pg_vat_order_ready();
    $row = db_item("SELECT billing_country, billing_state, billing_address_1, billing_city, billing_zip_code, tax_exempt" . ($with_vat ? ", vat_id" : "")
        . " FROM orders WHERE id = '" . $order_id . "'");

    if (!is_array($row) || !$row || !$lines) return $lines;

    $date = date('Y-m-d');
    $read = function ($country, $state) use ($date) {
        if (trim((string) $country) === '') return null;
        $list_country = '';
        $zone_rate = pg_tax_rate_for_buyer_address((string) $country, (string) $state, $date, $list_country);
        return array('country' => (string) $country, 'state' => (string) $state, 'zone_rate' => $zone_rate, 'list_country' => $list_country);
    };
    $billing = $read($row['billing_country'], $row['billing_state']);
    $recipients = array();

    foreach ((array) db_items("SELECT id, country, state FROM ship_tos WHERE order_id = '" . $order_id . "'") as $ship_to) {
        $address = $addresses[(int) $ship_to['id']] ?? $ship_to;
        $recipients[(int) $ship_to['id']] = $read($address['country'] ?? '', $address['state'] ?? '');
    }

    $rates = (array) db_values("SELECT DISTINCT tax_rate FROM tax_zones");

    if (pg_tax_by_country_on()) {
        foreach (pg_eu_vat_rates() as $listed) {
            $rates[] = pg_eu_vat_rate($listed[0], $listed[1], $date);
        }
    }

    $order = array(
        'mode'         => pg_vat_order_tax_mode($row['tax_exempt'], (string) ($row['vat_id'] ?? '')),
        'site_country' => function_exists('pg_erp_store_country') ? (string) pg_erp_store_country() : '',
        'date'         => $date,
        'rates'        => array_filter($rates),
    );
    $mode = $order['mode'];
    $exempt_places = pg_checkout_exempt_places($mode, $order_id);
    $buyers = pg_cart_billing_is_buyers($row, _eo_default_country());

    foreach ($lines as $key => $line) {
        $ship_to_id = (int) ($line['ship_to_id'] ?? 0);
        $own = ($ship_to_id > 0) ? ($recipients[$ship_to_id] ?? null) : $billing;
        $order['mode'] = pg_tax_mode_at($mode, $exempt_places, $own['country'] ?? '', $own['state'] ?? '');
        $lines[$key] = pg_cart_line_today_rates($line, ($own !== null) ? $own : $billing, $own !== null, $order) + $line;
        $lines[$key]['has_address'] = $buyers || (($ship_to_id > 0) && ($own !== null));
    }

    return $lines;
}

/**
 * The tax of each cart line before the checkout: the stored line taxes
 * (order_items.tax_total, written by the checkout's tax pass on the buyer's
 * address) with the rate each was charged at while every taxable line has
 * one, else the preview on the site's default rate over the whole cart.
 *
 * A line counts as untaxed when its tax_total is 0 although the preview would
 * tax it (taxable product, rate above 0): a product added after the visitor
 * once reached the checkout. The whole cart is then previewed rather than
 * only that line, so the tax is taken once per rate on the sum of the lines,
 * as the checkout takes it (pg_tax_by_rate()), and not rounded per batch.
 *
 * The stored taxes are also stale when the amounts changed after the
 * checkout (a quantity, a donation amount, an offer's price): with the
 * charged rate on the line (order_items.tax_rate), the lines of each charged
 * rate must still give their stored tax on today's amounts, and a stored tax
 * with no charged rate cannot be checked. Every quantity and price writer
 * would otherwise have to clear tax_total. A line without the charged_rate
 * key (a schema before the column) is trusted as before.
 *
 * A line the checkout charged at a rate of 0 with no tax (the order is
 * tax-exempt, or the buyer's address is in no tax zone) is not untaxed: the
 * checkout decided it, and previewing it on the default rate showed a tax
 * that is never charged.
 *
 * A line may carry the rates its address gives now
 * (pg_cart_line_today_rates()). A line the checkout charged at a rate that
 * is not among them is stale, as after a tax zone's rate changed, and the
 * preview takes a line at its today_rate where that is known: a buyer abroad
 * is shown their own zone's rate, not the default country's. A line without
 * them is trusted and previewed on the default rate.
 *
 * A line not charged with the order (a recurring line that starts later,
 * pg_order_line_charged_today()) is taxed alone, as the checkout takes it
 * (pg_order_line_taxes()), both in the check of the stored taxes and in the
 * preview.
 *
 * Each line's rate is the one its tax was taken at, so the order discount
 * can take the tax again on what it leaves (pg_order_charged_tax()): the
 * charged rate of a stored tax, the preview rate of a previewed one, 0 for a
 * line that carries no tax, and null for a stored tax whose rate was not
 * kept (the checkout then lowers the tax by the discount's share).
 *
 * @param array       $lines         per active line: price, quantity, tax_total,
 *                                   taxable, tax_rate (products.tax_rate, null for the zone's),
 *                                   charged_rate (order_items.tax_rate, when the column exists),
 *                                   recurring, recurring_start_date, start_days,
 *                                   today_rate and today_rates (pg_cart_line_today_rates()) where read
 * @param float|false $default_rate  pg_shop_own_rate(): false when the shop has none
 * @param string|null $today         Y-m-d; null for today
 * @param bool        $clearcommerce the gateway charges recurring lines itself
 * @param int         $step          the cart currency's smallest unit in hundredths (pg_order_line_taxes())
 * @param mixed       $include       whether the prices hold their tax (pg_order_include_tax())
 * @param bool|null   $previewed     set to whether the taxes are the preview, not the checkout's
 * @return array  key => ['tax' => int minor units, 'rate' => float|null], in the order given
 */
function pg_cart_estimate_line_taxes($lines, $default_rate, $today = null, $clearcommerce = false, $step = 1, $include = 0, &$previewed = null)
{
    $estimate = array();
    $preview = array();
    $untaxed = false;
    $charged = array();
    $today = ($today === null) ? date('Y-m-d') : (string) $today;

    foreach ((array) $lines as $key => $line) {
        $tax_total = (int) ($line['tax_total'] ?? 0);
        // The whole line, as the checkout's tax pass takes it.
        $amount = (int) ($line['price'] ?? 0) * max(1, (int) ($line['quantity'] ?? 1));
        $alone = !pg_order_line_charged_today(!empty($line['recurring']), (string) ($line['recurring_start_date'] ?? ''),
            (int) ($line['start_days'] ?? 0), $today, $clearcommerce);
        $stored_rate = null;
        $checkout_took_none = false;
        if (array_key_exists('charged_rate', (array) $line)) {
            $charged_rate = (float) ($line['charged_rate'] ?? 0);
            if ($charged_rate > 0) {
                $group = sprintf('%.3F', $charged_rate);
                $charged[$group]['lines'][$key] = array('amount' => $amount, 'rate' => $charged_rate, 'alone' => $alone);
                $charged[$group]['stored'] = ($charged[$group]['stored'] ?? 0) + $tax_total;
                $stored_rate = $charged_rate;
            } elseif ($tax_total !== 0) {
                $untaxed = true;
            } elseif (($line['charged_rate'] ?? null) !== null && (string) $line['charged_rate'] !== '') {
                // The checkout charged it at 0: exempt, or in no tax zone.
                $checkout_took_none = true;
            }
            // Charged at a rate its address does not give any more.
            if ((($charged_rate > 0) || $checkout_took_none) && isset($line['today_rates'])
                && !in_array(sprintf('%.3F', $charged_rate), array_map(function ($rate) { return sprintf('%.3F', $rate); }, $line['today_rates']), true)) {
                $untaxed = true;
            }
        }
        $estimate[$key] = array('tax' => $tax_total, 'rate' => ($stored_rate === null && $tax_total === 0) ? 0.0 : $stored_rate);
        if (empty($line['taxable'])) continue;
        if (isset($line['today_rate'])) {
            $rate = (float) $line['today_rate'];
        } else {
            if ($default_rate === false) continue;
            $rate = (float) get_effective_tax_rate($line['tax_rate'] ?? null, $default_rate);
        }
        if ($rate <= 0) continue;
        $preview[$key] = array('amount' => $amount, 'rate' => $rate, 'alone' => $alone);
        if (($tax_total === 0) && !$checkout_took_none) $untaxed = true;
    }

    foreach ($charged as $group) {
        if ((int) array_sum(pg_order_line_taxes($group['lines'], $step, $include)) !== $group['stored']) $untaxed = true;
    }

    $previewed = $untaxed;

    if (!$untaxed) return $estimate;

    $taxes = pg_order_line_taxes($preview, $step, $include);
    foreach (array_keys($estimate) as $key) {
        $estimate[$key] = isset($preview[$key])
            ? array('tax' => (int) $taxes[$key], 'rate' => $preview[$key]['rate'])
            : array('tax' => 0, 'rate' => 0.0);
    }

    return $estimate;
}

/**
 * The tax the cart widget shows before the checkout: the estimated line
 * taxes (pg_cart_estimate_line_taxes()) with the order discount taken off
 * the way the checkout takes it. The lines go through
 * pg_order_charged_today_totals(), the step the express order widget's
 * totals start from, so the cart's tax is the one the checkout charges on
 * the same line taxes: the discount, at most the subtotal charged today, is
 * shared over the lines charged today and their tax taken again per rate on
 * what it leaves. A recurring line that starts later takes no share and
 * keeps its own tax, which the cart still shows.
 *
 * @param array       $lines           pg_cart_estimate_line_taxes()'s lines, in the order of their ids,
 *                                     plus recurring, recurring_start_date, start_days (products.start) and selection_type
 * @param float|false $default_rate    pg_shop_own_rate(): false when the shop has none
 * @param int         $order_discount  the cart's order discount ($_SESSION['ecommerce']['order_discount'])
 * @param string|null $today           Y-m-d; null for today
 * @param bool        $clearcommerce   the gateway charges recurring lines itself
 * @param int         $step            the cart currency's smallest unit in hundredths
 * @param mixed       $include         whether the prices hold their tax (pg_order_include_tax())
 * @return int minor units
 */
function pg_cart_estimate_tax($lines, $default_rate, $order_discount = 0, $today = null, $clearcommerce = false, $step = 1, $include = 0)
{
    $today = ($today === null) ? date('Y-m-d') : (string) $today;
    $estimate = pg_cart_estimate_line_taxes($lines, $default_rate, $today, $clearcommerce, $step, $include);
    $order_lines = array();

    foreach ((array) $lines as $key => $line) {
        $order_lines[] = array(
            'price'                => (int) ($line['price'] ?? 0),
            'quantity'             => (int) ($line['quantity'] ?? 1),
            'tax_total'            => $estimate[$key]['tax'],
            'tax_rate'             => $estimate[$key]['rate'],
            'recurring'            => !empty($line['recurring']),
            'recurring_start_date' => (string) ($line['recurring_start_date'] ?? ''),
            'start_days'           => (int) ($line['start_days'] ?? 0),
            'donation'             => (($line['selection_type'] ?? '') === 'donation'),
        );
    }

    $charged = pg_order_charged_today_totals($order_lines, $order_discount, $today, $clearcommerce, $step, $include);

    return $charged['tax'] + $charged['later_tax'];
}

/**
 * The amounts of the session's cart before the checkout, in minor units of
 * the cart's own currency: the one place the cart page and the storefront API
 * take them from. The orders row holds none of them until the order is placed.
 *
 *   subtotal   the lines
 *   discount   the order discount apply_offers_to_cart() left in the session
 *   shipping   of the recipients' chosen methods, 0 before the shipping step
 *   tax        the stored line taxes (order_items.tax_total, written by the
 *              checkout's tax pass) while every taxable line has one at a rate
 *              the order's address still gives, else a preview over the whole
 *              cart on that address or the shop's own rate, less the
 *              discount's share (pg_cart_estimate_tax())
 *   total      as submit_order() writes it, without gift cards and surcharge
 *
 * The lines are read in the order of their ids, as the checkout reads them, so
 * a minor unit left over by the spread lands alike.
 *
 * @param int $order_id the session's order
 * @return array the amounts above; tax_estimated, tax_included (the prices
 *               hold it), line_taxes (line id => tax, rate), and tax_lines and
 *               estimate, pg_cart_tax_lines()'s arguments
 */
function pg_cart_totals($order_id)
{
    $order_id = (int) $order_id;
    $subtotal = (int) get_order_subtotal();
    $discount = (int) ($_SESSION['ecommerce']['order_discount'] ?? 0);
    $shipping = max(0, (int) pg_order_shipping_sum($order_id));
    $lines = (array) db_items(
        "SELECT oi.id AS item_id, oi.price, oi.quantity, oi.tax_total, oi.recurring_start_date,
                oi.ship_to_id, p.taxable, p.tax_rate, p.recurring, p.start AS start_days, p.selection_type"
         . (pg_schema_has('products', 'tax_class') ? ", p.tax_class" : "")
         . (pg_schema_has('order_items', 'tax_rate') ? ", oi.tax_rate AS charged_rate" : "") . "
         FROM order_items oi
         LEFT JOIN products p ON oi.product_id = p.id
         WHERE oi.order_id = '" . $order_id . "'" . pg_order_item_active_sql('oi') . "
         ORDER BY oi.id ASC");
    $default_rate = ((!defined('ECOMMERCE_TAX') || ECOMMERCE_TAX == true) && function_exists('get_tax_rate_for_address'))
        ? pg_shop_own_rate() : false;

    // The rates the order's own address gives now: a zone's or a product's
    // rate may have changed since the checkout.
    if (function_exists('pg_tax_switched_on') && pg_tax_switched_on()) {
        $lines = pg_cart_tax_lines_today($lines, $order_id);
    }

    $include = pg_order_include_tax($order_id);
    $lines = pg_shop_own_rate_lines($lines);
    $estimate = array(
        $default_rate,
        $discount,
        date('Y-m-d'),
        (defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD == true)
            && (defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce'),
        pg_order_money_step($order_id),
        $include,
    );
    $tax = pg_cart_estimate_tax($lines, ...$estimate);
    $line_taxes = array();

    foreach (pg_cart_estimate_line_taxes($lines, $default_rate, $estimate[2], $estimate[3], $estimate[4], $include) as $key => $line_tax) {
        $line_taxes[(int) $lines[$key]['item_id']] = $line_tax;
    }

    return array(
        'subtotal' => $subtotal,
        'discount' => $discount,
        'shipping' => $shipping,
        'tax' => $tax,
        'total' => max(0, $subtotal + pg_order_tax_added($include, $tax) + $shipping - $discount),
        'tax_estimated' => $lines ? pg_cart_tax_is_estimate($lines, ...$estimate) : true,
        'tax_included' => (bool) $include,
        'line_taxes' => $line_taxes,
        'tax_lines' => $lines,
        'estimate' => $estimate,
    );
}

/**
 * Whether the tax pg_cart_estimate_tax() gives is still an estimate: the
 * preview, or a tax no address of the buyer stands behind. It is not once
 * the checkout's tax pass took every taxable line on the order's address and
 * its taxes still fit the cart. Takes that function's arguments; pure.
 *
 * @param array $lines  as for pg_cart_estimate_tax(), with has_address where
 *                      read (pg_cart_tax_lines_today())
 * @return bool false for a cart with nothing taxable
 */
function pg_cart_tax_is_estimate($lines, $default_rate, $order_discount = 0, $today = null, $clearcommerce = false, $step = 1, $include = 0)
{
    $previewed = false;
    pg_cart_estimate_line_taxes($lines, $default_rate, $today, $clearcommerce, $step, $include, $previewed);

    foreach ((array) $lines as $line) {
        if (empty($line['taxable'])) continue;
        if ($previewed) return true;
        if (isset($line['has_address']) && !$line['has_address']) return true;
        // The tax pass writes the rate, 0 included, on every line it takes.
        if (array_key_exists('charged_rate', $line) && (string) $line['charged_rate'] === '') return true;
    }

    return false;
}

/**
 * The cart's tax with the word under it that it is an estimate.
 *
 * @param string $html      the tax as it is printed
 * @param bool   $estimated
 * @return string HTML; $html alone for a tax the checkout took
 */
function pg_cart_tax_estimate_html($html, $estimated)
{
    return $estimated ? '<span style="display: block; text-align: end">' . $html . '</span>'
        . '<small class="pg-cart-tax-estimate" style="display: block; text-align: end">' . h(lang('Estimated, final at checkout')) . '</small>' : $html;
}

/**
 * What an order's lines come to today, as submit_order() charges them: the
 * lines charged when the order is placed (pg_order_line_charged_today(); a
 * recurring line that starts later is not), their subtotal, the order
 * discount at most that subtotal without its donations
 * (pg_order_charged_discount()) and their tax,
 * never below zero, taken again per rate on what the discount leaves of them
 * (pg_order_charged_tax()). The express order widget's totals and the cart
 * widget's tax both start here, so the two cannot come to different taxes on
 * the same lines.
 *
 * @param array  $lines           per line, in the order of their ids: price, quantity, tax_total
 *                                (the whole line), tax_rate (the line's, null when not kept),
 *                                recurring, recurring_start_date, start_days (the product's start),
 *                                donation
 * @param int    $order_discount  the cart's order discount
 * @param string $today           Y-m-d
 * @param bool   $clearcommerce   the gateway charges recurring lines itself
 * @param int    $step            the cart currency's smallest unit in hundredths (pg_order_charged_tax())
 * @param mixed  $include         whether the prices hold their tax (pg_order_include_tax())
 * @return array subtotal, discount, tax (of the lines charged today), charged (those lines as
 *               pg_order_charged_tax() reads them, each with its gift_card and donation flags), later_tax (the
 *               lines charged later, as given)
 */
function pg_order_charged_today_totals($lines, $order_discount, $today, $clearcommerce, $step = 1, $include = 0)
{
    $subtotal = 0;
    $tax = 0;
    $later_tax = 0;
    $charged = array();

    foreach ((array) $lines as $line) {
        if (!pg_order_line_charged_today(!empty($line['recurring']), isset($line['recurring_start_date']) ? $line['recurring_start_date'] : '',
            isset($line['start_days']) ? $line['start_days'] : 0, $today, $clearcommerce)) {
            $later_tax += (int) ($line['tax_total'] ?? 0);
            continue;
        }

        $subtotal += (int) $line['price'] * (int) $line['quantity'];
        $tax += (int) $line['tax_total'];
        $charged[] = array(
            'amount' => (int) $line['price'] * max(1, (int) $line['quantity']),
            'rate' => isset($line['tax_rate']) ? $line['tax_rate'] : null,
            'tax' => (int) $line['tax_total'],
            'gift_card' => !empty($line['gift_card']),
            'donation' => !empty($line['donation']),
        ) + (isset($line['apart']) ? array('apart' => (int) $line['apart']) : array());
    }

    $tax = max(0, $tax);
    $discount = pg_order_charged_discount($order_discount, min($subtotal, array_sum(pg_order_discount_amounts($charged))));

    if ($discount && ($subtotal > 0)) {
        $tax = pg_order_charged_tax($charged, $discount, $step, $include);
    }

    return array(
        'subtotal'  => $subtotal,
        'discount'  => $discount,
        'tax'       => $tax,
        'charged'   => $charged,
        'later_tax' => $later_tax,
    );
}

/**
 * What the gift card product lines charged today come to in an order's
 * total, in minor units: their amounts, less their share of the order
 * discount (pg_order_discount_shares(), the share the order's invoice gives
 * each line), plus their tax once that discount is off
 * (pg_order_line_charged_taxes()). Applied store credit may pay only the
 * rest of the total (pg_gift_card_applied_discount()): a gift card product
 * is paid by another method, never by credit.
 *
 * @param array $charged   key => ['amount' => int, 'rate' => float|string|null, 'tax' => int,
 *                         'gift_card' => bool, 'donation' => bool], the lines charged today in the order of their ids
 * @param int   $discount  the order discount charged today, minor units
 * @param int   $step      the order currency's smallest unit in hundredths: whole units, as the
 *                         checkout charges them, unless an amount was kept in hundredths
 *                         (pg_money_step_kept())
 * @param mixed $include   whether the amounts hold their tax, which is then no part of its own
 * @return int  never below zero
 */
function pg_gift_card_lines_part($charged, $discount, $step = 1, $include = 0)
{
    $amounts = array();
    $any = false;

    foreach ((array) $charged as $key => $line) {
        $amounts[$key] = (int) ($line['amount'] ?? 0);
        if (!empty($line['gift_card'])) {
            $any = true;
        }
    }

    if (!$any) {
        return 0;
    }

    $step = pg_money_step_kept($step, array_merge(array((int) $discount), $amounts, array_column((array) $charged, 'tax')));
    $shares = pg_order_discount_shares($discount, $charged, $step);
    $taxes = pg_order_line_charged_taxes($charged, $discount, null, $step, $include);
    $part = 0;

    foreach ((array) $charged as $key => $line) {
        if (!empty($line['gift_card'])) {
            $part += $amounts[$key] - $shares[$key] + pg_order_tax_added($include, max(0, (int) ($taxes[$key] ?? 0)));
        }
    }

    return max(0, $part);
}

/**
 * How much of an order's total the applied cards pay, in minor units. Store
 * credit (a card with a user_id) and plain gift cards together pay at most
 * the part of the total that is not gift card product lines
 * (pg_gift_card_lines_part()), so no applied card ever buys a new gift card;
 * credit is taken first, the plain cards then pay what is left of that part,
 * each at most its balance. Never below zero, never more than the total.
 * In a currency without decimals each part is taken down to whole units
 * ($step 100, pg_currency_minor_step()): the total stays whole and a card
 * never pays more than it holds.
 *
 * @param int $total            the order's total before the cards: lines less discount, tax, shipping
 * @param int $gift_lines_part  pg_gift_card_lines_part()
 * @param int $credit_balance   the applied store credit rows' balance
 * @param int $card_balance     the applied plain gift cards' balance
 * @param int $step             the order currency's smallest unit in hundredths
 * @return array  credit, cards (the part each pays), discount (their sum)
 */
function pg_gift_card_applied_discount($total, $gift_lines_part, $credit_balance, $card_balance, $step = 1)
{
    $step = max(1, (int) $step);
    $total = max(0, (int) $total);
    $room = max(0, $total - max(0, (int) $gift_lines_part));
    $credit = min(max(0, (int) $credit_balance), $room);
    $credit -= $credit % $step;
    $cards = min(max(0, (int) $card_balance), $room - $credit);
    $cards -= $cards % $step;

    return array('credit' => $credit, 'cards' => $cards, 'discount' => $credit + $cards);
}

/**
 * The applied cards' balances of an order, store credit apart from plain
 * gift cards: an applied_gift_cards row whose card has a user_id is credit;
 * a Givex card or a card of no account is plain. Each row counts its
 * old_balance, as the checkout totals read it, turned from the base currency
 * into the order's at the order's rate (pg_order_card_from_base()); when
 * that rate is not known the cards pay nothing.
 *
 * @param int $order_id
 * @return array  credit, cards: minor units
 */
function pg_gift_card_applied_balances($order_id)
{
    $balances = array('credit' => 0, 'cards' => 0);

    if ((int) $order_id <= 0) {
        return $balances;
    }

    $owner = (function_exists('pg_credit_ready') && pg_credit_ready()) ? 'gift_cards.user_id' : '0';
    $rate = pg_order_card_rate_for($order_id);

    foreach ((array) db_items(
        "SELECT applied_gift_cards.old_balance, applied_gift_cards.givex, " . $owner . " AS user_id
        FROM applied_gift_cards
        LEFT JOIN gift_cards ON gift_cards.id = applied_gift_cards.gift_card_id
        WHERE applied_gift_cards.order_id = '" . (int) $order_id . "'") as $row) {
        $credit = empty($row['givex']) && ((int) $row['user_id'] > 0);
        $balances[$credit ? 'credit' : 'cards'] += pg_order_card_from_base($row['old_balance'], $rate);
    }

    return $balances;
}

/**
 * pg_gift_card_lines_part() for order lines given by id, read from the order:
 * for the classic express order and order preview pages, which hold the ids
 * of the lines charged today.
 *
 * @param int[] $item_ids  the order_items charged today
 * @param int   $discount  minor units
 * @return int
 */
function pg_order_items_gift_card_lines_part($item_ids, $discount)
{
    $ids = array_values(array_filter(array_map('intval', (array) $item_ids)));

    if (!$ids) {
        return 0;
    }

    $with_rate = pg_schema_has('order_items', 'tax_rate');
    $lines = array();
    $order_id = 0;

    foreach ((array) db_items("SELECT order_items.id, order_items.order_id, order_items.price, order_items.quantity, order_items.tax_total"
        . ($with_rate ? ", order_items.tax_rate" : "") . ", products.gift_card, products.selection_type
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.id IN (" . implode(', ', $ids) . ")
        ORDER BY order_items.id") as $item) {
        $order_id = (int) $item['order_id'];
        $lines[(int) $item['id']] = array(
            'amount' => (int) $item['price'] * max(1, (int) $item['quantity']),
            'rate' => $with_rate ? $item['tax_rate'] : null,
            'tax' => (int) $item['tax_total'],
            'gift_card' => !empty($item['gift_card']),
            'donation' => ($item['selection_type'] === 'donation'),
        );
    }

    return pg_gift_card_lines_part(pg_order_discount_order_lines($lines, $order_id), $discount, pg_order_money_step($order_id), pg_order_include_tax($order_id));
}

/**
 * The totals of the cart as submit_order() charges them when the order is
 * placed, in minor units: the lines charged today, their tax and the cart's
 * order discount as pg_order_charged_today_totals() takes them (the step
 * the cart widget's tax goes through too), the
 * shipping, the applied gift cards at most the total (none on an order of
 * gift cards alone; store credit never on the gift card lines,
 * pg_gift_card_applied_discount()), and the card surcharge on what is left (pg_percent_of(),
 * the same figure on every PHP version). Where the shipping and the
 * surcharge hold tax on the order's invoice, each is a minor unit lower when
 * it would leave a rate's total no amount reaches
 * (pg_order_charges_reachable()), as submit_order() charges it. The express
 * order widget shows and posts these.
 *
 * @param array        $lines             per line, in the order of their ids: price, quantity, tax_total
 *                                        (the whole line), tax_rate (the line's, null when not kept),
 *                                        recurring, recurring_start_date, start_days (the product's
 *                                        start), gift_card, donation
 * @param int          $order_discount    the cart's order discount ($_SESSION['ecommerce']['order_discount'])
 * @param int          $shipping
 * @param int|array    $gift_card_balance the applied cards' balance: ['credit' => int, 'cards' => int]
 *                                        (pg_gift_card_applied_balances()), or one int counted as credit
 * @param float|string $surcharge_percent ECOMMERCE_SURCHARGE_PERCENTAGE, the decimal string the database gives
 * @param string       $today             Y-m-d
 * @param bool         $clearcommerce     the gateway charges recurring lines itself
 * @param bool         $settle_rates      keep each rate's total reachable (pg_order_charges_settle_rates())
 * @param int          $step              the cart currency's smallest unit in hundredths (pg_market_cart_step()):
 *                                        the tax, the cards and the surcharge in whole units of a currency
 *                                        without decimals
 * @param mixed        $include           whether the prices hold their tax (pg_order_include_tax())
 * @return array subtotal, discount, tax, shipping, gift_card_discount, total, surcharge, total_with_surcharge
 */
function pg_express_order_charged_totals($lines, $order_discount, $shipping, $gift_card_balance, $surcharge_percent, $today, $clearcommerce, $settle_rates = false, $step = 1, $include = 0)
{
    $only_gift_cards = true;

    foreach ((array) $lines as $line) {
        if (empty($line['gift_card'])) {
            $only_gift_cards = false;
            break;
        }
    }

    $today_totals = pg_order_charged_today_totals($lines, $order_discount, $today, $clearcommerce, $step, $include);
    $subtotal = $today_totals['subtotal'];
    $discount = $today_totals['discount'];
    $tax = $today_totals['tax'];
    $charged = $today_totals['charged'];

    $shipping = (int) $shipping;

    if ($settle_rates && ($shipping > 0)) {
        $shipping = pg_order_charges_reachable($charged, $discount, array('shipping' => $shipping), $step, $include)['shipping'];
    }

    $total = $subtotal - $discount + pg_order_tax_added($include, $tax) + $shipping;
    $gift_card_discount = 0;

    if (($total > 0) && !$only_gift_cards) {
        $balances = is_array($gift_card_balance)
            ? $gift_card_balance + array('credit' => 0, 'cards' => 0)
            : array('credit' => $gift_card_balance, 'cards' => 0);
        $gift_card_discount = pg_gift_card_applied_discount($total, pg_gift_card_lines_part($charged, $discount, $step, $include),
            $balances['credit'], $balances['cards'], $step)['discount'];
    }

    $total = max(0, $total - $gift_card_discount);
    $surcharge = ((float) $surcharge_percent > 0) ? pg_round_to_step(pg_percent_of($total, $surcharge_percent), $step) : 0;

    if ($settle_rates && ($surcharge > 0)) {
        $surcharge = pg_order_charges_reachable($charged, $discount, array('shipping' => $shipping, 'surcharge' => $surcharge), $step, $include)['surcharge'];
    }

    return array(
        'subtotal'             => $subtotal,
        'discount'             => $discount,
        'tax'                  => $tax,
        'shipping'             => $shipping,
        'gift_card_discount'   => $gift_card_discount,
        'total'                => $total,
        'surcharge'            => $surcharge,
        'total_with_surcharge' => $total + $surcharge,
    );
}

/**
 * The express order widget for an empty cart: the form's messages (an error,
 * the notice of a sold-out line the inventory check removed), then the
 * empty-cart box, for the page container the renderer draws around it.
 *
 * @param string $messages_html the form's errors and notices, as HTML
 * @return string
 */
function pg_express_order_empty_html($messages_html)
{
    return (string)$messages_html
        . '<div class="pg-eo-empty alert alert-secondary text-center py-4 my-4">'
        .   '<h3 class="mb-2">' . h(lang('Your cart is empty')) . '</h3>'
        .   '<p class="mb-0 text-muted">' . h(lang('Browse the catalog to add products to your cart.')) . '</p>'
        . '</div>';
}

/**
 * Whether the express order draws its own terms row (the agree_terms box).
 * With the legal documents on, the pre-information form and the distance
 * sales contract are the terms; a page that names a terms page keeps its
 * box, which submit_order.php then asks for. Pure.
 *
 * @param bool   $documents_on    pg_legal_documents_enabled()
 * @param string $terms_page_name the page's terms page, '' for none
 * @return bool
 */
function pg_eo_draws_terms_row($documents_on, $terms_page_name)
{
    return !$documents_on || ((string)$terms_page_name !== '');
}

/**
 * Take the terms row out of the tree about to be drawn: a label written
 * around the agree_terms box goes whole, otherwise the box, the label that
 * names it and a block they leave empty. Runs after the field bindings,
 * which name the box. Pure.
 *
 * @param array $tree the copy being drawn, never the saved one
 */
function pg_eo_leave_out_terms_row(&$tree)
{
    $drop_labels = function (&$node) use (&$drop_labels) {
        if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return;
        $kept = array();
        foreach ($node['children'] as $child) {
            if (is_array($child) && strtolower((string)($child['props']['tag'] ?? '')) === 'label'
                && _eo_tree_asks_opt_in($child, 'agree_terms')) continue;
            $drop_labels($child);
            $kept[] = $child;
        }
        $node['children'] = $kept;
    };
    $drop_labels($tree);
    _pg_member_drop_control($tree, 'agree_terms');
}

/**
 * The receipt columns of express_order_pages as the Express Order widget sets
 * them. A subject left empty stays empty: the mail words the built-in one in
 * the order's language (pg_order_receipt_subject()). Pure.
 *
 * @param array $cfg          the widget's settings
 * @param int   $receipt_page the receipt's page, 0 for no receipt e-mail
 * @return array column => value
 */
function pg_eo_receipt_settings($cfg, $receipt_page)
{
    $subject = trim((string)(isset($cfg['order_receipt_email_subject']) ? $cfg['order_receipt_email_subject'] : ''));

    return array(
        'order_receipt_email'         => $receipt_page > 0 ? 1 : 0,
        'order_receipt_email_page_id' => (int)$receipt_page,
        'order_receipt_email_format'  => $receipt_page > 0 ? 'html' : 'plain_text',
        'order_receipt_email_subject' => mb_substr($subject, 0, 255),
    );
}

// ========================== EXPRESS ORDER (Phase 1) ==========================
// Single-page checkout: cart + billing + (shipping when needed) + payment.
// Submits to the legacy `express_order.php` action handler so all order /
// payment plumbing — Iyzipay 3DS, PayPal Express, address verification,
// shipping cost calculation, recurring billing, gift cards, tax computation —
// is reused unchanged. The widget is purely a renderer.
//
// Phase-1 scope (this commit):
//   • Cart summary table (read-only items + qty editor + remove)
//   • Billing address (12 standard fields)
//   • Payment methods (settings-aware: Credit/Debit Card, PayPal Express,
//     Pay With Iyzico, Offline Payment) — same field names as legacy template
//     so the action handler validates correctly
//   • Order totals (subtotal / discount / tax / shipping / total)
//   • Submit button (name=submit_purchase_now)
//
// Out-of-scope for Phase 1, planned for later phases:
//   • Multi-recipient shipping forms + arrival date + shipping method picker
//   • Special offer code + gift card code inputs
//   • Custom billing / shipping forms (express_order_pages.form / shipping_form)
//   • Designer-bindable sections (cart_summary / billing_address / etc.)
//   • Quick-add box, pending offers, recurring items section
//
// The function ALSO handles 3DSecure callbacks (`?mode=...`) by forwarding
// the request to express_order.php verbatim — so paid-by-3DS flows that land
// back on the page complete cleanly without re-rendering the form.
function _render_system_widget_express_order($tree_json, $widget_id, $cfg = array())
{
    $widget_id = (int)$widget_id;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/completed_order_line.php');

    // Hard gate — the entire e-commerce subsystem must be on. An order placed
    // before it was switched off is still named.
    if (!defined('ECOMMERCE') || ECOMMERCE !== true) {
        return '<!-- pg-express-order: ECOMMERCE is disabled -->' . pg_completed_order_line_boxed(pg_completed_order_line());
    }

    // ── 3DSecure / payment-gateway return callbacks ──────────────────────────
    // Iyzipay 3DS, Pay With Iyzico, and PayPal Express all return to the
    // ORIGINAL express order URL with `?mode=…` so they hit this widget render
    // (not express_order.php directly). Forward to the legacy handler so
    // submit_order.php's 3DS-confirm logic runs in its real request lifecycle.
    // We exit() afterward so nothing else on the page gets rendered (the
    // handler emits its own redirect / receipt).
    $_eo_mode = isset($_GET['mode']) ? (string)($_GET['mode'] ?? '') : '';
    if (pg_payment_is_return_mode($_eo_mode)) {
        // The handler reads $_POST['page_id'] for express_order_pages lookup.
        // Callbacks usually arrive as GET (after gateway redirect) — synthesize
        // page_id from the current page so the lookup finds something (even
        // a missing row is graceful, but page_id has to be set).
        if (empty($_POST['page_id']) && isset($_GET['page'])) {
            $_eo_pid = (int)db_value("SELECT page_id FROM page WHERE page_name = '"
                . e((string)$_GET['page']) . "' LIMIT 1");
            if ($_eo_pid > 0) $_POST['page_id'] = $_eo_pid;
        }
        require_once PG_FUNCTIONS_DIR . '/express_order.php';
        exit();
    }

    // The order this visitor has just placed.
    $_eo_received = pg_completed_order_line();

    // ── Resolve our page id ──────────────────────────────────────────────────
    // Used as the form's hidden `page_id` so express_order.php can look up
    // the express_order_pages config row. express_order.php turns away an id
    // that names no express order page, so a page reached without its name
    // (the home page at the site root) takes the id of the page being rendered.
    $_eo_page_id = _pg_cart_widget_page_id(
        isset($_GET['page']) ? db_value("SELECT page_id FROM page WHERE page_name = '" . e((string)$_GET['page']) . "' LIMIT 1") : 0,
        pg_rendered_page()
    );
    if ($_eo_page_id > 0) {
        $_SESSION['ecommerce']['express_order_page_id'] = $_eo_page_id;
        unset($_SESSION['ecommerce']['shopping_cart_page_id']);
    }

    // A background render (the designer's Preview) writes nothing: the
    // settings it draws are the editor's unsaved ones and the session's
    // order is the operator's own cart.
    $_eo_write = pg_preview_as_may_write();

    // Auto-provision an express_order_pages row for this page if missing.
    // Without it the legacy handler runs OK but error messages reference an
    // empty `$shopping_cart_label` / `$special_offer_code_label`. A tiny
    // INSERT IGNORE keeps the rest of the system happy.
    if ($_eo_page_id > 0 && $_eo_write) {
        // The row says whether the page offers offline payment on every order.
        // It starts by the store's box and later follows the widget's switch
        // alone (includes/fn/offline_payment_offer.php).
        if (!pg_express_order_page_row_add($_eo_page_id, $cfg)) {
            pg_express_order_offline_store($_eo_page_id, $cfg);
        }

        pg_checkout_page_drawn_note('express_order', $_eo_page_id);

        // Sync cfg.next_page_id to express_order_pages.next_page_id so
        // submit_order.php's success redirect lands on the designer's chosen
        // receipt page. We update on EVERY render so designer changes in the
        // property panel take effect without manual DB editing. cfg.next_page_id
        // = 0 means "no preference", leave the existing DB value alone.
        $_eo_next_page = isset($cfg['next_page_id']) ? (int)$cfg['next_page_id'] : 0;
        if ($_eo_next_page > 0) {
            // Defensive: confirm the page exists before saving. A stale cfg
            // (designer deleted the receipt page) would otherwise redirect
            // visitors to a broken URL.
            $_eo_next_exists = (int)db_value("SELECT page_id FROM page WHERE page_id = '" . (int)$_eo_next_page . "' LIMIT 1");
            if ($_eo_next_exists > 0) {
                db("UPDATE express_order_pages SET next_page_id = '" . (int)$_eo_next_page . "' WHERE page_id = '" . (int)$_eo_page_id . "'");
            }
        }

        // The order receipt e-mail (cfg.order_receipt_email_page_id): a page
        // sent as HTML to the billing address when the order is placed
        // (submit_order.php), whose Order View widget draws the order. Only
        // a widget whose settings say something about it is mirrored: 0
        // turns the e-mail off, a page turns it on; a widget that never had
        // the setting leaves what the legacy screen stored.
        if (array_key_exists('order_receipt_email_page_id', $cfg)) {
            $_eo_receipt_page = (int)$cfg['order_receipt_email_page_id'];
            if ($_eo_receipt_page > 0 && !(int)db_value("SELECT page_id FROM page WHERE page_id = '" . $_eo_receipt_page . "' LIMIT 1")) {
                $_eo_receipt_page = 0;
            }
            $_eo_receipt_set = array();
            foreach (pg_eo_receipt_settings($cfg, $_eo_receipt_page) as $_eo_receipt_column => $_eo_receipt_value) {
                $_eo_receipt_set[] = $_eo_receipt_column . " = '" . e((string)$_eo_receipt_value) . "'";
            }
            db("UPDATE express_order_pages SET " . implode(', ', $_eo_receipt_set) . " WHERE page_id = '" . (int)$_eo_page_id . "'");
        }
    }

    // ── Initialize order state + run pricing / offers / tax pass ─────────────
    // Mirrors what get_order_preview.php does at the top so the totals shown
    // here reflect the live cart state (not stale subtotals from a previous
    // visit).
    $_eo_lf = class_exists('liveform') ? new liveform('express_order') : null;
    // CRITICAL: do NOT call $_eo_lf->add_fields_to_session() here. That
    // method WIPES the existing session values FIRST and then re-populates
    // from $_REQUEST. On GET renders (post-redirect from express_order.php
    // when validation fails) $_REQUEST is empty, so the wipe nukes every
    // field the visitor just typed — symptom: the form empties itself on
    // submit. The legacy `express_order.php` action handler already
    // calls add_fields_to_session() on POST (line 57); the widget render
    // only READS that session via get_field_value(), never writes.
    // Saved-cart link restore: visitor came from `/siparis?r=REFERENCE_CODE`
    // (their previous session\'s saved cart). Find that order, swap session
    // order_id BEFORE initialize_order() so the rest of the pipeline picks
    // up the restored cart instead of creating a fresh empty one.
    if (function_exists('_eo_restore_cart_from_reference_code')) {
        _eo_restore_cart_from_reference_code();
    }

    // A link whose cart was ordered or removed meanwhile says so.
    if ($_eo_write) pg_cart_link_note_add($_eo_lf);

    // Only an order already in the session is brought up to date; viewing
    // the page creates none (see the shopping cart widget above). Without
    // an order the cart is empty and the widget shows its empty message.
    if ($_eo_write && function_exists('initialize_order') && !empty($_SESSION['ecommerce']['order_id'])) initialize_order(true);
    // Quantity limits and event places as well as the stock, as the legacy
    // express order page checks them (see the shopping cart widget above).
    // Units held for a payment the visitor left are freed (see the shopping
    // cart widget above), as get_express_order.php does.
    if ($_eo_write) pg_stock_hold_release((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
    if ($_eo_write && function_exists('check_quantity') && $_eo_lf) check_quantity($_eo_lf);
    if ($_eo_write && function_exists('check_inventory') && $_eo_lf) check_inventory($_eo_lf);
    if ($_eo_write && function_exists('check_reservations') && $_eo_lf) check_reservations($_eo_lf);
    if ($_eo_write && function_exists('update_order_item_prices')) update_order_item_prices();
    // The code a link left in the session goes onto the order (see the
    // shopping cart widget above).
    if ($_eo_write) pg_cart_take_session_offer_code();
    // Capture the offer-processing result so the upsell/applied bindings
    // below can render Bootstrap alerts. apply_offers_to_cart() returns
    // ['pending_offers' => [...], 'upsell_offers' => [...]] — see
    // get_express_order.php:111-114 for the canonical contract.
    $_eo_offers = ($_eo_write && function_exists('apply_offers_to_cart')) ? apply_offers_to_cart() : array();
    // The KVKK notice page and consent sentence ('' while not set or the
    // checkout documents are off), for the flags of the KVKK lines.
    $_eo_kvkk = pg_legal_kvkk_settings();
    if (!is_array($_eo_offers)) $_eo_offers = array();

    // The Preview's case "Empty" draws the checkout with no order.
    $order_id = (isset($_SESSION['ecommerce']['order_id']) && !pg_preview_as_flag('empty')) ? (int)($_SESSION['ecommerce']['order_id'] ?? '') : 0;

    // ── Prefill billing + shipping fields from saved sources ─────────────────
    // Source priority (each field independently):
    //   • Visitor's just-edited value (already in liveform session) → keep
    //   • Last write from this session's order (orders.billing_*) → 2nd
    //   • Logged-in user's contact (contacts.*) → 3rd
    //   • Site default (countries.default_selected) for country fallback
    //
    // For shipping, address_book row (matched on user + ship_to_name) wins
    // over the ship_tos columns when available. The prefill runs before the
    // tax pass below, so the tax is taken on the address the form shows.
    $_eo_ship_tos = array();
    if ($order_id > 0) {
        $_eo_ship_tos = db_items(
            "SELECT id, ship_to_name, salutation, first_name, last_name, company,
                    address_1, address_2, city, state, zip_code, country, phone_number,
                    address_type, arrival_date_id
             FROM ship_tos
             WHERE order_id = '" . (int)$order_id . "'" . pg_ship_to_active_sql() . "
             ORDER BY id ASC"
        );
        if (!is_array($_eo_ship_tos)) $_eo_ship_tos = array();
    }
    if ($_eo_lf && $order_id > 0) {
        $_eo_ghost = isset($_SESSION['software']['ghost']) ? (bool)$_SESSION['software']['ghost'] : false;
        _eo_prefill_billing_fields($_eo_lf, $order_id, $_eo_ghost);
        if (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING === true) {
            foreach ($_eo_ship_tos as $r) {
                _eo_prefill_shipping_fields($_eo_lf, $r, $_eo_ghost);
            }
        }
    }

    // Tax on the address the page shows and will post. submit_order()
    // recomputes the tax from the posted address and refuses a total higher
    // than the one shown, so a page taxed on the still-empty recipient row
    // (it gets its address only on submit) showed 0 tax and the first
    // "Complete Order" was refused. Recipients are taxed on the form's
    // address through update_order_item_taxes()'s map, without a ship_tos
    // write; the billing address is written to the order, where the tax pass
    // reads it for the lines without a recipient.
    $_eo_tax_fields = array();
    $_eo_same = '';
    if ($order_id > 0 && defined('ECOMMERCE_TAX') && ECOMMERCE_TAX === true) {
        if ($_eo_lf) {
            $_eo_tax_fields['billing_country'] = (string)$_eo_lf->get_field_value('billing_country');
            $_eo_tax_fields['billing_state']   = (string)$_eo_lf->get_field_value('billing_state');
            if (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING === true) {
                foreach ($_eo_ship_tos as $r) {
                    $_eo_prefix = 'shipping_' . (int)$r['id'] . '_';
                    $_eo_tax_fields[$_eo_prefix . 'country'] = (string)$_eo_lf->get_field_value($_eo_prefix . 'country');
                    $_eo_tax_fields[$_eo_prefix . 'state']   = (string)$_eo_lf->get_field_value($_eo_prefix . 'state');
                }
            }
            $_eo_same = (string)$_eo_lf->get_field_value('billing_same_as_shipping');
        }
    }
    // The tax-exempt box is opened on the same addresses, before the tax:
    // ticked by a certificate, or taken off with it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_box.php');
    $_eo_exempt = pg_checkout_exempt_open($order_id, pg_express_order_tax_addresses($_eo_ship_tos, $_eo_tax_fields, $_eo_same), $_eo_write);
    if ($_eo_lf && !empty($_eo_exempt['changed'])) $_eo_lf->assign_field_value('tax_exempt', $_eo_exempt['ticked']);
    if ($_eo_write) pg_express_order_tax_pass($order_id, $_eo_ship_tos, $_eo_tax_fields, $_eo_same);

    // ── Load cart items + per-recipient totals ───────────────────────────────
    // Phase-1 simplified: collapse to a single flat list. Phase-2 will split
    // by ship_to_id when multi-recipient is enabled.
    $items = array();
    if ($order_id > 0) {
        // `form_name` is the admin-set heading that introduces the per-item
        // custom form (e.g. "Üyelik Bilgisi", "Katılımcı Bilgileri"). Without
        // it the form fields appear under the row with no context — visitors
        // see floating labels and can't tell why they're being asked.
        // A line saved for later is not in the cart, whether or not the
        // feature is still switched on: submit_order.php does not charge it
        // and every other cart reader leaves it out the same way.
        $items = db_items(
            "SELECT oi.id AS item_id, oi.product_id, oi.quantity, oi.price, oi.tax_total,
                    " . (pg_schema_has('order_items', 'tax_rate') ? "oi.tax_rate AS line_tax_rate, " : "") . "
                    oi.ship_to_id, p.name AS product_name, p.short_description, p.full_description,
                    p.shippable, p.image_name, p.address_name, p.enabled AS product_enabled,
                    p.selection_type, p.gift_card,
                    p.form, p.form_name, p.form_quantity_type,
                    p.inventory, " . pg_stock_web_sql('p') . " AS inventory_quantity, p.backorder, p.out_of_stock_message,
                    oi.added_by_offer, oi.calendar_event_id, oi.recurrence_number,
                    p.recurring, p.payment_period, p.recurring_schedule_editable_by_customer,
                    p.number_of_payments AS product_number_of_payments,
                    p.start AS recurring_start_days,
                    oi.recurring_start_date, oi.recurring_payment_period,
                    oi.recurring_number_of_payments
             FROM order_items oi
             INNER JOIN products p ON p.id = oi.product_id
             WHERE oi.order_id = '" . (int)$order_id . "'" . pg_order_item_active_sql('oi') . "
             ORDER BY oi.id ASC"
        );
        // The Preview's case "Long": the lines with the most text first.
        if (is_array($items)) $items = pg_preview_as_rows($items, array('product_name', 'short_description', 'full_description'));
        // preorder_label: "Pre-order, ships from <date>", '' when none runs.
        if (is_array($items)) $items = pg_preorder_label_rows($items, 'product_id');
        // customer_quantity_label: the most for one customer, '' without one.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_screens.php');
        $_eo_customer_quantity = pg_customer_quantity_line_labels($order_id);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
        $_eo_part_forms = pg_bundle_order_part_forms($order_id);
        foreach (is_array($items) ? $items : array() as $_eo_key => $_eo_item) {
            $items[$_eo_key]['customer_quantity_label'] = $_eo_customer_quantity[(int) $_eo_item['item_id']] ?? '';
            // part_forms: the forms the parts of a set ask.
            $items[$_eo_key]['part_forms'] = $_eo_part_forms[(int) $_eo_item['item_id']] ?? array();
        }
        // No picture whose file was deleted, asked once for the page.
        if (is_array($items)) $items = pg_shop_rows_pictures($items, 'product_id');
    }
    $cart_count = is_array($items) ? count($items) : 0;

    // Which of a classic layout's two tables a row stands in (charged today
    // or later, as the cart decides), its picture, its amount and the event
    // it reserves.
    $_eo_today_str = date('Y-m-d');
    $_eo_clearcommerce = (defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD == true)
        && (defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY === 'ClearCommerce');
    foreach ((array)$items as $_i => $_it) {
        $items[$_i]['is_recurring'] = _pg_cart_row_charged_later($_it, $_eo_today_str, $_eo_clearcommerce) ? 1 : 0;
        $items[$_i]['image'] = (string)($_it['image_name'] ?? '');
        $items[$_i]['line_cents'] = (int)$_it['price'] * (int)$_it['quantity'];
        $_cal = (defined('CALENDARS') && CALENDARS == true && !empty($_it['calendar_event_id']) && function_exists('get_calendar_event'))
            ? pg_calendar_event_reserved((int)$_it['calendar_event_id'], (int)$_it['recurrence_number']) : null;
        $items[$_i]['calendar_event'] = is_array($_cal) ? $_cal : array();
    }

    // Pre-load existing gift_card data for any item in the cart so the
    // form re-fills the recipient email / from name / message / delivery
    // date inputs across submit roundtrips. Indexed by item_id then
    // quantity_number for fast lookup at render time.
    $gift_card_data = array();
    if ($order_id > 0 && $cart_count > 0) {
        $gc_rows = db_items(
            "SELECT order_item_id, quantity_number, from_name,
                    recipient_email_address, message, delivery_date
             FROM order_item_gift_cards
             WHERE order_id = '" . (int)$order_id . "'"
        );
        if (is_array($gc_rows)) {
            foreach ($gc_rows as $g) {
                $gift_card_data[(int)$g['order_item_id']][(int)$g['quantity_number']] = $g;
            }
        }
    }

    // Detect digital-only vs has-shippable. Drives whether the shipping
    // section is needed (Phase 2 will render it when this flag is true).
    $has_shippable = false;
    if ($cart_count > 0) {
        foreach ($items as $it) {
            if ((int)$it['shippable'] === 1) { $has_shippable = true; break; }
        }
    }
    $needs_shipping = (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING === true && $has_shippable);

    // ── Order totals, as submit_order.php will charge them ───────────────────
    // The orders row carries the billing country and state the billing
    // section reads; its discount and gift_card_discount columns are written
    // only when the order is submitted, so they are not read here. The
    // totals come from the lines charged today, the cart's order discount
    // (apply_offers_to_cart() above), the applied gift cards and the
    // shipping, in submit_order()'s order (pg_express_order_charged_totals()):
    // the visitor confirms the amount the card is charged, and the recheck
    // at submit compares the same figure.
    // A signed-in customer's store credit goes on (or comes off when they
    // removed it) before the totals are read.
    $_eo_credit_box = pg_credit_checkout_box($order_id, ($order_id > 0) ? pg_credit_checkout_sync($order_id) : 0);
    $totals = $order_id > 0
        ? db_item("SELECT subtotal, discount, gift_card_discount, surcharge, tax_exempt, billing_country, billing_state
                   FROM orders WHERE id = '" . (int)$order_id . "' LIMIT 1")
        : array();
    if (!is_array($totals)) $totals = array();
    $_eo_totals = pg_express_order_live_totals($order_id, pg_express_order_total_lines($items), $needs_shipping);
    $_eo_shipping_drawn = $_eo_totals['shipping_drawn'];
    $sub_cents      = $_eo_totals['subtotal'];
    $discount_cents = $_eo_totals['discount'];
    $tax_cents      = $_eo_totals['tax'];
    $ship_cents     = $_eo_totals['shipping'];
    $gc_disc_cents  = $_eo_totals['gift_card_discount'];
    // What of it is the customer's store credit, named apart in the totals.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/credit_in_totals.php');
    $_eo_gift_cards = pg_credit_applied_cards($order_id);
    $_eo_gift_kinds = pg_credit_applied_kinds($_eo_gift_cards);
    $_eo_gift_parts = pg_credit_discount_split($_eo_gift_cards, $gc_disc_cents);
    $total_cents    = $_eo_totals['total'];

    // The surcharge is added by submit_order.php only when the visitor pays
    // by card, which is decided after the POST, so both totals are posted
    // and the "total has changed" guard compares the one that applies.
    $surcharge_cents = $_eo_totals['surcharge'];
    $total_with_surcharge_cents = $_eo_totals['total_with_surcharge'];

    // The summary rows an address or a shipping method can bring to a page
    // drawn without them (_eo_keep_live_rows()).
    $_eo_live_rows = array(
        'has_gift_card'     => ($_eo_totals['gift_card_credit'] + $_eo_totals['gift_card_cards']) > 0,
        'has_surcharge'     => defined('ECOMMERCE_SURCHARGE_PERCENTAGE') && (float)ECOMMERCE_SURCHARGE_PERCENTAGE > 0,
        'has_subtotal_line' => $needs_shipping || (defined('ECOMMERCE_TAX') && ECOMMERCE_TAX === true),
    );

    // ── Currency formatter ────────────────────────────────────────────────────
    $_eo_fmt = function ($cents) {
        return pg_visitor_money(((int)$cents) / 100);
    };

    // ── Build URLs / hidden fields ───────────────────────────────────────────
    $base_path = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    // express_order.php lives INSIDE the software directory (e.g.
    // /pinegrap/express_order.php). The directory name is configurable
    // (OUTPUT_SOFTWARE_DIRECTORY constant), so we always build it from the
    // constant — never hardcode the segment. Same pattern shopping_cart
    // widget uses for cart_action.php.
    $sw_dir = defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software';
    $eo_action_url = $base_path . $sw_dir . '/express_order.php';
    $request_uri   = function_exists('get_request_uri') ? get_request_uri()
                        : (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/');
    $form_id = 'pg-eo-form-w' . $widget_id;

    // ── Empty cart short-circuit ─────────────────────────────────────────────
    // The inventory check above removes a sold-out line with a notice; when
    // that was the last line, the notice is the reason the cart is empty.
    // It is shown here and taken from the session, as the full form does.
    if ($cart_count === 0) {
        $_eo_empty_messages = $_eo_lf ? (string)$_eo_lf->output_errors() . (string)$_eo_lf->output_notices() : '';
        if ($_eo_lf) {
            $_eo_lf->unmark_errors();
            $_eo_lf->clear_notices();
        }
        return _pg_widget_layout_css_once()
            . '<div class="container py-4">' . $_eo_received . pg_express_order_empty_html($_eo_empty_messages) . '</div>';
    }

    // ── Per-recipient grouping for shipping/cart sections ────────────────────
    // Phase-2: when shipping is needed we walk ship_tos and render one
    // address block per recipient. For digital orders ship_tos is empty so
    // there's just one implicit "no recipient" group of items.
    $recipients = array();
    if ($needs_shipping) {
        // Pull every recipient the lines in the cart go to; one whose lines
        // are all saved for later gets no address block.
        $recipients = db_items(
            "SELECT id, ship_to_name, salutation, first_name, last_name, company,
                    address_1, address_2, city, state, zip_code, country, phone_number,
                    address_type, arrival_date_id, arrival_date,
                    shipping_method_id, shipping_cost, complete
             FROM ship_tos
             WHERE order_id = '" . (int)$order_id . "'" . pg_ship_to_active_sql() . "
             ORDER BY id ASC"
        );
    }
    if (!is_array($recipients)) $recipients = array();

    // ── Section: Cart summary ────────────────────────────────────────────────
    // Read ahead here, after the store credit, which drops what is kept.
    if (is_array($items)) _pg_cart_item_forms_keep($items);
    $cart_html = _eo_render_cart_summary($items, $widget_id, $form_id, $_eo_fmt, $_eo_lf, $gift_card_data);

    // ── Section: Shipping (multi-recipient, Phase 2) ─────────────────────────
    $shipping_html = '';
    if ($needs_shipping) {
        if (empty($recipients)) {
            // Defensive: shippable items but no ship_tos rows. This shouldn't
            // happen in practice (add_order_item creates a row for every
            // shippable add) but we degrade with a notice rather than a
            // confusing empty block.
            $shipping_html =
                '<div class="alert alert-warning mb-0">'
                . h(lang('No shipping recipient could be resolved for this order.'))
                . '</div>';
        } else {
            // Detect whether the designer placed real shipping_* form inputs
            // in the tree (eo_field bindings). When yes AND there\'s exactly
            // ONE recipient, the section binding ONLY emits the dynamic
            // extras (arrival date + shipping method picker) — address
            // fields live in the tree as real DOM elements.
            //
            // ── MULTI-RECIPIENT SAFETY ─────────────────────────────────
            // When the order has MORE THAN ONE ship_to row, the tree-based
            // approach breaks: the designer\'s tree only has ONE set of
            // shipping inputs (using recipients[0].id), but the validator
            // iterates ALL recipients and expects shipping_<rid_N>_* fields
            // for each one. POST is missing fields for recipients 2..N →
            // every required-field check fails with "First Name is
            // required, Last Name is required, …" cascade — exact symptom
            // the user reported.
            //
            // For multi-recipient orders we fall back to the server-rendered
            // address form (which loops over recipients and renders a full
            // address block per ship_to). The designer\'s tree-side shipping
            // card is also dropped from the tree (see below) to avoid the
            // duplicate fields problem.
            $_eo_shipping_skip_addr = false;
            $_eo_multi_recipient    = count($recipients) > 1;
            $_eo_has_recipient_loop = false;
            if ($tree_json !== '' && $tree_json !== null) {
                $_tree_for_detect = json_decode($tree_json, true);
                if (is_array($_tree_for_detect)) {
                    if (!$_eo_multi_recipient) {
                        $_eo_shipping_skip_addr = _eo_tree_has_real_shipping_address_fields($_tree_for_detect);
                    }
                    // Multi-recipient designer customization — when the tree
                    // contains a recipient_loop_area, the designer-authored
                    // per-recipient template replaces the server-rendered
                    // address forms. The eo_shipping section binding then
                    // emits ONLY the arrival date + shipping method extras.
                    if (_eo_tree_has_recipient_loop_area($_tree_for_detect)) {
                        $_eo_has_recipient_loop = true;
                        $_eo_shipping_skip_addr = true;
                    }
                }
            }
            $shipping_html = _eo_render_shipping_section(
                $recipients, $_eo_lf, $form_id, $widget_id,
                !$_eo_shipping_skip_addr   // include_address_fields = NOT skip
            );
        }
    }

    // ── Section: Billing address ─────────────────────────────────────────────
    $billing_html = _eo_render_billing_address($_eo_lf, $totals, $cfg);

    // ── Section: Payment methods (conditional on settings + total > 0) ───────
    // A card gateway whose driver takes the card in the service's own fields
    // draws them instead of the card inputs, for the total the card pays.
    // At a total of 0 they only save the card of an order with a subscription.
    $_eo_hosted_card_html = _eo_hosted_card_html(($total_cents > 0) ? $total_with_surcharge_cents : 0);
    // It drops what is kept: the lines drawn below read their forms from this.
    if (is_array($items)) _pg_cart_item_forms_keep($items);
    // The cash-on-delivery code's field follows the payment methods
    // (includes/fn/sms_codes.php); a tree that draws both payment sections
    // keeps the first one's.
    $_eo_cod_html = ($total_cents > 0) ? pg_sms_cod_field_html() : '';
    // Read as submit_order.php weighs the posted method.
    $_eo_offline_offered = pg_express_order_offline_offered($_eo_page_id, $cfg, (int)$order_id);
    // A line paid again later needs a method at a total of 0 too.
    $payment_html = ($total_cents > 0 || pg_payment_order_recurring((int)($_SESSION['ecommerce']['order_id'] ?? 0)))
        ? _eo_render_payment_methods($_eo_lf, $cfg, $_eo_hosted_card_html, $_eo_offline_offered) . $_eo_cod_html
        : '<div class="alert alert-info mb-3">' . h(lang('No payment is required for this order.')) . '</div>';

    // ── Section: Order totals sidebar ────────────────────────────────────────
    $_eo_tax_html = pg_order_tax_amount_html($order_id, $_eo_fmt($tax_cents), $tax_cents, true, $_eo_totals['tax_lines'] ?? null);
    // Pass surcharge separately so the sidebar can show it as its own line
    // (only when ECOMMERCE_SURCHARGE_PERCENTAGE > 0 AND payment is CC).
    // Visitor sees the post-surcharge total in the "Toplam" row when CC is
    // active, matching what submit_order.php will actually charge.
    $totals_html = _eo_render_order_totals(
        $sub_cents, $discount_cents, $tax_cents, $ship_cents, $gc_disc_cents,
        $total_cents, $surcharge_cents, $total_with_surcharge_cents,
        $_eo_fmt, $needs_shipping, array(
            'tax'       => defined('ECOMMERCE_TAX') && ECOMMERCE_TAX === true,
            'gift_card' => $_eo_live_rows['has_gift_card'],
            'gift_kinds' => $_eo_gift_kinds,
            'gift_parts' => $_eo_gift_parts,
            'surcharge' => $_eo_live_rows['has_surcharge'],
        ),
        $_eo_tax_html
    );

    // What a subscription charges after today, above Complete Order.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/renewal_words.php');
    $_eo_renewals = array_filter(array_column($items, 'recurring'))
        ? pg_renewal_live_html(pg_renewal_notice_html(pg_renewal_order_lines($order_id))) : '';

    // ── Terms row ────────────────────────────────────────────────────────────
    // The terms page is read as submit_order.php reads it.
    $_eo_draws_terms = true;
    if (pg_legal_documents_enabled()) {
        $_eo_terms_row = $_eo_page_id > 0 ? db_q(pg_order_checkout_page_sql('express_order'), array((string)$_eo_page_id)) : false;
        $_eo_terms_row = $_eo_terms_row ? mysqli_fetch_assoc($_eo_terms_row) : null;
        $_eo_draws_terms = pg_eo_draws_terms_row(true, (string)($_eo_terms_row['page_name'] ?? ''));
    }

    // ── Designer bindings dispatch ───────────────────────────────────────────
    // If the saved tree contains nodes flagged with `_bindings.eo_section='X'`
    // we hand control to the designer-bindings render path: walk the tree,
    // replace each marked node's children with the matching section HTML,
    // emit the tree as-is. The designer can therefore reorder sections, wrap
    // them in cards, add headings around them, and mix in static blocks —
    // without giving up the dynamic checkout logic that has to stay on the
    // server. When the tree has zero section bindings we fall through to the
    // monolithic render below, preserving the Phase-1 behaviour for widgets
    // that never visited the designer.
    $sections_html = array(
        'cart_items'             => $cart_html,
        'shipping'               => $shipping_html,
        'billing'                => $billing_html,            // legacy full block
        'billing_country_select' => _eo_render_billing_country_select($_eo_lf),
        'payment'                => $payment_html,            // legacy full block
        'payment_methods'        => _eo_render_payment_methods_only($_eo_lf, $_eo_hosted_card_html, $_eo_offline_offered) . $_eo_cod_html,
        'installment'            => _eo_render_installment_box($_eo_lf),
        'terms'                  => $_eo_draws_terms ? _eo_render_terms_section($_eo_lf) : '',
        'totals'                 => $totals_html,
        'saved_cart_link'        => _eo_render_saved_cart_link(),
        // Address-book select — surfaces distinct billing addresses the
        // logged-in visitor has used on past complete/exported orders.
        // Renders nothing for guests or members with no past orders, so
        // designers can drop the binding everywhere without conditional
        // visibility. Selecting an option fills the billing_* inputs via
        // inline JS (no fetch — addresses are inlined as JSON).
        'address_book'           => _eo_render_address_book_select(),
        // The same for the shipping address of a single-recipient order:
        // the member's address book ("My Addresses"), written into the
        // shipping_<rid>_* fields.
        'address_book_shipping'  => ($needs_shipping && count($recipients) === 1)
                                        ? _eo_render_saved_address_select('shipping', (int)$recipients[0]['id']) : '',
        // Promotional sections sourced from view_offers.php: upsell nudges
        // visitors toward higher tiers; applied confirms current discounts.
        'upsell_offers'          => _eo_render_upsell_offers(isset($_eo_offers['upsell_offers']) ? $_eo_offers['upsell_offers'] : array()),
        'applied_offers'         => _eo_render_applied_offers(),
        // A classic layout's recurring totals, one line per payment period.
        'payment_periods'        => pg_cart_payment_periods_html(array_map($_eo_fmt, pg_cart_payment_periods($items))),
        // "Use my store credit": empty without credit this order can take.
        'store_credit'           => pg_eo_store_credit_html($_eo_credit_box, $total_cents + $gc_disc_cents, $needs_shipping),
        'errors_notices'         => '',                       // populated below before form wrap
    );
    // Resolve submit / update labels here so the bindings path can render the
    // buttons section identically to the monolithic path further down.
    $_eo_submit_label = isset($cfg['purchase_button_label']) && (string)$cfg['purchase_button_label'] !== ''
                            ? (string)$cfg['purchase_button_label'] : (string)lang('Place Order');
    $_eo_update_label = isset($cfg['update_button_label']) && (string)$cfg['update_button_label'] !== ''
                            ? (string)$cfg['update_button_label'] : (string)lang('Update');
    $sections_html['submit_button'] =
        '<button type="submit" name="submit_purchase_now" value="1" class="btn btn-primary btn-lg w-100">'
      .   h($_eo_submit_label)
      . '</button>';
    $sections_html['update_button'] =
        '<button type="submit" name="submit_update" value="1" formnovalidate class="btn btn-outline-secondary w-100">'
      .   h($_eo_update_label)
      . '</button>';

    // ── Submit + Update buttons ──────────────────────────────────────────────
    $submit_label = isset($cfg['purchase_button_label']) && (string)$cfg['purchase_button_label'] !== ''
                        ? (string)$cfg['purchase_button_label'] : (string)lang('Place Order');
    $update_label = isset($cfg['update_button_label']) && (string)$cfg['update_button_label'] !== ''
                        ? (string)$cfg['update_button_label'] : (string)lang('Update');
    $buttons_html =
        '<div class="d-grid gap-2 mt-3">'
        . '<button type="submit" name="submit_purchase_now" value="1" class="btn btn-primary btn-lg">'
        .   h($submit_label)
        . '</button>'
        // formnovalidate — Update should recalc totals without forcing every
        // required field. Same rationale as the cart Update button.
        . '<button type="submit" name="submit_update" value="1" formnovalidate class="btn btn-outline-secondary">'
        .   h($update_label)
        . '</button>'
        . '</div>';

    // ── Per-widget JS (shipping calculator + country/state toggle) ───────────
    // `_pg_qty_stepper_inline_js()` is appended so the cart-summary -/+ buttons
    // (and any designer-placed `_bindings.action='eo_qty_inc'` button) are
    // wired. `_pg_eo_modal_relocate_inline_js()` moves any designer-placed
    // .modal out of the EO form to <body> so Bootstrap's backdrop manager
    // works. All helpers guard themselves with one-shot constants so multiple
    // express_order widgets on the same page emit the script ONCE total.
    $widget_js = _eo_render_widget_js($widget_id, $form_id, $needs_shipping, $recipients, $base_path, array(
                   'shipping_drawn' => $_eo_shipping_drawn,
                   'shipping'       => $ship_cents,
                   'total'          => $total_with_surcharge_cents,
                   'gift_card_rows' => $_eo_gift_cards,
               ) + $_eo_totals)
               . _pg_qty_stepper_inline_js()
               . _pg_eo_modal_relocate_inline_js()
               . _pg_eo_terms_accept_inline_js()
               . _pg_eo_address_inline_js()
               . _pg_remove_from_cart_inline_js()
               . pg_payment_button_script(array_keys(array_filter(pg_payment_builtin_switches())), $form_id);

    // ── Wrap everything in the form ──────────────────────────────────────────
    // Single big form (mirrors legacy template line 184). All inputs above
    // bind to it via being children. Token + page_id + send_to are the
    // contract express_order.php expects.
    //
    // `<div class="container">` wrapper guarantees consistent gutters even
    // when the host page layout doesn't already provide one — the express
    // order screen IS effectively a checkout page, so we own the layout.
    $token_field = function_exists('get_token_field') ? get_token_field() : '';
    // Error / notice banners — surface validation failures from the action
    // handler (legacy express_order.php uses $liveform->mark_error and
    // add_notice; both end up in the liveform session and roundtrip to the
    // next render). Without explicitly outputting them, visitors see a
    // silent redirect-back with no clue what failed — the exact "submit,
    // and not even an error" symptom. Reuse the legacy output helpers so
    // the styling matches the rest of the site (Bootstrap alerts).
    // A signed-in customer below their contact group's minimum order value is
    // told here, before filling the form, as the cart tells it: this page is
    // the cart and the checkout in one (includes/fn/minimum_order.php). The
    // lines and offers were refreshed above; an empty cart returned earlier.
    if ($_eo_lf && $_eo_write) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');
        pg_minimum_order_warn($_eo_lf);
    }
    // A visitor who is not signed in and buys access to a private folder is
    // told, before paying, that an account will be opened. Drawn above the
    // form on every design, never through the form's one-shot messages.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php');
    $_eo_access_line = pg_order_access_checkout_line((int)($_SESSION['ecommerce']['order_id'] ?? 0), defined('USER_LOGGED_IN') && USER_LOGGED_IN);
    $errors_html  = $_eo_lf ? (string)$_eo_lf->output_errors()  : '';
    $warnings_html = $_eo_lf ? (string)$_eo_lf->get_warnings() : '';
    $notices_html = $_eo_lf ? (string)$_eo_lf->output_notices() : '';
    // CONSUME-ON-RENDER: errors/notices are ONE-SHOT — they are wiped from
    // the session once shown (see $_eo_consume_messages below). Otherwise
    // they would stick around forever (e.g. visitor submits with empty CC
    // fields → sees errors → switches payment method to Offline → reloads →
    // STILL sees the now-irrelevant CC errors). Legacy `clear_notices()` at
    // the top of express_order.php handles notices but NOT field errors.
    $_eo_consume_messages = function () use ($_eo_lf) {
        if (!$_eo_lf) return;
        if (method_exists($_eo_lf, 'unmark_errors')) $_eo_lf->unmark_errors();
        if (method_exists($_eo_lf, 'clear_notices')) $_eo_lf->clear_notices();
        if (method_exists($_eo_lf, 'clear_warnings')) $_eo_lf->clear_warnings();
    };

    // Hidden `total` / `total_with_surcharge` fields — submit_order.php
    // (line 1296-1308) rejects the submit if the recomputed server-side
    // total is GREATER than the value the visitor saw on screen (a "cost
    // changed since you reviewed the order" guard). The check reads
    // $liveform->get('total') as DOLLARS (not cents). Without these hidden
    // inputs the comparison effectively becomes "real_total > 0" which
    // fails for every non-zero order, and the visitor sees the silent
    // "Sorry, the order was not accepted, because the total has changed"
    // rejection — followed by a fatal `abs('')` because the log_activity
    // call passes the empty $old_total to prepare_amount(). Posting both
    // values covers both code paths (with/without surcharge) AND we ALSO
    // pre-seed the liveform session as defense-in-depth so a corrupted
    // POST roundtrip can't trigger the same fatal.
    $total_dollars  = $total_cents / 100;
    $total_str      = number_format($total_dollars, 2, '.', '');
    $tws_dollars    = $total_with_surcharge_cents / 100;
    $tws_str        = number_format($tws_dollars, 2, '.', '');
    $totals_hidden_html =
        '<input type="hidden" name="total" value="' . h($total_str) . '">'
      . '<input type="hidden" name="total_with_surcharge" value="' . h($tws_str) . '">';
    if ($_eo_lf) {
        // Pre-seed session so prepare_amount() never sees empty even if
        // POST roundtrip somehow strips the value. add_fields_to_session
        // runs on every POST and rewrites this from $_REQUEST, so visitor
        // edits to total (which shouldn't happen — it's hidden) still win.
        $_eo_lf->assign_field_value('total', $total_str);
        $_eo_lf->assign_field_value('total_with_surcharge', $tws_str);
    }

    // Decode the saved tree ONCE and check whether the designer placed any
    // section bindings. If yes, walk the tree replacing each marker's
    // children with the section's HTML and use that as the body. Otherwise
    // we fall through to the monolithic layout below (legacy behaviour).
    $tree_decoded_for_eo = ($tree_json !== '' && $tree_json !== null) ? json_decode($tree_json, true) : null;
    $tree_has_bindings = is_array($tree_decoded_for_eo)
        ? _eo_tree_has_section_bindings($tree_decoded_for_eo) : false;

    // Errors / notices live in the dynamic sections dictionary so designer
    // trees can place them via `_bindings.eo_section='errors_notices'`. The
    // monolithic fallback always renders them at the top of the form below.
    //
    // BUT the tree usually also carries a `messages` content node ("PHP
    // Messages"), which reads the SAME liveform. With both present the
    // visitor saw every error twice. The messages node is the general
    // mechanism — every other system widget uses it, and the designer can
    // move and style it — so it wins: when one exists, the errors_notices
    // section renders empty and its content flows through the messages node.
    $eo_has_messages_node = is_array($tree_decoded_for_eo)
        ? _eo_tree_has_messages_node($tree_decoded_for_eo) : false;
    $sections_html['errors_notices'] = $eo_has_messages_node ? '' : ($errors_html . $warnings_html . $notices_html);

    // The messages node prints the errors itself when the designed tree is
    // drawn further down, and it consumes them from the session. Wiping them
    // here first left it nothing to print: a rejected order came back with
    // no word of what was wrong, and the rejected fields were not marked
    // either (the field bindings read the same errors). Every other path
    // shows the copy taken above, so the session is cleared now.
    if ($tree_has_bindings && $eo_has_messages_node) {
        // Only this widget's messages: an unstamped node prints the pending
        // messages of every form on the page.
        if (function_exists('_pg_inject_messages_node')) {
            _pg_inject_messages_node($tree_decoded_for_eo, 'express_order');
        }
    } else {
        $_eo_consume_messages();
    }

    if ($tree_has_bindings) {
        // ── 1. Mutate the tree in-place:
        //   a. EXTRACT terms modal body (designer-authored content) — must
        //      run FIRST so the extracted HTML is preserved before any
        //      other walker mutates the nodes
        //   b. visibility bindings — drop containers whose condition is false
        //      (e.g. the Delivery card when the cart has no shippable items)
        //   c. section bindings — substitute children with live HTML
        //   d. field bindings — set name/id/value from eo_field; for shipping_*
        //      fields, rewrite to shipping_<rid>_* using the order\'s ship_to row
        //   e. raw-name prefill — fallback for legacy trees without bindings
        //   f. action bindings — submit_purchase_now / submit_update wiring
        $_eo_ship_rid = 0;
        if ($needs_shipping && !empty($recipients) && is_array($recipients[0])) {
            $_eo_ship_rid = (int)$recipients[0]['id'];
        }
        $_eo_sms_box = _eo_sms_box_shown(!empty($_SESSION['software']['ghost']));
        $_eo_exempt_lines = pg_tax_exempt_box_html(pg_tax_exempt_box_lines($_eo_exempt));
        $_eo_vis_ctx = array(
            // The SMS marketing box: while SMS is on and the buyer has not
            // said yes already.
            'shows_opt_in_sms'   => $_eo_sms_box,
            'has_shipping'       => (bool)$needs_shipping,
            // Nothing to ship (a digital order): the billing card is the
            // first form card, so it carries the "* is required" line.
            'has_no_shipping'    => !$needs_shipping,
            // The tree's address-fields row is wrapped in this flag — it
            // shows ONLY for single-recipient orders. For multi-recipient
            // orders the row is dropped and the server-rendered shipping
            // section (which loops per recipient) supplies the full form
            // via the eo_shipping section binding.
            'has_single_recipient' => (bool)$needs_shipping
                && !(isset($_eo_multi_recipient) && $_eo_multi_recipient),
            // Inverse of has_single_recipient for the multi-recipient branch.
            // Used to wrap a recipient_loop_area (or any block) that should
            // ONLY appear when the order has more than one shipping recipient.
            // When the cart needs shipping AND has >1 recipient, this is true.
            'is_multi_recipient' => (bool)$needs_shipping
                && (isset($_eo_multi_recipient) && $_eo_multi_recipient),
            'has_offers'         => !empty($_eo_offers['upsell_offers']) || !empty($_eo_offers['pending_offers']),
            'has_upsell'         => !empty($_eo_offers['upsell_offers']),
            'has_terms'          => $_eo_draws_terms,
            // The pre-information form and the distance sales contract are
            // switched on: their required acceptance boxes show. Off, the
            // boxes would block a checkout the server does not ask them for.
            'has_legal_documents' => pg_legal_documents_enabled(),
            // The KVKK lines: the sentence linking the notice page and the
            // optional consent box, each while the store has set it; the
            // block while either shows. Explicit consent is never required.
            'has_legal_kvkk'         => ($_eo_kvkk['url'] !== '') || ($_eo_kvkk['consent'] !== ''),
            'has_legal_kvkk_notice'  => $_eo_kvkk['url'] !== '',
            'has_legal_kvkk_consent' => $_eo_kvkk['consent'] !== '',
            // The tax-exempt box (pg_checkout_exempt_open()): offered with
            // Tax and Allow tax-exempt on. When false, the tax_exempt
            // checkbox is dropped from the tree before render; its part
            // stays while a line takes the box's place.
            'tax_exempt_allowed' => !empty($_eo_exempt['shown']) || ($_eo_exempt_lines !== ''),
            // ── Granular totals-table row visibility ──────────────────────
            // Each flag corresponds to one row in the order summary table.
            // When false, the entire <tr> (label + value) drops from the
            // tree. The thresholds below are deliberately RELAXED for the
            // recurring rows the visitor expects to monitor while filling
            // the form:
            //
            //   • has_tax = "is the site collecting tax at all" (not "is
            //     it already > 0"). Initial render the visitor has no
            //     address yet so tax is ₺0,00; the row should still appear
            //     so they see it'll be added once they enter their address.
            //   • has_shipping_cost = "does the cart have a shippable
            //     item" (not "is cost already > 0"). Same reasoning — and
            //     when the resolved cost is 0 we relabel the value to
            //     "Ücretsiz" via the __shipping_formatted token below,
            //     instead of "₺0,00" which reads as missing data.
            //
            // Discount / gift card / surcharge stay strict (>0): showing
            // them as ₺0,00 would be visual clutter (the visitor wouldn\'t
            // know what they mean).
            'has_discount'       => $discount_cents > 0,
            'has_tax'            => (defined('ECOMMERCE_TAX') && ECOMMERCE_TAX === true),
            'has_shipping_cost'  => (bool)$needs_shipping,
            'has_gift_card'      => $gc_disc_cents > 0,
            'has_surcharge'      => $surcharge_cents > 0,
            // The page's amounts are converted from the base currency the
            // gateway charges: the "amount charged" row and its note. Never
            // in a market cart kept in its own currency, charged as printed.
            'has_foreign_currency' => pg_order_display_converts(),
        );
        // A classic layout's own lines: its tables, totals, payment part and
        // the billing extras the classic page offered.
        $_eo_page_row = $_eo_page_id > 0 ? db_item("SELECT shopping_cart_label, special_offer_code_label, special_offer_code_message, update_button_label, purchase_now_button_label FROM express_order_pages WHERE page_id = '" . (int)$_eo_page_id . "' LIMIT 1") : array();
        $_eo_page_row = is_array($_eo_page_row) ? pg_express_order_labels($_eo_page_row) : array();
        $_eo_word = function ($cfg_key, $row_key, $default) use ($cfg, $_eo_page_row) {
            if (isset($cfg[$cfg_key]) && (string)$cfg[$cfg_key] !== '') return (string)$cfg[$cfg_key];
            return (string)($_eo_page_row[$row_key] ?? '') !== '' ? (string)$_eo_page_row[$row_key] : (string)$default;
        };
        $_eo_offer_label = $_eo_word('special_offer_code_label', 'special_offer_code_label', '');
        $_eo_offer_message = $_eo_word('special_offer_code_message', 'special_offer_code_message', '');
        $_eo_currency_code = defined('VISITOR_CURRENCY_CODE_FOR_OUTPUT') ? (string)VISITOR_CURRENCY_CODE_FOR_OUTPUT : '';
        $_eo_referrals = array();
        foreach ((array)db_items("SELECT name, code FROM referral_sources ORDER BY sort_order, name") as $_rs) $_eo_referrals[(string)$_rs['name']] = (string)$_rs['code'];
        $_eo_vis_ctx = array(
            'has_gift_card_code'   => defined('ECOMMERCE_GIFT_CARD') && ECOMMERCE_GIFT_CARD == true,
            'can_update_contact'   => pg_preview_as_viewer()['signed_in'] && empty($_SESSION['software']['ghost']),
            'has_referral_sources' => (bool)$_eo_referrals,
        ) + $_eo_vis_ctx + pg_eo_layout_flags($items, array(
            'discount' => $discount_cents, 'tax' => $tax_cents, 'shipping' => $ship_cents, 'gift_card' => $gc_disc_cents,
            'total' => $total_cents, 'offer_code' => ($_eo_offer_label . $_eo_offer_message) !== '', 'currency_code' => $_eo_currency_code,
        ));
        // A row's own flags stay for the row pass.
        $_eo_row_flag_names = array_keys(pg_cart_row_flags(array()));
        // The gift card line names the store credit that pays it; where plain
        // cards pay too, each has a line.
        $_eo_gift_split = pg_credit_name_line($tree_decoded_for_eo, '__cart_gift_card_discount', '__cart_store_credit',
            $_eo_gift_kinds['credit'] > 0, $_eo_gift_kinds['cards'] > 0);
        $_eo_vis_ctx['has_store_credit_line'] = $_eo_gift_parts['credit'] > 0;
        $_eo_vis_ctx['has_gift_card_line'] = $_eo_gift_parts['cards'] > 0;
        $_eo_live_rows['has_store_credit_line'] = $_eo_live_rows['has_gift_card'] && $_eo_gift_kinds['credit'] > 0;
        $_eo_live_rows['has_gift_card_line'] = $_eo_live_rows['has_gift_card'] && $_eo_gift_kinds['cards'] > 0;
        _eo_keep_live_rows($tree_decoded_for_eo, $_eo_vis_ctx, $_eo_live_rows);
        // A layout saved without the gift card code box or the store credit
        // box gets it here.
        $_eo_adds_credit = pg_eo_store_credit_wanted($tree_decoded_for_eo, $sections_html['store_credit']);
        $_eo_adds_gift_box = pg_eo_gift_card_box_wanted($tree_decoded_for_eo, $_eo_vis_ctx['has_gift_card_code']);
        _eo_apply_visibility_bindings($tree_decoded_for_eo, $_eo_vis_ctx, array_fill_keys($_eo_row_flag_names, true));
        if ($_eo_exempt !== null) {
            $_eo_exempt_drawn = pg_tax_exempt_box_tree($tree_decoded_for_eo, $_eo_exempt['shown'], $_eo_exempt_lines);
            if ($_eo_exempt['shown']) pg_checkout_exempt_drawn($order_id, $_eo_exempt_drawn);
        }
        if ($_eo_adds_gift_box) pg_eo_add_gift_card_box($tree_decoded_for_eo);
        if ($_eo_adds_credit) pg_eo_add_store_credit($tree_decoded_for_eo);
        pg_renewal_place($tree_decoded_for_eo);
        // The boxes the widget adds by itself where the design shows none are
        // marked, so the finish pass finds these copies (pg_sw_box_settle()).
        _eo_apply_section_bindings($tree_decoded_for_eo, array(
            'errors_notices' => pg_sw_box_mark('notices', $sections_html['errors_notices']),
            'upsell_offers'  => pg_sw_box_mark('suggestions', $sections_html['upsell_offers']),
            'applied_offers' => pg_sw_box_mark('offers', $sections_html['applied_offers']),
        ) + $sections_html);

        // The opt_in_displayed field the system screens post, added only
        // while the tree still draws the opt-in box: it tells the handlers
        // the visitor was asked, which the consent log needs. The handlers
        // read the box itself the same way with or without it.
        // Staff who act as the customer are not asked for them: no box.
        if (pg_consent_staff_session($_SESSION['software'] ?? null)) {
            _pg_member_drop_controls($tree_decoded_for_eo, function ($tag, $attrs, $node) {
                return (string)($node['props']['_bindings']['eo_field'] ?? $attrs['name'] ?? '') === 'opt_in';
            });
        }
        $_eo_opt_in_marker = _eo_tree_asks_opt_in($tree_decoded_for_eo)
            ? '<input type="hidden" name="opt_in_displayed" value="true">' : '';
        // The SMS box's mark, only while it is offered and still drawn: a
        // tree without it posts no SMS answer, and its silence is no refusal.
        if ($_eo_sms_box && _eo_tree_asks_opt_in($tree_decoded_for_eo, 'opt_in_sms')) {
            $_eo_opt_in_marker .= '<input type="hidden" name="opt_in_sms_shown" value="1">';
        }
        // The order's code as the offer code box shows it, '' while the design
        // draws no box the server fills: a box that comes back unchanged takes
        // no code off (pg_express_order_code_untouched()).
        $_eo_opt_in_marker .= '<input type="hidden" name="special_offer_code_drawn" value="'
            . (($order_id > 0) && $_eo_lf && _eo_tree_asks_opt_in($tree_decoded_for_eo, 'special_offer_code')
                ? h((string)db_value("SELECT special_offer_code FROM orders WHERE id = '" . (int)$order_id . "'")) : '') . '">';
        // Whether the page draws "Update my contact info": an unticked box
        // posts nothing, as a page without it does.
        $_eo_opt_in_marker .= '<input type="hidden" name="update_contact_displayed" value="'
            . (_eo_tree_asks_opt_in($tree_decoded_for_eo, 'update_contact') ? 'true' : 'false') . '">';

        // ── 1b. Split off any recipient_loop_area BEFORE the field-bindings
        // walker runs. The walker takes a single ship_rid and rewrites every
        // shipping_<X> field name accordingly — applying it to a node that
        // lives inside recipient_loop_area would burn-in recipients[0]'s rid
        // for ALL iterations. By extracting the template first we can re-run
        // the walker per-recipient with that recipient's rid in
        // _eo_render_recipient_loop().
        //
        // The static tree gets a <!--pg-recipient-loop-slot--> marker which is
        // str_replace'd with the concatenated per-recipient HTML after the
        // static render. Trees without a recipient_loop_area get NULL and the
        // marker substitution becomes a no-op.
        $eo_recipient_tmpl  = null;
        if (!empty($_eo_has_recipient_loop)) {
            $rl_split          = _eo_split_recipient_loop_area($tree_decoded_for_eo);
            $tree_decoded_for_eo = $rl_split['static_tree'];
            $eo_recipient_tmpl = $rl_split['template_children'];
        }

        if ($_eo_lf) _eo_fit_district_field($tree_decoded_for_eo, $_eo_ship_rid);
        if ($_eo_lf) _eo_fit_tax_number_field($tree_decoded_for_eo);
        if ($_eo_lf) _eo_apply_field_bindings($tree_decoded_for_eo, $_eo_lf, $_eo_ship_rid);
        if (!$_eo_draws_terms) pg_eo_leave_out_terms_row($tree_decoded_for_eo);
        if ($_eo_lf) _eo_prefill_input_values_in_tree($tree_decoded_for_eo, $_eo_lf);
        // The shipping and billing state as a text box and a pick list, the
        // country deciding which posts (_eo_state_list_scripts() below).
        _eo_state_list_prefixes(null, true);
        if ($_eo_lf) _eo_fit_state_lists($tree_decoded_for_eo, $_eo_lf, $_eo_ship_rid);
        _eo_apply_action_bindings($tree_decoded_for_eo);
        pg_eo_fill_empty_selects($tree_decoded_for_eo, array(
            'billing_salutation' => function_exists('get_salutation_options') ? get_salutation_options() : array(),
            'referral_source'    => array('' => '') + $_eo_referrals,
        ), array(
            'billing_salutation' => $_eo_lf ? (string)$_eo_lf->get_field_value('billing_salutation') : '',
            'referral_source'    => $_eo_lf ? (string)$_eo_lf->get_field_value('referral_source') : '',
        ));

        // A classic layout lists the rows in two tables: each place after the
        // first is drawn row by row with the first; a row's flags are marked
        // in every place and resolved per row.
        $eo_extra_tpl = array();
        foreach (pg_cart_extra_loops($tree_decoded_for_eo) as $_k => $_kids) {
            $_wrap = array('type' => 'semantic', 'props' => array(), 'children' => $_kids);
            _pg_sw_mark_visibility($_wrap, $_eo_row_flag_names);
            $eo_extra_tpl[$_k] = '';
            foreach ($_wrap['children'] as $_kid) $eo_extra_tpl[$_k] .= (string)_render_tree_node($_kid, 0, 0);
        }
        $eo_extra_rows = array_fill_keys(array_keys($eo_extra_tpl), '');

        // ── 2. Split off any loop_area the designer placed (typically the
        // cart items <tbody>). _split_widget_tree replaces the loop_area
        // with a `<!--pg-loop-slot-->` marker so we can render the static
        // surrounding markup once and inject the per-item rendering into
        // the marker's position. Trees without a loop_area get a NULL
        // loop_children and we skip the loop pass.
        $eo_split        = _split_widget_tree($tree_decoded_for_eo);
        $eo_static_tree  = $eo_split['static_tree'];
        $eo_loop_kids    = $eo_split['loop_children'];

        // The messages node drawn with the static portion removes the
        // liveform from the session; the item rows built after it read the
        // visitor's rejected values (gift card, recurring schedule) from
        // this copy.
        $_eo_lf_rows = ($_eo_lf && $eo_has_messages_node)
            ? new pg_liveform_snapshot($_SESSION['software']['liveforms']['express_order'][0] ?? array())
            : $_eo_lf;

        // ── 3. Render the static portion → HTML with ^^token^^ placeholders.
        $designed_body = (string)_render_tree_node($eo_static_tree, 0, 0);

        // ── 4. Per-item loop pass: render template once, str_replace per-item
        // tokens, concat, inject at marker. The template renders the same
        // way regardless of how many items — we just substitute per iteration.
        if (is_array($eo_loop_kids) && !empty($eo_loop_kids) && !empty($items)) {
            $tmpl_html = '';
            $_wrap = array('type' => 'semantic', 'props' => array(), 'children' => $eo_loop_kids);
            _pg_sw_mark_visibility($_wrap, $_eo_row_flag_names);
            $eo_loop_kids = $_wrap['children'];
            foreach ($eo_loop_kids as $kid) {
                $tmpl_html .= (string)_render_tree_node($kid, 0, 0);
            }
            $csrf_token  = isset($_SESSION['software']['token']) ? (string)$_SESSION['software']['token'] : '';
            $eo_back_url = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '';
            $loop_html = '';
            foreach ($items as $_it) {
                $item_vars = _eo_compute_item_tokens($_it, $widget_id, $form_id, $_eo_fmt, $_eo_lf_rows, $gift_card_data, $base_path, $sw_dir, $csrf_token, $eo_back_url);
                $_eo_rf    = pg_cart_row_flags($_it, array(
                    '__item_out_of_stock_message' => $item_vars['^^__item_out_of_stock_message^^'],
                    '__item_calendar_event_name'  => $item_vars['^^__item_calendar_event_name^^'],
                    '__item_calendar_event_dates' => $item_vars['^^__item_calendar_event_dates^^'],
                ));
                $row_html  = pg_cart_row_visibility(_eo_replace_tokens($tmpl_html, $item_vars), $_eo_rf);
                $_eo_iid   = (int)$_it['item_id'];
                $_eo_don   = (($_it['selection_type'] ?? '') === 'donation');
                if ($_eo_don || !empty($_it['added_by_offer'])) {
                    $row_html = _pg_cart_retarget_qty_box($row_html, 'quantity[' . $_eo_iid . ']', $_eo_iid,
                        $_eo_don ? pg_format_input_amount(pg_visitor_amount((int)$_it['price'] * max(1, (int)$_it['quantity']) / 100)) : null);
                }
                // Same row, repeated: without this every item card carries the
                // same ids and a collapse in one opens another's panel. The
                // three ids this widget's own script looks up (card_number,
                // agree_terms, the form) all live outside the loop.
                if ($_eo_lf_rows) $row_html = _eo_refused_qty_box($row_html, 'quantity[' . $_eo_iid . ']', $_eo_lf_rows);
                $row_html  = pg_sw_uniquify_row_ids($row_html, $widget_id, isset($_it['item_id']) ? (int)$_it['item_id'] : 0);
                $loop_html .= $row_html;
                foreach ($eo_extra_tpl as $_k => $_tpl) {
                    $_x = pg_cart_row_visibility(_eo_replace_tokens($_tpl, $item_vars), $_eo_rf);
                    if ($_eo_don || !empty($_it['added_by_offer'])) {
                        $_x = _pg_cart_retarget_qty_box($_x, 'quantity[' . $_eo_iid . ']', $_eo_iid,
                            $_eo_don ? pg_format_input_amount(pg_visitor_amount((int)$_it['price'] * max(1, (int)$_it['quantity']) / 100)) : null);
                    }
                    if ($_eo_lf_rows) $_x = _eo_refused_qty_box($_x, 'quantity[' . $_eo_iid . ']', $_eo_lf_rows);
                    $eo_extra_rows[$_k] .= pg_sw_uniquify_row_ids($_x, $widget_id, ($_k + 1) * 100000 + $_eo_iid);
                }
            }
            $designed_body = str_replace('<!--pg-loop-slot-->', $loop_html, $designed_body);
            foreach ($eo_extra_rows as $_k => $_rows) $designed_body = str_replace('<!--pg-cart-loop-' . $_k . '-->', $_rows, $designed_body);
        } else {
            // No loop_area OR empty cart — just strip the marker if present.
            $designed_body = str_replace('<!--pg-loop-slot-->', '', $designed_body);
        }

        // ── 4b. Per-recipient loop pass: when the designer placed a
        // recipient_loop_area, render its template ONCE PER recipient.
        // Each iteration rewrites shipping_<field> eo_field bindings to
        // shipping_<rid>_<field> via _eo_apply_field_bindings, pre-fills
        // session values, then replaces per-recipient ^^__recipient_*^^
        // tokens. Empty recipients list collapses the marker silently.
        if (is_array($eo_recipient_tmpl) && !empty($eo_recipient_tmpl) && !empty($recipients)) {
            // The recipient rows are drawn after the messages node, which took
            // the liveform from the session: they read the copy, or every
            // address box came back empty when the page showed a message.
            $recipient_loop_html = _eo_render_recipient_loop($eo_recipient_tmpl, $recipients, $_eo_lf_rows);
            $designed_body = str_replace('<!--pg-recipient-loop-slot-->', $recipient_loop_html, $designed_body);
        } else {
            $designed_body = str_replace('<!--pg-recipient-loop-slot-->', '', $designed_body);
        }

        // ── 4c. The express order's lists (widgets_lists_checkout.php): the
        // cart's lines and the offers, gift cards and recipients, read and
        // filed only when the tree drew a list of them.
        if (pg_sw_list_wanted('cart')) {
            $_eo_token = isset($_SESSION['software']['token']) ? (string)$_SESSION['software']['token'] : '';
            $_eo_back  = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '';
            pg_sw_list_publish('cart', pg_sw_list_cart_rows(pg_sw_list_checkout_cart_items($items, $_eo_fmt,
                function ($iid) use ($base_path, $sw_dir, $_eo_token, $_eo_back) {
                    return $base_path . $sw_dir . '/remove_item_from_cart.php?order_item_id=' . (int)$iid . '&screen=express_order'
                        . ($_eo_back !== '' ? '&send_to=' . rawurlencode($_eo_back) : '')
                        . ($_eo_token !== '' ? '&token=' . rawurlencode($_eo_token) : '');
                })));
        }
        $_eo_checkout = pg_sw_list_wanted('checkout');
        if ($_eo_checkout) {
            $_eo_gc_on = defined('ECOMMERCE_GIFT_CARD') && ECOMMERCE_GIFT_CARD == true;
            pg_sw_list_publish('checkout', pg_sw_list_checkout_rows(array(
                'offers'      => isset($_eo_checkout['checkout.offers']) ? pg_sw_list_checkout_applied_offers($order_id) : array(),
                'suggestions' => isset($_eo_offers['upsell_offers']) ? $_eo_offers['upsell_offers'] : array(),
                'gift_cards'  => ($_eo_gc_on && isset($_eo_checkout['checkout.gift_cards'])) ? pg_sw_list_checkout_gift_cards($order_id, $gc_disc_cents) : array(),
                'recipients'  => $recipients,
                'items'       => $items,
                'fmt'         => $_eo_fmt,
                'remove_base' => $base_path . $sw_dir . '/remove_gift_card_from_order.php?applied_gift_card_id=',
                'remove_tail' => '&send_to=' . urlencode(isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '/')
                                 . '&token=' . rawurlencode(isset($_SESSION['software']['token']) ? (string)$_SESSION['software']['token'] : ''),
                'page_url'    => function ($page_id) use ($base_path) { return $base_path . get_page_name((int)$page_id); },
                // The address the form shows, as the recipient loop reads it.
                'field'       => $_eo_lf_rows ? function ($rid, $f) use ($_eo_lf_rows) {
                    return $_eo_lf_rows->get_field_value('shipping_' . (int)$rid . '_' . $f);
                } : null,
            )));
        }

        // ── 5. Static token replacement: __cart_subtotal, __cart_total,
        // __cart_count, __currency_symbol, __form_id, … See
        // _eo_compute_static_tokens for the full list. These resolve OUTSIDE
        // the loop.
        $static_vars = _eo_compute_static_tokens(array(
            'subtotal_cents'             => $sub_cents,
            'tax_cents'                  => $tax_cents,
            'tax_html'                   => $_eo_tax_html,
            'shipping_cents'             => $ship_cents,
            'discount_cents'             => $discount_cents,
            'gift_card_discount_cents'   => $_eo_gift_split ? $_eo_gift_parts['cards'] : $gc_disc_cents,
            'store_credit_cents'         => $_eo_gift_parts['credit'],
            'surcharge_cents'            => $surcharge_cents,
            'total_cents'                => $total_cents,
            'total_with_surcharge_cents' => $total_with_surcharge_cents,
            'cart_count'                 => $cart_count,
            'form_id'                    => $form_id,
            'fmt'                        => $_eo_fmt,
            // Drives the "Ücretsiz" relabel on shipping when cost is 0
            // but the cart still needs a shipping line (free shipping promo,
            // no method picked yet). Digital orders don\'t pass this branch
            // because the entire row is hidden via has_shipping_cost=false.
            'needs_shipping'             => (bool)$needs_shipping,
            'legal_kvkk'                 => $_eo_kvkk,
        ));
        // A list of the cart, the offers, the gift cards or the recipients
        // outside a recipient row lists the whole order.
        $static_vars['^^__ship_to_key^^'] = '0';
        // A classic layout's words and values.
        $static_vars += array(
            '^^__currency_code^^'               => h($_eo_currency_code),
            '^^__renewal_notice^^'              => $_eo_renewals,
            '^^__shopping_cart_label^^'         => h($_eo_word('cart_section_label', 'shopping_cart_label', lang('cart'))),
            '^^__update_button_label^^'         => h($_eo_word('update_button_label', 'update_button_label', lang('Update'))),
            '^^__purchase_now_button_label^^'   => h($_eo_word('purchase_button_label', 'purchase_now_button_label', lang('Place Order'))),
            '^^__special_offer_code_label^^'    => h($_eo_offer_label),
            '^^__special_offer_code_message^^'  => h($_eo_offer_message),

            '^^__opt_in_label^^'                => h(defined('OPT_IN_LABEL') ? (string)OPT_IN_LABEL : ''),
            '^^__tax_exempt_label^^'            => h(defined('ECOMMERCE_TAX_EXEMPT_LABEL') && ECOMMERCE_TAX_EXEMPT_LABEL != '' ? (string)ECOMMERCE_TAX_EXEMPT_LABEL : lang('Tax-Exempt?')),
        );
        // Read only where a layout prints them.
        if (strpos($designed_body, '^^__retrieve_order_url^^') !== false) $static_vars['^^__retrieve_order_url^^'] = h(_eo_saved_cart_url());
        if (strpos($designed_body, '^^__currency_selector^^') !== false) $static_vars['^^__currency_selector^^'] = _pg_cart_currency_selector($request_uri);
        $designed_body = _eo_replace_tokens(_eo_mark_summary_figures($designed_body), $static_vars);

        // Every substitution is done by here — the per-item loop and the
        // recipient loop were spliced in above, the static values just now.
        // Whatever identifier is still standing is one nothing answered, and
        // it is the visitor who would otherwise read it: this renderer was the
        // only one that let a raw ^^token^^ reach the browser.
        $designed_body = pg_sw_sweep_tokens($designed_body);
        // The day and hour of what is reserved, when the lines do not say it.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_reserved_events.php');
        $designed_body = pg_checkout_reserved_events_html((array)$items, (string)$tree_json) . $designed_body;

        // ── 5b. The offer boxes and the messages, added above the form where
        // the design shows none: a tree without the section, or one whose
        // box or list a condition, an empty list or a display class hides
        // (decided by the finish pass, pg_sw_box_settle()). The messages
        // only without a Messages node, which prints them itself.
        $eo_auto_notices = ($sections_html['errors_notices'] !== '')
            ? pg_sw_box_auto('notices', '<div class="container pg-eo-notices-auto pt-3">' . $sections_html['errors_notices'] . '</div>') : '';
        $eo_auto_upsell  = ($sections_html['upsell_offers'] !== '')
            ? pg_sw_box_auto('suggestions', '<div class="container pg-eo-upsell-auto pt-3">' . $sections_html['upsell_offers'] . '</div>') : '';
        $eo_auto_applied = ($sections_html['applied_offers'] !== '')
            ? pg_sw_box_auto('offers', '<div class="container pg-eo-applied-auto pt-3">' . $sections_html['applied_offers'] . '</div>') : '';

        // Backward-compat: legacy trees that use the `terms` section binding
        // (server-rendered checkbox + link → `#pg-eo-terms-modal`) but don't
        // have a real modal element in the tree would have a dangling link
        // to nowhere. Detect this by checking if the rendered body references
        // the modal id without actually defining it, and append the default
        // Bootstrap modal as a safety net. New trees with the real modal
        // node in the tree skip this branch entirely.
        $eo_modal_fallback = '';
        if (strpos($designed_body, '#pg-eo-terms-modal') !== false
            && strpos($designed_body, 'id="pg-eo-terms-modal"') === false) {
            $eo_modal_fallback = _eo_render_terms_modal_html($cfg);
        }

        // ── 6. Wrap in the host <form>.
        // Terms modal: the designer places a REAL Bootstrap modal element
        // in the tree (it's rendered as part of $designed_body). The
        // accompanying _pg_eo_modal_relocate_inline_js() (appended to
        // $widget_js below) re-parents any .modal node inside the EO form
        // to <body> on DOM ready so the Bootstrap backdrop manager works
        // properly (nested-in-form modals leave a stuck black overlay).
        $form_html =
            '<div class="container py-4 pg-eo-wrap">'
            . $_eo_received
            . $_eo_access_line
            . $eo_auto_notices
            . $eo_auto_upsell
            . $eo_auto_applied
            . '<form id="' . h($form_id) . '" method="post" action="' . h($eo_action_url) . '" enctype="multipart/form-data" class="pg-eo-form" data-pg-eo-form="1" data-pg-eo-widget-id="' . (int)$widget_id . '">'
            . $token_field
            . '<input type="hidden" name="page_id" value="' . (int)$_eo_page_id . '">'
            . '<input type="hidden" name="current_url" value="' . h($request_uri) . '">'
            . $totals_hidden_html
            . $_eo_opt_in_marker
            . $designed_body
            . '</form>'
            . $eo_modal_fallback
            . $widget_js
            . _eo_state_list_scripts($form_id, $designed_body)
            . '</div>';
        // Whether the tree drew the terms box, for submit_order.php.
        pg_checkout_terms_note($_eo_page_id, $form_html);
        return _pg_widget_layout_css_once() . $form_html;
    }

    // ── Fallback: monolithic Phase-1 layout (untouched by designer) ──────────
    // Auto-inject upsell + applied offers above the form, same as the
    // bindings-first path. Designers using the legacy layout still get
    // the promotional banners without any extra setup.
    $eo_mono_upsell  = !empty($sections_html['upsell_offers'])
                        ? '<div class="pg-eo-upsell-auto mb-3">' . $sections_html['upsell_offers'] . '</div>' : '';
    $eo_mono_applied = !empty($sections_html['applied_offers'])
                        ? '<div class="pg-eo-applied-auto mb-3">' . $sections_html['applied_offers'] . '</div>' : '';
    $form_html =
        '<div class="container py-4 pg-eo-wrap">'
        . $_eo_received
        . $errors_html
        . $warnings_html
        . $notices_html
        . $_eo_access_line
        . $eo_mono_upsell
        . $eo_mono_applied
        . '<form id="' . h($form_id) . '" method="post" action="' . h($eo_action_url) . '" enctype="multipart/form-data" class="pg-eo-form" data-pg-eo-form="1" data-pg-eo-widget-id="' . (int)$widget_id . '">'
        . $token_field
        . '<input type="hidden" name="page_id" value="' . (int)$_eo_page_id . '">'
        . '<input type="hidden" name="current_url" value="' . h($request_uri) . '">'
        . $totals_hidden_html
        . '<div class="row g-3">'
        .   '<div class="col-12 col-lg-8">'
        .     '<section class="pg-eo-section pg-eo-cart mb-4">'
        .       '<h2 class="h5 mb-3 text-muted">' . h(lang('Order items')) . '</h2>'
        .       $cart_html
        .     '</section>'
        .     ($shipping_html !== ''
                ? '<section class="pg-eo-section pg-eo-shipping mb-4">'
                .   '<h2 class="h4 mb-3">' . h(lang('Shipping')) . '</h2>'
                .   $shipping_html
                . '</section>'
                : '')
        .     '<section class="pg-eo-section pg-eo-billing mb-4">'
        .       '<h2 class="h4 mb-3">' . h(lang('Billing')) . '</h2>'
        .       $billing_html
        .     '</section>'
        .     '<section class="pg-eo-section pg-eo-payment mb-4">'
        .       '<h2 class="h4 mb-3">' . h(lang('Payment')) . '</h2>'
        .       $sections_html['store_credit']
        .       $payment_html
        .     '</section>'
        .   '</div>'
        .   '<div class="col-12 col-lg-4">'
        .     '<section class="pg-eo-section pg-eo-totals position-lg-sticky" style="top:1rem">'
        .       '<h2 class="h4 mb-3">' . h(lang('Order summary')) . '</h2>'
        .       $totals_html
        .       $_eo_renewals
        .       $buttons_html
        .     '</section>'
        .   '</div>'
        . '</div>'
        . '</form>'
        // Terms modal — outside the form so Bootstrap backdrop works.
        . _eo_render_terms_modal_html($cfg)
        . $widget_js
        . _eo_state_list_scripts($form_id, $shipping_html . $billing_html)
        . '</div>';

    pg_checkout_terms_note($_eo_page_id, $form_html);
    return _pg_widget_layout_css_once() . $form_html;
}

// ── Read-only copy of a liveform's fields ────────────────────────────────
//
// The cart renderer draws the Messages node before it builds the item rows,
// and that node removes the liveform from the session. Row builders that
// want the visitor's rejected values (gift-card recipient, recurring
// schedule) read this copy instead: the same three questions a liveform
// answers, taken from the session array before anything consumed it.
if (!class_exists('pg_liveform_snapshot')) {
    class pg_liveform_snapshot
    {
        private $fields;

        public function __construct($fields)
        {
            $this->fields = is_array($fields) ? $fields : array();
        }

        public function field_in_session($field)
        {
            return !empty($this->fields[$field]);
        }

        public function get_field_value($field)
        {
            return isset($this->fields[$field]['value']) ? $this->fields[$field]['value'] : '';
        }

        public function check_field_error($field)
        {
            return !empty($this->fields[$field]['error']);
        }

        // Every failed field, as liveform::field_error_texts() gives them:
        // '' for one marked without a message.
        public function field_error_texts()
        {
            $errors = $this->field_errors();
            foreach ($this->fields as $field => $f) {
                if (is_array($f) && !empty($f['error']) && !isset($errors[$field])) $errors[$field] = '';
            }
            return $errors;
        }

        // Each failed field's message as text: field name => message.
        public function field_errors()
        {
            $out = array();
            foreach ($this->fields as $field => $f) {
                if (!is_array($f) || empty($f['error']) || !isset($f['error_message']) || (string)$f['error_message'] === '') continue;
                $out[$field] = function_exists('pg_liveform_message_text')
                    ? (string)pg_liveform_message_text($f['error_message']) : (string)$f['error_message'];
            }
            return $out;
        }
    }
}

// ── Quantity box of a row that is not edited by quantity ────────────────
//
// The cart's input bound to cart_qty and the express order's quantity[<id>]
// input are always drawn as quantity boxes. Two kinds of row are not edited
// that way — the same split ^^__item_qty_input^^ makes: a donation, whose
// AMOUNT the visitor sets (donations[<id>], what the legacy screens post),
// and a row an offer added, whose quantity the promotion fixes (read-only;
// the next offers pass would revert an edit). The box keeps the designer's
// classes and styling; only its role changes. The −/+ stepper buttons of
// the row are dropped, they would step an amount or a fixed quantity.
//
// @param string      $html      One rendered row
// @param string      $qty_name  The box's name, e.g. quantities[12]
// @param int         $item_id   Order item id
// @param string|null $donation  Amount to show for a donation row, or null
//                               for an offer-added row
// @return string
function _pg_cart_retarget_qty_box($html, $qty_name, $item_id, $donation)
{
    $re = '~<input\b[^>]*\bname="' . preg_quote($qty_name, '~') . '"[^>]*>~';
    if (!preg_match($re, $html, $m, PREG_OFFSET_CAPTURE)) return $html;
    $tag = $m[0][0];
    if ($donation === null) {
        $new = preg_replace('~\s*/?>$~', ' readonly>', $tag, 1);
    } else {
        $new = preg_replace('~\s(?:type|inputmode|autocomplete|value|min|max|step)="[^"]*"~', '', $tag);
        $new = str_replace(
            'name="' . $qty_name . '"',
            'name="donations[' . (int)$item_id . ']" type="text" inputmode="decimal" value="' . h($donation) . '"'
                . (stripos($tag, 'aria-label=') === false ? ' aria-label="' . h(lang('Amount')) . '"' : ''),
            $new);
    }
    $html = substr_replace($html, $new, $m[0][1], strlen($tag));
    return preg_replace('~<button\b[^>]*\bdata-pg-qty-action="(?:inc|dec)"[^>]*>.*?</button>~s', '', $html);
}

/**
 * Marks the quantity box of a cart row whose posted quantity was refused and
 * shows what the visitor typed in it. A row without an error is unchanged.
 *
 * @param string               $html One rendered row
 * @param string               $name The box's name, e.g. quantities[12]
 * @param pg_liveform_snapshot|liveform $lf The page's liveform, or its copy
 * @return string
 */
function pg_cart_refused_qty_box($html, $name, $lf)
{
    if (!$lf->check_field_error($name)) return $html;
    $typed = $lf->get_field_value($name);
    $typed = is_string($typed) ? $typed : '';
    $re = '~<input\b[^>]*\bname="' . preg_quote($name, '~') . '"[^>]*>~';
    return preg_replace_callback($re, function ($m) use ($typed) {
        $tag = preg_replace('~\saria-invalid="[^"]*"~', '', $m[0]);
        if ($typed !== '') {
            $tag = preg_replace('~\svalue="[^"]*"~', '', $tag);
            $tag = preg_replace_callback('~\sname="[^"]*"~', function ($n) use ($typed) {
                return $n[0] . ' value="' . h($typed) . '"';
            }, $tag, 1);
        }
        if (!preg_match('~\sclass="([^"]*)"~', $tag, $class)) {
            $tag = preg_replace('~^<input\b~', '<input class="is-invalid"', $tag);
        } elseif (!preg_match('~(?:^|\s)is-invalid(?:\s|$)~', $class[1])) {
            $tag = str_replace($class[0], ' class="' . trim($class[1] . ' is-invalid') . '"', $tag);
        }
        return preg_replace('~\s*/?>$~', ' aria-invalid="true">', $tag);
    }, $html);
}

// ── Recurring schedule: product defaults ────────────────────────────────
//
// The schedule a recurring row carries when the customer has not (or may
// not) choose one. Same three rules the legacy cart update applies to a row
// whose schedule is not editable: a blank product period means Monthly, the
// number of payments is the product's, the first charge falls `start` days
// from today.
//
// @param array $row  Cart row with product columns payment_period,
//                    product_number_of_payments, recurring_start_days
// @param int|null $now  Unix timestamp; the current time when null
// @return array      period, payments (int), start_date (Y-m-d)
function _pg_cart_recurring_defaults($row, $now = null)
{
    $period = trim((string)($row['payment_period'] ?? ''));
    if ($period === '') $period = 'Monthly';
    $days = (int)($row['recurring_start_days'] ?? 0);
    return array(
        'period'     => $period,
        'payments'   => (int)($row['product_number_of_payments'] ?? 0),
        'start_date' => date('Y-m-d', pg_calendar_days_later(max(0, $days), $now)),
    );
}

// ── Recurring schedule: written from the product's defaults? ─────────────
//
// A recurring row with no schedule yet gets the product's defaults
// (_pg_cart_recurring_defaults()). So does a row whose schedule the customer
// may not edit once its stored start date is before $today: that date was
// worked out on an earlier day and the first charge cannot fall in the past.
// The customer's own schedule is left to them (cart_action.php checks it).
//
// @param array  $row    Cart row: recurring, recurring_payment_period,
//                       recurring_start_date,
//                       recurring_schedule_editable_by_customer
// @param string $today  Y-m-d
// @return bool
function _pg_cart_recurring_needs_defaults($row, $today)
{
    if ((int)($row['recurring'] ?? 0) !== 1) return false;
    if ((string)($row['recurring_payment_period'] ?? '') === '') return true;
    if ((int)($row['recurring_schedule_editable_by_customer'] ?? 0) === 1) return false;
    $start = (string)($row['recurring_start_date'] ?? '');
    return $start !== '' && $start !== '0000-00-00' && $start < (string)$today;
}

// ── Recurring schedule: a later charge? ─────────────────────────────────
//
// Whether a cart row goes to "Recurring Charges" instead of today's: the
// opposite of pg_order_line_charged_today(), the rule submit_order() charges
// with, so the cart's today total is what the checkout takes.
//
// @param array  $row           Cart row: recurring, recurring_start_date,
//                              recurring_start_days
// @param string $today         Y-m-d
// @param bool   $clearcommerce Cards on with the ClearCommerce gateway
// @return bool
function _pg_cart_row_charged_later($row, $today, $clearcommerce)
{
    return !pg_order_line_charged_today(
        (int)($row['recurring'] ?? 0) === 1,
        (string)($row['recurring_start_date'] ?? ''),
        (int)($row['recurring_start_days'] ?? 0),
        $today,
        $clearcommerce
    );
}

// ── Recurring schedule: the gateway's rules ─────────────────────────────
//
// The gateway decides three things, exactly as in get_shopping_cart.php: the
// number of payments is required (and range-limited) on ClearCommerce and
// First Data, and the start date box is absent on ClearCommerce, which
// always bills from today. cart_action.php applies the same rules.
//
// @param bool|null   $cc_on    Credit/debit cards on (null: the site's setting)
// @param string|null $gateway  Payment gateway (null: the site's setting)
// @return array  payments_required, show_start (bool), payments_min,
//                payments_max (int, 0 = none), payments_help (text)
function pg_cart_schedule_rules($cc_on = null, $gateway = null)
{
    if ($cc_on === null)   $cc_on   = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD == true;
    if ($gateway === null) $gateway = defined('ECOMMERCE_PAYMENT_GATEWAY') ? (string)ECOMMERCE_PAYMENT_GATEWAY : '';
    $help = function_exists('get_number_of_payments_message') && defined('ECOMMERCE_CREDIT_DEBIT_CARD') && defined('ECOMMERCE_PAYMENT_GATEWAY')
        ? trim((string)get_number_of_payments_message(), ' ()') : '';
    return array(
        'payments_required' => $cc_on && ($gateway === 'ClearCommerce' || $gateway === 'First Data Global Gateway'),
        'show_start'        => !$cc_on || $gateway !== 'ClearCommerce',
        'payments_min'      => ($cc_on && $gateway === 'ClearCommerce') ? 2 : 1,
        'payments_max'      => ($cc_on && $gateway === 'ClearCommerce') ? 999
                             : (($cc_on && $gateway === 'First Data Global Gateway') ? 99 : 0),
        'payments_help'     => $help,
    );
}

// ── Recurring schedule values for one cart row ───────────────────────────
//
// Frequency, number of payments and start date for a product whose schedule
// the customer may set (products.recurring_schedule_editable_by_customer).
// Field names are the legacy cart's (recurring_payment_period_<item id> …),
// so cart_action.php and the legacy shopping_cart.php read the same POST.
// The date box is <input type="date">, so the value travels as Y-m-d — the
// same shape the gift-card delivery date uses in this widget;
// cart_action.php also accepts the legacy d/m/Y typing.
//
// Values: the visitor's rejected attempt (liveform) wins, then the row's
// stored schedule, which the renderer seeds from the product before this
// runs — so the controls never open blank.
//
// @param array                 $row  Cart row (see the SELECT in the renderer)
// @param pg_liveform_snapshot  $lf   Copy of the cart's liveform, for values and errors
// @return array|null  item_id, names (period, payments, start), period,
//                     payments, start, invalid (per control, bool),
//                     options_html (the frequency's options, the value
//                     selected); null without an item id
function _pg_cart_recurring_schedule($row, $lf)
{
    $iid = (int)($row['item_id'] ?? 0);
    if ($iid <= 0) return null;

    $names = array(
        'period'   => 'recurring_payment_period_' . $iid,
        'payments' => 'recurring_number_of_payments_' . $iid,
        'start'    => 'recurring_start_date_' . $iid,
    );

    // Rejected attempt first, stored schedule second.
    $value = function ($name, $stored) use ($lf) {
        if ($lf && $lf->field_in_session($name)) {
            return (string)$lf->get_field_value($name);
        }
        return (string)$stored;
    };

    $period   = $value($names['period'], (string)($row['recurring_payment_period'] ?? ''));
    $payments = $value($names['payments'], (int)($row['recurring_number_of_payments'] ?? 0) > 0
                                        ? (string)(int)$row['recurring_number_of_payments'] : '');
    $start    = (string)($row['recurring_start_date'] ?? '');
    if ($start === '0000-00-00') $start = '';
    $start    = $value($names['start'], $start);
    // The legacy screen's typing (d/m/Y) may sit in the session after a
    // rejected update; the date box only understands Y-m-d.
    if ($start !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) && function_exists('validate_date') && validate_date($start)) {
        $start = prepare_form_data_for_input($start, 'date');
    }

    $invalid = array();
    foreach ($names as $k => $name) $invalid[$k] = ($lf && $lf->check_field_error($name));

    $options = '';
    foreach (get_payment_period_options() as $label => $val) {
        if ((string)$val === '') continue;
        $options .= '<option value="' . h($val) . '"' . ((string)$val === $period ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    return array(
        'item_id' => $iid, 'names' => $names, 'period' => $period, 'payments' => $payments,
        'start' => $start, 'invalid' => $invalid, 'options_html' => $options,
    );
}

// ── Recurring schedule controls for one cart row ─────────────────────────
//
// The block a cart layout without the schedule part gets
// (_pg_cart_recurring_schedule() for the values, pg_cart_schedule_rules()
// for the gateway's rules); the part draws the same from the
// cart.item_schedule list.
//
// @param array                 $row        Cart row (see the SELECT in the renderer)
// @param pg_liveform_snapshot  $lf         Copy of the cart's liveform, for values and errors
// @param string                $form_attr  ` form="…"` attribute tying inputs to the cart form
// @return string                   Fieldset markup
function _pg_render_cart_item_recurring_schedule($row, $lf, $form_attr)
{
    $s = _pg_cart_recurring_schedule($row, $lf);
    if ($s === null) return '';
    $rules = pg_cart_schedule_rules();
    $names = $s['names'];
    $invalid = function ($k) use ($s) { return $s['invalid'][$k] ? ' is-invalid' : ''; };

    $field = function ($name, $label, $control, $required, $help = '') {
        return '<div class="mb-3 pg-cart-recurring-field">'
             . '<label class="form-label" for="' . h($name) . '">' . h($label)
             . ($required ? ' <span class="text-danger">*</span>' : '') . '</label>'
             . $control
             . ($help !== '' ? '<div class="form-text">' . h($help) . '</div>' : '')
             . '</div>';
    };

    $html = '<fieldset class="pg-cart-recurring-set border rounded p-3 mb-3" data-pg-recurring-item="' . $s['item_id'] . '">'
          . '<legend class="float-none w-auto px-2 fs-6 fw-semibold">' . h(lang('Payment Schedule')) . '</legend>'
          . $field($names['period'], (lang(array('string' => 'Frequency (of payments)', 'if_known' => true)) ?? lang('Frequency')),
                '<select class="form-select' . $invalid('period') . '" required' . $form_attr
              . ' id="' . h($names['period']) . '" name="' . h($names['period']) . '">' . $s['options_html'] . '</select>', true)
          . $field($names['payments'], lang('Number of Payments'),
                '<input type="text" inputmode="numeric" autocomplete="off" class="form-control' . $invalid('payments') . '"' . $form_attr
              . ' id="' . h($names['payments']) . '" name="' . h($names['payments']) . '"'
              . ' value="' . h($s['payments']) . '" min="' . $rules['payments_min'] . '"' . ($rules['payments_max'] > 0 ? ' max="' . $rules['payments_max'] . '"' : '')
              . ($rules['payments_required'] ? ' required' : '') . '>',
                $rules['payments_required'], $rules['payments_help']);
    if ($rules['show_start']) {
        $html .= $field($names['start'], lang('Start Date'),
                '<input type="date" class="form-control' . $invalid('start') . '" required' . $form_attr
              . ' id="' . h($names['start']) . '" name="' . h($names['start']) . '"'
              . ' value="' . h($s['start']) . '" min="' . date('Y-m-d') . '">', true);
    }
    $html .= '</fieldset>';
    return $html;
}

// A saved cart layout whose Total holds a shipping cost no row of it names:
// $tree gets one row right before the row of the Total, shown by
// has_shipping_charge (a stored cost above zero). The row is a copy of the
// layout's Subtotal row, else the starter's summary row. A layout that places
// __cart_shipping, or no __cart_total, is left as it is. Runs after
// _pg_sw_mark_visibility(), so a Total that stands under a condition of its
// own takes the row with it. Pure.
function pg_cart_add_shipping_row(&$tree)
{
    if (!is_array($tree) || pg_sw_placed($tree, '__cart_shipping')) return;

    $found = array('__cart_subtotal' => array(), '__cart_total' => array());
    _pg_cart_amount_paths($tree, array(), $found);
    if (!$found['__cart_total']) return;

    // Of several Totals, the first one a Subtotal stands before (a total in
    // the page's head is not the summary's); of several Subtotals, the
    // nearest one before it.
    $total = $found['__cart_total'][0];
    $subtotal = $found['__cart_subtotal'] ? $found['__cart_subtotal'][0] : null;
    foreach ($found['__cart_total'] as $path) {
        $before = null;
        foreach ($found['__cart_subtotal'] as $sub) {
            if (_pg_cart_path_before($sub, $path)) $before = $sub;
        }
        if ($before === null) continue;
        $total = $path;
        $subtotal = $before;
        break;
    }

    list($parent, $from) = _pg_cart_amount_row($tree, $total);
    $first = _pg_cart_node_at($tree, array_merge($parent, array($from)));
    $rows = null;

    if ($subtotal !== null) {
        list($sub_parent, $sub_from, $sub_to) = _pg_cart_amount_row($tree, $subtotal);
        $holder = _pg_cart_node_at($tree, $sub_parent);
        $rows = _pg_cart_shipping_copy(array_slice($holder['children'], $sub_from, $sub_to - $sub_from + 1));
        // A table row, a list item or a column stands only beside its kind.
        if ($rows !== null && _pg_cart_row_kind($rows[0]) !== _pg_cart_row_kind($first)) $rows = null;
    }
    if ($rows === null) $rows = array(_pg_cart_shipping_starter_row(_pg_cart_row_kind($first)));

    // Value conditions of the Total's row hold for the row it needs.
    foreach ($rows as &$row) {
        foreach (pg_sw_cond_names() as $name) {
            if (!isset($first['props']['_bindings'][$name])) continue;
            $row['props']['_bindings'][$name] = $first['props']['_bindings'][$name];
            if (isset($first['props']['_bindParams'][$name])) {
                $row['props']['_bindParams'][$name] = $first['props']['_bindParams'][$name];
            }
        }
        $row['props']['_bindings']['eo_visible_if'] = 'has_shipping_charge';
    }
    unset($row);

    $marked = array('type' => 'root', 'props' => array(), 'children' => $rows);
    _pg_sw_mark_visibility($marked, array('has_shipping_charge'));

    $node = &$tree;
    foreach ($parent as $i) $node = &$node['children'][$i];
    array_splice($node['children'], $from, 0, $marked['children']);
}

// The paths (child indexes from the root) of the nodes that print each token
// of $found, in document order. A loop's rows are not the summary's.
function _pg_cart_amount_paths($node, $path, &$found)
{
    foreach (array_keys($found) as $token) {
        if ($path && _pg_cart_node_prints($node, $token)) $found[$token][] = $path;
    }
    if (empty($node['children']) || !is_array($node['children'])) return;
    foreach (array_values($node['children']) as $i => $child) {
        if (!is_array($child) || (isset($child['type']) && $child['type'] === 'loop_area')) continue;
        _pg_cart_amount_paths($child, array_merge($path, array($i)), $found);
    }
}

// Whether $node itself, not a node under it, prints $token.
function _pg_cart_node_prints($node, $token)
{
    return pg_sw_placed(array('props' => isset($node['props']) ? $node['props'] : array()), $token);
}

function _pg_cart_node_at($node, $path)
{
    foreach ($path as $i) $node = $node['children'][$i];
    return $node;
}

function _pg_cart_path_before($a, $b)
{
    foreach ($a as $at => $i) {
        if (!isset($b[$at])) return false;
        if ($i !== $b[$at]) return $i < $b[$at];
    }
    return false;
}

// The words $node prints itself: its text, unless a value is bound to it. A
// sign alone (a currency's, a minus) is no words.
function _pg_cart_own_words($node)
{
    if (isset($node['props']['_bindings']['text']) || !isset($node['props']['text'])) return '';
    $text = trim(preg_replace('/\^\^[A-Za-z0-9_]+\^\^/', '', (string)$node['props']['text']));
    return preg_match('/\pL/u', $text) ? $text : '';
}

function _pg_cart_has_words($node)
{
    if (_pg_cart_own_words($node) !== '') return true;
    foreach (isset($node['children']) && is_array($node['children']) ? $node['children'] : array() as $child) {
        if (is_array($child) && _pg_cart_has_words($child)) return true;
    }
    return false;
}

// The row of the amount at $path, as array(path of its parent, first child,
// last child): the smallest element that holds the amount and the words
// before it, and no other amount of the cart, no rows and no button. An amount whose label is the
// element beside it (<dt>, <dd>) is a row of the two.
function _pg_cart_amount_row($tree, $path)
{
    $words_before = _pg_cart_own_words(_pg_cart_node_at($tree, $path)) !== '';
    while (!$words_before && count($path) > 1) {
        $at     = end($path);
        $parent = array_slice($path, 0, -1);
        $holder = _pg_cart_node_at($tree, $parent);
        $others = $holder;
        array_splice($others['children'], $at, 1);
        if (preg_match('/__cart_(?:subtotal|discount|tax|surcharge|total|gift_card_discount|today_total|recurring_total)|"loop_area"|"action":/', pg_sw_cond_tree_json($others))) {
            $label = $at > 0 ? $holder['children'][$at - 1] : null;
            $beside = $label !== null && _pg_cart_has_words($label)
                && !preg_match('/\^\^__|"text":"__/', pg_sw_cond_tree_json($label))
                && !(isset($label['props']['contentType']) && $label['props']['contentType'] === 'heading')
                && !(isset($label['props']['tag']) && preg_match('/^h[1-6]$/i', (string)$label['props']['tag']));
            return array($parent, $beside ? $at - 1 : $at, $at);
        }
        $words_before = _pg_cart_own_words($holder) !== '';
        foreach (array_slice($holder['children'], 0, $at) as $child) {
            if (is_array($child) && _pg_cart_has_words($child)) $words_before = true;
        }
        $path = $parent;
    }
    return array(array_slice($path, 0, -1), end($path), end($path));
}

// 'tr', 'li', 'dt'…: the elements that stand only in a parent of their own;
// '' for any other.
function _pg_cart_row_kind($node)
{
    $type = isset($node['type']) ? (string)$node['type'] : '';
    if ($type === 'col') return 'col';
    $tag = strtolower(isset($node['props']['tag']) ? (string)$node['props']['tag'] : '');
    return in_array($tag, array('tr', 'td', 'th', 'li', 'dt', 'dd', 'tbody', 'tfoot'), true) ? $tag : '';
}

// The Subtotal row's nodes naming the shipping cost: the first words become
// "Shipping", other words go, the amount is the cost. null when the row
// cannot be read so (no words of its own, a sentence, another value in it).
function _pg_cart_shipping_copy($nodes)
{
    $labelled = false;
    $amounts  = 0;
    foreach ($nodes as &$node) {
        if (!_pg_cart_shipping_relabel($node, $labelled, $amounts)) return null;
        unset($node['props']['_bindings']['eo_visible_if']);
        foreach (pg_sw_cond_names() as $name) {
            unset($node['props']['_bindings'][$name], $node['props']['_bindParams'][$name]);
        }
    }
    unset($node);
    return ($labelled && $amounts === 1) ? $nodes : null;
}

function _pg_cart_shipping_relabel(&$node, &$labelled, &$amounts)
{
    if (!is_array($node)) return false;
    if (!empty($node['props']['_sentence'])) return false;
    // An id stands once on a page.
    unset($node['_id'], $node['props']['id']);
    if (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) {
        $node['props']['_attrs'] = array_values(array_filter($node['props']['_attrs'], function ($attr) {
            return !isset($attr['name']) || strtolower((string)$attr['name']) !== 'id';
        }));
    }
    $currency = array('__currency_code', '__currency_symbol');
    $bound = isset($node['props']['_bindings']['text']) ? (string)$node['props']['_bindings']['text'] : '';
    if ($bound === '__cart_subtotal') {
        $node['props']['_bindings']['text'] = '__cart_shipping';
        $amounts++;
    } elseif ($bound !== '') {
        if (!in_array($bound, $currency, true)) return false;
    } elseif (isset($node['props']['text'])) {
        $text = (string)$node['props']['text'];
        preg_match_all('/\^\^([A-Za-z0-9_]+)\^\^/', $text, $tokens);
        if (array_diff($tokens[1], array_merge($currency, array('__cart_subtotal')))) return false;
        $at   = strpos($text, '^^');
        $head = $at === false ? $text : substr($text, 0, $at);
        $tail = $at === false ? '' : substr($text, $at);
        if (preg_match('/\pL/u', preg_replace('/\^\^[A-Za-z0-9_]+\^\^/', '', $tail))) return false;
        $amounts += substr_count($tail, '^^__cart_subtotal^^');
        if (preg_match('/\pL/u', $head)) {
            // The colon and the space after the label stay.
            preg_match('/\s*:?\s*$/', $head, $m);
            $head = $labelled ? '' : lang('Shipping') . $m[0];
            $labelled = true;
        }
        $node['props']['text'] = $head . str_replace('^^__cart_subtotal^^', '^^__cart_shipping^^', $tail);
    }
    // Words inside written markup are not read.
    if (isset($node['props']['html']) && preg_match('/\pL/u', strip_tags((string)$node['props']['html']))) return false;
    if (isset($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) {
            if (!_pg_cart_shipping_relabel($child, $labelled, $amounts)) return false;
        }
        unset($child);
    }
    return !_pg_cart_node_prints($node, '__cart_subtotal');
}

// The starter's summary row, as a row of the table or list it stands in.
function _pg_cart_shipping_starter_row($kind)
{
    if ($kind !== 'tr') {
        $row = _pg_st_cart_sum_row(lang('Shipping'), '__cart_shipping');
        if ($kind === 'li') $row['props']['tag'] = 'li';
        return $row;
    }
    return _pg_st_el('tr', '', lang('Shipping'), array(
        _pg_st_text('td', '', lang('Label'), lang('Shipping')),
        _pg_st_value('td', 'text-end', lang('Shipping'), lang('Amount'), '__cart_shipping'),
    ));
}

// ── Tax / shipping disclaimer for the cart totals ────────────────────────
//
// The cart shows a subtotal, but on most sites neither tax nor shipping can
// be known until the visitor has entered an address. Legacy prints a short
// "will be calculated at checkout" line under the totals; without it the
// subtotal reads as the final price and the number jumps at checkout.
//
// The sentence names only what is genuinely still unknown:
//   • shipping — only when the cart holds a shippable item AND the site
//     charges shipping at all
//   • tax      — only when the site charges tax
// Neither applies (all-digital cart, tax-free site) → empty string, so the
// bound element collapses instead of printing a disclaimer about nothing.
//
// When the totals already show a tax amount before the checkout took it,
// "tax will be calculated at checkout" contradicts the row above it; the
// sentence then calls that figure an estimate instead. A tax the checkout
// took on the buyer's address is no longer spoken of. A stored shipping cost
// is said to be the chosen method's.
//
// @param bool $has_shippable_item Cart contains at least one shippable item
// @param bool $tax_shown          The totals show a tax amount
// @param bool $shipping_shown     The totals show a shipping cost
// @param mixed $include           The prices hold their tax: none is still to come
// @param bool $tax_estimated      The checkout has not taken the tax yet (pg_cart_tax_is_estimate())
// @return string                  Plain sentence (already lang()'d), or ''
function _pg_cart_tax_shipping_notice($has_shippable_item, $tax_shown = false, $shipping_shown = false, $include = 0, $tax_estimated = true)
{
    $tax_applies = $tax_estimated && !$include && (!defined('ECOMMERCE_TAX') || ECOMMERCE_TAX == true);
    $ship_applies = $has_shippable_item
                 && (!defined('ECOMMERCE_SHIPPING') || ECOMMERCE_SHIPPING == true);

    if ($shipping_shown) {
        if ($tax_applies && $tax_shown) return (string)lang('The tax shown is an estimate and the shipping shown is that of the chosen method; both are finalised at checkout.');
        if ($tax_applies)               return (string)lang('The shipping shown is that of the chosen method; tax and shipping are finalised at checkout.');
        return (string)lang('The shipping shown is that of the chosen method; it is finalised at checkout.');
    }
    if ($tax_applies && $tax_shown) {
        return $ship_applies
            ? (string)lang('The tax shown is an estimate; tax and shipping are finalised at checkout.')
            : (string)lang('The tax shown is an estimate; it is finalised at checkout.');
    }
    if ($tax_applies && $ship_applies) return (string)lang('Tax and shipping will be calculated at checkout.');
    if ($ship_applies)                 return (string)lang('Shipping will be calculated at checkout.');
    if ($tax_applies)                  return (string)lang('Tax will be calculated at checkout.');
    return '';
}

// ── Currency selector for the cart ───────────────────────────────────────
//
// Legacy builds this at get_shopping_cart.php:2992-3037 and posts it to the
// existing update_currency.php endpoint (which stores the choice in the
// session, the visitor row and the order). We reuse that endpoint rather than
// adding a second write path — currency is a site-wide visitor preference,
// not a cart-local one.
//
// Renders nothing unless ECOMMERCE_MULTICURRENCY is on AND there is more than
// one usable currency: a lone "TRY" dropdown is a control with no choice in
// it. Exchange rate 0 rows are excluded, same as legacy.
//
// Own <form> (posts to update_currency.php), so like the pending-offers block
// it must NOT be nested inside the cart-update form.
//
// @param string $send_to Same-host path to return to after switching
// @return string         HTML block, or '' when there is nothing to choose.
function _pg_cart_currency_selector($send_to)
{
    // On a site with markets the visitor picks a country, not a currency.
    if (function_exists('pg_markets_on') && pg_markets_on()) {
        return pg_market_country_form($send_to, 'cart');
    }

    $rows = pg_sw_currency_rows();
    if (count($rows) < 2) return '';

    $current = defined('VISITOR_CURRENCY_ID') ? (int)VISITOR_CURRENCY_ID : 0;
    $base    = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $sw_dir  = defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software';
    $token   = function_exists('get_token_field') ? get_token_field() : '';

    // onchange submit: a separate "apply" button for a two-item dropdown is
    // one click more than the choice is worth. Still inside a real <form>, so
    // it degrades to a normal submit when JS is off — hence the fallback
    // button, hidden from JS-capable browsers by the noscript-style class.
    $html = '<form class="pg-cart-currency" method="post" action="'
          . h($base . $sw_dir . '/update_currency.php') . '">'
          . $token
          . '<input type="hidden" name="send_to" value="' . h($send_to) . '">'
          . '<label class="form-label small mb-1" for="pgCartCurrency">'
          . h(lang('Currency')) . '</label>'
          . '<select class="form-select form-select-sm" id="pgCartCurrency" name="currency_id"'
          . ' onchange="this.form.submit()">';
    foreach ($rows as $c) {
        $label = pg_currency_label((string)$c['name']) . ' ('  . (string)$c['code'] . ')';
        $html .= '<option value="' . (int)$c['id'] . '"'
               . ((int)$c['id'] === $current ? ' selected' : '') . '>'
               . h($label) . '</option>';
    }
    $html .= '</select>'
           . '<noscript><button type="submit" class="btn btn-sm btn-outline-secondary mt-1">'
           . h(lang('Update')) . '</button></noscript>'
           . '</form>';
    return $html;
}

/**
 * The currencies a visitor can switch to, base currency first: none while
 * multi-currency is off; a currency with exchange rate 0 is left out, as on
 * the classic pages. The one query of the cart's picker and the checkout
 * widgets' pickers.
 *
 * @return array rows with id, name, code
 */
function pg_sw_currency_rows()
{
    // None with multi-currency off, or on a site with markets (the country
    // decides the currency there).
    if (!pg_currency_choice_shown()) return array();
    $rows = db_items(
        "SELECT id, name, code
         FROM currencies
         WHERE exchange_rate != '0'
         ORDER BY base DESC, name ASC"
    );
    return is_array($rows) ? $rows : array();
}

/**
 * Wire the currency picker of a widget whose tree sits inside the widget's
 * own form (Order Preview, Shipping Method, Order Form). A form cannot hold
 * another, so the `currency_id` select and the `currency_update` button
 * belong by their form attribute to the separate form
 * pg_sw_currency_form_html() prints after the widget. Without a choice of
 * currencies both controls are dropped.
 *
 * @param array $tree      the widget's tree
 * @param int   $widget_id
 * @param array $rows      pg_sw_currency_rows()
 * @param int   $current   the visitor's currency id
 */
function pg_sw_currency_picker(&$tree, $widget_id, $rows, $current)
{
    if (count((array)$rows) < 2) {
        _pg_member_drop_control($tree, 'currency_id');
        _pg_member_drop_control($tree, 'currency_update');
        return;
    }
    $form_id = 'pg-cur-w' . (int)$widget_id;
    $options = array();
    foreach ($rows as $c) $options[] = array((string)(int)$c['id'], pg_currency_label((string)$c['name']) . ' (' . (string)$c['code'] . ')');
    _pg_acct_select_options($tree, 'currency_id', $options, (string)(int)$current);
    _pg_member_edit_control($tree, 'currency_id', function (&$node) use ($form_id) {
        _pg_member_set_attr($node, 'form', $form_id);
        _pg_member_set_attr($node, 'onchange', 'this.form.submit()');
    });
    _pg_member_edit_control($tree, 'currency_update', function (&$node) use ($form_id) {
        _pg_member_set_attr($node, 'form', $form_id);
        _pg_member_set_attr($node, 'type', 'submit');
    });
}

/**
 * The form the picker's controls submit to update_currency.php, printed
 * after the widget's own form: the token and the way back only.
 *
 * @param int    $widget_id
 * @param array  $rows      pg_sw_currency_rows()
 * @param string $send_to   same-host path to return to
 * @return string '' without a choice of currencies
 */
function pg_sw_currency_form_html($widget_id, $rows, $send_to)
{
    if (count((array)$rows) < 2) return '';
    return '<form id="pg-cur-w' . (int)$widget_id . '" class="pg-currency-form" action="'
        . h(_pg_acct_software_path() . '/update_currency.php') . '" method="post">'
        . get_token_field()
        . '<input type="hidden" name="send_to" value="' . h((string)$send_to) . '">'
        . '</form>';
}

// ── Offline-payment toggle for the cart (STAFF ONLY) ─────────────────────
//
// Legacy renders this checkbox at get_shopping_cart.php:1601-1621 behind
// three conditions, all of which are preserved here:
//   1. ECOMMERCE_OFFLINE_PAYMENT is on
//   2. someone is logged in
//   3. that user is staff (role < 3) OR carries the `set_offline_payment` flag
//
// This is deliberately NOT a customer-facing control: it marks the order as
// payable offline (bank transfer / invoice), which for a visitor would be a
// way to check out without paying. It exists so an operator taking an order
// over the phone can flag it. Returning '' for everyone else means the
// designer's bound element collapses rather than rendering a live checkbox.
//
// @param int    $order_id     Current session order
// @param string $cart_form_id id of the cart-update <form> (HTML5 form attr)
// @param string $cart_label   Widget's cart label, used in the sentence
// @return string              Checkbox block, or '' when not permitted.
function _pg_cart_offline_payment_checkbox($order_id, $cart_form_id, $cart_label)
{
    if (!defined('ECOMMERCE_OFFLINE_PAYMENT') || ECOMMERCE_OFFLINE_PAYMENT != true) return '';
    if (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN) return '';

    $role = defined('USER_ROLE') ? (int)USER_ROLE : 99;
    $can  = ($role < 3);
    if (!$can && defined('USER_ID') && (int)USER_ID > 0) {
        $can = (int)db_value(
            "SELECT user_set_offline_payment FROM user WHERE user_id = '" . (int)USER_ID . "' LIMIT 1"
        ) === 1;
    }
    if (!$can) return '';

    $checked = ((int)$order_id > 0)
        && ((int)db_value("SELECT offline_payment_allowed FROM orders WHERE id = '" . (int)$order_id . "' LIMIT 1") === 1);

    $label = trim((string)$cart_label);
    if ($label === '') $label = (string)lang('Cart');

    $form_attr = ($cart_form_id !== '') ? ' form="' . h($cart_form_id) . '"' : '';

    return '<div class="form-check pg-cart-offline-payment">'
         . '<input class="form-check-input" type="checkbox" value="1"'
         . ' name="offline_payment_allowed" id="pgCartOfflinePayment"'
         . $form_attr . ($checked ? ' checked' : '') . '>'
         . '<label class="form-check-label small" for="pgCartOfflinePayment">'
         . h(lang(array(
               'string' => 'Allow offline payment option for this {var:1} (and click update to apply).',
               'vars'   => $label,
           )))
         . '</label>'
         . '</div>';
}

// ── Pending offers section — "gift with purchase" the visitor must CLAIM ──
//
// A pending offer is an offer whose action is `add product`: the cart already
// qualifies, but the bonus product only lands in the basket when the visitor
// presses "Ekle". Legacy renders this as the "Special Offers" fieldset at the
// top of /sepet (get_shopping_cart.php:132-295). The system widget had no
// equivalent at all — a campaign gift simply could not be claimed, which is
// why this is the highest-impact gap in the parity list.
//
// Field names are copied verbatim from the legacy template because
// add_pending_offers() (functions.php) parses them with substr/explode:
//   pending_offers                                        hidden, 'true'
//   add_pending_offer_<offer_id>_<action_id>              submit
//   pending_offer_<offer_id>_<action_id>_ship_to          select (shippable only)
//   pending_offer_<offer_id>_<action_id>_add_name         text   (shippable only)
//
// The recipient controls only appear when the bonus product is shippable AND
// the site is in multi-recipient mode — same three-way gate as legacy.
//
// @param array  $pending_offers apply_offers_to_cart()['pending_offers']
// @param string $post_url       endpoint the form posts to (cart_action.php)
// @param string $send_to        same-host return path for the redirect
// @return string                HTML block; '' when nothing is claimable.
function _pg_render_pending_offers($pending_offers, $post_url, $send_to)
{
    if (!is_array($pending_offers) || empty($pending_offers)) return '';

    // Multi-recipient gate — identical to legacy's condition. When shipping is
    // off, or the site only ever ships to one address, there is nothing to ask.
    $recipient_mode_multi = (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING == true)
                          && (!defined('ECOMMERCE_RECIPIENT_MODE') || ECOMMERCE_RECIPIENT_MODE !== 'single recipient');

    $rows = '';
    foreach ($pending_offers as $offer) {
        if (!is_array($offer) || empty($offer['offer_actions'])) continue;
        $offer_id = (int)$offer['id'];

        // When an offer adds MORE than one product the description alone is
        // ambiguous ("Buy 2 get a gift" — which gift?), so legacy appends the
        // action name. Same query, same rule.
        $multi_action = (int)db_value(
            "SELECT COUNT(offers_offer_actions_xref.offer_action_id)
             FROM offers_offer_actions_xref
             LEFT JOIN offer_actions ON offers_offer_actions_xref.offer_action_id = offer_actions.id
             WHERE offers_offer_actions_xref.offer_id = '" . $offer_id . "'
               AND offer_actions.type = 'add product'"
        ) > 1;

        foreach ($offer['offer_actions'] as $action) {
            if (!is_array($action)) continue;
            $action_id = (int)$action['id'];
            $field_base = 'pending_offer_' . $offer_id . '_' . $action_id;

            $label = pg_offer_public_label($offer);
            if ($multi_action && !empty($action['name'])) {
                $label .= ' (' . (string)$action['name'] . ')';
            }

            // ── Recipient picker ──────────────────────────────────────────
            $recipient_html = '';
            $shippable = !empty($action['add_product_shippable']);
            // When the cart already says where the gift belongs - the recipient
            // paying for what earned it - the visitor is told, not asked.
            $decided_ship_to_id = 0;
            if ($shippable && $recipient_mode_multi && function_exists('get_ship_to_id_for_offer_gift')) {
                $decided_ship_to_id = get_ship_to_id_for_offer_gift(
                    $offer_id,
                    (!empty($action['allowed_recipients']) && is_array($action['allowed_recipients'])) ? $action['allowed_recipients'] : array());
            }
            if ($decided_ship_to_id) {
                $decided_name = (string) db_value("SELECT ship_to_name FROM ship_tos WHERE id = '" . (int) $decided_ship_to_id . "' LIMIT 1");
                if ($decided_name !== '') {
                    $recipient_html = pg_cart_pending_offer_recipient_html($field_base, $decided_name, array(), false);
                }
            } elseif ($shippable && $recipient_mode_multi) {
                $options = array('' => '');
                if (!empty($action['allowed_recipients']) && is_array($action['allowed_recipients'])) {
                    // Offer restricted to specific ship_tos — only those names.
                    foreach ($action['allowed_recipients'] as $ship_to_id) {
                        $name = (string)db_value(
                            "SELECT ship_to_name FROM ship_tos WHERE id = '" . (int)$ship_to_id . "' LIMIT 1"
                        );
                        if ($name !== '') $options[$name] = $name;
                    }
                    $allow_new_name = false;
                } else {
                    // Any recipient — offer 'myself' plus every name already in
                    // the session, and let the visitor type a new one.
                    if (function_exists('initialize_recipients')) initialize_recipients();
                    // Key is the option value here, and the value is what the
                    // cart stores as the recipient name; the English word would
                    // open a second recipient beside the buyer's own.
                    $options[lang('myself')] = lang('myself');
                    if (!empty($_SESSION['ecommerce']['recipients']) && is_array($_SESSION['ecommerce']['recipients'])) {
                        foreach ($_SESSION['ecommerce']['recipients'] as $recipient) {
                            $options[(string)$recipient] = (string)$recipient;
                        }
                    }
                    $allow_new_name = true;
                }

                $recipient_html = pg_cart_pending_offer_recipient_html($field_base, '', $options, $allow_new_name);
            }

            $rows .= pg_cart_pending_offer_row_html($offer_id, $action_id, $label, $recipient_html);
        }
    }

    if ($rows === '') return '';

    return pg_cart_pending_offers_html($rows, $post_url, $send_to, function_exists('get_token_field') ? get_token_field() : '');
}

/**
 * The applied offers box of the cart: one line per offer the visitor can
 * see, '' when there is none. Pure; the canvas twin is
 * _sdCartAppliedOffersHtml() in style_designer.src.js.
 *
 * @param array $labels the offers' public labels, in the order shown
 * @return string
 */
function pg_cart_applied_offers_html($labels)
{
    $items = '';
    foreach ((array)$labels as $label) {
        $items .= '<li>' . h((string)$label) . '</li>';
    }
    if ($items === '') return '';

    return '<div class="pg-cart-applied-offers alert alert-success py-2 px-3 mb-2">'
         . '<div class="fw-semibold small mb-1"><i class="bi bi-tag-fill me-1"></i>'
         . h((count($labels) > 1) ? lang('Applied Offers') : lang('Applied Offer')) . '</div>'
         . '<ul class="mb-0 ps-3 small">' . $items . '</ul></div>';
}

/**
 * Where a campaign gift goes: the recipient the cart already decided
 * ($decided_name), else a picker of $options (value => text) and, with
 * $allow_new_name, a field for a new name. Pure; canvas twin
 * _sdCartPendingRecipientHtml().
 *
 * @param string $field_base     pending_offer_<offer id>_<action id>
 * @param string $decided_name   the decided recipient's name, '' for none
 * @param array  $options        the picker's options, value => text
 * @param bool   $allow_new_name whether a new name may be typed
 * @return string
 */
function pg_cart_pending_offer_recipient_html($field_base, $decided_name, $options, $allow_new_name)
{
    if ((string)$decided_name !== '') {
        return '<span class="small text-body-secondary">' . h(lang('Ship to')) . ' <span class="fw-semibold">' . h($decided_name) . '</span></span>';
    }

    $html = '<label class="form-label small mb-1" for="' . h($field_base) . '_ship_to">'
          . h(lang('Ship to')) . '</label>'
          . '<select class="form-select form-select-sm" id="' . h($field_base) . '_ship_to"'
          . ' name="' . h($field_base) . '_ship_to">';
    foreach ((array)$options as $value => $text) {
        $html .= '<option value="' . h($value) . '">' . h($text) . '</option>';
    }
    $html .= '</select>';
    if ($allow_new_name) {
        // A placeholder rather than a default value: a value would be
        // submitted as a name when the visitor never touched the field.
        $html .= '<input type="text" class="form-control form-control-sm mt-1"'
               . ' name="' . h($field_base) . '_add_name" maxlength="50"'
               . ' placeholder="' . h(lang('or add name')) . '">';
    }

    return $html;
}

/**
 * One campaign gift row: its label, where it goes, its Add button. Pure;
 * canvas twin _sdCartPendingRowHtml().
 *
 * @param int    $offer_id
 * @param int    $action_id
 * @param string $label          the offer's description (and action name)
 * @param string $recipient_html pg_cart_pending_offer_recipient_html(), or ''
 * @return string
 */
function pg_cart_pending_offer_row_html($offer_id, $action_id, $label, $recipient_html)
{
    return '<div class="pg-cart-pending-offer d-flex flex-wrap align-items-end gap-2 py-2 border-bottom">'
         . '<div class="flex-grow-1 min-width-0">'
         .   '<span class="fw-semibold">' . h($label) . '</span>'
         . '</div>'
         . ($recipient_html !== '' ? '<div class="pg-cart-pending-offer-recipient">' . $recipient_html . '</div>' : '')
         . '<div>'
         .   '<button type="submit" class="btn btn-primary btn-sm"'
         .          ' name="add_pending_offer_' . (int)$offer_id . '_' . (int)$action_id . '" value="1">'
         .     h(lang('Add')) . '</button>'
         . '</div>'
         . '</div>';
}

/**
 * The campaign gifts box around its rows: its own form posting to the cart
 * action. Pure; canvas twin _sdCartPendingOffersHtml().
 *
 * @param string $rows     pg_cart_pending_offer_row_html() rows, joined
 * @param string $post_url the cart action address
 * @param string $send_to  where the visitor comes back to
 * @param string $token    the CSRF field (get_token_field()), '' on the canvas
 * @return string
 */
function pg_cart_pending_offers_html($rows, $post_url, $send_to, $token)
{
    return '<form class="pg-cart-pending-offers card card-body mb-3" method="post" action="' . h($post_url) . '">'
         . $token
         . '<input type="hidden" name="pending_offers" value="true">'
         . '<input type="hidden" name="send_to" value="' . h($send_to) . '">'
         . '<div class="fw-semibold mb-2"><i class="bi bi-gift me-1"></i>' . h(lang('Special Offers')) . '</div>'
         . $rows
         . '</form>';
}

/**
 * Quick add box — pick one of a chosen product group's items and drop it in
 * the cart without leaving the basket. Legacy: get_shopping_cart.php:313-500
 * plus the POST branch in shopping_cart.php:42-185.
 *
 * Own <form> (posts quick_add=1 to cart_action.php), so it must not sit
 * inside the cart-update form — nested forms are dropped by the parser and
 * "Add" would submit the wrong one.
 *
 * Legacy showed / hid the quantity, amount and recipient rows with a
 * per-product JS array. Here every product carries its own fields in a
 * data attribute and one small inline script (no jQuery, no globals) shows
 * the rows the selected product needs. When only one kind of product is in
 * the group, the rows that can never apply are not rendered at all.
 *
 * Returns '' when the group is unset, disabled, empty, or holds nothing the
 * visitor can actually buy right now — no empty box with a dead button.
 */
function _pg_render_quick_add($group_id, $label, $post_url, $send_to)
{
    $group_id = (int)$group_id;
    if ($group_id <= 0) return '';
    if (!db_value("SELECT enabled FROM product_groups WHERE id = '" . e($group_id) . "'")) return '';

    $rows = db_items(
        "SELECT products.id, products.name, products.short_description, products.price,
                products.shippable, products.selection_type, products.default_quantity,
                products.inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, products.backorder,
                products.out_of_stock_message
         FROM products_groups_xref
         LEFT JOIN products ON products.id = products_groups_xref.product
         WHERE products_groups_xref.product_group = '" . e($group_id) . "'
           AND products.enabled = '1'
         ORDER BY products_groups_xref.sort_order, products.name");
    if (!is_array($rows) || empty($rows)) return '';

    $discounted = function_exists('get_discounted_product_prices') ? get_discounted_product_prices() : array();
    pg_market_prices_read($rows);
    $multi_recipient = (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING == true)
                    && (defined('ECOMMERCE_RECIPIENT_MODE') && ECOMMERCE_RECIPIENT_MODE == 'multi-recipient');

    $options   = '';
    $any       = false;
    $needs_qty = false;
    $needs_amt = false;
    $needs_to  = false;

    foreach ($rows as $r) {
        $id             = (int)$r['id'];
        $selection_type = (string)$r['selection_type'];
        $in_stock       = (($r['inventory'] == 0) || ($r['inventory_quantity'] > 0) || ($r['backorder'] == 1));
        $recipient      = ($multi_recipient && $r['shippable'] == 1) ? 1 : 0;

        if ($in_stock) {
            $any = true;
            if ($selection_type == 'quantity') $needs_qty = true;
            if ($selection_type == 'donation') $needs_amt = true;
            if ($recipient)                    $needs_to  = true;
        }

        // Label: name - description (price), plus the out-of-stock line when
        // there is one. Same composition legacy used.
        $text = pg_product_pair_name($r['name'], $r['short_description']);
        if ($selection_type != 'donation' && function_exists('prepare_price_for_output')) {
            $has_disc = isset($discounted[$id]);
            $text .= ' (' . pg_product_price_output($id, $r['price'], $has_disc, $has_disc ? $discounted[$id] : '', 'plain_text') . ')';
        }
        if (($r['inventory'] == 1) && ($r['inventory_quantity'] == 0)
            && ((string)$r['out_of_stock_message'] !== '') && ((string)$r['out_of_stock_message'] !== '<p></p>')) {
            $oos = trim(function_exists('convert_html_to_text') ? convert_html_to_text($r['out_of_stock_message']) : strip_tags($r['out_of_stock_message']));
            if (mb_strlen($oos) > 50) $oos = mb_substr($oos, 0, 50) . '...';
            $text .= ' - ' . $oos;
        }

        // prepare_price_for_output() returns the currency symbol as an HTML
        // entity (&#8378;) and the short description may carry entities of
        // its own. Decode first, escape once — otherwise the option reads
        // "&#8378;299.95" literally.
        $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');

        $options .= pg_cart_quick_add_option_html($id, $text, $selection_type, $recipient, (int)$r['default_quantity'], $in_stock);
    }
    if (!$any) return '';

    // Recipient picker: "myself" plus whoever is already on the order, and a
    // free-text field for a new name — the same three-way choice legacy gave.
    $recipients = null;
    if ($needs_to) {
        if (function_exists('initialize_recipients')) initialize_recipients();
        $recipients = array();
        if (!empty($_SESSION['ecommerce']['recipients']) && is_array($_SESSION['ecommerce']['recipients'])) {
            foreach ($_SESSION['ecommerce']['recipients'] as $recipient) {
                $recipients[] = (string)$recipient;
            }
        }
    }

    return pg_cart_quick_add_html($label, $options, $needs_qty, $needs_amt, $recipients,
            defined('VISITOR_CURRENCY_SYMBOL') ? html_entity_decode(VISITOR_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8') : '',
            $post_url, $send_to, function_exists('get_token_field') ? get_token_field() : '')
      . '<script>(function(){'
      .   'var f=document.currentScript.previousElementSibling;if(!f)return;'
      .   'var s=f.querySelector("#pg-qa-product");if(!s)return;'
      .   'function show(sel,on){var e=f.querySelector(sel);if(e)e.style.display=on?"":"none";}'
      .   'function sync(){var o=s.options[s.selectedIndex],q=f.querySelector("#pg-qa-qty");'
      .     'var qty=o&&o.dataset.qty==="1",amt=o&&o.dataset.amount==="1",rec=o&&o.dataset.recipient==="1";'
      .     'show(".pg-qa-qty",qty);show(".pg-qa-amount",amt);show(".pg-qa-ship-to",rec);'
      .     'if(qty&&q&&o.dataset.defaultQty&&o.dataset.defaultQty!=="0")q.value=o.dataset.defaultQty;}'
      .   's.addEventListener("change",sync);sync();'
      . '})();</script>';
}

/**
 * One product of the quick add picker. $text is the plain label (name,
 * description, price); the data attributes tell the box's script which rows
 * the product needs. Pure; canvas twin _sdCartQuickAddOptionHtml().
 *
 * @param int    $id
 * @param string $text           the label, plain text
 * @param string $selection_type products.selection_type
 * @param int    $recipient      1 when the product asks where it goes
 * @param int    $default_qty    products.default_quantity
 * @param bool   $in_stock       false: drawn, but cannot be picked
 * @return string
 */
function pg_cart_quick_add_option_html($id, $text, $selection_type, $recipient, $default_qty, $in_stock)
{
    return '<option value="' . (int)$id . '"'
         . ' data-qty="' . (($selection_type == 'quantity') ? '1' : '0') . '"'
         . ' data-amount="' . (($selection_type == 'donation') ? '1' : '0') . '"'
         . ' data-recipient="' . ($recipient ? 1 : 0) . '"'
         . ' data-default-qty="' . (int)$default_qty . '"'
         . ($in_stock ? '' : ' disabled')
         . '>' . h($text) . '</option>';
}

/**
 * The quick add box: its own form posting to the cart action, the product
 * picker, the rows a product may need (quantity, amount, recipient; hidden
 * until a product asks for them) and the Add button. Pure; canvas twin
 * _sdCartQuickAddHtml().
 *
 * @param string     $label      the box's heading, '' for none
 * @param string     $options    pg_cart_quick_add_option_html() options, joined
 * @param bool       $needs_qty  a product may ask for a quantity
 * @param bool       $needs_amt  a product may ask for an amount (donation)
 * @param array|null $recipients the names already on the order; null: no recipient row
 * @param string     $symbol     the visitor's currency symbol as text
 * @param string     $post_url   the cart action address
 * @param string     $send_to    where the visitor comes back to
 * @param string     $token      the CSRF field (get_token_field()), '' on the canvas
 * @return string
 */
function pg_cart_quick_add_html($label, $options, $needs_qty, $needs_amt, $recipients, $symbol, $post_url, $send_to, $token)
{
    $ship_to_html = '';
    if (is_array($recipients)) {
        $opts = '<option value=""></option><option value="' . h(lang('myself')) . '">' . h(lang('myself')) . '</option>';
        foreach ($recipients as $recipient) {
            $opts .= '<option value="' . h((string)$recipient) . '">' . h((string)$recipient) . '</option>';
        }
        $ship_to_html =
            '<div class="col-12 col-sm-4 pg-qa-row pg-qa-ship-to" style="display:none">'
          .   '<label class="form-label small mb-1" for="pg-qa-ship-to">' . h(lang('Ship to')) . '</label>'
          .   '<select class="form-select form-select-sm" id="pg-qa-ship-to" name="quick_add_ship_to">' . $opts . '</select>'
          .   '<input type="text" class="form-control form-control-sm mt-1" name="quick_add_add_name" maxlength="50" placeholder="' . h(lang('or add name')) . '">'
          . '</div>';
    }

    $qty_html = $needs_qty
        ? '<div class="col-6 col-sm-3 pg-qa-row pg-qa-qty" style="display:none">'
        .    '<label class="form-label small mb-1" for="pg-qa-qty">' . h(lang('Quantity')) . '</label>'
        .    '<input type="text" inputmode="numeric" class="form-control form-control-sm" id="pg-qa-qty" name="quick_add_quantity" value="1" size="4">'
        .  '</div>'
        : '';

    $amount_html = $needs_amt
        ? '<div class="col-6 col-sm-3 pg-qa-row pg-qa-amount" style="display:none">'
        .    '<label class="form-label small mb-1" for="pg-qa-amount">' . h(lang('Amount')) . '</label>'
        .    '<div class="input-group input-group-sm">'
        .      '<span class="input-group-text">' . $symbol . '</span>'
        .      '<input type="text" inputmode="decimal" class="form-control" id="pg-qa-amount" name="quick_add_amount" size="6">'
        .    '</div>'
        .  '</div>'
        : '';

    return
        '<form class="pg-cart-quick-add card card-body mb-3" method="post" action="' . h($post_url) . '">'
      .   $token
      .   '<input type="hidden" name="quick_add" value="1">'
      .   '<input type="hidden" name="send_to" value="' . h($send_to) . '">'
      .   ($label !== '' ? '<div class="fw-semibold mb-2"><i class="bi bi-lightning-charge me-1"></i>' . h($label) . '</div>' : '')
      .   '<div class="row g-2 align-items-end">'
      .     '<div class="col-12 col-sm">'
      .       '<label class="form-label small mb-1 visually-hidden" for="pg-qa-product">' . h(lang('Product')) . '</label>'
      .       '<select class="form-select form-select-sm" id="pg-qa-product" name="quick_add_product_id">'
      .         '<option value=""></option>' . $options
      .       '</select>'
      .     '</div>'
      .     $qty_html . $amount_html . $ship_to_html
      .     '<div class="col-auto"><button type="submit" class="btn btn-primary btn-sm">' . h(lang('Add')) . '</button></div>'
      .   '</div>'
      . '</form>';
}

// ── Inline JS: remove-from-cart click handler (universal action binding) ──
// When the designer wires `_bindings.action='remove_from_cart'` on a non-<a>
// element (button, span, div), the action-binding walker stamps
// `data-pg-remove-href="^^__item_remove_url^^"` on it. The per-row token
// substitution swaps in the real URL, then this delegated click handler
// navigates the page to that URL on click. For real <a> elements the
// walker sets href directly and this handler is a no-op (anchor handles
// its own navigation).
function _pg_remove_from_cart_inline_js()
{
    if (defined('PG_REMOVE_FROM_CART_JS_EMITTED')) return '';
    define('PG_REMOVE_FROM_CART_JS_EMITTED', true);
    return <<<'HTML'
<script>
(function(){
    if (window.__pgRemoveFromCart) return; window.__pgRemoveFromCart = 1;
    document.addEventListener('click', function(e){
        var t = e.target && e.target.closest && e.target.closest('[data-pg-remove-href]');
        if (!t) return;
        var url = t.getAttribute('data-pg-remove-href');
        if (!url || url === '#') return;
        e.preventDefault();
        window.location.href = url;
    });
})();
</script>
HTML;
}

// ── Inline JS: relocate any .modal inside the EO form out to <body> ─────
// Bootstrap modals nested inside a <form> can leave a stuck backdrop after
// dismiss (the `body.modal-open` class lifts but the `.modal-backdrop`
// element isn't always cleaned because the modal's own dismiss handler
// races with the form's click capture). Moving the modal to be a direct
// child of <body> sidesteps this entirely — Bootstrap's own examples all
// place modals at the body level.
//
// We do this at DOM-ready instead of at render time so the designer's tree
// stays clean (the modal node is just a normal child of the EO root and the
// tree editor sees it as one of the children). The relocation preserves the
// modal's id + every data-bs-target reference because we move the actual
// DOM node — references resolve by id, location doesn't matter.
//
// Idempotent via window.__pgEoModalReloc; runs once per page even with
// multiple EO widgets.
function _pg_eo_modal_relocate_inline_js()
{
    if (defined('PG_EO_MODAL_RELOC_JS_EMITTED')) return '';
    define('PG_EO_MODAL_RELOC_JS_EMITTED', true);
    return <<<'HTML'
<script>
(function(){
    if (window.__pgEoModalReloc) return; window.__pgEoModalReloc = 1;
    function relocate(){
        var forms = document.querySelectorAll('[data-pg-eo-form]');
        for (var i = 0; i < forms.length; i++) {
            var modals = forms[i].querySelectorAll('.modal');
            for (var j = 0; j < modals.length; j++) {
                var m = modals[j];
                // Skip if already a child of body (defensive — double-call safety).
                if (m.parentNode === document.body) continue;
                document.body.appendChild(m);
            }
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', relocate);
    } else {
        relocate();
    }
})();
</script>
HTML;
}

// ── Inline JS: qty stepper buttons (cart + express_order + any designer-placed) ──
// Wires `[data-pg-qty-action="inc"|"dec"]` buttons to the nearest qty <input>
// (either inside the SAME .input-group / .pg-qty-stepper wrapper, or via
// `data-pg-qty-target="<input-id>"` when the designer placed +/- buttons far
// from the input). The handler:
//   1. Respects min / max / step on the input (default step=1; a text box is
//      a whole count: never below 0, "1.250" and "1,250" both read as 1250).
//      The arrow keys step a quantity's text box, as a number box does itself
//   2. Dispatches a synthetic `input` + `change` event so framework listeners
//      (and the legacy submit-update flow's dirty-state tracking) see the bump
//   3. Idempotent: re-running registers ONCE per page via window.__pgQtyStep
//
// The script is intentionally tiny and dependency-free — emitted once per page
// regardless of how many widgets (cart, express_order, custom) use steppers.
function _pg_qty_stepper_inline_js()
{
    if (defined('PG_QTY_STEPPER_JS_EMITTED')) return '';
    define('PG_QTY_STEPPER_JS_EMITTED', true);
    return <<<'HTML'
<script>
(function(){
    if (window.__pgQtyStep) return; window.__pgQtyStep = 1;
    function findInput(btn){
        // Explicit target wins — designer can wire +/- buttons to an input
        // anywhere on the page by setting data-pg-qty-target="some-input-id".
        var explicit = btn.getAttribute('data-pg-qty-target');
        if (explicit) { var el = document.getElementById(explicit); if (el) return el; }
        // Otherwise: walk up to the nearest grouping element and find the
        // first number/text input inside it. .pg-qty-stepper is our hint;
        // .input-group is the Bootstrap default. Either works.
        var wrap = btn.closest('.pg-qty-stepper, .input-group') || btn.parentNode;
        if (!wrap) return null;
        return wrap.querySelector('input[type="number"], input[type="text"], input[name^="quantity"], input[name^="quantities"]');
    }
    function step(input, dir){
        if (!input || input.disabled || input.readOnly) return;
        var text = input.type !== 'number';
        var held = String(input.value).trim();
        // A count grouped by thousands loses its marks.
        if (text && /^\d{1,3}(?:[.,\s]\d{3})+$/.test(held)) held = held.replace(/\D/g, '');
        var cur  = parseFloat(held); if (isNaN(cur)) cur = 0;
        var stp  = parseFloat(input.step);  if (isNaN(stp) || stp <= 0) stp = 1;
        var min  = parseFloat(input.min);   if (isNaN(min) && text) min = 0;
        var max  = parseFloat(input.max);
        var next = cur + (dir * stp);
        if (!isNaN(min) && next < min) next = min;
        if (!isNaN(max) && next > max) next = max;
        // Preserve integer formatting when step is integer (avoids "1.0").
        var asStr = (Math.floor(stp) === stp) ? String(Math.round(next)) : String(next);
        if (input.value === asStr) return;
        input.value = asStr;
        // Fire input + change so listeners (frameworks, analytics, dirty
        // trackers) react — addEventListener('input') is the canonical hook.
        try { input.dispatchEvent(new Event('input',  { bubbles: true })); } catch(e){}
        try { input.dispatchEvent(new Event('change', { bubbles: true })); } catch(e){}
    }
    document.addEventListener('click', function(e){
        var btn = e.target && e.target.closest && e.target.closest('[data-pg-qty-action]');
        if (!btn) return;
        var action = btn.getAttribute('data-pg-qty-action');
        if (action !== 'inc' && action !== 'dec') return;
        e.preventDefault();
        var input = findInput(btn);
        if (input) step(input, action === 'inc' ? 1 : -1);
    });
    document.addEventListener('keydown', function(e){
        if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
        var box = e.target;
        // The cart, the express order, the product page, the order form's rows, an event's kinds.
        if (!box || box.type !== 'text' || !/^(?:quantity|quantity\[\d+\]|quantities\[\d+\]|product_\d+|ticket_quantity\[\d+\])$/.test(box.name || '')) return;
        e.preventDefault();
        step(box, e.key === 'ArrowUp' ? 1 : -1);
    });
})();
</script>
HTML;
}

// ============================================================================
// cart_link — the way to the cart, placed wherever the design wants it
// ============================================================================
// A header (beside the login region), a footer, a product page: one link to
// the visitor's cart, carrying how many products are in it. The count and
// the subtotal are read on every request, so after an add the next page
// already says so.
//
// Tokens: ^^__cart_url^^ (the cart page; the link drops when the site has
// none), ^^__cart_count^^ (the quantity in the cart), ^^__cart_count_label^^
// ("3 products"), ^^__cart_subtotal^^ (price × quantity, in the visitor's
// currency). Flags: cart_has_items, cart_is_empty.
// Config: cart_page_id — 0 picks the cart the visitor last saw, else the
// site's cart page (pg_sw_cart_url()).

/**
 * Address of the visitor's cart page, '' when the site has none.
 *
 * The chosen page first; then the cart (or express order) page this visitor
 * last saw, as the legacy cart region does; then the site's own.
 */
function pg_sw_cart_url($page_id = 0)
{
    $page_id = (int)$page_id;
    if ($page_id > 0) {
        $url = _pg_member_page_url($page_id);
        if ($url !== '') return $url;
    }
    foreach (array('shopping_cart_page_id', 'express_order_page_id') as $key) {
        $seen = isset($_SESSION['ecommerce'][$key]) ? (int)$_SESSION['ecommerce'][$key] : 0;
        if ($seen > 0) {
            $url = _pg_member_page_url($seen);
            if ($url !== '') return $url;
        }
    }
    if (function_exists('get_page_type_url')) {
        foreach (array('shopping cart', 'express order') as $type) {
            $url = get_page_type_url($type);
            if ($url) return (string)$url;
        }
    }
    return '';
}

function _render_system_widget_cart_link($tree_json, $widget_id, $cfg = array(), $mode = 'preview')
{
    static $placement = 0;
    if ($tree_json === '' || $tree_json === null) return '';
    if (!is_array($cfg)) $cfg = array();
    if (!defined('ECOMMERCE') || ECOMMERCE !== true) return '';
    $tree = json_decode($tree_json, true);
    if (!is_array($tree)) return '';

    // A page drawn for the search index or the SEO score belongs to no
    // visitor's cart.
    $background = (function_exists('pg_seo_rendering') && pg_seo_rendering())
               || (defined('UPDATE_SEARCH_INDEX') && UPDATE_SEARCH_INDEX === true);
    $order_id = (!$background && isset($_SESSION['ecommerce']['order_id'])) ? (int)$_SESSION['ecommerce']['order_id'] : 0;

    // A cart in a market keeps its lines in the market's currency: its
    // subtotal and its mini cart print as they are, as the cart widget's do
    // (pg_market_cart_drawn()), never converted a second time. The cart
    // follows the visitor's market first, as those widgets have it do: this
    // link may be the first thing drawn after the country was changed.
    if ($order_id > 0) {
        pg_market_cart_sync();
    }
    // An account's cart shown before the sign-in (cart_held.php).
    $held_id = ($background || ($order_id > 0)) ? 0 : pg_cart_held_in_header();
    $order_id = ($held_id > 0) ? $held_id : $order_id;
    $display = pg_order_display_begin($order_id);

    $count     = 0;
    $sub_cents = 0;
    if ($order_id > 0) {
        $row = db_item("SELECT SUM(quantity) AS qty, SUM(price * quantity) AS subtotal
                        FROM order_items WHERE order_id = '" . $order_id . "'" . pg_order_item_active_sql());
        if (is_array($row)) {
            $count     = (int)$row['qty'];
            $sub_cents = (int)round((float)$row['subtotal']);
        }
    }

    // The symbol may be an HTML entity (prepare_price_for_output()); it is
    // written as it is, never escaped a second time.
    $symbol = (!empty($cfg['currency']) && is_string($cfg['currency']))
        ? $cfg['currency'] : (defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : '');

    $links = array(
        '__cart_url' => pg_sw_cart_url(isset($cfg['cart_page_id']) ? $cfg['cart_page_id'] : 0),
    );
    $values = array(
        '__cart_count'       => (string)$count,
        '__cart_count_label' => h(lang(array('string' => '{var:1} product{suffix:1}', 'vars' => array($count), 'suffix' => array($count === 1 ? '' : 's')))),
        '__cart_subtotal'    => pg_visitor_money($sub_cents / 100, $symbol),
    );

    _eo_apply_visibility_bindings($tree, array(
        'cart_has_items' => ($count > 0),
        'cart_is_empty'  => ($count <= 0),
    ));
    _pg_member_drop_empty_links($tree, $links);
    pg_cf_link_labels($tree);
    // Stamped with a form name nothing posts to, as the login region is. An
    // unnamed Messages block prints (and uses up) every alert waiting for the
    // page, and the cart link sits in the account bar above the content: the
    // sign-in page's "wrong password", or a contact form's errors, would show
    // up there and never reach the form they belong to.
    _pg_inject_messages_node($tree, 'cart_link');

    $split    = _split_widget_tree($tree);
    $rendered = str_replace('<!--pg-loop-slot-->', '', trim(_render_tree_node($split['static_tree'], 0, 0)));
    // A mini cart: the lines of a cart list (widgets_lists_cart.php), read
    // only when the tree drew one.
    if (pg_sw_list_wanted('cart')) {
        $lines = pg_sw_list_cart_read($order_id, function ($cents) use ($symbol) {
            return pg_visitor_money((int)$cents / 100, $symbol);
        });
        pg_sw_list_publish('cart', pg_sw_list_cart_rows(($held_id > 0) ? pg_cart_held_list_items($lines) : $lines));
    }
    pg_order_display_end($display);
    // A header and an offcanvas menu may both carry it.
    $rendered = pg_sw_uniquify_row_ids($rendered, (int)$widget_id, ++$placement);

    $tokens = $values;
    foreach ($links as $k => $v) $tokens[$k] = h($v);
    // The key the cart list reads: the whole cart.
    $tokens['__ship_to_key'] = '0';
    return _pg_member_apply_tokens($rendered, $tokens);
}
