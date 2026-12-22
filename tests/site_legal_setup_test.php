<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the legal settings a "Describe it" run writes after its save
 * (includes/fn/site_legal.php): the KVKK notice page and the checkout's
 * Terms Page for a page made in the design or chosen on the plan screen,
 * the editor's after-save post (assets/js/style_designer.src.js) run in
 * Node, the "Later" rows kept for the set-up card, and the checkout's two
 * terms boxes (terms, agree_terms) agreeing in submit_order.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_legal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey.php');

function _site_legal_setup_plan_rows()
{
	return pg_site_legal_plan(array(
		array('key' => 'kvkk', 'status' => 'missing', 'answer' => 'make', 'name' => 'Aydınlatma', 'address' => 'aydinlatma'),
		array('key' => 'terms', 'status' => 'missing', 'answer' => 'page', 'page' => 9),
		array('key' => 'cookies', 'status' => 'missing', 'answer' => 'later'),
		array('key' => 'seller', 'status' => 'missing', 'answer' => 'later'),
	));
}

// The kit's answer names a made page by its draft tab and a chosen one by
// its id; the Terms Page goes on the kit's checkout tab; "Later" sets nothing.
function test_site_legal_setup_rows_made_and_chosen()
{
	$tabs = array('legal_kvkk' => 'new1_3', 'checkout' => 'new1_2', 'login' => 'new1_1');
	pg_assert_same(array(
		array('key' => 'kvkk', 'page' => 'tab:new1_3', 'on' => ''),
		array('key' => 'terms', 'page' => '9', 'on' => 'tab:new1_2'),
	), pg_site_legal_set_rows(_site_legal_setup_plan_rows(), $tabs));
	pg_assert_same(array('cookies', 'seller'), pg_site_legal_later_keys(_site_legal_setup_plan_rows()));

	$made = pg_site_legal_plan(array(array('key' => 'terms', 'status' => 'missing', 'answer' => 'make', 'name' => '', 'address' => '')));
	pg_assert_same(array(array('key' => 'terms', 'page' => 'tab:t9', 'on' => '')), pg_site_legal_set_rows($made, array('legal_terms' => 't9')), 'no kit checkout: the site\'s first');

	$later = pg_site_legal_plan(array(array('key' => 'kvkk', 'status' => 'missing', 'answer' => 'later')));
	pg_assert_same(array(), pg_site_legal_set_rows($later, array('legal_kvkk' => 'x')), '"Later" sets nothing');
}

// The server takes only rows whose pages have ids: a tab not saved yet, an
// unknown key and a repeat are dropped.
function test_site_legal_setup_clean()
{
	pg_assert_same(array(
		array('key' => 'kvkk', 'page' => 41, 'on' => 0),
		array('key' => 'terms', 'page' => 9, 'on' => 40),
	), pg_site_legal_set_clean(array(
		array('key' => 'kvkk', 'page' => '41', 'on' => '7'),
		array('key' => 'kvkk', 'page' => '42', 'on' => ''),
		array('key' => 'terms', 'page' => '9', 'on' => '40'),
		array('key' => 'privacy', 'page' => '5', 'on' => ''),
	)));
	pg_assert_same(array(), pg_site_legal_set_clean(array(array('key' => 'kvkk', 'page' => 'tab:new1', 'on' => ''))), 'an unsaved tab waits');
	pg_assert_same(array(), pg_site_legal_set_clean(array(array('key' => 'terms', 'page' => '9', 'on' => 'tab:new2'))), 'so does an unsaved checkout');
	pg_assert_same(array(), pg_site_legal_set_clean('x'));
}

// Each setting is written for its page, the KVKK page on config and the
// Terms Page on the checkout page's row; a gone page writes nothing.
function test_site_legal_setup_writes_each_setting()
{
	$set = array(array('key' => 'kvkk', 'page' => 41, 'on' => 0), array('key' => 'terms', 'page' => 9, 'on' => 40));
	$site = array('pages' => array(41 => 'aydinlatma', 9 => 'satis-kosullari'), 'kvkk_column' => true, 'kvkk_on' => true,
		'checkout' => array('table' => 'express_order_pages', 'id' => 40));
	$plan = pg_site_legal_settings_plan($set, array(), $site);

	pg_assert_same(array(
		"UPDATE config SET ecommerce_kvkk_page_id = '41', last_modified_timestamp = UNIX_TIMESTAMP()",
		"UPDATE express_order_pages SET terms_page_id = '9' WHERE page_id = '40'",
	), $plan['writes']);
	pg_assert_same(array('kvkk', 'terms'), array_column($plan['items'], 'key'));
	pg_assert_same(array('/aydinlatma', '/satis-kosullari'), array_column($plan['items'], 'line'));

	$off = pg_site_legal_settings_plan($set, array(), array('kvkk_on' => false) + $site);
	pg_assert_same('warning', $off['items'][0]['tone'], 'the notice switch off: the line says where to switch it on');

	$gone = pg_site_legal_settings_plan($set, array(), array('pages' => array(41 => ''), 'checkout' => null) + $site);
	pg_assert_same(array(), $gone['writes'], 'a gone page and no checkout page write nothing');

	$old = pg_site_legal_settings_plan($set, array(), array('kvkk_column' => false) + $site);
	pg_assert_same(array("UPDATE express_order_pages SET terms_page_id = '9' WHERE page_id = '40'"), $old['writes'], 'no column yet: no KVKK write');
}

// "Later" writes no setting: its rows are listed and kept for the card.
function test_site_legal_setup_later_writes_nothing()
{
	$plan = pg_site_legal_settings_plan(array(), array('cookies', 'seller'), array('pages' => array(), 'kvkk_column' => true));
	pg_assert_same(array(), $plan['writes']);
	pg_assert_same(array('later_cookies', 'later_seller'), array_column($plan['items'], 'key'));
	pg_assert_same(array('warning', 'warning'), array_column($plan['items'], 'tone'));

	$json = pg_site_legal_later_stored('{"purpose":"shop","hidden":["team"]}', array('cookies', 'nope', 'cookies'));
	pg_assert_same(array('purpose' => 'shop', 'hidden' => array('team'), 'legal_later' => array('cookies')), json_decode($json, true), 'the row keeps its keys');
}

// The card names a later row while the site still lacks it.
function test_site_legal_setup_later_on_the_card()
{
	$rows = pg_site_legal_rows(array('data' => true, 'shop' => true), array('pages' => array(3 => 'cerez-politikasi'), 'kvkk' => 0, 'terms' => 0, 'documents' => true));
	pg_assert_same(array(pg_site_legal_names()['seller']), pg_site_legal_later_left(array('cookies', 'seller'), $rows), 'a cookie page made since drops out');

	$facts = array('kvkk_text' => true, 'consent_enabled' => true, 'legal_documents' => true);
	pg_assert_same('done', pg_launch_journey_rule('legal', $facts, 'shop')['state']);
	$rule = pg_launch_journey_rule('legal', $facts + array('legal_later' => array('Seller Information')), 'shop');
	pg_assert_same(array('todo', 'legal_later'), array($rule['state'], $rule['reason']));
	pg_assert_contains('Seller Information', pg_launch_journey_step_line(array('key' => 'legal') + $rule, array('legal_later' => array('Seller Information'))));
	pg_assert_same('done', pg_launch_journey_rule('legal', $facts + array('legal_later' => array()), 'shop')['state'], 'none left: done');

	// The card's reader loads the address fold pg_site_legal_match() uses.
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/launch_journey_site.php');
	$plan = strpos($src, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');");
	pg_assert_true($plan !== false && $plan < strpos($src, 'pg_site_legal_later_left('), 'site_plan.php is loaded before the legal rows are read');
}

// The editor's after-save post, run in Node: a made page's tab becomes the
// id the save gave it, a chosen page goes as it is, a tab still unsaved
// waits for the next save, and "Later" goes once with no setting.
function test_site_legal_setup_after_save_in_node()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($src, '    function _sdSiteLegalAfterSave(');
	pg_assert_true($start !== false, 'the after-save function is there');
	$end = strpos($src, "\n    }\n", $start);
	$fn = substr($src, $start, $end - $start + 7);
	pg_assert_contains('_sdSiteLegalAfterSave(_legalMap, !!res.data.redirect_url)', $src, 'called after the tabs took the save in');
	pg_assert_contains('_legal.then(function () { setTimeout(function () { window.location.href = res.data.redirect_url; }, 400); });', $src, 'a first save\'s redirect waits for it');

	$js = 'var posts = [], shown = [], carried = [];
var _pgApiPost = function (sub, body) { posts.push([sub, body]); return Promise.resolve({ status: "success", items: [{ label: "KVKK Notice Page", line: "/aydinlatma" }, { label: "Cookie Policy", line: "later", tone: "warning" }] }); };
var _sdShowSaveMessages = function (w, n) { shown.push([w, n]); };
var _sdCarrySaveMessagesAdd = function (w, n) { carried.push([w, n]); };
var _sdSiteLegalSet = { set: [{ key: "kvkk", page: "tab:new1_3", on: "" }, { key: "terms", page: "9", on: "tab:new1_2" }], later: ["cookies"] };
' . $fn . '
var states = [];
_sdSiteLegalAfterSave({ new1_3: 41 }, true).then(function () {
  states.push(_sdSiteLegalSet);
  return _sdSiteLegalAfterSave({ new1_2: 40 }, false);
}).then(function () {
  states.push(_sdSiteLegalSet);
  return _sdSiteLegalAfterSave({}, false);
}).then(function () {
  _sdSiteLegalSet = { set: [], later: ["seller"] };
  return _sdSiteLegalAfterSave({}, false);
}).then(function () {
  console.log(JSON.stringify({ posts: posts, states: states, shown: shown.length, carried: carried }));
});';
	$file = tempnam(sys_get_temp_dir(), 'pglegalset') . '.js';
	file_put_contents($file, $js);
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $lines));
	$r = json_decode(implode("\n", $lines), true);
	if (!is_array($r)) {
		return;
	}

	pg_assert_same(array('site_legal_setup', array('set' => array(array('key' => 'kvkk', 'page' => '41', 'on' => '')), 'later' => array('cookies'))), $r['posts'][0], 'the made page goes with its new id; the unsaved checkout waits');
	pg_assert_same(array('set' => array(array('key' => 'terms', 'page' => '9', 'on' => 'tab:new1_2')), 'later' => array()), $r['states'][0], 'the waiting row stays, later sent once');
	pg_assert_same(array('site_legal_setup', array('set' => array(array('key' => 'terms', 'page' => '9', 'on' => '40')), 'later' => array())), $r['posts'][1], 'the chosen page goes on the checkout page saved next');
	pg_assert_same(null, $r['states'][1], 'nothing left');
	pg_assert_same(3, count($r['posts']), 'a save with nothing left posts nothing');
	pg_assert_same(array('site_legal_setup', array('set' => array(), 'later' => array('seller'))), $r['posts'][2], '"Later" alone posts no setting');
	pg_assert_same(array(array(array('Cookie Policy: later'), array('KVKK Notice Page: /aydinlatma'))), $r['carried'], 'over a redirect the lines are carried');
}

// A designer checkout draws agree_terms: with a Terms Page set, an order
// passes with either box ticked and is refused with neither.
function test_site_legal_setup_checkout_terms_boxes_agree()
{
	$eo = '<form><input class="form-check-input" type="checkbox" name="agree_terms" id="agree_terms" value="1" required><button name="submit_purchase_now"></button></form>';
	pg_assert_true(pg_checkout_terms_drawn($eo), 'the designer box counts as drawn');
	pg_assert_true(pg_checkout_terms_drawn('<input type="checkbox" name="terms" value="1">'));
	pg_assert_false(pg_checkout_terms_drawn('<input type="checkbox" name="my_terms" value="1">'));

	$session = array('terms_drawn' => array(40 => true));
	pg_assert_true(pg_checkout_terms_required('satis-kosullari', 40, $session), 'the Terms Page set: asked');
	pg_assert_true(pg_checkout_terms_agreed(null, '1'), 'passes with agree_terms');
	pg_assert_true(pg_checkout_terms_agreed('1', null), 'passes with terms');
	pg_assert_false(pg_checkout_terms_agreed('', null), 'refused with neither');
	pg_assert_false(pg_checkout_terms_agreed(array('1'), ' '), 'an array or a blank is no agreement');

	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_contains("pg_checkout_terms_agreed(\$liveform->get_field_value('terms'), \$liveform->get_field_value('agree_terms'))", $src, 'submit_order.php takes either box');
	$cart = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	pg_assert_same(2, substr_count($cart, 'pg_checkout_terms_note($_eo_page_id, $form_html);'), 'the express order widget notes its draw on both paths');
}

// A page the owner set between the plan and the save is kept and named: the
// run writes over no setting that points at a page of the site.
function test_site_legal_setup_keeps_what_was_set_since()
{
	$set = array(array('key' => 'kvkk', 'page' => 41, 'on' => 0), array('key' => 'terms', 'page' => 9, 'on' => 0));
	$site = array('pages' => array(41 => 'aydinlatma', 9 => 'satis-kosullari'), 'kvkk_column' => true, 'kvkk_on' => true,
		'checkout' => array('table' => 'express_order_pages', 'id' => 40), 'now' => array('kvkk' => 'our-notice', 'terms' => 'our-terms'));
	$plan = pg_site_legal_settings_plan($set, array('cookies'), $site);

	pg_assert_same(array(), $plan['writes'], 'neither setting is written over');
	pg_assert_same(array('kvkk', 'terms', 'later_cookies'), array_column($plan['items'], 'key'));
	pg_assert_contains('/our-notice', $plan['items'][0]['line']);
	pg_assert_same('warning', $plan['items'][1]['tone']);

	$one = pg_site_legal_settings_plan($set, array('cookies'), array('now' => array('kvkk' => 'our-notice', 'terms' => '')) + $site);
	pg_assert_same(1, count($one['writes']), 'the other one is written');
	pg_assert_same(array('terms', 'kvkk', 'later_cookies'), array_column($one['items'], 'key'), 'an item a write first, in the writes\' order');
}

// The Terms Page is a setting of each checkout page: one the site's checkout
// already has goes on the checkout page this design makes as well.
function test_site_legal_setup_found_terms_go_on_the_new_checkout()
{
	$rows = pg_site_legal_plan(array(
		array('key' => 'terms', 'status' => 'found', 'answer' => '', 'page' => 98),
		array('key' => 'kvkk', 'status' => 'found', 'answer' => '', 'page' => 5),
		array('key' => 'returns', 'status' => 'found', 'answer' => '', 'page' => 6),
	));

	pg_assert_same(array(array('key' => 'terms', 'page' => '98', 'on' => 'tab:new1_2')), pg_site_legal_set_rows($rows, array('checkout' => 'new1_2')));
	pg_assert_same(array(), pg_site_legal_set_rows($rows, array()), 'no new checkout: the site\'s own is as it was');
	pg_assert_same(array(), pg_site_legal_later_keys($rows));

	$kit = pg_site_legal_kit(array('pages' => array(), 'kit_parts' => array('shop')), $rows, array());
	pg_assert_same(array(array(), array('shop'), array()), array($kit['pages'], $kit['kit_parts'], $kit['legal_later']), 'nothing is made or left for a found row');
}
