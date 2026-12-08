<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "New page" area of the assistant box
 * (includes/workspace/assist_page_new.php): a template's text places and
 * the texts a job writes into them, a form placed on the copy, the draft's
 * state, and publishing refused while "May publish" is off.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_areas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_form_new.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_page_new.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_pages.php');

/** A template page: a heading, a paragraph with a link, a form block. */
function ws_test_pn_tree()
{
	return array('_id' => 'root', 'type' => 'root', 'props' => array(), 'children' => array(
		array('_id' => 'sd_1', 'type' => 'container', 'props' => array('cssClass' => 'py-5'), 'children' => array(
			array('_id' => 'sd_2', 'type' => 'content', 'props' => array('contentType' => 'heading', 'tag' => 'h1', 'text' => 'Event name'), 'children' => array()),
			array('_id' => 'sd_3', 'type' => 'content', 'props' => array('contentType' => 'paragraph', 'tag' => 'p', 'text' => 'About the <a href="/events">event</a>.'), 'children' => array()),
			array('_id' => 'sd_4', 'type' => 'shared_ref', 'props' => array('sharedId' => 7, 'sharedName' => 'form-widget'), 'children' => array()),
		)),
	));
}

function test_workspace_flow_assist_page_new_places()
{
	$places = ws_assist_pn_places(ws_test_pn_tree());

	pg_assert_same(array('sd_2:text', 'sd_3:text'), array_keys($places));
	pg_assert_same('Event name', $places['sd_2:text']);
}

function test_workspace_flow_assist_page_new_texts()
{
	$places = ws_assist_pn_places(ws_test_pn_tree());

	pg_assert_same(array('sd_2:text' => 'Spring workshop 2027'), ws_assist_pn_texts($places, array('sd_2:text' => ' Spring workshop 2027 ')));
	pg_assert_same(array('sd_3:text' => 'Two sessions in the <a href="/events">garden</a>.'),
		ws_assist_pn_texts($places, array('sd_3:text' => 'Two sessions in the <a href="/events">garden</a>.')));

	pg_assert_same('texts: give the words for at least one of the template\'s text places.', ws_assist_pn_texts($places, array()));
	pg_assert_same('texts: "sd_9:text" is not a text place of the template. Use the keys it gave.', ws_assist_pn_texts($places, array('sd_9:text' => 'x')));
	pg_assert_same('texts["sd_2:text"]: give the words, or leave the place out to keep the template\'s.', ws_assist_pn_texts($places, array('sd_2:text' => ' ')));

	// Words only: the link of the place stays as it is.
	pg_assert_same('texts["sd_3:text"]: write words only; keep the tags, links and {var:N} values the place has.',
		ws_assist_pn_texts($places, array('sd_3:text' => 'Two sessions in the <a href="/elsewhere">garden</a>.')));
}

function test_workspace_flow_assist_page_new_place_form()
{
	// The template's form block shows the form instead, where it stood.
	$tree = ws_assist_pn_place_form(ws_test_pn_tree(), array(7), 42, 'event-form-widget');
	$ref = $tree['children'][0]['children'][2];

	pg_assert_same('sd_4', $ref['_id']);
	pg_assert_same(42, $ref['props']['sharedId']);
	pg_assert_same(1, count($tree['children']));

	// A template without one gets the form at its end.
	$tree = ws_assist_pn_place_form(ws_test_pn_tree(), array(), 42, 'event-form-widget');

	pg_assert_same(2, count($tree['children']));
	pg_assert_same(7, $tree['children'][0]['children'][2]['props']['sharedId']);
	pg_assert_same(42, $tree['children'][1]['props']['sharedId']);
}

function test_workspace_flow_assist_page_new_draft_state()
{
	$fields = ws_assist_pn_draft_fields(array('name' => 'spring-workshop-2027', 'title' => 'Spring workshop 2027', 'description' => 'Two sessions.', 'folder' => 12, 'publish' => true), ws_test_pn_tree());

	// Always a new page, a draft, never the home page, whatever is asked.
	pg_assert_same(0, $fields['page_id']);
	pg_assert_same(1, $fields['page_draft']);
	pg_assert_same(0, $fields['page_home']);
	pg_assert_same(12, $fields['page_folder']);
	pg_assert_same('spring-workshop-2027', $fields['page_name']);
	pg_assert_same('Spring workshop 2027', $fields['page_title']);
	pg_assert_same('Two sessions.', $fields['page_meta_description']);
}

function test_workspace_flow_assist_page_new_publish_refused()
{
	$off = ws_step_assist_normalize(array());
	$on = ws_step_assist_normalize(array('publish' => true, 'template' => 5));

	pg_assert_same(false, $off['publish']);
	pg_assert_same(0, $off['template']);
	pg_assert_same(5, $on['template']);

	pg_assert_true(ws_assist_pn_publish_refusal($off, true) !== '');
	pg_assert_same('', ws_assist_pn_publish_refusal($off, false));
	pg_assert_same('', ws_assist_pn_publish_refusal($on, true));

	// The tool says so before anything is proposed.
	$places = ws_assist_pn_places(ws_test_pn_tree());
	$args = array('title' => 'Spring workshop', 'texts' => array('sd_2:text' => 'Spring workshop'), 'publish' => true);
	pg_assert_same(array('error' => ws_assist_pn_publish_refusal($off, true)), ws_assist_pn_tool_args($args, $off + array('template' => 5), $places, 3, array()));

	$calls = ws_assist_pn_tool_args($args, $on, $places, 3, array());
	pg_assert_same(array('title', 'folder', 'template', 'words', 'publish'), array_column($calls, 'field'));
	pg_assert_same(true, $calls[4]['value']);
}

function test_workspace_flow_assist_page_new_tool_args()
{
	$config = ws_step_assist_normalize(array('template' => 5));
	$places = ws_assist_pn_places(ws_test_pn_tree());

	// Without texts the answer is the template's places.
	$asked = ws_assist_pn_tool_args(array('title' => 'Spring workshop'), $config, $places, 3, array());
	pg_assert_same($places, $asked['places']);

	pg_assert_same(array('error' => 'title: give the page a title.'), ws_assist_pn_tool_args(array('title' => ' '), $config, $places, 3, array()));

	// A narrowed area makes pages only in its folders.
	$args = array('title' => 'Spring workshop', 'folder' => 9, 'texts' => array('sd_2:text' => 'Spring workshop'));
	pg_assert_same(array('error' => 'folder: this job makes pages only in its folder 3 and the folders under it.'), ws_assist_pn_tool_args($args, $config, $places, 3, array(3, 4)));

	$calls = ws_assist_pn_tool_args($args + array('address' => 'Bahar Atölyesi', 'form' => 77), $config, $places, 3, array());
	$values = array_column($calls, 'value', 'field');
	pg_assert_same('bahar-atolyesi', $values['name']);
	pg_assert_same(9, $values['folder']);
	pg_assert_same(5, $values['template']);
	pg_assert_same(77, $values['form']);
	pg_assert_same('page_new', $calls[0]['type']);
	pg_assert_same('create', $calls[0]['action']);
}

function test_workspace_flow_assist_page_new_gate_line_seven()
{
	$facts = array('may_read' => true, 'may_change' => true, 'never' => false, 'kind_level' => 'apply', 'action_level' => 'apply',
		'inside' => true, 'ceiling' => 'apply', 'action' => 'update', 'tier' => WS_TIER_REVERSIBLE, 'publishes' => true);

	pg_assert_same('propose', ws_assist_gate_answer($facts + array('may_publish' => false)));
	pg_assert_same('apply', ws_assist_gate_answer($facts + array('may_publish' => true)));
	pg_assert_same('apply', ws_assist_gate_answer(array('publishes' => false) + $facts));
	pg_assert_same(true, ws_assist_pn_publishes('page_publish'));
	pg_assert_same(false, ws_assist_pn_publishes('page_new'));
	pg_assert_same('page_new', ws_assist_area_of('page_publish', 'update'));
	pg_assert_same('page_new', ws_assist_area_of('page_new', 'create'));
}

function test_workspace_flow_assist_page_new_binned_page()
{
	$viewer = array('id' => 1, 'role' => 0);
	$binned = array('id' => 41, '__pn_live' => false, '__pn_binned' => true);

	// A draft a person sent to the Recycle Bin is neither published nor
	// binned again from a proposal, and the refusal names the bin.
	pg_assert_same('This page is in the Recycle Bin.', ws_assist_pn_check($viewer, 'page_publish', 'update', $binned, array('published' => true)));
	pg_assert_same('This page is in the Recycle Bin.', ws_assist_pn_check($viewer, 'page_new', 'delete', $binned, array()));

	// A draft still in the drafts folder may be published or taken back.
	$draft = array('id' => 41, '__pn_live' => false, '__pn_binned' => false);
	pg_assert_same('', ws_assist_pn_check($viewer, 'page_publish', 'update', $draft, array('published' => true)));
	pg_assert_same('', ws_assist_pn_check($viewer, 'page_new', 'delete', $draft, array()));
	pg_assert_same('This page is on the site already.', ws_assist_pn_check($viewer, 'page_publish', 'update', array('__pn_live' => true), array('published' => true)));
}

function test_workspace_flow_assist_page_new_address_without_letters()
{
	$config = ws_step_assist_normalize(array('template' => 5));
	$places = ws_assist_pn_places(ws_test_pn_tree());
	$args = array('title' => 'Spring workshop', 'texts' => array('sd_2:text' => 'Spring workshop'), 'address' => '!!!');

	// An address with no plain letters names a page, never "form".
	$values = array_column(ws_assist_pn_tool_args($args, $config, $places, 3, array()), 'value', 'field');
	pg_assert_same('page', $values['name']);
	pg_assert_same('page', ws_assist_fn_address('—', 'page'));
	pg_assert_same('form', ws_assist_fn_address('—'));
}

/** The drawer of a new page made as page 41, in the state given. */
function ws_test_pn_drawer($status)
{
	$data = array(
		'hidden' => false, 'reason' => '', 'notes' => array(), 'looked' => array(), 'rule' => '', 'warning' => '', 'approvals' => '',
		'may_apply' => false, 'may_dismiss' => false, 'may_edit' => false, 'may_correct' => false, 'title' => '', 'url' => '', 'open' => 'Open the page',
	);
	$change = array('record_id' => 41, 'status' => $status, 'fields' => json_encode(array(
		array('name' => 'title', 'from' => null, 'to' => 'Spring workshop'),
	)));

	return ws_assist_pn_diff_html($data, $change, array('template' => 'Template', 'form' => '', 'address' => 'spring-workshop'), 'edit_system_style.php?id=2&page=41');
}

function test_workspace_flow_assist_page_new_drawer_undone()
{
	// Undone, the page is in the Recycle Bin: the drawer says so and
	// offers no link to it.
	$html = ws_test_pn_drawer('undone');

	pg_assert_true(strpos($html['head'], 'New page · /spring-workshop · Undone') !== false);
	pg_assert_true(strpos($html['head'], 'made as a draft') === false);
	pg_assert_true(strpos($html['foot'], 'data-ws-diff="open"') === false);

	$html = ws_test_pn_drawer('applied');

	pg_assert_true(strpos($html['head'], 'New page · /spring-workshop · made as a draft') !== false);
	pg_assert_true(strpos($html['foot'], 'data-ws-diff="open"') !== false);
}
