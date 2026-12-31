<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the record drawer's fields (includes/workspace/quick_edit.php and
 * their part of assets/js/workspace.js, run under node where there is one):
 * how a typed figure is read, and what a box that cannot be read does.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/quick_edit.php');

// The source of one function of workspace.js, '' when it is not there.
function workspace_quick_edit_hunt_test_js($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	return preg_match('/^    function ' . preg_quote($name, '/') . '\(.*?^    }$/ms', $source, $match) ? $match[0] : '';
}

// A script's JSON output under node, null where node cannot be run.
function workspace_quick_edit_hunt_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgwsqe');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// "12,50" is twelve and a half whichever language the browser speaks, and
// "1.250" typed as a price or a stock is a thousand and more, as /price and
// /stock read them; what is no figure is null, never empty.
function test_workspace_quick_edit_typed_number_reads_both_marks()
{
	$cases = array(
		array('money', '12,50', '12.50'), array('money', '12.50', '12.50'), array('money', '1.250,50', '1250.50'),
		array('money', '1,250.50', '1250.50'), array('money', '1.250', '1250'), array('money', '1.250.000', '1250000'),
		array('money', '', ''), array('money', ' 7 ', '7'), array('money', '12,505', '12505'), array('money', '0,025', null),
		array('money', '12,5,0', null), array('money', '1.25,000', null), array('money', '12 TL', null), array('money', '-5', null),
		array('int', '1.250', '1250'), array('int', '12', '12'), array('int', '1,5', null), array('int', '1e3', null),
		array('decimal', '0,125', '0.125'), array('decimal', '1.250', '1.250'), array('decimal', '1.250,5', '1250.5'), array('decimal', 'x', null),
	);
	$result = workspace_quick_edit_hunt_test_node(workspace_quick_edit_hunt_test_js('typedNumber')
		. "\nconsole.log(JSON.stringify(" . json_encode($cases) . '.map(function (c) { return typedNumber(c[1], c[0]); })));');

	if ($result === null) {
		return;
	}

	foreach ($cases as $i => $case) {
		pg_assert_same($case[2], array_key_exists($i, $result) ? $result[$i] : 'no answer', $case[0] . ' "' . $case[1] . '"');
	}
}

// Both forms of the drawer stop at a box they cannot read, before anything is
// sent: a half typed date read as empty emptied an offer's end.
function test_workspace_quick_edit_forms_stop_at_an_unread_box()
{
	foreach (array('quickEditSection', 'quickCreateSection') as $name) {
		$source = workspace_quick_edit_hunt_test_js($name);
		$stop = strpos($source, 'unreadField(inputs');

		pg_assert_true(($stop !== false) && ($stop < strpos($source, '.read();', (int) $stop)), $name . ' asks before it reads');
	}

	pg_assert_contains('badInput', workspace_quick_edit_hunt_test_js('saValueInput'), 'a half typed date counts');
	pg_assert_true(isset(ws_quick_edit_js_strings()['qe_unread']), 'the sentence is sent to the screen');
}

// The drawer opened beside a direct message named it as its channel, and the
// server refuses every item action there: no field could be saved.
function test_workspace_quick_edit_names_only_a_channel_that_keeps_decisions()
{
	$cases = array(
		array(array('id' => 4, 'kind' => 'public', 'can_post' => true), 4),
		array(array('id' => 5, 'kind' => 'thread', 'can_post' => true), 5),
		array(array('id' => 6, 'kind' => 'direct', 'can_post' => true), 0),
		array(array('id' => 7, 'kind' => 'assistant', 'can_post' => true), 0),
		array(array('id' => 8, 'kind' => 'public', 'can_post' => false), 0),
		array(null, 0),
	);
	$result = workspace_quick_edit_hunt_test_node(workspace_quick_edit_hunt_test_js('decisionChannelId')
		. "\nconsole.log(JSON.stringify(" . json_encode($cases) . '.map(function (c) { return decisionChannelId(c[0]); })));');

	foreach (($result === null) ? array() : $cases as $i => $case) {
		pg_assert_same($case[1], $result[$i] ?? null, json_encode($case[0]));
	}

	foreach (array('quickEditSection', 'quickCreateSection') as $name) {
		pg_assert_contains('decisionChannelId(', workspace_quick_edit_hunt_test_js($name), $name . ' asks it');
	}
}

// A current account's old and new tax number, phone and credit limit went to
// every member of the channel, with the ERP right or without it.
function test_workspace_quick_edit_decision_of_an_account_is_its_tag()
{
	$body = ws_quick_edit_decision_body('erp_account', '<#erp_account:7>', array('Phone: “1” → “2”'));

	pg_assert_contains('<#erp_account:7>', $body, 'the account is named by its tag');
	pg_assert_false(strpos($body, 'Phone') !== false, 'its values are not');
	pg_assert_contains('Price', ws_quick_edit_decision_body('product', '<#product:7>', array('Price: “1” → “2”')), 'a product\'s stay');
}

// What the writer has to say beside a change (a parcel kept, cancelled dates
// that take place again, where a cancelled order's units went) reaches the
// drawer, the commands and the decision, as an applied card's does.
function test_workspace_quick_edit_says_what_the_writer_kept()
{
	pg_assert_same(array(), ws_change_notice_lines(array('ok' => true)));
	pg_assert_same(array(), ws_change_notice_lines(array('ok' => true, 'notice' => '')));
	pg_assert_same(array('One was kept.', 'Two went back.'), ws_change_notice_lines(array('notice' => "One was kept.\n\nTwo went back. ")));

	$read = function ($file) {
		return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	};
	$save = $read('quick_edit.php');
	pg_assert_contains('$warnings = array_merge($warnings, ws_change_said_own($viewer, ws_change_notice_lines($done), ', $save, 'each by the person\'s own right');
	pg_assert_false(strpos($save, '$body .= ($warnings'), 'no decision holds them');
	pg_assert_contains("'warnings' => \$warnings, 'decision_id'", $save, 'the answer');
	pg_assert_contains("'warnings' => \$saved['warnings']", $read('actions.php'), 'the drawer');
	pg_assert_same(2, substr_count($read('commands.php'), "'warnings' => \$saved['warnings']"), 'the product and the order commands');

	foreach (array('changes.php', 'scheduled.php', 'agent_tiers.php', 'change_said.php') as $file) {
		pg_assert_contains('ws_change_notice_lines($done)', $read($file), $file);
	}

	pg_assert_contains('ws_change_said_many($state, ', $read('bulk.php'), 'a bulk change, a record at a time');

	pg_assert_contains('(result.command.warnings || []).forEach(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'the command\'s answer');
}

function test_workspace_quick_edit_drawer_draws_the_lines_of_a_save()
{
	$sale = array('pieces' => array(array('text' => 'Still sold.')));
	$cases = array(null, new stdClass(), array('warnings' => array()), array('warnings' => array('One.', 'Two.')), array('warnings' => array('One.'), 'off_sale' => $sale), array('off_sale' => $sale));
	$result = workspace_quick_edit_hunt_test_node(workspace_quick_edit_hunt_test_js('quickEditSaid')
		. "\nconsole.log(JSON.stringify(" . json_encode($cases) . '.map(quickEditSaid)));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array(array(), array(), array(), array(array('text' => 'One.'), array('text' => 'Two.')), array(array('text' => 'One.'), $sale), array($sale)), $result);
	pg_assert_contains('reopen(quickEditSaid(saved));', workspace_quick_edit_hunt_test_js('quickEditSection'));
}
