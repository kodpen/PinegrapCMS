<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - makes through the external API (/erp/makes): goods used up and the
 * goods made from them, listed, read, saved and undone. The rules, the
 * books lock and the write are those of includes/erp/makes.php, which the
 * screens call too; this file turns their answers into the API's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * A 503 for a store that has not run the update that brings the makes.
 */
function erp_api_makes_ready()
{
    if (!erp_make_ready()) {
        api_fail(503, 'service_unavailable', lang('Makes are not ready yet: run the software update first.'));
    }
}

/**
 * One product of a make.
 *
 * @param array $item  of erp_make()'s out or in
 * @return array
 */
function erp_api_make_product_present($item)
{
    return array(
        'product_id' => (int) $item['product_id'],
        'name' => (string) $item['product_name'],
        'quantity' => (float) $item['quantity'],
        'unit_cost_exact' => (string) $item['unit_cost'],
        'cost_total' => api_money(pg_round_to_step((int) $item['cost_total'], erp_home_unit())),
    );
}

// What erp_api_make_product_present() returns.
function erp_api_make_product_schema()
{
    return array(
        'product_id' => 'integer',
        'name' => 'string',
        'quantity' => 'number',
        'unit_cost_exact' => 'string',
        'cost_total' => 'integer',
    );
}

/**
 * @param array $make  erp_make()
 * @return array
 */
function erp_api_make_present($make)
{
    return array(
        'id' => (int) $make['id'],
        'make_date' => erp_api_date($make['make_date']),
        'status' => (string) $make['status'],
        'share_by' => (string) $make['share_by'],
        'note' => (string) $make['note'],
        'cancel_reason' => (string) $make['cancel_reason'],
        'currency' => (string) $make['currency'],
        'cost_total' => api_money(pg_round_to_step((int) $make['cost_total'], erp_home_unit())),
        'used' => array_map('erp_api_make_product_present', $make['out']),
        'made' => array_map('erp_api_make_product_present', $make['in']),
        'created_at' => api_time($make['created_at']),
        'cancelled_at' => api_time($make['cancelled_at']),
    );
}

// What erp_api_make_present() returns, declared for the OpenAPI document.
function erp_api_make_schema()
{
    return array(
        'id' => 'integer',
        'make_date' => 'date?',
        'status' => 'string',
        'share_by' => 'string',
        'note' => 'string',
        'cancel_reason' => 'string',
        'currency' => 'string',
        'cost_total' => 'integer',
        'used' => 'ErpMakeProduct[]',
        'made' => 'ErpMakeProduct[]',
        'created_at' => 'datetime?',
        'cancelled_at' => 'datetime?',
    );
}

function erp_api_makes_list($params)
{
    erp_api_makes_ready();

    $where = array();

    if (isset($params['status'])) {
        $where[] = "m.status = '" . escape($params['status']) . "'";
    }

    if (isset($params['product_id'])) {
        $where[] = "m.id IN (SELECT i.make_id FROM erp_make_items i WHERE i.product_id = '" . (int) $params['product_id'] . "')";
    }

    if (isset($params['from'])) {
        $where[] = "m.make_date >= '" . escape(erp_api_day($params['from'])) . "'";
    }

    if (isset($params['to'])) {
        $where[] = "m.make_date <= '" . escape(erp_api_day($params['to'])) . "'";
    }

    $page = erp_api_page("SELECT m.* FROM erp_makes m", $where, '', 'm.id', $params, "FROM erp_makes m", api_list_descending($params));

    api_ok_list(array_map('erp_api_make_present', erp_makes_filled($page['rows'])), $page['limit'], $page['next_cursor'], $page['total']);
}

/**
 * A make, or a 404.
 *
 * @param int $id
 * @return array  erp_make()
 */
function erp_api_make_or_404($id)
{
    erp_api_makes_ready();

    $make = erp_make((int) $id);

    if ($make === null) {
        api_fail_not_found(lang('Make entry'));
    }

    return $make;
}

function erp_api_makes_get($params)
{
    api_ok(erp_api_make_present(erp_api_make_or_404($params['id'])));
}

/**
 * One side of a make as it was sent, in the shape erp_make_check() reads.
 *
 * @param mixed  $raw
 * @param string $side  'used' or 'made'
 * @return array  list of array(product_id, quantity)
 */
function erp_api_make_lines_in($raw, $side)
{
    $lines = array();

    foreach (array_values((array) $raw) as $index => $line) {
        $field = $side . '[' . $index . ']';

        if (!is_array($line) || (!empty($line) && (array_keys($line) === range(0, count($line) - 1)))) {
            api_fail_validation(lang('Each line must be an object.'), $field);
        }

        foreach (array_keys($line) as $key) {
            if (!in_array((string) $key, array('product_id', 'quantity'), true)) {
                $name = mb_substr((string) $key, 0, 60);
                api_fail_validation(lang(array('string' => 'A line does not take a field called {var:1}.', 'vars' => $name)), $field . '.' . $name);
            }
        }

        $product_id = $line['product_id'] ?? null;

        if (!(is_int($product_id) || is_string($product_id)) || !preg_match('/^[1-9]\d{0,9}$/D', (string) $product_id)) {
            api_fail_validation(lang(array('string' => '{var:1} must be a whole number.', 'vars' => $field . '.product_id')), $field . '.product_id');
        }

        $quantity = erp_api_line_number($line['quantity'] ?? null);

        // Kept to four decimals, so what rounds to nothing is nothing.
        if (($quantity === null) || (round($quantity, 4) <= 0)) {
            api_fail_validation(lang(array('string' => '{var:1} must be a number greater than zero.', 'vars' => $field . '.quantity')), $field . '.quantity');
        }

        $lines[] = array('product_id' => (int) $product_id, 'quantity' => $quantity);
    }

    return $lines;
}

/**
 * The parameter a refusal of erp_make_check() is about. Pure.
 *
 * @param array $refused  field, product_id
 * @param array $input    erp_make_check()'s input
 * @return string  such as make_date or used[1]
 */
function erp_api_make_refused_field(array $refused, array $input)
{
    $field = (string) $refused['field'];
    $side = array('out' => 'used', 'in' => 'made')[$field] ?? '';

    if ($side === '') {
        return $field;
    }

    $index = ((int) $refused['product_id'] > 0) ? array_search((int) $refused['product_id'], array_column($input[$field], 'product_id'), true) : false;

    return ($index === false) ? $side : $side . '[' . $index . ']';
}

/**
 * Answer a make that is refused, before or while it is saved.
 *
 * @param array $refused  error, field, product_id
 * @param array $input
 */
function erp_api_make_refuse(array $refused, array $input)
{
    if ((string) $refused['error'] === erp_make_busy_text()) {
        api_fail(409, 'make_busy', (string) $refused['error']);
    }

    // A write that failed is about none of the parameters.
    if ((string) $refused['field'] === '') {
        api_fail_server((string) $refused['error']);
    }

    $date = ((string) $input['make_date'] !== '') ? (string) $input['make_date'] : date('Y-m-d');

    if (($refused['field'] === 'make_date') && ((string) $refused['error'] === erp_lock_refusal($date))) {
        api_fail(422, 'period_locked', (string) $refused['error'], 'make_date');
    }

    api_fail_validation((string) $refused['error'], erp_api_make_refused_field($refused, $input));
}

function erp_api_makes_create($params)
{
    erp_api_makes_ready();

    $input = array(
        'make_date' => isset($params['make_date']) ? erp_api_day($params['make_date']) : '',
        'share_by' => (string) ($params['share_by'] ?? ''),
        'note' => (string) ($params['note'] ?? ''),
        'out' => erp_api_make_lines_in($params['used'], 'used'),
        'in' => erp_api_make_lines_in($params['made'], 'made'),
    );
    $checked = erp_make_check($input);

    if ($checked['error'] !== '') {
        erp_api_make_refuse($checked, $input);
    }

    api_dry_run_stop('created', 'erp_make', array(
        'make_date' => $checked['make']['make_date'],
        'share_by' => $checked['make']['share_by'],
        'cost_total' => api_money(pg_round_to_step((int) $checked['make']['cost_total'], erp_home_unit())),
        'currency' => erp_base_currency(),
        'uncosted' => $checked['make']['uncosted'],
    ));

    $saved = erp_make_save($input, erp_api_owner()['id']);

    if (!$saved['success']) {
        erp_api_make_refuse($saved, $input);
    }

    erp_api_log(lang(array('string' => 'ERP make #{var:1} was saved through the API.', 'vars' => (int) $saved['id'])));

    api_ok(erp_api_make_present(erp_make($saved['id'])), 201);
}

function erp_api_makes_cancel($params)
{
    $make = erp_api_make_or_404($params['id']);
    $reason = (string) $params['reason'];
    $refuse = function ($error, $make) use ($reason) {
        if ($error === erp_make_busy_text()) {
            api_fail(409, 'make_busy', $error);
        }
        if ((string) $make['status'] === 'cancelled') {
            api_fail(409, 'make_cancelled', $error);
        }
        if ($error === erp_lock_refusal((string) $make['make_date'])) {
            api_fail(422, 'period_locked', $error, 'id');
        }
        if (trim($reason) === '') {
            api_fail_validation($error, 'reason');
        }

        api_fail_server($error);
    };

    if (($refusal = erp_make_undo_refusal($make, $reason)) !== '') {
        $refuse($refusal, $make);
    }

    api_dry_run_stop('cancelled', 'erp_make', array('id' => $make['id']));

    $undone = erp_make_undo($make['id'], $reason, erp_api_owner()['id']);

    if (!$undone['success']) {
        $refuse((string) $undone['error'], erp_make($make['id']));
    }

    erp_api_log(lang(array('string' => 'ERP make #{var:1} was undone through the API.', 'vars' => (int) $make['id'])));

    api_ok(erp_api_make_present(erp_make($make['id'])));
}
