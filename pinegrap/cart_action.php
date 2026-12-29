<?php
/**
 * Pinegrap - Enterprise Website Platform — System-widget cart POST handler.
 *
 * Forms rendered by `_render_system_widget_shopping_cart` (the Visual
 * Pinegrap Editor's shopping_cart widget) post here so a `header('Location: …')`
 * redirect is guaranteed to fire — handling the POST from inside the widget
 * render function fights with the page-rendering pipeline (output buffering,
 * intermediate rendering steps, etc.) and the resulting "confirm form
 * resubmission" prompt was the visible symptom.
 *
 * Supported actions (mutually exclusive per POST):
 *   submit_update_cart           — quantities[item_id] map → UPDATE order_items;
 *                                  also product-form data (a File Upload
 *                                  field's file, multipart), gift-card
 *                                  recipient rows and the recurring schedule
 *                                  of every recurring row
 *   submit_special_offer_code    — the offer code box → orders.special_offer_code
 *   submit_checkout              — the update, then on to the checkout page
 *
 * The offer code box is sent with every one of them; the update and the
 * checkout take it when it differs from the order's code.
 *
 * Required fields on every POST:
 *   send_to                      — same-host path the user returns to (the
 *                                  cart page URL the form was rendered on)
 *
 * Every form the widget renders carries get_token_field(), and the POST is
 * refused when the token does not match the visitor's session: without that
 * check a page on another site could empty or rewrite the visitor's cart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

// Nothing is sold while the shop is switched off.
pg_shop_off_refuse();

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_recipients.php');

// A body over post_max_size (a product form's file too big for the server)
// arrives with no fields and no token: the visitor goes back to the cart and
// is told why, instead of meeting the token's error.
if (pg_post_body_discarded()) {
    $lf = new liveform('shopping_cart');
    $limits = pg_upload_limits();
    $lf->add_error(h(pg_upload_body_discarded_message($limits['post_max'], $limits['file_max'])));
    session_write_close();
    go(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '');
}

// Nothing to process on a direct GET: send the visitor back to the page
// they came from. go() only honours same-host targets, so a foreign or
// missing referrer lands on the home page.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    go(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '');
}

// The token travels in every cart form (update, coupon, save for later).
validate_token_field();

// The coupon code, the offline payment switch, the quick add fields, the saved
// item and the checkout address post one value each. One posted as an array
// (special_offer_code[]=) counts as not given, so every read below gets a
// string and quick_add_product_id[] no longer reads as product 1.
pg_request_single_values(array('special_offer_code', 'offline_payment_allowed', 'quick_add_product_id', 'quick_add_quantity', 'quick_add_amount', 'quick_add_ship_to', 'quick_add_add_name', 'save_item_id', 'checkout_to'));

// The account's cart shown before the sign-in has a form of its own, and no
// order of the session stands behind it.
if (isset($_POST['held_cart'])) {
    pg_cart_held_post($_POST);
    session_write_close();
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path((isset($_POST['send_to']) && is_string($_POST['send_to'])) ? $_POST['send_to'] : '/'));
    exit;
}

// Resolve the active session order. initialize_order creates one when
// missing, so $oid is always > 0 after this call.
initialize_order();
$oid = isset($_SESSION['ecommerce']['order_id']) ? (int)($_SESSION['ecommerce']['order_id'] ?? '') : 0;

// liveform handle — used to surface "Cart updated" / coupon errors via the
// session messages pipeline so the cart widget's Messages content node can
// pick them up on the redirect-target page.
$lf = new liveform('shopping_cart');
$lf->clear_notices();

$did_mutate = false;

// ── Update quantities ───────────────────────────────────────────────────
// Use isset() not !empty() — bindable cart_update buttons may submit
// `submit_update_cart=` (empty string) when their value attr was stripped
// by an older btn renderer. The mere PRESENCE of the key marks intent.
// "Proceed to Checkout" is the same save followed by the checkout page, so
// nothing the visitor changed since the last Update is lost on the way.
$checkout = isset($_POST['submit_checkout']);
if ((isset($_POST['submit_update_cart']) || $checkout) && $oid > 0) {
    $qty_arr = (isset($_POST['quantities']) && is_array($_POST['quantities'])) ? $_POST['quantities'] : array();
    $applied = 0;
    $shipping_due = array();
    foreach ($qty_arr as $iid => $q) {
        $iid = (int)$iid;
        // Only a whole number is a quantity (pg_cart_posted_quantity()): an
        // emptied box, a minus sign, a typo or quantities[<id>][]= read as 0
        // through (int) and removed the row. The row keeps its quantity.
        $typed = is_string($q) ? mb_substr(trim($q), 0, 50) : '';
        $q = pg_cart_posted_quantity($q);
        if ($iid <= 0) continue;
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
            $lf->assign_field_value('quantities[' . $iid . ']', $typed);
            $lf->mark_error('quantities[' . $iid . ']', lang('Please enter a valid quantity.'));
            continue;
        }
        if ($q <= 0) {
            // 0 = remove, the way every removal goes: the recipient it leaves
            // empty goes too (express order would ask an address for it and
            // charge its shipping), and a gift is not put straight back.
            pg_cart_remove_line($iid);
            $applied++;
        } elseif (($q_refusal = pg_order_item_quantity_refusal($iid, $q, 'cart')) !== '') {
            // A gift card line, or one with a product form for each piece,
            // over its limit keeps its quantity: it would be charged for
            // cards it never issues or pieces nobody is asked about.
            $lf->mark_error('quantities[' . $iid . ']', h($q_refusal));
        } else {
            pg_cart_line_quantity_write($oid, $iid, $q, $line['quantity']);
            // A recipient that already has an address and a shipping method
            // is charged for what it now holds.
            if (($q != (int)$line['quantity']) && $line['ship_to_id'] && ($line['complete'] == 1)) {
                $shipping_due[] = $line['ship_to_id'];
            }
            $applied++;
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
    $don_arr = (isset($_POST['donations']) && is_array($_POST['donations'])) ? $_POST['donations'] : array();
    $don_applied = 0;
    foreach ($don_arr as $iid => $raw) {
        $iid = (int)$iid;
        if ($iid <= 0) continue;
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
            if (function_exists('remove_order_item')) {
                remove_order_item($iid);
            } else {
                db("DELETE FROM order_items WHERE id = '$iid' AND order_id = '$oid'");
            }
        } else {
            db("UPDATE order_items SET price = '" . (int)$cents . "'
                WHERE id = '$iid' AND order_id = '$oid'");
        }
        $don_applied++;
    }

    // ── Per-item product-form data save ────────────────────────────────
    // The cart widget renders order-form fields for products carrying
    // products.form=1. Field name format (legacy convention):
    //
    //   order_item_<item_id>_quantity_number_<q>_form_field_<field_id>
    //
    // We scan $_POST + $_FILES for that pattern, validate the
    // order_item belongs to THIS order (anti-tamper), then upsert into
    // form_data (DELETE existing for that item+qty+field, INSERT new).
    // A File Upload field goes through pg_pfu_cart_save() instead: the file
    // sent is checked and placed, the kept one stays when none comes.
    $_pg_form_saved = 0;
    $_pg_form_re = '/^order_item_(\d+)_quantity_number_(\d+)_form_field_(\d+)$/';
    $_pg_form_seen = array();   // part (0 the line's own form) => item id => piece => field id => true, what was posted
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
    pg_bundle_part_answers_gone_drop($oid);
    $_pg_part_forms = pg_bundle_order_part_forms($oid);
    // Combine POST + FILES so file-upload fields are detected too. POST
    // keys take precedence on overlap (file fields would be in $_FILES).
    $_pg_form_keys = array();
    foreach (array_keys($_POST) as $_pk) $_pg_form_keys[] = $_pk;
    foreach (array_keys($_FILES) as $_pk) if (!in_array($_pk, $_pg_form_keys, true)) $_pg_form_keys[] = $_pk;

    foreach ($_pg_form_keys as $key) {
        if (!preg_match($_pg_form_re, $key, $m)) continue;
        $iid = (int)$m[1];
        $qn  = (int)$m[2];
        $fid = (int)$m[3];
        if ($iid <= 0 || $qn <= 0 || $fid <= 0) continue;

        // Anti-tamper: verify the order_item belongs to this session's order
        // AND the field is owned by the order_item's product. One JOIN does both.
        $owns = db_item(
            "SELECT oi.quantity, p.form_quantity_type FROM order_items oi
             INNER JOIN form_fields ff
                ON ff.product_id = oi.product_id
               AND ff.id = '" . (int)$fid . "'
             LEFT JOIN products p ON p.id = oi.product_id
             WHERE oi.id = '" . (int)$iid . "'
               AND oi.order_id = '" . (int)$oid . "'
             LIMIT 1"
        );

        // Or by a part the set on this line holds now, whose form it asks.
        $f_part = null;
        if (!$owns && !empty($_pg_part_forms[$iid])) {
            $_pg_part_line = db_item("SELECT oi.id, oi.quantity, ff.product_id FROM order_items oi
                 INNER JOIN form_fields ff ON ff.id = '" . (int)$fid . "' AND ff.form_type = 'product'
                 WHERE oi.id = '" . (int)$iid . "' AND oi.order_id = '" . (int)$oid . "' LIMIT 1");
            $f_part = $_pg_part_line ? pg_bundle_posted_part_form($_pg_part_line, $_pg_part_forms[$iid], (int)$_pg_part_line['product_id']) : null;
            $owns = $f_part ? array('quantity' => $_pg_part_line['quantity'], 'form_quantity_type' => $f_part['form_quantity_type']) : null;
        }
        if (!$owns) continue;
        $f_part_id = $f_part ? (int)$f_part['part_product_id'] : 0;

        // A piece the line does not hold takes no answer: the page drawn
        // before a lowered quantity still posts its boxes.
        if (!pg_pfu_unit_in_line($qn, (int)$owns['quantity'], (string)$owns['form_quantity_type'], $f_part ? (int)$f_part['each'] : 1)) continue;
        // form_data numbers a line's pieces up to 127: a later one (a cart
        // filled before the limit of 100 pieces) would take that piece's place.
        // Of a part the first 100 pieces are drawn.
        if ($qn > ($f_part ? 100 : 127)) continue;
        $_pg_form_seen[$f_part_id][$iid][$qn][$fid] = true;

        // Resolve field type for proper storage of date / datetime / time.
        $f_meta = db_item("SELECT id, name, type, label, multiple, upload_folder_id, " . (pg_schema_has('form_fields', 'rules') ? 'rules' : 'NULL AS rules') . " FROM form_fields WHERE id = '" . (int)$fid . "' LIMIT 1");
        if ($f_part && is_array($f_meta)) $f_meta = pg_bundle_form_field($f_meta, $f_part);
        $f_type = is_array($f_meta) ? (string)$f_meta['type'] : 'text box';

        if ($f_type === 'file upload') {
            $f_refusal = pg_pfu_cart_save($oid, $iid, $qn, $f_meta, isset($_FILES[$key]) ? $_FILES[$key] : null,
                !empty($_POST[pg_pfu_remove_name($key)]));
            if ($f_refusal !== '') {
                $lf->mark_error($key, h($f_refusal));
            } else {
                $_pg_form_saved++;
            }
            continue;
        }

        // Collect raw value(s) from POST. Multi-select / checkbox arrays
        // collapse to a comma-joined string for storage. Any other field
        // posted as an array counts as not given, and a list entry that is
        // itself a list is dropped (pg_cf_posted_value()).
        $raw = isset($_POST[$key]) ? $_POST[$key] : '';
        $raw = pg_cf_posted_value($raw, array('type' => $f_type, 'multiple' => is_array($f_meta) ? $f_meta['multiple'] : 0));

        // A date, an e-mail address or a time that is not one, or a choice
        // outside the field's option list, is refused as the classic cart
        // refuses it: the stored value stays and the error holds checkout.
        $f_options = pg_cf_type_has_options($f_type)
            ? (array) db_values("SELECT value FROM form_field_options WHERE form_field_id = '" . (int)$fid . "'")
            : array();
        $f_error = pg_product_form_value_error(array('type' => $f_type, 'label' => is_array($f_meta) ? (string)$f_meta['label'] : ''), $raw, $f_options);
        if ($f_error !== null) {
            $lf->mark_error($key, $f_error);
            continue;
        }

        // Stored as the classic cart and the express order store it: a date
        // or a time in the shape the order screen, the prints and the e-mails
        // read, and a field with several choices as one row a choice.
        $store_type = in_array($f_type, array('date', 'date and time', 'time'), true) ? $f_type : 'standard';
        $store_vals = array();
        foreach ((is_array($raw) && $raw) ? $raw : array(is_array($raw) ? '' : $raw) as $_pv) {
            $store_vals[] = (string)prepare_form_data_for_input(trim((string)$_pv), $f_type);
        }

        // The new rows go in first and the old ones after them, so (item,
        // piece, field) never ends up with two answers and a refused write
        // leaves the one it had. An answer stored while the field was a File
        // Upload takes its file with it, or the file stays in Files with no
        // answer, out of reach of the sweep.
        $_pg_old_ids = array_map('intval', (array) db_values("SELECT id FROM form_data WHERE (order_item_id = '" . (int)$iid . "')"
            . " AND (quantity_number = '" . (int)$qn . "')"
            . " AND (form_field_id = '" . (int)$fid . "')"));
        // The row carries the field's name, as the classic cart writes it:
        // View Order, the CSV export and order completion read the label there.
        $_pg_rows = array();
        foreach ($store_vals as $store_val) {
            $_pg_rows[] = pg_product_form_answer_row(
                is_array($f_meta) ? $f_meta : array('id' => $fid),
                $oid, $iid, $qn, $store_val, $store_type
            ) + ($f_part ? array('part_product_id' => $f_part_id) : array());
        }
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_rows_replace.php');
        if (pg_list_rows_insert('form_data', $_pg_rows) === false) {
            $lf->mark_error($key, h(lang('Your answer could not be saved. Please try again later.')));
            continue;
        }
        if ($_pg_old_ids) {
            $_pg_answer_where = "form_data.id IN (" . implode(', ', $_pg_old_ids) . ")";
            pg_pfu_remove_files_where($_pg_answer_where);
            db("DELETE FROM form_data WHERE " . $_pg_answer_where);
        }
        $_pg_form_saved++;
    }

    // Check boxes and a list with every choice taken off post nothing.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
    foreach ($_pg_form_seen as $_pg_part_id => $_pg_seen) {
        pg_product_form_clear_unposted($_pg_seen, $_pg_part_id);
    }

    // The step by step checkout asks for no product form again, so a required
    // field left empty holds the shopper here; an express order asks itself.
    if ($checkout && !pg_product_form_asked_at_checkout(isset($_POST['checkout_to']) ? (string)$_POST['checkout_to'] : '')) {
        foreach (pg_product_form_cart_missing($oid) as $_pg_missing) {
            if (!$lf->check_field_error($_pg_missing['name'])) {
                $lf->mark_error($_pg_missing['name'], lang(array('string' => '{var:1} is required.', 'vars' => h($_pg_missing['label']))));
            }
        }
    }

    // ── Per-item gift-card data save ───────────────────────────────────
    // Gift cards do NOT go through form_fields/form_data — they have their
    // own products.gift_card flag and a fixed four-column row in
    // order_item_gift_cards. Field name format matches the legacy cart
    // (shopping_cart.php) so both front ends stay interchangeable:
    //
    //   order_item_<item_id>_quantity_number_<q>_gift_card_<column>
    //
    // Without this branch the cart rendered the inputs but "Update" threw
    // the visitor's typed values away, and checkout then failed on the
    // required recipient e-mail with nothing on screen to explain it.
    $_pg_gc_re    = '/^order_item_(\d+)_quantity_number_(\d+)_gift_card_(recipient_email_address|from_name|message|delivery_date)$/';
    $_pg_gc_input = array();   // [item_id][qty][column] = raw value
    foreach ($_POST as $key => $val) {
        if (is_array($val)) continue;
        if (!preg_match($_pg_gc_re, $key, $m)) continue;
        $_pg_gc_input[(int)$m[1]][(int)$m[2]][$m[3]] = trim((string)$val);
    }
    $_pg_gc_saved = 0;
    foreach ($_pg_gc_input as $iid => $by_qty) {
        // Anti-tamper: the order_item must belong to THIS order and its
        // product must actually be a gift card.
        $owns = db_item(
            "SELECT oi.quantity FROM order_items oi
             INNER JOIN products p ON p.id = oi.product_id AND p.gift_card = 1
             WHERE oi.id = '" . (int)$iid . "'
               AND oi.order_id = '" . (int)$oid . "'
             LIMIT 1"
        );
        if (!$owns) continue;

        // The quantity was saved above: a unit the line no longer holds
        // (its box still posted from the page drawn before) gets no row, and
        // a row left from before goes.
        pg_order_item_gift_cards_trim($iid, (int)$owns['quantity']);

        foreach ($by_qty as $qn => $cols) {
            if (!pg_gift_card_recipient_unit_kept($qn, (int)$owns['quantity'])) continue;

            // INPUT[type=date] posts "YYYY-MM-DD"; the column is a DATE.
            // A date of today or earlier means "send immediately", stored
            // as blank — same rule the legacy cart applies.
            $delivery = isset($cols['delivery_date']) ? $cols['delivery_date'] : '';
            if ($delivery !== '') {
                $ts = strtotime($delivery);
                $delivery = ($ts === false) ? '' : date('Y-m-d', $ts);
                if ($delivery !== '' && $delivery <= date('Y-m-d')) $delivery = '';
            }

            // Upsert — DELETE then INSERT keeps one row per (item, qty)
            // however many times the visitor presses Update.
            db("DELETE FROM order_item_gift_cards
                WHERE order_item_id = '" . (int)$iid . "'
                  AND quantity_number = '" . (int)$qn . "'");
            db("INSERT INTO order_item_gift_cards
                    (order_id, order_item_id, quantity_number,
                     from_name, recipient_email_address, message, delivery_date)
                VALUES
                    ('" . (int)$oid . "', '" . (int)$iid . "', '" . (int)$qn . "',
                     '" . e(isset($cols['from_name']) ? $cols['from_name'] : '') . "',
                     '" . e(isset($cols['recipient_email_address']) ? $cols['recipient_email_address'] : '') . "',
                     '" . e(isset($cols['message']) ? $cols['message'] : '') . "',
                     '" . e($delivery) . "')");
            $_pg_gc_saved++;
        }
    }

    // ── Recurring schedule ─────────────────────────────────────────────
    // Every recurring row gets its schedule written on every update, the
    // way legacy shopping_cart.php does: the customer's own choice when the
    // product lets the customer set it (recurring_payment_period_<id>,
    // recurring_number_of_payments_<id>, recurring_start_date_<id> — the
    // legacy field names), the product's defaults otherwise. The gateway
    // rules are the legacy ones too: ClearCommerce needs 2-999 payments and
    // always starts today, First Data needs 1-99, everyone else takes any
    // count (blank = no limit) and a start date that is not in the past.
    // A line saved for later is not on the page, so nothing is posted for it:
    // it keeps the schedule the customer chose and holds up no checkout.
    // A row that fails validation keeps its stored schedule and the message
    // lands on $lf for the widget's Messages node.
    $_rec_rows = db_items(
        "SELECT oi.id AS item_id, oi.quantity, oi.recurring_payment_period,
                p.payment_period, p.recurring_schedule_editable_by_customer,
                p.number_of_payments AS product_number_of_payments, p.start AS recurring_start_days
         FROM order_items oi
         INNER JOIN products p ON p.id = oi.product_id AND p.recurring = 1
         WHERE oi.order_id = '" . (int)$oid . "'" . pg_order_item_active_sql('oi')
    );
    $_rec_cc      = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD == true;
    $_rec_gateway = defined('ECOMMERCE_PAYMENT_GATEWAY') ? (string)ECOMMERCE_PAYMENT_GATEWAY : '';
    $_rec_periods = function_exists('get_payment_period_options') ? array_values(get_payment_period_options()) : array();
    $_rec_saved   = 0;
    pg_widget_load('cart');
    pg_widget_load('order_form');
    foreach ((array)$_rec_rows as $_rr) {
        $_riid = (int)$_rr['item_id'];
        if ($_riid <= 0 || (int)$_rr['quantity'] <= 0) continue;
        $_def = _pg_cart_recurring_defaults($_rr);
        $_period   = $_def['period'];
        $_payments = (int)$_def['payments'];
        $_start    = $_def['start_date'];

        if ((int)$_rr['recurring_schedule_editable_by_customer'] === 1) {
            $_n_period   = 'recurring_payment_period_' . $_riid;
            $_n_payments = 'recurring_number_of_payments_' . $_riid;
            $_n_start    = 'recurring_start_date_' . $_riid;
            $_row_ok = true;
            $_p = $_c = $_d = '';

            // Frequency: one of the known periods; blank falls back to the
            // product's, which is what the control was showing anyway.
            $_p = trim(is_string($_POST[$_n_period] ?? null) ? $_POST[$_n_period] : '');
            if ($_p !== '') {
                if (in_array($_p, $_rec_periods, true)) {
                    $_period = $_p;
                } else {
                    $lf->mark_error($_n_period, lang('Frequency is required.'));
                    $_row_ok = false;
                }
            }

            // Number of payments: a whole number; the gateway sets the range.
            $_c = trim(is_string($_POST[$_n_payments] ?? null) ? $_POST[$_n_payments] : '');
            if ($_c === '') {
                if ($_rec_cc && ($_rec_gateway === 'ClearCommerce' || $_rec_gateway === 'First Data Global Gateway')) {
                    $lf->mark_error($_n_payments, lang('Number of Payments is required.'));
                    $_row_ok = false;
                } else {
                    $_payments = 0;
                }
            } else {
                list($_payments, $_c_error) = pg_of_payments_check($_c, $_rec_cc, $_rec_gateway);
                if ($_c_error !== '') {
                    $lf->mark_error($_n_payments, $_c_error);
                    $_row_ok = false;
                }
            }

            // Start date: not on ClearCommerce (bills from today). The widget
            // posts Y-m-d; the legacy screen's d/m/Y is accepted as well.
            if ($_rec_cc && $_rec_gateway === 'ClearCommerce') {
                $_start = date('Y-m-d');
            } else {
                $_d = trim(is_string($_POST[$_n_start] ?? null) ? $_POST[$_n_start] : '');
                if ($_d !== '') {
                    $_iso = '';
                    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $_d, $_dm) && checkdate((int)$_dm[2], (int)$_dm[3], (int)$_dm[1])) {
                        $_iso = $_d;
                    } elseif (function_exists('validate_date') && validate_date($_d)) {
                        $_iso = prepare_form_data_for_input($_d, 'date');
                    }
                    if ($_iso === '') {
                        $lf->mark_error($_n_start, lang('Start Date must contain a valid date.'));
                        $_row_ok = false;
                    } elseif ($_iso < date('Y-m-d')) {
                        $lf->mark_error($_n_start, lang('Start Date may not contain a date in the past.'));
                        $_row_ok = false;
                    } else {
                        $_start = $_iso;
                    }
                }
            }

            if (!$_row_ok) {
                // Keep the typed values for the re-render; the row's stored
                // schedule stays as it was.
                foreach (array($_n_period => $_p, $_n_payments => $_c, $_n_start => $_d) as $_k => $_v) {
                    if (isset($_POST[$_k])) $lf->assign_field_value($_k, $_v);
                }
                continue;
            }
        }

        db("UPDATE order_items
            SET recurring_payment_period = '" . e($_period) . "',
                recurring_number_of_payments = '" . (int)$_payments . "',
                recurring_start_date = '" . e($_start) . "'
            WHERE id = '" . $_riid . "' AND order_id = '" . (int)$oid . "'");
        $_rec_saved++;
    }

    // ── Offline-payment flag (STAFF ONLY) ──────────────────────────────
    // Mirrors the render-side gate in _pg_cart_offline_payment_checkbox():
    // the feature must be on, someone must be logged in, and that user must
    // be staff (role < 3) or carry set_offline_payment. Re-checked HERE and
    // not merely at render time — the checkbox is just HTML, and a visitor
    // could otherwise POST offline_payment_allowed=1 and check out without
    // paying. An unchecked box submits nothing, so absence means "clear it".
    if (defined('ECOMMERCE_OFFLINE_PAYMENT') && ECOMMERCE_OFFLINE_PAYMENT == true
        && defined('USER_LOGGED_IN') && USER_LOGGED_IN && $oid > 0) {
        $_off_role = defined('USER_ROLE') ? (int)USER_ROLE : 99;
        $_off_can  = ($_off_role < 3);
        if (!$_off_can && defined('USER_ID') && (int)USER_ID > 0) {
            $_off_can = (int)db_value(
                "SELECT user_set_offline_payment FROM user WHERE user_id = '" . (int)USER_ID . "' LIMIT 1"
            ) === 1;
        }
        if ($_off_can) {
            $_off_val = !empty($_POST['offline_payment_allowed']) ? 1 : 0;
            db("UPDATE orders SET offline_payment_allowed = '$_off_val' WHERE id = '$oid'");
        }
    }

    // A rejected schedule field already speaks for itself; "Cart updated."
    // next to it would say the opposite of what happened to that row.
    // On the way to checkout the notice would wait for the next cart visit.
    if (!$lf->check_form_errors() && !$checkout) {
        $lf->add_notice(lang('Cart updated.'));
    }
    $did_mutate = true;
}

// ── Apply / clear coupon ────────────────────────────────────────────────
// Same isset() reasoning — bindable apply_coupon buttons could submit an
// empty value if the btn renderer ever stripped their `value` attr.
// A code typed, replaced or emptied and sent with Update or Checkout is taken
// the same way; an untouched box changes nothing.
$stored_code = ($oid > 0) ? (string)db_value("SELECT special_offer_code FROM orders WHERE id = '$oid'") : '';
pg_widget_load('cart');
$code = pg_cart_posted_offer_code($_POST, $stored_code);
$offer_code_taken = '';
if ($oid > 0 && $code !== null && (isset($_POST['submit_special_offer_code'])
    || ((isset($_POST['submit_update_cart']) || $checkout) && !pg_offer_codes_same($code, trim($stored_code))))) {
    if ($code === '') {
        // Empty submit → clear current code.
        db("UPDATE orders SET special_offer_code = '' WHERE id = '$oid'");
        $did_mutate = true;
    } else {
        // A code is kept only while one of its offers runs today, as the
        // classic cart decides: a disabled or expired offer's code would
        // replace the code already applied, give no discount and stop the
        // checkout with "not available at this time". A refused code leaves
        // the order's code as it was.
        $offer_code = function_exists('get_offer_code_for_special_offer_code')
                          ? get_offer_code_for_special_offer_code($code) : '';
        if ($offer_code && pg_special_offer_code_running($code)) {
            db("UPDATE orders SET special_offer_code = '" . e($code) . "' WHERE id = '$oid'");
            $offer_code_taken = $code;
            $did_mutate = true;
        } else {
            $lf->mark_error('special_offer_code', lang(array(
                'string' => 'The coupon "{var:1}" is invalid or expired.',
                'vars'   => array(h($code))
            )));
            // Even invalid attempts mutate session (the error message
            // belongs in the redirect target's notice block).
            $did_mutate = true;
        }
    }
}

// ── Claim a pending offer ("gift with purchase") ────────────────────────
// The cart widget's `pending_offers` section renders its own <form> whose
// submit buttons are named add_pending_offer_<offer_id>_<action_id>, plus a
// hidden `pending_offers=true` marker — the exact field shape the legacy
// /sepet template used, because add_pending_offers() parses those names with
// substr/explode rather than reading a structured payload.
//
// All the real work (validating the offer is still live, resolving or
// creating the ship_to, inserting the order_item at the discounted price)
// already lives in add_pending_offers(); we only need to route to it. Errors
// land on $lf via mark_error and surface in the widget's message area after
// the redirect below. Without its own redirect: the function would otherwise
// send the visitor to the page named by page_id, which this form does not
// post, so the site root, and skip the offer refresh below.
// Neither a gift nor a quick add goes in while the shop's prices are carried
// over to another base currency.
$add_held = (!empty($_POST['pending_offers']) || !empty($_POST['quick_add'])) && pg_base_move_sale_refuse($lf, 'quick_add_product_id');

if ($add_held) {
    $did_mutate = true;
}

if (!$add_held && !empty($_POST['pending_offers']) && $oid > 0 && function_exists('add_pending_offers')) {
    add_pending_offers($lf, false);
    $did_mutate = true;
}

// ── Quick add ───────────────────────────────────────────────────────────
// The widget's quick-add box (own <form>): pick a product from the group the
// operator configured and drop it in the cart. Same rules the legacy branch
// in shopping_cart.php:42-185 applies — availability, per-selection-type
// field, recipient requirement — but the item goes in through
// add_order_item(), so pricing, offers and shipping behave exactly as they
// do everywhere else.
//
// Offers are refreshed afterwards: a quick-added item can be the one that
// qualifies the cart for a discount, and the new offer engine adds the gift
// itself (apply_offer_gift_to_cart) instead of leaving a pending claim, so
// the visitor sees the result on the very next render.
if (!$add_held && !empty($_POST['quick_add']) && $oid > 0 && function_exists('add_order_item')) {
    $qa_pid = isset($_POST['quick_add_product_id']) ? (int)$_POST['quick_add_product_id'] : 0;
    $qa_ship_to = isset($_POST['quick_add_ship_to']) ? (string)$_POST['quick_add_ship_to'] : '';
    $qa_add_name = isset($_POST['quick_add_add_name']) ? (string)$_POST['quick_add_add_name'] : '';

    $qa_product = $qa_pid > 0 ? db_item(
        "SELECT name, enabled, short_description, price, shippable, selection_type,
                default_quantity, inventory, " . pg_stock_web_sql('products') . " AS inventory_quantity, backorder
         FROM products WHERE id = '" . e($qa_pid) . "' LIMIT 1") : null;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/catalog_reach.php');

    if (!$qa_product || pg_catalog_product_closed($qa_pid)) {
        $lf->mark_error('quick_add_product_id', lang('The item that you selected could not be found. Please select a different item to add.'));
    } elseif (($qa_product['enabled'] != 1)
              || (($qa_product['inventory'] == 1) && ($qa_product['inventory_quantity'] <= 0) && ($qa_product['backorder'] != 1))) {
        $lf->mark_error('quick_add_product_id', lang(array('string' => 'Sorry, {var:1} is not currently available.', 'vars' => h(pg_tr_data_text(pg_product_store_name($qa_product['short_description'], $qa_product['name']))))), false);
    } else {
        // A shippable product on a multi-recipient site has to say who it is
        // for; everywhere else the question does not exist.
        $qa_needs_recipient = (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING == true)
                           && (defined('ECOMMERCE_RECIPIENT_MODE') && ECOMMERCE_RECIPIENT_MODE == 'multi-recipient')
                           && ($qa_product['shippable'] == 1);

        if ($qa_needs_recipient && ($qa_ship_to === '') && (trim($qa_add_name) === '')) {
            $lf->mark_error('quick_add_ship_to', lang('The item that you attempted to add requires a recipient.'));
        } else {
            $qa_added = false;
            switch ((string)$qa_product['selection_type']) {
                case 'checkbox':
                case 'autoselect':
                    add_order_item($qa_pid, pg_product_default_quantity($qa_product['default_quantity']), 0, $qa_ship_to, $qa_add_name);
                    $qa_added = true;
                    break;

                case 'quantity':
                    // A whole number only, as the cart rows read it: stripping
                    // every non-digit turned '1.5' into 15 and '-3' into 3.
                    $qa_qty = pg_cart_posted_quantity(isset($_POST['quick_add_quantity']) ? $_POST['quick_add_quantity'] : '');
                    if (($qa_qty !== null) && ($qa_qty > 0)) {
                        add_order_item($qa_pid, $qa_qty, 0, $qa_ship_to, $qa_add_name);
                        $qa_added = true;
                    } else {
                        $lf->mark_error('quick_add_quantity', lang('Please enter a valid quantity.'));
                    }
                    break;

                case 'donation':
                    // Same locale-tolerant parse the donation rows use.
                    $qa_typed = $_POST['quick_add_amount'] ?? '';
                    $qa_amount = pg_parse_amount(is_string($qa_typed) ? $qa_typed : '');
                    $qa_cents = pg_market_cart_typed_minor($qa_amount);
                    $qa_refusal = pg_donation_amount_refusal($qa_typed, $qa_cents, pg_donation_amount_in_cart($qa_pid));
                    if ($qa_refusal === '') {
                        add_order_item($qa_pid, 1, $qa_cents, $qa_ship_to, $qa_add_name);
                        $qa_added = true;
                    } else {
                        $lf->mark_error('quick_add_amount', $qa_refusal);
                    }
                    break;

                default:
                    add_order_item($qa_pid, pg_product_default_quantity($qa_product['default_quantity']), 0, $qa_ship_to, $qa_add_name);
                    $qa_added = true;
            }

            // A line over its quantity limit was refused by add_order_item().
            $quantity_refusal = pg_line_quantity_refusal_take();
            if ($quantity_refusal !== '') {
                $qa_added = false;
                $lf->mark_error('quick_add_quantity', pg_line_quantity_refusal_html($quantity_refusal));
            }

            if ($qa_added) {
                if (function_exists('update_order_item_prices')) update_order_item_prices();
                if (function_exists('apply_offers_to_cart'))     apply_offers_to_cart();
                $lf->add_notice(lang('The item has been added to your cart.'));

                // The ad services' add to cart: returns at once unless one
                // has it ticked and the visitor consented.
                $qa_donation = ((string) $qa_product['selection_type'] === 'donation');
                pg_ad_conversion_add_to_cart($oid, (string) $qa_product['name'],
                    $qa_donation ? 1 : ($qa_qty ?? pg_product_default_quantity($qa_product['default_quantity'])),
                    $qa_donation ? $qa_cents : (int) $qa_product['price']);
            }
        }
    }
    $did_mutate = true;
}

// ── Save for later / restore-from-saved ─────────────────────────────────
// Opt-in via ECOMMERCE_SAVE_FOR_LATER config define. Operates on the
// order_items.saved_for_later flag (added in upgrade_to_2026_1_28).
//
//   submit_save_for_later=1 + save_item_id=<id>     → flip saved_for_later=1
//   submit_restore_saved=1   + save_item_id=<id>    → flip saved_for_later=0
//
// The column is probed (pg_schema_has()) so the endpoint stays stable on
// installs that haven't run the migration yet (the endpoint just no-ops
// instead of producing a query error).
if ((isset($_POST['submit_save_for_later']) || isset($_POST['submit_restore_saved']))
    && $oid > 0
    && defined('ECOMMERCE_SAVE_FOR_LATER') && ECOMMERCE_SAVE_FOR_LATER === true) {
    $_save_iid = isset($_POST['save_item_id']) ? (int)$_POST['save_item_id'] : 0;
    if ($_save_iid > 0) {
        if (pg_schema_has('order_items', 'saved_for_later')) {
            $_save_line = db_item("SELECT order_items.id, order_items.ship_to_id, order_items.product_id, order_items.product_name, order_items.calendar_event_id, products.short_description, ship_tos.complete
                                   FROM order_items
                                   LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id
                                   LEFT JOIN products ON products.id = order_items.product_id
                                   WHERE order_items.id = '$_save_iid' AND order_items.order_id = '$oid' LIMIT 1");
            if ($_save_line && ((int)$_save_line['id'] === $_save_iid)) {
                if (isset($_POST['submit_save_for_later'])) {
                    db("UPDATE order_items
                        SET saved_for_later = 1, saved_at = UNIX_TIMESTAMP()
                        WHERE id = '$_save_iid'");
                    $lf->add_notice(lang('Item saved for later.'));
                } else {
                    // Out of stock: the cart's stock check would delete the
                    // line on the next page, so it stays saved.
                    $_save_unavailable = pg_cart_restore_unavailable($_save_iid);
                    if ($_save_unavailable !== '') {
                        // A ticket saved without its date says where to choose it.
                        require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
                        $_save_date = ((int)$_save_line['calendar_event_id'] === 0) ? pg_event_ticket_only_refusal($_save_line['product_id'], $_save_unavailable) : '';
                        $lf->mark_error('save_item_id', ($_save_date !== '') ? pg_event_ticket_only_html($_save_date)
                            : lang(array('string' => 'Sorry, {var:1} is not currently available.', 'vars' => h(pg_tr_data_text($_save_unavailable)))), false);
                    } else {
                        pg_cart_restore_line($_save_iid);
                        $lf->add_notice(lang('Item restored to cart.'));
                    }
                }
                // A saved line is left out of the recipient's shipping, so a
                // recipient that already has an address and a shipping method
                // is charged again for the lines it now holds.
                if ($_save_line['ship_to_id'] && ($_save_line['complete'] == 1)) {
                    // A line that came back may not go to that address, or not
                    // by that method, so the choice is checked first.
                    if (isset($_POST['submit_save_for_later'])) {
                        require_once(PG_FUNCTIONS_DIR . '/shipping.php');
                        update_shipping_cost_for_ship_to($_save_line['ship_to_id']);
                    } elseif ($_save_unavailable === '') {
                        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_restored_shipping.php');
                        $_save_shipping = pg_cart_restored_shipping_check($_save_line['ship_to_id'], $_save_line['product_id'],
                            (trim((string)$_save_line['short_description']) !== '') ? $_save_line['short_description'] : $_save_line['product_name']);
                        if ($_save_shipping !== '') {
                            $lf->mark_error('save_item_id', $_save_shipping);
                        }
                    }
                }
                $did_mutate = true;
            }
        }
    }
}

// ── Refresh prices + offers BEFORE the redirect ─────────────────────────
// Without this the post-redirect GET would still see the pre-mutation
// discount/total until apply_offers_to_cart runs again on the cart render.
// Doing it here means the new totals are correct on the very first GET
// after this redirect.
if ($did_mutate) {
    update_order_item_prices();
    apply_offers_to_cart();
}

// ── Say what the code that was taken does ───────────────────────────────
// Known only now that the offers are worked out. A code whose conditions are
// not met stays on the order and starts to count once they are; the notice
// also holds a visitor on the way to checkout, once, as the classic cart does.
if ($offer_code_taken !== '') {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_offer_code.php');
    $offer_code_not_met = pg_cart_offer_code_not_met($oid, $offer_code_taken);
    if ($offer_code_not_met !== '') {
        $lf->add_notice($offer_code_not_met);
    } elseif (!$checkout) {
        // This notice would hold the visitor on the cart for nothing.
        $lf->add_notice(lang(array(
            'string' => 'Coupon "{var:1}" applied.',
            'vars'   => array(h($offer_code_taken))
        )));
    }
}

// ── Check the cart once more on the way to checkout ─────────────────────
// The cart page checked the quantity limits, the stock and the event places
// when it was drawn; a product may have sold out since. The checkout pages
// after it do not look again until the payment, so a line that is cut or
// taken off now keeps the visitor on the cart, where the notice says so.
if ($checkout && $oid > 0 && !$lf->check_form_errors()) {
    check_quantity($lf);
    check_inventory($lf);
    check_reservations($lf);
}

// ── Resolve redirect target ─────────────────────────────────────────────
// `send_to` is a same-host path written into the form by the widget render
// (typically the cart page URL the visitor was on). Reject absolute URLs
// (open-redirect protection) and fall back to '/' if anything looks off.
$send_to = isset($_POST['send_to']) ? (string)$_POST['send_to'] : '/';
if (!preg_match('#^(?:/|\?)#', $send_to) || stripos($send_to, '://') !== false) {
    $send_to = '/';
}

// Checkout goes on only when the save went through and something is left to
// pay for; otherwise the cart shows why (the messages above) or is empty.
if ($checkout && $oid > 0 && !$lf->check_form_errors() && !$lf->check_form_notices()) {
    $checkout_to = isset($_POST['checkout_to']) ? (string)$_POST['checkout_to'] : '';
    $items_left = (int)db_value("SELECT COUNT(*) FROM order_items WHERE order_id = '$oid'"
        . (pg_schema_has('order_items', 'saved_for_later') ? " AND saved_for_later = 0" : ''));
    if ($items_left > 0 && preg_match('#^/#', $checkout_to) && stripos($checkout_to, '://') === false && strpos($checkout_to, '//') !== 0) {
        // The shipping chosen before may not carry what the cart holds now, or
        // its day or method closed since. Asked only when the visitor leaves
        // the cart: the shipping step says what no longer holds.
        if (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING == true) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_restored_shipping.php');
            pg_cart_checkout_shipping_tell(pg_cart_checkout_shipping_check($oid), (int)($_SESSION['ecommerce']['shipping_address_and_arrival_page_id'] ?? 0));
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_next_recipient.php');
        $send_to = pg_cart_checkout_url($oid, $checkout_to, (int)($_POST['page_id'] ?? 0));
    }
}

// Flush session writes so the next request sees the notice + updated order.
session_write_close();

header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path($send_to));
exit;
