<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Bike Shop design template's account and staff part
 * (includes/design_templates/pinegrap-bikeshop/account.php): the pages and
 * widgets it returns, each page carrying the system widget the widget map
 * names for it (the sign-in and settings widgets on the editor's layout,
 * My Account, the login region, the lists, the forms and the e-mails drawn
 * in the template's look), the settings that lead from one account page to
 * the next, the account e-mails' bindings, the staff directory and News
 * forms as collections whose sample records fill their fields, the links,
 * ids, classes and headings, no fixed date and every literal in Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The page keys, the node walker and the form control reader.
require_once(__DIR__ . '/design_template_bikeshop_requests_test.php');

// The parts as the template file reads them, this part last, in one
// scope. Read once per run.
function _test_bikeshopa_load()
{
	static $out = null;
	if ($out !== null) return $out;
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bikeshop';
	include $dir . '/parts.php';
	include $dir . '/cards.php';
	$parts = array();
	$parts['pages_public'] = include $dir . '/pages_public.php';
	include $dir . '/mail.php';
	foreach (array('requests', 'rides', 'shop', 'standard', 'account') as $part_file) $parts[$part_file] = include $dir . '/' . $part_file . '.php';
	$pages = array();
	foreach ($parts['account']['pages'] as $p) $pages[$p['key']] = $p;
	$out = array('parts' => $parts, 'account' => $parts['account'], 'pages' => $pages, 'widgets' => $parts['account']['widgets'],
		'account_bar' => $account_bar_tree());
	return $out;
}

// The bindings of $attr found anywhere in a tree.
function _test_bikeshopa_bindings($tree, $attr)
{
	$found = array();
	foreach (_test_bikeshopr_nodes($tree) as $n) {
		if (isset($n['props']['_bindings'][$attr])) $found[] = $n['props']['_bindings'][$attr];
	}
	return $found;
}

function test_bikeshop_account_pages_and_widgets()
{
	$d = _test_bikeshopa_load();
	pg_assert_same(array('pages', 'widgets'), array_keys($d['account']), 'the part returns pages and widgets');
	pg_assert_same(array('login', 'register', 'forgot_password', 'set_password', 'logout',
		'my_account', 'profile', 'change_password', 'email_preferences', 'address_book',
		'staff', 'staff_directory', 'staff_entry', 'blog_new', 'email_account_welcome', 'email_password_reset'), array_keys($d['pages']));
	pg_assert_same(array('login', 'registration', 'forgot_password', 'set_password', 'logout', 'my_account', 'account_security',
		'account_invoices', 'profile', 'change_password', 'email_preferences', 'address_book', 'login_region',
		'staff_newest_services', 'staff_newest_fits', 'staff_directory_list', 'staff_entry_form', 'blog_form',
		'account_welcome_email', 'password_reset_email'), array_keys($d['widgets']));
	$known = array_flip(_test_bikeshopr_keys());
	$folders = array('login' => 'public', 'register' => 'public', 'forgot_password' => 'public', 'set_password' => 'public', 'logout' => 'public',
		'my_account' => 'registration', 'profile' => 'registration', 'change_password' => 'registration',
		'email_preferences' => 'registration', 'address_book' => 'registration');
	foreach ($d['pages'] as $key => $p) {
		pg_assert_true(isset($known[$key]), "$key is a planned page");
		pg_assert_same($folders[$key] ?? 'private', $p['folder'], "$key: its folder");
		pg_assert_same('root', $p['tree']['type'], "$key: a page tree");
		pg_assert_true((bool)preg_match('/^[a-z0-9-]+$/', $p['name']), "$key: the page name is an address");
		pg_assert_true(!empty($p['noindex']) && $p['search'] === false && $p['sitemap'] === false, "$key: out of the search");
		pg_assert_true(mb_strlen((string)($p['meta_description'] ?? ''), 'UTF-8') <= 160, "$key: meta description fits a result line");
		if ($p['folder'] === 'public') pg_assert_true(trim((string)($p['meta_description'] ?? '')) !== '', "$key: a meta description");
		pg_assert_same($key === 'address_book' ? 'ecommerce' : null, $p['requires'] ?? null, "$key: only the address book needs the shop");
	}
	foreach (array('staff', 'staff_directory', 'staff_entry', 'blog_new') as $key) {
		pg_assert_contains('"templateShared":"staff_bar"', json_encode($d['pages'][$key]['tree']), "$key: the staff bar");
	}
	foreach (array('email_account_welcome', 'email_password_reset') as $key) {
		$tree = json_encode($d['pages'][$key]['tree']);
		pg_assert_contains('"templateShared":"email_header"', $tree, "$key: the shared e-mail header");
		pg_assert_contains('"templateShared":"email_footer"', $tree, "$key: the shared e-mail footer");
	}
}

// Each page carries the widget the widget map names for it: the sign-in,
// password and settings pages the editor's layout, My Account, the lists,
// the forms and the e-mails a tree of their own; every widget sits on its
// page, the login region in the account bar of every page.
// A sign-in widget's starter brings its own container, centred column and
// card: placed inside a column of the page it drew a column inside a column
// and the form was squeezed to about 100 px. So the widget sits straight in
// the page's section, and the aside follows it in a row of its own.
function test_bikeshop_account_sign_in_widget_carries_its_layout()
{
	$d = _test_bikeshopa_load();
	foreach (array('login' => 'login', 'register' => 'registration', 'forgot_password' => 'forgot_password', 'set_password' => 'set_password', 'logout' => 'logout') as $key => $wk) {
		pg_assert_same('starter', $d['widgets'][$wk]['tree'], "$wk: the widget's own layout");
		$section = null;
		foreach (_test_bikeshopr_nodes($d['pages'][$key]['tree']) as $n) {
			if (($n['props']['tag'] ?? '') === 'section' && strpos((string)($n['props']['cssClass'] ?? ''), 'pbs-sign-in') !== false) $section = $n;
		}
		pg_assert_true($section !== null, "$key: the sign-in section");
		pg_assert_same('shared_ref', $section['children'][0]['type'], "$key: the widget is the section's first child");
		pg_assert_same($wk, $section['children'][0]['props']['templateWidget'], "$key: places $wk");
		foreach (_test_bikeshopr_nodes($section) as $n) {
			if (($n['props']['templateWidget'] ?? '') === $wk) continue;
			pg_assert_false(in_array($n['type'], array('col', 'row', 'container'), true) && strpos(json_encode($n), '"templateWidget":"' . $wk . '"') !== false, "$key: no column around the widget");
		}
		pg_assert_same(in_array($key, array('login', 'register'), true) ? 2 : 1, count($section['children']), "$key: the aside only where the page has one");
	}
	pg_assert_contains('.pbs-sign-in .card', file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bikeshop.php'), 'the widget\'s card gets the orange edge');
}

function test_bikeshop_account_widget_map()
{
	$d = _test_bikeshopa_load();
	$w = $d['widgets'];
	$kinds = array(
		'login' => array('login_form', 'login', true), 'registration' => array('registration', 'register', true),
		'forgot_password' => array('forgot_password', 'forgot_password', true), 'set_password' => array('set_password', 'set_password', true),
		'logout' => array('logout', 'logout', true), 'my_account' => array('my_account', 'my_account', false),
		'account_security' => array('account_security', 'my_account', true), 'account_invoices' => array('account_invoices', 'my_account', true),
		'profile' => array('account_profile', 'profile', true), 'change_password' => array('change_password', 'change_password', true),
		'email_preferences' => array('email_preferences', 'email_preferences', true), 'address_book' => array('address_book', 'address_book', true),
		'login_region' => array('login_region', '', false),
		'staff_newest_services' => array('form_list_view', 'staff', false), 'staff_newest_fits' => array('form_list_view', 'staff', false),
		'staff_directory_list' => array('form_list_view', 'staff_directory', false), 'staff_entry_form' => array('custom_form', 'staff_entry', false),
		'blog_form' => array('custom_form', 'blog_new', false),
		'account_welcome_email' => array('account_email', 'email_account_welcome', false), 'password_reset_email' => array('account_email', 'email_password_reset', false),
	);
	pg_assert_same(array_keys($kinds), array_keys($w), 'every widget is mapped');
	foreach ($kinds as $key => $k) {
		list($kind, $page, $starter) = $k;
		pg_assert_same($kind, $w[$key]['config']['regionType'], "$key: a $kind widget");
		pg_assert_same($page, $w[$key]['page'], "$key: on $page");
		pg_assert_same($starter, $w[$key]['tree'] === 'starter', "$key: " . ($starter ? 'the editor\'s layout' : 'a tree of its own'));
		if ($page !== '') pg_assert_contains('"templateWidget":"' . $key . '"', json_encode($d['pages'][$page]['tree']), "$key is placed on its page");
	}
	pg_assert_contains('"templateWidget":"login_region"', json_encode($d['account_bar']), 'the account bar places the login region');
	pg_assert_same('ecommerce', $w['address_book']['requires'] ?? null, 'the address book needs the shop');
	// No page draws a form of its own beside its widget: the forms are the
	// widgets', the pages hold no control.
	foreach ($d['pages'] as $key => $p) {
		pg_assert_same(array(), _test_bikeshopr_controls($p['tree']), "$key: no control outside a widget");
	}
}

// The settings lead from one account page to the next; the e-mails are
// named by the widgets that send them.
function test_bikeshop_account_settings()
{
	$w = _test_bikeshopa_load()['widgets'];
	pg_assert_same('{{tab:my_account}}', $w['login']['config']['redirect_page_id']);
	pg_assert_same('{{tab:forgot_password}}', $w['login']['config']['forgot_password_page_id']);
	pg_assert_same('{{tab:register}}', $w['login']['config']['register_page_id']);
	pg_assert_same('{{tab:email_account_welcome}}', $w['registration']['config']['welcome_email_page_id']);
	pg_assert_true(trim($w['registration']['config']['welcome_email_subject']) !== '', 'a welcome subject');
	pg_assert_same('{{tab:email_password_reset}}', $w['forgot_password']['config']['reset_email_page_id']);
	pg_assert_true(trim($w['forgot_password']['config']['reset_email_subject']) !== '', 'a reset subject');
	pg_assert_same('{{tab:forgot_password}}', $w['set_password']['config']['forgot_password_page_id']);
	foreach (array('registration', 'forgot_password', 'logout', 'my_account', 'account_security', 'profile', 'email_preferences', 'address_book', 'login_region') as $key) {
		pg_assert_same('{{tab:login}}', $w[$key]['config']['login_page_id'], "$key: the sign-in page");
	}
	foreach (array('profile', 'change_password', 'email_preferences', 'address_book') as $key) {
		pg_assert_same('{{tab:my_account}}', $w[$key]['config']['my_account_page_id'], "$key: back to My Account");
	}
	pg_assert_same('{{tab:staff}}', $w['my_account']['config']['staff_page_id'], 'My Account shows the staff area to the staff');
	pg_assert_true(!empty($w['my_account']['config']['redirect_to_login']), 'a visitor is sent to sign in');
	$c = $w['login_region']['config'];
	pg_assert_same(array('{{tab:login}}', '{{tab:register}}', '{{tab:my_account}}', '{{tab:staff}}'),
		array($c['login_page_id'], $c['register_page_id'], $c['account_page_id'], $c['staff_page_id']), 'the login region\'s pages');
}

// My Account: its cards are the links themselves, the account's pages
// bound to their addresses, the staff area only for the staff; the
// appointments and the orders land in their sections while there are any.
// The login region: both states, the toggle a button, the staff link for
// the staff.
function test_bikeshop_account_my_account_and_login_region()
{
	$w = _test_bikeshopa_load()['widgets'];
	$tree = $w['my_account']['tree'];
	$hrefs = _test_bikeshopa_bindings($tree, 'href');
	foreach (array('__profile_url', '__change_password_url', '__email_preferences_url', '__address_book_url', '__staff_url', '__logout_url') as $token) {
		pg_assert_true(in_array($token, $hrefs, true), "My Account links $token");
	}
	foreach (_test_bikeshopr_nodes($tree) as $n) {
		if (!isset($n['props']['_bindings']['href'])) continue;
		if (($n['props']['tag'] ?? '') !== 'a') continue;
		if (strpos((string)$n['props']['cssClass'], 'col-') !== false) {
			$flag = $n['props']['_bindings']['eo_visible_if'] ?? '';
			pg_assert_same($n['props']['_bindings']['href'] === '__staff_url' ? 'is_staff' : '', $flag, 'only the staff card has a flag');
		}
	}
	pg_assert_same(array('bookings', 'order_history'), _test_bikeshopa_bindings($tree, 'section'), 'the appointments and the orders');
	pg_assert_same(array('is_staff', 'has_bookings', 'has_orders'), _test_bikeshopa_bindings($tree, 'eo_visible_if'), 'the flags of My Account');
	pg_assert_true(in_array('not_logged_in', _test_bikeshopa_bindings($tree, 'text'), true), 'a signed-out visitor is told why');
	$json = json_encode($tree);
	foreach (array('my_services', 'my_fits', 'inbox', 'service_request') as $key) pg_assert_contains('{{page:' . $key . '}}', $json, "My Account links $key");

	$region = $w['login_region']['tree'];
	pg_assert_same(array('is_signed_out', 'is_signed_in', 'is_staff'), _test_bikeshopa_bindings($region, 'eo_visible_if'), 'both states and the staff link');
	$hrefs = _test_bikeshopa_bindings($region, 'href');
	sort($hrefs);
	pg_assert_same(array('__login_url', '__logout_url', '__my_account_url', '__register_url', '__staff_url'), $hrefs, 'the region\'s bound links');
	pg_assert_same(array('__user_initials', '__user_first_name'), _test_bikeshopa_bindings($region, 'text'), 'the member\'s initials and name');
	$toggle = 0;
	foreach (_test_bikeshopr_nodes($region) as $n) {
		foreach ((array)($n['props']['_attrs'] ?? array()) as $a) {
			if ($a['name'] === 'data-bs-toggle' && $a['value'] === 'dropdown') {
				pg_assert_same('button', $n['props']['tag'], 'the account toggle is a button');
				$toggle++;
			}
		}
	}
	pg_assert_same(1, $toggle, 'one account menu');
}

// The account e-mails: the greeting, the welcome's way to the account, the
// reset's link to choose a password; no flag, and every inline colour with
// its fallback.
function test_bikeshop_account_emails()
{
	$w = _test_bikeshopa_load()['widgets'];
	$welcome = $w['account_welcome_email']['tree'];
	$reset = $w['password_reset_email']['tree'];
	pg_assert_same(array('__my_account_url', '__confirm_address_url'), _test_bikeshopa_bindings($welcome, 'href'), 'the welcome links the account and confirms the address');
	pg_assert_same(array('__set_password_url'), _test_bikeshopa_bindings($reset, 'href'), 'the reset links the new password');
	foreach (array('welcome' => $welcome, 'reset' => $reset) as $name => $tree) {
		pg_assert_true(in_array('__user_first_name', _test_bikeshopa_bindings($tree, 'text'), true), "$name greets the member");
		pg_assert_same($name === 'welcome' ? array('can_confirm_address') : array(), _test_bikeshopa_bindings($tree, 'eo_visible_if'), "$name: only the confirm link has a flag");
		preg_match_all('/"name":"style","value":"([^"]*)"/', json_encode($tree, JSON_UNESCAPED_SLASHES), $m);
		pg_assert_true(count($m[1]) > 0, "$name: inline styles");
		foreach ($m[1] as $style) pg_assert_same(0, preg_match('/var\(\s*--[\w-]+\s*\)/', $style), "$name: var() keeps a fallback in $style");
	}
}

// The staff directory and the News forms are collections; their sample
// records fill exactly the fields of the form, the News form gives the
// post page and the lists what they read, the pictures take only pictures.
function test_bikeshop_account_collections()
{
	$d = _test_bikeshopa_load();
	$w = $d['widgets'];
	foreach (array('staff_entry' => 'staff_entry_form', 'blog_new' => 'blog_form') as $page => $widget) {
		$f = $d['pages'][$page]['form'];
		pg_assert_same(1, $f['collection'], "$page: a collection");
		pg_assert_same('page', $w[$widget]['config']['form_source'], "$page: the page owns the form");
		$controls = _test_bikeshopr_controls($w[$widget]['tree']);
		pg_assert_true(count($f['sample_records']) >= 4, "$page: sample records");
		foreach ($f['sample_records'] as $n => $r) {
			pg_assert_same(array_keys($controls), array_keys($r), "$page record $n: the form's fields");
			foreach ($r as $field => $value) pg_assert_true(trim((string)$value) !== '', "$page record $n: $field");
		}
		foreach ($controls as $name => $c) {
			if (($c['cf']['upload_folder_id'] ?? '') !== '') pg_assert_same('image', $c['cf']['kind'] ?? '', "$page: $name takes pictures");
		}
	}
	pg_assert_same('{{tab:staff_directory}}', $d['pages']['staff_entry']['form']['confirmation_page_id']);
	pg_assert_same('{{tab:blog}}', $d['pages']['blog_new']['form']['confirmation_page_id']);
	pg_assert_same('{{tab:staff_entry}}', $w['staff_directory_list']['config']['custom_form_page_id']);
	// What the post page and the lists bind is a field of the News form.
	$blog = array_keys(_test_bikeshopr_controls($w['blog_form']['tree']));
	pg_assert_same(array('title', 'summary', 'content', 'cover_image'), $blog, 'the News fields');
	$std = $d['parts']['standard']['widgets'];
	$bound = array_merge(_test_bikeshopa_bindings($std['blog_post']['tree'], 'text'), _test_bikeshopa_bindings($std['blog_list']['tree'], 'src'));
	foreach (array('title', 'summary', 'content', 'cover_image') as $field) pg_assert_true(in_array($field, $bound, true), "the post page or the list reads $field");
	pg_assert_same('cover_image', $d['pages']['blog_new']['form']['share_image_field']);
	// What the directory's cards bind is a field of the staff form.
	$staff = array_keys(_test_bikeshopr_controls($w['staff_entry_form']['tree']));
	foreach (array_merge(_test_bikeshopa_bindings($w['staff_directory_list']['tree'], 'text'), _test_bikeshopa_bindings($w['staff_directory_list']['tree'], 'src')) as $field) {
		if (strpos($field, '__') === 0) continue;
		pg_assert_true(in_array($field, $staff, true), "the directory reads the staff form's $field");
	}
	foreach ($w['staff_directory_list']['config']['search_fields'] as $field) pg_assert_true(in_array($field, $staff, true), "the directory searches $field");
	// The newest requests are the staff's rows, five at most.
	foreach (array('staff_newest_services' => 'service', 'staff_newest_fits' => 'fit') as $key => $kind) {
		$c = $w[$key]['config'];
		pg_assert_same('{{tab:' . $kind . '_request}}', $c['custom_form_page_id'], "$key: its form");
		pg_assert_same('{{tab:' . $kind . '_view}}', $c['detail_page_id'], "$key: its page");
		pg_assert_same(5, $c['max_results'], "$key: five at most");
		pg_assert_false(isset($c['viewer_filter']), "$key: every rider's");
	}
}

// Every link names a page of the finished template, never ?view=; ids and
// classes are the template's own; the pages drawn here have one h1 and no
// heading level skipped, the sign-in pages leave the h1 to their widget;
// no year, month or date is written into the part.
function test_bikeshop_account_links_ids_classes_headings()
{
	$d = _test_bikeshopa_load();
	$known = array_flip(_test_bikeshopr_keys());
	$json = json_encode($d['account']);
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', $json, $m);
	pg_assert_true(count(array_unique($m[1])) > 15, 'links found');
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "page link {{page:$key}} names a template page");
	pg_assert_false(strpos($json, '?view=') !== false, 'never ?view=');
	preg_match_all('/\{\{folder:([a-z]+)\}\}/', $json, $m);
	pg_assert_same(array('public'), array_values(array_unique($m[1])), 'the pictures go to the public folder');

	$ids = array();
	foreach ($d['parts'] as $name => $part) {
		if ($name === 'account') continue;
		foreach (array_merge($part['pages'], array_values($part['widgets'])) as $p) {
			if (!is_array($p['tree'])) continue;
			foreach (_test_bikeshopr_nodes($p['tree']) as $n) {
				$id = (string)($n['props']['id'] ?? '');
				if ($id !== '') $ids[$id] = true;
			}
		}
	}
	$trees = array();
	foreach ($d['pages'] as $key => $p) $trees[$key] = $p['tree'];
	foreach ($d['widgets'] as $key => $w) if (is_array($w['tree'])) $trees['widget ' . $key] = $w['tree'];
	foreach ($trees as $key => $tree) {
		foreach (_test_bikeshopr_nodes($tree) as $n) {
			foreach (preg_split('/\s+/', (string)($n['props']['cssClass'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $c) {
				if (preg_match('/^([a-z]{3})-/', $c, $pre) && $pre[1][0] === 'p') pg_assert_true($pre[1] === 'pbs', "$key: class $c is not another template's");
				pg_assert_false((bool)preg_match('/^pg-(?!bike-|hide-if-empty$|field-value$)/', $c), "$key: only the bike block family's rules ($c)");
				pg_assert_false(strpos($c, 'opacity-') === 0, "$key: no faded text ($c)");
				pg_assert_false(in_array($c, array('text-white', 'bg-white', 'bg-dark', 'text-dark', 'btn-light', 'text-muted', 'text-body-tertiary'), true), "$key: no fixed or faint colour ($c)");
			}
			$id = (string)($n['props']['id'] ?? '');
			if ($id === '') continue;
			pg_assert_true(strpos($id, 'bikeshop-') === 0, "$key: id $id is the template's");
			pg_assert_false(isset($ids[$id]), "id $id once, beside the other pages' ids");
			$ids[$id] = true;
		}
	}
	foreach ($d['pages'] as $key => $p) {
		if (strpos($key, 'email_') === 0) continue;
		$levels = array();
		foreach (_test_bikeshopr_nodes($p['tree']) as $n) {
			if (preg_match('/^h([1-6])$/', (string)($n['props']['tag'] ?? ''), $hm)) $levels[] = (int)$hm[1];
		}
		if ($p['folder'] === 'public') {
			pg_assert_same(0, count(array_keys($levels, 1, true)), "$key: the widget's title is the h1");
			continue;
		}
		pg_assert_same(1, count(array_keys($levels, 1, true)), "$key: one h1");
		$set = array_values(array_unique($levels));
		sort($set);
		pg_assert_same(range(1, max($set)), $set, "$key: no heading level skipped");
	}
	$text = rawurldecode(json_encode($d['account'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
	pg_assert_false((bool)preg_match('/\b(19|20)[0-9]{2}\b/', $text), 'no year in the sample');
	pg_assert_false((bool)preg_match('/\b\d{4}-\d{2}-\d{2}\b/', $text), 'no ISO date');
	pg_assert_false((bool)preg_match('/\b(January|February|March|April|June|July|August|September|October|November|December)\b/', $text), 'no month in the sample');
}

// Every literal has its Turkish, and the Turkish names the template's
// things one way: "atölye", "bisiklet dükkânı", "servis talebi", "grup
// sürüşü", "kimse geride kalmaz", "bike fit" kept.
function test_bikeshop_account_turkish_words()
{
	$map = pg_test_language_map('tr');
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-bikeshop/account.php');
	preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $src, $m);
	pg_assert_true(count($m[1]) > 100, 'literals found');
	foreach (array_unique($m[1]) as $raw) {
		$key = stripslashes($raw);
		pg_assert_true(isset($map[$key]) && $map[$key] !== '', "Turkish for '$key'");
		if (!isset($map[$key]) || preg_match('/^[a-z0-9-]+$/', $key)) continue;
		$tr = $map[$key];
		if (preg_match('/\bworkshop\b/i', $key)) pg_assert_true(mb_stripos($tr, 'atölye', 0, 'UTF-8') !== false, "'$key' says atölye");
		if (preg_match('/\bbike shop\b/i', $key)) pg_assert_true(mb_stripos($tr, 'bisiklet dükkân', 0, 'UTF-8') !== false, "'$key' says bisiklet dükkânı");
		if (preg_match('/\bservice requests?\b/i', $key) && !preg_match('/My Service Requests/', $key)) pg_assert_true((bool)preg_match('/servis tale[bp]/iu', $tr), "'$key' says servis talebi");
		if (preg_match('/\bgroup rides?\b/i', $key)) pg_assert_true(mb_stripos($tr, 'grup sürüş', 0, 'UTF-8') !== false, "'$key' says grup sürüşü");
		if (preg_match('/\bno-drop\b/i', $key)) pg_assert_true(mb_stripos($tr, 'kimse geride kal', 0, 'UTF-8') !== false, "'$key' says kimse geride kalmaz");
		if (preg_match('/\bbike fit\b/i', $key)) pg_assert_true(mb_stripos($tr, 'bike fit', 0, 'UTF-8') !== false, "'$key' keeps bike fit");
	}
}
