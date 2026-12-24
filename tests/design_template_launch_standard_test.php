<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the standard pages of the Phone Launch Site design template
 * (includes/design_templates/pinegrap-launch/standard.php): contact, the
 * launch list, the Newsroom and its release page, inbox and conversation,
 * help center, error page and the message e-mails load with their keys and
 * root trees; every page link and every placed widget names a page or
 * widget of the finished template; the contact form opens a conversation
 * and names its e-mail pages; the launch list fills the launch_list group;
 * the threads run on the Comments widget; the lists read the staff page's
 * release form; ids are unique per page and use the template's prefix; no
 * fixed date is written into a page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The parts as the template file reads them: parts.php, mail.php, then
// standard.php in the same scope. Read once per run. Where mail.php is not
// in the tree yet, the e-mail builders are stood in by plain nodes of the
// same signatures, which is all these tests read of them.
function _test_launch_std_load()
{
	static $out = null;
	if ($out !== null) return $out;
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-launch';
	include $dir . '/parts.php';
	if (is_file($dir . '/mail.php')) {
		include $dir . '/mail.php';
	} else {
		$mail_style = function ($css) use ($attr) {
			return array('_attrs' => array($attr('style', $css)));
		};
		$mail_page = function ($children) use ($el, $shared) {
			return array('type' => 'root', 'props' => array('cssClass' => ''), 'children' => array(
				$shared('email_header'), $el('div', 'p-4', '', $children), $shared('email_footer'),
			));
		};
		$mail_heading = function ($text) use ($heading) {
			return $heading('h1', $text, 'h4');
		};
		$mail_para = function ($text, $class = 'mb-3', $style = '') use ($para) {
			return $para($text, $class);
		};
		$mail_button = function ($text, $href, $extra = array()) use ($el, $link) {
			return $el('p', 'my-4', '', array($link($text, $href, 'btn btn-primary', array(), $extra)));
		};
		$mail_line = function ($label, $values) use ($el) {
			return $el('p', 'mb-1', $label, $values);
		};
		$mail_box = function ($children, $name) use ($el) {
			return $el('div', 'p-3', $name, $children);
		};
		$mail_greeting = function () use ($el) {
			return $el('p', 'mb-3', '');
		};
		$mail_settings = array('folder' => 'private', 'search' => false, 'sitemap' => false, 'noindex' => true);
	}
	$out = include $dir . '/standard.php';
	return $out;
}

// Every node of a tree, depth first.
function _test_launch_std_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_launch_std_nodes($child, $out);
	}
}

// A page of the standard part by its key.
function _test_launch_std_page($key)
{
	$d = _test_launch_std_load();
	foreach ($d['pages'] as $p) if ($p['key'] === $key) return $p;
	return null;
}

// The page keys of the finished template: this part's, and the pages of
// the public, shop, requests and account steps.
function _test_launch_std_page_keys()
{
	$d = _test_launch_std_load();
	$keys = array(
		'home', 'features', 'camera', 'specs', 'compare', 'about', 'faq',
		'buy', 'accessories', 'product', 'cart', 'checkout', 'order', 'email_order',
		'tradein', 'tradein_view', 'my_tradeins', 'staff_tradeins', 'support', 'support_view', 'my_support', 'staff_support',
		'privacy', 'email_reply', 'email_comment',
		'my_account', 'staff', 'staff_directory', 'staff_entry', 'blog_new', 'login', 'register', 'set_password', 'logout',
		'profile', 'change_password', 'email_preferences', 'address_book', 'forgot_password',
	);
	foreach ($d['pages'] as $p) $keys[] = $p['key'];
	return $keys;
}

function test_launch_standard_pages_load()
{
	$d = _test_launch_std_load();
	$keys = array();
	foreach ($d['pages'] as $p) {
		pg_assert_true(isset($p['key'], $p['name'], $p['title'], $p['tree'], $p['folder']), 'page has key, name, title, tree, folder');
		pg_assert_same('root', $p['tree']['type'], $p['key'] . ': root tree');
		if ($p['folder'] === 'public' && $p['key'] !== 'error') {
			pg_assert_true(isset($p['meta_description']), $p['key'] . ': description');
		}
		$keys[] = $p['key'];
	}
	pg_assert_same(array('contact', 'newsletter', 'blog', 'blog_post', 'inbox', 'conversation', 'search', 'error',
		'email_new_message', 'email_message_received', 'email_welcome'), $keys);
	foreach (array('inbox', 'conversation') as $key) pg_assert_same('registration', _test_launch_std_page($key)['folder'], "$key: signed in");
	foreach (array('email_new_message', 'email_message_received', 'email_welcome') as $key) {
		$p = _test_launch_std_page($key);
		pg_assert_same('private', $p['folder'], "$key: private");
		pg_assert_same(true, $p['noindex'], "$key: noindex");
	}
	pg_assert_same(true, _test_launch_std_page('error')['noindex'], 'error: noindex');
	// No standard page needs the shop: they all stand without it.
	foreach ($d['pages'] as $p) pg_assert_false(isset($p['requires']), $p['key'] . ': stands without the shop');
}

// Every {{page:}} / {{tab:}} names a page of the finished template, and
// every widget a page places is defined here (the account step's login
// region aside).
function test_launch_standard_links_and_widgets()
{
	$d = _test_launch_std_load();
	$known = array_flip(_test_launch_std_page_keys());
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', json_encode($d), $m);
	pg_assert_true(count($m[1]) > 10, 'links found');
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "page link {{page:$key}} names a template page");

	foreach ($d['pages'] as $p) {
		$nodes = array();
		_test_launch_std_nodes($p['tree'], $nodes);
		foreach ($nodes as $n) {
			if (!isset($n['props']['templateWidget'])) continue;
			$w = $n['props']['templateWidget'];
			pg_assert_true(isset($d['widgets'][$w]), $p['key'] . ": places a known widget $w");
		}
		pg_assert_false(strpos(json_encode($p['tree']), 'comments_block') !== false, $p['key'] . ': no fixed comments block');
	}
	foreach ($d['widgets'] as $key => $w) {
		pg_assert_true($w['page'] === '' || isset($known[$w['page']]), "widget $key: page {$w['page']}");
		pg_assert_true(isset($w['config']['regionType'], $w['tree']), "widget $key: config and tree");
	}
	// The widgets the other parts place and leave to this one.
	foreach (array('newsletter_band', 'home_posts') as $w) pg_assert_true(isset($d['widgets'][$w]), "$w is defined");
}

function test_launch_standard_contact_launch_list_and_threads()
{
	$d = _test_launch_std_load();
	$w = $d['widgets'];

	// The contact form opens a conversation and names its e-mail pages.
	$f = _test_launch_std_page('contact')['form'];
	pg_assert_same('{{tab:conversation}}', $f['confirmation_page_id']);
	pg_assert_same(1, $f['auto_registration']);
	pg_assert_same('{{tab:email_new_message}}', $f['notify_page_id']);
	pg_assert_same('{{tab:email_message_received}}', $f['confirm_page_id']);
	pg_assert_same('{{site_email}}', $f['notify_email']);
	$contact = json_encode($w['contact_form']['tree']);
	foreach (array('first_name', 'last_name', 'email', 'phone', 'topic', 'message') as $name) {
		pg_assert_contains('"name","value":"' . $name . '"', $contact, "contact field $name");
	}

	// The launch list's page owns the form; the band sends to the same one.
	$n = _test_launch_std_page('newsletter')['form'];
	pg_assert_same('{{contact_group:launch_list}}', $n['contact_group_id']);
	pg_assert_same('{{tab:email_welcome}}', $n['confirm_page_id']);
	pg_assert_same('existing', $w['newsletter_band']['config']['form_source']);
	pg_assert_same('{{tab:newsletter}}', $w['newsletter_band']['config']['form_id']);
	pg_assert_same('', $w['newsletter_band']['page'], 'the band is placed by every page');

	// The lists and the release read the staff page's release form.
	foreach (array('home_posts', 'blog_list', 'blog_post') as $key) {
		pg_assert_same('{{tab:blog_new}}', $w[$key]['config']['custom_form_page_id'], "$key: release form");
	}
	pg_assert_same(3, $w['home_posts']['config']['max_results']);
	pg_assert_same('home', $w['home_posts']['page']);
	pg_assert_same('{{tab:blog_post}}', $w['blog_list']['config']['detail_page_id']);
	pg_assert_same(array('title', 'summary', 'content'), $w['blog_list']['config']['search_fields']);

	// The threads: the page's comment settings, its own Comments widget, the
	// reply e-mail of the requests part.
	foreach (array('blog_post' => 'post_comments', 'conversation' => 'conversation_replies') as $page => $widget) {
		$p = _test_launch_std_page($page);
		pg_assert_same(($page === 'blog_post') ? '{{tab:email_comment}}' : '{{tab:email_reply}}', $p['comments']['email_page'], "$page: reply e-mail");
		pg_assert_contains('"templateWidget":"' . $widget . '"', json_encode($p['tree']), "$page places $widget");
		pg_assert_same('comments', $w[$widget]['config']['regionType']);
		pg_assert_same($page, $w[$widget]['page']);
	}
	pg_assert_same('submitter_only', $w['conversation']['config']['access_control']);
	pg_assert_same('{{tab:contact}}', $w['inbox_list']['config']['custom_form_page_id']);
	pg_assert_same(true, $w['inbox_list']['config']['viewer_filter']);
	pg_assert_same('all', $w['site_search']['config']['search_scope']);
}

// Ids are unique per page and carry the template's lx- prefix (the comment
// form's own ids aside); no year or
// calendar date is written into a page, so the sample never reads as an
// old launch.
function test_launch_standard_ids_and_no_fixed_dates()
{
	$d = _test_launch_std_load();
	$trees = array();
	foreach ($d['pages'] as $p) {
		$nodes = array();
		_test_launch_std_nodes($p['tree'], $nodes);
		foreach ($d['widgets'] as $w) if ($w['page'] === $p['key'] && is_array($w['tree'])) _test_launch_std_nodes($w['tree'], $nodes);
		$seen = array();
		foreach ($nodes as $n) {
			if (!isset($n['props']['id']) || $n['props']['id'] === '') continue;
			$id = $n['props']['id'];
			pg_assert_false(isset($seen[$id]), $p['key'] . ": id $id is unique");
			// The comment thread's form controls keep the fixed comment_* ids
			// the Comments widget reads.
			if (strpos($id, 'comment_') !== 0) pg_assert_same(0, strpos($id, 'lx-'), $p['key'] . ": id $id has the template prefix");
			$seen[$id] = true;
		}
		$trees[] = $p['tree'];
	}
	foreach ($d['widgets'] as $w) $trees[] = $w['tree'];
	$text = json_encode($trees, JSON_UNESCAPED_UNICODE);
	pg_assert_false((bool)preg_match('/\b20[2-3]\d\b/', $text), 'no year');
	pg_assert_false((bool)preg_match('/\b\d{4}-\d{2}-\d{2}\b/', $text), 'no ISO date');
}
