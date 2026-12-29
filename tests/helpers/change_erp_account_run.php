<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * includes/workspace/change_erp_account.php over a made-up ERP, in a process
 * of its own: the ERP's functions and the database are replaced, each write
 * is noted in $log, and $fails names the one that refuses. Not a test file:
 * tests/workspace_change_erp_account_test.php requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/php_run.php');

/**
 * @param string $code PHP that echoes one JSON value
 * @return mixed pg_test_php_run()
 */
function pg_test_change_erp_account_run($code)
{
	$world = <<<'PHP'
$dir = sys_get_temp_dir() . '/pgea' . getmypid();
mkdir($dir . '/includes/erp', 0700, true);
file_put_contents($dir . '/includes/erp/bootstrap.php', "<?php\n");
define('PG_FUNCTIONS_DIR', $dir);
define('ERP_ENABLED', 1);
define('ENCRYPTION_KEY', 'a key of the test');
register_shutdown_function(function () use ($dir) {
	unlink($dir . '/includes/erp/bootstrap.php');
	rmdir($dir . '/includes/erp');
	rmdir($dir . '/includes');
	rmdir($dir);
});

$log = array();
$fails = '';
$asked = array();
// Contact 1 is free, 3 has the account 9, 5 has no name of its own.
$contacts = array(1 => array('Ada Ltd', 'ada@example.test'), 3 => array('Taken Co', ''), 5 => array('#5', 'five@example.test'));
$mirror = true;

function lang($text) { return is_array($text) ? strtr($text['string'], array('{var:1}' => ((array) $text['vars'])[0] ?? '', '{var:2}' => ((array) $text['vars'])[1] ?? '')) : $text; }
function pg_format_number($number, $decimals = 2) { return number_format($number, $decimals, '.', ','); }
function noted($name, $what) { global $log, $fails; $log[] = $name . ' ' . json_encode($what); return array('success' => $fails !== $name, 'error' => ($fails === $name) ? $name . ' refused' : ''); }
function db_value($sql) {
	global $contacts, $mirror;
	if (preg_match("/COUNT\(\*\) FROM contacts WHERE id = '(\d+)'/", $sql, $m)) { return isset($contacts[$m[1]]) ? 1 : 0; }
	if (strpos($sql, 'SELECT erp_account_id FROM contacts') === 0) { return $mirror ? 40 : 0; }
	throw new Exception('unexpected db_value: ' . $sql);
}
function db_item($sql) {
	if (preg_match("/FROM erp_accounts WHERE contact_id = '(\d+)' AND id <> '(\d+)'/", $sql, $m)) { return (($m[1] === '3') && ($m[2] !== '9')) ? array('id' => 9, 'title' => 'Holder') : array(); }
	throw new Exception('unexpected db_item: ' . $sql);
}
function erp_query($sql) { return true; }
function erp_db_error() { return 'the commit failed'; }
function erp_tx_begin() { return noted('begin', 1)['success']; }
function erp_tx_commit() { return noted('commit', 1)['success']; }
function erp_tx_rollback() { noted('rollback', 1); }
function erp_tx_error() { return 'no transaction'; }
function erp_account_save($data) { return noted('save', $data) + array('id' => 40); }
function erp_account_link_contact($id, $contact) { return noted('link', array($id, $contact)); }
function erp_account_discount_save($id, $rate) { return noted('discount', array($id, $rate)); }
function erp_account_price_pointer_save($id, $target) { return noted('pointer', array($id, $target)); }
function erp_account_price_pointer_check($id, $target) { return ($target === 8) ? 'the pointer is refused' : ''; }
function erp_account_discount_rate_parse($rate) { return (is_numeric($rate) && ($rate >= 0) && ($rate <= 100)) ? (float) $rate : null; }
function erp_shared_prices_ready() { return true; }
function erp_price_lists_ready() { return true; }
function erp_account_address_max() { return 255; }
function erp_account_address_too_long($address) { return strlen($address) > 255; }
function erp_account_country_refusal($code, $stored = '') { return (($code === 'UK') && ($stored !== 'UK')) ? 'no such country' : ''; }
function erp_default_country_code() { return 'TR'; }
function erp_tax_number_check($number, $country) { return (strlen($number) === 10) ? array('error' => '', 'value' => $number) : array('error' => 'a wrong tax number', 'value' => ''); }
function erp_account_by_tax_number($number, $except, $active) { return (($number === '1111111114') && ($except !== 7)) ? array('id' => 7) : null; }
function erp_account_data_from_contact($id) { global $contacts; return isset($contacts[$id]) ? array('title' => $contacts[$id][0], 'is_person' => 0) : null; }
function erp_account_data_filled_from_contact($data, $id, &$left) { global $contacts; if ($data['email'] === '') { $data['email'] = $contacts[$id][1]; } return $data; }
// The ERP's own rule, asked by the names of the user row.
function erp_contact_search_scope($user, $id) {
	global $asked;
	$asked = $user;
	if ($user['role'] < 3) { return 'all'; }
	if (!$user['manage_erp'] || $user['manage_erp_readonly']) { return 'none'; }
	return $user['manage_contacts'] ? 'all' : 'names';
}

$manager = array('id' => 2, 'role' => 2);
$clerk = array('id' => 21, 'role' => 3, 'erp' => true, 'erp_readonly' => false, 'contacts' => false);
$reader = array('erp_readonly' => true) + $clerk;

function item($name, $to) { return array('name' => $name, 'from' => null, 'to' => $to); }

require $pg_dir . '/includes/workspace/change_erp_account.php';
PHP;

	return pg_test_php_run($world . "\n" . $code);
}
