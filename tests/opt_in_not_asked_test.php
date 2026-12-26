<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_consent_contact_opt_in() in includes/fn/privacy.php: the
 * contacts.opt_in a sign-up or a checkout writes. Where the e-mail box was
 * asked the answer is written; where it was not, an existing contact keeps
 * its own value and a contact made there starts at 0. The second part checks
 * that the member sign-ups, the provider sign-up and the checkout handlers
 * take the value from it. The last part checks what the legacy entrance
 * screens and a designed custom form post for a box they do not draw.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The box was asked: the answer is written, to a new contact and to an
// existing one alike.
function test_opt_in_not_asked_asked_writes_the_answer()
{
	pg_assert_same('1', pg_consent_contact_opt_in(true, false, '1'), 'existing, ticked');
	pg_assert_same('0', pg_consent_contact_opt_in(true, false, '0'), 'existing, unticked');
	pg_assert_same('1', pg_consent_contact_opt_in(true, true, 1), 'new, ticked');
	pg_assert_same('0', pg_consent_contact_opt_in(true, true, 0), 'new, unticked');
}

// The box was not asked: an existing contact is not written.
function test_opt_in_not_asked_existing_contact_is_left_alone()
{
	pg_assert_same(null, pg_consent_contact_opt_in(false, false, '0'), 'posted 0');
	pg_assert_same(null, pg_consent_contact_opt_in(false, false, '1'), 'posted 1');
	pg_assert_same(null, pg_consent_contact_opt_in(false, false, 1), 'legacy screen, contact already subscribed');
}

// The box was not asked: a contact made there starts at 0, whatever came in
// the post.
function test_opt_in_not_asked_new_contact_starts_at_zero()
{
	pg_assert_same('0', pg_consent_contact_opt_in(false, true, '0'), 'posted 0');
	pg_assert_same('0', pg_consent_contact_opt_in(false, true, '1'), 'posted 1');
	pg_assert_same('0', pg_consent_contact_opt_in(false, true, 1), 'legacy default 1');
}

// Only a 1 is a yes: anything else the box gives is written as 0.
function test_opt_in_not_asked_only_one_is_yes()
{
	pg_assert_same('0', pg_consent_contact_opt_in(true, false, ''), 'empty');
	pg_assert_same('0', pg_consent_contact_opt_in(true, false, null), 'null');
	pg_assert_same('0', pg_consent_contact_opt_in(true, false, array('1')), 'list');
	pg_assert_same('1', pg_consent_contact_opt_in(true, false, true), 'true');
}

// The source of a function in a file, from its declaration to the next one.
function opt_in_not_asked_test_function_source($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 10);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

// The member sign-ups take the value from pg_consent_contact_opt_in() with
// the screen's opt_in_asked, and write contacts.opt_in only through it.
function test_opt_in_not_asked_member_sign_ups_use_the_rule()
{
	foreach (array('pg_member_register', 'pg_member_activate_write') as $name) {
		$body = opt_in_not_asked_test_function_source('includes/fn/auth.php', $name);

		pg_assert_true($body !== '', $name . ': found');
		pg_assert_same(1, preg_match("/(?:pg_contact_opt_in_(?:sql|columns)|\\\$opt_in_written = pg_email_unproven_opt_in)\\(\\s*!empty\\(\\\$opts\\['opt_in_asked'\\]\\)/", $body), $name . ': uses the rule with opt_in_asked');
		pg_assert_same(0, preg_match("/opt_in\\s*=\\s*'\"\\s*\\.\\s*e\\(\\\$opt_in\\)/", $body), $name . ': no write of the posted value');
		pg_assert_same(0, preg_match("/'opt_in'\\s*=>\\s*\\\$opt_in\\b/", $body), $name . ': the new row does not take the posted value');
	}
}

// The provider sign-up opens a new contact with the rule's value for a box
// it never shows.
function test_opt_in_not_asked_provider_sign_up_uses_the_rule()
{
	$body = opt_in_not_asked_test_function_source('includes/fn/signin.php', 'pg_signin_create_member');

	pg_assert_true($body !== '', 'found');
	pg_assert_contains('pg_contact_opt_in_sql(false, true,', $body, 'new contact, box not asked');
	pg_assert_same(0, preg_match("/UPDATE\\s+contacts\\b[^;]*opt_in/s", $body), 'no other contact written');
}

// The checkout handlers write the contact's opt_in from the rule, asked only
// when the screen posted opt_in_displayed 'true'.
function test_opt_in_not_asked_checkouts_use_the_rule()
{
	foreach (array('billing_information.php', 'express_order.php', 'submit_order.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(1, preg_match("/pg_consent_contact_opt_in\\(\\s*\\(\\\$liveform->get_field_value\\('opt_in_displayed'\\)\\s*===\\s*'true'\\)/", $source), $file . ': uses the rule');
		pg_assert_same(0, preg_match("/\"opt_in = '\\\$opt_in', \"|^\\s*opt_in = '\\\$opt_in',\\s*\\n\\s*user = /m", $source), $file . ': the contact does not take the order\'s value');
	}
}

// What the legacy entrance forms posted decides whether they asked. Without
// the field only a ticked box is an answer: no refusal nobody gave.
function test_opt_in_not_asked_entrance_posts()
{
	$asked = function (array $post) {
		return function_exists('pg_sign_up_opt_in_asked') ? pg_sign_up_opt_in_asked($post) : 'missing';
	};

	pg_assert_same(true, $asked(array('opt_in_displayed' => 'true', 'opt_in' => '1')), 'drawn, ticked');
	pg_assert_same(true, $asked(array('opt_in_displayed' => 'true')), 'drawn, unticked');
	pg_assert_same(false, $asked(array('opt_in_displayed' => '')), 'not drawn');
	pg_assert_same(false, $asked(array('opt_in_displayed' => '', 'opt_in' => '1')), 'not drawn: a value beside it is no answer');
	pg_assert_same(false, $asked(array('opt_in_displayed' => array('true'))), 'a list');
	pg_assert_same(false, $asked(array()), 'no field, no tick');
	pg_assert_same(false, $asked(array('opt_in' => '0')), 'no field, 0');
	pg_assert_same(false, $asked(array('opt_in' => ' ')), 'no field, blank');
	pg_assert_same(false, $asked(array('opt_in' => array('1'))), 'no field, a list');
	pg_assert_same(true, $asked(array('opt_in' => '1')), 'no field, ticked');
	pg_assert_same(true, $asked(array('opt_in' => 'yes')), 'no field, ticked with a value of its own');
}

// Both entrances ask the post, and every sign-up form of theirs carries the
// field, made true to the layout after everything else changed it.
function test_opt_in_not_asked_entrances_use_the_drawn_box()
{
	foreach (array('registration', 'membership') as $kind) {
		$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $kind . '_entrance.php');
		pg_assert_same(1, preg_match("/pg_member_widget_asks_opt_in\\(\\(int\\) \\\$_POST\\['pg_widget_id'\\], '" . $kind . "'\\)\\s*: pg_sign_up_opt_in_asked\\(\\\$_POST\\);/", $handler), $kind . ': the handler');

		$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_' . $kind . '_entrance.php');
		pg_assert_same(1, preg_match('/return pg_layout_opt_in_marker\(\$output\);\s*\}\s*$/', $screen), $kind . ': the screen');

		$cards = opt_in_not_asked_test_function_source('includes/fn/auth.php', 'pg_' . $kind . '_entrance_default_cards');
		pg_assert_true($cards !== '', $kind . ': default cards found');

		foreach (array('screen' => $screen, 'default cards' => $cards) as $name => $source) {
			$forms = preg_match_all('/name="register" value="true">/', $source);
			pg_assert_true($forms > 0, $kind . ' ' . $name . ': sign-up forms found');
			pg_assert_same($forms, preg_match_all('/name="register" value="true">\s*<input type="hidden" name="opt_in_displayed" value="true">/', $source), $kind . ' ' . $name . ': every form carries the field');
		}
	}
}

// The shipped layouts of the entrances draw the box, so they still ask.
function test_opt_in_not_asked_shipped_layouts_ask()
{
	foreach (array('includes/templates/registration_entrance.php', 'includes/templates/membership_entrance.php',
		'data/backups/english_default/layouts/126.php', 'data/backups/english_default/layouts/982.php') as $file) {
		$source = (string) preg_replace('/<\?.*?\?>/s', '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
		pg_assert_same(true, function_exists('pg_layout_asks_opt_in') ? pg_layout_asks_opt_in($source) : null, $file);
	}
}

// A designed custom form names the opt_in fields it holds and does not draw.
function test_opt_in_not_asked_custom_form_names_the_undrawn_field()
{
	$field = function ($html, array $fields) {
		return function_exists('pg_form_opt_in_undrawn_field') ? pg_form_opt_in_undrawn_field($html, $fields) : null;
	};
	$opt_in = array('id' => '12', 'contact_field' => 'opt_in', 'office_use_only' => '0');
	$name = array('id' => '11', 'contact_field' => 'first_name', 'office_use_only' => '0');

	pg_assert_same('', $field('<input type="text" name="11"><input type="checkbox" name="12" value="1">', array($name, $opt_in)), 'drawn');
	pg_assert_same('', $field('<input type="checkbox" name="12[]" value="1">', array($opt_in)), 'a group');
	pg_assert_same('<input type="hidden" name="opt_in_not_drawn" value="12">', $field('<input type="text" name="11">', array($name, $opt_in)), 'not drawn');
	pg_assert_same('', $field('<input type="text" name="1">', array($name)), 'no such field');
	pg_assert_same('', $field('', array(array('office_use_only' => '1') + $opt_in)), 'staff only');
}

// Such a field is no answer; one that posted a value was there.
function test_opt_in_not_asked_custom_form_undrawn_field()
{
	$undrawn = function (array $post, array $row = array()) {
		return function_exists('pg_form_opt_in_undrawn')
			? pg_form_opt_in_undrawn($row + array('id' => '12', 'contact_field' => 'opt_in', 'office_use_only' => '0'), $post) : null;
	};

	pg_assert_same(true, $undrawn(array('opt_in_not_drawn' => '9,12')), 'named');
	pg_assert_same(false, $undrawn(array()), 'a form without the field, or an unticked box');
	pg_assert_same(false, $undrawn(array('opt_in_not_drawn' => '112')), 'another field');
	pg_assert_same(false, $undrawn(array('opt_in_not_drawn' => array('12'))), 'a list');
	pg_assert_same(false, $undrawn(array('opt_in_not_drawn' => '12', '12' => '0')), 'answered no');
	pg_assert_same(false, $undrawn(array('opt_in_not_drawn' => '12', '12' => '1')), 'answered yes');
	pg_assert_same(false, $undrawn(array('opt_in_not_drawn' => '12'), array('contact_field' => 'first_name')), 'another column');
	pg_assert_same(false, $undrawn(array('opt_in_not_drawn' => '12'), array('office_use_only' => '1')), 'staff only');

	pg_assert_contains('&& !pg_form_opt_in_undrawn($field, $_POST)) {', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/custom_form.php'), 'the handler');
	pg_assert_contains('pg_form_opt_in_undrawn_field($rendered, pg_cf_field_map($form_page_id))',
		opt_in_not_asked_test_function_source('includes/fn/widgets.php', '_render_system_widget_custom_form'), 'the widget');
}

// A classic custom form's own layout: the field the server put in names the
// questions the layout leaves out, and goes when it draws them all.
function test_opt_in_not_asked_classic_custom_form_layout()
{
	$fields = array('11' => array('id' => '11', 'contact_field' => 'first_name', 'office_use_only' => '0'), '12' => array('id' => '12', 'contact_field' => 'opt_in', 'office_use_only' => '0'));
	$form = '<form><input type="hidden" name="opt_in_not_drawn" value=""><input type="text" name="11">';

	pg_assert_same('<form><input type="hidden" name="opt_in_not_drawn" value="12"><input type="text" name="11"></form>', pg_form_opt_in_undrawn_marker($form . '</form>', $fields), 'left out');
	pg_assert_same('<form><input type="text" name="11"><input type="checkbox" name="12" value="1"></form>', pg_form_opt_in_undrawn_marker($form . '<input type="checkbox" name="12" value="1"></form>', $fields), 'drawn');
	pg_assert_same('<form><input type="text" name="11"></form>', pg_form_opt_in_undrawn_marker($form . '</form>', array('11' => $fields['11'])), 'no such field');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_custom_form_screen_content.php');
	pg_assert_contains('<input type="hidden" name="opt_in_not_drawn" value="">', $screen, 'the field is put in');
	pg_assert_contains('$output = pg_form_opt_in_undrawn_marker(pg_cf_save_button_unchecked($form->prepare($output)), $fields);', $screen, 'and made true to the layout');
}
