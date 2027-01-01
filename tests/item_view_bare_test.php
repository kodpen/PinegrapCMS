<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The bare item view page: a record view or product view drawn on its page
 * with no item asked for (/blog-detay) shows only its not-found text, so the
 * page gets a noindex robots meta (pg_sw_item_view_bare()); an e-mail body
 * marks nothing, the home page is never marked noindex this way.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');

function _item_view_bare_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_item_view_bare_mark_and_clear()
{
	pg_sw_item_view_bare(false);
	pg_assert_false(pg_sw_item_view_bare(), 'cleared');
	pg_assert_true(pg_sw_item_view_bare(true), 'marked');
	pg_assert_true(pg_sw_item_view_bare(), 'read after the mark');
	pg_sw_item_view_bare(false);
	pg_assert_false(pg_sw_item_view_bare(), 'cleared again');
}

function test_item_view_bare_email_marks_nothing()
{
	pg_sw_item_view_bare(false);
	$prev = pg_sw_render_context(array('email' => true, 'page_id' => 9));
	$marked = pg_sw_item_view_bare(true);
	pg_sw_render_context($prev);
	pg_assert_false($marked, 'an e-mail body marks nothing');
	pg_assert_false(pg_sw_item_view_bare(), 'nothing kept');
}

function test_item_view_bare_wired()
{
	$widgets = _item_view_bare_source('includes/fn/widgets.php');
	pg_assert_contains("if (!\$asked && \$reference_code === '' && pg_sw_request_segment() === '') {", $widgets, 'record view marks the bare page');
	pg_assert_contains("pg_converted_bare_item_answer('form_item_view');\n            pg_sw_item_view_bare(true);", $widgets, 'after a converted page had its answer');

	$catalog = _item_view_bare_source('includes/fn/widgets_catalog.php');
	pg_assert_contains("if (!\$p && \$product_address_name === '' && \$product_id_direct === 0 && pg_sw_request_segment() === '') {", $catalog, 'product view marks the bare page');

	$page = _item_view_bare_source('get_page_content.php');
	pg_assert_contains("pg_sw_item_view_bare(false);", $page, 'cleared before the widget pass');
	pg_assert_contains("\$pg_item_view_bare = (\$page_home != 'yes') && function_exists('pg_sw_item_view_bare') && pg_sw_item_view_bare();", $page, 'home page never marked');
	pg_assert_contains("(\$page_noindex == 1) || \$pg_head_closed || \$pg_item_view_bare", $page, 'robots meta reads it');
}

// A site with no rows: every read through the db helpers finds nothing.
class ItemViewBareNoRows implements ArrayAccess
{
	#[\ReturnTypeWillChange]
	public function offsetExists($query) { return true; }
	#[\ReturnTypeWillChange]
	public function offsetGet($query) { return array('db_value' => null, 'db_values' => array(), 'db_item' => null, 'db_items' => array()); }
	#[\ReturnTypeWillChange]
	public function offsetSet($query, $value) {}
	#[\ReturnTypeWillChange]
	public function offsetUnset($query) {}
}

// The converted layouts on a page that is not of the classic type (this site
// has no page row): it answers 200, so it must be marked, or the bare page
// would be indexed. A converted page: tests/converted_page_outside_flow_test.php.
function test_item_view_bare_converted_page()
{
	$kept = &pg_db_kept();
	$before = $kept;
	$kept = array('open' => 1, 'answers' => new ItemViewBareNoRows()) + $before;
	$prev = pg_sw_render_context(array('email' => false, 'page_id' => 9));
	$get = $_GET;
	$_GET = array('page' => 'converted-page');
	$throws = pg_error_throws();
	pg_error_throws(true);
	$pages = array(
		'form item view' => _item_view_bare_source('includes/templates/form_item_view.php'),
		'catalog detail' => _item_view_bare_source('data/backups/english_default/layouts/1002.php'),
	);
	foreach ($pages as $type => $code) {
		$r = pg_layout_convert($type, $code, array('row' => array(pg_di_mk('semantic', array('tag' => 'p', 'cssClass' => '', 'text' => 'Row')))));
		pg_assert_true($r['ok'], $type . ' converts');
		pg_sw_item_view_bare(false);
		pg_sw_item_missing(false);
		$tree = json_encode($r['tree']);
		try {
			if ($type === 'form item view') _render_system_widget_form_item_view(5, $tree, 7, $r['cfg']);
			else _render_system_widget_catalog_item_view(0, $tree, 7, $r['cfg']);
		} catch (RuntimeException $e) {
			// The product view reads the shop's offers past the helpers,
			// after it has answered for the address.
			pg_assert_same('catalog detail', $type, 'only the offers need a database: ' . $e->getMessage());
		}
		pg_assert_false(pg_sw_item_missing(), $type . ': answers 200, not 404');
		pg_assert_true(pg_sw_item_view_bare(), $type . ': marked as asked for nothing');
		pg_assert_contains('noindex', pg_page_robots_content(pg_sw_item_view_bare(), false, false, ''), $type . ': its robots meta');
	}
	$_GET = $get;
	pg_error_throws($throws);
	$kept = $before;
	pg_sw_item_view_bare(false);
	pg_sw_render_context($prev);
}
