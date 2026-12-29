<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an erasure says beforehand of the books it leaves open
 * (includes/fn/privacy_open_books.php): the orders nobody can invoice once
 * the contact is gone from them, and the deposits still held.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_open_books.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The orders named are exactly the ones that are on the list "Orders without
// an Invoice" and leave it when the erasure takes the contact off them.
function test_privacy_open_books_names_the_orders_the_list_loses()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE contacts (id INTEGER)');
	$pdo->exec('CREATE TABLE erp_accounts (id INTEGER, contact_id INTEGER)');
	$pdo->exec('CREATE TABLE orders (id INTEGER, order_number TEXT, contact_id INTEGER, status TEXT, erp_invoice_id INTEGER, erp_invoiced_outside INTEGER, order_date INTEGER, follows_kind TEXT, erp_account_id INTEGER)');
	$pdo->exec('INSERT INTO contacts VALUES (1), (2)');
	// The account of contact 3 outlived the contact.
	$pdo->exec('INSERT INTO erp_accounts VALUES (7, 1), (8, 3)');
	$rows = array(
		'waiting'                => array(1, 'complete', 0, 0, 6000, '', 0),
		'invoiced'               => array(1, 'complete', 5, 0, 6000, '', 0),
		'invoiced elsewhere'     => array(1, 'complete', 0, 1, 6000, '', 0),
		'before the books'       => array(1, 'complete', 0, 0, 4000, '', 0),
		'cancelled'              => array(1, 'cancelled', 0, 0, 6000, '', 0),
		'account of its own'     => array(1, 'complete', 0, 0, 6000, '', 7),
		'another person'         => array(2, 'complete', 0, 0, 6000, '', 0),
		'account without contact' => array(3, 'exported', 0, 0, 6000, '', 0),
		'no buyer already'       => array(0, 'complete', 0, 0, 6000, '', 0),
	);
	$id = 0;

	foreach ($rows as $number => $row) {
		$pdo->prepare('INSERT INTO orders VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_merge(array(++$id, $number), $row));
	}

	$facts = array('start' => 5000, 'outside' => true, 'resent' => true);
	$list = function () use ($pdo, $facts) {
		return $pdo->query('SELECT orders.order_number FROM orders LEFT JOIN contacts ON contacts.id = orders.contact_id WHERE '
			. erp_order_to_invoice_sql('waiting', 'orders', $facts) . ' AND ' . erp_order_has_buyer_sql() . ' ORDER BY orders.id')->fetchAll(PDO::FETCH_COLUMN);
	};
	$named = $pdo->query(pg_privacy_orders_to_invoice_sql('orders.id IN (1, 2, 3, 4, 5, 6, 8, 9)', $facts))->fetchAll(PDO::FETCH_ASSOC);
	$before = $list();
	$pdo->exec('UPDATE orders SET contact_id = 0 WHERE id <> 7');
	$lost = array_values(array_diff($before, $list()));

	pg_assert_same(array('waiting', 'account without contact'), $lost, 'the list loses these');
	pg_assert_same($lost, array_column($named, 'order_number'), 'and these are named');
}

function test_privacy_open_books_says_it_with_links()
{
	pg_assert_same('', pg_privacy_open_books_html(array()), 'an older scope');
	pg_assert_same('', pg_privacy_open_books_html(array('to_invoice' => array())), 'nothing open');
	$html = pg_privacy_open_books_html(array('to_invoice' => array(12 => '10<4', 15 => '#15')));
	pg_assert_contains('Invoice them first.', $html, 'what to do');
	pg_assert_contains('<a href="view_order.php?id=12">10&lt;4</a>', $html, 'the first order');
	pg_assert_contains('<a href="view_order.php?id=15">#15</a>', $html, 'the second order');

	$many = pg_privacy_open_books_html(array('to_invoice' => array_fill(1, 103, 'N')));
	pg_assert_same(100, substr_count($many, 'view_order.php?id='), 'at most a hundred links');
	pg_assert_contains('and 3 more', $many, 'the rest as a number');
}

// A deposit is said with its amount and the receipt it is given back from,
// also when no order waits.
function test_privacy_open_books_says_a_held_deposit()
{
	$html = pg_privacy_open_books_html(array('held_deposits' => array(
		array('text' => 'Deposit held: 200 & 5.', 'receipts' => array(4, 9)),
		array('text' => 'Deposit held: 30 EUR.', 'receipts' => array(11)),
	)));
	pg_assert_contains('Deposit held: 200 &amp; 5. After the erasure', $html, 'how much');
	pg_assert_same(2, substr_count($html, 'Give it back first.'), 'each account and currency by itself');

	foreach (array(4, 9, 11) as $id) {
		pg_assert_contains('<a href="erp_receipt.php?id=' . $id . '">Receipt #' . $id . '</a>', $html, 'its receipt');
	}
}

// The deposits are those of the person's accounts, the part still held.
function test_privacy_open_books_reads_held_deposits()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', sys_get_temp_dir() . '/pg_open_books_' . getmypid());
define('ERP_ENABLED', true);
mkdir(PG_FUNCTIONS_DIR . '/includes/erp', 0700, true);
file_put_contents(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php', "<?php\n");
function pg_schema_has($table, $column) { return false; }
function erp_held_deposit_rows($ids) {
	$all = array(
		array('account_id' => 3, 'cash_id' => 4, 'currency' => 'GBP', 'left' => 200),
		array('account_id' => 3, 'cash_id' => 6, 'currency' => 'EUR', 'left' => 50),
		array('account_id' => 3, 'cash_id' => 9, 'currency' => 'GBP', 'left' => 100),
		array('account_id' => 5, 'cash_id' => 12, 'currency' => 'GBP', 'left' => 700));
	return array_values(array_filter($all, function ($row) use ($ids) { return in_array($row['account_id'], $ids, true); }));
}
function erp_held_deposit_sums($rows) { $sums = array(); foreach ($rows as $row) { $sums[$row['account_id']][$row['currency']]['amount'] = ($sums[$row['account_id']][$row['currency']]['amount'] ?? 0) + $row['left']; } return $sums; }
function erp_held_deposit_staff_texts($amounts) { return array(key($amounts) . ' ' . current($amounts)); }
require $pg_dir . '/includes/fn/privacy_open_books.php';
echo json_encode(pg_privacy_open_books_scope(array('order_ids' => array(), 'account_ids' => array(3)))['held_deposits']);
unlink(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
rmdir(PG_FUNCTIONS_DIR . '/includes/erp');
rmdir(PG_FUNCTIONS_DIR . '/includes');
rmdir(PG_FUNCTIONS_DIR);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('text' => 'GBP 300', 'receipts' => array(4, 9)), array('text' => 'EUR 50', 'receipts' => array(6))), $run, 'the deposits of account 3 alone');
}

// The erasure reads it before it writes, and both screens draw it before it
// runs and not after.
function test_privacy_open_books_is_read_and_drawn()
{
	$state = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');
	$read = strpos($state, 'pg_privacy_open_books_scope($scope)');
	pg_assert_true($read !== false, 'the erasure reads it');
	pg_assert_true($read < strpos($state, "\$result['tables'] = pg_privacy_erase_run(\$scope, false)"), 'before it writes');
	pg_assert_contains("\$done ? '' : pg_privacy_vat_unshown_html(\$scope) . pg_privacy_open_books_html(\$scope)", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_names_left.php'), 'drawn before the erasure alone');
	pg_assert_contains("!empty(\$dry['scope']['to_invoice'])", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php'), 'the Answer tab draws the card for it alone');
	pg_assert_contains("!empty(\$dry['scope']['held_deposits'])", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php'), 'and for a deposit alone');
	pg_assert_contains("!empty(\$dry['scope']['open_balances'])", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php'), 'and for an open balance alone');
}

// An unpaid invoice, or money paid too much, is said with its sum and the
// account: afterwards there is nobody to remind or to pay back.
function test_privacy_open_books_says_an_open_balance()
{
	$html = pg_privacy_open_books_html(array('open_balances' => array(
		array('account' => 7, 'text' => pg_privacy_open_balance(26562, '265.62 & co')),
		array('account' => 9, 'text' => pg_privacy_open_balance(-1000, '10.00')),
	)));

	pg_assert_contains('The person still owes you 265.62 &amp; co.', $html, 'what is owed');
	pg_assert_contains('You owe the person 10.00.', $html, 'what was paid too much');
	pg_assert_contains('<a href="edit_erp_account.php?id=7">Account #7</a>', $html, 'the account');
	pg_assert_contains('<a href="edit_erp_account.php?id=9">Account #9</a>', $html, 'the second account');
}

// The balance is read without the deposits held, which have a line of their
// own, and in the account's own currency.
function test_privacy_open_books_reads_open_balances()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', sys_get_temp_dir() . '/pg_open_balances_' . getmypid());
define('ERP_ENABLED', true);
mkdir(PG_FUNCTIONS_DIR . '/includes/erp', 0700, true);
file_put_contents(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php', "<?php\n");
function pg_schema_has($table, $column) { return $table === 'erp_accounts' && $column === 'balance_fc'; }
function lang($text) { return ($text['string'][0] === 'T' ? 'owes ' : 'gets ') . $text['vars']; }
function erp_base_currency() { return 'GBP'; }
function erp_held_deposit_rows($ids) { return array(); }
function erp_held_deposit_sums($rows) { return array(); }
function erp_held_deposit_position($id, $currency = '') { return array(3 => -4000, 4 => -4000, 6 => ($currency === 'EUR') ? -500 : 0)[$id] ?? 0; }
function erp_money_out_currency($sum, $code, $sign = true) { return $code . ' ' . abs($sum); }
function _pg_privacy_export_in($column, $ids) { return implode(',', $ids); }
function db_items($sql) { return array(
	array('id' => '3', 'currency' => '', 'balance' => '22562', 'balance_fc' => '0'),
	array('id' => '4', 'currency' => 'GBP', 'balance' => '-4000', 'balance_fc' => '-4000'),
	array('id' => '5', 'currency' => 'GBP', 'balance' => '-1000', 'balance_fc' => '-1000'),
	array('id' => '6', 'currency' => 'EUR', 'balance' => '900', 'balance_fc' => '700')); }
require $pg_dir . '/includes/fn/privacy_open_books.php';
echo json_encode(array_column(pg_privacy_open_books_scope(array('order_ids' => array(), 'account_ids' => array(3, 4, 5, 6)))['open_balances'], 'text', 'account'));
unlink(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
rmdir(PG_FUNCTIONS_DIR . '/includes/erp');
rmdir(PG_FUNCTIONS_DIR . '/includes');
rmdir(PG_FUNCTIONS_DIR);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(3 => 'owes GBP 26562', 5 => 'gets GBP 1000', 6 => 'owes EUR 1200'), $run, 'an account with a deposit alone owes nothing');
}
