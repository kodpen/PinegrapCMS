<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Unit tests for the one read of a person's records (contact, users, current
 * accounts) in includes/fn/person_records.php: what each viewer is told of
 * each record, from each of the three it can be started from, and what the
 * Workspace takes from it. The reads run on a fake db layer in a PHP of their
 * own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Loads the module and calls it in a PHP of its own, on this person: contact
// 5 (in the group given to user 40), its users 40 and 41, its accounts 70
// and 71; user 50 and account 80 stand alone; user 51 names contact 6, which
// was deleted. $body fills $out. Null when PHP cannot be started again.
function person_records_test_run($body, $erp = true)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgperson');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
error_reporting(E_ALL);
define('PG_FUNCTIONS_DIR', $argv[1]);
define('ERP_ENABLED', $argv[2] === '1');
define('OUTPUT_PATH', '/site/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

$GLOBALS['sql'] = array();
$GLOBALS['contacts'] = array(
	array('id' => '5', 'first_name' => 'Ada', 'last_name' => 'Byron', 'company' => 'Engine Ltd', 'email_address' => 'ada@example.com', 'member_id' => 'M-1', 'file_id' => '9', 'image' => ''),
	array('id' => '7', 'first_name' => '', 'last_name' => '', 'company' => '', 'email_address' => 'only@example.com'),
);
$GLOBALS['users'] = array(
	array('user_id' => '40', 'user_username' => 'ada', 'user_email' => 'ada@example.com', 'user_role' => '3', 'user_contact' => '5'),
	array('user_id' => '41', 'user_username' => 'ada.manager', 'user_email' => 'ada2@example.com', 'user_role' => '2', 'user_contact' => '5'),
	array('user_id' => '50', 'user_username' => 'alone', 'user_email' => 'alone@example.com', 'user_role' => '3', 'user_contact' => null),
	array('user_id' => '51', 'user_username' => 'left', 'user_email' => 'left@example.com', 'user_role' => '3', 'user_contact' => '6'),
);
$GLOBALS['accounts'] = array(
	array('id' => '70', 'contact_id' => '5', 'kind' => 'customer', 'title' => 'Engine Ltd', 'balance' => '12345', 'status' => 'active'),
	array('id' => '71', 'contact_id' => '5', 'kind' => 'supplier', 'title' => '', 'balance' => '0', 'status' => 'passive'),
	array('id' => '80', 'contact_id' => '0', 'kind' => 'customer', 'title' => 'Alone Ltd', 'balance' => '0', 'status' => 'active'),
	array('id' => '81', 'contact_id' => '7', 'kind' => 'customer', 'title' => 'Mail Ltd', 'balance' => '0', 'status' => 'active'),
);

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_items($sql)
{
	$GLOBALS['sql'][] = $sql;
	preg_match('/FROM (\w+) WHERE (\w+) (?:= \'(\d+)\'|IN \(([\d,]+)\))/', $sql, $ask);
	$table = array('contacts' => 'contacts', 'user' => 'users', 'erp_accounts' => 'accounts');
	$values = explode(',', $ask[4] ?? $ask[3]);

	return array_values(array_filter($GLOBALS[$table[$ask[1]]], function ($row) use ($ask, $values) {
		return in_array((string) $row[$ask[2]], $values, true);
	}));
}
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql)
{
	if (strpos($sql, 'COUNT(*)') !== false) {
		$GLOBALS['sql'][] = $sql;
		return (strpos($sql, "WHERE id = '5' AND 1 = owner(40)") !== false) ? 1 : 0;
	}
	$row = db_item($sql);
	return $row ? $row[strpos($sql, 'user_contact') !== false ? 'user_contact' : 'contact_id'] : '';
}
function pg_contact_owner_sql($user_id, $column) { return '1 = owner(' . $user_id . ')'; }
function pg_contact_heading_name($contact)
{
	$name = trim($contact['first_name'] . ' ' . $contact['last_name'] . ' ' . $contact['company']);
	return ($name !== '') ? $name : (string) $contact['email_address'];
}
function pg_can_open_user($user, $target) { return ($user['role'] === 0) || (($user['role'] <= 2) && ($user['role'] < (int) $target)); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function pg_contact_picture_address($file_id) { return '/site/face-' . $file_id . '.jpg?v=1'; }
function pg_contact_image_address($image) { return (string) $image; }
define('MEMBER_ID_LABEL', 'Member ID');
// A site before the deposits' column; what stands beside a balance with one
// has its test in erp_held_deposit_test.php.
function escape($value) { return addslashes((string) $value); }
function waf_table_has_column($table, $column) { return false; }

$GLOBALS['contact_accounts'] = array(5 => array(70, 71), 7 => array(81));
require dirname(PG_FUNCTIONS_DIR) . '/tests/helpers/contact_account_plain.php';
require PG_FUNCTIONS_DIR . '/includes/fn/person_records.php';

$direct = array('direct_names' => true);
$admin = pg_person_viewer(array('id' => 1, 'role' => 0));
$manager = pg_person_viewer(array('id' => 2, 'role' => 2));
$clerk = pg_person_viewer(array('id' => 40, 'role' => 3, 'manage_erp' => true));
$nobody = pg_person_viewer(array('id' => 40, 'role' => 3));
$group = pg_person_viewer(array('id' => 40, 'role' => 3, 'manage_contacts' => true));
$other = pg_person_viewer(array('id' => 41, 'role' => 3, 'manage_contacts' => true));
$out = null;
PHP;

	file_put_contents($file, "<?php\n" . $script . "\n" . $body . "\necho json_encode(array('out' => \$out, 'sql' => \$GLOBALS['sql']));");
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . ($erp ? '1' : '0') . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);

	if (!is_array($result)) {
		throw new Exception(implode("\n", $output));
	}

	return $result;
}

// A record the viewer may not see: its kind and nothing else of it.
function person_records_test_closed($type, $kind, $own = false)
{
	return array('type' => $type, 'kind' => $kind, 'own' => $own, 'known' => false);
}

function test_person_records_full_rights_see_every_record_from_any_side()
{
	$run = person_records_test_run('$out = array(pg_person_records("contact", 5, $admin), pg_person_records("user_account", 40, $admin), pg_person_records("erp_account", 70, $admin));');

	if ($run === null) {
		return;
	}

	list($contact, $user, $account) = $run['out'];

	pg_assert_same(array(
		'type' => 'contact', 'kind' => 'Contact', 'own' => true, 'known' => true,
		'id' => 5, 'name' => 'Ada Byron Engine Ltd', 'url' => '/site/pinegrap/edit_contact.php?id=5',
		'company' => 'Engine Ltd', 'email' => 'ada@example.com', 'member_id' => 'M-1', 'file_id' => 9, 'image' => '',
	), $contact['contact'], 'the contact');
	pg_assert_same(array(
		'type' => 'user_account', 'kind' => 'User', 'own' => false, 'known' => true,
		'id' => 40, 'name' => 'ada', 'url' => '/site/pinegrap/edit_user.php?id=40', 'email' => 'ada@example.com', 'role' => 3,
	), $contact['users'][0], 'its user');
	pg_assert_same(array(
		'type' => 'erp_account', 'kind' => 'Current account', 'own' => false, 'known' => true,
		'id' => 70, 'name' => 'Engine Ltd', 'url' => '/site/pinegrap/edit_erp_account.php?id=70',
		'account_kind' => 'customer', 'status' => 'active', 'balance' => 12345,
	), $contact['accounts'][0], 'its account');
	pg_assert_same('Current account #71', $contact['accounts'][1]['name'], 'an account without a title goes by its number');

	foreach (array($contact, $user, $account) as $records) {
		pg_assert_same(5, $records['contact']['id'], 'the same contact');
		pg_assert_same(array(40, 41), array_column($records['users'], 'id'), 'the same users');
		pg_assert_same(array(70, 71), array_column($records['accounts'], 'id'), 'the same accounts');
	}

	pg_assert_same(array(true, false), array_column($user['users'], 'own'), 'the user it was started from');
	pg_assert_same(array(true, false), array_column($account['accounts'], 'own'), 'the account it was started from');
}

function test_person_records_closed_rows_carry_their_kind_only()
{
	$run = person_records_test_run('$out = array(pg_person_records("contact", 5, $nobody), pg_person_records("user_account", 40, $nobody), pg_person_records("contact", 5, $group), pg_person_records("contact", 5, $other), pg_person_records("contact", 5, $clerk));');

	if ($run === null) {
		return;
	}

	list($contact, $user, $group, $other, $clerk) = $run['out'];
	$closed_user = person_records_test_closed('user_account', 'User');
	$closed_account = person_records_test_closed('erp_account', 'Current account');

	pg_assert_same(array(
		'contact'  => person_records_test_closed('contact', 'Contact', true),
		'users'    => array($closed_user, $closed_user),
		'accounts' => array($closed_account, $closed_account),
		'more_users' => false, 'more_accounts' => false,
	), $contact, 'no right at all');
	pg_assert_same(person_records_test_closed('user_account', 'User', true), $user['users'][0], 'the record it was started from is closed too');

	pg_assert_same('Ada Byron Engine Ltd', $group['contact']['name'], 'the contacts right and the group');
	pg_assert_same(array($closed_user, $closed_user), $group['users'], 'without the users');
	pg_assert_same(array($closed_account, $closed_account), $group['accounts'], 'without the ERP');

	pg_assert_same(person_records_test_closed('contact', 'Contact', true), $other['contact'], 'a contact outside the groups given');

	pg_assert_same(person_records_test_closed('contact', 'Contact', true), $clerk['contact'], 'the ERP right opens no contact');
	pg_assert_same(array(70, 71), array_column($clerk['accounts'], 'id'), 'the accounts it does open');
	pg_assert_same(array($closed_user, $closed_user), $clerk['users'], 'no user');
}

function test_person_records_rights_narrowed_below_the_role_are_kept()
{
	$run = person_records_test_run('$out = pg_person_records("contact", 5, array("id" => 1, "role" => 0, "contacts" => false, "users" => false, "erp" => false));');

	if ($run === null) {
		return;
	}

	pg_assert_false($run['out']['contact']['known'], 'an API key without the contacts');
	pg_assert_same(array(false, false), array_column($run['out']['users'], 'known'), 'without the users');
	pg_assert_same(array(false, false), array_column($run['out']['accounts'], 'known'), 'without the ERP');
}

function test_person_records_viewer_reads_the_stored_words_as_rights()
{
	$run = person_records_test_run('$out = array(pg_person_viewer(array("id" => "9", "role" => "3", "manage_contacts" => "no", "manage_erp" => "yes")), pg_person_viewer(array()), $manager);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('id' => 9, 'role' => 3, 'contacts' => false, 'users' => false, 'erp' => true), $run['out'][0]);
	pg_assert_same(array('id' => 0, 'role' => 3, 'contacts' => false, 'users' => false, 'erp' => false), $run['out'][1], 'nobody signed in');
	pg_assert_same(array('id' => 2, 'role' => 2, 'contacts' => true, 'users' => true, 'erp' => true), $run['out'][2], 'a manager by the role');
}

function test_person_records_a_user_seen_is_linked_only_when_it_opens()
{
	$run = person_records_test_run('$out = pg_person_records("contact", 5, $manager);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('ada', 'ada.manager'), array_column($run['out']['users'], 'name'), 'both are named');
	pg_assert_same(array('/site/pinegrap/edit_user.php?id=40', ''), array_column($run['out']['users'], 'url'), 'another manager is not opened');
}

function test_person_records_unknown_records_are_nobody()
{
	$run = person_records_test_run('$out = array(pg_person_records("contact", 999, $admin), pg_person_records("user_account", 999, $admin), pg_person_records("erp_account", 999, $admin), pg_person_records("contact", 0, $admin), pg_person_records("contact", -5, $admin), pg_person_records("order", 5, $admin), pg_person_records("contact", 999, $nobody));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array_fill(0, 7, null), $run['out']);
}

function test_person_records_a_record_without_a_contact_stands_alone()
{
	$run = person_records_test_run('$out = array(pg_person_records("user_account", 50, $admin), pg_person_records("erp_account", 80, $admin), pg_person_records("user_account", 51, $admin), pg_person_rows("user_account", 51));');

	if ($run === null) {
		return;
	}

	pg_assert_same(null, $run['out'][0]['contact'], 'no contact');
	pg_assert_same(array(50), array_column($run['out'][0]['users'], 'id'), 'the user alone');
	pg_assert_same(array(), $run['out'][0]['accounts']);
	pg_assert_same(array(80), array_column($run['out'][1]['accounts'], 'id'), 'the account alone');
	pg_assert_same(array(), $run['out'][1]['users']);
	pg_assert_same(null, $run['out'][2]['contact'], 'a deleted contact is no row');
	pg_assert_same(6, $run['out'][3]['contact_id'], 'the code still gets the id the user names');
}

function test_person_records_erp_off_reads_no_account()
{
	$run = person_records_test_run('$out = array(pg_person_records("contact", 5, $admin), pg_person_records("erp_account", 70, $admin), pg_person_contact_id("erp_account", 70), $clerk["erp"]);', false);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run['out'][0]['accounts']);
	pg_assert_same(null, $run['out'][1]);
	pg_assert_same(0, $run['out'][2]);
	pg_assert_same(false, $run['out'][3], 'the right is worth nothing');
	pg_assert_false(strpos(implode(' ', $run['sql']), 'erp_accounts') !== false, 'the table is not asked');
}

// The ERP's screens show the contact of an account to a clerk without the
// contacts right, in full or by name and company; nobody gets it without
// asking.
function test_person_records_linked_contact_follows_the_word_of_the_erp_screen()
{
	$run = person_records_test_run('$all = array("linked_contact" => "all"); $names = array("linked_contact" => "names"); $out = array(pg_person_records("erp_account", 70, $clerk + $names), pg_person_records("erp_account", 70, $clerk), pg_person_records("contact", 5, $clerk + $all), pg_person_records("erp_account", 70, $nobody + $all), pg_person_records("erp_account", 81, $clerk + $names), pg_person_records("erp_account", 70, $admin + $names), pg_person_records("erp_account", 70, $clerk + $all));');

	if ($run === null) {
		return;
	}

	$contacts = array_column($run['out'], 'contact');

	pg_assert_same(array(
		'type' => 'contact', 'kind' => 'Contact', 'own' => false, 'known' => true,
		'id' => 0, 'name' => 'Ada Byron Engine Ltd', 'url' => '', 'company' => 'Engine Ltd', 'email' => '',
	), $contacts[0], 'the name, the company and no more');
	pg_assert_same(person_records_test_closed('user_account', 'User'), $run['out'][0]['users'][0], 'its user stays closed');
	pg_assert_same(person_records_test_closed('contact', 'Contact'), $contacts[1], 'only when it is asked for');
	pg_assert_same(person_records_test_closed('contact', 'Contact', true), $contacts[2], 'only from the account');
	pg_assert_same(person_records_test_closed('contact', 'Contact'), $contacts[3], 'only with the ERP right');
	pg_assert_same('Contact', $contacts[4]['name'], 'an e-mail address is not given for a name');
	pg_assert_same(5, $contacts[5]['id'], 'who may open it gets the whole row');
	pg_assert_same(array(0, '', 'ada@example.com', 9), array($contacts[6]['id'], $contacts[6]['url'], $contacts[6]['email'], $contacts[6]['file_id']), 'in full, without a way to its screen');
	pg_assert_same(array('id' => 0, 'name' => 'ada', 'url' => ''), array_slice($run['out'][6]['users'][0], 4), 'its user by name');
}

function person_records_test_tags($tokens)
{
	return array_map(function ($token) {
		return $token['sigil'] . $token['type'] . ':' . $token['id'];
	}, $tokens);
}

function test_person_records_workspace_ties_are_read_by_seen_or_not()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	$rows = array(
		'contact_id' => 5,
		'contact'    => array('id' => '5', 'first_name' => 'Ada', 'last_name' => '', 'company' => '', 'email_address' => ''),
		'users'      => array(array('user_id' => '40', 'user_username' => 'ada', 'user_email' => '', 'user_role' => '3', 'user_contact' => '5')),
		'accounts'   => array(array('id' => '70', 'contact_id' => '5', 'kind' => 'customer', 'title' => 'Ada', 'balance' => '0', 'status' => 'active')),
	);

	pg_assert_same(array('#contact:5', '#erp_account:70'), person_records_test_tags(ws_customer_tie_tokens('user_account', 40, $rows)), 'every tie, not the customer itself');
	pg_assert_same(array('#contact:5', '#user_account:40', '#erp_account:70'), person_records_test_tags(ws_customer_tie_tokens('user_account', 41, $rows)), 'another user is a tie');
}

function test_person_records_workspace_links_are_the_ties_seen()
{
	$run = person_records_test_run('require PG_FUNCTIONS_DIR . "/includes/workspace/customer.php"; $out = array(ws_customer_links($admin, "user_account", 40), ws_customer_links($group, "user_account", 40), ws_customer_links($nobody, "contact", 5), ws_customer_links($clerk + array("linked_contact" => "all"), "erp_account", 70), ws_customer_links($admin, "contact", 999));');

	if ($run === null) {
		return;
	}

	$tags = array_map('person_records_test_tags', $run['out']);

	pg_assert_same(array('#contact:5', '#user_account:41', '#erp_account:70', '#erp_account:71'), $tags[0], 'every tie, not the customer itself');
	pg_assert_same(array('#contact:5'), $tags[1], 'the contact alone');
	pg_assert_same(array(), $tags[2], 'none');
	pg_assert_same(array('#erp_account:71'), $tags[3], 'a contact that cannot be opened is no tag');
	pg_assert_same(array(), $tags[4], 'nobody');
}

// Edit Contact names the contact's user and Edit User the user's contact to a
// reader who may not open it; records further away stay closed.
function test_person_records_direct_names_keep_the_name_of_the_tied_record_only()
{
	$run = person_records_test_run('$out = array(pg_person_records("contact", 5, $group + $direct), pg_person_records("contact", 5, $group), pg_person_records("user_account", 40, $nobody + $direct), pg_person_records("erp_account", 70, $clerk + $direct), pg_person_records("contact", 5, $manager + $direct));');

	if ($run === null) {
		return;
	}

	list($contact, $workspace, $user, $account, $manager) = $run['out'];
	$closed_user = person_records_test_closed('user_account', 'User');
	$closed_account = person_records_test_closed('erp_account', 'Current account');

	pg_assert_same(array('type' => 'user_account', 'kind' => 'User', 'own' => false, 'known' => true, 'id' => 0, 'name' => 'ada', 'url' => ''), $contact['users'][0], 'the name and no more');
	pg_assert_same(array($closed_account, $closed_account), $contact['accounts'], 'an account keeps its kind');
	pg_assert_same(array($closed_user, $closed_user), $workspace['users'], 'only when it is asked for');
	pg_assert_same('Ada Byron Engine Ltd', $user['contact']['name'], 'the contact of a user');
	pg_assert_same(array(0, '', ''), array($user['contact']['id'], $user['contact']['url'], $user['contact']['email']), 'by its name alone');
	pg_assert_same(array(person_records_test_closed('user_account', 'User', true), $closed_user), $user['users'], 'the other user of the contact is further away');
	pg_assert_same(person_records_test_closed('contact', 'Contact'), $account['contact'], 'an account has no direct tie');
	pg_assert_same(array(40, 41), array_column($manager['users'], 'id'), 'who sees users gets the whole row');
}

function test_person_records_card_names_a_closed_user_without_a_link()
{
	$run = person_records_test_run('$out = array(pg_person_records_card_html(pg_person_records("contact", 5, $group + $direct), array("open_account" => false)), pg_person_records_card_html(pg_person_records("contact", 5, $manager + $direct)), pg_person_records_card_html(pg_person_records("contact", 7, $group + array("contacts" => true) + $direct), array("missing" => "<p>none</p>")));', false);

	if ($run === null) {
		return;
	}

	list($clerk, $manager, $empty) = $run['out'];

	pg_assert_contains('<b>ada</b><span>User</span>', $clerk, 'the name is told');
	pg_assert_false(strpos($clerk, '<a ') !== false, 'and nothing on the card is a link');
	pg_assert_false(strpos($clerk, 'ada@example.com') !== false, 'nor is the e-mail told');
	pg_assert_contains('href="/site/pinegrap/edit_user.php?id=40"', $manager, 'a lower role opens');
	pg_assert_same(1, substr_count($manager, '<a '), 'another manager does not');
	pg_assert_contains('<b>ada.manager</b>', $manager, 'and is named');
	pg_assert_contains('<p>none</p>', $empty, 'no user tied');
}

function test_person_records_card_of_a_user_links_its_contact()
{
	$run = person_records_test_run('$out = array(pg_person_records_card_html(pg_person_records("user_account", 40, $admin + $direct), array("send_to" => "/a?b=1")), pg_person_records_card_html(pg_person_records("user_account", 50, $admin + $direct), array("missing" => "<p>none</p>", "open_account" => true)), pg_person_records_card_html(pg_person_records("user_account", 40, $nobody + $direct), array("open_account" => true)));', false);

	if ($run === null) {
		return;
	}

	list($card, $alone, $closed) = $run['out'];

	pg_assert_same(2, substr_count($card, 'href="/site/pinegrap/edit_contact.php?id=5&amp;send_to=%2Fa%3Fb%3D1"'), 'the row and Open contact, with the way back');
	pg_assert_contains('src="/site/face-9.jpg?v=1"', $card, 'the picture');
	pg_assert_contains('<span>Contact</span><span>ada@example.com</span><span>Member ID: M-1</span>', $card, 'its lines');
	pg_assert_false(strpos($card, 'ada.manager') !== false, 'the other user of the contact is not on it');
	pg_assert_contains('<p>none</p>', $alone, 'no contact tied');
	pg_assert_false(strpos($alone, 'add_erp_account.php') !== false, 'no account without a contact');
	pg_assert_contains('<b>Ada Byron Engine Ltd</b>', $closed, 'a closed contact is named');
	pg_assert_false(strpos($closed, '<a ') !== false, 'without a link');
}

function test_person_records_ledger_line_asks_the_erp_right()
{
	$run = person_records_test_run('$contact = array("id" => 5, "own" => true); $none = array("contact" => $contact, "accounts" => array()); $closed = array("contact" => $contact, "accounts" => array(array("known" => false)));'
		. ' $out = array(pg_person_ledger_html($none, true), pg_person_ledger_html($none, false), pg_person_ledger_html($closed, true), pg_person_ledger_html(array("contact" => null, "accounts" => array()), true),'
		. ' pg_person_may_open_account(array("role" => 2)), pg_person_may_open_account(array("role" => 3, "manage_erp" => "1")), pg_person_may_open_account(array("role" => 3, "manage_erp" => "1", "manage_erp_readonly" => "1")), pg_person_may_open_account(array("role" => 3)));');

	if ($run === null) {
		return;
	}

	pg_assert_contains('href="add_erp_account.php?contact_id=5"', $run['out'][0], 'no account yet: open one');
	pg_assert_same(array('', '', ''), array_slice($run['out'], 1, 3), 'without the right, a closed account, no contact');
	pg_assert_same(array(true, true, false, false), array_slice($run['out'], 4), 'a manager, a clerk, a read-only accountant, nobody');
}

// A contact's accounts on one card: the balance alone names none of them, and
// a closed account's zero looks like an open one's.
function test_person_records_ledger_line_tells_the_accounts_apart()
{
	$run = person_records_test_run('$row = function ($title, $balance, $status = "active", $own = false) { return array("id" => 70, "own" => $own, "known" => true, "name" => $title, "url" => "a.php", "status" => $status, "balance" => $balance); };'
		. ' $draw = function ($accounts) { return trim(preg_replace("/\\s+/", " ", strip_tags(pg_person_ledger_html(array("contact" => array("id" => 5), "accounts" => $accounts), false)))); };'
		. ' $out = array($draw(array($row("Engine Ltd", 12345))), $draw(array($row("Engine Ltd", 0, "passive"))), $draw(array($row("Engine Ltd", 12345), $row("Ada <Shop>", -500, "passive"))), $draw(array($row("Open Ltd", 900, "active", true), $row("Engine Ltd", 12345))));');

	if ($run === null) {
		return;
	}

	pg_assert_same('Ledger account: 123.45 owes you', $run['out'][0], 'one account needs no name');
	pg_assert_same('Ledger account: 0.00 Passive', $run['out'][1], 'a closed one is marked');
	pg_assert_same('Engine Ltd: 123.45 owes youAda &lt;Shop&gt;: 5.00 you owe Passive', $run['out'][2], 'several go by their titles');
	pg_assert_same('Engine Ltd: 123.45 owes you', $run['out'][3], 'another account beside the open one is never taken for it');
}

// A contact with more users or accounts than are read: the card says so.
function test_person_records_what_is_left_out_is_said()
{
	$run = person_records_test_run('$more = function ($users, $accounts) { for ($i = 0; $i < $users; $i++) { $GLOBALS["users"][] = array("user_id" => (string) (100 + $i), "user_username" => "u" . $i, "user_email" => "", "user_role" => "3", "user_contact" => "7"); } for ($i = 0; $i < $accounts; $i++) { $GLOBALS["contact_accounts"][7][] = 200 + $i; $GLOBALS["accounts"][] = array("id" => (string) (200 + $i), "contact_id" => "7", "kind" => "customer", "title" => "A" . $i, "balance" => "0", "status" => "active"); } };'
		. ' $card = function ($viewer) use ($direct) { return pg_person_records_card_html(pg_person_records("contact", 7, $direct + $viewer)); };'
		. ' $count = function ($html) { return array(substr_count($html, "pg-contact-card"), substr_count($html, "edit_erp_account.php"), substr_count($html, "Only the first of them are listed.")); };'
		. ' $more(PG_PERSON_USERS_MAX, PG_PERSON_ACCOUNTS_MAX - 1); $out[] = $count($card($admin)); $more(1, 0); $out[] = $count($card($admin)); $more(0, 1); $out[] = $count($card($admin)); $out[] = $count($card($nobody));'
		. ' $out[] = array(PG_PERSON_USERS_MAX, PG_PERSON_ACCOUNTS_MAX);');

	if ($run === null) {
		return;
	}

	list($users, $accounts) = $run['out'][4];

	pg_assert_true(($users >= 20) && ($accounts >= 20), 'a contact with four users or six accounts is shown whole');
	pg_assert_same(array($users, $accounts, 0), $run['out'][0], 'as many as are read: nothing is left out');
	pg_assert_same(array($users, $accounts, 1), $run['out'][1], 'one user more');
	pg_assert_same(array($users, $accounts, 2), $run['out'][2], 'and one account more');
	pg_assert_same(array($users, 0, 1), $run['out'][3], 'without the ERP right nothing tells of the accounts');
}

function test_person_records_screens_draw_the_one_card()
{
	foreach (array('edit_contact.php' => "'contact'", 'edit_user.php' => "'user_account'") as $file => $type) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('pg_person_records(' . $type . ", \$id, array('direct_names' => true) + pg_person_viewer(\$user))", $source, $file . ' reads the ties once');
		pg_assert_contains('pg_person_records_card_html($person_records', $source, $file . ' draws the card');
		pg_assert_false(strpos($source, 'erp_accounts') !== false, $file . ' writes no ledger line of its own');
	}

	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/customer.php'), 'direct_names') !== false, 'the Workspace keeps the kind only');
}
