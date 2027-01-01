<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the fields of the product screen a change reaches beside the
 * ones of product_reach.php: the barcode, the HS code and the country of
 * origin, its content, the pre-order date, stock and shelf by location, a bundle with its
 * items and pricing, "Gives tickets", and the shipping and ordering numbers.
 * They are fields of the product kind of ws_change_types() (changes.php),
 * which calls these to read, check, show and write them.
 *
 * What may be written is asked of the readers PATCH /products/{id} asks
 * (includes/api/product_fields.php, includes/api/resources/products.php):
 * this file holds no rule of its own for a field the route takes. Stock goes
 * through api_inventory_apply() and a shelf through pg_bins_write(), as the
 * inventory and shelf routes write them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_sale_fields.php');

/**
 * Loads the Site API's product readers and its stock writer. Their files
 * answer only to a request of the API or to the panel's own code.
 */
function ws_pf_load()
{
    ws_pr_load();

    if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
        define('PG_API_PANEL', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/products.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/inventory.php');
}

/**
 * Every field of this file and of product_sale_fields.php. Pure.
 *
 * @return string[]
 */
function ws_pf_all_names()
{
    return array_merge(array('barcode', 'content', 'hs_code', 'origin_country', 'preorder_date', 'stock_by_location', 'shelf',
        'bundle', 'bundle_pricing', 'bundle_discount_bp', 'bundle_items', 'gives_tickets', 'access_when_paid', 'proof_required', 'withdrawal_exempt',
        'primary_weight_points', 'secondary_weight_points', 'container_required', 'preparation_time',
        'selection_type', 'default_quantity', 'tax_class', 'on_behalf', 'maximum_quantity_scope', 'maximum_quantity_days'), ws_ps_names());
}

/**
 * The ones ws_pf_write() writes; the others are columns the product's writer
 * sets. Pure.
 *
 * @return string[]
 */
function ws_pf_field_names()
{
    return array_merge(array('barcode', 'content', 'preorder_date', 'stock_by_location', 'shelf', 'bundle', 'bundle_pricing', 'bundle_discount_bp', 'bundle_items'), ws_ps_names());
}

/**
 * The fields this site has no place for: their upgrade was not taken, or it
 * keeps no stock locations.
 *
 * @return string[]
 */
function ws_pf_not_ready()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_limit.php');

    $ready = array(
        'image_alts'        => pg_schema_has('products_images_xref', 'sort_order'),
        'content'           => pg_product_content_ready(),
        'hs_code'           => pg_product_customs_ready(),
        'origin_country'    => pg_product_customs_ready(),
        'preorder_date'     => pg_product_preorder_ready(),
        'gives_tickets'     => pg_event_tickets_product_mark_ready(),
        'access_when_paid'  => pg_schema_has('products', 'access_when_paid'),
        'proof_required'    => pg_schema_has('products', 'proof_required'),
        'withdrawal_exempt' => pg_schema_has('products', 'withdrawal_exempt'),
        'tax_class'         => pg_schema_has('products', 'tax_class'),
        'on_behalf'         => pg_schema_has('products', 'on_behalf'),
        'stock_by_location' => pg_stock_has_locations(),
        'shelf'             => pg_bins_ready(),
        'maximum_quantity_scope' => pg_customer_quantity_ready(),
        'maximum_quantity_days'  => pg_customer_quantity_ready(),
    ) + array_fill_keys(array('bundle', 'bundle_pricing', 'bundle_discount_bp', 'bundle_items'), pg_bundles_ready());

    return array_keys(array_filter($ready, function ($is) {
        return !$is;
    }));
}

/**
 * Units by stock location as a change gives them: an object of location id =>
 * units. Only the locations named change. Pure.
 *
 * @param mixed $value
 * @param int   $limit the most units
 * @return int[]|null by id
 */
function ws_pf_places_value($value, $limit)
{
    if (!is_array($value) || empty($value)) {
        return null;
    }

    $places = array();

    foreach ($value as $location => $units) {
        if (!is_numeric($location) || ((int) $location < 1) || !is_numeric($units)
            || ((float) $units != (int) $units) || ((int) $units < 0) || ((int) $units > (int) $limit)) {
            return null;
        }

        $places[(int) $location] = (int) $units;
    }

    ksort($places);

    return $places;
}

/**
 * Shelf addresses as a change gives them: an object of location id =>
 * address, or one text for the default location (0 on a site without
 * locations). An empty address takes it off. Pure.
 *
 * @param mixed $value
 * @param int   $default the default location's key (pg_bin_location_key())
 * @return string[]|null by location
 */
function ws_pf_shelves_value($value, $default)
{
    $value = is_array($value) ? $value : array(0 => $value);
    $shelves = array();

    foreach ($value as $location => $shelf) {
        $shelf = is_scalar($shelf) ? pg_bin_clean((string) $shelf) : false;

        if (($shelf === false) || !is_numeric($location) || ((int) $location < 0)) {
            return null;
        }

        $shelves[((int) $location > 0) ? (int) $location : (int) $default] = $shelf;
    }

    ksort($shelves);

    return empty($shelves) ? null : $shelves;
}

/**
 * A bundle's contents as a change gives them: the whole list of {product_id,
 * quantity}. What they may be is api_products_bundle_read()'s to say. Pure.
 *
 * @param mixed $value
 * @param int   $limit the most items
 * @return array[]|null
 */
function ws_pf_items_value($value, $limit)
{
    if (!is_array($value) || (count($value) > (int) $limit)) {
        return null;
    }

    $items = array();

    foreach ($value as $item) {
        $item = is_array($item) ? $item : array();

        foreach (array('product_id', 'quantity') as $key) {
            if (!isset($item[$key]) || !is_numeric($item[$key]) || ((float) $item[$key] != (int) $item[$key])) {
                return null;
            }
        }

        $items[] = array('product_id' => (int) $item['product_id'], 'quantity' => (int) $item['quantity']);
    }

    return $items;
}

/**
 * A value of one of these kinds in the shape it keeps, or null.
 *
 * @param array $field
 * @param mixed $value
 * @return mixed
 */
function ws_pf_value($field, $value)
{
    switch ($field[0]) {
        case 'country':
            // A text that is no country's code stays as it is: the reader
            // says that it is not a known country.
            $code = pg_product_origin_country_parse($value);

            return ($code !== false) ? $code : (is_scalar($value) ? trim((string) $value) : null);

        case 'content':
            // As the record keeps it, "750ML" the same as "750 ml"; a text
            // that is no content stays as it is, for the check to say so.
            $content = pg_product_content_read($value);

            return ($content === false) ? (is_scalar($value) ? trim((string) $value) : null)
                : pg_product_content_plain(pg_product_content_columns($content));

        case 'stock_places':
            return ws_pf_places_value($value, $field[1]);

        case 'shelves':
            return ws_pf_shelves_value($value, pg_bin_location_key(0));

        case 'bundle_items':
            return ws_pf_items_value($value, $field[1]);

        case 'sale_values':
            ws_ps_load();

            return api_product_sale_form_values($value);
    }

    return null;
}

/**
 * What a change of a by-location field names: the locations whose value
 * changes, as they are and as they will be. The files of a record and a page's
 * picture are laid by ws_cp_pair(). Any other kind is left as it is.
 * Pure.
 *
 * @param array $field
 * @param mixed $from the record's value
 * @param mixed $to   the value asked for
 * @return array from, to
 */
function ws_pf_pair($field, $from, $to)
{
    if (in_array($field[0], ws_cp_types(), true)) {
        return ws_cp_pair($field, $from, $to);
    }

    if ($field[0] === 'image_alts') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');

        return ws_pt_pair($from, $to);
    }

    // A table row's cells too: a change holds the ones it names.
    if (!in_array($field[0], array('stock_places', 'shelves'), true) && (($field[3] ?? '') !== '__cells')) {
        return array('from' => $from, 'to' => $to);
    }

    $pair = array('from' => array(), 'to' => array());

    foreach ((array) $to as $location => $value) {
        if (!array_key_exists($location, (array) $from) || ($from[$location] !== $value)) {
            $pair['from'][$location] = $from[$location] ?? null;
            $pair['to'][$location] = $value;
        }
    }

    return $pair;
}

/**
 * The record's value now, at the locations the change was made against
 * (ws_pf_pair()): a sale at another location leaves the change standing. Pure.
 *
 * @param array $field
 * @param mixed $now
 * @param mixed $was
 * @return mixed
 */
function ws_pf_now($field, $now, $was)
{
    if (in_array($field[0], ws_cp_types(), true)) {
        return ws_cp_now($field, $now, $was);
    }

    if ($field[0] === 'image_alts') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');

        return ws_pt_now($now, $was);
    }

    // A table row's cells too: a change holds the ones it names.
    if (!in_array($field[0], array('stock_places', 'shelves'), true) && (($field[3] ?? '') !== '__cells')) {
        return $now;
    }

    $named = array();

    foreach (array_keys((array) $was) as $location) {
        $named[$location] = $now[$location] ?? null;
    }

    return $named;
}

/**
 * A product row with what these fields read from other tables.
 *
 * @param array $row
 * @return array
 */
function ws_pf_record($row)
{
    $id = (int) $row['id'];
    $locations = pg_stock_locations();
    $has_locations = pg_stock_has_locations();
    $tracked = !empty($row['inventory']) && empty($row['bundle']);
    $units = $tracked ? pg_stock_rows($id) : array();
    $bins = pg_bins_of_product($id);
    $places = array();

    foreach ($has_locations ? $locations : array() as $location) {
        // A product that tracks no stock has no units, which is not zero.
        $places[(int) $location['id']] = $tracked ? (int) ($units[(int) $location['id']] ?? 0) : null;
    }

    $row['__stock_by_location'] = $places;
    $row['__shelf'] = $has_locations ? pg_bins_screen_values($locations, $bins) : array(0 => (string) ($bins[0] ?? ''));
    $row['__barcode'] = (string) db_value("SELECT barcode FROM product_barcodes WHERE product_id = '" . $id . "' ORDER BY id ASC LIMIT 1");
    // The date the product form holds: one that waits while units are on hand
    // is still there to change or take off.
    $row['__preorder_date'] = (pg_product_preorder_ready() && !empty($row['preorder'])) ? (string) pg_preorder_date_parse((string) ($row['preorder_date'] ?? '')) : '';
    $row['__bundle'] = empty($row['bundle']) ? 0 : 1;
    $row['__bundle_pricing'] = (string) ($row['bundle_pricing'] ?? 'fixed');
    $row['__bundle_discount_bp'] = (int) ($row['bundle_discount_bp'] ?? 0);
    $row['__bundle_items'] = array_map(function ($item) {
        return array('product_id' => (int) $item['product_id'], 'quantity' => (int) $item['quantity']);
    }, pg_bundle_items($id));
    $row['content'] = pg_product_content_plain($row);
    $row['default_quantity'] = pg_product_default_quantity($row['default_quantity'] ?? null);

    if (isset($row['withdrawal_exempt'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');
        $row['withdrawal_exempt'] = pg_withdrawal_exempt_mark($row['withdrawal_exempt'], $row['selection_type'] ?? '');
    }

    ws_ps_load();

    return ws_ps_record($row, api_product_sale_stored_values($id));
}

/**
 * A reader's refusal as a card says it: with the field's label where its
 * sentence names the field neither by its label nor by its name; '' when the
 * reader refused nothing. Pure.
 *
 * @param mixed $read   what the reader answered
 * @param array $fields the kind's fields
 * @return string
 */
function ws_pf_refusal($read, $fields)
{
    if (!is_array($read) || !isset($read['refused'])) {
        return '';
    }

    $asked = (string) $read['refused']['field'];
    $name = array_search($asked, ws_pf_route_names(), true) ?: $asked;
    $label = (string) ($fields[$name][2] ?? $name);
    $message = (string) $read['refused']['message'];

    return ((mb_stripos($message, $label) !== false) || (mb_stripos($message, $asked) !== false)) ? $message : $label . ': ' . $message;
}

/**
 * What a change makes of a product's content, in the shape of the API's
 * readers: its columns, a refusal, or array() when it is not in the change.
 * Pure but for the translation.
 *
 * @param array $values
 * @return array
 */
function ws_pf_content_read($values)
{
    if (!array_key_exists('content', (array) $values)) {
        return array();
    }

    $content = pg_product_content_read($values['content']);

    return ($content !== false) ? pg_product_content_columns($content)
        : api_product_field_refusal('content', lang(array('string' => 'Content is an amount above zero with its unit, such as 250 g; the units are {var:1}.', 'vars' => array(implode(', ', array_keys(pg_product_content_units()))))));
}

/**
 * The product kind's fields the route names otherwise. Pure.
 *
 * @return string[] the kind's name => the route's
 */
function ws_pf_route_names()
{
    return array('track_stock' => 'inventory', 'address' => 'slug');
}

/**
 * Why a product's code is refused, or '': one another product holds, as its
 * code or as a barcode, in the Recycle Bin too, as the product screen refuses
 * it. A code sent back unchanged is not looked up, so a catalogue that
 * already holds one twice still takes the change.
 *
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @param callable   $lookup pg_product_name_holder()
 * @return string
 */
function ws_pf_code_refusal($action, $record, $values, $lookup = 'pg_product_name_holder')
{
    $name = trim((string) ($values['name'] ?? ''));

    if (!in_array($action, array('create', 'update'), true) || ($name === '')) {
        return '';
    }

    if (($action === 'update') && ($name === trim((string) ($record['name'] ?? '')))) {
        return '';
    }

    $holder = $lookup($name, ($action === 'update') ? (int) ($record['id'] ?? 0) : 0);

    return $holder ? pg_product_name_taken_text($name, $holder) : '';
}

/**
 * Why a bundle's tracking or price cannot be written, or ''. Its tracking
 * and a price summed from its components are worked out from them: either
 * would stand until a component's next change, and tracking switched off
 * would sell the bundle without limit. The bundle is taken as the change
 * leaves it, so one switched off, or given a price of its own, takes both.
 * Pure.
 *
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string
 */
function ws_pf_bundle_refusal($action, $record, $values)
{
    if (($action !== 'update') || !is_array($record)) {
        return '';
    }

    $left = $values + $record;

    if (empty($left['bundle'])) {
        return '';
    }

    if (array_key_exists('track_stock', $values)) {
        return lang('This product is a bundle: its stock follows the products in it. Change their stock instead.');
    }

    return (array_key_exists('price', $values) && ((string) ($left['bundle_pricing'] ?? '') === 'sum'))
        ? lang('A bundle priced as the sum of its products takes no price of its own.') : '';
}

/**
 * Why these fields of a change cannot be written, or ''. Asked when it is
 * proposed and again when it is applied, before anything is written.
 *
 * @param string     $action
 * @param array|null $record
 * @param array      $values field => new value
 * @param array      $fields the kind's fields
 * @param array|null $viewer who the change is asked for
 * @return string
 */
function ws_pf_check($action, $record, $values, $fields, $viewer = null)
{
    if ((($action !== 'update') && ($action !== 'create')) || empty($values)) {
        return '';
    }

    ws_pf_load();

    $id = (($action === 'update') && is_array($record)) ? (int) $record['id'] : 0;
    $params = array();

    // The messages are kept as this kind writes them, not as the route's
    // editor field; prices by market are ws_pr_check()'s.
    foreach (array_diff_key((array) $values, array_flip(array('out_of_stock_message', 'order_receipt_message', 'market_prices'))) as $name => $value) {
        $params[ws_pf_route_names()[$name] ?? $name] = $value;
    }

    if (($id > 0) && isset($params['barcode']) && ($params['barcode'] === '') && ((string) $record['__barcode'] !== '')) {
        return lang('A barcode is only added, never taken off: a label may already carry it.');
    }

    $reads = array(
        ws_pf_content_read($values),
        api_products_customs_read($params),
        api_products_tickets_read($params),
        api_products_preorder_read($params),
        api_products_barcode_read($params, $id),
        api_products_bundle_read($params, $id),
    );

    if (array_intersect_key($params, api_product_field_kinds())) {
        $reads[] = api_product_fields_read($params, api_product_fields_stored($id), api_product_fields_site($id));
    }

    foreach ($reads as $read) {
        $refusal = ws_pf_refusal($read, $fields);

        if ($refusal !== '') {
            return $refusal;
        }
    }

    $refusal = ws_ps_check($viewer, $id, $values, $fields);

    return ($refusal !== '') ? $refusal : ws_pf_places_check($record, $values, $fields);
}

/**
 * Why the stock and the shelves by location cannot be written, or ''.
 *
 * @param array|null $record
 * @param array      $values
 * @param array      $fields
 * @return string
 */
function ws_pf_places_check($record, $values, $fields)
{
    $bundle = array_key_exists('bundle', $values) ? !empty($values['bundle']) : !empty($record['bundle']);
    $stock = array_key_exists('stock_by_location', $values);

    if ($bundle && ($stock || isset($values['quantity']) || !empty($values['track_stock']))) {
        return lang('This product is a bundle: its stock follows the products in it. Change their stock instead.');
    }

    if ($bundle && array_key_exists('shelf', $values)) {
        return lang('This product is a bundle: it has no shelf address. Give the products in it theirs.');
    }

    // Units given at a location switch tracking on (api_inventory_apply()).
    foreach ($stock ? array('track_stock', 'quantity') : array() as $name) {
        if (isset($values[$name]) && (($name === 'quantity') || !$values[$name])) {
            return lang(array('string' => 'Stock by location sets the units and switches stock tracking on: leave out {var:1}.', 'vars' => (string) ($fields[$name][2] ?? lang('Quantity in stock'))));
        }
    }

    foreach (array('stock_by_location', 'shelf') as $name) {
        foreach (array_keys((array) ($values[$name] ?? array())) as $location) {
            if (((int) $location > 0) && !pg_stock_requested_location($location)) {
                return lang(array('string' => '{var:1}: there is no stock location {var:2}.', 'vars' => array((string) $fields[$name][2], (int) $location)));
            }
        }
    }

    return '';
}

/**
 * The words the product screen shows a value of its lists by. Pure but for
 * the translation.
 *
 * @param string $name
 * @return string[] value => label
 */
function ws_pf_choices($name)
{
    if ($name === 'withdrawal_exempt') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');

        // A card does not know the kind of the product, which an empty mark
        // goes by.
        return array('' => lang('The buyer has it, unless it is a donation or a payment on an account'), 'purchase' => lang('It is a purchase: the buyer has it')) + pg_withdrawal_exempt_reasons();
    }

    $choices = array(
        'bundle_pricing' => array('fixed' => lang('The price of this product'), 'sum' => lang('The sum of the products in it')),
        'selection_type' => array('checkbox' => lang('Checkbox'), 'quantity' => lang('Quantity'), 'donation' => lang('Donation'), 'autoselect' => lang('Auto-Select')),
        'tax_class'      => pg_product_tax_classes(),
        'maximum_quantity_scope' => array('0' => lang('No'), '1' => lang('Yes')),
    );

    return $choices[$name] ?? array();
}

/**
 * A value of these fields as a card and a decision show it, null for a value
 * ws_change_show() shows itself.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @param int    $limit
 * @return string|null
 */
function ws_pf_show($type, $name, $value, $limit = 300)
{
    // The groups a new product is filed into, by their names.
    if (($type === 'product') && ($name === 'group_ids')) {
        $ids = array_map('intval', (array) $value);
        $names = $ids ? array_column((array) db_items("SELECT id, name FROM product_groups WHERE id IN (" . implode(', ', $ids) . ")"), 'name', 'id') : array();
        $text = implode(' · ', array_map(function ($id) use ($names) {
            return (trim((string) ($names[$id] ?? '')) !== '') ? $names[$id] : '#' . $id;
        }, $ids));

        return ($text === '') ? lang('(empty)') : ((mb_strlen($text) > $limit) ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text);
    }

    if (($type !== 'product') || !in_array($name, ws_pf_all_names(), true)) {
        return null;
    }

    if (in_array($name, ws_ps_names(), true)) {
        return ws_ps_show($name, $value, $limit);
    }

    $parts = array();

    switch ($name) {
        case 'origin_country':
            $names = pg_product_origin_countries() + pg_product_origin_retired_countries();
            $parts[] = isset($names[$value]) ? pg_product_origin_country_label($value, $names[$value]) : (string) $value;
            break;

        case 'content':
            $parts[] = pg_product_content_figure(pg_product_content_read($value) ?: null) ?: (string) $value;
            break;

        case 'bundle_discount_bp':
            return rtrim(rtrim(sprintf('%.2F', (int) $value / 100), '0'), '.') . '%';

        case 'bundle_pricing':
        case 'selection_type':
        case 'tax_class':
        case 'maximum_quantity_scope':
        case 'withdrawal_exempt':
            $parts[] = ws_pf_choices($name)[(string) $value] ?? (string) $value;
            break;

        case 'preparation_time':
            return (int) $value . ' ' . lang('day(s)');

        case 'maximum_quantity_days':
            return ((int) $value > 0) ? (int) $value . ' ' . lang('day(s)') : lang('Every earlier order');

        case 'preorder_date':
            // A pre-order takes back orders too, which stay on when it ends.
            $parts = ((string) $value === '') ? array() : array((string) $value, lang('Backorder') . ': ' . lang('Yes'));
            break;

        case 'stock_by_location':
            foreach ((array) $value as $location => $units) {
                $parts[] = pg_stock_location_name($location) . ': ' . (($units === null) ? lang('Not tracked') : (int) $units);
            }
            break;

        case 'shelf':
            foreach ((array) $value as $location => $shelf) {
                $shelf = ((string) $shelf === '') ? lang('(empty)') : (string) $shelf;
                $parts[] = ((int) $location > 0) ? pg_stock_location_name($location) . ': ' . $shelf : $shelf;
            }
            break;

        case 'bundle_items':
            // The empty side of a deletion comes as ''.
            $value = is_array($value) ? $value : array();
            $ids = array_map('intval', array_column($value, 'product_id'));
            $products = $ids ? array_column((array) db_items("SELECT id, name, short_description FROM products WHERE id IN (" . implode(', ', $ids) . ")"), null, 'id') : array();

            foreach ($value as $item) {
                $product = $products[(int) $item['product_id']] ?? null;
                $parts[] = (int) $item['quantity'] . ' × ' . ($product ? pg_bundle_item_label($product) : '#' . (int) $item['product_id']);
            }
            break;

        default:
            return null;
    }

    $text = trim(implode(' · ', $parts));

    if ($text === '') {
        return lang('(empty)');
    }

    return (mb_strlen($text) > $limit) ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text;
}

/**
 * Writes these fields but the stock (ws_pf_write_stock()) after the product's
 * columns, in the order of the route's update, and before a bundle is
 * refreshed. ws_pf_check() passed them; the readers give the columns.
 *
 * @param array $record the product as it was; of a new one, its id
 * @param array $values field => new value
 * @return string '' or why a field could not be written
 */
function ws_pf_write($record, $values)
{
    if (!array_intersect_key($values, array_flip(ws_pf_field_names()))) {
        return '';
    }

    ws_pf_load();

    $id = (int) $record['id'];
    $set = array();

    $content = ws_pf_content_read($values);
    $preorder = api_products_preorder_read($values);
    $barcode = api_products_barcode_read($values, $id);
    $bundle = api_products_bundle_read($values, $id);
    $sale = ws_ps_read($id, $values);

    // Another writer took the barcode, or a product went, since the check.
    foreach (array($content, $preorder, $barcode, $bundle) as $read) {
        if (($refusal = ws_pf_refusal($read, array())) !== '') {
            return $refusal;
        }
    }

    if (($refusal = ws_ps_refusal($sale, ws_change_types()['product']['fields'])) !== '') {
        return $refusal;
    }

    if ($content) {
        $set[] = pg_product_content_set_sql($content);
    }

    foreach ((array) $preorder as $column => $value) {
        $set[] = $column . ' = ' . (($value === null) ? 'NULL' : "'" . e((string) $value) . "'");
    }

    if ($bundle !== null) {
        $set = array_merge($set, $bundle['set']);
    }

    // Switched off, a bundle takes its own Backorder choice back; one the
    // change names stays.
    if (!empty($record['bundle']) && isset($values['bundle']) && !$values['bundle'] && array_key_exists('backorder', $values)) {
        $set[] = "backorder = '" . ($values['backorder'] ? '1' : '0') . "'";
    }

    if ($set) {
        // A pre-order's new day goes to the lines that wait for it, or neither
        // is written.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_day_move.php');

        if (pg_preorder_day_save($id, $preorder, function () use ($set, $id) {
            db("UPDATE products SET " . implode(', ', $set) . " WHERE id = '" . $id . "' LIMIT 1");
        }) === false) {
            return pg_preorder_day_refused_text();
        }
    }

    if ($barcode !== null) {
        pg_assign_product_barcode($id, $barcode);
    }

    if ($bundle !== null) {
        if (($bundle['items'] !== null) && (pg_bundle_items_save($id, $bundle['items']) !== '')) {
            return lang('The bundle contents could not be saved.');
        }

        pg_bundle_refresh($id);
    }

    if (!empty($values['shelf'])) {
        pg_bins_write($id, (array) $values['shelf']);
    }

    ws_ps_write($id, $sale);

    return '';
}

/**
 * Writes the units by location, once the product's tracking is settled.
 *
 * @param int   $id
 * @param array $values field => new value
 * @return string '' or why the stock could not be written
 */
function ws_pf_write_stock($id, $values)
{
    if (empty($values['stock_by_location'])) {
        return '';
    }

    ws_pf_load();

    foreach ((array) $values['stock_by_location'] as $location => $units) {
        $done = api_inventory_apply((int) $id, '', 'set', (int) $units, false, false, (int) $location, 'workspace');

        if ($done['status'] === 'closed') {
            return pg_stock_closed_take_text(pg_stock_location_name($location));
        }

        if ($done['status'] !== 'ok') {
            return lang('The stock could not be changed at this location: the change would pass the largest quantity it can hold.');
        }
    }

    return '';
}
