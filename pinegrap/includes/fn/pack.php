<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Pack screen's work (pack.php): finding an address by its order's code,
 * the addresses waiting to be packed, a pack's lines with their pictures and
 * options, one product scan checked against them, and the checked pack: its
 * row closed with packer and time, the label made through the label path,
 * the marketplace package accepted, order.packed announced and one audit
 * line written. A pack closed short keeps its missing lines, may set the
 * location's count down, tells staff (pack_short) and announces
 * order.pack_short; "Finish the pack" opens it again. An address of which
 * only a part is in the shop leaves in parcels, each with a pack of its own
 * (includes/fn/pack_parcels.php). The Packing card's
 * figures are read from the pack rows. The rules are the pure functions of
 * includes/fn/pick_pack.php.
 *
 * Nothing here reads a price, a total or a customer's e-mail: the screen is
 * open to a user with the "Packing only" right, whom pg_pack_rows_shown()
 * keeps from an e-mail address among the buyer's answers too.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_ship.php');

// Most addresses the "or pick an address" list offers.
if (!defined('PG_PACK_CHOICES_MAX')) {
    define('PG_PACK_CHOICES_MAX', 300);
}

/**
 * An address the Pack screen may open: of an order that is complete or
 * exported, with a unit to send. Null otherwise.
 *
 * @param int $ship_to_id
 * @return array|null ship_to_id, order_id, order_number, recipient, ship_by,
 *                    parcel (it has a tracking number or a shipped unit), wave_id
 *                    (its open wave, 0 none), location_id (the order's stock
 *                    location, 0 without locations), held (why it is not to
 *                    be packed, '' for nothing)
 */
function pg_pack_address($ship_to_id)
{
    $rows = pg_pick_waiting_addresses(array((int) $ship_to_id));

    if (!$rows) {
        return null;
    }

    $row = $rows[0];
    $wave_id = pg_pack_open_wave($ship_to_id);

    return array(
        'ship_to_id' => (int) $row['ship_to_id'],
        'order_id' => (int) $row['order_id'],
        'order_number' => (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $row['order_id'] . "'"),
        'recipient' => (string) (pg_pick_recipients(array($row['ship_to_id']))[(int) $row['ship_to_id']] ?? ''),
        'ship_by' => (int) $row['ship_by'],
        'parcel' => (bool) $row['parcel'],
        'wave_id' => $wave_id,
        'location_id' => (int) $row['location_id'],
        'held' => !empty($row['proof']) ? pg_order_proof_ship_text(pg_order_proof_ship_lines($row['order_id'], $row['ship_to_id'])) : '',
    );
}

/**
 * The addresses of the order a scanned or typed code names.
 *
 * @param string $code pg_pack_order_code()
 * @return array ship_to_ids of the order that the screen may open
 */
function pg_pack_find_code($code)
{
    $number = pg_pack_order_code($code);

    if ($number === '') {
        return array();
    }

    $ids = db_values(
        "SELECT ship_tos.id FROM ship_tos
        INNER JOIN orders ON orders.id = ship_tos.order_id
        WHERE orders.order_number = '" . e($number) . "'
        ORDER BY ship_tos.id");

    if (!$ids) {
        return array();
    }

    $out = array();

    foreach (pg_pick_waiting_addresses($ids) as $row) {
        $out[] = (int) $row['ship_to_id'];
    }

    return $out;
}

/**
 * The addresses the "or pick an address" list offers: paid or cash on
 * delivery, not shipped and not packed, oldest ship-by day first, an address
 * in a wave too.
 *
 * @return array rows: ship_to_id, order_number, recipient, ship_by, units
 */
function pg_pack_choices()
{
    $rows = array_values(array_filter(pg_pick_waiting_addresses(), function ($row) {
        return $row['paid'] && !$row['shipped'] && !$row['packed'];
    }));

    usort($rows, function ($a, $b) {
        if (($a['ship_by'] === 0) !== ($b['ship_by'] === 0)) {
            return ($a['ship_by'] === 0) ? 1 : -1;
        }

        return array($a['ship_by'], $a['order_id'], $a['ship_to_id']) <=> array($b['ship_by'], $b['order_id'], $b['ship_to_id']);
    });

    $rows = array_slice($rows, 0, PG_PACK_CHOICES_MAX);
    $numbers = array();

    if ($rows) {
        foreach (db_items("SELECT id, order_number FROM orders WHERE id IN (" . implode(',', array_unique(array_column($rows, 'order_id'))) . ")") as $order) {
            $numbers[(int) $order['id']] = (string) $order['order_number'];
        }
    }

    $recipients = pg_pick_recipients(array_column($rows, 'ship_to_id'));
    $out = array();

    foreach ($rows as $row) {
        $out[] = array(
            'ship_to_id' => $row['ship_to_id'],
            'order_number' => isset($numbers[$row['order_id']]) ? $numbers[$row['order_id']] : '',
            'recipient' => $recipients[(int) $row['ship_to_id']] ?? '',
            'ship_by' => $row['ship_by'],
            'units' => $row['units'],
        );
    }

    return $out;
}

/**
 * What the Pack screen knows of some products: the variant group, the
 * options a variant stands for ("Size: M"), and whether it is in the
 * Recycle Bin.
 *
 * @param array $ids product ids
 * @return array id => 'group_id', 'options', 'binned'
 */
function pg_pack_product_facts(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $out = array();

    if (!$ids) {
        return $out;
    }

    $in = implode(',', $ids);
    $binned = pg_catalog_bin_ready();

    foreach (db_items("SELECT id" . ($binned ? ", recycled" : "") . " FROM products WHERE id IN (" . $in . ")") as $row) {
        $out[(int) $row['id']] = array('group_id' => 0, 'options' => array(), 'binned' => $binned && ((int) $row['recycled'] === 1));
    }

    // A variant group is a select-type product group, as the product feeds
    // read it; the first one the product is in.
    foreach (db_items(
        "SELECT xref.product, xref.product_group FROM products_groups_xref AS xref
        INNER JOIN product_groups ON product_groups.id = xref.product_group AND product_groups.display_type = 'select'
        WHERE xref.product IN (" . $in . ")
        ORDER BY xref.product, xref.sort_order, xref.product_group") as $row) {
        $id = (int) $row['product'];

        if (isset($out[$id]) && $out[$id]['group_id'] === 0) {
            $out[$id]['group_id'] = (int) $row['product_group'];
        }
    }

    foreach (array_intersect_key(pg_product_several_rows($ids), $out) as $id => $rows) {
        $out[$id]['options'] = pg_product_option_texts($rows);
    }

    return $out;
}

/**
 * The address's pack as it stands, without writing: the one being packed, or
 * a pack not started yet (id 0) when there is something for it, else the last
 * one closed; with its lines and what was scanned so far.
 *
 * @param array $address pg_pack_address()
 * @param int   $pack_id this pack of the address, whatever stands after it
 * @return array the order_packs row with 'status' as an integer, 'lines',
 *               'refunded' and 'over' (pg_pack_lines_after_refunds()),
 *               'sent_off' and 'all_refunded' (pg_pack_address_units()),
 *               'missing' (null for a packed one), 'later' (product id =>
 *               units a packed one left for a further parcel), 'elsewhere'
 *               (pg_pack_rows_elsewhere()) and 'apart'
 */
function pg_pack_read(array $address, $pack_id = 0)
{
    $ship_to_id = (int) $address['ship_to_id'];
    $packs = pg_pack_rows(array($ship_to_id))[$ship_to_id] ?? array();
    $pack = null;

    if ((int) $pack_id > 0) {
        $pack = array_column($packs, null, 'id')[(int) $pack_id] ?? null;
    } elseif ($packs) {
        $pack = pg_pack_rows_unfinished($packs)
            ?: ((pg_pack_rows_rest($packs) && ((pg_pack_rest(array($ship_to_id))[$ship_to_id]['here'] ?? 0) > 0)) ? null : end($packs));
    }

    if (!$pack) {
        $pack = array('id' => 0, 'order_id' => (int) $address['order_id'], 'ship_to_id' => $ship_to_id, 'parcel_no' => $packs ? max(array_column($packs, 'parcel_no')) + 1 : 1, 'wave_id' => (int) $address['wave_id'], 'location_id' => 0,
            'status' => PG_PACK_OPEN, 'packer_id' => 0, 'started_at' => 0, 'packed_at' => 0, 'short_at' => 0, 'units' => 0, 'scanned' => 0, 'refused' => 0, 'scan_lines' => null, 'missing' => null,
            'scans' => array(), 'later' => array(), 'apart' => array());
    }

    $units = pg_pack_addresses_units(array($ship_to_id))[$ship_to_id] ?? array('lines' => array(), 'sent_off' => false, 'all_refunded' => false);
    $pack['sent_off'] = $units['sent_off'];
    $pack['all_refunded'] = $units['all_refunded'];
    $items = pg_pack_items($ship_to_id, $units['lines']);

    // Known once, when its first unit is scanned: what left before it.
    if (($pack['scan_lines'] === null) && !$pack['sent_off']) {
        $pack['apart'] = pg_pack_rows_apart($items, $packs);
    }

    $pack['elsewhere'] = pg_pack_rows_elsewhere($packs, $pack['id'], $pack['apart']);
    $over = array();

    if ($pack['elsewhere']) {
        $without = pg_pack_items_without($items, $pack['elsewhere']);
        $items = $without['items'];
        $over = $pack['sent_off'] ? array() : $without['over'];
    }

    $pack = pg_pack_lines_after_refunds(
        pg_pack_lines_build($items, json_decode((string) $pack['scan_lines'], true)),
        $pack['status'], (int) $pack['short_at'], $pack['sent_off'], $pack['later']) + $pack;

    // Refunded units in another box of the address are to be taken out too.
    foreach ($over as $id => $count) {
        $pack['over'][$id] = ($pack['over'][$id] ?? 0) + $count;
    }

    if ($pack['status'] === PG_PACK_PACKED) {
        $pack['missing'] = null;
    }

    $state = pg_pack_state($pack['lines']);
    $pack['units'] = $state['units'];
    $pack['scanned'] = $state['scanned'];

    return $pack;
}

/**
 * The address's pack, its row made on the first scan: the packer who starts
 * it, its open wave and that wave's stock location are kept. Under the
 * address's pack lock.
 *
 * @param array $address pg_pack_address()
 * @param int   $user_id
 * @return array as pg_pack_read()
 */
function pg_pack_open(array $address, $user_id)
{
    $pack = pg_pack_read($address);

    if ((int) $pack['id'] > 0) {
        return $pack;
    }

    // The unique key on the address and the parcel's number keeps one row a
    // parcel.
    db(
        "INSERT IGNORE INTO order_packs (order_id, ship_to_id, parcel_no, wave_id, location_id, status, packer_id, started_at, packed_at, short_at, units, scanned, refused, scan_lines, missing)
        VALUES ('" . (int) $address['order_id'] . "', '" . (int) $address['ship_to_id'] . "', '" . (int) $pack['parcel_no'] . "', '" . (int) $address['wave_id'] . "',
            '" . (int) db_value("SELECT location_id FROM pick_waves WHERE id = '" . (int) $address['wave_id'] . "'") . "', '" . PG_PACK_OPEN . "', '" . (int) $user_id . "', '" . time() . "', 0, 0, 0, 0, 0, NULL, NULL)");

    return pg_pack_read($address);
}

/**
 * The address's order lines as the pack shows them: product, units, name,
 * code, picture, variant group and options.
 *
 * @param int   $ship_to_id
 * @param array $units      order_items.id => units (pg_pack_address_units())
 * @return array
 */
function pg_pack_items($ship_to_id, array $units = array())
{
    $items = db_items(
        "SELECT order_items.id AS item_id, order_items.product_id, order_items.quantity, order_items.product_name,
            products.id AS catalog_id, products.name AS code, " . pg_order_line_title_sql() . " AS short_description, products.image_name
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.ship_to_id = '" . (int) $ship_to_id . "'" . pg_order_item_active_sql() . "
        ORDER BY order_items.id");
    $items = pg_pick_pack_expand_bundles(pg_pack_items_with_units($items, $units), pg_pick_pack_bundle_components(array_column($items, 'item_id')));
    $facts = pg_pack_product_facts(array_column($items, 'product_id'));
    $out = array();

    foreach ($items as $item) {
        $id = ($item['catalog_id'] !== null) ? (int) $item['product_id'] : 0;
        $names = pg_pick_line_names($item);

        $out[] = array(
            'item_id' => (int) $item['item_id'],
            'product_id' => $id,
            // A product deleted since the sale is still told by its packs.
            'sold_id' => (int) $item['product_id'],
            'quantity' => (int) $item['quantity'],
            'name' => $names['name'],
            'code' => $names['code'],
            'image' => ($id > 0) ? (string) $item['image_name'] : '',
            'group_id' => isset($facts[$id]) ? $facts[$id]['group_id'] : 0,
            'options' => isset($facts[$id]) ? $facts[$id]['options'] : array(),
            'to_send' => $item['to_send'],
            'sent' => $item['sent'],
            'refunded' => $item['refunded'],
            'want' => $item['want'],
        );
    }

    return $out;
}

/**
 * The product form answers of each pack line: those of every order line
 * summed into it, numbered on; a bundle's own answers go to the first of its
 * components, once, and those about a product inside it to that product's
 * line. Pure.
 *
 * @param array $lines pg_pack_lines_build()
 * @param array $forms pg_recipient_line_forms()
 * @return array line index => 'count', 'forms' as pg_recipient_line_forms()
 */
function pg_pack_line_forms(array $lines, array $forms)
{
    $out = array();
    $add = function ($index, array $given) use (&$out) {
        if (!isset($out[$index])) {
            $out[$index] = array('count' => 0, 'forms' => array());
        }

        foreach ($given['forms'] as $number => $answers) {
            $out[$index]['forms'][$out[$index]['count'] + $number] = $answers;
        }

        $out[$index]['count'] += $given['count'];
    };

    foreach ($lines as $index => $line) {
        foreach ($line['items'] as $item_id) {
            if (!empty($forms[$item_id]['forms'])) {
                $add($index, $forms[$item_id]);
                $forms[$item_id]['forms'] = array();
            }

            $part = (int) ($line['product_id'] ?? 0);

            if (isset($forms[$item_id]['parts'][$part])) {
                $add($index, $forms[$item_id]['parts'][$part]);
                unset($forms[$item_id]['parts'][$part]);
            }
        }
    }

    // A product that left the catalog has no line of its own by its id: its
    // answers are not lost, they stand on the bundle's first line.
    foreach ($lines as $index => $line) {
        foreach ($line['items'] as $item_id) {
            foreach ($forms[$item_id]['parts'] ?? array() as $part => $given) {
                $add($index, $given);
                unset($forms[$item_id]['parts'][$part]);
            }
        }
    }

    ksort($out);

    return $out;
}

/**
 * Whether an answer is an e-mail address and nothing else. A field deleted
 * since has no type left and a text field takes an address too, so the answer
 * itself is read. A sentence that names an address is not one. Pure.
 *
 * @param mixed $data form_data.data
 * @param mixed $type form_data.type, "html" for an answer stored as markup
 * @return bool
 */
function pg_pack_answer_is_email($data, $type)
{
    $text = (string) $data;

    if ((string) $type === 'html') {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
    }

    // Read as bytes, so an address with letters beyond ASCII or a broken one
    // counts too; a no-break or zero-width space around it is a space.
    $text = trim(str_replace(array("\xC2\xA0", "\xE2\x80\x8B", "\xEF\xBB\xBF"), ' ', $text));

    return preg_match('/^<?[^\s@<>]+@[^\s@<>]+\.[^\s@<>]+>?$/D', $text) === 1;
}

/**
 * The buyer's answers as a user of the Pack screen reads them. Who sees
 * orders reads all of them. The "Packing only" right alone reads the notes
 * for the parcel: the answer of an e-mail address field, and any answer that
 * is an address and nothing else, is emptied, which leaves it out, and a file
 * is its name as text, since get_file.php opens a product answer's file to
 * the buyer and to order staff only. A row emptied stays, so a line's pieces
 * keep their numbers. Pure.
 *
 * @param array $rows        pg_recipient_answers_rows() or pg_recipient_line_rows()
 * @param bool  $sees_orders pg_pick_user_sees_orders()
 * @return array the rows, to be joined as they are
 */
function pg_pack_rows_shown(array $rows, $sees_orders)
{
    if ($sees_orders) {
        return $rows;
    }

    foreach ($rows as $index => $row) {
        if ((string) ($row['field_type'] ?? '') === 'email address' || pg_pack_answer_is_email($row['data'] ?? '', $row['type'] ?? '')) {
            $rows[$index]['data'] = '';
        } elseif ((string) ($row['file_name'] ?? '') !== '') {
            $rows[$index]['data'] = (string) $row['file_name'];
            $rows[$index]['file_name'] = '';
        }
    }

    return $rows;
}

/**
 * The note written with the order as a user of the Pack screen and the waves
 * reads it: whole, but for the "Packing only" right alone one that is an
 * e-mail address and nothing else is left out, as an answer is. Pure.
 *
 * @param mixed $note        orders.notes
 * @param bool  $sees_orders pg_pick_user_sees_orders()
 * @return string plain text, '' for none
 */
function pg_pack_order_note($note, $sees_orders)
{
    $note = trim((string) $note);

    return (!$sees_orders && pg_pack_answer_is_email($note, '')) ? '' : $note;
}

/**
 * Whether the packing slip of an address prints for a user with the "Packing
 * only" right alone: one that waits to be packed, a short pack among them,
 * or one whose pack this user checked, as its label
 * (pg_pack_label_user_can()), also once it is sent. Pure.
 *
 * @param array $row       one row of pg_pick_waiting_addresses()
 * @param int   $packer_id order_packs.packer_id of the address, 0 for none
 * @param int   $user_id
 * @return bool
 */
function pg_pack_slip_prints(array $row, $packer_id, $user_id)
{
    if (!empty($row['packed'])) {
        return ((int) $user_id > 0) && ((int) $packer_id === (int) $user_id);
    }

    return empty($row['shipped']) && ((int) ($row['units'] ?? 0) > 0);
}

/**
 * Those of the given addresses whose packing slip a user prints, the one
 * rule of the slip and of its buttons. Who sees orders prints every slip;
 * the "Packing only" right alone those of pg_pack_slip_prints(), among the
 * addresses the Pack screen opens (pg_pack_address() reads the same rows).
 *
 * @param array $user        validate_user()'s row
 * @param array $ship_to_ids
 * @return int[]
 */
function pg_pack_slip_ids(array $user, array $ship_to_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ship_to_ids))));

    if (!$ids || pg_pick_user_sees_orders($user)) {
        return $ids;
    }

    if (!pg_pick_user_can($user) || !pg_pick_waves_ready()) {
        return array();
    }

    // The slip is that of the parcel the address is at.
    $packers = array_column(db_items("SELECT ship_to_id, packer_id FROM order_packs WHERE ship_to_id IN (" . implode(',', $ids) . ") ORDER BY id"), 'packer_id', 'ship_to_id');
    $out = array();

    foreach (pg_pick_waiting_addresses($ids) as $row) {
        if (pg_pack_slip_prints($row, $packers[$row['ship_to_id']] ?? 0, $user['id'])) {
            $out[] = (int) $row['ship_to_id'];
        }
    }

    return $out;
}

/**
 * The "Print Packing Slip" button, opening the slip in a window of its own
 * as the order screen's does. Named for the address in a list, where it is
 * the icon alone.
 *
 * @param int    $ship_to_id
 * @param string $name       the row's order and recipient, '' for the button
 *                           with its words
 * @return string HTML
 */
function pg_pack_slip_button($ship_to_id, $name = '')
{
    $label = lang('Print Packing Slip');
    $open = 'window.open(\'print_packing_slip.php?ship_to_id=' . (int) $ship_to_id . '\', \'\', \'width=750, height=600, resizable=1, scrollbars=1\'); return false;';
    $icon = '<i class="bi bi-printer" aria-hidden="true"></i>';

    if ($name !== '') {
        return '<button type="button" class="pg-icon-button" title="' . h($label) . '" aria-label="' . h($label . ': ' . $name) . '" onclick="' . $open . '">' . $icon . '</button>';
    }

    return '<button type="button" class="pg-button pg-button-quiet" onclick="' . $open . '">' . $icon . h($label) . '</button>';
}

/**
 * One piece's product form answers as rows of the packing slip's table, for
 * the "Packing only" right alone; a file is its name.
 *
 * @param array $answers pg_recipient_answers_join() of pg_pack_rows_shown() rows
 * @return string HTML, '' for no answer
 */
function pg_pack_slip_form_rows(array $answers)
{
    $output = '';

    foreach ($answers as $answer) {
        // An html answer is stored as markup and is filtered, not escaped.
        $output .= '<tr><td>' . h(rtrim($answer['label'], ': ')) . ':</td><td>' . prepare_form_data_for_output($answer['data'], $answer['type'], $answer['type'] !== 'html') . '</td></tr>';
    }

    return $output;
}

/**
 * The buyers' notes of a wave, once for each order that is still in it, in
 * the order its addresses are listed. An order without a note is not there.
 * Pure.
 *
 * @param array $addresses   pg_pick_wave_addresses()
 * @param array $notes       pg_order_notes()
 * @param bool  $sees_orders pg_pick_user_sees_orders()
 * @return array order id => 'order_number', 'note' (plain text)
 */
function pg_pack_wave_notes(array $addresses, array $notes, $sees_orders)
{
    $out = array();

    foreach ($addresses as $address) {
        $order_id = (int) $address['order_id'];
        $note = pg_pack_order_note($notes[$order_id] ?? '', $sees_orders);

        if ((int) $address['removed_at'] === 0 && (string) $address['order_number'] !== '' && $note !== '') {
            $out[$order_id] = array('order_number' => (string) $address['order_number'], 'note' => $note);
        }
    }

    return $out;
}

/**
 * What the buyer answered, each answer under its label, whole and with its
 * line ends; a file as the packing slip links it.
 *
 * @param array $answers pg_recipient_answers_join()
 * @return string HTML, '' for no answer
 */
function pg_pack_answers_html(array $answers)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
    $output = '';

    foreach ($answers as $answer) {
        $value = pg_pfu_order_answer_html($answer['file_name'], 'print');

        // An html answer is stored as markup and is filtered, not escaped.
        if ($value === '') {
            $value = prepare_form_data_for_output($answer['data'], $answer['type'], $answer['type'] !== 'html');
        }

        $output .= '<div class="mt-1"><strong class="d-block">' . h(rtrim($answer['label'], ': ')) . '</strong>' . $value . '</div>';
    }

    return $output;
}

/**
 * The strip in a pack line with its product form's answers; a line of
 * several forms names the piece ("2 of 3") as the packing slip does.
 *
 * @param array $line one line of pg_pack_line_forms()
 * @return string HTML
 */
function pg_pack_line_notes_html(array $line)
{
    $output = '';

    foreach ($line['forms'] as $number => $answers) {
        $output .= '<div class="mt-1">'
            . (($line['count'] > 1) ? '<span class="pg-text-meta">' . h(lang(array('string' => '{var:1} of {var:2}', 'vars' => array($number, $line['count'])))) . '</span>' : '')
            . pg_pack_answers_html($answers) . '</div>';
    }

    return '<div class="pg-kind-strip pg-tone-amber align-items-start">
            <span class="pg-icon-tile" aria-hidden="true"><span class="bi bi-pencil"></span></span>
            <div class="pg-kind-strip-text pg-text-2 text-break"><span class="pg-kind-label">' . h(lang('Buyer\'s note')) . '</span>' . $output . '</div>
        </div>';
}

// The name of the lock that lets one scan of an address count at a time.
function pg_pack_lock_name($ship_to_id)
{
    return pg_pick_waves_lock_name() . '_pack_' . (int) $ship_to_id;
}

/**
 * Which lines a pack was drawn with, as text: a screen drawn before a refund
 * is told by it. Pure.
 *
 * @param array $pack pg_pack_read()
 * @return string product and units of each line, and the units to take out
 */
function pg_pack_drawn(array $pack)
{
    $out = array();

    foreach ($pack['lines'] as $line) {
        $out[] = (int) $line['product_id'] . ':' . (int) $line['quantity'];
    }

    return implode(',', $out) . '/' . array_sum($pack['over']);
}

/**
 * Writes a pack's scans, and closes it as packed when nothing is missing.
 * Refunded units it still held are kept until then: whoever closes it was
 * told to take them out. Under the address's pack lock.
 *
 * @param array $pack    pg_pack_read() with the new scans
 * @param int   $user_id
 * @return array the pack as it stands after; 'status' PG_PACK_PACKED when
 *               closed
 */
function pg_pack_write(array $pack, $user_id)
{
    $state = pg_pack_state($pack['lines']);
    $closed = ($state['status'] === PG_PACK_PACKED);
    $now = time();

    if ($closed) {
        $pack = pg_pack_over_taken_out($pack);
    }

    db(
        "UPDATE order_packs SET
            scanned = '" . (int) $state['scanned'] . "',
            refused = '" . (int) $pack['refused'] . "',
            units = '" . (int) $state['units'] . "',
            scan_lines = '" . e(json_encode(pg_pack_scan_lines_store($pack['lines'], $pack['apart'] ?? array()))) . "'"
            . ($closed ? ",
            status = '" . PG_PACK_PACKED . "',
            packer_id = '" . (int) $user_id . "',
            packed_at = '" . $now . "',
            missing = NULL" : "") . "
        WHERE id = '" . (int) $pack['id'] . "'");

    $pack['scanned'] = $state['scanned'];
    $pack['units'] = $state['units'];

    if ($closed) {
        $pack['status'] = PG_PACK_PACKED;
        $pack['packer_id'] = (int) $user_id;
        $pack['packed_at'] = $now;
        $pack['missing'] = array();
    }

    return $pack;
}

// A pack without the refunded units its box still held. Pure.
function pg_pack_over_taken_out(array $pack)
{
    foreach ($pack['lines'] as $i => $line) {
        $pack['lines'][$i]['over'] = 0;
    }

    $pack['over'] = array();

    return $pack;
}

/**
 * One product scan on an address's pack: checked against its lines, counted
 * on its row, and the pack closed as packed once every unit is scanned.
 *
 * @param array  $address pg_pack_address()
 * @param string $code    the scanned or typed product code
 * @param int    $user_id
 * @param string|null $drawn the pg_pack_drawn() of the screen the scan came
 *                        from, null when it sent none
 * @return array 'ok', 'error' ('busy', 'closed', 'changed': what is to be
 *               sent changed since, nothing counted), 'verdict'
 *               (pg_pack_scan_verdict()), 'refusal' (two products' code),
 *               'pack' (after the scan), 'closed' (this scan packed it)
 */
function pg_pack_scan(array $address, $code, $user_id, $drawn = null)
{
    $lock = pg_pack_lock_name($address['ship_to_id']);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return array('ok' => false, 'error' => 'busy');
    }

    $pack = pg_pack_open($address, $user_id);

    if ($pack['status'] !== PG_PACK_OPEN) {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

        return array('ok' => false, 'error' => 'closed', 'pack' => $pack);
    }

    if ($drawn !== null && $drawn !== pg_pack_drawn($pack)) {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

        return array('ok' => false, 'error' => 'changed', 'pack' => $pack);
    }

    $found = pg_barcode_scan_product($code);
    $product = null;

    if ($found['id'] > 0) {
        $facts = pg_pack_product_facts(array($found['id']));
        $product = isset($facts[$found['id']]) ? array('id' => $found['id']) + $facts[$found['id']] : null;
    }

    $verdict = pg_pack_scan_verdict($pack['lines'], $product);
    $pack = pg_pack_write(pg_pack_apply_scan($pack, $verdict), $user_id);
    $closed = ($pack['status'] === PG_PACK_PACKED);
    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return array('ok' => true, 'error' => '', 'verdict' => $verdict, 'refusal' => (string) $found['refusal'], 'pack' => $pack, 'closed' => $closed);
}

/**
 * What follows a checked pack, after its row is closed: one audit line, the
 * label when the address has none, the marketplace package accepted, and
 * order.packed. Each step's outcome comes back as a row for the screen.
 *
 * @param array $address pg_pack_address()
 * @param array $pack    pg_pack_scan()'s pack, closed as packed
 * @param int   $user_id
 * @return array rows: 'tone' (teal, amber), 'text' (plain), 'url' ('' none)
 */
function pg_pack_after_packed(array $address, array $pack, $user_id)
{
    $label = lang(array('string' => 'Order {var:1}', 'vars' => array($address['order_number'])));
    $later = (int) array_sum($pack['later'] ?? array());

    pg_audit('pack', 'order_pack', (int) $pack['id'], array('status' => PG_PACK_OPEN), array(
        'status' => PG_PACK_PACKED,
        'ship_to_id' => (int) $address['ship_to_id'],
        'units' => (int) $pack['units'],
        'scanned' => (int) $pack['scanned'],
        'refused' => (int) $pack['refused'],
    ) + ($later ? array('ships_later' => $later) : array()), $label);

    $rows = array(array('tone' => 'teal', 'text' => lang(array('string' => ((int) $pack['units'] === 1) ? '{var:1} unit checked into the box' : '{var:1} units checked into the box', 'vars' => array((int) $pack['units']))), 'url' => ''));

    if ($later > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_left.php');
        $rows[] = array('tone' => 'amber', 'text' => pg_units_waiting_text($later), 'url' => '');
    }

    $label_row = pg_pack_label($address, $user_id, !empty($pack['elsewhere']));

    if ($label_row !== null) {
        $rows[] = $label_row;
    }

    foreach (pg_pack_marketplace_accept((int) $address['order_id']) as $row) {
        $rows[] = $row;
    }

    pg_announce('order.packed', pg_pack_event_payload($pack + array('order_id' => $address['order_id'], 'wave_id' => $address['wave_id']), $address['order_number']) + array('ships_later' => $later));

    return $rows;
}

/**
 * The label of a checked pack: made through the label path when the address
 * has neither a label nor a tracking number and a label service ships with
 * its carrier. A further parcel gets one of its own.
 *
 * @param array $address pg_pack_address()
 * @param int   $user_id
 * @param bool  $further something of the address is in another box or left
 *                       before this one
 * @return array|null a row for the screen, null when nothing was asked
 */
function pg_pack_label(array $address, $user_id, $further = false)
{
    if ((!empty($address['parcel']) && !$further) || !pg_shipment_labels_ready()) {
        return null;
    }

    $check = pg_shipment_label_create_check($address['ship_to_id']);

    // No label service for this carrier: the label is made as before.
    if (!$check['ok'] && in_array($check['code'], array('no_driver', 'label_exists', 'not_ready'), true)) {
        return null;
    }

    $made = $check['ok'] ? pg_shipment_label_create($address['ship_to_id'], $user_id) : array('ok' => false, 'error' => $check['error']);

    if (!empty($made['ok'])) {
        return array('tone' => 'teal', 'text' => lang('Shipping label created'), 'url' => 'shipment_label.php?id=' . (int) $made['id']);
    }

    return array('tone' => 'amber', 'text' => lang(array('string' => 'No label was created: {var:1}', 'vars' => array(strip_tags((string) $made['error'])))), 'url' => '');
}

/**
 * Accepts (Picking) the order's marketplace packages still Created, as the
 * label and invoiced paths accept a package before them.
 *
 * @param int $order_id
 * @return array rows for the screen, one a package asked
 */
function pg_pack_marketplace_accept($order_id)
{
    if (!pg_schema_has('marketplace_order_map') || !pg_shipment_label_marketplace_ready()) {
        return array();
    }

    $rows = array();

    foreach (db_items("SELECT * FROM marketplace_order_map WHERE order_id = '" . (int) $order_id . "' AND status = 'imported'") as $map) {
        if (!pg_pack_marketplace_acceptable($map)) {
            continue;
        }

        $account = mp_account((int) $map['account_id']);

        if (!$account || !mp_can($account['provider'], 'approve_lines')) {
            continue;
        }

        $package = mp_sync_package_from_row($map);
        $line_ids = array();

        foreach ($package['lines'] as $line) {
            if (isset($line['remote_line_id']) && ((string) $line['remote_line_id'] !== '')) {
                $line_ids[] = (string) $line['remote_line_id'];
            }
        }

        $name = mp_provider_name($account['provider']);
        $accepted = $line_ids ? mp_call($account['provider'], 'approve_lines', array($account, $line_ids, $package)) : array('ok' => false, 'error' => '');

        if (!empty($accepted['ok'])) {
            db("UPDATE marketplace_order_map
                SET remote_status = 'Picking', approved = 1, updated_timestamp = UNIX_TIMESTAMP()
                WHERE id = '" . (int) $map['id'] . "'");
            $rows[] = array('tone' => 'teal', 'text' => lang(array('string' => 'The package was accepted on {var:1}', 'vars' => array($name))), 'url' => '');
        } else {
            $rows[] = array('tone' => 'amber', 'text' => lang(array('string' => '{var:1} did not accept the package: {var:2}', 'vars' => array($name, strip_tags((string) $accepted['error'])))), 'url' => '');
        }
    }

    return $rows;
}

/**
 * The sentence a scan's verdict is answered with.
 *
 * @param array  $verdict pg_pack_scan_verdict()
 * @param string $refusal pg_barcode_scan_product()'s refusal ('' none)
 * @return string plain text
 */
function pg_pack_verdict_text(array $verdict, $refusal = '')
{
    switch ($verdict['verdict']) {
        case 'good':
            return lang('Counted.');
        case 'binned':
            return lang('This product is in the Recycle Bin; it is not on this order.');
        case 'too_many':
            return lang('Every unit of this product is in the box already.');
        case 'wrong_variant':
            if (!$verdict['options'] || !$verdict['wanted_options']) {
                return lang('This is another variant of a product on this order.');
            }

            return lang(array('string' => 'This is {var:1}; the order wants {var:2}.', 'vars' => array(
                implode(', ', (array) $verdict['options']),
                implode(', ', (array) $verdict['wanted_options']),
            )));
        case 'wrong_product':
            return lang('This product is not on this order.');
    }

    return ($refusal !== '') ? $refusal : lang('No product found with this barcode or product code.');
}

/**
 * The products of these ids whose stock is counted, the only ones a short
 * pick may set a count for.
 *
 * @param array $ids product ids
 * @return int[]
 */
function pg_pack_tracked_products(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (!$ids) {
        return array();
    }

    return array_map('intval', db_values("SELECT id FROM products WHERE id IN (" . implode(',', $ids) . ") AND inventory = '1'"));
}

/**
 * Closes the address's pack by hand. Where only units that are not in the shop
 * are missing it is packed as any other, and those units wait for a parcel of
 * their own (pg_pack_close_state()). Else it is short: the lines not full are
 * kept as its missing units, the packer and the time with them, and the
 * address waits to be finished. A pack with every unit scanned, or none to
 * send, is not closed short.
 *
 * @param array $address pg_pack_address()
 * @param int   $user_id
 * @return array 'ok', 'error' ('busy', 'closed', 'not_short'), 'pack' (its
 *               'status'; a short one's 'missing' as product_id => units)
 */
function pg_pack_close_short(array $address, $user_id)
{
    $lock = pg_pack_lock_name($address['ship_to_id']);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return array('ok' => false, 'error' => 'busy');
    }

    $pack = pg_pack_open($address, $user_id);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
    $state = pg_pack_close_state(pg_pack_lines_with_states($pack['lines'], pg_pack_line_states(array($address['ship_to_id']))), pg_pack_parts_allowed($address['ship_to_id']));
    $packed = ($state['status'] === PG_PACK_PACKED) && $state['missing'];
    $error = ($pack['status'] !== PG_PACK_OPEN) ? 'closed' : ((($state['status'] !== PG_PACK_SHORT) && !$packed) ? 'not_short' : '');

    if ($error !== '') {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

        return array('ok' => false, 'error' => $error, 'pack' => $pack);
    }

    $now = time();

    db(
        "UPDATE order_packs SET
            status = '" . (int) $state['status'] . "',
            packer_id = '" . (int) $user_id . "',
            " . ($packed ? 'packed_at' : 'short_at') . " = '" . $now . "',
            units = '" . (int) $state['units'] . "',
            scanned = '" . (int) $state['scanned'] . "',
            scan_lines = '" . e(json_encode(pg_pack_scan_lines_store(pg_pack_over_taken_out($pack)['lines'], $pack['apart']))) . "',
            missing = '" . e(json_encode($state['missing'])) . "'
        WHERE id = '" . (int) $pack['id'] . "' AND status = '" . PG_PACK_OPEN . "'");
    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    $pack['status'] = $state['status'];
    $pack['packer_id'] = (int) $user_id;
    $pack[$packed ? 'packed_at' : 'short_at'] = $now;
    $pack['units'] = $state['units'];
    $pack['scanned'] = $state['scanned'];
    $pack['missing'] = $packed ? array() : $state['missing'];
    $pack['later'] = $packed ? $state['missing'] : array();

    return array('ok' => true, 'error' => '', 'pack' => $pack);
}

/**
 * The units of a product that the addresses of orders waiting to be
 * sent hold, one row per address: what each line took from the stock at
 * completion (stock_taken; the line's quantity when not recorded, a line
 * from before the column), a bundle's components included. A line sold
 * while its product tracked no stock records 0 and holds nothing: its
 * units never left the count. Only tracked products are counted here
 * (pg_pack_count_fixes()). Orders as pg_pick_waiting_addresses()
 * reads them; an address with a parcel that left (pg_shipment_left_shop())
 * or a unit shipped holds nothing, as its units are off the shelf.
 *
 * @param int $product_id
 * @return array rows: 'ship_to_id', 'location_id' (pg_pick_location_of()),
 *               'units'
 */
function pg_pack_held_rows($product_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $product_id = (int) $product_id;
    $line_taken = pg_schema_has('order_items', 'stock_taken') ? 'COALESCE(order_items.stock_taken, order_items.quantity)' : 'order_items.quantity';
    $waiting = "orders.status IN ('complete', 'exported')
            AND " . pg_pick_payment_ready_sql() . "
            AND " . pg_preorder_line_recent_sql(PG_PICK_WAITING_DAYS, time()) . "
            AND NOT EXISTS (SELECT 1 FROM shipping_tracking_numbers AS tracking WHERE tracking.ship_to_id = ship_tos.id AND " . pg_shipment_left_shop_sql('tracking') . ")
            AND NOT EXISTS (SELECT 1 FROM order_items AS sent WHERE sent.ship_to_id = ship_tos.id AND sent.shipped_quantity > 0)" . pg_order_item_active_sql();
    $sql = "SELECT ship_tos.id AS ship_to_id, orders.stock_location_id, " . $line_taken . " AS units
        FROM order_items
        INNER JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE order_items.product_id = '" . $product_id . "' AND " . $waiting;

    // A bundle line with component rows is picked and packed as its
    // components (pg_pick_pack_expand_bundles()), so only they hold units.
    if (pg_schema_has('order_item_components')) {
        $sql .= "
            AND NOT EXISTS (SELECT 1 FROM order_item_components AS part WHERE part.order_item_id = order_items.id)";
    }

    if (pg_schema_has('order_item_components', 'stock_taken')) {
        $sql .= "
        UNION ALL
        SELECT ship_tos.id AS ship_to_id, orders.stock_location_id,
            COALESCE(order_item_components.stock_taken, order_item_components.quantity * order_items.quantity) AS units
        FROM order_item_components
        INNER JOIN order_items ON order_items.id = order_item_components.order_item_id
        INNER JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE order_item_components.product_id = '" . $product_id . "' AND " . $waiting;
    }

    $by_address = array();

    foreach (db_items($sql) as $row) {
        $id = (int) $row['ship_to_id'];

        if (!isset($by_address[$id])) {
            $by_address[$id] = array('ship_to_id' => $id, 'location_id' => pg_pick_location_of($row['stock_location_id']), 'units' => 0);
        }

        $by_address[$id]['units'] += max(0, (int) $row['units']);
    }

    return array_values($by_address);
}

/**
 * The units of a product that orders waiting to be sent hold, over every
 * stock location: what stands on the shelf beyond the product's stock.
 *
 * @param int $product_id
 * @return int
 */
function pg_pack_held_total($product_id)
{
    return (int) array_sum(array_column(pg_pack_held_rows($product_id), 'units'));
}

/**
 * What follows a pack closed short: the counts the packer set, one audit
 * line, staff told (pack_short, once a day) and order.pack_short. A count
 * is the units found on the shelf less those that orders waiting to
 * be sent hold at the location (pg_pack_count_after()), so their units do
 * not turn sellable again.
 *
 * @param array $address pg_pack_address()
 * @param array $pack    pg_pack_close_short()'s pack
 * @param array $fixes   pg_pack_count_fixes(): product_id => units found
 *                       on the shelf
 * @param int   $user_id
 * @return array rows: 'tone' (teal, amber), 'text' (plain)
 */
function pg_pack_after_short(array $address, array $pack, array $fixes, $user_id)
{
    $label = lang(array('string' => 'Order {var:1}', 'vars' => array($address['order_number'])));
    $rows = array();

    $scanned = array();

    foreach ($pack['lines'] as $line) {
        $id = (int) $line['product_id'];
        $scanned[$id] = (isset($scanned[$id]) ? $scanned[$id] : 0) + min(max(0, (int) $line['quantity']), max(0, (int) $line['scanned'])) + (int) ($line['over'] ?? 0);
    }

    $counted = array();

    foreach ($fixes as $product_id => $shelf) {
        $own_off = (int) ($pack['elsewhere'][$product_id] ?? 0) + (isset($scanned[$product_id]) ? $scanned[$product_id] : 0) + (isset($pack['missing'][$product_id]) ? (int) $pack['missing'][$product_id] : 0);
        $held = pg_pack_held_units(pg_pack_held_rows((int) $product_id), (int) $address['location_id'], (int) $address['ship_to_id'], $own_off);
        $units = pg_pack_count_after((int) $shelf, $held);
        $counted[$product_id] = array('shelf' => (int) $shelf, 'held' => $held, 'count' => $units);
        $set = pg_stock_set((int) $product_id, (int) $address['location_id'], $units, 'count', (string) $address['order_number'],
            array('user_id' => (int) $user_id, 'note' => lang(array('string' => 'Counted at a short pick: {var:1} on the shelf, {var:2} held by orders waiting to be sent', 'vars' => array((int) $shelf, $held)))));
        $code = (string) db_value("SELECT name FROM products WHERE id = '" . (int) $product_id . "'");

        if (!empty($set['ok'])) {
            // A count is a stock write like any other: the sold-out mark
            // follows the new total and the change is announced.
            pg_stock_refresh_out_of_stock((int) $product_id);

            if ((int) $set['total_before'] !== (int) $set['total']) {
                pg_product_stock_changed((int) $product_id, (int) $set['total_before'], (int) $set['total'], 'count',
                    $set['location_id'] ? array('id' => (int) $set['location_id'], 'name' => pg_stock_location_name($set['location_id']), 'quantity' => (int) $set['after']) : null);
            } else {
                pg_marketplace_product_changed((int) $product_id);
            }

            $rows[] = array('tone' => 'teal', 'text' => lang(array('string' => 'The count of {var:1} was set to {var:2}', 'vars' => array($code, (int) $units))));
        } else {
            $rows[] = array('tone' => 'amber', 'text' => lang(array('string' => 'The count of {var:1} was not changed', 'vars' => array($code))));
        }
    }

    pg_audit('pack', 'order_pack', (int) $pack['id'], array('status' => PG_PACK_OPEN), array(
        'status' => PG_PACK_SHORT,
        'ship_to_id' => (int) $address['ship_to_id'],
        'units' => (int) $pack['units'],
        'scanned' => (int) $pack['scanned'],
        'refused' => (int) $pack['refused'],
        'missing' => $pack['missing'],
        'counted' => $counted,
    ), $label);

    $missing = array_sum($pack['missing']);

    pg_ops_alert('pack_short', lang(array('string' => ($missing === 1) ? 'Order {var:1} was closed short: {var:2} unit missing.' : 'Order {var:1} was closed short: {var:2} units missing.', 'vars' => array($address['order_number'], $missing))));

    pg_announce('order.pack_short', pg_pack_event_payload($pack + array('order_id' => $address['order_id'], 'wave_id' => $address['wave_id']), $address['order_number']));

    return $rows;
}

/**
 * Opens a pack closed short again ("Finish the pack"): its scans are kept
 * and the packer scans what was missing.
 *
 * @param array $address pg_pack_address()
 * @return bool whether a short pack was opened
 */
function pg_pack_reopen(array $address)
{
    $done = db_q(
        "UPDATE order_packs SET status = '" . PG_PACK_OPEN . "', missing = NULL
        WHERE ship_to_id = '" . (int) $address['ship_to_id'] . "' AND status = '" . PG_PACK_SHORT . "'");

    return $done && (mysqli_affected_rows(db::$con) > 0);
}

/**
 * Closes an open pack that misses nothing any more, as its last unit's scan
 * would: the units it waited for were refunded.
 *
 * @param array $address pg_pack_address()
 * @param int   $user_id
 * @return array|null the pack closed as packed, null when it misses units,
 *                    is not open or is being scanned
 */
function pg_pack_finish(array $address, $user_id)
{
    $lock = pg_pack_lock_name($address['ship_to_id']);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return null;
    }

    $pack = pg_pack_read($address);
    $full = ((int) $pack['id'] > 0) && ($pack['status'] === PG_PACK_OPEN) && (pg_pack_state($pack['lines'])['status'] === PG_PACK_PACKED);

    if ($full) {
        $pack = pg_pack_write($pack, $user_id);
    }

    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $full ? $pack : null;
}

/**
 * Names of products to show beside a short pack's missing units: the name
 * its pack line shows (a deleted product's too), else the product's short
 * description, else its code.
 *
 * @param array $ids   product ids
 * @param array $lines the pack's lines (pg_pack_read())
 * @return array id => name
 */
function pg_pack_product_names(array $ids, array $lines = array())
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $out = array();

    if (!$ids) {
        return $out;
    }

    foreach (db_items("SELECT id, name, short_description FROM products WHERE id IN (" . implode(',', $ids) . ")") as $row) {
        $name = pg_product_title_text($row['short_description']);
        $out[(int) $row['id']] = ($name !== '') ? $name : (string) $row['name'];
    }

    foreach (array_reverse($lines) as $line) {
        if (in_array((int) $line['product_id'], $ids, true) && ((string) $line['name'] !== '')) {
            $out[(int) $line['product_id']] = (string) $line['name'];
        }
    }

    return $out;
}

/**
 * What the order screen and a wave's addresses say of an address's pack: the
 * "Short" pill of one closed short with its missing lines and "Finish the
 * pack", and the refunded units still in the box, packed or short. '' when
 * there is nothing to say.
 *
 * @param int $ship_to_id
 * @return string HTML
 */
function pg_pack_short_notice($ship_to_id)
{
    if (!db_value("SELECT 1 FROM order_packs WHERE ship_to_id = '" . (int) $ship_to_id . "' AND status <> '" . PG_PACK_OPEN . "'")) {
        return '';
    }

    $pack = pg_pack_read(array('ship_to_id' => (int) $ship_to_id, 'order_id' => 0, 'wave_id' => 0));
    $box = pg_pack_box_refunded_text(array('over' => $pack['over'], 'units' => (int) array_sum($pack['over']), 'all_refunded' => false));
    $box = ($box !== '') ? '<span class="pg-pill pg-tone-amber">' . h(pg_pack_refunded_text(array_sum($pack['over']))) . '</span><span class="pg-text-meta">' . h($box) . '</span>' : '';

    if ($pack['status'] !== PG_PACK_SHORT) {
        return ($box !== '') ? '<span class="pg-pack-short">' . $box . '</span>' : '';
    }

    return '<span class="pg-pack-short">'
        . '<span class="pg-pill pg-tone-rose">' . h(lang('Short')) . '</span>'
        . '<span class="pg-text-meta">' . h(pg_pack_missing_text($pack)) . '</span>'
        . $box
        . ($pack['all_refunded'] ? '' : '<a class="pg-button pg-button-quiet pg-button-sm" href="pack.php?ship_to=' . (int) $ship_to_id . '">' . h(lang('Finish the pack')) . '</a>')
        . '</span>';
}

/**
 * What a short pack misses now, plain text.
 *
 * @param array $pack pg_pack_read(), short
 * @return string
 */
function pg_pack_missing_text(array $pack)
{
    $missing = pg_pack_missing_now(pg_pack_missing_decode($pack['missing']), $pack['lines']);

    if (!$missing) {
        return lang('Nothing is missing any more: the units not found were refunded.');
    }

    return lang(array('string' => 'Missing: {var:1}', 'vars' => array(implode(', ', pg_pack_missing_list($missing, pg_pack_product_names(array_keys($missing), $pack['lines']), lang('A removed product'))))));
}

/**
 * What the packing slip of a box closed short says about it, '' for any other
 * box: the slip lists the units still to send, and the customer who opens
 * the box has to read which of them are not in it. Plain text. Pure.
 *
 * @param int   $status  the pack's status (PG_PACK_SHORT)
 * @param array $missing product id => units missing now (pg_pack_missing_now())
 * @param array $names   product id => name
 * @return string
 */
function pg_pack_slip_missing_text($status, array $missing, array $names)
{
    if (((int) $status !== PG_PACK_SHORT) || !$missing) {
        return '';
    }

    return lang(array('string' => 'Missing from this parcel: {var:1}', 'vars' => array(implode(', ', pg_pack_missing_list($missing, $names, lang('A removed product'))))));
}

/**
 * pg_pack_slip_missing_text() of an address's pack.
 *
 * @param int $ship_to_id
 * @return string plain text
 */
function pg_pack_slip_missing($ship_to_id)
{
    if (!pg_pick_waves_ready() || !db_value("SELECT 1 FROM order_packs WHERE ship_to_id = '" . (int) $ship_to_id . "' AND status = '" . PG_PACK_SHORT . "'")) {
        return '';
    }

    $pack = pg_pack_read(array('ship_to_id' => (int) $ship_to_id, 'order_id' => 0, 'wave_id' => 0));
    $missing = pg_pack_missing_now(pg_pack_missing_decode($pack['missing']), $pack['lines']);

    return pg_pack_slip_missing_text($pack['status'], $missing, pg_pack_product_names(array_keys($missing), $pack['lines']));
}

/**
 * The Packing card's figures: the addresses waiting, the packs closed this
 * week by packer, each packer's name.
 *
 * @return array pg_pack_card_figures() with 'names' (user id => name)
 */
function pg_pack_card_data()
{
    $today = pg_pick_today();
    $week = pg_pack_week_start($today);
    $waiting = array();

    foreach (pg_pick_waiting_addresses() as $row) {
        if ($row['paid'] && !$row['shipped'] && !$row['packed']) {
            $waiting[] = (int) $row['ship_by'];
        }
    }

    $packs = db_items(
        "SELECT status, packer_id, started_at, packed_at, units, refused FROM order_packs
        WHERE (status = '" . PG_PACK_PACKED . "' AND packed_at >= '" . $week . "')
            OR (status = '" . PG_PACK_SHORT . "' AND short_at >= '" . $week . "')");

    $figures = pg_pack_card_figures($waiting, $packs, $today);
    $figures['names'] = array();
    $ids = array_filter(array_column($figures['packers'], 'packer_id'));

    if ($ids) {
        foreach (db_items("SELECT user_id, user_username FROM user WHERE user_id IN (" . implode(',', array_map('intval', $ids)) . ")") as $row) {
            $figures['names'][(int) $row['user_id']] = (string) $row['user_username'];
        }
    }

    return $figures;
}
