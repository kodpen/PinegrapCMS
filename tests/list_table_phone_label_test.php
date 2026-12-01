<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A list drawn as cards on a phone (.pg-list-table-grid): a label of two
 * lines, such as the German "Kampagnen-Manager", makes its row taller
 * instead of running over the label of the row below.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_list_table_phone_label_grows_its_row()
{
	$css = pg_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains("  .pg-list-table-grid > tbody > tr > td {\n    display: flow-root;\n    position: relative;", $css, 'a cell holds its floated label');
	pg_assert_contains("  .pg-list-table-grid > tbody > tr > td::before {\n    content: attr(data-pg-label);\n    float: left;\n    width: var(--pg-list-table-label);\n    margin: 2px 0 0 calc(-1 * (var(--pg-list-table-label) + 0.75rem));", $css, 'the label floats in the cell\'s label column, so a second line grows the row');
	pg_assert_false(strpos($css, "  .pg-list-table-grid > tbody > tr > td::before {\n    content: attr(data-pg-label);\n    position: absolute;") !== false, 'the label is no longer out of the flow');
}
