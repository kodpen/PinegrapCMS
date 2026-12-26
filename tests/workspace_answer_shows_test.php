<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an answer of the Assistant shows: no tag left as text
 * (includes/workspace/kind_tags.php, every kind of ws_change_types() and
 * every tag the code writes), the leave card closed once nothing is left to
 * decide, the job that goes on by itself under a leave, once
 * (assistant_talk_leave.php), and the rows of a variant set and of a bulk
 * change under "Compare" (assistant_talk_cards.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_answer_shows_no_kind_left_raw()
{
	$keys = ws_tag_type_keys();
	$types = ws_change_types();

	pg_assert_true(count($types) > 20, 'the kinds are read');

	foreach ($types as $kind => $info) {
		$text = ws_tokens_normalise('Look at <#' . $kind . ':5>.');

		if (in_array($kind, array('user'), true)) {
			continue;
		}

		foreach (ws_tokens($text) as $token) {
			pg_assert_true(in_array($token['type'], $keys, true), $kind . ' reads as a tag that is drawn');
		}

		$left = preg_replace('/<#(' . ws_token_types_pattern() . '):5>/', '', $text);
		pg_assert_true(strpos($left, '<#') === false, 'the kind ' . $kind . ' leaves no raw tag: ' . $text);
		pg_assert_true($text !== 'Look at .', 'the kind ' . $kind . ' leaves a word');

		// A kind whose card heads itself by a tag names one that is drawn.
		if ((string) $info['tag'] !== '') {
			pg_assert_true(in_array($info['tag'], $keys, true), $kind . ' has a tag that is drawn');
		} elseif (!in_array($kind, $keys, true)) {
			pg_assert_contains((string) $info['label'] . ' #5', $text, $kind . ' reads as its label');
		}
	}

	pg_assert_same('Look at <#product:5>', ws_tokens_normalise('Look at <#stock:5>'), 'a kind of a tagged record becomes that record\'s tag');
	pg_assert_same('See <#product:5> and <@user:3>', ws_tokens_normalise('See <#product:5> and <@user:3>'), 'a real tag stays');
	pg_assert_same('Write <#nothing:5>', ws_tokens_normalise('Write <#nothing:5>'), 'a word nobody knows is not a kind: the text of a person stays');
}

function test_answer_shows_every_written_tag_is_drawn()
{
	$keys = ws_tag_type_keys();
	$found = array();
	$files = array_merge(glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php'));

	foreach ($files as $file) {
		preg_match_all("/['\"]<#([a-z_]+):['\"]/", file_get_contents($file), $matches);

		foreach ($matches[1] as $type) {
			$found[$type] = basename($file);
		}
	}

	pg_assert_true(count($found) >= 10, 'the tags the code writes are found');

	foreach ($found as $type => $file) {
		pg_assert_true(in_array($type, $keys, true), $file . ' writes the tag ' . $type . ', which is drawn');
	}

	foreach ($keys as $type) {
		if (!in_array($type, array('user', 'dept', 'app'), true)) {
			pg_assert_true(ws_tag_neutral_label($type, 5) !== lang('a record'), 'the tag ' . $type . ' has a word of its own');
		}
	}
}

function test_answer_shows_names_only_to_who_may_open()
{
	$types = array('product_attribute' => array('label' => 'Product attribute', 'tag' => ''));
	$names = function ($type, $id) {
		return ($id === 5) ? 'Size' : '';
	};

	pg_assert_same('Apply “Size” (Product attribute) first.', ws_kind_tags_said('Apply <#product_attribute:5> first.', $types, $names));
	pg_assert_same('The attribute “Size” is there.', ws_kind_tags_said('The attribute “Size” <#product_attribute:5> is there.', $types, $names), 'a name written beside it is not said twice');
	pg_assert_same('Apply Product attribute #6 first.', ws_kind_tags_said('Apply <#product_attribute:6> first.', $types, $names), 'no name for a record the reader may not open');
	pg_assert_same('Apply Product attribute #5 first.', ws_kind_tags_said('Apply <#product_attribute:5> first.', $types), 'nor where others read the answer');
	pg_assert_same('See a record.', ws_kind_tags_said('See <#menu_thing:5>.', $types, null, true), 'an answer keeps no tag of an unknown kind either');

	$own = pg_test_function_source('ws_answer_tags_said');
	pg_assert_contains('ws_answer_record_name($viewer', $own, 'the name is asked for the reader');
	pg_assert_contains('ws_change_allowed(', pg_test_function_source('ws_answer_record_name'), 'and with the reader\'s rights');
	pg_assert_contains('ws_answer_tags_said(', pg_test_function_source('ws_ai_deliver'), 'Pinegrap AI\'s answer');
	pg_assert_contains('ws_answer_tags_said(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php'), 'Claude\'s answer');
}

function test_answer_shows_leave_card_closes()
{
	// (leave, cards, more, waiting, proposed)
	pg_assert_same('none', ws_talk_leave_state(null, 3, true, 0, 3), 'everything decided: closed, also while more steps follow');
	pg_assert_same('none', ws_talk_leave_state(null, 1, true, 0, 1), 'one change decided: closed');
	pg_assert_same('ask', ws_talk_leave_state(null, 3, true, 1, 3), 'one still waits: open');
	pg_assert_same('ask', ws_talk_leave_state(null, 0, true, 0, 0), 'nothing proposed yet: the leave is what is decided');
	pg_assert_same('none', ws_talk_leave_state(null, 2, false, 0, 2));
}

function test_answer_shows_job_goes_on()
{
	$applied = array('status' => 'applied');
	$entry = array('stands' => true, 'go_on' => 9, 'newest' => true, 'waiting' => 0);

	pg_assert_same('on', ws_talk_job_next($entry, array($applied, $applied)), 'under a leave, all applied');
	pg_assert_same('on', ws_talk_job_next($entry, array()), 'an answer with no change of its own');
	pg_assert_same('', ws_talk_job_next(array('stands' => false) + $entry, array($applied)), 'no leave: "Go on" is pressed');
	pg_assert_same('', ws_talk_job_next(array('go_on' => 0) + $entry, array($applied)), 'nothing follows, or it was taken up');
	pg_assert_same('', ws_talk_job_next(array('newest' => false) + $entry, array($applied)), 'the person asked something else since');
	pg_assert_same('', ws_talk_job_next(array('waiting' => 1) + $entry, array($applied)), 'a change of the job waits');
	pg_assert_same('', ws_talk_job_next($entry, array($applied, array('status' => 'pending'))), 'a card waits (a task, a design)');
	pg_assert_same('', ws_talk_job_next($entry, array(array('status' => 'applying'))), 'a bulk change is being written');
	pg_assert_same('failed', ws_talk_job_next($entry, array($applied, array('status' => 'failed'))));
	pg_assert_same('failed', ws_talk_job_next($entry, array(array('status' => 'stale'))));
	pg_assert_same('failed', ws_talk_job_next(array('waiting' => 1) + $entry, array(array('status' => 'pending', 'trouble' => 'No.'))), 'refused under the leave');
	pg_assert_same('dismissed', ws_talk_job_next($entry, array($applied, array('status' => 'dismissed'))));
	pg_assert_same('dismissed', ws_talk_job_next($entry, array(array('status' => 'undone'))));

	foreach (array('failed', 'dismissed') as $why) {
		pg_assert_true(ws_talk_job_stopped($why) !== '', $why . ' says why');
	}

	pg_assert_same('', ws_talk_job_stopped('on'));
	pg_assert_same('', ws_talk_job_stopped(''));
}

function test_answer_shows_job_taken_up_once()
{
	$id = 999999911;
	$path = ws_talk_work_path($id);
	@unlink($path);
	ws_talk_work_file_change($id, function ($file) {
		$file['more'] = true;

		return $file;
	});

	$claim = ws_talk_job_claim($id, 1000);
	pg_assert_true($claim !== 0, 'the first press takes it');
	pg_assert_same(0, ws_talk_job_claim($id, 1001), 'the second press, tab or reload does not');
	pg_assert_same(false, ws_talk_job_can_go_on(array('status' => 'answered'), ws_talk_work_file($id), 0, 1001), 'nor is it offered');

	ws_talk_job_release($id, $claim);
	pg_assert_same(true, ws_talk_job_can_go_on(array('status' => 'answered'), ws_talk_work_file($id), 0, 1002), 'a line that was not sent gives it back');

	$claim = ws_talk_job_claim($id, 2000);
	pg_assert_same(true, ws_talk_job_can_go_on(array('status' => 'answered'), ws_talk_work_file($id), 0, 2000 + WS_TALK_JOB_CLAIM + 1), 'a broken request does not hold it');
	pg_assert_true(ws_talk_job_claim($id, 2000 + WS_TALK_JOB_CLAIM + 1) !== 0);
	ws_talk_job_release($id, $claim);
	pg_assert_same(0, ws_talk_job_claim($id, 2000 + WS_TALK_JOB_CLAIM + 2), 'a late one gives back its own claim only');

	@unlink($path);

	$send = pg_test_function_source('pg_assistant_talk_send');
	pg_assert_true(strpos($send, 'ws_talk_job_claim(') < strpos($send, "ws_handle_action('ws_send'"), 'claimed before the line is sent');
	pg_assert_contains('ws_talk_job_release(', $send);
}

function test_answer_shows_refusal_kept()
{
	$cards = ws_talk_cards_refused(array(
		array('id' => 4, 'status' => 'pending'),
		array('id' => 5, 'status' => 'applied'),
		array('id' => 'task:4', 'status' => 'pending'),
	), array('4' => 'You may not.', '5' => 'Old.'));

	pg_assert_same('You may not.', $cards[0]['trouble'] ?? '');
	pg_assert_same('', $cards[1]['trouble'] ?? '', 'a decided card keeps its own line');
	pg_assert_same('', $cards[2]['trouble'] ?? '');
	pg_assert_contains('ws_talk_refused_keep(', pg_test_function_source('ws_talk_leave_apply'), 'kept when it is refused under the leave');
	pg_assert_contains('ws_talk_refused_keep(', pg_test_function_source('ws_talk_decide_all'), 'and by "Apply all"');
}

function test_answer_shows_rows_under_compare()
{
	$rows = array();

	for ($i = 1; $i <= 60; $i++) {
		$rows[] = array('sku' => 'TEE-' . $i, 'options' => array('Red', 'M'), 'price' => '10.00', 'manual' => ($i === 2));
	}

	$set = array('id' => 3, 'type' => 'variant_set', 'type_label' => 'Variant set', 'action' => 'create', 'status' => 'pending', 'can_apply' => true, 'fields' => array(
		array('label' => 'Name', 'from' => '', 'to' => 'Tee', 'html' => ''),
		array('label' => 'Variants', 'from' => '', 'to' => '60', 'html' => '', 'matrix' => array('head' => array('Colour', 'Size', 'SKU', 'Price'), 'rows' => $rows, 'manual' => 'Price typed for this variant')),
	));
	$table = ws_talk_change_card($set, '')['table'];

	pg_assert_same(array('Colour', 'Size', 'SKU', 'Price'), $table['head']);
	pg_assert_same(WS_TALK_COMPARE_ROWS, count($table['rows']), 'a long list is cut');
	pg_assert_same(60 - WS_TALK_COMPARE_ROWS, $table['more'], 'and says how many more');
	pg_assert_same(array('Red', 'M', 'TEE-1', '10.00'), $table['rows'][0]);
	pg_assert_same('10.00 *', $table['rows'][1][3], 'a typed price is marked');
	pg_assert_same('* Price typed for this variant', $table['note']);

	$bulk = array('id' => 4, 'type' => 'product', 'type_label' => 'Product', 'action' => 'bulk', 'status' => 'pending', 'can_apply' => true, 'fields' => array(),
		'bulk' => array('total' => 80, 'rows' => array(array('label' => 'Mug', 'from' => '10', 'to' => '11'), array('label' => 'Cup', 'from' => '', 'to' => '9'))));
	$table = ws_talk_change_card($bulk, '')['table'];
	pg_assert_same(3, count($table['head']));
	pg_assert_same(array('Mug', '10', '11'), $table['rows'][0]);
	pg_assert_same(78, $table['more'], 'counted from the records it reaches');

	$bulk['bulk']['create'] = true;
	$table = ws_talk_change_card($bulk, '')['table'];
	pg_assert_same(array('Mug', '11'), $table['rows'][0], 'new records have no before');

	$bulk['hidden'] = true;
	pg_assert_same(null, ws_talk_change_card($bulk, '')['table'], 'nothing for a reader who may not see it');

	// A new record whose lines pass the card's rows shows them all.
	$quote = array('id' => 6, 'type' => 'erp_quote', 'action' => 'create', 'status' => 'pending', 'fields' => array());

	for ($i = 1; $i <= 9; $i++) {
		$quote['fields'][] = array('label' => 'Line ' . $i, 'from' => '', 'to' => 'x' . $i, 'html' => '');
	}

	pg_assert_same(9, count(ws_talk_change_card($quote, '')['table']['rows']));
	$quote['fields'] = array_slice($quote['fields'], 0, 3);
	pg_assert_same(null, ws_talk_change_card($quote, '')['table'], 'one that fits its card needs none');
}

function test_answer_shows_bulk_rows_kept()
{
	$sample = array();

	for ($i = 1; $i <= 30; $i++) {
		$sample[] = array('label' => 'R' . $i, 'from' => '1', 'to' => '2');
	}

	$row = array('fields' => json_encode(array('type' => 'product', 'action' => 'delete', 'field' => '', 'operation' => '')), 'snapshot' => json_encode(array('matched' => 40, 'sample' => $sample)));
	$shown = ws_bulk_present($row);
	pg_assert_same(WS_BULK_SAMPLE, count($shown['sample']), 'the card keeps its few');
	pg_assert_same(30, count($shown['rows']), 'the rest is for Compare');

	$row['fields'] = json_encode(array('type' => 'product', 'action' => 'update', 'operation' => 'pictures', 'field' => 'images', 'value' => 'add', 'rows' => array()));
	pg_assert_same(30, count(ws_bulk_present($row)['sample']), 'a card of pictures holds every row');
}

function test_answer_shows_drawn_once_settled()
{
	pg_assert_same(false, ws_talk_job_settling(array(), 1000));
	pg_assert_same(true, ws_talk_job_settling(array('settling' => 1000), 1005), 'its changes are being applied');
	pg_assert_same(false, ws_talk_job_settling(array('settling' => 1000), 1001 + WS_TALK_JOB_CLAIM), 'a call that broke off holds nothing');

	pg_assert_contains('ws_talk_job_settled_lines($talk, $read)', pg_test_function_source('pg_assistant_talk_sync'));
	pg_assert_contains('ws_talk_job_settled($row)', pg_test_function_source('ws_talk_job_answered'));
	pg_assert_same(2, substr_count(file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php'), 'ws_talk_job_settled($row)'), 'an answer sent back to the model holds nothing');

	foreach (array('ai.php', 'api_claude.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		pg_assert_true((strpos($source, 'ws_talk_job_settle($row)') > 0) && (strpos($source, 'ws_talk_job_settle($row)') < strpos($source, 'ws_talk_job_answered($row')), $file . ' marks the answer before it is stored');
	}
}

function test_answer_shows_lines_read_again()
{
	pg_assert_same(array(4, 9), pg_assistant_talk_again('4,9,4'));
	pg_assert_same(array(), pg_assistant_talk_again('4;DROP'));
	pg_assert_same(array(), pg_assistant_talk_again(array(4)));
	pg_assert_same(20, count(pg_assistant_talk_again(implode(',', range(1, 60)))));
}

// A talk read between the answer's line and its changes: the line is held,
// then drawn whole, and the job goes on.
function test_answer_shows_never_half_done()
{
	$id = 999999912;
	$path = ws_talk_work_path($id);
	@unlink($path);
	$lines = array(array('id' => 40), array('id' => 41));
	$ids = function ($lines) {
		return array_column($lines, 'id');
	};
	$leave = array('stands' => true, 'go_on' => $id, 'newest' => true);

	// The mark, then the stored line, its change still waiting.
	ws_talk_work_file_change($id, function ($file) {
		$file['settling'] = time();

		return $file;
	});
	pg_assert_same('', ws_talk_job_next(array('waiting' => 1) + $leave, array(array('status' => 'pending'))), 'drawn now, the job would never go on');
	pg_assert_same(array(40), $ids(ws_talk_job_lines_before($lines, array(41 => ws_talk_work_file($id)))), 'so the answer is held');

	// Applied under the leave, the mark off.
	ws_talk_job_settled(array('id' => $id));
	pg_assert_same(array(40, 41), $ids(ws_talk_job_lines_before($lines, array(41 => ws_talk_work_file($id)))), 'the next read draws it');
	pg_assert_same('on', ws_talk_job_next(array('waiting' => 0) + $leave, array(array('status' => 'applied'))), 'and the job goes on');
	@unlink($path);

	// The order in the step: marked, stored, applied; the mark off last.
	foreach (array('ws_ai_finish_answer($row, $state, $text,', 'ws_ai_finish_answer($row, $state, $said,') as $call) {
		$step = pg_test_function_source('ws_ai_step');
		$at = strpos($step, $call);
		pg_assert_true($at > 0, $call . ' is in the step');
		$before = strrpos(substr($step, 0, (int) $at), 'ws_talk_job_settle($row);');
		pg_assert_true(($before !== false) && ($at - $before < 120), 'marked right before ' . $call);
		$after = substr($step, (int) $at, 900);
		pg_assert_true((strpos($after, 'ws_talk_job_answered($row') > 0) && (strpos($after, 'ws_talk_job_settled($row)') > 0), 'settled after it');
	}

	$answered = pg_test_function_source('ws_talk_job_answered');
	pg_assert_true(strpos($answered, 'ws_talk_job_settled($row)') > strpos($answered, 'ws_talk_job_leave_run($row)'), 'the mark goes once the changes are applied');
}
