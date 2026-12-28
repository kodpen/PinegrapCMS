<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answer a save of the E-mail Preferences page gives
 * (includes/fn/email_preference_lists.php): a tick on a mailing list is
 * consent to marketing e-mail, the first box cleared stops everything, and
 * what the page did not draw is no answer. The newsletter form and the
 * confirmation link take the same decision (includes/fn/form_subscription.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php';

function _eplt_box($drawn, $shown, $ticked)
{
	return array('drawn' => $drawn, 'shown' => $shown, 'ticked' => $ticked);
}

function _eplt_list($shown, $ticked)
{
	return array('shown' => $shown, 'ticked' => $ticked);
}

function test_list_tick_with_the_first_box_empty_is_consent()
{
	$answer = pg_email_preferences_answer(_eplt_box(true, false, false), array(3 => _eplt_list(false, true), 4 => _eplt_list(false, false)));

	pg_assert_same('1', $answer['opt_in']);
	pg_assert_same(array(3 => true, 4 => false), $answer['lists']);
	pg_assert_same(array(3), $answer['ticked_now'], 'what was turned on');
}

function test_first_box_cleared_stops_everything()
{
	$answer = pg_email_preferences_answer(_eplt_box(true, true, false), array(3 => _eplt_list(true, true), 4 => _eplt_list(false, true)));

	pg_assert_same('0', $answer['opt_in']);
	pg_assert_same(array(3 => false, 4 => false), $answer['lists'], 'the lists shown go with it, ticked or not');
	pg_assert_same(array(), $answer['ticked_now']);
}

function test_first_box_left_empty_stays_no()
{
	pg_assert_same('0', pg_email_preferences_answer(_eplt_box(true, false, false), array(3 => _eplt_list(false, false)))['opt_in']);

	// A page drawn before the boxes were tied shows a list ticked beside an
	// empty first box: a box that stood ticked is nobody's new answer.
	pg_assert_same('0', pg_email_preferences_answer(_eplt_box(true, false, false), array(3 => _eplt_list(true, true)))['opt_in']);
}

function test_first_box_alone_brings_back_no_list()
{
	$answer = pg_email_preferences_answer(_eplt_box(true, false, true), array(3 => _eplt_list(false, false)));

	pg_assert_same('1', $answer['opt_in']);
	pg_assert_same(array(3 => false), $answer['lists']);
}

function test_a_first_box_not_drawn_is_no_answer()
{
	pg_assert_same(null, pg_email_preferences_answer(_eplt_box(false, true, false), array(3 => _eplt_list(true, true)))['opt_in'], 'nothing posted is not a no');
	pg_assert_same(null, pg_email_preferences_answer(_eplt_box(false, true, false), array(3 => _eplt_list(true, false)))['opt_in'], 'leaving one list is not leaving all');
	pg_assert_same(array(3 => true), pg_email_preferences_answer(_eplt_box(false, true, false), array(3 => _eplt_list(true, true)))['lists']);
	pg_assert_same('1', pg_email_preferences_answer(_eplt_box(false, false, false), array(3 => _eplt_list(false, true)))['opt_in'], 'a tick is a yes there too');
}

function test_drawn_field_round_trip()
{
	$field = pg_email_preferences_drawn_field(array('opt_in' => false, 'contact_group_3' => true));

	pg_assert_same('<input type="hidden" name="preferences_drawn" value="opt_in:0,contact_group_3:1">', $field);
	pg_assert_same(array('opt_in' => false, 'contact_group_3' => true), pg_email_preferences_drawn_read('opt_in:0,contact_group_3:1'));
	pg_assert_same(array(), pg_email_preferences_drawn_read(''), 'a page that drew none of them');
	pg_assert_same(null, pg_email_preferences_drawn_read(null), 'a page drawn before the field');
	pg_assert_same(null, pg_email_preferences_drawn_read(array('opt_in:1')));
	pg_assert_same(array(), pg_email_preferences_drawn_read('user_role:1,opt_in:2,contact_group_:1,contact_group_x:1'));
}

function test_drawn_states_follow_the_layout()
{
	$html = '<form><input type="checkbox" name="contact_group_3" value="1"><!-- <input type="checkbox" name="opt_in"> --></form>';

	pg_assert_same(array('contact_group_3' => false), pg_email_preferences_drawn_in($html, false, array(3 => false, 4 => true)), 'opt_in and list 4 are not in the layout');
	pg_assert_same(
		array('opt_in' => true, 'contact_group_3' => true),
		pg_email_preferences_drawn_in("<input name='opt_in' type='checkbox'>" . $html, true, array(3 => true)));
}

// A list is drawn ticked only while its mail reaches the person.
function test_lists_are_drawn_unticked_while_all_mail_is_off()
{
	pg_assert_same(array(3 => false, 4 => false), pg_email_lists_drawn(array(3 => true, 4 => false), false));
	pg_assert_same(array(3 => true, 4 => false), pg_email_lists_drawn(array(3 => true, 4 => false), true));
}

function test_the_newsletter_form_follows_the_rule()
{
	pg_assert_true(pg_fs_sign_up_opts_in(true, true, false), 'a member signs up to a mailing list');
	pg_assert_false(pg_fs_sign_up_opts_in(false, true, false), 'the group is no mailing list');
	pg_assert_false(pg_fs_sign_up_opts_in(true, false, false), 'not the person\'s own contact');
	pg_assert_false(pg_fs_sign_up_opts_in(true, true, true), 'the form asked the question itself: that answer stands');
}

// Who is subscribed to a list takes its mail: a person with all mail off
// gets the confirmation link again.
function test_subscribed_needs_the_general_opt_in()
{
	pg_assert_true(pg_fs_subscribed(true, null, false));
	pg_assert_false(pg_fs_subscribed(true, '1', true), 'all e-mail off');
	pg_assert_false(pg_fs_subscribed(true, '0', false));
	pg_assert_false(pg_fs_subscribed(false, '1', false));
}

// A member's save that leaves the account's address alone, in whatever
// spelling of the domain the browser posts it.
function test_address_left_alone_is_kept()
{
	$idn = "ada@m\u{fc}nchen.de";

	foreach (array(
		array('ada at example', 'ada at example'),
		array('Ada <ada@example.com>', ' Ada <ada@example.com> '),
		array($idn, $idn),
		array($idn, 'ada@xn--mnchen-3ya.de'),
	) as $pair) {
		pg_assert_true(pg_email_preferences_address_kept($pair[0], $pair[1]), json_encode($pair));
	}

	pg_assert_false(pg_email_preferences_address_kept('ada at example', 'ada@example.com'), 'a new address');
	pg_assert_false(pg_email_preferences_address_kept('ada@example.com', 'Ada@example.com'), 'another letter case is written');
	pg_assert_false(pg_email_preferences_address_kept('', ''), 'no address to keep');
	pg_assert_false(pg_email_preferences_address_kept('ada@example.com', ''), 'emptied');
	pg_assert_false(pg_email_preferences_address_kept(null, null));
}

// A page left open in another tab posts the address it was drawn with: only a
// box that was typed in changes the account.
function test_address_changed_since_the_page_was_drawn_is_kept()
{
	$drawn = function ($address) {
		return pg_email_preferences_drawn_field(array('opt_in' => true), $address);
	};
	$old = $drawn('ada.old@example.com');

	pg_assert_same(1, preg_match('/value="(opt_in:1,address:[0-9a-f]{16})"/', $old, $match), $old);
	pg_assert_same(array('opt_in' => true), pg_email_preferences_drawn_read($match[1]), 'no box of its own');
	pg_assert_true(pg_email_preferences_address_kept('ada.new@example.com', 'ada.old@example.com', $match[1]), 'nobody typed the old address');
	pg_assert_false(pg_email_preferences_address_kept('ada.new@example.com', 'ada.third@example.com', $match[1]), 'typed');
	pg_assert_false(pg_email_preferences_address_kept('ada.new@example.com', 'ada.old@example.com', 'opt_in:1'), 'a page drawn before the field');
	pg_assert_false(pg_email_preferences_address_kept('ada.new@example.com', 'ada.old@example.com', array($match[1])));
	pg_assert_false(pg_email_preferences_address_kept('ada.new@example.com', '', $match[1]), 'emptied');
	pg_assert_false(pg_email_preferences_address_kept('', 'ada.old@example.com', $match[1]), 'no address to keep');

	preg_match('/value="([^"]*)"/', $drawn("ada@m\u{fc}nchen.de"), $match);
	pg_assert_true(pg_email_preferences_address_kept('ada.new@example.com', 'ada@xn--mnchen-3ya.de', $match[1]), 'as the browser spells it');
	pg_assert_false(strpos($drawn(''), 'address:'), 'an account without one');

	foreach (array('email_preferences.php' => "\$liveform->get_field_value('email_address'), \$_POST['preferences_drawn'] ?? null)",
		'get_email_preferences.php' => '$boxes), $email_address)', 'includes/fn/widgets_account.php' => 'pg_email_preferences_drawn_field($drawn, $email)') as $file => $call) {
		pg_assert_contains($call, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_address_box_lets_a_stored_value_that_is_no_address_pass()
{
	pg_assert_same('text', pg_email_preferences_box_type('ada at example'));
	pg_assert_same('email', pg_email_preferences_box_type('ada@example.com'));
	pg_assert_same('email', pg_email_preferences_box_type(''));

	foreach (array('get_email_preferences.php', 'includes/fn/widgets_account.php') as $file) {
		pg_assert_contains('pg_email_preferences_box_type(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// The checks of a new address and the writes of it stand behind the same
// question.
function test_save_checks_and_writes_a_new_address_alone()
{
	$save = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_preferences.php'));

	pg_assert_contains("if (!\$address_kept && (validate_email_address(", $save, 'is it an address');
	pg_assert_contains('if (!$address_kept && (mysqli_num_rows($result) > 0)) {', $save, 'is it taken');
	pg_assert_contains("if (!\$address_kept) { \$sql_address = pg_user_reset_link_clear_sql(", $save, 'the account');
	pg_assert_contains("(\$write_address ? 'email_address = ?,' : '')", $save, 'the contacts');
	pg_assert_true(strpos($save, '$address_kept = pg_email_preferences_address_kept(') < strpos($save, "validate_required_field('email_address'"), 'asked before the checks');
}

function test_every_door_takes_the_decision()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_contains('pg_email_preferences_answer(', $read('email_preferences.php'));
	pg_assert_contains('pg_email_preferences_answer(', $read('includes/fn/form_subscription.php'));
	pg_assert_contains('pg_fs_sign_up_opts_in(', $read('includes/fn/form_gives.php'));
	pg_assert_contains('pg_fs_opt_in_write($contact_id', substr($read('includes/fn/form_subscription.php'), strpos($read('includes/fn/form_subscription.php'), 'function pg_fs_confirm(')), 'the confirmation');

	foreach (array('get_email_preferences.php', 'includes/fn/widgets_account.php') as $file) {
		pg_assert_contains('pg_email_preferences_drawn_field(', $read($file), $file);
		pg_assert_contains('pg_email_lists_drawn(', $read($file), $file);
		pg_assert_contains('pg_email_preferences_script(', $read($file), $file);
	}
}

// A list without a text leaves no line of its own, in a tree that holds the
// token with no condition too; anything else in the row stays.
function test_list_without_a_text_leaves_no_line()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php';

	$row = array('type' => 'root', 'children' => array(array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		array('type' => 'semantic', 'props' => array('text' => 'List name', '_bindings' => array('text' => '__group_name'))),
		array('type' => 'content', 'props' => array('text' => 'List description', '_bindings' => array('text' => '__group_description'))),
		array('type' => 'content', 'props' => array('text' => ' ^^__group_description^^ ')),
		array('type' => 'content', 'props' => array('text' => 'About: ^^__group_description^^')),
	))));

	_pg_email_preferences_drop_text($row);

	pg_assert_same(array('List name', 'About: ^^__group_description^^'), array_map(function ($node) {
		return $node['props']['text'];
	}, $row['children'][0]['children']));
}

function test_list_text_is_read_and_escaped_on_both_pages()
{
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_account.php');

	pg_assert_contains("'__group_description' => h(\$text)", $widget);
	pg_assert_contains("array('group_has_description' => \$text !== '') + \$vis", $widget);

	foreach (array('email_preferences', 'email_preferences_system') as $layout) {
		pg_assert_contains("- <?=h(\$contact_group['description'])?>", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/' . $layout . '.php'), $layout);
	}
}
