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

	pg_assert_true(ws_change_sees(array('id' => 5, 'role' => 3, 'contacts' => 1), 'contact', 'contacts', $row));
	pg_assert_false(ws_change_sees(array('id' => 5, 'role' => 3), 'contact', 'contacts', $row));
	pg_assert_true(ws_change_sees(array('id' => 5, 'role' => 3), 'task', '', $row));
	pg_assert_true(ws_change_sees(array('id' => 5, 'role' => 3), 'booking', '', array('record_id' => 0) + $row), 'the one who asked for a new booking');

	$sees = pg_test_function_source('ws_change_sees');
	pg_assert_contains("ws_change_allowed(\$viewer, 'booking', (int) \$row['record_id'])", $sees, 'a booking that is there: whoever reaches it');
	pg_assert_contains('ws_ai_agenda_booking_scope($viewer) === null', $sees, 'a new one: whoever reaches them all');

	$map = pg_test_function_source('ws_changes_map');
	pg_assert_contains('$sees = ws_change_sees($viewer, $type, $right, $row);', $map);
	pg_assert_contains('if (!$sees && (ws_change_decision_private($type) || ', $map, 'nor is the customer\'s name the card\'s title');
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

	pg_assert_true(ws_change_decision_named($viewer, 'tax_zone', array(), $channel));

	foreach (array('note', 'note_keep', 'note_group', 'table_row', 'flow_state', 'message_file', 'own_plan') as $type) {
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

	pg_assert_same('', ws_change_reader_name(array('id' => 5), 'no_such_kind', 4), 'a kind it does not know is not named');
	pg_assert_contains('ws_change_reader_name($viewer, $type, (int) $row[\'record_id\'])', pg_test_function_source('ws_changes_map'));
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
	pg_assert_contains("ws_change_decision_named(\$viewer, \$type, \$laid['record'], \$channel)", $undo);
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
	pg_assert_same(ws_bulk_summary($product, 12, true), ws_bulk_summary($product, 12), 'a named kind keeps its values');
	pg_assert_contains('“Cable”', ws_bulk_summary($product, 12));
}

// The card asks for the values and gives them to the readers of the values;
// the decision asks for none.
function test_workspace_change_names_bulk_card_and_decision()
{
	$row = array('fields' => json_encode(array('type' => 'contact', 'action' => 'update', 'operation' => 'set', 'field' => 'company', 'fields' => array('company'), 'value' => 'Acme', 'scope' => 'search', 'search' => 'Ada')), 'snapshot' => json_encode(array('matched' => 3)));

	pg_assert_contains('“Acme”', ws_bulk_present($row)['summary']);
	pg_assert_contains("'record_label' => \$sees ? \$bulk['summary'] : ''", pg_test_function_source('ws_changes_map'));
	pg_assert_contains("(int) \$state['total']),", pg_test_function_source('ws_bulk_finish'));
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
	$changed = lang(array('string' => '{var:1}: changed', 'vars' => lang('E-mail')));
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
	pg_assert_same(array(), ws_change_decision_unsaid('product'));

	foreach (array('ws_change_apply', 'ws_scheduled_change') as $door) {
		pg_assert_contains('ws_ai_pk_own_talk($channel, (int) $viewer[\'id\'])', pg_test_function_source($door), $door . ' gives the values to the person\'s own talk alone');
	}

	foreach (array('channel_export.php', 'notify.php', 'palette.php', 'search_words.php', 'search_ai.php') as $file) {
		pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), 'ws_ai_changes') !== false, $file . ' reads the message, not the change');
	}
}
