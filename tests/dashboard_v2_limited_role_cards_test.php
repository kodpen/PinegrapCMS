<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's My goals and Work line cards as a person of
 * limited role meets them (includes/dashboard/v2/cards.php, cards/pipeline.php):
 * neither card is drawn for a person who can count none of its figures.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/pipeline.php');

// Each card stands behind its own gate, not behind "everybody".
function test_dashboard_limited_goals_and_pipeline_gates()
{
	$cards = pg_dashboard_v2_cards();

	foreach (array('goals', 'pipeline') as $id) {
		pg_assert_same($id, $cards[$id]['gate'], $id);
		pg_assert_true(in_array($id, pg_dashboard_v2_gates(), true), $id . ' a known gate');
		pg_assert_true(pg_dashboard_v2_gate($id, array('id' => 2, 'role' => 2, 'manage_visitors' => 0)), $id . ': manager');
	}

	pg_assert_true(pg_dashboard_v2_gate('pipeline', array('id' => 4, 'role' => 3, 'manage_visitors' => 1)), 'a user who reads the visitors');
}

// A person with the contacts or the calendars right alone has no step on any
// line.
function test_dashboard_limited_pipeline_not_drawn_without_a_step()
{
	$user = array('id' => 5, 'role' => 3, 'manage_visitors' => 0, 'manage_contacts' => 1, 'manage_ecommerce' => 0);

	pg_assert_same(array(), pg_dashboard_v2_pipeline_steps_open($user));
	pg_assert_false(pg_dashboard_v2_gate('pipeline', $user));
}

// The line asked for stays while one of its steps is open; otherwise the
// first line with an open step stands in.
function test_dashboard_limited_pipeline_line()
{
	pg_assert_same('ecommerce', pg_dashboard_v2_pipeline_line('ecommerce', array('orders')), 'kept');
	pg_assert_same('corporate', pg_dashboard_v2_pipeline_line('ecommerce', array('meetings', 'approvals')), 'the Workspace alone');
	pg_assert_same('ecommerce', pg_dashboard_v2_pipeline_line('blog', array('carts', 'orders', 'delivered')), 'orders alone');
	pg_assert_same('', pg_dashboard_v2_pipeline_line('ecommerce', array()), 'nothing open');
	pg_assert_same('', pg_dashboard_v2_pipeline_line('', array()), 'no line, nothing open');
}
