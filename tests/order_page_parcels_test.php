<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The parcels of the buyer's classic order page (page type "view order",
 * pg_order_page_parcels() and pg_order_page_parcels_html() of
 * includes/fn/order_page_facts.php): each is followed at the carrier and the
 * link saved on its own row, in the built-in layout and the custom one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

function test_order_page_parcel_follows_the_carrier_of_its_row()
{
	$parcels = pg_order_page_parcels(array(
		array('number' => '12345678901', 'carrier' => 'yurtici', 'tracking_url' => ''),
		array('number' => '1Z999AA10123456784', 'carrier' => '', 'tracking_url' => ''),
		array('number' => 'GM60511234500000001', 'carrier' => 'dhl', 'tracking_url' => 'https://parcels.example/GM605'),
		array('number' => '555', 'carrier' => 'Corner Courier', 'tracking_url' => ''),
	), 'UPS Ground', '');

	pg_assert_contains('yurticikargo.com', $parcels[0]['url'], 'the carrier saved for the parcel, not the shipping method\'s');
	pg_assert_same('Yurtiçi Kargo', $parcels[0]['carrier_name']);
	pg_assert_contains('ups.com', $parcels[1]['url'], 'no carrier on the row: the shipping method\'s');
	pg_assert_same('https://parcels.example/GM605', $parcels[2]['url'], 'the row\'s own link');
	pg_assert_same('Corner Courier', $parcels[3]['carrier_name'], 'a carrier typed by hand');
	pg_assert_same('', $parcels[3]['url'], 'and no link of another carrier');
}

function test_order_page_parcel_without_a_number_is_no_parcel()
{
	$parcels = pg_order_page_parcels(array(array('number' => ' ', 'carrier' => 'ups'), array('number' => '1Z999AA10123456784')), '', '');

	pg_assert_same(1, count($parcels));
	pg_assert_same('1Z999AA10123456784', $parcels[0]['number'], 'the list starts at 0');
	pg_assert_same(array(), pg_order_page_parcels(array(), 'UPS', ''));
}

function test_order_page_parcels_html()
{
	pg_assert_same('', pg_order_page_parcels_html(array()), 'no parcel, no heading');

	$one = pg_order_page_parcels_html(array(array('number' => 'A&1', 'carrier_name' => 'Corner <b>', 'url' => '')));
	pg_assert_contains(h(lang('Tracking Number')) . ': A&amp;1 (Corner &lt;b&gt;)', $one, 'escaped, not linked');
	pg_assert_same(false, strpos($one, '<a '), 'no link');

	$two = pg_order_page_parcels_html(array(
		array('number' => '1', 'carrier_name' => '', 'url' => 'https://parcels.example/?a=1&b=2'),
		array('number' => '2', 'carrier_name' => '', 'url' => ''),
	));
	pg_assert_contains(h(lang('Tracking Numbers')) . ': ', $two, 'the plural heading');
	pg_assert_contains('<a href="https://parcels.example/?a=1&amp;b=2" target="_blank" rel="noopener">1</a>, 2', $two);
}

// Both layouts take the whole rows; neither works a link out by itself.
function test_order_page_reads_whole_parcel_rows()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');
	$template = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/view_order.php');

	pg_assert_same(2, substr_count($page, 'pg_order_page_parcels(pg_shipment_rows('), 'the built-in and the custom layout');
	pg_assert_same(false, strpos($page, 'FROM shipping_tracking_numbers'), 'no query for the number alone');
	pg_assert_same(false, strpos($page, "'<div style=\"margin-bottom: .5em\">Tracking Number"), 'the heading is translated');
	pg_assert_same(false, strpos($page . $template, 'get_shipping_tracking_url('), 'no link from the shipping method alone');
	pg_assert_contains("h(\$shipping_tracking_number['url'])", $template);
	pg_assert_contains("h(\$shipping_tracking_number['carrier_name'] ", $template);
}

// A custom layout saved before keeps the old call; the converter reads both.
function test_order_page_parcels_convert_from_old_and_new_layouts()
{
	$loop = '<table><tr><td><?php foreach ($recipient[\'shipping_tracking_numbers\'] as $key => $shipping_tracking_number):?>%s<?php endforeach;?></td></tr></table>';
	$old = "<?php if( get_shipping_tracking_url(\$shipping_tracking_number['number'],\$recipient['shipping_method_code']) != '' ):?>"
		. "<a href=\"<?=get_shipping_tracking_url(\$shipping_tracking_number['number'],\$recipient['shipping_method_code'])?>\"><?=h(\$shipping_tracking_number['number'])?></a><?php endif;?>";
	$new = "<?php if (\$shipping_tracking_number['url'] != ''):?><a href=\"<?=h(\$shipping_tracking_number['url'])?>\"><?=h(\$shipping_tracking_number['number'])?></a><?php endif;?>"
		. "<?=h(\$shipping_tracking_number['carrier_name'] != '' ? '(' . \$shipping_tracking_number['carrier_name'] . ')' : '')?>";

	foreach (array('old' => $old, 'new' => $new) as $name => $piece) {
		$result = pg_layout_convert('view order', sprintf($loop, $piece), array('state' => pg_layout_convert_state('view order', array())));
		$json = json_encode($result['tree'], JSON_UNESCAPED_SLASHES);

		pg_assert_same(array(), array_column($result['dropped'], 'piece'), $name . ': nothing left out');
		pg_assert_contains('__tracking_link', $json, $name . ': the link');
		pg_assert_contains('__tracking_code', $json, $name . ': the number');
		pg_assert_same($name === 'new', strpos($json, '__tracking_company_name') !== false, $name . ': the carrier');
	}
}
