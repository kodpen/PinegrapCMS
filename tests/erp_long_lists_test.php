<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for ERP lists longer than the screen draws: the cheques and notes
 * list keeps the newest closed ones and says when it is cut.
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

require_once PG_FUNCTIONS_DIR . '/includes/erp/cheques.php';

// The open ones come first, soonest due first. A closed one is read for its
// recent past: with the oldest first, a cut list lost every closed cheque of
// the last years.
function test_erp_cheques_list_keeps_the_newest_closed_ones()
{
	$sql = erp_cheque_order_sql();
	$open = "c.status IN ('portfolio', 'deposited', 'given')";

	pg_assert_same(0, strpos($sql, '(' . $open . ') DESC'), 'the open ones first');
	pg_assert_contains('IF(' . $open . ', c.due_date, NULL) ASC', $sql, 'the open ones by the soonest due');
	pg_assert_contains('c.due_date DESC, c.id DESC', $sql, 'the closed ones by the latest due');
}

function test_erp_cheques_list_says_when_it_is_cut()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_cheques.php');

	pg_assert_contains("'limit' => \$list_limit + 1", $source, 'one more is asked for');
	pg_assert_contains('erp_cheque_count(', $source, 'the matching ones are counted');
	pg_assert_contains("' . \$output_cut_note . '", $source, 'the line stands under the list');
}
