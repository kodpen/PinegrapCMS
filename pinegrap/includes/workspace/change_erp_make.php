<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a make of the ERP (includes/erp/makes.php) entered or undone on
 * an assistant's proposal: the goods used, the goods made from them, and the
 * undo of one that was entered wrong. The kind erp_make of
 * ws_change_types(). What a make may hold, the closed periods and the stock
 * it needs are decided by erp_make_check() and erp_make_undo_refusal(), and
 * it is written by erp_make_save() and erp_make_undo(), as on the ERP's own
 * screens.
 *
 * A make moves stock and cost and a saved one is never changed, so a person
 * is asked every time.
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
 * The ERP module, loaded for a make: a Workspace request has not loaded it.
 * Whether the tables are there is asked by its own functions.
 *
 * @return bool the module is there
 */
function ws_erp_make_load()
{
    if (!function_exists('erp_make_ready')) {
        if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
            return false;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    }

    return true;
}

/**
 * The kind as ws_change_types() holds it, none where the ERP is off or the
 * upgrade that made its tables was not taken. Every Workspace request asks
 * for it, so the table is probed and the ERP is left unloaded.
 *
 * @return array erp_make => the kind, or empty
 */
function ws_erp_make_kinds()
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !function_exists('waf_table_has_column') || !waf_table_has_column('erp_make_items', 'direction')) {
        return array();
    }

    // ERP_MAKE_MAX_LINES, which only the loaded ERP defines.
    $most = 200;

    return array('erp_make' => array(
        'label'      => lang('Make entry'),
        'area'       => 'accounting', 'hint' => 'goods made from goods',
        'words'      => array('üretim', 'imalat', 'make entry', 'manufactur'),
        'right'      => 'erp',
        'tag'        => '',
        'scope'      => 'erp:read',
        'table'      => 'erp_makes',
        'actions'    => array('create', 'update'),
        'required'   => array('used', 'made'),
        'names'      => array(),
        'fields'     => array(
            // An undo is the only update, as on the make's screen.
            'status'        => array('enum', array('cancelled'), lang('Status'), 'status'),
            'cancel_reason' => array('text', 255, lang('Reason'), 'cancel_reason'),
        ),
        'create'     => array(
            'used'      => array('lines', array($most, 40), lang('What went in'), '', 'each'),
            'made'      => array('lines', array($most, 40), lang('What came out'), '', 'each'),
            'make_date' => array('date', 0, lang('Date'), ''),
            'share_by'  => array('enum', array('weight', 'quantity'), lang('Cost shared by'), ''),
            'note'      => array('text', 255, lang('Note'), ''),
        ),
        'tier3'      => array('status', 'cancel_reason'),
        'ask_always' => true,
        'guide'      => 'Goods used up and the goods made from them: the first leave the stock, the second enter it and take their cost. A new one needs used and made, each a list of "product_id x quantity" (e.g. "88 x 3", "88 x 1.5"), a product once in all; optional make_date (today when left out, never later), share_by (what several made products share the cost by; weight when all have one, else quantity) and note. A saved one is never changed: update only undoes it (status cancelled with cancel_reason), then propose it again. Find the id with read_module (kind makes)',
    ));
}

/**
 * A side of a make as the model gives it ("88 x 1.5", "88:3", "88" for one)
 * in the shape erp_make_check() reads. A line that is no product and quantity
 * is kept as one it refuses. Pure.
 *
 * @param mixed $lines list of strings, as ws_change_value() made them
 * @return array list of product_id, quantity
 */
function ws_erp_make_lines($lines)
{
    $out = array();

    foreach ((array) $lines as $line) {
        $fits = preg_match('/^\s*#?(\d+)\s*(?:[x×*:]\s*(\d+(?:[.,]\d+)?))?\s*$/iu', (string) $line, $match);

        $out[] = array(
            'product_id' => $fits ? (int) $match[1] : 0,
            'quantity'   => $fits ? str_replace(',', '.', $match[2] ?? '1') : '?',
        );
    }

    return $out;
}

/**
 * The values of a new make as erp_make_check() and erp_make_save() take
 * them. Pure.
 *
 * @param array $values
 * @return array
 */
function ws_erp_make_input($values)
{
    return array(
        'make_date' => (string) ($values['make_date'] ?? ''),
        'share_by'  => (string) ($values['share_by'] ?? ''),
        'note'      => (string) ($values['note'] ?? ''),
        'out'       => ws_erp_make_lines($values['used'] ?? array()),
        'in'        => ws_erp_make_lines($values['made'] ?? array()),
    );
}

/**
 * Whether a make may be entered or undone now.
 *
 * @param string     $action create | update
 * @param array|null $record an erp_makes row
 * @param array      $values
 * @return string why not, or ''
 */
function ws_erp_make_refusal($action, $record, $values)
{
    if (!ws_erp_make_load()) {
        return lang('Invalid request.');
    }

    $allowed = array('create' => array('used', 'made', 'make_date', 'share_by', 'note'), 'update' => array('status', 'cancel_reason'));

    if (!isset($allowed[$action])) {
        return lang('Invalid request.');
    }

    foreach (array_keys($values) as $name) {
        if (!in_array($name, $allowed[$action], true)) {
            return lang(array('string' => '{var:1} is not read by the action {var:2}.', 'vars' => array($name, $action)));
        }
    }

    if ($action === 'create') {
        return (string) erp_make_check(ws_erp_make_input($values))['error'];
    }

    // The status an undone make holds already is dropped from the change
    // before it comes here, so the record is asked first.
    $undone = is_array($record) && ((string) ($record['status'] ?? '') === 'cancelled');

    if (!$undone && ((string) ($values['status'] ?? '') !== 'cancelled')) {
        return lang('A saved make is not changed: undo it, then enter it again.');
    }

    return erp_make_undo_refusal(is_array($record) ? $record : null, (string) ($values['cancel_reason'] ?? ''));
}

/**
 * What the press does, for the card of one still waiting. '' once it would be
 * refused, as the press says why.
 *
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string
 */
function ws_erp_make_warning($action, $record, $values)
{
    if (!ws_erp_make_load() || (ws_erp_make_refusal($action, $record, $values) !== '')) {
        return '';
    }

    return ($action === 'create')
        ? ws_erp_make_create_warning((array) (erp_make_check(ws_erp_make_input($values))['make']['uncosted'] ?? array()))
        : lang('What went in comes back into the stock at the cost it left with, and what came out leaves the stock, dated today. Goods sold since keep the cost they took, and their count does not go below 0.');
}

/**
 * What the press of a new make does, after the products it uses that have no
 * cost, which the form of a new make names too. Pure but for lang().
 *
 * @param string[] $uncosted of erp_make_check()
 * @return string
 */
function ws_erp_make_create_warning(array $uncosted)
{
    $text = lang('What went in leaves the stock and what came out enters it with its cost. A saved make is not changed: undo it, then enter it again.');

    if (!$uncosted) {
        return $text;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/make_screen.php');

    return lang(array('string' => 'No cost is known for {var:1}: it counts as 0 here.', 'vars' => erp_make_names($uncosted, 5))) . ' ' . $text;
}

/**
 * The two sides as a card shows them, each product by its name with its
 * number and quantity, and the status in the words of the make's screen;
 * null for any other field.
 *
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_erp_make_show($name, $value)
{
    if ($name === 'status') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');

        return ws_change_stored_words('erp_make')[(string) $value] ?? null;
    }

    if (!in_array($name, array('used', 'made'), true)) {
        return null;
    }

    $lines = ws_erp_make_lines($value);
    $ids = array_filter(array_unique(array_column($lines, 'product_id')));
    $products = (empty($ids) || !ws_erp_make_load()) ? array() : erp_make_products($ids);

    return ws_erp_make_lines_text($lines, is_array($products) ? $products : array());
}

/**
 * @param array $lines    ws_erp_make_lines()
 * @param array $products id => name (erp_make_products())
 * @return string
 */
function ws_erp_make_lines_text($lines, $products)
{
    $out = array();

    foreach ($lines as $line) {
        $name = (string) ($products[$line['product_id']]['name'] ?? '');
        $out[] = (($name !== '') ? $name : lang('Deleted product')) . ' (#' . (int) $line['product_id'] . ') × '
            . ((is_numeric($line['quantity']) && function_exists('erp_quantity_text')) ? erp_quantity_text((float) $line['quantity']) : $line['quantity']);
    }

    return empty($out) ? lang('(empty)') : implode(', ', $out);
}

/**
 * Enters or undoes the make as the person who applies the change.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return array ok, error, id, notice (the units the stock did not hold),
 *               told (the orders that waited), kinds (change_said.php)
 */
function ws_change_write_erp_make($viewer, $action, $record, $values)
{
    $id = is_array($record) ? (int) $record['id'] : 0;

    if (!ws_erp_make_load()) {
        return array('ok' => false, 'error' => lang('Invalid request.'), 'id' => $id);
    }

    $refusal = ws_erp_make_refusal($action, $record, (array) $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => $id);
    }

    $done = ($action === 'create')
        ? erp_make_save(ws_erp_make_input($values), (int) $viewer['id'])
        : erp_make_undo($id, (string) $values['cancel_reason'], (int) $viewer['id']);

    if (!$done['success']) {
        return array('ok' => false, 'error' => (string) $done['error'], 'id' => $id);
    }

    $id = ($action === 'create') ? (int) $done['id'] : $id;

    ws_change_log(lang(array(
        'string' => ($action === 'create') ? '{var:1} was saved in the Workspace.' : '{var:1} was undone in the Workspace.',
        'vars'   => erp_make_number($id),
    )));

    $place = pg_stock_has_locations() ? (string) pg_stock_location_name(pg_stock_default_location()) : '';

    $short = ws_erp_make_plain(erp_stock_shortage_texts((array) $done['short'], $place, 'erp_stock_counts.php', ($action === 'create') ? 'make_saved' : 'make_undone'));
    $told = ws_change_said_told(array(array(array('order' => 0, 'product' => 0), erp_stock_waiting_notices())));

    return array('ok' => true, 'error' => '', 'id' => $id, 'notice' => implode("\n", $short), 'told' => $told['told'],
        'kinds' => $told['kinds'] + ws_change_said_kinds($short, array('erp_make' => $id, 'product' => 0)));
}

/**
 * What the make's screen says after a save or an undo, as plain text. Pure.
 *
 * @param string[] $texts HTML
 * @return string[]
 */
function ws_erp_make_plain(array $texts)
{
    return array_values(array_map(function ($text) {
        return trim(html_entity_decode(strip_tags((string) $text), ENT_QUOTES, 'UTF-8'));
    }, $texts));
}
