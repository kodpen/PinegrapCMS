<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site's link into the designer on a record
 * (includes/fn/record_site_link.php): the designer address the site prints,
 * and the record the designer opens from ?record= with "Edit content here".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The designer on the record's page, with the record and the way back.
function test_record_site_designer_url()
{
	pg_assert_same(
		'/software/edit_system_style.php?id=3&page=7&record=42&send_to=%2Fblog%2Fspring-sale%3Fa%3D1',
		pg_rec_site_designer_url('/software/', 3, 7, 42, '/blog/spring-sale?a=1')
	);
	pg_assert_same('/software/edit_system_style.php?id=3&page=7&record=42', pg_rec_site_designer_url('/software/', 3, 7, 42, ''), 'no way back');
	pg_assert_same('', pg_rec_site_designer_url('/software/', 0, 7, 42, ''), 'a page of no design');
	pg_assert_same('', pg_rec_site_designer_url('/software/', 3, 0, 42, ''), 'no page');
	pg_assert_same('', pg_rec_site_designer_url('/software/', 3, 7, 0, ''), 'no record');
}

// The site prints the link only on a page of a visual design the person may edit in the designer.
function test_record_site_link_shown()
{
	pg_assert_true(pg_rec_site_link_shown(true, 3, 'edit'));
	pg_assert_false(pg_rec_site_link_shown(false, 3, 'edit'), 'a classic page');
	pg_assert_false(pg_rec_site_link_shown(true, 0, 'edit'), 'no design');
	pg_assert_false(pg_rec_site_link_shown(true, 3, 'locked'), 'a page the person may not change');
	pg_assert_false(pg_rec_site_link_shown(true, 3, 'hidden'));
}

// The record the designer opens: the page's first form item view of the record's collection, for who may edit it.
function test_record_site_open_record()
{
	$widgets = array(
		array('id' => 70, 'cfg' => array('regionType' => 'form_list_view', 'custom_form_page_id' => 11)),
		array('id' => 71, 'cfg' => array('regionType' => 'form_item_view', 'custom_form_page_id' => 11)),
		array('id' => 72, 'cfg' => array('regionType' => 'form_item_view', 'form_page_id' => 12)),
	);
	$record = array('id' => 42, 'form_page_id' => 11, 'title' => 'Spring <b>sale</b>', 'reference_code' => 'R42');
	$yes = function () { return true; };

	pg_assert_same(
		array('page_id' => 7, 'sid' => 71, 'id' => 42, 'title' => 'Spring sale'),
		pg_rec_site_open_record(7, $widgets, $record, $yes)
	);
	pg_assert_same(
		array('page_id' => 7, 'sid' => 72, 'id' => 9, 'title' => 'R9'),
		pg_rec_site_open_record(7, $widgets, array('id' => 9, 'form_page_id' => 12, 'title' => '', 'reference_code' => 'R9'), $yes),
		'a widget naming its form by form_page_id; the reference code for no title'
	);
	pg_assert_same(null, pg_rec_site_open_record(7, $widgets, array('id' => 5, 'form_page_id' => 13, 'title' => 'X', 'reference_code' => ''), $yes), 'the page shows no record of that collection');
	pg_assert_same(null, pg_rec_site_open_record(7, $widgets, $record, function () { return false; }), 'no right on the record\'s own screen');
	pg_assert_same(null, pg_rec_site_open_record(7, $widgets, null, $yes), 'no such record');
	pg_assert_same(null, pg_rec_site_open_record(0, $widgets, $record, $yes), 'no page open');
	// A collection in the Recycle Bin: the editor's read answers "missing"
	// (pg_rec_edit_item()), so the toast must not offer the record.
	pg_assert_same(null, pg_rec_site_open_record(7, $widgets, array_merge($record, array('binned' => true)), $yes), 'a collection in the Recycle Bin');
	pg_assert_same(
		array('page_id' => 7, 'sid' => 71, 'id' => 42, 'title' => 'Spring sale'),
		pg_rec_site_open_record(7, $widgets, array_merge($record, array('binned' => false)), $yes),
		'a collection outside the bin'
	);
}

// The designer opens records of a collection only: a request, an application or any other submission of
// a plain form keeps the panel's screen, where its status and office fields are.
function test_record_site_record_opens()
{
	pg_assert_true(pg_rec_site_record_opens(array('collection' => '1'), false));
	pg_assert_false(pg_rec_site_record_opens(array('collection' => '0'), false), 'a submission of a plain form');
	pg_assert_false(pg_rec_site_record_opens(array('collection' => '1'), true), 'a collection in the Recycle Bin');
	pg_assert_false(pg_rec_site_record_opens(null, false), 'no such record');

	$fn = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/record_site_link.php');
	$start = strpos($fn, 'function pg_rec_site_record_link(');
	pg_assert_contains('pg_rec_site_record_opens_read($record_id)', substr($fn, $start), 'the site link asks before it names the designer');
}

// The ?record= value: a positive whole number, else none.
function test_record_site_record_param()
{
	pg_assert_same(42, pg_rec_site_record_param('42'));
	pg_assert_same(0, pg_rec_site_record_param('42abc'));
	pg_assert_same(0, pg_rec_site_record_param('-3'));
	pg_assert_same(0, pg_rec_site_record_param(array('1')));
	pg_assert_same(0, pg_rec_site_record_param(null));
}

// The editor reads ?record= into its openRecord setting and opens the record as a "Content" row does.
function test_record_site_designer_wiring()
{
	$screen = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/designer_screen.php');
	pg_assert_contains("'openRecord'    => \$sd_component ? null : pg_rec_site_open_record_read(\$user, \$active_page_id,", $screen);

	$fn = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/record_site_link.php');
	pg_assert_contains("\$record['binned'] = pg_folder_binned((int) \$record['folder_id']);", $fn, 'the read marks a collection in the bin');

	$src = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/style_designer.src.js');
	pg_assert_contains("u.searchParams.delete('record');", $src, 'the parameter leaves the address');
	pg_assert_contains('_pgPagesHost().openRecord(parseInt(r.page_id, 10) || 0, parseInt(r.sid, 10) || 0, parseInt(r.id, 10) || 0', $src);
	// The Preview is a window of its own: it opens from a click on the toast's button, never on load.
	pg_assert_contains("esc(_sdT('Edit this record\\'s content')) + '</button></div>', 'info', 0);", $src);
}

// A design's own Edit button (^^__edit_url^^) gives the record chip's link:
// the designer where the person may change the page there, else the panel.
function test_record_site_edit_url()
{
	$panel = '/software/edit_submitted_form.php?id=42';
	$studio = '/software/edit_system_style.php?id=3&page=7&record=42';
	pg_assert_same($studio, pg_rec_site_edit_url($studio, $panel), 'the designer first');
	pg_assert_same($panel, pg_rec_site_edit_url('', $panel), 'no designer link: the panel screen');
	pg_assert_same('', pg_rec_site_edit_url('', ''), 'no link at all');

	$widgets = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/widgets.php');
	pg_assert_contains("'__edit_url'             => h(\$classic_buttons === null ? pg_rec_site_edit_url(\$designer_url, \$panel_edit_url) : \$classic_buttons['edit_url']),", $widgets, 'the design\'s Edit button follows the record link');
}
