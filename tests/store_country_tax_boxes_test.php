<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A store outside Turkey is asked for no Turkish tax or company number: the
 * shipping method API's carrier_tax_number, the visual editor's tax number
 * box of a new checkout, account profile and billing form, and the MERSİS
 * box of the Marketing Messages settings. A store in Turkey keeps each.
 * /create account of the Workspace has its own cases in
 * workspace_command_create_account_event_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function store_country_tax_boxes_test_run($country, $numbers = array())
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/store_country_tax_boxes_run.php') . ' ' . escapeshellarg($country) . ' ' . escapeshellarg(json_encode($numbers)) . ' 2>&1');
	$marker = strrpos($output, '@@RESULT@@');
	$result = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);
	pg_assert_true(is_array($result), 'the run answers: ' . substr($output, 0, 800));

	return $result;
}

// The API takes what the shipping method screen's box holds.
function test_store_country_tax_boxes_carrier_number()
{
	$long = 'DE 123 456 789 / 12';
	$run = store_country_tax_boxes_test_run('DE', array('DE123456789', $long, '12-3456789', ' DE1 ', '', str_repeat('1', 32), str_repeat('1', 33), 'DE_123'));
	pg_assert_same(array('DE123456789', $long, '12-3456789', 'DE1', '', str_repeat('1', 32)), array_slice($run['carrier'], 0, 6), 'kept as the carrier prints it');
	pg_assert_same(array('carrier_tax_number', 'carrier_tax_number is longer than the 32 characters accepted.'), $run['carrier'][6], 'too long');
	pg_assert_same(array('carrier_tax_number', 'A tax number holds letters, digits, spaces, dots, dashes and slashes.'), $run['carrier'][7], 'a character no number has');
	pg_assert_contains('maxlength="32"', $run['field'], 'the screen\'s box is as wide');

	$run = store_country_tax_boxes_test_run('TR', array('1234567890', '123 456 789', 'abc', '10000000146', '734.512.8907'));
	pg_assert_same(array('1234567890', '123456789', '', '10000000146'), array_slice($run['carrier'], 0, 4), 'Turkey: digits, as before');
	pg_assert_same(array('carrier_tax_number', 'carrier_tax_number is longer than the 11 characters accepted.'), $run['carrier'][4], 'and the refusal of before');
	pg_assert_contains('maxlength="11"', $run['field'], 'the screen\'s box is as wide');
}

// The route and the Workspace's card let through the longest number any
// store takes; the handler asks the store's country.
function test_store_country_tax_boxes_carrier_schema()
{
	$found = 0;

	foreach (api_schema() as $route) {
		if (!in_array($route['id'], array('store.shipping_methods.create', 'store.shipping_methods.update'), true)) {
			continue;
		}

		foreach ($route['params'] as $param) {
			if ($param['name'] === 'carrier_tax_number') {
				$found++;
				pg_assert_same(32, $param['max_length'], $route['id']);
				pg_assert_contains('Turkish store', $param['description'], $route['id'] . ' says whose rule it is');
			}
		}
	}

	pg_assert_same(2, $found, 'both writes');
}

// The box as the live page draws it (_eo_fit_tax_number_field()).
function test_store_country_tax_boxes_editor()
{
	pg_assert_same(array('width' => 11, 'hint' => ''), store_country_tax_boxes_test_run('TR')['box'], 'Turkey: the digits box');
	pg_assert_same(array('width' => 20, 'hint' => 'Your tax number; an EU VAT id with its country prefix, for example DE123456789.'), store_country_tax_boxes_test_run('DE')['box'], 'the EU: a VAT id');
	pg_assert_same(array('width' => 20, 'hint' => 'Your tax number, printed on the invoice.'), store_country_tax_boxes_test_run('US')['box'], 'elsewhere: a tax number');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_same(1, substr_count($js, "'[0-9]{10,11}'"), 'one digits pattern');
	pg_assert_contains("_sdTaxNumberBox().digits ? { name: 'pattern', value: '[0-9]{10,11}' } : null", $js, 'of a Turkish store alone');
	pg_assert_same(2, preg_match_all("~'tax_number', \\{ colCss: 'col-sm-6', attrs: [^\\n]*_sdTaxNumberBox\\(\\)\\.width~", $js), 'the account profile and billing boxes are as wide');
}

// The script's own reading of the config, run by node where there is one.
function test_store_country_tax_boxes_editor_script()
{
	if (!trim((string) @shell_exec('command -v node 2>/dev/null'))) {
		return;
	}

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($js, 'function _sdTaxNumberBox()');
	pg_assert_true($start !== false, 'the reader is there');
	$function = substr($js, (int) $start, strpos($js, "\n    }\n", (int) $start) + 7 - (int) $start);
	$run = 'function _sdT(t) { return t; } var regionData; ' . $function
		. ' var out = [null, {}, { country_words: { tax_number: { width: 11, hint: "" } } }, { country_words: { tax_number: { width: 20, hint: "x" } } }]'
		. '.map(function (d) { regionData = d; return _sdTaxNumberBox(); }); console.log(JSON.stringify(out));';
	$out = json_decode((string) shell_exec('node -e ' . escapeshellarg($run)), true);
	$turkish = array('width' => '11', 'hint' => '11 digits for a person, 10 for a company.', 'digits' => true);
	pg_assert_same(array($turkish, $turkish, $turkish, array('width' => '20', 'hint' => 'x', 'digits' => false)), $out, 'without a config the digits box, as before');
}

// The MERSİS box: Turkey, or a number kept already.
function test_store_country_tax_boxes_mersis()
{
	foreach (array('TR' => true, 'DE' => false, 'US' => false) as $country => $shown) {
		$run = store_country_tax_boxes_test_run($country);
		pg_assert_same($shown, strpos($run['sms_empty'], 'name="sms_mkt_mersis"') !== false, $country . ', none kept');
		pg_assert_contains('value="0123456789012345"', $run['sms_kept'], $country . ', a kept number is shown');
		pg_assert_contains('name="sms_mkt_trade_name"', $run['sms_empty'], $country . ': the trade name');
		pg_assert_contains('name="sms_mkt_label"', $run['sms_empty'], $country . ': the type label');
		pg_assert_same($shown, strpos($run['missing'], 'MERSİS') !== false, $country . ': the refusal names what the card asks');
	}

	// A card without the box posts none; the trade name alone is an identity.
	$decision = pg_sms_marketing_settings_decide(array('sms_msg_card' => '1', 'sms_mkt_trade_name' => 'Acme GmbH', 'sms_mkt_label' => ''), pg_sms_marketing_normalize(null));
	pg_assert_same(array(), $decision['marks']);
	pg_assert_same("Sale\nAcme GmbH\n" . pg_sms_marketing_label_default(), pg_sms_marketing_text('Sale', $decision['marketing']), 'no empty number in the message');
}
