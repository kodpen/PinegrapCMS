<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - an account's own prices through the external API, and so as MCP
 * tools: the discount it has on everything (discount_rate of the account),
 * and the products it buys at a price or a discount of their own.
 *
 * The rows, the readers and the save are the Account prices screen's
 * (includes/erp/price_lists.php). Money is in minor units of the store
 * currency and in the catalogue's price basis, whatever currency the account
 * is kept in.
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

if (!defined('PG_ERP_ENTRY')) {
    define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php');

/**
 * A rate from a request as the text erp_account_discount_rate_parse() reads:
 * a number is written with a point and the three places a rate is kept to, a
 * text goes as it came, and anything else is a text it refuses. Pure.
 *
 * @param mixed $value
 * @return string
 */
function erp_api_rate_text($value)
{
    if (is_int($value) || is_float($value)) {
        return number_format((float) $value, 3, '.', '');
    }

    return is_string($value) ? $value : 'x';
}

/**
 * The account's discount a caller sent, read by the panel's reader.
 *
 * @param mixed $value
 * @return string  as erp_account_discount_save() takes it
 */
function erp_api_account_discount_rate($value)
{
    if (!erp_price_lists_ready()) {
        api_fail_validation(lang('Account prices come with the software update; run the update to use them.'), 'discount_rate');
    }

    $text = erp_api_rate_text($value);

    if (erp_account_discount_rate_parse($text) === null) {
        api_fail_validation(lang('A discount runs from 0 to 100.'), 'discount_rate');
    }

    return $text;
}

/**
 * One row of an account's price list. Pure.
 *
 * @param array  $row          erp_account_price_rows_select()
 * @param mixed  $account_rate the account's discount on everything else
 * @param string $currency     the store's
 * @return array
 */
function erp_api_account_price_present($row, $account_rate, $currency)
{
    $exact = erp_price_exact($row, 'price');

    return array(
        'product_id' => (int) $row['product_id'],
        'sku' => (string) $row['product_sku'],
        'name' => (string) $row['product_name'],
        'enabled' => ((int) $row['enabled'] === 1),
        'currency' => (string) $currency,
        'list_price' => api_money($row['list_price']),
        'price' => ($exact !== '0') ? api_money($row['price']) : null,
        'price_exact' => ($exact !== '0') ? $exact : null,
        'discount_rate' => (float) $row['discount_rate'],
        'net_price' => api_money(erp_account_price_net($row, $account_rate, pg_currency_minor_step($currency))),
        'updated_at' => api_time($row['updated_at']),
    );
}

// What erp_api_account_price_present() returns.
function erp_api_account_price_schema()
{
    return array(
        'product_id' => 'integer',
        'sku' => 'string',
        'name' => 'string',
        'enabled' => 'boolean',
        'currency' => 'string',
        'list_price' => 'integer',
        'price' => 'integer?',
        'price_exact' => 'string?',
        'discount_rate' => 'number',
        'net_price' => 'integer',
        'updated_at' => 'datetime?',
    );
}

/**
 * The account a price route names. A write is refused for one that never
 * buys at its own rows (erp_account_price_list_refusal()).
 *
 * @param int  $account_id
 * @param bool $writes
 * @return array  Row from erp_account()
 */
function erp_api_account_prices_account($account_id, $writes)
{
    $account = erp_account((int) $account_id);

    if (!is_array($account)) {
        api_fail_not_found(lang('Account'));
    }

    if (!erp_price_lists_ready()) {
        api_fail_validation(lang('Account prices come with the software update; run the update to use them.'), 'id');
    }

    $refusal = $writes ? erp_account_price_list_refusal($account) : '';

    if ($refusal !== '') {
        api_fail_validation($refusal, 'id');
    }

    return $account;
}

function erp_api_account_prices_list($params)
{
    $account = erp_api_account_prices_account($params['id'], false);
    $where = array("e.account_id = '" . (int) $account['id'] . "'");

    if (isset($params['product_id'])) {
        $where[] = "e.product_id = '" . (int) $params['product_id'] . "'";
    }

    $page = erp_api_page(erp_account_price_rows_select(), $where, '', 'e.product_id', $params,
        "FROM erp_account_prices e INNER JOIN products p ON p.id = e.product_id");
    $currency = erp_base_currency();
    $out = array();

    foreach ($page['rows'] as $row) {
        $out[] = erp_api_account_price_present($row, $account['discount_rate'], $currency);
    }

    api_ok_list($out, $page['limit'], $page['next_cursor'], $page['total']);
}

/**
 * The items of a call that sets prices, read before the database is asked.
 * Pure but for lang().
 *
 * @param array $items  the body's prices
 * @return array ['values' => product id => terms as erp_account_prices_save()
 *               takes them, 'fields' => product id => the item's product_id
 *               field, 'alone' => product id => hundredths of a price sent
 *               without price_exact, 'error' => string, 'field' => the field
 *               refused]
 */
function erp_api_account_prices_read(array $items)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/line_price_sent.php');

    $values = array();
    $fields = array();
    $alone = array();
    $refuse = function ($error, $field) {
        return array('values' => array(), 'fields' => array(), 'alone' => array(), 'error' => $error, 'field' => $field);
    };

    foreach (array_values($items) as $index => $item) {
        $at = 'prices[' . $index . ']';

        if (!is_array($item) || (!empty($item) && (array_keys($item) === range(0, count($item) - 1)))) {
            return $refuse(lang('Each item must be an object.'), $at);
        }

        foreach (array_keys($item) as $key) {
            if (!in_array((string) $key, array('product_id', 'price', 'price_exact', 'discount_rate'), true)) {
                $key = mb_substr((string) $key, 0, 60);

                return $refuse(lang(array('string' => 'An item does not take a field called {var:1}.', 'vars' => $key)), $at . '.' . $key);
            }
        }

        foreach (array('product_id' => array(1, 4294967295), 'price' => array(0, 2147483647)) as $name => $bounds) {
            $raw = $item[$name] ?? null;

            if (($raw === null) && ($name === 'price')) {
                continue;
            }

            if (!(is_int($raw) || is_string($raw)) || (preg_match('/^\d{1,10}$/D', (string) $raw) !== 1) || ((int) $raw < $bounds[0]) || ((int) $raw > $bounds[1])) {
                return $refuse(lang(array('string' => '{var:1} must be a whole number from {var:2} to {var:3}.', 'vars' => array($at . '.' . $name, $bounds[0], $bounds[1]))), $at . '.' . $name);
            }
        }

        $rate = isset($item['discount_rate']) ? erp_account_discount_rate_parse(erp_api_rate_text($item['discount_rate'])) : 0.0;

        if ($rate === null) {
            return $refuse(lang('A discount runs from 0 to 100.'), $at . '.discount_rate');
        }

        // Neither is a product with a discount alone.
        $price = erp_line_price_sent((isset($item['price']) || isset($item['price_exact'])) ? $item : array('price' => 0), $at, 'price');

        if ($price['error'] !== '') {
            return $refuse($price['error'], $price['field']);
        }

        $pair = erp_price_pair($price['price']);

        if (($price['price'][0] === '-') || ((float) $pair['price'] > 2147483647)) {
            return $refuse(lang(array('string' => '{var:1} must be between {var:2} and {var:3}.', 'vars' => array($at . '.price_exact', 0, '21474836.47'))), $at . '.price_exact');
        }

        $terms = erp_account_price_terms_text((int) $pair['price'], round($rate, 3), $pair['fine']);

        if (($terms['price'] === '') && ($terms['discount'] === '')) {
            return $refuse(lang('Give the product a price or a discount.'), $at);
        }

        $product_id = (int) $item['product_id'];

        if (isset($values[$product_id])) {
            return $refuse(lang('The same product is named twice.'), $at . '.product_id');
        }

        $values[$product_id] = $terms;

        if ($price['alone'] && ($pair['price'] > 0)) {
            $alone[$product_id] = (int) $pair['price'];
        }

        $fields[$product_id] = $at . '.product_id';
    }

    if (empty($values)) {
        return $refuse(lang(array('string' => '{var:1} is required.', 'vars' => 'prices')), 'prices');
    }

    return array('values' => $values, 'fields' => $fields, 'alone' => $alone, 'error' => '', 'field' => '');
}

/**
 * The terms a call sets, with the exact price kept where price came alone and
 * says the rounded price the account already has, as a document's line keeps
 * its own (erp_line_prices_keep()). Pure.
 *
 * @param array $read  erp_api_account_prices_read()
 * @param array $rows  The account's rows: product_id, price, price_fine
 * @return array  product id => terms
 */
function erp_api_account_prices_keep(array $read, array $rows)
{
    $values = $read['values'];

    foreach ($rows as $row) {
        $product_id = (int) $row['product_id'];
        $fine = erp_price_fine_of($row, 'price');

        if (!empty($fine) && (($read['alone'][$product_id] ?? 0) === (int) $row['price'])) {
            $values[$product_id]['price'] = erp_account_price_terms_text((int) $row['price'], 0, $fine['price_fine'])['price'];
        }
    }

    return $values;
}

/**
 * The line in the log of a price list changed through the API: the sentence
 * an account's change is logged under, with the number of products, so that
 * the privacy erase finds the account's title in it
 * (erp_audit_numbered_account_sentence_keys()).
 *
 * @param array $account
 * @param int   $changed  products
 */
function erp_api_account_prices_log($account, $changed)
{
    if ((int) $changed <= 0) {
        return;
    }

    erp_api_log(lang(array(
        'string' => 'ERP account #{var:1} ({var:2}) was changed through the API: {var:3}.',
        'vars' => array((int) $account['id'], (string) $account['title'], 'prices (' . (int) $changed . ')'),
    )));
}

function erp_api_account_prices_set($params)
{
    $account = erp_api_account_prices_account($params['id'], true);
    $read = erp_api_account_prices_read((array) $params['prices']);

    if ($read['error'] !== '') {
        api_fail_validation($read['error'], $read['field']);
    }

    $ids = array_keys($read['values']);

    // A product in the catalogue's Recycle Bin is answered as a missing one.
    $known = array_flip(array_map('intval', (array) db_values("SELECT id FROM products WHERE id IN (" . implode(',', $ids) . ")" . pg_catalog_bin_live_sql('products'))));

    foreach ($read['fields'] as $product_id => $field) {
        if (!isset($known[$product_id])) {
            api_fail_validation(lang('That product could not be found.'), $field);
        }
    }

    api_dry_run_stop('changed', 'erp_account_price', array('id' => (int) $account['id'], 'products' => count($ids)));

    $rows = empty($read['alone']) ? array() : (array) db_items(erp_account_price_rows_select() . "
        WHERE e.account_id = '" . (int) $account['id'] . "' AND e.product_id IN (" . implode(',', array_keys($read['alone'])) . ")");
    $saved = erp_account_prices_save((int) $account['id'], erp_api_account_prices_keep($read, $rows), erp_api_owner()['id']);

    if (!$saved['success']) {
        api_fail_validation((string) $saved['error'], 'prices');
    }

    erp_api_account_prices_log($account, $saved['changed']);

    $currency = erp_base_currency();
    $prices = array();

    foreach ((array) db_items(erp_account_price_rows_select() . "
        WHERE e.account_id = '" . (int) $account['id'] . "' AND e.product_id IN (" . implode(',', $ids) . ")
        ORDER BY e.product_id ASC") as $row) {
        $prices[] = erp_api_account_price_present($row, $account['discount_rate'], $currency);
    }

    api_ok(array('changed' => (int) $saved['changed'], 'prices' => $prices));
}

function erp_api_account_prices_remove($params)
{
    $account = erp_api_account_prices_account($params['id'], true);
    $ids = array();

    foreach (array_values((array) $params['product_ids']) as $index => $raw) {
        if (!(is_int($raw) || is_string($raw)) || (preg_match('/^\d{1,10}$/D', (string) $raw) !== 1) || ((int) $raw < 1) || ((int) $raw > 4294967295)) {
            $field = 'product_ids[' . $index . ']';
            api_fail_validation(lang(array('string' => '{var:1} must be a whole number from {var:2} to {var:3}.', 'vars' => array($field, 1, 4294967295))), $field);
        }

        $ids[(int) $raw] = (int) $raw;
    }

    if (empty($ids)) {
        api_fail_validation(lang(array('string' => '{var:1} is required.', 'vars' => 'product_ids')), 'product_ids');
    }

    // Asked of the rows alone: a product deleted since leaves its row behind,
    // and that one can be taken off too.
    $listed = array_map('intval', (array) db_values("SELECT product_id FROM erp_account_prices
        WHERE account_id = '" . (int) $account['id'] . "' AND product_id IN (" . implode(',', $ids) . ")"));
    $not_listed = array_values(array_diff($ids, $listed));

    api_dry_run_stop('removed', 'erp_account_price', array('id' => (int) $account['id'], 'products' => count($listed), 'not_listed' => $not_listed));

    // Left with neither a price nor a discount, a product leaves the list.
    $saved = erp_account_prices_save((int) $account['id'], array_fill_keys($listed, array('price' => '', 'discount' => '')), erp_api_owner()['id']);

    if (!$saved['success']) {
        api_fail_validation((string) $saved['error'], 'product_ids');
    }

    erp_api_account_prices_log($account, $saved['changed']);

    api_ok(array('removed' => (int) $saved['changed'], 'not_listed' => $not_listed));
}
