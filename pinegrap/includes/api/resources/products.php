<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Reading the catalogue and changing it.
//
// Three things are deliberately different from the surface this replaces.
//
// A product is addressed by its id or its barcode, never by its name. The old
// endpoint looked products up with WHERE name = ..., so two products sharing a
// name updated whichever one the database happened to return first, and renaming
// a product in the panel silently broke every integration pointing at it.
//
// The response is an explicit list of fields rather than SELECT *. Internal
// columns - accounting identifiers, the recycle bin flag, the search score -
// used to be handed out with everything else, and any column added to the table
// changed the shape of the response without anyone deciding that it should.
//
// The stock count is not writable here. It has its own endpoint because it is
// the one field two systems change at the same moment, and it has to be
// adjusted by the database rather than read into PHP and written back.

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL')) {
	exit;
}

require_once(dirname(dirname(__FILE__)) . '/outbound/webhooks.php');
require_once(dirname(dirname(__FILE__)) . '/list_order.php');
require_once(dirname(dirname(__FILE__)) . '/product_fields.php');
require_once(dirname(dirname(__FILE__)) . '/product_measures.php');
require_once(dirname(dirname(__FILE__)) . '/sale_flag_gate.php');
require_once(dirname(dirname(dirname(__FILE__))) . '/fn/product_parts.php');
require_once(dirname(dirname(dirname(__FILE__))) . '/fn/product_pictures_write.php');
require_once(dirname(dirname(dirname(__FILE__))) . '/fn/product_picture_fetch.php');
require_once(dirname(dirname(dirname(__FILE__))) . '/fn/product_own_picture.php');

// The shape of a product on the wire. One place, so the list and the single
// reads cannot drift apart.
function api_product_present($row, $extras = array(), $with_issues = false, $metric = null) {

	$id = (int)$row['id'];

	$content = pg_product_content_parse($row['content_amount'] ?? null, $row['content_unit'] ?? null) ?: null;

	return array(
		'id'                => (int)$row['id'],
		// The merchant SKU is the product id.
		//
		// The catalogue has no separate SKU column - the id is what the shop
		// identifies a product by - and a marketplace connector has to send
		// something in that field. Saying so here, instead of leaving the
		// integrator to work it out, is the whole point of carrying it twice.
		'sku'               => (string)$row['id'],
		'name'              => $row['name'],
		// The barcode is a different thing from the SKU: an EAN or UPC that
		// identifies the article in the world, not in this shop. Optional, and
		// null on most products.
		'barcode'           => (isset($row['barcode']) && $row['barcode'] !== '') ? $row['barcode'] : null,
		'enabled'           => ((int)$row['enabled'] === 1),
		'price'             => api_money($row['price']),
		// The shop's setting, the same on every product: whether price is what
		// a buyer pays, or the tax is added to it at the checkout.
		'prices_include_tax' => pg_tax_note_setting(),
		// The merchant's own "was" price for the article, in minor units, or
		// null when it has none. It is not what the article sells at: an
		// offer still changes the price paid without touching either field.
		'compare_at_price'  => api_product_compare_at_price($row),
		// What one of it contains (250 and g), null for none, and price for
		// one kilo, litre, metre or piece of that: worked out, never sent,
		// null where the shop window writes none (includes/fn/unit_price.php).
		'content_amount'    => ($content !== null) ? (float)$content['amount'] : null,
		'content_unit'      => ($content !== null) ? $content['unit'] : null,
		'unit_price'        => ($content !== null) ? pg_unit_price($row['price'], $row, pg_shop_money_step()) : null,
		'title'             => $row['title'],
		'short_description' => $row['short_description'],
		'brand'             => $row['brand'],
		'gtin'              => $row['gtin'],
		'mpn'               => $row['mpn'],
		'images'            => isset($extras['images'][$id]) ? $extras['images'][$id] : array(),
		// The same pictures with what each shows and its place, from 1.
		'image_details'     => isset($extras['image_details'][$id]) ? $extras['image_details'][$id] : array(),
		// Addresses given for images that are not in Files yet, or failed.
		'images_pending'    => isset($extras['images_pending'][$id]) ? $extras['images_pending'][$id] : array(),
		// What makes this row a variant rather than a product on its own.
		// Empty on a product that has no attributes, which is most catalogues.
		'attributes'        => isset($extras['attributes'][$id]) ? $extras['attributes'][$id] : array(),
		// The groups this product sits in. A marketplace listing needs the
		// parent that gathers the variants, and this is it.
		'group_ids'         => isset($extras['groups'][$id]) ? $extras['groups'][$id] : array(),
		// The shipping zones it ships to. Empty means it ships nowhere.
		'zone_ids'          => isset($extras['zones'][$id]) ? $extras['zones'][$id] : array(),
		'taxable'           => ((int)$row['taxable'] === 1),
		// The article's own rate, as a percentage. Null means the product has
		// no rate of its own and the tax zone of the delivery address decides -
		// meta.ecommerce.default_tax_rate is what that comes to here. Zero is a
		// different answer: zero-rated, taxed at 0% wherever tax applies.
		'tax_rate'          => ($row['tax_rate'] === null) ? null : (float)$row['tax_rate'],
		'shippable'         => ((int)$row['shippable'] === 1),
		'free_shipping'     => ((int)$row['free_shipping'] === 1),
		// Each unit ordered gives an event ticket with a QR code once the
		// order is completed and Tickets is on (includes/fn/event_tickets.php).
		'gives_tickets'     => !empty($row['gives_tickets']),
		// In pounds and inches as they are kept, or in the site's units where
		// the caller asked for them (units=site). Null where none is set.
		'weight'            => api_product_measure_weight($row['weight'], $metric),
		'weight_unit'       => api_product_measure_unit_names($metric)['weight_unit'],
		'length'            => api_product_measure_size($row['length'], $metric),
		'width'             => api_product_measure_size($row['width'], $metric),
		'height'            => api_product_measure_size($row['height'], $metric),
		'dimension_unit'    => api_product_measure_unit_names($metric)['dimension_unit'],
		// Customs data declared on labels of parcels sent abroad; null means
		// none, and the label service's shop default is used.
		'hs_code'           => api_product_customs_value($row, 'hs_code'),
		'origin_country'    => api_product_customs_value($row, 'origin_country'),
		// The day a running pre-order ships from (YYYY-MM-DD), null when the
		// product is not on pre-order (includes/fn/preorder.php).
		'preorder_date'     => api_product_preorder_date($row),
		// How many may be pre-ordered while it runs, null for no limit.
		'preorder_limit'    => (isset($row['preorder_limit']) && pg_preorder_active($row, pg_preorder_today())) ? (int)$row['preorder_limit'] : null,
		'inventory' => array(
			'tracked'      => ((int)$row['inventory'] === 1),
			'quantity'     => (int)$row['inventory_quantity'],
			// The most one order of the web shop can take: with several stock
			// locations, what one place of it holds (includes/fn/stock_web.php).
			'web_order_quantity' => max(0, (int)(isset($row['web_order_quantity']) ? $row['web_order_quantity'] : $row['inventory_quantity'])),
			'out_of_stock' => ((int)$row['out_of_stock'] === 1)
		),
		// What a bundle holds, null on a plain product. A bundle's inventory
		// above is a cache of what its components allow and is never written
		// directly (includes/fn/bundles.php).
		'bundle'          => api_product_bundle($row, isset($extras['bundles'][$id]) ? $extras['bundles'][$id] : array()),
		// The stars of the product's published reviews from verified
		// purchases (GET /products/{id}/reviews), kept on the row.
		'rating'          => api_product_rating($row),
		// In the catalogue's Recycle Bin: off the shop and out of the listing,
		// but still readable by id until the bin is emptied.
		'recycled'        => (isset($row['recycled']) && ((int)$row['recycled'] === 1)),
		'updated_at'      => api_time($row['timestamp']),
		'updated_at_unix' => (int)$row['timestamp'],
		// What the site already knows about how this product reads to a search
		// engine. Nothing is calculated here; the findings are only carried on
		// the single product endpoint, because they are a query per row.
		'seo'             => api_seo_block('product', $id, $row, $with_issues)
	) + api_product_fields_present($row, isset($extras['market_prices'][$id]) ? $extras['market_prices'][$id] : array());

}

// A bundle as the product object carries it: how it is priced, the discount
// in basis points (1250 = 12.5%) taken off the sum, and its contents in their
// order, each component with its quantity per bundle. Null for a product that
// is not a bundle, which is every product on a site before the bundle schema
// (api_product_select() reads 0 there).
function api_product_bundle($row, $items) {

	if (empty($row['bundle'])) {

		return null;

	}

	$list = array();

	foreach ((array)$items as $item) {

		$list[] = array(
			'product_id' => (int)$item['product_id'],
			'quantity'   => (int)$item['quantity']
		);

	}

	return array(
		'pricing'     => (isset($row['bundle_pricing']) && ($row['bundle_pricing'] === 'sum')) ? 'sum' : 'fixed',
		'discount_bp' => isset($row['bundle_discount_bp']) ? (int)$row['bundle_discount_bp'] : 0,
		'items'       => $list
	);

}

// The product's rating as the object carries it: the average of its
// published, starred reviews from verified purchases (two decimals) and how
// many there are; average null while there is none. A site before 11.0.14
// reads zeros (api_product_select()).
function api_product_rating($row) {

	$count = isset($row['rating_count']) ? max(0, (int)$row['rating_count']) : 0;

	return array(
		'average' => ($count > 0) ? round((float)$row['rating_avg'], 2) : null,
		'count'   => $count
	);

}

// products.hs_code or products.origin_country as the product object carries
// it: null for '' (the shop default) and on a site whose table lacks it.
function api_product_customs_value($row, $column) {

	return (isset($row[$column]) && ((string)$row[$column] !== '')) ? (string)$row[$column] : null;

}

// The running pre-order's date as the product object carries it, or null.
function api_product_preorder_date($row) {

	$date = pg_preorder_active_date($row, pg_preorder_today());

	return ($date !== '') ? $date : null;

}

// products.compare_at_price as the product object carries it: null for none,
// which is also what a site without the column answers (api_product_select()
// reads NULL there) and what a zero put into the column by hand reads as.
function api_product_compare_at_price($row) {

	$value = pg_compare_at_price_value(isset($row['compare_at_price']) ? (string)$row['compare_at_price'] : null);

	return is_int($value) ? api_money($value) : null;

}

// Everything that hangs off a product, for a whole page of them at once.
//
// A few queries for the page instead of a few per row. The list is allowed to
// return 250 products, and a per-row lookup for images, attributes and groups
// would be 750 round trips to render one page - the classic N+1, and the reason
// a listing endpoint that looks fine on a demo catalogue falls over on a real
// one.
function api_product_extras($ids) {

	$extras = array('images' => array(), 'image_details' => array(), 'attributes' => array(), 'groups' => array(), 'zones' => array(), 'bundles' => array(), 'market_prices' => array());

	$ids = array_values(array_unique(array_map('intval', $ids)));

	if (empty($ids)) {

		return $extras;

	}

	$in = implode(',', $ids);

	$base = URL_SCHEME . HOSTNAME_SETTING . PATH;

	// Images. The main one is on the product row and comes first, because that
	// is the photo every marketplace treats as the listing image; the gallery
	// follows in the order the shop put it in.
	$main = api_rows("SELECT id, image_name FROM products WHERE id IN (" . $in . ") AND image_name != ''");

	$gallery = pg_product_more_images($ids);

	// A picture whose file was deleted is none: its address answers 404.
	// Asked once for the pictures of the whole page.
	$here = pg_product_pictures_read(array_merge(array_column($main, 'image_name'), $gallery ? array_merge(...array_values($gallery)) : array()));

	$shown = array();

	foreach ($main as $row) {

		$url = pg_product_picture_url(pg_product_picture_shown($row['image_name'], $here), $base);

		if ($url !== '') { $extras['images'][(int)$row['id']] = array($url); $shown[(int)$row['id']][$row['image_name']] = $url; }

	}

	foreach ($gallery as $key => $names) {

		if (!isset($extras['images'][$key])) { $extras['images'][$key] = array(); }

		foreach ($names as $name) {

			$url = pg_product_picture_url(pg_product_picture_shown($name, $here), $base);

			if (($url !== '') && !in_array($url, $extras['images'][$key], true)) {

				$extras['images'][$key][] = $url;
				$shown[$key][$name] = $url;

			}

		}

	}

	$alts = pg_product_image_alts($ids);

	foreach ($shown as $key => $pictures) {

		$extras['image_details'][$key] = api_product_image_details($pictures, $alts[$key] ?? array());

	}

	$extras['images_pending'] = pg_product_pictures_pending($ids);

	// Attributes. Each product row in this catalogue is one variant, and these
	// are the choices that variant stands for - Size: Large, Colour: Red. The
	// attribute carries both a name and a label because the shop uses one
	// internally and shows the other.
	$attributes = api_rows("SELECT products_attributes_xref.product_id,
			product_attributes.id AS attribute_id,
			product_attributes.name AS attribute_name,
			product_attributes.label AS attribute_label,
			product_attribute_options.id AS option_id,
			product_attribute_options.label AS option_label" . (pg_product_attribute_kinds_ready() ? ",
			products_attributes_xref.image_name" : "") . "
		FROM products_attributes_xref
		INNER JOIN product_attributes
			ON product_attributes.id = products_attributes_xref.attribute_id
		INNER JOIN product_attribute_options
			ON product_attribute_options.id = products_attributes_xref.option_id
		WHERE products_attributes_xref.product_id IN (" . $in . ")
		ORDER BY products_attributes_xref.product_id ASC, products_attributes_xref.sort_order ASC");

	foreach ($attributes as $row) {

		$key = (int)$row['product_id'];

		if (!isset($extras['attributes'][$key])) { $extras['attributes'][$key] = array(); }

		// The picture a view's option is bound to is one of the product's own,
		// with the address images gives it.
		$image = pg_product_picture_url(pg_product_picture_shown($row['image_name'] ?? '', $here), $base);

		$extras['attributes'][$key][] = array(
			'attribute_id' => (int)$row['attribute_id'],
			'name'         => $row['attribute_name'],
			'label'        => $row['attribute_label'],
			'option_id'    => (int)$row['option_id'],
			'option'       => $row['option_label'],
			'image'        => ($image !== '') ? $image : null
		);

	}

	$groups = api_rows("SELECT product, product_group FROM products_groups_xref
		WHERE product IN (" . $in . ")
		ORDER BY product ASC, sort_order ASC");

	foreach ($groups as $row) {

		$key = (int)$row['product'];

		if (!isset($extras['groups'][$key])) { $extras['groups'][$key] = array(); }

		$extras['groups'][$key][] = (int)$row['product_group'];

	}

	$zones = api_rows("SELECT product_id, zone_id FROM products_zones_xref
		WHERE product_id IN (" . $in . ")
		ORDER BY product_id ASC, zone_id ASC");

	foreach ($zones as $row) {

		$key = (int)$row['product_id'];

		if (!isset($extras['zones'][$key])) { $extras['zones'][$key] = array(); }

		$extras['zones'][$key][] = (int)$row['zone_id'];

	}

	$extras['market_prices'] = api_product_market_prices_of($ids);

	// Bundle contents. Only a bundle has rows: switching it off empties them.
	if (pg_bundles_ready()) {

		$contents = api_rows("SELECT bundle_id, product_id, quantity FROM product_bundle_items
			WHERE bundle_id IN (" . $in . ")
			ORDER BY bundle_id ASC, sort_order ASC, id ASC");

		foreach ($contents as $row) {

			$extras['bundles'][(int)$row['bundle_id']][] = $row;

		}

	}

	return $extras;

}

// The columns every product read asks for, with the barcode pulled in as the
// sku. A subquery rather than a join, because product_barcodes is unique on the
// barcode and not on the product: a product carrying two barcodes would come
// back as two products through a join, which would break the row counts and the
// cursor along with them.
function api_product_select() {

	return "SELECT products.id, products.name, products.enabled, products.price,
			" . (pg_compare_at_price_ready() ? "products.compare_at_price," : "NULL AS compare_at_price,") . "
			" . (pg_product_content_ready() ? "products.content_amount, products.content_unit, products.gift_card," : "NULL AS content_amount, '' AS content_unit, 0 AS gift_card,") . "
			products.title, products.short_description, products.brand,
			products.gtin, products.mpn, products.image_name, products.taxable,
			products.shippable, products.free_shipping, products.weight,
			products.length, products.width, products.height,
			products.inventory, products.inventory_quantity, products.out_of_stock,
			products.tax_rate,
			" . api_product_fields_select() . "
			" . (pg_event_tickets_product_mark_ready() ? "products.gives_tickets," : "0 AS gives_tickets,") . "
			" . (pg_product_customs_ready() ? "products.hs_code, products.origin_country," : "'' AS hs_code, '' AS origin_country,") . "
			" . ltrim(pg_preorder_select_sql('products', pg_product_preorder_ready()), ', ') . ",
			" . (pg_bundles_ready() ? "products.bundle, products.bundle_pricing, products.bundle_discount_bp," : "0 AS bundle, 'fixed' AS bundle_pricing, 0 AS bundle_discount_bp,") . "
			" . (pg_reviews_ready() ? "products.rating_avg, products.rating_count," : "0 AS rating_avg, 0 AS rating_count,") . "
			" . (api_catalog_bin_columns() ? "products.recycled," : "0 AS recycled,") . "
			" . pg_stock_web_sql('products', 'public') . " AS web_order_quantity,
			products.timestamp,
			" . api_seo_columns('products.') . "
			(SELECT barcode FROM product_barcodes
			  WHERE product_barcodes.product_id = products.id
			  ORDER BY product_barcodes.id ASC LIMIT 1) AS barcode
		FROM products";

}

function api_products_list($params) {

	$where = array();

	// A product in the Recycle Bin is deleted as far as the shop is concerned.
	// It stays readable by id, so a sync that still holds it can see why it
	// went, but it is not listed as part of the catalogue.
	if (api_catalog_bin_columns()) {

		$where[] = "products.recycled = '0'";

	}

	// The incremental sync filter. Everything else on this endpoint is a
	// convenience; this is the one an integration actually runs on a schedule.
	if (isset($params['updated_since'])) {

		$where[] = "products.timestamp >= '" . (int)$params['updated_since'] . "'";

	}

	// sku is the product id, so it is looked up as one. A non-numeric sku cannot
	// match anything rather than being cast to zero and matching nothing
	// silently - the answer is the same, but this way is deliberate.
	if (isset($params['sku']) && $params['sku'] !== '') {

		$where[] = ctype_digit((string)$params['sku'])
			? "products.id = '" . (int)$params['sku'] . "'"
			: "0";

	}

	if (isset($params['barcode']) && $params['barcode'] !== '') {

		$where[] = "products.id IN (SELECT product_id FROM product_barcodes
			WHERE barcode = '" . escape($params['barcode']) . "')";

	}

	if (isset($params['search']) && $params['search'] !== '') {

		// ID / SKU, name, MPN, GTIN and barcode, all of which the answer holds.
		$where[] = pg_product_search_sql($params['search']);

	}

	if (isset($params['enabled'])) {

		$where[] = "products.enabled = '" . ($params['enabled'] ? '1' : '0') . "'";

	}

	if (isset($params['in_stock'])) {

		$where[] = "products.out_of_stock = '" . ($params['in_stock'] ? '0' : '1') . "'";

	}

	// The products that ship nowhere, by the products list's own condition.
	if (isset($params['without_zone'])) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
		$where[] = ($params['without_zone'] ? '' : 'NOT ') . '(' . pg_product_no_zone_where() . ')';

	}

	// The products whose pictures wait for a text.
	if (isset($params['without_alt'])) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_picture_text.php');
		$where[] = ($params['without_alt'] ? '' : 'NOT ') . '(' . pg_product_pictures_no_text_where(pg_product_pictures_ready()) . ')';

	}

	// The cursor is kept apart from the filters because the count, when it is
	// asked for, answers "how many rows match" and not "how many are left after
	// the point you have reached".
	//
	// Ordering is by timestamp then id and the pair is compared as a pair, so
	// rows written in the same second are still walked exactly once. Offset
	// paging over a catalogue that is being edited skips rows and repeats
	// others, which is how a sync quietly loses products.
	//
	// sort=newest walks the same pair the other way, the last changed first.
	// A search without a sort walks how well a product matches, then the id:
	// the product a code names, the text in the ID / SKU or name, the text in
	// another code, its words alone.
	$descending = api_list_descending($params);

	$by_match = api_list_by_match($params);

	$column = $by_match
		? '(' . pg_product_search_rank_sql($params['search']) . ')'
		: api_list_column($params, 'products.timestamp');

	$cursor = $by_match ? api_list_match_cursor($params) : api_list_cursor($params, $descending);

	$cursor_clause = ($cursor === null) ? '' : api_list_keyset_sql($column, 'products.id', $cursor, $descending);

	$paged_where = $where;

	if ($cursor_clause !== '') {

		$paged_where[] = $cursor_clause;

	}

	$where_sql = empty($paged_where) ? '' : ' WHERE ' . implode(' AND ', $paged_where);

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	// One row more than asked for. Whether that extra row exists is what says
	// there is another page, without a second COUNT query.
	$rows = api_rows(api_product_select() . $where_sql . "
		ORDER BY " . api_list_order_sql($column, 'products.id', $descending) . "
		LIMIT " . ($limit + 1));

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	$next_cursor = null;

	if ($has_more && !empty($rows)) {

		$last = $rows[count($rows) - 1];

		$next_cursor = $by_match
			? api_list_match_cursor_encode(api_value("SELECT $column FROM products WHERE products.id = '" . (int)$last['id'] . "'"), $last['id'])
			: api_list_cursor_encode($last['timestamp'], $last['id'], $descending, api_list_by_added($params));

	}

	$total = null;

	if (!empty($params['include_count'])) {

		$total = (int)api_value("SELECT COUNT(*) FROM products"
			. (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)));

	}

	$extras = api_product_extras(array_map(function ($row) { return $row['id']; }, $rows));

	$metric = api_product_measure_asked($params);

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_product_present($row, $extras, false, $metric);

	}

	api_ok_list($out, $limit, $next_cursor, $total);

}

function api_products_get($params) {

	$row = api_row(api_product_select() . " WHERE products.id = '" . (int)$params['id'] . "' LIMIT 1");

	if ($row === null) {

		api_fail_not_found(lang('Product'));

	}

	$product = api_product_present($row, api_product_extras(array($row['id'])), true, api_product_measure_asked($params));

	if (!empty($params['include_texts'])) {

		$texts = api_row("SELECT full_description, details, meta_description, keywords
			FROM products WHERE id = '" . (int)$row['id'] . "' LIMIT 1");

		if ($texts === null) {

			api_fail_not_found(lang('Product'));

		}

		$product += api_product_texts_present($texts);

	}

	api_ok($product);

}

// A product's long texts as they are stored, which is also how an update takes
// them. text_lengths stands before them: the site cuts nothing, but an AI app
// may cut a long answer, and a text shorter than its length then shows it.
function api_product_texts_present($row) {

	$texts = array(
		'full_description' => (string)$row['full_description'],
		'details'          => (string)$row['details'],
		'meta_description' => (string)$row['meta_description'],
		'keywords'         => (string)$row['keywords']
	);

	$lengths = array();

	foreach ($texts as $name => $text) {

		$lengths[$name] = mb_strlen($text, 'UTF-8');

	}

	return array('text_lengths' => $lengths) + $texts;

}

// The name a product is written with. It is the merchant SKU, so it has to be
// there and has to be free; trimmed, as the product screen trims it. Names are
// compared the way the catalogue compares them, which is the collation of the
// column - a case difference is not a different SKU. $except_id is the product
// being renamed, whose own row does not count as taken.
function api_products_name_or_fail($raw, $except_id = 0) {

	$name = trim((string)$raw);

	if ($name === '') {

		api_fail_validation(lang(array('string' => '{var:1} is required', 'vars' => array('name'))), 'name');

	}

	$taken = api_value("SELECT id FROM products
		WHERE name = '" . escape($name) . "'" . (($except_id > 0) ? " AND id != '" . (int)$except_id . "'" : '') . "
		LIMIT 1");

	if ($taken) {

		api_fail(409, 'name_taken', lang(array(
			'string' => 'A product with the name {var:1} already exists (id {var:2}).',
			'vars'   => array($name, (int)$taken)
		)), 'name');

	}

	return $name;

}

// The row a new product starts from before the request's fields are laid
// over it, stamped with the key's owner. POST /product-groups/variant-sets
// starts its variants from it too.
function api_products_create_defaults($owner_id) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/new_product_defaults.php');

	// enabled is off, so an import can be looked at before the shop starts
	// selling it.
	return pg_new_product_row($owner_id);

}

// Add a product.
//
// The row and its cross-references are written by pg_pb_create_product()
// (product_builder.php), the same function the product screen calls, so a
// product made here is the same shape as one made by hand: the SEO address
// name, the tag cloud keywords, the out-of-stock flag and the group and
// attribute links are all filled in by the code that owns them rather than by a
// second INSERT that would drift away from it.
//
// Three things this endpoint does that the screen does not have to:
//
//   The name is checked before the write. get_unique_name() renames a taken SKU
//   to NAME[1] and says nothing, which is a reasonable answer to an operator
//   looking at the screen and a terrible one to a marketplace that will look
//   for the SKU it sent and not find it.
//
//   The owner is passed in. The screens run inside a session and the builder
//   reads USER_ID from it; the API has no session, so the application owner is
//   written instead - the same attribution api_products_update() makes.
//
//   The form-field source is passed in as an empty array. The builder reads
//   the posted custom-form rows out of $_POST by default, and this request has
//   no form behind it.
function api_products_create($params) {

	api_sale_flag_stop($params, true);

	require_once(dirname(dirname(dirname(dirname(__FILE__)))) . '/product_builder.php');

	$name = api_products_name_or_fail($params['name']);

	$params = api_product_measures_or_fail($params);

	$app = api_current_app();

	$product = api_products_create_defaults((int)$app['owner']['id']);
	$product['name'] = $name;

	// The same whitelist the update uses, and the second gate for the same
	// reason: the validator has already refused an unknown parameter, and this
	// decides what a known one is allowed to touch.
	$text_columns = array(
		'title'             => 'title',
		'short_description' => 'short_description',
		'full_description'  => 'full_description',
		'meta_description'  => 'meta_description',
		'meta_keywords'     => 'meta_keywords',
		'keywords'          => 'keywords',
		'brand'             => 'brand',
		'gtin'              => 'gtin',
		'mpn'               => 'mpn',
		'notes'             => 'notes',
		'details'           => 'details',
		'google_product_category' => 'google_product_category'
	);

	$boolean_columns = array(
		'enabled'       => 'enabled',
		'taxable'       => 'taxable',
		'shippable'     => 'shippable',
		'free_shipping' => 'free_shipping',
		'inventory'     => 'inventory'
	);

	$decimal_columns = array(
		'weight' => 'weight',
		'length' => 'length',
		'width'  => 'width',
		'height' => 'height'
	);

	foreach ($text_columns as $param => $column) {

		if (array_key_exists($param, $params)) {

			$product[$column] = $params[$param];

		}

	}

	foreach ($boolean_columns as $param => $column) {

		if (array_key_exists($param, $params)) {

			$product[$column] = $params[$param] ? '1' : '0';

		}

	}

	foreach ($decimal_columns as $param => $column) {

		if (array_key_exists($param, $params)) {

			$product[$column] = (float)$params[$param];

		}

	}

	if (array_key_exists('price', $params)) {

		$product['price'] = (int)$params['price'];

	}

	// Absent, null, empty or 0: the product starts without a "was" price.
	if (array_key_exists('compare_at_price', $params)) {

		$product['compare_at_price'] = api_products_compare_at_price_param($params['compare_at_price']);

	}

	$product = array_merge($product, api_product_read_or_fail(api_products_content_read($params)));
	$product = array_merge($product, api_products_customs_param($params));
	$product = array_merge($product, api_products_preorder_param($params));
	$product = array_merge($product, api_products_tickets_param($params));

	$fields = api_product_fields_or_fail($params);

	$product = array_merge($product, $fields['columns']);

	// Absent means "follow the tax zone", which is the column default. Present
	// and empty means the same thing said out loud, and both write NULL.
	if (array_key_exists('tax_rate', $params)) {

		$product['tax_rate'] = parse_tax_rate($params['tax_rate']);

	} else {

		$product['tax_rate'] = NULL;

	}

	if (array_key_exists('inventory_quantity', $params)) {

		$product['inventory_quantity'] = (int)$params['inventory_quantity'];

	}

	// The shop address the product is reachable at.
	//
	// pg_pb_create_product() falls back to the short description and then to
	// the name, which is the right order for the screen: an operator who has
	// not typed an address has usually typed a description. Through the API the
	// title is the better source - it is the customer facing name of the
	// article, where the name is a warehouse code - so it is offered first and
	// the builder's own chain still catches a product that has no title.
	if (!isset($product['address_name']) && ($product['title'] !== '') && ($product['title'] !== null)) {

		$product['address_name'] = $product['title'];

	}

	$image_slots = array();

	$images = api_products_images($params, 0, $image_slots);

	$barcode = api_products_barcode($params);

	$group_ids = api_products_create_group_ids($params);

	// Left out, every zone; an empty list, none.
	$zone_ids = pg_pb_new_product_zone_ids(api_products_zone_ids($params));

	$attributes = api_products_create_attributes($params);

	api_products_create_variant_set_hold($attributes, $group_ids, array_key_exists('attributes', $params));

	$relations = array(
		'group_ids'   => $group_ids,
		'zone_ids'    => $zone_ids,
		'attributes'  => $attributes,
		'images'      => ($images === null) ? array() : $images,
		// No form behind this request, so the builder is told not to look for
		// one rather than left to read whatever $_POST happens to hold.
		'submit_form' => array(),
		// The first row of the product's price history (MCP tools included).
		'price_source' => 'api'
	);

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_on_behalf.php');

	// Marked as paid on the customer's behalf, it is made without tax: said
	// in warnings, in a rehearsal too.
	$untaxed = pg_product_on_behalf_note(array_intersect_key($fields['columns'], array('on_behalf' => 0)), false);

	if ($untaxed !== '') {

		api_answer_warnings(array($untaxed));

	}

	// Everything above is a check on what arrived; the next line puts a product
	// in the catalogue. A rehearsal says which zones it would ship to.
	api_dry_run_stop('created', 'product', array('name' => $name, 'zone_ids' => $zone_ids));

	$id = (int)pg_product_options_locked($attributes, function ($held) use ($product, $relations) {

		return pg_pb_create_product($product, array_merge($relations, array('attributes' => $held)));

	});

	if (!$id) {

		api_fail_server(lang('The product could not be created.'));

	}

	api_products_images_wait($id, $image_slots);

	pg_market_prices_save($id, $fields['market_prices']);

	// Created into a variant set it gets the set's form.
	pg_variant_set_form_joined_groups($id, array());

	if ($barcode !== null) {

		pg_assign_product_barcode($id, $barcode);

	}

	api_products_rescore($id);

	pg_audit_record('create', 'products', $id);

	log_activity(lang(array(
		'string' => 'Product ({var:1}) was added through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($name, $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	$row = api_row(api_product_select() . " WHERE products.id = '" . $id . "' LIMIT 1");

	// Translate on save: its new texts go to the engine.
	if (function_exists('pg_tr_owner_auto_saved')) {
		pg_tr_owner_auto_saved('product', (int)$id, (int)$app['owner']['id']);
	}

	pg_announce('product.created', array('id' => $id, 'name' => $row['name']), array('listeners' => false));

	api_ok(api_product_present($row, api_product_extras(array($id))), 201);

}

// The compare_at_price a write sent, as products.compare_at_price stores it:
// null for none (JSON null, an empty value or 0), the minor units otherwise.
// The router has kept the figure to whole minor units within the column.
//
// A site that took the code but not the 2026.11.0 upgrade has no column to
// write it to, and is refused before anything is written rather than having
// the field dropped: dropping a field is how an integration writes nothing
// for a year and gets 200 every time.
function api_products_compare_at_price_param($value) {

	if (!pg_compare_at_price_ready()) {

		api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));

	}

	$value = pg_compare_at_price_value($value);

	if ($value === false) {

		api_fail_validation(lang(array('string' => '{var:1} is above the largest accepted value.', 'vars' => 'compare_at_price')), 'compare_at_price');

	}

	return $value;

}

// The customs fields a write sent, as the product screen stores them:
// column => value for each one sent ('' clears it), or the name of the first
// field the screen would refuse.
function api_products_customs_values($params) {

	$values = array();

	if (array_key_exists('hs_code', $params)) {

		$values['hs_code'] = pg_product_hs_code_parse($params['hs_code']);

		if ($values['hs_code'] === false) {

			return 'hs_code';

		}

	}

	if (array_key_exists('origin_country', $params)) {

		$values['origin_country'] = pg_product_origin_country_parse($params['origin_country']);

		if ($values['origin_country'] === false) {

			return 'origin_country';

		}

	}

	return $values;

}

// The customs columns to write, refused with 422 when a value is not valid.
// A site that took the code but not the 11.0.130 step has no columns to write
// them to and answers 503 rather than dropping the fields, as for
// compare_at_price.
function api_products_customs_read($params) {

	if (!array_key_exists('hs_code', $params) && !array_key_exists('origin_country', $params)) {

		return array();

	}

	if (!pg_product_customs_ready()) {

		return api_product_field_refusal(array_key_exists('hs_code', $params) ? 'hs_code' : 'origin_country', lang('The database has to be updated first.'), 503, 'service_unavailable');

	}

	$values = api_products_customs_values($params);

	if ($values === 'hs_code') {

		return api_product_field_refusal('hs_code', lang('The HS code may hold only digits and dots, up to 16 characters.'));

	}

	if ($values === 'origin_country') {

		return api_product_field_refusal('origin_country', lang('The country of origin is not a known country.'));

	}

	return $values;

}

// The same for a request: a refusal ends it.
function api_products_customs_param($params) {

	return api_product_read_or_fail(api_products_customs_read($params));

}

// What the product contains as a write asks for it: both columns, or a
// refusal; array() when neither field is sent. One sent alone goes with what
// the product has ($stored), null for either takes the content off. 503
// before the 11.0.453 step has added the columns.
function api_products_content_read($params, $stored = array()) {

	$sent = array_values(array_intersect(array('content_amount', 'content_unit'), array_keys($params)));

	if (!$sent) {

		return array();

	}

	if (!pg_product_content_ready()) {

		return api_product_field_refusal($sent[0], lang('The database has to be updated first.'), 503, 'service_unavailable');

	}

	$values = array();

	foreach (array('content_amount', 'content_unit') as $field) {

		$values[$field] = trim((string)(array_key_exists($field, $params) ? $params[$field] : ($stored[$field] ?? '')));

	}

	foreach ($sent as $field) {

		if ($values[$field] !== '') {

			continue;

		}

		// The other one, sent with a value, says that it has a content.
		if ((count($sent) === 1) || (implode('', $values) === '')) {

			return pg_product_content_columns(null);

		}

		return api_products_content_apart($field);

	}

	if (!isset(pg_product_content_units()[$values['content_unit']])) {

		return ($values['content_unit'] === '') ? api_products_content_apart('content_unit') : api_product_field_refusal('content_unit', lang(array(
			'string' => '{var:1} must be one of: {var:2}',
			'vars'   => array('content_unit', implode(', ', array_keys(pg_product_content_units())))
		)));

	}

	if ($values['content_amount'] === '') {

		return api_products_content_apart('content_amount');

	}

	$content = pg_product_content_parse($values['content_amount'], $values['content_unit']);

	return $content ? pg_product_content_columns($content)
		: api_product_field_refusal('content_amount', lang('content_amount is a number above zero, with at most 8 digits before the point and 4 after it; null takes the content off.'));

}

// The refusal of one of the two without the other.
function api_products_content_apart($missing) {

	return api_product_field_refusal($missing, lang('content_amount and content_unit go together: send both, or null to take the content off.'));

}

// The content a product has, asked only where a write sends one of the two.
function api_products_content_stored($params, $id) {

	$alone = array_key_exists('content_amount', $params) !== array_key_exists('content_unit', $params);

	return ($alone && pg_product_content_ready()) ? (array)api_row("SELECT content_amount, content_unit FROM products WHERE id = '" . (int)$id . "' LIMIT 1") : array();

}

// The "Gives tickets" mark a write asks for, as the product screen stores
// it: '1' or '0'. 503 before the 11.0.247 step has added the column.
function api_products_tickets_read($params) {

	if (!array_key_exists('gives_tickets', $params)) {

		return array();

	}

	if (!pg_event_tickets_product_mark_ready()) {

		return api_product_field_refusal('gives_tickets', lang('The database has to be updated first.'), 503, 'service_unavailable');

	}

	return array('gives_tickets' => $params['gives_tickets'] ? '1' : '0');

}

// The same for a request: a refusal ends it.
function api_products_tickets_param($params) {

	return api_product_read_or_fail(api_products_tickets_read($params));

}

// The pre-order columns a write's preorder_date asks for, as the product
// screen stores them: a date after today puts the product on pre-order and
// turns the back order on with it; null or an empty value ends it. 422 for
// any other date, 503 before the 11.0.151 step has added the columns. A
// preorder_limit goes with a date of the same request, 422 without one.
function api_products_preorder_read($params) {

	$limit = isset($params['preorder_limit']) ? pg_preorder_limit_parse($params['preorder_limit']) : null;

	if (($limit !== null) && (pg_preorder_date_parse($params['preorder_date'] ?? null) === '')) {

		return api_product_field_refusal('preorder_limit', lang('A limit needs a pre-order: send preorder_date with it.'));

	}

	if (($limit !== null) && !pg_preorder_limit_ready()) {

		return api_product_field_refusal('preorder_limit', lang('The database has to be updated first.'), 503, 'service_unavailable');

	}

	if (!array_key_exists('preorder_date', $params)) {

		return array();

	}

	if (!pg_product_preorder_ready()) {

		return api_product_field_refusal('preorder_date', lang('The database has to be updated first.'), 503, 'service_unavailable');

	}

	$date = pg_preorder_date_parse($params['preorder_date']);

	if ($date === '') {

		return pg_preorder_from_post(array());

	}

	$problem = pg_preorder_problem(true, $params['preorder_date'], pg_preorder_today());

	if ($problem !== '') {

		return api_product_field_refusal('preorder_date', lang($problem));

	}

	return pg_preorder_from_post(array('preorder' => 1, 'preorder_date' => $date) + array_intersect_key($params, array('preorder_limit' => 1)));

}

// The same for a request: a refusal ends it.
function api_products_preorder_param($params) {

	return api_product_read_or_fail(api_products_preorder_read($params));

}

// The groups a new product is filed under. Every id has to exist: a group that
// is not there is a mapping mistake on the integration side, and storing the
// link anyway would leave a product hanging off nothing.
function api_products_create_group_ids($params) {

	if (!array_key_exists('group_ids', $params)) {

		return array();

	}

	$ids = array();

	foreach ($params['group_ids'] as $raw) {

		$group_id = (int)$raw;

		if (!$group_id or in_array($group_id, $ids, true)) {

			continue;

		}

		if (!api_value("SELECT id FROM product_groups WHERE id = '" . $group_id . "' LIMIT 1")) {

			api_fail_validation(lang(array(
				'string' => 'There is no product group with the id {var:1}.',
				'vars'   => array($group_id)
			)), 'group_ids');

		}

		$ids[] = $group_id;

	}

	return $ids;

}

// The shipping zones sent, null when the field was left out: a new product
// then gets every zone and an update leaves the stored ones. An empty list is
// an answer of its own, no zone. An id that is not a zone is refused.
function api_products_zone_ids($params) {

	if (!isset($params['zone_ids'])) {

		return null;

	}

	if (!function_exists('pg_pb_unknown_zone_id')) {

		$directory = defined('PG_FUNCTIONS_DIR') ? PG_FUNCTIONS_DIR : dirname(dirname(dirname(__FILE__)));

		require_once($directory . '/product_builder.php');

	}

	$ids = array_values(array_unique(array_map('intval', $params['zone_ids'])));

	$unknown = pg_pb_unknown_zone_id($ids);

	if ($unknown !== null) {

		api_fail_validation(lang(array(
			'string' => 'There is no shipping zone with the id {var:1}.',
			'vars'   => array($unknown)
		)), 'zone_ids');

	}

	return $ids;

}

// The statements that bring a product's group links from $stored to $wanted.
//
// A link row (products_groups_xref) also holds the product's sort order in the
// group, its featured mark, featured sort order and new date, set on Edit
// Product Group and Featured and New Items. Deleting every row and inserting
// bare ones reset all of them in each group, so only the groups taken off are
// deleted and only the new ones inserted. The difference walk is the product
// screen's own (pg_pb_group_links_change()). Pure: runs no query.
function api_products_group_link_statements($id, $stored, $wanted) {

	if (!function_exists('pg_pb_group_links_change')) {

		$directory = defined('PG_FUNCTIONS_DIR') ? PG_FUNCTIONS_DIR : dirname(dirname(dirname(__FILE__)));

		require_once($directory . '/product_builder.php');

	}

	$id = (int)$id;
	$change = pg_pb_group_links_change($stored, $wanted);
	$statements = array();

	if ($change['remove']) {

		$statements[] = "DELETE FROM products_groups_xref
			WHERE product = '" . $id . "'
			AND product_group IN (" . implode(', ', array_map('intval', $change['remove'])) . ")";

	}

	foreach ($change['add'] as $group_id) {

		$statements[] = "INSERT INTO products_groups_xref (product, product_group)
			VALUES ('" . $id . "', '" . (int)$group_id . "')";

	}

	return $statements;

}

// A variant set member's options held against its set on an update, as Edit
// Product holds them: one option of every attribute the set varies on, and
// no other member with the same options on those attributes. The
// storefront picker takes the first member of a combination, so the other
// could no longer be bought. The sets are the ones the product is in after
// the write (group_ids, when sent, replaces them); its options are the ones
// sent, else the stored ones. A set it was already in with an unchanged
// choice is not checked, so a set holding an old clash still takes the
// product's other fields. Refused with 422 on attributes, or on group_ids
// when only the groups were sent.
function api_products_variant_set_hold($id, $attributes, $group_ids) {

	$stored_groups = array();

	foreach (api_rows("SELECT product_group FROM products_groups_xref WHERE product = '" . (int)$id . "'") as $row) {

		$stored_groups[] = (int)$row['product_group'];

	}

	$sets = pg_variant_set_group_ids(($group_ids !== null) ? $group_ids : $stored_groups, 'api_rows');

	if (empty($sets)) {

		return;

	}

	$stored = pg_variant_set_product_options(array($id), 'api_rows');

	$stored = isset($stored[(int)$id]) ? $stored[(int)$id] : array();

	$options = $stored;

	if ($attributes !== null) {

		$options = array();

		foreach ($attributes as $attribute) {

			$options[(int)$attribute['attribute_id']] = (int)$attribute['option_id'];

		}

	}

	foreach (pg_variant_set_sets_to_hold($sets, $stored_groups, $stored, $options) as $group_id) {

		$fit = pg_variant_set_member_check($id, $options, pg_variant_set_shape($group_id, 'api_rows'));

		if ($fit) {

			api_fail_validation(pg_variant_set_fit_sentence($fit, 'api_value'), ($attributes !== null) ? 'attributes' : 'group_ids');

		}

	}

}

// A new product filed into a variant set (a group_ids entry with
// display_type select) held against it as an update is: one option of every
// attribute the set varies on, no member with the same options on those
// attributes. Refused with 422 on attributes when they were sent, else on group_ids.
function api_products_create_variant_set_hold($attributes, $group_ids, $attributes_sent) {

	$shapes = array();

	foreach (pg_variant_set_group_ids($group_ids, 'api_rows') as $group_id) {

		$shapes[$group_id] = pg_variant_set_shape($group_id, 'api_rows');

	}

	if (empty($shapes)) {

		return;

	}

	$options = array();

	foreach ($attributes as $attribute) {

		$options[(int)$attribute['attribute_id']] = (int)$attribute['option_id'];

	}

	$problem = pg_variant_set_new_product_problem($options, $shapes);

	if ($problem) {

		api_fail_validation(pg_variant_set_fit_sentence($problem['fit'], 'api_value'), $attributes_sent ? 'attributes' : 'group_ids');

	}

}

// What makes the new row one variant rather than another.
//
// The pair is checked, not just the two halves: an option belongs to exactly
// one attribute, and a product carrying option "Red" under attribute "Size"
// would list correctly in the panel and mean nothing on a marketplace. One
// value per attribute, because two answers to "what size is it" is not a thing
// the shop can act on; an attribute a product may hold several of (the models
// a part fits) takes a row for each of its options, as the product is read.
function api_products_create_attributes($params) {

	if (!array_key_exists('attributes', $params)) {

		return array();

	}

	$pairs  = array();
	$marked = pg_product_attribute_hold_ids();
	$seen   = array();
	$sent   = array();

	foreach ($params['attributes'] as $entry) {

		$sent[] = (is_array($entry) && isset($entry['option_id'])) ? (int)api_products_bundle_whole($entry['option_id']) : 0;

	}

	$sent = array_filter(array_unique($sent));

	// product_attribute_options.product_attribute_id is the owning attribute -
	// the xref calls the same thing attribute_id, which is why this reads
	// like a typo and is not one.
	$owners = $sent ? array_column(api_rows(
		"SELECT id, product_attribute_id FROM product_attribute_options WHERE id IN (" . implode(',', $sent) . ")"), 'product_attribute_id', 'id') : array();

	foreach ($params['attributes'] as $index => $entry) {

		if (!is_array($entry)) {

			api_fail_validation(lang('Each attribute must be an object of {attribute_id, option_id}.'), 'attributes');

		}

		$attribute_id = isset($entry['attribute_id']) ? (int)api_products_bundle_whole($entry['attribute_id']) : 0;
		$option_id    = isset($entry['option_id'])    ? (int)api_products_bundle_whole($entry['option_id'])    : 0;

		if (!$attribute_id or !$option_id) {

			api_fail_validation(lang('Each attribute must be an object of {attribute_id, option_id}.'), 'attributes');

		}

		if (isset($seen[$attribute_id]) && !in_array($attribute_id, $marked, true)) {

			api_fail_validation(lang(array(
				'string' => 'Attribute {var:1} was sent twice. A product carries one option per attribute.',
				'vars'   => array($attribute_id)
			)), 'attributes');

		}

		if (!isset($owners[$option_id]) || ((int)$owners[$option_id] !== $attribute_id)) {

			api_fail_validation(lang(array(
				'string' => 'Option {var:1} does not belong to attribute {var:2}.',
				'vars'   => array($option_id, $attribute_id)
			)), 'attributes');

		}

		$seen[$attribute_id] = true;

		$pairs[] = array('attribute_id' => $attribute_id, 'option_id' => $option_id);

	}

	return pg_product_options_held($pairs, $marked)['pairs'];

}

// The images a product is given, as file names from the Files library.
//
// The product row and the gallery store file names, not addresses, because
// files are served from the site root by name. An address is accepted as well,
// as long as it is one of this site's own: the API hands images out as
// addresses, and a client that reads a product and writes it back should not
// have to know the difference. An address on another site is refused, except
// one the product ($product_id) already has: it is kept as it is stored.
// Answers null when the request did not mention images, so an update leaves
// them alone.
//
// With $slots an array, an address on another site is taken too: it goes
// into $slots in its place among the names, as array('url' => address), and is
// fetched into Files after the product was written
// (includes/fn/product_picture_fetch.php). One fetched before is its file.
function api_products_images($params, $product_id = 0, &$slots = null) {

	if (!array_key_exists('images', $params)) {

		return null;

	}

	$base = URL_SCHEME . HOSTNAME_SETTING . PATH;

	$names = array();

	$held = null;

	foreach ($params['images'] as $raw) {

		$name = trim((string)$raw);

		if (pg_product_picture_outside($name) !== '') {

			if ($held === null) { $held = api_products_picture_names($product_id); }

			$stored = api_products_held_picture($name, $held);

			if ($stored !== '') {

				if (!in_array($stored, $names, true)) { $names[] = $stored; }

				if (is_array($slots)) { $slots[] = $stored; }

				continue;

			}

		}

		$name = pg_product_picture_own_name($name, $base);

		if (is_array($slots) && (pg_product_picture_outside($name) !== '') && pg_product_picture_fetch_ready()) {

			$url = pg_product_picture_fetch_address($name);

			if ($url === '') {

				api_fail_validation(lang(array(
					'string' => 'The address {var:1} is not one a picture can be fetched from: it starts with https:// and is at most {var:2} characters long.',
					'vars'   => array(mb_substr($name, 0, 100), PG_PRODUCT_PICTURE_ADDRESS_MAX)
				)), 'images');

			}

			$fetched = pg_product_pictures_fetched(array($url));

			if (!isset($fetched[$url])) {

				$slots[] = array('url' => $url);

				continue;

			}

			$name = $fetched[$url];

		}

		if (($name === '') || in_array($name, $names, true)) {

			continue;

		}

		$file = api_row("SELECT id, type FROM files WHERE name = '" . escape($name) . "' LIMIT 1");

		if ($file === null) {

			api_fail_validation(lang(array(
				'string' => 'There is no file named {var:1} in the Files library.',
				'vars'   => array($name)
			)), 'images');

		}

		if (!in_array(strtolower((string)$file['type']), array('jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg'), true)) {

			api_fail_validation(lang(array(
				'string' => 'The file {var:1} is not an image.',
				'vars'   => array($name)
			)), 'images');

		}

		$names[] = $name;

		if (is_array($slots)) { $slots[] = $name; }

	}

	return $names;

}

// Leaves the addresses among a written product's pictures to the general job;
// a list without one takes the product off the waiting list.
function api_products_images_wait($product_id, $slots) {

	$app = api_current_app();

	if (!pg_product_picture_fetch_queue($product_id, $slots, (int)$app['owner']['id'])) {

		api_fail_server(lang('The addresses of the pictures could not be stored. Send the images again.'));

	}

}

// The picture names a product is stored with: the main one, then the gallery.
function api_products_picture_names($product_id) {

	if ((int)$product_id <= 0) {

		return array();

	}

	return pg_product_images_stored($product_id);

}

// A product's pictures with their alt texts and places, in the order of
// images. $pictures is file name => address, $alts pg_product_image_alts() of
// the product. Pure.
function api_product_image_details($pictures, $alts) {

	$details = array();

	foreach ($pictures as $name => $url) {

		$details[] = array('url' => $url, 'alt' => (string)($alts[pg_product_picture_key($name)] ?? ''), 'position' => count($details) + 1);

	}

	return $details;

}

// The name among $held whose picture on another site has the address $address,
// or '' when the product has no such picture. A product is stored with the
// address as it was typed ("//cdn.example.com/red bag.jpg") and read with the
// one a browser opens, so the two are compared in that form. Pure.
function api_products_held_picture($address, $held) {

	$address = pg_product_picture_outside($address);

	foreach ($held as $name) {

		if (($address !== '') && (pg_product_picture_outside($name) === $address)) {

			return (string)$name;

		}

	}

	return '';

}

// The barcode a request gives a product, checked before anything is written.
//
// Answers null when there is nothing to write: the request did not mention a
// barcode, or the product already carries the same one. A barcode is only ever
// added, never swapped, which is what the product screen does too: a code that
// is already on a printed label has to keep scanning as this product.
function api_products_barcode_read($params, $product_id = 0) {

	if (!array_key_exists('barcode', $params) || (trim((string)$params['barcode']) === '')) {

		return null;

	}

	$barcode = trim((string)$params['barcode']);

	if (!defined('BARCODE_ENABLED') || !BARCODE_ENABLED) {

		return api_product_field_refusal('barcode', lang('Barcodes are switched off on this site.'));

	}

	if ($product_id) {

		$current = (string)db_value("SELECT barcode FROM product_barcodes
			WHERE product_id = '" . (int)$product_id . "' ORDER BY id ASC LIMIT 1");

		if ($current !== '') {

			if ($current === $barcode) {

				return null;

			}

			return api_product_field_refusal('barcode', lang(array(
				'string' => 'This product already has the barcode {var:1}. A barcode is not replaced through the API, because labels may already carry it.',
				'vars'   => array($current)
			)));

		}

	}

	$type = defined('BARCODE_DEFAULT_TYPE') ? BARCODE_DEFAULT_TYPE : 'CODE128';

	if (!pg_barcode_matches_format($barcode, $type)) {

		return api_product_field_refusal('barcode', lang(array(
			'string' => 'The barcode does not match the site\'s barcode format ({var:1}).',
			'vars'   => array($type)
		)));

	}

	if (db_value("SELECT product_id FROM product_barcodes WHERE barcode = '" . escape($barcode) . "' LIMIT 1")) {

		return api_product_field_refusal('barcode', lang('Another product already carries this barcode.'));

	}

	// Nor another product's code: a scan resolves a barcode before a product
	// code, so it would move this product's stock instead of that one's.
	$holder = pg_product_name_holder($barcode, $product_id, false);

	if ($holder) {

		return api_product_field_refusal('barcode', pg_barcode_code_taken_text($barcode, $holder));

	}

	return $barcode;

}

// The same for a request: a refusal ends it.
function api_products_barcode($params, $product_id = 0) {

	return api_product_read_or_fail(api_products_barcode_read($params, $product_id));

}

// Scores the product's meta half now rather than leaving it to the product
// list or the nightly job: every column it reads may just have changed, and a
// client that reads the product back in the next call should see the score its
// own change produced. The catalogue's shared scorer
// (pg_catalog_seo_rescore()), which the Workspace's product create and the
// group writer use too.
function api_products_rescore($product_id) {

	api_seo_library();

	pg_catalog_seo_rescore('product', $product_id);

}

function api_products_update($params) {

	api_sale_flag_stop($params);

	$id = (int)$params['id'];

	$existing = api_row("SELECT id, name" . (api_catalog_bin_columns() ? ", recycled" : ", 0 AS recycled") . "
		FROM products WHERE id = '" . $id . "' LIMIT 1");

	if ($existing === null) {

		api_fail_not_found(lang('Product'));

	}

	// Edit Product neither saves nor deletes a product in the Recycle Bin. A
	// write here would switch a binned product on while its group rows wait
	// for the restore, and the shop would sell it again from the bin.
	if (api_catalog_row_binned($existing)) {

		api_fail(409, 'already_recycled', lang('This product is in the Recycle Bin. Restore it in the Catalog Manager first.'));

	}

	$ships_from_was = pg_preorder_active_date(pg_preorder_product_row($id), pg_preorder_today());

	// Which parameter writes which column, and how. Anything not named here
	// cannot be written through this endpoint no matter what arrives in the
	// body - the validator has already refused unknown parameters, and this is
	// the second gate.
	$text_columns = array(
		'name'              => 'name',
		'title'             => 'title',
		'short_description' => 'short_description',
		'full_description'  => 'full_description',
		'meta_description'  => 'meta_description',
		'meta_keywords'     => 'meta_keywords',
		'keywords'          => 'keywords',
		'brand'             => 'brand',
		'gtin'              => 'gtin',
		'mpn'               => 'mpn',
		'notes'             => 'notes',
		'details'           => 'details',
		'google_product_category' => 'google_product_category'
	);

	$boolean_columns = array(
		'enabled'       => 'enabled',
		'taxable'       => 'taxable',
		'shippable'     => 'shippable',
		'free_shipping' => 'free_shipping'
	);

	$decimal_columns = array(
		'weight' => 'weight',
		'length' => 'length',
		'width'  => 'width',
		'height' => 'height'
	);

	$params = api_product_measures_or_fail($params);

	// The name is the SKU and is held to the rule POST /products applies: two
	// products of one name leave the import and every lookup by name not
	// knowing which one is meant, and an empty one is a product nobody can
	// find. The product's own name sent again is not checked, so a catalogue
	// that already holds a duplicate (the product screen does not refuse one
	// on edit) still takes an update that resends the whole record.
	if (array_key_exists('name', $params)) {

		$name = trim((string)$params['name']);

		$params['name'] = (($name !== '') && ($name === (string)$existing['name']))
			? $name
			: api_products_name_or_fail($name, $id);

	}

	$set = array();

	// tax_rate is nullable and an empty string clears it, which is how an
	// integration says "follow the tax zone" again. The other decimals have no
	// null state, so they stay in the plain group.
	if (array_key_exists('tax_rate', $params)) {

		$rate = parse_tax_rate($params['tax_rate']);

		$set[] = ($rate === NULL) ? "tax_rate = NULL" : "tax_rate = '" . escape($rate) . "'";

	}


	foreach ($text_columns as $param => $column) {

		if (array_key_exists($param, $params)) {

			$set[] = $column . " = '" . escape($params[$param]) . "'";

		}

	}

	foreach ($boolean_columns as $param => $column) {

		if (array_key_exists($param, $params)) {

			$set[] = $column . " = '" . ($params[$param] ? '1' : '0') . "'";

		}

	}

	foreach ($decimal_columns as $param => $column) {

		if (array_key_exists($param, $params)) {

			$set[] = $column . " = '" . (float)$params[$param] . "'";

		}

	}

	if (array_key_exists('price', $params)) {

		$set[] = "price = '" . (int)$params['price'] . "'";

	}

	// null, an empty value or 0 takes the "was" price off.
	if (array_key_exists('compare_at_price', $params)) {

		$set[] = "compare_at_price = " . pg_compare_at_price_sql(api_products_compare_at_price_param($params['compare_at_price']));

	}

	foreach (api_products_customs_param($params) as $column => $value) {

		$set[] = $column . " = '" . escape($value) . "'";

	}

	foreach (api_products_tickets_param($params) as $column => $value) {

		$set[] = $column . " = '" . escape($value) . "'";

	}

	if ($content = api_product_read_or_fail(api_products_content_read($params, api_products_content_stored($params, $id)))) {

		$set[] = pg_product_content_set_sql($content);

	}

	foreach (api_products_preorder_param($params) as $column => $value) {

		$set[] = $column . " = " . (($value === null) ? 'NULL' : "'" . escape((string)$value) . "'");

	}

	$group_ids = array_key_exists('group_ids', $params) ? api_products_create_group_ids($params) : null;

	$zone_ids = api_products_zone_ids($params);

	$attributes = array_key_exists('attributes', $params) ? api_products_create_attributes($params) : null;

	$image_slots = array();

	$images = api_products_images($params, $id, $image_slots);

	// Nothing but addresses to fetch: the pictures the product has stay until
	// the first of them is here.
	if (!$images && $image_slots) { $images = null; }

	$barcode = api_products_barcode($params, $id);

	// The main photo is a column on the row; the gallery is rewritten below.
	if ($images !== null) {

		$set[] = "image_name = '" . escape($images ? $images[0] : '') . "'";

	}

	$bundle = api_products_bundle_write($params, $id);

	if ($bundle !== null) {

		$set = array_merge($set, $bundle['set']);

	}

	// After the bundle's own columns: a backorder sent with the switch is the
	// one that stays.
	$fields = api_product_fields_or_fail($params, $id);

	foreach ($fields['columns'] as $column => $value) {

		$set[] = $column . " = '" . escape($value) . "'";

	}

	// A barcode the product already carries is a field that was sent and
	// needs no write, not an empty request.
	if (empty($set) && ($group_ids === null) && ($zone_ids === null) && ($attributes === null) && !array_key_exists('barcode', $params) && !$fields['sent'] && !$image_slots
		&& (($bundle === null) || ($bundle['items'] === null))) {

		api_fail_validation(lang('No writable field was sent.'));

	}

	if (($attributes !== null) || ($group_ids !== null)) {

		api_products_variant_set_hold($id, $attributes, $group_ids);

	}

	$app = api_current_app();

	// Every field this endpoint writes feeds the meta half of the SEO score, so
	// the stored analysis is stale after the write. The product screen marks it
	// the same way; leaving it out here is what made a title changed through the
	// API keep the score of the title it replaced.
	$set[] = "seo_analysis_current = '0'";

	// Taken off sale, the product goes on in the bundles that hold it and the
	// subscriptions that renew it: said in warnings, in a rehearsal too.
	$off_sale = '';

	if (array_key_exists('enabled', $params) && !$params['enabled']) {

		require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');

		$off_sale = pg_product_off_sale_sentence(pg_product_off_sale_facts(pg_products_on_sale_among(array($id))), false);

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_on_behalf.php');

	// A product paid on the customer's behalf is set to no tax: said too.
	$untaxed = pg_product_on_behalf_note(array_intersect_key($fields['columns'], array('on_behalf' => 0, 'tax_class' => 0))
			+ array('taxable' => !empty($params['taxable']), 'tax_rate' => parse_tax_rate(isset($params['tax_rate']) ? $params['tax_rate'] : '')),
		!empty($fields['stored']['on_behalf']));

	api_answer_warnings(array_values(array_filter(array($off_sale, $untaxed))));

	api_dry_run_stop('updated', 'product', array('id' => $id, 'fields' => count($set)));

	$audit_before = pg_audit_fetch('products', $id);

	// The links are rewritten, not appended, as the product screen rewrites
	// them: a list sent here is the whole answer, and an empty one clears it.
	// Before the row, so the pictures it has are read with their own main one.
	if ($images !== null) {

		pg_product_images_write($id, $images, 'api_exec');

	}

	// A pre-order's new day goes to the lines that wait for it, or neither is
	// written.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_day_move.php');

	$moved_lines = pg_preorder_day_save($id, api_products_preorder_read($params), function () use ($set, $app, $id) {

		api_exec("UPDATE products SET " . implode(', ', $set) . ",
				user = '" . (int)$app['owner']['id'] . "',
				timestamp = UNIX_TIMESTAMP()
			WHERE id = '" . $id . "'
			LIMIT 1");

	});

	if ($moved_lines === false) {

		api_fail_server(pg_preorder_day_refused_text());

	}

	if ($moved_lines > 0) {

		api_answer_warnings(array(pg_preorder_day_written()));

	}

	pg_products_on_behalf_untax(array($id));

	// Stock locations: switching tracking off drops the product's rows,
	// switching it on builds the default row from the total. A bundle's
	// tracking is a cache of its components' (includes/fn/bundles.php): the
	// flag sent is worked out from them again first, or a bundle sent false
	// sold without limit until a component's next stock change.
	if (array_key_exists('inventory', $params)) {

		pg_bundle_refresh($id);
		pg_stock_tracking_sync(array($id));

	}

	if (isset($fields['columns']['inventory'])) {

		api_product_tracking_written($id, $fields['stored'], $fields['columns']['inventory'] === '1');

	}

	// The bundle's own choice changed: its cached back order follows.
	if (isset($fields['columns']['bundle_backorder'])) {

		pg_bundle_refresh($id);

	}

	pg_market_prices_save($id, $fields['market_prices']);

	// A row only when the stored price is not the newest one in the history:
	// the same price sent again adds nothing.
	if (array_key_exists('price', $params)) {

		pg_price_history_record($id, 'api');

	}

	if (array_key_exists('images', $params)) {

		api_products_images_wait($id, $image_slots);

	}

	// The list sent is still the whole answer (an empty one takes the product
	// off every group), but a group it stays in keeps its row as it is.
	if ($group_ids !== null) {

		$stored_groups = array();

		foreach (api_rows("SELECT product_group FROM products_groups_xref WHERE product = '" . $id . "'") as $row) {

			$stored_groups[] = (int)$row['product_group'];

		}

		foreach (api_products_group_link_statements($id, $stored_groups, $group_ids) as $statement) {

			api_exec($statement);

		}

		// A variant set it joined gives it the set's form.
		pg_variant_set_form_joined_groups($id, $stored_groups);

	}

	if ($zone_ids !== null) {

		if (!pg_pb_save_zones($id, $zone_ids)) {

			api_fail_server(lang('The shipping zones could not be saved.'));

		}

	}

	if ($attributes !== null) {

		pg_product_options_locked($attributes, function ($held) use ($id) {

			pg_product_options_write($id, $held, 'api_exec');

		});

	}

	if ($barcode !== null) {

		pg_assign_product_barcode($id, $barcode);

	}

	// The contents were checked above. The refresh then brings the bundle's
	// stock and, priced as the sum, its price in line with them.
	if ($bundle !== null) {

		if (($bundle['items'] !== null) && (pg_bundle_items_save($id, $bundle['items']) !== '')) {

			api_fail_server(lang('The bundle contents could not be saved.'));

		}

		pg_bundle_refresh($id);

	}

	// The search pages' tag clouds follow the row and its groups as stored.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
	pg_tag_cloud_follow_products($id);

	api_products_rescore($id);

	pg_bundle_preorder_moved($id, $ships_from_was);

	pg_audit_record('update', 'products', $id, $audit_before);

	// Pre-order switched off or stock put in: the files sold on it open now.
	pg_preorder_files_open($id);

	log_activity(lang(array(
		'string' => 'Product ({var:1}) was changed through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($existing['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	$row = api_row(api_product_select() . " WHERE products.id = '" . $id . "' LIMIT 1");

	// Translate on save: its new texts go to the engine.
	if (function_exists('pg_tr_owner_auto_saved')) {
		pg_tr_owner_auto_saved('product', (int)$id, (int)$app['owner']['id']);
	}

	pg_announce('product.updated', array('id' => $id, 'name' => $row['name']), array('listeners' => false));

	if (function_exists('pg_marketplace_product_changed')) {

		pg_marketplace_product_changed($id);

	}

	// What a location closed to sale held, when tracking was switched off.
	$forgotten = pg_stock_closed_forgotten_text();

	api_ok(api_product_present($row, api_product_extras(array($id)), true)
		+ (($forgotten !== '') ? array('warnings' => array($forgotten)) : array()));

}

// Take a product off sale or put it back from outside a request to the API:
// the sales watch's price error shield (includes/fn/sales_watch.php) runs in
// the general job. The steps after the write are those of
// api_products_update() - the search index, the audit trail, the activity
// log, the product.updated event and the marketplace queue - so every reader
// of a product change sees this one too. Stock is not touched. Never stops
// the caller: a product that is missing, in the Recycle Bin or already in
// that state answers false and writes nothing.
//
// $by names who did it in the activity log.
function api_products_set_enabled($id, $enabled, $by) {

	$id = (int)$id;
	$enabled = $enabled ? 1 : 0;

	$product = db_item("SELECT id, name, enabled, keywords FROM products WHERE (id = '" . $id . "')" . pg_catalog_bin_live_sql('products') . " LIMIT 1");

	if (!is_array($product) || ((int)$product['enabled'] === $enabled)) {

		return false;

	}

	$audit_before = pg_audit_fetch('products', $id);

	if (db_q("UPDATE products SET enabled = ?, timestamp = UNIX_TIMESTAMP() WHERE (id = ?) AND (enabled = ?) LIMIT 1", array((string)$enabled, (string)$id, (string)(1 - $enabled))) === false) {

		return false;

	}

	// Another writer got there first.
	if (mysqli_affected_rows(db::$con) !== 1) {

		return false;

	}

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');
	pg_tag_cloud_follow_products($id);

	pg_audit_record('update', 'products', $id, $audit_before);

	log_activity($enabled
		? lang(array('string' => 'Product ({var:1}) was put on sale by {var:2}.', 'vars' => array($product['name'], $by)))
		: lang(array('string' => 'Product ({var:1}) was taken off sale by {var:2}.', 'vars' => array($product['name'], $by))), 'SYSTEM');

	pg_announce('product.updated', array('id' => $id, 'name' => $product['name']), array('listeners' => false));

	if (function_exists('pg_marketplace_product_changed')) {

		pg_marketplace_product_changed($id);

	}

	return true;

}

// Write a product's own price from outside a request to the API: the
// supplier feed's sync (includes/fn/supplier_feed_sync.php) runs in the
// general job. The steps after the write are those of the batch price route
// (api_products_prices()): the audit trail, the price history under $source,
// the product.updated event and the marketplace queue. The caller flushes the
// price history queue (pg_price_history_flush()). Never stops the caller: a
// product that is missing, in the Recycle Bin, already at the price, or a
// bundle priced as the sum of its products answers false and writes nothing.
function api_products_set_price($id, $price, $source) {

	$id = (int)$id;
	$price = (int)$price;

	if (($price < 0) || ($price > API_PRODUCT_PRICE_MAX)) {

		return false;

	}

	$product = db_item("SELECT id, name, short_description, price, "
		. (pg_bundles_ready() ? "bundle, bundle_pricing" : "0 AS bundle, 'fixed' AS bundle_pricing")
		. " FROM products WHERE (id = '" . $id . "')" . pg_catalog_bin_live_sql('products') . " LIMIT 1");

	if (!is_array($product) || ((int)$product['price'] === $price)
		|| (!empty($product['bundle']) && ($product['bundle_pricing'] === 'sum'))) {

		return false;

	}

	if (db_q("UPDATE products SET price = ?, timestamp = UNIX_TIMESTAMP() WHERE (id = ?) AND (price = ?) LIMIT 1", array((string)$price, (string)$id, (string)$product['price'])) === false) {

		return false;

	}

	// Another writer got there first.
	if (mysqli_affected_rows(db::$con) !== 1) {

		return false;

	}

	pg_audit('update', 'product', $id, array('price' => $product['price']), array('price' => $price), pg_audit_label_of('products', $product));

	pg_price_history_queue($id, $source);

	pg_announce('product.updated', array('id' => $id, 'name' => $product['name']), array('listeners' => false));

	if (function_exists('pg_marketplace_product_changed')) {

		pg_marketplace_product_changed($id);

	}

	return true;

}

// The bundle fields an update sent, checked before anything is written, the
// way the product screen's Bundle card writes them: null when the request
// named none of them. Answers the columns to set and the contents to save
// (null to leave them; switching a bundle off empties them).
//
// A bundle's stock is never written here: it follows its components. Its
// price is not either while it is priced as the sum of them, so a price sent
// to such a bundle is refused rather than overwritten by the next refresh.
function api_products_bundle_read($params, $id) {

	$sent = false;

	foreach (array('bundle', 'bundle_pricing', 'bundle_discount_bp', 'bundle_items') as $name) {

		if (array_key_exists($name, $params)) {

			$sent = true;

		}

	}

	if (!$sent && !array_key_exists('price', $params)) {

		return null;

	}

	if (!pg_bundles_ready()) {

		if ($sent) {

			return api_product_field_refusal('bundle', lang('The database has to be updated first.'), 503, 'service_unavailable');

		}

		return null;

	}

	$stored = db_item("SELECT bundle, bundle_pricing FROM products WHERE id = '" . (int)$id . "' LIMIT 1");

	$was = is_array($stored) && !empty($stored['bundle']);
	$on = array_key_exists('bundle', $params) ? (bool)$params['bundle'] : $was;
	$pricing = array_key_exists('bundle_pricing', $params)
		? (string)$params['bundle_pricing']
		: (is_array($stored) ? (string)$stored['bundle_pricing'] : 'fixed');

	if ($on && ($pricing === 'sum') && array_key_exists('price', $params)) {

		return api_product_field_refusal('price', lang('A bundle priced as the sum of its products takes no price of its own.'));

	}

	if (!$sent) {

		return null;

	}

	if ($on && !$was && pg_bundle_is_component($id)) {

		return api_product_field_refusal('bundle', lang('A product that is part of a bundle cannot be a bundle itself.'), 409, 'product_in_bundle');

	}

	$items = null;

	if (array_key_exists('bundle_items', $params)) {

		$items = api_products_bundle_items_read($params['bundle_items'], $id);

		if (is_string($items)) {

			$messages = array(
				'shape'    => lang('Each bundle item needs a product_id and a quantity.'),
				'quantity' => lang(array('string' => 'A bundle item quantity is a whole number from 1 to {var:1}.', 'vars' => PG_BUNDLE_MAX_QUANTITY)),
				'self'     => lang('A bundle cannot hold itself.'),
				'twice'    => lang('A product is named twice in the bundle.')
			);

			return api_product_field_refusal('bundle_items', $messages[$items]);

		}

		if ($items && !$on) {

			return api_product_field_refusal('bundle_items', lang('Only a bundle has contents. Send bundle true with them.'));

		}

		$problem = pg_bundle_items_problem($id, $items);

		if ($problem !== '') {

			return api_product_field_refusal('bundle_items', lang($problem));

		}

	} elseif ($was && !$on) {

		$items = array();

	}

	$set = array();

	if (array_key_exists('bundle', $params)) {

		$set[] = "bundle = '" . ($on ? '1' : '0') . "'";

	}

	// A product turned into a bundle keeps its Backorder setting as the
	// bundle's own choice; the refresh works the cached backorder out from
	// it (pg_bundle_backorder()), so the default 0 would switch it off.
	if ($on && !$was && pg_bundle_backorder_ready()) {

		$set[] = "bundle_backorder = backorder";

	}

	// Switched off, the bundle's own choice becomes the plain product's
	// Backorder again, as the product screen's tick writes it: the cached
	// backorder its components may have lowered is not the merchant's.
	if ($was && !$on && pg_bundle_backorder_ready()) {

		$set[] = "backorder = bundle_backorder";

	}

	if (array_key_exists('bundle_pricing', $params)) {

		$set[] = "bundle_pricing = '" . (($pricing === 'sum') ? 'sum' : 'fixed') . "'";

	}

	if (array_key_exists('bundle_discount_bp', $params)) {

		$set[] = "bundle_discount_bp = '" . min(10000, max(0, (int)$params['bundle_discount_bp'])) . "'";

	}

	return array('set' => $set, 'items' => $items);

}

// The same for a request: a refusal ends it.
function api_products_bundle_write($params, $id) {

	return api_product_read_or_fail(api_products_bundle_read($params, $id));

}

// The contents a write sent, as rows for pg_bundle_items_save(), or why they
// are refused: 'shape' for an item without a whole product_id and quantity,
// 'quantity' for one outside 1 to PG_BUNDLE_MAX_QUANTITY, 'self' for the
// bundle in its own contents, 'twice' for a product named twice. Refused
// rather than cleaned: pg_bundle_items_normalize() drops such rows and adds
// duplicates up, which is right for a form and silent for an integration.
function api_products_bundle_items_read($raw, $bundle_id) {

	$items = array();
	$seen = array();

	foreach ((array)$raw as $item) {

		if (!is_array($item) || !isset($item['product_id'], $item['quantity'])) {

			return 'shape';

		}

		$product_id = api_products_bundle_whole($item['product_id']);
		$quantity = api_products_bundle_whole($item['quantity']);

		if (($product_id === null) || ($product_id < 1) || ($quantity === null)) {

			return 'shape';

		}

		if (($quantity < 1) || ($quantity > PG_BUNDLE_MAX_QUANTITY)) {

			return 'quantity';

		}

		if ($product_id === (int)$bundle_id) {

			return 'self';

		}

		if (isset($seen[$product_id])) {

			return 'twice';

		}

		$seen[$product_id] = true;

		$items[] = array('product_id' => $product_id, 'quantity' => $quantity);

	}

	return $items;

}

// A whole number from JSON or a numeric string, null for anything else: the
// router does not look inside the objects of a list parameter.
function api_products_bundle_whole($raw) {

	if (is_bool($raw) || !is_scalar($raw) || !is_numeric($raw) || ((string)(int)$raw !== trim((string)$raw))) {

		return null;

	}

	return (int)$raw;

}

// Whether the catalogue has its Recycle Bin columns. They arrive with the
// 2026.4.9 upgrade; before it a deleted product is simply gone and nothing here
// pretends otherwise. Asked once per request.
function api_catalog_bin_columns() {

	return pg_schema_has('products', 'recycled') && pg_schema_has('product_groups', 'recycled');

}

// Whether a product or product group row read with its recycled column (or
// 0 AS recycled before the upgrade) is in the catalogue's Recycle Bin. Pure.
function api_catalog_row_binned($row) {

	return is_array($row) && isset($row['recycled']) && is_scalar($row['recycled']) && ((int)$row['recycled'] === 1);

}

// The catalogue's Recycle Bin, as the file manager decides it: the columns, and
// the bin table that holds the restore records.
function api_catalog_bin_ready() {

	$directory = defined('PG_FUNCTIONS_DIR') ? PG_FUNCTIONS_DIR : dirname(dirname(dirname(__FILE__)));

	require_once($directory . '/view_folder_and_files_f.php');

	return (pg_catalog_recycle_ready() == true);

}

// Taking a product off the shop.
//
// The Recycle Bin is the default, the same move the catalogue's own Delete
// makes: the product is switched off and flagged, what it was is kept so that
// restoring puts it back as it was, and an operator can undo an application's
// mistake. permanent=true deletes it outright with the whole cleanup the
// product screen performs - images, group links, attributes, barcodes, form
// fields, keywords and the stored findings - which cannot be undone.
//
// Either way the product.deleted event goes out, carrying recycled so a
// receiver can tell the two apart: a binned product is no longer listed, and an
// integration that only learned of it through the listing would never hear
// that it went.
function api_products_delete($params) {

	$app = api_current_app();

	$id = (int)$params['id'];

	$permanent = !empty($params['permanent']);

	$product = api_row("SELECT id, name, " . (api_catalog_bin_columns() ? "recycled" : "0 AS recycled") . "
		FROM products WHERE id = '" . $id . "' LIMIT 1");

	if ($product === null) {

		api_fail_not_found(lang('Product'));

	}

	// A component of a bundle stays, in the shop and out of the bin, until
	// it is taken out of the bundle.
	if (pg_bundle_is_component($id)) {

		api_fail(409, 'product_in_bundle', lang('This product is part of a bundle. Take it out of the bundle before deleting it.'));

	}

	// The subscriptions that go on renewing it: said in warnings, in a
	// rehearsal too.
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_off_sale.php');

	$off_sale = pg_product_off_sale_sentence(pg_product_off_sale_facts(array($id)), false);

	api_answer_warnings(($off_sale !== '') ? array($off_sale) : array());

	if (!$permanent) {

		if (!api_catalog_bin_ready()) {

			api_fail(409, 'recycle_bin_unavailable', lang('This site has no catalogue Recycle Bin. Send permanent=true to delete the product outright.'));

		}

		if ((int)$product['recycled'] === 1) {

			api_fail(409, 'already_recycled', lang('This product is already in the Recycle Bin.'));

		}

		api_dry_run_stop('recycled', 'product', array('id' => $id, 'name' => $product['name']));

		$audit_before = pg_audit_fetch('products', $id);

		// The statements every panel screen writes when it bins a product.
		// "AND recycled = '0'" in them keeps a second request that raced this
		// one from writing recycled_enabled from an enabled that is already
		// forced to 0, which would bring the product back out of the bin
		// unpublished.
		foreach (pg_catalog_bin_statements('product', $id, array($id), 0, (int)$app['owner']['id']) as $statement) {

			api_exec($statement);

		}

		pg_audit_record('recycle', 'products', $id, $audit_before);

		log_activity(lang(array(
			'string' => 'Product ({var:1}) was moved to the Recycle Bin through the API by the application {var:2} (key {var:3}).',
			'vars'   => array($product['name'], $app['name'], $app['api_key'])
		)), $app['owner']['username']);

		pg_announce('product.deleted', array('id' => $id, 'name' => $product['name'], 'recycled' => true), array('listeners' => false));

		if (function_exists('pg_marketplace_product_changed')) {

			pg_marketplace_product_changed($id);

		}

		api_ok(array('id' => $id, 'deleted' => false, 'recycled' => true));

	}

	api_dry_run_stop('deleted', 'product', array('id' => $id, 'name' => $product['name']));

	if (!function_exists('pg_pb_delete_product')) {

		$directory = defined('PG_FUNCTIONS_DIR') ? PG_FUNCTIONS_DIR : dirname(dirname(dirname(__FILE__)));

		require_once($directory . '/product_builder.php');

	}

	// The product screen's own deletion. It queues product.deleted itself,
	// because every path that removes a product ends on that function.
	pg_pb_delete_product($id);

	api_exec("DELETE FROM recycle_bin WHERE (item_type = 'product') AND (item_id = '" . $id . "')");

	log_activity(lang(array(
		'string' => 'Product ({var:1}) was deleted through the API by the application {var:2} (key {var:3}).',
		'vars'   => array($product['name'], $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok(array('id' => $id, 'deleted' => true, 'recycled' => false));

}

// The largest price a product takes, in minor units: products.price is a
// signed INT. The single-product routes declare the same bound
// (products.create and products.update in includes/api/schema.php), where the
// router enforces it; a batch item is not a route parameter and is read by
// api_price_batch_price() instead. Past it the session's non-strict mode cut
// the value to the column's top in silence: 3000000000 was answered "ok" and
// stored as 2147483647.
if (!defined('API_PRODUCT_PRICE_MAX')) {
	define('API_PRODUCT_PRICE_MAX', 2147483647);
}

// A batch item's price: whole minor units, as a JSON number or a numeric
// string. Returns the int, null when it is not a whole number, false when it
// is one below 0 or above API_PRODUCT_PRICE_MAX.
function api_price_batch_price($raw) {

	// A decimal is refused rather than rounded: rounding somebody's price
	// quietly is worse than telling them the format is wrong, and this is the
	// endpoint where it would happen a hundred times before anyone noticed.
	if (($raw === null) || !is_numeric($raw) || ((string)(int)$raw !== (string)$raw)) {

		return null;

	}

	$price = (int)$raw;

	if (($price < 0) || ($price > API_PRODUCT_PRICE_MAX)) {

		return false;

	}

	return $price;

}

// Prices in a batch.
//
// The twin of the stock endpoint, and it exists for the same reason: a
// marketplace that repriced a hundred products overnight should not have to
// make a hundred calls, and the shop whose price list is driven from outside
// cannot afford the round trips either. The batch answers 200 with one outcome
// per item - a product that has been deleted since the other side last synced
// is data, not a transport failure - and the caller reads `applied` to know how
// many landed.
//
// Only the price. Everything else about a product is written through
// POST /products/{id}, one product at a time, because the rest of the record is
// not something a machine changes a hundred at a time without looking.
function api_products_prices($params) {

	require_once(dirname(__FILE__) . '/inventory.php');

	$app = api_current_app();

	// A dry run is worth more here than anywhere else in this API: two hundred
	// prices arrive in one call, and the answer says which of them would have
	// been refused before a single one is written.
	$dry = api_dry_run_requested();

	$items = $params['items'];

	$results = array();

	$applied = 0;

	foreach ($items as $index => $item) {

		if (!is_array($item)) {

			$results[] = array('index' => $index, 'status' => 'invalid', 'message' => lang('Each item must be an object.'));

			continue;

		}

		// Which product, read as the batch stock endpoint reads it.
		$target = api_inventory_item_target($item);

		if ($target['error'] !== '') {

			$results[] = array('index' => $index, 'status' => 'invalid', 'message' => api_inventory_item_target_message($target['error']));

			continue;

		}

		$id = $target['id'];

		$barcode = $target['barcode'];

		$price = api_price_batch_price(isset($item['price']) ? $item['price'] : null);

		if ($price === null) {

			$results[] = array('index' => $index) + api_inventory_item_codes($id, $barcode) + array('status' => 'invalid',
				'message' => lang('price must be a whole number of minor units.'));

			continue;

		}

		if ($price === false) {

			// The single-product routes answer a price past the top with the
			// router's own sentence; a batch item says the same.
			$results[] = array('index' => $index) + api_inventory_item_codes($id, $barcode) + array('status' => 'invalid',
				'message' => ((int)$item['price'] < 0)
					? lang('price cannot be negative.')
					: lang(array('string' => '{var:1} is above the largest accepted value.', 'vars' => 'price')));

			continue;

		}

		if (($id <= 0) && ($barcode !== '')) {

			$id = (int)api_value("SELECT product_id FROM product_barcodes
				WHERE barcode = '" . escape($barcode) . "' LIMIT 1");

		}

		$product = ($id > 0)
			? api_row("SELECT id, name, short_description, price,
					" . (pg_bundles_ready() ? "bundle, bundle_pricing" : "0 AS bundle, 'fixed' AS bundle_pricing") . "
				FROM products WHERE id = '" . $id . "' LIMIT 1")
			: null;

		if ($product === null) {

			$results[] = array('index' => $index) + api_inventory_item_codes($id, $barcode) + array('status' => 'not_found', 'message' => lang('Product not found.'));

			continue;

		}

		// A bundle priced as the sum of its products follows them: a price
		// written here would be overwritten by the next refresh.
		if (!empty($product['bundle']) && ($product['bundle_pricing'] === 'sum')) {

			$results[] = array('index' => $index) + api_inventory_item_codes($product['id'], $barcode) + array('status' => 'bundle',
				'message' => lang('A bundle priced as the sum of its products takes no price of its own.'));

			continue;

		}

		if (((int)$product['price'] !== $price) && (!$dry)) {

			api_exec("UPDATE products SET price = '" . $price . "', timestamp = '" . time() . "'
				WHERE id = '" . (int)$product['id'] . "' LIMIT 1");

			pg_audit('update', 'product', (int)$product['id'], array('price' => $product['price']), array('price' => $price), pg_audit_label_of('products', $product));

			pg_price_history_queue((int)$product['id'], 'api');

			pg_announce('product.updated', array('id' => (int)$product['id'], 'name' => $product['name']), array('listeners' => false));

			// The same fact, going the other way: a shop whose prices are driven
			// by one marketplace has to have the others told.
			if (function_exists('pg_marketplace_product_changed')) {

				pg_marketplace_product_changed((int)$product['id']);

			}

		}

		$applied++;

		$results[] = array('index' => $index) + api_inventory_item_codes($product['id'], $barcode) + array(
			'status'   => 'ok',
			'price'    => api_money($price),
			'previous' => api_money($product['price'])
		);

	}

	// Every item has been resolved and judged by now, and nothing has been
	// written. The per-item list goes out with the answer, so a caller learns
	// which rows are wrong without having changed the shop to find out.
	api_dry_run_stop('updated', 'prices', array(
		'applied' => $applied,
		'total'   => count($items),
		'items'   => $results
	));

	pg_price_history_flush();

	log_activity(lang(array(
		'string' => 'Prices for {var:1} of {var:2} products were changed through the API by the application {var:3} (key {var:4}).',
		'vars'   => array($applied, count($items), $app['name'], $app['api_key'])
	)), $app['owner']['username']);

	api_ok(array(
		'applied' => $applied,
		'total'   => count($items),
		'items'   => $results
	));

}

// What the batch price endpoint answers with.
function api_price_batch_schema() {

	return array(
		'applied' => 'integer',
		'total'   => 'integer',
		'items'   => array(array(
			'index'    => 'integer',
			'id'       => 'integer',
			'sku'      => 'string',
			'barcode'  => 'string',
			'status'   => 'string',
			'message'  => 'string',
			'price'    => 'integer',
			'previous' => 'integer'
		))
	);

}

// One row of a product's price history: the price the product's own price
// became at a moment, in the base currency of that moment, and which kind of
// writer changed it (pg_price_history_sources()). The first row of a product
// is 'initial', the price it had when the history began; its changed_at is
// the moment the history began, not the moment that price was set.
function api_price_history_entry_present($row) {

	return array(
		'id'              => (int)$row['id'],
		// 'web' for the shop's own price; a price kept per sales channel is
		// 'pos', 'marketplace:<account id>' or 'market:<market id>'.
		'channel'         => (string)$row['channel'],
		'price'           => api_money($row['price']),
		'currency'        => (string)$row['currency'],
		'source'          => (string)$row['source'],
		'changed_at'      => api_time($row['changed_at']),
		'changed_at_unix' => (int)$row['changed_at']
	);

}

// GET /products/{id}/price-history
//
// Every change of the product's own price, oldest first, so a client that
// walks the pages builds the same line the "lowest price of the last 30 days"
// is read from. Cursor paged like the catalogue listing: a product that is
// repriced by a feed every day has hundreds of rows in a year, and an offset
// over a table that is written to between two pages skips rows.
//
// A product in the Recycle Bin keeps its id and its prices, so it answers
// here as it does on GET /products/{id}. A site upgraded without the history
// table answers an empty list rather than an error: the product exists, it
// simply has no history yet.
//
// Offer rows (source 'offer') are the price the open offers gave a visitor
// with no offer code, no account and an empty cart, written by the general job
// within the hour an offer began, ended or changed
// (pg_price_history_offer_pass_run()); the other rows are products.price as
// its writers set it. The newest row at or before a moment is what such a
// visitor paid then.
function api_products_price_history($params) {

	$id = (int)$params['id'];

	$product = api_row("SELECT id FROM products WHERE id = '" . $id . "' LIMIT 1");

	if ($product === null) {

		api_fail_not_found(lang('Product'));

	}

	$channel = isset($params['channel']) ? trim((string)$params['channel']) : '';

	// The channel is written into the statement as it is, so only a name of
	// the known shape passes (pg_price_history_channel()); anything else is a
	// client mistake and says so rather than matching nothing quietly.
	if (($channel !== '') && (pg_price_history_channel($channel) === null)) {

		api_fail_validation(lang('channel must be web, pos, marketplace:<code> or market:<market id>.'), 'channel');

	}

	// sort=newest walks the same change time and id the other way (list_order.php).
	$descending = api_list_descending($params);

	$cursor = api_list_cursor($params, $descending);

	$since = isset($params['since']) ? (int)$params['since'] : 0;

	$limit = isset($params['limit']) ? (int)$params['limit'] : 50;

	$rows = array();

	if (pg_price_history_ready()) {

		// One row more than asked for; whether it exists says whether there
		// is another page, without a second query.
		$rows = api_rows(pg_price_history_list_sql($id, $channel, $since, $cursor, $limit + 1, $descending));

	}

	$has_more = (count($rows) > $limit);

	if ($has_more) {

		array_pop($rows);

	}

	$next_cursor = null;

	if ($has_more && !empty($rows)) {

		$last = $rows[count($rows) - 1];

		$next_cursor = api_list_cursor_encode((int)$last['changed_at'], (int)$last['id'], $descending);

	}

	$out = array();

	foreach ($rows as $row) {

		$out[] = api_price_history_entry_present($row);

	}

	api_ok_list($out, $limit, $next_cursor);

}

// A product's reviews: what the product's review thread on the site shows,
// newest first, as GET /comments lists them, without its questions. Only the
// product's own (item_type product), as its rating counts them; a group of
// options keeps its own under its id.
function api_products_reviews($params) {

	require_once(dirname(__FILE__) . '/comments.php');

	$id = (int)$params['id'];

	if (api_row("SELECT id FROM products WHERE id = '" . $id . "' LIMIT 1") === null) {

		api_fail_not_found(lang('Product'));

	}

	api_comments_list(api_products_reviews_list_params($id, $params));

}

// The GET /comments filters of a product's reviews. verified absent or true:
// reviews from verified purchases that still stand
// (pg_review_purchase_stands_sql()), the set the site's thread shows and the
// rating counts; a review whose order was cancelled or whose item was
// refunded in whole never comes back here (GET /comments keeps it for
// auditing). verified false: the published comments that are no review
// (staff, older ones). Pure.
function api_products_reviews_list_params($id, $params) {

	$list = array(
		'item_type' => 'product',
		'item_id'   => (int)$id,
		'status'    => 'published',
		// Its questions and their answers are no reviews
		// (includes/fn/product_questions.php).
		'kind'      => 'comment',
		'verified'  => isset($params['verified']) ? (bool)$params['verified'] : true,
		'limit'     => isset($params['limit']) ? (int)$params['limit'] : 50
	);

	if (isset($params['cursor'])) {

		$list['cursor'] = $params['cursor'];

	}

	return $list;

}

// What api_price_history_entry_present() returns, declared for the OpenAPI
// document.
function api_price_history_entry_schema() {

	return array(
		'id'              => 'integer',
		'channel'         => 'string',
		'price'           => 'integer',
		'currency'        => 'string',
		'source'          => 'string',
		'changed_at'      => 'datetime?',
		'changed_at_unix' => 'integer'
	);

}

// May this owner read a product's marketplace mappings? The marketplace screen
// (marketplace_settings.php) is the manager role's, and products:read alone
// also reaches a user (role 3) with commerce rights, so the API asks the same
// role the screen does rather than opening the mappings wider than the panel.
function api_product_marketplaces_allowed($owner) {

	return is_array($owner) && isset($owner['role']) && ((string)$owner['role'] !== '') && ((int)$owner['role'] < 3);

}

// One mapping of a product to a marketplace account, as GET
// /products/{id}/marketplaces answers it. remote_code is the marketplace's key
// for the product (the seller code on n11, the barcode on Trendyol); remote_id
// is the id the marketplace gave the listing, null until it did. last_error is
// the last refusal or note on the mapping, null when there is none.
function api_product_marketplace_present($row) {

	return array(
		'account_id'     => (int)$row['account_id'],
		'account_name'   => (string)$row['account_name'],
		'provider'       => (string)$row['provider'],
		'account_status' => (string)$row['account_status'],
		'remote_code'    => (string)$row['remote_code'],
		'remote_id'      => ((string)$row['remote_id'] !== '') ? (string)$row['remote_id'] : null,
		'status'         => (string)$row['status'],
		'last_error'     => ((string)$row['last_error'] !== '') ? (string)$row['last_error'] : null,
		'last_pushed_at' => api_time($row['last_pushed']),
		'created_at'     => api_time($row['created_timestamp'])
	);

}

// GET /products/{id}/marketplaces
//
// One page: a product is matched to a handful of accounts at most. Only the
// account's id, name, provider and status are read from marketplace_accounts;
// its credentials blob is never selected.
function api_products_marketplaces($params) {

	$app = api_current_app();

	if (!api_product_marketplaces_allowed($app['owner'])) {

		api_fail(403, 'forbidden', lang('Marketplace connections are managed from the manager role up.'));

	}

	$id = (int)$params['id'];

	$product = api_row("SELECT id FROM products WHERE id = '" . $id . "' LIMIT 1");

	if ($product === null) {

		api_fail_not_found(lang('Product'));

	}

	$out = array();

	foreach (api_rows("SELECT
			marketplace_product_map.account_id,
			marketplace_product_map.remote_code,
			marketplace_product_map.remote_id,
			marketplace_product_map.status,
			marketplace_product_map.last_pushed,
			marketplace_product_map.last_error,
			marketplace_product_map.created_timestamp,
			marketplace_accounts.name AS account_name,
			marketplace_accounts.provider,
			marketplace_accounts.status AS account_status
		FROM marketplace_product_map
		JOIN marketplace_accounts ON marketplace_accounts.id = marketplace_product_map.account_id
		WHERE marketplace_product_map.product_id = '" . $id . "'
		ORDER BY marketplace_product_map.account_id ASC") as $row) {

		$out[] = api_product_marketplace_present($row);

	}

	api_ok_list($out, max(1, count($out)), null);

}

// What api_product_marketplace_present() returns, declared for the OpenAPI
// document.
function api_product_marketplace_schema() {

	return array(
		'account_id'     => 'integer',
		'account_name'   => 'string',
		'provider'       => 'string',
		'account_status' => 'string',
		'remote_code'    => 'string',
		'remote_id'      => 'string?',
		'status'         => 'string',
		'last_error'     => 'string?',
		'last_pushed_at' => 'datetime?',
		'created_at'     => 'datetime?'
	);

}

// What api_product_present() returns, declared for the OpenAPI document.
//
// Beside the presenter on purpose: a field added above without a line here is
// a field no generated client can see, and tools/check_api_schema.php compares
// the two lists so that stays a build error rather than a support question.
function api_product_schema() {

	return array(
		'id'                => 'integer',
		'sku'               => 'string',
		// A DEFAULT NULL column that every create path writes, so not nullable
		// (api_openapi_type_spec() says when a field is).
		'name'              => 'string',
		'barcode'           => 'string?',
		'enabled'           => 'boolean',
		'price'             => 'integer',
		'prices_include_tax' => 'boolean',
		// NULL for none: a product made by any path starts without one.
		'compare_at_price'  => 'integer?',
		'content_amount'    => 'number?',
		'content_unit'      => 'string?',
		'unit_price'        => 'integer?',
		'title'             => 'string',
		// A nullable column: an import whose sheet has no such column leaves it unset.
		'short_description' => 'string?',
		'brand'             => 'string',
		'gtin'              => 'string',
		'mpn'               => 'string',
		'images'            => 'string[]',
		'image_details'     => array(array(
			'url'      => 'string',
			// '' while none was written.
			'alt'      => 'string',
			'position' => 'integer'
		)),
		'images_pending'    => array(array(
			'url'    => 'string',
			// waiting or failed.
			'state'  => 'string',
			'reason' => 'string'
		)),
		'attributes'        => array(array(
			'attribute_id' => 'integer',
			'name'         => 'string',
			'label'        => 'string',
			'option_id'    => 'integer',
			'option'       => 'string',
			// The product's picture that shows an option of a view.
			'image'        => 'string?'
		)),
		'group_ids'         => 'integer[]',
		'zone_ids'          => 'integer[]',
		'taxable'           => 'boolean',
		'tax_rate'          => 'number?',
		'shippable'         => 'boolean',
		'free_shipping'     => 'boolean',
		'gives_tickets'     => 'boolean',
		'weight'            => 'number?',
		'weight_unit'       => 'string',
		'length'            => 'number?',
		'width'             => 'number?',
		'height'            => 'number?',
		'dimension_unit'    => 'string',
		// '' in the column (the shop default) answers null.
		'hs_code'           => 'string?',
		'origin_country'    => 'string?',
		'preorder_date'     => 'date?',
		'preorder_limit'    => 'integer?',
		'inventory'         => array(
			'tracked'      => 'boolean',
			'quantity'     => 'integer',
			'web_order_quantity' => 'integer',
			'out_of_stock' => 'boolean'
		),
		'bundle'            => 'ProductBundle?',
		'rating'            => array(
			'average' => 'number?',
			'count'   => 'integer'
		),
		'recycled'        => 'boolean',
		'updated_at'      => 'datetime?',
		'updated_at_unix' => 'integer',
		'seo'             => 'Seo'
	) + api_product_fields_schema();

}

// What POST and PATCH /products/{id} answer with: the product, and what the
// write has to say beside it (api_answer_warnings()).
function api_product_updated_schema() {

	return api_product_schema() + array('warnings' => 'string[]');

}

// What GET /products/{id} answers with: the product, and the long texts of
// api_product_texts_present() where include_texts asked for them.
function api_product_with_texts_schema() {

	return api_product_schema() + array(
		'text_lengths'     => array(
			'full_description' => 'integer',
			'details'          => 'integer',
			'meta_description' => 'integer',
			'keywords'         => 'integer'
		),
		'full_description' => 'string',
		'details'          => 'string',
		'meta_description' => 'string',
		'keywords'         => 'string'
	);

}

// What api_product_bundle() returns, declared for the OpenAPI document.
function api_product_bundle_schema() {

	return array(
		'pricing'     => 'string',
		'discount_bp' => 'integer',
		'items'       => array(array(
			'product_id' => 'integer',
			'quantity'   => 'integer'
		))
	);

}
