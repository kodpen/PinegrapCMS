<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an e-document connection moved to another company of the
 * provider (erp_edoc_credentials_save(), includes/erp/edoc/registry.php): the
 * customer cards read in the earlier company are set aside, so no invoice
 * carries their codes, and a card read again comes back with its link.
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

// Two linked cards of the old company; $steps runs and leaves what it saw in $out.
function erp_edoc_company_changed_run($steps)
{
	return pg_test_php_run(<<<'PHP'
require $pg_dir . '/../tests/helpers/sqlite.php';
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);
class db { public static $con = null; }
$pdo = pg_test_sqlite();
$changed = 0;
// SQLite has no INSERT ... SET.
function db_q($sql) { global $pdo, $changed;
	if (preg_match('/^INSERT INTO (\w+) SET/', $sql, $into)) {
		preg_match_all("/(\w+) = ('(?:[^']|'')*')/", $sql, $set);
		$sql = 'INSERT INTO ' . $into[1] . ' (' . implode(', ', $set[1]) . ') VALUES (' . implode(', ', $set[2]) . ')';
	}
	$query = $pdo->query($sql); $changed = $query->rowCount(); return $query; }
function erp_query($sql) { return db_q($sql); }
function erp_db_error() { return ''; }
function db_items($sql) { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function waf_table_has_column($table, $column) { return true; }
function encrypt_string_with_iv($text) { return array(base64_encode($text), 'iv'); }
function decode_ssl_keys($cipher, $iv) { return base64_decode($cipher); }
$pdo->exec("CREATE TABLE erp_edoc_providers (id INTEGER PRIMARY KEY, provider, is_active INTEGER, credentials_enc, settings, session_enc, created_at, updated_at)");
$pdo->exec("CREATE TABLE erp_edoc_accounts (id INTEGER PRIMARY KEY, provider, external_id, code, title, is_person, tax_number, tax_office, email, phone, address, district, city, country_code, postcode, kind, is_active DEFAULT 1, provider_updated_at, seen_at DEFAULT 0, status, account_id DEFAULT 0, link_source DEFAULT '', no_auto_link DEFAULT 0, created_at, updated_at)");
$pdo->exec("INSERT INTO erp_edoc_accounts (id, provider, external_id, code, tax_number, country_code, status, account_id, seen_at, created_at) VALUES
	(1, 'isbasi', '501', 'M0001', '1234567890', 'TR', 'linked', 7, 100, 100), (2, 'isbasi', '502', 'M0002', '9876543210', 'TR', 'linked', 8, 100, 100)");
require $pg_dir . '/includes/erp/edoc/registry.php';
eval('?>' . str_replace('mysqli_affected_rows(db::$con)', '$GLOBALS[\'changed\']', file_get_contents($pg_dir . '/includes/erp/edoc/account_sync.php')));
$connect = function ($values) { $aside = 0; $ok = erp_edoc_credentials_save('isbasi', $values, array(), $aside); return $ok ? $aside : 'not saved'; };
$linked = function () { return db_value("SELECT GROUP_CONCAT(code) FROM erp_edoc_accounts WHERE provider = 'isbasi' AND status = 'linked'"); };
$out = array($connect(array('api_key' => 'k', 'username' => 'old@example.com', 'password' => 'p')));
$pdo->exec("UPDATE erp_edoc_accounts SET provider = 'isbasi'");
erp_edoc_settings_save('isbasi', array('accounts_read_at' => 100, 'accounts_read_complete' => 1));
PHP
	. "\n" . $steps . "\necho json_encode(\$out);");
}

function test_another_companys_connection_sets_the_cards_aside()
{
	$out = erp_edoc_company_changed_run('$out = array($linked(), $connect(array("username" => "new@example.com", "password" => "q")), $linked(),
		erp_edoc_account_card_of("isbasi", 7), erp_edoc_settings("isbasi")["accounts_read_at"] ?? 0);');

	pg_assert_same(array('M0001,M0002', 2, null, null, 0), $out, 'no card of the earlier company is linked, and the list reads as not read yet');
}

function test_the_same_companys_new_password_keeps_the_cards()
{
	$out = erp_edoc_company_changed_run('$out = array($connect(array("username" => "OLD@example.com", "password" => "changed")), $linked());');

	pg_assert_same(array(0, 'M0001,M0002'), $out);
}

function test_a_disconnect_between_the_two_companies_changes_nothing()
{
	$out = erp_edoc_company_changed_run('erp_edoc_credentials_forget("isbasi"); $kept = $linked();
		$same = $connect(array("api_key" => "k", "username" => "old@example.com", "password" => "p"));
		erp_edoc_credentials_forget("isbasi");
		$out = array($kept, $same, $connect(array("api_key" => "n", "username" => "new@example.com", "password" => "p")), $linked());');

	pg_assert_same(array('M0001,M0002', 0, 2, null), $out);
}

function test_a_card_read_again_comes_back_with_its_link()
{
	$out = erp_edoc_company_changed_run('$connect(array("username" => "new@example.com"));
		// The id now belongs to another card; the second is the very card.
		$card = array("external_id" => "501", "code" => "M0001", "tax_number" => "5555555555", "title" => "Another customer");
		$out = array(erp_edoc_accounts_keep("isbasi", $card, 200), erp_edoc_accounts_keep("isbasi", array("external_id" => "502", "code" => "M0002", "tax_number" => "9876543210"), 200), $linked());');

	pg_assert_same(array('added', 'kept', 'M0002'), $out);
}

function test_going_back_and_forth_keeps_one_row_a_card()
{
	$out = erp_edoc_company_changed_run('$connect(array("username" => "new@example.com"));
		erp_edoc_accounts_keep("isbasi", array("external_id" => "501", "code" => "N1", "tax_number" => "5555555555"), 200);
		$out = array($connect(array("username" => "old@example.com")), (int) db_value("SELECT COUNT(*) FROM erp_edoc_accounts"),
			erp_edoc_accounts_keep("isbasi", array("external_id" => "502", "code" => "M0002", "tax_number" => "9876543210"), 300), $linked());');

	pg_assert_same(array(1, 2, 'kept', 'M0002'), $out);
}
