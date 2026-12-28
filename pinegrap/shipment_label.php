<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Shipping labels of an order (includes/fn/shipment_labels.php).
 *
 * POST from the order screen: open a label or a return label for an
 * address with the carrier label service its carrier takes, or cancel one,
 * or ask the marketplace for the label it makes for its own carrier (a
 * package imported from it, includes/api/outbound/labels.php); back to the
 * order with the outcome. POST from the orders list: open the
 * missing labels of the selected orders, or print their labels as one PDF
 * merged now and never kept, or book a carrier pickup for the active
 * labels of the selected orders or of one address. GET id: hands out one label's document, the
 * kept file or the service's copy; an SVG on a print page that holds it as
 * an image, or with download the SVG file itself, sandboxed. The documents
 * live under data/, which is closed to the web: this is their only door,
 * behind the order screen's own gate; a "Packing only" user GETs only the
 * label of a pack they checked (pg_pack_label_user_can()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

if (pg_post_body_discarded()) {
    output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

$user = validate_user();

// A user with the "Packing only" right alone may only GET the label of a
// pack they checked (the Pack screen opens it); checked below once the
// label is read. Everyone else passes the order screen's gate.
$packer_only = (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST')
    && ((int) $user['role'] === 3)
    && empty($user['manage_ecommerce'])
    && !empty($user['manage_packing']);

if (!$packer_only) {
    validate_ecommerce_access($user);
}

if (!pg_shipment_labels_ready()) {
    output_error(lang('Run the software update first: the table for shipping labels is missing.'), 503);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {

    validate_token_field();

    include_once('liveform.class.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');

    // A label service may take seconds an address; the browser's other
    // requests do not wait for it. What the session no longer holds back, a
    // second press of the same button, the locks of includes/fn/
    // shipment_labels.php and includes/api/outbound/labels.php do. The
    // outcome is written back before each redirect.
    $label_session = pg_session_release();
    $label_go = function ($url) use ($label_session) {
        pg_session_settle($label_session);
        go($url);
    };

    // label_request: create-<ship_to_id> (with label_driver from the
    // carrier chooser), return-<ship_to_id>,
    // cancel-<label id> and marketplace-<ship_to_id> (with
    // label_boxes_<ship_to_id>) and pickup-<ship_to_id> from the order
    // screen; bulk_create, bulk_print, bulk_zpl and bulk_pickup with
    // orders[] from the orders list; a pickup with pickup_date,
    // pickup_from, pickup_to and pickup_again, each ending in
    // _<ship_to_id> for an address (pg_shipment_label_pickup_input()).
    $request = is_scalar($_POST['label_request'] ?? null) ? (string) $_POST['label_request'] : '';
    $orders = (isset($_POST['orders']) && is_array($_POST['orders'])) ? array_slice(array_map('intval', $_POST['orders']), 0, 500) : array();

    if ($request === 'bulk_print') {
        $bulk = pg_shipment_label_bulk_pdf($orders);

        // Nothing to send: the answer goes on the orders list, never on
        // the site's not-found page.
        if (!$bulk['ok']) {
            $liveform = new liveform('view_orders');
            $liveform->mark_error('_error', h($bulk['error']));
            $label_go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php');
        }

        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="labels.pdf"');
        header('Content-Length: ' . strlen($bulk['document']));

        echo $bulk['document'];
        exit;
    }

    if ($request === 'bulk_zpl') {
        $bulk = pg_shipment_label_bulk_zpl($orders);

        // Nothing to send: the answer goes on the orders list, never on
        // the site's not-found page.
        if (!$bulk['ok']) {
            $liveform = new liveform('view_orders');
            $liveform->mark_error('_error', h($bulk['error']));
            $label_go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php');
        }

        foreach (pg_shipment_label_headers('zpl', 'labels', true) as $line) {
            header($line);
        }

        header('Content-Length: ' . strlen($bulk['document']));

        echo $bulk['document'];
        exit;
    }

    if ($request === 'bulk_create') {
        $bulk = pg_shipment_label_bulk_create($orders, USER_ID);
        $liveform = new liveform('view_orders');

        $liveform->add_notice(h(lang(array('string' => '{var:1} shipping label(s) were created.', 'vars' => array(pg_format_number($bulk['created'], 0))))));

        if ($bulk['left'] > 0) {
            $liveform->add_notice(h(lang(array('string' => '{var:1} address(es) are left; run Create Labels again for them.', 'vars' => array(pg_format_number($bulk['left'], 0))))));
        }

        pg_bulk_result_errors($liveform, pg_shipment_label_bulk_refusals($bulk));

        $label_go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php');
    }

    // A pickup for the active labels of the selected orders (bulk_pickup)
    // or of one address (pickup-<ship_to_id>), back where it was asked.
    if (($request === 'bulk_pickup') || (preg_match('/^pickup-([1-9][0-9]*)$/', $request, $pickup) === 1)) {
        $ship_to_id = ($request === 'bulk_pickup') ? 0 : (int) $pickup[1];
        $order_id = $ship_to_id ? (int) db_value("SELECT order_id FROM ship_tos WHERE id = '" . $ship_to_id . "'") : 0;

        if ($ship_to_id && ($order_id <= 0)) {
            output_error(lang('Record not found.'), 404);
        }

        $input = pg_shipment_label_pickup_input($_POST, $request);
        $result = pg_shipment_label_pickup_request(
            pg_shipment_label_pickup_rows($orders, $ship_to_id),
            $input['date'],
            $input['from'],
            $input['to'],
            $input['again']);

        $liveform = new liveform($ship_to_id ? 'view_order' : 'view_orders');

        if ($result['requests'] > 0) {
            $liveform->add_notice(h(lang(array('string' => 'A pickup was booked for {var:1} label(s).', 'vars' => array(pg_format_number($result['booked'], 0))))));
        }

        if ($result['warning'] !== '') {
            $liveform->mark_error('_error', h($result['warning']));
        }

        pg_bulk_result_errors($liveform, $result['failed']);

        $label_go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . ($ship_to_id ? '/view_order.php?id=' . $order_id . '&send_to=' . urlencode(pg_send_to_url('')) : '/view_orders.php'));
    }

    if (!preg_match('/^(create|return|cancel|marketplace)-([1-9][0-9]*)$/', $request, $match)) {
        output_error(lang('Record not found.'), 404);
    }

    $order_id = (int) (($match[1] === 'cancel')
        ? db_value("SELECT order_id FROM shipment_labels WHERE id = '" . (int) $match[2] . "'")
        : db_value("SELECT order_id FROM ship_tos WHERE id = '" . (int) $match[2] . "'"));

    if ($order_id <= 0) {
        output_error(lang('Record not found.'), 404);
    }

    $liveform = new liveform('view_order');

    // Goods whose proof is not approved go only with a reason, which the
    // order screen's shipment card asks for.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_ship.php');
    $proof_lines = array();

    if (in_array($match[1], array('create', 'marketplace'), true)) {
        pg_order_proof_ship_release((int) $match[2], is_scalar($_POST['proof_reason'] ?? null) ? (string) $_POST['proof_reason'] : '');
        $proof_lines = pg_order_proof_ship_lines($order_id, (int) $match[2]);
    }

    if ($match[1] === 'cancel') {
        $result = pg_shipment_label_cancel((int) $match[2]);
        $notice = lang('The shipping label was cancelled.');
    } elseif ($match[1] === 'marketplace') {
        $boxes = $_POST['label_boxes_' . $match[2]] ?? '';
        $result = pg_shipment_label_marketplace_ready()
            ? mp_label_create_for_ship_to((int) $match[2], mp_label_boxes($boxes), USER_ID)
            : array('ok' => false, 'existing' => false, 'pending' => false, 'error' => lang('This address belongs to no package a marketplace makes labels for.'), 'number' => '');
        $notice = $result['existing']
            ? lang('This address has its shipping label already.')
            : lang(array('string' => 'The shipping label was created. Tracking number: {var:1}', 'vars' => array(h($result['number']))));
    } else {
        // label_driver: the carrier chooser's pick, weighed by
        // pg_shipment_label_chosen_driver(); a return label ignores it.
        $chosen = ($match[1] === 'create' && is_scalar($_POST['label_driver'] ?? null)) ? (string) $_POST['label_driver'] : '';
        // The yeses to the order screen's questions: a cash-on-delivery order
        // whose carrier does not collect (confirm_no_collection), a box with
        // units refunded before sending (confirm_refunded), a label the
        // service did not say it made (confirm_unclear, a return label's too).
        $confirm_names = pg_shipment_label_confirm_names();
        $confirmed = array_values(array_filter($confirm_names, function ($name) use ($match) {
            return (($_POST[$name] ?? '') === '1') && (($match[1] === 'create') || ($name === 'confirm_unclear'));
        }));

        if (in_array('confirm_unclear', $confirmed, true)) {
            pg_shipment_label_asked_looked((int) $match[2], $match[1] === 'return');
        }

        $result = pg_shipment_label_create((int) $match[2], USER_ID, $match[1] === 'return', $chosen,
            in_array('confirm_no_collection', $confirmed, true), in_array('confirm_refunded', $confirmed, true));
        $notice = lang(array('string' => 'The shipping label was created. Tracking number: {var:1}', 'vars' => array(h($result['number']))))
            . (!empty($result['collect_text']) ? ' ' . lang(array('string' => 'The carrier collects {var:1} on delivery.', 'vars' => array(h($result['collect_text'])))) : '')
            . (!empty($result['uncollected_text']) ? ' ' . lang(array('string' => 'Issued without collection: {var:1} will not be collected on delivery.', 'vars' => array(h($result['uncollected_text'])))) : '');

        // The refusal comes back as a warning, and the order screen asks
        // whether to create the label anyway (pg_shipment_label_confirm_take()).
        if (isset($confirm_names[$result['code'] ?? ''])) {
            pg_shipment_label_confirm_keep($order_id, $match[0], $chosen, $result['error'], array_merge($confirmed, array($confirm_names[$result['code']])));
            $liveform->add_warning(h($result['error']));
            $label_go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode(pg_send_to_url('')));
        }
    }

    if ($result['ok']) {
        if (empty($result['existing'])) {
            pg_order_proof_ship_log($order_id, $proof_lines);
        }

        $liveform->add_notice($notice);
    } elseif (!empty($result['pending'])) {
        $liveform->add_notice(h($result['error']));
    } else {
        $liveform->mark_error('_error', h($result['error']));
    }

    $label_go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id . '&send_to=' . urlencode(pg_send_to_url('')));
}

$id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
$row = ($id > 0) ? db_item("SELECT * FROM shipment_labels WHERE id = '" . $id . "'") : null;

if ($packer_only) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');

    $pack = ($row && pg_pick_user_can($user) && pg_pick_waves_ready())
        ? db_item("SELECT ship_to_id, status, packer_id FROM order_packs WHERE ship_to_id = '" . (int) $row['ship_to_id'] . "'"
            . (!empty($row['pack_id']) ? " AND id = '" . (int) $row['pack_id'] . "'" : '') . " ORDER BY id LIMIT 1")
        : null;

    // A missing label answers as a refused one, so ids cannot be probed.
    if (!$row || !pg_pack_label_user_can($user, $row, $pack ?: null)) {
        log_activity(lang('access denied to commerce'));
        output_error(lang('Access denied') . '.');
    }
}

if (!$row) {
    output_error(lang('Record not found.'), 404);
}

// A document that is not kept is asked of its service. Nothing below writes
// into the session.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
pg_session_release();

$document = pg_shipment_label_document($row);

if (!$document['ok']) {
    output_error(h($document['error']), 502);
}

$file_name = 'label-' . preg_replace('/[^A-Za-z0-9-]+/', '', (string) ($row['number'] !== '' ? $row['number'] : $row['id']));

$download = !empty($_GET['download']);

foreach (pg_shipment_label_headers((string) $document['format'], $file_name, $download) as $header) {
    header($header);
}

// An SVG is shown only as an image of a print page, or saved sandboxed.
if (($document['format'] === 'svg') && !$download) {
    echo pg_shipment_label_svg_page($document['document'], lang('Shipping Label') . ' ' . $file_name, 'shipment_label.php?id=' . (int) $row['id'] . '&download=1');
    exit;
}

header('Content-Length: ' . strlen($document['document']));

echo $document['document'];
