<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the risk tiers of agent work (includes/workspace/agent_tiers.php):
 * the tier of a change from the catalogue, of an answer, and what a
 * channel-agent row's tier allows.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

// A catalogue of the shape ws_change_types() builds (it reads the database
// to build itself): the kinds and fields the tiers tell apart.
function workspace_agent_tiers_test_types()
{
	return array(
		'product'     => array('actions' => array('update', 'create', 'delete'), 'fields' => array('name' => array('text'), 'enabled' => array('bool'), 'price' => array('money'), 'track_stock' => array('bool'), 'backorder' => array('bool'), 'shippable' => array('bool'))),
		'contact'     => array('actions' => array('update'), 'fields' => array('first_name' => array('text'), 'description' => array('long'), 'member_id' => array('text'), 'expiration_date' => array('date'))),
		'order'       => array('actions' => array('update'), 'fields' => array('status' => array('enum'), 'notes' => array('long'), 'po_number' => array('text'), 'cancellation_reason' => array('long'))),
		'task'        => array('actions' => array('update'), 'fields' => array('title' => array('text'))),
		'note'        => array('actions' => array('create'), 'fields' => array('title' => array('text'))),
		'erp_account' => array('actions' => array('update', 'create'), 'fields' => array('name' => array('text'), 'credit_limit' => array('money'))),
		'erp_quote'   => array('actions' => array('create', 'invoice'), 'fields' => array()),
		'user'        => array('actions' => array('update'), 'fields' => array('email' => array('text'))),
		'stock'       => array('actions' => array('update'), 'fields' => array('quantity' => array('int'))),
	);
}

function test_workspace_change_tier()
{
	$t = workspace_agent_tiers_test_types();

	// Reversible: text and flags of a product, a task, a note, an order's notes.
	pg_assert_same(2, ws_change_tier('product', 'update', array('name', 'enabled'), $t));
	pg_assert_same(2, ws_change_tier('product', 'create', array('name'), $t));
	pg_assert_same(2, ws_change_tier('task', 'update', array(), $t));
	pg_assert_same(2, ws_change_tier('note', 'create', array(), $t));
	pg_assert_same(2, ws_change_tier('order', 'update', array('notes', 'po_number'), $t));

	// Irreversible: a deletion, money, an order's status, accounting, accounts.
	pg_assert_same(3, ws_change_tier('product', 'delete', array(), $t));
	pg_assert_same(3, ws_change_tier('product', 'update', array('name', 'price'), $t));
	pg_assert_same(3, ws_change_tier('order', 'update', array('status'), $t));
	pg_assert_same(3, ws_change_tier('order', 'update', array('cancellation_reason'), $t));
	pg_assert_same(3, ws_change_tier('erp_account', 'update', array('name'), $t));
	pg_assert_same(3, ws_change_tier('erp_quote', 'create', array(), $t));
	pg_assert_same(3, ws_change_tier('user', 'update', array(), $t));
	pg_assert_same(3, ws_change_tier('stock', 'update', array('quantity'), $t), 'a stock count reaches buyers at once');
	pg_assert_same(3, ws_changes_tier(array(array('type' => 'stock', 'action' => 'update', 'fields' => array('quantity' => 0))), $t));

	// A membership link or expiry reaches a person's access; stock tracking
	// and backorder decide whether buyers can order past the shelf.
	pg_assert_same(3, ws_change_tier('contact', 'update', array('member_id'), $t), 'a membership link reaches access');
	pg_assert_same(3, ws_change_tier('contact', 'update', array('expiration_date'), $t), 'a membership expiry reaches access');
	pg_assert_same(3, ws_change_tier('product', 'update', array('track_stock'), $t), 'stock tracking reaches buyers');
	pg_assert_same(3, ws_change_tier('product', 'update', array('backorder'), $t), 'backorder reaches buyers');
	pg_assert_same(2, ws_change_tier('contact', 'update', array('first_name', 'description'), $t), 'other contact fields stay reversible');
	pg_assert_same(2, ws_change_tier('product', 'update', array('shippable', 'enabled'), $t), 'other product flags stay reversible');
	pg_assert_same(3, ws_assist_change_tier('product', 'update', array('backorder'), $t), 'an assistant job reads the same map');
	pg_assert_same(3, ws_assist_change_tier('contact', 'update', array('member_id'), $t));
	pg_assert_same(2, ws_assist_change_tier('contact', 'update', array('first_name'), $t));

	// Unknown kinds, actions and fields are never run unattended.
	pg_assert_same(3, ws_change_tier('nothing', 'update', array(), $t));
	pg_assert_same(3, ws_change_tier('order', 'delete', array(), $t));
	pg_assert_same(3, ws_change_tier('product', 'update', array('no_such_field'), $t));
}

function test_workspace_changes_tier_and_allows()
{
	$t = workspace_agent_tiers_test_types();

	pg_assert_same(1, ws_changes_tier(array(), $t));
	pg_assert_same(2, ws_changes_tier(array(array('type' => 'task', 'action' => 'update', 'fields' => array('title' => 'x'))), $t));
	pg_assert_same(2, ws_changes_tier(array(array('type' => 'task', 'action' => 'update', 'fields' => array('title'))), $t), 'field names as a list');
	pg_assert_same(3, ws_changes_tier(array(
		array('type' => 'task', 'action' => 'update', 'fields' => array('title' => 'x')),
		array('type' => 'product', 'action' => 'update', 'fields' => array('price' => 100)),
	), $t));

	pg_assert_true(ws_agent_tier_allows(1, 1));
	pg_assert_true(!ws_agent_tier_allows(1, 2), 'tier 1 only reads and writes messages');
	pg_assert_true(ws_agent_tier_allows(2, 2));
	pg_assert_true(!ws_agent_tier_allows(2, 3));
	pg_assert_true(ws_agent_tier_allows(3, 3));
	pg_assert_true(!ws_agent_tier_allows(9, 2), 'a tier out of range counts as 1');
	pg_assert_true(!ws_agent_tier_allows(0, 2));
}

// What a sale is made of, by the real catalogue: a price alone and over many
// products, a new offer, and the flags that put a product or an offer on sale.
// The two flags can be taken back, so their tier is 2, and a person is asked
// about them every time all the same (ws_change_asks_always()).
function test_workspace_change_tier_of_a_sale()
{
	$t = pg_test_ws_change_types();

	pg_assert_same(3, ws_change_tier('product', 'update', array('price'), $t), 'a price');
	pg_assert_same(3, ws_change_tier('product', 'update', array('compare_at_price'), $t), 'a compare-at price');
	pg_assert_same(2, ws_change_tier('product', 'update', array('enabled'), $t), 'on sale or off');
	pg_assert_true(ws_change_asks_always('product', 'update', array('enabled'), $t), 'on sale or off is asked');
	pg_assert_same(3, ws_change_row_tier(array(
		'record_type' => 'product',
		'action'      => 'bulk',
		'fields'      => json_encode(array('type' => 'product', 'action' => 'update', 'scope' => 'ids', 'ids' => array(1, 2), 'field' => 'price', 'fields' => array(), 'operation' => 'percent', 'value' => -10)),
	), $t), 'a price changed in bulk by percent');
	pg_assert_same(3, ws_change_tier('offer', 'create', array('code', 'actions'), $t), 'an offer made');
	pg_assert_same(2, ws_change_tier('offer', 'update', array('status'), $t), 'an offer turned on or off');
	pg_assert_true(ws_change_asks_always('offer', 'update', array('status'), $t), 'an offer turned on or off is asked');
}

// The kinds held irreversible as a whole are kinds of the catalogue.
function test_workspace_change_tier3_types_are_in_the_catalogue()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php')
		. str_replace("array('erp_make'", "        'erp_make'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_make.php'));

	foreach (ws_change_tier3_types() as $type) {
		pg_assert_true(strpos($source, "        '" . $type . "' => array(") !== false, $type . ' is a kind');
	}
}

// A catalogue with the columns the undo compares against.
function workspace_agent_undo_test_types()
{
	return array(
		'product' => array('actions' => array('update', 'create', 'delete'), 'fields' => array('name' => array('text', 255, 'Name', 'name'), 'price' => array('money', 0, 'Price', 'price'), 'tags' => array('ids', 'tag', 'Tags', ''))),
		'note'    => array('actions' => array('create'), 'fields' => array('title' => array('text', 150, 'Title', 'title'))),
		'task'    => array('actions' => array('update'), 'fields' => array('title' => array('text', 150, 'Title', 'title'))),
	);
}

function workspace_agent_undo_test_row($type, $action, $fields, $extra = array())
{
	return array_merge(array(
		'record_type'     => $type,
		'action'          => $action,
		'record_id'       => 7,
		'fields'          => json_encode($fields),
		'status'          => 'applied',
		'applied_by_kind' => 'app',
		'decided_at'      => 1000,
	), $extra);
}

function test_workspace_agent_applies_at_once()
{
	$t = workspace_agent_undo_test_types();
	$name = workspace_agent_undo_test_row('product', 'update', array(array('name' => 'name', 'from' => 'A', 'to' => 'B')));
	$price = workspace_agent_undo_test_row('product', 'update', array(array('name' => 'price', 'from' => 100, 'to' => 200)));

	pg_assert_same(2, ws_change_row_tier($name, $t));
	pg_assert_same(3, ws_change_row_tier($price, $t));
	pg_assert_true(ws_agent_applies_at_once(array($name), 2, $t));
	pg_assert_true(!ws_agent_applies_at_once(array($name), 1, $t), 'tier 1 only proposes');
	pg_assert_true(!ws_agent_applies_at_once(array($name, $price), 2, $t), 'one change above the tier keeps the whole answer a proposal');
	pg_assert_true(ws_agent_applies_at_once(array($name, $price), 3, $t));
	pg_assert_true(!ws_agent_applies_at_once(array(), 3, $t));
	pg_assert_same(3, ws_change_row_tier(workspace_agent_undo_test_row('mcp_call', 'run', array()), $t), 'an unknown kind is tier 3');
}

function test_workspace_agent_undo_reverse()
{
	$t = workspace_agent_undo_test_types();

	$update = ws_agent_undo_reverse(workspace_agent_undo_test_row('product', 'update', array(array('name' => 'name', 'from' => 'A', 'to' => 'B'))), $t);
	pg_assert_same(array('action' => 'update', 'fields' => array(array('name' => 'name', 'from' => 'B', 'to' => 'A'))), $update, 'written back from the before value, checked against what the agent wrote');

	$create = ws_agent_undo_reverse(workspace_agent_undo_test_row('product', 'create', array(array('name' => 'name', 'from' => '', 'to' => 'New'))), $t);
	pg_assert_same(array('action' => 'delete', 'fields' => array(array('name' => 'name', 'from' => 'New', 'to' => ''))), $create, 'a new record is deleted');

	pg_assert_same(array('action' => 'delete', 'fields' => array()), ws_agent_undo_reverse(workspace_agent_undo_test_row('note', 'create', array(array('name' => 'title', 'from' => '', 'to' => 'N'))), $t), 'a new note goes by its own rule (workspace_made_undo_test.php)');
	$t['label'] = array('actions' => array('create', 'update')) + $t['product'];
	pg_assert_same(null, ws_agent_undo_reverse(workspace_agent_undo_test_row('label', 'create', array(array('name' => 'name', 'from' => '', 'to' => 'N'))), $t), 'a kind that cannot delete');
	pg_assert_same(null, ws_agent_undo_reverse(workspace_agent_undo_test_row('product', 'update', array(array('name' => 'price', 'from' => 1, 'to' => 2))), $t), 'tier 3 is irreversible');
	pg_assert_same(null, ws_agent_undo_reverse(workspace_agent_undo_test_row('product', 'update', array(array('name' => 'tags', 'from' => '', 'to' => array(1)))), $t), 'a value the record does not keep');
	pg_assert_same(null, ws_agent_undo_reverse(workspace_agent_undo_test_row('product', 'update', array(array('name' => 'name', 'from' => 'A', 'to' => 'B')), array('record_id' => 0)), $t));
}

function test_workspace_agent_undo_open()
{
	$row = workspace_agent_undo_test_row('task', 'update', array());

	pg_assert_true(ws_agent_undo_open($row, 1000 + WS_AGENT_UNDO_SECONDS));
	pg_assert_true(!ws_agent_undo_open($row, 1001 + WS_AGENT_UNDO_SECONDS), 'seven days');
	pg_assert_true(!ws_agent_undo_open(array_merge($row, array('applied_by_kind' => 'user')), 1000), 'a person applied it');
	pg_assert_true(!ws_agent_undo_open(array_merge($row, array('status' => 'undone')), 1000));
	pg_assert_true(!ws_agent_undo_open(array_merge($row, array('decided_at' => 0)), 1000));
}

function test_ws_api_agent_key_proposes()
{
	$assistants = array(
		'claude'  => array('key' => 'claude', 'app_id' => 2),
		'ai'      => array('key' => 'ai', 'app_id' => 3),
		'agent:7' => array('key' => 'agent:7', 'app_id' => 13),
		'model:4' => array('key' => 'model:4', 'app_id' => 14),
		'agent:8' => array('key' => 'agent:8', 'app_id' => 2),
	);

	pg_assert_true(ws_api_agent_key_proposes($assistants, 13, false), 'an app agent\'s own key proposes in a channel');
	pg_assert_false(ws_api_agent_key_proposes($assistants, 14, false), 'a model agent answers its requests');
	pg_assert_false(ws_api_agent_key_proposes($assistants, 3, false), 'Pinegrap AI answers its requests');
	pg_assert_false(ws_api_agent_key_proposes($assistants, 2, false), 'Claude\'s application, even registered as an agent');
	pg_assert_false(ws_api_agent_key_proposes($assistants, 13, true), 'a Claude key');
	pg_assert_false(ws_api_agent_key_proposes($assistants, 99, false), 'no assistant: the ordinary application path');
	pg_assert_false(ws_api_agent_key_proposes($assistants, 0, false));
}

// A row's tier as the code reads it: 1 to 3, anything else (no row, a
// value out of range) is 1.
function test_workspace_agent_tier_clean()
{
	pg_assert_same(1, ws_agent_tier_clean(0), 'no row reads as 1');
	pg_assert_same(1, ws_agent_tier_clean(null), 'NULL from MAX() reads as 1');
	pg_assert_same(1, ws_agent_tier_clean(7), 'out of range reads as 1');
	pg_assert_same(2, ws_agent_tier_clean('2'), 'a stored tier');
	pg_assert_same(3, ws_agent_tier_clean(3), 'the highest tier');
}

// The tier of an application's agent in a channel counts only an active
// agent: a paused or switched-off one has its changes kept as proposals.
function test_workspace_channel_agent_tier_sql()
{
	$sql = ws_channel_agent_tier_sql(25, 13);

	pg_assert_contains("a.status = 'active'", $sql, 'only an active agent');
	pg_assert_contains("ca.channel_id = '25'", $sql, 'the channel');
	pg_assert_contains("a.app_id = '13'", $sql, 'the application');
	pg_assert_contains('ca.allowed = 1', $sql, 'an allowed row');
	pg_assert_contains("a.kind = 'app'", $sql, 'an application agent');
}

// Undoing an agent's new record deletes it: a contact or an event a person
// edited since is not deleted with their work (kinds without a bin).
/**
 * A kind an agent makes at once and whose deletion is final keeps a person's
 * later edits: its last-change column is known, or the table keeps none.
 */
function test_workspace_agent_undo_keeps_later_edits_of_every_kind_without_a_bin()
{
	// Kinds with a bin or an undo of their own, and tables with no time of a change.
	$without = array('product', 'product_group', 'file', 'glossary_term', 'plan_item', 'task_time', 'board_field', 'memory_record', 'task', 'page_new', 'form_new', 'short_link');

	foreach (ws_change_types() as $type => $kind) {
		$actions = (array) ($kind['actions'] ?? array());

		if (!in_array('create', $actions, true) || !in_array('delete', $actions, true) || ws_change_binned($type) || !empty($kind['ask_always']) || in_array($type, $without, true)) {
			continue;
		}

		$row = array('record_type' => $type, 'action' => 'create', 'record_id' => 7, 'fields' => json_encode(array(array('name' => 'name', 'to' => 'x'))));

		if (ws_change_row_tier($row) === WS_TIER_REVERSIBLE) {
			pg_assert_true(isset(ws_agent_undo_stamps()[$type]), $type . ': its Undo would delete what a person wrote on it since');
		}
	}

	pg_assert_true(ws_agent_undo_touched('shipping_method', array('timestamp' => 5000), 1000), 'a rate was typed since');
	pg_assert_true(!ws_agent_undo_touched('shipping_method', array('timestamp' => 1003), 1000));
	pg_assert_true(ws_agent_undo_touched('menu_item', array('last_modified_timestamp' => 5000), 1000));
}

function test_workspace_agent_undo_touched()
{
	pg_assert_true(ws_agent_undo_touched('contact', array('timestamp' => 1000 + 3600), 1000), 'a person edited the contact later');
	pg_assert_true(!ws_agent_undo_touched('contact', array('timestamp' => 1002), 1000), 'the agent\'s own write');
	pg_assert_true(ws_agent_undo_touched('calendar_event', array('last_modified_timestamp' => 5000), 1000));
	pg_assert_true(!ws_agent_undo_touched('calendar_event', array('last_modified_timestamp' => 1000), 1000));
	pg_assert_true(!ws_agent_undo_touched('product', array('timestamp' => 9000), 1000), 'a binned kind keeps the edit in the bin');
	pg_assert_true(!ws_agent_undo_touched('contact', array(), 1000), 'no timestamp to read');
}
