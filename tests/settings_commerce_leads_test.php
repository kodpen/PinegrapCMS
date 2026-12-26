<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Ecommerce, the lines that lead to what is set on another
 * screen (closed periods, rhythm settings, delivery problem settings): who
 * sees them and where they land; the units of measure as a pg-seg with its
 * help; the boxes of a number of days.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_rhythm_report.php');

function settings_commerce_leads_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_settings_commerce_leads_by_role()
{
	foreach (array(0 => true, 1 => true, 2 => true, 3 => false) as $role => $sees) {
		$may = pg_customer_rhythm_may_change(array('role' => $role));
		$rhythm = pg_commerce_settings_rhythm_lead($may, '/pinegrap');
		$delivery = pg_commerce_settings_delivery_lead($may, '/pinegrap');

		if ($sees) {
			pg_assert_same(2, substr_count($rhythm, '<a href="'), 'role ' . $role . ': the two rhythm links');
			pg_assert_same(1, substr_count($delivery, '<a href="'), 'role ' . $role . ': the delivery link');
		} else {
			pg_assert_same('', $rhythm . $delivery, 'role ' . $role . ': no line, no link');
		}
	}

	pg_assert_same('', pg_commerce_settings_rhythm_lead(pg_customer_rhythm_may_change(null), '/pinegrap'), 'nobody signed in: no line');
}

function test_settings_commerce_leads_land()
{
	$rhythm = pg_commerce_settings_rhythm_lead(true, '/a&b');

	pg_assert_contains('href="/a&amp;b/view_customer_report.php?part=rhythm#pg_closed_periods"', $rhythm, 'the closed periods, escaped');
	pg_assert_contains('href="/a&amp;b/view_customer_report.php?part=rhythm#pg_rhythm_settings_title"', $rhythm, 'the rhythm settings');
	pg_assert_false(strpos($rhythm, 'target=') !== false, 'in the same tab');
	pg_assert_same(2, substr_count($rhythm, ' data-pg-commerce-lead>'), 'marked for the script');
	pg_assert_contains('a[data-pg-commerce-lead]', pg_commerce_settings_reveal_script(), 'which loads the page anew when the dialog stands on it');
	pg_assert_contains('id="pg_closed_periods"', settings_commerce_leads_test_source('includes/fn/shop_closed_periods.php'), 'the first place is there');
	pg_assert_contains('id="pg_rhythm_settings_title"', settings_commerce_leads_test_source('includes/fn/customer_rhythm_report.php'), 'and the second');

	pg_assert_contains('href="/p/view_delivery_problems.php?settings=1"', pg_commerce_settings_delivery_lead(true, '/p'), 'the delivery screen, with its drawer named');
	pg_assert_contains('.has("settings")) { open(document.getElementById("delivery_problems_settings")); }', settings_commerce_leads_test_source('view_delivery_problems.php'), 'which opens it');
	pg_assert_contains("'delivery_problems_settings'", settings_commerce_leads_test_source('includes/fn/delivery_problems.php'), 'under that id');
}

function test_settings_commerce_leads_only_while_the_screens_answer()
{
	$pane = settings_commerce_leads_test_source('includes/settings/commerce.php');

	pg_assert_contains('$commerce_may_lead = pg_customer_rhythm_may_change($user);', $pane, 'the right of the screens themselves');
	pg_assert_contains('pg_commerce_settings_rhythm_lead($commerce_on && $commerce_may_lead && pg_customer_rhythm_ready(), ', $pane, 'store on, right, table');
	pg_assert_contains('pg_commerce_settings_delivery_lead($commerce_on && $commerce_may_lead && pg_delivery_tower_ready(), ', $pane, 'store on, right, table');
}

function test_settings_commerce_leads_units()
{
	$pane = settings_commerce_leads_test_source('includes/settings/commerce.php');

	pg_assert_contains("pg_commerce_settings_seg(lang('Units of measure'), 'ecommerce_metric_units'", $pane, 'a pg-seg as Recipient mode');
	pg_assert_contains("array('value' => '1', 'id' => 'ecommerce_metric_units_1'", $pane, 'value and id of metric kept');
	pg_assert_contains("array('value' => '0', 'id' => 'ecommerce_metric_units_0'", $pane, 'value and id of pounds kept');

	$options = array(array('value' => '1', 'id' => 'u_1', 'label' => 'A', 'on' => true));
	$helped = pg_commerce_settings_seg('Units', 'u', $options, 'Stored & shown');
	pg_assert_contains('<fieldset aria-describedby="u_help">', $helped, 'the help is read with the choice');
	pg_assert_contains('id="u_help">Stored &amp; shown</p>', $helped, 'the help, escaped');
	pg_assert_false(strpos(pg_commerce_settings_seg('Units', 'u', $options), '_help') !== false, 'none without a help');
}

function test_settings_commerce_leads_day_boxes()
{
	$return = settings_commerce_leads_test_source('includes/fn/return_period.php');

	foreach (array('return_legal_days', 'return_period_days') as $id) {
		pg_assert_same(1, preg_match('/<div class="pg-f-xs">\s+<label for="' . $id . '"/', $return), $id . ' is as wide as a number');
	}

	$proofs = settings_commerce_leads_test_source('includes/fn/order_proofs_reminder.php');
	pg_assert_same(1, preg_match('/<div class="pg-f-xs">\s+<label for="\' \. \$name/', $proofs), 'the proof reminders too');
}
