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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_save_pages.php');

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

/**
 * The settings of a page as the editor holds them.
 */
function page_base_version_test_settings($over = array())
{
	return array_merge(array(
		'page_name'            => 'offer',
		'page_folder'          => 1,
		'page_draft'           => 0,
		'page_title'           => 'Offer',
		'page_search'          => 1,
		'page_search_keywords' => 'tea,cup',
		'page_publish_at'      => '',
		'page_unpublish_at'    => '',
		'pg_comments_message'  => "One\nTwo",
		'ai_fields'            => array(),
	), $over);
}

// The base carries the settings behind the tree hash; the tree is still
// compared by its own part, and a bare hash is still a base.
function test_page_base_with_settings_keeps_the_tree_check()
{
	$tree = page_base_version_test_tree('Hello');
	$base = pg_page_base_with_settings(pg_page_base_hash($tree), page_base_version_test_settings());

	pg_assert_same(false, pg_page_base_is_stale(5, $base, $tree));
	pg_assert_same(true, pg_page_base_is_stale(5, $base, page_base_version_test_tree('Other')));
	pg_assert_same(true, pg_page_base_is_stale(5, pg_page_base_hash($tree), page_base_version_test_tree('Other')));
	pg_assert_same(array(), pg_page_base_settings_read(pg_page_base_hash($tree)));
	pg_assert_same(array(), pg_page_base_settings_read(null));
}

// A colleague renamed the page and took it out of the search; the tab
// changed only the title. All three stay, and the two kept are named.
function test_page_base_settings_keep_what_the_tab_did_not_change()
{
	$open   = page_base_version_test_settings();
	$base   = pg_page_base_with_settings(sha1(''), $open);
	$stored = page_base_version_test_settings(array('page_name' => 'offer-2027', 'page_search' => 0));
	$posted = page_base_version_test_settings(array('page_title' => 'New title', 'page_folder' => '1', 'pg_comments_message' => "One\r\nTwo", 'page_search_keywords' => 'tea, cup'));

	$merged = pg_page_base_settings_merge($posted, $base, $stored);

	pg_assert_same('offer-2027', $merged['page']['page_name']);
	pg_assert_same(0, $merged['page']['page_search']);
	pg_assert_same('New title', $merged['page']['page_title']);
	pg_assert_same(array('page_name', 'page_search'), $merged['kept']);
	pg_assert_same(array(), $merged['replaced']);
	pg_assert_same('', $merged['live']);
}

// A setting both changed takes the tab's value and is named; the same
// change made twice is no difference.
function test_page_base_settings_changed_by_both()
{
	$base   = pg_page_base_with_settings(sha1(''), page_base_version_test_settings());
	$stored = page_base_version_test_settings(array('page_title' => 'Theirs', 'page_name' => 'same'));
	$posted = page_base_version_test_settings(array('page_title' => 'Mine', 'page_name' => 'same'));

	$merged = pg_page_base_settings_merge($posted, $base, $stored);

	pg_assert_same('Mine', $merged['page']['page_title']);
	pg_assert_same(array(), $merged['kept']);
	pg_assert_same(array('page_title'), $merged['replaced']);
}

// Without settings in the base (the API, an editor open since before) the
// posted page is taken as it is.
function test_page_base_settings_without_a_base()
{
	$posted = page_base_version_test_settings();
	$merged = pg_page_base_settings_merge($posted, sha1(''), page_base_version_test_settings(array('page_name' => 'other')));

	pg_assert_same($posted, $merged['page']);
	pg_assert_same(array(), $merged['kept']);
}

// A draft put on the site meanwhile: the tab's draft save would write
// unfinished edits onto the site, so it is refused; Publish goes through.
function test_page_base_settings_draft_that_went_live()
{
	$base   = pg_page_base_with_settings(sha1(''), page_base_version_test_settings(array('page_draft' => 1, 'page_publish_at' => '2027-01-05T08:00')));
	$stored = page_base_version_test_settings();

	$saved = pg_page_base_settings_merge(page_base_version_test_settings(array('page_draft' => 1, 'page_publish_at' => '2027-01-05T08:00')), $base, $stored);
	pg_assert_same('published', $saved['live']);

	$published = pg_page_base_settings_merge(page_base_version_test_settings(array('page_draft' => 0, 'page_publish_at' => '2027-01-05T08:00')), $base, $stored);
	pg_assert_same('', $published['live']);
	pg_assert_same(0, $published['page']['page_draft']);
	pg_assert_same('', $published['page']['page_publish_at']);
}

// A page taken off the site meanwhile stays off.
function test_page_base_settings_page_taken_off()
{
	$base   = pg_page_base_with_settings(sha1(''), page_base_version_test_settings());
	$merged = pg_page_base_settings_merge(page_base_version_test_settings(), $base, page_base_version_test_settings(array('page_draft' => 1)));

	pg_assert_same(1, $merged['page']['page_draft']);
	pg_assert_same('off', $merged['live']);
	pg_assert_same(array(), $merged['kept']);
}

// After a save the tab still holds its own values: what was kept or cleaned
// by the save is not said again, nor written back, by the next one.
function test_page_base_settings_after_the_save()
{
	$tab    = page_base_version_test_settings(array('page_title' => ' Offer '));
	$stored = page_base_version_test_settings(array('page_name' => 'offer-2027', 'page_draft' => 1));
	$base   = pg_page_base_with_settings(sha1(''), $tab, $stored);

	// The tab takes the draft state and the times from the reply.
	$next = pg_page_base_settings_merge(array_merge($tab, array('page_draft' => 1)), $base, $stored);

	pg_assert_same('offer-2027', $next['page']['page_name']);
	pg_assert_same(1, $next['page']['page_draft']);
	pg_assert_same(array(), $next['kept']);
	pg_assert_same(array(), $next['replaced']);
	pg_assert_same('', $next['live']);
}

// A title kept from the stored page keeps the stored AI mark, not the tab's.
function test_page_base_settings_ai_mark_follows_the_text()
{
	$base   = pg_page_base_with_settings(sha1(''), page_base_version_test_settings(array('ai_fields' => array('page_title'))));
	$stored = page_base_version_test_settings(array('page_title' => 'Corrected'));
	$posted = page_base_version_test_settings(array('ai_fields' => array('page_title', 'page_meta_description')));

	$merged = pg_page_base_settings_merge($posted, $base, $stored);

	pg_assert_same(array('page_meta_description'), $merged['page']['ai_fields']);
}

// A page the save was told to leave as it is, written all the same because
// the design-wide body classes move onto every page: its settings are the
// stored ones, not the ones that wait in the tab, and it is not renamed.
function test_page_base_settings_of_a_page_left_as_stored()
{
	$stored = page_base_version_test_settings(array('page_home' => 1, 'ai_fields' => array('page_title')));
	$tab = page_base_version_test_settings(array('page_name' => 'offer-new', 'page_title' => 'Waiting', 'page_draft' => 1, 'page_publish_at' => '2027-01-01T10:00',
		'page_home' => 0, 'page_name_redirect' => 1)) + array('key' => 'p5', 'page_id' => 5);
	$got = pg_page_base_settings_stored($tab, $stored);

	pg_assert_same($stored + array('key' => 'p5', 'page_id' => 5), array_intersect_key($got, $stored) + array('key' => $got['key'], 'page_id' => $got['page_id']));
	pg_assert_true(!isset($got['page_name_redirect']), 'no rename is written');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_contains('pg_page_base_settings_stored($pages[$pi], $left_stored[$upid])', $screen, 'the save asks it');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("if (p && typeof m.publish_at !== 'undefined' && !_pgSaveHold[p.key]) {", $js, 'the times chosen in a held tab stay');
}
