<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the capabilities of a "Describe it" plan
 * (includes/fn/site_capability.php): every capability's pages are pages of
 * its template, a plan page or the model asks for one, the kit parts they
 * need, what cannot be made, a forum brief and a shop brief mapped to their
 * rows, and the plan screen's twin of the rows (assets/js/designer_describe.js)
 * run in Node.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');

function _site_cap_page($name, $address)
{
	return array('name' => $name, 'address' => $address, 'purpose' => '', 'sections' => array('x'), 'menu' => 'main');
}

// The templates of the asked capabilities, as the installer reads them.
function _site_cap_templates($keys)
{
	$items = pg_site_capability_items();
	$out = array();
	foreach ($keys as $key) {
		$out[$items[$key]['template']] = _tpl_threads_tpl($items[$key]['template']);
	}
	return $out;
}

// The rows of a brief's pages as the request makes them, with the kit by
// rule and the capabilities' needs, the model's answer stood in by $named.
function _site_cap_plan($brief, $pages, $named, $shop_on)
{
	$caps = pg_site_capability_asked($pages, $named);
	$more = pg_site_capability_needs($caps, $shop_on);
	$parts = pg_site_kit_resolve_parts(array_merge(pg_site_plan_kit_parts($brief, $pages, $shop_on), $more));
	$kit = pg_site_plan_kit_rows(pg_site_kit_template(_tpl_threads_tpl(pg_site_kit_source_id()), $parts), $pages);
	$taken = array();
	foreach ($kit['rows'] as $r) {
		$taken[$r['address']] = true;
	}
	$rows = pg_site_capability_rows($caps, _site_cap_templates($caps), $pages, $taken);

	return array('caps' => $caps, 'parts' => $parts, 'kit' => $kit, 'rows' => $rows);
}

function _site_cap_row($rows, $key)
{
	foreach ($rows['rows'] as $r) {
		if ($r['key'] === $key) {
			return $r;
		}
	}
	return null;
}

// Every capability's pages are pages of its template, none a kit page and
// none in two capabilities; each needs only kit parts.
function test_site_capability_pages_from_templates()
{
	$kit_keys = pg_site_kit_page_keys(array_keys(pg_site_kit_parts()));
	$seen = array();
	$names = pg_site_capability_names();
	$lines = pg_site_capability_lines();
	foreach (pg_site_capability_items() as $cap => $item) {
		pg_assert_true(isset($names[$cap]) && isset($lines[$cap]), $cap . ' has a name and a line');
		$tpl = _tpl_threads_tpl($item['template']);
		pg_assert_true(is_array($tpl) && !empty($tpl['pages']), $item['template'] . ' is there');
		$keys = array_column($tpl['pages'], 'key');
		foreach ($item['pages'] as $key) {
			pg_assert_true(in_array($key, $keys, true), $cap . ': ' . $key . ' is a page of ' . $item['template']);
			pg_assert_false(in_array($key, $kit_keys, true), $cap . ': ' . $key . ' is no kit page');
			pg_assert_false(isset($seen[$key]), $key . ' in one capability');
			$seen[$key] = true;
		}
		pg_assert_same($item['needs'], pg_site_kit_resolve_parts($item['needs']), $cap . ' needs kit parts, resolved');
	}
}

// A plan page asks by a word of its name or address, or the brief's chip.
function test_site_capability_role()
{
	pg_assert_same('forum', pg_site_capability_role('Forum', 'forum'));
	pg_assert_same('booking', pg_site_capability_role('Randevu al', 'randevu-al'));
	pg_assert_same('events', pg_site_capability_role('Etkinlikler', 'etkinlikler'));
	pg_assert_same('jobs', pg_site_capability_role('Kariyer', 'kariyer'));
	pg_assert_same('courses', pg_site_capability_role('Kurslarımız', 'kurslar'));
	pg_assert_same('', pg_site_capability_role('About us', 'about-us'));
	pg_assert_same('', pg_site_capability_role('Facebook', 'facebook'), 'a word, not a part of one');
}

// The model's keys count only from the list; the order is the list's.
function test_site_capability_asked()
{
	$pages = array(_site_cap_page('Home', 'home'), _site_cap_page('Events', 'events'));
	pg_assert_same(array('events'), pg_site_capability_asked($pages, null));
	pg_assert_same(array('forum', 'events'), pg_site_capability_asked($pages, array('events', ' Forum ', 'chat', 5)));
	pg_assert_same(array(), pg_site_capability_asked(array(_site_cap_page('Home', 'home')), array()));
}

// Kit parts the capabilities need; the shop for events while it is on.
function test_site_capability_needs()
{
	pg_assert_same(array('account', 'staff', 'comment'), pg_site_capability_needs(array('forum', 'courses'), false));
	pg_assert_same(array('account', 'staff', 'shop'), pg_site_capability_needs(array('events'), true));
	pg_assert_same(array('account'), pg_site_capability_needs(array('booking'), true));
	pg_assert_same(array(), pg_site_capability_needs(array('nope'), true));
}

// What cannot be made: the model's phrases plain, each once, at most three;
// tickets while the shop is off.
function test_site_capability_cannot()
{
	pg_assert_same(array('a live chat', 'a members\' marketplace'), pg_site_capability_cannot(array('a live chat', '<b>a members\' marketplace</b>', 'A Live Chat', 7), array(), true));
	pg_assert_same(3, count(pg_site_capability_cannot(array('a', 'b', 'c', 'd'), array(), true)));
	pg_assert_same(array(), pg_site_capability_cannot(null, array('events'), true));
	pg_assert_same(1, count(pg_site_capability_cannot(null, array('events'), false)), 'tickets need the shop');
	pg_assert_same('members', pg_site_capability_access('membership'));
	pg_assert_same('staff', pg_site_capability_access('private'));
}

// A forum brief: the forum's rows, who may open each, the forms, the plan's
// Forum page standing for the forum list; the staff part comes with it.
function test_site_capability_forum_brief()
{
	$brief = array('kind' => 'association', 'pages' => array('Home', 'Forum', 'Contact us'));
	$pages = array(_site_cap_page('Home', 'home'), _site_cap_page('Forum', 'forum'), _site_cap_page('Contact us', 'contact-us'));
	$plan = _site_cap_plan($brief, $pages, array(), false);

	pg_assert_same(array('forum'), $plan['caps']);
	pg_assert_same(array('account', 'inbox', 'staff', 'comment', 'search', 'error'), $plan['parts'], 'the moderators need the staff area, the topics their e-mail');
	pg_assert_same(array('forum'), array_column($plan['rows']['caps'], 'key'));
	pg_assert_same(array('forum' => 'forum'), $plan['rows']['stands'], 'the plan\'s Forum page is the forum list');
	pg_assert_same(pg_site_capability_items()['forum']['pages'], array_column($plan['rows']['rows'], 'key'));

	$topic = _site_cap_row($plan['rows'], 'topic');
	pg_assert_same('everyone', $topic['who'], 'topics are public');
	$new = _site_cap_row($plan['rows'], 'new_topic');
	pg_assert_same('members', $new['who'], 'members post');
	pg_assert_true($new['form'], 'the entry form');
	pg_assert_same('staff', _site_cap_row($plan['rows'], 'staff_reports')['who'], 'the moderators\' desk');
	pg_assert_same('members', _site_cap_row($plan['rows'], 'my_topics')['who']);
	pg_assert_same(array('new_topic', 'report'), $plan['rows']['caps'][0]['forms']);
	pg_assert_same(array('public', 'registration', 'private'), $plan['rows']['caps'][0]['folders']);

	$all = array_merge(array_column($pages, 'address'), array_column($plan['kit']['rows'], 'address'), array_column($plan['rows']['rows'], 'address'));
	pg_assert_same(count($all), count(array_unique($all)), 'every address once');
	pg_assert_same('forum-2', _site_cap_row($plan['rows'], 'forum')['address'], 'after the plan\'s');
}

// A shop brief: the kit's shop and no capability rows; what the model said
// it cannot make is kept.
function test_site_capability_shop_brief()
{
	$brief = array('kind' => 'shop', 'pages' => array('Home', 'Products', 'Contact us'));
	$pages = array(_site_cap_page('Home', 'home'), _site_cap_page('Products', 'products'), _site_cap_page('Contact us', 'contact-us'));
	$plan = _site_cap_plan($brief, $pages, array(), true);

	pg_assert_same(array(), $plan['caps']);
	pg_assert_true(in_array('shop', $plan['parts'], true), 'the kit sells');
	pg_assert_same(array(), $plan['rows']['rows']);
	pg_assert_same(array('Gift wrapping by appointment'), pg_site_capability_cannot(array('Gift wrapping by appointment'), $plan['caps'], true));
}

// A missing template leaves its capability out and names it.
function test_site_capability_missing_template()
{
	$rows = pg_site_capability_rows(array('jobs'), array(), array(), array());
	pg_assert_same(array(), $rows['rows']);
	pg_assert_same(array('jobs'), $rows['missing']);
}

// The request asks the model with the list and carries the rows.
function test_site_capability_in_request()
{
	$messages = pg_site_plan_messages(array('name' => 'X', 'what' => 'y', 'kind' => 'other', 'customers' => '', 'tone' => 'plain', 'pages' => array('Home'), 'colour' => ''), 'English');
	pg_assert_contains('forum (members start topics', $messages[0]['content']);
	pg_assert_contains('"capabilities": [], "cannot": []', $messages[0]['content']);
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
	pg_assert_contains("\$made = pg_site_capability(\$caps,", $source);
	pg_assert_contains("'capabilities' => \$made,", $source, 'the answer carries them, and the tab\'s run is made of the same');
}

// The screen's twin: rows after the plan's and the kit's addresses, the
// stood-for row held back, an empty name marked, the run's hand-over.
function test_site_capability_screen_twin()
{
	$limits = pg_site_plan_limits();
	$L = array('pages' => PG_SITE_PLAN_PAGES, 'name' => $limits['name'], 'address' => $limits['address'], 'guess' => PG_SITE_PLAN_GUESS);
	$kit = array('parts' => array('account'), 'rows' => array(array('key' => 'login', 'part' => 'account', 'name' => 'Log In', 'address' => 'login', 'who' => 'everyone')), 'stands' => array());
	$caps = array(
		'caps'   => array(array('key' => 'forum', 'name' => 'Forum', 'folders' => array('public'), 'forms' => array('new_topic'))),
		'rows'   => array(
			array('key' => 'forum', 'cap' => 'forum', 'name' => 'Forum', 'address' => 'forum-2', 'who' => 'everyone', 'form' => false),
			array('key' => 'new_topic', 'cap' => 'forum', 'name' => 'Start a topic', 'address' => 'start-a-topic', 'who' => 'members', 'form' => true),
			array('key' => 'my_topics', 'cap' => 'forum', 'name' => 'Login', 'address' => 'login', 'who' => 'members', 'form' => false),
		),
		'stands' => array('forum' => 'forum'),
		'cannot' => array('a live chat', ''),
	);
	$pages = array(array('name' => 'Home', 'address' => 'home', 'sections' => array('x'), 'auto' => false), array('name' => 'Forum', 'address' => 'forum', 'sections' => array('x'), 'auto' => false));
	$body = 'var L = ' . json_encode($L) . '; var kit = ' . json_encode($kit) . '; var pages = ' . json_encode($pages) . '; var c = d.capsOf(' . json_encode($caps) . ");\n"
		. "d.standsOn(pages, c);\n"
		. "var a = d.checkCaps(pages, kit, c, L);\n"
		. "c.rows[1].name = ''; c.rows[1].auto = true;\n"
		. "var b = d.checkCaps([pages[0]], kit, c, L);\n"
		. "console.log(JSON.stringify({stood: pages[1].kit, a: a, b: b, run: d.capsPlan(c, a), empty: d.capsOf({rows: [], cannot: []}), none: d.capsOf(null)}));";
	$r = _site_cap_node($body);
	if ($r === null) {
		return;
	}
	pg_assert_same('forum', $r['stood']);
	pg_assert_same(array('new_topic start-a-topic', 'my_topics login-2'), array_map(function ($x) { return $x['key'] . ' ' . $x['address']; }, $r['a']['rows']), 'after the kit\'s');
	pg_assert_true($r['a']['rows'][0]['form']);
	pg_assert_same(array('forum' => 1), $r['a']['stands']);
	pg_assert_same(array('rows' => array('new_topic' => 'name')), $r['b']['codes']);
	pg_assert_same('forum', $r['b']['rows'][0]['key'], 'back with the Forum page gone');
	pg_assert_same(array('forum'), $r['run']['keys']);
	pg_assert_same(array('a live chat'), $r['run']['cannot']);
	pg_assert_same(array('key' => 'new_topic', 'cap' => 'forum', 'name' => 'Start a topic', 'address' => 'start-a-topic'), $r['run']['pages'][0]);
	pg_assert_same(null, $r['empty']);
	pg_assert_same(null, $r['none']);
}

// Node with the part's pure parts as `d`; null without Node.
function _site_cap_node($body)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/designer_describe.js');
	$file = tempnam(sys_get_temp_dir(), 'pgcap') . '.js';
	file_put_contents($file, "var window = {};\n" . $js . "\nvar d = window.sdStartParts.describe;\n" . $body . "\n");
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $lines));

	return json_decode(implode("\n", $lines), true);
}

// The page keys a capability's links and settings name, that it does not make.
function _site_cap_loose_links($made, $has)
{
	preg_match_all('/\{\{(?:page|tab):([a-z0-9_-]+)\}\}/', (string) json_encode(array($made['pages'])), $m);
	return array_values(array_diff(array_unique($m[1]), array_column($made['pages'], 'key'), $has, array('email_reply')));
}

// Every capability is cut from its template: its pages, widgets that exist
// for every place, no link out of the site, no sample record, in the
// site's own folders.
function test_site_capability_template_cut()
{
	$has = pg_site_kit_page_keys(array('account', 'staff', 'comment'));
	foreach (pg_site_capability_items() as $cap => $item) {
		$made = pg_site_capability_template($cap, _tpl_threads_tpl($item['template']), true, $has);
		pg_assert_same(array(), array_values(array_diff($item['pages'], array_column($made['pages'], 'key'))), $cap . ' makes its pages');
		pg_assert_same(array(), _site_cap_loose_links($made, $has), $cap . ' links to no page the site lacks');
		pg_assert_same('site', $made['folders']['root']['name'], $cap . ' in the kit\'s folder');
		pg_assert_same($item['template'], $made['id'], $cap . ' by its template');
		$placed = array();
		foreach ($made['pages'] as $p) {
			_pg_site_kit_widget_refs($p['tree'], $placed);
			pg_assert_false(isset($p['form']['sample_records']), $cap . ' starts empty');
			pg_assert_true(isset($made['folders'][$p['folder']]), $cap . ' has the folder of ' . $p['key']);
		}
		pg_assert_same(array(), array_values(array_diff($placed, array_keys($made['widgets']))), $cap . ' carries every widget it places');
		pg_assert_true(in_array('forms', $made['features'], true), $cap . ' needs forms');
	}
}

// A blog post and a forum topic are open to everybody and send one e-mail
// page, the kit's: a site with either gets it, a site with both gets it once.
function test_site_capability_comment_email_once()
{
	$hello = _tpl_threads_tpl('hello-pinegrap');
	$forum = _tpl_threads_tpl('pinegrap-forum');
	foreach (array('forum' => array(false, true), 'blog' => array(true, false), 'both' => array(true, true), 'neither' => array(false, false)) as $site => $has) {
		$parts = array_merge(array('account'), $has[0] ? array('blog') : array(), $has[1] ? pg_site_capability_needs(array('forum'), false) : array());
		$kit = pg_site_kit_template($hello, $parts);
		$made = array(array_column($kit['pages'], 'key'), array());
		$pages = $kit['pages'];
		if ($has[1]) {
			$cap = pg_site_capability_template('forum', $forum, false, $made[0]);
			$made[1] = array_column($cap['pages'], 'key');
			$pages = array_merge($pages, $cap['pages']);
		}
		$count = array_count_values(array_merge($made[0], $made[1]));
		pg_assert_same(($has[0] || $has[1]) ? 1 : 0, isset($count['email_comment']) ? $count['email_comment'] : 0, $site . ': the comment e-mail page');

		$named = array();
		foreach ($pages as $p) {
			if (in_array($p['key'], array('topic', 'blog_post'), true)) {
				$named[$p['key']] = $p['comments']['email_page'];
			}
		}
		ksort($named);
		$want = array_fill_keys(array_merge($has[0] ? array('blog_post') : array(), $has[1] ? array('topic') : array()), '{{tab:email_comment}}');
		pg_assert_same($want, $named, $site . ': its open pages name it');
	}
}

function test_site_capability_template_shop_off()
{
	$tpl = _tpl_threads_tpl('pinegrap-events');
	$on = pg_site_capability_template('events', $tpl, true);
	$off = pg_site_capability_template('events', $tpl, false);
	pg_assert_true(in_array('tickets', array_column($on['pages'], 'key'), true), 'tickets with the shop on');
	pg_assert_same(array('tickets'), array_keys($on['catalog']['groups']), 'with the group they are in');
	pg_assert_false(in_array('tickets', array_column($off['pages'], 'key'), true), 'none with it off');
	pg_assert_false(isset($off['catalog']), 'and no product');
	pg_assert_same(array('forms', 'calendars'), $off['features'], 'the shop is not switched on');
	pg_assert_same(null, pg_site_capability_template('blog', $tpl, true), 'an unknown capability');
}

// A switch comes with the block that needs it: the salon's and the events
// template's map and the newsletter's notifications stand on pages the
// capabilities leave behind.
function test_site_capability_switches_have_their_block()
{
	foreach (pg_site_capability_items() as $cap => $item) {
		$tpl = _tpl_threads_tpl($item['template']);
		$out = pg_site_capability_template($cap, $tpl, true, array('home'));
		$json = json_encode(array($out['pages'], $out['widgets']));
		foreach (array('maps' => '"data-pg-map"', 'site_push' => '"data-pg-push"', 'ads' => '"ad_region"') as $name => $mark) {
			$wanted = isset($tpl['features']) && in_array($name, $tpl['features'], true) && strpos($json, $mark) !== false;
			pg_assert_same($wanted, in_array($name, $out['features'], true), "$cap: $name only with its block");
		}
	}
	// A page of the capability that has the block brings its switch.
	$tpl = _tpl_threads_tpl('pinegrap-events');
	foreach ($tpl['pages'] as $i => $p) {
		if ($p['key'] !== 'events') continue;
		$map = array('type' => 'semantic', 'props' => array('tag' => 'div', 'text' => 'Map', '_attrs' => array(array('name' => 'data-pg-map', 'value' => ''))), 'children' => array());
		foreach ($p['tree']['children'] as $n => $child) {
			if (isset($child['props']['tag']) && $child['props']['tag'] === 'main') $tpl['pages'][$i]['tree']['children'][$n]['children'][] = $map;
		}
	}
	$out = pg_site_capability_template('events', $tpl, false);
	pg_assert_same(array('forms', 'calendars', 'maps'), $out['features'], 'the map with its page, still no notifications');

	// A site that adds only a forum gets neither the notifications of the
	// template's newsletter page nor an ad zone of its home page; a page of
	// the capability that places the ad widget brings the ads.
	$tpl = _tpl_threads_tpl('pinegrap-forum');
	pg_assert_true(in_array('site_push', $tpl['features'], true), 'the template asks for notifications');
	$tpl['features'][] = 'ads';
	$zone = array('config' => array('regionType' => 'ad_region', 'ad_region_name' => 'forum_home'), 'tree' => 'starter', 'slug' => 'ads');
	$tpl['widgets']['ad_zone'] = array('page' => 'home') + $zone;
	$out = pg_site_capability_template('forum', $tpl, false, array('home'));
	pg_assert_same(array('forms'), $out['features'], 'a forum alone switches on its forms only');
	$tpl['widgets']['ad_zone'] = array('page' => 'forum') + $zone;
	$out = pg_site_capability_template('forum', $tpl, false, array('home'));
	pg_assert_same(array('forms', 'ads'), $out['features'], 'the ads with the page that places them');
}

// The courses capability makes neither the courses' own pages nor their
// products: no card of the shop comes without the group it lists.
function test_site_capability_courses_without_shop_cards()
{
	$out = pg_site_capability_template('courses', _tpl_threads_tpl('pinegrap-courses'), true, array('home'));
	pg_assert_same(array(array(), array('enrolment_fee')), array($out['catalog']['groups'], array_keys($out['catalog']['fees'])), 'no product but the enrolment form\'s fee');
	pg_assert_false(strpos(json_encode(array($out['pages'], $out['widgets'])), 'course_card_') !== false, 'and no card of one');
	pg_assert_true(in_array('courses', array_column($out['pages'], 'key'), true), 'the courses page comes');
}

function test_site_capability_band_room()
{
	$band = function ($class) {
		return _pg_site_capability_band(array('type' => 'semantic', 'props' => array('tag' => 'section', 'cssClass' => $class)))['props']['cssClass'];
	};
	pg_assert_same('pf-band pb-4 pt-5', $band('pf-band pb-4'), 'room where the theme gives none');
	pg_assert_same('py-4 py-lg-5 border-bottom', $band('py-4 py-lg-5 border-bottom'), 'its own room stays');
}

function test_site_capability_setup_joins_the_kit()
{
	$setup = pg_site_capability_setup(array('name' => 'x', 'features' => array('forms'), 'pages' => array()),
		array('account', 'capability:booking', 'capability:events', 'capability:none'), false, '_tpl_threads_tpl');
	pg_assert_same(array('forms', 'calendars'), $setup['features'], 'each switch once, and no map: neither has a page with one');
	pg_assert_true(!empty($setup['booking']['services']), 'the booking page has services to book');
}

// A plan's capability named by its rows; the plan's Forum page stands for
// the forum list, which becomes one shared component for that page.
function test_site_capability_for_plan()
{
	$has = pg_site_kit_page_keys(array('account', 'staff', 'comment'));
	$tpl = pg_site_capability_template('forum', _tpl_threads_tpl('pinegrap-forum'), false, $has);
	$caps = array('keys' => array('forum'), 'stands' => array('forum' => 1),
		'pages' => array(array('key' => 'new_topic', 'cap' => 'forum', 'name' => 'Konu aç', 'address' => 'konu-ac')));
	$pages = array(array('name' => 'Home', 'address' => 'home', 'tab' => 'new1'), array('name' => 'Forum', 'address' => 'forum', 'tab' => 'new2'));
	$out = pg_site_kit_for_plan($tpl, $caps, $pages);

	$by = array();
	foreach ($out['pages'] as $p) $by[$p['key']] = $p;
	pg_assert_false(isset($by['forum']), 'the plan page is the forum list');
	pg_assert_same(array('konu-ac', 'Konu aç'), array($by['new_topic']['name'], $by['new_topic']['title']), 'named as the plan screen holds it');
	pg_assert_same('registration', $by['new_topic']['folder'], 'members only');
	pg_assert_same(array('forum' => 'forum'), $out['page_links']);
	pg_assert_same(array('forum' => 'new2'), $out['tab_links'], 'settings naming the list name the plan page\'s tab');

	$list = $out['shared']['stood_forum'];
	pg_assert_same('forum', $list['stood']);
	$refs = array();
	_pg_site_kit_widget_refs($list['tree'], $refs);
	pg_assert_same(array('forum_count', 'forum_pinned', 'forum_topics'), $refs, 'its lists');
	foreach ($refs as $ref) {
		pg_assert_true(isset($out['widgets'][$ref]), $ref . ' is made');
	}
	$json = (string) json_encode($list['tree']);
	pg_assert_true(strpos($json, '{{page:new_topic}}') !== false, 'with the button that starts a topic');
	pg_assert_true(strpos($json, '"h1"') === false, 'the plan page has its own title');
	foreach ($list['tree']['children'] as $band) {
		pg_assert_same('section', $band['props']['tag'], 'no second page header');
	}
}

// Each capability's list stands on a plan page; the courses list is the
// plan page's own cards. The run's own table of first pages agrees.
function test_site_capability_lists_and_the_runs_table()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_siterun.js');
	foreach (pg_site_capability_items() as $cap => $item) {
		$tpl = pg_site_capability_template($cap, _tpl_threads_tpl($item['template']), true, array('home'));
		$first = null;
		foreach ($tpl['pages'] as $p) {
			if ($p['key'] === $item['pages'][0]) $first = $p;
		}
		pg_assert_same('public', $tpl['folders'][$first['folder']]['access'], $cap . '\'s first page is public, as a plan page is');
		pg_assert_same($cap === 'courses', pg_site_kit_list($first) === array(), $cap . ' has a list');
		pg_assert_same(1, preg_match("/ " . $cap . ": \\{ first: '([a-z_]+)', entry: '([a-z_]*)'(, own: true)? \\}/", $js, $m), $cap . ' is in the run');
		pg_assert_same($item['pages'][0], $m[1], $cap . '\'s first page');
		pg_assert_same($cap === 'courses', isset($m[3]), $cap . ' own');
		pg_assert_true($m[2] === '' || in_array($m[2], $item['pages'], true), $cap . '\'s form is one of its pages');
	}
}

// Tickets are no row while the shop is off: the run would not make them.
function test_site_capability_rows_shop_off()
{
	$templates = _site_cap_templates(array('events'));
	$on = pg_site_capability_rows(array('events'), $templates, array());
	$off = pg_site_capability_rows(array('events'), $templates, array(), array(), null, false);
	pg_assert_true(_site_cap_row($on, 'tickets') !== null);
	pg_assert_same(null, _site_cap_row($off, 'tickets'));
	pg_assert_same(count($on['rows']) - 1, count($off['rows']));
}

// One builder and one set-up path: the kit's action joins the
// capabilities, and Publish reads their marker parts.
function test_site_capability_run_wiring()
{
	$kit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_kit.php');
	pg_assert_true(strpos($kit, "pg_site_capability_join(\$tp, \$plan_kit['capabilities'], \$plan_pages") !== false, 'the kit\'s answer carries them');
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/site_capability.php');
	$join = substr($src, (int) strpos($src, 'function pg_site_capability_join('));
	pg_assert_true(strpos($join, 'pg_site_capability_template($cap') !== false && strpos($join, 'pg_design_template_prepare_from(') !== false, 'with the builder the Assistant uses');
	$designer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_true(strpos($designer, "if (!empty(\$sdef['stood'])) \$collect_shared(") !== false, 'the stood list is made though no page of the template places it');
}

// Booking's sample services name no trade: a clinic or a garage gets none
// of the salon's, and Publish takes them as a template's own.
function test_site_capability_booking_services_name_no_trade()
{
	$salon = _tpl_threads_tpl('pinegrap-salon');
	$made = pg_site_capability_template('booking', $salon, true);
	$names = array_column($made['booking']['services'], 'name');
	pg_assert_same(array('Short appointment', 'Standard appointment', 'Long appointment'), $names);
	pg_assert_same(array(), array_values(array_intersect($names, array_column($salon['booking']['services'], 'name'))), 'none of the salon\'s');
	pg_assert_same(array(), pg_design_template_booking_problems($made), 'the shape Publish reads');
	$setup = pg_site_capability_setup(array('name' => 'x', 'features' => array(), 'pages' => array()), array('capability:booking'), false, '_tpl_threads_tpl');
	pg_assert_same($made['booking'], $setup['booking'], 'the Publish sheet lists the same');
}

// Every text and field name of a cut capability: page and widget strings
// but classes, styles and node types.
function _site_cap_strings($value, $name = '')
{
	if (is_string($value)) {
		return in_array($name, array('cssClass', 'type', 'tag', 'html', '_fx'), true) ? array() : array($value);
	}
	$out = array();
	foreach (is_array($value) ? $value : array() as $k => $v) {
		$out = array_merge($out, _site_cap_strings($v, is_string($k) ? $k : $name));
	}
	return $out;
}

// The booking pages, their form and their e-mails speak for every trade:
// no word of the salon they are cut from is left in them.
function test_site_capability_booking_words_name_no_trade()
{
	$salon = _tpl_threads_tpl('pinegrap-salon');
	$made = pg_site_capability_template('booking', $salon, true, array('home'));
	$strings = _site_cap_strings(array($made['pages'], $made['widgets'], $made['booking']));
	$salon_words = '/salon|stylist|treatment|colou?rist|colour|\bhair|lash|patch test|\bnail|manicure|pedicure|make-up|bridal|facial|lookbook|blow-dry|balayage|allergy/i';
	pg_assert_same(array(), array_values(array_unique(preg_grep($salon_words, $strings))), 'no salon word');
	foreach (_site_cap_strings($salon['widgets']['appointment_form']['tree']) as $s) {
		if (strpos($s, ' · ') !== false) {
			pg_assert_false(in_array($s, $strings, true), $s . ' of the salon\'s team is no choice');
		}
	}
	foreach (array('Requested service', 'Staff member', 'staff_member') as $s) {
		pg_assert_true(in_array($s, $strings, true), $s . ' is said');
	}
	pg_assert_true(in_array('Please let us know 24 hours ahead if you cannot come.', $strings, true), 'the note every trade needs stays');
}

// The form's answers: the three sample services, and staff members no one
// is named after; the first answer of each list stays as the salon has it.
function test_site_capability_booking_form_answers()
{
	$made = pg_site_capability_template('booking', _tpl_threads_tpl('pinegrap-salon'), true);
	$lists = array();
	$walk = function ($node) use (&$walk, &$lists) {
		$props = isset($node['props']) ? $node['props'] : array();
		if (isset($props['tag']) && $props['tag'] === 'select') {
			$attrs = array_column($props['_attrs'], 'value', 'name');
			foreach ($node['children'] as $o) {
				$value = array_column($o['props']['_attrs'], 'value', 'name');
				$lists[$attrs['name']][$value['value']] = $o['props']['text'];
			}
		}
		foreach (isset($node['children']) ? $node['children'] : array() as $child) $walk($child);
	};
	$walk($made['widgets']['appointment_form']['tree']);
	$names = array_column(pg_site_capability_booking()['services'], 'name');
	pg_assert_same(array('' => 'Choose a service…') + array_combine($names, $names), $lists['service']);
	pg_assert_same(array('No preference' => 'No preference', 'Staff member 1' => 'Staff member 1', 'Staff member 2' => 'Staff member 2'), $lists['staff_member']);
	pg_assert_same(5, count($lists['preferred_time']), 'the other lists are as they were');
}

// A salon text that changes leaves its line of the word list behind: every
// line still names a string of the pages the capability is cut from.
function test_site_capability_booking_words_are_the_salons()
{
	$salon = _tpl_threads_tpl('pinegrap-salon');
	$items = pg_site_capability_items();
	$from = array();
	foreach ($salon['pages'] as $p) {
		if (in_array($p['key'], $items['booking']['pages'], true)) $from = array_merge($from, _site_cap_strings($p));
	}
	foreach ($salon['widgets'] as $w) {
		if (in_array($w['page'], $items['booking']['pages'], true)) $from = array_merge($from, _site_cap_strings($w));
	}
	$words = pg_site_capability_words('booking');
	pg_assert_true(count($words) > 0);
	foreach (array_keys($words) as $text) {
		pg_assert_true(in_array($text, $from, true), 'the salon still says: ' . $text);
	}
	pg_assert_same(array(), pg_site_capability_words('forum'), 'other capabilities keep their template\'s words');
	pg_assert_true(in_array('Stylist', _site_cap_strings($salon), true), 'the salon template keeps its own');
}

// The opening hours each cut page of the booking capability prints, by page:
// [day, hours] in the order of the list.
function _site_cap_printed_hours($made)
{
	$out = array();
	foreach ($made['pages'] as $p) {
		foreach (_tpl_threads_nodes($p['tree']) as $node) {
			if (!isset($node['props']['tag']) || $node['props']['tag'] !== 'dl') continue;
			$texts = array();
			foreach ($node['children'] as $child) $texts[] = $child['props']['text'];
			$out[$p['key']][] = array_chunk($texts, 2);
		}
	}
	return $out;
}

// The times of day the booking form offers.
function _site_cap_times_of_day($made)
{
	$out = array();
	foreach (_tpl_threads_nodes($made['widgets']['appointment_form']['tree']) as $node) {
		if (!isset($node['props']['tag']) || $node['props']['tag'] !== 'select') continue;
		if (!in_array('preferred_time', array_column($node['props']['_attrs'], 'value', 'name'), true)) continue;
		foreach ($node['children'] as $o) $out[] = $o['props']['text'];
	}
	return $out;
}

// The hours beside the booking pages are the hours Publish gives the sample
// staff member: a day the page calls closed has none, an open one has the
// hours printed. In every language, by Describe it and by add_capability
// (both cut with pg_site_capability_template()) and on the Publish sheet.
function test_site_capability_booking_hours_are_the_staffs()
{
	$file = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-salon.php';
	$days = array('Monday' => array(1), 'Tuesday–Friday' => array(2, 3, 4, 5), 'Saturday' => array(6), 'Sunday' => array(7));
	foreach (array('en', 'tr', 'de') as $code) {
		pg_tr_hold_language($code, function () use ($code, $file, $days) {
			$salon = _pg_tpl_include($file);
			$names = array_combine(array_map('lang', array_keys($days)), $days);
			$closed = lang('Closed');
			foreach (array(array(), array('home', 'account')) as $has) {
				$made = pg_site_capability_template('booking', $salon, false, $has);
				$staff = $made['booking']['staff']['hours'];
				$printed = _site_cap_printed_hours($made);
				pg_assert_same(array('appointment', 'book_online'), array_values(array_intersect(array('appointment', 'book_online'), array_keys($printed))), "$code: both pages print the hours");
				foreach ($printed as $page => $lists) {
					foreach ($lists as $list) {
						$hours = array();
						foreach ($list as $row) {
							pg_assert_true(isset($names[$row[0]]), "$code $page: a day, " . $row[0]);
							foreach ($names[$row[0]] as $day) {
								if ($row[1] !== $closed) $hours[$day] = array(explode('–', $row[1]));
							}
						}
						pg_assert_same($hours, $staff, "$code $page: the staff work the hours printed");
					}
				}
				pg_assert_same(array(), pg_design_template_booking_problems($made), "$code: the shape Publish reads");
			}
			$setup = pg_site_capability_setup(array('name' => 'x', 'features' => array(), 'pages' => array()), array('capability:booking'), false, function () use ($salon) {
				return $salon;
			});
			pg_assert_same($staff, $setup['booking']['staff']['hours'], "$code: Publish makes the same");
		});
	}
}

// Every time of day the form offers can be had: its hours lie in a day's
// hours of the staff, the evening in each of the days it names.
function test_site_capability_booking_times_of_day_are_staffed()
{
	$made = pg_site_capability_template('booking', _tpl_threads_tpl('pinegrap-salon'), true);
	$staff = $made['booking']['staff']['hours'];
	$named = array('Tuesday–Friday' => array(2, 3, 4, 5));
	$checked = 0;
	foreach (_site_cap_times_of_day($made) as $text) {
		if (!preg_match('/\((\d\d:\d\d)–(\d\d:\d\d)(?:, (.+))?\)$/u', $text, $m)) continue;
		$checked++;
		$open = array();
		foreach ($staff as $day => $ranges) {
			foreach ($ranges as $r) if ($r[0] <= $m[1] && $m[2] <= $r[1]) $open[] = $day;
		}
		if (isset($m[3])) {
			pg_assert_same($named[$m[3]], $open, $text . ' on the days it names, and no other');
		} else {
			pg_assert_true(count($open) > 0, $text . ' on some day');
		}
	}
	pg_assert_same(4, $checked, 'the four times of day');
}

// The list is written from the capability's own hours: salon hours that
// change move neither the pages nor the staff away from each other.
function test_site_capability_booking_hours_keep_from_the_salons()
{
	$salon = _tpl_threads_tpl('pinegrap-salon');
	$changed = json_decode(str_replace('11:00\u201317:00', '12:00\u201316:00', json_encode($salon)), true);
	pg_assert_true($changed['pages'] != $salon['pages'], 'the salon prints other hours');
	pg_assert_same(_site_cap_printed_hours(pg_site_capability_template('booking', $salon, true)),
		_site_cap_printed_hours(pg_site_capability_template('booking', $changed, true)));
}
