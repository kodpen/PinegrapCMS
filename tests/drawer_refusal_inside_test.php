<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A refused form that stands in a drawer says why inside the drawer: the
 * page's own notice lies under it, and on a phone the sheet hides it. Reads
 * the screens' sources and draws the drawers that are functions.
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_problems.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_board_view.php');

function drawer_refusal_inside_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The add drawers the screen opens again after a refusal: their body begins
// with the form's errors, and only when the refusal opened them.
function test_drawer_refusal_inside_add_drawers()
{
	$drawers = array(
		array('view_queue_places.php', 'queue_add', "isset(\$_GET['add'])"),
		array('view_application_programs.php', 'aprog_add', "isset(\$_GET['add'])"),
		array('view_volunteer_programmes.php', 'vp_add', "isset(\$_GET['add'])"),
		array('edit_queue_place.php', 'qp_desk_add', "(isset(\$_GET['add']) || (\$qp_edit_desk !== null))"),
		array('edit_queue_place.php', 'qp_number_add', "isset(\$_GET['number'])"),
		array('edit_application_program.php', 'aprog_reviewer_add', "isset(\$_GET['add'])"),
	);

	foreach ($drawers as $drawer) {
		$source = drawer_refusal_inside_source($drawer[0]);
		$from = strpos($source, 'id="' . $drawer[1] . '"');
		pg_assert_true($from !== false, $drawer[1]);
		$body = substr($source, (int) strpos($source, '<div class="drawer-body', (int) $from));
		$body = substr($body, 0, (int) strpos($body, '<div class="drawer-footer'));
		$errors = strpos($body, '(' . $drawer[2] . ' ? (string) $liveform->output_errors() : \'\')');
		pg_assert_true($errors !== false, $drawer[1] . ': the reason is not in the drawer');
		pg_assert_true($errors < 100, $drawer[1] . ': the reason comes first');
	}
}

// A drawer opened from its own button starts clean: an old reason goes with
// the values it was about.
function test_drawer_refusal_inside_leaves_with_the_values()
{
	$script = drawer_refusal_inside_source('assets/js/queue_place.js');

	foreach (array('fillDeskDrawer', 'emptyDrawer') as $name) {
		$from = (int) strpos($script, 'function ' . $name . '(');
		$body = substr($script, $from, (int) strpos($script, "\n    }\n", $from) - $from);
		pg_assert_contains('dropReason(drawer);', $body, $name);
	}
}

// The shift drawers and a delivery problem's take the screen's messages and
// draw them at the top of their body.
function test_drawer_refusal_inside_shift_drawers()
{
	$programme = array('id' => 7, 'name' => 'Food bank', 'state' => 'open', 'roles' => array('driver' => array('name' => 'Driver')), 'call_channels' => array());
	$html = pg_volunteer_shift_add_html($programme, '2027-03-01', array('place' => 'Depot'), true, '<p id="why">Reason</p>');
	pg_assert_same(1, preg_match('~<div class="drawer-body[^"]*">\s*<p id="why">Reason</p>~', $html), 'Add shift');

	$screen = drawer_refusal_inside_source('edit_volunteer_programme.php');
	pg_assert_contains("\$vp_shift_post !== null, (\$vp_shift_post !== null) ? (string) \$liveform->output_errors() : '')", $screen);
	pg_assert_contains('$vp_board_query, $vp_now, (string) $liveform->get_messages())', $screen, 'a shift');
	pg_assert_contains('<div class="drawer-body flex-grow-1 overflow-auto">\' . $messages . \'', pg_test_function_source('pg_volunteer_shift_drawer_html'));
	$profile = substr($screen, (int) strpos($screen, 'id="vp_profile"'));
	pg_assert_true(strpos($profile, '<div class="drawer-body flex-grow-1 overflow-auto">\' . $liveform->get_messages() . \'') !== false, 'a volunteer');

	pg_assert_contains("array('open' => true, 'tall' => true, 'messages' => \$messages)", pg_test_function_source('pg_delivery_problem_drawer'));
	$frame = pg_delivery_problem_drawer_frame('d', 'T', '', '<p>B</p>', '', array('messages' => '<p id="why">Reason</p>'));
	pg_assert_contains('overflow-auto"><p id="why">Reason</p><p>B</p>', $frame);
}

// Spaces for a name or an address the server does not take pass the
// browser's own check: the drawer comes back with what was typed.
function test_drawer_refusal_inside_keeps_what_was_typed()
{
	$program = drawer_refusal_inside_source('edit_application_program.php');
	$volunteers = drawer_refusal_inside_source('edit_volunteer_programme.php');

	foreach (array(
		array($program, '$ap_list_form', '$ap_new_name', '$ap_new_page', "go(\$ap_list . '?add=1');", 'view_application_programs.php', 'aprog', '$programs_add'),
		array($volunteers, '$vp_list_form', '$vp_new_name', '$vp_new_page', "go(\$vp_list . '?add=1');", 'view_volunteer_programmes.php', 'vp', '$vp_add'),
	) as $case) {
		$refused = substr($case[0], 0, (int) strpos($case[0], $case[4]));
		pg_assert_contains($case[1] . "->assign_field_value('name', " . $case[2] . ');', $refused);
		pg_assert_contains($case[1] . "->assign_field_value('page_id', " . $case[3] . ');', $refused);

		$list = drawer_refusal_inside_source($case[5]);
		pg_assert_contains('id="' . $case[6] . '_add_name" name="name" maxlength="150" value="\' . h(' . $case[7] . '[\'name\']) . \'"', $list, 'the name, escaped');
		pg_assert_contains("((int) " . $case[7] . "['page_id'] === (int) \$page_id) ? ' selected' : ''", $list, 'the form');
	}

	// The juror's pane is the one shown again, with its name, its address and
	// the ticked categories.
	foreach (array('reviewer_kind', 'reviewer_name', 'reviewer_email', 'reviewer_username') as $field) {
		pg_assert_contains("'" . $field . "'", substr($program, (int) strpos($program, 'foreach (array(\'reviewer_kind\''), 200), $field);
	}
	pg_assert_contains('name="reviewer_name" maxlength="150" value="\' . h($ap_reviewer_typed[\'reviewer_name\']) . \'"', $program);
	pg_assert_contains('name="reviewer_email" maxlength="190" value="\' . h($ap_reviewer_typed[\'reviewer_email\']) . \'"', $program);
	pg_assert_contains('in_array((string) $value, $ap_reviewer_ticked, true) ? \' checked\' : \'\'', $program);
	pg_assert_contains('$ap_juror_typed ? \' required\' : \' required disabled\'', $program);
}

// A drawer its button empties or fills anew loses what was typed when it is
// closed by a press beside it or Escape, so its closing asks first, with the
// form keeper's question (pgFormKeeper.guardWindow()).
function test_drawer_emptied_on_opening_asks_before_it_closes()
{
	$queue = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/queue_place.js');
	pg_assert_same(1, preg_match('/^    function openDrawer\(drawer\) \{.*?^    \}$/ms', $queue, $found), 'openDrawer() is found');
	$open = isset($found[0]) ? $found[0] : '';
	pg_assert_contains("drawer.hasAttribute('data-pg-queue-empty') || drawer.hasAttribute('data-pg-queue-desk-drawer')", $open);
	pg_assert_contains('window.pgFormKeeper.guardWindow(drawer, { ui: window.pgUI.drawer });', $open);

	$program = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/application_program.js');
	$empties = strpos($program, "drawer.querySelector('textarea').value = '';");
	$guards = strpos($program, 'window.pgFormKeeper.guardWindow(drawer, { ui: pgUI.drawer });');
	pg_assert_true($empties !== false, 'the note drawer opens with an empty note');
	pg_assert_true($guards !== false && $guards > $empties, 'and asks before a typed note is dropped');
}
