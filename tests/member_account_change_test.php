<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A member's own change of the account's address: the line it leaves in the
 * audit log, and the username that was the address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

function _member_account_source($file)
{
	return (string) preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// Staff see that the account's address changed, when, and that the member did
// it: the row is read before the UPDATE and the line written after it.
function test_member_address_change_leaves_a_line_on_the_account()
{
	foreach (array('email_preferences.php', 'affiliate_sign_up_form.php') as $file) {
		$source = _member_account_source($file);
		$before = strpos($source, "\$user_before = pg_audit_fetch('user', (int) \$user_id);");
		$update = strpos($source, 'user_email = ?,');
		$line = strpos($source, "pg_audit_site_record('update', 'user', (int) \$user_id, \$user_before);");

		pg_assert_true(($before !== false) && ($line !== false), $file . ' writes it');
		pg_assert_true(($before < $update) && ($update < $line), $file . ' reads before the UPDATE and writes after');
	}
}
