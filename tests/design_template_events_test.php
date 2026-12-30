<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Events and Conferences design template's parts
 * (includes/design_templates/pinegrap-events/): the conference's data hangs
 * together (tracks, speakers and their sessions, passes), the public pages
 * load with their keys and root trees, every page link names a page of the
 * finished template, the anchors a link or a search result opens exist and
 * are unique, no fixed date is written into the sample, and the home page
 * places the Google Reviews widget beside its sample testimonials; the
 * events are dated records of the Events form, listed from today on; the
 * registration form keeps what the request flow relies on (field names,
 * the event and pass filled from the address, the office-only status, the
 * consent link, the e-mail pages); its messages and the reply e-mail run
 * on the Comments widget, with no fixed comments block; the Turkish words
 * name one thing one way (a ticket, a track, the registration pages).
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

// The parts as the template file reads them: parts.php first, then each
// page file in the same scope. Read once per run.
function _test_events_load()
{
	static $out = null;
	if ($out !== null) return $out;
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-events';
	include $dir . '/parts.php';
	include $dir . '/mail.php';
	$public = include $dir . '/pages_public.php';
	$events = include $dir . '/events.php';
	$tickets = include $dir . '/tickets.php';
	$out = array(
		'tracks'    => $tracks,
		'speakers'  => $speakers,
		'programme' => $programme,
		'kinds'     => $session_kinds,
		'passes'    => $passes,
		'sponsors'  => $sponsors,
		'pages'     => $public['pages'],
		'widgets'   => $public['widgets'],
		'events'    => $events,
		'tickets'   => $tickets,
		'samples'   => $sample_events,
		'shared'    => array($account_bar_tree(), $header(), $footer(), $register_band(), $notice(), $staff_bar(), $email_header_tree(), $email_footer_tree()),
	);
	return $out;
}

// Every node of a tree, depth first.
function _test_events_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_events_nodes($child, $out);
	}
}

// The page keys the finished template carries (the plan's pages); a link
// to any other key would stay a placeholder on the site.
function _test_events_page_keys()
{
	return array(
		'home', 'programme', 'speakers', 'venue', 'about',
		'events', 'event_view', 'calendar', 'calendar_event', 'event_new', 'registration', 'registration_view', 'my_registrations', 'privacy',
		'email_registration_new', 'email_registration_received', 'email_reply',
		'tickets', 'product', 'cart', 'checkout', 'order', 'email_order',
		'contact', 'inbox', 'conversation', 'newsletter', 'blog', 'blog_post', 'search', 'error',
		'my_account', 'staff', 'blog_new', 'login', 'register', 'set_password', 'logout', 'profile',
		'change_password', 'email_preferences', 'address_book', 'staff_directory', 'staff_entry', 'place_entry', 'forgot_password',
	);
}

function test_events_data_hangs_together()
{
	$d = _test_events_load();
	$sessions = array();
	foreach ($d['programme'] as $day => $p) {
		pg_assert_true(count($p['sessions']) > 3, "$day has sessions");
		foreach ($p['sessions'] as $s) {
			pg_assert_false(isset($sessions[$s['key']]), 'session key ' . $s['key'] . ' is unique');
			$sessions[$s['key']] = $s;
			pg_assert_true(isset($d['kinds'][$s['kind']]), $s['key'] . ': known kind');
			pg_assert_true($s['track'] === '' || isset($d['tracks'][$s['track']]), $s['key'] . ': known track');
			pg_assert_true($s['speaker'] === '' || isset($d['speakers'][$s['speaker']]), $s['key'] . ': known speaker');
			pg_assert_true((bool)preg_match('/^\d{2}:\d{2}$/', $s['time']), $s['key'] . ': time');
		}
	}
	foreach ($d['speakers'] as $key => $s) {
		pg_assert_true(isset($d['tracks'][$s['track']]), "speaker $key: known track");
		pg_assert_true(isset($sessions[$s['session']]), "speaker $key: session in the programme");
		pg_assert_same($key, $sessions[$s['session']]['speaker'], "speaker $key: the session is theirs");
	}
	$skus = array();
	foreach ($d['passes'] as $key => $p) {
		pg_assert_true((bool)preg_match('/^EVENTS-PASS-[A-Z]+$/', $p['sku']), "pass $key: SKU");
		$skus[] = $p['sku'];
		pg_assert_true(count($p['items']) > 0, "pass $key: what it includes");
	}
	pg_assert_same(count($skus), count(array_unique($skus)), 'pass SKUs are unique');
	pg_assert_true(isset($d['sponsors']['headline'], $d['sponsors']['gold'], $d['sponsors']['partner']), 'sponsor tiers');
}

function test_events_public_pages_load()
{
	$d = _test_events_load();
	$keys = array();
	foreach ($d['pages'] as $p) {
		pg_assert_true(isset($p['key'], $p['name'], $p['title'], $p['tree'], $p['meta_description']), 'page has key, name, title, tree, description');
		pg_assert_same('root', $p['tree']['type'], $p['key'] . ': root tree');
		pg_assert_same('public', $p['folder'], $p['key'] . ': public folder');
		$keys[] = $p['key'];
	}
	pg_assert_same(array('home', 'programme', 'speakers', 'venue', 'about'), $keys);
}

// A {{page:<key>}} placeholder anywhere in a page or shared part names a
// page of the finished template.
function test_events_page_links_name_template_pages()
{
	$d = _test_events_load();
	$known = array_flip(_test_events_page_keys());
	$trees = $d['shared'];
	foreach (array_merge($d['pages'], $d['events']['pages'], $d['tickets']['pages']) as $p) $trees[] = $p['tree'];
	foreach (array_merge($d['widgets'], $d['events']['widgets'], $d['tickets']['widgets']) as $w) $trees[] = $w['tree'];
	$json = json_encode($trees);
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_]+)\}\}/', $json . json_encode($d['events']) . json_encode($d['tickets']), $m);
	pg_assert_true(count($m[1]) > 10, 'links found');
	foreach (array_unique($m[1]) as $key) pg_assert_true(isset($known[$key]), "page link {{page:$key}} names a template page");
}

// Every id on a page is unique, and a link to an anchor of one of these
// pages (#speaker-elif, #session-d1-keynote, #track-product, #sponsors)
// finds it there.
function test_events_anchors_exist_and_are_unique()
{
	$d = _test_events_load();
	$ids = array();
	foreach ($d['pages'] as $p) {
		$nodes = array();
		_test_events_nodes($p['tree'], $nodes);
		$seen = array();
		foreach ($nodes as $n) {
			if (!isset($n['props']['id']) || $n['props']['id'] === '') continue;
			$id = $n['props']['id'];
			pg_assert_false(isset($seen[$id]), $p['key'] . ": id $id is unique");
			$seen[$id] = true;
		}
		$ids[$p['key']] = $seen;
	}
	$trees = $d['shared'];
	foreach ($d['pages'] as $p) $trees[] = $p['tree'];
	preg_match_all('/\{\{page:(home|programme|speakers|venue|about)\}\}#([a-z0-9-]+)/', json_encode($trees), $m, PREG_SET_ORDER);
	pg_assert_true(count($m) > 8, 'anchor links found');
	foreach ($m as $hit) pg_assert_true(isset($ids[$hit[1]][$hit[2]]), "#{$hit[2]} exists on {$hit[1]}");
}

// The sample never reads as a past edition: no year and no calendar date
// is written into a page, and every widget the pages place is one of the
// finished template's.
function test_events_no_fixed_dates()
{
	$d = _test_events_load();
	$trees = $d['shared'];
	foreach ($d['pages'] as $p) $trees[] = $p['tree'];
	$text = json_encode($trees, JSON_UNESCAPED_UNICODE);
	pg_assert_false((bool)preg_match('/\b20[2-3]\d\b/', $text), 'no year');
	pg_assert_false((bool)preg_match('/\b\d{4}-\d{2}-\d{2}\b/', $text), 'no ISO date');
}

function test_events_home_places_widgets()
{
	$d = _test_events_load();
	$home = $d['pages'][0];
	$nodes = array();
	_test_events_nodes($home['tree'], $nodes);
	$placed = array();
	foreach ($nodes as $n) if (isset($n['props']['templateWidget'])) $placed[] = $n['props']['templateWidget'];
	foreach (array('google_reviews', 'home_events', 'home_posts', 'newsletter_band') as $w) {
		pg_assert_true(in_array($w, $placed, true), "home places $w");
	}
	$g = $d['widgets']['google_reviews'];
	pg_assert_same('google_reviews', $g['config']['regionType']);
	pg_assert_same('home', $g['page']);
	$json = json_encode($g['tree']);
	foreach (array('has_reviews', '__review_author_url', '__review_author_name', '__review_url', '__place_maps_url', '__google_attribution') as $token) {
		pg_assert_true(strpos($json, '"' . $token . '"') !== false, "google_reviews binds $token");
	}
}

// A page or widget of the events part by its key.
function _test_events_part($kind, $key)
{
	$d = _test_events_load();
	if ($kind === 'widgets') return isset($d['events']['widgets'][$key]) ? $d['events']['widgets'][$key] : null;
	foreach ($d['events']['pages'] as $p) if ($p['key'] === $key) return $p;
	return null;
}

// The form fields of a tree: name => node.
function _test_events_fields($tree)
{
	$nodes = array();
	_test_events_nodes($tree, $nodes);
	$fields = array();
	foreach ($nodes as $n) {
		if (empty($n['props']['_attrs'])) continue;
		foreach ($n['props']['_attrs'] as $a) {
			if ($a['name'] === 'name' && in_array($n['props']['tag'], array('input', 'select', 'textarea'), true)) $fields[$a['value']] = $n;
		}
	}
	return $fields;
}

function test_events_pages_and_widgets_of_the_events_part()
{
	$d = _test_events_load();
	$keys = array();
	foreach ($d['events']['pages'] as $p) {
		pg_assert_same('root', $p['tree']['type'], $p['key'] . ': root tree');
		$keys[] = $p['key'];
	}
	pg_assert_same(array('events', 'event_view', 'calendar', 'calendar_event', 'event_new', 'registration', 'registration_view', 'my_registrations', 'privacy',
		'email_registration_new', 'email_registration_received', 'email_reply'), $keys);

	// Every widget a page of the part places is defined by the part (or
	// another step's: the newsletter band and the login region), and every
	// widget names a page of the template.
	$own = $d['events']['widgets'];
	$later = array('newsletter_band', 'login_region', 'cart_link');
	$known = array_flip(_test_events_page_keys());
	foreach ($d['events']['pages'] as $p) {
		$nodes = array();
		_test_events_nodes($p['tree'], $nodes);
		foreach ($nodes as $n) {
			if (!isset($n['props']['templateWidget'])) continue;
			$w = $n['props']['templateWidget'];
			pg_assert_true(isset($own[$w]) || in_array($w, $later, true), $p['key'] . ": places a known widget $w");
		}
		pg_assert_false(strpos(json_encode($p['tree']), 'comments_block') !== false, $p['key'] . ': no fixed comments block');
	}
	foreach ($own as $key => $w) {
		pg_assert_true(isset($known[$w['page']]), "widget $key: page {$w['page']}");
		pg_assert_true(isset($w['config']['regionType'], $w['tree']), "widget $key: config and tree");
	}
}

function test_events_samples_are_coming_and_listed_from_today()
{
	$d = _test_events_load();
	$today = pg_design_template_today();
	pg_assert_true(count($d['samples']) >= 4, 'sample events');
	foreach ($d['samples'] as $e) {
		pg_assert_true($e['event_date'] > $today, $e['title'] . ': after today');
		foreach (array('title', 'event_time', 'kind', 'location', 'summary', 'price', 'image') as $f) pg_assert_true($e[$f] !== '', $e['title'] . ": $f");
	}
	$new = _test_events_part('pages', 'event_new');
	pg_assert_same($d['samples'], $new['form']['sample_records']);
	pg_assert_same(1, $new['form']['collection']);
	pg_assert_same('private', $new['folder']);
	$fields = _test_events_fields(_test_events_part('widgets', 'event_form')['tree']);
	foreach (array_keys($d['samples'][0]) as $f) pg_assert_true(isset($fields[$f]), "events form has the field $f");
	foreach (array('home_events', 'events_list') as $key) {
		$c = _test_events_part('widgets', $key)['config'];
		pg_assert_same('{{tab:event_new}}', $c['custom_form_page_id'], "$key: the Events form");
		pg_assert_same('{{tab:event_view}}', $c['detail_page_id'], "$key: the event's page");
		pg_assert_same('event_date', $c['order_by_field'], "$key: by date");
		pg_assert_same('ASC', $c['order_by_direction'], "$key: nearest first");
		pg_assert_same(array(array('field' => 'event_date', 'operator' => 'is greater than or equal to', 'value' => '', 'dynamic_value' => 'current date')),
			$c['filters'], "$key: from today on");
	}
	// The register button of a card and of the event's page fills the form.
	$json = json_encode(_test_events_part('widgets', 'events_list')['tree']) . json_encode(_test_events_part('widgets', 'event_detail')['tree']);
	pg_assert_same(2, substr_count($json, '"params":[{"name":"event","token":"title"}]'), 'register links send the event');
}

function test_events_registration_form_keeps_the_request_flow()
{
	$page = _test_events_part('pages', 'registration');
	$form = $page['form'];
	pg_assert_same(1, $form['auto_registration']);
	pg_assert_same('{{tab:registration_view}}', $form['confirmation_page_id']);
	pg_assert_same('{{tab:email_registration_new}}', $form['notify_page_id']);
	pg_assert_same('{{tab:email_registration_received}}', $form['confirm_page_id']);
	pg_assert_same('{{site_email}}', $form['notify_email']);

	$tree = _test_events_part('widgets', 'registration_form')['tree'];
	$fields = _test_events_fields($tree);
	foreach (array('event', 'pass', 'first_name', 'last_name', 'email', 'phone', 'company', 'job_title', 'diet', 'needs', 'status', 'consent') as $f) {
		pg_assert_true(isset($fields[$f]), "registration form has $f");
	}
	pg_assert_same('event', $fields['event']['props']['_cf']['url_param']);
	pg_assert_same('pass', $fields['pass']['props']['_cf']['url_param']);
	pg_assert_true(!empty($fields['status']['props']['_cf']['office_use_only']), 'status is office use only');
	pg_assert_same('email_address', $fields['email']['props']['_cf']['contact_field']);
	pg_assert_contains('{{page:privacy}}', json_encode($tree), 'consent links the privacy page');
	pg_assert_contains('"section":"captcha"', json_encode($tree), 'CAPTCHA');

	// Every pass of the conference can be chosen, by its title.
	$d = _test_events_load();
	$options = json_encode($fields['pass']['children']);
	foreach ($d['passes'] as $p) pg_assert_contains(json_encode($p['title']), $options, 'pass ' . $p['sku'] . ' is a choice');
}

function test_events_registration_page_thread_and_emails()
{
	$view = _test_events_part('pages', 'registration_view');
	pg_assert_same('registration', $view['folder']);
	pg_assert_same('{{tab:email_reply}}', $view['comments']['email_page']);
	pg_assert_same('{{site_email}}', $view['comments']['notify_email']);
	pg_assert_true($view['comments']['label'] !== lang('Reply'), 'a noun as the comments label');

	$detail = _test_events_part('widgets', 'registration_detail');
	pg_assert_same('submitter_only', $detail['config']['access_control']);
	pg_assert_same('{{tab:registration}}', $detail['config']['custom_form_page_id']);

	$thread = _test_events_part('widgets', 'registration_messages');
	pg_assert_same('comments', $thread['config']['regionType']);
	pg_assert_same('registration_view', $thread['page']);
	$json = json_encode($thread['tree']);
	foreach (array('"comment_form"', '"comment_submit"', '"can_comment"', '"__comment_message_html"') as $token) pg_assert_contains($token, $json, "thread binds $token");
	pg_assert_false(strpos($json, '"comment_reply"') !== false, 'a two-sided thread has no Reply');

	// The reply e-mail: the comment card before the System region, its
	// button bound to the comment's own address.
	$reply = _test_events_part('pages', 'email_reply');
	$nodes = array();
	_test_events_nodes($reply['tree'], $nodes);
	$card = $system = -1;
	foreach ($nodes as $i => $n) {
		if (isset($n['props']['templateWidget']) && $n['props']['templateWidget'] === 'email_comment') $card = $i;
		if (isset($n['props']['regionType']) && $n['props']['regionType'] === 'system') $system = $i;
	}
	pg_assert_true($card >= 0 && $system > $card, 'comment card before the System region');
	pg_assert_contains('"__comment_url"', json_encode(_test_events_part('widgets', 'email_comment')['tree']), 'card links the comment');

	foreach (array('email_registration_admin', 'email_registration_client') as $key) {
		$w = _test_events_part('widgets', $key);
		pg_assert_same('{{tab:registration}}', $w['config']['custom_form_page_id'], "$key: the Registrations form");
		pg_assert_contains('{{page:registration_view}}?r=^^reference_code^^', json_encode($w['tree']), "$key: links the registration");
	}
	foreach (array('email_registration_new', 'email_registration_received', 'email_reply') as $key) {
		$p = _test_events_part('pages', $key);
		pg_assert_same('private', $p['folder'], "$key: private");
		pg_assert_same(true, $p['noindex'], "$key: noindex");
	}
}

// The "Most chosen" mark of the pass cards: one element of the card under
// the listing's featured flag, so the mark is on the featured product's card
// only, wherever it stands and whichever product is featured. It stands in
// the icon's line, so the lines of the other cards stay where they are.
function test_events_most_chosen_mark_follows_the_featured_pass()
{
	$d = _test_events_load();
	$featured = array();
	foreach ($d['tickets']['catalog']['groups']['tickets']['products'] as $p) {
		if (!empty($p['featured'])) $featured[] = $p['sku'];
	}
	pg_assert_same(array('EVENTS-PASS-FULL'), $featured, 'one pass is featured in the sample shop');

	$marks = array();
	$loop = null;
	$walk = function ($node, $parent) use (&$walk, &$marks, &$loop) {
		if (($node['type'] ?? '') === 'loop_area' && $loop === null) $loop = $node;
		if (($node['props']['text'] ?? '') === lang('Most chosen')) $marks[] = array($node, $parent);
		foreach ($node['children'] ?? array() as $child) $walk($child, $node);
	};
	$walk($d['tickets']['widgets']['ticket_passes']['tree'], array());
	pg_assert_same(1, count($marks), 'one mark in the card');
	if (!$marks) return;
	pg_assert_same('catalog_item_is_featured', $marks[0][0]['props']['_bindings']['eo_visible_if'] ?? '', 'shown by the flag');
	pg_assert_same(2, count($marks[0][1]['children']), 'the mark shares the icon\'s line');

	$cards = _pg_catalog_card_templates($loop['children']);
	$plain = array('is_bundle' => false, 'has_bundle_saving' => false);
	foreach (array('1' => true, '0' => false) as $value => $shown) {
		$html = _pg_catalog_card_for($cards, false, $plain, pg_catalog_row_flags(array('__featured' => (string)$value)));
		pg_assert_same($shown, strpos($html, lang('Most chosen')) !== false, "featured $value");
		pg_assert_contains('bi-ticket-perforated', $html, "featured $value: the icon stays");
	}

	// Every panel language has the words.
	foreach (array('tr', 'de', 'es', 'fr') as $code) {
		$words = json_decode((string)file_get_contents(PG_FUNCTIONS_DIR . "/includes/local/$code/m.json"), true);
		pg_assert_true(!empty($words['Most chosen'] ?? ''), "$code: Most chosen");
	}
}

function test_events_tickets_catalog_and_shop_pages()
{
	$d = _test_events_load();
	$t = $d['tickets'];

	// The catalog: one Tickets group under the site's top group, a product
	// for every pass by its SKU, none of them shipped, a price in every
	// currency.
	$group = $t['catalog']['groups']['tickets'];
	pg_assert_same('root', $group['parent']);
	$skus = array();
	foreach ($group['products'] as $p) {
		$skus[] = $p['sku'];
		pg_assert_same(false, $p['shippable'], $p['sku'] . ': not shipped');
		pg_assert_same(true, $p['gives_tickets'], $p['sku'] . ': gives tickets');
		foreach (array('USD', 'EUR', 'GBP', 'TRY') as $cur) pg_assert_true($p['price'][$cur] > 0, $p['sku'] . ": price in $cur");
	}
	$pass_skus = array();
	foreach ($d['passes'] as $p) $pass_skus[] = $p['sku'];
	pg_assert_same($pass_skus, $skus, 'a product for every pass');

	// A pass card shows its product's price: the same figure for the base
	// currency, in that currency (#4822: the card said $149, the shop
	// ₺5.999,00).
	$currency = defined('BASE_CURRENCY_CODE') ? strtoupper((string)BASE_CURRENCY_CODE) : 'USD';
	$symbol = defined('BASE_CURRENCY_SYMBOL') ? (string)BASE_CURRENCY_SYMBOL : '$';
	$i = 0;
	foreach ($d['passes'] as $key => $pass) {
		$prices = $group['products'][$i++]['price'];
		$amount = isset($prices[$currency]) ? $prices[$currency] : $prices['USD'];
		pg_assert_same(pg_money_text($amount, $symbol), $pass['price'], "pass $key: card price is the product's");
	}
	// The sample events' prices are free or in the same currency; the
	// conference's words name the passes, whose price is the shop's.
	$samples = $d['samples'];
	pg_assert_same(lang('With a conference pass'), array_pop($samples)['price'], 'the conference says no figure');
	foreach ($samples as $e) {
		pg_assert_true($e['price'] === lang('Free') || strpos($e['price'], html_entity_decode($symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== false, $e['title'] . ': price in the base currency');
	}

	// The tickets page is there without the shop; every other page and
	// widget of the shop needs it, and the tickets page places the listing.
	$keys = array();
	foreach ($t['pages'] as $p) {
		$keys[] = $p['key'];
		if ($p['key'] === 'tickets') {
			pg_assert_false(isset($p['requires']), 'tickets page without the shop');
			pg_assert_contains('"templateWidget":"ticket_passes"', json_encode($p['tree']), 'tickets page places the passes on sale');
			pg_assert_contains(json_encode('{{page:registration}}'), json_encode($p['tree']), 'the way to register stands without the shop');
		} else {
			pg_assert_same('ecommerce', $p['requires'], $p['key'] . ': needs the shop');
		}
	}
	pg_assert_same(array('tickets', 'product', 'cart', 'checkout', 'order', 'email_order'), $keys);
	foreach ($t['widgets'] as $key => $w) pg_assert_same('ecommerce', $w['requires'], "$key: needs the shop");

	$c = $t['widgets']['ticket_passes']['config'];
	pg_assert_same('catalog_listing', $c['regionType']);
	pg_assert_same('{{product_group:tickets}}', $c['product_group_id']);
	pg_assert_same('{{tab:product}}', $c['detail_page_id']);
	pg_assert_same('{{tab:cart}}', $c['add_to_cart_next_page_id']);
	$cards = json_encode($t['widgets']['ticket_passes']['tree']);
	pg_assert_contains('"catalog_add_to_cart"', $cards, 'Add to cart');
	// Each pass card registers with its pass filled in: the product's name,
	// encoded for an address.
	pg_assert_contains(json_encode('{{page:registration}}?pass=^^__short_description^^%%url%%'), $cards, 'register with the pass of the card');
	foreach (array('__short_description', '__description', '__price_formatted', '__reference_label', '__reference_price') as $token) pg_assert_contains('"' . $token . '"', $cards, "a pass card reads $token from its product");

	// The settings keys the renderers read.
	$cart = $t['widgets']['cart']['config'];
	pg_assert_same('{{tab:checkout}}', $cart['next_page_id_with_shipping']);
	pg_assert_same('{{tab:checkout}}', $cart['next_page_id_without_shipping']);
	// The ticket product's breadcrumb starts at the tickets page by its
	// name, not at "Main Catalog".
	$detail = $t['widgets']['product_detail']['config'];
	pg_assert_same('{{tab:tickets}}', $detail['catalog_listing_page_id']);
	pg_assert_same(lang('Tickets'), $detail['catalog_root_label']);
	$checkout = $t['widgets']['checkout']['config'];
	pg_assert_same('{{tab:order}}', $checkout['next_page_id']);
	pg_assert_same('{{tab:email_order}}', $checkout['order_receipt_email_page_id']);
	$receipt = json_encode($t['widgets']['email_order']['tree']);
	foreach (array('__order_no', '__item_short_description', '__order_total', '{{page:registration}}') as $token) pg_assert_contains($token, $receipt, "receipt has $token");

	// The account bar places the cart link; on a site without the shop
	// the link is left out with its widget.
	pg_assert_contains('"templateWidget":"cart_link"', json_encode($d['shared'][0]), 'account bar places the cart link');
}

// The Turkish words of the template: a pass is a ticket ("bilet", never
// "geçiş"), a track is an "oturum dizisi" (never "kol"), the help center
// sends a visitor to the event registration page, not to Sign Up, and the
// form page and a registration's own page do not share one title.
function test_events_turkish_words_name_one_thing_one_way()
{
	$map = pg_test_language_map('tr');
	$keys = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-events{,/*}.php', GLOB_BRACE) as $file) {
		preg_match_all("/lang\\('((?:[^'\\\\]|\\\\.)*)'\\)/", file_get_contents($file), $m);
		foreach ($m[1] as $k) $keys[stripslashes($k)] = true;
	}
	pg_assert_true(count($keys) > 100, 'template keys found');
	foreach (array_keys($keys) as $k) {
		// A passkey is a "geçiş anahtarı", no pass to an event.
		if (!isset($map[$k]) || strpos($k, 'passkeys') !== false) continue;
		pg_assert_true(!preg_match('/geçiş|\\bkol(u|un|unun|unda|lar)?\\b/u', $map[$k]), "one word for passes and tracks: $k");
	}
	$faq = 'Open Register, choose the event and your pass, fill in your details and send the form. Free events and invoiced passes need nothing more; a paid pass can also be bought on the tickets page.';
	pg_assert_true(strpos($map[$faq], 'Kayıt Ol') === false, 'the help center names the registration page, not Sign Up');

	$register = _test_events_part('pages', 'registration');
	$view = _test_events_part('pages', 'registration_view');
	pg_assert_true($map[$register['title']] !== $map[$view['title']], 'the form page and a registration page have their own titles');

	$d = _test_events_load();
	$speakers = null;
	foreach ($d['pages'] as $p) if ($p['key'] === 'speakers') $speakers = $p;
	pg_assert_true((bool)preg_match('/^[a-z0-9-]+$/', $map[$speakers['name']]), 'the speakers page address is plain ASCII');
	pg_assert_true($map[$speakers['name']] !== $map['speakers'], 'the speakers page address is not the figure label');
	pg_assert_same('Haberler', $map['News'], 'the news page and menu item are plural');
}

// On every page of the template a heading is at most one level below the
// heading before it (the designer audit's heading order check): the
// programme's day theme is the h2 between the page's h1 and the sessions'
// h3.
function test_events_headings_never_skip_a_level()
{
	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-events.php');
	$checked = 0;
	foreach ($tpl['pages'] as $page) {
		if (!isset($page['tree']) || !is_array($page['tree'])) continue;
		$nodes = array();
		_test_events_nodes($page['tree'], $nodes);
		$prev = 0;
		foreach ($nodes as $n) {
			if (!isset($n['props']['contentType']) || $n['props']['contentType'] !== 'heading') continue;
			if (!preg_match('/^h([1-6])$/', (string)$n['props']['tag'], $m)) continue;
			$level = (int)$m[1];
			pg_assert_true($prev === 0 || $level <= $prev + 1, $page['key'] . ': h' . $level . ' after h' . $prev);
			$prev = $level;
			$checked++;
		}
	}
	pg_assert_true($checked > 50, 'headings found');
}

// The events page, menu, footer, form and help topic of the Events and
// Bookshop templates use the "Events" key, which reads "Etkinlikler" as the
// rest of those sites do; the API and firewall screens use their own keys so
// they keep the technical "Olaylar".
function test_events_key_reads_as_site_events_in_turkish()
{
	$map = pg_test_language_map('tr');
	pg_assert_same('Etkinlikler', $map['Events'], 'Events is the site word');
	pg_assert_same('Webhook olayları', $map['Webhook events'], 'API events keep their word');
	pg_assert_same('Kayıtlı olaylar', $map['Logged events'], 'firewall events keep their word');
	foreach (array('api_settings.php', 'includes/api/console_view.php', 'view_waf_log.php') as $file) {
		pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), "lang('Events')") === false, "$file uses its own key");
	}
}

// The events calendar (2.1.0): a public page with the month of every
// calendar of the site, its events opening on the calendar's event page;
// both fade in on view, the Events page and the footer link the calendar,
// and the calendar links back to the coming events.
function test_events_calendar_page_and_event_page()
{
	$d = _test_events_load();
	$pages = array();
	foreach ($d['events']['pages'] as $p) $pages[$p['key']] = $p;
	foreach (array('calendar', 'calendar_event') as $key) {
		pg_assert_true(isset($pages[$key]), "$key page");
		pg_assert_same('public', $pages[$key]['folder'], "$key: public");
		pg_assert_contains('"_fx":{"effect":"fade","trigger":"view"}', json_encode($pages[$key]['tree']), "$key: fades in on view");
	}
	pg_assert_same(false, $pages['calendar_event']['sitemap'], 'the event page stays out of the sitemap');

	$w = $d['events']['widgets'];
	pg_assert_same('calendar_view', $w['calendar']['config']['regionType']);
	pg_assert_same(array(), $w['calendar']['config']['calendar_ids'], 'every calendar of the site');
	pg_assert_same('monthly', $w['calendar']['config']['default_view']);
	pg_assert_same('{{tab:calendar_event}}', $w['calendar']['config']['event_page_id'], 'events open on the event page');
	pg_assert_same('calendar_event_view', $w['calendar_event']['config']['regionType']);
	pg_assert_same('starter', $w['calendar']['tree']);
	pg_assert_same('starter', $w['calendar_event']['tree']);
	pg_assert_contains('"templateWidget":"calendar"', json_encode($pages['calendar']['tree']), 'the calendar page places the calendar');
	pg_assert_contains('"templateWidget":"calendar_event"', json_encode($pages['calendar_event']['tree']), 'the event page places the event');

	pg_assert_contains('{{page:calendar}}', json_encode($pages['events']['tree']), 'Events links the calendar');
	pg_assert_contains('{{page:events}}', json_encode($pages['calendar']['tree']), 'the calendar links the coming events');
	pg_assert_contains('{{page:calendar}}', json_encode($d['shared'][2]), 'the footer links the calendar');
}
