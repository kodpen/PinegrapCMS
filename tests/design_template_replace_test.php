<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for publishing a template design onto a site that has pages
 * (includes/fn/design_template_replace.php and the Publish sheet's part of
 * assets/js/pg_designer_publish.js): which site pages meet the template's,
 * when Publish asks, which tab names "Make this the site's design" gives
 * back, which tab becomes the home page, and how the links follow.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');

function design_template_replace_test_met($requirement)
{
	return $requirement === '' || $requirement === null;
}

function test_design_template_replace_page_names_follow_the_template()
{
	$tpl = array('pages' => array(
		array('key' => 'home', 'name' => 'anasayfa'),
		array('key' => 'shop', 'name' => 'magaza', 'requires' => 'ecommerce'),
		array('key' => 'faq'),
		array('key' => 'contact', 'name' => ' iletisim '),
		'not a page',
	));

	pg_assert_same(array('home' => 'anasayfa', 'faq' => 'faq', 'contact' => 'iletisim'),
		pg_design_template_page_names($tpl, 'design_template_replace_test_met'),
		'the name, else the key; a page whose requirement is not met is left out');
	pg_assert_same(array(), pg_design_template_page_names(array(), 'design_template_replace_test_met'), 'no pages');
}

function test_design_template_replace_clashes_and_when_it_asks()
{
	$names = array('home' => 'anasayfa', 'contact' => 'iletisim');
	$site = array(
		array('page_id' => 1, 'page_name' => 'Anasayfa', 'page_home' => 'yes'),
		array('page_id' => 2, 'page_name' => 'hakkimizda', 'page_home' => 'no'),
		array('page_id' => 3, 'page_name' => 'iletisim', 'page_home' => 'no'),
	);
	$c = pg_design_template_clashes($names, $site);

	pg_assert_same(array(1, 3), array_map(function ($r) { return $r['page_id']; }, $c['pages']), 'the pages of a name the template brings, without case');
	pg_assert_same(array('home', 'contact'), array_map(function ($r) { return $r['key']; }, $c['pages']), 'each names the template page it meets');
	pg_assert_same(1, $c['home']['page_id'], 'the home page');
	pg_assert_true(pg_design_template_clash_asks($c), 'asks');

	$home_only = pg_design_template_clashes($names, array(array('page_id' => 9, 'page_name' => 'start', 'page_home' => 'yes')));
	pg_assert_same(array(), $home_only['pages'], 'no page of the same name');
	pg_assert_true(pg_design_template_clash_asks($home_only), 'a home page alone asks');

	$none = pg_design_template_clashes($names, array(array('page_id' => 4, 'page_name' => 'blog', 'page_home' => 'no')));
	pg_assert_false(pg_design_template_clash_asks($none), 'a site with neither is not asked');
	pg_assert_false(pg_design_template_clash_asks(pg_design_template_clashes($names, array())), 'an empty site is not asked');
}

function test_design_template_replace_opened_as()
{
	pg_assert_true(pg_design_template_opened_as('anasayfa', 'anasayfa'), 'its own name');
	pg_assert_true(pg_design_template_opened_as('anasayfa-2', 'anasayfa'), 'numbered on opening');
	pg_assert_true(pg_design_template_opened_as('Anasayfa-12', 'anasayfa'), 'without case');
	pg_assert_false(pg_design_template_opened_as('anasayfa-yeni', 'anasayfa'), 'a name the operator typed');
	pg_assert_false(pg_design_template_opened_as('anasayfa-', 'anasayfa'), 'no number');
	pg_assert_false(pg_design_template_opened_as('hakkimizda', 'anasayfa'), 'another name');
	pg_assert_false(pg_design_template_opened_as('', 'anasayfa'), 'empty');
}

function test_design_template_replace_plan_gives_the_names_back()
{
	$names = array('home' => 'anasayfa', 'about' => 'hakkimizda', 'contact' => 'iletisim', 'faq' => 'sss');
	$tabs = array(
		array('tab' => 't_about', 'key' => 'about', 'name' => 'hakkimizda-2'),
		array('tab' => 't_home', 'key' => 'home', 'name' => 'anasayfa-3'),
		array('tab' => 't_contact', 'key' => 'contact', 'name' => 'iletisim-2'),
		array('tab' => 't_faq', 'key' => 'faq', 'name' => 'sorular'),
		array('tab' => 't_new', 'key' => 'nope', 'name' => 'blank'),
	);
	// iletisim could not be moved to the Recycle Bin: still taken.
	$free = function ($name) { return $name !== 'iletisim'; };
	$address = function ($name) { return '/' . $name; };
	$plan = pg_design_template_replace_plan($tabs, $names, $free, $address);

	pg_assert_same(array('t_home' => 'anasayfa', 't_about' => 'hakkimizda'), $plan['names'],
		'numbered names go back, in the template\'s order; a taken name and a typed one stay');
	pg_assert_same('t_home', $plan['home'], 'the page keyed home');
	pg_assert_same(array('/anasayfa-3' => '/anasayfa', '/hakkimizda-2' => '/hakkimizda'), $plan['map'], 'the links follow');
}

function test_design_template_replace_plan_home_is_the_first_without_home_key()
{
	$names = array('start' => 'start', 'about' => 'about');
	$tabs = array(
		array('tab' => 'b', 'key' => 'about', 'name' => 'about'),
		array('tab' => 'a', 'key' => 'start', 'name' => 'start-2'),
	);
	$plan = pg_design_template_replace_plan($tabs, $names, function () { return true; }, function ($n) { return '/' . $n; });

	pg_assert_same('a', $plan['home'], 'the template\'s first page');
	pg_assert_same(array('a' => 'start'), $plan['names'], 'a name already its own is not listed');
	pg_assert_same(array('names' => array(), 'home' => '', 'map' => array()),
		pg_design_template_replace_plan(array(), $names, function () { return true; }, function ($n) { return '/' . $n; }),
		'no tabs, nothing to do');
}

function test_design_template_replace_plan_never_gives_two_tabs_one_name()
{
	$names = array('home' => 'anasayfa', 'copy' => 'anasayfa-kopya');
	$tabs = array(
		array('tab' => 'h', 'key' => 'home', 'name' => 'anasayfa-2'),
		// The operator renamed another tab to the name itself.
		array('tab' => 'c', 'key' => 'copy', 'name' => 'anasayfa'),
	);
	$plan = pg_design_template_replace_plan($tabs, $names, function () { return true; }, function ($n) { return '/' . $n; });

	pg_assert_same(array(), $plan['names'], 'the name another tab carries is not given');
}

function test_design_template_replace_tabs_cleaned()
{
	pg_assert_same(array(array('tab' => 'a', 'key' => 'home', 'name' => 'x')),
		pg_design_template_replace_tabs(array(array('tab' => 'a', 'key' => 'home', 'name' => 'x'), array('tab' => array(), 'key' => 'k', 'name' => 'n'), 'bad', array('tab' => 'b'))),
		'only whole entries of strings');
	pg_assert_same(array(), pg_design_template_replace_tabs('x'), 'not a list');
}

// The sheet's relink and its wait, run in Node; skipped without it.
function design_template_replace_test_node($expr)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgsdrep');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_designer_publish.js')
		. "\nconsole.log(JSON.stringify(" . $expr . '));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_design_template_replace_js_relink_matches_the_server()
{
	$value = array('a' => '/anasayfa-2', 'b' => '<a href="/anasayfa-2#x">/anasayfa-2 text</a>', 'c' => '/anasayfa-20',
		'd' => array('/iletisim-2?q=1', 'x /iletisim-2'),
		'e' => array('/anasayfa-2/Taki', '/anasayfa-2/', '<a href="/anasayfa-2/Taki/Kolye?q=1">x</a>', '/anasayfa-20/Taki', '/anasayfa-2-x/Taki',
			'/anasayfa-2.jpg', '/files/anasayfa-2/Taki', 'https://example.com/anasayfa-2/Taki', '//example.com/anasayfa-2/Taki'));
	$map = array('/anasayfa-2' => '/anasayfa', '/iletisim-2' => '/iletisim');
	$js = design_template_replace_test_node('PgDesignerPublish.relink(' . json_encode($value) . ', ' . json_encode($map) . ')');

	if ($js === null) {
		return;
	}

	pg_assert_same(pg_design_template_relink($value, $map), $js, 'the sheet relinks as pg_design_template_relink() does');
	pg_assert_same('/anasayfa', $js['a'], 'a whole value');
	pg_assert_same('/anasayfa-20', $js['c'], 'a longer name stays');
	pg_assert_same('x /iletisim-2', $js['d'][1], 'running text stays');
	pg_assert_same(array('/anasayfa/Taki', '/anasayfa/', '<a href="/anasayfa/Taki/Kolye?q=1">x</a>', '/anasayfa-20/Taki', '/anasayfa-2-x/Taki',
		'/anasayfa-2.jpg', '/files/anasayfa-2/Taki', 'https://example.com/anasayfa-2/Taki', '//example.com/anasayfa-2/Taki'), $js['e'],
		'an address below the page follows it; another page, a file and another site stay');
}

function test_design_template_replace_js_publish_waits_for_the_choice()
{
	$js = design_template_replace_test_node('['
		. 'PgDesignerPublish.waits(null),'
		. 'PgDesignerPublish.waits({ answered: false }),'
		. 'PgDesignerPublish.waits({ answered: true, preview: null }),'
		. 'PgDesignerPublish.waits({ answered: true, preview: { replace: { ask: false } } }),'
		. 'PgDesignerPublish.waits({ answered: true, preview: { replace: { ask: true } }, choice: "" }),'
		. 'PgDesignerPublish.waits({ answered: true, preview: { replace: { ask: true } }, choice: "beside" }),'
		. 'PgDesignerPublish.waits({ ran: true, answered: true, preview: { replace: { ask: true } }, choice: "" })'
		. ']');

	if ($js === null) {
		return;
	}

	pg_assert_same(array(false, true, false, false, true, false, false), $js,
		'no template, the server not answered yet, no ask, no ask, asked and not chosen, chosen, already run');
}

function test_design_template_replace_bins_only_pages_a_tab_replaces()
{
	$names = array('home' => 'anasayfa', 'about' => 'hakkimizda', 'contact' => 'iletisim');
	$site = array(
		array('page_id' => 1, 'page_name' => 'anasayfa', 'page_home' => 'yes'),
		array('page_id' => 2, 'page_name' => 'hakkimizda', 'page_home' => 'no'),
		array('page_id' => 3, 'page_name' => 'iletisim', 'page_home' => 'no'),
	);
	$c = pg_design_template_clashes($names, $site);
	// The operator closed the About tab before Publish: nothing of that name
	// is written, so the site's own About page is no clash.
	$tabs = array(
		array('tab' => 't_home', 'key' => 'home', 'name' => 'anasayfa-2'),
		array('tab' => 't_contact', 'key' => 'contact', 'name' => 'iletisim-2'),
	);
	$kept = pg_design_template_clashes_for_tabs($c, $tabs);

	pg_assert_same(array(1, 3), array_map(function ($r) { return $r['page_id']; }, $kept['pages']), 'a page whose template tab is gone stays on the site');
	pg_assert_same(1, $kept['home']['page_id'], 'the home page is still named');
	pg_assert_same($c, pg_design_template_clashes_for_tabs($c, null), 'no tabs given: every page of the same name');

	$none = pg_design_template_clashes_for_tabs(pg_design_template_clashes($names, array($site[1])), array());
	pg_assert_same(array(), $none['pages'], 'no tab, no page of the same name');
	pg_assert_true(!pg_design_template_clash_asks($none), 'and nothing to ask');
}

function test_design_template_replace_messages_name_the_pages_not_moved()
{
	$said = pg_design_template_replace_messages(array('anasayfa', 'sss'),
		array(array('name' => 'iletisim', 'message' => 'Access denied for iletisim.', 'saved' => 'iletisim-2')));

	pg_assert_same(1, count($said['notes']), 'one line for the pages moved');
	pg_assert_contains('anasayfa, sss', $said['notes'][0], 'with their names');
	pg_assert_same(1, count($said['warnings']), 'one warning a page not moved');
	pg_assert_contains('Access denied for iletisim.', $said['warnings'][0], 'with the reason it stayed');
	pg_assert_contains('iletisim-2', $said['warnings'][0], 'and the name the new page has');
	$many = pg_design_template_replace_messages(array('a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7'), array());
	pg_assert_contains('a1, a2, a3, a4, a5 and 2 more', $many['notes'][0], 'a whole site\'s pages do not fit a message');
	pg_assert_same(array('notes' => array(), 'warnings' => array()), pg_design_template_replace_messages(array(), array()), 'nothing moved, nothing refused');
}

function test_design_template_replace_reads_the_tabs_from_the_save()
{
	$posted = array(
		array('tab' => 't_home', 'key' => 'home', 'name' => 'anasayfa-2'),
		array('tab' => 't_about', 'key' => 'about', 'name' => 'hakkimizda-2'),
		array('tab' => 't_gone', 'key' => 'contact', 'name' => 'iletisim-2'),
		array('tab' => 'p7', 'key' => 'faq', 'name' => 'sss-2'),
	);
	$pages = array(
		array('key' => 't_home', 'page_id' => 0, 'page_name' => 'anasayfa-2'),
		// The save itself moved the name on: it was taken meanwhile.
		array('key' => 't_about', 'page_id' => 0, 'page_name' => ' hakkimizda-3 '),
		array('key' => 'p7', 'page_id' => 7, 'page_name' => 'sss-2'),
	);

	pg_assert_same(array(
		array('tab' => 't_home', 'key' => 'home', 'name' => 'anasayfa-2'),
		array('tab' => 't_about', 'key' => 'about', 'name' => 'hakkimizda-3'),
	), pg_design_template_replace_saved_tabs($posted, $pages),
		'the tabs this save writes for the first time, under the names it gives them');
	pg_assert_same(array(), pg_design_template_replace_saved_tabs($posted, array()), 'no page, no tab');
}

function test_design_template_replace_sets_the_home_page_before_the_checks()
{
	$pages = array(
		array('key' => 'a', 'page_id' => 0, 'page_home' => 0, 'page_draft' => 1),
		array('key' => 'b', 'page_id' => 0, 'page_home' => 1, 'page_draft' => 1),
		array('key' => 'p9', 'page_id' => 9, 'page_home' => 1, 'page_draft' => 0),
	);
	$out = pg_design_template_replace_home_pages($pages, 'a');

	pg_assert_same(array(1, 0), array($out[0]['page_home'], $out[0]['page_draft']), 'the home tab is the home page, on the site');
	pg_assert_same(array(0, 1), array($out[1]['page_home'], $out[1]['page_draft']), 'another new tab is not the home page and keeps its state');
	pg_assert_same($pages[2], $out[2], 'a saved page is left as it is');
	pg_assert_same($pages, pg_design_template_replace_home_pages($pages, ''), 'no home tab, nothing changed');
}

function test_design_template_replace_names_and_links_of_the_saved_pages()
{
	$pages = array(
		array('key' => 'a', 'page_id' => 0, 'page_name' => 'anasayfa-2', 'tree_json' => '{"props":{"href":"/iletisim-2"}}'),
		array('key' => 'b', 'page_id' => 0, 'page_name' => 'iletisim-2', 'tree_json' => '{"props":{"text":"<a href=\"/anasayfa-2#x\">x</a>"}}',
			'forms' => array(array('page_id' => 0, 'settings' => array('next' => '/anasayfa-2')))),
	);
	$out = pg_design_template_replace_name_pages($pages, array(
		'names' => array('a' => 'anasayfa', 'b' => 'iletisim'),
		'map'   => array('/anasayfa-2' => '/anasayfa', '/iletisim-2' => '/iletisim'),
	));

	pg_assert_same(array('anasayfa', 'iletisim'), array($out[0]['page_name'], $out[1]['page_name']), 'the template\'s own names');
	pg_assert_same('{"props":{"href":"/iletisim"}}', $out[0]['tree_json'], 'a link in the tree follows');
	pg_assert_same('{"props":{"text":"<a href=\"/anasayfa#x\">x</a>"}}', $out[1]['tree_json'], 'and one inside markup');
	pg_assert_same('/anasayfa', $out[1]['forms'][0]['settings']['next'], 'and one in the form settings');
	pg_assert_same($pages, pg_design_template_replace_name_pages($pages, array('names' => array(), 'map' => array())), 'no name given back, nothing changed');
}

function test_design_template_replace_moves_pages_only_past_the_last_refusal()
{
	$save = file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	$start = strpos($save, 'function pg_designer_screen_post($ctx)');
	$end = strpos($save, "\nfunction ", $start + 10);
	$save = substr($save, $start, ($end ? $end : strlen($save)) - $start);
	$run = strpos($save, 'pg_design_template_replace_run($');

	pg_assert_true($run !== false, 'the save moves the earlier pages');
	pg_assert_true($run > strrpos($save, '$fail('), 'after everything that can refuse the save');
	$write = strpos($save, 'pg_designer_save_page($style_id, $p, $user, false)');
	$begin = strpos($save, 'db("START TRANSACTION")');
	pg_assert_true($run < $write, 'and before the pages are written');
	pg_assert_true($begin !== false && $begin < $run && $write < strpos($save, 'db("COMMIT")'),
		'in one transaction with them, so the site answers all through');

	$panel = file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_same(false, strpos($panel, 'pg_design_template_replace_run($'), 'the set-up, which a refused save can follow, moves nothing');
}
