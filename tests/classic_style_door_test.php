<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one door of a classic style opened in the Page Design
 * Studio's editor (includes/fn/classic_style_door.php): a designer opening a
 * row that is not a visual design is sent to the move screen's dry run, and
 * a save converts a style only when the editor opened it as classic.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_style_door.php');

function test_classic_style_door_sends_designer_to_dry_run()
{
	$url = 'legacy_to_designer.php?style=12#ltd-dry-run';
	pg_assert_same($url, pg_classic_style_door(12, 'custom_layout', 0, false, false), 'administrator opening a classic row');
	pg_assert_same($url, pg_classic_style_door(12, '', 1, false, false), 'designer (1) opening a classic row');
	pg_assert_same($url, pg_classic_style_door('12', null, '1', false, false), 'a missing layout is not a design');
}

function test_classic_style_door_leaves_other_opens()
{
	pg_assert_same('', pg_classic_style_door(12, 'visual_designer', 0, false, false), 'a visual design opens in the editor');
	pg_assert_same('', pg_classic_style_door(12, '', 2, false, false), 'a manager keeps the refusal of today');
	pg_assert_same('', pg_classic_style_door(12, '', 3, false, false), 'a user keeps the refusal of today');
	pg_assert_same('', pg_classic_style_door(12, '', 0, true, false), 'the move run\'s own classic=1 open');
	pg_assert_same('', pg_classic_style_door(12, '', 0, false, true), 'a shared component opened on its own');
	pg_assert_same('', pg_classic_style_door(0, '', 0, false, false), 'no style');
}

function test_classic_style_convert_refusal()
{
	pg_assert_same('', pg_classic_style_convert_refusal(false, false), 'a design\'s save converts nothing');
	pg_assert_same('', pg_classic_style_convert_refusal(true, true), 'opened as classic: the save converts');
	pg_assert_true(pg_classic_style_convert_refusal(true, false) !== '', 'not opened as classic: refused');
}

function test_classic_style_door_wiring()
{
	$editor = file_get_contents(PG_FUNCTIONS_DIR . '/edit_system_style.php');
	pg_assert_true(strpos($editor, 'pg_classic_style_door(') !== false, 'the editor asks the door');
	pg_assert_true(strpos($editor, "pg_classic_style_opened_mark(\$style_id)") !== false, 'the classic open marks the style');
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/includes/designer_screen.php');
	pg_assert_true(strpos($screen, 'pg_classic_style_convert_refusal(') !== false, 'the save asks before converting');
}

function test_classic_style_door_converted_style_opens_editor()
{
	// A classic=1 open of a style already made a design (converted in another
	// tab, an old link): the editor of the design, not "already a design".
	$url = 'edit_system_style.php?id=12';
	pg_assert_same($url, pg_classic_style_door(12, 'visual_designer', 0, true, false), 'designer, converted style');
	pg_assert_same($url, pg_classic_style_door(12, 'visual_designer', 2, true, false), 'manager, converted style');
	pg_assert_same('', pg_classic_style_door(12, 'visual_designer', 0, true, true), 'a shared component opened on its own');
}

function test_classic_style_open_refusal()
{
	$refused = pg_classic_style_open_refusal('', 2, false);
	pg_assert_true($refused !== '', 'a manager opening a classic row is refused at the open, not after editing');
	pg_assert_same($refused, pg_classic_style_open_refusal('custom_layout', 3, false), 'a user too, with the same words');
	pg_assert_same('', pg_classic_style_open_refusal('visual_designer', 2, false), 'a manager opens a design');
	pg_assert_same('', pg_classic_style_open_refusal('', 2, true), 'a shared component opened on its own');
	pg_assert_same('', pg_classic_style_open_refusal('', 1, false), 'a designer is the door\'s');
	pg_assert_same('', pg_classic_style_open_refusal('', 0, false), 'an administrator is the door\'s');
}

function test_classic_style_open_refusal_wiring()
{
	$editor = file_get_contents(PG_FUNCTIONS_DIR . '/edit_system_style.php');
	pg_assert_true(strpos($editor, 'pg_classic_style_open_refusal(') !== false, 'the editor refuses a classic row it could never save');
}
