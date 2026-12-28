<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Opening a listing on a marketplace.
//
// Sending stock and price needs a code and nothing else. Opening the listing in
// the first place needs the marketplace's own taxonomy - which of their
// categories the article belongs to, and then whatever that category demands -
// and none of it exists in this shop's catalogue, because it is theirs.
//
// The unit is the article, not the product. A product group here is the shirt;
// its products are the sizes. The category and the mandatory attributes belong
// to the shirt, so they are mapped once per group and every variant inherits
// them; only the attribute marked as a variant differs between the rows, and
// that comes from the product's own attributes.
//
// A product that belongs to no article is not listed from here yet: a category
// would have to be chosen per product rather than per article, which is a
// different screen.

if (!defined('PG_INIT_LOADED')) {

	exit;

}

require_once(dirname(__FILE__) . '/connectors/base.php');

/* ------------------------------------------------------------- the taxonomy */

// Fetch and store the marketplace's category tree.
//
// Cached against the provider rather than the account: two shops on the same
// marketplace see the same categories, and this is a large download. A
// marketplace with a tree a site caches under its connector's key
// (mp_category_key()). Rows are
// replaced rather than added to, so a category they retired stops being
// offered.
function mp_categories_refresh($account) {

	$provider = (string) $account['provider'];

	if (!mp_can($provider, 'category_tree')) {

		return mp_error(lang(array('string' => '{var:1} cannot do this.', 'vars' => array(mp_provider_name($provider)))));

	}

	$result = mp_call($provider, 'category_tree', array($account));

	if (!$result['ok']) {

		return $result;

	}

	$rows = (array) $result['data']['categories'];

	$key = mp_category_key($account);

	$now = time();

	foreach ($rows as $row) {

		// One statement per category, which is thousands of them - but this
		// runs when an operator presses a button, once every few months, and a
		// bulk INSERT of that size is a single statement that either lands or
		// does not. A later refresh running beside this one keeps its stamp, or
		// it would delete the category as gone from their tree.
		db("INSERT INTO marketplace_categories
			(provider, remote_id, parent_id, name, path, is_leaf, updated_timestamp)
			VALUES (
				'" . e($key) . "',
				'" . e(mb_substr((string)$row['remote_id'], 0, 64)) . "',
				'" . e(mb_substr((string)$row['parent_id'], 0, 64)) . "',
				'" . e(mb_substr((string)$row['name'], 0, 255)) . "',
				'" . e(mb_substr((string)$row['path'], 0, 500)) . "',
				'" . ((int)$row['is_leaf'] ? '1' : '0') . "',
				'" . e($now) . "')
			ON DUPLICATE KEY UPDATE
				parent_id = VALUES(parent_id),
				name      = VALUES(name),
				path      = VALUES(path),
				is_leaf   = VALUES(is_leaf),
				updated_timestamp = GREATEST(updated_timestamp, VALUES(updated_timestamp))");

	}

	// Anything not seen in this pass is gone from their tree.
	db("DELETE FROM marketplace_categories
		WHERE (provider = '" . e($key) . "') AND (updated_timestamp < '" . e($now) . "')");

	db("UPDATE marketplace_accounts SET categories_fetched = UNIX_TIMESTAMP()
		WHERE id = '" . e((int)$account['id']) . "'");

	return mp_ok(array('count' => count($rows)));

}

// What a category demands, from the cache or from them.
//
// Fetched on demand and only for a category somebody picked. Asking for every
// category's attributes would be tens of thousands of calls against a limit
// counted per minute, to answer a question nobody asked.
//
// A successful read, forced or not, records its time on the category
// (marketplace_categories.attributes_read_timestamp), even when the list comes
// back empty: a category that asks for nothing is then known as read and is
// not asked again. A failed read records nothing.
function mp_category_attributes($account, $category_id, $force = false) {

	$provider = (string) $account['provider'];

	$key = mp_category_key($account);

	$category_id = (string) $category_id;

	if (!$force) {

		$cached = (array) db_items("SELECT * FROM marketplace_category_attributes
			WHERE (provider = '" . e($key) . "') AND (category_id = '" . e($category_id) . "')
			ORDER BY sort_order ASC, id ASC");

		if (mp_category_attributes_cached($cached, mp_category_attributes_read_at($key, $category_id))) {

			return mp_ok(array('attributes' => mp_category_attributes_decode($cached)));

		}

	}

	if (!mp_can($provider, 'category_attributes')) {

		return mp_ok(array('attributes' => array()));

	}

	$result = mp_call($provider, 'category_attributes', array($account, $category_id));

	if (!$result['ok']) {

		return $result;

	}

	$rows = (array) $result['data']['attributes'];

	$now = time();

	foreach ($rows as $row) {

		db("INSERT INTO marketplace_category_attributes
			(provider, category_id, attribute_id, name, mandatory, is_variant,
			 custom_allowed, sort_order, values_json, updated_timestamp)
			VALUES (
				'" . e($key) . "',
				'" . e($category_id) . "',
				'" . e(mb_substr((string)$row['attribute_id'], 0, 64)) . "',
				'" . e(mb_substr((string)$row['name'], 0, 255)) . "',
				'" . ((int)$row['mandatory'] ? '1' : '0') . "',
				'" . ((int)$row['is_variant'] ? '1' : '0') . "',
				'" . ((int)$row['custom_allowed'] ? '1' : '0') . "',
				'" . e((int)$row['sort_order']) . "',
				'" . e(json_encode($row['values'])) . "',
				'" . e($now) . "')
			ON DUPLICATE KEY UPDATE
				name = VALUES(name), mandatory = VALUES(mandatory),
				is_variant = VALUES(is_variant), custom_allowed = VALUES(custom_allowed),
				sort_order = VALUES(sort_order), values_json = VALUES(values_json),
				updated_timestamp = VALUES(updated_timestamp)");

	}

	mp_category_attributes_mark_read($key, $category_id, $now);

	$stored = (array) db_items("SELECT * FROM marketplace_category_attributes
		WHERE (provider = '" . e($key) . "') AND (category_id = '" . e($category_id) . "')
		ORDER BY sort_order ASC, id ASC");

	return mp_ok(array('attributes' => mp_category_attributes_decode($stored)));

}

// Whether the cache answers for a category: it has attribute rows, or its
// list was read ($read_at, a unix time; 0 is never read) and came back empty.
function mp_category_attributes_cached($rows, $read_at) {

	return ((bool) $rows) || ((int) $read_at > 0);

}

// When a category's attributes were last read; 0 when never, or before the
// upgrade adds the column. $key is the cache's key (mp_category_key()).
function mp_category_attributes_read_at($key, $category_id) {

	if (!pg_schema_has('marketplace_categories', 'attributes_read_timestamp')) {

		return 0;

	}

	return (int) db_value("SELECT attributes_read_timestamp FROM marketplace_categories
		WHERE (provider = '" . e((string) $key) . "') AND (remote_id = '" . e((string) $category_id) . "')");

}

// Record that a category's attributes were read at $now. The time belongs to
// the category, not to an article: an article moved to another category
// takes that category's time, and a category-tree refresh keeps it, as it
// keeps the cached attribute rows. A category the tree no longer has is
// deleted with its time.
function mp_category_attributes_mark_read($key, $category_id, $now) {

	if (!pg_schema_has('marketplace_categories', 'attributes_read_timestamp')) {

		return;

	}

	db("UPDATE marketplace_categories SET attributes_read_timestamp = '" . e((int) $now) . "'
		WHERE (provider = '" . e((string) $key) . "') AND (remote_id = '" . e((string) $category_id) . "')");

}

function mp_category_attributes_decode($rows) {

	foreach ($rows as $index => $row) {

		$values = json_decode((string)$row['values_json'], true);

		$rows[$index]['values'] = is_array($values) ? $values : array();

	}

	return $rows;

}

/* --------------------------------------------------------------- the article */

// The articles this shop could list.
//
// A product group is two different things in this catalogue and only one of
// them is an article. A group that carries attributes is the article - the
// chair, whose products are its colours. A group that carries none is a shelf
// in the shop's navigation, and the products under it have nothing to do with
// each other; offering one of those as something to list produced an "article"
// of twenty-five unrelated products, all of which would have gone to the
// marketplace as options of one listing.
//
// So the attribute cross-reference is what decides, the same test the API's
// product-groups endpoint calls variants_only.
//
// $group_ids narrows the answer to those groups (a card drawn again after a
// step). The picture is the group's own, else its first product's that has
// one; GROUP_CONCAT leaves the NULLs out and a cut at its length limit only
// loses names after the first.
//
// $category_key is the key the account's categories are cached under
// (mp_category_key()); without it, the account's provider.
function mp_listing_articles($account_id, $limit = 300, $group_ids = null, $category_key = null) {

	$account_id = (int) $account_id;

	$category_where = ($category_key !== null)
		? "'" . e((string) $category_key) . "'"
		: "(SELECT provider FROM marketplace_accounts WHERE id = '" . e($account_id) . "')";

	$only = '';

	if ($group_ids !== null) {

		$group_ids = array_map('intval', (array) $group_ids);

		$only = " AND product_groups.id IN ('" . implode("','", $group_ids ?: array(0)) . "')";

	}

	$groups = (array) db_items("SELECT product_groups.id, product_groups.name, product_groups.title,
			product_groups.image_name AS group_image,
			SUBSTRING_INDEX(GROUP_CONCAT(NULLIF(products.image_name, '') ORDER BY products.id SEPARATOR '\\n'), '\\n', 1) AS product_image,
			COUNT(products_groups_xref.product) AS variants,
			marketplace_category_map.remote_category_id, marketplace_category_map.attributes_json,
			marketplace_category_map.last_error,
			marketplace_categories.path AS category_path
		FROM product_groups
		INNER JOIN products_groups_xref ON products_groups_xref.product_group = product_groups.id
		INNER JOIN products ON products.id = products_groups_xref.product
		LEFT JOIN marketplace_category_map
			ON  (marketplace_category_map.group_id = product_groups.id)
			AND (marketplace_category_map.account_id = '" . e($account_id) . "')
		LEFT JOIN marketplace_categories
			ON  (marketplace_categories.remote_id = marketplace_category_map.remote_category_id)
			AND (marketplace_categories.provider = " . $category_where . ")
		WHERE product_groups.id IN (SELECT product_group_id FROM product_groups_attributes_xref)" . $only
			. pg_catalog_bin_live_sql('products') . "
		GROUP BY product_groups.id
		ORDER BY product_groups.name ASC
		LIMIT " . (int)$limit);

	return $groups;

}

// One article's rows, ready for the connector.
//
// Answers array('ok', 'items', 'error'), and 'retry' when the refusal is a
// momentary failure worth trying again. Refuses rather than sending something
// the marketplace will reject per SKU hours later: a missing category, a
// category whose attributes could not be read, a mandatory attribute nobody
// filled in, or a product with no picture are all things this shop can see
// before the call is made.
//
// A product in the catalogue's Recycle Bin keeps its products_groups_xref rows
// so that restoring it puts it back where it was, but the shop no longer sells
// it. It is left out here, from the queue and from the article's variant
// count: sent, it would open a sold-out variant (binning switches it off) that
// stays on the marketplace after the bin is emptied.
function mp_listing_items($account, $group_id) {

	$account_id = (int) $account['id'];

	$group_id = (int) $group_id;

	$map = db_item("SELECT * FROM marketplace_category_map
		WHERE (account_id = '" . e($account_id) . "') AND (group_id = '" . e($group_id) . "')");

	if (!$map || $map['remote_category_id'] === '') {

		return array('ok' => false, 'items' => array(),
			'error' => lang('This article has no marketplace category yet.'));

	}

	$group = db_item("SELECT id, name, title, short_description, full_description
		FROM product_groups WHERE id = '" . e($group_id) . "'");

	if (!$group) {

		return array('ok' => false, 'items' => array(), 'error' => lang('That article no longer exists.'));

	}

	$chosen = json_decode((string)$map['attributes_json'], true);

	$chosen = is_array($chosen) ? $chosen : array();

	$definitions = mp_listing_definitions(mp_category_attributes($account, $map['remote_category_id']));

	if (!$definitions['ok']) {

		return array('ok' => false, 'items' => array(), 'error' => $definitions['error'],
			'retry' => $definitions['retry']);

	}

	$definitions = $definitions['definitions'];

	// Everything the category insists on, that is not something the variants
	// themselves answer, has to have been filled in on the mapping screen.
	foreach ($definitions as $definition) {

		if (empty($definition['mandatory']) || !empty($definition['is_variant'])) {

			continue;

		}

		$id = (string) $definition['attribute_id'];

		if (!isset($chosen[$id]) || trim((string)$chosen[$id]) === '') {

			return array('ok' => false, 'items' => array(), 'error' => lang(array(
				'string' => 'The marketplace requires {var:1} for this category, and it has not been filled in.',
				'vars'   => array((string)$definition['name'])
			)));

		}

	}

	$products = (array) db_items("SELECT products.id, products.name, products.title,
			products.short_description, products.full_description, products.price,
			products.inventory, products.inventory_quantity, products.out_of_stock,
			products.enabled, products.taxable, products.tax_rate, products.image_name, products.brand,
			products.weight" . pg_shop_tax_class_sql('products.') . "
		FROM products
		INNER JOIN products_groups_xref ON products_groups_xref.product = products.id
		WHERE products_groups_xref.product_group = '" . e($group_id) . "'"
			. pg_catalog_bin_live_sql('products') . "
		ORDER BY products.id ASC");

	if (!$products) {

		return array('ok' => false, 'items' => array(), 'error' => lang('This article has no products.'));

	}

	$items = array();

	foreach ($products as $product) {

		$images = mp_listing_images((int)$product['id'], $product['image_name']);

		if (!$images && (stripos(trim((string)$product['image_name']), 'http://') === 0)) {

			return array('ok' => false, 'items' => array(), 'error' => lang(array(
				'string' => 'The picture of {var:1} is on another site at an http address, and marketplaces fetch pictures over https alone. Add the picture to Files and choose it for the product.',
				'vars'   => array((string)$product['name'])
			)));

		}

		if (!$images) {

			return array('ok' => false, 'items' => array(), 'error' => lang(array(
				'string' => '{var:1} has no picture. The marketplace will not list a product without one.',
				'vars'   => array((string)$product['name'])
			)));

		}

		$attributes = mp_listing_attributes($definitions, $chosen, (int)$product['id']);

		if ($attributes === null) {

			return array('ok' => false, 'items' => array(), 'error' => lang(array(
				'string' => '{var:1} does not carry the option this category uses to tell the variants apart.',
				'vars'   => array((string)$product['name'])
			)));

		}

		// A listing needs a quantity, and a product that does not track stock
		// has none. Sending zero would open the listing already sold out and it
		// would stay that way, because nothing here would ever send another
		// number; inventing one would be putting a figure the shop never
		// counted in front of a buyer. So it is refused, and the operator is
		// told the one thing that fixes it.
		if (empty($product['inventory'])) {

			return array('ok' => false, 'items' => array(), 'error' => lang(array(
				'string' => '{var:1} does not track stock. A marketplace listing needs a quantity - turn stock tracking on for it first.',
				'vars'   => array((string)$product['name'])
			)));

		}

		// With several stock locations, what one order from there can take.
		$quantity = pg_stock_web_row_quantity($product, 'channel');

		if (empty($product['enabled']) || !empty($product['out_of_stock'])) {

			$quantity = 0;

		}

		$description = ($product['full_description'] !== '')
			? $product['full_description']
			: (($group['full_description'] !== '') ? $group['full_description'] : (string)$product['short_description']);

		// The key the marketplace will know this product by, which is also what
		// the mapping row stores and every later stock line and verdict is
		// matched on. A marketplace keyed on barcodes gets one, or the article
		// is refused: a listing without one cannot be opened there, and a
		// barcode made up here would be a number the shop never printed.
		$code = (string)$product['name'];

		$barcode = '';

		if (mp_provider_keys_by_barcode((string)$account['provider'])) {

			$barcode = mp_listing_barcode($account_id, (int)$product['id']);

			if ($barcode === '') {

				return array('ok' => false, 'items' => array(), 'error' => lang(array(
					'string' => '{var:1} has no barcode. {var:2} lists products by barcode; give it one first.',
					'vars'   => array((string)$product['name'], mp_provider_name((string)$account['provider']))
				)));

			}

			$code = $barcode;

		} else {

			// Sent as the product identifier where the marketplace asks for
			// one (eBay's EAN or UPC); none is no refusal there.
			$barcode = mp_product_first_barcode((int)$product['id']);

		}

		$items[] = array(
			'product_id'  => (int)$product['id'],
			'code'        => $code,
			'stock_code'  => (string)$product['name'],
			'barcode'     => $barcode,
			'brand'       => trim((string)$product['brand']),
			'group_code'  => (string)$group['name'],
			'group_title' => (string)$group['title'],
			'title'       => ($product['title'] !== '') ? (string)$product['title'] : (string)$group['title'],
			'description' => (string)$description,
			'category_id' => (string)$map['remote_category_id'],
			// What the checkout charges, tax included, the same figure the
			// stock and price queue sends (mp_product_price()).
			'price_major' => mp_price_major(mp_product_price($product)),
			'quantity'    => $quantity,
			'taxable'     => !empty($product['taxable']),
			'tax_rate'    => ($product['tax_rate'] === null) ? null : (float)$product['tax_rate'],
			'tax_class'   => (string)($product['tax_class'] ?? 'standard'),
			// The rate inside price_major, which the drivers declare.
			'vat_rate'    => mp_product_vat_rate($product),
			'images'      => $images,
			'attributes'  => $attributes,
			// Pounds, as the product screen stores it; 0 when none was typed.
			'weight'      => max(0.0, (float)$product['weight'])
		);

	}

	// Products that fell back to the article's value can end up the same.
	$clash = mp_listing_variant_clash($definitions, $items);

	if ($clash !== null) {

		return array('ok' => false, 'items' => array(), 'error' => lang(array(
			'string' => '{var:1} and {var:2} would be sent with the same variant values. Give each product its own option, named as the category names it or with a value from its list.',
			'vars'   => array($items[$clash[0]]['stock_code'], $items[$clash[1]]['stock_code'])
		)));

	}

	return array('ok' => true, 'items' => $items, 'error' => '');

}

// The category's attribute definitions, out of what mp_category_attributes()
// answered. Answers array('ok', 'definitions', 'error', 'retry').
//
// A failed read (a timeout, a 5xx, the per-minute limit) is not a category
// without attributes. Taken as one, the mandatory check has nothing to check
// and the variant attribute is never sent, so the article goes out with no
// attributes at all: the marketplace refuses it per SKU hours later, or lists
// the variants as one and the same thing. The cache makes this matter only on
// the first listing of a category and after a forced refresh. 'retry' carries
// the connector's own verdict, so a momentary failure is tried again by the
// queue and a refusal is not.
function mp_listing_definitions($loaded) {

	if (empty($loaded['ok'])) {

		return array('ok' => false, 'definitions' => array(), 'retry' => !empty($loaded['retry']),
			'error' => lang(array(
				'string' => 'The attributes of this category could not be read from the marketplace: {var:1}',
				'vars'   => array(isset($loaded['error']) ? (string)$loaded['error'] : '')
			)));

	}

	return array('ok' => true, 'error' => '', 'retry' => false,
		'definitions' => isset($loaded['data']['attributes']) ? (array)$loaded['data']['attributes'] : array());

}

// The barcode one product is listed under on a barcode-keyed marketplace.
//
// A product already matched on this account keeps the code it was matched by:
// that is the barcode the marketplace already knows, and listing it under a
// second one would leave stock lines and verdicts matched against a code the
// listing does not carry. Otherwise the product's first barcode, the oldest
// one, because a product may carry several and the first is the one printed
// on its label.
function mp_listing_barcode($account_id, $product_id) {

	$mapped = trim((string) db_value("SELECT remote_code FROM marketplace_product_map
		WHERE (account_id = '" . e((int)$account_id) . "') AND (product_id = '" . e((int)$product_id) . "')"));

	if ($mapped !== '') {

		return $mapped;

	}

	return mp_product_first_barcode($product_id);

}

function mp_product_first_barcode($product_id) {

	return trim((string) db_value("SELECT barcode FROM product_barcodes
		WHERE product_id = '" . e((int)$product_id) . "'
		ORDER BY id ASC
		LIMIT 1"));

}

// A product's pictures as addresses the marketplace can fetch.
//
// They download the file themselves, so a path is no use - it has to be a URL
// this site serves, or one on another site as it is (pg_product_picture_url()),
// and it has to be https because they refuse anything else.
function mp_listing_images($product_id, $image_name) {

	$names = array();

	$image_name = trim((string)$image_name);

	if ($image_name !== '') {

		$names[] = $image_name;

	}

	// The gallery in the shop's order. The main image is already first, and that
	// is the one every marketplace treats as the listing photo.
	foreach ((pg_product_more_images(array($product_id))[(int)$product_id] ?? array()) as $name) {

		$name = trim((string)$name);

		if (($name !== '') && !in_array($name, $names, true)) {

			$names[] = $name;

		}

	}

	// A picture deleted from Files, or in a folder visitors cannot open, leaves
	// its name on the product. The marketplace fetches the address, finds
	// nothing there and rejects the listing. A placeholder is no photo of the
	// product, which marketplaces ask for.
	require_once(dirname(__FILE__) . '/../../fn/product_own_picture.php');

	$names = pg_product_pictures_keep_open($names, pg_product_pictures_given($names));

	return mp_listing_image_urls($names, (defined('URL_SCHEME') ? URL_SCHEME : 'https://')
		. (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '')
		. (defined('PATH') ? PATH : '/'));

}

// The addresses of picture names. A picture on another site at an http
// address is left out: a marketplace refuses the whole product for it. Pure.
function mp_listing_image_urls($names, $base) {

	require_once(dirname(__FILE__) . '/../../fn/product_pictures.php');

	$urls = array();

	foreach ((array) $names as $name) {

		$url = pg_product_picture_url($name, $base);

		if (($url === '') || in_array($url, $urls, true)
			|| ((stripos($url, 'http://') === 0) && (pg_product_picture_outside($name) !== ''))) {

			continue;

		}

		$urls[] = $url;

	}

	return $urls;

}

// The attribute values one product sends.
//
// Two sources, and the split is the whole reason the mapping is per article:
// what the category demands of the article was answered once on the mapping
// screen, and what tells the variants apart is read from the product itself.
//
// An attribute marked "A product can have several of these" is no part of it:
// a variant attribute is answered by one value, and one of the thirty models a
// part fits would list it as made for that model alone. It is sent nowhere
// else either, since the category cache does not know which attributes of a
// marketplace take several values.
//
// The "No Thanks" option is no value: the product has none of that attribute.
//
// Answers null when a variant attribute has no answer on this product, because
// that is not something to send half of - the marketplace would put every
// variant on one page as the same thing.
function mp_listing_attributes($definitions, $chosen, $product_id) {

	$own = array();

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_meanings.php');

	$meanings = pg_product_attribute_meaning_ids();

	foreach ((array) db_items("SELECT products_attributes_xref.attribute_id, product_attributes.name AS attribute_name,
			product_attribute_options.label AS option_label
		FROM products_attributes_xref
		INNER JOIN product_attributes ON product_attributes.id = products_attributes_xref.attribute_id
		INNER JOIN product_attribute_options ON product_attribute_options.id = products_attributes_xref.option_id
		WHERE (products_attributes_xref.product_id = '" . e((int)$product_id) . "')
			AND (product_attribute_options.no_value = 0)"
			. pg_product_attribute_several_sql('products_attributes_xref.attribute_id')) as $row) {

		$own[] = array('name' => (string)$row['attribute_name'], 'value' => (string)$row['option_label'],
			'meaning' => $meanings[(int)$row['attribute_id']] ?? '');

	}

	return mp_listing_attributes_of($definitions, $chosen, $own);

}

// The same, from the product's own options already read: array(name, value)
// pairs, the shop's attribute name and the option's label, with the meaning
// of the attribute ('' for none).
//
// A variant attribute takes the product's own option first. A product whose
// options do not match it (no option of that name, no label on the category's
// list) takes the value chosen for the article, if one was: an article in a
// single colour still lists when the category splits its pages by colour, and
// an article whose products are its colours sends each one's own colour rather
// than the article's. Products that end up the same are refused afterwards by
// mp_listing_variant_clash(). What an attribute's meaning alone pairs, with a
// value that is on no list, comes after the value a person chose.
function mp_listing_attributes_of($definitions, $chosen, $own) {

	$attributes = array();

	foreach ((array)$definitions as $definition) {

		$id = (string) $definition['attribute_id'];

		if (!empty($definition['is_variant'])) {

			$value = mp_listing_variant_value($definition, $own);

			if (($value === null) && isset($chosen[$id]) && (trim((string)$chosen[$id]) !== '')) {

				$value = mp_listing_value($definition, (string)$chosen[$id]);

			}

			if (($value === null) && !empty($definition['custom_allowed'])) {

				$meant = mp_listing_meant_option($definition, $own);

				$value = ($meant === null) ? null : mp_listing_value($definition, $meant['value'], false);

			}

			if ($value === null) {

				if (!empty($definition['mandatory'])) {

					return null;

				}

				continue;

			}

			$attributes[] = $value;

			continue;

		}

		if (!isset($chosen[$id]) || trim((string)$chosen[$id]) === '') {

			continue;

		}

		$attributes[] = mp_listing_value($definition, (string)$chosen[$id]);

	}

	return $attributes;

}

// The first two items of one article that would be sent with the same variant
// values, as array(first index, second index), or null.
//
// Two SKUs with the same varianter and slicer values under one productMainId
// are rows the marketplace cannot tell apart. The article's value makes this
// possible: a product whose option has another name and a label not on the
// category's list falls back to it, so [Size: Medium] and [Size: Large] both
// go out as the article's Beden M. Only the variant attributes are compared,
// a value from their list by its id and free text without case, and an item
// with no variant value at all is left out, as a category without variant
// attributes has nothing to tell its products apart by.
function mp_listing_variant_clash($definitions, $items) {

	$variant = array();

	foreach ((array)$definitions as $definition) {

		if (!empty($definition['is_variant'])) {

			$variant[(string)$definition['attribute_id']] = true;

		}

	}

	$seen = array();

	foreach (array_values((array)$items) as $index => $item) {

		$parts = array();

		foreach ((array)(isset($item['attributes']) ? $item['attributes'] : array()) as $attribute) {

			$id = (string)$attribute['id'];

			if (!isset($variant[$id])) {

				continue;

			}

			$parts[$id] = ((string)$attribute['value_id'] !== '')
				? $id . '=' . (string)$attribute['value_id']
				: $id . '=#' . mb_strtolower(trim((string)$attribute['custom_value']));

		}

		if (!$parts) {

			continue;

		}

		ksort($parts, SORT_STRING);

		$key = implode("\n", $parts);

		if (isset($seen[$key])) {

			return array($seen[$key], $index);

		}

		$seen[$key] = $index;

	}

	return null;

}

// Match one of this product's own options to the marketplace's variant attribute.
//
// By name first - a shop whose attribute is called "Renk" and a category whose
// variant attribute is called "Renk" are talking about the same thing - and
// then by the value alone, because a shop that calls it "Colour" still sends
// "Red", and that is what the marketplace matches on anyway. Before that guess
// the option whose attribute means what the marketplace's name says is asked:
// of a width 40 and a size 40, a "Beden" takes the size.
function mp_listing_variant_value($definition, $own) {

	require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/matching.php');
	$named = mp_match_text_pick(array_column((array)$own, 'name'), $definition['name']);

	if ($named !== null) {

		return mp_listing_value($definition, array_values((array)$own)[$named]['value']);

	}

	$meant = mp_listing_meant_option($definition, $own);

	$value = ($meant === null) ? null : mp_listing_value($definition, $meant['value'], false);

	if (($value !== null) && ($value['value_id'] !== '')) {

		return $value;

	}

	// No attribute of that name here. If exactly one of this product's options
	// has a value the category knows, that is the one.
	foreach ($own as $option) {

		$value = mp_listing_value($definition, $option['value'], false);

		if ($value['value_id'] !== '') {

			return $value;

		}

	}

	return null;

}

// The one option of the product whose attribute means what the marketplace's
// attribute is called, or null: with two of them (a size of the waist and one
// of the leg) nothing says which.
function mp_listing_meant_option($definition, $own) {

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_meanings.php');

	$meaning = pg_product_meaning_of_name($definition['name']);

	$found = array_values(array_filter((array)$own, function ($option) use ($meaning) {

		return ($meaning !== '') && (($option['meaning'] ?? '') === $meaning);

	}));

	return (count($found) === 1) ? $found[0] : null;

}

// One value, as an id from their list where it matches and as free text where
// the category allows it. A category that allows neither refuses the SKU, which
// is better than guessing an id. A value from the list also carries its text
// ('value'), for a marketplace that asks for both (Etsy's inventory).
// $by_id false reads the text as a value's name alone, never as its id.
function mp_listing_value($definition, $text, $by_id = true) {

	$text = trim((string)$text);

	$values = array_values((array)$definition['values']);

	$at = $by_id ? array_search($text, array_map('strval', array_column($values, 'id')), true) : false;

	if ($at === false) {

		require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/matching.php');
		$at = mp_match_text_pick(array_column($values, 'value'), $text);

	}

	if ($at !== null) {

		$value = $values[$at];

		return array('id' => (string)$definition['attribute_id'], 'value_id' => (string)$value['id'], 'custom_value' => '', 'value' => (string)$value['value']);

	}

	return array('id' => (string)$definition['attribute_id'], 'value_id' => '', 'custom_value' => $text);

}

/* ---------------------------------------------------------------- sending */

// Put an article on the queue to be listed.
//
// The same queue the stock pushes use, under a different operation, so it gets
// the same batching, the same lease and the same task polling. One row per
// product, because that is what the queue is keyed on; they are gathered back
// into one call when the batch goes out.
function mp_listing_enqueue($account_id, $group_id, $priority = 3) {

	$account_id = (int) $account_id;

	$mapped = db_value("SELECT id FROM marketplace_category_map
		WHERE (account_id = '" . e($account_id) . "') AND (group_id = '" . e((int)$group_id) . "')
		  AND (remote_category_id != '')");

	if (!$mapped) {

		return 0;

	}

	$products = (array) db_items("SELECT products.id
		FROM products
		INNER JOIN products_groups_xref ON products_groups_xref.product = products.id
		WHERE products_groups_xref.product_group = '" . e((int)$group_id) . "'"
		. pg_catalog_bin_live_sql('products'));

	$written = 0;

	foreach ($products as $row) {

		$product_id = (int) $row['id'];

		$waiting = db_value("SELECT id FROM marketplace_sync_queue
			WHERE (account_id = '" . e($account_id) . "')
			  AND (product_id = '" . e($product_id) . "')
			  AND (operation = 'create')
			  AND (status = 'waiting')
			LIMIT 1");

		if ($waiting) {

			continue;

		}

		db("INSERT INTO marketplace_sync_queue
			(account_id, product_id, operation, priority, status, run_after, created_timestamp, updated_timestamp)
			VALUES ('" . e($account_id) . "', '" . e($product_id) . "', 'create',
				'" . e((int)$priority) . "', 'waiting', 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP())");

		$written++;

	}

	return $written;

}

// Which articles have listing work waiting, for the dispatcher.
//
// Joined against the category mapping, not just against the groups a product
// sits in. A product belongs to every group above it in the shop tree, so
// queueing four gift cards produced three "articles" - the one somebody mapped
// and two shelves nobody did. The dispatcher would then have tried to list the
// shelves and marked the rows failed for a mapping the operator was never asked
// for.
function mp_listing_pending_groups($account_id) {

	$account_id = (int) $account_id;

	return (array) db_items("SELECT DISTINCT marketplace_category_map.group_id
		FROM marketplace_sync_queue
		INNER JOIN products_groups_xref ON products_groups_xref.product = marketplace_sync_queue.product_id
		INNER JOIN marketplace_category_map
			ON  (marketplace_category_map.group_id = products_groups_xref.product_group)
			AND (marketplace_category_map.account_id = '" . e($account_id) . "')
		WHERE (marketplace_sync_queue.account_id = '" . e($account_id) . "')
		  AND (marketplace_sync_queue.operation = 'create')
		  AND (marketplace_sync_queue.status = 'waiting')
		  AND (marketplace_sync_queue.run_after <= UNIX_TIMESTAMP())
		  AND (marketplace_category_map.remote_category_id != '')");

}

// An article's waiting create lines, split into the ones to send and the ones
// whose product is no longer for sale.
//
// A line is queued while its product is live, and the product can go to the
// Recycle Bin (or be deleted) before the job runs. mp_listing_items() leaves
// such a product out, so its line would ride along with the batch, find no SKU
// in the marketplace's answer and close as done with nothing listed. The
// dispatcher closes it as failed with the reason instead: it shows among the
// failures, and "Try again" after a restore lists it.
//
// $rows carry id (the queue line), found_id (the products row, null when it is
// gone), live_id (the product when it is out of the bin, else null or 0) and
// product_name.
//
// Returns array('send' => queue ids, 'binned' => array(queue id => product
// name), 'missing' => queue ids).
function mp_listing_split_live($rows) {

	$split = array('send' => array(), 'binned' => array(), 'missing' => array());

	foreach ((array)$rows as $row) {

		$id = (int) $row['id'];

		if ((int)$row['live_id'] > 0) {

			$split['send'][] = $id;

		} elseif ((int)$row['found_id'] > 0) {

			$split['binned'][$id] = (string) $row['product_name'];

		} else {

			$split['missing'][] = $id;

		}

	}

	return $split;

}

// One approved listing's content as the update sends it (update_listings),
// from a product row read with its article's title and description
// (mp_sync_send_listing_updates()). The same choices as opening it
// (mp_listing_items()): the product's own title, else the article's; the
// product's full description, else the article's, else the product's short
// one. $images is mp_listing_images() of the product.
function mp_listing_update_item($row, $images) {

	$full = isset($row['full_description']) ? (string)$row['full_description'] : '';

	$group_full = isset($row['group_description']) ? (string)$row['group_description'] : '';

	$title = isset($row['title']) ? (string)$row['title'] : '';

	return array(
		'content_id'  => isset($row['remote_id']) ? (string)$row['remote_id'] : '',
		'product_id'  => isset($row['product_id']) ? (int)$row['product_id'] : 0,
		'name'        => isset($row['name']) ? (string)$row['name'] : '',
		'title'       => ($title !== '') ? $title : (isset($row['group_title']) ? (string)$row['group_title'] : ''),
		'description' => ($full !== '') ? $full
			: (($group_full !== '') ? $group_full : (isset($row['short_description']) ? (string)$row['short_description'] : '')),
		'images'      => (array)$images
	);

}

// The text a rejected listing's mapping carries in last_error (written by the
// job, mp_sync_listing_row_update()).
function mp_listing_rejected_text($provider_name, $reasons) {

	return lang(array('string' => 'Rejected by {var:1}: {var:2}', 'vars' => array($provider_name, $reasons)));

}

// The start of that text, the part that does not depend on the reasons: the
// job and the screen know a rejected row by it. Worked out from the
// translated text, so it is the same words the row was written with.
function mp_listing_rejected_prefix($provider_name) {

	$marker = "\x1F";

	$text = mp_listing_rejected_text($provider_name, $marker);

	$at = strpos($text, $marker);

	return ($at === false) ? $text : substr($text, 0, $at);

}
