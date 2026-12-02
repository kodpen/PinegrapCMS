<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt of Application Access's "Send e-mail
 * without approval" row found: what the row shows when "Send e-mail" is not
 * Write, and where its Change button sits.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function app_mail_send_hunt_view_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/app_mail_send_view.php');
}

// With "Send e-mail" set to None or Read, Save writes the columns off
// (api_app_mail_send_from_post() without workspace:mail_send). The row read
// On all the same: the switch ticked, the mailboxes and the day's count. It
// now reads Off while the scope is not Write, and On again once it is.
function test_app_mail_send_row_reads_off_without_write()
{
	$source = app_mail_send_hunt_view_source();
	$start = strpos($source, 'function paint(section)');
	$paint = ($start === false) ? '' : substr($source, $start, strpos($source, "\n\t}\n", $start) - $start);

	pg_assert_contains('var shown = on && may;', $paint, 'on only while the scope is Write');
	pg_assert_contains('toggle.checked = shown;', $paint, 'the switch');
	pg_assert_contains('line.textContent = shown', $paint, 'the line');
	pg_assert_contains('section.querySelector("[data-mail-change]").hidden = !shown || toggle.disabled;', $paint, 'Change');
	pg_assert_false(strpos($paint, 'toggle.checked = on;') !== false, 'not the stored value alone');
}
