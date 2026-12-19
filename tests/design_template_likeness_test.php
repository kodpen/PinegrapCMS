<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the likeness test between design templates
 * (includes/fn/design_template_likeness.php): how a section, a class and a
 * sentence are read, the three profiles of a template (its home page, its
 * signature pages, both), what two profiles share, when two templates are alike,
 * and every pair of the shipped templates (includes/design_templates/*.php)
 * compared, with the pairs alike when the test came in on a list that may
 * only shrink.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The pairs of shipped templates that were alike when the list was last
// taken, each as "<id>|<id>" in name order, alike by the home page alone,
// the signature pages alone or both together. The list may only shrink: a
// pair that is no longer alike leaves it, and no pair is ever added.
function _test_dtl_known_pairs()
{
	return array(
		'pinegrap-charity|pinegrap-market',
		'pinegrap-courses|pinegrap-realestate',
		'pinegrap-coworking|pinegrap-marina',
		'pinegrap-ferry|pinegrap-florist',
	);
}

// How many pairs the list held when it was last taken.
function _test_dtl_known_pairs_start()
{
	return 4;
}

// The three profiles of every shipped template, keyed by id, read one file at a
// time so the run never holds them all. Read once per run.
function _test_dtl_profiles()
{
	static $profiles = null;
	if ($profiles !== null) return $profiles;
	$profiles = array();
	$files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
	sort($files);
	foreach ($files as $file) {
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl) || empty($tpl['pages'])) continue;
		$keys = array();
		foreach ($tpl['pages'] as $page) {
			if (isset($page['key'])) $keys[] = (string)$page['key'];
		}
		$profiles[basename($file, '.php')] = array(
			'profiles'        => pg_design_template_likeness_profiles($tpl),
			'page_keys'       => $keys,
			'signature_pages' => isset($tpl['signature_pages']) ? $tpl['signature_pages'] : null,
		);
		unset($tpl);
	}
	return $profiles;
}

// A section node: a <section> holding $children.
function _test_dtl_section($children, $class = 'py-5')
{
	return array('type' => 'semantic', 'props' => array('tag' => 'section', 'cssClass' => $class), 'children' => $children);
}

// A content node with $text and $class.
function _test_dtl_text($text, $class = '')
{
	return array('type' => 'content', 'props' => array('contentType' => 'paragraph', 'text' => $text, 'cssClass' => $class), 'children' => array());
}

// A template whose home page's <main> holds $sections, beside a header.
function _test_dtl_template($sections, $extra = array())
{
	return array_merge(array(
		'name'    => 'Sample',
		'pages'   => array(array('key' => 'home', 'tree' => array('type' => 'root', 'props' => array(), 'children' => array(
			array('type' => 'shared_ref', 'props' => array('templateShared' => 'header'), 'children' => array()),
			array('type' => 'semantic', 'props' => array('tag' => 'main'), 'children' => $sections),
		)))),
		'widgets' => array('reviews' => array('config' => array('regionType' => 'google_reviews'))),
		'shared'  => array(
			'header' => array('tree' => array('type' => 'semantic', 'props' => array('tag' => 'header', 'cssClass' => 'xyz-header'), 'children' => array())),
			'band'   => array('tree' => _test_dtl_section(array(_test_dtl_text('Join the club today and save on every visit', 'xyz-ask')))),
		),
	), $extra);
}

function test_design_template_likeness_class_family()
{
	pg_assert_same('', pg_design_template_likeness_class_family('py-5'), 'spacing says nothing');
	pg_assert_same('', pg_design_template_likeness_class_family('text-body-secondary'), 'colour says nothing');
	pg_assert_same('', pg_design_template_likeness_class_family('bi-star-fill'), 'an icon says nothing');
	pg_assert_same('card', pg_design_template_likeness_class_family('card-body'), 'a component part is the component');
	pg_assert_same('list-group', pg_design_template_likeness_class_family('list-group-item'), 'list-group');
	pg_assert_same('list-inline', pg_design_template_likeness_class_family('list-inline'), 'list-inline is not list-group');
	pg_assert_same('eyebrow', pg_design_template_likeness_class_family('pbw-eyebrow'), 'own class without its prefix');
	pg_assert_same(pg_design_template_likeness_class_family('pbw-eyebrow'), pg_design_template_likeness_class_family('pcf-eyebrow'), 'two prefixes, one family');
	pg_assert_same('lift', pg_design_template_likeness_class_family('lift'), 'a class without a dash is itself');
}

function test_design_template_likeness_sentences()
{
	pg_assert_same(array('come and see the bikes we fixed this week'), pg_design_template_likeness_sentences('Come and see the <b>bikes</b> we fixed this week. Read more!'), 'short button words left out');
	pg_assert_same(array('welcome to the best shop in town'), pg_design_template_likeness_sentences('Welcome to {{site_name}}, the best shop in town!', array('{{site_name}}')), 'the site name taken out');
	pg_assert_same(array(), pg_design_template_likeness_sentences('+90 555 000 00 01'), 'a telephone number is no sentence');
	pg_assert_same(array('first line has five words', 'second line has five words'), pg_design_template_likeness_sentences("First line has five words\nSecond line has five words"), 'line ends split');
	pg_assert_same(array('café crème and tea are kept whole'), pg_design_template_likeness_sentences('Café &amp; crème and tea are kept whole.'), 'letters beyond ASCII kept, an entity decoded and dropped as a sign');
}

function test_design_template_likeness_pages_fall_back_to_home()
{
	pg_assert_same(array('home'), pg_design_template_likeness_pages(array('pages' => array())), 'home alone without the key');
	pg_assert_same(array('home', 'rides', 'workshop'), pg_design_template_likeness_pages(array('signature_pages' => array('rides', 'home', 'workshop', 'rides', 7))), 'home first, each once, strings only');
}

function test_design_template_likeness_profile_reads_sections()
{
	$tpl = _test_dtl_template(array(
		_test_dtl_section(array(_test_dtl_text('Hero', 'xyz-hero display-4'))),
		_test_dtl_section(array(array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => 'pg-blockx'), 'children' => array(_test_dtl_text('x', 'xyz-other'))))),
		_test_dtl_section(array(array('type' => 'shared_ref', 'props' => array('templateWidget' => 'reviews'), 'children' => array()), _test_dtl_text('Head', 'xyz-eyebrow'))),
		array('type' => 'shared_ref', 'props' => array('templateShared' => 'band'), 'children' => array()),
		_test_dtl_section(array(_test_dtl_text('Plain words only'))),
	));
	$profile = pg_design_template_likeness_profile($tpl, array('pg-blockx' => '.pg-blockx{}'));
	pg_assert_same(array('home'), $profile['pages'], 'the home page read');
	pg_assert_same(array(
		'block:pg-blockx > widget:google_reviews > class:ask',
		'class:hero > block:pg-blockx > widget:google_reviews',
		'widget:google_reviews > class:ask > plain:section',
	), $profile['runs'], 'block before widget before class family; the header is no section; a shared part read from its tree');
	pg_assert_same(array('join the club today and save on every visit'), $profile['sentences'], 'the shared part\'s sentence');
}

function test_design_template_likeness_signature_pages_add_runs()
{
	$tpl = _test_dtl_template(array(), array('signature_pages' => array('rides', 'missing')));
	$tpl['pages'][] = array('key' => 'rides', 'tree' => array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'main'), 'children' => array(
			_test_dtl_section(array(_test_dtl_text('a', 'xyz-map'))),
			_test_dtl_section(array(_test_dtl_text('b', 'xyz-route'))),
			_test_dtl_section(array(_test_dtl_text('c', 'xyz-climb'))),
		)),
	)));
	$profile = pg_design_template_likeness_profile($tpl, array());
	pg_assert_same(array('home', 'rides'), $profile['pages'], 'a named page that does not exist is skipped');
	pg_assert_same(array('class:map > class:route > class:climb'), $profile['runs'], 'runs never cross pages');
}

// A page keyed $key whose <main> holds one section per class in $classes.
function _test_dtl_page($key, $classes)
{
	$sections = array();
	foreach ($classes as $class) $sections[] = _test_dtl_section(array(_test_dtl_text('x', $class)));
	return array('key' => $key, 'tree' => array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'main'), 'children' => $sections),
	)));
}

// A template of a home page and signature pages, each given as its
// section classes keyed by page key ('home' first).
function _test_dtl_paged($pages)
{
	$tpl = array('name' => 'Sample', 'pages' => array(), 'signature_pages' => array());
	foreach ($pages as $key => $classes) {
		$tpl['pages'][] = _test_dtl_page($key, $classes);
		if ($key !== 'home') $tpl['signature_pages'][] = $key;
	}
	return $tpl;
}

function test_design_template_likeness_three_profiles()
{
	$tpl = _test_dtl_paged(array('home' => array('a-hero', 'a-list', 'a-ask'), 'rides' => array('a-map', 'a-route', 'a-climb')));
	$tpl['pages'][] = _test_dtl_page('about', array('a-x', 'a-y', 'a-z'));
	$profiles = pg_design_template_likeness_profiles($tpl, array());
	pg_assert_same(array('home', 'signature', 'all'), array_keys($profiles), 'three profiles, in this order');
	pg_assert_same(array('home'), $profiles['home']['pages'], 'the home page alone');
	pg_assert_same(array('rides'), $profiles['signature']['pages'], 'the signature pages alone');
	pg_assert_same(array('home', 'rides'), $profiles['all']['pages'], 'both together; a page not named is never read');
	pg_assert_same(array('class:hero > class:list > class:ask'), $profiles['home']['runs'], 'home runs');
	pg_assert_same(array('class:map > class:route > class:climb'), $profiles['signature']['runs'], 'signature runs');
	pg_assert_same(2, count($profiles['all']['runs']), 'both');

	$bare = pg_design_template_likeness_profiles(array('pages' => array(_test_dtl_page('home', array('a-a', 'a-b', 'a-c')))), array());
	pg_assert_same(array(), $bare['signature']['pages'], 'no signature_pages: the signature profile is empty');
	pg_assert_same(array('home'), $bare['all']['pages'], 'and the joined one is the home page');
}

function test_design_template_likeness_alike_in_any_profile()
{
	// A copied home page of five sections beside big, different signature pages.
	$home = array('k-one', 'k-two', 'k-three', 'k-four', 'k-five');
	$big_a = array();
	$big_b = array();
	for ($i = 0; $i < 12; $i++) {
		$big_a[] = 'a-p' . $i;
		$big_b[] = 'b-q' . $i;
	}
	$a = pg_design_template_likeness_profiles(_test_dtl_paged(array('home' => $home, 'tours' => $big_a)), array());
	$b = pg_design_template_likeness_profiles(_test_dtl_paged(array('home' => $home, 'menu' => $big_b)), array());
	pg_assert_false(pg_design_template_likeness_alike(pg_design_template_likeness_compare($a['all'], $b['all'])), 'the joined profile thins the copied home out');
	$found = pg_design_template_likeness_alike_in($a, $b);
	pg_assert_same('home', $found['profile'], 'the home profile finds it');
	pg_assert_same(1.0, $found['compared']['home']['run_share'], 'every home run shared');
	pg_assert_same(array('home', 'signature', 'all'), array_keys($found['compared']), 'all three compared');

	// A copied signature page behind big, different home pages.
	$sig = array('s-one', 's-two', 's-three', 's-four');
	$c = pg_design_template_likeness_profiles(_test_dtl_paged(array('home' => $big_a, 'rooms' => $sig)), array());
	$d = pg_design_template_likeness_profiles(_test_dtl_paged(array('home' => $big_b, 'suites' => $sig)), array());
	pg_assert_same('signature', pg_design_template_likeness_alike_in($c, $d)['profile'], 'the signature profile finds it');

	$e = pg_design_template_likeness_profiles(_test_dtl_paged(array('home' => $big_a)), array());
	$f = pg_design_template_likeness_profiles(_test_dtl_paged(array('home' => $big_b)), array());
	pg_assert_same('', pg_design_template_likeness_alike_in($e, $f)['profile'], 'two different templates are alike in none');
}

function test_design_template_likeness_compare_and_alike()
{
	$a = array('runs' => array('r1', 'r2', 'r3', 'r4'), 'sentences' => array('s1', 's2'));
	$b = array('runs' => array('r1', 'r2', 'r9', 'r8', 'r7', 'r6'), 'sentences' => array('s3'));
	$c = pg_design_template_likeness_compare($a, $b);
	pg_assert_same(array('r1', 'r2'), $c['runs'], 'the runs in both');
	pg_assert_same(0.5, $c['run_share'], 'a share of the smaller set');
	pg_assert_same(0.0, $c['sentence_share'], 'none shared');
	pg_assert_true(pg_design_template_likeness_alike($c, array('runs' => 0.25, 'sentences' => 0.1, 'min_shared' => 2)), 'two of four runs is alike');
	pg_assert_false(pg_design_template_likeness_alike($c, array('runs' => 0.5, 'sentences' => 0.1, 'min_shared' => 2)), 'more than the share, not as much');
	$one = pg_design_template_likeness_compare(array('runs' => array(), 'sentences' => array('s1', 's2', 's3')), array('runs' => array(), 'sentences' => array('s1')));
	pg_assert_same(1.0, $one['sentence_share'], 'one of one');
	pg_assert_false(pg_design_template_likeness_alike($one), 'one chance match never makes two templates alike');
	pg_assert_same(0.0, pg_design_template_likeness_compare(array(), array())['run_share'], 'empty profiles share nothing');
}

function test_design_template_likeness_signature_pages_exist()
{
	foreach (_test_dtl_profiles() as $id => $profile) {
		if ($profile['signature_pages'] === null) continue;
		pg_assert_true(is_array($profile['signature_pages']), $id . ': signature_pages is a list');
		foreach ((array)$profile['signature_pages'] as $key) {
			pg_assert_contains((string)$key, $profile['page_keys'], $id . ': signature page');
		}
	}
}

function test_design_template_likeness_every_template_is_read()
{
	foreach (_test_dtl_profiles() as $id => $profile) {
		pg_assert_same(array('home'), $profile['profiles']['home']['pages'], $id . ': has a home page');
		pg_assert_true(count($profile['profiles']['home']['runs']) > 0, $id . ': its home page reads as sections');
	}
}

function test_design_template_likeness_no_two_templates_alike()
{
	$profiles = _test_dtl_profiles();
	$known = array_flip(_test_dtl_known_pairs());
	$ids = array_keys($profiles);
	$alike = array();
	for ($i = 0; $i < count($ids); $i++) {
		for ($j = $i + 1; $j < count($ids); $j++) {
			$pair = $ids[$i] . '|' . $ids[$j];
			$found = pg_design_template_likeness_alike_in($profiles[$ids[$i]]['profiles'], $profiles[$ids[$j]]['profiles']);
			if ($found['profile'] === '') continue;
			$alike[$pair] = true;
			if (isset($known[$pair])) continue;
			$c = $found['compared'][$found['profile']];
			pg_test_record(false, $ids[$i] . ' and ' . $ids[$j] . ' are alike by the ' . $found['profile'] . ' profile',
				'runs ' . count($c['runs']) . ' (' . $c['run_share'] . '): ' . implode('; ', $c['runs'])
				. ' | sentences ' . count($c['sentences']) . ' (' . $c['sentence_share'] . '): ' . implode('; ', $c['sentences']));
		}
	}
	foreach (array_keys($known) as $pair) {
		pg_assert_true(isset($alike[$pair]), $pair . ' is no longer alike: take it off _test_dtl_known_pairs()');
	}
}

function test_design_template_likeness_known_pairs_only_shrink()
{
	$pairs = _test_dtl_known_pairs();
	pg_assert_true(count($pairs) <= _test_dtl_known_pairs_start(), 'no pair is added to the list');
	foreach ($pairs as $pair) {
		$ids = explode('|', $pair);
		pg_assert_same(2, count($ids), $pair . ': two ids');
		pg_assert_true(isset($ids[1]) && strcmp($ids[0], $ids[1]) < 0, $pair . ': in name order');
	}
}
