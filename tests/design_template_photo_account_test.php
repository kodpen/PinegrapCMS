<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the account and staff part of the Photography Studio design
 * template (includes/design_templates/pinegrap-photo/account.php): its
 * pages in order, in their folders and with root trees; every page link
 * names a page of the template and every placed widget is defined; the
 * account e-mails are wired to the registration and password widgets and
 * the reset button carries the set password link; My Account leads to the
 * shoot bookings, the proof selections and the client area; the article
 * form has the fields the Photo Journal's lists read and its sample
 * articles fill only those, with no fixed date; the field ids and classes
 * are the template's own; every literal has its Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/language_map.php');
// The page keys of the finished template.
require_once(__DIR__ . '/design_template_photo_test.php');

// parts.php, mail.php and account.php in one scope, as the template file
// includes them, with the other parts of the folder. Read once per run.
function _test_pha_load()
{
	static $out = false;
	if ($out !== false) return $out;
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-photo';
	include $dir . '/parts.php';
	include $dir . '/mail.php';
	$others = array();
	foreach (array('pages_public', 'galleries', 'bookings', 'clients', 'shop', 'standard') as $name) {
		if (is_file($dir . '/' . $name . '.php')) $others[$name] = include $dir . '/' . $name . '.php';
	}
	$out = array(
		'account' => include $dir . '/account.php',
		'others'  => $others,
		'shared'  => array($account_bar_tree(), $header(), $footer(), $notice(), $staff_bar()),
	);
	return $out;
}

function _test_pha_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_pha_nodes($child, $out);
	}
}

function _test_pha_page($key)
{
	$d = _test_pha_load();
	foreach ($d['account']['pages'] as $p) if ($p['key'] === $key) return $p;
	return null;
}

// The field names of a widget tree.
function _test_pha_fields($tree)
{
	$nodes = array();
	_test_pha_nodes($tree, $nodes);
	$out = array();
	foreach ($nodes as $n) {
		if (empty($n['props']['_attrs'])) continue;
		foreach ($n['props']['_attrs'] as $a) if ($a['name'] === 'name') $out[] = $a['value'];
	}
	return $out;
}

function test_photo_account_pages_load()
{
	$d = _test_pha_load();
	$keys = array();
	foreach ($d['account']['pages'] as $p) {
		pg_assert_true(isset($p['key'], $p['name'], $p['title'], $p['tree'], $p['folder']), 'page has key, name, title, tree, folder');
		pg_assert_same('root', $p['tree']['type'], $p['key'] . ': root tree');
		pg_assert_same(false, $p['sitemap'], $p['key'] . ': out of the sitemap');
		$keys[] = $p['key'];
	}
	pg_assert_same(array('login', 'register', 'forgot_password', 'set_password', 'logout',
		'my_account', 'profile', 'change_password', 'email_preferences', 'address_book', 'staff_directory',
		'staff', 'blog_new', 'staff_entry', 'place_entry', 'email_account_welcome', 'email_password_reset'), $keys);
	foreach (array('my_account', 'profile', 'change_password', 'email_preferences', 'address_book', 'staff_directory') as $key) {
		pg_assert_same('registration', _test_pha_page($key)['folder'], "$key: signed in");
	}
	foreach (array('staff', 'blog_new', 'staff_entry', 'place_entry', 'email_account_welcome', 'email_password_reset') as $key) {
		$p = _test_pha_page($key);
		pg_assert_same('private', $p['folder'], "$key: private");
		pg_assert_same(true, $p['noindex'], "$key: noindex");
	}
	pg_assert_same('ecommerce', _test_pha_page('address_book')['requires'], 'address book needs the shop');
}

// Each page link of the account part and the shared parts names a page of
// the template: one of the account part, of the other parts in the tree,
// or of the plan's parts still to come. Each placed widget is defined and
// each widget's page exists.
function test_photo_account_links_and_widgets()
{
	$d = _test_pha_load();
	$keys = array_fill_keys(_test_ph_page_keys(), true);
	$widgets = array();
	foreach (array_merge(array($d['account']), array_values($d['others'])) as $part) {
		foreach ($part['pages'] as $p) $keys[$p['key']] = true;
		foreach ($part['widgets'] as $k => $w) $widgets[$k] = $w;
	}
	foreach ($d['account']['widgets'] as $k => $w) {
		foreach ($d['others'] as $name => $part) pg_assert_false(isset($part['widgets'][$k]), "widget $k is not also in $name.php");
	}
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', json_encode(array($d['account'], $d['shared'])), $m);
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($keys[$key]), "page link {{page:$key}} names a template page");

	$nodes = array();
	foreach ($d['account']['pages'] as $p) _test_pha_nodes($p['tree'], $nodes);
	foreach ($nodes as $n) {
		if (isset($n['props']['templateWidget'])) pg_assert_true(isset($widgets[$n['props']['templateWidget']]), 'widget ' . $n['props']['templateWidget'] . ' is defined');
	}
	foreach ($d['account']['widgets'] as $k => $w) pg_assert_true($w['page'] === '' || isset($keys[$w['page']]), "widget $k: page {$w['page']}");

	// The account bar places the login region this part defines.
	pg_assert_contains('"templateWidget":"login_region"', json_encode($d['shared'][0]), 'account bar places the login region');
}

function test_photo_account_emails_and_widgets()
{
	$d = _test_pha_load();
	$w = $d['account']['widgets'];
	pg_assert_same('{{tab:email_account_welcome}}', $w['register']['config']['welcome_email_page_id']);
	pg_assert_same('{{tab:email_password_reset}}', $w['forgot_password']['config']['reset_email_page_id']);
	pg_assert_contains('"href":"__set_password_url"', json_encode($w['account_email_reset']['tree']), 'reset button carries the set password link');
	pg_assert_contains('"text":"__user_first_name"', json_encode($w['account_email_welcome']['tree']), 'welcome greets the member by name');
	pg_assert_same('account_email', $w['account_email_welcome']['config']['regionType']);
	$login = $w['login_region']['config'];
	pg_assert_same('{{tab:my_account}}', $login['account_page_id']);
	pg_assert_same('{{tab:staff}}', $login['staff_page_id']);
	pg_assert_same('{{tab:staff}}', $w['my_account']['config']['staff_page_id']);

	// My Account and the login menu lead to the client's requests; the
	// orders show only for a member who has any.
	foreach (array('my_account', 'login_region') as $k) {
		$json = json_encode($w[$k]['tree']);
		pg_assert_contains('{{page:my_bookings}}', $json, "$k: my bookings");
		pg_assert_contains('{{page:my_selections}}', $json, "$k: my selections");
	}
	pg_assert_contains('{{page:client_area}}', json_encode($w['my_account']['tree']), 'my account: client area');
	pg_assert_contains('"section":"order_history"', json_encode($w['my_account']['tree']), 'my account: order history');
	pg_assert_contains('"eo_visible_if":"has_orders"', json_encode($w['my_account']['tree']), 'my orders heading only with orders');

	// The staff area leads to both request lists and the staff's forms.
	$staff = json_encode(_test_pha_page('staff')['tree']);
	pg_assert_contains('{{page:staff_bookings}}', $staff, 'staff area: shoot bookings');
	pg_assert_contains('{{page:staff_selections}}', $staff, 'staff area: proof selections');
	pg_assert_contains('{{page:gallery_new}}', $staff, 'staff area: new gallery');
	pg_assert_contains('{{page:blog_new}}', $staff, 'staff area: new article');

	// The shop's pages are never linked from this part: the address book
	// is reached by its token, and the page itself needs the shop.
	pg_assert_false((bool)preg_match('/\{\{page:(vouchers|product|cart|checkout|order)\}\}/', json_encode($d['account'])), 'no shop page link');
}

function test_photo_account_journal_form_and_samples()
{
	$d = _test_pha_load();
	$form = _test_pha_page('blog_new')['form'];
	pg_assert_same(1, $form['collection']);
	pg_assert_same('cover_image', $form['share_image_field']);
	pg_assert_same('{{tab:blog}}', $form['confirmation_page_id']);
	$fields = _test_pha_fields($d['account']['widgets']['blog_form']['tree']);
	// The Journal's cards ($post_card) and the article page read these.
	foreach (array('title', 'summary', 'content', 'cover_image') as $f) pg_assert_true(in_array($f, $fields, true), "article form has $f");

	pg_assert_true(count($form['sample_records']) >= 4, 'sample articles');
	foreach ($form['sample_records'] as $post) {
		foreach (array_keys($post) as $f) pg_assert_true(in_array($f, $fields, true), "sample field $f is a form field");
		pg_assert_true($post['title'] !== '' && $post['content'] !== '', 'sample has a title and words');
		pg_assert_false((bool)preg_match('/\b(19|20)\d\d\b/', $post['title'] . ' ' . $post['summary'] . ' ' . $post['content']), 'sample names no year: ' . $post['title']);
	}

	// The directory lists the fields its form asks for.
	$staff_fields = _test_pha_fields($d['account']['widgets']['staff_form']['tree']);
	foreach ($d['account']['widgets']['staff_directory']['config']['search_fields'] as $f) pg_assert_true(in_array($f, $staff_fields, true), "directory searches the form's $f");
	pg_assert_same('{{tab:staff_entry}}', $d['account']['widgets']['staff_directory']['config']['custom_form_page_id']);
}

// The field ids are the template's own (ph-), so they never meet another
// template's on a site that mixes their pages.
function test_photo_account_field_ids()
{
	$d = _test_pha_load();
	foreach (array('blog_form', 'staff_form') as $k) {
		$nodes = array();
		_test_pha_nodes($d['account']['widgets'][$k]['tree'], $nodes);
		foreach ($nodes as $n) {
			if (isset($n['props']['id'])) pg_assert_same(0, strpos($n['props']['id'], 'ph-'), "$k: id {$n['props']['id']} starts with ph-");
		}
	}
}

// Every literal has its Turkish.
function test_photo_account_turkish_words()
{
	$map = pg_test_language_map('tr');
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-photo/account.php');
	preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $src, $m);
	pg_assert_true(count($m[1]) > 100, 'literals found');
	foreach (array_unique($m[1]) as $raw) {
		$key = stripslashes($raw);
		pg_assert_true(isset($map[$key]) && $map[$key] !== '', "account.php: Turkish for '$key'");
	}
}

// Classes are the template's own: another template's prefix copied in
// would stay unstyled, and no text is faded; no word of the hotel is left.
function test_photo_account_classes_are_its_own()
{
	$d = _test_pha_load();
	$nodes = array();
	foreach ($d['account']['pages'] as $p) _test_pha_nodes($p['tree'], $nodes);
	foreach ($d['account']['widgets'] as $w) if (is_array($w['tree'])) _test_pha_nodes($w['tree'], $nodes);
	foreach ($nodes as $n) {
		foreach (preg_split('/\s+/', (string)($n['props']['cssClass'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $c) {
			pg_assert_false((bool)preg_match('/^(pht|pre|pev|pf|pdp|pm|pma|plx|pdl|plw|psl|pco|pcl|pgy|pch|ptv)-/', $c), "class $c is not another template's");
			pg_assert_false((bool)preg_match('/^opacity-/', $c), "no faded text ($c)");
		}
	}
	pg_assert_false((bool)preg_match('/\b(Hotel|hotel|guest|room)\b/', json_encode($d['account'])), 'no word of the hotel left');
}
