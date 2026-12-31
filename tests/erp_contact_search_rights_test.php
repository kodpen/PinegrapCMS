<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who finds what in the ERP account form's contact search
 * (erp_contact_search_scope() and erp_contact_search(),
 * includes/erp/accounts.php): names and companies for a clerk without the
 * contacts right, every detail with it, for the user role only of the
 * contacts of the groups given to them, no search for the read-only
 * accountant.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $code against accounts.php over two made-up contacts, in a PHP process
// of its own because the db functions are replaced; null when PHP cannot be
// started.
function erp_contact_search_rights_run($code)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerpcontacts');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_ERP_ENTRY', true);

function lang($text) { return is_array($text) ? (string) $text['string'] : (string) $text; }
function escape($value) { return addslashes((string) $value); }
function escape_like($value) { return (string) $value; }
// The contacts right as includes/fn/auth.php answers it, the group count
// taken from the made-up user.
function validate_contacts_access($user, $only_return = false) { return ($user['role'] < 3) || (!empty($user['manage_contacts']) && ($user['groups'] > 0)); }
function db_value($sql) { throw new Exception('unexpected db_value: ' . $sql); }
function db_item($sql) { throw new Exception('unexpected db_item: ' . $sql); }
// The name rule of includes/fn/contacts.php.
function pg_contact_heading_name($contact)
{
	foreach (array(trim($contact['first_name'] . ' ' . $contact['last_name']), $contact['company'] ?? '', $contact['email_address'] ?? '') as $name) {
		if ($name !== '') { return $name; }
	}
	return '';
}

// The spellings of a name are tests/name_search_test.php's to compare.
function pg_name_search_sql($expr, $word) { return '(' . $expr . " LIKE '%" . $word . "%')"; }
function pg_name_search_first_sql($exprs, $word) { return ''; }

// The contacts of the groups given to user 21: contact 7 alone.
function pg_contact_owner_sql($user_id, $column) { return $column . ' IN (' . (((int) $user_id === 21) ? '7' : '0') . ')'; }

// Answers the search: the query's own condition is asked of each row, and
// only the columns the query selects come back.
function db_items($sql)
{
	$rows = array(
		array('id' => 7, 'first_name' => 'Ayse', 'last_name' => 'Yilmaz', 'company' => 'Mavi Ltd', 'email_address' => 'ayse@example.test',
			'business_phone' => '02120000000', 'business_city' => 'Izmir', 'business_state' => '', 'business_country' => 'DE', 'account_id' => 0),
		array('id' => 8, 'first_name' => 'Can', 'last_name' => 'Demir', 'company' => '', 'email_address' => 'info@example.test',
			'business_phone' => '05320000000', 'business_city' => 'Bursa', 'business_state' => '', 'business_country' => 'DE', 'account_id' => 3),
		array('id' => 9, 'first_name' => '', 'last_name' => null, 'company' => '', 'email_address' => 'nameless@example.test',
			'mobile_phone' => '+49 171 1234567', 'business_phone' => '', 'business_city' => '', 'business_state' => '', 'business_country' => 'DE', 'account_id' => 0),
	);
	list($select, $where) = explode('FROM contacts c', $sql, 2);
	$where = preg_replace('/^\s*WHERE|ORDER BY.*$/s', '', $where);
	foreach (array('mobile_phone', 'business_phone', 'home_phone') as $phone) {
		$where = str_replace(pg_sms_number_sql('c.' . $phone), 'digits.' . $phone, $where);
	}

	$found = array();
	foreach ($rows as $row) {
		$value = function ($name) use ($row) {
			if (strpos($name, 'CONCAT') === 0) { return $row['first_name'] . ' ' . $row['last_name']; }
			list($as, $column) = explode('.', $name);
			$text = (string) ($row[$column] ?? '');
			return ($as === 'digits') ? str_replace(pg_sms_number_separators(), '', $text) : $text;
		};
		$is = preg_replace_callback("/(CONCAT\(.*?c\.last_name\)|\w+\.\w+) (LIKE|REGEXP) '(.*?)'/", function ($ask) use ($value) {
			$pattern = ($ask[2] === 'REGEXP') ? $ask[3] : '^' . implode('.*', array_map(function ($part) { return preg_quote($part, '~'); }, explode('%', $ask[3]))) . '$';
			return preg_match('~' . $pattern . '~is', $value($ask[1])) ? '1' : '0';
		}, $where);
		$reach = function ($text) use ($row) {
			return preg_replace_callback('/c\.id IN \((\d+)\)/', function ($ask) use ($row) { return ((int) $ask[1] === $row['id']) ? '1' : '0'; }, $text);
		};
		$is = $reach($is);
		if (!preg_match('/^(?:[01()\s]|AND|OR)+$/', $is)) { throw new Exception('unexpected condition: ' . $is); }
		if (!eval('return (bool) (' . $is . ');')) { continue; }

		foreach (array_keys($row) as $column) {
			if (strpos($select, $column) === false) {
				unset($row[$column]);
			}
		}
		if (preg_match('/(\S+ IN \(\d+\))\)? AS in_reach/', $select, $ask)) { $row['in_reach'] = trim($reach($ask[1]), '('); }
		$found[] = $row;
	}
	return $found;
}

$GLOBALS['contact_accounts'] = array(8 => array(3));
require dirname(PG_FUNCTIONS_DIR) . '/tests/helpers/contact_account_plain.php';
require $pg_dir . '/includes/authentication.php';
require $pg_dir . '/includes/fn/pasted_address.php';
require $pg_dir . '/includes/fn/sms.php';
require $pg_dir . '/includes/fn/order_report.php';
require $pg_dir . '/includes/erp/accounts.php';

PHP;

	file_put_contents($file, '<?php' . "\n" . 'error_reporting(E_ALL); ini_set("display_errors", "1");' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n" . $script . 'echo json_encode(' . $code . ');');
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output);
	unlink($file);

	$answer = json_decode(implode("\n", $output), true);
	pg_assert_true($answer !== null, 'the run answers: ' . substr(implode("\n", $output), 0, 300));

	return is_array($answer) ? $answer : array();
}

function test_erp_contact_search_rights_scope()
{
	$answer = erp_contact_search_rights_run("array(
		'admin' => erp_contact_search_scope(array('role' => 0, 'groups' => 0)),
		'manager' => erp_contact_search_scope(array('role' => 2, 'groups' => 0)),
		'clerk' => erp_contact_search_scope(array('role' => 3, 'manage_erp' => true, 'manage_contacts' => false, 'groups' => 0)),
		'clerk_no_group' => erp_contact_search_scope(array('role' => 3, 'manage_erp' => true, 'manage_contacts' => true, 'groups' => 0)),
		'clerk_contacts' => erp_contact_search_scope(array('role' => 3, 'manage_erp' => true, 'manage_contacts' => true, 'groups' => 1)),
		'accountant' => erp_contact_search_scope(array('role' => 3, 'manage_erp' => true, 'manage_erp_readonly' => true, 'manage_contacts' => true, 'groups' => 1)),
		'no_erp' => erp_contact_search_scope(array('role' => 3, 'manage_erp' => false, 'manage_contacts' => true, 'groups' => 1)))");

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('admin' => 'all', 'manager' => 'all', 'clerk' => 'names', 'clerk_no_group' => 'names', 'clerk_contacts' => 'groups', 'accountant' => 'none', 'no_erp' => 'none'), $answer, 'what each viewer may search');
}

function test_erp_contact_search_rights_names_only()
{
	$answer = erp_contact_search_rights_run("array(
		'name' => erp_contact_search('yilmaz', 15, 'names'),
		'company' => erp_contact_search('mavi', 15, 'names'),
		'email' => erp_contact_search('ayse@example', 15, 'names'),
		'phone' => erp_contact_search('0212', 15, 'names'),
		'city' => erp_contact_search('bursa', 15, 'names'),
		'linked' => erp_contact_search('demir', 15, 'names'),
		'default' => erp_contact_search('info@example'))");

	if ($answer === null) {
		return;
	}

	$hit = array(array('id' => 7, 'name' => 'Ayse Yilmaz', 'company' => 'Mavi Ltd', 'account_id' => 0));
	pg_assert_same($hit, $answer['name'], 'a name is found and answers the name and the company alone');
	pg_assert_same($hit, $answer['company'], 'a company is found');
	pg_assert_same(array(), $answer['email'], 'an e-mail address finds nothing');
	pg_assert_same(array(), $answer['phone'], 'a phone number finds nothing');
	pg_assert_same(array(), $answer['city'], 'a city finds nothing');
	pg_assert_same(3, $answer['linked'][0]['account_id'] ?? null, 'a contact linked to another account still says so');
	pg_assert_same(array(), $answer['default'], 'a caller that names no scope searches names only');
}

function test_erp_contact_search_rights_all_and_none()
{
	$answer = erp_contact_search_rights_run("array(
		'email' => erp_contact_search('ayse@example', 15, 'all'),
		'nameless' => erp_contact_search('nameless', 15, 'all'),
		'none' => erp_contact_search('yilmaz', 15, 'none'))");

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array('id' => 7, 'name' => 'Ayse Yilmaz', 'company' => 'Mavi Ltd', 'account_id' => 0, 'email' => 'ayse@example.test', 'phone' => '02120000000', 'city' => 'Izmir')), $answer['email'], 'with the contacts right an e-mail address finds the contact with its details');
	pg_assert_same('nameless@example.test', $answer['nameless'][0]['name'] ?? null, 'a contact with an e-mail address alone goes by it, not by its number');
	pg_assert_same(array(), $answer['none'], 'no search answers nothing');
}

// User 21 may open contact 7 alone.
function test_erp_contact_search_rights_groups()
{
	$answer = erp_contact_search_rights_run("array(
		'own' => array_map(function (\$query) { return erp_contact_search(\$query, 15, 'groups', 21); }, array('yilmaz', 'ayse@example')),
		'other_name' => erp_contact_search('demir', 15, 'groups', 21),
		'other_not' => array_map(function (\$query) { return erp_contact_search(\$query, 15, 'groups', 21); }, array('info@example.test', 'info@example', 'nameless', 'bursa', '053200000', '3200000', '171 1234', '1711234', '71 1234567', '+33 171 1234567', '+49 171 12345678')),
		'other_whole' => array_map(function (\$query) { return erp_contact_search(\$query, 15, 'groups', 21); }, array('+49 171 1234567', '0171 1234567', '0049 (171) 123-45-67', '171.1234567')),
		'other_named' => erp_contact_search('+90 532 000 00 00', 15, 'groups', 21),
		'mixed' => erp_contact_search('a', 15, 'groups', 21),
		'nobody' => array(erp_contact_search('ayse@example', 15, 'groups'), erp_contact_search('yilmaz', 15, 'groups')))");

	if ($answer === null) {
		return;
	}

	$own = array(array('id' => 7, 'name' => 'Ayse Yilmaz', 'company' => 'Mavi Ltd', 'account_id' => 0, 'email' => 'ayse@example.test', 'phone' => '02120000000', 'city' => 'Izmir'));
	$other = array('id' => 8, 'name' => 'Can Demir', 'company' => '', 'account_id' => 3);

	pg_assert_same(array($own, $own), $answer['own'], 'a contact of the person\'s groups is found by name and e-mail address, with its details');
	pg_assert_same(array($other), $answer['other_name'], 'another contact is found by its name and answers name and company alone');
	pg_assert_same(array_fill(0, 11, array()), $answer['other_not'], 'an e-mail address, a city, a part of a number and another number find no other contact');
	pg_assert_same(array_fill(0, 4, array(array('id' => 9, 'name' => '#9', 'company' => '', 'account_id' => 0))), $answer['other_whole'], 'the whole number finds it however it is written, and neither the number nor the e-mail address is answered');
	pg_assert_same(array($other), $answer['other_named'], 'a number stored the local way is the same number');
	pg_assert_same(array(array_keys($own[0]), array_keys($other)), array_map('array_keys', $answer['mixed']), 'one answer holds both kinds of row');
	pg_assert_same(array(array(), array(array('id' => 7, 'name' => 'Ayse Yilmaz', 'company' => 'Mavi Ltd', 'account_id' => 0))), $answer['nobody'], 'a caller that names no person reads nobody\'s details');
}

// A part of a number still finds the contacts the person may open.
function test_erp_contact_search_rights_groups_part_of_a_number()
{
	$answer = erp_contact_search_rights_run("array(erp_contact_search('2120000', 15, 'groups', 21), erp_contact_search('2120000', 15, 'names'), erp_contact_search('02120000000', 15, 'names'))");

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(7), array_column($answer[0], 'id'), 'their own by a part of the number');
	pg_assert_same(array(array(), array()), array_slice($answer, 1), 'without the contacts right a number finds nobody');
}

function test_erp_contact_search_rights_places()
{
	$endpoint = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_erp_contacts.php');
	pg_assert_contains('$scope = erp_contact_search_scope($user);', $endpoint, 'the endpoint asks what the viewer may search');
	pg_assert_contains("if (\$scope === 'none') {", $endpoint, 'and refuses who may not');
	pg_assert_contains('15, $scope, (int) $user[\'id\'])', $endpoint, 'and hands the answer to the search');

	$form = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');
	pg_assert_contains('$scope = erp_contact_search_scope();', $form, 'the card asks the same function');
	pg_assert_contains("lang('Name or company')", $form, 'the box says what can be typed when names are searched');
	pg_assert_contains("lang('No contacts found. Only names and companies are searched.')", $form, 'and so does an empty answer');
	pg_assert_contains("lang('No contacts found. Outside your contact groups a contact is found by its name, its company or its whole phone number.')", $form, 'in the groups too');
}
