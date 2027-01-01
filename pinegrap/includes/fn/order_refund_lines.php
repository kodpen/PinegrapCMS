<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The order's own lines as a refund on the order screen is chosen from them:
 * read for a sale without an invoice by the ERP (erp_order_refund_lines())
 * and for every order by a site with the ERP off. There the lines are
 * optional: an amount alone is a refund too, and what the lines come to may
 * be lowered, as no return invoice follows.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * Whether the ERP is switched on: a refund by lines then comes to its return
 * invoice's figure.
 *
 * @return bool
 */
function pg_order_refund_erp_on()
{
    return defined('ERP_ENABLED') && ERP_ENABLED;
}

/**
 * Loads what works out a line's figures. With the ERP off that is the files
 * that only count, never the module (includes/erp/bootstrap.php).
 */
function pg_order_refund_lines_load()
{
    if (pg_order_refund_erp_on()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    } elseif (!defined('PG_ERP_ENTRY')) {
        define('PG_ERP_ENTRY', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
}

/**
 * The lines a refund of an order is chosen from: with the ERP on its
 * invoice's, or the order's own without one; with the ERP off always the
 * order's own.
 *
 * @param int $order_id
 * @param int $return_id a return whose own pieces do not count as given back,
 *                       0 for none
 * @return array|null erp_order_refund_lines()
 */
function pg_order_refund_lines($order_id, $return_id = 0)
{
    pg_order_refund_lines_load();

    if (pg_order_refund_erp_on()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

        return erp_order_refund_lines((int) $order_id, (int) $return_id);
    }

    $read = pg_order_refund_lines_read((int) $order_id);

    return ($read === null) ? null : pg_order_refund_lines_own($read, (int) $return_id);
}

/**
 * What the lines of a refund are made from: the order, its charged lines and
 * what earlier refunds noted.
 *
 * @param int $order_id
 * @return array|null order (the row), charged (its order_items rows),
 *                    left_out (order_items ids the order did not charge),
 *                    built (erp_order_lines()), lines (the same with nothing
 *                    given back), notes (of the refunds by lines),
 *                    noted_invoices (invoice id => its lines of this order),
 *                    events (order item id => the date in words); null when
 *                    the order cannot be read
 */
function pg_order_refund_lines_read($order_id)
{
    $order_id = (int) $order_id;
    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "' LIMIT 1");

    if (!is_array($order)) {
        return null;
    }

    $items = (array) db_items("SELECT order_items.*, " . pg_order_line_title_sql() . " AS short_description,
            products.tax_rate AS product_tax_rate, products.start AS product_start, products.selection_type AS product_selection_type
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE order_items.order_id = '" . $order_id . "' AND order_items.saved_for_later = 0
        ORDER BY order_items.id ASC");

    // Only what the order charged can be given back: a recurring line that
    // had not started yet took no money (erp_order_charged_items()).
    $charged = erp_order_charged_items($order, $items);

    // What earlier refunds by lines noted on their order_refunds rows
    // (erp_order_refund_lines_note()): the order's own lines, or an invoice's
    // under its id. Older rows carry no note.
    $notes = array();
    if (pg_schema_has('order_refunds', 'notes')) {
        $notes = array_column((array) db_items(
            "SELECT notes FROM order_refunds
            WHERE order_id = '" . $order_id . "' AND refund_type = 'refund'"), 'notes');
    }

    $built = erp_order_lines($order, $charged);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
    $events = array_column(pg_return_event_lines(array_map(function ($item) { return array('id' => (int) $item['id']); }, $charged)), 'event', 'id');

    // The lines of every invoice of this order that a note names, so what was
    // refunded on an invoice since cancelled still counts on the order's line.
    $noted_invoices = array();
    foreach (erp_order_refund_noted_invoices($notes) as $noted_id) {
        $noted_invoices[$noted_id] = (array) db_items("SELECT i.id, i.product_id FROM erp_invoice_items i
            INNER JOIN erp_invoices d ON i.invoice_id = d.id
            WHERE i.invoice_id = '" . (int) $noted_id . "' AND " . erp_invoice_line_order_sql('i', 'd') . " = '" . $order_id . "'
            ORDER BY i.line_no ASC, i.id ASC");
    }

    return array(
        'order' => $order,
        'charged' => $charged,
        'left_out' => array_values(array_diff(array_map('intval', array_column($items, 'id')),
            array_map('intval', array_column($charged, 'id')))),
        'built' => $built['lines'],
        'lines' => erp_order_refund_order_lines($built['lines'], $charged),
        'notes' => $notes,
        'noted_invoices' => $noted_invoices,
        'events' => $events,
    );
}

/**
 * The order's own lines with what was given back of each.
 *
 * Shipping and the surcharge have no order_items row, so they carry the ids
 * -1 and -2.
 *
 * left_out names the order_items rows the order did not charge
 * (erp_order_charged_items()), which no refund line stands for, so a caller
 * matching order lines to refund lines (pg_return_erp_line_map()) can pass
 * over them.
 *
 * @param array $read      pg_order_refund_lines_read()
 * @param int   $return_id pg_order_refund_lines()
 * @return array  ['source' => 'order', 'invoice_id' => 0, 'invoice_number' => '',
 *                 'lines' => array, 'left_out' => int[] order_items ids,
 *                 'step' => int the smallest unit of the lines' currency in hundredths,
 *                 'codes' => array product id => code]
 */
function pg_order_refund_lines_own(array $read, $return_id = 0)
{
    $order_id = (int) $read['order']['id'];
    $step = pg_order_money_step($order_id);

    // The pieces a customer return paid back leave no note of their lines, and
    // without an invoice no return invoice counts them either.
    $given = erp_order_refund_add_quantities(erp_order_refund_noted_lines($read['notes'], $read['lines'], $read['noted_invoices']),
        pg_return_refunded_quantities($order_id, (int) $return_id, true));

    return array('source' => 'order', 'invoice_id' => 0, 'invoice_number' => '',
        'lines' => erp_order_refund_lines_events(erp_order_refund_order_lines($read['built'], $read['charged'], $given, $step), $read['events']),
        'left_out' => $read['left_out'], 'step' => $step, 'codes' => erp_line_product_codes($read['lines']));
}

/**
 * Whether something of a refund line is left to give back. Pure.
 *
 * @param array $line of erp_order_refund_lines()
 * @return bool
 */
function pg_order_refund_line_open($line)
{
    return (float) $line['remaining_qty'] > 0.00001;
}

/**
 * The lines somebody chose, without those left at 0: none makes the refund a
 * sum where the lines are optional. Pure.
 *
 * @param mixed $posted line id => quantity as typed
 * @return array
 */
function pg_order_refund_lines_chosen($posted)
{
    return array_filter(is_array($posted) ? $posted : array(), function ($quantity) {
        return !is_scalar($quantity) || !in_array(trim((string) $quantity), array('', '0'), true);
    });
}

/**
 * What the chosen units come to after the ones given back before: all of them
 * together less the earlier ones. So the refunds of an order's lines add up to
 * the lines, however the units were divided; priced one by one each rounds its
 * tax alone, and a cent of an order given back whole stayed on it.
 *
 * @param array $source erp_order_refund_lines()
 * @param array $refund erp_order_refund_amount() of the chosen units, no error
 * @return array the same with amount and lines
 */
function pg_order_refund_lines_worth(array $source, array $refund)
{
    pg_order_refund_lines_load();

    $before = array_filter(array_map('floatval', array_column($source['lines'], 'returned_qty', 'id')));

    if (!$before) {
        return $refund;
    }

    $whole = array('lines' => array_map(function ($line) {
        return array('returned_qty' => 0, 'remaining_qty' => (float) $line['quantity'], 'returned_line_total' => 0, 'returned_discount' => 0,
            'returned_tax' => 0, 'returned_tax2' => 0, 'returned_withholding' => 0) + $line;
    }, $source['lines'])) + $source;
    $was = erp_order_refund_amount($whole, $before);
    $now = erp_order_refund_amount($whole, erp_order_refund_add_quantities($before, $refund['quantities']));

    if (($was['error'] !== '') || ($now['error'] !== '')) {
        return $refund;
    }

    foreach (array_keys($refund['lines']) as $id) {
        $refund['lines'][$id] = (int) ($now['lines'][$id] ?? 0) - (int) ($was['lines'][$id] ?? 0);
    }

    $refund['amount'] = max(0, (int) $now['amount'] - (int) $was['amount']);

    return $refund;
}

/**
 * The refusal of a part of a unit. An order sells whole units and counts them
 * so: the money of half a unit went back and the whole unit still waited, and
 * what it gave stayed. Shipping and a surcharge are no units, and a line that
 * has a part of a unit left gives that part. Pure.
 *
 * @param array $source     erp_order_refund_lines()
 * @param array $quantities refund line id => quantity (erp_order_refund_amount())
 * @return string plain text, '' for whole units; an invoice's lines are
 *                counted as the invoice sells them
 */
function pg_order_refund_lines_part_refusal(array $source, array $quantities)
{
    foreach (((string) $source['source'] === 'order') ? $source['lines'] : array() as $line) {
        $quantity = (float) ($quantities[(int) $line['id']] ?? 0);

        if (((int) $line['id'] > 0) && (abs($quantity - round($quantity)) > 0.00005) && (abs($quantity - (float) $line['remaining_qty']) > 0.00005)) {
            return lang(array('string' => '{var:1}: enter the number of pieces as a whole number.', 'vars' => array((string) $line['description'])));
        }
    }

    return '';
}

/**
 * What of the chosen lines' worth is given back where the sum may be lowered:
 * all of it unless less was typed. Pure.
 *
 * @param int      $worth what the lines come to, at most what is left
 * @param int|null $typed minor units, null when nothing was typed
 * @return int|null null for a sum that is refused: above the lines, or 0 for
 *                  lines that are worth something
 */
function pg_order_refund_lines_sum($worth, $typed)
{
    if ($typed === null) {
        return (int) $worth;
    }

    return (((int) $typed <= (int) $worth) && (((int) $typed > 0) || (((int) $worth === 0) && ((int) $typed === 0)))) ? (int) $typed : null;
}

/**
 * What is said of the sum of chosen lines: why less than they come to is
 * given back. Plain text.
 *
 * @param array $plan pg_order_refund_plan() by lines
 * @return string[] none when there is nothing to say
 */
function pg_order_refund_lines_texts(array $plan)
{
    $worth = (int) $plan['by_lines']['amount'];

    if ($plan['till'] !== null) {
        return pg_order_refund_till_texts($plan['order'], $plan['till'], $worth);
    }

    return ((int) $plan['cents'] < $worth)
        ? array(lang('The lines come to more than is left on the card (part was paid another way); the card refund stops at what is left.')) : array();
}

/**
 * The units of an order that still wait to be handed over or sent.
 *
 * @param array $order orders row
 * @return int
 */
function pg_order_refund_units_waiting(array $order)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $order_id = (int) $order['id'];

    if ((string) ($order['type'] ?? '') === 'local') {
        return (int) array_sum(array_column(pg_orders_units_to_send(array($order_id))[$order_id] ?? array(), 'to_send'));
    }

    // A line on no address is nothing that is sent.
    return (int) array_sum(array_map(function ($units) {
        return array_sum(array_column($units, 'to_send'));
    }, pg_order_address_units($order_id)));
}

/**
 * What the window says while no line is chosen: a sum names none, so the
 * units that wait go on waiting. Plain text.
 *
 * @param int $units pg_order_refund_units_waiting()
 * @return string '' for an order without such units
 */
function pg_order_refund_waiting_text($units)
{
    if ((int) $units <= 0) {
        return '';
    }

    return ((int) $units === 1)
        ? lang('No line is chosen: the unit that is still to be handed over or sent goes on waiting for the buyer.')
        : lang(array('string' => 'No line is chosen: the {var:1} units that are still to be handed over or sent go on waiting for the buyer.', 'vars' => array((int) $units)));
}

/**
 * The body of the refund window where the lines are optional: the lines, the
 * amount, which follows them and may be lowered, and what is said without a
 * line. The figures are the server's (erp_refund_preview).
 *
 * @param array  $order     orders row
 * @param array  $source    pg_order_refund_lines(), with a line left
 * @param string $amount    HTML of the amount box, whose id is
 *                          payment_refund_amount
 * @param string $whole     what is left, as the box holds it
 * @param string $sum_texts HTML said while no line is chosen
 * @param bool   $till      the money is given from the till and recorded
 * @param string $keep      the amount a refused refund came back with, kept
 *                          over the first figure of its lines; '' for none
 * @return string HTML
 */
function pg_order_refund_lines_body(array $order, array $source, $amount, $whole, $sum_texts, $till, $keep = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_stock.php');
    pg_order_refund_lines_load();

    $waiting = pg_order_refund_waiting_text(pg_order_refund_units_waiting($order));
    $config = array(
        'order' => (int) $order['id'],
        'till'  => (bool) $till,
        'whole' => (string) $whole,
        'keep'  => (string) $keep,
    );

    return '
                            <input type="hidden" name="refund_mode" value="lines">
                            <p class="small fg-secondary">' . h(lang('Choose the lines the money is for, or leave them at 0 and type an amount alone.')
                                . ($till ? ' ' . lang('Goods that come back are recorded with Record a Return instead.') : '')) . '</p>
                            ' . erp_order_refund_table_html($source) . '
                            <div class="mb-5"><button type="button" class="pg-button pg-button-quiet" id="payment_refund_all">' . h(lang('Everything')) . '</button></div>
                            ' . $amount . '
                            <p class="small fg-secondary mt-3 mb-0 d-none" id="payment_refund_worth">' . h(lang('The amount follows the chosen lines. You can lower it.')) . '</p>
                            <div class="small fg-emphasis-danger mt-3 d-none" id="payment_refund_refused" role="alert"></div>
                            <div class="small fg-emphasis-warning mt-3 d-none" id="payment_refund_capped" aria-live="polite"></div>
                            <div id="payment_refund_sum" aria-live="polite">'
                                . (($waiting !== '') ? '<p class="small fg-emphasis-warning mt-3 mb-0">' . h($waiting) . '</p>' : '') . $sum_texts . '</div>
                            <ul class="list-unstyled small fg-secondary mt-3 mb-0 d-none text-break" id="payment_refund_back" aria-live="polite"></ul>
                            ' . pg_order_refund_stock_switch_html() . '
                            <script>
                            (function () {
                                var config = ' . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP) . ';
                                var part = function (name) { return document.getElementById("payment_refund_" + name); };
                                var inputs = document.querySelectorAll("[data-refund-line]");
                                var amount = part("amount");
                                var stockSwitch = part("stock_switch");
                                var stockTexts = null;
                                var asked = 0;
                                var timer = null;
                                var chose = false;
                                var say = function (name, text) {
                                    part(name).textContent = text;
                                    part(name).classList.toggle("d-none", !text);
                                };
                                var hold = function (held) {
                                    var button = document.querySelector("#payment-refund-modal [name=submit_payment_refund]");
                                    if (button) { button.disabled = held; }
                                };
                                var stockSays = function () {
                                    part("stock_line").textContent = stockTexts ? (stockSwitch.checked ? stockTexts.on : stockTexts.off) : "";
                                };
                                // What the server says of the chosen lines; null
                                // for none and for a choice it refuses.
                                var show = function (data) {
                                    var lines = data ? data.lines_text : {};
                                    inputs.forEach(function (input) {
                                        var id = input.getAttribute("data-refund-line");
                                        document.querySelector("[data-refund-line-total=\"" + id + "\"]").textContent = lines[id] || "-";
                                    });
                                    say("capped", data ? data.notes.join(" ") : "");
                                    part("back").textContent = "";
                                    (data ? data.back : []).forEach(function (text) {
                                        var item = part("back").appendChild(document.createElement("li"));
                                        item.className = "mb-1";
                                        item.textContent = text;
                                    });
                                    part("back").classList.toggle("d-none", !data || !data.back.length);
                                    stockTexts = (data && data.stock.units > 0) ? data.stock : null;
                                    part("stock").classList.toggle("d-none", !stockTexts);
                                    part("stock").querySelector("[name=put_stock_back_shown]").disabled = !stockTexts;
                                    stockSays();
                                };
                                var ask = function (quantities) {
                                    var number = asked;
                                    window.pgTokenFetch({action: "erp_refund_preview", order_id: config.order, quantities: quantities, till: config.till ? 1 : 0}).then(function (answer) {
                                        if (number !== asked) { return; }
                                        if (!answer || (answer.status !== "success") || !answer.data) {
                                            show(null);
                                            say("refused", (answer && answer.message) || "");
                                            hold(!!(answer && answer.message));
                                            return;
                                        }
                                        show(answer.data);
                                        amount.value = config.keep || answer.data.given_box;
                                        config.keep = "";
                                        hold(false);
                                    }).catch(function () {
                                        // No answer: the save checks the sum itself.
                                        if (number === asked) { hold(false); }
                                    });
                                };
                                var refresh = function () {
                                    var quantities = {};
                                    var had = chose;
                                    asked++;
                                    window.clearTimeout(timer);
                                    inputs.forEach(function (input) {
                                        var count = Math.max(0, Math.min(parseFloat((input.value || "0").replace(",", ".")) || 0, parseFloat(input.max)));
                                        if (input.step === "1") { count = Math.floor(count); }
                                        if (count > 0) { quantities[input.getAttribute("data-refund-line")] = count; }
                                    });
                                    chose = Object.keys(quantities).length > 0;
                                    part("sum").classList.toggle("d-none", chose);
                                    part("worth").classList.toggle("d-none", !chose);
                                    say("refused", "");
                                    if (!chose) {
                                        show(null);
                                        // Back to a sum: the window starts from all that is left.
                                        if (had) { amount.value = config.whole; }
                                        hold(false);
                                        return;
                                    }
                                    hold(true);
                                    timer = window.setTimeout(function () { ask(quantities); }, 200);
                                };
                                stockSwitch.addEventListener("change", stockSays);
                                // What is said of the figure of the lines is not said of another.
                                amount.addEventListener("input", function () { say("capped", ""); });
                                inputs.forEach(function (input) { input.addEventListener("input", refresh); });
                                part("all").addEventListener("click", function () {
                                    // A credit line comes back with the goods by itself.
                                    inputs.forEach(function (input) { input.value = input.hasAttribute("data-refund-credit") ? 0 : input.max; });
                                    refresh();
                                });
                                // Quantities the browser kept over a reload.
                                refresh();
                            })();
                            </script>';
}
