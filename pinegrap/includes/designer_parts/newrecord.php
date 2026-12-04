<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Designer part 'newrecord', read by pg_designer_part_files()
 * (includes/fn/output.php).
 *
 * "New post" / "New record": the Pages window's view opened from a group of
 * the "Content" tab, which asks the Title and the required fields the record
 * page prints nowhere and makes the record saved for later, then opens it on
 * its page. The pure list of a page's spots (window.PGRecordEditSpots)
 * comes first: the window asks only what the page does not print.
 *
 * Memory: docs/memory/designer/record-write-new-post.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
	exit;
}

return array(
	'sources' => array(
		'assets/js/pg_record_edit_spots.js',
		'assets/js/style_designer_newrecord.js',
	),
	'when'    => 'always',
);
