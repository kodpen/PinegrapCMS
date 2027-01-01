<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a proposed change's card and decision call its record and
 * who reads its values (includes/workspace/change_names.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A booking's decision names it without the customer, new or moved, and
// says the status it stands in.
function test_workspace_change_names_booking_keeps_the_customer()
{
	$types = ws_ai_agenda_kinds(true);
	$record = array('id' => 12, 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'phone' => '0555 111', 'status' => 'requested');
	$new = array();

	foreach (array('service_id' => 3, 'name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'phone' => '0555 111', 'notes' => 'Allergic to nuts', 'status' => 'confirmed') as $name => $value) {
		$new[] = array('name' => $name, 'from' => null, 'to' => $value);
	}

	$moved = array(array('name' => 'status', 'from' => 'requested', 'to' => 'cancelled'), array('name' => 'reason', 'from' => '', 'to' => 'Ada is ill'));

	foreach (array('create' => $new, 'update' => $moved) as $action => $fields) {
		$values = array_column($fields, 'to', 'name');
		$body = ws_change_decision_text($types, 'booking', $action, $fields, $values, ($action === 'create') ? null : $record, 12, array('ok' => true), '#12 · Haircut')['body'];

		foreach (array('Ada', 'ada@example.com', '0555 111', 'Allergic') as $private) {
			pg_assert_false(strpos($body, $private) !== false, $action . ': ' . $private . ' is not posted');
		}

		pg_assert_contains('“#12 · Haircut” (' . lang('Booking') . ')', $body, $action . ' names the booking');
		pg_assert_contains(lang('Status') . ': “', $body, $action . ' says its status');
	}

	pg_assert_same(lang('Confirmed'), ws_change_enum_label('booking', 'confirmed'), 'in the agenda\'s words');

	pg_assert_contains(lang('Booking') . ' #12', ws_change_decision_text($types, 'booking', 'update', $moved, array(), $record, 12, array('ok' => true))['body'], 'by its number without a label');
}

// The values are shown to whoever may see the booking; a kind with a right
// of its own asks that right alone.
function test_workspace_change_names_who_sees()
{
	$row = array('record_id' => 12, 'requested_by' => 5);

	pg_assert_true(ws_change_sees(array('id' => 5, 'role' => 3, 'ecommerce' => 1), 'product', 'ecommerce', $row));
	pg_assert_false(ws_change_sees(array('id' => 5, 'role' => 3), 'contact', 'contacts', $row));
	pg_assert_true(ws_change_sees(array('id' => 5, 'role' => 3), 'task', '', array('record_id' => 0) + $row), 'the one who asked for a new task');
	pg_assert_true(ws_change_sees(array('id' => 5, 'role' => 3), 'booking', '', array('record_id' => 0) + $row), 'the one who asked for a new booking');

	$sees = pg_test_function_source('ws_change_sees');
	pg_assert_contains("ws_change_allowed(\$viewer, 'booking', (int) \$row['record_id'])", $sees, 'a booking that is there: whoever reaches it');
	pg_assert_contains('ws_ai_agenda_booking_scope($viewer) === null', $sees, 'a new one: whoever reaches them all');

	$map = pg_test_function_source('ws_changes_map');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
	pg_assert_contains('$sees = ws_change_card_sees($viewer, $type, $right, $row);', $map);
	pg_assert_contains('ws_change_sees($viewer, $type, $right, $row)', pg_test_function_source('ws_change_card_sees'));
	pg_assert_contains("if (!\$sees) {\n            \$label = '';", $map, 'nor is the record\'s name the card\'s title');
	pg_assert_contains("\$said = !\$sees && (\$record_html === '')", $map);
}

// A card without its values says in plain words what is done to a record of
// the kind: to a member without the shop right, a product by its kind.
function test_workspace_change_names_a_kind_in_plain_words()
{
	pg_assert_false(ws_change_sees(array('id' => 5, 'role' => 3), 'product', 'ecommerce', array('record_id' => 12, 'requested_by' => 9)));

	$said = array(
		'Product was added'                    => array('create', 'applied', false),
		'Product to be added'                  => array('create', 'pending', false),
		'Product was changed'                  => array('update', 'applied', false),
		'Product to be changed'                => array('update', 'dismissed', false),
		'Product was deleted'                  => array('delete', 'undone', false),
		'Product to be deleted'                => array('delete', 'pending', false),
		'Product was moved to the Recycle Bin' => array('delete', 'applied', true),
		'Product to be moved to the Recycle Bin' => array('delete', 'pending', true),
	);

	foreach ($said as $words => $case) {
		pg_assert_same($words, ws_change_kind_said('Product', $case[0], $case[1], $case[2]));
	}
}

// A change that leaves the name as it is names the record it was made on; a
// kind without a name goes by its label, else by its number.
function test_workspace_change_names_decision_of_a_change()
{
	$types = array(
		'zone'  => array('label' => 'Tax Zone', 'tag' => '', 'names' => array('name'), 'fields' => array('name' => array('text', 100, 'Name', 'name'), 'rate' => array('text', 10, 'Tax rate', 'tax_rate'))),
		'card'  => array('label' => 'Gift Card', 'tag' => '', 'names' => array(), 'fields' => array('note' => array('text', 100, 'Note', 'note'))),
		'group' => array('label' => 'Note group', 'tag' => '', 'names' => array('name'), 'fields' => array('position' => array('int', array(1, 9), 'Place', ''))),
	);
	$record = array('id' => 4, 'name' => 'Marmara', 'tax_rate' => '18');
	$decide = function ($type, $action, $fields, $record, $label = '', $named = true) use ($types) {
		return ws_change_decision_text($types, $type, $action, $fields, array_column($fields, 'to', 'name'), $record, 4, array('ok' => true), $label, $named)['body'];
	};
	$rate = array(array('name' => 'rate', 'from' => '18', 'to' => '20'));
	$name = array(array('name' => 'name', 'from' => 'Marmara', 'to' => 'Ege'));

	pg_assert_contains('“Marmara” (Tax Zone)', $decide('zone', 'update', $rate, $record));
	pg_assert_contains('“Ege” (Tax Zone)', $decide('zone', 'update', $name, $record), 'a new name stands for the old one');
	pg_assert_contains('“Ege” (Tax Zone)', $decide('zone', 'create', $name, null));
	pg_assert_contains('“Marmara” (Tax Zone #4)', $decide('zone', 'delete', array(array('name' => 'name', 'from' => 'Marmara', 'to' => null)), $record));

	$note = array(array('name' => 'note', 'from' => '', 'to' => 'Sent'));
	pg_assert_contains('Gift Card #4', $decide('card', 'update', $note, array('id' => 4)), 'by its number');
	pg_assert_contains('“#4 · 100 TL” (Gift Card)', $decide('card', 'update', $note, array('id' => 4), '#4 · 100 TL'), 'by its label');

	pg_assert_same('Your status', ws_change_decision_name(array('label' => 'Your status', 'tag' => ''), 'own_status', '', 5), 'the person\'s own has no number');
	pg_assert_true(ws_change_decision_private('own_plan'), 'what a plan says is not in the decision');

	// What only some people may open is not named to a whole channel.
	$place = array(array('name' => 'position', 'from' => null, 'to' => 1));
	pg_assert_contains('Note group #4', $decide('group', 'update', $place, $record, '', false));
	$deleted = $decide('group', 'delete', array(), $record, '', false);
	pg_assert_contains('Note group #4', $deleted);
	pg_assert_false(strpos($deleted, 'Marmara') !== false);
	pg_assert_same(lang(array('string' => '{var:1} was deleted on Claude\'s proposal.', 'vars' => 'Note group #4')), $deleted, 'and nothing it held is announced');
	pg_assert_contains('“Marmara” (Note group)', $decide('group', 'update', $place, $record), 'in the person\'s own talk it is');

	foreach (array('““', '“”') as $empty) {
		pg_assert_false(strpos($decide('card', 'update', $note, array('id' => 4)), $empty) !== false);
	}
}

// Where a decision may name a record only some people open: the person's own
// talk, and a message's file in the channel the message stands in.
function test_workspace_change_names_open()
{
	$viewer = array('id' => 5);
	$channel = array('id' => 8, 'kind' => 'public', 'created_by' => 5);

	pg_assert_true(ws_change_decision_named($viewer, 'setting', array(), $channel), 'every visitor reads the site\'s settings');
	pg_assert_false(ws_change_decision_named($viewer, 'setting', array(), null), 'no channel');

	foreach (array('note', 'note_keep', 'note_copy', 'note_group', 'table_row', 'flow_state', 'message_file', 'own_plan', 'memory', 'channel_note') as $type) {
		pg_assert_false(ws_change_decision_named($viewer, $type, array('channel_id' => 9), $channel), $type);
	}

	pg_assert_true(ws_change_decision_named($viewer, 'message_file', array('channel_id' => 8), $channel), 'a file of this channel');
	pg_assert_contains('ws_ai_pk_own_talk($channel, (int) $viewer[\'id\'])', pg_test_function_source('ws_change_decision_named'));
}

// A channel, a file, a note or a group a change points at, by its name for a
// reader who may see it and by its number for anybody else.
function test_workspace_change_names_points()
{
	pg_assert_same('channel', ws_change_points_to('channel_file', 'channel_id'));
	pg_assert_same('file', ws_change_points_to('channel_file', 'file_id'));
	pg_assert_same('channel', ws_change_points_to('note_keep', 'share_channel_id'));
	pg_assert_same('note_group', ws_change_points_to('note_keep', 'group_id'));
	pg_assert_same('note', ws_change_points_to('note_word', 'note_id'));
	pg_assert_same('', ws_change_points_to('channel_file', 'parent_id'));
	pg_assert_same('', ws_change_points_to('contact', 'group_id'));

	$refs = array(
		'channel:8' => array('type' => 'channel', 'id' => 8, 'label' => '#sales', 'url' => '', 'meta' => '', 'status' => '', 'known' => true, 'icon' => 'bi-hash'),
		'channel:9' => array('type' => 'channel', 'id' => 9, 'label' => 'Private channel', 'url' => '', 'meta' => '', 'status' => '', 'known' => false, 'icon' => 'bi-lock'),
	);
	$known = ws_change_point_show(array('id' => 5), 'channel', 8, $refs);
	pg_assert_same('#sales', $known['to']);
	pg_assert_contains('#sales', $known['html'], 'as the tag it is');
	pg_assert_same(null, ws_change_point_show(array('id' => 5), 'channel', 9, $refs), 'out of the reader\'s reach');
	pg_assert_same(null, ws_change_point_show(array('id' => 5), 'channel', 10, $refs), 'gone');
	pg_assert_same(lang('No group'), ws_change_point_show(array('id' => 5), 'note_group', 0, array())['to'], 'taken out of its group');

	$show = pg_test_function_source('ws_change_point_show');
	pg_assert_contains("ws_note_for(\$viewer, (int) \$id, 'view')", $show);
	pg_assert_contains('ws_note_lock_name($viewer, $note)', $show, 'a locked note says no word of its text');
	pg_assert_contains('ws_note_group_reached($viewer, (int) $id)', $show);
	pg_assert_contains('ws_change_point_show(', pg_test_function_source('ws_changes_map'));
	pg_assert_contains("ws_change_points_to(", pg_test_function_source('ws_api_change_fields_present'), 'the API names it as the card does');
}

// The decision tags the channel and the file, so each reader reads the name
// or that it is not theirs to see.
function test_workspace_change_names_points_in_the_decision()
{
	$types = array('channel_file' => array('label' => 'File in a channel', 'tag' => '', 'names' => array('name'), 'fields' => array(
		'channel_id' => array('int', array(1, 9), 'Channel', ''), 'name' => array('text', 200, 'Name', ''))));
	$fields = array(array('name' => 'channel_id', 'from' => null, 'to' => 8), array('name' => 'name', 'from' => null, 'to' => 'notes.txt'));
	$body = ws_change_decision_text($types, 'channel_file', 'create', $fields, array('channel_id' => 8, 'name' => 'notes.txt'), null, 40, array('ok' => true))['body'];

	pg_assert_contains('Channel: <#channel:8>', $body);
	pg_assert_contains('“notes.txt” (File in a channel)', $body);
}

// The record an update is made on, by its name for a reader who may open it.
function test_workspace_change_names_the_card_of_an_update()
{
	$source = pg_test_function_source('ws_change_reader_record');

	foreach (array("ws_note_for(\$viewer, \$id, 'view')", 'ws_note_group_reached($viewer, $id)', 'ws_can_read_channel($viewer, $channel)', "ws_flow_for(\$viewer, \$id, 'view')",
		'ws_wtable_access($viewer, ', 'ws_can_edit_event($viewer, $record)', 'ws_personal_plan((int) ($viewer[\'id\'] ?? 0), $id)', 'ws_change_allowed($viewer, $type, $id)') as $gate) {
		pg_assert_contains($gate, $source, $gate);
	}

	pg_assert_contains("ws_change_allowed(\$viewer, 'booking', \$id) ? ws_ai_agenda_booking_label(\$id) : ''", pg_test_function_source('ws_change_reader_name'), 'a booking by its service and time');
	pg_assert_same('', ws_change_reader_name(array('id' => 5), 'no_such_kind', 4), 'a kind it does not know is not named');
	pg_assert_contains('ws_change_reader_name($viewer, $type, (int) $row[\'record_id\'])', pg_test_function_source('ws_changes_map'));
}

// A comment and a logged address have no tag: without their words the card
// that answers, hides or redirects one says nothing of which it is.
function test_workspace_change_names_the_card_of_a_comment()
{
	$code = 'function ws_change_allowed($viewer, $type, $id) { return ($viewer["id"] === 1) && ($id === 62); }
		function ws_assist_up_record_label($type, $id) { return $type . " words"; }
		function ws_change_reader_record($viewer, $type, $id) { return null; }
		' . pg_test_function_source('ws_change_reader_name') . '
		echo json_encode(array(ws_change_reader_name(array("id" => 1), "comment", 62), ws_change_reader_name(array("id" => 1), "redirect", 62), ws_change_reader_name(array("id" => 2), "comment", 62), ws_change_reader_name(array("id" => 1), "comment", 63)));';
	$got = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1'), true);

	pg_assert_same(array('comment words', 'redirect words', '', ''), $got, 'to who may open it, and nothing of one that is gone');
}

// A current account's decision is its tag alone: its tax number, phone and
// credit limit are not the whole channel's to read.
function test_workspace_change_names_account_keeps_its_values()
{
	$types = array('erp_account' => array('label' => 'ERP account', 'tag' => 'erp_account', 'names' => array('title'),
		'fields' => array('title' => array('text', 255, 'Title', 'title'), 'phone' => array('text', 50, 'Phone', 'phone'))));
	$text = ws_change_decision_text($types, 'erp_account', 'update', array(array('name' => 'phone', 'from' => '111', 'to' => '222')),
		array('phone' => '222'), array('title' => 'Acme'), 7, array('ok' => true, 'id' => 7));

	pg_assert_same(array(), $text['lines']);
	pg_assert_contains('<#erp_account:7>', $text['body']);
	pg_assert_true(ws_change_decision_private('booking'), 'a booking stays private');
}

// An undo names its record as the decision does: a tag stays a tag, a record
// only some people open goes by its kind and number, a private one taken
// away by its number.
function test_workspace_change_names_undo_as_the_decision()
{
	$note = array('label' => 'Note', 'tag' => '', 'names' => array('title'), 'fields' => array('title' => array('text', 200, 'Title', 'title'), 'body' => array('long', 9000, 'Text', 'body')));
	$row = array('label' => 'Table row', 'tag' => '', 'names' => array('name'), 'fields' => array());
	$product = array('label' => 'Product', 'tag' => 'product', 'names' => array('name'), 'fields' => array());
	$contact = array('label' => 'Contact', 'tag' => 'contact', 'names' => array('first_name', 'last_name'), 'fields' => array());
	$held = array('id' => 4, 'title' => 'Budget', 'body' => 'x');

	pg_assert_same('Note #4', ws_change_undo_name($note, 'note', 'update', array('body' => 'y'), $held, 4, '', false));
	pg_assert_same('Note #4', ws_change_undo_name($note, 'note', 'update', array('title' => 'Plan'), $held, 4, '', false), 'nor by the name put back');
	pg_assert_same('Note #4', ws_change_undo_name($note, 'note', 'delete', array(), $held, 4, '', false));
	pg_assert_same('Table row #9', ws_change_undo_name($row, 'table_row', 'update', array(), array('id' => 9, 'name' => 'Ada'), 9, '', false));

	pg_assert_same('“Budget” (Note)', ws_change_undo_name($note, 'note', 'update', array('body' => 'y'), $held, 4, '', true));
	pg_assert_same('“Plan” (Note)', ws_change_undo_name($note, 'note', 'update', array('title' => 'Plan'), $held, 4, '', true), 'by the name it has again');
	pg_assert_same('“Budget” (Note #4)', ws_change_undo_name($note, 'note', 'delete', array(), $held, 4, '', true));

	pg_assert_same('<#product:7>', ws_change_undo_name($product, 'product', 'update', array(), array('name' => 'Cable'), 7, '', true));
	pg_assert_same('“Cable” (Product #7)', ws_change_undo_name($product, 'product', 'delete', array(), array('name' => 'Cable'), 7, '', true), 'its tag is gone with it');
	pg_assert_same('<#contact:3>', ws_change_undo_name($contact, 'contact', 'update', array('first_name' => 'Ada', '__opt_in' => array()), array('first_name' => 'Ada'), 3, '', true));
	pg_assert_same('Contact #3', ws_change_undo_name($contact, 'contact', 'delete', array(), array('first_name' => 'Ada', 'last_name' => 'Lovelace'), 3, '', true));

	$undo = pg_test_function_source('ws_agent_change_undo');
	pg_assert_contains("ws_change_decision_named(\$viewer, \$type, \$laid['record'], \$channel, array(", $undo);
	pg_assert_same('Comment #6', ws_change_undo_name(array('label' => 'Comment', 'tag' => '', 'names' => array('message'), 'fields' => array()), 'comment', 'update', array(), array('message' => 'Hello'), 6, 'Hello', false), 'nor by its words');
	pg_assert_contains('ws_change_undo_name(', $undo);
	pg_assert_false(strpos($undo, 'ws_change_record_name(') !== false, 'never past the rule');
}

// A decision that names its record by kind and number only lists which fields
// changed and no value, before or after; a name the change gives is a value
// too. A new or a deleted record of that sort gives nothing of its content.
function test_workspace_change_names_unnamed_lists_fields_only()
{
	$types = array('note' => array('label' => 'Note', 'tag' => '', 'names' => array('title'), 'fields' => array(
		'title' => array('text', 200, 'Title', 'title'), 'body' => array('long', 9000, 'Text', 'body'), 'channel_id' => array('int', array(1, 9), 'Channel', ''))));
	$fields = array(array('name' => 'title', 'from' => 'Budget', 'to' => 'Plan'), array('name' => 'body', 'from' => 'old words', 'to' => 'new words'));
	$decide = function ($type, $action, $fields, $record, $named) use ($types) {
		return ws_change_decision_text($types, $type, $action, $fields, array_column($fields, 'to', 'name'), $record, 4, array('ok' => true), 'Budget', $named);
	};
	$held = array('id' => 4, 'title' => 'Budget', 'body' => 'old words');

	$update = $decide('note', 'update', $fields, $held, false);
	pg_assert_same(array('Title', 'Text'), $update['lines']);
	pg_assert_same(lang(array('string' => '{var:1} was changed on Claude\'s proposal. {var:2}', 'vars' => array('Note #4', 'Title · Text'))), $update['body']);

	$create = $decide('note', 'create', $fields, null, false);
	pg_assert_same(array(), $create['lines']);
	pg_assert_same(trim(lang(array('string' => '{var:1} was added on Claude\'s proposal. {var:2}', 'vars' => array('Note #4', '')))), $create['body']);

	$delete = $decide('note', 'delete', $fields, $held, false);
	pg_assert_same(array(), $delete['lines']);
	pg_assert_same(lang(array('string' => '{var:1} was deleted on Claude\'s proposal.', 'vars' => 'Note #4')), $delete['body']);

	pg_assert_contains('Title: “Budget” → “Plan”', $decide('note', 'update', $fields, $held, true)['body'], 'a named one keeps its values');
	pg_assert_contains('ws_change_decision_changed(', pg_test_function_source('ws_scheduled_change_said'), 'a scheduled action lists them by the same function');
}

// A bulk change of a private kind, or of one whose record is not named, says
// the fields, the count and the kind; its values and search words are given
// where they are asked for, on the card.
function test_workspace_change_names_bulk_summary()
{
	$spec = array('type' => 'contact', 'action' => 'update', 'operation' => 'set', 'field' => 'company', 'fields' => array('company'), 'value' => 'Acme', 'scope' => 'search', 'search' => 'Ada', 'only_empty' => '');
	$types = ws_change_types();
	$company = ws_change_field($types['contact'], 'company')[2];
	$said = function ($what, $label) {
		return lang(array('string' => '{var:1}: changed on {var:2} records ({var:3})', 'vars' => array($what, 12, $label)));
	};

	pg_assert_same($said($company, $types['contact']['label']), ws_bulk_summary($spec, 12));

	$full = ws_bulk_summary($spec, 12, true);
	pg_assert_contains('“Acme”', $full);
	pg_assert_contains('“Ada”', $full);

	$write = array('operation' => 'generate', 'instruction' => 'Write to Ada', 'scope' => 'all') + $spec;
	pg_assert_same($said($company, $types['contact']['label']), ws_bulk_summary($write, 12));
	pg_assert_contains('Write to Ada', ws_bulk_summary($write, 12, true));

	$delete = array('action' => 'delete', 'operation' => '', 'field' => '', 'fields' => array()) + $spec;
	pg_assert_same(lang(array('string' => 'Delete {var:1} records ({var:2})', 'vars' => array(12, $types['contact']['label']))), ws_bulk_summary($delete, 12));

	if (isset($types['erp_account'])) {
		$limit = array('type' => 'erp_account', 'operation' => 'percent', 'field' => 'risk_limit', 'fields' => array('risk_limit'), 'value' => 15.0) + $spec;
		pg_assert_false(strpos(ws_bulk_summary($limit, 12), '15') !== false);
	}

	// The kind is there only with the mail tables.
	$mail = array('type' => 'mail_state', 'field' => 'status', 'fields' => array('status'), 'value' => 'closed', 'scope' => 'ids') + $spec;
	$kind = $types['mail_state'] ?? array('label' => 'mail_state', 'fields' => array());
	$status = ws_change_field($kind, 'status');
	pg_assert_same($said($status ? $status[2] : 'status', $kind['label']), ws_bulk_summary($mail, 12));
	pg_assert_same(ws_ai_mk_summary($mail, 12), ws_bulk_summary($mail, 12, true));

	$product = array('type' => 'product', 'field' => 'name', 'fields' => array('name'), 'value' => 'Cable') + $spec;
	pg_assert_same(ws_bulk_summary($product, 12, true), ws_bulk_summary($product, 12, false, true), 'where the decision names the records');
	pg_assert_contains('“Cable”', ws_bulk_summary($product, 12, false, true));
	pg_assert_same($said(ws_change_field($types['product'], 'name')[2], $types['product']['label']), ws_bulk_summary($product, 12), 'and elsewhere the field alone');
	pg_assert_same($said($company, $types['contact']['label']), ws_bulk_summary($spec, 12, false, true), 'a private kind never');

	// Tasks and plan items, whose card is a card of work.
	$task = array('type' => 'task', 'action' => 'update', 'rows' => array(array('id' => 4, 'fields' => array(array('name' => 'due_date', 'from' => '', 'to' => '2031-05-06'))), array('id' => 5, 'fields' => array(array('name' => 'due_date', 'from' => '', 'to' => '2031-05-06')))));
	$due = ws_change_field($types['task'], 'due_date')[2];
	pg_assert_contains($due . ': ', ws_bulk_summary($task, 2, false, true));
	pg_assert_contains($due, ws_bulk_summary($task, 2));
	pg_assert_false(strpos(ws_bulk_summary($task, 2), $due . ': ') !== false, 'the field alone');
	pg_assert_same(array(4, 5), ws_bulk_record_ids($task, array()));
	pg_assert_same(array(7, 8), ws_bulk_record_ids($product, array('ids' => array('7', 8, 8))));
	pg_assert_same(array(), ws_bulk_record_ids(array('type' => 'task', 'action' => 'create', 'rows' => array(array('id' => 0))), array()));
}

// The card asks for the values and gives them to the readers of the values;
// the decision asks for none.
function test_workspace_change_names_bulk_card_and_decision()
{
	$row = array('fields' => json_encode(array('type' => 'contact', 'action' => 'update', 'operation' => 'set', 'field' => 'company', 'fields' => array('company'), 'value' => 'Acme', 'scope' => 'search', 'search' => 'Ada')), 'snapshot' => json_encode(array('matched' => 3)));

	pg_assert_contains('“Acme”', ws_bulk_present($row)['summary']);
	pg_assert_contains("'record_label' => \$sees ? \$bulk['summary'] : ''", pg_test_function_source('ws_changes_map'));
	pg_assert_contains("(int) \$state['total'], false, \$named),", pg_test_function_source('ws_bulk_finish'));
}

// A user's change as a channel reads it: the address by its label alone, old
// and new, the role named; in the person's own talk both with their values.
function test_workspace_change_names_decision_names_no_address()
{
	$types = ws_change_types();
	$fields = array(
		array('name' => 'role', 'from' => 3, 'to' => 2),
		array('name' => 'email', 'from' => 'ayse.old@example.com', 'to' => 'ayse.new@example.org'),
	);
	$record = array('id' => 9, 'user_username' => 'ayse', 'user_email' => 'ayse.old@example.com', 'user_role' => 3);
	$values = array_column($fields, 'to', 'name');
	$changed = lang(array('string' => '{var:1}: changed', 'vars' => lang('User Email')));
	$said = array(
		'a proposal'                     => ws_change_decision_text($types, 'user', 'update', $fields, $values, $record, 9, array('ok' => true))['body'],
		'a scheduled action\'s decision' => ws_scheduled_change_said($types, 'user', 'update', $fields, $values, $record, 9, array('ok' => true), 'Nightly', '', true)['body'],
		'a scheduled action\'s run line' => ws_scheduled_change_said($types, 'user', 'update', $fields, $values, $record, 9, array('ok' => true), 'Nightly', '', true)['text'],
	);

	foreach ($said as $where => $text) {
		pg_assert_contains($changed, $text, $where . ' says the address was changed');
		pg_assert_contains(ws_change_show('user', 'role', 2, 120), $text, $where . ' names the role');
		pg_assert_false(strpos($text, 'example.') !== false, $where . ' holds no address, old or new');
		pg_assert_false(strpos($text, '@') !== false, $where . ' holds no part of one');
	}

	// The webhook, the lists, search, the export and an assistant read the
	// message's body; no one of them reads the change's fields beside it.
	$plain = ws_plain_text(array(), $said['a proposal'], null, false, true);
	pg_assert_contains($changed, $plain);
	pg_assert_false(strpos($plain, '@') !== false, 'the text a webhook is sent');

	$alone = array(array('name' => 'email', 'from' => '', 'to' => 'ayse.new@example.org'));
	$first = ws_change_decision_text($types, 'user', 'update', $alone, array_column($alone, 'to', 'name'), array('id' => 9), 9, array('ok' => true));
	pg_assert_same(array($changed), $first['lines'], 'a first address is one line as well');

	$own = array(
		ws_change_decision_text($types, 'user', 'update', $fields, $values, $record, 9, array('ok' => true), '', true, true)['body'],
		ws_scheduled_change_said($types, 'user', 'update', $fields, $values, $record, 9, array('ok' => true), 'Nightly', '', true, true)['body'],
	);

	foreach ($own as $body) {
		pg_assert_contains('“ayse.old@example.com” → “ayse.new@example.org”', $body, 'the person\'s own talk keeps the values');
	}
}

// Every field of a user a change may write is either said or on the list of
// those named without a value: a new one is decided here.
function test_workspace_change_names_every_user_field_is_decided()
{
	pg_assert_same(array('role', 'email'), array_keys(ws_change_types()['user']['fields']));
	pg_assert_same(array('email'), ws_change_decision_unsaid('user'));
	pg_assert_same(array(), ws_change_decision_unsaid('stock'));
	pg_assert_same(array('calendar_ids'), ws_change_decision_unsaid('calendar_event'));

	foreach (array('ws_change_apply', 'ws_scheduled_change') as $door) {
		pg_assert_contains('ws_ai_pk_own_talk($channel, (int) $viewer[\'id\'])', pg_test_function_source($door), $door . ' gives the values to the person\'s own talk alone');
	}

	foreach (array('channel_export.php', 'notify.php', 'palette.php', 'search_words.php', 'search_ai.php') as $file) {
		pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), 'ws_ai_changes') !== false, $file . ' reads the message, not the change');
	}
}

// A submitted form as ws_change_record() reads it: its answers by field name
// and what each field is.
function _workspace_change_names_form()
{
	$answers = array('phone' => '0532 000 11 22', 'address' => 'Old Street 1', 'colour' => 'Red', 'remark' => 'old remark', 'sign' => 'a', 'photo' => 'b', 'lost' => 'c');

	return array(
		'id'             => 12,
		'reference_code' => 'QWERTY',
		'complete'       => '0',
		'__answers'      => $answers,
		'__answer_kinds' => array(
			'phone'   => array('id' => 1, 'type' => 'text box', 'label' => 'Phone number:', 'staff' => false),
			'address' => array('id' => 2, 'type' => 'text area', 'label' => '', 'staff' => false),
			'colour'  => array('id' => 3, 'type' => 'text box', 'label' => 'Colour', 'staff' => false),
			'remark'  => array('id' => 4, 'type' => 'text box', 'label' => 'Credit risk', 'staff' => true),
			'sign'    => array('id' => 5, 'type' => 'signature', 'label' => 'Your signature', 'staff' => false),
			'photo'   => array('id' => 6, 'type' => 'file upload', 'label' => 'Your photo', 'staff' => false),
		),
	);
}

// A decision about a submitted form names the answers that changed by their
// field, counts the ones not named, and holds no answer, old or new.
function test_workspace_change_names_form_answers_by_their_field()
{
	$types = ws_change_types();
	$record = _workspace_change_names_form();
	$to = array('phone' => '0532 999 88 77', 'address' => 'New Street 2', 'remark' => 'new remark') + $record['__answers'];
	$fields = array(
		array('name' => 'complete', 'from' => false, 'to' => true),
		array('name' => 'answers', 'from' => $record['__answers'], 'to' => $to),
	);
	$values = array('complete' => true, 'answers' => $to);
	$texts = array(
		'a proposal'                     => ws_change_decision_text($types, 'form', 'update', $fields, $values, $record, 12, array('ok' => true))['body'],
		'a scheduled action\'s decision' => ws_scheduled_change_said($types, 'form', 'update', $fields, $values, $record, 12, array('ok' => true), 'Nightly', '', true)['body'],
		'a scheduled action\'s run line' => ws_scheduled_change_said($types, 'form', 'update', $fields, $values, $record, 12, array('ok' => true), 'Nightly', '', true)['text'],
	);
	$named = lang(array('string' => '{var:1}, and {var:2} more', 'vars' => array('Phone number, address', 1)));

	foreach ($texts as $where => $text) {
		pg_assert_contains(lang(array('string' => '{var:1}: changed', 'vars' => $named)), $text, $where . ' names the fields and counts the staff\'s own');
		pg_assert_contains(lang('Status') . ': “' . ws_change_show('form', 'complete', false, 120), $text, $where . ' keeps the value of Complete');
		pg_assert_false(strpos($text, 'Colour') !== false, $where . ' leaves out an answer that stayed');

		foreach (array('0532', 'Street', 'Red', 'remark', 'Credit risk') as $value) {
			pg_assert_false(strpos($text, $value) !== false, $where . ' does not hold ' . $value);
		}
	}

	// None of the changed ones is named: they are counted alone. One the
	// form has no field for any more is counted too.
	$hidden = array('sign' => 'x', 'photo' => 'y', 'lost' => 'z') + $record['__answers'];
	$line = ws_change_decision_text($types, 'form', 'update', array(array('name' => 'answers', 'from' => $record['__answers'], 'to' => $hidden)), array('answers' => $hidden), $record, 12, array('ok' => true))['lines'];
	pg_assert_same(array(lang('Answers') . ': ' . lang(array('string' => '{var:1} changed', 'vars' => 3))), $line);

	$own = ws_change_decision_text($types, 'form', 'update', $fields, $values, $record, 12, array('ok' => true), '', true, true)['body'];
	pg_assert_contains('0532 999 88 77', $own, 'the person\'s own talk keeps the answers');
}

// A new and a deleted submitted form are told by the record alone.
function test_workspace_change_names_new_and_deleted_form_by_the_record_alone()
{
	$types = ws_change_types();
	$record = _workspace_change_names_form();
	$new = array(
		array('name' => 'form_id', 'from' => null, 'to' => 7),
		array('name' => 'complete', 'from' => null, 'to' => true),
		array('name' => 'answers', 'from' => null, 'to' => array('phone' => '0532 000 11 22')),
	);
	$held = array(
		array('name' => 'complete', 'from' => true, 'to' => null),
		array('name' => 'answers', 'from' => $record['__answers'], 'to' => null),
	);

	$made = ws_change_decision_text($types, 'form', 'create', $new, array_column($new, 'to', 'name'), null, 12, array('ok' => true, 'id' => 12));
	pg_assert_same(array(), $made['lines']);
	pg_assert_contains('<#form:12>', $made['body']);

	$gone = ws_change_decision_text($types, 'form', 'delete', $held, array(), $record, 12, array('ok' => true));
	pg_assert_same(array(), $gone['lines']);
	pg_assert_same(lang(array('string' => '{var:1} was deleted on Claude\'s proposal.', 'vars' => $types['form']['label'] . ' #12')), $gone['body']);

	$nightly = ws_scheduled_change_said($types, 'form', 'delete', $held, array(), $record, 12, array('ok' => true), 'Nightly', '', true);
	pg_assert_false(strpos($nightly['body'] . $nightly['text'], 'QWERTY') !== false, 'a scheduled action says the same');
	pg_assert_same($types['form']['label'] . ' #12', ws_change_undo_name($types['form'], 'form', 'delete', array(), $record, 12, '', true), 'and so does an undo');

	$own = ws_change_decision_text($types, 'form', 'delete', $held, array(), $record, 12, array('ok' => true), '', true, true)['body'];
	pg_assert_contains('QWERTY', $own);
	pg_assert_contains('Old Street 1', $own);

	// A new record an assistant's job writes is one as well.
	pg_assert_same('', ws_change_decision_says('record_new', 'answers', 'create'));
	pg_assert_same('value', ws_change_decision_says('record_new', 'answers', 'create', true, true));
}

// A setting that holds a person's address or number says that it changed; a
// campaign's sender is on the campaign itself and stays.
function test_workspace_change_names_settings_that_hold_an_address()
{
	// The shop's kinds are not offered without the shop: read as they stand.
	$types = array('product' => array('label' => 'Product', 'tag' => 'product', 'names' => array('name'), 'fields' => array(
		'brand'                           => array('text', 100, 'Brand', 'brand'),
		'order_receipt_bcc_email_address' => array('email', 100, 'Order Receipt BCC', 'a'),
		'email_bcc'                       => array('email', 100, 'BCC', 'b'),
	)));

	foreach (array('order_receipt_bcc_email_address', 'email_bcc') as $name) {
		$fields = array(
			array('name' => $name, 'from' => 'old.box@example.com', 'to' => 'new.box@example.org'),
			array('name' => 'brand', 'from' => 'Acme', 'to' => 'Globex'),
		);
		$body = ws_change_decision_text($types, 'product', 'update', $fields, array_column($fields, 'to', 'name'), array('id' => 4, 'name' => 'Cable'), 4, array('ok' => true))['body'];

		pg_assert_contains(lang(array('string' => '{var:1}: changed', 'vars' => ws_change_field($types['product'], $name)[2])), $body);
		pg_assert_contains('“Acme” → “Globex”', $body, 'the other fields keep their values');
		pg_assert_false(strpos($body, 'example.') !== false, $name);

		$bulk = array('type' => 'product', 'action' => 'update', 'operation' => 'set', 'field' => $name, 'fields' => array($name), 'value' => 'new.box@example.org',
			'scope' => 'search', 'search' => 'Cable', 'only_empty' => '');
		pg_assert_false(strpos(ws_bulk_summary($bulk, 12, false, true), 'example.') !== false, 'a bulk change of it neither');
		pg_assert_contains('new.box@example.org', ws_bulk_summary($bulk, 12, true), 'its card keeps the value for who reads values');
	}

	pg_assert_same('label', ws_change_decision_says('form_new', 'notify_email', 'create'));
	pg_assert_same('', ws_change_decision_says('form_new', 'notify_email', 'delete'), 'a deleted one has nothing that changed');
	pg_assert_same('label', ws_change_decision_says('shipping_method', 'carrier_tax_number', 'update'));
	pg_assert_same('', ws_change_decision_says('order', 'address_id', 'ship'));

	foreach (array('from_name', 'from_email', 'reply_to', 'subject') as $name) {
		pg_assert_same('value', ws_change_decision_says('campaign', $name, 'update'), 'campaign ' . $name);
	}

	// A verified address is an address whole: its record goes by its number.
	$kind = array('verified_address' => array('label' => 'Verified Shipping Address', 'tag' => '', 'names' => array('company', 'address_1'), 'fields' => array(
		'address_1' => array('text', 100, 'Address 1', 'address_1'), 'city' => array('text', 100, 'City', 'city'))));
	$fields = array(array('name' => 'address_1', 'from' => 'Old Street 1', 'to' => 'New Street 2'));
	$address = array('id' => 5, 'company' => '', 'address_1' => 'Old Street 1', 'city' => 'Bursa');

	foreach (array('create', 'update', 'delete') as $action) {
		$body = ws_change_decision_text($kind, 'verified_address', $action, $fields, ($action === 'delete') ? array() : array('address_1' => 'New Street 2'), $address, 5, array('ok' => true))['body'];
		pg_assert_contains('Verified Shipping Address #5', $body, $action);
		pg_assert_false(strpos($body, 'Street') !== false, $action);
	}
}

// Every e-mail field a change may write is decided: one that is added later
// and named nowhere fails here.
function test_workspace_change_names_every_address_field_is_decided()
{
	$types = pg_test_ws_change_types() + ws_change_types();
	$found = 0;

	foreach ($types as $type => $kind) {
		foreach (array('fields', 'create', 'update', 'members', 'ship') as $group) {
			foreach ($kind[$group] ?? array() as $name => $field) {
				if ($field[0] !== 'email') {
					continue;
				}

				$found++;

				foreach (array('create', 'update', 'delete') as $action) {
					pg_assert_false(ws_change_decision_says($type, $name, $action) === 'value', $type . '.' . $name . ' on ' . $action);
				}
			}
		}
	}

	pg_assert_true($found > 5, 'the fields were read');
}

// What a person saves in the record drawer is told by the same rule.
function test_workspace_change_names_drawer_decision_asks_the_same_rule()
{
	foreach (array('ws_quick_edit_save', 'ws_quick_create_save', 'ws_change_decision_text', 'ws_change_decision_changed', 'ws_change_asked_said') as $writer) {
		pg_assert_contains('ws_change_decision_says(', pg_test_function_source($writer), $writer);
	}
}

// Every kind the proposals know: the catalogue as it stands here, the kinds
// classed for a leave, those written in the module's files and every writer,
// as a test run has no tables and ws_change_types() drops what a site does
// not run.
function _workspace_change_names_kinds()
{
	$kinds = array_merge(array_keys(ws_change_types()), array_keys(ws_talk_leave_kinds()));

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		$source = (string) file_get_contents($file);
		preg_match_all("/(?:'([a-z_0-9]+)'\s*=>|\\$[a-z_]+\['([a-z_0-9]+)'\]\s*=)\s*array\(\s*'label'\s*=>[^\n]*\n\s*'right'\s*=>/", $source, $found);
		preg_match_all('/^function ws_change_write_([a-z_0-9]+)\(/m', $source, $writers);
		$kinds = array_merge($kinds, array_filter($found[1]), array_filter($found[2]), $writers[1]);
	}

	return array_values(array_unique($kinds));
}

// A kind is named in every channel, in the one it is kept in or in the
// person's own talk because a list says so: a new one is decided here.
function test_workspace_change_names_every_kind_is_decided()
{
	$kinds = _workspace_change_names_kinds();
	$lists = ws_change_decision_kinds();
	$listed = array_merge(...array_values($lists));

	pg_assert_true(count($kinds) > 80, 'the kinds are read');
	pg_assert_same(array('named', 'site', 'team', 'open', 'shared', 'place', 'own'), array_keys($lists));

	foreach ($kinds as $kind) {
		pg_assert_true(in_array($kind, $listed, true), 'the kind ' . $kind . ' stands in a list of ws_change_decision_kinds()');
	}

	pg_assert_same(array(), array_values(array_diff($listed, $kinds)), 'and no list names a kind that is not there');
	pg_assert_same(count($listed), count(array_unique($listed)), 'each in one list');
}

// A kind in no list is told by its kind alone, the person's own talk apart.
function test_workspace_change_names_a_kind_in_no_list_is_not_named()
{
	$viewer = array('id' => 5);
	$channel = array('id' => 8, 'kind' => 'public', 'created_by' => 5);
	$types = array('new_kind' => array('label' => 'New kind', 'tag' => '', 'names' => array('name'), 'fields' => array('name' => array('text', 100, 'Name', 'name'))));
	$fields = array(array('name' => 'name', 'from' => 'Before', 'to' => 'After'));

	pg_assert_same('', ws_change_decision_told('new_kind'));
	pg_assert_false(ws_change_decision_named($viewer, 'new_kind', array('id' => 4, 'channel_id' => 8), $channel));
	pg_assert_true(ws_change_decision_named($viewer, 'new_kind', array('id' => 4), array('id' => 8, 'kind' => 'assistant', 'created_by' => 5)));
	pg_assert_false(ws_change_bulk_values_said('new_kind', array('name'), ws_change_decision_named($viewer, 'new_kind', null, $channel, array('ids' => array(4, 5)))));

	foreach (array('create', 'update', 'delete') as $action) {
		$body = ws_change_decision_text($types, 'new_kind', $action, $fields, array('name' => 'After'), ($action === 'create') ? null : array('id' => 4, 'name' => 'Before'), 4, array('ok' => true), '', ws_change_decision_named($viewer, 'new_kind', null, $channel))['body'];
		pg_assert_contains('New kind #4', $body, $action);
		pg_assert_false((strpos($body, 'Before') !== false) || (strpos($body, 'After') !== false), $action . ' says no value');
	}
}

// The kind as ws_change_types() holds it, without the tables.
function _workspace_change_names_mail_answer()
{
	return array('mail_reply' => array('label' => lang('E-mail answer'), 'right' => '', 'tag' => '', 'actions' => array('create'), 'names' => array(), 'fields' => array(
		'conversation_id' => array('int', array(1, 2147483647), lang('Conversation'), ''),
		'text'            => array('long', 50000, lang('Text'), ''),
		'send'            => array('bool', 0, lang('Send now'), ''),
	)));
}

// An answer to an e-mail is told where its conversation is kept; elsewhere
// that one was drafted or sent, and nothing it holds.
function test_workspace_change_names_mail_answer()
{
	$types = _workspace_change_names_mail_answer();
	$viewer = array('id' => 5);
	$here = array('id' => 9, 'kind' => 'public', 'created_by' => 1);
	$there = array('id' => 8, 'kind' => 'public', 'created_by' => 5);
	$talk = array('id' => 7, 'kind' => 'assistant', 'created_by' => 5);
	$kept = array('id' => 4711, 'channel_id' => 9);

	pg_assert_true(ws_change_decision_named($viewer, 'mail_reply', $kept, $here));
	pg_assert_false(ws_change_decision_named($viewer, 'mail_reply', $kept, $there));
	pg_assert_true(ws_change_decision_named($viewer, 'mail_reply', $kept, $talk));
	pg_assert_false(ws_change_decision_named($viewer, 'mail_reply', $kept, array('created_by' => 6) + $talk), 'another person\'s talk');
	pg_assert_false(ws_change_decision_named($viewer, 'mail_reply', null, null));

	foreach (array(false => 'An e-mail answer was drafted on Claude\'s proposal.', true => 'An e-mail answer was sent on Claude\'s proposal.') as $send => $sentence) {
		$fields = array(array('name' => 'conversation_id', 'from' => null, 'to' => 4711), array('name' => 'text', 'from' => null, 'to' => 'Your parcel left today'), array('name' => 'send', 'from' => null, 'to' => (bool) $send));
		$values = array_column($fields, 'to', 'name');
		$sentence = trim(lang(array('string' => $sentence . ' {var:1}', 'vars' => '')));

		$quiet = ws_change_decision_text($types, 'mail_reply', 'create', $fields, $values, null, 4711, array('ok' => true), '', false);
		pg_assert_same($sentence, $quiet['body']);
		pg_assert_same(array(), $quiet['lines']);

		$whole = ws_change_decision_text($types, 'mail_reply', 'create', $fields, $values, null, 4711, array('ok' => true), '', true)['body'];
		pg_assert_contains($sentence, $whole);
		pg_assert_contains('Your parcel left today', $whole, 'where it is kept');
	}

	// The other texts that are made of a change.
	pg_assert_false(ws_change_bulk_values_said('mail_reply', array('text'), ws_change_decision_named($viewer, 'mail_reply', null, $there, array('ids' => array(4711)))));
	pg_assert_same(lang('E-mail answer'), ws_change_undo_name($types['mail_reply'], 'mail_reply', 'delete', array(), $kept, 4711, '', false), 'an undo gives no number');
	pg_assert_same(lang('E-mail answer'), ws_change_decision_name($types['mail_reply'], 'mail_reply', '', 4711));
	pg_assert_same('See ' . lang('E-mail answer') . '.', ws_kind_tags_said('See <#mail_reply:4711>.', $types), 'nor does its tag');
	$asked = ws_change_asked_said($types, 'mail_reply', 'update', array('conversation_id' => 4711, 'text' => 'Your parcel left today'), $kept, 4711, '', false);
	pg_assert_false(preg_match('/4711|parcel/', $asked['name'] . $asked['text']) === 1, 'a request holds neither');
	$fields = array(array('name' => 'text', 'from' => null, 'to' => 'Your parcel left today'));
	$run = ws_scheduled_change_said($types, 'mail_reply', 'update', $fields, array('text' => 'Your parcel left today'), $kept, 4711, array('ok' => true), 'Nightly', '', false);
	pg_assert_false(preg_match('/4711|parcel/', $run['body'] . $run['text']) === 1, 'nor a scheduled change');
}

// A new answer's place is its conversation's channel, read when it is told.
function test_workspace_change_names_mail_answer_place()
{
	if (!function_exists('PgMailAnswerPlace\ws_change_decision_named')) {
		$source = 'namespace PgMailAnswerPlace; function db_value($sql) { return (strpos($sql, "id = \'4711\'") !== false) ? 9 : 0; } function ws_channel($id) { return array(\'id\' => (int) $id, \'kind\' => \'public\'); } ';

		foreach (array('ws_ai_mk_channel', 'ws_change_places', 'ws_change_readers_open', 'ws_change_decision_named', 'ws_change_decision_number_told') as $function) {
			$source .= pg_test_function_source($function) . "\n";
		}

		eval($source);
	}

	$viewer = array('id' => 5);
	$here = array('id' => 9, 'kind' => 'public', 'created_by' => 1);
	$there = array('id' => 8, 'kind' => 'public', 'created_by' => 1);

	pg_assert_true(\PgMailAnswerPlace\ws_change_decision_named($viewer, 'mail_reply', array('conversation_id' => 4711), $here));
	pg_assert_false(\PgMailAnswerPlace\ws_change_decision_named($viewer, 'mail_reply', array('conversation_id' => 4711), $there));
	pg_assert_false(\PgMailAnswerPlace\ws_change_decision_named($viewer, 'mail_reply', array('conversation_id' => 12), array('id' => 0)), 'a conversation that is gone has no place');

	// The number beside a decision, in the lists of decisions.
	pg_assert_true(\PgMailAnswerPlace\ws_change_decision_number_told('mail_reply', 4711, 9));
	pg_assert_false(\PgMailAnswerPlace\ws_change_decision_number_told('mail_reply', 4711, 8));
	pg_assert_false(\PgMailAnswerPlace\ws_change_decision_number_told('mail_state', 4711, 8));
	pg_assert_true(\PgMailAnswerPlace\ws_change_decision_number_told('product', 4711, 8));
	pg_assert_contains('ws_change_decision_number_told(', pg_test_function_source('ws_timeline_claude_changes'));
	pg_assert_contains('ws_change_decision_numbered(', pg_test_function_source('ws_api_change_record_present'));
	pg_assert_contains('ws_change_decision_numbered(', pg_test_function_source('ws_assist_record_rows'));

	// Why an answer was not written stands on its card, for every reader.
	foreach (array('ws_ai_wk_check', 'ws_change_write_mail_reply', 'ws_ai_wk_answer_refusal') as $function) {
		pg_assert_false(strpos(pg_test_function_source($function), "['detail']") !== false, $function . ' names no address');
	}
}
