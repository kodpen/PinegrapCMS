<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the difference drawer of an assistant's proposal
 * (includes/workspace/assist_diff.php): the changed words marked between
 * the value on the site and the proposed one, the drawer's head, tabs and
 * notes, Edit by a person who may approve the proposal and its refusal to
 * anyone else, the card row of an edited change, the rule propose_change
 * takes and the wiring of the drawer's routes. The parts that run queries
 * are read from the source.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// One side of a diff as text, the changed parts in brackets.
function workspace_flow_assist_diff_test_side($segments)
{
	$out = '';

	foreach ($segments as $segment) {
		$out .= ($segment['kind'] === 'same') ? $segment['text'] : (($segment['kind'] === 'del') ? '[-' . $segment['text'] . ']' : '[+' . $segment['text'] . ']');
	}

	return $out;
}

// A waiting change of a blog post's text, as ws_ai_changes keeps it.
function workspace_flow_assist_diff_test_change($fields = array())
{
	return $fields + array(
		'id' => 101, 'status' => 'pending', 'action' => 'update', 'record_type' => 'product', 'record_id' => 8,
		'fields' => json_encode(array(array('name' => 'full_description', 'from' => 'Old words', 'to' => 'New words'), array('name' => 'price', 'from' => 100, 'to' => 120))),
	);
}

// Only the changed words are marked; the words both share stay plain, and
// every changed place is counted once.
function test_workspace_flow_assist_diff_words()
{
	$diff = ws_assist_diff_words('Parcels up to 2 kg cost 89,90 TL, up to 5 kg 109,90 TL.', 'Parcels up to 2 kg cost 104,90 TL, up to 5 kg 129,90 TL. Prices follow the 2026 tariff.');

	pg_assert_same('Parcels up to 2 kg cost [-89,90] TL, up to 5 kg [-109,90] TL.', workspace_flow_assist_diff_test_side($diff['from']));
	pg_assert_same('Parcels up to 2 kg cost [+104,90] TL, up to 5 kg [+129,90] TL.[+ Prices follow the 2026 tariff.]', workspace_flow_assist_diff_test_side($diff['to']));
	pg_assert_same(3, $diff['count']);

	// Two words changed side by side are one place, the space between them marked.
	$joined = ws_assist_diff_words('a b c d', 'a x y d');
	pg_assert_same('a [-b c] d', workspace_flow_assist_diff_test_side($joined['from']));
	pg_assert_same('a [+x y] d', workspace_flow_assist_diff_test_side($joined['to']));
	pg_assert_same(1, $joined['count']);

	// Nothing changed: no marks; a new value: all of it inserted.
	pg_assert_same(0, ws_assist_diff_words('Same text', 'Same text')['count']);
	pg_assert_same(array(array('kind' => 'same', 'text' => 'Same text')), ws_assist_diff_words('Same text', 'Same text')['to']);
	pg_assert_same('[+New text]', workspace_flow_assist_diff_test_side(ws_assist_diff_words('', 'New text')['to']));
	pg_assert_same(array(), ws_assist_diff_words('', 'New text')['from']);

	// Paragraph breaks are kept as they are.
	$lines = ws_assist_diff_words("First line\nSecond line", "First line\nSecond word");
	pg_assert_same("First line\nSecond [-line]", workspace_flow_assist_diff_test_side($lines['from']));

	// A middle too long to compare word by word is laid against the other as one block.
	$long_a = 'Start ' . implode(' ', range(1, 2100)) . ' end';
	$long_b = 'Start ' . implode(' ', range(3000, 5100)) . ' end';
	$long = ws_assist_diff_words($long_a, $long_b);
	pg_assert_same(1, $long['count']);
	pg_assert_same('Start ', $long['from'][0]['text']);
	pg_assert_same(' end', $long['to'][count($long['to']) - 1]['text']);
}

// The markup escapes every word and marks the sides with del and ins.
function test_workspace_flow_assist_diff_side_html()
{
	$diff = ws_assist_diff_words('Price <b>old</b>', 'Price <b>new</b>');

	pg_assert_same('Price <del>&lt;b&gt;old&lt;/b&gt;</del>', ws_assist_diff_side_html($diff['from']));
	pg_assert_same('Price <ins>&lt;b&gt;new&lt;/b&gt;</ins>', ws_assist_diff_side_html($diff['to']));
}

// A text keeps its paragraphs without its markup.
function test_workspace_flow_assist_diff_text_keeps_paragraphs()
{
	$field = array('long', 60000, 'Full description', 'full_description');

	pg_assert_same("First part\n\nSecond part", ws_assist_diff_text('product', 'full_description', $field, '<p>First   part</p><p>Second <b>part</b></p>'));
	pg_assert_same('One &amp; two', h(ws_assist_diff_text('product', 'full_description', $field, 'One &amp; two')));
}

// The head's parts: the proposal's place with the ones before and after,
// the last edit from the record's columns, the address only when it is on
// the site.
function test_workspace_flow_assist_diff_head_parts()
{
	pg_assert_same(array('index' => 2, 'total' => 3, 'prev' => 11, 'next' => 13), ws_assist_diff_place(array(11, 12, 13), 12));
	pg_assert_same(array('index' => 1, 'total' => 3, 'prev' => 0, 'next' => 12), ws_assist_diff_place(array(11, 12, 13), 11));
	pg_assert_same(0, ws_assist_diff_place(array(11), 99)['index']);

	pg_assert_same(array('time' => 500, 'user' => 7), ws_assist_diff_last_edit(array('page_timestamp' => 500, 'page_user' => 7)));
	pg_assert_same(array('time' => 600, 'user' => 3), ws_assist_diff_last_edit(array('timestamp' => 600, 'user' => 3)));
	pg_assert_same(array('time' => 0, 'user' => 0), ws_assist_diff_last_edit(null));

	pg_assert_same('/blog/2026-shipping', ws_assist_diff_address('https://example.com/blog/2026-shipping', 'https://example.com/pinegrap'));
	pg_assert_same('', ws_assist_diff_address('https://example.com/pinegrap/edit_product.php?id=8', 'https://example.com/pinegrap'));
	pg_assert_same('', ws_assist_diff_address('', '/pinegrap'));
}

// "Where it looked" holds the records read in the item's turn and the
// memory entries; "Rule followed" the last rule given for the record.
function test_workspace_flow_assist_diff_notes()
{
	$lines = array(
		array('kind' => 'record_read', 'item' => 4, 'values' => array('title' => 'Shipping costs 2026')),
		array('kind' => 'record_read', 'item' => 5, 'values' => array('title' => 'Another post')),
		array('kind' => 'record_read', 'item' => 4, 'values' => array('title' => 'Shipping costs 2026')),
		array('kind' => 'rule', 'item' => 4, 'values' => array('record_type' => 'product', 'record_id' => 8, 'rule' => 'Blog writing rules')),
		array('kind' => 'rule', 'item' => 4, 'values' => array('record_type' => 'product', 'record_id' => 8, 'rule' => '2026 shipping tariff')),
		array('kind' => 'rule', 'item' => 5, 'values' => array('record_type' => 'product', 'record_id' => 9, 'rule' => 'Other')),
	);

	pg_assert_same(array('Shipping costs 2026', '2026 shipping tariff'), ws_assist_diff_looked($lines, 4, array('2026 shipping tariff', '')));
	pg_assert_same(array(), ws_assist_diff_looked($lines, 0, array()));
	pg_assert_same('2026 shipping tariff', ws_assist_diff_rule($lines, 'product', 'product', 8));
	pg_assert_same('', ws_assist_diff_rule($lines, 'product', 'product', 10));
	// A product's stock is proposed on the product's tag.
	pg_assert_same('Other', ws_assist_diff_rule($lines, 'stock', 'product', 9));
}

// Edit by a decider: allowed on a waiting proposal's field that a box can
// hold, and the value replaces the proposed one only.
function test_workspace_flow_assist_diff_edit_by_a_decider()
{
	$change = workspace_flow_assist_diff_test_change();
	$decider = array('can_apply' => true, 'can_dismiss' => true, 'hidden' => false);

	pg_assert_same('', ws_assist_diff_edit_refusal($change, $decider, 'full_description', 0));

	$fields = ws_assist_diff_fields_with(json_decode($change['fields'], true), 'full_description', 'Typed again');
	pg_assert_same(array('name' => 'full_description', 'from' => 'Old words', 'to' => 'Typed again'), $fields[0]);
	pg_assert_same(array('name' => 'price', 'from' => 100, 'to' => 120), $fields[1], 'the other field is kept');

	// Not a field of the change, a kind a box cannot hold, or a deletion.
	pg_assert_same('This field cannot be edited here.', ws_assist_diff_edit_refusal($change, $decider, 'name', 0));
	pg_assert_same('This field cannot be edited here.', ws_assist_diff_edit_refusal($change, $decider, 'price', 0));
	pg_assert_same('This field cannot be edited here.', ws_assist_diff_edit_refusal(workspace_flow_assist_diff_test_change(array('action' => 'delete')), $decider, 'full_description', 0));

	// Decided already, or approved by one of the deciders a box needs.
	pg_assert_same('Somebody has already decided about this proposal.', ws_assist_diff_edit_refusal(workspace_flow_assist_diff_test_change(array('status' => 'applied')), $decider, 'full_description', 0));
	pg_assert_same('This proposal already has an approval: approve or dismiss it as it is.', ws_assist_diff_edit_refusal($change, $decider, 'full_description', 1));
}

// Edit by another person: whoever may not approve the proposal, or may not
// read its kind, cannot change it, even one who may dismiss it.
function test_workspace_flow_assist_diff_edit_by_another_person()
{
	$change = workspace_flow_assist_diff_test_change();

	pg_assert_same('Only a person who may approve this proposal can edit it.', ws_assist_diff_edit_refusal($change, array('can_apply' => false, 'can_dismiss' => true), 'full_description', 0));
	pg_assert_same('Only a person who may approve this proposal can edit it.', ws_assist_diff_edit_refusal($change, array(), 'full_description', 0));
	pg_assert_same('Only a person who may approve this proposal can edit it.', ws_assist_diff_edit_refusal($change, array('can_apply' => true, 'hidden' => true), 'full_description', 0));

	// The route takes the reader's entry with the box's deciders applied,
	// and the value through the same check as a proposed one.
	$edit = (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source('ws_assist_change_edit'));
	pg_assert_contains('ws_assist_diff_context($viewer, $change_id)', $edit);
	pg_assert_contains('ws_assist_diff_edit_refusal(', $edit);
	pg_assert_contains('ws_change_value($field, $value)', $edit);
	pg_assert_contains("AND status = 'pending'", $edit, 'a decision taken meanwhile keeps its value');
	pg_assert_contains("ws_assist_log((int) \$change['assist_job_id'], 'edited'", $edit);

	$context = (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source('ws_assist_diff_context'));
	pg_assert_contains('ws_can_read_channel($viewer, $channel)', $context);
	pg_assert_contains('ws_assist_decide_entries($viewer, $job, $entries)', $context);
}

// The drawer's markup for a decider: the head, a tab a field with its
// count, both columns, the notes, the foot's buttons; for a reader who may
// not read the kind no values; for one who may decide nothing no buttons.
function test_workspace_flow_assist_diff_html()
{
	$data = array(
		'change_id' => 101, 'job_id' => 9, 'title' => 'Shipping <2026>', 'kind' => 'Product', 'action' => '', 'address' => '', 'edited' => '14 Oct, Ayşe',
		'url' => '/pinegrap/edit_product.php?id=8', 'icon' => 'bi-box-seam', 'place' => array('index' => 2, 'total' => 3, 'prev' => 11, 'next' => 0),
		'tabs' => ws_assist_diff_tabs('product', 'update', array(array('name' => 'full_description', 'from' => 'Old words here', 'to' => 'New words here'), array('name' => 'price', 'from' => 100, 'to' => 120)), null),
		'hidden' => false, 'reason' => 'The tariff changed.', 'looked' => array('Shipping methods'), 'rule' => 'Blog writing rules', 'status' => 'pending',
		'warning' => '', 'approvals' => '', 'may_apply' => true, 'may_dismiss' => true, 'may_edit' => true,
	);

	pg_assert_same(2, count($data['tabs']));
	pg_assert_true($data['tabs'][0]['editable']);
	pg_assert_true(!$data['tabs'][1]['editable'], 'a price is not typed again here');

	$html = ws_assist_diff_html($data);
	pg_assert_contains('Shipping &lt;2026&gt;', $html['head']);
	pg_assert_contains('Product · last edit 14 Oct, Ayşe', $html['head']);
	pg_assert_contains('Proposal 2 / 3', $html['head']);
	pg_assert_contains('data-change="0" disabled', $html['head']);
	pg_assert_contains('Full Description <span class="pg-seg-count">1</span>', $html['body']);
	pg_assert_contains('On the site now', $html['body']);
	pg_assert_contains('The assistant&#039;s proposal', $html['body']);
	pg_assert_contains('<del>Old</del>', $html['body']);
	pg_assert_contains('<ins>New</ins>', $html['body']);
	pg_assert_contains('<strong>Why:</strong> The tariff changed.', $html['body']);
	pg_assert_contains('<strong>Where it looked:</strong> Shipping methods', $html['body']);
	pg_assert_contains('<strong>Rule followed:</strong> &quot;Blog writing rules&quot;', $html['body']);
	pg_assert_contains('class="pg-input ws-diff-input"', $html['body']);
	pg_assert_contains('Approve and apply', $html['foot']);
	pg_assert_contains('data-ws-diff="edit"', $html['foot']);
	pg_assert_contains('data-ws-diff="dismiss"', $html['foot']);
	pg_assert_contains('Open the record', $html['foot']);
	pg_assert_true(strpos($html['foot'], 'correct') === false, 'having the assistant correct it is a later step');

	pg_assert_true(strpos($html['foot'], 'data-asks') === false, 'nothing to ask');
	pg_assert_contains('data-ws-diff="apply" data-asks="It stays issued."', ws_assist_diff_html(array('asks' => 'It stays issued.') + $data)['foot'], 'the yes asks first');

	$hidden = ws_assist_diff_html(array('tabs' => array(), 'hidden' => true, 'reason' => '', 'looked' => array(), 'rule' => '', 'url' => '', 'may_apply' => false, 'may_dismiss' => false, 'may_edit' => false) + $data);
	pg_assert_contains('You may not read this record', $hidden['body']);
	pg_assert_true(strpos($hidden['body'], 'ws-diff-cols') === false);
	pg_assert_true(strpos($hidden['foot'], 'data-ws-diff="apply"') === false);
	pg_assert_true(strpos($hidden['foot'], 'data-ws-diff="edit"') === false);

	$other = ws_assist_diff_html(array('may_apply' => false, 'may_dismiss' => false, 'may_edit' => false) + $data);
	pg_assert_true(strpos($other['body'], 'ws-diff-input') === false, 'no box for whoever may not edit');
	pg_assert_true(strpos($other['foot'], 'data-ws-diff="edit"') === false);
}

// An edited change approved by a person: its card row says so.
function test_workspace_flow_assist_diff_card_row_edited()
{
	$lines = array(array('kind' => 'edited', 'values' => array('change' => 101, 'by' => 3)), array('kind' => 'approved', 'values' => array('change' => 102, 'by' => 3)));
	pg_assert_same(array(101 => 101), ws_assist_diff_edited_ids($lines));

	$row = ws_assist_card_change_row('done', 'Post', 'product', array('id' => 101, 'status' => 'applied', 'error' => ''), array('decided_by' => 'Ayşe', 'edited' => true), true);
	pg_assert_same('Edited and approved by Ayşe', $row['line']);

	$plain = ws_assist_card_change_row('done', 'Post', 'product', array('id' => 102, 'status' => 'applied', 'error' => ''), array('decided_by' => 'Ayşe'), true);
	pg_assert_same('Applied · approved by Ayşe', $plain['line']);

	$pending = ws_assist_card_change_row('waiting', 'Post', 'product', array('id' => 103, 'status' => 'pending', 'error' => ''), array('can_apply' => true), true);
	pg_assert_same('diff', $pending['buttons'][0]);
	pg_assert_contains('See the difference', ws_assist_card_row_html($pending, function () {
		return '';
	}));
}

// propose_change takes an optional rule, logged for the drawer; the
// routes are panel actions; the record names the new log lines.
function test_workspace_flow_assist_diff_wiring()
{
	$jobs = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php');
	pg_assert_contains("'rule'   => array('type' => 'string'", $jobs);
	pg_assert_contains("ws_assist_log((int) \$job['id'], 'rule'", $jobs);

	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	pg_assert_contains("case 'ws_assist_diff':", $actions);
	pg_assert_contains("case 'ws_assist_change_edit':", $actions);
	pg_assert_true(isset(pg_panel_actions()['ws_assist_diff']));
	pg_assert_true(isset(pg_panel_actions()['ws_assist_change_edit']));

	$record = ws_assist_record_sentence(array('kind' => 'edited', 'item' => 0, 'values' => array('change' => 7, 'by' => 3)), array(
		'title' => function () {
			return 'Post';
		},
		'place' => function () {
			return '';
		},
		'names' => array(3 => 'Ayşe'),
	));
	pg_assert_same('The proposal was edited', $record['text']);
	pg_assert_same(array('Post', 'change #7', 'Ayşe'), $record['detail']);

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_assist.js');
	pg_assert_contains("'ws_assist_diff'", $js);
	pg_assert_contains("'ws_assist_change_edit'", $js);
}

// A side with no value says "(empty)".
function test_workspace_flow_assist_diff_empty_side()
{
	pg_assert_same('<span class="pg-text-meta">(empty)</span>', ws_assist_diff_side_html(ws_assist_diff_words('', 'New text')['from']));
}

// A "<" that opens no tag is a word of the text: "Size<10cm" changed to
// "Size<12cm" is shown and marked on both sides, not cut at the "<".
function test_workspace_flow_assist_diff_text_keeps_a_lone_angle()
{
	$title = array('text', 255, 'Name', 'name');
	$long = array('long', 60000, 'Full description', 'full_description');

	pg_assert_same('Size<10cm', ws_assist_diff_text('product', 'name', $title, 'Size<10cm'));
	pg_assert_same('Kids 3<6 years and x<y', ws_assist_diff_text('product', 'name', $title, 'Kids 3<6 years and x<y'));
	pg_assert_same('I <3 it', ws_assist_diff_text('product', 'full_description', $long, '<p>I <3 it</p><!-- note -->'));
	pg_assert_same('a bold word', ws_assist_diff_text('product', 'full_description', $long, 'a <b class="x">bold</b> word'));

	$diff = ws_assist_diff_words(ws_assist_diff_text('product', 'name', $title, 'Size<10cm'), ws_assist_diff_text('product', 'name', $title, 'Size<12cm'));
	pg_assert_same('[-Size<10cm]', workspace_flow_assist_diff_test_side($diff['from']));
	pg_assert_same('[+Size<12cm]', workspace_flow_assist_diff_test_side($diff['to']));
}

// Saving a value the field keeps as it is already proposed ("12.5" for a
// proposed "12.50") changes nothing and is no refusal: the update matches
// no row, which is not a decision taken meanwhile.
function test_workspace_flow_assist_diff_edit_same_value()
{
	$source = pg_test_function_source('ws_assist_change_edit');
	$same = strpos($source, '$fields === $kept');
	$update = strpos($source, 'UPDATE ws_ai_changes SET fields');

	pg_assert_true($same !== false, 'an unchanged value is told apart');
	pg_assert_true(($same !== false) && ($update !== false) && ($same < $update), 'before the update');
}

// The drawer's script: arrow keys, Home and End move between the field
// tabs (the others are out of the Tab order); a refused Edit keeps the
// typed values and the boxes open.
function test_workspace_flow_assist_diff_script()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_assist.js');
	pg_assert_contains("node.addEventListener('keydown', diffKey)", $js);
	pg_assert_contains('function diffKey(event)', $js);
	pg_assert_contains("'ArrowRight'", $js);
	pg_assert_contains('kept = true;', $js);

	// The trial's drawer turns tabs and goes to the previous and next
	// proposal as the card's does.
	$trial = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_trial.js');
	pg_assert_contains("drawer.addEventListener('click'", $trial);
	pg_assert_contains("drawer.addEventListener('keydown'", $trial);
	pg_assert_contains("=== 'go'", $trial);
}
