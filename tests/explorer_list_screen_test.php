<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source checks for the File Manager's list screen (view_folders.php) on a
 * phone and in the Recycle Bin: the open folder's name in the location bar,
 * the count badges of the tools row, the bin's Empty button and its empty
 * note. A unit test cannot measure the layout, so these pin the source.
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

function explorer_list_screen_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
}

// The body of one function in the screen's script, from its declaration to
// the next function declared at the same indent.
function explorer_list_screen_function($name)
{
	$source = explorer_list_screen_source();
	$start = strpos($source, "\n    function " . $name . '(');
	if ($start === false) {
		return '';
	}
	$end = strpos($source, "\n    function ", $start + 1);

	return $end === false ? substr($source, $start) : substr($source, $start, $end - $start);
}

// On a phone the bar is about 180 px wide: the open folder's name did not fit
// beside "...", so the bar was scrolled to its end, cutting the name at its
// start ("m Sayfalar ve Dosyalar") and the "..." menu out of sight.
function test_explorer_list_screen_open_folder_name_is_cut_at_its_end()
{
	$source = explorer_list_screen_source();

	pg_assert_contains(
		'#explorer_breadcrumb .breadcrumb:not(.crumb-measure) > .breadcrumb-item.active:last-child { display: block; min-width: 0; overflow: hidden; text-overflow: ellipsis; }',
		$source,
		'the open folder\'s name shrinks with an ellipsis at its end'
	);

	$fit = explorer_list_screen_function('fitBreadcrumb');

	pg_assert_true($fit !== '', 'fitBreadcrumb() is found');

	$on = strpos($fit, "list.classList.add('crumb-measure');");
	$fold = strpos($fit, 'foldBreadcrumb(list);');
	$off = strpos($fit, "list.classList.remove('crumb-measure');");

	pg_assert_true(($on !== false) && ($fold !== false) && ($off !== false) && ($on < $fold) && ($fold < $off),
		'the crumbs are folded while the name keeps its full width, so they fold before the name is cut');
	pg_assert_contains('last.title = ', $fit, 'a cut name carries its whole text as its title');
	pg_assert_true(explorer_list_screen_function('foldBreadcrumb') !== '', 'foldBreadcrumb() is found');
}

// An empty bin kept "Empty Recycle Bin" live: pressed, it did nothing at all
// in the files' bin (emptyRecycleBin() returns on a zero count) and asked to
// remove nothing in the store's.
function test_explorer_list_screen_empty_bin_button_is_off_in_an_empty_bin()
{
	$chrome = explorer_list_screen_function('renderRecycleChrome');

	pg_assert_true($chrome !== '', 'renderRecycleChrome() is found');
	pg_assert_contains("document.getElementById('empty_bin_button').disabled = (state.recycle.count === 0);", $chrome,
		'the bin\'s Empty button is off while the bin holds nothing');
}

// The files' Recycle Bin, emptied, said "This folder is a bit quiet." under a
// red folder (the bin's own private access colour), as if it were a folder
// of the site; the store's bin already said what a bin is for.
function test_explorer_list_screen_empty_files_bin_says_what_it_is_for()
{
	$source = explorer_list_screen_source();

	pg_assert_contains("'bin_files_empty_note' => lang('Nothing here. Deleted folders, pages and files wait here before they are removed for good.'),", $source,
		'the files\' bin has its own empty note');

	$content = explorer_list_screen_function('renderContent');

	pg_assert_contains("(insideBin() ? 'bi-trash3'", $content, 'an empty files\' bin shows the bin\'s icon');
	pg_assert_contains('(insideBin() ? L.bin_files_empty_note', $content, 'an empty files\' bin shows its own note');
	pg_assert_contains("(state.current && !insideCatalog() && !insideBin())", $content, 'the bin\'s icon takes no access colour');
}

// The phone's tools row scrolls sideways, so it clips what sticks out of it:
// the Filters and Recycle Bin counts, hung half above their buttons, lost
// their top, the bin's count its right side too, and the row scrolled by the
// few pixels that count stuck out.
function test_explorer_list_screen_counts_sit_inside_the_phone_tools_row()
{
	$source = explorer_list_screen_source();
	$phone = strpos($source, '@media (max-width: 767.98px) {');
	$rule = strpos($source, '#explorer_filter_count, #recycle_bin_count { inset: -.2rem -.2rem auto auto !important; transform: none !important; }');

	pg_assert_true($phone !== false, 'the phone block is found');
	$close = ($phone === false) ? false : strpos($source, "\n}\n", $phone);

	pg_assert_true(($rule !== false) && ($close !== false) && ($rule > $phone) && ($rule < $close),
		'below 768 px the counts sit in their button\'s corner, inside the row');
}

// In the Files, Pictures and Pages views the list's Folder column drew its
// icon on a line of its own above the name: the name's .cell-clip is a block,
// so every row stood twice as tall. The icon now sits inside the clip.
function test_explorer_list_screen_folder_cell_keeps_icon_and_name_on_one_line()
{
	$source = explorer_list_screen_source();

	pg_assert_contains(
		"return '<span class=\"cell-clip\" title=\"' + esc(item.folder_name || '') + '\"><span class=\"bi bi-folder me-1 ' + esc(item.access_control_type || '') + '\"></span>' +",
		$source,
		'the folder icon is inside the clipped line'
	);
	pg_assert_true(strpos($source, "return '<span class=\"bi bi-folder me-1 ' + esc(item.access_control_type || '') + '\"></span>' +\n                        '<span class=\"cell-clip\"") === false,
		'no icon stands before the block that holds the name');
}
