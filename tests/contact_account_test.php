<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which ERP account a contact number stands for (includes/fn/contact_account.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/account_card_write_run.php');

$contact_account = PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php';

if (is_file($contact_account)) {
	require_once($contact_account);
}

function _contact_account_told($state, $id, array $accounts = array(), $repair = false)
{
	return array('state' => $state, 'id' => $id, 'accounts' => $accounts, 'repair' => $repair);
}

function test_contact_account_the_card_names_it()
{
	pg_assert_same(_contact_account_told('theirs', 5), pg_contact_account_told(5, array(5 => 100), 0));
	pg_assert_same(_contact_account_told('theirs', 5), pg_contact_account_told(5, array(5 => 100), 500), 'however old it is');
	pg_assert_same(_contact_account_told('theirs', 5), pg_contact_account_told(5, array(4 => 900, 5 => 100, 6 => 900), 500), 'whatever else carries the number');
}

function test_contact_account_the_day_of_the_number_tells()
{
	pg_assert_same(_contact_account_told('theirs', 5, array(), true), pg_contact_account_told(0, array(5 => 501), 500), 'newer: theirs, the card is repaired');
	pg_assert_same(_contact_account_told('none', 0), pg_contact_account_told(0, array(5 => 500), 500), 'as old as the day: the earlier holder\'s');
	pg_assert_same(_contact_account_told('theirs', 6, array(), true), pg_contact_account_told(0, array(5 => 100, 6 => 900), 500), 'one of each');
	pg_assert_same(_contact_account_told('undecided', 0, array(6, 7)), pg_contact_account_told(0, array(5 => 100, 6 => 900, 7 => 901), 500), 'two newer: nobody chooses');
	pg_assert_same(_contact_account_told('none', 0), pg_contact_account_told(9, array(5 => 100), 500), 'a card naming an account of another number is silent');
}

// An order made up to the day of the number is the earlier holder's.
function test_contact_account_of_an_older_order()
{
	pg_assert_same(_contact_account_told('theirs', 5), pg_contact_account_told(6, array(5 => 100, 6 => 900), 500, 400), 'the one that carried the number then');
	pg_assert_same(_contact_account_told('theirs', 5), pg_contact_account_told(6, array(5 => 100, 6 => 900), 500, 500), 'the day itself');
	pg_assert_same(_contact_account_told('undecided', 0), pg_contact_account_told(6, array(6 => 900), 500, 400), 'none: no account of today\'s holder');
	pg_assert_same(_contact_account_told('undecided', 0), pg_contact_account_told(6, array(6 => 100), 500, 400), 'the card names it: today\'s holder\'s');
	pg_assert_same(_contact_account_told('undecided', 0), pg_contact_account_told(0, array(), 500, 400));
	pg_assert_same(_contact_account_told('undecided', 0, array(4, 5)), pg_contact_account_told(6, array(4 => 90, 5 => 100, 6 => 900), 500, 400), 'two then: nobody chooses');
	pg_assert_same(_contact_account_told('theirs', 6), pg_contact_account_told(6, array(5 => 100, 6 => 900), 500, 501), 'made after the day');
	pg_assert_same(_contact_account_told('theirs', 6), pg_contact_account_told(6, array(6 => 900), 0, 400), 'a number whose day is not known');
}

function test_contact_account_without_a_day_nobody_guesses()
{
	pg_assert_same(_contact_account_told('undecided', 0, array(5)), pg_contact_account_told(0, array(5 => 100), 0));
	pg_assert_same(_contact_account_told('undecided', 0, array(5)), pg_contact_account_told(9, array(5 => 100), 0));
	pg_assert_same(_contact_account_told('none', 0), pg_contact_account_told(0, array(), 0), 'no account at all');
}

// The last line of the link decides the day, when it is of this number.
function test_contact_account_day()
{
	pg_assert_same(100, pg_contact_account_day(100, 7, array()));
	pg_assert_same(300, pg_contact_account_day(100, 7, array(array('created_at' => '200', 'after_json' => '{"contact_id":"8"}'), array('created_at' => '300', 'after_json' => '{"contact_id":"7"}'))));
	pg_assert_same(100, pg_contact_account_day(100, 7, array(array('created_at' => '300', 'after_json' => '{"contact_id":"7"}'), array('created_at' => '400', 'after_json' => ''))), 'let go since');
	pg_assert_same(100, pg_contact_account_day(100, 7, array(array('created_at' => '300', 'after_json' => 'x'))));
}

/**
 * Every function with a query that goes from a contact number to an ERP
 * account or back by itself, as file: function.
 */
function _contact_account_own_queries()
{
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$source = ($file->getExtension() === 'php') ? str_replace("\r", '', (string) file_get_contents($file->getPathname())) : '';

		if ((strpos($source, 'erp_accounts') === false) || (strpos($source, 'contact_id') === false)) {
			continue;
		}

		// Cut at every top-level function; a query ends with its statement.
		foreach (preg_split('/^(?=function )/m', $source) as $part) {
			foreach (preg_split('/;\s*\n/', $part) as $statement) {
				// The contact of an order, beside the account the order names.
				$statement = preg_replace('/contacts( c)? ON (contacts|c)\.id = (orders|o)\.contact_id/', '', $statement);

				if (preg_match('/\b(FROM|JOIN)\s+erp_accounts\b/', $statement)
					&& preg_match('/contact_id\s*(=|IN\b|>)|=\s*\w+\.contact_id\b/', $statement)) {
					$name = preg_match('/^function (\w+)/', $part, $match) ? $match[1] : '';
					$found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1)) . ': ' . $name;
					break;
				}
			}
		}
	}

	sort($found);

	return $found;
}

function test_contact_account_has_a_closed_list_of_queries()
{
	pg_assert_same(array(
		'add_order.php: add_order_json', // the accounts without a contact
		'includes/erp/accounts.php: erp_accounts_unlinked_contacts_sql', // with pg_contact_account_earlier_sql()
		'includes/erp/books_start.php: erp_order_has_buyer_sql', // whether an order had a buyer at all
		'includes/erp/notify.php: erp_overdue_notify_candidates', // joins the contact of pg_contact_accounts_theirs()
		'includes/fn/contact_account.php: pg_contact_account_earlier_sql',
		'includes/fn/contact_account.php: pg_contact_account_of_order',
		'includes/fn/contact_account.php: pg_contact_accounts',
		'includes/fn/contact_account.php: pg_contact_accounts_all',
		'includes/fn/contact_account.php: pg_contact_accounts_theirs',
		'includes/fn/contact_account.php: pg_contact_of_account',
		'includes/fn/contact_merge_move.php: pg_contact_holder_left', // less what pg_contact_account_held() holds
		'includes/fn/erp_account_address.php: pg_erp_account_address', // the three of addresses: named by the card too
		'includes/fn/erp_account_address.php: pg_erp_account_addresses',
		'includes/fn/erp_account_list.php: pg_erp_account_list_from', // joins the contact pg_contact_of_account() answers
		'includes/fn/erp_account_postal.php: pg_erp_postal_rows',
		'includes/fn/local_order.php: pg_local_order_account_open', // asks pg_contact_account_holder() next
		'includes/fn/privacy_tied_records.php: pg_privacy_tied_accounts', // asks pg_contact_account_holder() next
		'includes/local_sale.php: local_sale_account_or_sql', // named by the card too
	), _contact_account_own_queries(), 'a reader asks includes/fn/contact_account.php whose an account is, never the number alone');
}

function _contact_account_run_check($expected, $code, $message = '')
{
	$got = pg_test_account_card_write_run($code);

	if ($got !== null) {
		pg_assert_same($expected, $got, $message);
	}
}

// Contact 1 has the number since 500: 20 and 21 are older, 22 and 23 newer.
function _contact_account_run_rows($card)
{
	return '$pdo->exec("INSERT INTO erp_accounts (id, contact_id, created_at) VALUES (20, 1, 100), (21, 1, 500), (22, 1, 501), (23, 1, 900)"); $pdo->exec("UPDATE contacts SET erp_account_id = ' . $card . ' WHERE id = 1"); ';
}

function test_contact_account_asked_from_either_side()
{
	$ask = 'echo json_encode(array(pg_contact_account_all(1), array_map(function ($id) { return pg_contact_account_holder($id, 1); }, array(20, 21, 22, 23)), pg_contact_of_account(20), pg_contact_of_account(22)));';

	_contact_account_run_check(array(array(22, 23), array('earlier', 'earlier', 'theirs', 'theirs'), 0, 1), _contact_account_run_rows(23) . '$since = array(1 => 500); ' . $ask, 'the card names one: the newer ones are shown with it');
	_contact_account_run_check(array(array(22, 23, 20), array('theirs', 'earlier', 'theirs', 'theirs'), 1, 1), _contact_account_run_rows(20) . '$since = array(1 => 500); ' . $ask, 'an older one the card names');
	_contact_account_run_check(array(array(), array('earlier', 'earlier', 'undecided', 'undecided'), 0, 0), _contact_account_run_rows(0) . '$since = array(1 => 500); ' . $ask, 'two newer, a silent card');
	_contact_account_run_check(array(array(), array('undecided', 'undecided', 'undecided', 'undecided'), 0, 0), _contact_account_run_rows(0) . $ask, 'no day');
	_contact_account_run_check(array(array(20, 21, 22, 23), array('theirs', 'theirs', 'theirs', 'theirs'), 1, 1), _contact_account_run_rows(23) . $ask, 'a number never given again');
	_contact_account_run_check(array('', array(), 0), 'echo json_encode(array(pg_contact_account_holder(8, 0), pg_contact_account_all(0), pg_contact_of_account(8)));', 'an account without a contact');
}

function test_contact_account_held_counts_what_nobody_can_tell()
{
	$ask = 'echo json_encode(array(pg_contact_account_held(array(1, 3)), pg_contact_account_held(array(1, 3), true)));';

	_contact_account_run_check(array(array('22' => 1, '23' => 1, '9' => 3), array('9' => 3)), _contact_account_run_rows(0) . '$since = array(1 => 500); ' . $ask);
	_contact_account_run_check(array(array('9' => 3, '23' => 1), array('9' => 3, '23' => 1)), _contact_account_run_rows(23) . '$since = array(1 => 500); ' . $ask);
}

// From the accounts' side for a list: what each is told alone.
function test_contact_account_theirs_of_a_list()
{
	$ask = 'function db_values($sql) { return array_column(db_items($sql), "contact_id"); } $ids = array(8, 9, 20, 21, 22, 23); $alone = array_values(array_filter($ids, function ($id) { return pg_contact_of_account($id) > 0; })); $list = pg_contact_accounts_theirs($ids); echo json_encode(array($list, $list === $alone, pg_contact_accounts_theirs(array()), pg_contact_accounts_theirs(array(8))));';

	_contact_account_run_check(array(array(9, 22, 23), true, array(), array()), _contact_account_run_rows(23) . '$since = array(1 => 500); ' . $ask, 'the newer ones');
	_contact_account_run_check(array(array(9, 20, 22, 23), true, array(), array()), _contact_account_run_rows(20) . '$since = array(1 => 500); ' . $ask, 'an older one the card names');
	_contact_account_run_check(array(array(9), true, array(), array()), _contact_account_run_rows(0) . $ask, 'nobody can tell');
}

// Lists ask for many contacts at once: one query while every card speaks.
function test_contact_account_asks_once_for_a_list()
{
	_contact_account_run_check(array(1, 1), '$asked = array(); foreach (array(array(3), array(1, 2, 3)) as $ids) { $queries = 0; pg_contact_accounts($ids); $asked[] = $queries; } echo json_encode($asked);');
}

// Account 8 carries the number of contact 1 and nobody can tell whose it is.
function test_contact_account_choice_on_the_form()
{
	$start = '$pdo->exec("UPDATE erp_accounts SET contact_id = 1 WHERE id = 8"); ';
	$press = function ($choice) { return '$row = erp_account(8); $done = erp_account_contact_choose($row, ' . $choice . '); echo json_encode(array($done["success"], state()["cards"], state()["accounts"], $logged, erp_account_contact_choice_html(erp_account(8), true)));'; };

	_contact_account_run_check(array(true, array(8, 0, 9), array(1, 3), array(array(8, 0, 1)), ''), $start . $press('"link"'), 'linked: both sides, and a line');
	_contact_account_run_check(array(true, array(0, 0, 9), array(0, 3), array(array(8, 1, 0)), ''), $start . $press('"let_go"'), 'let go: the account carries no number');

	foreach (array('"other"', 'array("link")', '""') as $choice) {
		_contact_account_run_check(array(false, array(0, 0, 9), array(1, 3), array()), $start . '$done = erp_account_contact_choose(erp_account(8), ' . $choice . '); echo json_encode(array($done["success"], state()["cards"], state()["accounts"], $logged));', $choice);
	}

	_contact_account_run_check(array(false, array(8, 0, 9), array(1, 3)), $start . '$row = erp_account(8); erp_account_link_contact(8, 1); $done = erp_account_contact_choose($row, "let_go"); echo json_encode(array($done["success"], state()["cards"], state()["accounts"]));', 'answered by somebody else meanwhile');

	$got = pg_test_account_card_write_run($start . 'echo json_encode(array(erp_account_contact_choice_html(erp_account(8), true), erp_account_contact_choice_html(erp_account(8), false), erp_account_contact_choice_html(erp_account(9), true)));');

	if ($got !== null) {
		pg_assert_same(2, substr_count($got[0], 'name="contact_choice"'));
		pg_assert_contains('contact number 1,', $got[0], 'which number it carries');
		pg_assert_false(strpos($got[1], '<button') !== false, 'a reader is told alone');
		pg_assert_same('', $got[2], 'nothing to choose');
	}
}

// Edit Account draws no contact for a number nobody can tell the holder of,
// and a refused save draws the form the same way again.
function test_contact_account_a_refused_save_picks_nobody()
{
	$ask = 'echo json_encode(array_map(function ($id) { return erp_account_form_contact_shown(erp_account($id)); }, array(8, 9, 20, 22)));';

	_contact_account_run_check(array(0, 3, 0, 1), _contact_account_run_rows(0) . '$pdo->exec("DELETE FROM erp_accounts WHERE id = 23"); $since = array(1 => 500); ' . $ask, 'no contact, its own, an earlier holder\'s, the newer one');
	_contact_account_run_check(array(0, 3, 0, 0), _contact_account_run_rows(0) . $ask, 'nobody can tell');

	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_account.php'));
	$stored = strpos($source, "\$liveform->assign_field_value(\$column, (string) \$account[\$column]);");
	$back = strpos($source, "if (\$gone || in_array('contact_id', \$untouched, true)) {\n        \$liveform->assign_field_value('contact_id', (string) erp_account_form_contact_shown(\$account));");
	$refused = strpos($source, 'if ($liveform->check_form_errors() == true) {', (int) $stored);

	pg_assert_true(($stored !== false) && ($back > $stored) && ($refused > $back), 'the contact goes back before the first refusal');
}

// Why no account is billed: the notice of an order.
function test_contact_account_an_order_says_why_nobody_is_billed()
{
	$ask = function ($order) { return 'echo json_encode(erp_order_no_account_key(' . $order . '));'; };
	$rows = _contact_account_run_rows(0) . '$since = array(1 => 500); ';

	_contact_account_run_check(array('no_contact', array()), $ask('array("contact_id" => 0)'));
	_contact_account_run_check(array('contact_missing', array()), $ask('array("contact_id" => 77, "order_date" => 9)'));
	_contact_account_run_check(array('account_undecided', array('22, #23')), $rows . $ask('array("contact_id" => 1, "order_date" => 600)'));
	_contact_account_run_check(array('order_before_contact', array()), _contact_account_run_rows(23) . '$since = array(1 => 500); ' . $ask('array("contact_id" => 1, "order_date" => 400)'));
}

// Several accounts under one number: all of them that are the contact's count.
function test_contact_account_every_account_of_the_contact_counts()
{
	$world = '$pdo->exec("INSERT INTO erp_accounts (id, contact_id, created_at) VALUES (20, 1, 100), (21, 1, 200), (22, 2, 900)");
		$pdo->exec("UPDATE contacts SET erp_account_id = 20 + 2 * (id - 1) WHERE id < 3");
		$pdo->exec("CREATE TABLE erp_invoices (id INTEGER, account_id INTEGER, direction TEXT, doc_type TEXT, status TEXT)");
		$pdo->exec("CREATE TABLE erp_account_transactions (account_id INTEGER, kind TEXT, amount INTEGER, doc_date TEXT)");
		$pdo->exec("CREATE TABLE orders (id INTEGER, contact_id INTEGER, status TEXT)");
		$pdo->exec("INSERT INTO erp_invoices VALUES (1, 21, \'sales\', \'invoice\', \'paid\')");
		$pdo->exec("INSERT INTO erp_account_transactions VALUES (21, \'opening\', 5, \'2026-01-01\')");
		define("PG_LEAD_JOURNEY_LEAD", 1);
		function pg_schema_has($table, $column = null) { return true; }
		function pg_order_own_sale_sql() { return ""; }
		function pg_contact_since_sql($table, $contacts) { return ""; }
		function pg_contact_since_all() { global $since; return $since; }
		foreach (array("lead_touch.php" => "pg_lead_touch_earlier", "erp_openings.php" => "erp_openings_dates") as $file => $name) {
			preg_match("/^function " . $name . "\\(.*?^}$/ms", str_replace("\r\n", "\n", file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/" . $file)), $found);
			eval(preg_replace("/require_once\\(PG_FUNCTIONS_DIR[^;]*;/", "", $found[0]));
		} ';
	$ask = '$queries = 0; $all = pg_contact_accounts_all(array(1, 2, 3)); $asked = $queries; ksort($all);
		echo json_encode(array($all, $asked, pg_lead_touch_earlier(2, 1, "order", 7), erp_openings_dates()["contact"]));';

	_contact_account_run_check(array(array('1' => array(20, 21), '2' => array(22), '3' => array(9)), 2, true, array('1' => '2026-01-01')), $world . $ask, 'a number never given again');
	_contact_account_run_check(array(array('1' => array(21), '2' => array(22), '3' => array(9)), true, array('1' => '2026-01-01')), $world . '$pdo->exec("UPDATE contacts SET erp_account_id = 0 WHERE id = 1"); $since = array(1 => 150); ' . str_replace('$asked, ', '', $ask), 'an account made since the day');
	_contact_account_run_check(array(array('2' => array(22), '3' => array(9)), false, array()), $world . '$pdo->exec("UPDATE contacts SET erp_account_id = 0 WHERE id = 1"); $since = array(1 => 500); ' . str_replace('$asked, ', '', $ask), 'none made since');
}
