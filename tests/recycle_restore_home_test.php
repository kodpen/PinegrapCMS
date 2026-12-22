<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a restore says about the home page and taken folder names
 * (includes/explorer/recycle_names.php, includes/explorer/handle_recycle.php):
 * the bin record keeps the pages that lost the home flag on the way in, the
 * restore offers the flag back without moving it, a folder renamed to "[1]"
 * names the folder holding its name, and "Take off the site" names the home
 * page that stays.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_home.php');

// The mark joins whatever else the record keeps, once per page; a record
// without one, or with broken JSON, keeps no page.
function test_recycle_home_mark_data()
{
	pg_assert_same(array(), pg_recycle_home_marks(null), 'no data');
	pg_assert_same(array(), pg_recycle_home_marks('{broken'), 'broken JSON');
	pg_assert_same(array(), pg_recycle_home_marks('{"was_home":"7"}'), 'not a list');
	pg_assert_same(array(7, 9), pg_recycle_home_marks('{"was_home":[7,"9",7,0,-3]}'), 'ids, each once');

	$data = pg_recycle_home_mark_data('', array(7));
	pg_assert_same(array(7), pg_recycle_home_marks($data), 'kept');

	$data = pg_recycle_home_mark_data('{"style":{"style_id":3},"was_home":[7]}', array(7, 12));
	$decoded = json_decode($data, true);
	pg_assert_same(array('style_id' => 3), $decoded['style'], 'other keys stay');
	pg_assert_same(array(7, 12), $decoded['was_home'], 'merged once');
}

// drop_home's pages wait for the next bin record and are taken once.
function test_recycle_home_pending_taken_once()
{
	pg_recycle_home_pending(array(), true);
	pg_recycle_home_pending(array(5, '5', 0));
	pg_assert_same(array(5), pg_recycle_home_pending(), 'waiting');
	pg_assert_same(array(5), pg_recycle_home_pending(array(), true), 'taken');
	pg_assert_same(array(), pg_recycle_home_pending(array(), true), 'gone after');
}

// Every way a page goes into the bin keeps the mark in its record right
// after writing it; drop_home remembers the pages before it clears them.
function test_recycle_home_mark_kept_on_every_path()
{
	$names = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_names.php');
	$drop = substr($names, strpos($names, 'function pg_recycle_drop_home('));
	pg_assert_true(strpos($drop, 'pg_recycle_home_pending(') < strpos($drop, "UPDATE page SET page_home = 'no'"), 'remembered before cleared');

	$paths = array(
		'/includes/explorer/handle_recycle.php' => 'pg_recycle_keep_home_mark($item_kind, $item_id);',
		'/includes/explorer/recycle_pages_styles.php' => "pg_recycle_keep_home_mark('page', \$page['page_id']);",
		'/includes/fn/designer.php' => "pg_recycle_keep_home_mark('page', \$pid);",
		'/includes/api/resources/pages.php' => "pg_recycle_keep_home_mark('page', \$id);",
		'/includes/workspace/changes.php' => "pg_recycle_keep_home_mark('page', \$id);",
	);

	foreach ($paths as $file => $call) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
		$at = strpos($source, $call);
		pg_assert_true($at !== false, $file . ' keeps the mark');
		$insert = strrpos(substr($source, 0, (int) $at), 'INSERT INTO recycle_bin');
		pg_assert_true(($insert !== false) && (($at - $insert) < 700), $file . ' right after the record');
	}
}

// The offer: a marked page back out of the bin that is not the home page;
// none when it is already, a page in the Drafts folder is skipped.
function test_explorer_pick_home_offer()
{
	$current = array('page_id' => 40, 'page_name' => 'ana-sayfa');
	$pages = array(
		array('page_id' => 3, 'page_name' => 'draft-home', 'page_folder' => 8, 'page_home' => 'no'),
		array('page_id' => 4, 'page_name' => 'anasayfa', 'page_folder' => 2, 'page_home' => 'no'),
	);

	pg_assert_same(array('id' => 4, 'name' => 'anasayfa', 'current' => 'ana-sayfa'), pg_explorer_pick_home_offer($pages, $current, array(8)), 'offered');
	pg_assert_same(array('id' => 4, 'name' => 'anasayfa', 'current' => ''), pg_explorer_pick_home_offer(array($pages[1]), null, array()), 'no home page now');
	pg_assert_same(null, pg_explorer_pick_home_offer(array($pages[0]), $current, array(8)), 'drafts folder');
	pg_assert_same(null, pg_explorer_pick_home_offer(array(), $current, array()), 'nothing marked');

	$home = array(array('page_id' => 4, 'page_name' => 'anasayfa', 'page_folder' => 2, 'page_home' => 'yes'));
	pg_assert_same(null, pg_explorer_pick_home_offer($home, $home[0], array()), 'already the home page');

	pg_assert_same('anasayfa was the home page; the home page now is ana-sayfa.', pg_explorer_restore_home_note(array('id' => 4, 'name' => 'anasayfa', 'current' => 'ana-sayfa')), 'note');
	pg_assert_same('anasayfa was the home page; the site has no home page now.', pg_explorer_restore_home_note(array('id' => 4, 'name' => 'anasayfa', 'current' => '')), 'note, no home');
}

// The restore never moves the flag; only explorer_make_home does, through
// the one claim every other save uses.
function test_explorer_restore_does_not_move_home()
{
	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_recycle.php');
	$start = strpos($handler, 'function pg_explorer_handle_recycle_restore(');
	$restore = substr($handler, $start, strpos($handler, 'function pg_explorer_name_holder(') - $start);

	pg_assert_false(strpos($restore, 'pg_page_home_claim') !== false, 'restore claims nothing');
	pg_assert_false(strpos($restore, "page_home = 'yes'") !== false, 'restore writes no flag');
	pg_assert_contains("'home_offer' =>", $restore, 'offer in the answer');
	pg_assert_contains('pg_recycle_home_marks($entry[\'item_data\'] ?? \'\')', $restore, 'marks read from the record');
	pg_assert_contains('(pg_recycle_style_ready() ? ", item_data" : "")', $restore, 'column read only when it exists');

	$make = substr($handler, strpos($handler, 'function pg_explorer_handle_make_home('));
	pg_assert_contains('pg_page_home_claim($page_id);', $make, 'claim on the press');
	pg_assert_contains("((int) \$user['role'] >= 3)", $make, 'role checked');
	pg_assert_contains('check_edit_access($page[\'page_folder\'])', $make, 'folder access checked');

	$explorer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	pg_assert_contains("case 'explorer_make_home':\n            pg_explorer_handle_make_home(\$type, \$request, \$user);", $explorer, 'dispatched');
	pg_assert_contains("case 'explorer_make_home':", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/explorer.php'), 'routed');
	pg_assert_contains("'explorer_make_home'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/page_cache.php'), 'clears the page cache');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	pg_assert_contains("api({ type: 'explorer_make_home', page_id: offer.id }", $screen, 'button sends it');
}

// The holder's path below the root, archived when it or a parent is.
function test_explorer_holder_entry()
{
	$all = array(
		1 => array('folder_id' => 1, 'folder_name' => 'Root', 'folder_parent' => 0, 'folder_archived' => 0),
		2 => array('folder_id' => 2, 'folder_name' => 'pinegrap_hello', 'folder_parent' => 1, 'folder_archived' => 0),
		3 => array('folder_id' => 3, 'folder_name' => 'public', 'folder_parent' => 2, 'folder_archived' => 0),
		4 => array('folder_id' => 4, 'folder_name' => 'old', 'folder_parent' => 1, 'folder_archived' => 1),
		5 => array('folder_id' => 5, 'folder_name' => 'private', 'folder_parent' => 4, 'folder_archived' => 0),
	);

	pg_assert_same(array('id' => 3, 'path' => 'pinegrap_hello / public', 'archived' => false, 'visible' => true), pg_explorer_holder_entry($all, 3, 1, true), 'path');
	pg_assert_same(array('id' => 5, 'path' => 'old / private', 'archived' => true, 'visible' => false), pg_explorer_holder_entry($all, 5, 1, false), 'archived parent');
	pg_assert_same(null, pg_explorer_holder_entry($all, 99, 1, true), 'gone');

	$loop = array(6 => array('folder_id' => 6, 'folder_name' => 'a', 'folder_parent' => 7, 'folder_archived' => 0), 7 => array('folder_id' => 7, 'folder_name' => 'b', 'folder_parent' => 6, 'folder_archived' => 0));
	pg_assert_same('b / a', pg_explorer_holder_entry($loop, 6, 1, true)['path'], 'a loop ends');

	pg_assert_same('The name public is held by the folder pinegrap_hello / public.', pg_explorer_restore_holder_note('public', pg_explorer_holder_entry($all, 3, 1, true)), 'note');
	pg_assert_same('The name private is held by the archived folder old / private.', pg_explorer_restore_holder_note('private', pg_explorer_holder_entry($all, 5, 1, true)), 'archived note');
	pg_assert_same('The name public is held by the folder pinegrap_hello / public, which you cannot open in the File Manager.', pg_explorer_restore_holder_note('public', pg_explorer_holder_entry($all, 3, 1, false)), 'hidden note');
}

// "Take off the site" names the home page that stays.
function test_designer_home_stays_note()
{
	pg_assert_same('The home page ana-sayfa stays on the site and the site root still opens it.', pg_designer_home_stays_note(array('ana-sayfa')), 'named');
	pg_assert_same('The home page stays on the site.', pg_designer_home_stays_note(array()), 'no name');
	pg_assert_contains("pg_designer_home_stays_note(\$dp['home_names'])", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/designer.php'), 'used by design_publish');
}
