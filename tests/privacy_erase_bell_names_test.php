<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The bell after an erasure: the lines of a receipt, of a quote a customer
 * answered, of a received WhatsApp message and of an e-mail that could not be
 * sent hold the person's name or address, and lose it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_export.php');

/**
 * What a step of the erasure says to the database, with stand-ins for the
 * db() family. The steps are declared once, in a namespace of their own.
 *
 * @param string $step
 * @param string $where
 * @return string[] empty when the step does not exist
 */
function _privacy_bell_names_said($step, $where)
{
	static $ready = false;

	$space = 'PgPrivacyBellNames';

	if (!$ready) {
		$ready = true;
		$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php'));
		$texts = array();

		foreach (array('_pg_privacy_erase_bell_titles', '_pg_privacy_erase_apply_erp_cash_transactions', '_pg_privacy_erase_apply_erp_quotes', '_pg_privacy_erase_apply_whatsapp_inbox', '_pg_privacy_erase_apply_mail_failed_bells') as $name) {
			if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match)) {
				$texts[] = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');", '', $match[0]);
			}
		}

		eval('namespace ' . $space . ';
			class said { public static $sql = array(); }
			function db($sql) { said::$sql[] = $sql; }
			function db_values($sql) { said::$sql[] = $sql; return array("4", "9"); }
			function pg_notification_delete($ids) { said::$sql[] = "bell gone " . implode(",", $ids); }
			function _pg_privacy_erase_write($table, $where, array $fields, $name) { said::$sql[] = "write " . $table . " " . $where; }
			' . implode("\n", $texts));
	}

	$function = $space . '\\' . $step;

	if (!function_exists($function)) {
		return array();
	}

	\PgPrivacyBellNames\said::$sql = array();
	call_user_func($function, $where, array(), array(), "Deleted customer");

	return \PgPrivacyBellNames\said::$sql;
}

function test_privacy_erasing_a_receipt_takes_the_name_out_of_its_bell_line()
{
	$said = _privacy_bell_names_said('_pg_privacy_erase_apply_erp_cash_transactions', "account_id IN ('7')");

	pg_assert_same(3, count($said), 'the ids, the bell, the receipts');
	pg_assert_contains("SET title = 'Deleted customer' WHERE (action IN ('erp_money'))", $said[1] ?? '');
	pg_assert_true(preg_match("/form_id\W+IN \('4', ?'9'\)/", $said[1] ?? '') === 1, 'of these receipts alone');
	pg_assert_same("write erp_cash_transactions account_id IN ('7')", $said[2] ?? '', 'the receipts last');
}

function test_privacy_erasing_a_quote_takes_the_name_out_of_every_answer_line()
{
	$said = _privacy_bell_names_said('_pg_privacy_erase_apply_erp_quotes', "account_id IN ('7')");

	pg_assert_contains("(action IN ('erp_quote_signed', 'erp_quote_declined', 'erp_quote_change'))", $said[1] ?? '');
	pg_assert_same("write erp_quotes account_id IN ('7')", $said[2] ?? '');

	// The same actions the notice of an answer is written with.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/quote_answers.php') . pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/alerts.php');
	preg_match_all("/erp_alert_quote_answered\(\\\$quote_id, (.*?)\);/", $source, $calls);
	preg_match_all("/'(erp_quote_[a-z]+)'/", implode(' ', $calls[1]), $actions);

	foreach (array_unique($actions[1]) as $action) {
		pg_assert_contains("'" . $action . "'", $said[1] ?? '', $action);
	}
}

function test_privacy_erasing_a_received_message_takes_its_bell_line_along()
{
	$said = _privacy_bell_names_said('_pg_privacy_erase_apply_whatsapp_inbox', "contact_id IN ('7')");

	pg_assert_contains("(action = 'whatsapp_message')", $said[1] ?? '');
	pg_assert_same('bell gone 4,9', $said[2] ?? '');
	pg_assert_same("write whatsapp_inbox contact_id IN ('7')", $said[3] ?? '');
}

function test_privacy_erasure_finds_the_unsent_mail_lines_by_the_address_they_show()
{
	$entry = pg_privacy_erase_tables()['mail_failed_bells'] ?? null;
	pg_assert_true(is_array($entry), 'the lines are an entry of the erasure');
	pg_assert_same(array('order_total' => 'emails'), $entry['find'] ?? null);
	pg_assert_same("(action = 'mail_failed')", $entry['where'] ?? null, 'no other line of the bell');
	pg_assert_true(isset(pg_privacy_erase_labels()['mail_failed_bells']), 'and has a name on the screen');

	pg_assert_same('bell gone 4,9', _privacy_bell_names_said('_pg_privacy_erase_apply_mail_failed_bells', "x")[1] ?? '', 'with the read marks');
}
