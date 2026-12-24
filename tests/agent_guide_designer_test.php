<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the guide's designer topic (includes/fn/agent_guide_designer.php):
 * the built-in assistant's instructions stay word for word while their page
 * lines are shared with the topic, every operation, field and <pg-keep> kind
 * is in the text, the five worked lists run through pg_design_ai_apply_ops(),
 * the widget kinds exist, the design's colours and font families on
 * GET /design/designs, and the MCP prompt design_change.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_designer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/oauth/server.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/dry_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/design.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/prompts.php');

function agent_guide_designer_test_text()
{
	return pg_agent_guide_topic_text(pg_agent_guide_registry(), 'designer', array('store', 'workspace', 'erp'));
}

// The assistant's instructions up to its rules, as they read before their
// page lines moved into pg_design_ai_page_lines(), less who asked and which
// page, which stand in the first message (pg_design_ai_asked_line()): a
// selected element on a Bootstrap page, a whole custom page, and a request
// for the whole site.
function test_agent_guide_designer_assistant_prompt_stays_word_for_word()
{
	$cases = array(
		array(array('node_id' => 'sd_4'), array('page_name' => 'home', 'page_id' => 7, 'framework' => 'bootstrap5'), '7656659bce78b3d02e2289950f6500b286b9e12b84535eb67c27416290ba9392'),
		array(array('node_id' => ''), array('page_name' => 'about', 'page_id' => 9, 'framework' => 'custom'), '199221902e54962c2a6fc75a8ef8052819e3e499fa5123a6a1d0cddc5c450037'),
		// A request for the whole site, standing on a page (its own lines,
		// changed on purpose when they change).
		array(array('node_id' => PG_DESIGN_AI_SITE, 'page_id' => 9, 'message_id' => 0, 'note_id' => 0), array('page_name' => 'about', 'page_id' => 9, 'framework' => 'bootstrap5'), '65f8e6e1d7644bc299eeafe6140827140874751f1dd1f15de78acfb6992808fc')
	);

	foreach ($cases as $case) {
		$prompt = pg_design_ai_system_prompt($case[0], array('id' => 0), $case[1]);
		$head = substr($prompt, 0, strpos($prompt, "\nRules:\n"));

		pg_assert_same($case[2], hash('sha256', $head), $case[1]['page_name'] . ': the same words');

		foreach (pg_design_ai_page_lines() as $line) {
			pg_assert_contains("\n- " . $line . "\n", $prompt, 'the prompt reads the shared line');
		}
	}

	$text = agent_guide_designer_test_text();
	$lines = pg_design_ai_page_lines();

	pg_assert_contains($lines['html'], $text, 'the topic reads the same html line');
	pg_assert_contains($lines['bound'], $text, 'and the bound line');
}

// Every operation is a line of its own, in the order of pg_design_ai_op_names(),
// and every field an operation takes is named in the text.
function test_agent_guide_designer_every_operation_and_field_is_in_the_text()
{
	$guide = pg_design_ai_ops_guide();
	$text = agent_guide_designer_test_text();

	pg_assert_same(array_merge(pg_design_ai_op_names(), array('html')), array_keys($guide), 'one line per operation');

	// An operation with a sub-topic of its own is written there.
	$own = pg_agent_guide_designer_tool_subtopics();

	foreach (pg_design_ai_op_names() as $op) {
		$where = isset($own[$op]) ? pg_agent_guide_topic_text(pg_agent_guide_registry(), 'designer/' . $own[$op], array('store', 'workspace', 'erp')) : $text;

		pg_assert_contains('{"op":"' . $op . '"', $where, $op);
	}

	foreach ($own as $op => $name) {
		pg_assert_same(false, strpos($text, '{"op":"' . $op . '"'), $op . ': only in designer/' . $name);
	}

	foreach (array('node', 'parent', 'before', 'after', 'index', 'text', 'classes', 'add_classes', 'remove_classes', 'style', 'attrs', 'html', 'css', 'name', 'props', 'find', 'replace', 'match_case', 'whole_word') as $field) {
		pg_assert_contains('"' . $field . '"', $text, 'field ' . $field);
	}

	pg_assert_contains('design_proposals_create', $text);
	pg_assert_contains('design_pages_get', $text);
	pg_assert_contains('design_designs_list', $text);

	foreach (array('page', 'ops', 'classes', 'widgets', 'examples', 'mistakes') as $section) {
		pg_assert_contains('(#' . $section . ')', $text, 'section ' . $section);
	}
}

// Every <pg-keep> kind is one pg_design_ai_island_kind() gives, and is named
// in the text.
function test_agent_guide_designer_every_keep_kind_is_real_and_named()
{
	$text = agent_guide_designer_test_text();

	$nodes = array(
		'region'              => array('type' => 'region', 'props' => array()),
		'shared_ref'          => array('type' => 'shared_ref', 'props' => array()),
		'loop_area'           => array('type' => 'loop_area', 'props' => array()),
		'recipient_loop_area' => array('type' => 'recipient_loop_area', 'props' => array()),
		'component'           => array('type' => 'component', 'props' => array()),
		'locked'              => array('type' => 'semantic', 'props' => array('_locked' => true)),
		'bound'               => array('type' => 'semantic', 'props' => array('_bindings' => array('value' => 'title')))
	);

	pg_assert_same(array_keys($nodes), array_keys(pg_design_ai_keep_kinds()), 'the kinds');

	foreach ($nodes as $kind => $node) {
		pg_assert_same($kind, pg_design_ai_island_kind($node), $kind . ' is a kind the page shows');
		pg_assert_contains($kind . ' (', $text, $kind . ' is named');
	}
}

// The worked lists run against their page, and each is in the text as sent.
function test_agent_guide_designer_worked_lists_apply()
{
	$examples = pg_agent_guide_designer_examples();
	$text = agent_guide_designer_test_text();

	pg_assert_same(5, count($examples), 'five lists');

	foreach ($examples as $example) {
		$result = pg_design_ai_apply_ops(pg_agent_guide_designer_example_tree(), $example['ops']);

		pg_assert_true($result['ok'], $example['wish'] . ': ' . $result['error']);
		pg_assert_same(array(), $result['removed'], $example['wish'] . ': no part taken away');
		pg_assert_contains(json_encode($example['ops'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $text, $example['wish'] . ': in the text');
	}

	$moved = pg_design_ai_apply_ops(pg_agent_guide_designer_example_tree(), $examples[3]['ops']);
	$section = pg_design_ai_node($moved['tree'], 'sd_2');

	pg_assert_same('sd_5', $section['children'][0]['_id'], 'the menu is first');
}

function test_agent_guide_designer_widget_kinds_exist()
{
	$labels = pg_sw_type_labels();
	$text = agent_guide_designer_test_text();

	foreach (pg_agent_guide_designer_widgets() as $job => $kinds) {
		foreach ($kinds as $kind) {
			pg_assert_true(isset($labels[$kind]), $job . ': ' . $kind . ' is a widget kind');
			pg_assert_contains($kind, $text);
		}
	}
}

function test_agent_guide_designer_fonts_of_a_look()
{
	pg_assert_same(null, api_design_fonts_of_css(''), 'no stylesheet');
	pg_assert_same(null, api_design_fonts_of_css(':root{--pg-radius:4px;}'), 'no font');
	pg_assert_same(array('body' => '"Inter", sans-serif', 'heading' => 'Georgia, serif'), api_design_fonts_of_css(':root{--pg-font-body: "Inter", sans-serif; --PG-font-heading:Georgia, serif;}'));
	pg_assert_same(array('body' => 'Inter', 'heading' => 'Inter'), api_design_fonts_of_css(':root{--pg-font-body:Inter;--pg-font-heading:var(--pg-font-body);}'), 'a heading in the body font');
	pg_assert_same(array('body' => 'Inter', 'heading' => 'Inter'), api_design_fonts_of_css(':root{--pg-font-body:Inter;}'), 'no heading font');
}

function test_agent_guide_designer_design_values()
{
	pg_assert_same(array('colors' => null, 'fonts' => null), api_design_values('custom', 'elegant', 'ocean'), 'no Bootstrap, no theme');
	pg_assert_same(array('colors' => null, 'fonts' => null), api_design_values('legacy', '', ''), 'nor a moved classic style');

	$plain = api_design_values('bootstrap5', '', '');

	pg_assert_same(pg_design_bootstrap_colors(), $plain['colors'], 'Bootstrap\'s own colours');
	pg_assert_same(null, $plain['fonts'], 'no look, Bootstrap\'s fonts');

	$dressed = api_design_values('bootstrap5', 'elegant', 'ocean');
	$palettes = pg_design_palettes();

	pg_assert_same(array('primary' => $palettes['ocean']['primary'], 'secondary' => $palettes['ocean']['secondary']), $dressed['colors'], 'the palette');
	pg_assert_true(is_array($dressed['fonts']) && (strpos($dressed['fonts']['heading'], 'serif') !== false), 'the look\'s serif headings');

	$schema = api_design_schema();

	pg_assert_same('object?', $schema['colors']);
	pg_assert_same('object?', $schema['fonts']);
}

function test_agent_guide_designer_design_change_prompt()
{
	$designer = pg_mcp_routes_for(api_schema(), array('design:read', 'design:write'));

	pg_assert_true(pg_mcp_prompt_is_offered('design_change', $designer), 'design read and write');
	pg_assert_false(pg_mcp_prompt_is_offered('design_change', pg_mcp_routes_for(api_schema(), array('design:read'))), 'read only: nothing to propose with');
	pg_assert_false(pg_mcp_prompt_is_offered('design_change', pg_mcp_routes_for(api_schema(), array('forms:read'))), 'no design tools');

	$kind = pg_mcp_prompt_kinds()['design_change'];

	pg_assert_same(array('topic' => 'designer'), $kind['embed']['fixed'], 'it embeds the designer topic');
	pg_assert_same(array('page_id', 'wish'), array_column($kind['arguments'], 'name'));

	$checked = pg_mcp_prompt_arguments('design_change', array('page_id' => '12', 'wish' => 'A darker header'));

	pg_assert_same('', $checked['error']);

	$text = pg_mcp_prompt_result('design_change', $checked['values'], 'Example', $designer, null)['messages'][0]['content']['text'];

	foreach (array('page 12', 'A darker header', 'pinegrap://guide/designer', 'guide_read', 'design_pages_get', 'design_proposals_create', 'dry_run true', "Rules:\n") as $needle) {
		pg_assert_contains($needle, $text, $needle);
	}

	$attached = pg_mcp_prompt_result('design_change', $checked['values'], 'Example', $designer, array('uri' => 'pinegrap://guide/designer', 'text' => 'x'));

	pg_assert_contains('attached below', $attached['messages'][0]['content']['text']);
	pg_assert_same('resource', $attached['messages'][1]['content']['type'], 'the topic follows');
}

// A refused text on a <pg-keep> part points at set_props only when the part
// has settings set_props takes (its data-pg-props); a region, a shared
// component or a loop has none, and set_props on one is refused in turn.
function test_agent_guide_designer_keep_text_refusal_names_a_way_that_works()
{
	$tree = pg_agent_guide_designer_example_tree();

	$text = pg_design_ai_apply_ops($tree, array(array('op' => 'update', 'node' => 'sd_5', 'text' => 'Menu')));

	pg_assert_false($text['ok'], 'text on a region is refused');
	pg_assert_same('design_keep_inside', $text['code']);
	pg_assert_true(strpos($text['error'], 'set_props') === false, 'a region has no settings set_props takes: ' . $text['error']);

	$props = pg_design_ai_apply_ops($tree, array(array('op' => 'set_props', 'node' => 'sd_5', 'props' => array('regionName' => 'Footer'))));

	pg_assert_false($props['ok'], 'set_props on a region is refused too');

	$with_props = pg_design_ai_tree(array(
		'type'     => 'root',
		'_id'      => 'sd_1',
		'props'    => array(),
		'children' => array(
			array('type' => 'component', '_id' => 'sd_2', 'props' => array('componentType' => 'alert', 'variant' => 'info'), 'children' => array())
		)
	));

	$component = pg_design_ai_apply_ops($with_props, array(array('op' => 'update', 'node' => 'sd_2', 'text' => 'Hi')));

	pg_assert_false($component['ok'], 'text on a component is refused');
	pg_assert_contains('set_props', $component['error'], 'a component has settings set_props takes');
	pg_assert_true(pg_design_ai_apply_ops($with_props, array(array('op' => 'set_props', 'node' => 'sd_2', 'props' => array('variant' => 'warning'))))['ok'], 'and set_props takes them');

	$guide = agent_guide_designer_test_text();

	pg_assert_true(strpos($guide, 'use set_props or leave it') === false, 'the topic does not send every <pg-keep> part to set_props');
	pg_assert_contains('set_props sets only its data-pg-props', $guide);
}

// The content types the topic names as other <pg-keep> kinds are ones the
// page draws and shows as their own kind.
function test_agent_guide_designer_content_kinds_are_real()
{
	$guide = agent_guide_designer_test_text();
	$kinds = pg_agent_guide_designer_content_kinds();

	pg_assert_true(count($kinds) > 0, 'some named');
	pg_assert_contains('else a content type (' . implode(', ', $kinds) . ')', $guide);

	foreach ($kinds as $kind) {
		pg_assert_same($kind, pg_design_ai_island_kind(array('type' => 'content', 'props' => array('contentType' => $kind))), $kind . ' is shown as its own kind');
		pg_assert_true(_render_content_html(array('contentType' => $kind, 'html' => '<b>x</b>'), '') !== '', $kind . ' is a content type the page draws');
	}

	pg_assert_same('', _render_content_html(array('contentType' => 'video'), ''), 'a type the page does not know draws nothing');
}
