<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for new records and products of the assistant box and the checklist
 * of its instruction (includes/workspace/assist_record_new.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record_new.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_workspace_flow_assist_record_new_checklist_read()
{
	$text = "Write a short post for each event.\n[ ] The title names the event\n  [ ]   It has a date \n[x] Not a check\n- [ ] Not at the line's start\n[ ]\n";

	pg_assert_same(array('The title names the event', 'It has a date'), ws_assist_checklist($text));
	pg_assert_same(array(), ws_assist_checklist('No checks here.'));
	pg_assert_same(array(), ws_assist_checklist(null));
}

function test_workspace_flow_assist_record_new_checklist_marks()
{
	$checks = array('Title under 60 characters', 'One inner link');

	pg_assert_same(array('met' => 2, 'of' => 2, 'missed' => ''), ws_assist_checks_marks($checks, array(array('met' => true), array('met' => 1))));
	pg_assert_same(array('met' => 1, 'of' => 2, 'missed' => 'No post to link to'),
		ws_assist_checks_marks($checks, array(array('met' => true), array('met' => false, 'why' => '  No post   to link to '))));

	// A check not met needs its reason; one mark for each check.
	pg_assert_same('checks[1]: say why "One inner link" could not be met.', ws_assist_checks_marks($checks, array(array('met' => true), array('met' => false))));
	pg_assert_true(strpos(ws_assist_checks_marks($checks, array(array('met' => true))), 'one mark for each of the 2 checks') !== false);
	pg_assert_true(strpos(ws_assist_checks_marks(array(), array()), 'no checklist') !== false);
}

function test_workspace_flow_assist_record_new_checks_row()
{
	$all = ws_assist_checks_row(array('met' => 3, 'of' => 3, 'missed' => ''));
	$one = ws_assist_checks_row(array('met' => 2, 'of' => 3, 'missed' => 'No post to link to'));

	pg_assert_same(array('label' => '3 / 3', 'tone' => 'teal'), $all['pill']);
	pg_assert_true(strpos($all['line'], '3 / 3') !== false);
	pg_assert_same(array('label' => '2 / 3', 'tone' => 'amber'), $one['pill']);
	pg_assert_same('No post to link to', $one['line']);

	// The card's rows: a change's row and a record's row by its title.
	$job = array('log' => ws_assist_log_line(array('t' => 1, 'kind' => 'checks', 'values' => array('record_type' => 'form', 'record_id' => 7, 'request' => 3, 'met' => 2, 'of' => 3, 'missed' => 'No post to link to'), 'tokens' => 0, 'item' => 1))
		. ws_assist_log_line(array('t' => 2, 'kind' => 'checks', 'values' => array('record_type' => 'page', 'record_id' => 4, 'request' => 3, 'met' => 3, 'of' => 3, 'missed' => ''), 'tokens' => 0, 'item' => 2)));
	$card = array('rows' => array(
		array('kind' => 'change', 'title' => 'Tomatoes', 'line' => 'Content', 'pill' => array('label' => 'Applied', 'tone' => 'teal'), 'change' => 11, 'buttons' => array()),
		array('kind' => 'item', 'title' => 'Shipping 2026', 'line' => '', 'pill' => null, 'change' => 0, 'buttons' => array()),
		array('kind' => 'item', 'title' => 'Other', 'line' => 'x', 'pill' => null, 'change' => 0, 'buttons' => array()),
	));
	$items = array(array('record_type' => 'form', 'record_id' => 7, 'title' => 'Tomatoes'), array('record_type' => 'page', 'record_id' => 4, 'title' => 'Shipping 2026'));
	$out = ws_assist_checks_card($card, $job, $items, array(array('id' => 11, 'record_type' => 'form', 'record_id' => 7)));

	pg_assert_same('2 / 3', $out['rows'][0]['pill']['label']);
	pg_assert_same('Content · No post to link to', $out['rows'][0]['line']);
	pg_assert_same('3 / 3', $out['rows'][1]['pill']['label']);
	pg_assert_same(null, $out['rows'][2]['pill']);
	pg_assert_same("Tomatoes: 2 / 3 · No post to link to\nShipping 2026: 3 / 3", ws_assist_checks_text($job, $items));
}

function test_workspace_flow_assist_record_new_checks_level_lowered()
{
	$checks = array('Title under 60 characters');
	$marks = array(
		'form:7'     => array('met' => 1, 'of' => 1, 'missed' => '', 'request' => 3),
		'form:8'     => array('met' => 0, 'of' => 1, 'missed' => 'Too long', 'request' => 4),
		'product:0'  => array('met' => 1, 'of' => 1, 'missed' => '', 'request' => 5),
	);

	// Every check met: applied as the area allows.
	pg_assert_same(false, ws_assist_checks_held($checks, $marks, 'form:7', 3));
	// A check not met, or a record not marked: proposed.
	pg_assert_same(true, ws_assist_checks_held($checks, $marks, 'form:8', 4));
	pg_assert_same(true, ws_assist_checks_held($checks, $marks, 'form:9', 4));
	// A new record counts the marks given in its request.
	pg_assert_same(false, ws_assist_checks_held($checks, $marks, 'record_new:0', 3));
	pg_assert_same(true, ws_assist_checks_held($checks, $marks, 'record_new:0', 4));
	// No checklist: nothing held.
	pg_assert_same(false, ws_assist_checks_held(array(), array(), 'form:9', 4));

	// The box keeps its checklist; a step saved before has none.
	pg_assert_same($checks, ws_step_assist_normalize(array('instruction' => "Fix it.\n[ ] Title under 60 characters"))['checks']);
	pg_assert_same(array(), ws_step_assist_normalize(array())['checks']);
	pg_assert_true(in_array('checks', array_column(ws_step_assist_outputs(), 'key'), true));
}

function test_workspace_flow_assist_record_new_tool_args()
{
	pg_assert_same(array('error' => 'form: give the collection\'s form page id.'), ws_assist_rn_tool_args(array('type' => 'record_new', 'answers' => array('Title' => 'x'))));
	pg_assert_same(array('error' => 'type: record_new or product_new.'), ws_assist_rn_tool_args(array('type' => 'form')));

	// On sale only when asked, and then it waits for a person; off sale is how it starts.
	pg_assert_same(array('name', 'enabled'), array_column(ws_assist_rn_tool_args(array('type' => 'product_new', 'fields' => array('name' => 'TS-1', 'enabled' => '1'))), 'field'));
	pg_assert_same(array('name'), array_column(ws_assist_rn_tool_args(array('type' => 'product_new', 'fields' => array('name' => 'TS-1', 'enabled' => 'false'))), 'field'));

	$calls = ws_assist_rn_tool_args(array('type' => 'product_new', 'fields' => array('title' => 'Tomato seeds', 'name' => 'TS-1'), 'reason' => 'Asked', 'rule' => 'Seeds'));

	pg_assert_same(array('name', 'title'), array_column($calls, 'field'));
	pg_assert_same(array('create', 'create'), array_column($calls, 'action'));
	pg_assert_same(array('Seeds', ''), array_column($calls, 'rule'));

	$calls = ws_assist_rn_tool_args(array('type' => 'record_new', 'form' => '12', 'answers' => array('Title' => 'Spring fair')));

	pg_assert_same(array('form', 'answers'), array_column($calls, 'field'));
	pg_assert_same(12, $calls[0]['value']);
}

function test_workspace_flow_assist_record_new_answers()
{
	$fields = array(
		'Title' => array('id' => 1, 'control' => 'text', 'start' => ''),
		'Body'  => array('id' => 2, 'control' => 'rich', 'start' => ''),
		'Kind'  => array('id' => 3, 'control' => 'choice', 'start' => 'news'),
	);

	// Every fillable field in the form's order, its start value when not given.
	pg_assert_same(array('Title' => 'Spring fair', 'Body' => "Line one\nLine two", 'Kind' => 'news'),
		ws_assist_rn_answers($fields, array('Body' => "Line one\r\nLine two ", 'Title' => ' Spring fair ')));
	pg_assert_true(strpos(ws_assist_rn_answers($fields, array('Picture' => 'x')), '"Picture" is not a field that can be filled') !== false);
}

function test_workspace_flow_assist_record_new_kinds()
{
	$types = ws_change_types();

	// A job never puts a new product on sale without a person's Apply; its price is tier 3.
	pg_assert_true(isset($types['product_new']['fields']['price']));
	pg_assert_true(isset($types['product_new']['fields']['enabled']));
	pg_assert_true(ws_assist_rn_on_sale('product_new', 'create', array('name', 'enabled')));
	pg_assert_same(array('enabled', 'track_stock', 'backorder', 'notes'), array_values(array_intersect(array_keys($types['product_new']['fields']), array('enabled', 'track_stock', 'backorder', 'notes'))));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier('product_new', 'create', array('name', 'track_stock')), 'as on a product already made');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_assist_change_tier('product_new', 'create', array('name', 'price')));
	pg_assert_same(WS_TIER_REVERSIBLE, ws_assist_change_tier('product_new', 'create', array('name', 'title')));
	pg_assert_same(array('create', 'delete'), $types['record_new']['actions']);

	// The areas that hold them.
	pg_assert_same('records', ws_assist_area_of('record_new', 'create'));
	pg_assert_same('products', ws_assist_area_of('product_new', 'create'));
	pg_assert_same(array('create'), ws_assist_proposable(array('records' => 'propose', 'products' => 'propose'), 'apply')['product_new']);

	// propose_record is offered only where a new record or product may be proposed.
	pg_assert_same(null, ws_assist_rn_tool(array('form' => array('update'))));
	pg_assert_same(array('record_new'), ws_assist_rn_tool(array('record_new' => array('create')))['function']['parameters']['properties']->type['enum']);
	pg_assert_same('mark_checks', ws_assist_rn_tool(array('form' => array('update')), 'checks')['function']['name']);
	pg_assert_same(null, ws_assist_rn_tool(array(), 'checks'), 'a job that only reads marks nothing');
}

function test_workspace_flow_assist_record_new_product_drawer_values()
{
	$data = array(
		'hidden' => false, 'reason' => '', 'notes' => array(), 'looked' => array(), 'rule' => '', 'warning' => '', 'approvals' => '',
		'may_apply' => true, 'may_dismiss' => true, 'may_correct' => false, 'title' => '', 'url' => '', 'open' => 'Open',
	);
	$change = array('record_type' => 'product_new', 'record_id' => 0, 'status' => 'pending', 'fields' => json_encode(array(
		array('name' => 'name', 'from' => null, 'to' => 'TSHIRT-RED'),
		array('name' => 'price', 'from' => null, 'to' => 1999),
		array('name' => 'taxable', 'from' => null, 'to' => false),
		array('name' => 'shippable', 'from' => null, 'to' => true),
	)));
	$html = ws_assist_rn_diff_html($data, $change, array('name' => 'Name', 'price' => 'Price', 'taxable' => 'Taxable', 'shippable' => 'Shippable'), '');

	// A price is kept in minor units: the person reads the amount, not 1999.
	pg_assert_true(strpos($html['body'], '<td>Price</td><td>' . ws_money_out(1999) . '</td>') !== false);

	// A switch reads as Yes or No; one turned off is still shown.
	pg_assert_true(strpos($html['body'], '<td>Shippable</td><td>Yes</td>') !== false);
	pg_assert_true(strpos($html['body'], '<td>Taxable</td><td>No</td>') !== false);
	pg_assert_true(strpos($html['head'], 'TSHIRT-RED') !== false);
}

// "Publishing:" follows the change, whoever asked for it: a new record is a
// draft, and the site's next change may publish it without a person.
function test_workspace_flow_assist_record_new_drawer_says_who_publishes()
{
	$data = array(
		'hidden' => false, 'reason' => '', 'notes' => array(), 'looked' => array(), 'rule' => '', 'warning' => '', 'approvals' => '',
		'may_apply' => true, 'may_dismiss' => true, 'may_correct' => false, 'title' => '', 'url' => '', 'open' => 'Open',
	);
	$body = function ($requested_by, $more = array()) use ($data) {
		$fields = array_merge(array(array('name' => 'answers', 'from' => null, 'to' => array('title' => 'Mint tea'))), $more);

		return ws_assist_rn_diff_html($data, array('record_type' => 'record_new', 'action' => 'create', 'record_id' => 0, 'status' => 'pending', 'requested_by' => $requested_by, 'fields' => json_encode($fields)), array('title' => 'Title'), 'Blog')['body'];
	};
	$draft = 'saved for later; publishing it is a change of its own.';
	$live = 'goes on the site as soon as it is applied.';

	foreach (array('the keeper' => PG_SITE_KEEPER_ID, 'a flow box' => 5) as $who => $id) {
		pg_assert_contains($draft, $body($id), $who);
		pg_assert_same(false, strpos($body($id), 'a person publishes it'), $who);
	}

	$published = $body(PG_SITE_KEEPER_ID, array(array('name' => 'complete', 'from' => null, 'to' => true)));
	pg_assert_contains($live, $published);
	pg_assert_same(false, strpos($published, $draft));
	pg_assert_contains('SELECT record_type, action,', pg_test_function_source('ws_assist_rn_diff'), 'the row read tells the action too');

	$tool = ws_assist_rn_tool(array('record_new' => array('create')))['function']['description'];
	pg_assert_contains('who publishes depends on the permission', $tool);
	pg_assert_same(false, strpos($tool, 'a person publishes it'));
}

/** The drawer of a new record made as record 7, in the state given. */
function ws_test_rn_drawer($status)
{
	$data = array(
		'hidden' => false, 'reason' => '', 'notes' => array(), 'looked' => array(), 'rule' => '', 'warning' => '', 'approvals' => '',
		'may_apply' => false, 'may_dismiss' => false, 'may_correct' => false, 'title' => '', 'url' => 'forms.php?id=7', 'open' => 'Open',
	);
	$change = array('record_type' => 'record_new', 'action' => 'create', 'record_id' => 7, 'status' => $status, 'fields' => json_encode(array(
		array('name' => 'answers', 'from' => null, 'to' => array('title' => 'Spring workshop')),
	)));

	return ws_assist_rn_diff_html($data, $change, array('title' => 'Title'), 'Events');
}

function test_workspace_flow_assist_record_new_drawer_undone()
{
	// Undone, the record is deleted: the drawer says so and offers no link.
	$html = ws_test_rn_drawer('undone');

	pg_assert_true(strpos($html['head'], 'New record · Events · Undone') !== false);
	pg_assert_true(strpos($html['head'], 'made, not published') === false);
	pg_assert_true(strpos($html['foot'], 'data-ws-diff="open"') === false);

	$html = ws_test_rn_drawer('applied');

	pg_assert_true(strpos($html['head'], 'New record · Events · made, not published') !== false);
	pg_assert_true(strpos($html['foot'], 'data-ws-diff="open"') !== false);
}

// The answers and the files of a new record stand under their fields' labels,
// without markup or a closing colon; the name where there is no label.
function test_workspace_flow_assist_record_new_drawer_labels()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_PANEL', true);
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function ws_change_name_text($text) { return (string) $text; }
function ws_assist_diff_correct_html() { return ''; }
function db_value($sql) { return 'Blog'; }
function db_item($sql) { return array('record_type' => 'record_new', 'action' => 'create', 'record_id' => 0, 'status' => 'pending', 'fields' => ''); }
function db_items($sql) { return array(
	array('name' => 'title', 'label' => '<b>Heading</b>:'), array('name' => 'cover_image', 'label' => 'Cover &amp; <i>picture</i>:'), array('name' => 'plan', 'label' => '')); }
require($pg_dir . '/includes/workspace/assist_record_new.php');
$html = ws_assist_rn_diff(array(
	'change_id' => 3, 'hidden' => false, 'reason' => '', 'notes' => array(), 'looked' => array(), 'rule' => '', 'warning' => '', 'approvals' => '',
	'may_apply' => false, 'may_dismiss' => false, 'may_correct' => false, 'title' => '', 'url' => '', 'open' => '', 'pictures' => array(),
	'fields' => json_encode(array(
		array('name' => 'form', 'to' => 7),
		array('name' => 'answers', 'to' => array('title' => 'Spring')),
		array('name' => 'files', 'to' => array('cover_image' => array('id' => 4, 'name' => 'a.jpg'), 'plan' => array('id' => 5, 'name' => 'b.pdf'), 'lost' => array('id' => 6, 'name' => 'c.pdf'))),
	)),
));
preg_match_all('~<tr class="ws-fn-row"><td>(.*?)</td><td>(.*?)</td></tr>~', $html['body'], $rows);
echo json_encode(array_combine($rows[2], $rows[1]));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Spring' => 'Heading', 'a.jpg' => 'Cover &amp; picture', 'b.pdf' => 'plan', 'c.pdf' => 'lost'), $run);
}

// pg_submitted_form_delete() gives the names of the files deleted with the
// record: an empty list is a record deleted with no file, not a failure.
function test_workspace_flow_assist_record_new_taken_back_without_files()
{
	$writer = pg_test_function_source('ws_change_write_record_new');

	pg_assert_contains("if (pg_submitted_form_delete((int) \$record['id']) === false) {", $writer, 'only false is a failure');
	pg_assert_same(1, substr_count($writer, 'pg_submitted_form_delete('), 'and it is asked once');
}

// A new product of a job answers for its pictures, options, prices and
// address as the product kind does, and for the rest as the route does.
function test_workspace_flow_assist_record_new_product_answers_as_the_product()
{
	$check = pg_test_function_source('ws_assist_rn_check');
	$own = strpos($check, 'ws_pr_check($viewer, $action, $record, $values)');
	$rest = strpos($check, 'ws_pf_check($action, $record, $values, $fields)');

	pg_assert_true(($own !== false) && ($rest !== false) && ($own < $rest), 'the product\'s own two checks');
	pg_assert_true($rest < strpos($check, 'FROM products WHERE name'), 'before the name is asked for');
}

function test_workspace_flow_assist_record_new_on_sale_drawer()
{
	$data = array(
		'hidden' => false, 'reason' => '', 'notes' => array(), 'looked' => array(), 'rule' => '', 'warning' => '', 'approvals' => '',
		'may_apply' => true, 'may_dismiss' => true, 'may_correct' => false, 'title' => '', 'url' => '', 'open' => 'Open',
	);
	$drawer = function ($fields) use ($data) {
		return ws_assist_rn_diff_html($data, array('record_type' => 'product_new', 'record_id' => 0, 'status' => 'pending', 'fields' => json_encode($fields)), array('name' => 'Name', 'enabled' => 'On sale'), '');
	};
	$name = array('name' => 'name', 'from' => null, 'to' => 'MUG-1');
	$html = $drawer(array($name, array('name' => 'enabled', 'from' => null, 'to' => true)));

	pg_assert_contains('goes on sale in the shop as soon as it is applied.', implode('', $html));
	pg_assert_false(strpos(implode('', $html), 'not on sale') !== false);
	pg_assert_contains('not on sale', implode('', $drawer(array($name))), 'and without it, as before');
}

// A field a job's new product does not have is said, not dropped or written.
function test_workspace_flow_assist_record_new_unknown_field_is_said()
{
	foreach (array('quantity', 'group_ids', 'no_such_field') as $name) {
		$values = array('name' => 'TS-1', $name => 1);

		pg_assert_contains($name, ws_change_check(array('id' => 1, 'role' => 0), 'product_new', 'create', null, $values), $name);
		pg_assert_same(false, ws_change_write(array('id' => 1, 'role' => 0), 'product_new', 'create', null, $values)['ok'], $name . ' is not written');
	}
}

// What propose_record is given and cannot keep comes back as an error.
function test_workspace_flow_assist_record_new_tool_says_what_it_cannot_keep()
{
	$tool = ws_assist_rn_tool(array('product_new' => array('create')))['function']['parameters']['properties']->fields['description'];

	pg_assert_contains('images', $tool);

	foreach (array('options', 'compare_at_price', 'market_prices', 'address', 'enabled') as $name) {
		pg_assert_contains($name, $tool, 'the tool names ' . $name);
	}

	// Values beside the ones of the kind.
	pg_assert_contains('answers', ws_assist_rn_tool_args(array('type' => 'product_new', 'fields' => array('name' => 'TS-1'), 'answers' => array('Title' => 'x')))['error']);
	pg_assert_contains('fields', ws_assist_rn_tool_args(array('type' => 'record_new', 'form' => 12, 'answers' => array('Title' => 'x'), 'fields' => array('name' => 'x')))['error']);
	pg_assert_contains('images', ws_assist_rn_tool_args(array('type' => 'product_new', 'fields' => array('name' => 'TS-1'), 'images' => array('a.jpg')))['error']);
	pg_assert_true(!isset(ws_assist_rn_tool_args(array('type' => 'product_new', 'form' => 0, 'answers' => array(), 'fields' => array('name' => 'TS-1')))['error']), 'an empty one is nothing');

	// A field's name as propose_change reads it.
	pg_assert_same(array('name', 'enabled'), array_column(ws_assist_rn_tool_args(array('type' => 'product_new', 'fields' => array('name' => 'TS-1', 'product.Enabled' => '1'))), 'field'));

	// An answer that is no text was blanked.
	$fields = array('Title' => array('id' => 1, 'control' => 'text', 'start' => ''));
	pg_assert_same('answers: "Title" takes one text, not a list.', ws_assist_rn_answers($fields, array('Title' => array('a', 'b'))));
}

// A proposal refused leaves nothing half made in the answer.
function test_workspace_flow_assist_record_new_refused_proposal_is_not_kept()
{
	$run = pg_test_function_source('ws_assist_rn_tool_run');

	pg_assert_true(strpos($run, 'ws_assist_rn_ready(') < strpos($run, "ws_assist_tool_run(\$row, \$state, 'propose_change'"), 'the whole of it is checked before a field is proposed');
	pg_assert_contains('ws_assist_rn_refusal(', pg_test_function_source('ws_assist_rn_ready'));
}

// One past the limit of changes is told as that, and the run says why it stopped.
function test_workspace_flow_assist_record_new_past_the_limit_says_so()
{
	$over = ws_assist_rn_over(array('changes_max' => 1), array('page:update:4' => array('type' => 'page', 'action' => 'update')));
	pg_assert_same(true, $over['over']);
	pg_assert_contains('its limit of 1 changes', $over['error']);
	pg_assert_same(false, strpos($over['error'], 'propose_record'), 'other values would not pass either');
	pg_assert_contains('its limit of 0 changes', ws_assist_rn_over(array('changes_max' => 0), array())['error']);

	$run = pg_test_function_source('ws_assist_rn_tool_run');
	pg_assert_contains("'stopped', array('why' => 'changes')", $run);
}

function test_workspace_flow_assist_record_new_product_drawer_pictures()
{
	$data = array(
		'hidden' => false, 'reason' => '', 'notes' => array(), 'looked' => array(), 'rule' => '', 'warning' => '', 'approvals' => '',
		'may_apply' => true, 'may_dismiss' => true, 'may_correct' => false, 'title' => '', 'url' => '', 'open' => 'Open',
	);
	$change = array('record_type' => 'product_new', 'record_id' => 0, 'status' => 'pending', 'fields' => json_encode(array(
		array('name' => 'images', 'from' => null, 'to' => array('mug.jpg', 'mug-2.jpg')),
		array('name' => 'name', 'from' => null, 'to' => 'MUG-1'),
	)));
	$html = ws_assist_rn_diff_html($data, $change, array('name' => 'Name', 'images' => 'Pictures'), '');

	pg_assert_contains('mug.jpg, mug-2.jpg', $html['body']);
	pg_assert_contains('title="MUG-1"', $html['head'], 'a list is no title');

	// A name that looks like markup is shown whole, escaped.
	$change['fields'] = json_encode(array(array('name' => 'name', 'from' => null, 'to' => 'Size <b> <M>')));
	$html = ws_assist_rn_diff_html($data, $change, array('name' => 'Name'), '');
	pg_assert_contains('title="Size &lt;b&gt; &lt;M&gt;"', $html['head'], 'the title');
	pg_assert_contains('<td>Size &lt;b&gt; &lt;M&gt;</td>', $html['body'], 'and its row');
}

// A canvas has no file until the record is made: the drawer still says that
// the field gets it, under the field's label.
function test_workspace_flow_assist_record_new_drawer_names_a_canvas()
{
	$data = array(
		'hidden' => false, 'reason' => '', 'notes' => array(), 'looked' => array(), 'rule' => '', 'warning' => '', 'approvals' => '',
		'may_apply' => true, 'may_dismiss' => true, 'may_correct' => false, 'title' => '', 'url' => '', 'open' => 'Open',
	);
	$change = array('record_type' => 'record_new', 'action' => 'create', 'record_id' => 0, 'status' => 'pending', 'fields' => json_encode(array(
		array('name' => 'answers', 'from' => null, 'to' => array('title' => 'Winter care')),
		array('name' => 'files', 'from' => null, 'to' => array('cover_image' => array('id' => 0, 'name' => '', 'new' => 1, 'canvas' => 'file:7374'), 'plan' => array('id' => 0, 'name' => '', 'new' => 1))),
	)));
	$html = ws_assist_rn_diff_html($data, $change, array('title' => 'Title', 'cover_image' => 'Cover', 'plan' => 'Plan'), 'Blog');

	pg_assert_contains('<td>Cover</td><td>A canvas</td>', $html['body']);
	pg_assert_same(false, strpos($html['body'], '<td>Plan</td>'), 'a field left empty has no row');
}
