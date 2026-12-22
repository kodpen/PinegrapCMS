<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the account and staff part of the Bakery design template
 * (includes/design_templates/pinegrap-bakery/account.php): the sign-in, My
 * Account, staff and account e-mail pages with their folders; every page
 * link names a page of the finished template and none a shop page; every
 * placed widget is defined; the account e-mails are wired to sign-up and
 * the password reset; My Account and the login menu lead to the cake
 * orders, class places and wholesale enquiries; the staff area to the
 * staff lists and forms; the article form carries what the Journal cards
 * read and its sample articles name no year; ids carry bky-; every literal
 * in Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The page keys of the finished template and the shop's pages.
require_once(__DIR__ . '/design_template_bakery_test.php');

// Every part in one scope, as the template file reads them: parts.php,
// mail.php, the page parts merged so far, then the account part. Read once
// per run.
function _test_bka_load()
{
	static $out = null;
	if ($out !== null) return $out;
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bakery';
	include $dir . '/parts.php';
	include $dir . '/mail.php';
	$others = array();
	foreach (array('pages_public', 'classes', 'requests', 'standard') as $name) {
		$others[$name] = include $dir . '/' . $name . '.php';
	}
	$account = include $dir . '/account.php';
	$out = array('account' => $account, 'others' => $others,
		'shared' => array($account_bar_tree(), $header(), $footer(), $notice(), $order_band(), $staff_bar(), $post_card()));
	return $out;
}

// Every node of a tree, depth first.
function _test_bka_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_bka_nodes($child, $out);
	}
}

function _test_bka_page($key)
{
	foreach (_test_bka_load()['account']['pages'] as $p) if ($p['key'] === $key) return $p;
	return null;
}

// The control names of a form tree.
function _test_bka_fields($tree)
{
	$nodes = array();
	_test_bka_nodes($tree, $nodes);
	$names = array();
	foreach ($nodes as $n) {
		foreach ($n['props']['_attrs'] ?? array() as $a) {
			if ($a['name'] === 'name') $names[] = $a['value'];
		}
	}
	return $names;
}

function test_bakery_account_pages_load()
{
	$keys = array();
	foreach (_test_bka_load()['account']['pages'] as $p) {
		pg_assert_true(isset($p['key'], $p['name'], $p['title'], $p['tree'], $p['folder']), 'page has key, name, title, tree, folder');
		pg_assert_same('root', $p['tree']['type'], $p['key'] . ': root tree');
		pg_assert_same(false, $p['sitemap'], $p['key'] . ': out of the sitemap');
		$keys[] = $p['key'];
	}
	pg_assert_same(array('login', 'register', 'forgot_password', 'set_password', 'logout',
		'my_account', 'profile', 'change_password', 'email_preferences', 'address_book', 'staff_directory',
		'staff', 'blog_new', 'place_entry', 'staff_entry', 'email_account_welcome', 'email_password_reset'), $keys);
	foreach (array('my_account', 'profile', 'change_password', 'email_preferences', 'address_book', 'staff_directory') as $key) {
		pg_assert_same('registration', _test_bka_page($key)['folder'], "$key: signed in");
	}
	foreach (array('staff', 'blog_new', 'place_entry', 'staff_entry', 'email_account_welcome', 'email_password_reset') as $key) {
		$p = _test_bka_page($key);
		pg_assert_same('private', $p['folder'], "$key: private");
		pg_assert_same(true, $p['noindex'], "$key: noindex");
	}
	pg_assert_same('ecommerce', _test_bka_page('address_book')['requires'], 'address book needs the shop');
}

// Each page link of the account part and the shared parts names a page of
// the finished template; each placed widget is defined once; each widget's
// page exists.
function test_bakery_account_links_and_widgets()
{
	$d = _test_bka_load();
	$keys = array();
	$widgets = array();
	foreach (array_merge(array($d['account']), array_values($d['others'])) as $part) {
		foreach ($part['pages'] as $p) $keys[$p['key']] = true;
		foreach ($part['widgets'] as $k => $w) $widgets[$k] = $w;
	}
	foreach ($d['account']['widgets'] as $k => $w) {
		foreach ($d['others'] as $name => $part) pg_assert_false(isset($part['widgets'][$k]), "widget $k is not also in $name.php");
	}
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', json_encode(array($d['account'], $d['shared'])), $m);
	pg_assert_true(count($m[1]) > 20, 'links found');
	// The finished template's page list knows every linked page and every
	// page of this part (the wholesale part is checked against the list).
	$known = array_flip(_test_bk_page_keys());
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "page link {{page:$key}} names a template page");
	foreach ($d['account']['pages'] as $p) pg_assert_true(isset($known[$p['key']]), $p['key'] . ': in the page list');

	// The account part's pages place only defined widgets.
	foreach (array($d['account']) as $part) {
		foreach ($part['pages'] as $p) {
			$nodes = array();
			_test_bka_nodes($p['tree'], $nodes);
			foreach ($nodes as $n) {
				if (isset($n['props']['templateWidget'])) pg_assert_true(isset($widgets[$n['props']['templateWidget']]), $p['key'] . ': widget ' . $n['props']['templateWidget'] . ' is defined');
			}
		}
	}
	foreach ($d['account']['widgets'] as $k => $w) pg_assert_true($w['page'] === '' || isset($known[$w['page']]), "widget $k: page {$w['page']}");
	pg_assert_contains('"templateWidget":"login_region"', json_encode($d['shared'][0]), 'account bar places the login region');
}

function test_bakery_account_emails_and_menus()
{
	$d = _test_bka_load();
	$w = $d['account']['widgets'];
	pg_assert_same('{{tab:email_account_welcome}}', $w['register']['config']['welcome_email_page_id']);
	pg_assert_same('{{tab:email_password_reset}}', $w['forgot_password']['config']['reset_email_page_id']);
	pg_assert_contains('"href":"__set_password_url"', json_encode($w['account_email_reset']['tree']), 'reset button carries the set password link');
	pg_assert_contains('"text":"__user_first_name"', json_encode($w['account_email_welcome']['tree']), 'welcome greets the member by name');
	pg_assert_same('{{tab:my_account}}', $w['login_region']['config']['account_page_id']);
	pg_assert_same('{{tab:staff}}', $w['login_region']['config']['staff_page_id']);
	pg_assert_same('{{tab:staff}}', $w['my_account']['config']['staff_page_id']);

	// My Account and the login menu lead to the cake orders and the class
	// places; the orders show only for a member who has any.
	foreach (array('my_account', 'login_region') as $k) {
		foreach (array('my_cake_orders', 'my_bookings') as $key) pg_assert_contains('{{page:' . $key . '}}', json_encode($w[$k]['tree']), "$k: $key");
	}
	$mine = json_encode($w['my_account']['tree']);
	foreach (array('my_enquiries', 'cake_order', 'classes', 'wholesale', 'inbox', 'staff_directory') as $key) {
		pg_assert_contains('{{page:' . $key . '}}', $mine, "my account: $key");
	}
	pg_assert_contains('"section":"order_history"', $mine, 'my account: order history');
	pg_assert_contains('"eo_visible_if":"has_orders"', $mine, 'my orders heading only with orders');
	pg_assert_contains('"eo_visible_if":"is_staff"', $mine, 'staff area link only for the staff');

	// The staff area leads to the staff lists and the staff's forms.
	$staff = json_encode(_test_bka_page('staff')['tree']);
	foreach (array('staff_cake_orders', 'staff_bookings', 'staff_enquiries', 'class_new', 'blog_new', 'staff_entry', 'inbox') as $key) {
		pg_assert_contains('{{page:' . $key . '}}', $staff, "staff area: $key");
	}

	// No shop page is linked from this part; without the shop the menu
	// leaves out the address book.
	$json = json_encode($d['account']);
	foreach (_test_bk_shop_keys() as $key) {
		pg_assert_false(strpos($json, '{{page:' . $key . '}}') !== false, "no shop page link: $key");
	}
	if (!(defined('ECOMMERCE') && ECOMMERCE)) {
		pg_assert_false(strpos($mine, '__address_book_url') !== false, 'no address book without the shop');
	}
}

function test_bakery_account_article_form_and_samples()
{
	$d = _test_bka_load();
	$form = _test_bka_page('blog_new')['form'];
	pg_assert_same(1, $form['collection']);
	pg_assert_same('cover_image', $form['share_image_field']);
	pg_assert_same('{{tab:blog}}', $form['confirmation_page_id']);
	$fields = _test_bka_fields($d['account']['widgets']['blog_form']['tree']);
	// The News cards ($post_card) and the post page read these.
	preg_match_all('/"(?:text|href|src|alt|token)":"([a-z_]+)"/', json_encode($d['shared'][4]), $m);
	foreach (array_unique($m[1]) as $f) {
		if (in_array($f, array('submitted_date_and_time', 'form_item_view'), true)) continue;
		pg_assert_true(in_array($f, $fields, true), "article form has the card's $f");
	}
	foreach (array('title', 'summary', 'content', 'cover_image') as $f) pg_assert_true(in_array($f, $fields, true), "article form has $f");

	pg_assert_true(count($form['sample_records']) >= 4, 'sample articles');
	foreach ($form['sample_records'] as $post) {
		foreach (array_keys($post) as $f) pg_assert_true(in_array($f, $fields, true), "sample field $f is a form field");
		pg_assert_true($post['title'] !== '' && $post['content'] !== '', 'sample has a title and words');
		pg_assert_false((bool)preg_match('/\b(19|20)\d\d\b/', $post['title'] . ' ' . $post['summary'] . ' ' . $post['content']), 'sample names no year: ' . $post['title']);
	}

	$staff_fields = _test_bka_fields($d['account']['widgets']['staff_form']['tree']);
	foreach ($d['account']['widgets']['staff_directory']['config']['search_fields'] as $f) pg_assert_true(in_array($f, $staff_fields, true), "directory searches the form's $f");
	pg_assert_same('{{tab:staff_entry}}', $d['account']['widgets']['staff_directory']['config']['custom_form_page_id']);
}

// Ids carry bky-, classes are Bootstrap's or the template's, no faded text.
function test_bakery_account_ids_and_classes()
{
	$d = _test_bka_load();
	$nodes = array();
	foreach ($d['account']['pages'] as $p) _test_bka_nodes($p['tree'], $nodes);
	foreach ($d['account']['widgets'] as $w) _test_bka_nodes($w['tree'], $nodes);
	foreach ($nodes as $n) {
		foreach (preg_split('/\s+/', (string)($n['props']['cssClass'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $c) {
			pg_assert_false((bool)preg_match('/^(pre|pev|pf|pdp|pm|pma|plx|pdl|plw|psl|pco|pcl|pht|pgy|pmk|pwd|pch|pcn|pmu|pph|psh|ptv|pmz|pai|pbw)-/', $c), "class $c is not another template's");
			pg_assert_false(strpos($c, 'opacity-') === 0, "no faded text ($c)");
		}
		$id = (string)($n['props']['id'] ?? '');
		if ($id !== '') pg_assert_same(0, strpos($id, 'bky-'), "id $id is the template's");
	}
}

// Every literal has its Turkish; a baking class reads "atölye", wholesale
// "toptan", the Journal "Günce"; Classes (Sınıflar) is not used.
function test_bakery_account_turkish_words()
{
	$map = pg_test_language_map('tr');
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bakery/account.php');
	preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $src, $m);
	pg_assert_true(count($m[1]) > 100, 'literals found');
	foreach (array_unique($m[1]) as $raw) {
		$key = stripslashes($raw);
		pg_assert_true(isset($map[$key]) && $map[$key] !== '', "Turkish for '$key'");
		if (!isset($map[$key])) continue;
		if (preg_match('/^[a-z ,-]+$/', $key)) continue;
		if (preg_match('/\bBaking Class(es)?\b/i', $key)) pg_assert_true(mb_stripos($map[$key], 'atölye', 0, 'UTF-8') !== false, "'$key' says atölye");
		if (preg_match('/\bWholesale\b/i', $key)) pg_assert_true(mb_stripos($map[$key], 'toptan', 0, 'UTF-8') !== false, "'$key' says toptan");
		if (preg_match('/\bJournal\b/', $key)) pg_assert_true(mb_stripos($map[$key], 'Günce', 0, 'UTF-8') !== false, "'$key' says Günce");
	}
	foreach (array('Classes', 'Class') as $k) {
		pg_assert_false(strpos($src, "lang('" . $k . "')") !== false, "the part does not use lang('$k')");
	}
}

// A staff photo keeps its small round size whatever the file's own size is:
// without a width and a height an uploaded photo was drawn at full size.
function test_bakery_staff_photo_has_a_size()
{
	$tree = json_encode(_test_bka_load()['account']['widgets']['staff_directory']['tree']);
	$picture = strstr($tree, '"cssClass":"rounded-circle object-fit-cover"');
	pg_assert_true($picture !== false, 'the photo is there');
	$picture = substr($picture, 0, strpos($picture, '"children"'));
	pg_assert_contains('"width":"64"', $picture, 'a width');
	pg_assert_contains('"height":"64"', $picture, 'a height');
}
