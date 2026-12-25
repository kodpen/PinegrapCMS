<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a scheduled action says in its channel of a change it made
 * (ws_scheduled_change_said() in includes/workspace/scheduled.php): the
 * record is named and its values are listed by the rules of a decision
 * (ws_change_decision_text()).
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

function _workspace_scheduled_said_types()
{
	return array(
		'product'    => array('label' => 'Product', 'tag' => 'product', 'names' => array('name'), 'fields' => array('name' => array('text', 100, 'Name', 'name'), 'notes' => array('text', 100, 'Notes', 'notes'))),
		'note_group' => array('label' => 'Note group', 'tag' => '', 'names' => array('name'), 'fields' => array('name' => array('text', 100, 'Name', 'name'), 'colour' => array('text', 100, 'Colour', 'colour'))),
		'tax_zone'   => array('label' => 'Tax Zone', 'tag' => '', 'names' => array('name'), 'fields' => array('rate' => array('text', 20, 'Rate', 'rate'))),
		'contact'    => array('label' => 'Contact', 'tag' => 'contact', 'names' => array('first_name', 'last_name'), 'fields' => array('email' => array('text', 100, 'E-mail', 'email_address'))),
		'booking'    => array('label' => 'Booking', 'tag' => '', 'names' => array('name'), 'fields' => array('status' => array('text', 20, 'Status', 'status'), 'notes' => array('text', 100, 'Notes', 'notes'))),
		'campaign'   => array('label' => 'Campaign', 'tag' => '', 'names' => array('subject'), 'fields' => array('subject' => array('text', 100, 'Subject', 'subject'), 'email_address' => array('text', 100, 'One more address', ''))),
	);
}

function _workspace_scheduled_said($type, $action, $fields, $record, $named = true, $label = '')
{
	return ws_scheduled_change_said(_workspace_scheduled_said_types(), $type, $action, $fields, array_column($fields, 'to', 'name'), $record, 4, array('ok' => true), 'Nightly', $label, $named);
}

// A record with a tag is changed under its tag, a deleted one goes by its
// name and number; the plain sentence holds no tag.
function test_workspace_scheduled_change_said_named_kind()
{
	$fields = array(array('name' => 'notes', 'from' => 'old', 'to' => 'new'));
	$record = array('id' => 4, 'name' => 'Cable', 'notes' => 'old');
	$said = _workspace_scheduled_said('product', 'update', $fields, $record);

	pg_assert_contains('<#product:4>', $said['body']);
	pg_assert_contains('“Nightly”', $said['body']);
	pg_assert_contains('Notes: “old” → “new”', $said['body']);
	pg_assert_contains('Product #4', $said['text']);
	pg_assert_contains('Notes: “old” → “new”', $said['text']);
	pg_assert_false(strpos($said['text'], '<#') !== false, 'the plain sentence holds no tag');

	$gone = _workspace_scheduled_said('product', 'delete', array(), $record);

	pg_assert_contains('“Cable” (Product #4)', $gone['body'], 'its tag is gone with it');
	pg_assert_contains('“Cable” (Product #4)', $gone['text']);
}

// A kind without a tag never gets an empty one: its name, else its label,
// else its kind and number.
function test_workspace_scheduled_change_said_kind_without_a_tag()
{
	$fields = array(array('name' => 'rate', 'from' => '10', 'to' => '20'));

	foreach (array('body', 'text') as $part) {
		pg_assert_contains('“Europe” (Tax Zone)', _workspace_scheduled_said('tax_zone', 'update', $fields, array('id' => 4, 'name' => 'Europe'))[$part]);
		pg_assert_contains('“EU” (Tax Zone)', _workspace_scheduled_said('tax_zone', 'update', $fields, array('id' => 4, 'name' => ''), true, 'EU')[$part]);
		pg_assert_contains('Tax Zone #4', _workspace_scheduled_said('tax_zone', 'update', $fields, array('id' => 4, 'name' => ''))[$part]);
		pg_assert_contains('“Europe” (Tax Zone #4)', _workspace_scheduled_said('tax_zone', 'delete', array(), array('id' => 4, 'name' => 'Europe'))[$part]);
		pg_assert_false(strpos(_workspace_scheduled_said('tax_zone', 'delete', array(), array('id' => 4, 'name' => ''))[$part], '“”') !== false, 'no empty name');
	}

	pg_assert_false(strpos(_workspace_scheduled_said('tax_zone', 'update', $fields, array('id' => 4, 'name' => 'Europe'))['body'], '<#') !== false, 'no empty tag');
}

// A record a decision may not name goes by its kind and number.
function test_workspace_scheduled_change_said_unnamed_record()
{
	$record = array('id' => 4, 'name' => 'Budget', 'colour' => 'red');
	$update = _workspace_scheduled_said('note_group', 'update', array(array('name' => 'colour', 'from' => 'red', 'to' => 'blue')), $record, false);
	$delete = _workspace_scheduled_said('note_group', 'delete', array(), $record, false);

	foreach (array($update, $delete) as $said) {
		foreach (array('body', 'text') as $part) {
			pg_assert_contains('Note group #4', $said[$part]);
			pg_assert_false(strpos($said[$part], 'Budget') !== false, 'not by its name');
		}
	}
}

// Of a record that may not be named the changed fields are listed without
// their values, and a name the change gives it is one of those.
function test_workspace_scheduled_change_said_unnamed_lists_fields_only()
{
	$record = array('id' => 4, 'name' => 'Budget', 'colour' => 'red');
	$fields = array(array('name' => 'name', 'from' => 'Budget', 'to' => 'Salaries'), array('name' => 'colour', 'from' => 'red', 'to' => 'blue'));
	$said = _workspace_scheduled_said('note_group', 'update', $fields, $record, false);

	pg_assert_contains('Name · Colour', $said['body']);
	pg_assert_contains('Name, Colour', $said['text']);

	foreach (array('body', 'text') as $part) {
		pg_assert_contains('Note group #4', $said[$part]);

		foreach (array('Budget', 'Salaries', 'red', 'blue') as $value) {
			pg_assert_false(strpos($said[$part], $value) !== false, $value . ' is left out');
		}
	}

	pg_assert_contains('“Budget” → “Salaries”', _workspace_scheduled_said('note_group', 'update', $fields, $record)['body'], 'a named one keeps its values');
}

// A private kind lists its open fields alone, and without one a sentence
// that holds no values.
function test_workspace_scheduled_change_said_private_kind()
{
	$contact = array('id' => 4, 'first_name' => 'Ada', 'last_name' => 'Lovelace');
	$update = _workspace_scheduled_said('contact', 'update', array(array('name' => 'email', 'from' => 'ada@example.com', 'to' => 'al@example.com')), $contact);
	$delete = _workspace_scheduled_said('contact', 'delete', array(), $contact);

	pg_assert_contains('<#contact:4>', $update['body']);
	pg_assert_contains('Contact #4', $update['text']);
	pg_assert_contains('Contact #4', $delete['body']);
	pg_assert_contains('Contact #4', $delete['text']);
	pg_assert_same($update['body'], trim($update['body']), 'nothing left hanging where the values would be');
	pg_assert_false(strpos($update['text'], '(') !== false, 'no empty brackets');

	foreach (array($update, $delete) as $said) {
		foreach (array('Ada', 'Lovelace', 'example.com') as $private) {
			pg_assert_false(strpos(implode(' ', $said), $private) !== false, $private . ' is left out');
		}
	}

	$booking = array('id' => 4, 'name' => 'Ada', 'status' => 'requested');
	$moved = _workspace_scheduled_said('booking', 'update', array(array('name' => 'status', 'from' => 'requested', 'to' => 'confirmed'), array('name' => 'notes', 'from' => '', 'to' => 'Allergic')), $booking, true, '#4 · Haircut');

	foreach (array('body', 'text') as $part) {
		pg_assert_contains('“#4 · Haircut” (Booking)', $moved[$part]);
		pg_assert_contains('Status: “', $moved[$part], 'its open field is listed');
		pg_assert_false(strpos($moved[$part], 'Allergic') !== false, 'its other fields are not');
	}
}

// The fields a decision leaves out of a kind it lists stay out here too.
function test_workspace_scheduled_change_said_left_out_fields()
{
	$said = _workspace_scheduled_said('campaign', 'update', array(array('name' => 'subject', 'from' => 'Spring', 'to' => 'Summer'), array('name' => 'email_address', 'from' => '', 'to' => 'ada@example.com')), array('id' => 4, 'subject' => 'Spring'));

	foreach (array('body', 'text') as $part) {
		pg_assert_contains('Subject: “Spring” → “Summer”', $said[$part]);
		pg_assert_false(strpos($said[$part], 'ada@example.com') !== false);
	}
}

// A run in a channel speaks through the rule alone.
function test_workspace_scheduled_change_asks_the_rule()
{
	$source = pg_test_function_source('ws_scheduled_change');

	pg_assert_contains('ws_scheduled_change_said(', $source);
	pg_assert_contains('ws_change_decision_named($viewer, $type, $record, $channel, array(', $source);
	pg_assert_contains("\$text = \$said['text'] . (\$named ? \$beside : '');", $source, 'the run\'s sentence, which {{result}} gives, is read in the channel too');
	pg_assert_contains("\$named ? \$notice : array()", $source, 'what goes beside the change follows it');
}

// What a change box asks for is said by the rule of the decision that follows
// it: a field a decision leaves out or names without a value is named alone.
function test_workspace_scheduled_change_said_asked_as_the_decision_says()
{
	$types = _workspace_scheduled_said_types() + array('user' => array('label' => 'User', 'tag' => 'user_account', 'names' => array('user_username'), 'fields' => array(
		'role' => array('role', array('manager', 'user'), 'Role', 'user_role'), 'email' => array('email', 100, 'E-mail', 'user_email'))));

	$contact = ws_change_asked_said($types, 'contact', 'update', array('email' => 'ada@example.com'), array('id' => 4, 'first_name' => 'Ada', 'email_address' => ''), 4);
	pg_assert_same('Contact #4', $contact['name']);
	pg_assert_same(lang(array('string' => 'Change {var:1}: {var:2}', 'vars' => array('Contact #4', 'E-mail'))), $contact['text']);

	$user = ws_change_asked_said($types, 'user', 'update', array('role' => 2, 'email' => 'ada@example.com'), array('id' => 9, 'user_username' => 'ada'), 9);
	pg_assert_contains('Role → “' . ws_change_show('user', 'role', 2, 120) . '”, E-mail', $user['text']);
	pg_assert_false(strpos($user['text'] . $user['name'], '@') !== false);

	$product = ws_change_asked_said($types, 'product', 'update', array('notes' => 'new'), array('id' => 4, 'name' => 'Cable'), 4);
	pg_assert_contains('Notes → “new”', $product['text'], 'a value the decision says is said here');

	$gone = ws_change_asked_said($types, 'contact', 'delete', array(), array('id' => 4, 'first_name' => 'Ada'), 4);
	pg_assert_same(lang(array('string' => 'Delete {var:1}', 'vars' => 'Contact #4')), $gone['text']);

	// One only some people open: its number and its fields.
	$group = ws_change_asked_said($types, 'note_group', 'update', array('name' => 'Marmara'), array('id' => 4, 'name' => 'Ege'), 4, '', false);
	pg_assert_same(lang(array('string' => 'Change {var:1}: {var:2}', 'vars' => array('Note group #4', 'Name'))), $group['text']);

	// Laid beside the decision of the same change, field by field.
	foreach (array('contact' => 'email', 'user' => 'email', 'product' => 'notes', 'campaign' => 'email_address') as $type => $name) {
		$asked = ws_change_asked_said($types, $type, 'update', array($name => 'the-value'), array('id' => 4), 4)['text'];
		$said = _workspace_scheduled_said_of($types, $type, $name);
		pg_assert_same(strpos($said, 'the-value') !== false, strpos($asked, 'the-value') !== false, $type . '.' . $name);
	}
}

function _workspace_scheduled_said_of($types, $type, $name)
{
	$fields = array(array('name' => $name, 'from' => 'old', 'to' => 'the-value'));

	return ws_scheduled_change_said($types, $type, 'update', $fields, array($name => 'the-value'), array('id' => 4), 4, array('ok' => true), 'Nightly', '', true)['body'];
}

// A submission's answers in a request: the fields given another answer.
function test_workspace_scheduled_change_said_asked_answers()
{
	$types = ws_change_types();
	$record = array('id' => 12, '__answers' => array('phone' => '1', 'city' => 'Bursa'), '__answer_kinds' => array(
		'phone' => array('id' => 1, 'type' => 'text box', 'label' => 'Phone', 'staff' => false),
		'city'  => array('id' => 2, 'type' => 'text box', 'label' => 'City', 'staff' => false)));
	$asked = ws_change_asked_said($types, 'form', 'update', array('complete' => true, 'answers' => array('phone' => '0532', 'city' => 'Bursa')), $record, 12);

	pg_assert_contains(lang('Complete') . ' → “' . ws_change_show('form', 'complete', true, 120) . '”, Phone', $asked['text']);
	pg_assert_false(strpos($asked['text'], '0532') !== false);
	pg_assert_false(strpos($asked['text'], 'City') !== false);
}
