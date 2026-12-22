<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Build the site from a description", the Assistant tab's wide
 * row: its words, the editor's side (who is offered it, the question when
 * the design has pages, the plan made into new sketch frames only) and the
 * run's line in the tab.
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

/**
 * The tab's words are the sheet's and go through lang().
 */
function test_designer_ai_site_build_words()
{
	$php = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

	pg_assert_contains("'start_site'       => lang('Build the site from a description')", $php, 'the wide row');
	pg_assert_contains("'start_site_small' => lang('Describe it')", $php, 'its small word');
	pg_assert_contains("'site_adds'        => lang('This adds pages to the design. Nothing is replaced.')", $php, 'the question');
}

/**
 * The tab: the row only when the editor offers it, the box's text as the
 * description, the question when the design has pages, the plan asked as
 * the New design window asks it, and the run's place.
 */
function test_designer_ai_site_build_tab()
{
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/designer_ai.js');

	pg_assert_contains("if (siteOffered()) {", $js, 'the row is offered by the editor');
	pg_assert_contains("var text = el.input.value.trim();", $js, 'the box\'s text');
	pg_assert_contains("if (bridge().hasPages()) {", $js, 'a design with pages asks first');
	pg_assert_contains("b.post('site_plan', { text: text, name: b.design(), design: (window.sdDesign && window.sdDesign.styleId) || 0 })", $js, 'the plan of pages for the description');
	pg_assert_contains("if (d.run > d.left) {", $js, 'too few drafts: refused before the run');
	pg_assert_contains("b.siteBuild({ brief: resp.plan.brief || {}, pages: resp.plan.pages, theme: resp.plan.theme || {}, kit: run.kit || null, capabilities: run.capabilities || null, held: run.held || {} }, el.site)", $js, 'the run with the plan\'s kit and capabilities, its line in the tab');
}

/**
 * The editor: a designer's with Pinegrap AI writing; the plan's pages are
 * new frames and the run is given those only, its line in the tab.
 */
function test_designer_ai_site_build_editor()
{
	$core = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');

	pg_assert_contains("siteBuildOn: function () { return _sdAccess() === 'full' && !!(_design && _design.sketchAi) && !!_sdPartUrls('siterun'); }", $core, 'designers with Pinegrap AI writing');
	pg_assert_contains('siteBuild: _sdSiteBuild,', $core, 'the bridge');
	pg_assert_contains("host.pages = function () { return _sdSketchData().pages.filter(function (p) { return ids[p.id]; }); };", $core, 'the run makes the new frames only');
	pg_assert_contains("_sdPartCall('siterun', 'start', [host, plan])", $core, 'the plan handed over');

	pg_assert_contains("host.where = function () { return (where && !_sdProto.open && _sdAiTabShown()) ? where : null; };", $core, 'in the tab while it is in sight');
	pg_assert_same(3, substr_count($core, "\n        _sdSiteRunPlace();\n"), 'the line moves when the Prototype view opens or closes and when the column\'s tab changes');

	$run = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer_siterun.js');
	pg_assert_contains("var where = (typeof host.where === 'function') ? host.where() : null;", $run, 'the line where the host says');
}
