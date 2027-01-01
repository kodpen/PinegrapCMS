<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which pieces of an order line a return sends back, when each piece carries
 * its own product form answers (the text engraved on each of three cups).
 * order_return_items.pieces keeps their numbers (form_data.quantity_number)
 * as a list, "1,3"; NULL or empty is "not said". The answers stay in
 * form_data alone, so erasing them there leaves a return with numbers only.
 *
 * A line here is an array that holds, beside what its caller put in it,
 * forms (how many pieces have a form: 0 none, 1 one for the line), texts
 * (piece => its answers in one line) and pieces_held (the pieces other
 * returns hold), as pg_return_pieces_lines() adds them. Nothing here checks
 * who is asking: the callers show a line to who sees the order.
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
 * Whether the database keeps the pieces of a return.
 *
 * @return bool
 */
function pg_return_pieces_ready()
{
    return pg_schema_has('order_return_items', 'pieces');
}

/**
 * Piece numbers as a sorted list without doubles; anything that is not a
 * whole number from 1 is left out. Pure.
 *
 * @param mixed $pieces a list, or the stored text
 * @return int[]
 */
function pg_return_pieces_list($pieces)
{
    $list = array();

    foreach (is_array($pieces) ? $pieces : explode(',', is_scalar($pieces) ? (string) $pieces : '') as $piece) {
        if (is_scalar($piece) && (preg_match('/^\s*[1-9]\d{0,8}\s*$/D', (string) $piece) === 1)) {
            $list[(int) $piece] = (int) $piece;
        }
    }

    sort($list);

    return $list;
}

/**
 * The stored text of a list, or null for "not said". A list longer than the
 * column would be cut to other pieces, so it is not said either. Pure.
 *
 * @param mixed $pieces
 * @return string|null
 */
function pg_return_pieces_text($pieces)
{
    $text = implode(',', pg_return_pieces_list($pieces));

    return (($text === '') || (strlen($text) > 65535)) ? null : $text;
}

/**
 * The answers of a line's pieces, each piece's in one line of text: "Name:
 * Ada · Colour: Red". Several values of a field are joined with a comma, an
 * uploaded file is named, an empty answer is left out. Pure but for the
 * site's date form.
 *
 * @param array $rows form_data rows in the order to print: quantity_number,
 *                    form_field_id, label, name, field_type, data, file_name
 *                    and those of pg_form_answer_text_sql()
 * @return array piece => text
 */
function pg_return_pieces_answers(array $rows)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');

    $answers = array();
    $labels = array();

    foreach ($rows as $row) {
        $type = (string) ($row['field_type'] ?? '');
        $value = pg_pfu_answer_text(pg_form_answer_text($row), $row['file_name'] ?? null);

        if (in_array($type, array('date', 'date and time', 'time'), true)) {
            $value = (string) prepare_form_data_for_output($value, $type, false);
        }

        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        if ($value !== '') {
            $field = (int) $row['form_field_id'];
            $label = trim((string) ($row['label'] ?? ''));
            $labels[$field] = rtrim(($label !== '') ? strip_tags($label) : (string) ($row['name'] ?? ''), ": \t");
            $answers[max(1, (int) $row['quantity_number'])][$field][] = $value;
        }
    }

    foreach ($answers as $piece => $fields) {
        foreach ($fields as $field => $values) {
            $fields[$field] = (($labels[$field] !== '') ? $labels[$field] . ': ' : '') . implode(', ', $values);
        }

        $answers[$piece] = implode(' · ', $fields);
    }

    return $answers;
}

/**
 * The pieces of some order lines that returns name and hold.
 *
 * @param int[] $ids    order item ids
 * @param int   $except the return whose own pieces are left out
 * @return array order item id => int[]
 */
function pg_return_pieces_held(array $ids, $except = 0)
{
    $held = array();
    $in = implode(',', array_filter(array_map('intval', $ids)));

    if (($in === '') || !pg_return_pieces_ready()) {
        return $held;
    }

    foreach ((array) db_items(
        "SELECT order_returns.status, order_returns.shipped_at, order_returns.received_at, order_returns.refunded_at,
            order_return_items.order_item_id, order_return_items.pieces
        FROM order_return_items
        INNER JOIN order_returns ON order_returns.id = order_return_items.return_id
        WHERE (order_return_items.order_item_id IN (" . $in . "))
            AND (order_return_items.return_id != '" . (int) $except . "')
            AND (order_return_items.pieces IS NOT NULL)") as $row) {
        if (pg_return_holds_goods($row)) {
            $held[(int) $row['order_item_id']][] = $row['pieces'];
        }
    }

    foreach ($held as $id => $lists) {
        $held[$id] = pg_return_pieces_list(implode(',', $lists));
    }

    return $held;
}

/**
 * Lines with their pieces: forms, texts and pieces_held added to each.
 *
 * @param array $lines  any keys => order_item_id, or id
 * @param int   $except the return whose own pieces are not held
 * @return array the same lines
 */
function pg_return_pieces_lines(array $lines, $except = 0)
{
    $ids = array();

    foreach ($lines as $key => $line) {
        $ids[$key] = (int) ($line['order_item_id'] ?? $line['id']);
        $lines[$key] = $line + array('forms' => 0, 'texts' => array(), 'pieces_held' => array());
    }

    $in = implode(',', array_unique(array_filter($ids)));

    if ($in === '') {
        return $lines;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

    $rows = array();

    foreach ((array) db_items(
        "SELECT
            form_data.order_item_id,
            form_data.quantity_number,
            form_data.form_field_id,
            form_data.data,
            " . pg_form_data_name_sql() . " AS name,
            form_fields.label,
            COALESCE(form_fields.type, form_data.type) AS field_type,
            " . pg_form_answer_text_sql() . ",
            files.name AS file_name,
            order_items.quantity,
            products.form_quantity_type
        FROM form_data
        INNER JOIN order_items ON order_items.id = form_data.order_item_id
        LEFT JOIN products ON products.id = order_items.product_id
        LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
        LEFT JOIN files ON (files.id = form_data.file_id) AND (form_data.file_id > 0)
        WHERE form_data.order_item_id IN (" . $in . ")" . pg_form_data_part_sql(0) . "
        ORDER BY form_data.quantity_number, (form_fields.id IS NULL), form_fields.sort_order, form_data.id") as $row) {
        $rows[(int) $row['order_item_id']][] = $row;
    }

    if (!$rows) {
        return $lines;
    }

    $held = pg_return_pieces_held(array_keys($rows), $except);

    foreach ($ids as $key => $id) {
        if (isset($rows[$id])) {
            $lines[$key]['forms'] = pg_product_form_pieces($rows[$id][0]['form_quantity_type'], $rows[$id][0]['quantity'],
                max(array_map('intval', array_column($rows[$id], 'quantity_number'))));
            $lines[$key]['texts'] = pg_return_pieces_answers($rows[$id]);
            $lines[$key]['pieces_held'] = $held[$id] ?? array();
        }
    }

    return $lines;
}

/**
 * The pieces of a line that can still be named: none when the pieces share
 * one form, or have none, and never a void ticket
 * (pg_return_tickets_line()). Pure.
 *
 * @param array $line forms, pieces_held, tickets
 * @return int[]
 */
function pg_return_pieces_open(array $line)
{
    $tickets = $line['tickets'] ?? array();

    return ((int) ($line['forms'] ?? 0) > ($tickets ? 0 : 1))
        ? array_values(array_diff(range(1, (int) $line['forms']), $line['pieces_held'] ?? array(), array_keys($tickets, 'void', true)))
        : array();
}

/**
 * The quantities of a request, with the number of ticked pieces where pieces
 * were ticked and the quantity box was left empty or at 0. Pure.
 *
 * @param mixed $quantities order item id => quantity, as sent
 * @param mixed $pieces     order item id => pieces, as sent
 * @return mixed
 */
function pg_return_pieces_quantities($quantities, $pieces)
{
    foreach ((is_array($quantities) && is_array($pieces)) ? $pieces : array() as $id => $ticked) {
        $count = count(pg_return_pieces_list($ticked));
        $sent = $quantities[$id] ?? '';

        if (($count > 0) && is_scalar($sent) && in_array(trim((string) $sent), array('', '0'), true)) {
            $quantities[$id] = $count;
        }
    }

    return $quantities;
}

/**
 * pg_return_check_lines()'s answer with the pieces of each line, checked:
 * only pieces of the line no other return holds, never more than come back.
 * When every open piece comes back they are named without being asked for.
 * A line that has pieces without a form (an order from before the limit of
 * product forms) is never asked about: the piece may be one of those. Pure.
 *
 * @param array $checked ok, error, lines (order item id => quantity)
 * @param array $lines   order item id => name, quantity (the order's), forms,
 *                       pieces_held
 * @param mixed $sent    order item id => pieces, as sent
 * @param bool  $ask     a line that leaves pieces open is refused
 * @return array $checked with pieces (order item id => int[])
 */
function pg_return_pieces_check(array $checked, array $lines, $sent, $ask)
{
    $checked['pieces'] = array();

    foreach ($checked['ok'] ? $checked['lines'] : array() as $id => $quantity) {
        $line = $lines[$id];
        $open = pg_return_pieces_open($line);
        $said = pg_return_pieces_list((is_array($sent) && isset($sent[$id])) ? $sent[$id] : array());
        $wrong = array_diff($said, $open);
        $every = ((int) ($line['forms'] ?? 0) >= (int) ($line['quantity'] ?? 0));
        $error = '';

        if ($wrong) {
            $error = lang(array('string' => '{var:1}: piece {var:2} cannot be chosen for this return.', 'vars' => array((string) $line['name'], reset($wrong))));
        } elseif (count($said) > $quantity) {
            $error = lang(array('string' => '{var:1}: more pieces are ticked ({var:2}) than come back ({var:3}).', 'vars' => array((string) $line['name'], count($said), $quantity)));
        } elseif ($open && $every && (count($open) === $quantity)) {
            $said = $open;
        } elseif ($open && $every && $ask && (count($said) < $quantity)) {
            $error = lang(array('string' => '{var:1}: tick which pieces come back, as many as you return ({var:2}).', 'vars' => array((string) $line['name'], $quantity)));
        }

        if ($error !== '') {
            return array('ok' => false, 'error' => $error, 'lines' => array(), 'pieces' => array());
        }

        $checked['pieces'][$id] = $said;
    }

    return $checked;
}

/**
 * Whether a request names other pieces than one recorded a moment ago: two
 * cups sent back one after the other are two returns. Pieces only one of the
 * two names say nothing. Pure.
 *
 * @param array $items the recorded lines: order_item_id, pieces
 * @param mixed $sent  order item id => pieces, as sent
 * @return bool
 */
function pg_return_pieces_differ($items, $sent)
{
    foreach (is_array($sent) ? (array) $items : array() as $item) {
        $was = pg_return_pieces_list($item['pieces'] ?? array());
        $now = pg_return_pieces_list($sent[(int) $item['order_item_id']] ?? array());

        if ($was && $now && ($was !== $now)) {
            return true;
        }
    }

    return false;
}

/**
 * A piece in words. Pure.
 *
 * @param array $line  texts, tickets
 * @param int   $piece
 * @return string plain text
 */
function pg_return_piece_label(array $line, $piece)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

    $text = (string) ($line['texts'][$piece] ?? '');

    if (isset($line['tickets'][$piece])) {
        return pg_return_ticket_label($line, $piece);
    }

    return ($text !== '')
        ? lang(array('string' => 'Piece {var:1} – {var:2}', 'vars' => array((int) $piece, $text)))
        : lang(array('string' => 'Piece {var:1}', 'vars' => array((int) $piece)));
}

/**
 * What a returned line says of its pieces: the ones that come back, or the
 * answers of the one form they share; for tickets both. Nothing when it was
 * not said. First the event date the line reserved
 * (pg_return_event_lines()), last the parts of a set the buyer kept and the
 * variant wished for instead, where there are any. Pure.
 *
 * @param array $line forms, texts, tickets, shared, pieces (the ones that
 *                    come back), exchange and coming (pg_return_items_of()),
 *                    event, kept and kept_whole (pg_return_rows_parts()),
 *                    never_left
 * @return string[] plain text
 */
function pg_return_pieces_told(array $line)
{
    $last = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');

    if (!empty($line['coming'])) {
        // A kept part that comes back later: what of it did not arrive is
        // still with the buyer.
        $last[] = lang(array('string' => 'Parts that come back: {var:1}', 'vars' => array(pg_return_kept_list(array_map(function ($part) {
            return array('units' => $part['quantity'], 'name' => $part['name']);
        }, $line['coming'])))));

        if (!empty($line['kept'])) {
            $last[] = lang(array('string' => 'Did not arrive: {var:1}', 'vars' => array(pg_return_kept_list($line['kept']))));
        }
    } elseif (!empty($line['kept'])) {
        $kept = array(pg_return_kept_list($line['kept']));
        $last[] = !empty($line['kept_whole'])
            ? lang(array('string' => 'Nothing of it came back. Kept by the buyer: {var:1}', 'vars' => $kept))
            : lang(array('string' => 'Kept by the buyer: {var:1}', 'vars' => $kept));
    }

    if (!empty($line['never_left'])) {
        $last[] = lang('Never sent: nothing to send back');
    }

    if ((string) ($line['exchange'] ?? '') !== '') {
        $last[] = lang(array('string' => 'Wants instead: {var:1}', 'vars' => array((string) $line['exchange'])));
    }

    $event = array_filter(array((string) ($line['event'] ?? '')), 'strlen');

    if (((int) ($line['forms'] ?? 0) === 1) && empty($line['tickets'])) {
        return array_merge(array_values($event), array_values(array_filter(array((string) ($line['texts'][1] ?? '')), 'strlen')), $last);
    }

    $told = array_merge($event, array_filter(array((string) ($line['shared'] ?? '')), 'strlen'));

    foreach (pg_return_pieces_list($line['pieces'] ?? array()) as $piece) {
        $told[] = pg_return_piece_label($line, $piece);
    }

    return array_merge($told, $last);
}

/**
 * Whether a returned line leaves open which of its pieces come back. Pure.
 *
 * @param array $line forms, pieces, quantity (what comes back)
 * @return bool
 */
function pg_return_pieces_unsaid(array $line)
{
    return ((int) ($line['forms'] ?? 0) > 1) && (count(pg_return_pieces_list($line['pieces'] ?? array())) < (int) $line['quantity']);
}

/**
 * A line of a return's e-mail or of the customer's list. Pure.
 *
 * @param array $line name, quantity, and what pg_return_pieces_told() reads
 * @return string HTML
 */
function pg_return_line_html(array $line)
{
    $html = h((string) $line['name']) . ' × ' . (int) $line['quantity'];

    foreach (pg_return_pieces_told($line) as $told) {
        $html .= '<br>' . h($told);
    }

    return '<li>' . $html . '</li>';
}

/**
 * The classes of a line's ticks on the site's pages, which take Bootstrap 5.
 *
 * @return array quiet, row, input, label
 */
function pg_return_pieces_site_classes()
{
    return array(
        'quiet' => 'small text-muted text-break',
        'row'   => 'form-check',
        'input' => 'form-check-input',
        'label' => 'form-check-label small text-break',
    );
}

/**
 * What a form shows of a line's pieces under its name: a tick a piece, one
 * another return holds only named; the answers of a form they share; '' for a
 * line without a form. The event date the line reserved stands above them.
 *
 * @param array $line   id, returnable, forms, texts, pieces_held, and for
 *                      tickets what pg_return_tickets_line() adds
 * @param int[] $ticked the pieces already ticked
 * @param bool  $panel  the panel's markup, its fields named piece_<line>_<piece>
 *                      (liveform keeps flat names only)
 * @return string HTML
 */
function pg_return_pieces_form_html(array $line, array $ticked, $panel = false)
{
    $class = $panel ? array(
        'quiet' => 'small fg-secondary text-break',
        'row'   => 'd-flex align-items-start gap-3 mt-2',
        'input' => 'pg-checkbox',
        'label' => 'small text-break min-w-0',
    ) : pg_return_pieces_site_classes();
    $quiet = $class['quiet'];
    $event = ((string) ($line['event'] ?? '') !== '') ? '<div class="' . $quiet . '">' . h((string) $line['event']) . '</div>' : '';
    unset($line['event']);

    if ((int) ($line['forms'] ?? 0) <= 1) {
        // One ticket is named by itself; staff see whether it was used.
        $told = pg_return_pieces_told(!empty($line['tickets']) ? array('pieces' => array(1)) + $line : $line);

        return $event . ($told ? '<div class="' . $quiet . '">' . h($told[0]) . '</div>' : '');
    }

    $shared = $event . (((string) ($line['shared'] ?? '') !== '') ? '<div class="' . $quiet . '">' . h($line['shared']) . '</div>' : '');

    if ((int) $line['returnable'] <= 0) {
        return $shared;
    }

    $id = (int) $line['id'];
    $open = pg_return_pieces_open($line);
    $html = '';

    for ($piece = 1; $piece <= (int) $line['forms']; $piece++) {
        $label = h(pg_return_piece_label($line, $piece));

        if (in_array($piece, $line['pieces_held'], true)) {
            $html .= '<div class="' . $quiet . '">' . $label . ' · ' . h(lang('Already in a return')) . '</div>';
            continue;
        }

        if (!in_array($piece, $open, true)) {
            $html .= '<div class="' . $quiet . '">' . $label . '</div>';
            continue;
        }

        $field = ($panel ? 'piece_' : 'pg-ov-return-piece-') . $id . ($panel ? '_' : '-') . $piece;
        $html .= '<div class="' . $class['row'] . '"><input type="checkbox" class="' . $class['input'] . '" id="' . $field . '" value="' . ($panel ? '1' : $piece) . '"'
            . ' name="' . ($panel ? $field : 'pieces[' . $id . '][]') . '"' . (in_array($piece, $ticked, true) ? ' checked' : '') . '>'
            . '<label class="' . $class['label'] . '" for="' . $field . '">' . $label . '</label></div>';
    }

    return $shared . '<fieldset class="mt-2"><legend class="' . $quiet . ' mb-1" style="float:none;font-size:.875em">' . h(!empty($line['tickets']) ? lang('Tick the tickets that come back:') : lang('Tick the pieces that come back:')) . '</legend>' . $html . '</fieldset>';
}

/**
 * The pieces ticked on a panel form.
 *
 * @param array $lines  id, or order_item_id, and forms
 * @param mixed $posted the posted fields
 * @return array order item id => int[]
 */
function pg_return_pieces_posted(array $lines, $posted)
{
    $pieces = array();

    foreach ($lines as $line) {
        $id = (int) ($line['order_item_id'] ?? $line['id']);
        $pieces[$id] = array();

        for ($piece = 1; $piece <= (int) $line['forms']; $piece++) {
            if (!empty($posted['piece_' . $id . '_' . $piece])) {
                $pieces[$id][] = $piece;
            }
        }
    }

    return $pieces;
}

/**
 * The pieces a refused panel form sent, from its liveform.
 *
 * @param array    $line     id, forms
 * @param liveform $liveform
 * @return int[]
 */
function pg_return_pieces_kept(array $line, $liveform)
{
    $kept = array();

    for ($piece = 1; $piece <= (int) $line['forms']; $piece++) {
        if ($liveform->field_in_session('piece_' . (int) $line['id'] . '_' . $piece)) {
            $kept[] = $piece;
        }
    }

    return $kept;
}

/**
 * The lines of a return staff may still name the pieces of: until the money
 * went back or the return ended. A line whose pieces all come back has
 * nothing to choose.
 *
 * @param array $return pg_return_load()
 * @return array order item id => the line, for pg_return_pieces_form_html()
 */
function pg_return_pieces_choosable(array $return)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

    $lines = array();

    if (!pg_return_pieces_ready() || !in_array((string) $return['status'], pg_return_open_statuses(), true)) {
        return $lines;
    }

    foreach (pg_return_tickets_lines(pg_return_pieces_lines($return['items'], (int) $return['id']), (int) $return['id']) as $line) {
        if (count(pg_return_pieces_open($line)) > (int) $line['quantity']) {
            $lines[(int) $line['order_item_id']] = $line + array('id' => (int) $line['order_item_id'], 'returnable' => (int) $line['quantity']);
        }
    }

    return $lines;
}

/**
 * Writes the pieces staff ticked on a return's screen, under the order's
 * return lock, with its audit and activity lines. The status is compared
 * under the lock, as for every move from that screen.
 *
 * @param int    $return_id
 * @param mixed  $posted     the posted fields
 * @param string $status_was the status the page showed
 * @return string '' when saved, else why not
 */
function pg_return_pieces_save($return_id, $posted, $status_was)
{
    $order_id = (int) db_value("SELECT order_id FROM order_returns WHERE id = '" . (int) $return_id . "'");
    $lock = pg_return_lock_name($order_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return lang('Another return is being saved for this order. Try again in a moment.');
    }

    $return = pg_return_load($return_id);
    $lines = $return ? pg_return_pieces_choosable($return) : array();
    $error = (!$lines || !pg_return_status_seen($status_was, (string) $return['status']))
        ? lang('The return was changed in the meantime. Open it again.') : '';
    $before = array();
    $after = array();

    if ($error === '') {
        $sent = pg_return_pieces_posted($lines, $posted);
        $checked = pg_return_pieces_check(array('ok' => true, 'error' => '', 'lines' => array_map('intval', array_column($lines, 'quantity', 'id'))), $lines, $sent, false);
        $error = $checked['error'];

        foreach ($checked['pieces'] as $id => $pieces) {
            $was = pg_return_pieces_text($lines[$id]['pieces']);
            $now = pg_return_pieces_text($pieces);

            if ($was !== $now) {
                db_q("UPDATE order_return_items SET pieces = ? WHERE (return_id = ?) AND (order_item_id = ?)", array($now, (int) $return_id, $id));
                $before['pieces'][$id] = (string) $was;
                $after['pieces'][$id] = (string) $now;
            }
        }

        if ($after && (pg_return_touch_sql() !== '')) {
            db("UPDATE order_returns SET updated_at = UNIX_TIMESTAMP() WHERE id = '" . (int) $return_id . "'");
        }
    }

    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    if ($after) {
        $number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "'");
        $vars = array((int) $return_id, ($number !== '') ? $number : (string) $order_id);

        pg_audit('update', 'order_return', (int) $return_id, $before, $after, lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => $vars)));
        log_activity(lang(array('string' => 'The pieces that come back with return request {var:1} of order {var:2} were chosen.', 'vars' => $vars)));
    }

    return $error;
}
