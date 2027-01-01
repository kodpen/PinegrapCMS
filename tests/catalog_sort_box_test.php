<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * When a Catalog List draws its sort box (includes/fn/widgets_catalog.php):
 * only with products that can stand in another order.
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

function test_catalog_sort_box_needs_products()
{
	pg_assert_same(true, pg_catalog_sort_shown(true, false, 2), 'two products');
	pg_assert_same(false, pg_catalog_sort_shown(true, false, 1), 'one alone has no other order');
	pg_assert_same(false, pg_catalog_sort_shown(true, false, 0), 'variant sets alone');
	pg_assert_same(false, pg_catalog_sort_shown(true, true, 0), 'groups alone, or a filter that leaves nothing');
	pg_assert_same(false, pg_catalog_sort_shown(true, true, 5), 'every product is before the offset');
	pg_assert_same(false, pg_catalog_sort_shown(false, false, 5), 'the setting is off');
}

// The box and its chip go together, no empty toolbar stays, and the sort of
// the address still goes along into the groups.
function test_catalog_sort_box_wiring()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	$start = (int) strpos($source, 'function _render_system_widget_catalog_listing(');
	$list = substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains("\$_pg_sort_shown = pg_catalog_sort_shown(\$sort_control_enabled, \$no_products, \$_pg_sorted_count);\n    if (\$_pg_sort_shown) {", $list);
	pg_assert_contains("if (\$sort_url_key !== '' && \$_pg_sort_shown) {", $list);
	pg_assert_contains("if (\$_toolbar_search !== '' || \$sort_html !== '' || \$_toolbar_filterbtn !== '') {", $list);
	pg_assert_contains('$active_attr_filters, $sort_url_key);', $list);
	pg_assert_true(strpos($list, '$_pg_sorted_count = $total_records;') < strpos($list, '$total_records + $_pg_set_count - $offset_records'), 'the sets are not counted');
}
