<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shared component's tree as the designer's assistant works on
 * it (includes/fn/designer_ai_component_tree.php): the Studio stores a
 * component from its own element, so it has no root. It is read and changed
 * like a page and stored again in the shape it had; Take back writes the
 * bytes that were there.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_component_tree.php');
require_once(__DIR__ . '/helpers/php_run.php');

function _dai_ctree_node($type, $id, $props = array(), $children = array())
{
	return array('_id' => $id, 'type' => $type, 'props' => $props, 'children' => $children);
}

function _dai_ctree_text($id, $text, $props = array())
{
	return _dai_ctree_node('content', $id, array('contentType' => 'paragraph', 'text' => $text) + $props);
}

/**
 * The shapes components are stored in: name => array(tree, the element's
 * id that holds the words "Hizmetlerimiz").
 */
function _dai_ctree_shapes()
{
	return array(
		'nav'       => _dai_ctree_node('semantic', 'sd_4', array('tag' => 'nav', 'cssClass' => 'navbar', '_variants' => array(array('name' => 'Dark', 'nodes' => array('sd_4' => array('cssClass' => 'navbar bg-dark'))))), array(
			_dai_ctree_text('sd_5', 'Hizmetlerimiz'),
			_dai_ctree_text('sd_6', 'Locked words', array('_locked' => true)),
		)),
		'section'   => _dai_ctree_node('semantic', 'sd_2', array('tag' => 'section'), array(_dai_ctree_node('container', 'sd_3', array('fluid' => true), array(_dai_ctree_text('sd_9', 'Hizmetlerimiz'))))),
		'footer'    => _dai_ctree_node('semantic', 'sd_12', array('tag' => 'footer', '_attrs' => array()), array(_dai_ctree_text('sd_13', 'Hizmetlerimiz'))),
		'container' => _dai_ctree_node('container', 'sd_1', array(), array(_dai_ctree_text('sd_2', 'Hizmetlerimiz'))),
		'one text'  => _dai_ctree_text('sd_7', 'Hizmetlerimiz'),
		'nested'    => _dai_ctree_node('semantic', 'sd_3', array('tag' => 'header'), array(_dai_ctree_node('shared_ref', 'sd_5', array('sharedId' => 8)), _dai_ctree_text('sd_6', 'Hizmetlerimiz'))),
		'root'      => _dai_ctree_node('root', 'sd_1', array(), array(_dai_ctree_node('shared_ref', 'sd_2', array('sharedId' => 8)), _dai_ctree_text('sd_3', 'Hizmetlerimiz'))),
	);
}

/**
 * Runs a script on a site in a process of its own: the components are the
 * shapes, numbered from 11, and 8 is the one another holds. $sent is what
 * the script needs; it echoes JSON.
 */
function _dai_ctree_site($script, $rows)
{
	return pg_test_php_run('$rows = ' . var_export($rows, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_INIT_LOADED', true);
class db { public static $con = null; }
$GLOBALS['components'] = $rows;
$GLOBALS['proposal'] = null;
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function e($text) { return addslashes((string) $text); }
function pg_schema_has() { return true; }
function waf_table_has_column() { return true; }
function pg_recycle_bin_folder_id() { return 0; }
function pg_multi_page_design_ready() { return false; }
function get_folders_in_folder() { return array(); }
function pg_sw_away_of($node) { return 0; }
function _component($id)
{
	return isset($GLOBALS['components'][$id]) ? array('id' => $id, 'name' => 'Part ' . $id, 'system_region_config' => '', 'tree_json' => $GLOBALS['components'][$id]) : null;
}
function db_item($sql)
{
	if (preg_match("/FROM shared_components WHERE id = '(\d+)'/", $sql, $m)) return _component((int) $m[1]);
	return (strpos($sql, 'design_proposals') !== false) ? $GLOBALS['proposal'] : null;
}
function db_items($sql)
{
	if (strpos($sql, 'FROM shared_components') === false) return array();
	$ids = preg_match('/IN \(([\d, ]+)\)/', $sql, $m) ? array_map('intval', explode(',', $m[1])) : array_keys($GLOBALS['components']);
	return array_values(array_filter(array_map('_component', $ids)));
}
function db_value($sql) { return 0; }
function db($sql)
{
	if (preg_match("/^UPDATE shared_components SET tree_json = '(.*)', updated_at = \d+ WHERE id = '(\d+)'/s", $sql, $m)) $GLOBALS['components'][(int) $m[2]] = stripslashes($m[1]);
	if (preg_match("/^UPDATE design_proposals SET status = 'applied'.*before_tree = '(.*)',\s+after_hash = '(\w+)', decided_by = '(\d+)'/s", $sql, $m)) {
		$GLOBALS['proposal'] = array('status' => 'applied', 'applied_to' => 'page', 'before_tree' => stripslashes($m[1]), 'after_hash' => $m[2], 'decided_by' => $m[3]) + $GLOBALS['proposal'];
	}
	if (strpos($sql, "SET status = 'reverted'") !== false) $GLOBALS['proposal']['status'] = 'reverted';
	return true;
}
require $pg_dir . '/includes/fn/page_facts.php';
require $pg_dir . '/includes/fn/tree_search.php';
require $pg_dir . '/includes/fn/designer.php';
require $pg_dir . '/includes/fn/custom_form.php';
require $pg_dir . '/includes/designer_ai.php';
function _proposal($id, $ops)
{
	$base = pg_design_ai_place_tree(pg_design_ai_component_target($id));
	$GLOBALS['proposal'] = array('id' => 1, 'request_id' => 0, 'agent' => 'ai', 'app_id' => 0, 'page_id' => 0, 'style_id' => 0, 'node_id' => pg_design_ai_component_node_id($id),
		'ops' => json_encode($ops), 'steps' => '{}', 'summary' => '', 'base_hash' => $base ? pg_design_ai_hash($base) : '', 'status' => 'pending', 'applied_to' => '', 'before_tree' => '',
		'after_hash' => '', 'requested_by' => 3, 'decided_by' => 0, 'decided_at' => 0, 'channel_id' => 0, 'message_id' => 0, 'created_at' => 1, 'error' => '');
}
PHP
		. "\n" . $script);
}

function _dai_ctree_rows()
{
	$rows = array(8 => json_encode(_dai_ctree_text('sd_1', 'Held inside another'), JSON_UNESCAPED_UNICODE));

	foreach (array_values(_dai_ctree_shapes()) as $i => $tree) {
		$rows[11 + $i] = pg_designer_tree_encode($tree);
	}

	return $rows;
}

// Every shape is read, with the stored nodes under the ids they carry.
function test_designer_ai_component_tree_reads_every_shape()
{
	foreach (_dai_ctree_shapes() as $name => $stored) {
		$json = pg_designer_tree_encode($stored);
		$tree = pg_design_ai_place_tree(array('component_id' => 7, 'tree_json' => $json));

		pg_assert_same('root', $tree['type'] ?? '', $name . ': starts at a root');
		pg_assert_same($name !== 'root', pg_design_ai_component_wrapped($tree), $name . ': a root is made where there is none');
		pg_assert_same($stored['_id'], ($name === 'root') ? $tree['_id'] : $tree['children'][0]['_id'], $name . ': its own element keeps its id');
		pg_assert_contains('Hizmetlerimiz', pg_design_ai_view($tree)['html'], $name . ': the words are read');
		pg_assert_same($json, pg_design_ai_component_json($json, $tree), $name . ': nothing changed, the stored bytes');
	}

	pg_assert_same(null, pg_design_ai_place_tree(array('component_id' => 7, 'tree_json' => 'x')), 'no tree');
	pg_assert_same(null, pg_design_ai_place_tree(array('component_id' => 7, 'tree_json' => '[]')), 'an empty one');
	pg_assert_same(null, pg_design_ai_place_tree(array('page_id' => 7, 'tree_json' => pg_designer_tree_encode(_dai_ctree_shapes()['nav']))), 'a page still starts at its root');
}

// A tree the editor never opened has no ids: every reading gives the same.
function test_designer_ai_component_tree_without_ids()
{
	$json = '{"type":"semantic","props":{"tag":"nav"},"children":[{"type":"content","props":{"contentType":"paragraph","text":"A"}}]}';
	$tree = pg_design_ai_component_tree($json);

	pg_assert_same('sd_1', $tree['children'][0]['_id'], 'its own element first');
	pg_assert_same('sd_2', $tree['children'][0]['children'][0]['_id']);
	pg_assert_same($json, pg_design_ai_component_json($json, pg_design_ai_component_tree($json)), 'read and not changed, not one byte');
}

// Apply writes the changed words and nothing else; Take back gives the
// bytes that were stored.
function test_designer_ai_component_apply_and_take_back()
{
	$rows = _dai_ctree_rows();
	$got = _dai_ctree_site(<<<'PHP'
$out = array();
foreach (array_keys($rows) as $id) {
	if ($id === 8) continue;
	_proposal($id, array(array('op' => 'replace_text', 'find' => 'Hizmetlerimiz', 'replace' => 'Hizmetler')));
	$user = array('id' => 3, 'role' => 1);
	$done = pg_design_ai_apply_to_page($user, 1);
	$written = $GLOBALS['components'][$id];
	$offered = pg_design_ai_revertible($GLOBALS['proposal']);
	$back = pg_design_ai_revert($user, 1);
	$out[$id] = array($done['error'], $written, $offered, $back['error'], $GLOBALS['components'][$id]);
}
echo json_encode($out);
PHP
		, $rows);

	if ($got === null) {
		return;
	}

	pg_assert_same('', $got['error'] ?? '', 'the script runs');

	foreach (array_keys(_dai_ctree_shapes()) as $i => $name) {
		$stored = $rows[11 + $i];
		$one = $got[11 + $i];

		pg_assert_same('', $one[0], $name . ': applied');
		pg_assert_same(str_replace('Hizmetlerimiz', 'Hizmetler', $stored), $one[1], $name . ': the same shape, the words changed');
		pg_assert_true($one[2], $name . ': Take back is offered');
		pg_assert_same('', $one[3], $name . ': taken back');
		pg_assert_same($stored, $one[4], $name . ': the bytes that were there');
	}
}

// The bytes come back also where the assistant's reading fills in ids.
function test_designer_ai_component_take_back_without_ids()
{
	$json = '{ "type":"semantic", "props":{"tag":"nav"}, "children":[{"type":"content","props":{"contentType":"paragraph","text":"Eski"}}] }';
	$got = _dai_ctree_site(<<<'PHP'
_proposal(11, array(array('op' => 'update', 'node' => 'sd_2', 'text' => 'Yeni')));
$user = array('id' => 3, 'role' => 1);
$done = pg_design_ai_apply_to_page($user, 1);
$written = json_decode($GLOBALS['components'][11], true);
$back = pg_design_ai_revert($user, 1);
echo json_encode(array($done['error'], $written, $back['error'], $GLOBALS['components'][11]));
PHP
		, array(11 => $json));

	if ($got === null) {
		return;
	}

	pg_assert_same('', $got['error'] ?? '', 'the script runs');
	pg_assert_same('', $got[0]);
	pg_assert_same('semantic', $got[1]['type'], 'stored from its own element');
	pg_assert_same('Yeni', $got[1]['children'][0]['props']['text']);
	pg_assert_same('', $got[2]);
	pg_assert_same($json, $got[3], 'as it was, spaces and all');
}

// find_text names the element read_page shows.
function test_designer_ai_component_find_names_the_read_ids()
{
	$got = _dai_ctree_site(<<<'PHP'
echo json_encode(pg_design_ai_site_find(array('page_id' => 9), array('words' => 'eski'))['places']);
PHP
		, array(11 => '{"type":"semantic","props":{"tag":"nav"},"children":[{"type":"content","props":{"contentType":"paragraph","text":"Eski"}}]}'));

	if ($got === null) {
		return;
	}

	pg_assert_same('sd_2', $got[0]['node'] ?? '', 'the id read_page gives it');
	pg_assert_same(11, $got[0]['component_id'] ?? 0);
}

// The component stays one element: a refusal says what to do instead.
function test_designer_ai_component_stays_one_element()
{
	$tree = pg_design_ai_component_tree(pg_designer_tree_encode(_dai_ctree_shapes()['nav']));
	$refused = array(
		'removed'          => array(array('op' => 'remove', 'node' => 'sd_4')),
		'one beside it'    => array(array('op' => 'insert', 'after' => 'sd_4', 'html' => '<p>x</p>')),
		'one in the root'  => array(array('op' => 'insert', 'parent' => PG_DESIGN_AI_COMPONENT_ROOT, 'index' => 0, 'html' => '<p>x</p>')),
		'replaced by two'  => array(array('op' => 'replace', 'node' => 'sd_4', 'html' => '<p>x</p><p>y</p>')),
		'a part moved out' => array(array('op' => 'move', 'node' => 'sd_5', 'before' => 'sd_4')),
	);

	foreach ($refused as $label => $ops) {
		$result = pg_design_ai_apply_ops($tree, $ops);
		pg_assert_false($result['ok'], $label);
		pg_assert_same('design_op_invalid', $result['code'], $label);
		pg_assert_contains('Put new parts inside it', $result['error'], $label);
	}

	$inside = pg_design_ai_apply_ops($tree, array(array('op' => 'insert', 'parent' => 'sd_4', 'index' => 1, 'html' => '<p>New</p>')));
	pg_assert_true($inside['ok'], 'a part inside it');
	pg_assert_same(3, count($inside['tree']['children'][0]['children']));
}

// What a component keeps on its own element outlives a rewrite of it.
function test_designer_ai_component_variants_outlive_a_replace()
{
	$stored = _dai_ctree_shapes()['nav'];
	$tree = pg_design_ai_component_tree(pg_designer_tree_encode($stored));
	$result = pg_design_ai_apply_ops($tree, array(array('op' => 'replace', 'node' => 'sd_4', 'html' => '<nav class="navbar"><p>New</p></nav>')));

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same($stored['props']['_variants'], $result['tree']['children'][0]['props']['_variants'] ?? null);
	pg_assert_same('semantic', json_decode(pg_design_ai_component_json('', $result['tree']), true)['type'], 'stored without the root');
}

// A locked part stays locked, and who may not design gets nothing applied.
function test_designer_ai_component_locks_and_rights_stay()
{
	$tree = pg_design_ai_component_tree(pg_designer_tree_encode(_dai_ctree_shapes()['nav']));
	$locked = pg_design_ai_apply_ops($tree, array(array('op' => 'update', 'node' => 'sd_6', 'text' => 'x')));
	pg_assert_false($locked['ok'], 'a locked part');
	pg_assert_same('design_keep_inside', $locked['code']);
	pg_assert_contains('<pg-keep', pg_design_ai_view($tree)['html'], 'read as a kept part');

	$whole = _dai_ctree_shapes()['footer'];
	$whole['props']['_locked'] = true;
	$locked = pg_design_ai_apply_ops(pg_design_ai_component_tree(pg_designer_tree_encode($whole)), array(array('op' => 'replace_text', 'find' => 'Hizmetlerimiz', 'replace' => 'x')));
	pg_assert_false($locked['ok'], 'the whole component locked: its words are not read');

	$rows = _dai_ctree_rows();
	$got = _dai_ctree_site(<<<'PHP'
$out = array();
foreach (array(array('id' => 3, 'role' => 3), array('id' => 4, 'role' => 1)) as $user) {
	_proposal(11, array(array('op' => 'update', 'node' => 'sd_5', 'text' => 'x')));
	$out[] = pg_design_ai_apply_to_page($user, 1)['code'];
	$out[] = $GLOBALS['components'][11];
}
echo json_encode($out);
PHP
		, $rows);

	if ($got === null) {
		return;
	}

	pg_assert_same(array('refused', $rows[11], 'refused', $rows[11]), $got, 'a user who does not design, and a designer who did not ask');
}
