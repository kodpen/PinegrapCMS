<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-document actions on many selected invoices: a document the action
 * does not take uses no place of the calls a press makes, so pressing again
 * with the same selection reaches the documents behind the first ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php';

function test_erp_edoc_bulk_second_press_goes_on()
{
	$sent = array();
	$check = function ($id) use (&$sent) {
		return isset($sent[$id]) ? 'already sent' : null;
	};
	$call = function ($id) use (&$sent) {
		if ($id === 2) {
			return array('success' => false, 'error' => 'no tax number');
		}

		$sent[$id] = true;

		return array('success' => true, 'error' => '');
	};

	$first = erp_edoc_bulk_run(range(1, 7), 3, $check, $call);
	pg_assert_same(array(1, 2, 3), $first['asked']);
	pg_assert_same(2, $first['done']);
	pg_assert_same(array(2 => 'no tax number'), $first['failed']);
	pg_assert_same(array(4, 5, 6, 7), $first['left']);

	$second = erp_edoc_bulk_run(range(1, 7), 3, $check, $call);
	pg_assert_same(array(2, 4, 5), $second['asked'], 'the sent ones use no place');
	pg_assert_same(array('already sent' => array(1, 3)), $second['skipped']);
	pg_assert_same(array(6, 7), $second['left']);
}

function test_erp_edoc_bulk_poll_reaches_every_document()
{
	pg_assert_same(array(1, 2, 3), erp_edoc_bulk_poll_order(array(1, 2, 3), array()), 'the order of the list');
	pg_assert_same(array(3, 2, 1), erp_edoc_bulk_poll_order(array(1, 2, 3), array(1 => 90, 2 => 50)), 'not asked yet, then asked longest ago');
	pg_assert_contains('erp_edoc_bulk_run($bulk_ids, $bulk_limit', (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_invoices.php'));
}
