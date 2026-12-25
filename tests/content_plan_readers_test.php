<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the places beside Page Settings that read or carry out a page's
 * plan: a Workspace proposal to publish a draft that an experiment or a
 * release bundle holds (ws_assist_pn_check()), and the dashboard's "Content
 * and design" and "Going live", which name the plan by the site's clock and
 * count only pages that will go live.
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

function _content_plan_publish_check($hold, $values, $record)
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_new.php');
		$start = strpos($source, 'function ws_assist_pn_check(');
		eval('namespace PgTestContentPlan;
			class Calls { public static $hold = ""; }
			function lang($text) { return is_array($text) ? $text["string"] : $text; }
			function pg_experiment_variant_hold_message($id, $name) { return Calls::$hold; }
			' . substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start));
	}

	\PgTestContentPlan\Calls::$hold = $hold;

	return \PgTestContentPlan\ws_assist_pn_check(array(), 'page_publish', 'update', $record + array('id' => 12, 'page_name' => 'about'), $values);
}

function test_workspace_publish_refuses_a_held_draft()
{
	pg_assert_same('held by Spring', _content_plan_publish_check('held by Spring', array('published' => true), array()), 'a held draft');
	pg_assert_same('', _content_plan_publish_check('', array('published' => true), array()), 'a free draft');
	pg_assert_same('This page is on the site already.', _content_plan_publish_check('', array('published' => true), array('__pn_live' => 1)));
	pg_assert_same('', _content_plan_publish_check('held by Spring', array('published' => false), array('__pn_live' => 1)), 'taken off the site');
}

// Two people in two time zones read one hour, the one Page Settings shows.
function test_dashboard_names_a_planned_page_by_the_sites_clock()
{
	$card = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/content.php');

	pg_assert_true(preg_match("/get_absolute_time\(array\('timestamp' => \(int\) \\\$row\['publish_at'\][^)]*'timezone_type' => 'site'\)\)/", $card) === 1);
}

function test_dashboard_going_live_leaves_the_recycle_bin_out()
{
	$card = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php');
	$step = substr($card, (int) strpos($card, "case 'going_live':"), 1400);

	pg_assert_contains("pg_designer_not_binned_sql('page_folder')", $step);
}
