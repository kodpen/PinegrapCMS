<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which layout a page draws (pg_layout_drawn()): the design
 * style's layout type overrides the page's own, as render_layout() does; a
 * page draws its own layout file only on a custom layout. The offers, the
 * layout_code endpoint, the layout tab's page list and the legacy run all
 * ask it, so a page whose edited file is not drawn converts from its
 * widget's starter.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

// The page's own layout type, with no style override.
function test_layout_drawn_page_layout_type()
{
	pg_assert_same('system', pg_layout_drawn('catalog', 'system', '', false));
	pg_assert_same('system', pg_layout_drawn('catalog', 'system', '', true), 'an edited file on a System layout is not drawn');
	pg_assert_same('custom', pg_layout_drawn('catalog', 'custom', '', false), 'the generated layout');
	pg_assert_same('file', pg_layout_drawn('catalog', 'custom', '', true), 'its own file');
}

// The design style's layout type wins over the page's.
function test_layout_drawn_style_override()
{
	pg_assert_same('system', pg_layout_drawn('catalog', 'custom', 'system', true), 'style says System');
	pg_assert_same('file', pg_layout_drawn('catalog', 'system', 'custom', true), 'style says Custom');
	pg_assert_same('custom', pg_layout_drawn('catalog', 'system', 'custom', false));
	pg_assert_same('file', pg_layout_drawn('catalog', 'custom', null, true), 'null is no override');
}

// A page type without a layout draws none; a standard page never calls
// render_layout().
function test_layout_drawn_type_without_layout()
{
	pg_assert_same('', pg_layout_drawn('standard', 'custom', '', true));
	pg_assert_same('', pg_layout_drawn('standard', 'system', 'custom', false));
}

// Whether a drawn layout is a custom one (the layout code tab's pages).
function test_layout_drawn_custom()
{
	pg_assert_true(pg_layout_drawn_custom('file'));
	pg_assert_true(pg_layout_drawn_custom('custom'));
	pg_assert_true(!pg_layout_drawn_custom('system'));
	pg_assert_true(!pg_layout_drawn_custom(''));
}

// Every place that asks "does this page draw its file" asks the one reader.
function test_layout_drawn_asked_by_every_caller()
{
	$layouts = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
	pg_assert_true(strpos($layouts, "AND layout_type = 'custom'") === false, 'the tab list reads no layout_type column alone');
	pg_assert_true(strpos($layouts, "'modified' => !empty(\$page['layout_modified'])") === false, 'the facts read no layout_modified alone');
	pg_assert_true(substr_count($layouts, 'pg_layout_drawn_pages(') >= 3, 'the tab list and the facts ask the reader');

	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');
	pg_assert_true(strpos($panel, "\$page['layout_type'] !== 'custom'") === false, 'the endpoint reads no layout_type column alone');
	pg_assert_true(strpos($panel, 'pg_layout_drawn_pages(') !== false, 'the endpoint asks the reader');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_page_layout.php');
	pg_assert_true(strpos($screen, 'pg_layout_drawn_pages(') !== false, 'the layout editor screen asks the reader');
}

// The designer and the legacy run pass the override of the design that
// draws the pages.
function test_layout_drawn_design_override_passed()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_true(strpos($screen, 'pg_layout_custom_page_ids($tab_page_ids, $sd_layout_override)') !== false, 'the tab list');
	pg_assert_true(strpos($screen, 'pg_classic_widget_offers($tab_page_ids, $sd_layout_override)') !== false, 'the offers');

	$plan = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_plan.php');
	pg_assert_true(strpos($plan, "pg_classic_type_facts(array_keys(\$own_system), (string)(\$s['layout_type'] ?? ''))") !== false, 'the dry run');

	$run = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
	pg_assert_true(strpos($run, 'pg_classic_type_facts(array_keys($pages), pg_layout_style_override($design_id))') !== false, 'the run');
}
