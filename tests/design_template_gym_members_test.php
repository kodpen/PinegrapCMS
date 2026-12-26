<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Gym design template's shop and members' area
 * (includes/design_templates/pinegrap-gym/members.php): the pages in their
 * folders, only the shop pages and widgets needing the shop, the catalog
 * a membership product per plan with the plan's prices and days and
 * Unlimited renewed monthly, the
 * listing reading the Memberships group, the members' pages in the
 * members folder, links to template pages, the template's ids and
 * classes, and every literal in Turkish.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// parts.php, mail.php and the members part in one scope, as the template
// file reads them. Read once per run.
function _test_gym_load()
{
	static $out = null;
	if ($out !== null) return $out;
	include PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-gym/parts.php';
	include PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-gym/mail.php';
	$member_part = include PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-gym/members.php';
	$out = array('part' => $member_part, 'plans' => $plans, 'shared' => json_encode(array($header(), $footer(), $join_band())));
	return $out;
}

// Every node of a tree, depth first.
function _test_gym_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_gym_nodes($child, $out);
	}
}

function _test_gym_pages()
{
	$pages = array();
	foreach (_test_gym_load()['part']['pages'] as $p) $pages[$p['key']] = $p;
	return $pages;
}

function test_gym_members_pages_and_folders()
{
	$part = _test_gym_load()['part'];
	pg_assert_same(array('pages', 'widgets', 'catalog'), array_keys($part), 'the part returns pages, widgets and the catalog');
	$folders = array('memberships' => 'public', 'product' => 'public', 'cart' => 'public', 'checkout' => 'public', 'order' => 'public',
		'email_order' => 'private', 'members' => 'members', 'workouts' => 'members');
	$pages = _test_gym_pages();
	pg_assert_same(array_keys($folders), array_keys($pages), 'the pages');
	foreach ($folders as $key => $folder) {
		pg_assert_same($folder, $pages[$key]['folder'], "$key folder");
		pg_assert_true(mb_strlen($pages[$key]['meta_description'] ?? '', 'UTF-8') <= 160, "$key: meta description fits");
		$shop = $folder !== 'members';
		pg_assert_same($shop, ($pages[$key]['requires'] ?? '') === 'ecommerce', "$key: " . ($shop ? 'needs' : 'stands without') . ' the shop');
	}
	foreach (array('members', 'workouts') as $key) pg_assert_false($pages[$key]['sitemap'], "$key: not in the sitemap");
	foreach ($part['widgets'] as $key => $w) {
		pg_assert_same('ecommerce', $w['requires'] ?? '', "$key needs the shop");
		if ($w['page'] !== '' && !in_array($key, array('plan_catalog', 'home_plans'), true)) pg_assert_true(isset($pages[$w['page']]), "$key sits on a page of the part");
	}
}

// A membership product per plan: its SKU, prices and days, not shipped.
function test_gym_members_catalog()
{
	$d = _test_gym_load();
	$groups = $d['part']['catalog']['groups'];
	pg_assert_same(array('memberships', 'gift_cards'), array_keys($groups), 'the memberships and the gift cards');
	pg_assert_same('root', $groups['memberships']['parent'], 'under the top group');
	$products = $groups['memberships']['products'];
	pg_assert_same(count($d['plans']) + 1, count($products), 'a product per plan and Unlimited renewed monthly');
	foreach (array_values($d['plans']) as $n => $p) {
		$pr = $products[$n];
		pg_assert_same($p['sku'], $pr['sku'], "plan $n: SKU");
		pg_assert_same($p['price'], $pr['price'], "plan $n: the plan's prices");
		pg_assert_same($p['days'], $pr['membership_days'], "plan $n: renews the membership by its days");
		pg_assert_false($pr['shippable'], "plan $n: not shipped");
		pg_assert_false(isset($pr['private_folder']), "plan $n: grants no folder of its own");
	}
	// The last is Unlimited paid by the month: charged until cancelled, a
	// month of membership (31 days, so no gap) for each paid charge.
	$monthly = end($products);
	pg_assert_same('GYM-UNLIMITED-MONTHLY', $monthly['sku'], 'the monthly renewal');
	pg_assert_same($d['plans']['unlimited']['price'], $monthly['price'], 'Unlimited\'s prices');
	pg_assert_same(array('period' => 'Monthly'), $monthly['recurring'], 'renewed every month until cancelled');
	pg_assert_same(31, $monthly['membership_days'], 'each charge renews the membership');
	pg_assert_false($monthly['shippable'], 'not shipped');
	$cols = _pg_tpl_recurring_columns($monthly);
	pg_assert_same('1', $cols['recurring'], 'a recurring product');
	pg_assert_same('Monthly', $cols['payment_period'], 'charged monthly');
	pg_assert_same(0, $cols['number_of_payments'], 'until cancelled');
	foreach (array_slice($products, 0, count($d['plans'])) as $n => $pr) pg_assert_false(isset($pr['recurring']), "plan $n: bought once");
	$w = $d['part']['widgets']['membership_catalog'];
	pg_assert_same('{{product_group:memberships}}', $w['config']['product_group_id'], 'the listing reads the Memberships group');
	pg_assert_same('{{tab:memberships}}', $d['part']['widgets']['product_detail']['config']['catalog_listing_page_id'], 'back to the memberships');
}

// Links name template pages; the shared parts never link a shop page.
function test_gym_members_links()
{
	$d = _test_gym_load();
	$json = json_encode(array(_test_gym_pages(), $d['part']['widgets']));
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', $json, $m);
	$known = array_flip(array('home', 'classes', 'timetable', 'plans', 'facilities', 'about', 'faq', 'location',
		'trainers', 'trainer', 'book_online', 'class_booking', 'join', 'privacy', 'contact', 'my_account', 'my_bookings',
		'memberships', 'product', 'cart', 'checkout', 'order', 'email_order', 'members', 'workouts'));
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "{{page:$key}} names a template page");
	foreach (array('product', 'cart', 'checkout', 'order') as $key) {
		pg_assert_false(strpos($d['shared'], '{{page:' . $key . '}}') !== false, "the shared parts do not link $key");
	}
	// Buy a Membership is the footer's only while the shop is on.
	pg_assert_same(defined('ECOMMERCE') && ECOMMERCE, strpos($d['shared'], '{{page:memberships}}') !== false, 'the footer links the memberships with the shop on');
	pg_assert_contains('{{page:workouts}}', json_encode(_test_gym_pages()['members']['tree']), 'the members\' home links the workouts');
}

// Ids carry gy-, classes are Bootstrap's or the template's, no faded text.
function test_gym_members_ids_and_classes()
{
	$nodes = array();
	foreach (_test_gym_pages() as $p) _test_gym_nodes($p['tree'], $nodes);
	foreach (_test_gym_load()['part']['widgets'] as $w) _test_gym_nodes($w['tree'], $nodes);
	foreach ($nodes as $n) {
		foreach (preg_split('/\s+/', (string)($n['props']['cssClass'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $c) {
			pg_assert_false((bool)preg_match('/^(pre|pev|pf|pdp|pm|pma|plx|pdl|plw|psl|pco|pcl|pht)-/', $c), "class $c is not another template's");
			pg_assert_false(strpos($c, 'opacity-') === 0, "no faded text ($c)");
		}
		$id = (string)($n['props']['id'] ?? '');
		// The comments widget's own controls keep the widget's ids.
		if ($id !== '' && strpos($id, 'comment_') !== 0) pg_assert_true(strpos($id, 'gy-') === 0, "id $id is the template's");
	}
}

// Every literal has its Turkish; a membership reads "üyelik".
function test_gym_members_turkish_words()
{
	$map = pg_test_language_map('tr');
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-gym/members.php');
	preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $src, $m);
	foreach (array_unique($m[1]) as $raw) {
		$key = stripslashes($raw);
		pg_assert_true(isset($map[$key]) && $map[$key] !== '', "Turkish for '$key'");
		if (!isset($map[$key])) continue;
		if (preg_match('/\bMemberships?\b/', $key)) pg_assert_true(mb_stripos($map[$key], 'üyelik', 0, 'UTF-8') !== false, "'$key' says üyelik");
	}
}

// The Details tab is one text for every product of the shop, so each line
// must hold on a monthly plan, on the renewed plan and on a gift card.
function test_gym_members_product_details_hold_for_every_product()
{
	$details = _test_gym_load()['part']['catalog']['details'];
	$text = implode("\n", $details);
	pg_assert_contains(lang('Unlimited, Renewed Monthly'), $text, 'the renewed plan is named');
	pg_assert_contains(lang('gift card'), $text, 'the gift card is named');
	pg_assert_false(strpos($text, 'buy the plan again before it ends') !== false, 'the renewed plan is not told to be bought again');
	$map = pg_test_language_map('tr');
	foreach ($details as $line) pg_assert_true(!empty($map[$line]), "Turkish for '$line'");
}

// The order's e-mail goes out for every order, also one of a gift card alone.
function test_gym_order_mail_holds_for_every_order()
{
	$mail = (string) json_encode(_test_gym_load()['part']['widgets']['email_order'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_true(strpos($mail, 'Your membership is ready') === false && strpos($mail, 'Üyeliğiniz hazır') === false, 'a gift card is no membership, and an unpaid one is not ready');
	pg_assert_contains(lang('A membership you bought starts once the payment is confirmed: the members\' pages open in the account you bought it with, or with the member number we send you by e-mail. Say your name at the front desk on your first visit.'), $mail, 'who the step is for and what opens the membership');
	pg_assert_contains(lang('A gift card goes to its recipient in its own e-mail.'), $mail, 'the gift card');
}
