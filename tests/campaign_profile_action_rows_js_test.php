<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the campaign profile form's rows as the Action list changes
 * (change_email_campaign_profile_action() in assets/js/backend.src.js), run
 * in Node: the script shows the rows the server draws for the same action.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');

// The rows left open after each action is chosen in turn on one form; null
// when Node cannot run.
function campaign_profile_action_rows_js_test_run($actions)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_same(1, preg_match('/^function change_email_campaign_profile_action\(\) \{.*?^\}/ms', $source, $match), 'the function is found');

	$tmp = @tempnam(sys_get_temp_dir(), 'pgcp');

	if ($tmp === false) {
		return null;
	}

	file_put_contents($tmp, 'var open = {}, chosen = "";
function $(selector) {
	return {
		addClass: function () { open[selector] = true; return this; },
		removeClass: function () { delete open[selector]; return this; },
		prop: function () { return this; }
	};
}
$.each = function (map, fn) { Object.keys(map).forEach(function (key) { fn(key, map[key]); }); };
var document = { getElementById: function () { return { selectedIndex: 0, options: [{ value: chosen }] }; } };
' . $match[0] . '
console.log(JSON.stringify(' . json_encode($actions) . '.map(function (action) {
	chosen = action;
	change_email_campaign_profile_action();
	return Object.keys(open).sort();
})));');
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

function test_campaign_profile_action_rows_js_close_with_their_action()
{
	// Every action that opens a box or a picker, each followed by one that
	// opens another.
	$actions = array('credit_expiring', 'access_ending', 'email_campaign_sent', 'credit_issued', 'order_completed', 'order_shipped', 'subscription_renewed', 'order_delivered', 'booking_confirmed', 'product_ordered', 'calendar_event_reserved', 'custom_form_submitted', 'contact_group_joined', 'access_ending', 'credit_issued', 'calendar_event_reserved');
	$ids = array(
		'calendar_event_id'         => array('#calendar_event_id_row'),
		'custom_form_page_id'       => array('#custom_form_page_id_row'),
		'email_campaign_profile_id' => array('#email_campaign_profile_id_row'),
		'product_id'                => array('#product_id_row'),
		'contact_group_id'          => array('#contact_group_id_row'),
		'calendar_schedule'         => array('#schedule_period', '#schedule_base', '#schedule_base_help'),
		'standard_schedule'         => array('#standard_schedule_period_and_base'),
		'subscription_fields'       => array('#subscription_fields_row'),
		'shipment_fields'           => array('#shipment_fields_row'),
		'booking_fields'            => array('#booking_fields_row'),
		'credit_fields'             => array('#credit_fields_row'),
		'access_fields'             => array('#access_fields_row'),
		'access_schedule'           => array('#access_schedule_period_and_base'),
	);
	$open = campaign_profile_action_rows_js_test_run($actions);

	if ($open === null) {
		return;
	}

	foreach ($actions as $index => $action) {
		$expected = array();

		foreach (pg_email_campaign_profile_action_rows($action) as $row => $class) {
			if ($class === 'show') {
				$expected = array_merge($expected, $ids[$row]);
			}
		}

		sort($expected);
		pg_assert_same($expected, $open[$index], 'step ' . $index . ', ' . $action);
	}
}
