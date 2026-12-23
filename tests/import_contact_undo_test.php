<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that undoing an import keeps a contact something else holds by now:
 * a user account, an ERP account or an order (pg_import_unwrite_contact(),
 * includes/import/write_contact.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Undoes contacts 1 to 4 on a faked database: 1 is free, 2 is a user
// account's own, 3 is linked to an ERP account, 4 has an order.
function import_contact_undo_test_run()
{
	$functions = '';

	foreach (array('pg_contact_delete_refusal_list', 'pg_contact_delete_refusals', 'pg_import_unwrite_contact') as $name) {
		$functions .= pg_test_function_source($name) . "\n";
	}

	return pg_test_php_run('
$deleted = array();
function pg_schema_has($table) { return true; }
function pg_contact_heading_name($row) { return "Contact " . $row["id"]; }
function pg_audit_fetch_many($table, $ids) { return array(); }
function pg_audit_record_many($action, $table, $rows) {}
function db_item($sql) { preg_match("/id = \'(\d+)\'/", $sql, $m); return array("id" => $m[1], "first_name" => "", "last_name" => "", "company" => "", "email_address" => ""); }
function db_items($sql) {
	if (strpos($sql, "erp_accounts") !== false) { return (strpos($sql, "(3)") !== false) ? array(array("contact_id" => 3, "title" => "Dealer")) : array(); }
	return (strpos($sql, "(2)") !== false) ? array(array("contact_id" => 2, "username" => "member")) : array();
}
function db_value($sql) {
	if (strpos($sql, "FROM orders") !== false) { return (strpos($sql, "\'4\'") !== false) ? 1 : 0; }
	return (strpos($sql, "\'2\'") !== false) ? 1 : 0;
}
function db($sql) { if (preg_match("/^DELETE FROM contacts WHERE id = \'(\d+)\'/", $sql, $m)) { $GLOBALS["deleted"][] = (int) $m[1]; } return true; }
' . $functions . '
$answers = array();
foreach (array(1, 2, 3, 4) as $id) { $answers[$id] = pg_import_unwrite_contact($id); }
echo json_encode(array("answers" => $answers, "deleted" => $deleted));
');
}

function test_import_contact_undo_keeps_a_held_contact()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/import/write_contact.php');

	$run = import_contact_undo_test_run();

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array(
		'answers' => array(
			1 => true,
			2 => array('kept' => 'Contact 2'),
			3 => array('kept' => 'Contact 3'),
			4 => array('kept' => 'Contact 4'),
		),
		'deleted' => array(1),
	), $run);
}
