<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the assembled Charity design template
 * (includes/design_templates/pinegrap-charity.php): it is offered with the
 * Donate group of the catalog, carries every part's pages in order and
 * each widget once, every placed widget, shared part and placeholder names
 * something the template defines, only the shop pages need the shop, the
 * search anchors are unique, the pch- classes equal their rules, the
 * comment threads run on the Comments widget with the reply e-mail's card,
 * and the campaigns survive the assembly.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

function _test_ch_asm_tpl()
{
	static $tpl = null;
	if ($tpl === null) $tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-charity.php');
	return $tpl;
}

// Every node of a tree, depth first.
function _test_ch_asm_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_ch_asm_nodes($child, $out);
	}
}

function test_charity_assembly_template_offered()
{
	$all = pg_design_templates();
	pg_assert_true(isset($all['pinegrap-charity']), 'the template is offered');
	pg_assert_true(!isset($all['parts']) && !isset($all['donate']) && !isset($all['volunteer']), 'the parts folder is not read as a template');
	$tpl = _test_ch_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.0.0', '>='), 'a version');
	pg_assert_same('bootstrap5', $tpl['framework']);
	pg_assert_same('bi-heart', $tpl['icon']);
	pg_assert_same(81, $tpl['order']);
	pg_assert_true(!isset($tpl['requires']), 'the template opens without the shop');
	pg_assert_same(4, count($tpl['highlights']));
	pg_assert_same(array('root', 'public', 'registration', 'private', 'reports'), array_keys($tpl['folders']));
	pg_assert_same('public', $tpl['folders']['reports']['access'], 'the reports are public');
	pg_assert_same('modern-soft', $tpl['look']);
	pg_assert_same('emerald', $tpl['palette'], 'the palette the e-mails\' green is made for');
	pg_assert_same(array('newsletter'), array_keys($tpl['contact_groups']), 'the newsletter is the only contact group');
	pg_assert_true(!empty($tpl['contact_groups']['newsletter']['subscription']), 'the newsletter takes subscriptions');
	pg_assert_same(array('donate'), array_keys($tpl['catalog']['groups']), 'the Donate group');
}

function test_charity_assembly_pages_and_widgets()
{
	$tpl = _test_ch_asm_tpl();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-charity';
	include $dir . '/parts.php';
	include $dir . '/mail.php';
	include $dir . '/forms.php';
	$parts = array();
	foreach (array('pages_public', 'donate', 'campaigns', 'volunteer', 'events', 'standard', 'account') as $name) {
		$parts[$name] = include $dir . '/' . $name . '.php';
	}
	$expected = array();
	$widget_count = 0;
	foreach ($parts as $part) {
		foreach ($part['pages'] as $p) $expected[] = $p['key'];
		$widget_count += count($part['widgets']);
	}
	$keys = array();
	foreach ($tpl['pages'] as $p) $keys[] = $p['key'];
	pg_assert_same($expected, $keys, 'every part\'s pages, in order');
	pg_assert_same(count($keys), count(array_unique($keys)), 'page keys are unique');
	pg_assert_same($widget_count, count($tpl['widgets']), 'every widget once');
	pg_assert_same(array('account_bar', 'notice', 'header', 'footer', 'staff_bar', 'donate_band', 'email_header', 'email_footer'), array_keys($tpl['shared']));
	pg_assert_same($parts['donate']['catalog'], $tpl['catalog'], 'the donate part\'s catalog');

	// The template's page list in the data test is the template's pages.
	$listed = _test_ch_asm_page_keys();
	sort($listed);
	$sorted = $keys;
	sort($sorted);
	pg_assert_same($listed, $sorted, 'the data test lists every page');

	$shop_keys = array('product', 'cart', 'checkout', 'order', 'email_order', 'address_book');
	foreach ($tpl['pages'] as $p) {
		pg_assert_same(in_array($p['key'], $shop_keys, true), isset($p['requires']), $p['key'] . ': needs the shop only if it is a shop page');
	}

	// Every placed widget and shared part is defined, every page and tab
	// placeholder names a page, every folder placeholder a folder, every
	// group placeholder a group of the catalog.
	$trees = array();
	foreach ($tpl['pages'] as $p) $trees[] = $p['tree'];
	foreach ($tpl['widgets'] as $w) if (isset($w['tree'])) $trees[] = $w['tree'];
	foreach ($tpl['shared'] as $s) $trees[] = $s['tree'];
	$placed = array();
	foreach ($trees as $tree) {
		$nodes = array();
		_test_ch_asm_nodes($tree, $nodes);
		foreach ($nodes as $n) {
			if (isset($n['props']['templateWidget'])) $placed[$n['props']['templateWidget']] = true;
			if (isset($n['props']['templateShared'])) pg_assert_true(isset($tpl['shared'][$n['props']['templateShared']]), 'shared part ' . $n['props']['templateShared']);
		}
	}
	foreach (array_keys($placed) as $key) pg_assert_true(isset($tpl['widgets'][$key]), 'placed widget ' . $key . ' is defined');
	foreach (array_keys($tpl['widgets']) as $key) pg_assert_true(isset($placed[$key]), 'widget ' . $key . ' is placed');
	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', $json, $m);
	foreach (array_unique($m[1]) as $key) pg_assert_true(in_array($key, $keys, true), 'placeholder names page ' . $key);
	preg_match_all('/\{\{folder:([a-z0-9_]+)\}\}/', $json, $m);
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($tpl['folders'][$key]), 'placeholder names folder ' . $key);
	pg_assert_contains('{{folder:reports}}', $json, 'a report\'s file goes to the reports folder');
	preg_match_all('/\{\{product_group(?:_path)?:([a-z0-9_]+)\}\}/', $json, $m);
	foreach (array_unique($m[1]) as $key) pg_assert_true($key === 'root' || isset($tpl['catalog']['groups'][$key]), 'placeholder names group ' . $key);
	preg_match_all('/\{\{contact_group:([a-z0-9_]+)\}\}/', $json, $m);
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($tpl['contact_groups'][$key]), 'placeholder names contact group ' . $key);
	foreach ($tpl['pages'] as $p) {
		if (isset($p['folder'])) pg_assert_true(isset($tpl['folders'][$p['folder']]), $p['key'] . ': its folder exists');
	}
}

// The data test's page list, read without running its tests.
function _test_ch_asm_page_keys()
{
	require_once(__DIR__ . '/design_template_charity_test.php');
	return _test_charity_page_keys();
}

function test_charity_assembly_search_and_look()
{
	$tpl = _test_ch_asm_tpl();
	$sections = 0;
	foreach ($tpl['pages'] as $p) {
		$nodes = array();
		_test_ch_asm_nodes($p['tree'], $nodes);
		$ids = array();
		foreach ($nodes as $n) if (!empty($n['props']['searchSection'])) $ids[] = $n['props']['id'];
		pg_assert_same(count($ids), count(array_unique($ids)), $p['key'] . ': unique search anchors');
		$sections += count($ids);
	}
	pg_assert_true($sections >= 20, 'the parts mark their search sections');

	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	preg_match_all('/\.(pch-[a-z0-9-]+)/', $css, $m);
	$ruled = array_values(array_unique($m[1]));
	$classes = '';
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $set) {
		foreach ($set as $item) {
			if (!isset($item['tree']) || !is_array($item['tree'])) continue;
			$nodes = array();
			_test_ch_asm_nodes($item['tree'], $nodes);
			foreach ($nodes as $n) if (isset($n['props']['cssClass']) && is_string($n['props']['cssClass'])) $classes .= ' ' . $n['props']['cssClass'];
		}
	}
	preg_match_all('/\bpch-[a-z0-9-]+/', $classes, $m);
	$used = array_values(array_unique($m[0]));
	sort($ruled);
	sort($used);
	pg_assert_same($ruled, $used, 'pch- classes and rules match');
	pg_assert_same(2, count(json_decode($tpl['assets']['fonts'], true)), 'two fonts');
}

function _test_ch_asm_threads()
{
	$request = array('reply' => false, 'watch' => false,
		'options' => array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false));
	return array(
		'post_comments' => array('page' => 'blog_post', 'view' => 'blog_post', 'reply' => true, 'watch' => true,
			'options' => array('order' => 'oldest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 2, 'per_page' => 20, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'campaign_updates' => array('page' => 'campaign', 'view' => 'campaign_detail', 'reply' => false, 'watch' => true,
			'options' => array('order' => 'newest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 10, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'pledge_messages' => array('page' => 'pledge_view', 'view' => 'pledge_detail') + $request,
		'volunteer_messages' => array('page' => 'volunteer_view', 'view' => 'volunteer_detail') + $request,
		'conversation_replies' => array('page' => 'conversation', 'view' => 'conversation') + $request,
	);
}

// No fixed comments block; each thread keeps its page's settings, is drawn
// for a member, a visitor and the staff, and a request's messages are as
// private as the request.
function test_charity_assembly_comment_threads()
{
	$tpl = _tpl_threads_tpl('pinegrap-charity');
	_tpl_threads_check_no_fixed_block('pinegrap-charity', array(
		'campaign_updates' => 'comments', 'conversation_replies' => 'comments', 'email_comment' => 'comments',
		'pledge_messages' => 'comments', 'post_comments' => 'comments', 'volunteer_messages' => 'comments',
	));
	$labels = array('blog_post' => lang('Comment'), 'campaign' => lang('Campaign update'), 'pledge_view' => lang('Message'),
		'volunteer_view' => lang('Message'), 'conversation' => lang('reply'));
	foreach ($labels as $key => $label) {
		$c = _tpl_threads_page($tpl, $key)['comments'];
		pg_assert_same($label, $c['label'], $key . ': its label');
		pg_assert_true($c['login'], $key . ': signed in');
	}
	pg_assert_false(_tpl_threads_page($tpl, 'campaign')['comments']['auto_publish'], 'a visitor\'s message on a campaign waits for the staff');
	// The shared drawing check reads a flat thread oldest first; a
	// campaign's updates come newest first, so they are checked for their
	// settings only.
	foreach (_test_ch_asm_threads() as $key => $t) {
		_tpl_threads_check_thread('pinegrap-charity', $key, $t);
		if ($key !== 'campaign_updates') _tpl_threads_check_draws('pinegrap-charity', $key, $t);
	}
	foreach (array('pledge_detail', 'volunteer_detail', 'conversation') as $view) {
		pg_assert_same('submitter_only', $tpl['widgets'][$view]['config']['access_control'], $view . ': the sender\'s own');
	}
	pg_assert_same('public', $tpl['widgets']['campaign_detail']['config']['access_control'], 'a campaign\'s page is public');
	_tpl_threads_check_email_card('pinegrap-charity', 'email_comment', 'email_reply',
		array('blog_post', 'campaign', 'pledge_view', 'volunteer_view', 'conversation'));
}

// The figures are parts.php's $causes and $campaigns; the assembly keeps
// every part's return under another name, so the pages name every
// campaign and cause and the catalog carries a gift per campaign.
function test_charity_assembly_campaigns_kept()
{
	$tpl = _test_ch_asm_tpl();
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-charity';
	include $dir . '/parts.php';
	pg_assert_same(6, count($campaigns), 'six campaigns in parts.php');
	pg_assert_same(5, count($causes), 'five causes in parts.php');
	$json = json_encode(array($tpl['pages'], $tpl['widgets']), JSON_UNESCAPED_UNICODE);
	$catalog = json_encode($tpl['catalog'], JSON_UNESCAPED_UNICODE);
	foreach ($campaigns as $key => $c) {
		pg_assert_contains(json_encode($c['title'], JSON_UNESCAPED_UNICODE), $json, $key . ': its title is in the template');
		pg_assert_contains($campaign_sku($key), $catalog, $key . ': its gift is in the catalog');
	}
	foreach ($causes as $key => $c) pg_assert_contains(json_encode($c['title'], JSON_UNESCAPED_UNICODE), $json, $key . ': its title is in the template');
	pg_assert_contains($general_sku, $catalog, 'the general gift is in the catalog');
}

// Every literal of the main file has its Turkish.
function test_charity_assembly_turkish_words()
{
	require_once(__DIR__ . '/helpers/language_map.php');
	$map = pg_test_language_map('tr');
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-charity.php');
	preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", $src, $m);
	pg_assert_true(count($m[1]) > 10, 'literals found');
	foreach (array_unique($m[1]) as $raw) {
		$key = stripslashes($raw);
		pg_assert_true(isset($map[$key]) && $map[$key] !== '', "pinegrap-charity.php: Turkish for '$key'");
	}
}

// The theme pass of 1.1.1: no button draws its own pill corner (the look
// gives it, so Modern Soft and Pill differ), the sample portraits are
// neutral grey instead of the Emerald palette's green, and the breadcrumb
// takes the body's emphasis colour.
function test_charity_assembly_follows_the_theme()
{
	$tpl = _test_ch_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.1.1', '>='), 'the version moved for the theme pass');
	$nodes = array();
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $list) {
		foreach ($list as $item) {
			if (isset($item['tree'])) _test_ch_asm_nodes($item['tree'], $nodes);
		}
	}
	$pill_buttons = array();
	$pill_badges = array();
	$fixed = array();
	foreach ($nodes as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		if (strpos($cls, ' btn ') !== false && strpos($cls, ' rounded-pill ') !== false) $pill_buttons[] = trim($cls);
		if (strpos($cls, ' badge ') !== false && strpos($cls, ' rounded-pill ') !== false) $pill_badges[] = trim($cls);
		if (preg_match('/ (text-bg-warning|border-warning|bg-warning-subtle|alert-light) /', $cls)) $fixed[] = trim($cls);
	}
	pg_assert_same(array(), $pill_buttons, 'no button with rounded-pill: the look gives the corner');
	pg_assert_same(array(), $pill_badges, 'no badge with rounded-pill: the look gives the corner');
	pg_assert_same(array(), $fixed, 'no status yellow or light alert in place of the palette');
	pg_assert_true(count($nodes) > 1000, 'the trees were walked');

	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	pg_assert_same(0, preg_match('/d1fae5\\\\\/047857/', $json), 'no green sample portrait');
	pg_assert_true(strpos($json, 'f1f5f9\/334155') !== false, 'neutral sample portraits');

	$about = '';
	foreach ($tpl['pages'] as $p) {
		if ($p['key'] === 'about') $about = json_encode($p['tree']);
	}
	pg_assert_true(strpos($about, 'link-body-emphasis text-decoration-none') !== false, 'the breadcrumb\'s link is the body\'s emphasis colour');
	pg_assert_same(false, strpos($about, 'link-secondary text-decoration-none'), 'no second-colour breadcrumb link');
}

// The home and the signature pages place the Charity blocks
// (style_designer_blocks_charity.js): the Appeal Hero opens the home on the
// featured campaign, the Campaign Cards band holds the featured list, the
// Gift Amounts block sits on the home and the donate page, and the
// campaign page's card is the Appeal Hero's gift card filled from the
// record. Every page moves with interactions kept as pg_fx_normalize()
// writes them, and every pg-charity- class has its rule in User Styles.
function test_charity_assembly_pages_on_the_charity_blocks()
{
	$tpl = _test_ch_asm_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.2.0', '>='), 'the version moved for the pages on the blocks');
	$css = json_decode($tpl['assets']['css'], true)[0]['content'];
	$pages = array();
	foreach ($tpl['pages'] as $p) $pages[$p['key']] = $p;

	$want = array(
		'home'     => array('Charity Appeal', 'Charity (Campaigns)', 'Charity (Gift Amounts)'),
		'donate'   => array('Charity (Gift Amounts)'),
		'campaigns' => array(),
		'our_work' => array(),
		'about'    => array(),
		'impact'   => array(),
		'events'   => array(),
		'volunteer' => array(),
	);
	$classes = '';
	foreach ($want as $key => $labels_wanted) {
		$nodes = array();
		_test_ch_asm_nodes($pages[$key]['tree'], $nodes);
		$labels = array();
		$h1 = $effects = 0;
		foreach ($nodes as $n) {
			$classes .= ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '');
			if (isset($n['props']['_label'])) $labels[] = $n['props']['_label'];
			if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') === 'h1') $h1++;
			if (!isset($n['props']['_fx'])) continue;
			$effects++;
			$kept = pg_fx_normalize($n['props']['_fx']);
			foreach ($n['props']['_fx'] as $field => $value) {
				pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, "$key: $field is kept as written");
			}
		}
		pg_assert_true($h1 <= 1, "$key: one h1 at most");
		pg_assert_true($effects > 0, "$key: the page moves");
		foreach ($labels_wanted as $label) pg_assert_true(in_array(lang($label), $labels, true), "$key: places $label");
	}
	foreach (array('campaigns_list', 'home_campaigns', 'campaign_detail') as $w) {
		$nodes = array();
		_test_ch_asm_nodes($tpl['widgets'][$w]['tree'], $nodes);
		foreach ($nodes as $n) $classes .= ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '');
	}
	preg_match_all('/(?<![\w-])pg-charity-[a-z0-9-]+(?![\w-])/', $classes, $m);
	$used = array_unique($m[0]);
	foreach (array('pg-charity-progress', 'pg-charity-figure', 'pg-charity-amounts', 'pg-charity-tag') as $c) {
		pg_assert_true(in_array($c, $used, true), "$c is placed");
	}
	foreach ($used as $c) pg_assert_contains('.' . $c, $css, "the rule of $c ships");

	// The Appeal Hero: the featured campaign's title is the home's h1, one
	// bar at its percent, four amounts and Donate, all on that campaign.
	$home = json_encode($pages['home']['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	$main = null;
	foreach ($pages['home']['tree']['children'] as $c) if (($c['props']['tag'] ?? '') === 'main') $main = $c;
	$hero = $main['children'][0];
	pg_assert_same(lang('Charity Appeal'), $hero['props']['_label'], 'the home opens on the Appeal Hero');
	$nodes = array();
	_test_ch_asm_nodes($hero, $nodes);
	$give = '{{page:donate}}?campaign=' . rawurlencode(lang('Ten Wells for the Dry Valley'));
	$bars = $gives = 0;
	foreach ($nodes as $n) {
		$tag = $n['props']['tag'] ?? '';
		if ($tag === 'h1') pg_assert_same(lang('Ten Wells for the Dry Valley'), $n['props']['text'], 'the campaign is the h1');
		if ($tag === 'progress') {
			$bars++;
			$attrs = array();
			foreach ($n['props']['_attrs'] as $a) $attrs[$a['name']] = $a['value'];
			pg_assert_same('72', $attrs['value'], 'the bar is the campaign\'s percent');
			pg_assert_same('pg-charity-progress', $n['props']['cssClass']);
		}
		if (($n['props']['href'] ?? '') === $give) $gives++;
	}
	pg_assert_same(1, $bars, 'one bar in the appeal');
	pg_assert_same(5, $gives, 'four amounts and Donate open the donate page on the campaign');
	pg_assert_contains('"templateWidget":"home_campaigns"', $home, 'the Campaign Cards band holds the featured list');

	// Gift Amounts: four cards, one marked; on the donate page they open
	// its list of gifts, which keeps its search anchor.
	foreach (array('home' => '{{page:donate}}', 'donate' => '#give-online') as $key => $href) {
		$nodes = array();
		_test_ch_asm_nodes($pages[$key]['tree'], $nodes);
		$cards = $marked = $links = 0;
		foreach ($nodes as $n) {
			if (($n['props']['_label'] ?? '') === lang('Gift Amount')) $cards++;
			if (($n['props']['text'] ?? '') === lang('Most given')) $marked++;
			if (($n['props']['href'] ?? '') === $href && strpos($n['props']['cssClass'] ?? '', 'btn') !== false) $links++;
		}
		pg_assert_same(4, $cards, "$key: four gift amounts");
		pg_assert_same(1, $marked, "$key: one marked as most given");
		pg_assert_true($links >= 5, "$key: every amount and Give another amount lead to giving");
	}
	pg_assert_contains('"id":"gift-amounts"', json_encode($pages['donate']['tree']), 'the donate page keeps the amounts\' search anchor');

	// The campaign page's gift card and the list cards read the record.
	$detail = json_encode($tpl['widgets']['campaign_detail']['tree']);
	pg_assert_contains('pg-charity-amounts', $detail, 'the campaign page offers the gift amounts');
	pg_assert_same(5, substr_count($detail, '"page_id":"{{tab:donate}}","params":[{"name":"campaign","token":"title"}]'), 'four amounts and Donate name the campaign');
	$card = json_encode($tpl['widgets']['campaigns_list']['tree']);
	pg_assert_contains('"page_id":"{{tab:donate}}","params":[{"name":"campaign","token":"title"}]', $card, 'a list card gives to its campaign');
	pg_assert_contains('{{percent}}', $card, 'a list card\'s bar reads the record');
}

// The gift amounts stand two to a row at every width: in the gift card's
// narrow column four would push "Give $250" out of its button.
function test_charity_assembly_gift_amounts_two_to_a_row()
{
	$tpl = _test_ch_asm_tpl();
	$seen = 0;
	foreach (array($tpl['pages'], $tpl['widgets']) as $set) foreach ($set as $key => $part) {
		$nodes = array();
		_test_ch_asm_nodes($part['tree'] ?? array(), $nodes);
		foreach ($nodes as $n) {
			$classes = explode(' ', $n['props']['cssClass'] ?? '');
			if (!in_array('pg-charity-amounts', $classes, true)) continue;
			$seen++;
			pg_assert_true(in_array('pch-amounts', $classes, true), "$key: the amounts carry the template's own rule");
		}
	}
	pg_assert_true($seen >= 2, 'the home\'s and the campaign page\'s amounts');
	$css = $tpl['assets']['css'];
	$block = strrpos($css, '.pg-charity-amounts');
	$own = strpos($css, '.pch-amounts{grid-template-columns:repeat(2,minmax(0,1fr))}');
	pg_assert_true($own !== false && $block !== false && $own > $block, 'the two columns come after the block\'s own rule');
}
