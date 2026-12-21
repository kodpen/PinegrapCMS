<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for includes/fn/page_base_version.php: the hash of the stored tree a
 * Page Design Studio tab started from, and when a save is refused because
 * somebody else wrote the page since.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function page_base_version_test_tree($text, $props = array())
{
	return json_encode(array(
		'id'       => 'root',
		'type'     => 'body',
		'props'    => (object)array(),
		'children' => array(array(
			'id'       => 'n1',
			'type'     => 'text',
			'props'    => (object)array_merge(array('text' => $text), $props),
			'children' => array(),
		)),
	));
}

// The same tree hashes the same, whatever escaping or empty-slot form it
// was stored with.
function test_page_base_hash_ignores_encoding()
{
	$a = '{"id":"root","props":{},"children":[{"id":"n1","props":{"text":"Café / bar"}}]}';
	$b = '{"id":"root","props":[],"children":[{"id":"n1","props":{"text":"Café \/ bar"}}]}';

	pg_assert_same(pg_page_base_hash($a), pg_page_base_hash($b));
	pg_assert_same(40, strlen(pg_page_base_hash($a)));
}

// A layout change is a new version.
function test_page_base_hash_sees_layout_change()
{
	pg_assert_true(pg_page_base_hash(page_base_version_test_tree('Old')) !== pg_page_base_hash(page_base_version_test_tree('New')));
}

// A node note written by designer/note_save is not a new version.
function test_page_base_hash_ignores_notes()
{
	$plain = page_base_version_test_tree('Hello');
	$noted = page_base_version_test_tree('Hello', array('_notes' => 'Check this', '_notes_by' => 'ayse', '_notes_at' => 1790000000));

	pg_assert_same(pg_page_base_hash($plain), pg_page_base_hash($noted));
}

// Notes inside nested slots are left out too, not only under children.
function test_page_base_hash_ignores_nested_notes()
{
	$a = '{"id":"w","props":{"slots":{"head":{"id":"h","props":{"text":"x"}}}}}';
	$b = '{"id":"w","props":{"slots":{"head":{"id":"h","props":{"text":"x","_notes":"see"}}}}}';

	pg_assert_same(pg_page_base_hash($a), pg_page_base_hash($b));
}

// No tree and a tree that is not JSON still give a hash to compare.
function test_page_base_hash_empty_and_broken()
{
	pg_assert_same(sha1(''), pg_page_base_hash(''));
	pg_assert_same(sha1('{broken'), pg_page_base_hash('{broken'));
}

// The hash of an already decoded tree is the hash of its JSON, notes,
// escaped keys, empty slots, no tree and broken JSON included.
function test_page_base_hash_decoded_matches_hash()
{
	$cases = array(
		'',
		'   ',
		'{broken',
		'"text"',
		page_base_version_test_tree('Hello'),
		page_base_version_test_tree('Hello', array('_notes' => 'Check this', '_notes_by' => 'ayse')),
		'{"id":"root","props":[],"children":[{"id":"n1","props":{"text":"Café \/ bar"}}]}',
		'{"id":"w","props":{"slots":{"head":{"id":"h","props":{"text":"x","_notes":"see"}}}}}',
		'{"id":"n","props":{"text":"x","\u005fnotes":"escaped key"}}',
		'{"id":"n","props":{"_notes_at":1790000000}}',
	);
	foreach ($cases as $json) {
		pg_assert_same(pg_page_base_hash($json), pg_page_base_hash_decoded($json, json_decode($json, true)), $json);
	}
	// A note under an escaped key is still left out.
	pg_assert_same(
		pg_page_base_hash('{"id":"n","props":{"text":"x"}}'),
		pg_page_base_hash('{"id":"n","props":{"text":"x","\u005fnotes":"escaped key"}}')
	);
}

// Only a tree whose text cannot hold a note prop skips the notes walk.
function test_page_base_may_hold_notes()
{
	pg_assert_false(pg_page_base_may_hold_notes(page_base_version_test_tree('Hello')));
	pg_assert_false(pg_page_base_may_hold_notes(''));
	pg_assert_true(pg_page_base_may_hold_notes('{"props":{"_notes":"x"}}'));
	pg_assert_true(pg_page_base_may_hold_notes('{"props":{"\u005fnotes":"x"}}'));
	pg_assert_true(pg_page_base_may_hold_notes('{"props":{"\U005Fnotes":"x"}}'));
}

// The editor's one decode gives pg_designer_tree_decode()'s tree and
// pg_page_base_hash()'s hash.
function test_designer_screen_page_tree_one_decode()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');

	$json = '{"id":"root","type":"root","props":[],"children":[{"id":"n1","type":"text","props":{"text":"Hi","_bindings":[],"_notes":"see"},"children":[]}]}';
	$got = pg_designer_screen_page_tree($json);
	pg_assert_same(pg_page_base_hash($json), $got['hash']);
	pg_assert_same(json_encode(pg_designer_tree_decode($json)), json_encode($got['tree']));
	// The empty slots reach the editor as objects, the hash reads them as arrays.
	pg_assert_same('{}', json_encode($got['tree']['props']));

	foreach (array('', '{broken') as $bad) {
		$got = pg_designer_screen_page_tree($bad);
		pg_assert_same(null, $got['tree']);
		pg_assert_same(pg_page_base_hash($bad), $got['hash']);
	}
}

// A page written since the tab loaded it is stale; one still as loaded is not.
function test_page_base_is_stale()
{
	$loaded = page_base_version_test_tree('Mine');
	$base   = pg_page_base_hash($loaded);

	pg_assert_false(pg_page_base_is_stale(12, $base, $loaded));
	pg_assert_false(pg_page_base_is_stale(12, strtoupper($base), $loaded));
	pg_assert_true(pg_page_base_is_stale(12, $base, page_base_version_test_tree('Theirs')));
	// A note added meanwhile does not refuse the save.
	pg_assert_false(pg_page_base_is_stale(12, $base, page_base_version_test_tree('Mine', array('_notes' => 'hi'))));
}

// No base sent (an older editor tab, the API), a malformed one or a new page:
// nothing to compare.
function test_page_base_is_stale_without_base()
{
	$stored = page_base_version_test_tree('Theirs');

	pg_assert_false(pg_page_base_is_stale(12, null, $stored));
	pg_assert_false(pg_page_base_is_stale(12, 'not-a-hash', $stored));
	pg_assert_false(pg_page_base_is_stale(0, pg_page_base_hash(''), $stored));
}

// A page deleted or sent to the Recycle Bin since the tab opened it is
// refused whatever its tree says: writing it would pull it out of the bin
// with the tab's folder, or report a page that no longer exists as saved.
function test_page_base_refusal_gone_and_binned()
{
	$loaded = page_base_version_test_tree('Mine');
	$base   = pg_page_base_hash($loaded);

	pg_assert_same('gone', pg_page_base_refusal(12, false, false, $base, ''));
	pg_assert_same('gone', pg_page_base_refusal(12, false, false, pg_page_base_hash(''), ''));
	pg_assert_same('gone', pg_page_base_refusal(12, false, false, null, ''));
	pg_assert_same('binned', pg_page_base_refusal(12, true, true, $base, $loaded));
	pg_assert_same('binned', pg_page_base_refusal(12, true, true, null, $loaded));
}

// A page still there and outside the bin: refused only when written since.
function test_page_base_refusal_stale_or_free()
{
	$loaded = page_base_version_test_tree('Mine');
	$base   = pg_page_base_hash($loaded);

	pg_assert_same('', pg_page_base_refusal(12, true, false, $base, $loaded));
	pg_assert_same('', pg_page_base_refusal(12, true, false, null, page_base_version_test_tree('Theirs')));
	pg_assert_same('stale', pg_page_base_refusal(12, true, false, $base, page_base_version_test_tree('Theirs')));
	// A page the save creates has nothing to compare.
	pg_assert_same('', pg_page_base_refusal(0, false, false, $base, ''));
}
