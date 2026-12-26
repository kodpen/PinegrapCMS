<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the three choices of "Opt-In Status" on Create Contact: not
 * asked yet, agreed, refused, and an address that refused before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/contact_form.php');

// The helper's answers, run once; null when PHP cannot be started again.
function create_contact_opt_in_run()
{
	static $answers = false;

	if ($answers === false) {
		$answers = null;

		if (function_exists('exec') && extension_loaded('pdo_sqlite')) {
			$lines = array();
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/create_contact_opt_in_run.php') . ' 2>&1', $lines);
			$answers = json_decode(implode("\n", $lines), true);
			pg_assert_true(is_array($answers), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));
		}
	}

	return is_array($answers) ? $answers : null;
}

// Each case: the contacts of the address in order, the new one last, the
// consent rows the save wrote, what was announced, and whether the screen
// says the address opted out earlier.
function create_contact_opt_in_seen($case, array $expected)
{
	if (($a = create_contact_opt_in_run()) === null) {
		return;
	}

	foreach ($expected as $choice => $row) {
		pg_assert_same(array('contacts' => $row[0], 'log' => $row[1], 'steps' => $row[2], 'told' => $row[3]), $a[$case][$choice], $case . ', ' . $choice);
	}
}

function test_create_contact_opt_in_not_asked_is_no_answer()
{
	$new = array(array('0 unasked'), array(), 'created', false);
	create_contact_opt_in_seen('new address', array('not asked' => $new, 'no field' => $new));

	$beside = array(array('1', '0 unasked'), array(), 'created', false);
	create_contact_opt_in_seen('a subscriber on file', array('not asked' => $beside, 'no field' => $beside));

	$both = array(array('0 unasked', '0 unasked'), array(), 'created', false);
	create_contact_opt_in_seen('one nobody asked on file', array('not asked' => $both, 'no field' => $both));
}

function test_create_contact_opt_in_answer_is_recorded()
{
	create_contact_opt_in_seen('new address', array(
		'agreed'  => array(array('1'), array('granted panel'), 'created, consent granted', false),
		'refused' => array(array('0'), array('refused panel'), 'created, consent refused', false),
	));

	foreach (array('a subscriber on file', 'one nobody asked on file') as $case) {
		create_contact_opt_in_seen($case, array(
			'agreed'  => array(array('1', '1'), array('granted panel'), 'created, consent granted', false),
			'refused' => array(array('0', '0'), array('refused panel'), 'created, consent refused', false),
		));
	}
}

// Whatever is chosen, and also when no contact holds the refusal any more.
function test_create_contact_opt_in_refused_address_stays_refused()
{
	$on_file = array(array('0', '0', '0'), array(), 'created', true);
	create_contact_opt_in_seen('one opted out on file', array('not asked' => $on_file, 'agreed' => $on_file, 'refused' => $on_file, 'no field' => $on_file));

	$unlogged = array(array('0', '0'), array('refused panel'), 'created, consent refused', true);
	create_contact_opt_in_seen('opted out, not in the log', array('not asked' => $unlogged, 'agreed' => $unlogged, 'refused' => $unlogged));

	$gone = array(array('0'), array(), 'created', true);
	create_contact_opt_in_seen('opted out, contact gone', array('not asked' => $gone, 'agreed' => $gone, 'refused' => $gone));
	create_contact_opt_in_seen('a file\'s no, contact gone', array('not asked' => $gone, 'agreed' => $gone, 'refused' => array(array('0'), array('refused panel'), 'created, consent refused', true)));

	create_contact_opt_in_seen('came back, contact gone', array(
		'not asked' => array(array('0 unasked'), array(), 'created', false),
		'agreed'    => array(array('1'), array(), 'created', false),
	));
}

function test_create_contact_opt_in_without_an_address()
{
	if (($a = create_contact_opt_in_run()) !== null) {
		pg_assert_same(array('0, 1, 0 unasked / 0', '0, 1, 1 / 0', '0, 1, 0 / 0'), $a['no address']);
	}
}

// Before the upgrade has added the mark, not asked is the plain 0.
function test_create_contact_opt_in_columns_before_the_upgrade()
{
	pg_assert_same(array('opt_in' => '0'), pg_contact_form_new_opt_in_columns('', false, false), 'not asked');
	pg_assert_same(array('opt_in' => '1'), pg_contact_form_new_opt_in_columns('1', false, false), 'agreed');
	pg_assert_same(array('opt_in' => '0'), pg_contact_form_new_opt_in_columns('1', true, false), 'an address that refused');
}

function test_create_contact_opt_in_field_draws_three_choices()
{
	foreach (array('' => 'opt_in_not_asked', '1' => 'opt_in_agreed', '0' => 'opt_in_refused') as $answer => $id) {
		$html = pg_contact_form_new_opt_in_field((string) $answer);

		pg_assert_same(3, substr_count($html, '<input type="radio"'), 'three choices');
		pg_assert_same(3, substr_count($html, ' name="opt_in"'), 'one field');
		pg_assert_same(1, substr_count($html, ' checked="checked"'), 'one chosen');
		pg_assert_contains('id="' . $id . '" name="opt_in" value="' . $answer . '" checked="checked"', $html, $id);
		pg_assert_contains('<legend class="form-label pg-field-label">' . h(lang('Opt-In Status')) . '</legend>', $html, 'named');
	}
}

// The screen's own order: the refusal asked before the row, passed on before
// the contact is announced, the answer after it, and the sentence last.
function test_create_contact_opt_in_screen_order()
{
	$add = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_contact.php');
	$from = 0;

	foreach (array(
		'pg_contact_form_new_opt_in($_POST)',
		'pg_contact_form_address_refused($_POST[\'email_address\'])',
		'pg_contact_form_new_opt_in_columns($opt_in_answer, $address_refused)',
		'"INSERT INTO contacts (',
		'pg_contact_form_new_opt_in_keep($contact_id',
		'pg_announce_contact_created($contact_id);',
		'pg_contact_form_new_opt_in_pass_on($contact_id',
		"lang('This e-mail address opted out earlier, so the contact stays opted out.')",
	) as $step) {
		$at = strpos($add, $step, $from);
		pg_assert_true($at !== false, $step);
		$from = (int) $at;
	}
}
