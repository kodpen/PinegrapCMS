<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Beauty Salon design template's parts
 * (includes/design_templates/pinegrap-salon/): the salon's data hangs
 * together, the public pages load with their keys and root trees, every
 * page link names a page of the template, the search anchors are unique,
 * and the booking form keeps what the Clinic's request flow relies on
 * (field names, the date rule, the office-only status, the consent link,
 * the e-mail pages), and the account and staff parts place only defined
 * widgets and build every page the links name. Its comment threads are
 * drawn by the Comments widget (a post's comments, a booking's messages, a
 * conversation's replies, the reply e-mail's card) and a Google Reviews
 * widget stands beside the sample words of the home page. Since 1.3.0 the
 * services page sells gift cards with the shop (shop.php), the contact page
 * carries the Map of places block over the Salon Places list, and Publish
 * switches on the forms, the shop and the map.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_list.php');

// The parts as the template file reads them: parts.php first, then each
// page file in the same scope. Read once per run.
function _test_salon_load()
{
	static $out = null;
	if ($out !== null) return $out;
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-salon';
	include $dir . '/parts.php';
	include $dir . '/mail.php';
	$public = include $dir . '/pages_public.php';
	$booking = include $dir . '/booking.php';
	$standard = include $dir . '/standard.php';
	$account = include $dir . '/account.php';
	$shop = include $dir . '/shop.php';
	$out = array(
		'categories' => $categories,
		'services'   => $services,
		'online_prices' => isset($online_prices) ? $online_prices : array(),
		'team'       => $team,
		'times'      => $time_windows,
		'pages'      => $public,
		'booking'    => $booking,
		'standard'   => $standard,
		'account'    => $account,
		'shop'       => $shop,
		'samples'    => $sample_posts,
		'shared'     => array($account_bar_tree(), $header(), $footer(), $booking_band(), $notice(), $email_header_tree(), $email_footer_tree()),
	);
	return $out;
}

// Every node of a tree, depth first.
function _test_salon_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_salon_nodes($child, $out);
	}
}

// The page keys the finished template carries (the plan's pages); a link
// to any other key would stay a placeholder on the site.
function _test_salon_page_keys()
{
	return array(
		'home', 'services', 'team', 'lookbook', 'about',
		'appointment', 'book_online', 'appointment_view', 'my_appointments', 'privacy',
		'contact', 'inbox', 'conversation', 'newsletter', 'blog', 'blog_post',
		'my_account', 'search', 'staff', 'error', 'forgot_password',
		'email_appointment_new', 'email_appointment_received', 'email_reply',
		'email_new_message', 'email_message_received', 'email_welcome',
		'blog_new', 'login', 'register', 'set_password', 'logout', 'profile',
		'change_password', 'email_preferences', 'address_book', 'staff_directory',
		'staff_entry', 'email_account_welcome', 'email_password_reset',
		'place_entry', 'product', 'cart', 'checkout', 'order', 'email_order',
	);
}

function test_salon_data_hangs_together()
{
	$d = _test_salon_load();
	foreach ($d['services'] as $key => $s) {
		pg_assert_true(isset($d['categories'][$s['category']]), "service $key: known category");
		pg_assert_true($s['title'] !== '' && $s['price'] !== '' && $s['duration'] !== '', "service $key: title, price, duration");
	}
	foreach ($d['team'] as $key => $t) {
		foreach ($t['categories'] as $c) pg_assert_true(isset($d['categories'][$c]), "team $key: known category $c");
	}
	foreach ($d['categories'] as $key => $c) {
		$used = false;
		foreach ($d['services'] as $s) if ($s['category'] === $key) $used = true;
		pg_assert_true($used, "category $key has a service");
	}
}

function test_salon_public_pages_load()
{
	$d = _test_salon_load();
	$keys = array();
	foreach ($d['pages'] as $p) {
		pg_assert_true(isset($p['key'], $p['name'], $p['title'], $p['tree']), 'page has key, name, title, tree');
		pg_assert_same('root', $p['tree']['type'], $p['key'] . ': root tree');
		pg_assert_same('public', $p['folder'], $p['key'] . ': public folder');
		$keys[] = $p['key'];
	}
	pg_assert_same(array('home', 'services', 'team', 'lookbook', 'about'), $keys);
}

// A {{page:<key>}} placeholder anywhere in a page or shared part names a
// page of the finished template.
function test_salon_page_links_name_template_pages()
{
	$d = _test_salon_load();
	$known = array_flip(_test_salon_page_keys());
	$trees = $d['shared'];
	foreach ($d['pages'] as $p) $trees[] = $p['tree'];
	$json = json_encode($trees);
	preg_match_all('/\{\{page:([a-z0-9_]+)\}\}/', $json, $m);
	pg_assert_true(count($m[1]) > 10, 'links found');
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "page link {{page:$key}} names a template page");
}

// Search anchors are unique per page, and every category and team member
// has one on its page.
function test_salon_search_sections()
{
	$d = _test_salon_load();
	$by_page = array();
	foreach ($d['pages'] as $p) {
		$nodes = array();
		_test_salon_nodes($p['tree'], $nodes);
		$ids = array();
		foreach ($nodes as $n) {
			if (!empty($n['props']['searchSection'])) $ids[] = $n['props']['id'];
		}
		pg_assert_same(count($ids), count(array_unique($ids)), $p['key'] . ': unique search anchors');
		$by_page[$p['key']] = $ids;
	}
	foreach (array_keys($d['categories']) as $key) pg_assert_true(in_array('category-' . $key, $by_page['services'], true), "services: #category-$key");
	foreach (array_keys($d['team']) as $key) pg_assert_true(in_array('member-' . $key, $by_page['team'], true), "team: #member-$key");
}

// A link's window is its target prop, never an _attrs target
// (designer/link-target-in-attrs.md); text is never left empty on a link.
function test_salon_links_have_no_attrs_target()
{
	$d = _test_salon_load();
	$trees = $d['shared'];
	foreach ($d['pages'] as $p) $trees[] = $p['tree'];
	$nodes = array();
	foreach ($trees as $t) _test_salon_nodes($t, $nodes);
	foreach ($nodes as $n) {
		foreach (isset($n['props']['_attrs']) ? $n['props']['_attrs'] : array() as $a) {
			pg_assert_true($a['name'] !== 'target', 'no target in _attrs');
		}
	}
}

// Every page and widget tree of the booking part, with the shared parts.
function _test_salon_booking_trees()
{
	$d = _test_salon_load();
	$trees = $d['shared'];
	foreach ($d['booking']['pages'] as $p) $trees[] = $p['tree'];
	foreach ($d['booking']['widgets'] as $w) $trees[] = $w['tree'];
	return $trees;
}

// The booking pages, their folders, and every page or tab placeholder in
// pages, widgets and settings names a page of the template.
function test_salon_booking_pages()
{
	$d = _test_salon_load();
	$keys = array();
	foreach ($d['booking']['pages'] as $p) {
		pg_assert_same('root', $p['tree']['type'], $p['key'] . ': root tree');
		$keys[$p['key']] = $p['folder'];
	}
	pg_assert_same(array(
		'appointment' => 'public', 'book_online' => 'public', 'appointment_view' => 'registration', 'my_appointments' => 'registration', 'privacy' => 'public',
		'email_appointment_new' => 'private', 'email_appointment_received' => 'private', 'email_reply' => 'private',
	), $keys);

	$known = array_flip(_test_salon_page_keys());
	$json = json_encode(array($d['booking'], _test_salon_booking_trees()));
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', $json, $m);
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "placeholder names a template page: $key");
	foreach ($d['booking']['widgets'] as $wkey => $w) {
		pg_assert_true($w['page'] === '' || isset($known[$w['page']]), "widget $wkey sits on a template page");
	}
}

// The appointment form: the form settings, the named fields, the date
// rule, the office-only status and the consent box with its privacy link.
function test_salon_booking_form()
{
	$d = _test_salon_load();
	$form = null;
	foreach ($d['booking']['pages'] as $p) if ($p['key'] === 'appointment') $form = $p['form'];
	pg_assert_same(1, $form['auto_registration'], 'auto-registration');
	pg_assert_same('{{tab:appointment_view}}', $form['confirmation_page_id']);
	pg_assert_same('{{tab:email_appointment_new}}', $form['notify_page_id']);
	pg_assert_same('{{tab:email_appointment_received}}', $form['confirm_page_id']);

	$nodes = array();
	_test_salon_nodes($d['booking']['widgets']['appointment_form']['tree'], $nodes);
	$fields = array();
	foreach ($nodes as $n) {
		foreach (isset($n['props']['_attrs']) ? $n['props']['_attrs'] : array() as $a) {
			if ($a['name'] === 'name') $fields[$a['value']] = $n;
		}
	}
	foreach (array('service', 'stylist', 'preferred_date', 'preferred_time', 'first_name', 'last_name', 'email', 'phone', 'first_visit', 'notes', 'status', 'consent') as $name) {
		pg_assert_true(isset($fields[$name]), "field $name");
	}
	pg_assert_same(array('min_date' => 'today'), $fields['preferred_date']['props']['_cf']['rules'], 'no date in the past');
	pg_assert_true(!empty($fields['status']['props']['_cf']['office_use_only']), 'status is office use only');
	pg_assert_same(lang('Requested'), $fields['status']['children'][0]['props']['text'], 'every request starts as Requested');
	pg_assert_same(count($d['services']) + 1, count($fields['service']['children']), 'a prompt and every service');
	pg_assert_same(count($d['team']) + 1, count($fields['stylist']['children']), 'No preference and every stylist');

	$consent = null;
	foreach ($nodes as $n) if (isset($n['props']['_label']) && $n['props']['_label'] === lang('Consent')) $consent = $n;
	pg_assert_true($consent !== null, 'consent box');
	pg_assert_same('{{page:privacy}}', $consent['children'][2]['props']['href'], 'consent links the privacy page');
}

// The request's page keeps it to its client; the lists read the form.
function test_salon_booking_views()
{
	$w = _test_salon_load()['booking']['widgets'];
	pg_assert_same('submitter_only', $w['appointment_detail']['config']['access_control']);
	foreach (array('appointment_detail', 'my_appointments_list', 'staff_appointments', 'email_appointment_admin', 'email_appointment_client') as $key) {
		pg_assert_same('{{tab:appointment}}', $w[$key]['config']['custom_form_page_id'], "$key reads the Appointments form");
	}
	pg_assert_true(!empty($w['my_appointments_list']['config']['viewer_filter_submitter']), 'My Appointments shows the client\'s own');
	pg_assert_same('current date', $w['staff_appointments']['config']['filters'][0]['dynamic_value'], 'staff list from today on');

	// The booking card's values carry their bindings on the dd itself.
	$nodes = array();
	_test_salon_nodes($w['appointment_detail']['tree'], $nodes);
	$bound = array();
	foreach ($nodes as $n) {
		if (isset($n['props']['tag']) && $n['props']['tag'] === 'dd' && isset($n['props']['_bindings']['text'])) $bound[] = $n['props']['_bindings']['text'];
	}
	pg_assert_same(array('preferred_date', 'preferred_time', 'stylist', 'first_visit', 'email', 'phone', 'reference_code'), $bound, 'detail values bound');
}

// The standard pages of the first part, their folders, and every page or
// tab placeholder in them names a page of the template; every widget sits
// on a template page or in a shared part.
function test_salon_standard_pages()
{
	$d = _test_salon_load();
	$keys = array();
	foreach ($d['standard']['pages'] as $p) {
		pg_assert_same('root', $p['tree']['type'], $p['key'] . ': root tree');
		$keys[$p['key']] = $p['folder'];
	}
	pg_assert_same(array(
		'contact' => 'public', 'newsletter' => 'public', 'blog' => 'public', 'blog_post' => 'public',
		'inbox' => 'registration', 'conversation' => 'registration', 'search' => 'public', 'error' => 'public',
		'email_new_message' => 'private', 'email_message_received' => 'private', 'email_welcome' => 'private',
	), $keys);

	$known = array_flip(_test_salon_page_keys());
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', json_encode($d['standard']), $m);
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "placeholder names a template page: $key");
	foreach ($d['standard']['widgets'] as $wkey => $w) {
		pg_assert_true($w['page'] === '' || isset($known[$w['page']]), "widget $wkey sits on a template page");
	}
}

// A message becomes a conversation the sender follows from the inbox; the
// newsletter's sign-ups land in its contact group, from the page and the
// band alike.
function test_salon_contact_and_newsletter()
{
	$d = _test_salon_load();
	$forms = array();
	foreach ($d['standard']['pages'] as $p) if (isset($p['form'])) $forms[$p['key']] = $p['form'];
	pg_assert_same(1, $forms['contact']['auto_registration']);
	pg_assert_same('{{tab:conversation}}', $forms['contact']['confirmation_page_id']);
	pg_assert_same('{{contact_group:newsletter}}', $forms['newsletter']['contact_group_id']);
	pg_assert_same('{{tab:email_welcome}}', $forms['newsletter']['confirm_page_id']);

	$w = $d['standard']['widgets'];
	pg_assert_same('{{tab:newsletter}}', $w['newsletter_band']['config']['form_id'], 'the band posts to the newsletter page form');
	pg_assert_same('submitter_only', $w['conversation']['config']['access_control']);
	pg_assert_same('{{tab:contact}}', $w['inbox_list']['config']['custom_form_page_id']);
	foreach (array('home_posts', 'blog_list', 'blog_post') as $key) {
		pg_assert_same('{{tab:blog_new}}', $w[$key]['config']['custom_form_page_id'], "$key reads the blog form");
	}
}

// No word of the Clinic template the salon parts were shaped after is left
// in what a visitor reads.
function test_salon_no_clinic_words()
{
	$d = _test_salon_load();
	$json = json_encode(array($d['pages'], $d['booking'], $d['standard'], $d['account'], $d['shared']), JSON_UNESCAPED_UNICODE);
	foreach (array('doctor', 'patient', 'practice', 'prescription', 'vaccination', 'clinic', 'health letter', 'cl-') as $word) {
		pg_assert_true(stripos($json, $word) === false, "no '$word'");
	}
}

// The account pages and the staff area, their folders; every page or tab
// placeholder names a page of the template; every widget sits on a
// template page or in a shared part, and every widget a page places is
// defined by one of the parts.
function test_salon_account_pages()
{
	$d = _test_salon_load();
	$keys = array();
	foreach ($d['account']['pages'] as $p) {
		pg_assert_same('root', $p['tree']['type'], $p['key'] . ': root tree');
		$keys[$p['key']] = $p['folder'];
	}
	pg_assert_same(array(
		'login' => 'public', 'register' => 'public', 'forgot_password' => 'public', 'set_password' => 'public', 'logout' => 'public',
		'my_account' => 'registration', 'profile' => 'registration', 'change_password' => 'registration',
		'email_preferences' => 'registration', 'address_book' => 'registration', 'staff_directory' => 'registration',
		'staff' => 'private', 'blog_new' => 'private', 'staff_entry' => 'private', 'place_entry' => 'private',
		'email_account_welcome' => 'private', 'email_password_reset' => 'private',
	), $keys);

	$known = array_flip(_test_salon_page_keys());
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', json_encode($d['account']), $m);
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "placeholder names a template page: $key");
	foreach ($d['account']['widgets'] as $wkey => $w) {
		pg_assert_true($w['page'] === '' || isset($known[$w['page']]), "widget $wkey sits on a template page");
	}

	// Every page key of every part is one of the finished template's, once.
	$all = array();
	foreach (array($d['pages'], $d['booking']['pages'], $d['standard']['pages'], $d['account']['pages'], $d['shop']['pages']) as $list) {
		foreach ($list as $p) $all[] = $p['key'];
	}
	pg_assert_same(count($all), count(array_unique($all)), 'no page key twice');
	$missing = array_diff(_test_salon_page_keys(), $all);
	pg_assert_same(array(), array_values($missing), 'every page the links name is built');

	// Every widget placed anywhere is defined, and defined once.
	$widgets = array_merge($d['booking']['widgets'], $d['standard']['widgets'], $d['account']['widgets'], $d['shop']['widgets']);
	pg_assert_same(count($d['booking']['widgets']) + count($d['standard']['widgets']) + count($d['account']['widgets']) + count($d['shop']['widgets']), count($widgets), 'no widget key twice');
	$trees = $d['shared'];
	foreach (array($d['pages'], $d['booking']['pages'], $d['standard']['pages'], $d['account']['pages'], $d['shop']['pages']) as $list) {
		foreach ($list as $p) $trees[] = $p['tree'];
	}
	$nodes = array();
	foreach ($trees as $t) _test_salon_nodes($t, $nodes);
	$placed = 0;
	foreach ($nodes as $n) {
		if (!isset($n['props']['templateWidget'])) continue;
		$placed++;
		pg_assert_true(isset($widgets[$n['props']['templateWidget']]), 'placed widget defined: ' . $n['props']['templateWidget']);
	}
	pg_assert_true($placed > 20, 'widgets placed');
}

// The staff area places the coming bookings; the blog's form carries the
// sample posts with the fields the blog widgets read; the account bar's
// login region links the account and staff pages.
function test_salon_staff_and_account()
{
	$d = _test_salon_load();
	$pages = array();
	foreach ($d['account']['pages'] as $p) $pages[$p['key']] = $p;
	pg_assert_true(strpos(json_encode($pages['staff']['tree']), '"staff_appointments"') !== false, 'staff page places staff_appointments');
	pg_assert_same('ecommerce', $pages['address_book']['requires']);
	pg_assert_true(!empty($pages['staff']['noindex']), 'staff area is noindex');

	$form = $pages['blog_new']['form'];
	pg_assert_same(1, $form['collection']);
	pg_assert_same('cover_image', $form['share_image_field']);
	pg_assert_same(4, count($form['sample_records']));
	foreach ($form['sample_records'] as $r) {
		pg_assert_same(array('title', 'summary', 'content', 'cover_image'), array_keys($r), 'sample post fields');
	}
	pg_assert_same('{{tab:staff_directory}}', $pages['staff_entry']['form']['confirmation_page_id']);

	$w = $d['account']['widgets'];
	pg_assert_same('', $w['login_region']['page'], 'login region sits in the account bar');
	pg_assert_same('{{tab:my_account}}', $w['login_region']['config']['account_page_id']);
	pg_assert_same('{{tab:staff}}', $w['login_region']['config']['staff_page_id']);
	pg_assert_same('{{tab:staff}}', $w['my_account']['config']['staff_page_id']);
	pg_assert_same('{{tab:staff_entry}}', $w['staff_directory']['config']['custom_form_page_id']);
	pg_assert_same('{{tab:email_password_reset}}', $w['forgot_password']['config']['reset_email_page_id']);
	pg_assert_same('{{tab:email_account_welcome}}', $w['register']['config']['welcome_email_page_id']);
	pg_assert_true(strpos(json_encode($w['account_email_reset']['tree']), '__set_password_url') !== false, 'reset e-mail carries the set password link');
}

// The assembled template: the parts' pages and widgets, in their order,
// with the shared parts, the contact group and the template's own look.
// Every psl- class the trees use has its rule in User Styles, and every
// psl- rule is used.
function test_salon_assembled_template()
{
	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-salon.php');
	pg_assert_true(is_array($tpl), 'the template loads');
	$d = _test_salon_load();
	$keys = array();
	foreach ($tpl['pages'] as $p) $keys[] = $p['key'];
	$expected = array();
	foreach (array($d['pages'], $d['booking']['pages'], $d['standard']['pages'], $d['account']['pages'], $d['shop']['pages']) as $list) {
		foreach ($list as $p) $expected[] = $p['key'];
	}
	pg_assert_same($expected, $keys, 'every part\'s pages, in order');
	pg_assert_same(count($d['booking']['widgets']) + count($d['standard']['widgets']) + count($d['account']['widgets']) + count($d['shop']['widgets']), count($tpl['widgets']));
	pg_assert_same(array('account_bar', 'notice', 'header', 'footer', 'staff_bar', 'booking_band', 'email_header', 'email_footer'), array_keys($tpl['shared']));
	pg_assert_true(isset($tpl['contact_groups']['newsletter']), 'the newsletter contact group');
	pg_assert_true(version_compare($tpl['version'], '1.3.0', '>='), 'the version moved');

	// The contact page's details are a search section.
	foreach ($tpl['pages'] as $p) {
		if ($p['key'] !== 'contact') continue;
		$nodes = array();
		_test_salon_nodes($p['tree'], $nodes);
		$ids = array();
		foreach ($nodes as $n) if (!empty($n['props']['searchSection'])) $ids[] = $n['props']['id'];
		pg_assert_true(in_array('contact-details', $ids, true) && in_array('getting-here', $ids, true), 'contact search sections');
	}

	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	preg_match_all('/\.(psl-[a-z0-9-]+)/', $css, $m);
	$ruled = array_unique($m[1]);
	preg_match_all('/\bpsl-[a-z0-9-]+/', json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared'])), $m);
	$used = array_unique($m[0]);
	sort($ruled);
	sort($used);
	pg_assert_same($ruled, $used, 'psl- classes and rules match');
	pg_assert_same(2, count(json_decode($tpl['assets']['fonts'], true)), 'two fonts');
}

// The salon's threads: widget key => its page, the record view above it,
// its options, Reply and Share, the follow boxes.
function _test_salon_threads()
{
	return array(
		'post_comments' => array('page' => 'blog_post', 'view' => 'blog_post', 'reply' => true, 'watch' => true,
			'options' => array('order' => 'oldest', 'featured' => 'first', 'layout' => 'threaded', 'max_depth' => 2, 'per_page' => 20, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'appointment_messages' => array('page' => 'appointment_view', 'view' => 'appointment_detail', 'reply' => false, 'watch' => false,
			'options' => array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
		'conversation_replies' => array('page' => 'conversation', 'view' => 'conversation', 'reply' => false, 'watch' => false,
			'options' => array('order' => 'oldest', 'featured' => 'none', 'layout' => 'flat', 'max_depth' => 1, 'per_page' => 0, 'reply_box' => 'foot', 'replies_shown' => 0, 'long_thread' => 'pages', 'likes' => false, 'time' => 'date', 'own_edit' => false)),
	);
}

// No fixed comments block is left; the widget kinds the salon ships.
function test_salon_comment_widgets()
{
	$tpl = _tpl_threads_tpl('pinegrap-salon');
	_tpl_threads_check_no_fixed_block('pinegrap-salon', array(
		'appointment_messages' => 'comments', 'conversation_replies' => 'comments', 'email_comment' => 'comments', 'post_comments' => 'comments',
	));
	pg_assert_same('google_reviews', pg_sw_widget_kind($tpl['widgets']['google_reviews']['config']), 'and a Google Reviews widget');
	// Each thread keeps its page's comment settings: signed-in writers,
	// published at once, its label and its e-mail.
	$labels = array('blog_post' => lang('Comment'), 'appointment_view' => lang('Message'), 'conversation' => lang('reply'));
	foreach ($labels as $key => $label) {
		$c = _tpl_threads_page($tpl, $key)['comments'];
		pg_assert_same($label, $c['label'], $key . ': its label');
		pg_assert_true($c['login'] && $c['auto_publish'], $key . ': signed in, published at once');
	}
}

function test_salon_comment_threads()
{
	foreach (_test_salon_threads() as $key => $t) {
		_tpl_threads_check_thread('pinegrap-salon', $key, $t);
		_tpl_threads_check_draws('pinegrap-salon', $key, $t);
	}
	// A booking's messages are as private as the booking: the view above
	// them shows it to its client only.
	$tpl = _tpl_threads_tpl('pinegrap-salon');
	foreach (array('appointment_detail', 'conversation') as $view) {
		pg_assert_same('submitter_only', $tpl['widgets'][$view]['config']['access_control'], $view . ': the client\'s own');
	}
}

function test_salon_comment_email()
{
	_tpl_threads_check_email_card('pinegrap-salon', 'email_comment', 'email_reply', array('blog_post', 'appointment_view', 'conversation'));
}

function test_salon_google_reviews()
{
	_tpl_threads_check_google_reviews('pinegrap-salon', 'google_reviews', 'home', lang('Testimonials'));
	// The sample words stay, before the widget.
	$tpl = _tpl_threads_tpl('pinegrap-salon');
	$home = json_encode(_tpl_threads_page($tpl, 'home')['tree'], JSON_UNESCAPED_UNICODE);
	$sample = strpos($home, lang('“Leyla did my wedding make-up. It looked perfect in every photo and lasted until the last dance.”'));
	$widget = strpos($home, '"templateWidget":"google_reviews"');
	pg_assert_true($sample !== false && $widget !== false && $sample < $widget, 'the sample words stay, the widget after them');
}

// The salon's Turkish says "hizmet" and "randevu" throughout: its booking
// field, staff shortcut and statuses use keys of their own, not the shared
// ones translated for other screens ("Servis", "rezervasyon", "Tamamlanmış").
function test_salon_turkish_words()
{
	$map = pg_test_language_map('tr');
	$text = '';
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-salon{,/*}.php', GLOB_BRACE) as $file) {
		$text .= file_get_contents($file);
	}
	foreach (array('Service', 'Completed', 'Cancelled', 'Every booking, newest first, with its status.') as $shared) {
		pg_assert_true(strpos($text, "lang('" . $shared . "')") === false, "the salon does not use the shared key: $shared");
	}
	pg_assert_same('Hizmet', $map['Treatment']);
	pg_assert_same('Tamamlandı', $map['Appointment completed']);
	pg_assert_same('İptal edildi', $map['Appointment cancelled']);
	pg_assert_same('Bugünden itibaren randevu yok.', $map['No appointments from today on.']);
	pg_assert_same(0, strpos($map['email-new-booking'], 'e-posta-'), 'e-mail page names start with e-posta-');
	pg_assert_same(0, strpos($map['email-booking-received'], 'e-posta-'), 'e-mail page names start with e-posta-');
}

// The booking links of the team and services pages carry what was chosen
// (#4801): each value lands in a booking form field that starts with it
// from the page address, and a pick list's value is one of its answers.
function test_salon_booking_links_fill_the_form()
{
	$d = _test_salon_load();
	$controls = _pg_cf_controls($d['booking']['widgets']['appointment_form']['tree']);
	$map = array();
	foreach ($controls as $key => $c) {
		$map[$key] = array('type' => isset($c['type']) ? $c['type'] : '', 'office_use_only' => '0', 'maxlength' => '0');
	}
	foreach (array('service' => 'service', 'stylist' => 'stylist', 'notes' => 'notes') as $field => $param) {
		pg_assert_same($param, isset($controls[$field]['url_param']) ? $controls[$field]['url_param'] : '', $field . ' starts from ?' . $param);
	}

	$links = array();
	foreach ($d['pages'] as $p) {
		$nodes = array();
		_test_salon_nodes($p['tree'], $nodes);
		foreach ($nodes as $n) {
			$href = isset($n['props']['href']) ? (string)$n['props']['href'] : '';
			if (strpos($href, '{{page:appointment}}?') === 0) $links[] = array($p['key'], $href);
		}
	}
	$by_page = array();
	foreach ($links as $l) $by_page[$l[0]][] = $l[1];
	pg_assert_same(count($d['team']), count(isset($by_page['team']) ? $by_page['team'] : array()), 'each stylist\'s card books with them');
	pg_assert_same(3, count(isset($by_page['services']) ? $by_page['services'] : array()), 'each package books it');

	$stylists = 0;
	$notes = 0;
	foreach ($links as $l) {
		parse_str((string)parse_url(substr($l[1], strlen('{{page:appointment}}')), PHP_URL_QUERY), $request);
		pg_assert_true(!empty($request), $l[0] . ': a choice in ' . $l[1]);
		$values = pg_cf_url_prefill_values($controls, $map, $request);
		foreach ($request as $param => $value) {
			$field = array_search($param, array('service' => 'service', 'stylist' => 'stylist', 'notes' => 'notes'), true);
			pg_assert_true($field !== false, $l[0] . ': ?' . $param . ' names a field');
			pg_assert_same($value, isset($values[$field]) ? $values[$field] : null, $l[0] . ': ' . $field . ' starts with ' . $value);
			if (!empty($controls[$field]['options'])) {
				$options = array();
				foreach ($controls[$field]['options'] as $o) $options[] = (string)$o['value'];
				pg_assert_same($value, pg_cf_match_option($value, $options), $l[0] . ': ' . $value . ' is an answer of ' . $field);
			}
			$stylists += ($field === 'stylist') ? 1 : 0;
			$notes += ($field === 'notes') ? 1 : 0;
		}
	}
	pg_assert_same(count($d['team']), $stylists, 'every stylist named as the list names them');
	pg_assert_same(3, $notes, 'every package goes into the notes');
}

// The sample words agree with the opening hours (Monday closed, Tuesday to
// Friday 10:00-20:00, Saturday 09:00-19:00, Sunday 11:00-17:00): no stylist
// works on a Monday, no time of day starts before 10:00, and one that runs
// past Saturday's 19:00 says it is Tuesday to Friday only.
function test_salon_sample_days_and_times_fit_the_hours()
{
	$d = _test_salon_load();
	$week = array('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday');
	foreach ($d['team'] as $key => $t) {
		pg_assert_true((bool)preg_match('/^(\w+) to (\w+)$/', $t['days'], $m), $key . ': days read "X to Y"');
		$i = array_search($m[1], $week, true);
		$last = array_search($m[2], $week, true);
		pg_assert_true($i !== false && $last !== false, $key . ': days are week days');
		for ($n = 0; $n < 7; $n++) {
			pg_assert_true($week[$i] !== 'Monday', $key . ' does not work on Monday, when the salon is closed');
			if ($i === $last) break;
			$i = ($i + 1) % 7;
		}
	}
	pg_assert_true(count($d['times']) > 0, 'times of day');
	foreach ($d['times'] as $w) {
		pg_assert_true((bool)preg_match('/\((\d\d):(\d\d)–(\d\d):(\d\d)/u', $w, $m), $w . ': a time range');
		pg_assert_true($m[1] . $m[2] >= '1000', $w . ': starts when the salon is open');
		pg_assert_true($m[3] . $m[4] <= '2000', $w . ': ends by closing time');
		if ($m[3] . $m[4] > '1900') {
			pg_assert_true(strpos($w, 'Tuesday–Friday') !== false, $w . ': says it is Tuesday to Friday only');
		}
	}
}

// Gift cards (1.3.0): the Gift Cards group's products are gift card
// products whose e-mail carries the code; everything of the shop needs the
// shop, and only the shop's own parts link its pages, so a site without it
// has no dead link.
function test_salon_gift_cards()
{
	$d = _test_salon_load();
	$catalog = $d['shop']['catalog'];
	$group = $catalog['groups']['salon_gift_cards'];
	pg_assert_same('root', $group['parent']);
	pg_assert_true(count($group['products']) >= 1, 'gift cards on sale');
	foreach ($group['products'] as $p) {
		$cols = _pg_tpl_gift_card_columns($p);
		pg_assert_same('1', isset($cols['gift_card']) ? $cols['gift_card'] : '', $p['sku'] . ': a gift card product');
		pg_assert_true(strpos($cols['gift_card_email_body'], '^^code^^') !== false, $p['sku'] . ': the e-mail carries the code');
		pg_assert_true(strpos($cols['gift_card_email_subject'] . $cols['gift_card_email_body'], '&#') === false, $p['sku'] . ': plain text, no entity');
		pg_assert_true(isset($p['price']['USD']), $p['sku'] . ': a USD price');
	}
	foreach ($d['shop']['pages'] as $p) pg_assert_same('ecommerce', $p['requires'], $p['key'] . ': needs the shop');
	foreach ($d['shop']['widgets'] as $key => $w) pg_assert_same('ecommerce', $w['requires'], $key . ': needs the shop');
	pg_assert_same('services', $d['shop']['widgets']['gift_cards']['page'], 'the cards sit on the services page');
	pg_assert_same('{{product_group:salon_gift_cards}}', $d['shop']['widgets']['gift_cards']['config']['product_group_id']);
	$cards = json_encode($d['shop']['widgets']['gift_cards']['tree']);
	foreach (array('__price_formatted', '__reference_label', '__reference_price') as $token) pg_assert_same(1, substr_count($cards, '"' . $token . '"'), "a card reads $token");

	$shop_keys = array();
	foreach ($d['shop']['pages'] as $p) $shop_keys[] = $p['key'];
	$other = array($d['shared'], $d['pages'], $d['booking'], $d['standard'], $d['account']);
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', json_encode($other), $m);
	pg_assert_same(array(), array_values(array_intersect(array_unique($m[1]), $shop_keys)), 'no part outside the shop links a shop page');

	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-salon.php');
	pg_assert_same($catalog, $tpl['catalog'], 'the template carries the catalog');
	pg_assert_same(array('forms', 'commerce', 'maps'), pg_design_template_features($tpl), 'Publish switches on the forms, the shop and the map');
}

// The map (1.3.0): the contact page carries the Map of places block with
// the data attributes pg_map.js reads, and its first form list is the
// public Salon Places list, whose form has the two number fields of the
// coordinates and a sample place; the block's rules are in User Styles.
function test_salon_places_map()
{
	$d = _test_salon_load();
	$contact = null;
	foreach ($d['standard']['pages'] as $p) if ($p['key'] === 'contact') $contact = $p;
	$json = json_encode($contact['tree']);
	foreach (array('data-pg-map', 'data-pg-map-search', 'data-pg-map-picture', 'data-pg-map-status', 'data-pg-map-list', 'data-pg-map-sample') as $a) {
		pg_assert_true(strpos($json, '"' . $a . '"') !== false, "the block carries $a");
	}
	pg_assert_true(pg_place_list_tree_holds_block($json, function () { return ''; }), 'places.php finds the block on the page');
	pg_assert_true(strpos($json, '"templateWidget":"salon_places"') !== false, 'the page places the places list');

	$w = $d['standard']['widgets']['salon_places'];
	pg_assert_same('form_list_view', $w['config']['regionType']);
	pg_assert_same('contact', $w['page']);
	pg_assert_same('{{tab:place_entry}}', $w['config']['custom_form_page_id']);
	pg_assert_true(pg_sw_form_widget_public($w['config']), 'the list is public');

	$entry = null;
	foreach ($d['account']['pages'] as $p) if ($p['key'] === 'place_entry') $entry = $p;
	pg_assert_same(1, $entry['form']['collection']);
	$form = json_encode($d['account']['widgets']['place_form']['tree']);
	foreach (array('latitude', 'longitude') as $name) {
		pg_assert_true(strpos($form, '{"name":"name","value":"' . $name . '"}') !== false, "the form has $name");
	}
	pg_assert_same(2, substr_count($form, '"kind":"number"'), 'the coordinates are number fields');
	$sample = $entry['form']['sample_records'][0];
	pg_assert_true(is_numeric($sample['latitude']) && is_numeric($sample['longitude']), 'the sample place has coordinates');

	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-salon.php');
	$styles = json_decode($tpl['assets']['css'], true);
	pg_assert_contains('.pg-map-list', $styles[0]['content'], 'the cards\' grid rule');
	pg_assert_contains('.pg-map-picture', $styles[0]['content'], 'the picture rule');
}

// The pages follow the palette and the look (1.3.1): no button carries a
// pill corner no look changes (an e-mail's keeps its inline look), the team note wears the palette's tint
// instead of a fixed light grey, and the sample portraits are neutral.
function test_salon_follows_the_theme()
{
	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-salon.php');
	pg_assert_true(version_compare($tpl['version'], '1.3.1', '>='), 'the version moved');
	$nodes = array();
	foreach (array($tpl['pages'], $tpl['widgets'], $tpl['shared']) as $list) {
		foreach ($list as $item) {
			if (isset($item['tree'])) _test_salon_nodes($item['tree'], $nodes);
		}
	}
	$pill_buttons = array();
	foreach ($nodes as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		// An e-mail's button keeps its inline look: a mail client reads no theme.
		$inline = false;
		foreach (isset($n['props']['_attrs']) ? $n['props']['_attrs'] : array() as $a) if ($a['name'] === 'style') $inline = true;
		if (!$inline && strpos($cls, ' btn ') !== false && strpos($cls, ' rounded-pill ') !== false) $pill_buttons[] = trim($cls);
	}
	pg_assert_same(array(), $pill_buttons, 'no button with rounded-pill: the look gives the corner');
	$json = json_encode(array($tpl['pages'], $tpl['widgets'], $tpl['shared']));
	pg_assert_same(0, preg_match('/\balert-light\b/', $json), 'no fixed light alert');
	pg_assert_same(0, strpos($json, 'fce7f3') !== false ? 1 : 0, 'no pink sample portrait');
	pg_assert_true(strpos($json, 'f1f5f9\/334155') !== false, 'neutral sample portraits');
}

// 1.4.0 (salon-2): the home opens on the Salon family's In Today Hero and
// shows the Treatment Timeline, the services page the Aftercare &
// Rebooking table, each with the block's structure and rules; the home and
// the signature pages move (each interaction kept as written by
// pg_fx_normalize()), every pg-salon- class's rule ships in the User
// Styles, the timeline's columns are its minutes and the links and widgets
// the pages carried stay.
function test_salon_pages_on_the_salon_blocks()
{
	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-salon.php');
	pg_assert_true(version_compare($tpl['version'], '1.4.0', '>='), 'the version moved');
	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	$labels_on = array(
		'home'     => array('Salon Hero', 'Services', 'Salon Treatment Timeline', 'Our Team', 'Lookbook', 'Testimonials', 'From the Blog'),
		'services' => array('Salon Aftercare', 'Packages', 'FAQ'),
		'team'     => array('Team'),
		'lookbook' => array('Looks'),
		'about'    => array('Our Story', 'Our Values'),
	);
	$pages = array();
	foreach ($tpl['pages'] as $p) $pages[$p['key']] = $p;
	foreach ($labels_on as $key => $want) {
		$nodes = array();
		_test_salon_nodes($pages[$key]['tree'], $nodes);
		$labels = array();
		$h1 = $effects = 0;
		$classes = '';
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
		pg_assert_same(1, $h1, "$key: one h1");
		pg_assert_true($effects > 0, "$key: the page moves");
		foreach ($want as $label) pg_assert_true(in_array(lang($label), $labels, true), "$key: places $label");
		preg_match_all('/(?<![\w-])pg-salon-[a-z0-9-]+(?![\w-])/', $classes, $m);
		foreach (array_unique($m[0]) as $c) pg_assert_contains('.' . $c, $css, "$key: the rule of $c ships");
	}

	$d = _test_salon_load();
	$home = json_encode($pages['home']['tree'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	pg_assert_true(strpos($home, '"text":"' . lang('Book a Chair') . '","href":"{{page:appointment}}"') !== false, 'the hero opens the booking form');
	pg_assert_true(strpos($home, '"text":"' . lang('See the Treatments') . '","href":"{{page:services}}"') !== false, 'the hero opens the services');
	foreach (array('home_posts', 'google_reviews') as $w) {
		pg_assert_true(strpos($home, '"templateWidget":"' . $w . '"') !== false, "the home places $w");
	}

	$nodes = array();
	_test_salon_nodes($pages['home']['tree'], $nodes);
	$avatars = $free = $bars = $main = $minutes = $cols = 0;
	foreach ($nodes as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		if (strpos($cls, ' pg-salon-avatar ') !== false) {
			$avatars++;
			pg_assert_contains('f1f5f9/334155', $n['props']['src'], 'a neutral portrait');
		}
		if (strpos($cls, ' pg-salon-figure ') !== false && isset($n['props']['href'])) {
			$free++;
			pg_assert_same('{{page:book_online}}', $n['props']['href'], 'a free time opens the free times');
		}
		if (strpos($cls, ' pg-salon-seg ') !== false) {
			$bars++;
			$main += strpos($cls, ' text-bg-primary ') !== false ? 1 : 0;
		}
		if (isset($n['props']['_label']) && $n['props']['_label'] === lang('Stage')) {
			pg_assert_true((bool)preg_match('/^(\d+) min$/', $n['children'][1]['props']['text'], $m), 'a stage gives its minutes');
			$minutes += (int)$m[1];
		}
		if ($n['type'] === 'col' && isset($n['children'][0]['props']['_label']) && $n['children'][0]['props']['_label'] === lang('Stage')) {
			pg_assert_same('6', $n['props']['md'], 'two stages to a row on a tablet');
			pg_assert_same((int)$n['props']['lg'] * 15, (int)preg_replace('/\D/', '', $n['children'][0]['children'][1]['props']['text']), 'a column is fifteen minutes');
			$cols += (int)$n['props']['lg'];
		}
	}
	pg_assert_same(3, $avatars, 'three stylists in today');
	pg_assert_same(3, $free, 'each with a free time');
	pg_assert_same(5, $bars, 'five stages');
	pg_assert_same(1, $main, 'one stage in the primary');
	pg_assert_same(12, $cols, 'the stages fill the row');
	pg_assert_same((int)$d['services']['balayage']['duration'], $minutes, 'the stages add up to the treatment\'s time');

	// The aftercare table: four head cells, a row head per service named
	// as the services list them.
	$nodes = array();
	_test_salon_nodes($pages['services']['tree'], $nodes);
	$col_heads = $row_heads = array();
	foreach ($nodes as $n) {
		if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') !== 'th') continue;
		$scope = '';
		foreach ($n['props']['_attrs'] as $a) if ($a['name'] === 'scope') $scope = $a['value'];
		if ($scope === 'col') $col_heads[] = $n['children'][0]['props']['text'];
		if ($scope === 'row') $row_heads[] = $n['children'][0]['props']['text'];
	}
	pg_assert_same(array(lang('Treatment'), lang('Lasts'), lang('Come back'), lang('At home')), $col_heads);
	pg_assert_same(5, count($row_heads), 'five treatments');
	$titles = array();
	foreach ($d['services'] as $s) $titles[] = $s['title'];
	foreach ($row_heads as $h) pg_assert_true(in_array($h, $titles, true), "$h is a service");
}

// The sample services of the online booking are treatments of the price
// list, as long and as dear as it says.
function test_salon_online_booking_sells_the_price_list()
{
	$d = _test_salon_load();
	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-salon.php');
	$list = array();
	foreach ($d['services'] as $s) $list[$s['title']] = $s;
	$samples = pg_design_template_booking($tpl)['services'];
	pg_assert_true(count($samples) >= 3, 'a few sample services');
	foreach ($samples as $s) {
		pg_assert_true(isset($list[$s['name']]), $s['name'] . ': a treatment of the price list');
		if (!isset($list[$s['name']])) continue;
		$row = $list[$s['name']];
		pg_assert_same((int) $row['duration'], $s['minutes'], $s['name'] . ': as long as the price list says');
		pg_assert_same((int) preg_replace('/\D/', '', $row['price']) * 100, $s['price'], $s['name'] . ': the price of the price list');
	}
}

// A Turkish salon's price list is in lira: the bookings sold online cost
// what it says, not the dollar's figure with a lira sign.
function test_salon_online_booking_costs_the_lira_price_list()
{
	$d = _test_salon_load();
	$tr = json_decode(file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/_.json'), true)
		+ json_decode(file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/f.json'), true);
	$tr = isset($tr['strings']) ? $tr['strings'] : $tr;
	pg_assert_same(3, count($d['online_prices']), 'a price for each treatment booked online');
	foreach ($d['online_prices'] as $key => $prices) {
		$en = $d['services'][$key]['price'];
		pg_assert_same((int) preg_replace('/\D/', '', $en), $prices['USD'], $key . ': the dollar price of the list');
		pg_assert_same((int) preg_replace('/\D/', '', $tr[$en]), $prices['TRY'], $key . ': the lira price of the list');
	}
	pg_assert_contains("isset(\$prices[\$shop_currency])", file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-salon.php'), 'the site\'s base currency picks the price');
}
