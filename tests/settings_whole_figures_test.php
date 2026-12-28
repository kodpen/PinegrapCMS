<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * The number boxes of Site Settings > Accounting and Updates and maintenance
 * refuse a figure past their limit instead of storing the limit
 * (pg_settings_figure_refusals()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_a_figure_past_its_limit_is_refused()
{
	$rules = array('days' => array('Days', 1, 30), 'keep' => array('Keep', 0, 9999));

	pg_assert_same(array(), pg_settings_figure_refusals(array('days' => '30', 'keep' => '0'), $rules));
	pg_assert_same(array('days', 'keep'), array_keys(pg_settings_figure_refusals(array('days' => '45', 'keep' => '-1'), $rules)));
	pg_assert_same(array('days'), array_keys(pg_settings_figure_refusals(array('days' => 'ten', 'keep' => '5'), $rules)));
	pg_assert_contains('30', pg_settings_figure_refusals(array('days' => '0'), $rules)['days']);
}

function test_an_empty_or_missing_box_is_left_to_the_save()
{
	pg_assert_same(array(), pg_settings_figure_refusals(array('days' => ' '), array('days' => array('Days', 1, 30), 'keep' => array('Keep', 0, 9))));
}

// An amount may carry a fraction, which the save rounds.
function test_an_amount_is_held_to_its_limit_too()
{
	$rules = array('amount' => array('Amount', 0, 1000, true));

	foreach (array('0', '999,50', '999.5', '1000') as $typed) {
		pg_assert_same(array(), pg_settings_figure_refusals(array('amount' => $typed), $rules), $typed);
	}

	foreach (array('1001', '-5', 'abc', '1e9') as $typed) {
		pg_assert_same(array('amount'), array_keys(pg_settings_figure_refusals(array('amount' => $typed), $rules)), $typed);
	}
}

// Every box the two saves would cut is in the list its save refuses by.
function test_the_two_saves_refuse_every_box_they_would_cut()
{
	foreach (array(
		'accounting'  => array('erp_default_due_days', 'erp_notify_collection_min', 'erp_notify_quote_expiry_days', 'erp_auto_invoice_min_total', 'erp_overdue_notify_days'),
		'maintenance' => array('backup_keep', 'ops_alert_error_rate', 'ops_alert_disk_percent', 'ops_alert_mail_failures', 'ops_alert_cert_days'),
	) as $pane => $fields) {
		$save = (string) file_get_contents(dirname(__DIR__) . '/pinegrap' . '/includes/settings/' . $pane . '.save.php');
		$from = strpos($save, 'pg_settings_figure_refusals(');

		pg_assert_true($from !== false, $pane);
		pg_assert_true($from < strpos($save, 'UPDATE config'), $pane . ' refuses before it writes');
		$loaded = strpos($save, '/includes/fn/settings_fields.php');
		pg_assert_true(($loaded !== false) && ($loaded < $from), $pane . ' loads the check it calls');

		foreach ($fields as $field) {
			pg_assert_true(preg_match("/'" . $field . "'\s*=> array\(lang\(/", $save) === 1, $field);
		}
	}
}
