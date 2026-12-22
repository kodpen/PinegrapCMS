<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one page of a bulk page edit (pg_page_bulk_decide(),
 * includes/fn/page_bulk.php): the style only for staff and never on a page
 * the visual editor opens, the SEO stale mark, the sitemap switch by page
 * type and noindex, nofollow kept only with noindex, and the site-search
 * keyword cloud.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_bulk.php');

// A classic standard page in folder 5, in the search and the sitemap.
function page_bulk_test_page($changes = array())
{
	return array_merge(array(
		'page_type' => 'standard',
		'page_folder' => '5',
		'page_search' => '1',
		'sitemap' => '1',
		'noindex' => '0',
		'nofollow' => '0',
		'is_visual' => '0',
	), $changes);
}

function test_page_bulk_style_only_for_staff()
{
	$set = array('style' => '7', 'mobile_style' => '0');

	$staff = pg_page_bulk_decide(page_bulk_test_page(), $set, 2);
	pg_assert_same(array('desktop' => 7, 'mobile' => 0), $staff['styles']);
	pg_assert_same(false, $staff['style_skipped']);

	$user = pg_page_bulk_decide(page_bulk_test_page(), $set, 3);
	pg_assert_same(array(), $user['styles'], 'a role 3 user sets no style');
	pg_assert_same(false, $user['style_skipped'], 'nor is it counted as skipped');
}

function test_page_bulk_visual_page_keeps_its_style()
{
	$decision = pg_page_bulk_decide(page_bulk_test_page(array('is_visual' => '1')), array('style' => '7', 'search' => '0'), 1);

	pg_assert_same(array(), $decision['styles']);
	pg_assert_same(true, $decision['style_skipped']);
	pg_assert_same(array('page_search' => 0), $decision['columns'], 'the rest is still written');
}

function test_page_bulk_stale_when_folder_search_or_sitemap_change()
{
	$page = page_bulk_test_page();

	pg_assert_same(true, pg_page_bulk_decide($page, array('folder' => '9'), 3)['stale'], 'folder');
	pg_assert_same(true, pg_page_bulk_decide($page, array('search' => '0'), 3)['stale'], 'search');
	pg_assert_same(true, pg_page_bulk_decide($page, array('sitemap' => '0'), 3)['stale'], 'sitemap');

	$same = pg_page_bulk_decide($page, array('folder' => '5', 'search' => '1', 'sitemap' => '1'), 3);
	pg_assert_same(array(), $same['columns'], 'unchanged values are not written');
	pg_assert_same(false, $same['stale']);

	$comments = pg_page_bulk_decide($page, array('comments' => '1'), 3);
	pg_assert_same(array('comments' => 1), $comments['columns']);
	pg_assert_same(false, $comments['stale'], 'comments are not scored');
}

function test_page_bulk_sitemap_follows_page_type()
{
	$off = page_bulk_test_page(array('sitemap' => '0'));

	foreach (array('standard', 'catalog detail', 'form item view', 'calendar event view') as $type) {
		$decision = pg_page_bulk_decide(array_merge($off, array('page_type' => $type)), array('sitemap' => '1'), 3);
		pg_assert_same(array('sitemap' => 1), $decision['columns'], $type);
	}

	foreach (array('login', 'error', 'logout', 'registration entrance') as $type) {
		$decision = pg_page_bulk_decide(array_merge($off, array('page_type' => $type)), array('sitemap' => '1'), 3);
		pg_assert_same(array(), $decision['columns'], $type . ' is never switched on');
	}

	$on_login = pg_page_bulk_decide(page_bulk_test_page(array('page_type' => 'login')), array('sitemap' => '0'), 3);
	pg_assert_same(array('sitemap' => 0), $on_login['columns'], 'switching off works for any type');
}

function test_page_bulk_noindex_keeps_page_out_of_sitemap()
{
	$noindex_page = page_bulk_test_page(array('sitemap' => '0', 'noindex' => '1', 'nofollow' => '1'));
	$decision = pg_page_bulk_decide($noindex_page, array('sitemap' => '1'), 3);
	pg_assert_same(array(), $decision['columns'], 'a noindex page is not put in the sitemap');

	$closing = pg_page_bulk_decide(page_bulk_test_page(), array('noindex' => '1', 'nofollow' => '1'), 3);
	pg_assert_same(array('noindex' => 1, 'nofollow' => 1, 'sitemap' => 0), $closing['columns'], 'noindex takes the page out of the sitemap');
	pg_assert_same(true, $closing['stale']);

	$opening = pg_page_bulk_decide($noindex_page, array('noindex' => '0', 'sitemap' => '1'), 3);
	pg_assert_same(array('noindex' => 0, 'nofollow' => 0, 'sitemap' => 1), $opening['columns'], 'nofollow goes with noindex');

	$lone = pg_page_bulk_decide(page_bulk_test_page(), array('nofollow' => '1'), 3);
	pg_assert_same(array(), $lone['columns'], 'nofollow is not stored without noindex');
}

function test_page_bulk_tag_cloud_follows_search_flip()
{
	pg_assert_same('remove', pg_page_bulk_decide(page_bulk_test_page(), array('search' => '0'), 3)['tag_cloud']);
	pg_assert_same('add', pg_page_bulk_decide(page_bulk_test_page(array('page_search' => '0')), array('search' => '1'), 3)['tag_cloud']);
	pg_assert_same('', pg_page_bulk_decide(page_bulk_test_page(), array('search' => '1'), 3)['tag_cloud'], 'no flip');
	pg_assert_same('', pg_page_bulk_decide(page_bulk_test_page(), array('search' => 'x'), 3)['tag_cloud'], 'not a value');
}

// The Modify Selected summary counts what was decided, not what was posted:
// a site map turned on for a noindex page or a type outside the site map, or
// a folder the page is already in, is no change.
function test_page_bulk_tally_counts_only_what_was_decided()
{
	$set = array('folder' => '5', 'sitemap' => '1');
	$tally = array();

	foreach (array(
		page_bulk_test_page(array('sitemap' => '0', 'noindex' => '1')),
		page_bulk_test_page(array('sitemap' => '0', 'page_type' => 'login')),
	) as $page) {
		$tally = pg_page_bulk_tally($tally, $page, $set, pg_page_bulk_decide($page, $set, 2));
	}

	pg_assert_same(0, $tally['pages'], 'nothing was written');
	pg_assert_same(0, $tally['folder']);
	pg_assert_same(0, $tally['sitemap_on']);
	pg_assert_same(1, $tally['sitemap_noindex'], 'the noindex page is named');
	pg_assert_same(1, $tally['sitemap_type'], 'the login page is named');
}

function test_page_bulk_tally_counts_each_change_by_direction()
{
	$tally = array();
	$set = array('folder' => '8', 'search' => '0', 'sitemap' => '1', 'style' => '7');

	foreach (array(
		page_bulk_test_page(array('sitemap' => '0')),
		page_bulk_test_page(array('page_folder' => '8', 'page_search' => '0', 'is_visual' => '1')),
	) as $page) {
		$tally = pg_page_bulk_tally($tally, $page, $set, pg_page_bulk_decide($page, $set, 2));
	}

	pg_assert_same(1, $tally['pages'], 'the second page is already in folder 8, out of search and in the site map');
	pg_assert_same(1, $tally['folder']);
	pg_assert_same(1, $tally['search_off']);
	pg_assert_same(0, $tally['search_on']);
	pg_assert_same(1, $tally['sitemap_on']);
	pg_assert_same(1, $tally['style_desktop']);
	pg_assert_same(0, $tally['style_mobile']);
	pg_assert_same(1, $tally['style_skipped']);
	pg_assert_same(0, $tally['sitemap_noindex'] + $tally['sitemap_type'], 'a page already in the site map is no refusal');
}

// A move target must be a folder that exists, outside the Recycle Bin and
// outside the Workspace (the page folder picker leaves both out).
function test_page_bulk_folder_target()
{
	$rows = array(
		1 => array('folder_id' => 1, 'folder_parent' => 0),
		2 => array('folder_id' => 2, 'folder_parent' => 1),
		3 => array('folder_id' => 3, 'folder_parent' => 2),
		4 => array('folder_id' => 4, 'folder_parent' => 1),
		5 => array('folder_id' => 5, 'folder_parent' => 4),
		6 => array('folder_id' => 6, 'folder_parent' => 1),
	);

	pg_assert_true(pg_page_bulk_folder_ok(6, $rows, 2, 4), 'an ordinary folder');
	pg_assert_true(pg_page_bulk_folder_ok('6', $rows, 0, 0), 'no Workspace, no bin');
	pg_assert_false(pg_page_bulk_folder_ok(999999, $rows, 2, 4), 'no such folder');
	pg_assert_false(pg_page_bulk_folder_ok(0, $rows, 2, 4), 'nothing chosen');
	pg_assert_false(pg_page_bulk_folder_ok(4, $rows, 2, 4), 'the Recycle Bin');
	pg_assert_false(pg_page_bulk_folder_ok(5, $rows, 2, 4), 'a folder in the bin');
	pg_assert_false(pg_page_bulk_folder_ok(2, $rows, 2, 4), 'the Workspace');
	pg_assert_false(pg_page_bulk_folder_ok(3, $rows, 2, 4), 'a folder below the Workspace');
}

// A draft leaves the Drafts folder only through Publish in the Page Design
// Studio, past its approval, experiment and bundle holds: a bulk move keeps
// it where it is and says so, and the Drafts folder is no move target.
function test_page_bulk_draft_keeps_its_folder()
{
	$draft = page_bulk_test_page(array('page_folder' => '9', 'is_draft' => '1'));
	$set = array('folder' => '6', 'search' => '0');
	$decision = pg_page_bulk_decide($draft, $set, 2);

	pg_assert_same(array('page_search' => 0), $decision['columns'], 'the draft is not moved, the rest is written');
	pg_assert_same(true, $decision['folder_skipped']);

	$tally = pg_page_bulk_tally(array(), $draft, $set, $decision);
	pg_assert_same(0, $tally['folder']);
	pg_assert_same(1, $tally['folder_draft'], 'the draft is named as left alone');

	$live = pg_page_bulk_decide(page_bulk_test_page(), $set, 2);
	pg_assert_same(6, $live['columns']['page_folder'], 'a live page moves');
	pg_assert_same(false, $live['folder_skipped']);

	$rows = array(
		1 => array('folder_id' => 1, 'folder_parent' => 0),
		6 => array('folder_id' => 6, 'folder_parent' => 1),
		9 => array('folder_id' => 9, 'folder_parent' => 1),
	);
	pg_assert_false(pg_page_bulk_folder_ok(9, $rows, 0, 0, 9), 'the Drafts folder is no move target');
	pg_assert_true(pg_page_bulk_folder_ok(6, $rows, 0, 0, 9), 'another folder is');
}

function test_page_bulk_binned_page_keeps_its_folder()
{
	$binned = page_bulk_test_page(array('page_folder' => '4', 'is_binned' => '1'));
	$set = array('folder' => '6', 'search' => '0');
	$decision = pg_page_bulk_decide($binned, $set, 2);
	$tally = pg_page_bulk_tally(array(), $binned, $set, $decision);

	pg_assert_same(array('page_search' => 0), $decision['columns'], 'the page stays in the bin, the rest is written');
	pg_assert_same(0, $tally['folder'], 'no move is counted');
	pg_assert_same(0, $tally['folder_draft'], 'it is not told as a draft');
	pg_assert_same(1, $tally['folder_binned']);
	pg_assert_contains('Recycle Bin', implode(' ', pg_page_bulk_left_alone($tally)), 'the notice says why');
}

// A style the page already has is no change: not written, not counted, no
// SEO stale mark and no new Last Modified. Only where the caller read the
// stored styles of the place it writes to (the page, or the preview).
function test_page_bulk_same_style_is_no_change()
{
	$page = page_bulk_test_page(array('stored_styles' => array('desktop' => 7, 'mobile' => 0)));
	$set = array('style' => '7', 'mobile_style' => '0');
	$decision = pg_page_bulk_decide($page, $set, 1);

	pg_assert_same(array(), $decision['styles'], 'both styles are already set');

	$tally = pg_page_bulk_tally(array(), $page, $set, $decision);
	pg_assert_same(0, $tally['pages']);
	pg_assert_same(0, $tally['style_desktop']);

	$other = pg_page_bulk_decide($page, array('style' => '8', 'mobile_style' => '0'), 1);
	pg_assert_same(array('desktop' => 8), $other['styles'], 'only the style that changes is written');

	$unread = pg_page_bulk_decide(page_bulk_test_page(), $set, 1);
	pg_assert_same(array('desktop' => 7, 'mobile' => 0), $unread['styles'], 'without the stored styles every asked style is written');
}

// Comments the page already has are no change: the File Manager panel's
// Comments switch set to the stored value writes nothing, so the page is
// not counted, audited or given a new Last Modified.
function test_page_bulk_same_comments_is_no_change()
{
	$page = page_bulk_test_page(array('comments' => '1'));

	pg_assert_same(array(), pg_page_bulk_decide($page, array('comments' => '1'), 2)['columns'], 'already on');
	pg_assert_same(array('comments' => 0), pg_page_bulk_decide($page, array('comments' => '0'), 2)['columns'], 'turned off');

	$tally = pg_page_bulk_tally(array(), $page, array('comments' => '1'), pg_page_bulk_decide($page, array('comments' => '1'), 2));
	pg_assert_same(0, $tally['pages'], 'not counted as changed');
}

// The sentences both bulk edits add for what they left alone, one per
// reason that met at least one page.
function test_page_bulk_left_alone_names_each_reason()
{
	pg_assert_same(array(), pg_page_bulk_left_alone(pg_page_bulk_tally_start()), 'nothing left alone');

	$tally = array_merge(pg_page_bulk_tally_start(), array('style_skipped' => 2, 'sitemap_noindex' => 1));
	$notes = pg_page_bulk_left_alone($tally);

	pg_assert_same(2, count($notes));
	pg_assert_contains('The style was left alone on 2 of them', $notes[0]);
	pg_assert_contains('sitemap.xml was left alone on 1 of the selected pages.', $notes[1]);
	pg_assert_contains('closed to search engines', $notes[1]);

	$all = array_merge(pg_page_bulk_tally_start(), array('folder_draft' => 1, 'style_skipped' => 1, 'sitemap_noindex' => 1, 'sitemap_type' => 3));
	pg_assert_same(4, count(pg_page_bulk_left_alone($all)), 'one sentence a reason');
}
