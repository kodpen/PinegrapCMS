<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site Settings card "Assistant jobs in flows"
 * (includes/workspace/assist_site_card.php) and what its settings do: the
 * card's posted fields read through ws_assist_site_input() and the
 * normalize, the outside filter of a job's reads, Pinegrap AI's share of the
 * day, the day's line, the drawn card, and the places that read them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_site_card.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_assist_site_card_input_posted_values()
{
	$stored = ws_assist_site_defaults();
	$out = ws_assist_site_input(array(
		'ws_assist_card'          => '1',
		'ws_assist_on'            => '1',
		'ws_assist_tier3'         => '1',
		'ws_assist_ceiling'       => 'propose',
		'ws_assist_builders'      => 'designers',
		'ws_assist_changes_day'   => '35',
		'ws_assist_ai_share'      => '20',
		'ws_assist_outside'       => 'areas',
		'ws_assist_outside_card'  => '1',
		'ws_assist_outside_areas' => array('products', 'page_info', 'products', 'nowhere'),
		'ws_assist_never_list'    => '1',
		'ws_assist_never'         => array('page:4', 'form:9', 'page:4', 'bad'),
		'ws_assist_never_add'     => 'product:12',
	), $stored);

	pg_assert_true($out['on']);
	pg_assert_true($out['tier3']);
	pg_assert_same('propose', $out['ceiling']);
	pg_assert_same('designers', $out['builders']);
	pg_assert_same(35, $out['changes_day']);
	pg_assert_same(20, $out['ai_share']);
	pg_assert_same('areas', $out['outside']);
	pg_assert_same(array('products', 'page_info'), $out['outside_areas'], 'each known area once');
	pg_assert_same(array(array('type' => 'page', 'id' => 4), array('type' => 'form', 'id' => 9), array('type' => 'product', 'id' => 12)), $out['never'], 'ticked entries and the one added, each once');
	pg_assert_same($out, ws_assist_site_normalize($out), 'what is kept is normalized');
}

function test_workspace_assist_site_card_input_keeps_stored()
{
	$stored = ws_assist_site_normalize(array('changes_day' => 80, 'ai_share' => 30, 'outside' => 'areas', 'outside_areas' => array('files'), 'never' => array(array('type' => 'page', 'id' => 2))));
	$out = ws_assist_site_input(array('ws_assist_card' => '1', 'ws_assist_changes_day' => 'many', 'ws_assist_ai_share' => '-5', 'ws_assist_ceiling' => 'everything'), $stored);

	pg_assert_false($out['on'], 'a switch not posted is off');
	pg_assert_false($out['tier3']);
	pg_assert_same(80, $out['changes_day'], 'not digits: the stored value');
	pg_assert_same(30, $out['ai_share']);
	pg_assert_same('apply', $out['ceiling'], 'an unknown choice: the default');
	pg_assert_same(array('files'), $out['outside_areas'], 'checks not posted: kept');
	pg_assert_same(array(array('type' => 'page', 'id' => 2)), $out['never'], 'the drawer not drawn: kept');

	$out = ws_assist_site_input(array('ws_assist_outside_card' => '1', 'ws_assist_never_list' => '1', 'ws_assist_changes_day' => '99999', 'ws_assist_ai_share' => '150'), $stored);

	pg_assert_same(array(), $out['outside_areas'], 'every check unticked');
	pg_assert_same(array(), $out['never'], 'every entry unticked');
	pg_assert_same(WS_ASSIST_SITE_CHANGES_DAY_MAX, $out['changes_day'], 'held to the most');
	pg_assert_same(100, $out['ai_share']);
	$out = ws_assist_site_input('text', null);
	pg_assert_false($out['on'], 'nothing posted: the switch is off');
	$out['on'] = true;
	pg_assert_same(ws_assist_site_defaults(), $out, 'nothing posted, nothing stored: the defaults');
}

function test_workspace_assist_site_card_outside_filter_of_a_read()
{
	$readable = array('page' => 'Pages', 'form' => 'Forms', 'product' => 'Products', 'file' => 'Files', 'customer' => 'Customers');
	$all = ws_assist_site_normalize(array('outside' => 'all'));
	$areas = ws_assist_site_normalize(array('outside' => 'areas', 'outside_areas' => array('page_info', 'files')));
	$none = ws_assist_site_normalize(array('outside' => 'none'));

	pg_assert_same($readable, ws_assist_site_outside_readable($readable, $all, 'model:3'), 'everything the job may read');
	pg_assert_same(array('page' => 'Pages', 'file' => 'Files'), ws_assist_site_outside_readable($readable, $areas, 'model:3'), 'only the chosen areas; a kind in no area is left out');
	pg_assert_same(array(), ws_assist_site_outside_readable($readable, $none, 'model:3'), 'nothing');
	pg_assert_same($readable, ws_assist_site_outside_readable($readable, $none, 'ai'), 'Pinegrap AI is not an outside assistant');

	pg_assert_true(ws_assist_site_outside_allows($areas, 'model:3', 'page_info'));
	pg_assert_false(ws_assist_site_outside_allows($areas, 'model:3', 'products'));
	pg_assert_false(ws_assist_site_outside_allows($areas, 'model:3', ''));
	pg_assert_true(ws_assist_site_outside_allows($all, 'model:3', ''));

	$turned = ws_assist_site_outside_areas(array('page_info' => 'propose', 'products' => 'propose', 'files' => 'read'), $areas, 'model:3');
	pg_assert_same('propose', $turned['page_info']);
	pg_assert_same('off', $turned['products'], 'an area not chosen is off for the job');
	pg_assert_same('read', $turned['files']);
	pg_assert_same(array('products' => 'propose'), ws_assist_site_outside_areas(array('products' => 'propose'), $areas, 'ai'), 'Pinegrap AI keeps the box\'s areas');
}

function test_workspace_assist_site_card_outside_refusal()
{
	$none = ws_assist_site_normalize(array('outside' => 'none'));
	$areas = ws_assist_site_normalize(array('outside' => 'areas', 'outside_areas' => array('page_info')));

	pg_assert_contains('Helper', ws_assist_site_outside_refusal($none, 'model:3', 'Helper'), 'nothing may be sent: refused with its name');
	pg_assert_same('', ws_assist_site_outside_refusal($none, 'ai', 'Pinegrap AI'), 'Pinegrap AI may');
	pg_assert_same('', ws_assist_site_outside_refusal($areas, 'model:3', 'Helper'), 'one job: its reads are filtered');
	pg_assert_same('', ws_assist_site_outside_refusal($areas, 'model:3', 'Helper', 'page'), 'a list of a chosen area');
	pg_assert_true(ws_assist_site_outside_refusal($areas, 'model:3', 'Helper', 'product') !== '', 'a list outside the chosen areas');
}

function test_workspace_assist_site_card_ai_share()
{
	$quota = array('enabled' => true, 'limit' => 100000, 'used' => 0);

	pg_assert_false(ws_assist_site_ai_share_spent($quota, 50, 49999));
	pg_assert_true(ws_assist_site_ai_share_spent($quota, 50, 50000), 'half of the day used by the flows');
	pg_assert_true(ws_assist_site_ai_share_spent($quota, 0, 0), 'a share of 0: no job of Pinegrap AI');
	pg_assert_false(ws_assist_site_ai_share_spent($quota, 100, 99999));
	pg_assert_false(ws_assist_site_ai_share_spent(array('enabled' => true, 'limit' => 0), 10, 900000), 'no daily allowance, no share');
	pg_assert_false(ws_assist_site_ai_share_spent(null, 10, 900000));
}

function test_workspace_assist_site_card_today_and_fold()
{
	pg_assert_same('No job ran today', ws_assist_site_today_line(array('jobs' => 0)));
	pg_assert_same('3 jobs ran · 11 changes · 41,300 tokens', ws_assist_site_today_line(array('jobs' => 3, 'changes' => 11, 'tokens' => 41300)));

	$off = ws_assistants_fold_assist(ws_assist_site_normalize(array('on' => false)), array('jobs' => 0));
	pg_assert_same('Off', $off['pill'][0]);
	pg_assert_same('2 open', ws_assistants_fold_assist(ws_assist_site_defaults(), array('jobs' => 1, 'open' => 2))['pill'][0]);
	pg_assert_same(null, ws_assistants_fold_assist(ws_assist_site_defaults(), array('jobs' => 1, 'open' => 0))['pill']);
	pg_assert_true(in_array('ws-assist', array_column(ws_assistants_fold_groups(), 'rows', 'key')['ws-runs'], true), 'its row stands with what runs by itself');
}

function test_workspace_assist_site_card_html()
{
	$v = array(
		'settings'  => ws_assist_site_normalize(array('outside' => 'areas', 'outside_areas' => array('files'), 'tier3' => true)),
		'today'     => array('jobs' => 3, 'changes' => 11, 'tokens' => 41300, 'open' => 1),
		'never'     => array(array('key' => 'page:4', 'label' => 'Home')),
		'areas'     => array('page_info' => 'Page information', 'files' => 'Files'),
		'admin'     => true,
		'form'      => 'pg_settings_modal_form',
		'in_dialog' => true,
	);
	$html = ws_assist_site_card_html($v);

	pg_assert_contains('id="pgset-ws-assist"', $html);
	pg_assert_contains('name="ws_assist_card" value="1"', $html);

	foreach (array('Highest level', 'Jobs that cannot be undone', 'Who may build the box', 'Changes a day', 'Pinegrap AI token share', 'Content sent to outside assistants', 'Do not touch', 'Today') as $index => $name) {
		pg_assert_true(strpos($html, '>' . $name . '<') !== false, $name . ' is a row');

		if ($index > 0) {
			pg_assert_true(strpos($html, '>' . $name . '<') > $last, $name . ' in the drawn order');
		}

		$last = strpos($html, '>' . $name . '<');
	}

	pg_assert_contains('name="ws_assist_tier3" value="1" id="ws_assist_tier3" aria-describedby="ws_assist_tier3-help" checked', $html);
	pg_assert_contains('value="files" id="ws_assist_outside_files" checked', $html, 'a chosen area is ticked');
	pg_assert_false(strpos($html, 'ws-assist-site-areas" hidden') !== false, 'the areas show while Chosen areas is chosen');
	pg_assert_contains('3 jobs ran · 11 changes · 41,300 tokens', $html);
	pg_assert_contains('name="ws_assist_stop_all" value="1" form="pg_settings_modal_form"', $html);
	pg_assert_contains('return confirm(', $html, 'Stop all asks first');
	pg_assert_contains('data-pgdrawer="open" data-bs-target="#pgset-ws-assist-never"', $html, 'Edit opens the drawer in the dialog');

	// With no job open the button is there for a run that would be gone on with.
	foreach (array(array(0, 0, true), array(0, 1, false), array(2, 0, false)) as $case) {
		$html = ws_assist_site_card_html(array('today' => array('open' => $case[0], 'carries' => $case[1]) + $v['today']) + $v);
		$from = strpos($html, 'name="ws_assist_stop_all"');
		pg_assert_same($case[2], strpos(substr($html, $from, strpos($html, ' onclick=', $from) - $from), ' disabled') !== false, implode(' ', array_map('intval', $case)));
	}

	$v['admin'] = false;
	$html = ws_assist_site_card_html($v);
	pg_assert_false(strpos($html, 'name="ws_assist_card"') !== false, 'nothing is posted for another role');
	pg_assert_contains('id="ws_assist_ceiling" aria-describedby="ws_assist_ceiling-help" disabled', $html);
	pg_assert_contains('Only an administrator can change this.', $html);
}

// The row says what the list does, then how many records are on it.
function test_workspace_assist_site_card_says_what_do_not_touch_does()
{
	$line = 'An assistant job in a flow reads these records at most and never changes them';
	$v = array(
		'settings' => ws_assist_site_defaults(), 'today' => array(), 'never' => array(), 'areas' => array(),
		'admin'    => true, 'form' => 'pg_settings_modal_form', 'in_dialog' => true,
	);
	$html = ws_assist_site_card_html($v);
	pg_assert_contains('<span class="pg-value-row-line">' . $line . ' · None yet</span>', $html);

	$v['never'] = array(array('key' => 'page:4', 'label' => 'Home'), array('key' => 'form:9', 'label' => 'Blog'));
	$html = ws_assist_site_card_html($v);
	pg_assert_contains('<span class="pg-value-row-line">' . $line . ' · On the list: 2</span>', $html);
	pg_assert_contains('>Home</span>', $html, 'and names them');
	pg_assert_false(strpos($html, 'None yet') !== false);

	// What the sentence says is the gate's answer, whatever else allows it.
	$facts = array('may_read' => true, 'may_change' => true, 'never' => true, 'kind_level' => 'apply', 'action_level' => 'apply', 'inside' => true,
		'ceiling' => 'apply', 'action' => 'update', 'tier3_box' => true, 'tier3_site' => true, 'may_publish' => true);
	pg_assert_same('read', ws_assist_gate_answer($facts));
	pg_assert_same('apply', ws_assist_gate_answer(array('never' => false) + $facts));
}

// In Turkish an imperative reads as "the touch list": the name says that the
// records are not to be touched, in the card, the box and the search words.
function test_workspace_assist_site_card_do_not_touch_in_turkish()
{
	$words = array();

	foreach (array('a', 'd', 'w') as $shard) {
		$words += (array) json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/' . $shard . '.json'), true);
	}

	pg_assert_same('Dokunulmayacak kayıtlar', $words['Do not touch']);
	pg_assert_same('Dokunulmayacaklara ekle', $words['Add to "Do not touch"']);
	pg_assert_contains('dokunulmayacak kayıtlar', $words['workspace, flows, assistant jobs, stop all, do not touch, token share, outside assistants']);
}

function test_workspace_assist_site_card_read_where_the_box_reads()
{
	$jobs = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php');
	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_list.php');
	$box = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_assist_box.php');
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/workspace_assistants.save.php');

	pg_assert_contains('ws_assist_site_outside_allows($site, (string) ($job[\'assistant\'] ?? \'\')', $jobs, 'the gate');
	pg_assert_contains('ws_assist_site_outside_readable(ws_assist_readable_in(', $jobs, 'the shared search and the tools');
	pg_assert_contains('&& !pg_user_id_is_keeper($actor[\'id\']) && ws_assist_site_ai_spent()) {', $jobs, 'a new job of Pinegrap AI');
	pg_assert_contains('|| ($ai && !pg_user_id_is_keeper($job[\'actor_id\']) && ws_assist_site_ai_spent());', $jobs, 'a refused request of Pinegrap AI');
	pg_assert_contains("\$verdict = 'tokens';", $list, 'between records');
	pg_assert_contains('ws_assist_site_outside_refusal(ws_assist_site_settings()', $box, 'the box\'s check');
	pg_assert_contains('ws_assist_site_stop_all((int) $ws_viewer[\'id\'], $ws_carries)', $save, 'Stop all');
	pg_assert_contains('ws_assist_site_input($_POST, ws_assist_site_settings())', $save, 'the card\'s save');

	$registry = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
	pg_assert_contains("'ws_assist_never' => 1,", $registry, 'the drawer\'s list is not refused');
	pg_assert_contains("'ws_assist_outside_areas' => 1,", $registry, 'nor the area checks');
}

// "Stop all" with no job at work says so when it kept a run from going on.
function test_workspace_assist_site_card_stop_all_says_the_run_that_does_not_go_on()
{
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/workspace_assistants.save.php');
	pg_assert_contains('($ws_carries > 0) ? lang(\'No assistant job was working. The Site keeper does not go on with the run that was cut.\')', $save);
	pg_assert_contains("'carries' => count(ws_site_keeper_carries_waiting())", pg_test_function_source('ws_assist_site_today'));
}
