<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Connected records" card on the ERP's account
 * (includes/erp/connected_records.php): a contact linked to an account is
 * shown in full to whoever may open the account, one not linked yet by its
 * name and company alone without the contacts right and outside the contact
 * groups given to the person. Also what a new account
 * takes from its contact, and the line a link leaves on the audit trail. Run
 * in a PHP process of its own with a fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Contact 5 is linked to account 70 and has the user 40; contact 6 is linked
// to nothing and has the user 41; contact 7 has an e-mail address and no
// name. $body fills $out. Null when PHP cannot be started.
function erp_connected_records_run($body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgerpconnected');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', $argv[1]);
define('PG_ERP_ENTRY', true);
define('ERP_ENABLED', true);
define('ECOMMERCE', true);
define('OUTPUT_PATH', '/site/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('MEMBER_ID_LABEL', 'Member ID');

$contact = array('erp_account_id' => '0', 'member_id' => '', 'file_id' => '9', 'image' => '', 'mobile_phone' => '', 'business_address_1' => 'Pier 4', 'business_address_2' => '', 'business_city' => 'Konak',
	'business_state' => 'Izmir', 'business_zip_code' => '35000', 'business_country' => 'TR', 'tax_number' => '1234567890', 'tax_office' => 'Konak');
$GLOBALS['rows'] = array(
	'contacts' => array(
		array('id' => '5', 'first_name' => 'Ada', 'last_name' => 'Byron', 'company' => 'Engine Ltd', 'email_address' => 'ada@example.test', 'business_phone' => '02320000005') + array('erp_account_id' => '70') + $contact,
		array('id' => '6', 'first_name' => 'Can', 'last_name' => 'Demir', 'company' => 'Mavi Ltd', 'email_address' => 'can@example.test', 'business_phone' => '02320000006') + $contact,
		array('id' => '7', 'first_name' => '', 'last_name' => '', 'company' => '', 'email_address' => 'only@example.test', 'business_phone' => '') + $contact,
	),
	'user' => array(
		array('user_id' => '40', 'user_username' => 'ada', 'user_email' => 'ada@example.test', 'user_role' => '3', 'user_contact' => '5'),
		array('user_id' => '41', 'user_username' => 'can', 'user_email' => 'can@example.test', 'user_role' => '3', 'user_contact' => '6'),
	),
	'erp_accounts' => array(
		array('id' => '70', 'contact_id' => '5', 'kind' => 'customer', 'title' => 'Engine Ltd', 'balance' => '0', 'status' => 'active'),
		array('id' => '71', 'contact_id' => '0', 'kind' => 'customer', 'title' => 'Alone Ltd', 'balance' => '0', 'status' => 'active'),
	),
);
$GLOBALS['log'] = array();
$GLOBALS['taken'] = array();

function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array_pad((array) $text['vars'], 2, ''), $text['string']) : (string) $text; }
function pg_log_lang($text) { return lang($text); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function escape($value) { return addslashes((string) $value); }
function pg_audit($type, $id, $action, $before = array(), $after = array()) {}
function log_activity($text, $user = '') { $GLOBALS['log'][] = $text; }
function erp_query($sql) { return true; }
function erp_tx_begin() { return true; }
function erp_tx_commit() { return true; }
function erp_tx_rollback() { return true; }
function erp_lock_rows($table, array $ids) { return true; }
function erp_edoc_postcode_valid($postcode, $country) { return ($country !== 'TR') || (preg_match('/^\d{5}$/', $postcode) === 1); }
function validate_contacts_access($user, $only_return = false) { return ($user['role'] < 3) || !empty($user['manage_contacts']); }
// The contact groups of user 9 hold every contact, those of user 12 none.
function pg_contact_owner_sql($user_id, $column) { return ((int) $user_id === 9) ? '1 = 1' : '1 = 0'; }
function pg_can_open_user($user, $target) { return $user['role'] < 3; }
function pg_contact_picture_address($file_id) { return '/site/face-' . $file_id . '.jpg'; }
function pg_contact_image_address($image) { return (string) $image; }
function pg_contact_heading_name($contact)
{
	foreach (array(trim($contact['first_name'] . ' ' . $contact['last_name']), $contact['company'], $contact['email_address']) as $name) {
		if ($name !== '') { return $name; }
	}
	return '';
}

function db_items($sql)
{
	if (strpos($sql, 'REPLACE(') !== false) { return $GLOBALS['taken']; }
	if (preg_match('/FROM erp_accounts WHERE id IN \(([\d,]+)\)/', $sql, $ask)) {
		return array_values(array_filter($GLOBALS['rows']['erp_accounts'], function ($row) use ($ask) { return in_array($row['id'], explode(',', $ask[1]), true); }));
	}
	if (!preg_match("/FROM (\w+)\s+WHERE (\w+) = '(\d+)'(?: AND id <> '(\d+)')?/", $sql, $ask)) {
		throw new Exception('unexpected query: ' . $sql);
	}
	return array_values(array_filter($GLOBALS['rows'][$ask[1]], function ($row) use ($ask) {
		return ((string) $row[$ask[2]] === $ask[3]) && (!isset($ask[4]) || ($row['id'] !== $ask[4]));
	}));
}
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql)
{
	if (strpos($sql, 'FROM orders') !== false) { return 3; }
	if (strpos($sql, 'COUNT(*) FROM countries') !== false) { return 1; }
	if (strpos($sql, 'FROM countries') !== false) { return 'TR'; }
	if (strpos($sql, 'information_schema') !== false) { return 20; }
	if (strpos($sql, '1 = 0') !== false) { return 0; }
	if (strpos($sql, 'COUNT(*)') !== false) { return count(db_items($sql)); }
	$row = db_item($sql);
	preg_match('/SELECT (\w+)/', $sql, $column);
	return $row ? $row[$column[1]] : '';
}

$GLOBALS['contact_accounts'] = array(5 => array(70));
require dirname(PG_FUNCTIONS_DIR) . '/tests/helpers/contact_account_plain.php';
require PG_FUNCTIONS_DIR . '/includes/erp/accounts.php';
require PG_FUNCTIONS_DIR . '/includes/erp/connected_records.php';

$admin = array('id' => 1, 'role' => 0);
$clerk = array('id' => 9, 'role' => 3, 'manage_erp' => true);
$clerk_contacts = $clerk + array('manage_contacts' => true);
$clerk_other_groups = array('id' => 12) + $clerk_contacts;
$accountant = $clerk + array('manage_erp_readonly' => true);
$draw = function ($account_id, $contact_id, $user) { return erp_connected_records_html(erp_connected_records($account_id, $contact_id, $user)); };
$out = null;
PHP;

	file_put_contents($file, "<?php\n" . $script . "\n" . $body . "\necho json_encode(\$out);");
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($result), 'the run answers: ' . substr(implode("\n", $output), 0, 400));

	return is_array($result) ? $result : null;
}

function test_erp_connected_records_scope_of_one_contact()
{
	$run = erp_connected_records_run('foreach (array("admin", "clerk", "clerk_contacts", "clerk_other_groups", "accountant") as $who) { $out[$who] = array(erp_contact_search_scope($$who, 5), erp_contact_search_scope($$who, 6)); } $out["nobody"] = array(erp_contact_search_scope(array("id" => 2, "role" => 3), 5));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('all', 'all'), $run['admin'], 'staff read every contact');
	pg_assert_same(array('all', 'names'), $run['clerk'], 'a clerk reads the linked contact in full, another by name');
	pg_assert_same(array('all', 'all'), $run['clerk_contacts'], 'with the contacts right as before');
	pg_assert_same(array('all', 'names'), $run['clerk_other_groups'], 'a contact outside the person\'s groups by name, a linked one in full');
	pg_assert_same(array('all', 'none'), $run['accountant'], 'the read-only accountant reads who is linked');
	pg_assert_same(array('none'), $run['nobody'], 'without the ERP right nothing');
}

function test_erp_connected_records_linked_contact_is_shown_in_full()
{
	$run = erp_connected_records_run('$out = array($draw(70, 5, $clerk), $draw(70, 5, $accountant), $draw(70, 5, $admin));');

	if ($run === null) {
		return;
	}

	foreach ($run as $html) {
		foreach (array('<b>Ada Byron</b>', 'Engine Ltd', 'ada@example.test', '02320000005', 'Izmir', '/site/face-9.jpg', '<b>ada</b>', '3 order(s)') as $part) {
			pg_assert_contains($part, $html, 'the linked contact says ' . $part);
		}
		pg_assert_false(strpos($html, 'Linked when the account is saved.') !== false, 'the link is there already');
	}

	foreach (array($run[0], $run[1]) as $html) {
		pg_assert_same(0, preg_match('/edit_contact\.php|edit_user\.php|view_orders_for_contact\.php/', $html), 'no link to a screen that would refuse');
	}

	foreach (array('edit_contact.php?id=5', 'edit_user.php?id=40', 'view_orders_for_contact.php?id=5') as $link) {
		pg_assert_contains($link, $run[2], 'who may open it gets ' . $link);
	}
}

function test_erp_connected_records_unlinked_contact_is_a_name_and_a_company()
{
	$run = erp_connected_records_run('$out = array($draw(71, 6, $clerk), $draw(0, 6, $clerk), $draw(71, 6, $clerk_contacts), $draw(71, 7, $clerk), $draw(71, 6, $accountant), $draw(71, 0, $admin), $draw(71, 99, $admin), $draw(71, 6, $clerk_other_groups), $draw(70, 5, $clerk_other_groups));');

	if ($run === null) {
		return;
	}

	foreach (array($run[0], $run[1], $run[7]) as $html) {
		pg_assert_contains('<b>Can Demir</b>', $html, 'the name');
		pg_assert_contains('Mavi Ltd', $html, 'the company');
		pg_assert_contains('Linked when the account is saved.', $html, 'and that it is not linked yet');
		pg_assert_same(0, preg_match('/can@example|0232|Izmir|face-|<b>can<|order\(s\)|<a /', $html), 'nothing else is read from the contact');
	}

	pg_assert_contains('can@example.test', $run[2], 'with the contacts right the details stand');
	pg_assert_false(strpos($run[3], 'only@example.test') !== false, 'an e-mail address is not given for a name');
	pg_assert_same(array('', '', ''), array_slice($run, 4, 3), 'the accountant, no contact, a deleted contact');
	pg_assert_contains('ada@example.test', $run[8], 'the linked contact stands in full outside the groups too');
}

function test_erp_connected_records_other_accounts_of_the_contact_only()
{
	$run = erp_connected_records_run('$out = array($draw(70, 5, $clerk), pg_person_ledger_html(array("contact" => array("id" => 5), "accounts" => array(array("own" => true, "known" => true), array("own" => false, "known" => false))), true));');

	if ($run === null) {
		return;
	}

	pg_assert_false(strpos($run[0], 'edit_erp_account.php') !== false, 'the open account is not listed on its own screen');
	pg_assert_same('', $run[1], 'nor is another one offered to be opened');
}

// The open account may stand after the last one that is read (a passive one of
// many): it is still the open one, and the others are listed.
function test_erp_connected_records_open_account_is_its_own_wherever_it_stands()
{
	$run = erp_connected_records_run('for ($i = 1; $i <= PG_PERSON_ACCOUNTS_MAX; $i++) { $GLOBALS["contact_accounts"][5][] = 200 + $i; $GLOBALS["rows"]["erp_accounts"][] = array("id" => (string) (200 + $i), "contact_id" => "5", "kind" => "customer", "title" => "Shop " . $i, "balance" => "0", "status" => "active"); }'
		. ' $last = 200 + PG_PERSON_ACCOUNTS_MAX; $say = function ($account_id, $user) { $records = erp_connected_records($account_id, 5, $user)["records"]; $own = array(); foreach ($records["accounts"] as $account) { if ($account["own"]) { $own[] = $account["id"]; } } return array($own, count($records["accounts"]), $records["more_accounts"] ?? null); };'
		. ' $out = array($last, PG_PERSON_ACCOUNTS_MAX, $say($last, $clerk), $say($last, $admin), $say(70, $clerk));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array($run[0]), $run[1] + 1, false), $run[2], 'a clerk: the open account stands with the others, and none is left out');
	pg_assert_same($run[2], $run[3], 'an administrator reads the same');
	pg_assert_same(array(array(70), $run[1], true), $run[4], 'from the first of them the last is left out, which is known');
}

// A picked contact that was deleted while the form was open: the refused form
// comes back with the contact the account has, or none, and can be saved.
function test_erp_connected_records_a_picked_contact_deleted_since_is_let_go()
{
	$run = erp_connected_records_run('class picked_form { public $value; public $errors = array(); function __construct($value) { $this->value = $value; } function get_field_value($name) { return $this->value; } function assign_field_value($name, $value) { $this->value = $value; } function mark_error($name, $text) { $this->errors[] = $name . ": " . $text; } }'
		. ' require PG_FUNCTIONS_DIR . "/includes/erp/account_form.php";'
		. ' foreach (array(array("99", 0), array("99", 5), array("6", 5), array("0", 5), array("99", 99)) as $case) { $form = new picked_form($case[0]); $out[] = array(erp_account_form_let_gone_contact_go($form, $case[1]), $form->value, $form->errors); }');

	if ($run === null) {
		return;
	}

	$gone = array('contact_id: The contact could not be found.');

	pg_assert_same(array(true, '0', $gone), $run[0], 'a new account: no contact');
	pg_assert_same(array(true, '5', $gone), $run[1], 'a stored account: the contact it has');
	pg_assert_same(array(false, '6', array()), $run[2], 'a contact that is there is kept');
	pg_assert_same(array(false, '0', array()), $run[3], 'and so is Unlink');
	pg_assert_same(array(false, '99', array()), $run[4], 'the stored link of a deleted contact stops no save');

	foreach (array('add_erp_account.php', 'edit_erp_account.php') as $file) {
		pg_assert_contains('erp_account_form_let_gone_contact_go($liveform', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file . ' asks it');
	}
}

function test_erp_connected_records_new_account_takes_what_was_left_empty()
{
	$run = erp_connected_records_run('$empty = array("title" => "T", "email" => "", "phone" => " ", "address" => "", "district" => "", "city" => "", "state" => "", "postcode" => "", "country_code" => "TR", "tax_number" => "", "tax_office" => "");'
		. ' $GLOBALS["rows"]["contacts"][1]["business_country"] = "DE";'
		. ' $GLOBALS["rows"]["contacts"][1]["tax_number"] = "DE123456789";'
		. ' $out = array(erp_account_data_filled_from_contact($empty, 5), erp_account_data_filled_from_contact(array("email" => "typed@example.test", "city" => "Bursa") + $empty, 5), erp_account_data_filled_from_contact($empty, 6), erp_account_data_filled_from_contact(array("tax_number" => "1") + $empty, 6), erp_account_data_filled_from_contact(array("country_code" => "FR") + $empty, 6), erp_account_data_filled_from_contact($empty, 0), $empty);');

	if ($run === null) {
		return;
	}

	list($filled, $typed, $abroad, $numbered, $chosen, $none, $empty) = $run;

	pg_assert_same(array('ada@example.test', '02320000005', 'Pier 4', 'Izmir', '35000'), array($filled['email'], $filled['phone'], $filled['address'], $filled['city'], $filled['postcode']), 'the empty fields are filled');
	pg_assert_same(array('T', '1234567890', 'Konak'), array($filled['title'], $filled['tax_number'], $filled['tax_office']), 'the tax number and the tax office too');
	pg_assert_same(array('typed@example.test', '', 'Bursa', ''), array($typed['email'], $typed['address'], $typed['city'], $typed['postcode']), 'what was typed stays and an address is never mixed');
	pg_assert_same(array('Pier 4', 'DE', 'DE123456789'), array($abroad['address'], $abroad['country_code'], $abroad['tax_number']), 'the country comes with its address and its tax number');
	pg_assert_same(array('', 'TR', '1', ''), array($numbered['address'], $numbered['country_code'], $numbered['tax_number'], $numbered['tax_office']), 'a tax number checked for one country keeps it, without the office of another number');
	pg_assert_same(array('', 'FR', ''), array($chosen['address'], $chosen['country_code'], $chosen['tax_number']), 'a country that was chosen stays, and nothing of another country stands under it');
	pg_assert_same($empty, $none, 'no contact, nothing filled');
}

// The checks that hold a typed value hold the contact's too, and the reason
// names neither the number nor the account that has it.
function test_erp_connected_records_a_value_the_checks_refuse_is_left_out()
{
	$run = erp_connected_records_run('$empty = array("title" => "T", "country_code" => "TR"); $card = &$GLOBALS["rows"]["contacts"][0];'
		. ' $ask = function ($data) { $said = ""; $data = erp_account_data_filled_from_contact($data, 5, $said); return array($data["tax_number"] ?? "", $data["tax_office"] ?? "", $said); };'
		. ' $out[] = $ask($empty);'
		. ' $out[] = $ask(array("tax_number" => "9999999999") + $empty);'
		. ' $out[] = $ask(array("tax_office" => "Typed") + $empty);'
		. ' $GLOBALS["taken"] = array(array("id" => "71", "title" => "Alone Ltd", "tax_number" => "123.456.7890")); $out[] = $ask($empty);'
		. ' $GLOBALS["taken"] = array(); $card["tax_number"] = "12345"; $out[] = $ask($empty);'
		. ' $card["tax_number"] = "123 456 78 90"; $out[] = $ask($empty);'
		. ' $card["tax_number"] = ""; $out[] = $ask($empty);'
		. ' $card["email_address"] = "not an address"; $card["business_zip_code"] = "35"; $data = erp_account_data_filled_from_contact($empty, 5); $out[] = array($data["email"] ?? "", $data["postcode"], $data["address"]);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('1234567890', 'Konak', ''), $run[0], 'a good number says nothing');
	pg_assert_same(array('9999999999', '', ''), $run[1], 'a typed number stays');
	pg_assert_same(array('1234567890', 'Typed', ''), $run[2], 'a typed office stays');
	pg_assert_same('', $run[3][0], 'a number another active account has is not written twice');
	pg_assert_same('', $run[4][0], 'nor one the format check refuses');

	foreach (array($run[3][2], $run[4][2]) as $said) {
		pg_assert_contains('tax number was not filled in', $said, 'the screen says so');
		pg_assert_same(0, preg_match('/\d|Alone/', $said), 'without the number or the other account');
	}

	pg_assert_same('1234567890', $run[5][0], 'kept as digits');
	pg_assert_same(array('', 'Konak', ''), $run[6], 'a contact without a number leaves nothing to say');
	pg_assert_same(array('', '', 'Pier 4'), $run[7], 'an e-mail address and a postcode the form refuses stay out');
}

function test_erp_connected_records_form_is_filled_with_the_name_only()
{
	$run = erp_connected_records_run('$out = array(erp_account_data_names_only(erp_account_data_from_contact(6)));');

	if ($run === null) {
		return;
	}

	pg_assert_same('Mavi Ltd', $run[0]['title'], 'the company names the account');
	pg_assert_same(array('TR'), array_values(array_diff(array_unique(array_map('strval', array_diff_key($run[0], array_flip(array('title', 'kind', 'is_person', 'contact_id'))))), array(''))), 'and only the store\'s country stands beside it');
}

function test_erp_connected_records_link_is_written_to_the_audit_trail()
{
	$run = erp_connected_records_run('erp_account_link_contact(70, 5); $out[] = $GLOBALS["log"]; erp_account_link_contact(71, 6); erp_account_link_contact(70, 0); erp_account_link_contact(70, 6); $out[] = $GLOBALS["log"];');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run[0], 'a save that changes nothing writes nothing');
	pg_assert_same(array(
		'contact #6 was linked to erp account #71',
		'contact #5 was unlinked from erp account #70',
		'contact #5 was unlinked from erp account #70',
		'contact #6 was linked to erp account #70',
	), $run[1], 'who was linked and who was let go, by number');
}

function test_erp_connected_records_places()
{
	$read = function ($file) {
		return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_contains('erp_connected_records($account_id, (int) $liveform->get_field_value(\'contact_id\'), $user)', $read('edit_erp_account.php'), 'Edit Account');
	pg_assert_contains('erp_connected_records(0, (int) $liveform->get_field_value(\'contact_id\'), $user)', $read('add_erp_account.php'), 'Create Account');
	pg_assert_contains('erp_connected_records_html(erp_connected_records($account_id, pg_contact_of_account($account_id)))', $read('includes/erp/drawer.php'), 'the drawer');
	pg_assert_contains('erp_contact_search_scope($user, $from_contact)', $read('add_erp_account.php'), 'the filled form asks the same function');
	pg_assert_contains('erp_account_data_filled_from_contact(', $read('add_erp_account.php'), 'and the save fills the gaps');

	foreach (array('includes/erp/accounts.php', 'includes/erp/account_form.php', 'includes/erp/drawer.php') as $file) {
		pg_assert_false(strpos($read($file), 'erp_contact_summary(') !== false, $file . ' has no second read of a contact');
	}
}
