<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The mend of the duty "Mend the pages" (site_keeper_mend.php): who stands
 * for the Designer role in a keeper's run, which page it may change, what
 * holds a write back, the second check's words, and what the site does on
 * the day it looks back.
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
require_once(__DIR__ . '/helpers/function_text.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_clicks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_ready.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_mending.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');

function site_keeper_mend_test_given()
{
	$row = array('page_id' => 7, 'page_name' => 'services', 'kind' => 'dead', 'role' => 'image', 'label' => 'Our van', 'url' => '/files/van.jpg', 'share' => 0.12);

	return array('abc' => $row, 'def' => array('label' => 'Our team') + $row, 'ghi' => array('page_id' => 8) + $row);
}

function site_keeper_mend_test_cause($element, $cause)
{
	return array('element' => $element, 'cause' => $cause, 'seen' => ($cause === 'not_verified') ? '' : 'It has an arrow.');
}

function test_site_keeper_mend_the_permission_stands_for_the_role()
{
	$viewer = array('id' => PG_SITE_KEEPER_ID, 'role' => 2);

	pg_assert_same(1, ws_keeper_designer_by(array('ready' => 'mend_pages', 'areas' => array('page_design' => 'apply')), $viewer)['role']);
	pg_assert_same(1, ws_keeper_designer_by(array('ready' => 'mend_pages', 'areas' => array('page_design' => 'propose')), $viewer)['role']);
	pg_assert_same(2, ws_keeper_designer_by(array('ready' => 'mend_pages', 'areas' => array('page_design' => 'read')), $viewer)['role'], 'a duty that only reads designs nothing');
	pg_assert_same(2, ws_keeper_designer_by(array('ready' => 'mend_pages', 'areas' => array()), $viewer)['role']);
	pg_assert_same(2, ws_keeper_designer_by(null, $viewer)['role'], 'another duty, and a person\'s job');
	pg_assert_same(null, ws_keeper_designer_by(array('areas' => array('page_design' => 'apply')), null));

	// Only the page functions are handed that person; the keeper's own viewer
	// stays as it is for everything else.
	foreach (array('ws_assist_design_tools', 'ws_assist_design_run', 'ws_assist_design_may', 'ws_assist_design_lent') as $name) {
		pg_assert_contains('ws_keeper_designer(', pg_test_function_source($name), $name);
	}
}

function test_site_keeper_mend_changes_only_a_page_it_was_given_and_saw_through()
{
	$given = site_keeper_mend_test_given();

	pg_assert_same('', ws_keeper_mend_why($given, array(site_keeper_mend_test_cause('abc', 'covered')), 7));
	pg_assert_same('', ws_keeper_mend_why($given, array(site_keeper_mend_test_cause('abc', 'not_verified'), site_keeper_mend_test_cause('def', 'covered')), 7), 'one cause of the page is enough');
	pg_assert_same('cause', ws_keeper_mend_why($given, array(), 7), 'no cause was named');
	pg_assert_same('cause', ws_keeper_mend_why($given, array(site_keeper_mend_test_cause('abc', 'not_verified')), 7), 'Not verified changes nothing');
	pg_assert_same('cause', ws_keeper_mend_why($given, array(site_keeper_mend_test_cause('ghi', 'covered')), 7), 'a cause of another page');
	pg_assert_same('page', ws_keeper_mend_why($given, array(site_keeper_mend_test_cause('abc', 'covered')), 9), 'a page the site did not give');
	pg_assert_same('page', ws_keeper_mend_why($given, array(site_keeper_mend_test_cause('abc', 'covered')), 0), 'a shared component stands on many pages');
	pg_assert_same('page', ws_keeper_mend_why(array(), array(), 7));
}

function test_site_keeper_mend_each_reason_has_its_words_and_no_card()
{
	foreach (array('page', 'cause', 'never', 'closed', 'person', 'open', 'rules', 'second', 'unchecked', 'failed') as $why) {
		pg_assert_true(ws_keeper_mend_said($why) !== '', $why);
	}

	foreach (array('open', 'rules', 'second', 'unchecked', 'never', 'closed', 'person', 'failed') as $why) {
		pg_assert_false(ws_keeper_mend_waits($why), $why . ': not done, and nobody is asked');
	}

	foreach (array('trial', 'words') as $why) {
		pg_assert_true(ws_keeper_mend_waits($why), $why . ': a card, as for its other changes');
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record.php');
	$said = ws_assist_record_sentence(array('kind' => 'not_done', 'values' => array('why' => 'design', 'reason' => 'open', 'page' => 'services', 'names' => array())),
		array('title' => function () { return ''; }, 'place' => function () { return ''; }));
	pg_assert_same(array(lang('Not done: the page was not changed'), array('services', ws_keeper_mend_said('open'))), array($said['text'], $said['detail']));
}

function test_site_keeper_mend_the_second_check_reads_the_design()
{
	pg_assert_true(ws_keeper_design_number(12) <= 9999999999, 'the verdict line holds ten digits');
	pg_assert_same(12, ws_keeper_design_of(ws_keeper_design_number(12)));
	pg_assert_same(0, ws_keeper_design_of(12), 'a change of a record is none');

	$verdicts = ws_assist_second_verdicts('#' . ws_keeper_design_number(12) . ' not suitable: it takes a text away', array(ws_keeper_design_number(12)));
	pg_assert_same(false, $verdicts[ws_keeper_design_number(12)]['ok']);

	$change = ws_keeper_mend_change(array('id' => 12, 'page_id' => 7, 'ops' => '[{"op":"set","id":"n2","props":{"cssClass":"mt-3"}}]', 'summary' => 'Trust me'), site_keeper_mend_test_given(),
		array(site_keeper_mend_test_cause('abc', 'looks_like_link'), site_keeper_mend_test_cause('def', 'not_verified')));
	pg_assert_same(array('type', 'action', 'id', 'page', 'why', 'changes'), array_keys($change));
	pg_assert_same(array(array('label' => 'Our van', 'cause' => 'looks_like_link')), $change['why']);
	pg_assert_same('mt-3', $change['changes'][0]['props']['cssClass']);
	pg_assert_false(strpos(json_encode($change), 'Trust me') !== false, 'not the assistant\'s own reason');
}

function site_keeper_mend_test_kept($more = array())
{
	$row = array('page_id' => 7, 'device' => 'mobile', 'kind' => 'dead', 'area' => 'main', 'role' => 'image', 'url' => '/files/van.jpg', 'label' => 'Our van', 'hits' => 24, 'views' => 200);

	return $more + array('page_id' => 7, 'page' => 'services', 'design' => 12, 'job' => 44, 'duty' => 'm', 'day' => '2026-12-28', 'rows' => array($row), 'result' => '', 'looked' => '');
}

function test_site_keeper_mend_is_looked_back_at_after_five_whole_days()
{
	$kept = site_keeper_mend_test_kept();

	pg_assert_same(null, ws_keeper_mend_due($kept, '2027-01-02'), 'the fifth day is not over');
	pg_assert_same(array('2026-12-29', '2027-01-02'), ws_keeper_mend_due($kept, '2027-01-03'), 'within the seven days a change can be taken back');
	pg_assert_same(array('2026-12-29', '2027-01-02'), ws_keeper_mend_due($kept, '2027-01-20'), 'a site whose job stood still counts the same days');
	pg_assert_same(null, ws_keeper_mend_due(array('result' => 'helped') + $kept, '2027-01-03'), 'once');
}

function test_site_keeper_mend_of_several_elements_none_may_be_worse()
{
	pg_assert_same('helped', ws_keeper_mend_result(array('helped', 'helped')));
	pg_assert_same('helped', ws_keeper_mend_result(array('helped', 'too_few')));
	pg_assert_same('not_helped', ws_keeper_mend_result(array('helped', 'not_helped')));
	pg_assert_same('too_few', ws_keeper_mend_result(array('too_few')));
	pg_assert_same('too_few', ws_keeper_mend_result(array()));
}

function test_site_keeper_mend_a_page_rests_and_is_given_up()
{
	$ask = function ($results, $page_id = 7) {
		return ws_keeper_mend_page_closed(array_map(function ($result) { return site_keeper_mend_test_kept(array('result' => $result)); }, $results), $page_id);
	};

	pg_assert_same('', $ask(array()));
	pg_assert_same('', $ask(array('helped')));
	pg_assert_same('', $ask(array('not_helped')), 'one more try');
	pg_assert_same('closed', $ask(array('')), 'its mend is not looked back at yet');
	pg_assert_same('closed', $ask(array('not_helped', 'not_helped')), 'twice without result: a person\'s');
	pg_assert_same('person', $ask(array('person')), 'a person took the mend back');
	pg_assert_same('', $ask(array('not_helped', 'not_helped'), 8), 'another page');
}

function test_site_keeper_mend_kept_list_is_cleaned()
{
	pg_assert_same(array(), ws_keeper_mends_clean('x'));
	pg_assert_same(array(), ws_keeper_mends_clean(array(array('page_id' => 7))));
	pg_assert_same(array(site_keeper_mend_test_kept()), ws_keeper_mends_clean(array(site_keeper_mend_test_kept(), 'x')));

	$many = array();

	for ($i = 0; $i < 230; $i++) {
		$many[] = site_keeper_mend_test_kept(array('design' => $i + 1, 'result' => 'helped'));
	}

	$many[0]['result'] = '';
	$left = ws_keeper_mends_clean($many);
	pg_assert_same(WS_KEEPER_MENDS_KEPT, count($left), 'the oldest go');
	pg_assert_same(1, $left[0]['design'], 'but never one that is still to be looked at');
}

function test_site_keeper_mend_what_the_summary_counts()
{
	$mends = array(site_keeper_mend_test_kept(array('result' => 'helped', 'looked' => '2026-12-27')), site_keeper_mend_test_kept(array('result' => 'not_helped', 'looked' => '2026-12-27')),
		site_keeper_mend_test_kept(array('result' => 'helped', 'looked' => '2026-12-01')), site_keeper_mend_test_kept());

	pg_assert_same(array('m' => array('helped' => 1, 'not_helped' => 1)), ws_keeper_mends_counted($mends, '2026-12-21', '2026-12-28'));
}

function test_site_keeper_mend_the_ready_duty_is_offered()
{
	$duty = ws_keeper_ready_duties()['mend_pages'] ?? null;

	pg_assert_true(is_array($duty) && ($duty['text'] !== '') && ($duty['label'] !== ''));
}

// A page that read_page opened after read_record was refused was read: no
// line of the run says that it was not.
function test_site_keeper_mend_a_page_read_the_other_way_was_not_refused()
{
	$lines = array(
		array('kind' => 'not_done', 'values' => array('why' => 'outside', 'names' => array('page_info'), 'other' => 'page:7')),
		array('kind' => 'not_done', 'values' => array('why' => 'outside', 'names' => array('page_info'), 'other' => 'page:8')),
		array('kind' => 'record_read', 'values' => array('record_type' => 'page', 'record_id' => 7)),
		array('kind' => 'not_done', 'values' => array('why' => 'outside', 'names' => array('order'))),
	);

	pg_assert_same(array(1, 2, 3), array_keys(ws_keeper_lines_read_after_all($lines)));
}

/** The functions named, of one workspace file, as text to run apart. */
function site_keeper_mend_test_functions($file, $names)
{
	return implode("\n", array_map(function ($name) use ($file) {
		return pg_test_function_text('includes/workspace/' . $file, $name);
	}, $names));
}

function test_site_keeper_mend_each_hold_is_one_line_and_no_card()
{
	$out = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("WS_KEEPER_DESIGN_NUMBERS", 3000000000);' . "\n" . <<<'PHP'
$log = array(); $closed = array(); $asked = array(); $held = ''; $second = 'ai';
function lang($text) { return $text; }
function ws_keeper_why_said($why) { return 'why ' . $why; }
function ws_keeper_why_whose() { return ''; }
function ws_keeper_words_held_by() { return ''; }
function ws_keeper_mend_held() { return $GLOBALS['held']; }
function ws_keeper_second_assistant() { return $GLOBALS['second']; }
function ws_keeper_job_is() { return true; }
function ws_assist_second_request($job, $second, $ids) { $GLOBALS['asked'] = $ids; }
function ws_assist_log($id, $kind, $values) { $GLOBALS['log'][] = $kind . ' ' . ($values['reason'] ?? $values['why'] ?? ''); }
function ws_assist_design_set_aside($job, $why, $page = 0, $but = 0, $id = 0) { $GLOBALS['closed'][] = $id; }
function ws_assist_cut_once() { return false; }
function ws_assist_finishing() { return null; }
function ws_assist_design_lent() { return array('ok' => false, 'error' => 'saved'); }
function pg_design_ai_proposal() { return array('status' => 'pending', 'page_id' => 7); }
function db_value() { return 'services'; }
PHP
	. "\n" . site_keeper_mend_test_functions('site_keeper_mend.php', array('ws_keeper_mend_said', 'ws_keeper_mend_waits', 'ws_keeper_mend_not', 'ws_keeper_design_number'))
	. "\n" . preg_replace('/^\s*require_once\(.+\);$/m', '', site_keeper_mend_test_functions('assist_design.php', array('ws_assist_design_write')) . "\n" . site_keeper_mend_test_functions('site_keeper_mend.php', array('ws_keeper_mend_kept'))) . "\n" . <<<'PHP'
$job = array('id' => 5, 'assistant' => 'ai');
$go = function ($do) { $GLOBALS['log'] = $GLOBALS['closed'] = $GLOBALS['asked'] = array(); $do(); return array($GLOBALS['log'], $GLOBALS['closed'], $GLOBALS['asked']); };
foreach (array('open', 'cause', 'never', 'person', 'trial', 'words', 'dismissed', '') as $held) { $out[$held] = $go(function () use ($job) { ws_keeper_mend_kept($job, 3, 7, false, 1); }); }
$out['rules'] = $go(function () use ($job) { ws_keeper_mend_kept($job, 3, 7, true, 1); });
$second = ''; $out['unchecked'] = $go(function () use ($job) { ws_keeper_mend_kept($job, 3, 7, false, 1); });
$out['not kept'] = $go(function () use ($job) { ws_keeper_mend_not($job, 0, 7, 'failed', 'x'); });
$out['save'] = $go(function () use ($job) { ws_assist_design_write($job, 3, array(), true); });
echo json_encode($out);
PHP
	);

	if ($out === null) {
		return;
	}

	foreach (array('open', 'cause', 'never', 'person', 'rules', 'unchecked') as $why) {
		pg_assert_same(array(array('not_done ' . $why), array(3), array()), $out[$why], $why);
	}

	foreach (array('trial', 'words', 'dismissed') as $why) {
		pg_assert_same(array(array('not_applied keeper_' . $why), array(), array()), $out[$why], $why . ': stays on its card');
	}

	pg_assert_same(array(array(), array(), array(3000000003)), $out[''], 'to the second check');
	pg_assert_same(array(array('not_done failed'), array(), array()), $out['not kept'], 'no other design is closed with it');
	pg_assert_same(array(array(), array(), array()), $out['save'], 'the write itself adds no second line');
}

function test_site_keeper_mend_a_page_open_in_the_studio_is_looked_at_again()
{
	$out = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("WS_SITE_KEEPER_ALONE", true); define("WS_MEND_SETTINGS", "s");' . "\n" . <<<'PHP'
$mends = array(array('page_id' => 7, 'page' => 'services', 'design' => 3, 'job' => 5, 'rows' => array(array()), 'result' => '', 'looked' => '')); $free = false; $back = 0;
function pg_site_keeper_works() { return true; }
function ws_site_keeper() { return array(); }
function ws_keeper_acts_alone($keeper) { return $GLOBALS['acts'] ?? true; }
function ws_keeper_mends() { return $GLOBALS['mends']; }
function ws_keeper_mends_change($change) { $GLOBALS['mends'] = $change($GLOBALS['mends']); }
function ws_keeper_mend_due($mend) { return ($mend['result'] === '') ? array('2026-12-02', '2026-12-06') : null; }
function ws_keeper_mend_result($results) { return $results[0]; }
function ws_keeper_mend_back() { $GLOBALS['back']++; return true; }
function ws_mend_looked_back() { return 'not_helped'; }
function ws_mend_since() { return array(); }
function ws_mend_settings() { return array(); }
function ws_mend_job_duty() { return array('key' => 'd'); }
function ws_assist_job($id) { return array('id' => $id); }
function ws_assist_log() {}
function pg_config_text() { return ''; }
function pg_design_ai_proposal() { return array('status' => 'applied'); }
function pg_collab_may_edit_page() { return $GLOBALS['free']; }
PHP
	. "\n" . preg_replace('/^\s*require_once\(.+\);$/m', '', site_keeper_mend_test_functions('site_keeper_mend.php', array('ws_keeper_mends_look'))) . "\n" . <<<'PHP'
$out[] = array(ws_keeper_mends_look(1), $back, $mends[0]['result']);
$free = true; $out[] = array(ws_keeper_mends_look(1), $back, $mends[0]['result']);
echo json_encode($out);
PHP
	);

	if ($out !== null) {
		pg_assert_same(array(0, 0, ''), $out[0], 'left as it is while somebody has it open');
		pg_assert_same(array(1, 1, 'not_helped'), $out[1], 'put back once it is free');
	}
}
