<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product features the Music Artist, School and Museum design
 * templates carry (includes/design_templates/pinegrap-music.php,
 * pinegrap-school.php, pinegrap-museum.php): the shop's reference price
 * line, favourites and parcel lookup of the music template, the sample
 * events of the three calendars, the school tour booked online, and the
 * map of the school and the museum.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

// A template read in a process of its own with the shop on or off: the
// constant is fixed for the length of a process.
function _test_msm_with_shop($id, $on)
{
	if (!function_exists('exec')) {
		return null;
	}
	$file = tempnam(sys_get_temp_dir(), 'pgt');
	file_put_contents($file, "<?php\n"
		. "define('PG_TEST_RUNNER', true);\n"
		. "define('ECOMMERCE', " . ($on ? 'true' : 'false') . ");\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. '$tpl = _pg_tpl_include(' . var_export(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $id . '.php', true) . ");\n"
		. "echo json_encode(\$tpl);\n");
	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	$tpl = json_decode(implode("\n", $out), true);
	pg_assert_same(0, $code, "$id loads: " . substr(implode("\n", $out), 0, 300));
	return is_array($tpl) ? $tpl : null;
}

// Every price of a template's own product cards has the reference line
// after it, in a box left out while the product has none.
function _test_msm_reference_lines($id, $min)
{
	$cards = 0;
	foreach (_tpl_threads_tpl($id)['widgets'] as $key => $w) {
		if (!is_array($w['tree']) || !isset($w['config']['regionType']) || $w['config']['regionType'] !== 'catalog_listing') {
			continue;
		}
		$prices = 0;
		$paired = 0;
		foreach (_tpl_threads_nodes($w['tree']) as $box) {
			if (_tpl_threads_binding($box, 'text') === '__price_formatted') $prices++;
			$kids = isset($box['children']) && is_array($box['children']) ? array_values($box['children']) : array();
			if (count($kids) !== 2 || _tpl_threads_binding($kids[0], 'text') !== '__price_formatted') {
				continue;
			}
			$paired++;
			pg_assert_contains('pg-hide-if-empty', $kids[1]['props']['cssClass'], "$id $key: the line goes when empty");
			pg_assert_same(array('__reference_label', '__reference_price'), array(
				_tpl_threads_binding($kids[1]['children'][0], 'text'),
				_tpl_threads_binding($kids[1]['children'][1], 'text'),
			), "$id $key: the label, then the amount");
		}
		pg_assert_same($prices, $paired, "$id $key: a reference line beside every price");
		$cards += $paired;
	}
	pg_assert_true($cards >= $min, "$id: its own cards carry the line ($cards)");
}

function test_music_cards_show_the_reference_price_and_the_heart()
{
	_test_msm_reference_lines('pinegrap-music', 2);
	$w = _tpl_threads_tpl('pinegrap-music')['widgets'];
	foreach (array('merch_catalog', 'gift_card_catalog') as $key) {
		pg_assert_same(1, substr_count(json_encode($w[$key]['tree']), '"catalog_wishlist"'), "$key: one heart a card");
	}
}

// The Favourites page comes with the shop and stays out of search; its
// links are written only while the shop is on.
function test_music_favourites_and_parcel_lookup_come_with_the_shop()
{
	$tpl = _tpl_threads_tpl('pinegrap-music');
	pg_assert_same(array('forms', 'calendars', 'commerce', 'tickets'), pg_design_template_features($tpl), 'Publish switches the shop on');
	$page = _tpl_threads_page($tpl, 'favourites');
	pg_assert_true($page !== null, 'a Favourites page');
	if ($page === null) return;
	pg_assert_same('ecommerce', $page['requires'], 'the page comes with the shop');
	pg_assert_true(!empty($page['noindex']) && empty($page['search']) && empty($page['sitemap']), 'out of search and the sitemap');
	$w = $tpl['widgets']['wishlist'];
	pg_assert_same('wishlist', pg_sw_widget_kind($w['config']), 'the Favourites widget');
	pg_assert_same('ecommerce', $w['requires'], 'with the shop');
	pg_assert_same('{{tab:merch}}', $w['config']['shop_page_id'], 'an empty list leads to the merch');
	pg_assert_same('{{tab:login}}', $w['config']['login_page_id'], 'a visitor may sign in to keep it');

	foreach (array(true, false) as $on) {
		$shop = _test_msm_with_shop('pinegrap-music', $on);
		if ($shop === null) return;
		$footer = json_encode($shop['shared']['footer']['tree']);
		$say = $on ? 'the shop on' : 'the shop off';
		foreach (array('{{page:merch}}', '{{page:favourites}}', 'track_shipment.php') as $needle) {
			pg_assert_same($on, strpos($footer, $needle) !== false, "$say: $needle in the footer");
		}
		pg_assert_same($on, strpos(json_encode($shop['widgets']['my_account']['tree']), '__my_account_wishlist_url') !== false, "$say: Favourites in My Account");
	}
}

// The calendars start with sample events, on days a fixed name fits.
function _test_msm_sample_events($id)
{
	$tpl = _tpl_threads_tpl($id);
	pg_assert_true(isset($tpl['events']), "$id: sample events");
	if (!isset($tpl['events'])) return;
	pg_assert_same(array(), pg_design_template_events_problems($tpl), "$id: the key holds");
	pg_assert_true(count($tpl['events']['items']) >= 3, "$id: a few events");
	foreach ($tpl['events']['items'] as $item) {
		pg_assert_false((bool)preg_match('/(Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)day|weekend|spring|summer|autumn|winter/i', $item['name'] . ' ' . $item['description']),
			"$id {$item['name']}: names no day or season");
	}
}

function test_music_sample_events()
{
	_test_msm_sample_events('pinegrap-music');
}
