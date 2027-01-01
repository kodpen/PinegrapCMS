<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the currency of the amounts a proposed change sets. A change
 * takes an amount in the currency its record keeps it in, mostly the shop's
 * own. A person may name it in another one ("100 TL" in a shop in dollars):
 * the call says which (currency), the site converts it at its own rate and
 * the card writes both. Money that belongs to a document or a market with a
 * currency of its own (a refund, a payment, an invoice's lines) is never
 * converted: the call is refused with what to ask.
 *
 * The assistant's word is held against the person's: a figure the person
 * wrote in one currency is refused in another, and an amount whose currency
 * was not said is, when the person named one that is not the record's. So is
 * an amount that is a hundredth of the sum they wrote: 400 for "400 TL".
 *
 * A shop with one currency meets the last alone. Loaded with require_once where
 * a change is proposed or its card is drawn.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The currencies an assistant is told the rate of.
define('WS_CHANGE_CURRENCIES_TOLD', 12);

/**
 * The currencies of the shop, its own first. Read once a request.
 *
 * @return array code => name, symbol (text), rate (units for one of the base,
 *               '' where none is known)
 */
function ws_change_currencies()
{
    static $currencies = null;

    if ($currencies !== null) {
        return $currencies;
    }

    $currencies = array();

    if (!defined('ECOMMERCE') || !ECOMMERCE || !(db::$con instanceof mysqli)) {
        return $currencies;
    }

    $base = pg_shop_currency_code();

    foreach (($base === '') ? array() : (array) db_items("SELECT name, code, symbol, exchange_rate FROM currencies ORDER BY base DESC, id") as $row) {
        $code = pg_order_currency_code($row['code'] ?? '');

        if (($code === '') || isset($currencies[$code])) {
            continue;
        }

        $worth = ($code === $base) ? 1.0 : (float) pg_order_today_rate($code);
        $rate = ((float) $row['exchange_rate'] > 0) ? (float) $row['exchange_rate'] : (($worth > 0) ? 1 / $worth : 0.0);
        $currencies[$code] = array(
            'name'   => (string) $row['name'],
            'symbol' => trim(html_entity_decode((string) $row['symbol'], ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            'rate'   => ($code === $base) ? '1' : (($rate > 0) ? rtrim(rtrim(number_format($rate, 8, '.', ''), '0'), '.') : ''),
        );
    }

    $currencies = isset($currencies[$base]) ? array($base => $currencies[$base]) + $currencies : array();

    return $currencies;
}

/**
 * Whether the shop has more than one currency, so that an amount has to say
 * which it is in.
 *
 * @return bool
 */
function ws_change_currency_many()
{
    return count(ws_change_currencies()) > 1;
}

/* ---------------------------------------------------------------------------
   Where a change holds an amount
   --------------------------------------------------------------------------- */

/**
 * The sorts of value (ws_change_types()) that may hold an amount beside a
 * plain amount (money): the keys of their objects that do. A list of lines
 * holds one only where ws_change_currency_line_fields() names the field.
 * tests/workspace_change_currency_test.php fails for a sort that is neither
 * here nor known to hold none. Pure.
 *
 * @return array sort => what holds the amount
 */
function ws_change_currency_sorts()
{
    return array(
        'money'         => 'the value',
        'objects'       => 'amount of each',
        'variants'      => 'price and compare_at_price of each',
        'price_rules'   => 'amount of each option',
        'market_prices' => 'each value',
        'erp_lines'     => 'unit_price or unit_price_exact of each',
        'answers'       => 'a money cell of a table row',
        'task_fields'   => 'a money field of a board',
    );
}

/**
 * The fields of lines whose lines hold amounts: "from: rate". Pure.
 *
 * @return string[] kind.field
 */
function ws_change_currency_line_fields()
{
    return array('shipping_method.base_rates');
}

/**
 * Whether a field of a kind may hold an amount. Pure.
 *
 * @param string $type
 * @param string $name
 * @param array  $field ws_change_field()
 * @return bool
 */
function ws_change_currency_holds($type, $name, $field)
{
    switch ((string) ($field[0] ?? '')) {
        case 'lines':
            return in_array($type . '.' . $name, ws_change_currency_line_fields(), true);

        case 'objects':
            return (string) $type === 'offer';

        case 'answers':
            return ($type . '.' . $name) === 'table_row.cells';

        default:
            return isset(ws_change_currency_sorts()[(string) ($field[0] ?? '')]);
    }
}

/**
 * Whether a kind has a field that may hold an amount. Pure but for the
 * catalogue.
 *
 * @param string $type
 * @return bool
 */
function ws_change_currency_kind($type)
{
    $kind = ws_change_types()[(string) $type] ?? array();

    foreach ($kind as $part) {
        foreach (is_array($part) ? $part : array() as $name => $field) {
            if (is_string($name) && is_array($field) && isset($field[0]) && is_string($field[0]) && ws_change_currency_holds((string) $type, $name, $field)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The amounts of one value, each passed to $each as (hundredths, the key it
 * stands under in a list by key) and replaced by what that gives. A part
 * that is no amount is left to the check of the value. Pure.
 *
 * @param string   $type
 * @param string   $name
 * @param array    $field
 * @param mixed    $value as it was sent
 * @param callable $each
 * @return mixed the value
 */
function ws_change_currency_walk($type, $name, $field, $value, $each)
{
    if (!ws_change_currency_holds($type, $name, $field)) {
        return $value;
    }

    // One with a decimal mark is no hundredths: left for the check to refuse.
    $one = function ($amount, $key = '') use ($each) {
        return (is_numeric($amount) && !ws_change_money_decimal($amount) && ((float) $amount == round((float) $amount))) ? $each((int) round((float) $amount), (string) $key) : $amount;
    };
    $sort = (string) $field[0];

    if ($sort === 'money') {
        return $one($value);
    }

    if (is_string($value) && ($sort !== 'lines')) {
        $read = json_decode($value, true);
        $value = is_array($read) ? $read : $value;
    }

    if ($sort === 'lines') {
        $lines = is_array($value) ? $value : preg_split('/\r\n|\r|\n/', (string) $value);

        return array_map(function ($line) use ($one) {
            return (is_scalar($line) && preg_match('/^\s*(\d+)\s*:\s*(\d+)\s*$/', (string) $line, $tier)) ? $one($tier[1]) . ': ' . $one($tier[2]) : $line;
        }, $lines);
    }

    if (!is_array($value)) {
        return $value;
    }

    if (in_array($sort, array('market_prices', 'answers', 'task_fields'), true)) {
        foreach ($value as $key => $amount) {
            $value[$key] = is_scalar($amount) ? $one($amount, $key) : $amount;
        }

        return $value;
    }

    $keys = array('objects' => array('amount'), 'variants' => array('price', 'compare_at_price'), 'price_rules' => array(), 'erp_lines' => array('unit_price'))[$sort];

    foreach ($value as $index => $row) {
        foreach (is_array($row) ? $keys : array() as $key) {
            if (isset($row[$key])) {
                $value[$index][$key] = $one($row[$key]);
            }
        }

        // The price as text, "0.085": read, not replaced.
        if (is_array($row) && ($sort === 'erp_lines') && isset($row['unit_price_exact']) && is_numeric($row['unit_price_exact'])) {
            $each((int) round((float) $row['unit_price_exact'] * 100), '');
        }

        foreach ((is_array($row) && ($sort === 'price_rules')) ? (array) ($row['options'] ?? array()) : array() as $at => $option) {
            if (is_array($option) && isset($option['amount'])) {
                $value[$index]['options'][$at]['amount'] = $one($option['amount']);
            }
        }
    }

    return $value;
}

/**
 * The currency an amount of a change is kept in where that is not simply the
 * shop's: the order's of a refund, the document's of its lines and of a
 * payment, the market's of its price, the column's of a table or a board.
 *
 * @param string     $type
 * @param string     $action
 * @param string     $name
 * @param array      $field
 * @param array|null $record the record as it is, null for a new one
 * @param array      $fields what the change sets
 * @param string     $key    the market or the column
 * @return string|null a code, '' where it cannot be told; null for the shop's
 */
function ws_change_currency_own($type, $action, $name, $field, $record, $fields, $key = '')
{
    $record = (array) $record;
    $said = pg_order_currency_code(is_scalar($fields['currency'] ?? '') ? ($fields['currency'] ?? '') : '');

    if (($type === 'order') && ($name === 'amount')) {
        return $record ? (pg_order_amount_currency($record, pg_shop_currency_code()) ?: '') : '';
    }

    if ($type === 'return') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
        $order = ws_ai_store_return_order((int) ($record['id'] ?? 0));

        return is_array($order) ? pg_order_amount_currency($order, pg_shop_currency_code()) : '';
    }

    if (($type === 'erp_quote') || ($type === 'erp_invoice')) {
        $kept = pg_order_currency_code($record['currency'] ?? '');

        // A payment is in the invoice's currency whatever the call says; a
        // document's lines are in the one it is written in.
        if ($action === 'payment') {
            return ($kept !== '') ? $kept : $said;
        }

        return ($said !== '') ? $said : (($kept !== '') ? $kept : pg_shop_currency_code());
    }

    if ((string) $field[0] === 'market_prices') {
        $code = db_value("SELECT currency_code FROM markets WHERE id = '" . (int) $key . "'");

        return pg_order_currency_code($code) ?: pg_shop_currency_code();
    }

    if ((string) $field[0] === 'answers') {
        $table_id = (int) ($fields['table_id'] ?? ($record['table_id'] ?? 0));
        $columns = ($table_id > 0) ? ws_wtable_columns($table_id) : array();

        return ws_change_currency_column(ws_ai_wk_cells_by_id($columns, array($key => 0))['cells'], $columns);
    }

    if ((string) $field[0] === 'task_fields') {
        $channel_id = (int) ($record['channel_id'] ?? (((array) ($fields['channel_id'] ?? array()))[0] ?? 0));
        $columns = ($channel_id > 0) ? ws_task_fields($channel_id) : array();

        foreach ($columns as $id => $column) {
            if (((string) $key === (string) $id) || (mb_strtolower(trim((string) $column['name'])) === mb_strtolower(trim((string) $key)))) {
                return ws_change_currency_column(array($id => 0), $columns);
            }
        }

        return '';
    }

    return null;
}

/**
 * The currency a money column names, '' for any other column and for one
 * that names none. Pure.
 *
 * @param array $cells   the column's id => anything
 * @param array $columns column id => type, options
 * @return string
 */
function ws_change_currency_column($cells, $columns)
{
    $column = $columns[(string) key((array) $cells)] ?? array();

    return ((string) ($column['type'] ?? '') === 'money') ? pg_order_currency_code($column['options']['currency'] ?? '') : '';
}

/* ---------------------------------------------------------------------------
   What the call says: converted, or refused with what to ask
   --------------------------------------------------------------------------- */

/**
 * The currency a call names for each field: one code for all of them, or an
 * object of field => code. A name that is no code stays as it is, to be
 * refused by it. Pure.
 *
 * @param mixed    $sent
 * @param string[] $names the fields the call sets, by their keys
 * @param string   $type
 * @return array field => code
 */
function ws_change_currency_said($sent, $names, $type = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    if (is_string($sent) && (substr(ltrim($sent), 0, 1) === '{')) {
        $sent = json_decode($sent, true);
    }

    $out = array();

    foreach (is_array($sent) ? ws_change_fields_keyed($type, $sent) : array_fill_keys($names, $sent) as $name => $code) {
        if (is_scalar($code) && (trim((string) $code) !== '') && in_array((string) $name, array_map('strval', $names), true)) {
            // "TL" and "₺" for TRY, as people write it.
            $code = trim((string) $code);
            $out[(string) $name] = pg_order_currency_code($code) ?: (ws_change_currency_spoken()[mb_strtolower($code)][0] ?? strtoupper($code));
        }
    }

    return $out;
}

/**
 * An amount in another currency as hundredths of the shop's own, at the
 * site's rate and to the shop currency's smallest unit; null without a rate.
 *
 * @param int    $minor
 * @param string $code
 * @return int|null
 */
function ws_change_currency_in_base($minor, $code)
{
    $rate = (float) (ws_change_currencies()[$code]['rate'] ?? 0);

    return ($rate > 0) ? (int) pg_round_to_step((int) round($minor / $rate), pg_shop_money_step()) : null;
}

/**
 * An amount in the shop's own currency, or why it cannot be converted: no
 * rate, or so small that it would become free.
 *
 * @param int    $minor
 * @param string $code
 * @return array error, minor
 */
function ws_change_currency_to_base($minor, $code)
{
    $to = ws_change_currency_in_base($minor, $code);
    $error = '';

    if ($to === null) {
        $error = lang(array('string' => 'The site has no exchange rate for {var:1}. Ask the person for the amount in {var:2}.', 'vars' => array($code, pg_shop_currency_code())));
    } elseif (($to === 0) && ((int) $minor !== 0)) {
        $error = lang(array('string' => '{var:1} is less than the smallest amount in {var:2}.', 'vars' => array(ws_change_currency_text($minor, $code), pg_shop_currency_code())));
    }

    return array('error' => $error, 'minor' => (int) $to);
}

/**
 * An amount as text in a currency of the shop.
 *
 * @param int    $minor
 * @param string $code
 * @return string
 */
function ws_change_currency_text($minor, $code)
{
    return ($code === pg_shop_currency_code()) ? ws_money_out((int) $minor) : ws_order_money_out(array('charged_currency' => $code), (int) $minor);
}

/**
 * The fields of a change with every amount in the currency its record keeps
 * it in. What was converted is told by field, for the card.
 *
 * @param string     $type
 * @param string     $action
 * @param array|null $record
 * @param array      $fields key => value, as sent
 * @param mixed      $sent   the call's currency (ws_change_currency_said())
 * @return array error, fields, named (field => code, rate, amounts: pairs of
 *               the hundredths named and those set)
 */
function ws_change_currency_apply($type, $action, $record, $fields, $sent)
{
    $out = array('error' => '', 'fields' => $fields, 'named' => array());

    if (empty($sent)) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    $base = pg_shop_currency_code();
    $kind = ws_change_types()[(string) $type] ?? null;

    foreach ($kind ? ws_change_currency_said($sent, array_keys((array) $fields), $type) : array() as $name => $code) {
        $field = ws_change_fields_for($kind, $action)[$name] ?? null;

        if (($field === null) || !ws_change_currency_holds($type, $name, $field)) {
            continue;
        }

        $amounts = array();
        $error = '';
        $value = ws_change_currency_walk($type, $name, $field, $fields[$name], function ($minor, $key) use ($type, $action, $name, $field, $record, $fields, $code, $base, &$amounts, &$error, &$out) {
            $own = ws_change_currency_own($type, $action, $name, $field, $record, $fields, $key);

            // A payment on an invoice its chain writes is held against that
            // invoice's currency by its own check.
            if (($own === '') && ($action === 'payment')) {
                $out['fields']['currency'] = $code;
            }

            if (($error !== '') || (($own === '') && !in_array($type, array('order', 'return'), true)) || ($code === (($own === null) ? $base : $own))) {
                return $minor;
            }

            if ($own !== null) {
                $own = ($own === '') ? lang('the currency of the order') : $own;
                $error = lang(array('string' => 'This amount is kept in {var:1} and is not converted from {var:2}. Ask the person how much it is in {var:1}.', 'vars' => array($own, $code)));

                return $minor;
            }

            $made = ws_change_currency_to_base($minor, $code);
            $error = $made['error'];

            if ($error !== '') {
                return $minor;
            }

            $amounts[] = array($minor, $made['minor']);

            return $made['minor'];
        });

        if ($error !== '') {
            $out['error'] = ws_change_field_called($type, $name) . ': ' . $error;

            return $out;
        }

        if ($amounts) {
            $out['fields'][$name] = $value;
            $out['named'][$name] = array('code' => $code, 'rate' => (string) ws_change_currencies()[$code]['rate'], 'amounts' => $amounts);
        }
    }

    return $out;
}

/**
 * A bulk change with its amounts in the shop's currency: the value set or
 * added, one for each record, or those of new records.
 *
 * @param array $bulk ws_bulk_input()'s, its fields by their keys
 * @return array error, bulk, named (a list, ws_change_currency_apply())
 */
function ws_change_currency_bulk($bulk)
{
    $out = array('error' => '', 'bulk' => $bulk, 'named' => array());
    $type = (string) ($bulk['type'] ?? '');

    if (empty($bulk['currency']) || !isset(ws_change_types()[$type])) {
        return $out;
    }

    foreach (ws_change_currency_bulk_parts($bulk) as $part) {
        $done = ws_change_currency_apply($type, $part['action'], null, $part['fields'], $bulk['currency']);

        if ($done['error'] !== '') {
            return array('error' => $part['where'] . $done['error']) + $out;
        }

        $out['named'] = array_merge($out['named'], array_values($done['named']));

        if ($part['at'][0] === 'value') {
            $out['bulk']['value'] = reset($done['fields']);
        } else {
            $out['bulk'][$part['at'][0]] = is_array($out['bulk'][$part['at'][0]]) ? $out['bulk'][$part['at'][0]] : (array) json_decode((string) $out['bulk'][$part['at'][0]], true);
            $out['bulk'][$part['at'][0]][$part['at'][1]] = ($part['at'][0] === 'rows') ? $done['fields'] : reset($done['fields']);
        }
    }

    return $out;
}

/**
 * The fields a bulk change sets, as ordinary changes set them. Pure but for
 * the names of the fields.
 *
 * @param array $bulk
 * @return array[] action, fields, where (a refusal's start), at (its place in
 *                 the bulk change)
 */
function ws_change_currency_bulk_parts($bulk)
{
    $read = function ($value) {
        $value = is_string($value) ? json_decode($value, true) : $value;

        return is_array($value) ? $value : array();
    };
    $parts = array();

    if ((string) ($bulk['action'] ?? '') === 'create') {
        foreach ($read($bulk['rows'] ?? null) as $index => $row) {
            if (is_array($row)) {
                $parts[] = array('action' => 'create', 'fields' => $row, 'where' => 'rows[' . (int) $index . ']: ', 'at' => array('rows', $index));
            }
        }

        return $parts;
    }

    $name = (string) ($bulk['field'] ?? '');
    $operation = (string) ($bulk['operation'] ?? 'set');

    if (in_array($operation, array('', 'set', 'add'), true) && isset($bulk['value'])) {
        $parts[] = array('action' => 'update', 'fields' => array($name => $bulk['value']), 'where' => '', 'at' => array('value', ''));
    }

    foreach (($operation === 'values') ? $read($bulk['values'] ?? null) : array() as $id => $value) {
        $parts[] = array('action' => 'update', 'fields' => array($name => $value), 'where' => '', 'at' => array('values', $id));
    }

    return $parts;
}

/* ---------------------------------------------------------------------------
   What the card says of it
   --------------------------------------------------------------------------- */

/**
 * The amounts of a change that were named in another currency, in words:
 * "₺100.00 = $1.94 (1 USD = 51.604 TRY)".
 *
 * @param array[] $named list of code, rate, amounts
 * @param int     $most  amounts written out
 * @return string '' for none
 */
function ws_change_currency_words($named, $most = 6)
{
    $by = array();

    foreach ((array) $named as $one) {
        foreach ((array) ($one['amounts'] ?? array()) as $pair) {
            $by[(string) $one['code'] . ' ' . (string) $one['rate']][ws_change_currency_text($pair[0], (string) $one['code']) . ' = ' . ws_money_out((int) $pair[1])] = true;
        }
    }

    $out = array();

    foreach ($by as $key => $pairs) {
        list($code, $rate) = explode(' ', $key);
        $more = count($pairs) - $most;
        $out[] = implode(', ', array_slice(array_keys($pairs), 0, $most)) . (($more > 0) ? ', +' . $more : '')
            . ' (1 ' . pg_shop_currency_code() . ' = ' . str_replace('.', pg_number_separators()['decimal'], $rate) . ' ' . $code . ')';
    }

    return implode(' · ', $out);
}

/**
 * The row of a card that says what was converted, none when nothing was.
 *
 * @param array[] $fields the change's items
 * @return array[] label, from, to, html
 */
function ws_change_currency_rows($fields)
{
    $words = ws_change_currency_words(array_filter(array_column(array_filter((array) $fields, 'is_array'), 'named'), 'is_array'));

    return ($words === '') ? array() : array(array('label' => lang('Converted'), 'from' => '', 'to' => $words, 'html' => ''));
}

/* ---------------------------------------------------------------------------
   What the person wrote
   --------------------------------------------------------------------------- */

/**
 * The words people name a currency by beside its code, its sign and the name
 * the shop gave it: Turkish, English, German, French and Spanish, by their
 * beginning. A word of two meanings ("pound", "livre") is left out alone.
 * Pure.
 *
 * @return array word => codes
 */
function ws_change_currency_spoken()
{
    return array(
        'tl'       => array('TRY'),
        'lira'     => array('TRY'),
        'dolar'    => array('USD', 'AUD', 'CAD', 'NZD', 'SGD', 'HKD'),
        'dollar'   => array('USD', 'AUD', 'CAD', 'NZD', 'SGD', 'HKD'),
        'euro'     => array('EUR'),
        'avro'     => array('EUR'),
        'sterlin'  => array('GBP'),
        'sterling' => array('GBP'),
        'dólar'    => array('USD', 'AUD', 'CAD', 'NZD', 'SGD', 'HKD'),
        'dólares'  => array('USD', 'AUD', 'CAD', 'NZD', 'SGD', 'HKD'),
        'dolares'  => array('USD', 'AUD', 'CAD', 'NZD', 'SGD', 'HKD'),
        'türkische lira'    => array('TRY'),
        'livre turque'      => array('TRY'),
        'livres turques'    => array('TRY'),
        'livre sterling'    => array('GBP'),
        'livres sterling'   => array('GBP'),
        'pfund sterling'    => array('GBP'),
        'libra esterlina'   => array('GBP'),
        'libras esterlinas' => array('GBP'),
        '₺'        => array('TRY'),
        '$'        => array('USD', 'AUD', 'CAD', 'NZD', 'SGD', 'HKD'),
        '€'        => array('EUR'),
        '£'        => array('GBP'),
        '¥'        => array('JPY', 'CNY'),
    );
}

/**
 * The currencies a text names and the figures it names in them. A word that
 * several currencies share gives all of them the shop has. Pure.
 *
 * @param string $text
 * @param array  $currencies ws_change_currencies()
 * @return array codes (a list of code lists), figures (list of codes, text,
 *               minors: the hundredths the figure can be read as), rest (the
 *               text with a " ~ " for each of those figures, so that the
 *               words on its two sides do not meet)
 */
function ws_change_currency_named($text, $currencies)
{
    $signs = array();
    $words = array();

    foreach (ws_change_currency_spoken() as $word => $codes) {
        $has = array_values(array_intersect($codes, array_keys($currencies)));
        $has = $has ?: array($codes[0]);

        if (preg_match('/\p{L}/u', $word)) {
            $words[$word] = $has;
        } else {
            $signs[$word] = $has;
        }
    }

    foreach ($currencies as $code => $currency) {
        $symbol = (string) ($currency['symbol'] ?? '');

        if (($symbol !== '') && !preg_match('/[\p{L}\d]/u', $symbol)) {
            $signs[$symbol] = array_values(array_unique(array_merge($signs[$symbol] ?? array(), array((string) $code))));
        }

        $name = mb_strtolower(trim((string) ($currency['name'] ?? '')));

        if (mb_strlen($name) > 3) {
            $words[$name] = array((string) $code);
        }

        // A code in small letters may be a word ("try"): alone it counts
        // in capitals, after a figure either way.
        $words[strtolower((string) $code)] = array((string) $code);
    }

    $quoted = function ($list) {
        uksort($list, function ($a, $b) {
            return mb_strlen($b) - mb_strlen($a);
        });

        return implode('|', array_map(function ($word) {
            return preg_quote((string) $word, '~');
        }, array_keys($list)));
    };
    $codes = implode('|', array_keys($currencies)) ?: 'USD';
    $text = str_replace('İ', 'i', (string) $text) . ' ';
    $number = '(?<![\d.,])' . ws_change_currency_number();
    $sign = '(' . $quoted($signs) . ')';
    // "liralık", "dolara", "euros": the word with the ending it is used in.
    $ending = '(?=(?:s|l[ıiuü][kğ]\p{L}*|l[ae]r\p{L}*|y?l[ae]|y?[ıiuüae]|n?[ıiuü]n|[dt][ae]n?)?(?!\p{L}))';
    $out = array('codes' => array(), 'figures' => array());
    $of = function ($said) use ($signs, $words) {
        return $signs[$said] ?? ($words[mb_strtolower((string) $said)] ?? array());
    };
    $take = function ($pattern, $said, $figure) use (&$text, &$out, $of) {
        $text = (string) preg_replace_callback($pattern, function ($found) use (&$out, $of, $said, $figure) {
            $name = implode('', array_intersect_key($found, array_flip($said)));
            $out['figures'][] = array('codes' => $of($name), 'text' => trim($found[0]), 'minors' => ws_change_currency_minors($found[$figure], $found[$figure + 1] ?? ''));

            return ' ~ ';
        }, $text, -1, $count);

        return $count;
    };

    // "₺100", "TL 100", "TRY 100", not the sign of the figure before it;
    // again, as one that was taken frees the next. Then "100 TL", "100₺". The
    // sign of "5 thousand USD 5 January" is the figure's before it as well.
    for ($round = 0; $round < 20; $round++) {
        if ($take('~(?<!\d)(?<!\d )(?<!(?i)\d bin |\d milyon |\d thousand |\d million )(?:' . $sign . '|(?<!\p{L})(TL|' . $codes . '))[ \x{00A0}]?' . $number . '~u', array(1, 2), 3) === 0) {
            break;
        }
    }

    $take('~' . $number . '[ \x{00A0}]*(?:' . $sign . '|(?i:(' . $quoted($words) . '))' . $ending . ')~u', array(3, 4), 1);

    foreach ($out['figures'] as $figure) {
        $out['codes'][] = $figure['codes'];
    }

    // Named without a figure: "in euros", "TL olarak".
    $alone = array_diff_key($words, array_fill_keys(array_map('strtolower', array_keys($currencies)), 1));

    preg_match_all('~' . $sign . '|(?<![\p{L}\d])(' . $codes . ')(?![\p{L}\d])|(?<![\p{L}\d])(?i:(' . $quoted($alone) . '))' . $ending . '~u', $text, $found, PREG_SET_ORDER);

    foreach ($found as $one) {
        $out['codes'][] = $of(end($one));
    }

    $out['codes'] = array_values(array_unique(array_filter($out['codes']), SORT_REGULAR));
    $out['rest'] = trim($text);

    return $out;
}

/**
 * A written figure and the word that multiplies it, "1.250,50" and "5 bin",
 * as a pattern of two groups. Pure.
 *
 * @return string
 */
function ws_change_currency_number()
{
    return '(\d{1,3}(?:[ \x{00A0}\x{202F}]\d{3})+(?:[.,]\d{1,2})?|\d+(?:[.,]\d+)*)(?:\s*(bin|milyon|thousand|million|k)(?![\p{L}\d]))?';
}

/**
 * Dates and hours in figures, which are no sum: "5 January 2027", "January
 * 5th", "am 5. Januar", "le 5 janvier", "at 9 pm", "sabah 9'da", "um 9 Uhr".
 * An hour that nothing but "at" names is one after a sum or a day alone: "to
 * ~ at 9", "on Monday at 9". Pure.
 *
 * @return string[] patterns for a text in small letters, in this order
 */
function ws_change_currency_times()
{
    $english = 'january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sept?|oct|nov|dec';
    $months = 'ocak|şubat|mart|nisan|mayıs|haziran|temmuz|ağustos|eylül|ekim|kasım|aralık|' . $english
        . '|januar|februar|märz|mai|juni|juli|oktober|dezember|janvier|février|mars|avril|juin|juillet|août|septembre|octobre|novembre|décembre'
        . '|enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|octubre|noviembre|diciembre';
    $days = 'monday|tuesday|wednesday|thursday|friday|saturday|sunday|today|tonight|tomorrow';
    $day = '(?<![\p{L}\p{N}.,])\d{1,2}(?:st|nd|rd|th|er|\.(?!\s+ma(?:y|r|rch)(?!\p{L})))?';
    $hour = '(?:2[0-4]|[01]?\d)(?:[.:]\d{2})?(?![\p{N}]|[.,]\d)';

    return array(
        '~' . $day . '\s+(?:(?:of|de)\s+)?(?:' . $months . ')(?!\p{L})(?:\s+20\d\d(?!\d|[.,]\d))?~u',
        '~(?<!\p{L})(?:' . $english . ')\s+\d{1,2}(?:st|nd|rd|th)?(?![\p{L}\p{N}]|[.,]\d)(?:,?\s+20\d\d(?!\d|[.,]\d))?~u',
        '~(?<![\p{L}\p{N}.,])\d{1,2}(?:st|nd|rd|th)(?!\p{L})~u',
        '~(?<![\p{L}\p{N}.,])\d{1,2}(?:[.:]\d{2})?\s*(?:am(?!\s+(?:[\~\d]|\p{L}+tag|mittwoch|wochenende))|pm|a\.m\.|p\.m\.|o[\'’]?clock|uhr|heures?|horas?|h)(?!\p{L})~u',
        '~(?<!\p{L})(?:saat|um|a las?)\s+' . $hour . '~u',
        // "sabah 31 yap" is a price.
        '~(?<!\p{L})(?:sabah|akşam|gece|öğlen|öğleden sonra)\s+' . $hour . '[\'’]?(?:[dt][ae]n?|y?[ae])(?!\p{L})~u',
        '~(?<!\p{L})at\s+' . $hour . '(?=\s+(?:in the (?:morning|afternoon|evening)|at night|sharp)(?!\p{L}))~u',
        '~(?:\~|(?<!\p{L})(?:' . $days . '))\s+at\s+' . $hour . '~u',
        '~(?:^|[.,;!?\n])\s*at\s+' . $hour . '(?=\s+(?:on|set|change|make|raise|lower|put)(?!\p{L}))~u',
    );
}

/**
 * A number in words as a number: "yüz elli", "on bin", "dört buçuk",
 * "twenty-five", "four and a half", "vierhundert", "treinta y cinco". Null
 * where the words are not one number ("four ninety-nine", which
 * ws_change_currency_word_price() reads). Pure.
 *
 * @param string $said in small letters
 * @return float|null
 */
function ws_change_currency_word_number($said)
{
    $values = ws_change_currency_number_words(true);
    // "fünfundzwanzig" as "zwanzig fünf".
    $said = preg_replace('~(ein|zwei|drei|vier|fünf|sechs|sieben|acht|neun)und(\p{L}+?(?:zig|ßig))~u', '$2 $1', (string) $said);
    preg_match_all('~' . implode('|', array_keys($values)) . '~u', (string) $said, $found);
    $sum = 0;
    $part = 0;
    $least = 1000;

    foreach ($found[0] as $at => $word) {
        $value = $values[$word];

        if ($value >= 1000) {
            $sum += max($part, 1) * $value;
            $part = 0;
            $least = 1000;
        } elseif (($value === 100) && ($word !== 'ciento')) {
            // "iki yüz", never "yirmi yüz".
            if ($part >= 10) {
                return null;
            }

            $part = max($part, 1) * 100;
            $least = 100;
        } else {
            // Each word is smaller than the place the one before it left.
            if (($value >= $least) || (($value === 0.5) && ($at === 0))) {
                return null;
            }

            $part += $value;
            $least = 1;

            if ($value >= 100) {
                $least = 100;
            } elseif (in_array($word, array('soixante', 'quatre-vingt', 'quatre-vingts'), true)) {
                // "soixante-quinze", "quatre-vingt-dix".
                $least = 20;
            } elseif (($value >= 20) || in_array($word, array('on', 'dix', 'dieci'), true)) {
                $least = 10;
            }
        }
    }

    return $found[0] ? (float) ($sum + $part) : null;
}

/**
 * A price said as its whole part and its hundredths, as people say one:
 * "four ninety-nine", "dört elli", and "four dollars fifty" in two parts.
 * Null for anything else. Pure.
 *
 * @param string $said in small letters
 * @param string $rest the hundredths, '' where $said holds both
 * @return int|null hundredths
 */
function ws_change_currency_word_price($said, $rest = '')
{
    if ($rest === '') {
        $words = preg_split('~[\s-]+~u', trim((string) $said));

        for ($at = 1; $at < count($words); $at++) {
            $price = ws_change_currency_word_price(implode(' ', array_slice($words, 0, $at)), implode(' ', array_slice($words, $at)));

            if ($price !== null) {
                return $price;
            }
        }

        return null;
    }

    $whole = ws_change_currency_word_number($said);
    $cents = ws_change_currency_word_number($rest);

    return (($whole !== null) && ($cents !== null) && ($whole == floor($whole)) && ($cents >= 10) && ($cents < 100)) ? (int) round($whole * 100 + $cents) : null;
}

/**
 * The words of a number and what each is worth, English first, then
 * Turkish. Pure.
 *
 * @param bool $all German, French and Spanish too, a word before a shorter
 *                  one it begins with
 * @return array word => value
 */
function ws_change_currency_number_words($all = false)
{
    $words = array(
        'thirteen' => 13, 'fourteen' => 14, 'fifteen' => 15, 'sixteen' => 16, 'seventeen' => 17, 'eighteen' => 18, 'nineteen' => 19,
        'twenty' => 20, 'thirty' => 30, 'forty' => 40, 'fifty' => 50, 'sixty' => 60, 'seventy' => 70, 'eighty' => 80, 'ninety' => 90,
        'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12,
        'hundred' => 100, 'thousand' => 1000, 'million' => 1000000, 'half' => 0.5,
        'yirmi' => 20, 'otuz' => 30, 'kırk' => 40, 'elli' => 50, 'altmış' => 60, 'yetmiş' => 70, 'seksen' => 80, 'doksan' => 90,
        'bir' => 1, 'iki' => 2, 'üç' => 3, 'dört' => 4, 'dörd' => 4, 'beş' => 5, 'altı' => 6, 'yedi' => 7, 'sekiz' => 8, 'dokuz' => 9, 'on' => 10,
        'yüz' => 100, 'bin' => 1000, 'milyon' => 1000000, 'buçuk' => 0.5,
    );

    if (!$all) {
        return $words;
    }

    $words += array(
        'ein' => 1, 'eine' => 1, 'einen' => 1, 'zwei' => 2, 'drei' => 3, 'vier' => 4, 'fünf' => 5, 'sechs' => 6, 'sieben' => 7, 'acht' => 8, 'neun' => 9, 'zehn' => 10, 'elf' => 11, 'zwölf' => 12,
        'dreizehn' => 13, 'vierzehn' => 14, 'fünfzehn' => 15, 'sechzehn' => 16, 'siebzehn' => 17, 'achtzehn' => 18, 'neunzehn' => 19,
        'zwanzig' => 20, 'dreißig' => 30, 'vierzig' => 40, 'fünfzig' => 50, 'sechzig' => 60, 'siebzig' => 70, 'achtzig' => 80, 'neunzig' => 90, 'hundert' => 100, 'tausend' => 1000,
        'un' => 1, 'une' => 1, 'deux' => 2, 'trois' => 3, 'quatre' => 4, 'cinq' => 5, 'sept' => 7, 'huit' => 8, 'neuf' => 9, 'dix' => 10, 'onze' => 11, 'douze' => 12, 'treize' => 13, 'quatorze' => 14, 'quinze' => 15, 'seize' => 16,
        'vingt' => 20, 'vingts' => 20, 'trente' => 30, 'quarante' => 40, 'cinquante' => 50, 'soixante' => 60, 'quatre-vingt' => 80, 'quatre-vingts' => 80, 'cent' => 100, 'cents' => 100, 'mille' => 1000,
        'uno' => 1, 'una' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6, 'séis' => 6, 'siete' => 7, 'ocho' => 8, 'nueve' => 9, 'diez' => 10, 'dieci' => 10, 'once' => 11, 'doce' => 12, 'trece' => 13, 'catorce' => 14, 'quince' => 15,
        'veinte' => 20, 'veinti' => 20, 'treinta' => 30, 'cuarenta' => 40, 'cincuenta' => 50, 'sesenta' => 60, 'setenta' => 70, 'ochenta' => 80, 'noventa' => 90, 'cien' => 100, 'ciento' => 100,
        'doscientos' => 200, 'trescientos' => 300, 'cuatrocientos' => 400, 'quinientos' => 500, 'seiscientos' => 600, 'setecientos' => 700, 'ochocientos' => 800, 'novecientos' => 900, 'mil' => 1000,
    );
    uksort($words, function ($a, $b) {
        return strlen($b) - strlen($a) ?: strcmp($a, $b);
    });

    return $words;
}

/**
 * The sums and shares a text writes in words. Such a word is often no figure:
 * "on" is ten and an English preposition, "bir" one and an article, "altı"
 * six and "under", "un" one and an article. So it counts only where the words around it make it a sum:
 * a currency after it ("on lira"), a Turkish verb that sets a price ("dört
 * yap"), or an English word that leads to a price with the end of the clause
 * after it ("make it four", "to ten on Monday", not "to one of them"). German,
 * French and Spanish are read before a currency alone. Pure.
 *
 * @param string $text in small letters, a "~" for what was taken out of it
 * @param string $set  the verbs that set a price, a pattern
 * @return array minors (hundredths), shares (whole per cents), unread (a sum
 *               is there and cannot be read as one number)
 */
function ws_change_currency_spelled($text, $set)
{
    $values = ws_change_currency_number_words();
    $out = array('minors' => array(), 'shares' => array(), 'unread' => false);
    $words = function ($list) {
        $one = '(?:' . implode('|', $list) . ')';

        return $one . '(?:(?:[\s-]+(?:(?:and|et|y)\s+(?:a\s+)?)?|und)?' . $one . ')*';
    };
    // "to on" is never a ten: after an English word an English number.
    $any = '(?<![\p{L}\p{N}])(' . $words(array_keys($values)) . ')';
    $every = $words(array_keys(ws_change_currency_number_words(true)));
    $english = '(?:an?\s+)?(' . $words(array_slice(array_keys($values), 0, array_search('yirmi', array_keys($values), true))) . ')(?!\p{L})';
    // "dörde", "ona", "yüzden", "10'u"; not "onu" (it) or "altında" (under).
    $case = '(?:[\'’]\p{L}{1,3}|(?<=on|bir)[ae]|(?<!on|bir)y?[ae]|(?<!on|bir|yüz|altı)[dt][ae]n?)';
    $spoken = ws_change_currency_spoken();
    $money = implode('|', array_merge(array_filter(array_keys($spoken), function ($word) {
        return preg_match('/\p{L}/u', $word) === 1;
    }), array_map('strtolower', array_unique(array_merge(...array_values($spoken)))), array('bucks', 'pounds?')));
    $small = 'kuruş|sent(?!\p{L})|cents?(?!\p{L})|pence|penny';
    // "bir güncelleme", "bir indirim": the verb as a thing, the number counts it.
    $thing = '(?!indirim|giriş|çekil|çek(?!\p{L})|koyu|yazı(?!\p{L}|[np](?!\p{L}))|\p{L}+[ae]m[ae](?!\p{L})|\p{L}+(?:[lr]t|[lr])m[ae](?!\p{L})|\p{L}+l[ae]m[ae])';
    $then = 'on|at|by|from|until|till|for|in|as|with|starting|and|or|but|not|instead|rather|please|now|today|tonight|tomorrow|each|per|if|when|after|before|only|this|next';
    $ends = '(?=\s*(?:$|[.,;:!?)"”\n\~])|\s+(?:' . $then . '|' . $money . ')(?!\p{L}))';
    $add = function ($said, $times) use (&$out) {
        $number = ws_change_currency_word_number($said);
        $minor = ($number === null) ? ws_change_currency_word_price($said) : (int) round($number * $times);

        if ($minor === null) {
            $out['unread'] = true;
        } else {
            $out['minors'][] = $minor;
        }
    };

    // "yüzde bir", "ninety-nine per cent".
    $text = (string) preg_replace_callback('~(?<!\p{L})yüzde\s+(' . $words(array_keys($values)) . ')|' . $any . '\s*(?:%|per\s?cent(?!\p{L}))~u', function ($found) use (&$out) {
        $out['shares'][] = ws_change_currency_word_number(end($found));

        return ' ~ ';
    }, $text);

    // "4 buçuk lira" is no half, and "$6 altı" is under it.
    $text = (string) preg_replace('~\~\s+altı(?!\p{L})~u', ' ~ ', $text);
    $out['unread'] = preg_match('~\d\s+(?:buçuk|and\s+a\s+half|yüz|hundred)(?!\p{L})~u', $text) === 1;

    // "ten dollars"; "on dollar items" and "on euros" are English.
    preg_match_all('~(?<![\p{L}\p{N}])(' . $every . ')\s+(?:(' . $small . ')|(?:' . $money . '))(?:\p{L}*\s+(?:and\s+)?(' . $every . ')(?!\p{L}))?~u', $text, $found, PREG_SET_ORDER);

    foreach ($found as $one) {
        if (preg_match('~^on\s+(?:dollar|sterling|euros|liras)~u', $one[0]) === 1) {
            continue;
        }

        $add($one[1], (($one[2] ?? '') !== '') ? 1 : 100);
        // "four dollars fifty".
        $price = ws_change_currency_word_price($one[1], $one[3] ?? '');

        if (($price !== null) && (($one[3] ?? '') !== '')) {
            $out['minors'][] = $price;
            continue;
        }

        $out['unread'] = $out['unread'] || !in_array($one[3] ?? '', array('', 'on', 'bir', 'one', 'un', 'une', 'una', 'ein', 'eine', 'einen', 'once'), true);
    }

    foreach (array(
        $any . '(?:' . $case . '\s+|\s+' . $thing . ')' . $set,
        '(?<!\p{L})(?:to|it|is|price:?|(?<!\~ |day |tomorrow |tonight )(?:at|for))\s+' . $english . '(?!\s+(?:by\s+one|at\s+a\s+time)(?!\p{L}))' . $ends,
    ) as $pattern) {
        preg_match_all('~' . $pattern . '~u', $text, $found);

        foreach ($found[1] as $said) {
            $add($said, 100);
        }
    }

    return $out;
}

/**
 * The figures a text names without a currency. One is a sum of money only
 * where a price word leads to it: "fiyatı 31 yap", "price: 31", "set the
 * price of the mug to 31". A record's tag or number, a code, a date, a time
 * and a percentage are none, and neither is a figure that counts something
 * ("the price of 400 mugs"). Read in Turkish and in English. Pure.
 *
 * @param string $text what ws_change_currency_named() leaves (rest)
 * @return array sums (list of text, minors), small (the hundredths any figure
 *               of the text can stand for, but for one that counts a thing),
 *               shares (the text may ask for a hundredth of a sum: 1 or 99
 *               per cent, a total over 100 pieces), hundred (it counts a
 *               hundred things, or says a hundred times), spelled (a sum is
 *               written in words that cannot be read as one number; one that
 *               can is in small)
 */
function ws_change_currency_plain($text)
{
    $text = mb_strtolower(str_replace('İ', 'i', (string) $text));
    $out = array('sums' => array(), 'small' => array(), 'shares' => false, 'hundred' => false, 'spelled' => false);
    $number = ws_change_currency_number() . '(?!\p{N}|[.,]\d)';
    $things = 'adet|tane|ürün|kupa|parça|kişi|müşteri|sipariş|gün|hafta|ay(?!\p{L})|yıl|saat|dakika|kg|gr|gram|cm|mm|ml|litre|items?|pieces?|pcs|products?|orders?|customers?|days?|weeks?|months?|years?|hours?|minutes?|ocak|şubat|mart|nisan|mayıs|haziran|temmuz|ağustos|eylül|ekim|kasım|aralık|january|february|march|april|may|june|july|august|september|october|november|december|stück|tage?n?(?!\p{L})|wochen?(?!\p{L})|stunden?(?!\p{L})|monaten?(?!\p{L})|jahre?n?(?!\p{L})|artikel|produkte|bestellungen|kunden|tassen|pièces?|unités?|jours?|semaines?|mois(?!\p{L})|années?|heures?|produits?|commandes?|clients?|tasses?|piezas?|unidad|días?|semanas?|mes(?:es)?(?!\p{L})|años?|horas?|productos?|pedidos?|tazas?';
    $set = '(?:yap|olsun|olarak|düşür|çıkar|indir|yükselt|artır|arttır|azalt|çek|getir|güncelle|ayarla|gir|yaz|koy|belirle|değiştir)\p{L}*';
    $share = '(?:[%\x{066A}]\s*(\d+(?:[.,]\d+)?)|(\d+(?:[.,]\d+)?)\s*(?:%|(?:per\s?cent|prozent|pour\s?cent|por\s?ciento)(?!\p{L}))|(?<!\p{L})yüzde\s+(\d+(?:[.,]\d+)?|bir(?!\p{L}))|(?<!\p{L})(one)\s+per\s?cent)';

    if (preg_match_all('~' . $share . '~u', $text, $found, PREG_SET_ORDER)) {
        foreach ($found as $one) {
            $out['shares'] = $out['shares'] || in_array(end($one), array('1', '99', 'bir', 'one'), true);
        }
    }

    // What holds digits and is no figure: tags, addresses, percentages,
    // dates and times, codes ("PG-400"), the numbers of records.
    $text = (string) preg_replace(array_merge(array(
        '~<[@#!][^>\s]*>~u',
        '~\S+(?:://|@)\S+~u',
        '~' . $share . '~u',
        '~(?<![\d.,])(?:\d{4}-\d{1,2}-\d{1,2}|\d{1,2}([./-])\d{1,2}\1\d{2,4}|\d{1,2}:\d{2}(?::\d{2})?)(?!\d)~u',
    ), ws_change_currency_times(), array(
        '~(?<![\p{L}\p{N}_#-])(?=[\p{L}_-]*\d)\p{L}[\p{L}\p{N}_-]*~u',
        '~#\s?\d+|(?<!\p{L})(?:no|nr|numara(?:sı)?|number|id|sku|kod|kodu|code)\s*[:.]?\s*\d+(?![.,]?\d)|(?<![\d.,])\d+\s*(?:numaralı|no[\'’]?lu)(?!\p{L})~u',
    )), ' ~ ', $text);

    // "100 pieces for 400 in all, write the price of one".
    $out['shares'] = $out['shares'] || (preg_match('~(?<![\p{N}.,])100(?!\p{N}|[.,]\d)|(?<!\p{L})(?:yüz|hundred)(?!\p{L})~u', $text)
        && preg_match('~(?<!\p{L})(?:toplam|böl|birim|tane|başına|eşit|total|in all|divid|split|each|per|unit|insgesamt|pro(?!\p{L}))~u', $text));

    // "100 adet", "100 katı", "a hundred orders".
    $out['hundred'] = preg_match('~(?<![\p{N}.,])100\s*(?:\~\s*)?(?:' . $things . '|kat|times(?!\p{L})|[x×](?!\p{L}))|(?<!\p{L})(?:yüz|hundred)\s+(?:' . $things . '|kat|times(?!\p{L}))~u', $text) === 1;

    // A sum in words: "dört lira", "fiyatı dört yap", "make it four".
    $words = ws_change_currency_spelled($text, $set);
    $out['spelled'] = $words['unread'];
    $out['shares'] = $out['shares'] || array_intersect($words['shares'], array(1, 99));

    // Hundredths by their own name.
    if (preg_match_all('~(?<![\p{N}.,])(\d+)\s*(?:kuruş|krş|kr|sent|cents?|pence|penny|¢)~u', $text, $found)) {
        $out['small'] = array_map('intval', $found[1]);
    }

    $out['small'] = array_merge($out['small'], $words['minors']);
    $counted = '(?!\s*(?:\~\s*)?(?:' . $things . '))';

    if (preg_match_all('~(?<![\p{N}_#/.,])' . $number . $counted . '~u', $text, $found, PREG_SET_ORDER)) {
        foreach ($found as $one) {
            $out['small'] = array_merge($out['small'], ws_change_currency_minors($one[1], $one[2] ?? ''));
        }
    }

    // From the price word to the figure, in one clause, past no other thing
    // that is set to a figure.
    $price = '(?<!\p{L})(?:(?:fiyat|tutar|ücret|bedel)(?!s[iı]z)\p{L}{0,8}|(?:price|cost|amount|fee)s?(?!\p{L}))';
    $way = '(?:(?!stok|stoğ|stock|adet|adedi|miktar|sayı|barkod|barcode|ağırlık|weight|quantity|sıra)[^\d.,;!?\n]){0,60}?';
    $ends = '(?=\s*(?:$|[.,;:!?)"”\n\~]|(?:and|ve|please|lütfen|now|instead|on|at|by|from|until|till|for|in|starting|today|tonight|tomorrow|this|next|' . $set . ')(?!\p{L})))';
    $from = '(?:from\s+[\d.,]+\s+)?';
    $sums = array(
        $price . $way . $from . '(?:(?<!\p{L})(?:to|is|be|at|as)\s+|[:=]\s*)' . $number . $ends,
        $price . '\s+(?:(?:of|yeni|lütfen|now|artık)\s+)?' . $number . $ends,
        $price . $way . '(?:[\d.,]+[\'’]?[dt][ae]n\s+)?(?<![\p{L}\p{N}_/-])' . $number . '(?:[\'’]?(?:y?[ea]|[dt][ea]n?))?\s+' . $set,
    );

    foreach ($sums as $pattern) {
        if (preg_match_all('~' . $pattern . '~u', $text, $found, PREG_SET_ORDER)) {
            foreach ($found as $one) {
                $out['sums'][] = array('text' => trim($one[1] . ' ' . ($one[2] ?? '')), 'minors' => ws_change_currency_minors($one[1], $one[2] ?? ''));
            }
        }
    }

    return $out;
}

/**
 * The sum of the person's line an amount was meant for and misses by its
 * unit: a hundredth of it, a hundred times it where the setting takes whole
 * units, or what it is worth in the shop's currency while the call names the
 * person's. Null for none: the amount itself is nowhere in the line, and no
 * other amount of the same change, or of the same box of a flow, is that sum.
 *
 * @param array   $amount  one of $amounts
 * @param array[] $amounts ws_change_currency_amounts()
 * @param string  $code    the currency it is in, '' to look in every one
 * @param array   $named   ws_change_currency_named()
 * @param array   $plain   ws_change_currency_plain()
 * @return array|null text, minors (what may be sent), by (hundredth, hundredfold or converted)
 */
function ws_change_currency_slip($amount, $amounts, $code, $named, $plain)
{
    $minor = (int) $amount['minor'];
    $beside = array_column(array_filter($amounts, function ($other) use ($amount) {
        return ($other['box'] ?? '') === ($amount['box'] ?? '');
    }), 'minor');

    if ($plain['shares'] || $plain['spelled'] || in_array($minor, array_merge($plain['small'], ...array_column($named['figures'], 'minors')), true)) {
        return null;
    }

    $twice = ($code !== '') && ($amount['said'] === $code) && ($code !== $amount['own']) && !empty($amount['converts']);

    foreach (array_merge($named['figures'], $plain['sums']) as $figure) {
        if ((($code !== '') && isset($figure['codes']) && !in_array($code, $figure['codes'], true)) || array_intersect($figure['minors'], $beside)) {
            continue;
        }

        $by = '';
        $most = max($figure['minors']);

        if (in_array($minor * 100, $figure['minors'], true)) {
            $by = 'hundredth';
        } elseif (!empty($amount['whole']) && !$plain['hundred'] && ($minor === $most * 100)) {
            // "5.000" is read as five thousand alone: a tenth of it is no
            // hundred times five.
            $by = 'hundredfold';
        } elseif ($twice && isset($figure['codes']) && (ws_change_currency_in_base($most, $code) === $minor)) {
            $by = 'converted';
        }

        if ($by !== '') {
            return array('text' => $figure['text'], 'minors' => (($by === 'hundredth') && ($minor * 100 !== $most)) ? $figure['minors'] : array($most), 'by' => $by);
        }
    }

    return null;
}

/**
 * Hundredths as the setting of an amount takes them: "40000", or "400" where
 * it takes whole units. Pure.
 *
 * @param array $amount
 * @param int[] $minors
 * @return string
 */
function ws_change_currency_sent($amount, $minors)
{
    return implode(' or ', array_map(function ($minor) use ($amount) {
        return !empty($amount['whole']) ? $minor / 100 : $minor;
    }, $minors));
}

/**
 * The settings of the same call that take the other unit than this amount's,
 * so that a value named for one is not put in the others: their unit, and
 * the figure that stands there where it is one the person wrote. Pure.
 *
 * @param array   $amount
 * @param array[] $amounts ws_change_currency_amounts()
 * @param array   $named   ws_change_currency_named()
 * @param array   $plain   ws_change_currency_plain()
 * @return string '' where every setting takes the same unit
 */
function ws_change_currency_units($amount, $amounts, $named, $plain)
{
    $told = array();

    foreach ($amounts as $other) {
        if (empty($other['whole']) === empty($amount['whole'])) {
            continue;
        }

        $said = ' ' . $other['field'] . ' takes ' . (empty($other['whole']) ? 'hundredths' : 'whole units');

        foreach (array_merge($named['figures'], $plain['sums']) as $figure) {
            if (in_array($other['minor'], $figure['minors'], true)) {
                $said .= ': ' . ws_change_currency_sent($other, array($other['minor'])) . ' there is "' . $figure['text'] . '"';
                break;
            }
        }

        $told[$said . '.'] = true;
    }

    return implode('', array_slice(array_keys($told), 0, 4));
}

/**
 * The hundredths a written figure can stand for: "1.000" is a thousand in
 * one language and one in another, so it is both. Pure.
 *
 * @param string $figure
 * @param string $times  bin, k, milyon...
 * @return int[]
 */
function ws_change_currency_minors($figure, $times = '')
{
    $figure = (string) preg_replace('/[ \x{00A0}\x{202F}]/u', '', (string) $figure);
    $times = array('' => 1, 'bin' => 1000, 'thousand' => 1000, 'k' => 1000, 'milyon' => 1000000, 'million' => 1000000)[mb_strtolower((string) $times)] ?? 1;
    $at = max((int) strrpos($figure, '.'), (int) strrpos($figure, ','));
    $readings = array(str_replace(array('.', ','), '', $figure));

    if ($at > 0) {
        $mark = $figure[$at];
        $decimal = str_replace(array('.', ','), '', substr($figure, 0, $at)) . '.' . substr($figure, $at + 1);
        $both = (strpos($figure, '.') !== false) && (strpos($figure, ',') !== false);

        if ($both || ((substr_count($figure, $mark) === 1) && (strlen($figure) - $at !== 4))) {
            $readings = array($decimal);
        } elseif (substr_count($figure, $mark) === 1) {
            $readings[] = $decimal;
        }
    }

    return array_values(array_unique(array_map(function ($reading) use ($times) {
        return (int) round((float) $reading * 100 * $times);
    }, $readings)));
}

/**
 * The amounts a list of proposed changes sets, each with the currency it is
 * kept in and the one the call named for it.
 *
 * @param array[] $changes as ws_changes_input() reads them
 * @return array[] minor, own (the record's currency), said ('' for none),
 *                 converts (the site may convert it), field
 */
function ws_change_currency_amounts($changes)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');

    $out = array();
    $types = ws_change_types();

    foreach (array_filter((array) $changes, 'is_array') as $change) {
        if (isset($change['chain'])) {
            $out = array_merge($out, ws_change_currency_amounts($change['chain']));
            continue;
        }

        $type = (string) ($change['type'] ?? '');

        if ($type === 'flow') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency_draft.php');
            $out = array_merge($out, ws_change_currency_boxes($change['data']['nodes'] ?? null, $change['currency'] ?? '')['amounts']);
            continue;
        }

        if (!isset($types[$type]) || !ws_change_currency_kind($type)) {
            continue;
        }

        $action = (string) ($change['action'] ?? 'update');
        $bulk = ($action === 'bulk') ? ws_change_bulk_keyed((array) ($change['bulk'] ?? array()) + array('type' => $type)) : null;
        $parts = ($bulk !== null) ? ws_change_currency_bulk_parts($bulk) : array(array('action' => $action, 'fields' => ws_change_fields_keyed($type, is_array($change['fields'] ?? null) ? $change['fields'] : array())));
        $id = $change['id'] ?? 0;
        $record = (($bulk === null) && ($action !== 'create') && is_scalar($id) && ctype_digit((string) $id) && ((int) $id > 0) && !in_array($type, array('product', 'variant_set', 'gift_card', 'offer', 'shipping_method', 'shipping_zone'), true)) ? ws_change_record($type, (int) $id) : null;

        foreach ($parts as $part) {
            $fields = (array) $part['fields'];
            $said = ws_change_currency_said(($bulk !== null) ? ($bulk['currency'] ?? '') : ($change['currency'] ?? ''), array_keys($fields), $type);

            foreach ($fields as $name => $value) {
                $field = ws_change_fields_for($types[$type], $part['action'])[$name] ?? null;

                if ($field === null) {
                    continue;
                }

                ws_change_currency_walk($type, (string) $name, $field, $value, function ($minor, $key) use (&$out, $type, $part, $name, $field, $record, $fields, $said) {
                    $own = ws_change_currency_own($type, $part['action'], (string) $name, $field, $record, $fields, $key);

                    if (($minor !== 0) && ($own !== '')) {
                        $out[] = array('minor' => abs($minor), 'own' => $own ?? pg_shop_currency_code(), 'said' => $said[(string) $name] ?? '', 'converts' => $own === null, 'field' => (string) $name);
                    }

                    return $minor;
                });
            }
        }
    }

    return $out;
}

/**
 * Why proposed amounts do not stand with the words of the person who asked,
 * '' when they do: a figure they wrote in one currency given in another, or
 * an amount whose currency the call leaves out while they named one that is
 * not the record's, or one that misses the sum they wrote by its unit
 * (ws_change_currency_slip()). In a shop with one currency only the last is
 * asked.
 *
 * @param array[]  $amounts    ws_change_currency_amounts(); mend: what to do
 *                              instead, where the call is no change card's;
 *                              box: the box of a flow it stands in; whole:
 *                              its setting takes whole units, no hundredths
 * @param string   $request    the person's line
 * @param callable $before     gives their earlier lines, the newest first:
 *                             asked only when the line names no currency
 * @param array    $currencies ws_change_currencies()
 * @return string
 */
function ws_change_currency_unsaid($amounts, $request, $before, $currencies)
{
    if (!$amounts || !$currencies) {
        return '';
    }

    $many = count($currencies) > 1;
    $named = ws_change_currency_named($request, $currencies);
    $codes = $many ? $named['codes'] : array();
    $plain = ws_change_currency_plain($named['rest']);

    foreach (($many && empty($codes)) ? (array) $before() : array() as $line) {
        $codes = ws_change_currency_named($line, $currencies)['codes'];

        if ($codes) {
            break;
        }
    }

    foreach ($amounts as $amount) {
        $code = ($amount['said'] !== '') ? $amount['said'] : $amount['own'];
        $wrote = '';
        $agrees = false;

        foreach ($named['figures'] as $figure) {
            if (in_array($amount['minor'], $figure['minors'], true)) {
                $agrees = $agrees || in_array($code, $figure['codes'], true);
                $wrote = ($wrote !== '') ? $wrote : $figure['text'];
            }
        }

        if ($agrees || (!$many && ($wrote !== ''))) {
            continue;
        }

        $slip = ($wrote === '') ? ws_change_currency_slip($amount, $amounts, $code, $named, $plain) : null;
        $units = ws_change_currency_units($amount, $amounts, $named, $plain);

        if ($slip !== null) {
            $whole = !empty($amount['whole']);
            $sets = array(
                'hundredth'   => 'a hundredth of it.',
                'hundredfold' => 'a hundred times it.',
                'converted'   => 'what it is worth in ' . $amount['own'] . ' with the currency ' . $code . ': the site converts it a second time.',
            );

            return $amount['field'] . ': the person wrote "' . $slip['text'] . '", and this call sets ' . $sets[$slip['by']]
                . ($whole ? ' This setting takes whole units: send ' : ' This field takes a whole number of hundredths, in every currency: send ') . ws_change_currency_sent($amount, $slip['minors']) . '.'
                . $units
                // A scheduled action is drafted from a sentence, not from this value.
                . (($whole && !isset($amount['box'])) ? ($amount['mend'] ?? '') : '')
                . ' If they do mean the sum this call sets, ask them to write it.';
        }

        $mend = !empty($amount['mend']) ? $amount['mend'] : ($amount['converts']
            ? ' Give the figure as they wrote it, in its minor units, with currency: the code of the currency they named (an object of field => code where the fields differ). The site converts it and the card says both. Where it is not clear which currency they mean, ask them and propose nothing yet.'
            : ' This amount is kept in ' . $amount['own'] . ' and is never converted: ask the person how much it is in ' . $amount['own'] . ' and propose nothing yet.');

        if ($wrote !== '') {
            return $amount['field'] . ': the person wrote "' . $wrote . '", and this call sets that figure in ' . $code . '.' . $mend . $units;
        }

        foreach (($amount['said'] === '') ? $codes : array() as $said) {
            if (!in_array($amount['own'], $said, true)) {
                $slip = $amount['converts'] ? ws_change_currency_slip($amount, $amounts, '', $named, $plain) : null;

                return $amount['field'] . ': amounts here are in ' . $amount['own'] . ', and the person named ' . implode(' or ', $said) . '. Say in currency which one this figure is in.' . $mend
                    . (($slip !== null) ? (empty($amount['whole']) ? ' As hundredths "' : ' In whole units "') . $slip['text'] . '" is ' . ws_change_currency_sent($amount, $slip['minors']) . '.' : '') . $units;
            }
        }
    }

    return '';
}

/**
 * ws_change_currency_unsaid() for the changes of a request that is answered.
 *
 * @param array   $row     ws_ai_requests
 * @param string  $request the line as it is kept, with the place it was asked
 *                         at
 * @param array[] $changes as ws_changes_input() reads them
 * @return string
 */
function ws_change_currency_refusal($row, $request, $changes)
{
    return ws_change_currencies() ? ws_change_currency_held($row, $request, ws_change_currency_amounts($changes)) : '';
}

/**
 * Why amounts read already are refused, or ''. A flow's job is held against
 * its instruction, and against the answer or the reply it goes on from.
 *
 * @param array   $row     ws_ai_requests
 * @param string  $request the person's line, as the request keeps it
 * @param array[] $amounts ws_change_currency_unsaid()
 * @return string
 */
function ws_change_currency_held($row, $request, $amounts)
{
    if (!$amounts || !ws_change_currencies()) {
        return '';
    }

    if (((int) ($row['assist_job_id'] ?? 0) > 0) && ((int) ($row['message_id'] ?? 0) > 0)) {
        $request .= "\n" . ($row['note_text'] ?? '');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_screen.php');

    return ws_change_currency_unsaid($amounts, ws_talk_person_words($request), function () use ($row) {
        $asker = ws_ai_viewer((int) ($row['requested_by'] ?? 0));
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_request_asks.php');

        return $asker ? ws_ai_lines_before($row, $asker) : array();
    }, ws_change_currencies());
}

/**
 * The same for the changes an outside agent sends for a flow's job, against
 * the job's instruction.
 *
 * @param array      $job     ws_assist_jobs
 * @param array|null $row     the job's request, null to read the open one
 * @param mixed      $changes as sent
 * @return string
 */
function ws_change_currency_job_refusal($job, $row, $changes)
{
    if (!is_array($changes) || !ws_change_currencies()) {
        return '';
    }

    $row = $row ?? db_item("SELECT * FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "' AND status IN ('queued', 'sent', 'running') ORDER BY id DESC LIMIT 1");
    $config = json_decode((string) $job['config'], true);

    return ws_change_currency_refusal(array('assist_job_id' => (int) $job['id']) + (is_array($row) ? $row : array()), (string) ($config['instruction'] ?? ''), $changes);
}

/**
 * The same for the changes Claude's answer brings, against the message, the
 * note or the task line it was asked with.
 *
 * @param array $row     ws_ai_requests
 * @param mixed $changes as sent
 * @return string
 */
function ws_change_currency_answer_refusal($row, $changes)
{
    if (!is_array($changes) || !ws_change_currencies()) {
        return '';
    }

    $message = ((int) ($row['message_id'] ?? 0) > 0) ? ws_message((int) $row['message_id']) : null;

    return ws_change_currency_refusal($row, (string) (is_array($message) ? $message['body'] : ($row['note_text'] ?? '')), $changes);
}

/**
 * Why a text for customers cannot go with the amounts of its own change, ''
 * when it can: an offer's or a shipping method's words that name a sum in
 * another currency than the card.
 *
 * @param string  $type
 * @param array[] $list name, from, to
 * @return string
 */
function ws_change_currency_text_refusal($type, $list)
{
    if (!in_array((string) $type, array('offer', 'shipping_method'), true) || !ws_change_currency_many()) {
        return '';
    }

    $base = pg_shop_currency_code();
    $values = array_column((array) $list, 'to', 'name');
    $amounts = array();

    foreach ($values as $name => $value) {
        $field = ws_change_field(ws_change_types()[(string) $type], (string) $name);

        if ($field !== null) {
            ws_change_currency_walk((string) $type, (string) $name, $field, $value, function ($minor) use (&$amounts) {
                $amounts[$minor] = ws_money_out($minor);

                return $minor;
            });
        }
    }

    foreach (($amounts && is_string($values['description'] ?? null)) ? ws_change_currency_named($values['description'], ws_change_currencies())['figures'] : array() as $figure) {
        if (!in_array($base, $figure['codes'], true)) {
            return lang(array('string' => 'The text customers read names {var:1}, and the amounts of this change are in {var:2}: {var:3}. Write them in the text as they are here.', 'vars' => array($figure['text'], $base, implode(', ', $amounts))));
        }
    }

    return '';
}

/* ---------------------------------------------------------------------------
   What an assistant is told
   --------------------------------------------------------------------------- */

/**
 * The line of the guide about the currency of an amount, '' in a shop with
 * one and where none of the kinds told holds an amount.
 *
 * @param string[]|null $kinds null for every kind
 * @return string
 */
function ws_change_currency_guide($kinds = null)
{
    if (!ws_change_currency_many() || (($kinds !== null) && !array_filter((array) $kinds, 'ws_change_currency_kind'))) {
        return '';
    }

    $base = pg_shop_currency_code();
    $rates = array();

    foreach (ws_change_currencies() as $code => $currency) {
        if (($code !== $base) && ($currency['rate'] !== '')) {
            $rates[] = $code . ' ' . $currency['rate'];
        }
    }

    $more = count($rates) - WS_CHANGE_CURRENCIES_TOLD;

    return 'Amounts are in ' . $base . ', the shop\'s own currency' . ($rates ? ' (1 ' . $base . ' = ' . implode(', ', array_slice($rates, 0, WS_CHANGE_CURRENCIES_TOLD)) . (($more > 0) ? ' and ' . $more . ' more' : '') . ')' : '')
        . '. A sum the person names in another currency is never put here as ' . $base . ': give the figure as they wrote it with currency, its code; the site converts it, and your answer names both amounts and the rate as the card does. Not clear which currency they mean: ask before you propose.'
        . ' A text customers read in the same change (an offer\'s message) names the amounts as the card has them, in ' . $base . '.';
}

/**
 * The parameter of a tool that proposes a change, none in a shop with one
 * currency.
 *
 * @return array
 */
function ws_change_currency_params()
{
    return ws_change_currency_many() ? array(
        'currency' => array('type' => 'string', 'description' => 'The code of the currency the person named the amounts in, when it is not ' . pg_shop_currency_code() . '; where fields differ, a JSON object of field => code.'),
    ) : array();
}
