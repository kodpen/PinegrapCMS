<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The places of other people's orders whose answers carry the e-mail address
 * of the person of a personal data erasure or export: a parent enters two
 * children in one order, a firm types one address for all it sends. A place
 * is one piece (form_data.quantity_number) of an order line. It is named to
 * the staff by the address, never by the name alone, and staff tick which
 * are this person; nothing is ticked by itself. A ticked place loses every
 * answer and its files, and an export gives them all. The order, its
 * invoice, the place, its ticket and the buyer's data stay.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_gift_recipients.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets_page.php');

/**
 * The places ticked in a posted form, each "<order line>-<piece>". What is no
 * text is kept as '', which is no place and stops the export or the erasure.
 * Pure.
 *
 * @param array $post
 * @return string[]
 */
function pg_privacy_place_ticked(array $post)
{
    return array_values(array_unique(array_map(function ($key) {
        return is_string($key) ? $key : '';
    }, is_array($post['order_places'] ?? null) ? $post['order_places'] : array())));
}

/**
 * The answers that hold one of the addresses in an order line, by place.
 *
 * @param string[] $emails
 * @return array[]  key => order_id, item_id, piece, cells (form_data ids)
 */
function pg_privacy_place_cells(array $emails)
{
    $places = array();

    foreach ($emails ? db_items("SELECT id, order_id, order_item_id, quantity_number FROM form_data WHERE " . _pg_privacy_export_in('data', $emails) . " AND (order_item_id > 0) ORDER BY order_id, order_item_id, quantity_number, id") : array() as $row) {
        $key = (int) $row['order_item_id'] . '-' . (int) $row['quantity_number'];
        $places[$key] = ($places[$key] ?? array('order_id' => (int) $row['order_id'], 'item_id' => (int) $row['order_item_id'], 'piece' => (int) $row['quantity_number'], 'cells' => array()));
        $places[$key]['cells'][] = (int) $row['id'];
    }

    return $places;
}

/**
 * Places with their order, their product and what is answered at them. A
 * place whose order line is gone is left out.
 *
 * @param array[] $places pg_privacy_place_cells()
 * @return array[]  with order_number, order_date, product, pieces, name and
 *                  fields (form_field_id, name, data, type, file_id) added
 */
function pg_privacy_place_read(array $places)
{
    $lines = array();
    $answers = array();
    $most = array();

    foreach (array_chunk(_pg_privacy_export_column($places, 'item_id'), 500) as $ids) {
        foreach (db_items("SELECT order_items.id, order_items.quantity, order_items.product_name, " . pg_order_line_title_sql() . " AS title, products.form_quantity_type, orders.order_number, orders.order_date
            FROM order_items
            INNER JOIN orders ON orders.id = order_items.order_id
            LEFT JOIN products ON products.id = order_items.product_id
            WHERE " . _pg_privacy_export_in('order_items.id', $ids)) as $line) {
            $lines[(int) $line['id']] = $line;
        }

        foreach (db_items("SELECT form_data.order_item_id, form_data.quantity_number, form_data.form_field_id, " . pg_form_data_name_sql() . " AS name, form_data.data, form_data.type, form_data.file_id, form_fields.contact_field
            FROM form_data
            LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
            WHERE " . _pg_privacy_export_in('form_data.order_item_id', $ids) . "
            ORDER BY form_data.id") as $row) {
            $item_id = (int) $row['order_item_id'];
            $most[$item_id] = max($most[$item_id] ?? 0, (int) $row['quantity_number']);

            if (((string) $row['data'] !== '') || ((int) $row['file_id'] > 0)) {
                $answers[$item_id . '-' . (int) $row['quantity_number']][] = $row;
            }
        }
    }

    $read = array();

    foreach ($places as $key => $place) {
        $line = $lines[$place['item_id']] ?? null;

        if ($line === null) {
            continue;
        }

        $read[$key] = $place + array(
            'order_number' => (string) $line['order_number'],
            'order_date'   => (int) $line['order_date'],
            'product'      => pg_order_part_name($line['title'], $line['product_name']),
            'pieces'       => pg_product_form_pieces($line['form_quantity_type'], $line['quantity'], $most[$place['item_id']] ?? 0),
            'name'         => pg_event_ticket_guest_name($answers[$key] ?? array()),
            'fields'       => array_map(function ($row) {
                return array_intersect_key($row, array('form_field_id' => 1, 'name' => 1, 'data' => 1, 'type' => 1, 'file_id' => 1));
            }, $answers[$key] ?? array()),
        );
    }

    return $read;
}

/**
 * The places that hold a ticket of an event that is not over: it stays valid
 * without the answers.
 *
 * @param array[] $rows pg_privacy_place_read()
 * @param int     $now
 * @return string[] their keys
 */
function pg_privacy_place_coming(array $rows, $now)
{
    if (!$rows || !pg_schema_has('event_tickets', 'unit')) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_check_in.php');

    $coming = array();
    $over = array();

    foreach (db_items("SELECT order_item_id, unit, calendar_event_id, recurrence_number FROM event_tickets WHERE (state = 'valid') AND " . _pg_privacy_export_in('order_item_id', _pg_privacy_export_column($rows, 'item_id'))) as $ticket) {
        $key = (int) $ticket['order_item_id'] . '-' . (int) $ticket['unit'];
        $event_id = (int) $ticket['calendar_event_id'];

        if (!isset($rows[$key])) {
            continue;
        }

        $event = $event_id . '-' . (int) $ticket['recurrence_number'];

        if (!isset($over[$event])) {
            // A series ticket is over with its last date.
            $dates = ($event_id > 0) ? pg_check_in_ticket_for_dates($ticket, pg_event_ticket_row_is_series($ticket) ? pg_event_ticket_series($event_id) : null) : array();
            $last = $dates ? get_calendar_event($event_id, end($dates)) : null;
            $over[$event] = ($event_id > 0) && (!is_array($last) || pg_event_ticket_event_over($last, $now));
        }

        if (!$over[$event]) {
            $coming[] = $key;
        }
    }

    return $coming;
}

/**
 * The places ticked, checked against those found. One of the person's own
 * order needs no tick and is passed over; any other that was not found is
 * refused, and nothing is taken then. Pure.
 *
 * @param array[]  $rows   the places of other people's orders
 * @param array[]  $own    the places of the person's own orders
 * @param string[] $ticked pg_privacy_place_ticked()
 * @return array   ticked, chosen, refused: keys
 */
function pg_privacy_place_choose(array $rows, array $own, array $ticked)
{
    $ticked = array_values(array_filter($ticked, function ($key) use ($own) {
        return !isset($own[$key]);
    }));
    $refused = array_values(array_filter($ticked, function ($key) use ($rows) {
        return !isset($rows[$key]);
    }));

    return array('ticked' => $ticked, 'chosen' => $refused ? array() : $ticked, 'refused' => $refused);
}

/**
 * What the two screens and the erasure know of these places.
 *
 * @param array    $scope  emails, order_ids, cell_ids of pg_privacy_erase_scope()
 * @param string[] $ticked
 * @param array[]|null $cells pg_privacy_place_cells(), read already
 * @return array   rows (pg_privacy_place_read(), with coming, and loses: the
 *                 erasure empties the address there without a tick), ticked,
 *                 chosen, refused
 */
function pg_privacy_places(array $scope, array $ticked, $cells = null)
{
    $cells = $cells ?? pg_privacy_place_cells(array_merge($scope['emails'], $scope['former_emails'] ?? array()));
    $orders = array_flip($scope['order_ids']);
    $lost = array_flip($scope['cell_ids']);
    $own = array_filter($cells, function ($place) use ($orders) {
        return isset($orders[$place['order_id']]);
    });
    $rows = pg_privacy_place_read(array_diff_key($cells, $own));
    $coming = array_flip(pg_privacy_place_coming($rows, time()));

    foreach ($rows as $key => $row) {
        $rows[$key] += array('coming' => isset($coming[$key]), 'loses' => (bool) array_intersect_key(array_flip($row['cells']), $lost));
    }

    return array('rows' => $rows) + pg_privacy_place_choose($rows, $own, $ticked);
}

/**
 * The same for an export, which has no scope of its own yet.
 *
 * @param array    $found  pg_privacy_export_find()
 * @param string[] $ticked
 * @return array   pg_privacy_places()
 */
function pg_privacy_places_export(array $found, array $ticked = array())
{
    $cells = pg_privacy_place_cells(array_merge($found['person']['emails'], array_map('strval', array_keys($found['former']['emails'] ?? array()))));

    return pg_privacy_places($cells ? pg_privacy_erase_scope($found) : array('emails' => array(), 'order_ids' => array(), 'cell_ids' => array()), $ticked, $cells);
}

/**
 * The ticked places as rows of the pack's submissions section: every answer,
 * and the order by its number alone.
 *
 * @param array[] $rows the chosen rows of pg_privacy_places_export()
 * @return array  rows, truncated: pg_privacy_export_join()
 */
function pg_privacy_places_pack(array $rows)
{
    return array('truncated' => false, 'rows' => array_values(array_map(function ($row) {
        return array(
            'order_number'        => $row['order_number'],
            'order_item_id'       => $row['item_id'],
            'quantity_number'     => $row['piece'],
            'form_name'           => pg_privacy_place_title($row),
            'submitted_timestamp' => $row['order_date'],
            'note'                => lang('This is a place in another person\'s order: the answers given for it.'),
            'fields'              => $row['fields'],
        );
    }, $rows)));
}

/**
 * The export's step between the person found and their pack: the ticked
 * places join what is read. A tick that is no match stops it.
 *
 * @param array    $found
 * @param string[] $ticked
 * @return array   found (with order_places), places
 */
function pg_privacy_places_found(array $found, array $ticked)
{
    $places = pg_privacy_places_export($found, $ticked);
    $found['order_places'] = array_intersect_key($places['rows'], array_flip($places['chosen']));

    return array('found' => $found, 'places' => $places);
}

/**
 * How many places of other people's orders an erasure empties: those ticked,
 * and those an earlier run of it took. Pure.
 *
 * @param array $result pg_privacy_erase()
 * @return int
 */
function pg_privacy_places_count(array $result)
{
    return count(array_unique(array_merge($result['places']['chosen'] ?? array(), array_map('strval', pg_privacy_gift_kept_ids($result['work']->places, array('chosen', 'replaced', 'told'))))));
}

/**
 * The list beside "Send a new link" of an answered request.
 *
 * @param array $found pg_privacy_export_find(), nobody chosen
 * @return string
 */
function pg_privacy_places_linked(array $found)
{
    return !empty($found['person']['emails']) ? pg_privacy_place_card(pg_privacy_places_export($found), 'export', '', 'mb-5') : '';
}

/**
 * The condition finding the answers of some places. Pure.
 *
 * @param string[] $keys
 * @return string  '' for none
 */
function pg_privacy_place_where(array $keys)
{
    $any = array();

    foreach ($keys as $key) {
        list($item_id, $piece) = array_map('intval', explode('-', (string) $key) + array(0, 0));

        if ($item_id > 0) {
            $any[] = "((order_item_id = '" . $item_id . "') AND (quantity_number = '" . $piece . "'))";
        }
    }

    return $any ? '(' . implode(' OR ', $any) . ')' : '';
}

/**
 * Empty the ticked places: every answer and its files. The rows stay, so
 * that the order still counts its places and staff can write an answer again
 * ("Edit the answers"). A subscription's copy, the audit trail's lines and the
 * submission the order made of the same place lose the answers too.
 *
 * @param string[] $keys
 * @param string   $name what a kept section calls an erased person
 */
function pg_privacy_place_write(array $keys, $name)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_kept_threads.php');

    // Before the places: a record is known by the answers its place holds,
    // and a run that stops between the two finds both again.
    foreach (array_chunk(pg_privacy_place_made($keys), 200) as $ids) {
        $where = _pg_privacy_export_in('form_id', $ids);
        $files = pg_privacy_erase_form_file_ids($where, array());

        if ($files) {
            _pg_privacy_erase_apply_files(_pg_privacy_export_in('id', $files), array(), array(), $name);
        }

        pg_privacy_forget_copies($ids, true);
        _pg_privacy_erase_write('form_data', $where, array('data' => '', 'file_id' => 0), $name);
        // The record's address in the site is written from its answers.
        _pg_privacy_erase_write('forms', _pg_privacy_export_in('id', $ids), array('address_name' => ''), $name);
    }

    foreach (array_chunk($keys, 200) as $some) {
        $where = pg_privacy_place_where($some);

        if ($where === '') {
            continue;
        }

        $files = pg_privacy_erase_form_file_ids($where, array());

        if ($files) {
            _pg_privacy_erase_apply_files(_pg_privacy_export_in('id', $files), array(), array(), $name);
        }

        _pg_privacy_erase_write('form_data', $where, array('data' => '', 'file_id' => 0), $name);
        pg_privacy_place_write_copies($some);
    }
}

/**
 * The submissions the order made of these places ("Submit Form" of the
 * product, a record a piece): a start list, a register. The order line names
 * its records, not which piece each one is of, so the line's places and
 * records are paired by the answers they share.
 *
 * @param string[] $keys
 * @return int[]   forms ids
 */
function pg_privacy_place_made(array $keys)
{
    $items = array_filter(array_unique(array_map('intval', $keys)));

    if (!$items || !pg_schema_has('forms', 'made_by_order_item_id')) {
        return array();
    }

    $made = array();

    foreach (array_chunk($items, 200) as $some) {
        $records = array();
        $places = array();

        foreach (db_items("SELECT forms.id, forms.made_by_order_item_id AS item_id, form_data.data
            FROM forms
            INNER JOIN form_data ON form_data.form_id = forms.id
            WHERE " . _pg_privacy_export_in('forms.made_by_order_item_id', $some) . " AND (form_data.data <> '')
            ORDER BY forms.id, form_data.id") as $row) {
            $records[(int) $row['item_id']][(int) $row['id']][] = (string) $row['data'];
        }

        foreach ($records ? db_items("SELECT order_item_id, quantity_number, data FROM form_data WHERE " . _pg_privacy_export_in('order_item_id', array_keys($records)) . " AND (data <> '') ORDER BY quantity_number, id") : array() as $row) {
            $places[(int) $row['order_item_id']][(int) $row['quantity_number']][] = (string) $row['data'];
        }

        foreach ($places as $item_id => $pieces) {
            foreach (pg_privacy_place_made_pairs($pieces, $records[$item_id]) as $piece => $form_id) {
                if (in_array($item_id . '-' . $piece, $keys, true)) {
                    $made[] = $form_id;
                }
            }
        }
    }

    return $made;
}

/**
 * Which record of an order line was made of which of its places: the two that
 * share the most answers first, each taken once. The answers may have been
 * corrected on one side since. A record that shares no e-mail address with a
 * place is not of it: a name alone names nobody. Pure.
 *
 * @param array[] $places  piece => answers
 * @param array[] $records forms id => answers
 * @return int[]  piece => forms id
 */
function pg_privacy_place_made_pairs(array $places, array $records)
{
    $clean = function (array $answers) {
        return array_unique(array_map(function ($answer) {
            return mb_strtolower(trim((string) $answer), 'UTF-8');
        }, $answers));
    };
    $records = array_map($clean, $records);
    $shared = array();

    foreach (array_map($clean, $places) as $piece => $answers) {
        foreach ($records as $form_id => $held) {
            $both = array_intersect($answers, $held);

            if (preg_grep('/^[^@\s]+@[^@\s]+$/D', $both)) {
                $shared[] = array(-count($both), $piece, $form_id);
            }
        }
    }

    sort($shared);
    $pairs = array();

    foreach ($shared as $pair) {
        if (!isset($pairs[$pair[1]]) && !in_array($pair[2], $pairs, true)) {
            $pairs[$pair[1]] = $pair[2];
        }
    }

    return $pairs;
}

/**
 * The copies of those answers beside form_data.
 *
 * @param string[] $keys
 */
function pg_privacy_place_write_copies(array $keys)
{
    $pieces = array();

    foreach ($keys as $key) {
        list($item_id, $piece) = array_map('intval', explode('-', (string) $key));
        $pieces[$item_id][] = $piece;
    }

    $codes = array();

    foreach (db_items("SELECT id, order_id, product_name FROM order_items WHERE " . _pg_privacy_export_in('id', array_keys($pieces))) as $line) {
        $codes[(int) $line['order_id']][] = array('code' => (string) $line['product_name'], 'pieces' => $pieces[(int) $line['id']]);
    }

    if (!$codes) {
        return;
    }

    // Whoever keeps a copy of these orders reads them again without the answers.
    db("UPDATE orders SET " . pg_order_touch_placed_sql() . " WHERE id IN (" . implode(', ', array_keys($codes)) . ")");

    foreach (pg_schema_has('subscriptions', 'line_answers') ? db_items("SELECT id, order_item_id, line_answers FROM subscriptions WHERE (line_answers IS NOT NULL) AND " . _pg_privacy_export_in('order_id', array_keys($codes))) : array() as $row) {
        $answers = json_decode((string) $row['line_answers'], true);
        $left = pg_privacy_place_copy_answers(is_array($answers) ? $answers : array(), $pieces[(int) $row['order_item_id']] ?? array());

        if (is_array($answers) && ($left !== $answers)) {
            db("UPDATE subscriptions SET line_answers = '" . e(json_encode($left, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "', updated_at = UNIX_TIMESTAMP() WHERE id = '" . (int) $row['id'] . "'");
        }
    }

    foreach (pg_schema_has('audit_log', 'entity_id') ? db_items("SELECT id, entity_id, before_json, after_json FROM audit_log WHERE (entity_type = 'order') AND " . _pg_privacy_export_in('entity_id', array_keys($codes)) . " AND ((before_json LIKE '%\"line_answers\"%') OR (after_json LIKE '%\"line_answers\"%'))") : array() as $row) {
        $set = array();

        foreach (array('before_json', 'after_json') as $side) {
            $json = pg_privacy_place_audit_side((string) $row[$side], $codes[(int) $row['entity_id']]);

            if ($json !== (string) $row[$side]) {
                $set[] = $side . " = '" . e($json) . "'";
            }
        }

        if ($set) {
            db("UPDATE audit_log SET " . implode(', ', $set) . " WHERE id = '" . (int) $row['id'] . "'");
        }
    }
}

/**
 * A subscription's own answers without those of some pieces. Pure.
 *
 * @param array $answers the decoded line_answers
 * @param int[] $pieces
 * @return array
 */
function pg_privacy_place_copy_answers(array $answers, array $pieces)
{
    foreach ($answers as $index => $answer) {
        if (is_array($answer) && in_array((int) ($answer['unit'] ?? 0), $pieces, true)) {
            $answers[$index]['data'] = '';
        }
    }

    return $answers;
}

/**
 * One side of an order's audit line with the answers of some places emptied:
 * they are kept under "CODE (piece/pieces): Question", without the brackets
 * for a line of one piece (pg_order_line_answers_audit()). Pure.
 *
 * @param string  $json
 * @param array[] $lines code and pieces of each line
 * @return string the text itself where nothing changes
 */
function pg_privacy_place_audit_side($json, array $lines)
{
    $values = json_decode($json, true);

    if (!is_array($values) || !is_array($values['line_answers'] ?? null)) {
        return $json;
    }

    $changed = false;

    foreach ($values['line_answers'] as $label => $answer) {
        foreach ($lines as $line) {
            $piece = implode('|', array_map('intval', $line['pieces']));
            $one = array_intersect(array(0, 1), $line['pieces']) ? '?' : '';

            if (($answer !== '') && (preg_match('/^' . preg_quote($line['code'], '/') . '(?: \((?:' . $piece . ')\/\d+\))' . $one . ': /', (string) $label) === 1)) {
                $values['line_answers'][$label] = '';
                $changed = true;
            }
        }
    }

    return $changed ? (string) json_encode($values, pg_audit_json_flags()) : $json;
}

/**
 * What an erasure keeps of these places until it is finished, as
 * pg_privacy_gift_kept() keeps the recipients: a place chosen once is emptied
 * and told once. Pure.
 *
 * @param array[] $kept   of the runs before
 * @param array   $places pg_privacy_places()
 * @return array[] key => order_id, order, place, is (left | chosen | replaced | told)
 */
function pg_privacy_places_kept(array $kept, array $places)
{
    foreach ($places['rows'] as $key => $row) {
        if (($kept[$key]['is'] ?? 'left') === 'left') {
            $kept[$key] = array('order_id' => (int) $row['order_id'], 'order' => $row['order_number'], 'place' => (int) $row['piece'], 'is' => in_array((string) $key, $places['chosen'], true) ? 'chosen' : 'left');
        }
    }

    return $kept;
}

/**
 * The places as the finished screen shows them: chosen are those emptied, by
 * this run or one before, which the address finds no more.
 *
 * @param array[] $kept
 * @param array   $places
 * @return array  pg_privacy_places()
 */
function pg_privacy_places_result(array $kept, array $places)
{
    $before = array();

    foreach (array_diff_key($kept, $places['rows']) as $key => $place) {
        $before[$key] = array('order_id' => (int) $place['order_id'], 'item_id' => (int) $key, 'piece' => (int) $place['place'], 'cells' => array());
    }

    foreach (pg_privacy_place_read($before) as $key => $row) {
        $places['rows'][$key] = $row + array('coming' => false, 'loses' => true);
    }

    return array('chosen' => array_map('strval', pg_privacy_gift_kept_ids($kept, array('replaced', 'told')))) + $places;
}

/**
 * The places in the erasure's audit line: how many, and each as "order
 * number (place)", those emptied by this run and those that stay. Pure.
 *
 * @param array[] $kept
 * @return array
 */
function pg_privacy_places_entry(array $kept)
{
    $entry = array();

    foreach (array('order_places_emptied' => 'replaced', 'order_places' => array('left', 'chosen')) as $key => $is) {
        $rows = array_intersect_key($kept, array_flip(pg_privacy_gift_kept_ids($kept, $is)));

        if ($rows) {
            $entry[$key] = array('rows' => count($rows), 'places' => implode(', ', array_map(function ($place) {
                return ((((string) $place['order'] !== '') && ((string) $place['order'] !== '0')) ? $place['order'] : '#' . (int) $place['order_id']) . ' (' . max(1, (int) $place['place']) . ')';
            }, $rows)));
        }
    }

    return $entry;
}

/**
 * A place's product with its number: "Summer camp (2 of 3)".
 *
 * @param array $row
 * @return string
 */
function pg_privacy_place_title(array $row)
{
    return $row['product'] . pg_order_line_answers_piece_text(max(1, $row['piece']), $row['pieces'], ' ');
}

/**
 * The list of the places: each order with its link and the place's number,
 * and why it is here.
 *
 * @param array  $places pg_privacy_places()
 * @param string $mode   erase (an erasure to tick), export (a file to tick),
 *                       done (the erasure was written)
 * @param string $form   the id of the form the ticks go with, '' inside it
 * @return string  '' when there is none
 */
function pg_privacy_place_html(array $places, $mode, $form = '')
{
    if (!$places['rows']) {
        return '';
    }

    $rows = '';
    $coming = false;
    $loses = false;

    foreach ($places['rows'] as $key => $row) {
        $order = lang('Order') . ' #' . (($row['order_number'] !== '') && ($row['order_number'] !== '0') ? $row['order_number'] : (int) $row['order_id']);
        $title = pg_privacy_place_title($row);
        $box = ($mode === 'done') ? '' : '<input type="checkbox" class="pg-checkbox mt-1" name="order_places[]" value="' . h((string) $key) . '"' . (($form !== '') ? ' form="' . h($form) . '"' : '')
            . (in_array((string) $key, $places['chosen'], true) ? ' checked' : '') . ' aria-label="' . h($order . ', ' . $title . (($row['name'] !== '') ? ', ' . $row['name'] : '')) . '">';
        $answers = count($row['fields']);
        $state = ($mode === 'done')
            ? (in_array((string) $key, $places['chosen'], true) ? lang('Answers deleted') : lang('Not ticked'))
            : (($answers === 1) ? lang('1 answer') : lang(array('string' => '{var:1} answers', 'vars' => array(pg_format_number($answers, 0)))));
        $coming = $coming || $row['coming'];
        $loses = $loses || $row['loses'];

        $rows .= '
                        <tr>
                            <td><div class="d-flex align-items-start gap-3">' . $box . '<div class="text-break"><a href="view_order.php?id=' . (int) $row['order_id'] . '">' . h($order) . '</a>
                                <div class="pg-text-meta">' . h($title . ((($row['name'] !== '') && ($mode !== 'done')) ? ' · ' . $row['name'] : '')) . '</div>'
                                . (($row['coming'] && ($mode === 'erase')) ? '<div class="pg-text-meta">' . h(lang('The event is not over')) . '</div>' : '') . '</div></div></td>
                            <td class="text-end">' . h($state) . '</td>
                        </tr>';
    }

    $said = array((count($places['rows']) === 1)
        ? lang('At 1 place in somebody else\'s order an answer is this person\'s e-mail address. The place may be another person\'s.')
        : lang(array('string' => 'At {var:1} places in other people\'s orders an answer is this person\'s e-mail address. The places may be other people\'s: one address can be typed for several.', 'vars' => array(pg_format_number(count($places['rows']), 0)))));

    if ($mode === 'erase') {
        $said[] = lang('Tick those that are this person: the erasure deletes every answer of the place, its files too. The order, its invoice, the place and the buyer\'s data stay.');

        if ($coming) {
            $said[] = lang('A ticket of an event that is not over stays valid: it and the door list then show the buyer\'s name in place of the guest\'s.');
        }

        $said[] = $loses
            ? lang('A place that is not ticked loses at most the address, and then cannot be found by it afterwards.')
            : lang('A place that is not ticked stays as it is.');
    } elseif ($mode === 'export') {
        $said[] = lang('Tick those that are this person: the file then holds every answer of the place. What is not ticked is not in the file.');
    }

    return '
                <div class="table-responsive">
                    <table class="table table-hover mb-0 pg-card-table pg-card-table-fit">
                        <thead>
                            <tr>
                                <th>' . h(lang('Order')) . '</th>
                                <th class="text-end">' . h(($mode === 'done') ? lang('Status') : lang('Answers')) . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $rows . '
                        </tbody>
                    </table>
                </div>
                <div class="card-body pg-text-meta">' . implode('<br>', array_map('h', $said)) . '</div>';
}

/**
 * That list as a card, with how many there are.
 *
 * @param array  $places
 * @param string $mode
 * @param string $form
 * @param string $space the card's space below
 * @return string
 */
function pg_privacy_place_card(array $places, $mode, $form = '', $space = 'mb-12')
{
    $html = pg_privacy_place_html($places, $mode, $form);

    return ($html === '') ? '' : '
            <div class="card overflow-hidden ' . h($space) . '">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center gap-3">
                    <span>' . h(lang('Places in other people\'s orders with this address')) . '</span>
                    <span class="pg-text-meta">' . pg_format_number(count($places['rows']), 0) . '</span>
                </div>
                <div class="card-body p-0">' . $html . '
                </div>
            </div>';
}

/**
 * The list inside a privacy request's form, with the ticks its records and
 * its answer were made with (pg_privacy_places_same()).
 *
 * @param array  $places
 * @param string $mode
 * @return string
 */
function pg_privacy_places_field(array $places, $mode)
{
    $card = pg_privacy_place_card($places, $mode, '', 'mb-5');

    return ($card === '') ? '' : $card . '<input type="hidden" name="order_places_shown" value="' . h(implode(',', $places['chosen'])) . '">';
}

/**
 * Whether a request is sent with the ticks its records were shown for: the
 * answer says what was counted with them. Pure.
 *
 * @param array $post
 * @return bool
 */
function pg_privacy_places_same(array $post)
{
    $shown = array_filter(explode(',', is_string($post['order_places_shown'] ?? null) ? $post['order_places_shown'] : ''), 'strlen');
    $ticked = pg_privacy_place_ticked($post);
    sort($shown);
    sort($ticked);

    return $shown === $ticked;
}

/**
 * What a screen says when a tick is no place of the list.
 *
 * @param bool $erase
 * @return string
 */
function pg_privacy_places_refused_text($erase)
{
    return $erase
        ? lang('The places with this address have changed. Nothing was erased; look at the list and tick again.')
        : lang('The places with this address have changed. No file was made; look at the list and tick again.');
}
