<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of includes/fn/product_feeds.php: prices, GTINs,
 * text, availability, where a product sits in the catalog, the item a product
 * row becomes, the OpenAI and Google rows of an item and the JSONL, CSV and
 * TSV writers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

// A product row as pg_product_feed_products() reads it (values are strings,
// as they come from the database).
function product_feeds_test_row($overrides = array())
{
	return array_merge(array(
		'id'                      => '12',
		'name'                    => 'CHR-01',
		'title'                   => '',
		'short_description'       => 'Ofis Sandalyesi',
		'full_description'        => '<p>Y&uuml;ksek <strong>s&#305;rtl&#305;</strong> ofis sandalyesi.</p><p>Tekerlekli.</p>',
		'meta_description'        => 'Ofis sandalyesi',
		'price'                   => '149900',
		'image_name'              => 'sandalye.jpg',
		'address_name'            => 'ofis-sandalyesi-gri',
		'selection_type'          => 'quantity',
		'recurring'               => '0',
		'inventory'               => '1',
		'inventory_quantity'      => '4',
		'backorder'               => '0',
		'gtin'                    => '4006381333931',
		'brand'                   => 'Kodpen',
		'mpn'                     => 'CHR-01-G',
		'google_product_category' => '2045',
	), $overrides);
}

function product_feeds_test_site($overrides = array())
{
	return array_merge(array(
		'base_url'      => 'https://shop.example/',
		'detail_page'   => 'ürün',
		'currency'      => 'try',
		'default_brand' => '',
	), $overrides);
}

function product_feeds_test_item($row_overrides = array(), $extra = array(), $site_overrides = array())
{
	return pg_product_feed_item(
		product_feeds_test_row($row_overrides),
		array_merge(array(
			'category_path' => 'Mağaza > Ofis > Sandalyeler',
			'group_id'      => 0,
			'gallery'       => array(),
			'choices'       => array(),
			'sale_price'    => null,
		), $extra),
		product_feeds_test_site($site_overrides)
	);
}

function product_feeds_test_seller()
{
	return array(
		'name'           => 'Kodpen Mağaza',
		'url'            => 'https://shop.example/',
		'privacy_policy' => 'https://shop.example/gizlilik',
		'terms'          => '',
	);
}

// Prices are minor units with two decimals and the upper-case currency code.
function test_product_feeds_money()
{
	pg_assert_same('79.99 TRY', pg_product_feed_money(7999, 'try'));
	pg_assert_same('0.05 TRY', pg_product_feed_money(5, 'TRY'), 'below one lira');
	pg_assert_same('1000.00 USD', pg_product_feed_money('100000', 'USD'), 'string from the database');
	pg_assert_same('20.00 TRY', pg_product_feed_money(1999.6, 'TRY'), 'an offer price with a fraction of a kuruş is rounded');
}

// Only a GTIN with a valid check digit goes out; spaces and dashes are dropped.
function test_product_feeds_gtin()
{
	pg_assert_same('4006381333931', pg_product_feed_gtin('4006381333931'), 'EAN-13');
	pg_assert_same('036000291452', pg_product_feed_gtin('036000291452'), 'UPC-A');
	pg_assert_same('96385074', pg_product_feed_gtin('96385074'), 'EAN-8');
	pg_assert_same('10012345678902', pg_product_feed_gtin('10012345678902'), 'GTIN-14');
	pg_assert_same('4006381333931', pg_product_feed_gtin(' 400-638 1333931 '), 'typed with separators');
	pg_assert_same('', pg_product_feed_gtin('4006381333932'), 'wrong check digit');
	pg_assert_same('', pg_product_feed_gtin('4006381333'), 'ten digits');
	pg_assert_same('', pg_product_feed_gtin('ABC1234567890'), 'letters');
	pg_assert_same('', pg_product_feed_gtin(''), 'empty');
}

// Numbers with a valid check digit that name no listed product: zeros typed
// as a placeholder, GS1 restricted circulation (in-store, variable weight)
// and coupon ranges.
function test_product_feeds_gtin_restricted_ranges()
{
	pg_assert_same('', pg_product_feed_gtin('0000000000000'), 'zeros, 13');
	pg_assert_same('', pg_product_feed_gtin('000000000000'), 'zeros, 12');
	pg_assert_same('', pg_product_feed_gtin('00000000'), 'zeros, 8');
	pg_assert_same('', pg_product_feed_gtin('2001234567893'), 'in-store prefix 2');
	pg_assert_same('', pg_product_feed_gtin('0200123456788'), 'restricted prefix 02');
	pg_assert_same('', pg_product_feed_gtin('0400123456782'), 'restricted prefix 04');
	pg_assert_same('', pg_product_feed_gtin('0500123456789'), 'coupon prefix 05');
	pg_assert_same('', pg_product_feed_gtin('9800123456781'), 'coupon prefix 98');
	pg_assert_same('', pg_product_feed_gtin('9900123456788'), 'coupon prefix 99');
	pg_assert_same('', pg_product_feed_gtin('200123456788'), 'UPC-A number system 2');
	pg_assert_same('', pg_product_feed_gtin('490123456783'), 'UPC-A number system 4');
	pg_assert_same('', pg_product_feed_gtin('500123456789'), 'UPC-A coupon');
	pg_assert_same('', pg_product_feed_gtin('12001234567890'), 'GTIN-14 of an in-store number');
	pg_assert_same('9780306406157', pg_product_feed_gtin('9780306406157'), 'ISBN-13 is kept');
	pg_assert_same('9780306406157', pg_product_feed_gtin('0-306-40615-2'), 'a ten-digit ISBN is sent as its 978 number');
	pg_assert_same('9783161484100', pg_product_feed_gtin('3-16-148410-X'), 'the check digit X too');
	pg_assert_same('', pg_product_feed_gtin('0306406153'), 'a wrong check digit is no ISBN');
	pg_assert_same('8690000000005', pg_product_feed_gtin('8690000000005'), 'Turkish prefix 869 is kept');
}

// Rich text becomes one line of plain text with entities decoded.
function test_product_feeds_plain_text()
{
	pg_assert_same(
		'Yüksek sırtlı ofis sandalyesi. Tekerlekli.',
		pg_product_feed_plain_text('<p>Y&uuml;ksek <strong>s&#305;rtl&#305;</strong> ofis sandalyesi.</p><p>Tekerlekli.</p>')
	);
	pg_assert_same('a b c', pg_product_feed_plain_text("a&nbsp;&nbsp;b<br>\n\t c"), 'non-breaking spaces and line breaks');
	pg_assert_same('Önce sonra', pg_product_feed_plain_text('Önce<script>alert(1)</script> <style>p{}</style>sonra'), 'scripts and styles dropped');
	pg_assert_same('', pg_product_feed_plain_text(''), 'empty');
}

// Text before a block's start is a word apart from the block: a list after a
// line of text, or paragraphs whose closing tags the editor left out.
function test_product_feeds_plain_text_block_start()
{
	pg_assert_same('Özellikler: Pamuk Yıkanabilir', pg_product_feed_plain_text('Özellikler:<ul><li>Pamuk</li><li>Yıkanabilir</li></ul>'), 'text before a list');
	pg_assert_same('Bir İki', pg_product_feed_plain_text('<p>Bir<p>İki'), 'unclosed paragraphs');
	pg_assert_same('Başlık Metin', pg_product_feed_plain_text('<div>Başlık<div class="x">Metin</div></div>'), 'nested blocks');
	pg_assert_same('Kalın yazı', pg_product_feed_plain_text('<b>Kalın</b> <i>yazı</i>'), 'inline tags add no space');
	pg_assert_same('a<b>c', pg_product_feed_plain_text('a&lt;b&gt;c'), 'an encoded tag stays text');
}

// The other block elements a description carries part words as well: a
// definition list of specifications, a figure caption, preformatted text,
// a header or footer.
function test_product_feeds_plain_text_definition_list_and_captions()
{
	pg_assert_same('Ölçü 40 cm Ağırlık 2 kg', pg_product_feed_plain_text('<dl><dt>Ölçü</dt><dd>40 cm</dd><dt>Ağırlık</dt><dd>2 kg</dd></dl>'), 'definition list');
	pg_assert_same('Ön görünüm Açıklama', pg_product_feed_plain_text('<figure><img src="a.jpg"><figcaption>Ön görünüm</figcaption></figure>Açıklama'), 'figure caption');
	pg_assert_same('Kod Sonra', pg_product_feed_plain_text('<pre>Kod</pre>Sonra'), 'preformatted text');
	pg_assert_same('Başlık Metin', pg_product_feed_plain_text('<header>Başlık</header><footer>Metin</footer>'), 'header and footer');
}

// A text field is not HTML: a "<" stays.
function test_product_feeds_text_keeps_angle_brackets()
{
	pg_assert_same('Vida <10 mm', pg_product_feed_text('Vida &lt;10 mm'));
	pg_assert_same('Vida <10 mm & somun', pg_product_feed_text("Vida <10 mm\n & somun"));
}

// Long text is cut at a word boundary, within the limit.
function test_product_feeds_truncate()
{
	$text = str_repeat('kelime ', 40);
	$cut = pg_product_feed_truncate(trim($text), 150);

	pg_assert_true(mb_strlen($cut, 'UTF-8') <= 150, 'within the limit');
	pg_assert_same('kelime', mb_substr($cut, -6, null, 'UTF-8'), 'ends on a whole word');
	pg_assert_same('kısa', pg_product_feed_truncate('kısa', 150), 'short text unchanged');

	// No space near the end: a hard cut at the limit.
	pg_assert_same(str_repeat('ş', 10), pg_product_feed_truncate(str_repeat('ş', 30), 10));
}

// Only a tracked product can run out; one that takes back orders keeps selling.
function test_product_feeds_availability()
{
	pg_assert_same('in_stock', pg_product_feed_availability(array('inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0')), 'not tracked');
	pg_assert_same('in_stock', pg_product_feed_availability(array('inventory' => '1', 'inventory_quantity' => '3', 'backorder' => '0')), 'in stock');
	pg_assert_same('out_of_stock', pg_product_feed_availability(array('inventory' => '1', 'inventory_quantity' => '0', 'backorder' => '0')), 'sold out');
	pg_assert_same('backorder', pg_product_feed_availability(array('inventory' => '1', 'inventory_quantity' => '0', 'backorder' => '1')), 'back order');
}

function product_feeds_test_groups()
{
	return array(
		array('id' => '1', 'parent_id' => '0', 'name' => 'Mağaza', 'display_type' => 'browse'),
		array('id' => '2', 'parent_id' => '1', 'name' => 'Ofis', 'display_type' => 'browse'),
		array('id' => '3', 'parent_id' => '2', 'name' => 'Sandalyeler', 'display_type' => 'select'),
		array('id' => '5', 'parent_id' => '1', 'name' => 'Ev &amp; Ya&#351;am', 'display_type' => 'browse'),
		// Its parent (9) is disabled, so it is not in the rows: unreachable.
		array('id' => '4', 'parent_id' => '9', 'name' => 'Arşiv', 'display_type' => 'browse'),
	);
}

// The index holds the groups a catalog shows, with their trail.
function test_product_feeds_group_index()
{
	$index = pg_product_feed_group_index(product_feeds_test_groups(), array(1));

	pg_assert_same(array(1, 2, 3, 5), array_keys($index), 'reachable groups in walk order');
	pg_assert_same('Mağaza > Ofis > Sandalyeler', $index[3]['path']);
	pg_assert_same('Mağaza > Ev & Yaşam', $index[5]['path'], 'names decoded');
	pg_assert_true($index[3]['select'], 'variant chooser');
	pg_assert_false($index[2]['select']);
	pg_assert_false($index[3]['excluded']);

	$excluded = pg_product_feed_group_index(product_feeds_test_groups(), array(1), array('2'));

	pg_assert_true($excluded[2]['excluded'], 'the excluded group');
	pg_assert_true($excluded[3]['excluded'], 'and everything under it');
	pg_assert_false($excluded[5]['excluded'], 'a sibling stays');

	pg_assert_same(array(), pg_product_feed_group_index(product_feeds_test_groups(), array()), 'no catalog, no groups');
	pg_assert_same(array(), pg_product_feed_group_index(product_feeds_test_groups(), array(9)), 'a disabled root');
}

// Only the groups under the catalogs' groups are on the shelves.
function test_product_feeds_group_index_catalog_roots()
{
	$index = pg_product_feed_group_index(product_feeds_test_groups(), array(2));

	pg_assert_same(array(2, 3), array_keys($index), 'a catalog over one branch');
	pg_assert_same('Ofis > Sandalyeler', $index[3]['path'], 'the trail starts at the catalog\'s group');

	// A catalog over the whole shop and one over a branch of it: the branch
	// is reached from the shop and keeps the longer trail, whatever the ids.
	$nested = pg_product_feed_group_index(array(
		array('id' => '7', 'parent_id' => '0', 'name' => 'Mağaza', 'display_type' => 'browse'),
		array('id' => '3', 'parent_id' => '7', 'name' => 'Ofis', 'display_type' => 'browse'),
		array('id' => '8', 'parent_id' => '3', 'name' => 'Masalar', 'display_type' => 'browse'),
	), array(3, 7));

	pg_assert_same('Mağaza > Ofis > Masalar', $nested[8]['path']);

	// A cycle does not loop; a root inside a cycle is its own ancestor and
	// is not walked.
	$cycle = pg_product_feed_group_index(array(
		array('id' => '1', 'parent_id' => '0', 'name' => 'A', 'display_type' => 'browse'),
		array('id' => '2', 'parent_id' => '3', 'name' => 'B', 'display_type' => 'browse'),
		array('id' => '3', 'parent_id' => '2', 'name' => 'C', 'display_type' => 'browse'),
	), array(1, 2));

	pg_assert_same(array(1), array_keys($cycle));
}

// A product is placed by its deepest reachable group; one excluded group
// keeps it out.
function test_product_feeds_placement()
{
	$index = pg_product_feed_group_index(product_feeds_test_groups(), array(1));

	pg_assert_same(
		array('skip' => '', 'category_path' => 'Mağaza > Ofis > Sandalyeler', 'group_id' => 3),
		pg_product_feed_placement(array(2, 3), $index)
	);
	pg_assert_same(
		array('skip' => '', 'category_path' => 'Mağaza > Ofis', 'group_id' => 0),
		pg_product_feed_placement(array(2, 4), $index),
		'the unreachable group is ignored'
	);
	pg_assert_same('not_in_catalog', pg_product_feed_placement(array(4), $index)['skip'], 'only in an unreachable group');
	pg_assert_same('not_in_catalog', pg_product_feed_placement(array(), $index)['skip'], 'in no group');

	$excluded = pg_product_feed_group_index(product_feeds_test_groups(), array(1), array(3));

	pg_assert_same('excluded_group', pg_product_feed_placement(array(5, 3), $excluded)['skip']);
}

// Rows the feeds never offer.
function test_product_feeds_row_skip()
{
	pg_assert_same('', pg_product_feed_row_skip(product_feeds_test_row()));
	pg_assert_same('no_address', pg_product_feed_row_skip(product_feeds_test_row(array('address_name' => ' '))));
	pg_assert_same('donation', pg_product_feed_row_skip(product_feeds_test_row(array('selection_type' => 'donation'))));
	pg_assert_same('recurring', pg_product_feed_row_skip(product_feeds_test_row(array('recurring' => '1'))));
	pg_assert_same('no_price', pg_product_feed_row_skip(product_feeds_test_row(array('price' => '0'))));
}

// The item of an ordinary product.
function test_product_feeds_item()
{
	$item = product_feeds_test_item(array(), array('gallery' => array('sandalye-2.png', 'sandalye.jpg')));

	pg_assert_same('12', $item['id']);
	pg_assert_same('Ofis Sandalyesi', $item['title'], 'the RSS title: short description when there is no title');
	pg_assert_same('Yüksek sırtlı ofis sandalyesi. Tekerlekli.', $item['description'], 'the full description as text');
	pg_assert_same('https://shop.example/%C3%BCr%C3%BCn/ofis-sandalyesi-gri', $item['url'], 'under the detail page');
	pg_assert_same(array('https://shop.example/sandalye.jpg', 'https://shop.example/sandalye-2.png'), $item['image_urls'], 'main image first, no repeats');
	pg_assert_same(149900, $item['price']);
	pg_assert_same(null, $item['sale_price']);
	pg_assert_same('TRY', $item['currency']);
	pg_assert_same('in_stock', $item['availability']);
	pg_assert_same('Kodpen', $item['brand']);
	pg_assert_same('4006381333931', $item['gtin']);
	pg_assert_same('', $item['group_id'], 'not in a variant chooser');
	pg_assert_same(array(), $item['choices']);
}

// Title order and description fallbacks.
function test_product_feeds_item_text_fallbacks()
{
	$item = product_feeds_test_item(array('title' => 'Gri Ofis Sandalyesi | Kodpen', 'full_description' => '<p> </p>'));

	pg_assert_same('Gri Ofis Sandalyesi | Kodpen', $item['title'], 'the title column wins');
	pg_assert_same('Ofis sandalyesi', $item['description'], 'meta description when the full one is empty');

	$bare = product_feeds_test_item(array('full_description' => '', 'meta_description' => '', 'short_description' => ''));

	pg_assert_same('CHR-01', $bare['title'], 'the name last');
	pg_assert_same('CHR-01', $bare['description'], 'the title when there is no description');
}

// An offer price counts only when it undercuts the price.
function test_product_feeds_item_sale_price()
{
	pg_assert_same(119920, product_feeds_test_item(array(), array('sale_price' => 119920.4))['sale_price']);
	pg_assert_same(null, product_feeds_test_item(array(), array('sale_price' => 149900))['sale_price'], 'the same price');
	pg_assert_same(null, product_feeds_test_item(array(), array('sale_price' => 0))['sale_price'], 'free is not a sale price');
}

// The shop's brand stands in for a product without one; an invalid GTIN is left out.
function test_product_feeds_item_brand_and_gtin()
{
	$item = product_feeds_test_item(array('brand' => '', 'gtin' => '1234'), array(), array('default_brand' => 'Kodpen Atölye'));

	pg_assert_same('Kodpen Atölye', $item['brand']);
	pg_assert_same('', $item['gtin']);
}

// A variant names its family and its choices.
function test_product_feeds_item_variant()
{
	$item = product_feeds_test_item(array(), array('group_id' => 3, 'choices' => array('Renk:' => 'Gri', 'Beden' => ' ', '42' => 'Evet')));

	pg_assert_same('G3', $item['group_id'], 'never equal to an item id');
	pg_assert_same(array('Renk' => 'Gri', '42' => 'Evet'), $item['choices'], 'the label\'s colon and empty options dropped');

	$single = product_feeds_test_item(array(), array('group_id' => 0, 'choices' => array('Renk' => 'Gri')));

	pg_assert_same(array(), $single['choices'], 'choices only for a variant');
}

// The feed is built once a day: Google is told when the sale price ends, so
// it does not show it after the offer's last day.
function test_product_feeds_sale_dates()
{
	$now = mktime(15, 20, 0, 12, 30, 2026);

	pg_assert_same(array(mktime(0, 0, 0, 12, 30, 2026), mktime(0, 0, 0, 1, 1, 2027)), pg_product_feed_sale_window('2026-12-31', $now), 'to the end of the last day');
	pg_assert_same(array(mktime(0, 0, 0, 12, 30, 2026), mktime(0, 0, 0, 12, 31, 2026)), pg_product_feed_sale_window('2026-12-30', $now), 'ends today');
	pg_assert_same(null, pg_product_feed_sale_window('2099-12-31', $now), 'no end');
	pg_assert_same(null, pg_product_feed_sale_window('2026-12-29', $now), 'gone by');
	pg_assert_same(null, pg_product_feed_sale_window('0000-00-00', $now));
	pg_assert_same(null, pg_product_feed_sale_window('', $now));

	$reason = null;
	$end = date('Y-m-d', strtotime('+5 days'));
	list($today, $row) = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($end, &$reason) {
		return array(strtotime('today'), pg_product_feed_google_row(product_feeds_test_item(array(), array('sale_price' => 119900, 'sale_end' => $end)), $reason));
	});
	pg_assert_same(date('Y-m-d\TH:iO', $today) . '/' . date('Y-m-d\TH:iO', strtotime($end . ' 23:59')), $row['sale_price_effective_date']);
	pg_assert_true(in_array('sale_price_effective_date', pg_product_feed_columns('google_xml'), true), 'a column of its own');
	pg_assert_same(false, isset(pg_product_feed_google_row(product_feeds_test_item(array(), array('sale_price' => null, 'sale_end' => $end)), $reason)['sale_price_effective_date']), 'no sale price, no dates');
}

// The OpenAI row starts with the nine required fields, in order.
function test_product_feeds_openai_row()
{
	$reason = null;
	$row = pg_product_feed_openai_row(
		product_feeds_test_item(array(), array('gallery' => array('sandalye-2.png', 'arka.webp'), 'sale_price' => 119900)),
		product_feeds_test_seller(),
		$reason
	);

	pg_assert_same('', $reason);
	pg_assert_same(
		array('item_id', 'title', 'description', 'url', 'brand', 'seller_name', 'image_url', 'availability', 'price'),
		array_slice(array_keys($row), 0, 9)
	);
	pg_assert_same('12', $row['item_id']);
	pg_assert_same('Kodpen Mağaza', $row['seller_name']);
	pg_assert_same('1499.00 TRY', $row['price']);
	pg_assert_same('1199.00 TRY', $row['sale_price']);
	pg_assert_same(array('https://shop.example/sandalye-2.png'), $row['additional_image_urls'], 'WebP is not a JPEG or PNG');
	pg_assert_same('Mağaza > Ofis > Sandalyeler', $row['product_category']);
	pg_assert_same(true, $row['is_eligible_search']);
	pg_assert_same(false, $row['is_eligible_checkout'], 'no checkout without the storefront API');
	pg_assert_same('https://shop.example/gizlilik', $row['seller_privacy_policy']);
	pg_assert_false(isset($row['seller_tos']), 'an empty link is left out');
	pg_assert_false(isset($row['group_id']), 'not a variant');
}

// A variant row carries its family and choices.
function test_product_feeds_openai_row_variant()
{
	$row = pg_product_feed_openai_row(
		product_feeds_test_item(array(), array('group_id' => 3, 'choices' => array('Renk' => 'Gri'))),
		product_feeds_test_seller()
	);

	pg_assert_same('G3', $row['group_id']);
	pg_assert_same(true, $row['listing_has_variations']);
	pg_assert_same('{"Renk":"Gri"}', json_encode($row['variant_dict'], JSON_UNESCAPED_UNICODE));
}

// Rows the OpenAI feed would reject are not written, with the reason.
function test_product_feeds_openai_row_rejects()
{
	$reason = null;

	pg_assert_same(null, pg_product_feed_openai_row(product_feeds_test_item(array('brand' => '')), product_feeds_test_seller(), $reason));
	pg_assert_same('no_brand', $reason);

	pg_assert_same(null, pg_product_feed_openai_row(product_feeds_test_item(array('image_name' => 'sandalye.webp')), product_feeds_test_seller(), $reason));
	pg_assert_same('no_image', $reason, 'only JPEG and PNG');

	pg_assert_same(null, pg_product_feed_openai_row(product_feeds_test_item(array('image_name' => '')), product_feeds_test_seller(), $reason));
	pg_assert_same('no_image', $reason, 'no image');
}

// The Google row mirrors the RSS g: fields.
function test_product_feeds_google_row()
{
	$reason = null;
	$row = pg_product_feed_google_row(
		product_feeds_test_item(
			array('image_name' => 'sandalye.webp', 'gtin' => '', 'mpn' => '', 'inventory_quantity' => '0', 'backorder' => '1'),
			array('group_id' => 3)
		),
		$reason
	);

	pg_assert_same('', $reason);
	pg_assert_same('https://shop.example/sandalye.webp', $row['image_link'], 'Merchant Center takes WebP');
	pg_assert_same('in_stock', $row['availability'], 'back order is in stock, as in the RSS feed');
	pg_assert_same('no', $row['identifier_exists'], 'neither GTIN nor MPN');
	pg_assert_same('G3', $row['item_group_id']);
	pg_assert_same('Mağaza > Ofis > Sandalyeler', $row['product_type']);
	pg_assert_same('2045', $row['google_product_category']);
	pg_assert_same('1499.00 TRY', $row['price']);

	$sold_out = pg_product_feed_google_row(product_feeds_test_item(array('inventory_quantity' => '0')));

	pg_assert_same('out_of_stock', $sold_out['availability']);
	pg_assert_false(isset($sold_out['identifier_exists']), 'a GTIN is there');

	pg_assert_same(null, pg_product_feed_google_row(product_feeds_test_item(array('image_name' => 'logo.svg')), $reason));
	pg_assert_same('no_image', $reason);
}

// JSON Lines: one object per line, letters and slashes as they are, a
// variant_dict with a numeric label still an object.
function test_product_feeds_jsonl()
{
	$rows = array(
		array('item_id' => '1', 'title' => 'Çay bardağı', 'url' => 'https://shop.example/a', 'is_eligible_search' => true),
		array('item_id' => '2', 'variant_dict' => (object) array('42' => 'Evet')),
	);
	$body = pg_product_feed_jsonl($rows);
	$lines = explode("\n", rtrim($body, "\n"));

	pg_assert_same(2, count($lines));
	pg_assert_same('{"item_id":"1","title":"Çay bardağı","url":"https://shop.example/a","is_eligible_search":true}', $lines[0]);
	pg_assert_same('{"item_id":"2","variant_dict":{"42":"Evet"}}', $lines[1]);
	pg_assert_same("\n", substr($body, -1), 'ends with a line break');
	pg_assert_same('', pg_product_feed_jsonl(array()), 'no rows, no lines');
}

// CSV quoting, lists, booleans and objects.
function test_product_feeds_csv()
{
	$rows = array(
		array(
			'item_id'               => '1',
			'title'                 => 'Masa, "ahşap"',
			'additional_image_urls' => array('https://shop.example/a.jpg', 'https://shop.example/b,c.jpg'),
			'variant_dict'          => (object) array('Renk' => 'Gri', 'Beden' => 'L'),
			'is_eligible_checkout'  => false,
		),
		array('item_id' => '2', 'title' => ' boşluk'),
	);
	$body = pg_product_feed_csv($rows, pg_product_feed_used_columns('openai_csv', $rows));
	$lines = explode("\n", rtrim($body, "\n"));

	pg_assert_same('item_id,title,additional_image_urls,variant_dict,is_eligible_checkout', $lines[0], 'used columns in the format order');
	pg_assert_same(
		'1,"Masa, ""ahşap""","https://shop.example/a.jpg,https://shop.example/b%2Cc.jpg","{""Renk"":""Gri"",""Beden"":""L""}",false',
		$lines[1]
	);
	pg_assert_same('2," boşluk",,,', $lines[2], 'empty cells for missing fields; an edge space is quoted');

	// What a CSV reader makes of it.
	$parsed = str_getcsv($lines[1], ',', '"', '');

	pg_assert_same('Masa, "ahşap"', $parsed[1]);
	pg_assert_same(array('Renk' => 'Gri', 'Beden' => 'L'), json_decode($parsed[3], true));
}

// TSV: no tabs or line breaks inside a value.
function test_product_feeds_tsv()
{
	$rows = array(array('id' => '1', 'title' => "Masa\tahşap\r\nyeni", 'additional_image_link' => array('https://shop.example/a.jpg', 'https://shop.example/b.jpg')));
	$body = pg_product_feed_tsv($rows, pg_product_feed_used_columns('google_tsv', $rows));

	pg_assert_same("id\ttitle\tadditional_image_link\n1\tMasa ahşap yeni\thttps://shop.example/a.jpg,https://shop.example/b.jpg\n", $body);
}

// Rendering a format: rows written, rejects counted, required checks.
function test_product_feeds_render()
{
	$items = array(
		product_feeds_test_item(),
		product_feeds_test_item(array('id' => '13', 'brand' => '')),
		product_feeds_test_item(array('id' => '14', 'image_name' => '')),
	);
	$options = array('seller_name' => 'Kodpen Mağaza', 'privacy_policy_url' => 'https://shop.example/gizlilik');

	$jsonl = pg_product_feed_render('openai_jsonl', $items, $options);

	pg_assert_true($jsonl['ok']);
	pg_assert_same(1, $jsonl['count']);
	pg_assert_same(array('no_brand' => 1, 'no_image' => 1), $jsonl['skipped']);
	pg_assert_same('12', json_decode(trim($jsonl['body']), true)['item_id']);

	$tsv = pg_product_feed_render('google_tsv', $items, array());

	pg_assert_true($tsv['ok'], 'Google needs no seller name: the account names the merchant');
	pg_assert_same(2, $tsv['count'], 'Google takes a product without a brand');
	pg_assert_same(array('no_image' => 1), $tsv['skipped']);
	pg_assert_contains("id\ttitle\tdescription\tlink\timage_link\tavailability\tprice\tbrand", $tsv['body']);

	$no_seller = pg_product_feed_render('openai_csv', $items, array());

	pg_assert_false($no_seller['ok']);
	pg_assert_same('no_seller_name', $no_seller['error']);

	pg_assert_same('unknown_format', pg_product_feed_render('xml', $items, $options)['error']);
}

// An empty catalog is still a readable file.
function test_product_feeds_render_empty()
{
	$csv = pg_product_feed_render('openai_csv', array(), array('seller_name' => 'Kodpen'));

	pg_assert_true($csv['ok']);
	pg_assert_same(0, $csv['count']);
	pg_assert_same("item_id,title,description,url,brand,seller_name,image_url,availability,price\n", $csv['body']);

	pg_assert_same("id\ttitle\tdescription\tlink\timage_link\tavailability\tprice\n", pg_product_feed_render('google_tsv', array())['body']);
	pg_assert_same('', pg_product_feed_render('openai_jsonl', array(), array('seller_name' => 'Kodpen'))['body']);
}

// Every format has a file extension and a content type.
function test_product_feeds_formats()
{
	foreach (pg_product_feed_formats() as $format => $definition) {
		pg_assert_true(($definition['extension'] !== '') && ($definition['content_type'] !== ''), $format);
		pg_assert_true(count(pg_product_feed_columns($format)) > 0, $format . ' columns');
	}
}

// The stored setup comes back with every key present and typed.
function test_product_feeds_settings_parse_defaults()
{
	$settings = pg_product_feed_settings_parse(null);

	pg_assert_same(array('openai_jsonl', 'openai_csv', 'google_tsv', 'google_xml'), array_keys($settings['formats']));
	pg_assert_same(pg_product_feed_format_defaults(), $settings['formats']['google_tsv']);
	pg_assert_same('', $settings['seller_name']);
	pg_assert_same(array(), $settings['excluded_group_ids']);
	pg_assert_same($settings, pg_product_feed_settings_parse('not json'), 'unreadable JSON');
}

// What is stored is read back typed; anything else is dropped.
function test_product_feeds_settings_parse_stored()
{
	$hash = hash('sha256', 'x');
	$settings = pg_product_feed_settings_parse(json_encode(array(
		'seller_name'        => ' Kodpen Mağaza ',
		'default_brand'      => array('not', 'text'),
		'excluded_group_ids' => array('12', 0, -3, 12, 'x', 7),
		'unknown'            => 'dropped',
		'formats'            => array(
			'openai_jsonl' => array(
				'enabled'    => '1',
				'token_hash' => $hash,
				'built_at'   => '1792390000',
				'count'      => 13,
				'error'      => 'no_seller_name',
				'skipped'    => array('no_brand' => '4', 'Bad Key' => 2, 'zero' => 0),
			),
			'openai_csv' => array('enabled' => 5, 'token_hash' => 'not-a-hash', 'error' => '<b>x</b>'),
			'xml'        => array('enabled' => 1),
		),
	)));

	pg_assert_same('Kodpen Mağaza', $settings['seller_name'], 'trimmed');
	pg_assert_same('', $settings['default_brand'], 'a list is not text');
	pg_assert_same(array(12, 7), $settings['excluded_group_ids'], 'positive ids, once each');
	pg_assert_false(isset($settings['unknown']));
	pg_assert_false(isset($settings['formats']['xml']), 'an unknown format');

	$jsonl = $settings['formats']['openai_jsonl'];

	pg_assert_same(1, $jsonl['enabled']);
	pg_assert_same($hash, $jsonl['token_hash']);
	pg_assert_same(1792390000, $jsonl['built_at']);
	pg_assert_same('no_seller_name', $jsonl['error']);
	pg_assert_same(array('no_brand' => 4), $jsonl['skipped']);

	$csv = $settings['formats']['openai_csv'];

	pg_assert_same(1, $csv['enabled'], 'any positive number is on');
	pg_assert_same('', $csv['token_hash'], 'not a SHA-256 hash');
	pg_assert_same('', $csv['error'], 'not an error code');
}

// The builder options come from the setup.
function test_product_feeds_settings_options()
{
	$settings = pg_product_feed_settings_parse(json_encode(array('seller_name' => 'Kodpen', 'default_brand' => 'Atölye', 'excluded_group_ids' => array(3))));
	$options = pg_product_feed_settings_options($settings);

	pg_assert_same('Kodpen', $options['seller_name']);
	pg_assert_same('Atölye', $options['default_brand']);
	pg_assert_same(array(3), $options['excluded_group_ids']);
	pg_assert_false(isset($options['formats']));
}

// A seller box left empty is the organization's name and the site's address,
// in the build as on the screen; what was typed wins.
function test_product_feeds_seller_left_empty()
{
	$fallback = array('seller_name' => 'Örnek Ltd', 'seller_url' => 'https://site.example/');
	$empty = pg_product_feed_settings_options(pg_product_feed_settings_parse(''), $fallback);

	pg_assert_same('Örnek Ltd', $empty['seller_name'], 'the organization\'s name');
	pg_assert_same('https://site.example/', $empty['seller_url'], 'the site\'s address');

	$items = array(product_feeds_test_item());
	$built = pg_product_feed_render('openai_jsonl', $items, $empty);
	$row = json_decode(trim($built['body']), true);

	pg_assert_true($built['ok'], 'the OpenAI feed is built');
	pg_assert_same('Örnek Ltd', $row['seller_name'], 'and names the organization');
	pg_assert_same('https://site.example/', $row['seller_url'], 'and the site');
	pg_assert_contains('<title>Örnek Ltd</title>', pg_product_feed_render('google_xml', $items, $empty)['body'], 'the XML title too');

	$typed = pg_product_feed_settings_options(pg_product_feed_settings_parse(json_encode(array('seller_name' => 'Kodpen', 'seller_url' => 'https://shop.example/'))), $fallback);
	pg_assert_same('Kodpen', $typed['seller_name'], 'a typed name wins');
	pg_assert_same('https://shop.example/', $typed['seller_url'], 'a typed website wins');

	$none = pg_product_feed_settings_options(pg_product_feed_settings_parse(''), array('seller_name' => '', 'seller_url' => ''));
	pg_assert_same('no_seller_name', pg_product_feed_render('openai_jsonl', $items, $none)['error'], 'neither has a name: refused');
}

// A token opens the format whose hash it matches, and nothing else.
function test_product_feeds_format_for_token()
{
	$token = str_repeat('a', 21) . '-' . str_repeat('B', 21);
	$settings = pg_product_feed_settings_parse('');
	$settings['formats']['google_tsv']['token_hash'] = hash('sha256', $token);

	pg_assert_true(pg_product_feed_token_shape($token));
	pg_assert_same('google_tsv', pg_product_feed_format_for_token($token, $settings));
	pg_assert_same('', pg_product_feed_format_for_token(str_repeat('c', 43), $settings), 'another token');
	pg_assert_same('', pg_product_feed_format_for_token($token . 'x', $settings), 'wrong length');
	pg_assert_same('', pg_product_feed_format_for_token('../../config', $settings), 'not a token');
	pg_assert_same('', pg_product_feed_format_for_token('', pg_product_feed_settings_parse('')), 'no address made yet');
}

// A good build describes the new file; a failed one keeps the old description.
function test_product_feeds_status()
{
	$entry = array_merge(pg_product_feed_format_defaults(), array('enabled' => 1, 'built_at' => 100, 'count' => 5, 'bytes' => 900, 'error' => 'write_failed'));

	$good = pg_product_feed_status($entry, array('ok' => true, 'error' => '', 'body' => 'abc', 'count' => 7, 'skipped' => array('no_brand' => 2, 'none' => 0)), 200);

	pg_assert_same(200, $good['built_at']);
	pg_assert_same(7, $good['count']);
	pg_assert_same(3, $good['bytes']);
	pg_assert_same('', $good['error']);
	pg_assert_same(array('no_brand' => 2), $good['skipped']);
	pg_assert_same(1, $good['enabled'], 'the switch is not the build\'s');

	$bad = pg_product_feed_status($entry, array('ok' => false, 'error' => 'no_catalog', 'body' => '', 'count' => 0, 'skipped' => array()), 300);

	pg_assert_same(100, $bad['built_at'], 'the file still served');
	pg_assert_same(5, $bad['count']);
	pg_assert_same('no_catalog', $bad['error']);
}

// The job writes its statuses over a setup read again, so a save in between is kept.
function test_product_feeds_settings_merge_statuses()
{
	$fresh = pg_product_feed_settings_parse(json_encode(array(
		'seller_name' => 'Saved meanwhile',
		'formats'     => array('openai_jsonl' => array('enabled' => 0, 'token_hash' => hash('sha256', 'new'))),
	)));
	$status = array_merge(pg_product_feed_format_defaults(), array('enabled' => 1, 'token_hash' => hash('sha256', 'old'), 'built_at' => 500, 'count' => 9));

	$merged = pg_product_feed_settings_merge_statuses($fresh, array('openai_jsonl' => $status, 'xml' => $status));

	pg_assert_same('Saved meanwhile', $merged['seller_name']);
	pg_assert_same(0, $merged['formats']['openai_jsonl']['enabled'], 'the switch as saved');
	pg_assert_same(hash('sha256', 'new'), $merged['formats']['openai_jsonl']['token_hash'], 'the address as saved');
	pg_assert_same(500, $merged['formats']['openai_jsonl']['built_at']);
	pg_assert_same(9, $merged['formats']['openai_jsonl']['count']);
	pg_assert_false(isset($merged['formats']['xml']));
}

// Files are named by format under data/feeds/, never by token.
function test_product_feeds_path()
{
	pg_assert_same(PG_FUNCTIONS_DIR . '/data/feeds/openai_jsonl.jsonl', pg_product_feed_path('openai_jsonl'));
	pg_assert_same(PG_FUNCTIONS_DIR . '/data/feeds/google_tsv.tsv', pg_product_feed_path('google_tsv'));
	pg_assert_same('', pg_product_feed_path('../config'));
}

// If-Modified-Since: a reader with the current file gets 304.
function test_product_feeds_not_modified()
{
	$modified = gmmktime(3, 0, 0, 10, 19, 2026);

	pg_assert_true(pg_product_feed_not_modified($modified, 'Mon, 19 Oct 2026 03:00:00 GMT'), 'same second');
	pg_assert_true(pg_product_feed_not_modified($modified, 'Mon, 19 Oct 2026 05:00:00 GMT'), 'later');
	pg_assert_false(pg_product_feed_not_modified($modified, 'Sun, 18 Oct 2026 03:00:00 GMT'), 'older copy');
	pg_assert_false(pg_product_feed_not_modified($modified, ''), 'no header');
	pg_assert_false(pg_product_feed_not_modified($modified, 'yesterday-ish nonsense'), 'unreadable');
	pg_assert_false(pg_product_feed_not_modified(0, 'Mon, 19 Oct 2026 03:00:00 GMT'), 'no file');
}

// The seller addresses must be absolute http(s) addresses, or empty.
function test_product_feeds_valid_url()
{
	pg_assert_true(pg_product_feed_valid_url(''), 'empty');
	pg_assert_true(pg_product_feed_valid_url(' https://shop.example/gizlilik '), 'trimmed');
	pg_assert_true(pg_product_feed_valid_url('http://shop.example/terms?x=1'));
	pg_assert_false(pg_product_feed_valid_url('/gizlilik'), 'a site path');
	pg_assert_false(pg_product_feed_valid_url('javascript:alert(1)'));
	pg_assert_false(pg_product_feed_valid_url('ftp://shop.example/x'));
	pg_assert_false(pg_product_feed_valid_url('https://'), 'no host');
	pg_assert_false(pg_product_feed_valid_url('shop.example'), 'no scheme');
}

// Only groups the screen offered are kept, once each.
function test_product_feeds_posted_groups()
{
	pg_assert_same(array(3, 7), pg_product_feed_posted_groups(array('3', '7', '3', '99', 'x', '-2', array('5')), array(3, 5, 7)));
	pg_assert_same(array(), pg_product_feed_posted_groups(null, array(3)), 'nothing chosen');
	pg_assert_same(array(3), pg_product_feed_posted_groups('3', array(3)), 'a single value is read as a list of one');
}

// Every reason the builder counts and every error it returns has its own text.
function test_product_feeds_screen_texts()
{
	foreach (array('no_address', 'donation', 'recurring', 'no_price', 'not_in_catalog', 'excluded_group', 'no_title', 'no_brand', 'no_image') as $reason) {
		pg_assert_true(strpos(pg_product_feed_skip_text($reason, 4), 'another reason') === false, $reason);
		pg_assert_contains('4', pg_product_feed_skip_text($reason, 4), $reason . ' count');
	}

	foreach (array('ecommerce_off', 'no_catalog', 'no_detail_page', 'detail_page_not_public', 'no_seller_name', 'write_failed', 'not_ready') as $code) {
		pg_assert_true(pg_product_feed_error_text($code) !== pg_product_feed_error_text('unknown_code'), $code);
	}

	pg_assert_same(array_keys(pg_product_feed_formats()), array_keys(pg_product_feed_format_texts()), 'a label for every format');
}

// The System Status tile: no tile with no feed on, the worst state otherwise.
function test_product_feeds_health()
{
	$now = 1800000000;
	$settings = pg_product_feed_settings_parse('');

	pg_assert_same('none', pg_product_feed_health($settings, $now)['state'], 'no feed on');

	$settings['formats']['openai_jsonl'] = array_merge($settings['formats']['openai_jsonl'], array('enabled' => 1, 'built_at' => $now - 3600));
	$health = pg_product_feed_health($settings, $now);

	pg_assert_same('ok', $health['state']);
	pg_assert_same(1, $health['on']);
	pg_assert_same(array(array('format' => 'openai_jsonl', 'state' => 'ok', 'built_at' => $now - 3600, 'error' => '')), $health['rows'], 'only feeds that are on');

	$settings['formats']['google_tsv'] = array_merge($settings['formats']['google_tsv'], array('enabled' => 1, 'built_at' => $now - PG_PRODUCT_FEED_STALE_AFTER - 1));
	$health = pg_product_feed_health($settings, $now);

	pg_assert_same('warn', $health['state'], 'older than two days');
	pg_assert_same(1, $health['stale']);

	$settings['formats']['google_tsv']['built_at'] = $now - PG_PRODUCT_FEED_STALE_AFTER;
	pg_assert_same('ok', pg_product_feed_health($settings, $now)['state'], 'exactly two days is not stale yet');

	$settings['formats']['openai_csv'] = array_merge($settings['formats']['openai_csv'], array('enabled' => 1));
	pg_assert_same('warn', pg_product_feed_health($settings, $now)['state'], 'never built');

	$settings['formats']['openai_jsonl']['error'] = 'no_catalog';
	$health = pg_product_feed_health($settings, $now);

	pg_assert_same('fail', $health['state'], 'a failed build outweighs the rest');
	pg_assert_same(1, $health['failing']);
	pg_assert_same(3, $health['on']);
}

// A temporary folder for the streaming writer's files, removed by the test.
function product_feeds_test_folder()
{
	$folder = sys_get_temp_dir() . '/pg_feed_test_' . bin2hex(random_bytes(4));
	mkdir($folder);

	return $folder;
}

function product_feeds_test_remove($folder)
{
	foreach ((array) glob($folder . '/*') as $file) {
		unlink($file);
	}

	rmdir($folder);
}

// A work file line gives every byte back: tabs, line breaks and backslashes
// inside a cell, empty cells, bytes that are not UTF-8.
function test_product_feeds_spool_line_round_trip()
{
	$cells = array("a\tb", "x\ny\r\nz", 'C:\\new\\table\\n', '', '\\', "\xC3\x28 bozuk", '"tırnak", virgül');
	$line = pg_product_feed_spool_line($cells);

	pg_assert_false(strpbrk($line, "\n\r") !== false, 'one line');
	pg_assert_same(count($cells) - 1, substr_count($line, "\t"), 'cells joined by tabs only');
	pg_assert_same($cells, pg_product_feed_spool_cells($line));
	pg_assert_same(array(''), pg_product_feed_spool_cells(pg_product_feed_spool_line(array(''))), 'one empty cell');
}

// The file the daily build streams chunk by chunk is byte for byte what
// pg_product_feed_render() makes of the whole catalog, in every format; a
// column only a later chunk fills is still in the CSV/TSV header.
function test_product_feeds_writer_matches_render()
{
	$first = array(
		product_feeds_test_item(array('gtin' => '', 'title' => "Masa\t\"ahşap\", yeni\\seri")),
		product_feeds_test_item(array('id' => '13', 'brand' => '')),
		product_feeds_test_item(array('id' => '14', 'image_name' => '')),
	);
	$second = array(
		product_feeds_test_item(array('id' => '15', 'short_description' => "Çok\nsatırlı", 'full_description' => "<p>Bozuk \xC3\x28 bayt</p>"), array('gallery' => array('a.jpg', 'b,c.jpg'), 'sale_price' => 99900)),
		product_feeds_test_item(array('id' => '16', 'mpn' => ''), array('choices' => array('Renk' => 'Gri', '42' => 'Evet'), 'group_id' => 7)),
	);
	$options = array('seller_name' => 'Kodpen Mağaza', 'seller_url' => 'https://shop.example/', 'privacy_policy_url' => 'https://shop.example/gizlilik');
	$folder = product_feeds_test_folder();

	foreach (array_keys(pg_product_feed_formats()) as $format) {
		$path = $folder . '/' . $format . '.feed';
		$writer = pg_product_feed_writer_open($format, $path, $options);

		pg_assert_same('', $writer['error'], $format . ' opens');

		pg_product_feed_writer_add($writer, $first);
		pg_product_feed_writer_add($writer, array());
		pg_product_feed_writer_add($writer, $second);

		$result = pg_product_feed_writer_close($writer);
		$whole = pg_product_feed_render($format, array_merge($first, $second), $options);

		pg_assert_true($result['ok'], $format . ' ok');
		pg_assert_same($whole['body'], (string) file_get_contents($path), $format . ' same bytes');
		pg_assert_same($whole['count'], $result['count'], $format . ' count');
		pg_assert_same($whole['skipped'], $result['skipped'], $format . ' skipped');
		pg_assert_same(strlen($whole['body']), $result['bytes'], $format . ' bytes');
	}

	pg_assert_contains('gtin', (string) file_get_contents($folder . '/openai_csv.feed'), 'a column the first chunk left empty');
	pg_assert_same(4, count(glob($folder . '/*')), 'no work file left behind');

	product_feeds_test_remove($folder);
}

// An empty catalog, a missing seller name and a catalog error: the same
// results as rendering, and an old file stays when the build fails.
function test_product_feeds_writer_errors_and_empty()
{
	$folder = product_feeds_test_folder();

	foreach (array('openai_csv', 'google_tsv', 'openai_jsonl', 'google_xml') as $format) {
		$writer = pg_product_feed_writer_open($format, $folder . '/' . $format, array('seller_name' => 'Kodpen'));
		$result = pg_product_feed_writer_close($writer);

		pg_assert_same(pg_product_feed_render($format, array(), array('seller_name' => 'Kodpen'))['body'], (string) file_get_contents($folder . '/' . $format), $format . ' empty catalog');
		pg_assert_same(0, $result['count']);
	}

	$writer = pg_product_feed_writer_open('openai_jsonl', $folder . '/no_seller', array());
	pg_product_feed_writer_add($writer, array(product_feeds_test_item()));
	$result = pg_product_feed_writer_close($writer);

	pg_assert_false($result['ok']);
	pg_assert_same('no_seller_name', $result['error']);

	file_put_contents($folder . '/served', 'old feed');

	$writer = pg_product_feed_writer_open('google_tsv', $folder . '/served');
	pg_product_feed_writer_add($writer, array(product_feeds_test_item()));
	$result = pg_product_feed_writer_close($writer, 'no_catalog');

	pg_assert_same('no_catalog', $result['error'], "the catalog's error wins");
	pg_assert_same('old feed', file_get_contents($folder . '/served'), 'the file being served stays');

	pg_assert_same('unknown_format', pg_product_feed_writer_open('xml', $folder . '/x')['error']);
	pg_assert_same(5, count(glob($folder . '/*')), 'no work file left behind');

	product_feeds_test_remove($folder);
}

// A privacy policy address longer than 255 characters was cut there on save
// and the feeds carried the shortened address; names keep their 255 cap.
function test_product_feeds_seller_from_input_keeps_long_addresses()
{
	$long = 'https://shop.example/privacy-policy?' . str_repeat('utm_campaign=autumn&', 13) . 'ref=footer&lang=tr';

	pg_assert_true(strlen($long) > 255, 'fixture is over 255');

	$seller = pg_product_feed_seller_from_input(array(
		'seller_name'        => '  ' . str_repeat('ş', 300) . ' ',
		'seller_url'         => ' https://shop.example/ ',
		'privacy_policy_url' => $long,
		'terms_url'          => 'javascript:alert(1)',
		'default_brand'      => 'Kodpen',
	));

	pg_assert_same($long, $seller['privacy_policy_url'], 'address stored whole');
	pg_assert_same('https://shop.example/', $seller['seller_url'], 'trimmed');
	pg_assert_same('', $seller['terms_url'], 'an address the check refuses is not stored');
	pg_assert_same(255, mb_strlen($seller['seller_name'], 'UTF-8'), 'name cut at 255 characters');
	pg_assert_same('Kodpen', $seller['default_brand']);

	$too_long = 'https://shop.example/?q=' . str_repeat('a', 2000);
	pg_assert_same('', pg_product_feed_seller_from_input(array('terms_url' => $too_long))['terms_url'], 'over 2000 is refused, not cut');
	pg_assert_same('', pg_product_feed_seller_from_input(array())['seller_name'], 'missing keys read as empty');
}

// The g: children of each <item> of a Google XML feed, name => text (a
// repeated element as a list); the parse fails the test when the feed is not
// well-formed XML.
function product_feeds_test_xml_items($body)
{
	$previous = libxml_use_internal_errors(true);
	$xml = simplexml_load_string($body);
	libxml_use_internal_errors($previous);

	pg_assert_true($xml !== false, 'the feed parses as XML');

	if ($xml === false) {
		return array();
	}

	pg_assert_same('rss', $xml->getName());
	pg_assert_same('2.0', (string) $xml['version']);
	pg_assert_same('http://base.google.com/ns/1.0', (string) $xml->getDocNamespaces()['g']);

	$items = array();

	foreach ($xml->channel->item as $item) {
		$fields = array();

		foreach ($item->children('http://base.google.com/ns/1.0') as $name => $node) {
			$text = (string) $node;

			if (isset($fields[$name])) {
				$fields[$name] = array_merge((array) $fields[$name], array($text));
			} else {
				$fields[$name] = ($name === 'additional_image_link') ? array($text) : $text;
			}
		}

		$items[] = $fields;
	}

	return $items;
}

// What breaks XML in a product's name and description - an ampersand, an
// angle bracket, a CDATA end, control bytes, a broken UTF-8 byte - is
// written so the feed parses and the text comes back as it was (control
// bytes, which XML 1.0 cannot carry, left out).
function test_product_feeds_xml_text_escapes()
{
	$name = 'Masa & sandalye <10 kg> ]]> "iki" \'tek\'';
	$body = pg_product_feed_render('google_xml', array(
		product_feeds_test_item(array('title' => $name, 'full_description' => "<p>Ölçü &lt;40&gt; cm ]]&gt; R&amp;D \x01\x08\x1Fson</p>")),
	))['body'];

	$items = product_feeds_test_xml_items($body);

	pg_assert_same(1, count($items));
	pg_assert_same($name, $items[0]['title']);
	pg_assert_same('Ölçü <40> cm ]]> R&D son', $items[0]['description']);
	pg_assert_false(strpos($body, ']]>') !== false, 'no raw CDATA end in the file');

	pg_assert_same('a &amp; b &lt;c&gt; ]]&gt; &quot;d&quot; &apos;e&apos;', pg_product_feed_xml_text("a & b <c> ]]> \"d\" 'e'"));
	pg_assert_same('ab', pg_product_feed_xml_text("a\x00\x01\x0B\x1Fb"), 'control bytes left out');
	pg_assert_same("a\tb\nc", pg_product_feed_xml_text("a\tb\nc"), 'tab and line break are XML');
	pg_assert_same('x?(y', pg_product_feed_xml_text("x\xC3\x28y"), 'a broken byte is replaced as in the other formats, not fatal');
}

// The same products as google_tsv and google_xml carry the same fields and
// values: both come from pg_product_feed_google_row().
function test_product_feeds_xml_matches_tsv()
{
	$items = array(
		product_feeds_test_item(array('gtin' => '', 'mpn' => ''), array('gallery' => array('a.jpg', 'b,c.jpg'), 'sale_price' => 99900, 'group_id' => 7)),
		product_feeds_test_item(array('id' => '13', 'brand' => '', 'inventory_quantity' => '0')),
		product_feeds_test_item(array('id' => '14', 'image_name' => '')),
	);

	$tsv = pg_product_feed_render('google_tsv', $items);
	$xml = pg_product_feed_render('google_xml', $items, array('seller_name' => 'Kodpen Mağaza', 'seller_url' => 'https://shop.example/'));

	pg_assert_true($xml['ok']);
	pg_assert_same($tsv['count'], $xml['count']);
	pg_assert_same($tsv['skipped'], $xml['skipped']);

	$lines = explode("\n", rtrim($tsv['body'], "\n"));
	$columns = explode("\t", array_shift($lines));
	$parsed = product_feeds_test_xml_items($xml['body']);

	pg_assert_same(count($lines), count($parsed));

	foreach ($lines as $index => $line) {
		$expected = array();

		foreach (array_combine($columns, explode("\t", $line)) as $column => $value) {
			if ($value !== '') {
				$expected[$column] = ($column === 'additional_image_link') ? explode(',', $value) : $value;
			}
		}

		$row = $parsed[$index];
		ksort($expected);
		ksort($row);

		pg_assert_same($expected, $row, 'item ' . $index);
	}

	pg_assert_same(array('https://shop.example/a.jpg', 'https://shop.example/b%2Cc.jpg'), $parsed[0]['additional_image_link'], 'one element per gallery image');
	pg_assert_contains('<title>Kodpen Mağaza</title>', $xml['body']);
	pg_assert_contains('<link>https://shop.example/</link>', $xml['body']);
}

// The fourth format: its extension and content type, an empty catalog is
// still a channel, and a feed switched off is not built.
function test_product_feeds_xml_format()
{
	$formats = pg_product_feed_formats();

	pg_assert_same(array('extension' => 'xml', 'content_type' => 'application/xml; charset=utf-8'), $formats['google_xml']);
	pg_assert_same(PG_FUNCTIONS_DIR . '/data/feeds/google_xml.xml', pg_product_feed_path('google_xml'));
	pg_assert_same(pg_product_feed_columns('google_tsv'), pg_product_feed_columns('google_xml'), 'the fields of google_tsv');

	$empty = pg_product_feed_render('google_xml', array());

	pg_assert_true($empty['ok'], 'no seller name needed');
	pg_assert_same(array(), product_feeds_test_xml_items($empty['body']));

	$settings = pg_product_feed_settings_parse('{"formats":{"google_xml":{"enabled":0},"google_tsv":{"enabled":1}}}');

	pg_assert_same(0, $settings['formats']['google_xml']['enabled']);
	pg_assert_same(array('google_tsv'), pg_product_feed_formats_to_build($settings), 'a switched-off format is not built');

	$settings['formats']['google_xml']['enabled'] = 1;

	pg_assert_same(array('google_tsv', 'google_xml'), pg_product_feed_formats_to_build($settings));
	pg_assert_same(array('google_xml'), pg_product_feed_formats_to_build($settings, array('google_xml')));
}


// A work file a stopped build left behind is deleted once it is older than
// any build runs; a fresh one (a build still writing), the feeds themselves
// and other names stay.
function test_product_feeds_sweep_work()
{
	$folder = product_feeds_test_folder();
	$now = time();
	$old = $now - PG_PRODUCT_FEED_WORK_MAX_AGE - 60;

	$files = array(
		'openai_jsonl.jsonl.tmp-0123456789ab' => $old,
		'google_tsv.tsv.tmp-ba9876543210'     => $old,
		'google_xml.xml.tmp-aaaaaaaaaaaa'     => $now - 60,
		'google_tsv.tsv'                      => $old,
		'notes.tmp-keep'                      => $old,
	);

	foreach ($files as $name => $time) {
		file_put_contents($folder . '/' . $name, 'x');
		touch($folder . '/' . $name, $time);
	}

	pg_assert_same(2, pg_product_feed_sweep_work($folder, $now));
	pg_assert_false(is_file($folder . '/openai_jsonl.jsonl.tmp-0123456789ab'), 'old JSONL work file');
	pg_assert_false(is_file($folder . '/google_tsv.tsv.tmp-ba9876543210'), 'old TSV work file');
	pg_assert_true(is_file($folder . '/google_xml.xml.tmp-aaaaaaaaaaaa'), 'a build still writing');
	pg_assert_true(is_file($folder . '/google_tsv.tsv'), 'the feed');
	pg_assert_true(is_file($folder . '/notes.tmp-keep'), 'another name');
	pg_assert_same(0, pg_product_feed_sweep_work($folder . '/missing', $now), 'no folder');

	product_feeds_test_remove($folder);
}

// A book on pre-order is not in stock: Google asks for its day with it.
function test_product_feeds_preorder()
{
	$product = array('inventory' => '1', 'inventory_quantity' => '0', 'backorder' => '1', 'preorder' => '1', 'preorder_date' => '2099-03-15');

	pg_assert_same('2099-03-15', pg_product_feed_preorder_date($product, '2099-03-01'));
	pg_assert_same('', pg_product_feed_preorder_date($product, '2099-03-15'), 'its day has come');
	pg_assert_same('', pg_product_feed_preorder_date(array('inventory_quantity' => '4') + $product, '2099-03-01'), 'the stock came early');
	pg_assert_same('', pg_product_feed_preorder_date(array('inventory' => '0', 'inventory_quantity' => '0'), '2099-03-01'), 'not read before the upgrade');

	$item = array(
		'id' => '7', 'title' => 'Book', 'description' => 'Book', 'url' => 'https://example.com/book',
		'image_urls' => array('https://example.com/a.jpg'), 'price' => 1000, 'sale_price' => null, 'sale_window' => null, 'currency' => 'TRY',
		'availability' => 'backorder', 'preorder_date' => '2099-03-15', 'brand' => '', 'gtin' => '', 'mpn' => '', 'condition' => 'new',
		'category_path' => '', 'google_product_category' => '', 'group_id' => '', 'choices' => array(),
	);
	$row = pg_product_feed_google_row($item);

	pg_assert_same('preorder', $row['availability']);
	pg_assert_same(date('Y-m-d\TH:iO', strtotime('2099-03-15')), $row['availability_date']);
	pg_assert_contains("\tavailability_date\t", pg_product_feed_render('google_tsv', array($item))['body'], 'the day is written beside it');

	$openai = pg_product_feed_openai_row(array('brand' => 'Press') + $item, array('name' => 'Shop'));
	pg_assert_same('pre_order', $openai['availability']);

	$item['preorder_date'] = '';
	$row = pg_product_feed_google_row($item);
	pg_assert_same('in_stock', $row['availability'], 'a back order without a day, as before');
	pg_assert_false(isset($row['availability_date']));
}
