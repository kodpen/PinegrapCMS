<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Social Community block family
 * (assets/js/style_designer_blocks_social.js), run under Node by
 * helpers/designer_family_run.php (skipped on a machine without Node): its
 * own palette group, a section per block with one h2 and no skipped
 * heading level, no fixed colour, rounded-pill or template class, every
 * {var} slot filled, no year or month, every entrance kept by the
 * interaction normalizer; the hero's mosaic and pinned post, the feed
 * post's actions, tags and comments beside the trending tags, the member
 * profile's counts and photo grid; its rules reaching the block stylesheet.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/designer_family_run.php');

function test_designer_blocks_social_family_registers()
{
	$got = pg_test_designer_family_run('social');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('social-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Social Community', $got['group'], 'its own palette group');
	pg_assert_same(array('social-hero', 'social-feed', 'social-profile'), array_keys($got['blocks']), 'the three blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_social_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('social');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-black', 'bg-primary', 'bg-secondary', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-black', 'text-black-50', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark', 'navbar-light', 'text-warning', 'bg-warning', 'text-bg-warning', 'text-success', 'bg-success', 'text-bg-success', 'text-danger', 'bg-danger');
	foreach ($got['blocks'] as $ctype => $b) {
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h2', true)), $ctype . ' has one h2');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(psc|pre|re)-/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^rounded-pill$/', $b['classes'])), $ctype . ' leaves the corners to the look');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_true(count($b['fx']) >= 1, $ctype . ' has an entrance');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s entrances survive the normalizer');
	}

	$hero = $got['blocks']['social-hero'];
	pg_assert_same(array('h1', 'h2'), $hero['headings'], 'the hero\'s h1, then the pinned post\'s h2');
	pg_assert_same(6, count(array_keys($hero['classes'], 'pg-social-tile', true)), 'six photos in the mosaic');
	foreach (array('pg-social-mosaic', 'pg-social-pin', 'pg-social-faces', 'btn-primary', 'btn-secondary') as $class) {
		pg_assert_true(in_array($class, $hero['classes'], true), 'the hero carries ' . $class);
	}
	foreach (array('Join the Community', 'Look around first', '4,800 members share their photos here', '24 comments', 'Street') as $text) {
		pg_assert_true(in_array($text, $hero['texts'], true), 'the hero says ' . $text);
	}

	$feed = $got['blocks']['social-feed'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3'), $feed['headings'], 'the section title, then the post, the trending tags and the topics');
	foreach (array('pg-social-actions', 'pg-social-comments', 'pg-social-tags', 'pg-social-aside', 'bg-primary-subtle') as $class) {
		pg_assert_true(in_array($class, $feed['classes'], true), 'the feed post carries ' . $class);
	}
	foreach (array('18 comments', 'Save', 'Share', 'Report', '#tram', 'Read all comments', '312 posts', 'Trending tags', 'Topics') as $text) {
		pg_assert_true(in_array($text, $feed['texts'], true), 'the feed post says ' . $text);
	}
	pg_assert_same(6, count(array_keys($feed['classes'], 'btn-secondary', true)), 'a link a topic, and all the comments');

	$profile = $got['blocks']['social-profile'];
	pg_assert_same(array('h2', 'h3'), $profile['headings'], 'the member\'s name, then their latest posts');
	pg_assert_same(6, count(array_keys($profile['classes'], 'pg-social-tile', true)), 'six photos');
	pg_assert_same(6, count(array_keys($profile['classes'], 'pg-social-count', true)), 'each with its comment count');
	foreach (array('pg-social-avatar-lg', 'pg-social-counts', 'pg-social-grid', 'pg-ratio-1x1') as $class) {
		pg_assert_true(in_array($class, $profile['classes'], true), 'the profile carries ' . $class);
	}
	foreach (array('Posts', '128', 'Comments', 'Saved', 'See all posts', '31 comments') as $text) {
		pg_assert_true(in_array($text, $profile['texts'], true), 'the profile says ' . $text);
	}
}

// Nothing in the family stands for a behaviour the template does not have:
// no like, follow or message, which the Social Community template leaves
// out. Read from the file, as the run flattens only classes and texts.
function test_designer_blocks_social_no_behaviour_it_lacks()
{
	$js = pg_test_designer_family_file('social');
	foreach (array("_sdT('Like", "_sdT('Follow", "_sdT('Message", 'bi-heart', 'bi-person-plus', 'bi-envelope') as $needle) {
		pg_assert_same(false, strpos($js, $needle), 'no ' . $needle);
	}
	pg_assert_same(0, preg_match("/data-bs-theme/", $js), 'no block forces a colour mode');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them.
function test_designer_blocks_social_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('social'));
	pg_assert_same(array('pg-social-avatar', 'pg-social-faces', 'pg-social-mosaic', 'pg-social-tile', 'pg-social-count', 'pg-social-pin', 'pg-social-actions', 'pg-social-comments', 'pg-social-tags', 'pg-social-aside', 'pg-social-counts', 'pg-social-grid'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-social-avatar', 'pg-social-faces', 'pg-social-mosaic', 'pg-social-tile', 'pg-social-pin'), $part['needs']['social-hero'], 'the hero needs its mosaic, faces and pin');
	pg_assert_same(array('pg-social-avatar', 'pg-social-actions', 'pg-social-comments', 'pg-social-tags', 'pg-social-aside'), $part['needs']['social-feed'], 'the feed post needs its actions, comments and tags');
	pg_assert_same(array('pg-social-avatar', 'pg-social-counts', 'pg-social-grid', 'pg-social-tile', 'pg-social-count', 'pg-ratio-1x1'), $part['needs']['social-profile'], 'the profile needs its counts, grid and the core square ratio');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-social-mosaic']), 'the block stylesheet holds the family\'s rules');
	foreach (array('pg-social-faces', 'pg-social-tile', 'pg-social-count', 'pg-social-tags', 'pg-social-counts') as $key) {
		pg_assert_true((bool) preg_match('/var\\(--bs-[a-z-]+\\)/', $part['rules'][$key]), 'a rule colours with a theme variable: ' . $key);
	}
	pg_assert_same(0, preg_match('/#[0-9a-f]{3,6}\\b|rgba?\\(/i', implode(' ', $part['rules'])), 'no fixed colour in the rules');
	pg_assert_true(strpos($part['rules']['pg-social-tile'], 'prefers-reduced-motion') !== false, 'the photo stays still under reduced motion');
	// A rule naming another rule's class would keep that rule out of the
	// stylesheet (pg_designer_block_css() skips a class already written).
	foreach ($part['rules'] as $key => $rule) {
		preg_match_all('/\\.(pg-social-[a-z-]+)/', $rule, $m);
		foreach (array_unique($m[1]) as $class) {
			pg_assert_true($class === $key || !isset($part['rules'][$class]), $key . ' does not name the rule ' . $class);
		}
	}
	pg_assert_true(strpos(pg_designer_block_css(array('social-hero')), '.pg-social-tile {') !== false, 'the hero gets its tile rule');
	$css = pg_designer_block_css(array('social-feed'));
	pg_assert_true(strpos($css, '.pg-social-tags') !== false && strpos($css, '.pg-social-mosaic') === false, 'a template gets only the rules its blocks need');
}
