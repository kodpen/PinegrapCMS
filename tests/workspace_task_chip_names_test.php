<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the value chips at the top of a Workspace task
 * (valueChip() in assets/js/workspace_task_read.js): a chip says what its
 * value is ("Due: Thu 12/31"), not the value alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_workspace_task_chips_say_what_the_value_is()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_read.js');

	pg_assert_true(strpos($source, "return h.el('span', 'visually-hidden', name + ': ');") !== false, 'read, not drawn');
	pg_assert_true(strpos($source, "chip.insertBefore(spokenName(h, opts.name), chip.firstChild);") !== false, 'a chip');
	pg_assert_true(strpos($source, "(opts.tone !== 'add') && !shown.querySelector('.ws-tr-chip-name')") !== false, 'not twice');
	pg_assert_true(strpos($source, "control.appendChild(spokenName(h, h.t('tr_status')));") !== false, 'the status');
}
