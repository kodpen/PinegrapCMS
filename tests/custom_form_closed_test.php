<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a designed form that is switched off ("Form Enabled"): the page
 * says so instead of drawing a form custom_form.php refuses.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_custom_form_closed_for_visitors_only()
{
	pg_assert_true(pg_cf_form_closed(array('enabled' => '0'), 'preview'), 'a form switched off is closed');
	pg_assert_false(pg_cf_form_closed(array('enabled' => '1'), 'preview'), 'one that is on is not');
	pg_assert_false(pg_cf_form_closed(array(), 'preview'), 'nor one that was never saved');
	pg_assert_false(pg_cf_form_closed(array('enabled' => '0'), 'edit'), 'its editor sees the form');
	pg_assert_false(pg_cf_form_closed(array('enabled' => '0'), 'background'), 'and so does the Preview');
}

function test_custom_form_closed_asked_before_the_form_is_drawn()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	$body = substr($source, strpos($source, 'function _render_system_widget_custom_form('), 12000);
	$closed = strpos($body, 'pg_cf_form_closed($cf_page_row, $mode)');
	pg_assert_true($closed !== false, 'the renderer asks');
	pg_assert_true(strpos($body, 'SELECT form_name, enabled,') !== false, 'with the form\'s switch read');
	pg_assert_true(strpos($body, "['kind'] === 'replace'") < $closed, 'a payment already begun is still taken');
	pg_assert_true($closed < strpos($body, 'pg_cf_apply_field_bindings($tree_decoded'), 'before any field is drawn');
}
