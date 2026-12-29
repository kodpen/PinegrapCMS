<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's fixed price in a market (`market_prices`): one row per market
 * and product, the price in integer minor units of the market's currency.
 * A product with a row costs that in the market's cart; one without is sold
 * at its base price converted at the day's rate and rounded by the market's
 * rule (pg_market_price_minor()).
 *
 * Set on the product form ("Prices by market") and by the product import,
 * written into the product export as one price:<market name> column per
 * market. A site without the table or a market reads no row.
 *
 * Loaded by markets.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The heading prefix of a market's price column in the product export and
// import, followed by the market's name.
define('PG_MARKET_PRICE_COLUMN_PREFIX', 'price:');

/**
 * Whether fixed prices can be kept: the markets' tables and market_prices
 * are there.
 *
 * @return bool
 */
function pg_market_prices_ready()
{
    return pg_markets_ready() && pg_schema_has('market_prices');
}

/**
 * A product's fixed prices, market id => minor units.
 *
 * @param int $product_id
 * @return array
 */
function pg_market_prices_for_product($product_id)
{
    if (((int) $product_id < 1) || !pg_market_prices_ready()) {
        return array();
    }

    $prices = array();

    foreach ((array) db_items("SELECT market_id, price FROM market_prices WHERE product_id = '" . (int) $product_id . "'") as $row) {
        $prices[(int) $row['market_id']] = (int) $row['price'];
    }

    return $prices;
}

/**
 * The fixed price of a product in a market, null when it has none (the
 * base price converted and rounded is used). A page with many products
 * reads them together first (pg_market_fixed_prices()).
 *
 * @param int $market_id
 * @param int $product_id
 * @return int|null  minor units of the market's currency
 */
function pg_market_fixed_price($market_id, $product_id)
{
    return pg_market_fixed_prices($market_id, array($product_id))[(int) $product_id] ?? null;
}

/**
 * The fixed prices of several products in a market, in one query. Each
 * product is read once a request, one without a fixed price too, so a list
 * that asks here first costs one query whatever pg_market_fixed_price() is
 * asked after it.
 *
 * @param int   $market_id
 * @param array $product_ids
 * @return array  product id => minor units, only products that have one
 */
function pg_market_fixed_prices($market_id, array $product_ids)
{
    static $kept = array();

    $market_id = (int) $market_id;
    $product_ids = array_unique(array_filter(array_map('intval', $product_ids), function ($id) {
        return $id > 0;
    }));

    if (($market_id < 1) || !$product_ids || !pg_market_prices_ready()) {
        return array();
    }

    $unread = array_values(array_filter($product_ids, function ($id) use (&$kept, $market_id) {
        return !isset($kept[$market_id][$id]);
    }));

    if ($unread) {
        foreach ($unread as $id) {
            $kept[$market_id][$id] = false;
        }

        foreach ((array) db_items("SELECT product_id, price FROM market_prices WHERE market_id = '" . $market_id . "' AND product_id IN (" . implode(',', $unread) . ")") as $row) {
            $kept[$market_id][(int) $row['product_id']] = (int) $row['price'];
        }
    }

    $prices = array();

    foreach ($product_ids as $id) {
        if ($kept[$market_id][$id] !== false) {
            $prices[$id] = $kept[$market_id][$id];
        }
    }

    return $prices;
}

/**
 * What a write changes, from the prices stored and the prices asked for.
 * A price of null or not above 0 takes the market's fixed price off; a
 * market not named is left as it is. Pure.
 *
 * @param array $stored market id => minor units
 * @param array $asked  market id => minor units or null
 * @return array  'set' (market id => minor units), 'remove' (market ids)
 */
function pg_market_prices_changes(array $stored, array $asked)
{
    $set = array();
    $remove = array();

    foreach ($asked as $market_id => $price) {
        $market_id = (int) $market_id;

        if ($market_id < 1) {
            continue;
        }

        if (($price === null) || ((int) $price <= 0)) {
            if (isset($stored[$market_id])) {
                $remove[] = $market_id;
            }

            continue;
        }

        if (!isset($stored[$market_id]) || ((int) $stored[$market_id] !== (int) $price)) {
            $set[$market_id] = (int) $price;
        }
    }

    return array('set' => $set, 'remove' => $remove);
}

/**
 * An amount of a market as the audit trail keeps it: a plain decimal and
 * the currency's code ("89.00 EUR"), without decimals in a currency that
 * has none ("8900 JPY"). The same for every reader, whatever their
 * language. Pure.
 *
 * @param int    $minor
 * @param string $code
 * @return string
 */
function pg_market_price_text($minor, $code)
{
    $minor = (int) $minor;

    return trim(sprintf('%.' . pg_money_decimals($minor / 100, $code) . 'F', $minor / 100) . ' ' . $code);
}

/**
 * The two sides of the audit line for a write of fixed prices: one field per
 * changed market under its export column heading ("price:Germany"), null
 * for no fixed price. A market with another's name, with none, or with one
 * the trail would take for a secret's field name goes by its id. Pure.
 *
 * @param array $stored  market id => minor units before the write
 * @param array $changes pg_market_prices_changes()
 * @param array $markets id => row with name and currency_code (pg_market_list())
 * @return array  array($before, $after)
 */
function pg_market_prices_trail(array $stored, array $changes, array $markets)
{
    $before = array();
    $after = array();

    foreach (array_merge(array_keys($changes['set']), $changes['remove']) as $market_id) {
        $market = $markets[$market_id] ?? array();
        $name = trim((string) ($market['name'] ?? ''));
        $key = PG_MARKET_PRICE_COLUMN_PREFIX . $name;

        if (($name === '') || array_key_exists($key, $before) || pg_audit_secret_key($key)) {
            $key = PG_MARKET_PRICE_COLUMN_PREFIX . '#' . $market_id;
        }

        $code = pg_market_price_currency($market);
        $before[$key] = isset($stored[$market_id]) ? pg_market_price_text($stored[$market_id], $code) : null;
        $after[$key] = isset($changes['set'][$market_id]) ? pg_market_price_text($changes['set'][$market_id], $code) : null;
    }

    return array($before, $after);
}

/**
 * The code of the currency a market's prices are in, the shop's own when
 * the market names none.
 *
 * @param array $market a pg_market_list() row
 * @return string
 */
function pg_market_price_currency(array $market)
{
    $code = pg_price_history_currency_code($market['currency_code'] ?? '');

    return ($code !== '') ? $code : pg_price_history_currency();
}

/**
 * The markets for the records of a write, read once a request: an import
 * writes thousands of products. Read again for a market it does not hold.
 *
 * @param int[] $market_ids
 * @return array  pg_market_list()
 */
function pg_market_prices_markets(array $market_ids)
{
    static $markets = null;

    if (($markets === null) || array_diff($market_ids, array_keys($markets))) {
        $markets = pg_market_list();
    }

    return $markets;
}

/**
 * Tells the audit trail and the price history what a write of fixed prices
 * changed. The first prices of a product this request is making are part of
 * its creation: they get no audit line of their own, and the history knows
 * no price before them.
 *
 * @param int   $product_id
 * @param array $stored  market id => minor units before the write
 * @param array $changes pg_market_prices_changes(), what was written of it
 * @return void
 */
function pg_market_prices_record($product_id, array $stored, array $changes)
{
    $markets = pg_market_prices_markets(array_merge(array_keys($changes['set']), $changes['remove']));
    $new = !$stored && (pg_audit_seen('products', $product_id) !== 'read');
    $actor = pg_audit_actor();

    if ($changes['set']) {
        $source = 'panel';

        if ($actor['source'] === 'api') {
            $source = 'api';
        } elseif (basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'import_products.php') {
            $source = 'import';
        }

        foreach ($changes['set'] as $market_id => $price) {
            pg_price_history_market_queue($product_id, $market_id, $stored[$market_id] ?? null, $price,
                pg_market_price_currency($markets[$market_id] ?? array()), $source, $new);
        }
    }

    if ($new || !pg_audit_ready()) {
        return;
    }

    list($before, $after) = pg_market_prices_trail($stored, $changes, $markets);
    $product = db_item("SELECT id, name, short_description FROM products WHERE id = '" . (int) $product_id . "'");

    pg_audit('update', 'product', $product_id, $before, $after, pg_audit_label_of('products', is_array($product) ? $product : array()));
}

/**
 * Writes a product's fixed prices (pg_market_prices_changes()) and records
 * what changed in the audit trail and the price history
 * (pg_market_prices_record()), so no caller does. A caller that changes a
 * product reads it with pg_audit_fetch('products', $id) first; one that has
 * not is taken to be making the product. A marketplace is sent the base
 * price, so nothing is queued for one.
 *
 * @param int   $product_id
 * @param array $asked market id => minor units or null
 * @return bool  whether anything was written
 */
function pg_market_prices_save($product_id, array $asked)
{
    $product_id = (int) $product_id;

    if (($product_id < 1) || !pg_market_prices_ready()) {
        return false;
    }

    $stored = pg_market_prices_for_product($product_id);
    $changes = pg_market_prices_changes($stored, $asked);

    if (!$changes['set'] && !$changes['remove']) {
        return false;
    }

    // Only a price that was written is told.
    $written = $changes;

    foreach ($changes['set'] as $market_id => $price) {
        if (!db_q("INSERT INTO market_prices (market_id, product_id, price) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE price = VALUES(price)", array((int) $market_id, $product_id, (int) $price))) {
            unset($written['set'][$market_id]);
        }
    }

    if ($changes['remove'] && !db_q("DELETE FROM market_prices WHERE product_id = '" . $product_id . "' AND market_id IN (" . implode(',', array_map('intval', $changes['remove'])) . ")")) {
        $written['remove'] = array();
    }

    if ($written['set'] || $written['remove']) {
        pg_market_prices_record($product_id, $stored, $written);
    }

    return true;
}

/**
 * Drops every fixed price of a product (it is deleted for good).
 *
 * @param int $product_id
 */
function pg_market_prices_delete_product($product_id)
{
    if (((int) $product_id > 0) && pg_market_prices_ready()) {
        db("DELETE FROM market_prices WHERE product_id = '" . (int) $product_id . "'");
    }
}

/**
 * Drops every fixed price of a market (it is deleted). The price history's
 * rows on the market's channel stay with the products, as a removed
 * marketplace account's do.
 *
 * @param int $market_id
 */
function pg_market_prices_delete_market($market_id)
{
    if (((int) $market_id > 0) && pg_schema_has('market_prices')) {
        db("DELETE FROM market_prices WHERE market_id = '" . (int) $market_id . "'");
    }
}

/**
 * How many products carry a fixed price in a market, Recycle Bin included:
 * a restored product is charged its row again.
 *
 * @param int $market_id
 * @return int
 */
function pg_market_prices_count_market($market_id)
{
    if (((int) $market_id < 1) || !pg_schema_has('market_prices')) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*) FROM market_prices WHERE market_id = '" . (int) $market_id . "'");
}

/**
 * How many of these products have a fixed price in any market.
 *
 * @param int[] $product_ids
 * @return int
 */
function pg_market_prices_count_products(array $product_ids)
{
    if (!$product_ids || !pg_market_prices_ready()) {
        return 0;
    }

    $count = 0;

    foreach (array_chunk(array_map('intval', $product_ids), 1000) as $ids) {
        $count += (int) db_value("SELECT COUNT(DISTINCT product_id) FROM market_prices WHERE product_id IN (" . implode(',', $ids) . ")");
    }

    return $count;
}

/**
 * Reads one typed price: '' is none (null), an amount is minor units,
 * anything else is refused (false). Pure but for the import's reader.
 *
 * @param string $value
 * @param string $currency  the market's currency; '1,250' is 1.25 in one
 *                          counted in thousandths where the site writes a
 *                          decimal comma
 * @return int|null|false
 */
function pg_market_price_cell($value, $currency = '')
{
    $value = trim((string) $value);

    if ($value === '') {
        return null;
    }

    if (strpos($value, '-') === 0) {
        return false;
    }

    $read = pg_products_import_price_read($value);

    if (($read['cents'] !== null) && pg_currency_thousandths($currency) && !preg_match('/^\d+\.\d+$/', $value)) {
        $read = pg_products_import_price_read(pg_amount_typed_figure($value));
    }

    return ($read['cents'] === null) ? false : (int) $read['cents'];
}

/**
 * The product form's posted fixed prices, read for the markets the card
 * drew (market_price_drawn_<id>): market id => minor units or null, and
 * the names of the markets whose price is not an amount. A price that is
 * still the one the form opened with (market_price_was_<id>) is not in the
 * list. A new price with a fraction in a market whose currency has no
 * decimals, or with a third decimal other than 0 in any, is left out too, with
 * its sentence in 'fractions'. Pure but for the reader.
 *
 * @param array $post
 * @param array $markets id => row with name, currency_code (pg_market_list())
 * @return array  'prices', 'refused', 'fractions'
 */
function pg_market_prices_posted(array $post, array $markets)
{
    $prices = array();
    $refused = array();
    $fractions = array();

    foreach ($markets as $market_id => $market) {
        $market_id = (int) $market_id;

        if (!isset($post['market_price_drawn_' . $market_id])) {
            continue;
        }

        $cell = isset($post['market_price_' . $market_id]) && is_scalar($post['market_price_' . $market_id]) ? (string) $post['market_price_' . $market_id] : '';
        $currency = (string) ($market['currency_code'] ?? '');
        // Typed, not a file's cell: the site's mark tells what 1.085 is.
        $price = pg_market_price_cell(preg_match('/^\s*\d+\.\d+\s*$/D', $cell) ? pg_amount_typed_figure($cell) : $cell, $currency);

        if (($price === false) || pg_amount_typed_unreadable($cell)) {
            $refused[] = (string) $market['name'];
            continue;
        }

        // Asked before the comparison below: 1.251 is not the 1.250 it opened
        // with.
        $fraction = pg_money_decimals_refusal((string) $market['name'], $cell, $currency);

        if ($fraction !== '') {
            $fractions[] = $fraction;
            continue;
        }

        // A price nobody changed on the form keeps what is stored now.
        $was = 'market_price_was_' . $market_id;

        if (isset($post[$was]) && is_scalar($post[$was]) && (pg_market_price_cell($post[$was], $currency) === $price)) {
            continue;
        }

        $fraction = pg_money_fraction_refusal((string) $market['name'], (int) $price, $currency);

        if ($fraction !== '') {
            $fractions[] = $fraction;
            continue;
        }

        $prices[$market_id] = $price;
    }

    return array('prices' => $prices, 'refused' => $refused, 'fractions' => $fractions);
}

/**
 * Saves the fixed prices the product form posted; a market whose price is
 * not an amount keeps its stored price and is named in the returned list.
 *
 * @param int   $product_id
 * @param array $post
 * @return array  names of the markets left as they were
 */
function pg_market_prices_save_posted($product_id, array $post)
{
    if (!pg_market_prices_ready()) {
        return array();
    }

    $read = pg_market_prices_posted($post, pg_market_list());

    if ($read['prices']) {
        pg_market_prices_save($product_id, $read['prices']);
    }

    return $read['refused'];
}

/**
 * The "Prices by market" card of the product form; '' on a site without a
 * market.
 *
 * @param int $product_id 0 for a new product
 * @return string HTML
 */
function pg_market_prices_card($product_id)
{
    if (!pg_market_prices_ready()) {
        return '';
    }

    $markets = pg_market_list();

    if ($markets === array()) {
        return '';
    }

    $symbols = array();

    foreach ((array) db_items("SELECT code, symbol FROM currencies") as $row) {
        $symbols[strtoupper(trim((string) $row['code']))] = (string) $row['symbol'];
    }

    return pg_market_prices_card_html($markets, pg_market_prices_for_product($product_id), $symbols,
        pg_bundle_summed($product_id) ? pg_bundle_price_gaps_note($product_id) : '');
}

/**
 * pg_market_prices_card()'s markup. A currency symbol is stored HTML and is
 * printed raw.
 *
 * @param array $markets id => row with name, currency_code, enabled
 * @param array $prices  market id => minor units
 * @param array $symbols currency code => symbol (HTML)
 * @param string $note   pg_bundle_price_gaps_note() of a bundle priced as the
 *                       sum of its products, HTML
 * @return string HTML
 */
function pg_market_prices_card_html(array $markets, array $prices, array $symbols, $note = '')
{
    $rows = '';

    foreach ($markets as $market_id => $market) {
        $market_id = (int) $market_id;
        $code = strtoupper(trim((string) $market['currency_code']));
        $symbol = isset($symbols[$code]) ? trim($symbols[$code]) : '';
        $value = isset($prices[$market_id]) ? sprintf('%01.' . pg_money_decimals($prices[$market_id] / 100, $code) . 'f', $prices[$market_id] / 100) : '';
        $field = 'market_price_' . $market_id;

        $rows .= '
                                    <div class="col-12 md:col-4 my-3">
                                        <label for="' . $field . '" class="form-label">' . h($market['name']) . ' <span class="pg-text-2">' . h($code) . '</span>'
            . (empty($market['enabled']) ? ' <span class="pg-pill pg-tone-gray">' . h(lang('Off')) . '</span>' : '') . '</label>
                                        <input type="hidden" name="market_price_drawn_' . $market_id . '" value="1" />
                                        <input type="hidden" name="market_price_was_' . $market_id . '" value="' . h($value) . '" />
                                        <label class="form-control form-adorn form-adorn-end">
                                            <span class="form-adorn-text" aria-hidden="true">' . (($symbol !== '') ? $symbol : h($code)) . '</span>
                                            <input value="' . h($value) . '" type="text" name="' . $field . '" id="' . $field . '" class="form-ghost" maxlength="13" inputmode="decimal" placeholder="' . h(lang('Converted')) . '" style="text-align:right;" />
                                        </label>
                                    </div>';
    }

    return '
                    <div class="col-12" id="pg_pb_sec_market_prices">
                        <div class="card mb-7">
                            <div class="card-header bg-reset border-0 d-flex align-items-center gap-3">
                                <i class="bi bi-globe-americas fg-primary"></i>
                                <span class="h5 mb-0 fg-primary fw-bold">' . h(lang('Prices by market')) . '</span>
                            </div>
                            <div class="card-body">
                                <div class="pg-field-help">' . h(lang('A fixed price in the market\'s currency. Left empty, the unit price is converted at the day\'s rate and rounded by the market\'s rule.')) . '</div>
                                ' . (($note !== '') ? '<div class="alert theme-info mt-3 mb-0" role="status">' . $note . '</div>' : '') . '
                                <div class="row">' . $rows . '
                                </div>
                            </div>
                        </div>
                    </div>';
}

/**
 * The export's price headings, one per market in the list's order. Pure.
 *
 * @param array $markets rows with name
 * @return array
 */
function pg_market_price_export_headings(array $markets)
{
    $headings = array();

    foreach ($markets as $market) {
        $headings[] = PG_MARKET_PRICE_COLUMN_PREFIX . (string) $market['name'];
    }

    return $headings;
}

/**
 * The export's price cells of one product, in the headings' order: the
 * fixed price as a decimal, '' for none. Pure.
 *
 * @param array $markets id => row
 * @param array $prices  market id => minor units
 * @return array
 */
function pg_market_price_export_cells(array $markets, array $prices)
{
    $cells = array();

    foreach ($markets as $market_id => $market) {
        $cells[] = isset($prices[(int) $market_id]) ? sprintf('%01.2f', $prices[(int) $market_id] / 100) : '';
    }

    return $cells;
}

/**
 * The fixed prices of several products, product id => (market id => minor
 * units), for the export.
 *
 * @param array $product_ids
 * @return array
 */
function pg_market_prices_by_product(array $product_ids)
{
    if (!$product_ids || !pg_market_prices_ready()) {
        return array();
    }

    $by_product = array();

    foreach ((array) db_items("SELECT market_id, product_id, price FROM market_prices WHERE product_id IN (" . implode(',', array_map('intval', $product_ids)) . ")") as $row) {
        $by_product[(int) $row['product_id']][(int) $row['market_id']] = (int) $row['price'];
    }

    return $by_product;
}

/**
 * Whether a heading is a market's price column (price:<name>). Pure.
 *
 * @param string $heading
 * @return bool
 */
function pg_market_price_is_column_heading($heading)
{
    $prefix = PG_MARKET_PRICE_COLUMN_PREFIX;

    return strtolower(substr(trim((string) $heading), 0, strlen($prefix))) === $prefix;
}

/**
 * The import's price columns: position => market id for each heading that
 * names a market (case and spaces aside, pg_list_search_fold(): a heading
 * typed in Turkish capitals, TÜRKİYE, is the market Türkiye), and the price
 * headings that name none. Pure.
 *
 * @param array $headings the file's first row
 * @param array $markets  id => row with name
 * @return array  'positions', 'unknown'
 */
function pg_market_price_import_columns(array $headings, array $markets)
{
    $by_name = array();

    foreach ($markets as $market_id => $market) {
        $by_name[pg_list_search_fold(trim((string) $market['name']))] = (int) $market_id;
    }

    $positions = array();
    $unknown = array();
    $prefix_length = strlen(PG_MARKET_PRICE_COLUMN_PREFIX);

    foreach (array_values($headings) as $position => $heading) {
        if (!pg_market_price_is_column_heading($heading)) {
            continue;
        }

        $heading = trim((string) $heading);
        $name = pg_list_search_fold(trim(substr($heading, $prefix_length)));

        if (isset($by_name[$name]) && !in_array($by_name[$name], $positions, true)) {
            $positions[$position] = $by_name[$name];
        } else {
            $unknown[] = $heading;
        }
    }

    return array('positions' => $positions, 'unknown' => $unknown);
}

/**
 * One import row's fixed prices: market id => minor units (0 takes the
 * price off); an empty cell leaves its market as it is. False when a cell
 * is not an amount, which leaves the row out. Pure but for the reader.
 *
 * @param array $row
 * @param array $positions position => market id
 * @param array $markets   id => row with currency_code
 * @param bool  $comma     the file writes its decimals with a comma
 * @return array|false
 */
function pg_market_price_import_row(array $row, array $positions, array $markets = array(), $comma = false)
{
    $prices = array();

    foreach ($positions as $position => $market_id) {
        $currency = (string) ($markets[$market_id]['currency_code'] ?? '');
        $price = pg_market_price_cell(pg_market_price_import_cell($row, $position, $comma), $currency);

        if ($price === false) {
            return false;
        }

        if ($price !== null) {
            $prices[(int) $market_id] = $price;
        }
    }

    return $prices;
}

/**
 * One market price cell of an import row, a decimal comma of the file made a
 * point (pg_products_import_comma_cell()). Pure.
 *
 * @param array $row
 * @param int   $position
 * @param bool  $comma
 * @return string
 */
function pg_market_price_import_cell(array $row, $position, $comma)
{
    $cell = trim(isset($row[$position]) ? (string) $row[$position] : '');

    return $comma ? pg_products_import_comma_cell($cell) : $cell;
}

/**
 * Why an import row's fixed prices are refused: a third decimal other than 0,
 * one sentence a cell under its column's heading. Plain text.
 *
 * @param array $row
 * @param array $positions position => market id
 * @param array $markets   id => row with name, currency_code
 * @param bool  $comma     the file writes its decimals with a comma
 * @return array
 */
function pg_market_price_import_refusals(array $row, array $positions, array $markets, $comma = false)
{
    $refusals = array();

    foreach ($positions as $position => $market_id) {
        $currency = (string) ($markets[$market_id]['currency_code'] ?? '');
        $refusal = pg_money_cell_refusal(
            PG_MARKET_PRICE_COLUMN_PREFIX . (string) ($markets[$market_id]['name'] ?? ''),
            pg_market_price_import_cell($row, $position, $comma),
            $currency);

        if ($refusal !== '') {
            $refusals[] = $refusal;
        }
    }

    return $refusals;
}

/**
 * An import row's fixed prices with each one whole in a market whose
 * currency has no decimals, and whether any was rounded. Pure.
 *
 * @param array $prices  market id => minor units (pg_market_price_import_row())
 * @param array $markets id => row with currency_code
 * @return array  'prices', 'rounded'
 */
function pg_market_prices_whole(array $prices, array $markets)
{
    $rounded = false;

    foreach ($prices as $market_id => $price) {
        $prices[$market_id] = pg_round_to_step($price, pg_currency_minor_step((string) ($markets[$market_id]['currency_code'] ?? '')));
        $rounded = $rounded || ($prices[$market_id] !== $price);
    }

    return array('prices' => $prices, 'rounded' => $rounded);
}

// ── The price a page shows ──────────────────────────────────────────────

/**
 * How the visitor's market converts, as the cart's own state
 * (pg_market_cart_state_for()); null for a visitor in no market.
 *
 * @return array|null
 */
function pg_market_visitor_state()
{
    if (!pg_market_pricing()) {
        return null;
    }

    return pg_market_cart_state_for(
        VISITOR_MARKET_ID,
        defined('VISITOR_CURRENCY_CODE') ? VISITOR_CURRENCY_CODE : '',
        VISITOR_CURRENCY_EXCHANGE_RATE,
        defined('VISITOR_MARKET_ROUNDING') ? VISITOR_MARKET_ROUNDING : 'none',
        defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''
    );
}

/**
 * The offers on each product that get_discounted_product_prices() last read
 * in this request, product id => rows of amount, percentage and end_date.
 * It keeps them here on every site, whoever asks: a visitor's price, a
 * product feed's (a job is in no market itself) and a fixed price's history
 * are worked out on the market's list price. The rows are base figures, the
 * same for every market. Reads them itself when a page has not.
 *
 * @param bool       $for_member the signed-in visitor's view, or everybody's
 * @param array|null $set        what get_discounted_product_prices() found
 * @return array
 */
function pg_market_visitor_offers($for_member = true, $set = null)
{
    static $offers = array();

    $view = $for_member ? 1 : 0;

    if ($set !== null) {
        $offers[$view] = $set;
    } elseif (!isset($offers[$view])) {
        $offers[$view] = array();
        get_discounted_product_prices($for_member);
    }

    return $offers[$view];
}

/**
 * What a product costs the visitor in their market
 * (pg_market_product_price_for()), in the market's currency; null for a
 * visitor in no market, whose price is the base one. A list calls
 * pg_market_prices_read() first, so the fixed prices take one query.
 *
 * @param int              $product_id
 * @param int|float|string $base_minor products.price
 * @param bool             $for_member false: the price everybody gets
 * @return array|null  list, price, source, offer
 */
function pg_market_visitor_price($product_id, $base_minor, $for_member = true)
{
    $state = pg_market_visitor_state();

    if ($state === null) {
        return null;
    }

    $product_id = (int) $product_id;
    $offers = pg_market_visitor_offers($for_member);
    $members = $for_member ? pg_erp_member_prices() : array();

    return pg_market_product_price_for(
        $state,
        $base_minor,
        pg_market_fixed_price($state['market_id'], $product_id),
        $offers[$product_id] ?? array(),
        $members[$product_id] ?? null
    );
}

/**
 * A product's list price in the visitor's market, before any offer; null for
 * a visitor in no market.
 *
 * @param int              $product_id
 * @param int|float|string $base_minor products.price
 * @return int|null
 */
function pg_market_visitor_list_price($product_id, $base_minor)
{
    $state = pg_market_visitor_state();

    return ($state === null) ? null
        : pg_market_list_price_for($state, $base_minor, pg_market_fixed_price($state['market_id'], (int) $product_id));
}

/**
 * Reads the fixed prices of a list's products together, before the list
 * asks for them one by one, which of them hold a tax the list says
 * (pg_tax_note_read()) and which have a content (pg_unit_price_products()).
 * No fixed prices for a visitor in no market.
 *
 * @param array $products ids, or rows with an id (a product group's row is left out)
 * @return void
 */
function pg_market_prices_read($products)
{
    $ids = array();

    foreach ((array) $products as $product) {
        if (!is_array($product)) {
            $ids[] = $product;
        } elseif (isset($product['id']) && (!isset($product['type']) || ($product['type'] === 'product'))) {
            $ids[] = $product['id'];
        }
    }

    pg_tax_note_read($ids);
    pg_unit_price_products($ids);

    if (pg_market_pricing()) {
        pg_market_fixed_prices(VISITOR_MARKET_ID, $ids);
    }
}

/**
 * The two figures a page prints: the price, and the list price it is struck
 * through beside, the same figure when nothing is. An agreed price at or
 * above the list price stands alone. Pure.
 *
 * @param array $price pg_market_product_price_for()
 * @return array  list, price
 */
function pg_market_price_pair($price)
{
    return array('list' => max((int) $price['list'], (int) $price['price']), 'price' => (int) $price['price']);
}

/**
 * A base figure of a product as a cart in no market charges it: whole units
 * where the shop's own currency has no decimals (15% off 1,999 JPY is 1,699,
 * not 1,699.15), else what is given.
 *
 * @param mixed $minor
 * @return mixed
 */
function pg_market_own_minor($minor)
{
    $step = pg_market_cart_step_for(null);

    return (($step > 1) && is_numeric($minor)) ? pg_round_to_step((int) round((float) $minor), $step) : $minor;
}

/**
 * A product's list price and the price the visitor pays, as a page shows
 * them: in a market in its currency ('market' is true: print them with
 * pg_shown_money(), never convert them again), otherwise the base figures
 * given.
 *
 * @param int                   $product_id
 * @param int|float|string      $base_minor  products.price
 * @param int|float|string|null $offer_minor the product's entry in
 *                                           get_discounted_product_prices(), null for none
 * @param bool                  $for_member  false: the price everybody gets
 * @return array  list, price, market
 */
function pg_product_price_shown($product_id, $base_minor, $offer_minor = null, $for_member = true)
{
    $price = pg_market_visitor_price($product_id, $base_minor, $for_member);

    if ($price !== null) {
        return pg_market_price_pair($price) + array('market' => true);
    }

    $base_minor = (int) pg_market_own_minor((int) round((float) $base_minor));

    return array(
        'list' => $base_minor,
        'price' => is_numeric($offer_minor) ? (int) pg_market_own_minor((int) round((float) $offer_minor)) : $base_minor,
        'market' => false,
    );
}

/**
 * prepare_price_for_output() for a product: in a market it prints the
 * product's price there, worked out from its base price; otherwise what it
 * is given. In HTML the price per kilo, litre, metre or piece
 * (pg_unit_price_html()) and "Tax included" (pg_tax_note_html()) follow it.
 *
 * @param int              $product_id
 * @param int|float|string $original_price   products.price
 * @param bool             $discounted
 * @param int|float|string $discounted_price
 * @param string           $format           html or plain_text
 * @param bool             $show_code
 * @param bool             $show_html_entity_symbol
 * @return string
 */
function pg_product_price_output($product_id, $original_price, $discounted, $discounted_price, $format, $show_code = true, $show_html_entity_symbol = true)
{
    pg_market_cache_note();
    $price = pg_market_visitor_price($product_id, $original_price);
    $pair = ($price === null) ? null : pg_market_price_pair($price);
    $notes = '';

    if ($format === 'html') {
        $shown = ($pair === null) ? pg_product_price_shown($product_id, $original_price, $discounted ? $discounted_price : null) : $pair;
        $notes = pg_unit_price_html($product_id, $shown['price']) . pg_tax_note_html($product_id);
    }

    if ($pair === null) {
        return prepare_price_for_output(pg_market_own_minor($original_price), $discounted, pg_market_own_minor($discounted_price), $format, $show_code, $show_html_entity_symbol) . $notes;
    }

    return pg_shown_price_output($pair['list'], $pair['price'] < $pair['list'], $pair['price'], $format, $show_code, $show_html_entity_symbol) . $notes;
}

/**
 * prepare_price_for_output() for figures already worked out for the visitor
 * (pg_product_price_shown(), pg_price_range_shown()): in a market they are
 * in its currency and are printed as they are.
 *
 * @param int|float|string $original_price
 * @param bool             $discounted
 * @param int|float|string $discounted_price
 * @param string           $format
 * @param bool             $show_code
 * @param bool             $show_html_entity_symbol
 * @return string
 */
function pg_shown_price_output($original_price, $discounted, $discounted_price, $format, $show_code = true, $show_html_entity_symbol = true)
{
    return pg_market_as_shown(function () use ($original_price, $discounted, $discounted_price, $format, $show_code, $show_html_entity_symbol) {
        return prepare_price_for_output($original_price, $discounted, $discounted_price, $format, $show_code, $show_html_entity_symbol);
    });
}

/**
 * pg_visitor_money() for such a figure.
 *
 * @param int|float   $minor
 * @param string|null $symbol
 * @return string HTML
 */
function pg_shown_money($minor, $symbol = null)
{
    return pg_market_as_shown(function () use ($minor, $symbol) {
        return pg_visitor_money($minor / 100, $symbol);
    });
}

/**
 * pg_visitor_money_text() for such a figure.
 *
 * @param int|float   $minor
 * @param string|null $symbol
 * @return string
 */
function pg_shown_money_text($minor, $symbol = null)
{
    return pg_market_as_shown(function () use ($minor, $symbol) {
        return pg_visitor_money_text($minor / 100, $symbol);
    });
}

/**
 * _pg_format_price_with_discount() for such figures.
 *
 * @param int         $list
 * @param int         $price
 * @param string|null $symbol
 * @return string HTML
 */
function pg_shown_price_block($list, $price, $symbol)
{
    return pg_market_as_shown(function () use ($list, $price, $symbol) {
        return _pg_format_price_with_discount($list, $price, $symbol);
    });
}

/**
 * Runs a money function with the visitor's market currency as the display
 * (pg_order_display()), so it prints its amounts as they are; the display
 * before is put back. Outside a market it only runs it.
 *
 * @param callable $print
 * @return string
 */
function pg_market_as_shown($print)
{
    pg_market_cache_note();

    if (!pg_market_pricing()) {
        return $print();
    }

    $before = pg_order_display();

    pg_order_display(array(
        'code'   => pg_order_currency_code(defined('VISITOR_CURRENCY_CODE') ? VISITOR_CURRENCY_CODE : ''),
        'symbol' => defined('VISITOR_CURRENCY_SYMBOL') ? (string) VISITOR_CURRENCY_SYMBOL : '',
        'suffix' => defined('VISITOR_CURRENCY_CODE_FOR_OUTPUT') ? (string) VISITOR_CURRENCY_CODE_FOR_OUTPUT : '',
        'rate'   => 1.0,
    ));

    try {
        return $print();
    } finally {
        pg_order_display_end($before);
    }
}

/**
 * A group's price range in a market with one more product in it, or with
 * the range of a group below it. Pure.
 *
 * @param array|null $range      smallest_price, largest_price, original_price,
 *                               discounted; null to start
 * @param array      $pair       list, price; a range's smallest price for a group
 * @param int|null   $original   the group below's original price
 * @param bool|null  $discounted whether the group below has a reduced product
 * @return array
 */
function pg_market_range_with($range, $pair, $original = null, $discounted = null)
{
    $discounted = ($discounted === null) ? ($pair['price'] < $pair['list']) : $discounted;
    $original = ($original === null) ? $pair['list'] : $original;

    if ($range === null) {
        $range = array('smallest_price' => $pair['price'], 'largest_price' => $pair['price'], 'original_price' => 0, 'discounted' => false);
    }

    $range['smallest_price'] = min($range['smallest_price'], $pair['price']);
    $range['largest_price'] = max($range['largest_price'], $pair['price']);

    if ($discounted) {
        $range['original_price'] = $original;
        $range['discounted'] = true;
    }

    return $range;
}

/**
 * A get_price_range() result with the figures to print
 * (pg_shown_price_output()): the market's own when the visitor is in one.
 * The result itself keeps the base figures, which a site's page layout may
 * read. Pure.
 *
 * @param array $range
 * @return array
 */
function pg_price_range_shown($range)
{
    if (!isset($range['market']) || !is_array($range['market'])) {
        foreach (array('smallest_price', 'largest_price', 'original_price') as $key) {
            if (isset($range[$key])) {
                $range[$key] = pg_market_own_minor($range[$key]);
            }
        }

        return $range;
    }

    foreach (array('smallest_price', 'largest_price', 'original_price') as $key) {
        $range[$key] = $range['market'][$key];
    }

    $range['discounted_products_exist'] = $range['market']['discounted'];

    return $range;
}

/**
 * Offer rows as amounts off a product's list price in a market: an amount
 * converted at the rate, a percentage as what it takes off that list price
 * in the currency's smallest unit, as the cart charges it. Pure.
 *
 * @param array|null $state
 * @param array      $offers rows with 'amount' (base minor units) and 'percentage'
 * @param int        $list   the product's list price in the market
 * @return array
 */
function pg_market_offers_for($state, $offers, $list)
{
    if ($state === null) {
        return $offers;
    }

    foreach ($offers as $key => $offer) {
        $price = pg_market_product_price_for($state, 0, $list, array($offer))['price'];
        $offers[$key]['amount'] = (int) $list - $price;
        $offers[$key]['percentage'] = 0;
    }

    return $offers;
}

/**
 * The reference price (pg_price_history_reference()) of a product sold at
 * its converted base price in the visitor's market: a lowest or compare-at
 * price stays a base figure, the current one is the price shown. Pure.
 *
 * @param array $reference price, kind, days
 * @param int   $shown     the price the page shows, in the market's currency
 * @return array  with 'market' => true when the price is in the market's
 *                currency already
 */
function pg_market_reference_for($reference, $shown)
{
    if ($reference['kind'] === 'current') {
        $reference['price'] = (int) $shown;
        $reference['kind'] = 'current';
        $reference['market'] = true;
    }

    return $reference;
}
