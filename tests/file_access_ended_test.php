<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a file tells the signed-in account whose own access or
 * membership ended (get_file.php, includes/file_access_ended.php).
 * get_file.php never loads functions.php, so the message is built in a PHP
 * process of its own that holds only what a file request holds: a function
 * it needs and the file does not load ends that process, as it would end the
 * visitor's request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The message in a process without functions.php. $call: 'access' or
// 'membership'. $site: 'date_format', 'until' (the ended row's day), 'order'
// (the account bought it), 'pages' (the site has its order and account page),
// 'designed' (its order page is a designed one: 'plain', or 'reorder' with the
// reorder link), 'on_sale' (the bought product still is), 'shop' (the switch),
// 'locations' (two stock locations sell), 'contact' (the account's contact,
// whose counter sales are the account's too), 'waiting' (the line the account
// ordered and that is not open: 'preorder' or 'transfer'), 'ordered' and
// 'back' (its units, and those given back), 'folder' and 'days' (the folder and
// the membership days of its product), 'skipped' (the status of a subscription
// that skips the delivery of 20 December 2026).
function _file_access_ended_run($call, array $site = array())
{
	$site += array('date_format' => 'day_month', 'until' => '2026-12-20', 'order' => true, 'pages' => true, 'designed' => '', 'on_sale' => true, 'shop' => true, 'locations' => false, 'contact' => 0, 'waiting' => '', 'ordered' => 1, 'back' => 0, 'folder' => 5, 'days' => 0, 'skipped' => '');

	$script = <<<'PHP'
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
$site = json_decode($argv[3], true);
define('PG_FUNCTIONS_DIR', $argv[1]);
define('PATH', '/');
define('USER_LOGGED_IN', true);
define('USER_ID', '17');
define('USER_ROLE', 3);
define('USER_EXPIRATION_DATE', $site['until']);
class db { public static $con = null; }
function output_error($message, $code = 0) { exit('ERROR ' . $message); }
function log_activity($description, $user) {}
function get_request_uri() { return '/a.pdf'; }
if ($site['designed'] !== '') {
	function pg_schema_has($table, $column = null) { return true; }
}
function escape($text) { return addslashes($text); }
function db_items($query) {
	global $site;
	if ($site['locations'] && (strpos($query, 'FROM stock_locations') !== false)) {
		return array(array('id' => 1, 'enabled' => 1, 'is_default' => 1, 'closed_to_sale' => 0), array('id' => 2, 'enabled' => 1, 'is_default' => 0, 'closed_to_sale' => 0));
	}
	if ($site['locations'] && (strpos($query, 'FROM shipping_methods') !== false)) { return array(array('stock_location_id' => 2)); }
	if (($site['waiting'] !== '') && (strpos($query, (($site['waiting'] === 'preorder') ? 'order_items.preorder_date IS NOT NULL' : "'9999-12-31'")) !== false) && (strpos($query, 'AS order_item_id') !== false)) {
		if ((strpos($query, "orders.user_id = '17'") === false) || (strpos($query, 'order_items.saved_for_later = 0') === false)) { exit('ERROR another line'); }
		return array(array('order_id' => 42, 'order_item_id' => 7, 'quantity' => $site['ordered'], 'id' => 3, 'private_folder' => $site['folder'], 'membership_renewal' => $site['days'], 'name' => 'Novel <e-book>',
			'inventory' => 0, 'inventory_quantity' => 0, 'preorder' => 1, 'preorder_date' => '2999-01-20', 'preorder_parts_date' => null));
	}
	if (strpos($query, 'FROM subscriptions AS s') !== false) {
		if ((strpos($query, "s.user_id = '17'") === false) || (strpos($query, 'products.private_folder IN (5)') === false)) { exit('ERROR another subscription'); }
		return ($site['skipped'] === '') ? array() : array(array('id' => 4, 'status' => $site['skipped'], 'next_charge_at' => mktime(12, 0, 0, 1, 20, 2099), 'skip_last_kind' => 'skipped', 'skip_last_detail' => '2026-12-20 customer'));
	}
	if (strpos($query, 'FROM order_return_items') !== false) {
		return $site['back'] ? array(array('order_id' => 42, 'order_item_id' => 7, 'quantity' => $site['back'], 'recorded' => 0)) : array();
	}
	if ($site['designed'] === '') { return array(); }
	$widgets = array('order_view' => 9, 'catalog_item_view' => 8);
	if (strpos($query, 'FROM shared_components') !== false) {
		$rows = array();
		foreach ($widgets as $type => $id) {
			if ((strpos($query, $type) !== false) || preg_match('/\\b' . $id . '\\b/', $query)) {
				$rows[] = array('id' => $id, 'system_region_config' => json_encode(array('regionType' => $type)));
			}
		}
		return $rows;
	}
	if (strpos($query, 'private_folder IN (5)') !== false) {
		if ($site['locations'] !== (strpos($query, 'web_stock.location_id IN (1,2)') !== false)) { exit('ERROR other places'); }
		return $site['on_sale'] ? array(array('id' => 3, 'name' => 'M', 'short_description' => 'One month', 'address_name' => 'one month', 'price' => '900', 'selection_type' => 'quantity')) : array();
	}
	if (strpos($query, 'FROM page') === false) { return array(); }
	$pages = array();
	foreach (array(21 => array('order page', 9), 22 => array('product page', 8)) as $id => $page) {
		$pages[] = array('page_id' => $id, 'page_name' => $page[0], 'page_title' => $page[0], 'page_folder' => 1, 'page_style' => 1, 'tree' => '{"type":"shared_ref","props":{"sharedId":' . $page[1] . '}}');
	}
	return $pages;
}
function db_item($query) {
	global $site;
	if (strpos($query, 'page_type = ') !== false) {
		if (!$site['pages'] || (($site['designed'] !== '') && (strpos($query, "'view order'") !== false))) { return null; }
		return array('page_name' => (strpos($query, "'view order'") !== false) ? 'my order' : 'my account', 'page_folder' => 1, 'page_id' => 30);
	}
	if (strpos($query, 'orders.order_number') !== false) {
		if (strpos($query, "orders.user_id = '17'") === false) { exit('ERROR another account'); }
		return $site['order'] ? array('id' => 42, 'order_number' => '1<b>') : null;
	}
	if (strpos($query, 'products.address_name') !== false) {
		if ((strpos($query, "orders.user_id = '17'") === false) || (strpos($query, "products.enabled = '1'") === false)) { exit('ERROR another product'); }
		return ($site['order'] && $site['on_sale']) ? array('address_name' => 'one month') : null;
	}
	if (strpos($query, 'FROM folder') !== false) {
		return array('folder_id' => 1, 'folder_parent' => 0, 'folder_access_control_type' => 'public');
	}
	return null;
}
function db_value($query) {
	global $site;
	if (strpos($query, 'SELECT user_contact FROM user') === 0) { return $site['contact']; }
	if (strpos($query, 'aclfolder') !== false) {
		if (strpos($query, "'17'") === false) { exit('ERROR another account'); }
		return $site['until'];
	}
	if (strpos($query, 'SELECT tree_json') !== false) {
		return ($site['designed'] === 'reorder') ? '{"href":"__reorder_url"}' : '{}';
	}
	if (strpos($query, 'page.page_id = ') !== false) {
		return (strpos($query, "'21'") !== false) ? '{"type":"shared_ref","props":{"sharedId":9}}' : '{"type":"shared_ref","props":{"sharedId":8}}';
	}
	if (strpos($query, 'FROM stock_locations') !== false) { return $site['locations'] ? 2 : 0; }
	return (strpos($query, 'folder_access_control_type') !== false) ? 'public' : 0;
}
require PG_FUNCTIONS_DIR . '/includes/authentication.php';
require PG_FUNCTIONS_DIR . '/includes/fn/lang_files.php';
require PG_FUNCTIONS_DIR . '/includes/fn/lang.php';
require PG_FUNCTIONS_DIR . '/includes/fn/request_scheme.php';
require PG_FUNCTIONS_DIR . '/includes/file_access_ended.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/designer.php';
// No Drafts folder is asked of this connection.
pg_page_draft_ready();
if ($site['designed'] !== '') { db::$con = true; }
$config = array('date_format' => $site['date_format'], 'ecommerce' => $site['shop'] ? '1' : '0');
if ($argv[2] === 'refused') { exit(pg_file_access_sale_message(5, $config)); }
echo ($argv[2] === 'access') ? pg_file_access_ended_message(5, $config) : pg_file_membership_ended_message($config);
PHP;

	$file = tempnam(sys_get_temp_dir(), 'pgended');
	file_put_contents($file, $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR)
		. ' ' . escapeshellarg($call) . ' ' . escapeshellarg(json_encode($site)) . ' 2>&1', $output);
	unlink($file);

	return implode("\n", $output);
}

const FILE_ACCESS_ENDED_TEST_ORDER = '<a class="pg-error-link" href="/my%20order?id=42">See order #1&lt;b&gt;, where you can buy it again</a>.';

function test_file_access_ended_names_the_day_and_the_order()
{
	pg_assert_same('Your access to this page ended on 20/12/2026. ' . FILE_ACCESS_ENDED_TEST_ORDER, _file_access_ended_run('access'));
	pg_assert_same('Your access to this page ended on 12/20/2026. ' . FILE_ACCESS_ENDED_TEST_ORDER, _file_access_ended_run('access', array('date_format' => 'month_day')), 'the site\'s date format');
	pg_assert_same('Your access to this page ended on 20/12/2026.', _file_access_ended_run('access', array('order' => false)), 'access given by hand');
	pg_assert_same('Your access to this page ended on 20/12/2026.', _file_access_ended_run('access', array('pages' => false)), 'no page shows an order');
}

// Nearly every customer has a contact: the orders of both are asked.
function test_file_access_ended_for_an_account_with_a_contact()
{
	pg_assert_contains('Your access to this page ended on 20/12/2026. ', _file_access_ended_run('access', array('designed' => 'plain', 'contact' => 5)));
	pg_assert_contains('Your membership ended on ', _file_access_ended_run('membership', array('designed' => 'plain', 'contact' => 5)));
}

// Who never had access reads which product on sale opens the folder.
function test_file_access_refused_names_the_product()
{
	pg_assert_same('You need access to open this file. Get access: <a class="pg-error-link" href="/product%20page/one%20month">One month</a>', _file_access_ended_run('refused', array('designed' => 'plain')));
	pg_assert_contains('One month</a>', _file_access_ended_run('refused', array('designed' => 'plain', 'locations' => true)), 'stock kept at two locations');
	pg_assert_same('', _file_access_ended_run('refused', array('designed' => 'plain', 'on_sale' => false)), 'nothing on sale');
	pg_assert_same('', _file_access_ended_run('refused', array('designed' => 'plain', 'shop' => false)), 'the shop is off');
	pg_assert_same('', _file_access_ended_run('refused', array('designed' => '')), 'no product page');
}

// Who ordered the folder and waits for it is not sent to buy it again: the
// file says when it opens, as a page of the folder does.
function test_file_access_refused_says_when_what_is_ordered_opens()
{
	$text = 'You have ordered this already, and it is not open yet. Novel &lt;e-book&gt;: ';
	$preorder = array('designed' => 'plain', 'waiting' => 'preorder');

	pg_assert_same($text . 'Opens on 20/1/2999.', _file_access_ended_run('refused', $preorder));
	pg_assert_same($text . 'Opens on 20/1/2999.', _file_access_ended_run('refused', array('contact' => 5, 'locations' => true) + $preorder), 'a contact, and stock at two locations');
	pg_assert_same($text . 'Opens when your payment arrives.', _file_access_ended_run('refused', array('designed' => 'plain', 'waiting' => 'transfer')));
	pg_assert_same($text . 'Opens on 20/1/2999.', _file_access_ended_run('refused', array('ordered' => 2, 'back' => 1) + $preorder), 'one of two given back');
	pg_assert_contains('Get access: ', _file_access_ended_run('refused', array('ordered' => 2, 'back' => 2) + $preorder), 'all given back');
	pg_assert_same('', _file_access_ended_run('refused', array('shop' => false) + $preorder), 'the shop is off');
}

// An access that ended and is ordered again says so after its last day, with no
// link to buy it a second time.
function test_file_access_ended_says_when_what_is_ordered_again_opens()
{
	$text = 'Your access to this page ended on 20/12/2026. ';
	$ordered = $text . 'You have ordered this already, and it is not open yet. Novel &lt;e-book&gt;: ';
	$preorder = array('designed' => 'reorder', 'waiting' => 'preorder');

	pg_assert_same($ordered . 'Opens on 20/1/2999.', _file_access_ended_run('access', $preorder));
	pg_assert_same($ordered . 'Opens when your payment arrives.', _file_access_ended_run('access', array('waiting' => 'transfer') + $preorder));
	pg_assert_contains('where you can buy it again', _file_access_ended_run('access', array('back' => 1) + $preorder), 'given back');
	pg_assert_contains('where you can buy it again', _file_access_ended_run('access', array('folder' => 6) + $preorder), 'another folder');
}

// Closed by a skipped delivery: the file says so and which payment opens it
// again, with no link to buy it. A later last day is another purchase's.
function test_file_access_ended_says_that_a_delivery_is_skipped()
{
	$text = 'Your access to this page ended on 20/12/2026, as a delivery of your subscription was skipped. It opens again with the next payment';
	$skipped = array('designed' => 'reorder', 'skipped' => 'active');

	pg_assert_same($text . ', on 20/1/2099.', _file_access_ended_run('access', $skipped));
	pg_assert_same($text . '.', _file_access_ended_run('access', array('skipped' => 'paused') + $skipped), 'paused');
	pg_assert_contains('where you can buy it again', _file_access_ended_run('access', array('until' => '2026-12-25') + $skipped), 'another purchase reached further');
}

// So do membership days that wait for their payment.
function test_file_membership_ended_says_what_is_ordered_again()
{
	$waiting = array('designed' => 'reorder', 'waiting' => 'transfer', 'folder' => 0, 'days' => 365);
	$text = _file_access_ended_run('membership', $waiting);

	pg_assert_contains('View your membership status</a>. You have ordered this already, and it is not open yet. Novel &lt;e-book&gt;: Opens when your payment arrives.', $text);
	pg_assert_false(strpos($text, 'buy it again') !== false, 'no link to buy it again');
	pg_assert_contains('where you can buy it again', _file_access_ended_run('membership', array('folder' => 5, 'days' => 0) + $waiting), 'a folder alone is no membership');
	pg_assert_contains('where you can buy it again', _file_access_ended_run('membership', array('back' => 1) + $waiting), 'given back');
}

// A page asks the same function as a file.
function test_page_access_ended_asks_what_is_ordered_again()
{
	$page = pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page.php');

	pg_assert_contains('output_error(pg_order_access_ended_told($folder_id, USER_ID), 403);', $page);
	pg_assert_contains('pg_membership_account_page_url(), ...pg_membership_again(USER_ID)), 403);', $page);
}

// The file carries a copy of the one function it needs of ecommerce.php.
function test_file_access_ended_copy_of_the_active_line()
{
	$texts = array();

	foreach (array('/includes/fn/ecommerce.php', '/includes/file_access_ended.php') as $file) {
		pg_assert_same(1, preg_match('/^( *)function pg_order_item_active_sql\(.*?^\1\}/ms', (string) file_get_contents(PG_FUNCTIONS_DIR . $file), $found), $file);
		$texts[] = preg_replace('/^\s+/m', '', $found[0]);
	}

	pg_assert_same($texts[0], $texts[1]);
}

// A designed order page without the reorder link cannot sell anything again, so
// the way back is the page of the product, while it is on sale.
function test_file_access_ended_designed_order_page()
{
	$text = 'Your access to this page ended on 20/12/2026.';

	pg_assert_same($text . ' <a class="pg-error-link" href="/product%20page/one%20month">Buy it again</a>.', _file_access_ended_run('access', array('designed' => 'plain')));
	pg_assert_same($text . ' <a class="pg-error-link" href="/order%20page?id=42">See order #1&lt;b&gt;, where you can buy it again</a>.', _file_access_ended_run('access', array('designed' => 'reorder')), 'the page places the reorder link');
	pg_assert_same($text, _file_access_ended_run('access', array('designed' => 'plain', 'on_sale' => false)), 'the product is no longer sold');
	pg_assert_same($text, _file_access_ended_run('access', array('designed' => 'plain', 'shop' => false)), 'the shop is off');
	pg_assert_contains('View your membership status</a>. <a class="pg-error-link" href="/product%20page/one%20month">Buy it again</a>.', _file_access_ended_run('membership', array('designed' => 'plain')));
}

function test_file_membership_ended_names_the_day_and_the_ways_on()
{
	$text = 'Access denied. The page that you requested requires membership. Your membership ended on 5/1/2026. Please contact us for more information.';
	$account = ' <a class="pg-error-link" href="/my%20account">View your membership status</a>';

	pg_assert_same($text . $account . '. ' . FILE_ACCESS_ENDED_TEST_ORDER, _file_access_ended_run('membership', array('until' => '2026-01-05')));
	pg_assert_same($text . $account, _file_access_ended_run('membership', array('until' => '2026-01-05', 'order' => false)), 'a membership given by hand');
	pg_assert_same($text, _file_access_ended_run('membership', array('until' => '2026-01-05', 'pages' => false)), 'no account page');
}

// The day and the order are the signed-in account's own, on an address a CDN
// may cache; a picture inside a page shows no message and keeps the sentence.
function test_file_access_ended_wiring()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_file.php');

	pg_assert_contains("output_error(get_file_ended_message('access', \$file['folder_id'], 'Sorry, you do not have access to view this file because your access has expired.'), 403);", $source);
	pg_assert_contains("output_error(get_file_ended_message('membership', \$file['folder_id'], 'Sorry, the file that you requested requires membership. Your membership could not be verified.", $source);

	pg_assert_contains("output_error(get_file_ended_message('refused', \$file['folder_id'], 'Sorry, you do not have access to view this file.'), 403);", $source);

	$start = (int) strpos($source, 'function get_file_ended_message(');
	$body = substr($source, $start, strpos($source, "\n}", $start) - $start);

	pg_assert_contains("header('Cache-Control: no-store');", $body);
	pg_assert_true(strpos($body, 'get_file_is_subresource()') < strpos($body, '/includes/file_access_ended.php'), 'after the check for a picture');
}
