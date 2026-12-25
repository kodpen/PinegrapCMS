<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Opens every reader of the cart on a sandbox with nothing but the saved
 * cart's cookie of a signed-out account, and fails when an answer holds
 * personal data or a read changed the cart (includes/fn/cart_held.php). The
 * account's own visit is the control: there the same words must be found.
 *
 * Usage:  php tools/cart_held_walk.php <site address> <database> [<user> <password> [<host>]] [--pages=/a,/b]
 *             The database's name must contain "sandbox"; the tool adds an
 *             account and a cart of its own and removes them at the end.
 *             --pages adds pages, a designed cart or checkout page above all.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$pages = array();
$args = array();

foreach (array_slice($argv, 1) as $arg) {
	if (strpos($arg, '--pages=') === 0) {
		$pages = array_filter(explode(',', substr($arg, 8)));
	} else {
		$args[] = $arg;
	}
}

if ((count($args) < 2) || (strpos($args[1], 'sandbox') === false)) {
	fwrite(STDERR, "Usage: php tools/cart_held_walk.php <site address> <sandbox database> [<user> <password> [<host>]] [--pages=/a,/b]\n");
	exit(2);
}

$site = rtrim($args[0], '/');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli($args[4] ?? '127.0.0.1', $args[2] ?? 'pinegrap', $args[3] ?? 'sandbox', $args[1]);
$db->query("SET SESSION sql_mode = ''");

// The words no answer may hold: one in each personal field of the cart.
$words = array('Zorblatt', 'Quillowner', 'Heldville', 'Hidden Lane', 'zorblatt@example.test', '512-555-0199', 'HeldPurchase',
	'Mathilda', 'Quillmother', 'Heldaunt', 'Veiled Road', 'Shroudton', '512-555-0188',
	'Giverheld', 'giftee@example.test', 'GiftMessageHeld', 'FormAnswerHeld', 'HELDWALK01', 'heldwalk');

function held_walk_one(mysqli $db, $sql)
{
	$row = $db->query($sql)->fetch_row();

	return $row ? $row[0] : null;
}

function held_walk_insert(mysqli $db, $table, array $values)
{
	$db->query("INSERT INTO " . $table . " (" . implode(', ', array_keys($values)) . ") VALUES ('" . implode("', '", array_map(array($db, 'real_escape_string'), $values)) . "')");

	return $db->insert_id;
}

function held_walk_clean(mysqli $db)
{
	$order_id = (int) held_walk_one($db, "SELECT id FROM orders WHERE reference_code = 'HELDWALK01'");

	if ($order_id > 0) {
		foreach (array('order_items', 'ship_tos', 'order_item_gift_cards', 'form_data') as $table) {
			$db->query("DELETE FROM " . $table . " WHERE order_id = " . $order_id);
		}

		$db->query("DELETE FROM orders WHERE id = " . $order_id);
	}

	$db->query("DELETE FROM contacts WHERE last_name = 'Quillowner'");
	$db->query("DELETE FROM user WHERE user_username = 'heldwalk'");
}

function held_walk_state(mysqli $db, $order_id)
{
	$state = array();

	foreach (array('order_items', 'ship_tos', 'order_item_gift_cards', 'form_data') as $table) {
		$state[$table] = $db->query("SELECT * FROM " . $table . " WHERE order_id = " . $order_id . " ORDER BY id")->fetch_all();
	}

	$state['orders'] = $db->query("SELECT user_id, status, billing_first_name, billing_address_1, discount, total FROM orders WHERE id = " . $order_id)->fetch_all();

	return md5(json_encode($state));
}

// One request; $jar keeps the visit's cookies, $cookie is the saved cart's.
function held_walk_request($url, $jar, $cookie = '', $post = null)
{
	$request = curl_init($url);
	curl_setopt_array($request, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 20, CURLOPT_PROXY => '',
		CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar));

	if ($cookie !== '') {
		curl_setopt($request, CURLOPT_COOKIE, 'pg_cart=' . $cookie);
	}

	if ($post !== null) {
		curl_setopt($request, CURLOPT_POSTFIELDS, is_array($post) ? http_build_query($post) : $post);
		curl_setopt($request, CURLOPT_HTTPHEADER, array('Content-Type: ' . (is_array($post) ? 'application/x-www-form-urlencoded' : 'application/json')));
	}

	$answer = (string) curl_exec($request);
	$status = (int) curl_getinfo($request, CURLINFO_HTTP_CODE);

	return array($status, $answer);
}

function held_walk_token($html)
{
	return preg_match('/name="token" value="([0-9a-f]+)"/', $html, $found) ? $found[1] : '';
}

function held_walk_found($answer, array $words)
{
	return array_values(array_filter($words, function ($word) use ($answer) {
		return stripos($answer, $word) !== false;
	}));
}

// The classic pages of the shop, one of each kind that reads a cart.
$kinds = array('shopping cart', 'express order', 'shipping address and arrival', 'shipping method', 'billing information', 'order preview', 'my account');
$result = $db->query("SELECT page_id, page_name FROM page WHERE page_type IN ('" . implode("', '", $kinds) . "') ORDER BY page_id");
$page_id = 0;

while ($row = $result->fetch_assoc()) {
	$pages[] = '/' . $row['page_name'];
	$page_id = $page_id ? $page_id : (int) $row['page_id'];
}

$cart_page = '/' . held_walk_one($db, "SELECT page_name FROM page WHERE page_type = 'shopping cart' ORDER BY page_id LIMIT 1");
$preview_page = '/' . held_walk_one($db, "SELECT page_name FROM page WHERE page_type = 'order preview' ORDER BY page_id LIMIT 1");

held_walk_clean($db);
$password = 'Held-Walk-' . bin2hex(random_bytes(6));
$contact_id = held_walk_insert($db, 'contacts', array('first_name' => 'Zorblatt', 'last_name' => 'Quillowner', 'email_address' => 'zorblatt@example.test'));
$user_id = held_walk_insert($db, 'user', array('user_username' => 'heldwalk', 'user_email' => 'zorblatt@example.test', 'user_password' => password_hash($password, PASSWORD_BCRYPT),
	'user_password_algo' => 2, 'user_role' => 3, 'user_contact' => $contact_id));
$order_id = held_walk_insert($db, 'orders', array('status' => 'incomplete', 'type' => 'online', 'order_date' => time(), 'last_modified_timestamp' => time(), 'reference_code' => 'HELDWALK01',
	'user_id' => $user_id, 'contact_id' => $contact_id, 'billing_first_name' => 'Zorblatt', 'billing_last_name' => 'Quillowner', 'billing_email_address' => 'zorblatt@example.test',
	'billing_address_1' => '77 Hidden Lane', 'billing_city' => 'Heldville', 'billing_state' => 'TX', 'billing_zip_code' => '78701', 'billing_country' => 'US',
	'billing_phone_number' => '512-555-0199', 'billing_complete' => 1, 'po_number' => 'HeldPurchase'));
$ship_to_id = held_walk_insert($db, 'ship_tos', array('order_id' => $order_id, 'ship_to_name' => 'Heldaunt', 'first_name' => 'Mathilda', 'last_name' => 'Quillmother', 'address_1' => '12 Veiled Road',
	'city' => 'Shroudton', 'state' => 'TX', 'zip_code' => '78701', 'country' => 'US', 'phone_number' => '512-555-0188', 'address_type' => 'residential', 'complete' => 1,
	'arrival_date_id' => (int) held_walk_one($db, "SELECT id FROM arrival_dates ORDER BY id LIMIT 1"), 'shipping_method_id' => (int) held_walk_one($db, "SELECT id FROM shipping_methods ORDER BY id LIMIT 1"),
	'zone_id' => (int) held_walk_one($db, "SELECT id FROM zones ORDER BY id LIMIT 1")));
$item_ids = array();

foreach (array("shippable = 1" => $ship_to_id, "gift_card = 1" => 0, "form = 1" => 0) as $condition => $recipient) {
	$product = $db->query("SELECT id, name, price FROM products WHERE enabled = 1 AND selection_type = 'quantity' AND " . $condition . " ORDER BY id LIMIT 1")->fetch_assoc()
		?: $db->query("SELECT id, name, price FROM products WHERE " . $condition . " ORDER BY id LIMIT 1")->fetch_assoc();
	$item_ids[] = held_walk_insert($db, 'order_items', array('order_id' => $order_id, 'ship_to_id' => $recipient, 'product_id' => $product['id'], 'product_name' => $product['name'], 'quantity' => 1, 'price' => $product['price']));
}

held_walk_insert($db, 'order_item_gift_cards', array('order_id' => $order_id, 'order_item_id' => $item_ids[1], 'quantity_number' => 1, 'from_name' => 'Giverheld',
	'recipient_email_address' => 'giftee@example.test', 'message' => 'GiftMessageHeld'));
$field_id = (int) held_walk_one($db, "SELECT form_fields.id FROM form_fields INNER JOIN order_items ON order_items.product_id = form_fields.product_id WHERE order_items.id = " . $item_ids[2] . " ORDER BY form_fields.id LIMIT 1");
held_walk_insert($db, 'form_data', array('form_field_id' => $field_id, 'data' => 'FormAnswerHeld', 'order_id' => $order_id, 'order_item_id' => $item_ids[2], 'quantity_number' => 1, 'type' => 'standard'));

$failed = 0;
$jars = array();
$jar = function () use (&$jars) {
	return $jars[] = tempnam(sys_get_temp_dir(), 'pgheld');
};
$panel = $site . '/pinegrap/';

// The control: signed in, the account sees its cart, and gets the cookie.
$own = $jar();
$login = held_walk_request($panel . 'index.php', $own);
held_walk_request($panel . 'index.php', $own, '', array('email' => 'heldwalk', 'password' => $password, 'token' => held_walk_token($login[1]), 'send_to' => $cart_page, 'require_cookies' => 'true'));
$cart = held_walk_request($site . $cart_page, $own);
$seen = held_walk_found($cart[1] . held_walk_request($site . $preview_page, $own)[1], $words);
$cookie = preg_match_all('/^set-cookie: pg_cart=([^;\s]+)/mi', $cart[1], $sent) ? rawurldecode(end($sent[1])) : '';

if (($cookie === '') || (count($seen) < 8)) {
	echo 'FAIL  the control: the signed-in account did not get its cart (' . count($seen) . " words found)\n";
	$failed++;
}

$before = held_walk_state($db, $order_id);
$walked = 0;
$check = function ($what, array $answer) use (&$failed, &$walked, $db, $order_id, &$before, $words) {
	$walked++;
	$found = held_walk_found($answer[1], $words);
	$now = held_walk_state($db, $order_id);

	if (($answer[0] === 0) || ($answer[0] >= 500) || $found || ($now !== $before)) {
		$failed++;
		echo 'FAIL  ' . $what . ' ' . $answer[0] . ($found ? (' holds ' . implode(', ', $found)) : '') . (($now !== $before) ? ' changed the cart' : '') . "\n";
		$before = $now;
	}
};

foreach (array_unique($pages) as $page) {
	foreach (array('', '?ship_to_id=' . $ship_to_id) as $query) {
		$check('GET ' . $page . $query, held_walk_request($site . $page . $query, $jar(), $cookie));
	}
}

// Every script at the root that a cart page posts to or that reads a cart; a
// file that does not load init.php is a part of another one, not an address.
$fields = array('page_id' => $page_id, 'order_id' => $order_id, 'ship_to_id' => $ship_to_id, 'order_item_id' => $item_ids[0], 'send_to' => $cart_page, 'require_cookies' => 'true');

foreach (glob(dirname(__DIR__) . '/pinegrap/*.php') as $file) {
	$script = basename($file);

	if (!preg_match('/^(?!add_|edit_|view_|settings_|import_|erp_|get_erp|membership|confirm_membership|workspace)[a-z_]*(cart|order|billing|shipping|recipient|catalog_detail|upsell|currency|market|quote|chat|sms_code)[a-z_]*\.php$/', $script)
		|| (strpos(file_get_contents($file), 'init.php') === false)) {
		continue;
	}

	$visit = $jar();
	$token = held_walk_token(held_walk_request($site . $cart_page, $visit, $cookie)[1]);
	$check('GET ' . $script, held_walk_request($panel . $script . '?' . http_build_query($fields + array('token' => $token)), $visit, $cookie));
	$check('POST ' . $script, held_walk_request($panel . $script, $visit, $cookie, $fields + array('token' => $token)));
}

// Every action a visitor may ask api.php for, the site's chat among them.
$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/panel/actions.php') . file_get_contents(dirname(__DIR__) . '/pinegrap/chat.php');
preg_match_all("/'([a-z_0-9]+)'\s*=>\s*array\([^\n]*'public'\s*=>\s*true|case '(site_chat_[a-z_]+)'/", $source, $found);
$visit = $jar();
$token = held_walk_token(held_walk_request($site . $cart_page, $visit, $cookie)[1]);

foreach (array_unique(array_filter(array_merge($found[1], $found[2]))) as $action) {
	$check('api.php ' . $action, held_walk_request($panel . 'api.php', $visit, $cookie, json_encode(array('action' => $action, 'message' => 'my order', 'token' => $token) + $fields)));
}

held_walk_clean($db);
array_map('unlink', $jars);
echo $walked . ' readers walked, ' . $failed . " failed; the control found " . count($seen) . ' of ' . count($words) . " words\n";
exit($failed ? 1 : 0);
