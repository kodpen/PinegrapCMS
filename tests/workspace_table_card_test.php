<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card of a channel's Data table in the conversation
 * (includes/workspace/wtable_card.php): the card a reader, a writer and a
 * stranger get, a binned and a gone table, the refusals of making a
 * channel's table from the window and of posting a card, the hooks that
 * keep the card in step, the conversation's payload and the API's message.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A function's source without its comment lines.
function ws_table_card_test_code($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

// A live channel table of six columns and four rows, read for a reader.
function ws_table_card_test_facts($access, $table = array())
{
	$columns = array();
	$names = array('Name', 'Stage', 'Owner', 'Value', 'Phone', 'Notes');
	$types = array('text', 'status', 'person', 'text', 'text', 'text');

	foreach ($names as $i => $name) {
		$options = ($types[$i] === 'status') ? array('choices' => array(array('key' => 's1', 'label' => 'New lead', 'color' => '#0d6efd'))) : array();
		$columns[(string) (10 + $i)] = array('id' => 10 + $i, 'name' => $name, 'type' => $types[$i], 'options' => $options);
	}

	$rows = array();

	foreach (array('Ada', 'Can', 'Deniz', 'Ece') as $i => $who) {
		$rows[] = array('id' => 100 + $i, 'cells' => array('10' => $who, '11' => 's1', '12' => 7, '13' => 'x'));
	}

	return array(
		'table_id' => 42,
		'table'    => $table + array('id' => 42, 'name' => 'Leads', 'row_count' => 14, 'updated_at' => 1767225600, 'deleted_at' => 0, 'card_message_id' => 900),
		'access'   => $access,
		'columns'  => $columns,
		'rows'     => $rows,
		'people'   => array(7 => array('id' => 7, 'name' => 'Ayşe')),
		'changed'  => array('id' => 7, 'name' => 'Ayşe'),
		'url'      => '/panel/workspace_wtables.php',
	);
}

// The state follows the row: none left is gone, a deleted_at is the bin.
function test_ws_table_card_state()
{
	pg_assert_same('gone', ws_wtable_card_state(null));
	pg_assert_same('binned', ws_wtable_card_state(array('deleted_at' => 1767225600)));
	pg_assert_same('live', ws_wtable_card_state(array('deleted_at' => 0)));
	pg_assert_same('live', ws_wtable_card_state(array()), 'before the bin step, no deleted_at');
}

// A reader of the channel sees the table: four columns, three rows as the
// grid writes them, the rest counted, and may not write.
function test_ws_table_card_for_a_reader()
{
	$card = ws_wtable_card_build(ws_table_card_test_facts('view'));

	pg_assert_same('live', $card['state']);
	pg_assert_same('Leads', $card['name']);
	pg_assert_same('/panel/workspace_wtables.php?id=42', $card['url']);
	pg_assert_same(array('Name', 'Stage', 'Owner', 'Value'), array_column($card['columns'], 'name'), 'at most four columns');
	pg_assert_same(2, $card['more_columns'], 'a fifth column and more are counted');
	pg_assert_same(3, count($card['rows']), 'the first three rows');
	pg_assert_same(array('Ada', 'New lead', 'Ayşe', 'x'), array_column($card['rows'][0]['cells'], 'text'), 'a status as its label, a person as a name');
	pg_assert_same('#0d6efd', $card['rows'][0]['cells'][1]['color'], 'the status chip\'s colour');
	pg_assert_same('', $card['rows'][0]['cells'][0]['color']);
	pg_assert_same(14, $card['row_count']);
	pg_assert_same(array('id' => 7, 'name' => 'Ayşe'), $card['changed_by']);
	pg_assert_same(1767225600, $card['changed_at']);
	pg_assert_false($card['can_write'], 'a reader');
	pg_assert_false($card['can_restore']);
}

// Whoever may post in the channel writes in its table.
function test_ws_table_card_for_a_writer()
{
	pg_assert_true(ws_wtable_card_build(ws_table_card_test_facts('edit'))['can_write'], 'edit');
	pg_assert_true(ws_wtable_card_build(ws_table_card_test_facts('owner'))['can_write'], 'a manager');
}

// A stranger the table does not reach gets no card: the message's words
// stay.
function test_ws_table_card_for_a_stranger()
{
	pg_assert_same(null, ws_wtable_card_build(ws_table_card_test_facts('')));
}

// A binned table keeps its head only; a manager may restore it.
function test_ws_table_card_binned()
{
	$card = ws_wtable_card_build(ws_table_card_test_facts('edit', array('deleted_at' => 1767225600)));

	pg_assert_same('binned', $card['state']);
	pg_assert_same('Leads', $card['name'], 'the head stays');
	pg_assert_same(array(), $card['columns'], 'no body');
	pg_assert_same(array(), $card['rows']);
	pg_assert_false($card['can_write'], 'nothing is written in a binned table');
	pg_assert_false($card['can_restore'], 'a writer does not restore');
	pg_assert_true(ws_wtable_card_build(ws_table_card_test_facts('owner', array('deleted_at' => 1767225600)))['can_restore'], 'the channel\'s manager');
	pg_assert_same(null, ws_wtable_card_build(ws_table_card_test_facts('', array('deleted_at' => 1767225600))), 'a stranger');
}

// A table deleted for good says so to whoever reads the message.
function test_ws_table_card_gone()
{
	$facts = ws_table_card_test_facts('');
	$facts['table'] = null;
	$card = ws_wtable_card_build($facts);

	pg_assert_same('gone', $card['state']);
	pg_assert_same(42, $card['table_id']);
	pg_assert_same('', $card['name']);
	pg_assert_same(array(), $card['rows']);
	pg_assert_false($card['can_write']);
}

// An empty table: no rows, its columns still named.
function test_ws_table_card_empty_table()
{
	$facts = ws_table_card_test_facts('edit', array('row_count' => 0));
	$facts['rows'] = array();
	$facts['changed'] = null;
	$card = ws_wtable_card_build($facts);

	pg_assert_same(array(), $card['rows']);
	pg_assert_same(4, count($card['columns']));
	pg_assert_same(null, $card['changed_by']);
}

// Posting a card: a table that has none, in a channel, by whoever writes in it.
function test_ws_table_card_post_refusals()
{
	$code = function ($facts) {
		$refusal = ws_wtable_card_post_refusal($facts + array('ready' => true, 'access' => 'edit', 'home' => true, 'binned' => false, 'card' => false));

		return ($refusal === null) ? '' : $refusal['error'] . '/' . $refusal['status'];
	};

	pg_assert_same('', $code(array()), 'allowed');
	pg_assert_same('', $code(array('access' => 'owner')), 'a manager');
	pg_assert_same('not_ready/503', $code(array('ready' => false)));
	pg_assert_same('not_found/404', $code(array('access' => '')), 'a stranger');
	pg_assert_same('not_found/404', $code(array('binned' => true)));
	pg_assert_same('not_channel_table/422', $code(array('home' => false)), 'a person\'s own table');
	pg_assert_same('forbidden/403', $code(array('access' => 'view')), 'a reader');
	pg_assert_same('card_exists/409', $code(array('card' => true)), 'a table has one card');
}

// Making a channel's table from the window: no direct message, a known
// starter; the name and the limit are the store's (below).
function test_ws_table_card_channel_new_refusals()
{
	$code = function ($facts) {
		$refusal = ws_wtable_channel_new_refusal($facts + array('ready' => true, 'home' => true, 'starter' => '', 'known' => false));

		return ($refusal === null) ? '' : $refusal['error'] . '/' . $refusal['field'];
	};

	pg_assert_same('', $code(array()), 'an empty table');
	pg_assert_same('', $code(array('starter' => 'contacts', 'known' => true)), 'a starter');
	pg_assert_same('not_ready/', $code(array('ready' => false)));
	pg_assert_same('channel_unwritable/channel_id', $code(array('home' => false)), 'a direct message');
	pg_assert_same('starter_unknown/starter', $code(array('starter' => 'nope')));
}

// The refusals are worded as the Data list's "New table" words them.
function test_ws_table_card_refusal_texts()
{
	$limit = ws_wtable_limits()['tables'];

	pg_assert_same(ws_wtable_screen_error_text('name_empty'), ws_wtable_card_refusal_text(ws_wtable_refusal('name_empty', 'name')));
	pg_assert_contains((string) $limit, ws_wtable_card_refusal_text(ws_wtable_refusal('too_many_tables', 'channel_id', 409)), 'the channel\'s limit');
	pg_assert_same(ws_wtable_home_refusal_text(ws_wtable_refusal('too_many_tables', 'channel_id', 409), true), ws_wtable_card_refusal_text(ws_wtable_refusal('too_many_tables', 'channel_id', 409)));
	pg_assert_same(lang('Choose a channel you may write in.'), ws_wtable_card_refusal_text(ws_wtable_refusal('channel_unwritable', 'channel_id')));
	pg_assert_same(lang('This table has its card in the channel already.'), ws_wtable_card_refusal_text(ws_wtable_refusal('card_exists', '', 409)));
	pg_assert_same('You cannot post in that channel.', ws_wtable_card_refusal_text(ws_wtable_refusal('message_refused') + array('message' => 'You cannot post in that channel.')));
}

// The table is made by the store's own functions and checks.
function test_ws_table_card_made_through_the_store()
{
	$check = ws_table_card_test_code('ws_wtable_channel_new_check');
	$make = ws_table_card_test_code('ws_wtable_channel_new');

	pg_assert_contains('ws_wtable_create_check(', $check);
	pg_assert_contains('ws_message_send_check(', $check, 'the card\'s message is checked before anything is made');
	pg_assert_contains('ws_wtable_starter_create(', $make);
	pg_assert_contains('ws_wtable_create(', $make);
	pg_assert_contains('ws_wtable_delete_final(', $make, 'a card not posted takes the table back');
	pg_assert_contains("'channel_id' => max(0, (int) \$channel_id)", ws_table_card_test_code('ws_wtable_starter_create'), 'a starter\'s table may be a channel\'s');
}

// A deleted message clears the column, the table stays; a change of the
// table touches its card.
function test_ws_table_card_hooks()
{
	pg_assert_contains('ws_wtable_card_message_deleted(', ws_table_card_test_code('ws_message_delete'));
	pg_assert_contains('card_message_id = 0', ws_table_card_test_code('ws_wtable_card_message_deleted'));
	pg_assert_false(strpos(ws_table_card_test_code('ws_wtable_card_message_deleted'), 'ws_wtable_delete') !== false, 'the table stays');

	foreach (array('ws_wtable_touch', 'ws_wtable_columns_changed', 'ws_wtable_update', 'ws_wtable_bin_put', 'ws_wtable_restore', 'ws_wtable_delete_final') as $function) {
		pg_assert_contains('ws_wtable_card_touch(', ws_table_card_test_code($function), $function);
	}
}

// The card map reads once for a page: cards, tables, columns, changers.
function test_ws_table_card_map_reads_grouped()
{
	$code = ws_table_card_test_code('ws_wtable_cards_map');

	pg_assert_contains('source_id IN (', $code);
	pg_assert_contains('FROM ws_wtables WHERE id IN (', $code);
	pg_assert_contains('FROM ws_wtable_columns WHERE table_id IN (', $code);
	pg_assert_contains('ws_wtable_access($viewer', $code, 'built for the viewer');
	pg_assert_contains('ws_wtable_card_build(', $code);
}

// The conversation's payload and the API's message carry the card; the
// card's message is not edited.
function test_ws_table_card_in_the_payloads()
{
	pg_assert_contains("'table_cards' => function_exists('ws_wtable_cards_map')", pg_test_function_source('ws_message_payloads'));
	$payload = pg_test_function_source('ws_message_payload');
	pg_assert_contains("'table_card'", $payload);
	pg_assert_contains("!isset(\$extra['table_cards'][\$id])", $payload, 'no edit of the card\'s words');

	$card = array('table_id' => 42, 'state' => 'live', 'name' => 'Leads', 'url' => '/w?id=42', 'columns' => array(array('id' => 10, 'name' => 'Name', 'type' => 'text')),
		'more_columns' => 0, 'rows' => array(), 'row_count' => 0, 'changed_by' => array('id' => 7, 'name' => 'Ayşe'), 'changed_at' => 1767225600, 'can_write' => true, 'can_restore' => false);
	$api = ws_api_message_table_card(array('id' => 900, 'deleted_at' => 0), array(900 => $card));

	pg_assert_same('Leads', $api['name']);
	pg_assert_same(7, $api['changed_by']['user_id']);
	pg_assert_same(api_time(1767225600), $api['changed_at']);
	pg_assert_true($api['can_write']);
	pg_assert_same(array_keys(ws_api_message_table_card_schema()), array_keys($api), 'the schema names every field');
	pg_assert_same(null, ws_api_message_table_card(array('id' => 900, 'deleted_at' => 1767225600), array(900 => $card)), 'a deleted message');
	pg_assert_same(null, ws_api_message_table_card(array('id' => 901, 'deleted_at' => 0), array(900 => $card)), 'no card');
	pg_assert_same('WorkspaceMessageTableCard?', ws_api_message_schema()['table_card']);
}

// The two actions: listed for the panel, refused in a direct message.
function test_ws_table_card_actions_listed()
{
	$classes = ws_direct_action_classes();

	pg_assert_same('item', $classes['ws_wtable_channel_new'] ?? '');
	pg_assert_same('item', $classes['ws_wtable_card_post'] ?? '');
	pg_assert_contains("case 'ws_wtable_channel_new':", pg_test_function_source('ws_handle_action'));
	pg_assert_contains("case 'ws_wtable_card_post':", pg_test_function_source('ws_handle_action'));
}

// A card counts only in a live message of the table's home channel: after
// the table moved to another channel, the old channel's card does not keep
// "Show in the channel" from posting one in the new home.
function test_ws_table_card_counts_in_its_home_only()
{
	$table = array('id' => 42, 'channel_id' => 5, 'card_message_id' => 900);

	pg_assert_true(ws_wtable_card_in_home($table, array('id' => 900, 'channel_id' => 5, 'deleted_at' => 0)), 'the card in its channel');
	pg_assert_false(ws_wtable_card_in_home($table, array('id' => 900, 'channel_id' => 3, 'deleted_at' => 0)), 'a card left in the channel it was moved from');
	pg_assert_false(ws_wtable_card_in_home($table, array('id' => 900, 'channel_id' => 5, 'deleted_at' => 1767225600)), 'a deleted message');
	pg_assert_false(ws_wtable_card_in_home($table, null), 'a message that is gone');
	pg_assert_false(ws_wtable_card_in_home(array('card_message_id' => 0, 'channel_id' => 5), array('id' => 0, 'channel_id' => 5, 'deleted_at' => 0)), 'no card');
	pg_assert_contains('ws_wtable_card_in_home(', ws_table_card_test_code('ws_wtable_card_live'));
}

// The cards of a page are found through the column too: a card message
// whose words were edited (the edit writes its ws_refs lines again) keeps
// its card; a card of a table deleted for good is found through ws_refs.
function test_ws_table_card_links()
{
	$refs = array(
		array('source_id' => '900', 'ref_id' => '42'),
		array('source_id' => '700', 'ref_id' => '17'),
	);
	$carried = array(
		array('id' => '42', 'card_message_id' => '900'),
		array('id' => '55', 'card_message_id' => '950'),
	);

	pg_assert_same(array(900 => 42, 950 => 55, 700 => 17), ws_wtable_card_links($refs, $carried), 'the column first, then the gone tables\' lines');
	pg_assert_same(array(950 => 55), ws_wtable_card_links(array(), array(array('id' => 55, 'card_message_id' => 950))), 'an edited card message');
	pg_assert_same(array(), ws_wtable_card_links(array(), array()));

	$code = ws_table_card_test_code('ws_wtable_cards_map');
	pg_assert_contains('ws_wtable_card_links(', $code);
	pg_assert_contains('card_message_id IN (', $code, 'the column is read for the page');
}

// A row added, deleted or brought back from the bin changes the card's rows
// and count: its message is touched as for a changed row.
function test_ws_table_card_follows_row_count()
{
	foreach (array('ws_wtable_row_create_store', 'ws_wtable_row_delete_store', 'ws_wtable_row_restore_write') as $function) {
		pg_assert_contains('ws_wtable_card_touch(', ws_table_card_test_code($function), $function);
	}
}

// Two people pressing "Show in the channel" at once both passed the check
// before either card was written, and the table got two cards. The check
// and the write now run under a lock of the table, reading it again inside.
function test_ws_table_card_post_one_at_a_time()
{
	$code = ws_table_card_test_code('ws_wtable_card_post');

	pg_assert_contains('GET_LOCK(', $code, 'the check and the write run under a lock');
	pg_assert_contains('RELEASE_LOCK(', $code, 'the lock is let go');
	pg_assert_contains('ws_wtable((int) $table[\'id\'])', $code, 'the table is read again under the lock');
	pg_assert_true(strpos($code, 'GET_LOCK(') < strpos($code, 'ws_wtable_card_post_check('), 'the lock comes before the check');
}

// An edit of a card message's words wrote its ws_refs lines again from the
// new words alone and lost the wtable_card line: once the table was deleted
// for good the message no longer said "This table was deleted.".
function test_ws_table_card_edit_keeps_its_line()
{
	pg_assert_same(
		array(array('type' => 'wtable_card', 'id' => 42)),
		ws_wtable_card_ref_tokens(array(array('ref_id' => '42'), array('ref_id' => '0'))),
		'the message\'s card line as a token, an empty id left out'
	);
	pg_assert_same(array(), ws_wtable_card_ref_tokens(array()));

	$code = ws_table_card_test_code('ws_message_edit');
	pg_assert_contains('ws_wtable_card_edit_tokens(', $code, 'the edit keeps the card\'s line');
}

// A table moved to another channel, or out to its owner's own tables, left
// its card drawn as before in an open conversation of the channel it left:
// rows stayed on the screen of a member the table no longer reached.
function test_ws_table_card_follows_a_move()
{
	pg_assert_contains('ws_wtable_card_touch(', ws_table_card_test_code('ws_wtable_home_set'));
}

// A formula cell that failed showed empty on the card; the grid writes its
// error as #CODE.
function test_ws_table_card_formula_error()
{
	$facts = ws_table_card_test_facts('view');
	$facts['columns']['13'] = array('id' => 13, 'name' => 'Value', 'type' => 'formula', 'options' => array());
	$facts['rows'][0]['cells']['13'] = null;
	$facts['rows'][0]['formula_errors'] = array('13' => 'div0');
	$facts['rows'][1]['cells']['13'] = 3;

	$card = ws_wtable_card_build($facts);

	pg_assert_same('#DIV0', $card['rows'][0]['cells'][3]['text'], 'the error as the grid writes it');
	pg_assert_true(strpos($card['rows'][1]['cells'][3]['text'], '#') === false, 'a cell without an error shows its figure');
}
