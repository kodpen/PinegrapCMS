<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the starter design's blog players: a post about a Vimeo, a YouTube
 * or a SoundCloud player keeps only the ID in a field of Blog Form, and the
 * list and post layouts hold the frame. Rich text shown on the site keeps no
 * iframe, so a frame typed into the Media field is never seen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/starter_dump.php');

// The dump's text, read once.
function starter_blog_players_dump()
{
	static $sql = null;

	if ($sql === null) {
		$sql = (string) file_get_contents(pg_test_starter_path('english_default', 'sql.sql'));
	}

	return $sql;
}

// The layouts of $table that draw a post's media, unescaped, by "page/collection".
function starter_blog_players_layouts($table)
{
	preg_match('/^INSERT INTO `' . $table . '` VALUES (.*);\r?$/m', starter_blog_players_dump(), $insert);
	preg_match_all("/\((\d+),(\d+),(\d+),'((?:[^'\\\\]|\\\\.)*)'/", $insert[1], $rows, PREG_SET_ORDER);

	$layouts = array();
	foreach ($rows as $row) {
		if (strpos($row[4], '^^media^^') !== false) {
			$layouts[$row[2] . '/' . $row[1]] = stripcslashes($row[4]);
		}
	}

	return $layouts;
}

function test_starter_blog_form_has_the_player_fields()
{
	foreach (array('vimeo-id', 'youtube-id', 'soundcloud-id') as $name) {
		pg_assert_same(1, preg_match_all("/\(\d+,313,'" . $name . "','[^']+','text box',\d+,0,/", starter_blog_players_dump()), $name . ' is an optional text box of Blog Form');
	}

	pg_assert_same(1, preg_match("/\(293,313,'media','[^']*','text area',1,0,/", starter_blog_players_dump()), 'Media is optional');
}

function test_starter_blog_posts_hold_ids_and_no_frame()
{
	$sql = starter_blog_players_dump();
	preg_match('/^INSERT INTO `form_data` VALUES .*$/m', $sql, $insert);
	pg_assert_same(false, stripos($insert[0], '<iframe'), 'no submitted form keeps a frame');

	$posts = array(
		593 => array('soundcloud-id', '242059089'),
		595 => array('vimeo-id', '32944253'),
		597 => array('youtube-id', 'MKWWhf8RAV8'),
		598 => array('vimeo-id', '20534171'),
		599 => array('vimeo-id', '35616659'),
		600 => array('youtube-id', 'A3PDXmYoF5U'),
	);

	foreach ($posts as $form_id => $post) {
		preg_match("/\((\d+),313,'" . $post[0] . "'/", $sql, $field);
		pg_assert_contains(',' . $form_id . ',' . $field[1] . ",'" . $post[1] . "',0,0,0,0,'" . $post[0] . "','standard',0)", $insert[0], 'post ' . $form_id);
	}
}

function test_starter_blog_layouts_draw_each_player_outside_a_link()
{
	$lists = starter_blog_players_layouts('form_list_view_pages');
	$items = starter_blog_players_layouts('form_item_view_pages');
	pg_assert_same(10, count($lists), 'five lists, each in two collections');
	pg_assert_same(4, count($items), 'two post pages, each in two collections');

	$frames = array(
		'vimeo-id' => 'https://player.vimeo.com/video/^^vimeo-id^^',
		'youtube-id' => 'https://www.youtube.com/embed/^^youtube-id^^',
		'soundcloud-id' => 'https://w.soundcloud.com/player/?url=https%3A//api.soundcloud.com/tracks/^^soundcloud-id^^',
	);

	foreach (array_merge($lists, $items) as $page => $layout) {
		$without_links = preg_replace('/<a\b.*?<\/a>/s', '', $layout);

		// The expression the pages read a conditional block with.
		preg_match_all('/\[\[(.*?\^\^(.*?)\^\^.*?)(\|\|(.*?))?\]\]/si', $without_links, $blocks, PREG_SET_ORDER);
		$found = array();
		foreach ($blocks as $block) {
			$found[$block[2]] = $block[1];
		}

		foreach ($frames as $name => $src) {
			pg_assert_true(isset($found[$name]), $page . ': a block that ' . $name . ' decides');
			pg_assert_contains('src="' . $src, $found[$name], $page . ': the frame of ' . $name);
			pg_assert_contains('title="^^title^^"', $found[$name], $page . ': the frame of ' . $name . ' has a name');
		}
	}
}

// The video gallery holds many players on one page: each is named after its
// video and fetched only as the visitor comes near it.
function test_starter_video_gallery_players_are_named_and_wait()
{
	preg_match_all('/<iframe[^>]*(?:youtube|vimeo)-id\^\^[^>]*>/', stripcslashes(starter_blog_players_dump()), $frames);
	pg_assert_same(36, count($frames[0]), 'the blog\'s and the video gallery\'s frames');

	foreach ($frames[0] as $frame) {
		pg_assert_contains('title="^^title^^"', $frame);
		pg_assert_contains('loading="lazy"', $frame);
		pg_assert_contains('allow="fullscreen; picture-in-picture"', $frame);
	}
}
