<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shop's open screens show what an assistant has just changed
 * (docs/memory/ui/open-screen-join.md): which lists and forms joined, and
 * that the save of each writes over nothing nobody typed. The offer editor
 * and the Catalog Manager answer the listener by an object of their own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/gift_card_form.php');
require_once(__DIR__ . '/open_screen_follows_test.php');

function test_open_shop_screens_joined()
{
	foreach (array(
		'product_builder.php' => "'records' => 'product_group'", 'view_folders.php' => 'data-pg-records="product_group product"',
		'view_offers.php' => "'records' => 'offer'", 'includes/fn/gift_card_list.php' => "'records' => 'gift_card'",
		'edit_product_group.php' => "pg_record_form_attributes('product_group', ", 'includes/templates/edit_offer.php' => "pg_record_form_attributes('offer', ",
		'edit_gift_card.php' => "pg_record_form_attributes('gift_card', ",
	) as $file => $joined) {
		pg_assert_contains($joined, preg_replace('/\s+=>\s+/', ' => ', file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)), $file);
	}
}

function open_shop_offer($change = array())
{
	return array(
		'offer' => $change + array('id' => 4, 'code' => 'SPRING', 'description' => 'Ten percent off', 'enabled' => 1, 'require_code' => 1, 'period' => 'range',
			'start_date' => '2027-03-01', 'end_date' => '2027-03-31', 'only_apply_best_offer' => 0, 'scope' => 'order', 'multiple_recipients' => 0,
			'upsell' => array('enabled' => 0, 'message' => '', 'trigger_subtotal' => 0, 'trigger_quantity' => 0, 'button_label' => '', 'page_id' => 0)),
		'conditions' => array(array('type' => 'subtotal', 'amount' => 25000)),
		'actions' => array(),
	);
}

function test_open_offer_save_keeps_what_nobody_changed()
{
	$opened = _pg_offer_opened(_pg_offer_validate(open_shop_offer())['clean']);
	$stored = open_shop_offer(array('description' => 'Twenty percent off', 'enabled' => 0, 'end_date' => '2027-04-30'));
	$stored['conditions'][0]['amount'] = 50000;

	// Only the code was typed, on a screen drawn before the change.
	$request = open_shop_offer(array('code' => 'SPRING27')) + array('opened' => $opened);
	$kept = _pg_offer_keep_unchanged($request, $stored);
	pg_assert_same(array('SPRING27', 'Twenty percent off', 0, '2027-04-30'),
		array($kept['offer']['code'], $kept['offer']['description'], $kept['offer']['enabled'], $kept['offer']['end_date']), 'the typed code, and the rest as it is stored');
	pg_assert_same(50000, $kept['conditions'][0]['amount'], 'the amount a cart must reach');

	// One of the dates typed: both are the person's, they only mean something together.
	$request = open_shop_offer(array('start_date' => '2027-03-05')) + array('opened' => $opened);
	$kept = _pg_offer_keep_unchanged($request, $stored);
	pg_assert_same(array('2027-03-05', '2027-03-31'), array($kept['offer']['start_date'], $kept['offer']['end_date']));

	$request = open_shop_offer() + array('opened' => $opened);
	$request['conditions'][0]['amount'] = 10000;
	pg_assert_same(10000, _pg_offer_keep_unchanged($request, $stored)['conditions'][0]['amount'], 'an amount typed here is written');

	unset($request['opened']);
	pg_assert_same($request, _pg_offer_keep_unchanged($request, $stored), 'a page opened before the digests existed is written as posted');
	pg_assert_same(array('opened' => $opened) + $request, _pg_offer_keep_unchanged(array('opened' => $opened) + $request, false), 'a new or deleted offer');
}

function test_open_gift_card_keeps_a_date_nobody_typed()
{
	pg_assert_same('2028-01-31', pg_gift_card_form_expiration_kept('2027-12-15', '2027-12-15', '2028-01-31'), 'set meanwhile');
	pg_assert_same('0000-00-00', pg_gift_card_form_expiration_kept('2027-12-15', '2027-12-15', '0000-00-00'));
	pg_assert_same('2028-01-31', pg_gift_card_form_expiration_kept('', '0000-00-00', '2028-01-31'));
	pg_assert_same('2027-06-01', pg_gift_card_form_expiration_kept('2027-06-01', '2027-12-15', '2028-01-31'), 'typed here');
	pg_assert_same('2027-12-15', pg_gift_card_form_expiration_kept('2027-12-15', null, '2028-01-31'), 'a form without the opened date');
}

function test_open_screen_with_an_editor_of_its_own()
{
	$editor = "var took = 0, left = 0, typed = false; live.pgRecordScreen = {typed: function () { return typed; }, follow: function (page) { took++; return !!page && window.can !== false; }, gone: function () { left++; }};\n";
	$tell = " await tell([{kind: 'product', id: 12}]); ";
	$print = 'console.log(JSON.stringify(Object.assign(out(), {took: took, left: left})));';
	$got = open_screen_follows_form($editor . $tell . $print);

	if ($got === null) {
		return;
	}

	pg_assert_same(array(1, 1, array()), array($got['took'], count($got['said']), $got['lines']), 'nothing typed: the editor takes the page as it is now');

	$got = open_screen_follows_form($editor . 'typed = true;' . $tell . $tell . $print);
	pg_assert_same(array(0, 0, array(array('alert', 'This record has changed.', 3))), array($got['took'], $got['fetched'], $got['lines']), 'typed: one line and nothing taken');

	$got = open_screen_follows_form($editor . 'window.can = false;' . $tell . $print);
	pg_assert_same(array(1, 0), array(count($got['lines']), count($got['said'])), 'an editor that cannot take it says so');

	$got = open_screen_follows_form($editor . "await tell([{kind: 'product', id: 12, gone: true}]); " . $print);
	pg_assert_same(array(1, 0, 'This record was deleted or put in the Recycle Bin.'), array($got['left'], $got['took'], $got['lines'][0][1]));

	$got = open_screen_follows_form("var heard = []; live.pgRecordsList = {again: function (ids, gone) { heard.push([ids, gone]); }}; await tell([{kind: 'product', id: 12, gone: true}]); console.log(JSON.stringify(Object.assign(out(), {list: heard})));");
	pg_assert_same(array(array(array('12'), array('12'))), $got['list'], 'a list of another kind is told the ids');
}
