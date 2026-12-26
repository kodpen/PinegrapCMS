<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A wave's pick list on paper: the wave's name, then one row per product and
 * location in shelf order with a box to tick, its shelf address, code, name,
 * variant options, units and how many addresses want it; then the wave's
 * orders, each with its order code (Code 128 of the order number), the code
 * the Pack screen scans, and a mark where the buyer wrote a note; the notes
 * follow the codes, each once. Light paper whatever the panel theme, printed when
 * it opens. Manager and up, the orders right or the "Packing only" right.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');

$user = validate_user();
pg_pick_validate_access($user);

// One id; one sent as an array (?id[]=1) finds no wave. Orders cancelled or
// sent since leave the wave before its list is printed.
$wave = pg_pick_wave_fresh(is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0);

if (!$wave) {
    output_error(lang('The wave could not be found.'), 404);
}

$rows = '';
$lines = pg_pick_wave_lines($wave['id'], $refunded);
$addresses = pg_pick_wave_addresses($wave['id']);
// What is not in the shop, or not paid. A closed wave picks nothing any more.
$lines = pg_pack_lines_with_states($lines, ($wave['status'] === PG_WAVE_CLOSED) ? array() : pg_pack_line_states(array_column(array_filter($addresses, function ($row) {
    return (int) $row['removed_at'] === 0;
}), 'ship_to_id')));

foreach ($lines as $line) {
    $states = '';

    foreach (pg_pack_state_texts($line['state']) as $text) {
        $states .= '<div class="state">' . h($text) . '</div>';
    }

    $rows .= '
        <tr>
            <td class="tick"><span class="box"></span></td>
            <td class="bin">' . pg_rtl_isolate(h($line['bin'])) . (($line['location'] !== '') ? '<div class="options">' . pg_rtl_isolate(h($line['location'])) . '</div>' : '') . '</td>
            <td>' . pg_rtl_isolate(h($line['code'])) . '</td>
            <td>' . pg_rtl_isolate(h($line['name'])) . (($line['options']) ? '<div class="options">' . implode(' · ', array_map('pg_rtl_isolate', array_map('h', $line['options']))) . '</div>' : '') . (($line['refunded'] > 0) ? '<div class="options">' . h(pg_pack_refunded_text($line['refunded'])) . '</div>' : '') . $states . '</td>
            <td class="units">' . h(pg_format_number($line['here'], 0)) . (($line['here'] < $line['units']) ? '<div class="options">' . h(lang(array('string' => 'of {var:1}', 'vars' => array(pg_format_number($line['units'], 0))))) . '</div>' : '') . '</td>
            <td class="units">' . h(pg_format_number($line['addresses'], 0)) . '</td>
        </tr>';
}

$refunded_text = pg_pick_refunded_text($refunded);
$orders = '';
$notes = '';
$noted = array();

// The notes come after the codes: one of a thousand letters beside its code
// would push the other codes apart.
foreach (pg_pack_wave_notes($addresses, pg_order_notes(array_column($addresses, 'order_id')), pg_pick_user_sees_orders($user)) as $order_note) {
    $noted[$order_note['order_number']] = true;
    $notes .= pg_order_note_print_html($order_note['note'], '<strong>' . h(lang(array('string' => 'Order {var:1}', 'vars' => array($order_note['order_number'])))) . '</strong>', 'order-note');
}

foreach (pg_pick_wave_order_codes($addresses) as $code) {
    $recipients = isset($noted[$code['order_number']]) ? '<div class="note-mark">' . h(lang('Buyer\'s note')) . '</div>' : '';

    foreach ($code['recipients'] as $recipient) {
        $recipients .= '<div class="options">' . pg_rtl_isolate(h($recipient)) . '</div>';
    }

    $orders .= '<div class="order"><svg class="order-code" data-pg-order-code="' . h($code['order_number']) . '" role="img" aria-label="' . h($code['order_number']) . '"></svg>' . $recipients . '</div>';
}

echo
    output_header_secure(array('title' => lang('Picking list') . ' · ' . pg_pick_wave_label($wave), 'icon' => 'store')) . '
    <script>
        // A print view stands for the paper: light whatever the stored panel
        // theme. Set again on DOMContentLoaded, after backend.src.js (a
        // synchronous head script) has applied the stored theme.
        (function () {
            var pgPrintLight = function () { document.documentElement.setAttribute("data-bs-theme", "light"); };
            pgPrintLight();
            document.addEventListener("DOMContentLoaded", pgPrintLight);
        })();
    </script>
    <style type="text/css">@layer custom {
        body { background-color: white; color: black; font-family: Arial, Verdana, sans-serif; font-size: 85%; margin: 0; padding: 1em; }
        h1 { margin: 0 0 .2em 0; }
        h2 { margin: 1.5em 0 .5em 0; font-size: 1.1em; }
        table { border-collapse: collapse; width: 100%; }
        th { text-align: left; font-weight: bold; }
        td, th { border: #aaaaaa 1px solid; padding: .4em; vertical-align: top; }
        /* A code or name without a space breaks: the units stay on the paper. */
        td { overflow-wrap: anywhere; }
        td.bin, td.units { overflow-wrap: normal; }
        .tick { width: 1.6em; }
        .box { display: inline-block; width: 1em; height: 1em; border: black 1px solid; }
        .bin { font-size: 1.4em; font-weight: bold; white-space: nowrap; }
        .units { text-align: right; white-space: nowrap; }
        .options { color: #333333; font-size: .9em; }
        .state { font-weight: bold; }
        .orders { display: flex; flex-wrap: wrap; gap: 1em 2em; }
        /* A person and a firm under the bars: a long name wraps, or it would
           push the next code off its row. */
        .order { max-width: 100%; }
        .order > .options { max-width: 22em; overflow-wrap: anywhere; }
        .order-code { height: 60px; }
        /* On a line of its own: a mark beside the bars takes the blank margin a
           scanner needs. */
        .note-mark { display: table; border: black 2px solid; padding: 0 .4em; font-weight: bold; }
        .order-note { border: #aaaaaa 1px solid; margin-bottom: .5em; padding: .4em; overflow-wrap: anywhere; }
        tr { page-break-inside: avoid; }
' . (pg_tr_language_rtl(lang(array('info' => ''))) ? '
        /* Read from right to left: what the rules above place by a side is
           turned round. */
        th { text-align: right; }
        .units { text-align: left; }
' : '') . '    }</style>
    <div id="content">
        <h1>' . h(lang('Picking list')) . ' · ' . h(pg_pick_wave_label($wave)) . '</h1>
        <div>' . h(lang(array('string' => 'Made {var:1}', 'vars' => array(get_absolute_time(array('timestamp' => (int) $wave['created_at'], 'size' => 'short', 'format' => 'plain_text')))))) . '</div>
        <h2>' . h(lang('Shelves')) . '</h2>
        <table>
            <thead>
                <tr>
                    <th><span class="visually-hidden">' . h(lang('Tick')) . '</span></th>
                    <th>' . h(lang('Shelf')) . '</th>
                    <th>' . h(lang('Code')) . '</th>
                    <th>' . h(lang('Product')) . '</th>
                    <th class="units">' . h(lang('Units')) . '</th>
                    <th class="units">' . h(lang('Addresses')) . '</th>
                </tr>
            </thead>
            <tbody>' . $rows . '
            </tbody>
        </table>
        ' . (($refunded_text !== '') ? '<p>' . h($refunded_text) . '</p>' : '') . '
        ' . (($orders !== '') ? '<h2>' . h(lang('Orders')) . '</h2><div class="orders">' . $orders . '</div>' : '') . '
        ' . (($notes !== '') ? '<h2>' . h(lang('Buyers\' notes')) . '</h2>' . $notes : '') . '
    </div>
    <script src="assets/lib/JsBarcode/JsBarcode.all.min.js"></script>
    <script>
        // Each order code as Code 128 of the order number, then the print
        // dialog.
        document.querySelectorAll("[data-pg-order-code]").forEach(function (svg) {
            try {
                JsBarcode(svg, svg.getAttribute("data-pg-order-code"), { format: "CODE128", height: 40, margin: 0, fontSize: 14 });
            } catch (e) { /* a number Code 128 cannot hold stays as its label */ }
        });
        window.onload = function () {
            setTimeout(function () { window.print(); }, 500);
        };
    </script>
' . output_footer_secure();
