<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the catalogue as the document editors see it.
 *
 * A product on an invoice or a delivery note line is picked from the store's
 * own catalogue: found by its name (short_description - the name column is
 * the SKU), its SKU or its barcode, and it brings its price, its VAT rate,
 * what is in stock, and the automatic campaign the store is running on it.
 * Nothing here writes; the editors read and the operator decides.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * The store's own state as a state code of its country, '' when the site
 * does not know it. The store's sale is taxed as the checkout taxes that
 * address: the zone that names the state, else the zone that covers the
 * whole country (get_tax_rate_for_address()). The state is read from the
 * organization's address.
 *
 * @return string
 */
function erp_store_tax_state()
{
    static $code = null;

    if ($code === null) {
        $code = erp_zone_state(defined('ORGANIZATION_STATE') ? (string) ORGANIZATION_STATE : '', erp_default_country_code());
    }

    return $code;
}

/**
 * A state as the tax lookup reads it: the code of the country's state that
 * has this code or name, '' when the site does not know it. A known state
 * that no zone names takes the zone that covers the whole country, or no
 * zone (get_tax_rate_for_address(), owner poll 29).
 *
 * @param string $state  A state code or name
 * @param string $country_code
 * @return string
 */
function erp_zone_state($state, $country_code)
{
    static $cache = array();

    $state = trim((string) $state);
    $country = strtoupper(trim((string) $country_code));

    if (($state === '') || ($country === '')) {
        return '';
    }

    $key = $country . '|' . $state;

    if (!isset($cache[$key])) {
        $cache[$key] = erp_state_code($state, $country);
    }

    return $cache[$key];
}

/**
 * Whether the tax zones of a country are drawn by state only: some state of
 * it belongs to a zone and no zone covers the whole country (a zone that
 * lists the country and none of its states). Then a buyer with no state to
 * go by is in no zone the store can tell, which is how a US shop collects
 * only where it must; with a whole-country zone the checkout taxes such a
 * buyer by it.
 *
 * @param string $country_code
 * @return bool
 */
function erp_country_has_state_zones($country_code)
{
    static $cache = array();

    $country = strtoupper(trim((string) $country_code));

    if ($country === '') {
        return false;
    }

    if (!isset($cache[$country])) {
        $where = "c.code = '" . escape($country) . "'";

        $cache[$country] = erp_zone_drawn_by_state(
            (int) db_value("SELECT COUNT(*) FROM tax_zones_states_xref x
                INNER JOIN states s ON s.id = x.state_id
                INNER JOIN countries c ON c.id = s.country_id
                WHERE " . $where),
            (int) db_value("SELECT COUNT(*) FROM tax_zones_countries_xref cx
                INNER JOIN countries c ON c.id = cx.country_id
                WHERE " . $where . "
                AND NOT EXISTS (SELECT 1 FROM tax_zones_states_xref sx
                    INNER JOIN states s ON s.id = sx.state_id
                    WHERE sx.tax_zone_id = cx.tax_zone_id AND s.country_id = cx.country_id)"));
    }

    return $cache[$country];
}

/**
 * erp_country_has_state_zones() from its counts. Pure.
 *
 * @param int $state_links the country's state links in tax zones
 * @param int $whole_zones the zones that cover the whole country
 * @return bool
 */
function erp_zone_drawn_by_state($state_links, $whole_zones)
{
    return ((int) $state_links > 0) && ((int) $whole_zones === 0);
}

/**
 * How an account's rate is found (erp_account_zone_rate()). Pure.
 * 'lookup': the checkout's lookup for the country and the state, which
 * takes the zone naming the state, else the whole-country zone, else none;
 * 'store': the store's rate, for an account in the store's country with no
 * state where the zones are drawn by state only; 'none': no tax, for an
 * account with no state the site knows in such a country.
 *
 * @param string $country     the account's country code
 * @param string $state_given the state typed on the card
 * @param string $state_code  erp_zone_state(): the known state's code, or ''
 * @param bool   $state_drawn erp_country_has_state_zones()
 * @param string $own_country the store's country code
 * @return string 'lookup', 'store' or 'none'
 */
function erp_account_zone_rate_source($country, $state_given, $state_code, $state_drawn, $own_country)
{
    if (((string) $state_code === '') && $state_drawn) {
        return (((string) $country === (string) $own_country) && (trim((string) $state_given) === '')) ? 'store' : 'none';
    }

    return 'lookup';
}

/**
 * The address whose tax zone a sale to an account is taxed in, the way the
 * checkout taxes a buyer by where the goods go (erp_account_zone_rate_source()).
 * The store's own stands in when the account has no country, or is in the
 * store's country with no state where the zones are drawn by state only.
 *
 * @param int $account_id
 * @return array|null [country code, state code], null for a buyer no zone can be told for
 */
function erp_account_tax_place($account_id)
{
    $account = ((int) $account_id > 0) ? erp_account((int) $account_id) : null;
    $country = is_array($account) ? strtoupper(trim((string) $account['country_code'])) : '';
    $source = 'store';
    $state = '';

    if ($country !== '') {
        $state_given = trim((string) ($account['state'] ?? ''));
        $state = erp_zone_state($state_given, $country);
        $source = erp_account_zone_rate_source($country, $state_given, $state, erp_country_has_state_zones($country), erp_default_country_code());
    }

    if ($source === 'store') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_shop_rate.php');

        // As pg_shop_zone_rate() reads it.
        $country = pg_erp_store_country();
        $state = pg_shop_state();
    }

    return (($source === 'none') || ($country === '')) ? null : array($country, $state);
}

/**
 * The tax rate a product without one of its own is sold at to an account:
 * that of the tax zone of erp_account_tax_place(). A buyer in no zone at all -
 * abroad, or in a state that no zone names where no zone covers the whole
 * country - is charged none.
 *
 * @param int $account_id
 * @return float
 */
function erp_account_zone_rate($account_id)
{
    static $cache = array();

    $account_id = (int) $account_id;

    if (!isset($cache[$account_id])) {
        $place = erp_account_tax_place($account_id);
        $cache[$account_id] = ($place === null) ? 0.0 : (float) get_tax_rate_for_address($place[0], $place[1]);
    }

    return $cache[$account_id];
}

/**
 * The tax zone rate of a sale made at the store, the way the checkout would
 * tax a buyer standing at the counter: the store's country and its state
 * (pg_shop_zone_rate()). false when the store is in no zone,
 * which is what get_default_tax_rate() answers too.
 *
 * @return string|false
 */
function erp_store_zone_rate()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_shop_rate.php');

    return pg_shop_zone_rate();
}

/**
 * The tax rate a product without one of its own is sold at from the store:
 * the store's tax zone (erp_store_zone_rate()). Read once per request.
 *
 * @return float
 */
function erp_default_tax_rate()
{
    return (float) erp_store_zone_rate();
}

/**
 * The name the store gives its sales tax (config.erp_tax_name), '' when it
 * keeps the default, VAT. Read once per request.
 *
 * @return string
 */
function erp_tax_name()
{
    static $name = null;

    if ($name === null) {
        $name = (function_exists('waf_table_has_column') && waf_table_has_column('config', 'erp_tax_name'))
            ? trim((string) db_value("SELECT erp_tax_name FROM config LIMIT 1"))
            : '';
    }

    return $name;
}

/**
 * A caption that names the tax, in the store's word for it: VAT (KDV) by
 * default, or the name set in the ERP settings (Sales tax, GST, ...). The
 * default keeps its own translations; a custom name is set into a phrase.
 *
 * @param string $which  tax | amount | rate | percent | calculated |
 *                       deductible | report | invoice_tax | included |
 *                       excluding | subtotal_excl | added
 * @return string
 */
function erp_tax_label($which = 'tax')
{
    $name = erp_tax_name();

    if ($name === '') {
        $labels = array(
            'tax' => lang('VAT'),
            'amount' => lang('VAT Amount'),
            'rate' => lang('VAT Rate'),
            'percent' => lang('VAT %'),
            'calculated' => lang('Calculated VAT'),
            'deductible' => lang('Deductible VAT'),
            'report' => lang('VAT report'),
            'invoice_tax' => lang('Invoice VAT'),
            'included' => lang('VAT included'),
            'excluding' => lang('Excluding VAT'),
            'subtotal_excl' => lang('Subtotal (excl. VAT)'),
            'added' => lang('VAT added at the total'),
        );
    } else {
        $labels = array(
            'tax' => $name,
            'amount' => lang(array('string' => '{var:1} amount', 'vars' => $name)),
            'rate' => lang(array('string' => '{var:1} rate', 'vars' => $name)),
            'percent' => $name . ' %',
            'calculated' => lang(array('string' => 'Calculated {var:1}', 'vars' => $name)),
            'deductible' => lang(array('string' => 'Deductible {var:1}', 'vars' => $name)),
            'report' => lang(array('string' => '{var:1} report', 'vars' => $name)),
            'invoice_tax' => lang(array('string' => 'Invoice {var:1} total', 'vars' => $name)),
            'included' => lang(array('string' => '{var:1} included', 'vars' => $name)),
            'excluding' => lang(array('string' => 'Excluding {var:1}', 'vars' => $name)),
            'subtotal_excl' => lang(array('string' => 'Subtotal (excl. {var:1})', 'vars' => $name)),
            'added' => lang(array('string' => '{var:1} added at the total', 'vars' => $name)),
        );
    }

    return isset($labels[$which]) ? $labels[$which] : $labels['tax'];
}

/**
 * The heading over a line's tax on a document that carries the second tax:
 * the line's amount holds both taxes (tax_total), so the column is named for
 * both - "VAT + PST", "VAT + PST amount" - while the totals name each one.
 * Without a second tax it is erp_tax_label($which).
 *
 * @param string $which     tax | amount
 * @param bool   $has_tax2  Whether the document carries the second tax
 * @return string
 */
function erp_line_tax_label($which, $has_tax2)
{
    if (!$has_tax2) {
        return erp_tax_label($which);
    }

    $pair = erp_tax_label('tax') . ' + ' . ((erp_tax2_name() !== '') ? erp_tax2_name() : lang('Second tax'));

    return ($which === 'amount') ? lang(array('string' => '{var:1} amount', 'vars' => $pair)) : $pair;
}

/**
 * Whether an order's shipping and surcharge carry tax on its invoice
 * (config.erp_shipping_tax, 4.76). Where VAT applies the charge for
 * delivering goods is part of the supply and is taxed with them; a United
 * States store's checkout collects sales tax on the goods alone, so there the
 * charges are left untaxed unless the settings say otherwise. The checkout
 * asks the same to keep an order's totals reachable, so the rule lives with
 * it (pg_order_charges_taxed()).
 *
 * @return bool
 */
function erp_shipping_taxed()
{
    return pg_order_charges_taxed();
}

/**
 * The name of the second tax a line may carry (config.erp_tax2_name), ''
 * when there is none. Some places charge two taxes on the same amount - a
 * Canadian sale carries GST and PST, each at its own rate on the line's net -
 * and a store there names the second one in the ERP settings.
 *
 * @return string
 */
function erp_tax2_name()
{
    static $name = null;

    if ($name === null) {
        $name = (function_exists('waf_table_has_column') && waf_table_has_column('config', 'erp_tax2_name'))
            ? trim((string) db_value("SELECT erp_tax2_name FROM config LIMIT 1"))
            : '';
    }

    return $name;
}

/**
 * Whether invoice lines carry the second tax columns (4.75).
 *
 * @return bool
 */
function erp_invoice_lines_have_tax2()
{
    static $has = null;

    if ($has === null) {
        $has = function_exists('waf_table_has_column') && waf_table_has_column('erp_invoice_items', 'tax2_amount')
            && waf_table_has_column('erp_invoices', 'tax2_total');
    }

    return $has;
}

/**
 * Whether new lines take a second tax: the store names one and the columns
 * are there. A document that already carries one keeps showing it whatever
 * the setting says now.
 *
 * @return bool
 */
function erp_tax2_enabled()
{
    return (erp_tax2_name() !== '') && erp_invoice_lines_have_tax2();
}

/**
 * The SET pairs that store a line's second tax, or '' before the upgrade.
 *
 * @param array $line  tax2_rate, tax2_amount
 * @return string  SQL ending in a comma, or ''
 */
function erp_tax2_line_sql($line)
{
    if (!erp_invoice_lines_have_tax2()) {
        return '';
    }

    return "
                tax2_rate = '" . escape(number_format((float) ($line['tax2_rate'] ?? 0), 3, '.', '')) . "',
                tax2_amount = '" . (int) ($line['tax2_amount'] ?? 0) . "',";
}

/**
 * The SET pair that stores a document's second tax total, or '' before the
 * upgrade.
 *
 * @param array $totals  tax2_total
 * @return string  SQL ending in a comma, or ''
 */
function erp_tax2_total_sql($totals)
{
    if (!erp_invoice_lines_have_tax2()) {
        return '';
    }

    return "
            tax2_total = '" . (int) ($totals['tax2_total'] ?? 0) . "',";
}

/**
 * The columns a line needs from a product row.
 *
 * @return string
 */
function erp_product_columns($alias = 'p')
{
    return $alias . ".id, " . $alias . ".name, " . $alias . ".short_description, " . $alias . ".price, " . $alias . ".taxable, " . $alias . ".tax_rate,
        " . $alias . ".enabled, " . $alias . ".inventory, " . $alias . ".inventory_quantity, " . $alias . ".out_of_stock,
        " . $alias . ".image_name" . (erp_on_behalf_ready('products') ? ", " . $alias . ".on_behalf" : '')
        . (pg_schema_has('products', 'tax_class') ? ", " . $alias . ".tax_class" : '');
}

/**
 * Products matching what was typed.
 *
 * The name (short_description) is what people know a product by; the SKU
 * (name) is what the shelf label says; a barcode is what the scanner reads.
 * All three are searched, and the MPN and GTIN (pg_product_search_sql()), the
 * product a code names first. Disabled products are
 * offered too - a bill for a product no longer on sale is still a bill -
 * marked so the editor can say so. Products in the Recycle Bin are not: they
 * were deleted, and are offered again once they are restored.
 *
 * @param string $query
 * @param int    $limit
 * @param int    $account_id  The account the document is for (erp_account_zone_rate())
 * @return array  See erp_product_for_line()
 */
function erp_product_search($query, $limit = 20, $account_id = 0)
{
    $query = trim((string) $query);

    if ($query === '') {
        return array();
    }

    $limit = max(1, min(50, (int) $limit));

    $found = array();

    // A scanner types the whole code and nothing else; an exact barcode is
    // the product, before any name that happens to contain the digits.
    $by_barcode = erp_product_by_barcode($query);

    if (is_array($by_barcode) && pg_catalog_product_binned($by_barcode['id'])) {
        $by_barcode = null;
    }

    if (is_array($by_barcode)) {
        $found[(int) $by_barcode['id']] = $by_barcode;
    }

    $rows = (array) db_items("SELECT " . erp_product_columns('p') . "
        FROM products p
        WHERE " . pg_product_search_sql($query, 'p') . pg_catalog_bin_live_sql('p') . "
        ORDER BY " . pg_product_search_order_sql($query, 'p') . "p.enabled DESC, p.short_description ASC, p.name ASC, p.id ASC
        LIMIT " . $limit);

    foreach ($rows as $row) {
        $found += array((int) $row['id'] => $row);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
    $results = array();

    foreach (pg_product_rows_pictures_shown(array_slice($found, 0, $limit)) as $row) {
        $results[] = erp_product_for_line($row, $account_id);
    }

    return $results;
}

/**
 * The product a barcode names, or null.
 *
 * With the barcode feature on, the product_barcodes table; without it the
 * SKU doubles as the code, the way the local-sale screen reads a scan. Last
 * the GTIN and MPN, when they are one product's (pg_whole_code_product()).
 *
 * @param string $barcode
 * @return array|null  A products row
 */
function erp_product_by_barcode($barcode)
{
    $barcode = trim((string) $barcode);

    if (($barcode === '') || (mb_strlen($barcode) > 100)) {
        return null;
    }

    $product_id = 0;

    if (defined('BARCODE_ENABLED') && BARCODE_ENABLED && function_exists('waf_table_has_column') && waf_table_has_column('product_barcodes', 'barcode')) {
        $product_id = (int) db_value("SELECT product_id FROM product_barcodes WHERE barcode = '" . escape($barcode) . "' LIMIT 1");
    }

    if ($product_id <= 0) {
        $product_id = (int) db_value("SELECT id FROM products WHERE name = '" . escape($barcode) . "' LIMIT 1");
    }

    if ($product_id <= 0) {
        $whole = pg_whole_code_product($barcode);
        $product_id = $whole['id'];
    }

    if ($product_id <= 0) {
        return null;
    }

    $row = db_item("SELECT " . erp_product_columns('p') . " FROM products p WHERE p.id = '" . $product_id . "' LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * Product ids from one comma-separated string: whole numbers above zero,
 * each once, in the order given, at most $max of them. Anything else (an
 * array, letters, a minus) is left out.
 *
 * @param mixed $raw
 * @param int   $max
 * @return int[]
 */
function erp_product_ids_in($raw, $max)
{
    if (!is_string($raw)) {
        return array();
    }

    $ids = array();

    foreach (explode(',', $raw) as $part) {
        $part = trim($part);

        if (!ctype_digit($part) || ((int) $part <= 0) || in_array((int) $part, $ids, true)) {
            continue;
        }

        $ids[] = (int) $part;

        if (count($ids) >= (int) $max) {
            break;
        }
    }

    return $ids;
}

/**
 * The products a document's lines carry, read again for an account: the
 * line editor reprices its lines with them when the account changes.
 * Keyed by product id; a product deleted or in the Recycle Bin is left out.
 *
 * @param int[] $ids         From erp_product_ids_in()
 * @param int   $account_id  The account the document is for now
 * @return array  product id => see erp_product_for_line()
 */
function erp_products_for_lines(array $ids, $account_id = 0)
{
    $out = array();

    if (!$ids) {
        return $out;
    }

    $rows = (array) db_items("SELECT " . erp_product_columns('p') . "
        FROM products p
        WHERE p.id IN ('" . implode("','", array_map('intval', $ids)) . "')" . pg_catalog_bin_live_sql('p'));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

    foreach (pg_product_rows_pictures_shown($rows) as $row) {
        $out[(int) $row['id']] = erp_product_for_line($row, $account_id);
    }

    return $out;
}

/**
 * One product, by id, in the line shape.
 *
 * @param int $product_id
 * @return array|null
 */
function erp_product_line_data($product_id)
{
    $row = db_item("SELECT " . erp_product_columns('p') . " FROM products p WHERE p.id = '" . (int) $product_id . "' LIMIT 1");

    return is_array($row) ? erp_product_for_line($row) : null;
}

/**
 * The tax rate a line starts with when its product is picked: the product's
 * own, or the zone rate of the account's address (the store's, without an
 * account) when the product leaves it to the zone. A product that is not
 * taxable starts at 0% wherever the account is, as at the checkout and the
 * counter (pg_order_line_tax_rate()).
 *
 * @param array $row         products row: taxable, tax_rate
 * @param int   $account_id
 * @return array ['rate' => float, 'source' => 'product' | 'zone']
 */
function erp_product_line_rate($row, $account_id = 0)
{
    if (isset($row['taxable']) && !(int) $row['taxable']) {
        return array('rate' => 0.0, 'source' => 'product');
    }

    if (isset($row['tax_rate']) && ($row['tax_rate'] !== '')) {
        return array('rate' => (float) $row['tax_rate'], 'source' => 'product');
    }

    return array(
        'rate' => ((int) $account_id > 0) ? erp_account_zone_rate($account_id) : erp_default_tax_rate(),
        'source' => 'zone',
    );
}

/**
 * The rate of the tax a product's price holds for the buyer of a line, 0 where
 * it holds none: a shop whose prices do not include their tax, a product that
 * is not taxable or whose own rate is 0. A buyer who pays tax pays the typed
 * price, so it holds the line's own rate; one who pays none is sold at the
 * price less the shop's own rate, as at the checkout
 * (docs/memory/commerce/prices-with-tax-rule.md). Pure.
 *
 * @param bool             $include    pg_prices_include_tax()
 * @param array            $line_rate  erp_product_line_rate()
 * @param float|int|string|false $own  pg_shop_own_rate(), false for none
 * @return float
 */
function erp_product_price_tax_rate($include, $line_rate, $own)
{
    if (!$include) {
        return 0.0;
    }

    if ((float) $line_rate['rate'] > 0) {
        return (float) $line_rate['rate'];
    }

    return ($line_rate['source'] === 'zone') ? max(0.0, (float) $own) : 0.0;
}

/**
 * What erp_product_line_rate() reads of several products, and whether they are
 * paid on the customer's behalf. A product deleted or in the Recycle Bin is
 * left out.
 *
 * @param int[] $ids
 * @return array  product id => row
 */
function erp_product_rate_rows(array $ids)
{
    $out = array();
    $ids = array_filter(array_unique(array_map('intval', $ids)));

    if (!$ids) {
        return $out;
    }

    foreach ((array) db_items("SELECT p.id, p.taxable, p.tax_rate" . (erp_on_behalf_ready('products') ? ', p.on_behalf' : '') . " FROM products p
        WHERE p.id IN ('" . implode("','", $ids) . "')" . pg_catalog_bin_live_sql('p')) as $row) {
        $out[(int) $row['id']] = $row;
    }

    return $out;
}

/**
 * A products row as the editor wants it.
 *
 * price is kurus, the way the editor works with money. tax_rate is the rate
 * the line starts with: the product's own (0 when it is not taxable), or the
 * store's zone rate when the product leaves it to the zone (tax_rate_source
 * says which). price is the shop's own figure; where it holds tax,
 * price_tax_rate says at which rate, and erp_storefront_line_product() takes
 * it out for a line. stock is null
 * when the product is not stock-tracked. offer is the automatic campaign on
 * the product, or null.
 *
 * @param array $row
 * @return array
 */
function erp_product_for_line($row, $account_id = 0)
{
    $price = (int) $row['price'];
    $tracked = ((int) ($row['inventory'] ?? 0) === 1);

    $line_rate = erp_product_line_rate($row, $account_id);

    static $include = null;

    if ($include === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_inside.php');
        $include = pg_prices_include_tax();
    }

    $held = 0.0;

    if ($include) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_shop_rate.php');
        $untaxed = (((float) $line_rate['rate'] <= 0) && ($line_rate['source'] === 'zone'));
        $held = erp_product_price_tax_rate(true, $line_rate, $untaxed ? pg_shop_own_rate((string) ($row['tax_class'] ?? 'standard')) : false);
    }

    // What the product has cost the store (includes/erp/stock.php): the line
    // editor prices a purchase at the last purchase and shows the average on
    // a sale. Null before the first purchase.
    $cost = function_exists('erp_stock_price_hint') ? erp_stock_price_hint((int) $row['id']) : null;

    return array(
        'id' => (int) $row['id'],
        'name' => (trim((string) ($row['short_description'] ?? '')) !== '') ? trim((string) $row['short_description']) : (string) $row['name'],
        'sku' => (string) $row['name'],
        'price' => $price,
        'tax_rate' => $line_rate['rate'],
        'tax_rate_source' => $line_rate['source'],
        'price_tax_rate' => $held,
        'price_step' => ($held > 0) ? pg_currency_minor_step(erp_base_currency()) : 1,
        // Whether a line of it starts marked (includes/erp/on_behalf.php).
        'on_behalf' => !empty($row['on_behalf']),
        'enabled' => ((int) ($row['enabled'] ?? 1) === 1),
        'stock' => $tracked ? (int) $row['inventory_quantity'] : null,
        'out_of_stock' => $tracked ? (((int) ($row['out_of_stock'] ?? 0) === 1) || ((int) $row['inventory_quantity'] <= 0)) : false,
        'offer' => erp_product_offer((int) $row['id'], $price),
        // What this account has agreed for the product (includes/erp/
        // price_lists.php): its own price, or a discount on the list price.
        // The editor applies it on a sale in place of the campaign.
        'account_terms' => function_exists('erp_account_price_terms') ? erp_account_price_terms((int) $account_id, (int) $row['id']) : null,
        'image' => (string) ($row['image_name'] ?? ''),
        // Ready to put in a src: the editor draws it without knowing
        // where the store keeps its files.
        'image_url' => (trim((string) ($row['image_name'] ?? '')) !== '') ? pg_image_panel_thumb_url(pg_file_page_address(trim((string) $row['image_name']))) : '',
        'cost' => is_array($cost) ? erp_product_line_cost($cost) : null,
    );
}

/**
 * What a product has cost, for a line's hint and for the price a purchase
 * starts with. avg and last are hundredths; a cost with more decimals has
 * its exact price beside them (avg_exact, last_exact), as many as a price box
 * takes.
 *
 * @param array $cost  erp_stock_price_hint()
 * @return array  avg, avg_text, last, last_text, last_date
 */
function erp_product_line_cost($cost)
{
    $out = array();

    foreach (array('avg' => 'avg_cost', 'last' => 'last_cost') as $key => $column) {
        $shown = erp_stock_cost_shown($cost, $column);
        $out[$key] = (int) $cost[$column];
        $out[$key . '_text'] = erp_stock_cost_text($cost, $column);

        if (erp_price_is_fine($shown)) {
            $out[$key . '_exact'] = $shown;
        }
    }

    return $out + array(
        'last_date' => ((string) $cost['last_cost_date'] > '0000-00-00') ? (string) prepare_form_data_for_output((string) $cost['last_cost_date'], 'date') : '',
    );
}

/**
 * A product's picture at thumbnail size, or the placeholder that stands in
 * for one, or nothing at all.
 *
 * Nothing at all when the store has turned pictures off in tables: the
 * setting is "Show Product Images in Tables" (ECOMMERCE_SHOW_PRODUCT_IMAGES),
 * already honoured by the catalogue screens, and a line table is a table.
 * The markup is the one those screens use - lazy loading through data-src,
 * an img-thumbnail box, a grey SVG when the product has no picture - so a
 * product looks the same wherever it is listed.
 *
 * @param string $image_name  products.image_name, as stored
 * @param int    $px          Box size in pixels
 * @return string  HTML, or '' when pictures are off
 */
function erp_product_thumb($image_name, $px = 40)
{
    if (defined('ECOMMERCE_SHOW_PRODUCT_IMAGES') && !((int) ECOMMERCE_SHOW_PRODUCT_IMAGES === 1)) {
        return '';
    }

    $px = max(16, min(120, (int) $px));
    $image_name = trim((string) $image_name);

    if ($image_name === '') {
        return '<svg class="bd-placeholder-img img-thumbnail" width="' . $px . '" height="' . $px . '" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="' . h(lang(array('string' => 'No Image'))) . '"><rect width="100%" height="100%" fill="#868e96"></rect></svg>';
    }

    return '<img style="width:' . $px . 'px;height:' . $px . 'px;" class="img-fluid img-thumbnail lazy" alt=""'
        . ' src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/loading.gif"'
        . ' data-src="' . h(pg_image_panel_thumb_url(pg_file_page_address($image_name))) . '" />';
}

/**
 * Whether the line tables draw a picture column at all.
 *
 * @return bool
 */
function erp_product_thumbs_on()
{
    return !defined('ECOMMERCE_SHOW_PRODUCT_IMAGES') || ((int) ECOMMERCE_SHOW_PRODUCT_IMAGES === 1);
}

/**
 * The automatic campaign the store is running on a product, as a discount
 * rate, or null.
 *
 * Only what can be known from the product alone counts: an enabled offer
 * within its dates that needs no code, is not an upsell, has no cart rule
 * (minimum subtotal or quantity) and no customer conditions, with a
 * 'discount product' action aimed at this product or at a group it is in. An
 * offer that depends on the rest of the cart or on who is buying is the
 * checkout's to judge, not a typed invoice's. The biggest discount wins, the
 * way the cart applies the best offer.
 *
 * An amount discount is turned into a rate to three decimals so the line can
 * carry one figure; on a price under a thousand lira the difference is under
 * a kurus.
 *
 * @param int $product_id
 * @param int $price  Kurus, for turning an amount into a rate
 * @return array|null  ['id' => int, 'code' => string, 'rate' => float, 'label' => string]
 */
function erp_product_offer($product_id, $price)
{
    static $cache = array();

    $product_id = (int) $product_id;
    $price = (int) $price;

    if (($product_id <= 0) || ($price <= 0)) {
        return null;
    }

    if (!isset($cache[$product_id])) {
        $cache[$product_id] = null;

        if (!function_exists('pg_offer_action_targets_product') || !function_exists('pg_offer_action_target')) {
            return null;
        }

        $has_group_column = function_exists('waf_table_has_column') && waf_table_has_column('offer_actions', 'discount_product_group_id');
        $has_conditions = function_exists('waf_table_has_column') && waf_table_has_column('offer_conditions', 'offer_id');

        $rows = (array) db_items("SELECT o.id AS offer_id, o.code, o.description,
                a.id AS action_id, a.discount_product_product_id, a.discount_product_amount, a.discount_product_percentage"
                . ($has_group_column ? ", a.discount_product_group_id, a.discount_product_target" : "") . "
            FROM offers o
            INNER JOIN offers_offer_actions_xref x ON x.offer_id = o.id
            INNER JOIN offer_actions a ON a.id = x.offer_action_id
            WHERE o.status = 'enabled'
                AND o.start_date <= CURRENT_DATE()
                AND (o.end_date = '0000-00-00' OR CURRENT_DATE() <= o.end_date)
                AND o.require_code = 0
                AND o.upsell = 0
                AND o.offer_rule_id = 0
                AND a.type = 'discount product'
                AND (a.discount_product_amount <> 0 OR a.discount_product_percentage <> 0)");

        $best = null;

        foreach ($rows as $row) {
            // The cheapest-line target cannot be answered from the product.
            if (pg_offer_action_target($row) === 'cheapest') {
                continue;
            }
            if (!pg_offer_action_targets_product($row, $product_id)) {
                continue;
            }
            if ($has_conditions && ((int) db_value("SELECT COUNT(*) FROM offer_conditions WHERE offer_id = '" . (int) $row['offer_id'] . "'") > 0)) {
                continue;
            }

            if ((int) $row['discount_product_amount'] > 0) {
                $discount = min($price, (int) pg_round_to_step((int) $row['discount_product_amount'], pg_shop_money_step()));
                $rate = round(($discount * 100) / $price, 3);
            } else {
                $rate = round((float) $row['discount_product_percentage'], 3);
                $discount = erp_apply_rate($price, $rate);
            }

            if (($rate <= 0) || ($rate > 100)) {
                continue;
            }

            if (($best === null) || ($discount > $best['discount'])) {
                $best = array(
                    'id' => (int) $row['offer_id'],
                    'code' => trim((string) $row['code']),
                    'rate' => $rate,
                    'discount' => $discount,
                    'label' => (trim((string) $row['description']) !== '') ? trim((string) $row['description']) : trim((string) $row['code']),
                );
            }
        }

        if ($best !== null) {
            unset($best['discount']);
        }

        $cache[$product_id] = $best;
    }

    return $cache[$product_id];
}
