<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the buyer of a counter sale finds of it: the access it sold on My
 * Account, the order that sells it again, its last day on the receipt, and the
 * button to the order in its e-mails. The sale (orders.type 'local') keeps the
 * cashier in user_id and its buyer in contact_id.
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

/**
 * Runs $script beside the real readers, on a shop in memory. Accounts: 1 the
 * cashier (contact 10), 2 a buyer (contact 20), 5 another person (contact 22)
 * whose contact has the buyer's e-mail address. Contact 21 has that address
 * too and no account, contact 30's account (4) was removed. Products 1 and 2
 * open folders 7 and 8; every order below sells product 1, 109 product 2.
 *
 * @param string $script
 * @param bool   $file_request the buyer's rules are not loaded, as in get_file.php
 * @return mixed null without SQLite or a PHP to start
 */
function _csba_run($script, $file_request = false)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$file_request = ' . var_export($file_request, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
define('ECOMMERCE', true);
define('URL_SCHEME', 'https://');
define('HOSTNAME_SETTING', 'shop.example');
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE contacts (id INTEGER, email_address TEXT)");
$pdo->exec("INSERT INTO contacts VALUES (10, 'till@shop.example'), (20, 'ada@shop.example'), (21, 'ada@shop.example'), (22, 'ada@shop.example'), (30, 'gone@shop.example')");
$pdo->exec("CREATE TABLE user (user_id INTEGER, user_contact INTEGER, user_role INTEGER)");
$pdo->exec("INSERT INTO user VALUES (1, 10, 3), (2, 20, 3), (5, 22, 3)");
$pdo->exec("CREATE TABLE folder (folder_id INTEGER, folder_parent INTEGER)");
$pdo->exec("INSERT INTO folder VALUES (7, 0), (8, 0)");
$pdo->exec("CREATE TABLE aclfolder (aclfolder_user INTEGER, aclfolder_folder INTEGER, aclfolder_rights INTEGER, expiration_date TEXT)");
$pdo->exec("INSERT INTO aclfolder VALUES (1, 7, 1, '2030-01-01'), (2, 7, 1, '2026-12-01'), (5, 7, 1, '2031-01-01')");
$pdo->exec("CREATE TABLE products (id INTEGER, short_description TEXT, grant_private_access TEXT, private_folder INTEGER)");
$pdo->exec("INSERT INTO products VALUES (1, 'Archive', '1', 7), (2, 'Drawings', '1', 8)");
$pdo->exec("CREATE TABLE order_items (id INTEGER, order_id INTEGER, product_id INTEGER, quantity INTEGER)");
$pdo->exec("CREATE TABLE orders (id INTEGER, order_number TEXT, user_id INTEGER, contact_id INTEGER, type TEXT, status TEXT, order_date INTEGER, billing_email_address TEXT, follows_kind TEXT DEFAULT '')");
$sales = array(
	102 => array(1, 20, 'local', 'complete'),
	103 => array(1, 0, 'local', 'complete'),
	104 => array(1, 30, 'local', 'complete'),
	105 => array(1, 21, 'local', 'complete'),
	106 => array(1, 20, 'local', 'cancelled'),
	107 => array(4, 30, '', 'complete'),
	108 => array(1, 20, 'local', 'incomplete'),
	109 => array(2, 20, null, 'complete'),
	110 => array(0, 20, '', 'complete'),
);
foreach ($sales as $id => $sale) {
	$pdo->prepare("INSERT INTO orders VALUES (?, ?, ?, ?, ?, ?, ?, 'ada@shop.example', '')")->execute(array($id, 'N' . $id, $sale[0], $sale[1], $sale[2], $sale[3], strtotime('2026-01-01') + $id));
	$pdo->prepare("INSERT INTO order_items VALUES (?, ?, ?, 1)")->execute(array($id, $id, ($id === 109) ? 2 : 1));
}
function db_items($sql) { global $pdo; return $pdo->query(str_replace('<=>', 'IS', $sql))->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
// This shop sells nothing on pre-order: its order lines have no such columns and no title.
function pg_schema_has($table, $column = '') { return !in_array($column, array('preorder', 'preorder_date', 'access_from', 'product_title'), true); }
// What was refunded: order id => (order item id => quantity).
$refunded = array();
function pg_credit_points_order_refunded($order_id) { global $refunded; return array('returned' => $refunded[$order_id] ?? array(), 'notes' => array()); }
function pg_page_type_live_row($type) { return array('page_id' => 1); }
function get_page_type_url($type) { return '/my-order'; }
function prepare_form_data_for_output($data) { return $data; }
function pg_folder_private_access($folder_id, $user_id, $role) {
	$until = pg_order_access_ended_until($folder_id, $user_id);
	$expired = ($until !== '') && ($until < '2026-12-24');
	return array('access' => !$expired, 'expired' => $expired);
}
// functions.php loads it for a page or a mail, a file request goes without.
if (!$file_request) { require_once PG_FUNCTIONS_DIR . '/includes/fn/preorder.php'; }
require PG_FUNCTIONS_DIR . '/includes/fn/order_access_account.php';
require PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php';
require PG_FUNCTIONS_DIR . '/includes/fn/order_paid_mail.php';
// A page or a mail has it loaded, a file request does not.
if (!$file_request) { require_once PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php'; }
PHP
		. "\n" . $script);
}

function _csba_same($expected, $script, $file_request = false)
{
	$got = _csba_run($script, $file_request);

	if ($got !== null) {
		pg_assert_same($expected, $got);
	}
}

function test_counter_sale_buyer_access_is_listed_for_the_buyer()
{
	$archive = array('name' => 'Archive', 'until' => '2026-12-01', 'ended' => true);

	_csba_same(array(
		'buyer'   => array($archive),
		'cashier' => array(),
		'other'   => array(),
		'nobody'  => array(),
	), '
		$out = array();
		foreach (array("buyer" => 2, "cashier" => 1, "other" => 5, "nobody" => 0) as $who => $user_id) {
			$out[$who] = pg_order_access_bought($user_id, "2026-12-24");
		}
		echo json_encode($out);');
}

// Folder 7 lies in folder 6: a longer access to that one keeps it open.
function test_counter_sale_buyer_access_names_the_day_of_a_folder_above()
{
	$row = function ($until, $ended) { return array(array('name' => 'Archive', 'until' => $until, 'ended' => $ended)); };

	_csba_same(array(
		'longer'  => $row('2027-03-01', false),
		'shorter' => $row('2026-12-01', true),
		'endless' => $row('', false),
		'editor'  => $row('', false),
		'taken'   => $row('2026-12-01', true),
	), '
		$pdo->exec("UPDATE folder SET folder_parent = 6 WHERE folder_id = 7");
		$out = array();
		foreach (array("longer" => "1, \'2027-03-01\'", "shorter" => "1, \'2026-11-01\'", "endless" => "1, \'0000-00-00\'", "editor" => "2, \'0000-00-00\'", "taken" => "0, \'2027-03-01\'") as $what => $right) {
			$pdo->exec("DELETE FROM aclfolder WHERE aclfolder_folder = 6");
			$pdo->exec("INSERT INTO aclfolder VALUES (2, 6, " . $right . ")");
			$out[$what] = pg_order_access_bought(2, "2026-12-24");
		}
		echo json_encode($out);');
}

function test_counter_sale_buyer_access_leaves_the_list_once_refunded()
{
	_csba_same(array(), '
		$refunded = array(102 => array(102 => 1));
		echo json_encode(pg_order_access_bought(2, "2026-12-24"));');
}

// The newest order that sold it, in a page's request and in a file's, where
// the buyer's rules are not loaded yet.
function test_counter_sale_buyer_access_is_sold_again_by_the_buyers_order()
{
	foreach (array(false, true) as $file_request) {
		$script = '
			$out = array();
			foreach (array("buyer" => 2, "cashier" => 1, "other" => 5, "nobody" => 0) as $who => $user_id) {
				$out[$who] = pg_order_access_last_order($user_id, "products.private_folder = 7");
			}
			echo json_encode($out);';

		_csba_same(array(
			'buyer'   => array('N102', '/my-order?id=102'),
			'cashier' => array('', ''),
			'other'   => array('', ''),
			'nobody'  => array('', ''),
		), $script, $file_request);
	}
}

// The cashier's own access to the folder never ends: read from their account
// the receipt said nothing.
function test_counter_sale_buyer_receipt_names_the_buyers_last_day()
{
	_csba_same(array(
		'buyer'          => array('7' => '2026-12-01'),
		'walk_in'        => array(),
		'account_gone'   => array(),
		'same_address'   => array(),
		'site_order'     => array(),
		'gone_site'      => array(),
		'guest'          => array(),
		'cashier_ended'  => array('7' => '2026-12-01'),
		'walk_in_ended'  => array(),
	), '
		$lines = array(array("grant_private_access" => "1", "private_folder" => "7"));
		$out = array();
		foreach (array("buyer" => 102, "walk_in" => 103, "account_gone" => 104, "same_address" => 105, "site_order" => 0, "gone_site" => 107, "guest" => 110) as $what => $order_id) {
			$out[$what] = pg_order_access_ended_folders($order_id, $lines);
		}
		// The cashier\'s own access has ended too, on another day.
		$pdo->exec("UPDATE aclfolder SET expiration_date = \'2026-11-05\' WHERE aclfolder_user = 1");
		$out["cashier_ended"] = pg_order_access_ended_folders(102, $lines);
		$out["walk_in_ended"] = pg_order_access_ended_folders(103, $lines);
		echo json_encode($out);');
}

function test_counter_sale_buyer_mails_link_to_the_order()
{
	$link = 'https://shop.example/my-order?id=';

	_csba_same(array(
		'buyer'        => array(true, $link . '102'),
		'walk_in'      => array(false, ''),
		'account_gone' => array(false, ''),
		'same_address' => array(false, ''),
		'gone_site'    => array(false, ''),
		'guest'        => array(false, ''),
		'site_order'   => array(true, $link . '109'),
		'no_order'     => array(false, ''),
		'later'        => array(true, $link . '105'),
	), '
		$out = array();
		$ask = function ($order_id) { return array(pg_order_mail_button_drawn($order_id), pg_order_paid_mail_url(array("id" => $order_id))); };
		foreach (array("buyer" => 102, "walk_in" => 103, "account_gone" => 104, "same_address" => 105, "gone_site" => 107, "guest" => 110, "site_order" => 109, "no_order" => 999) as $what => $order_id) {
			$out[$what] = $ask($order_id);
		}
		// The contact opens an account later.
		$pdo->exec("INSERT INTO user VALUES (6, 21, 3)");
		$out["later"] = $ask(105);
		echo json_encode($out);');
}
