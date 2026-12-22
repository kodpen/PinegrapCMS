<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the plan of pages the "Describe it" start asks Pinegrap AI for
 * (includes/fn/site_plan.php): the addresses, the pages and the theme read
 * out of the answer and cut, the drafts a run takes, the request's checks,
 * the messages and the endpoint's wiring.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');

function _site_plan_brief()
{
	return array(
		'name' => 'Ekmek Evi', 'what' => 'We bake sourdough bread and cakes to order.', 'kind' => 'shop',
		'customers' => 'Families nearby', 'tone' => 'friendly', 'pages' => array('Home', 'About', 'Contact'), 'colour' => '',
	);
}

/**
 * An address is lower case letters, digits and hyphens, Turkish letters
 * folded, at most 60 characters; nothing left gives 'page'.
 */
function test_site_plan_address()
{
	pg_assert_same('hakkimizda', pg_site_plan_address('Hakkımızda'), 'Turkish letters folded');
	pg_assert_same('our-work-2026', pg_site_plan_address('  Our   Work / 2026! '), 'spaces and marks to one hyphen');
	pg_assert_same('cakes-to-order', pg_site_plan_address('/cakes_to_order/'), 'slashes and underscores');
	pg_assert_same('page', pg_site_plan_address('!!!'), 'nothing left');
	pg_assert_same('page', pg_site_plan_address(array('x')), 'not text');
	pg_assert_same(60, strlen(pg_site_plan_address(str_repeat('a', 80))), 'cut to 60');
	pg_assert_same(str_repeat('ab-', 19) . 'ab', pg_site_plan_address(str_repeat('ab ', 40)), 'no hyphen at the end after the cut');
	pg_assert_same('istanbul', pg_site_plan_address('İSTANBUL'), 'dotted capital I');
}

/**
 * Pages: a name is needed, the address comes from the answer or the name
 * and is never used twice, the purpose and sections are plain and cut, a
 * page without a section goes, the menu falls back to the main menu, at
 * most PG_SITE_PLAN_PAGES pages and PG_SITE_PLAN_SECTIONS sections.
 */
function test_site_plan_pages()
{
	$pages = pg_site_plan_pages(array('pages' => array(
		array('name' => ' <b>Home</b> ', 'address' => 'Home', 'purpose' => 'Welcome **visitors**', 'sections' => array('Intro with a button', '', 'Three best sellers'), 'menu' => 'main'),
		array('name' => 'About us', 'address' => '', 'purpose' => '', 'sections' => array('Our story'), 'menu' => 'footer'),
		array('name' => 'About us', 'address' => 'about-us', 'sections' => array('Again'), 'menu' => 'sidebar'),
		array('name' => '', 'sections' => array('No name')),
		array('name' => 'Empty', 'sections' => array('', '  ')),
		array('name' => 'Bad sections', 'sections' => 'one string'),
		array('name' => 'Contact', 'address' => 'contact', 'sections' => array(array('words' => 'not text'), 'The form'), 'menu' => 'none'),
		'not a page',
	)));

	pg_assert_same(array(
		array('name' => 'Home', 'address' => 'home', 'purpose' => 'Welcome visitors', 'sections' => array('Intro with a button', 'Three best sellers'), 'menu' => 'main'),
		array('name' => 'About us', 'address' => 'about-us', 'purpose' => '', 'sections' => array('Our story'), 'menu' => 'footer'),
		array('name' => 'About us', 'address' => 'about-us-2', 'purpose' => '', 'sections' => array('Again'), 'menu' => 'main'),
		array('name' => 'Contact', 'address' => 'contact', 'purpose' => '', 'sections' => array('The form'), 'menu' => 'none'),
	), $pages, 'pages checked');

	$many = array();
	for ($i = 0; $i < 20; $i++) {
		$many[] = array('name' => 'Page ' . $i, 'sections' => array_fill(0, 15, 'A band of cards'));
	}
	$pages = pg_site_plan_pages(array('pages' => $many));
	pg_assert_same(PG_SITE_PLAN_PAGES, count($pages), 'at most PG_SITE_PLAN_PAGES pages');
	pg_assert_same(PG_SITE_PLAN_SECTIONS, count($pages[0]['sections']), 'at most PG_SITE_PLAN_SECTIONS sections');

	$limits = pg_site_plan_limits();
	$long = pg_site_plan_pages(array('pages' => array(array('name' => str_repeat('word ', 30), 'purpose' => str_repeat('word ', 100), 'sections' => array(str_repeat('word ', 100))))));
	pg_assert_true(mb_strlen($long[0]['name']) <= $limits['name'], 'name cut');
	pg_assert_true(mb_strlen($long[0]['purpose']) <= $limits['purpose'], 'purpose cut');
	pg_assert_true(mb_strlen($long[0]['sections'][0]) <= $limits['section'], 'section cut');

	pg_assert_same(array(), pg_site_plan_pages(null), 'no answer');
	pg_assert_same(array(), pg_site_plan_pages(array('pages' => 'x')), 'pages not a list');
}

/**
 * An address the answer gives that folds to nothing (the home page's "/",
 * a word in another script) is made from the page's name instead.
 */
function test_site_plan_pages_empty_address()
{
	$pages = pg_site_plan_pages(array('pages' => array(
		array('name' => 'Ana sayfa', 'address' => '/', 'sections' => array('Intro')),
		array('name' => 'Hakkımızda', 'address' => 'о-нас', 'sections' => array('Story')),
		array('name' => 'Contact', 'address' => '/contact', 'sections' => array('Form')),
	)));
	pg_assert_same(array('ana-sayfa', 'hakkimizda', 'contact'), array_column($pages, 'address'), 'the name when the address folds to nothing');
}

/**
 * An address the site already uses (a page of the live design, of another
 * design, of a site made earlier; a file or short link) is never given:
 * it gets -2, -3, … as a repeat within the plan does, and the next free
 * one is checked with the site too.
 */
function test_site_plan_pages_site_names_taken()
{
	$site = array('hakkimizda' => true, 'iletisim' => true, 'iletisim-2' => true, 'anasayfa' => true);
	$asked = array();
	$taken = function ($name) use ($site, &$asked) {
		$asked[] = $name;
		return isset($site[$name]);
	};
	$pages = pg_site_plan_pages(array('pages' => array(
		array('name' => 'Anasayfa', 'address' => '/', 'sections' => array('Intro')),
		array('name' => 'Hakkımızda', 'address' => '/hakkimizda', 'sections' => array('Story')),
		array('name' => 'İletişim', 'address' => '/iletisim', 'sections' => array('Form')),
		array('name' => 'Kargo', 'address' => '/kargo-ve-iade', 'sections' => array('Terms')),
		array('name' => 'Kargo again', 'address' => '/kargo-ve-iade', 'sections' => array('Terms')),
	)), 0, array(), $taken);
	$addresses = array_column($pages, 'address');
	pg_assert_same(array('anasayfa-2', 'hakkimizda-2', 'iletisim-3', 'kargo-ve-iade', 'kargo-ve-iade-2'), $addresses, 'a site name gets the next free ending');
	foreach ($addresses as $a) {
		pg_assert_true(!isset($site[$a]), 'never an address the site has: ' . $a);
	}
	pg_assert_true(in_array('iletisim-2', $asked, true), 'the next ending is checked with the site too');

	$none = pg_site_plan_pages(array('pages' => array(array('name' => 'About', 'address' => '/about', 'sections' => array('Story')))), 0, array(), null);
	pg_assert_same('about', $none[0]['address'], 'no site check: the address as before');
}

/**
 * The request checks the plan's addresses with the names the site uses
 * (check_name_availability(): pages of every design, files, short links,
 * folders, reserved addresses).
 */
function test_site_plan_request_reads_site_names()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
	pg_assert_contains('pg_site_plan_site_taken()', $source, 'the request passes the site\'s names');
	pg_assert_contains("check_name_availability(array('name' => \$name))", $source, 'read with the site\'s own name check');
}

/**
 * The editor's side of a "Describe it" site: the blank start tab gives way
 * to the plan's pages (its empty name stopped Save), the pages keep the
 * plan's order, and the design is named after the brief's business.
 */
function test_site_plan_editor_start_tab_and_name()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains('if (siteRun && _pgDropBlankStartTab(p.key)) _pgTabsSwitch(p.key);', $js, 'the blank start tab is dropped when the run adds a page');
	pg_assert_contains("if (p.key === keep || p.page_id || p.page_name) return true;", $js, 'only an unsaved, unnamed tab is dropped');
	pg_assert_contains("_sdSiteRunName();\n        _sdPartCall('siterun', 'start'", $js, 'the design is named before the run starts');
	pg_assert_contains("plan.brief.name.trim().slice(0, 100)", $js, 'named after the brief\'s business, within style_name\'s 100 characters');
}

/**
 * The plan holds no page the brief did not ask for: pages past the
 * brief's count are dropped.
 */
function test_site_plan_pages_brief_count()
{
	$answer = array('pages' => array());
	foreach (array('Home', 'About', 'Contact', 'Blog', 'Shop') as $name) {
		$answer['pages'][] = array('name' => $name, 'sections' => array('A band'));
	}
	pg_assert_same(array('Home', 'About', 'Contact'), array_column(pg_site_plan_pages($answer, 3), 'name'), 'cut to the brief\'s pages');
	pg_assert_same(5, count(pg_site_plan_pages($answer)), 'no count given: PG_SITE_PLAN_PAGES');
	pg_assert_same(5, count(pg_site_plan_pages($answer, 40)), 'never past PG_SITE_PLAN_PAGES');
}

/**
 * The brief's pages are kept first, matched by folded name, when the answer
 * adds a page it was not asked for; unasked pages only fill the room left.
 */
function test_site_plan_pages_asked_first()
{
	$answer = array('pages' => array());
	foreach (array('Ana sayfa', 'Hizmetler', 'HAKKIMIZDA', 'Servisler', 'İletişim') as $name) {
		$answer['pages'][] = array('name' => $name, 'sections' => array('A band'));
	}
	$brief = array('Ana sayfa', 'Hakkımızda', 'Servisler', 'İLETİŞİM');
	pg_assert_same(array('Ana sayfa', 'HAKKIMIZDA', 'Servisler', 'İletişim'), array_column(pg_site_plan_pages($answer, 4, $brief), 'name'), 'every asked page kept, in the answer\'s order');
	pg_assert_same(array('ana-sayfa', 'hakkimizda', 'servisler', 'iletisim'), array_column(pg_site_plan_pages($answer, 4, $brief), 'address'), 'addresses of the kept pages');
	pg_assert_same(array('Ana sayfa', 'Hizmetler', 'Servisler'), array_column(pg_site_plan_pages($answer, 3, array('Ana sayfa', 'Servisler', 'Blog')), 'name'), 'an unasked page fills the room a missing one leaves');
	pg_assert_same(array('Ana sayfa', 'Hizmetler', 'HAKKIMIZDA'), array_column(pg_site_plan_pages($answer, 3), 'name'), 'no names given: the first rows');
	$twice = array('pages' => array(
		array('name' => 'Blog', 'sections' => array('x')),
		array('name' => 'Home', 'sections' => array('x')),
		array('name' => 'home', 'sections' => array('x')),
	));
	pg_assert_same(array('Blog', 'Home'), array_column(pg_site_plan_pages($twice, 2, array('Home', 'About')), 'name'), 'a name asked once is matched once; the room left goes to the first other row');
}

/**
 * A full URL as the address gives its path.
 */
function test_site_plan_pages_url_address()
{
	$pages = pg_site_plan_pages(array('pages' => array(
		array('name' => 'About', 'address' => 'https://example.com/about-us', 'sections' => array('x')),
		array('name' => 'Ana sayfa', 'address' => 'https://example.com/', 'sections' => array('x')),
		array('name' => 'Team', 'address' => '/team', 'sections' => array('x')),
	)));
	pg_assert_same(array('about-us', 'ana-sayfa', 'team'), array_column($pages, 'address'), 'the path part is used');
}

/**
 * A repeated address keeps the length limit with its -2, -3 ending.
 */
function test_site_plan_unique_address()
{
	$long = str_repeat('a', 60);
	$pages = pg_site_plan_pages(array('pages' => array(
		array('name' => 'One', 'address' => $long, 'sections' => array('x')),
		array('name' => 'Two', 'address' => $long, 'sections' => array('x')),
		array('name' => 'Three', 'address' => $long, 'sections' => array('x')),
	)));
	pg_assert_same(array($long, str_repeat('a', 58) . '-2', str_repeat('a', 58) . '-3'), array_column($pages, 'address'), 'cut to make room for the ending');
	pg_assert_same('ab-2', pg_site_plan_unique('ab', array('ab' => true), 60), 'a short one keeps its name');
	pg_assert_same('a-2', pg_site_plan_unique('a-b', array('a-b' => true), 4), 'no hyphen before the ending');
}

/**
 * A model's colour without its # or in capitals is still read.
 */
function test_site_plan_theme_colour_forms()
{
	$theme = pg_site_plan_theme(array('theme' => array('brand' => '2563EB', 'accent' => ' 0F766E ')), '');
	pg_assert_same('#2563eb', $theme['brand'], 'brand without #');
	pg_assert_same('#0f766e', $theme['accent'], 'accent without #');
}

/**
 * The theme is the five questions' answers: unknown choices are skipped
 * (''), the brief's brand colour wins over the model's.
 */
function test_site_plan_theme()
{
	$theme = pg_site_plan_theme(array('theme' => array('brand' => '#2563EB', 'accent' => 'auto', 'look' => 'minimal', 'type' => 'classic', 'room' => 'roomy')), '');
	pg_assert_same(array('brand' => '#2563eb', 'accent' => 'auto', 'look' => 'minimal', 'type' => 'classic', 'room' => 'roomy'), $theme, 'all five');

	$theme = pg_site_plan_theme(array('theme' => array('brand' => 'red', 'accent' => '#12345', 'look' => 'neon', 'type' => 'comic', 'room' => 'huge')), '#0f766e');
	pg_assert_same(array('brand' => '#0f766e', 'accent' => '', 'look' => '', 'type' => '', 'room' => ''), $theme, 'unknown skipped, the brief\'s colour');

	pg_assert_same(array('brand' => '', 'accent' => '', 'look' => '', 'type' => '', 'room' => ''), pg_site_plan_theme(null, ''), 'no answer');
}

/**
 * The room the plan asks for grows with its pages: 600 tokens a page and
 * 1,500 more, never under 4,000.
 */
function test_site_plan_room()
{
	pg_assert_same(4000, pg_site_plan_room(1), 'one page keeps the least');
	pg_assert_same(5100, pg_site_plan_room(6), 'six pages');
	pg_assert_same(8700, pg_site_plan_room(12), 'twelve pages');
	pg_assert_same(4000, pg_site_plan_room(0), 'no page keeps the least');
	pg_assert_same(8700, pg_site_plan_room(40), 'never more than PG_SITE_PLAN_PAGES are counted');
}

/**
 * An answer that cannot be read says, when it was cut, that it came out
 * too long and to ask for fewer pages; otherwise "could not be made".
 */
function test_site_plan_unread()
{
	$cut = pg_site_plan_unread(true);
	pg_assert_same('error', $cut['status'], 'an error');
	pg_assert_same('The answer was cut short: the plan came out too long for this many pages.', $cut['message'], 'cut said');
	pg_assert_same('Try again with fewer pages.', $cut['hint'], 'fewer pages asked');
	pg_assert_same(false, $cut['off'], 'not off');

	$plain = pg_site_plan_unread(false);
	pg_assert_same('The plan of pages could not be made. Please try again.', $plain['message'], 'not cut');
	pg_assert_same('', $plain['hint'], 'no hint');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/site_plan.php');
	pg_assert_contains("'max_tokens'  => pg_site_plan_room(count(\$in['brief']['pages']))", $source, 'the request asks for its pages\' room');
	pg_assert_contains("pg_site_plan_unread(!empty(\$reply['cut']))", $source, 'the cut is passed on');
}

/**
 * A run takes one draft a page (its sketch) and one a section (its texts).
 */
function test_site_plan_cost()
{
	pg_assert_same(0, pg_site_plan_cost(array()), 'no pages');
	pg_assert_same(7, pg_site_plan_cost(array(
		array('sections' => array('a', 'b', 'c')),
		array('sections' => array('a', 'b')),
	)), 'two pages, five sections');
	pg_assert_same(1 + PG_SITE_PLAN_GUESS, pg_site_plan_cost(array(array('name' => 'Added', 'sections' => array()))), 'a page added on the plan screen is counted with the guess');
}

/**
 * The request's brief is checked as the pane checks it, sent as an array
 * or as JSON; a brief with a mistake is refused with its first words.
 */
function test_site_plan_input()
{
	$in = pg_site_plan_input(array('brief' => _site_plan_brief()));
	pg_assert_same('', $in['error'], 'a good brief');
	pg_assert_same(array('Home', 'About', 'Contact'), $in['brief']['pages'], 'its pages');

	$in = pg_site_plan_input(array('brief' => json_encode(_site_plan_brief())));
	pg_assert_same('', $in['error'], 'a brief as JSON');

	$bad = _site_plan_brief();
	$bad['what'] = 'Short';
	$in = pg_site_plan_input(array('brief' => $bad));
	$words = pg_site_brief_texts();
	pg_assert_same($words['errors']['what'], $in['error'], 'the first mistake\'s words');

	$in = pg_site_plan_input(array());
	pg_assert_true($in['error'] !== '', 'no brief');
}

/**
 * The Assistant tab's description: the brief is made from it, named after
 * the site (else the design), with the pages of the site's kind; a short
 * description is refused with the pane's words.
 */
function test_site_plan_input_from_text()
{
	$text = 'A family bakery: sourdough bread and cakes to order since 1998.';
	$in = pg_site_plan_input(array('text' => $text, 'name' => 'Design one'), 'Ekmek Evi', 'shop');
	pg_assert_same('', $in['error'], 'a description is enough');
	pg_assert_same('Ekmek Evi', $in['brief']['name'], 'named after the site');
	pg_assert_same($text, $in['brief']['what'], 'the description is what it does');
	pg_assert_same('shop', $in['brief']['kind'], 'the site\'s kind');
	$names = pg_site_brief_page_names();
	pg_assert_same(array($names['home'], $names['products'], $names['about'], $names['faq'], $names['contact']), $in['brief']['pages'], 'the kind\'s pages');

	$in = pg_site_plan_input(array('text' => $text, 'name' => 'Design one'), '', '');
	pg_assert_same('Design one', $in['brief']['name'], 'no site name: the design\'s');
	pg_assert_same('other', $in['brief']['kind'], 'no purpose: other');

	$in = pg_site_plan_input(array('text' => $text, 'name' => str_repeat('n', 120)), '', '');
	pg_assert_same('', $in['error'], 'a long design name is cut, not refused');

	$in = pg_site_plan_input(array('text' => 'Bread.'), 'Ekmek Evi', '');
	$words = pg_site_brief_texts();
	pg_assert_same($words['errors']['what'], $in['error'], 'too short: the pane\'s words');

	$in = pg_site_plan_input(array('text' => $text, 'brief' => _site_plan_brief()), 'Other', '');
	pg_assert_same('Ekmek Evi', $in['brief']['name'], 'a brief wins over a description');
}

/**
 * The messages: the rules name the language, the looks, the type feels,
 * the rooms and the answer's shape last; the user's message is the brief
 * as JSON.
 */
function test_site_plan_messages()
{
	$in = pg_site_plan_input(array('brief' => _site_plan_brief()));
	$messages = pg_site_plan_messages($in['brief'], 'Turkish');

	pg_assert_same('system', $messages[0]['role'], 'system first');
	pg_assert_contains('Turkish', $messages[0]['content'], 'the language');
	pg_assert_contains('modern-soft', $messages[0]['content'], 'the looks');
	pg_assert_contains('technical', $messages[0]['content'], 'the type feels');
	pg_assert_contains('compact', $messages[0]['content'], 'the rooms');
	$lines = explode("\n", $messages[0]['content']);
	pg_assert_contains('Answer only with JSON', end($lines), 'the shape last');

	$user = json_decode($messages[1]['content'], true);
	pg_assert_same('Ekmek Evi', $user['name'], 'the brief sent');
	pg_assert_same(array('Home', 'About', 'Contact'), $user['pages'], 'its pages');
}

/**
 * The editor's endpoint calls the module, for designers only, and is on
 * the page cache's read-only list.
 */
function test_site_plan_wiring()
{
	$designer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_contains("case 'site_plan':", $designer, 'the sub action');
	pg_assert_contains("pg_site_plan_request(\$request, \$user)", $designer, 'calls the module');

	$cache = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/page_cache.php');
	pg_assert_contains("'site_plan'", $cache, 'read-only for the page cache');
}
