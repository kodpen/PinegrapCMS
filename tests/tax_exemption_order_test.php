<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "No certificate on file" (includes/fn/tax_exemption_order.php):
 * which order reads it, and that the list, the export, the API and View
 * Order all ask the one condition. The condition runs over SQLite in
 * tests/helpers/tax_exemption_order_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_exemption_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

function _tax_exemption_order_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_exemption_order_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_tax_exemption_order_which_orders_have_none()
{
	pg_assert_same(array(
		'taxed' => 0,
		'exempt, no contact' => 1,
		'exempt, contact gone' => 1,
		'exempt, contact null' => 1,
		'reverse charge' => 0,
		'open cart' => 0,
		'state, last day' => 0,
		'state, day after' => 1,
		'another state' => 1,
		'everywhere' => 0,
		'whole country' => 0,
		'another country' => 1,
		'by the billing address' => 0,
		'counter, the shop\'s place' => 0,
		'counter, not the billing address' => 1,
		'ended and live' => 0,
	), _tax_exemption_order_run()['bare']);
}

function test_tax_exemption_order_certificates_agree_with_the_mark()
{
	$run = _tax_exemption_order_run();

	foreach ($run['certificates'] as $name => $numbers) {
		pg_assert_same($run['bare'][$name], ($numbers === array()) ? 1 : 0, $name);
	}

	pg_assert_same(null, $run['column']['taxed']);
	pg_assert_same(null, $run['column']['reverse charge']);
	pg_assert_same(null, $run['column']['open cart']);
	pg_assert_same(1, $run['column']['another state']);
	pg_assert_same(0, $run['column']['everywhere']);
	pg_assert_same(null, $run['certificates']['taxed'], 'a taxed order has no answer');
	pg_assert_same(null, $run['certificates']['reverse charge'], 'nor a reverse charge');
	pg_assert_same(array('TX-1'), $run['certificates']['state, last day']);
	pg_assert_same(array('NEW'), $run['certificates']['ended and live'], 'the one that held on the order\'s day');
	pg_assert_same(count($run['certificates']), $run['queries'], 'one query an order');
}

function test_tax_exemption_order_before_the_upgrade()
{
	pg_assert_same(array('(1 = 0)', null), _tax_exemption_order_run()['before'], 'no table: no mark and no answer');
}

function test_tax_exemption_order_quick_filter()
{
	$label = h(lang('No certificate on file'));

	pg_assert_contains('quick=no_certificate">' . $label . ' <span class="pg-seg-count pg-tabular">2<', pg_order_list_quick_html('', array('n_no_certificate' => 2)));
	pg_assert_contains('is-active" aria-current="true" href="view_orders.php?quick=no_certificate"', pg_order_list_quick_html('no_certificate', array('n_no_certificate' => 0)), 'while it is on');
	pg_assert_false(strpos(pg_order_list_quick_html('', array('n_no_certificate' => 0)), 'no_certificate') !== false, 'not offered where no order needs it');
}

function test_tax_exemption_order_figures_of_the_list()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list_figures.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list_late_counts.php');

	$cell = function ($bare, $n) {
		return array('bucket' => 'a', 'in_status' => '1', 'in_type' => '1', 'awaiting' => '0', 'proof' => '0', 'no_certificate' => $bare, 'stage' => '0', 'n' => $n, 'total' => $n * 100, 'refunded' => 0, 'other_currency' => 0);
	};
	$cells = array($cell('1', '2'), $cell('0', '5'));

	pg_assert_same(2, pg_order_list_figures($cells, '')['quick']['n_no_certificate'], 'the count of the filter');
	$on = pg_order_list_figures($cells, 'no_certificate');
	pg_assert_same(array(2, 200, 7), array($on['n'], $on['total'], $on['quick']['n_all']), 'the list while the filter is on');

	$late = 'hidden href="view_orders.php?quick=no_certificate';
	pg_assert_contains($late, pg_order_list_quick_late_html('', array('n_all' => 9), 'abc', true), 'hidden until one is counted');
	pg_assert_false(strpos(pg_order_list_quick_late_html('no_certificate', array('n_all' => 9), 'abc', true), $late) !== false, 'shown while it is on');
}

function test_tax_exemption_order_mark_on_the_list()
{
	$pill = pg_pill(lang('No certificate on file'), 'amber');

	pg_assert_contains($pill, pg_order_list_status_html(array('status' => 'complete', 'no_certificate' => '1'), false));
	pg_assert_false(strpos(pg_order_list_status_html(array('status' => 'complete', 'no_certificate' => '0'), false), $pill) !== false);
	pg_assert_false(strpos(pg_order_list_status_html(array('status' => 'complete'), false), $pill) !== false, 'a list that did not ask');
}

function test_tax_exemption_order_export_column()
{
	$look = array('billing' => array(), 'currency' => false);
	pg_assert_false(in_array('certificate_on_file', pg_order_export_order_headings($look), true), 'no exempt order in the file');

	$headings = pg_order_export_order_headings($look + array('include_tax' => true, 'certificate' => true));
	pg_assert_same('certificate_on_file', end($headings), 'every other column keeps its place');

	pg_assert_same('no', pg_order_certificate_word(array('no_certificate' => '1')));
	pg_assert_same('yes', pg_order_certificate_word(array('no_certificate' => '0')));
	pg_assert_same('', pg_order_certificate_word(array('no_certificate' => null)));
}

function test_tax_exemption_order_on_file()
{
	pg_assert_same(true, pg_order_certificate_on_file(array('no_certificate' => '0')));
	pg_assert_same(false, pg_order_certificate_on_file(array('no_certificate' => '1')));
	pg_assert_same(null, pg_order_certificate_on_file(array('no_certificate' => null)), 'not exempt, a reverse charge or a cart');
	pg_assert_same(null, pg_order_certificate_on_file(array('tax_exempt' => '1')), 'a site before the upgrade');
	pg_assert_same('boolean?', api_order_schema()['certificate_on_file']);
}
