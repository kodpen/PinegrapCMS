<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the words of a page under the Site keeper's "Page text"
 * (includes/workspace/site_keeper_words.php): let through for the pages the
 * gate gives and for the one call, nothing but words written, the pages left
 * alone, and a sentence for every reason of a line "Not done".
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
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/stopped_patterns.php');

function &site_keeper_words_test_site()
{
	static $site = array();

	return $site;
}

// The functions as they stand in the source, asked in a namespace whose own
// functions answer for the database, the gate and the page's facts.
function site_keeper_words_test_load()
{
	static $made = false;

	if ($made) {
		return;
	}

	$made = true;
	eval('namespace PgKeeperWordsTest; ' . pg_test_function_source('ws_keeper_words_within') . pg_test_function_source('ws_keeper_words_saved')
		. pg_test_function_source('ws_keeper_words_read') . pg_test_function_source('ws_keeper_held_apart') . '
		function site() { return \site_keeper_words_test_site(); }
		function ws_keeper_words_let($pages = null) { return \ws_keeper_words_let($pages); }
		function ws_keeper_words_never($id) { return in_array($id, site()["never"] ?? array(), true); }
		function ws_assist_gate($job, $type, $action, $id, $fields) { return ($type === "page_text") ? (site()["gate"][$id] ?? "read") : "off"; }
		function pg_design_ai_page($id) { return isset(site()["tree"]) ? array("page_id" => $id, "tree_json" => json_encode(site()["tree"])) : null; }
		function pg_design_ai_page_problem($id) { return "gone"; }
		function pg_design_ai_page_problem_text($why) { return "no page"; }
		function pg_designer_gate_tree($tree, $id, $user) { return array("ok" => true, "tree" => isset(site()["adds"]) ? site()["adds"]($tree) : \pg_designer_merge_restricted_tree(site()["tree"], $tree)); }
		function ws_keeper_job_is($job) { return \pg_user_id_is_keeper($job["actor_id"]); }
		function ws_keeper_job_duty($job) { return site()["duty"] ?? null; }
		function ws_keeper_rehearsed($job) { return $job["rehearsed"] ?? null; }
		function ws_ai_viewer($id) { return array("id" => $id, "role" => 2); }
		function ws_assist_record_ref($actor, $tag, $id) { return in_array($id, site()["gone"] ?? array(), true) ? null : array("label" => "x"); }
		function ws_change_allowed($actor, $type, $id) { return !in_array($type, site()["no_right"] ?? array(), true); }
		function ws_keeper_words_told($id, $why) { return array("why" => "page_words", "reason" => $why, "page" => "page-" . $id, "names" => array()); }
	');
}

function site_keeper_words_test_job($more = array())
{
	return $more + array('id' => 1, 'actor_id' => PG_SITE_KEEPER_ID);
}

function site_keeper_words_test_keeper()
{
	return array('id' => PG_SITE_KEEPER_ID, 'role' => 2);
}

function site_keeper_words_test_tree()
{
	$node = function ($id, $props, $type = 'content') {
		return array('type' => $type, '_id' => $id, 'props' => $props, 'children' => array());
	};

	$check = _validate_and_clean_tree_json(json_encode(array('type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
		$node('sd_2', array('tag' => 'h2', 'text' => 'We recieve guests', 'class' => 'lead'), 'semantic'),
		$node('sd_3', array('contentType' => 'paragraph', 'text' => 'Our <a href="/team">teem</a> of six.')),
		$node('sd_4', array('contentType' => 'image', 'src' => '/a.jpg', 'alt' => 'A hous')),
	))));

	return json_decode((string) $check['cleaned_json'], true);
}

function test_site_keeper_words_are_let_for_one_call_and_taken_back()
{
	site_keeper_words_test_load();
	$site = &site_keeper_words_test_site();
	$site = array('gate' => array(5 => 'apply', 6 => 'propose', 7 => 'read'));
	$keeper = site_keeper_words_test_keeper();
	$may = function () use ($keeper) {
		return array_map(function ($page_id) use ($keeper) {
			return ws_assist_pt_allowed($keeper, 'page_text', $page_id);
		}, array(5, 6, 7, 8, 0));
	};
	$none = array(false, false, false, false, false);

	pg_assert_same($none, $may(), 'no right of its own');
	pg_assert_same(array(true, true, false, false, false), \PgKeeperWordsTest\ws_keeper_words_within(site_keeper_words_test_job(), array(5, 6, 7), $may), 'the pages the gate gives alone');
	pg_assert_same($none, $may(), 'taken back after it returned');

	try {
		\PgKeeperWordsTest\ws_keeper_words_within(site_keeper_words_test_job(), array(5), function () {
			throw new RuntimeException('broken');
		});
		pg_assert_true(false, 'the exception goes on');
	} catch (RuntimeException $broken) {
		pg_assert_same('broken', $broken->getMessage());
	}

	pg_assert_same($none, $may(), 'and after it threw');

	$inner = \PgKeeperWordsTest\ws_keeper_words_within(site_keeper_words_test_job(), array(5), function () use ($may) {
		return array(\PgKeeperWordsTest\ws_keeper_words_within(site_keeper_words_test_job(), array(6), $may), $may());
	});
	pg_assert_same(array(array(false, true, false, false, false), array(true, false, false, false, false)), $inner, 'one inside another adds nothing to it');

	pg_assert_same($none, \PgKeeperWordsTest\ws_keeper_words_within(site_keeper_words_test_job(array('actor_id' => 3)), array(5), $may), 'another assistant\'s job lets nothing');
}

function test_site_keeper_words_change_no_role_and_no_other_right()
{
	site_keeper_words_test_load();
	$site = &site_keeper_words_test_site();
	$site = array('gate' => array(5 => 'apply'));
	$keeper = site_keeper_words_test_keeper();

	$inside = \PgKeeperWordsTest\ws_keeper_words_within(site_keeper_words_test_job(), array(5), function () use ($keeper) {
		return array(pg_designer_is_full($keeper), pg_design_ai_user_may($keeper), ws_assist_fn_allowed($keeper, 'form_new', 0), ws_assist_pt_allowed(array('id' => 3, 'role' => 2), 'page_text', 5));
	});

	pg_assert_same(array(false, false, false, false), $inside, 'it designs no page, makes no form, and lets no person through');
	pg_assert_same(2, $keeper['role']);
	pg_assert_true(ws_assist_pt_allowed(array('id' => 3, 'role' => 1), 'page_text', 5), 'a person as before');
}

function test_site_keeper_words_a_person_s_yes_is_not_asked_of_the_gate()
{
	site_keeper_words_test_load();
	$site = &site_keeper_words_test_site();
	$site = array('gate' => array(), 'never' => array(6));
	$let = function () {
		return ws_keeper_words_let();
	};

	pg_assert_same(array(), \PgKeeperWordsTest\ws_keeper_words_within(site_keeper_words_test_job(), array(5), $let));
	pg_assert_same(array(5), \PgKeeperWordsTest\ws_keeper_words_within(site_keeper_words_test_job(), array(5, 6), $let, true), 'but for a page that is left alone');
}

function test_site_keeper_words_open_by_the_duty()
{
	$duty = array('can' => true, 'areas' => array('page_text' => 'read'));

	pg_assert_false(ws_keeper_words_open(null, 5));
	pg_assert_false(ws_keeper_words_open($duty, 5), 'reading is no writing');
	pg_assert_false(ws_keeper_words_open(array('can' => false, 'areas' => array('page_text' => 'apply')), 5));
	pg_assert_false(ws_keeper_words_open(array('can' => true, 'areas' => array('page_text' => 'apply')), 0), 'a page is named');
}

function test_site_keeper_words_keep_the_marks_inside_a_line()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php';
	$keep = function ($from, $to, $key = 'a:markdown') {
		return ws_keeper_words_keep(array($key => $from), array($key => $to));
	};

	foreach (array(
		array('Hello world', 'Hello **world**'),
		array('Hello **world**', 'Hello world'),
		array('Hello world', 'Hello _world_'),
		array('Hello *world*', 'Hello **world**'),
		array('Hello world', 'Hello ~~world~~'),
		array('Hello world', 'Hello `world`'),
		array('Hello **world**', 'Hello \**world**'),
		array('a | b | c', 'a | b c'),
		array("**a** b\nc", "a b\n**c**"),
	) as $pair) {
		pg_assert_false($keep($pair[0], $pair[1]), $pair[0] . ' => ' . $pair[1]);
	}

	foreach (array(
		array('Teh **big** snake_case is 5*3', 'The **large** snake_case is 5*3'),
		array('Set teh name', 'Set the user_name'),
		array('Türkçe_ad teh', 'the'),
		array('a | teh | c', 'a | the | c'),
	) as $pair) {
		pg_assert_true($keep($pair[0], $pair[1]), $pair[0] . ' => ' . $pair[1]);
	}

	pg_assert_true($keep('Hello world', 'Hello *world*', 'a:text'), 'in a text that is no Markdown a star is a sign like any other');
}

function test_site_keeper_words_keep_every_mark()
{
	$from = array('a:text' => 'See <a href="/team">our teem</a> {var:1} ^^phone^^ at www.a.example.', 'a:markdown' => "# Teh list\n\n- [one](/one)\n- two");
	$to = function ($key, $search, $replace) use ($from) {
		return ws_keeper_words_keep($from, array($key => str_replace($search, $replace, $from[$key])));
	};

	pg_assert_true($to('a:text', 'teem', 'team'));
	pg_assert_true($to('a:markdown', 'Teh', 'The'));
	pg_assert_true($to('a:markdown', '[one]', '[two]'), 'a link\'s own words');

	foreach (array(
		'a link target'       => array('a:text', '/team', '/other'),
		'a tag'               => array('a:text', 'See', '<b>See</b>'),
		'a tag left open'     => array('a:text', 'See', '<img onerror=x '),
		'a tag taken out'     => array('a:text', '</a>', ''),
		'an attribute'        => array('a:text', '<a ', '<a onclick="x" '),
		'a place of the site' => array('a:text', '^^phone^^', '^^other^^'),
		'a value'             => array('a:text', '{var:1}', ''),
		'an address'          => array('a:text', 'www.a.example', 'www.b.example'),
		'a new address'       => array('a:text', 'See', 'See https://b.example'),
		'a script address'    => array('a:text', 'See', 'javascript:x'),
		'a mail address'      => array('a:text', 'See', 'x@b.example'),
		'a Markdown target'   => array('a:markdown', '(/one)', '(/two)'),
		'a Markdown link'     => array('a:markdown', 'two', '[two](/two)'),
		'a new line'          => array('a:markdown', 'two', "two\n- three"),
		'a new heading'       => array('a:markdown', '- two', '## two'),
	) as $what => $case) {
		pg_assert_false($to($case[0], $case[1], $case[2]), $what);
	}

	pg_assert_false(ws_keeper_words_keep(array('a:text' => 'x<script>let a = 1</script>'), array('a:text' => 'x<script>let a = 2</script>')), 'what a script holds');
	pg_assert_false(ws_keeper_words_keep($from, array('b:text' => 'x')), 'a text the page has not');
}

function test_site_keeper_words_are_saved_and_nothing_else()
{
	site_keeper_words_test_load();
	$site = &site_keeper_words_test_site();
	$tree = site_keeper_words_test_tree();
	$site = array('tree' => $tree);
	$save = function ($words) {
		return \PgKeeperWordsTest\ws_keeper_words_saved(site_keeper_words_test_keeper(), 5, $words);
	};

	$saved = $save(array('sd_2:text' => 'We receive guests', 'sd_3:text' => 'Our <a href="/team">team</a> of six.'));
	pg_assert_same('', $saved['error']);
	pg_assert_same($tree, ws_keeper_words_laid($saved['tree'], array('sd_2:text' => 'We recieve guests', 'sd_3:text' => 'Our <a href="/team">teem</a> of six.')), 'with the old words back it is the page it was');
	pg_assert_same('We receive guests', $saved['tree']['children'][0]['props']['text']);

	pg_assert_contains('Only the words', $save(array('sd_3:text' => 'Our <a href="/x">team</a> of six.'))['error'], 'refused, not cleaned');
	pg_assert_same(null, $save(array('sd_3:text' => 'Our team of six.'))['tree']);
	pg_assert_contains('no longer on the page', $save(array('sd_9:text' => 'x'))['error']);

	$alt = array_keys(array_filter(ws_assist_pt_words($tree), function ($text) {
		return $text === 'A hous';
	}));
	pg_assert_same(1, count($alt), 'the text of a picture is a text of the page');
	pg_assert_contains('page\'s design', $save(array($alt[0] => 'A house'))['error'], 'a text the save would not take is said, never lost in silence');

	$site['adds'] = function ($tree) {
		$tree['children'][1]['props']['class'] = 'big';

		return $tree;
	};
	pg_assert_contains('page\'s design', $save(array('sd_2:text' => 'We receive guests'))['error'], 'a page that changes otherwise is not written');

	$site = array();
	pg_assert_same('no page', $save(array('sd_2:text' => 'x'))['error']);
}

function test_site_keeper_words_are_given_to_read()
{
	site_keeper_words_test_load();
	$site = &site_keeper_words_test_site();
	$site = array('tree' => site_keeper_words_test_tree(), 'duty' => array('can' => true, 'areas' => array('page_text' => 'read')));
	$read = function ($job, $type = 'page', $present = array('title' => 'x')) {
		return \PgKeeperWordsTest\ws_keeper_words_read($present, $job, $type, 5);
	};

	pg_assert_true(in_array('Our <a href="/team">teem</a> of six.', $read(site_keeper_words_test_job())['words'], true), 'as propose_page_text finds them');
	pg_assert_false(in_array('A hous', $read(site_keeper_words_test_job())['words'], true), 'what the save would not take is not given');
	pg_assert_same(array('sd_2:text', 'sd_3:text'), array_keys(ws_assist_pt_words(ws_keeper_words_shown(site_keeper_words_test_tree()))));
	pg_assert_same(array('title' => 'x'), $read(site_keeper_words_test_job(), 'product'));
	pg_assert_same(array('error' => 'x'), $read(site_keeper_words_test_job(), 'page', array('error' => 'x')));
	pg_assert_same(array('title' => 'x'), $read(site_keeper_words_test_job(array('actor_id' => 3))), 'another assistant reads as before');
	pg_assert_true(isset($read(site_keeper_words_test_job(array('actor_id' => 3, 'rehearsed' => $site['duty'])))['words']), 'a rehearsal reads as the duty will');

	$site['duty']['areas'] = array('page_info' => 'apply');
	pg_assert_same(array('title' => 'x'), $read(site_keeper_words_test_job()), 'a duty without the area');

	$given = ws_keeper_words_given(array(str_repeat('a', WS_KEEPER_WORDS_READ - 1), 'bb', 'c'));
	pg_assert_same(1, count($given['words']));
	pg_assert_contains('2 more texts', $given['words_note'], 'what is left out is said');
}

function test_site_keeper_words_every_reason_has_its_sentence()
{
	$context = array('title' => 'strval', 'place' => function () {
		return '';
	});
	$codes = array();
	$source = '';

	foreach (array('assist_jobs', 'site_keeper_waiting', 'site_keeper_mend', 'site_keeper_words') as $file) {
		preg_match_all("/'not_done', array\\('why' => ([^,]+),|return array\\('why' => ('page_words')/", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php'), $found);
		$source .= implode(' ', $found[1]) . ' ' . implode(' ', $found[2]) . ' ';
	}

	preg_match_all("/'why' => ([^,;]+)/", pg_test_function_source('ws_keeper_not_done') . pg_test_function_source('ws_keeper_held_apart') . pg_test_function_source('ws_keeper_tell_not_done'), $found);
	preg_match_all("/'([a-z_]+)'/", $source . implode(' ', $found[1]), $found);
	$codes = array_unique($found[1]);
	pg_assert_true(count($codes) >= 12, 'the codes are read: ' . implode(' ', $codes));

	$said = array();

	foreach (array_merge($codes, array('outside')) as $code) {
		$said[$code] = ws_assist_record_sentence(array('kind' => 'not_done', 'values' => array('why' => $code, 'names' => array())), $context)['text'];
	}

	// A code nobody wrote a sentence for reads as "outside the permission".
	pg_assert_same(count($said), count(array_unique($said)), 'each its own: ' . json_encode($said));

	foreach (array('never', 'open', 'rules') as $reason) {
		$line = ws_assist_record_sentence(array('kind' => 'not_done', 'values' => array('why' => 'page_words', 'reason' => $reason, 'page' => 'about-us', 'names' => array())), $context);
		pg_assert_same(array('about-us', ws_keeper_mend_said($reason)), $line['detail'], 'the page and why: ' . $reason);
		pg_assert_true(ws_keeper_mend_said($reason) !== '');
	}
}

function test_site_keeper_words_the_site_is_named_only_when_it_holds()
{
	site_keeper_words_test_load();
	$site = &site_keeper_words_test_site();
	$duty = array('can' => true, 'areas' => array('page_text' => 'apply'), 'templates' => array(8));
	$held = array('why' => 'site', 'names' => array());
	$why = function ($type, $id, $more = array()) use (&$site, $duty, $held) {
		$site = $more;
		$told = \PgKeeperWordsTest\ws_keeper_held_apart(site_keeper_words_test_job(), $duty, $type, $id, $held);

		return implode(' ', array_filter(array_merge(array($told['why']), $told['names'], array($told['reason'] ?? ''))));
	};

	pg_assert_same('site', $why('page_text', 5));
	pg_assert_same('page_words never', $why('page_text', 6, array('never' => array(6))));
	pg_assert_same('gone', $why('page_text', 7, array('gone' => array(7))));
	pg_assert_same('template', $why('page_text', 8));
	pg_assert_same('right product', $why('product', 5, array('no_right' => array('product'))));
}

function test_site_keeper_words_a_job_that_was_held_did_not_find_nothing()
{
	$job = function ($kinds, $outcome = 'nothing', $status = 'done') {
		return array('status' => $status, 'outcome' => $outcome, 'log' => implode('', array_map(function ($kind) {
			return ws_assist_log_line(array('t' => 1, 'kind' => $kind, 'values' => array('why' => 'right'), 'tokens' => 0, 'item' => 0));
		}, $kinds)));
	};

	pg_assert_true(ws_assist_nothing_held($job(array('started', 'not_done'))));
	pg_assert_false(ws_assist_nothing_held($job(array('started'))));
	pg_assert_false(ws_assist_nothing_held($job(array('not_done'), 'applied')));
	pg_assert_false(ws_assist_nothing_held($job(array('not_done'), 'nothing', 'running')));
	pg_assert_true(ws_assist_nothing_held($job(array('proposed', 'not_done'), 'rejected')), 'set aside by the site itself');
	pg_assert_false(ws_assist_nothing_held($job(array('proposed', 'not_done', 'decided'), 'rejected')), 'refused by a person');

	$counts = array('pending' => 0, 'questions' => 0, 'applied' => 0);
	pg_assert_same(lang('Nothing was changed'), ws_assist_job_pill($job(array('not_done')), 'done', $counts)['label']);
	pg_assert_same(ws_assist_card_pill('done', 'nothing', $counts), ws_assist_job_pill($job(array('started')), 'done', $counts), 'a run that found nothing says so');
}

function test_site_keeper_words_who_may_give_the_area()
{
	$plan = ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'duties' => array(array('key' => 'a', 'can' => true, 'text' => 'x', 'areas' => array('page_text' => 'apply', 'page_info' => 'read')))));
	$cut = ws_keeper_plan_cut($plan, array('areas' => array('page_text' => 'off', 'page_info' => 'apply'), 'scope' => array('folder' => null)))['duties'][0];

	pg_assert_same('off', ws_keeper_holder_area('page_text', 'read', false), 'who may not design pages gives none of it');
	pg_assert_same('apply', ws_keeper_holder_area('page_text', 'apply', true));
	pg_assert_same(array('page_info' => 'read'), $cut['areas']);
	pg_assert_true(in_array(array('code' => 'right', 'about' => 'page_text'), $cut['notes'], true), 'said among what was left out');
	pg_assert_false(ws_keeper_area_open('form_new', ''), 'a form no keeper can make is offered to no duty');
	pg_assert_true(ws_keeper_area_open('page_text', ''));
	pg_assert_contains(lang(ws_assist_areas()['form_new']['label']), ws_keeper_note_text(array('code' => 'hand', 'about' => 'form_new')));
}

function test_site_keeper_words_a_form_leaves_a_plan_that_held_it()
{
	$stored = array('key' => 'a', 'can' => true, 'text' => 'x', 'areas' => array('form_new' => 'apply', 'page_info' => 'read'));
	$duty = ws_keeper_duty($stored);

	pg_assert_same(array('page_info' => 'read'), $duty['areas'], 'no run is given it again');
	pg_assert_same(array(array('code' => 'hand', 'about' => 'form_new')), $duty['notes'], 'and the card says so');
	pg_assert_same($duty['notes'], ws_keeper_duty($duty)['notes'], 'once');
	pg_assert_same(array(), ws_keeper_duty(array('areas' => array('page_info' => 'read')) + $stored)['notes']);
}

// What the step offers at "Applies" is done by the keeper's own account, or
// by a way of its own that is named here with the test that holds it.
function test_site_keeper_words_every_offered_area_can_be_done()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
	$keeper = array('users' => false, 'designs' => false) + ws_viewer_rights(array('id' => PG_SITE_KEEPER_ID, 'role' => 2, 'member' => true, 'assign' => true, 'board' => true, 'settings' => false, 'replies' => false), array());
	$ways = array(
		'page_text'    => 'ws_keeper_words_within',
		'page_new'     => 'ws_keeper_page_allowed',
		'page_publish' => 'ws_keeper_page_allowed',
	);
	$apart = array('page_design' => 'ws_keeper_designer', 'makes' => 'ws_assist_making_run');
	$types = ws_change_types();
	$asked = 0;

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');

	foreach (ws_assist_area_rows() as $area => $row) {
		if (!$row['ready'] || (!ws_keeper_area_open($area, '') && !ws_keeper_area_open($area, 'mend_pages')) || !in_array('apply', ws_assist_area_levels($area), true)) {
			continue;
		}

		if (!$row['kinds']) {
			pg_assert_true(isset($apart[$area]) && function_exists($apart[$area]), $area . ' holds no kind: say how the keeper does it');
			continue;
		}

		$duty = ws_keeper_duty(array('key' => 'a', 'can' => true, 'text' => 'x', 'areas' => array($area => 'apply')));

		foreach ($row['kinds'] as $type => $actions) {
			foreach (isset($types[$type]) ? $actions : array() as $action) {
				$asked++;
				$fields = array_values(array_filter(array_keys((array) $types[$type]['fields']), function ($field) use ($type, $action, $types) {
					return !ws_keeper_by_name($type, $action, array($field), $types);
				}));

				if ($fields && !in_array($type, array('page_publish'), true)) {
					pg_assert_same('apply', ws_keeper_gate_allows($duty, $type, $action, array($fields[0]), null, $types), $area . ': ' . $type . '.' . $action);
				}

				pg_assert_true(isset($ways[$type]) ? function_exists($ways[$type]) : ws_change_allowed($keeper, $type, 0),
					$area . ' is offered at "Applies", and the keeper\'s account may not do ' . $type . '.' . $action);
			}
		}
	}

	pg_assert_true($asked >= 15, 'the areas are walked: ' . $asked);
	pg_assert_false(ws_change_allowed($keeper, 'form_new', 0), 'the account makes no form, and none is offered');
}

function test_site_keeper_words_the_mail_fields_of_a_product_are_nobody_s_to_allow()
{
	$names = ws_keeper_tier3_names('ai');
	$duty = ws_keeper_duty(array('key' => 'a', 'can' => true, 'text' => 'x', 'areas' => array('products' => 'apply')));

	foreach (array('gift_card_email_page_id', 'order_receipt_bcc_email_address', 'email_page_id', 'email_bcc') as $field) {
		pg_assert_false(isset($names['product.update.' . $field]), $field . ' is not offered');
		pg_assert_same('read', ws_keeper_gate_allows($duty, 'product', 'update', array($field)), $field . ' is not in the area');
	}

	pg_assert_true(isset(ws_keeper_never_topics()['mails']), 'and the step says so');
}

// What a pattern could not read to its end is not the same on both sides.
function test_site_keeper_words_that_cannot_be_read_do_not_pass()
{
	$long = '<!-- ' . str_repeat('red lamp ', 2000);

	foreach (array(
		'a broken text'     => array("Teh\xC3 lamp", "The\xC3 lamp", null),
		'a long text'       => array('Teh ' . $long, 'The ' . $long, 1000),
		'at once'           => array('Teh lamp', 'The lamp', 0),
	) as $what => $case) {
		foreach (array('a:text', 'a:markdown') as $key) {
			$read = null;
			$keep = function () use ($case, $key, &$read) {
				return ws_keeper_words_keep(array($key => $case[0]), array($key => $case[1]), $read);
			};
			pg_assert_false(($case[2] === null) ? $keep() : pg_test_patterns_stopped($keep, $case[2]), $what . ', ' . $key);
			pg_assert_same(false, $read, $what . ', ' . $key);
		}

		if ($case[2] !== null) {
			$read = null;
			pg_assert_true(ws_keeper_words_keep(array('a:markdown' => $case[0]), array('a:markdown' => $case[1]), $read), $what . ' that is read');
			pg_assert_same(true, $read);
		}
	}

	// The lines and the marks in them, each reading alone.
	foreach (array('ws_keeper_words_marks' => 'One <b>', 'ws_keeper_words_lines' => '# One', 'ws_keeper_words_inline' => '**One**') as $name => $text) {
		$read = null;
		$found = $name($text, $read);
		pg_assert_same(true, $read, $name);
		pg_assert_true((bool) array_filter($found), $name);
		pg_test_patterns_stopped(function () use ($name, $text, &$read) {
			return $name($text, $read);
		});
		pg_assert_same(false, $read, $name);
	}
}

function test_site_keeper_words_that_cannot_be_read_are_not_saved()
{
	site_keeper_words_test_load();
	$site = &site_keeper_words_test_site();
	$site = array('tree' => site_keeper_words_test_tree());
	$saved = pg_test_patterns_stopped(function () {
		return \PgKeeperWordsTest\ws_keeper_words_saved(site_keeper_words_test_keeper(), 5, array('sd_2:text' => 'We receive guests'));
	});
	pg_assert_same(null, $saved['tree']);
	pg_assert_true($saved['error'] !== '', 'nothing is written');
	$site = array();
}
