<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a flow of the Site keeper is reached by the keeper alone: one
 * rule in ws_flow_access(), and a closed list of the functions that read
 * ws_flows without asking it, each with the reason it need not.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function site_keeper_flows_test_flow($more = array())
{
	return $more + array('id' => 0, 'owner_id' => PG_SITE_KEEPER_ID, 'channel_id' => 0, 'status' => 'live');
}

function test_site_keeper_flow_is_the_keepers_alone()
{
	foreach (array(0, 1, 2, 3) as $role) {
		$viewer = array('id' => 5, 'role' => $role, 'member' => true, 'assign' => true, 'board' => true, 'settings' => true);

		foreach (array('live', 'paused', 'draft') as $status) {
			pg_assert_same('', ws_flow_access($viewer, site_keeper_flows_test_flow(array('status' => $status))), $role . ' ' . $status);
		}

		// Nor a run of it, though they pressed its start.
		pg_assert_same('', ws_flow_run_access($viewer, site_keeper_flows_test_flow(), array('id' => 1, 'flow_id' => 0, 'started_by' => 5, 'actor_id' => PG_SITE_KEEPER_ID, 'context' => '')), 'a run, role ' . $role);
	}

	$keeper = array('id' => PG_SITE_KEEPER_ID, 'role' => 2, 'member' => true);
	pg_assert_same('edit', ws_flow_access($keeper, site_keeper_flows_test_flow()));
	pg_assert_same('', ws_flow_access($keeper, site_keeper_flows_test_flow(array('status' => 'binned'))));
}

/**
 * The functions that read ws_flows and do not ask ws_flow_access(), with
 * why a duty of the keeper is not shown or changed by them.
 */
function site_keeper_flows_test_unasked()
{
	return array(
		'ws_flow'                      => 'reads one row; whoever shows or changes it asks',
		'ws_api_flows_changed'         => 'is handed the rows its reader may change',
		'ws_bell_words_runs'           => 'reads ahead for the inbox lines of its reader, whose words ask',
		'ws_board_rule_stopped'        => 'answers yes or no for a start',
		'ws_flow_anchor_start'         => 'starts it for its owner alone',
		'ws_flow_chain_notice_count'   => 'counts the runs of the one who is told',
		'ws_flow_count_window'         => 'reads the time of the flow whose box asks',
		'ws_flow_mention_waiting'      => 'names flows that wait for a mention, a start no duty has',
		'ws_flow_no_order_start'       => 'starts it for its owner alone',
		'ws_flow_notices_scoped'       => 'words the inbox lines of its reader; those told of a duty answer for it',
		'ws_flow_records_window_try'   => 'reads the time of a flow its caller has open',
		'ws_flow_run_start'            => 'asks ws_flow_run_start_check() first',
		'ws_flow_starts_gone_look'     => 'tells those who answer for the flow, for a duty ws_site_keeper_told()',
		'ws_flow_take_check'           => 'counts the flows of who takes one; a duty is offered to nobody',
		'ws_flow_web_start'            => 'starts it by its secret address, a start no duty has',
		'ws_flows_gone_rows'           => 'leaves the keeper\'s flows out by its number',
		'ws_flows_last_starts'         => 'is handed the ids its reader may see',
		'ws_flows_naming'              => 'lists flows whose boxes name a person; a duty names none',
		'ws_flows_start_graphs'        => 'is handed the rows its reader may see',
		'ws_gone_flows_pause'          => 'pauses the flows of an account that is deleted',
		'ws_keeper_removed_flows_empty' => 'empties the duties of a keeper removed 30 days ago',
		'ws_keeper_report_names'       => 'names the keeper\'s own duties in the report its people are sent',
		'ws_link_preview_sources'      => 'answers which addresses a flow\'s own message gets a preview for; shows nothing of it',
		'ws_notice_join_sql'           => 'joins the inbox lines of its reader',
		'ws_scheduled_convert'         => 'makes a flow of a person\'s scheduled action',
		'ws_keeper_runs'               => 'lists the runs of the keeper\'s own duties on its screen, which administrators alone open',
		'ws_requests_keeper_boxes'     => 'has the general job run the ready boxes of the keeper\'s own duties; it shows nothing',
		'ws_site_keeper_duties_sync'   => 'makes and ends the duties of the keeper itself',
		'ws_site_keeper_silent'        => 'names a duty whose wake never ran to the administrators',
		'ws_site_keeper_live_flows'    => 'gives the keeper\'s own duties to its wakes',
		'ws_scheduled_line_actions'    => 'reads actions by the channel they write in; a duty is in none',
	);
}

function test_site_keeper_flow_readers_are_a_closed_list()
{
	$unasked = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		foreach (preg_split('/^(?=function )/m', (string) file_get_contents($file)) as $part) {
			if (preg_match('/^function &?(\w+)/', $part, $name) && preg_match('/(FROM|JOIN) ws_flows\b/', $part) && (strpos($part, 'ws_flow_access(') === false)) {
				$unasked[] = $name[1];
			}
		}
	}

	sort($unasked);
	$known = array_keys(site_keeper_flows_test_unasked());
	sort($known);
	pg_assert_same($known, $unasked, 'a new reader of ws_flows asks ws_flow_access(), or is named here with the reason it need not');
}
