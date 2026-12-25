<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a marketplace account's Pricing tab and a listing's own price
 * (includes/fn/marketplace_pricing_settings.php): the posted tab read into
 * rule rows, whether a save changes the prices, the one-time requeue's
 * state, the strategies a marketplace offers and a listing's typed price.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php');

// The tab as posted with nothing touched.
function marketplace_pricing_settings_test_post($changes = array())
{
	return array_merge(array(
		'pr_percent' => '', 'pr_fixed' => '', 'pr_rounding' => 'none',
		'pr_try' => '1', 'pr_step' => '1,00', 'pr_margin' => '10', 'pr_grow' => '10',
	), $changes);
}

// The account row and the rules come out in the table's units: percents in
// hundredths, money in minor units, try first as robot 1, sending as 2.
function test_marketplace_pricing_settings_parse_units()
{
	$parsed = mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array(
		'pr_percent' => '12,5', 'pr_fixed' => '-3,90', 'pr_rounding' => '99', 'pr_try' => '',
		'pr_step' => '2,50', 'pr_margin' => '15', 'pr_grow' => '8',
		'pr_rule_scope' => array('c:7', 'b: Acme ', ''),
		'pr_rule_percent' => array('20', '-5', '9'),
		'pr_rule_fixed' => array('', '1', ''),
		'pr_rule_rounding' => array('whole', 'bogus', 'none'),
	)), array(7));

	pg_assert_same(array(), $parsed['errors'], 'no errors');
	pg_assert_same(3, count($parsed['rules']), 'account row and two rules; the empty row is dropped');

	$account = $parsed['rules'][0];
	pg_assert_same(MP_PRICING_SCOPE_ACCOUNT, $account['scope'], 'account first');
	pg_assert_same(1250, $account['percent'], 'percent');
	pg_assert_same(-390, $account['fixed'], 'fixed');
	pg_assert_same('99', $account['rounding'], 'rounding');
	pg_assert_same(MP_PRICING_ROBOT_ON, $account['robot'], 'try first off sends');
	pg_assert_same(250, $account['step'], 'step');
	pg_assert_same(1500, $account['min_margin'], 'margin');
	pg_assert_same(800, $account['grow_cap'], 'grow cap');

	pg_assert_same(array(MP_PRICING_SCOPE_CATEGORY, 7, '', 2000, 0, 'whole'), array(
		$parsed['rules'][1]['scope'], $parsed['rules'][1]['scope_id'], $parsed['rules'][1]['scope_key'],
		$parsed['rules'][1]['percent'], $parsed['rules'][1]['fixed'], $parsed['rules'][1]['rounding'],
	), 'category rule');
	pg_assert_same(array(MP_PRICING_SCOPE_BRAND, 0, 'Acme', -500, 100, 'none'), array(
		$parsed['rules'][2]['scope'], $parsed['rules'][2]['scope_id'], $parsed['rules'][2]['scope_key'],
		$parsed['rules'][2]['percent'], $parsed['rules'][2]['fixed'], $parsed['rules'][2]['rounding'],
	), 'brand rule, trimmed, unknown rounding as none');
}

// Empty boxes take the defaults; try first is on unless switched off.
function test_marketplace_pricing_settings_parse_defaults()
{
	$parsed = mp_pricing_settings_parse(array(), array());
	$account = $parsed['rules'][0];

	pg_assert_same(array(), $parsed['errors'], 'no errors');
	pg_assert_same(array(0, 0, 'none', MP_PRICING_ROBOT_TRY, 100, 1000, 1000), array(
		$account['percent'], $account['fixed'], $account['rounding'], $account['robot'],
		$account['step'], $account['min_margin'], $account['grow_cap'],
	), 'defaults');
	pg_assert_true(mp_pricing_settings_is_default($parsed['rules']), 'nothing typed is the default');
	pg_assert_false(mp_pricing_settings_is_default(mp_pricing_settings_parse(
		marketplace_pricing_settings_test_post(array('pr_try' => '')), array())['rules']), 'try first switched off');
	pg_assert_false(mp_pricing_settings_is_default(mp_pricing_settings_parse(
		marketplace_pricing_settings_test_post(array('pr_rule_scope' => array('b:Acme'))), array())['rules']), 'a rule');
}

// Out-of-range figures, an unknown category and a scope named twice are
// refused, each under its own field.
function test_marketplace_pricing_settings_parse_refuses()
{
	$parsed = mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array(
		'pr_percent' => '-95', 'pr_step' => '0', 'pr_margin' => '95',
		'pr_rule_scope' => array('c:8', 'b:acme', 'b:ACME '),
	)), array(7));

	foreach (array('pr_percent', 'pr_step', 'pr_margin', 'pr_rule_0', 'pr_rule_2') as $field) {
		pg_assert_true(isset($parsed['errors'][$field]), $field);
	}

	pg_assert_false(isset($parsed['errors']['pr_rule_1']), 'the first of two brands stands');
}

// A save changes the prices when a price-moving figure of any rule changes,
// a rule comes or goes, the margin moves or the robot starts or stops
// sending, or Grow while winning's limit moves while it sends; its step,
// its limit while Try first is on and a brand's case do not.
function test_marketplace_pricing_settings_changed()
{
	$before = mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array(
		'pr_percent' => '5', 'pr_rule_scope' => array('b:Acme'), 'pr_rule_percent' => array('10'),
	)), array())['rules'];

	$same = mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array(
		'pr_percent' => '5,00', 'pr_step' => '3', 'pr_grow' => '5',
		'pr_rule_scope' => array('b:ACME'), 'pr_rule_percent' => array('10'),
	)), array())['rules'];

	pg_assert_false(mp_pricing_settings_changed($before, $same), 'the robot\'s step, limit and brand case only');

	// While the robot sends, its price goes out in place of the rules'
	// (mp_repricer_send_price()): switching it to or from sending moves the
	// price of every listing it set.
	$sending = mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array(
		'pr_percent' => '5', 'pr_try' => '', 'pr_rule_scope' => array('b:Acme'), 'pr_rule_percent' => array('10'),
	)), array())['rules'];

	pg_assert_true(mp_pricing_settings_changed($before, $sending), 'Try first switched off: the robot starts sending');
	pg_assert_true(mp_pricing_settings_changed($sending, $before), 'Try first switched on: the rules\' price goes out again');
	// While it sends, Grow while winning's limit holds the robot's price at
	// send time (mp_repricer_bound()): a lower limit moves a price over it,
	// which nothing else would send again.
	$sending_capped = mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array(
		'pr_percent' => '5', 'pr_try' => '', 'pr_grow' => '5', 'pr_rule_scope' => array('b:Acme'), 'pr_rule_percent' => array('10'),
	)), array())['rules'];

	pg_assert_true(mp_pricing_settings_changed($sending, $sending_capped), 'the limit changed while the robot sends');

	pg_assert_true(mp_pricing_settings_changed(array(), $before), 'rules where there were none');
	pg_assert_true(mp_pricing_settings_changed($before, array()), 'every rule gone');

	foreach (array(
		'percent' => array('pr_percent' => '6'),
		'margin' => array('pr_margin' => '12'),
		'rule rounding' => array('pr_rule_rounding' => array('90')),
		'rule gone' => array('pr_rule_scope' => array()),
		'rule added' => array('pr_rule_scope' => array('b:Acme', 'b:Other'), 'pr_rule_percent' => array('10', '1')),
	) as $label => $change) {
		$after = mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array_merge(array(
			'pr_percent' => '5', 'pr_rule_scope' => array('b:Acme'), 'pr_rule_percent' => array('10'),
		), $change)), array())['rules'];

		pg_assert_true(mp_pricing_settings_changed($before, $after), $label);
	}
}

// The requeue's state: a change marks the account from its first listing;
// a step moves it on, a pass through drops it, and a step of a pass the
// person changed the rules again during leaves the new mark alone.
function test_marketplace_pricing_requeue_state()
{
	$state = mp_pricing_requeue_mark(array(), 4, 1000);
	pg_assert_same(array('4' => array('after' => 0, 'at' => 1000)), $state, 'marked');

	$state = mp_pricing_requeue_step($state, 4, 1000, 250, false);
	pg_assert_same(array('4' => array('after' => 250, 'at' => 1000)), $state, 'moved on');

	$again = mp_pricing_requeue_mark($state, 4, 1200);
	pg_assert_same(array('4' => array('after' => 0, 'at' => 1200)), $again, 'a new change starts over');
	pg_assert_same($again, mp_pricing_requeue_step($again, 4, 1000, 500, true), 'an older pass leaves the new mark');

	pg_assert_same(array(), mp_pricing_requeue_step($state, 4, 1000, 500, true), 'through');
	pg_assert_same(array('9' => array('after' => 0, 'at' => 5)),
		mp_pricing_requeue_step(array('9' => array('after' => 0, 'at' => 5)), 4, 1000, 1, true), 'another account kept');
}

// Win and Grow while winning need a buybox read: Trendyol only; n11 and the
// rest offer Fixed alone, and a strategy they cannot do falls back to it.
function test_marketplace_pricing_strategies()
{
	pg_assert_same(array(MP_PRICING_STRATEGY_FIXED, MP_PRICING_STRATEGY_WIN, MP_PRICING_STRATEGY_GROW),
		array_keys(mp_pricing_strategies('trendyol')), 'trendyol');
	pg_assert_same(array(MP_PRICING_STRATEGY_FIXED), array_keys(mp_pricing_strategies('n11')), 'n11');
	pg_assert_same(MP_PRICING_STRATEGY_FIXED, mp_pricing_listing_parse('', '2', 'n11')['strategy'], 'n11 grow refused to fixed');
	pg_assert_same(MP_PRICING_STRATEGY_WIN, mp_pricing_listing_parse('', '1', 'trendyol')['strategy'], 'win');
	pg_assert_same(MP_PRICING_STRATEGY_FIXED, mp_pricing_listing_parse('', 'x', 'trendyol')['strategy'], 'junk');
}

// A listing's own price: empty is by the rules (0), a typed one in minor
// units, a negative or absurd one refused.
function test_marketplace_pricing_listing_own_price()
{
	pg_assert_same(0, mp_pricing_listing_parse('', '0', 'n11')['own_price'], 'empty');
	pg_assert_same(12990, mp_pricing_listing_parse('129,90', '0', 'n11')['own_price'], 'decimal comma');
	pg_assert_same(123456, mp_pricing_listing_parse('1.234,56', '0', 'n11')['own_price'], 'thousands');
	pg_assert_same('', mp_pricing_listing_parse('129,90', '0', 'n11')['error'], 'no error');
	pg_assert_true(mp_pricing_listing_parse('-5', '0', 'n11')['error'] !== '', 'negative');
	pg_assert_true(mp_pricing_listing_parse('0', '0', 'n11')['error'] !== '', 'zero typed');
	pg_assert_true(mp_pricing_listing_parse('99999999', '0', 'n11')['error'] !== '', 'too large');
}

// The step's unit: an amount (0, minor units, at least 1) or a percent (1,
// hundredths, 0.01 to 10.00), read on the account's row.
function test_marketplace_pricing_settings_step_unit()
{
	$amount = mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array('pr_step' => '0,01')), array());
	pg_assert_same(array(), $amount['errors'], 'one minor unit');
	pg_assert_same(array(MP_PRICING_STEP_AMOUNT, 1), array($amount['rules'][0]['step_unit'], $amount['rules'][0]['step']), 'amount');

	$percent = mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array('pr_step_unit' => 'percent', 'pr_step' => '2,5')), array());
	pg_assert_same(array(), $percent['errors'], 'percent in range');
	pg_assert_same(array(MP_PRICING_STEP_PERCENT, 250), array($percent['rules'][0]['step_unit'], $percent['rules'][0]['step']), 'percent');
	pg_assert_false(mp_pricing_settings_is_default($percent['rules']), 'a percent step is not the default');

	foreach (array('0', '10,01', '-1') as $typed) {
		$refused = mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array('pr_step_unit' => 'percent', 'pr_step' => $typed)), array());
		pg_assert_true(isset($refused['errors']['pr_step']), 'percent ' . $typed);
	}

	pg_assert_same(MP_PRICING_STEP_AMOUNT, mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array('pr_step_unit' => 'x')), array())['rules'][0]['step_unit'], 'junk unit');
}

// A step in minor units from the price it moves from: an amount as it is, a
// percent of that price rounded, never under one minor unit.
function test_marketplace_pricing_step_amount()
{
	pg_assert_same(100, mp_pricing_step(12990, 100, MP_PRICING_STEP_AMOUNT), 'amount');
	pg_assert_same(1, mp_pricing_step(12990, 0, MP_PRICING_STEP_AMOUNT), 'amount at least 1');
	pg_assert_same(325, mp_pricing_step(12990, 250, MP_PRICING_STEP_PERCENT), '2.5% of 129.90 is 3.2475');
	pg_assert_same(1, mp_pricing_step(10, 100, MP_PRICING_STEP_PERCENT), 'percent at least 1');
	pg_assert_same(5, mp_pricing_step(1000, 50, MP_PRICING_STEP_PERCENT), '0.5% of 10.00');
}

// A listing's row save sends it again when what goes out changes: a typed
// price, or a strategy switched while the robot holds a price for it (Win
// or Grow while winning to Fixed sends the rules' price again, Fixed to
// Win the robot's). A strategy alone with no robot price waits for the
// robot's next pass.
function test_marketplace_pricing_listing_moves()
{
	$before = array('own_price' => 0, 'strategy' => MP_PRICING_STRATEGY_WIN, 'robot_price' => 9400);

	pg_assert_true(mp_pricing_listing_moves($before, 0, MP_PRICING_STRATEGY_FIXED), 'Win to Fixed with a robot price');
	pg_assert_true(mp_pricing_listing_moves($before, 0, MP_PRICING_STRATEGY_GROW), 'Win to Grow with a robot price');
	pg_assert_true(mp_pricing_listing_moves($before, 12990, MP_PRICING_STRATEGY_WIN), 'a price typed');
	pg_assert_false(mp_pricing_listing_moves($before, 0, MP_PRICING_STRATEGY_WIN), 'nothing changed');

	$fresh = array('own_price' => 0, 'strategy' => MP_PRICING_STRATEGY_FIXED, 'robot_price' => 0);

	pg_assert_false(mp_pricing_listing_moves($fresh, 0, MP_PRICING_STRATEGY_WIN), 'Fixed to Win, nothing set yet: the robot\'s pass');
	pg_assert_true(mp_pricing_listing_moves(array('own_price' => 12990) + $fresh, 0, MP_PRICING_STRATEGY_FIXED), 'a typed price cleared');
}

// A box holding words, not a number, is refused under its field instead
// of being stored as zero; a percent sign or a currency sign typed after
// the number is fine.
function test_marketplace_pricing_settings_parse_refuses_words()
{
	$parsed = mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array(
		'pr_percent' => 'ten', 'pr_fixed' => 'abc', 'pr_margin' => '1o',
		'pr_rule_scope' => array('b:Acme', 'b:Other', 'b:Third'),
		'pr_rule_percent' => array('x', '5%', ''),
		'pr_rule_fixed' => array('', '', 'five'),
	)), array());

	foreach (array('pr_percent', 'pr_fixed', 'pr_margin', 'pr_rule_0', 'pr_rule_2') as $field) {
		pg_assert_true(isset($parsed['errors'][$field]), $field);
	}

	pg_assert_false(isset($parsed['errors']['pr_rule_1']), 'a percent sign after the number');
	pg_assert_same(500, $parsed['rules'][2]['percent'], '5% reads 5');

	$signs = mp_pricing_settings_parse(marketplace_pricing_settings_test_post(array(
		'pr_percent' => '-12,5 %', 'pr_fixed' => "10,00\u{00A0}₺",
	)), array());

	pg_assert_same(array(), $signs['errors'], 'signs after the number');
	pg_assert_same(-1250, $signs['rules'][0]['percent']);
	pg_assert_same(1000, $signs['rules'][0]['fixed']);
}

// A tax zone's rate, or the Tax switch, moves every price sent with tax
// inside: the account is asked for once, the first sight only remembers, and
// an account paused meanwhile is found when it sends again.
function test_marketplace_pricing_requeue_on_shop_tax()
{
	pg_assert_same('18.000', mp_pricing_tax_key(array('enabled' => true, 'zone_rate' => '18.000')), 'the zone rate');
	pg_assert_same('18.000', mp_pricing_tax_key(array('enabled' => true, 'zone_rate' => 18.0)), 'whatever its type');
	pg_assert_same('none', mp_pricing_tax_key(array('enabled' => true, 'zone_rate' => false)), 'country in no zone');
	pg_assert_same('0.000', mp_pricing_tax_key(array('enabled' => true, 'zone_rate' => 0)), 'a zone at 0');
	pg_assert_same('', mp_pricing_tax_key(array('enabled' => false, 'zone_rate' => false)), 'tax off');

	list($moved, $known) = mp_pricing_tax_moved(null, array('4', '7'), '18.000');
	pg_assert_same(array(), $moved, 'first sight sends nothing');

	list($moved, $known) = mp_pricing_tax_moved($known, array('4'), '20.000');
	pg_assert_same(array(4), $moved, 'the rate went to 20');

	list($moved, $known) = mp_pricing_tax_moved($known, array('4', '7'), '20.000');
	pg_assert_same(array(7), $moved, 'the paused account is found when it is back, the other is not sent twice');

	list($moved, $known) = mp_pricing_tax_moved(json_decode(json_encode($known), true), array('4', '7'), '20.000');
	pg_assert_same(array(), $moved, 'nothing changed');
}

// A category in the Recycle Bin is no longer offered for a rule. One a rule
// already names stays, with the bin said beside it, so the rule can be read
// and taken off: it still prices the products listed in that category.
function test_mp_pricing_settings_category_names_leave_out_the_bin()
{
	$rows = array(
		array('id' => 1, 'name' => 'Shop', 'parent_id' => 0, 'recycled' => 0),
		array('id' => 2, 'name' => 'Clocks', 'parent_id' => 1, 'recycled' => '0'),
		array('id' => 3, 'name' => 'Winter Sale', 'parent_id' => 1, 'recycled' => '1'),
		array('id' => 4, 'name' => 'Lamps', 'parent_id' => 3, 'recycled' => '1'),
	);

	pg_assert_same(array(1 => 'Shop', 2 => 'Shop › Clocks'), mp_pricing_settings_category_names($rows, array()), 'the live ones');
	pg_assert_same(
		array(1 => 'Shop', 2 => 'Shop › Clocks', 4 => 'Shop › Winter Sale › Lamps (' . lang('In the Recycle Bin') . ')'),
		mp_pricing_settings_category_names($rows, array('4')),
		'and one a rule names');
	pg_assert_same(array(5 => 'Old'), mp_pricing_settings_category_names(array(array('id' => 5, 'name' => 'Old', 'parent_id' => 0)), array()), 'a site without the bin');
}
