<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * POST /customers takes a customer known only by a phone number, by the rule
 * the contact screens and the Workspace ask (includes/fn/contact_identity.php)
 * and with the number written as the Workspace writes it. The handler runs in
 * a process of its own with the database replaced.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_identity.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

/**
 * What POST /customers does with these fields.
 *
 * @param array $params
 * @return array|null refused (the error's words, '' for none), sql (what was
 *                    asked of the database); null when PHP cannot be started
 */
function _api_customer_phone_only_run(array $params)
{
	return pg_test_php_run('$params = ' . var_export($params, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_ENTRY', true);
$GLOBALS['sql'] = array();
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function escape($value) { return addslashes((string) $value); }
function api_current_app() { return array('name' => 'App', 'api_key' => 'k', 'owner' => array('id' => 1, 'role' => 0, 'username' => 'admin')); }
function api_exec($sql) { $GLOBALS['sql'][] = $sql; }
function api_insert_id() { return 7; }
function api_row($sql) { $GLOBALS['sql'][] = $sql; return array(); }
function api_rows($sql) { $GLOBALS['sql'][] = $sql; return array(); }
function api_value($sql) { $GLOBALS['sql'][] = $sql; return null; }
function api_fail_validation($message, $field = '') { echo json_encode(array('refused' => $message, 'sql' => $GLOBALS['sql'])); exit; }
function api_dry_run_stop($verb, $object, $detail) { echo json_encode(array('refused' => '', 'sql' => $GLOBALS['sql'], 'written' => $GLOBALS['written'])); exit; }
function pg_contact_opt_in_sql($asked, $new, $answer) { return "opt_in = '0'"; }
function pg_contact_answered_sql() { return ''; }
function validate_email_address($email) { return true; }
require($pg_dir . '/includes/api/resources/customers.php');
$GLOBALS['written'] = implode(', ', api_customer_set_clauses($params));
api_customers_create($params);
PHP
	);
}

function test_api_customer_phone_alone_is_enough()
{
	$run = _api_customer_phone_only_run(array('phone' => ' +1 555  123 4567 '));

	if ($run === null) {
		return;
	}

	pg_assert_same('', $run['refused'] ?? json_encode($run), 'a phone number alone makes a customer');
	pg_assert_same("mobile_phone = '+1 555 123 4567'", $run['written'] ?? '', 'kept as it was typed, one space between its parts');
	pg_assert_same(array(), $run['sql'] ?? null, 'no contact is looked up by the number: as in the Workspace, the same number twice is two');
}

function test_api_customer_says_every_way_that_is_enough()
{
	foreach (array(array(), array('phone' => ' '), array('salutation' => 'Dr', 'city' => 'Oslo')) as $params) {
		$run = _api_customer_phone_only_run($params);

		if ($run === null) {
			return;
		}

		pg_assert_same(pg_contact_identity_message(), $run['refused'] ?? '', json_encode($params));
	}
}

function test_api_customer_phone_is_written_as_the_workspace_writes_it()
{
	// The field as ws_change_types() has it. The function is not called: it
	// keeps its first answer for the tests that run after this one.
	$field = array('text', 50, 'Mobile phone', 'mobile_phone');
	pg_assert_contains("'phone'           => array('text', 50, lang('Mobile phone'), 'mobile_phone')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php'));

	foreach (array(' +1 555  123 4567 ', "0555\t123\n45 67", '(555) 123-4567', '') as $number) {
		pg_assert_same(ws_change_value($field, $number), pg_contact_phone_text($number), json_encode($number));
	}
}

function test_api_customer_schema_says_the_rule()
{
	foreach (api_schema() as $route) {
		if ($route['id'] === 'customers.create') {
			pg_assert_contains('a phone number alone is enough', $route['description']);
			return;
		}
	}

	pg_assert_true(false, 'customers.create is in the schema');
}
