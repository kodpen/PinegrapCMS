<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: The express order widget (_eo_*) and the order view widget helpers.
//
// Loaded by functions.php through require_once, never on its own. The
// functions were moved here from functions.php as they were; PG_FUNCTIONS_DIR
// is the software directory (what dirname(__FILE__) was in functions.php),
// see the note at the top of functions.php.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The api.php address the express order page's scripts post to (installment
 * plans, live tax, shipping methods). On a page drawn in another site
 * language it carries pg_lang, as the jQuery requests of a translated page do
 * (frontend.src.js): those scripts use fetch(), which adds nothing, and
 * without it api.php answers shipping method names and messages in the
 * source language.
 *
 * @param string|null $base_path      the site path; null reads OUTPUT_PATH
 * @param string|null $software_dir   null reads OUTPUT_SOFTWARE_DIRECTORY
 * @param string|null $language       the page's language code, '' in the
 *                                    source language; null reads the page's
 * @return string
 */
function pg_express_order_api_url($base_path = null, $software_dir = null, $language = null)
{
    if ($base_path === null) {
        $base_path = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    }
    if ($software_dir === null) {
        $software_dir = defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software';
    }
    if ($language === null) {
        $language = (function_exists('pg_tr_active') && pg_tr_active()) ? (string) pg_tr_language() : '';
    }

    $url = $base_path . $software_dir . '/api.php';
    $language = (string) $language;

    return ($language !== '') ? $url . '?pg_lang=' . rawurlencode($language) : $url;
}

/**
 * Whether the quantity boxes sent with "Complete Order" differ from the cart:
 * a new quantity, 0, or a box that holds no whole number. express_order.php
 * writes quantities only on an update, so such a submit is taken as one and
 * the page comes back with the new total instead of placing the order with
 * the quantities the visitor changed. A box the update leaves alone (a list,
 * a line no longer in the cart) changes nothing here either. Pure.
 *
 * @param array      $order_items  the cart's lines: id, quantity, added_by_offer
 * @param mixed      $posted       $_POST['quantity'], item id => value
 * @param array|null $separators   pg_number_separators(); null reads the site's
 * @return bool
 */
function pg_express_order_quantities_changed($order_items, $posted, $separators = null)
{
    if (!is_array($posted)) {
        return false;
    }

    foreach ((array) $order_items as $item) {
        $id = (string) ($item['id'] ?? '');

        if (($id === '') || !isset($posted[$id]) || !is_string($posted[$id])) {
            continue;
        }

        $quantity = pg_cart_posted_quantity($posted[$id], $separators);

        // A gift line keeps its offer's quantity: a figure posted for it
        // changes nothing (0 removes it, which is a change).
        if (!pg_cart_line_takes_posted_quantity($quantity, $item['added_by_offer'] ?? 0)) {
            continue;
        }

        if (($quantity === null) || ($quantity !== (int) $item['quantity'])) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the offer code box came back as the page drew it: it says nothing
 * then, whatever the order holds by now. A code taken in another tab, or one
 * a design's own box does not show, is not taken off by an empty box nobody
 * emptied. A page that does not say what it drew (the classic one) is read as
 * before. Pure.
 *
 * @param mixed $posted $_POST['special_offer_code'], null when not sent
 * @param mixed $drawn  $_POST['special_offer_code_drawn']: the code of the
 *                      order in the box as it was drawn, null when not sent
 * @return bool
 */
function pg_express_order_code_untouched($posted, $drawn)
{
    return is_string($posted) && is_string($drawn) && pg_offer_codes_same(trim($posted), trim($drawn));
}

/**
 * Whether the offer code box sent with "Complete Order" differs from the code
 * the order holds: a new code, another one, or an emptied box.
 * express_order.php takes a code only on an update, so such a submit is taken
 * as one and the page comes back with the new total instead of placing the
 * order without the code. A page without the box, or a list posted for it,
 * changes nothing. Pure.
 *
 * @param mixed       $posted  $_POST['special_offer_code'], null when not sent
 * @param string|null $stored  orders.special_offer_code
 * @return bool
 */
function pg_express_order_code_changed($posted, $stored)
{
    return is_string($posted) && !pg_offer_codes_same(trim($posted), trim((string) $stored));
}

/**
 * Whether a gift card code was typed on the express order page or the order
 * preview and sent with the purchase button. A card pays only once it is
 * applied to the order, so such a submit takes the card first and the page
 * comes back with the new total instead of charging the order without it.
 * A page without the box, or a list posted for it, holds nothing back. Pure.
 *
 * @param mixed $posted   $_POST['gift_card_code'], null when not sent
 * @param bool  $enabled  the store takes gift cards (ECOMMERCE_GIFT_CARD)
 * @return bool
 */
function pg_checkout_gift_card_typed($posted, $enabled)
{
    return $enabled && is_string($posted) && (trim($posted) !== '');
}

/**
 * What follows a quantity the express order page wrote, as on the cart pages
 * (cart_action.php, shopping_cart.php): 'drop_units' when the line went
 * down (the File Upload answers and gift card recipients of the units above
 * go), 'shipping' when its recipient already has an address and a method
 * (ship_tos.complete), whose stored shipping is charged for what it holds
 * now. Pure.
 *
 * @param int        $was         the quantity before the write
 * @param int        $now         the quantity written
 * @param int        $ship_to_id  the line's recipient, 0 for none
 * @param int|string $complete    ship_tos.complete of that recipient
 * @return string[]
 */
function pg_express_order_quantity_steps($was, $now, $ship_to_id, $complete)
{
    $steps = array();
    if ((int) $now === (int) $was) {
        return $steps;
    }
    if ((int) $now < (int) $was) {
        $steps[] = 'drop_units';
    }
    if (((int) $ship_to_id > 0) && ((int) $complete === 1)) {
        $steps[] = 'shipping';
    }
    return $steps;
}

/**
 * Runs pg_express_order_quantity_steps() for one line after
 * express_order.php wrote its quantity. Before, the page kept the files and
 * gift card recipients of units the line no longer held, and drew a
 * recipient's shipping for the old quantity, so the next "Complete Order"
 * was refused for a total that had changed. The recipient is only named:
 * pg_shipping_costs_update() charges each once, after the last line.
 *
 * @param int $order_item_id
 * @param int $was
 * @param int $now
 * @return int the recipient whose shipping is due, 0 for none
 */
function pg_express_order_quantity_written($order_item_id, $was, $now)
{
    $line = db_item(
        "SELECT order_items.ship_to_id, ship_tos.complete
         FROM order_items
         LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id
         WHERE order_items.id = '" . (int) $order_item_id . "'");
    $due = 0;
    if (!is_array($line)) {
        return $due;
    }
    foreach (pg_express_order_quantity_steps($was, $now, $line['ship_to_id'] ?? 0, $line['complete'] ?? 0) as $step) {
        if ($step === 'drop_units') {
            if (function_exists('pg_pfu_quantity_lowered')) {
                pg_pfu_quantity_lowered($order_item_id, $was, $now);
            }
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_recipients.php');
            pg_order_item_gift_cards_trim($order_item_id, $now);
        } elseif ($step === 'shipping') {
            $due = (int) $line['ship_to_id'];
        }
    }
    return $due;
}

/**
 * The express_order_pages row of a designer checkout page, added when the
 * page has none: the legacy handler's messages name its cart and special
 * offer labels (the widget's own labels, else the defaults in the language
 * of this request; pg_express_order_labels() words those for the reader).
 * Also called before a Terms Page is written to a checkout page not drawn yet.
 *
 * @param int   $page_id the checkout page
 * @param array $cfg     the express order widget's settings
 * @return bool true when a row was added
 */
function pg_express_order_page_row_add($page_id, $cfg = array())
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || (int) db_value("SELECT COUNT(*) FROM express_order_pages WHERE page_id = '" . $page_id . "'")) {
        return false;
    }

    $cart = (isset($cfg['cart_section_label']) && (string) $cfg['cart_section_label'] !== '') ? (string) $cfg['cart_section_label'] : (string) lang('cart');
    $offer = (isset($cfg['special_offer_code_label']) && (string) $cfg['special_offer_code_label'] !== '') ? (string) $cfg['special_offer_code_label'] : (string) lang('Special Offer Code');

    $offline = pg_offline_payment_widget_choice($cfg);
    $offline = ($offline !== null) ? $offline : pg_offline_payment_first_flag();

    return db("INSERT INTO express_order_pages (page_id, shopping_cart_label, special_offer_code_label, shipping_form, form, offline_payment_always_allowed)
         VALUES ('" . $page_id . "', '" . e($cart) . "', '" . e($offer) . "', 0, 0, '" . $offline . "')") !== false;
}

/**
 * A label of an express_order_pages row for the visitor who reads it. A
 * built-in text, stored in the language of the page's first view
 * (pg_express_order_page_row_add()), is worded in the language lang() speaks
 * now, the site's own translation of it first. The shop's own label is
 * returned as stored, and so is an empty one: the shop shows none.
 *
 * @param string|null $stored
 * @param string      $english the built-in text in English
 * @return string
 */
function pg_express_order_label($stored, $english)
{
    if (trim((string) $stored) === '') {
        return (string) $stored;
    }

    $word = lang($english);

    if (pg_tr_active()) {
        $source = pg_tr_hold_language(pg_tr_source_language(), function () use ($english) {
            return lang($english);
        });
        $translated = (string) pg_tr_text($source);
        $word = ($translated !== $source) ? $translated : $word;
    }

    return pg_order_receipt_subject_pick($stored, $word, pg_lang_wordings($english));
}

/**
 * An express_order_pages row with its cart and special offer labels as the
 * visitor reads them (pg_express_order_label()); a column the row does not
 * carry is not added. Every page and message for a visitor reads them here.
 *
 * @param array $row
 * @return array
 */
function pg_express_order_labels(array $row)
{
    foreach (array('shopping_cart_label' => 'cart', 'special_offer_code_label' => 'Special Offer Code') as $column => $english) {
        if (isset($row[$column])) {
            $row[$column] = pg_express_order_label($row[$column], $english);
        }
    }

    return $row;
}

// ── Designer bindings: walk tree for express-order section markers ──────────
// Uses the SAME convention as the catalog widget: `props._bindings.section`
// (not a top-level `_bindings`). Values are prefixed `eo_` so they don't
// collide with catalog's binding namespace (breadcrumb, filter_chips, …).
// Returns true on first match so the dispatcher knows to take the bindings
// render path instead of the monolithic Phase-1 fallback.
function _eo_tree_has_section_bindings($tree)
{
    if (!is_array($tree)) return false;
    $sec = isset($tree['props']['_bindings']['section']) ? (string)$tree['props']['_bindings']['section'] : '';
    if ($sec !== '' && strpos($sec, 'eo_') === 0) return true;
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $child) {
            if (_eo_tree_has_section_bindings($child)) return true;
        }
    }
    return false;
}

// True when the tree carries a `messages` content node ("PHP Mesajları").
// That node renders the liveform's errors + notices AND consumes them from
// the session, so any other element fed from the same liveform would print a
// second copy. Used to suppress the `errors_notices` section — see the call
// site in _render_system_widget_express_order for the reasoning.
function _eo_tree_has_messages_node($tree)
{
    if (!is_array($tree)) return false;
    if (isset($tree['type']) && $tree['type'] === 'content'
        && isset($tree['props']['contentType']) && $tree['props']['contentType'] === 'messages') {
        return true;
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $child) {
            if (_eo_tree_has_messages_node($child)) return true;
        }
    }
    return false;
}

// True when the tree carries the e-mail marketing box (or the SMS one for
// $field 'opt_in_sms'): a form control the
// visitor answers whose name is `opt_in`, by its eo_field binding (which
// sets the name at render) or, without one, by its own name attribute.
// Hidden inputs and buttons ask nothing. Run on the tree after the
// visibility and section bindings, so a box in a dropped container or in a
// section replaced by server HTML does not count. The renderer posts
// opt_in_displayed=true only then, so an answer is known to be the visitor's.
function _eo_tree_asks_opt_in($tree, $field = 'opt_in')
{
    if (!is_array($tree)) return false;
    if (isset($tree['type']) && $tree['type'] === 'semantic'
        && isset($tree['props']['tag'])
        && in_array(strtolower((string)$tree['props']['tag']), array('input','select','textarea'), true)) {
        $name = isset($tree['props']['_bindings']['eo_field'])
            ? (string)$tree['props']['_bindings']['eo_field'] : '';
        $type = '';
        if (!empty($tree['props']['_attrs']) && is_array($tree['props']['_attrs'])) {
            foreach ($tree['props']['_attrs'] as $a) {
                if (!is_array($a) || !isset($a['name'], $a['value'])) continue;
                if ($a['name'] === 'name' && $name === '') $name = (string)$a['value'];
                if ($a['name'] === 'type') $type = strtolower((string)$a['value']);
            }
        }
        if ($name === $field
            && !in_array($type, array('hidden', 'submit', 'reset', 'button', 'image'), true)) {
            return true;
        }
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $child) {
            if (_eo_tree_asks_opt_in($child, $field)) return true;
        }
    }
    return false;
}

// ── Designer bindings: substitute section HTML into the tree in place ───────
// For every node carrying `props._bindings.section='eo_X'`, replace its
// children with a single custom_html content node whose body IS the section's
// HTML. The eo_ prefix lets us share this walker with the catalog binding
// namespace without crosstalk. Unknown markers emit a harmless HTML comment.
function _eo_apply_section_bindings(&$tree, $sections_html)
{
    if (!is_array($tree)) return;

    $sec_raw = isset($tree['props']['_bindings']['section']) ? (string)$tree['props']['_bindings']['section'] : '';
    if ($sec_raw !== '' && strpos($sec_raw, 'eo_') === 0) {
        $marker = substr($sec_raw, 3); // strip leading "eo_"
        $html = isset($sections_html[$marker]) ? (string)$sections_html[$marker]
                                                : '<!-- pg-eo: unknown section binding ' . h($sec_raw) . ' -->';
        $tree['children'] = array(array(
            'type'     => 'content',
            'props'    => array('contentType' => 'custom_html', 'html' => $html),
            'children' => array(),
        ));
        // Don't recurse into children we just overwrote.
        return;
    }

    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $i => $_child) {
            _eo_apply_section_bindings($tree['children'][$i], $sections_html);
        }
    }
}

// ── Saved-cart restore — visitor clicks the "?r=REFERENCE_CODE" link emailed
// or saved from a prior session. Find the matching incomplete order and
// swap session order_id to it. Called BEFORE initialize_order() so the
// restored order_id flows through the rest of the cart pipeline.
//
// Safety rules:
//   • reference_code must be 10-character alphanumeric (legacy format)
//   • order must exist AND be incomplete (order_date IS NULL = not yet placed)
//   • restoring overwrites whatever was in session (visitor explicitly asked
//     for THIS cart by clicking the link — their current session items, if
//     any, are discarded; UI should warn but legacy never did)
function _eo_restore_cart_from_reference_code()
{
    // A list (?r[]=x) is not a reference code.
    if (empty($_GET['r']) || !is_string($_GET['r'])) return;
    $ref = trim($_GET['r']);
    // Legacy reference codes are 10-char alphanumeric (see generate_order_reference_code).
    // Cap at 50 defensively in case of format drift.
    if ($ref === '' || strlen($ref) > 50 || !preg_match('/^[A-Za-z0-9]+$/', $ref)) return;
    // Order is "restorable" iff it hasn't been finalized — `status='incomplete'`
    // AND `order_number IS NULL` (set only when payment confirms). `order_date`
    // gets stamped at cart-creation, NOT at finalization, so it can\'t be
    // used as the gating signal.
    $row = db_item(
        "SELECT id FROM orders
         WHERE reference_code = '" . e($ref) . "'
           AND status = 'incomplete'
           AND (order_number IS NULL OR order_number = 0)
         LIMIT 1"
    );
    if (!is_array($row) || empty($row['id'])) return;

    if (!isset($_SESSION['ecommerce']) || !is_array($_SESSION['ecommerce'])) {
        $_SESSION['ecommerce'] = array();
    }
    $prev_oid = isset($_SESSION['ecommerce']['order_id']) ? (int)($_SESSION['ecommerce']['order_id'] ?? '') : 0;
    $new_oid  = (int)$row['id'];
    $_door    = ($prev_oid !== $new_oid) ? pg_order_under_payment_door($new_oid) : 'own';

    // Under a payment, or completed by it: the page says so
    // (pg_order_under_payment_tell()) and nothing on the order changes.
    if (($_door === 'open') || ($_door === 'taken')) return;

    $_SESSION['ecommerce']['order_id'] = $new_oid;

    if ($_door === 'free') {
        // The link of a message sent to the left cart was followed.
        pg_cart_recovery_restored($new_oid);

        // The order belongs to whoever completes it: the signed-in opener, or
        // no account for a guest. Opening the link again in the same session
        // writes nothing, and a builder who completes the cart in their own
        // session gets it back through initialize_order()'s rebinding.
        $own_cart = pg_cart_link_take_over($new_oid);

        // The billing details on the row are whoever filled the cart before;
        // the checkout widgets would prefill them for the opener. The gift
        // cards that person applied come off too.
        pg_cart_link_reset_billing($new_oid, $own_cart);

        // The visit that opened the link, as on the classic pages.
        pg_cart_link_record_visit($new_oid);
        pg_payment_order_unlock($new_oid);
    }

    // Surface a one-shot notice so the visitor knows the cart was restored.
    // liveform notice is the channel cart/express-order widgets render via
    // their messages content node — keeps styling consistent and the
    // message disappears after one render via clear_notices.
    if (class_exists('liveform') && $prev_oid !== $new_oid) {
        // Notify on BOTH form names — cart widget uses 'shopping_cart',
        // express order uses 'express_order'. Posting to whichever liveform
        // the current page widget reads is harmless on the other.
        foreach (array('shopping_cart', 'express_order') as $_pg_lfname) {
            $_pg_lf = new liveform($_pg_lfname);
            if (method_exists($_pg_lf, 'add_notice')) {
                $_pg_lf->add_notice(lang('Your saved cart has been restored.'));
            }
        }
    }
}

// ── Designer bindings: token computation + replacement ──────────────────────
// The designer's tree contains literal element markup with `^^token^^` style
// placeholders (the same `_apply_bindings()` mechanism the catalog widget
// uses). We compute the variable map once per render, then str_replace it
// into the final HTML. Static tokens replace once; per-item tokens replace
// per loop iteration.
//
// Both carry the `__` prefix and the cart renderer's names, because they are
// the cart renderer's values: this widget checks out the same cart. They used
// to be bare (`^^subtotal_formatted^^`, `^^form_id^^`) — the only widget that
// namespaced nothing, which is how `^^form_id^^` came to compete with a form
// field a visitor could name. Bare names are reserved for the submitted
// form's standard fields (`^^reference_code^^`, `^^email_address^^`), which
// the classic screens resolve by those exact names.
//
// Tokens — STATIC (replaced once after final tree render):
//   ^^__cart_subtotal^^                     "₺17,64"
//   ^^__cart_tax^^                          "₺2,69"
//   ^^__cart_shipping^^                     "₺0,00"
//   ^^__cart_discount^^                     "-₺0,00"
//   ^^__cart_gift_card_discount^^           "-₺0,00"
//   ^^__cart_surcharge^^                    "₺0,75"
//   ^^__cart_total^^                        "₺17,64" (without surcharge)
//   ^^__cart_total_with_surcharge^^        "₺18,39" (with surcharge)
//   ^^__cart_count^^                        "3"
//   ^^__cart_count_label^^                  "3 items"
//   ^^__cart_subtotal_cents^^               "1764"  (raw int, used in JS hooks)
//   ^^__cart_total_cents^^                  "1764"
//   ^^__cart_total_with_surcharge_cents^^   "1839"
//   ^^__currency_symbol^^                   "₺"
//   ^^__form_id^^                          "pg-eo-form-w79" (parent form's id attr)
//   ^^__cart_total_charged^^                "₺18,39 TRY" — what the card is
//                                           charged, in the base currency
//   ^^__currency_disclaimer^^               the exchange-rate note; both for
//                                           the has_foreign_currency flag
//   ^^__legal_kvkk_notice_url^^             the KVKK notice page's address
//   ^^__legal_kvkk_consent_html^^           the KVKK consent sentence, line
//                                           breaks as <br>; flags
//                                           has_legal_kvkk(_notice|_consent)
//   ^^__return_terms^^                      the order terms' return sentence,
//                                           with the shop's return period
//
// Tokens — PER ITEM (replaced inside loop template for each cart item):
//   ^^__item_id^^                    "612"            (order_items.id)
//   ^^__item_name^^                  "Office Chair"   (short_description or name)
//   ^^__item_qty^^                   "1"
//   ^^__item_price^^               "₺14,95"
//   ^^__item_total^^               "₺14,95"
//   ^^__item_image^^                 "/files/photo.jpg" (or empty)
//   ^^__item_remove_url^^            full /remove_item_from_cart.php?…&token=…
//   ^^__item_form_html^^             optional extra <tr>(s) for gift card / form
function _eo_compute_static_tokens($state)
{
    $fmt = isset($state['fmt']) && is_callable($state['fmt'])
        ? $state['fmt']
        : function ($c) { return '' . ((int)$c / 100); };
    $sub  = (int)($state['subtotal_cents']             ?? 0);
    $tax  = (int)($state['tax_cents']                  ?? 0);
    $ship = (int)($state['shipping_cents']             ?? 0);
    $disc = (int)($state['discount_cents']             ?? 0);
    $gdsc = (int)($state['gift_card_discount_cents']   ?? 0);
    $surc = (int)($state['surcharge_cents']            ?? 0);
    $tot  = (int)($state['total_cents']                ?? 0);
    $tws  = (int)($state['total_with_surcharge_cents'] ?? $tot);
    $cnt  = (int)($state['cart_count']                 ?? 0);
    $sym  = defined('VISITOR_CURRENCY_SYMBOL') ? VISITOR_CURRENCY_SYMBOL : (defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '');

    // Shipping label: when the cart has a shippable item but cost resolves
    // to 0 (free-shipping promo, no method picked yet, ECOMMERCE_FREE_*),
    // show "Ücretsiz" / "Free" instead of "₺0,00". The currency-formatted
    // amount reads as missing data to most visitors; "Free" is the clear
    // signal. Caller passes `needs_shipping` so we know the cart actually
    // expects a shipping line (digital orders skip this branch entirely
    // via the has_shipping_cost visibility flag).
    $needs_shipping = !empty($state['needs_shipping']);
    $shipping_label = ($ship === 0 && $needs_shipping)
        ? (string)lang('Free')
        : $fmt($ship);

    return array(
        '^^__cart_subtotal^^'           => $fmt($sub),
        '^^__cart_tax^^'                => (string)($state['tax_html'] ?? $fmt($tax)),
        '^^__cart_shipping^^'           => $shipping_label,
        '^^__cart_discount^^'           => '-' . $fmt($disc),
        '^^__cart_gift_card_discount^^' => '-' . $fmt($gdsc),
        // The part of the gift cards that is the customer's store credit; the
        // line above is then the plain cards' alone.
        '^^__cart_store_credit^^'       => '-' . $fmt((int)($state['store_credit_cents'] ?? 0)),
        '^^__cart_surcharge^^'          => $fmt($surc),
        '^^__cart_total^^'              => $fmt($tot),
        '^^__cart_total_with_surcharge^^' => $fmt($tws),
        '^^__cart_count^^'                   => (string)$cnt,
        '^^__cart_count_label^^'             => ($cnt === 1
            ? lang(array('string' => '{var:1} item',  'vars' => array($cnt)))
            : lang(array('string' => '{var:1} items', 'vars' => array($cnt)))),
        '^^__cart_subtotal_cents^^'               => (string)$sub,
        '^^__cart_total_cents^^'                  => (string)$tot,
        '^^__cart_total_with_surcharge_cents^^'   => (string)$tws,
        '^^__currency_symbol^^'              => $sym,
        '^^__form_id^^'                      => (string)($state['form_id'] ?? ''),
        // The gateway takes the base currency only, so a visitor reading the
        // page in another currency is shown what the card is charged and why
        // the figures above may differ (the classic screens' note).
        '^^__cart_total_charged^^'           => pg_format_money($tws / 100, defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '')
                                                . (defined('BASE_CURRENCY_CODE') ? ' ' . h(BASE_CURRENCY_CODE) : ''),
        '^^__currency_disclaimer^^'          => _eo_currency_disclaimer(),
        // The checkout documents filled from the visitor's cart
        // (legal_document.php), for the links beside their acceptance boxes.
        '^^__legal_preinfo_url^^'            => h(pg_legal_document_cart_url('preinfo')),
        '^^__legal_contract_url^^'           => h(pg_legal_document_cart_url('contract')),
        '^^__return_terms^^'                 => h(pg_return_terms_text()),
    ) + _eo_legal_kvkk_tokens($state['legal_kvkk'] ?? array());
}

// The KVKK lines' values (pg_legal_kvkk_html()): the notice page's address
// and the consent sentence with its line breaks, '' while not set.
// $kvkk is pg_legal_kvkk_settings() of the page; no lines without it.
function _eo_legal_kvkk_tokens($kvkk)
{
    $kvkk = (is_array($kvkk) ? $kvkk : array()) + array('url' => '', 'consent' => '');
    return array(
        '^^__legal_kvkk_notice_url^^'   => h((string)$kvkk['url']),
        '^^__legal_kvkk_consent_html^^' => nl2br(h((string)$kvkk['consent']), false),
    );
}

// The instalment scripts' syncTotals(block): puts the chosen plan into the
// totals. The plan's amounts are in the base currency the gateway charges
// (Iyzipay takes Turkish lira only); the total and fee rows are shown in the
// visitor's currency like every other figure on the page, the "amount
// charged" row keeps the base amount, and the hidden total fields - what the
// server checks - stay in the base currency.
function _eo_installment_sync_js()
{
    return 'function syncTotals(block){'
        .   'var data=block.__pgEoInstData;if(!data||!data.installments)return;'
        .   'var hidden=block.querySelector(".pg-eo-installment-input");var n=parseInt(hidden?hidden.value:"1",10)||1;'
        .   'var plan=null;data.installments.forEach(function(o){if(o.number===n)plan=o;});if(!plan)return;'
        .   'var form=block.closest("form");if(!form)return;'
        .   'var wrap=form.parentNode;'
        .   'var totSpan=wrap.querySelector(".pg-eo-total-formatted");'
        .   'var chSpan=wrap.querySelector(".pg-eo-charged-formatted");'
        .   'var feeRow=wrap.querySelector(".pg-eo-installment-fee-row");'
        .   'var feeVal=wrap.querySelector(".pg-eo-installment-fee-value");'
        .   'var feeCents=Math.round(parseFloat(plan.increase||"0")*100);'
        .   'var totalCents=Math.round(parseFloat(plan.total||"0")*100);'
        .   'var sym=data.currency_symbol||"";'
        .   'var mf=window.software_money_format||null;'
        .   'var rate=' . (pg_order_display() !== null ? '1' : '(mf&&mf.rate>0)?mf.rate:1') . ';'
        .   'var vsym=mf?mf.symbol:sym,vsuf=mf?(mf.suffix||""):"";'
        .   'var money=function(a,s,x){return window.software_format_money?software_format_money(a,s,x):(s||"")+(+a).toFixed(2)+(x||"");};'
        .   'if(totSpan&&totalCents>0){'
        .     'totSpan.textContent=money(totalCents/100*rate,vsym,vsuf);'
        .     'totSpan.setAttribute("data-pg-eo-total-with-surcharge-cents",totalCents);'
        .   '}'
        .   'if(chSpan&&totalCents>0){chSpan.textContent=money(totalCents/100,sym,data.currency_code?" "+data.currency_code:"");}'
        .   'if(feeRow){'
        .     'if(feeCents>0){feeRow.style.display="";if(feeVal)feeVal.textContent=money(feeCents/100*rate,vsym,vsuf);}'
        .     'else{feeRow.style.display="none";}'
        .   '}'
        .   'var hTotal=form.querySelector(\'input[name="total"]\');'
        .   'var hTws=form.querySelector(\'input[name="total_with_surcharge"]\');'
        .   'if(hTws&&totalCents>0)hTws.value=(totalCents/100).toFixed(2);'
        .   'if(hTotal&&totalCents>0)hTotal.value=(totalCents/100).toFixed(2);'
        . '}'
        // The page's script redrew the totals without a plan's fee: the
        // same total takes the chosen plan again, another one asks for the
        // plans of the new total (fetchInst() and lastBin are the caller's).
        . 'document.addEventListener("pg-eo-total",function(e){'
        .   'var form=e.target,block=form.querySelector("[data-pg-eo-installments]");if(!block)return;'
        .   'if(e.detail===form.__pgEoBaseCents){syncTotals(block);return;}'
        .   'form.__pgEoBaseCents=0;block.__pgEoInstData=null;lastBin="";'
        .   'var feeRow=form.parentNode.querySelector(".pg-eo-installment-fee-row");if(feeRow)feeRow.style.display="none";'
        .   'var inp=form.querySelector("#card_number");if(inp)fetchInst(inp);'
        . '});';
}

// The note under the totals while the page's amounts are converted from the
// base currency charged (pg_order_display_converts()); '' otherwise, and in
// a market cart kept in its own currency, which is charged as printed.
function _eo_currency_disclaimer()
{
    if (!pg_order_display_converts()) {
        return '';
    }
    $name = pg_base_currency_label();
    return h(lang(array(
        'string' => '*This amount is based on our current currency exchange rate to {var:1} and may differ from the exact charges (displayed above in {var:1}).',
        'vars'   => $name,
    )));
}

function _eo_compute_item_tokens($item, $widget_id, $form_id, $fmt, $lf, $gc_data, $base, $sw_dir, $csrf_token, $back_url)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
    $iid     = (int)$item['item_id'];
    $qty     = (int)$item['quantity'];
    $price   = (int)$item['price'];      // cents
    $line    = $price * $qty;
    $title   = (string)(!empty($item['short_description']) ? $item['short_description'] : $item['product_name']);
    $img_url = pg_product_picture_url($item['image_name'] ?? '', defined('OUTPUT_PATH') ? OUTPUT_PATH : '/');
    $remove_url = $base . $sw_dir . '/remove_item_from_cart.php'
                . '?order_item_id=' . $iid
                . '&screen=express_order'
                . ($back_url !== '' ? '&send_to=' . rawurlencode($back_url) : '')
                . ($csrf_token !== '' ? '&token='   . rawurlencode($csrf_token)  : '');

    // Per-item custom form (gift card recipient block OR per-product form_fields)
    // — same THREE cases the legacy _eo_render_cart_summary handles. Returned
    // as ADDITIONAL <tr> rows the loop concatenates after the main row.
    $extra_html = '';
    // The same parts alone, for a layout that places each in its own cell.
    $form_part = $gc_part = $sched_part = '';
    $is_gc    = !empty($item['gift_card']);
    $has_form = !empty($item['form']);
    $form_qt  = isset($item['form_quantity_type']) ? (string)$item['form_quantity_type'] : 'One Form per Product';
    $form_html = '';
    if ($has_form && function_exists('_pg_render_cart_item_form_data') && $qty > 0) {
        // form_name becomes the fieldset legend inside the renderer — no
        // separate heading row, no icon (see the cart widget's twin call).
        $form_html = _pg_render_cart_item_form_data(
            $iid, (int)$item['product_id'], $qty,
            (string)(!empty($item['short_description']) ? $item['short_description'] : $item['product_name']),
            $form_qt, $form_id,
            !empty($item['form_name']) ? (string)lang(trim((string)$item['form_name'])) : ''
        );
    }
    // The forms of a set's parts after its own.
    if (!empty($item['part_forms'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
        $form_html .= pg_bundle_item_part_forms_html($item, $form_id);
    }
    if ($form_html !== '') {
        $form_part = $form_html;
        $extra_html .= '<tr><td colspan="5" class="bg-body-tertiary border-top-0">'
                     . $form_html . '</td></tr>';
    }
    if ($is_gc && !$has_form && $qty > 0) {
        // Replicate the hardcoded recipient block from _eo_render_cart_summary.
        $gc_count = min($qty, 100);
        $rows_html = '';
        for ($qn = 1; $qn <= $gc_count; $qn++) {
            $fp = 'order_item_' . $iid . '_quantity_number_' . $qn . '_gift_card_';
            $get = function ($col) use ($fp, $lf, $gc_data, $iid, $qn) {
                $key = $fp . $col;
                if ($lf) {
                    $v = $lf->get_field_value($key);
                    if ($v !== '' && $v !== null) return (string)$v;
                }
                if (isset($gc_data[$iid][$qn][_eo_gc_col_map($col)])) return (string)$gc_data[$iid][$qn][_eo_gc_col_map($col)];
                return '';
            };
            // Same rule as the cart widget: Bootstrap CONTROL classes, no
            // LAYOUT opinion. Every field is its own full-width row. The old
            // col-md-6 / col-md-8 / col-md-4 pairing only looked right because
            // it was hand-tuned for these four known fields — the identical
            // block shape is reused for operator-defined product forms where
            // the next field could be a select, a rich-text editor or a file
            // picker, and any fixed pairing falls apart there.
            // Legend is just "Gift card" (+ "(n / m)" when the quantity
            // repeats) — the same wording the legacy cart's <legend> uses.
            $rows_html .=
                '<fieldset class="pg-eo-gc-set border rounded p-3 mb-3">'
              . '<legend class="float-none w-auto px-2 fs-6 fw-semibold">' . h(lang('Gift card'))
              .   ($gc_count > 1 ? ' (' . $qn . ' / ' . $gc_count . ')' : '') . '</legend>'
              . '<div class="mb-3"><label class="form-label" for="' . h($fp) . 'recipient_email_address">' . h(lang('Recipient Email')) . ' <span class="text-danger">*</span></label>'
              .   '<input type="email" required class="form-control" id="' . h($fp) . 'recipient_email_address" name="' . h($fp) . 'recipient_email_address" value="' . h($get('recipient_email_address')) . '"></div>'
              . '<div class="mb-3"><label class="form-label" for="' . h($fp) . 'from_name">' . h(lang('From Name')) . '</label>'
              .   '<input type="text" class="form-control" id="' . h($fp) . 'from_name" name="' . h($fp) . 'from_name" value="' . h($get('from_name')) . '" maxlength="100"></div>'
              . '<div class="mb-3"><label class="form-label" for="' . h($fp) . 'message">' . h(lang('Message')) . '</label>'
              .   '<textarea class="form-control" rows="3" id="' . h($fp) . 'message" name="' . h($fp) . 'message" maxlength="500">' . h($get('message')) . '</textarea></div>'
              . '<div class="mb-3"><label class="form-label" for="' . h($fp) . 'delivery_date">' . h(lang('Delivery Date')) . '</label>'
              .   '<input type="date" class="form-control" id="' . h($fp) . 'delivery_date" name="' . h($fp) . 'delivery_date" value="' . h($get('delivery_date')) . '">'
              .   '<div class="form-text">' . h(lang('Leave blank to send immediately.')) . '</div></div>'
              . '</fieldset>';
        }
        $gc_part = '<div class="pg-eo-gift-cards" data-pg-eo-gc-item="' . $iid . '">' . $rows_html . '</div>';
        $extra_html .= '<tr><td colspan="5" class="bg-body-tertiary border-top-0">' . $gc_part . '</td></tr>';
    }
    // Recurring schedule the customer may set: the same controls as the
    // cart row (field names are the legacy ones express_order.php checks —
    // the handler requires them, so without these a recurring donation
    // could never be ordered from this page).
    if ((int)($item['recurring'] ?? 0) === 1 && (int)($item['recurring_schedule_editable_by_customer'] ?? 0) === 1
        && function_exists('_pg_render_cart_item_recurring_schedule')) {
        $rec_row = $item;
        if ((string)($rec_row['recurring_payment_period'] ?? '') === '' && function_exists('_pg_cart_recurring_defaults')) {
            $def = _pg_cart_recurring_defaults($rec_row);
            $rec_row['recurring_payment_period']     = $def['period'];
            $rec_row['recurring_number_of_payments'] = $def['payments'];
            $rec_row['recurring_start_date']         = $def['start_date'];
        }
        $rec_html = _pg_render_cart_item_recurring_schedule($rec_row, $lf, ' form="' . h($form_id) . '"');
        if ($rec_html !== '') {
            $sched_part = $rec_html;
            $extra_html .= '<tr><td colspan="5" class="bg-body-tertiary border-top-0">' . $rec_html . '</td></tr>';
        }
    }
    if ($is_gc && $has_form && $qty > 0) {
        // Hidden recipient_email so legacy express_order.php:1074 validation passes.
        $billing_email = $lf ? (string)$lf->get_field_value('billing_email_address') : '';
        $gc_count = min($qty, 100);
        for ($qn = 1; $qn <= $gc_count; $qn++) {
            $hk = 'order_item_' . $iid . '_quantity_number_' . $qn . '_gift_card_recipient_email_address';
            $extra_html .= '<tr style="display:none"><td colspan="5"><input type="hidden" name="' . h($hk) . '" value="' . h($billing_email) . '"></td></tr>';
            $form_part .= '<input type="hidden" name="' . h($hk) . '" value="' . h($billing_email) . '">';
        }
    }

    // Detail URL — the product under the catalog detail page. Designer can
    // bind an `<a>` href to __item_url to make item names link out.
    $detail_url = '';
    if (!empty($item['address_name'])) {
        // Under the catalog detail page: a bare /<address_name> is a 404.
        $detail_page = function_exists('pg_sw_catalog_detail_page_name') ? pg_sw_catalog_detail_page_name(0) : '';
        $detail_url  = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/')
                     . ($detail_page !== '' ? encode_url_path($detail_page) . '/' : '')
                     . encode_url_path((string)$item['address_name']);
    }

    // Short vs full description — separate so designer can pick which one
    // (or both) to show. Falls back to product_name when missing so a
    // designer-placed `^^__item_short_description^^` slot always renders
    // SOMETHING meaningful.
    $short_desc = (string)(!empty($item['short_description']) ? $item['short_description'] : $item['product_name']);
    $full_desc  = (string)(!empty($item['full_description'])  ? $item['full_description']  : '');

    return array(
        '^^__item_id^^'                   => (string)$iid,
        '^^__item_name^^'                 => h($title),
        '^^__item_short_description^^'    => h($short_desc),
        '^^__item_description^^'     => pg_defuse_php_tags($full_desc),    // RAW HTML — full_description is rich text
        '^^__item_summary^^'         => h(pg_sw_item_summary($full_desc)),   // plain one-liner for rows
        '^^__item_qty^^'                  => (string)$qty,
        // The accessible name of the row's quantity box, or of its amount
        // box on a donation (_eo_control_fallback_name()).
        '^^__item_qty_label^^'            => h((($item['selection_type'] ?? '') === 'donation') ? pg_sw_amount_label($title) : pg_sw_quantity_label($title)),
        '^^__item_price^^'      => $fmt($price) . pg_tax_note_cart_html((int)($_SESSION['ecommerce']['order_id'] ?? 0), $iid, (int)($item['product_id'] ?? 0))
            . pg_withdrawal_exempt_cart_note_html((int)($_SESSION['ecommerce']['order_id'] ?? 0), (int)($item['product_id'] ?? 0)),
        '^^__item_total^^' => $fmt($line),
        '^^__item_image^^'                => h($img_url),
        '^^__item_url^^'           => h($detail_url),
        '^^__item_remove_url^^'           => h($remove_url),
        // The accessible name of the row's remove link (_eo_name_remove_link()).
        '^^__item_remove_label^^'         => h(pg_sw_remove_label($title)),
        '^^__item_form_html^^'            => $extra_html,
        '^^__item_form_data_html^^'       => $form_part,
        '^^__item_gift_card_html^^'       => $gc_part,
        '^^__item_recurring_schedule_html^^' => $sched_part,
    ) + pg_eo_item_layout_values($item, isset($item['calendar_event']) && is_array($item['calendar_event']) ? $item['calendar_event'] : array());
}

/**
 * A row's values a classic layout prints that the express order's own rows
 * do not: the payment period of a recurring product, the product's out of
 * stock message while nothing is left and no backorder is taken, the
 * calendar event the row reserves. Pure.
 *
 * @param array $item  a row of the widget's items: 'recurring',
 *                     'recurring_payment_period', 'payment_period',
 *                     'recurring_schedule_editable_by_customer',
 *                     'product_number_of_payments',
 *                     'inventory', 'backorder', 'inventory_quantity',
 *                     'out_of_stock_message', 'preorder_label',
 *                     'customer_quantity_label'
 * @param array $event the reserved event (get_calendar_event()): 'name',
 *                     'date_and_time_range' (markup)
 * @return array token => value, escaped
 */
function pg_eo_item_layout_values($item, $event = array())
{
    $period = trim((string)($item['recurring_payment_period'] ?? ''));
    if ($period === '') $period = trim((string)($item['payment_period'] ?? ''));
    if ($period === '' && !empty($item['recurring'])) $period = 'Monthly';
    $out = (int)($item['inventory'] ?? 0) === 1 && (int)($item['backorder'] ?? 0) !== 1 && (int)($item['inventory_quantity'] ?? 0) <= 0;
    $message = (string)($item['out_of_stock_message'] ?? '');
    return array(
        '^^__item_recurring_period^^'      => (!empty($item['recurring']) && $period !== '')
            ? h(pg_order_view_period_told($period, $item['recurring_schedule_editable_by_customer'] ?? 0, $item['product_number_of_payments'] ?? 0)) : '',
        '^^__item_out_of_stock_message^^'  => ($out && trim(strip_tags($message)) !== '') ? _pg_rich_text_to_inline($message) : '',
        '^^__item_preorder_label^^'        => h((string)($item['preorder_label'] ?? '')),
        '^^__item_customer_quantity_label^^' => h((string)($item['customer_quantity_label'] ?? '')),
        '^^__item_calendar_event_name^^'   => h((string)($event['name'] ?? '')),
        '^^__item_calendar_event_dates^^'  => (string)($event['date_and_time_range'] ?? ''),
    );
}

/**
 * The express order's flags around its rows that a classic layout's tables,
 * totals and payment part are shown by: the cart's (pg_cart_layout_flags())
 * and the lines the classic page decides itself. Pure.
 *
 * @param array $items  the widget's items (pg_cart_row_flags())
 * @param array $totals cents: 'discount', 'tax', 'shipping', 'gift_card',
 *                      'total'; 'offer_code' (whether its box is shown),
 *                      'currency_code' (the visitor's)
 * @return array flag => bool
 */
function pg_eo_layout_flags($items, $totals)
{
    $cents = function ($key) use ($totals) { return (int)($totals[$key] ?? 0); };
    $paid_again = false;
    foreach ((array)$items as $item) {
        if (!empty($item['recurring']) && (int)($item['price'] ?? 0) > 0) $paid_again = true;
    }
    $cart = pg_cart_layout_flags($items, $cents('discount'), !empty($totals['offer_code']), (string)($totals['currency_code'] ?? ''));
    $_eo_vis_ctx = array(
        'has_no_recurring_products' => !$cart['has_recurring_products'],
        // The subtotal repeats the total unless a line comes between them.
        'has_subtotal_line'         => ($cents('discount') + $cents('tax') + $cents('shipping') + $cents('gift_card')) > 0,
        // A line paid again later needs a method at a total of 0 too.
        'has_payment'               => $cents('total') > 0 || $paid_again,
    ) + $cart;
    return $_eo_vis_ctx;
}

/**
 * Fills an empty pick list of a classic layout (the salutation, the
 * referral source) with its options, the visitor's value selected: the
 * classic page filled them from its form. Pure.
 *
 * @param array $tree    changed in place
 * @param array $options name => array(label => value)
 * @param array $values  name => the value to select
 */
function pg_eo_fill_empty_selects(&$tree, $options, $values = array())
{
    if (!is_array($tree)) return;
    if (($tree['type'] ?? '') === 'semantic' && strtolower((string)($tree['props']['tag'] ?? '')) === 'select' && empty($tree['children'])) {
        $name = (string)($tree['props']['_bindings']['eo_field'] ?? '');
        foreach ((array)($tree['props']['_attrs'] ?? array()) as $a) {
            if ($name === '' && is_array($a) && ($a['name'] ?? '') === 'name') $name = (string)($a['value'] ?? '');
        }
        if (isset($options[$name])) {
            foreach ((array)$options[$name] as $label => $value) {
                $attrs = array(array('name' => 'value', 'value' => (string)$value));
                if ((string)$value === (string)($values[$name] ?? '')) $attrs[] = array('name' => 'selected', 'value' => '');
                $tree['children'][] = array('type' => 'semantic', 'props' => array('tag' => 'option', 'text' => (string)$label, '_attrs' => $attrs), 'children' => array());
            }
        }
        return;
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $i => $_c) pg_eo_fill_empty_selects($tree['children'][$i], $options, $values);
    }
}

/**
 * Selects the option of a select node whose value is $value: a browser
 * ignores a `value` attribute on <select>, so a pick list the designer filled
 * with its own options came back on its first option after a refused submit.
 * An option without a value attribute is matched by its text, as a browser
 * posts it; options inside an optgroup count. Nothing posted, or no option
 * with that value, leaves the designer's own selection. Pure.
 *
 * @param array  $select  the select node, changed in place
 * @param string $value   the visitor's value
 * @return bool  whether an option was selected
 */
function pg_eo_select_pick(&$select, $value)
{
    $value = (string)$value;
    if ($value === '' || empty($select['children']) || !is_array($select['children'])) return false;

    $option_value = function ($node) {
        foreach ((array)($node['props']['_attrs'] ?? array()) as $a) {
            if (is_array($a) && ($a['name'] ?? '') === 'value') return (string)($a['value'] ?? '');
        }
        return (string)($node['props']['text'] ?? '');
    };
    $hit = false;
    $find = function ($nodes) use (&$find, &$hit, $value, $option_value) {
        foreach ((array)$nodes as $n) {
            if ($hit || !is_array($n)) return;
            $tag = strtolower((string)($n['props']['tag'] ?? ''));
            if ($tag === 'option' && $option_value($n) === $value) $hit = true;
            elseif ($tag === 'optgroup') $find($n['children'] ?? array());
        }
    };
    $find($select['children']);
    if (!$hit) return false;

    $done = false;
    $mark = function (&$nodes) use (&$mark, &$done, $value, $option_value) {
        foreach ($nodes as $i => $n) {
            if (!is_array($n)) continue;
            $tag = strtolower((string)($n['props']['tag'] ?? ''));
            if ($tag === 'optgroup' && !empty($n['children']) && is_array($n['children'])) {
                $mark($nodes[$i]['children']);
                continue;
            }
            if ($tag !== 'option') continue;
            $attrs = array_values(array_filter((array)($n['props']['_attrs'] ?? array()), function ($a) {
                return !(is_array($a) && ($a['name'] ?? '') === 'selected');
            }));
            if (!$done && $option_value($n) === $value) {
                $attrs[] = array('name' => 'selected', 'value' => '');
                $done = true;
            }
            $nodes[$i]['props']['_attrs'] = $attrs;
        }
    };
    $mark($select['children']);
    return true;
}

// A format after a token (^^__cart_total^^%%upper%%) is read, never
// printed (pg_sw_fill_token_map()).
function _eo_replace_tokens($html, $vars)
{
    if (!is_array($vars) || empty($vars)) return $html;
    return pg_sw_fill_token_map($html, $vars);
}

/**
 * Marks the figures of the order summary for the page's script
 * (_eo_render_widget_js()): each token that prints one is wrapped in a span
 * with the class the script looks it up by, wherever the design placed it.
 * A design saved without the classes, or built from other markup, is
 * reached as it is. Left alone: a token whose element carries the class
 * already, one in an attribute, a comment, a script, a style or a form
 * control, and one with a format (%%upper%%). Runs before the tokens are
 * replaced. Pure.
 *
 * @param string $html
 * @return string
 */
function _eo_mark_summary_figures($html)
{
    $html = (string)$html;
    if (strpos($html, '^^__cart_') === false) return $html;
    $classes = array(
        '__cart_subtotal'             => 'pg-eo-subtotal-formatted',
        '__cart_discount'             => 'pg-eo-discount-formatted',
        '__cart_tax'                  => 'pg-eo-tax-formatted',
        '__cart_shipping'             => 'pg-eo-shipping-formatted',
        '__cart_gift_card_discount'   => 'pg-eo-gift-card-formatted',
        '__cart_store_credit'         => 'pg-eo-store-credit-formatted',
        '__cart_surcharge'            => 'pg-eo-surcharge-formatted',
        '__cart_total'                => 'pg-eo-total-base-formatted',
        '__cart_total_with_surcharge' => 'pg-eo-total-formatted',
        '__cart_total_charged'        => 'pg-eo-charged-formatted',
    );
    // Odd parts are what no markup may go into: a comment, an element that
    // holds text only, or a tag with its attributes.
    $parts = preg_split(
        '#(<!--.*?-->|<(?:script|style|textarea|select|option|title)\b.*?</(?:script|style|textarea|select|option|title)\s*>|<[a-z/!](?:[^"\'>]++|"[^"]*+"|\'[^\']*+\')*+>)#is',
        $html, -1, PREG_SPLIT_DELIM_CAPTURE
    );
    if (!is_array($parts)) return $html;
    foreach ($parts as $i => $part) {
        if ($i % 2 === 1 || strpos($part, '^^__cart_') === false) continue;
        $tag = $i > 0 ? $parts[$i - 1] : '';
        $parts[$i] = preg_replace_callback('/\^\^(__cart_[a-z_]+)\^\^(?!%%)/', function ($m) use ($classes, $part, $tag) {
            if (!isset($classes[$m[1]])) return $m[0];
            $class = $classes[$m[1]];
            if (trim($part) === $m[0] && preg_match('/\sclass="(?:[^"]*\s)?' . $class . '[\s"]/', $tag)) return $m[0];
            return '<span class="' . $class . '">' . $m[0] . '</span>';
        }, $part);
    }
    return implode('', $parts);
}

// The style a summary row waits in until the page's script shows it:
// !important, for a row whose class sets a display of its own.
function _eo_hidden_row_style()
{
    return 'display:none !important';
}

/**
 * Keeps the summary rows the address or the shipping method can bring: what
 * a gift card pays and the card surcharge follow the total, and a classic
 * layout prints the subtotal only beside another line. A row whose flag is
 * off while $possible says it may come stays in the tree, hidden, for the
 * page's script to show; every such row gets the class the script finds it
 * by. The others are left to _eo_apply_visibility_bindings(), which runs
 * after this.
 *
 * @param array $tree     changed in place
 * @param array $context  the visibility flags, flag => bool
 * @param array $possible flag => bool
 */
function _eo_keep_live_rows(&$tree, $context, $possible)
{
    if (!is_array($tree) || empty($tree['children']) || !is_array($tree['children'])) return;
    $rows = array(
        'has_gift_card'     => 'pg-eo-gift-card-row',
        // The credit and the plain cards, where each has a line.
        'has_store_credit_line' => 'pg-eo-store-credit-row',
        'has_gift_card_line' => 'pg-eo-plain-gift-card-row',
        'has_surcharge'     => 'pg-eo-surcharge-row',
        'has_subtotal_line' => 'pg-eo-subtotal-row',
    );
    foreach ($tree['children'] as $i => $child) {
        if (!is_array($child)) continue;
        $flag = (string)($child['props']['_bindings']['eo_visible_if'] ?? '');
        if (isset($rows[$flag]) && (!empty($context[$flag]) || !empty($possible[$flag]))) {
            $props = $child['props'];
            $class = (string)($props['cssClass'] ?? '');
            if (strpos(' ' . $class . ' ', ' ' . $rows[$flag] . ' ') === false) {
                $props['cssClass'] = trim($class . ' ' . $rows[$flag]);
            }
            if (empty($context[$flag])) {
                unset($props['_bindings']['eo_visible_if']);
                $attrs = array();
                $style = '';
                foreach ((array)($props['_attrs'] ?? array()) as $attr) {
                    if (is_array($attr) && strtolower((string)($attr['name'] ?? '')) === 'style') {
                        $style .= rtrim((string)($attr['value'] ?? ''), "; \t\n") . ';';
                    } else {
                        $attrs[] = $attr;
                    }
                }
                $attrs[] = array('name' => 'style', 'value' => $style . _eo_hidden_row_style());
                $props['_attrs'] = $attrs;
            }
            $tree['children'][$i]['props'] = $props;
        }
        _eo_keep_live_rows($tree['children'][$i], $context, $possible);
    }
}

// ── Designer bindings: <button> action wiring ───────────────────────────────
// Walk tree; for any semantic node with `props._bindings.action='eo_X'`, OVERRIDE
// its `name`/`value`/`type`/`formnovalidate` attrs so submit_order.php's POST
// dispatcher matches what the legacy submit handlers expect. Designer can
// re-style the button freely (text, class, icon, size) — the WIRING attrs
// are always re-emitted from the action binding.
function _eo_apply_action_bindings(&$tree)
{
    if (!is_array($tree)) return;
    $action = isset($tree['props']['_bindings']['action']) ? (string)$tree['props']['_bindings']['action'] : '';
    // remove_from_cart works on BOTH semantic + content[contentType=link]
    // (no other action does — special-cased here so the common path stays
    // semantic-only).
    if ($action === 'remove_from_cart' && isset($tree['type']) && $tree['type'] === 'content'
        && isset($tree['props']['contentType']) && $tree['props']['contentType'] === 'link') {
        $tree['props']['href'] = '^^__item_remove_url^^';
    }
    if ($action === 'remove_from_cart') _eo_name_remove_link($tree);
    if ($action !== '' && isset($tree['type']) && $tree['type'] === 'semantic') {
        // Override / inject these attrs unconditionally on action-bound nodes.
        $force_attrs = array();
        if ($action === 'eo_submit_purchase') {
            $force_attrs = array(
                'type'  => 'submit',
                'name'  => 'submit_purchase_now',
                'value' => '1',
            );
        } elseif ($action === 'eo_submit_update') {
            $force_attrs = array(
                'type'           => 'submit',
                'name'           => 'submit_update',
                'value'          => '1',
                'formnovalidate' => '',
            );
        } elseif ($action === 'eo_qty_inc' || $action === 'eo_qty_dec') {
            // Qty stepper — same convention as cart_qty_inc/dec. Force
            // type="button" (no form submit) and stamp data-pg-qty-action so
            // the global qty-stepper JS handler wires the click → input bump.
            // Works on semantic <button> / <a> / <span> / <i>. Designer can
            // optionally add data-pg-qty-target="<input-id>" via the Attrs
            // panel to target a specific input far from the button.
            $tag_lc = isset($tree['props']['tag']) ? strtolower((string)$tree['props']['tag']) : '';
            if (in_array($tag_lc, array('button', 'a', 'span', 'i', 'div'), true)) {
                $force_attrs = array(
                    'data-pg-qty-action' => ($action === 'eo_qty_inc' ? 'inc' : 'dec'),
                );
                // Only force type=button for actual <button> elements.
                if ($tag_lc === 'button') {
                    $force_attrs['type'] = 'button';
                }
            }
        } elseif ($action === 'remove_from_cart') {
            // Per-item remove action. Wires:
            //   • <a>      → href="^^__item_remove_url^^" (per-row substitution)
            //   • <button> → formaction + a tiny inline form is too complex;
            //                emit data-pg-remove-href="^^__item_remove_url^^"
            //                so a small click-handler JS can window.location.href.
            // Result: designer picks the action from the menu, doesn\'t care
            // what HTML element type they\'re styling.
            $tag_lc = isset($tree['props']['tag']) ? strtolower((string)$tree['props']['tag']) : '';
            if ($tag_lc === 'a') {
                $force_attrs = array(
                    'href' => '^^__item_remove_url^^',
                );
            } elseif (in_array($tag_lc, array('button', 'span', 'i', 'div'), true)) {
                $force_attrs = array(
                    'data-pg-remove-href' => '^^__item_remove_url^^',
                    'role'                => 'button',
                    'style'               => 'cursor:pointer',
                );
                if ($tag_lc === 'button') {
                    $force_attrs['type'] = 'button';
                }
            }
        }
        if ($force_attrs) {
            if (!isset($tree['props']['_attrs']) || !is_array($tree['props']['_attrs'])) $tree['props']['_attrs'] = array();
            // Drop existing entries we're about to set so we don't double-emit.
            $tree['props']['_attrs'] = array_values(array_filter($tree['props']['_attrs'], function ($a) use ($force_attrs) {
                return !(is_array($a) && isset($a['name']) && isset($force_attrs[$a['name']]));
            }));
            foreach ($force_attrs as $k => $v) {
                $tree['props']['_attrs'][] = array('name' => $k, 'value' => $v);
            }
        }
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $i => $_child) {
            _eo_apply_action_bindings($tree['children'][$i]);
        }
    }
}

// Names a cart row's remove link after its product and hides the icons drawn
// in it: an icon font's glyph is text, so it was the whole name of the link,
// before its title. A name the design gives is kept. A link with words of its
// own keeps them in its name, so it can still be asked for by what it shows.
function _eo_name_remove_link(&$node)
{
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $_child) _eo_hide_icons($node['children'][$i]);
    }
    foreach (array('aria-label', 'aria-labelledby') as $attr) {
        if (trim(_user_attr_value($node['props'], $attr)) !== '') return;
    }
    $words = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(_eo_node_words($node)), ENT_QUOTES, 'UTF-8')));
    if (strpos($words, '^^') !== false) return;
    $attrs = array();
    foreach ((array)($node['props']['_attrs'] ?? array()) as $attr) {
        if (is_array($attr) && strtolower((string)($attr['name'] ?? '')) === 'aria-label') continue;
        $attrs[] = $attr;
    }
    $attrs[] = array('name' => 'aria-label', 'value' => ($words === '' || $words === lang('Remove'))
        ? '^^__item_remove_label^^' : $words . ': ^^__item_short_description^^');
    $node['props']['_attrs'] = $attrs;
}

// The words a node of the tree and its children draw.
function _eo_node_words($node)
{
    if (!is_array($node)) return '';
    $words = isset($node['props']['text']) && is_scalar($node['props']['text']) ? (string)$node['props']['text'] : '';
    if (!empty($node['props']['_bindings']['text'])) $words .= ' ^^';
    foreach ((array)($node['children'] ?? array()) as $child) $words .= ' ' . _eo_node_words($child);
    return $words;
}

// Hides the icons of a node and its children from a screen reader: the
// designer's icon and an element with a class of the icon font.
function _eo_hide_icons(&$node)
{
    if (!is_array($node)) return;
    $props = isset($node['props']) && is_array($node['props']) ? $node['props'] : array();
    $icon = ($node['type'] ?? '') === 'content'
        ? ($props['contentType'] ?? '') === 'icon'
        : preg_match('/(?:^|\s)bi(?:\s|$)/', (string)($props['cssClass'] ?? '')) && trim(_eo_node_words($node)) === '';
    if ($icon && _user_attr_value($props, 'aria-hidden') === '') {
        $node['props']['_attrs'][] = array('name' => 'aria-hidden', 'value' => 'true');
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $_child) _eo_hide_icons($node['children'][$i]);
    }
}

// NOTE: The previous `_eo_extract_terms_modal_body()` walker was removed.
// Earlier design used a system-binding `section='eo_terms_modal_body'` to
// extract designer-authored content out of the form and inject it into a
// server-rendered modal sitting next to </form>. That added a magic
// "section" the designer couldn't edit like a normal modal — the trigger,
// title, footer buttons, dialog size were all hardcoded in PHP. The new
// approach uses a REAL Bootstrap modal element in the tree (designer edits
// it like any other component) and a tiny JS shim moves any .modal node
// inside [data-pg-eo-form] out to <body> at DOM ready, so Bootstrap's
// backdrop manager works as expected. See _pg_eo_modal_relocate_inline_js
// for the relocation script and the default tree for the modal markup.

// ── Designer bindings: `_bindings.eo_visible_if='X'` on any container
// ─────────────────────────────────────────────────────────────────────────
// Walk tree; for each node with this binding, evaluate the condition X
// against the runtime $context (cart state, payment settings, etc.) and
// REMOVE the node from the tree if the condition is false. Used to
// conditionally hide entire cards — e.g. the Teslimat card disappears
// when the cart has no shippable items.
//
// Supported conditions:
//   has_shipping  → cart contains at least one shippable order item
//   has_offers    → at least one offer is applied
//   has_upsell    → at least one upsell offer is available
//   has_terms     → terms modal is configured to render
// A flag inside a list's row that names a value of the row ($row: the flag
// names of the lists around it, pg_sw_list_row_flags()) is the row's to
// decide and is left for the render (pg_sw_list_flag_alias()).
function _eo_apply_visibility_bindings(&$tree, $context, $row = array())
{
    if (!is_array($tree) || empty($tree['children'])) return;
    if (pg_sw_list_is_sourced($tree)) $row += pg_sw_list_row_flags($tree['props']['source']);
    $kept = array();
    foreach ($tree['children'] as $child) {
        if (is_array($child) && !empty($child['props']['_bindings']['eo_visible_if'])) {
            $cond = (string)$child['props']['_bindings']['eo_visible_if'];
            if (empty($context[$cond]) && !isset($row[$cond])) {
                // Condition false → drop this node entirely.
                continue;
            }
        }
        if (is_array($child)) _eo_apply_visibility_bindings($child, $context, $row);
        $kept[] = $child;
    }
    $tree['children'] = $kept;
}

// The optional district box of a recipient (ship_tos.district): dropped
// while the column is missing; once it exists, a tree designed before the
// box gets one right after City, and the box is marked for the script that
// shows it only abroad for a carrier that asks (pg_ship_to_district_*). The
// city and state labels of the shipping and billing address take the
// country's words, İlçe and İl for Turkey (pg_address_labels_tree_stamp()).
// Runs before _eo_apply_field_bindings(), which names the controls.
function _eo_fit_district_field(&$tree, $ship_rid = 0)
{
    if (!is_array($tree)) return;
    $ready = pg_ship_to_district_ready();
    $bound = function ($field) {
        return function ($node) use ($field) {
            return isset($node['props']['_bindings']['eo_field']) && (string)$node['props']['_bindings']['eo_field'] === $field;
        };
    };
    $recipient = ($ship_rid > 0) ? db_item("SELECT shipping_method_id, country FROM ship_tos WHERE id = '" . (int)$ship_rid . "'") : null;
    $default_country = _eo_default_country();
    $words = pg_address_label_words();
    $tr_codes = pg_ship_to_district_tr_codes();
    $country = ($ship_rid > 0) ? 'shipping_' . (int)$ship_rid . '_country' : 'shipping_country';
    $ship_country = (is_array($recipient) && (string)$recipient['country'] !== '') ? (string)$recipient['country'] : $default_country;
    pg_address_labels_tree_stamp($tree, $bound('shipping_city'), $bound('shipping_state'), $country, $ship_country, $tr_codes, $words);
    pg_address_labels_tree_stamp($tree, $bound('billing_city'), $bound('billing_state'), 'billing_country', $default_country, $tr_codes, $words);
    $node = _eo_sem('div', 'col-12 col-md-6 mb-3', array(
        _eo_sem('label', 'form-label small fw-semibold', lang('District'),
            array('attrs' => array(array('name' => 'for', 'value' => 'shipping_district')))),
        _eo_sem('input', 'form-control', null, array(
            'attrs'    => array(array('name' => 'type', 'value' => 'text'), array('name' => 'value', 'value' => '')),
            'bindings' => array('eo_field' => 'shipping_district'),
        )),
    ));
    pg_ship_to_district_tree_fit($tree, $bound('shipping_city'), $bound('shipping_district'), $node, $ready);
    if (!$ready) return;
    $asks = is_array($recipient) ? pg_ship_to_district_method_asks((int)$recipient['shipping_method_id']) : false;
    pg_ship_to_district_tree_mark($tree, $bound('shipping_district'), $country, $tr_codes, $asks);
}

// The tax number box of a designed form was drawn for Turkish ids (10 or 11
// digits, a pattern the browser enforces). A store elsewhere takes an EU VAT
// id with its prefix, which the pattern would refuse: the box loses the
// pattern, widens to the column, and the digits hint beside it becomes the
// store's (pg_vat_tax_number_attrs_fit(), pg_vat_tax_number_box_hint()).
function _eo_fit_tax_number_field(&$tree, $store_country = null)
{
    if (!is_array($tree)) return;
    if ($store_country === null) {
        $store_country = function_exists('pg_erp_store_country') ? (string) pg_erp_store_country() : '';
    }
    $hint = pg_vat_tax_number_box_hint($store_country);
    if ($hint === '') return;
    $source = '11 digits for a person, 10 for a company.';
    $digits_hints = array($source, lang($source));
    $walk = function (&$node) use (&$walk, $store_country, $hint, $digits_hints) {
        if (!is_array($node) || empty($node['children']) || !is_array($node['children'])) return;
        $has_box = false;
        foreach ($node['children'] as &$child) {
            if (isset($child['props']['_bindings']['eo_field']) && (string) $child['props']['_bindings']['eo_field'] === 'tax_number') {
                $has_box = true;
                $child['props']['_attrs'] = pg_vat_tax_number_attrs_fit(isset($child['props']['_attrs']) ? (array) $child['props']['_attrs'] : array(), $store_country);
            }
        }
        unset($child);
        foreach ($node['children'] as &$child) {
            if ($has_box && isset($child['props']['text']) && in_array(trim((string) $child['props']['text']), $digits_hints, true)) {
                $child['props']['text'] = $hint;
            }
            $walk($child);
        }
        unset($child);
    };
    if (isset($tree['type']) || isset($tree['children'])) {
        $walk($tree);
    } else {
        foreach ($tree as &$root) $walk($root);
        unset($root);
    }
}

// The country the checkout's country controls start with: the shop's
// default (countries.default_selected), '' when none is set.
function _eo_default_country()
{
    return pg_address_default_country();
}

/**
 * One state control of the checkout as a text box and a pick list, as the
 * other address widgets have it: a layout that holds only the text box (the
 * default layout and the starter draw one) gets a hidden <select> of the
 * same name right after it (pg_sa_state_list_fit()); both are filled and
 * marked for pg_sa_state_script() by _pg_sa_state_controls(), the list with
 * the states of $country_states and the stored state chosen by code or name.
 * Runs on a tree whose controls _eo_apply_field_bindings() already named.
 * Pure.
 *
 * @param array  $tree
 * @param string $name           the state control's name ('shipping_7_state', 'billing_state')
 * @param string $value          the stored or posted state
 * @param array  $country_states list of [code, name] of the address's country
 * @return bool whether the tree holds a state control of that name
 */
function _eo_fit_state_list(&$tree, $name, $value, $country_states)
{
    if (!is_array($tree) || (string)$name === '') return false;
    $found = false;
    $scan = function ($node) use (&$scan, $name, &$found) {
        if ($found || !is_array($node)) return;
        if (_pg_member_control_name($node) === $name) {
            $tag = strtolower((string)($node['props']['tag'] ?? ''));
            if ($tag === 'input' || $tag === 'select') { $found = true; return; }
        }
        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $c) $scan($c);
        }
    };
    $scan($tree);
    if (!$found) return false;
    pg_sa_state_list_fit($tree, $name);
    _pg_sa_state_controls($tree, (string)$value, (array)$country_states, $name);
    return true;
}

/**
 * Gives the checkout's shipping state (the recipient's, or the one recipient
 * of a layout without a recipient list) and billing state their pick list
 * (_eo_fit_state_list()) for the country each address starts with: the
 * posted or stored one, else the shop's default. The zip code's star follows
 * the same country (_pg_sa_zip_control()). Each address that holds one of
 * them is noted for _eo_state_list_scripts().
 *
 * @param array  $tree
 * @param object $lf       the express order liveform
 * @param int    $ship_rid the recipient the shipping fields are named for, 0 for none
 */
function _eo_fit_state_lists(&$tree, $lf, $ship_rid = 0)
{
    if (!is_array($tree) || !$lf) return;
    $prefixes = array(($ship_rid > 0) ? 'shipping_' . (int)$ship_rid . '_' : 'shipping_', 'billing_');
    foreach ($prefixes as $prefix) {
        $country = (string)$lf->get_field_value($prefix . 'country');
        if ($country === '') $country = _eo_default_country();
        $has_state = _eo_fit_state_list($tree, $prefix . 'state', (string)$lf->get_field_value($prefix . 'state'), _eo_country_states($country));
        $has_zip = _pg_sa_zip_control($tree, _eo_zip_asked($country), $prefix . 'zip_code');
        if ($has_state || $has_zip) _eo_state_list_prefixes($prefix);
    }
}

// The shop's states by country and the zip-required countries
// (_pg_acct_states()), read once per request.
function _eo_state_list_place()
{
    static $place = null;
    if ($place === null) $place = _pg_acct_states();
    return $place;
}

/**
 * The name prefixes of the checkout addresses that hold a state control
 * ('shipping_7_', 'billing_'), noted while the tree is fitted. With $add the
 * prefix is added; with $take the list is returned and emptied, so a second
 * checkout widget on the page starts with its own.
 *
 * @param string|null $add
 * @param bool        $take
 * @return array
 */
function _eo_state_list_prefixes($add = null, $take = false)
{
    static $prefixes = array();
    if ($add !== null && !in_array((string)$add, $prefixes, true)) $prefixes[] = (string)$add;
    if (!$take) return $prefixes;
    $out = $prefixes;
    $prefixes = array();
    return $out;
}

// The states of the country with code $country, a list of [code, name].
function _eo_country_states($country)
{
    $place = _eo_state_list_place();
    return $place['states'][(string)$country] ?? array();
}

// Whether the country with code $country asks for a zip code.
function _eo_zip_asked($country)
{
    $place = _eo_state_list_place();
    return in_array((string)$country, $place['zip'], true);
}

// The star of the zip code in the checkout's own address rows, hidden where
// the address's country asks for none; its mark asks for the address's
// script (_eo_state_list_script_addresses()).
function _eo_zip_star_html($prefix, $asked)
{
    return ' <span class="text-danger" data-pg-sa-zip="' . h((string)$prefix) . '"' . ($asked ? '' : ' hidden') . '>*</span>';
}

/**
 * The state of the checkout's own address rows, as _eo_fit_state_list()
 * gives it to a designed box: a text box and a pick list, the one the
 * address's country does not use hidden and without a name. A country with
 * states has the list, the star and the required mark, any other a text box
 * that may stay empty. pg_sa_state_script() switches the pair. Pure.
 *
 * @param string $prefix  the address's name prefix ('billing_', 'shipping_7_')
 * @param string $value   the stored or posted state
 * @param array  $states  list of [code, name] of the country the address starts with (_eo_country_states())
 * @param array  $label   pg_address_labels_html() of the label
 * @return string
 */
function _eo_state_row_html($prefix, $value, array $states, array $label)
{
    $name = (string)$prefix . 'state';
    $chosen = pg_sa_state_pick((string)$value, $states);
    $options = '<option value=""></option>';
    foreach ($states as $state) {
        $options .= '<option value="' . h($state[0]) . '"' . (((string)$state[0] === $chosen) ? ' selected' : '') . '>' . h($state[1]) . '</option>';
    }
    $used = ' name="' . h($name) . '"';
    $unused = ' name="" hidden';
    return '<div class="col-12 col-md-6 mb-3">'
        . '<label class="form-label small fw-semibold" for="' . h($name . ($states ? '_list' : '')) . '"' . $label['attrs'] . '>' . $label['text']
        .   ' <span class="text-danger"' . ($states ? '' : ' hidden') . '>*</span></label>'
        . '<input type="text" class="form-control" id="' . h($name) . '"' . ($states ? $unused : $used) . ' value="' . h($value) . '"'
        .   ' data-pg-sa-state="text" data-pg-sa-for="' . h($name) . '">'
        . '<select class="form-select" id="' . h($name . '_list') . '"' . ($states ? $used . ' required' : $unused)
        .   ' data-pg-sa-state="list" data-pg-sa-for="' . h($name) . '">' . $options . '</select>'
        . '</div>';
}

// The name prefixes of the addresses of a drawn checkout that need the state
// script: those noted by _eo_fit_state_lists() (taken from the note) and the
// checkout's own rows in $html.
function _eo_state_list_script_addresses($html)
{
    preg_match_all('/ data-pg-sa-zip="([a-z0-9_]+)"/', (string)$html, $m);
    return array_values(array_unique(array_merge(_eo_state_list_prefixes(null, true), $m[1])));
}

// The state script (pg_sa_state_script()) of every address of the checkout
// $html, for the form $form_id: each switches its own controls with its own
// country control.
function _eo_state_list_scripts($form_id, $html = '')
{
    $addresses = _eo_state_list_script_addresses($html);
    if (!$addresses) return '';
    $place = _eo_state_list_place();
    $out = '';
    foreach ($addresses as $prefix) {
        $out .= pg_sa_state_script((string)$form_id, $place['states'], $place['zip'], $prefix);
    }
    return $out;
}

// ── Designer bindings: `_bindings.eo_field='X'` on input/select/textarea
// ─────────────────────────────────────────────────────────────────────────
// THE primary binding for express order form fields. Designer drops any
// element type (input, select, textarea) and sets `_bindings.eo_field` to
// the EO field name (billing_first_name, card_number, special_offer_code,
// tax_exempt, …). Server walks the tree, finds bound elements, and:
//   1. Injects/overrides `name=<field>` and `id=<field>` attrs
//   2. Pre-fills `value=""` from liveform session
//   3. For checkbox/radio: sets `checked` if session value matches
//   4. For textarea: writes session value as inner text
//
// This means designer can SWAP an `<input type=text>` for a `<select>` —
// the binding stays, server handles it. Designer doesn\'t have to remember
// raw `name` attribute values; they pick from a dropdown of EO fields.
// $ship_rid lets the walker rewrite `shipping_<field>` bindings to
// `shipping_<rid>_<field>` — the legacy submit handler reads ship_to
// fields with the row id embedded in the name. Pass 0 when there\'s no
// active ship_to row (e.g. cart has no shippable items — the visibility
// binding would have dropped the whole card anyway).
// The call on the whole tree then points the labels at the renamed fields
// and names the controls no label points at (_eo_point_labels_at(),
// _eo_name_unlabelled_controls()); $renamed only carries the renames
// through the recursion.
function _eo_apply_field_bindings(&$tree, $lf, $ship_rid = 0, &$renamed = null)
{
    if (!is_array($tree)) return;
    $top = ($renamed === null);
    if ($top) $renamed = array();
    $field = isset($tree['props']['_bindings']['eo_field'])
        ? (string)$tree['props']['_bindings']['eo_field'] : '';

    // Shipping field rewrite: `shipping_first_name` → `shipping_<rid>_first_name`.
    // Tree carries the rid-less name (stable for designer), walker resolves
    // at render time. When ship_rid=0 we keep the unprefixed name — visibility
    // binding will have removed the field\'s container before render anyway.
    if ($field !== '' && $ship_rid > 0 && strpos($field, 'shipping_') === 0
        && strpos($field, 'shipping_' . $ship_rid . '_') !== 0) {
        $suffix = substr($field, strlen('shipping_'));
        $renamed[$field] = 'shipping_' . $ship_rid . '_' . $suffix;
        $field = $renamed[$field];
    }

    if ($field !== '' && isset($tree['type']) && $tree['type'] === 'semantic'
        && isset($tree['props']['tag'])
        && in_array(strtolower((string)$tree['props']['tag']), array('input','select','textarea','button'), true)) {

        $tag_lc = strtolower((string)$tree['props']['tag']);
        if (!isset($tree['props']['_attrs']) || !is_array($tree['props']['_attrs'])) $tree['props']['_attrs'] = array();

        // Drop pre-existing name/id from _attrs so we always control them
        // from the binding. NB: `id` is special — _render_extra_attrs()
        // emits id from props.id (top-level), NOT from props._attrs. Setting
        // it inside _attrs gets silently dropped. So we set props.id
        // directly while name still goes via _attrs (the standard path).
        $tree['props']['_attrs'] = array_values(array_filter($tree['props']['_attrs'], function ($a) {
            return !(is_array($a) && isset($a['name']) && ($a['name'] === 'name' || $a['name'] === 'id'));
        }));
        $tree['props']['_attrs'][] = array('name' => 'name', 'value' => $field);
        $tree['props']['id']       = $field;

        // The default layout once wrote `false` as this field's class, and
        // layouts saved from it still hold it: a bare input keeps its own
        // width and runs out of its card on a phone. Only that boolean is
        // replaced, a class emptied in the designer is a string.
        if ($field === 'special_offer_code' && isset($tree['props']['cssClass']) && $tree['props']['cssClass'] === false) {
            $tree['props']['cssClass'] = 'form-control';
        }

        if ($field === 'notes') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
            pg_order_note_box_limit($tree);
        }

        // Pre-fill value from liveform session. Skip for type=submit/button
        // (those are action triggers, not data fields).
        if ($lf && $tag_lc !== 'button') {
            $input_type = '';
            foreach ($tree['props']['_attrs'] as $a) {
                if (is_array($a) && isset($a['name']) && $a['name'] === 'type' && isset($a['value'])) {
                    $input_type = strtolower((string)$a['value']); break;
                }
            }
            $session_val = (string)$lf->get_field_value($field);

            if ($tag_lc === 'textarea') {
                $tree['props']['text'] = $session_val;
            } elseif ($tag_lc === 'select' && ($field === 'billing_country'
                                              || preg_match('/^shipping_\d+_country$/', $field))) {
                // <select> bound to billing_country gets its <option> list
                // INJECTED by the server — 240+ countries are too many to put
                // in the tree at design time. Designer sees an empty select
                // in canvas; server replaces children with full option list
                // on render, marking the visitor\'s saved country as selected.
                if (!function_exists('db_value')) {
                    // Defensive — db helpers should always exist in widget render context.
                    return;
                }
                $current = $session_val;
                if ($current === '') {
                    $current = (string)db_value("SELECT code FROM countries WHERE default_selected = 1 ORDER BY id ASC LIMIT 1");
                }
                // Build child nodes: first an empty "Select…" option, then one per country.
                $opts = array(array(
                    'type'  => 'semantic',
                    'props' => array('tag' => 'option', 'text' => lang('Select...'),
                                     '_attrs' => array(array('name' => 'value', 'value' => ''))),
                    'children' => array(),
                ));
                foreach (_eo_country_rows() as $r) {
                    $attrs = array(array('name' => 'value', 'value' => $r['code']));
                    if ($r['code'] === $current) $attrs[] = array('name' => 'selected', 'value' => '');
                    $opts[] = array(
                        'type'  => 'semantic',
                        'props' => array('tag' => 'option', 'text' => $r['label'], '_attrs' => $attrs),
                        'children' => array(),
                    );
                }
                $tree['children'] = $opts;
                // Mark required attr so HTML5 validation blocks empty submit.
                $has_req = false;
                foreach ($tree['props']['_attrs'] as $a) {
                    if (is_array($a) && isset($a['name']) && $a['name'] === 'required') { $has_req = true; break; }
                }
                if (!$has_req) $tree['props']['_attrs'][] = array('name' => 'required', 'value' => '');
            } elseif ($tag_lc === 'input' && ($input_type === 'checkbox' || $input_type === 'radio')) {
                $val_attr = '1';
                foreach ($tree['props']['_attrs'] as $a) {
                    if (is_array($a) && isset($a['name']) && $a['name'] === 'value' && isset($a['value'])) {
                        $val_attr = (string)$a['value']; break;
                    }
                }
                $tree['props']['_attrs'] = array_values(array_filter($tree['props']['_attrs'], function ($a) {
                    return !(is_array($a) && isset($a['name']) && $a['name'] === 'checked');
                }));
                if ($session_val !== '' && $session_val === $val_attr) {
                    $tree['props']['_attrs'][] = array('name' => 'checked', 'value' => '');
                }
            } else {
                // text/email/tel/number/etc. + select (a select's options carry the pick)
                if ($tag_lc === 'select') pg_eo_select_pick($tree, $session_val);
                $found_val = false;
                foreach ($tree['props']['_attrs'] as $i => $a) {
                    if (is_array($a) && isset($a['name']) && $a['name'] === 'value') {
                        $tree['props']['_attrs'][$i]['value'] = $session_val;
                        $found_val = true; break;
                    }
                }
                if (!$found_val) {
                    $tree['props']['_attrs'][] = array('name' => 'value', 'value' => $session_val);
                }
            }
        }

        // Add data-pg-bind for designer canvas visibility (purely visual hint).
        $tree['props']['_attrs'] = array_values(array_filter($tree['props']['_attrs'], function ($a) {
            return !(is_array($a) && isset($a['name']) && $a['name'] === 'data-pg-bind');
        }));
        $tree['props']['_attrs'][] = array('name' => 'data-pg-bind', 'value' => 'eo:' . $field);
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $i => $_child) {
            _eo_apply_field_bindings($tree['children'][$i], $lf, $ship_rid, $renamed);
        }
    }
    if ($top) {
        if ($renamed) _eo_point_labels_at($tree, $renamed);
        _eo_name_unlabelled_controls($tree);
        pg_address_lengths_tree_stamp($tree);
        pg_address_phone_errors_tree_mark($tree, $lf);
    }
}

// A label's `for` comes from the binding's rid-less name (the designer's
// field picker and the default tree both write for="shipping_first_name"),
// while the walker renames the control it points at to
// shipping_<rid>_first_name: no label was tied to its field, so a screen
// reader read the shipping fields without names and a click on a label
// selected nothing. $renamed maps each old name to the new one; only
// labels of renamed fields move, the rest point where they did.
function _eo_point_labels_at(&$tree, array $renamed)
{
    if (!is_array($tree)) return;
    if (isset($tree['type'], $tree['props']['tag']) && $tree['type'] === 'semantic'
        && strtolower((string)$tree['props']['tag']) === 'label'
        && !empty($tree['props']['_attrs']) && is_array($tree['props']['_attrs'])) {
        foreach ($tree['props']['_attrs'] as $i => $a) {
            if (is_array($a) && ($a['name'] ?? '') === 'for' && isset($renamed[(string)($a['value'] ?? '')])) {
                $tree['props']['_attrs'][$i]['value'] = $renamed[(string)$a['value']];
            }
        }
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $i => $_child) {
            _eo_point_labels_at($tree['children'][$i], $renamed);
        }
    }
}

// The name a control without a visible label is read by: the cart line's
// quantity box, the offer code box and the gift card code box carry only a placeholder or nothing
// in the default tree and in trees saved from it. Keyed by the control's
// name; '' when it has none of these. A cart row's box takes the row's
// token, so it is read with its product (_eo_compute_item_tokens()).
function _eo_control_fallback_name($name)
{
    $name = (string)$name;
    if ($name === 'quantity[^^__item_id^^]') return '^^__item_qty_label^^';
    if (strpos($name, 'quantity[') === 0) return pg_sw_quantity_label();
    if ($name === 'special_offer_code') return lang('Special Offer Code');
    if ($name === 'gift_card_code') return lang('Gift card code');
    return '';
}

// The style a cart row's quantity box gets beside its own declarations $own:
// '' when they already hold its width. Bootstrap lets a box between two
// buttons shrink to nothing, and a narrow column then hides the number at a
// large text size. The floor holds three digits and is in em, so it grows
// with the text. A width in percent is a
// share of the cell and shrinks with it.
function _eo_quantity_box_floor($own = '')
{
    return preg_match('/(?:^|;)\s*(?:min-width\s*:|width\s*:(?!\s*[\d.]+%))/i', (string)$own) ? '' : 'min-width:4em';
}

// Writes that floor on a quantity box of the designer's tree.
function _eo_quantity_box_keep_room(&$props)
{
    $floor = _eo_quantity_box_floor((isset($props['inlineStyle']) ? (string)$props['inlineStyle'] : '') . ';' . _user_attr_value($props, 'style'));
    if ($floor === '') return;
    foreach ($props['_attrs'] as $i => $a) {
        if (!is_array($a) || strtolower((string)($a['name'] ?? '')) !== 'style') continue;
        $own = rtrim((string)($a['value'] ?? ''), '; ');
        $props['_attrs'][$i]['value'] = ($own === '' ? '' : $own . ';') . $floor;
        return;
    }
    $props['_attrs'][] = array('name' => 'style', 'value' => $floor);
}

// pg_cart_refused_qty_box() for a row of the express order: its box is so
// narrow between the two buttons that Bootstrap's error icon hides the
// number, so the red frame marks it alone.
function _eo_refused_qty_box($html, $name, $lf)
{
    if (!$lf->check_field_error($name)) return $html;
    $re = '~<input\b[^>]*\bname="' . preg_quote($name, '~') . '"[^>]*>~';
    return preg_replace_callback($re, function ($m) {
        $plain = 'background-image:none;padding-right:.5rem';
        $tag = preg_replace_callback('~\sstyle="([^"]*)"~', function ($s) use ($plain) {
            return ' style="' . rtrim($s[1], '; ') . ';' . $plain . '"';
        }, $m[0], 1, $count);
        return $count ? $tag : substr($tag, 0, 6) . ' style="' . $plain . '"' . substr($tag, 6);
    }, pg_cart_refused_qty_box($html, $name, $lf));
}

// Gives the quantity boxes room for their number, and gives the controls
// listed in _eo_control_fallback_name() an aria-label when they have no name
// yet: no aria-label or aria-labelledby of their own and no label in the tree
// pointing at their id.
function _eo_name_unlabelled_controls(&$tree)
{
    $fors = array();
    _eo_collect_label_targets($tree, $fors);
    _eo_name_unlabelled_walk($tree, $fors);
}

function _eo_collect_label_targets($tree, array &$fors)
{
    if (!is_array($tree)) return;
    if (isset($tree['type'], $tree['props']['tag']) && $tree['type'] === 'semantic'
        && strtolower((string)$tree['props']['tag']) === 'label'
        && !empty($tree['props']['_attrs']) && is_array($tree['props']['_attrs'])) {
        foreach ($tree['props']['_attrs'] as $a) {
            if (is_array($a) && ($a['name'] ?? '') === 'for' && (string)($a['value'] ?? '') !== '') {
                $fors[(string)$a['value']] = true;
            }
        }
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $_child) {
            _eo_collect_label_targets($_child, $fors);
        }
    }
}

function _eo_name_unlabelled_walk(&$tree, array $fors)
{
    if (!is_array($tree)) return;
    if (isset($tree['type'], $tree['props']['tag']) && $tree['type'] === 'semantic'
        && in_array(strtolower((string)$tree['props']['tag']), array('input', 'select', 'textarea'), true)) {
        $attrs = (isset($tree['props']['_attrs']) && is_array($tree['props']['_attrs'])) ? $tree['props']['_attrs'] : array();
        $name = '';
        $named = false;
        foreach ($attrs as $a) {
            if (!is_array($a)) continue;
            $an = (string)($a['name'] ?? '');
            if ($an === 'name') $name = (string)($a['value'] ?? '');
            if (($an === 'aria-label' || $an === 'aria-labelledby') && trim((string)($a['value'] ?? '')) !== '') $named = true;
        }
        $id = isset($tree['props']['id']) ? (string)$tree['props']['id'] : '';
        if ($id !== '' && isset($fors[$id])) $named = true;
        $fallback = $named ? '' : _eo_control_fallback_name($name);
        if ($fallback !== '') {
            $tree['props']['_attrs'] = array_values(array_filter($attrs, function ($a) {
                return !(is_array($a) && ($a['name'] ?? '') === 'aria-label');
            }));
            $tree['props']['_attrs'][] = array('name' => 'aria-label', 'value' => $fallback);
        }
        if (strpos($name, 'quantity[') === 0) _eo_quantity_box_keep_room($tree['props']);
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $i => $_child) {
            _eo_name_unlabelled_walk($tree['children'][$i], $fors);
        }
    }
}

// ── Designer bindings: pre-fill `value=""` on real <input>/<select>/<textarea>
// Walks the tree. For every semantic node whose tag is one of the form
// inputs AND whose `name` attribute matches a known express-order field,
// override the `value` attribute with the current session/liveform value.
// This is what makes the designer's real form elements actually behave like
// a working form: prior submissions round-trip, defaults appear, the
// visitor's typed input isn't wiped on validation failure.
//
// Whitelist of known names — same set used by submit_order.php / express_order.php.
// Anything outside this list is left untouched so designers can add their
// own custom fields freely.
function _eo_known_input_names()
{
    static $names = null;
    if ($names !== null) return $names;
    $names = array_flip(array(
        'billing_salutation','billing_first_name','billing_last_name','billing_company',
        'billing_address_1','billing_address_2','billing_city','billing_state',
        'billing_zip_code','billing_phone_number','billing_email_address',
        'billing_fax_number','custom_field_1','custom_field_2','po_number',
        'special_offer_code','gift_card_code','referral_source','identitynumber',
        'notes','tax_exempt','opt_in','opt_in_sms','agree_terms','update_contact',
        'tax_number','tax_office','billing_same_as_shipping',
        'card_number','expiration','card_verification_number',
        // The checkout documents' acceptance boxes (pg_legal_documents_inject()
        // adds its own pair only to a page that draws neither) and the
        // optional KVKK consent box.
        'legal_preinfo','legal_contract','legal_kvkk',
        // payment_method/installment are NOT pre-filled here — they're set by
        // their own dedicated section renderers (radio/installment selector).
    ));
    return $names;
}

// Match shipping_<rid>_<field> dynamically — the rid is unknown until
// runtime (ship_to row id), so we can\'t hard-code the full name in the
// static list. Returns true for any name matching that pattern.
function _eo_is_known_input_name($name)
{
    $names = _eo_known_input_names();
    if (isset($names[$name])) return true;
    // Shipping fields after rid rewrite: shipping_<int>_<field>
    if (preg_match('/^shipping_\d+_([a-z_0-9]+)$/', $name, $m)) {
        $valid_suffixes = array(
            'salutation','first_name','last_name','company',
            'address_1','address_2','city','district','state','zip_code','country',
            'phone_number','email_address','address_type','arrival_date','shipping_method',
        );
        return in_array($m[1], $valid_suffixes, true);
    }
    return false;
}

function _eo_prefill_input_values_in_tree(&$tree, $lf)
{
    if (!is_array($tree)) return;
    if (isset($tree['type']) && $tree['type'] === 'semantic'
        && isset($tree['props']['tag'])
        && in_array(strtolower((string)$tree['props']['tag']), array('input','select','textarea'), true)
        && !empty($tree['props']['_attrs']) && is_array($tree['props']['_attrs'])) {

        // Pull `name` AND `type` attributes from the _attrs list.
        $name = '';
        $input_type = '';
        foreach ($tree['props']['_attrs'] as $a) {
            if (!is_array($a) || !isset($a['name'])) continue;
            if ($a['name'] === 'name' && isset($a['value'])) $name = (string)$a['value'];
            if ($a['name'] === 'type' && isset($a['value'])) $input_type = strtolower((string)$a['value']);
        }
        if ($name !== '' && _eo_is_known_input_name($name)) {
            $session_val = (string)$lf->get_field_value($name);
            $tag_lc = strtolower((string)$tree['props']['tag']);

            if ($tag_lc === 'textarea') {
                // <textarea>'s value lives as inner TEXT, not a value="" attr.
                // The `semantic` renderer reads props.text for this.
                $tree['props']['text'] = $session_val;
            } elseif ($tag_lc === 'input' && ($input_type === 'checkbox' || $input_type === 'radio')) {
                // Checkbox / radio: session "1" (or matching value) → checked.
                // Find the input's `value` attr to compare against.
                $input_value = '1';
                foreach ($tree['props']['_attrs'] as $a) {
                    if (is_array($a) && isset($a['name']) && $a['name'] === 'value' && isset($a['value'])) {
                        $input_value = (string)$a['value']; break;
                    }
                }
                // Drop any pre-existing `checked` attr, re-add only if session matches.
                $tree['props']['_attrs'] = array_values(array_filter($tree['props']['_attrs'], function ($a) {
                    return !(is_array($a) && isset($a['name']) && $a['name'] === 'checked');
                }));
                if ($session_val !== '' && $session_val === $input_value) {
                    $tree['props']['_attrs'][] = array('name' => 'checked', 'value' => '');
                }
            } else {
                // <input> (text/email/tel/etc.) or <select> — override `value` attr.
                if ($tag_lc === 'select') pg_eo_select_pick($tree, $session_val);
                $found = false;
                foreach ($tree['props']['_attrs'] as $i => $a) {
                    if (is_array($a) && isset($a['name']) && $a['name'] === 'value') {
                        $tree['props']['_attrs'][$i]['value'] = $session_val;
                        $found = true; break;
                    }
                }
                if (!$found) {
                    $tree['props']['_attrs'][] = array('name' => 'value', 'value' => $session_val);
                }
            }
        }
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $i => $_child) {
            _eo_prefill_input_values_in_tree($tree['children'][$i], $lf);
        }
    }
}

// ── Designer bindings: default tree for "Varsayılan Düzeni Yükle" button ────
// Mirrors the monolithic layout so designers who load defaults see exactly
// what they saw before — they can then reorder, restyle, wrap. The tree
// uses `block` + `content` types only (no proprietary widgets) so it's
// readable in the designer's tree view and editable with the standard prop
// panel. Each section is a `<section class="pg-eo-section ...">` wrapper
// with a heading + a child `<div>` carrying `_bindings.eo_section='X'`.
// Designers can delete the heading, change the wrapper, etc.
// Internal helper used by both `_eo_default_designer_tree()` and other
// designer-related code paths to build semantic / input / label / field
// nodes without retyping the full array shape every time. Kept at file
// scope so multiple builders can reuse.
function _eo_sem($tag, $cssClass = '', $childrenOrText = null, $extra = array())
{
    $props = array('tag' => $tag);
    if ($cssClass !== '') $props['cssClass'] = $cssClass;
    $attrs = isset($extra['attrs']) ? (array)$extra['attrs'] : array();
    if (!empty($extra['style'])) $attrs[] = array('name' => 'style', 'value' => $extra['style']);
    if (!empty($extra['href']))  $attrs[] = array('name' => 'href',  'value' => $extra['href']);
    if (!empty($attrs)) $props['_attrs'] = $attrs;
    if (!empty($extra['bindings'])) $props['_bindings'] = $extra['bindings'];
    $children = array();
    if (is_string($childrenOrText)) {
        $props['text'] = $childrenOrText;
    } elseif (is_array($childrenOrText)) {
        $children = $childrenOrText;
    }
    return array('type' => 'semantic', 'props' => $props, 'children' => $children);
}

/**
 * Whether the express order's layout lacks the gift card code box a store
 * that accepts gift cards needs: no control bound to gift_card_code or named
 * so. A box the design shows only at times counts as a box. Pure.
 *
 * @param mixed $tree      the layout, before its hidden parts are left out
 * @param bool  $accepted  the store takes gift cards (ECOMMERCE_GIFT_CARD)
 * @return bool
 */
function pg_eo_gift_card_box_wanted($tree, $accepted)
{
    return $accepted && is_array($tree) && !_pg_eo_tree_any($tree, function ($node) {
        return _pg_eo_control_name($node) === 'gift_card_code';
    });
}

/**
 * Put the gift card code box into the tree about to be drawn: right after
 * the offer code's block, without one above the totals, else above the
 * button that sends the order. Runs after the visibility pass, so the place
 * is one that is drawn, and before the field and action bindings, which wire
 * the box. Pure.
 *
 * @param array $tree the copy being drawn, never the saved one
 */
function pg_eo_add_gift_card_box(&$tree)
{
    if (!is_array($tree)) return;
    $list = !_pg_eo_tree_any($tree, function ($node) {
        return pg_sw_list_is_sourced($node) && $node['props']['source'] === 'checkout.gift_cards';
    });
    $is_offer = function ($node) { return _pg_eo_control_name($node) === 'special_offer_code'; };
    $is_total = function ($node) {
        $b = isset($node['props']['_bindings']) && is_array($node['props']['_bindings']) ? $node['props']['_bindings'] : array();
        return ($b['section'] ?? '') === 'eo_totals'
            || preg_match('/^__cart_(subtotal|discount|tax|shipping|gift_card_discount|surcharge|total)/', (string)($b['text'] ?? '')) === 1;
    };
    $is_purchase = function ($node) { return ($node['props']['_bindings']['action'] ?? '') === 'eo_submit_purchase'; };

    foreach (array(array($is_offer, true), array($is_total, false), array($is_purchase, false)) as $place) {
        $path = _pg_eo_block_path($tree, $place[0]);
        if (!$path) continue;
        $at = array_pop($path);
        $parent = &$tree;
        foreach ($path as $i) $parent = &$parent['children'][$i];
        $block = $parent['children'][$at];
        // The offer code's card gets a card beside it.
        $as_card = $place[1] && in_array('card', explode(' ', (string)($block['props']['cssClass'] ?? '')), true);
        // A cart table that ends in the totals is one block with its lines.
        $after = $place[1] || ($place[0] === $is_total && _pg_eo_tree_any($block, function ($node) {
            return _pg_eo_control_name($node) !== null || ($node['type'] ?? '') === 'loop_area';
        }));
        array_splice($parent['children'], $at + ($after ? 1 : 0), 0, array(pg_eo_gift_card_box($as_card, $list)));
        return;
    }
    if (!isset($tree['children']) || !is_array($tree['children'])) $tree['children'] = array();
    $tree['children'][] = pg_eo_gift_card_box(false, $list);
}

/**
 * The gift card code box: the place of the "Use my store credit" box
 * (pg_eo_store_credit_html()), the code with its Apply button, which sends the
 * form as an update, and the cards applied to the order, each with a link
 * that takes it off. Twin of the block in _buildExpressOrderStarterTree()
 * in style_designer.src.js.
 *
 * @param bool $as_card  in a card with a heading, as the starter's other parts;
 *                       else under a label
 * @param bool $list     with the applied cards
 * @return array node
 */
function pg_eo_gift_card_box($as_card, $list)
{
    $credit = _eo_sem('div', '', null, array('bindings' => array('section' => 'eo_store_credit')));
    $kids = array(
        _eo_sem('div', 'input-group', array(
            _eo_sem('input', 'form-control', null, array(
                'attrs' => array(
                    array('name' => 'type',         'value' => 'text'),
                    array('name' => 'value',        'value' => ''),
                    array('name' => 'placeholder',  'value' => lang('Enter your code if you have one')),
                    array('name' => 'maxlength',    'value' => '50'),
                    array('name' => 'autocomplete', 'value' => 'off'),
                ),
                'bindings' => array('eo_field' => 'gift_card_code'),
            )),
            _eo_sem('button', 'btn btn-outline-primary', lang('Apply'), array('bindings' => array('action' => 'eo_submit_update'))),
        )),
    );
    if ($list) {
        // Without the amounts: the summary's gift card row gives what the
        // cards pay, and follows a shipping method picked on the page.
        $kids[] = _eo_sem('ul', 'list-unstyled small mb-0', array(
            array('type' => 'loop_area', 'props' => array('source' => 'checkout.gift_cards'), 'children' => array(
                _eo_sem('li', 'd-flex justify-content-between gap-2 mt-2', array(
                    _eo_sem('span', '', '************1234', array('bindings' => array('text' => '__gift_card_code'))),
                    _eo_sem('a', '', lang('Remove'), array(
                        'attrs'    => array(array('name' => 'href', 'value' => '#')),
                        'bindings' => array('href' => '__gift_card_remove_url'),
                    )),
                )),
            )),
        ));
    }
    $shown = array('bindings' => array('eo_visible_if' => 'has_gift_card_code'));
    if (!$as_card) {
        array_unshift($kids, _eo_sem('label', 'form-label small fw-semibold', lang('Gift card code'),
            array('attrs' => array(array('name' => 'for', 'value' => 'gift_card_code')))));
        array_unshift($kids, $credit);
        return _eo_sem('div', 'mb-3', $kids, $shown);
    }
    array_unshift($kids, $credit);
    return _eo_sem('div', 'card mb-3', array(
        _eo_sem('div', 'card-header', array(_eo_sem('h2', 'h6 mb-0 fw-semibold', lang('Gift card code')))),
        _eo_sem('div', 'card-body', $kids),
    ), $shown);
}

/**
 * The "Use my store credit" box of the designed page, the built-in checkout's
 * own (pg_credit_checkout_box_html()). '' without credit, and on an order with
 * nothing to pay today, such as a subscription that starts later, unless a
 * shipping cost can still come.
 *
 * @param array $box             pg_credit_checkout_box()
 * @param int   $due             the total before the applied cards, minor units:
 *                               the box stays when the credit pays all of it
 * @param bool  $needs_shipping  the order has something to ship
 * @return string HTML
 */
function pg_eo_store_credit_html(array $box, $due, $needs_shipping)
{
    if (((int) $due <= 0) && !$needs_shipping) return '';
    return pg_credit_checkout_box_html($box, 'btn btn-sm btn-outline-secondary', array(
        'box'   => 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-3',
        'label' => 'form-check mb-0',
        'input' => 'form-check-input',
    ));
}

/**
 * Whether the layout lacks a place for the store credit box there is to draw.
 * A place the design shows only at times counts as one. Pure.
 *
 * @param mixed  $tree  the layout, before its hidden parts are left out
 * @param string $html  pg_eo_store_credit_html()
 * @return bool
 */
function pg_eo_store_credit_wanted($tree, $html)
{
    return ($html !== '') && is_array($tree) && !_pg_eo_tree_any($tree, function ($node) {
        return ($node['props']['_bindings']['section'] ?? '') === 'eo_store_credit';
    });
}

/**
 * Put the store credit box into the tree about to be drawn, above the gift
 * card code and its label. A tree that got the gift card box just now has the
 * place already; one that draws no gift card code hides it by its design, and
 * the credit box with it. Runs after pg_eo_add_gift_card_box(). Pure.
 *
 * @param array $tree the copy being drawn, never the saved one
 */
function pg_eo_add_store_credit(&$tree)
{
    if (!pg_eo_store_credit_wanted($tree, '1')) return;
    $is_code = function ($node) { return _pg_eo_control_name($node) === 'gift_card_code'; };
    $path = _pg_eo_block_path($tree, $is_code, true);
    if (!$path) return;
    $at = array_pop($path);
    $parent = &$tree;
    foreach ($path as $i) $parent = &$parent['children'][$i];
    if ($at > 0 && strtolower((string)($parent['children'][$at - 1]['props']['tag'] ?? '')) === 'label') $at--;
    array_splice($parent['children'], $at, 0, array(_eo_sem('div', '', null, array('bindings' => array('section' => 'eo_store_credit')))));
}

// Whether $match holds for the node or one inside it.
function _pg_eo_tree_any($node, $match)
{
    if (!is_array($node)) return false;
    if ($match($node)) return true;
    foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
        if (_pg_eo_tree_any($child, $match)) return true;
    }
    return false;
}

// The field a control stands for, from its binding or its name ('' for one
// with neither); null for a node that is no box to fill in.
function _pg_eo_control_name($node)
{
    if (($node['type'] ?? '') !== 'semantic'
        || !in_array(strtolower((string)($node['props']['tag'] ?? '')), array('input', 'select', 'textarea'), true)) return null;
    $field = (string)($node['props']['_bindings']['eo_field'] ?? '');
    if ($field !== '') return $field;
    foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $attr) {
        if (is_array($attr) && ($attr['name'] ?? '') === 'name') return (string)($attr['value'] ?? '');
    }
    return '';
}

// The child indexes leading to the block of the first node $match holds for:
// the widest part around it with nothing else a visitor fills in, sends or
// reads from the server, and never a part of a table or a list. $near: only
// the wrapper the control shares with its button. Null when there is no such
// node.
function _pg_eo_block_path($tree, $match, $near = false)
{
    $find = function ($node) use (&$find, $match) {
        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $i => $child) {
            if (!is_array($child)) continue;
            if ($match($child)) return array($i);
            $rest = $find($child);
            if ($rest !== null) return array_merge(array($i), $rest);
        }
        return null;
    };
    $path = $find($tree);
    if ($path === null) return null;

    $nodes = array();
    $node = $tree;
    foreach ($path as $i) $nodes[] = $node = $node['children'][$i];

    $other = function ($node) use ($match) {
        return !$match($node) && (_pg_eo_control_name($node) !== null || ($node['type'] ?? '') === 'loop_area'
            || !empty($node['props']['_bindings']['section'])
            || ($node['props']['_bindings']['action'] ?? '') === 'eo_submit_purchase');
    };
    // A control keeps what stands beside it in its own wrapper, its button.
    $depth = count($nodes) - 1;
    if ($depth > 0 && _pg_eo_control_name($nodes[$depth]) !== null && !($near && _pg_eo_tree_any($nodes[$depth - 1], $other))) $depth--;
    while ($depth > 0) {
        $tag = strtolower((string)($nodes[$depth]['props']['tag'] ?? ''));
        $inner = in_array($tag, array('td', 'th', 'tr', 'tbody', 'thead', 'tfoot', 'li', 'dt', 'dd'), true);
        if (!$inner && ($near || _pg_eo_tree_any($nodes[$depth - 1], $other))) break;
        $depth--;
    }
    return array_slice($path, 0, $depth + 1);
}

// The words of a translated sentence before and after the {var:1} a link
// takes the place of. Each language puts the link where its grammar wants
// it, so a label built of text, link, text follows one translated sentence
// instead of fixing the order in pieces translated apart. Twin of
// _eoSentenceAround() in the JS starter tree.
function _eo_sentence_around($sentence)
{
    $parts = explode('{var:1}', (string)$sentence, 2);
    return array(trim($parts[0]), isset($parts[1]) ? trim($parts[1]) : '');
}

function _eo_default_designer_tree()
{
    // ── Local builder helpers ───────────────────────────────────────────────
    $sem = function () { return call_user_func_array('_eo_sem', func_get_args()); };
    // Section anchor — empty div carrying a backend section binding. Replaces
    // its children with the live HTML from PHP at render time.
    $bind = function ($section, $cssClass = '') use ($sem) {
        return $sem('div', $cssClass, null, array('bindings' => array('section' => 'eo_' . $section)));
    };
    // Real form input — bound via `_bindings.eo_field` so designer can swap
    // <input> for <select> while the binding survives (server reads the
    // binding and injects name/id/value attrs). Designer also sees the
    // binding label in the property panel\'s "Bind Data" dropdown.
    // $required:    real HTML5 `required` attribute (browser enforces on submit).
    // $cc_required: emits `data-pg-cc-required` instead — the widget JS
    //               (pg-eo-cc-fields toggler) flips this to real `required`
    //               only when the CC fields are visible. Prevents "An invalid
    //               form control with name=X is not focusable" silent-block.
    $input = function ($eo_field, $type, $placeholder = '', $cssClass = 'form-control', $required = false, $cc_required = false, $extra_attrs = array()) use ($sem) {
        $attrs = array(
            array('name' => 'type',  'value' => $type),
            array('name' => 'value', 'value' => ''),
        );
        if ($placeholder !== '') $attrs[] = array('name' => 'placeholder',        'value' => $placeholder);
        if ($required)           $attrs[] = array('name' => 'required',           'value' => '');
        if ($cc_required)        $attrs[] = array('name' => 'data-pg-cc-required','value' => '1');
        foreach ($extra_attrs as $extra_attr) $attrs[] = $extra_attr;
        return $sem('input', $cssClass, null, array('attrs' => $attrs, 'bindings' => array('eo_field' => $eo_field)));
    };
    // A required field says so before the visitor tries to send the form:
    // the label carries a red asterisk (its own node, so a designer can
    // restyle or drop it), and the card opens with a line explaining it.
    $label = function ($for, $text, $required = false) use ($sem) {
        $node = $sem('label', 'form-label small fw-semibold', $text,
            array('attrs' => array(array('name' => 'for', 'value' => $for))));
        if ($required) {
            $node['children'][] = $sem('span', 'text-danger ms-1', '*',
                array('attrs' => array(array('name' => 'aria-hidden', 'value' => 'true'))));
        }
        return $node;
    };
    $required_note = function ($visible_if = '') use ($sem) {
        $extra = array('attrs' => array());
        if ($visible_if !== '') $extra['bindings'] = array('eo_visible_if' => $visible_if);
        return $sem('p', 'small text-body-secondary mb-3', lang('Fields marked with * are required.'), $extra);
    };
    $field = function ($colClass, $labelText, $eo_field, $type = 'text', $placeholder = '', $required = false, $cc_required = false) use ($sem, $input, $label) {
        // Label still gets the * for CC fields (visual signal to user) even
        // though the underlying `required` is delayed until CC is selected.
        $show_star = $required || $cc_required;
        return $sem('div', $colClass, array($label($eo_field, $labelText, $show_star), $input($eo_field, $type, $placeholder, 'form-control', $required, $cc_required)));
    };

    // ── Totals row helper (one <tr> with label + token-bound value cell).
    // The value cell uses _bindings.text='X' so _apply_bindings overrides
    // ── Granular totals row ──────────────────────────────────────────────
    // Each row is a separate <tr> with THREE bindable parts:
    //   1. CONTAINER <tr> — `_bindings.eo_visible_if='<flag>'`. When the
    //      backend flag is FALSE the whole row is removed from the tree
    //      before render. Example: Discount row hides on orders with no
    //      discount; Tax row hides when ECOMMERCE_TAX is off.
    //   2. LABEL <span> — plain designer-editable text. Default localised
    //      via lang(); designer overrides by editing inline. NOT data-bound
    //      (the label IS the designer\'s content — no backend value to
    //      surface). Wrapping in a span instead of putting text directly
    //      on the <th> means designer can style label + cell padding
    //      independently.
    //   3. VALUE <span> — `_bindings.text='<token>'`. Backend replaces
    //      with the live formatted value (e.g. "₺123,45"). Designer sees
    //      a placeholder preview ("₺0,00") on canvas.
    //
    // Designer can still DELETE entire rows from the tree. Visibility
    // bindings are an ADDITIONAL layer for backend-driven hiding without
    // losing the row from the tree.
    //
    // $visibleIf: empty = always visible. Otherwise must be one of:
    //   has_discount, has_tax, has_shipping_cost, has_gift_card,
    //   has_surcharge, has_installment_fee — see _eo_vis_ctx for the
    //   full registry.
    $tot_row = function ($label, $token, $visibleIf = '', $trCss = '', $tdCss = 'text-end pe-0', $valueSpanCss = '', $preview = null)
                use ($sem) {
        // Written the way the site writes money ("₺0,00" / "$0.00").
        if ($preview === null) $preview = pg_money_text(0);
        $tr_extra = array();
        if ($visibleIf !== '') $tr_extra['bindings'] = array('eo_visible_if' => $visibleIf);
        return $sem('tr', $trCss, array(
            $sem('th', 'ps-0 fw-normal text-muted', array(
                $sem('span', 'pg-eo-tot-label', $label),
            )),
            $sem('td', $tdCss, array(
                $sem('span', 'pg-eo-tot-value ' . $valueSpanCss, $preview,
                     array('bindings' => array('text' => $token))),
            )),
        ), $tr_extra);
    };

    // Installment fee row — hidden initially via inline style, JS toggles
    // display:none on the live element when the visitor picks a plan with
    // a non-zero fee. We do NOT use eo_visible_if here: that walker
    // REMOVES the node from the tree before render, so the JS would have
    // nothing to surface. Keeping the row always-present-but-hidden lets
    // the BIN-lookup → installment-fetcher script reveal it on demand.
    $installment_fee_row = $sem('tr', 'pg-eo-installment-fee-row', array(
        $sem('th', 'ps-0 fw-normal text-warning', array(
            $sem('span', 'pg-eo-tot-label', lang('Instalment Fee')),
        )),
        $sem('td', 'text-end pe-0 text-warning', array(
            $sem('span', 'pg-eo-tot-value pg-eo-installment-fee-value', pg_money_text(0)),
        )),
    ), array('style' => 'display:none'));

    // ── Card wrapper helper — Bootstrap card with header + body for each
    // semantic section. Designer gets consistent visual containers.
    $card = function ($title, $bodyChildren, $cardCss = 'mb-3') use ($sem) {
        return $sem('div', 'card ' . $cardCss, array(
            $sem('div', 'card-header', array(
                $sem('h2', 'h6 mb-0 fw-semibold', $title),
            )),
            $sem('div', 'card-body', $bodyChildren),
        ));
    };

    // ── Checkbox + label helper (Bootstrap form-check pattern) ──
    // Bound via _bindings.eo_field so the form-check stays wired after a
    // designer swap (e.g. checkbox → switch). Server reads the binding,
    // injects name/id/value attrs, sets `checked` if session matches.
    //
    // $visibleIf: optional eo_visible_if condition (evaluated by
    // _eo_apply_visibility_bindings). When the condition is false the
    // container is REMOVED from the tree before render — designer sees the
    // element on canvas, but it never reaches the visitor when the gate is
    // closed. Used for tax_exempt which only shows when the site has both
    // ECOMMERCE_TAX and ECOMMERCE_TAX_EXEMPT enabled.
    $check_row = function ($eo_field, $label_text, $extraCss = 'mb-2', $visibleIf = '') use ($sem) {
        $extra = array();
        if ($visibleIf !== '') $extra['bindings'] = array('eo_visible_if' => $visibleIf);
        return $sem('div', 'form-check ' . $extraCss, array(
            $sem('input', 'form-check-input', null, array(
                'attrs' => array(
                    array('name' => 'type',  'value' => 'checkbox'),
                    array('name' => 'value', 'value' => '1'),
                ),
                'bindings' => array('eo_field' => $eo_field),
            )),
            $sem('label', 'form-check-label small', $label_text,
                 array('attrs' => array(array('name' => 'for', 'value' => $eo_field)))),
        ), $extra);
    };

    // ── Checkout document row ──
    // A required checkbox whose label links to the document filled from the
    // visitor's cart; the link's address comes from its binding
    // (__legal_<type>_url), so the tree carries no path.
    $legal_row = function ($type, $sentence, $link_text) use ($sem) {
        $field = 'legal_' . $type;
        list($before, $after) = _eo_sentence_around($sentence);
        $label = array();
        if ($before !== '') $label[] = $sem('span', '', $before);
        $label[] = $sem('a', '', $link_text, array(
            'attrs' => array(
                array('name' => 'href',   'value' => '#'),
                array('name' => 'target', 'value' => '_blank'),
                array('name' => 'rel',    'value' => 'noopener'),
            ),
            'bindings' => array('href' => '__legal_' . $type . '_url'),
        ));
        if ($after !== '') $label[] = $sem('span', '', $after);
        return $sem('div', 'form-check mb-2', array(
            $sem('input', 'form-check-input', null, array(
                'attrs' => array(
                    array('name' => 'type',     'value' => 'checkbox'),
                    array('name' => 'value',    'value' => '1'),
                    array('name' => 'required', 'value' => ''),
                ),
                'bindings' => array('eo_field' => $field),
            )),
            $sem('label', 'form-check-label small', $label,
                 array('attrs' => array(array('name' => 'for', 'value' => $field)))),
        ));
    };

    // ── KVKK lines ──
    // The sentence linking the store's notice page (__legal_kvkk_notice_url)
    // and the explicit consent box labelled with the store's sentence
    // (__legal_kvkk_consent_html), each while the store has set it. The box
    // is never required: consent cannot be a condition of the order. The
    // pg-legal-kvkk class tells pg_legal_documents_inject() the page has
    // the lines, so it adds none.
    $kvkk_block = function () use ($sem) {
        list($before, $after) = _eo_sentence_around(lang('How your personal data is processed is explained in {var:1}'));
        $notice = array();
        if ($before !== '') $notice[] = $sem('span', '', $before);
        $notice[] = $sem('a', '', lang('the Personal Data Notice'), array(
            'attrs' => array(
                array('name' => 'href',   'value' => '#'),
                array('name' => 'target', 'value' => '_blank'),
                array('name' => 'rel',    'value' => 'noopener'),
            ),
            'bindings' => array('href' => '__legal_kvkk_notice_url'),
        ));
        if ($after !== '') $notice[] = $sem('span', '', $after);
        return $sem('div', 'pg-legal-kvkk mb-2', array(
            $sem('p', 'pg-legal-kvkk-notice small mb-2', $notice,
                 array('bindings' => array('eo_visible_if' => 'has_legal_kvkk_notice'))),
            $sem('div', 'form-check mb-2', array(
                $sem('input', 'form-check-input', null, array(
                    'attrs' => array(
                        array('name' => 'type',  'value' => 'checkbox'),
                        array('name' => 'value', 'value' => '1'),
                    ),
                    'bindings' => array('eo_field' => 'legal_kvkk'),
                )),
                $sem('label', 'form-check-label small', lang('I consent to the processing of my personal data'), array(
                    'attrs'    => array(array('name' => 'for', 'value' => 'legal_kvkk')),
                    'bindings' => array('text' => '__legal_kvkk_consent_html'),
                )),
            ), array('bindings' => array('eo_visible_if' => 'has_legal_kvkk_consent'))),
        ), array('bindings' => array('eo_visible_if' => 'has_legal_kvkk')));
    };

    // ── Textarea helper ──
    $textarea = function ($eo_field, $rows, $placeholder = '') use ($sem) {
        return $sem('textarea', 'form-control', null, array(
            'attrs' => array(
                array('name' => 'rows',        'value' => (string)$rows),
                array('name' => 'placeholder', 'value' => $placeholder),
            ),
            'bindings' => array('eo_field' => $eo_field),
        ));
    };

    // ── Root tree ───────────────────────────────────────────────────────────
    return array(
        'type'  => 'root',
        'props' => array(),
        'children' => array(

            // ----- NO errors / notices band here on purpose.
            // The widget already carries a `messages` content node ("PHP
            // Messages") fed by the SAME liveform, so having both printed
            // every error twice. The messages node is the general mechanism
            // (shared by every system widget, movable and stylable by the
            // designer), so it is the single source; the renderer blanks the
            // `errors_notices` section whenever a messages node exists.

            // ----- Upsell offers band — Bootstrap alerts from view_offers.php
            // (e.g. "Spend ₺100 more, get free shipping"). Empty when no
            // qualifying offers — designer sees an invisible marker but the
            // section is still in the tree for when an offer triggers.
            // (Also dropped col-12 prefix — same reasoning as above.)
            $bind('upsell_offers', 'mb-2 pg-eo-upsell-anchor'),

            // ----- Main 2-column grid (8/4 split at sm+).
            // Designer canvas iframe is often narrower than the 768px md
            // breakpoint after the property-panel/tree-panel take their
            // share — col-md was still dropping the sidebar below on real
            // workstations. sm (576px) keeps side-by-side everywhere the
            // canvas could reasonably be used.
            $sem('div', 'row g-3 pg-eo-grid', array(

                // ╭───────────── LEFT COLUMN ────────────────────────────╮
                $sem('div', 'col-12 col-sm-8', array(

                    // ┌── CARD: cart summary ("Sepetiniz") ──────────────┐
                    // Bootstrap card wrapper. Dark-theme friendly: bg-body
                    // (not bg-white) on header so it inherits theme bg.
                    // Body uses p-0 so the table flushes to the card edge.
                    // Saved cart link sits INSIDE the body, above the table.
                    $sem('div', 'card mb-3 pg-eo-cart', array(
                        $sem('div', 'card-header d-flex justify-content-between align-items-center', array(
                            $sem('h2', 'h6 mb-0 fw-semibold', lang('Your cart')),
                        )),
                        $sem('div', 'card-body p-0', array(
                            // Saved-cart link appears inside the cart body
                            // (when the order has a reference_code) — same
                            // alert pattern as the legacy /sepet layout.
                            $bind('saved_cart_link', 'p-3 pb-0 pg-eo-saved-cart-anchor'),
                            // Responsive stacking below lg — Bootstrap-only
                            // equivalent of the legacy `table.mobile_stacked`
                            // media query (livesite.src.css:490). The four
                            // right-hand columns are pinned at 7+8+8+3 = 26rem;
                            // in the 8/4 grid the cart card is about 460px wide
                            // at md, which left the picture and description a
                            // sliver and wrapped the quantity stepper, so the
                            // table starts at lg. `table-responsive` can't help
                            // — the table never overflows, it just compresses.
                            // The header row, not the <thead>, carries the
                            // breakpoint classes: Bootstrap has no
                            // table-header-group utility, so a `d-none` thead
                            // stayed hidden at every width. Below lg each
                            // stacked value carries its own label (`d-lg-none`).
                            // MUST stay in lockstep with _buildExpressOrderStarterTree()
                            // in style_designer.js (the "Load Default Layout" twin).
                            $sem('div', 'table-responsive', array(
                                $sem('table', 'table align-middle mb-0', array(
                                    $sem('thead', '', array(
                                        $sem('tr', 'd-none d-lg-table-row', array(
                                            $sem('th', 'text-muted small ps-3', lang('Item')),
                                            $sem('th', 'text-muted small text-end', lang('Quantity'), array('style' => 'width:7rem')),
                                            $sem('th', 'text-muted small text-end', lang('Unit Price'),  array('style' => 'width:8rem')),
                                            $sem('th', 'text-muted small text-end', lang('Amount'),  array('style' => 'width:8rem')),
                                            $sem('th', '', '',         array('style' => 'width:3rem')),
                                        )),
                                    )),
                                    $sem('tbody', '', array(
                                        array(
                                            'type'  => 'loop_area',
                                            'props' => array(),
                                            'children' => array(
                                                // border-bottom separates stacked rows on
                                                // mobile, where cell borders stop reading
                                                // as a single row.
                                                $sem('tr', 'd-block d-lg-table-row border-bottom', array(
                                                    // Item cell: image + short description + full description.
                                                    // EACH element is independent + data-binding driven —
                                                    // designer can delete any of them, replace with a different
                                                    // element type, and re-bind from the data binding menu.
                                                    // No magic CSS classes; layout uses ONLY Bootstrap utilities.
                                                    $sem('td', 'ps-3 d-block d-lg-table-cell', array(
                                                        $sem('div', 'd-flex gap-3 align-items-start', array(
                                                            // Image — real <img> with src bound to __item_image.
                                                            array('type' => 'semantic', 'props' => array(
                                                                'tag' => 'img',
                                                                'cssClass' => 'rounded border',
                                                                '_attrs' => array(
                                                                    array('name' => 'alt',   'value' => ''),
                                                                    array('name' => 'style', 'value' => 'width:64px;height:64px;object-fit:cover;flex:0 0 auto'),
                                                                    array('name' => 'loading', 'value' => 'lazy'),
                                                                ),
                                                                '_bindings' => array('src' => '__item_image'),
                                                            ), 'children' => array()),
                                                            $sem('div', 'flex-grow-1 min-width-0', array(
                                                                // Short description — real <p> with text binding.
                                                                $sem('p', 'fw-semibold mb-1', lang('Sample Product Name'), array('bindings' => array('text' => '__item_short_description'))),
                                                                // Full description — real <p> with text binding.
                                                                $sem('p', 'small text-muted mb-0', lang('A sample product description — short and clear.'), array('bindings' => array('text' => '__item_summary'))),
                                                                $sem('p', 'pg-hide-if-empty small fw-semibold mb-0', lang('Pre-order'), array('bindings' => array('text' => '__item_preorder_label'))),
                                                                $sem('p', 'pg-hide-if-empty small text-muted mb-0', lang('Maximum for one customer'), array('bindings' => array('text' => '__item_customer_quantity_label'))),
                                                            )),
                                                        )),
                                                    )),
                                                    // Qty cell — input-group + - / + stepper. JS handler wires
                                                    // the buttons to the input. Designer can swap to a plain
                                                    // input or remove the steppers; works either way.
                                                    $sem('td', 'text-start text-lg-end align-middle ps-3 ps-lg-2 d-block d-lg-table-cell', array(
                                                        $sem('span', 'd-lg-none text-muted small me-2', lang('Quantity')),
                                                        $sem('div', 'input-group input-group-sm flex-nowrap pg-qty-stepper ms-0 ms-lg-auto', array(
                                                            array('type' => 'semantic', 'props' => array(
                                                                'tag' => 'button',
                                                                'cssClass' => 'btn btn-outline-secondary',
                                                                'text' => '−',
                                                                '_attrs' => array(
                                                                    array('name' => 'type',                'value' => 'button'),
                                                                    array('name' => 'data-pg-qty-action', 'value' => 'dec'),
                                                                    array('name' => 'tabindex',           'value' => '-1'),
                                                                    array('name' => 'aria-label',         'value' => lang('Decrease')),
                                                                ),
                                                            ), 'children' => array()),
                                                            array('type' => 'semantic', 'props' => array(
                                                                'tag' => 'input',
                                                                'cssClass' => 'form-control form-control-sm text-center',
                                                                '_attrs' => array(
                                                                    array('name' => 'type',  'value' => 'text'),
                                                                    array('name' => 'inputmode', 'value' => 'numeric'),
                                                                    array('name' => 'autocomplete', 'value' => 'off'),
                                                                    array('name' => 'name',  'value' => 'quantity[^^__item_id^^]'),
                                                                    array('name' => 'value', 'value' => '^^__item_qty^^'),
                                                                    array('name' => 'form',  'value' => '^^__form_id^^'),
                                                                ),
                                                            ), 'children' => array()),
                                                            array('type' => 'semantic', 'props' => array(
                                                                'tag' => 'button',
                                                                'cssClass' => 'btn btn-outline-secondary',
                                                                'text' => '+',
                                                                '_attrs' => array(
                                                                    array('name' => 'type',                'value' => 'button'),
                                                                    array('name' => 'data-pg-qty-action', 'value' => 'inc'),
                                                                    array('name' => 'tabindex',           'value' => '-1'),
                                                                    array('name' => 'aria-label',         'value' => lang('Increase')),
                                                                ),
                                                            ), 'children' => array()),
                                                        // max-width, not width: a hard 9rem made
                                                        // the qty column the floor the whole
                                                        // table sized itself against.
                                                        ), array('style' => 'max-width:9rem;display:inline-flex')),
                                                    )),
                                                    // Value goes on a <span> INSIDE the cell, never on the <td>
                                                    // itself. A <td> is layout: it owns alignment, width and the
                                                    // column it belongs to. Binding text to it means the designer
                                                    // can't wrap the value in a link, add a badge next to it, or
                                                    // restyle just the number without touching the cell — and if
                                                    // they ever drop another element into the cell, the binding
                                                    // silently overwrites it. Every other binding in this file
                                                    // targets a content element (span / heading / p / a / img);
                                                    // these two were the exception and the default tree is what
                                                    // every new design gets copied from.
                                                    $sem('td', 'text-start text-lg-end align-middle ps-3 ps-lg-2 d-block d-lg-table-cell', array(
                                                        $sem('span', 'd-lg-none text-muted small me-2', lang('Unit Price')),
                                                        $sem('span', '', pg_money_text(39.95), array('bindings' => array('text' => '__item_price'))),
                                                    )),
                                                    $sem('td', 'text-start text-lg-end fw-semibold align-middle ps-3 ps-lg-2 d-block d-lg-table-cell', array(
                                                        $sem('span', 'd-lg-none text-muted small fw-normal me-2', lang('Amount')),
                                                        $sem('span', '', pg_money_text(79.9), array('bindings' => array('text' => '__item_total'))),
                                                    )),
                                                    $sem('td', 'text-start text-lg-end align-middle ps-3 ps-lg-2 pe-3 d-block d-lg-table-cell', array(
                                                        // Remove link — action-bound. Designer can swap the
                                                        // <a> for a <button>, change icon, restyle freely;
                                                        // the action binding wires the right href/handler.
                                                        $sem('a', 'text-danger', array(
                                                            array('type' => 'content', 'props' => array('contentType' => 'icon', 'iconName' => 'bi-x-lg'), 'children' => array()),
                                                        ), array(
                                                            'attrs' => array(array('name' => 'title', 'value' => lang('Remove'))),
                                                            'bindings' => array('action' => 'remove_from_cart'),
                                                        )),
                                                    )),
                                                )),
                                                $sem('tr', 'd-none', array(
                                                    // Binding lives on a <div> inside the cell, not on the <td> —
                                                    // the cell keeps colspan and layout, the div carries the value.
                                                    $sem('td', '', array(
                                                        $sem('div', '', '', array('bindings' => array('text' => '__item_form_html'))),
                                                    ), array(
                                                        'attrs' => array(array('name' => 'colspan', 'value' => '5')),
                                                    )),
                                                )),
                                            ),
                                        ),
                                    )),
                                )),
                            )),
                        )),
                    )),

                    // ┌── CARD: shipping address — visibility-bound at card level (drops
                    // when no shippable items) AND nested row visibility for
                    // single-vs-multi recipient. Single-recipient: tree\'s real
                    // form fields render. Multi-recipient: row dropped, server
                    // section binding renders the full per-recipient form.
                    // Comes before billing so "my billing address is the same"
                    // can refer to an address the visitor has just written.
                    $sem('div', 'card mb-3 pg-eo-shipping', array(
                        $sem('div', 'card-header', array(
                            $sem('h2', 'h6 mb-0 fw-semibold', lang('Shipping Address')),
                        )),
                        $sem('div', 'card-body', array(
                            $required_note(),
                            // Address fields row — VISIBLE only for single-
                            // recipient orders. For multi-recipient, this row
                            // is dropped from the tree before render (the
                            // server-rendered shipping section below supplies
                            // a full address form PER recipient).
                            $sem('div', '', array(
                                // The member's saved addresses (address book);
                                // empty for guests, so it can always be here.
                                $bind('address_book_shipping', 'mb-3'),
                                $sem('div', 'row', array(
                                    $field('col-12 col-md-6 mb-3', lang('First Name'),  'shipping_first_name',  'text', '', true),
                                    $field('col-12 col-md-6 mb-3', lang('Last Name'),   'shipping_last_name',   'text', '', true),
                                    $field('col-12 col-md-6 mb-3', lang('Phone'),       'shipping_phone_number','tel'),
                                    $field('col-12 col-md-6 mb-3', lang('Company'),     'shipping_company',     'text'),
                                    $field('col-12 col-md-6 mb-3', lang('Address 1'),   'shipping_address_1',   'text', '', true),
                                    $field('col-12 col-md-6 mb-3', lang('Address 2'),   'shipping_address_2',   'text'),
                                    $field('col-12 col-md-6 mb-3', lang('City'),        'shipping_city',        'text', '', true),
                                    // Optional; drawn for a Turkish address (_eo_fit_district_field()).
                                    $field('col-12 col-md-6 mb-3', lang('District'),    'shipping_district',    'text'),
                                    $sem('div', 'col-12 col-md-6 mb-3', array(
                                        $label('shipping_country', lang('Country'), true),
                                        $sem('select', 'form-select', null, array(
                                            'bindings' => array('eo_field' => 'shipping_country'),
                                        )),
                                    )),
                                    $field('col-12 col-md-6 mb-3', lang('State / Province'), 'shipping_state',     'text', '', true),
                                    $field('col-12 col-md-6 mb-3', lang('Zip Code'),         'shipping_zip_code',  'text', '', true),
                                )),
                            ), array('bindings' => array('eo_visible_if' => 'has_single_recipient'))),
                            // Arrival date + shipping method picker section.
                            // Single-recipient: shows ONLY extras (auto-skip
                            // because tree has real address fields).
                            // Multi-recipient: shows FULL per-recipient form
                            // (auto-detection bails out → server includes
                            // address fields per recipient).
                            $bind('shipping', 'pg-eo-shipping-extras mt-3'),
                        )),
                    ), array('bindings' => array('eo_visible_if' => 'has_shipping'))),

                    // ┌── CARD: billing details ("Fatura Bilgileri") ───┐
                    // "Same as the shipping address" hides the name and address
                    // rows (data-pg-eo-billing-address) and the server takes
                    // them from the recipient; company, e-mail, phone and the
                    // tax fields stay, because the shipping card has no
                    // answer for them. Tax-exempt checkbox lives at the bottom
                    // — wrapped in visibility binding so it disappears when
                    // the site hasn\'t enabled ECOMMERCE_TAX + ECOMMERCE_TAX_EXEMPT.
                    $card(lang('Billing Information'), array(
                        $required_note('has_no_shipping'),
                        $check_row('billing_same_as_shipping', lang('My billing address is the same as my shipping address'), 'mb-3', 'has_single_recipient'),
                        $sem('div', '', array(
                            $bind('address_book', 'mb-3'),
                            $sem('div', 'row', array(
                                $field('col-12 col-md-6 mb-3', lang('First Name'), 'billing_first_name', 'text', '', true),
                                $field('col-12 col-md-6 mb-3', lang('Last Name'),  'billing_last_name',  'text', '', true),
                                $field('col-12 col-md-6 mb-3', lang('Address 1'),  'billing_address_1',  'text', '', true),
                                $field('col-12 col-md-6 mb-3', lang('Address 2'),  'billing_address_2',  'text'),
                                $field('col-12 col-md-6 mb-3', lang('City'),       'billing_city',       'text', '', true),
                                $sem('div', 'col-12 col-md-6 mb-3', array(
                                    $label('billing_country', lang('Country'), true),
                                    // Real <select> with eo_field binding — server
                                    // injects the <option> list (240+ countries) at
                                    // render time. Designer can swap to a different
                                    // select element or rebind to billing_state etc.
                                    $sem('select', 'form-select', null, array(
                                        'bindings' => array('eo_field' => 'billing_country'),
                                    )),
                                )),
                                $field('col-12 col-md-6 mb-3', lang('State / Province'), 'billing_state',    'text', '', true),
                                $field('col-12 col-md-6 mb-3', lang('Zip Code'),         'billing_zip_code', 'text', '', true),
                            )),
                        ), array('attrs' => array(array('name' => 'data-pg-eo-billing-address', 'value' => '1')))),
                        $sem('div', 'row', array(
                            $field('col-12 col-md-6 mb-3', lang('Email'),   'billing_email_address', 'email', '', true),
                            $field('col-12 col-md-6 mb-3', lang('Phone'),   'billing_phone_number',  'tel', '', true),
                            $field('col-12 mb-3', lang('Company'), 'billing_company', 'text'),
                            // Identity / tax number and tax office for the
                            // invoice — contacts.tax_number / tax_office, what
                            // the ERP and e-document integrations read.
                            $sem('div', 'col-12 col-md-6 mb-3', array(
                                $label('tax_number', lang('ID or Tax Number')),
                                $input('tax_number', 'text', '', 'form-control', false, false, array(
                                    array('name' => 'inputmode',    'value' => 'numeric'),
                                    array('name' => 'maxlength',    'value' => '11'),
                                    array('name' => 'pattern',      'value' => '[0-9]{10,11}'),
                                    array('name' => 'autocomplete', 'value' => 'off'),
                                )),
                                $sem('div', 'form-text', lang('11 digits for a person, 10 for a company.')),
                            )),
                            $field('col-12 col-md-6 mb-3', lang('Tax Office'), 'tax_office', 'text'),
                        )),
                        // Tax-exempt checkbox — wrapped in visibility binding;
                        // only renders when both ECOMMERCE_TAX and
                        // ECOMMERCE_TAX_EXEMPT site settings are enabled.
                        $sem('div', 'pt-2 border-top mt-2', array(
                            $check_row('tax_exempt', lang('I am tax exempt (corporate purchases)'), 'mb-0'),
                        ), array('bindings' => array('eo_visible_if' => 'tax_exempt_allowed'))),
                    )),

                    // ┌── CARD: offer code ("Special Offer Code") ──────┐
                    $card(lang('Special Offer Code'), array(
                        $sem('div', 'input-group mb-1', array(
                            $input('special_offer_code', 'text', lang('Enter your code if you have one')),
                            $sem('button', 'btn btn-outline-primary', lang('Apply'),
                                 array('bindings' => array('action' => 'eo_submit_update'))),
                        )),
                        $sem('div', 'form-text small text-muted',
                             lang('Enter your discount code and click "Apply" — the totals are recalculated.')),
                    )),

                    // The gift card code, while the store accepts gift cards.
                    pg_eo_gift_card_box(true, true),

                    // ┌── CARD: payment method + card + installments + 2nd submit ┐
                    // Card footer hosts a secondary "Complete Order" button
                    // so visitor doesn\'t have to scroll up to the sidebar.
                    //
                    // CC fields use `data-pg-cc-required` instead of `required`
                    // because they sit inside .pg-eo-cc-fields which is HIDDEN
                    // when the visitor picks Offline / PayPal / EFT. With raw
                    // `required` the browser tries to focus the (hidden) field
                    // on submit and throws "An invalid form control with
                    // name=card_number is not focusable" — and the form silently
                    // refuses to submit. The widget JS toggles `required` ON/OFF
                    // when the payment method radio changes (only ON when the
                    // CC fields are actually visible). See _eo_render_widget_js.
                    $sem('div', 'card mb-3 pg-eo-payment', array(
                        $sem('div', 'card-header', array(
                            $sem('h2', 'h6 mb-0 fw-semibold', lang('Payment Method')),
                        )),
                        $sem('div', 'card-body', array(
                            $bind('payment_methods', 'mb-3'),
                            $sem('div', 'pg-eo-cc-fields', array(
                                $sem('div', 'row', array(
                                    $field('col-12 mb-3', lang('Card Number'), 'card_number', 'text', '•••• •••• •••• ••••', false, true),
                                    $field('col-6 mb-3',  lang('Expiry date'),  'expiration',  'text', lang('MM / YY'), false, true),
                                    $field('col-6 mb-3',  lang('Security Code (CVC)'), 'card_verification_number', 'text', lang('CVC'), false, true),
                                )),
                                $bind('installment', 'mt-2'),
                            ), array('attrs' => array(array('name' => 'data-pg-eo-cc-fields', 'value' => '1')))),
                        )),
                        // Secondary submit at the bottom of payment so visitor
                        // can submit without scrolling back up. Same eo_action
                        // binding → same submit_purchase_now POST.
                        $sem('div', 'card-footer', array(
                            $sem('div', 'd-grid', array(
                                $sem('button', 'btn btn-primary btn-lg', lang('Complete Order'),
                                     array('bindings' => array('action' => 'eo_submit_purchase'))),
                            )),
                        )),
                    )),
                )),
                // ╰─────────────────────────────────────────────────────╯

                // ╭──────────── RIGHT COLUMN (sticky summary) ──────────╮
                // Totals are a REAL <table> with one row per line. Designer
                // can delete rows for line items they don\'t want shown, or
                // re-style them. The value cells use _bindings.text='X'
                // which _apply_bindings rewrites to ^^X^^ at render time;
                // we then str_replace with the live formatted value.
                //
                // sticky-sm-top (Bootstrap 5) pins the panel to the viewport
                // top from sm (576px) up — matches the column split breakpoint.
                $sem('div', 'col-12 col-sm-4', array(
                    $sem('div', 'sticky-sm-top', array(
                        $sem('div', 'card pg-eo-totals mb-3', array(
                            $sem('div', 'card-header', array(
                                $sem('h2', 'h6 mb-0 fw-semibold', lang('Order summary')),
                            )),
                            $sem('div', 'card-body', array(
                                $sem('table', 'table table-sm mb-3', array(
                                    $sem('tbody', '', array(
                                        // Subtotal — always visible (every order has a subtotal).
                                        // valueSpanCss='pg-eo-subtotal-formatted' — the shipping-method
                                        // picker's recomputeSidebarTotal() (below, in the shipping JS)
                                        // reads this exact class to live-recalculate the total when the
                                        // visitor changes shipping method before a full page reload.
                                        // Without it, that JS silently treated the row as 0 and
                                        // overwrote the correct total with "0.00" — see recomputeSidebarTotal's
                                        // guard comment for the full story.
                                        $tot_row(lang('Subtotal'),       '__cart_subtotal',                '', '', 'text-end pe-0', 'pg-eo-subtotal-formatted'),
                                        // Discount — only when an offer / coupon has produced a discount
                                        $tot_row(lang('Discount'),       '__cart_discount',                'has_discount'),
                                        // Tax — only when ECOMMERCE_TAX is on AND the order has taxable lines.
                                        // valueSpanCss — same reason as Subtotal above.
                                        $tot_row(lang('Tax'),            '__cart_tax',                     'has_tax', '', 'text-end pe-0', 'pg-eo-tax-formatted'),
                                        // Shipping — only when ship cost > 0 (digital orders skip).
                                        // valueSpanCss — same reason as Subtotal above.
                                        $tot_row(lang('Shipping'),       '__cart_shipping',                'has_shipping_cost', '', 'text-end pe-0', 'pg-eo-shipping-formatted'),
                                        // Gift card — only when a gift card was redeemed
                                        $tot_row(lang('Gift card'),      '__cart_gift_card_discount',      'has_gift_card'),
                                        // Card surcharge — only when CC is selected AND a surcharge applies
                                        $tot_row(lang('Card surcharge'), '__cart_surcharge',               'has_surcharge', 'pg-eo-surcharge-row'),
                                        // Instalment fee — visibility-bound; the instalment JS also updates the value text on plan change.
                                        $installment_fee_row,
                                        // Total — always visible (last row, bold + border-top accent)
                                        $tot_row(lang('Total'),          '__cart_total_with_surcharge',    '',
                                                 'fw-bold border-top', 'text-end pe-0', 'pg-eo-total-formatted'),
                                        // Amount charged — only when the visitor reads another currency
                                        // than the base one the gateway takes; the instalment JS keeps it
                                        // in step with the chosen plan.
                                        $tot_row(lang('Amount charged'), '__cart_total_charged',           'has_foreign_currency',
                                                 'small', 'text-end pe-0', 'pg-eo-charged-formatted'),
                                    )),
                                )),
                                $sem('p', 'small text-muted pg-eo-currency-note', '',
                                     array('bindings' => array('text' => '__currency_disclaimer', 'eo_visible_if' => 'has_foreign_currency'))),
                                // Active promotion list — sourced from
                                // orders.discount_offer_id /
                                // order_items.offer_id / ship_tos.offer_id.
                                $bind('applied_offers', 'pg-eo-applied-offers-anchor'),

                                // ── Checkout documents ─────────────────────
                                // Pre-information form and distance sales
                                // contract, each accepted before the order is
                                // sent. Only while the documents are switched
                                // on (submit_order.php asks for them then).
                                $sem('div', 'pg-eo-legal-documents mb-2', array(
                                    $legal_row('preinfo',  lang('I have read and approve {var:1}'), lang('the Pre-Information Form')),
                                    $legal_row('contract', lang('I have read and accept {var:1}'),  lang('the Distance Sales Contract')),
                                ), array('bindings' => array('eo_visible_if' => 'has_legal_documents'))),
                                // KVKK notice link and optional consent box.
                                $kvkk_block(),

                                // ── Terms consent checkbox ─────────────────
                                // Real form-check with real <input> (eo_field bound)
                                // + label containing a real <a> with Bootstrap modal
                                // trigger attrs. The modal itself is a REAL Bootstrap
                                // modal element at the end of the tree — designer
                                // edits modal content visually with heading/paragraph
                                // nodes inside modal-body. No system extraction.
                                $sem('div', 'form-check pg-eo-terms mb-2', array(
                                    array('type' => 'semantic', 'props' => array(
                                        'tag' => 'input',
                                        'cssClass' => 'form-check-input',
                                        '_attrs' => array(
                                            array('name' => 'type',     'value' => 'checkbox'),
                                            array('name' => 'value',    'value' => '1'),
                                            array('name' => 'required', 'value' => ''),
                                        ),
                                        '_bindings' => array('eo_field' => 'agree_terms'),
                                    ), 'children' => array()),
                                    $sem('label', 'form-check-label small', array(
                                        $sem('span', '', lang('By completing my order I accept')),
                                        array('type' => 'semantic', 'props' => array(
                                            'tag' => 'a',
                                            'cssClass' => '',
                                            'text' => lang('the sales agreement and the terms of use'),
                                            '_attrs' => array(
                                                array('name' => 'href',           'value' => '#'),
                                                array('name' => 'data-bs-toggle', 'value' => 'modal'),
                                                array('name' => 'data-bs-target', 'value' => '#pg-eo-terms-modal'),
                                            ),
                                        ), 'children' => array()),
                                        $sem('span', '', lang('and confirm I have read them.')),
                                    ), array('attrs' => array(array('name' => 'for', 'value' => 'agree_terms')))),
                                )),

                                // ── Newsletter subscription (opt_in) ───────
                                // Moved here from the "Order Preferences" card —
                                // sits between terms acceptance and the
                                // submit button so the visitor opts-in as
                                // the last step before confirming the order.
                                // Plain checkbox (no required) — purely
                                // permission-based, default off.
                                $check_row('opt_in', lang('I want to subscribe to the campaign and offer newsletter'), 'pg-eo-opt-in mb-3'),
                                // The SMS box beside it, only while it is offered.
                                $check_row('opt_in_sms', pg_sms_opt_in_label(), 'pg-eo-opt-in-sms mb-3', 'shows_opt_in_sms'),

                                // Real <button> elements. eo_action binding
                                // forces type/name/value attrs at render.
                                $sem('div', 'd-grid gap-2 mt-3', array(
                                    $sem('button', 'btn btn-primary btn-lg', lang('Complete Order'),
                                         array('bindings' => array('action' => 'eo_submit_purchase'))),
                                    $sem('button', 'btn btn-outline-secondary', lang('Update'),
                                         array('bindings' => array('action' => 'eo_submit_update'))),
                                )),
                            )),
                        )),
                    ), array('style' => 'top:1rem')),
                )),
                // ╰─────────────────────────────────────────────────────╯
            )),

            // ── Real Bootstrap modal: order terms ("Order Terms") ──
            // No extraction, no system binding — this is a normal Bootstrap
            // modal element the designer can edit, restyle, add fields to,
            // or delete entirely. The trigger <a> above uses standard
            // data-bs-toggle="modal" data-bs-target="#pg-eo-terms-modal".
            //
            // The widget JS (_pg_eo_modal_relocate_inline_js) re-parents
            // any .modal element inside the EO form to <body> on DOM ready
            // so Bootstrap's backdrop manager works (nested-in-form modals
            // leave a stuck black overlay — confirmed bug). The relocation
            // preserves the modal's id + trigger relationships.
            array('type' => 'semantic', 'props' => array(
                'tag' => 'div',
                'cssClass' => 'modal fade',
                'customName' => lang('Terms Modal'),
                '_attrs' => array(
                    array('name' => 'id',                'value' => 'pg-eo-terms-modal'),
                    array('name' => 'tabindex',          'value' => '-1'),
                    array('name' => 'aria-hidden',       'value' => 'true'),
                    array('name' => 'aria-labelledby',   'value' => 'pg-eo-terms-modal-label'),
                ),
            ), 'children' => array(
                $sem('div', 'modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered', array(
                    $sem('div', 'modal-content', array(
                        $sem('div', 'modal-header', array(
                            array('type' => 'semantic', 'props' => array(
                                'tag' => 'h5',
                                'cssClass' => 'modal-title',
                                'text' => lang('Order Terms'),
                                '_attrs' => array(array('name' => 'id', 'value' => 'pg-eo-terms-modal-label')),
                            ), 'children' => array()),
                            array('type' => 'semantic', 'props' => array(
                                'tag' => 'button',
                                'cssClass' => 'btn-close',
                                '_attrs' => array(
                                    array('name' => 'type',           'value' => 'button'),
                                    array('name' => 'data-bs-dismiss','value' => 'modal'),
                                    array('name' => 'aria-label',     'value' => lang('Close')),
                                ),
                            ), 'children' => array()),
                        )),
                        $sem('div', 'modal-body', array(
                            $sem('h6', 'mb-3',         lang('1. General Terms')),
                            $sem('p',  'small',        lang('By confirming your order you agree that the amount is charged with the payment method you chose and that the products/services are supplied to you by us.')),
                            $sem('h6', 'mb-3 mt-4',    lang('2. Cancellation and Refund')),
                            // The shop's own return period, read at each draw
                            // (pg_return_terms_text()); the text is what is
                            // left to edit when the binding is taken off.
                            $sem('p',  'small',        lang('Digital products cannot be returned once downloaded. For physical products the rights the law gives you apply.'),
                                 array('bindings' => array('text' => '__return_terms'))),
                            $sem('h6', 'mb-3 mt-4',    lang('3. Delivery')),
                            $sem('p',  'small',        lang('Delivery time depends on the carrier you choose and on your address. Your tracking number is emailed to you once the order is confirmed.')),
                            $sem('h6', 'mb-3 mt-4',    lang('4. Protection of Personal Data')),
                            $sem('p',  'small',        lang('The information you give while ordering is processed only to complete your order, to invoice it and to deliver it. Your rights under data protection law are reserved.')),
                            $sem('h6', 'mb-3 mt-4',    lang('5. Contact')),
                            $sem('p',  'small mb-0',   lang('You can reach us from our contact page with any question.')),
                        )),
                        $sem('div', 'modal-footer', array(
                            array('type' => 'semantic', 'props' => array(
                                'tag' => 'button',
                                'cssClass' => 'btn btn-outline-secondary',
                                'text' => lang('Close'),
                                '_attrs' => array(
                                    array('name' => 'type',            'value' => 'button'),
                                    array('name' => 'data-bs-dismiss', 'value' => 'modal'),
                                ),
                            ), 'children' => array()),
                            array('type' => 'semantic', 'props' => array(
                                'tag' => 'button',
                                'cssClass' => 'btn btn-primary',
                                'text' => lang('I Have Read and Accept'),
                                '_attrs' => array(
                                    array('name' => 'type',                     'value' => 'button'),
                                    array('name' => 'data-bs-dismiss',          'value' => 'modal'),
                                    array('name' => 'data-pg-eo-terms-accept',  'value' => '1'),
                                ),
                            ), 'children' => array()),
                        )),
                    )),
                )),
            )),
        ),
    );
}

// List of section bindings that MUST be present for the checkout to function.
// Used by the designer panel to warn when the operator dragged out a critical
// block (and by api.php to reject saves that would leave the page unusable).
//
// NOTE on the billing fields: with the rich default tree, billing inputs are
// REAL <input> elements directly in the designer's tree (not bound). Designer
// can rearrange / hide individual fields freely — server validates required
// ones at submit time. So we don't list a `billing` section here; instead
// `payment_methods` and `cart_items` / `totals` are the absolute minimum
// dynamic blocks that have no real-element equivalent in the tree.
function _eo_required_section_bindings()
{
    // With the rich default tree, totals + cart items + buttons + country
    // select are REAL semantic elements with field bindings. The only
    // section binding that still HAS to be present is payment_methods —
    // the radio list depends on site settings (which methods are enabled,
    // which is the default) and can\'t be hand-built in the tree.
    //
    // billing_country_select used to be required as a section binding,
    // but the country dropdown is now a real <select> with
    // _bindings.eo_field='billing_country' — the field-binding walker
    // injects the <option> list at render time. No section anchor needed.
    return array(
        'payment_methods' => true,
    );
}

// ── Helper: render cart summary table ────────────────────────────────────────
// Read-only line items with editable qty input + remove link.
//
// Per-item attached forms (THREE distinct cases):
//   1. products.form = 1 → render the product's CUSTOM form_fields via
//      _pg_render_cart_item_form_data(). Visitor sees ONLY the fields the
//      site admin configured (Recipient Email, Message, custom checkbox,
//      whatever — site decides). No hardcoded layout.
//   2. products.gift_card = 1 AND form = 0 → render hardcoded recipient
//      details (email/from/message/delivery_date). Required because
//      express_order.php validates recipient_email_address per quantity.
//   3. products.gift_card = 1 AND form = 1 → render the custom form ONLY.
//      The site's form is the source of truth for what to ask. We auto-
//      emit a HIDDEN gift_card_recipient_email_address (= billing_email)
//      so the legacy validation at express_order.php:1074 still passes
//      without forcing a duplicate "Recipient Email" field.
//
// Field naming MUST match the legacy convention exactly:
//   order_item_<oi_id>_quantity_number_<n>_gift_card_recipient_email_address
//   order_item_<oi_id>_quantity_number_<n>_gift_card_from_name
//   order_item_<oi_id>_quantity_number_<n>_gift_card_message
//   order_item_<oi_id>_quantity_number_<n>_gift_card_delivery_date
//   order_item_<oi_id>_quantity_number_<n>_form_field_<field_id>
function _eo_render_cart_summary($items, $widget_id, $form_id, $fmt, $lf = null, $gift_card_data = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
    if (!is_array($items) || empty($items)) {
        return '<div class="text-muted small">' . h(lang('No items in cart.')) . '</div>';
    }
    if (!is_array($gift_card_data)) $gift_card_data = array();

    $base = defined('OUTPUT_PATH') ? OUTPUT_PATH : '/';
    $sw_dir = defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'software';

    // Responsive stacking below lg — same Bootstrap-only recipe as the default
    // designer tree (see _eo_default_designer_tree): the header row carries
    // the breakpoint classes (Bootstrap has no table-header-group utility, so
    // a hidden <thead> stayed hidden at every width), and below lg each
    // stacked value carries its own label.
    $html = '<div class="table-responsive"><table class="table align-middle mb-0">'
          . '<thead><tr class="d-none d-lg-table-row">'
          .   '<th scope="col" class="text-muted small">' . h(lang('Item')) . '</th>'
          .   '<th scope="col" class="text-muted small text-end" style="width:7rem">' . h(lang('Qty')) . '</th>'
          .   '<th scope="col" class="text-muted small text-end" style="width:8rem">' . h(lang('Price')) . '</th>'
          .   '<th scope="col" class="text-muted small text-end" style="width:8rem">' . h(lang('Amount')) . '</th>'
          .   '<th scope="col" style="width:2rem"></th>'
          . '</tr></thead><tbody>';

    // remove_item_from_cart.php enforces validate_token_field() — without the
    // session CSRF token in the query string visitors hit "Maalesef,
    // oturumunuzun süresi dolmuş…" and the cart row never disappears. The
    // shopping cart widget already passes it; mirror that exact set of params
    // here so the legacy handler accepts both screens.
    $csrf_token  = isset($_SESSION['software']['token']) ? (string)$_SESSION['software']['token'] : '';
    $eo_back_url = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '';

    foreach ($items as $it) {
        $iid       = (int)$it['item_id'];
        $qty       = (int)$it['quantity'];
        $price     = (int)$it['price'];      // cents
        $line      = $price * $qty;
        $title     = (string)(!empty($it['short_description']) ? $it['short_description'] : $it['product_name']);
        $is_gc      = !empty($it['gift_card']);
        $has_form   = !empty($it['form']);
        $form_qt    = isset($it['form_quantity_type']) ? (string)$it['form_quantity_type'] : 'One Form per Product';
        // Remove link MUST include the CSRF token + a send_to back to the
        // current page (otherwise the legacy handler bounces the visitor to
        // the shopping cart screen) AND a screen marker so the legacy script
        // applies the right post-remove behaviour.
        $remove_url = $base . $sw_dir . '/remove_item_from_cart.php'
                    . '?order_item_id=' . $iid
                    . '&screen=express_order'
                    . ($eo_back_url !== '' ? '&send_to=' . rawurlencode($eo_back_url) : '')
                    . ($csrf_token  !== '' ? '&token='   . rawurlencode($csrf_token)  : '');

        // Qty cell — input-group with - / + buttons attached. The JS handler
        // (emitted once per page via _pg_qty_stepper_inline_js()) wires the
        // buttons to the closest quantity box within the same .input-group
        // and dispatches a synthetic `input` event so any framework / aria
        // listeners see the change. The buttons do NOT auto-submit; the visitor
        // confirms the new quantities by clicking the Update button (designer-
        // placed via `_bindings.action='eo_submit_update'`).
        // NOTE: the colspan rows further down (product form / gift card) keep
        // normal table-row display on purpose — they hold a single full-width
        // cell, and `d-block` on a colspan cell would cancel the span.
        $html .=
            '<tr class="d-block d-lg-table-row border-bottom">'
          .   '<td class="pg-eo-item-name d-block d-lg-table-cell">' . h($title) . '</td>'
          .   '<td class="text-start text-lg-end d-block d-lg-table-cell">'
          .     '<span class="d-lg-none text-muted small me-2">' . h(lang('Qty')) . '</span>'
          .     '<div class="input-group input-group-sm flex-nowrap pg-qty-stepper ms-0 ms-lg-auto" style="max-width:9rem;display:inline-flex">'
          .       '<button type="button" class="btn btn-outline-secondary" data-pg-qty-action="dec"'
          .              ' aria-label="' . h(lang('Decrease')) . '" tabindex="-1">&minus;</button>'
          .       '<input type="text" inputmode="numeric" autocomplete="off" class="form-control form-control-sm text-center" style="' . _eo_quantity_box_floor() . '"'
          .             ' name="quantity[' . $iid . ']" value="' . $qty . '" form="' . h($form_id) . '" aria-label="' . h(pg_sw_quantity_label($title)) . '">'
          .       '<button type="button" class="btn btn-outline-secondary" data-pg-qty-action="inc"'
          .              ' aria-label="' . h(lang('Increase')) . '" tabindex="-1">+</button>'
          .     '</div>'
          .   '</td>'
          .   '<td class="text-start text-lg-end d-block d-lg-table-cell">'
          .     '<span class="d-lg-none text-muted small me-2">' . h(lang('Price')) . '</span>' . $fmt($price)
          .     pg_tax_note_cart_html((int)($_SESSION['ecommerce']['order_id'] ?? 0), $iid, (int)($it['product_id'] ?? 0))
          .     pg_withdrawal_exempt_cart_note_html((int)($_SESSION['ecommerce']['order_id'] ?? 0), (int)($it['product_id'] ?? 0))
          .   '</td>'
          .   '<td class="text-start text-lg-end fw-semibold d-block d-lg-table-cell">'
          .     '<span class="d-lg-none text-muted small fw-normal me-2">' . h(lang('Amount')) . '</span>' . $fmt($line)
          .   '</td>'
          .   '<td class="text-start text-lg-end d-block d-lg-table-cell">'
          .     '<a href="' . h($remove_url) . '" class="text-danger" title="' . h(lang('Remove')) . '" aria-label="' . h(pg_sw_remove_label($title)) . '">'
          .       '<i class="bi bi-x-lg" aria-hidden="true"></i>'
          .     '</a>'
          .   '</td>'
          . '</tr>';

        // CASE 1: Product has its own form (form_fields configured) → render
        // it via the existing helper. Site admin's form layout is the source
        // of truth; we don't second-guess it. For gift_card products that
        // ALSO have a form, we additionally emit a HIDDEN
        // gift_card_recipient_email_address (= billing email) further below
        // so express_order.php's hardcoded validation still passes without
        // forcing a duplicate "Recipient Email" field on top of the form.
        $form_html = '';
        if ($has_form && function_exists('_pg_render_cart_item_form_data')) {
            $form_html = _pg_render_cart_item_form_data(
                $iid, (int)$it['product_id'], $qty,
                (string)(!empty($it['short_description']) ? $it['short_description'] : $it['product_name']),
                $form_qt, $form_id,
                // The admin-configured `products.form_name` becomes the
                // fieldset legend inside the renderer — no separate heading
                // row above the block, no decorative icon.
                (isset($it['form_name']) && trim((string)$it['form_name']) !== '')
                    ? (string)lang(trim((string)$it['form_name'])) : ''
            );
        }
        // The forms of a set's parts after its own.
        if (!empty($it['part_forms'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
            $form_html .= pg_bundle_item_part_forms_html($it, $form_id);
        }
        if ($form_html !== '') {
            $html .= '<tr><td colspan="5" class="bg-body-tertiary border-top-0">'
                   . $form_html
                   . '</td></tr>';
        }

        // CASE 2: Hardcoded gift card recipient details — ONLY when product
        // is a gift card AND has NO custom form. With form=1, the form
        // already collects recipient info (the user-configured one).
        if ($is_gc && !$has_form && $qty > 0) {
            $gc_count = min($qty, 100);
            $rows_html = '';
            for ($qn = 1; $qn <= $gc_count; $qn++) {
                $field_prefix = 'order_item_' . $iid . '_quantity_number_' . $qn . '_gift_card_';
                // Get value: liveform session > existing order_item_gift_cards row > ''
                $get_gc = function ($col) use ($field_prefix, $lf, $gift_card_data, $iid, $qn) {
                    $key = $field_prefix . $col;
                    if ($lf) {
                        $v = $lf->get_field_value($key);
                        if ($v !== '' && $v !== null) return (string)$v;
                    }
                    if (isset($gift_card_data[$iid][$qn][_eo_gc_col_map($col)])) {
                        $val = (string)$gift_card_data[$iid][$qn][_eo_gc_col_map($col)];
                        // delivery_date is stored as Y-m-d but the input is
                        // type=date which expects exactly that — no conversion.
                        return $val;
                    }
                    return '';
                };

                // <fieldset> + <legend> reading just "Gift card" (+ "(n / m)"
                // when the quantity repeats) — the same shape the legacy cart
                // uses. No banner above the box and no icon: that was invented
                // copy the operator never wrote and can't edit.
                // Fields are full-width stacked, not paired into columns: the
                // identical block shape serves operator-defined product forms
                // where the next field could be a select or a file picker, and
                // any fixed pairing collapses as soon as the field mix changes.
                $rows_html .=
                    '<fieldset class="pg-eo-gc-set border rounded p-3 mb-3">'
                  . '<legend class="float-none w-auto px-2 fs-6 fw-semibold">' . h(lang('Gift card'))
                  .   ($gc_count > 1 ? ' (' . $qn . ' / ' . $gc_count . ')' : '') . '</legend>'
                  . '<div class="mb-3">'
                  .   '<label class="form-label" for="' . h($field_prefix) . 'recipient_email_address">'
                  .     h(lang('Recipient Email')) . ' <span class="text-danger">*</span>'
                  .   '</label>'
                  .   '<input type="email" required class="form-control"'
                  .     ' id="' . h($field_prefix) . 'recipient_email_address"'
                  .     ' name="' . h($field_prefix) . 'recipient_email_address"'
                  .     ' value="' . h($get_gc('recipient_email_address')) . '">'
                  . '</div>'
                  . '<div class="mb-3">'
                  .   '<label class="form-label" for="' . h($field_prefix) . 'from_name">' . h(lang('From Name')) . '</label>'
                  .   '<input type="text" class="form-control"'
                  .     ' id="' . h($field_prefix) . 'from_name"'
                  .     ' name="' . h($field_prefix) . 'from_name"'
                  .     ' value="' . h($get_gc('from_name')) . '" maxlength="100">'
                  . '</div>'
                  . '<div class="mb-3">'
                  .   '<label class="form-label" for="' . h($field_prefix) . 'message">' . h(lang('Message')) . '</label>'
                  .   '<textarea class="form-control" rows="3"'
                  .     ' id="' . h($field_prefix) . 'message"'
                  .     ' name="' . h($field_prefix) . 'message"'
                  .     ' maxlength="500">' . h($get_gc('message')) . '</textarea>'
                  . '</div>'
                  . '<div class="mb-3">'
                  .   '<label class="form-label" for="' . h($field_prefix) . 'delivery_date">' . h(lang('Delivery Date')) . '</label>'
                  .   '<input type="date" class="form-control"'
                  .     ' id="' . h($field_prefix) . 'delivery_date"'
                  .     ' name="' . h($field_prefix) . 'delivery_date"'
                  .     ' value="' . h($get_gc('delivery_date')) . '">'
                  .   '<div class="form-text">' . h(lang('Leave blank to send immediately.')) . '</div>'
                  . '</div>'
                  . '</fieldset>';
            }
            $html .=
                '<tr><td colspan="5" class="bg-body-tertiary border-top-0">'
              . '<div class="pg-eo-gift-cards" data-pg-eo-gc-item="' . $iid . '">'
              .   $rows_html
              . '</div>'
              . '</td></tr>';
        }

        // CASE 3: Gift card WITH a custom form. The form already gathers the
        // recipient info via site-configured fields, so we don't render the
        // hardcoded block above. But express_order.php:1074 still requires
        // gift_card_recipient_email_address per quantity — emit it as a
        // HIDDEN input prefilled with the buyer's billing email so the
        // legacy validation passes silently (visitor never sees the duplicate
        // field but the order completes correctly).
        if ($is_gc && $has_form && $qty > 0) {
            $billing_email = $lf ? (string)$lf->get_field_value('billing_email_address') : '';
            $gc_count = min($qty, 100);
            for ($qn = 1; $qn <= $gc_count; $qn++) {
                $hk = 'order_item_' . $iid . '_quantity_number_' . $qn . '_gift_card_recipient_email_address';
                $html .=
                    '<tr style="display:none"><td colspan="5">'
                  . '<input type="hidden" name="' . h($hk) . '" value="' . h($billing_email) . '">'
                  . '</td></tr>';
            }
        }
    }

    $html .= '</tbody></table></div>';
    return $html;
}

// Map the form-field column suffix to the order_item_gift_cards column name
// (most match exactly except the recipient email which the DB column drops
// the '_address' suffix legacy template kept).
function _eo_gc_col_map($form_suffix)
{
    static $map = array(
        'recipient_email_address' => 'recipient_email_address',
        'from_name'               => 'from_name',
        'message'                 => 'message',
        'delivery_date'           => 'delivery_date',
    );
    return isset($map[$form_suffix]) ? $map[$form_suffix] : $form_suffix;
}

// ── Helper: render billing address standard fields ───────────────────────────
// Field names MUST match the legacy template exactly so express_order.php
// receives them in the expected POST keys (it doesn't accept aliases).
function _eo_render_billing_address($lf, $totals, $cfg)
{
    // Pre-fill from existing order if we have one, else from liveform session.
    $get = function ($k) use ($lf, $totals) {
        // Prefer the liveform session value (visitor's most recent edit) over
        // the order row's stored value (which was last written when they
        // submitted). This matches how get_order_preview.php behaves.
        if ($lf) {
            $v = $lf->get_field_value($k);
            if ($v !== '' && $v !== null) return (string)$v;
        }
        // Fallback: orders.billing_<col> if the column exists
        $col = preg_replace('/^billing_/', '', $k);
        $key = 'billing_' . $col;
        if (is_array($totals) && isset($totals[$key])) return (string)$totals[$key];
        return '';
    };

    // Country options use CODE as value — orders.billing_country stores
    // country code (e.g. 'TR'), and tax rate / shipping validation look it
    // up against `countries.code = '…'`. See _eo_country_options() comment.
    $country_options = _eo_country_options($get('billing_country'));
    // Salutation options come from get_salutation_options() as label => value:
    // the label is translated, the posted value is the stored abbreviation.
    $sal_options = function_exists('get_salutation_options') ? get_salutation_options() : array('' => '');
    $sal_html = '';
    $sel_sal = $get('billing_salutation');
    foreach ($sal_options as $label => $val) {
        $sal_html .= '<option value="' . h($val) . '"' . ($val === $sel_sal ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    // Two-column row helper
    // A city row ($slot) takes the country's words, İlçe for Turkey
    // (pg_address_labels_html()).
    $country = ($get('billing_country') !== '') ? $get('billing_country') : _eo_default_country();
    $row = function ($label, $name, $type = 'text', $value = '', $required = false, $extra = '', $slot = '', $star = null) use ($country, $lf) {
        $req = ($star !== null) ? $star : ($required ? ' <span class="text-danger">*</span>' : '');
        $req_attr = $required ? ' required' : '';
        $lab = ($slot !== '') ? pg_address_labels_html($label, $slot, 'billing_country', $country)
                              : array('text' => h($label), 'attrs' => '');
        $marks = ($type === 'tel') ? pg_address_phone_box_marks($name, $lf) : array('', '', '');
        return '<div class="col-12 col-md-6 mb-3">'
             . '<label class="form-label small fw-semibold" for="' . h($name) . '"' . $lab['attrs'] . '>' . $lab['text'] . $req . '</label>'
             . '<input type="' . h($type) . '" class="form-control' . $marks[0] . '" id="' . h($name) . '" name="' . h($name) . '"'
             .   ' value="' . h($value) . '"' . $req_attr . $marks[1] . ' ' . $extra . '>'
             . $marks[2]
             . '</div>';
    };

    $html = '<div class="row">';
    // Salutation (full width, narrow)
    $html .= '<div class="col-12 col-md-3 mb-3">'
           . '<label class="form-label small fw-semibold" for="billing_salutation">' . h(lang('Salutation')) . '</label>'
           . '<select class="form-select" id="billing_salutation" name="billing_salutation">' . $sal_html . '</select>'
           . '</div><div class="col-md-9"></div>';
    $html .= $row(lang('First Name'), 'billing_first_name', 'text', $get('billing_first_name'), true);
    $html .= $row(lang('Last Name'),  'billing_last_name',  'text', $get('billing_last_name'),  true);
    $html .= $row(lang('Company'),    'billing_company',    'text', $get('billing_company'));
    $html .= $row(lang('Email'),      'billing_email_address', 'email', $get('billing_email_address'), true);
    $html .= $row(lang('Address 1'),  'billing_address_1',  'text', $get('billing_address_1'), true);
    $html .= $row(lang('Address 2'),  'billing_address_2',  'text', $get('billing_address_2'));
    $html .= $row(lang('City'),       'billing_city',       'text', $get('billing_city'), true, '', 'city');
    // Country select
    $html .= '<div class="col-12 col-md-6 mb-3">'
           . '<label class="form-label small fw-semibold" for="billing_country">' . h(lang('Country')) . ' <span class="text-danger">*</span></label>'
           . '<select class="form-select" id="billing_country" name="billing_country" required>'
           . '<option value="">' . h(lang('Select...')) . '</option>'
           . $country_options
           . '</select>'
           . '</div>';
    // The server asks for the state when the picked country has states, and
    // for the zip code when countries.zip_code_required is set
    // (submit_order.php). Marked here, so the visitor sees the * and the
    // browser catches the missing field before the post. Both marks follow
    // the country (_eo_state_list_scripts()).
    $html .= _eo_state_row_html('billing_', $get('billing_state'), _eo_country_states($country),
        pg_address_labels_html(lang('State / Province'), 'state', 'billing_country', $country));
    $zip_asked = _eo_zip_asked($country);
    $html .= $row(lang('Zip / Postal Code'), 'billing_zip_code', 'text', $get('billing_zip_code'), $zip_asked, '', '', _eo_zip_star_html('billing_', $zip_asked));
    $html .= $row(lang('Phone'), 'billing_phone_number', 'tel', $get('billing_phone_number'), true);
    $html .= '</div>';

    return $html;
}

// The label of a payment method radio: the method's own name, or for "Put it
// on my account" (pg_erp_open_account_option()) its label and the credit the
// account has left.
function _eo_payment_method_label_html($method)
{
    if ($method === 'On Account') {
        $option = pg_erp_open_account_option();

        if ($option !== null) {
            return h($option['label']) . '<span class="d-block small text-muted">' . h($option['note']) . '</span>';
        }
    }

    return h(pg_transfer_checkout_label($method));
}

// The bank account of a transfer, under the methods: shown while Offline
// Payment is the one picked (pg_transfer_script()).
function _eo_transfer_box_html($methods)
{
    return in_array('Offline Payment', $methods, true) ? pg_transfer_checkout_html() : '';
}

// ── Helper: render conditional payment methods ───────────────────────────────
// Mirrors the conditional logic in get_order_preview.php: each method only
// shows when its enabling settings are on. payment_method radio values are
// case-sensitive and verbatim — submit_order.php branches on these strings.
// ── Designer-mode helpers ───────────────────────────────────────────────────
// These three functions render INDIVIDUAL slices of the checkout that the
// designer's tree binds via `props._bindings.section='eo_*'`. They share
// logic with the legacy monolithic _eo_render_payment_methods/_eo_render_*
// — kept as separate small functions so the designer can place each piece
// independently (radios in one section, card fields as real <input>s in
// another, installment selector in a third).
function _eo_render_payment_methods_only($lf, $hosted_card_html = '', $offline_offered = true)
{
    $recurring = pg_payment_order_recurring((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
    $methods = _eo_payment_methods_offered($recurring, pg_erp_open_account_option(), $offline_offered);
    if (empty($methods)) {
        return _eo_payment_box_html(_eo_no_payment_method_html($recurring || !$offline_offered), true);
    }
    $sel = $lf ? (string)$lf->get_field_value('payment_method') : '';
    if (!in_array($sel, $methods, true)) $sel = $methods[0];
    // The payment service's own card fields, moved into the tree's card
    // section by their script (the tree's card inputs are then not used).
    $hosted = in_array('Credit/Debit Card', $methods, true) ? (string) $hosted_card_html : '';
    if (count($methods) === 1) {
        return _eo_payment_box_html('<input type="hidden" name="payment_method" value="' . h($methods[0]) . '">'
             . '<div class="text-muted small">' . _eo_payment_method_label_html($methods[0]) . '</div>'
             . _eo_card_saved_html() . $hosted) . _eo_transfer_box_html($methods);
    }
    $html = '';
    foreach ($methods as $m) {
        $id = 'pg_eo_pm_' . preg_replace('/[^a-z0-9]+/', '_', strtolower($m));
        $html .= '<div class="form-check">'
              . '<input class="form-check-input" type="radio" name="payment_method"'
              .   ' id="' . h($id) . '" value="' . h($m) . '"'
              .   ($m === $sel ? ' checked' : '') . '>'
              . '<label class="form-check-label" for="' . h($id) . '">' . _eo_payment_method_label_html($m) . '</label>'
              . '</div>';
    }
    return _eo_payment_box_html($html . _eo_card_saved_html() . $hosted) . _eo_transfer_box_html($methods);
}

/**
 * The payment methods the widget offers an order, as submit_order.php takes
 * them: the checkout's one list (pg_payment_checkout_methods(), the card only
 * while a card brand is accepted), then "Put it on my account" for a member
 * whose ERP account has a credit limit. An order with a recurring line gets
 * no redirect method and not the account: neither can be charged again.
 *
 * @param bool       $recurring       the order has a recurring line with a price
 * @param array|null $on_account      pg_erp_open_account_option()
 * @param bool       $offline_offered pg_express_order_offline_offered()
 * @return array methods
 */
function _eo_payment_methods_offered($recurring, $on_account, $offline_offered = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_on_account.php');

    $methods = pg_payment_checkout_methods(array('card_brands' => true, 'recurring' => (bool) $recurring, 'offline_allowed' => (bool) $offline_offered));

    if (pg_checkout_on_account_choice($on_account, (bool) $recurring, null) !== null) {
        $methods[] = 'On Account';
    }

    return $methods;
}

/**
 * What stands in the place of the methods when the order is offered none: a
 * recurring order, or one that may not be paid offline, can be left without
 * one in a store that has methods for other orders.
 *
 * @param bool $left_out a method of the store may not be used for this order
 * @return string
 */
function _eo_no_payment_method_html($left_out)
{
    return '<div class="alert alert-warning mb-0">'
         . h($left_out
             ? lang('Sorry, this order may not be submitted, because there is not an available payment method. Please contact the administrator of this website.')
             : lang('No payment methods are configured. Please contact the site administrator.'))
         . '</div>';
}

/**
 * The payment methods in the box the page's script shows while there is
 * something to pay (syncPayment() in _eo_render_widget_js()), and the line
 * that stands in its place at a total of 0. An order with a line paid again
 * later asks for a method at a total of 0 too, as submit_order() does.
 *
 * @param string $methods_html
 * @param bool   $none         no method is offered: the script takes the
 *                             purchase buttons away while there is something
 *                             to pay
 * @return string
 */
function _eo_payment_box_html($methods_html, $none = false)
{
    $recurring = pg_payment_order_recurring((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
    $hosted = pg_payment_hosted_card_driver() !== '';

    return '<div data-pg-eo-methods="1"' . ($recurring ? ' data-pg-eo-recurring="1"' : '') . ($hosted ? ' data-pg-eo-hosted="1"' : '') . ($none ? ' data-pg-eo-none="1"' : '') . '>'
         . $methods_html . '</div>'
         . '<div class="alert alert-info mb-0" data-pg-eo-nothing-due="1" style="display:none">' . h(lang('No payment is required for this order.')) . '</div>';
}

/**
 * The sentence above the card of an order that charges nothing today and
 * saves the card for its subscription. The page's script shows it while the
 * total is 0 and the card is the method picked (syncPayment()), and the live
 * tax answer brings its words again.
 *
 * @return string '' when the card would not be saved
 */
function _eo_card_saved_html()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_saved.php');

    $text = pg_subscription_checkout_card_text((int) ($_SESSION['ecommerce']['order_id'] ?? 0), 'widget');

    return ($text !== '') ? '<div class="alert alert-info small mt-3 mb-3" data-pg-eo-card-saved="1" style="display:none">' . h($text) . '</div>' : '';
}

/**
 * The card section when the card gateway's driver takes the card in the
 * payment service's own fields (Stripe's Payment Element): the box the fields
 * are drawn in, the hidden input the service's token is posted in, the
 * service's script and the site's script that draws the fields
 * (assets/js/payment_hosted.js). '' when the card inputs are the site's own.
 *
 * @param int $amount_cents what the card would be charged (surcharge included);
 *                          0 draws the form that only saves the card, for an
 *                          order whose card is saved without a payment
 * @return string
 */
function _eo_hosted_card_html($amount_cents)
{
    return pg_db_not_keeping(function () use ($amount_cents) {
        $key = function_exists('pg_payment_hosted_card_driver') ? pg_payment_hosted_card_driver() : '';

        if ($key === '') {
            return '';
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_saved.php');

        $saves_card = pg_subscription_checkout_saves_card((int) ($_SESSION['ecommerce']['order_id'] ?? 0));

        if (((int) $amount_cents <= 0) && !$saves_card) {
            return '';
        }

        $order = db_item("SELECT * FROM orders WHERE id = '" . (int) ($_SESSION['ecommerce']['order_id'] ?? 0) . "'");
        $order = is_array($order) ? $order : array();
        // A card kept for renewals is asked for before it is typed (Stripe's
        // setup_future_usage), as the payment will ask for it.
        $order['recurring'] = pg_payment_order_recurring((int) ($order['id'] ?? 0));
        // The checkout shows a payment's waiting page (BLIK): submit_order.php
        // echoes the page the driver answers.
        $order['page_step'] = true;
        $prepare = pg_payment_call($key, 'prepare', array($order, max(0, (int) $amount_cents)));
        $client = (isset($prepare['client']) && is_array($prepare['client'])) ? $prepare['client'] : array();

        // The total can fall to 0 or rise from it on the page itself (a shipping
        // method, a tax): the service's other form goes along, and per_hundred,
        // 100.00 in the service's units, from which the page's script works out
        // the amount (assets/js/payment_hosted.js).
        if ($saves_card && ($client !== array())) {
            $other = pg_payment_call($key, 'prepare', array($order, ((int) $amount_cents > 0) ? 0 : 10000));

            if ($other['success'] && ((int) $amount_cents > 0)) {
                $prepare['client'] += array('other' => $other['client'], 'per_hundred' => ((int) ($client['amount'] ?? 0)) * 10000 / (int) $amount_cents);
            } elseif ($other['success']) {
                $prepare['client']['other'] = $other['client'] + array('per_hundred' => (int) ($other['client']['amount'] ?? 0));
            }
        }

        return pg_payment_box($key, $prepare, null, !empty($client['blik'])
            ? _eo_hosted_blik_choice_html(isset($client['payment_method_types']) ? (array) $client['payment_method_types'] : array())
            : '');
    });
}

/**
 * The choice drawn above the Payment Element when BLIK is offered beside it:
 * the Payment Element's methods or BLIK, and BLIK's code field (six digits,
 * the code the bank's app gives). The field is switched off, so not posted,
 * until BLIK is chosen (assets/js/payment_hosted.js). Pure.
 *
 * @param array $types the Payment Element's method types
 * @return string HTML
 */
function _eo_hosted_blik_choice_html($types)
{
    $cards_only = array_diff($types, array('card', 'link')) === array();

    return '<div class="pg-eo-hosted-choice mb-3" role="radiogroup" aria-label="' . h(lang('Payment method')) . '">'
         .   '<div class="form-check form-check-inline">'
         .     '<input class="form-check-input" type="radio" name="payment_hosted_choice" id="pg_payment_hosted_choice_element" value="element" checked>'
         .     '<label class="form-check-label" for="pg_payment_hosted_choice_element">' . h($cards_only ? lang('Card') : lang('Card and other methods')) . '</label>'
         .   '</div>'
         .   '<div class="form-check form-check-inline">'
         .     '<input class="form-check-input" type="radio" name="payment_hosted_choice" id="pg_payment_hosted_choice_blik" value="blik">'
         .     '<label class="form-check-label" for="pg_payment_hosted_choice_blik">BLIK</label>'
         .   '</div>'
         .   '<div class="pg-eo-hosted-blik mt-3" hidden>'
         .     '<label class="form-label" for="pg_payment_blik_code">' . h(lang('BLIK code')) . '</label>'
         .     '<input class="form-control" type="text" name="payment_blik_code" id="pg_payment_blik_code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" size="8" aria-describedby="pg_payment_blik_code_help" disabled>'
         .     '<div class="form-text" id="pg_payment_blik_code_help">' . h(lang('Get the six-digit code in your bank\'s app, then approve the payment there. A code is valid for two minutes.')) . '</div>'
         .   '</div>'
         . '</div>';
}

function _eo_render_billing_country_select($lf)
{
    $current = $lf ? (string)$lf->get_field_value('billing_country') : '';
    if ($current === '') {
        $current = (string)db_value("SELECT code FROM countries WHERE default_selected = 1 ORDER BY id ASC LIMIT 1");
    }
    $html = '<select class="form-select" id="billing_country" name="billing_country" required>'
          . '<option value="">' . h(lang('Select...')) . '</option>';
    foreach (_eo_country_rows() as $r) {
        $sel = ((string)$r['code'] === $current) ? ' selected' : '';
        $html .= '<option value="' . h($r['code']) . '"' . $sel . '>' . h($r['label']) . '</option>';
    }
    $html .= '</select>';
    return $html;
}

// ── Upsell offers section — Bootstrap alerts that nudge the visitor toward
// the next promotional tier ("Spend ₺100 more and get free shipping" etc.).
// Data source: apply_offers_to_cart() returns {pending_offers, upsell_offers}
// where upsell_offers[i] has: upsell_message, description, upsell_action_page_id,
// upsell_action_button_label. Empty array → empty HTML (designer marker is
// invisible, no wasted space).
function _eo_render_upsell_offers($upsell_offers)
{
    if (!is_array($upsell_offers) || empty($upsell_offers)) return '';
    $html = '';
    foreach ($upsell_offers as $offer) {
        if (!is_array($offer)) continue;
        $msg = !empty($offer['upsell_message']) ? (string)$offer['upsell_message']
             : (!empty($offer['description'])  ? (string)$offer['description'] : '');
        if ($msg === '') continue;
        $action_html = '';
        if (!empty($offer['upsell_action_page_id'])) {
            $action_lbl = !empty($offer['upsell_action_button_label'])
                ? (string)$offer['upsell_action_button_label']
                : (string)lang('More Info');
            $action_url = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . get_page_name((int)$offer['upsell_action_page_id']);
            $action_html = ' <a href="' . h($action_url) . '" class="alert-link ms-2">'
                         . h($action_lbl) . ' <i class="bi bi-arrow-right ms-1"></i></a>';
        }
        // alert-dismissible + close button: info-tier alerts are informational
        // so visitor should be able to dismiss them. danger/warning stay
        // forced visible (no close button) — those are blockers/important.
        $html .= '<div class="alert alert-info alert-dismissible fade show small mb-2 pg-eo-upsell-offer" role="alert">'
              . '<i class="bi bi-tag-fill me-2"></i>' . h($msg) . $action_html
              . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="' . h(lang('Close')) . '"></button>'
              . '</div>';
    }
    return $html;
}

// ── Applied offers section — lists promotions ALREADY active on the order
// (10% off code, free shipping triggered, gift-with-purchase, …). Renders
// as a Bootstrap success alert inside the totals sidebar so visitor sees
// what discounts are baked into the price they\'re about to pay.
function _eo_render_applied_offers()
{
    $oid = isset($_SESSION['ecommerce']['order_id']) ? (int)($_SESSION['ecommerce']['order_id'] ?? '') : 0;
    // The order's discount offer, the items' and the recipients' bonus
    // offers (pg_sw_list_checkout_applied_offers(), what the offers list
    // shows too).
    $offers = pg_sw_list_checkout_applied_offers($oid);
    if (empty($offers)) return '';

    // The message is optional in the offer editor. An offer without one used
    // to drop out of this list silently, so a discount was applied to the
    // total with nothing on the page saying why; the code stands in for it.
    $items = '';
    $shown = 0;
    foreach ($offers as $o) {
        $desc = pg_offer_public_label($o);
        if ($desc === '') continue;
        $items .= '<li class="pg-eo-applied-offer">' . h($desc) . '</li>';
        $shown++;
    }
    if ($items === '') return '';

    $title = ($shown > 1) ? lang('Applied Offers') : lang('Applied Offer');
    // Intentionally NOT dismissible: applied offers reflect server-side cart
    // state — if the visitor X's them away they'd lose visibility into a
    // discount that's still being applied to their total. Other alerts on
    // the page (notices, errors) remain closable; this and saved_cart are
    // the only two exceptions. Designer can re-add btn-close if they want.
    return '<div class="alert alert-success fade show small mb-3 pg-eo-applied-offers" role="alert">'
         . '<div class="fw-semibold mb-1"><i class="bi bi-check-circle-fill me-1"></i>' . h($title) . '</div>'
         . '<ul class="mb-0 ps-3">' . $items . '</ul>'
         . '</div>';
}

// ── Saved-cart link section. Shows visitor the URL they can revisit later
// to restore THIS cart. Same UX as legacy shopping_cart layout 497.php
// lines 1732-1737 ("Bu Sepet Kaydedildi ..."). reference_code lives on
// the orders row; we wrap it in the current page's URL with `?r=CODE`.
// Returns empty string when no order exists yet (initial visit / no items).
// The path of the page being drawn, in the language it is drawn in, for a
// link that is kept outside the page: $language_path (/fr/) is the base on a
// translated page, $path elsewhere. $page is the router's page name, without
// either; an empty one is read from the request address $uri, which carries
// them. Pure.
function _eo_saved_cart_path($page, $uri, $path, $language_path = '')
{
    $base = ((string)$language_path !== '') ? (string)$language_path : (string)$path;
    $page = (string)$page;
    if ($page === '') {
        $page = (string)preg_replace('/\?.*$/s', '', (string)$uri);
        foreach (array($base, (string)$path) as $prefix) {
            if ($prefix === '' || strpos($page . '/', $prefix) !== 0) continue;
            $page = (string)substr($page, strlen($prefix));
            break;
        }
        $page = ltrim($page, '/');
    }
    return $base . $page;
}

// The address that restores the visitor's cart (the current page with
// `?r=<reference code>`), '' when there is no order or no code yet.
function _eo_saved_cart_url()
{
    $order_id = isset($_SESSION['ecommerce']['order_id']) ? (int)($_SESSION['ecommerce']['order_id'] ?? '') : 0;
    if ($order_id <= 0) return '';
    $ref = (string)db_value("SELECT reference_code FROM orders WHERE id = '" . (int)$order_id . "' LIMIT 1");
    if ($ref === '') return '';
    // The page's address without its query, so a visitor who arrived by the
    // saved-cart link does not get a second `?r=`.
    $base_path = defined('URL_SCHEME') ? URL_SCHEME : 'https://';
    $base_path .= isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    $base_path .= _eo_saved_cart_path(
        (isset($_GET['page']) && is_string($_GET['page'])) ? $_GET['page'] : '',
        isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '',
        defined('PATH') ? PATH : '/',
        _pg_sw_page_base()
    );
    return $base_path . '?r=' . rawurlencode($ref);
}

// The sentence above the saved-cart link. It names no cart label: the
// label is a heading such as "Your cart", so putting it into the sentence
// read "Your Your cart is saved".
function _eo_saved_cart_message()
{
    return (string)lang('This cart is saved. To return to it later, use this link:');
}

function _eo_render_saved_cart_link()
{
    $retrieve_url = _eo_saved_cart_url();
    if ($retrieve_url === '') return '';
    // alert-secondary auto-adapts to data-bs-theme="dark|light" via Bootstrap
    // 5.3 dark-mode CSS variables. alert-light has FIXED light bg and would
    // render as a near-white box on dark themes (text-muted on light bg → unreadable).
    // Intentionally NOT dismissible — the saved-cart link is the visitor\'s
    // ONLY way to recover their cart on a later device / browser. If they
    // dismiss it they\'d lose access to that recovery URL with no way to
    // surface it again until the page reloads. Other alerts (notices,
    // errors) remain closable; applied_offers + saved_cart are exceptions.
    return
        '<div class="alert alert-secondary fade show small mb-0 pg-eo-saved-cart">'
      . '<div class="text-muted mb-1"><i class="bi bi-bookmark-check me-1"></i>'
      . h(_eo_saved_cart_message()) . '</div>'
      . '<a href="' . h($retrieve_url) . '" class="small text-break">' . h($retrieve_url) . '</a>'
      . '</div>';
}

// ── Saved addresses (logged-in members) ────────────────────────────────
// A small <select> of the addresses the member already has: their address
// book ("My Addresses" — address_book rows, the same ones the shipping step
// saves under each recipient name) and, on the billing side, the distinct
// billing addresses of their past complete orders. Choosing one writes its
// values into the fields named <prefix><field> (`billing_` or
// `shipping_<rid>_`) through _pg_eo_address_inline_js(): no fetch, each
// option carries its address as JSON.
//
// Returns '' for guests, ghosting operators (the ghosted member's data is
// already prefilled; their address list belongs to the contact screens)
// and members with nothing saved, so the section binding can sit in every
// tree and simply collapses.
function _eo_render_saved_address_select($target = 'billing', $rid = 0)
{
    $viewer = pg_preview_as_viewer();
    if (!$viewer['signed_in']) return '';
    if (!empty($_SESSION['software']['ghost'])) return '';
    $user_id = $viewer['id'];
    if ($user_id <= 0 && !$viewer['sample']) return '';
    $rid = (int)$rid;
    if ($target === 'shipping' && $rid <= 0) return '';
    $prefix = ($target === 'shipping') ? 'shipping_' . $rid . '_' : 'billing_';

    // One entry per address, whichever list it came from first.
    $entries = array();
    $seen    = array();
    $add = function ($label, $payload) use (&$entries, &$seen) {
        $lower = function_exists('mb_strtolower') ? 'mb_strtolower' : 'strtolower';
        $key = $lower(implode('|', array(
            $payload['first_name'], $payload['last_name'], $payload['address_1'], $payload['address_2'],
            $payload['city'], $payload['state'], $payload['zip_code'], $payload['country'],
        )));
        if (isset($seen[$key])) return;
        $seen[$key] = true;
        $entries[] = array($label, $payload);
    };
    $line = function ($parts) {
        return implode(', ', array_filter(array_map('trim', $parts), 'strlen'));
    };

    // The sample account of a Preview: its own saved recipients.
    $book = $viewer['sample'] ? pg_preview_as_sample_account()['recipients'] : db_items(
        "SELECT ship_to_name, first_name, last_name, company, address_1, address_2,
                city, state, zip_code, country, phone_number
         FROM address_book
         WHERE user = '" . $user_id . "' AND address_1 <> ''
         ORDER BY ship_to_name ASC
         LIMIT 25"
    );
    foreach ((array)$book as $r) {
        $payload = array(
            'first_name'   => (string)$r['first_name'],
            'last_name'    => (string)$r['last_name'],
            'company'      => (string)$r['company'],
            'address_1'    => (string)$r['address_1'],
            'address_2'    => (string)$r['address_2'],
            'city'         => (string)$r['city'],
            'state'        => (string)$r['state'],
            'zip_code'     => (string)$r['zip_code'],
            'country'      => (string)$r['country'],
            'phone_number' => (string)$r['phone_number'],
        );
        $who = pg_person_name($r['first_name'], $r['last_name'], $r['country']);
        $label = $line(array((string)$r['ship_to_name'] !== '' ? (string)$r['ship_to_name'] . ':' : '', $who, (string)$r['address_1'], (string)$r['city']));
        $add(str_replace(':,', ':', $label), $payload);
    }

    if ($target === 'billing') {
        $contact_id = $viewer['contact_id'];
        $rows = ($contact_id > 0) ? db_items(
            "SELECT billing_first_name, billing_last_name, billing_company,
                    billing_address_1, billing_address_2, billing_city, billing_state,
                    billing_zip_code, billing_country, billing_phone_number,
                    billing_email_address, MAX(order_date) AS last_used
             FROM orders
             WHERE contact_id = '" . $contact_id . "'
               AND status IN ('complete','exported')
               AND billing_first_name <> ''
               AND billing_address_1 <> ''
             GROUP BY billing_first_name, billing_last_name, billing_address_1,
                      billing_address_2, billing_city, billing_state,
                      billing_zip_code, billing_country
             ORDER BY last_used DESC
             LIMIT 10"
        ) : array();
        foreach ((array)$rows as $r) {
            $payload = array(
                'first_name'    => (string)$r['billing_first_name'],
                'last_name'     => (string)$r['billing_last_name'],
                'company'       => (string)$r['billing_company'],
                'address_1'     => (string)$r['billing_address_1'],
                'address_2'     => (string)$r['billing_address_2'],
                'city'          => (string)$r['billing_city'],
                'state'         => (string)$r['billing_state'],
                'zip_code'      => (string)$r['billing_zip_code'],
                'country'       => (string)$r['billing_country'],
                'phone_number'  => (string)$r['billing_phone_number'],
                'email_address' => (string)$r['billing_email_address'],
            );
            $add($line(array(pg_person_name($payload['first_name'], $payload['last_name'], $payload['country']), $payload['address_1'], $payload['city'])), $payload);
        }
    }

    if (!$entries) return '';

    $opts = '<option value="">' . h(lang('Saved addresses…')) . '</option>';
    foreach ($entries as $i => $entry) {
        list($label, $payload) = $entry;
        if ($label === '') $label = (string)lang('Address') . ' #' . ($i + 1);
        $opts .= '<option value="' . (int)$i . '" data-pgab="'
              . htmlspecialchars(json_encode($payload, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8')
              . '">' . h($label) . '</option>';
    }

    $select_id = 'pg_eo_saved_' . ($target === 'shipping' ? 'shipping_' . $rid : 'billing');
    return '<div class="pg-eo-address-book">'
         . '<label class="form-label small text-body-secondary" for="' . h($select_id) . '">' . h(lang('Use a saved address')) . '</label>'
         . '<select id="' . h($select_id) . '" data-pg-eo-address-book="1" data-pg-eo-prefix="' . h($prefix) . '" class="form-select form-select-sm">' . $opts . '</select>'
         . '</div>';
}

// The billing side of the above; the name the `address_book` section has
// always called.
function _eo_render_address_book_select()
{
    return _eo_render_saved_address_select('billing', 0);
}

// ── Address helpers on the page: the saved-address selects and "my billing
// address is the same as my shipping address". One script for every
// express order on the page (guarded), listening at the document so the
// markup can sit anywhere in a designed tree.
//   • A saved-address select writes its option's address into the fields
//     named <data-pg-eo-prefix><key>; the country goes first, since
//     changing it redraws the state field, and every write fires input and
//     change so the shipping methods are worked out again.
//   • The checkbox hides the billing name and address block
//     ([data-pg-eo-billing-address]) and lifts the `required` of the
//     fields inside while it is ticked (a hidden required field blocks the
//     submit without saying why); the server fills them from the recipient.
function _pg_eo_address_inline_js()
{
    static $done = false;
    if ($done) return '';
    $done = true;
    return '<script>(function(){'
        . 'if(window.__pgEoAddressBound)return;window.__pgEoAddressBound=true;'
        . 'function fill(sel){'
        .   'var opt=sel.options[sel.selectedIndex];if(!opt)return;'
        .   'var raw=opt.getAttribute("data-pgab");if(!raw)return;'
        .   'var data;try{data=JSON.parse(raw);}catch(_){return;}'
        .   'var form=sel.form||sel.closest("form");if(!form)return;'
        .   'var prefix=sel.getAttribute("data-pg-eo-prefix")||"billing_";'
        .   'var keys=Object.keys(data).sort(function(a,b){return (b==="country")-(a==="country");});'
        .   'keys.forEach(function(k){'
        .     'form.querySelectorAll("[name=\""+prefix+k+"\"]").forEach(function(el){'
        .       'if(el.type==="radio"||el.type==="checkbox"||el.type==="hidden")return;'
        .       'el.value=data[k];'
        .       'el.dispatchEvent(new Event("input",{bubbles:true}));'
        .       'el.dispatchEvent(new Event("change",{bubbles:true}));'
        .     '});'
        .   '});'
        . '}'
        . 'function same(cb){'
        .   'var form=cb.form||cb.closest("form");if(!form)return;'
        .   'form.querySelectorAll("[data-pg-eo-billing-address]").forEach(function(box){'
        .     'box.hidden=cb.checked;'
        .     'box.querySelectorAll("input,select,textarea").forEach(function(el){'
        .       'if(cb.checked){if(el.required){el.required=false;el.setAttribute("data-pg-eo-req","1");}}'
        .       'else if(el.getAttribute("data-pg-eo-req")==="1"){el.required=true;el.removeAttribute("data-pg-eo-req");}'
        .     '});'
        .   '});'
        . '}'
        . 'document.addEventListener("change",function(e){'
        .   'var t=e.target;if(!t)return;'
        .   'if(t.getAttribute&&t.getAttribute("data-pg-eo-address-book")==="1"){fill(t);return;}'
        .   'if(t.name==="billing_same_as_shipping")same(t);'
        . '});'
        . 'function init(){document.querySelectorAll("input[name=\"billing_same_as_shipping\"]").forEach(same);}'
        . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",init);else init();'
        . '})();</script>';
}

// ── Terms-of-service section: real <input type=checkbox required> +
// label with a link that opens a Bootstrap modal.
//
// This is the fallback path, for a tree that carries no terms row of its
// own; the designer's default tree has one and the operator edits its
// wording on canvas. The wording here is therefore fixed and translated —
// cfg['terms_intro_text'] and cfg['terms_link_text'] used to override it
// from the property panel, but that panel section left with the modal, so
// the two keys had a reader and no writer and always read their default.
function _eo_render_terms_section($lf)
{
    // Returns ONLY the inline checkbox + label + link. The modal HTML is
    // emitted SEPARATELY via _eo_render_terms_modal_html() so it can live
    // OUTSIDE the <form> (Bootstrap modal backdrop misbehaves when the
    // modal element is nested inside a form — clicking the link locked the
    // page with a black overlay that never lifted).
    $link_text  = lang('the sales agreement and the terms of use');
    $intro      = lang('By completing my order I accept');
    $checked    = ($lf && (string)$lf->get_field_value('agree_terms') === '1') ? ' checked' : '';
    $modal_id   = 'pg-eo-terms-modal';

    // Same three pieces, in the same order, as the terms row of the
    // designer's default tree, so both render paths read identically.
    return '<div class="form-check pg-eo-terms mb-3">'
         .   '<input class="form-check-input" type="checkbox" name="agree_terms" id="agree_terms" value="1" required' . $checked . '>'
         .   '<label class="form-check-label small" for="agree_terms">'
         .     h($intro) . ' '
         .     '<a href="#" data-bs-toggle="modal" data-bs-target="#' . h($modal_id) . '">' . h($link_text) . '</a>'
         .     ' ' . h(lang('and confirm I have read them.'))
         .   '</label>'
         . '</div>';
}

// LEGACY-ONLY fallback. The terms modal is now a real Bootstrap modal
// in the designer tree — operator edits title/body/footer/dialog-size on
// canvas. This function is ONLY called when:
// ── Cancellation form HTML (order_view __cancel_form token) ─────────────
// Builds a POST form to cancel_order.php with CSRF token, hidden order_id,
// optional reason textarea, and a destructive submit button. The form's
// outer div carries `eo_visible_if='can_cancel'` so the visibility walker
// removes it from the tree when site policy / order state disallows cancel.
// $needs_refund is pg_order_cancel_leaves_refund(): staff will have to give
// the payment back, and the form says so. $cards_text is
// pg_order_cancel_cards_text(): what it says of gift card and store credit
// money, '' for nothing.
function _eo_render_cancel_order_form($order_id, $needs_refund, $cards_text = '')
{
    $base_path = defined('PATH') ? PATH : '/';
    $sw_dir    = defined('SOFTWARE_DIRECTORY') ? SOFTWARE_DIRECTORY : 'software';
    $action    = $base_path . $sw_dir . '/cancel_order.php';
    $send_to   = isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : $base_path;
    $token_field = function_exists('get_token_field') ? get_token_field() : '';
    $warning_html = '';
    foreach (array($needs_refund ? lang('Payment refunds are processed manually. Please contact us for refund status.') : '', (string)$cards_text) as $warning) {
        if ($warning === '') continue;
        $warning_html .= '<div class="alert alert-warning small mb-3" role="alert">'
            . '<i class="bi bi-exclamation-triangle me-1"></i>'
            . h($warning)
            . '</div>';
    }
    // The form sits inside a card with a destructive accent border (Bootstrap
    // border-danger). On submit it confirms via inline JS (window.confirm)
    // before the POST goes through — visitor double-opt-in for a destructive
    // action. Reason field is optional + capped at 500 chars (server also
    // truncates defensively).
    $confirm_msg = (string)lang('Are you sure you want to cancel this order? This cannot be undone.');
    return
        '<form method="post" action="' . h($action) . '" class="pg-ov-cancel-form" '
      .   'data-pg-confirm-msg="' . h($confirm_msg) . '" '
      .   'onsubmit="return window.confirm(this.dataset.pgConfirmMsg);">'
      .   $token_field
      .   '<input type="hidden" name="order_id" value="' . (int)$order_id . '">'
      .   '<input type="hidden" name="send_to" value="' . h($send_to) . '">'
      .   $warning_html
      .   '<div class="mb-3">'
      .     '<label for="pg-ov-cancel-reason-' . (int)$order_id . '" class="form-label small fw-semibold">'
      .       h(lang('Cancellation reason (optional)'))
      .     '</label>'
      .     '<textarea class="form-control" id="pg-ov-cancel-reason-' . (int)$order_id . '"'
      .       ' name="cancellation_reason" rows="2" maxlength="500"'
      .       ' placeholder="' . h(lang('Tell us why you\'re cancelling — helps us improve.')) . '"></textarea>'
      .   '</div>'
      .   '<button type="submit" class="btn btn-outline-danger">'
      .     '<i class="bi bi-x-circle me-1"></i>'
      .     h(lang('Cancel Order'))
      .   '</button>'
      . '</form>';
}

// ── Cancellation status alert (order_view __cancel_status token) ─────────
// Translates the ?cancelled=X query flag into an appropriate alert. Returns
// empty string when no flag → no alert renders. Designer drops
// ^^__cancel_status^^ at the top of the layout. $closed is the block that says
// why the order may not be cancelled any more
// (pg_customer_order_cancel_block()): it stands without a flag, and in place
// of a refusal's notice, which would say the same twice.
function _eo_render_cancel_status_alert($flash, $closed = '')
{
    if (($closed !== '') && !in_array((string)$flash, array('1', 'already'), true)) return $closed;
    if ($flash === '' || $flash === null) return '';
    switch ((string)$flash) {
        case '1':
            return '<div class="alert alert-success alert-dismissible fade show" role="alert">'
                 .   '<i class="bi bi-check-circle me-1"></i>'
                 .   h(lang('Your order has been cancelled.'))
                 .   '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="' . h(lang('Close')) . '"></button>'
                 . '</div>';
        case 'shipped':
            return '<div class="alert alert-warning alert-dismissible fade show" role="alert">'
                 .   '<i class="bi bi-truck me-1"></i>'
                 .   h(lang('This order can no longer be cancelled — it has already shipped.'))
                 .   '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="' . h(lang('Close')) . '"></button>'
                 . '</div>';
        case 'already':
            return '<div class="alert alert-info alert-dismissible fade show" role="alert">'
                 .   '<i class="bi bi-info-circle me-1"></i>'
                 .   h(lang('This order was already cancelled.'))
                 .   '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="' . h(lang('Close')) . '"></button>'
                 . '</div>';
        case 'err':
        case 'closed':
        case 'notfound':
            // cancel_order.php could not cancel it: said, not left silent.
            return '<div class="alert alert-danger alert-dismissible fade show" role="alert">'
                 .   '<i class="bi bi-exclamation-triangle me-1"></i>'
                 .   h(lang('The order could not be cancelled.'))
                 .   '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="' . h(lang('Close')) . '"></button>'
                 . '</div>';
    }
    return '';
}

//   (a) the monolithic Phase-1 layout is in use (no eo_* tree bindings), OR
//   (b) a saved tree references `#pg-eo-terms-modal` but doesn't actually
//       contain the modal element (very old trees pre-real-modal).
// In both cases we emit a sane default modal so the trigger link doesn't
// dangle. The cfg.terms_modal_title / cfg.terms_html system fields were
// removed from the property panel — only the bundled defaults run here.
function _eo_render_terms_modal_html($cfg = array(), $extracted_body = '')
{
    // Parameters kept for signature stability with any legacy call sites,
    // but the values are ignored — modal is fully designer-controlled now.
    $modal_title = lang('Order Terms');
    $modal_body  = _eo_default_terms_html();
    $modal_id    = 'pg-eo-terms-modal';
    return
        '<div class="modal fade" id="' . h($modal_id) . '" tabindex="-1" aria-labelledby="' . h($modal_id) . '-label" aria-hidden="true" data-pg-eo-terms-modal="1">'
      .   '<div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered">'
      .     '<div class="modal-content">'
      .       '<div class="modal-header">'
      .         '<h5 class="modal-title" id="' . h($modal_id) . '-label">' . h($modal_title) . '</h5>'
      .         '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="' . h(lang('Close')) . '"></button>'
      .       '</div>'
      .       '<div class="modal-body pg-eo-terms-body">'
      .          $modal_body
      .       '</div>'
      .       '<div class="modal-footer">'
      .         '<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">' . h(lang('Close')) . '</button>'
      .         '<button type="button" class="btn btn-primary pg-eo-terms-accept" data-bs-dismiss="modal" data-pg-eo-terms-accept="1">' . h(lang('I Have Read and Accept')) . '</button>'
      .       '</div>'
      .     '</div>'
      .   '</div>'
      . '</div>';
}

// Inline JS for the "I Have Read and Accept" button. Ticks the agree_terms
// checkbox and lets Bootstrap dismiss the modal via data-bs-dismiss. Matches
// both .pg-eo-terms-accept (legacy fallback) AND [data-pg-eo-terms-accept]
// (designer-tree default) so either hook works. Emitted once per page.
function _pg_eo_terms_accept_inline_js()
{
    if (defined('PG_EO_TERMS_ACCEPT_JS_EMITTED')) return '';
    define('PG_EO_TERMS_ACCEPT_JS_EMITTED', true);
    return <<<'HTML'
<script>
(function(){
    if (window.__pgEoTermsInit) return; window.__pgEoTermsInit = 1;
    document.addEventListener('click', function(e){
        var t = e.target;
        if (!t) return;
        var hit = (t.classList && t.classList.contains('pg-eo-terms-accept'))
                || (t.hasAttribute && t.hasAttribute('data-pg-eo-terms-accept'))
                || (t.closest && t.closest('[data-pg-eo-terms-accept]'));
        if (!hit) return;
        var cb = document.getElementById('agree_terms');
        if (cb) { cb.checked = true; cb.dispatchEvent(new Event('change', {bubbles:true})); }
    });
})();
</script>
HTML;
}

// Default terms-of-service HTML body used by the legacy fallback modal.
// New widgets render the modal from real tree nodes (h6/p inside modal-body)
// and never call this function.
function _eo_default_terms_html()
{
    return '<h6 class="mb-3">' . h(lang('1. General Terms')) . '</h6>'
         . '<p class="small">' . h(lang('By confirming your order you agree that the amount is charged with the payment method you chose and that the products/services are supplied to you by us.')) . '</p>'
         . '<h6 class="mb-3 mt-4">' . h(lang('2. Cancellation and Refund')) . '</h6>'
         . '<p class="small">' . h(pg_return_terms_text()) . '</p>'
         . '<h6 class="mb-3 mt-4">' . h(lang('3. Delivery')) . '</h6>'
         . '<p class="small">' . h(lang('Delivery time depends on the carrier you choose and on your address. Your tracking number is emailed to you once the order is confirmed.')) . '</p>'
         . '<h6 class="mb-3 mt-4">' . h(lang('4. Protection of Personal Data')) . '</h6>'
         . '<p class="small">' . h(lang('The information you give while ordering is processed only to complete your order, to invoice it and to deliver it. Your rights under data protection law are reserved.')) . '</p>'
         . '<h6 class="mb-3 mt-4">' . h(lang('5. Contact')) . '</h6>'
         . '<p class="small">' . h(lang('You can reach us from our contact page with any question.')) . '</p>'
         . '<div class="alert alert-info small mt-4 mb-0">' . h(lang('This text can be customized by the operator:')) . ' <strong>' . h(lang('Designer → Express Order Settings → Terms Text (HTML)')) . '</strong>.</div>';
}

// The installment choice's box before a card number is typed: the plans
// list the script below fills, the hidden installment field holding plan
// $saved (1 at least) of at most $max. Pure; the designer canvas draws its
// twin (_sdInstallmentBoxHtml()).
function pg_eo_installment_box_html($max, $saved)
{
    $saved = (int)$saved;
    if ($saved < 1) $saved = 1;
    return '<div class="pg-eo-installments mt-2" data-pg-eo-installments="1" data-pg-eo-max="' . (int)$max . '">'
      .   '<input type="hidden" name="installment" value="' . $saved . '" class="pg-eo-installment-input">'
      .   '<div class="small text-muted pg-eo-installment-status">'
      .     h(lang('Enter your card number to view installment options.'))
      .   '</div>'
      .   '<div class="pg-eo-installment-meta small text-muted mb-2" style="display:none"></div>'
      .   '<div class="pg-eo-installment-list"></div>'
      . '</div>';
}

function _eo_render_installment_box($lf)
{
    $max = defined('ECOMMERCE_IYZIPAY_INSTALLMENT') ? (int)ECOMMERCE_IYZIPAY_INSTALLMENT : 0;
    $is_iyzipay = defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY === 'Iyzipay';
    if (!$is_iyzipay || $max < 2) return ''; // operator hasn't opted in
    $saved = $lf ? (int)$lf->get_field_value('installment') : 0;
    $html = pg_eo_installment_box_html($max, $saved);
    // The fetcher JS lives in the monolithic _eo_render_payment_methods so it
    // ALSO needs to be emitted here for the bindings render path. Idempotent
    // — multiple installment containers on a page register only once.
    $api_url = pg_express_order_api_url();
    $html .= '<script>(function(){'
          . 'if(window.__pgEoInstInit)return;window.__pgEoInstInit=1;'
          . 'var apiUrl=' . json_encode($api_url) . ';'
          . 'function blockFor(inp){var f=inp.closest("form");if(!f)return null;return f.querySelector("[data-pg-eo-installments]");}'
          // The price the plans are asked for is the order total before any
          // plan: syncTotals() rewrites the total with a plan's increase, and
          // reading it back would ask for instalments on top of instalments
          // when the card number changes. Kept from the first read.
          . 'function currentPriceCents(form){'
          .   'if(form.__pgEoBaseCents)return form.__pgEoBaseCents;'
          .   'var totEl=form.parentNode.querySelector("[data-pg-eo-total-with-surcharge-cents],[data-pg-eo-total-cents]");'
          .   'var c=0;'
          .   'if(!totEl){var h=form.querySelector("input[name=\'total_with_surcharge\']")||form.querySelector("input[name=\'total\']");if(h){c=Math.round(parseFloat(h.value)*100);}}'
          .   'else{var v=totEl.getAttribute("data-pg-eo-total-with-surcharge-cents")||totEl.getAttribute("data-pg-eo-total-cents");c=parseInt(v||"0",10);}'
          .   'if(c>0)form.__pgEoBaseCents=c;return c;'
          . '}'
          // Cache last API response so the radio-change handler can pull the
          // chosen plan's totalPrice/increase WITHOUT re-fetching.
          . 'function render(block,data){'
          .   'block.__pgEoInstData=data;'
          .   'var status=block.querySelector(".pg-eo-installment-status");var meta=block.querySelector(".pg-eo-installment-meta");var list=block.querySelector(".pg-eo-installment-list");var hidden=block.querySelector(".pg-eo-installment-input");'
          .   'if(!data||data.status!=="success"||!data.installments||!data.installments.length){status.textContent=' . json_encode(lang('No installments available for this card.')) . ';list.innerHTML="";meta.style.display="none";return;}'
          .   'status.textContent="";var brand=[data.cardAssociation,data.cardFamilyName,data.bankName].filter(Boolean).join(" / ");meta.textContent=brand;meta.style.display=brand?"":"none";'
          .   'var cur=parseInt(hidden.value||"1",10);var html="<div class=\\"row g-2\\">";'
          .   'data.installments.forEach(function(o){var checked=(o.number===cur)?" checked":"";var label=o.number===1?' . json_encode(lang('Single payment')) . ':(o.number+"x "+(window.software_format_money?software_format_money(o.monthly,(data.currency_symbol||"")):(data.currency_symbol||"")+(+(o.monthly)).toFixed(2)));var tot=(window.software_format_money?software_format_money(o.total,(data.currency_symbol||"")):(data.currency_symbol||"")+(+(o.total)).toFixed(2));var inc=parseFloat(o.increase||"0")>0?(" <span class=\\"text-warning\\">+"+(window.software_format_money?software_format_money(o.increase,(data.currency_symbol||"")):(data.currency_symbol||"")+(+(o.increase)).toFixed(2))+"</span>"):"";html+="<div class=\\"col-12 col-md-6\\"><label class=\\"d-flex justify-content-between align-items-center border rounded p-2 small mb-0\\" style=\\"cursor:pointer\\"><span><input type=\\"radio\\" class=\\"form-check-input me-2 pg-eo-installment-radio\\" name=\\"_pg_eo_installment_radio\\" value=\\""+o.number+"\\""+checked+">"+label+"</span><span class=\\"text-muted\\">"+tot+inc+"</span></label></div>";});html+="</div>";list.innerHTML=html;'
          // Sync the sidebar totals to the currently-selected installment so
          // the visitor sees the price they\'re actually paying.
          .   'syncTotals(block);'
          . '}'
          // Push the selected installment\'s fee into the visible totals
          // table + the hidden total_with_surcharge input. Without this, the
          // visitor saw 1x total but server charged Nx total → "tutar değişti"
          // rejection in the legacy total-change guard (which we also relax
          // server-side, but updating the UI is the proper UX fix).
          . _eo_installment_sync_js()
          . 'var lastBin="",aborter=null;'
          . 'function fetchInst(inp){var bin=(inp.value||"").replace(/[^0-9]/g,"").slice(0,6);var block=blockFor(inp);if(!block)return;if(bin.length<6){var s=block.querySelector(".pg-eo-installment-status");if(s)s.textContent=' . json_encode(lang('Enter your card number to view installment options.')) . ';block.querySelector(".pg-eo-installment-list").innerHTML="";block.querySelector(".pg-eo-installment-meta").style.display="none";lastBin="";return;}if(bin===lastBin)return;lastBin=bin;var price=(currentPriceCents(inp.closest("form"))/100).toFixed(2);if(aborter)aborter.abort();aborter=new AbortController();block.querySelector(".pg-eo-installment-status").textContent=' . json_encode(lang('Loading installment options…')) . ';var body=JSON.stringify({action:"eo_get_installments",card:bin,price:price});fetch(apiUrl,{method:"POST",headers:{"Content-Type":"application/json"},body:body,signal:aborter.signal,credentials:"same-origin"}).then(function(r){return r.json();}).then(function(d){render(block,d);}).catch(function(e){if(e.name==="AbortError")return;var s=block.querySelector(".pg-eo-installment-status");if(s)s.textContent=' . json_encode(lang('Could not load installments.')) . ';});}'
          . 'var debTimer=null;'
          . 'document.addEventListener("input",function(e){var t=e.target;if(!t||t.id!=="card_number")return;clearTimeout(debTimer);debTimer=setTimeout(function(){fetchInst(t);},250);});'
          // Radio change → update hidden installment + re-sync sidebar totals.
          . 'document.addEventListener("change",function(e){var t=e.target;if(!t||t.name!=="_pg_eo_installment_radio")return;var block=t.closest("[data-pg-eo-installments]");if(!block)return;var hidden=block.querySelector(".pg-eo-installment-input");if(!hidden)return;hidden.value=t.value;syncTotals(block);});'
          . 'document.addEventListener("DOMContentLoaded",function(){var inp=document.getElementById("card_number");if(inp&&inp.value)fetchInst(inp);});'
          . '})();</script>';
    return $html;
}

function _eo_render_payment_methods($lf, $cfg, $hosted_card_html = '', $offline_offered = true)
{
    $recurring = pg_payment_order_recurring((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
    $methods = _eo_payment_methods_offered($recurring, pg_erp_open_account_option(), $offline_offered);

    if (empty($methods)) {
        return _eo_payment_box_html(_eo_no_payment_method_html($recurring || !$offline_offered), true);
    }

    // Pre-selection: persisted from previous submit, else the first available.
    $sel_method = $lf ? (string)$lf->get_field_value('payment_method') : '';
    if (!in_array($sel_method, $methods, true)) $sel_method = $methods[0];

    $only_one = count($methods) === 1;
    $html = '';

    // Method picker — when only one method, render heading; else radios.
    if (!$only_one) {
        $html .= '<div class="mb-3">';
        foreach ($methods as $m) {
            $id = 'pg_eo_pm_' . preg_replace('/[^a-z0-9]+/', '_', strtolower($m));
            $html .= '<div class="form-check">'
                  . '<input class="form-check-input" type="radio" name="payment_method"'
                  .   ' id="' . h($id) . '" value="' . h($m) . '"'
                  .   ($m === $sel_method ? ' checked' : '') . '>'
                  . '<label class="form-check-label" for="' . h($id) . '">' . _eo_payment_method_label_html($m) . '</label>'
                  . '</div>';
        }
        $html .= '</div>';
    } else {
        // Single-method case — emit a hidden input so the value still POSTs.
        $html .= '<input type="hidden" name="payment_method" value="' . h($methods[0]) . '">';
        $html .= '<div class="text-muted small mb-3">' . _eo_payment_method_label_html($methods[0]) . '</div>';
    }
    $html = _eo_payment_box_html($html . _eo_card_saved_html()) . _eo_transfer_box_html($methods);

    // Card fields — drawn when the card is the method picked; the page's
    // script follows the choice and the total from there (syncPayment()).
    if (in_array('Credit/Debit Card', $methods, true)) {
        $cc_visible = ($sel_method === 'Credit/Debit Card');
        $html .= '<div class="pg-eo-cc-fields" data-pg-eo-cc-fields="1"'
              .    ($cc_visible ? '' : ' style="display:none"') . '>';
        $cn = $lf ? (string)$lf->get_field_value('card_number') : '';
        $exp = $lf ? (string)$lf->get_field_value('expiration') : '';
        $cvv = $lf ? (string)$lf->get_field_value('card_verification_number') : '';
        // Accepted card brand badges — driven by the same Settings → E-Commerce
        // → Payment toggles that gate the umbrella "Credit/Debit Card" method.
        // Each enabled brand gets a small pill so the visitor knows which
        // cards the merchant accepts BEFORE they start typing the number.
        // Order matches settings.php form order; disabled brands are hidden.
        $card_brands = pg_payment_card_brands_accepted(pg_payment_card_brand_config());
        $brand_pills_html = '';
        if (!empty($card_brands)) {
            $brand_pills_html = '<div class="pg-eo-card-brands d-flex flex-wrap gap-2 mb-2">';
            foreach ($card_brands as $brand) {
                $brand_pills_html .=
                    '<span class="badge bg-light text-dark border" style="font-weight:500;font-size:.7rem">'
                  . '<i class="bi bi-credit-card me-1"></i>' . h($brand)
                  . '</span>';
            }
            $brand_pills_html .= '</div>';
        }

        // Iyzipay's instalment selector, below the card inputs and in the
        // script after them.
        $max_installments = defined('ECOMMERCE_IYZIPAY_INSTALLMENT') ? (int)ECOMMERCE_IYZIPAY_INSTALLMENT : 0;
        $is_iyzipay_gateway = defined('ECOMMERCE_PAYMENT_GATEWAY') && ECOMMERCE_PAYMENT_GATEWAY === 'Iyzipay';

        // The payment service's own fields take the card's place.
        if ((string) $hosted_card_html !== '') {
            $html .= $hosted_card_html . '</div>';
        } else {
        $html .=
            $brand_pills_html
          . '<div class="row">'
          .   '<div class="col-12 mb-3">'
          .     '<label class="form-label small fw-semibold" for="card_number">' . h(lang('Card Number')) . ' <span class="text-danger">*</span></label>'
          .     '<input type="text" class="form-control" id="card_number" name="card_number" value="' . h($cn) . '" autocomplete="cc-number" inputmode="numeric" placeholder="•••• •••• •••• ••••">'
          .   '</div>'
          .   '<div class="col-6 mb-3">'
          .     '<label class="form-label small fw-semibold" for="expiration">' . h(lang('Expiration')) . ' <span class="text-danger">*</span></label>'
          .     '<input type="text" class="form-control" id="expiration" name="expiration" value="' . h($exp) . '" placeholder="' . h(lang('MM/YY')) . '" autocomplete="cc-exp">'
          .   '</div>'
          .   '<div class="col-6 mb-3">'
          .     '<label class="form-label small fw-semibold" for="card_verification_number">' . h(lang('Security Code')) . ' <span class="text-danger">*</span></label>'
          .     '<input type="text" class="form-control" id="card_verification_number" name="card_verification_number" value="' . h($cvv) . '" autocomplete="cc-csc" inputmode="numeric" placeholder="' . h(lang('CVC')) . '">'
          .   '</div>'
          . '</div>';

        // ── Installment selector (Iyzipay only) ─────────────────────────────
        // Visible only when:
        //   • payment_gateway is Iyzipay
        //   • ECOMMERCE_IYZIPAY_INSTALLMENT >= 2 (operator opted into installments)
        // The widget is empty on initial render — JS populates it AFTER the
        // visitor types the first 6 digits of card_number (the BIN), via an
        // AJAX call to api.php?action=eo_get_installments which Iyzipay then
        // pricing-tables for the issuing bank. The visitor picks a radio,
        // and the hidden `installment` input (= the chosen installmentNumber)
        // posts alongside the form. submit_order.php's existing Iyzipay
        // pipeline reads `installment` via $liveform->get_field_value() —
        // no server-side wiring needed beyond this.
        if ($is_iyzipay_gateway && $max_installments >= 2) {
            $saved_inst = $lf ? (int)$lf->get_field_value('installment') : 0;
            if ($saved_inst < 1) $saved_inst = 1;
            $html .=
                '<div class="pg-eo-installments mt-2" data-pg-eo-installments="1" data-pg-eo-max="' . (int)$max_installments . '">'
              .   '<input type="hidden" name="installment" value="' . (int)$saved_inst . '" class="pg-eo-installment-input">'
              .   '<div class="small text-muted pg-eo-installment-status">'
              .     h(lang('Enter your card number to view installment options.'))
              .   '</div>'
              .   '<div class="pg-eo-installment-meta small text-muted mb-2" style="display:none"></div>'
              .   '<div class="pg-eo-installment-list"></div>'
              . '</div>';
        }

        $html .= '</div>';
        }

        if ($is_iyzipay_gateway && $max_installments >= 2) {
            // Installment fetcher — debounced, scoped per-form so multiple
            // EO widgets on the same page don't clobber each other.
            $api_url = pg_express_order_api_url();
            $html .= '<script>(function(){'
                  .   'if(window.__pgEoInstInit)return;window.__pgEoInstInit=1;'
                  .   'var apiUrl=' . json_encode($api_url) . ';'
                  .   'var fmtIso=function(s){return s;};'
                  // Locate the installment block for a given card_number input
                  .   'function blockFor(inp){'
                  .     'var f=inp.closest("form");if(!f)return null;'
                  .     'return f.querySelector("[data-pg-eo-installments]");'
                  .   '}'
                  // Pull current "total" amount from the totals sidebar
                  // (data-pg-eo-total-with-surcharge-cents is rendered by
                  // _eo_render_order_totals when surcharge>0, otherwise we
                  // fall back to data-pg-eo-total-cents).
                  // Same basis as the other copy: the total before any plan.
                  .   'function currentPriceCents(form){'
                  .     'if(form.__pgEoBaseCents)return form.__pgEoBaseCents;'
                  .     'var totEl=form.parentNode.querySelector("[data-pg-eo-total-with-surcharge-cents],[data-pg-eo-total-cents]");'
                  .     'var c=0;'
                  .     'if(!totEl){'
                  .       'var h=form.querySelector("input[name=\'total_with_surcharge\']")||form.querySelector("input[name=\'total\']");'
                  .       'if(h){c=Math.round(parseFloat(h.value)*100);}'
                  .     '}else{'
                  .       'var v=totEl.getAttribute("data-pg-eo-total-with-surcharge-cents")||totEl.getAttribute("data-pg-eo-total-cents");'
                  .       'c=parseInt(v||"0",10);'
                  .     '}'
                  .     'if(c>0)form.__pgEoBaseCents=c;return c;'
                  .   '}'
                  . _eo_installment_sync_js()
                  // Render the installment radio list from the API response.
                  // Highlights the currently-saved installment if available.
                  .   'function render(block,data){'
                  .     'block.__pgEoInstData=data;'
                  .     'var status=block.querySelector(".pg-eo-installment-status");'
                  .     'var meta=block.querySelector(".pg-eo-installment-meta");'
                  .     'var list=block.querySelector(".pg-eo-installment-list");'
                  .     'var hidden=block.querySelector(".pg-eo-installment-input");'
                  .     'if(!data||data.status!=="success"||!data.installments||!data.installments.length){'
                  .       'status.textContent=' . json_encode(lang('No installments available for this card.')) . ';'
                  .       'list.innerHTML="";meta.style.display="none";return;'
                  .     '}'
                  .     'status.textContent="";'
                  .     'var brand=[data.cardAssociation,data.cardFamilyName,data.bankName].filter(Boolean).join(" / ");'
                  .     'meta.textContent=brand;meta.style.display=brand?"":"none";'
                  .     'var cur=parseInt(hidden.value||"1",10);'
                  .     'var html="<div class=\\"row g-2\\">";'
                  .     'data.installments.forEach(function(o){'
                  .       'var checked=(o.number===cur)?" checked":"";'
                  .       'var label=o.number===1?' . json_encode(lang('Single payment')) . ':(o.number+"x "+(window.software_format_money?software_format_money(o.monthly,(data.currency_symbol||"")):(data.currency_symbol||"")+(+(o.monthly)).toFixed(2)));'
                  .       'var tot=(window.software_format_money?software_format_money(o.total,(data.currency_symbol||"")):(data.currency_symbol||"")+(+(o.total)).toFixed(2));'
                  .       'var inc=parseFloat(o.increase||"0")>0?(" <span class=\\"text-warning\\">+"+(window.software_format_money?software_format_money(o.increase,(data.currency_symbol||"")):(data.currency_symbol||"")+(+(o.increase)).toFixed(2))+"</span>"):"";'
                  .       'html+="<div class=\\"col-12 col-md-6\\">"+'
                  .         '"<label class=\\"d-flex justify-content-between align-items-center border rounded p-2 small mb-0\\" style=\\"cursor:pointer\\">"+'
                  .         '"<span><input type=\\"radio\\" class=\\"form-check-input me-2 pg-eo-installment-radio\\" name=\\"_pg_eo_installment_radio\\" value=\\""+o.number+"\\""+checked+">"+label+"</span>"+'
                  .         '"<span class=\\"text-muted\\">"+tot+inc+"</span>"+'
                  .         '"</label></div>";'
                  .     '});'
                  .     'html+="</div>";'
                  .     'list.innerHTML=html;'
                  .   '}'
                  // Debounced fetch — fires when the BIN (first 6 digits) is
                  // settled. Aborts in-flight requests so a fast-typing user
                  // only triggers a single fetch per "complete BIN" state.
                  .   'var lastBin="",aborter=null;'
                  .   'function fetchInst(inp){'
                  .     'var bin=(inp.value||"").replace(/[^0-9]/g,"").slice(0,6);'
                  .     'var block=blockFor(inp);if(!block)return;'
                  .     'if(bin.length<6){'
                  .       'var s=block.querySelector(".pg-eo-installment-status");'
                  .       'if(s)s.textContent=' . json_encode(lang('Enter your card number to view installment options.')) . ';'
                  .       'block.querySelector(".pg-eo-installment-list").innerHTML="";'
                  .       'block.querySelector(".pg-eo-installment-meta").style.display="none";'
                  .       'lastBin="";return;'
                  .     '}'
                  .     'if(bin===lastBin)return;lastBin=bin;'
                  .     'var price=(currentPriceCents(inp.closest("form"))/100).toFixed(2);'
                  .     'if(aborter)aborter.abort();'
                  .     'aborter=new AbortController();'
                  .     'block.querySelector(".pg-eo-installment-status").textContent=' . json_encode(lang('Loading installment options…')) . ';'
                  // api.php parses the body via json_decode(php://input) — must
                  // send JSON, NOT form-encoded, or `action` stays null and the
                  // access-control gate returns "Invalid login".
                  .     'var body=JSON.stringify({action:"eo_get_installments",card:bin,price:price});'
                  .     'fetch(apiUrl,{method:"POST",headers:{"Content-Type":"application/json"},body:body,signal:aborter.signal,credentials:"same-origin"})'
                  .       '.then(function(r){return r.json();})'
                  .       '.then(function(d){render(block,d);})'
                  .       '.catch(function(e){if(e.name==="AbortError")return;'
                  .         'var s=block.querySelector(".pg-eo-installment-status");'
                  .         'if(s)s.textContent=' . json_encode(lang('Could not load installments.')) . ';});'
                  .   '}'
                  // Wire input handler + radio change.
                  .   'var debTimer=null;'
                  .   'document.addEventListener("input",function(e){'
                  .     'var t=e.target;if(!t||t.id!=="card_number")return;'
                  .     'clearTimeout(debTimer);debTimer=setTimeout(function(){fetchInst(t);},250);'
                  .   '});'
                  .   'document.addEventListener("change",function(e){'
                  .     'var t=e.target;if(!t||t.name!=="_pg_eo_installment_radio")return;'
                  .     'var block=t.closest("[data-pg-eo-installments]");if(!block)return;'
                  .     'var hidden=block.querySelector(".pg-eo-installment-input");if(!hidden)return;'
                  .     'hidden.value=t.value;'
                  .     'syncTotals(block);'
                  .   '});'
                  // Run once on page load in case the visitor's card_number
                  // was prefilled (e.g. coming back from a 3DS failure).
                  .   'document.addEventListener("DOMContentLoaded",function(){'
                  .     'var inp=document.getElementById("card_number");if(inp&&inp.value)fetchInst(inp);'
                  .   '});'
                  . '})();</script>';
        }
    }

    return $html;
}

// ── Helper: render order totals sidebar ──────────────────────────────────────
// Mirrors the legacy template's <table class="table"> totals block. Discount
// rows hidden when zero so digital-only orders don't show empty "Discount: $0"
// lines. Each figure has the class _eo_render_widget_js() rewrites it by when
// the visitor enters an address or picks a method.
//
// $live names the rows that may come with such a change: 'tax' (the site
// takes tax: its row shows at zero too, as on a designed page), 'gift_card'
// and 'surcharge' (drawn hidden while they are zero). $tax_html is the tax as
// the cart says it where its prices hold it (pg_order_tax_amount_html()).
function _eo_render_order_totals($sub, $disc, $tax, $ship, $gc_disc, $total, $surcharge, $total_with_surcharge, $fmt, $needs_shipping, $live = array(), $tax_html = null)
{
    $hidden = ' style="' . _eo_hidden_row_style() . '"';
    $row = function ($label, $value_html, $emphasis = false, $extra_attrs = '') {
        $cls = $emphasis ? ' class="fw-bold border-top"' : '';
        return '<tr' . $cls . $extra_attrs . '>'
             . '<th class="ps-0 fw-normal text-muted">' . h($label) . '</th>'
             . '<td class="text-end pe-0">' . $value_html . '</td>'
             . '</tr>';
    };

    $html = '<table class="table table-sm mb-3"><tbody>';
    $html .= $row(lang('Subtotal'), '<span class="pg-eo-subtotal-formatted">' . $fmt($sub) . '</span>');
    if ($disc > 0)    $html .= $row(lang('Discount'), '<span class="pg-eo-discount-formatted">-' . $fmt($disc) . '</span>');
    if ($tax > 0 || !empty($live['tax'])) $html .= $row(lang('Tax'), '<span class="pg-eo-tax-formatted">' . ($tax_html ?? $fmt($tax)) . '</span>');
    if ($needs_shipping) {
        // Empty when no method picked yet — the shipping JS injects the
        // value once the visitor's address resolves a method.
        $html .= $row(lang('Shipping'),
            '<span class="pg-eo-shipping-formatted">' . ($ship > 0 ? $fmt($ship) : '—') . '</span>');
    }
    if ($gc_disc > 0 || !empty($live['gift_card'])) {
        $kinds = $live['gift_kinds'] ?? array('credit' => 0, 'cards' => 1);
        $parts = $live['gift_parts'] ?? array('credit' => 0, 'cards' => $gc_disc);
        if ($kinds['credit'] > 0) {
            $html .= $row(lang('Store credit'), '<span class="pg-eo-store-credit-formatted">-' . $fmt($parts['credit']) . '</span>', false,
                ' class="pg-eo-store-credit-row"' . ($parts['credit'] > 0 ? '' : $hidden));
        }
        if ($kinds['cards'] > 0 || $kinds['credit'] === 0) {
            $html .= $row(lang('Gift card'), '<span class="pg-eo-gift-card-formatted">-' . $fmt($parts['cards']) . '</span>', false,
                ' class="' . ($kinds['credit'] > 0 ? 'pg-eo-plain-gift-card-row' : 'pg-eo-gift-card-row') . '"' . ($parts['cards'] > 0 ? '' : $hidden));
        }
    }
    // Surcharge — only on a site that takes one. The script hides the row
    // while a payment method other than the card is picked.
    if ($surcharge > 0) {
        $html .= '<tr class="pg-eo-surcharge-row" data-pg-eo-surcharge-cents="' . (int)$surcharge . '">'
              .   '<th class="ps-0 fw-normal text-muted">' . h(lang('Card surcharge')) . '</th>'
              .   '<td class="text-end pe-0"><span class="pg-eo-surcharge-formatted">' . $fmt($surcharge) . '</span></td>'
              . '</tr>';
        // Total row uses the with-surcharge value when CC is the picked
        // method. JS will swap between $total and $total_with_surcharge
        // depending on payment_method radio state.
        $html .= '<tr class="fw-bold border-top">'
              .   '<th class="ps-0 fw-normal text-muted">' . h(lang('Total')) . '</th>'
              .   '<td class="text-end pe-0">'
              .     '<span class="pg-eo-total-formatted"'
              .         ' data-pg-eo-total-cents="' . (int)$total . '"'
              .         ' data-pg-eo-total-with-surcharge-cents="' . (int)$total_with_surcharge . '">'
              .         $fmt($total_with_surcharge)
              .     '</span>'
              .   '</td>'
              . '</tr>';
    } else {
        if (!empty($live['surcharge'])) {
            $html .= $row(lang('Card surcharge'), '<span class="pg-eo-surcharge-formatted">' . $fmt(0) . '</span>', false,
                ' class="pg-eo-surcharge-row"' . $hidden);
        }
        $html .= $row(lang('Total'), '<span class="pg-eo-total-formatted" data-pg-eo-total-cents="' . (int)$total . '">' . $fmt($total) . '</span>', true);
    }
    $html .= '</tbody></table>';
    return $html;
}

// ── Helper: prefill billing_* fields from saved sources ─────────────────────
// Source priority per field (legacy get_express_order.php:5229+ port):
//   1. Visitor's just-edited value (already in liveform session) → keep
//   2. orders.billing_<col> (last write from this session's order)
//   3. contacts.<col> mapped to billing_<col> (logged-in users only)
//   4. countries.default_selected for billing_country fallback
//
// `$lf->field_in_session()` is the gate — when the visitor has already
// touched a field this request, we don't clobber their value. Without this
// gate the prefill would constantly overwrite edits with stale order/contact
// data on every render.
// Whether the widget offers the SMS marketing box (opt_in_sms): while SMS is
// on and the buyer has not said yes already (pg_consent_sms_checkout_shown()).
// Only a signed-in buyer who is not being ghosted has rows to read.
function _eo_sms_box_shown($ghost)
{
    if (!function_exists('pg_consent_sms_checkout_shown')) return false;
    $contact = array();
    $viewer = pg_preview_as_viewer();
    if ($viewer['signed_in'] && !$ghost && $viewer['contact_id'] > 0) {
        $contact = db_item("SELECT id, email_address FROM contacts WHERE id = '" . $viewer['contact_id'] . "' LIMIT 1");
    }
    return pg_consent_sms_checkout_shown($contact);
}

function _eo_prefill_billing_fields($lf, $order_id, $ghost)
{
    if (!$lf || $order_id <= 0) return;

    // Pull the order row (the caller passes only an order in the session).
    $order = db_item(
        "SELECT billing_salutation, billing_first_name, billing_last_name,
                billing_company, billing_address_1, billing_address_2,
                billing_city, billing_state, billing_zip_code, billing_country,
                billing_phone_number, billing_fax_number, billing_email_address,
                custom_field_1, custom_field_2, opt_in, po_number, tax_exempt,
                referral_source_code, special_offer_code
         FROM orders WHERE id = '" . (int)$order_id . "' LIMIT 1"
    );
    if (!is_array($order)) $order = array();
    $order['vat_id'] = pg_vat_order_id($order_id);

    // Pull contact row when logged in & not ghosting. `contacts` schema uses
    // `business_*` for address fields — they map to billing_* here.
    $contact = array();
    $viewer = pg_preview_as_viewer();
    if ($viewer['signed_in'] && !$ghost && $viewer['sample']) {
        // The sample account of a Preview has no contact row.
        $contact = pg_preview_as_sample_account()['contact'];
    } elseif ($viewer['signed_in'] && !$ghost && $viewer['contact_id'] > 0) {
        $contact = db_item(
            "SELECT id, salutation, first_name, last_name, company,
                    business_address_1, business_address_2, business_city,
                    business_state, business_zip_code, business_country,
                    business_phone, business_fax, email_address,
                    lead_source, opt_in, tax_number, tax_office
             FROM contacts WHERE id = '" . $viewer['contact_id'] . "' LIMIT 1"
        );
        if (!is_array($contact)) $contact = array();
    }

    // Field map: billing_<col> → [order_col, contact_col].
    // contact_col is null when there's no equivalent on contacts (city, state, etc.
    // use business_* — explicit mapping below).
    $map = array(
        'billing_salutation'    => array('billing_salutation',    'salutation'),
        'billing_first_name'    => array('billing_first_name',    'first_name'),
        'billing_last_name'     => array('billing_last_name',     'last_name'),
        'billing_company'       => array('billing_company',       'company'),
        'billing_address_1'     => array('billing_address_1',     'business_address_1'),
        'billing_address_2'     => array('billing_address_2',     'business_address_2'),
        'billing_city'          => array('billing_city',          'business_city'),
        'billing_state'         => array('billing_state',         'business_state'),
        'billing_zip_code'      => array('billing_zip_code',      'business_zip_code'),
        'billing_country'       => array('billing_country',       'business_country'),
        'billing_phone_number'  => array('billing_phone_number',  'business_phone'),
        'billing_fax_number'    => array('billing_fax_number',    'business_fax'),
        'billing_email_address' => array('billing_email_address', 'email_address'),
    );

    foreach ($map as $billing_field => $cols) {
        if ($lf->field_in_session($billing_field)) continue;  // visitor edited — keep
        list($order_col, $contact_col) = $cols;
        $val = '';
        if (!empty($order[$order_col])) {
            $val = (string)$order[$order_col];
        } elseif ($contact_col !== null && !empty($contact[$contact_col])) {
            $val = (string)$contact[$contact_col];
        }
        if ($val !== '') $lf->assign_field_value($billing_field, $val);
    }

    // billing_country fallback to site default when neither order nor contact
    // had a value. Default is the country flagged `default_selected = 1`.
    if (!$lf->field_in_session('billing_country')) {
        $cur = $lf->get_field_value('billing_country');
        if ($cur === '' || $cur === null) {
            $default_code = (string)db_value(
                "SELECT code FROM countries WHERE default_selected = 1 ORDER BY id ASC LIMIT 1"
            );
            if ($default_code !== '') $lf->assign_field_value('billing_country', $default_code);
        }
    }

    // Misc: PO number, custom fields, opt_in, tax_exempt, referral_source.
    // These piggy-back on the same `field_in_session` gate.
    foreach (array('custom_field_1', 'custom_field_2', 'po_number') as $f) {
        if ($lf->field_in_session($f)) continue;
        if (!empty($order[$f])) $lf->assign_field_value($f, (string)$order[$f]);
    }
    if (!$lf->field_in_session('referral_source')) {
        $rs = '';
        if (!empty($order['referral_source_code']))   $rs = (string)$order['referral_source_code'];
        elseif (!empty($contact['lead_source']))      $rs = (string)$contact['lead_source'];
        if ($rs !== '') $lf->assign_field_value('referral_source', $rs);
    }
    _eo_prefill_offer_code($lf, $order);
    _eo_prefill_billing_boxes($lf, $order, $contact);
    // Identity / tax number and tax office: typed for this order, else a
    // member's own from the contact.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
    foreach (pg_order_tax_pair(pg_order_tax_own((int)$order_id), $contact) as $f => $value) {
        if ($lf->field_in_session($f)) continue;
        if ($value !== '') $lf->assign_field_value($f, $value);
    }
    // "Billing address is the same as the shipping address" starts ticked on
    // an order that has no billing address yet and goes to the shopper: most
    // people have one address. Only before the visitor's first submit — after it the box
    // says what they left it at (an unticked box posts nothing, so
    // field_in_session() cannot tell "unticked" from "never shown").
    if ($lf->prefill()) {
        $lf->assign_field_value('billing_same_as_shipping', _eo_same_as_shipping_start($order, array_column((array)db_items(
            "SELECT ship_to_name FROM ship_tos WHERE order_id = '" . (int)$order_id . "'" . pg_ship_to_active_sql()), 'ship_to_name')));
    }
}

/**
 * Whether "My billing address is the same as my shipping address" starts
 * ticked. Not for a present: the one who receives it does not pay, and a
 * ticked box writes their name and address on the buyer's order, contact and
 * invoice. A shop with one recipient names none ('').
 *
 * @param array    $order      the orders row
 * @param string[] $recipients ship_tos.ship_to_name of its recipients
 * @return string '1' or ''
 */
function _eo_same_as_shipping_start(array $order, array $recipients)
{
    if (!empty($order['billing_address_1'])) return '';
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');
    foreach ($recipients as $name) {
        if (trim((string)$name) !== '' && !pg_own_recipient_is($name)) return '';
    }
    return '1';
}

// The offer code box always shows the code the order holds, whatever an
// earlier submit left in the session: express_order.php writes a posted box to
// the order (a refused code leaves the order's own), and the cart, an offer
// link or an affiliate link can change the code after it. A box drawn without
// the order's code would be read as the code taken out by the visitor
// (pg_express_order_code_changed()) and drop the discount.
function _eo_prefill_offer_code($lf, $order)
{
    if (!$lf) return;
    $lf->assign_field_value('special_offer_code', (string) ($order['special_offer_code'] ?? ''));
}

// The tick boxes of the billing part: opt_in and tax_exempt from the order,
// opt_in_sms ticked as the e-mail box of a new order is, both empty over a
// refusal of the signed-in buyer (pg_marketing_box_value()), update_contact
// ticked unless the visitor turned it off earlier in the session. Only
// before the visitor's first submit, as the classic express order page
// fills them: an unticked box posts nothing, so field_in_session() cannot
// tell "unticked" from "never shown", and a refused submit would bring an
// unticked SMS or e-mail consent back ticked.
function _eo_prefill_billing_boxes($lf, $order, $contact = array())
{
    if (!$lf || !$lf->prefill()) return;
    $order = is_array($order) ? $order : array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_opt_in.php');
    $lf->assign_field_value('opt_in', pg_marketing_box_value('email', $contact, !empty($order['opt_in']) ? '1' : ''));
    $lf->assign_field_value('opt_in_sms', pg_marketing_box_value('sms', $contact, '1'));
    // Never ticked by a reverse charge VIES confirmed (pg_tax_exempt_box_start()).
    $lf->assign_field_value('tax_exempt', pg_tax_exempt_box_start($order));
    $session_pref = isset($_SESSION['software']['update_contact']) ? $_SESSION['software']['update_contact'] : null;
    $lf->assign_field_value('update_contact', ($session_pref === false) ? '' : '1');
}

// ── Helper: prefill shipping_<rid>_* fields from saved sources ──────────────
// Source priority (legacy get_express_order.php:289+ port):
//   1. Visitor's just-edited value (already in liveform) → keep
//   2. address_book row matching (user_id, ship_to_name)  ← PREFERRED, except
//      over an address typed before the sign-in (pg_checkout_saved_address())
//   3. ship_tos columns from this order
//   4. the name of the account's contact, while both name fields are empty
//      (pg_checkout_account_name_read())
//   5. countries.default_selected for country fallback
function _eo_prefill_shipping_fields($lf, $recipient, $ghost)
{
    if (!$lf || !is_array($recipient) || empty($recipient['id'])) return;
    $rid = (int)$recipient['id'];
    $prefix = 'shipping_' . $rid . '_';

    // Try address_book first (logged-in user matching this ship_to_name).
    $address_book = array();
    $viewer = pg_preview_as_viewer();
    if ($viewer['signed_in'] && !$ghost && $viewer['sample'] && !empty($recipient['ship_to_name'])) {
        // The sample account of a Preview: its own saved recipients.
        $address_book = (array)pg_preview_as_sample_recipient((string)$recipient['ship_to_name']);
    } elseif ($viewer['signed_in'] && !$ghost && $viewer['id'] > 0
        && !empty($recipient['ship_to_name'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');
        $address_book = (array)pg_checkout_saved_address($rid, (string)$recipient['ship_to_name'], (int)$viewer['id']);
    }

    $source = $address_book ? $address_book : $recipient;

    if ($viewer['signed_in'] && !$ghost && $viewer['contact_id'] > 0
        && !$lf->field_in_session($prefix . 'first_name') && !$lf->field_in_session($prefix . 'last_name')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');
        $source = pg_checkout_account_name_read($source, $rid, (string)($recipient['ship_to_name'] ?? ''), (int)$viewer['contact_id']);
    }

    $fields = array(
        'salutation', 'first_name', 'last_name', 'company',
        'address_1', 'address_2', 'city', 'state', 'zip_code',
        'country', 'address_type', 'phone_number'
    );
    foreach ($fields as $f) {
        $key = $prefix . $f;
        if ($lf->field_in_session($key)) continue;
        $val = isset($source[$f]) ? (string)$source[$f] : '';
        if ($val !== '') $lf->assign_field_value($key, $val);
    }

    // The district is kept on the recipient only: the address book has none.
    if (!$lf->field_in_session($prefix . 'district') && pg_ship_to_district_ready()) {
        $district = (string)db_value("SELECT district FROM ship_tos WHERE id = '" . $rid . "'");
        if ($district !== '') $lf->assign_field_value($prefix . 'district', $district);
    }

    // country fallback to site default
    if (!$lf->field_in_session($prefix . 'country')) {
        $cur = $lf->get_field_value($prefix . 'country');
        if ($cur === '' || $cur === null) {
            $default_code = (string)db_value(
                "SELECT code FROM countries WHERE default_selected = 1 ORDER BY id ASC LIMIT 1"
            );
            if ($default_code !== '') $lf->assign_field_value($prefix . 'country', $default_code);
        }
    }

    // Arrival date — pre-select existing arrival_date_id, else default-flagged
    if (!$lf->field_in_session($prefix . 'arrival_date')) {
        if (!empty($recipient['arrival_date_id'])) {
            $lf->assign_field_value($prefix . 'arrival_date', (string)$recipient['arrival_date_id']);
        } elseif (defined('ECOMMERCE_END_OF_DAY_TIME')) {
            $aid = (string)db_value(
                "SELECT id FROM arrival_dates WHERE " . pg_arrival_dates_offered_sql(ECOMMERCE_END_OF_DAY_TIME) . "
                   AND default_selected = 1
                 ORDER BY sort_order, arrival_date LIMIT 1"
            );
            if ($aid !== '' && $aid !== '0') {
                $lf->assign_field_value($prefix . 'arrival_date', $aid);
            }
        }
    }
}

// ── Helper: countries as the express order lists them ──────────────────────
// Every country select of the widget (the design-tree select, the billing
// select and _eo_country_options()) reads this one list, so they cannot
// drift apart: rows of code and label (pg_geo_country_label(), the stored
// name in the site's language), ordered by the label
// (pg_geo_sort_by_label()). The countries table has no `status` column, so
// all rows are active. Cached per request so a multi-recipient form does
// not re-query countries once per recipient.
function _eo_country_rows()
{
    static $rows = null;
    if ($rows === null) {
        $found = db_items("SELECT code, name FROM countries");
        $rows = array();
        foreach (is_array($found) ? $found : array() as $c) {
            $rows[] = array('code' => (string)$c['code'], 'label' => pg_geo_country_label($c['name'], $c['code']));
        }
        $rows = pg_geo_sort_by_label($rows);
    }
    return $rows;
}

// ── Helper: country <option> list keyed by countries.code (NOT id) ──────────
// CRITICAL: every shipping / billing path downstream — `validate_product_for_destination`,
// `get_shipping_methods`, `get_tax_rate_for_address`, `ship_tos.country` storage,
// `orders.billing_country` storage — works on `countries.code` ('TR', 'US', …),
// NOT `countries.id`. The default `select_country()` helper uses ID for value
// which silently breaks every shipping API call (cart says "this product can't
// be shipped to your address" because the validator looks up code='233' instead
// of code='TR'). This helper produces the correct value=CODE markup.
function _eo_country_options($selected_code = '')
{
    static $default_code = null;
    if ($default_code === null) {
        // When no explicit selection, fall back to the country flagged
        // default_selected — same fallback `select_country()` uses, so the
        // picker is pre-populated with the site's default country. With more
        // than one flagged row the first by stored name wins.
        $default_code = (string)db_value(
            "SELECT code FROM countries WHERE default_selected = 1 ORDER BY name LIMIT 1"
        );
    }
    $sel_code = (string)$selected_code;
    if ($sel_code === '') $sel_code = $default_code;
    $out = '';
    foreach (_eo_country_rows() as $c) {
        $out .= '<option value="' . h($c['code']) . '"' . ($c['code'] === $sel_code ? ' selected' : '') . '>'
              . h($c['label'])
              . '</option>';
    }
    return $out;
}

// ── Helper: render shipping section (multi-recipient, Phase 2) ───────────────
// One block per ship_tos row. Each block contains:
//   • Recipient heading (when multi-recipient mode)
//   • Address fields (salutation, first/last, company, address1/2, city,
//     country, state — dual text/select, zip, phone, address_type radio)
//   • Arrival date radio group (from arrival_dates table)
//   • Shipping method picker container — JS-populated via
//     /api.php?action=get_shipping_methods (the same endpoint frontend.src.js
//     uses for the legacy template)
//
// Field naming MUST match the legacy `shipping_<rid>_*` convention so the
// existing express_order.php handler accepts the values without changes.
// Helper: walk the tree to detect whether the designer placed REAL shipping
// address inputs (eo_field bindings on shipping_*). Used by the shipping
// section renderer to AVOID emitting duplicate address fields when the
// designer has them in the tree as real elements. Excludes the dynamic
// `shipping_method` / `shipping_arrival_date_id` fields since those are
// always server-rendered, never authored in the tree.
function _eo_tree_has_real_shipping_address_fields($tree)
{
    if (!is_array($tree)) return false;
    if (isset($tree['props']['_bindings']['eo_field'])) {
        $f = (string)$tree['props']['_bindings']['eo_field'];
        if (strpos($f, 'shipping_') === 0
            && !preg_match('/^shipping_\d+_/', $f)  // skip already-rewritten per-rid names
            && $f !== 'shipping_method'
            && $f !== 'shipping_arrival_date_id') {
            return true;
        }
    }
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $child) {
            if (_eo_tree_has_real_shipping_address_fields($child)) return true;
        }
    }
    return false;
}

// ── "We cannot ship to this address" ─────────────────────────────────────
// Drawn in a recipient's method box when no method serves the address. A
// quiet grey line there left visitors wondering why "Complete Order" kept
// failing; this names the problem and the way out. The reason the shipping
// code gave (a product that cannot go there, no zone for the country, …)
// follows it, and staff also get where the setting lives.
function _eo_no_shipping_notice_html($detail = '')
{
    $html = '<div class="alert alert-warning small mb-0 pg-eo-no-shipping" role="alert">'
          . '<div class="fw-semibold mb-1"><i class="bi bi-truck me-2" aria-hidden="true"></i>' . h(lang('We cannot ship to this address')) . '</div>'
          . '<div>' . h(lang('No shipping method serves this address yet, so the order cannot be completed. Check the country and the address, or contact us.')) . '</div>'
          . ((string)$detail !== '' ? '<div class="mt-1">' . h((string)$detail) . '</div>' : '');
    if (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ROLE') && (int)USER_ROLE < 3) {
        $url = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/')
             . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'pinegrap') . '/view_shipping_methods.php';
        $html .= '<hr class="my-2"><div>' . h(lang('Only staff see this: enable a shipping method and add this country to one of its zones.'))
               . ' <a href="' . h($url) . '" class="alert-link">' . h(lang('Shipping Methods')) . '</a></div>';
    }
    return $html . '</div>';
}

// A Y-m-d date, or '' for an empty, zero (0000-00-00) or malformed one.
function _eo_real_date($date)
{
    $date = trim((string)$date);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1) return '';
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $date : '';
}

// A recipient's custom requested arrival date for the arrival choice $aid:
// what the visitor last posted ($posted) or else the date stored on the
// ship_tos row ($r: arrival_date_id, arrival_date) when that row chose $aid.
// ship_tos has no custom_arrival_date_<id> column; reopening the checkout
// read one and left the box and the method lookup without a date.
function _eo_custom_arrival_value($posted, array $r, $aid)
{
    $posted = trim((string)$posted);
    if ($posted !== '') return $posted;
    if ((string)$aid === '' || (string)($r['arrival_date_id'] ?? '') !== (string)$aid) return '';
    return _eo_real_date($r['arrival_date'] ?? '');
}

// The custom arrival date box's min and max attributes: no day before $today
// (Y-m-d) can be picked, and none after the choice's latest allowed date
// ($max) when it has a real one.
function _eo_custom_arrival_bounds($max, $today)
{
    $today = _eo_real_date($today);
    $max   = _eo_real_date($max);
    return ($today !== '' ? ' min="' . h($today) . '"' : '')
         . ($max !== '' ? ' max="' . h($max) . '"' : '');
}

// The custom arrival date box of one arrival choice. It has no label of its
// own (the choice's radio label sits above it), so it is read by the
// choice's name. A hidden box (another choice is picked) is disabled: its
// date is not posted, and a day outside its bounds cannot block the order's
// submit.
function _eo_custom_arrival_input($name, $value, $max, $today, $is_sel, $choice_name)
{
    $choice_name = trim((string)$choice_name);
    if ($choice_name === '') $choice_name = lang('Requested Arrival Date');
    return '<input type="date" class="form-control form-control-sm" name="' . h($name) . '" value="' . h($value) . '"'
         . _eo_custom_arrival_bounds($max, $today)
         . ($is_sel ? '' : ' disabled')
         . ' aria-label="' . h($choice_name) . '">';
}

// $include_address_fields: when TRUE (default), renders the full address
// form (first_name, last_name, ..., country/state/zip/phone, address_type)
// followed by arrival-date + shipping-method picker — legacy behaviour for
// trees that don\'t have real shipping_* eo_field bindings as DOM elements.
// When FALSE, only the dynamic extras (arrival date radios + shipping
// method picker) are rendered — used when the tree already contains real
// address inputs so they\'re not duplicated.
function _eo_render_shipping_section($recipients, $lf, $form_id, $widget_id, $include_address_fields = true)
{
    $multi_mode = (defined('ECOMMERCE_RECIPIENT_MODE') && ECOMMERCE_RECIPIENT_MODE === 'multi-recipient');
    $count = count($recipients);

    // Pull active arrival dates ONCE for all recipients (date window + cutoff
    // logic mirrors the legacy template's filter at shipping_address_and_arrival.php:135).
    $arrival_dates = array();
    if (defined('ECOMMERCE_END_OF_DAY_TIME')) {
        // The window the purchase (express_order.php) accepts: enabled,
        // started, and not past ECOMMERCE_END_OF_DAY_TIME of the last day.
        // `default_selected` is REQUIRED — the recipient-block render reads
        // it to honor the admin's chosen default radio (otherwise the form
        // shows whatever happens to be first in sort order, which the
        // operator may not have meant).
        $arrival_dates = db_items(
            "SELECT id, name, arrival_date, custom, custom_maximum_arrival_date, default_selected
             FROM arrival_dates WHERE " . pg_arrival_dates_offered_sql(ECOMMERCE_END_OF_DAY_TIME) . "
             ORDER BY sort_order ASC, id ASC"
        );
        if (!is_array($arrival_dates)) $arrival_dates = array();
    }

    // Country options come from the code-keyed helper above. Using
    // ID-based options here would silently break shipping — see
    // `_eo_country_options()` comment for the full rationale.
    // Salutation options
    $sal_options = function_exists('get_salutation_options') ? get_salutation_options() : array('' => '');

    $out = '';
    foreach ($recipients as $idx => $r) {
        $rid = (int)$r['id'];
        // Pre-fill priority: liveform session value (visitor's most recent
        // edit) > ship_tos column (DB stored value).
        $get = function ($field) use ($lf, $r, $rid) {
            $key = 'shipping_' . $rid . '_' . $field;
            if ($lf) {
                $v = $lf->get_field_value($key);
                if ($v !== '' && $v !== null) return (string)$v;
            }
            return isset($r[$field]) ? (string)$r[$field] : '';
        };

        // Heading: recipient name when multi-recipient, generic otherwise.
        $heading = '';
        if ($multi_mode && $count > 1) {
            $rname = isset($r['ship_to_name']) && (string)$r['ship_to_name'] !== ''
                        ? (string)$r['ship_to_name'] : (string)lang('Recipient');
            $heading = '<h3 class="h6 text-muted mt-3 mb-2">'
                     . h(lang('Shipping address')) . ' — ' . h($rname)
                     . '</h3>';
        }

        // Address block
        $sal_html = '';
        $sel_sal = $get('salutation');
        foreach ($sal_options as $label => $val) {
            $sal_html .= '<option value="' . h($val) . '"' . ($val === $sel_sal ? ' selected' : '') . '>' . h($label) . '</option>';
        }
        // Country options use CODE as value (matches ship_tos.country storage
        // + every shipping/tax validator downstream).
        $countries_with_selected = _eo_country_options($get('country'));

        $addr_type = $get('address_type');
        if (!in_array($addr_type, array('residential', 'business'), true)) $addr_type = 'residential';

        // The city row takes the country's words, İlçe for Turkey
        // (pg_address_labels_html()).
        $ship_country = ($get('country') !== '') ? $get('country') : _eo_default_country();
        $row = function ($label, $field, $type = 'text', $required = false, $col = '6') use ($rid, $get, $ship_country, $lf) {
            $name = 'shipping_' . $rid . '_' . $field;
            $req = $required ? ' <span class="text-danger">*</span>' : '';
            $req_attr = $required ? ' required' : '';
            $lab = ($field === 'city') ? pg_address_labels_html($label, 'city', 'shipping_' . $rid . '_country', $ship_country)
                                       : array('text' => h($label), 'attrs' => '');
            $marks = ($type === 'tel') ? pg_address_phone_box_marks($name, $lf) : array('', '', '');
            return '<div class="col-12 col-md-' . h($col) . ' mb-3">'
                 . '<label class="form-label small fw-semibold" for="' . h($name) . '"' . $lab['attrs'] . '>' . $lab['text'] . $req . '</label>'
                 . '<input type="' . h($type) . '" class="form-control' . $marks[0] . '" id="' . h($name) . '" name="' . h($name) . '" value="' . h($get($field)) . '"' . $req_attr . $marks[1] . '>'
                 . $marks[2]
                 . '</div>';
        };

        $out .= '<div class="pg-eo-recipient mb-4 p-3 border rounded"'
              .  ' data-pg-eo-recipient="' . $rid . '"'
              .  ' data-pg-eo-rid="' . $rid . '">';
        $out .= $heading;

        // ── Address fields (conditional) ─────────────────────────────────
        // When the designer placed real shipping_* inputs in the tree
        // (eo_field bindings), skip this block to avoid duplicate fields.
        // Country select / state field / zip / phone / address_type are all
        // either editable on canvas or covered by the country dropdown\'s
        // server-injected option list.
        if ($include_address_fields) {
            // Salutation (narrow)
            $out .= '<div class="row">';
            $out .= '<div class="col-12 col-md-3 mb-3">'
                  . '<label class="form-label small fw-semibold" for="shipping_' . $rid . '_salutation">' . h(lang('Salutation')) . '</label>'
                  . '<select class="form-select" id="shipping_' . $rid . '_salutation" name="shipping_' . $rid . '_salutation">' . $sal_html . '</select>'
                  . '</div><div class="col-md-9"></div>';
            $out .= $row(lang('First Name'), 'first_name', 'text', true);
            $out .= $row(lang('Last Name'),  'last_name',  'text', true);
            $out .= $row(lang('Company'),    'company',    'text', false);
            $out .= $row(lang('Address 1'),  'address_1',  'text', true);
            $out .= $row(lang('Address 2'),  'address_2',  'text', false);
            $out .= $row(lang('City'),       'city',       'text', true);

            // District: optional, shown by pg_ship_to_district_script() while
            // the carrier asks for it and the country is not Turkey (a
            // Turkish address's city box is its district).
            if (pg_ship_to_district_ready()) {
                $district_name = 'shipping_' . $rid . '_district';
                $asks = pg_ship_to_district_method_asks(isset($r['shipping_method_id']) ? (int)$r['shipping_method_id'] : 0);
                $out .= '<div class="col-12 col-md-6 mb-3" data-pg-district-wrap>'
                      . '<label class="form-label small fw-semibold" for="' . h($district_name) . '">' . h(lang('District')) . '</label>'
                      . '<input type="text" class="form-control" id="' . h($district_name) . '" name="' . h($district_name) . '" value="' . h($get('district')) . '" maxlength="50"'
                      . ' data-pg-district="shipping_' . $rid . '_country" data-pg-district-codes="' . h(implode(',', pg_ship_to_district_tr_codes())) . '"'
                      . ($asks ? ' data-pg-district-asks="1"' : '') . '>'
                      . '</div>';
            }

            // Country select
            $out .= '<div class="col-12 col-md-6 mb-3">'
                  . '<label class="form-label small fw-semibold" for="shipping_' . $rid . '_country">' . h(lang('Country')) . ' <span class="text-danger">*</span></label>'
                  . '<select class="form-select" id="shipping_' . $rid . '_country" name="shipping_' . $rid . '_country" required data-pg-eo-rid="' . $rid . '">'
                  . '<option value="">' . h(lang('Select...')) . '</option>'
                  . $countries_with_selected
                  . '</select>'
                  . '</div>';

            // The state's code is what `validate_product_for_destination` and
            // `get_tax_rate_for_address` look up against `states.code`.
            $out .= _eo_state_row_html('shipping_' . $rid . '_', $get('state'), _eo_country_states($ship_country),
                pg_address_labels_html(lang('State / Province'), 'state', 'shipping_' . $rid . '_country', $ship_country));

            // Zip + phone. The star follows the country, as the state's does (_eo_state_list_scripts()).
            $zip_asked = _eo_zip_asked($ship_country);
            $out .= '<div class="col-12 col-md-6 mb-3">'
                  . '<label class="form-label small fw-semibold" for="shipping_' . $rid . '_zip_code">' . h(lang('Zip / Postal Code'))
                  . _eo_zip_star_html('shipping_' . $rid . '_', $zip_asked)
                  . '</label>'
                  . '<input type="text" class="form-control" id="shipping_' . $rid . '_zip_code" name="shipping_' . $rid . '_zip_code" value="' . h($get('zip_code')) . '"' . ($zip_asked ? ' required' : '') . '>'
                  . '</div>';
            $out .= $row(lang('Phone'), 'phone_number', 'tel', false);

            // Address type
            $out .= '<div class="col-12 mb-3">'
                  . '<label class="form-label small fw-semibold d-block">' . h(lang('Address Type')) . '</label>'
                  . '<div class="form-check form-check-inline">'
                  .   '<input class="form-check-input" type="radio" name="shipping_' . $rid . '_address_type" id="shipping_' . $rid . '_address_type_res" value="residential"' . ($addr_type === 'residential' ? ' checked' : '') . '>'
                  .   '<label class="form-check-label" for="shipping_' . $rid . '_address_type_res">' . h(lang('Residential')) . '</label>'
                  . '</div>'
                  . '<div class="form-check form-check-inline">'
                  .   '<input class="form-check-input" type="radio" name="shipping_' . $rid . '_address_type" id="shipping_' . $rid . '_address_type_biz" value="business"' . ($addr_type === 'business' ? ' checked' : '') . '>'
                  .   '<label class="form-check-label" for="shipping_' . $rid . '_address_type_biz">' . h(lang('Business')) . '</label>'
                  . '</div>'
                  . '</div>';

            $out .= '</div>'; // /row
        } else {
            // When address fields are SKIPPED, emit a hidden address_type
            // input set to 'residential' so the server-side validator (which
            // checks ship_tos.address_type) gets a sensible default. The
            // shipping-method calculator JS reads address_type for some
            // carriers (residential vs business surcharges).
            $out .= '<input type="hidden" name="shipping_' . $rid . '_address_type" value="' . ($addr_type ?: 'residential') . '">';
            // Heading (only when not already shown above)
            if ($heading === '') {
                $out .= '<div class="text-muted small mb-2">'
                      . '<i class="bi bi-truck me-1"></i>'
                      . h(lang('Shipping method')) . '</div>';
            }
        }

        // Arrival date radios
        if (!empty($arrival_dates)) {
            $sel_aid = $get('arrival_date_id');  // numeric arrival_dates.id
            if ($sel_aid === '' || $sel_aid === '0') {
                // Pick the row admin marked default_selected. The old
                // implementation `foreach { $sel = id; if (default) break; }`
                // always landed on the LAST row when nothing was marked default
                // — matching "Talep Edilen Varış Tarihi" (SDATE) on stock
                // installs even though "AT-ONCE" is the admin's choice.
                // Now: scan for the explicit default_selected row first; if
                // none found, fall back to the FIRST row (sorted by sort_order
                // when the query loaded $arrival_dates).
                $sel_aid = '';
                foreach ($arrival_dates as $ad) {
                    if (!empty($ad['default_selected'])) {
                        $sel_aid = (string)$ad['id'];
                        break;
                    }
                }
                if ($sel_aid === '' && !empty($arrival_dates)) {
                    $sel_aid = (string)$arrival_dates[0]['id'];
                }
            }
            $out .= '<div class="mb-3">'
                  . '<label class="form-label small fw-semibold d-block">' . h(lang('Requested Arrival Date')) . '</label>';
            foreach ($arrival_dates as $ad) {
                $aid     = (int)$ad['id'];
                $is_sel  = ((string)$aid === (string)$sel_aid);
                $name_id = 'shipping_' . $rid . '_arrival_date_' . $aid;
                $is_custom = !empty($ad['custom']);
                $out .= '<div class="form-check">'
                      . '<input class="form-check-input pg-eo-arrival-radio" type="radio"'
                      .   ' name="shipping_' . $rid . '_arrival_date" id="' . h($name_id) . '" value="' . $aid . '"'
                      .   ' data-pg-eo-rid="' . $rid . '"'
                      .   ($is_sel ? ' checked' : '') . '>'
                      . '<label class="form-check-label" for="' . h($name_id) . '">' . h($ad['name']) . '</label>'
                      . '</div>';
                if ($is_custom) {
                    $cd_name = 'shipping_' . $rid . '_custom_arrival_date_' . $aid;
                    $cd_val  = _eo_custom_arrival_value($get('custom_arrival_date_' . $aid), $r, $aid);
                    $cd_max  = isset($ad['custom_maximum_arrival_date']) ? $ad['custom_maximum_arrival_date'] : '';
                    $out .= '<div class="ms-4 mt-1 mb-2 pg-eo-custom-arrival" data-pg-eo-rid="' . $rid . '" data-pg-eo-arrival-id="' . $aid . '"'
                          .   ($is_sel ? '' : ' style="display:none"') . '>'
                          . _eo_custom_arrival_input($cd_name, $cd_val, $cd_max, date('Y-m-d'), $is_sel, (string)$ad['name'])
                          . '</div>';
                }
            }
            $out .= '</div>';
        }

        // Shipping method picker — JS-populated container. A recipient with
        // no method yet carries 0 in ship_tos; posting that 0 back satisfied
        // the handler's "select a shipping method" check, so an order could
        // go through with no method and no shipping charge whenever the
        // script had not filled the choice in. Empty until one is picked.
        $_eo_method_val = $get('shipping_method_id');
        if ((int)$_eo_method_val <= 0) $_eo_method_val = '';
        // A liveform value from the last submit wins over the stored one. The
        // page posts the method the visitor chose beside an empty choice too
        // (method_wanted), so it comes back with the date that offers it.
        foreach (array('method_wanted', 'method') as $_eo_posted_field) {
            $_eo_posted_method = $get($_eo_posted_field);
            if ((int)$_eo_posted_method > 0) $_eo_method_val = (string)(int)$_eo_posted_method;
        }
        $_eo_method_own = $_eo_method_val;

        // Without the script nothing fills the list below, and no method can
        // be picked. When the country is already known (an earlier submit,
        // the address book) the methods are worked out here, the same way
        // api.php does for the script, and offered as plain radios that post
        // the method themselves. The script adopts them (renames them and
        // posts through the hidden input, which starts disabled for that
        // reason) and redraws the list whenever the address changes.
        $_eo_status_text = lang('Enter address to see options.');
        $_eo_status_html = '';   // the "cannot ship here" notice, when that is the answer
        $_eo_server_list = '';
        $_eo_country     = $get('country');
        if ($_eo_country !== '') {
            if (!function_exists('get_shipping_methods')) {
                require_once(PG_FUNCTIONS_DIR . '/shipping.php');
            }
            $_eo_aid  = isset($sel_aid) ? (string)$sel_aid : '';
            $_eo_resp = get_shipping_methods(array(
                'ship_to_id'      => $rid,
                'address_1'       => $get('address_1'),
                'state'           => $get('state'),
                'zip_code'        => $get('zip_code'),
                'country'         => $_eo_country,
                'arrival_date_id' => $_eo_aid,
                'arrival_date'    => ($_eo_aid !== '') ? _eo_custom_arrival_value($get('custom_arrival_date_' . $_eo_aid), $r, $_eo_aid) : '',
                'chosen_method_id' => $_eo_method_own,
            ));
            if (is_array($_eo_resp) && ($_eo_resp['status'] ?? '') === 'success' && !empty($_eo_resp['shipping_methods'])) {
                $_eo_methods = array_values($_eo_resp['shipping_methods']);
                // The visitor's own method, or the default while they have
                // none; nothing when theirs is gone (pg_shipping_method_choice()).
                $_eo_choice = $_eo_resp['choice'];
                $_eo_pick = ($_eo_choice['chosen'] !== '') ? $_eo_choice['chosen'] : $_eo_choice['default'];
                $_eo_method_val = $_eo_pick;
                if ($_eo_choice['notice'] !== '') {
                    $_eo_status_html = '<div class="alert alert-' . ($_eo_choice['state'] === 'gone' ? 'warning' : 'info') . ' small mb-0" role="alert">' . h($_eo_choice['notice']) . '</div>';
                } else {
                    $_eo_status_text = ($_eo_pick === '') ? lang('Please select a shipping method.') : '';
                }
                foreach ($_eo_methods as $_m) {
                    $_mid  = (string)$_m['id'];
                    $_mdom = 'pg_eo_ship_' . $rid . '_' . $_mid;
                    $_eo_server_list .= '<div class="form-check d-flex align-items-center justify-content-between border-bottom py-2">'
                        . '<div>'
                        .   '<input class="form-check-input pg-eo-method-radio" type="radio" name="shipping_' . $rid . '_method"'
                        .     ' id="' . h($_mdom) . '" value="' . h($_mid) . '" data-pg-eo-rid="' . $rid . '"'
                        .     ' data-pg-eo-cost="' . h((string)(float)$_m['cost']) . '"'
                        .     ($_mid === $_eo_pick ? ' checked' : '') . '>'
                        .   '<label class="form-check-label ms-2" for="' . h($_mdom) . '">'
                        .     '<strong>' . h((string)$_m['name']) . '</strong>'
                        .     ((string)$_m['description'] !== '' ? '<div class="small text-muted">' . h((string)$_m['description']) . '</div>' : '')
                        .   '</label>'
                        . '</div>'
                        . '<div class="ms-3 fw-semibold">' . (((float)$_m['cost'] == 0) ? h(lang('Free')) : $_m['cost_info']) . '</div>'
                        . '</div>';
                }
            } elseif (is_array($_eo_resp) && ($_eo_resp['code'] ?? '') === 'arrival_date') {
                // A missing or past requested arrival date is no address
                // problem: its own message, not the "cannot ship here" notice.
                $_eo_status_text = (string)$_eo_resp['message'];
            } else {
                $_eo_status_html = _eo_no_shipping_notice_html(is_array($_eo_resp) ? (string)($_eo_resp['message'] ?? '') : '');
            }
        }
        $out .= '<div class="pg-eo-shipping-methods mt-3" data-pg-eo-rid="' . $rid . '">'
              . '<label class="form-label small fw-semibold d-block">' . h(lang('Shipping Method')) . '</label>'
              . '<div class="text-muted small pg-eo-methods-status"' . (($_eo_status_html === '' && $_eo_status_text === '') ? ' style="display:none"' : '') . '>' . ($_eo_status_html !== '' ? $_eo_status_html : h($_eo_status_text)) . '</div>'
              . '<div class="pg-eo-methods-list mt-2">' . $_eo_server_list . '</div>'
              . '<input type="hidden" name="shipping_' . $rid . '_method" value="' . h($_eo_method_val) . '" class="pg-eo-method-input"'
              .   ($_eo_server_list !== '' ? ' disabled' : '') . '>'
              . '<input type="hidden" name="shipping_' . $rid . '_method_wanted" value="' . h($_eo_method_own) . '" class="pg-eo-method-wanted">'
              . '</div>';

        $out .= '</div>'; // /pg-eo-recipient
    }

    return $out;
}

// ── Helper: emit per-widget JS (shipping calculator) ────────────────────────
// The state and the zip code follow the country by _eo_state_list_scripts().
//   • Shipping method calculator: debounced fetch of /api.php?action=get_shipping_methods
//      whenever the visitor finishes editing address fields. Renders methods
//      as radio buttons; on selection, updates the hidden shipping_<rid>_method
//      input AND the sidebar shipping cost in-place.
//
// $recipients is passed so the JS knows the rids it needs to wire. $totals
// carries what the totals table was drawn with, in the base currency's minor
// units: the recipients' stored shipping ('shipping_drawn'), the shipping the
// order is charged ('shipping', a minor unit lower where the order's tax
// rates need it: pg_order_charges_reachable()), the total shown ('total'),
// what the applied gift cards pay ('gift_card_discount') and what they could
// ('gift_card_credit', 'gift_card_cards', 'gift_card_lines':
// pg_express_order_live_totals()), and the applied cards in the order they
// pay ('gift_card_rows': pg_credit_applied_cards()).
function _eo_render_widget_js($widget_id, $form_id, $needs_shipping, $recipients, $base_path, $totals = array())
{
    // Always emit at minimum the gift-card delivery-date converter — gift
    // cards can be in the cart even on a "digital order" (no ship_tos),
    // and `validate_date()` rejects HTML5 ISO dates so the visitor would
    // hit "Delivery Date must contain a valid date" without the conversion.
    // Shipping-related JS is conditional on $needs_shipping below.
    $api_url = pg_express_order_api_url($base_path);
    $rids = array();
    if ($needs_shipping && is_array($recipients)) {
        foreach ($recipients as $r) $rids[] = (int)$r['id'];
    }
    $rids_json = json_encode($rids);
    $api_url_json = json_encode($api_url);
    $form_id_json = json_encode($form_id);

    // DATE_FORMAT — site-wide setting that drives `validate_date()`'s
    // expectation. The HTML5 `<input type="date">` always returns ISO
    // `YYYY-MM-DD`; the server's date validator wants `DD/MM/YYYY` (when
    // DATE_FORMAT='day_month') or `MM/DD/YYYY` (month_day). The JS converts
    // the custom arrival date it sends to the shipping methods API; the
    // form itself posts its date inputs as ISO, which validate_date() takes.
    $date_format_json = json_encode(defined('DATE_FORMAT') ? DATE_FORMAT : 'month_day');

    // Pre-translated labels — passed as JSON-encoded strings into the JS
    // template. Keeping the lang() calls server-side means visitors get the
    // localized text without bloating the JS with a translate() helper.
    $_eo_label_enter_addr   = json_encode((string)lang('Select country to see shipping options.'));
    $_eo_label_calculating  = json_encode((string)lang('Calculating shipping…'));
    $_eo_label_no_methods   = json_encode((string)lang('No shipping methods available for this address.'));
    // The notice drawn when no method serves the address; the reason the
    // server gave replaces the placeholder (or the line goes).
    $_eo_no_ship_tpl        = json_encode(_eo_no_shipping_notice_html('__PG_EO_DETAIL__'));
    $_eo_label_network_err  = json_encode((string)lang('The shipping methods cannot be read now. They will be asked for again when there is a connection.'));
    $_eo_label_pick_method  = json_encode((string)lang('Please select a shipping method.'));
    $_eo_label_free         = json_encode((string)lang('Free'));
    $_eo_label_credit_wait  = json_encode((string)lang('There is no connection now. Your choice will be sent when the connection is back.'));
    $_eo_label_pick_date    = json_encode((string)lang('Please pick an arrival date.'));
    $_eo_label_exp_format   = json_encode((string)lang('MM/YY'));
    $_eo_label_exp_month    = json_encode((string)lang('The expiration month must be between 01 and 12.'));
    $_eo_label_exp_past     = json_encode((string)lang('The card expiry date has already passed.'));

    $_eo_ship_drawn   = (int)($totals['shipping_drawn'] ?? 0);
    $_eo_ship_untaxed = json_encode((string)($totals['shipping_untaxed'] ?? ''), JSON_HEX_TAG);
    $_eo_ship_charged = (int)($totals['shipping'] ?? $_eo_ship_drawn);
    $_eo_total_shown  = (int)($totals['total'] ?? 0);
    $_eo_gift_drawn   = (int)($totals['gift_card_discount'] ?? 0);
    $_eo_gift_credit  = (int)($totals['gift_card_credit'] ?? 0);
    $_eo_gift_cards   = (int)($totals['gift_card_cards'] ?? 0);
    $_eo_gift_lines   = (int)($totals['gift_card_lines'] ?? 0);
    $_eo_gift_rows    = json_encode(array_map(function ($card) {
        return array(!empty($card['credit']) ? 1 : 0, (int)$card['amount']);
    }, (array)($totals['gift_card_rows'] ?? array())));
    $_eo_other_lines  = (int)($totals['discount'] ?? 0) + (int)($totals['tax'] ?? 0);
    // The "amount charged" row is written in the base currency with its code.
    $_eo_base_symbol  = json_encode(pg_plain_text_currency_symbol(defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : ''), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    $_eo_base_code    = json_encode(defined('BASE_CURRENCY_CODE') ? ' ' . BASE_CURRENCY_CODE : '', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    // The card surcharge percentage in thousandths of a percent, the units
    // pg_percent_of() multiplies by.
    $_eo_surcharge_units = (defined('ECOMMERCE_SURCHARGE_PERCENTAGE') && (float)ECOMMERCE_SURCHARGE_PERCENTAGE > 0)
        ? (int)pg_decimal_units(ECOMMERCE_SURCHARGE_PERCENTAGE, 3)
        : 0;
    // The cart currency's smallest unit in hundredths: the surcharge is taken
    // in whole units of a currency without decimals, as submit_order() takes it.
    $_eo_money_step = function_exists('pg_market_cart_step') ? max(1, (int) pg_market_cart_step()) : 1;

    // A market's cart is kept in the currency it is printed in, so the script
    // writes its amounts as they are; the page's rate is for base amounts.
    $_eo_as_kept = (pg_order_display() !== null) ? 'true' : 'false';

    // Inline script. Idempotent — multiple express_order widgets on the
    // same page register only one global init via window.__pgEoInit.
    return pg_ship_to_district_script() . <<<HTML
<script>
(function(){
    var FORM_ID     = {$form_id_json};
    var API_URL     = {$api_url_json};
    var RIDS        = {$rids_json};
    var DATE_FORMAT = {$date_format_json};
    var SHIP_DRAWN   = {$_eo_ship_drawn};
    var SHIP_CHARGED = {$_eo_ship_charged};
    var SHIP_UNTAXED = {$_eo_ship_untaxed};
    var TOTAL_SHOWN  = {$_eo_total_shown};
    // What the applied gift cards pay of the drawn total, what they hold
    // (store credit apart) and the part of the total credit cannot pay.
    var GIFT_DRAWN = {$_eo_gift_drawn}, GIFT_CREDIT = {$_eo_gift_credit}, GIFT_CARDS = {$_eo_gift_cards}, GIFT_LINES = {$_eo_gift_lines}, GIFT_ROWS = {$_eo_gift_rows};
    var SURCHARGE_UNITS = {$_eo_surcharge_units};
    var MONEY_STEP = {$_eo_money_step};
    var AS_KEPT = {$_eo_as_kept};
    // The discount and the tax of the drawn total.
    var OTHER_LINES = {$_eo_other_lines};
    // The recipients without a shipping method on the page: none serves the
    // address, or the visitor has to choose one.
    var NO_METHODS = {};
    var form = document.getElementById(FORM_ID);
    if (!form) return;
    // The posted total without the card surcharge, as drawn: read before
    // any pick rewrites the hidden field.
    var POSTED_TOTAL = (function () {
        var h = form.querySelector('input[name="total"]');
        var c = h ? Math.round(parseFloat(h.value) * 100) : NaN;
        return isNaN(c) ? TOTAL_SHOWN : c;
    })();

    // Convert HTML5 <input type="date"> ISO value (YYYY-MM-DD) into the
    // format `validate_date()` accepts (DD/MM/YYYY for day_month sites,
    // MM/DD/YYYY for month_day sites). The PHP `prepare_form_data_for_input`
    // helper later normalizes this back to ISO for storage.
    function isoToServerDate(iso) {
        if (!iso) return '';
        var m = String(iso).match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!m) return iso;  // not ISO — pass through unchanged
        return (DATE_FORMAT === 'month_day')
            ? (m[2] + '/' + m[3] + '/' + m[1])
            : (m[3] + '/' + m[2] + '/' + m[1]);
    }

    // ── Store credit ────────────────────────────────────────────────────────
    // The box presses its own button (pg_credit_checkout_box_html()), which
    // sends the form. Here the button is pressed a moment after the last
    // click, so two quick ones send the choice the box ends on. While the
    // browser has no connection the page stays, says so, and the choice is
    // sent when the connection is back.
    var creditTimer = null, creditWaits = false, creditNote = null;
    function sendCredit() {
        creditWaits = navigator.onLine === false;
        if (!creditWaits) {
            form.elements['submit_store_credit'].click();
            return;
        }
        if (creditNote) return;
        creditNote = document.createElement('div');
        creditNote.className = 'small text-danger w-100';
        creditNote.setAttribute('role', 'status');
        form.querySelector('.store_credit').appendChild(creditNote);
        creditNote.textContent = {$_eo_label_credit_wait};
    }
    form.addEventListener('change', function (e) {
        if (!e.target || e.target.name !== 'use_store_credit') return;
        e.stopPropagation();
        clearTimeout(creditTimer);
        creditTimer = setTimeout(sendCredit, 300);
    }, true);
    window.addEventListener('online', function () {
        if (creditWaits) sendCredit();
    });

    // ── Form submit interceptor: gift-card email auto-fill ──────────────────
    // For gift-card products that ALSO have a custom form (CASE 3 in
    // _eo_render_cart_summary), auto-fill the hidden
    // `gift_card_recipient_email_address` from the billing email so
    // `express_order.php`'s validation passes WITHOUT showing a duplicate
    // "Recipient Email" field on top of the product form. Date inputs post
    // ISO as they are: validate_date() and prepare_form_data_for_input()
    // read it, and a site-format text written into an <input type="date">
    // is dropped by the browser, so the date posted empty.
    form.addEventListener('submit', function () {
        // Gift-card hidden recipient_email auto-fill from billing email.
        var billingEmail = (form.querySelector('[name="billing_email_address"]') || {}).value || '';
        if (billingEmail) {
            form.querySelectorAll('input[type="hidden"][name$="_gift_card_recipient_email_address"]').forEach(function (h) {
                if (!h.value) h.value = billingEmail;
            });
        }
    });

    // ── Card field input masks ─────────────────────────────────────────────
    // Three separate problems, one place to fix them:
    //   • Card number typed as one run of digits is unreadable and easy to
    //     mistype — group it 4-4-4-4. The server strips non-digits
    //     (submit_order.php: preg_replace('/[^0-9]/','',…)) so the spaces
    //     never reach the gateway.
    //   • Expiration must arrive as MM/YY — the server splits it on '/'
    //     (explode('/', …)) and rejects the value outright when the slash is
    //     missing. Typing "12" and moving on produced "The expiration is not
    //     valid." with nothing on screen explaining why, so the slash is
    //     inserted as soon as the month is complete.
    //   • Letters are meaningless in all three fields and only surface as a
    //     validation error two screens later. Filtered on the way in.
    //
    // inputmode/autocomplete are set here rather than in the tree so existing
    // saved trees benefit without being re-authored — mobile keyboards open
    // on the numeric pad and browsers offer stored card details.
    function pgFormatCardNumber(digits) {
        // Amex is 4-6-5, everything else 4-4-4-4. Detected from the first two
        // digits (34/37) the same way the server-side brand check does.
        var isAmex = /^3[47]/.test(digits);
        var groups = isAmex ? [4, 6, 5] : [4, 4, 4, 4];
        var out = [], pos = 0;
        for (var i = 0; i < groups.length && pos < digits.length; i++) {
            out.push(digits.substr(pos, groups[i]));
            pos += groups[i];
        }
        if (pos < digits.length) out.push(digits.substr(pos));
        return out.join(' ');
    }

    // Re-place the caret after reformatting so typing mid-string doesn't jump
    // the cursor to the end (the classic input-mask annoyance).
    function pgApplyMask(el, formatter, maxDigits) {
        function run(ev) {
            // Backspace must be able to delete a separator the mask just
            // added, otherwise the field traps the caret: remove the '/' and
            // the mask instantly puts it back. Formatters receive this flag so
            // they can skip APPENDING a trailing separator while deleting.
            var deleting = !!(ev && ev.inputType && ev.inputType.indexOf('delete') === 0);
            // The digits of an Arabic or Persian keyboard are digits too.
            var before = el.value.replace(/[\u0660-\u0669\u06F0-\u06F9]/g, function (c) { return c.charCodeAt(0) & 15; });
            var caret  = el.selectionStart;
            var digitsBeforeCaret = (before.slice(0, caret).match(/\d/g) || []).length;
            var digits = before.replace(/\D/g, '').slice(0, maxDigits);
            var after  = formatter(digits, deleting);
            if (after === el.value) return;
            el.value = after;
            // Walk forward until we've passed the same number of digits.
            var seen = 0, newCaret = after.length;
            for (var i = 0; i < after.length; i++) {
                if (seen >= digitsBeforeCaret) { newCaret = i; break; }
                if (/\d/.test(after[i])) seen++;
            }
            // Never park the caret on a separator the mask inserted — step
            // over it so the next keystroke lands on the following digit slot.
            while (!deleting && newCaret < after.length && !/\d/.test(after.charAt(newCaret))) newCaret++;
            try { el.setSelectionRange(newCaret, newCaret); } catch (e) {}
        }
        el.addEventListener('input', run);
        el.addEventListener('blur', function () { run(); });
        run();   // normalize any value restored after a failed submit
    }

    var pgCardNo = form.querySelector('[name="card_number"]');
    if (pgCardNo) {
        pgCardNo.setAttribute('inputmode', 'numeric');
        pgCardNo.setAttribute('autocomplete', 'cc-number');
        // maxlength is set to the SEPARATED length (19 digits + 4 spaces).
        // Any maxlength authored for the raw digit count would silently eat
        // the last digits once the mask inserts spaces — the field would look
        // like it just refuses the final keystroke.
        pgCardNo.setAttribute('maxlength', '23');
        pgApplyMask(pgCardNo, pgFormatCardNumber, 19);
    }

    var pgExp = form.querySelector('[name="expiration"]');
    if (pgExp) {
        pgExp.setAttribute('inputmode', 'numeric');
        pgExp.setAttribute('autocomplete', 'cc-exp');
        pgExp.setAttribute('placeholder', {$_eo_label_exp_format});
        pgExp.setAttribute('maxlength', '7');   // MM/YYYY
        pgApplyMask(pgExp, function (d, deleting) {
            // A leading digit above 1 can only be a single-digit month
            // ("3" → "03"), so the month completes without a second keystroke.
            if (d.length === 1 && d > '1') d = '0' + d;
            if (d.length < 2) return d;
            // Slash appears the moment the month is complete — typing "12"
            // shows "12/" and the year can be typed straight after, which is
            // what the visitor expects and what the server needs (it splits
            // the value on '/'). Suppressed while deleting so backspace can
            // walk back through the separator.
            if (d.length === 2) return deleting ? d : d + '/';
            // Year length follows what the visitor started typing: "20…"
            // means they're writing the century out (2026), anything else is
            // the short form (26). Without this the field kept accepting
            // digits after "12/26" and turned a finished value back into a
            // half-typed one.
            var year = d.slice(2);
            var maxYear = (year.slice(0, 2) === '20') ? 4 : 2;
            return d.slice(0, 2) + '/' + year.slice(0, maxYear);
        }, 6);

        // Minimum expiry = the current month. The server rejects past dates
        // too, but only after a full round trip — flagging it here means the
        // browser refuses to submit and points at the field.
        // setCustomValidity is cleared on every keystroke so the message can
        // never outlive the value that caused it.
        pgExp.addEventListener('input', function () { pgExp.setCustomValidity(''); });
        // Also drop the message whenever the visitor moves off card payment.
        // A custom validity message keeps blocking submit even on a HIDDEN
        // field, and the browser then reports "an invalid form control is not
        // focusable" with no visible cause — the exact failure mode the
        // `data-pg-cc-required` dance elsewhere in this widget exists to avoid.
        form.addEventListener('change', function (e) {
            if (e.target && e.target.name === 'payment_method') pgExp.setCustomValidity('');
        });
        pgExp.addEventListener('blur', function () {
            pgExp.setCustomValidity('');
            var d = pgExp.value.replace(/\D/g, '');
            if (d.length < 4) return;                 // still incomplete — say nothing
            var mm = parseInt(d.slice(0, 2), 10);
            var yy = d.slice(2);
            var year = (yy.length === 2) ? (2000 + parseInt(yy, 10)) : parseInt(yy, 10);
            if (!mm || mm < 1 || mm > 12) {
                pgExp.setCustomValidity({$_eo_label_exp_month});
                return;
            }
            var now = new Date();
            if (year < now.getFullYear() ||
                (year === now.getFullYear() && mm < (now.getMonth() + 1))) {
                pgExp.setCustomValidity({$_eo_label_exp_past});
            }
        });
    }

    var pgCvc = form.querySelector('[name="card_verification_number"]');
    if (pgCvc) {
        pgCvc.setAttribute('inputmode', 'numeric');
        pgCvc.setAttribute('autocomplete', 'cc-csc');
        pgCvc.setAttribute('maxlength', '4');
        pgApplyMask(pgCvc, function (d) { return d; }, 4);
    }

    // ── Live tax on the address the page shows ─────────────────────────────
    // submit_order() takes the tax on the posted address and refuses a total
    // above the one posted, so an address edited on the page asks the server
    // for the tax and totals again (eo_tax_totals, debounced like the method
    // fetch). Wired before the recipient check below: a cart with nothing to
    // ship is taxed on the billing address. The helpers it calls further
    // down are function declarations, hoisted past that early return.
    var TAX_FIELD = /^(billing_country|billing_state|billing_same_as_shipping|shipping_\d+_(country|state))$/;
    var taxTimer = null, taxSeq = 0;
    function taxFieldValues() {
        var body = { action: 'eo_tax_totals' };
        form.querySelectorAll('[name]').forEach(function (el) {
            if (el.disabled || !TAX_FIELD.test(el.name)) return;
            if (el.type === 'checkbox' || el.type === 'radio') {
                if (el.checked) body[el.name] = el.value || '1';
                else if (!(el.name in body)) body[el.name] = '';
                return;
            }
            body[el.name] = el.value;
        });
        return body;
    }
    function fetchTax() {
        clearTimeout(taxTimer);
        taxTimer = setTimeout(_doFetchTax, 600);
    }
    function _doFetchTax() {
        var seq = ++taxSeq;
        fetch(API_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(taxFieldValues()),
            credentials: 'same-origin'
        })
        .then(function (r) { return r.json(); })
        .then(function (json) {
            // An answer overtaken by a later edit, or no answer the page can
            // use: the page stays as drawn and submit_order() still guards.
            if (seq !== taxSeq || !json || json.status !== 'success') return;
            applyTaxTotals(json);
        })
        .catch(function () {});
    }
    function applyTaxTotals(json) {
        drawFigure('subtotal', visitorMoney(json.subtotal));
        drawFigure('discount', '-' + visitorMoney(json.discount));
        drawFigure('tax', json.tax_included || visitorMoney(json.tax));
        // The tax by name, as pg_tax_lines_html() draws it.
        (json.tax_lines || []).forEach(function (line, i, lines) {
            document.querySelectorAll('.pg-eo-tax-formatted').forEach(function (el) {
                var row = document.createElement('small');
                row.className = 'pg-tax-line';
                row.style.cssText = 'display: block; text-align: end; min-width: 9em; overflow-wrap: anywhere';
                row.appendChild(document.createElement('bdi')).textContent = line.name;
                if (lines.length > 1) {
                    row.appendChild(document.createTextNode(' '));
                    row.appendChild(document.createElement('bdi')).textContent = visitorMoney(line.amount);
                    row.lastChild.style.whiteSpace = 'nowrap';
                }
                el.appendChild(row);
            });
        });
        if (json.tax_taken_out) {
            document.querySelectorAll('.pg-eo-tax-formatted').forEach(function (el) {
                var note = document.createElement('small');
                note.className = 'pg-tax-taken-out';
                note.style.cssText = 'display: block; text-align: end; opacity: .75';
                note.textContent = json.tax_taken_out;
                el.appendChild(note);
            });
        }
        // The server's figures are taken on the shipping stored on the order;
        // they become the baselines the shipping picker moves the total from.
        TOTAL_SHOWN  = json.total_with_surcharge;
        POSTED_TOTAL = json.total;
        TOTAL_BASE = json.total;
        TOTAL_CARD = json.total_with_surcharge;
        SHIP_DRAWN   = json.shipping_drawn;
        SHIP_CHARGED = json.shipping;
        SHIP_UNTAXED = json.shipping_untaxed || '';
        OTHER_LINES = json.discount + json.tax;
        GIFT_DRAWN  = json.gift_card_discount;
        GIFT_CREDIT = json.gift_card_credit;
        GIFT_CARDS  = json.gift_card_cards;
        GIFT_LINES  = json.gift_card_lines;
        var hTotal = form.querySelector('input[name="total"]');
        var hTws = form.querySelector('input[name="total_with_surcharge"]');
        if (hTotal) hTotal.value = (json.total / 100).toFixed(2);
        if (hTws) hTws.value = (json.total_with_surcharge / 100).toFixed(2);
        // The renewals' amounts hold the tax too.
        if (json.card_saved) form.querySelectorAll('[data-pg-eo-card-saved]').forEach(function (el) { el.textContent = json.card_saved; });
        if (json.renewals) form.querySelectorAll('[data-pg-renewal]').forEach(function (el) { el.innerHTML = json.renewals; });
        syncPayment();
        // A method picked on the page is not stored yet: it is counted
        // again on the new baselines.
        redrawShipping();
    }
    form.addEventListener('change', function (e) {
        if (e.target && e.target.name && TAX_FIELD.test(e.target.name)) fetchTax();
    });

    // ── Card surcharge by payment method ───────────────────────────────────
    // submit_order() adds the card surcharge only when the card pays, so the
    // surcharge row and the total with it are shown while the card is the
    // method picked (or the only one), the total without it for any other.
    // Both figures move with the live tax answer and a shipping pick.
    var TOTAL_BASE = POSTED_TOTAL, TOTAL_CARD = TOTAL_SHOWN;
    var BASE_SYMBOL = {$_eo_base_symbol}, BASE_CODE = {$_eo_base_code};
    function cardPays() {
        var p = form.querySelector('input[name="payment_method"]:checked')
            || form.querySelector('input[type="hidden"][name="payment_method"]');
        return !p || p.value === 'Credit/Debit Card';
    }
    // ── Payment methods and card fields ────────────────────────────────────
    // The card fields show, and are required, only while the order is paid by
    // card; at a total of 0 no method is asked and none is posted, unless a
    // line is paid again later (submit_order() asks for one then). Follows
    // every change of the method and of the total on the page.
    // A hidden required field would stop the submit with nothing to see, so
    // the card inputs carry data-pg-cc-required and get the real attribute
    // here; the plain one of an older saved design is turned into it.
    var paymentWasDue = true;
    function syncPayment() {
        var box = form.querySelector('[data-pg-eo-methods]');
        if (!box) return;
        var due = TOTAL_BASE > 0 || box.hasAttribute('data-pg-eo-recurring');
        var note = form.querySelector('[data-pg-eo-nothing-due]');
        var inputs = form.querySelectorAll('input[name="payment_method"]');
        box.style.display = due ? '' : 'none';
        if (note) note.style.display = due ? 'none' : '';
        inputs.forEach(function (el) { el.disabled = !due; });
        // No method is left to pay with: a purchase could only be answered
        // that one is required.
        if (box.hasAttribute('data-pg-eo-none')) {
            form.querySelectorAll('[name="submit_purchase_now"]').forEach(function (el) {
                el.disabled = due;
                el.style.display = due ? 'none' : '';
            });
        }
        var picked = form.querySelector('input[name="payment_method"]:checked')
            || form.querySelector('input[type="hidden"][name="payment_method"]');
        // Where the payment service draws the card fields, the site's own
        // never take a card: they stay hidden while its box is not there.
        var card = due && !!picked && picked.value === 'Credit/Debit Card'
            && (!box.hasAttribute('data-pg-eo-hosted') || !!form.querySelector('[data-pg-payment-hosted]'));
        form.querySelectorAll('[data-pg-eo-cc-fields]').forEach(function (cc) {
            cc.querySelectorAll('input[required]:not([data-pg-cc-required])').forEach(function (el) {
                el.setAttribute('data-pg-cc-required', '1');
            });
            cc.style.display = card ? '' : 'none';
            cc.querySelectorAll('[data-pg-cc-required]').forEach(function (el) {
                if (card) el.setAttribute('required', '');
                else el.removeAttribute('required');
            });
        });
        // Nothing to pay today: the card is only saved, and the service's
        // fields are the ones for that.
        form.querySelectorAll('[data-pg-eo-card-saved]').forEach(function (el) {
            el.style.display = (card && TOTAL_BASE <= 0) ? '' : 'none';
        });
        if (form.pgHosted && form.pgHosted.total) form.pgHosted.total(cardPays() ? TOTAL_CARD : TOTAL_BASE);
        // The parts that follow the method by themselves (the service's
        // fields, the cash-on-delivery code) hear that it came or went.
        if (due !== paymentWasDue) {
            paymentWasDue = due;
            if (inputs.length) inputs[0].dispatchEvent(new Event('change', { bubbles: true }));
        }
    }
    // Going back to the page brings the visitor's choice back without an event.
    window.addEventListener('pageshow', syncPayment);

    function showTotalForMethod() {
        syncPayment();
        if (SURCHARGE_UNITS <= 0) return;
        var card = cardPays();
        drawFigure('surcharge', visitorMoney(TOTAL_CARD - TOTAL_BASE));
        showRow('.pg-eo-surcharge-row', card && TOTAL_CARD > TOTAL_BASE);
        if (TOTAL_CARD > 0) drawTotal(card ? TOTAL_CARD : TOTAL_BASE);
    }
    // The figures of the summary: each stands in the page as often as the
    // design placed it (_eo_mark_summary_figures()).
    // Rounded half up as pg_visitor_money() does: toFixed() alone turned the
    // 269.955 of a converted 299.95 into 269.95 beside the server's 269.96.
    function visitorMoney(cents) {
        return formatCost(Math.round(parseFloat((cents * moneyRate()).toPrecision(12))) / 100);
    }
    function drawFigure(name, text) {
        // On a right-to-left page the minus would stand after the amount
        // (pg_rtl_text_marks()).
        if (document.documentElement && document.documentElement.dir === 'rtl' && text.charAt(0) === '-') text = '\u200E' + text;
        document.querySelectorAll('.pg-eo-' + name + '-formatted').forEach(function (el) { el.textContent = text; });
    }
    function drawTotal(cents) {
        drawFigure('total', visitorMoney(cents));
        // What the gateway takes, in the base currency.
        drawFigure('charged', (window.software_format_money
            ? software_format_money(cents / 100, BASE_SYMBOL, '')
            : BASE_SYMBOL + (cents / 100).toFixed(2)) + BASE_CODE);
    }
    // !important, as the server writes it: a row's own class may set a
    // display (d-flex).
    function showRow(selector, on) {
        document.querySelectorAll(selector).forEach(function (row) {
            if (on) row.style.removeProperty('display');
            else row.style.setProperty('display', 'none', 'important');
        });
    }
    form.addEventListener('change', function (e) {
        if (e.target && e.target.name === 'payment_method') showTotalForMethod();
    });
    showTotalForMethod();

    // Shipping JS only runs when there are recipients. For digital orders
    // (RIDS empty) the script terminates here after wiring the date
    // converter and the card masks — no shipping picker, no AJAX, no extra
    // listeners.
    if (!RIDS.length) return;

    // ── Shipping method fetch (debounced per recipient) ────────────────────
    // Only the answer of a recipient's last request is drawn: methodSeq moves
    // on with every change of the address, so an answer to an earlier one is
    // dropped. unread holds the recipients whose methods could not be read;
    // their address is asked for again when the browser reports a connection,
    // when a field of it is left, and by the clock while no server is reached.
    var debounceTimers = {}, methodSeq = {}, unread = {};
    function fetchMethods(rid) {
        methodSeq[rid] = (methodSeq[rid] || 0) + 1;
        delete unread[rid];
        clearTimeout(debounceTimers[rid]);
        debounceTimers[rid] = setTimeout(function () { _doFetch(rid); }, 600);
    }
    function askAgain(rid) {
        if (unread[rid]) _doFetch(rid);
    }
    window.addEventListener('online', function () { RIDS.forEach(askAgain); });
    form.addEventListener('focusout', function (e) {
        var m = /^shipping_(\d+)_(address_1|city|state|zip_code|country)$/.exec((e.target && e.target.name) || '');
        if (m) askAgain(m[1]);
    });
    function _doFetch(rid) {
        clearTimeout(debounceTimers[rid]);
        delete unread[rid];
        var seq = methodSeq[rid] = (methodSeq[rid] || 0) + 1, reached = false;
        var statusEl = form.querySelector('.pg-eo-shipping-methods[data-pg-eo-rid="' + rid + '"] .pg-eo-methods-status');
        var listEl   = form.querySelector('.pg-eo-shipping-methods[data-pg-eo-rid="' + rid + '"] .pg-eo-methods-list');
        if (!statusEl || !listEl) return;

        var addr1 = (form.querySelector('[name="shipping_' + rid + '_address_1"]') || {}).value || '';
        var city  = (form.querySelector('[name="shipping_' + rid + '_city"]')      || {}).value || '';
        var state = (form.querySelector('[name="shipping_' + rid + '_state"]:not([disabled])') || {}).value || '';
        var zip   = (form.querySelector('[name="shipping_' + rid + '_zip_code"]') || {}).value || '';
        var ctry  = (form.querySelector('[name="shipping_' + rid + '_country"]')  || {}).value || '';
        // Country-only minimum gate. Pinegrap shipping rates are country-
        // (and zone-) based, not city/district-based — so we don't need
        // address_1 or city to be filled to surface the available method
        // list. The visitor sees options as soon as they pick a country;
        // street address remains required at form submit (HTML5 `required`)
        // for the address itself, just not for the rate query.
        if (!ctry) {
            statusEl.style.display = '';
            statusEl.textContent = {$_eo_label_enter_addr};
            return;
        }

        // Arrival date — when a CUSTOM arrival date is the active radio,
        // we must read its date input value and pass it as `arrival_date`
        // (the API rejects custom selections without a valid date with
        // "Sorry, the requested arrival date is not valid"). For non-
        // custom selections (e.g. "At Once"), we just send the id and let
        // the API resolve the date from arrival_dates.arrival_date.
        var arrivalIdEl = form.querySelector('input[name="shipping_' + rid + '_arrival_date"]:checked');
        var arrivalId   = arrivalIdEl ? arrivalIdEl.value : '';
        var arrivalDate = '';
        if (arrivalId) {
            var custInp = form.querySelector('[name="shipping_' + rid + '_custom_arrival_date_' + arrivalId + '"]');
            if (custInp) {
                arrivalDate = custInp.value || '';
                // Custom date picked but not filled yet → don't ping the
                // API (it would error). Show a hint instead so the
                // visitor knows to pick a date.
                if (!arrivalDate) {
                    statusEl.style.display = '';
                    statusEl.textContent = {$_eo_label_pick_date};
                    return;
                }
            }
        }

        statusEl.style.display = '';
        statusEl.textContent = {$_eo_label_calculating};
        listEl.innerHTML = '';

        var body = {
            action:          'get_shipping_methods',
            ship_to_id:      rid,
            address_1:       addr1,
            city:            city,
            state:           state,
            zip_code:        zip,
            country:         ctry,
            arrival_date_id: arrivalId,
            // Convert ISO YYYY-MM-DD from the date input → server's
            // DATE_FORMAT-aware format. Server's validate_date rejects ISO.
            arrival_date:    isoToServerDate(arrivalDate),
            chosen_method_id: wantedInput(rid).value
        };

        fetch(API_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
            credentials: 'same-origin'
        })
        .then(function (r) { reached = true; return r.json(); })
        .then(function (json) {
            if (seq !== methodSeq[rid]) return;
            if (!json || json.status !== 'success' || !Array.isArray(json.shipping_methods) || json.shipping_methods.length === 0) {
                // A plain grey line here is easy to miss, and the order then
                // fails at "Complete Order" with no visible reason: say that
                // this address cannot be shipped to, and why.
                var detail = (json && json.message) ? String(json.message) : '';
                var hidNone = form.querySelector('.pg-eo-shipping-methods[data-pg-eo-rid="' + rid + '"] .pg-eo-method-input');
                if (hidNone) hidNone.value = '';
                // No method, no shipping: the summary drops the last one's.
                NO_METHODS[rid] = true;
                redrawShipping();
                statusEl.style.display = '';
                // A missing or past requested arrival date is no address
                // problem: its own message, not the "cannot ship here" notice.
                if (json && json.code === 'arrival_date') {
                    statusEl.textContent = detail;
                    return;
                }
                statusEl.innerHTML = {$_eo_no_ship_tpl}.replace('<div class="mt-1">__PG_EO_DETAIL__</div>',
                    detail ? '<div class="mt-1">' + escapeHtml(detail) + '</div>' : '');
                return;
            }
            renderMethods(rid, json.shipping_methods, json.choice);
        })
        .catch(function () {
            if (seq !== methodSeq[rid]) return;
            unread[rid] = true;
            statusEl.style.display = '';
            statusEl.textContent = {$_eo_label_network_err};
            // The browser does not always report that the connection is back.
            if (!reached) debounceTimers[rid] = setTimeout(function () { askAgain(rid); }, 10000);
        });
    }
    // Holds the method the visitor chose, '' while the page's default is
    // ticked; it stays when that method is not offered, so it comes back with
    // the date or the address that offers it.
    function wantedInput(rid) {
        return form.querySelector('.pg-eo-shipping-methods[data-pg-eo-rid="' + rid + '"] .pg-eo-method-wanted') || { value: '' };
    }
    function renderMethods(rid, methods, choice) {
        var listEl = form.querySelector('.pg-eo-shipping-methods[data-pg-eo-rid="' + rid + '"] .pg-eo-methods-list');
        var hidEl  = form.querySelector('.pg-eo-shipping-methods[data-pg-eo-rid="' + rid + '"] .pg-eo-method-input');
        var statusEl = form.querySelector('.pg-eo-shipping-methods[data-pg-eo-rid="' + rid + '"] .pg-eo-methods-status');
        if (!listEl || !hidEl || !statusEl) return;
        // The server says which one is ticked (pg_shipping_method_choice()):
        // the visitor's own, or the default while they have none; nothing when
        // theirs is gone, and the page asks for another.
        var pick = choice.chosen || choice.default;
        if (choice.notice) {
            statusEl.innerHTML = '<div class="alert alert-' + (choice.state === 'gone' ? 'warning' : 'info') + ' small mb-0" role="alert">' + escapeHtml(choice.notice) + '</div>';
        } else {
            statusEl.textContent = pick ? '' : {$_eo_label_pick_method};
        }
        statusEl.style.display = (choice.notice || !pick) ? '' : 'none';
        var html = '';
        methods.forEach(function (m) {
            var id = 'pg_eo_ship_' + rid + '_' + m.id;
            var sel = (pick === String(m.id));
            var cost = (m.cost === 0) ? {$_eo_label_free} : (m.cost_info || (m.cost + ''));
            html += '<div class="form-check d-flex align-items-center justify-content-between border-bottom py-2">'
                 +   '<div>'
                 +     '<input class="form-check-input pg-eo-method-radio" type="radio" name="pg_eo_ship_picker_' + rid + '"'
                 +       ' id="' + id + '" value="' + m.id + '" data-pg-eo-rid="' + rid + '"'
                 +       ' data-pg-eo-cost="' + (m.cost || 0) + '"'
                 +       (sel ? ' checked' : '') + '>'
                 +     '<label class="form-check-label ms-2" for="' + id + '">'
                 +       '<strong>' + escapeHtml(m.name || '') + '</strong>'
                 +       (m.description ? '<div class="small text-muted">' + escapeHtml(m.description) + '</div>' : '')
                 +     '</label>'
                 +   '</div>'
                 +   '<div class="ms-3 fw-semibold">' + cost + '</div>'
                 + '</div>';
        });
        listEl.innerHTML = html;
        updateMethodSelection(rid, pick);
    }
    // Puts the ticked method ('' for none) in the posted field and in the totals.
    function updateMethodSelection(rid, id) {
        var hidEl = form.querySelector('.pg-eo-shipping-methods[data-pg-eo-rid="' + rid + '"] .pg-eo-method-input');
        if (!hidEl) return;
        hidEl.value = id;
        if (id) delete NO_METHODS[rid]; else NO_METHODS[rid] = true;
        redrawShipping();
    }
    // Shows the shipping of the methods picked and moves the totals with it:
    // the cost summed across all recipients, in the base currency's minor
    // units. While the methods picked are the ones the page was drawn with,
    // the shipping is the one the order is charged: a minor unit lower where
    // the order's tax rates need it (pg_order_charges_reachable() on the
    // server). With none picked it is the stored one, or none where the page
    // has no method for a recipient.
    // The line under the shipping that says it is without tax, as the server
    // worded it; it goes while nothing is charged.
    function drawUntaxedNote(show) {
        document.querySelectorAll('.pg-eo-shipping-formatted').forEach(function (el) {
            var note = el.querySelector('.pg-shipping-untaxed');
            if (note) note.remove();
            if (!show) return;
            note = document.createElement('small');
            note.className = 'pg-shipping-untaxed text-muted';
            note.style.display = 'block';
            note.textContent = SHIP_UNTAXED;
            el.style.textAlign = 'end';
            el.appendChild(note);
        });
    }
    function redrawShipping() {
        var total = 0, picked = form.querySelectorAll('input.pg-eo-method-radio:checked');
        picked.forEach(function (r) {
            total += parseFloat(r.getAttribute('data-pg-eo-cost') || 0);
        });
        var shipCents = Math.round(total * 100);
        if (picked.length ? shipCents === SHIP_DRAWN : !Object.keys(NO_METHODS).length) shipCents = SHIP_CHARGED;
        if (RIDS.length) {
            drawFigure('shipping', shipCents > 0 ? visitorMoney(shipCents) : (picked.length && !Object.keys(NO_METHODS).length ? {$_eo_label_free} : '—'));
        }
        drawUntaxedNote(SHIP_UNTAXED !== '' && shipCents > 0);
        recomputeSidebarTotal(shipCents);
    }
    // The store credit in what the applied cards pay, each paying in its turn
    // (pg_credit_discount_split()).
    function creditPart(gift) {
        var left = gift, credit = 0, plain = false;
        GIFT_ROWS.forEach(function (row) {
            var take = Math.min(left, row[1]);
            if (row[0]) credit += take; else plain = true;
            left -= take;
        });
        return plain ? credit : gift;
    }
    function recomputeSidebarTotal(shipCents) {
        // A page that shows no total keeps the posted one as drawn, so
        // submit_order() still asks the visitor to confirm a higher total.
        var totalSpan = document.querySelector('.pg-eo-total-formatted') || document.querySelector('.pg-eo-total-base-formatted');
        if (!totalSpan) return;
        // The total the page was drawn with, moved by the difference between
        // the shipping picked now and the shipping it was drawn with: the
        // discount and the tax stay as the server worked them out. The gift
        // cards pay what they hold of the new total, as
        // pg_gift_card_applied_discount() has them pay, and the card
        // surcharge is taken again on the rest as submit_order() takes it
        // (pg_percent_of()); while the shipping is the one drawn, the drawn
        // figures stay as they are.
        var base = POSTED_TOTAL, cents = TOTAL_SHOWN, gift = GIFT_DRAWN;
        if (shipCents !== SHIP_CHARGED) {
            var whole = Math.max(0, POSTED_TOTAL + GIFT_DRAWN + shipCents - SHIP_CHARGED);
            var room = Math.max(0, whole - GIFT_LINES);
            var credit = Math.min(GIFT_CREDIT, room);
            credit -= credit % MONEY_STEP;
            var cards = Math.min(GIFT_CARDS, room - credit);
            cards -= cards % MONEY_STEP;
            gift = credit + cards;
            base = whole - gift;
            cents = base;
            if (SURCHARGE_UNITS > 0) {
                cents += Math.round(base * SURCHARGE_UNITS / 100000 / MONEY_STEP) * MONEY_STEP;
            }
        }
        // Store credit on a line of its own: the plain cards' line is the rest.
        var ofCredit = document.querySelector('.pg-eo-store-credit-formatted') ? creditPart(gift) : 0;
        drawFigure('store-credit', '-' + visitorMoney(ofCredit));
        showRow('.pg-eo-store-credit-row', creditPart(gift) > 0);
        drawFigure('gift-card', '-' + visitorMoney(gift - ofCredit));
        showRow('.pg-eo-gift-card-row', gift > 0);
        showRow('.pg-eo-plain-gift-card-row', gift - creditPart(gift) > 0);
        // A classic layout's subtotal line, hidden while it repeats the total.
        showRow('.pg-eo-subtotal-row', OTHER_LINES + shipCents + gift > 0);
        drawFigure('total-base', visitorMoney(base));
        drawTotal(cents);
        totalSpan.setAttribute('data-pg-eo-total-cents', base);
        totalSpan.setAttribute('data-pg-eo-total-with-surcharge-cents', cents);
        // The posted totals follow the shown one: submit_order() refuses an
        // order whose total is above the one posted, and the picked method's
        // cost reaches ship_tos only with this POST, so a total left as drawn
        // refused the first submit of every paid method.
        var hTotal = form.querySelector('input[name="total"]');
        var hTws = form.querySelector('input[name="total_with_surcharge"]');
        if (hTotal) hTotal.value = (base / 100).toFixed(2);
        if (hTws) hTws.value = (cents / 100).toFixed(2);
        TOTAL_BASE = base;
        TOTAL_CARD = cents;
        showTotalForMethod();
        // The instalment plans are priced on the total (_eo_installment_sync_js()).
        form.dispatchEvent(new CustomEvent('pg-eo-total', { bubbles: true, detail: cents }));
    }
    // software_money_format / software_format_money come from frontend.js
    // and write money the way the server does; the fallback below only
    // matters on a page without them.
    function moneyFormat() {
        return (typeof software_money_format !== 'undefined' && software_money_format) ? software_money_format : null;
    }
    function moneyRate() {
        var f = moneyFormat();
        return (!AS_KEPT && f && f.rate > 0) ? f.rate : 1;
    }
    function formatCost(amount) {
        var f = moneyFormat();
        if (f && window.software_format_money) return software_format_money(amount, f.symbol, f.suffix);
        // Match the server-side currency formatter as best we can. The exact
        // symbol comes from the existing rendered span.
        var ref = document.querySelector('.pg-eo-subtotal-formatted');
        var sym = '';
        if (ref) {
            var m = ref.textContent.match(/[^0-9,.\-\s]+/);
            if (m) sym = m[0];
        }
        return sym + amount.toFixed(2);
    }
    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' })[c];
        });
    }

    // The date control drawn over a date input (pg_fields.js) shows the
    // input's disabled state once it is told.
    function refreshField(inp) {
        if (window.pgFields && window.pgFields.refresh) window.pgFields.refresh(inp);
    }

    // ── Wire listeners per recipient ────────────────────────────────────────
    RIDS.forEach(function (rid) {
        // Country triggers the method fetch (its state control is switched
        // by pg_sa_state_script())
        var ctry = form.querySelector('[name="shipping_' + rid + '_country"]');
        if (ctry) {
            ctry.addEventListener('change', function () {
                fetchMethods(rid);
            });
        }
        // Address fields → refetch on change. Listened on the form: the
        // state's name moves between its text box and its pick list when the
        // country changes (pg_sa_state_script()), so a listener bound to the
        // control named at load would miss the other one.
        var addrNames = ['address_1', 'city', 'state', 'zip_code'].map(function (f) {
            return 'shipping_' + rid + '_' + f;
        });
        form.addEventListener('change', function (e) {
            if (e.target && e.target.name && addrNames.indexOf(e.target.name) !== -1) fetchMethods(rid);
        });
        // Arrival date radios — refetch + show/hide custom date input
        form.querySelectorAll('input.pg-eo-arrival-radio[data-pg-eo-rid="' + rid + '"]').forEach(function (r) {
            r.addEventListener('change', function () {
                // Toggle custom date input visibility; a hidden date is not
                // posted, and a date out of its bounds there would block the
                // submit with no visible message.
                // Only this recipient's boxes: every recipient has the same
                // arrival choice ids.
                form.querySelectorAll('.pg-eo-custom-arrival[data-pg-eo-rid="' + rid + '"]').forEach(function (cd) {
                    cd.style.display = 'none';
                    cd.querySelectorAll('input').forEach(function (inp) { inp.disabled = true; refreshField(inp); });
                });
                var custWrap = form.querySelector('.pg-eo-custom-arrival[data-pg-eo-rid="' + rid + '"][data-pg-eo-arrival-id="' + r.value + '"]');
                if (custWrap) {
                    custWrap.style.display = '';
                    custWrap.querySelectorAll('input').forEach(function (inp) { inp.disabled = false; refreshField(inp); });
                }
                fetchMethods(rid);
            });
        });
        // Custom arrival DATE input change → refetch (the picked date affects
        // which methods can deliver by then; without this listener the rate
        // list goes stale once the visitor changes the date).
        form.querySelectorAll('.pg-eo-custom-arrival[data-pg-eo-rid="' + rid + '"] input[type="date"]').forEach(function (inp) {
            inp.addEventListener('change', function () { fetchMethods(rid); });
        });
        // Method picker → update hidden input + sidebar
        // A click on the method the page has ticked already is a choice too, and sends no change.
        var pickMethod = function (e) {
            if (e.target && e.target.classList && e.target.classList.contains('pg-eo-method-radio')) {
                var trid = e.target.getAttribute('data-pg-eo-rid');
                if (String(trid) !== String(rid)) return;
                // Only the visitor's own tick is a choice; it answers what the page asked.
                wantedInput(rid).value = e.target.value;
                var asked = form.querySelector('.pg-eo-shipping-methods[data-pg-eo-rid="' + rid + '"] .pg-eo-methods-status');
                if (asked) asked.style.display = 'none';
                updateMethodSelection(rid, e.target.value);
            }
        };
        form.addEventListener('change', pickMethod);
        form.addEventListener('click', pickMethod);
        // The page may already carry the list (worked out on the server for
        // visitors without the script): adopt it — the radios become the
        // picker and the hidden input posts the choice — instead of asking
        // the server for the same list again.
        var hidInit = form.querySelector('.pg-eo-shipping-methods[data-pg-eo-rid="' + rid + '"] .pg-eo-method-input');
        var served  = form.querySelectorAll('.pg-eo-shipping-methods[data-pg-eo-rid="' + rid + '"] input.pg-eo-method-radio');
        if (hidInit) hidInit.disabled = false;
        if (served.length) {
            served.forEach(function (r) { r.name = 'pg_eo_ship_picker_' + rid; });
            var servedPick = form.querySelector('.pg-eo-shipping-methods[data-pg-eo-rid="' + rid + '"] input.pg-eo-method-radio:checked');
            updateMethodSelection(rid, servedPick ? servedPick.value : '');
        // Initial fetch as soon as a country is set (covers the prefilled
        // case — visitor lands on the page with country=TR already chosen
        // from address_book / orders, so we surface methods immediately
        // rather than making them edit something to trigger the lookup).
        } else if (ctry && ctry.value) {
            _doFetch(rid);
        }
    });
})();
</script>
HTML;
}

// ─────────────────────────────────────────────────────────────────────────────
// Express Order — recipient_loop_area support (multi-recipient designer
// customization). The designer drops a `recipient_loop_area` node into the
// tree; its children form a template that the server renders ONCE per
// shipping recipient. Field bindings (eo_field='shipping_first_name', …) are
// rewritten per iteration to `shipping_<rid>_*` so each recipient gets its
// own POST keys. Per-iteration text tokens (^^__recipient_index^^,
// ^^__recipient_name^^, ^^__recipient_id^^) are replaced at template-clone time.
//
// Single-recipient orders with a recipient_loop_area still work — the loop
// runs exactly once. Trees WITHOUT a recipient_loop_area fall through to the
// existing server-rendered _eo_render_shipping_section() pipeline (backwards
// compat).
// ─────────────────────────────────────────────────────────────────────────────

// Detect: does the tree contain at least one recipient_loop_area node?
function _eo_tree_has_recipient_loop_area($tree)
{
    if (!is_array($tree)) return false;
    if (isset($tree['type']) && $tree['type'] === 'recipient_loop_area') return true;
    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $child) {
            if (_eo_tree_has_recipient_loop_area($child)) return true;
        }
    }
    return false;
}

// Walk the tree, locate the FIRST recipient_loop_area, capture its children
// as a per-recipient template and replace the node with a marker comment.
// Returns: ['static_tree' => $tree_clone, 'template_children' => array|null]
//
// Mirrors _split_widget_tree (cart-item loop) but for recipient iteration.
// Only one recipient_loop_area is honored per widget tree (designer guard
// enforces 1-per-widget too).
function _eo_split_recipient_loop_area($tree)
{
    if (!is_array($tree)) return array('static_tree' => $tree, 'template_children' => null);
    $clone = json_decode(json_encode($tree), true);
    $template_children = null;

    $marker_node = array(
        'type'     => 'content',
        'props'    => array('contentType' => 'custom_html', 'html' => '<!--pg-recipient-loop-slot-->'),
        'children' => array(),
    );

    $walk = function (&$node) use (&$walk, &$template_children, $marker_node) {
        if (!is_array($node) || empty($node['children']) || $template_children !== null) return;
        foreach ($node['children'] as $i => $child) {
            if ($template_children !== null) return;
            if (isset($child['type']) && $child['type'] === 'recipient_loop_area') {
                $template_children = isset($child['children']) ? $child['children'] : array();
                $node['children'][$i] = $marker_node;
                return;
            }
            $walk($node['children'][$i]);
        }
    };
    $walk($clone);

    return array('static_tree' => $clone, 'template_children' => $template_children);
}

// Build per-recipient ^^__token^^ replacements for a single iteration of the
// recipient loop. Keys are tokens that the designer can place inside the
// recipient_loop_area template (text bindings on heading/paragraph/span).
//
// Tokens:
//   ^^__recipient_index^^              "1", "2", …          (1-based)
//   ^^__recipient_count^^              "3"                  (total recipients)
//   ^^__recipient_id^^                 "612"                (ship_tos.id; for input ids)
//   ^^__recipient_name^^               "Ayşe Yılmaz"        (ship_to_name, falls back to "Alıcı N")
//   ^^__recipient_address_first_name^^ session/db value for shipping_<rid>_first_name
//   ^^__recipient_address_last_name^^
//   ^^__recipient_address_address_1^^
//   ^^__recipient_address_address_2^^
//   ^^__recipient_address_city^^
//   ^^__recipient_address_state^^
//   ^^__recipient_address_zip_code^^
//   ^^__recipient_address_country^^
//   ^^__recipient_address_phone_number^^
//
// The address tokens are intended for read-only display (e.g. summary card).
// For actual input fields use _bindings.eo_field='shipping_first_name' inside
// the recipient_loop_area — the field-binding walker rewrites the name to
// shipping_<rid>_first_name automatically.
function _eo_compute_recipient_tokens($recipient, $index, $count, $lf = null)
{
    if (!is_array($recipient)) $recipient = array();
    $rid = isset($recipient['id']) ? (int)$recipient['id'] : 0;
    $get = function ($field) use ($lf, $recipient, $rid) {
        if ($lf && $rid > 0) {
            $key = 'shipping_' . $rid . '_' . $field;
            $v = $lf->get_field_value($key);
            if ($v !== '' && $v !== null) return (string)$v;
        }
        return isset($recipient[$field]) ? (string)$recipient[$field] : '';
    };

    $name = '';
    if (isset($recipient['ship_to_name']) && (string)$recipient['ship_to_name'] !== '') {
        $name = (string)$recipient['ship_to_name'];
    } else {
        $first = $get('first_name');
        $last  = $get('last_name');
        $full  = trim($first . ' ' . $last);
        if ($full !== '') {
            $name = $full;
        } else {
            $name = (string)lang('Recipient') . ' ' . $index;
        }
    }

    $addr1 = $get('address_1');
    $zip   = $get('zip_code');
    $phone = $get('phone_number');

    return array(
        '^^__recipient_index^^'                  => (string)$index,
        '^^__recipient_count^^'                  => (string)$count,
        '^^__recipient_id^^'                     => (string)$rid,
        // A list of the cart's products in the row lists this recipient's
        // (widgets_lists_checkout.php).
        '^^__ship_to_key^^'                      => (string)$rid,
        '^^__recipient_name^^'                   => h($name),
        '^^__recipient_address_first_name^^'     => h($get('first_name')),
        '^^__recipient_address_last_name^^'      => h($get('last_name')),
        '^^__recipient_address_company^^'        => h($get('company')),
        '^^__recipient_address_address_1^^'      => h($addr1),
        '^^__recipient_address_address_2^^'      => h($get('address_2')),
        '^^__recipient_address_city^^'           => h($get('city')),
        '^^__recipient_address_state^^'          => h($get('state')),
        '^^__recipient_address_zip_code^^'       => h($zip),
        '^^__recipient_address_country^^'        => h($get('country')),
        '^^__recipient_address_phone_number^^'   => h($phone),
    );
}

// Render the per-recipient template for every shipping recipient.
//
// For each $recipients row:
//   1. Deep-clone the template_children
//   2. Run _eo_apply_field_bindings with that recipient's rid → rewrites every
//      `_bindings.eo_field='shipping_X'` to `shipping_<rid>_X` and pre-fills
//      the value from liveform session (per-recipient)
//   3. Run _eo_prefill_input_values_in_tree (covers raw <input name="...">
//      shipping_<rid>_* fields if the designer typed them manually)
//   4. Render each template child to HTML, concatenate
//   5. Replace per-recipient ^^__recipient_*^^ tokens
//
// Returns the concatenated HTML for all recipients. Returns '' on no
// recipients or empty template.
function _eo_render_recipient_loop($template_children, $recipients, $lf)
{
    if (!is_array($template_children) || empty($template_children)) return '';
    if (!is_array($recipients) || empty($recipients)) return '';

    $out = '';
    $count = count($recipients);
    $i = 0;
    foreach ($recipients as $r) {
        $i++;
        $rid = isset($r['id']) ? (int)$r['id'] : 0;

        // Deep-clone the template (json round-trip — template is small).
        $clone = json_decode(json_encode($template_children), true);
        if (!is_array($clone)) continue;

        // Apply field bindings PER-RECIPIENT so the eo_field walker rewrites
        // shipping_<field> → shipping_<rid>_<field> for THIS recipient's rid.
        // Walker expects a tree node; wrap children in a synthetic root.
        $wrap = array('type' => 'root', 'props' => array(), 'children' => $clone);
        if ($lf) {
            _eo_fit_district_field($wrap, $rid);
            _eo_apply_field_bindings($wrap, $lf, $rid);
            _eo_prefill_input_values_in_tree($wrap, $lf);
            _eo_fit_state_lists($wrap, $lf, $rid);
        }
        _eo_apply_action_bindings($wrap);

        // Render each cloned child node.
        $row_html = '';
        if (!empty($wrap['children']) && is_array($wrap['children'])) {
            foreach ($wrap['children'] as $kid) {
                $row_html .= (string)_render_tree_node($kid, 0, 0);
            }
        }

        // Per-recipient token replacement (^^__recipient_index^^ etc.).
        $tokens = _eo_compute_recipient_tokens($r, $i, $count, $lf);
        $row_html = _eo_replace_tokens($row_html, $tokens);

        // The `name` of each control already carries the recipient
        // (shipping_<rid>_first_name), but the `id` did not — so with two
        // recipients on the page every <label> focused the first one's field.
        // Ids and the attributes pointing at them move together; the names
        // the server reads on POST are untouched.
        $row_html = pg_sw_uniquify_row_ids($row_html, 0, $rid);

        $out .= $row_html;
    }
    return $out;
}
