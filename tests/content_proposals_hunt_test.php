<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in waiting content changes
 * (includes/fn/content_proposals.php): the small image Compare draws only
 * for the site's own files, a placed component's values kept with the
 * change, take back after a save that tidies a setting, and Apply or
 * Dismiss pressed twice or together.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');

// A browser reads a backslash as a slash and drops tabs and line breaks from
// an address, so each of these loads a picture from another host.
function test_content_proposals_local_picture_other_host_spellings()
{
	foreach (array('/\\evil.example/a.png', '\\\\evil.example/a.png', '\\/evil.example/a.png', "/\t/evil.example/a.png",
		"/\n/evil.example/a.png", "\t//evil.example/a.png", "java\tscript:alert(1)") as $src) {
		pg_assert_false(pg_content_proposals_local_picture($src), 'refused: ' . json_encode($src));
	}

	pg_assert_true(pg_content_proposals_local_picture('/files/a\\b.png'), 'a backslash further on stays a path');
	pg_assert_true(pg_content_proposals_local_picture('/files/team.jpg'), 'a path of the site');
}

// A page with a placed shared component whose open fields this place fills.
function _content_proposals_hunt_place_tree($place)
{
	$props = array('ref' => 3);

	if ($place !== null) {
		$props['_place'] = $place;
	}

	return array('type' => 'root', 'props' => array(), 'children' => array(
		array('_id' => 'n1', 'type' => 'content', 'props' => array('contentType' => 'heading', 'text' => 'Welcome'), 'children' => array()),
		array('_id' => 'n6', 'type' => 'shared_ref', 'props' => $props, 'children' => array()),
	));
}

// "This place" values a content editor may change (_pg_dm_take_place()) are
// kept with the change and put on the page by Apply; before, the walk left
// every shared_ref out, the save said nothing and the values were lost.
function test_content_proposals_place_values_kept_and_applied()
{
	$stored = _content_proposals_hunt_place_tree(array('f1' => 'Old offer'));
	$merged = _content_proposals_hunt_place_tree(array('f1' => 'New offer', 'f2' => false));

	$ops = pg_content_proposals_ops($stored, $merged, array(), array());

	pg_assert_same(array(array('op' => 'place', 'node' => 'n6', 'place' => array('f1' => 'New offer', 'f2' => false), 'was' => array('f1' => 'Old offer'))), $ops);

	$applied = pg_content_proposals_apply_ops($stored, array(), $ops);
	pg_assert_true($applied['ok'], 'applied');
	pg_assert_same($merged, $applied['tree'], 'the place as the editor saved it');

	// Reset to the component: the values go, the reference stays.
	$reset = pg_content_proposals_ops($stored, _content_proposals_hunt_place_tree(null), array(), array());
	pg_assert_same(array(array('op' => 'place', 'node' => 'n6', 'place' => array(), 'was' => array('f1' => 'Old offer'))), $reset);
	$applied = pg_content_proposals_apply_ops($stored, array(), $reset);
	pg_assert_same(_content_proposals_hunt_place_tree(null), $applied['tree'], 'reset');

	// A designer changed the place since: stale.
	$later = _content_proposals_hunt_place_tree(array('f1' => 'Designer offer'));
	pg_assert_same('changed', pg_content_proposals_apply_ops($later, array(), $ops)['error'], 'changed since');

	// The component's reference is never the change's to write.
	$moved = $merged;
	$moved['children'][1]['props']['ref'] = 9;
	pg_assert_same(array('f1' => 'New offer', 'f2' => false), pg_content_proposals_ops($stored, $moved, array(), array())[0]['place']);
	pg_assert_same(3, pg_content_proposals_apply_ops($stored, array(), $ops)['tree']['children'][1]['props']['ref'], 'reference as stored');
}

// Compare names a place's values in words: a text as typed, a hidden
// element, a picture by its address.
function test_content_proposals_place_text()
{
	pg_assert_same('New offer · Hidden · /a.jpg', pg_content_proposals_place_text(array('f1' => 'New offer', 'f2' => false, 'f3' => array('src' => '/a.jpg', 'alt' => 'A'))));
	pg_assert_same('', pg_content_proposals_place_text(array()));
	pg_assert_contains("\$name === 'place'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/content_changes.php'), 'Compare shows the line');
}

// The save tidies some settings as it writes them (a comment label or a
// notification address trimmed, meta tags normalized), so right after an
// apply the page holds the tidied value, not the one the change carried.
// Take back compares with what the apply left, kept in the change's steps;
// before, it answered "saved again" with nobody having saved.
function test_content_proposals_take_back_after_tidied_setting()
{
	$ops = pg_content_proposals_ops(null, null, array('pg_comments_label' => 'Comments'), array('pg_comments_label' => 'Reviews '));
	$steps = pg_content_proposals_steps_after('{"lines":["fields: pg_comments_label"],"revision_no":4}', $ops,
		array('pg_comments_label' => 'Reviews', 'page_title' => 'Not the change\'s'));

	pg_assert_same(array('lines' => array('fields: pg_comments_label'), 'revision_no' => 4, 'after_fields' => array('pg_comments_label' => 'Reviews')),
		json_decode($steps, true), 'only the settings the change wrote');

	$row = array('status' => 'applied', 'applied_to' => 'page', 'before_tree' => '{}', 'decided_by' => 5, 'after_hash' => 'abc',
		'ops' => (string) json_encode($ops), 'steps' => $steps);

	pg_assert_same('', pg_content_proposals_revert_check($row, 5, 'abc', array('pg_comments_label' => 'Reviews')), 'as the apply left it');
	pg_assert_same('saved', pg_content_proposals_revert_check($row, 5, 'abc', array('pg_comments_label' => 'Guestbook')), 'changed since');

	// A change applied before the values were kept compares with its own.
	$row['steps'] = '{"revision_no":4}';
	pg_assert_same('', pg_content_proposals_revert_check($row, 5, 'abc', array('pg_comments_label' => 'Reviews ')), 'older change');

	$module = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');
	pg_assert_contains('pg_content_proposals_steps_after(pg_content_proposals_steps_revision(', $module, 'Apply keeps what it left');
}
